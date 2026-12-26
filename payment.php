<?php
session_start();

/* =====================================================
   1. PAYHERE CONFIGURATION
===================================================== */

require_once __DIR__ . "/payhere_config.php";

 define(
    "SITE_BASE_URL",
    "https://unit-flat-chorus-mixed.trycloudflare.com/hospital_booking"
);

define(
    "PAYHERE_NOTIFY_URL",
    "https://unit-flat-chorus-mixed.trycloudflare.com/hospital_booking/payment.php?action=notify"
);

define("PAYHERE_CURRENCY", "LKR");

/* =====================================================
   2. DATABASE CONNECTION
===================================================== */

require_once __DIR__ . "/db.php";

/* =====================================================
   3. HELPER FUNCTIONS
===================================================== */

function h($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function showMessage($title, $message)
{
    echo '<!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>' . h($title) . ' | City Care Hospital</title>
        <style>
            *{box-sizing:border-box}
            body{
                margin:0;min-height:100vh;padding:20px;
                display:grid;place-items:center;
                font-family:Arial,sans-serif;
                color:#edf8fc;background:#071526;
            }
            .box{
                width:100%;max-width:480px;padding:38px;
                border:1px solid rgba(148,190,207,.2);
                border-radius:22px;text-align:center;
                background:rgba(17,38,59,.9);
                box-shadow:0 25px 70px rgba(0,0,0,.3);
            }
            .symbol{
                width:65px;height:65px;margin:auto auto 20px;
                display:grid;place-items:center;border-radius:20px;
                background:rgba(35,214,193,.12);
                color:#23d6c1;font-size:30px;
            }
            h2{color:#23d6c1;margin-bottom:12px}
            p{line-height:1.7;color:#a9c0ce}
            a{
                display:inline-block;margin-top:18px;padding:13px 22px;
                border-radius:10px;background:#23d6c1;
                color:#062c34;text-decoration:none;font-weight:bold;
            }
        </style>
    </head>
    <body>
        <div class="box">
            <div class="symbol">✚</div>
            <h2>' . h($title) . '</h2>
            <p>' . h($message) . '</p>
            <a href="my_appointment.php">My Appointments</a>
        </div>
    </body>
    </html>';

    exit;
}

/* =====================================================
   4. PAYHERE NOTIFICATION
===================================================== */

if (
    isset($_GET["action"]) &&
    $_GET["action"] === "notify"
) {

    if ($_SERVER["REQUEST_METHOD"] !== "POST") {
        http_response_code(405);
        exit("Method not allowed");
    }

    $merchant_id = $_POST["merchant_id"] ?? "";
    $order_id = $_POST["order_id"] ?? "";
    $payhere_amount = $_POST["payhere_amount"] ?? "";
    $payhere_currency = $_POST["payhere_currency"] ?? "";
    $status_code = $_POST["status_code"] ?? "";
    $md5sig = $_POST["md5sig"] ?? "";
    $payment_id = $_POST["payment_id"] ?? "";

    if (
        $merchant_id === "" ||
        $order_id === "" ||
        $payhere_amount === "" ||
        $payhere_currency === "" ||
        $status_code === "" ||
        $md5sig === ""
    ) {
        http_response_code(400);
        exit("Missing payment information");
    }

    if ($merchant_id !== PAYHERE_MERCHANT_ID) {
        http_response_code(400);
        exit("Invalid merchant");
    }

    if (
        $payhere_currency !== PAYHERE_CURRENCY ||
        !is_numeric($payhere_amount) ||
        !is_numeric($status_code)
    ) {
        http_response_code(400);
        exit("Invalid payment data");
    }

    /* Verify PayHere signature */

    $local_md5sig = strtoupper(
        md5(
            $merchant_id .
            $order_id .
            $payhere_amount .
            $payhere_currency .
            $status_code .
            strtoupper(md5(PAYHERE_MERCHANT_SECRET))
        )
    );

    if (
        !hash_equals(
            $local_md5sig,
            strtoupper($md5sig)
        )
    ) {
        http_response_code(400);
        exit("Invalid signature");
    }

    $status_code = (int)$status_code;

    $statusMap = [
        2  => "paid",
        0  => "pending",
        -1 => "cancelled",
        -2 => "failed",
        -3 => "chargedback"
    ];

    if (!isset($statusMap[$status_code])) {
        http_response_code(400);
        exit("Unknown payment status");
    }

    $payment_status = $statusMap[$status_code];

    $sendEmail = false;
    $appointment_id = 0;

    try {

        $conn->begin_transaction();

        $stmt = $conn->prepare(
            "SELECT
                payment_id,
                appointment_id,
                patient_id,
                amount,
                payment_status
             FROM payments
             WHERE order_id = ?
             FOR UPDATE"
        );

        $stmt->bind_param("s", $order_id);
        $stmt->execute();

        $payment = $stmt->get_result()->fetch_assoc();

        $stmt->close();

        if (!$payment) {
            throw new Exception("Payment not found");
        }

        $appointment_id = (int)$payment["appointment_id"];

        if (
            number_format((float)$payment["amount"], 2, ".", "") !==
            number_format((float)$payhere_amount, 2, ".", "")
        ) {
            throw new Exception("Amount mismatch");
        }

        /* Do not downgrade successful payments */

        if ($payment["payment_status"] !== "paid") {

            $stmt = $conn->prepare(
                "SELECT status
                 FROM appointments
                 WHERE appointment_id = ?
                 AND patient_id = ?
                 FOR UPDATE"
            );

            $stmt->bind_param(
                "ii",
                $payment["appointment_id"],
                $payment["patient_id"]
            );

            $stmt->execute();

            $appointment = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if (!$appointment) {
                throw new Exception("Appointment not found");
            }

            $stmt = $conn->prepare(
                "UPDATE payments
                 SET payment_status = ?,
                     payment_method = 'PayHere',
                     transaction_id =
                        IF(? = '', transaction_id, ?),
                     payment_date =
                        IF(? = 'paid', NOW(), payment_date)
                 WHERE payment_id = ?"
            );

            $stmt->bind_param(
                "ssssi",
                $payment_status,
                $payment_id,
                $payment_id,
                $payment_status,
                $payment["payment_id"]
            );

            $stmt->execute();
            $stmt->close();

            if (
                $payment_status === "paid" &&
                $appointment["status"] === "pending"
            ) {

                $stmt = $conn->prepare(
                    "UPDATE appointments
                     SET status = 'confirmed'
                     WHERE appointment_id = ?
                     AND patient_id = ?
                     AND status = 'pending'"
                );

                $stmt->bind_param(
                    "ii",
                    $payment["appointment_id"],
                    $payment["patient_id"]
                );

                $stmt->execute();

                if ($stmt->affected_rows === 1) {
                    $sendEmail = true;
                }

                $stmt->close();
            }
        }

        $conn->commit();

    } catch (Throwable $e) {

        $conn->rollback();

        error_log(
            "PayHere notification error: " . $e->getMessage()
        );

        http_response_code(400);
        exit("Notification processing failed");
    }

    /* =================================================
       5. CONFIRMATION EMAIL
    ================================================= */

    if ($sendEmail) {

        try {

            require_once __DIR__ . "/email_config.php";

            $stmt = $conn->prepare(
                "SELECT
                    p.full_name,
                    p.email,
                    d.doctor_name,
                    d.specialization,
                    a.appointment_date,
                    a.appointment_time,
                    a.token_number
                 FROM appointments a
                 INNER JOIN patients p
                    ON a.patient_id = p.patient_id
                 INNER JOIN doctors d
                    ON a.doctor_id = d.doctor_id
                 WHERE a.appointment_id = ?"
            );

            $stmt->bind_param("i", $appointment_id);
            $stmt->execute();

            $details = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if ($details && isset($mail)) {

                $mail->clearAddresses();

                $mail->addAddress(
                    $details["email"],
                    $details["full_name"]
                );

                $mail->isHTML(true);

                $mail->Subject =
                    "Appointment Payment Successful - City Care Hospital";

                $mail->Body = "
                    <h2>Payment Successful!</h2>
                    <p>Dear " . h($details["full_name"]) . ",</p>
                    <p>Your payment has been received successfully.
                    Your appointment is confirmed.</p>
                    <h3>Appointment Details</h3>
                    <p>
                        <strong>Doctor:</strong> " . h($details["doctor_name"]) . "<br>
                        <strong>Specialization:</strong> " . h($details["specialization"]) . "<br>
                        <strong>Date:</strong> " . h($details["appointment_date"]) . "<br>
                        <strong>Time:</strong> " . h($details["appointment_time"]) . "<br>
                        <strong>Token Number:</strong> " . h($details["token_number"]) . "
                    </p>
                    <p>Thank you for choosing City Care Hospital.</p>
                ";

                $mail->AltBody =
                    "Your payment was successful and your appointment is confirmed.";

                $mail->send();
            }

        } catch (Throwable $e) {

            error_log(
                "Confirmation email error: " . $e->getMessage()
            );
        }
    }

    http_response_code(200);
    exit("OK");
}

/* =====================================================
   6. PATIENT LOGIN CHECK
===================================================== */

if (!isset($_SESSION["patient_id"])) {
    header("Location: index.php");
    exit;
}

$patient_id = (int)$_SESSION["patient_id"];

/* =====================================================
   7. PAYMENT RETURN / CANCEL
===================================================== */

if (isset($_GET["payment"])) {

    $order_id = trim($_GET["order_id"] ?? "");

    if ($order_id === "") {
        showMessage(
            "Payment Status",
            "Payment information is missing."
        );
    }

    $stmt = $conn->prepare(
        "SELECT payment_status
         FROM payments
         WHERE order_id = ?
         AND patient_id = ?"
    );

    $stmt->bind_param("si", $order_id, $patient_id);
    $stmt->execute();

    $result = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    if (!$result) {
        showMessage(
            "Payment Status",
            "Payment record not found."
        );
    }

    if ($result["payment_status"] === "paid") {
        showMessage(
            "Payment Successful",
            "Your payment has been received successfully. Your appointment is confirmed."
        );
    }

    if ($_GET["payment"] === "cancel") {
        showMessage(
            "Payment Cancelled",
            "You cancelled the payment process. Your appointment has not been confirmed."
        );
    }

    if ($result["payment_status"] === "failed") {
        showMessage(
            "Payment Failed",
            "Your payment was not successful."
        );
    }

    showMessage(
        "Payment Processing",
        "Your payment is being verified. Please check My Appointments shortly."
    );
}

/* =====================================================
   8. GET APPOINTMENT ID
===================================================== */

$appointment_id = isset($_GET["appointment_id"])
    ? (int)$_GET["appointment_id"]
    : 0;

if ($appointment_id <= 0) {
    showMessage(
        "Invalid Appointment",
        "Appointment ID is missing."
    );
}

/* =====================================================
   9. GET APPOINTMENT DETAILS
===================================================== */

$stmt = $conn->prepare(
    "SELECT
        a.appointment_id,
        a.patient_id,
        a.status,
        a.appointment_date,
        a.appointment_time,
        a.token_number,
        p.full_name,
        p.email,
        p.phone,
        d.doctor_name,
        d.specialization,
        d.consultation_fee
     FROM appointments a
     INNER JOIN patients p
        ON a.patient_id = p.patient_id
     INNER JOIN doctors d
        ON a.doctor_id = d.doctor_id
     WHERE a.appointment_id = ?
     AND a.patient_id = ?"
);

$stmt->bind_param(
    "ii",
    $appointment_id,
    $patient_id
);

$stmt->execute();

$appointment = $stmt->get_result()->fetch_assoc();

$stmt->close();

if (!$appointment) {
    showMessage(
        "Appointment Not Found",
        "This appointment does not belong to your account."
    );
}

if ($appointment["status"] !== "pending") {
    showMessage(
        "Payment Not Available",
        "Payment is available only for pending appointments."
    );
}

/* =====================================================
   10. CONSULTATION FEE
===================================================== */

$amount = number_format(
    (float)$appointment["consultation_fee"],
    2,
    ".",
    ""
);

if ((float)$amount <= 0) {
    showMessage(
        "Invalid Consultation Fee",
        "Please contact the hospital."
    );
}

/* =====================================================
   11. CHECK EXISTING PAYMENT
===================================================== */

$stmt = $conn->prepare(
    "SELECT
        payment_id,
        order_id,
        payment_status
     FROM payments
     WHERE appointment_id = ?
     AND patient_id = ?
     ORDER BY payment_id DESC
     LIMIT 1"
);

$stmt->bind_param(
    "ii",
    $appointment_id,
    $patient_id
);

$stmt->execute();

$existingPayment = $stmt->get_result()->fetch_assoc();

$stmt->close();

if (
    $existingPayment &&
    $existingPayment["payment_status"] === "paid"
) {
    showMessage(
        "Payment Already Completed",
        "This appointment already has a successful payment."
    );
}

/* =====================================================
   12. CREATE OR REUSE PAYMENT
===================================================== */

if (
    $existingPayment &&
    $existingPayment["payment_status"] === "pending" &&
    !empty($existingPayment["order_id"])
) {

    $order_id = $existingPayment["order_id"];

} else {

    $order_id = "CC" . $appointment_id . "_" . time();

    $payment_method = "PayHere";
    $payment_status = "pending";

    $stmt = $conn->prepare(
        "INSERT INTO payments
            (
                appointment_id,
                patient_id,
                amount,
                payment_method,
                transaction_id,
                payment_status,
                order_id
            )
         VALUES (?, ?, ?, ?, NULL, ?, ?)"
    );

    $stmt->bind_param(
        "iidsss",
        $appointment_id,
        $patient_id,
        $amount,
        $payment_method,
        $payment_status,
        $order_id
    );

    if (!$stmt->execute()) {

        error_log("Payment insert error: " . $stmt->error);

        $stmt->close();

        showMessage(
            "Payment Error",
            "Unable to create payment record."
        );
    }

    $stmt->close();
}

/* =====================================================
   13. PREPARE PAYHERE CHECKOUT
===================================================== */

$merchant_id = PAYHERE_MERCHANT_ID;

$nameParts = preg_split(
    '/\s+/',
    trim($appointment["full_name"])
);

$first_name = $nameParts[0] ?? "Patient";

$last_name = count($nameParts) > 1
    ? implode(" ", array_slice($nameParts, 1))
    : "Patient";

$email = $appointment["email"];
$phone = $appointment["phone"];

$address = "City Care Hospital";
$city = "Colombo";
$country = "Sri Lanka";

$items =
    "Hospital Appointment - Dr. " .
    $appointment["doctor_name"];

$currency = PAYHERE_CURRENCY;

$hash = strtoupper(
    md5(
        $merchant_id .
        $order_id .
        number_format((float)$amount, 2, ".", "") .
        $currency .
        strtoupper(md5(PAYHERE_MERCHANT_SECRET))
    )
);

$return_url =
    SITE_BASE_URL .
    "/payment.php?payment=return&order_id=" .
    urlencode($order_id);

$cancel_url =
    SITE_BASE_URL .
    "/payment.php?payment=cancel&order_id=" .
    urlencode($order_id);

$notify_url = PAYHERE_NOTIFY_URL;

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Appointment Payment | City Care Hospital</title>

<link rel="stylesheet" href="assets/citycare_theme.css?v=103">

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>

:root {
    --bg:#071526;
    --panel:rgba(17,38,59,.82);
    --panel2:rgba(24,49,70,.72);
    --border:rgba(148,190,207,.16);
    --text:#edf8fc;
    --muted:#91aabd;
    --teal:#23d6c1;
    --shadow:0 22px 60px rgba(0,0,0,.22);
}

body.light-theme {
    --bg:#edf5f8;
    --panel:rgba(255,255,255,.88);
    --panel2:rgba(240,248,250,.95);
    --border:rgba(29,78,99,.13);
    --text:#102d40;
    --muted:#627d8c;
    --shadow:0 22px 60px rgba(24,64,80,.10);
}

* {
    margin:0;
    padding:0;
    box-sizing:border-box;
}

body {
    min-height:100vh;
    font-family:'DM Sans',sans-serif;
    color:var(--text);
    background:
        radial-gradient(ellipse at 75% 10%,rgba(17,190,177,.13),transparent 34%),
        radial-gradient(ellipse at 10% 80%,rgba(34,103,160,.17),transparent 35%),
        var(--bg);
    transition:background .3s,color .3s;
}

a {
    color:inherit;
    text-decoration:none;
}

.layout {
    display:flex;
    min-height:100vh;
}

.sidebar {
    width:255px;
    flex-shrink:0;
    padding:27px 18px;
    position:fixed;
    inset:0 auto 0 0;
    z-index:10;
    display:flex;
    flex-direction:column;
    background:rgba(5,19,34,.86);
    border-right:1px solid rgba(148,190,207,.13);
    backdrop-filter:blur(22px);
}

.light-theme .sidebar {
    background:rgba(255,255,255,.92);
    border-right-color:var(--border);
}

.brand {
    display:flex;
    align-items:center;
    gap:12px;
    padding:5px 8px 32px;
}

.brand-logo {
    width:43px;
    height:43px;
    border-radius:14px;
    display:grid;
    place-items:center;
    color:#052c35;
    background:linear-gradient(135deg,#5ff3d8,#17b7b3);
    font-size:23px;
    font-weight:800;
}

.brand-name {
    font-family:Manrope,sans-serif;
    font-size:16px;
    font-weight:800;
}

.brand-sub {
    color:var(--muted);
    font-size:10px;
    letter-spacing:1.7px;
    margin-top:3px;
}

.nav-label {
    padding:12px;
    color:var(--muted);
    font-size:10px;
    font-weight:800;
    letter-spacing:1.7px;
}

.nav-link {
    display:flex;
    align-items:center;
    gap:13px;
    padding:13px 14px;
    margin:3px 0;
    border-radius:12px;
    color:var(--muted);
    font-size:13px;
    font-weight:600;
    transition:.25s;
}

.nav-link:hover,
.nav-link.active {
    color:var(--teal);
    background:rgba(35,214,193,.11);
}

.nav-icon {
    width:22px;
    text-align:center;
    font-size:18px;
}

.sidebar-bottom {
    margin-top:auto;
}

.help-card {
    padding:16px;
    margin:15px 3px;
    border-radius:15px;
    background:rgba(35,214,193,.08);
    border:1px solid rgba(35,214,193,.17);
}

.help-card strong {
    display:block;
    font-size:12px;
    margin-bottom:6px;
}

.help-card p {
    color:var(--muted);
    font-size:11px;
    line-height:1.6;
}

.main {
    width:calc(100% - 255px);
    margin-left:255px;
    padding:28px 38px 45px;
    max-width:1600px;
}

.topbar {
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:15px;
    margin-bottom:35px;
}

.breadcrumb {
    color:var(--muted);
    font-size:12px;
}

.breadcrumb span {
    color:var(--teal);
}

.top-right {
    display:flex;
    align-items:center;
    gap:12px;
}

.theme-toggle {
    width:43px;
    height:43px;
    border:1px solid var(--border);
    border-radius:13px;
    background:var(--panel);
    color:var(--text);
    cursor:pointer;
    font-size:19px;
}

.patient-chip {
    display:flex;
    align-items:center;
    gap:10px;
    padding:7px 13px 7px 7px;
    border:1px solid var(--border);
    background:var(--panel);
    border-radius:30px;
    font-size:12px;
    font-weight:700;
}

.patient-avatar {
    width:31px;
    height:31px;
    border-radius:50%;
    background:linear-gradient(135deg,#1acbb9,#1689a8);
    display:grid;
    place-items:center;
    color:#032a34;
    font-weight:800;
}

.page-heading {
    margin-bottom:27px;
}

.eyebrow {
    color:var(--teal);
    font-size:11px;
    font-weight:800;
    letter-spacing:2px;
    margin-bottom:10px;
}

.page-heading h1 {
    font-family:Manrope,sans-serif;
    font-size:clamp(25px,3vw,35px);
    font-weight:800;
    letter-spacing:-1px;
}

.page-heading p {
    color:var(--muted);
    font-size:13px;
    margin-top:9px;
    line-height:1.7;
}

.payment-layout {
    display:grid;
    grid-template-columns:minmax(0,1.4fr) minmax(260px,.8fr);
    gap:23px;
    align-items:start;
}

.panel {
    background:var(--panel);
    border:1px solid var(--border);
    border-radius:21px;
    box-shadow:var(--shadow);
    backdrop-filter:blur(20px);
}

.payment-panel {
    padding:29px;
}

.panel-title {
    display:flex;
    align-items:center;
    gap:12px;
    margin-bottom:25px;
}

.panel-icon {
    width:43px;
    height:43px;
    border-radius:13px;
    display:grid;
    place-items:center;
    background:rgba(35,214,193,.12);
    color:var(--teal);
    font-size:21px;
}

.panel-title h2 {
    font-family:Manrope,sans-serif;
    font-size:17px;
}

.panel-title p {
    color:var(--muted);
    font-size:11px;
    margin-top:4px;
}

.detail-list {
    display:grid;
    grid-template-columns:1fr 1fr;
    gap:14px;
}

.detail-item {
    padding:15px;
    border:1px solid var(--border);
    border-radius:13px;
    background:var(--panel2);
    min-width:0;
}

.detail-item span {
    display:block;
    color:var(--muted);
    font-size:10px;
    margin-bottom:8px;
}

.detail-item strong {
    display:block;
    font-size:13px;
    line-height:1.5;
    overflow-wrap:anywhere;
}

.doctor-highlight {
    display:flex;
    align-items:center;
    gap:14px;
    padding:17px;
    border-radius:15px;
    background:rgba(35,214,193,.08);
    border:1px solid rgba(35,214,193,.16);
    margin-bottom:20px;
}

.doctor-avatar {
    width:53px;
    height:53px;
    flex-shrink:0;
    border-radius:16px;
    display:grid;
    place-items:center;
    background:linear-gradient(135deg,#1b9d9e,#25dfc4);
    color:#042b35;
    font-size:25px;
}

.doctor-highlight h3 {
    font-size:14px;
    line-height:1.5;
}

.doctor-highlight p {
    color:var(--teal);
    font-size:11px;
    margin-top:4px;
}

.token-box {
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:12px;
    margin-top:18px;
    padding:16px;
    border-radius:14px;
    background:var(--panel2);
    border:1px solid var(--border);
}

.token-box span {
    color:var(--muted);
    font-size:12px;
}

.token-box strong {
    color:var(--teal);
    font-family:Manrope,sans-serif;
    font-size:22px;
}

.summary-panel {
    padding:25px;
}

.amount-box {
    padding:22px;
    text-align:center;
    border-radius:16px;
    background:rgba(35,214,193,.09);
    border:1px solid rgba(35,214,193,.2);
}

.amount-box span {
    color:var(--muted);
    font-size:11px;
}

.amount-box strong {
    display:block;
    color:var(--teal);
    font-family:Manrope,sans-serif;
    font-size:27px;
    margin-top:9px;
    overflow-wrap:anywhere;
}

.payment-method {
    display:flex;
    align-items:center;
    gap:12px;
    margin:20px 0;
    padding:15px;
    border-radius:13px;
    border:1px solid var(--border);
    background:var(--panel2);
}

.payhere-logo {
    width:42px;
    height:42px;
    border-radius:12px;
    display:grid;
    place-items:center;
    color:#fff;
    background:#1473a8;
    font-size:17px;
    font-weight:800;
}

.payment-method strong {
    display:block;
    font-size:12px;
}

.payment-method span {
    display:block;
    color:var(--muted);
    font-size:10px;
    margin-top:4px;
}

.pay-button {
    width:100%;
    min-height:53px;
    border:0;
    border-radius:12px;
    background:linear-gradient(110deg,#20cbb9,#0a9e9e);
    color:#032a34;
    font-family:inherit;
    font-size:14px;
    font-weight:800;
    cursor:pointer;
    transition:.25s;
    box-shadow:0 9px 25px rgba(25,197,181,.18);
}

.pay-button:hover {
    transform:translateY(-2px);
    box-shadow:0 13px 30px rgba(25,197,181,.28);
}

.secure-note {
    display:flex;
    align-items:flex-start;
    gap:10px;
    margin-top:18px;
    padding:14px;
    border-radius:12px;
    background:var(--panel2);
    color:var(--muted);
    font-size:11px;
    line-height:1.7;
}

.secure-note span {
    color:var(--teal);
    font-size:17px;
}

.footer-note {
    text-align:center;
    color:var(--muted);
    font-size:11px;
    margin-top:25px;
    line-height:1.7;
}

@media(max-width:1050px) {
    .main{padding:25px}
    .payment-layout{grid-template-columns:1fr}
}

@media(max-width:700px) {
    .sidebar{width:70px;padding:20px 9px}
    .brand{justify-content:center;padding:5px 0 25px}
    .brand-text,.nav-label,.nav-link .nav-text,.help-card{display:none}
    .nav-link{justify-content:center;padding:14px 5px}
    .nav-icon{font-size:20px}
    .main{
        width:calc(100% - 70px);
        margin-left:70px;
        padding:20px 14px 35px
    }
    .topbar{margin-bottom:25px}
    .patient-chip .patient-name{display:none}
    .payment-panel,.summary-panel{padding:20px}
    .detail-list{grid-template-columns:1fr}
    .page-heading h1{font-size:25px}
}

@media(max-width:390px) {
    .main{padding-left:10px;padding-right:10px}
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

        <a href="my_appointment.php" class="nav-link">
            <span class="nav-icon">▣</span>
            <span class="nav-text">My Appointments</span>
        </a>

        <div class="sidebar-bottom">

            <div class="help-card">
                <strong>Secure Payment</strong>
                <p>Complete your consultation payment securely through PayHere.</p>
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
                Patient Portal / <span>Appointment Payment</span>
            </div>

            <div class="top-right">

                <button
                    type="button"
                    class="theme-toggle"
                    id="themeToggle"
                    aria-label="Toggle theme"
                    title="Change theme"
                >☀</button>

                <div class="patient-chip">
                    <div class="patient-avatar">
                        <?= h(strtoupper(substr($appointment["full_name"], 0, 1))) ?>
                    </div>
                    <span class="patient-name">
                        <?= h($appointment["full_name"]) ?>
                    </span>
                </div>

            </div>

        </div>

        <section class="page-heading">

            <div class="eyebrow">SECURE PAYMENT PORTAL</div>

            <h1>Complete Your Payment</h1>

            <p>
                Review your appointment details and proceed with your
                consultation fee payment.
            </p>

        </section>

        <div class="payment-layout">

            <section class="panel payment-panel">

                <div class="panel-title">

                    <div class="panel-icon">▣</div>

                    <div>
                        <h2>Appointment Summary</h2>
                        <p>Check your appointment information.</p>
                    </div>

                </div>

                <div class="doctor-highlight">

                    <div class="doctor-avatar">⚕</div>

                    <div>
                        <h3>Dr. <?= h($appointment["doctor_name"]) ?></h3>
                        <p><?= h($appointment["specialization"]) ?></p>
                    </div>

                </div>

                <div class="detail-list">

                    <div class="detail-item">
                        <span>Patient Name</span>
                        <strong><?= h($appointment["full_name"]) ?></strong>
                    </div>

                    <div class="detail-item">
                        <span>Patient Email</span>
                        <strong><?= h($appointment["email"]) ?></strong>
                    </div>

                    <div class="detail-item">
                        <span>Appointment Date</span>
                        <strong><?= h($appointment["appointment_date"]) ?></strong>
                    </div>

                    <div class="detail-item">
                        <span>Appointment Time</span>
                        <strong><?= h(date("h:i A", strtotime($appointment["appointment_time"]))) ?></strong>
                    </div>

                </div>

                <div class="token-box">
                    <span>Appointment Token Number</span>
                    <strong>#<?= h($appointment["token_number"]) ?></strong>
                </div>

                <div class="footer-note">
                    Keep your token number safe for your hospital visit.
                </div>

            </section>

            <aside class="panel summary-panel">

                <div class="panel-title">

                    <div class="panel-icon">₹</div>

                    <div>
                        <h2>Payment Summary</h2>
                        <p>Consultation fee details</p>
                    </div>

                </div>

                <div class="amount-box">

                    <span>Total Consultation Fee</span>

                    <strong>LKR <?= h($amount) ?></strong>

                </div>

                <div class="payment-method">

                    <div class="payhere-logo">P</div>

                    <div>
                        <strong>PayHere Secure Payment</strong>
                        <span>Sandbox payment gateway</span>
                    </div>

                </div>

                <form method="POST" action="<?= h(PAYHERE_SANDBOX_URL); ?>">

                    <input type="hidden" name="merchant_id" value="<?= h($merchant_id); ?>">
                    <input type="hidden" name="return_url" value="<?= h($return_url); ?>">
                    <input type="hidden" name="cancel_url" value="<?= h($cancel_url); ?>">
                    <input type="hidden" name="notify_url" value="<?= h($notify_url); ?>">
                    <input type="hidden" name="order_id" value="<?= h($order_id); ?>">
                    <input type="hidden" name="items" value="<?= h($items); ?>">
                    <input type="hidden" name="currency" value="<?= h($currency); ?>">
                    <input type="hidden" name="amount" value="<?= h($amount); ?>">
                    <input type="hidden" name="first_name" value="<?= h($first_name); ?>">
                    <input type="hidden" name="last_name" value="<?= h($last_name); ?>">
                    <input type="hidden" name="email" value="<?= h($email); ?>">
                    <input type="hidden" name="phone" value="<?= h($phone); ?>">
                    <input type="hidden" name="address" value="<?= h($address); ?>">
                    <input type="hidden" name="city" value="<?= h($city); ?>">
                    <input type="hidden" name="country" value="<?= h($country); ?>">
                    <input type="hidden" name="hash" value="<?= h($hash); ?>">

                    <button type="submit" class="pay-button">
                        🔒 Pay Now
                    </button>

                </form>

                <div class="secure-note">
                    <span>🔐</span>
                    <div>
                        <strong>Secure Transaction</strong><br>
                        Your payment is processed through PayHere.
                        Your appointment is confirmed only after
                        successful payment verification.
                    </div>
                </div>

                <div class="footer-note">
                    City Care Hospital · Your Health, Our Priority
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

    let savedTheme = localStorage.getItem("citycare_theme") || "dark";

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