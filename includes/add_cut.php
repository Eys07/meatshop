<?php
include "../db_connect.php";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $cut_name = $_POST['cut_name'];
    $weight = $_POST['weight'];
    $status = "ready";

    $stmt = $conn->prepare("INSERT INTO cuts (cut_name, weight, status) VALUES (?, ?, ?)");
    $stmt->bind_param("sds", $cut_name, $weight, $status);
    $stmt->execute();
}

header("Location: ../butcher/butcher_cuts.php");
exit();
?>
