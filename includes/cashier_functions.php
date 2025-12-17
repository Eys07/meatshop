<?php
include 'db_connect.php';

// --- Get active shift for cashier ---
function getOpenShift($cashier_id){
    global $conn;
    $stmt = $conn->prepare("SELECT * FROM shifts WHERE cashier_id=? AND end_time IS NULL LIMIT 1");
    $stmt->bind_param("i", $cashier_id);
    $stmt->execute();
    $result = $stmt->get_result();
    return $result->fetch_assoc();
}

// --- Start a new shift ---
function startShift($cashier_id, $initial_cash){
    global $conn;
    $cashier_name = $_SESSION['username'];
    $stmt = $conn->prepare("INSERT INTO shifts (cashier_id, start_time, initial_cash) VALUES (?, NOW(), ?)");
    $stmt->bind_param("id", $cashier_id, $initial_cash);
    $stmt->execute();
}

// --- End shift ---
function endShift($shift_id, $final_cash){
    global $conn;
    $stmt = $conn->prepare("UPDATE shifts SET end_time=NOW(), final_cash=? WHERE id=?");
    $stmt->bind_param("di", $final_cash, $shift_id);
    $stmt->execute();
}

// --- Cash In ---
function cashIn($shift_id, $amount){
    global $conn;
    $stmt = $conn->prepare("INSERT INTO shift_cash_in (shift_id, amount) VALUES (?, ?)");
    $stmt->bind_param("id", $shift_id, $amount);
    $stmt->execute();
}

// --- Cash Out ---
function cashOut($shift_id, $amount){
    global $conn;
    $stmt = $conn->prepare("INSERT INTO shift_cash_out (shift_id, amount) VALUES (?, ?)");
    $stmt->bind_param("id", $shift_id, $amount);
    $stmt->execute();
}

// --- Get all products (Pork + Beef) ---
function getAllProducts(){
    global $conn;
    $stmt = $conn->prepare("SELECT id, cut_name, price_per_kg, category, animal_type FROM meat_cuts WHERE animal_type IN ('pig','cow')");
    $stmt->execute();
    $result = $stmt->get_result();
    $products = [];
    while($row = $result->fetch_assoc()){
        $products[] = $row;
    }
    return $products;
}

// --- Get orders for a specific cashier ---
function getCashierOrders($cashier_id){
    global $conn;
    $stmt = $conn->prepare("
        SELECT o.id, o.total_amount, o.created_at, o.payment_status 
        FROM orders o
        WHERE o.user_id = ?
        ORDER BY o.created_at DESC
    ");
    $stmt->bind_param("i", $cashier_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $orders = [];
    while($row = $result->fetch_assoc()){
        $orders[] = $row;
    }
    return $orders;
}
?>
