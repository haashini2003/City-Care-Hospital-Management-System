
<?php
session_start();

if (!isset($_SESSION["patient_id"])) {
    header("Location: index.php");
    exit();
}

$conn = new mysqli("127.0.0.1", "root", "", "hospital_db", 3307);

if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}

$conn->set_charset("utf8mb4");

$sql = "SELECT * FROM doctors WHERE status = 'active' ORDER BY doctor_id ASC";
$result = $conn->query($sql);

$doctors = [];
$specializations = [];

if ($result) {
    while ($doctor = $result->fetch_assoc()) {
        $doctors[] = $doctor;

        $specialization = trim($doctor["specialization"] ?? "");

        if ($specialization !== "") {
            $specializations[] = $specialization;
        }
    }
}

$specializations = array_unique($specializations);

$patient_name = $_SESSION["patient_name"] ?? "Patient";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Find Doctors | City Care Hospital</title>

<link rel="stylesheet" href="assets/citycare_theme.css?v=101">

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
        linear-gradient(135deg,rgba(220,246,244,.88),rgba(224,237,251,.88)),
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

.profile-info strong {
    font-size: 12px;
}

.profile-info small {
    display: block;
    color: var(--muted);
    font-size: 10px;
    margin-top: 3px;
}

/* HERO */

.hero {
    padding: 30px;
    border-radius: 22px;
    color: white;
    background:
        linear-gradient(100deg,rgba(3,31,48,.94),rgba(0,127,139,.65)),
        url("https://images.unsplash.com/photo-1576091160399-112ba8d25d1d?auto=format&fit=crop&w=1500&q=85")
        center/cover;
    box-shadow: var(--shadow);
    margin-bottom: 27px;
}

.hero-tag {
    display: inline-block;
    background: #ffffff20;
    border: 1px solid #ffffff40;
    border-radius: 30px;
    padding: 7px 12px;
    font-size: 10px;
    margin-bottom: 12px;
}

.hero h2 {
    margin: 0 0 10px;
    font-size: 28px;
}

.hero p {
    color: #d8eeee;
    font-size: 12px;
    line-height: 1.8;
    max-width: 600px;
    margin: 0;
}

/* SEARCH */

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
    color: var(--muted);
    font-size: 11px;
}

.filter-panel {
    background: var(--glass);
    border: 1px solid var(--line);
    border-radius: 18px;
    padding: 17px;
    display: grid;
    grid-template-columns: 1fr 230px;
    gap: 13px;
    backdrop-filter: blur(20px);
    box-shadow: var(--shadow);
    margin-bottom: 25px;
}

.filter-panel input,
.filter-panel select {
    width: 100%;
    min-height: 46px;
    border: 1px solid var(--line);
    border-radius: 11px;
    background: var(--solid);
    color: var(--txt);
    padding: 12px 14px;
    font: inherit;
    font-size: 12px;
    outline: none;
}

.filter-panel input:focus,
.filter-panel select:focus {
    border-color: var(--teal);
    box-shadow: 0 0 0 3px #00bfae20;
}

/* DOCTOR CARDS */

.doctor-grid {
    display: grid;
    grid-template-columns: repeat(3,minmax(0,1fr));
    gap: 18px;
}

.doctor-card {
    position: relative;
    overflow: hidden;
    padding: 22px;
    border-radius: 20px;
    background: var(--glass);
    border: 1px solid var(--line);
    backdrop-filter: blur(22px);
    box-shadow: var(--shadow);
    transition: .3s;
}

.doctor-card:hover {
    transform: translateY(-6px);
    border-color: #00bfae80;
    box-shadow: 0 18px 40px rgba(0,150,150,.14);
}

.doctor-top {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 10px;
    margin-bottom: 17px;
}

.doctor-icon {
    width: 65px;
    height: 65px;
    border-radius: 19px;
    display: grid;
    place-items: center;
    font-size: 31px;
    color: #008f88;
    background: linear-gradient(135deg,#d4f7ef,#cceafa);
}

.availability {
    background: #d1f5e5;
    color: #087947;
    padding: 7px 10px;
    border-radius: 30px;
    font-size: 10px;
    font-weight: 800;
}

.doctor-card h3 {
    margin: 0 0 10px;
    color: var(--txt);
    font-size: 17px;
    line-height: 1.4;
}

.specialization {
    display: inline-block;
    background: #00bfae20;
    color: #008f88;
    border: 1px solid #00bfae35;
    padding: 7px 11px;
    border-radius: 30px;
    font-size: 10px;
    font-weight: 800;
    margin-bottom: 17px;
}

.doctor-info {
    display: grid;
    gap: 11px;
}

.info-row {
    display: flex;
    align-items: flex-start;
    gap: 9px;
    color: var(--muted);
    font-size: 11px;
    line-height: 1.6;
    overflow-wrap: anywhere;
}

.info-icon {
    flex-shrink: 0;
    width: 20px;
    text-align: center;
}

.book-btn {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    width: 100%;
    margin-top: 20px;
    padding: 13px;
    min-height: 45px;
    border-radius: 11px;
    text-decoration: none;
    color: white !important;
    background: linear-gradient(120deg,#00bfae,#087fc0);
    font-size: 12px;
    font-weight: 800;
    transition: .25s;
}

.book-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 9px 22px #00bfae44;
}

/* EMPTY */

.no-doctors {
    grid-column: 1/-1;
    background: var(--glass);
    border: 1px solid var(--line);
    border-radius: 20px;
    text-align: center;
    padding: 45px 20px;
    backdrop-filter: blur(20px);
}

.no-doctors-icon {
    font-size: 40px;
    margin-bottom: 12px;
}

.no-doctors p {
    color: var(--muted);
    font-size: 12px;
}

/* FOOTER */

.footer {
    margin-top: 32px;
    padding: 18px 0;
    border-top: 1px solid var(--line);
    color: var(--muted);
    font-size: 10px;
    display: flex;
    justify-content: space-between;
    gap: 10px;
}

/* RESPONSIVE */

@media(max-width:1100px) {
    .doctor-grid {
        grid-template-columns: repeat(2,minmax(0,1fr));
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

    .filter-panel {
        grid-template-columns: 1fr;
    }
}

@media(max-width:550px) {
    .doctor-grid {
        grid-template-columns: 1fr;
    }

    .heading h1 {
        font-size: 19px;
    }

    .profile-info {
        display: none;
    }

    .hero {
        padding: 22px 18px;
    }

    .hero h2 {
        font-size: 22px;
    }

    .footer {
        flex-direction: column;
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

        <a href="doctors.php" class="active">
            <span class="menu-icon">♙</span>
            <span class="menu-text">Find Doctors</span>
        </a>

        <a href="my_appointment.php">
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

<!-- MAIN CONTENT -->

<main class="main">

    <header class="topbar">

        <div class="heading">
            <h1>Find Your Doctor</h1>
            <p>Choose the right specialist for your healthcare needs.</p>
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

    <section class="hero">

        <span class="hero-tag">✚ CITY CARE HOSPITAL</span>

        <h2>Meet Our Specialist Doctors</h2>

        <p>
            Your health deserves expert care. Explore our medical
            specialists and book an appointment with the right doctor.
            Compassion • Care • Cure.
        </p>

    </section>

    <div class="section-heading">
        <h3>Our Medical Specialists</h3>
        <span><?= count($doctors) ?> doctor(s) available</span>
    </div>

    <!-- SEARCH AND FILTER -->

    <section class="filter-panel">

        <input
            type="search"
            id="doctorSearch"
            placeholder="🔍 Search doctor name, email or phone..."
            aria-label="Search doctors">

        <select id="specializationFilter" aria-label="Filter specialization">

            <option value="">All Specializations</option>

            <?php foreach ($specializations as $specialization): ?>
                <option value="<?= e(strtolower($specialization)) ?>">
                    <?= e($specialization) ?>
                </option>
            <?php endforeach; ?>

        </select>

    </section>

    <!-- DOCTOR LIST -->

    <section class="doctor-grid" id="doctorGrid">

        <?php if (count($doctors) > 0): ?>

            <?php foreach ($doctors as $doctor): ?>

                <?php
                    $search_text = strtolower(
                        ($doctor["doctor_name"] ?? "") . " " .
                        ($doctor["specialization"] ?? "") . " " .
                        ($doctor["email"] ?? "") . " " .
                        ($doctor["phone"] ?? "")
                    );
                ?>

                <article
                    class="doctor-card"
                    data-search="<?= e($search_text) ?>"
                    data-specialization="<?= e(strtolower($doctor["specialization"] ?? "")) ?>">

                    <div class="doctor-top">

                        <div class="doctor-icon">⚕</div>

                        <span class="availability">
                            ● Available
                        </span>

                    </div>

                    <h3>
                        <?= e($doctor["doctor_name"]) ?>
                    </h3>

                    <span class="specialization">
                        <?= e($doctor["specialization"]) ?>
                    </span>

                    <div class="doctor-info">

                        <div class="info-row">
                            <span class="info-icon">✉</span>
                            <span><?= e($doctor["email"]) ?></span>
                        </div>

                        <div class="info-row">
                            <span class="info-icon">☎</span>
                            <span><?= e($doctor["phone"]) ?></span>
                        </div>

                        <div class="info-row">
                            <span class="info-icon">📅</span>
                            <span>
                                <strong>Available Days:</strong>
                                <?= e($doctor["available_days"]) ?>
                            </span>
                        </div>

                    </div>

                    <a
                        class="book-btn"
                        href="book_appointment.php?doctor_id=<?= (int)$doctor["doctor_id"] ?>">

                        Book Appointment <span>→</span>

                    </a>

                </article>

            <?php endforeach; ?>

        <?php else: ?>

            <div class="no-doctors">
                <div class="no-doctors-icon">🩺</div>
                <h3>No Doctors Available</h3>
                <p>Please check again later.</p>
            </div>

        <?php endif; ?>

        <div class="no-doctors" id="noSearchResults" style="display:none;">
            <div class="no-doctors-icon">🔍</div>
            <h3>No Matching Doctors</h3>
            <p>Try another name or specialization.</p>
        </div>

    </section>

    <footer class="footer">
        <span>© <?= date("Y") ?> City Care Hospital. All rights reserved.</span>
        <span>✚ Compassion • Care • Cure</span>
    </footer>

</main>

<!-- THEME + SEARCH -->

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

/* DOCTOR SEARCH */

const searchInput = document.getElementById("doctorSearch");
const filterInput = document.getElementById("specializationFilter");
const doctorCards = document.querySelectorAll(".doctor-card");
const noResults = document.getElementById("noSearchResults");

function filterDoctors() {

    const search = searchInput.value.toLowerCase().trim();
    const specialization = filterInput.value.toLowerCase();

    let visible = 0;

    doctorCards.forEach(function(card) {

        const text = card.dataset.search || "";
        const category = card.dataset.specialization || "";

        const matchesSearch = text.includes(search);

        const matchesSpecialization =
            !specialization || category === specialization;

        const show = matchesSearch && matchesSpecialization;

        card.style.display = show ? "" : "none";

        if (show) {
            visible++;
        }

    });

    noResults.style.display = visible === 0 ? "block" : "none";
}

searchInput.addEventListener("input", filterDoctors);
filterInput.addEventListener("change", filterDoctors);
</script>

</body>
</html>

<?php
$conn->close();
?>
