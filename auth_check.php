<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in
if (!isset($_SESSION['user_id'], $_SESSION['username'], $_SESSION['role'])) {
    header("Location: ../login.php");
    exit();
}

// Optional: pass the required role as a variable
if (isset($required_role)) {
    if ($_SESSION['role'] !== $required_role) {
        // Redirect based on role or logout
        switch($_SESSION['role']){
            case 'admin':
                header("Location: ../admin/admin_dashboard.php"); break;
            case 'cashier':
                header("Location: ../cashier/cashier_dashboard.php"); break;
            case 'butcher':
                header("Location: ../butcher/butcher_dashboard.php"); break;
            default:
                header("Location: ../logout.php"); break;
        }
        exit();
    }
}
?>