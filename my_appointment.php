
<?php
session_start();

if (!isset($_SESSION["patient_id"])) {
    header("Location: login.php");
    exit();
}

require __DIR__ . "/email_config.php";

$conn = new mysqli("127.0.0.1", "root", "", "hospital_db", 3307);

if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}

$conn->set_charset("utf8mb4");

$patient_id = (int) $_SESSION["patient_id"];
$patient_name = $_SESSION["patient_name"] ?? "Patient";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$message = "";
$message_type = "";

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

/* ==========================================
   RESCHEDULE APPOINTMENT
========================================== */

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["reschedule_appointment"])
) {
    $token = $_POST["csrf_token"] ?? "";
    $appointment_id = (int)($_POST["appointment_id"] ?? 0);
    $new_date = trim($_POST["new_date"] ?? "");
    $new_time = trim($_POST["new_time"] ?? "");

    $available_times = [
        "09:00", "10:00", "11:00", "12:00",
        "14:00", "15:00", "16:00"
    ];

    if (!hash_equals($_SESSION["csrf_token"], $token)) {

        $message = "Invalid request. Please try again.";
        $message_type = "error";

    } elseif ($appointment_id <= 0) {

        $message = "Invalid appointment.";
        $message_type = "error";

    } elseif (
        !in_array($new_time, $available_times, true) ||
        !preg_match('/^\d{4}-\d{2}-\d{2}$/', $new_date)
    ) {

        $message = "Please select a valid date and time.";
        $message_type = "error";

    } else {

        $date_object = DateTime::createFromFormat("!Y-m-d", $new_date);
        $date_errors = DateTime::getLastErrors();

        $valid_date = $date_object &&
            $date_object->format("Y-m-d") === $new_date &&
            (
                $date_errors === false ||
                (
                    $date_errors["warning_count"] === 0 &&
                    $date_errors["error_count"] === 0
                )
            );

        if (!$valid_date || $new_date < date("Y-m-d")) {

            $message = "Please select a valid future date.";
            $message_type = "error";

        } else {

            try {

                $conn->begin_transaction();

                // Verify that this appointment belongs to the logged-in patient
                $stmt = $conn->prepare("
                    SELECT
                        a.appointment_id,
                        a.patient_id,
                        a.doctor_id,
                        a.status,
                        a.appointment_date,
                        a.appointment_time,
                        a.token_number,
                        d.doctor_name,
                        d.available_days,
                        p.full_name,
                        p.email
                    FROM appointments a
                    INNER JOIN doctors d
                        ON a.doctor_id = d.doctor_id
                    INNER JOIN patients p
                        ON a.patient_id = p.patient_id
                    WHERE a.appointment_id = ?
                      AND a.patient_id = ?
                    FOR UPDATE
                ");

                $stmt->bind_param("ii", $appointment_id, $patient_id);
                $stmt->execute();

                $appointment = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$appointment) {
                    throw new Exception("Appointment not found.");
                }

                $current_status = strtolower($appointment["status"]);

                if (!in_array($current_status, ["pending", "confirmed"], true)) {
                    throw new Exception(
                        "Only pending or confirmed appointments can be rescheduled."
                    );
                }

                // Lock the doctor row during rescheduling
                $doctor_id = (int)$appointment["doctor_id"];

                $stmt = $conn->prepare("
                    SELECT doctor_id, available_days
                    FROM doctors
                    WHERE doctor_id = ?
                      AND status = 'active'
                    FOR UPDATE
                ");

                $stmt->bind_param("i", $doctor_id);
                $stmt->execute();

                $doctor = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$doctor) {
                    throw new Exception(
                        "This doctor is currently unavailable."
                    );
                }

                // Check doctor's available days
                $available_days = preg_split(
                    '/[,;|]+/',
                    (string)$doctor["available_days"]
                );

                $selected_day = date("l", strtotime($new_date));
                $selected_short_day = date("D", strtotime($new_date));

                $day_available = false;

                foreach ($available_days as $day) {

                    $day = trim($day);

                    if (
                        strcasecmp($day, $selected_day) === 0 ||
                        strcasecmp($day, $selected_short_day) === 0
                    ) {
                        $day_available = true;
                        break;
                    }
                }

                if (!$day_available) {
                    throw new Exception(
                        "The doctor is not available on the selected day."
                    );
                }

                // Check whether the selected slot is already booked
                $stmt = $conn->prepare("
                    SELECT appointment_id
                    FROM appointments
                    WHERE doctor_id = ?
                      AND appointment_date = ?
                      AND appointment_time = ?
                      AND status != 'cancelled'
                      AND appointment_id != ?
                    LIMIT 1
                    FOR UPDATE
                ");

                $stmt->bind_param(
                    "issi",
                    $doctor_id,
                    $new_date,
                    $new_time,
                    $appointment_id
                );

                $stmt->execute();

                $slot_exists = $stmt->get_result()->num_rows > 0;
                $stmt->close();

                if ($slot_exists) {
                    throw new Exception(
                        "This time slot is already booked. Please select another time."
                    );
                }

                // Generate next token number for the selected date
                $stmt = $conn->prepare("
                    SELECT COALESCE(MAX(token_number), 0) + 1 AS next_token
                    FROM appointments
                    WHERE doctor_id = ?
                      AND appointment_date = ?
                      AND appointment_id != ?
                      AND status != 'cancelled'
                ");

                $stmt->bind_param(
                    "isi",
                    $doctor_id,
                    $new_date,
                    $appointment_id
                );

                $stmt->execute();

                $token_result = $stmt->get_result()->fetch_assoc();
                $new_token_number = (int)$token_result["next_token"];

                $stmt->close();

                // Update existing appointment.
                // Existing payment records are not modified.
                $stmt = $conn->prepare("
                    UPDATE appointments
                    SET appointment_date = ?,
                        appointment_time = ?,
                        token_number = ?
                    WHERE appointment_id = ?
                      AND patient_id = ?
                ");

                $stmt->bind_param(
                    "ssiii",
                    $new_date,
                    $new_time,
                    $new_token_number,
                    $appointment_id,
                    $patient_id
                );

                $stmt->execute();

                if ($stmt->errno) {
                    throw new Exception("Unable to update appointment.");
                }

                $stmt->close();

                $conn->commit();

                $message = "Appointment rescheduled successfully. Your new token number is " .
                    $new_token_number . ".";
                $message_type = "success";

            } catch (Throwable $error) {

                $conn->rollback();

                $message = $error->getMessage();
                $message_type = "error";
            }
        }
    }
}

/* ==========================================
   CANCEL APPOINTMENT
========================================== */

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["cancel_appointment"])
) {

    $token = $_POST["csrf_token"] ?? "";
    $appointment_id = (int)($_POST["appointment_id"] ?? 0);

    if (!hash_equals($_SESSION["csrf_token"], $token)) {

        $message = "Invalid request. Please try again.";
        $message_type = "error";

    } elseif ($appointment_id <= 0) {

        $message = "Invalid appointment.";
        $message_type = "error";

    } else {

        try {

            $conn->begin_transaction();

            $stmt = $conn->prepare("
                SELECT
                    a.appointment_id,
                    a.patient_id,
                    a.status,
                    a.appointment_date,
                    a.appointment_time,
                    a.token_number,
                    d.doctor_name,
                    d.specialization,
                    p.full_name,
                    p.email
                FROM appointments a
                INNER JOIN doctors d
                    ON a.doctor_id = d.doctor_id
                INNER JOIN patients p
                    ON a.patient_id = p.patient_id
                WHERE a.appointment_id = ?
                  AND a.patient_id = ?
                FOR UPDATE
            ");

            $stmt->bind_param("ii", $appointment_id, $patient_id);
            $stmt->execute();

            $appointment = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$appointment) {
                throw new Exception("Appointment not found.");
            }

            if (strtolower($appointment["status"]) !== "pending") {
                throw new Exception(
                    "Only pending appointments can be cancelled."
                );
            }

            $stmt = $conn->prepare("
                SELECT payment_status
                FROM payments
                WHERE appointment_id = ?
                FOR UPDATE
            ");

            $stmt->bind_param("i", $appointment_id);
            $stmt->execute();

            $payment_result = $stmt->get_result();
            $is_paid = false;

            while ($payment = $payment_result->fetch_assoc()) {
                if (strtolower($payment["payment_status"]) === "paid") {
                    $is_paid = true;
                    break;
                }
            }

            $stmt->close();

            if ($is_paid) {
                throw new Exception(
                    "Payment is already completed. Please contact the hospital to request cancellation or a refund."
                );
            }

            $stmt = $conn->prepare("
                UPDATE appointments
                SET status = 'cancelled'
                WHERE appointment_id = ?
                  AND patient_id = ?
                  AND status = 'pending'
            ");

            $stmt->bind_param("ii", $appointment_id, $patient_id);
            $stmt->execute();

            if ($stmt->affected_rows !== 1) {
                $stmt->close();
                throw new Exception("Unable to cancel appointment.");
            }

            $stmt->close();

            $stmt = $conn->prepare("
                UPDATE payments
                SET payment_status = 'cancelled'
                WHERE appointment_id = ?
                  AND payment_status = 'pending'
            ");

            $stmt->bind_param("i", $appointment_id);
            $stmt->execute();
            $stmt->close();

            $conn->commit();

            $message = "Appointment cancelled successfully.";
            $message_type = "success";

            /* CANCELLATION EMAIL */

            try {

                if (
                    isset($mail) &&
                    $mail instanceof PHPMailer\PHPMailer\PHPMailer
                ) {

                    $cancelMail = clone $mail;

                    $cancelMail->clearAddresses();
                    $cancelMail->clearAttachments();
                    $cancelMail->clearReplyTos();

                    $cancelMail->addAddress(
                        $appointment["email"],
                        $appointment["full_name"]
                    );

                    $cancelMail->isHTML(true);

                    $cancelMail->Subject =
                        "Appointment Cancellation - City Care Hospital";

                    $cancelMail->Body = "
                        <div style='font-family:Arial,sans-serif;padding:20px;'>
                            <h2 style='color:#dc3545;'>Appointment Cancelled</h2>

                            <p>Dear " . e($appointment["full_name"]) . ",</p>

                            <p>Your appointment has been cancelled successfully.</p>

                            <table cellpadding='8' cellspacing='0' border='1'
                                style='border-collapse:collapse;'>
                                <tr>
                                    <td><b>Appointment ID</b></td>
                                    <td>" . e($appointment["appointment_id"]) . "</td>
                                </tr>
                                <tr>
                                    <td><b>Doctor</b></td>
                                    <td>" . e($appointment["doctor_name"]) . "</td>
                                </tr>
                                <tr>
                                    <td><b>Specialization</b></td>
                                    <td>" . e($appointment["specialization"]) . "</td>
                                </tr>
                                <tr>
                                    <td><b>Date</b></td>
                                    <td>" . e($appointment["appointment_date"]) . "</td>
                                </tr>
                                <tr>
                                    <td><b>Time</b></td>
                                    <td>" . e($appointment["appointment_time"]) . "</td>
                                </tr>
                                <tr>
                                    <td><b>Token Number</b></td>
                                    <td>" . e($appointment["token_number"]) . "</td>
                                </tr>
                                <tr>
                                    <td><b>Status</b></td>
                                    <td>Cancelled</td>
                                </tr>
                            </table>

                            <p>Thank you for choosing City Care Hospital.</p>
                        </div>
                    ";

                    $cancelMail->AltBody =
                        "Your appointment with " .
                        $appointment["doctor_name"] .
                        " has been cancelled successfully.";

                    $cancelMail->send();
                }

            } catch (Throwable $emailError) {
                error_log(
                    "Cancellation email error: " .
                    $emailError->getMessage()
                );
            }

        } catch (Throwable $error) {

            $conn->rollback();

            $message = $error->getMessage();
            $message_type = "error";
        }
    }
}

/* ==========================================
   FETCH APPOINTMENTS
========================================== */

$stmt = $conn->prepare("
    SELECT
        a.appointment_id,
        a.appointment_date,
        a.appointment_time,
        a.token_number,
        a.status AS appointment_status,
        d.doctor_name,
        d.specialization,
        d.consultation_fee,
        COALESCE(
            (
                SELECT py.payment_status
                FROM payments py
                WHERE py.appointment_id = a.appointment_id
                ORDER BY py.payment_id DESC
                LIMIT 1
            ),
            'not paid'
        ) AS payment_status
    FROM appointments a
    INNER JOIN doctors d
        ON a.doctor_id = d.doctor_id
    WHERE a.patient_id = ?
    ORDER BY a.appointment_date DESC, a.appointment_time DESC
");

$stmt->bind_param("i", $patient_id);
$stmt->execute();
$appointments = $stmt->get_result();
$stmt->close();

$total_appointments = $appointments->num_rows;

?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>My Appointments | City Care Hospital</title>

<link rel="stylesheet" href="assets/citycare_theme.css?v=100">

<style>
@import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap');

:root {
    --page-bg: #eaf5f6;
    --glass: rgba(255,255,255,.72);
    --solid: #fff;
    --txt: #163344;
    --muted: #718894;
    --line: rgba(255,255,255,.75);
    --teal: #00bba9;
    --blue: #087fae;
    --shadow: 0 15px 45px rgba(15,65,80,.10);
}

[data-theme="dark"] {
    --page-bg: #071724;
    --glass: rgba(15,39,56,.82);
    --solid: #102a3c;
    --txt: #effaff;
    --muted: #9bb5c3;
    --line: rgba(150,220,230,.15);
    --shadow: 0 15px 45px rgba(0,0,0,.28);
}

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: Inter, Arial, sans-serif;
    color: var(--txt);
    background:
        linear-gradient(135deg,rgba(220,246,244,.86),rgba(224,237,251,.88)),
        url("https://images.unsplash.com/photo-1519494026892-80bbd2d6fd0d?auto=format&fit=crop&w=1920&q=85")
        center/cover fixed;
    min-height: 100vh;
}

[data-theme="dark"] body {
    background:
        linear-gradient(135deg,rgba(3,18,31,.94),rgba(5,43,57,.92)),
        url("https://images.unsplash.com/photo-1519494026892-80bbd2d6fd0d?auto=format&fit=crop&w=1920&q=85")
        center/cover fixed;
}

/* SIDEBAR */

.sidebar {
    position: fixed;
    inset: 0 auto 0 0;
    width: 245px;
    padding: 28px 18px;
    background: rgba(5,31,48,.96);
    color: white;
    z-index: 20;
    display: flex;
    flex-direction: column;
    box-shadow: 8px 0 35px rgba(0,0,0,.15);
}

.brand {
    display: flex;
    align-items: center;
    gap: 12px;
    margin: 5px 8px 42px;
    font-size: 19px;
    font-weight: 800;
}

.brand-icon {
    width: 43px;
    height: 43px;
    display: grid;
    place-items: center;
    background: linear-gradient(135deg,#00d6c1,#1684c0);
    border-radius: 14px;
    font-size: 24px;
}

.menu-label {
    color: #7795a6;
    font-size: 10px;
    letter-spacing: 2px;
    font-weight: 700;
    margin: 12px;
}

.menu a {
    display: flex;
    align-items: center;
    gap: 13px;
    color: #b8ced8;
    padding: 14px;
    border-radius: 12px;
    margin-bottom: 7px;
    text-decoration: none;
    font-size: 13px;
    font-weight: 600;
    transition: .25s;
}

.menu a:hover,
.menu a.active {
    color: white;
    background: linear-gradient(100deg,#00bda9,#087cae);
    box-shadow: 0 7px 22px #00bda944;
    transform: translateX(3px);
}

.menu-icon {
    width: 22px;
    text-align: center;
    font-size: 18px;
}

.sidebar-bottom {
    margin-top: auto;
    border-top: 1px solid #ffffff20;
    padding-top: 18px;
}

/* MAIN AREA */

.main {
    margin-left: 245px;
    width: calc(100% - 245px);
    padding: 25px 32px 35px;
}

/* TOP HEADER */

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 28px;
}

.heading h1 {
    margin: 0;
    font-size: 25px;
    font-weight: 800;
}

.heading p {
    color: var(--muted);
    font-size: 12px;
    margin: 7px 0 0;
}

.top-actions {
    display: flex;
    align-items: center;
    gap: 12px;
}

.theme-toggle {
    width: 43px;
    height: 43px;
    border-radius: 13px;
    border: 1px solid var(--line);
    background: var(--glass);
    color: var(--txt);
    cursor: pointer;
    font-size: 19px;
    backdrop-filter: blur(15px);
}

.profile {
    display: flex;
    align-items: center;
    gap: 10px;
    background: var(--glass);
    border: 1px solid var(--line);
    padding: 7px 12px;
    border-radius: 14px;
    backdrop-filter: blur(15px);
}

.avatar {
    width: 35px;
    height: 35px;
    display: grid;
    place-items: center;
    background: linear-gradient(135deg,#00bfae,#087cae);
    color: white;
    border-radius: 11px;
    font-weight: 800;
}

.profile strong {
    font-size: 12px;
}

.profile small {
    display: block;
    color: var(--muted);
    font-size: 10px;
    margin-top: 3px;
}

/* INTRO */

.intro {
    padding: 27px 30px;
    border-radius: 22px;
    color: white;
    background:
        linear-gradient(100deg,rgba(3,31,48,.94),rgba(0,127,139,.68)),
        url("https://images.unsplash.com/photo-1576091160399-112ba8d25d1d?auto=format&fit=crop&w=1500&q=85")
        center/cover;
    box-shadow: var(--shadow);
    margin-bottom: 27px;
    position: relative;
    overflow: hidden;
}

.intro-tag {
    display: inline-block;
    background: #ffffff20;
    border: 1px solid #ffffff40;
    border-radius: 30px;
    padding: 7px 12px;
    font-size: 10px;
    margin-bottom: 12px;
}

.intro h2 {
    margin: 0 0 10px;
    font-size: 27px;
}

.intro p {
    color: #d8eeee;
    font-size: 12px;
    line-height: 1.7;
    max-width: 600px;
    margin: 0;
}

/* SUMMARY */

.section-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    margin: 25px 0 15px;
}

.section-heading h3 {
    font-size: 17px;
    margin: 0;
}

.section-heading span {
    font-size: 11px;
    color: var(--muted);
}

.summary {
    display: grid;
    grid-template-columns: repeat(3,1fr);
    gap: 15px;
    margin-bottom: 27px;
}

.summary-card {
    background: var(--glass);
    border: 1px solid var(--line);
    border-radius: 17px;
    padding: 18px;
    backdrop-filter: blur(20px);
    box-shadow: var(--shadow);
}

.summary-icon {
    width: 42px;
    height: 42px;
    border-radius: 12px;
    background: #00bfae20;
    display: grid;
    place-items: center;
    font-size: 20px;
}

.summary-number {
    font-size: 26px;
    font-weight: 800;
    margin-top: 12px;
}

.summary-label {
    color: var(--muted);
    font-size: 11px;
    margin-top: 5px;
}

/* MESSAGES */

.message {
    padding: 15px 18px;
    margin-bottom: 20px;
    border-radius: 13px;
    font-size: 13px;
    font-weight: 700;
}

.message.success {
    background: #d1e7dd;
    color: #0f5132;
}

.message.error {
    background: #f8d7da;
    color: #842029;
}

/* APPOINTMENT CARD */

.appointment-card {
    background: var(--glass);
    color: var(--txt);
    border: 1px solid var(--line);
    border-radius: 21px;
    padding: 23px;
    margin-bottom: 20px;
    backdrop-filter: blur(22px);
    box-shadow: var(--shadow);
    transition: .3s;
}

.appointment-card:hover {
    transform: translateY(-4px);
    border-color: #00bfae75;
}

.card-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 19px;
}

.card-heading h3 {
    margin: 0;
    font-size: 17px;
}

.appointment-id {
    color: #008f88;
    font-size: 12px;
    font-weight: 800;
}

.appointment-details {
    display: grid;
    grid-template-columns: repeat(2,minmax(0,1fr));
    gap: 13px;
}

.detail {
    background: var(--solid);
    border: 1px solid var(--line);
    border-radius: 13px;
    padding: 15px;
    min-width: 0;
    overflow-wrap: anywhere;
}

.detail strong {
    display: block;
    color: var(--muted);
    font-size: 11px;
    margin-bottom: 8px;
}

.detail-value {
    font-size: 14px;
    font-weight: 700;
}

/* STATUS */

.status {
    display: inline-block;
    padding: 7px 12px;
    border-radius: 30px;
    font-size: 11px;
    font-weight: 800;
    text-transform: capitalize;
}

.status.pending {
    background: #fff0c2;
    color: #856404;
}

.status.confirmed,
.status.paid {
    background: #d1e7dd;
    color: #0f5132;
}

.status.cancelled,
.status.failed,
.status.chargedback {
    background: #f8d7da;
    color: #842029;
}

.status.not-paid {
    background: #e2e3e5;
    color: #41464b;
}

/* CARD ACTIONS */

.card-actions {
    display: flex;
    justify-content: flex-end;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 18px;
}

.cancel-button {
    background: linear-gradient(120deg,#ef5361,#c92d42);
    color: white;
    border: 0;
    border-radius: 11px;
    padding: 12px 19px;
    font-size: 12px;
    font-weight: 800;
    cursor: pointer;
    transition: .25s;
}

.cancel-button:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 20px #dc354544;
}

/* RESCHEDULE */

.reschedule-button {
    background: linear-gradient(120deg,#087fc0,#00bfae);
    color: white;
    border: 0;
    border-radius: 11px;
    padding: 12px 19px;
    font-size: 12px;
    font-weight: 800;
    cursor: pointer;
    transition: .25s;
}

.reschedule-button:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 20px #087fc044;
}

.reschedule-form {
    display: flex;
    flex-wrap: wrap;
    align-items: end;
    gap: 12px;
    margin-top: 17px;
    padding: 17px;
    border-radius: 14px;
    background: var(--solid);
    border: 1px solid var(--line);
}

.reschedule-form label {
    display: block;
    color: var(--muted);
    font-size: 11px;
    font-weight: 700;
    margin-bottom: 7px;
}

.reschedule-form input,
.reschedule-form select {
    width: 100%;
    min-height: 43px;
    padding: 10px;
    border: 1px solid var(--line);
    border-radius: 9px;
    background: var(--glass);
    color: var(--txt);
    font-family: inherit;
    font-size: 13px;
}

.reschedule-field {
    display: flex;
    flex-direction: column;
    flex: 1;
    min-width: 150px;
}

.reschedule-submit {
    background: #087fae;
    color: white;
    border: 0;
    border-radius: 9px;
    padding: 13px 17px;
    font-weight: 800;
    cursor: pointer;
    min-height: 43px;
}

.reschedule-submit:hover {
    background: #006b96;
}

.reschedule-note {
    width: 100%;
    color: var(--muted);
    font-size: 11px;
    line-height: 1.6;
}

/* EMPTY */

.empty-card {
    background: var(--glass);
    border: 1px solid var(--line);
    border-radius: 20px;
    padding: 45px 20px;
    text-align: center;
    backdrop-filter: blur(20px);
    box-shadow: var(--shadow);
}

.empty-icon {
    font-size: 42px;
    margin-bottom: 15px;
}

.empty-card h3 {
    margin-bottom: 10px;
}

.empty-card p {
    color: var(--muted);
    font-size: 12px;
    line-height: 1.7;
    margin-bottom: 20px;
}

.primary-link {
    display: inline-block;
    text-decoration: none;
    background: linear-gradient(120deg,#00bfae,#087fc0);
    color: white;
    padding: 12px 20px;
    border-radius: 11px;
    font-size: 12px;
    font-weight: 800;
}

/* FOOTER */

.footer {
    margin-top: 30px;
    padding: 18px 0;
    border-top: 1px solid var(--line);
    color: var(--muted);
    font-size: 10px;
    display: flex;
    justify-content: space-between;
    gap: 10px;
}

/* RESPONSIVE */

@media(max-width:950px) {
    .summary {
        grid-template-columns: repeat(2,1fr);
    }
}

@media(max-width:750px) {
    .sidebar {
        width: 72px;
        padding: 20px 9px;
    }

    .brand {
        justify-content: center;
        margin: 5px 0 35px;
    }

    .brand-name,
    .menu-label,
    .menu-text {
        display: none;
    }

    .menu a {
        justify-content: center;
        padding: 14px 5px;
    }

    .main {
        margin-left: 72px;
        width: calc(100% - 72px);
        padding: 20px 15px;
    }
}

@media(max-width:550px) {
    .appointment-details {
        grid-template-columns: 1fr;
    }

    .summary {
        grid-template-columns: 1fr 1fr;
        gap: 10px;
    }

    .summary-card {
        padding: 13px;
    }

    .heading h1 {
        font-size: 19px;
    }

    .profile-info {
        display: none;
    }

    .intro {
        padding: 23px 19px;
    }

    .intro h2 {
        font-size: 22px;
    }

    .appointment-card {
        padding: 16px;
    }

    .footer {
        flex-direction: column;
    }

    .reschedule-field {
        min-width: 100%;
    }

    .reschedule-submit {
        width: 100%;
    }
}

@media(prefers-reduced-motion:reduce) {
    *,*::before,*::after {
        animation: none !important;
        transition: none !important;
    }
}
</style>
</head>

<body>

<!-- SIDEBAR -->

<aside class="sidebar">

    <div class="brand">
        <div class="brand-icon">✚</div>
        <span class="brand-name">City Care</span>
    </div>

    <div class="menu-label">MAIN MENU</div>

    <nav class="menu">

        <a href="patient_dashboard.php">
            <span class="menu-icon">▦</span>
            <span class="menu-text">Dashboard</span>
        </a>

        <a href="doctors.php">
            <span class="menu-icon">♙</span>
            <span class="menu-text">Find Doctors</span>
        </a>

        <a href="my_appointment.php" class="active">
            <span class="menu-icon">▣</span>
            <span class="menu-text">My Appointments</span>
        </a>

        <a href="my_profile.php">
            <span class="menu-icon">◉</span>
            <span class="menu-text">My Profile</span>
        </a>

    </nav>

    <div class="sidebar-bottom menu">

        <a href="index.php">
            <span class="menu-icon">⌂</span>
            <span class="menu-text">Home</span>
        </a>

        <a href="logout.php">
            <span class="menu-icon">⇥</span>
            <span class="menu-text">Logout</span>
        </a>

    </div>

</aside>

<!-- MAIN -->

<main class="main">

    <!-- TOPBAR -->

    <header class="topbar">

        <div class="heading">
            <h1>My Appointments</h1>
            <p>Manage your hospital appointments in one place.</p>
        </div>

        <div class="top-actions">

            <button
                type="button"
                class="theme-toggle"
                id="themeToggle"
                onclick="toggleTheme()"
                aria-label="Change theme">
                🌙
            </button>

            <div class="profile">

                <div class="avatar">
                    <?= e(strtoupper(substr($patient_name,0,1))) ?>
                </div>

                <div class="profile-info">
                    <strong><?= e($patient_name) ?></strong>
                    <small>Patient Account</small>
                </div>

            </div>

        </div>

    </header>

    <!-- HERO -->

    <section class="intro">

        <span class="intro-tag">✚ CITY CARE HOSPITAL</span>

        <h2>Your Appointments,<br>All in One Place.</h2>

        <p>
            View your doctor details, appointment dates,
            token numbers and payment status.
            Your healthcare journey is easier with City Care.
        </p>

    </section>

    <!-- SUMMARY -->

    <div class="section-heading">
        <h3>Appointment Overview</h3>
        <span>Your booking summary</span>
    </div>

    <section class="summary">

        <div class="summary-card">
            <div class="summary-icon">📅</div>
            <div class="summary-number"><?= $total_appointments ?></div>
            <div class="summary-label">Total Appointments</div>
        </div>

        <div class="summary-card">
            <div class="summary-icon">🩺</div>
            <div class="summary-number">Care</div>
            <div class="summary-label">Doctor Consultation</div>
        </div>

        <div class="summary-card">
            <div class="summary-icon">🔒</div>
            <div class="summary-number">Secure</div>
            <div class="summary-label">Patient Information</div>
        </div>

    </section>

    <!-- MESSAGES -->

    <?php if ($message !== ""): ?>

        <div class="message <?= e($message_type) ?>">
            <?= e($message) ?>
        </div>

    <?php endif; ?>

    <!-- APPOINTMENTS -->

    <div class="section-heading">
        <h3>My Booking History</h3>
        <span><?= $total_appointments ?> booking(s)</span>
    </div>

    <?php if ($appointments->num_rows > 0): ?>

        <?php while ($row = $appointments->fetch_assoc()): ?>

            <?php
                $appointment_status = strtolower(
                    $row["appointment_status"]
                );

                $payment_status = strtolower(
                    $row["payment_status"]
                );

                $payment_class = str_replace(
                    " ",
                    "-",
                    $payment_status
                );
            ?>

            <section class="appointment-card">

                <div class="card-heading">

                    <h3>🩺 Appointment Details</h3>

                    <span class="appointment-id">
                        #<?= e($row["appointment_id"]) ?>
                    </span>

                </div>

                <div class="appointment-details">

                    <div class="detail">
                        <strong>Doctor Name</strong>
                        <div class="detail-value">
                            <?= e($row["doctor_name"]) ?>
                        </div>
                    </div>

                    <div class="detail">
                        <strong>Specialization</strong>
                        <div class="detail-value">
                            <?= e($row["specialization"]) ?>
                        </div>
                    </div>

                    <div class="detail">
                        <strong>Appointment Date</strong>
                        <div class="detail-value">
                            <?= e($row["appointment_date"]) ?>
                        </div>
                    </div>

                    <div class="detail">
                        <strong>Appointment Time</strong>
                        <div class="detail-value">
                            <?= e($row["appointment_time"]) ?>
                        </div>
                    </div>

                    <div class="detail">
                        <strong>Token Number</strong>
                        <div class="detail-value">
                            <?= e($row["token_number"]) ?>
                        </div>
                    </div>

                    <div class="detail">
                        <strong>Consultation Fee</strong>
                        <div class="detail-value">
                            LKR <?= number_format(
                                (float)$row["consultation_fee"],
                                2
                            ) ?>
                        </div>
                    </div>

                    <div class="detail">
                        <strong>Appointment Status</strong>
                        <div class="detail-value">
                            <span class="status <?= e($appointment_status) ?>">
                                <?= e($appointment_status) ?>
                            </span>
                        </div>
                    </div>

                    <div class="detail">
                        <strong>Payment Status</strong>
                        <div class="detail-value">
                            <span class="status <?= e($payment_class) ?>">
                                <?= e($payment_status) ?>
                            </span>
                        </div>
                    </div>

                </div>

                <!-- RESCHEDULE BUTTON AND FORM -->

                <?php if (
                    in_array($appointment_status, ["pending", "confirmed"], true)
                ): ?>

                    <div class="card-actions">

                        <button
                            type="button"
                            class="reschedule-button"
                            onclick="toggleReschedule(<?= (int)$row['appointment_id'] ?>)">
                            ↻ Reschedule
                        </button>

                    </div>

                    <form
                        method="POST"
                        class="reschedule-form"
                        id="reschedule-<?= (int)$row['appointment_id'] ?>"
                        style="display:none;"
                        onsubmit="return confirm('Are you sure you want to reschedule this appointment?');">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= e($_SESSION["csrf_token"]) ?>">

                        <input
                            type="hidden"
                            name="appointment_id"
                            value="<?= (int)$row["appointment_id"] ?>">

                        <div class="reschedule-field">

                            <label>New Appointment Date</label>

                            <input
                                type="date"
                                name="new_date"
                                min="<?= date("Y-m-d") ?>"
                                required>

                        </div>

                        <div class="reschedule-field">

                            <label>New Appointment Time</label>

                            <select name="new_time" required>
                                <option value="">Select Time</option>
                                <option value="09:00">09:00 AM</option>
                                <option value="10:00">10:00 AM</option>
                                <option value="11:00">11:00 AM</option>
                                <option value="12:00">12:00 PM</option>
                                <option value="14:00">02:00 PM</option>
                                <option value="15:00">03:00 PM</option>
                                <option value="16:00">04:00 PM</option>
                            </select>

                        </div>

                        <button
                            type="submit"
                            name="reschedule_appointment"
                            class="reschedule-submit">
                            Confirm Reschedule
                        </button>

                        <div class="reschedule-note">
                            Your existing payment will remain unchanged.
                            A new token number will be assigned for the selected date.
                        </div>

                    </form>

                <?php endif; ?>

                <!-- CANCEL BUTTON -->

                <?php if (
                    $appointment_status === "pending" &&
                    $payment_status !== "paid"
                ): ?>

                    <div class="card-actions">

                        <form method="POST"
                            onsubmit="return confirm('Are you sure you want to cancel this appointment?');">

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= e($_SESSION["csrf_token"]) ?>">

                            <input
                                type="hidden"
                                name="appointment_id"
                                value="<?= e($row["appointment_id"]) ?>">

                            <button
                                type="submit"
                                name="cancel_appointment"
                                class="cancel-button">

                                ✕ Cancel Appointment

                            </button>

                        </form>

                    </div>

                <?php endif; ?>

            </section>

        <?php endwhile; ?>

    <?php else: ?>

        <section class="empty-card">

            <div class="empty-icon">🩺</div>

            <h3>No Appointments Found</h3>

            <p>
                You have not booked any appointments yet.
                Find a doctor and schedule your first consultation.
            </p>

            <a href="doctors.php" class="primary-link">
                Find a Doctor →
            </a>

        </section>

    <?php endif; ?>

    <footer class="footer">
        <span>© <?= date("Y") ?> City Care Hospital. All rights reserved.</span>
        <span>✚ Compassion • Care • Cure</span>
    </footer>

</main>

<script>
(function () {

    const KEY = "citycare_theme";

    function applyTheme(theme) {

        const selected = theme === "dark" ? "dark" : "light";

        document.documentElement.setAttribute("data-theme", selected);

        const button = document.getElementById("themeToggle");

        if (button) {
            button.textContent = selected === "dark" ? "☀️" : "🌙";

            button.title = selected === "dark"
                ? "Switch to light mode"
                : "Switch to dark mode";
        }

        try {
            localStorage.setItem(KEY, selected);
        } catch (error) {}
    }

    window.toggleTheme = function () {

        const current =
            document.documentElement.getAttribute("data-theme") || "light";

        applyTheme(current === "dark" ? "light" : "dark");
    };

    let saved = "light";

    try {
        saved = localStorage.getItem(KEY) || "light";
    } catch (error) {}

    applyTheme(saved);

})();

/* RESCHEDULE FORM TOGGLE */

function toggleReschedule(appointmentId) {

    const form = document.getElementById(
        "reschedule-" + appointmentId
    );

    if (!form) return;

    form.style.display =
        form.style.display === "none" ? "flex" : "none";
}
</script>

</body>
</html>

<?php
$conn->close();
?>
