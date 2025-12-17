<?php
session_start();
require_once '../includes/db_connect.php';

// Role check
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'butcher') {
    header("Location: ../login.php");
    exit();
}

$username = htmlspecialchars($_SESSION['username']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Butcher Dashboard | Delfin Meat Shop</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <!-- Bootstrap -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">

    <!-- Main CSS -->
    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        body {
            background-color: #FFF8F1;
        }

        /* Sidebar */
        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            width: 250px;
            height: 100vh;
            background: linear-gradient(180deg, #D35400, #E67E22);
            padding-top: 70px;
            color: #fff;
            z-index: 1000;
        }

        .sidebar .logo {
            position: absolute;
            top: 15px;
            left: 20px;
            font-size: 1.4rem;
            font-weight: bold;
        }

        .sidebar a {
            display: block;
            padding: 14px 20px;
            color: #FFEEDB;
            text-decoration: none;
            transition: 0.3s;
            border-left: 4px solid transparent;
        }

        .sidebar a:hover,
        .sidebar a.active {
            background: rgba(255,255,255,0.15);
            border-left: 4px solid #FFE0B2;
            color: #fff;
        }

        /* Top Navbar */
        .top-navbar {
            position: fixed;
            left: 250px;
            right: 0;
            top: 0;
            height: 70px;
            background: #fff;
            border-bottom: 3px solid #D35400;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 30px;
            z-index: 999;
        }

        .avatar {
            width: 40px;
            height: 40px;
            background: linear-gradient(135deg, #D35400, #E67E22);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            font-weight: bold;
        }

        /* Main Content */
        .main-content {
            margin-left: 250px;
            padding: 90px 25px 25px;
        }

        /* Cards */
        .dashboard-card {
            background: #fff;
            border-radius: 10px;
            padding: 25px;
            box-shadow: 0 5px 15px rgba(211,84,0,.08);
            border-top: 4px solid #D35400;
            height: 100%;
        }

        .dashboard-card:hover {
            transform: translateY(-4px);
            transition: .3s;
        }

        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            margin-bottom: 15px;
            background: #FFF3E0;
            color: #D35400;
        }

        .welcome-banner {
            background: linear-gradient(135deg, #D35400, #E67E22);
            color: #fff;
            padding: 30px;
            border-radius: 10px;
            margin-bottom: 30px;
            border-left: 8px solid #FFE0B2;
        }

        .btn-butcher {
            background: #D35400;
            color: #fff;
            border: none;
        }

        .btn-butcher:hover {
            background: #A04000;
        }

        .badge-butcher {
            background: #D35400;
        }

        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
            }
            .sidebar.active {
                transform: translateX(0);
            }
            .main-content {
                margin-left: 0;
            }
            .top-navbar {
                left: 0;
            }
        }
    </style>
</head>
<body>

<!-- Sidebar -->
<div class="sidebar">
    <div class="logo"><i class="bi bi-droplet-fill"></i> Meat Master</div>

    <a href="butcher_dashboard.php" class="active"><i class="bi bi-speedometer2"></i> Dashboard</a>
    <a href="butcher_cuts.php"><i class="bi bi-scissors"></i> Cuts</a>
    <a href="butcher_production.php"><i class="bi bi-gear-fill"></i> Production</a>
    <a href="butcher_inventory.php"><i class="bi bi-box-seam"></i> Inventory</a>
</div>

<!-- Top Navbar -->
<div class="top-navbar">
    <h5 class="mb-0 text-warning"><i class="bi bi-droplet"></i> Butcher Dashboard</h5>

    <div class="d-flex align-items-center gap-3">
        <div class="avatar"><?= strtoupper($username[0]) ?></div>
        <strong><?= $username ?></strong>
        <a href="../logout.php" class="btn btn-sm btn-butcher">
            <i class="bi bi-box-arrow-right"></i> Logout
        </a>
    </div>
</div>

<!-- Main Content -->
<div class="main-content">

    <!-- Welcome -->
    <div class="welcome-banner">
        <h3>Welcome back, <?= $username ?>!</h3>
        <p class="mb-0">Prepare premium pork and beef cuts for today’s operations.</p>
    </div>

    <!-- Stats -->
    <div class="row mb-4">
        <div class="col-md-3 mb-3">
            <div class="dashboard-card">
                <div class="stat-icon"><i class="bi bi-scissors"></i></div>
                <h3>0</h3>
                <small class="text-muted">Pending Cuts</small>
            </div>
        </div>

        <div class="col-md-3 mb-3">
            <div class="dashboard-card">
                <div class="stat-icon"><i class="bi bi-list-check"></i></div>
                <h3>0</h3>
                <small class="text-muted">Active Tasks</small>
            </div>
        </div>

        <div class="col-md-3 mb-3">
            <div class="dashboard-card">
                <div class="stat-icon"><i class="bi bi-box"></i></div>
                <h3>0</h3>
                <small class="text-muted">Inventory Items</small>
            </div>
        </div>

        <div class="col-md-3 mb-3">
            <div class="dashboard-card">
                <div class="stat-icon"><i class="bi bi-droplet"></i></div>
                <h3>0 kg</h3>
                <small class="text-muted">Today's Production</small>
            </div>
        </div>
    </div>

    <!-- Quick Actions -->
    <div class="dashboard-card">
        <h5 class="text-warning"><i class="bi bi-lightning-charge"></i> Quick Actions</h5>
        <div class="row mt-3">
            <div class="col-md-3 mb-2">
                <a href="butcher_cuts.php" class="btn btn-butcher w-100">New Cut</a>
            </div>
            <div class="col-md-3 mb-2">
                <a href="butcher_production.php" class="btn btn-butcher w-100">Start Production</a>
            </div>
            <div class="col-md-3 mb-2">
                <a href="butcher_inventory.php" class="btn btn-butcher w-100">Update Stock</a>
            </div>
            <div class="col-md-3 mb-2">
                <a href="butcher_cuts.php" class="btn btn-butcher w-100">Complete Task</a>
            </div>
        </div>
    </div>

</div>

<!-- Mobile Menu Button -->
<button class="btn btn-warning d-md-none position-fixed bottom-0 end-0 m-3" id="menuToggle">
    <i class="bi bi-list"></i>
</button>

<script>
document.getElementById('menuToggle').onclick = () => {
    document.querySelector('.sidebar').classList.toggle('active');
};
</script>

</body>
</html>
