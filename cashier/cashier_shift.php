<?php
session_start();
require_once '../includes/db_connect.php';

// Check if user is logged in and is cashier
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'cashier') {
    header("Location: ../login.php");
    exit();
}

$username = $_SESSION['username'];
$cashier_id = $_SESSION['user_id'];

// Get current shift information
$current_shift = null;
$has_open_shift = false;
$shift_balance = 0;

$shift_query = "
    SELECT 
        s.*,
        u.name as cashier_name
    FROM shifts s
    JOIN users u ON s.cashier_id = u.id
    WHERE s.cashier_id = ? AND s.end_time IS NULL
    ORDER BY s.start_time DESC
    LIMIT 1
";

$stmt = $pdo->prepare($shift_query);
$stmt->execute([$cashier_id]);
$current_shift = $stmt->fetch();

if ($current_shift) {
    $has_open_shift = true;
    $shift_balance = $current_shift['final_cash'] ?? $current_shift['initial_cash'];
}

// Get today's sales for current shift
$today_sales = 0;
$today_transactions = 0;

if ($has_open_shift) {
    $today_start = date('Y-m-d 00:00:00');
    
    $sales_query = "
        SELECT 
            COUNT(*) as transaction_count,
            COALESCE(SUM(total_amount), 0) as total_sales
        FROM sales 
        WHERE processed_by = ? 
        AND sale_date >= ?
        AND payment_status = 'paid'
    ";
    
    $sales_stmt = $pdo->prepare($sales_query);
    $sales_stmt->execute([$cashier_id, $today_start]);
    $sales_result = $sales_stmt->fetch();
    
    $today_transactions = $sales_result['transaction_count'] ?? 0;
    $today_sales = $sales_result['total_sales'] ?? 0;
}

// Get shift history (last 7 days)
$shift_history = [];
$history_query = "
    SELECT 
        s.*,
        u.name as cashier_name,
        COUNT(DISTINCT o.id) as order_count,
        COALESCE(SUM(o.total_amount), 0) as total_sales
    FROM shifts s
    JOIN users u ON s.cashier_id = u.id
    LEFT JOIN orders o ON DATE(o.created_at) = DATE(s.start_time) 
        AND o.user_id = s.cashier_id
        AND o.payment_status = 'paid'
    WHERE s.cashier_id = ?
        AND s.start_time >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        AND s.end_time IS NOT NULL
    GROUP BY s.id
    ORDER BY s.start_time DESC
    LIMIT 20
";

$history_stmt = $pdo->prepare($history_query);
$history_stmt->execute([$cashier_id]);
$shift_history = $history_stmt->fetchAll();

// Handle start shift
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['start_shift'])) {
    $initial_cash = floatval($_POST['initial_cash']);
    
    try {
        // Check if there's already an open shift
        if ($has_open_shift) {
            $_SESSION['shift_message'] = [
                'type' => 'warning',
                'text' => 'You already have an open shift. Please close it first.'
            ];
            header("Location: cashier_shift.php");
            exit();
        }
        
        // Start new shift
        $start_time = date('Y-m-d H:i:s');
        $stmt = $pdo->prepare("INSERT INTO shifts (cashier_id, start_time, initial_cash, final_cash) VALUES (?, ?, ?, ?)");
        $stmt->execute([$cashier_id, $start_time, $initial_cash, $initial_cash]);
        
        $_SESSION['shift_message'] = [
            'type' => 'success',
            'text' => 'Shift started successfully! Initial cash: ₱' . number_format($initial_cash, 2)
        ];
        
        header("Location: cashier_shift.php");
        exit();
        
    } catch (Exception $e) {
        $_SESSION['shift_message'] = [
            'type' => 'danger',
            'text' => 'Error starting shift: ' . $e->getMessage()
        ];
        header("Location: cashier_shift.php");
        exit();
    }
}

// Handle end shift
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['end_shift'])) {
    $final_cash = floatval($_POST['final_cash']);
    
    try {
        if (!$has_open_shift) {
            $_SESSION['shift_message'] = [
                'type' => 'warning',
                'text' => 'No open shift to close.'
            ];
            header("Location: cashier_shift.php");
            exit();
        }
        
        $end_time = date('Y-m-d H:i:s');
        $shift_id = $current_shift['id'];
        
        // Update shift with end time and final cash
        $stmt = $pdo->prepare("UPDATE shifts SET end_time = ?, final_cash = ? WHERE id = ?");
        $stmt->execute([$end_time, $final_cash, $shift_id]);
        
        // Calculate variance
        $initial_cash = $current_shift['initial_cash'];
        $variance = $final_cash - ($initial_cash + $today_sales);
        
        $_SESSION['shift_message'] = [
            'type' => 'success',
            'text' => 'Shift ended successfully! Final cash: ₱' . number_format($final_cash, 2) . 
                     ' | Variance: ' . ($variance >= 0 ? '+' : '') . '₱' . number_format($variance, 2)
        ];
        
        header("Location: cashier_shift.php");
        exit();
        
    } catch (Exception $e) {
        $_SESSION['shift_message'] = [
            'type' => 'danger',
            'text' => 'Error ending shift: ' . $e->getMessage()
        ];
        header("Location: cashier_shift.php");
        exit();
    }
}

// Handle cash in/out (adding/removing cash from drawer)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cash_action'])) {
    $amount = floatval($_POST['amount']);
    $action = $_POST['cash_action']; // 'in' or 'out'
    $reason = $_POST['reason'] ?? '';
    
    try {
        if (!$has_open_shift) {
            $_SESSION['shift_message'] = [
                'type' => 'warning',
                'text' => 'No open shift. Please start a shift first.'
            ];
            header("Location: cashier_shift.php");
            exit();
        }
        
        $shift_id = $current_shift['id'];
        $current_cash = $current_shift['final_cash'] ?? $current_shift['initial_cash'];
        
        if ($action === 'in') {
            $new_cash = $current_cash + $amount;
            // Record cash in
            $stmt = $pdo->prepare("INSERT INTO shift_cash_in (shift_id, amount, created_at) VALUES (?, ?, NOW())");
            $stmt->execute([$shift_id, $amount]);
        } else {
            if ($amount > $current_cash) {
                $_SESSION['shift_message'] = [
                    'type' => 'danger',
                    'text' => 'Insufficient cash in drawer. Current balance: ₱' . number_format($current_cash, 2)
                ];
                header("Location: cashier_shift.php");
                exit();
            }
            $new_cash = $current_cash - $amount;
            // Record cash out
            $stmt = $pdo->prepare("INSERT INTO shift_cash_out (shift_id, amount, created_at) VALUES (?, ?, NOW())");
            $stmt->execute([$shift_id, $amount]);
        }
        
        // Update shift cash balance
        $update_stmt = $pdo->prepare("UPDATE shifts SET final_cash = ? WHERE id = ?");
        $update_stmt->execute([$new_cash, $shift_id]);
        
        $_SESSION['shift_message'] = [
            'type' => 'info',
            'text' => 'Cash ' . ($action === 'in' ? 'added to' : 'removed from') . 
                     ' drawer: ₱' . number_format($amount, 2) . 
                     ($reason ? ' - Reason: ' . htmlspecialchars($reason) : '')
        ];
        
        header("Location: cashier_shift.php");
        exit();
        
    } catch (Exception $e) {
        $_SESSION['shift_message'] = [
            'type' => 'danger',
            'text' => 'Error processing cash ' . $action . ': ' . $e->getMessage()
        ];
        header("Location: cashier_shift.php");
        exit();
    }
}

// Get cash in/out transactions for current shift
$cash_transactions = [];
if ($has_open_shift) {
    $shift_id = $current_shift['id'];
    
    // Get cash in transactions
    $cash_in_query = "SELECT * FROM shift_cash_in WHERE shift_id = ? ORDER BY created_at DESC";
    $cash_in_stmt = $pdo->prepare($cash_in_query);
    $cash_in_stmt->execute([$shift_id]);
    $cash_in_result = $cash_in_stmt->fetchAll();
    
    foreach ($cash_in_result as $row) {
        $row['type'] = 'in';
        $cash_transactions[] = $row;
    }
    
    // Get cash out transactions
    $cash_out_query = "SELECT * FROM shift_cash_out WHERE shift_id = ? ORDER BY created_at DESC";
    $cash_out_stmt = $pdo->prepare($cash_out_query);
    $cash_out_stmt->execute([$shift_id]);
    $cash_out_result = $cash_out_stmt->fetchAll();
    
    foreach ($cash_out_result as $row) {
        $row['type'] = 'out';
        $cash_transactions[] = $row;
    }
    
    // Sort transactions by date
    usort($cash_transactions, function($a, $b) {
        return strtotime($b['created_at']) - strtotime($a['created_at']);
    });
}

// Calculate expected cash
$expected_cash = 0;
$variance = 0;
if ($has_open_shift) {
    $initial = $current_shift['initial_cash'];
    $sales = $today_sales;
    
    // Sum cash in
    $cash_in_total = 0;
    foreach ($cash_transactions as $transaction) {
        if ($transaction['type'] === 'in') {
            $cash_in_total += $transaction['amount'];
        }
    }
    
    // Sum cash out
    $cash_out_total = 0;
    foreach ($cash_transactions as $transaction) {
        if ($transaction['type'] === 'out') {
            $cash_out_total += $transaction['amount'];
        }
    }
    
    $expected_cash = $initial + $sales + $cash_in_total - $cash_out_total;
    $variance = $shift_balance - $expected_cash;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cashier Shift/Drawer - Delfin Meat Shop</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        /* Sidebar styling */
        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            height: 100vh;
            width: 250px;
            background: linear-gradient(180deg, #B22222 0%, #8B0000 100%);
            color: white;
            padding-top: 70px;
            z-index: 1000;
            box-shadow: 3px 0 10px rgba(0,0,0,0.1);
        }
        
        .sidebar a {
            color: #FFD6D6;
            text-decoration: none;
            display: block;
            padding: 15px 20px;
            border-left: 4px solid transparent;
            transition: all 0.3s ease;
        }
        
        .sidebar a:hover {
            background-color: rgba(255, 255, 255, 0.15);
            color: #FFCCCB;
            border-left: 4px solid #FFCCCB;
            padding-left: 25px;
        }
        
        .sidebar a.active {
            background-color: rgba(255, 204, 203, 0.25);
            color: #FFCCCB;
            border-left: 4px solid #FFCCCB;
        }
        
        .sidebar i {
            width: 25px;
            margin-right: 10px;
            text-align: center;
        }
        
        .sidebar .logo {
            position: absolute;
            top: 15px;
            left: 20px;
            font-size: 1.5rem;
            font-weight: bold;
            color: white;
        }
        
        /* Main content area */
        .main-content {
            margin-left: 250px;
            padding: 90px 20px 20px 20px;
            min-height: 100vh;
            background-color: #FFF5F5;
        }
        
        /* Top navbar */
        .top-navbar {
            background: white;
            height: 70px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            position: fixed;
            top: 0;
            right: 0;
            left: 250px;
            z-index: 999;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 30px;
            border-bottom: 3px solid #B22222;
        }
        
        .user-profile {
            display: flex;
            align-items: center;
            gap: 10px;
            color: #B22222;
        }
        
        .user-profile .avatar {
            width: 40px;
            height: 40px;
            background: linear-gradient(135deg, #B22222 0%, #8B0000 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
        }
        
        /* Dashboard cards */
        .dashboard-card {
            background: white;
            border-radius: 10px;
            padding: 25px;
            box-shadow: 0 5px 15px rgba(139, 0, 0, 0.08);
            transition: transform 0.3s ease;
            height: 100%;
            border-top: 4px solid #B22222;
        }
        
        .dashboard-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 20px rgba(139, 0, 0, 0.12);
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
        }
        
        .stat-icon.shift { background: #FFE4E1; color: #B22222; }
        .stat-icon.sales { background: #FFF0F0; color: #8B0000; }
        .stat-icon.transactions { background: #FFEBEE; color: #C62828; }
        .stat-icon.balance { background: #FFCCCB; color: #D32F2F; }
        
        /* Cashier-specific colors */
        .cashier-red {
            color: #B22222;
        }
        
        .btn-cashier {
            background: #B22222;
            color: white;
            border: none;
        }
        
        .btn-cashier:hover {
            background: #8B0000;
            color: white;
        }
        
        .btn-outline-cashier {
            color: #B22222;
            border-color: #B22222;
        }
        
        .btn-outline-cashier:hover {
            background: #B22222;
            color: white;
        }
        
        /* Shift status badges */
        .badge-open {
            background: #28a745;
            color: white;
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: 500;
        }
        
        .badge-closed {
            background: #6c757d;
            color: white;
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: 500;
        }
        
        /* Cash box styling */
        .cash-box {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            border: 2px solid #B22222;
            border-radius: 10px;
            padding: 20px;
            text-align: center;
            margin: 20px 0;
        }
        
        .cash-amount {
            font-size: 2.5rem;
            font-weight: bold;
            color: #28a745;
            margin: 10px 0;
        }
        
        .cash-amount.negative {
            color: #dc3545;
        }
        
        /* Table styling */
        .table-cashier {
            background: white;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 5px 15px rgba(139, 0, 0, 0.08);
        }
        
        .table-cashier thead {
            background: linear-gradient(135deg, #B22222 0%, #8B0000 100%);
            color: white;
        }
        
        .table-cashier th {
            border: none;
            font-weight: 500;
            padding: 15px 20px;
        }
        
        .table-cashier td {
            padding: 12px 20px;
            vertical-align: middle;
            border-color: #FFE4E1;
        }
        
        .table-cashier tbody tr:hover {
            background-color: #FFF5F5;
        }
        
        /* Cash in/out indicators */
        .cash-in {
            color: #28a745;
            font-weight: bold;
        }
        
        .cash-out {
            color: #dc3545;
            font-weight: bold;
        }
        
        /* Variance styling */
        .variance-positive {
            color: #28a745;
            font-weight: bold;
        }
        
        .variance-negative {
            color: #dc3545;
            font-weight: bold;
        }
        
        .variance-zero {
            color: #6c757d;
            font-weight: bold;
        }
        
        /* Shift control buttons */
        .shift-controls {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 20px;
        }
        
        .shift-controls .btn {
            flex: 1;
            min-width: 150px;
        }
        
        /* Quick cash buttons */
        .quick-cash-buttons {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 10px;
            margin-top: 15px;
        }
        
        .quick-cash-buttons .btn {
            padding: 10px;
            font-size: 0.9rem;
        }
        
        /* Modal styling */
        .shift-modal .modal-content {
            border: none;
            border-radius: 10px;
            box-shadow: 0 10px 30px rgba(139, 0, 0, 0.2);
        }
        
        .shift-modal .modal-header {
            background: linear-gradient(135deg, #B22222 0%, #8B0000 100%);
            color: white;
            border-radius: 10px 10px 0 0;
            border: none;
        }
        
        /* Responsive */
        @media (max-width: 992px) {
            .main-content {
                margin-left: 0;
                padding-top: 80px;
            }
            
            .top-navbar {
                left: 0;
            }
            
            .sidebar {
                transform: translateX(-100%);
                background: linear-gradient(180deg, #B22222 0%, #8B0000 100%);
            }
            
            .sidebar.active {
                transform: translateX(0);
            }
            
            .shift-controls {
                flex-direction: column;
            }
            
            .shift-controls .btn {
                min-width: 100%;
            }
            
            .quick-cash-buttons {
                grid-template-columns: repeat(2, 1fr);
            }
        }
        
        @media (max-width: 576px) {
            .cash-amount {
                font-size: 2rem;
            }
            
            .quick-cash-buttons {
                grid-template-columns: 1fr;
            }
            
            .table-cashier {
                font-size: 0.85rem;
            }
            
            .table-cashier th,
            .table-cashier td {
                padding: 8px 12px;
            }
        }
        
        /* Print styles */
        @media print {
            .sidebar, .top-navbar, .no-print {
                display: none !important;
            }
            
            .main-content {
                margin-left: 0 !important;
                padding: 20px !important;
            }
            
            .dashboard-card {
                box-shadow: none !important;
                border: 1px solid #ddd !important;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar Navigation -->
    <div class="sidebar">
        <div class="logo">
            <i class="bi bi-cash-stack"></i> Cashier
        </div>
        
        <a href="cashier_dashboard.php">
            <i class="bi bi-speedometer2"></i> Dashboard
        </a>
        <a href="cashier_pos.php">
            <i class="bi bi-cash-coin"></i> Point of Sale
        </a>
        <a href="cashier_orders.php">
            <i class="bi bi-receipt"></i> Orders
        </a>
        <a href="cashier_shift.php" class="active">
            <i class="bi bi-clock-history"></i> Shift/Drawer
        </a>
    </div>

    <!-- Top Navbar -->
    <nav class="top-navbar">
        <div class="brand">
            <h4 class="mb-0"><i class="bi bi-cash-stack me-2"></i>Shift & Drawer Management</h4>
        </div>
        
        <div class="user-info">
            <div class="user-profile">
                <div class="avatar">
                    <?php echo strtoupper(substr($username, 0, 1)); ?>
                </div>
                <div>
                    <strong class="cashier-red"><?php echo htmlspecialchars($username); ?></strong>
                    <div class="text-muted" style="font-size: 0.85rem;">Cashier</div>
                </div>
            </div>
            <a href="../logout.php" class="btn btn-sm btn-danger">
                <i class="bi bi-box-arrow-right"></i> Logout
            </a>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="main-content">
        <?php if (isset($_SESSION['shift_message'])): ?>
            <div class="alert alert-<?php echo $_SESSION['shift_message']['type']; ?> alert-dismissible fade show" role="alert">
                <?php echo $_SESSION['shift_message']['text']; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
            <?php unset($_SESSION['shift_message']); ?>
        <?php endif; ?>

        <!-- Shift Status Overview -->
        <div class="row mb-4">
            <div class="col-md-3 mb-3">
                <div class="dashboard-card">
                    <div class="stat-icon shift">
                        <i class="bi bi-clock-history"></i>
                    </div>
                    <h3 class="cashier-red">
                        <?php if ($has_open_shift): ?>
                            <span class="badge-open">OPEN</span>
                        <?php else: ?>
                            <span class="badge-closed">CLOSED</span>
                        <?php endif; ?>
                    </h3>
                    <p class="text-muted">Shift Status</p>
                    <small>
                        <?php if ($has_open_shift): ?>
                            Started: <?php echo date('h:i A', strtotime($current_shift['start_time'])); ?>
                        <?php else: ?>
                            No active shift
                        <?php endif; ?>
                    </small>
                </div>
            </div>
            
            <div class="col-md-3 mb-3">
                <div class="dashboard-card">
                    <div class="stat-icon sales">
                        <span style="font-size: 2rem;">₱</span>
                    </div>
                    <h3 class="cashier-red">₱<?php echo number_format($today_sales, 2); ?></h3>
                    <p class="text-muted">Today's Sales</p>
                    <small><?php echo date('F j, Y'); ?></small>
                </div>
            </div>
            
            <div class="col-md-3 mb-3">
                <div class="dashboard-card">
                    <div class="stat-icon transactions">
                        <i class="bi bi-receipt"></i>
                    </div>
                    <h3 class="cashier-red"><?php echo $today_transactions; ?></h3>
                    <p class="text-muted">Transactions</p>
                    <small>Today's count</small>
                </div>
            </div>
            
            <div class="col-md-3 mb-3">
                <div class="dashboard-card">
                    <div class="stat-icon balance">
                        <i class="bi bi-cash"></i>
                    </div>
                    <h3 class="cashier-red">₱<?php echo number_format($shift_balance, 2); ?></h3>
                    <p class="text-muted">Current Drawer</p>
                    <small>Cash on hand</small>
                </div>
            </div>
        </div>

        <!-- Cash Drawer Section -->
        <div class="row">
            <div class="col-md-6 mb-4">
                <div class="dashboard-card">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <h5 class="cashier-red mb-0"><i class="bi bi-cash-coin"></i> Cash Drawer</h5>
                        <?php if ($has_open_shift): ?>
                            <span class="badge-open">Active</span>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Cash Box Display -->
                    <div class="cash-box">
                        <h6 class="cashier-red">Current Cash in Drawer</h6>
                        <div class="cash-amount <?php echo $shift_balance < 0 ? 'negative' : ''; ?>">
                            ₱<?php echo number_format($shift_balance, 2); ?>
                        </div>
                        
                        <?php if ($has_open_shift): ?>
                            <div class="row text-start mt-3">
                                <div class="col-6">
                                    <small class="text-muted">Initial Cash:</small><br>
                                    <strong>₱<?php echo number_format($current_shift['initial_cash'], 2); ?></strong>
                                </div>
                                <div class="col-6 text-end">
                                    <small class="text-muted">Today's Sales:</small><br>
                                    <strong>₱<?php echo number_format($today_sales, 2); ?></strong>
                                </div>
                            </div>
                            
                            <?php if ($expected_cash > 0): ?>
                                <div class="row text-start mt-2">
                                    <div class="col-12">
                                        <small class="text-muted">Expected Cash:</small><br>
                                        <strong>₱<?php echo number_format($expected_cash, 2); ?></strong>
                                    </div>
                                </div>
                                <div class="row text-start mt-2">
                                    <div class="col-12">
                                        <small class="text-muted">Variance:</small><br>
                                        <?php
                                        $variance_class = 'variance-zero';
                                        if ($variance > 0) {
                                            $variance_class = 'variance-positive';
                                        } elseif ($variance < 0) {
                                            $variance_class = 'variance-negative';
                                        }
                                        ?>
                                        <strong class="<?php echo $variance_class; ?>">
                                            <?php echo ($variance >= 0 ? '+' : '') . '₱' . number_format($variance, 2); ?>
                                        </strong>
                                    </div>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Shift Controls -->
                    <div class="shift-controls">
                        <?php if (!$has_open_shift): ?>
                            <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#startShiftModal">
                                <i class="bi bi-play-circle"></i> Start Shift
                            </button>
                        <?php else: ?>
                            <button type="button" class="btn btn-warning" data-bs-toggle="modal" data-bs-target="#endShiftModal">
                                <i class="bi bi-stop-circle"></i> End Shift
                            </button>
                            <button type="button" class="btn btn-cashier" data-bs-toggle="modal" data-bs-target="#cashInModal">
                                <i class="bi bi-plus-circle"></i> Cash In
                            </button>
                            <button type="button" class="btn btn-outline-cashier" data-bs-toggle="modal" data-bs-target="#cashOutModal">
                                <i class="bi bi-dash-circle"></i> Cash Out
                            </button>
                        <?php endif; ?>
                        <button type="button" class="btn btn-outline-secondary" onclick="printShiftReport()">
                            <i class="bi bi-printer"></i> Print Report
                        </button>
                    </div>
                </div>
                
                <!-- Recent Cash Transactions -->
                <?php if ($has_open_shift && !empty($cash_transactions)): ?>
                <div class="dashboard-card mt-4">
                    <h5 class="cashier-red mb-3"><i class="bi bi-arrow-left-right"></i> Recent Cash Transactions</h5>
                    <div class="table-responsive">
                        <table class="table table-cashier">
                            <thead>
                                <tr>
                                    <th>Time</th>
                                    <th>Type</th>
                                    <th>Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($cash_transactions as $transaction): ?>
                                <tr>
                                    <td><?php echo date('h:i A', strtotime($transaction['created_at'])); ?></td>
                                    <td>
                                        <?php if ($transaction['type'] === 'in'): ?>
                                            <span class="cash-in"><i class="bi bi-plus-circle"></i> Cash In</span>
                                        <?php else: ?>
                                            <span class="cash-out"><i class="bi bi-dash-circle"></i> Cash Out</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <strong class="<?php echo $transaction['type'] === 'in' ? 'cash-in' : 'cash-out'; ?>">
                                            <?php echo $transaction['type'] === 'in' ? '+' : '-'; ?>₱<?php echo number_format($transaction['amount'], 2); ?>
                                        </strong>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            
            <div class="col-md-6 mb-4">
                <!-- Shift History -->
                <div class="dashboard-card">
                    <h5 class="cashier-red mb-3"><i class="bi bi-clock-history"></i> Shift History (Last 7 Days)</h5>
                    <?php if (!empty($shift_history)): ?>
                        <div class="table-responsive">
                            <table class="table table-cashier">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Duration</th>
                                        <th>Initial</th>
                                        <th>Final</th>
                                        <th>Sales</th>
                                        <th>Orders</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($shift_history as $shift): 
                                        $start = new DateTime($shift['start_time']);
                                        $end = new DateTime($shift['end_time']);
                                        $duration = $start->diff($end);
                                        $duration_str = $duration->h . 'h ' . $duration->i . 'm';
                                    ?>
                                    <tr>
                                        <td><?php echo date('M j', strtotime($shift['start_time'])); ?></td>
                                        <td><?php echo $duration_str; ?></td>
                                        <td>₱<?php echo number_format($shift['initial_cash'], 2); ?></td>
                                        <td>₱<?php echo number_format($shift['final_cash'], 2); ?></td>
                                        <td>₱<?php echo number_format($shift['total_sales'], 2); ?></td>
                                        <td><span class="badge bg-secondary"><?php echo $shift['order_count']; ?></span></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-4">
                            <i class="bi bi-clock-history display-4 text-muted"></i>
                            <p class="mt-3 text-muted">No shift history found</p>
                            <p class="small">Start your first shift to see history here</p>
                        </div>
                    <?php endif; ?>
                </div>
                
                <!-- Cash Count Guide -->
                <div class="dashboard-card mt-4">
                    <h5 class="cashier-red mb-3"><i class="bi bi-calculator"></i> Cash Count Guide</h5>
                    <div class="row text-center">
                        <div class="col-3 mb-3">
                            <div class="border rounded p-2">
                                <div class="cashier-red">₱1000</div>
                                <small class="text-muted">x <span id="count1000">0</span></small>
                            </div>
                        </div>
                        <div class="col-3 mb-3">
                            <div class="border rounded p-2">
                                <div class="cashier-red">₱500</div>
                                <small class="text-muted">x <span id="count500">0</span></small>
                            </div>
                        </div>
                        <div class="col-3 mb-3">
                            <div class="border rounded p-2">
                                <div class="cashier-red">₱200</div>
                                <small class="text-muted">x <span id="count200">0</span></small>
                            </div>
                        </div>
                        <div class="col-3 mb-3">
                            <div class="border rounded p-2">
                                <div class="cashier-red">₱100</div>
                                <small class="text-muted">x <span id="count100">0</span></small>
                            </div>
                        </div>
                    </div>
                    <div class="row text-center">
                        <div class="col-3 mb-3">
                            <div class="border rounded p-2">
                                <div class="cashier-red">₱50</div>
                                <small class="text-muted">x <span id="count50">0</span></small>
                            </div>
                        </div>
                        <div class="col-3 mb-3">
                            <div class="border rounded p-2">
                                <div class="cashier-red">₱20</div>
                                <small class="text-muted">x <span id="count20">0</span></small>
                            </div>
                        </div>
                        <div class="col-3 mb-3">
                            <div class="border rounded p-2">
                                <div class="cashier-red">₱10</div>
                                <small class="text-muted">x <span id="count10">0</span></small>
                            </div>
                        </div>
                        <div class="col-3 mb-3">
                            <div class="border rounded p-2">
                                <div class="cashier-red">₱5</div>
                                <small class="text-muted">x <span id="count5">0</span></small>
                            </div>
                        </div>
                    </div>
                    <div class="text-center mt-3">
                        <button class="btn btn-sm btn-outline-cashier" onclick="calculateBills()">
                            <i class="bi bi-calculator"></i> Calculate Bills
                        </button>
                    </div>
                </div>
                
                <!-- Quick Tips -->
                <div class="dashboard-card mt-4">
                    <h5 class="cashier-red mb-3"><i class="bi bi-lightbulb"></i> Shift Management Tips</h5>
                    <ul class="list-unstyled">
                        <li class="mb-2"><i class="bi bi-check-circle text-success"></i> Always count drawer at shift start/end</li>
                        <li class="mb-2"><i class="bi bi-check-circle text-success"></i> Record all cash in/out transactions</li>
                        <li class="mb-2"><i class="bi bi-check-circle text-success"></i> Keep drawer locked when not in use</li>
                        <li class="mb-2"><i class="bi bi-check-circle text-success"></i> Report discrepancies immediately</li>
                        <li><i class="bi bi-check-circle text-success"></i> Never leave drawer unattended</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <!-- Start Shift Modal -->
    <div class="modal fade shift-modal" id="startShiftModal" tabindex="-1" aria-labelledby="startShiftModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="startShiftModalLabel">
                        <i class="bi bi-play-circle"></i> Start New Shift
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Initial Cash Count</label>
                            <div class="input-group">
                                <span class="input-group-text">₱</span>
                                <input type="number" name="initial_cash" class="form-control" 
                                       step="0.01" min="0" value="5000" required>
                            </div>
                            <div class="form-text">Enter the starting cash amount in the drawer.</div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Quick Amounts</label>
                            <div class="quick-cash-buttons">
                                <button type="button" class="btn btn-outline-secondary" onclick="setInitialCash(1000)">₱1,000</button>
                                <button type="button" class="btn btn-outline-secondary" onclick="setInitialCash(3000)">₱3,000</button>
                                <button type="button" class="btn btn-outline-secondary" onclick="setInitialCash(5000)">₱5,000</button>
                                <button type="button" class="btn btn-outline-secondary" onclick="setInitialCash(8000)">₱8,000</button>
                                <button type="button" class="btn btn-outline-secondary" onclick="setInitialCash(10000)">₱10,000</button>
                                <button type="button" class="btn btn-outline-secondary" onclick="setInitialCash(0)">Clear</button>
                            </div>
                        </div>
                        
                        <div class="alert alert-info">
                            <i class="bi bi-info-circle"></i> 
                            Make sure to physically count the cash in the drawer before starting the shift.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="start_shift" class="btn btn-success">
                            <i class="bi bi-play-circle"></i> Start Shift
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- End Shift Modal -->
    <div class="modal fade shift-modal" id="endShiftModal" tabindex="-1" aria-labelledby="endShiftModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="endShiftModalLabel">
                        <i class="bi bi-stop-circle"></i> End Current Shift
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <div class="row mb-3">
                            <div class="col-6">
                                <label class="form-label">Initial Cash</label>
                                <div class="form-control bg-light">₱<?php echo number_format($current_shift['initial_cash'] ?? 0, 2); ?></div>
                            </div>
                            <div class="col-6">
                                <label class="form-label">Today's Sales</label>
                                <div class="form-control bg-light">₱<?php echo number_format($today_sales, 2); ?></div>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Expected Cash</label>
                            <div class="form-control bg-light">₱<?php echo number_format($expected_cash, 2); ?></div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Final Cash Count *</label>
                            <div class="input-group">
                                <span class="input-group-text">₱</span>
                                <input type="number" name="final_cash" id="finalCash" class="form-control" 
                                       step="0.01" min="0" value="<?php echo $shift_balance; ?>" required>
                            </div>
                            <div class="form-text">Physically count all cash in the drawer.</div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Quick Adjustments</label>
                            <div class="quick-cash-buttons">
                                <button type="button" class="btn btn-outline-secondary" onclick="adjustFinalCash(100)">+100</button>
                                <button type="button" class="btn btn-outline-secondary" onclick="adjustFinalCash(500)">+500</button>
                                <button type="button" class="btn btn-outline-secondary" onclick="adjustFinalCash(1000)">+1000</button>
                                <button type="button" class="btn btn-outline-secondary" onclick="adjustFinalCash(-100)">-100</button>
                                <button type="button" class="btn btn-outline-secondary" onclick="adjustFinalCash(-500)">-500</button>
                                <button type="button" class="btn btn-outline-secondary" onclick="adjustFinalCash(-1000)">-1000</button>
                            </div>
                        </div>
                        
                        <div class="alert alert-warning">
                            <i class="bi bi-exclamation-triangle"></i> 
                            <strong>Important:</strong> Double-check your count. Once ended, the shift cannot be reopened.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="end_shift" class="btn btn-warning">
                            <i class="bi bi-stop-circle"></i> End Shift
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Cash In Modal -->
    <div class="modal fade shift-modal" id="cashInModal" tabindex="-1" aria-labelledby="cashInModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="cashInModalLabel">
                        <i class="bi bi-plus-circle"></i> Add Cash to Drawer
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Amount to Add *</label>
                            <div class="input-group">
                                <span class="input-group-text">₱</span>
                                <input type="number" name="amount" class="form-control" 
                                       step="0.01" min="0.01" required>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Reason (Optional)</label>
                            <input type="text" name="reason" class="form-control" 
                                   placeholder="e.g., Bank deposit, Petty cash replenishment">
                        </div>
                        
                        <div class="quick-cash-buttons">
                            <button type="button" class="btn btn-outline-secondary" onclick="setCashInAmount(100)">₱100</button>
                            <button type="button" class="btn btn-outline-secondary" onclick="setCashInAmount(500)">₱500</button>
                            <button type="button" class="btn btn-outline-secondary" onclick="setCashInAmount(1000)">₱1,000</button>
                            <button type="button" class="btn btn-outline-secondary" onclick="setCashInAmount(2000)">₱2,000</button>
                            <button type="button" class="btn btn-outline-secondary" onclick="setCashInAmount(5000)">₱5,000</button>
                            <button type="button" class="btn btn-outline-secondary" onclick="setCashInAmount(0)">Clear</button>
                        </div>
                        
                        <div class="alert alert-info mt-3">
                            <i class="bi bi-info-circle"></i> 
                            Use this for adding money to the drawer from bank deposits or petty cash.
                        </div>
                    </div>
                    <input type="hidden" name="cash_action" value="in">
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-success">
                            <i class="bi bi-plus-circle"></i> Add Cash
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Cash Out Modal -->
    <div class="modal fade shift-modal" id="cashOutModal" tabindex="-1" aria-labelledby="cashOutModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="cashOutModalLabel">
                        <i class="bi bi-dash-circle"></i> Remove Cash from Drawer
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Amount to Remove *</label>
                            <div class="input-group">
                                <span class="input-group-text">₱</span>
                                <input type="number" name="amount" class="form-control" 
                                       step="0.01" min="0.01" max="<?php echo $shift_balance; ?>" required>
                            </div>
                            <div class="form-text">Available balance: ₱<?php echo number_format($shift_balance, 2); ?></div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Reason *</label>
                            <select name="reason" class="form-select" required>
                                <option value="">Select reason</option>
                                <option value="Bank Deposit">Bank Deposit</option>
                                <option value="Petty Cash">Petty Cash</option>
                                <option value="Change Order">Change Order</option>
                                <option value="Expense">Business Expense</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                        
                        <div class="quick-cash-buttons">
                            <button type="button" class="btn btn-outline-secondary" onclick="setCashOutAmount(100)">₱100</button>
                            <button type="button" class="btn btn-outline-secondary" onclick="setCashOutAmount(500)">₱500</button>
                            <button type="button" class="btn btn-outline-secondary" onclick="setCashOutAmount(1000)">₱1,000</button>
                            <button type="button" class="btn btn-outline-secondary" onclick="setCashOutAmount(2000)">₱2,000</button>
                            <button type="button" class="btn btn-outline-secondary" onclick="setCashOutAmount(5000)">₱5,000</button>
                            <button type="button" class="btn btn-outline-secondary" onclick="setCashOutAmount(0)">Clear</button>
                        </div>
                        
                        <div class="alert alert-warning mt-3">
                            <i class="bi bi-exclamation-triangle"></i> 
                            <strong>Note:</strong> Always get approval for cash removal and keep proper documentation.
                        </div>
                    </div>
                    <input type="hidden" name="cash_action" value="out">
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger">
                            <i class="bi bi-dash-circle"></i> Remove Cash
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Mobile Menu Toggle -->
    <button class="btn btn-danger d-md-none" id="menuToggle" style="position: fixed; bottom: 20px; right: 20px; z-index: 1001;">
        <i class="bi bi-list"></i>
    </button>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Mobile menu toggle
        document.getElementById('menuToggle').addEventListener('click', function() {
            document.querySelector('.sidebar').classList.toggle('active');
        });
        
        // Close sidebar when clicking outside on mobile
        document.addEventListener('click', function(event) {
            const sidebar = document.querySelector('.sidebar');
            const menuToggle = document.getElementById('menuToggle');
            
            if (window.innerWidth <= 992 && 
                !sidebar.contains(event.target) && 
                !menuToggle.contains(event.target) && 
                sidebar.classList.contains('active')) {
                sidebar.classList.remove('active');
            }
        });
        
        // Start Shift Modal functions
        function setInitialCash(amount) {
            const input = document.querySelector('#startShiftModal input[name="initial_cash"]');
            if (amount === 0) {
                input.value = '';
            } else {
                input.value = amount;
            }
        }
        
        // End Shift Modal functions
        function adjustFinalCash(amount) {
            const input = document.getElementById('finalCash');
            const current = parseFloat(input.value) || 0;
            input.value = (current + amount).toFixed(2);
        }
        
        // Cash In Modal functions
        function setCashInAmount(amount) {
            const input = document.querySelector('#cashInModal input[name="amount"]');
            if (amount === 0) {
                input.value = '';
            } else {
                input.value = amount;
            }
        }
        
        // Cash Out Modal functions
        function setCashOutAmount(amount) {
            const input = document.querySelector('#cashOutModal input[name="amount"]');
            if (amount === 0) {
                input.value = '';
            } else {
                input.value = amount;
            }
        }
        
        // Calculate bill breakdown
        function calculateBills() {
            const balance = <?php echo $shift_balance; ?>;
            const denominations = [1000, 500, 200, 100, 50, 20, 10, 5];
            const counts = {};
            
            let remaining = balance;
            
            denominations.forEach(denom => {
                counts[denom] = Math.floor(remaining / denom);
                remaining = remaining % denom;
            });
            
            // Update display
            document.getElementById('count1000').textContent = counts[1000] || 0;
            document.getElementById('count500').textContent = counts[500] || 0;
            document.getElementById('count200').textContent = counts[200] || 0;
            document.getElementById('count100').textContent = counts[100] || 0;
            document.getElementById('count50').textContent = counts[50] || 0;
            document.getElementById('count20').textContent = counts[20] || 0;
            document.getElementById('count10').textContent = counts[10] || 0;
            document.getElementById('count5').textContent = counts[5] || 0;
        }
        
        // Print shift report
        function printShiftReport() {
            const printWindow = window.open('', '_blank');
            const today = new Date().toLocaleDateString('en-PH');
            const shiftStatus = '<?php echo $has_open_shift ? "OPEN" : "CLOSED"; ?>';
            const cashierName = '<?php echo htmlspecialchars($username); ?>';
            const shiftBalance = '<?php echo number_format($shift_balance, 2); ?>';
            const todaySales = '<?php echo number_format($today_sales, 2); ?>';
            const todayTransactions = '<?php echo $today_transactions; ?>';
            
            printWindow.document.write(`
                <!DOCTYPE html>
                <html>
                <head>
                    <title>Shift Report - Delfin Meat Shop</title>
                    <style>
                        body {
                            font-family: Arial, sans-serif;
                            margin: 20px;
                        }
                        .header {
                            text-align: center;
                            margin-bottom: 30px;
                        }
                        .shop-name {
                            font-size: 24px;
                            font-weight: bold;
                            color: #B22222;
                        }
                        .report-title {
                            font-size: 18px;
                            margin: 10px 0;
                        }
                        .cashier-info {
                            margin-bottom: 20px;
                        }
                        .summary-box {
                            border: 2px solid #B22222;
                            padding: 20px;
                            margin: 20px 0;
                            border-radius: 10px;
                        }
                        .summary-row {
                            display: flex;
                            justify-content: space-between;
                            margin: 10px 0;
                        }
                        .total-row {
                            border-top: 2px solid #000;
                            margin-top: 20px;
                            padding-top: 10px;
                            font-weight: bold;
                        }
                        .signature-area {
                            margin-top: 50px;
                            border-top: 1px dashed #000;
                            padding-top: 20px;
                        }
                        .signature-line {
                            display: inline-block;
                            width: 200px;
                            border-top: 1px solid #000;
                            margin: 0 20px;
                        }
                        @media print {
                            .no-print {
                                display: none !important;
                            }
                        }
                    </style>
                </head>
                <body>
                    <div class="header">
                        <div class="shop-name">DELFIN MEAT SHOP</div>
                        <div class="report-title">CASHIER SHIFT REPORT</div>
                        <div>Date: ${today}</div>
                    </div>
                    
                    <div class="cashier-info">
                        <div><strong>Cashier:</strong> ${cashierName}</div>
                        <div><strong>Shift Status:</strong> ${shiftStatus}</div>
                        <div><strong>Report Time:</strong> ${new Date().toLocaleTimeString()}</div>
                    </div>
                    
                    <div class="summary-box">
                        <h3 style="color: #B22222; margin-top: 0;">Shift Summary</h3>
                        <div class="summary-row">
                            <span>Current Drawer Balance:</span>
                            <span>₱${shiftBalance}</span>
                        </div>
                        <div class="summary-row">
                            <span>Today's Sales:</span>
                            <span>₱${todaySales}</span>
                        </div>
                        <div class="summary-row">
                            <span>Total Transactions:</span>
                            <span>${todayTransactions}</span>
                        </div>
                        <?php if ($has_open_shift): ?>
                        <div class="summary-row">
                            <span>Initial Cash:</span>
                            <span>₱<?php echo number_format($current_shift['initial_cash'], 2); ?></span>
                        </div>
                        <div class="summary-row">
                            <span>Expected Cash:</span>
                            <span>₱<?php echo number_format($expected_cash, 2); ?></span>
                        </div>
                        <div class="summary-row total-row">
                            <span>Variance:</span>
                            <span><?php echo ($variance >= 0 ? '+' : '') . '₱' . number_format($variance, 2); ?></span>
                        </div>
                        <?php endif; ?>
                    </div>
                    
                    <?php if ($has_open_shift && !empty($cash_transactions)): ?>
                    <h3>Cash Transactions</h3>
                    <table border="1" cellpadding="8" cellspacing="0" width="100%" style="border-collapse: collapse; margin-top: 10px;">
                        <thead>
                            <tr style="background-color: #f0f0f0;">
                                <th>Time</th>
                                <th>Type</th>
                                <th>Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($cash_transactions as $transaction): ?>
                            <tr>
                                <td><?php echo date('h:i A', strtotime($transaction['created_at'])); ?></td>
                                <td><?php echo $transaction['type'] === 'in' ? 'Cash In' : 'Cash Out'; ?></td>
                                <td style="text-align: right;"><?php echo ($transaction['type'] === 'in' ? '+' : '-'); ?>₱<?php echo number_format($transaction['amount'], 2); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php endif; ?>
                    
                    <div class="signature-area">
                        <div style="margin-bottom: 20px;">
                            <strong>Cashier's Signature:</strong>
                            <div class="signature-line"></div>
                        </div>
                        <div>
                            <strong>Manager's Signature:</strong>
                            <div class="signature-line"></div>
                        </div>
                    </div>
                    
                    <div style="margin-top: 30px; font-size: 12px; color: #666; text-align: center;">
                        Generated by Delfin Meat Shop POS System<br>
                        Report ID: SHF-<?php echo date('YmdHis'); ?>
                    </div>
                    
                    <script>
                        window.onload = function() {
                            window.print();
                            setTimeout(function() {
                                window.close();
                            }, 1000);
                        };
                    <\/script>
                </body>
                </html>
            `);
            printWindow.document.close();
        }
        
        // Auto-calculate bills on page load
        document.addEventListener('DOMContentLoaded', function() {
            calculateBills();
            
            // Auto-focus on first input in modals when they open
            const modals = ['startShiftModal', 'endShiftModal', 'cashInModal', 'cashOutModal'];
            modals.forEach(modalId => {
                const modal = document.getElementById(modalId);
                if (modal) {
                    modal.addEventListener('shown.bs.modal', function () {
                        const input = this.querySelector('input[type="number"]');
                        if (input) {
                            input.focus();
                            input.select();
                        }
                    });
                }
            });
        });
    </script>
</body>
</html>