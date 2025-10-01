<?php
require_once 'includes/init.php';
require_once 'includes/session_config.php';
require_once 'includes/auth_check.php';
require_once 'config/database.php';

// Get work order ID from URL
if (!isset($_GET['id']) || empty($_GET['id']) || !is_numeric($_GET['id'])) {
    $_SESSION['error_message'] = "Work order ID is required.";
    header('Location: work_orders.php');
    exit;
}

$work_order_id = intval($_GET['id']);

// Check if the request came from perform_repair.php
$from_perform_repair = isset($_GET['source']) && $_GET['source'] === 'perform_repair';

// Fetch work order details with customer and vehicle information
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
        v.vin,
        v.status AS vehicle_status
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

// Fetch repair items and their assignments
$repair_items_stmt = $conn->prepare("
    SELECT
        wori.work_order_repair_item_id,
        wori.defect_id,
        d.name AS defect_name,
        d.description AS defect_description,
        ri.repair_item_id,
        ri.name AS repair_name,
        ri.description,
        ri.estimated_hours,
        ri.labor_cost,
        ri.work_description,
        ma.status AS assignment_status,
        ma.notes AS mechanic_notes,
        ma.start_datetime AS scheduled_start,
        ma.end_datetime AS scheduled_end,
        ma.actual_start_datetime,
        ma.actual_end_datetime,
        CASE
            WHEN ma.actual_start_datetime IS NOT NULL AND ma.actual_end_datetime IS NOT NULL THEN
                TIMESTAMPDIFF(MINUTE, ma.actual_start_datetime, ma.actual_end_datetime) / 60.0
            WHEN ma.actual_start_datetime IS NOT NULL AND ma.status = 'In Progress' THEN
                TIMESTAMPDIFF(MINUTE, ma.actual_start_datetime, NOW()) / 60.0
            ELSE 0
        END as actual_hours,
        m.name AS mechanic_name,
        rb.bay_number,
        COALESCE(
            (SELECT GROUP_CONCAT(CONCAT(i.part_name_number, ' (', rip.quantity, ' needed)') SEPARATOR ', ')
            FROM repair_item_parts rip
            JOIN inventory i ON rip.inventory_id = i.inventory_id
            WHERE rip.repair_item_id = ri.repair_item_id),
            'No parts required'
        ) as required_parts
    FROM work_order_repair_items wori
    JOIN repair_items ri ON wori.repair_item_id = ri.repair_item_id
    LEFT JOIN defects d ON wori.defect_id = d.defect_id
    LEFT JOIN mechanic_assignments ma ON wori.work_order_repair_item_id = ma.work_order_repair_item_id
    LEFT JOIN mechanics m ON ma.mechanic_id = m.mechanic_id
    LEFT JOIN repair_bays rb ON ma.bay_id = rb.bay_id
    WHERE wori.work_order_id = ?
    ORDER BY d.defect_id, ma.updated_at DESC, wori.work_order_repair_item_id DESC
");
$repair_items_stmt->execute([$work_order_id]);
$repair_items = $repair_items_stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch defects
$defects_stmt = $conn->prepare("
    SELECT
        d.*,
        DATE_FORMAT(d.created_at, '%M %d, %Y') as created_date,
        GROUP_CONCAT(ri.name SEPARATOR ', ') as repair_items
    FROM defects d
    LEFT JOIN defect_repair_items dri ON d.defect_id = dri.defect_id
    LEFT JOIN repair_items ri ON dri.repair_item_id = ri.repair_item_id
    WHERE d.work_order_id = ?
    GROUP BY d.defect_id
");
$defects_stmt->execute([$work_order_id]);
$defects = $defects_stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch parts used
$parts_stmt = $conn->prepare("
    SELECT
        wopu.work_order_parts_used_id,
        wopu.work_order_id,
        wopu.work_order_repair_item_id,
        wopu.inventory_id,
        wopu.quantity,
        wopu.unit_price,
        wopu.total_price,
        wopu.status,
        wopu.notes,
        wopu.requested_by,
        wopu.approved_by,
        wopu.approved_at,
        wopu.rejection_reason,
        wopu.created_at,
        wopu.updated_at,
        i.part_name_number,
        i.description,
        ri.name as repair_name
    FROM work_order_parts_used wopu
    JOIN inventory i ON wopu.inventory_id = i.inventory_id
    LEFT JOIN work_order_repair_items wori ON wopu.work_order_repair_item_id = wori.work_order_repair_item_id
    LEFT JOIN repair_items ri ON wori.repair_item_id = ri.repair_item_id
    WHERE wopu.work_order_id = ?
");
$parts_stmt->execute([$work_order_id]);
$parts_used = $parts_stmt->fetchAll(PDO::FETCH_ASSOC);
// KPI metrics
$totalRepairs = count($repair_items);
$completedRepairs = 0;
$inProgressRepairs = 0;
$pendingRepairs = 0;
foreach ($repair_items as $ri) {
    $status = $ri['assignment_status'] ?? '';
    if ($status === 'Completed') { $completedRepairs++; }
    elseif ($status === 'In Progress') { $inProgressRepairs++; }
    else { $pendingRepairs++; }
}
$partsUsedCount = count($parts_used);
$partsTotalAmount = 0.0;
foreach ($parts_used as $pu) { $partsTotalAmount += (float)($pu['total_price'] ?? 0); }
$laborEstTotal = 0.0;
$laborActTotal = 0.0;
foreach ($repair_items as $ri) {
    $laborEstTotal += (float)($ri['labor_cost'] ?? 0);
    $laborActTotal += (float)($ri['actual_hours'] ?? 0) *  (float)($ri['labor_cost'] ? ($ri['labor_cost'] / max(1.0,(float)($ri['estimated_hours'] ?? 1))) : 0);
}
$costTotal = $partsTotalAmount + max($laborEstTotal, $laborActTotal);

// Calculate grand total for overview display
$total_labor_cost = 0;
$actual_parts_cost = 0;

foreach ($repair_items as $item) {
    $total_labor_cost += (float)($item['labor_cost'] ?? 0);
}

foreach ($parts_used as $part) {
    $actual_parts_cost += (float)($part['total_price'] ?? 0);
}

$grand_total = $total_labor_cost + $actual_parts_cost;

$progressPct = $totalRepairs > 0 ? round(($completedRepairs / $totalRepairs) * 100) : 0;
$woLastUpdated = $work_order['updated_at'] ?? null;
// Age and ETA metrics
$createdAt = $work_order['created_at'] ?? null;
$etaDate = $work_order['estimated_completion'] ?? null;
function humanDiffDays($from, $to){
    if (!$from || !$to) return null;
    $f = new DateTime($from); $t = new DateTime($to);
    $diff = (int)$f->diff($t)->format('%r%a');
    // produce friendly string
    if ($diff === 0) return 'today';
    $abs = abs($diff);
    return ($diff > 0) ? "$abs d" : ("$abs d ago");
}
$nowIso = date('Y-m-d');
$woAgeText = $createdAt ? humanDiffDays($createdAt, $nowIso) : '—';
$etaText = $etaDate ? humanDiffDays($nowIso, $etaDate) : '—';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo generateCSRFToken(); ?>">
    <title>Work Order #<?php echo $work_order['work_order_number']; ?> - Diesel Garage</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">

    <link href="assets/css/workorder_view.css" rel="stylesheet">
</head>
<body>
    <?php include 'includes/navbar.php'; ?>

<div class="container-fluid mt-2">
    <!-- Hero Header Section -->
    <div class="hero-header">
        <div class="d-flex justify-content-between align-items-start mb-3">
            <div class="d-flex align-items-center gap-3">
                <i class="bi bi-clipboard2-check hero-icon"></i>
                <div>
                    <div class="d-flex align-items-center gap-3 mb-2">
                        <h2 class="work-order-title mb-0">Work Order #<?php echo htmlspecialchars($work_order['work_order_number']); ?></h2>
                        <span class="badge status-badge <?php
                            echo match($work_order['status']) {
                                'Open' => 'bg-success',
                                'Scheduled' => 'bg-info text-dark',
                                'In Progress' => 'bg-warning text-dark',
                                'Completed' => 'bg-success',
                                'Invoiced' => 'bg-secondary',
                                'Cancelled' => 'bg-danger',
                                default => 'bg-secondary'
                            };
                        ?>">
                            <?php echo htmlspecialchars($work_order['status']); ?>
                        </span>
                        <span class="badge priority-badge <?php
                            echo match($work_order['priority']) {
                                'Low' => 'bg-success',
                                'Medium' => 'bg-warning text-dark',
                                'High' => 'bg-danger',
                                default => 'bg-secondary'
                            };
                        ?>">Priority: <?php echo htmlspecialchars($work_order['priority']); ?></span>
                    </div>
                    <div class="work-order-subtitle mb-2">
                        <?php echo htmlspecialchars($work_order['customer_name']); ?> • Unit <?php echo htmlspecialchars($work_order['unit_number']); ?> • <?php echo htmlspecialchars($work_order['year'] . ' ' . $work_order['make'] . ' ' . $work_order['model']); ?>
                        <?php if ($work_order['contact_person']): ?> • Contact: <?php echo htmlspecialchars($work_order['contact_person']); ?><?php endif; ?>
                    </div>
                    <!-- Additional Info Line -->
                    <div class="work-order-info">
                        <span class="info-item">Est. Cost: $<?php echo number_format($grand_total, 0); ?></span>
                        <?php if ($work_order['estimated_completion']): ?>
                            <span class="info-item">• Due: <?php echo date('M d, Y', strtotime($work_order['estimated_completion'])); ?></span>
                        <?php endif; ?>
                        <?php if ($woLastUpdated): ?>
                            <span class="info-item">• Updated <?php echo date('M d, Y g:i A', strtotime($woLastUpdated)); ?></span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="d-flex gap-2">
            <?php if ($from_perform_repair): ?>
                <!-- Hide navigation buttons when coming from perform_repair.php -->
                <!-- Navigation removed as requested -->
            <?php else: ?>
                <!-- Show regular admin navigation -->
                <a href="work_order_edit.php?id=<?php echo $work_order_id; ?>" class="btn btn-light text-dark btn-sm">
                    <i class="bi bi-pencil-square me-1"></i>Edit
                </a>
                <a href="work_orders.php" class="btn btn-outline-light btn-sm">
                    <i class="bi bi-arrow-left me-1"></i>Back
                </a>
            <?php endif; ?>
            </div>
        </div>

        <!-- Full-width Progress Bar Section -->
        <div class="hero-progress-section">
            <div class="d-flex align-items-center gap-3">
                <i class="bi bi-clipboard2-check hero-icon" style="opacity: 0;"></i>
                <div style="width: 100%;">
            <div class="d-flex justify-content-between small mb-1">
                <span><?php echo $completedRepairs; ?>/<?php echo $totalRepairs; ?> Repairs Completed</span>
                <span><?php echo $progressPct; ?>%</span>
            </div>
                    <div class="progress">
                <div class="progress-bar bg-success" role="progressbar" style="width: <?php echo $progressPct; ?>%" aria-valuenow="<?php echo $progressPct; ?>" aria-valuemin="0" aria-valuemax="100"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>



    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <?php
            echo $_SESSION['success_message'];
            unset($_SESSION['success_message']);
            ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                                </div>
                                    <?php endif; ?>

    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                        <?php
            echo $_SESSION['error_message'];
            unset($_SESSION['error_message']);
                                        ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                                </div>
    <?php endif; ?>

    <!-- Horizontal Tabs Navigation -->
    <div class="card mb-4">
        <div class="card-body p-0">
            <ul class="nav nav-tabs nav-fill" id="workOrderTabs" role="tablist">
                <!-- 1. Overview -->
                <li class="nav-item" role="presentation">
                    <button class="nav-link active d-flex align-items-center justify-content-center" id="overview-tab" data-bs-toggle="tab" data-bs-target="#overview" type="button" role="tab" aria-controls="overview" aria-selected="true">
                        <i class="bi bi-speedometer2 me-2"></i> <span>Overview</span>
                    </button>
                </li>
                <!-- 2. Defects & Repair Items -->
                <li class="nav-item" role="presentation">
                    <button class="nav-link d-flex align-items-center justify-content-center" id="defects-repair-tab" data-bs-toggle="tab" data-bs-target="#defects-repair" type="button" role="tab" aria-controls="defects-repair" aria-selected="false">
                        <i class="bi bi-tools me-2"></i> <span>Defects & Repair Items</span>
                    </button>
                </li>
                <!-- 3. Mechanic Assignment -->
                <li class="nav-item" role="presentation">
                    <button class="nav-link d-flex align-items-center justify-content-center" id="mechanic-assignment-tab" data-bs-toggle="tab" data-bs-target="#mechanic-assignment" type="button" role="tab" aria-controls="mechanic-assignment" aria-selected="false">
                        <i class="bi bi-person-check me-2"></i> <span>Mechanic Assignment</span>
                    </button>
                </li>
                <!-- 4. Perform Repair -->
                <li class="nav-item" role="presentation">
                    <button class="nav-link d-flex align-items-center justify-content-center" id="perform-repair-tab" data-bs-toggle="tab" data-bs-target="#perform-repair" type="button" role="tab" aria-controls="perform-repair" aria-selected="false">
                        <i class="bi bi-hammer me-2"></i> <span>Repair Status</span>
                    </button>
                </li>
                <!-- 5. Parts & Inventory -->
                <li class="nav-item" role="presentation">
                    <button class="nav-link d-flex align-items-center justify-content-center" id="parts-tab" data-bs-toggle="tab" data-bs-target="#parts" type="button" role="tab" aria-controls="parts" aria-selected="false">
                        <i class="bi bi-box-seam me-2"></i> <span>Parts & Inventory</span>
                    </button>
                </li>
                <!-- 6. Mechanic Notes -->
                <li class="nav-item" role="presentation">
                    <button class="nav-link d-flex align-items-center justify-content-center" id="mechanic-notes-tab" data-bs-toggle="tab" data-bs-target="#mechanic-notes" type="button" role="tab" aria-controls="mechanic-notes" aria-selected="false">
                        <i class="bi bi-journal-text me-2"></i> <span>Mechanic Notes</span>
                    </button>
                </li>
                <!-- 7. Service History -->
                <li class="nav-item" role="presentation">
                    <button class="nav-link d-flex align-items-center justify-content-center" id="service-history-tab" data-bs-toggle="tab" data-bs-target="#service-history" type="button" role="tab" aria-controls="service-history" aria-selected="false">
                        <i class="bi bi-clock-history me-2"></i> <span>Service History</span>
                    </button>
                </li>
                <?php if (!$from_perform_repair): ?>
                <!-- 8. Authorise -->
                <li class="nav-item" role="presentation">
                    <button class="nav-link d-flex align-items-center justify-content-center" id="authorise-tab" data-bs-toggle="tab" data-bs-target="#authorise" type="button" role="tab" aria-controls="authorise" aria-selected="false">
                        <i class="bi bi-shield-check me-2"></i> <span>Authorise</span>
                    </button>
                </li>
                <?php endif; ?>
                <?php if (!$from_perform_repair): ?>
                <!-- 9. Invoice -->
                <li class="nav-item" role="presentation">
                    <button class="nav-link d-flex align-items-center justify-content-center" id="invoice-tab" data-bs-toggle="tab" data-bs-target="#invoice" type="button" role="tab" aria-controls="invoice" aria-selected="false">
                        <i class="bi bi-receipt me-2"></i> <span>Invoice</span>
                    </button>
                </li>
                <?php endif; ?>
            </ul>
        </div>
    </div>

    <!-- Full Width Content Area -->
    <div class="container-fluid">

            <div class="tab-content" id="workOrderTabsContent">
                <!-- Overview Tab -->
                <div class="tab-pane fade show active" id="overview" role="tabpanel" aria-labelledby="overview-tab">
                    <div class="fade-in">
                    <!-- Order Details Section -->
                        <div class="card mb-4">
                            <div class="card-header">
                                <div class="d-flex justify-content-between align-items-center">
                                    <h6><i class="bi bi-clipboard-data me-2"></i>Order Details</h6>
                                    <?php if (!$from_perform_repair): ?>
                                    <button type="button" class="btn btn-primary btn-sm" onclick="openWorkOrderModal('work_order_edit.php?id=<?php echo $work_order_id; ?>', 'Repair Information')">
                                        <i class="bi bi-pencil me-1"></i>Manage Repair Info
                                    </button>
                                    <?php endif; ?>
                                </div>
                        </div>
                        <div class="card-body">
                                <div class="row g-4">
                                <div class="col-md-6">
                                        <div class="info-card">
                                            <h6><i class="bi bi-calendar3 me-2"></i>Basic Information</h6>
                                            <div class="row g-3">
                                                <div class="col-12">
                                                    <label class="form-label">Date Created</label>
                                                    <div class="form-control-plaintext">
                                                        <i class="bi bi-calendar-event me-1"></i>
                                                        <?php echo date('F d, Y', strtotime($work_order['created_at'])); ?>
                                    </div>
                                    </div>
                                                <div class="col-12">
                                                    <label class="form-label">Customer <span class="text-danger">*</span></label>
                                                    <div class="form-control-plaintext">
                                                        <i class="bi bi-person me-1"></i>
                                                        <?php echo htmlspecialchars($work_order['customer_name']); ?>
                                                    </div>
                                                </div>
                                                <div class="col-12">
                                                    <label class="form-label">Unit Number <span class="text-danger">*</span></label>
                                                    <div class="form-control-plaintext">
                                                        <i class="bi bi-truck me-1"></i>
                                                        <?php echo htmlspecialchars($work_order['unit_number']); ?>
                                                    </div>
                                                </div>
                                            </div>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                        <div class="info-card">
                                            <h6><i class="bi bi-info-circle me-2"></i>Additional Details</h6>
                                            <div class="row g-3">
                                                <div class="col-12">
                                                    <label class="form-label">Current KMS <span class="text-danger">*</span></label>
                                                    <div class="form-control-plaintext">
                                                        <i class="bi bi-speedometer2 me-1"></i>
                                                        <?php echo number_format($work_order['current_kms'] ?? 0); ?> km
                                    </div>
                                    </div>
                                                <div class="col-12">
                                                    <label class="form-label">Customer RO #</label>
                                                    <div class="form-control-plaintext">
                                                        <i class="bi bi-file-text me-1"></i>
                                                        <?php echo htmlspecialchars($work_order['customer_ro_number'] ?? 'Not specified'); ?>
                                    </div>
                                </div>
                                                <div class="col-12">
                                                    <label class="form-label">Requested By <span class="text-danger">*</span></label>
                                                    <div class="form-control-plaintext">
                                                        <i class="bi bi-person-check me-1"></i>
                                                        <?php echo htmlspecialchars($work_order['requested_by'] ?? 'Not specified'); ?>
                            </div>
                        </div>
                    </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- Reported Defects Tab -->
                <div class="tab-pane fade" id="defects-repair" role="tabpanel" aria-labelledby="defects-repair-tab">
                    <div class="slide-in">
                        <div class="card mb-4">
                            <div class="card-header">
                    <div class="d-flex justify-content-between align-items-center">
                                    <h6><i class="bi bi-exclamation-triangle me-2"></i>Defects & Repair Items List</h6>
                        <?php if (!$from_perform_repair): ?>
                        <button type="button" class="btn btn-primary btn-sm" onclick="openWorkOrderModal('work_order_edit.php?id=<?php echo $work_order_id; ?>&tab=repair-items', 'Repair Items')">
                            <i class="bi bi-pencil me-1"></i>Manage Repair Items
                        </button>
                        <?php endif; ?>
                    </div>
                </div>
            <div class="card-body">
                    <?php if (empty($defects)): ?>
                        <div class="empty-state">
                            <i class="bi bi-exclamation-triangle"></i>
                            <p>No defects reported.</p>
                        </div>
                    <?php else: ?>
                    <div class="table-responsive">
                            <table class="table table-hover">
                            <thead>
                                <tr>
                                                    <th scope="col">#</th>
                                                    <th scope="col">Defect</th>
                                                    <th scope="col">Description</th>
                                                    <th scope="col">Related Repairs</th>
                                                    <th scope="col">Created Date</th>
                                                    <th scope="col">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                    <?php foreach ($defects as $index => $defect): ?>
                                        <tr>
                                                        <td class="fw-bold text-primary"><?php echo $index + 1; ?></td>
                                                        <td>
                                                            <?php echo htmlspecialchars($defect['name']); ?>
                                                        </td>
                                                        <td>
                                                            <span class="text-muted"><?php echo htmlspecialchars($defect['description']); ?></span>
                                                        </td>
                                                        <td>
                                                            <?php if (!empty($defect['repair_items'])): ?>
                                                                <span class="badge bg-light text-dark"><?php echo htmlspecialchars($defect['repair_items']); ?></span>
                                                            <?php else: ?>
                                                                <span class="text-muted fst-italic">Not Assigned</span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td>
                                                            <small class="text-muted">
                                                                <i class="bi bi-calendar3 me-1"></i>
                                                                <?php echo htmlspecialchars($defect['created_date'] ?? 'N/A'); ?>
                                                            </small>
                                                        </td>
                                            <td>
                                                <?php if ($work_order['status'] === 'Cancelled'): ?>
                                                    <span class="badge bg-danger">Cancelled</span>
                                                <?php else: ?>
                                                    <span class="badge <?php
                                                    echo match($defect['status']) {
                                                                    'Open' => 'bg-success',
                                                                    'Scheduled' => 'bg-info text-dark',
                                                                    'In Progress' => 'bg-warning text-dark',
                                                                    'Completed' => 'bg-success',
                                                                    'Invoiced' => 'bg-secondary',
                                                                    'Cancelled' => 'bg-danger',
                                                                    default => 'bg-secondary'
                                                    };
                                                ?>">
                                                    <?php echo htmlspecialchars($defect['status']); ?>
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
                <!-- Mechanic Assignment Tab -->
                <div class="tab-pane fade" id="mechanic-assignment" role="tabpanel" aria-labelledby="mechanic-assignment-tab">
                    <div class="slide-in">
                        <div class="card mb-4">
                            <div class="card-header">
                            <div class="d-flex justify-content-between align-items-center">
                                    <h6><i class="bi bi-person-check me-2"></i>Mechanic Assignment & Scheduling</h6>
                                <?php if (!$from_perform_repair): ?>
                                <button type="button" class="btn btn-primary btn-sm" onclick="openWorkOrderModal('work_order_edit.php?id=<?php echo $work_order_id; ?>&tab=mechanic-assignment', 'Mechanic Assignment')">
                                    <i class="bi bi-pencil me-1"></i>Manage Mechanic Assignment
                                </button>
                                <?php endif; ?>
                            </div>
                        </div>
                <div class="card-body">
                    <?php if (empty($repair_items)): ?>
                            <div class="empty-state">
                                    <i class="bi bi-tools"></i>
                                    <p>No repair items assigned yet.</p>
                        </div>
                    <?php else: ?>
                        <div class="accordion" id="repairItemsAccordion">
                            <?php foreach ($repair_items as $index => $item): ?>
                                            <div class="accordion-item">
                                    <h2 class="accordion-header">
                                                    <button class="accordion-button <?php echo $index === 0 ? '' : 'collapsed'; ?>"
                                                type="button"
                                                data-bs-toggle="collapse"
                                                            data-bs-target="#repair<?php echo $index; ?>">
                                            <div class="d-flex w-100 justify-content-between align-items-center">
                                                            <div class="d-flex align-items-center">
                                                                <span class="badge bg-primary me-3"><?php echo $index + 1; ?></span>
                                                                <div>
                                                                    <?php if ($item['defect_name']): ?>
                                                                        <strong class="text-dark">
                                                                            <?php echo htmlspecialchars($item['defect_name']); ?>
                                                                            <?php if ($item['defect_description']): ?>
                                                                                <span class="text-muted">(<?php echo htmlspecialchars($item['defect_description']); ?>)</span>
                                                                            <?php endif; ?>
                                                                        </strong>
                                                                        <br>
                                                                        <small class="text-secondary">
                                                                            <i class="bi bi-tools me-1"></i>
                                                                            <strong>Repair Item:</strong> <?php echo htmlspecialchars($item['repair_name']); ?>
                                                                        </small>
                                                                    <?php else: ?>
                                                                        <strong class="text-primary"><?php echo htmlspecialchars($item['repair_name']); ?></strong>
                                                                    <?php endif; ?>
                                                                    <br>
                                                                    <small class="text-muted">
                                                                        <i class="bi bi-clock me-1"></i>
                                                                        <?php echo htmlspecialchars($item['estimated_hours']); ?> hrs estimated
                                                                    </small>
                                                                </div>
                                                            </div>
                                                            <div class="text-end">
                                                <?php if ($work_order['status'] === 'Cancelled'): ?>
                                                        <span class="badge bg-danger">Cancelled</span>
                                                <?php else: ?>
                                                        <span class="badge <?php
                                                        echo match($item['assignment_status']) {
                                                                        'Open' => 'bg-success',
                                                                        'Scheduled' => 'bg-info text-dark',
                                                                        'In Progress' => 'bg-warning text-dark',
                                                                        'Completed' => 'bg-success',
                                                                        'Invoiced' => 'bg-secondary',
                                                                        'Cancelled' => 'bg-danger',
                                                                        default => 'bg-secondary'
                                                        };
                                                        ?>">
                                                        <?php echo htmlspecialchars($item['assignment_status'] ?? 'Not Started'); ?>
                                                    </span>
                                                <?php endif; ?>
                                                            </div>
                                            </div>
                                        </button>
                                    </h2>
                                    <div id="repair<?php echo $index; ?>" class="accordion-collapse collapse <?php echo $index === 0 ? 'show' : ''; ?>">
                                                    <div class="accordion-body">
                                                        <div class="row g-4">
                                                                <!-- Short Description & Full Work Description -->
                                                                <div class="col-md-6">
                                                                <div class="info-card">
                                                                    <h6><i class="bi bi-file-text me-2"></i>Short Description</h6>
                                                                        <p class="mb-0"><?php echo htmlspecialchars($item['description']); ?></p>
                                                    </div>
                                                    
                                                                <div class="info-card">
                                                                    <h6><i class="bi bi-file-text me-2"></i>Full Work Description</h6>
                                                                        <p class="mb-0"><?php echo nl2br(htmlspecialchars($item['work_description'])); ?></p>
                                                    </div>

                                                                <div class="info-card">
                                                                    <h6><i class="bi bi-box-seam me-2"></i>Required Parts</h6>
                                                                        <p class="mb-0"><?php echo htmlspecialchars($item['required_parts']); ?></p>
                                                            </div>

                                                                <div class="info-card">
                                                                    <h6><i class="bi bi-clock me-2"></i>Hours</h6>
                                                                        <div class="info-row">
                                                                            <span class="info-label">Estimated:</span>
                                                                            <span class="info-value"><?php echo htmlspecialchars($item['estimated_hours']); ?> hrs</span>
                                                                        </div>
                                                                    <?php if ($item['assignment_status'] === 'Completed'): ?>
                                                                        <div class="info-row">
                                                                            <span class="info-label">Actual:</span>
                                                                            <span class="info-value"><?php echo number_format($item['actual_hours'], 2); ?> hrs</span>
                                                                        </div>
                                                                    <?php endif; ?>
                                                                </div>
                                                            </div>

                                                                <!-- Assignment & Schedule -->
                                                <div class="col-md-6">
                                                                <div class="info-card">
                                                                    <h6><i class="bi bi-person me-2"></i>Assignment</h6>
                                                                        <div class="info-row">
                                                                            <span class="info-label">Mechanic:</span>
                                                                            <span class="info-value"><?php echo htmlspecialchars($item['mechanic_name'] ?? 'Not Assigned'); ?></span>
                                                                    </div>
                                                                        <div class="info-row">
                                                                            <span class="info-label">Bay:</span>
                                                                            <span class="info-value"><?php echo htmlspecialchars($item['bay_number'] ?? 'Not Assigned'); ?></span>
                                                                    </div>
                                                            </div>

                                                                <div class="info-card">
                                                                    <h6><i class="bi bi-calendar-event me-2"></i>Schedule</h6>
                                                            <?php if ($item['scheduled_start']): ?>
                                                                            <div class="info-row">
                                                                                <span class="info-label">Start:</span>
                                                                                <span class="info-value"><?php echo date('M d, g:i A', strtotime($item['scheduled_start'])); ?></span>
                                                            </div>
                                                            <?php if ($item['scheduled_end']): ?>
                                                                            <div class="info-row">
                                                                                <span class="info-label">End:</span>
                                                                                <span class="info-value"><?php echo date('M d, g:i A', strtotime($item['scheduled_end'])); ?></span>
                                                            </div>
                                                            <?php endif; ?>
                                                                        <?php else: ?>
                                                                            <p class="text-muted mb-0">Not Scheduled</p>
                                                            <?php endif; ?>
                                                            </div>

                                                                <div class="info-card">
                                                                    <h6><i class="bi bi-stopwatch me-2"></i>Actual Times</h6>
                                                                    <?php if ($item['actual_start_datetime']): ?>
                                                                            <div class="info-row">
                                                                                <span class="info-label">Start:</span>
                                                                                <span class="info-value"><?php echo date('M d, g:i A', strtotime($item['actual_start_datetime'])); ?></span>
                                                                    </div>
                                                                            <div class="info-row">
                                                                                <span class="info-label">End:</span>
                                                                                <span class="info-value">
                                                                            <?php if ($item['actual_end_datetime']): ?>
                                                                                <?php echo date('M d, g:i A', strtotime($item['actual_end_datetime'])); ?>
                                                                            <?php else: ?>
                                                                                        <span class="badge bg-warning text-dark">In progress</span>
                                                                            <?php endif; ?>
                                                                                </span>
                                                                    </div>
                                                                    <?php else: ?>
                                                                            <p class="text-muted mb-0">Not started</p>
                                                                    <?php endif; ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                            </div>
                </div>
            </div>
                </div>

                <!-- Perform Repair Tab Pane -->
                <div class="tab-pane fade" id="perform-repair" role="tabpanel" aria-labelledby="perform-repair-tab">
                    <div class="slide-in">
                        <div class="card mb-4">
                            <div class="card-header">
                            <div class="d-flex justify-content-between align-items-center perform-repair-header">
                                    <h6 class="text-dark"><i class="bi bi-hammer me-2"></i>Repair Progress & Work Management</h6>
                                    <button type="button" class="btn btn-primary btn-sm" onclick="refreshRepairData()">
                                        <i class="bi bi-arrow-clockwise me-1"></i>Refresh
                                    </button>
                            </div>
                        </div>
                        <div class="card-body">
                            <?php
                            // Fetch repair assignments for this specific work order
                            $repair_assignments_stmt = $conn->prepare("
                                SELECT
                                    wo.work_order_id,
                                    wo.work_order_number,
                                    wo.status as wo_status,
                                    COALESCE(wo.priority, 'Medium') as priority,
                                    wo.created_at,
                                    wo.updated_at,
                                    c.name as customer_name,
                                    v.year, v.make, v.model, v.unit_number,
                                    ri.name as repair_name,
                                    ri.estimated_hours,
                                    d.name as defect_name,
                                    d.description as defect_description,
                                    ma.start_datetime,
                                    ma.end_datetime,
                                    ma.actual_start_datetime,
                                    ma.actual_end_datetime,
                                    ma.status as assignment_status,
                                    ma.assignment_id,
                                    COALESCE(ma.notes, '') as notes,
                                    ma.updated_at as last_updated,
                                    rb.bay_number,
                                    COALESCE(m.name, 'Not Assigned') as mechanic_name,
                                    m.mechanic_id,
                                    CASE
                                        WHEN ma.actual_start_datetime IS NOT NULL AND ma.actual_end_datetime IS NOT NULL THEN
                                            TIMESTAMPDIFF(MINUTE, ma.actual_start_datetime, ma.actual_end_datetime) / 60.0
                                        WHEN ma.actual_start_datetime IS NOT NULL AND ma.status = 'In Progress' THEN
                                            TIMESTAMPDIFF(MINUTE, ma.actual_start_datetime, NOW()) / 60.0
                                        ELSE 0
                                    END as actual_hours,
                                    CASE
                                        WHEN ma.status = 'Completed' THEN 100
                                        WHEN ma.status = 'In Progress' AND ma.actual_start_datetime IS NOT NULL AND ri.estimated_hours > 0 THEN
                                            LEAST(100, GREATEST(10,
                                                (TIMESTAMPDIFF(MINUTE, ma.actual_start_datetime, NOW()) / 60.0 / ri.estimated_hours) * 100
                                            ))
                                        ELSE 0
                                    END as progress_percentage
                                FROM work_order_repair_items wori
                                JOIN work_orders wo ON wori.work_order_id = wo.work_order_id
                                JOIN repair_items ri ON wori.repair_item_id = ri.repair_item_id
                                JOIN customers c ON wo.customer_id = c.customer_id
                                JOIN vehicles v ON wo.vehicle_id = v.vehicle_id
                                LEFT JOIN defects d ON wori.defect_id = d.defect_id
                                LEFT JOIN mechanic_assignments ma ON wori.work_order_repair_item_id = ma.work_order_repair_item_id
                                LEFT JOIN mechanics m ON ma.mechanic_id = m.mechanic_id
                                LEFT JOIN repair_bays rb ON ma.bay_id = rb.bay_id
                                WHERE wo.work_order_id = ?
                                ORDER BY
                                    CASE
                                        WHEN ma.status = 'Scheduled' AND ma.start_datetime > NOW() THEN 1
                                        WHEN ma.status = 'In Progress' THEN 2
                                        WHEN ma.status = 'Scheduled' AND ma.start_datetime <= NOW() THEN 3
                                        WHEN ma.status = 'Completed' THEN 4
                                        ELSE 5
                                    END,
                                    ABS(TIMESTAMPDIFF(MINUTE, NOW(), ma.start_datetime)),
                                    ma.start_datetime ASC
                            ");
                            $repair_assignments_stmt->execute([$work_order_id]);
                            $repair_assignments = $repair_assignments_stmt->fetchAll(PDO::FETCH_ASSOC);
                            ?>

                            <?php if (empty($repair_assignments)): ?>
                                                        <div class="empty-state">
                                <i class="bi bi-tools"></i>
                                <p>No repair items found for this work order.</p>
                    </div>
                            <?php else: ?>
                                <!-- Repairs Table -->
                                <div class="table-responsive">
                                    <table class="table table-hover align-middle perform-repair-table">
                                            <thead>
                                            <tr>
                                                <th>Defect</th>
                                                <th>Defect Description</th>
                                                <th>Repair Type</th>
                                                <th>Mechanic</th>
                                                <th>Bay</th>
                                                <th>Status</th>
                                                <th>Progress</th>
                                                <th>Scheduled Time</th>
                                                <th>Actual Time</th>
                                                <th>Est./Act. Hours</th>
                                                <th>Last Updated</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($repair_assignments as $assignment): ?>
                                                <tr>
                                                    <td>
                                                        <?php if ($assignment['defect_name']): ?>
                                                            <div class="d-flex align-items-center">
                                                                <i class="bi bi-exclamation-triangle text-warning me-2"></i>
                                                                <div>
                                                                    <div class="defect-name fw-bold"><?php echo htmlspecialchars($assignment['defect_name']); ?></div>
                                                                </div>
                                                            </div>
                                                        <?php else: ?>
                                                            <span class="text-muted fst-italic">No Defect</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <?php if ($assignment['defect_description']): ?>
                                                            <div class="defect-description text-muted">
                                                                <?php echo htmlspecialchars($assignment['defect_description']); ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <span class="text-muted fst-italic">No Description</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                            <div class="d-flex align-items-center">
                                                                <i class="bi bi-wrench text-primary me-2"></i>
                                                                <div>
                                                        <div class="repair-name"><?php echo htmlspecialchars($assignment['repair_name']); ?></div>
                                                                </div>
                                                            </div>
                                                    </td>
                                                        <td>
                                                            <div class="d-flex align-items-center">
                                                                <i class="bi bi-person text-info me-2"></i>
                                                                <span class="mechanic-name"><?php echo htmlspecialchars($assignment['mechanic_name']); ?></span>
                                                            </div>
                                                        </td>
                                                    <td>
                                                        <?php if ($assignment['bay_number']): ?>
                                                                <span class="badge bg-light text-dark bay-badge">
                                                                    <i class="bi bi-gear me-1"></i>
                                                            Bay <?php echo htmlspecialchars($assignment['bay_number']); ?>
                                                                </span>
                                                        <?php else: ?>
                                                                <span class="text-muted fst-italic">Not Assigned</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <?php
                                                        $status = $assignment['assignment_status'] ?? 'Not Assigned';
                                                        if ($status === 'Scheduled') $status = 'Pending';
                                                        ?>
                                                        <?php if ($status === 'Pending'): ?>
                                                                <span class="badge bg-warning text-dark status-badge-perform">
                                                                    <i class="bi bi-clock me-1"></i>Pending
                                                                </span>
                                                        <?php elseif ($status === 'In Progress'): ?>
                                                                <span class="badge bg-primary status-badge-perform">
                                                                    <i class="bi bi-play-circle me-1"></i>In Progress
                                                                </span>
                                                        <?php elseif ($status === 'Completed'): ?>
                                                                <span class="badge bg-success status-badge-perform">
                                                                    <i class="bi bi-check-circle me-1"></i>Completed
                                                                </span>
                                                        <?php else: ?>
                                                                <span class="badge bg-secondary status-badge-perform">
                                                                    <i class="bi bi-dash-circle me-1"></i>Not Assigned
                                                                </span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                                                 <div class="progress assignment-progress">
                                                            <div class="progress-bar <?php echo $assignment['progress_percentage'] >= 100 ? 'bg-success' : 'bg-primary'; ?>"
                                                                 role="progressbar"
                                                                 style="width: <?php echo $assignment['progress_percentage']; ?>%"
                                                                 aria-valuenow="<?php echo $assignment['progress_percentage']; ?>"
                                                                 aria-valuemin="0"
                                                                 aria-valuemax="100">
                                <span class="progress-percentage"><?php echo round($assignment['progress_percentage']); ?>%</span>
                </div>
                            </div>
                                                    </td>
                                                    <td>
                                                        <?php if ($assignment['start_datetime']): ?>
                                                                <div class="time-primary"><?php echo date('g:i A', strtotime($assignment['start_datetime'])); ?></div>
                                                            <div class="time-secondary"><?php echo date('M d, Y', strtotime($assignment['start_datetime'])); ?></div>
                                                            <?php if ($assignment['end_datetime']): ?>
                                                                <div class="time-secondary">to <?php echo date('g:i A', strtotime($assignment['end_datetime'])); ?></div>
                                                            <?php endif; ?>
                                                        <?php else: ?>
                                                            <div class="text-muted fst-italic">Not scheduled</div>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <?php if ($assignment['actual_start_datetime']): ?>
                                                                <div class="time-primary"><?php echo date('g:i A', strtotime($assignment['actual_start_datetime'])); ?></div>
                                                            <div class="time-secondary"><?php echo date('M d, Y', strtotime($assignment['actual_start_datetime'])); ?></div>
                                                            <?php if ($assignment['actual_end_datetime']): ?>
                                                                <div class="time-secondary">to <?php echo date('g:i A', strtotime($assignment['actual_end_datetime'])); ?></div>
                                                            <?php else: ?>
                                                                <div class="time-secondary fst-italic">In progress</div>
                                                            <?php endif; ?>
                                                        <?php else: ?>
                                                            <div class="text-muted fst-italic">Not started</div>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                            <div class="time-primary"><?php echo htmlspecialchars($assignment['estimated_hours']); ?> hrs est.</div>
                                                        <div class="time-secondary"><?php echo round($assignment['actual_hours'], 2); ?> hrs actual</div>
                                                    </td>
                                                    <td>
                                                        <?php if ($assignment['last_updated']): ?>
                                                                <div class="time-primary"><?php echo date('g:i A', strtotime($assignment['last_updated'])); ?></div>
                                                            <div class="time-secondary"><?php echo date('M d, Y', strtotime($assignment['last_updated'])); ?></div>
                                                        <?php else: ?>
                                                            <div class="text-muted fst-italic">Never</div>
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
                <!-- Parts Used Tab -->
                <div class="tab-pane fade" id="parts" role="tabpanel" aria-labelledby="parts-tab">
                    <div class="slide-in">
                        <div class="card mb-4">
                            <div class="card-header">
                            <div class="d-flex justify-content-between align-items-center">
                                    <h6><i class="bi bi-box-seam me-2"></i>Parts Management & Approval</h6>
                            </div>
                        </div>
                <div class="card-body">
                    <?php if (empty($parts_used)): ?>
                                    <div class="empty-state">
                                        <i class="bi bi-box-seam"></i>
                                        <p>No parts data available.</p>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Part Name/Number</th>
                                        <th>Description</th>
                                        <th>Repair Item</th>
                                        <th class="text-end">Quantity</th>
                                        <th class="text-end">Unit Price</th>
                                        <th class="text-end">Total</th>
                                                    <th class="text-center">Status</th>
                                        <th class="text-center">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($parts_used as $part): ?>
                                    <tr>
                                                        <td>
                                                            <div class="d-flex align-items-center">
                                                                <i class="bi bi-box text-primary me-2"></i>
                                                                <strong><?php echo htmlspecialchars($part['part_name_number']); ?></strong>
                                                            </div>
                                                        </td>
                                                        <td>
                                                            <span class="text-muted"><?php echo htmlspecialchars($part['description']); ?></span>
                                                        </td>
                                        <td>
                                            <?php if ($part['repair_name']): ?>
                                                                <span class="badge bg-light text-dark"><?php echo htmlspecialchars($part['repair_name']); ?></span>
                                            <?php else: ?>
                                                                <span class="text-muted fst-italic">General</span>
                                            <?php endif; ?>
                                        </td>
                                                        <td class="text-end">
                                                            <span class="fw-bold"><?php echo number_format($part['quantity']); ?></span>
                                                        </td>
                                                        <td class="text-end">
                                                            <span class="fw-bold">$<?php echo number_format($part['unit_price'], 2); ?></span>
                                                        </td>
                                                        <td class="text-end">
                                                            <span class="fw-bold text-primary">$<?php echo number_format($part['total_price'], 2); ?></span>
                                                        </td>
                                                        <td class="text-center">
                                                <?php
                                                $statusClass = match($part['status']) {
                                                    'Accepted' => 'bg-success',
                                                    'Approved' => 'bg-success',
                                                    'Pending Approval' => 'bg-warning text-dark',
                                                    'Rejected' => 'bg-danger',
                                                    'Not Required' => 'bg-secondary',
                                                    default => 'bg-secondary'
                                                };
                                                ?>
                                                <span class="badge <?php echo $statusClass; ?>">
                                                                <i class="bi bi-<?php
                                                                    echo match($part['status']) {
                                                                        'Accepted', 'Approved' => 'check-circle',
                                                                        'Pending Approval' => 'clock',
                                                                        'Rejected' => 'x-circle',
                                                                        default => 'dash-circle'
                                                                    };
                                                                ?> me-1"></i>
                                                    <?php echo htmlspecialchars($part['status']); ?>
                                                </span>
                                            </td>
                                            <td class="text-center">
                                                <?php if ($part['status'] === 'Pending Approval'): ?>
                                                    <div class="btn-group btn-group-sm">
                                                        <button type="button" 
                                                                class="btn btn-success" 
                                                                onclick="approvePart(<?php echo $part['work_order_parts_used_id']; ?>)"
                                                                title="Approve Part Request">
                                                            <i class="bi bi-check-lg"></i>
                                                        </button>
                                                        <button type="button" 
                                                                class="btn btn-danger" 
                                                                onclick="rejectPart(<?php echo $part['work_order_parts_used_id']; ?>)"
                                                                title="Reject Part Request">
                                                            <i class="bi bi-x-lg"></i>
                                                        </button>
                                                    </div>
                                                <?php else: ?>
                                                    <span class="text-muted">-</span>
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
                <!-- Mechanic Notes Tab -->
                <div class="tab-pane fade" id="mechanic-notes" role="tabpanel" aria-labelledby="mechanic-notes-tab">
                    <div class="slide-in">
                        <div class="card mb-4">
                            <div class="card-header">
                                <h6><i class="bi bi-journal-text me-2"></i>Mechanic Notes & Documentation</h6>
                        </div>
                <div class="card-body">
                    <?php
                    $has_notes = false;
                                $notes_count = 0;

                    // Sort repair items by updated_at timestamp in descending order (newest first)
                    usort($repair_items, function($a, $b) {
                        $timeA = strtotime($a['updated_at'] ?? '1970-01-01 00:00:00');
                        $timeB = strtotime($b['updated_at'] ?? '1970-01-01 00:00:00');
                        return $timeB - $timeA; // Descending order (newest first)
                    });

                    foreach ($repair_items as $item) {
                        if (!empty($item['mechanic_notes'])):
                            $has_notes = true;
                                        $notes_count++;
                                ?>
                                    <div class="info-card mb-4">
                                        <div class="d-flex justify-content-between align-items-start mb-3">
                                            <h6 class="text-primary mb-0">
                                                <i class="bi bi-wrench me-2"></i>
                                                <?php echo htmlspecialchars($item['repair_name']); ?>
                                            </h6>
                                    <?php if ($item['mechanic_name']): ?>
                                                <span class="badge bg-info text-dark">
                                                    <i class="bi bi-person me-1"></i>
                                                    <?php echo htmlspecialchars($item['mechanic_name']); ?>
                                                </span>
                                    <?php endif; ?>
                                        </div>
                                        <div class="ps-3 border-start border-3 border-primary">
                                            <div class="py-2">
                                <?php
                                // Parse and reorder notes by timestamp (newest first)
                                $notes_text = $item['mechanic_notes'];
                                $lines = explode("\n", $notes_text);
                                $note_blocks = [];
                                $current_block = '';

                                foreach ($lines as $line) {
                                    if (preg_match('/\((\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\)/', $line)) {
                                        if ($current_block) {
                                            $note_blocks[] = $current_block;
                                        }
                                        $current_block = $line;
                                    } else {
                                        $current_block .= "\n" . $line;
                                    }
                                }
                                if ($current_block) {
                                    $note_blocks[] = $current_block;
                                }

                                // Sort by timestamp (newest first)
                                usort($note_blocks, function($a, $b) {
                                    preg_match('/\((\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\)/', $a, $matchesA);
                                    preg_match('/\((\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\)/', $b, $matchesB);
                                    $timeA = strtotime($matchesA[1] ?? '1970-01-01 00:00:00');
                                    $timeB = strtotime($matchesB[1] ?? '1970-01-01 00:00:00');
                                    return $timeB - $timeA; // Descending order (newest first)
                                });

                                echo nl2br(htmlspecialchars(implode("\n", $note_blocks)));
                                ?>
                                            </div>
                                            <?php if ($item['actual_hours']): ?>
                                                <div class="mt-3 pt-2 border-top">
                                                    <small class="text-muted">
                                                        <i class="bi bi-clock me-1"></i>
                                                        Actual hours: <?php echo number_format($item['actual_hours'], 2); ?> hrs
                                                    </small>
                                                </div>
                                            <?php endif; ?>
                            </div>
                        </div>
                    <?php
                        endif;
                    }
                    if (!$has_notes):
                    ?>
                        <div class="empty-state">
                            <i class="bi bi-journal-text"></i>
                            <p>No mechanic notes available.</p>
                        </div>
                    <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- Service History Tab -->
                <div class="tab-pane fade" id="service-history" role="tabpanel" aria-labelledby="service-history-tab">
                    <div class="slide-in">
                        <div class="card mb-4">
                            <div class="card-header">
                                <h6><i class="bi bi-clock-history me-2"></i>Vehicle Service History</h6>
                        </div>
                            <div class="card-body">
                            <?php
                            // Fetch recent work orders for this vehicle (last 10)
                            $history_stmt = $conn->prepare("
                                SELECT
                                    wo.work_order_id,
                                    wo.work_order_number,
                                    wo.status,
                                    wo.created_at,
                                    wo.current_kms,
                                    COUNT(DISTINCT wori.work_order_repair_item_id) as repair_count,
                                    COUNT(DISTINCT wopu.work_order_parts_used_id) as parts_count,
                                    COALESCE(SUM(wopu.total_price), 0) as total_parts_cost
                                FROM work_orders wo
                                LEFT JOIN work_order_repair_items wori ON wo.work_order_id = wori.work_order_id
                                LEFT JOIN work_order_parts_used wopu ON wo.work_order_id = wopu.work_order_id
                                WHERE wo.vehicle_id = ?
                                AND wo.status != 'Cancelled'
                                GROUP BY wo.work_order_id
                                ORDER BY wo.created_at DESC
                                LIMIT 10
                            ");
                            $history_stmt->execute([$work_order['vehicle_id']]);
                            $service_history = $history_stmt->fetchAll(PDO::FETCH_ASSOC);
                            ?>

                            <?php if (empty($service_history)): ?>
                                <div class="empty-state">
                                    <i class="bi bi-clock-history"></i>
                                    <p>No previous service history found.</p>
                                </div>
                            <?php else: ?>
                                    <div class="list-group">
                                    <?php foreach ($service_history as $history): ?>
                                        <a href="work_order_view.php?id=<?php echo $history['work_order_id']; ?>"
                                           class="list-group-item list-group-item-action"
                                           target="_blank">
                                                <div class="d-flex justify-content-between align-items-start">
                                                    <div class="flex-grow-1">
                                                        <div class="d-flex align-items-center mb-2">
                                                            <i class="bi bi-clipboard-data text-primary me-2"></i>
                                                            <strong class="text-primary">WO #<?php echo htmlspecialchars($history['work_order_number']); ?></strong>
                                                            <small class="text-muted ms-2">
                                                                <i class="bi bi-calendar3 me-1"></i>
                                                                <?php echo date('M d, Y', strtotime($history['created_at'])); ?>
                                                            </small>
                                                </div>
                                                        <div class="row g-3">
                                                            <div class="col-md-3">
                                                                <div class="d-flex align-items-center">
                                                                    <i class="bi bi-speedometer2 text-info me-2"></i>
                                                                    <span><?php echo number_format($history['current_kms']); ?> KMs</span>
                                                                </div>
                                                            </div>
                                                            <div class="col-md-3">
                                                                <div class="d-flex align-items-center">
                                                                    <i class="bi bi-wrench text-success me-2"></i>
                                                                    <span><?php echo $history['repair_count']; ?> Repairs</span>
                                                                </div>
                                                            </div>
                                                            <div class="col-md-3">
                                                                <div class="d-flex align-items-center">
                                                                    <i class="bi bi-box text-warning me-2"></i>
                                                                    <span><?php echo $history['parts_count']; ?> Parts</span>
                                                                </div>
                                                            </div>
                                                            <?php if ($history['total_parts_cost'] > 0): ?>
                                                            <div class="col-md-3">
                                                                <div class="d-flex align-items-center">
                                                                    <i class="bi bi-currency-dollar text-danger me-2"></i>
                                                                    <span>$<?php echo number_format($history['total_parts_cost'], 2); ?></span>
                                                                </div>
                                                            </div>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                    <div class="ms-3">
                                                <span class="badge <?php
                                                    echo match($history['status']) {
                                                                'Open' => 'bg-success',
                                                                'Scheduled' => 'bg-info text-dark',
                                                        'In Progress' => 'bg-warning text-dark',
                                                        'Completed' => 'bg-success',
                                                        'Invoiced' => 'bg-secondary',
                                                        'Cancelled' => 'bg-danger',
                                                        default => 'bg-secondary'
                                                    };
                                                        ?>">
                                                            <i class="bi bi-<?php
                                                                echo match($history['status']) {
                                                                    'Open', 'Completed' => 'check-circle',
                                                                    'Scheduled' => 'clock',
                                                                    'In Progress' => 'play-circle',
                                                                    'Invoiced' => 'receipt',
                                                                    'Cancelled' => 'x-circle',
                                                                    default => 'dash-circle'
                                                                };
                                                            ?> me-1"></i>
                                                            <?php echo htmlspecialchars($history['status']); ?>
                                                        </span>
                                            </div>
                                            </div>
                                        </a>
                                    <?php endforeach; ?>
                                </div>

                            <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <?php if (!$from_perform_repair): ?>
                <!-- New: Authorise Tab Pane -->
                <div class="tab-pane fade" id="authorise" role="tabpanel" aria-labelledby="authorise-tab">
                    <div class="card mb-4">
                        <div class="card-header">
                            <h6><i class="bi bi-shield-check me-2"></i>Work Order Authorization</h6>
                        </div>
                        <div class="card-body">
                            <?php if (empty($defects)): ?>
                                <div class="empty-state">
                                    <i class="bi bi-shield-check"></i>
                                    <p>No defects found for approval.</p>
                            </div>
                            <?php else: ?>
                                <div class="row">
                                    <div class="col-md-8">
                                        <h6 class="text-primary mb-3">Defects for Approval</h6>
                                        <?php
                                        $approved_defects = 0;
                                        $total_defects = count($defects);
                                        foreach ($defects as $index => $defect):
                                            if ($defect['status'] === 'Approved') $approved_defects++;
                                        ?>
                                            <div class="card mb-3 border">
                                                                        <div class="card-header">
                                                    <div class="d-flex justify-content-between align-items-center">
                                <h6 class="mb-0">
                                                            Defect <?php echo $index + 1; ?>:
                                                            <span class="text-primary"><?php echo htmlspecialchars($defect['name']); ?></span>
                                                        </h6>
                                                        <div>
                                                            <?php
                                                            $statusClass = match($defect['status']) {
                                                                'Open' => 'bg-primary',
                                                                'Pending' => 'bg-info text-dark',
                                                                'In Progress' => 'bg-warning text-dark',
                                                                'Completed' => 'bg-success',
                                                                'Approved' => 'bg-success',
                                                                default => 'bg-secondary'
                                                            };
                                                            ?>
                                                            <span class="badge <?php echo $statusClass; ?>">
                                                                <?php echo htmlspecialchars($defect['status']); ?>
                                                            </span>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="card-body">
                                                    <div class="row">
                                                        <div class="col-md-8">
                                                            <h6 class="text-secondary mb-2">Description</h6>
                                                            <p class="text-muted mb-3">
                                                                <?php echo htmlspecialchars($defect['description']); ?>
                                                            </p>

                                                            <?php if (!empty($defect['repair_items'])): ?>
                                                                <h6 class="text-secondary mb-2">Associated Repair Items</h6>
                                                                <p class="text-muted mb-3">
                                                                    <?php echo htmlspecialchars($defect['repair_items']); ?>
                                                                </p>
                                                            <?php endif; ?>

                                                            <div class="text-muted small">
                                                                <i class="bi bi-calendar3 me-1"></i>
                                                                Created: <?php echo htmlspecialchars($defect['created_date']); ?>
                                                            </div>
                                                        </div>
                                                        <div class="col-md-4">
                                                            <?php if ($defect['status'] === 'Completed'): ?>
                                                                <div class="d-grid gap-2">
                                                                    <button type="button" class="btn btn-success btn-sm"
                                                                            onclick="approveDefect(<?php echo $defect['defect_id']; ?>)">
                                                                        <i class="bi bi-check-circle me-1"></i>Approve
                                                                    </button>
                                                                    <button type="button" class="btn btn-outline-danger btn-sm"
                                                                            onclick="rejectDefect(<?php echo $defect['defect_id']; ?>)">
                                                                        <i class="bi bi-x-circle me-1"></i>Reject
                                                                    </button>
                                                                </div>
                                                            <?php elseif ($defect['status'] === 'Approved'): ?>
                                                                <div class="alert alert-success text-center py-2">
                                                                    <i class="bi bi-check-circle-fill me-1"></i>
                                                                    <small>Approved</small>
                                                                </div>
                                                            <?php else: ?>
                                                                <div class="alert alert-info text-center py-2">
                                                                    <i class="bi bi-clock me-1"></i>
                                                                    <small>Awaiting Completion</small>
                                                                </div>

                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>

                                    <div class="col-md-4">
                                        <div class="card bg-light">
                                            <div class="card-body">
                                                <h6 class="card-title text-primary mb-3">
                                                    <i class="bi bi-calculator me-2"></i>Approval Summary
                                                </h6>

                                                <div class="mb-3">
                                                    <div class="d-flex justify-content-between mb-2">
                                                        <span>Total Defects:</span>
                                                        <span class="fw-bold"><?php echo $total_defects; ?></span>
                                                    </div>
                                                    <div class="d-flex justify-content-between mb-2">
                                                        <span>Approved:</span>
                                                        <span class="fw-bold text-success"><?php echo $approved_defects; ?></span>
                                                    </div>
                                                    <div class="d-flex justify-content-between mb-2">
                                                        <span>Pending:</span>
                                                        <span class="fw-bold"><?php echo $total_defects - $approved_defects; ?></span>
                                                    </div>
                                                    <div class="d-flex justify-content-between mb-2">
                                                        <span>Total Hours:</span>
                                                        <span class="fw-bold">
                                                            <?php
                                                            $total_hours = array_sum(array_column($repair_items, 'estimated_hours'));
                                                            echo number_format($total_hours, 1);
                                                            ?> hrs
                                                        </span>
                                                    </div>
                                                    <div class="d-flex justify-content-between mb-2">
                                                        <span>Labor Cost:</span>
                                                        <span class="fw-bold">$<?php echo number_format($total_labor_cost, 2); ?></span>
                                                    </div>
                                                    <div class="d-flex justify-content-between mb-2">
                                                        <span>Parts Cost:</span>
                                                        <span class="fw-bold">$<?php echo number_format($actual_parts_cost, 2); ?></span>
                                                    </div>
                                                </div>

                                                <hr>

                                                <div class="d-flex justify-content-between align-items-center mb-3">
                                                    <h5 class="mb-0">Grand Total:</h5>
                                                    <h5 class="mb-0 text-primary">$<?php echo number_format($grand_total, 2); ?></h5>
                                                </div>

                                                <?php if ($approved_defects === $total_defects && $total_defects > 0): ?>
                                                    <?php if ($work_order['status'] !== 'Approved'): ?>
                                                        <div class="d-grid gap-2">
                                                            <button type="button" class="btn btn-success" onclick="approveWorkOrder()">
                                                                <i class="bi bi-check-circle me-1"></i>Approve Work Order
                                                            </button>
                                                        </div>
                                                    <?php else: ?>
                                                        <div class="alert alert-success text-center">
                                                            <i class="bi bi-check-circle-fill me-2"></i>
                                                            <strong>Work Order Approved</strong>
                                                            <br>
                                                            <small class="text-muted">This work order has been approved and is ready for invoicing.</small>
                                                        </div>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <div class="alert alert-warning text-center">
                                                        <i class="bi bi-exclamation-triangle me-2"></i>
                                                        <strong>Approval Required</strong>
                                                        <br>
                                                        <small class="text-muted">All defects must be approved before the work order can be approved.</small>
                                                    </div>
                                                <?php endif; ?>

                                                <div class="mt-3">
                                                    <small class="text-muted">
                                                        <i class="bi bi-info-circle me-1"></i>
                                                        <?php if ($work_order['status'] === 'Approved'): ?>
                                                            This work order has been fully approved and is ready for invoicing.
                                                        <?php elseif ($approved_defects === $total_defects && $total_defects > 0): ?>
                                                            All defects are approved. Click "Approve Work Order" to finalize approval.
                                                        <?php else: ?>
                                                            Work order will be approved when all defects are approved.
                                                        <?php endif; ?>
                                                    </small>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
                </div>
                <?php if (!$from_perform_repair): ?>
                <!-- New: Invoice Tab Pane -->
                <div class="tab-pane fade" id="invoice" role="tabpanel" aria-labelledby="invoice-tab">
                    <div class="card mb-4">
                        <div class="card-header">
                            <h6><i class="bi bi-receipt me-2"></i>Invoice & Billing</h6>
                        </div>
                        <div class="card-body">
                            <div class="text-center text-muted py-4">
                                <i class="bi bi-receipt fs-1 text-muted"></i>
                                <p class="mt-3 mb-0">Invoice details will appear here.</p>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    </div>

    <!-- Work Order Edit Modal -->
    <div class="modal fade" id="workOrderEditModal" tabindex="-1" aria-labelledby="workOrderEditModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered" style="max-width: 85%; width: 85%;">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="workOrderEditModalLabel">Edit Work Order</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-0 position-relative">
                    <!-- Loading Spinner -->
                    <div id="modalLoadingSpinner" class="d-flex justify-content-center align-items-center" style="height: 600px; background: #f8f9fa;">
                        <div class="text-center">
                            <div class="spinner-border text-primary mb-3" role="status" style="width: 3rem; height: 3rem;">
                                <span class="visually-hidden">Loading...</span>
                            </div>
                            <div class="text-muted">Loading content...</div>
                        </div>
                    </div>

                    <!-- Iframe (initially hidden) -->
                    <iframe id="workOrderEditIframe" src="" style="width: 100%; height: 600px; border: none; opacity: 0; transition: opacity 0.8s ease; position: absolute; top: 0; left: 0;"></iframe>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="assets/js/workorder_view.js"></script>

    <script>
        function openWorkOrderModal(url, tabName) {
            // Reset modal state
            const iframe = document.getElementById('workOrderEditIframe');
            const loadingSpinner = document.getElementById('modalLoadingSpinner');

            // Hide iframe and show loading spinner
            iframe.style.opacity = '0';
            loadingSpinner.style.display = 'flex';

            // Set the iframe source
            iframe.src = url;

            // Update modal title
            document.getElementById('workOrderEditModalLabel').textContent = `Manage Work Order`;

            // Show the modal
            const modal = new bootstrap.Modal(document.getElementById('workOrderEditModal'));
            modal.show();

            // Listen for iframe load completion
            iframe.onload = function() {
                // Hide navigation elements in iframe
                try {
                    const iframeDoc = iframe.contentDocument || iframe.contentWindow.document;

                    // Hide navigation bar
                    const navBar = iframeDoc.querySelector('nav, .navbar, header');
                    if (navBar) navBar.style.display = 'none';

                    // Hide page title and back button
                    const pageTitle = iframeDoc.querySelector('h1, .page-title, .main-title');
                    if (pageTitle) pageTitle.style.display = 'none';

                    // Hide specific elements containing "Edit Work Order" text (more targeted approach)
                    const titleElements = iframeDoc.querySelectorAll('h1, h2, .page-title, .main-title, .container h1, .row h1, .col h1');
                    titleElements.forEach(el => {
                        if (el.textContent && el.textContent.includes('Edit Work Order')) {
                            el.style.display = 'none';
                        }
                    });

                    const backButton = iframeDoc.querySelector('.btn-back, [onclick*="back"], a[href*="work_order_view"]');
                    if (backButton) backButton.style.display = 'none';

                    // Hide any container that might contain the title and back button
                    const titleContainer = iframeDoc.querySelector('.container-fluid, .container, .row');
                    if (titleContainer) {
                        const titleElements = titleContainer.querySelectorAll('h1, .btn-back, [onclick*="back"]');
                        titleElements.forEach(el => el.style.display = 'none');
                    }

                    // Add event listener for form submission in iframe
                    const form = iframeDoc.querySelector('form');
                    if (form) {
                        form.addEventListener('submit', function(e) {
                            // Handle form submission
                            setTimeout(function() {
                                // Close modal and refresh page after successful submission
                                modal.hide();
                                location.reload();
                            }, 2500);
                        });
                    }

                    // Hide loading spinner and show iframe with smooth fade-in
                    setTimeout(function() {
                        loadingSpinner.style.display = 'none';
                        iframe.style.opacity = '1';
                    }, 300);

                } catch (e) {
                    // Cross-origin restrictions might prevent access
                    console.log('Iframe loaded successfully');
                    // Hide loading spinner and show iframe even if we can't hide elements
                    setTimeout(function() {
                        loadingSpinner.style.display = 'none';
                        iframe.style.opacity = '1';
                    }, 300);
                }
            };
        }

        // Handle modal close with smooth experience
        document.getElementById('workOrderEditModal').addEventListener('hidden.bs.modal', function () {
            // Reset modal state for next use
            const iframe = document.getElementById('workOrderEditIframe');
            const loadingSpinner = document.getElementById('modalLoadingSpinner');

            // Reset iframe
            iframe.src = '';
            iframe.style.opacity = '0';

            // Show loading spinner for next use
            loadingSpinner.style.display = 'flex';

            // Smooth scroll to top instead of jarring page reload
            window.scrollTo({
                top: 0,
                behavior: 'smooth'
            });

            // Add subtle visual feedback that modal was closed
            document.body.style.transition = 'all 0.3s ease';
            document.body.style.transform = 'scale(1.001)';
            setTimeout(() => {
                document.body.style.transform = 'scale(1)';
            }, 300);

            // Refresh the page immediately after modal is closed
            window.location.reload();
        });

        // Parts approval functions
        function approvePart(partId) {
            Swal.fire({
                title: 'Approve Part Request?',
                text: 'This will approve the part request and update inventory.',
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#198754',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Yes, Approve',
                cancelButtonText: 'Cancel'
            }).then((result) => {
                if (result.isConfirmed) {
                    // Make AJAX request to approve part
                    fetch('api/approve_part.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                        },
                        body: `part_id=${partId}&action=approve&csrf_token=${getCsrfToken()}`
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            Swal.fire({
                                title: 'Approved!',
                                text: 'Part request has been approved.',
                                icon: 'success',
                                timer: 2000,
                                showConfirmButton: false
                            }).then(() => {
                                location.reload();
                            });
                        } else {
                            Swal.fire({
                                title: 'Error!',
                                text: data.message || 'Failed to approve part request.',
                                icon: 'error'
                            });
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        Swal.fire({
                            title: 'Error!',
                            text: 'An error occurred while approving the part request.',
                            icon: 'error'
                        });
                    });
                }
            });
        }

        function rejectPart(partId) {
            Swal.fire({
                title: 'Reject Part Request',
                input: 'textarea',
                inputLabel: 'Reason for Rejection',
                inputPlaceholder: 'Enter reason for rejecting this part request...',
                inputAttributes: {
                    'aria-label': 'Enter rejection reason'
                },
                showCancelButton: true,
                confirmButtonColor: '#dc3545',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Reject Request',
                cancelButtonText: 'Cancel',
                inputValidator: (value) => {
                    if (!value) {
                        return 'You need to provide a reason for rejection!';
                    }
                }
            }).then((result) => {
                if (result.isConfirmed) {
                    // Make AJAX request to reject part
                    fetch('api/approve_part.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                        },
                        body: `part_id=${partId}&action=reject&rejection_reason=${encodeURIComponent(result.value)}&csrf_token=${getCsrfToken()}`
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            Swal.fire({
                                title: 'Rejected!',
                                text: 'Part request has been rejected.',
                                icon: 'success',
                                timer: 2000,
                                showConfirmButton: false
                            }).then(() => {
                                location.reload();
                            });
                        } else {
                            Swal.fire({
                                title: 'Error!',
                                text: data.message || 'Failed to reject part request.',
                                icon: 'error'
                            });
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        Swal.fire({
                            title: 'Error!',
                            text: 'An error occurred while rejecting the part request.',
                            icon: 'error'
                        });
                    });
                }
            });
        }

        function getCsrfToken() {
            // Get CSRF token from meta tag or form
            const token = document.querySelector('meta[name="csrf-token"]');
            return token ? token.getAttribute('content') : '';
        }
    </script>
</body>
</html>
