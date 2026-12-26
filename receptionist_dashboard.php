
<?php
session_start();

if (!isset($_SESSION["receptionist_id"])) {
    header("Location: receptionist_login.php");
    exit;
}

$conn = new mysqli("127.0.0.1", "root", "", "hospital_db", 3307);
if ($conn->connect_error) die("Database connection failed.");
$conn->set_charset("utf8mb4");

$name = $_SESSION["receptionist_name"] ?? "Receptionist";

$stats = ["total"=>0,"today"=>0,"pending"=>0,"confirmed"=>0];

$result = $conn->query("
    SELECT
        COUNT(*) AS total,
        SUM(appointment_date = CURDATE()) AS today,
        SUM(status = 'pending') AS pending,
        SUM(status IN ('confirmed','approved')) AS confirmed
    FROM appointments
");
if ($result) $stats = $result->fetch_assoc();

$appointments = $conn->query("
    SELECT
        a.appointment_id,
        a.appointment_date,
        a.appointment_time,
        a.token_number,
        a.status,
        p.full_name,
        p.phone,
        d.doctor_name
    FROM appointments a
    LEFT JOIN patients p ON a.patient_id = p.patient_id
    LEFT JOIN doctors d ON a.doctor_id = d.doctor_id
    ORDER BY a.appointment_date DESC, a.appointment_time DESC
    LIMIT 100
");
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Receptionist Dashboard | City Care Hospital</title>
<style>
:root{--bg:#071b35;--card:rgba(255,255,255,.08);--text:#f1f5f9;--muted:#b8c7d9;--line:rgba(255,255,255,.13);--accent:#20c6b2}
body.light{--bg:#edf5fa;--card:#fff;--text:#102a43;--muted:#64748b;--line:#dbe5ed;--accent:#0d9488}
*{box-sizing:border-box}
body{margin:0;font-family:Arial;background:var(--bg);color:var(--text)}
header{padding:20px 5%;display:flex;justify-content:space-between;align-items:center;gap:15px;flex-wrap:wrap;border-bottom:1px solid var(--line)}
header h2{margin:0;color:var(--accent)}
nav{display:flex;gap:10px;flex-wrap:wrap;align-items:center}
a,.theme{color:var(--text);text-decoration:none;padding:10px 14px;border:1px solid var(--line);border-radius:9px;background:var(--card);cursor:pointer}
main{padding:30px 5%;max-width:1400px;margin:auto}
.welcome{margin-bottom:25px}
.welcome p,.muted{color:var(--muted)}
.stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:16px;margin-bottom:30px}
.card{background:var(--card);border:1px solid var(--line);border-radius:16px;padding:22px}
.card small{color:var(--muted)}
.card h2{font-size:30px;margin:12px 0 0;color:var(--accent)}
.table-wrap{overflow-x:auto;background:var(--card);border:1px solid var(--line);border-radius:15px}
table{width:100%;border-collapse:collapse;min-width:800px}
th,td{text-align:left;padding:14px;border-bottom:1px solid var(--line)}
th{color:var(--accent)}
footer{text-align:center;color:var(--muted);padding:25px}
@media(max-width:600px){main{padding:20px 4%}header{padding:16px 4%}}
</style>
</head>
<body>
<header>
    <h2>✚ City Care Hospital</h2>
    <nav>
        <button class="theme" onclick="toggleTheme()" id="themeBtn">☀️</button>
        <a href="receptionist_dashboard.php">Dashboard</a>
        <a href="logout.php?role=receptionist">Logout</a>
    </nav>
</header>

<main>
    <section class="welcome">
        <h1>Welcome, <?= htmlspecialchars($name) ?> 👋</h1>
        <p>Receptionist Dashboard – Hospital appointment overview.</p>
    </section>

    <section class="stats">
        <div class="card"><small>Total Appointments</small><h2><?= (int)$stats["total"] ?></h2></div>
        <div class="card"><small>Today's Appointments</small><h2><?= (int)$stats["today"] ?></h2></div>
        <div class="card"><small>Pending Appointments</small><h2><?= (int)$stats["pending"] ?></h2></div>
        <div class="card"><small>Confirmed Appointments</small><h2><?= (int)$stats["confirmed"] ?></h2></div>
    </section>

    <h2>All Appointments</h2>
    <p class="muted">Recent hospital appointments.</p>

    <div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>ID</th><th>Patient</th><th>Phone</th>
                <th>Doctor</th><th>Date</th><th>Time</th>
                <th>Token</th><th>Status</th>
            </tr>
        </thead>
        <tbody>
        <?php if ($appointments && $appointments->num_rows > 0): ?>
            <?php while ($row = $appointments->fetch_assoc()): ?>
            <tr>
                <td>#<?= (int)$row["appointment_id"] ?></td>
                <td><?= htmlspecialchars($row["full_name"] ?? "Patient") ?></td>
                <td><?= htmlspecialchars($row["phone"] ?? "-") ?></td>
                <td><?= htmlspecialchars($row["doctor_name"] ?? "-") ?></td>
                <td><?= htmlspecialchars($row["appointment_date"]) ?></td>
                <td><?= htmlspecialchars($row["appointment_time"]) ?></td>
                <td><?= htmlspecialchars((string)$row["token_number"]) ?></td>
                <td><?= htmlspecialchars($row["status"]) ?></td>
            </tr>
            <?php endwhile; ?>
        <?php else: ?>
            <tr><td colspan="8">No appointments found.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
    </div>
</main>

<footer>© <?= date("Y") ?> City Care Hospital</footer>
<script>
function toggleTheme(){
 const light=document.body.classList.toggle("light");
 localStorage.setItem("citycare_theme",light?"light":"dark");
 document.getElementById("themeBtn").textContent=light?"🌙":"☀️";
}
const saved=localStorage.getItem("citycare_theme")||"dark";
if(saved==="light")document.body.classList.add("light");
document.getElementById("themeBtn").textContent=saved==="light"?"🌙":"☀️";
</script>
</body>
</html>
<?php $conn->close(); ?>
