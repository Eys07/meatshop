<?php

function getAllProducts($conn) {
    $sql = "SELECT * FROM products ORDER BY name ASC";
    return $conn->query($sql);
}

function getProductById($conn, $id) {
    $stmt = $conn->prepare("SELECT * FROM products WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}

function insertProduct($conn, $name, $category, $price, $stock) {
    $stmt = $conn->prepare("INSERT INTO products (name, category, price, stock) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("ssdi", $name, $category, $price, $stock);
    return $stmt->execute();
}

function updateProductDetails($conn, $id, $name, $category, $price, $stock) {
    $stmt = $conn->prepare("UPDATE products SET name=?, category=?, price=?, stock=? WHERE id=?");
    $stmt->bind_param("ssdii", $name, $category, $price, $stock, $id);
    return $stmt->execute();
}

function deleteProductById($conn, $id) {
    $stmt = $conn->prepare("DELETE FROM products WHERE id=?");
    $stmt->bind_param("i", $id);
    return $stmt->execute();
}

function updateStock($conn, $product_id, $quantity_change) {
    $stmt = $conn->prepare("UPDATE products SET stock = stock + ? WHERE id=?");
    $stmt->bind_param("ii", $quantity_change, $product_id);
    return $stmt->execute();
}

?>
