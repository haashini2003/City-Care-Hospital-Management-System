
<?php
session_start();

$conn = new mysqli("127.0.0.1", "root", "", "hospital_db", 3307);

if ($conn->connect_error) {
    die("Database connection failed.");
}

$conn->set_charset("utf8mb4");

$error = "";

if (isset($_SESSION["receptionist_id"])) {
    header("Location: receptionist_dashboard.php");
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
                receptionist_id,
                full_name,
                email,
                password_hash,
                status
            FROM receptionist_accounts
            WHERE email = ?
            LIMIT 1
        ");

        $stmt->bind_param("s", $email);
        $stmt->execute();

        $result = $stmt->get_result();

        if ($result->num_rows === 1) {

            $user = $result->fetch_assoc();

            if (
                $user["status"] === "active" &&
                password_verify($password, $user["password_hash"])
            ) {

                session_regenerate_id(true);

                $_SESSION["receptionist_id"] = $user["receptionist_id"];
                $_SESSION["receptionist_name"] = $user["full_name"];
                $_SESSION["receptionist_email"] = $user["email"];

                header("Location: receptionist_dashboard.php");
                exit;

            } elseif ($user["status"] !== "active") {

                $error = "Your account is inactive. Contact administrator.";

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
<meta name="viewport" content="width=device-width, initial-scale=1">

<title>Receptionist Login | City Care Hospital</title>

<style>

:root {
    --card: #ffffff;
    --text: #102a43;
    --muted: #64748b;
    --input: #f1f5f9;
}

body.dark {
    --card: #0c1d31;
    --text: #f1f5f9;
    --muted: #b7c7d8;
    --input: #20364d;
}

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 100px 20px 30px;
    font-family: Arial, sans-serif;
    background: linear-gradient(135deg, #071b35, #0b5260);
    color: var(--text);
}

body.light {
    background: linear-gradient(135deg, #dff7f5, #eaf1ff);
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

.card {
    width: 100%;
    max-width: 430px;
    background: var(--card);
    padding: 38px;
    border-radius: 24px;
    text-align: center;
    box-shadow: 0 25px 70px #0004;
}

.logo {
    width: 65px;
    height: 65px;
    margin: 0 auto 18px;
    border-radius: 20px;
    background: linear-gradient(135deg, #0d9488, #087eaa);
    display: grid;
    place-items: center;
    color: white;
    font-size: 30px;
}

h1 {
    font-size: 25px;
    margin: 0 0 8px;
}

.subtitle {
    color: var(--muted);
    margin-bottom: 28px;
}

.group {
    text-align: left;
    margin-bottom: 18px;
}

label {
    display: block;
    font-weight: bold;
    margin-bottom: 8px;
    font-size: 14px;
}

input {
    width: 100%;
    padding: 14px;
    border: 1px solid #cbd5e1;
    border-radius: 10px;
    background: var(--input);
    color: var(--text);
    font-size: 15px;
}

button.login {
    width: 100%;
    padding: 15px;
    border: 0;
    border-radius: 10px;
    background: linear-gradient(135deg, #0d9488, #087eaa);
    color: white;
    font-weight: bold;
    font-size: 16px;
    cursor: pointer;
}

.error {
    padding: 12px;
    background: #fee2e2;
    color: #991b1b;
    border-radius: 9px;
    margin-bottom: 18px;
}

a.back {
    display: inline-block;
    margin-top: 23px;
    color: var(--muted);
    text-decoration: none;
}

.theme {
    position: fixed;
    right: 20px;
    top: 85px;
    border: 0;
    border-radius: 50%;
    width: 43px;
    height: 43px;
    cursor: pointer;
    z-index: 101;
}

/* ACCOUNT GUIDE */

.guide-section {
    width: 100%;
    max-width: 650px;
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

    .card {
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

<!-- NAVBAR -->

<nav class="staff-navbar">

    <a href="index.php" class="brand">
        ✚ City Care Hospital
    </a>

    <a href="#account-guide" class="guide-link">
        📘 Staff Account Guide
    </a>

</nav>

<button class="theme" id="themeBtn" onclick="toggleTheme()">☀️</button>

<main style="width:100%;display:flex;flex-direction:column;align-items:center;">

<div class="card">

    <div class="logo">✚</div>

    <h1>Receptionist Portal</h1>

    <p class="subtitle">
        City Care Hospital – Staff Login
    </p>

    <?php if ($error !== ""): ?>

        <div class="error">
            <?= htmlspecialchars($error) ?>
        </div>

    <?php endif; ?>

    <form method="POST">

        <div class="group">

            <label>Email Address</label>

            <input
                type="email"
                name="email"
                placeholder="Enter registered email"
                required
                autocomplete="username"
            >

        </div>

        <div class="group">

            <label>Password</label>

            <input
                type="password"
                name="password"
                placeholder="Enter password"
                required
                autocomplete="current-password"
            >

        </div>

        <button class="login" type="submit">
            Login to Receptionist Portal
        </button>

    </form>

    <a class="back" href="admin.php">
        ← Back to Admin Login
    </a>

</div>

<!-- STAFF ACCOUNT GUIDE -->

<section class="guide-section" id="account-guide">

    <h2>📘 Receptionist Account Guide</h2>

    <p>
        Receptionist Portal-la login panna, first Admin
        moolama receptionist account create pannirukkanum.
    </p>

    <ol>

        <li>Admin Dashboard-la login pannunga.</li>

        <li>Receptionist Accounts page open pannunga.</li>

        <li>Receptionist full name enter pannunga.</li>

        <li>Email address and phone number enter pannunga.</li>

        <li>Login password set pannunga.</li>

        <li>Create Account click pannunga.</li>

        <li>Registered email and password use panni login pannunga.</li>

    </ol>

    <div class="guide-note">

        <strong>Important:</strong>

        Receptionist self-registration available illa.
        Account creation Admin moolama mattum nadakkum.

    </div>

</section>

</main>

<script>

function toggleTheme() {

    const light = document.body.classList.toggle("light");

    localStorage.setItem(
        "citycare_theme",
        light ? "light" : "dark"
    );

    document.getElementById("themeBtn").textContent =
        light ? "🌙" : "☀️";
}

const saved = localStorage.getItem("citycare_theme") || "dark";

if (saved === "light") {
    document.body.classList.add("light");
}

document.getElementById("themeBtn").textContent =
    saved === "light" ? "🌙" : "☀️";

</script>

</body>
</html>
