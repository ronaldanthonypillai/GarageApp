<?php
require_once 'includes/init.php';
require_once 'includes/session_config.php';
require_once 'includes/auth_check.php';
require_once 'config/database.php';

// Validate and get part_id from GET parameter
if (!isset($_GET['part_id']) || empty(trim($_GET['part_id']))) {
    $_SESSION['error_message'] = 'Part ID is missing.';
    header('Location: inventory.php');
    exit;
}

$part_id = trim($_GET['part_id']);

// Get pagination parameters
$page = intval($_GET['page'] ?? 1);
$per_page = intval($_GET['per_page'] ?? 10);
$offset = ($page - 1) * $per_page;

// Check if we need to highlight a specific lot (from edit redirect)
$highlight_lot_id = isset($_GET['highlight_lot']) ? intval($_GET['highlight_lot']) : null;

// Helper function for pagination URLs
function getPaginationUrl($page) {
    $params = $_GET;
    $params['page'] = $page;
    return 'inventory_lot_history.php?' . http_build_query($params);
}

// Count total lots for pagination
$count_stmt = $conn->prepare("
    SELECT COUNT(*) as total
    FROM inventory i
    WHERE i.part_id = :part_id
");
$count_stmt->bindParam(':part_id', $part_id, PDO::PARAM_STR);
$count_stmt->execute();
$total_count = $count_stmt->fetch(PDO::FETCH_ASSOC)['total'];

// Fetch inventory lots for the given part_id with pagination
// Also fetch part_name_number for the heading from one of the entries
$stmt = $conn->prepare("
    SELECT i.*, 
           DATE_FORMAT(i.created_at, '%Y-%m-%d %H:%i:%s') as formatted_created_at
    FROM inventory i
    WHERE i.part_id = :part_id
    ORDER BY i.created_at DESC
    LIMIT :limit OFFSET :offset
");
$stmt->bindParam(':part_id', $part_id, PDO::PARAM_STR);
$stmt->bindParam(':limit', $per_page, PDO::PARAM_INT);
$stmt->bindParam(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$lots = $stmt->fetchAll(PDO::FETCH_ASSOC);

$part_name_number_display = '';
if (!empty($lots)) {
    $part_name_number_display = htmlspecialchars($lots[0]['part_name_number']);
} else {
    // Attempt to get part name if no lots exist (e.g. part was defined but never had stock)
    // This is less likely if part_id comes from inventory.php which lists existing items
    $name_stmt = $conn->prepare("SELECT part_name_number FROM inventory WHERE part_id = :part_id LIMIT 1");
    $name_stmt->bindParam(':part_id', $part_id, PDO::PARAM_STR);
    $name_stmt->execute();
    $name_result = $name_stmt->fetch(PDO::FETCH_ASSOC);
    if ($name_result) {
        $part_name_number_display = htmlspecialchars($name_result['part_name_number']);
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lot History: <?php echo htmlspecialchars($part_id); ?> - Diesel Garage</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <style>
        .highlight-updated-lot {
            background-color: #fff3cd !important;
            animation: highlightPulse 2s ease-in-out;
        }
        
        @keyframes highlightPulse {
            0% { background-color: #fff3cd; }
            50% { background-color: #ffeaa7; }
            100% { background-color: #fff3cd; }
        }
        
        .highlight-updated-lot:hover {
            background-color: #ffeaa7 !important;
        }
    </style>
<!-- Add CSRF token meta tag -->
<meta name="csrf-token" content="<?php echo $_SESSION['csrf_token']; ?>">
</head>
<body>
    <?php include 'includes/navbar.php'; ?>

<div class="container-fluid mt-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2>
                <i class="bi bi-list-ol me-2"></i>Lot History for Part: 
                <span class="text-primary"><?php echo htmlspecialchars($part_id); ?></span>
                <?php if (!empty($part_name_number_display)): ?>
                    <span class="fs-5 text-muted"> (<?php echo $part_name_number_display; ?>)</span>
                <?php endif; ?>
            </h2>
        </div>
        <a href="inventory.php" class="btn btn-secondary">
            <i class="bi bi-arrow-left me-2"></i>Back to Inventory
        </a>
    </div>

    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <div class="card shadow-sm">
        <div class="card-body">
            <?php if (empty($lots)): ?>
                <div class="text-center text-muted py-5">
                    <i class="bi bi-box-seam display-4"></i>
                    <p class="mt-3 fs-5">No inventory lots found for Part ID: <?php echo htmlspecialchars($part_id); ?></p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table id="lotHistoryTable" class="table table-hover align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Lot Number</th>
                                <th>PO Number</th>
                                <th class="text-end">Initial Stock</th>
                                <th class="text-end">Current Stock</th>
                                <th class="text-end">Unit Cost</th>
                                <th class="text-end">Sale Price</th>
                                <th>Stock Status</th>
                                <th>Created Date/Time</th>
                                <th class="text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($lots as $lot): ?>
                                <tr class="<?php echo ($highlight_lot_id && $highlight_lot_id == $lot['inventory_id']) ? 'highlight-updated-lot' : ''; ?>" 
                                    data-lot-id="<?php echo $lot['inventory_id']; ?>">
                                    <td><?php echo htmlspecialchars($lot['lot_number']); ?></td>
                                    <td><?php echo htmlspecialchars($lot['po_number'] ?? 'N/A'); ?></td>
                                    <td class="text-end"><?php echo number_format($lot['initial_quantity']); ?></td>
                                    <td class="text-end"><?php echo number_format($lot['current_stock']); ?></td>
                                    <td class="text-end">$<?php echo number_format((float)$lot['unit_cost'], 2); ?></td>
                                    <td class="text-end">$<?php echo number_format((float)($lot['sale_price'] ?? 0), 2); ?></td>
                                    <td>
                                        <?php 
                                        // Check if this lot has been transaction reversed
                                        $check_reversed_stmt = $conn->prepare("
                                            SELECT COUNT(*) as reversed_count 
                                            FROM inventory_transactions 
                                            WHERE inventory_id = ? AND notes LIKE '%REVERSED:%'
                                        ");
                                        $check_reversed_stmt->execute([$lot['inventory_id']]);
                                        $reversed_result = $check_reversed_stmt->fetch(PDO::FETCH_ASSOC);
                                        $is_reversed = ($reversed_result['reversed_count'] > 0 && $lot['current_stock'] == 0);
                                        
                                        if ($is_reversed) {
                                            echo '<span class="badge bg-warning text-dark">Transaction Reversed</span>';
                                        } elseif ($lot['current_stock'] == 0) {
                                            echo '<span class="badge bg-secondary">Depleted</span>';
                                        } elseif ($lot['current_stock'] > 0) {
                                            echo '<span class="badge bg-success">In Stock</span>';
                                        }
                                        ?>
                                    </td>
                                    <td><?php echo $lot['formatted_created_at']; ?></td>
                                    <td class="text-center">
                                        <div class="btn-group">
                                            <a href="inventory_view.php?id=<?php echo $lot['inventory_id']; ?>&return_to=lot_history&part_id=<?php echo urlencode($lot['part_id']); ?>" 
                                               class="btn btn-sm btn-outline-primary" 
                                               data-bs-toggle="tooltip" 
                                               title="View">
                                                <i class="bi bi-eye"></i>
                                            </a>
                                            <a href="inventory_edit.php?id=<?php echo $lot['inventory_id']; ?>&return_to=lot_history&part_id=<?php echo urlencode($lot['part_id']); ?>" 
                                               class="btn btn-sm btn-outline-warning" 
                                               data-bs-toggle="tooltip" 
                                               title="Edit">
                                                <i class="bi bi-pencil"></i>
                                            </a>
                                            <a href="inventory_add.php?clone_id=<?php echo $lot['inventory_id']; ?>&return_to=lot_history&part_id=<?php echo urlencode($lot['part_id']); ?>" 
                                               class="btn btn-sm btn-outline-info" 
                                               data-bs-toggle="tooltip" 
                                               title="Clone & Add New Item">
                                                <i class="bi bi-files"></i>
                                            </a>
                                            <?php if ($lot['current_stock'] > 0): ?>
                                            <button type="button" 
                                                    class="btn btn-sm btn-outline-danger" 
                                                    data-bs-toggle="tooltip" 
                                                    title="Mark Defective/Reverse Transaction"
                                                    onclick="openAdjustStockModal('<?php echo $lot['inventory_id']; ?>', '<?php echo htmlspecialchars($lot['part_id']); ?>', '<?php echo htmlspecialchars($lot['part_name_number']); ?>', <?php echo (float)($lot['current_stock'] ?? 0); ?>, '<?php echo htmlspecialchars($lot['lot_number'] ?? ''); ?>')"> 
                                                <i class="bi bi-exclamation-triangle"></i>
                                            </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- Pagination Controls -->
                <?php if (!empty($lots)): ?>
                <div class="d-flex justify-content-between align-items-center mt-3">
                    <div>
                        <label for="rowsPerPage" class="me-2">Rows per page:</label>
                        <select id="rowsPerPage" class="form-select form-select-sm d-inline-block w-auto">
                            <option value="10" <?php echo $per_page == 10 ? 'selected' : ''; ?>>10</option>
                            <option value="25" <?php echo $per_page == 25 ? 'selected' : ''; ?>>25</option>
                            <option value="50" <?php echo $per_page == 50 ? 'selected' : ''; ?>>50</option>
                            <option value="100" <?php echo $per_page == 100 ? 'selected' : ''; ?>>100</option>
                        </select>
                    </div>
                    <div class="d-flex align-items-center">
                        <span id="paginationInfo" class="me-3">
                            <?php
                            $start = min(($page - 1) * $per_page + 1, $total_count);
                            $end = min($page * $per_page, $total_count);
                            echo "$start-$end of $total_count";
                            ?>
                        </span>
                        <a href="<?php echo getPaginationUrl($page - 1); ?>" 
                           class="btn btn-outline-secondary btn-sm me-2 <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                            <i class="bi bi-chevron-left"></i>
                        </a>
                        <a href="<?php echo getPaginationUrl($page + 1); ?>" 
                           class="btn btn-outline-secondary btn-sm <?php echo ($page * $per_page) >= $total_count ? 'disabled' : ''; ?>">
                            <i class="bi bi-chevron-right"></i>
                        </a>
                    </div>
                </div>
                <?php endif; ?>
                <!-- End Pagination Controls -->
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Toast Container for Notifications -->
<div class="toast-container position-fixed bottom-0 end-0 p-3"></div>

<!-- Adjust Stock Modal -->
<div class="modal fade" id="adjustStockModal" tabindex="-1" aria-labelledby="adjustStockModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="adjustStockModalLabel">Mark Defective/Reverse Transaction</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="adjustStockForm">
                    <input type="hidden" id="inventory_id" name="inventory_id">
                    <input type="hidden" id="part_id" name="part_id">

                    <div class="mb-3">
                        <label class="form-label">Part Name/Number</label>
                        <p id="part_name_display" class="form-control-plaintext"></p>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Lot Number</label>
                        <p id="lot_number_display" class="form-control-plaintext"></p>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Current Stock Available</label>
                        <p id="current_stock_display" class="form-control-plaintext"></p>
                    </div>

                    <div class="mb-3">
                        <label for="adjustment_action" class="form-label">Action</label>
                        <select class="form-control" id="adjustment_action" name="adjustment_action" required onchange="handleActionChange()">
                            <option value="mark_defective">Mark as Defective</option>
                            <option value="reverse_defective">Reverse Defective Transaction</option>
                        </select>
                    </div>

                    <div class="mb-3" id="quantity_section">
                        <label for="quantity" class="form-label">Number of Defective Items</label>
                        <input type="number" class="form-control" id="quantity" name="quantity" min="1" required>
                        <div class="invalid-feedback">
                            Quantity must be positive and not greater than available stock.
                        </div>
                    </div>

                    <input type="hidden" name="adjustment_type" value="Stock Adjustment">

                    <div class="mb-3">
                        <label for="notes" class="form-label">Description</label>
                        <textarea class="form-control" id="notes" name="notes" rows="3" required placeholder="Please describe the defect or reason for reversal..."></textarea>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="confirmAdjustBtn">Mark as Defective</button>
            </div>
        </div>
    </div>
</div>

<script>
// Open adjust stock modal
function openAdjustStockModal(inventoryId, partId, partName, currentStock, lotNumber) {
    // Set values in the modal
    document.getElementById('inventory_id').value = inventoryId;
    document.getElementById('part_id').value = partId;
    document.getElementById('part_name_display').textContent = partName;
    document.getElementById('lot_number_display').textContent = lotNumber;
    document.getElementById('current_stock_display').textContent = currentStock;
    
    // Reset form to default state
    document.getElementById('adjustment_action').value = 'mark_defective';
    document.getElementById('quantity_section').style.display = 'block';
    document.getElementById('quantity').required = true;
    
    // Set max value for quantity
    document.getElementById('quantity').max = currentStock;
    document.getElementById('quantity').value = '';
    
    // Reset button text
    document.getElementById('confirmAdjustBtn').textContent = 'Mark as Defective';
    
    // Reset modal title
    document.getElementById('adjustStockModalLabel').textContent = 'Mark Defective/Reverse Transaction';
    
    // Show the modal
    const modal = new bootstrap.Modal(document.getElementById('adjustStockModal'));
    modal.show();
}

// Handle action dropdown change
function handleActionChange() {
    const action = document.getElementById('adjustment_action').value;
    const quantitySection = document.getElementById('quantity_section');
    const quantityInput = document.getElementById('quantity');
    const confirmBtn = document.getElementById('confirmAdjustBtn');
    const modalTitle = document.getElementById('adjustStockModalLabel');
    const currentStock = parseInt(document.getElementById('current_stock_display').textContent);
    const notesField = document.getElementById('notes');
    
    if (action === 'reverse_defective') {
        // Hide quantity section and set to current stock to make it zero
        quantitySection.style.display = 'none';
        quantityInput.value = currentStock; // This will be used to set stock to 0
        quantityInput.required = false;
        confirmBtn.textContent = 'Reverse Transaction';
        confirmBtn.className = 'btn btn-warning';
        modalTitle.textContent = 'Reverse Defective Transaction';
        notesField.placeholder = 'Please describe the reason for reversal...';
    } else {
        // Show quantity section for normal defective marking
        quantitySection.style.display = 'block';
        quantityInput.value = '';
        quantityInput.required = true;
        confirmBtn.textContent = 'Mark as Defective';
        confirmBtn.className = 'btn btn-danger';
        modalTitle.textContent = 'Mark Items as Defective';
        notesField.placeholder = 'Please describe the defect...';
    }
}

// Adjust stock function
function adjustStock() {
    const form = document.getElementById('adjustStockForm');
    const action = document.getElementById('adjustment_action').value;
    const quantity = parseInt(document.getElementById('quantity').value);
    const currentStock = parseInt(document.getElementById('current_stock_display').textContent);
    
    // Validation
    if (!form.checkValidity()) {
        form.classList.add('was-validated');
        return;
    }
    
    if (action === 'mark_defective' && (quantity <= 0 || quantity > currentStock)) {
        document.getElementById('quantity').classList.add('is-invalid');
        return;
    }
    
    // Get form data
    const formData = new FormData(form);
    formData.append('csrf_token', document.querySelector('meta[name="csrf-token"]').content);
    
    // Show loading state
    const confirmBtn = document.getElementById('confirmAdjustBtn');
    const originalText = confirmBtn.textContent;
    confirmBtn.disabled = true;
    confirmBtn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Processing...';
    
    // Submit form
    fetch('api/adjust_inventory.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            // Close modal
            bootstrap.Modal.getInstance(document.getElementById('adjustStockModal')).hide();
            
            // Show success message
            Swal.fire({
                icon: 'success',
                title: 'Success',
                text: data.message || 'Items marked as defective successfully',
                timer: 1500,
                showConfirmButton: false
            }).then(() => {
                // Reload page to reflect changes
                window.location.reload();
            });
        } else {
            throw new Error(data.message || 'Error marking items as defective');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        Swal.fire({
            icon: 'error',
            title: 'Error',
            text: error.message || 'An unexpected error occurred'
        });
    })
    .finally(() => {
        // Reset button state
        confirmBtn.disabled = false;
        confirmBtn.textContent = originalText;
    });
}

// Setup adjust stock form validation and submission when document is ready
document.addEventListener('DOMContentLoaded', function() {
    document.getElementById('confirmAdjustBtn').addEventListener('click', function() {
        adjustStock();
    });
    
    // Handle rows per page change
    const rowsPerPageSelect = document.getElementById('rowsPerPage');
    if (rowsPerPageSelect) {
        rowsPerPageSelect.addEventListener('change', function() {
            const perPage = this.value;
            let url = new URL(window.location.href);
            url.searchParams.set('per_page', perPage);
            url.searchParams.set('page', '1'); // Reset to first page when changing rows per page
            window.location.href = url.toString();
        });
    }
    
    // Handle highlighting of updated lot
    const urlParams = new URLSearchParams(window.location.search);
    const highlightLotId = urlParams.get('highlight_lot');
    
    if (highlightLotId) {
        // Remove highlight on any click or interaction
        document.addEventListener('click', function() {
            removeHighlight();
        }, { once: true });
        
        // Remove highlight on page refresh/reload
        window.addEventListener('beforeunload', function() {
            removeHighlight();
        });
        
        // Scroll to highlighted lot if it exists
        const highlightedRow = document.querySelector(`tr[data-lot-id="${highlightLotId}"]`);
        if (highlightedRow) {
            highlightedRow.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    }
    
    function removeHighlight() {
        const highlightedRows = document.querySelectorAll('.highlight-updated-lot');
        highlightedRows.forEach(row => {
            row.classList.remove('highlight-updated-lot');
        });
        
        // Remove highlight parameter from URL without page reload
        const url = new URL(window.location.href);
        url.searchParams.delete('highlight_lot');
        window.history.replaceState({}, '', url.toString());
    }
});
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</body>
</html> 