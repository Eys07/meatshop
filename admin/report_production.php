<?php
// admin/report_production.php

try {
    // Production summary
    $summary_stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as total_batches,
            SUM(input_weight_kg) as total_input_kg,
            SUM(output_weight_kg) as total_output_kg,
            AVG(yield_percentage) as avg_yield
        FROM processing_stations 
        WHERE DATE(started_at) BETWEEN ? AND ?
        AND status = 'completed'
    ");
    $summary_stmt->execute([$start_date, $end_date]);
    $summary = $summary_stmt->fetch();
    
    // Production by animal type
    $by_animal_stmt = $pdo->prepare("
        SELECT 
            livestock_type,
            COUNT(*) as batch_count,
            SUM(input_weight_kg) as total_input_kg,
            SUM(output_weight_kg) as total_output_kg,
            AVG(yield_percentage) as avg_yield
        FROM processing_stations 
        WHERE DATE(started_at) BETWEEN ? AND ?
        AND status = 'completed'
        GROUP BY livestock_type
    ");
    $by_animal_stmt->execute([$start_date, $end_date]);
    $by_animal = $by_animal_stmt->fetchAll();
    
    // Recent production batches
    $recent_stmt = $pdo->prepare("
        SELECT 
            ps.*,
            l.supplier,
            l.arrival_date,
            u.username as processed_by_name
        FROM processing_stations ps
        JOIN livestock l ON ps.livestock_id = l.id
        JOIN users u ON ps.processed_by = u.id
        WHERE DATE(ps.started_at) BETWEEN ? AND ?
        ORDER BY ps.started_at DESC
        LIMIT 10
    ");
    $recent_stmt->execute([$start_date, $end_date]);
    $recent_batches = $recent_stmt->fetchAll();
} catch (PDOException $e) {
    echo '<div class="alert alert-danger">Error loading production data: ' . htmlspecialchars($e->getMessage()) . '</div>';
    return;
}
?>

<!-- Production Report -->
<?php if (!empty($summary)): ?>
<div class="row mb-4">
    <div class="col-md-12">
        <h5 class="admin-burgundy mb-3"><i class="bi bi-gear"></i> Production Summary</h5>
        <div class="row">
            <div class="col-md-3">
                <div class="metric-card">
                    <div class="text-muted small">Total Batches</div>
                    <h4 class="admin-burgundy"><?php echo $summary['total_batches'] ?? 0; ?></h4>
                </div>
            </div>
            <div class="col-md-3">
                <div class="metric-card">
                    <div class="text-muted small">Total Input</div>
                    <h4 class="admin-burgundy"><?php echo number_format($summary['total_input_kg'] ?? 0, 2); ?> kg</h4>
                </div>
            </div>
            <div class="col-md-3">
                <div class="metric-card">
                    <div class="text-muted small">Total Output</div>
                    <h4 class="admin-burgundy"><?php echo number_format($summary['total_output_kg'] ?? 0, 2); ?> kg</h4>
                </div>
            </div>
            <div class="col-md-3">
                <div class="metric-card">
                    <div class="text-muted small">Avg Yield</div>
                    <h4 class="admin-burgundy"><?php echo number_format($summary['avg_yield'] ?? 0, 2); ?>%</h4>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if (!empty($recent_batches)): ?>
<div class="row">
    <div class="col-md-12">
        <h5 class="admin-burgundy mb-3"><i class="bi bi-clock-history"></i> Recent Production Batches</h5>
        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>Batch #</th>
                        <th>Animal</th>
                        <th>Supplier</th>
                        <th>Input (kg)</th>
                        <th>Output (kg)</th>
                        <th>Yield %</th>
                        <th>Processed By</th>
                        <th>Start Date</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recent_batches as $batch): 
                        $status_badge = $batch['status'] === 'completed' 
                            ? '<span class="badge bg-success">Completed</span>'
                            : ($batch['status'] === 'processing' 
                                ? '<span class="badge bg-warning text-dark">Processing</span>'
                                : '<span class="badge bg-secondary">Pending</span>');
                    ?>
                    <tr>
                        <td><code><?php echo htmlspecialchars($batch['batch_number']); ?></code></td>
                        <td><?php echo htmlspecialchars($batch['livestock_type']); ?></td>
                        <td><?php echo htmlspecialchars($batch['supplier']); ?></td>
                        <td><?php echo number_format($batch['input_weight_kg'], 2); ?> kg</td>
                        <td><?php echo number_format($batch['output_weight_kg'] ?? 0, 2); ?> kg</td>
                        <td><?php echo number_format($batch['yield_percentage'] ?? 0, 2); ?>%</td>
                        <td><?php echo htmlspecialchars($batch['processed_by_name']); ?></td>
                        <td><?php echo date('M j, Y', strtotime($batch['started_at'])); ?></td>
                        <td><?php echo $status_badge; ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php else: ?>
<div class="text-center py-5">
    <i class="bi bi-gear display-4 text-muted"></i>
    <h4 class="mt-3">No Production Data Available</h4>
    <p class="text-muted">No production batches were recorded for the selected date range.</p>
</div>
<?php endif; ?>