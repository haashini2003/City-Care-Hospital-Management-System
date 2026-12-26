
<?php
session_start();

/* =========================================
   1. ADMIN LOGIN CHECK
========================================= */

if (!isset($_SESSION["admin_id"])) {
    header("Location: admin.php");
    exit();
}

/* =========================================
   2. DATABASE CONNECTION
========================================= */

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

/* =========================================
   3. CSRF TOKEN
========================================= */

if (empty($_SESSION["doctor_account_csrf"])) {
    $_SESSION["doctor_account_csrf"] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION["doctor_account_csrf"];

$message = "";
$error = "";

/* =========================================
   4. CREATE DOCTOR LOGIN ACCOUNT
========================================= */

if ($_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["create_account"])) {

    if (!hash_equals($csrfToken, $_POST["csrf_token"] ?? "")) {
        $error = "Invalid request. Please refresh the page.";
    } else {

        $doctorId = filter_input(INPUT_POST, "doctor_id", FILTER_VALIDATE_INT);
        $password = $_POST["password"] ?? "";
        $confirmPassword = $_POST["confirm_password"] ?? "";

        if (!$doctorId || $password === "" || $confirmPassword === "") {
            $error = "Please fill all required fields.";
        } elseif (strlen($password) < 8) {
            $error = "Password must contain at least 8 characters.";
        } elseif ($password !== $confirmPassword) {
            $error = "Passwords do not match.";
        } else {

            // Get doctor details
            $doctorStmt = $conn->prepare(
                "SELECT doctor_id, doctor_name, email
                 FROM doctors
                 WHERE doctor_id = ?"
            );

            $doctorStmt->bind_param("i", $doctorId);
            $doctorStmt->execute();

            $doctorResult = $doctorStmt->get_result();

            if ($doctorResult->num_rows !== 1) {
                $error = "Selected doctor was not found.";
            } else {

                $doctor = $doctorResult->fetch_assoc();

                // Check if doctor already has an account
                $checkStmt = $conn->prepare(
                    "SELECT account_id
                     FROM doctor_accounts
                     WHERE doctor_id = ? OR email = ?"
                );

                $checkStmt->bind_param(
                    "is",
                    $doctorId,
                    $doctor["email"]
                );

                $checkStmt->execute();

                $checkResult = $checkStmt->get_result();

                if ($checkResult->num_rows > 0) {
                    $error = "This doctor already has a login account.";
                } else {

                    $passwordHash = password_hash(
                        $password,
                        PASSWORD_DEFAULT
                    );

                    $insertStmt = $conn->prepare(
                        "INSERT INTO doctor_accounts
                         (doctor_id, email, password_hash, status)
                         VALUES (?, ?, ?, 'active')"
                    );

                    $insertStmt->bind_param(
                        "iss",
                        $doctorId,
                        $doctor["email"],
                        $passwordHash
                    );

                    if ($insertStmt->execute()) {
                        $message = "Doctor login account created successfully for " .
                                   $doctor["doctor_name"] . ".";
                    } else {
                        $error = "Account creation failed. Please check the doctor email.";
                    }

                    $insertStmt->close();
                }

                $checkStmt->close();
            }

            $doctorStmt->close();
        }
    }
}

/* =========================================
   5. UPDATE DOCTOR ACCOUNT STATUS
========================================= */

if ($_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["update_status"])) {

    if (!hash_equals($csrfToken, $_POST["csrf_token"] ?? "")) {
        $error = "Invalid request. Please refresh the page.";
    } else {

        $accountId = filter_input(
            INPUT_POST,
            "account_id",
            FILTER_VALIDATE_INT
        );

        $newStatus = $_POST["new_status"] ?? "";

        if (!$accountId || !in_array($newStatus, ["active", "inactive"], true)) {
            $error = "Invalid account status request.";
        } else {

            $updateStmt = $conn->prepare(
                "UPDATE doctor_accounts
                 SET status = ?
                 WHERE account_id = ?"
            );

            $updateStmt->bind_param(
                "si",
                $newStatus,
                $accountId
            );

            if ($updateStmt->execute() && $updateStmt->affected_rows >= 0) {
                $message = "Doctor account status updated successfully.";
            } else {
                $error = "Unable to update account status.";
            }

            $updateStmt->close();
        }
    }
}

/* =========================================
   6. GET DOCTORS WITHOUT LOGIN ACCOUNTS
========================================= */

$availableDoctors = [];

$availableResult = $conn->query(
    "SELECT d.doctor_id, d.doctor_name, d.specialization, d.email
     FROM doctors d
     LEFT JOIN doctor_accounts da
        ON d.doctor_id = da.doctor_id
     WHERE da.account_id IS NULL
     ORDER BY d.doctor_name ASC"
);

if ($availableResult) {
    while ($row = $availableResult->fetch_assoc()) {
        $availableDoctors[] = $row;
    }
}

/* =========================================
   7. GET EXISTING DOCTOR ACCOUNTS
========================================= */

$doctorAccounts = [];

$accountsResult = $conn->query(
    "SELECT
        da.account_id,
        da.doctor_id,
        da.email,
        da.status,
        da.created_at,
        d.doctor_name,
        d.specialization
     FROM doctor_accounts da
     INNER JOIN doctors d
        ON da.doctor_id = d.doctor_id
     ORDER BY da.account_id DESC"
);

if ($accountsResult) {
    while ($row = $accountsResult->fetch_assoc()) {
        $doctorAccounts[] = $row;
    }
}

/* =========================================
   8. HELPER
========================================= */

function h($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        "UTF-8"
    );
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Manage Doctor Accounts | City Care Hospital</title>

<style>

:root {
    --primary: #12b8b0;
    --primary-dark: #078d8a;
    --bg: #eef4f8;
    --surface: rgba(255,255,255,.92);
    --text: #172d43;
    --muted: #718397;
    --border: rgba(130,155,180,.2);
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

body {
    margin: 0;
    font-family: Arial, sans-serif;
    background: var(--bg);
    color: var(--text);
    transition: .3s;
}

a {
    text-decoration: none;
}

.layout {
    min-height: 100vh;
    display: flex;
}

.sidebar {
    width: 245px;
    position: fixed;
    inset: 0 auto 0 0;
    background: var(--sidebar);
    color: white;
    padding: 25px 16px;
}

.brand {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 8px 10px 25px;
    border-bottom: 1px solid rgba(255,255,255,.12);
}

.brand-icon {
    width: 42px;
    height: 42px;
    display: grid;
    place-items: center;
    border-radius: 12px;
    background: linear-gradient(135deg,#19c8bc,#087e91);
    font-size: 23px;
}

.brand h2 {
    font-size: 17px;
    margin: 0;
}

.brand small {
    display: block;
    color: #9eb6c9;
    font-size: 10px;
    margin-top: 5px;
}

.nav-title {
    color: #8299ad;
    font-size: 10px;
    letter-spacing: 1.5px;
    margin: 28px 10px 12px;
}

.nav-link {
    display: flex;
    align-items: center;
    gap: 12px;
    color: #c6d5e3;
    padding: 13px;
    margin: 4px 0;
    border-radius: 10px;
    font-size: 13px;
}

.nav-link:hover,
.nav-link.active {
    background: rgba(19,190,180,.22);
    color: white;
}

.main {
    width: calc(100% - 245px);
    margin-left: 245px;
    padding: 30px;
}

.topbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    margin-bottom: 25px;
}

.topbar h1 {
    font-size: 25px;
    margin: 0;
}

.topbar p {
    color: var(--muted);
    font-size: 13px;
    margin-top: 8px;
}

.top-actions {
    display: flex;
    align-items: center;
    gap: 12px;
}

.theme-toggle {
    width: 42px;
    height: 42px;
    border-radius: 12px;
    border: 1px solid var(--border);
    background: var(--surface);
    color: var(--text);
    cursor: pointer;
    font-size: 20px;
}

.logout {
    background: #e85e69;
    color: white;
    padding: 12px 15px;
    border-radius: 9px;
    font-size: 12px;
}

.panel {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 17px;
    padding: 25px;
    margin-bottom: 25px;
    box-shadow: var(--shadow);
}

.panel h2 {
    font-size: 18px;
    margin: 0 0 8px;
}

.panel-description {
    color: var(--muted);
    font-size: 12px;
    margin-bottom: 22px;
    line-height: 1.6;
}

.form-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 18px;
}

.form-group {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.form-group.full {
    grid-column: 1 / -1;
}

label {
    font-size: 12px;
    font-weight: bold;
}

input, select {
    width: 100%;
    padding: 13px;
    border: 1px solid var(--border);
    border-radius: 10px;
    outline: none;
    background: var(--bg);
    color: var(--text);
}

input:focus, select:focus {
    border-color: var(--primary);
}

input:disabled {
    opacity: .7;
}

.primary-btn {
    border: none;
    border-radius: 10px;
    padding: 13px 20px;
    background: linear-gradient(100deg,#12b8b0,#087f8c);
    color: white;
    font-weight: bold;
    cursor: pointer;
}

.primary-btn:hover {
    opacity: .9;
}

.alert {
    padding: 14px 16px;
    border-radius: 10px;
    font-size: 13px;
    margin-bottom: 20px;
}

.success {
    background: #d9f5e3;
    color: #176b37;
}

.error {
    background: #ffe1e1;
    color: #a32121;
}

.table-scroll {
    overflow-x: auto;
}

table {
    width: 100%;
    min-width: 720px;
    border-collapse: collapse;
}

th, td {
    text-align: left;
    padding: 15px 12px;
    border-bottom: 1px solid var(--border);
    font-size: 12px;
}

th {
    color: var(--muted);
    text-transform: uppercase;
    font-size: 10px;
    letter-spacing: .7px;
}

.status {
    display: inline-block;
    padding: 6px 11px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: bold;
}

.status.active {
    background: rgba(18,184,176,.14);
    color: #078d8a;
}

.status.inactive {
    background: rgba(232,94,105,.13);
    color: #e85e69;
}

.action-btn {
    padding: 8px 12px;
    border: none;
    border-radius: 8px;
    cursor: pointer;
    font-size: 11px;
    font-weight: bold;
}

.deactivate {
    background: #ffe5e5;
    color: #c13e48;
}

.activate {
    background: #d9f5e3;
    color: #176b37;
}

.empty {
    padding: 25px;
    text-align: center;
    color: var(--muted);
}

.back-link {
    color: var(--primary-dark);
    font-size: 12px;
    font-weight: bold;
}

@media(max-width:800px) {
    .sidebar {
        width: 65px;
        padding: 18px 7px;
    }

    .brand {
        justify-content: center;
        padding: 5px 0 20px;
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
        padding: 20px 12px;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }

    .form-group.full {
        grid-column: auto;
    }

    .topbar h1 {
        font-size: 19px;
    }

    .panel {
        padding: 18px;
    }
}

</style>

</head>

<body>

<div class="layout">

    <aside class="sidebar">

        <div class="brand">
            <div class="brand-icon">✚</div>

            <div class="brand-text">
                <h2>City Care</h2>
                <small>Hospital Management</small>
            </div>
        </div>

        <div class="nav-title">ADMIN MENU</div>

        <a href="admin.php?page=dashboard" class="nav-link">
            <span>▦</span>
            <span class="nav-label">Dashboard</span>
        </a>

        <a href="manage_doctors.php" class="nav-link">
            <span>⚕</span>
            <span class="nav-label">Manage Doctors</span>
        </a>

        <a href="manage_doctor_accounts.php" class="nav-link active">
            <span>♙</span>
            <span class="nav-label">Doctor Accounts</span>
        </a>

        <a href="manage_patients.php" class="nav-link">
            <span>♧</span>
            <span class="nav-label">Manage Patients</span>
        </a>

        <a href="manage_appointments.php" class="nav-link">
            <span>▣</span>
            <span class="nav-label">Appointments</span>
        </a>

        <div class="nav-title">ACCOUNT</div>

        <a href="admin.php?logout=1" class="nav-link">
            <span>⇥</span>
            <span class="nav-label">Logout</span>
        </a>

    </aside>

    <main class="main">

        <div class="topbar">

            <div>
                <h1>Doctor Account Management</h1>
                <p>Create and manage doctor login accounts.</p>
            </div>

            <div class="top-actions">

                <button type="button"
                        class="theme-toggle"
                        id="themeToggle">🌙</button>

                <a href="admin.php?logout=1" class="logout">Logout</a>

            </div>

        </div>

        <a href="admin.php?page=dashboard" class="back-link">
            ← Back to Admin Dashboard
        </a>

        <br><br>

        <?php if ($message !== "") { ?>
            <div class="alert success">
                <?= h($message) ?>
            </div>
        <?php } ?>

        <?php if ($error !== "") { ?>
            <div class="alert error">
                <?= h($error) ?>
            </div>
        <?php } ?>

        <!-- CREATE ACCOUNT -->

        <section class="panel">

            <h2>➕ Create Doctor Login Account</h2>

            <p class="panel-description">
                Select an existing doctor and create a secure login account.
                The doctor's registered email address will be used as the login email.
            </p>

            <?php if (count($availableDoctors) > 0) { ?>

                <form method="POST" action="manage_doctor_accounts.php">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= h($csrfToken) ?>">

                    <div class="form-grid">

                        <div class="form-group full">

                            <label>Select Doctor</label>

                            <select name="doctor_id" required>

                                <option value="">-- Select Doctor --</option>

                                <?php foreach ($availableDoctors as $doctor) { ?>

                                    <option value="<?= (int)$doctor["doctor_id"] ?>">

                                        <?= h($doctor["doctor_name"]) ?>
                                        -
                                        <?= h($doctor["specialization"]) ?>
                                        (<?= h($doctor["email"]) ?>)

                                    </option>

                                <?php } ?>

                            </select>

                        </div>

                        <div class="form-group">

                            <label>Login Password</label>

                            <input type="password"
                                   name="password"
                                   minlength="8"
                                   autocomplete="new-password"
                                   placeholder="Minimum 8 characters"
                                   required>

                        </div>

                        <div class="form-group">

                            <label>Confirm Password</label>

                            <input type="password"
                                   name="confirm_password"
                                   minlength="8"
                                   autocomplete="new-password"
                                   placeholder="Re-enter password"
                                   required>

                        </div>

                        <div class="form-group full">

                            <button type="submit"
                                    name="create_account"
                                    class="primary-btn">
                                Create Doctor Account
                            </button>

                        </div>

                    </div>

                </form>

            <?php } else { ?>

                <div class="empty">
                    All existing doctors already have login accounts,
                    or no doctor records are available.
                </div>

            <?php } ?>

        </section>

        <!-- EXISTING ACCOUNTS -->

        <section class="panel">

            <h2>Doctor Login Accounts</h2>

            <p class="panel-description">
                View all doctor login accounts and activate or deactivate access.
            </p>

            <div class="table-scroll">

                <table>

                    <thead>

                        <tr>
                            <th>Account ID</th>
                            <th>Doctor Name</th>
                            <th>Specialization</th>
                            <th>Login Email</th>
                            <th>Created Date</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>

                    </thead>

                    <tbody>

                    <?php if (count($doctorAccounts) > 0) { ?>

                        <?php foreach ($doctorAccounts as $account) { ?>

                            <tr>

                                <td>
                                    #<?= (int)$account["account_id"] ?>
                                </td>

                                <td>
                                    <?= h($account["doctor_name"]) ?>
                                </td>

                                <td>
                                    <?= h($account["specialization"]) ?>
                                </td>

                                <td>
                                    <?= h($account["email"]) ?>
                                </td>

                                <td>
                                    <?= h($account["created_at"]) ?>
                                </td>

                                <td>

                                    <span class="status <?= h($account["status"]) ?>">
                                        <?= h(ucfirst($account["status"])) ?>
                                    </span>

                                </td>

                                <td>

                                    <form method="POST"
                                          action="manage_doctor_accounts.php"
                                          onsubmit="return confirm('Are you sure you want to change this doctor account status?');">

                                        <input type="hidden"
                                               name="csrf_token"
                                               value="<?= h($csrfToken) ?>">

                                        <input type="hidden"
                                               name="account_id"
                                               value="<?= (int)$account["account_id"] ?>">

                                        <?php if ($account["status"] === "active") { ?>

                                            <input type="hidden"
                                                   name="new_status"
                                                   value="inactive">

                                            <button type="submit"
                                                    name="update_status"
                                                    class="action-btn deactivate">
                                                Deactivate
                                            </button>

                                        <?php } else { ?>

                                            <input type="hidden"
                                                   name="new_status"
                                                   value="active">

                                            <button type="submit"
                                                    name="update_status"
                                                    class="action-btn activate">
                                                Activate
                                            </button>

                                        <?php } ?>

                                    </form>

                                </td>

                            </tr>

                        <?php } ?>

                    <?php } else { ?>

                        <tr>
                            <td colspan="7" class="empty">
                                No doctor login accounts created yet.
                            </td>
                        </tr>

                    <?php } ?>

                    </tbody>

                </table>

            </div>

        </section>

    </main>

</div>

<script>

(function () {

    const body = document.body;
    const toggle = document.getElementById("themeToggle");

    let theme = "light";

    try {
        theme = localStorage.getItem("citycare_theme") || "light";
    } catch (e) {}

    function applyTheme(value) {

        body.classList.toggle("dark-theme", value === "dark");

        toggle.textContent = value === "dark" ? "☀️" : "🌙";
    }

    applyTheme(theme);

    toggle.addEventListener("click", function () {

        theme = body.classList.contains("dark-theme")
            ? "light"
            : "dark";

        applyTheme(theme);

        try {
            localStorage.setItem("citycare_theme", theme);
        } catch (e) {}

    });

})();

</script>

</body>
</html>

<?php
$conn->close();
?>
