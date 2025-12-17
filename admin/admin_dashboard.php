<?php
session_start();
require_once '../includes/db_connect.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

$username = $_SESSION['username'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Delfin Meat Shop</title>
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
        
        /* Dashboard cards with burgundy accents */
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
        .stat-icon.inventory { background: #FFF0F5; color: #722F37; }
        .stat-icon.users { background: #FFE4E1; color: #8B0000; }
        .stat-icon.sales { background: #FFF0F5; color: #A52A2A; }
        
        /* Welcome banner - Burgundy theme */
        .welcome-banner {
            background: linear-gradient(135deg, #800020 0%, #722F37 100%);
            color: white;
            border-radius: 10px;
            padding: 30px;
            margin-bottom: 30px;
            border-left: 8px solid #FFB6C1;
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
        
        /* Badge colors */
        .badge-admin {
            background: #800020;
            color: white;
        }
        
        /* Peso sign styling */
        .peso-sign {
            font-family: Arial, sans-serif;
            font-weight: bold;
            font-size: 1.8rem;
            color: #800020;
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
            
            .welcome-banner h1 {
                font-size: 1.5rem;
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
        
        <a href="admin_dashboard.php" class="active">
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
        <a href="admin_reports.php">
            <i class="bi bi-bar-chart"></i> Reports
        </a>
    </div>

    <!-- Top Navbar -->
    <nav class="top-navbar">
        <div class="brand">
            <h4 class="mb-0"><i class="bi bi-shield-check me-2"></i>Admin Dashboard</h4>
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
        <!-- Welcome Banner -->
        <div class="welcome-banner">
            <h1><i class="bi bi-gem"></i> Welcome, Administrator <?php echo htmlspecialchars($username); ?>!</h1>
            <p class="mb-0">Manage your meat shop operations with full control and insights.</p>
        </div>

        <!-- Quick Stats -->
        <div class="row mb-4">
            <div class="col-md-3 mb-3">
                <div class="dashboard-card">
                    <div class="stat-icon products">
                        <i class="bi bi-box-seam"></i>
                    </div>
                    <h3 class="admin-burgundy">0</h3>
                    <p class="text-muted">Total Products</p>
                    <a href="admin_products.php" class="btn btn-sm btn-outline-admin">Manage Products</a>
                </div>
            </div>
            
            <div class="col-md-3 mb-3">
                <div class="dashboard-card">
                    <div class="stat-icon inventory">
                        <i class="bi bi-clipboard-check"></i>
                    </div>
                    <h3 class="admin-burgundy">0</h3>
                    <p class="text-muted">Inventory Items</p>
                    <a href="admin_inventory.php" class="btn btn-sm btn-outline-admin">Manage Inventory</a>
                </div>
            </div>
            
            <div class="col-md-3 mb-3">
                <div class="dashboard-card">
                    <div class="stat-icon users">
                        <i class="bi bi-people-fill"></i>
                    </div>
                    <h3 class="admin-burgundy">0</h3>
                    <p class="text-muted">System Users</p>
                    <a href="admin_users.php" class="btn btn-sm btn-outline-admin">Manage Users</a>
                </div>
            </div>
            
            <div class="col-md-3 mb-3">
                <div class="dashboard-card">
                    <div class="stat-icon sales">
                        <span class="peso-sign">₱</span>
                    </div>
                    <h3 class="admin-burgundy"><span class="peso-sign">₱</span>0</h3>
                    <p class="text-muted">Today's Sales</p>
                    <a href="admin_reports.php" class="btn btn-sm btn-outline-admin">View Reports</a>
                </div>
            </div>
        </div>

        <!-- Recent Activity -->
        <div class="row">
            <div class="col-md-6 mb-4">
                <div class="dashboard-card">
                    <h5 class="admin-burgundy"><i class="bi bi-clock-history"></i> Recent System Activity</h5>
                    <div class="mt-3">
                        <div class="d-flex align-items-center mb-3">
                            <div class="rounded-circle p-2 me-3" style="background: #FFE4E1;">
                                <i class="bi bi-person-plus admin-burgundy"></i>
                            </div>
                            <div>
                                <strong>System initialized</strong>
                                <div class="text-muted" style="font-size: 0.85rem;">Admin panel is ready for use</div>
                            </div>
                        </div>
                        <div class="d-flex align-items-center mb-3">
                            <div class="rounded-circle p-2 me-3" style="background: #FFE4E1;">
                                <i class="bi bi-shield-check admin-burgundy"></i>
                            </div>
                            <div>
                                <strong>Security active</strong>
                                <div class="text-muted" style="font-size: 0.85rem;">All security protocols enabled</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-md-6 mb-4">
                <div class="dashboard-card">
                    <h5 class="admin-burgundy"><i class="bi bi-info-circle"></i> System Status</h5>
                    <table class="table table-borderless mt-3">
                        <tr>
                            <td><i class="bi bi-calendar-check admin-burgundy"></i> Date</td>
                            <td><?php echo date('F j, Y'); ?></td>
                        </tr>
                        <tr>
                            <td><i class="bi bi-clock admin-burgundy"></i> Time</td>
                            <td><?php echo date('h:i A'); ?></td>
                        </tr>
                        <tr>
                            <td><i class="bi bi-database admin-burgundy"></i> Database</td>
                            <td><span class="badge badge-admin">Connected</span></td>
                        </tr>
                        <tr>
                            <td><i class="bi bi-cpu admin-burgundy"></i> System</td>
                            <td><span class="badge badge-admin">Optimal</span></td>
                        </tr>
                    </table>
                </div>
            </div>
        </div>
        
        <!-- Quick Actions -->
        <div class="dashboard-card">
            <h5 class="admin-burgundy"><i class="bi bi-lightning-charge"></i> Quick Administrative Actions</h5>
            <div class="row mt-3">
                <div class="col-md-3">
                    <a href="admin_products.php" class="btn btn-admin w-100 mb-2">
                        <i class="bi bi-plus-circle"></i> Add Product
                    </a>
                </div>
                <div class="col-md-3">
                    <a href="admin_users.php" class="btn btn-admin w-100 mb-2">
                        <i class="bi bi-person-plus"></i> Add User
                    </a>
                </div>
                <div class="col-md-3">
                    <a href="admin_inventory.php" class="btn btn-admin w-100 mb-2">
                        <i class="bi bi-arrow-repeat"></i> Update Stock
                    </a>
                </div>
                <div class="col-md-3">
                    <a href="admin_reports.php" class="btn btn-admin w-100 mb-2">
                        <i class="bi bi-file-earmark-text"></i> Generate Report
                    </a>
                </div>
            </div>
        </div>
        
        <!-- Shop Management Overview -->
        <div class="dashboard-card mt-4">
            <h5 class="admin-burgundy"><i class="bi bi-building"></i> Shop Management</h5>
            <div class="row mt-3">
                <div class="col-md-4">
                    <div class="card border-danger mb-3">
                        <div class="card-body">
                            <h6 class="card-title admin-burgundy"><i class="bi bi-cash-stack"></i> Revenue</h6>
                            <p class="card-text small">Monitor daily sales and revenue streams from all departments.</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card border-danger mb-3">
                        <div class="card-body">
                            <h6 class="card-title admin-burgundy"><i class="bi bi-graph-up"></i> Analytics</h6>
                            <p class="card-text small">Track performance metrics and make data-driven decisions.</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card border-danger mb-3">
                        <div class="card-body">
                            <h6 class="card-title admin-burgundy"><i class="bi bi-people"></i> Staff</h6>
                            <p class="card-text small">Manage user roles, permissions, and staff performance.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Performance Overview -->
        <div class="dashboard-card mt-4">
            <div class="d-flex justify-content-between align-items-center">
                <h5 class="admin-burgundy mb-0"><i class="bi bi-graph-up-arrow"></i> Today's Performance</h5>
                <span class="badge badge-admin">Monitoring</span>
            </div>
            <div class="row mt-3 text-center">
                <div class="col-md-3">
                    <div class="p-3 border rounded">
                        <h4 class="admin-burgundy">0%</h4>
                        <small class="text-muted">Sales Growth</small>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="p-3 border rounded">
                        <h4 class="admin-burgundy">0</h4>
                        <small class="text-muted">New Orders</small>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="p-3 border rounded">
                        <h4 class="admin-burgundy">100%</h4>
                        <small class="text-muted">System Uptime</small>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="p-3 border rounded">
                        <h4 class="admin-burgundy">0</h4>
                        <small class="text-muted">Active Users</small>
                    </div>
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
    </script>
</body>
</html>