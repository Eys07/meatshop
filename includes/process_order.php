<?php
session_start();
include 'db_connect.php';
include 'cashier_functions.php';

header('Content-Type: application/json');

if(!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'cashier'){
    echo json_encode(['status'=>'error','message'=>'Unauthorized']);
    exit();
}

$user_id = $_SESSION['user_id'];
$shift = getOpenShift($user_id);

if(!$shift){
    echo json_encode(['status'=>'error','message'=>'No active shift. Start your shift first.']);
    exit();
}

// Get POST data
$data = json_decode(file_get_contents("php://input"), true);
$customer = $data['customer'] ?? "Walk-in";
$payment_method = $data['payment_method'] ?? "Cash";
$order_items = $data['items'] ?? [];

if(empty($order_items)){
    echo json_encode(['status'=>'error','message'=>'No items in order']);
    exit();
}

// Calculate totals
$subtotal = 0;
foreach($order_items as $item){
    $subtotal += $item['qty'] * $item['price'];
}
$tax = $subtotal * 0.08;
$total = $subtotal + $tax;

// Insert order
$stmt = $conn->prepare("INSERT INTO orders (order_number, user_id, customer_id, total_amount, tax_amount, amount_received, change_due, payment_status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, 'paid', NOW(), NOW())");
$order_number = "ORD".date("YmdHis");
$amount_received = $total; // Assuming full payment
$change_due = 0.00;
$stmt->bind_param("siiddddi", $order_number, $user_id, $customer, $total, $tax, $amount_received, $change_due);
$stmt->execute();
$order_id = $stmt->insert_id;

// Insert order items
$stmt_item = $conn->prepare("INSERT INTO order_items (order_id, cut_id, quantity, price_per_kg, subtotal, created_at) VALUES (?, ?, ?, ?, ?, NOW())");

foreach($order_items as $item){
    $stmt_item->bind_param("iiddd", $order_id, $item['cut_id'], $item['qty'], $item['price'], $item['qty']*$item['price']);
    $stmt_item->execute();
}

// Return success
echo json_encode([
    'status'=>'success',
    'message'=>'Order processed successfully',
    'order_number'=>$order_number,
    'total'=>$total
]);
