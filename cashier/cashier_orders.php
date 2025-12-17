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

// Get today's orders
$today = date('Y-m-d');
$orders = [];
$total_today_sales = 0;
$total_today_transactions = 0;

// Query for today's orders with sale items
$orders_query = "
    SELECT 
        o.id, 
        o.order_number, 
        o.total_amount, 
        o.amount_received, 
        o.change_due,
        o.payment_status,
        o.created_at,
        s.id as sale_id,
        s.sale_date,
        GROUP_CONCAT(CONCAT(si.quantity_kg, 'kg ', mc.cut_name) SEPARATOR ', ') as items,
        COUNT(si.id) as item_count
    FROM orders o
    LEFT JOIN sales s ON o.id = (
        SELECT MAX(id) FROM sales WHERE DATE(sale_date) = DATE(o.created_at) 
        AND total_amount = o.total_amount
        LIMIT 1
    )
    LEFT JOIN sale_items si ON s.id = si.sale_id
    LEFT JOIN inventory inv ON si.inventory_id = inv.id
    LEFT JOIN meat_cuts mc ON (
        (inv.animal = 'Pork' AND mc.animal_type = 'pig' AND mc.cut_name = inv.cut_type) OR
        (inv.animal = 'Beef' AND mc.animal_type = 'cow' AND (mc.cut_name = inv.cut_type OR mc.cut_name = REPLACE(inv.cut_type, 'Beef ', '')))
    )
    WHERE DATE(o.created_at) = ?
    GROUP BY o.id
    ORDER BY o.created_at DESC
";

$stmt = $pdo->prepare($orders_query);
$stmt->execute([$today]);
$orders = $stmt->fetchAll();

foreach ($orders as $order) {
    $total_today_sales += $order['total_amount'];
    $total_today_transactions++;
}

// Get recent orders (last 7 days)
$recent_orders = [];
$week_ago = date('Y-m-d', strtotime('-7 days'));

$recent_query = "
    SELECT 
        o.id,
        o.order_number,
        o.total_amount,
        o.created_at,
        o.payment_status,
        COUNT(si.id) as item_count
    FROM orders o
    LEFT JOIN sales s ON o.id = (
        SELECT MAX(id) FROM sales WHERE DATE(sale_date) = DATE(o.created_at) 
        AND total_amount = o.total_amount
        LIMIT 1
    )
    LEFT JOIN sale_items si ON s.id = si.sale_id
    WHERE DATE(o.created_at) BETWEEN ? AND ?
    GROUP BY o.id
    ORDER BY o.created_at DESC
    LIMIT 50
";

$stmt2 = $pdo->prepare($recent_query);
$stmt2->execute([$week_ago, $today]);
$recent_orders = $stmt2->fetchAll();

// Get pending orders count
$pending_count = 0;
$pending_stmt = $pdo->prepare("SELECT COUNT(*) as count FROM orders WHERE payment_status = 'pending' AND DATE(created_at) = ?");
$pending_stmt->execute([$today]);
$pending_result = $pending_stmt->fetch();
$pending_count = $pending_result['count'] ?? 0;

// Handle view order details
$order_details = [];
if (isset($_GET['view_order'])) {
    $order_id = intval($_GET['view_order']);
    
    $detail_query = "
        SELECT 
            o.*,
            s.id as sale_id,
            s.sale_date,
            si.quantity_kg,
            si.price_per_kg,
            si.subtotal,
            inv.cut_type,
            inv.animal,
            mc.cut_name as display_name
        FROM orders o
        LEFT JOIN sales s ON o.id = (
            SELECT MAX(id) FROM sales WHERE DATE(sale_date) = DATE(o.created_at) 
            AND total_amount = o.total_amount
            LIMIT 1
        )
        LEFT JOIN sale_items si ON s.id = si.sale_id
        LEFT JOIN inventory inv ON si.inventory_id = inv.id
        LEFT JOIN meat_cuts mc ON (
            (inv.animal = 'Pork' AND mc.animal_type = 'pig' AND mc.cut_name = inv.cut_type) OR
            (inv.animal = 'Beef' AND mc.animal_type = 'cow' AND (mc.cut_name = inv.cut_type OR mc.cut_name = REPLACE(inv.cut_type, 'Beef ', '')))
        )
        WHERE o.id = ?
    ";
    
    $detail_stmt = $pdo->prepare($detail_query);
    $detail_stmt->execute([$order_id]);
    $detail_result = $detail_stmt->fetchAll();
    
    foreach ($detail_result as $row) {
        if (empty($order_details)) {
            // Store order header info
            $order_details = [
                'order_number' => $row['order_number'],
                'total_amount' => $row['total_amount'],
                'amount_received' => $row['amount_received'],
                'change_due' => $row['change_due'],
                'payment_status' => $row['payment_status'],
                'created_at' => $row['created_at'],
                'sale_date' => $row['sale_date'],
                'items' => []
            ];
        }
        
        // Add item to items array if it exists
        if ($row['quantity_kg']) {
            $order_details['items'][] = [
                'cut_type' => $row['display_name'] ?? $row['cut_type'],
                'animal' => $row['animal'],
                'quantity_kg' => $row['quantity_kg'],
                'price_per_kg' => $row['price_per_kg'],
                'subtotal' => $row['subtotal']
            ];
        }
    }
}

// Handle order cancellation (only for pending orders)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_order'])) {
    $order_id = intval($_POST['order_id']);
    
    try {
        $pdo->beginTransaction();
        
        // Get order details
        $check_stmt = $pdo->prepare("SELECT order_number, payment_status FROM orders WHERE id = ?");
        $check_stmt->execute([$order_id]);
        $check_result = $check_stmt->fetch();
        
        if ($check_result && $check_result['payment_status'] === 'pending') {
            // Update order status to cancelled
            $update_stmt = $pdo->prepare("UPDATE orders SET payment_status = 'cancelled' WHERE id = ?");
            $update_stmt->execute([$order_id]);
            
            $pdo->commit();
            
            $_SESSION['order_message'] = [
                'type' => 'success',
                'text' => 'Order #' . $check_result['order_number'] . ' has been cancelled successfully'
            ];
        } else {
            $_SESSION['order_message'] = [
                'type' => 'danger',
                'text' => 'Cannot cancel order. Only pending orders can be cancelled.'
            ];
        }
        
        header("Location: cashier_orders.php");
        exit();
        
    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['order_message'] = [
            'type' => 'danger',
            'text' => 'Error cancelling order: ' . $e->getMessage()
        ];
        header("Location: cashier_orders.php");
        exit();
    }
}

// Handle search
$search_results = [];
if (isset($_GET['search']) && !empty($_GET['search'])) {
    $search_term = '%' . $_GET['search'] . '%';
    
    $search_query = "
        SELECT 
            o.*,
            COUNT(si.id) as item_count
        FROM orders o
        LEFT JOIN sales s ON o.id = (
            SELECT MAX(id) FROM sales WHERE DATE(sale_date) = DATE(o.created_at) 
            AND total_amount = o.total_amount
            LIMIT 1
        )
        LEFT JOIN sale_items si ON s.id = si.sale_id
        WHERE o.order_number LIKE ?
        GROUP BY o.id
        ORDER BY o.created_at DESC
        LIMIT 20
    ";
    
    $search_stmt = $pdo->prepare($search_query);
    $search_stmt->execute([$search_term]);
    $search_results = $search_stmt->fetchAll();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cashier Orders - Delfin Meat Shop</title>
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
        
        .stat-icon.orders { background: #FFE4E1; color: #B22222; }
        .stat-icon.revenue { background: #FFF0F0; color: #8B0000; }
        .stat-icon.transactions { background: #FFEBEE; color: #C62828; }
        .stat-icon.pending { background: #FFCCCB; color: #D32F2F; }
        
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
        
        /* Badge colors */
        .badge-cashier {
            background: #B22222;
            color: white;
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
            padding: 15px 20px;
            vertical-align: middle;
            border-color: #FFE4E1;
        }
        
        .table-cashier tbody tr:hover {
            background-color: #FFF5F5;
        }
        
        /* Status badges */
        .badge-paid {
            background: #28a745;
            color: white;
        }
        
        .badge-pending {
            background: #ffc107;
            color: #212529;
        }
        
        .badge-cancelled {
            background: #dc3545;
            color: white;
        }
        
        /* Order details modal */
        .order-details-modal .modal-content {
            border: none;
            border-radius: 10px;
            box-shadow: 0 10px 30px rgba(139, 0, 0, 0.2);
        }
        
        .order-details-modal .modal-header {
            background: linear-gradient(135deg, #B22222 0%, #8B0000 100%);
            color: white;
            border-radius: 10px 10px 0 0;
            border: none;
        }
        
        .order-details-modal .modal-body {
            padding: 30px;
        }
        
        .order-item {
            padding: 12px 0;
            border-bottom: 1px solid #FFE4E1;
        }
        
        .order-item:last-child {
            border-bottom: none;
        }
        
        .order-total {
            background: #FFF5F5;
            padding: 20px;
            border-radius: 8px;
            margin-top: 20px;
            border: 2px solid #FFCCCB;
        }
        
        /* Search box */
        .search-box {
            position: relative;
            max-width: 400px;
        }
        
        .search-box input {
            padding-right: 40px;
            border-color: #FFCCCB;
        }
        
        .search-box input:focus {
            border-color: #B22222;
            box-shadow: 0 0 0 0.25rem rgba(178, 34, 34, 0.25);
        }
        
        .search-box .search-icon {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            color: #B22222;
        }
        
        /* Filter tabs */
        .filter-tabs {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }
        
        .filter-tab {
            padding: 8px 20px;
            border: 1px solid #FFCCCB;
            border-radius: 20px;
            background: white;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .filter-tab:hover {
            background: #FFF5F5;
        }
        
        .filter-tab.active {
            background: #B22222;
            color: white;
            border-color: #B22222;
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
            
            .table-cashier {
                font-size: 0.9rem;
            }
            
            .table-cashier th,
            .table-cashier td {
                padding: 10px 15px;
            }
        }
        
        @media (max-width: 768px) {
            .filter-tabs {
                flex-direction: column;
                align-items: stretch;
            }
            
            .filter-tab {
                text-align: center;
            }
            
            .dashboard-card {
                padding: 15px;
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
        <a href="cashier_orders.php" class="active">
            <i class="bi bi-receipt"></i> Orders
        </a>
        <a href="cashier_shift.php">
            <i class="bi bi-clock-history"></i> Shift/Drawer
        </a>
    </div>

    <!-- Top Navbar -->
    <nav class="top-navbar">
        <div class="brand">
            <h4 class="mb-0"><i class="bi bi-receipt me-2"></i>Cashier Orders</h4>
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
        <?php if (isset($_SESSION['order_message'])): ?>
            <div class="alert alert-<?php echo $_SESSION['order_message']['type']; ?> alert-dismissible fade show" role="alert">
                <?php echo $_SESSION['order_message']['text']; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
            <?php unset($_SESSION['order_message']); ?>
        <?php endif; ?>

        <!-- Today's Overview -->
        <div class="row mb-4">
            <div class="col-md-3 mb-3">
                <div class="dashboard-card">
                    <div class="stat-icon orders">
                        <i class="bi bi-receipt"></i>
                    </div>
                    <h3 class="cashier-red"><?php echo $total_today_transactions; ?></h3>
                    <p class="text-muted">Today's Orders</p>
                    <small><?php echo date('F j, Y'); ?></small>
                </div>
            </div>
            
            <div class="col-md-3 mb-3">
                <div class="dashboard-card">
                    <div class="stat-icon revenue">
                        <span style="font-size: 2rem;">₱</span>
                    </div>
                    <h3 class="cashier-red">₱<?php echo number_format($total_today_sales, 2); ?></h3>
                    <p class="text-muted">Today's Revenue</p>
                    <small>Total Sales</small>
                </div>
            </div>
            
            <div class="col-md-3 mb-3">
                <div class="dashboard-card">
                    <div class="stat-icon transactions">
                        <i class="bi bi-currency-exchange"></i>
                    </div>
                    <h3 class="cashier-red"><?php echo count($recent_orders); ?></h3>
                    <p class="text-muted">Last 7 Days</p>
                    <small>Total Transactions</small>
                </div>
            </div>
            
            <div class="col-md-3 mb-3">
                <div class="dashboard-card">
                    <div class="stat-icon pending">
                        <i class="bi bi-clock"></i>
                    </div>
                    <h3 class="cashier-red"><?php echo $pending_count; ?></h3>
                    <p class="text-muted">Pending Orders</p>
                    <small>Require Attention</small>
                </div>
            </div>
        </div>

        <!-- Search and Filter -->
        <div class="dashboard-card mb-4">
            <div class="row">
                <div class="col-md-6">
                    <h5 class="cashier-red mb-0"><i class="bi bi-search"></i> Search Orders</h5>
                    <p class="text-muted small">Search by order number or date</p>
                </div>
                <div class="col-md-6">
                    <form method="GET" class="search-box">
                        <div class="input-group">
                            <input type="text" name="search" class="form-control" 
                                   placeholder="Search order number..." 
                                   value="<?php echo isset($_GET['search']) ? htmlspecialchars($_GET['search']) : ''; ?>">
                            <button class="btn btn-cashier" type="submit">
                                <i class="bi bi-search"></i>
                            </button>
                            <?php if (isset($_GET['search'])): ?>
                                <a href="cashier_orders.php" class="btn btn-outline-cashier ms-2">
                                    <i class="bi bi-x"></i> Clear
                                </a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
            </div>
            
            <!-- Filter Tabs -->
            <div class="filter-tabs mt-3">
                <div class="filter-tab active" data-filter="all">All Orders</div>
                <div class="filter-tab" data-filter="today">Today</div>
                <div class="filter-tab" data-filter="paid">Paid</div>
                <div class="filter-tab" data-filter="pending">Pending</div>
                <div class="filter-tab" data-filter="cancelled">Cancelled</div>
            </div>
        </div>

        <!-- Orders Table -->
        <div class="dashboard-card">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="cashier-red mb-0">
                    <i class="bi bi-list-check"></i> 
                    <?php if (isset($_GET['search'])): ?>
                        Search Results
                    <?php else: ?>
                        Today's Orders (<?php echo date('F j, Y'); ?>)
                    <?php endif; ?>
                </h5>
                <button class="btn btn-sm btn-outline-cashier" onclick="printOrders()">
                    <i class="bi bi-printer"></i> Print
                </button>
            </div>
            
            <?php 
            $display_orders = isset($_GET['search']) ? $search_results : $orders;
            ?>
            
            <?php if (count($display_orders) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-cashier">
                        <thead>
                            <tr>
                                <th>Order #</th>
                                <th>Time</th>
                                <th>Items</th>
                                <th>Total Amount</th>
                                <th>Amount Paid</th>
                                <th>Change</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($display_orders as $order): 
                                $order_time = date('h:i A', strtotime($order['created_at']));
                                $status_class = 'badge-' . $order['payment_status'];
                            ?>
                            <tr class="order-row" data-status="<?php echo $order['payment_status']; ?>" data-date="<?php echo date('Y-m-d', strtotime($order['created_at'])); ?>">
                                <td>
                                    <strong><?php echo htmlspecialchars($order['order_number']); ?></strong>
                                    <?php if (date('Y-m-d', strtotime($order['created_at'])) !== $today): ?>
                                        <br><small class="text-muted"><?php echo date('M j', strtotime($order['created_at'])); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo $order_time; ?></td>
                                <td>
                                    <span class="badge bg-secondary"><?php echo $order['item_count'] ?? 0; ?> items</span>
                                    <?php if (!empty($order['items'])): ?>
                                        <br><small class="text-muted"><?php echo substr($order['items'], 0, 30); ?>...</small>
                                    <?php endif; ?>
                                </td>
                                <td><strong class="cashier-red">₱<?php echo number_format($order['total_amount'], 2); ?></strong></td>
                                <td>₱<?php echo number_format($order['amount_received'], 2); ?></td>
                                <td>₱<?php echo number_format($order['change_due'], 2); ?></td>
                                <td>
                                    <span class="badge <?php echo $status_class; ?>">
                                        <?php echo ucfirst($order['payment_status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <a href="cashier_orders.php?view_order=<?php echo $order['id']; ?>" 
                                       class="btn btn-sm btn-outline-cashier" 
                                       data-bs-toggle="modal" 
                                       data-bs-target="#orderDetailsModal">
                                        <i class="bi bi-eye"></i> View
                                    </a>
                                    <?php if ($order['payment_status'] === 'pending'): ?>
                                        <form method="POST" class="d-inline" onsubmit="return confirm('Are you sure you want to cancel this order?');">
                                            <input type="hidden" name="order_id" value="<?php echo $order['id']; ?>">
                                            <button type="submit" name="cancel_order" class="btn btn-sm btn-danger">
                                                <i class="bi bi-x-circle"></i> Cancel
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="text-center py-5">
                    <i class="bi bi-receipt display-4 text-muted"></i>
                    <h5 class="mt-3 text-muted">
                        <?php if (isset($_GET['search'])): ?>
                            No orders found for your search
                        <?php else: ?>
                            No orders for today
                        <?php endif; ?>
                    </h5>
                    <p class="text-muted">
                        <?php if (isset($_GET['search'])): ?>
                            Try a different search term
                        <?php else: ?>
                            Start processing sales to see orders here
                        <?php endif; ?>
                    </p>
                    <?php if (!isset($_GET['search'])): ?>
                        <a href="cashier_pos.php" class="btn btn-cashier">
                            <i class="bi bi-cart-plus"></i> Start New Sale
                        </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            
            <!-- Pagination -->
            <?php if (count($display_orders) > 0): ?>
                <nav class="mt-4">
                    <ul class="pagination justify-content-center">
                        <li class="page-item disabled">
                            <a class="page-link" href="#">Previous</a>
                        </li>
                        <li class="page-item active"><a class="page-link" href="#">1</a></li>
                        <li class="page-item"><a class="page-link" href="#">2</a></li>
                        <li class="page-item"><a class="page-link" href="#">3</a></li>
                        <li class="page-item">
                            <a class="page-link" href="#">Next</a>
                        </li>
                    </ul>
                </nav>
            <?php endif; ?>
        </div>

        <!-- Recent Orders (Last 7 days) -->
        <?php if (!isset($_GET['search']) && count($recent_orders) > 0): ?>
        <div class="dashboard-card mt-4">
            <h5 class="cashier-red mb-3"><i class="bi bi-clock-history"></i> Recent Orders (Last 7 Days)</h5>
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Order #</th>
                            <th>Date</th>
                            <th>Items</th>
                            <th>Total</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent_orders as $order): 
                            $order_date = date('M j, Y', strtotime($order['created_at']));
                            $status_class = 'badge-' . $order['payment_status'];
                        ?>
                        <tr>
                            <td><?php echo htmlspecialchars($order['order_number']); ?></td>
                            <td><?php echo $order_date; ?></td>
                            <td><span class="badge bg-secondary"><?php echo $order['item_count']; ?> items</span></td>
                            <td><strong class="cashier-red">₱<?php echo number_format($order['total_amount'], 2); ?></strong></td>
                            <td><span class="badge <?php echo $status_class; ?>"><?php echo ucfirst($order['payment_status']); ?></span></td>
                            <td>
                                <a href="cashier_orders.php?view_order=<?php echo $order['id']; ?>" 
                                   class="btn btn-sm btn-outline-cashier"
                                   data-bs-toggle="modal" 
                                   data-bs-target="#orderDetailsModal">
                                    <i class="bi bi-eye"></i> View
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Order Details Modal -->
    <div class="modal fade order-details-modal" id="orderDetailsModal" tabindex="-1" aria-labelledby="orderDetailsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="orderDetailsModalLabel">
                        <i class="bi bi-receipt"></i> Order Details
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <?php if (!empty($order_details)): ?>
                        <!-- Order Header -->
                        <div class="row mb-4">
                            <div class="col-md-6">
                                <h6 class="cashier-red">Order Information</h6>
                                <table class="table table-borderless table-sm">
                                    <tr>
                                        <td><strong>Order #:</strong></td>
                                        <td><?php echo htmlspecialchars($order_details['order_number']); ?></td>
                                    </tr>
                                    <tr>
                                        <td><strong>Date:</strong></td>
                                        <td><?php echo date('F j, Y h:i A', strtotime($order_details['created_at'])); ?></td>
                                    </tr>
                                    <tr>
                                        <td><strong>Status:</strong></td>
                                        <td>
                                            <?php 
                                            $status_class = 'badge-' . $order_details['payment_status'];
                                            ?>
                                            <span class="badge <?php echo $status_class; ?>">
                                                <?php echo ucfirst($order_details['payment_status']); ?>
                                            </span>
                                        </td>
                                    </tr>
                                </table>
                            </div>
                            <div class="col-md-6">
                                <h6 class="cashier-red">Payment Information</h6>
                                <table class="table table-borderless table-sm">
                                    <tr>
                                        <td><strong>Total Amount:</strong></td>
                                        <td><span class="cashier-red">₱<?php echo number_format($order_details['total_amount'], 2); ?></span></td>
                                    </tr>
                                    <tr>
                                        <td><strong>Amount Paid:</strong></td>
                                        <td>₱<?php echo number_format($order_details['amount_received'], 2); ?></td>
                                    </tr>
                                    <tr>
                                        <td><strong>Change Due:</strong></td>
                                        <td>₱<?php echo number_format($order_details['change_due'], 2); ?></td>
                                    </tr>
                                </table>
                            </div>
                        </div>
                        
                        <!-- Order Items -->
                        <h6 class="cashier-red mb-3"><i class="bi bi-cart-check"></i> Order Items</h6>
                        <div class="table-responsive">
                            <table class="table table-bordered">
                                <thead class="table-light">
                                    <tr>
                                        <th>Item</th>
                                        <th>Type</th>
                                        <th>Quantity</th>
                                        <th>Price/kg</th>
                                        <th>Subtotal</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!empty($order_details['items'])): ?>
                                        <?php foreach ($order_details['items'] as $item): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($item['cut_type']); ?></td>
                                                <td>
                                                    <span class="badge <?php echo strtolower($item['animal']) == 'pork' ? 'badge-pork' : 'badge-beef'; ?>">
                                                        <?php echo htmlspecialchars($item['animal']); ?>
                                                    </span>
                                                </td>
                                                <td><?php echo number_format($item['quantity_kg'], 2); ?> kg</td>
                                                <td>₱<?php echo number_format($item['price_per_kg'], 2); ?></td>
                                                <td><strong>₱<?php echo number_format($item['subtotal'], 2); ?></strong></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="5" class="text-center text-muted">No item details available</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <!-- Order Total -->
                        <div class="order-total">
                            <div class="row">
                                <div class="col-md-6">
                                    <h6 class="cashier-red">Order Summary</h6>
                                    <p class="text-muted small">
                                        Order processed by: <strong><?php echo htmlspecialchars($username); ?></strong><br>
                                        Payment status: <span class="badge <?php echo $status_class; ?>">
                                            <?php echo ucfirst($order_details['payment_status']); ?>
                                        </span>
                                    </p>
                                </div>
                                <div class="col-md-6 text-end">
                                    <h5>Total: <span class="cashier-red">₱<?php echo number_format($order_details['total_amount'], 2); ?></span></h5>
                                    <p class="text-muted small mb-0">
                                        Paid: ₱<?php echo number_format($order_details['amount_received'], 2); ?><br>
                                        Change: ₱<?php echo number_format($order_details['change_due'], 2); ?>
                                    </p>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Action Buttons -->
                        <div class="text-center mt-4">
                            <button type="button" class="btn btn-cashier me-2" onclick="printReceipt('<?php echo $order_details['order_number']; ?>')">
                                <i class="bi bi-printer"></i> Print Receipt
                            </button>
                            <?php if ($order_details['payment_status'] === 'pending'): ?>
                                <form method="POST" class="d-inline" onsubmit="return confirm('Are you sure you want to cancel this order?');">
                                    <input type="hidden" name="order_id" value="<?php echo $_GET['view_order']; ?>">
                                    <button type="submit" name="cancel_order" class="btn btn-danger">
                                        <i class="bi bi-x-circle"></i> Cancel Order
                                    </button>
                                </form>
                            <?php endif; ?>
                            <button type="button" class="btn btn-outline-cashier ms-2" data-bs-dismiss="modal">
                                <i class="bi bi-x-circle"></i> Close
                            </button>
                        </div>
                        
                    <?php else: ?>
                        <div class="text-center py-5">
                            <i class="bi bi-receipt display-4 text-muted"></i>
                            <h5 class="mt-3 text-muted">No order details available</h5>
                            <p class="text-muted">Please select an order to view details</p>
                            <button type="button" class="btn btn-cashier" data-bs-dismiss="modal">
                                <i class="bi bi-x-circle"></i> Close
                            </button>
                        </div>
                    <?php endif; ?>
                </div>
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
        
        // Filter tabs functionality
        document.querySelectorAll('.filter-tab').forEach(tab => {
            tab.addEventListener('click', function() {
                document.querySelectorAll('.filter-tab').forEach(t => t.classList.remove('active'));
                this.classList.add('active');
                
                const filter = this.dataset.filter;
                const rows = document.querySelectorAll('.order-row');
                
                rows.forEach(row => {
                    const status = row.dataset.status;
                    const date = row.dataset.date;
                    const today = '<?php echo $today; ?>';
                    
                    if (filter === 'all') {
                        row.style.display = '';
                    } else if (filter === 'today') {
                        row.style.display = date === today ? '' : 'none';
                    } else if (filter === 'paid') {
                        row.style.display = status === 'paid' ? '' : 'none';
                    } else if (filter === 'pending') {
                        row.style.display = status === 'pending' ? '' : 'none';
                    } else if (filter === 'cancelled') {
                        row.style.display = status === 'cancelled' ? '' : 'none';
                    }
                });
            });
        });
        
        // Print orders function
        function printOrders() {
            const printContent = document.querySelector('.dashboard-card:last-child').outerHTML;
            const printWindow = window.open('', '_blank');
            
            printWindow.document.write(`
                <!DOCTYPE html>
                <html>
                <head>
                    <title>Orders Report - Delfin Meat Shop</title>
                    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
                    <style>
                        body {
                            padding: 20px;
                            font-family: Arial, sans-serif;
                        }
                        .table th {
                            background-color: #B22222;
                            color: white;
                        }
                        .cashier-red {
                            color: #B22222;
                        }
                        @media print {
                            .no-print {
                                display: none !important;
                            }
                        }
                    </style>
                </head>
                <body>
                    <h2 class="text-center cashier-red">Delfin Meat Shop</h2>
                    <h4 class="text-center">Orders Report</h4>
                    <p class="text-center">Date: <?php echo date('F j, Y h:i A'); ?></p>
                    ${printContent}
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
        
        // Print receipt function
        function printReceipt(orderNumber) {
            window.open(`print_receipt.php?order_number=${orderNumber}`, '_blank');
        }
        
        // Auto-show modal if viewing order details
        <?php if (isset($_GET['view_order'])): ?>
            document.addEventListener('DOMContentLoaded', function() {
                const modal = new bootstrap.Modal(document.getElementById('orderDetailsModal'));
                modal.show();
            });
        <?php endif; ?>
        
        // Clear search parameter when modal is closed
        document.getElementById('orderDetailsModal').addEventListener('hidden.bs.modal', function () {
            const url = new URL(window.location);
            url.searchParams.delete('view_order');
            window.history.replaceState({}, '', url);
        });
    </script>
</body>
</html>