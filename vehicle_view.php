<?php
require_once 'includes/init.php';
require_once 'includes/session_config.php';
require_once 'includes/auth_check.php';
require_once 'config/database.php';

// Check if vehicle ID is provided
if (!isset($_GET['id'])) {
    header('Location: vehicles.php');
    exit;
}

$vehicle_id = $_GET['id'];

// Fetch vehicle details
$stmt = $conn->prepare("
    SELECT v.*, vt.name as vehicle_type_name, c.name as customer_name
    FROM vehicles v
    JOIN vehicle_types vt ON v.vehicle_type_id = vt.vehicle_type_id
    JOIN customers c ON v.customer_id = c.customer_id
    WHERE v.vehicle_id = ?
");
$stmt->execute([$vehicle_id]);
$vehicle = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$vehicle) {
    header('Location: vehicles.php');
    exit;
}

// Get total counts
$stmt = $conn->prepare("SELECT COUNT(*) FROM work_orders WHERE vehicle_id = ?");
$stmt->execute([$vehicle_id]);
$total_work_orders = $stmt->fetchColumn();

$stmt = $conn->prepare("
    SELECT COUNT(*) 
    FROM invoices i 
    JOIN work_orders wo ON i.work_order_id = wo.work_order_id 
    WHERE wo.vehicle_id = ?
");
$stmt->execute([$vehicle_id]);
$total_invoices = $stmt->fetchColumn();

// Fetch recent work orders with mechanics
$stmt = $conn->prepare("
    SELECT 
        wo.*,
        v.year, v.make, v.model, v.unit_number,
        GROUP_CONCAT(DISTINCT m.name SEPARATOR ', ') as mechanics
    FROM work_orders wo
    JOIN vehicles v ON wo.vehicle_id = v.vehicle_id
    LEFT JOIN work_order_repair_items wori ON wo.work_order_id = wori.work_order_id
    LEFT JOIN mechanic_assignments ma ON wori.work_order_repair_item_id = ma.work_order_repair_item_id
    LEFT JOIN mechanics m ON ma.mechanic_id = m.mechanic_id
    WHERE wo.vehicle_id = ?
    GROUP BY wo.work_order_id, wo.work_order_number, wo.customer_ro_number, 
             wo.status, wo.created_at, wo.vehicle_id,
             v.year, v.make, v.model, v.unit_number
    ORDER BY wo.created_at DESC
    LIMIT 5
");
$stmt->execute([$vehicle_id]);
$recent_work_orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch recent invoices
$stmt = $conn->prepare("
    SELECT 
        i.*,
        wo.work_order_number
    FROM invoices i
    JOIN work_orders wo ON i.work_order_id = wo.work_order_id
    WHERE wo.vehicle_id = ?
    ORDER BY i.created_at DESC
    LIMIT 5
");
$stmt->execute([$vehicle_id]);
$recent_invoices = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch recent service history (last 10 work orders)
$stmt = $conn->prepare("
    SELECT 
        wo.work_order_id,
        wo.work_order_number,
        wo.customer_ro_number,
        wo.status as work_status,
        wo.created_at as work_date,
        GROUP_CONCAT(DISTINCT ri.name) as repair_items,
        i.invoice_id,
        i.invoice_number,
        i.total_amount,
        i.status as invoice_status,
        i.created_at as invoice_date
    FROM work_orders wo
    LEFT JOIN invoices i ON wo.work_order_id = i.work_order_id
    LEFT JOIN work_order_repair_items wori ON wo.work_order_id = wori.work_order_id
    LEFT JOIN repair_items ri ON wori.repair_item_id = ri.repair_item_id
    WHERE wo.vehicle_id = ?
    GROUP BY wo.work_order_id, wo.work_order_number, wo.customer_ro_number, 
             wo.status, wo.created_at,
             i.invoice_number, i.total_amount, i.status, i.created_at
    ORDER BY wo.created_at DESC
    LIMIT 10
");
$stmt->execute([$vehicle_id]);
$service_history = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Set page title for header
$page_title = htmlspecialchars($vehicle['year'] . ' ' . $vehicle['make'] . ' ' . $vehicle['model']) . " - Vehicle Details";
?>

<?php include 'includes/header.php'; ?>

<div class="container-fluid mt-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2>
                <?php 
                echo htmlspecialchars(
                    $vehicle['year'] . ' ' . 
                    $vehicle['make'] . ' ' . 
                    $vehicle['model'] .
                    (!empty($vehicle['trim']) && $vehicle['trim'] !== 'N/A' ? ' ' . $vehicle['trim'] : '')
                ); 
                ?>
                <small class="text-muted fs-5">Vehicle Details</small>
            </h2>
            <div>
                <a href="vehicle_edit.php?id=<?php echo $vehicle_id; ?>" class="btn btn-warning">
                    <i class="bi bi-pencil"></i> Edit Vehicle
                </a>
                <a href="vehicles.php" class="btn btn-secondary">
                    <i class="bi bi-arrow-left"></i> Back to Vehicles
                </a>
            </div>
        </div>

        <div class="row">
            <div class="col-md-4">
                <!-- Basic Information -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h5 class="card-title mb-0">Vehicle Information</h5>
                    </div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label class="fw-bold">Customer</label>
                            <p class="mb-0"><?php echo htmlspecialchars($vehicle['customer_name']); ?></p>
                        </div>
                        <div class="mb-3">
                            <label class="fw-bold">Vehicle Type</label>
                            <p class="mb-0"><?php echo htmlspecialchars($vehicle['vehicle_type_name']); ?></p>
                        </div>
                        <div class="mb-3">
                            <label class="fw-bold">Identification</label>
                            <p class="mb-1">
                                <i class="bi bi-hash me-2"></i>
                                Unit #<?php echo htmlspecialchars($vehicle['unit_number']); ?>
                            </p>
                            <p class="mb-0">
                                <i class="bi bi-upc me-2"></i>
                                VIN: <?php echo htmlspecialchars($vehicle['vin']); ?>
                            </p>
                        </div>
                        <div class="mb-0">
                            <label class="fw-bold">Status</label>
                            <p class="mb-0">
                                <!-- Vehicle Status Badge -->
                                <span class="badge bg-<?php 
                                    echo match($vehicle['status']) {
                                        'Active' => 'success',      // #198754 - Green (white text)
                                        'Inactive' => 'danger',     // #dc3545 - Red (white text)
                                        'In Service' => 'warning text-dark', // #ffc107 - Yellow (black text)
                                        default => 'secondary'      // #6c757d - Gray (white text)
                                    };
                                ?>">
                                    <?php echo htmlspecialchars($vehicle['status']); ?>
                                </span>
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Stats -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h5 class="card-title mb-0">Statistics</h5>
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-6">
                                <div class="border rounded p-3 text-center">
                                    <div class="fs-4 mb-1 text-primary"><?php echo $total_work_orders; ?></div>
                                    <div class="text-secondary">Work Orders</div>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="border rounded p-3 text-center">
                                    <div class="fs-4 mb-1 text-success"><?php echo $total_invoices; ?></div>
                                    <div class="text-secondary">Invoices</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-8">
                <!-- Recent Work Orders -->
                <div class="card mb-4">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="card-title mb-0">Recent Work Orders</h5>
                        <div>
                            <a href="work_orders.php?vehicle_id=<?php echo $vehicle_id; ?>" class="btn btn-outline-secondary btn-sm me-2">
                                <i class="bi bi-list"></i> View All
                            </a>
                            <a href="work_order_add.php?vehicle_id=<?php echo $vehicle_id; ?>" class="btn btn-primary btn-sm">
                                <i class="bi bi-plus-circle"></i> New Work Order
                            </a>
                        </div>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($recent_work_orders)): ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>WO #</th>
                                            <th>Customer RO #</th>
                                            <th>Mechanics</th>
                                            <th>Status</th>
                                            <th>Created</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($recent_work_orders as $work_order): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($work_order['work_order_number']); ?></td>
                                                <td><?php echo htmlspecialchars($work_order['customer_ro_number'] ?? 'N/A'); ?></td>
                                                <td><?php echo htmlspecialchars($work_order['mechanics'] ?? 'Unassigned'); ?></td>
                                                <td>
                                                    <!-- Work Order Status Badge -->
                                                    <span class="badge bg-<?php 
                                                        echo match($work_order['status']) {
                                                            'Open' => 'primary',      // #0d6efd - Blue (white text)
                                                            'Scheduled' => 'info text-dark',    // #0dcaf0 - Cyan (black text)
                                                            'In Progress' => 'warning text-dark', // #ffc107 - Yellow (black text)
                                                            'Completed' => 'success', // #198754 - Green (white text)
                                                            'Invoiced' => 'secondary',// #6c757d - Gray (white text)
                                                            'Cancelled' => 'danger',  // #dc3545 - Red (white text)
                                                            default => 'secondary'    // #6c757d - Gray (white text)
                                                        };
                                                    ?>">
                                                        <?php echo htmlspecialchars($work_order['status']); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <?php 
                                                    $date = new DateTime($work_order['created_at']);
                                                    echo $date->format('M j, Y'); 
                                                    ?>
                                                </td>
                                                <td>
                                                    <div class="btn-group btn-group-sm">
                                                        <a href="work_order_view.php?id=<?php echo $work_order['work_order_id']; ?>" 
                                                           class="btn btn-outline-primary" title="View">
                                                            <i class="bi bi-eye"></i>
                                                        </a>
                                                        <a href="work_order_edit.php?id=<?php echo $work_order['work_order_id']; ?>" 
                                                           class="btn btn-outline-secondary" title="Edit">
                                                            <i class="bi bi-pencil"></i>
                                                        </a>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-4">
                                <i class="bi bi-tools fs-1 text-muted"></i>
                                <p class="mt-3">No work orders found</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Recent Invoices -->
                <div class="card mb-4">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="card-title mb-0">Recent Invoices</h5>
                        <a href="invoices.php?vehicle_id=<?php echo $vehicle_id; ?>" class="btn btn-outline-secondary btn-sm">
                            <i class="bi bi-list"></i> View All
                        </a>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($recent_invoices)): ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Invoice #</th>
                                            <th>Work Order</th>
                                            <th>Amount</th>
                                            <th>Status</th>
                                            <th>Date</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($recent_invoices as $invoice): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($invoice['invoice_number']); ?></td>
                                                <td><?php echo htmlspecialchars($invoice['work_order_number']); ?></td>
                                                <td>$<?php echo number_format($invoice['total_amount'], 2); ?></td>
                                                <td>
                                                    <!-- Invoice Status Badge -->
                                                    <span class="badge bg-<?php 
                                                        echo match($invoice['status']) {
                                                            'Paid' => 'success',      // #198754 - Green (white text)
                                                            'Pending' => 'warning text-dark',   // #ffc107 - Yellow (black text)
                                                            'Overdue' => 'danger',    // #dc3545 - Red (white text)
                                                            'Cancelled' => 'secondary', // #6c757d - Gray (white text)
                                                            default => 'secondary'    // #6c757d - Gray (white text)
                                                        };
                                                    ?>">
                                                        <?php echo htmlspecialchars($invoice['status']); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <?php 
                                                    $date = new DateTime($invoice['created_at']);
                                                    echo $date->format('M j, Y'); 
                                                    ?>
                                                </td>
                                                <td>
                                                    <div class="btn-group btn-group-sm">
                                                        <a href="invoice_view.php?id=<?php echo $invoice['invoice_id']; ?>" 
                                                           class="btn btn-outline-primary" title="View">
                                                            <i class="bi bi-eye"></i>
                                                        </a>
                                                        <?php if ($invoice['status'] !== 'Paid'): ?>
                                                            <a href="invoice_edit.php?id=<?php echo $invoice['invoice_id']; ?>" 
                                                               class="btn btn-outline-secondary" title="Edit">
                                                                <i class="bi bi-pencil"></i>
                                                            </a>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-4">
                                <i class="bi bi-receipt fs-1 text-muted"></i>
                                <p class="mt-3">No invoices found</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Service History -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h5 class="card-title mb-0">Recent Service History</h5>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($service_history)): ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Date</th>
                                            <th>Work Order</th>
                                            <th>Services</th>
                                            <th>Status</th>
                                            <th>Invoice</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($service_history as $service): ?>
                                            <tr>
                                                <td><?php echo date('M j, Y', strtotime($service['work_date'])); ?></td>
                                                <td>
                                                    <a href="work_order_view.php?id=<?php echo $service['work_order_id']; ?>">
                                                        <?php echo htmlspecialchars($service['work_order_number']); ?>
                                                    </a>
                                                    <?php if (!empty($service['customer_ro_number'])): ?>
                                                        <br><small class="text-muted">RO #<?php echo htmlspecialchars($service['customer_ro_number']); ?></small>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?php echo htmlspecialchars($service['repair_items'] ?? 'N/A'); ?></td>
                                                <td>
                                                    <span class="badge bg-<?php 
                                                        echo match(strtolower($service['work_status'])) {
                                                            'open' => 'primary',      // #0d6efd - Blue (white text)
                                                            'scheduled' => 'info text-dark',    // #0dcaf0 - Cyan (black text)
                                                            'in progress' => 'warning text-dark',  // #ffc107 - Yellow (black text)
                                                            'completed' => 'success', // #198754 - Green (white text)
                                                            'cancelled' => 'danger',  // #dc3545 - Red (white text)
                                                            'invoiced' => 'secondary',// #6c757d - Gray (white text)
                                                            default => 'secondary'    // #6c757d - Gray (white text)
                                                        };
                                                    ?>">
                                                        <?php echo htmlspecialchars($service['work_status']); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <?php if ($service['invoice_number']): ?>
                                                        <a href="invoice_view.php?id=<?php echo $service['invoice_id']; ?>">
                                                            <?php echo htmlspecialchars($service['invoice_number']); ?>
                                                        </a>
                                                    <?php else: ?>
                                                        <span class="text-muted">Not Invoiced</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-4">
                                <i class="bi bi-clock-history fs-1 text-muted"></i>
                                <p class="mt-3">No service history found</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

<?php include 'includes/footer.php'; ?>