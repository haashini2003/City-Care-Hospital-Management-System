
<?php
session_start();

$role = $_GET["role"] ?? "";

/* DOCTOR LOGOUT */
if ($role === "doctor") {

    unset(
        $_SESSION["doctor_account_id"],
        $_SESSION["doctor_id"],
        $_SESSION["doctor_name"],
        $_SESSION["doctor_email"]
    );

    session_regenerate_id(true);

    header("Location: doctor_login.php");
    exit;
}

/* RECEPTIONIST LOGOUT */
if ($role === "receptionist") {

    unset(
        $_SESSION["receptionist_id"],
        $_SESSION["receptionist_name"],
        $_SESSION["receptionist_email"]
    );

    session_regenerate_id(true);

    header("Location: receptionist_login.php");
    exit;
}

/* ADMIN LOGOUT */
if ($role === "admin") {

    unset(
        $_SESSION["admin_id"],
        $_SESSION["admin_username"]
    );

    session_regenerate_id(true);

    header("Location: admin.php");
    exit;
}

/* EXISTING PATIENT LOGOUT */
session_unset();
session_destroy();

header("Location: login.php");
exit;
?>
