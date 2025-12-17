<?php
session_start();
require_once '../includes/db_connect.php';

// Check if user is logged in and is cashier
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'cashier') {
    header("Location: ../login.php");
    exit();
}

$username = $_SESSION['username'];
$cashier_id = $_SESSION['user_id'];

// Initialize cart in session if not exists
if (!isset($_SESSION['pos_cart'])) {
    $_SESSION['pos_cart'] = [];
    $_SESSION['pos_total'] = 0;
    $_SESSION['pos_items'] = 0;
}

// Handle add to cart
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_to_cart'])) {
    $inventory_id = $_POST['inventory_id'];
    $quantity = floatval($_POST['quantity']);
    
    // Get inventory item details from inventory table
    $stmt = $pdo->prepare("SELECT * FROM inventory WHERE id = ?");
    $stmt->execute([$inventory_id]);
    $inventory_item = $stmt->fetch();
    
    if ($inventory_item && $inventory_item['stock_kg'] >= $quantity) {
        // Check if product already in cart
        $found = false;
        foreach ($_SESSION['pos_cart'] as &$item) {
            if ($item['inventory_id'] == $inventory_id) {
                $item['quantity'] += $quantity;
                $item['subtotal'] = $item['quantity'] * $item['price_per_kg'];
                $found = true;
                break;
            }
        }
        
        if (!$found) {
            // Get price and image from meat_cuts table
            $cut_name = $inventory_item['cut_type'];
            $animal_type = strtolower($inventory_item['animal']) == 'pork' ? 'pig' : 'cow';
            
            // Remove "Beef " prefix if present for matching
            $clean_cut_name = str_replace('Beef ', '', $cut_name);
            
            // Try exact match first
            $price_stmt = $pdo->prepare("SELECT price_per_kg, image_filename FROM meat_cuts WHERE animal_type = ? AND cut_name = ? LIMIT 1");
            $price_stmt->execute([$animal_type, $clean_cut_name]);
            $price_data = $price_stmt->fetch();
            
            $price_per_kg = 0;
            $image_filename = '';
            
            if ($price_data) {
                $price_per_kg = floatval($price_data['price_per_kg']);
                $image_filename = $price_data['image_filename'] ?? '';
            } else {
                // Try with original name (including "Beef ")
                $price_stmt2 = $pdo->prepare("SELECT price_per_kg, image_filename FROM meat_cuts WHERE animal_type = ? AND cut_name = ? LIMIT 1");
                $price_stmt2->execute([$animal_type, $cut_name]);
                $price_data2 = $price_stmt2->fetch();
                
                if ($price_data2) {
                    $price_per_kg = floatval($price_data2['price_per_kg']);
                    $image_filename = $price_data2['image_filename'] ?? '';
                } else {
                    // Try fuzzy matching
                    $fuzzy_stmt = $pdo->prepare("SELECT price_per_kg, image_filename FROM meat_cuts WHERE animal_type = ? AND (cut_name LIKE ? OR ? LIKE CONCAT('%', cut_name, '%')) LIMIT 1");
                    $search_term = '%' . $clean_cut_name . '%';
                    $fuzzy_stmt->execute([$animal_type, $search_term, $cut_name]);
                    $fuzzy_data = $fuzzy_stmt->fetch();
                    
                    if ($fuzzy_data) {
                        $price_per_kg = floatval($fuzzy_data['price_per_kg']);
                        $image_filename = $fuzzy_data['image_filename'] ?? '';
                    } else {
                        // Use default images based on animal type and cut
                        if ($animal_type == 'pig') {
                            $pork_defaults = [
                                'Pork Belly' => ['price' => 280, 'image' => 'pork_belly.jpg'],
                                'Pork Jowl' => ['price' => 180, 'image' => 'pork_jowl.jpg'],
                                'Pork Leg' => ['price' => 220, 'image' => 'pork_leg.jpg'],
                                'Pork Loin' => ['price' => 300, 'image' => 'pork_loin.jpg'],
                                'Pork Shoulder' => ['price' => 200, 'image' => 'pork_shoulder.jpg'],
                                'Pork Spare Ribs' => ['price' => 250, 'image' => 'pork_spare_ribs.jpg']
                            ];
                            
                            if (isset($pork_defaults[$cut_name])) {
                                $price_per_kg = floatval($pork_defaults[$cut_name]['price']);
                                $image_filename = $pork_defaults[$cut_name]['image'];
                            } else {
                                $price_per_kg = 200.00;
                                $image_filename = 'default_pork.jpg';
                            }
                        } else {
                            $beef_defaults = [
                                'Beef Brisket' => ['price' => 350, 'image' => 'beef_brisket.jpg'],
                                'Beef Chuck' => ['price' => 400, 'image' => 'beef_loin.jpg'],
                                'Beef Flank' => ['price' => 380, 'image' => 'beef_shank.jpg'],
                                'Beef Loin' => ['price' => 550, 'image' => 'beef_tenderloin.jpg'],
                                'Beef Plate' => ['price' => 320, 'image' => 'beef_brisket.jpg'],
                                'Beef Rib' => ['price' => 480, 'image' => 'beef_ribeye.jpg'],
                                'Beef Round' => ['price' => 320, 'image' => 'beef_round.jpg'],
                                'Beef Shank' => ['price' => 300, 'image' => 'beef_shank.jpg']
                            ];
                            
                            if (isset($beef_defaults[$cut_name])) {
                                $price_per_kg = floatval($beef_defaults[$cut_name]['price']);
                                $image_filename = $beef_defaults[$cut_name]['image'];
                            } else {
                                $price_per_kg = 300.00;
                                $image_filename = 'default_beef.jpg';
                            }
                        }
                    }
                }
            }
            
            // Set default image if none provided
            if (empty($image_filename)) {
                $image_filename = ($animal_type == 'pig') ? 'default_pork.jpg' : 'default_beef.jpg';
            }
            
            $cart_item = [
                'inventory_id' => $inventory_item['id'],
                'animal' => $inventory_item['animal'],
                'cut_type' => $inventory_item['cut_type'],
                'price_per_kg' => $price_per_kg,
                'quantity' => $quantity,
                'subtotal' => $price_per_kg * $quantity,
                'image_filename' => $image_filename
            ];
            $_SESSION['pos_cart'][] = $cart_item;
        }
        
        // Update totals
        updateCartTotals();
        
        $_SESSION['pos_message'] = [
            'type' => 'success',
            'text' => 'Item added to cart'
        ];
    } else {
        $_SESSION['pos_message'] = [
            'type' => 'danger',
            'text' => 'Insufficient stock or item not found'
        ];
    }
    
    header("Location: cashier_pos.php");
    exit();
}

// Handle remove from cart
if (isset($_GET['remove_item'])) {
    $index = $_GET['remove_item'];
    if (isset($_SESSION['pos_cart'][$index])) {
        unset($_SESSION['pos_cart'][$index]);
        $_SESSION['pos_cart'] = array_values($_SESSION['pos_cart']);
        updateCartTotals();
        
        $_SESSION['pos_message'] = [
            'type' => 'info',
            'text' => 'Item removed from cart'
        ];
    }
    header("Location: cashier_pos.php");
    exit();
}

// Handle clear cart
if (isset($_GET['clear_cart'])) {
    $_SESSION['pos_cart'] = [];
    $_SESSION['pos_total'] = 0;
    $_SESSION['pos_items'] = 0;
    
    $_SESSION['pos_message'] = [
        'type' => 'info',
        'text' => 'Cart cleared'
    ];
    header("Location: cashier_pos.php");
    exit();
}

// Handle update quantity
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_quantity'])) {
    $index = $_POST['item_index'];
    $new_quantity = floatval($_POST['quantity']);
    
    if (isset($_SESSION['pos_cart'][$index])) {
        // Check stock availability
        $inventory_id = $_SESSION['pos_cart'][$index]['inventory_id'];
        $stmt = $pdo->prepare("SELECT stock_kg FROM inventory WHERE id = ?");
        $stmt->execute([$inventory_id]);
        $stock_result = $stmt->fetch();
        
        if ($stock_result && $new_quantity > 0 && $new_quantity <= $stock_result['stock_kg']) {
            $_SESSION['pos_cart'][$index]['quantity'] = $new_quantity;
            $_SESSION['pos_cart'][$index]['subtotal'] = 
                $_SESSION['pos_cart'][$index]['price_per_kg'] * $new_quantity;
            updateCartTotals();
            
            $_SESSION['pos_message'] = [
                'type' => 'success',
                'text' => 'Quantity updated'
            ];
        } else {
            $_SESSION['pos_message'] = [
                'type' => 'danger',
                'text' => 'Insufficient stock available'
            ];
        }
    }
    header("Location: cashier_pos.php");
    exit();
}

// Handle checkout - AJAX version
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['checkout'])) {
    $payment_method = 'cash'; // Force cash only
    $amount_paid = floatval($_POST['amount_paid']);
    $total = $_SESSION['pos_total'];
    $change = $amount_paid - $total;
    
    if ($amount_paid < $total) {
        echo json_encode([
            'success' => false,
            'message' => 'Insufficient payment amount'
        ]);
        exit();
    }
    
    try {
        $pdo->beginTransaction();
        
        // Generate order number
        $order_number = 'ORD' . date('YmdHis') . rand(100, 999);
        
        // Create order in orders table
        $order_stmt = $pdo->prepare("INSERT INTO orders (order_number, user_id, total_amount, amount_received, change_due, payment_status) 
                                VALUES (?, ?, ?, ?, ?, 'paid')");
        $order_stmt->execute([$order_number, $cashier_id, $total, $amount_paid, $change]);
        $order_id = $pdo->lastInsertId();
        
        // Create sale in sales table
        $sale_date = date('Y-m-d H:i:s');
        $sale_stmt = $pdo->prepare("INSERT INTO sales (sale_date, total_amount, payment_status, processed_by, created_at) 
                                VALUES (?, ?, 'paid', ?, NOW())");
        $sale_stmt->execute([$sale_date, $total, $cashier_id]);
        $sale_id = $pdo->lastInsertId();
        
        // Add sale items and update inventory
        foreach ($_SESSION['pos_cart'] as $item) {
            // Ensure price_per_kg is numeric
            $price_per_kg = floatval($item['price_per_kg']);
            $quantity = floatval($item['quantity']);
            $subtotal = floatval($item['subtotal']);
            
            // Add to sale_items
            $sale_item_stmt = $pdo->prepare("INSERT INTO sale_items (sale_id, inventory_id, quantity_kg, price_per_kg, subtotal) 
                                    VALUES (?, ?, ?, ?, ?)");
            $sale_item_stmt->execute([$sale_id, $item['inventory_id'], $quantity, $price_per_kg, $subtotal]);
            
            // Update inventory stock
            $inventory_stmt = $pdo->prepare("UPDATE inventory SET stock_kg = stock_kg - ? WHERE id = ?");
            $inventory_stmt->execute([$quantity, $item['inventory_id']]);
        }
        
        // Update cashier shift if exists
        $shift_stmt = $pdo->prepare("SELECT id, final_cash FROM shifts WHERE cashier_id = ? AND end_time IS NULL ORDER BY start_time DESC LIMIT 1");
        $shift_stmt->execute([$cashier_id]);
        $shift = $shift_stmt->fetch();
        
        if ($shift) {
            $new_cash = floatval($shift['final_cash']) + $total;
            $update_shift_stmt = $pdo->prepare("UPDATE shifts SET final_cash = ? WHERE id = ?");
            $update_shift_stmt->execute([$new_cash, $shift['id']]);
        }
        
        $pdo->commit();
        
        // Calculate total weight
        $total_weight = 0;
        $receipt_items = [];
        foreach ($_SESSION['pos_cart'] as $item) {
            $total_weight += floatval($item['quantity']);
            // Ensure all numeric values are properly formatted
            $receipt_items[] = [
                'inventory_id' => $item['inventory_id'],
                'animal' => $item['animal'],
                'cut_type' => $item['cut_type'],
                'price_per_kg' => floatval($item['price_per_kg']),
                'quantity' => floatval($item['quantity']),
                'subtotal' => floatval($item['subtotal']),
                'image_filename' => $item['image_filename'] ?? ''
            ];
        }
        
        // Store receipt data for modal display
        $receipt_data = [
            'success' => true,
            'order_number' => $order_number,
            'sale_id' => $sale_id,
            'order_id' => $order_id,
            'total' => floatval($total),
            'amount_paid' => floatval($amount_paid),
            'change' => floatval($change),
            'payment_method' => $payment_method,
            'items' => $receipt_items,
            'date' => $sale_date,
            'cashier' => $username,
            'time' => date('h:i:s A'),
            'total_weight' => floatval($total_weight)
        ];
        
        // Clear cart - THIS SHOULD HAPPEN AFTER SUCCESSFUL CHECKOUT
        $_SESSION['pos_cart'] = [];
        $_SESSION['pos_total'] = 0;
        $_SESSION['pos_items'] = 0;
        
        // Store receipt data in session for display
        $_SESSION['last_receipt'] = $receipt_data;
        
        // Return JSON response with receipt data
        echo json_encode([
            'success' => true,
            'receipt_data' => $receipt_data,
            'items' => $receipt_items,
            'total_weight' => $total_weight
        ]);
        exit();
        
    } catch (Exception $e) {
        $pdo->rollBack();
        error_log("Checkout error: " . $e->getMessage());
        
        echo json_encode([
            'success' => false,
            'message' => 'Error processing sale: ' . $e->getMessage()
        ]);
        exit();
    }
}

// Handle next order - Clear cart for next customer
if (isset($_GET['next_order'])) {
    $_SESSION['pos_cart'] = [];
    $_SESSION['pos_total'] = 0;
    $_SESSION['pos_items'] = 0;
    
    $_SESSION['pos_message'] = [
        'type' => 'info',
        'text' => 'Ready for next customer'
    ];
    header("Location: cashier_pos.php");
    exit();
}

// Handle order cancellation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_order'])) {
    $order_id = intval($_POST['order_id']);
    $order_number = $_POST['order_number'];
    
    try {
        $pdo->beginTransaction();
        
        // Check if order exists and is paid
        $check_stmt = $pdo->prepare("SELECT payment_status FROM orders WHERE id = ?");
        $check_stmt->execute([$order_id]);
        $check_result = $check_stmt->fetch();
        
        if ($check_result && $check_result['payment_status'] === 'paid') {
            // Get sale ID from order
            $sale_stmt = $pdo->prepare("SELECT s.id FROM sales s 
                                        WHERE s.processed_by = ? 
                                        AND s.total_amount = (SELECT total_amount FROM orders WHERE id = ?)
                                        AND DATE(s.created_at) = CURDATE()
                                        LIMIT 1");
            $sale_stmt->execute([$cashier_id, $order_id]);
            $sale_result = $sale_stmt->fetch();
            $sale_id = $sale_result['id'] ?? 0;
            
            if ($sale_id > 0) {
                // Get sale items to restore inventory
                $items_stmt = $pdo->prepare("SELECT inventory_id, quantity_kg FROM sale_items WHERE sale_id = ?");
                $items_stmt->execute([$sale_id]);
                $items_result = $items_stmt->fetchAll();
                
                // Restore inventory for each item
                foreach ($items_result as $item) {
                    $restore_stmt = $pdo->prepare("UPDATE inventory SET stock_kg = stock_kg + ? WHERE id = ?");
                    $restore_stmt->execute([floatval($item['quantity_kg']), $item['inventory_id']]);
                }
                
                // Update cashier shift
                $sale_amount_stmt = $pdo->prepare("SELECT total_amount FROM sales WHERE id = ?");
                $sale_amount_stmt->execute([$sale_id]);
                $sale_amount_result = $sale_amount_stmt->fetch();
                $sale_amount = floatval($sale_amount_result['total_amount'] ?? 0);
                
                if ($sale_amount > 0) {
                    $shift_stmt = $pdo->prepare("SELECT id, final_cash FROM shifts WHERE cashier_id = ? AND end_time IS NULL ORDER BY start_time DESC LIMIT 1");
                    $shift_stmt->execute([$cashier_id]);
                    $shift = $shift_stmt->fetch();
                    
                    if ($shift) {
                        $new_cash = floatval($shift['final_cash']) - $sale_amount;
                        
                        $update_stmt = $pdo->prepare("UPDATE shifts SET final_cash = ? WHERE id = ?");
                        $update_stmt->execute([$new_cash, $shift['id']]);
                    }
                }
                
                // Update order status to cancelled
                $update_order_stmt = $pdo->prepare("UPDATE orders SET payment_status = 'cancelled' WHERE id = ?");
                $update_order_stmt->execute([$order_id]);
                
                // Update sale status
                $update_sale_stmt = $pdo->prepare("UPDATE sales SET payment_status = 'unpaid' WHERE id = ?");
                $update_sale_stmt->execute([$sale_id]);
                
                $pdo->commit();
                
                echo json_encode([
                    'success' => true,
                    'message' => 'Order #' . $order_number . ' has been cancelled successfully. Inventory restored.'
                ]);
            } else {
                echo json_encode([
                    'success' => false,
                    'message' => 'Sale record not found for this order.'
                ]);
            }
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'Cannot cancel order. Only paid orders can be cancelled through POS.'
            ]);
        }
        
    } catch (Exception $e) {
        $pdo->rollBack();
        echo json_encode([
            'success' => false,
            'message' => 'Error cancelling order: ' . $e->getMessage()
        ]);
    }
    exit();
}

// Function to update cart totals
function updateCartTotals() {
    $total = 0;
    $items = 0;
    
    foreach ($_SESSION['pos_cart'] as $item) {
        $total += floatval($item['subtotal']);
        $items += floatval($item['quantity']);
    }
    
    $_SESSION['pos_total'] = $total;
    $_SESSION['pos_items'] = $items;
}

// Get inventory items for display
$inventory_items = [];
$categories = ['Pork', 'Beef'];

// Get all inventory items with stock > 0
try {
    $inventory_query = "SELECT * FROM inventory WHERE stock_kg > 0 ORDER BY animal, cut_type";
    $inventory_result = $pdo->query($inventory_query);
    $inventory_items = $inventory_result->fetchAll();
} catch (Exception $e) {
    error_log("Error fetching inventory: " . $e->getMessage());
    $inventory_items = [];
}

// Get cashier shift information
$shift_balance = 0;
try {
    $shift_stmt = $pdo->prepare("SELECT initial_cash, final_cash FROM shifts WHERE cashier_id = ? AND end_time IS NULL ORDER BY start_time DESC LIMIT 1");
    $shift_stmt->execute([$cashier_id]);
    $shift = $shift_stmt->fetch();
    
    if ($shift) {
        $shift_balance = floatval($shift['final_cash'] ?? $shift['initial_cash']);
    }
} catch (Exception $e) {
    error_log("Error fetching shift info: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Point of Sale - Delfin Meat Shop</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        /* POS Specific Styles */
        .pos-container {
            display: flex;
            gap: 20px;
            min-height: calc(100vh - 140px);
        }
        
        .products-section {
            flex: 3;
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 5px 15px rgba(139, 0, 0, 0.08);
        }
        
        .cart-section {
            flex: 2;
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 5px 15px rgba(139, 0, 0, 0.08);
            display: flex;
            flex-direction: column;
        }
        
        .product-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 15px;
            max-height: 600px;
            overflow-y: auto;
            padding-right: 10px;
        }
        
        .product-card {
            border: 1px solid #FFCCCB;
            border-radius: 8px;
            padding: 15px;
            transition: all 0.3s ease;
            background: white;
            display: flex;
            flex-direction: column;
        }
        
        .product-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(178, 34, 34, 0.1);
            border-color: #B22222;
        }
        
        .product-image-container {
            width: 100%;
            height: 120px;
            border-radius: 6px;
            overflow: hidden;
            margin-bottom: 10px;
            background-color: #f8f9fa;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .product-image {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .product-price {
            font-size: 1.2rem;
            font-weight: bold;
            color: #B22222;
        }
        
        .product-stock {
            font-size: 0.8rem;
        }
        
        .stock-in-stock {
            color: #28a745;
        }
        
        .stock-low-stock {
            color: #ffc107;
        }
        
        .stock-out-of-stock {
            color: #dc3545;
        }
        
        .cart-items {
            flex: 1;
            overflow-y: auto;
            margin-bottom: 20px;
            max-height: 400px;
            border-bottom: 2px solid #FFE4E1;
        }
        
        .cart-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px 0;
            border-bottom: 1px solid #f0f0f0;
        }
        
        .cart-item-image {
            width: 50px;
            height: 50px;
            border-radius: 6px;
            overflow: hidden;
            margin-right: 10px;
            flex-shrink: 0;
        }
        
        .cart-item-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .cart-item:last-child {
            border-bottom: none;
        }
        
        .quantity-controls {
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        .quantity-btn {
            width: 30px;
            height: 30px;
            border: 1px solid #B22222;
            background: white;
            color: #B22222;
            border-radius: 4px;
            cursor: pointer;
        }
        
        .quantity-btn:hover {
            background: #B22222;
            color: white;
        }
        
        .quantity-input {
            width: 70px;
            text-align: center;
            border: 1px solid #ddd;
            border-radius: 4px;
            padding: 5px;
        }
        
        .cart-total {
            font-size: 1.5rem;
            font-weight: bold;
            color: #B22222;
            text-align: right;
        }
        
        .payment-section {
            background: #FFF5F5;
            padding: 20px;
            border-radius: 8px;
            margin-top: 20px;
        }
        
        .payment-input {
            font-size: 1.3rem;
            font-weight: bold;
            text-align: right;
        }
        
        .change-display {
            font-size: 1.1rem;
            color: #28a745;
            font-weight: bold;
        }
        
        .category-tabs {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            overflow-x: auto;
            padding-bottom: 10px;
        }
        
        .category-tab {
            padding: 8px 20px;
            border: 1px solid #FFCCCB;
            border-radius: 20px;
            background: white;
            cursor: pointer;
            white-space: nowrap;
        }
        
        .category-tab.active {
            background: #B22222;
            color: white;
            border-color: #B22222;
        }
        
        .num-pad {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 10px;
            margin-top: 10px;
        }
        
        .num-btn {
            padding: 15px;
            font-size: 1.2rem;
            border: 1px solid #ddd;
            background: white;
            border-radius: 5px;
            cursor: pointer;
        }
        
        .num-btn:hover {
            background: #f8f9fa;
        }
        
        .num-btn.clear {
            background: #dc3545;
            color: white;
            border-color: #dc3545;
        }
        
        .num-btn.enter {
            background: #28a745;
            color: white;
            border-color: #28a745;
        }
        
        /* Sidebar styling */
        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            height: 100vh;
            width: 250px;
            background: linear-gradient(180deg, #B22222 0%, #8B0000 100%);
            color: white;
            padding-top: 70px;
            z-index: 1000;
            box-shadow: 3px 0 10px rgba(0,0,0,0.1);
        }
        
        .sidebar a {
            color: #FFD6D6;
            text-decoration: none;
            display: block;
            padding: 15px 20px;
            border-left: 4px solid transparent;
            transition: all 0.3s ease;
        }
        
        .sidebar a:hover {
            background-color: rgba(255, 255, 255, 0.15);
            color: #FFCCCB;
            border-left: 4px solid #FFCCCB;
            padding-left: 25px;
        }
        
        .sidebar a.active {
            background-color: rgba(255, 204, 203, 0.25);
            color: #FFCCCB;
            border-left: 4px solid #FFCCCB;
        }
        
        .sidebar i {
            width: 25px;
            margin-right: 10px;
            text-align: center;
        }
        
        .sidebar .logo {
            position: absolute;
            top: 15px;
            left: 20px;
            font-size: 1.5rem;
            font-weight: bold;
            color: white;
        }
        
        .main-content {
            margin-left: 250px;
            padding: 90px 20px 20px 20px;
            min-height: 100vh;
            background-color: #FFF5F5;
        }
        
        .top-navbar {
            background: white;
            height: 70px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            position: fixed;
            top: 0;
            right: 0;
            left: 250px;
            z-index: 999;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 30px;
            border-bottom: 3px solid #B22222;
        }
        
        .cashier-red {
            color: #B22222;
        }
        
        .btn-cashier {
            background: #B22222;
            color: white;
            border: none;
        }
        
        .btn-cashier:hover {
            background: #8B0000;
            color: white;
        }
        
        .btn-outline-cashier {
            color: #B22222;
            border-color: #B22222;
        }
        
        .btn-outline-cashier:hover {
            background: #B22222;
            color: white;
        }
        
        .animal-badge {
            font-size: 0.7rem;
            padding: 2px 8px;
            border-radius: 10px;
            margin-left: 5px;
        }
        
        .badge-pork {
            background: #FFCCCB;
            color: #B22222;
        }
        
        .badge-beef {
            background: #8B0000;
            color: white;
        }
        
        /* Receipt Modal Styles */
        .receipt-modal .modal-dialog {
            max-width: 400px;
        }
        
        .receipt-modal .modal-content {
            border-radius: 0;
            border: none;
            box-shadow: 0 5px 20px rgba(0,0,0,0.2);
        }
        
        .receipt-header {
            background: linear-gradient(135deg, #B22222 0%, #8B0000 100%);
            color: white;
            padding: 20px;
            text-align: center;
            border-bottom: 3px solid #FFCCCB;
        }
        
        .receipt-body {
            padding: 20px;
            background: white;
        }
        
        .receipt-item {
            padding: 8px 0;
            border-bottom: 1px dashed #ddd;
        }
        
        .receipt-total {
            padding: 15px 0;
            border-top: 2px solid #B22222;
            border-bottom: 2px solid #B22222;
            margin: 15px 0;
        }
        
        .receipt-footer {
            padding: 15px 20px;
            background: #FFF5F5;
            text-align: center;
            border-top: 1px solid #FFCCCB;
        }
        
        .receipt-logo {
            font-size: 1.5rem;
            font-weight: bold;
            margin-bottom: 10px;
        }
        
        .receipt-number {
            font-size: 0.9rem;
            opacity: 0.9;
            margin-bottom: 5px;
        }
        
        .receipt-date {
            font-size: 0.8rem;
            opacity: 0.8;
        }
        
        .dashed-line {
            border-top: 1px dashed #B22222;
            margin: 10px 0;
        }
        
        .thank-you {
            font-size: 1.1rem;
            font-weight: bold;
            color: #B22222;
            margin-top: 15px;
        }
        
        /* Cancel Order Button */
        .btn-cancel-order {
            background: #dc3545;
            color: white;
            border: none;
        }
        
        .btn-cancel-order:hover {
            background: #c82333;
            color: white;
        }
        
        /* Cancel Confirmation Modal */
        .cancel-confirm-modal .modal-dialog {
            max-width: 400px;
        }
        
        .cancel-confirm-modal .modal-content {
            border: 2px solid #dc3545;
            border-radius: 10px;
        }
        
        .cancel-confirm-modal .modal-header {
            background: #dc3545;
            color: white;
            border-radius: 8px 8px 0 0;
        }
        
        .cancel-confirm-modal .modal-body {
            padding: 30px;
            text-align: center;
        }
        
        .cancel-icon {
            font-size: 4rem;
            color: #dc3545;
            margin-bottom: 20px;
        }
        
        .warning-text {
            color: #dc3545;
            font-weight: bold;
        }
        
        .cancel-reason {
            margin-top: 15px;
        }
        
        @media (max-width: 992px) {
            .pos-container {
                flex-direction: column;
            }
            
            .main-content {
                margin-left: 0;
                padding-top: 80px;
            }
            
            .top-navbar {
                left: 0;
            }
            
            .sidebar {
                transform: translateX(-100%);
                background: linear-gradient(180deg, #B22222 0%, #8B0000 100%);
            }
            
            .sidebar.active {
                transform: translateX(0);
            }
            
            .cart-item-image {
                width: 40px;
                height: 40px;
            }
            
            .receipt-modal .modal-dialog {
                margin: 20px;
            }
        }
        
        @media print {
            .no-print {
                display: none !important;
            }
            
            .receipt-modal .modal-dialog {
                max-width: 100% !important;
                margin: 0 !important;
            }
            
            .receipt-modal .modal-content {
                box-shadow: none !important;
                border: 1px solid #000 !important;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar Navigation -->
    <div class="sidebar">
        <div class="logo">
            <i class="bi bi-cash-stack"></i> Cashier
        </div>
        
        <a href="cashier_dashboard.php">
            <i class="bi bi-speedometer2"></i> Dashboard
        </a>
        <a href="cashier_pos.php" class="active">
            <i class="bi bi-cash-coin"></i> Point of Sale
        </a>
        <a href="cashier_orders.php">
            <i class="bi bi-receipt"></i> Orders
        </a>
        <a href="cashier_shift.php">
            <i class="bi bi-clock-history"></i> Shift/Drawer
        </a>
    </div>

    <!-- Top Navbar -->
    <nav class="top-navbar">
        <div class="brand">
            <h4 class="mb-0"><i class="bi bi-cart me-2"></i>Point of Sale</h4>
        </div>
        
        <div class="user-info">
            <div class="user-profile">
                <div class="avatar" style="background: linear-gradient(135deg, #B22222 0%, #8B0000 100%); width: 40px; height: 40px; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-weight: bold;">
                    <?php echo strtoupper(substr($username, 0, 1)); ?>
                </div>
                <div>
                    <strong class="cashier-red"><?php echo htmlspecialchars($username); ?></strong>
                    <div class="text-muted" style="font-size: 0.85rem;">Drawer: ₱<?php echo number_format($shift_balance, 2); ?></div>
                </div>
            </div>
            <a href="../logout.php" class="btn btn-sm btn-danger">
                <i class="bi bi-box-arrow-right"></i> Logout
            </a>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="main-content">
        <?php if (isset($_SESSION['pos_message'])): ?>
            <div class="alert alert-<?php echo $_SESSION['pos_message']['type']; ?> alert-dismissible fade show" role="alert">
                <?php echo $_SESSION['pos_message']['text']; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
            <?php unset($_SESSION['pos_message']); ?>
        <?php endif; ?>

        <div class="pos-container">
            <!-- Products Section -->
            <div class="products-section">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h4 class="cashier-red mb-0"><i class="bi bi-basket"></i> Available Meat Cuts</h4>
                    <div class="text-muted">
                        <i class="bi bi-box"></i> <?php echo count($inventory_items); ?> items in stock
                    </div>
                </div>
                
                <!-- Category Tabs -->
                <div class="category-tabs">
                    <div class="category-tab active" data-category="all">All Cuts</div>
                    <?php foreach ($categories as $category): ?>
                        <div class="category-tab" data-category="<?php echo htmlspecialchars($category); ?>">
                            <?php echo htmlspecialchars($category); ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                
                <!-- Search -->
                <div class="mb-3">
                    <input type="text" id="productSearch" class="form-control" placeholder="Search meat cuts...">
                </div>
                
                <!-- Product Grid -->
                <div class="product-grid" id="productGrid">
                    <?php if (count($inventory_items) > 0): ?>
                        <?php foreach ($inventory_items as $item): 
                            // Get price and image from meat_cuts table
                            $cut_name = $item['cut_type'];
                            $animal_lower = strtolower($item['animal']);
                            $animal_type = $animal_lower == 'pork' ? 'pig' : 'cow';
                            
                            // Remove "Beef " prefix if present for matching
                            $clean_cut_name = str_replace('Beef ', '', $cut_name);
                            
                            // Try exact match first with cleaned name
                            $price_stmt = $pdo->prepare("SELECT price_per_kg, image_filename FROM meat_cuts WHERE animal_type = ? AND cut_name = ? LIMIT 1");
                            $price_stmt->execute([$animal_type, $clean_cut_name]);
                            $price_data = $price_stmt->fetch();
                            
                            $price_per_kg = 0.00;
                            $image_filename = '';
                            $found_in_db = false;
                            
                            if ($price_data) {
                                $price_per_kg = floatval($price_data['price_per_kg']);
                                $image_filename = $price_data['image_filename'] ?? '';
                                $found_in_db = true;
                            } else {
                                // Try with original name (including "Beef ")
                                $price_stmt2 = $pdo->prepare("SELECT price_per_kg, image_filename FROM meat_cuts WHERE animal_type = ? AND cut_name = ? LIMIT 1");
                                $price_stmt2->execute([$animal_type, $cut_name]);
                                $price_data2 = $price_stmt2->fetch();
                                
                                if ($price_data2) {
                                    $price_per_kg = floatval($price_data2['price_per_kg']);
                                    $image_filename = $price_data2['image_filename'] ?? '';
                                    $found_in_db = true;
                                } else {
                                    // Try fuzzy matching
                                    $fuzzy_stmt = $pdo->prepare("SELECT price_per_kg, image_filename FROM meat_cuts WHERE animal_type = ? AND (cut_name LIKE ? OR ? LIKE CONCAT('%', cut_name, '%')) LIMIT 1");
                                    $search_term = '%' . $clean_cut_name . '%';
                                    $fuzzy_stmt->execute([$animal_type, $search_term, $cut_name]);
                                    $fuzzy_data = $fuzzy_stmt->fetch();
                                    
                                    if ($fuzzy_data) {
                                        $price_per_kg = floatval($fuzzy_data['price_per_kg']);
                                        $image_filename = $fuzzy_data['image_filename'] ?? '';
                                        $found_in_db = true;
                                    } else {
                                        // Use default images based on animal type
                                        if ($animal_type == 'pig') {
                                            $pork_defaults = [
                                                'Pork Belly' => ['price' => 280, 'image' => 'pork_belly.jpg'],
                                                'Pork Jowl' => ['price' => 180, 'image' => 'pork_jowl.jpg'],
                                                'Pork Leg' => ['price' => 220, 'image' => 'pork_leg.jpg'],
                                                'Pork Loin' => ['price' => 300, 'image' => 'pork_loin.jpg'],
                                                'Pork Shoulder' => ['price' => 200, 'image' => 'pork_shoulder.jpg'],
                                                'Pork Spare Ribs' => ['price' => 250, 'image' => 'pork_spare_ribs.jpg']
                                            ];
                                            
                                            if (isset($pork_defaults[$cut_name])) {
                                                $price_per_kg = floatval($pork_defaults[$cut_name]['price']);
                                                $image_filename = $pork_defaults[$cut_name]['image'];
                                            } else {
                                                $price_per_kg = 200.00;
                                                $image_filename = 'default_pork.jpg';
                                            }
                                        } else {
                                            $beef_defaults = [
                                                'Beef Brisket' => ['price' => 350, 'image' => 'beef_brisket.jpg'],
                                                'Beef Chuck' => ['price' => 400, 'image' => 'beef_loin.jpg'],
                                                'Beef Flank' => ['price' => 380, 'image' => 'beef_shank.jpg'],
                                                'Beef Loin' => ['price' => 550, 'image' => 'beef_tenderloin.jpg'],
                                                'Beef Plate' => ['price' => 320, 'image' => 'beef_brisket.jpg'],
                                                'Beef Rib' => ['price' => 480, 'image' => 'beef_ribeye.jpg'],
                                                'Beef Round' => ['price' => 320, 'image' => 'beef_round.jpg'],
                                                'Beef Shank' => ['price' => 300, 'image' => 'beef_shank.jpg']
                                            ];
                                            
                                            if (isset($beef_defaults[$cut_name])) {
                                                $price_per_kg = floatval($beef_defaults[$cut_name]['price']);
                                                $image_filename = $beef_defaults[$cut_name]['image'];
                                            } else {
                                                $price_per_kg = 300.00;
                                                $image_filename = 'default_beef.jpg';
                                            }
                                        }
                                    }
                                }
                            }
                            
                            // Set default image if none provided
                            if (empty($image_filename)) {
                                $image_filename = ($animal_type == 'pig') ? 'default_pork.jpg' : 'default_beef.jpg';
                            }
                            
                            // Determine stock status
                            $stock_class = 'stock-in-stock';
                            if ($item['stock_kg'] <= 0) {
                                $stock_class = 'stock-out-of-stock';
                            } elseif ($item['stock_kg'] <= 5) {
                                $stock_class = 'stock-low-stock';
                            }
                            
                            // Animal badge color
                            $animal_badge_class = ($animal_lower == 'pork') ? 'badge-pork' : 'badge-beef';
                            $animal_display = ucfirst($animal_lower);
                        ?>
                        <div class="product-card" 
                             data-category="<?php echo htmlspecialchars($animal_display); ?>"
                             data-name="<?php echo htmlspecialchars(strtolower($cut_name)); ?>">
                            
                            <!-- Product Image -->
                            <div class="product-image-container">
                                <?php if (!empty($image_filename)): ?>
                                    <img src="../assets/img/<?php echo htmlspecialchars($image_filename); ?>" 
                                         alt="<?php echo htmlspecialchars($cut_name); ?>" 
                                         class="product-image"
                                         onerror="this.onerror=null; this.src='https://via.placeholder.com/120x120/<?php echo ($animal_lower == 'pork') ? 'FFCCCB' : '8B0000'; ?>/ffffff?text=<?php echo urlencode($cut_name); ?>'">
                                <?php else: ?>
                                    <img src="https://via.placeholder.com/120x120/<?php echo ($animal_lower == 'pork') ? 'FFCCCB' : '8B0000'; ?>/ffffff?text=<?php echo urlencode($cut_name); ?>" 
                                         alt="<?php echo htmlspecialchars($cut_name); ?>" 
                                         class="product-image">
                                <?php endif; ?>
                            </div>
                            
                            <div class="d-flex justify-content-between align-items-start mb-2">
                                <h6 class="mb-0"><?php echo htmlspecialchars($cut_name); ?></h6>
                                <span class="animal-badge <?php echo $animal_badge_class; ?>">
                                    <?php echo $animal_display; ?>
                                    <?php if (!$found_in_db): ?><small> (default)</small><?php endif; ?>
                                </span>
                            </div>
                            
                            <div class="product-price mb-2">₱<?php echo number_format($price_per_kg, 2); ?>/kg</div>
                            
                            <div class="product-stock <?php echo $stock_class; ?> mb-2">
                                <i class="bi bi-box"></i> 
                                <?php echo number_format($item['stock_kg'], 2); ?> kg available
                            </div>
                            
                            <form method="POST" class="mt-3">
                                <input type="hidden" name="inventory_id" value="<?php echo $item['id']; ?>">
                                <div class="input-group">
                                    <input type="number" name="quantity" value="" min="0.01" step="0.01" 
                                           max="<?php echo $item['stock_kg']; ?>" class="form-control" 
                                           style="max-width: 100px;">
                                    <span class="input-group-text">kg</span>
                                    <button type="submit" name="add_to_cart" class="btn btn-cashier">
                                        <i class="bi bi-cart-plus"></i> Add
                                    </button>
                                </div>
                            </form>
                        </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="col-12 text-center py-5">
                            <i class="bi bi-box display-4 text-muted"></i>
                            <p class="mt-3 text-muted">No meat cuts available in inventory</p>
                            <p class="small">Check the inventory table for data</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Cart Section -->
            <div class="cart-section">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h4 class="cashier-red mb-0"><i class="bi bi-cart"></i> Shopping Cart</h4>
                    <div>
                        <span class="badge bg-cashier"><?php echo number_format($_SESSION['pos_items'], 2); ?> kg</span>
                        <a href="cashier_pos.php?clear_cart=1" class="btn btn-sm btn-outline-danger ms-2" 
                           onclick="return confirm('Clear entire cart?')">
                            <i class="bi bi-trash"></i> Clear
                        </a>
                    </div>
                </div>
                
                <!-- Cart Items -->
                <div class="cart-items">
                    <?php if (empty($_SESSION['pos_cart'])): ?>
                        <div class="text-center text-muted py-5">
                            <i class="bi bi-cart-x display-4"></i>
                            <p class="mt-3">Your cart is empty</p>
                            <p class="small">Add meat cuts from the left panel</p>
                        </div>
                    <?php else: ?>
                        <?php 
                        $cart_total_weight = 0;
                        $cart_subtotal = 0;
                        foreach ($_SESSION['pos_cart'] as $index => $item): 
                            $cart_total_weight += floatval($item['quantity']);
                            $cart_subtotal += floatval($item['subtotal']);
                            $animal_lower = strtolower($item['animal']);
                            $animal_badge_class = ($animal_lower == 'pork') ? 'badge-pork' : 'badge-beef';
                            $image_filename = isset($item['image_filename']) ? $item['image_filename'] : '';
                        ?>
                        <div class="cart-item">
                            <div class="d-flex align-items-center">
                                <!-- Cart Item Image -->
                                <div class="cart-item-image">
                                    <?php if (!empty($image_filename)): ?>
                                        <img src="../assets/img/<?php echo htmlspecialchars($image_filename); ?>" 
                                             alt="<?php echo htmlspecialchars($item['cut_type']); ?>"
                                             onerror="this.onerror=null; this.parentElement.innerHTML='<div style=\'width:100%;height:100%;background:<?php echo ($animal_lower == 'pork') ? '#FFCCCB' : '#8B0000'; ?>;display:flex;align-items:center;justify-content:center;\'><i class=\'bi bi-image\' style=\'color:<?php echo ($animal_lower == 'pork') ? '#B22222' : 'white'; ?>\'></i></div>'">
                                    <?php else: ?>
                                        <div style="width:100%;height:100%;background:<?php echo ($animal_lower == 'pork') ? '#FFCCCB' : '#8B0000'; ?>;display:flex;align-items:center;justify-content:center;">
                                            <i class="bi bi-image" style="color:<?php echo ($animal_lower == 'pork') ? '#B22222' : 'white'; ?>"></i>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                
                                <div>
                                    <div class="d-flex align-items-center mb-1">
                                        <strong><?php echo htmlspecialchars($item['cut_type']); ?></strong>
                                        <span class="animal-badge <?php echo $animal_badge_class; ?> ms-2" style="font-size: 0.6rem;">
                                            <?php echo ucfirst($animal_lower); ?>
                                        </span>
                                    </div>
                                    <small class="text-muted">₱<?php echo number_format(floatval($item['price_per_kg']), 2); ?>/kg</small>
                                </div>
                            </div>
                            
                            <div class="text-end">
                                <form method="POST" class="d-inline">
                                    <input type="hidden" name="item_index" value="<?php echo $index; ?>">
                                    <div class="quantity-controls">
                                        <button type="submit" name="update_quantity" class="quantity-btn" 
                                                onclick="this.form.querySelector('input[name=quantity]').value = parseFloat(this.form.querySelector('input[name=quantity]').value) - 0.5">
                                            <i class="bi bi-dash"></i>
                                        </button>
                                        <input type="number" name="quantity" value="<?php echo number_format(floatval($item['quantity']), 2); ?>" 
                                               min="0.01" step="0.01" class="quantity-input" 
                                               onchange="this.form.submit()">
                                        <button type="submit" name="update_quantity" class="quantity-btn"
                                                onclick="this.form.querySelector('input[name=quantity]').value = parseFloat(this.form.querySelector('input[name=quantity]').value) + 0.5">
                                            <i class="bi bi-plus"></i>
                                        </button>
                                    </div>
                                </form>
                                <div class="mt-1">
                                    <strong class="cashier-red">₱<?php echo number_format(floatval($item['subtotal']), 2); ?></strong>
                                    <a href="cashier_pos.php?remove_item=<?php echo $index; ?>" class="btn btn-sm btn-link text-danger">
                                        <i class="bi bi-trash"></i>
                                    </a>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                        <!-- Cart Summary -->
                        <div class="mt-3 pt-3 border-top">
                            <div class="row small">
                                <div class="col-6">Total Weight:</div>
                                <div class="col-6 text-end"><?php echo number_format($cart_total_weight, 2); ?> kg</div>
                            </div>
                            <div class="row small">
                                <div class="col-6">Subtotal:</div>
                                <div class="col-6 text-end">₱<?php echo number_format($cart_subtotal, 2); ?></div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
                
                <!-- Cart Total -->
                <div class="cart-total mb-3">
                    Total: ₱<?php echo number_format($_SESSION['pos_total'], 2); ?>
                </div>
                
                <!-- Payment Section -->
                <?php if (!empty($_SESSION['pos_cart'])): ?>
                <div class="payment-section">
                    <form method="POST" id="checkoutForm">
                        <input type="hidden" name="payment_method" value="cash">
                        
                        <div class="mb-3">
                            <label class="form-label">Amount Paid</label>
                            <div class="input-group">
                                <span class="input-group-text">₱</span>
                                <input type="number" name="amount_paid" id="amountPaid" 
                                       class="form-control payment-input" 
                                       min="<?php echo $_SESSION['pos_total']; ?>" 
                                       step="0.01" required 
                                       placeholder="0.00">
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Change</label>
                            <div class="change-display" id="changeDisplay">₱0.00</div>
                        </div>
                        
                        <!-- Quick Amount Buttons -->
                        <div class="d-flex gap-2 mb-3">
                            <button type="button" class="btn btn-outline-secondary btn-sm flex-fill" onclick="setAmount(<?php echo $_SESSION['pos_total']; ?>)">
                                Exact: ₱<?php echo number_format($_SESSION['pos_total'], 2); ?>
                            </button>
                            <button type="button" class="btn btn-outline-secondary btn-sm flex-fill" onclick="addToAmount(50)">
                                +50
                            </button>
                            <button type="button" class="btn btn-outline-secondary btn-sm flex-fill" onclick="addToAmount(100)">
                                +100
                            </button>
                        </div>
                        
                        <!-- Numeric Pad -->
                        <div class="num-pad">
                            <button type="button" class="num-btn" onclick="addToAmount(1)">1</button>
                            <button type="button" class="num-btn" onclick="addToAmount(2)">2</button>
                            <button type="button" class="num-btn" onclick="addToAmount(3)">3</button>
                            <button type="button" class="num-btn" onclick="addToAmount(4)">4</button>
                            <button type="button" class="num-btn" onclick="addToAmount(5)">5</button>
                            <button type="button" class="num-btn" onclick="addToAmount(6)">6</button>
                            <button type="button" class="num-btn" onclick="addToAmount(7)">7</button>
                            <button type="button" class="num-btn" onclick="addToAmount(8)">8</button>
                            <button type="button" class="num-btn" onclick="addToAmount(9)">9</button>
                            <button type="button" class="num-btn" onclick="addToAmount('.')">.</button>
                            <button type="button" class="num-btn" onclick="addToAmount(0)">0</button>
                            <button type="button" class="num-btn clear" onclick="clearAmount()">C</button>
                        </div>
                        
                        <div class="d-grid gap-2 mt-3">
                            <button type="button" id="completeSaleBtn" class="btn btn-lg btn-success">
                                <i class="bi bi-check-circle"></i> Complete Sale
                            </button>
                        </div>
                    </form>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Receipt Modal -->
    <div class="modal fade receipt-modal" id="receiptModal" tabindex="-1" aria-labelledby="receiptModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="receipt-header">
                    <div class="receipt-logo">
                        <i class="bi bi-shop"></i> DELFIN MEAT SHOP
                    </div>
                    <div class="receipt-number" id="receiptOrderNumber">Order #: </div>
                    <div class="receipt-date" id="receiptDate">Date: </div>
                </div>
                <div class="receipt-body">
                    <div class="text-center mb-3">
                        <small>Purok 1. Brgy. Bagahabag, Solano, Nueva Vizcaya</small><br>
                        <small>Tel: (123) 456-7890 | VAT Reg: TIN 123-456-789-000</small>
                    </div>
                    
                    <div class="dashed-line"></div>
                    
                    <div class="mb-3">
                        <div class="row">
                            <div class="col-6">
                                <small>Cashier: <span id="receiptCashier"></span></small>
                            </div>
                            <div class="col-6 text-end">
                                <small>Time: <span id="receiptTime"></span></small>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-12">
                                <small>Payment: <span id="receiptPaymentMethod"></span></small>
                            </div>
                        </div>
                    </div>
                    
                    <div class="dashed-line"></div>
                    
                    <div id="receiptItems">
                        <!-- Items will be populated by JavaScript -->
                    </div>
                    
                    <div class="receipt-total">
                        <div class="row">
                            <div class="col-6">Total Weight:</div>
                            <div class="col-6 text-end"><span id="receiptTotalWeight">0.00</span> kg</div>
                        </div>
                        <div class="row">
                            <div class="col-6">Subtotal:</div>
                            <div class="col-6 text-end">₱<span id="receiptSubtotal">0.00</span></div>
                        </div>
                        <div class="row">
                            <div class="col-6">Amount Paid:</div>
                            <div class="col-6 text-end">₱<span id="receiptAmountPaid">0.00</span></div>
                        </div>
                        <div class="row">
                            <div class="col-6">Change:</div>
                            <div class="col-6 text-end">₱<span id="receiptChange">0.00</span></div>
                        </div>
                        <div class="row mt-2">
                            <div class="col-6"><strong>Total:</strong></div>
                            <div class="col-6 text-end"><strong>₱<span id="receiptTotal">0.00</span></strong></div>
                        </div>
                    </div>
                    
                    <div class="dashed-line"></div>
                    
                    <div class="thank-you text-center">
                        THANK YOU FOR YOUR PURCHASE!
                    </div>
                    
                    <div class="text-center mt-3">
                        <small>This receipt serves as your official invoice</small><br>
                        <small>Items are non-returnable & non-refundable</small>
                    </div>
                </div>
                <div class="receipt-footer">
                    <button type="button" class="btn btn-success me-2" onclick="nextOrder()">
                        <i class="bi bi-arrow-right-circle"></i> Next Order
                    </button>
                    <button type="button" class="btn btn-cancel-order me-2" onclick="showCancelConfirmation()">
                        <i class="bi bi-x-circle"></i> Cancel Order
                    </button>
                    <button type="button" class="btn btn-outline-cashier" onclick="printReceiptModal()">
                        <i class="bi bi-printer"></i> Print
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Cancel Confirmation Modal -->
    <div class="modal fade cancel-confirm-modal" id="cancelConfirmModal" tabindex="-1" aria-labelledby="cancelConfirmModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="cancelConfirmModalLabel">
                        <i class="bi bi-exclamation-triangle"></i> Confirm Order Cancellation
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="cancel-icon">
                        <i class="bi bi-x-circle"></i>
                    </div>
                    <h5 class="warning-text">Are you sure you want to cancel this order?</h5>
                    <p>This action cannot be undone. Cancelling the order will:</p>
                    <ul class="text-start">
                        <li>Mark the order as cancelled</li>
                        <li>Restore inventory stock</li>
                        <li>Adjust cash drawer balance</li>
                        <li>Generate cancellation record</li>
                    </ul>
                    
                    <div class="cancel-reason">
                        <label for="cancelReason" class="form-label">Reason for cancellation (optional):</label>
                        <textarea class="form-control" id="cancelReason" rows="2" placeholder="Enter reason for cancellation..."></textarea>
                    </div>
                    
                    <div class="mt-4">
                        <strong>Order Details:</strong><br>
                        <small>Order #: <span id="cancelOrderNumber"></span></small><br>
                        <small>Amount: ₱<span id="cancelOrderAmount"></span></small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="bi bi-arrow-left"></i> Go Back
                    </button>
                    <button type="button" class="btn btn-danger" onclick="cancelOrder()">
                        <i class="bi bi-x-circle"></i> Yes, Cancel Order
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Mobile Menu Toggle -->
    <button class="btn btn-danger d-md-none" id="menuToggle" style="position: fixed; bottom: 20px; right: 20px; z-index: 1001;">
        <i class="bi bi-list"></i>
    </button>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Mobile menu toggle
        document.getElementById('menuToggle').addEventListener('click', function() {
            document.querySelector('.sidebar').classList.toggle('active');
        });
        
        // Category tabs filtering
        document.querySelectorAll('.category-tab').forEach(tab => {
            tab.addEventListener('click', function() {
                document.querySelectorAll('.category-tab').forEach(t => t.classList.remove('active'));
                this.classList.add('active');
                
                const category = this.dataset.category.toLowerCase();
                const productCards = document.querySelectorAll('.product-card');
                
                productCards.forEach(card => {
                    if (category === 'all') {
                        card.style.display = 'block';
                    } else {
                        const cardCategory = card.dataset.category.toLowerCase();
                        if (cardCategory === category) {
                            card.style.display = 'block';
                        } else {
                            card.style.display = 'none';
                        }
                    }
                });
            });
        });
        
        // Product search
        document.getElementById('productSearch').addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase();
            const productCards = document.querySelectorAll('.product-card');
            
            productCards.forEach(card => {
                const productName = card.dataset.name;
                if (productName.includes(searchTerm)) {
                    card.style.display = 'block';
                } else {
                    card.style.display = 'none';
                }
            });
        });
        
        // Calculate change
        const amountPaidInput = document.getElementById('amountPaid');
        const changeDisplay = document.getElementById('changeDisplay');
        const totalAmount = <?php echo $_SESSION['pos_total']; ?>;
        
        function calculateChange() {
            const amountPaid = parseFloat(amountPaidInput.value) || 0;
            const change = amountPaid - totalAmount;
            changeDisplay.textContent = '₱' + change.toFixed(2);
            
            if (change < 0) {
                changeDisplay.style.color = '#dc3545';
            } else {
                changeDisplay.style.color = '#28a745';
            }
        }
        
        if (amountPaidInput) {
            amountPaidInput.addEventListener('input', calculateChange);
        }
        
        // Numeric pad functions
        let currentAmount = '';
        
        function addToAmount(value) {
            if (value === '.') {
                if (!currentAmount.includes('.')) {
                    currentAmount += '.';
                }
            } else {
                currentAmount += value.toString();
            }
            
            // Remove leading zeros
            if (currentAmount.length > 1 && currentAmount[0] === '0' && currentAmount[1] !== '.') {
                currentAmount = currentAmount.substring(1);
            }
            
            const numValue = parseFloat(currentAmount);
            amountPaidInput.value = isNaN(numValue) ? '' : numValue.toFixed(2);
            calculateChange();
        }
        
        function setAmount(value) {
            amountPaidInput.value = parseFloat(value).toFixed(2);
            calculateChange();
        }
        
        function clearAmount() {
            currentAmount = '';
            amountPaidInput.value = '';
            calculateChange();
        }
        
        // Variables to store current order data
        let currentOrderData = null;
        let isProcessing = false; // Add flag to prevent double click
        
        // Handle checkout with AJAX
        document.getElementById('completeSaleBtn').addEventListener('click', function() {
            if (isProcessing) return; // Prevent double click
            
            const form = document.getElementById('checkoutForm');
            const amountPaid = parseFloat(amountPaidInput.value) || 0;
            
            // Validate amount paid
            if (amountPaid < totalAmount) {
                alert('Insufficient payment amount. Please enter amount equal to or greater than the total.');
                amountPaidInput.focus();
                return;
            }
            
            if (amountPaid <= 0) {
                alert('Please enter the amount paid.');
                amountPaidInput.focus();
                return;
            }
            
            const formData = new FormData(form);
            
            // Add checkout action
            formData.append('checkout', '1');
            
            // Show loading state
            const btn = this;
            const originalText = btn.innerHTML;
            btn.innerHTML = '<i class="bi bi-hourglass-split"></i> Processing...';
            btn.disabled = true;
            isProcessing = true;
            
            // Submit via AJAX
            fetch('cashier_pos.php', {
                method: 'POST',
                body: formData
            })
            .then(response => {
                if (!response.ok) {
                    throw new Error('Network response was not ok');
                }
                return response.json();
            })
            .then(data => {
                isProcessing = false;
                if (data.success) {
                    // Store current order data for cancellation
                    currentOrderData = data.receipt_data;
                    
                    // Show receipt modal
                    showReceiptModal(data);
                    
                    // Cart is already cleared in PHP after successful checkout
                    // The cart section will automatically refresh when modal closes
                } else {
                    alert('Error: ' + (data.message || 'Unknown error occurred'));
                    btn.innerHTML = originalText;
                    btn.disabled = false;
                }
            })
            .catch(error => {
                isProcessing = false;
                console.error('Error:', error);
                alert('An error occurred while processing the sale. Please try again. Error: ' + error.message);
                btn.innerHTML = originalText;
                btn.disabled = false;
            });
        });
        
        // Show receipt modal with data
        function showReceiptModal(data) {
            const receipt = data.receipt_data;
            const items = data.items;
            const totalWeight = data.total_weight || 0;
            
            // Populate receipt data
            document.getElementById('receiptOrderNumber').textContent = 'Order #: ' + receipt.order_number;
            document.getElementById('receiptDate').textContent = 'Date: ' + formatDate(receipt.date);
            document.getElementById('receiptCashier').textContent = receipt.cashier;
            document.getElementById('receiptTime').textContent = receipt.time;
            document.getElementById('receiptPaymentMethod').textContent = formatPaymentMethod(receipt.payment_method);
            document.getElementById('receiptTotalWeight').textContent = parseFloat(totalWeight).toFixed(2);
            document.getElementById('receiptSubtotal').textContent = parseFloat(receipt.total).toFixed(2);
            document.getElementById('receiptTotal').textContent = parseFloat(receipt.total).toFixed(2);
            document.getElementById('receiptAmountPaid').textContent = parseFloat(receipt.amount_paid).toFixed(2);
            document.getElementById('receiptChange').textContent = parseFloat(receipt.change).toFixed(2);
            
            // Populate items
            const itemsContainer = document.getElementById('receiptItems');
            itemsContainer.innerHTML = '';
            
            items.forEach(item => {
                // Ensure all values are numbers
                const price = parseFloat(item.price_per_kg) || 0;
                const quantity = parseFloat(item.quantity) || 0;
                const subtotal = parseFloat(item.subtotal) || 0;
                
                const itemElement = document.createElement('div');
                itemElement.className = 'receipt-item';
                itemElement.innerHTML = `
                    <div class="row">
                        <div class="col-8">
                            <small>${item.cut_type}</small>
                        </div>
                        <div class="col-4 text-end">
                            <small>${quantity.toFixed(2)} kg</small>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-8">
                            <small class="text-muted">@ ₱${price.toFixed(2)}/kg</small>
                        </div>
                        <div class="col-4 text-end">
                            <small>₱${subtotal.toFixed(2)}</small>
                        </div>
                    </div>
                `;
                itemsContainer.appendChild(itemElement);
            });
            
            // Show modal
            const receiptModal = new bootstrap.Modal(document.getElementById('receiptModal'));
            receiptModal.show();
            
            // Reset button state
            const btn = document.getElementById('completeSaleBtn');
            btn.innerHTML = '<i class="bi bi-check-circle"></i> Complete Sale';
            btn.disabled = false;
            
            // Store order data for cancellation modal
            document.getElementById('cancelOrderNumber').textContent = receipt.order_number;
            document.getElementById('cancelOrderAmount').textContent = parseFloat(receipt.total).toFixed(2);
            
            // Clear amount paid field for next order
            if (amountPaidInput) {
                amountPaidInput.value = '';
                calculateChange();
            }
        }
        
        // Next Order function
        function nextOrder() {
            const receiptModal = bootstrap.Modal.getInstance(document.getElementById('receiptModal'));
            if (receiptModal) {
                receiptModal.hide();
            }
            
            // Clear cart for next customer by redirecting to next_order endpoint
            window.location.href = 'cashier_pos.php?next_order=1';
        }
        
        // Show cancel confirmation modal
        function showCancelConfirmation() {
            // Hide receipt modal
            const receiptModal = bootstrap.Modal.getInstance(document.getElementById('receiptModal'));
            if (receiptModal) {
                receiptModal.hide();
            }
            
            // Show cancel confirmation modal
            const cancelModal = new bootstrap.Modal(document.getElementById('cancelConfirmModal'));
            cancelModal.show();
        }
        
        // Cancel order function
        function cancelOrder() {
            const orderId = currentOrderData.order_id;
            const orderNumber = currentOrderData.order_number;
            const reason = document.getElementById('cancelReason').value;
            
            // Show loading
            const cancelBtn = document.querySelector('#cancelConfirmModal .btn-danger');
            const originalText = cancelBtn.innerHTML;
            cancelBtn.innerHTML = '<i class="bi bi-hourglass-split"></i> Cancelling...';
            cancelBtn.disabled = true;
            
            // Send cancellation request
            const formData = new FormData();
            formData.append('cancel_order', '1');
            formData.append('order_id', orderId);
            formData.append('order_number', orderNumber);
            
            fetch('cashier_pos.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Close cancel modal
                    const cancelModal = bootstrap.Modal.getInstance(document.getElementById('cancelConfirmModal'));
                    cancelModal.hide();
                    
                    // Show success message
                    alert(data.message);
                    
                    // Refresh page to update inventory
                    setTimeout(() => {
                        location.reload();
                    }, 1000);
                } else {
                    alert('Error: ' + data.message);
                    cancelBtn.innerHTML = originalText;
                    cancelBtn.disabled = false;
                    
                    // Show receipt modal again
                    const receiptModal = new bootstrap.Modal(document.getElementById('receiptModal'));
                    receiptModal.show();
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('An error occurred while cancelling the order.');
                cancelBtn.innerHTML = originalText;
                cancelBtn.disabled = false;
            });
        }
        
        // Format date for receipt
        function formatDate(dateString) {
            const date = new Date(dateString);
            return date.toLocaleDateString('en-PH', {
                year: 'numeric',
                month: 'short',
                day: 'numeric'
            });
        }
        
        // Format payment method
        function formatPaymentMethod(method) {
            const methods = {
                'cash': 'Cash',
                'gcash': 'GCash',
                'card': 'Credit/Debit Card',
                'bank_transfer': 'Bank Transfer'
            };
            return methods[method] || method;
        }
        
        // Print receipt modal
        function printReceiptModal() {
            const modalContent = document.querySelector('.receipt-modal .modal-content').cloneNode(true);
            const printWindow = window.open('', '_blank');
            
            printWindow.document.write(`
                <!DOCTYPE html>
                <html>
                <head>
                    <title>Receipt - Delfin Meat Shop</title>
                    <style>
                        body {
                            font-family: 'Courier New', monospace;
                            font-size: 12px;
                            margin: 0;
                            padding: 10px;
                        }
                        .receipt-header {
                            text-align: center;
                            margin-bottom: 10px;
                        }
                        .receipt-logo {
                            font-weight: bold;
                            font-size: 14px;
                            margin-bottom: 5px;
                        }
                        .receipt-number, .receipt-date {
                            font-size: 10px;
                        }
                        .dashed-line {
                            border-top: 1px dashed #000;
                            margin: 5px 0;
                        }
                        .receipt-item {
                            padding: 3px 0;
                        }
                        .receipt-total {
                            padding: 8px 0;
                            border-top: 2px solid #000;
                            border-bottom: 2px solid #000;
                            margin: 8px 0;
                        }
                        .thank-you {
                            font-weight: bold;
                            text-align: center;
                            margin-top: 10px;
                        }
                        .row {
                            display: flex;
                            justify-content: space-between;
                        }
                        .col-6 { width: 50%; }
                        .col-8 { width: 66.66%; }
                        .col-4 { width: 33.33%; }
                        .text-end { text-align: right; }
                        .text-center { text-align: center; }
                        .text-muted { opacity: 0.7; }
                        .mb-2 { margin-bottom: 8px; }
                        .mb-3 { margin-bottom: 12px; }
                        .mt-2 { margin-top: 8px; }
                        .mt-3 { margin-top: 12px; }
                        small { font-size: 10px; }
                    </style>
                </head>
                <body>
                    ${modalContent.innerHTML}
                    <script>
                        window.onload = function() {
                            window.print();
                            setTimeout(function() {
                                window.close();
                            }, 1000);
                        };
                    <\/script>
                </body>
                </html>
            `);
            printWindow.document.close();
        }
        
        // Initialize
        document.addEventListener('DOMContentLoaded', function() {
            if (typeof calculateChange === 'function') {
                calculateChange();
            }
            
            // Auto-focus on amount paid if cart has items
            <?php if (!empty($_SESSION['pos_cart'])): ?>
            if (amountPaidInput) {
                amountPaidInput.focus();
            }
            <?php endif; ?>
            
            // Close sidebar when clicking outside on mobile
            document.addEventListener('click', function(event) {
                const sidebar = document.querySelector('.sidebar');
                const menuToggle = document.getElementById('menuToggle');
                
                if (window.innerWidth <= 992 && 
                    !sidebar.contains(event.target) && 
                    !menuToggle.contains(event.target) && 
                    sidebar.classList.contains('active')) {
                    sidebar.classList.remove('active');
                }
            });
            
            // Close receipt modal when cancel modal is shown
            document.getElementById('cancelConfirmModal').addEventListener('show.bs.modal', function () {
                const receiptModal = bootstrap.Modal.getInstance(document.getElementById('receiptModal'));
                if (receiptModal) {
                    receiptModal.hide();
                }
            });
            
            // Show receipt modal when cancel modal is hidden without cancellation
            document.getElementById('cancelConfirmModal').addEventListener('hidden.bs.modal', function () {
                const cancelBtn = document.querySelector('#cancelConfirmModal .btn-danger');
                cancelBtn.innerHTML = '<i class="bi bi-x-circle"></i> Yes, Cancel Order';
                cancelBtn.disabled = false;
                
                // Clear reason textarea
                document.getElementById('cancelReason').value = '';
                
                // Only show receipt modal if we have current order data
                if (currentOrderData) {
                    const receiptModal = new bootstrap.Modal(document.getElementById('receiptModal'));
                    receiptModal.show();
                }
            });
        });
    </script>
</body>
</html>