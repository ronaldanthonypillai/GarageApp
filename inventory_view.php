<?php
require_once 'includes/init.php';
require_once 'includes/session_config.php';
require_once 'includes/auth_check.php';
require_once 'config/database.php';

// Validate and get inventory ID
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: inventory.php');
    exit;
}

$inventory_id = (int)$_GET['id'];

// Determine where the user came from for the back button
$return_to = isset($_GET['return_to']) ? $_GET['return_to'] : 'inventory';
$back_url = 'inventory.php';
$back_text = 'Back to Inventory';

if ($return_to === 'lot_history' && isset($_GET['part_id'])) {
    $back_url = 'inventory_lot_history.php?part_id=' . urlencode($_GET['part_id']);
    $back_text = 'Back to Lot History';
}

// Fetch inventory item details
$stmt = $conn->prepare("
    SELECT i.*, 
           COALESCE(i.is_active, 1) as is_active,
           COUNT(DISTINCT t.transaction_id) as transaction_count,
           SUM(CASE WHEN t.transaction_type = 'in' THEN t.quantity ELSE -t.quantity END) as total_movement
    FROM inventory i
    LEFT JOIN inventory_transactions t ON i.inventory_id = t.inventory_id
    WHERE i.inventory_id = ?
    GROUP BY i.inventory_id
");

$stmt->execute([$inventory_id]);
$item = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$item) {
    header('Location: inventory.php');
    exit;
}

// Get recent transactions
$stmt = $conn->prepare("
    SELECT t.*, u.username as created_by_user
    FROM inventory_transactions t
    LEFT JOIN users u ON t.created_by = u.user_id
    WHERE t.inventory_id = ?
    ORDER BY t.created_at DESC
    LIMIT 10
");
$stmt->execute([$inventory_id]);
$transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get defective items log
$defective_stmt = $conn->prepare("
    SELECT 
        t.transaction_date, 
        t.quantity, 
        t.notes, 
        t.transaction_type,
        u.username as marked_by_user,
        i.lot_number
    FROM inventory_transactions t
    LEFT JOIN users u ON t.created_by = u.user_id
    LEFT JOIN inventory i ON t.inventory_id = i.inventory_id
    WHERE t.inventory_id = :inventory_id 
      AND t.document_type = 'Stock Adjustment' 
      AND (t.transaction_type = 'out' OR (t.transaction_type = 'in' AND t.notes LIKE '%REVERSED:%'))
    ORDER BY t.transaction_date DESC, t.created_at DESC
");
$defective_stmt->bindParam(':inventory_id', $inventory_id, PDO::PARAM_INT);
$defective_stmt->execute();
$defective_items_log = $defective_stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventory Details: <?php echo htmlspecialchars($item['part_name_number']); ?> - Diesel Garage</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
    <?php include 'includes/navbar.php'; ?>

<style>
    .info-card {
        border: none;
        border-radius: 8px;
        box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        margin-bottom: 20px;
    }
    
    .info-card .card-header {
        border-radius: 8px 8px 0 0;
        font-weight: 600;
    }
    
    .stat-box {
        background: #f8f9fa;
        padding: 15px;
        border-radius: 6px;
        text-align: center;
    }
    
    .stat-value {
        font-size: 1.5rem;
        font-weight: bold;
        margin: 0;
    }
    
    .status-badge {
        font-size: 0.875rem;
        padding: 0.5rem 0.75rem;
    }
    
    .qr-code-container {
        text-align: center;
        padding: 20px;
    }
    
    .qr-code-container img {
        max-width: 150px;
        border: 2px solid #dee2e6;
        border-radius: 8px;
        padding: 10px;
        background: white;
    }
    
    .table-row-spacing {
        height: 45px;
        vertical-align: middle;
    }
    
    .defective-section {
        margin-top: 2rem;
    }
    
    /* Styles for reversed transactions */
    .table-warning {
        --bs-table-bg: #fff3cd;
        border-left: 4px solid #ffc107;
    }
    
    .text-decoration-line-through {
        text-decoration: line-through;
        opacity: 0.7;
    }
    
    .reversed-transaction {
        background-color: rgba(255, 193, 7, 0.1);
        border-left: 3px solid #ffc107;
    }
    
    .defective-log-status {
        font-size: 0.75rem;
        font-weight: 600;
    }
    
    /* Media Container Styling */
    .media-container {
        display: flex;
        justify-content: center;
        align-items: center;
        min-height: 200px;
        border: 1px solid #dee2e6;
        border-radius: 8px;
        padding: 15px;
        background-color: #f8f9fa;
    }
    
    /* Product Image and QR Code - Same Size */
    .product-image, .qr-code-image {
        width: 250px;
        height: 250px;
        object-fit: contain;
        border: 2px solid #dee2e6;
        border-radius: 8px;
        padding: 10px;
        background-color: white;
        box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    }
    
    /* No Image Placeholder */
    .no-image-placeholder {
        text-align: center;
        padding: 40px 20px;
        color: #6c757d;
    }
</style>

<div class="container-fluid mt-4">
    <!-- Back button and actions -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2>
                <i class="bi bi-box-seam me-2"></i>Inventory Details
                <span class="badge bg-primary ms-2 fs-6">Part ID: <?php echo htmlspecialchars($item['part_id']); ?></span>
            </h2>
        </div>
        <div class="btn-group">
            <a href="inventory_edit.php?id=<?php echo $inventory_id; ?>&return_to=<?php echo urlencode($return_to); ?><?php echo isset($_GET['part_id']) ? '&part_id=' . urlencode($_GET['part_id']) : ''; ?>" class="action-button btn btn-warning">
                <i class="bi bi-pencil"></i> Edit
            </a>
            <a href="<?php echo $back_url; ?>" class="action-button btn btn-secondary">
                <i class="bi bi-arrow-left"></i> <?php echo $back_text; ?>
            </a>
        </div>
    </div>

    <div class="row">
        <!-- Main Info -->
        <div class="col-md-8">
            <div class="info-card">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0">Item Details</h5>
                </div>
                <div class="card-body">
                    <!-- Part Numbers Row -->
                    <div class="row mb-4">
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Part Name/Number</label>
                            <p class="mb-0"><?php echo htmlspecialchars($item['part_name_number']); ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Manufacturer's Part Number</label>
                            <p class="mb-0"><?php echo htmlspecialchars($item['manufacturer_part_number'] ?? '-'); ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Supplier's Part Number</label>
                            <p class="mb-0"><?php echo htmlspecialchars($item['supplier_part_number'] ?? '-'); ?></p>
                        </div>
                    </div>

                    <!-- Descriptions Row -->
                    <div class="row">
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Part Description</label>
                            <p class="mb-0"><?php echo nl2br(htmlspecialchars($item['description'] ?? '-')); ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Purchase Description</label>
                            <p class="mb-0"><?php echo nl2br(htmlspecialchars($item['description_purchase'] ?? '-')); ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Sale Description</label>
                            <p class="mb-0"><?php echo nl2br(htmlspecialchars($item['description_sale'] ?? '-')); ?></p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Financial Information -->
            <div class="info-card">
                <div class="card-header bg-success text-white">
                    <h5 class="mb-0">Financial Information</h5>
                </div>
                <div class="card-body">
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label fw-bold">PO Number</label>
                            <p class="mb-0"><?php echo htmlspecialchars($item['po_number'] ?? 'N/A'); ?></p>
                        </div>
                        <div class="col-md-4">
                            <!-- Empty column for spacing if PO is alone, or can be removed if PO takes col-md-12 -->
                        </div>
                        <div class="col-md-4">
                            <!-- Empty column for spacing -->
                        </div>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Lot Number</label>
                            <p class="mb-0"><?php echo htmlspecialchars($item['lot_number']); ?></p>
                            <small class="text-muted">Auto-generated in format YYYYMMDDNNN</small>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Initial Stock</label>
                            <p class="mb-0"><?php echo number_format($item['initial_quantity']); ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Current Stock</label>
                            <p class="mb-0"><?php echo number_format($item['current_stock']); ?></p>
                        </div>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Unit Cost</label>
                            <p class="mb-0">$<?php echo number_format((float)$item['unit_cost'], 2); ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Sale Price</label>
                            <p class="mb-0">$<?php echo number_format((float)$item['sale_price'], 2); ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Margin</label>
                            <p class="mb-0">
                                <?php
                                if ($item['unit_cost'] > 0 && $item['sale_price'] > 0) {
                                    $margin = (($item['sale_price'] - $item['unit_cost']) / $item['sale_price']) * 100;
                                    echo number_format($margin, 1) . '%';
                                } else {
                                    echo '-';
                                }
                                ?>
                            </p>
                        </div>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Purchase Account</label>
                            <p class="mb-3"><?php echo htmlspecialchars($item['purchase_account'] ?? '-'); ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Sales Account</label>
                            <p class="mb-3"><?php echo htmlspecialchars($item['sales_account'] ?? '-'); ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">COGS Account</label>
                            <p class="mb-3"><?php echo htmlspecialchars($item['cogs_account'] ?? '-'); ?></p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Recent Transactions -->
            <div class="info-card">
                <div class="card-header bg-dark text-white">
                    <h5 class="mb-0">Recent Transactions</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <?php
                        // Get associated work orders where this product was used
                        $work_orders_query = "
                            SELECT 
                                wo.work_order_id,
                                wo.work_order_number,
                                wo.status,
                                wo.created_at,
                                c.name as customer_name,
                                v.unit_number,
                                rip.quantity,
                                ri.name as repair_item_name
                            FROM work_orders wo
                            JOIN customers c ON wo.customer_id = c.customer_id
                            JOIN vehicles v ON wo.vehicle_id = v.vehicle_id
                            JOIN work_order_repair_items wori ON wo.work_order_id = wori.work_order_id
                            JOIN repair_items ri ON wori.repair_item_id = ri.repair_item_id
                            JOIN repair_item_parts rip ON ri.repair_item_id = rip.repair_item_id
                            WHERE rip.inventory_id = ?
                            ORDER BY wo.created_at DESC
                            LIMIT 10
                        ";
                        $stmt = $conn->prepare($work_orders_query);
                        $stmt->execute([$inventory_id]);
                        $associated_work_orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
                        ?>

                        <?php if (empty($associated_work_orders)): ?>
                            <div class="text-center text-muted py-4">
                                <i class="bi bi-clipboard-check display-4"></i>
                                <p class="mt-2">No work orders using this product found.</p>
                            </div>
                        <?php else: ?>
                            <table class="table table-hover table-striped">
                                <thead>
                                    <tr>
                                        <th>WO #</th>
                                        <th>Customer</th>
                                        <th>Vehicle</th>
                                        <th>Repair Item</th>
                                        <th>Qty Used</th>
                                        <th>Status</th>
                                        <th>Date</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($associated_work_orders as $wo): ?>
                                    <tr>
                                        <td>
                                            <a href="work_order_view.php?id=<?php echo $wo['work_order_id']; ?>" class="text-decoration-none">
                                                <?php echo htmlspecialchars($wo['work_order_number']); ?>
                                            </a>
                                        </td>
                                        <td><?php echo htmlspecialchars($wo['customer_name']); ?></td>
                                        <td><?php echo htmlspecialchars($wo['unit_number']); ?></td>
                                        <td><?php echo htmlspecialchars($wo['repair_item_name']); ?></td>
                                        <td><?php echo $wo['quantity']; ?></td>
                                        <td>
                                            <span class="badge <?php 
                                                echo match($wo['status']) {
                                                    'Open' => 'bg-primary',      // #0d6efd - Blue (white text)
                                                    'Scheduled' => 'bg-info text-dark',    // #0dcaf0 - Cyan (black text)
                                                    'In Progress' => 'bg-warning text-dark',  // #ffc107 - Yellow (black text)
                                                    'Completed' => 'bg-success', // #198754 - Green (white text)
                                                    'Invoiced' => 'bg-secondary',// #6c757d - Gray (white text)
                                                    'Cancelled' => 'bg-danger',  // #dc3545 - Red (white text)
                                                    default => 'bg-secondary'    // #6c757d - Gray (white text)
                                                };
                                            ?>">
                                                <?php echo htmlspecialchars($wo['status']); ?>
                                            </span>
                                        </td>
                                        <td><?php echo date('Y-m-d', strtotime($wo['created_at'])); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Defective Item Log/Rev Transactions -->
            <div class="info-card">
                <div class="card-header bg-danger text-white">
                    <h5 class="mb-0"><i class="bi bi-exclamation-triangle-fill me-2"></i>Defective Item Log/Rev Transactions</h5>
                </div>
                <div class="card-body">
                    <?php if (empty($defective_items_log)): ?>
                        <div class="text-center text-muted py-4">
                            <i class="bi bi-shield-x display-4"></i>
                            <p class="mt-2">No defective items recorded for this part.</p>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover">
                                <thead class="table-light">
                                    <tr>
                                        <th>Date Marked</th>
                                        <th>Lot Number</th>
                                        <th class="text-center">Quantity</th>
                                        <th>Defect Description</th>
                                        <th>Marked By</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($defective_items_log as $log_entry): ?>
                                        <?php 
                                        // Check if this is a reversed transaction
                                        $is_reversed = (strpos($log_entry['notes'], 'REVERSED:') !== false);
                                        $row_class = $is_reversed ? 'table-warning' : '';
                                        
                                        // Extract description from notes
                                        $notes_parts = explode(' | ', $log_entry['notes'], 2);
                                        $description = count($notes_parts) > 1 ? $notes_parts[1] : $log_entry['notes'];
                                        
                                        // Remove REVERSED: prefix for display
                                        if ($is_reversed) {
                                            $description = str_replace('REVERSED: ', '', $description);
                                        }
                                        ?>
                                        <tr class="<?php echo $row_class; ?>">
                                            <td><?php echo htmlspecialchars(date('M j, Y', strtotime($log_entry['transaction_date']))); ?></td>
                                            <td><?php echo htmlspecialchars($log_entry['lot_number'] ?? 'N/A'); ?></td>
                                            <td class="text-center">
                                                <?php if ($is_reversed): ?>
                                                    <span class="text-decoration-line-through"><?php echo htmlspecialchars($log_entry['quantity']); ?></span>
                                                <?php else: ?>
                                                    <?php echo htmlspecialchars($log_entry['quantity']); ?>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($is_reversed): ?>
                                                    <span class="text-decoration-line-through"><?php echo htmlspecialchars($description); ?></span>
                                                <?php else: ?>
                                                    <?php echo htmlspecialchars($description); ?>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo htmlspecialchars($log_entry['marked_by_user'] ?? 'N/A'); ?></td>
                                            <td>
                                                <?php if ($is_reversed): ?>
                                                    <span class="badge bg-warning text-dark">Reversed</span>
                                                <?php else: ?>
                                                    <span class="badge bg-danger">Defective</span>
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

        <!-- Side Panel -->
        <div class="col-md-4">
            <!-- Stock Information -->
            <div class="info-card">
                <div class="card-header bg-warning text-dark">
                    <h5 class="mb-0">Stock Information</h5>
                </div>
                <div class="card-body">
                    <?php
                    // Get total stock across all entries with same part_id
                    $stmt = $conn->prepare("
                        SELECT SUM(current_stock) as total_stock
                        FROM inventory
                        WHERE part_id = ?
                    ");
                    $stmt->execute([$item['part_id']]);
                    $total_stock = $stmt->fetch(PDO::FETCH_ASSOC)['total_stock'];
                    
                    // Check if this specific lot has been transaction reversed
                    $check_reversed_stmt = $conn->prepare("
                        SELECT COUNT(*) as reversed_count 
                        FROM inventory_transactions 
                        WHERE inventory_id = ? AND notes LIKE '%REVERSED:%'
                    ");
                    $check_reversed_stmt->execute([$inventory_id]);
                    $reversed_result = $check_reversed_stmt->fetch(PDO::FETCH_ASSOC);
                    $is_lot_reversed = ($reversed_result['reversed_count'] > 0 && $item['current_stock'] == 0);
                    ?>
                    <div class="row g-3">
                        <div class="col-6">
                            <div class="stat-box">
                                <h6 class="text-muted mb-2">Total Current Stock</h6>
                                <div class="stat-value <?php echo $total_stock <= $item['min_reorder_point'] ? 'text-danger' : 'text-success'; ?>">
                                    <?php echo number_format($total_stock); ?>
                                </div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="stat-box">
                                <h6 class="text-muted mb-2">Minimum Reorder Point</h6>
                                <div class="stat-value">
                                    <?php echo number_format($item['min_reorder_point']); ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <?php if ($is_lot_reversed): ?>
                        <div class="alert alert-warning mt-3 mb-0">
                            <i class="bi bi-exclamation-triangle me-2"></i>
                            <strong>Transaction Reversed:</strong> This lot has been reversed and stock set to zero.
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Media -->
            <div class="info-card">
                <div class="card-header bg-secondary text-white">
                    <h5 class="mb-0">Media</h5>
                </div>
                <div class="card-body">
                    <!-- Product Image -->
                    <div class="mb-4">
                        <label class="form-label fw-bold">Product Image</label>
                        <div class="media-container">
                            <?php if (!empty($item['picture_url'])): ?>
                                <img src="<?php echo htmlspecialchars($item['picture_url']); ?>" 
                                     alt="Product Image" 
                                     class="img-fluid product-image">
                            <?php else: ?>
                                <div class="no-image-placeholder">
                                    <i class="bi bi-image text-muted display-4"></i>
                                    <p class="text-muted mt-2">No image available</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- QR Code -->
                    <div>
                        <label class="form-label fw-bold">QR Code</label>
                        <div class="media-container">
                            <?php if (!empty($item['qr_code'])): ?>
                                <div class="text-center">
                                    <img src="<?php echo htmlspecialchars($item['qr_code']); ?>" 
                                         alt="QR Code" 
                                         class="img-fluid qr-code-image mb-3">
                                    <div class="qr-info small text-muted">
                                        <p class="mb-1">QR Code Information:</p>
                                        <ul class="list-unstyled">
                                            <li><strong>Part ID:</strong> <?php echo htmlspecialchars($item['part_id']); ?></li>
                                        </ul>
                                    </div>
                                </div>
                            <?php else: ?>
                                <div class="no-image-placeholder">
                                    <i class="bi bi-qr-code text-muted display-4"></i>
                                    <p class="text-muted mt-2">No QR code available</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        // Initialize any Bootstrap components here if needed
        var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'))
        var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl)
        });
    });
</script>
</body>
</html> 