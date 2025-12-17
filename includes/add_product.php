<?php
// Start session
session_start();

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

// Include database connection - MySQLi version
require_once '../includes/db_connect.php';

// Check if database connection was successful
if (!isset($conn) || $conn->connect_error) {
    die("Database connection failed. Please check your database configuration.");
}

$username = $_SESSION['username'];

// Handle product actions
$action = $_GET['action'] ?? '';
$product_id = $_GET['id'] ?? '';
$message = '';
$message_type = '';

// Delete product
if ($action === 'delete' && !empty($product_id)) {
    try {
        // Simple delete for now
        $stmt = $conn->prepare("DELETE FROM products WHERE id = ?");
        $stmt->bind_param("i", $product_id);
        if ($stmt->execute()) {
            $message = "Product deleted successfully!";
            $message_type = "success";
        } else {
            $message = "Failed to delete product!";
            $message_type = "danger";
        }
        $stmt->close();
    } catch (Exception $e) {
        $message = "Error deleting product: " . $e->getMessage();
        $message_type = "danger";
    }
}

try {
    // Fetch all products
    $result = $conn->query("SELECT * FROM products ORDER BY created_at DESC");
    $products = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $products[] = $row;
        }
        $result->free();
    }

    // Count products for stats
    $total_products = count($products);
    $in_stock_count = 0;
    $low_stock_count = 0;
    $out_of_stock_count = 0;

    foreach ($products as $product) {
        if ($product['stock_quantity'] <= 0) {
            $out_of_stock_count++;
        } elseif ($product['stock_quantity'] <= 10) {
            $low_stock_count++;
        } else {
            $in_stock_count++;
        }
    }

    // Fetch categories for filtering
    $cat_result = $conn->query("SELECT DISTINCT category FROM products WHERE category IS NOT NULL AND category != '' ORDER BY category");
    $categories = [];
    if ($cat_result) {
        while ($row = $cat_result->fetch_assoc()) {
            $categories[] = $row['category'];
        }
        $cat_result->free();
    }
    
} catch (Exception $e) {
    $products = [];
    $categories = [];
    $message = "Error fetching products: " . $e->getMessage();
    $message_type = "danger";
}

// Check for success messages
if (isset($_GET['success'])) {
    $message = $_GET['success'] === 'added' ? 'Product added successfully!' : 'Product updated successfully!';
    $message_type = 'success';
}
?>