
<?php
session_start();

if (!isset($_SESSION["patient_id"])) {
    header("Location: login.php");
    exit();
}

$patient_name = $_SESSION["patient_name"] ?? "Patient";
$patient_id = $_SESSION["patient_id"];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Patient Dashboard | City Care Hospital</title>

<style>
@import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap');

:root {
    --bg: #eaf5f6;
    --panel: rgba(255,255,255,.72);
    --panel-solid: #ffffff;
    --text: #163344;
    --muted: #718894;
    --border: rgba(255,255,255,.8);
    --accent: #00b9a8;
    --accent2: #087fae;
    --shadow: 0 15px 45px rgba(15,65,80,.10);
}

[data-theme="dark"] {
    --bg: #071724;
    --panel: rgba(15,39,56,.78);
    --panel-solid: #102a3c;
    --text: #effaff;
    --muted: #9bb5c3;
    --border: rgba(150,220,230,.13);
    --accent: #00d2bd;
    --accent2: #168cc4;
    --shadow: 0 15px 45px rgba(0,0,0,.25);
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'Inter', sans-serif;
    background:
      linear-gradient(135deg,rgba(218,247,245,.88),rgba(224,237,251,.88)),
      url('https://images.unsplash.com/photo-1519494026892-80bbd2d6fd0d?auto=format&fit=crop&w=1920&q=85')
      center/cover fixed;
    color: var(--text);
    min-height: 100vh;
    transition: .3s;
}

[data-theme="dark"] body {
    background:
      linear-gradient(135deg,rgba(3,18,31,.94),rgba(5,43,57,.91)),
      url('https://images.unsplash.com/photo-1519494026892-80bbd2d6fd0d?auto=format&fit=crop&w=1920&q=85')
      center/cover fixed;
}

.layout {
    display: flex;
    min-height: 100vh;
}

/* SIDEBAR */

.sidebar {
    width: 245px;
    padding: 28px 18px;
    background: rgba(5,31,48,.94);
    color: white;
    display: flex;
    flex-direction: column;
    position: fixed;
    top: 0;
    bottom: 0;
    left: 0;
    z-index: 10;
    box-shadow: 8px 0 35px rgba(0,0,0,.13);
}

.logo {
    display: flex;
    align-items: center;
    gap: 12px;
    font-size: 19px;
    font-weight: 800;
    margin: 5px 8px 40px;
}

.logo-icon {
    width: 43px;
    height: 43px;
    border-radius: 14px;
    background: linear-gradient(135deg,#00d6c1,#1684c0);
    display: grid;
    place-items: center;
    font-size: 24px;
    box-shadow: 0 5px 20px #00bfa855;
}

.menu-label {
    color: #7795a6;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 2px;
    margin: 12px 12px;
}

.menu a {
    display: flex;
    align-items: center;
    gap: 13px;
    color: #b8ced8;
    padding: 14px 15px;
    border-radius: 12px;
    margin-bottom: 7px;
    text-decoration: none;
    font-size: 13px;
    font-weight: 600;
    transition: .25s;
}

.menu a:hover,
.menu a.active {
    background: linear-gradient(100deg,#00bda9,#087cae);
    color: white;
    box-shadow: 0 7px 22px #00bda944;
    transform: translateX(3px);
}

.menu-icon {
    font-size: 18px;
    width: 22px;
    text-align: center;
}

.sidebar-bottom {
    margin-top: auto;
    border-top: 1px solid #ffffff20;
    padding-top: 18px;
}

/* MAIN */

.main {
    margin-left: 245px;
    width: calc(100% - 245px);
    padding: 25px 32px 35px;
}

/* TOPBAR */

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 28px;
    gap: 15px;
}

.page-heading h1 {
    font-size: 25px;
    font-weight: 800;
}

.page-heading p {
    color: var(--muted);
    font-size: 12px;
    margin-top: 6px;
}

.top-actions {
    display: flex;
    align-items: center;
    gap: 12px;
}

.icon-btn {
    width: 43px;
    height: 43px;
    border-radius: 13px;
    border: 1px solid var(--border);
    background: var(--panel);
    color: var(--text);
    cursor: pointer;
    font-size: 19px;
    backdrop-filter: blur(15px);
}

.profile {
    display: flex;
    align-items: center;
    gap: 10px;
    background: var(--panel);
    border: 1px solid var(--border);
    padding: 7px 12px;
    border-radius: 15px;
    backdrop-filter: blur(15px);
}

.avatar {
    width: 35px;
    height: 35px;
    display: grid;
    place-items: center;
    background: linear-gradient(135deg,#00bfae,#087cae);
    color: white;
    border-radius: 12px;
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

/* HERO */

.hero {
    position: relative;
    overflow: hidden;
    min-height: 245px;
    border-radius: 24px;
    padding: 36px;
    color: white;
    background:
      linear-gradient(100deg,rgba(3,31,48,.96),rgba(0,127,139,.60)),
      url('https://images.unsplash.com/photo-1576091160399-112ba8d25d1d?auto=format&fit=crop&w=1600&q=85')
      center/cover;
    box-shadow: var(--shadow);
    display: flex;
    align-items: center;
}

.hero-content {
    position: relative;
    z-index: 2;
    max-width: 580px;
}

.hero-tag {
    display: inline-block;
    padding: 7px 12px;
    border-radius: 30px;
    background: #ffffff22;
    border: 1px solid #ffffff40;
    font-size: 10px;
    margin-bottom: 17px;
}

.hero h2 {
    font-size: clamp(25px,3vw,36px);
    line-height: 1.2;
    margin-bottom: 12px;
}

.hero p {
    color: #d8eeee;
    font-size: 13px;
    line-height: 1.7;
    max-width: 460px;
}

.hero-btn {
    display: inline-block;
    margin-top: 20px;
    background: #00cbb6;
    color: #042c3b;
    padding: 12px 19px;
    border-radius: 10px;
    font-weight: 800;
    font-size: 12px;
    text-decoration: none;
    transition: .25s;
}

.hero-btn:hover {
    background: white;
    transform: translateY(-3px);
}

.hero-cross {
    position: absolute;
    right: 8%;
    font-size: 150px;
    color: #ffffff12;
    font-weight: 800;
}

/* SECTION */

.section-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin: 30px 0 16px;
}

.section-head h3 {
    font-size: 17px;
    font-weight: 800;
}

.section-head span {
    color: var(--muted);
    font-size: 11px;
}

/* STAT CARDS */

.stats {
    display: grid;
    grid-template-columns: repeat(4,1fr);
    gap: 16px;
}

.card {
    background: var(--panel);
    border: 1px solid var(--border);
    border-radius: 19px;
    padding: 20px;
    backdrop-filter: blur(20px);
    box-shadow: var(--shadow);
    transition: .3s;
}

.card:hover {
    transform: translateY(-5px);
    border-color: #00bfae80;
}

.stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.stat-icon {
    width: 43px;
    height: 43px;
    border-radius: 13px;
    display: grid;
    place-items: center;
    font-size: 20px;
    background: #00bfae1c;
}

.stat-number {
    font-size: 27px;
    font-weight: 800;
    margin-top: 17px;
}

.stat-title {
    color: var(--muted);
    font-size: 11px;
    margin-top: 5px;
}

/* LOWER GRID */

.content-grid {
    display: grid;
    grid-template-columns: 1.45fr 1fr;
    gap: 17px;
}

.panel {
    background: var(--panel);
    border: 1px solid var(--border);
    border-radius: 19px;
    padding: 22px;
    backdrop-filter: blur(20px);
    box-shadow: var(--shadow);
}

.panel h3 {
    font-size: 15px;
    margin-bottom: 18px;
}

.appointment-empty {
    background: rgba(0,190,175,.08);
    border: 1px dashed rgba(0,180,170,.4);
    padding: 25px 15px;
    text-align: center;
    border-radius: 15px;
}

.appointment-empty .big-icon {
    font-size: 35px;
    margin-bottom: 10px;
}

.appointment-empty h4 {
    font-size: 14px;
    margin-bottom: 7px;
}

.appointment-empty p {
    font-size: 11px;
    color: var(--muted);
    line-height: 1.6;
}

.action-list {
    display: grid;
    gap: 11px;
}

.action-link {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 13px;
    border-radius: 13px;
    background: var(--panel-solid);
    border: 1px solid var(--border);
    color: var(--text);
    text-decoration: none;
    transition: .25s;
}

.action-link:hover {
    transform: translateX(4px);
    border-color: var(--accent);
}

.action-icon {
    width: 39px;
    height: 39px;
    border-radius: 11px;
    display: grid;
    place-items: center;
    background: #00bfae1b;
    font-size: 18px;
}

.action-link strong {
    display: block;
    font-size: 12px;
}

.action-link small {
    display: block;
    color: var(--muted);
    font-size: 10px;
    margin-top: 4px;
}

/* HEALTH TIPS */

.health-tip {
    margin-top: 17px;
    background: linear-gradient(110deg,#06384b,#087e87);
    color: white;
    border-radius: 17px;
    padding: 20px;
}

.health-tip h4 {
    font-size: 14px;
    margin-bottom: 8px;
}

.health-tip p {
    font-size: 11px;
    line-height: 1.7;
    color: #d5f2f1;
}

/* FOOTER */

.footer {
    margin-top: 30px;
    padding: 17px 0;
    border-top: 1px solid var(--border);
    color: var(--muted);
    font-size: 10px;
    display: flex;
    justify-content: space-between;
    gap: 10px;
}

/* RESPONSIVE */

@media(max-width:1050px) {
    .stats { grid-template-columns: repeat(2,1fr); }
}

@media(max-width:800px) {
    .sidebar {
        width: 72px;
        padding: 20px 9px;
    }
    .logo { justify-content: center; margin: 5px 0 35px; }
    .logo span:last-child,
    .menu-label,
    .menu a span:not(.menu-icon),
    .sidebar-bottom a span:not(.menu-icon) {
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
    .content-grid { grid-template-columns: 1fr; }
}

@media(max-width:550px) {
    .stats { grid-template-columns: 1fr 1fr; gap: 10px; }
    .card { padding: 14px; }
    .stat-number { font-size: 22px; }
    .hero { padding: 25px 20px; }
    .hero-cross { right: 0; font-size: 90px; }
    .profile div:last-child { display: none; }
    .page-heading h1 { font-size: 19px; }
    .topbar { align-items: flex-start; }
    .footer { flex-direction: column; }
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
<div class="layout">

<!-- SIDEBAR -->
<aside class="sidebar">
    <div class="logo">
        <div class="logo-icon">✚</div>
        <span>City Care</span>
    </div>

    <div class="menu-label">MAIN MENU</div>

    <nav class="menu">
        <a href="patient_dashboard.php" class="active">
            <span class="menu-icon">▦</span><span>Dashboard</span>
        </a>

        <a href="doctors.php">
            <span class="menu-icon">♙</span><span>Find Doctors</span>
        </a>

        <a href="my_appointment.php">
            <span class="menu-icon">▣</span><span>My Appointments</span>
        </a>

        <a href="my_profile.php">
            <span class="menu-icon">◉</span><span>My Profile</span>
        </a>
    </nav>

    <div class="sidebar-bottom menu">
        <a href="index.php">
            <span class="menu-icon">⌂</span><span>Home</span>
        </a>
        <a href="logout.php">
            <span class="menu-icon">⇥</span><span>Logout</span>
        </a>
    </div>
</aside>

<!-- MAIN CONTENT -->
<main class="main">

    <!-- TOPBAR -->
    <header class="topbar">
        <div class="page-heading">
            <h1>Hello!!</h1>
            <p>Welcome to your personal healthcare space.</p>
        </div>

        <div class="top-actions">
            <button class="icon-btn" id="themeToggle"
                    type="button" onclick="toggleTheme()"
                    aria-label="Switch theme">🌙</button>

            <div class="profile">
                <div class="avatar">
                    <?php echo strtoupper(substr($patient_name,0,1)); ?>
                </div>
                <div>
                    <strong><?php echo htmlspecialchars($patient_name); ?></strong>
                    <small>Patient Account</small>
                </div>
            </div>
        </div>
    </header>

    <!-- HERO -->
    <section class="hero">
        <div class="hero-content">
            <span class="hero-tag">✚ YOUR HEALTH, OUR PRIORITY</span>

            <h2>Hello, <?php echo htmlspecialchars($patient_name); ?>!<br>
            Your Health Matters.</h2>

            <p>
                Take control of your healthcare journey.
                Find trusted doctors, book appointments and
                manage your health with City Care Hospital.
            </p>

            <a href="doctors.php" class="hero-btn">
                Book an Appointment &nbsp; →
            </a>
        </div>
        <div class="hero-cross">✚</div>
    </section>

    <!-- STATISTICS -->
    <div class="section-head">
        <h3>Your Healthcare Overview</h3>
        <span>Personal dashboard</span>
    </div>

    <section class="stats">
        <div class="card">
            <div class="stat-top">
                <div class="stat-icon">📅</div>
            </div>
            <div class="stat-number">My</div>
            <div class="stat-title">Appointments</div>
        </div>

        <div class="card">
            <div class="stat-top">
                <div class="stat-icon">👨‍⚕️</div>
            </div>
            <div class="stat-number">Care</div>
            <div class="stat-title">Find Your Doctor</div>
        </div>

        <div class="card">
            <div class="stat-top">
                <div class="stat-icon">💳</div>
            </div>
            <div class="stat-number">Secure</div>
            <div class="stat-title">Online Payments</div>
        </div>

        <div class="card">
            <div class="stat-top">
                <div class="stat-icon">❤️</div>
            </div>
            <div class="stat-number">24/7</div>
            <div class="stat-title">Healthcare Support</div>
        </div>
    </section>

    <!-- CONTENT -->
    <div class="section-head">
        <h3>Manage Your Healthcare</h3>
        <span>Quick access</span>
    </div>

    <section class="content-grid">

        <div class="panel">
            <h3>📅 My Appointments</h3>

            <div class="appointment-empty">
                <div class="big-icon">🩺</div>
                <h4>Manage Your Appointments</h4>
                <p>
                    View your appointment details, payment status
                    and booking information in one place.
                </p>
                <a href="my_appointment.php" class="hero-btn">
                    View My Appointments →
                </a>
            </div>

            <div class="health-tip">
                <h4>💚 Your Health Reminder</h4>
                <p>
                    Regular check-ups and timely medical care
                    help you stay healthy. Book your next
                    consultation when needed.
                </p>
            </div>
        </div>

        <div class="panel">
            <h3>Quick Actions</h3>

            <div class="action-list">
                <a href="doctors.php" class="action-link">
                    <div class="action-icon">👨‍⚕️</div>
                    <div>
                        <strong>Find a Doctor</strong>
                        <small>Explore available specialists</small>
                    </div>
                </a>

                <a href="doctors.php" class="action-link">
                    <div class="action-icon">📅</div>
                    <div>
                        <strong>Book Appointment</strong>
                        <small>Schedule your consultation</small>
                    </div>
                </a>

                <a href="my_appointment.php" class="action-link">
                    <div class="action-icon">📋</div>
                    <div>
                        <strong>Appointment History</strong>
                        <small>Check your booking details</small>
                    </div>
                </a>

                <a href="my_profile.php" class="action-link">
                    <div class="action-icon">👤</div>
                    <div>
                        <strong>My Profile</strong>
                        <small>Manage your personal details</small>
                    </div>
                </a>
            </div>
        </div>

    </section>

    <footer class="footer">
        <span>© <?php echo date("Y"); ?> City Care Hospital. All rights reserved.</span>
        <span>✚ Caring for your health, every day.</span>
    </footer>

</main>
</div>

<script>
(function () {
    const key = "citycare_theme";

    function applyTheme(theme) {
        const selected = theme === "dark" ? "dark" : "light";

        document.documentElement.setAttribute("data-theme", selected);

        const btn = document.getElementById("themeToggle");

        if (btn) {
            btn.textContent = selected === "dark" ? "☀️" : "🌙";
            btn.title = selected === "dark"
                ? "Switch to light mode"
                : "Switch to dark mode";
        }

        try {
            localStorage.setItem(key, selected);
        } catch (e) {}
    }

    window.toggleTheme = function () {
        const current =
            document.documentElement.getAttribute("data-theme") || "light";

        applyTheme(current === "dark" ? "light" : "dark");
    };

    let saved = "light";

    try {
        saved = localStorage.getItem(key) || "light";
    } catch (e) {}

    applyTheme(saved);
})();
</script>

</body>
</html>
