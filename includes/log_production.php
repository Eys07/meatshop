<?php
include "../db_connect.php";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $task = $_POST['task'];
    $quantity = $_POST['quantity'];

    $stmt = $conn->prepare("INSERT INTO production_logs (task, quantity) VALUES (?, ?)");
    $stmt->bind_param("si", $task, $quantity);
    $stmt->execute();
}

header("Location: ../butcher/butcher_production.php");
exit();
?>
