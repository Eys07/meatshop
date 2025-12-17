<?php
session_start();
require_once __DIR__ . '/../includes/db_connect.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

$username = $_SESSION['username'];
$current_user_id = $_SESSION['user_id'];

// Initialize variables
$search = '';
$role_filter = 'all';
$status_filter = 'all';
$sort_by = 'username';
$sort_order = 'ASC';
$success_message = '';
$error_message = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Add new user
    if (isset($_POST['add_user'])) {
        $new_username = trim($_POST['username']);
        $new_password = $_POST['password'];
        $confirm_password = $_POST['confirm_password'];
        $full_name = trim($_POST['full_name']);
        $role = $_POST['role'];
        $status = $_POST['status'];
        
        // Validation
        if (empty($new_username) || empty($new_password) || empty($full_name)) {
            $error_message = "Please fill in all required fields.";
        } elseif ($new_password !== $confirm_password) {
            $error_message = "Passwords do not match.";
        } elseif (strlen($new_password) < 6) {
            $error_message = "Password must be at least 6 characters long.";
        } else {
            try {
                // Check if username already exists
                $check_stmt = $pdo->prepare("SELECT id FROM users WHERE username = ?");
                $check_stmt->execute([$new_username]);
                if ($check_stmt->fetch()) {
                    $error_message = "Username already exists. Please choose a different username.";
                } else {
                    // Hash password
                    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                    
                    // Insert new user
                    $insert_stmt = $pdo->prepare("INSERT INTO users (username, password, name, role, status) VALUES (?, ?, ?, ?, ?)");
                    $insert_stmt->execute([$new_username, $hashed_password, $full_name, $role, $status]);
                    
                    $success_message = "User added successfully!";
                    
                    // Log the action
                    $log_stmt = $pdo->prepare("INSERT INTO user_activity (user_id, action, details) VALUES (?, ?, ?)");
                    $log_stmt->execute([$current_user_id, 'add_user', "Added user: $new_username ($role)"]);
                }
            } catch (PDOException $e) {
                $error_message = "Error adding user: " . $e->getMessage();
            }
        }
    }
    
    // Update user
    if (isset($_POST['update_user'])) {
        $user_id = intval($_POST['user_id']);
        $full_name = trim($_POST['update_full_name']);
        $role = $_POST['update_role'];
        $status = $_POST['update_status'];
        $password = trim($_POST['update_password']);
        
        try {
            // Check if user exists and is not the current user
            if ($user_id == $current_user_id) {
                $error_message = "You cannot modify your own account from this page.";
            } else {
                if (!empty($password)) {
                    // Update with new password
                    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                    $update_stmt = $pdo->prepare("UPDATE users SET name = ?, role = ?, status = ?, password = ?, updated_at = NOW() WHERE id = ?");
                    $update_stmt->execute([$full_name, $role, $status, $hashed_password, $user_id]);
                    $success_message = "User updated successfully (password changed)!";
                } else {
                    // Update without changing password
                    $update_stmt = $pdo->prepare("UPDATE users SET name = ?, role = ?, status = ?, updated_at = NOW() WHERE id = ?");
                    $update_stmt->execute([$full_name, $role, $status, $user_id]);
                    $success_message = "User updated successfully!";
                }
                
                // Log the action
                $log_stmt = $pdo->prepare("INSERT INTO user_activity (user_id, action, details) VALUES (?, ?, ?)");
                $log_stmt->execute([$current_user_id, 'update_user', "Updated user ID: $user_id"]);
            }
        } catch (PDOException $e) {
            $error_message = "Error updating user: " . $e->getMessage();
        }
    }
    
    // Delete user
    if (isset($_POST['delete_user'])) {
        $user_id = intval($_POST['user_id']);
        
        try {
            // Prevent deleting own account
            if ($user_id == $current_user_id) {
                $error_message = "You cannot delete your own account.";
            } else {
                // Check if user has any records (optional - you might want to keep user records for audit)
                $delete_stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
                $delete_stmt->execute([$user_id]);
                
                if ($delete_stmt->rowCount() > 0) {
                    $success_message = "User deleted successfully!";
                    
                    // Log the action
                    $log_stmt = $pdo->prepare("INSERT INTO user_activity (user_id, action, details) VALUES (?, ?, ?)");
                    $log_stmt->execute([$current_user_id, 'delete_user', "Deleted user ID: $user_id"]);
                } else {
                    $error_message = "User not found or could not be deleted.";
                }
            }
        } catch (PDOException $e) {
            $error_message = "Error deleting user: " . $e->getMessage();
        }
    }
    
    // Search and filter
    if (isset($_POST['search'])) {
        $search = trim($_POST['search']);
    }
    
    if (isset($_POST['role_filter'])) {
        $role_filter = $_POST['role_filter'];
    }
    
    if (isset($_POST['status_filter'])) {
        $status_filter = $_POST['status_filter'];
    }
    
    if (isset($_POST['sort_by'])) {
        $sort_by = $_POST['sort_by'];
    }
    
    if (isset($_POST['sort_order'])) {
        $sort_order = $_POST['sort_order'];
    }
}

// Get users data from database
try {
    // Build query
    $query = "SELECT * FROM users WHERE 1=1";
    $params = [];
    
    // Apply search filter
    if (!empty($search)) {
        $query .= " AND (username LIKE ? OR name LIKE ?)";
        $params[] = "%$search%";
        $params[] = "%$search%";
    }
    
    // Apply role filter
    if ($role_filter !== 'all') {
        $query .= " AND role = ?";
        $params[] = $role_filter;
    }
    
    // Apply status filter
    if ($status_filter !== 'all') {
        $query .= " AND status = ?";
        $params[] = $status_filter;
    }
    
    // Execute query
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $users = $stmt->fetchAll();
    
    // Apply sorting
    usort($users, function($a, $b) use ($sort_by, $sort_order) {
        $value_a = $a[$sort_by] ?? '';
        $value_b = $b[$sort_by] ?? '';
        
        if ($sort_order === 'ASC') {
            return strcmp($value_a, $value_b);
        } else {
            return strcmp($value_b, $value_a);
        }
    });
    
    // Calculate statistics
    $total_users = count($users);
    $admin_count = 0;
    $cashier_count = 0;
    $butcher_count = 0;
    $active_count = 0;
    
    foreach ($users as $user) {
        switch ($user['role']) {
            case 'admin': $admin_count++; break;
            case 'cashier': $cashier_count++; break;
            case 'butcher': $butcher_count++; break;
        }
        if ($user['status'] === 'active') {
            $active_count++;
        }
    }
    
    // Get recent user activity (if table exists)
    try {
        $activity_stmt = $pdo->query("
            SELECT ua.*, u.username 
            FROM user_activity ua 
            LEFT JOIN users u ON ua.user_id = u.id 
            ORDER BY ua.created_at DESC 
            LIMIT 5
        ");
        $recent_activity = $activity_stmt->fetchAll();
    } catch (PDOException $e) {
        $recent_activity = [];
    }
    
} catch (PDOException $e) {
    $error_message = "Database error: " . $e->getMessage();
    $users = [];
    $total_users = 0;
    $admin_count = $cashier_count = $butcher_count = $active_count = 0;
    $recent_activity = [];
}

// Create user_activity table if it doesn't exist
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS user_activity (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            action VARCHAR(50) NOT NULL,
            details TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )
    ");
} catch (PDOException $e) {
    // Table creation failed, but we can continue without it
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Users - Delfin Meat Shop</title>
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
        
        /* Users specific styles */
        .users-card {
            background: white;
            border-radius: 10px;
            padding: 25px;
            box-shadow: 0 5px 15px rgba(128, 0, 32, 0.06);
            transition: transform 0.3s ease;
            height: 100%;
            border-top: 4px solid #800020;
        }
        
        .users-card:hover {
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
        
        .stat-icon.users { background: #FFE4E1; color: #800020; }
        .stat-icon.admin { background: #FFF0F5; color: #722F37; }
        .stat-icon.cashier { background: #FFE4E1; color: #8B0000; }
        .stat-icon.butcher { background: #FFF0F5; color: #A52A2A; }
        
        /* Status badges */
        .badge-admin {
            background: #800020;
            color: white;
        }
        
        .badge-cashier {
            background: #28a745;
            color: white;
        }
        
        .badge-butcher {
            background: #ffc107;
            color: #212529;
        }
        
        .badge-active {
            background: #28a745;
            color: white;
        }
        
        .badge-inactive {
            background: #6c757d;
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
        
        /* User avatar */
        .user-avatar {
            width: 40px;
            height: 40px;
            background: linear-gradient(135deg, #800020 0%, #722F37 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            font-size: 1.2rem;
        }
        
        /* Alert styling */
        .alert {
            border-radius: 8px;
            border: none;
        }
        
        /* Role indicators */
        .role-indicator {
            display: inline-block;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            margin-right: 5px;
        }
        
        .role-admin { background: #800020; }
        .role-cashier { background: #28a745; }
        .role-butcher { background: #ffc107; }
        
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
        <a href="admin_inventory.php">
            <i class="bi bi-clipboard-data"></i> Manage Inventory
        </a>
        <a href="admin_users.php" class="active">
            <i class="bi bi-people"></i> Manage Users
        </a>
        <a href="admin_reports.php">
            <i class="bi bi-bar-chart"></i> Reports
        </a>
    </div>

    <!-- Top Navbar -->
    <nav class="top-navbar">
        <div class="brand">
            <h4 class="mb-0"><i class="bi bi-people me-2"></i>Manage Users</h4>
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
                <h1 class="admin-burgundy"><i class="bi bi-people"></i> User Management</h1>
                <p class="text-muted">Manage system users and their permissions</p>
            </div>
            <button class="btn btn-admin" data-bs-toggle="modal" data-bs-target="#addUserModal">
                <i class="bi bi-person-plus"></i> Add New User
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
        
        <!-- User Statistics -->
        <div class="row mb-4">
            <div class="col-md-3 mb-3">
                <div class="users-card">
                    <div class="stat-icon users">
                        <i class="bi bi-people-fill"></i>
                    </div>
                    <h3 class="admin-burgundy"><?php echo $total_users; ?></h3>
                    <p class="text-muted">Total Users</p>
                </div>
            </div>
            
            <div class="col-md-3 mb-3">
                <div class="users-card">
                    <div class="stat-icon admin">
                        <i class="bi bi-shield-check"></i>
                    </div>
                    <h3 class="admin-burgundy"><?php echo $admin_count; ?></h3>
                    <p class="text-muted">Administrators</p>
                </div>
            </div>
            
            <div class="col-md-3 mb-3">
                <div class="users-card">
                    <div class="stat-icon cashier">
                        <i class="bi bi-cash-coin"></i>
                    </div>
                    <h3 class="admin-burgundy"><?php echo $cashier_count; ?></h3>
                    <p class="text-muted">Cashiers</p>
                </div>
            </div>
            
            <div class="col-md-3 mb-3">
                <div class="users-card">
                    <div class="stat-icon butcher">
                        <i class="bi bi-tools"></i>
                    </div>
                    <h3 class="admin-burgundy"><?php echo $butcher_count; ?></h3>
                    <p class="text-muted">Butchers</p>
                </div>
            </div>
        </div>
        
        <!-- Filter Section -->
        <div class="filter-section">
            <form method="POST" class="row g-3">
                <div class="col-md-3">
                    <input type="text" class="form-control" name="search" placeholder="Search username or name..." value="<?php echo htmlspecialchars($search); ?>">
                </div>
                <div class="col-md-2">
                    <select class="form-select" name="role_filter">
                        <option value="all" <?php echo $role_filter === 'all' ? 'selected' : ''; ?>>All Roles</option>
                        <option value="admin" <?php echo $role_filter === 'admin' ? 'selected' : ''; ?>>Administrator</option>
                        <option value="cashier" <?php echo $role_filter === 'cashier' ? 'selected' : ''; ?>>Cashier</option>
                        <option value="butcher" <?php echo $role_filter === 'butcher' ? 'selected' : ''; ?>>Butcher</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <select class="form-select" name="status_filter">
                        <option value="all" <?php echo $status_filter === 'all' ? 'selected' : ''; ?>>All Status</option>
                        <option value="active" <?php echo $status_filter === 'active' ? 'selected' : ''; ?>>Active</option>
                        <option value="inactive" <?php echo $status_filter === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <select class="form-select" name="sort_by">
                        <option value="username" <?php echo $sort_by === 'username' ? 'selected' : ''; ?>>Sort by Username</option>
                        <option value="name" <?php echo $sort_by === 'name' ? 'selected' : ''; ?>>Sort by Name</option>
                        <option value="role" <?php echo $sort_by === 'role' ? 'selected' : ''; ?>>Sort by Role</option>
                        <option value="created_at" <?php echo $sort_by === 'created_at' ? 'selected' : ''; ?>>Sort by Date</option>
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
        
        <!-- Users Table -->
        <div class="users-card">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="admin-burgundy mb-0">User List</h5>
                <span class="badge badge-admin"><?php echo count($users); ?> Users</span>
            </div>
            
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>User</th>
                            <th>Username</th>
                            <th>Full Name</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Created</th>
                            <th>Last Updated</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($users) > 0): ?>
                            <?php 
                            $counter = 1;
                            foreach ($users as $user): 
                                // Determine role badge
                                $role_badge = '';
                                $role_class = '';
                                switch ($user['role']) {
                                    case 'admin':
                                        $role_badge = '<span class="badge badge-admin"><i class="bi bi-shield-check"></i> Admin</span>';
                                        $role_class = 'role-admin';
                                        break;
                                    case 'cashier':
                                        $role_badge = '<span class="badge badge-cashier"><i class="bi bi-cash-coin"></i> Cashier</span>';
                                        $role_class = 'role-cashier';
                                        break;
                                    case 'butcher':
                                        $role_badge = '<span class="badge badge-butcher"><i class="bi bi-tools"></i> Butcher</span>';
                                        $role_class = 'role-butcher';
                                        break;
                                }
                                
                                // Determine status badge
                                $status_badge = $user['status'] === 'active' 
                                    ? '<span class="badge badge-active">Active</span>' 
                                    : '<span class="badge badge-inactive">Inactive</span>';
                                
                                // Format dates
                                $created_date = date('M j, Y', strtotime($user['created_at']));
                                $updated_date = date('M j, Y', strtotime($user['updated_at']));
                            ?>
                            <tr>
                                <td><?php echo $counter++; ?></td>
                                <td>
                                    <div class="user-avatar">
                                        <?php echo strtoupper(substr($user['username'], 0, 1)); ?>
                                    </div>
                                </td>
                                <td><strong><?php echo htmlspecialchars($user['username']); ?></strong></td>
                                <td><?php echo htmlspecialchars($user['name'] ?: 'Not set'); ?></td>
                                <td><?php echo $role_badge; ?></td>
                                <td><?php echo $status_badge; ?></td>
                                <td>
                                    <small><?php echo $created_date; ?></small><br>
                                    <small class="text-muted"><?php echo date('h:i A', strtotime($user['created_at'])); ?></small>
                                </td>
                                <td>
                                    <small><?php echo $updated_date; ?></small><br>
                                    <small class="text-muted"><?php echo date('h:i A', strtotime($user['updated_at'])); ?></small>
                                </td>
                                <td>
                                    <div class="action-buttons">
                                        <button class="btn btn-sm btn-outline-admin" 
                                                data-bs-toggle="modal" 
                                                data-bs-target="#editUserModal"
                                                data-id="<?php echo $user['id']; ?>"
                                                data-username="<?php echo htmlspecialchars($user['username']); ?>"
                                                data-name="<?php echo htmlspecialchars($user['name']); ?>"
                                                data-role="<?php echo $user['role']; ?>"
                                                data-status="<?php echo $user['status']; ?>">
                                            <i class="bi bi-pencil"></i> Edit
                                        </button>
                                        <?php if ($user['id'] != $current_user_id): ?>
                                        <button class="btn btn-sm btn-danger" 
                                                data-bs-toggle="modal" 
                                                data-bs-target="#deleteUserModal"
                                                data-id="<?php echo $user['id']; ?>"
                                                data-username="<?php echo htmlspecialchars($user['username']); ?>">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="9" class="text-center py-4">
                                    <i class="bi bi-people display-4 text-muted"></i>
                                    <p class="mt-2">No users found</p>
                                    <a href="#" class="btn btn-admin" data-bs-toggle="modal" data-bs-target="#addUserModal">
                                        <i class="bi bi-person-plus"></i> Add First User
                                    </a>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        
        <!-- Recent Activity & Role Guide -->
        <div class="row mt-4">
            <div class="col-md-6">
                <div class="users-card">
                    <h5 class="admin-burgundy mb-3"><i class="bi bi-clock-history"></i> Recent User Activity</h5>
                    <div class="list-group list-group-flush">
                        <?php if (count($recent_activity) > 0): ?>
                            <?php foreach ($recent_activity as $activity): 
                                $activity_date = date('M j, Y h:i A', strtotime($activity['created_at']));
                                $action_icon = '';
                                $action_color = '';
                                
                                switch ($activity['action']) {
                                    case 'add_user':
                                        $action_icon = '<i class="bi bi-person-plus text-success"></i>';
                                        $action_color = 'text-success';
                                        break;
                                    case 'update_user':
                                        $action_icon = '<i class="bi bi-pencil text-primary"></i>';
                                        $action_color = 'text-primary';
                                        break;
                                    case 'delete_user':
                                        $action_icon = '<i class="bi bi-trash text-danger"></i>';
                                        $action_color = 'text-danger';
                                        break;
                                    default:
                                        $action_icon = '<i class="bi bi-activity text-info"></i>';
                                        $action_color = 'text-info';
                                }
                            ?>
                            <div class="list-group-item d-flex justify-content-between align-items-center">
                                <div>
                                    <small class="text-muted"><?php echo $activity_date; ?></small><br>
                                    <span class="<?php echo $action_color; ?>"><?php echo $action_icon; ?></span>
                                    <strong><?php echo htmlspecialchars($activity['username'] ?? 'System'); ?></strong>
                                    <div class="text-muted small"><?php echo htmlspecialchars($activity['details'] ?? 'Performed an action'); ?></div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="text-center py-3">
                                <i class="bi bi-activity display-4 text-muted"></i>
                                <p class="mt-2">No recent activity</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <div class="col-md-6">
                <div class="users-card">
                    <h5 class="admin-burgundy mb-3"><i class="bi bi-info-circle"></i> Role Permissions Guide</h5>
                    <div class="row">
                        <div class="col-12 mb-3">
                            <div class="card border-danger mb-2">
                                <div class="card-body">
                                    <h6 class="card-title admin-burgundy">
                                        <span class="role-indicator role-admin"></span>
                                        <i class="bi bi-shield-check"></i> Administrator
                                    </h6>
                                    <p class="card-text small">Full system access. Can manage users, products, inventory, and view all reports.</p>
                                </div>
                            </div>
                            <div class="card border-success mb-2">
                                <div class="card-body">
                                    <h6 class="card-title admin-burgundy">
                                        <span class="role-indicator role-cashier"></span>
                                        <i class="bi bi-cash-coin"></i> Cashier
                                    </h6>
                                    <p class="card-text small">Process sales, manage orders, view inventory (read-only), handle customer transactions.</p>
                                </div>
                            </div>
                            <div class="card border-warning mb-2">
                                <div class="card-body">
                                    <h6 class="card-title admin-burgundy">
                                        <span class="role-indicator role-butcher"></span>
                                        <i class="bi bi-tools"></i> Butcher
                                    </h6>
                                    <p class="card-text small">Manage meat cuts, update inventory stock, track production tasks, view sales (read-only).</p>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="mt-3">
                        <h6 class="admin-burgundy">Quick Actions</h6>
                        <div class="d-grid gap-2">
                            <a href="?role_filter=cashier" class="btn btn-outline-success btn-sm">
                                <i class="bi bi-cash-coin"></i> View Cashiers
                            </a>
                            <a href="?status_filter=inactive" class="btn btn-outline-secondary btn-sm">
                                <i class="bi bi-person-x"></i> View Inactive Users
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Add User Modal -->
    <div class="modal fade" id="addUserModal" tabindex="-1" aria-labelledby="addUserModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="addUserModalLabel"><i class="bi bi-person-plus"></i> Add New User</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="username" class="form-label">Username *</label>
                            <input type="text" class="form-control" id="username" name="username" required 
                                   placeholder="Enter unique username">
                        </div>
                        <div class="mb-3">
                            <label for="full_name" class="form-label">Full Name *</label>
                            <input type="text" class="form-control" id="full_name" name="full_name" required 
                                   placeholder="Enter user's full name">
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="password" class="form-label">Password *</label>
                                <input type="password" class="form-control" id="password" name="password" required 
                                       placeholder="At least 6 characters">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="confirm_password" class="form-label">Confirm Password *</label>
                                <input type="password" class="form-control" id="confirm_password" name="confirm_password" required 
                                       placeholder="Confirm password">
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="role" class="form-label">Role *</label>
                                <select class="form-select" id="role" name="role" required>
                                    <option value="admin">Administrator</option>
                                    <option value="cashier" selected>Cashier</option>
                                    <option value="butcher">Butcher</option>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="status" class="form-label">Status *</label>
                                <select class="form-select" id="status" name="status" required>
                                    <option value="active" selected>Active</option>
                                    <option value="inactive">Inactive</option>
                                </select>
                            </div>
                        </div>
                        <div class="alert alert-info small">
                            <i class="bi bi-info-circle"></i> Default password will be hashed for security. User can change it after first login.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="add_user" class="btn btn-admin">Add User</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Edit User Modal -->
    <div class="modal fade" id="editUserModal" tabindex="-1" aria-labelledby="editUserModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="editUserModalLabel"><i class="bi bi-pencil"></i> Edit User</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" id="edit_user_id" name="user_id">
                        <div class="mb-3">
                            <label for="edit_username" class="form-label">Username</label>
                            <input type="text" class="form-control" id="edit_username" readonly>
                            <div class="form-text">Username cannot be changed</div>
                        </div>
                        <div class="mb-3">
                            <label for="update_full_name" class="form-label">Full Name *</label>
                            <input type="text" class="form-control" id="update_full_name" name="update_full_name" required>
                        </div>
                        <div class="mb-3">
                            <label for="update_password" class="form-label">New Password (Optional)</label>
                            <input type="password" class="form-control" id="update_password" name="update_password" 
                                   placeholder="Leave blank to keep current password">
                            <div class="form-text">Enter new password only if you want to change it</div>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="update_role" class="form-label">Role *</label>
                                <select class="form-select" id="update_role" name="update_role" required>
                                    <option value="admin">Administrator</option>
                                    <option value="cashier">Cashier</option>
                                    <option value="butcher">Butcher</option>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="update_status" class="form-label">Status *</label>
                                <select class="form-select" id="update_status" name="update_status" required>
                                    <option value="active">Active</option>
                                    <option value="inactive">Inactive</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="update_user" class="btn btn-admin">Update User</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Delete User Modal -->
    <div class="modal fade" id="deleteUserModal" tabindex="-1" aria-labelledby="deleteUserModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="deleteUserModalLabel"><i class="bi bi-trash"></i> Delete User</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" id="delete_user_id" name="user_id">
                        <p>Are you sure you want to delete the user <strong id="delete_username"></strong>?</p>
                        <div class="alert alert-danger">
                            <i class="bi bi-exclamation-triangle"></i> <strong>Warning:</strong> This action cannot be undone. All user data will be permanently removed.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="delete_user" class="btn btn-danger">Delete User</button>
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
        const editUserModal = document.getElementById('editUserModal');
        if (editUserModal) {
            editUserModal.addEventListener('show.bs.modal', function(event) {
                const button = event.relatedTarget;
                const userId = button.getAttribute('data-id');
                const username = button.getAttribute('data-username');
                const name = button.getAttribute('data-name');
                const role = button.getAttribute('data-role');
                const status = button.getAttribute('data-status');
                
                document.getElementById('edit_user_id').value = userId;
                document.getElementById('edit_username').value = username;
                document.getElementById('update_full_name').value = name;
                document.getElementById('update_role').value = role;
                document.getElementById('update_status').value = status;
            });
        }
        
        // Populate delete modal with data
        const deleteUserModal = document.getElementById('deleteUserModal');
        if (deleteUserModal) {
            deleteUserModal.addEventListener('show.bs.modal', function(event) {
                const button = event.relatedTarget;
                const userId = button.getAttribute('data-id');
                const username = button.getAttribute('data-username');
                
                document.getElementById('delete_user_id').value = userId;
                document.getElementById('delete_username').textContent = username;
            });
        }
        
        // Auto-dismiss alerts after 5 seconds
        document.addEventListener('DOMContentLoaded', function() {
            setTimeout(function() {
                const alerts = document.querySelectorAll('.alert');
                alerts.forEach(function(alert) {
                    const bsAlert = new bootstrap.Alert(alert);
                    bsAlert.close();
                });
            }, 5000);
        });
        
        // Password confirmation validation
        const passwordForm = document.querySelector('form');
        if (passwordForm) {
            passwordForm.addEventListener('submit', function(event) {
                const password = document.getElementById('password');
                const confirmPassword = document.getElementById('confirm_password');
                
                if (password && confirmPassword && password.value !== confirmPassword.value) {
                    event.preventDefault();
                    alert('Passwords do not match!');
                    password.focus();
                }
            });
        }
    </script>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>