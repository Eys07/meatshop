<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}
?>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
<!-- Bootstrap Icons -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">

<style>
    /* Fixed-height admin navbar - using dark theme */
    .navbar-admin {
        background-color: #2C3E50; /* dark blue/grey for admin */
        height: 60px;              /* fixed height */
        min-height: 60px;
        display: flex;
        align-items: center;       /* vertically center content */
        box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    }

    .navbar-admin .navbar-brand {
        color: #fff !important;
        font-weight: 600;
        font-size: 1.3rem;
        margin-left: 10px;
    }

    .navbar-admin .navbar-brand i {
        margin-right: 8px;
    }

    .navbar-admin .nav-link {
        color: #fff !important;
        font-weight: 500;
        padding: 8px 15px !important;
        border-radius: 4px;
        margin: 0 5px;
        transition: all 0.3s ease;
    }

    .navbar-admin .nav-link:hover {
        background-color: rgba(255, 255, 255, 0.1);
        color: #3498DB !important;
        transform: translateY(-2px);
    }

    .navbar-admin .nav-link i {
        margin-right: 6px;
    }

    .navbar-admin .navbar-text {
        color: #fff !important;
        font-weight: 500;
        padding-right: 15px;
        border-right: 1px solid rgba(255, 255, 255, 0.2);
        margin-right: 15px;
    }

    .navbar-admin .navbar-text i {
        margin-right: 5px;
        color: #3498DB;
    }

    .navbar-admin .btn-logout {
        background: #E74C3C;       /* red logout button */
        color: #fff;
        font-weight: 600;
        border: none;
        padding: 6px 15px;
        border-radius: 4px;
        transition: all 0.3s ease;
    }

    .navbar-admin .btn-logout:hover {
        background: #C0392B;       /* darker red on hover */
        color: #fff;
        transform: translateY(-2px);
        box-shadow: 0 4px 8px rgba(0,0,0,0.2);
    }

    .navbar-admin .btn-logout i {
        margin-right: 5px;
    }

    /* Ensure toggler icon is white */
    .navbar-admin .navbar-toggler {
        border: 1px solid rgba(255, 255, 255, 0.3);
    }

    .navbar-admin .navbar-toggler-icon {
        filter: invert(1);
    }

    /* Responsive adjustments */
    @media (max-width: 991px) {
        .navbar-admin {
            height: auto;
            min-height: 60px;
            padding: 10px 0;
        }
        
        .navbar-admin .nav-link {
            margin: 5px 0;
            padding: 10px 15px !important;
        }
        
        .navbar-admin .navbar-text {
            border-right: none;
            border-bottom: 1px solid rgba(255, 255, 255, 0.2);
            padding-bottom: 10px;
            margin-bottom: 10px;
        }
        
        #adminNav {
            padding-top: 10px;
        }
    }
</style>

<nav class="navbar navbar-expand-lg navbar-admin px-3">
    <a class="navbar-brand" href="admin_dashboard.php">
        <i class="bi bi-shield-lock"></i> Admin Dashboard
    </a>

    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#adminNav" 
            aria-controls="adminNav" aria-expanded="false" aria-label="Toggle navigation">
        <span class="navbar-toggler-icon"></span>
    </button>

    <div class="collapse navbar-collapse" id="adminNav">
        <ul class="navbar-nav me-auto mb-2 mb-lg-0">
            <li class="nav-item">
                <a class="nav-link" href="admin_products.php">
                    <i class="bi bi-box-seam"></i> Manage Products
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" href="admin_inventory.php">
                    <i class="bi bi-clipboard-data"></i> Manage Inventory
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" href="admin_users.php">
                    <i class="bi bi-people"></i> Manage Users
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" href="admin_reports.php">
                    <i class="bi bi-bar-chart"></i> Reports
                </a>
            </li>
        </ul>

        <div class="d-flex align-items-center">
            <span class="navbar-text me-3">
                <i class="bi bi-person-circle"></i> 
                <?php echo htmlspecialchars($_SESSION['username']); ?> (Admin)
            </span>
            <a href="../logout.php" class="btn btn-logout btn-sm">
                <i class="bi bi-box-arrow-right"></i> Logout
            </a>
        </div>
    </div>
</nav>

<!-- Bootstrap JS for navbar toggle -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>