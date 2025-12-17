<?php
session_start();
require_once '../includes/db_connect.php';

/* Role check */
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'butcher') {
    header("Location: ../login.php");
    exit();
}

$butcher_id = $_SESSION['user_id'];
$username   = htmlspecialchars($_SESSION['username']);
$error_message = '';
$success_message = '';

/*
|--------------------------------------------------------------------------
| PROCESS NEW LIVESTOCK FOR CUTTING
|--------------------------------------------------------------------------
*/
if (isset($_POST['add_livestock'])) {
    $type = $_POST['type'];
    $quantity = intval($_POST['quantity']);
    $weight = floatval($_POST['weight']);
    $supplier = $_POST['supplier'];
    $arrival_date = $_POST['arrival_date'];
    $notes = $_POST['notes'];
    
    // Calculate average weight
    $avg_weight = ($quantity > 0) ? $weight / $quantity : 0;
    
    // Generate batch number
    $batch_number = strtoupper($type[0]) . date('YmdHis');
    
    $stmt = $conn->prepare("
        INSERT INTO livestock 
        (type, quantity, weight, avg_weight, supplier, arrival_date, status, processing_status, notes, batch_number)
        VALUES (?, ?, ?, ?, ?, ?, 'alive', 'pending', ?, ?)
    ");
    
    if ($stmt) {
        $stmt->bind_param("siddssss", $type, $quantity, $weight, $avg_weight, $supplier, $arrival_date, $notes, $batch_number);
        
        if ($stmt->execute()) {
            $livestock_id = $conn->insert_id;
            
            // Also create a processing station entry
            $stmt2 = $conn->prepare("
                INSERT INTO processing_stations 
                (livestock_id, livestock_type, batch_number, input_weight_kg, status, processed_by, started_at)
                VALUES (?, ?, ?, ?, 'pending', ?, NOW())
            ");
            
            if ($stmt2) {
                $stmt2->bind_param("issdi", $livestock_id, $type, $batch_number, $weight, $butcher_id);
                $stmt2->execute();
                $stmt2->close();
            }
            
            $success_message = "Livestock added successfully! Batch: $batch_number";
        } else {
            $error_message = "Error adding livestock: " . $stmt->error;
        }
        $stmt->close();
    } else {
        $error_message = "Database error: " . $conn->error;
    }
}

/*
|--------------------------------------------------------------------------
| START PROCESSING LIVESTOCK
|--------------------------------------------------------------------------
*/
if (isset($_POST['start_processing'])) {
    $livestock_id = intval($_POST['livestock_id']);
    
    // Update livestock status
    $stmt = $conn->prepare("UPDATE livestock SET status = 'processing', processing_status = 'processing' WHERE id = ?");
    $stmt->bind_param("i", $livestock_id);
    
    if ($stmt->execute()) {
        // Update processing station
        $updateStmt = $conn->prepare("
            UPDATE processing_stations 
            SET status = 'processing', 
                started_at = NOW(),
                notes = 'Processing started by butcher'
            WHERE livestock_id = ?
        ");
        $updateStmt->bind_param("i", $livestock_id);
        $updateStmt->execute();
        $updateStmt->close();
        
        $success_message = "Livestock processing started!";
    } else {
        $error_message = "Error starting processing: " . $stmt->error;
    }
    $stmt->close();
}

/*
|--------------------------------------------------------------------------
| FINISH PROCESSING LIVESTOCK
|--------------------------------------------------------------------------
*/
if (isset($_POST['finish_processing'])) {
    $livestock_id = intval($_POST['livestock_id']);
    $output_weight = floatval($_POST['output_weight']);
    $yield_percentage = floatval($_POST['yield_percentage']);
    $notes = $_POST['finish_notes'];
    $animal_type = $_POST['animal_type'];
    
    // Get input weight
    $stmt = $conn->prepare("SELECT weight FROM livestock WHERE id = ?");
    $stmt->bind_param("i", $livestock_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $livestock = $result->fetch_assoc();
    $input_weight = $livestock['weight'];
    $stmt->close();
    
    // Calculate actual yield if not provided
    if ($output_weight > 0 && $yield_percentage == 0) {
        $yield_percentage = ($output_weight / $input_weight) * 100;
    }
    
    // Update livestock status
    $stmt = $conn->prepare("
        UPDATE livestock 
        SET status = 'slaughtered', 
            processing_status = 'complete',
            slaughter_date = CURDATE(),
            slaughter_weight = ?,
            yield_percentage = ?
        WHERE id = ?
    ");
    $stmt->bind_param("ddi", $output_weight, $yield_percentage, $livestock_id);
    
    if ($stmt->execute()) {
        // Update processing station
        $updateStmt = $conn->prepare("
            UPDATE processing_stations 
            SET status = 'completed', 
                completed_at = NOW(),
                output_weight_kg = ?,
                yield_percentage = ?,
                notes = ?
            WHERE livestock_id = ?
        ");
        $updateStmt->bind_param("ddsi", $output_weight, $yield_percentage, $notes, $livestock_id);
        $updateStmt->execute();
        $updateStmt->close();
        
        // Create production task record
        $animal = ($animal_type == 'cow') ? 'Beef' : 'Pork';
        $taskStmt = $conn->prepare("
            INSERT INTO production_tasks 
            (animal, cut, target_weight, produced_weight, status, start_time, end_time)
            VALUES (?, 'Full Processing', ?, ?, 'Completed', 
                    (SELECT started_at FROM processing_stations WHERE livestock_id = ?),
                    NOW())
        ");
        $taskStmt->bind_param("sddi", $animal, $input_weight, $output_weight, $livestock_id);
        $taskStmt->execute();
        $taskStmt->close();
        
        // Process individual cuts
        $cuts_data = $_POST['cuts'];
        foreach ($cuts_data as $cut_name => $cut_weight) {
            if (!empty($cut_name) && $cut_weight > 0) {
                // Insert into cut_orders
                $cutStmt = $conn->prepare("
                    INSERT INTO cut_orders 
                    (animal, cut_type, weight, priority, status, assigned_to)
                    VALUES (?, ?, ?, 'Normal', 'Completed', ?)
                ");
                $cutStmt->bind_param("ssdi", $animal, $cut_name, $cut_weight, $butcher_id);
                $cutStmt->execute();
                
                // Update inventory
                $checkStmt = $conn->prepare("SELECT id FROM inventory WHERE animal = ? AND cut_type = ?");
                $checkStmt->bind_param("ss", $animal, $cut_name);
                $checkStmt->execute();
                $checkResult = $checkStmt->get_result();
                
                if ($checkResult->num_rows > 0) {
                    // Update existing inventory
                    $inventory = $checkResult->fetch_assoc();
                    $updateInvStmt = $conn->prepare("UPDATE inventory SET stock_kg = stock_kg + ? WHERE id = ?");
                    $updateInvStmt->bind_param("di", $cut_weight, $inventory['id']);
                    $updateInvStmt->execute();
                    $updateInvStmt->close();
                } else {
                    // Insert new inventory item
                    $insertStmt = $conn->prepare("INSERT INTO inventory (animal, cut_type, stock_kg) VALUES (?, ?, ?)");
                    $insertStmt->bind_param("ssd", $animal, $cut_name, $cut_weight);
                    $insertStmt->execute();
                    $insertStmt->close();
                }
                $checkStmt->close();
                $cutStmt->close();
            }
        }
        
        $success_message = "Livestock processing completed! Yield: " . number_format($yield_percentage, 2) . "% - Cuts added to inventory.";
    } else {
        $error_message = "Error finishing processing: " . $stmt->error;
    }
    $stmt->close();
}

/*
|--------------------------------------------------------------------------
| COMPLETE CUT ORDER
|--------------------------------------------------------------------------
*/
if (isset($_POST['complete_id'])) {
    $complete_id = intval($_POST['complete_id']);
    $cut_time_minutes = isset($_POST['cut_time']) ? intval($_POST['cut_time']) : 0;
    
    // First get the cut order details
    $stmt = $conn->prepare("SELECT * FROM cut_orders WHERE id = ?");
    $stmt->bind_param("i", $complete_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $cutOrder = $result->fetch_assoc();
    $stmt->close();
    
    // Update cut order status
    $stmt = $conn->prepare("
        UPDATE cut_orders 
        SET status = 'Completed' 
        WHERE id = ? AND assigned_to = ?
    ");
    $stmt->bind_param("ii", $complete_id, $butcher_id);
    
    if ($stmt->execute()) {
        // Update inventory based on completed cut
        $animal = $cutOrder['animal'];
        $cut_type = $cutOrder['cut_type'];
        $weight = $cutOrder['weight'];
        
        // Check if inventory item exists
        $checkStmt = $conn->prepare("SELECT id FROM inventory WHERE animal = ? AND cut_type = ?");
        $checkStmt->bind_param("ss", $animal, $cut_type);
        $checkStmt->execute();
        $checkResult = $checkStmt->get_result();
        
        if ($checkResult->num_rows > 0) {
            // Update existing inventory
            $inventory = $checkResult->fetch_assoc();
            $updateStmt = $conn->prepare("UPDATE inventory SET stock_kg = stock_kg + ? WHERE id = ?");
            $updateStmt->bind_param("di", $weight, $inventory['id']);
            $updateStmt->execute();
            $updateStmt->close();
        } else {
            // Insert new inventory item
            $insertStmt = $conn->prepare("INSERT INTO inventory (animal, cut_type, stock_kg) VALUES (?, ?, ?)");
            $insertStmt->bind_param("ssd", $animal, $cut_type, $weight);
            $insertStmt->execute();
            $insertStmt->close();
        }
        $checkStmt->close();
        
        // Create production task record with timing
        $taskStmt = $conn->prepare("
            INSERT INTO production_tasks 
            (animal, cut, target_weight, produced_weight, status, start_time, end_time)
            VALUES (?, ?, ?, ?, 'Completed', 
                    DATE_SUB(NOW(), INTERVAL ? MINUTE), 
                    NOW())
        ");
        $taskStmt->bind_param("ssddi", $animal, $cut_type, $weight, $weight, $cut_time_minutes);
        $taskStmt->execute();
        $taskStmt->close();
        
        $success_message = "Cut order completed in $cut_time_minutes minutes! Inventory updated.";
    } else {
        $error_message = "Error completing order: " . $stmt->error;
    }
    $stmt->close();
}

/*
|--------------------------------------------------------------------------
| FETCH AVAILABLE LIVESTOCK FOR PROCESSING
|--------------------------------------------------------------------------
*/
$livestockStmt = $conn->prepare("
    SELECT l.id, l.type, l.quantity, l.weight, l.avg_weight, l.supplier, 
           l.arrival_date, l.status, l.processing_status, l.batch_number,
           ps.started_at, ps.completed_at,
           TIME_FORMAT(TIMEDIFF(NOW(), ps.started_at), '%H:%i') as processing_time,
           DATE_FORMAT(l.arrival_date, '%M %d, %Y') as formatted_date
    FROM livestock l
    LEFT JOIN processing_stations ps ON l.id = ps.livestock_id
    WHERE l.status IN ('alive', 'processing')
    ORDER BY 
        CASE l.status WHEN 'processing' THEN 1 WHEN 'alive' THEN 2 END,
        l.arrival_date ASC
");
$livestockStmt->execute();
$livestockResult = $livestockStmt->get_result();
$livestockList = $livestockResult->fetch_all(MYSQLI_ASSOC);
$livestockStmt->close();

/*
|--------------------------------------------------------------------------
| FETCH CUT ORDERS
|--------------------------------------------------------------------------
*/
$cutStmt = $conn->prepare("
    SELECT id, animal, cut_type, weight, priority, status, 
           DATE_FORMAT(created_at, '%M %d, %Y %h:%i %p') as formatted_date,
           created_at
    FROM cut_orders
    WHERE assigned_to = ?
    ORDER BY 
        FIELD(status,'Pending','In Progress','Completed'),
        FIELD(priority,'High','Normal','Low'),
        created_at DESC
");
$cutStmt->bind_param("i", $butcher_id);
$cutStmt->execute();
$cutResult = $cutStmt->get_result();
$cutOrders = $cutResult->fetch_all(MYSQLI_ASSOC);
$cutStmt->close();

/*
|--------------------------------------------------------------------------
| FETCH RECENT PROCESSING HISTORY
|--------------------------------------------------------------------------
*/
$processingStmt = $conn->prepare("
    SELECT ps.livestock_type, ps.batch_number, ps.input_weight_kg, 
           ps.output_weight_kg, ps.yield_percentage, ps.started_at, ps.completed_at,
           TIME_FORMAT(TIMEDIFF(ps.completed_at, ps.started_at), '%H:%i') as total_time,
           DATE_FORMAT(ps.completed_at, '%M %d, %Y %h:%i %p') as formatted_completed,
           l.quantity, l.supplier
    FROM processing_stations ps
    LEFT JOIN livestock l ON ps.livestock_id = l.id
    WHERE ps.processed_by = ? AND ps.status = 'completed'
    ORDER BY ps.completed_at DESC
    LIMIT 5
");
$processingStmt->bind_param("i", $butcher_id);
$processingStmt->execute();
$processingResult = $processingStmt->get_result();
$processingHistory = $processingResult->fetch_all(MYSQLI_ASSOC);
$processingStmt->close();

/*
|--------------------------------------------------------------------------
| FETCH PRODUCTION STATISTICS
|--------------------------------------------------------------------------
*/
$statsStmt = $conn->prepare("
    SELECT 
        COUNT(*) as total_cuts,
        SUM(weight) as total_weight,
        AVG(TIMESTAMPDIFF(MINUTE, DATE_SUB(NOW(), INTERVAL 30 MINUTE), NOW())) as avg_time_per_kg
    FROM cut_orders 
    WHERE assigned_to = ? AND status = 'Completed' 
    AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
");
$statsStmt->bind_param("i", $butcher_id);
$statsStmt->execute();
$statsResult = $statsStmt->get_result();
$stats = $statsResult->fetch_assoc();
$statsStmt->close();

// Define cut types for each animal
$beef_cuts = [
    'Beef Brisket',
    'Beef Chuck', 
    'Beef Flank',
    'Beef Loin',
    'Beef Plate',
    'Beef Rib',
    'Beef Round',
    'Beef Shank'
];

$pork_cuts = [
    'Pork Belly',
    'Pork Jowl',
    'Pork Leg',
    'Pork Loin', 
    'Pork Shoulder',
    'Pork Spare Ribs'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Butcher Cuts | Delfin Meat Shop</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <!-- Bootstrap -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">

    <style>
        body { background:#FFF8F1; }

        .sidebar {
            position:fixed; top:0; left:0;
            width:250px; height:100vh;
            background:linear-gradient(180deg,#D35400,#E67E22);
            padding-top:70px; color:#fff;
        }

        .sidebar a {
            color:#FFEEDB; text-decoration:none;
            padding:14px 20px; display:block;
            border-left:4px solid transparent;
        }

        .sidebar a:hover,
        .sidebar a.active {
            background:rgba(255,255,255,.15);
            border-left:4px solid #FFE0B2;
        }

        .sidebar .logo {
            position:absolute; top:15px; left:20px;
            font-size:1.4rem; font-weight:bold;
        }

        .top-navbar {
            position:fixed; left:250px; right:0; top:0;
            height:70px; background:#fff;
            border-bottom:3px solid #D35400;
            display:flex; align-items:center;
            justify-content:space-between;
            padding:0 30px;
        }

        .main-content {
            margin-left:250px;
            padding:90px 25px 25px;
        }

        .badge-high { background:#C0392B; }
        .badge-normal { background:#F39C12; }
        .badge-low { background:#27AE60; }

        .status-pending { color:#C0392B; font-weight:600; }
        .status-progress { color:#F39C12; font-weight:600; }
        .status-completed { color:#27AE60; font-weight:600; }

        .btn-butcher {
            background:#D35400; color:#fff;
        }
        .btn-butcher:hover { background:#A04000; }

        .animal-pig { color:#E74C3C; }
        .animal-cow { color:#8E44AD; }
        
        .alert-messages {
            position: fixed;
            top: 80px;
            right: 20px;
            z-index: 1000;
            min-width: 300px;
        }
        
        .card-header {
            font-weight: 600;
        }
        
        .livestock-status {
            font-size: 0.85rem;
        }
        
        .table th {
            font-weight: 600;
            background-color: #f8f9fa;
        }
        
        .stats-card {
            border-radius: 10px;
            transition: transform 0.2s;
        }
        
        .stats-card:hover {
            transform: translateY(-5px);
        }
        
        .processing-time {
            font-family: monospace;
            background: #f8f9fa;
            padding: 2px 6px;
            border-radius: 4px;
            font-size: 0.85rem;
        }
        
        .modal-lg-custom {
            max-width: 800px;
        }
        
        .cut-row {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 10px;
            margin-bottom: 8px;
        }
        
        .cut-weight-input {
            max-width: 120px;
        }
        
        .cuts-total {
            background: #e9f7ef;
            border-radius: 8px;
            padding: 12px;
            font-weight: 600;
            color: #27ae60;
        }
    </style>
</head>
<body>

<!-- Messages -->
<?php if ($error_message): ?>
<div class="alert-messages">
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <i class="bi bi-exclamation-triangle"></i> <?= htmlspecialchars($error_message) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
</div>
<?php endif; ?>

<?php if ($success_message): ?>
<div class="alert-messages">
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="bi bi-check-circle"></i> <?= htmlspecialchars($success_message) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
</div>
<?php endif; ?>

<!-- Finish Processing Modal -->
<div class="modal fade" id="finishProcessingModal" tabindex="-1">
    <div class="modal-dialog modal-lg-custom">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title"><i class="bi bi-check-circle"></i> Finish Processing - Record Cuts</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="finishProcessingForm">
                <div class="modal-body">
                    <input type="hidden" name="livestock_id" id="finish_livestock_id">
                    <input type="hidden" name="animal_type" id="finish_animal_type">
                    
                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label class="form-label">Input Weight (kg)</label>
                            <input type="number" id="input_weight" class="form-control" readonly>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Output Weight (kg)</label>
                            <input type="number" name="output_weight" id="output_weight" class="form-control" step="0.01" min="0.1" required 
                                   placeholder="Weight after processing">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Yield Percentage (%)</label>
                            <input type="number" name="yield_percentage" id="yield_percentage" class="form-control" step="0.01" min="0" max="100"
                                   placeholder="Auto-calculated">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Processing Time</label>
                            <div class="processing-time" id="processing_time_display"></div>
                            <small class="text-muted">Started: <span id="started_at_display"></span></small>
                        </div>
                    </div>
                    
                    <!-- Cuts Section -->
                    <div class="mb-4">
                        <h6 class="border-bottom pb-2 mb-3"><i class="bi bi-scissors"></i> Record Individual Cuts (kg)</h6>
                        
                        <!-- Beef Cuts -->
                        <div id="beef_cuts_section" style="display: none;">
                            <div class="mb-3">
                                <h6 class="text-primary mb-3"><i class="bi bi-flower2"></i> Beef Cuts</h6>
                                <?php foreach ($beef_cuts as $cut): ?>
                                <div class="cut-row">
                                    <div class="row align-items-center">
                                        <div class="col-md-6">
                                            <label class="form-label"><?= $cut ?></label>
                                        </div>
                                        <div class="col-md-6">
                                            <input type="number" name="cuts[<?= $cut ?>]" 
                                                   class="form-control form-control-sm cut-weight-input beef-cut-input" 
                                                   step="0.01" min="0" value="0" 
                                                   placeholder="Weight in kg">
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        
                        <!-- Pork Cuts -->
                        <div id="pork_cuts_section" style="display: none;">
                            <div class="mb-3">
                                <h6 class="text-danger mb-3"><i class="bi bi-piggy-bank"></i> Pork Cuts</h6>
                                <?php foreach ($pork_cuts as $cut): ?>
                                <div class="cut-row">
                                    <div class="row align-items-center">
                                        <div class="col-md-6">
                                            <label class="form-label"><?= $cut ?></label>
                                        </div>
                                        <div class="col-md-6">
                                            <input type="number" name="cuts[<?= $cut ?>]" 
                                                   class="form-control form-control-sm cut-weight-input pork-cut-input" 
                                                   step="0.01" min="0" value="0" 
                                                   placeholder="Weight in kg">
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        
                        <!-- Total Cuts Weight -->
                        <div class="cuts-total mt-3">
                            <div class="row">
                                <div class="col-md-6">
                                    <strong>Total Cuts Weight:</strong>
                                </div>
                                <div class="col-md-6">
                                    <span id="total_cuts_weight">0.00</span> kg
                                </div>
                            </div>
                        </div>
                        
                        <!-- Validation Message -->
                        <div id="cuts_validation" class="alert alert-warning mt-2" style="display: none;">
                            <i class="bi bi-exclamation-triangle"></i> 
                            <span id="validation_message"></span>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Processing Notes</label>
                        <textarea name="finish_notes" class="form-control" rows="3" 
                                  placeholder="Any notes about the processing..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="finish_processing" class="btn btn-success" id="finish_button">
                        <i class="bi bi-check2-circle"></i> Finish Processing & Record Cuts
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Complete Cut Modal -->
<div class="modal fade" id="completeCutModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title"><i class="bi bi-scissors"></i> Complete Cut Order</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="complete_id" id="complete_cut_id">
                    
                    <div class="mb-3">
                        <label class="form-label">Cut Details</label>
                        <div class="alert alert-light">
                            <strong id="cut_details"></strong><br>
                            <span id="cut_weight"></span>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Processing Time (minutes)</label>
                        <input type="number" name="cut_time" class="form-control" min="1" max="480" 
                               required placeholder="How long did it take?">
                        <small class="text-muted">Enter the time taken in minutes</small>
                    </div>
                    
                    <div class="alert alert-info">
                        <i class="bi bi-info-circle"></i> This will update inventory automatically.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success">
                        <i class="bi bi-check2-circle"></i> Complete & Update Inventory
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Sidebar -->
<div class="sidebar">
    <div class="logo"><i class="bi bi-droplet-fill"></i> Meat Master</div>

    <a href="butcher_dashboard.php"><i class="bi bi-speedometer2"></i> Dashboard</a>
    <a href="butcher_cuts.php" class="active"><i class="bi bi-scissors"></i> Cuts</a>
    <a href="butcher_production.php"><i class="bi bi-gear-fill"></i> Production</a>
    <a href="butcher_inventory.php"><i class="bi bi-box-seam"></i> Inventory</a>
</div>

<!-- Top Navbar -->
<div class="top-navbar">
    <h5 class="text-warning mb-0"><i class="bi bi-scissors"></i> Butcher Cuts & Processing</h5>

    <div class="d-flex align-items-center gap-3">
        <strong><?= $username ?></strong>
        <a href="../logout.php" class="btn btn-sm btn-butcher">
            <i class="bi bi-box-arrow-right"></i> Logout
        </a>
    </div>
</div>

<!-- Main Content -->
<div class="main-content">

    <!-- Quick Stats -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card stats-card border-primary">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-muted mb-1">Pending Cuts</h6>
                            <h4 class="mb-0 text-primary">
                                <?= count(array_filter($cutOrders, fn($order) => $order['status'] == 'Pending')) ?>
                            </h4>
                        </div>
                        <div class="bg-primary rounded-circle p-3">
                            <i class="bi bi-clock text-white fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stats-card border-warning">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-muted mb-1">Total Weight</h6>
                            <h4 class="mb-0 text-warning">
                                <?= number_format($stats['total_weight'] ?? 0, 1) ?> kg
                            </h4>
                        </div>
                        <div class="bg-warning rounded-circle p-3">
                            <i class="bi bi-scale text-white fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stats-card border-info">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-muted mb-1">Avg Time/Kg</h6>
                            <h4 class="mb-0 text-info">
                                <?= number_format($stats['avg_time_per_kg'] ?? 0, 1) ?> min
                            </h4>
                        </div>
                        <div class="bg-info rounded-circle p-3">
                            <i class="bi bi-stopwatch text-white fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stats-card border-success">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-muted mb-1">Ready Animals</h6>
                            <h4 class="mb-0 text-success">
                                <?= count(array_filter($livestockList, fn($livestock) => $livestock['status'] == 'alive')) ?>
                            </h4>
                        </div>
                        <div class="bg-success rounded-circle p-3">
                            <i class="bi bi-droplet text-white fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Add Livestock Form -->
    <div class="row mb-4">
        <div class="col-md-12">
            <div class="card shadow-sm">
                <div class="card-header bg-warning text-white">
                    <h5 class="mb-0"><i class="bi bi-plus-circle"></i> Add New Livestock</h5>
                </div>
                <div class="card-body">
                    <form method="POST" class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label">Animal Type</label>
                            <select name="type" class="form-select" required>
                                <option value="">Select Type</option>
                                <option value="pig">Pig</option>
                                <option value="cow">Cow</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Quantity</label>
                            <input type="number" name="quantity" class="form-control" min="1" required placeholder="No. of animals">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Total Weight (kg)</label>
                            <input type="number" name="weight" class="form-control" step="0.01" min="0" required placeholder="Total weight">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Supplier</label>
                            <input type="text" name="supplier" class="form-control" placeholder="Supplier name" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Arrival Date</label>
                            <input type="date" name="arrival_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label">Notes</label>
                            <input type="text" name="notes" class="form-control" placeholder="Any special notes or instructions">
                        </div>
                        <div class="col-12">
                            <button type="submit" name="add_livestock" class="btn btn-butcher">
                                <i class="bi bi-save"></i> Add Livestock for Processing
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Livestock & Cut Orders -->
    <div class="row">
        <!-- Livestock List -->
        <div class="col-md-6 mb-4">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-success text-white">
                    <h5 class="mb-0"><i class="bi bi-list-check"></i> Livestock Processing</h5>
                </div>
                <div class="card-body">
                    <?php if (empty($livestockList)): ?>
                        <div class="text-center py-4">
                            <i class="bi bi-inbox text-muted fs-1"></i>
                            <p class="text-muted mt-2">No livestock available for processing.</p>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Batch</th>
                                        <th>Type</th>
                                        <th>Weight</th>
                                        <th>Time</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($livestockList as $livestock): ?>
                                        <tr>
                                            <td>
                                                <small class="text-muted"><?= substr($livestock['batch_number'], 0, 10) ?>...</small>
                                            </td>
                                            <td>
                                                <?= ucfirst($livestock['type']) ?> (<?= $livestock['quantity'] ?>)
                                            </td>
                                            <td><?= number_format($livestock['weight'], 2) ?> kg</td>
                                            <td>
                                                <?php if ($livestock['status'] == 'processing' && $livestock['started_at']): ?>
                                                    <span class="processing-time" title="Processing for <?= $livestock['processing_time'] ?>">
                                                        <i class="bi bi-stopwatch"></i> <?= $livestock['processing_time'] ?>
                                                    </span>
                                                <?php elseif ($livestock['status'] == 'alive'): ?>
                                                    <span class="text-muted">Ready</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($livestock['status'] == 'alive'): ?>
                                                    <form method="POST" class="d-inline">
                                                        <input type="hidden" name="livestock_id" value="<?= $livestock['id'] ?>">
                                                        <button type="submit" name="start_processing" class="btn btn-sm btn-butcher">
                                                            <i class="bi bi-play-fill"></i> Start
                                                        </button>
                                                    </form>
                                                <?php elseif ($livestock['status'] == 'processing'): ?>
                                                    <button class="btn btn-sm btn-success finish-processing-btn" 
                                                            data-livestock-id="<?= $livestock['id'] ?>"
                                                            data-animal-type="<?= $livestock['type'] ?>"
                                                            data-input-weight="<?= $livestock['weight'] ?>"
                                                            data-started-at="<?= $livestock['started_at'] ?>"
                                                            data-processing-time="<?= $livestock['processing_time'] ?>">
                                                        <i class="bi bi-check2-circle"></i> Finish
                                                    </button>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Cut Assignments -->
        <div class="col-md-6 mb-4">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-info text-white">
                    <h5 class="mb-0"><i class="bi bi-list-task"></i> My Cut Assignments</h5>
                </div>
                <div class="card-body">
                    <?php if (empty($cutOrders)): ?>
                        <div class="text-center py-4">
                            <i class="bi bi-clipboard text-muted fs-1"></i>
                            <p class="text-muted mt-2">No cut assignments found.</p>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Cut</th>
                                        <th>Animal</th>
                                        <th>Weight</th>
                                        <th>Priority</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($cutOrders as $order): ?>
                                        <tr>
                                            <td>
                                                <strong><?= $order['cut_type'] ?></strong>
                                                <div class="small text-muted"><?= $order['formatted_date'] ?></div>
                                            </td>
                                            <td>
                                                <span class="animal-<?= strtolower($order['animal']) ?>">
                                                    <i class="bi bi-<?= $order['animal'] == 'Pork' ? 'piggy-bank' : 'flower2' ?>"></i>
                                                    <?= $order['animal'] ?>
                                                </span>
                                            </td>
                                            <td><?= number_format($order['weight'], 2) ?> kg</td>
                                            <td>
                                                <span class="badge 
                                                    <?= strtolower($order['priority']) === 'high' ? 'badge-high' :
                                                        (strtolower($order['priority']) === 'normal' ? 'badge-normal' : 'badge-low'); ?>">
                                                    <?= $order['priority'] ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if ($order['status'] !== 'Completed'): ?>
                                                    <button class="btn btn-sm btn-success complete-cut-btn" 
                                                            data-cut-id="<?= $order['id'] ?>"
                                                            data-cut-details="<?= $order['cut_type'] ?> (<?= $order['animal'] ?>)"
                                                            data-cut-weight="<?= number_format($order['weight'], 2) ?> kg">
                                                        <i class="bi bi-check2-circle"></i> Complete
                                                    </button>
                                                <?php else: ?>
                                                    <span class="text-success">
                                                        <i class="bi bi-check-circle-fill"></i> Completed
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Recent Processing History -->
    <?php if (!empty($processingHistory)): ?>
    <div class="row mt-4">
        <div class="col-md-12">
            <div class="card shadow-sm">
                <div class="card-header bg-dark text-white">
                    <h5 class="mb-0"><i class="bi bi-clock-history"></i> Recent Processing History</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Batch</th>
                                    <th>Type</th>
                                    <th>Input</th>
                                    <th>Output</th>
                                    <th>Yield</th>
                                    <th>Time Taken</th>
                                    <th>Completed</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($processingHistory as $history): ?>
                                    <tr>
                                        <td><small><?= $history['batch_number'] ?></small></td>
                                        <td>
                                            <i class="bi bi-<?= $history['livestock_type'] == 'pig' ? 'piggy-bank' : 'flower2' ?>"></i>
                                            <?= ucfirst($history['livestock_type']) ?> (<?= $history['quantity'] ?>)
                                        </td>
                                        <td><?= number_format($history['input_weight_kg'], 2) ?> kg</td>
                                        <td><?= number_format($history['output_weight_kg'], 2) ?> kg</td>
                                        <td>
                                            <span class="badge 
                                                <?= $history['yield_percentage'] > 70 ? 'bg-success' : 
                                                   ($history['yield_percentage'] > 60 ? 'bg-warning' : 'bg-danger') ?>">
                                                <?= number_format($history['yield_percentage'], 1) ?>%
                                            </span>
                                        </td>
                                        <td>
                                            <span class="processing-time">
                                                <i class="bi bi-stopwatch"></i> <?= $history['total_time'] ?>
                                            </span>
                                        </td>
                                        <td><small><?= $history['formatted_completed'] ?></small></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

</div>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Auto-dismiss alerts after 5 seconds
    document.addEventListener('DOMContentLoaded', function() {
        setTimeout(function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(function(alert) {
                const bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            });
        }, 5000);
        
        // Finish Processing Modal
        const finishProcessingModal = new bootstrap.Modal(document.getElementById('finishProcessingModal'));
        const finishButtons = document.querySelectorAll('.finish-processing-btn');
        
        finishButtons.forEach(button => {
            button.addEventListener('click', function() {
                const livestockId = this.getAttribute('data-livestock-id');
                const animalType = this.getAttribute('data-animal-type');
                const inputWeight = this.getAttribute('data-input-weight');
                const startedAt = this.getAttribute('data-started-at');
                const processingTime = this.getAttribute('data-processing-time');
                
                document.getElementById('finish_livestock_id').value = livestockId;
                document.getElementById('finish_animal_type').value = animalType;
                document.getElementById('input_weight').value = inputWeight;
                document.getElementById('processing_time_display').textContent = processingTime;
                document.getElementById('started_at_display').textContent = startedAt ? 
                    new Date(startedAt).toLocaleString() : 'Not recorded';
                
                // Show the appropriate cuts section
                document.getElementById('beef_cuts_section').style.display = 'none';
                document.getElementById('pork_cuts_section').style.display = 'none';
                
                if (animalType === 'cow') {
                    document.getElementById('beef_cuts_section').style.display = 'block';
                } else if (animalType === 'pig') {
                    document.getElementById('pork_cuts_section').style.display = 'block';
                }
                
                // Reset all cut inputs
                document.querySelectorAll('.cut-weight-input').forEach(input => {
                    input.value = '0';
                });
                updateTotalCuts();
                
                finishProcessingModal.show();
            });
        });
        
        // Complete Cut Modal
        const completeCutModal = new bootstrap.Modal(document.getElementById('completeCutModal'));
        const completeButtons = document.querySelectorAll('.complete-cut-btn');
        
        completeButtons.forEach(button => {
            button.addEventListener('click', function() {
                const cutId = this.getAttribute('data-cut-id');
                const cutDetails = this.getAttribute('data-cut-details');
                const cutWeight = this.getAttribute('data-cut-weight');
                
                document.getElementById('complete_cut_id').value = cutId;
                document.getElementById('cut_details').textContent = cutDetails;
                document.getElementById('cut_weight').textContent = cutWeight;
                
                completeCutModal.show();
            });
        });
        
        // Auto-calculate yield percentage
        const outputWeightInput = document.getElementById('output_weight');
        const yieldPercentageInput = document.getElementById('yield_percentage');
        
        if (outputWeightInput && yieldPercentageInput) {
            outputWeightInput.addEventListener('input', function() {
                const inputWeight = parseFloat(document.getElementById('input_weight').value) || 0;
                const outputWeight = parseFloat(this.value) || 0;
                
                if (inputWeight > 0 && outputWeight > 0) {
                    const yieldPercent = (outputWeight / inputWeight) * 100;
                    yieldPercentageInput.value = yieldPercent.toFixed(2);
                }
            });
        }
        
        // Calculate total cuts weight
        function updateTotalCuts() {
            let total = 0;
            const cutInputs = document.querySelectorAll('.cut-weight-input');
            
            cutInputs.forEach(input => {
                const weight = parseFloat(input.value) || 0;
                total += weight;
            });
            
            document.getElementById('total_cuts_weight').textContent = total.toFixed(2);
            
            // Validate cuts total vs output weight
            const outputWeight = parseFloat(document.getElementById('output_weight').value) || 0;
            const validationDiv = document.getElementById('cuts_validation');
            const messageSpan = document.getElementById('validation_message');
            const finishButton = document.getElementById('finish_button');
            
            if (outputWeight > 0 && total > 0) {
                const diff = Math.abs(total - outputWeight);
                const diffPercent = (diff / outputWeight) * 100;
                
                if (diffPercent > 5) {
                    validationDiv.style.display = 'block';
                    messageSpan.textContent = `Warning: Cuts total (${total.toFixed(2)}kg) differs from output weight (${outputWeight.toFixed(2)}kg) by ${diff.toFixed(2)}kg (${diffPercent.toFixed(1)}%).`;
                    validationDiv.className = 'alert alert-warning mt-2';
                    finishButton.disabled = false;
                } else if (diff > 0.1) {
                    validationDiv.style.display = 'block';
                    messageSpan.textContent = `Note: Cuts total (${total.toFixed(2)}kg) is ${diff.toFixed(2)}kg different from output weight (${outputWeight.toFixed(2)}kg).`;
                    validationDiv.className = 'alert alert-info mt-2';
                    finishButton.disabled = false;
                } else {
                    validationDiv.style.display = 'none';
                    finishButton.disabled = false;
                }
            } else {
                validationDiv.style.display = 'none';
                finishButton.disabled = false;
            }
        }
        
        // Add event listeners to cut inputs
        document.addEventListener('input', function(e) {
            if (e.target.classList.contains('cut-weight-input') || e.target.id === 'output_weight') {
                updateTotalCuts();
            }
        });
        
        // Calculate yield when cuts change
        document.addEventListener('input', function(e) {
            if (e.target.classList.contains('cut-weight-input')) {
                const inputWeight = parseFloat(document.getElementById('input_weight').value) || 0;
                let totalCuts = 0;
                
                document.querySelectorAll('.cut-weight-input').forEach(input => {
                    totalCuts += parseFloat(input.value) || 0;
                });
                
                if (inputWeight > 0 && totalCuts > 0) {
                    const yieldPercent = (totalCuts / inputWeight) * 100;
                    yieldPercentageInput.value = yieldPercent.toFixed(2);
                    outputWeightInput.value = totalCuts.toFixed(2);
                }
            }
        });
    });
</script>
</body>
</html>