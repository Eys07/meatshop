<?php
session_start();
include 'auth_check.php'; // Ensure the user is authenticated

// Check if session variables are set
if (!isset($_SESSION['role']) || !isset($_SESSION['username'])) {
    header("Location: login.php"); // Redirect to login if session variables are missing
    exit();
}

// Redirect based on user role
$role = $_SESSION['role'];

if ($role === 'admin') {
    header("Location: admin/admin_dashboard.php");
    exit();
} elseif ($role === 'cashier') {
    header("Location: cashier/cashier_dashboard.php");
    exit();
} elseif ($role === 'butcher') {
    header("Location: butcher/butcher_dashboard.php");
    exit();
} else {
    // If the role is invalid, log out the user
    header("Location: logout.php");
    exit();
}
?>
