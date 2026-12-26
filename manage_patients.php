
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

// Update patient status
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST["update_status"])) {

    $patient_id = (int)$_POST["patient_id"];
    $status = $_POST["status"];

    if (!in_array($status, ["active", "inactive"], true)) {
        $error = "Invalid patient status.";
    } else {

        $stmt = $conn->prepare(
            "UPDATE patients SET status = ? WHERE patient_id = ?"
        );

        $stmt->bind_param("si", $status, $patient_id);

        if ($stmt->execute() && $stmt->affected_rows >= 0) {
            header("Location: manage_patients.php?success=updated");
            exit();
        } else {
            $error = "Unable to update patient status.";
        }

        $stmt->close();
    }
}

// Success message
if (isset($_GET["success"]) && $_GET["success"] == "updated") {
    $message = "Patient status updated successfully!";
}

// Search patients
$search = trim($_GET["search"] ?? "");

if ($search != "") {

    $search_value = "%" . $search . "%";

    $stmt = $conn->prepare(
        "SELECT patient_id, full_name, email, phone, created_at, status
         FROM patients
         WHERE full_name LIKE ? OR email LIKE ? OR phone LIKE ?
         ORDER BY patient_id DESC"
    );

    $stmt->bind_param(
        "sss",
        $search_value,
        $search_value,
        $search_value
    );

    $stmt->execute();
    $result = $stmt->get_result();

} else {

    $result = $conn->query(
        "SELECT patient_id, full_name, email, phone, created_at, status
         FROM patients
         ORDER BY patient_id DESC"
    );
}

// Total patient count
$total_result = $conn->query(
    "SELECT COUNT(*) AS total FROM patients"
);

$total_patients = $total_result->fetch_assoc()["total"];

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Manage Patients - City Care Hospital</title>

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
    max-width: 1150px;
    margin: 30px auto;
    padding: 20px;
}

.box {
    background: white;
    padding: 25px;
    border-radius: 10px;
    margin-bottom: 25px;
    box-shadow: 0 3px 10px rgba(0,0,0,0.06);
}

h2 {
    color: #087f8c;
}

.summary {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
}

.count {
    background: #e0f5f6;
    color: #087f8c;
    padding: 20px 30px;
    border-radius: 8px;
    font-size: 20px;
    font-weight: bold;
}

.search-form {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    margin-top: 20px;
}

input[type="text"] {
    flex: 1;
    min-width: 200px;
    padding: 12px;
    border: 1px solid #ccc;
    border-radius: 6px;
}

button, .btn {
    padding: 11px 17px;
    border: none;
    border-radius: 5px;
    color: white;
    cursor: pointer;
    text-decoration: none;
    font-size: 14px;
}

.search-btn {
    background: #087f8c;
}

.back {
    background: #555;
}

.update {
    background: #087f8c;
}

.message {
    background: #d9f5e3;
    color: #176b37;
    padding: 13px;
    border-radius: 6px;
    margin-bottom: 15px;
}

.error {
    background: #ffe1e1;
    color: #a32121;
    padding: 13px;
    border-radius: 6px;
    margin-bottom: 15px;
}

.table-scroll {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 850px;
}

th, td {
    padding: 13px;
    border-bottom: 1px solid #ddd;
    text-align: left;
}

th {
    background: #087f8c;
    color: white;
}

.status-form {
    display: flex;
    align-items: center;
    gap: 7px;
}

select {
    padding: 9px;
    border: 1px solid #ccc;
    border-radius: 5px;
}

.active {
    color: green;
    font-weight: bold;
}

.inactive {
    color: red;
    font-weight: bold;
}

.empty {
    text-align: center;
    padding: 25px;
    color: #777;
}

@media(max-width: 600px) {
    .container {
        margin: 10px;
        padding: 10px;
    }

    .box {
        padding: 15px;
    }
}

</style>

</head>

<body>

<header>

    <h1>City Care Hospital</h1>
    <p>Manage Patients</p>

</header>

<div class="container">

    <a href="admin.php?page=dashboard" class="btn back">
        Back to Dashboard
    </a>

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

    <div class="box">

        <div class="summary">

            <div>
                <h2>Patient Management</h2>
                <p>View and manage registered patients.</p>
            </div>

            <div class="count">
                Total Patients: <?php echo $total_patients; ?>
            </div>

        </div>

        <form method="GET" class="search-form">

            <input
                type="text"
                name="search"
                placeholder="Search by name, email or phone"
                value="<?php echo htmlspecialchars($search); ?>"
            >

            <button type="submit" class="search-btn">
                Search
            </button>

            <a href="manage_patients.php" class="btn back">
                Clear
            </a>

        </form>

    </div>

    <div class="box">

        <h2>Registered Patients</h2>

        <div class="table-scroll">

            <table>

                <tr>
                    <th>Patient ID</th>
                    <th>Full Name</th>
                    <th>Email</th>
                    <th>Phone</th>
                    <th>Registered Date</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>

                <?php if ($result->num_rows > 0) { ?>

                    <?php while ($patient = $result->fetch_assoc()) { ?>

                    <tr>

                        <td>
                            <?php echo $patient["patient_id"]; ?>
                        </td>

                        <td>
                            <?php echo htmlspecialchars($patient["full_name"]); ?>
                        </td>

                        <td>
                            <?php echo htmlspecialchars($patient["email"]); ?>
                        </td>

                        <td>
                            <?php echo htmlspecialchars($patient["phone"]); ?>
                        </td>

                        <td>
                            <?php echo htmlspecialchars($patient["created_at"]); ?>
                        </td>

                        <td class="<?php echo $patient["status"] == "active" ? "active" : "inactive"; ?>">
                            <?php echo htmlspecialchars($patient["status"]); ?>
                        </td>

                        <td>

                            <form method="POST" class="status-form">

                                <input
                                    type="hidden"
                                    name="patient_id"
                                    value="<?php echo $patient["patient_id"]; ?>"
                                >

                                <select name="status">

                                    <option value="active"
                                        <?php if ($patient["status"] == "active") echo "selected"; ?>>
                                        Active
                                    </option>

                                    <option value="inactive"
                                        <?php if ($patient["status"] == "inactive") echo "selected"; ?>>
                                        Inactive
                                    </option>

                                </select>

                                <button
                                    type="submit"
                                    name="update_status"
                                    class="update"
                                >
                                    Update
                                </button>

                            </form>

                        </td>

                    </tr>

                    <?php } ?>

                <?php } else { ?>

                    <tr>
                        <td colspan="7" class="empty">
                            No patients found.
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

