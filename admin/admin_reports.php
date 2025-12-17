<?php
session_start();
require_once __DIR__ . '/../includes/db_connect.php';
require_once __DIR__ . '/../includes/user_activity_functions.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

$username = $_SESSION['username'];
$current_user_id = $_SESSION['user_id'];

// Initialize variables
$report_type = 'sales_summary';
$date_range = 'today';
$start_date = date('Y-m-d');
$end_date = date('Y-m-d');
$success_message = '';
$error_message = '';

// Handle date range selection
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $report_type = $_POST['report_type'] ?? 'sales_summary';
    $date_range = $_POST['date_range'] ?? 'today';
    
    // Set dates based on range
    switch ($date_range) {
        case 'today':
            $start_date = $end_date = date('Y-m-d');
            break;
        case 'yesterday':
            $start_date = $end_date = date('Y-m-d', strtotime('-1 day'));
            break;
        case 'this_week':
            $start_date = date('Y-m-d', strtotime('monday this week'));
            $end_date = date('Y-m-d');
            break;
        case 'last_week':
            $start_date = date('Y-m-d', strtotime('monday last week'));
            $end_date = date('Y-m-d', strtotime('sunday last week'));
            break;
        case 'this_month':
            $start_date = date('Y-m-01');
            $end_date = date('Y-m-d');
            break;
        case 'last_month':
            $start_date = date('Y-m-01', strtotime('-1 month'));
            $end_date = date('Y-m-t', strtotime('-1 month'));
            break;
        case 'this_year':
            $start_date = date('Y-01-01');
            $end_date = date('Y-m-d');
            break;
        case 'custom':
            $start_date = $_POST['start_date'] ?? date('Y-m-d');
            $end_date = $_POST['end_date'] ?? date('Y-m-d');
            break;
    }
    
    // Log report generation
    logUserActivity($pdo, $current_user_id, 'generate_report', 'reports', 
        "Generated $report_type report for $date_range ($start_date to $end_date)", [
            'report_type' => $report_type,
            'date_range' => $date_range,
            'start_date' => $start_date,
            'end_date' => $end_date
        ]);
}

// Get report data based on selected type
try {
    switch ($report_type) {
        case 'sales_summary':
            $report_title = "Sales Summary Report";
            $report_data = getSalesSummaryReport($pdo, $start_date, $end_date);
            break;
            
        case 'inventory_status':
            $report_title = "Inventory Status Report";
            $report_data = getInventoryStatusReport($pdo);
            break;
            
        case 'top_products':
            $report_title = "Top Selling Products Report";
            $report_data = getTopProductsReport($pdo, $start_date, $end_date);
            break;
            
        case 'user_activity':
            $report_title = "User Activity Report";
            $report_data = getUserActivityReport($pdo, $start_date, $end_date);
            break;
            
        case 'financial_summary':
            $report_title = "Financial Summary Report";
            $report_data = getFinancialSummaryReport($pdo, $start_date, $end_date);
            break;
            
        case 'production_report':
            $report_title = "Production Report";
            $report_data = getProductionReport($pdo, $start_date, $end_date);
            break;
            
        default:
            $report_title = "Sales Summary Report";
            $report_data = getSalesSummaryReport($pdo, $start_date, $end_date);
            break;
    }
} catch (PDOException $e) {
    $error_message = "Error generating report: " . $e->getMessage();
    $report_data = [];
    $report_title = "Error";
}

// Report generation functions
function getSalesSummaryReport($pdo, $start_date, $end_date) {
    $data = [];
    
    // Total sales
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as total_sales,
            SUM(total_amount) as total_revenue,
            AVG(total_amount) as avg_sale_amount,
            MIN(total_amount) as min_sale_amount,
            MAX(total_amount) as max_sale_amount
        FROM sales 
        WHERE DATE(sale_date) BETWEEN ? AND ?
        AND payment_status = 'paid'
    ");
    $stmt->execute([$start_date, $end_date]);
    $data['summary'] = $stmt->fetch();
    
    // Sales by day
    $stmt = $pdo->prepare("
        SELECT 
            DATE(sale_date) as sale_day,
            COUNT(*) as sales_count,
            SUM(total_amount) as daily_revenue
        FROM sales 
        WHERE DATE(sale_date) BETWEEN ? AND ?
        AND payment_status = 'paid'
        GROUP BY DATE(sale_date)
        ORDER BY sale_day
    ");
    $stmt->execute([$start_date, $end_date]);
    $data['daily_sales'] = $stmt->fetchAll();
    
    // Top selling cuts
    $stmt = $pdo->prepare("
        SELECT 
            i.cut_type,
            i.animal,
            SUM(si.quantity_kg) as total_kg_sold,
            SUM(si.subtotal) as total_revenue,
            COUNT(DISTINCT si.sale_id) as times_sold
        FROM sale_items si
        JOIN inventory i ON si.inventory_id = i.id
        JOIN sales s ON si.sale_id = s.id
        WHERE DATE(s.sale_date) BETWEEN ? AND ?
        AND s.payment_status = 'paid'
        GROUP BY i.cut_type, i.animal
        ORDER BY total_revenue DESC
        LIMIT 10
    ");
    $stmt->execute([$start_date, $end_date]);
    $data['top_cuts'] = $stmt->fetchAll();
    
    return $data;
}

function getInventoryStatusReport($pdo) {
    $data = [];
    
    // Inventory summary
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as total_items,
            SUM(stock_kg) as total_stock_kg,
            AVG(stock_kg) as avg_stock_kg,
            SUM(stock_kg * COALESCE(mc.price_per_kg, 0)) as total_value
        FROM inventory i
        LEFT JOIN meat_cuts mc ON (i.animal = 'Pork' AND mc.animal_type = 'pig' AND i.cut_type = mc.cut_name) 
                              OR (i.animal = 'Beef' AND mc.animal_type = 'cow' AND i.cut_type = mc.cut_name)
    ");
    $stmt->execute();
    $data['summary'] = $stmt->fetch();
    
    // Low stock items
    $stmt = $pdo->prepare("
        SELECT 
            i.*,
            mc.price_per_kg,
            (i.stock_kg * mc.price_per_kg) as item_value,
            CASE 
                WHEN i.stock_kg <= 0 THEN 'out_of_stock'
                WHEN i.stock_kg <= 5 THEN 'critical'
                WHEN i.stock_kg <= 15 THEN 'low_stock'
                ELSE 'in_stock'
            END as status
        FROM inventory i
        LEFT JOIN meat_cuts mc ON (i.animal = 'Pork' AND mc.animal_type = 'pig' AND i.cut_type = mc.cut_name) 
                              OR (i.animal = 'Beef' AND mc.animal_type = 'cow' AND i.cut_type = mc.cut_name)
        WHERE i.stock_kg <= 15
        ORDER BY i.stock_kg ASC
    ");
    $stmt->execute();
    $data['low_stock'] = $stmt->fetchAll();
    
    // Inventory by animal type
    $stmt = $pdo->prepare("
        SELECT 
            animal,
            COUNT(*) as item_count,
            SUM(stock_kg) as total_kg,
            AVG(stock_kg) as avg_kg
        FROM inventory
        GROUP BY animal
    ");
    $stmt->execute();
    $data['by_animal'] = $stmt->fetchAll();
    
    return $data;
}

function getTopProductsReport($pdo, $start_date, $end_date) {
    $data = [];
    
    // Top selling products
    $stmt = $pdo->prepare("
        SELECT 
            i.cut_type,
            i.animal,
            SUM(si.quantity_kg) as total_kg_sold,
            SUM(si.subtotal) as total_revenue,
            COUNT(DISTINCT si.sale_id) as sale_count,
            AVG(si.price_per_kg) as avg_price_per_kg,
            (SUM(si.quantity_kg) / DATEDIFF(?, ?) + 1) as avg_daily_kg
        FROM sale_items si
        JOIN inventory i ON si.inventory_id = i.id
        JOIN sales s ON si.sale_id = s.id
        WHERE DATE(s.sale_date) BETWEEN ? AND ?
        AND s.payment_status = 'paid'
        GROUP BY i.cut_type, i.animal
        ORDER BY total_revenue DESC
    ");
    $stmt->execute([$end_date, $start_date, $start_date, $end_date]);
    $data['top_products'] = $stmt->fetchAll();
    
    // Sales trend by product
    $stmt = $pdo->prepare("
        SELECT 
            i.cut_type,
            i.animal,
            DATE(s.sale_date) as sale_day,
            SUM(si.quantity_kg) as daily_kg_sold,
            SUM(si.subtotal) as daily_revenue
        FROM sale_items si
        JOIN inventory i ON si.inventory_id = i.id
        JOIN sales s ON si.sale_id = s.id
        WHERE DATE(s.sale_date) BETWEEN ? AND ?
        AND s.payment_status = 'paid'
        GROUP BY i.cut_type, i.animal, DATE(s.sale_date)
        ORDER BY i.cut_type, sale_day
    ");
    $stmt->execute([$start_date, $end_date]);
    $data['sales_trend'] = $stmt->fetchAll();
    
    return $data;
}

function getUserActivityReport($pdo, $start_date, $end_date) {
    $data = [];
    
    // Activity summary
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as total_activities,
            COUNT(DISTINCT user_id) as active_users,
            COUNT(DISTINCT DATE(created_at)) as active_days
        FROM user_activity 
        WHERE DATE(created_at) BETWEEN ? AND ?
    ");
    $stmt->execute([$start_date, $end_date]);
    $data['summary'] = $stmt->fetch();
    
    // Activity by user role
    $stmt = $pdo->prepare("
        SELECT 
            user_role,
            COUNT(*) as activity_count,
            COUNT(DISTINCT user_id) as user_count
        FROM user_activity 
        WHERE DATE(created_at) BETWEEN ? AND ?
        GROUP BY user_role
        ORDER BY activity_count DESC
    ");
    $stmt->execute([$start_date, $end_date]);
    $data['by_role'] = $stmt->fetchAll();
    
    // Most active users
    $stmt = $pdo->prepare("
        SELECT 
            username,
            user_role,
            COUNT(*) as activity_count,
            MIN(created_at) as first_activity,
            MAX(created_at) as last_activity
        FROM user_activity 
        WHERE DATE(created_at) BETWEEN ? AND ?
        GROUP BY username, user_role
        ORDER BY activity_count DESC
        LIMIT 10
    ");
    $stmt->execute([$start_date, $end_date]);
    $data['top_users'] = $stmt->fetchAll();
    
    // Activity by action type
    $stmt = $pdo->prepare("
        SELECT 
            action_type,
            COUNT(*) as count,
            GROUP_CONCAT(DISTINCT module) as modules
        FROM user_activity 
        WHERE DATE(created_at) BETWEEN ? AND ?
        GROUP BY action_type
        ORDER BY count DESC
    ");
    $stmt->execute([$start_date, $end_date]);
    $data['by_action'] = $stmt->fetchAll();
    
    return $data;
}

function getFinancialSummaryReport($pdo, $start_date, $end_date) {
    $data = [];
    
    // Revenue summary
    $stmt = $pdo->prepare("
        SELECT 
            'Revenue' as category,
            SUM(total_amount) as amount,
            COUNT(*) as transaction_count
        FROM sales 
        WHERE DATE(sale_date) BETWEEN ? AND ?
        AND payment_status = 'paid'
        
        UNION ALL
        
        SELECT 
            'Average Sale' as category,
            AVG(total_amount) as amount,
            NULL as transaction_count
        FROM sales 
        WHERE DATE(sale_date) BETWEEN ? AND ?
        AND payment_status = 'paid'
        
        UNION ALL
        
        SELECT 
            'Max Sale' as category,
            MAX(total_amount) as amount,
            NULL as transaction_count
        FROM sales 
        WHERE DATE(sale_date) BETWEEN ? AND ?
        AND payment_status = 'paid'
        
        UNION ALL
        
        SELECT 
            'Min Sale' as category,
            MIN(total_amount) as amount,
            NULL as transaction_count
        FROM sales 
        WHERE DATE(sale_date) BETWEEN ? AND ?
        AND payment_status = 'paid'
    ");
    $stmt->execute([$start_date, $end_date, $start_date, $end_date, $start_date, $end_date, $start_date, $end_date]);
    $data['revenue_summary'] = $stmt->fetchAll();
    
    // Revenue by animal type
    $stmt = $pdo->prepare("
        SELECT 
            i.animal,
            SUM(si.subtotal) as revenue,
            SUM(si.quantity_kg) as kg_sold,
            COUNT(DISTINCT si.sale_id) as sale_count,
            AVG(si.price_per_kg) as avg_price_per_kg
        FROM sale_items si
        JOIN inventory i ON si.inventory_id = i.id
        JOIN sales s ON si.sale_id = s.id
        WHERE DATE(s.sale_date) BETWEEN ? AND ?
        AND s.payment_status = 'paid'
        GROUP BY i.animal
        ORDER BY revenue DESC
    ");
    $stmt->execute([$start_date, $end_date]);
    $data['revenue_by_animal'] = $stmt->fetchAll();
    
    return $data;
}

function getProductionReport($pdo, $start_date, $end_date) {
    $data = [];
    
    // Production summary
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as total_batches,
            SUM(input_weight_kg) as total_input_kg,
            SUM(output_weight_kg) as total_output_kg,
            AVG(yield_percentage) as avg_yield
        FROM processing_stations 
        WHERE DATE(started_at) BETWEEN ? AND ?
        AND status = 'completed'
    ");
    $stmt->execute([$start_date, $end_date]);
    $data['summary'] = $stmt->fetch();
    
    // Production by animal type
    $stmt = $pdo->prepare("
        SELECT 
            livestock_type,
            COUNT(*) as batch_count,
            SUM(input_weight_kg) as total_input_kg,
            SUM(output_weight_kg) as total_output_kg,
            AVG(yield_percentage) as avg_yield
        FROM processing_stations 
        WHERE DATE(started_at) BETWEEN ? AND ?
        AND status = 'completed'
        GROUP BY livestock_type
    ");
    $stmt->execute([$start_date, $end_date]);
    $data['by_animal'] = $stmt->fetchAll();
    
    // Recent production batches
    $stmt = $pdo->prepare("
        SELECT 
            ps.*,
            l.supplier,
            l.arrival_date,
            u.username as processed_by_name
        FROM processing_stations ps
        JOIN livestock l ON ps.livestock_id = l.id
        JOIN users u ON ps.processed_by = u.id
        WHERE DATE(ps.started_at) BETWEEN ? AND ?
        ORDER BY ps.started_at DESC
        LIMIT 10
    ");
    $stmt->execute([$start_date, $end_date]);
    $data['recent_batches'] = $stmt->fetchAll();
    
    return $data;
}

// Calculate statistics for dashboard
try {
    // Today's sales
    $today_sales_stmt = $pdo->prepare("
        SELECT SUM(total_amount) as total 
        FROM sales 
        WHERE DATE(sale_date) = CURDATE() 
        AND payment_status = 'paid'
    ");
    $today_sales_stmt->execute();
    $today_sales = $today_sales_stmt->fetchColumn() ?? 0;
    
    // This month's sales
    $month_sales_stmt = $pdo->prepare("
        SELECT SUM(total_amount) as total 
        FROM sales 
        WHERE MONTH(sale_date) = MONTH(CURDATE()) 
        AND YEAR(sale_date) = YEAR(CURDATE())
        AND payment_status = 'paid'
    ");
    $month_sales_stmt->execute();
    $month_sales = $month_sales_stmt->fetchColumn() ?? 0;
    
    // Total inventory value
    $inventory_stmt = $pdo->query("
        SELECT SUM(i.stock_kg * COALESCE(mc.price_per_kg, 0)) as total_value
        FROM inventory i
        LEFT JOIN meat_cuts mc ON (i.animal = 'Pork' AND mc.animal_type = 'pig' AND i.cut_type = mc.cut_name) 
                              OR (i.animal = 'Beef' AND mc.animal_type = 'cow' AND i.cut_type = mc.cut_name)
    ");
    $inventory_value = $inventory_stmt->fetchColumn() ?? 0;
    
    // Total users
    $users_stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE status = 'active'");
    $total_users = $users_stmt->fetchColumn() ?? 0;
    
} catch (PDOException $e) {
    $today_sales = $month_sales = $inventory_value = $total_users = 0;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports - Delfin Meat Shop</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        /* Sidebar styling - Burgundy/Wine Red theme for Admin */
        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            height: 100vh;
            width: 250px;
            background: linear-gradient(180deg, #800020 0%, #722F37 100%);
            color: white;
            padding-top: 70px;
            z-index: 1000;
            box-shadow: 3px 0 10px rgba(0,0,0,0.1);
        }
        
        .sidebar a {
            color: #FFE4E1;
            text-decoration: none;
            display: block;
            padding: 15px 20px;
            border-left: 4px solid transparent;
            transition: all 0.3s ease;
        }
        
        .sidebar a:hover {
            background-color: rgba(255, 255, 255, 0.12);
            color: #FFB6C1;
            border-left: 4px solid #FFB6C1;
            padding-left: 25px;
        }
        
        .sidebar a.active {
            background-color: rgba(255, 182, 193, 0.2);
            color: #FFB6C1;
            border-left: 4px solid #FFB6C1;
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
            background-color: #FFF8F8;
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
            border-bottom: 3px solid #800020;
        }
        
        .top-navbar .brand {
            font-size: 1.2rem;
            color: #800020;
            font-weight: 600;
        }
        
        .top-navbar .user-info {
            display: flex;
            align-items: center;
            gap: 20px;
        }
        
        .user-profile {
            display: flex;
            align-items: center;
            gap: 10px;
            color: #800020;
        }
        
        .user-profile .avatar {
            width: 40px;
            height: 40px;
            background: linear-gradient(135deg, #800020 0%, #722F37 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
        }
        
        .btn-logout {
            background: #800020;
            color: white;
            border: none;
            padding: 8px 20px;
            border-radius: 5px;
            font-weight: 500;
            transition: all 0.3s ease;
        }
        
        .btn-logout:hover {
            background: #5A0017;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(128, 0, 32, 0.3);
        }
        
        /* Admin-specific colors */
        .admin-burgundy {
            color: #800020;
        }
        
        .btn-admin {
            background: #800020;
            color: white;
            border: none;
        }
        
        .btn-admin:hover {
            background: #5A0017;
            color: white;
        }
        
        .btn-outline-admin {
            color: #800020;
            border-color: #800020;
        }
        
        .btn-outline-admin:hover {
            background: #800020;
            color: white;
        }
        
        /* Reports specific styles */
        .report-card {
            background: white;
            border-radius: 10px;
            padding: 25px;
            box-shadow: 0 5px 15px rgba(128, 0, 32, 0.06);
            transition: transform 0.3s ease;
            height: 100%;
            border-top: 4px solid #800020;
        }
        
        .report-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 20px rgba(128, 0, 32, 0.1);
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
        
        .stat-icon.sales { background: #FFE4E1; color: #800020; }
        .stat-icon.inventory { background: #FFF0F5; color: #722F37; }
        .stat-icon.users { background: #FFE4E1; color: #8B0000; }
        .stat-icon.financial { background: #FFF0F5; color: #A52A2A; }
        
        /* Status badges */
        .badge-admin {
            background: #800020;
            color: white;
        }
        
        .badge-sales {
            background: #28a745;
            color: white;
        }
        
        .badge-inventory {
            background: #17a2b8;
            color: white;
        }
        
        .badge-production {
            background: #ffc107;
            color: #212529;
        }
        
        .badge-financial {
            background: #6f42c1;
            color: white;
        }
        
        /* Table styling */
        .table th {
            background-color: #800020;
            color: white;
            border-color: #800020;
        }
        
        .table-hover tbody tr:hover {
            background-color: rgba(128, 0, 32, 0.05);
        }
        
        /* Filter section */
        .filter-section {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 3px 10px rgba(0,0,0,0.05);
            margin-bottom: 20px;
            border-left: 4px solid #800020;
        }
        
        /* Chart containers */
        .chart-container {
            position: relative;
            height: 300px;
            width: 100%;
            margin: 20px 0;
        }
        
        /* Metric cards */
        .metric-card {
            background: white;
            border-radius: 8px;
            padding: 15px;
            border-left: 4px solid #800020;
            margin-bottom: 15px;
            transition: all 0.3s ease;
        }
        
        .metric-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        /* Peso sign styling */
        .peso-sign {
            font-family: Arial, sans-serif;
            font-weight: bold;
            color: #800020;
        }
        
        /* Alert styling */
        .alert {
            border-radius: 8px;
            border: none;
        }
        
        /* Report type cards */
        .report-type-card {
            cursor: pointer;
            transition: all 0.3s ease;
            border: 2px solid transparent;
        }
        
        .report-type-card:hover {
            border-color: #800020;
            transform: translateY(-3px);
        }
        
        .report-type-card.active {
            border-color: #800020;
            background-color: rgba(128, 0, 32, 0.05);
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
                transition: transform 0.3s ease;
                background: linear-gradient(180deg, #800020 0%, #722F37 100%);
            }
            
            .sidebar.active {
                transform: translateX(0);
            }
            
            .main-content {
                margin-left: 0;
                padding-top: 80px;
            }
            
            .top-navbar {
                left: 0;
            }
            
            .table-responsive {
                font-size: 0.85rem;
            }
            
            .chart-container {
                height: 250px;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar Navigation -->
    <div class="sidebar">
        <div class="logo">
            <i class="bi bi-shield-check"></i> Admin
        </div>
        
        <a href="admin_dashboard.php">
            <i class="bi bi-speedometer2"></i> Dashboard
        </a>
        <a href="admin_products.php">
            <i class="bi bi-box-seam"></i> Manage Products
        </a>
        <a href="admin_inventory.php">
            <i class="bi bi-clipboard-data"></i> Manage Inventory
        </a>
        <a href="admin_users.php">
            <i class="bi bi-people"></i> Manage Users
        </a>
        <a href="admin_reports.php" class="active">
            <i class="bi bi-bar-chart"></i> Reports
        </a>
    </div>

    <!-- Top Navbar -->
    <nav class="top-navbar">
        <div class="brand">
            <h4 class="mb-0"><i class="bi bi-bar-chart me-2"></i>Reports & Analytics</h4>
        </div>
        
        <div class="user-info">
            <div class="user-profile">
                <div class="avatar">
                    <?php echo strtoupper(substr($username, 0, 1)); ?>
                </div>
                <div>
                    <strong class="admin-burgundy"><?php echo htmlspecialchars($username); ?></strong>
                    <div class="text-muted" style="font-size: 0.85rem;">Administrator</div>
                </div>
            </div>
            <a href="../logout.php" class="btn-logout">
                <i class="bi bi-box-arrow-right"></i> Logout
            </a>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Page Header -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h1 class="admin-burgundy"><i class="bi bi-bar-chart"></i> Reports & Analytics</h1>
                <p class="text-muted">Generate insights and performance reports</p>
            </div>
            <div>
                <button class="btn btn-outline-admin me-2" onclick="printReport()">
                    <i class="bi bi-printer"></i> Print Report
                </button>
                <button class="btn btn-admin" onclick="exportToCSV()">
                    <i class="bi bi-download"></i> Export CSV
                </button>
            </div>
        </div>
        
        <?php if ($success_message): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="bi bi-check-circle-fill"></i> <?php echo $success_message; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        <?php endif; ?>
        
        <?php if ($error_message): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="bi bi-exclamation-triangle-fill"></i> <?php echo $error_message; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        <?php endif; ?>
        
        <!-- Quick Stats -->
        <div class="row mb-4">
            <div class="col-md-3 mb-3">
                <div class="report-card">
                    <div class="stat-icon sales">
                        <i class="bi bi-cash-stack"></i>
                    </div>
                    <h3 class="admin-burgundy"><span class="peso-sign">₱</span><?php echo number_format($today_sales, 2); ?></h3>
                    <p class="text-muted">Today's Sales</p>
                </div>
            </div>
            
            <div class="col-md-3 mb-3">
                <div class="report-card">
                    <div class="stat-icon financial">
                        <i class="bi bi-graph-up"></i>
                    </div>
                    <h3 class="admin-burgundy"><span class="peso-sign">₱</span><?php echo number_format($month_sales, 2); ?></h3>
                    <p class="text-muted">This Month's Sales</p>
                </div>
            </div>
            
            <div class="col-md-3 mb-3">
                <div class="report-card">
                    <div class="stat-icon inventory">
                        <i class="bi bi-boxes"></i>
                    </div>
                    <h3 class="admin-burgundy"><span class="peso-sign">₱</span><?php echo number_format($inventory_value, 2); ?></h3>
                    <p class="text-muted">Inventory Value</p>
                </div>
            </div>
            
            <div class="col-md-3 mb-3">
                <div class="report-card">
                    <div class="stat-icon users">
                        <i class="bi bi-people-fill"></i>
                    </div>
                    <h3 class="admin-burgundy"><?php echo $total_users; ?></h3>
                    <p class="text-muted">Active Users</p>
                </div>
            </div>
        </div>
        
        <!-- Report Type Selector -->
        <div class="filter-section">
            <form method="POST" class="row g-3">
                <div class="col-md-4">
                    <label for="report_type" class="form-label">Report Type</label>
                    <select class="form-select" id="report_type" name="report_type" onchange="this.form.submit()">
                        <option value="sales_summary" <?php echo $report_type === 'sales_summary' ? 'selected' : ''; ?>>Sales Summary</option>
                        <option value="inventory_status" <?php echo $report_type === 'inventory_status' ? 'selected' : ''; ?>>Inventory Status</option>
                        <option value="top_products" <?php echo $report_type === 'top_products' ? 'selected' : ''; ?>>Top Selling Products</option>
                        <option value="user_activity" <?php echo $report_type === 'user_activity' ? 'selected' : ''; ?>>User Activity</option>
                        <option value="financial_summary" <?php echo $report_type === 'financial_summary' ? 'selected' : ''; ?>>Financial Summary</option>
                        <option value="production_report" <?php echo $report_type === 'production_report' ? 'selected' : ''; ?>>Production Report</option>
                    </select>
                </div>
                
                <div class="col-md-4">
                    <label for="date_range" class="form-label">Date Range</label>
                    <select class="form-select" id="date_range" name="date_range" onchange="toggleCustomDate()">
                        <option value="today" <?php echo $date_range === 'today' ? 'selected' : ''; ?>>Today</option>
                        <option value="yesterday" <?php echo $date_range === 'yesterday' ? 'selected' : ''; ?>>Yesterday</option>
                        <option value="this_week" <?php echo $date_range === 'this_week' ? 'selected' : ''; ?>>This Week</option>
                        <option value="last_week" <?php echo $date_range === 'last_week' ? 'selected' : ''; ?>>Last Week</option>
                        <option value="this_month" <?php echo $date_range === 'this_month' ? 'selected' : ''; ?>>This Month</option>
                        <option value="last_month" <?php echo $date_range === 'last_month' ? 'selected' : ''; ?>>Last Month</option>
                        <option value="this_year" <?php echo $date_range === 'this_year' ? 'selected' : ''; ?>>This Year</option>
                        <option value="custom" <?php echo $date_range === 'custom' ? 'selected' : ''; ?>>Custom Range</option>
                    </select>
                </div>
                
                <div class="col-md-4">
                    <div id="custom_date_range" style="display: <?php echo $date_range === 'custom' ? 'block' : 'none'; ?>">
                        <div class="row">
                            <div class="col-md-6">
                                <label for="start_date" class="form-label">From</label>
                                <input type="date" class="form-control" id="start_date" name="start_date" 
                                       value="<?php echo $start_date; ?>">
                            </div>
                            <div class="col-md-6">
                                <label for="end_date" class="form-label">To</label>
                                <input type="date" class="form-control" id="end_date" name="end_date" 
                                       value="<?php echo $end_date; ?>">
                            </div>
                        </div>
                    </div>
                    <div id="generate_button" style="display: <?php echo $date_range !== 'custom' ? 'block' : 'none'; ?>">
                        <label class="form-label">&nbsp;</label>
                        <button type="submit" class="btn btn-admin w-100">
                            <i class="bi bi-filter"></i> Generate Report
                        </button>
                    </div>
                </div>
            </form>
        </div>
        
        <!-- Report Header -->
        <div class="report-card mb-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h3 class="admin-burgundy mb-1"><?php echo $report_title; ?></h3>
                    <p class="text-muted mb-0">
                        <i class="bi bi-calendar"></i> 
                        <?php echo date('F j, Y', strtotime($start_date)); ?> 
                        to 
                        <?php echo date('F j, Y', strtotime($end_date)); ?>
                    </p>
                </div>
                <div>
                    <span class="badge badge-admin"><?php echo ucfirst(str_replace('_', ' ', $report_type)); ?> Report</span>
                    <span class="badge bg-secondary">Generated: <?php echo date('M j, Y h:i A'); ?></span>
                </div>
            </div>
            
            <hr>
            
            <!-- Report Content -->
            <div id="reportContent">
                <?php if ($report_type === 'sales_summary'): ?>
                    <!-- Sales Summary Report -->
                    <div class="row mb-4">
                        <div class="col-md-12">
                            <h5 class="admin-burgundy mb-3"><i class="bi bi-graph-up"></i> Sales Overview</h5>
                            <div class="row">
                                <div class="col-md-3">
                                    <div class="metric-card">
                                        <div class="text-muted small">Total Sales</div>
                                        <h4 class="admin-burgundy"><?php echo $report_data['summary']['total_sales'] ?? 0; ?></h4>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="metric-card">
                                        <div class="text-muted small">Total Revenue</div>
                                        <h4 class="admin-burgundy"><span class="peso-sign">₱</span><?php echo number_format($report_data['summary']['total_revenue'] ?? 0, 2); ?></h4>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="metric-card">
                                        <div class="text-muted small">Average Sale</div>
                                        <h4 class="admin-burgundy"><span class="peso-sign">₱</span><?php echo number_format($report_data['summary']['avg_sale_amount'] ?? 0, 2); ?></h4>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="metric-card">
                                        <div class="text-muted small">Max Sale</div>
                                        <h4 class="admin-burgundy"><span class="peso-sign">₱</span><?php echo number_format($report_data['summary']['max_sale_amount'] ?? 0, 2); ?></h4>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <?php if (!empty($report_data['daily_sales'])): ?>
                    <div class="row mb-4">
                        <div class="col-md-12">
                            <h5 class="admin-burgundy mb-3"><i class="bi bi-calendar-week"></i> Daily Sales Trend</h5>
                            <div class="chart-container">
                                <canvas id="dailySalesChart"></canvas>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($report_data['top_cuts'])): ?>
                    <div class="row">
                        <div class="col-md-12">
                            <h5 class="admin-burgundy mb-3"><i class="bi bi-trophy"></i> Top Selling Cuts</h5>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>#</th>
                                            <th>Cut Type</th>
                                            <th>Animal</th>
                                            <th>Quantity Sold (kg)</th>
                                            <th>Total Revenue</th>
                                            <th>Times Sold</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php $counter = 1; ?>
                                        <?php foreach ($report_data['top_cuts'] as $cut): ?>
                                        <tr>
                                            <td><?php echo $counter++; ?></td>
                                            <td><strong><?php echo htmlspecialchars($cut['cut_type']); ?></strong></td>
                                            <td><?php echo htmlspecialchars($cut['animal']); ?></td>
                                            <td><?php echo number_format($cut['total_kg_sold'], 2); ?> kg</td>
                                            <td><span class="peso-sign">₱</span><?php echo number_format($cut['total_revenue'], 2); ?></td>
                                            <td><?php echo $cut['times_sold']; ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                <?php elseif ($report_type === 'inventory_status'): ?>
                    <!-- Inventory Status Report -->
                    <div class="row mb-4">
                        <div class="col-md-12">
                            <h5 class="admin-burgundy mb-3"><i class="bi bi-clipboard-data"></i> Inventory Summary</h5>
                            <div class="row">
                                <div class="col-md-3">
                                    <div class="metric-card">
                                        <div class="text-muted small">Total Items</div>
                                        <h4 class="admin-burgundy"><?php echo $report_data['summary']['total_items'] ?? 0; ?></h4>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="metric-card">
                                        <div class="text-muted small">Total Stock</div>
                                        <h4 class="admin-burgundy"><?php echo number_format($report_data['summary']['total_stock_kg'] ?? 0, 2); ?> kg</h4>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="metric-card">
                                        <div class="text-muted small">Avg Stock per Item</div>
                                        <h4 class="admin-burgundy"><?php echo number_format($report_data['summary']['avg_stock_kg'] ?? 0, 2); ?> kg</h4>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="metric-card">
                                        <div class="text-muted small">Total Value</div>
                                        <h4 class="admin-burgundy"><span class="peso-sign">₱</span><?php echo number_format($report_data['summary']['total_value'] ?? 0, 2); ?></h4>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <?php if (!empty($report_data['by_animal'])): ?>
                    <div class="row mb-4">
                        <div class="col-md-12">
                            <h5 class="admin-burgundy mb-3"><i class="bi bi-pie-chart"></i> Inventory by Animal Type</h5>
                            <div class="chart-container">
                                <canvas id="inventoryByAnimalChart"></canvas>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($report_data['low_stock'])): ?>
                    <div class="row">
                        <div class="col-md-12">
                            <h5 class="admin-burgundy mb-3"><i class="bi bi-exclamation-triangle"></i> Low Stock Items (≤ 15kg)</h5>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>#</th>
                                            <th>Cut Type</th>
                                            <th>Animal</th>
                                            <th>Current Stock (kg)</th>
                                            <th>Price per kg</th>
                                            <th>Item Value</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php $counter = 1; ?>
                                        <?php foreach ($report_data['low_stock'] as $item): 
                                            $status_badge = '';
                                            if ($item['status'] === 'out_of_stock') {
                                                $status_badge = '<span class="badge bg-danger">Out of Stock</span>';
                                            } elseif ($item['status'] === 'critical') {
                                                $status_badge = '<span class="badge bg-warning text-dark">Critical</span>';
                                            } else {
                                                $status_badge = '<span class="badge bg-info">Low Stock</span>';
                                            }
                                        ?>
                                        <tr>
                                            <td><?php echo $counter++; ?></td>
                                            <td><strong><?php echo htmlspecialchars($item['cut_type']); ?></strong></td>
                                            <td><?php echo htmlspecialchars($item['animal']); ?></td>
                                            <td><?php echo number_format($item['stock_kg'], 2); ?> kg</td>
                                            <td><span class="peso-sign">₱</span><?php echo number_format($item['price_per_kg'] ?? 0, 2); ?></td>
                                            <td><span class="peso-sign">₱</span><?php echo number_format($item['item_value'] ?? 0, 2); ?></td>
                                            <td><?php echo $status_badge; ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                <?php elseif ($report_type === 'top_products'): ?>
                    <!-- Top Products Report -->
                    <?php if (!empty($report_data['top_products'])): ?>
                    <div class="row mb-4">
                        <div class="col-md-12">
                            <h5 class="admin-burgundy mb-3"><i class="bi bi-trophy"></i> Top Selling Products</h5>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>#</th>
                                            <th>Cut Type</th>
                                            <th>Animal</th>
                                            <th>Total Sold (kg)</th>
                                            <th>Total Revenue</th>
                                            <th>Sales Count</th>
                                            <th>Avg Price/kg</th>
                                            <th>Avg Daily (kg)</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php $counter = 1; ?>
                                        <?php foreach ($report_data['top_products'] as $product): ?>
                                        <tr>
                                            <td><?php echo $counter++; ?></td>
                                            <td><strong><?php echo htmlspecialchars($product['cut_type']); ?></strong></td>
                                            <td><?php echo htmlspecialchars($product['animal']); ?></td>
                                            <td><?php echo number_format($product['total_kg_sold'], 2); ?> kg</td>
                                            <td><span class="peso-sign">₱</span><?php echo number_format($product['total_revenue'], 2); ?></td>
                                            <td><?php echo $product['sale_count']; ?></td>
                                            <td><span class="peso-sign">₱</span><?php echo number_format($product['avg_price_per_kg'], 2); ?></td>
                                            <td><?php echo number_format($product['avg_daily_kg'], 2); ?> kg/day</td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                <?php elseif ($report_type === 'user_activity'): ?>
                    <!-- User Activity Report -->
                    <div class="row mb-4">
                        <div class="col-md-12">
                            <h5 class="admin-burgundy mb-3"><i class="bi bi-activity"></i> Activity Summary</h5>
                            <div class="row">
                                <div class="col-md-3">
                                    <div class="metric-card">
                                        <div class="text-muted small">Total Activities</div>
                                        <h4 class="admin-burgundy"><?php echo $report_data['summary']['total_activities'] ?? 0; ?></h4>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="metric-card">
                                        <div class="text-muted small">Active Users</div>
                                        <h4 class="admin-burgundy"><?php echo $report_data['summary']['active_users'] ?? 0; ?></h4>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="metric-card">
                                        <div class="text-muted small">Active Days</div>
                                        <h4 class="admin-burgundy"><?php echo $report_data['summary']['active_days'] ?? 0; ?></h4>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="metric-card">
                                        <div class="text-muted small">Avg Activities/Day</div>
                                        <h4 class="admin-burgundy"><?php echo number_format(($report_data['summary']['total_activities'] ?? 0) / max(1, ($report_data['summary']['active_days'] ?? 1)), 1); ?></h4>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <?php if (!empty($report_data['by_role'])): ?>
                    <div class="row mb-4">
                        <div class="col-md-12">
                            <h5 class="admin-burgundy mb-3"><i class="bi bi-people"></i> Activity by Role</h5>
                            <div class="chart-container">
                                <canvas id="activityByRoleChart"></canvas>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($report_data['top_users'])): ?>
                    <div class="row">
                        <div class="col-md-12">
                            <h5 class="admin-burgundy mb-3"><i class="bi bi-person-badge"></i> Most Active Users</h5>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>#</th>
                                            <th>Username</th>
                                            <th>Role</th>
                                            <th>Activity Count</th>
                                            <th>First Activity</th>
                                            <th>Last Activity</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php $counter = 1; ?>
                                        <?php foreach ($report_data['top_users'] as $user): ?>
                                        <tr>
                                            <td><?php echo $counter++; ?></td>
                                            <td><strong><?php echo htmlspecialchars($user['username']); ?></strong></td>
                                            <td>
                                                <?php if ($user['user_role'] === 'admin'): ?>
                                                    <span class="badge badge-admin">Admin</span>
                                                <?php elseif ($user['user_role'] === 'cashier'): ?>
                                                    <span class="badge bg-success">Cashier</span>
                                                <?php else: ?>
                                                    <span class="badge bg-warning text-dark">Butcher</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo $user['activity_count']; ?></td>
                                            <td><?php echo date('M j, Y', strtotime($user['first_activity'])); ?></td>
                                            <td><?php echo date('M j, Y', strtotime($user['last_activity'])); ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                <?php elseif ($report_type === 'financial_summary'): ?>
                    <!-- Financial Summary Report -->
                    <?php if (!empty($report_data['revenue_summary'])): ?>
                    <div class="row mb-4">
                        <div class="col-md-12">
                            <h5 class="admin-burgundy mb-3"><i class="bi bi-cash-stack"></i> Revenue Summary</h5>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Category</th>
                                            <th>Amount</th>
                                            <th>Transaction Count</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($report_data['revenue_summary'] as $summary): ?>
                                        <tr>
                                            <td><strong><?php echo htmlspecialchars($summary['category']); ?></strong></td>
                                            <td>
                                                <?php if ($summary['category'] !== 'Average Sale' && $summary['category'] !== 'Max Sale' && $summary['category'] !== 'Min Sale'): ?>
                                                    <span class="peso-sign">₱</span><?php echo number_format($summary['amount'] ?? 0, 2); ?>
                                                <?php else: ?>
                                                    <span class="peso-sign">₱</span><?php echo number_format($summary['amount'] ?? 0, 2); ?>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo $summary['transaction_count'] ?? '-'; ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($report_data['revenue_by_animal'])): ?>
                    <div class="row">
                        <div class="col-md-12">
                            <h5 class="admin-burgundy mb-3"><i class="bi bi-pie-chart"></i> Revenue by Animal Type</h5>
                            <div class="chart-container">
                                <canvas id="revenueByAnimalChart"></canvas>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                <?php elseif ($report_type === 'production_report'): ?>
                    <!-- Production Report -->
                    <?php if (!empty($report_data['summary'])): ?>
                    <div class="row mb-4">
                        <div class="col-md-12">
                            <h5 class="admin-burgundy mb-3"><i class="bi bi-gear"></i> Production Summary</h5>
                            <div class="row">
                                <div class="col-md-3">
                                    <div class="metric-card">
                                        <div class="text-muted small">Total Batches</div>
                                        <h4 class="admin-burgundy"><?php echo $report_data['summary']['total_batches'] ?? 0; ?></h4>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="metric-card">
                                        <div class="text-muted small">Total Input</div>
                                        <h4 class="admin-burgundy"><?php echo number_format($report_data['summary']['total_input_kg'] ?? 0, 2); ?> kg</h4>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="metric-card">
                                        <div class="text-muted small">Total Output</div>
                                        <h4 class="admin-burgundy"><?php echo number_format($report_data['summary']['total_output_kg'] ?? 0, 2); ?> kg</h4>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="metric-card">
                                        <div class="text-muted small">Avg Yield</div>
                                        <h4 class="admin-burgundy"><?php echo number_format($report_data['summary']['avg_yield'] ?? 0, 2); ?>%</h4>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($report_data['recent_batches'])): ?>
                    <div class="row">
                        <div class="col-md-12">
                            <h5 class="admin-burgundy mb-3"><i class="bi bi-clock-history"></i> Recent Production Batches</h5>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Batch #</th>
                                            <th>Animal</th>
                                            <th>Supplier</th>
                                            <th>Input (kg)</th>
                                            <th>Output (kg)</th>
                                            <th>Yield %</th>
                                            <th>Processed By</th>
                                            <th>Start Date</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($report_data['recent_batches'] as $batch): 
                                            $status_badge = $batch['status'] === 'completed' 
                                                ? '<span class="badge bg-success">Completed</span>'
                                                : ($batch['status'] === 'processing' 
                                                    ? '<span class="badge bg-warning text-dark">Processing</span>'
                                                    : '<span class="badge bg-secondary">Pending</span>');
                                        ?>
                                        <tr>
                                            <td><code><?php echo htmlspecialchars($batch['batch_number']); ?></code></td>
                                            <td><?php echo htmlspecialchars($batch['livestock_type']); ?></td>
                                            <td><?php echo htmlspecialchars($batch['supplier']); ?></td>
                                            <td><?php echo number_format($batch['input_weight_kg'], 2); ?> kg</td>
                                            <td><?php echo number_format($batch['output_weight_kg'] ?? 0, 2); ?> kg</td>
                                            <td><?php echo number_format($batch['yield_percentage'] ?? 0, 2); ?>%</td>
                                            <td><?php echo htmlspecialchars($batch['processed_by_name']); ?></td>
                                            <td><?php echo date('M j, Y', strtotime($batch['started_at'])); ?></td>
                                            <td><?php echo $status_badge; ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                <?php else: ?>
                    <div class="text-center py-5">
                        <i class="bi bi-bar-chart display-4 text-muted"></i>
                        <h4 class="mt-3">No Report Data Available</h4>
                        <p class="text-muted">Select a report type and date range to generate a report.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Report Summary -->
        <div class="report-card">
            <h5 class="admin-burgundy mb-3"><i class="bi bi-info-circle"></i> Report Summary</h5>
            <div class="row">
                <div class="col-md-6">
                    <p><strong>Report Generated:</strong> <?php echo date('F j, Y \a\t h:i A'); ?></p>
                    <p><strong>Generated By:</strong> <?php echo htmlspecialchars($username); ?> (Administrator)</p>
                    <p><strong>Date Range:</strong> <?php echo date('F j, Y', strtotime($start_date)); ?> to <?php echo date('F j, Y', strtotime($end_date)); ?></p>
                </div>
                <div class="col-md-6">
                    <p><strong>Report Type:</strong> <?php echo ucwords(str_replace('_', ' ', $report_type)); ?></p>
                    <p><strong>Data Points:</strong> 
                        <?php 
                        $data_points = 0;
                        if ($report_type === 'sales_summary') {
                            $data_points = ($report_data['summary']['total_sales'] ?? 0) + count($report_data['daily_sales'] ?? []) + count($report_data['top_cuts'] ?? []);
                        } elseif ($report_type === 'inventory_status') {
                            $data_points = ($report_data['summary']['total_items'] ?? 0) + count($report_data['low_stock'] ?? []) + count($report_data['by_animal'] ?? []);
                        } elseif ($report_type === 'user_activity') {
                            $data_points = ($report_data['summary']['total_activities'] ?? 0) + count($report_data['top_users'] ?? []) + count($report_data['by_action'] ?? []);
                        }
                        echo $data_points;
                        ?>
                    </p>
                    <p><strong>System Status:</strong> <span class="badge bg-success">Normal</span></p>
                </div>
            </div>
        </div>
    </div>

    <!-- Mobile Menu Toggle (hidden on desktop) -->
    <button class="btn btn-danger d-md-none" id="menuToggle" style="position: fixed; bottom: 20px; right: 20px; z-index: 1001; background: #800020;">
        <i class="bi bi-list"></i>
    </button>

    <script>
        // Mobile menu toggle
        document.getElementById('menuToggle').addEventListener('click', function() {
            document.querySelector('.sidebar').classList.toggle('active');
        });
        
        // Close sidebar when clicking outside on mobile
        document.addEventListener('click', function(event) {
            const sidebar = document.querySelector('.sidebar');
            const menuToggle = document.getElementById('menuToggle');
            
            if (window.innerWidth <= 768 && 
                !sidebar.contains(event.target) && 
                !menuToggle.contains(event.target) && 
                sidebar.classList.contains('active')) {
                sidebar.classList.remove('active');
            }
        });
        
        // Toggle custom date range
        function toggleCustomDate() {
            const dateRange = document.getElementById('date_range').value;
            const customDiv = document.getElementById('custom_date_range');
            const generateBtn = document.getElementById('generate_button');
            
            if (dateRange === 'custom') {
                customDiv.style.display = 'block';
                generateBtn.style.display = 'none';
            } else {
                customDiv.style.display = 'none';
                generateBtn.style.display = 'block';
            }
        }
        
        // Print report
        function printReport() {
            const reportContent = document.getElementById('reportContent').innerHTML;
            const reportTitle = "<?php echo $report_title; ?>";
            const dateRange = "<?php echo date('F j, Y', strtotime($start_date)); ?> to <?php echo date('F j, Y', strtotime($end_date)); ?>";
            const generatedBy = "<?php echo htmlspecialchars($username); ?>";
            
            const printWindow = window.open('', '_blank');
            printWindow.document.write(`
                <html>
                <head>
                    <title>${reportTitle} - Delfin Meat Shop</title>
                    <style>
                        body { font-family: Arial, sans-serif; margin: 20px; }
                        .header { text-align: center; margin-bottom: 30px; border-bottom: 2px solid #800020; padding-bottom: 20px; }
                        .header h1 { color: #800020; margin-bottom: 5px; }
                        .header p { color: #666; margin: 5px 0; }
                        .summary { margin: 20px 0; padding: 15px; background: #f8f9fa; border-radius: 5px; }
                        table { width: 100%; border-collapse: collapse; margin: 20px 0; }
                        th { background: #800020; color: white; padding: 10px; text-align: left; }
                        td { padding: 8px 10px; border-bottom: 1px solid #ddd; }
                        .footer { margin-top: 30px; padding-top: 20px; border-top: 1px solid #ddd; font-size: 12px; color: #666; }
                        @media print {
                            .no-print { display: none; }
                        }
                    </style>
                </head>
                <body>
                    <div class="header">
                        <h1>${reportTitle}</h1>
                        <p>Delfin Meat Shop - Admin Report</p>
                        <p>Date Range: ${dateRange}</p>
                        <p>Generated By: ${generatedBy} on ${new Date().toLocaleString()}</p>
                    </div>
                    <div class="report-content">
                        ${reportContent}
                    </div>
                    <div class="footer">
                        <p>Report generated by Delfin Meat Shop Management System</p>
                        <p>Confidential - For internal use only</p>
                    </div>
                </body>
                </html>
            `);
            printWindow.document.close();
            printWindow.focus();
            setTimeout(() => {
                printWindow.print();
                printWindow.close();
            }, 250);
        }
        
        // Export to CSV
        function exportToCSV() {
            alert('CSV export functionality would be implemented here.\nIn a real application, this would generate a CSV file download.');
            // In a real implementation, you would:
            // 1. Make an AJAX request to a PHP script that generates CSV
            // 2. Or submit a form that triggers CSV generation
            // 3. The CSV would contain the current report data
        }
        
        // Initialize charts based on report type
        document.addEventListener('DOMContentLoaded', function() {
            <?php if ($report_type === 'sales_summary' && !empty($report_data['daily_sales'])): ?>
            // Daily Sales Chart
            const dailySalesCtx = document.getElementById('dailySalesChart')?.getContext('2d');
            if (dailySalesCtx) {
                const labels = <?php echo json_encode(array_column($report_data['daily_sales'], 'sale_day')); ?>;
                const data = <?php echo json_encode(array_column($report_data['daily_sales'], 'daily_revenue')); ?>;
                
                new Chart(dailySalesCtx, {
                    type: 'line',
                    data: {
                        labels: labels,
                        datasets: [{
                            label: 'Daily Revenue (₱)',
                            data: data,
                            borderColor: '#800020',
                            backgroundColor: 'rgba(128, 0, 32, 0.1)',
                            borderWidth: 2,
                            fill: true,
                            tension: 0.4
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                display: true,
                                position: 'top'
                            }
                        },
                        scales: {
                            y: {
                                beginAtZero: true,
                                ticks: {
                                    callback: function(value) {
                                        return '₱' + value.toLocaleString();
                                    }
                                }
                            }
                        }
                    }
                });
            }
            <?php endif; ?>
            
            <?php if ($report_type === 'inventory_status' && !empty($report_data['by_animal'])): ?>
            // Inventory by Animal Chart
            const inventoryByAnimalCtx = document.getElementById('inventoryByAnimalChart')?.getContext('2d');
            if (inventoryByAnimalCtx) {
                const labels = <?php echo json_encode(array_column($report_data['by_animal'], 'animal')); ?>;
                const data = <?php echo json_encode(array_column($report_data['by_animal'], 'total_kg')); ?>;
                const colors = ['#800020', '#722F37', '#A52A2A', '#8B0000'];
                
                new Chart(inventoryByAnimalCtx, {
                    type: 'doughnut',
                    data: {
                        labels: labels,
                        datasets: [{
                            data: data,
                            backgroundColor: colors,
                            borderWidth: 1
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                display: true,
                                position: 'right'
                            }
                        }
                    }
                });
            }
            <?php endif; ?>
            
            <?php if ($report_type === 'user_activity' && !empty($report_data['by_role'])): ?>
            // Activity by Role Chart
            const activityByRoleCtx = document.getElementById('activityByRoleChart')?.getContext('2d');
            if (activityByRoleCtx) {
                const labels = <?php echo json_encode(array_column($report_data['by_role'], 'user_role')); ?>;
                const data = <?php echo json_encode(array_column($report_data['by_role'], 'activity_count')); ?>;
                const colors = ['#800020', '#28a745', '#ffc107', '#17a2b8'];
                
                new Chart(activityByRoleCtx, {
                    type: 'bar',
                    data: {
                        labels: labels,
                        datasets: [{
                            label: 'Activity Count',
                            data: data,
                            backgroundColor: colors,
                            borderWidth: 1
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        scales: {
                            y: {
                                beginAtZero: true,
                                ticks: {
                                    stepSize: 1
                                }
                            }
                        }
                    }
                });
            }
            <?php endif; ?>
            
            <?php if ($report_type === 'financial_summary' && !empty($report_data['revenue_by_animal'])): ?>
            // Revenue by Animal Chart
            const revenueByAnimalCtx = document.getElementById('revenueByAnimalChart')?.getContext('2d');
            if (revenueByAnimalCtx) {
                const labels = <?php echo json_encode(array_column($report_data['revenue_by_animal'], 'animal')); ?>;
                const data = <?php echo json_encode(array_column($report_data['revenue_by_animal'], 'revenue')); ?>;
                const colors = ['#800020', '#28a745'];
                
                new Chart(revenueByAnimalCtx, {
                    type: 'pie',
                    data: {
                        labels: labels,
                        datasets: [{
                            data: data,
                            backgroundColor: colors,
                            borderWidth: 1
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                display: true,
                                position: 'right'
                            },
                            tooltip: {
                                callbacks: {
                                    label: function(context) {
                                        const label = context.label || '';
                                        const value = context.raw || 0;
                                        const total = context.dataset.data.reduce((a, b) => a + b, 0);
                                        const percentage = Math.round((value / total) * 100);
                                        return `${label}: ₱${value.toLocaleString()} (${percentage}%)`;
                                    }
                                }
                            }
                        }
                    }
                });
            }
            <?php endif; ?>
        });
        
        // Auto-dismiss alerts after 5 seconds
        setTimeout(function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(function(alert) {
                const bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            });
        }, 5000);
    </script>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>