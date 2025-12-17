<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'cashier') {
    header("Location: dashboard.php");
    exit();
}
?>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">

<style>
    /* Fixed-height red navbar */
    .navbar-red {
        background-color: #B71C1C; /* deep butcher red */
        height: 60px;              /* fixed height */
        min-height: 60px;
        display: flex;
        align-items: center;       /* vertically center content */
    }

    .navbar-red .navbar-brand,
    .navbar-red .nav-link,
    .navbar-red .navbar-text {
        color: #fff !important;
        font-weight: 500;
    }

    .navbar-red .nav-link:hover {
        color: #FFD6D6 !important;
    }

    .navbar-red .btn-logout {
        background: #fff;
        color: #B71C1C;
        font-weight: 600;
        border: none;
    }

    .navbar-red .btn-logout:hover {
        background: #f2f2f2;
    }

    /* Ensure toggler icon is white */
    .navbar-red .navbar-toggler-icon {
        filter: invert(1);
    }
</style>

<nav class="navbar navbar-expand-lg navbar-red px-3 shadow-sm">
    <a class="navbar-brand" href="cashier_dashboard.php">Prime Cuts Cashier</a>

    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#cashierNav">
        <span class="navbar-toggler-icon"></span>
    </button>

    <div class="collapse navbar-collapse" id="cashierNav">
        <ul class="navbar-nav me-auto mb-0">
            <li class="nav-item"><a class="nav-link" href="cashier_pos.php">POS</a></li>
            <li class="nav-item"><a class="nav-link" href="cashier_orders.php">Orders</a></li>
            <li class="nav-item"><a class="nav-link" href="cashier_shift.php">Shift</a></li>
        </ul>

        <span class="navbar-text me-3">
            <?php echo htmlspecialchars($_SESSION['username']); ?> (Cashier)
        </span>

        <a href="../logout.php" class="btn btn-logout btn-sm">Logout</a>
    </div>
</nav>
