<?php
session_start();
require_once '../includes/db_connect.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

$username = $_SESSION['username'];

// Handle add product
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_product'])) {
    $cut_name = trim($_POST['cut_name']);
    $animal_type = $_POST['animal_type'];
    $price_per_kg = floatval($_POST['price_per_kg']);
    $description = trim($_POST['description'] ?? '');
    
    try {
        // Check if product already exists
        $check_stmt = $pdo->prepare("SELECT id FROM meat_cuts WHERE cut_name = ? AND animal_type = ?");
        $check_stmt->execute([$cut_name, $animal_type]);
        
        if ($check_stmt->rowCount() > 0) {
            $_SESSION['product_message'] = [
                'type' => 'warning',
                'text' => 'Product already exists!'
            ];
        } else {
            // Handle image upload
            $image_filename = '';
            if (isset($_FILES['product_image']) && $_FILES['product_image']['error'] === UPLOAD_ERR_OK) {
                $upload_dir = '../assets/img/';
                $file_extension = strtolower(pathinfo($_FILES['product_image']['name'], PATHINFO_EXTENSION));
                $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];
                
                if (in_array($file_extension, $allowed_extensions)) {
                    $image_filename = uniqid('meat_') . '.' . $file_extension;
                    $upload_path = $upload_dir . $image_filename;
                    
                    if (move_uploaded_file($_FILES['product_image']['tmp_name'], $upload_path)) {
                        // Image uploaded successfully
                    } else {
                        $image_filename = '';
                    }
                }
            }
            
            // Insert new product
            $stmt = $pdo->prepare("INSERT INTO meat_cuts (cut_name, animal_type, price_per_kg, image_filename, description) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$cut_name, $animal_type, $price_per_kg, $image_filename, $description]);
            
            $_SESSION['product_message'] = [
                'type' => 'success',
                'text' => 'Product added successfully!'
            ];
        }
        
        header("Location: admin_products.php");
        exit();
        
    } catch (Exception $e) {
        $_SESSION['product_message'] = [
            'type' => 'danger',
            'text' => 'Error adding product: ' . $e->getMessage()
        ];
        header("Location: admin_products.php");
        exit();
    }
}

// Handle update product
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_product'])) {
    $product_id = intval($_POST['product_id']);
    $cut_name = trim($_POST['cut_name']);
    $animal_type = $_POST['animal_type'];
    $price_per_kg = floatval($_POST['price_per_kg']);
    $description = trim($_POST['description'] ?? '');
    
    try {
        // Get old price for logging
        $old_price_stmt = $pdo->prepare("SELECT price_per_kg FROM meat_cuts WHERE id = ?");
        $old_price_stmt->execute([$product_id]);
        $old_price_result = $old_price_stmt->fetch();
        $old_price = $old_price_result['price_per_kg'] ?? 0;
        
        // Handle image upload
        $image_filename = $_POST['current_image'] ?? '';
        if (isset($_FILES['product_image']) && $_FILES['product_image']['error'] === UPLOAD_ERR_OK) {
            $upload_dir = '../assets/img/';
            $file_extension = strtolower(pathinfo($_FILES['product_image']['name'], PATHINFO_EXTENSION));
            $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];
            
            if (in_array($file_extension, $allowed_extensions)) {
                // Delete old image if exists
                if (!empty($image_filename) && file_exists($upload_dir . $image_filename)) {
                    unlink($upload_dir . $image_filename);
                }
                
                $image_filename = uniqid('meat_') . '.' . $file_extension;
                $upload_path = $upload_dir . $image_filename;
                
                if (move_uploaded_file($_FILES['product_image']['tmp_name'], $upload_path)) {
                    // Image uploaded successfully
                } else {
                    $image_filename = $_POST['current_image'] ?? '';
                }
            }
        }
        
        // Update product
        $stmt = $pdo->prepare("UPDATE meat_cuts SET cut_name = ?, animal_type = ?, price_per_kg = ?, image_filename = ?, description = ? WHERE id = ?");
        $stmt->execute([$cut_name, $animal_type, $price_per_kg, $image_filename, $description, $product_id]);
        
        // Log price change if price changed
        if ($old_price != $price_per_kg) {
            $log_stmt = $pdo->prepare("INSERT INTO price_change_log (cut_id, old_price, new_price, changed_by) VALUES (?, ?, ?, ?)");
            $log_stmt->execute([$product_id, $old_price, $price_per_kg, $_SESSION['user_id']]);
        }
        
        $_SESSION['product_message'] = [
            'type' => 'success',
            'text' => 'Product updated successfully!'
        ];
        
        header("Location: admin_products.php");
        exit();
        
    } catch (Exception $e) {
        $_SESSION['product_message'] = [
            'type' => 'danger',
            'text' => 'Error updating product: ' . $e->getMessage()
        ];
        header("Location: admin_products.php");
        exit();
    }
}

// Handle delete product
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_product'])) {
    $product_id = intval($_POST['product_id']);
    
    try {
        // Get image filename before deleting
        $image_stmt = $pdo->prepare("SELECT image_filename FROM meat_cuts WHERE id = ?");
        $image_stmt->execute([$product_id]);
        $image_result = $image_stmt->fetch();
        $image_filename = $image_result['image_filename'] ?? '';
        
        // Check if product is in inventory
        $check_inventory = $pdo->prepare("SELECT COUNT(*) as count FROM inventory WHERE cut_type IN (SELECT cut_name FROM meat_cuts WHERE id = ?)");
        $check_inventory->execute([$product_id]);
        $inventory_result = $check_inventory->fetch();
        
        if ($inventory_result['count'] > 0) {
            $_SESSION['product_message'] = [
                'type' => 'warning',
                'text' => 'Cannot delete product. It exists in inventory. Remove from inventory first.'
            ];
        } else {
            // Delete product
            $stmt = $pdo->prepare("DELETE FROM meat_cuts WHERE id = ?");
            $stmt->execute([$product_id]);
            
            // Delete associated image file
            if (!empty($image_filename)) {
                $upload_dir = '../assets/img/';
                if (file_exists($upload_dir . $image_filename)) {
                    unlink($upload_dir . $image_filename);
                }
            }
            
            $_SESSION['product_message'] = [
                'type' => 'success',
                'text' => 'Product deleted successfully!'
            ];
        }
        
        header("Location: admin_products.php");
        exit();
        
    } catch (Exception $e) {
        $_SESSION['product_message'] = [
            'type' => 'danger',
            'text' => 'Error deleting product: ' . $e->getMessage()
        ];
        header("Location: admin_products.php");
        exit();
    }
}

// Get all products with pagination
$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
$limit = 10;
$offset = ($page - 1) * $limit;
$search = isset($_GET['search']) ? $_GET['search'] : '';
$animal_filter = isset($_GET['animal_filter']) ? $_GET['animal_filter'] : '';

// Build query
$query = "SELECT * FROM meat_cuts WHERE 1=1";
$count_query = "SELECT COUNT(*) as total FROM meat_cuts WHERE 1=1";
$params = [];

if (!empty($search)) {
    $query .= " AND (cut_name LIKE ? OR description LIKE ?)";
    $count_query .= " AND (cut_name LIKE ? OR description LIKE ?)";
    $search_term = "%$search%";
    $params[] = $search_term;
    $params[] = $search_term;
}

if (!empty($animal_filter)) {
    $query .= " AND animal_type = ?";
    $count_query .= " AND animal_type = ?";
    $params[] = $animal_filter;
}

$query .= " ORDER BY animal_type, cut_name LIMIT ? OFFSET ?";
$count_params = $params;

$params[] = $limit;
$params[] = $offset;

// Get total count
$count_stmt = $pdo->prepare($count_query);
$count_stmt->execute($count_params);
$count_result = $count_stmt->fetch();
$total_products = $count_result['total'];
$total_pages = ceil($total_products / $limit);

// Get products
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$products = $stmt->fetchAll();

// Get price change logs for the last 30 days
$logs_query = "
    SELECT pcl.*, mc.cut_name, u.username as changed_by_name 
    FROM price_change_log pcl
    JOIN meat_cuts mc ON pcl.cut_id = mc.id
    LEFT JOIN users u ON pcl.changed_by = u.id
    WHERE pcl.changed_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    ORDER BY pcl.changed_at DESC
    LIMIT 10
";
$logs_result = $pdo->query($logs_query);
$price_logs = $logs_result->fetchAll();

// Get product statistics
$stats_query = "
    SELECT 
        COUNT(*) as total_products,
        SUM(CASE WHEN animal_type = 'pig' THEN 1 ELSE 0 END) as pork_products,
        SUM(CASE WHEN animal_type = 'cow' THEN 1 ELSE 0 END) as beef_products,
        AVG(price_per_kg) as avg_price
    FROM meat_cuts
";
$stats_result = $pdo->query($stats_query)->fetch();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Products - Delfin Meat Shop</title>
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
        
        /* Dashboard cards */
        .dashboard-card {
            background: white;
            border-radius: 10px;
            padding: 25px;
            box-shadow: 0 5px 15px rgba(128, 0, 32, 0.06);
            transition: transform 0.3s ease;
            height: 100%;
            border-top: 4px solid #800020;
        }
        
        .dashboard-card:hover {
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
        
        .stat-icon.products { background: #FFE4E1; color: #800020; }
        .stat-icon.pork { background: #FFF0F5; color: #722F37; }
        .stat-icon.beef { background: #FFE4E1; color: #8B0000; }
        .stat-icon.avgprice { background: #FFF0F5; color: #A52A2A; }
        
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
        
        /* Badge colors */
        .badge-admin {
            background: #800020;
            color: white;
        }
        
        .badge-pork {
            background: #FFB6C1;
            color: #800020;
        }
        
        .badge-beef {
            background: #722F37;
            color: white;
        }
        
        /* Table styling */
        .table-admin {
            background: white;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 5px 15px rgba(128, 0, 32, 0.06);
        }
        
        .table-admin thead {
            background: linear-gradient(135deg, #800020 0%, #722F37 100%);
            color: white;
        }
        
        .table-admin th {
            border: none;
            font-weight: 500;
            padding: 15px 20px;
        }
        
        .table-admin td {
            padding: 15px 20px;
            vertical-align: middle;
            border-color: #FFE4E1;
        }
        
        .table-admin tbody tr:hover {
            background-color: #FFF8F8;
        }
        
        /* Product image */
        .product-image {
            width: 60px;
            height: 60px;
            border-radius: 8px;
            object-fit: cover;
            border: 2px solid #FFE4E1;
        }
        
        /* Search and filter */
        .search-filter {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 5px 15px rgba(128, 0, 32, 0.06);
            margin-bottom: 20px;
        }
        
        /* Modal styling */
        .product-modal .modal-content {
            border: none;
            border-radius: 10px;
            box-shadow: 0 10px 30px rgba(128, 0, 32, 0.2);
        }
        
        .product-modal .modal-header {
            background: linear-gradient(135deg, #800020 0%, #722F37 100%);
            color: white;
            border-radius: 10px 10px 0 0;
            border: none;
        }
        
        .product-modal .modal-body {
            padding: 30px;
        }
        
        /* Image preview */
        .image-preview {
            width: 150px;
            height: 150px;
            border: 2px dashed #800020;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            margin: 0 auto 20px;
            background: #FFF8F8;
        }
        
        .image-preview img {
            max-width: 100%;
            max-height: 100%;
            object-fit: cover;
        }
        
        /* Price change styling */
        .price-up {
            color: #28a745;
            font-weight: bold;
        }
        
        .price-down {
            color: #dc3545;
            font-weight: bold;
        }
        
        /* Pagination */
        .pagination-admin .page-item.active .page-link {
            background-color: #800020;
            border-color: #800020;
            color: white;
        }
        
        .pagination-admin .page-link {
            color: #800020;
        }
        
        .pagination-admin .page-link:hover {
            background-color: #FFF8F8;
            color: #5A0017;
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
                background: linear-gradient(180deg, #800020 0%, #722F37 100%);
            }
            
            .sidebar.active {
                transform: translateX(0);
            }
            
            .table-admin {
                font-size: 0.9rem;
            }
            
            .table-admin th,
            .table-admin td {
                padding: 10px 15px;
            }
            
            .product-image {
                width: 50px;
                height: 50px;
            }
        }
        
        @media (max-width: 768px) {
            .search-filter .row > div {
                margin-bottom: 10px;
            }
            
            .dashboard-card {
                padding: 15px;
            }
            
            .stat-icon {
                width: 50px;
                height: 50px;
                font-size: 1.5rem;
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
            
            .dashboard-card, .table-admin {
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
            <i class="bi bi-shield-check"></i> Admin
        </div>
        
        <a href="admin_dashboard.php">
            <i class="bi bi-speedometer2"></i> Dashboard
        </a>
        <a href="admin_products.php" class="active">
            <i class="bi bi-box-seam"></i> Manage Products
        </a>
        <a href="admin_inventory.php">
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
            <h4 class="mb-0"><i class="bi bi-box-seam me-2"></i>Manage Products</h4>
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
            <a href="../logout.php" class="btn btn-sm btn-danger">
                <i class="bi bi-box-arrow-right"></i> Logout
            </a>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="main-content">
        <?php if (isset($_SESSION['product_message'])): ?>
            <div class="alert alert-<?php echo $_SESSION['product_message']['type']; ?> alert-dismissible fade show" role="alert">
                <?php echo $_SESSION['product_message']['text']; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
            <?php unset($_SESSION['product_message']); ?>
        <?php endif; ?>

        <!-- Product Statistics -->
        <div class="row mb-4">
            <div class="col-md-3 mb-3">
                <div class="dashboard-card">
                    <div class="stat-icon products">
                        <i class="bi bi-box-seam"></i>
                    </div>
                    <h3 class="admin-burgundy"><?php echo $stats_result['total_products'] ?? 0; ?></h3>
                    <p class="text-muted">Total Products</p>
                    <small>All meat cuts</small>
                </div>
            </div>
            
            <div class="col-md-3 mb-3">
                <div class="dashboard-card">
                    <div class="stat-icon pork">
                        <i class="bi bi-droplet"></i>
                    </div>
                    <h3 class="admin-burgundy"><?php echo $stats_result['pork_products'] ?? 0; ?></h3>
                    <p class="text-muted">Pork Cuts</p>
                    <small>Pig meat products</small>
                </div>
            </div>
            
            <div class="col-md-3 mb-3">
                <div class="dashboard-card">
                    <div class="stat-icon beef">
                        <i class="bi bi-droplet-fill"></i>
                    </div>
                    <h3 class="admin-burgundy"><?php echo $stats_result['beef_products'] ?? 0; ?></h3>
                    <p class="text-muted">Beef Cuts</p>
                    <small>Cow meat products</small>
                </div>
            </div>
            
            <div class="col-md-3 mb-3">
                <div class="dashboard-card">
                    <div class="stat-icon avgprice">
                        <span style="font-size: 2rem;">₱</span>
                    </div>
                    <h3 class="admin-burgundy">₱<?php echo number_format($stats_result['avg_price'] ?? 0, 2); ?></h3>
                    <p class="text-muted">Avg Price/kg</p>
                    <small>Average product price</small>
                </div>
            </div>
        </div>

        <!-- Search and Filter -->
        <div class="search-filter">
            <div class="row">
                <div class="col-md-4 mb-2">
                    <form method="GET" class="d-flex">
                        <input type="text" name="search" class="form-control me-2" 
                               placeholder="Search products..." value="<?php echo htmlspecialchars($search); ?>">
                        <button type="submit" class="btn btn-admin">
                            <i class="bi bi-search"></i>
                        </button>
                        <?php if (!empty($search) || !empty($animal_filter)): ?>
                            <a href="admin_products.php" class="btn btn-outline-admin ms-2">
                                <i class="bi bi-x"></i> Clear
                            </a>
                        <?php endif; ?>
                    </form>
                </div>
                
                <div class="col-md-3 mb-2">
                    <form method="GET" class="d-flex">
                        <select name="animal_filter" class="form-select" onchange="this.form.submit()">
                            <option value="">All Animals</option>
                            <option value="pig" <?php echo $animal_filter == 'pig' ? 'selected' : ''; ?>>Pork</option>
                            <option value="cow" <?php echo $animal_filter == 'cow' ? 'selected' : ''; ?>>Beef</option>
                        </select>
                        <?php if (!empty($search)): ?>
                            <input type="hidden" name="search" value="<?php echo htmlspecialchars($search); ?>">
                        <?php endif; ?>
                    </form>
                </div>
                
                <div class="col-md-5 text-end">
                    <button type="button" class="btn btn-admin" data-bs-toggle="modal" data-bs-target="#addProductModal">
                        <i class="bi bi-plus-circle"></i> Add New Product
                    </button>
                    <button type="button" class="btn btn-outline-admin ms-2" onclick="printProductList()">
                        <i class="bi bi-printer"></i> Print List
                    </button>
                </div>
            </div>
        </div>

        <!-- Products Table -->
        <div class="dashboard-card">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="admin-burgundy mb-0">
                    <i class="bi bi-list-check"></i> 
                    <?php if (!empty($search)): ?>
                        Search Results for "<?php echo htmlspecialchars($search); ?>"
                    <?php elseif (!empty($animal_filter)): ?>
                        <?php echo $animal_filter == 'pig' ? 'Pork' : 'Beef'; ?> Products
                    <?php else: ?>
                        All Products
                    <?php endif; ?>
                </h5>
                <span class="badge bg-secondary"><?php echo $total_products; ?> products</span>
            </div>
            
            <?php if (count($products) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-admin">
                        <thead>
                            <tr>
                                <th>Image</th>
                                <th>Product Name</th>
                                <th>Animal Type</th>
                                <th>Price/kg</th>
                                <th>Description</th>
                                <th>Created</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($products as $product): 
                                $animal_display = $product['animal_type'] == 'pig' ? 'Pork' : 'Beef';
                                $badge_class = $product['animal_type'] == 'pig' ? 'badge-pork' : 'badge-beef';
                                $image_src = !empty($product['image_filename']) ? 
                                    '../assets/img/' . htmlspecialchars($product['image_filename']) : 
                                    'https://via.placeholder.com/60x60/' . ($product['animal_type'] == 'pig' ? 'FFB6C1' : '722F37') . '/ffffff?text=' . urlencode(substr($product['cut_name'], 0, 2));
                            ?>
                            <tr>
                                <td>
                                    <img src="<?php echo $image_src; ?>" 
                                         alt="<?php echo htmlspecialchars($product['cut_name']); ?>" 
                                         class="product-image"
                                         onerror="this.src='https://via.placeholder.com/60x60/<?php echo $product['animal_type'] == 'pig' ? 'FFB6C1' : '722F37'; ?>/ffffff?text=<?php echo urlencode(substr($product['cut_name'], 0, 2)); ?>'">
                                </td>
                                <td>
                                    <strong><?php echo htmlspecialchars($product['cut_name']); ?></strong>
                                </td>
                                <td>
                                    <span class="badge <?php echo $badge_class; ?>">
                                        <?php echo $animal_display; ?>
                                    </span>
                                </td>
                                <td>
                                    <strong class="admin-burgundy">₱<?php echo number_format($product['price_per_kg'], 2); ?></strong>
                                </td>
                                <td>
                                    <small class="text-muted">
                                        <?php echo !empty($product['description']) ? 
                                            htmlspecialchars(substr($product['description'], 0, 50)) . (strlen($product['description']) > 50 ? '...' : '') : 
                                            '<span class="text-muted">No description</span>'; ?>
                                    </small>
                                </td>
                                <td>
                                    <?php echo date('M j, Y', strtotime($product['created_at'])); ?>
                                </td>
                                <td>
                                    <button type="button" class="btn btn-sm btn-outline-admin" 
                                            data-bs-toggle="modal" 
                                            data-bs-target="#editProductModal"
                                            onclick="loadProductForEdit(<?php echo htmlspecialchars(json_encode($product)); ?>)">
                                        <i class="bi bi-pencil"></i> Edit
                                    </button>
                                    <button type="button" class="btn btn-sm btn-danger" 
                                            data-bs-toggle="modal" 
                                            data-bs-target="#deleteProductModal"
                                            onclick="setProductForDelete(<?php echo $product['id']; ?>, '<?php echo htmlspecialchars($product['cut_name']); ?>')">
                                        <i class="bi bi-trash"></i> Delete
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                <nav class="mt-4">
                    <ul class="pagination pagination-admin justify-content-center">
                        <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                            <a class="page-link" href="?page=<?php echo $page - 1; ?><?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?><?php echo !empty($animal_filter) ? '&animal_filter=' . urlencode($animal_filter) : ''; ?>">
                                Previous
                            </a>
                        </li>
                        
                        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                            <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $i; ?><?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?><?php echo !empty($animal_filter) ? '&animal_filter=' . urlencode($animal_filter) : ''; ?>">
                                    <?php echo $i; ?>
                                </a>
                            </li>
                        <?php endfor; ?>
                        
                        <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                            <a class="page-link" href="?page=<?php echo $page + 1; ?><?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?><?php echo !empty($animal_filter) ? '&animal_filter=' . urlencode($animal_filter) : ''; ?>">
                                Next
                            </a>
                        </li>
                    </ul>
                </nav>
                <?php endif; ?>
                
            <?php else: ?>
                <div class="text-center py-5">
                    <i class="bi bi-box display-4 text-muted"></i>
                    <h5 class="mt-3 text-muted">
                        <?php if (!empty($search)): ?>
                            No products found for your search
                        <?php elseif (!empty($animal_filter)): ?>
                            No <?php echo $animal_filter == 'pig' ? 'pork' : 'beef'; ?> products found
                        <?php else: ?>
                            No products found
                        <?php endif; ?>
                    </h5>
                    <p class="text-muted">
                        <?php if (!empty($search) || !empty($animal_filter)): ?>
                            Try a different search or filter
                        <?php else: ?>
                            Start by adding your first product
                        <?php endif; ?>
                    </p>
                    <?php if (empty($search) && empty($animal_filter)): ?>
                        <button type="button" class="btn btn-admin" data-bs-toggle="modal" data-bs-target="#addProductModal">
                            <i class="bi bi-plus-circle"></i> Add First Product
                        </button>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Price Change History -->
        <?php if (!empty($price_logs)): ?>
        <div class="dashboard-card mt-4">
            <h5 class="admin-burgundy mb-3"><i class="bi bi-clock-history"></i> Recent Price Changes (Last 30 Days)</h5>
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Product</th>
                            <th>Old Price</th>
                            <th>New Price</th>
                            <th>Change</th>
                            <th>Changed By</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($price_logs as $log): 
                            $change = $log['new_price'] - $log['old_price'];
                            $change_percent = $log['old_price'] > 0 ? ($change / $log['old_price'] * 100) : 0;
                        ?>
                        <tr>
                            <td><?php echo date('M j, Y h:i A', strtotime($log['changed_at'])); ?></td>
                            <td><?php echo htmlspecialchars($log['cut_name']); ?></td>
                            <td>₱<?php echo number_format($log['old_price'], 2); ?></td>
                            <td><strong class="admin-burgundy">₱<?php echo number_format($log['new_price'], 2); ?></strong></td>
                            <td>
                                <?php if ($change > 0): ?>
                                    <span class="price-up">
                                        <i class="bi bi-arrow-up"></i> 
                                        +₱<?php echo number_format($change, 2); ?> 
                                        (<?php echo number_format($change_percent, 1); ?>%)
                                    </span>
                                <?php elseif ($change < 0): ?>
                                    <span class="price-down">
                                        <i class="bi bi-arrow-down"></i> 
                                        ₱<?php echo number_format(abs($change), 2); ?> 
                                        (<?php echo number_format(abs($change_percent), 1); ?>%)
                                    </span>
                                <?php else: ?>
                                    <span class="text-muted">No change</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars($log['changed_by_name'] ?? 'System'); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Add Product Modal -->
    <div class="modal fade product-modal" id="addProductModal" tabindex="-1" aria-labelledby="addProductModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="addProductModalLabel">
                        <i class="bi bi-plus-circle"></i> Add New Product
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST" enctype="multipart/form-data">
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Product Name *</label>
                                    <input type="text" name="cut_name" class="form-control" required 
                                           placeholder="e.g., Pork Belly, Beef Brisket">
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label">Animal Type *</label>
                                    <select name="animal_type" class="form-select" required>
                                        <option value="">Select animal type</option>
                                        <option value="pig">Pork</option>
                                        <option value="cow">Beef</option>
                                    </select>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label">Price per Kilogram (₱) *</label>
                                    <div class="input-group">
                                        <span class="input-group-text">₱</span>
                                        <input type="number" name="price_per_kg" class="form-control" 
                                               step="0.01" min="0" required>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Product Image</label>
                                    <div class="image-preview" id="addImagePreview">
                                        <i class="bi bi-image text-muted" style="font-size: 3rem;"></i>
                                    </div>
                                    <input type="file" name="product_image" class="form-control" 
                                           accept="image/*" onchange="previewImage(this, 'addImagePreview')">
                                    <div class="form-text">Upload product image (JPG, PNG, GIF, max 5MB)</div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Description</label>
                            <textarea name="description" class="form-control" rows="3" 
                                      placeholder="Enter product description..."></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="add_product" class="btn btn-success">
                            <i class="bi bi-plus-circle"></i> Add Product
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Product Modal -->
    <div class="modal fade product-modal" id="editProductModal" tabindex="-1" aria-labelledby="editProductModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="editProductModalLabel">
                        <i class="bi bi-pencil"></i> Edit Product
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST" enctype="multipart/form-data">
                    <div class="modal-body">
                        <input type="hidden" name="product_id" id="editProductId">
                        <input type="hidden" name="current_image" id="editCurrentImage">
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Product Name *</label>
                                    <input type="text" name="cut_name" id="editCutName" class="form-control" required>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label">Animal Type *</label>
                                    <select name="animal_type" id="editAnimalType" class="form-select" required>
                                        <option value="pig">Pork</option>
                                        <option value="cow">Beef</option>
                                    </select>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label">Price per Kilogram (₱) *</label>
                                    <div class="input-group">
                                        <span class="input-group-text">₱</span>
                                        <input type="number" name="price_per_kg" id="editPricePerKg" 
                                               class="form-control" step="0.01" min="0" required>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Product Image</label>
                                    <div class="image-preview" id="editImagePreview">
                                        <i class="bi bi-image text-muted" style="font-size: 3rem;"></i>
                                    </div>
                                    <input type="file" name="product_image" class="form-control" 
                                           accept="image/*" onchange="previewImage(this, 'editImagePreview')">
                                    <div class="form-text">Upload new image to replace current one</div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Description</label>
                            <textarea name="description" id="editDescription" class="form-control" rows="3"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="update_product" class="btn btn-warning">
                            <i class="bi bi-check-circle"></i> Update Product
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Delete Product Modal -->
    <div class="modal fade product-modal" id="deleteProductModal" tabindex="-1" aria-labelledby="deleteProductModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="deleteProductModalLabel">
                        <i class="bi bi-exclamation-triangle"></i> Confirm Deletion
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST">
                    <input type="hidden" name="product_id" id="deleteProductId">
                    <div class="modal-body">
                        <div class="text-center mb-4">
                            <i class="bi bi-trash display-4 text-danger"></i>
                        </div>
                        <h5 class="text-center mb-3">Are you sure you want to delete this product?</h5>
                        <p class="text-center">Product: <strong id="deleteProductName"></strong></p>
                        <div class="alert alert-danger">
                            <i class="bi bi-exclamation-triangle"></i> 
                            <strong>Warning:</strong> This action cannot be undone. All product data will be permanently deleted.
                        </div>
                        <div class="alert alert-info">
                            <i class="bi bi-info-circle"></i> 
                            Note: If this product exists in inventory, it cannot be deleted until removed from inventory first.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="delete_product" class="btn btn-danger">
                            <i class="bi bi-trash"></i> Delete Product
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
        
        // Image preview function
        function previewImage(input, previewId) {
            const preview = document.getElementById(previewId);
            const file = input.files[0];
            const reader = new FileReader();
            
            reader.onload = function(e) {
                preview.innerHTML = `<img src="${e.target.result}" alt="Preview">`;
            };
            
            if (file) {
                reader.readAsDataURL(file);
            } else {
                preview.innerHTML = '<i class="bi bi-image text-muted" style="font-size: 3rem;"></i>';
            }
        }
        
        // Load product data for editing
        function loadProductForEdit(product) {
            document.getElementById('editProductId').value = product.id;
            document.getElementById('editCutName').value = product.cut_name;
            document.getElementById('editAnimalType').value = product.animal_type;
            document.getElementById('editPricePerKg').value = product.price_per_kg;
            document.getElementById('editDescription').value = product.description || '';
            document.getElementById('editCurrentImage').value = product.image_filename || '';
            
            // Set image preview
            const preview = document.getElementById('editImagePreview');
            if (product.image_filename) {
                const imageUrl = `../assets/img/${product.image_filename}`;
                preview.innerHTML = `<img src="${imageUrl}" alt="${product.cut_name}" onerror="this.onerror=null; this.parentElement.innerHTML='<i class=\'bi bi-image text-muted\' style=\'font-size: 3rem;\'></i>'">`;
            } else {
                preview.innerHTML = '<i class="bi bi-image text-muted" style="font-size: 3rem;"></i>';
            }
        }
        
        // Set product for deletion
        function setProductForDelete(productId, productName) {
            document.getElementById('deleteProductId').value = productId;
            document.getElementById('deleteProductName').textContent = productName;
        }
        
        // Print product list
        function printProductList() {
            const printWindow = window.open('', '_blank');
            const today = new Date().toLocaleDateString('en-PH');
            const productCount = <?php echo $total_products; ?>;
            
            printWindow.document.write(`
                <!DOCTYPE html>
                <html>
                <head>
                    <title>Product List - Delfin Meat Shop</title>
                    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
                    <style>
                        body {
                            padding: 20px;
                            font-family: Arial, sans-serif;
                        }
                        .header {
                            text-align: center;
                            margin-bottom: 30px;
                        }
                        .shop-name {
                            font-size: 24px;
                            font-weight: bold;
                            color: #800020;
                        }
                        .report-title {
                            font-size: 18px;
                            margin: 10px 0;
                        }
                        .product-image {
                            width: 50px;
                            height: 50px;
                            object-fit: cover;
                            border-radius: 5px;
                        }
                        .badge-pork { background-color: #FFB6C1; color: #800020; }
                        .badge-beef { background-color: #722F37; color: white; }
                        @media print {
                            .no-print {
                                display: none !important;
                            }
                            .table th {
                                background-color: #800020 !important;
                                color: white !important;
                                -webkit-print-color-adjust: exact;
                            }
                        }
                    </style>
                </head>
                <body>
                    <div class="header">
                        <div class="shop-name">DELFIN MEAT SHOP</div>
                        <div class="report-title">PRODUCT CATALOG</div>
                        <div>Date: ${today}</div>
                        <div>Total Products: ${productCount}</div>
                    </div>
                    
                    <table class="table table-bordered">
                        <thead style="background-color: #800020; color: white;">
                            <tr>
                                <th>#</th>
                                <th>Product Name</th>
                                <th>Animal Type</th>
                                <th>Price/kg</th>
                                <th>Description</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $counter = 1;
                            foreach ($products as $product): 
                                $animal_display = $product['animal_type'] == 'pig' ? 'Pork' : 'Beef';
                                $badge_class = $product['animal_type'] == 'pig' ? 'badge-pork' : 'badge-beef';
                            ?>
                            <tr>
                                <td>${counter++}</td>
                                <td><?php echo htmlspecialchars($product['cut_name']); ?></td>
                                <td>
                                    <span class="badge ${badge_class}">
                                        ${animal_display}
                                    </span>
                                </td>
                                <td>₱<?php echo number_format($product['price_per_kg'], 2); ?></td>
                                <td><?php echo htmlspecialchars($product['description'] ?? 'No description'); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    
                    <div style="margin-top: 30px; font-size: 12px; color: #666; text-align: center;">
                        Generated by Delfin Meat Shop Admin Panel<br>
                        Report ID: PRD-<?php echo date('YmdHis'); ?>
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
        
        // Auto-focus on first input in modals
        document.addEventListener('DOMContentLoaded', function() {
            const modals = ['addProductModal', 'editProductModal'];
            modals.forEach(modalId => {
                const modal = document.getElementById(modalId);
                if (modal) {
                    modal.addEventListener('shown.bs.modal', function () {
                        const input = this.querySelector('input[type="text"]');
                        if (input) {
                            input.focus();
                        }
                    });
                }
            });
        });
    </script>
</body>
</html>