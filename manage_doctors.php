
<?php
session_start();

if (!isset($_SESSION["admin_id"])) {
    header("Location: admin.php");
    exit();
}

$conn = new mysqli("127.0.0.1", "root", "", "hospital_db", 3307);

if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}

$conn->set_charset("utf8mb4");

$message = "";
$error = "";

// GOOGLE SHEETS CONFIGURATION
require_once __DIR__ . '/google_sheets_config.php';

// GOOGLE SHEETS DOCTOR SYNC FUNCTION
function syncDoctorToGoogleSheet($doctorId, $name, $specialization, $days, $fee, $status) {

    $data = [
        'token' => GOOGLE_SHEETS_TOKEN,
        'sheet' => 'Doctors',
        'action' => 'upsert',
        'values' => [
            $doctorId,
            $name,
            $specialization,
            $days,
            $fee,
            $status
        ]
    ];

    $ch = curl_init(GOOGLE_SHEETS_URL);

    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($data),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 30
    ]);

    $response = curl_exec($ch);
    $curlError = curl_error($ch);

    if ($response === false || trim($response) !== "Success") {
        error_log(
            "Doctor Google Sheets sync failed. Error: " .
            $curlError . " Response: " . $response
        );
    }

    curl_close($ch);
}


// ADD DOCTOR
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST["add_doctor"])) {

    $name = trim($_POST["doctor_name"]);
    $specialization = trim($_POST["specialization"]);
    $email = trim($_POST["email"]);
    $phone = trim($_POST["phone"]);
    $days = trim($_POST["available_days"]);
    $fee = trim($_POST["consultation_fee"]);

    if (
        $name == "" ||
        $specialization == "" ||
        $email == "" ||
        $phone == "" ||
        $days == "" ||
        $fee == "" ||
        !is_numeric($fee) ||
        $fee < 0
    ) {
        $error = "Please fill all fields correctly.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Enter a valid email address.";
    } else {

        $stmt = $conn->prepare(
            "INSERT INTO doctors
            (doctor_name, specialization, email, phone,
             available_days, consultation_fee, status)
            VALUES (?, ?, ?, ?, ?, ?, 'active')"
        );

        $stmt->bind_param(
            "sssssd",
            $name,
            $specialization,
            $email,
            $phone,
            $days,
            $fee
        );

        if ($stmt->execute()) {

            $doctor_id = $stmt->insert_id;

            try {
                syncDoctorToGoogleSheet(
                    $doctor_id,
                    $name,
                    $specialization,
                    $days,
                    $fee,
                    'active'
                );
            } catch (Throwable $e) {
                error_log("Doctor sync error: " . $e->getMessage());
            }

            header("Location: manage_doctors.php?success=added");
            exit();

        } else {

            $error = ($stmt->errno == 1062)
                ? "This doctor email already exists."
                : "Unable to add doctor.";
        }

        $stmt->close();
    }
}


// UPDATE DOCTOR
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST["update_doctor"])) {

    $id = (int)$_POST["doctor_id"];
    $name = trim($_POST["doctor_name"]);
    $specialization = trim($_POST["specialization"]);
    $email = trim($_POST["email"]);
    $phone = trim($_POST["phone"]);
    $days = trim($_POST["available_days"]);
    $fee = trim($_POST["consultation_fee"]);
    $status = $_POST["status"];

    if (
        $name == "" ||
        $specialization == "" ||
        $email == "" ||
        $phone == "" ||
        $days == "" ||
        $fee == "" ||
        !is_numeric($fee) ||
        $fee < 0
    ) {
        $error = "Please fill all fields correctly.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Enter a valid email address.";
    } elseif (!in_array($status, ["active", "inactive"], true)) {
        $error = "Invalid doctor status.";
    } else {

        $stmt = $conn->prepare(
            "UPDATE doctors
             SET doctor_name=?,
                 specialization=?,
                 email=?,
                 phone=?,
                 available_days=?,
                 consultation_fee=?,
                 status=?
             WHERE doctor_id=?"
        );

        $stmt->bind_param(
            "ssssdssi",
            $name,
            $specialization,
            $email,
            $phone,
            $days,
            $fee,
            $status,
            $id
        );

        if ($stmt->execute()) {

            try {
                syncDoctorToGoogleSheet(
                    $id,
                    $name,
                    $specialization,
                    $days,
                    $fee,
                    $status
                );
            } catch (Throwable $e) {
                error_log("Doctor sync error: " . $e->getMessage());
            }

            header("Location: manage_doctors.php?success=updated");
            exit();

        } else {

            $error = ($stmt->errno == 1062)
                ? "This doctor email already exists."
                : "Unable to update doctor.";
        }

        $stmt->close();
    }
}


// DELETE DOCTOR (SOFT DELETE)
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST["delete_doctor"])) {

    $id = (int)$_POST["doctor_id"];

    $stmt = $conn->prepare(
        "UPDATE doctors SET status='inactive' WHERE doctor_id=?"
    );

    $stmt->bind_param("i", $id);

    if ($stmt->execute() && $stmt->affected_rows > 0) {

        $get = $conn->prepare(
            "SELECT doctor_name, specialization,
                    available_days, consultation_fee
             FROM doctors
             WHERE doctor_id=?"
        );

        $get->bind_param("i", $id);
        $get->execute();

        $doctor = $get->get_result()->fetch_assoc();

        if ($doctor) {
            try {
                syncDoctorToGoogleSheet(
                    $id,
                    $doctor["doctor_name"],
                    $doctor["specialization"],
                    $doctor["available_days"],
                    $doctor["consultation_fee"],
                    'inactive'
                );
            } catch (Throwable $e) {
                error_log("Doctor sync error: " . $e->getMessage());
            }
        }

        $get->close();

        header("Location: manage_doctors.php?success=deleted");
        exit();

    } else {

        $error = "Doctor could not be removed.";
    }

    $stmt->close();
}


// SUCCESS MESSAGES
if (isset($_GET["success"])) {

    if ($_GET["success"] == "added") {
        $message = "Doctor added successfully!";
    } elseif ($_GET["success"] == "updated") {
        $message = "Doctor details updated successfully!";
    } elseif ($_GET["success"] == "deleted") {
        $message = "Doctor removed from active list successfully!";
    }
}


// GET DOCTOR FOR EDITING
$edit_doctor = null;

if (isset($_GET["edit"])) {

    $id = (int)$_GET["edit"];

    $stmt = $conn->prepare(
        "SELECT * FROM doctors WHERE doctor_id=?"
    );

    $stmt->bind_param("i", $id);
    $stmt->execute();

    $edit_doctor = $stmt->get_result()->fetch_assoc();

    $stmt->close();
}


// GET ALL DOCTORS
$result = $conn->query(
    "SELECT * FROM doctors ORDER BY doctor_id DESC"
);

?>

<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Manage Doctors - City Care Hospital</title>

<style>

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: Arial, sans-serif;
    background: #f1f6fa;
    color: #333;
}

header {
    background: #087f8c;
    color: white;
    text-align: center;
    padding: 20px;
}

.container {
    max-width: 1100px;
    margin: 30px auto;
    padding: 20px;
}

.form-box, .table-box {
    background: white;
    padding: 25px;
    border-radius: 10px;
    margin-bottom: 25px;
    box-shadow: 0 3px 10px rgba(0,0,0,0.06);
}

h2 {
    color: #087f8c;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 15px;
}

label {
    display: block;
    font-weight: bold;
    margin-bottom: 7px;
}

input, select {
    width: 100%;
    padding: 11px;
    border: 1px solid #ccc;
    border-radius: 6px;
}

button, .btn {
    display: inline-block;
    padding: 10px 16px;
    border: none;
    border-radius: 5px;
    color: white;
    cursor: pointer;
    text-decoration: none;
    font-size: 14px;
}

.submit {
    background: #087f8c;
    margin-top: 20px;
}

.edit {
    background: #e6a23c;
}

.delete {
    background: #d9534f;
}

.back {
    background: #555;
}

.message {
    padding: 13px;
    background: #d9f5e3;
    color: #176b37;
    border-radius: 6px;
    margin-bottom: 15px;
}

.error {
    padding: 13px;
    background: #ffe1e1;
    color: #a32121;
    border-radius: 6px;
    margin-bottom: 15px;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 850px;
}

th, td {
    padding: 12px;
    border-bottom: 1px solid #ddd;
    text-align: left;
}

th {
    background: #087f8c;
    color: white;
}

.table-scroll {
    overflow-x: auto;
}

.active {
    color: green;
    font-weight: bold;
}

.inactive {
    color: red;
    font-weight: bold;
}

.actions {
    display: flex;
    gap: 6px;
    align-items: center;
}

@media(max-width: 650px) {
    .form-grid {
        grid-template-columns: 1fr;
    }
}

</style>
</head>

<body>

<header>
    <h1>City Care Hospital</h1>
    <p>Manage Doctors</p>
</header>

<div class="container">

    <a href="admin.php?page=dashboard" class="btn back">Back to Dashboard</a>

    <br><br>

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

    <div class="form-box">

        <h2>
            <?php echo $edit_doctor ? "Edit Doctor Details" : "Add New Doctor"; ?>
        </h2>

        <form method="POST" action="manage_doctors.php">

            <?php if ($edit_doctor) { ?>
                <input type="hidden" name="doctor_id"
                       value="<?php echo $edit_doctor["doctor_id"]; ?>">
            <?php } ?>

            <div class="form-grid">

                <div>
                    <label>Doctor Name</label>
                    <input type="text" name="doctor_name"
                        value="<?php echo htmlspecialchars($edit_doctor["doctor_name"] ?? ""); ?>"
                        required>
                </div>

                <div>
                    <label>Specialization</label>
                    <input type="text" name="specialization"
                        value="<?php echo htmlspecialchars($edit_doctor["specialization"] ?? ""); ?>"
                        required>
                </div>

                <div>
                    <label>Email</label>
                    <input type="email" name="email"
                        value="<?php echo htmlspecialchars($edit_doctor["email"] ?? ""); ?>"
                        required>
                </div>

                <div>
                    <label>Phone Number</label>
                    <input type="text" name="phone"
                        value="<?php echo htmlspecialchars($edit_doctor["phone"] ?? ""); ?>"
                        required>
                </div>

                <div>
                    <label>Available Days</label>
                    <input type="text" name="available_days"
                        placeholder="Monday, Wednesday, Friday"
                        value="<?php echo htmlspecialchars($edit_doctor["available_days"] ?? ""); ?>"
                        required>
                </div>

                <div>
                    <label>Consultation Fee (LKR)</label>
                    <input type="number"
                        name="consultation_fee"
                        step="0.01"
                        min="0"
                        value="<?php echo htmlspecialchars($edit_doctor["consultation_fee"] ?? ""); ?>"
                        required>
                </div>

                <?php if ($edit_doctor) { ?>
                <div>
                    <label>Status</label>
                    <select name="status">

                        <option value="active"
                            <?php if ($edit_doctor["status"] == "active") echo "selected"; ?>>
                            Active
                        </option>

                        <option value="inactive"
                            <?php if ($edit_doctor["status"] == "inactive") echo "selected"; ?>>
                            Inactive
                        </option>

                    </select>
                </div>
                <?php } ?>

            </div>

            <?php if ($edit_doctor) { ?>

                <button type="submit" name="update_doctor" class="submit">
                    Update Doctor
                </button>

                <a href="manage_doctors.php" class="btn back">Cancel</a>

            <?php } else { ?>

                <button type="submit" name="add_doctor" class="submit">
                    Add Doctor
                </button>

            <?php } ?>

        </form>

    </div>

    <div class="table-box">

        <h2>Doctor List</h2>

        <div class="table-scroll">

            <table>

                <tr>
                    <th>ID</th>
                    <th>Doctor Name</th>
                    <th>Specialization</th>
                    <th>Email</th>
                    <th>Phone</th>
                    <th>Available Days</th>
                    <th>Consultation Fee</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>

                <?php while ($doctor = $result->fetch_assoc()) { ?>

                <tr>

                    <td><?php echo $doctor["doctor_id"]; ?></td>

                    <td><?php echo htmlspecialchars($doctor["doctor_name"]); ?></td>

                    <td><?php echo htmlspecialchars($doctor["specialization"]); ?></td>

                    <td><?php echo htmlspecialchars($doctor["email"]); ?></td>

                    <td><?php echo htmlspecialchars($doctor["phone"]); ?></td>

                    <td><?php echo htmlspecialchars($doctor["available_days"]); ?></td>

                    <td>
                        LKR <?php echo number_format((float)$doctor["consultation_fee"], 2); ?>
                    </td>

                    <td class="<?php echo $doctor["status"] == "active" ? "active" : "inactive"; ?>">
                        <?php echo htmlspecialchars($doctor["status"]); ?>
                    </td>

                    <td>
                        <div class="actions">

                            <a class="btn edit"
                               href="manage_doctors.php?edit=<?php echo $doctor["doctor_id"]; ?>">
                                Edit
                            </a>

                            <?php if ($doctor["status"] == "active") { ?>

                            <form method="POST" action="manage_doctors.php"
                                  onsubmit="return confirm('Remove this doctor from the active list?');">

                                <input type="hidden" name="doctor_id"
                                       value="<?php echo $doctor["doctor_id"]; ?>">

                                <button type="submit" name="delete_doctor" class="delete">
                                    Delete
                                </button>

                            </form>

                            <?php } ?>

                        </div>
                    </td>

                </tr>

                <?php } ?>

            </table>

        </div>

    </div>

</div>

</body>
</html>

<?php
$conn->close();
?>
