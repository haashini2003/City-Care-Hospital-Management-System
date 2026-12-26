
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

$patient_id = $_SESSION["patient_id"];
$message = "";
$error = "";

// Update profile
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST["update_profile"])) {

    $full_name = trim($_POST["full_name"]);
    $phone = trim($_POST["phone"]);

    if ($full_name == "" || $phone == "") {
        $error = "Please fill all required fields.";
    } elseif (!preg_match('/^[0-9+\-\s]{7,15}$/', $phone)) {
        $error = "Please enter a valid phone number.";
    } else {

        $update = $conn->prepare(
            "UPDATE patients SET full_name = ?, phone = ? WHERE patient_id = ?"
        );

        $update->bind_param("ssi", $full_name, $phone, $patient_id);

        if ($update->execute()) {
            $_SESSION["patient_name"] = $full_name;
            $message = "Profile updated successfully!";
        } else {
            $error = "Unable to update profile.";
        }

        $update->close();
    }
}

// Change password
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST["change_password"])) {

    $current_password = $_POST["current_password"];
    $new_password = $_POST["new_password"];
    $confirm_password = $_POST["confirm_password"];

    $check = $conn->prepare(
        "SELECT password FROM patients WHERE patient_id = ?"
    );

    $check->bind_param("i", $patient_id);
    $check->execute();

    $password_result = $check->get_result();
    $patient_password = $password_result->fetch_assoc();

    if (!password_verify($current_password, $patient_password["password"])) {
        $error = "Current password is incorrect.";
    } elseif (strlen($new_password) < 8) {
        $error = "New password must contain at least 8 characters.";
    } elseif ($new_password != $confirm_password) {
        $error = "New passwords do not match.";
    } else {

        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);

        $update_password = $conn->prepare(
            "UPDATE patients SET password = ? WHERE patient_id = ?"
        );

        $update_password->bind_param("si", $hashed_password, $patient_id);

        if ($update_password->execute()) {
            $message = "Password changed successfully!";
        } else {
            $error = "Unable to change password.";
        }

        $update_password->close();
    }

    $check->close();
}

// Get current patient details
$stmt = $conn->prepare(
    "SELECT full_name, email, phone FROM patients WHERE patient_id = ?"
);

$stmt->bind_param("i", $patient_id);
$stmt->execute();

$result = $stmt->get_result();
$patient = $result->fetch_assoc();

if (!$patient) {
    session_unset();
    session_destroy();
    header("Location: index.php");
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>My Profile - City Care Hospital</title>

<style>

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: Arial, sans-serif;
    background: #f1f6fa;
    color: #263238;
}

header {
    background: #087f8c;
    color: white;
    text-align: center;
    padding: 22px;
}

nav {
    background: white;
    padding: 15px;
    text-align: center;
}

nav a {
    text-decoration: none;
    color: #087f8c;
    font-weight: bold;
    margin: 0 12px;
}

.container {
    width: 90%;
    max-width: 650px;
    margin: 35px auto;
}

.profile-card {
    background: white;
    padding: 28px;
    border-radius: 12px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.08);
    margin-bottom: 25px;
}

h2 {
    color: #087f8c;
    text-align: center;
}

label {
    display: block;
    margin-top: 18px;
    font-weight: bold;
}

input {
    width: 100%;
    padding: 12px;
    margin-top: 8px;
    border: 1px solid #ccc;
    border-radius: 6px;
    font-size: 15px;
}

input:focus {
    outline: none;
    border-color: #087f8c;
}

input[readonly] {
    background: #eeeeee;
    cursor: not-allowed;
}

button {
    width: 100%;
    padding: 13px;
    margin-top: 22px;
    border: none;
    border-radius: 7px;
    background: #087f8c;
    color: white;
    font-size: 16px;
    font-weight: bold;
    cursor: pointer;
}

button:hover {
    background: #05636d;
}

.message {
    background: #d9f5e3;
    color: #176b37;
    padding: 13px;
    border-radius: 7px;
    margin-bottom: 18px;
    text-align: center;
}

.error {
    background: #ffe1e1;
    color: #a32121;
    padding: 13px;
    border-radius: 7px;
    margin-bottom: 18px;
    text-align: center;
}

.back {
    display: block;
    text-align: center;
    margin: 20px;
    color: #087f8c;
    text-decoration: none;
    font-weight: bold;
}

footer {
    background: #087f8c;
    color: white;
    text-align: center;
    padding: 15px;
    margin-top: 40px;
}

</style>

</head>

<body>

<header>
    <h1>City Care Hospital</h1>
    <p>Hospital Appointment Booking System</p>
</header>

<nav>
    <a href="patient_dashboard.php">Dashboard</a>
    <a href="doctors.php">Doctors</a>
    <a href="my_appointments.php">My Appointments</a>
    <a href="logout.php">Logout</a>
</nav>

<div class="container">

    <?php if ($message != "") { ?>
        <div class="message">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php } ?>

    <?php if ($error != "") { ?>
        <div class="error">
            <?php echo htmlspecialchars($error); ?>
        </div>
    <?php } ?>

    <div class="profile-card">

        <h2>My Profile</h2>

        <form method="POST">

            <label>Full Name</label>

            <input
                type="text"
                name="full_name"
                value="<?php echo htmlspecialchars($patient["full_name"]); ?>"
                required
            >

            <label>Email Address</label>

            <input
                type="email"
                value="<?php echo htmlspecialchars($patient["email"]); ?>"
                readonly
            >

            <label>Phone Number</label>

            <input
                type="text"
                name="phone"
                value="<?php echo htmlspecialchars($patient["phone"] ?? ""); ?>"
                maxlength="15"
                required
            >

            <button type="submit" name="update_profile">
                Update Profile
            </button>

        </form>

    </div>

    <div class="profile-card">

        <h2>Change Password</h2>

        <form method="POST">

            <label>Current Password</label>

            <input
                type="password"
                name="current_password"
                required
            >

            <label>New Password</label>

            <input
                type="password"
                name="new_password"
                minlength="8"
                required
            >

            <label>Confirm New Password</label>

            <input
                type="password"
                name="confirm_password"
                minlength="8"
                required
            >

            <button type="submit" name="change_password">
                Change Password
            </button>

        </form>

    </div>

    <a href="patient_dashboard.php" class="back">
        ← Back to Dashboard
    </a>

</div>

<footer>
    <p>© 2026 City Care Hospital</p>
</footer>

</body>
</html>

<?php
$stmt->close();
$conn->close();
?>

