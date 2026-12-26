
<?php
session_start();

/* ==========================================
   1. PATIENT LOGIN CHECK
========================================== */

if (!isset($_SESSION["patient_id"]) || (int)$_SESSION["patient_id"] <= 0) {
    header("Location: index.php");
    exit();
}

/* ==========================================
   2. DATABASE CONNECTION
========================================== */

$conn = new mysqli(
    "127.0.0.1",
    "root",
    "",
    "hospital_db",
    3307
);

if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}

$conn->set_charset("utf8mb4");

$patient_id = (int)$_SESSION["patient_id"];

/* ==========================================
   3. HELPER FUNCTION
========================================== */

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

/* ==========================================
   4. GOOGLE SHEETS APPOINTMENT SYNC
========================================== */

require_once __DIR__ . '/google_sheets_config.php';

function syncAppointmentToGoogleSheet($values) {

    $data = [
        'token' => GOOGLE_SHEETS_TOKEN,
        'sheet' => 'Appointments',
        'values' => $values
    ];

    $ch = curl_init(GOOGLE_SHEETS_URL);

    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($data),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 30
    ]);

    $response = curl_exec($ch);
    $curlError = curl_error($ch);

    if ($response === false || trim($response) !== "Success") {
        error_log(
            "Appointment Google Sheets sync failed: " .
            $curlError . " Response: " . $response
        );
    }

    curl_close($ch);
}

/* ==========================================
   5. CSRF TOKEN
========================================== */

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$message = "";
$message_type = "";

/* ==========================================
   6. GET DOCTOR ID
========================================== */

$doctor_id = (int)(
    $_POST["doctor_id"]
    ?? $_GET["doctor_id"]
    ?? 0
);

if ($doctor_id <= 0) {
    die("Invalid doctor selection. Please select a doctor again.");
}

/* ==========================================
   7. GET PATIENT DETAILS
========================================== */

$stmt = $conn->prepare("
    SELECT patient_id, full_name, email, phone
    FROM patients
    WHERE patient_id = ?
");

if (!$stmt) {
    die("Patient query error: " . $conn->error);
}

$stmt->bind_param("i", $patient_id);
$stmt->execute();

$patient = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$patient) {
    die("Patient details not found. Please check your patient account.");
}

/* ==========================================
   8. GET DOCTOR DETAILS
========================================== */

$stmt = $conn->prepare("
    SELECT
        doctor_id,
        doctor_name,
        specialization,
        available_days,
        consultation_fee
    FROM doctors
    WHERE doctor_id = ?
      AND status = 'active'
");

if (!$stmt) {
    die("Doctor query error: " . $conn->error);
}

$stmt->bind_param("i", $doctor_id);
$stmt->execute();

$doctor = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$doctor) {
    die("Doctor not found or currently unavailable.");
}

/* ==========================================
   9. AVAILABLE APPOINTMENT TIMES
========================================== */

$available_times = [
    "09:00",
    "10:00",
    "11:00",
    "12:00",
    "14:00",
    "15:00",
    "16:00"
];

/* ==========================================
   10. CHECK DOCTOR AVAILABLE DAYS
========================================== */

function isDoctorAvailable($available_days, $selected_date) {

    $day_name = strtolower(date("l", strtotime($selected_date)));

    $days = preg_split(
        '/[,;|]+/',
        strtolower((string)$available_days)
    );

    $days = array_map("trim", $days);

    $short_day = substr($day_name, 0, 3);

    foreach ($days as $day) {

        if ($day === $day_name || $day === $short_day) {
            return true;
        }
    }

    return false;
}

/* ==========================================
   11. BOOK APPOINTMENT
========================================== */

if (
    $_SERVER["REQUEST_METHOD"] === "POST"
    && isset($_POST["book_appointment"])
) {

    $csrf_token = $_POST["csrf_token"] ?? "";

    $appointment_date = trim(
        $_POST["appointment_date"] ?? ""
    );

    $appointment_time = trim(
        $_POST["appointment_time"] ?? ""
    );

    if (
        !is_string($csrf_token) ||
        !hash_equals($_SESSION["csrf_token"], $csrf_token)
    ) {

        $message = "Invalid request. Please refresh and try again.";
        $message_type = "error";

    } else {

        $date_object = DateTime::createFromFormat(
            "Y-m-d",
            $appointment_date
        );

        if (
            !$date_object ||
            $date_object->format("Y-m-d") !== $appointment_date
        ) {

            $message = "Please select a valid appointment date.";
            $message_type = "error";

        } elseif ($appointment_date < date("Y-m-d")) {

            $message = "Past dates are not allowed.";
            $message_type = "error";

        } elseif (!in_array($appointment_time, $available_times, true)) {

            $message = "Please select a valid appointment time.";
            $message_type = "error";

        } elseif (
            !isDoctorAvailable(
                $doctor["available_days"],
                $appointment_date
            )
        ) {

            $message = "This doctor is not available on the selected day.";
            $message_type = "error";

        } else {

            $transaction_started = false;

            try {

                $conn->begin_transaction();
                $transaction_started = true;

                $stmt = $conn->prepare("
                    SELECT doctor_id
                    FROM doctors
                    WHERE doctor_id = ?
                      AND status = 'active'
                    FOR UPDATE
                ");

                if (!$stmt) {
                    throw new Exception($conn->error);
                }

                $stmt->bind_param("i", $doctor_id);
                $stmt->execute();

                $locked_doctor = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$locked_doctor) {
                    throw new Exception(
                        "Doctor is currently unavailable."
                    );
                }

                $stmt = $conn->prepare("
                    SELECT appointment_id
                    FROM appointments
                    WHERE doctor_id = ?
                      AND appointment_date = ?
                      AND appointment_time = ?
                      AND status != 'cancelled'
                    LIMIT 1
                ");

                if (!$stmt) {
                    throw new Exception($conn->error);
                }

                $stmt->bind_param(
                    "iss",
                    $doctor_id,
                    $appointment_date,
                    $appointment_time
                );

                $stmt->execute();

                $existing_booking = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if ($existing_booking) {
                    throw new Exception(
                        "This appointment slot is already booked. Please select another time."
                    );
                }

                $stmt = $conn->prepare("
                    SELECT COALESCE(MAX(token_number), 0) + 1 AS next_token
                    FROM appointments
                    WHERE doctor_id = ?
                      AND appointment_date = ?
                ");

                if (!$stmt) {
                    throw new Exception($conn->error);
                }

                $stmt->bind_param(
                    "is",
                    $doctor_id,
                    $appointment_date
                );

                $stmt->execute();

                $token_result = $stmt->get_result()->fetch_assoc();

                $token_number = (int)$token_result["next_token"];

                $stmt->close();

                $appointment_status = "pending";

                $stmt = $conn->prepare("
                    INSERT INTO appointments
                    (
                        patient_id,
                        doctor_id,
                        appointment_date,
                        appointment_time,
                        token_number,
                        status
                    )
                    VALUES (?, ?, ?, ?, ?, ?)
                ");

                if (!$stmt) {
                    throw new Exception($conn->error);
                }

                $stmt->bind_param(
                    "iissis",
                    $patient_id,
                    $doctor_id,
                    $appointment_date,
                    $appointment_time,
                    $token_number,
                    $appointment_status
                );

                if (!$stmt->execute()) {
                    throw new Exception($stmt->error);
                }

                $new_appointment_id = $conn->insert_id;

                $stmt->close();

                if ($new_appointment_id <= 0) {
                    throw new Exception("Appointment ID was not generated.");
                }

                $conn->commit();
                $transaction_started = false;

                /* ==========================================
                   GOOGLE SHEETS APPOINTMENT SYNC
                ========================================== */

                try {

                    syncAppointmentToGoogleSheet([
                        $new_appointment_id,
                        $patient["patient_id"],
                        $patient["full_name"],
                        $patient["email"],
                        $patient["phone"],
                        $doctor["doctor_id"],
                        $doctor["doctor_name"],
                        $doctor["specialization"],
                        $appointment_date,
                        $appointment_time,
                        $token_number,
                        $appointment_status
                    ]);

                } catch (Throwable $e) {

                    error_log(
                        "Appointment Google Sheets error: " .
                        $e->getMessage()
                    );
                }

                header(
                    "Location: payment.php?appointment_id=" .
                    $new_appointment_id
                );

                exit();

            } catch (Throwable $error) {

                if ($transaction_started) {
                    $conn->rollback();
                }

                error_log("Appointment booking error: " . $error->getMessage());

                $message = $error->getMessage();
                $message_type = "error";
            }
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Book Appointment | City Care Hospital</title>

<link rel="stylesheet" href="assets/citycare_theme.css?v=102">

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>

:root {
    --bg: #071526;
    --panel: rgba(17, 38, 59, .78);
    --panel2: rgba(24, 49, 70, .72);
    --border: rgba(148, 190, 207, .16);
    --text: #edf8fc;
    --muted: #91aabd;
    --teal: #23d6c1;
    --teal-dark: #0ca99b;
    --danger: #ff7e88;
    --shadow: 0 22px 60px rgba(0,0,0,.22);
}

body.light-theme {
    --bg: #edf5f8;
    --panel: rgba(255,255,255,.82);
    --panel2: rgba(240,248,250,.9);
    --border: rgba(29, 78, 99, .13);
    --text: #102d40;
    --muted: #627d8c;
    --shadow: 0 22px 60px rgba(24,64,80,.10);
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    min-height: 100vh;
    font-family: 'DM Sans', sans-serif;
    background:
        radial-gradient(ellipse at 75% 10%, rgba(17,190,177,.13), transparent 34%),
        radial-gradient(ellipse at 10% 80%, rgba(34,103,160,.17), transparent 35%),
        var(--bg);
    color: var(--text);
    transition: background .3s, color .3s;
}

a {
    text-decoration: none;
    color: inherit;
}

.layout {
    display: flex;
    min-height: 100vh;
}

.sidebar {
    width: 255px;
    flex-shrink: 0;
    padding: 27px 18px;
    background: rgba(5, 19, 34, .82);
    border-right: 1px solid rgba(148,190,207,.13);
    display: flex;
    flex-direction: column;
    position: fixed;
    inset: 0 auto 0 0;
    z-index: 10;
    backdrop-filter: blur(22px);
}

.light-theme .sidebar {
    background: rgba(255,255,255,.9);
    border-right-color: var(--border);
}

.brand {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 5px 8px 32px;
}

.brand-logo {
    width: 43px;
    height: 43px;
    border-radius: 14px;
    display: grid;
    place-items: center;
    color: #052c35;
    background: linear-gradient(135deg, #5ff3d8, #17b7b3);
    font-size: 23px;
    font-weight: 800;
    box-shadow: 0 8px 25px rgba(35,214,193,.22);
}

.brand-name {
    font-family: Manrope, sans-serif;
    font-size: 16px;
    font-weight: 800;
}

.brand-sub {
    color: var(--muted);
    font-size: 10px;
    letter-spacing: 1.7px;
    margin-top: 3px;
}

.nav-label {
    padding: 12px 12px 9px;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.7px;
    color: var(--muted);
}

.nav-link {
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 13px 14px;
    border-radius: 12px;
    color: var(--muted);
    font-size: 13px;
    font-weight: 600;
    margin: 3px 0;
    transition: .25s;
}

.nav-link:hover,
.nav-link.active {
    color: var(--teal);
    background: rgba(35,214,193,.11);
}

.nav-icon {
    font-size: 18px;
    width: 22px;
    text-align: center;
}

.sidebar-bottom {
    margin-top: auto;
}

.help-card {
    padding: 16px;
    background: rgba(35,214,193,.08);
    border: 1px solid rgba(35,214,193,.17);
    border-radius: 15px;
    margin: 15px 3px;
}

.help-card strong {
    display: block;
    font-size: 12px;
    margin-bottom: 6px;
}

.help-card p {
    font-size: 11px;
    line-height: 1.6;
    color: var(--muted);
}

.main {
    width: calc(100% - 255px);
    margin-left: 255px;
    padding: 28px 38px 45px;
    max-width: 1600px;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 35px;
}

.breadcrumb {
    color: var(--muted);
    font-size: 12px;
}

.breadcrumb span {
    color: var(--teal);
}

.top-right {
    display: flex;
    align-items: center;
    gap: 12px;
}

.theme-toggle {
    border: 1px solid var(--border);
    background: var(--panel);
    color: var(--text);
    width: 43px;
    height: 43px;
    border-radius: 13px;
    cursor: pointer;
    font-size: 19px;
}

.patient-chip {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 7px 13px 7px 7px;
    border: 1px solid var(--border);
    background: var(--panel);
    border-radius: 30px;
    font-size: 12px;
    font-weight: 700;
}

.patient-avatar {
    width: 31px;
    height: 31px;
    border-radius: 50%;
    background: linear-gradient(135deg,#1acbb9,#1689a8);
    display: grid;
    place-items: center;
    color: #032a34;
    font-weight: 800;
}

.page-heading {
    margin-bottom: 27px;
}

.eyebrow {
    color: var(--teal);
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 2px;
    margin-bottom: 10px;
}

.page-heading h1 {
    font-family: Manrope, sans-serif;
    font-size: clamp(25px, 3vw, 35px);
    font-weight: 800;
    letter-spacing: -1px;
}

.page-heading p {
    color: var(--muted);
    font-size: 13px;
    margin-top: 9px;
    line-height: 1.7;
}

.booking-layout {
    display: grid;
    grid-template-columns: minmax(0, 1.45fr) minmax(260px, .75fr);
    gap: 23px;
    align-items: start;
}

.panel {
    background: var(--panel);
    border: 1px solid var(--border);
    border-radius: 21px;
    box-shadow: var(--shadow);
    backdrop-filter: blur(20px);
}

.form-panel {
    padding: 29px;
}

.panel-title {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 25px;
}

.panel-icon {
    width: 43px;
    height: 43px;
    border-radius: 13px;
    display: grid;
    place-items: center;
    background: rgba(35,214,193,.12);
    color: var(--teal);
    font-size: 21px;
}

.panel-title h2 {
    font-family: Manrope, sans-serif;
    font-size: 17px;
}

.panel-title p {
    font-size: 11px;
    color: var(--muted);
    margin-top: 4px;
}

.form-group {
    margin-bottom: 21px;
}

.form-group label {
    display: block;
    font-size: 12px;
    font-weight: 700;
    margin-bottom: 9px;
}

.form-group input,
.form-group select {
    width: 100%;
    min-height: 49px;
    padding: 13px 15px;
    border-radius: 11px;
    border: 1px solid var(--border);
    background: var(--panel2);
    color: var(--text);
    font-family: inherit;
    font-size: 13px;
    outline: none;
    transition: .2s;
}

.form-group input:focus,
.form-group select:focus {
    border-color: var(--teal);
    box-shadow: 0 0 0 3px rgba(35,214,193,.10);
}

.form-group input::-webkit-calendar-picker-indicator {
    cursor: pointer;
}

.form-group select option {
    background: #10283c;
    color: white;
}

.form-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 17px;
}

.submit-btn {
    width: 100%;
    min-height: 52px;
    border: 0;
    border-radius: 12px;
    background: linear-gradient(110deg, #20cbb9, #0a9e9e);
    color: #032a34;
    font-family: inherit;
    font-size: 14px;
    font-weight: 800;
    cursor: pointer;
    transition: .25s;
    box-shadow: 0 9px 25px rgba(25,197,181,.18);
}

.submit-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 13px 30px rgba(25,197,181,.28);
}

.message {
    padding: 14px 16px;
    border-radius: 11px;
    margin-bottom: 20px;
    font-size: 12px;
    line-height: 1.6;
}

.message.error {
    background: rgba(255,91,105,.12);
    border: 1px solid rgba(255,91,105,.24);
    color: var(--danger);
}

.doctor-panel {
    padding: 25px;
    position: relative;
    overflow: hidden;
}

.doctor-panel:before {
    content: "";
    position: absolute;
    width: 180px;
    height: 180px;
    border-radius: 50%;
    background: rgba(35,214,193,.08);
    filter: blur(45px);
    top: -75px;
    right: -65px;
}

.doctor-top {
    position: relative;
    display: flex;
    align-items: center;
    gap: 14px;
    padding-bottom: 22px;
    border-bottom: 1px solid var(--border);
}

.doctor-avatar {
    width: 58px;
    height: 58px;
    flex-shrink: 0;
    border-radius: 18px;
    background: linear-gradient(135deg, #1b9d9e, #25dfc4);
    display: grid;
    place-items: center;
    color: #042b35;
    font-size: 27px;
}

.doctor-top h3 {
    font-size: 15px;
    line-height: 1.5;
}

.doctor-top p {
    color: var(--teal);
    font-size: 11px;
    margin-top: 4px;
}

.info-list {
    padding: 20px 0;
}

.info-item {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
    padding: 11px 0;
    border-bottom: 1px solid var(--border);
    font-size: 11px;
}

.info-item:last-child {
    border-bottom: 0;
}

.info-item span {
    color: var(--muted);
}

.info-item strong {
    text-align: right;
    max-width: 58%;
    line-height: 1.5;
}

.fee-box {
    padding: 18px;
    border-radius: 15px;
    background: rgba(35,214,193,.09);
    border: 1px solid rgba(35,214,193,.2);
}

.fee-box span {
    color: var(--muted);
    font-size: 11px;
}

.fee-box strong {
    display: block;
    color: var(--teal);
    font-family: Manrope, sans-serif;
    font-size: 25px;
    margin-top: 7px;
}

.secure-note {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    margin-top: 19px;
    padding: 14px;
    border-radius: 12px;
    background: var(--panel2);
    color: var(--muted);
    font-size: 11px;
    line-height: 1.6;
}

.secure-note span {
    color: var(--teal);
    font-size: 17px;
}

.footer-note {
    text-align: center;
    color: var(--muted);
    font-size: 11px;
    margin-top: 25px;
    line-height: 1.7;
}

@media(max-width: 1050px) {
    .main {
        padding: 25px;
    }

    .booking-layout {
        grid-template-columns: 1fr;
    }

    .doctor-panel {
        order: -1;
    }
}

@media(max-width: 700px) {
    .sidebar {
        width: 70px;
        padding: 20px 9px;
    }

    .brand {
        justify-content: center;
        padding: 5px 0 25px;
    }

    .brand-text,
    .nav-label,
    .nav-link .nav-text,
    .help-card {
        display: none;
    }

    .nav-link {
        justify-content: center;
        padding: 14px 5px;
    }

    .nav-icon {
        font-size: 20px;
    }

    .main {
        width: calc(100% - 70px);
        margin-left: 70px;
        padding: 20px 14px 35px;
    }

    .topbar {
        margin-bottom: 25px;
    }

    .patient-chip .patient-name {
        display: none;
    }

    .form-panel,
    .doctor-panel {
        padding: 20px;
    }

    .form-row {
        grid-template-columns: 1fr;
        gap: 0;
    }

    .page-heading h1 {
        font-size: 25px;
    }
}

@media(max-width: 390px) {
    .main {
        padding-left: 10px;
        padding-right: 10px;
    }

    .patient-chip {
        padding-right: 7px;
    }
}

</style>

</head>

<body>

<div class="layout">

    <aside class="sidebar">

        <div class="brand">
            <div class="brand-logo">✚</div>
            <div class="brand-text">
                <div class="brand-name">CITY CARE</div>
                <div class="brand-sub">HOSPITAL</div>
            </div>
        </div>

        <div class="nav-label">MAIN MENU</div>

        <a href="patient_dashboard.php" class="nav-link">
            <span class="nav-icon">⌂</span>
            <span class="nav-text">Dashboard</span>
        </a>

        <a href="doctors.php" class="nav-link">
            <span class="nav-icon">⚕</span>
            <span class="nav-text">Our Doctors</span>
        </a>

        <a href="book_appointment.php?doctor_id=<?= e($doctor_id) ?>" class="nav-link active">
            <span class="nav-icon">＋</span>
            <span class="nav-text">Book Appointment</span>
        </a>

        <a href="my_appointment.php" class="nav-link">
            <span class="nav-icon">▣</span>
            <span class="nav-text">My Appointments</span>
        </a>

        <div class="sidebar-bottom">

            <div class="help-card">
                <strong>Need Assistance?</strong>
                <p>Contact City Care Hospital for appointment support.</p>
            </div>

            <a href="logout.php" class="nav-link">
                <span class="nav-icon">⇥</span>
                <span class="nav-text">Logout</span>
            </a>

        </div>

    </aside>

    <main class="main">

        <div class="topbar">

            <div class="breadcrumb">
                Patient Portal / <span>Book Appointment</span>
            </div>

            <div class="top-right">

                <button
                    type="button"
                    class="theme-toggle"
                    id="themeToggle"
                    aria-label="Toggle dark and light theme"
                    title="Change theme"
                >☀</button>

                <div class="patient-chip">
                    <div class="patient-avatar">
                        <?= e(strtoupper(substr($patient["full_name"], 0, 1))) ?>
                    </div>
                    <span class="patient-name"><?= e($patient["full_name"]) ?></span>
                </div>

            </div>

        </div>

        <section class="page-heading">

            <div class="eyebrow">YOUR HEALTH, OUR PRIORITY</div>

            <h1>Book Your Appointment</h1>

            <p>
                Schedule your consultation with our medical specialists.
                Choose a convenient date and available time.
            </p>

        </section>

        <div class="booking-layout">

            <section class="panel form-panel">

                <div class="panel-title">

                    <div class="panel-icon">▣</div>

                    <div>
                        <h2>Appointment Details</h2>
                        <p>Complete the details below to continue.</p>
                    </div>

                </div>

                <?php if ($message !== ""): ?>

                    <div class="message <?= e($message_type) ?>">
                        <?= e($message) ?>
                    </div>

                <?php endif; ?>

                <form method="POST" action="book_appointment.php">

                    <input
                        type="hidden"
                        name="doctor_id"
                        value="<?= e($doctor_id) ?>"
                    >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($_SESSION["csrf_token"]) ?>"
                    >

                    <div class="form-row">

                        <div class="form-group">

                            <label for="appointment_date">Appointment Date</label>

                            <input
                                type="date"
                                id="appointment_date"
                                name="appointment_date"
                                min="<?= date("Y-m-d") ?>"
                                value="<?= e($_POST["appointment_date"] ?? "") ?>"
                                required
                            >

                        </div>

                        <div class="form-group">

                            <label for="appointment_time">Appointment Time</label>

                            <select
                                id="appointment_time"
                                name="appointment_time"
                                required
                            >

                                <option value="">Select a time</option>

                                <?php foreach ($available_times as $time): ?>

                                    <option
                                        value="<?= e($time) ?>"
                                        <?= (
                                            ($_POST["appointment_time"] ?? "") === $time
                                        ) ? "selected" : "" ?>
                                    >
                                        <?= date("h:i A", strtotime($time)) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                    </div>

                    <button
                        type="submit"
                        name="book_appointment"
                        class="submit-btn"
                    >
                        Continue to Payment &nbsp; →
                    </button>

                </form>

                <div class="footer-note">
                    Your appointment will be confirmed only after successful payment verification.
                </div>

            </section>

            <aside class="panel doctor-panel">

                <div class="panel-title">

                    <div class="panel-icon">⚕</div>

                    <div>
                        <h2>Selected Doctor</h2>
                        <p>Your consultation information</p>
                    </div>

                </div>

                <div class="doctor-top">

                    <div class="doctor-avatar">⚕</div>

                    <div>
                        <h3><?= e($doctor["doctor_name"]) ?></h3>
                        <p><?= e($doctor["specialization"]) ?></p>
                    </div>

                </div>

                <div class="info-list">

                    <div class="info-item">
                        <span>Patient Name</span>
                        <strong><?= e($patient["full_name"]) ?></strong>
                    </div>

                    <div class="info-item">
                        <span>Available Days</span>
                        <strong><?= e($doctor["available_days"]) ?></strong>
                    </div>

                    <div class="info-item">
                        <span>Patient Email</span>
                        <strong><?= e($patient["email"]) ?></strong>
                    </div>

                    <div class="info-item">
                        <span>Patient Phone</span>
                        <strong><?= e($patient["phone"]) ?></strong>
                    </div>

                </div>

                <div class="fee-box">

                    <span>Consultation Fee</span>

                    <strong>
                        LKR <?= number_format(
                            (float)$doctor["consultation_fee"],
                            2
                        ) ?>
                    </strong>

                </div>

                <div class="secure-note">
                    <span>🔒</span>
                    <div>
                        <strong>Secure Booking</strong><br>
                        Your appointment details are protected.
                        Payment is processed through the payment page.
                    </div>
                </div>

            </aside>

        </div>

    </main>

</div>

<script>

(function () {

    const body = document.body;
    const toggle = document.getElementById("themeToggle");

    function applyTheme(theme) {

        if (theme === "light") {
            body.classList.add("light-theme");
            toggle.textContent = "🌙";
        } else {
            body.classList.remove("light-theme");
            toggle.textContent = "☀";
        }
    }

    let savedTheme = localStorage.getItem("citycare_theme");

    if (!savedTheme) {
        savedTheme = "dark";
    }

    applyTheme(savedTheme);

    toggle.addEventListener("click", function () {

        const newTheme = body.classList.contains("light-theme")
            ? "dark"
            : "light";

        localStorage.setItem("citycare_theme", newTheme);
        applyTheme(newTheme);

    });

})();

</script>

</body>
</html>

<?php
$conn->close();
?>
