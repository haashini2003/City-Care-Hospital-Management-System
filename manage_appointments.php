
<?php
session_start();

if (!isset($_SESSION["admin_id"])) {
    header("Location: admin.php");
    exit();
}

$conn = new mysqli("127.0.0.1", "root", "", "hospital_db", 3307);

if ($conn->connect_error) {
    die("Database connection failed.");
}

$conn->set_charset("utf8mb4");

date_default_timezone_set("Asia/Colombo");

if (empty($_SESSION["admin_csrf"])) {
    $_SESSION["admin_csrf"] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION["admin_csrf"];

$message = "";
$error = "";

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function redirectWith($type, $text) {
    header("Location: manage_appointments.php?" . $type . "=" . urlencode($text));
    exit();
}

/* =====================================================
   AVAILABLE DOCTOR TIMES
===================================================== */

$availableTimes = [
    "09:00:00",
    "10:00:00",
    "11:00:00",
    "12:00:00",
    "14:00:00",
    "15:00:00",
    "16:00:00"
];

/* =====================================================
   POST REQUESTS
===================================================== */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($csrf, $_POST["csrf_token"])
    ) {
        $error = "Security verification failed. Please refresh the page.";
    }

    /* ---------------------------------------------
       UPDATE APPOINTMENT STATUS
    --------------------------------------------- */

    elseif (isset($_POST["update_status"])) {

        $appointment_id = (int)($_POST["appointment_id"] ?? 0);
        $newStatus = trim($_POST["status"] ?? "");

        $allowedStatuses = ["pending", "approved", "cancelled"];

        if ($appointment_id <= 0 || !in_array($newStatus, $allowedStatuses, true)) {
            $error = "Invalid appointment information.";
        } else {

            try {

                $conn->begin_transaction();

                $stmt = $conn->prepare(
                    "SELECT appointment_id, status
                     FROM appointments
                     WHERE appointment_id = ?
                     FOR UPDATE"
                );

                $stmt->bind_param("i", $appointment_id);
                $stmt->execute();

                $appointment = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$appointment) {
                    throw new Exception("Appointment not found.");
                }

                $stmt = $conn->prepare(
                    "SELECT payment_status
                     FROM payments
                     WHERE appointment_id = ?
                     ORDER BY payment_id DESC
                     LIMIT 1
                     FOR UPDATE"
                );

                $stmt->bind_param("i", $appointment_id);
                $stmt->execute();

                $payment = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                $isPaid = $payment && $payment["payment_status"] === "paid";

                if (
                    $isPaid &&
                    in_array($newStatus, ["pending", "approved"], true)
                ) {
                    throw new Exception(
                        "This appointment is already paid and confirmed. It cannot be changed to Pending or Approved."
                    );
                }

                if (
                    $appointment["status"] === "confirmed" &&
                    $newStatus !== "cancelled"
                ) {
                    throw new Exception(
                        "A confirmed appointment can only be cancelled from this page."
                    );
                }

                $stmt = $conn->prepare(
                    "UPDATE appointments
                     SET status = ?
                     WHERE appointment_id = ?"
                );

                $stmt->bind_param("si", $newStatus, $appointment_id);

                if (!$stmt->execute()) {
                    throw new Exception("Unable to update appointment.");
                }

                $stmt->close();

                $conn->commit();

                redirectWith("success", "Appointment status updated successfully.");

            } catch (Throwable $e) {

                $conn->rollback();
                $error = $e->getMessage();
            }
        }
    }

    /* ---------------------------------------------
       RESCHEDULE APPOINTMENT
    --------------------------------------------- */

    elseif (isset($_POST["reschedule_appointment"])) {

        $appointment_id = (int)($_POST["appointment_id"] ?? 0);
        $newDate = trim($_POST["new_date"] ?? "");
        $newTime = trim($_POST["new_time"] ?? "");

        $dateObject = DateTime::createFromFormat("Y-m-d", $newDate);
        $validDate = $dateObject && $dateObject->format("Y-m-d") === $newDate;

        if ($appointment_id <= 0 || !$validDate) {
            $error = "Please select a valid appointment date.";
        } elseif ($newDate < date("Y-m-d")) {
            $error = "Past dates cannot be selected.";
        } elseif (!in_array($newTime, $availableTimes, true)) {
            $error = "Please select a valid appointment time.";
        } else {

            try {

                $conn->begin_transaction();

                /* Lock appointment */

                $stmt = $conn->prepare(
                    "SELECT appointment_id, patient_id, doctor_id,
                            appointment_date, appointment_time,
                            token_number, status
                     FROM appointments
                     WHERE appointment_id = ?
                     FOR UPDATE"
                );

                $stmt->bind_param("i", $appointment_id);
                $stmt->execute();

                $appointment = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$appointment) {
                    throw new Exception("Appointment not found.");
                }

                if ($appointment["status"] === "cancelled") {
                    throw new Exception("Cancelled appointments cannot be rescheduled.");
                }

                /* Prevent rescheduling past appointments */

                if (
                    $appointment["appointment_date"] < date("Y-m-d")
                ) {
                    throw new Exception("Past appointments cannot be rescheduled.");
                }

                if (
                    $appointment["appointment_date"] === date("Y-m-d") &&
                    $appointment["appointment_time"] <= date("H:i:s")
                ) {
                    throw new Exception("This appointment time has already passed.");
                }

                /* Lock doctor and check availability */

                $doctor_id = (int)$appointment["doctor_id"];

                $stmt = $conn->prepare(
                    "SELECT doctor_name, available_days, status
                     FROM doctors
                     WHERE doctor_id = ?
                     FOR UPDATE"
                );

                $stmt->bind_param("i", $doctor_id);
                $stmt->execute();

                $doctor = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$doctor || strtolower($doctor["status"]) !== "active") {
                    throw new Exception("This doctor is not currently available.");
                }

                $dayName = date("l", strtotime($newDate));

                $doctorDays = array_map(
                    function ($day) {
                        return strtolower(trim($day));
                    },
                    explode(",", $doctor["available_days"])
                );

                if (!in_array(strtolower($dayName), $doctorDays, true)) {
                    throw new Exception(
                        "Doctor is not available on " . $dayName . ". Available days: " . $doctor["available_days"]
                    );
                }

                /* Check slot conflict */

                $stmt = $conn->prepare(
                    "SELECT appointment_id
                     FROM appointments
                     WHERE doctor_id = ?
                     AND appointment_date = ?
                     AND appointment_time = ?
                     AND status != 'cancelled'
                     AND appointment_id != ?
                     LIMIT 1
                     FOR UPDATE"
                );

                $stmt->bind_param(
                    "issi",
                    $doctor_id,
                    $newDate,
                    $newTime,
                    $appointment_id
                );

                $stmt->execute();

                $conflict = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if ($conflict) {
                    throw new Exception(
                        "This doctor already has an appointment at the selected date and time."
                    );
                }

                /* Generate new token */

                $stmt = $conn->prepare(
                    "SELECT COALESCE(MAX(token_number), 0) + 1 AS next_token
                     FROM appointments
                     WHERE doctor_id = ?
                     AND appointment_date = ?
                     AND status != 'cancelled'"
                );

                $stmt->bind_param("is", $doctor_id, $newDate);
                $stmt->execute();

                $tokenRow = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                $newToken = (int)$tokenRow["next_token"];

                /* Update appointment only.
                   Payment records are not changed. */

                $stmt = $conn->prepare(
                    "UPDATE appointments
                     SET appointment_date = ?,
                         appointment_time = ?,
                         token_number = ?
                     WHERE appointment_id = ?"
                );

                $stmt->bind_param(
                    "ssii",
                    $newDate,
                    $newTime,
                    $newToken,
                    $appointment_id
                );

                if (!$stmt->execute()) {
                    throw new Exception("Unable to reschedule appointment.");
                }

                $stmt->close();

                $conn->commit();

                redirectWith(
                    "success",
                    "Appointment rescheduled successfully. New token number: " . $newToken
                );

            } catch (Throwable $e) {

                $conn->rollback();
                $error = $e->getMessage();
            }
        }
    }
}

/* =====================================================
   MESSAGES
===================================================== */

if (isset($_GET["success"])) {
    $message = $_GET["success"];
}

if (isset($_GET["error"])) {
    $error = $_GET["error"];
}

/* =====================================================
   FILTERS
===================================================== */

$search = trim($_GET["search"] ?? "");
$filterDate = trim($_GET["date"] ?? "");
$filterDoctor = (int)($_GET["doctor_id"] ?? 0);

if ($filterDate !== "") {
    $dateCheck = DateTime::createFromFormat("Y-m-d", $filterDate);

    if (!$dateCheck || $dateCheck->format("Y-m-d") !== $filterDate) {
        $filterDate = "";
    }
}

/* =====================================================
   DOCTOR LIST
===================================================== */

$doctors = $conn->query(
    "SELECT doctor_id, doctor_name
     FROM doctors
     ORDER BY doctor_name"
);

/* =====================================================
   APPOINTMENT COUNTS
===================================================== */

$countQuery = $conn->query(
    "SELECT
        COUNT(*) AS total,
        SUM(status = 'pending') AS pending,
        SUM(status = 'confirmed') AS confirmed,
        SUM(status = 'approved') AS approved,
        SUM(status = 'cancelled') AS cancelled
     FROM appointments"
);

$counts = $countQuery->fetch_assoc();

$total = (int)$counts["total"];
$pending = (int)$counts["pending"];
$confirmed = (int)$counts["confirmed"];
$approved = (int)$counts["approved"];
$cancelled = (int)$counts["cancelled"];

/* =====================================================
   APPOINTMENT LIST
===================================================== */

$sql = "
    SELECT
        a.appointment_id,
        a.patient_id,
        a.doctor_id,
        a.appointment_date,
        a.appointment_time,
        a.token_number,
        a.status,
        p.full_name,
        p.email,
        p.phone,
        d.doctor_name,
        d.specialization,
        (
            SELECT py.payment_status
            FROM payments py
            WHERE py.appointment_id = a.appointment_id
            ORDER BY py.payment_id DESC
            LIMIT 1
        ) AS payment_status
    FROM appointments a
    INNER JOIN patients p ON a.patient_id = p.patient_id
    INNER JOIN doctors d ON a.doctor_id = d.doctor_id
    WHERE 1 = 1
";

$params = [];
$types = "";

if ($search !== "") {
    $sql .= "
        AND (
            p.full_name LIKE ?
            OR d.doctor_name LIKE ?
            OR p.email LIKE ?
            OR a.status LIKE ?
            OR CAST(a.appointment_id AS CHAR) LIKE ?
        )
    ";

    $searchValue = "%" . $search . "%";

    $params = array_merge(
        $params,
        [$searchValue, $searchValue, $searchValue, $searchValue, $searchValue]
    );

    $types .= "sssss";
}

if ($filterDate !== "") {
    $sql .= " AND a.appointment_date = ?";
    $params[] = $filterDate;
    $types .= "s";
}

if ($filterDoctor > 0) {
    $sql .= " AND a.doctor_id = ?";
    $params[] = $filterDoctor;
    $types .= "i";
}

$sql .= " ORDER BY a.appointment_date DESC, a.appointment_time ASC";

$stmt = $conn->prepare($sql);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();

/* =====================================================
   DAILY APPOINTMENT COUNT
===================================================== */

$today = date("Y-m-d");

$dailyStmt = $conn->prepare(
    "SELECT COUNT(*) AS total
     FROM appointments
     WHERE appointment_date = ?
     AND status != 'cancelled'"
);

$dailyStmt->bind_param("s", $today);
$dailyStmt->execute();

$todayTotal = (int)$dailyStmt->get_result()->fetch_assoc()["total"];

$dailyStmt->close();

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title>Manage Appointments | City Care Hospital</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">

<style>

:root {
    --bg:#071526;
    --panel:rgba(17,38,59,.88);
    --panel2:rgba(24,49,70,.76);
    --border:rgba(148,190,207,.16);
    --text:#edf8fc;
    --muted:#91aabd;
    --teal:#23d6c1;
    --danger:#ff7474;
    --warning:#f6bd60;
    --success:#45d6a1;
    --shadow:0 20px 55px rgba(0,0,0,.2);
}

body.light-theme {
    --bg:#edf5f8;
    --panel:rgba(255,255,255,.94);
    --panel2:rgba(239,248,250,.95);
    --border:rgba(29,78,99,.13);
    --text:#102d40;
    --muted:#627d8c;
    --shadow:0 20px 55px rgba(24,64,80,.09);
}

* {
    box-sizing:border-box;
    margin:0;
    padding:0;
}

body {
    min-height:100vh;
    font-family:'DM Sans',sans-serif;
    color:var(--text);
    background:
        radial-gradient(ellipse at 75% 5%,rgba(17,190,177,.12),transparent 35%),
        radial-gradient(ellipse at 5% 85%,rgba(34,103,160,.14),transparent 35%),
        var(--bg);
    transition:background .3s,color .3s;
}

a {
    text-decoration:none;
    color:inherit;
}

.header {
    padding:25px 35px;
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:20px;
    background:rgba(5,19,34,.78);
    border-bottom:1px solid var(--border);
    backdrop-filter:blur(20px);
}

.light-theme .header {
    background:rgba(255,255,255,.8);
}

.brand {
    display:flex;
    align-items:center;
    gap:13px;
}

.brand-logo {
    width:45px;
    height:45px;
    border-radius:14px;
    display:grid;
    place-items:center;
    color:#052c35;
    background:linear-gradient(135deg,#5ff3d8,#17b7b3);
    font-size:24px;
    font-weight:800;
}

.brand h1 {
    font-family:Manrope,sans-serif;
    font-size:17px;
    font-weight:800;
}

.brand p {
    color:var(--muted);
    font-size:10px;
    letter-spacing:1.7px;
    margin-top:3px;
}

.header-actions {
    display:flex;
    gap:10px;
    align-items:center;
}

.theme-toggle,.back {
    min-height:42px;
    padding:10px 15px;
    border-radius:12px;
    border:1px solid var(--border);
    background:var(--panel);
    color:var(--text);
    cursor:pointer;
    font-family:inherit;
    font-size:13px;
    font-weight:700;
}

.back {
    display:flex;
    align-items:center;
    color:var(--teal);
}

.container {
    max-width:1500px;
    margin:auto;
    padding:32px 28px 55px;
}

.heading {
    margin:10px 0 25px;
}

.eyebrow {
    color:var(--teal);
    font-size:11px;
    letter-spacing:2px;
    font-weight:800;
    margin-bottom:10px;
}

.heading h2 {
    font-family:Manrope,sans-serif;
    font-size:clamp(25px,3vw,35px);
    letter-spacing:-1px;
}

.heading p {
    color:var(--muted);
    font-size:13px;
    line-height:1.7;
    margin-top:8px;
}

.notice {
    padding:14px 17px;
    border-radius:12px;
    margin-bottom:18px;
    font-size:13px;
    line-height:1.6;
}

.success {
    color:#74e4b5;
    background:rgba(69,214,161,.1);
    border:1px solid rgba(69,214,161,.2);
}

.error {
    color:#ff9c9c;
    background:rgba(255,116,116,.1);
    border:1px solid rgba(255,116,116,.2);
}

.summary {
    display:grid;
    grid-template-columns:repeat(5,minmax(0,1fr));
    gap:15px;
    margin-bottom:22px;
}

.stat-card {
    position:relative;
    overflow:hidden;
    padding:21px;
    border-radius:17px;
    background:var(--panel);
    border:1px solid var(--border);
    box-shadow:var(--shadow);
}

.stat-card::after {
    content:"";
    position:absolute;
    width:75px;
    height:75px;
    right:-28px;
    top:-28px;
    border-radius:50%;
    background:rgba(35,214,193,.08);
}

.stat-card span {
    color:var(--muted);
    font-size:11px;
    font-weight:600;
}

.stat-card strong {
    display:block;
    margin-top:12px;
    font-family:Manrope,sans-serif;
    font-size:30px;
}

.stat-card.today strong {
    color:var(--teal);
}

.stat-card.pending strong {
    color:var(--warning);
}

.stat-card.confirmed strong {
    color:var(--success);
}

.stat-card.cancelled strong {
    color:var(--danger);
}

.panel {
    padding:24px;
    border-radius:19px;
    background:var(--panel);
    border:1px solid var(--border);
    box-shadow:var(--shadow);
    margin-bottom:22px;
    backdrop-filter:blur(18px);
}

.panel-heading {
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:15px;
    margin-bottom:18px;
}

.panel-heading h3 {
    font-family:Manrope,sans-serif;
    font-size:17px;
}

.panel-heading p {
    color:var(--muted);
    font-size:11px;
    margin-top:5px;
}

.today-badge {
    color:var(--teal);
    background:rgba(35,214,193,.1);
    border:1px solid rgba(35,214,193,.2);
    border-radius:20px;
    padding:8px 13px;
    font-size:11px;
    font-weight:800;
}

.filter-form {
    display:grid;
    grid-template-columns:2fr 1fr 1fr auto auto;
    gap:11px;
    align-items:end;
}

.field label {
    display:block;
    color:var(--muted);
    font-size:11px;
    font-weight:700;
    margin-bottom:8px;
}

.field input,.field select {
    width:100%;
    min-height:44px;
    padding:10px 12px;
    border:1px solid var(--border);
    border-radius:10px;
    background:var(--panel2);
    color:var(--text);
    font-family:inherit;
    font-size:12px;
    outline:none;
}

.field input:focus,.field select:focus {
    border-color:var(--teal);
}

.field select option {
    background:#102d40;
    color:#fff;
}

.btn {
    min-height:44px;
    padding:10px 16px;
    border:0;
    border-radius:10px;
    font-family:inherit;
    font-size:12px;
    font-weight:800;
    cursor:pointer;
    transition:.2s;
    white-space:nowrap;
}

.btn:hover {
    transform:translateY(-2px);
}

.btn-primary {
    color:#052c35;
    background:linear-gradient(110deg,#5ff3d8,#17b7b3);
}

.btn-muted {
    display:flex;
    align-items:center;
    justify-content:center;
    color:var(--text);
    background:var(--panel2);
    border:1px solid var(--border);
}

.table-scroll {
    overflow-x:auto;
    border-radius:12px;
}

table {
    width:100%;
    min-width:1250px;
    border-collapse:collapse;
}

th {
    padding:14px 12px;
    text-align:left;
    background:rgba(35,214,193,.1);
    color:var(--teal);
    font-size:10px;
    letter-spacing:.6px;
    text-transform:uppercase;
    white-space:nowrap;
}

td {
    padding:14px 12px;
    border-bottom:1px solid var(--border);
    color:var(--text);
    font-size:12px;
    vertical-align:middle;
}

tbody tr:hover {
    background:rgba(35,214,193,.035);
}

.patient-name {
    font-weight:800;
}

.sub-text {
    display:block;
    color:var(--muted);
    font-size:10px;
    margin-top:5px;
}

.status {
    display:inline-block;
    padding:6px 10px;
    border-radius:20px;
    font-size:10px;
    font-weight:800;
    text-transform:capitalize;
}

.status-pending {
    color:#f6bd60;
    background:rgba(246,189,96,.12);
}

.status-confirmed,.status-approved {
    color:#45d6a1;
    background:rgba(69,214,161,.12);
}

.status-cancelled {
    color:#ff8585;
    background:rgba(255,116,116,.12);
}

.status-other {
    color:var(--muted);
    background:var(--panel2);
}

.payment-label {
    font-size:10px;
    font-weight:800;
}

.paid {
    color:var(--success);
}

.unpaid {
    color:var(--warning);
}

.action-cell {
    min-width:230px;
}

.action-form {
    display:flex;
    align-items:center;
    gap:6px;
}

.action-form select {
    min-height:36px;
    max-width:125px;
    padding:6px;
    border:1px solid var(--border);
    border-radius:8px;
    color:var(--text);
    background:var(--panel2);
    font-size:10px;
}

.action-form button {
    min-height:36px;
    padding:7px 10px;
    border:0;
    border-radius:8px;
    background:rgba(35,214,193,.15);
    color:var(--teal);
    font-size:10px;
    font-weight:800;
    cursor:pointer;
}

.reschedule-btn {
    margin-top:8px;
    padding:8px 11px;
    border:1px solid rgba(35,214,193,.25);
    border-radius:8px;
    color:var(--teal);
    background:rgba(35,214,193,.08);
    font-size:10px;
    font-weight:800;
    cursor:pointer;
}

.reschedule-area {
    display:none;
    margin-top:10px;
    padding:12px;
    min-width:210px;
    border-radius:10px;
    background:var(--panel2);
    border:1px solid var(--border);
}

.reschedule-area.open {
    display:block;
}

.reschedule-area label {
    display:block;
    color:var(--muted);
    font-size:10px;
    margin:8px 0 5px;
}

.reschedule-area input,.reschedule-area select {
    width:100%;
    min-height:35px;
    padding:7px;
    border:1px solid var(--border);
    border-radius:7px;
    background:var(--panel);
    color:var(--text);
    font-size:11px;
}

.reschedule-area button {
    width:100%;
    margin-top:10px;
    padding:9px;
    border:0;
    border-radius:8px;
    background:var(--teal);
    color:#052c35;
    font-weight:800;
    cursor:pointer;
}

.empty {
    text-align:center;
    padding:35px;
    color:var(--muted);
}

.footer {
    text-align:center;
    padding:15px;
    color:var(--muted);
    font-size:11px;
}

@media(max-width:1100px) {
    .summary {
        grid-template-columns:repeat(3,1fr);
    }

    .filter-form {
        grid-template-columns:1fr 1fr;
    }
}

@media(max-width:650px) {
    .header {
        padding:17px;
    }

    .container {
        padding:22px 13px 35px;
    }

    .summary {
        grid-template-columns:repeat(2,1fr);
        gap:10px;
    }

    .stat-card {
        padding:16px;
    }

    .stat-card strong {
        font-size:25px;
    }

    .panel {
        padding:16px;
    }

    .filter-form {
        grid-template-columns:1fr;
    }

    .header-actions {
        gap:6px;
    }

    .back,.theme-toggle {
        padding:9px 10px;
        font-size:11px;
    }
}

@media(prefers-reduced-motion:reduce) {
    *,*::before,*::after {
        transition:none !important;
    }
}

</style>

</head>

<body>

<header class="header">

    <div class="brand">
        <div class="brand-logo">✚</div>
        <div>
            <h1>CITY CARE</h1>
            <p>HOSPITAL MANAGEMENT</p>
        </div>
    </div>

    <div class="header-actions">

        <button type="button" class="theme-toggle" id="themeToggle">
            ☀
        </button>

        <a href="admin.php?page=dashboard" class="back">
            ← Dashboard
        </a>

    </div>

</header>

<main class="container">

    <section class="heading">
        <div class="eyebrow">ADMINISTRATION / APPOINTMENTS</div>
        <h2>Manage Appointments</h2>
        <p>Monitor bookings, update appointment status and manage doctor schedules.</p>
    </section>

    <?php if ($message !== ""): ?>
        <div class="notice success"><?= h($message) ?></div>
    <?php endif; ?>

    <?php if ($error !== ""): ?>
        <div class="notice error"><?= h($error) ?></div>
    <?php endif; ?>

    <section class="summary">

        <div class="stat-card">
            <span>Total Appointments</span>
            <strong><?= $total ?></strong>
        </div>

        <div class="stat-card pending">
            <span>Pending</span>
            <strong><?= $pending ?></strong>
        </div>

        <div class="stat-card confirmed">
            <span>Confirmed / Paid</span>
            <strong><?= $confirmed ?></strong>
        </div>

        <div class="stat-card">
            <span>Approved (Legacy)</span>
            <strong><?= $approved ?></strong>
        </div>

        <div class="stat-card cancelled">
            <span>Cancelled</span>
            <strong><?= $cancelled ?></strong>
        </div>

    </section>

    <section class="panel">

        <div class="panel-heading">
            <div>
                <h3>Daily Appointment Overview</h3>
                <p>Today's scheduled appointments, excluding cancelled bookings.</p>
            </div>

            <div class="today-badge">
                <?= $todayTotal ?> TODAY
            </div>
        </div>

        <form method="GET" class="filter-form">

            <div class="field">
                <label>Search</label>
                <input
                    type="text"
                    name="search"
                    placeholder="Patient, doctor, email, status or ID"
                    value="<?= h($search) ?>"
                >
            </div>

            <div class="field">
                <label>Appointment Date</label>
                <input
                    type="date"
                    name="date"
                    value="<?= h($filterDate) ?>"
                >
            </div>

            <div class="field">
                <label>Doctor</label>
                <select name="doctor_id">
                    <option value="0">All Doctors</option>

                    <?php
                    $doctors->data_seek(0);
                    while ($doc = $doctors->fetch_assoc()):
                    ?>
                        <option
                            value="<?= (int)$doc["doctor_id"] ?>"
                            <?= $filterDoctor === (int)$doc["doctor_id"] ? "selected" : "" ?>
                        >
                            <?= h($doc["doctor_name"]) ?>
                        </option>
                    <?php endwhile; ?>

                </select>
            </div>

            <button type="submit" class="btn btn-primary">
                Search
            </button>

            <a href="manage_appointments.php" class="btn btn-muted">
                Clear
            </a>

        </form>

    </section>

    <section class="panel">

        <div class="panel-heading">
            <div>
                <h3>All Appointments</h3>
                <p>Update booking status or reschedule appointments.</p>
            </div>
        </div>

        <div class="table-scroll">

            <table>

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Patient</th>
                        <th>Doctor</th>
                        <th>Date</th>
                        <th>Time</th>
                        <th>Token</th>
                        <th>Payment</th>
                        <th>Status</th>
                        <th>Manage</th>
                    </tr>
                </thead>

                <tbody>

                <?php if ($result && $result->num_rows > 0): ?>

                    <?php while ($appointment = $result->fetch_assoc()): ?>

                        <?php
                        $status = strtolower($appointment["status"]);
                        $statusClass = in_array(
                            $status,
                            ["pending", "confirmed", "approved", "cancelled"],
                            true
                        ) ? "status-" . $status : "status-other";

                        $paid = $appointment["payment_status"] === "paid";
                        ?>

                        <tr>

                            <td>
                                #<?= (int)$appointment["appointment_id"] ?>
                            </td>

                            <td>
                                <span class="patient-name">
                                    <?= h($appointment["full_name"]) ?>
                                </span>
                                <span class="sub-text">
                                    <?= h($appointment["email"]) ?>
                                </span>
                                <span class="sub-text">
                                    <?= h($appointment["phone"]) ?>
                                </span>
                            </td>

                            <td>
                                <strong><?= h($appointment["doctor_name"]) ?></strong>
                                <span class="sub-text">
                                    <?= h($appointment["specialization"]) ?>
                                </span>
                            </td>

                            <td><?= h($appointment["appointment_date"]) ?></td>

                            <td>
                                <?= h(date("h:i A", strtotime($appointment["appointment_time"]))) ?>
                            </td>

                            <td>
                                <strong>#<?= (int)$appointment["token_number"] ?></strong>
                            </td>

                            <td>
                                <?php if ($paid): ?>
                                    <span class="payment-label paid">● PAID</span>
                                <?php else: ?>
                                    <span class="payment-label unpaid">
                                        ● <?= h(strtoupper($appointment["payment_status"] ?? "UNPAID")) ?>
                                    </span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <span class="status <?= h($statusClass) ?>">
                                    <?= h(ucfirst($status)) ?>
                                </span>
                            </td>

                            <td class="action-cell">

                                <form method="POST" class="action-form">

                                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

                                    <input
                                        type="hidden"
                                        name="appointment_id"
                                        value="<?= (int)$appointment["appointment_id"] ?>"
                                    >

                                    <select name="status">

                                        <?php if ($status === "confirmed"): ?>

                                            <option value="confirmed" selected disabled>
                                                Confirmed
                                            </option>

                                            <option value="cancelled">
                                                Cancelled
                                            </option>

                                        <?php elseif ($status === "cancelled"): ?>

                                            <option value="cancelled" selected>
                                                Cancelled
                                            </option>

                                        <?php else: ?>

                                            <option value="pending" <?= $status === "pending" ? "selected" : "" ?>>
                                                Pending
                                            </option>

                                            <option value="approved" <?= $status === "approved" ? "selected" : "" ?>>
                                                Approved
                                            </option>

                                            <option value="cancelled">
                                                Cancelled
                                            </option>

                                        <?php endif; ?>

                                    </select>

                                    <button type="submit" name="update_status">
                                        Update
                                    </button>

                                </form>

                                <?php if ($status !== "cancelled"): ?>

                                    <button
                                        type="button"
                                        class="reschedule-btn"
                                        onclick="toggleReschedule(<?= (int)$appointment["appointment_id"] ?>)"
                                    >
                                        ↻ Reschedule
                                    </button>

                                    <div
                                        class="reschedule-area"
                                        id="reschedule-<?= (int)$appointment["appointment_id"] ?>"
                                    >

                                        <form method="POST">

                                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

                                            <input
                                                type="hidden"
                                                name="appointment_id"
                                                value="<?= (int)$appointment["appointment_id"] ?>"
                                            >

                                            <label>New Appointment Date</label>

                                            <input
                                                type="date"
                                                name="new_date"
                                                min="<?= date("Y-m-d") ?>"
                                                required
                                            >

                                            <label>New Appointment Time</label>

                                            <select name="new_time" required>

                                                <option value="">Select Time</option>

                                                <?php foreach ($availableTimes as $time): ?>
                                                    <option value="<?= h($time) ?>">
                                                        <?= h(date("h:i A", strtotime($time))) ?>
                                                    </option>
                                                <?php endforeach; ?>

                                            </select>

                                            <button type="submit" name="reschedule_appointment">
                                                Confirm Reschedule
                                            </button>

                                        </form>

                                    </div>

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="9" class="empty">
                            No appointments found for the selected filters.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

    <div class="footer">
        City Care Hospital · Secure Appointment Management
    </div>

</main>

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

    const savedTheme = localStorage.getItem("citycare_theme") || "dark";

    applyTheme(savedTheme);

    toggle.addEventListener("click", function () {

        const newTheme = body.classList.contains("light-theme")
            ? "dark"
            : "light";

        localStorage.setItem("citycare_theme", newTheme);
        applyTheme(newTheme);

    });

})();

function toggleReschedule(id) {

    const area = document.getElementById("reschedule-" + id);

    if (area) {
        area.classList.toggle("open");
    }

}

</script>

</body>
</html>

<?php
$stmt->close();
$conn->close();
?>
