<?php
session_start();
require_once '../includes/db_connect.php';

/* Role check */
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'butcher') {
    header("Location: ../login.php");
    exit();
}

$username = htmlspecialchars($_SESSION['username']);

/*
|--------------------------------------------------------------------------
| FETCH INVENTORY DATA
|--------------------------------------------------------------------------
*/
$stmt = $conn->prepare("
    SELECT id, animal, cut_type, stock_kg, updated_at
    FROM inventory
    ORDER BY animal, cut_type
");
$stmt->execute();
$result = $stmt->get_result();
$inventoryItems = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Inventory Overview | Delfin Meat Shop</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <!-- Bootstrap -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">

    <style>
        body { background-color:#FFF8F1; }

        .sidebar {
            position:fixed; top:0; left:0;
            width:250px; height:100vh;
            background:linear-gradient(180deg,#D35400,#E67E22);
            padding-top:70px; color:#fff;
        }

        .sidebar .logo {
            position:absolute; top:15px; left:20px;
            font-size:1.4rem; font-weight:bold;
        }

        .sidebar a {
            display:block;
            padding:15px 20px;
            color:#FFF3E0;
            text-decoration:none;
            border-left:4px solid transparent;
        }

        .sidebar a:hover,
        .sidebar a.active {
            background:rgba(255,255,255,.15);
            border-left:4px solid #FFE0B2;
        }

        .top-navbar {
            position:fixed;
            top:0; left:250px; right:0;
            height:70px;
            background:#fff;
            border-bottom:3px solid #D35400;
            display:flex;
            align-items:center;
            justify-content:space-between;
            padding:0 30px;
            z-index:999;
        }

        .main-content {
            margin-left:250px;
            padding:90px 25px 25px;
        }

        .low-stock { background:#FDEDEC; }

        .badge-stock-ok { background:#27AE60; }
        .badge-stock-low { background:#C0392B; }

        .btn-butcher {
            background:#D35400;
            color:#fff;
            border:none;
        }
        .btn-butcher:hover {
            background:#A04000;
            color:#fff;
        }
    </style>
</head>
<body>

<!-- Sidebar -->
<div class="sidebar">
    <div class="logo"><i class="bi bi-droplet-fill"></i> Meat Master</div>

    <a href="butcher_dashboard.php"><i class="bi bi-speedometer2"></i> Dashboard</a>
    <a href="butcher_cuts.php"><i class="bi bi-scissors"></i> Cuts Assignment</a>
    <a href="butcher_production.php"><i class="bi bi-gear-fill"></i> Production Tasks</a>
    <a href="butcher_inventory.php" class="active"><i class="bi bi-clipboard-data"></i> Inventory</a>
</div>

<!-- Top Navbar -->
<nav class="top-navbar">
    <h5 class="mb-0 text-warning">
        <i class="bi bi-clipboard-data"></i> Inventory Overview
    </h5>

    <div class="d-flex align-items-center gap-3">
        <strong class="text-warning"><?= $username ?></strong>
        <a href="../logout.php" class="btn btn-sm btn-butcher">
            <i class="bi bi-box-arrow-right"></i> Logout
        </a>
    </div>
</nav>

<!-- Main Content -->
<div class="main-content">

    <!-- Header -->
    <div class="mb-4">
        <h3 class="text-warning">
            <i class="bi bi-box-seam"></i> Current Meat Inventory
        </h3>
        <p class="text-muted">
            Live stock levels based on production and sales activity.
        </p>
    </div>

    <!-- Inventory Table -->
    <div class="card shadow-sm">
        <div class="card-body">
            <table class="table table-hover align-middle">
                <thead class="table-light">
                    <tr>
                        <th>#</th>
                        <th>Animal</th>
                        <th>Cut</th>
                        <th>Stock (kg)</th>
                        <th>Status</th>
                        <th>Last Updated</th>
                    </tr>
                </thead>
                <tbody>

                <?php if (empty($inventoryItems)): ?>
                    <tr>
                        <td colspan="6" class="text-center text-muted">
                            No inventory records found.
                        </td>
                    </tr>
                <?php endif; ?>

                <?php foreach ($inventoryItems as $item): 
                    $lowStock = $item['stock_kg'] < 10;
                ?>
                    <tr class="<?= $lowStock ? 'low-stock' : '' ?>">
                        <td><?= $item['id'] ?></td>
                        <td><?= $item['animal'] ?></td>
                        <td><?= $item['cut_type'] ?></td>
                        <td><strong><?= $item['stock_kg'] ?> kg</strong></td>
                        <td>
                            <?php if ($lowStock): ?>
                                <span class="badge badge-stock-low">Low Stock</span>
                            <?php else: ?>
                                <span class="badge badge-stock-ok">Available</span>
                            <?php endif; ?>
                        </td>
                        <td><?= date('M d, Y h:i A', strtotime($item['updated_at'])) ?></td>
                    </tr>
                <?php endforeach; ?>

                </tbody>
            </table>
        </div>
    </div>

    <!-- Info -->
    <div class="alert alert-warning mt-4">
        <i class="bi bi-info-circle"></i>
        Inventory levels are system-managed via production completion and POS sales.
        Manual changes are restricted to administrators.
    </div>

</div>

</body>
</html>
