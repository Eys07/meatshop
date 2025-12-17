<?php
include "inventory_functions.php";
include "../db_connect.php";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $product_id = $_POST['product_id'];
    $change = $_POST['change'];

    updateStock($conn, $product_id, $change);
}

header("Location: ../admin_inventory.php");
exit();
?>
