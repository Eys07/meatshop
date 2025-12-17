<?php
session_start();
require_once '../includes/db_connect.php';

// Check if user is logged in and is cashier
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'cashier') {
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
    <title>Cashier Dashboard - Delfin Meat Shop</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        /* Sidebar styling - Bright Fire Red theme (Butcher's old color) */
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
        
        .top-navbar .brand {
            font-size: 1.2rem;
            color: #B22222;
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
        
        .btn-logout {
            background: #8B0000;
            color: white;
            border: none;
            padding: 8px 20px;
            border-radius: 5px;
            font-weight: 500;
            transition: all 0.3s ease;
        }
        
        .btn-logout:hover {
            background: #660000;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(139, 0, 0, 0.3);
        }
        
        /* Dashboard cards with fire red accents */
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
        
        .stat-icon.pos { background: #FFE4E1; color: #B22222; }
        .stat-icon.orders { background: #FFF0F0; color: #8B0000; }
        .stat-icon.shift { background: #FFEBEE; color: #C62828; }
        .stat-icon.revenue { background: #FFCCCB; color: #D32F2F; }
        
        /* Welcome banner - Fire Red theme */
        .welcome-banner {
            background: linear-gradient(135deg, #B22222 0%, #8B0000 100%);
            color: white;
            border-radius: 10px;
            padding: 30px;
            margin-bottom: 30px;
            border-left: 8px solid #FFCCCB;
        }
        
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
        
        /* Peso sign styling */
        .peso-sign {
            font-family: Arial, sans-serif;
            font-weight: bold;
            font-size: 1.8rem;
            color: #B22222;
        }
        
        /* Money/transaction styling */
        .money-highlight {
            background: linear-gradient(45deg, #B22222, #8B0000);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            font-weight: bold;
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
                transition: transform 0.3s ease;
                background: linear-gradient(180deg, #B22222 0%, #8B0000 100%);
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
            <i class="bi bi-cash-stack"></i> Cashier
        </div>
        
        <a href="cashier_dashboard.php" class="active">
            <i class="bi bi-speedometer2"></i> Dashboard
        </a>
        <a href="cashier_pos.php">
            <i class="bi bi-cash-coin"></i> Point of Sale
        </a>
        <a href="cashier_orders.php">
            <i class="bi bi-receipt"></i> Orders
        </a>
        <a href="cashier_shift.php">
            <i class="bi bi-clock-history"></i> Shift/Drawer
        </a>
    </div>

    <!-- Top Navbar -->
    <nav class="top-navbar">
        <div class="brand">
            <h4 class="mb-0"><i class="bi bi-cash-coin me-2"></i>Cashier Dashboard</h4>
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
            <a href="../logout.php" class="btn-logout">
                <i class="bi bi-box-arrow-right"></i> Logout
            </a>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Welcome Banner -->
        <div class="welcome-banner">
            <h1><i class="bi bi-currency-exchange"></i> Welcome, Cashier <?php echo htmlspecialchars($username); ?>!</h1>
            <p class="mb-0">Ready to process transactions and serve customers efficiently.</p>
        </div>

        <!-- Quick Stats -->
        <div class="row mb-4">
            <div class="col-md-3 mb-3">
                <div class="dashboard-card">
                    <div class="stat-icon pos">
                        <i class="bi bi-cash-coin"></i>
                    </div>
                    <h3 class="cashier-red">0</h3>
                    <p class="text-muted">Today's Transactions</p>
                    <a href="cashier_pos.php" class="btn btn-sm btn-outline-cashier">Start POS</a>
                </div>
            </div>
            
            <div class="col-md-3 mb-3">
                <div class="dashboard-card">
                    <div class="stat-icon orders">
                        <i class="bi bi-receipt"></i>
                    </div>
                    <h3 class="cashier-red">0</h3>
                    <p class="text-muted">Pending Orders</p>
                    <a href="cashier_orders.php" class="btn btn-sm btn-outline-cashier">View Orders</a>
                </div>
            </div>
            
            <div class="col-md-3 mb-3">
                <div class="dashboard-card">
                    <div class="stat-icon shift">
                        <i class="bi bi-clock-history"></i>
                    </div>
                    <h3 class="cashier-red"><span class="peso-sign">₱</span>0</h3>
                    <p class="text-muted">Drawer Balance</p>
                    <a href="cashier_shift.php" class="btn btn-sm btn-outline-cashier">Manage Drawer</a>
                </div>
            </div>
            
            <div class="col-md-3 mb-3">
                <div class="dashboard-card">
                    <div class="stat-icon revenue">
                        <span class="peso-sign">₱</span>
                    </div>
                    <h3 class="cashier-red"><span class="peso-sign">₱</span>0</h3>
                    <p class="text-muted">Today's Revenue</p>
                    <a href="cashier_shift.php" class="btn btn-sm btn-outline-cashier">View Revenue</a>
                </div>
            </div>
        </div>

        <!-- Recent Activity -->
        <div class="row">
            <div class="col-md-6 mb-4">
                <div class="dashboard-card">
                    <h5 class="cashier-red"><i class="bi bi-clock-history"></i> Recent Transactions</h5>
                    <div class="mt-3">
                        <div class="d-flex align-items-center mb-3">
                            <div class="rounded-circle p-2 me-3" style="background: #FFE4E1;">
                                <i class="bi bi-cash-coin cashier-red"></i>
                            </div>
                            <div>
                                <strong>No transactions yet</strong>
                                <div class="text-muted" style="font-size: 0.85rem;">Start your first sale today</div>
                            </div>
                        </div>
                        <div class="d-flex align-items-center mb-3">
                            <div class="rounded-circle p-2 me-3" style="background: #FFE4E1;">
                                <i class="bi bi-check-circle cashier-red"></i>
                            </div>
                            <div>
                                <strong>System ready</strong>
                                <div class="text-muted" style="font-size: 0.85rem;">POS system operational</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-md-6 mb-4">
                <div class="dashboard-card">
                    <h5 class="cashier-red"><i class="bi bi-info-circle"></i> Cashier Information</h5>
                    <table class="table table-borderless mt-3">
                        <tr>
                            <td><i class="bi bi-calendar-check cashier-red"></i> Date</td>
                            <td><?php echo date('F j, Y'); ?></td>
                        </tr>
                        <tr>
                            <td><i class="bi bi-clock cashier-red"></i> Shift Time</td>
                            <td><?php echo date('h:i A'); ?></td>
                        </tr>
                        <tr>
                            <td><i class="bi bi-cash-stack cashier-red"></i> Drawer</td>
                            <td><span class="badge badge-cashier">Ready</span></td>
                        </tr>
                        <tr>
                            <td><i class="bi bi-printer cashier-red"></i> Receipt</td>
                            <td><span class="badge badge-cashier">Online</span></td>
                        </tr>
                    </table>
                </div>
            </div>
        </div>
        
        <!-- Quick Actions -->
        <div class="dashboard-card">
            <h5 class="cashier-red"><i class="bi bi-lightning-charge"></i> Quick Cashier Actions</h5>
            <div class="row mt-3">
                <div class="col-md-3">
                    <a href="cashier_pos.php" class="btn btn-cashier w-100 mb-2">
                        <i class="bi bi-cart-plus"></i> New Sale
                    </a>
                </div>
                <div class="col-md-3">
                    <a href="cashier_orders.php" class="btn btn-cashier w-100 mb-2">
                        <i class="bi bi-receipt"></i> View Orders
                    </a>
                </div>
                <div class="col-md-3">
                    <a href="cashier_shift.php" class="btn btn-cashier w-100 mb-2">
                        <i class="bi bi-cash"></i> Count Drawer
                    </a>
                </div>
                <div class="col-md-3">
                    <a href="cashier_pos.php" class="btn btn-cashier w-100 mb-2">
                        <i class="bi bi-receipt-cutoff"></i> Print Receipt
                    </a>
                </div>
            </div>
        </div>
        
        <!-- Cashier Tips -->
        <div class="dashboard-card mt-4">
            <h5 class="cashier-red"><i class="bi bi-star"></i> Cashier Best Practices</h5>
            <div class="row mt-3">
                <div class="col-md-4">
                    <div class="card border-danger mb-3">
                        <div class="card-body">
                            <h6 class="card-title cashier-red"><i class="bi bi-calculator"></i> Accuracy</h6>
                            <p class="card-text small">Double-check all calculations and change amounts.</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card border-danger mb-3">
                        <div class="card-body">
                            <h6 class="card-title cashier-red"><i class="bi bi-shield-check"></i> Security</h6>
                            <p class="card-text small">Keep cash drawer locked when not in use.</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card border-danger mb-3">
                        <div class="card-body">
                            <h6 class="card-title cashier-red"><i class="bi bi-person-smile"></i> Service</h6>
                            <p class="card-text small">Greet customers warmly and process transactions efficiently.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Today's Performance -->
        <div class="dashboard-card mt-4">
            <div class="d-flex justify-content-between align-items-center">
                <h5 class="cashier-red mb-0"><i class="bi bi-graph-up"></i> Today's Sales Performance</h5>
                <span class="badge badge-cashier">Live</span>
            </div>
            <div class="row mt-3 text-center">
                <div class="col-md-3">
                    <div class="p-3 border rounded">
                        <h4 class="money-highlight">₱0</h4>
                        <small class="text-muted">Total Sales</small>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="p-3 border rounded">
                        <h4 class="cashier-red">0</h4>
                        <small class="text-muted">Customers</small>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="p-3 border rounded">
                        <h4 class="cashier-red">0</h4>
                        <small class="text-muted">Transactions</small>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="p-3 border rounded">
                        <h4 class="cashier-red">₱0</h4>
                        <small class="text-muted">Avg. Sale</small>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Mobile Menu Toggle (hidden on desktop) -->
    <button class="btn btn-danger d-md-none" id="menuToggle" style="position: fixed; bottom: 20px; right: 20px; z-index: 1001; background: #B22222; border: none;">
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