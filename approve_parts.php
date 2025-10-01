<?php
require_once 'includes/init.php';
require_once 'includes/session_config.php';
require_once 'includes/auth_check.php';
require_once 'config/database.php';
    require_once 'includes/components/PaginationHelper.php';

// Check permission for approving parts
requirePermission('manage_inventory');

$page_title = "Parts Approval";

// Initialize pagination helper
$paginationHelper = new PaginationHelper($conn);

// Get filter parameters
$status = $_GET['status'] ?? 'pending';
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$date_range = $_GET['date_range'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';
$work_order_id = isset($_GET['work_order_id']) ? intval($_GET['work_order_id']) : null;

// Build base query with status filter and search
$baseWhereClause = "wopu.status IN ('Pending Approval', 'Approved', 'Rejected')";
$params = [];

// Add work order ID filter if provided
if ($work_order_id) {
    $baseWhereClause .= " AND wopu.work_order_id = ?";
    $params[] = $work_order_id;
}

// Add status filter
if ($status !== 'all') {
    if ($status === 'pending') {
        $baseWhereClause .= " AND wopu.status = 'Pending Approval'";
    } elseif ($status === 'approved') {
        $baseWhereClause .= " AND wopu.status = 'Approved'";
    } elseif ($status === 'rejected') {
        $baseWhereClause .= " AND wopu.status = 'Rejected'";
    }
}

// Add search filter
if (!empty($search)) {
    $searchConditions = [
        'wo.work_order_number LIKE ?',
        'i.part_name_number LIKE ?',
        'i.description LIKE ?',
        'v.unit_number LIKE ?',
        'CONCAT(v.year, " ", v.make, " ", v.model) LIKE ?'
    ];
    $baseWhereClause .= " AND (" . implode(" OR ", $searchConditions) . ")";
    
    // Add search parameter multiple times for each condition
    $searchParam = "%{$search}%";
    for ($i = 0; $i < count($searchConditions); $i++) {
        $params[] = $searchParam;
    }
}

// Add date range filter
if (!empty($date_range)) {
    $date_condition = "";
    
    switch ($date_range) {
        case 'today':
            $date_condition = "DATE(wopu.created_at) = CURDATE()";
            break;
        case 'week':
            $date_condition = "YEARWEEK(wopu.created_at, 1) = YEARWEEK(CURDATE(), 1)";
            break;
        case 'month':
            $date_condition = "YEAR(wopu.created_at) = YEAR(CURDATE()) AND MONTH(wopu.created_at) = MONTH(CURDATE())";
            break;
        case 'custom':
            if (!empty($date_from) && !empty($date_to)) {
                $date_condition = "DATE(wopu.created_at) BETWEEN ? AND ?";
                $params[] = $date_from;
                $params[] = $date_to;
            } elseif (!empty($date_from)) {
                $date_condition = "DATE(wopu.created_at) >= ?";
                $params[] = $date_from;
            } elseif (!empty($date_to)) {
                $date_condition = "DATE(wopu.created_at) <= ?";
                $params[] = $date_to;
            }
            break;
    }
    
    if (!empty($date_condition)) {
        $baseWhereClause .= " AND $date_condition";
    }
}

// Build count query
$countQuery = "
    SELECT COUNT(*) as total 
    FROM work_order_parts_used wopu
    JOIN work_orders wo ON wopu.work_order_id = wo.work_order_id
    JOIN inventory i ON wopu.inventory_id = i.inventory_id
    JOIN vehicles v ON wo.vehicle_id = v.vehicle_id
    LEFT JOIN work_order_repair_items wori ON wopu.work_order_repair_item_id = wori.work_order_repair_item_id
    LEFT JOIN repair_items ri ON wori.repair_item_id = ri.repair_item_id
    LEFT JOIN users req_user ON wopu.requested_by = req_user.user_id
    LEFT JOIN users app_user ON wopu.approved_by = app_user.user_id
    WHERE $baseWhereClause
";

$countQueryData = $paginationHelper->buildCountQuery($countQuery, $params);
$paginationHelper->calculatePagination($countQueryData['query'], $countQueryData['params']);

// Build data query
$dataQuery = "
    SELECT 
        wopu.work_order_parts_used_id,
        wopu.work_order_id,
        wopu.quantity,
        wopu.unit_price,
        wopu.total_price,
        wopu.status,
        wopu.created_at,
        wopu.approved_at,
        wopu.notes,
        wopu.rejection_reason,
        wo.work_order_number,
        i.part_name_number,
        i.description as part_description,
        i.current_stock,
        v.year,
        v.make,
        v.model,
        v.unit_number,
        ri.name as repair_item_name,
        req_user.username as requested_by_user,
        app_user.username as approved_by_user
    FROM work_order_parts_used wopu
    JOIN work_orders wo ON wopu.work_order_id = wo.work_order_id
    JOIN inventory i ON wopu.inventory_id = i.inventory_id
    JOIN vehicles v ON wo.vehicle_id = v.vehicle_id
    LEFT JOIN work_order_repair_items wori ON wopu.work_order_repair_item_id = wori.work_order_repair_item_id
    LEFT JOIN repair_items ri ON wori.repair_item_id = ri.repair_item_id
    LEFT JOIN users req_user ON wopu.requested_by = req_user.user_id
    LEFT JOIN users app_user ON wopu.approved_by = app_user.user_id
    WHERE $baseWhereClause
";

$dataQueryData = $paginationHelper->buildDataQuery($dataQuery, $params, "ORDER BY wopu.created_at DESC");
$parts_requests = $paginationHelper->executeDataQuery($dataQueryData['query'], $dataQueryData['params']);

// Handle AJAX requests
if ($paginationHelper->isAjaxRequest()) {
    // Handle counts request for status badges
    if (isset($_GET['counts']) && $_GET['counts'] === '1') {
        $status_counts_response = [];
        $status_query_response = "
            SELECT 
                CASE 
                    WHEN status = 'Pending Approval' THEN 'pending'
                    WHEN status = 'Approved' THEN 'approved'
                    WHEN status = 'Rejected' THEN 'rejected'
                    ELSE 'other'
                END as status_key,
                COUNT(*) as count 
            FROM work_order_parts_used 
            WHERE status IN ('Pending Approval', 'Approved', 'Rejected')
            GROUP BY status_key
        ";
        $stmt_response = $conn->prepare($status_query_response);
        $stmt_response->execute();
        $results_response = $stmt_response->fetchAll(PDO::FETCH_ASSOC);
        foreach ($results_response as $row_response) {
            $status_counts_response[$row_response['status_key']] = (int)$row_response['count'];
        }
        $status_counts_response['all'] = ($status_counts_response['pending'] ?? 0) + ($status_counts_response['approved'] ?? 0) + ($status_counts_response['rejected'] ?? 0);
        
        header('Content-Type: application/json');
        echo json_encode([
            'success' => true,
            'status_counts' => $status_counts_response
        ]);
        exit;
    }
    
    $response = [
        'success' => true,
        'parts_requests' => $parts_requests,
        'pagination' => [
            'currentPage' => $paginationHelper->getPage(),
            'totalPages' => $paginationHelper->getTotalPages(),
            'totalRecords' => $paginationHelper->getTotalRecords(),
            'rowsPerPage' => $paginationHelper->getLimit()
        ]
    ];
    
    header('Content-Type: application/json');
    echo json_encode($response);
    exit;
}

// Get counts for each status - only count approval workflow statuses
$status_counts = [];
$status_query = "
    SELECT 
        CASE 
            WHEN status = 'Pending Approval' THEN 'pending'
            WHEN status = 'Approved' THEN 'approved'
            WHEN status = 'Rejected' THEN 'rejected'
            ELSE 'other'
        END as status_key,
        COUNT(*) as count 
    FROM work_order_parts_used 
    WHERE status IN ('Pending Approval', 'Approved', 'Rejected')
    GROUP BY status_key
";
$stmt = $conn->prepare($status_query);
$stmt->execute();
$status_results = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($status_results as $result) {
    $status_counts[$result['status_key']] = $result['count'];
}
// Initialize counts to 0 if not found
$status_counts['pending'] = $status_counts['pending'] ?? 0;
$status_counts['approved'] = $status_counts['approved'] ?? 0;
$status_counts['rejected'] = $status_counts['rejected'] ?? 0;
$status_counts['all'] = $status_counts['pending'] + $status_counts['approved'] + $status_counts['rejected'];

// Prepare JavaScript variables for PaginationManager
$jsVars = [
    'currentPage' => $paginationHelper->getPage(),
    'totalPages' => $paginationHelper->getTotalPages(),
    'totalRecords' => $paginationHelper->getTotalRecords(),
    'rowsPerPage' => $paginationHelper->getLimit()
];

include 'includes/header.php';
?>

<style>
    .nav-tabs .nav-link {
        color: #6c757d;
        border: none;
        padding: 1rem 1.5rem;
        font-weight: 500;
    }
    .nav-tabs .nav-link.active {
        color: #0d6efd;
        border-bottom: 2px solid #0d6efd;
        background: none;
    }
    .nav-tabs .nav-link .badge {
        margin-left: 5px;
    }
    /* Status-specific badge colors for nav tabs */
    .nav-tabs .nav-link[href="?status=all"] .badge { background-color: #6c757d !important; color: white; }
    .nav-tabs .nav-link[href="?status=pending"] .badge { background-color: #ffc107 !important; color: black; }
    .nav-tabs .nav-link[href="?status=approved"] .badge { background-color: #198754 !important; color: white; }
    .nav-tabs .nav-link[href="?status=rejected"] .badge { background-color: #dc3545 !important; color: white; }
    
    /* Active tab badge colors */
    .nav-tabs .nav-link.active .badge {
        opacity: 1;
    }
    
    .table th {
        border-top: none;
        color: #6c757d;
        font-weight: 500;
    }
</style>

<div class="container-fluid mt-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h2>Parts Approval</h2>
        </div>
    </div>

    <!-- CSRF Token for AJAX requests -->
    <input type="hidden" id="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">

    <!-- Status tabs -->
    <ul class="nav nav-tabs mb-3">
        <li class="nav-item">
            <a class="nav-link <?= $status === 'all' ? 'active' : '' ?>" href="?status=all">
                ALL
                <span class="badge rounded-pill"><?= $status_counts['all'] ?? 0 ?></span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $status === 'pending' ? 'active' : '' ?>" href="?status=pending">
                PENDING
                <span class="badge rounded-pill"><?= $status_counts['pending'] ?? 0 ?></span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $status === 'approved' ? 'active' : '' ?>" href="?status=approved">
                APPROVED
                <span class="badge rounded-pill"><?= $status_counts['approved'] ?? 0 ?></span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $status === 'rejected' ? 'active' : '' ?>" href="?status=rejected">
                REJECTED
                <span class="badge rounded-pill"><?= $status_counts['rejected'] ?? 0 ?></span>
            </a>
        </li>
    </ul>

    <!-- Search and Filters -->
    <form id="searchForm" class="row mb-3 align-items-center g-2">
        <div class="col-md-3 col-lg-3">
            <div class="input-group">
                <span class="input-group-text bg-light">
                    <i class="bi bi-search"></i>
                </span>
                <input type="text" class="form-control" id="searchInput" name="search" 
                       value="<?= htmlspecialchars($search) ?>" 
                       placeholder="Search work order, part, vehicle...">
            </div>
        </div>
        
        <div class="col-md-2 col-lg-2">
            <select class="form-select filter-input" id="dateRange" name="date_range">
                <option value="">Any Date</option>
                <option value="today" <?= $date_range === 'today' ? 'selected' : '' ?>>Today</option>
                <option value="week" <?= $date_range === 'week' ? 'selected' : '' ?>>This Week</option>
                <option value="month" <?= $date_range === 'month' ? 'selected' : '' ?>>This Month</option>
                <option value="custom" <?= $date_range === 'custom' ? 'selected' : '' ?>>Custom Range</option>
            </select>
        </div>
        
        <div class="col-md-2 col-lg-2 custom-date <?= $date_range === 'custom' ? '' : 'd-none' ?>">
            <div class="input-group">
                <span class="input-group-text">From</span>
                <input type="date" class="form-control filter-input" id="dateFrom" name="date_from" value="<?= htmlspecialchars($date_from) ?>">
            </div>
        </div>
        
        <div class="col-md-2 col-lg-2 custom-date <?= $date_range === 'custom' ? '' : 'd-none' ?>">
            <div class="input-group">
                <span class="input-group-text">To</span>
                <input type="date" class="form-control filter-input" id="dateTo" name="date_to" value="<?= htmlspecialchars($date_to) ?>">
            </div>
        </div>
        
        <div class="col-md-2 col-lg-2">
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-search me-1"></i> Search
            </button>
            <button type="button" class="btn btn-outline-secondary" id="clearSearch">
                <i class="bi bi-x-circle me-1"></i> Clear
            </button>
        </div>
    </form>

    <!-- Add CSRF token -->
    <input type="hidden" id="csrf_token" value="<?= generateCSRFToken() ?>">

    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover" id="partsTable">
                    <thead>
                        <tr>
                            <th>Work Order #</th>
                            <th>Vehicle</th>
                            <th>Repair Item</th>
                            <th>Part</th>
                            <th>Quantity</th>
                            <th>Stock</th>
                            <th>Total Price</th>
                            <th>Requested By</th>
                            <th>Status</th>
                            <?php if ($status === 'pending'): ?>
                            <th>Actions</th>
                            <?php else: ?>
                                <th>Processed By</th>
                                <th>Processed At</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody id="partsTableBody">
                        <!-- Data will be loaded by PaginationManager -->
                    </tbody>
                </table>
            </div>
            
                        <?php
            // Configure pagination component
            $paginationConfig = [
                'tableBodyId' => 'partsTableBody',
                'rowsPerPageId' => 'rowsPerPage',
                'paginationInfoId' => 'paginationInfo',
                'prevPageBtnId' => 'prevPageBtn',
                'nextPageBtnId' => 'nextPageBtn',
                'pageSizeOptions' => [10, 25, 50, 100]
            ];
            include 'includes/components/pagination.php';
            ?>
            
        </div>
    </div>
</div>

<!-- Rejection Modal -->
<div class="modal fade" id="rejectModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Reject Part Request</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="rejectForm">
                    <input type="hidden" id="rejectPartId" name="part_id">
                    <div class="mb-3">
                        <label for="rejectionReason" class="form-label">Reason for Rejection</label>
                        <textarea class="form-control" id="rejectionReason" name="rejection_reason" rows="3" required></textarea>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" onclick="submitRejection()">Reject Request</button>
            </div>
        </div>
    </div>
</div>

<script>
// Initialize pagination
let pagination;

document.addEventListener('DOMContentLoaded', function() {
    pagination = new PaginationManager({
        endpoint: 'approve_parts.php',
        tableBodyId: 'partsTableBody',
        searchFormId: 'searchForm',
        searchInputId: 'searchInput',
        clearSearchBtnId: 'clearSearch',
        loadingMessage: 'Loading parts requests...',
        errorMessage: 'Error loading parts requests. Please try again.',
        noDataMessage: 'No parts requests found',
        loadingColspan: 10,
        currentPage: <?php echo $jsVars['currentPage']; ?>,
        rowsPerPage: <?php echo $jsVars['rowsPerPage']; ?>,
        totalPages: <?php echo $jsVars['totalPages']; ?>,
        totalRecords: <?php echo $jsVars['totalRecords']; ?>,
        renderDataCallback: renderPartsTable
    });

    // Custom clear functionality for all filters
    document.getElementById('clearSearch').addEventListener('click', function() {
        // Clear all form inputs
        document.getElementById('searchInput').value = '';
        document.getElementById('dateRange').value = '';
        document.getElementById('dateFrom').value = '';
        document.getElementById('dateTo').value = '';
        
        // Hide custom date fields
        document.querySelectorAll('.custom-date').forEach(field => {
            field.classList.add('d-none');
        });
        
        // Clear URL parameters
        const url = new URL(window.location);
        url.searchParams.delete('search');
        url.searchParams.delete('date_range');
        url.searchParams.delete('date_from');
        url.searchParams.delete('date_to');
        window.history.replaceState({}, '', url);
        
        // Reset pagination and reload data
        pagination.currentSearch = '';
        pagination.currentPage = 1;
        pagination.loadData();
    });

    // Handle date range selection
    document.getElementById('dateRange').addEventListener('change', function() {
        const customDateFields = document.querySelectorAll('.custom-date');
        if (this.value === 'custom') {
            customDateFields.forEach(field => field.classList.remove('d-none'));
        } else {
            customDateFields.forEach(field => field.classList.add('d-none'));
            // Clear custom date inputs when not using custom range
            document.getElementById('dateFrom').value = '';
            document.getElementById('dateTo').value = '';
        }
    });
});

function renderPartsTable(response, tableBody) {
    // Extract parts requests data from the response object
    const partsRequests = response.parts_requests || [];
    const status = '<?= $status ?>';
    
    if (!partsRequests || partsRequests.length === 0) {
        tableBody.innerHTML = `
            <tr>
                <td colspan="10" class="text-center py-4">
                    <i class="bi bi-box-seam fs-1 text-muted"></i>
                    <p class="mt-3">
                        ${status === 'pending' ? 'No pending parts requests to approve.' : 
                          status === 'approved' ? 'No approved parts requests found.' :
                          status === 'rejected' ? 'No rejected parts requests found.' :
                          'No parts requests found.'}
                    </p>
                </td>
            </tr>
        `;
        return;
    }
    
    tableBody.innerHTML = partsRequests.map(request => `
        <tr>
            <td>
                <a href="work_order_view.php?id=${PaginationManager.escapeHtml(request.work_order_id)}">
                    ${PaginationManager.escapeHtml(request.work_order_number)}
                </a>
            </td>
            <td>
                ${PaginationManager.escapeHtml(request.year + ' ' + request.make + ' ' + request.model)}
                <br>
                <small class="text-muted">Unit: ${PaginationManager.escapeHtml(request.unit_number)}</small>
            </td>
            <td>${PaginationManager.escapeHtml(request.repair_item_name || 'Additional Part')}</td>
            <td>
                ${PaginationManager.escapeHtml(request.part_name_number)}
                <br>
                <small class="text-muted">${PaginationManager.escapeHtml(request.part_description)}</small>
            </td>
            <td>${PaginationManager.escapeHtml(request.quantity)}</td>
            <td>
                ${PaginationManager.escapeHtml(request.current_stock)}
                ${status === 'pending' && parseInt(request.current_stock) < parseInt(request.quantity) ? 
                    '<br><span class="badge bg-danger">Insufficient Stock</span>' : ''}
            </td>
            <td>$${parseFloat(request.total_price).toFixed(2)}</td>
            <td>${PaginationManager.escapeHtml(request.requested_by_user)}</td>
            <td>
                ${getStatusBadge(request.status, request.rejection_reason)}
            </td>
            ${status === 'pending' ? `
            <td>
                <div class="btn-group btn-group-sm">
                    <button type="button" 
                            class="btn btn-success" 
                            onclick="approvePart(${request.work_order_parts_used_id})"
                            ${parseInt(request.current_stock) < parseInt(request.quantity) ? 'disabled' : ''}>
                        <i class="bi bi-check-lg"></i> Approve
                    </button>
                    <button type="button" 
                            class="btn btn-danger" 
                            onclick="rejectPart(${request.work_order_parts_used_id})">
                        <i class="bi bi-x-lg"></i> Reject
                    </button>
                </div>
            </td>
            ` : `
            <td>${PaginationManager.escapeHtml(request.approved_by_user)}</td>
            <td>
                ${request.status === 'Accepted' ? 
                    formatDateTime(request.created_at) :
                    request.approved_at && request.approved_at !== '0000-00-00 00:00:00' ?
                    formatDateTime(request.approved_at) : '-'}
            </td>
            `}
        </tr>
    `).join('');
}

function getStatusBadge(status, rejectionReason) {
    switch(status) {
        case 'Pending Approval':
            return '<span class="badge bg-warning text-dark">Pending</span>';
        case 'Approved':
            return '<span class="badge bg-success">Approved</span>';
        case 'Rejected':
            return `<span class="badge bg-danger">Rejected</span>
                    ${rejectionReason ? `<i class="bi bi-info-circle" data-bs-toggle="tooltip" title="${PaginationManager.escapeHtml(rejectionReason)}"></i>` : ''}`;
        default:
            return `<span class="badge bg-secondary">${PaginationManager.escapeHtml(status)}</span>`;
    }
}

function formatDateTime(dateString) {
    const date = new Date(dateString);
    return date.toLocaleString('en-US', {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        hour12: true
    });
}

// Show/hide custom date inputs based on date range selection
document.getElementById('dateRange').addEventListener('change', function() {
    const customDateFields = document.querySelectorAll('.custom-date');
    if (this.value === 'custom') {
        customDateFields.forEach(field => field.classList.remove('d-none'));
    } else {
        customDateFields.forEach(field => field.classList.add('d-none'));
        pagination.loadData();
    }
});

function approvePart(partId) {
    Swal.fire({
        title: 'Approve Part Request?',
        text: 'Are you sure you want to approve this part request?',
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#198754',
        cancelButtonColor: '#6c757d',
        confirmButtonText: 'Yes, Approve',
        cancelButtonText: 'Cancel'
    }).then((result) => {
        if (result.isConfirmed) {
            const csrfToken = document.getElementById('csrf_token').value;

            fetch('api/approve_part.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `part_id=${partId}&action=approve&csrf_token=${csrfToken}`
            })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            Swal.fire({
                title: 'Success!',
                text: 'Part request has been approved',
                icon: 'success',
                timer: 1500,
                showConfirmButton: false
            }).then(() => {
                pagination.loadData();
                updateStatusBadges();
            });
        } else {
            Swal.fire({
                title: 'Error!',
                text: data.message || 'Failed to approve part request',
                icon: 'error'
            });
        }
    })
                .catch(error => {
                console.error('Error:', error);
                Swal.fire({
                    title: 'Error!',
                    text: 'An error occurred while processing your request',
                    icon: 'error'
                });
            });
        }
    });
}

function rejectPart(partId) {
    document.getElementById('rejectPartId').value = partId;
    new bootstrap.Modal(document.getElementById('rejectModal')).show();
}

function submitRejection() {
    const partId = document.getElementById('rejectPartId').value;
    const reason = document.getElementById('rejectionReason').value;
    const csrfToken = document.getElementById('csrf_token').value;

    if (!reason.trim()) {
        Swal.fire({
            title: 'Error!',
            text: 'Please provide a reason for rejection',
            icon: 'warning'
        });
        return;
    }

    fetch('api/approve_part.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: `part_id=${partId}&action=reject&rejection_reason=${encodeURIComponent(reason)}&csrf_token=${csrfToken}`
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            bootstrap.Modal.getInstance(document.getElementById('rejectModal')).hide();
            Swal.fire({
                title: 'Success!',
                text: 'Part request has been rejected',
                icon: 'success',
                timer: 1500,
                showConfirmButton: false
            }).then(() => {
                pagination.loadData();
                updateStatusBadges();
            });
        } else {
            Swal.fire({
                title: 'Error!',
                text: data.message || 'Failed to reject part request',
                icon: 'error'
            });
        }
    })
    .catch(error => {
        console.error('Error:', error);
        Swal.fire({
            title: 'Error!',
            text: 'An error occurred while processing your request',
            icon: 'error'
        });
    });
}

// Update status badge counts on the tabs
function updateStatusBadges() {
    fetch('approve_parts.php?counts=1', {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(response => response.json())
    .then(data => {
        if (data.success && data.status_counts) {
            const counts = data.status_counts;
            const statusMappings = {
                'status=all': counts.all || 0,
                'status=pending': counts.pending || 0,
                'status=approved': counts.approved || 0,
                'status=rejected': counts.rejected || 0
            };
            document.querySelectorAll('.nav-tabs .nav-link').forEach(link => {
                const href = link.getAttribute('href');
                const badge = link.querySelector('.badge');
                if (!badge) return;
                for (const [key, val] of Object.entries(statusMappings)) {
                    if (href.includes(key)) { badge.textContent = val; break; }
                }
            });
        }
    })
    .catch(err => console.error('Error updating status badges:', err));
}
</script>

<?php
include 'includes/footer.php';
?>