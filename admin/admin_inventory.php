<?php
session_start();
require_once __DIR__ . '/../includes/db_connect.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

$username = $_SESSION['username'];

// Initialize variables
$search = '';
$category_filter = 'all';
$stock_filter = 'all';
$sort_by = 'cut_type';
$sort_order = 'ASC';
$success_message = '';
$error_message = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Add new inventory item
    if (isset($_POST['add_inventory'])) {
        $animal = $_POST['animal'];
        $cut_type = $_POST['cut_type'];
        $stock_kg = floatval($_POST['stock_kg']);
        
        try {
            // Check if inventory item already exists for this cut
            $check_stmt = $pdo->prepare("SELECT * FROM inventory WHERE animal = ? AND cut_type = ?");
            $check_stmt->execute([$animal, $cut_type]);
            $existing = $check_stmt->fetch();
            
            if ($existing) {
                // Update existing inventory
                $update_stmt = $pdo->prepare("UPDATE inventory SET stock_kg = stock_kg + ?, updated_at = NOW() WHERE id = ?");
                $update_stmt->execute([$stock_kg, $existing['id']]);
                $success_message = "Inventory item updated successfully! Added {$stock_kg} kg to existing stock.";
            } else {
                // Insert new inventory item
                $insert_stmt = $pdo->prepare("INSERT INTO inventory (animal, cut_type, stock_kg) VALUES (?, ?, ?)");
                $insert_stmt->execute([$animal, $cut_type, $stock_kg]);
                $success_message = "New inventory item added successfully!";
            }
        } catch (PDOException $e) {
            $error_message = "Error adding inventory: " . $e->getMessage();
        }
    }
    
    // Update inventory item
    if (isset($_POST['update_inventory'])) {
        $inventory_id = intval($_POST['inventory_id']);
        $stock_kg = floatval($_POST['update_stock_kg']);
        
        try {
            $update_stmt = $pdo->prepare("UPDATE inventory SET stock_kg = ?, updated_at = NOW() WHERE id = ?");
            $update_stmt->execute([$stock_kg, $inventory_id]);
            $success_message = "Inventory item updated successfully!";
        } catch (PDOException $e) {
            $error_message = "Error updating inventory: " . $e->getMessage();
        }
    }
    
    // Delete inventory item
    if (isset($_POST['delete_inventory'])) {
        $inventory_id = intval($_POST['inventory_id']);
        
        try {
            // Check if there are sales for this inventory item
            $check_stmt = $pdo->prepare("SELECT COUNT(*) FROM sale_items WHERE inventory_id = ?");
            $check_stmt->execute([$inventory_id]);
            $sale_count = $check_stmt->fetchColumn();
            
            if ($sale_count > 0) {
                $error_message = "Cannot delete inventory item that has sales records. Please set stock to 0 instead.";
            } else {
                $delete_stmt = $pdo->prepare("DELETE FROM inventory WHERE id = ?");
                $delete_stmt->execute([$inventory_id]);
                $success_message = "Inventory item deleted successfully!";
            }
        } catch (PDOException $e) {
            $error_message = "Error deleting inventory: " . $e->getMessage();
        }
    }
    
    // Search and filter
    if (isset($_POST['search'])) {
        $search = trim($_POST['search']);
    }
    
    if (isset($_POST['category_filter'])) {
        $category_filter = $_POST['category_filter'];
    }
    
    if (isset($_POST['stock_filter'])) {
        $stock_filter = $_POST['stock_filter'];
    }
    
    if (isset($_POST['sort_by'])) {
        $sort_by = $_POST['sort_by'];
    }
    
    if (isset($_POST['sort_order'])) {
        $sort_order = $_POST['sort_order'];
    }
}

// Get inventory data from database
try {
    // Build base query
    $base_query = "SELECT i.* FROM inventory i WHERE 1=1";
    $params = [];
    
    // Apply search filter
    if (!empty($search)) {
        $base_query .= " AND (i.cut_type LIKE ? OR i.animal LIKE ?)";
        $params[] = "%$search%";
        $params[] = "%$search%";
    }
    
    // Apply category filter
    if ($category_filter !== 'all') {
        $base_query .= " AND i.animal = ?";
        $params[] = $category_filter;
    }
    
    // Get all inventory items
    $stmt = $pdo->prepare($base_query);
    $stmt->execute($params);
    $inventory_items = $stmt->fetchAll();
    
    // Get meat cuts for pricing
    $cuts_stmt = $pdo->query("SELECT cut_name, animal_type, price_per_kg FROM meat_cuts");
    $meat_cuts = $cuts_stmt->fetchAll();
    
    // Create a lookup array for prices
    $prices_lookup = [];
    foreach ($meat_cuts as $cut) {
        $animal = $cut['animal_type'] == 'pig' ? 'Pork' : 'Beef';
        $prices_lookup[$animal][$cut['cut_name']] = $cut['price_per_kg'];
    }
    
    // Calculate additional fields and status for each item
    foreach ($inventory_items as &$item) {
        // Get price from lookup
        $item['price_per_kg'] = $prices_lookup[$item['animal']][$item['cut_type']] ?? 0;
        
        // Calculate total value
        $item['total_value'] = $item['stock_kg'] * $item['price_per_kg'];
        
        // Determine status
        if ($item['stock_kg'] <= 0) {
            $item['status'] = 'out_of_stock';
        } elseif ($item['stock_kg'] <= 5) {
            $item['status'] = 'critical';
        } elseif ($item['stock_kg'] <= 15) {
            $item['status'] = 'low_stock';
        } else {
            $item['status'] = 'in_stock';
        }
    }
    unset($item); // Break reference
    
    // Apply stock filter
    if ($stock_filter !== 'all') {
        $inventory_items = array_filter($inventory_items, function($item) use ($stock_filter) {
            return $item['status'] === $stock_filter;
        });
        // Re-index array
        $inventory_items = array_values($inventory_items);
    }
    
    // Apply sorting
    usort($inventory_items, function($a, $b) use ($sort_by, $sort_order) {
        $value_a = $a[$sort_by] ?? 0;
        $value_b = $b[$sort_by] ?? 0;
        
        if ($sort_order === 'ASC') {
            return $value_a <=> $value_b;
        } else {
            return $value_b <=> $value_a;
        }
    });
    
    // Calculate statistics
    $total_items = count($inventory_items);
    $total_value = array_sum(array_column($inventory_items, 'total_value'));
    
    // Count by status
    $status_counts = ['in_stock' => 0, 'low_stock' => 0, 'critical' => 0, 'out_of_stock' => 0];
    foreach ($inventory_items as $item) {
        $status_counts[$item['status']]++;
    }
    
    $low_stock_count = $status_counts['low_stock'];
    $critical_count = $status_counts['critical'];
    $out_of_stock_count = $status_counts['out_of_stock'];
    
    // Get unique suppliers from livestock
    $suppliers_stmt = $pdo->query("SELECT DISTINCT supplier FROM livestock WHERE supplier IS NOT NULL AND supplier != ''");
    $suppliers = $suppliers_stmt->fetchAll(PDO::FETCH_COLUMN);
    
} catch (PDOException $e) {
    $error_message = "Database error: " . $e->getMessage();
    $inventory_items = [];
    $meat_cuts = [];
    $suppliers = [];
    $total_items = 0;
    $total_value = 0;
    $low_stock_count = 0;
    $critical_count = 0;
    $out_of_stock_count = 0;
}

// Get recent sales for activity log
try {
    $sales_stmt = $pdo->query("
        SELECT s.*, u.username as cashier 
        FROM sales s 
        LEFT JOIN users u ON s.processed_by = u.id 
        ORDER BY s.created_at DESC 
        LIMIT 5
    ");
    $recent_sales = $sales_stmt->fetchAll();
} catch (PDOException $e) {
    $recent_sales = [];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Inventory - Delfin Meat Shop</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/style.css">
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
        
        /* Inventory specific styles */
        .inventory-card {
            background: white;
            border-radius: 10px;
            padding: 25px;
            box-shadow: 0 5px 15px rgba(128, 0, 32, 0.06);
            transition: transform 0.3s ease;
            height: 100%;
            border-top: 4px solid #800020;
        }
        
        .inventory-card:hover {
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
        
        .stat-icon.inventory { background: #FFF0F5; color: #722F37; }
        .stat-icon.value { background: #FFE4E1; color: #800020; }
        .stat-icon.low-stock { background: #FFF0F5; color: #FFA500; }
        .stat-icon.critical { background: #FFE4E1; color: #FF0000; }
        .stat-icon.out-of-stock { background: #FFE4E1; color: #6c757d; }
        
        /* Status badges */
        .badge-in-stock {
            background: #28a745;
            color: white;
        }
        
        .badge-low-stock {
            background: #ffc107;
            color: #212529;
        }
        
        .badge-critical {
            background: #dc3545;
            color: white;
        }
        
        .badge-out-of-stock {
            background: #6c757d;
            color: white;
        }
        
        .badge-admin {
            background: #800020;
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
        
        /* Action buttons */
        .action-buttons .btn {
            padding: 5px 10px;
            font-size: 0.85rem;
            margin: 2px;
        }
        
        /* Modal styling */
        .modal-header {
            background: #800020;
            color: white;
        }
        
        .modal-footer .btn-admin {
            background: #800020;
            border-color: #800020;
        }
        
        /* Stock level indicators */
        .stock-level {
            height: 10px;
            border-radius: 5px;
            background: #e9ecef;
            overflow: hidden;
            width: 80px;
        }
        
        .stock-level-fill {
            height: 100%;
            border-radius: 5px;
        }
        
        .stock-level-fill.in-stock {
            background: #28a745;
        }
        
        .stock-level-fill.low-stock {
            background: #ffc107;
        }
        
        .stock-level-fill.critical {
            background: #dc3545;
        }
        
        .stock-level-fill.out-of-stock {
            background: #6c757d;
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
        <a href="admin_inventory.php" class="active">
            <i class="bi bi-clipboard-data"></i> Manage Inventory
        </a>
        <a href="admin_users.php">
            <i class="bi bi-people"></i> Manage Users
        </a>
        <a href="admin_reports.php">
            <i class="bi bi-bar-chart"></i> Reports
        </a>
    </div>

    <!-- Top Navbar -->
    <nav class="top-navbar">
        <div class="brand">
            <h4 class="mb-0"><i class="bi bi-clipboard-data me-2"></i>Manage Inventory</h4>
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
                <h1 class="admin-burgundy"><i class="bi bi-clipboard-data"></i> Inventory Management</h1>
                <p class="text-muted">Track and manage your meat shop inventory</p>
            </div>
            <button class="btn btn-admin" data-bs-toggle="modal" data-bs-target="#addInventoryModal">
                <i class="bi bi-plus-circle"></i> Add Inventory Item
            </button>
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
        
        <!-- Inventory Stats -->
        <div class="row mb-4">
            <div class="col-md-3 mb-3">
                <div class="inventory-card">
                    <div class="stat-icon inventory">
                        <i class="bi bi-boxes"></i>
                    </div>
                    <h3 class="admin-burgundy"><?php echo $total_items; ?></h3>
                    <p class="text-muted">Total Items</p>
                </div>
            </div>
            
            <div class="col-md-3 mb-3">
                <div class="inventory-card">
                    <div class="stat-icon value">
                        <span class="peso-sign">₱</span>
                    </div>
                    <h3 class="admin-burgundy"><span class="peso-sign">₱</span><?php echo number_format($total_value, 2); ?></h3>
                    <p class="text-muted">Total Value</p>
                </div>
            </div>
            
            <div class="col-md-3 mb-3">
                <div class="inventory-card">
                    <div class="stat-icon low-stock">
                        <i class="bi bi-exclamation-triangle"></i>
                    </div>
                    <h3 class="admin-burgundy"><?php echo $low_stock_count; ?></h3>
                    <p class="text-muted">Low Stock</p>
                </div>
            </div>
            
            <div class="col-md-3 mb-3">
                <div class="inventory-card">
                    <div class="stat-icon critical">
                        <i class="bi bi-exclamation-diamond"></i>
                    </div>
                    <h3 class="admin-burgundy"><?php echo $critical_count + $out_of_stock_count; ?></h3>
                    <p class="text-muted">Critical/Out of Stock</p>
                </div>
            </div>
        </div>
        
        <!-- Filter Section -->
        <div class="filter-section">
            <form method="POST" class="row g-3">
                <div class="col-md-3">
                    <input type="text" class="form-control" name="search" placeholder="Search cut type..." value="<?php echo htmlspecialchars($search); ?>">
                </div>
                <div class="col-md-2">
                    <select class="form-select" name="category_filter">
                        <option value="all" <?php echo $category_filter === 'all' ? 'selected' : ''; ?>>All Animals</option>
                        <option value="Pork" <?php echo $category_filter === 'Pork' ? 'selected' : ''; ?>>Pork</option>
                        <option value="Beef" <?php echo $category_filter === 'Beef' ? 'selected' : ''; ?>>Beef</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <select class="form-select" name="stock_filter">
                        <option value="all" <?php echo $stock_filter === 'all' ? 'selected' : ''; ?>>All Status</option>
                        <option value="in_stock" <?php echo $stock_filter === 'in_stock' ? 'selected' : ''; ?>>In Stock</option>
                        <option value="low_stock" <?php echo $stock_filter === 'low_stock' ? 'selected' : ''; ?>>Low Stock</option>
                        <option value="critical" <?php echo $stock_filter === 'critical' ? 'selected' : ''; ?>>Critical</option>
                        <option value="out_of_stock" <?php echo $stock_filter === 'out_of_stock' ? 'selected' : ''; ?>>Out of Stock</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <select class="form-select" name="sort_by">
                        <option value="cut_type" <?php echo $sort_by === 'cut_type' ? 'selected' : ''; ?>>Sort by Cut</option>
                        <option value="stock_kg" <?php echo $sort_by === 'stock_kg' ? 'selected' : ''; ?>>Sort by Stock</option>
                        <option value="total_value" <?php echo $sort_by === 'total_value' ? 'selected' : ''; ?>>Sort by Value</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <select class="form-select" name="sort_order">
                        <option value="ASC" <?php echo $sort_order === 'ASC' ? 'selected' : ''; ?>>Ascending</option>
                        <option value="DESC" <?php echo $sort_order === 'DESC' ? 'selected' : ''; ?>>Descending</option>
                    </select>
                </div>
                <div class="col-md-1">
                    <button type="submit" class="btn btn-admin w-100">Filter</button>
                </div>
            </form>
        </div>
        
        <!-- Inventory Table -->
        <div class="inventory-card">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="admin-burgundy mb-0">Inventory List</h5>
                <span class="badge badge-admin"><?php echo count($inventory_items); ?> Items</span>
            </div>
            
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Cut Type</th>
                            <th>Animal</th>
                            <th>Current Stock (kg)</th>
                            <th>Price per kg</th>
                            <th>Total Value</th>
                            <th>Last Updated</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($inventory_items) > 0): ?>
                            <?php 
                            $counter = 1;
                            foreach ($inventory_items as $item): 
                                // Determine stock status badge
                                $status_badge = '';
                                $stock_level_class = '';
                                $stock_percentage = 0;
                                
                                if ($item['status'] === 'in_stock') {
                                    $status_badge = '<span class="badge badge-in-stock">In Stock</span>';
                                    $stock_level_class = 'in-stock';
                                    $stock_percentage = 80;
                                } elseif ($item['status'] === 'low_stock') {
                                    $status_badge = '<span class="badge badge-low-stock">Low Stock</span>';
                                    $stock_level_class = 'low-stock';
                                    $stock_percentage = 40;
                                } elseif ($item['status'] === 'critical') {
                                    $status_badge = '<span class="badge badge-critical">Critical</span>';
                                    $stock_level_class = 'critical';
                                    $stock_percentage = 15;
                                } else {
                                    $status_badge = '<span class="badge badge-out-of-stock">Out of Stock</span>';
                                    $stock_level_class = 'out-of-stock';
                                    $stock_percentage = 0;
                                }
                                
                                // Format date
                                $updated_date = date('M j, Y', strtotime($item['updated_at']));
                                $updated_time = date('h:i A', strtotime($item['updated_at']));
                            ?>
                            <tr>
                                <td><?php echo $counter++; ?></td>
                                <td><strong><?php echo htmlspecialchars($item['cut_type']); ?></strong></td>
                                <td><?php echo htmlspecialchars($item['animal']); ?></td>
                                <td>
                                    <div class="d-flex align-items-center">
                                        <div class="me-2"><?php echo number_format($item['stock_kg'], 2); ?> kg</div>
                                        <div class="stock-level">
                                            <div class="stock-level-fill <?php echo $stock_level_class; ?>" style="width: <?php echo $stock_percentage; ?>%;"></div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <?php if (!empty($item['price_per_kg'])): ?>
                                        <span class="peso-sign">₱</span><?php echo number_format($item['price_per_kg'], 2); ?>
                                    <?php else: ?>
                                        <span class="text-muted">Not set</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($item['total_value'])): ?>
                                        <span class="peso-sign">₱</span><?php echo number_format($item['total_value'], 2); ?>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <small><?php echo $updated_date; ?></small><br>
                                    <small class="text-muted"><?php echo $updated_time; ?></small>
                                </td>
                                <td><?php echo $status_badge; ?></td>
                                <td>
                                    <div class="action-buttons">
                                        <button class="btn btn-sm btn-outline-admin" 
                                                data-bs-toggle="modal" 
                                                data-bs-target="#editInventoryModal"
                                                data-id="<?php echo $item['id']; ?>"
                                                data-cut="<?php echo htmlspecialchars($item['cut_type']); ?>"
                                                data-animal="<?php echo htmlspecialchars($item['animal']); ?>"
                                                data-stock="<?php echo $item['stock_kg']; ?>">
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                        <button class="btn btn-sm btn-danger" 
                                                data-bs-toggle="modal" 
                                                data-bs-target="#deleteInventoryModal"
                                                data-id="<?php echo $item['id']; ?>"
                                                data-cut="<?php echo htmlspecialchars($item['cut_type']); ?>">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="9" class="text-center py-4">
                                    <i class="bi bi-inbox display-4 text-muted"></i>
                                    <p class="mt-2">No inventory items found</p>
                                    <a href="#" class="btn btn-admin" data-bs-toggle="modal" data-bs-target="#addInventoryModal">
                                        <i class="bi bi-plus-circle"></i> Add Inventory Item
                                    </a>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        
        <!-- Recent Activity -->
        <div class="row mt-4">
            <div class="col-md-6">
                <div class="inventory-card">
                    <h5 class="admin-burgundy mb-3"><i class="bi bi-clock-history"></i> Recent Sales Activity</h5>
                    <div class="list-group list-group-flush">
                        <?php if (count($recent_sales) > 0): ?>
                            <?php foreach ($recent_sales as $sale): 
                                $sale_date = date('M j, Y h:i A', strtotime($sale['created_at']));
                            ?>
                            <div class="list-group-item d-flex justify-content-between align-items-center">
                                <div>
                                    <small class="text-muted"><?php echo $sale_date; ?></small><br>
                                    <strong>Sale #<?php echo $sale['id']; ?></strong> - <span class="peso-sign">₱</span><?php echo number_format($sale['total_amount'], 2); ?>
                                    <div class="text-muted small">Cashier: <?php echo htmlspecialchars($sale['cashier'] ?? 'Unknown'); ?></div>
                                </div>
                                <span class="badge bg-success">Paid</span>
                            </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="text-center py-3">
                                <i class="bi bi-cart-x display-4 text-muted"></i>
                                <p class="mt-2">No recent sales</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <div class="col-md-6">
                <div class="inventory-card">
                    <h5 class="admin-burgundy mb-3"><i class="bi bi-info-circle"></i> Stock Status Legend</h5>
                    <div class="row">
                        <div class="col-12 mb-3">
                            <div class="d-flex align-items-center mb-2">
                                <div class="stock-level me-2" style="width: 30px;">
                                    <div class="stock-level-fill in-stock" style="width: 80%;"></div>
                                </div>
                                <div class="flex-grow-1">
                                    <span class="badge badge-in-stock">In Stock</span>
                                    <small class="text-muted"> - Stock above 15kg</small>
                                </div>
                            </div>
                            <div class="d-flex align-items-center mb-2">
                                <div class="stock-level me-2" style="width: 30px;">
                                    <div class="stock-level-fill low-stock" style="width: 40%;"></div>
                                </div>
                                <div class="flex-grow-1">
                                    <span class="badge badge-low-stock">Low Stock</span>
                                    <small class="text-muted"> - Stock between 5kg and 15kg</small>
                                </div>
                            </div>
                            <div class="d-flex align-items-center mb-2">
                                <div class="stock-level me-2" style="width: 30px;">
                                    <div class="stock-level-fill critical" style="width: 15%;"></div>
                                </div>
                                <div class="flex-grow-1">
                                    <span class="badge badge-critical">Critical</span>
                                    <small class="text-muted"> - Stock between 0kg and 5kg</small>
                                </div>
                            </div>
                            <div class="d-flex align-items-center mb-2">
                                <div class="stock-level me-2" style="width: 30px; background: #6c757d;"></div>
                                <div class="flex-grow-1">
                                    <span class="badge badge-out-of-stock">Out of Stock</span>
                                    <small class="text-muted"> - No stock available</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Add Inventory Modal -->
    <div class="modal fade" id="addInventoryModal" tabindex="-1" aria-labelledby="addInventoryModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="addInventoryModalLabel"><i class="bi bi-plus-circle"></i> Add New Inventory Item</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-md-12 mb-3">
                                <label for="animal" class="form-label">Animal Type</label>
                                <select class="form-select" id="animal" name="animal" required>
                                    <option value="" selected disabled>Select animal type</option>
                                    <option value="Pork">Pork</option>
                                    <option value="Beef">Beef</option>
                                </select>
                            </div>
                            <div class="col-md-12 mb-3">
                                <label for="cut_type" class="form-label">Cut Type</label>
                                <input type="text" class="form-control" id="cut_type" name="cut_type" required 
                                       placeholder="Enter cut type (e.g., Pork Belly, Beef Rib)">
                            </div>
                            <div class="col-md-12 mb-3">
                                <label for="stock_kg" class="form-label">Stock Quantity (kg)</label>
                                <input type="number" class="form-control" id="stock_kg" name="stock_kg" 
                                       min="0.01" step="0.01" required placeholder="0.00">
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="add_inventory" class="btn btn-admin">Add Inventory Item</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Edit Inventory Modal -->
    <div class="modal fade" id="editInventoryModal" tabindex="-1" aria-labelledby="editInventoryModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="editInventoryModalLabel"><i class="bi bi-pencil"></i> Update Inventory Item</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" id="edit_inventory_id" name="inventory_id">
                        <div class="mb-3">
                            <label for="edit_cut_type" class="form-label">Cut Type</label>
                            <input type="text" class="form-control" id="edit_cut_type" readonly>
                        </div>
                        <div class="mb-3">
                            <label for="edit_animal" class="form-label">Animal</label>
                            <input type="text" class="form-control" id="edit_animal" readonly>
                        </div>
                        <div class="mb-3">
                            <label for="update_stock_kg" class="form-label">Stock Quantity (kg)</label>
                            <input type="number" class="form-control" id="update_stock_kg" name="update_stock_kg" min="0" step="0.01" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="update_inventory" class="btn btn-admin">Update Inventory</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Delete Inventory Modal -->
    <div class="modal fade" id="deleteInventoryModal" tabindex="-1" aria-labelledby="deleteInventoryModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="deleteInventoryModalLabel"><i class="bi bi-trash"></i> Delete Inventory Item</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" id="delete_inventory_id" name="inventory_id">
                        <p>Are you sure you want to delete the inventory item for <strong id="delete_cut_type"></strong>?</p>
                        <p class="text-danger"><i class="bi bi-exclamation-triangle"></i> This action cannot be undone.</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="delete_inventory" class="btn btn-danger">Delete Inventory Item</button>
                    </div>
                </form>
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
        
        // Populate edit modal with data
        const editInventoryModal = document.getElementById('editInventoryModal');
        if (editInventoryModal) {
            editInventoryModal.addEventListener('show.bs.modal', function(event) {
                const button = event.relatedTarget;
                const inventoryId = button.getAttribute('data-id');
                const cutType = button.getAttribute('data-cut');
                const animal = button.getAttribute('data-animal');
                const stock = button.getAttribute('data-stock');
                
                document.getElementById('edit_inventory_id').value = inventoryId;
                document.getElementById('edit_cut_type').value = cutType;
                document.getElementById('edit_animal').value = animal;
                document.getElementById('update_stock_kg').value = stock;
            });
        }
        
        // Populate delete modal with data
        const deleteInventoryModal = document.getElementById('deleteInventoryModal');
        if (deleteInventoryModal) {
            deleteInventoryModal.addEventListener('show.bs.modal', function(event) {
                const button = event.relatedTarget;
                const inventoryId = button.getAttribute('data-id');
                const cutType = button.getAttribute('data-cut');
                
                document.getElementById('delete_inventory_id').value = inventoryId;
                document.getElementById('delete_cut_type').textContent = cutType;
            });
        }
    </script>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>