
<?php
session_start();

if (!isset($_SESSION["admin_id"])) {
    header("Location: admin.php");
    exit;
}

$conn = new mysqli("127.0.0.1", "root", "", "hospital_db", 3307);
if ($conn->connect_error) die("Database connection failed.");
$conn->set_charset("utf8mb4");

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$message = "";
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"] ?? "")) {
        $error = "Invalid request. Please refresh the page.";
    } else {

        $action = $_POST["action"] ?? "";

        if ($action === "create") {
            $name = trim($_POST["full_name"] ?? "");
            $email = trim($_POST["email"] ?? "");
            $phone = trim($_POST["phone"] ?? "");
            $password = $_POST["password"] ?? "";

            if ($name === "" || !filter_var($email, FILTER_VALIDATE_EMAIL) ||
                $phone === "" || strlen($password) < 8) {
                $error = "Enter valid details. Password must be at least 8 characters.";
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);

                $stmt = $conn->prepare("
                    INSERT INTO receptionist_accounts
                    (full_name, email, phone, password_hash, status)
                    VALUES (?, ?, ?, ?, 'active')
                ");

                $stmt->bind_param("ssss", $name, $email, $phone, $hash);

                if ($stmt->execute()) {
                    $message = "Receptionist account created successfully.";
                } else {
                    $error = $stmt->errno === 1062
                        ? "This email already has an account."
                        : "Unable to create account. Please check the details.";
                }

                $stmt->close();
            }
        }

        if ($action === "status") {
            $id = (int)($_POST["receptionist_id"] ?? 0);
            $status = $_POST["status"] ?? "";

            if ($id > 0 && in_array($status, ["active", "inactive"], true)) {
                $stmt = $conn->prepare("
                    UPDATE receptionist_accounts
                    SET status = ?
                    WHERE receptionist_id = ?
                ");
                $stmt->bind_param("si", $status, $id);

                if ($stmt->execute()) {
                    $message = "Receptionist account status updated.";
                } else {
                    $error = "Unable to update account status.";
                }

                $stmt->close();
            } else {
                $error = "Invalid account status.";
            }
        }
    }
}

$accounts = $conn->query("
    SELECT receptionist_id, full_name, email, phone, status, created_at
    FROM receptionist_accounts
    ORDER BY receptionist_id DESC
");
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Receptionist Accounts | City Care Hospital</title>
<style>
:root{--bg:#071b35;--card:rgba(255,255,255,.08);--text:#f1f5f9;--muted:#b8c7d9;--line:rgba(255,255,255,.14);--accent:#20c6b2}
body.light{--bg:#edf5fa;--card:#fff;--text:#102a43;--muted:#64748b;--line:#dbe5ed;--accent:#0d9488}
*{box-sizing:border-box}
body{margin:0;padding:25px 4%;font-family:Arial;background:var(--bg);color:var(--text)}
.container{max-width:1150px;margin:auto}
header{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:25px}
h1,h2{color:var(--accent)}
.card{background:var(--card);border:1px solid var(--line);border-radius:16px;padding:22px;margin-bottom:24px}
input{width:100%;padding:13px;margin:7px 0 15px;border:1px solid #94a3b8;border-radius:9px;background:transparent;color:var(--text)}
label{font-weight:bold}
button,a{padding:11px 15px;border:0;border-radius:9px;background:#0d9488;color:white;text-decoration:none;cursor:pointer;font-weight:bold}
.secondary{background:#475569}
table{width:100%;border-collapse:collapse;min-width:700px}
th,td{text-align:left;padding:13px;border-bottom:1px solid var(--line)}
th{color:var(--accent)}
.table-wrap{overflow-x:auto}
.message{padding:12px;border-radius:9px;margin-bottom:15px;background:#dcfce7;color:#166534}
.error{padding:12px;border-radius:9px;margin-bottom:15px;background:#fee2e2;color:#991b1b}
.inline-form{display:inline}
.theme{background:var(--card);color:var(--text);border:1px solid var(--line)}
</style>
</head>
<body>
<div class="container">
<header>
    <div>
        <h1>✚ Receptionist Accounts</h1>
        <p>City Care Hospital – Admin Management</p>
    </div>
    <div>
        <button class="theme" onclick="toggleTheme()" id="themeBtn">☀️</button>
        <a href="admin.php">Admin Dashboard</a>
    </div>
</header>

<?php if ($message): ?>
    <div class="message"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="error"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<section class="card">
    <h2>Create Receptionist Account</h2>

    <form method="POST">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>">
        <input type="hidden" name="action" value="create">

        <label>Full Name</label>
        <input type="text" name="full_name" maxlength="100" required>

        <label>Email</label>
        <input type="email" name="email" maxlength="100" required>

        <label>Phone</label>
        <input type="text" name="phone" maxlength="15" required>

        <label>Password (minimum 8 characters)</label>
        <input type="password" name="password" minlength="8" required>

        <button type="submit">Create Account</button>
    </form>
</section>

<section class="card">
    <h2>Receptionist Account List</h2>

    <div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Name</th>
                <th>Email</th>
                <th>Phone</th>
                <th>Status</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
        <?php if ($accounts && $accounts->num_rows > 0): ?>
            <?php while ($row = $accounts->fetch_assoc()): ?>
            <tr>
                <td><?= (int)$row["receptionist_id"] ?></td>
                <td><?= htmlspecialchars($row["full_name"]) ?></td>
                <td><?= htmlspecialchars($row["email"]) ?></td>
                <td><?= htmlspecialchars($row["phone"]) ?></td>
                <td><?= htmlspecialchars($row["status"]) ?></td>
                <td>
                    <form method="POST" class="inline-form">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>">
                        <input type="hidden" name="action" value="status">
                        <input type="hidden" name="receptionist_id" value="<?= (int)$row["receptionist_id"] ?>">
                        <input type="hidden" name="status" value="<?= $row["status"] === "active" ? "inactive" : "active" ?>">
                        <button type="submit">
                            <?= $row["status"] === "active" ? "Deactivate" : "Activate" ?>
                        </button>
                    </form>
                </td>
            </tr>
            <?php endwhile; ?>
        <?php else: ?>
            <tr><td colspan="6">No receptionist accounts created yet.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
    </div>
</section>
</div>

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
