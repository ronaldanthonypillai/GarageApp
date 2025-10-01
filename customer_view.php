<?php
require_once 'includes/init.php';
require_once 'includes/session_config.php';
require_once 'includes/auth_check.php';
require_once 'config/database.php';

// Check if customer ID is provided
if (!isset($_GET['id'])) {
    header('Location: customers.php');
    exit;
}

$customer_id = $_GET['id'];

// Fetch customer details
$stmt = $conn->prepare("
    SELECT * FROM customers 
    WHERE customer_id = ?
");
$stmt->execute([$customer_id]);
$customer = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$customer) {
    header('Location: customers.php');
    exit;
}

// Get total counts
$stmt = $conn->prepare("SELECT COUNT(*) FROM vehicles WHERE customer_id = ?");
$stmt->execute([$customer_id]);
$total_vehicles = $stmt->fetchColumn();

$stmt = $conn->prepare("SELECT COUNT(*) FROM work_orders WHERE customer_id = ?");
$stmt->execute([$customer_id]);
$total_work_orders = $stmt->fetchColumn();

$stmt = $conn->prepare("
    SELECT COUNT(*) 
    FROM invoices i 
    JOIN work_orders wo ON i.work_order_id = wo.work_order_id 
    WHERE wo.customer_id = ?
");
$stmt->execute([$customer_id]);
$total_invoices = $stmt->fetchColumn();

// Fetch associated vehicles
$stmt = $conn->prepare("
    SELECT 
        v.*,
        vt.name as vehicle_type_name
    FROM vehicles v
    JOIN vehicle_types vt ON v.vehicle_type_id = vt.vehicle_type_id
    WHERE v.customer_id = ?
    ORDER BY v.year DESC, v.make, v.model
    LIMIT 5
");
$stmt->execute([$customer_id]);
$vehicles = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch recent work orders
$stmt = $conn->prepare("
    SELECT wo.*, v.year, v.make, v.model, v.unit_number
    FROM work_orders wo
    JOIN vehicles v ON wo.vehicle_id = v.vehicle_id
    WHERE wo.customer_id = ?
    ORDER BY wo.created_at DESC
    LIMIT 5
");
$stmt->execute([$customer_id]);
$recent_work_orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch recent invoices through work orders
$stmt = $conn->prepare("
    SELECT 
        i.*, 
        v.year, v.make, v.model, v.unit_number,
        wo.work_order_number
    FROM invoices i
    JOIN work_orders wo ON i.work_order_id = wo.work_order_id
    JOIN vehicles v ON wo.vehicle_id = v.vehicle_id
    WHERE wo.customer_id = ?
    ORDER BY i.created_at DESC
    LIMIT 5
");
$stmt->execute([$customer_id]);
$recent_invoices = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Set page title for header
$page_title = htmlspecialchars($customer['name']) . " - Customer Details";
?>

<?php include 'includes/header.php'; ?>

    <div class="container-fluid mt-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2>
                <?php echo htmlspecialchars($customer['name']); ?>
                <small class="text-muted fs-5">Customer Details</small>
            </h2>
            <div>
                <a href="customer_edit.php?id=<?php echo $customer_id; ?>" class="btn btn-warning">
                    <i class="bi bi-pencil"></i> Edit Customer
                </a>
                <a href="customers.php" class="btn btn-secondary">
                    <i class="bi bi-arrow-left"></i> Back to Customers
                </a>
            </div>
        </div>

        <div class="row">
            <div class="col-md-4">
                <!-- Basic Information -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h5 class="card-title mb-0">Company Information</h5>
                    </div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label class="fw-bold">Address</label>
                            <p class="mb-1"><?php echo nl2br(htmlspecialchars($customer['address'] ?? '')); ?></p>
                            <?php if (!empty($customer['city']) || !empty($customer['state']) || !empty($customer['postal_code'])): ?>
                                <p class="mb-0">
                                    <?php 
                                    $address_parts = [];
                                    if (!empty($customer['city'])) {
                                        $address_parts[] = htmlspecialchars($customer['city']);
                                    }
                                    if (!empty($customer['state'])) {
                                        $address_parts[] = htmlspecialchars($customer['state']);
                                    }
                                    if (!empty($customer['postal_code'])) {
                                        $address_parts[] = htmlspecialchars($customer['postal_code']);
                                    }
                                    echo implode(', ', $address_parts);
                                    ?>
                                </p>
                            <?php endif; ?>
                        </div>
                        
                        <div class="mb-3">
                            <label class="fw-bold">Contact Details</label>
                            <p class="mb-1">
                                <i class="bi bi-telephone me-2"></i>
                                <?php echo htmlspecialchars($customer['phone'] ?? 'N/A'); ?>
                            </p>
                            <p class="mb-0">
                                <i class="bi bi-envelope me-2"></i>
                                <?php echo htmlspecialchars($customer['email'] ?? 'N/A'); ?>
                            </p>
                        </div>

                        <?php if ($customer['contact_person']): ?>
                        <div class="mb-0">
                            <label class="fw-bold">Primary Contact</label>
                            <p class="mb-0"><?php echo htmlspecialchars($customer['contact_person']); ?></p>
                        </div>
                        <?php endif; ?>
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
                                    <div class="fs-4 mb-1 text-primary"><?php echo $total_vehicles; ?></div>
                                    <div class="text-secondary">Vehicles</div>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="border rounded p-3 text-center">
                                    <div class="fs-4 mb-1 text-success"><?php echo $total_work_orders; ?></div>
                                    <div class="text-secondary">Work Orders</div>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="border rounded p-3 text-center">
                                    <div class="fs-4 mb-1 text-info"><?php echo $total_invoices; ?></div>
                                    <div class="text-secondary">Invoices</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-8">
                <!-- Vehicles -->
                <div class="card mb-4">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="card-title mb-0">Recent Vehicles</h5>
                        <div>
                            <a href="vehicles.php?customer_id=<?php echo $customer_id; ?>" class="btn btn-outline-secondary btn-sm me-2">
                                <i class="bi bi-list"></i> View All
                            </a>
                            <a href="vehicle_add.php?customer_id=<?php echo $customer_id; ?>" class="btn btn-primary btn-sm">
                                <i class="bi bi-plus-circle"></i> Add Vehicle
                            </a>
                        </div>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($vehicles)): ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Vehicle</th>
                                            <th>Type</th>
                                            <th>Unit #</th>
                                            <th>Status</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($vehicles as $vehicle): ?>
                                            <tr>
                                                <td>
                                                    <?php 
                                                    echo htmlspecialchars(
                                                        $vehicle['year'] . ' ' . 
                                                        $vehicle['make'] . ' ' . 
                                                        $vehicle['model'] .
                                                        (!empty($vehicle['trim']) ? ' ' . $vehicle['trim'] : '')
                                                    ); 
                                                    ?>
                                                </td>
                                                <td><?php echo htmlspecialchars($vehicle['vehicle_type_name']); ?></td>
                                                <td><?php echo htmlspecialchars($vehicle['unit_number']); ?></td>
                                                <td>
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
                                                </td>
                                                <td>
                                                    <div class="btn-group btn-group-sm">
                                                        <a href="vehicle_view.php?id=<?php echo $vehicle['vehicle_id']; ?>" 
                                                           class="btn btn-outline-primary" title="View">
                                                            <i class="bi bi-eye"></i>
                                                        </a>
                                                        <a href="vehicle_edit.php?id=<?php echo $vehicle['vehicle_id']; ?>" 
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
                                <i class="bi bi-truck fs-1 text-muted"></i>
                                <p class="mt-3">No vehicles found</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Recent Work Orders -->
                <div class="card mb-4">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="card-title mb-0">Recent Work Orders</h5>
                        <div>
                            <a href="work_orders.php?customer_id=<?php echo $customer_id; ?>" class="btn btn-outline-secondary btn-sm me-2">
                                <i class="bi bi-list"></i> View All
                            </a>
                            <a href="work_order_add.php?customer_id=<?php echo $customer_id; ?>" class="btn btn-primary btn-sm">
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
                                            <th>Vehicle</th>
                                            <th>Status</th>
                                            <th>Created</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($recent_work_orders as $work_order): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($work_order['work_order_number']); ?></td>
                                                <td>
                                                    <?php 
                                                    echo htmlspecialchars(
                                                        $work_order['year'] . ' ' . 
                                                        $work_order['make'] . ' ' . 
                                                        $work_order['model']
                                                    ); 
                                                    if ($work_order['unit_number']) {
                                                        echo '<br><small class="text-muted">Unit #' . 
                                                             htmlspecialchars($work_order['unit_number']) . 
                                                             '</small>';
                                                    }
                                                    ?>
                                                </td>
                                                <td>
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
                        <a href="invoices.php?customer_id=<?php echo $customer_id; ?>" class="btn btn-outline-secondary btn-sm">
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
                                            <th>Vehicle</th>
                                            <th>Amount</th>
                                            <th>Status</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($recent_invoices as $invoice): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($invoice['invoice_number']); ?></td>
                                                <td><?php echo htmlspecialchars($invoice['work_order_number']); ?></td>
                                                <td>
                                                    <?php 
                                                    echo htmlspecialchars(
                                                        $invoice['year'] . ' ' . 
                                                        $invoice['make'] . ' ' . 
                                                        $invoice['model']
                                                    ); 
                                                    if ($invoice['unit_number']) {
                                                        echo '<br><small class="text-muted">Unit #' . 
                                                             htmlspecialchars($invoice['unit_number']) . 
                                                             '</small>';
                                                    }
                                                    ?>
                                                </td>
                                                <td>$<?php echo number_format($invoice['total_amount'], 2); ?></td>
                                                <td>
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
            </div>
        </div>
    </div>

<?php include 'includes/footer.php'; ?> 