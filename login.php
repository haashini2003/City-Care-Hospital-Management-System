
<?php
session_start();

$message = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $conn = new mysqli("127.0.0.1", "root", "", "hospital_db", 3307);

    if ($conn->connect_error) {
        die("Database connection failed: " . $conn->connect_error);
    }

    $email = trim($_POST["email"]);
    $password = $_POST["password"];

    $stmt = $conn->prepare(
        "SELECT patient_id, full_name, password FROM patients WHERE email = ?"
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
    $conn->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Patient Login - City Care Hospital</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #eaf6f8;
        }

        header {
            background: #087e8b;
            color: white;
            text-align: center;
            padding: 20px;
        }

        .container {
            width: 90%;
            max-width: 400px;
            background: white;
            margin: 60px auto;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 3px 12px #00000020;
        }

        h2 {
            text-align: center;
            color: #07575b;
        }

        label {
            display: block;
            margin-top: 20px;
            font-weight: bold;
        }

        input {
            width: 100%;
            padding: 12px;
            margin-top: 8px;
            border: 1px solid #ccc;
            border-radius: 5px;
            font-size: 15px;
        }

        button {
            width: 100%;
            padding: 13px;
            margin-top: 25px;
            background: #087e8b;
            color: white;
            border: none;
            border-radius: 5px;
            font-size: 16px;
            cursor: pointer;
        }

        button:hover {
            background: #07575b;
        }

        .links {
            text-align: center;
            margin-top: 20px;
        }

        a {
            color: #087e8b;
        }

        .message {
            text-align: center;
            color: #c0392b;
            font-weight: bold;
        }
    </style>
</head>

<body>

    <header>
        <h1>CITY CARE HOSPITAL</h1>
        <p>Patient Login</p>
    </header>

    <div class="container">

        <h2>Welcome Back!</h2>

        <?php if ($message != ""): ?>
            <p class="message">
                <?php echo htmlspecialchars($message); ?>
            </p>
        <?php endif; ?>

        <form action="" method="POST">

            <label>Email Address</label>
            <input type="email" name="email"
                   placeholder="Enter your email" required>

            <label>Password</label>
            <input type="password" name="password"
                   placeholder="Enter your password" required>

            <button type="submit">Login</button>

        </form>

        <div class="links">
            Don't have an account?
            <a href="register.php">Register Here</a>
            <br><br>
            <a href="index.php">Back to Home</a>
        </div>

    </div>

</body>
</html>
