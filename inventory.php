<?php
// Start session explicitly before anything else
session_start();
    
require_once 'includes/init.php';
require_once 'includes/session_config.php';
require_once 'includes/auth_check.php';
require_once 'config/database.php';

// Get filter parameters
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$stock_status = isset($_GET['stock_status']) ? $_GET['stock_status'] : '';
$archive_status = isset($_GET['archive_status']) ? $_GET['archive_status'] : 'active';
$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
$per_page = isset($_GET['per_page']) ? intval($_GET['per_page']) : 10;
$offset = ($page - 1) * $per_page;

// Check if we need to highlight a specific inventory item (from edit redirect)
$highlight_inventory_id = isset($_GET['highlight_inventory']) ? intval($_GET['highlight_inventory']) : null;

// Check if this is an AJAX request
$isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest';

    // Get latest inventory IDs for each part_id
    $subquery = "
        SELECT MAX(inventory_id) as max_id
        FROM inventory
        GROUP BY part_id
    ";
    
    $query = "
    SELECT SQL_CALC_FOUND_ROWS 
            i.*,
            COALESCE(i.is_active, 1) as is_active,
            COUNT(DISTINCT t.transaction_id) as transaction_count,
        its.total_stock
        FROM inventory i
        LEFT JOIN inventory_transactions t ON i.inventory_id = t.inventory_id
    LEFT JOIN (
        SELECT part_id, SUM(current_stock) as total_stock
        FROM inventory
        GROUP BY part_id
    ) its ON its.part_id = i.part_id
    WHERE i.inventory_id IN ($subquery)
";
$params = [];

// Archive status filter
if ($archive_status === 'active') {
    $query .= " AND i.is_active <=> 1";
} elseif ($archive_status === 'archived') {
    $query .= " AND i.is_active <=> 0";
}

// Stock status filter
if ($stock_status === 'in_stock') {
    $query .= " AND i.current_stock > 0 AND i.current_stock > i.min_reorder_point AND i.is_active <=> 1";
} elseif ($stock_status === 'out_of_stock') {
    $query .= " AND i.current_stock <= 0 AND i.is_active <=> 1";
} elseif ($stock_status === 'low_stock') {
    $query .= " AND i.current_stock > 0 AND i.current_stock <= i.min_reorder_point AND i.is_active <=> 1";
}

// Search filter
if ($search) {
    $query .= " AND (
        i.part_id LIKE ? OR 
        i.part_name_number LIKE ? OR 
        i.description LIKE ? OR 
        i.lot_number LIKE ? OR 
        i.po_number LIKE ?
    )";
    $search_param = "%$search%";
    $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param, $search_param]);
}

$query .= " GROUP BY i.inventory_id ORDER BY i.created_at DESC LIMIT ? OFFSET ?";
$params[] = $per_page;
$params[] = $offset;

// Execute query
    $stmt = $conn->prepare($query);
$stmt->execute($params);
    $parts = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get total count
$totalItems = $conn->query("SELECT FOUND_ROWS()")->fetchColumn();
$totalPages = ceil($totalItems / $per_page);

// If AJAX request, return JSON
if ($isAjax) {
    header('Content-Type: application/json');
    echo json_encode([
        'parts' => $parts,
        'pagination' => [
            'currentPage' => $page,
            'totalPages' => $totalPages,
            'totalItems' => $totalItems,
            'perPage' => $per_page
        ]
    ]);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventory Management - Diesel Garage</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <!-- Add CSRF token meta tag -->
    <meta name="csrf-token" content="<?php echo $_SESSION['csrf_token']; ?>">
    <style>
        .search-buttons .btn {
            height: 38px;
            border-radius: 0.5rem;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 0.375rem 0.75rem;
            font-weight: 500;
            font-size: 1rem;
            line-height: 1.5;
        }
        .search-buttons {
            display: flex;
            gap: 0.5rem;
        }
        .search-buttons .btn-primary,
        .search-buttons .btn-secondary {
            flex: 1;
            min-width: auto;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            transition: transform 0.3s, box-shadow 0.3s;
        }
        .search-buttons .btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        .btn-primary, .btn-secondary {
            border-radius: 0.5rem;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            transition: transform 0.3s, box-shadow 0.3s;
        }
        .btn-primary:hover, .btn-secondary:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        .loading-spinner {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 2rem;
        }
        .table th {
            background-color: #f8f9fa;
            border-bottom: 2px solid #dee2e6;
        }
        .badge {
            font-size: 0.85rem;
        }
        .btn-group-sm > .btn {
            padding: 0.25rem 0.5rem;
        }
        
        .highlight-updated-inventory {
            background-color: #fff3cd !important;
            animation: highlightPulse 2s ease-in-out;
        }
        
        @keyframes highlightPulse {
            0% { background-color: #fff3cd; }
            50% { background-color: #ffeaa7; }
            100% { background-color: #fff3cd; }
        }
        
        .highlight-updated-inventory:hover {
            background-color: #ffeaa7 !important;
        }
    </style>
</head>
<body>
    <?php include 'includes/navbar.php'; ?>
    <div class="container-fluid mt-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2>Inventory Management</h2>
            <div>
                <!-- <a href="inventory_import.php" class="btn btn-success me-2">
                    <i class="bi bi-file-earmark-excel me-1"></i> Import Inventory
                </a> -->
                <a href="inventory_add.php" class="btn btn-primary">
                    <i class="bi bi-plus-lg me-1"></i> Add Inventory
                </a>
            </div>
        </div>
        <!-- Unified Search and Filters -->
        <div class="card mb-4">
            <div class="card-body">
                <form id="searchForm" class="row g-3 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label">Search</label>
                        <input type="text" class="form-control" id="searchInput" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Search by part ID, name, description, lot number, or PO number">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Stock Status</label>
                        <select class="form-select" id="stockStatusFilter" name="stock_status">
                            <option value="">All</option>
                            <option value="in_stock" <?php echo $stock_status === 'in_stock' ? 'selected' : ''; ?>>In Stock</option>
                            <option value="out_of_stock" <?php echo $stock_status === 'out_of_stock' ? 'selected' : ''; ?>>Out of Stock</option>
                            <option value="low_stock" <?php echo $stock_status === 'low_stock' ? 'selected' : ''; ?>>Low Stock</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Archive Status</label>
                        <select class="form-select" id="archiveStatusFilter" name="archive_status">
                            <option value="all" <?php echo $archive_status === 'all' ? 'selected' : ''; ?>>All</option>
                            <option value="active" <?php echo $archive_status === 'active' ? 'selected' : ''; ?>>Active</option>
                            <option value="archived" <?php echo $archive_status === 'archived' ? 'selected' : ''; ?>>Archived</option>
                        </select>
                    </div>
                    <div class="col-md-2 search-buttons">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-search"></i> Search
                        </button>
                        <button type="button" id="clearFilters" class="btn btn-secondary">
                            <i class="bi bi-x-circle"></i> Clear
                        </button>
                    </div>
                </form>
            </div>
        </div>
        <!-- Message Container -->
        <div id="messageContainer" class="alert d-none mb-4"></div>
        <!-- Main Content -->
        <div class="card">
            <div class="card-body">
                <div class="table-responsive">
                    <table id="inventoryTable" class="table table-hover align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Part ID</th>
                                <th>Lot Number</th>
                                <th>PO Number</th>
                                <th>Part Name/Number</th>
                                <th>Description</th>
                                <th class="text-center">QTY in hand <small class="text-muted">(All lots)</small></th>
                                <th class="text-end">Unit Cost</th>
                                <th class="text-end">Sale Price</th>
                                <th class="text-center">Min. Reorder</th>
                                <th>Stock Status</th>
                                <th>Created Date/Time</th>
                                <th class="text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="inventoryTableBody">
                            <tr>
                                <td colspan="12" class="text-center py-4">
                                    <div class="loading-spinner">
                                        <div class="spinner-border text-primary mb-2" role="status">
                                            <span class="visually-hidden">Loading...</span>
                                        </div>
                                        <p>Loading inventory items...</p>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <!-- Pagination -->
                <div class="d-flex justify-content-between align-items-center mt-3">
                    <div>
                        <label for="perPage" class="me-2">Rows per page:</label>
                        <select id="perPage" class="form-select form-select-sm d-inline-block w-auto">
                            <option value="10" <?php echo $per_page == 10 ? 'selected' : ''; ?>>10</option>
                            <option value="25" <?php echo $per_page == 25 ? 'selected' : ''; ?>>25</option>
                            <option value="50" <?php echo $per_page == 50 ? 'selected' : ''; ?>>50</option>
                            <option value="100" <?php echo $per_page == 100 ? 'selected' : ''; ?>>100</option>
                            </select>
                        </div>
                    <div class="d-flex align-items-center">
                        <span id="paginationInfo" class="me-3"></span>
                        <button id="prevPageBtn" class="btn btn-outline-secondary btn-sm me-2" disabled>
                            <i class="bi bi-chevron-left"></i>
                        </button>
                        <button id="nextPageBtn" class="btn btn-outline-secondary btn-sm" disabled>
                            <i class="bi bi-chevron-right"></i>
                        </button>
                </div>
                </div>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
    let currentPage = <?php echo $page; ?>;
    let perPage = <?php echo $per_page; ?>;
    let totalPages = <?php echo $totalPages; ?>;
    let totalItems = <?php echo $totalItems; ?>;
    let currentSearch = "<?php echo addslashes($search); ?>";
    let currentStockStatus = "<?php echo addslashes($stock_status); ?>";
    let currentArchiveStatus = "<?php echo addslashes($archive_status); ?>";
    let tooltipList = [];
    document.addEventListener('DOMContentLoaded', function() {
        setupEventListeners();
        loadInventoryItems();
    });
    function setupEventListeners() {
        document.getElementById('searchForm').addEventListener('submit', function(e) {
            e.preventDefault();
            currentSearch = document.getElementById('searchInput').value;
            currentStockStatus = document.getElementById('stockStatusFilter').value;
            currentArchiveStatus = document.getElementById('archiveStatusFilter').value;
            currentPage = 1;
            loadInventoryItems();
        });
        document.getElementById('clearFilters').addEventListener('click', function() {
            document.getElementById('searchInput').value = '';
            document.getElementById('stockStatusFilter').value = '';
            document.getElementById('archiveStatusFilter').value = 'active';
            currentSearch = '';
            currentStockStatus = '';
            currentArchiveStatus = 'active';
            currentPage = 1;
            loadInventoryItems();
        });
        document.getElementById('stockStatusFilter').addEventListener('change', function() {
            currentStockStatus = this.value;
            currentPage = 1;
            loadInventoryItems();
        });
        document.getElementById('archiveStatusFilter').addEventListener('change', function() {
            currentArchiveStatus = this.value;
            currentPage = 1;
            loadInventoryItems();
        });
        document.getElementById('perPage').addEventListener('change', function() {
            perPage = parseInt(this.value, 10);
            currentPage = 1;
            loadInventoryItems();
        });
        document.getElementById('prevPageBtn').addEventListener('click', function() {
            if (currentPage > 1) {
                currentPage--;
                loadInventoryItems();
            }
        });
        document.getElementById('nextPageBtn').addEventListener('click', function() {
            if (currentPage < totalPages) {
                currentPage++;
                loadInventoryItems();
            }
        });
    }
    function loadInventoryItems() {
        const tableBody = document.getElementById('inventoryTableBody');
        tableBody.innerHTML = `
            <tr>
                <td colspan="12" class="text-center py-4">
                    <div class="loading-spinner">
                        <div class="spinner-border text-primary mb-2" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                        <p>Loading inventory items...</p>
                    </div>
                </td>
            </tr>`;
        destroyTooltips();
        const url = `inventory.php?page=${currentPage}&per_page=${perPage}&search=${encodeURIComponent(currentSearch)}&stock_status=${encodeURIComponent(currentStockStatus)}&archive_status=${encodeURIComponent(currentArchiveStatus)}`;
        fetch(url, {
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
        .then(response => response.json())
        .then(data => {
            totalPages = data.pagination.totalPages;
            totalItems = data.pagination.totalItems;
            renderInventoryTable(data.parts);
            updatePaginationInfo();
            initializeTooltips();
        })
        .catch(error => {
            console.error('Error loading inventory items:', error);
            tableBody.innerHTML = `
                <tr>
                    <td colspan="12" class="text-center py-4 text-danger">
                        <i class="bi bi-exclamation-triangle fs-1"></i>
                        <p class="mt-3">Error loading inventory items. Please try again.</p>
                    </td>
                </tr>`;
        });
    }
    function renderInventoryTable(parts) {
        const tableBody = document.getElementById('inventoryTableBody');
        tableBody.innerHTML = '';
        if (parts.length === 0) {
            tableBody.innerHTML = `
                <tr>
                    <td colspan="12" class="text-center py-4">
                        <div class="text-muted">
                            <i class="bi bi-box-seam fs-1"></i>
                            <p class="mt-3">No inventory items found</p>
                        </div>
                    </td>
                </tr>`;
            return;
        }
        parts.forEach(part => {
            const row = document.createElement('tr');
            
            // Add highlighting class and data attribute if this item should be highlighted
            const highlightInventoryId = new URLSearchParams(window.location.search).get('highlight_inventory');
            if (highlightInventoryId && parseInt(highlightInventoryId) === part.inventory_id) {
                row.classList.add('highlight-updated-inventory');
            }
            row.setAttribute('data-inventory-id', part.inventory_id);
            
            const totalStock = parseFloat(part.total_stock || 0);
            const minReorder = parseFloat(part.min_reorder_point || 0);
            let statusBadge = '';
            if (!part.is_active) {
                statusBadge = '<span class="badge bg-secondary">Archived</span>';
            } else if (totalStock <= 0) {
                statusBadge = '<span class="badge bg-danger">Out of Stock</span>';
            } else if (totalStock <= minReorder) {
                statusBadge = '<span class="badge bg-warning text-dark">Low Stock</span>';
            } else {
                statusBadge = '<span class="badge bg-success">In Stock</span>';
            }
            row.innerHTML = `
                <td>${escapeHtml(part.part_id || '')}</td>
                <td>${escapeHtml(part.lot_number || '')}</td>
                <td>${escapeHtml(part.po_number || 'N/A')}</td>
                <td>${escapeHtml(part.part_name_number)}</td>
                <td>${escapeHtml(part.description || '')}</td>
                <td class="text-center">${parseFloat(part.total_stock || 0).toLocaleString()}</td>
                <td class="text-end">$${parseFloat(part.unit_cost || 0).toFixed(2)}</td>
                <td class="text-end">$${parseFloat(part.sale_price || 0).toFixed(2)}</td>
                <td class="text-center">${parseFloat(part.min_reorder_point || 0).toLocaleString()}</td>
                <td>${statusBadge}</td>
                <td>${part.created_at ? new Date(part.created_at).toLocaleString('en-US', {
                    year: 'numeric',
                    month: '2-digit',
                    day: '2-digit',
                    hour: '2-digit',
                    minute: '2-digit',
                    hour12: false
                }).replace(',', '') : ''}</td>
                <td class="text-center">
                    <div class="btn-group">
                        <a href="inventory_view.php?id=${part.inventory_id}&return_to=inventory" class="btn btn-sm btn-outline-primary" data-bs-toggle="tooltip" title="View"><i class="bi bi-eye"></i></a>
                        <a href="inventory_edit.php?id=${part.inventory_id}&return_to=inventory" class="btn btn-sm btn-outline-warning" data-bs-toggle="tooltip" title="Edit"><i class="bi bi-pencil"></i></a>
                        <a href="inventory_lot_history.php?part_id=${part.part_id}" class="btn btn-sm btn-outline-secondary" data-bs-toggle="tooltip" title="View All Lots for ${escapeHtml(part.part_id)}"><i class="bi bi-list-ol"></i></a>
                        <a href="inventory_add.php?clone_id=${part.inventory_id}" class="btn btn-sm btn-outline-info" data-bs-toggle="tooltip" title="Clone & Add New Item"><i class="bi bi-files"></i></a>
                        <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="tooltip" title="Mark Defective/Reverse Transaction" onclick="openAdjustStockModal('${part.inventory_id}', '${escapeHtml(part.part_id)}', '${escapeHtml(part.part_name_number)}', ${parseFloat(part.current_stock || 0)}, '${escapeHtml(part.lot_number || '')}')"><i class="bi bi-exclamation-triangle"></i></button>
                        <button type="button" class="btn btn-sm ${part.is_active ? 'btn-outline-secondary' : 'btn-outline-success'}" data-bs-toggle="tooltip" title="${part.is_active ? 'Archive Part' : 'Unarchive Part'}" onclick="toggleArchiveStatus('${part.inventory_id}', ${part.is_active ? 'true' : 'false'})"><i class="bi ${part.is_active ? 'bi-archive' : 'bi-arrow-counterclockwise'}"></i></button>
                    </div>
                </td>`;
            tableBody.appendChild(row);
        });
    }
    function updatePaginationInfo() {
        const paginationInfo = document.getElementById('paginationInfo');
        const prevPageBtn = document.getElementById('prevPageBtn');
        const nextPageBtn = document.getElementById('nextPageBtn');
        if (totalItems === 0) {
            paginationInfo.textContent = '0-0 of 0';
            prevPageBtn.disabled = true;
            nextPageBtn.disabled = true;
            return;
        }
        const start = (currentPage - 1) * perPage + 1;
        const end = Math.min(currentPage * perPage, totalItems);
        paginationInfo.textContent = `${start}-${end} of ${totalItems}`;
        prevPageBtn.disabled = currentPage === 1;
        nextPageBtn.disabled = currentPage === totalPages;
    }
    function initializeTooltips() {
        const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
        tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl, { placement: 'top' });
        });
    }
    function destroyTooltips() {
        tooltipList.forEach(tooltip => { if (tooltip && tooltip.dispose) { tooltip.dispose(); } });
        tooltipList = [];
    }
    function escapeHtml(str) {
        if (str === null || str === undefined) return '';
        return str.toString().replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
    }
    // Open adjust stock modal
    function openAdjustStockModal(inventoryId, partId, partName, currentStock, lotNumber) {
        // Set values in the modal
        document.getElementById('inventory_id').value = inventoryId;
        document.getElementById('part_id').value = partId;
        document.getElementById('part_name_display').textContent = partName;
        document.getElementById('lot_number_display').textContent = lotNumber + ' (Auto-generated)';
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
                    text: data.message || 'Stock adjusted successfully',
                    timer: 1500,
                    showConfirmButton: false
                }).then(() => {
                    // Reload data instead of entire page
                    loadInventoryItems();
                });
            } else {
                throw new Error(data.message || 'Error adjusting stock');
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
    });

    // Handle archive status toggle
    function toggleArchiveStatus(inventoryId, currentlyActive) {
        const action = currentlyActive ? 'archive' : 'unarchive';
        const confirmMessage = currentlyActive ? 
            'Are you sure you want to archive this part? This will hide it from the active inventory list.' :
            'Are you sure you want to unarchive this part? This will make it visible in the active inventory list.';

        Swal.fire({
            title: `Confirm ${action}`,
            text: confirmMessage,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: currentlyActive ? '#6c757d' : '#28a745',
            cancelButtonColor: '#d33',
            confirmButtonText: currentlyActive ? 'Archive' : 'Unarchive'
        }).then((result) => {
            if (result.isConfirmed) {
                // Show loading state
                Swal.fire({
                    title: 'Processing...',
                    html: `${action}ing part...`,
                    allowOutsideClick: false,
                    didOpen: () => {
                        Swal.showLoading();
                    }
                });

                // Send request to API
                fetch('api/archive_inventory.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `inventory_id=${inventoryId}&csrf_token=${document.querySelector('meta[name="csrf-token"]').content}`
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        Swal.fire({
                            icon: 'success',
                            title: 'Success',
                            text: data.message,
                            timer: 1500,
                            showConfirmButton: false
                        }).then(() => {
                            // Reload data instead of entire page
                            loadInventoryItems();
                        });
                    } else {
                        throw new Error(data.message || 'Failed to update status');
                    }
                })
                .catch(error => {
                    Swal.fire({
                        icon: 'error',
                        title: 'Error',
                        text: error.message
                    });
                });
            }
        });
    }
    
    // Handle highlighting of updated inventory item
    document.addEventListener('DOMContentLoaded', function() {
        const urlParams = new URLSearchParams(window.location.search);
        const highlightInventoryId = urlParams.get('highlight_inventory');
        
        if (highlightInventoryId) {
            // Remove highlight on any click or interaction
            document.addEventListener('click', function() {
                removeHighlight();
            }, { once: true });
            
            // Remove highlight on page refresh/reload
            window.addEventListener('beforeunload', function() {
                removeHighlight();
            });
            
            // Scroll to highlighted item if it exists
            const highlightedRow = document.querySelector(`tr[data-inventory-id="${highlightInventoryId}"]`);
            if (highlightedRow) {
                highlightedRow.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        }
        
        function removeHighlight() {
            const highlightedRows = document.querySelectorAll('.highlight-updated-inventory');
            highlightedRows.forEach(row => {
                row.classList.remove('highlight-updated-inventory');
            });
            
            // Remove highlight parameter from URL without page reload
            const url = new URL(window.location.href);
            url.searchParams.delete('highlight_inventory');
            window.history.replaceState({}, '', url.toString());
        }
    });
    </script>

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

</body>
</html>

