<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if ($_SESSION['role'] !== 'butcher') {
    header("Location: ../dashboard.php");
    exit();
}
?>

<nav class="navbar navbar-expand-lg navbar-dark bg-success px-3">
    <a class="navbar-brand" href="butcher_dashboard.php">Butcher Panel</a>

    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#butcherNav">
        <span class="navbar-toggler-icon"></span>
    </button>

    <div class="collapse navbar-collapse" id="butcherNav">
        <ul class="navbar-nav me-auto">
            <li class="nav-item"><a class="nav-link" href="butcher_cuts.php">Cuts</a></li>
            <li class="nav-item"><a class="nav-link" href="butcher_production.php">Production</a></li>
            <li class="nav-item"><a class="nav-link" href="butcher_inventory.php">Inventory</a></li>
        </ul>

        <span class="navbar-text text-white me-3">
            <?php echo $_SESSION['username']; ?> (Butcher)
        </span>

        <a href="../logout.php" class="btn btn-light btn-sm">Logout</a>
    </div>
</nav>
