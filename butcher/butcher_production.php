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
| FETCH PRODUCTION TASKS FROM DATABASE
|--------------------------------------------------------------------------
*/
$stmt = $conn->prepare("
    SELECT id, animal, cut, target_weight, produced_weight, status, start_time
    FROM production_tasks
    ORDER BY FIELD(status, 'In Progress','Pending','Completed'), start_time ASC
");
$stmt->execute();
$result = $stmt->get_result();
$productionTasks = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Production Tasks | Delfin Meat Shop</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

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

        .sidebar .logo {
            position:absolute; top:15px; left:20px;
            font-size:1.4rem; font-weight:bold;
        }

        .top-navbar {
            position:fixed; top:0; left:250px; right:0;
            height:70px; background:#fff;
            border-bottom:3px solid #D35400;
            display:flex; align-items:center; justify-content:space-between;
            padding:0 30px; z-index:999;
        }

        .main-content {
            margin-left:250px;
            padding:90px 25px 25px;
        }

        .status-pending { color:#C0392B; font-weight:600; }
        .status-progress { color:#F39C12; font-weight:600; }
        .status-completed { color:#27AE60; font-weight:600; }

        .btn-butcher { background:#D35400; color:#fff; border:none; }
        .btn-butcher:hover { background:#A04000; color:#fff; }

        .progress { height:18px; }
    </style>
</head>
<body>

<!-- Sidebar -->
<div class="sidebar">
    <div class="logo"><i class="bi bi-droplet-fill"></i> Meat Master</div>

    <a href="butcher_dashboard.php"><i class="bi bi-speedometer2"></i> Dashboard</a>
    <a href="butcher_cuts.php"><i class="bi bi-scissors"></i> Cuts Assignment</a>
    <a href="butcher_production.php" class="active"><i class="bi bi-gear-fill"></i> Production Tasks</a>
    <a href="butcher_inventory.php"><i class="bi bi-clipboard-data"></i> Inventory</a>
</div>

<!-- Top Navbar -->
<nav class="top-navbar">
    <h5 class="mb-0 text-warning"><i class="bi bi-gear-fill"></i> Production Tasks</h5>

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
        <h3 class="text-warning"><i class="bi bi-hammer"></i> Daily Production</h3>
        <p class="text-muted">Track and manage ongoing meat production tasks.</p>
    </div>

    <!-- Production Table -->
    <div class="card shadow-sm">
        <div class="card-body">
            <table class="table table-hover align-middle">
                <thead class="table-light">
                    <tr>
                        <th>#</th>
                        <th>Animal</th>
                        <th>Cut</th>
                        <th>Target (kg)</th>
                        <th>Produced (kg)</th>
                        <th>Progress</th>
                        <th>Status</th>
                        <th class="text-center">Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php if(empty($productionTasks)): ?>
                    <tr>
                        <td colspan="8" class="text-center text-muted">No production tasks found.</td>
                    </tr>
                <?php endif; ?>

                <?php foreach($productionTasks as $task):
                    $percent = ($task['target_weight'] > 0) ? round(($task['produced_weight'] / $task['target_weight']) * 100) : 0;
                    $start_time_display = $task['start_time'] ? date('h:i A', strtotime($task['start_time'])) : '-';
                ?>
                    <tr>
                        <td><?= $task['id'] ?></td>
                        <td><?= $task['animal'] ?></td>
                        <td><?= $task['cut'] ?></td>
                        <td><?= $task['target_weight'] ?></td>
                        <td><?= $task['produced_weight'] ?></td>
                        <td style="width:180px;">
                            <div class="progress">
                                <div class="progress-bar bg-warning" role="progressbar" style="width:<?= $percent ?>%"></div>
                            </div>
                            <small class="text-muted"><?= $percent ?>%</small>
                        </td>
                        <td>
                            <?php
                                if($task['status']=='Pending') echo '<span class="status-pending">Pending</span>';
                                elseif($task['status']=='In Progress') echo '<span class="status-progress">In Progress</span>';
                                else echo '<span class="status-completed">Completed</span>';
                            ?>
                        </td>
                        <td class="text-center">
                            <?php if($task['status']=='Pending'): ?>
                                <a href="start_production.php?id=<?= $task['id'] ?>" class="btn btn-sm btn-butcher">
                                    <i class="bi bi-play-fill"></i> Start
                                </a>
                            <?php elseif($task['status']=='In Progress'): ?>
                                <a href="finish_production.php?id=<?= $task['id'] ?>" class="btn btn-sm btn-success">
                                    <i class="bi bi-check-circle"></i> Finish
                                </a>
                            <?php else: ?>
                                <i class="bi bi-check-circle-fill text-success"></i>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

</body>
</html>
