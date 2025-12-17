<?php
session_start();
$error = "";
$pdo = null;

try {
    // Include database connection
    require_once 'includes/db_connect.php';
    
    // Check if connection was successful
    if (!isset($pdo) || !($pdo instanceof PDO)) {
        throw new Exception("Database connection not established.");
    }
    
    // Process login form
    if ($_SERVER["REQUEST_METHOD"] == "POST") {
        // Get form data
        $username = trim($_POST["username"] ?? '');
        $password = trim($_POST["password"] ?? '');
        $role = trim($_POST["role"] ?? '');
        
        // Validate inputs
        if (empty($username) || empty($password) || empty($role)) {
            $error = "All fields are required.";
        } else {
            // Prepare SQL query
            $sql = "SELECT * FROM users WHERE username = :username AND role = :role AND status = 'active'";
            $stmt = $pdo->prepare($sql);
            $stmt->bindParam(':username', $username, PDO::PARAM_STR);
            $stmt->bindParam(':role', $role, PDO::PARAM_STR);
            $stmt->execute();
            
            // Check if user exists
            if ($stmt->rowCount() > 0) {
                $user = $stmt->fetch();
                
                // Verify password (plain text for school project)
                if ($password === $user['password']) {
                    // Set session variables
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['role'] = $user['role'];
                    
                    // Redirect based on role
                    switch ($user['role']) {
                        case 'admin':
                            header("Location: admin/admin_dashboard.php");
                            exit();
                        case 'cashier':
                            header("Location: cashier/cashier_dashboard.php");
                            exit();
                        case 'butcher':
                            header("Location: butcher/butcher_dashboard.php");
                            exit();
                        default:
                            $error = "Invalid user role.";
                    }
                } else {
                    $error = "Invalid password.";
                }
            } else {
                $error = "User not found, inactive, or role mismatch.";
            }
        }
    }
} catch (PDOException $e) {
    $error = "Database error: " . $e->getMessage();
    error_log("Login PDO Error: " . $e->getMessage());
} catch (Exception $e) {
    $error = $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Delfin Meat Shop</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        :root {
            --primary-color: #D35400;
            --secondary-color: #E67E22;
            --light-color: #FFF8F1;
            --dark-color: #922B21;
        }
        
        body {
            background: linear-gradient(135deg, var(--light-color) 0%, #FFEEDB 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            margin: 0;
            padding: 0;
        }
        
        .meat-header {
            background: linear-gradient(90deg, var(--dark-color) 0%, var(--primary-color) 100%);
            color: white;
            padding: 1.5rem 0;
            box-shadow: 0 4px 12px rgba(146, 43, 33, 0.2);
            position: relative;
            overflow: hidden;
        }
        
        .meat-header::before {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-image: url('data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100" preserveAspectRatio="none"><path fill="%23ffffff" opacity="0.1" d="M0,0 L100,0 L100,100 Z" /></svg>');
            background-size: cover;
        }
        
        .meat-header h1 {
            font-weight: 700;
            text-shadow: 2px 2px 4px rgba(0,0,0,0.3);
            position: relative;
            z-index: 1;
        }
        
        .meat-header .subtitle {
            font-size: 1.1rem;
            opacity: 0.9;
            position: relative;
            z-index: 1;
        }
        
        .main-container {
            display: flex;
            flex-direction: column;
            min-height: 100vh;
        }
        
        .content-wrapper {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2rem 1rem;
        }
        
        .center-container {
            display: flex;
            justify-content: center;
            align-items: center;
            width: 100%;
        }
        
        .login-card {
            background: white;
            border-radius: 20px;
            box-shadow: 0 10px 30px rgba(211, 84, 0, 0.15);
            border: none;
            overflow: hidden;
            width: 100%;
            max-width: 420px;
            transition: transform 0.3s ease;
        }
        
        .login-card:hover {
            transform: translateY(-5px);
        }
        
        .login-header {
            background: linear-gradient(90deg, var(--primary-color) 0%, var(--secondary-color) 100%);
            color: white;
            padding: 2rem;
            text-align: center;
            position: relative;
        }
        
        .login-header::after {
            content: "";
            position: absolute;
            bottom: -20px;
            left: 50%;
            transform: translateX(-50%);
            width: 40px;
            height: 40px;
            background: white;
            border-radius: 50%;
        }
        
        .login-icon {
            font-size: 3.5rem;
            margin-bottom: 1rem;
            display: block;
        }
        
        .login-body {
            padding: 2.5rem 2rem;
        }
        
        .form-floating {
            margin-bottom: 1.5rem;
        }
        
        .form-control {
            border: 2px solid #e9ecef;
            border-radius: 10px;
            padding: 1rem 0.75rem;
            transition: all 0.3s;
        }
        
        .form-control:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 0.25rem rgba(211, 84, 0, 0.25);
        }
        
        .form-floating label {
            padding: 1rem 0.75rem;
        }
        
        .form-select {
            border: 2px solid #e9ecef;
            border-radius: 10px;
            padding: 1rem 0.75rem;
            height: auto;
        }
        
        .form-select:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 0.25rem rgba(211, 84, 0, 0.25);
        }
        
        .btn-login {
            background: linear-gradient(90deg, var(--primary-color) 0%, var(--secondary-color) 100%);
            color: white;
            border: none;
            border-radius: 10px;
            padding: 1rem;
            font-weight: 600;
            font-size: 1.1rem;
            transition: all 0.3s;
            width: 100%;
            margin-top: 1rem;
        }
        
        .btn-login:hover {
            background: linear-gradient(90deg, #A04000 0%, #D35400 100%);
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(211, 84, 0, 0.3);
        }
        
        .alert-danger {
            background-color: #FDEDED;
            border-color: #F5C6CB;
            color: #721C24;
            border-radius: 10px;
            padding: 1rem;
        }
        
        .meat-footer {
            background: var(--dark-color);
            color: white;
            padding: 1.5rem 0;
            text-align: center;
        }
        
        .demo-credentials {
            background: #F8F9FA;
            border-radius: 10px;
            padding: 1.5rem;
            margin-top: 2rem;
            border-left: 4px solid var(--primary-color);
        }
        
        .demo-credentials h6 {
            color: var(--primary-color);
            font-weight: 600;
            margin-bottom: 1rem;
        }
        
        .credential-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 0.5rem;
            font-size: 0.9rem;
        }
        
        .credential-role {
            font-weight: 600;
            color: var(--dark-color);
        }
        
        .credential-details {
            font-family: monospace;
            color: #666;
        }
        
        /* Database error styling */
        .db-error {
            background-color: #fff3cd;
            border: 1px solid #ffc107;
            color: #856404;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            text-align: center;
        }
        
        /* Animation for login icon */
        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.1); }
            100% { transform: scale(1); }
        }
        
        .login-icon {
            animation: pulse 2s infinite;
        }
        
        /* Centering adjustments */
        .container {
            width: 100%;
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 15px;
        }
        
        /* Ensure everything is centered */
        .text-center {
            text-align: center;
        }
        
        /* Responsive adjustments */
        @media (max-width: 576px) {
            .login-card {
                margin: 0 1rem;
                max-width: 100%;
            }
            
            .login-body {
                padding: 2rem 1.5rem;
            }
            
            .meat-header h1 {
                font-size: 1.8rem;
            }
        }
        
        @media (min-width: 768px) {
            .login-card {
                max-width: 420px;
            }
        }
    </style>
</head>
<body>
    <div class="main-container">
        <header class="meat-header">
            <div class="container text-center">
                <h1 class="display-4">Delfin Meat Shop</h1>
                <div class="subtitle">Quality Meat Processing & Sales</div>
            </div>
        </header>

        <div class="content-wrapper">
            <div class="center-container">
                <div class="login-card">
                    <div class="login-header">
                        <i class="bi bi-shop login-icon"></i>
                        <h3>Login</h3>
                    </div>
                    
                    <div class="login-body">
                        <?php if (!empty($error)): ?>
                            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                <i class="bi bi-exclamation-triangle-fill"></i> 
                                <?php echo htmlspecialchars($error); ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>

                        <form method="POST" action="">
                            <div class="form-floating mb-3">
                                <input type="text" class="form-control" id="username" name="username" 
                                       placeholder="Enter username" required 
                                       value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>">
                                <label for="username">
                                    <i class="bi bi-person-circle me-2"></i>Username
                                </label>
                            </div>

                            <div class="form-floating mb-3">
                                <input type="password" class="form-control" id="password" name="password" 
                                       placeholder="Enter password" required>
                                <label for="password">
                                    <i class="bi bi-key me-2"></i>Password
                                </label>
                            </div>

                            <div class="mb-4">
                                <label class="form-label fw-bold">Login as:</label>
                                <select class="form-select" name="role" required>
                                    <option value="">Select your role</option>
                                    <option value="admin" <?php echo (isset($_POST['role']) && $_POST['role'] == 'admin') ? 'selected' : ''; ?>>Administrator</option>
                                    <option value="cashier" <?php echo (isset($_POST['role']) && $_POST['role'] == 'cashier') ? 'selected' : ''; ?>>Cashier</option>
                                    <option value="butcher" <?php echo (isset($_POST['role']) && $_POST['role'] == 'butcher') ? 'selected' : ''; ?>>Butcher</option>
                                </select>
                            </div>

                            <button type="submit" class="btn btn-login">
                                <i class="bi bi-box-arrow-in-right me-2"></i>Login to Dashboard
                            </button>
                        </form>
                        
                        <!-- Demo credentials for testing -->
                        <div class="demo-credentials mt-4">
                            <h6><i class="bi bi-info-circle me-2"></i>Demo Credentials:</h6>
                            <div class="credential-item">
                                <span class="credential-role">Admin:</span>
                                <span class="credential-details">admin / admin123</span>
                            </div>
                            <div class="credential-item">
                                <span class="credential-role">Cashier:</span>
                                <span class="credential-details">cashier / cashier123</span>
                            </div>
                            <div class="credential-item">
                                <span class="credential-role">Butcher:</span>
                                <span class="credential-details">butcher / butcher123</span>
                            </div>
                            <div class="text-muted mt-2">
                                <small><i class="bi bi-lightbulb"></i> Make sure users table exists in your database</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <footer class="meat-footer">
            <div class="container">
                <p class="mb-0">&copy; <?php echo date('Y'); ?> Delfin Meat Shop. All rights reserved.</p>
                <small>Meat Processing Management System</small>
            </div>
        </footer>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const alert = document.querySelector('.alert');
            if (alert) {
                setTimeout(() => {
                    const bsAlert = new bootstrap.Alert(alert);
                    bsAlert.close();
                }, 5000);
            }
            
            const roleSelect = document.querySelector('select[name="role"]');
            if (roleSelect) {
                roleSelect.addEventListener('change', function() {
                    if (this.value) {
                        this.classList.add('is-valid');
                    } else {
                        this.classList.remove('is-valid');
                    }
                });
            }
        });
    </script>
</body>
</html>