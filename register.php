
<?php
$message = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $conn = new mysqli("127.0.0.1", "root", "", "hospital_db", 3307);

    if ($conn->connect_error) {
        die("Database connection failed: " . $conn->connect_error);
    }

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

            $message = "This email is already registered!";

        } else {

            $hashed_password = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            $stmt = $conn->prepare(
                "INSERT INTO patients (full_name, email, phone, password)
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

                $patient_id = $stmt->insert_id;

                $message = "Registration successful!";

                // GOOGLE SHEETS AUTOMATIC SYNC
                try {

                    require_once __DIR__ . '/google_sheets_config.php';

                    $data = [
                        'token' => GOOGLE_SHEETS_TOKEN,
                        'sheet' => 'patient',
                        'values' => [
                            $patient_id,
                            $fullname,
                            $email,
                            $phone
                        ]
                    ];

                    $ch = curl_init(GOOGLE_SHEETS_URL);

                    curl_setopt_array($ch, [
                        CURLOPT_POST => true,
                        CURLOPT_POSTFIELDS => json_encode($data),
                        CURLOPT_HTTPHEADER => [
                            'Content-Type: application/json'
                        ],
                        CURLOPT_RETURNTRANSFER => true,
                        CURLOPT_FOLLOWLOCATION => true,
                        CURLOPT_TIMEOUT => 30
                    ]);

                    $response = curl_exec($ch);

                    if (
                        $response === false ||
                        trim($response) !== "Success"
                    ) {
                        error_log(
                            "Google Sheets sync failed: " .
                            curl_error($ch) .
                            " Response: " . $response
                        );
                    }

                    curl_close($ch);

                } catch (Throwable $e) {

                    error_log(
                        "Google Sheets error: " . $e->getMessage()
                    );

                }

            } else {

                $message = "Registration failed. Please try again.";

            }

            $stmt->close();
        }

        $check->close();
    }

    $conn->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Patient Registration - City Care Hospital</title>

    <style>
        * { box-sizing: border-box; }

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
            max-width: 450px;
            background: white;
            margin: 35px auto;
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
            margin-top: 15px;
            font-weight: bold;
        }

        input {
            width: 100%;
            padding: 12px;
            margin-top: 7px;
            border: 1px solid #ccc;
            border-radius: 5px;
            font-size: 15px;
        }

        button {
            width: 100%;
            padding: 13px;
            margin-top: 22px;
            background: #087e8b;
            color: white;
            border: none;
            border-radius: 5px;
            font-size: 16px;
            cursor: pointer;
        }

        button:hover { background: #07575b; }

        .login {
            text-align: center;
            margin-top: 18px;
        }

        .login a { color: #087e8b; }

        .message {
            text-align: center;
            color: #07575b;
            font-weight: bold;
        }
    </style>
</head>

<body>

    <header>
        <h1>CITY CARE HOSPITAL</h1>
        <p>Patient Registration</p>
    </header>

    <div class="container">

        <h2>Create Your Account</h2>

        <?php if ($message != ""): ?>
            <p class="message">
                <?php echo htmlspecialchars($message); ?>
            </p>
        <?php endif; ?>

        <form action="" method="POST">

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

        <div class="login">
            Already have an account?
            <a href="login.php">Login Here</a>
        </div>

    </div>

</body>
</html>
