<?php
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Route based on user role
switch ($_SESSION['role']) {
    case 'patient':
        header("Location: patient_dashboard.php");
        break;
    case 'therapist':
        header("Location: therapist_dashboard.php");
        break;
    case 'admin':
        header("Location: admin_dashboard.php");
        break;
    default:
        header("Location: login.php");
        break;
}
exit();
?>