  
<?php
session_start();

/* ==========================================
   1. DATABASE CONNECTION
========================================== */

require_once "db.php";
$conn->set_charset("utf8mb4");

/* ==========================================
   2. HELPER FUNCTIONS
========================================== */

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function statusClass($status) {
    $status = strtolower((string)$status);

    if ($status === "pending") return "pending";
    if ($status === "cancelled") return "cancelled";
    if ($status === "confirmed" || $status === "approved") return "confirmed";

    return "other";
}

/* ==========================================
   3. LOGOUT
========================================== */

if (isset($_GET["logout"])) {
    unset(
        $_SESSION["admin_id"],
        $_SESSION["admin_username"],
        $_SESSION["admin_csrf"]
    );

    session_regenerate_id(true);
    header("Location: admin.php");
    exit();
}

/* ==========================================
   4. ADMIN LOGIN
========================================== */

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["login"])) {

    $username = trim($_POST["username"] ?? "");
    $password = $_POST["password"] ?? "";

    if ($username === "" || $password === "") {
        $error = "Please enter username/email and password.";
    } else {

        $stmt = $conn->prepare(
            "SELECT admin_id, username, email, password
             FROM admins
             WHERE username = ? OR email = ?
             LIMIT 1"
        );

        if (!$stmt) {
            die("Login query failed: " . $conn->error);
        }

        $stmt->bind_param("ss", $username, $username);
        $stmt->execute();

        $result = $stmt->get_result();

        if ($result && $result->num_rows === 1) {

            $admin = $result->fetch_assoc();

            if (password_verify($password, $admin["password"])) {

                session_regenerate_id(true);

                $_SESSION["admin_id"] = (int)$admin["admin_id"];
                $_SESSION["admin_username"] = $admin["username"];

                $stmt->close();

                header("Location: admin.php?page=dashboard");
                exit();

            } else {
                $error = "Incorrect password. Please try again.";
            }

        } else {
            $error = "Admin account not found. Check your username or email.";
        }

        $stmt->close();
    }
}

/* ==========================================
   5. ADMIN MANAGEMENT BACKEND
========================================== */

$adminMessage = "";
$adminError = "";

if (isset($_SESSION["admin_id"])) {

    if (empty($_SESSION["admin_csrf"])) {
        $_SESSION["admin_csrf"] = bin2hex(random_bytes(32));
    }

    if (
        $_SERVER["REQUEST_METHOD"] === "POST" &&
        (isset($_POST["add_admin"]) || isset($_POST["delete_admin"]))
    ) {

        $token = $_POST["admin_csrf"] ?? "";

        if (!hash_equals($_SESSION["admin_csrf"], $token)) {

            $adminError = "Invalid request. Please try again.";

        } elseif (isset($_POST["add_admin"])) {

            $newUsername = trim($_POST["new_username"] ?? "");
            $newEmail = trim($_POST["new_email"] ?? "");
            $newPassword = $_POST["new_password"] ?? "";

            if ($newUsername === "" || $newEmail === "" || $newPassword === "") {

                $adminError = "Please fill all fields.";

            } elseif (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {

                $adminError = "Enter a valid email address.";

            } elseif (strlen($newUsername) < 3 || strlen($newUsername) > 50) {

                $adminError = "Username must contain 3 to 50 characters.";

            } elseif (strlen($newPassword) < 8) {

                $adminError = "Password must contain at least 8 characters.";

            } else {

                $check = $conn->prepare(
                    "SELECT admin_id FROM admins
                     WHERE username = ? OR email = ?
                     LIMIT 1"
                );

                $check->bind_param("ss", $newUsername, $newEmail);
                $check->execute();

                $exists = $check->get_result()->num_rows > 0;
                $check->close();

                if ($exists) {

                    $adminError = "Username or email already exists.";

                } else {

                    $hashedPassword = password_hash(
                        $newPassword,
                        PASSWORD_DEFAULT
                    );

                    $insert = $conn->prepare(
                        "INSERT INTO admins
                         (username, email, password, created_at)
                         VALUES (?, ?, ?, CURRENT_TIMESTAMP)"
                    );

                    if ($insert) {

                        $insert->bind_param(
                            "sss",
                            $newUsername,
                            $newEmail,
                            $hashedPassword
                        );

                        if ($insert->execute()) {
                            $adminMessage = "New admin account created successfully.";
                        } else {
                            $adminError = "Unable to create admin account. Username or email may already exist.";
                        }

                        $insert->close();

                    } else {
                        $adminError = "Database error while creating admin.";
                    }
                }
            }

        } elseif (isset($_POST["delete_admin"])) {

            $deleteId = (int)($_POST["delete_admin_id"] ?? 0);
            $currentAdminId = (int)$_SESSION["admin_id"];

            if ($deleteId <= 0) {

                $adminError = "Invalid admin account.";

            } elseif ($deleteId === $currentAdminId) {

                $adminError = "You cannot delete your own account.";

            } else {

                $conn->begin_transaction();

                try {

                    $countResult = $conn->query(
                        "SELECT COUNT(*) AS total FROM admins FOR UPDATE"
                    );

                    $adminCount = (int)$countResult->fetch_assoc()["total"];

                    if ($adminCount <= 1) {

                        $conn->rollback();
                        $adminError = "The last admin account cannot be deleted.";

                    } else {

                        $delete = $conn->prepare(
                            "DELETE FROM admins WHERE admin_id = ?"
                        );

                        $delete->bind_param("i", $deleteId);

                        if ($delete->execute() && $delete->affected_rows > 0) {

                            $conn->commit();
                            $adminMessage = "Admin account deleted successfully.";

                        } else {

                            $conn->rollback();
                            $adminError = "Unable to delete admin account.";

                        }

                        $delete->close();
                    }

                } catch (Throwable $e) {

                    $conn->rollback();
                    $adminError = "Unable to delete admin account.";

                }
            }
        }
    }
}

/* ==========================================
   6. LOAD ADMIN LIST
========================================== */

$adminList = [];

if (isset($_SESSION["admin_id"])) {

    $adminResult = $conn->query(
        "SELECT admin_id, username, email, created_at
         FROM admins
         ORDER BY admin_id DESC"
    );

    if ($adminResult) {
        while ($adminRow = $adminResult->fetch_assoc()) {
            $adminList[] = $adminRow;
        }
    }
}

/* ==========================================
   7. PAGE CONTROL
========================================== */

$page = $_GET["page"] ?? "login";

if (!isset($_SESSION["admin_id"])) {
    $page = "login";
} else {
    $page = "dashboard";
}

/* ==========================================
   8. DASHBOARD STATISTICS
========================================== */

$stats = [
    "patients" => 0,
    "doctors" => 0,
    "appointments" => 0,
    "pending" => 0,
    "confirmed" => 0,
    "cancelled" => 0
];

$recentAppointments = [];

if (isset($_SESSION["admin_id"])) {

    $queries = [

        "patients" =>
            "SELECT COUNT(*) AS total FROM patients",

        "doctors" =>
            "SELECT COUNT(*) AS total FROM doctors",

        "appointments" =>
            "SELECT COUNT(*) AS total FROM appointments",

        "pending" =>
            "SELECT COUNT(*) AS total
             FROM appointments
             WHERE status = 'pending'",

        "confirmed" =>
            "SELECT COUNT(*) AS total
             FROM appointments
             WHERE status IN ('confirmed', 'approved')",

        "cancelled" =>
            "SELECT COUNT(*) AS total
             FROM appointments
             WHERE status = 'cancelled'"
    ];

    foreach ($queries as $key => $sql) {

        $result = $conn->query($sql);

        if ($result) {
            $row = $result->fetch_assoc();
            $stats[$key] = (int)$row["total"];
        }
    }

    /* RECENT APPOINTMENTS */

    $recentSql = "
        SELECT
            a.appointment_id,
            a.appointment_date,
            a.appointment_time,
            a.token_number,
            a.status,
            p.full_name,
            d.doctor_name
        FROM appointments a
        LEFT JOIN patients p
            ON a.patient_id = p.patient_id
        LEFT JOIN doctors d
            ON a.doctor_id = d.doctor_id
        ORDER BY a.appointment_id DESC
        LIMIT 8
    ";

    $recentResult = $conn->query($recentSql);

    if ($recentResult) {
        while ($row = $recentResult->fetch_assoc()) {
            $recentAppointments[] = $row;
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>City Care Hospital | Admin Dashboard</title>

<link rel="stylesheet" href="assets/citycare_theme.css?v=106">

<style>

:root {
    --primary: #12b8b0;
    --primary-dark: #078e8b;
    --bg: #eef4f8;
    --surface: rgba(255,255,255,.92);
    --text: #172d43;
    --muted: #718397;
    --border: rgba(130,155,180,.20);
    --sidebar: #10263d;
    --shadow: 0 12px 35px rgba(25,55,80,.09);
}

body.dark-theme {
    --bg: #081522;
    --surface: rgba(19,39,58,.95);
    --text: #edf7ff;
    --muted: #9bb0c3;
    --border: rgba(150,180,210,.13);
    --sidebar: #071321;
    --shadow: 0 12px 35px rgba(0,0,0,.22);
}

* {
    box-sizing: border-box;
}

html {
    scroll-behavior: smooth;
}

body {
    margin: 0;
    font-family: Arial, sans-serif;
    background: var(--bg);
    color: var(--text);
    transition: background .3s, color .3s;
}

a {
    text-decoration: none;
}

.layout {
    min-height: 100vh;
    display: flex;
}

.sidebar {
    width: 255px;
    background: var(--sidebar);
    color: white;
    padding: 25px 17px;
    position: fixed;
    inset: 0 auto 0 0;
    z-index: 10;
    display: flex;
    flex-direction: column;
    overflow-y: auto;
}

.brand {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 8px 10px 28px;
    border-bottom: 1px solid rgba(255,255,255,.1);
}

.brand-icon {
    width: 44px;
    height: 44px;
    border-radius: 13px;
    background: linear-gradient(135deg,#19c8bc,#087e91);
    display: grid;
    place-items: center;
    font-size: 23px;
    flex-shrink: 0;
}

.brand h2 {
    margin: 0;
    font-size: 17px;
}

.brand small {
    display: block;
    margin-top: 5px;
    color: #9eb6c9;
    font-size: 10px;
}

.nav-title {
    color: #8299ad;
    font-size: 10px;
    letter-spacing: 1.5px;
    margin: 27px 10px 12px;
}

.nav-link {
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 13px 14px;
    margin: 4px 0;
    color: #c6d5e3;
    border-radius: 10px;
    font-size: 13px;
    transition: .25s;
}

.nav-link:hover,
.nav-link.active {
    background: linear-gradient(
        100deg,
        rgba(19,190,180,.28),
        rgba(19,190,180,.08)
    );
    color: white;
}

.nav-icon {
    font-size: 19px;
    width: 23px;
    text-align: center;
    flex-shrink: 0;
}

.sidebar-bottom {
    margin-top: auto;
    padding-top: 20px;
    border-top: 1px solid rgba(255,255,255,.1);
}

.main {
    width: calc(100% - 255px);
    margin-left: 255px;
    padding: 28px 32px;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 28px;
}

.topbar h1 {
    font-size: 25px;
    margin: 0;
}

.topbar p {
    color: var(--muted);
    font-size: 13px;
    margin: 8px 0 0;
}

.top-actions {
    display: flex;
    gap: 12px;
    align-items: center;
}

.theme-toggle {
    width: 43px;
    height: 43px;
    border: 1px solid var(--border);
    border-radius: 13px;
    background: var(--surface);
    color: var(--text);
    cursor: pointer;
    font-size: 20px;
}

.logout {
    background: #e85e69;
    color: white;
    padding: 12px 17px;
    border-radius: 10px;
    font-size: 13px;
}

.welcome {
    padding: 27px 29px;
    border-radius: 19px;
    color: white;
    background: linear-gradient(115deg,#102d48,#087f8c);
    position: relative;
    overflow: hidden;
    margin-bottom: 27px;
    box-shadow: var(--shadow);
}

.welcome h2 {
    font-size: 22px;
    margin: 0 0 9px;
}

.welcome p {
    color: #d2e9ef;
    font-size: 13px;
    margin: 0;
}

.welcome::after {
    content: "+";
    position: absolute;
    right: 45px;
    top: -42px;
    font-size: 180px;
    color: rgba(255,255,255,.07);
}

.section-heading {
    font-size: 17px;
    margin: 28px 0 16px;
}

.stats {
    display: grid;
    grid-template-columns: repeat(3,minmax(0,1fr));
    gap: 17px;
}

.stat-card {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 16px;
    padding: 21px;
    box-shadow: var(--shadow);
    transition: transform .25s;
}

.stat-card:hover {
    transform: translateY(-3px);
}

.stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.stat-icon {
    width: 43px;
    height: 43px;
    display: grid;
    place-items: center;
    border-radius: 13px;
    background: rgba(18,184,176,.13);
    font-size: 20px;
}

.stat-card h3 {
    font-size: 12px;
    color: var(--muted);
    font-weight: 500;
    margin: 18px 0 7px;
}

.stat-number {
    font-size: 29px;
    font-weight: bold;
}

.stat-card small {
    color: var(--muted);
    font-size: 11px;
}

.management-grid {
    display: grid;
    grid-template-columns: repeat(3,minmax(0,1fr));
    gap: 17px;
}

.management-card {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 16px;
    padding: 22px;
    box-shadow: var(--shadow);
    transition: transform .25s;
}

.management-card:hover {
    transform: translateY(-4px);
}

.management-card .icon {
    font-size: 27px;
    margin-bottom: 13px;
}

.management-card h3 {
    margin: 0 0 9px;
    font-size: 15px;
}

.management-card p {
    color: var(--muted);
    font-size: 12px;
    line-height: 1.6;
    min-height: 39px;
}

.card-link {
    display: inline-block;
    color: var(--primary-dark);
    font-weight: bold;
    font-size: 12px;
    margin-top: 9px;
}

body.dark-theme .card-link {
    color: #47d8d0;
}

.table-card {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 16px;
    padding: 22px;
    box-shadow: var(--shadow);
    overflow: hidden;
}

.table-scroll {
    overflow-x: auto;
}

table {
    width: 100%;
    min-width: 750px;
    border-collapse: collapse;
}

th, td {
    padding: 14px 12px;
    border-bottom: 1px solid var(--border);
    text-align: left;
    font-size: 12px;
}

th {
    color: var(--muted);
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: .7px;
}

.status {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 10px;
    background: rgba(18,184,176,.13);
    color: var(--primary-dark);
}

.status.pending {
    background: rgba(245,177,55,.14);
    color: #d28a12;
}

.status.cancelled {
    background: rgba(232,94,105,.13);
    color: #e85e69;
}

.status.confirmed {
    background: rgba(18,184,176,.13);
    color: #078d8a;
}

.empty {
    text-align: center;
    color: var(--muted);
    padding: 25px;
}

.footer {
    text-align: center;
    color: var(--muted);
    font-size: 11px;
    padding: 30px 0 10px;
}

.guide-section {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 16px;
    padding: 25px;
    margin-top: 25px;
    box-shadow: var(--shadow);
    scroll-margin-top: 25px;
}

.guide-section h2 {
    margin-top: 0;
    color: var(--primary-dark);
    font-size: 19px;
}

body.dark-theme .guide-section h2 {
    color: #47d8d0;
}

.guide-section h3 {
    font-size: 15px;
    margin-top: 22px;
}

.guide-section p,
.guide-section li {
    color: var(--muted);
    font-size: 13px;
    line-height: 1.8;
}

.guide-section ol {
    padding-left: 22px;
}

.guide-note {
    padding: 14px;
    margin-top: 18px;
    border-radius: 10px;
    background: rgba(18,184,176,.12);
    color: var(--text);
    font-size: 13px;
    line-height: 1.7;
}

/* ADMIN MANAGEMENT STYLES */

.admin-form-grid {
    display: grid;
    grid-template-columns: repeat(2,minmax(0,1fr));
    gap: 15px;
    margin-top: 18px;
}

.admin-field label {
    display: block;
    font-size: 12px;
    font-weight: bold;
    margin-bottom: 8px;
}

.admin-field input {
    width: 100%;
    padding: 13px;
    border: 1px solid var(--border);
    border-radius: 10px;
    outline: none;
    background: var(--bg);
    color: var(--text);
}

.admin-field input:focus {
    border-color: var(--primary);
}

.admin-submit {
    border: none;
    border-radius: 10px;
    padding: 13px 20px;
    background: linear-gradient(100deg,#12b8b0,#087f8c);
    color: white;
    font-weight: bold;
    cursor: pointer;
    margin-top: 17px;
}

.delete-admin-btn {
    border: none;
    background: #e85e69;
    color: white;
    padding: 8px 12px;
    border-radius: 8px;
    cursor: pointer;
    font-size: 11px;
}

.current-admin-label {
    display: inline-block;
    padding: 6px 9px;
    border-radius: 20px;
    background: rgba(18,184,176,.13);
    color: var(--primary-dark);
    font-size: 10px;
    font-weight: bold;
}

.admin-alert {
    padding: 13px 15px;
    border-radius: 10px;
    margin: 15px 0;
    font-size: 13px;
}

.admin-success {
    background: #d9f7e7;
    color: #176b3a;
}

.admin-danger {
    background: #ffe1e1;
    color: #a32121;
}

.auth-page {
    min-height: 100vh;
    display: grid;
    place-items: center;
    padding: 20px;
    background:
        radial-gradient(circle at 15% 15%,rgba(18,184,176,.18),transparent 35%),
        radial-gradient(circle at 90% 85%,rgba(20,90,150,.14),transparent 35%),
        var(--bg);
}

.auth-card {
    width: 100%;
    max-width: 430px;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 22px;
    padding: 34px;
    box-shadow: var(--shadow);
    backdrop-filter: blur(15px);
}

.auth-logo {
    text-align: center;
    font-size: 38px;
    color: var(--primary);
}

.auth-card h1 {
    text-align: center;
    font-size: 22px;
    margin: 12px 0 7px;
}

.auth-subtitle {
    text-align: center;
    color: var(--muted);
    font-size: 12px;
    margin-bottom: 25px;
}

.auth-card label {
    display: block;
    font-size: 12px;
    font-weight: bold;
    margin: 17px 0 8px;
}

.auth-card input {
    width: 100%;
    padding: 13px;
    border: 1px solid var(--border);
    border-radius: 10px;
    outline: none;
    background: var(--bg);
    color: var(--text);
}

.auth-card input:focus {
    border-color: var(--primary);
}

.primary-btn {
    width: 100%;
    padding: 14px;
    margin-top: 23px;
    border: none;
    border-radius: 10px;
    background: linear-gradient(100deg,#12b8b0,#087f8c);
    color: white;
    font-weight: bold;
    cursor: pointer;
}

.primary-btn:hover {
    opacity: .9;
}

.alert {
    padding: 12px;
    border-radius: 9px;
    font-size: 12px;
    margin: 15px 0;
    background: #ffe1e1;
    color: #a32121;
}

@media(max-width:1050px) {
    .stats,
    .management-grid {
        grid-template-columns: repeat(2,minmax(0,1fr));
    }
}

@media(max-width:700px) {
    .sidebar {
        width: 65px;
        padding: 18px 8px;
    }

    .brand {
        padding: 5px 2px 20px;
        justify-content: center;
    }

    .brand-text,
    .nav-title,
    .nav-label {
        display: none;
    }

    .nav-link {
        justify-content: center;
        padding: 13px 5px;
    }

    .main {
        width: calc(100% - 65px);
        margin-left: 65px;
        padding: 20px 13px;
    }

    .stats,
    .management-grid,
    .admin-form-grid {
        grid-template-columns: 1fr;
    }

    .topbar h1 {
        font-size: 19px;
    }

    .welcome {
        padding: 22px 18px;
    }

    .auth-card {
        padding: 25px 20px;
    }

    .guide-section {
        padding: 19px;
    }
}

</style>

</head>

<body>

<?php if ($page === "dashboard") { ?>

<div class="layout">

    <aside class="sidebar">

        <div class="brand">
            <div class="brand-icon">✚</div>

            <div class="brand-text">
                <h2>City Care</h2>
                <small>Hospital Management</small>
            </div>
        </div>

        <div class="nav-title">MAIN MENU</div>

        <a href="admin.php?page=dashboard" class="nav-link active">
            <span class="nav-icon">▦</span>
            <span class="nav-label">Dashboard</span>
        </a>

        <a href="manage_doctors.php" class="nav-link">
            <span class="nav-icon">⚕</span>
            <span class="nav-label">Manage Doctors</span>
        </a>

        <a href="manage_doctor_accounts.php" class="nav-link">
            <span class="nav-icon">🔐</span>
            <span class="nav-label">Doctor Accounts</span>
        </a>

        <a href="manage_receptionist_accounts.php" class="nav-link">
            <span class="nav-icon">🧑‍💼</span>
            <span class="nav-label">Receptionist Accounts</span>
        </a>

        <a href="manage_patients.php" class="nav-link">
            <span class="nav-icon">♙</span>
            <span class="nav-label">Manage Patients</span>
        </a>

        <a href="manage_appointments.php" class="nav-link">
            <span class="nav-icon">▣</span>
            <span class="nav-label">Appointments</span>
        </a>

        <a href="#manage-admins" class="nav-link">
            <span class="nav-icon">👥</span>
            <span class="nav-label">Manage Admins</span>
        </a>

        <div class="nav-title">STAFF DASHBOARDS</div>

        <a href="doctor_login.php" class="nav-link">
            <span class="nav-icon">🩺</span>
            <span class="nav-label">Doctor Portal</span>
        </a>

        <a href="receptionist_login.php" class="nav-link">
            <span class="nav-icon">🧑‍💼</span>
            <span class="nav-label">Receptionist Portal</span>
        </a>

        <a href="#staff-account-guide" class="nav-link">
            <span class="nav-icon">📘</span>
            <span class="nav-label">Staff Account Guide</span>
        </a>

        <div class="sidebar-bottom">
            <a href="admin.php?logout=1" class="nav-link">
                <span class="nav-icon">⇥</span>
                <span class="nav-label">Logout</span>
            </a>
        </div>

    </aside>

    <main class="main">

        <div class="topbar">

            <div>
                <h1>Admin Dashboard</h1>
                <p>Hospital overview and management centre</p>
            </div>

            <div class="top-actions">

                <button
                    type="button"
                    class="theme-toggle"
                    id="themeToggle"
                    aria-label="Toggle theme"
                >🌙</button>

                <a href="admin.php?logout=1" class="logout">
                    Logout ↗
                </a>

            </div>

        </div>

        <section class="welcome">

            <h2>
                Welcome back,
                <?= h($_SESSION["admin_username"]) ?> 👋
            </h2>

            <p>Here is the latest overview of City Care Hospital.</p>

        </section>

        <h2 class="section-heading">Hospital Overview</h2>

        <div class="stats">

            <div class="stat-card">
                <div class="stat-top"><span class="stat-icon">♙</span></div>
                <h3>Total Patients</h3>
                <div class="stat-number"><?= $stats["patients"] ?></div>
                <small>Registered patients</small>
            </div>

            <div class="stat-card">
                <div class="stat-top"><span class="stat-icon">⚕</span></div>
                <h3>Total Doctors</h3>
                <div class="stat-number"><?= $stats["doctors"] ?></div>
                <small>Hospital doctors</small>
            </div>

            <div class="stat-card">
                <div class="stat-top"><span class="stat-icon">▣</span></div>
                <h3>Total Appointments</h3>
                <div class="stat-number"><?= $stats["appointments"] ?></div>
                <small>All appointments</small>
            </div>

            <div class="stat-card">
                <div class="stat-top"><span class="stat-icon">◷</span></div>
                <h3>Pending Appointments</h3>
                <div class="stat-number"><?= $stats["pending"] ?></div>
                <small>Awaiting confirmation</small>
            </div>

            <div class="stat-card">
                <div class="stat-top"><span class="stat-icon">✓</span></div>
                <h3>Confirmed Appointments</h3>
                <div class="stat-number"><?= $stats["confirmed"] ?></div>
                <small>Confirmed / approved bookings</small>
            </div>

            <div class="stat-card">
                <div class="stat-top"><span class="stat-icon">✕</span></div>
                <h3>Cancelled Appointments</h3>
                <div class="stat-number"><?= $stats["cancelled"] ?></div>
                <small>Cancelled bookings</small>
            </div>

        </div>

        <h2 class="section-heading">Management Centre</h2>

        <div class="management-grid">

            <div class="management-card">
                <div class="icon">⚕</div>
                <h3>Manage Doctors</h3>
                <p>Add doctors, update doctor details and manage availability.</p>
                <a href="manage_doctors.php" class="card-link">Open Management →</a>
            </div>

            <div class="management-card">
                <div class="icon">🔐</div>
                <h3>Doctor Accounts</h3>
                <p>Create doctor login credentials and manage account access.</p>
                <a href="manage_doctor_accounts.php" class="card-link">Manage Accounts →</a>
            </div>

            <div class="management-card">
                <div class="icon">🧑‍💼</div>
                <h3>Receptionist Accounts</h3>
                <p>Create receptionist login credentials and manage account access.</p>
                <a href="manage_receptionist_accounts.php" class="card-link">Manage Accounts →</a>
            </div>

            <div class="management-card">
                <div class="icon">♙</div>
                <h3>Manage Patients</h3>
                <p>View patient details and manage registered patient records.</p>
                <a href="manage_patients.php" class="card-link">Open Management →</a>
            </div>

            <div class="management-card">
                <div class="icon">▣</div>
                <h3>Manage Appointments</h3>
                <p>View bookings, update status and manage appointment schedules.</p>
                <a href="manage_appointments.php" class="card-link">Open Management →</a>
            </div>

            <div class="management-card">
                <div class="icon">👥</div>
                <h3>Manage Admins</h3>
                <p>Add new administrators and manage existing admin accounts.</p>
                <a href="#manage-admins" class="card-link">Manage Admins →</a>
            </div>

            <div class="management-card">
                <div class="icon">🩺</div>
                <h3>Doctor Dashboard</h3>
                <p>Doctor login, daily appointments and patient appointment details.</p>
                <a href="doctor_login.php" class="card-link">Open Doctor Portal →</a>
            </div>

            <div class="management-card">
                <div class="icon">🧑‍💼</div>
                <h3>Receptionist Dashboard</h3>
                <p>Receptionist login, patient assistance and appointment management.</p>
                <a href="receptionist_login.php" class="card-link">Open Receptionist Portal →</a>
            </div>

        </div>

        <!-- ADMIN MANAGEMENT SECTION -->

        <section class="guide-section" id="manage-admins">

            <h2>👥 Manage Admin Accounts</h2>

            <p>
                Administrator can create new admin accounts and
                manage existing administrator access from here.
            </p>

            <?php if ($adminMessage !== "") { ?>
                <div class="admin-alert admin-success">
                    <?= h($adminMessage) ?>
                </div>
            <?php } ?>

            <?php if ($adminError !== "") { ?>
                <div class="admin-alert admin-danger">
                    <?= h($adminError) ?>
                </div>
            <?php } ?>

            <h3>➕ Add New Admin</h3>

            <form method="POST" action="admin.php#manage-admins" autocomplete="off">

                <input
                    type="hidden"
                    name="admin_csrf"
                    value="<?= h($_SESSION["admin_csrf"]) ?>"
                >

                <div class="admin-form-grid">

                    <div class="admin-field">
                        <label>Admin Username</label>
                        <input
                            type="text"
                            name="new_username"
                            minlength="3"
                            maxlength="50"
                            placeholder="Enter username"
                            required
                        >
                    </div>

                    <div class="admin-field">
                        <label>Email Address</label>
                        <input
                            type="email"
                            name="new_email"
                            maxlength="100"
                            placeholder="Enter email address"
                            required
                        >
                    </div>

                    <div class="admin-field">
                        <label>Password</label>
                        <input
                            type="password"
                            name="new_password"
                            minlength="8"
                            placeholder="Minimum 8 characters"
                            required
                        >
                    </div>

                </div>

                <button
                    type="submit"
                    name="add_admin"
                    class="admin-submit"
                >
                    + Create Admin Account
                </button>

            </form>

            <h3>📋 Existing Admin Accounts</h3>

            <div class="table-card">

                <div class="table-scroll">

                    <table>

                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Username</th>
                                <th>Email</th>
                                <th>Created At</th>
                                <th>Action</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php if (count($adminList) > 0) { ?>

                            <?php foreach ($adminList as $adminRow) { ?>

                                <tr>

                                    <td>#<?= (int)$adminRow["admin_id"] ?></td>

                                    <td><?= h($adminRow["username"]) ?></td>

                                    <td><?= h($adminRow["email"]) ?></td>

                                    <td><?= h($adminRow["created_at"]) ?></td>

                                    <td>

                                        <?php if ((int)$adminRow["admin_id"] === (int)$_SESSION["admin_id"]) { ?>

                                            <span class="current-admin-label">
                                                Current Account
                                            </span>

                                        <?php } else { ?>

                                            <form
                                                method="POST"
                                                action="admin.php#manage-admins"
                                                onsubmit="return confirm('Are you sure you want to delete this admin account?');"
                                            >

                                                <input
                                                    type="hidden"
                                                    name="admin_csrf"
                                                    value="<?= h($_SESSION["admin_csrf"]) ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="delete_admin_id"
                                                    value="<?= (int)$adminRow["admin_id"] ?>"
                                                >

                                                <button
                                                    type="submit"
                                                    name="delete_admin"
                                                    class="delete-admin-btn"
                                                >
                                                    Delete
                                                </button>

                                            </form>

                                        <?php } ?>

                                    </td>

                                </tr>

                            <?php } ?>

                        <?php } else { ?>

                            <tr>
                                <td colspan="5" class="empty">
                                    No admin accounts found.
                                </td>
                            </tr>

                        <?php } ?>

                        </tbody>

                    </table>

                </div>

            </div>

            <div class="guide-note">
                <strong>Security Notice:</strong>
                You cannot delete your own account.
                The last remaining administrator account is also protected.
                Keep administrator login credentials secure.
            </div>

        </section>

        <!-- STAFF ACCOUNT GUIDE -->

        <section class="guide-section" id="staff-account-guide">

            <h2>📘 Staff Account Guide</h2>

            <p>
                City Care Hospital staff accounts are created
                and managed by the Administrator.
                Doctor and Receptionist cannot create their own accounts.
            </p>

            <h3>🩺 Doctor Account Creation</h3>

            <ol>
                <li>Admin Dashboard-la Doctor Accounts open pannunga.</li>
                <li>Existing doctor list-la doctor-ai select pannunga.</li>
                <li>Doctor login password set pannunga.</li>
                <li>Create Account click pannunga.</li>
                <li>Doctor registered email and password use panni Doctor Portal-la login pannalaam.</li>
            </ol>

            <h3>🧑‍💼 Receptionist Account Creation</h3>

            <ol>
                <li>Admin Dashboard-la Receptionist Accounts open pannunga.</li>
                <li>Receptionist full name enter pannunga.</li>
                <li>Email address and phone number enter pannunga.</li>
                <li>Login password set pannunga.</li>
                <li>Create Account click pannunga.</li>
                <li>Registered email and password use panni Receptionist Portal-la login pannalaam.</li>
            </ol>

            <h3>🔐 Staff Login Instructions</h3>

            <ol>
                <li>Doctor, Doctor Portal use pannanum.</li>
                <li>Receptionist, Receptionist Portal use pannanum.</li>
                <li>Registered email and password enter pannanum.</li>
                <li>Account inactive-na Administrator-ai contact pannanum.</li>
            </ol>

            <div class="guide-note">
                <strong>Important:</strong>
                Staff account creation and activation Administrator moolama mattum nadakkum.
                Login credentials-ai secure-ah maintain pannunga.
            </div>

        </section>

        <h2 class="section-heading">Recent Appointments</h2>

        <div class="table-card">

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
                            <th>Status</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (count($recentAppointments) > 0) { ?>

                        <?php foreach ($recentAppointments as $appointment) { ?>

                            <tr>

                                <td>#<?= (int)$appointment["appointment_id"] ?></td>

                                <td><?= h($appointment["full_name"] ?? "N/A") ?></td>

                                <td><?= h($appointment["doctor_name"] ?? "N/A") ?></td>

                                <td><?= h($appointment["appointment_date"]) ?></td>

                                <td><?= h($appointment["appointment_time"]) ?></td>

                                <td><?= h($appointment["token_number"]) ?></td>

                                <td>
                                    <span class="status <?= h(statusClass($appointment["status"])) ?>">
                                        <?= h(ucfirst($appointment["status"])) ?>
                                    </span>
                                </td>

                            </tr>

                        <?php } ?>

                    <?php } else { ?>

                        <tr>
                            <td colspan="7" class="empty">
                                No appointments available.
                            </td>
                        </tr>

                    <?php } ?>

                    </tbody>

                </table>

            </div>

        </div>

        <div class="footer">
            © <?= date("Y") ?> City Care Hospital. Admin Management System.
        </div>

    </main>

</div>

<?php } else { ?>

<!-- ADMIN LOGIN PAGE -->

<div class="auth-page">

    <div class="auth-card">

        <div class="auth-logo">✚</div>

        <h1>Admin Login</h1>

        <p class="auth-subtitle">
            City Care Hospital Management System
        </p>

        <?php if ($error !== "") { ?>
            <div class="alert">
                <?= h($error) ?>
            </div>
        <?php } ?>

        <form method="POST" action="admin.php">

            <label>Admin Username or Email</label>

            <input
                type="text"
                name="username"
                autocomplete="username"
                placeholder="Enter username or email"
                value="<?= h($_POST["username"] ?? "") ?>"
                required
            >

            <label>Password</label>

            <input
                type="password"
                name="password"
                autocomplete="current-password"
                placeholder="Enter your password"
                required
            >

            <button
                type="submit"
                name="login"
                class="primary-btn"
            >
                Login to Dashboard →
            </button>

        </form>

    </div>

</div>

<?php } ?>

<!-- DARK / LIGHT THEME -->

<script>

(function () {

    const body = document.body;
    const toggle = document.getElementById("themeToggle");

    let savedTheme = "light";

    try {
        savedTheme = localStorage.getItem("citycare_theme") || "light";
    } catch (e) {}

    function applyTheme(theme) {

        body.classList.toggle("dark-theme", theme === "dark");

        if (toggle) {
            toggle.textContent = theme === "dark" ? "☀️" : "🌙";
        }
    }

    applyTheme(savedTheme);

    if (toggle) {

        toggle.addEventListener("click", function () {

            const newTheme = body.classList.contains("dark-theme")
                ? "light"
                : "dark";

            applyTheme(newTheme);

            try {
                localStorage.setItem("citycare_theme", newTheme);
            } catch (e) {}

        });
    }

})();

</script>

</body>
</html>

<?php
$conn->close();
?>
