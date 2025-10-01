<?php
require_once 'includes/session_config.php';
require_once 'includes/auth_check.php';
require_once 'config/database.php';

// Check if ID is provided
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: repair_items.php');
    exit;
}

$repair_item_id = $_GET['id'];

// Fetch repair item details
$stmt = $conn->prepare("
    SELECT 
        ri.*,
        GROUP_CONCAT(DISTINCT rivt.vehicle_type_id) as selected_vehicle_types,
        GROUP_CONCAT(DISTINCT vt.name) as vehicle_type_names
    FROM repair_items ri
    LEFT JOIN repair_item_vehicle_types rivt ON ri.repair_item_id = rivt.repair_item_id
    LEFT JOIN vehicle_types vt ON rivt.vehicle_type_id = vt.vehicle_type_id
    WHERE ri.repair_item_id = ?
    GROUP BY ri.repair_item_id
");
$stmt->execute([$repair_item_id]);
$repair_item = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$repair_item) {
    header('Location: repair_items.php');
    exit;
}

// Get associated parts if any
$parts_query = "
    SELECT 
        rip.*,
        i.part_name_number,
        i.description,
        i.unit_cost
    FROM repair_item_parts rip
    JOIN inventory i ON rip.inventory_id = i.inventory_id
    WHERE rip.repair_item_id = ?
";
$stmt = $conn->prepare($parts_query);
$stmt->execute([$repair_item_id]);
$associated_parts = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate total parts cost
$total_parts_cost = 0;
foreach ($associated_parts as $part) {
    $total_parts_cost += $part['unit_cost'] * $part['quantity'];
}

// Use the stored labor cost instead of calculating it
$labor_cost = $repair_item['labor_cost'];
$total_cost = $labor_cost + $total_parts_cost;

// Set page title for header
$page_title = "View Repair Item";
?>

<?php include 'includes/header.php'; ?>

<div class="container-fluid mt-4">
        <div class="row">
            <div class="col-12 mb-4">
                <div class="d-flex justify-content-between align-items-center">
                    <h2>View Repair Item</h2>
                    <div>
                        <a href="repair_item_edit.php?id=<?php echo $repair_item_id; ?>" class="btn btn-primary me-2">
                            <i class="bi bi-pencil"></i> Edit
                        </a>
                        <a href="repair_items.php" class="btn btn-outline-secondary">
                            <i class="bi bi-arrow-left"></i> Back to List
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <!-- Left Column - Basic Information -->
            <div class="col-md-8">
                <div class="card mb-4">
                    <div class="card-header">
                        <h5 class="card-title mb-0">Basic Information</h5>
                    </div>
                    <div class="card-body">
                        <div class="row mb-3">
                            <div class="col-md-8">
                                <label class="form-label fw-bold">Name</label>
                                <p class="mb-0"><?php echo htmlspecialchars($repair_item['name']); ?></p>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-bold">Estimated Labor Hours</label>
                                <p class="mb-0"><?php echo number_format($repair_item['estimated_hours'], 1); ?> hours</p>
                            </div>
                        </div>

                        <div class="row mb-3">
                            <div class="col-md-4">
                                <label class="form-label fw-bold">Labor Cost</label>
                                <p class="mb-0">$<?php echo number_format($repair_item['labor_cost'], 2); ?></p>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold">Short Description</label>
                            <p class="mb-0"><?php echo htmlspecialchars($repair_item['description']); ?></p>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold">Full Work Description</label>
                            <div>
                                <?php echo nl2br(htmlspecialchars($repair_item['work_description'])); ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Vehicle Types Card -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h5 class="card-title mb-0">Vehicle Types</h5>
                    </div>
                    <div class="card-body">
                        <div class="d-flex flex-wrap gap-2">
                            <?php 
                            $vehicle_types = explode(',', $repair_item['vehicle_type_names']);
                            foreach ($vehicle_types as $type): 
                            ?>
                                <span class="badge bg-primary"><?php echo htmlspecialchars($type); ?></span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Column - Parts and Cost -->
            <div class="col-md-4">
                <!-- Parts Section -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h5 class="card-title mb-0">Parts Required</h5>
                    </div>
                    <div class="card-body">
                        <?php if ($repair_item['has_parts'] && !empty($associated_parts)): ?>
                        <?php foreach ($associated_parts as $part): ?>
                            <div class="card mb-2">
                                <div class="card-body p-2">
                                        <div class="d-flex justify-content-between align-items-center">
                                        <div>
                                            <h6 class="mb-1"><?php echo htmlspecialchars($part['part_name_number']); ?></h6>
                                            <small class="text-muted"><?php echo htmlspecialchars($part['description']); ?></small>
                                        </div>
                                            <div class="text-end">
                                        <span class="badge bg-success">
                                            <?php echo $part['quantity']; ?> × $<?php echo number_format($part['unit_cost'], 2); ?>
                                        </span>
                                                <div class="mt-1 text-end">
                                                    <small class="fw-bold">$<?php echo number_format($part['unit_cost'] * $part['quantity'], 2); ?></small>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="alert alert-info mb-0">
                                <i class="bi bi-info-circle me-2"></i> No parts associated with this repair item.
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Cost Summary -->
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title mb-0">Cost Summary</h5>
                    </div>
                    <div class="card-body">
                        <div class="row mb-2">
                            <div class="col-7">Labor Cost:</div>
                            <div class="col-5 text-end fw-bold">$<?php echo number_format($labor_cost, 2); ?></div>
                        </div>
                        <div class="row mb-2">
                            <div class="col-7">Parts Cost:</div>
                            <div class="col-5 text-end fw-bold">$<?php echo number_format($total_parts_cost, 2); ?></div>
                        </div>
                        <hr>
                        <div class="row">
                            <div class="col-7">Total Estimated Cost:</div>
                            <div class="col-5 text-end fw-bold text-primary">$<?php echo number_format($total_cost, 2); ?></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

<?php include 'includes/footer.php'; ?> 