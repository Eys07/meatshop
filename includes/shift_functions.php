<?php
include 'db_connect.php';

function start_shift($cashier_id, $cashier_name, $opening_amount) {
    global $conn;

    // Ensure no open shift exists
    $query = $conn->prepare("SELECT * FROM cashier_shifts WHERE cashier_id = ? AND status = 'open'");
    $query->bind_param("i", $cashier_id);
    $query->execute();
    $result = $query->get_result();

    if ($result->num_rows > 0) {
        return "You already have an active shift.";
    }

    $stmt = $conn->prepare("
        INSERT INTO cashier_shifts (cashier_id, cashier_name, shift_start, opening_amount)
        VALUES (?, ?, NOW(), ?)
    ");
    $stmt->bind_param("isd", $cashier_id, $cashier_name, $opening_amount);
    $stmt->execute();

    return "Shift started successfully.";
}

function get_active_shift($cashier_id) {
    global $conn;

    $stmt = $conn->prepare("SELECT * FROM cashier_shifts WHERE cashier_id = ? AND status = 'open'");
    $stmt->bind_param("i", $cashier_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}

function end_shift($shift_id, $closing_amount, $expected_amount) {
    global $conn;

    $variance = $closing_amount - $expected_amount;

    $stmt = $conn->prepare("
        UPDATE cashier_shifts 
        SET closing_amount = ?, expected_amount = ?, variance = ?, shift_end = NOW(), status = 'closed'
        WHERE id = ?
    ");
    $stmt->bind_param("dddi", $closing_amount, $expected_amount, $variance, $shift_id);
    $stmt->execute();

    return "Shift ended successfully.";
}
?>
