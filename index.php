
<?php
session_start();

$message = "";
$show_register = false;

require_once "db.php";

if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    // PATIENT REGISTRATION
    if ($_POST["form_type"] == "register") {

        $show_register = true;

        $fullname = trim($_POST["fullname"]);
        $email = trim($_POST["email"]);
        $phone = trim($_POST["phone"]);
        $password = $_POST["password"];
        $confirm_password = $_POST["confirm_password"];

        if ($password !== $confirm_password) {

            $message = "Passwords do not match!";

        } else {

            $check = $conn->prepare(
                "SELECT patient_id FROM patients WHERE email = ?"
            );

            $check->bind_param("s", $email);
            $check->execute();
            $check->store_result();

            if ($check->num_rows > 0) {

                $message = "Email already registered!";

            } else {

                $hashed_password = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                $stmt = $conn->prepare(
                    "INSERT INTO patients
                    (full_name, email, phone, password)
                    VALUES (?, ?, ?, ?)"
                );

                $stmt->bind_param(
                    "ssss",
                    $fullname,
                    $email,
                    $phone,
                    $hashed_password
                );

                if ($stmt->execute()) {
                    $message = "Registration successful! Please login.";
                    $show_register = false;
                } else {
                    $message = "Registration failed. Please try again.";
                }

                $stmt->close();
            }

            $check->close();
        }
    }

    // PATIENT LOGIN
    elseif ($_POST["form_type"] == "login") {

        $email = trim($_POST["email"]);
        $password = $_POST["password"];

        $stmt = $conn->prepare(
            "SELECT patient_id, full_name, password
             FROM patients WHERE email = ?"
        );

        $stmt->bind_param("s", $email);
        $stmt->execute();

        $result = $stmt->get_result();

        if ($result->num_rows == 1) {

            $patient = $result->fetch_assoc();

            if (password_verify($password, $patient["password"])) {

                session_regenerate_id(true);

                $_SESSION["patient_id"] = $patient["patient_id"];
                $_SESSION["patient_name"] = $patient["full_name"];

                header("Location: patient_dashboard.php");
                exit();

            } else {

                $message = "Incorrect email or password!";

            }

        } else {

            $message = "Incorrect email or password!";

        }

        $stmt->close();
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>CityCare Hospital | Your Health, Our Priority</title>

<style>

* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

:root {
    --primary: #087e8b;
    --secondary: #07575b;
    --bg: #f2f8fb;
    --card: rgba(255,255,255,0.95);
    --text: #183b45;
    --muted: #71858c;
    --border: #dce9ed;
    --input: #ffffff;
    --footer: #063d46;
    --shadow: 0 15px 45px rgba(0,45,60,0.13);
}

body.dark {
    --primary: #20b8b0;
    --secondary: #11918d;
    --bg: #101c29;
    --card: rgba(26,42,57,0.97);
    --text: #edf8fa;
    --muted: #a9bdc7;
    --border: #344b5a;
    --input: #182b3a;
    --footer: #09131e;
    --shadow: 0 15px 45px rgba(0,0,0,0.35);
}

body {
    font-family: 'Segoe UI', Arial, sans-serif;
    background: var(--bg);
    color: var(--text);
    min-height: 100vh;
    transition: background 0.4s, color 0.4s;
}

/* HEADER */

header {
    min-height: 90px;
    padding: 15px 7%;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    background: var(--card);
    box-shadow: 0 3px 20px rgba(0,0,0,0.06);
    position: relative;
    z-index: 5;
}

.brand {
    display: flex;
    align-items: center;
    gap: 13px;
}

.logo {
    width: 53px;
    height: 53px;
    background: linear-gradient(135deg,#0c9eaa,#07575b);
    border-radius: 16px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 34px;
    font-weight: bold;
    box-shadow: 0 5px 15px rgba(8,126,139,0.3);
}

.brand h1 {
    font-size: 23px;
    color: var(--primary);
    letter-spacing: 1px;
    animation: brandMove 1s ease;
}

.brand p {
    color: var(--muted);
    font-size: 12px;
    letter-spacing: 2px;
    margin-top: 4px;
}

@keyframes brandMove {
    from {
        opacity: 0;
        transform: translateX(-30px);
    }
    to {
        opacity: 1;
        transform: translateX(0);
    }
}

/* THEME BUTTON */

.theme-toggle {
    width: 48px;
    height: 48px;
    border-radius: 50%;
    border: 1px solid var(--border);
    background: var(--bg);
    color: var(--text);
    font-size: 23px;
    cursor: pointer;
    transition: 0.3s;
}

.theme-toggle:hover {
    transform: rotate(25deg) scale(1.1);
}

/* HERO SECTION */

.hero {
    min-height: 340px;
    padding: 65px 8%;
    display: flex;
    align-items: center;
    position: relative;
    overflow: hidden;

    background:
        linear-gradient(
            90deg,
            rgba(3,39,53,0.91),
            rgba(3,76,91,0.68),
            rgba(3,39,53,0.18)
        ),
        url('https://images.unsplash.com/photo-1586773860418-d37222d8fce3?auto=format&fit=crop&w=1800&q=85');

    background-size: cover;
    background-position: center;
    animation: heroZoom 18s ease-in-out infinite alternate;
}

@keyframes heroZoom {
    from {
        background-size: 100%;
    }
    to {
        background-size: 110%;
    }
}

.hero-content {
    max-width: 650px;
    color: white;
    animation: fadeUp 1.2s ease;
}

.hero-tag {
    display: inline-block;
    background: rgba(255,255,255,0.17);
    border: 1px solid rgba(255,255,255,0.35);
    border-radius: 30px;
    padding: 9px 18px;
    font-size: 13px;
    margin-bottom: 20px;
    backdrop-filter: blur(8px);
}

.hero h2 {
    font-size: clamp(30px,5vw,49px);
    line-height: 1.2;
    margin-bottom: 15px;
}

.hero h2 span {
    color: #69e5d9;
}

.hero p {
    font-size: 16px;
    line-height: 1.8;
    color: #e4f4f5;
    max-width: 550px;
}

@keyframes fadeUp {
    from {
        opacity: 0;
        transform: translateY(35px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

/* MAIN CONTENT */

.main-content {
    min-height: 440px;
    padding: 45px 15px 55px;
    display: flex;
    justify-content: center;
    align-items: flex-start;
}

.container {
    width: 100%;
    max-width: 440px;
    background: var(--card);
    padding: 35px;
    border: 1px solid var(--border);
    border-radius: 20px;
    box-shadow: var(--shadow);
    animation: fadeUp 0.8s ease;
    transition: background 0.4s, box-shadow 0.3s;
}

.container:hover {
    box-shadow: 0 20px 50px rgba(8,126,139,0.15);
}

.form-icon {
    width: 58px;
    height: 58px;
    background: rgba(8,126,139,0.12);
    color: var(--primary);
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 17px;
    font-size: 30px;
    margin: 0 auto 17px;
}

.container h2 {
    color: var(--text);
    text-align: center;
    font-size: 25px;
    margin-bottom: 8px;
}

.form-subtitle {
    text-align: center;
    color: var(--muted);
    font-size: 13px;
    margin-bottom: 23px;
}

/* INPUTS */

label {
    display: block;
    text-align: left;
    margin-top: 17px;
    margin-bottom: 7px;
    font-size: 14px;
    font-weight: 600;
    color: var(--text);
}

input {
    width: 100%;
    padding: 13px 14px;
    background: var(--input);
    color: var(--text);
    border: 1px solid var(--border);
    border-radius: 9px;
    font-size: 14px;
    outline: none;
    transition: 0.3s;
}

input::placeholder {
    color: var(--muted);
}

input:focus {
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(8,126,139,0.12);
}

/* BUTTONS */

button[type="submit"] {
    width: 100%;
    background: linear-gradient(135deg,#0a9ba5,#07575b);
    color: white;
    padding: 14px;
    border: none;
    border-radius: 9px;
    margin-top: 25px;
    font-size: 16px;
    font-weight: 600;
    cursor: pointer;
    transition: 0.3s;
}

button[type="submit"]:hover {
    transform: translateY(-3px);
    box-shadow: 0 8px 20px rgba(8,126,139,0.3);
}

/* MESSAGE */

.message {
    color: var(--primary);
    background: rgba(8,126,139,0.10);
    border-radius: 8px;
    padding: 12px;
    font-size: 14px;
    font-weight: 600;
    margin: 15px 0;
}

/* REGISTER / LOGIN SWITCH */

.switch {
    text-align: center;
    margin-top: 23px;
    color: var(--muted);
    font-size: 14px;
}

.switch a {
    color: var(--primary);
    font-weight: bold;
    text-decoration: none;
}

.switch a:hover {
    text-decoration: underline;
}

/* FOOTER */

footer {
    background: var(--footer);
    color: white;
    padding: 25px 15px;
    text-align: center;
}

footer p {
    font-size: 13px;
    color: #c6e3e7;
}

.footer-brand {
    font-weight: bold;
    font-size: 17px;
    margin-bottom: 8px;
}

/* RESPONSIVE */

@media(max-width:600px) {

    header {
        padding: 13px 5%;
    }

    .brand h1 {
        font-size: 17px;
    }

    .brand p {
        font-size: 9px;
        letter-spacing: 1px;
    }

    .logo {
        width: 45px;
        height: 45px;
        font-size: 28px;
    }

    .hero {
        min-height: 300px;
        padding: 45px 7%;
    }

    .hero h2 {
        font-size: 32px;
    }

    .hero p {
        font-size: 14px;
    }

    .container {
        padding: 25px 22px;
    }

    .main-content {
        padding-top: 30px;
    }
}

</style>

</head>

<body>

<!-- HEADER -->

<header>

    <div class="brand">

        <div class="logo">✚</div>

        <div>
            <h1>CITY CARE HOSPITAL</h1>
            <p>COMPASSION • CARE • CURE</p>
        </div>

    </div>

    <button
        type="button"
        class="theme-toggle"
        id="themeToggle"
        onclick="toggleTheme()"
        aria-label="Change theme"
    >
        🌙
    </button>

</header>

<!-- HERO SECTION -->

<section class="hero">

    <div class="hero-content">

        <div class="hero-tag">
            ✚ YOUR TRUSTED HEALTHCARE PARTNER
        </div>

        <h2>
            Your Health,<br>
            <span>Our Priority.</span>
        </h2>

        <p>
            Welcome to City Care Hospital. We are committed
            to providing quality healthcare, trusted medical
            services and compassionate care for every patient.
        </p>

    </div>

</section>

<!-- LOGIN / REGISTER SECTION -->

<main class="main-content">

<div class="container">

    <div class="form-icon">✚</div>

    <?php if ($show_register): ?>

        <h2>Create Your Account</h2>

        <p class="form-subtitle">
            Join City Care Hospital for better healthcare.
        </p>

    <?php else: ?>

        <h2>Patient Login</h2>

        <p class="form-subtitle">
            Welcome back! Login to continue.
        </p>

    <?php endif; ?>

    <?php if ($message != ""): ?>

        <p class="message">
            <?php echo htmlspecialchars($message); ?>
        </p>

    <?php endif; ?>

    <?php if ($show_register): ?>

        <!-- REGISTRATION FORM -->

        <form method="POST" action="">

            <input type="hidden" name="form_type" value="register">

            <label>Full Name</label>
            <input type="text" name="fullname"
                   placeholder="Enter your full name" required>

            <label>Email Address</label>
            <input type="email" name="email"
                   placeholder="Enter your email" required>

            <label>Phone Number</label>
            <input type="tel" name="phone"
                   placeholder="Enter your phone number" required>

            <label>Password</label>
            <input type="password" name="password"
                   placeholder="Create a password" required>

            <label>Confirm Password</label>
            <input type="password" name="confirm_password"
                   placeholder="Confirm your password" required>

            <button type="submit">Register</button>

        </form>

        <div class="switch">

            Already have an account?
            <a href="index.php">Login Here</a>

        </div>

    <?php else: ?>

        <!-- LOGIN FORM -->

        <form method="POST" action="">

            <input type="hidden" name="form_type" value="login">

            <label>Email Address</label>
            <input type="email" name="email"
                   placeholder="Enter your email" required>

            <label>Password</label>
            <input type="password" name="password"
                   placeholder="Enter your password" required>

            <button type="submit">Login</button>

        </form>

        <div class="switch">

            Don't have an account?
            <a href="index.php?register=1"
               onclick="showRegistration(event)">
               Register Here
            </a>

        </div>

    <?php endif; ?>

</div>

</main>

<!-- FOOTER -->

<footer>

    <div class="footer-brand">
        ✚ CITY CARE HOSPITAL
    </div>

    <p>Your Health, Our Priority</p>

    <p style="margin-top:12px;">
        © 2026 City Care Hospital. All Rights Reserved.
    </p>

</footer>

<script>

// DARK / LIGHT THEME

function applyTheme(theme) {

    document.body.classList.toggle("dark", theme === "dark");

    document.getElementById("themeToggle").textContent =
        theme === "dark" ? "☀️" : "🌙";

    localStorage.setItem("citycare_theme", theme);
}

function toggleTheme() {

    const currentTheme =
        document.body.classList.contains("dark") ? "dark" : "light";

    applyTheme(currentTheme === "dark" ? "light" : "dark");
}

// LOAD SAVED THEME

const savedTheme = localStorage.getItem("citycare_theme") || "light";

applyTheme(savedTheme);

// REGISTRATION FORM

function showRegistration(event) {

    event.preventDefault();

    const form = document.querySelector(".container");

    form.innerHTML = `
        <div class="form-icon">✚</div>

        <h2>Create Your Account</h2>

        <p class="form-subtitle">
            Join City Care Hospital for better healthcare.
        </p>

        <form method="POST" action="">

            <input type="hidden" name="form_type" value="register">

            <label>Full Name</label>
            <input type="text" name="fullname"
                   placeholder="Enter your full name" required>

            <label>Email Address</label>
            <input type="email" name="email"
                   placeholder="Enter your email" required>

            <label>Phone Number</label>
            <input type="tel" name="phone"
                   placeholder="Enter your phone number" required>

            <label>Password</label>
            <input type="password" name="password"
                   placeholder="Create a password" required>

            <label>Confirm Password</label>
            <input type="password" name="confirm_password"
                   placeholder="Confirm your password" required>

            <button type="submit">Register</button>

        </form>

        <div class="switch">
            Already have an account?
            <a href="index.php">Login Here</a>
        </div>
    `;
}

</script>

</body>
</html>
