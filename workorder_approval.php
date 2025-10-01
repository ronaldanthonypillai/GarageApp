<?php
require_once 'includes/init.php';
require_once 'includes/session_config.php';
require_once 'includes/auth_check.php';
require_once 'config/database.php';

// Check permission for work order approval
requirePermission('view_work_orders');

// Get work order ID from URL
if (!isset($_GET['id']) || empty($_GET['id']) || !is_numeric($_GET['id'])) {
    $_SESSION['error_message'] = "Work order ID is required.";
    header('Location: work_orders.php');
    exit;
}

$work_order_id = intval($_GET['id']);

// Fetch work order details
$stmt = $conn->prepare("
    SELECT 
        wo.*,
        c.name AS customer_name,
        c.contact_person,
        c.phone AS customer_phone,
        v.year,
        v.make,
        v.model,
        v.unit_number,
        v.vin
    FROM work_orders wo
    JOIN customers c ON wo.customer_id = c.customer_id
    JOIN vehicles v ON wo.vehicle_id = v.vehicle_id
    WHERE wo.work_order_id = ?
");
$stmt->execute([$work_order_id]);
$work_order = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$work_order) {
    $_SESSION['error_message'] = "Work order not found.";
    header('Location: work_orders.php');
    exit;
}

// Check if work order is in Completed status
if ($work_order['status'] !== 'Completed') {
    $_SESSION['error_message'] = "Work order must be in 'Completed' status to approve.";
    header('Location: work_orders.php');
    exit;
}

// Fetch repair items and their details
$stmt = $conn->prepare("
    SELECT 
        wori.*,
        ri.name as repair_name,
        ri.description as repair_description,
        ri.estimated_hours,
        ri.labor_cost,
        ma.mechanic_id,
        m.name as mechanic_name,
        ma.actual_start_datetime,
        ma.actual_end_datetime,
        ma.status as assignment_status
    FROM work_order_repair_items wori
    JOIN repair_items ri ON wori.repair_item_id = ri.repair_item_id
    LEFT JOIN mechanic_assignments ma ON wori.work_order_repair_item_id = ma.work_order_repair_item_id
    LEFT JOIN mechanics m ON ma.mechanic_id = m.mechanic_id
    WHERE wori.work_order_id = ?
    ORDER BY wori.work_order_repair_item_id
");
$stmt->execute([$work_order_id]);
$repair_items = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch parts used for this work order grouped by repair item
// Exclude rejected parts as they don't need further action
$stmt = $conn->prepare("
    SELECT 
        wopu.*,
        i.part_name_number,
        i.manufacturer_part_number,
        i.unit_cost
    FROM work_order_parts_used wopu
    JOIN inventory i ON wopu.inventory_id = i.inventory_id
    WHERE wopu.work_order_id = ? AND wopu.status != 'Rejected'
    ORDER BY wopu.work_order_repair_item_id, wopu.work_order_parts_used_id
");
$stmt->execute([$work_order_id]);
$all_parts_used = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Group parts by repair item
$parts_by_repair_item = [];
foreach ($all_parts_used as $part) {
    $repair_item_id = $part['work_order_repair_item_id'];
    if (!isset($parts_by_repair_item[$repair_item_id])) {
        $parts_by_repair_item[$repair_item_id] = [];
    }
    $parts_by_repair_item[$repair_item_id][] = $part;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Work Order Approval - Diesel Garage</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <style>
        /* WGCA Colors */
        :root {
            --wgca-blue: #0071DC;
            --wgca-blue-light: #E6F1FC;
            --wgca-blue-dark: #004F9A;
            --wgca-green: #2E8540;
            --wgca-green-light: #E7F4E4;
            --wgca-yellow: #FFC220;
            --wgca-yellow-light: #FFF5D6;
            --wgca-red: #CC0000;
            --wgca-red-light: #FFEBEB;
            --wgca-gray: #46474A;
            --wgca-gray-light: #F2F2F2;
            --wgca-purple: #686198;
            --wgca-purple-light: #F0EFF7;
        }

        /* Custom Card Styles */
        .card {
            border: none;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }

        /* Work Order Information Header */
        .card-header.bg-work-order {
            background-color: var(--wgca-blue-dark) !important;
            color: white !important;
        }

        /* Repair Item Headers */
        .card-header.bg-repair-item {
            background-color: var(--wgca-purple) !important;
            color: white !important;
        }

        .card-header.bg-info {
            background-color: var(--wgca-blue-light) !important;
            color: var(--wgca-blue) !important;
        }

        .card-header.bg-warning {
            background-color: var(--wgca-yellow-light) !important;
            color: var(--wgca-gray) !important;
        }

        .card-header.bg-success {
            background-color: var(--wgca-green) !important;
        }

        /* Button Styles */
        .btn-success {
            background-color: var(--wgca-green);
            border-color: var(--wgca-green);
        }

        .btn-success:hover {
            background-color: #236B33;
            border-color: #236B33;
        }

        .btn-outline-danger {
            color: var(--wgca-red);
            border-color: var(--wgca-red);
        }

        .btn-outline-danger:hover {
            background-color: var(--wgca-red);
            border-color: var(--wgca-red);
        }

        .btn-outline-warning {
            color: var(--wgca-gray);
            border-color: var(--wgca-yellow);
            background-color: var(--wgca-yellow-light);
        }

        .btn-outline-warning:hover {
            background-color: var(--wgca-yellow);
            border-color: var(--wgca-yellow);
            color: var(--wgca-gray);
        }

        /* Badge Styles */
        .badge.bg-success {
            background-color: var(--wgca-green) !important;
        }

        .badge.bg-warning {
            background-color: var(--wgca-yellow) !important;
            color: var(--wgca-gray) !important;
        }

        .badge.bg-danger {
            background-color: var(--wgca-red) !important;
        }

        .badge.bg-info {
            background-color: var(--wgca-blue-light) !important;
            color: var(--wgca-blue) !important;
        }

        /* Alert Styles */
        .alert-info {
            background-color: var(--wgca-blue-light);
            border-color: var(--wgca-blue);
            color: var(--wgca-blue);
        }

        /* Table Styles */
        .table-warning {
            background-color: var(--wgca-yellow-light) !important;
        }

        .table-light {
            background-color: var(--wgca-gray-light) !important;
        }

        /* Text Colors */
        .text-primary {
            color: var(--wgca-blue) !important;
        }

        .text-success {
            color: var(--wgca-green) !important;
        }

        .text-warning {
            color: var(--wgca-gray) !important;
        }

        .text-danger {
            color: var(--wgca-red) !important;
        }

        /* Border Colors */
        .border-end {
            border-color: var(--wgca-gray-light) !important;
        }

        .border-top {
            border-color: var(--wgca-gray-light) !important;
        }

        /* Custom Styles */
        .repair-item-card {
            border-left: 4px solid var(--wgca-blue);
            transition: all 0.3s ease;
        }

        .repair-item-card:hover {
            border-left-color: var(--wgca-green);
        }

        .parts-section {
            background-color: var(--wgca-gray-light);
            border-radius: 0.25rem;
        }

        .sticky-top {
            top: 1rem !important;
        }
    </style>
</head>
<body>
    <?php include 'includes/navbar.php'; ?>

    <div class="container-fluid mt-4">
        <!-- Header Section -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2>
                    <i class="bi bi-check-circle me-2"></i>
                    Work Order Approval
                </h2>
                <p class="text-muted mb-0">Review and approve completed work for Work Order #<?php echo htmlspecialchars($work_order['work_order_number']); ?></p>
            </div>
            <div>
                <a href="work_orders.php" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left me-2"></i>Back to Work Orders
                </a>
            </div>
        </div>

        <div class="row">
            <!-- Main Content -->
            <div class="col-lg-8">
                <!-- Work Order Info Card -->
                <div class="card mb-4">
                    <div class="card-header bg-work-order">
                        <h5 class="mb-0"><i class="bi bi-clipboard-data me-2"></i>Work Order Information</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6">
                                <p><strong>Work Order #:</strong> <?php echo htmlspecialchars($work_order['work_order_number']); ?></p>
                                <p><strong>Customer:</strong> <?php echo htmlspecialchars($work_order['customer_name']); ?></p>
                                <p><strong>Contact Person:</strong> <?php echo htmlspecialchars($work_order['contact_person'] ?? 'N/A'); ?></p>
                                <p><strong>Phone:</strong> <?php echo htmlspecialchars($work_order['customer_phone'] ?? 'N/A'); ?></p>
                            </div>
                            <div class="col-md-6">
                                <p><strong>Vehicle:</strong> <?php echo htmlspecialchars($work_order['unit_number'] . ' - ' . $work_order['year'] . ' ' . $work_order['make'] . ' ' . $work_order['model']); ?></p>
                                <p><strong>VIN:</strong> <?php echo htmlspecialchars($work_order['vin']); ?></p>
                                <p><strong>Current KMs:</strong> <?php echo number_format($work_order['current_kms']); ?></p>
                                <p><strong>Status:</strong> <span class="badge bg-success"><?php echo htmlspecialchars($work_order['status']); ?></span></p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Repair Items for Approval -->
                <?php if (empty($repair_items)): ?>
                    <div class="card mb-4">
                        <div class="card-body text-center">
                            <p class="text-muted">No repair items found for this work order.</p>
                        </div>
                    </div>
                <?php else: ?>
                    <?php foreach ($repair_items as $index => $item): ?>
                        <div class="card mb-4 repair-item-card">
                            <div class="card-header bg-repair-item">
                                <div class="d-flex justify-content-between align-items-center">
                                    <h5 class="mb-0">
                                        <i class="bi bi-tools me-2"></i>
                                        Repair Item #<?php echo $index + 1; ?>: <?php echo htmlspecialchars($item['repair_name']); ?>
                                    </h5>
                                    <span class="badge bg-light text-dark">
                                        <?php echo htmlspecialchars($item['assignment_status'] ?? 'N/A'); ?>
                                    </span>
                                </div>
                            </div>
                            <div class="card-body">
                                <!-- Repair Item Details -->
                                <div class="row mb-3">
                                    <div class="col-md-8">
                                        <h6 class="fw-bold text-primary">Description:</h6>
                                        <p class="mb-2"><?php echo htmlspecialchars($item['repair_description']); ?></p>
                                        
                                        <div class="row">
                                            <div class="col-md-6">
                                                <small class="text-muted">
                                                    <strong>Estimated Hours:</strong> <?php echo number_format($item['estimated_hours'], 2); ?><br>
                                                    <strong>Labor Cost:</strong> $<?php echo number_format($item['labor_cost'], 2); ?><br>
                                                    <strong>Mechanic:</strong> <?php echo htmlspecialchars($item['mechanic_name'] ?? 'Not Assigned'); ?>
                                                </small>
                                            </div>
                                            <div class="col-md-6">
                                                <?php if ($item['actual_start_datetime'] || $item['actual_end_datetime']): ?>
                                                    <small class="text-muted">
                                                        <?php if ($item['actual_start_datetime']): ?>
                                                            <strong>Started:</strong> <?php echo date('M d, Y H:i', strtotime($item['actual_start_datetime'])); ?><br>
                                                        <?php endif; ?>
                                                        <?php if ($item['actual_end_datetime']): ?>
                                                            <strong>Completed:</strong> <?php echo date('M d, Y H:i', strtotime($item['actual_end_datetime'])); ?>
                                                        <?php endif; ?>
                                                    </small>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <!-- Individual Approval Controls -->
                                        <div class="d-grid gap-2">
                                            <button type="button" class="btn btn-success btn-sm approve-repair-item" 
                                                    data-repair-item-id="<?php echo $item['work_order_repair_item_id']; ?>"
                                                    data-repair-name="<?php echo htmlspecialchars($item['repair_name']); ?>">
                                                <i class="bi bi-check-circle me-1"></i>Approve This Repair
                                            </button>
                                            <button type="button" class="btn btn-outline-danger btn-sm reject-repair-item"
                                                    data-repair-item-id="<?php echo $item['work_order_repair_item_id']; ?>"
                                                    data-repair-name="<?php echo htmlspecialchars($item['repair_name']); ?>">
                                                <i class="bi bi-x-circle me-1"></i>Reject This Repair
                                            </button>
                                        </div>
                                    </div>
                                </div>

                                <!-- Parts Used for this Repair Item -->
                                <?php 
                                $repair_item_parts = $parts_by_repair_item[$item['work_order_repair_item_id']] ?? [];
                                // Only show non-rejected parts
                                $repair_item_parts = array_filter($repair_item_parts, function($part) {
                                    return $part['status'] !== 'Rejected';
                                });
                                if (!empty($repair_item_parts)): 
                                ?>
                                    <div class="border-top pt-3 parts-section mt-3 p-3">
                                        <h6 class="fw-bold text-warning">
                                            <i class="bi bi-gear me-2"></i>Parts Used for This Repair
                                        </h6>
                                        <div class="table-responsive">
                                            <table class="table table-sm table-striped">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th>Part Name/Number</th>
                                                        <th>Manufacturer Part#</th>
                                                        <th>Quantity</th>
                                                        <th>Unit Price</th>
                                                        <th>Total Price</th>
                                                        <th>Status</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php 
                                                    $repair_item_parts_total = 0;
                                                    foreach ($repair_item_parts as $part): 
                                                        $repair_item_parts_total += $part['total_price'];
                                                    ?>
                                                        <tr>
                                                            <td><?php echo htmlspecialchars($part['part_name_number']); ?></td>
                                                            <td><?php echo htmlspecialchars($part['manufacturer_part_number'] ?? 'N/A'); ?></td>
                                                            <td><?php echo $part['quantity']; ?></td>
                                                            <td>$<?php echo number_format($part['unit_price'], 2); ?></td>
                                                            <td>$<?php echo number_format($part['total_price'], 2); ?></td>
                                                            <td>
                                                                <span class="badge bg-<?php 
                                                                    echo match($part['status']) {
                                                                        'Accepted' => 'success',
                                                                        'Not Required' => 'secondary',
                                                                        'Pending Approval' => 'warning text-dark',
                                                                        'Approved' => 'success',
                                                                        'Rejected' => 'danger',
                                                                        default => 'secondary'
                                                                    };
                                                                ?>"
                                                                style="<?php 
                                                                    echo ($part['status'] === 'Accepted' || $part['status'] === 'Approved') 
                                                                        ? 'background-color: var(--wgca-green) !important;' 
                                                                        : ''; 
                                                                ?>"
                                                                >
                                                                    <?php echo htmlspecialchars($part['status']); ?>
                                                                </span>
                                                            </td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                                <tfoot class="table-warning">
                                                    <tr>
                                                        <th colspan="4">Parts Total for This Repair:</th>
                                                        <th>$<?php echo number_format($repair_item_parts_total, 2); ?></th>
                                                        <th></th>
                                                    </tr>
                                                </tfoot>
                                            </table>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <div class="border-top pt-3">
                                        <p class="text-muted mb-0">
                                            <i class="bi bi-info-circle me-2"></i>No parts were used for this repair item.
                                        </p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <!-- Summary and Actions Sidebar -->
            <div class="col-lg-4">
                <div class="card sticky-top">
                    <div class="card-header bg-info">
                        <h5 class="mb-0"><i class="bi bi-clipboard-check me-2"></i>Approval Summary</h5>
                    </div>
                    <div class="card-body">
                        <div class="alert alert-info mb-4">
                            <i class="bi bi-info-circle me-2"></i>
                            <strong>Individual Approval:</strong> You can approve or reject each repair item separately using the buttons on each repair card.
                        </div>
                        
                        <div class="d-grid gap-2">
                            <button type="button" class="btn btn-success" id="approveAllBtn">
                                <i class="bi bi-check-circle-fill me-2"></i>Approve All Repairs
                            </button>
                            <hr>
                            <a href="work_order_view.php?id=<?php echo $work_order_id; ?>" class="btn btn-outline-primary">
                                <i class="bi bi-eye me-2"></i>View Full Details
                            </a>
                            <a href="work_orders.php" class="btn btn-outline-secondary">
                                <i class="bi bi-arrow-left me-2"></i>Back to Work Orders
                            </a>
                        </div>
                    </div>
                    
                    <!-- Summary Card -->
                    <div class="card-footer bg-light">
                        <h6 class="mb-3 text-primary">Work Order Summary</h6>
                        <div class="row text-center">
                            <div class="col-6">
                                <div class="border-end">
                                    <h5 class="text-primary mb-0"><?php echo count($repair_items); ?></h5>
                                    <small class="text-muted">Repair Items</small>
                                </div>
                            </div>
                            <div class="col-6">
                                <h5 class="text-warning mb-0"><?php echo count($all_parts_used); ?></h5>
                                <small class="text-muted">Parts Used</small>
                            </div>
                        </div>
                        <?php 
                        $total_parts_cost = 0;
                        foreach ($all_parts_used as $part) {
                            // Only include non-rejected parts in the total cost
                            if ($part['status'] !== 'Rejected') {
                            $total_parts_cost += $part['total_price'];
                            }
                        }
                        if (!empty($all_parts_used)): 
                        ?>
                            <div class="mt-3 text-center">
                                <strong class="text-primary">Total Parts Cost: $<?php echo number_format($total_parts_cost, 2); ?></strong>
                            </div>
                        <?php endif; ?>
                        
                        <!-- Labor Cost Summary -->
                        <?php 
                        $total_labor_cost = 0;
                        foreach ($repair_items as $item) {
                            $total_labor_cost += $item['labor_cost'];
                        }
                        ?>
                        <div class="mt-2 text-center">
                            <strong class="text-primary">Total Labor Cost: $<?php echo number_format($total_labor_cost, 2); ?></strong>
                        </div>
                        <hr>
                        <div class="text-center">
                            <h6 class="text-success fw-bold">Grand Total: $<?php echo number_format($total_parts_cost + $total_labor_cost, 2); ?></h6>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <!-- SweetAlert2 JS -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.7.32/dist/sweetalert2.all.min.js"></script>
    <script>
        // Individual repair item approval
        document.querySelectorAll('.approve-repair-item').forEach(button => {
            button.addEventListener('click', function() {
                const repairItemId = this.getAttribute('data-repair-item-id');
                const repairName = this.getAttribute('data-repair-name');
                
                Swal.fire({
                    title: 'Approve Repair Item?',
                    html: `Are you sure you want to approve:<br><strong>${repairName}</strong>?`,
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonColor: '#198754',
                    cancelButtonColor: '#6c757d',
                    confirmButtonText: 'Yes, Approve',
                    cancelButtonText: 'Cancel'
                }).then((result) => {
                    if (result.isConfirmed) {
                        // TODO: Implement individual repair item approval API call
                        Swal.fire({
                            title: 'Approved!',
                            text: `${repairName} has been approved.`,
                            icon: 'success',
                            timer: 2000,
                            timerProgressBar: true,
                            showConfirmButton: false
                        });
                        // TODO: Update UI to show approved status
                    }
                });
            });
        });

        // Individual repair item rejection
        document.querySelectorAll('.reject-repair-item').forEach(button => {
            button.addEventListener('click', function() {
                const repairItemId = this.getAttribute('data-repair-item-id');
                const repairName = this.getAttribute('data-repair-name');
                
                Swal.fire({
                    title: 'Reject Repair Item?',
                    html: `Please provide a reason for rejecting:<br><strong>${repairName}</strong>`,
                    input: 'textarea',
                    inputPlaceholder: 'Enter rejection reason...',
                    inputValidator: (value) => {
                        if (!value || !value.trim()) {
                            return 'Please provide a reason for rejection';
                        }
                    },
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#dc3545',
                    cancelButtonColor: '#6c757d',
                    confirmButtonText: 'Reject',
                    cancelButtonText: 'Cancel'
                }).then((result) => {
                    if (result.isConfirmed) {
                        const reason = result.value;
                        // TODO: Implement individual repair item rejection API call
                        Swal.fire({
                            title: 'Rejected!',
                            text: `${repairName} has been rejected.`,
                            icon: 'error',
                            timer: 2000,
                            timerProgressBar: true,
                            showConfirmButton: false
                        });
                        // TODO: Update UI to show rejected status
                    }
                });
            });
        });

        // Approve all repairs
        document.getElementById('approveAllBtn').addEventListener('click', function() {
            const repairCount = document.querySelectorAll('.approve-repair-item').length;
            
            Swal.fire({
                title: 'Approve All Repair Items?',
                html: `Are you sure you want to approve all <strong>${repairCount}</strong> repair items?`,
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#198754',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Yes, Approve All',
                cancelButtonText: 'Cancel'
            }).then((result) => {
                if (result.isConfirmed) {
                    // TODO: Implement bulk approval API call
                    Swal.fire({
                        title: 'All Approved!',
                        text: `All ${repairCount} repair items have been approved.`,
                        icon: 'success',
                        timer: 2000,
                        timerProgressBar: true,
                        showConfirmButton: false
                    });
                    // TODO: Update UI to show all approved status
                }
            });
        });
    </script>
</body>
</html> 