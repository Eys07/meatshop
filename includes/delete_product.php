<?php
session_start();
require_once 'db_connect.php';

if ($_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

$product_id = $_GET['id'] ?? 0;

// Check if product exists
$stmt = $pdo->prepare("SELECT image_url FROM products WHERE id = ?");
$stmt->execute([$product_id]);
$product = $stmt->fetch();

if ($product) {
    // Delete product image if exists
    if (!empty($product['image_url'])) {
        $image_path = '../assets/img/products/' . $product['image_url'];
        if (file_exists($image_path)) {
            unlink($image_path);
        }
    }
    
    // Delete product from database
    $stmt = $pdo->prepare("DELETE FROM products WHERE id = ?");
    $stmt->execute([$product_id]);
    
    $_SESSION['message'] = "Product deleted successfully!";
    $_SESSION['message_type'] = "success";
} else {
    $_SESSION['message'] = "Product not found!";
    $_SESSION['message_type'] = "error";
}

header("Location: ../admin/admin_products.php");
exit();
?>