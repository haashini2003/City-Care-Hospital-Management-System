
<?php
session_start();

$conn = new mysqli("127.0.0.1", "root", "", "hospital_db", 3307);

if ($conn->connect_error) {
    die("Database connection failed.");
}

$conn->set_charset("utf8mb4");

$error = "";

if (isset($_SESSION["doctor_account_id"], $_SESSION["doctor_id"])) {
    header("Location: doctor_dashboard.php");
    exit;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";

    if ($email === "" || $password === "") {
        $error = "Please enter email and password.";
    } else {

        $stmt = $conn->prepare("
            SELECT
                da.account_id,
                da.doctor_id,
                da.email,
                da.password_hash,
                da.status,
                d.doctor_name
            FROM doctor_accounts da
            INNER JOIN doctors d ON da.doctor_id = d.doctor_id
            WHERE da.email = ?
            LIMIT 1
        ");

        $stmt->bind_param("s", $email);
        $stmt->execute();

        $result = $stmt->get_result();

        if ($result->num_rows === 1) {

            $doctor = $result->fetch_assoc();

            if (
                $doctor["status"] === "active" &&
                password_verify($password, $doctor["password_hash"])
            ) {

                session_regenerate_id(true);

                $_SESSION["doctor_account_id"] = $doctor["account_id"];
                $_SESSION["doctor_id"] = $doctor["doctor_id"];
                $_SESSION["doctor_name"] = $doctor["doctor_name"];
                $_SESSION["doctor_email"] = $doctor["email"];

                header("Location: doctor_dashboard.php");
                exit;

            } elseif ($doctor["status"] !== "active") {
                $error = "Your doctor account is inactive. Contact administrator.";
            } else {
                $error = "Incorrect email or password.";
            }

        } else {
            $error = "Incorrect email or password.";
        }

        $stmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Doctor Login | City Care Hospital</title>

<style>
* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

:root {
    --card: rgba(255,255,255,0.96);
    --text: #102a43;
    --muted: #64748b;
    --input: #f1f5f9;
}

body {
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 100px 20px 30px;
    font-family: Arial, sans-serif;
    background: linear-gradient(135deg, #071b35, #0b5260);
    color: var(--text);
    transition: 0.3s;
}

body.light {
    background: linear-gradient(135deg, #dff7f5, #eaf1ff);
}

body.dark {
    --card: rgba(12, 29, 49, 0.97);
    --text: #f1f5f9;
    --muted: #b7c7d8;
    --input: #20364d;
}

/* NAVBAR */
.staff-navbar {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    padding: 16px 5%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    background: rgba(7, 27, 53, 0.93);
    backdrop-filter: blur(15px);
    z-index: 100;
}

.brand {
    color: white;
    text-decoration: none;
    font-size: 19px;
    font-weight: bold;
}

.guide-link {
    padding: 11px 16px;
    border: 1px solid #20c6b2;
    border-radius: 10px;
    color: white;
    text-decoration: none;
    font-size: 13px;
    font-weight: bold;
}

.guide-link:hover {
    background: #0d9488;
}

/* LOGIN CARD */
.login-card {
    width: 100%;
    max-width: 430px;
    padding: 38px;
    border-radius: 24px;
    background: var(--card);
    box-shadow: 0 25px 70px rgba(0,0,0,0.25);
    text-align: center;
}

.logo {
    width: 65px;
    height: 65px;
    margin: 0 auto 18px;
    border-radius: 20px;
    background: linear-gradient(135deg, #0d9488, #087eaa);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 32px;
    color: white;
}

h1 {
    color: var(--text);
    font-size: 26px;
    margin-bottom: 8px;
}

.subtitle {
    color: var(--muted);
    font-size: 14px;
    margin-bottom: 28px;
}

.form-group {
    text-align: left;
    margin-bottom: 18px;
}

label {
    display: block;
    color: var(--text);
    font-weight: bold;
    font-size: 14px;
    margin-bottom: 8px;
}

input {
    width: 100%;
    padding: 14px;
    border: 1px solid #cbd5e1;
    border-radius: 11px;
    background: var(--input);
    color: var(--text);
    outline: none;
    font-size: 15px;
}

input:focus {
    border-color: #0d9488;
    box-shadow: 0 0 0 3px rgba(13,148,136,0.15);
}

.login-btn {
    width: 100%;
    border: none;
    padding: 15px;
    margin-top: 8px;
    border-radius: 11px;
    color: white;
    background: linear-gradient(135deg, #0d9488, #087eaa);
    font-weight: bold;
    font-size: 16px;
    cursor: pointer;
}

.login-btn:hover {
    opacity: 0.9;
}

.error {
    background: #fee2e2;
    color: #991b1b;
    border-radius: 9px;
    padding: 12px;
    margin-bottom: 18px;
    font-size: 14px;
}

.back-link {
    display: inline-block;
    margin-top: 23px;
    color: var(--muted);
    text-decoration: none;
    font-size: 14px;
}

.theme-btn {
    position: fixed;
    top: 85px;
    right: 20px;
    border: none;
    border-radius: 50%;
    width: 43px;
    height: 43px;
    cursor: pointer;
    font-size: 20px;
    background: white;
    z-index: 101;
}

/* STAFF GUIDE */
.guide-section {
    max-width: 650px;
    width: 100%;
    margin: 30px auto 0;
    padding: 25px;
    border-radius: 18px;
    background: var(--card);
    color: var(--text);
    border: 1px solid rgba(32,198,178,0.4);
    scroll-margin-top: 90px;
}

.guide-section h2 {
    color: #0d9488;
    margin-bottom: 15px;
}

.guide-section p,
.guide-section li {
    font-size: 14px;
    line-height: 1.8;
    color: var(--text);
}

.guide-section ol {
    padding-left: 22px;
    margin: 12px 0;
}

.guide-note {
    padding: 12px;
    background: rgba(13,148,136,0.12);
    border-radius: 10px;
    margin-top: 15px;
}

@media(max-width: 480px) {
    .login-card {
        padding: 27px 22px;
    }

    .brand {
        font-size: 15px;
    }

    .guide-link {
        font-size: 11px;
        padding: 9px;
    }
}
</style>
</head>

<body>

<nav class="staff-navbar">
    <a href="index.php" class="brand">✚ City Care Hospital</a>

    <a href="#account-guide" class="guide-link">
        📘 Staff Account Guide
    </a>
</nav>

<button class="theme-btn" onclick="toggleTheme()" id="themeBtn">🌙</button>

<main style="width:100%;display:flex;flex-direction:column;align-items:center;">

<div class="login-card">

    <div class="logo">✚</div>

    <h1>Doctor Portal</h1>

    <p class="subtitle">
        City Care Hospital – Doctor Login
    </p>

    <?php if ($error !== ""): ?>
        <div class="error">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <form method="POST">

        <div class="form-group">
            <label>Doctor Email</label>
            <input
                type="email"
                name="email"
                placeholder="Enter your registered email"
                required
                autocomplete="username"
            >
        </div>

        <div class="form-group">
            <label>Password</label>
            <input
                type="password"
                name="password"
                placeholder="Enter your password"
                required
                autocomplete="current-password"
            >
        </div>

        <button type="submit" class="login-btn">
            Login to Doctor Portal
        </button>

    </form>

    <a href="admin.php" class="back-link">
        ← Back to Admin Login
    </a>

</div>

<!-- STAFF ACCOUNT GUIDE -->
<section class="guide-section" id="account-guide">

    <h2>📘 Doctor Account Guide</h2>

    <p>
        Doctor Portal-la login panna, first Admin moolama
        doctor account create pannirukkanum.
    </p>

    <ol>
        <li>Admin Dashboard login pannunga.</li>
        <li>Doctor Accounts page open pannunga.</li>
        <li>Existing doctor-ai select pannunga.</li>
        <li>Doctor login password set pannunga.</li>
        <li>Create Account click pannunga.</li>
        <li>Doctor email and password use panni login pannunga.</li>
    </ol>

    <div class="guide-note">
        <strong>Important:</strong>
        Doctor self-registration available illa.
        Admin mattum doctor login account create panna mudiyum.
    </div>

</section>

</main>

<script>
function toggleTheme() {
    const body = document.body;
    body.classList.toggle("dark");
    body.classList.toggle("light");

    const isDark = body.classList.contains("dark");

    localStorage.setItem("citycare_theme", isDark ? "dark" : "light");
    document.getElementById("themeBtn").textContent =
        isDark ? "☀️" : "🌙";
}

const savedTheme = localStorage.getItem("citycare_theme") || "dark";

document.body.classList.add(savedTheme);
document.getElementById("themeBtn").textContent =
    savedTheme === "dark" ? "☀️" : "🌙";
</script>

</body>
</html>
