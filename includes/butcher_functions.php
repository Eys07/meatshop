<?php
require_once 'db_connect.php';

/* =========================
   DASHBOARD STATS
========================= */
function getButcherDashboardStats($butcher_id, $conn) {
    $stats = [];

    // Pending cuts
    $stmt = $conn->prepare("
        SELECT COUNT(*) 
        FROM processing_stations 
        WHERE processed_by = ? AND status = 'pending'
    ");
    $stmt->bind_param("i", $butcher_id);
    $stmt->execute();
    $stmt->bind_result($stats['pending_cuts']);
    $stmt->fetch();
    $stmt->close();

    // Active production
    $stmt = $conn->prepare("
        SELECT COUNT(*) 
        FROM processing_stations 
        WHERE processed_by = ? AND status = 'processing'
    ");
    $stmt->bind_param("i", $butcher_id);
    $stmt->execute();
    $stmt->bind_result($stats['active_tasks']);
    $stmt->fetch();
    $stmt->close();

    // Total inventory (kg)
    $stmt = $conn->prepare("
        SELECT IFNULL(SUM(current_kg),0)
        FROM stocks
    ");
    $stmt->execute();
    $stmt->bind_result($stats['inventory_kg']);
    $stmt->fetch();
    $stmt->close();

    // Today’s production
    $stmt = $conn->prepare("
        SELECT IFNULL(SUM(weight_kg),0)
        FROM processing_output po
        JOIN processing_stations ps ON ps.id = po.processing_id
        WHERE ps.processed_by = ?
          AND DATE(po.created_at) = CURDATE()
    ");
    $stmt->bind_param("i", $butcher_id);
    $stmt->execute();
    $stmt->bind_result($stats['today_kg']);
    $stmt->fetch();
    $stmt->close();

    return $stats;
}
