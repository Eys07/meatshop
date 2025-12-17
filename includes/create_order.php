<?php
include "sales_functions.php";
include "inventory_functions.php";
include "../db_connect.php";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $items = $_POST['items']; // array: product_id, qty, price
    $payment_type = $_POST['payment_type'];
    $total_amount = $_POST['total_amount'];

    $order_id = createOrder($conn, $total_amount, $payment_type);

    foreach ($items as $item) {
        addOrderItem(
            $conn,
            $order_id,
            $item['product_id'],
            $item['quantity'],
            $item['price']
        );

        // adjust stock
        updateStock($conn, $item['product_id'], -$item['quantity']);
    }
}

header("Location: ../cashier_orders.php");
exit();
?>
