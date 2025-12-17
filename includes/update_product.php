<?php
session_start();
require_once 'db_connect.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = intval($_POST['id']);
    $name = $conn->real_escape_string($_POST['name']);
    $description = $conn->real_escape_string($_POST['description'] ?? '');
    $price = floatval($_POST['price']);
    $stock_quantity = intval($_POST['stock_quantity']);
    $category = $conn->real_escape_string($_POST['category'] ?? '');
    $unit = $conn->real_escape_string($_POST['unit'] ?? '');
    $min_stock_level = intval($_POST['min_stock_level'] ?? 10);
    $current_image = $conn->real_escape_string($_POST['current_image'] ?? '');
    
    // Handle image upload
    $image_url = $current_image;
    
    // Check if remove image checkbox is checked
    if (isset($_POST['remove_image']) && $_POST['remove_image'] == '1') {
        if (!empty($image_url)) {
            $old_image_path = '../assets/img/products/' . $image_url;
            if (file_exists($old_image_path)) {
                unlink($old_image_path);
            }
            $image_url = '';
        }
    }
    
    // Handle new image upload
    if (isset($_FILES['image']) && $_FILES['image']['error'] === 0) {
        $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
        $max_size = 2 * 1024 * 1024; // 2MB
        
        if (in_array($_FILES['image']['type'], $allowed_types) && $_FILES['image']['size'] <= $max_size) {
            // Delete old image if exists
            if (!empty($image_url)) {
                $old_image_path = '../assets/img/products/' . $image_url;
                if (file_exists($old_image_path)) {
                    unlink($old_image_path);
                }
            }
            
            $extension = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
            $filename = uniqid() . '.' . $extension;
            $upload_path = '../assets/img/products/' . $filename;
            
            if (move_uploaded_file($_FILES['image']['tmp_name'], $upload_path)) {
                $image_url = $filename;
            }
        }
    }
    
    $stmt = $conn->prepare("UPDATE products SET name = ?, description = ?, price = ?, stock_quantity = ?, category = ?, unit = ?, image_url = ?, min_stock_level = ?, updated_at = NOW() WHERE id = ?");
    $stmt->bind_param("ssdissisii", $name, $description, $price, $stock_quantity, $category, $unit, $image_url, $min_stock_level, $id);
    
    if ($stmt->execute()) {
        header("Location: ../admin/admin_products.php?success=updated");
    } else {
        header("Location: ../admin/admin_products.php?error=Failed to update product");
    }
    $stmt->close();
    exit();
}
?>