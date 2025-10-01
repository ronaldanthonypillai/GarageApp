<?php
require_once 'includes/init.php';
require_once 'includes/session_config.php';
require_once 'includes/auth_check.php';
require_once 'config/database.php';
require_once 'includes/components/PaginationHelper.php';

$page_title = "Defect Management";

// Initialize pagination helper
$paginationHelper = new PaginationHelper($conn);

// Get search parameter
$search = isset($_GET['search']) ? trim($_GET['search']) : '';

// Get status filter from URL
$status = $paginationHelper->getStatus() ?? 'Open';

// Get vehicle type filter from URL (PaginationManager uses 'type' parameter)
$vehicle_type = isset($_GET['type']) ? trim($_GET['type']) : '';

// Build base query with status filter and search
$baseWhereClause = "1=1";
$params = [];

if ($status !== 'all') {
    $baseWhereClause .= " AND d.status = ?";
    $params[] = $status;
}

if (!empty($vehicle_type)) {
    $baseWhereClause .= " AND v.vehicle_type_id = ?";
    $params[] = $vehicle_type;
}

if (!empty($search)) {
    $searchConditions = [
        'd.name LIKE ?',
        'd.description LIKE ?',
        'v.unit_number LIKE ?',
        'v.make LIKE ?',
        'v.model LIKE ?',
        'vt.name LIKE ?',
        'c.name LIKE ?'
    ];
    $baseWhereClause .= " AND (" . implode(" OR ", $searchConditions) . ")";
    
    // Add search parameter multiple times for each condition
    $searchParam = "%{$search}%";
    for ($i = 0; $i < count($searchConditions); $i++) {
        $params[] = $searchParam;
    }
}

// Build count query
$countQuery = "
    SELECT COUNT(DISTINCT d.defect_id) as total 
    FROM defects d
    LEFT JOIN vehicles v ON d.vehicle_id = v.vehicle_id
    LEFT JOIN vehicle_types vt ON v.vehicle_type_id = vt.vehicle_type_id
    LEFT JOIN customers c ON v.customer_id = c.customer_id
    WHERE $baseWhereClause AND v.status != 'Scrapped' AND v.status != 'Ordered'
";

$countQueryData = $paginationHelper->buildCountQuery($countQuery, $params);
$paginationHelper->calculatePagination($countQueryData['query'], $countQueryData['params']);

// Build data query
$dataQuery = "
    SELECT 
        d.*,
        v.unit_number,
        v.make,
        v.model,
        v.year,
        vt.name as vehicle_type_name,
        c.name as customer_name
    FROM defects d
    LEFT JOIN vehicles v ON d.vehicle_id = v.vehicle_id
    LEFT JOIN vehicle_types vt ON v.vehicle_type_id = vt.vehicle_type_id
    LEFT JOIN customers c ON v.customer_id = c.customer_id
    WHERE $baseWhereClause AND v.status != 'Scrapped' AND v.status != 'Ordered'
";

$dataQueryData = $paginationHelper->buildDataQuery($dataQuery, $params, "ORDER BY d.created_at DESC");
$defects = $paginationHelper->executeDataQuery($dataQueryData['query'], $dataQueryData['params']);

// Handle AJAX requests
if ($paginationHelper->isAjaxRequest()) {
	if (isset($_GET['counts']) && $_GET['counts'] === '1') {
		$status_counts_response = [];
		$status_query_response = "SELECT status, COUNT(*) as count FROM defects GROUP BY status";
		$stmt_response = $conn->prepare($status_query_response);
		$stmt_response->execute();
		$results_response = $stmt_response->fetchAll(PDO::FETCH_ASSOC);
		foreach ($results_response as $row_response) {
			$status_counts_response[$row_response['status']] = (int)$row_response['count'];
		}
		$status_counts_response['all'] = array_sum($status_counts_response);
		header('Content-Type: application/json');
		echo json_encode(['success' => true, 'status_counts' => $status_counts_response]);
		exit;
	}
    $paginationHelper->sendAjaxResponse($defects, 'defects');
}

// Get counts for each status (for the status tabs)
$status_counts = [];
$status_query = "
    SELECT status, COUNT(*) as count 
    FROM defects 
    GROUP BY status
";
$stmt = $conn->prepare($status_query);
$stmt->execute();
$status_results = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($status_results as $result) {
    $status_counts[$result['status']] = $result['count'];
}
$status_counts['all'] = array_sum($status_counts);

// Get vehicles for dropdown (excluding scrapped and ordered vehicles)
$vehiclesQuery = "
    SELECT 
        v.vehicle_id,
        v.unit_number,
        v.year,
        v.make,
        v.model,
        vt.name as vehicle_type_name,
        c.name as customer_name
    FROM vehicles v 
    LEFT JOIN customers c ON v.customer_id = c.customer_id
    LEFT JOIN vehicle_types vt ON v.vehicle_type_id = vt.vehicle_type_id
    WHERE v.status != 'Scrapped' AND v.status != 'Ordered'
    ORDER BY v.unit_number ASC";

$stmt = $conn->prepare($vehiclesQuery);
$stmt->execute();
$vehicles = $stmt->fetchAll(PDO::FETCH_ASSOC);

$jsVars = $paginationHelper->getJavaScriptVars();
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
    /* Status badge colors for nav tabs */
    .nav-tabs .nav-link[href="?status=Open"] .badge { background-color: #0d6efd !important; color: white; }
    .nav-tabs .nav-link[href="?status=Pending"] .badge { background-color: #0dcaf0 !important; color: black; }
    .nav-tabs .nav-link[href="?status=In Progress"] .badge { background-color: #ffc107 !important; color: black; }
    .nav-tabs .nav-link[href="?status=Completed"] .badge { background-color: #198754 !important; color: white; }
    .nav-tabs .nav-link[href="?status=Approved"] .badge { background-color: #20c997 !important; color: black; }
    .nav-tabs .nav-link[href="?status=all"] .badge { background-color: #6c757d !important; color: white; }
    
    /* Active tab badge colors */
    .nav-tabs .nav-link.active .badge {
        opacity: 1;
    }
    
    /* Search buttons styling */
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
</style>

<div class="container-fluid">
    <!-- Page Header -->
    <div class="d-flex justify-content-between align-items-center mb-3 px-3">
        <h2 class="mb-0">Defect Management</h2>
        <div>
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#defectModal">
                <i class="bi bi-plus-circle"></i> Add New Defect
            </button>
        </div>
    </div>

    <!-- Status Filter -->
    <div class="card mb-3 mx-3">
        <div class="card-body">
            <ul class="nav nav-tabs">
                <li class="nav-item">
                    <a class="nav-link <?php echo $status === 'all' ? 'active' : ''; ?>" 
                       href="?status=all">
                       ALL
                       <span class="badge rounded-pill"><?php echo $status_counts['all'] ?? 0; ?></span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $status === 'Open' ? 'active' : ''; ?>" 
                       href="?status=Open">
                       OPEN
                       <span class="badge rounded-pill"><?php echo $status_counts['Open'] ?? 0; ?></span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $status === 'Pending' ? 'active' : ''; ?>" 
                       href="?status=Pending">
                       PENDING
                       <span class="badge rounded-pill"><?php echo $status_counts['Pending'] ?? 0; ?></span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $status === 'In Progress' ? 'active' : ''; ?>" 
                       href="?status=In Progress">
                       IN PROGRESS
                       <span class="badge rounded-pill"><?php echo $status_counts['In Progress'] ?? 0; ?></span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $status === 'Completed' ? 'active' : ''; ?>" 
                       href="?status=Completed">
                       COMPLETED
                       <span class="badge rounded-pill"><?php echo $status_counts['Completed'] ?? 0; ?></span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $status === 'Approved' ? 'active' : ''; ?>" 
                       href="?status=Approved">
                       APPROVED
                       <span class="badge rounded-pill"><?php echo $status_counts['Approved'] ?? 0; ?></span>
                    </a>
                </li>
            </ul>
        </div>
    </div>

    <!-- Search -->
    <div class="card mb-4 mx-3">
        <div class="card-body">
            <form id="searchForm" class="row g-3 align-items-end">
                <div class="col-md-5">
                    <label class="form-label">Search</label>
                    <input type="text" class="form-control" id="searchInput" name="search" 
                           value="<?php echo htmlspecialchars($_GET['search'] ?? ''); ?>" 
                           placeholder="Search defects, vehicles, descriptions...">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Vehicle Type</label>
                    <select class="form-select" id="typeFilter" name="vehicle_type">
                        <option value="">All Vehicle Types</option>
                        <?php
                        $vehicleTypesQuery = "SELECT DISTINCT vt.vehicle_type_id, vt.name 
                                             FROM vehicle_types vt 
                                             JOIN vehicles v ON vt.vehicle_type_id = v.vehicle_type_id 
                                             JOIN defects d ON v.vehicle_id = d.vehicle_id 
                                             ORDER BY vt.name";
                        $stmt = $conn->prepare($vehicleTypesQuery);
                        $stmt->execute();
                        $vehicleTypes = $stmt->fetchAll(PDO::FETCH_ASSOC);
                        foreach ($vehicleTypes as $vt):
                        ?>
                            <option value="<?php echo $vt['vehicle_type_id']; ?>"
                                    <?php echo ($vehicle_type == $vt['vehicle_type_id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($vt['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3 search-buttons">
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-search"></i> Search
                    </button>
                    <button type="button" class="btn btn-secondary" id="clearSearch">
                        <i class="bi bi-x-circle"></i> Clear
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Defects Table -->
    <div class="card mx-3">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover" id="defectsTable">
                    <thead>
                        <tr>
                            <th>Unit Number</th>
                            <th>Vehicle</th>
                            <th>Type</th>
                            <th>Defect Name</th>
                            <th>Description</th>
                            <th>Status</th>
                            <th>Created</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="defectsTableBody">
                        <!-- Initial data will be populated by JavaScript -->
                    </tbody>
                </table>
            </div>
            
            <!-- Pagination -->
            <?php
            $paginationConfig = [
                'containerId' => 'paginationContainer',
                'rowsPerPageId' => 'rowsPerPage',
                'paginationInfoId' => 'paginationInfo',
                'prevBtnId' => 'prevBtn',
                'nextBtnId' => 'nextBtn',
                'rowsPerPageOptions' => [10, 25, 50, 100]
            ];
            include 'includes/components/pagination.php';
            ?>
        </div>
    </div>
</div>

<!-- Add/Edit Defect Modal -->
<div class="modal fade" id="defectModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalTitle">Add New Defect</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="defectForm">
                <input type="hidden" id="defect_id" name="defect_id">
                <div class="modal-body">
                    <div class="row mb-3">
                        <div class="col-12">
                            <label for="vehicle_id" class="form-label">Vehicle (Unit Number)*</label>
                            <select class="form-select" id="vehicle_id" name="vehicle_id" required>
                                <option value="">Select Vehicle</option>
                                <?php foreach ($vehicles as $vehicle): ?>
                                    <option value="<?php echo htmlspecialchars($vehicle['vehicle_id']); ?>">
                                        <?php echo sprintf(
                                            '%s - %d %s %s (%s)',
                                            htmlspecialchars($vehicle['unit_number']),
                                            $vehicle['year'],
                                            htmlspecialchars($vehicle['make']),
                                            htmlspecialchars($vehicle['model']),
                                            htmlspecialchars($vehicle['customer_name'])
                                        ); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="name" class="form-label">Defect Name*</label>
                        <input type="text" class="form-control" id="name" name="name" required>
                    </div>
                    <div class="mb-3">
                        <label for="description" class="form-label">Description*</label>
                        <textarea class="form-control" id="description" name="description" rows="4" required></textarea>
                    </div>
                    <div class="mb-3">
                        <label for="status" class="form-label">Status</label>
                        <input type="text" class="form-control" id="status" name="status" value="Open" readonly 
                               style="background-color: #f8f9fa; color: #6c757d;">
                        <small class="form-text text-muted">Status is automatically managed by the system based on work order assignment and progress.</small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Defect</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- View Defect Modal -->
<div class="modal fade" id="viewDefectModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">View Defect Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row mb-3">
                    <div class="col-12">
                        <label class="form-label fw-bold">Vehicle (Unit Number)</label>
                        <p id="viewVehicle" class="form-control-plaintext"></p>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-bold">Defect Name</label>
                    <p id="viewName" class="form-control-plaintext"></p>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-bold">Description</label>
                    <p id="viewDescription" class="form-control-plaintext"></p>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-bold">Status</label>
                    <p id="viewStatus" class="form-control-plaintext"></p>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-bold">Created At</label>
                    <p id="viewCreatedAt" class="form-control-plaintext"></p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
// Initialize pagination
let pagination;

document.addEventListener('DOMContentLoaded', function() {
    pagination = new PaginationManager({
        endpoint: 'defects.php',
        tableBodyId: 'defectsTableBody',
        searchFormId: 'searchForm',
        searchInputId: 'searchInput',
        clearSearchBtnId: 'clearSearch',
        loadingMessage: 'Loading defects...',
        errorMessage: 'Error loading defects. Please try again.',
        noDataMessage: 'No defects found',
        loadingColspan: 8,
        currentPage: <?php echo $jsVars['currentPage']; ?>,
        rowsPerPage: <?php echo $jsVars['rowsPerPage']; ?>,
        totalPages: <?php echo $jsVars['totalPages']; ?>,
        totalRecords: <?php echo $jsVars['totalRecords']; ?>,
        renderDataCallback: renderDefectsTable
    });
});

function renderDefectsTable(response, tableBody) {
    // Extract defects data from the response object
    const defects = response.defects || [];
    
    if (!defects || defects.length === 0) {
        tableBody.innerHTML = `
            <tr>
                <td colspan="8" class="text-center py-4">
                    <i class="bi bi-exclamation-triangle fs-1 text-muted"></i>
                    <p class="mt-3">No defects found</p>
                </td>
            </tr>
        `;
        return;
    }
    
    tableBody.innerHTML = defects.map(defect => {
        // Truncate description if too long (limit to 50 characters)
        let description = defect.description || '';
        if (description.length > 50) {
            description = description.substring(0, 50) + '...';
        }
        
        return `
        <tr>
            <td>${PaginationManager.escapeHtml(defect.unit_number)}</td>
            <td>${PaginationManager.escapeHtml(defect.year + ' ' + defect.make + ' ' + defect.model)}</td>
            <td>${PaginationManager.escapeHtml(defect.vehicle_type_name)}</td>
            <td>${PaginationManager.escapeHtml(defect.name)}</td>
            <td>${PaginationManager.escapeHtml(description)}</td>
            <td>
                <span class="badge bg-${getStatusBadgeClass(defect.status)}">
                    ${PaginationManager.escapeHtml(defect.status)}
                </span>
            </td>
            <td>${formatDateTime(defect.created_at)}</td>
            <td>
                <button class="btn btn-sm btn-outline-info" onclick="viewDefect(${defect.defect_id})" title="View">
                    <i class="bi bi-eye"></i>
                </button>
                ${defect.status === 'Open' ? `
                    <button class="btn btn-sm btn-outline-primary" onclick="editDefect(${defect.defect_id})" title="Edit">
                        <i class="bi bi-pencil"></i>
                    </button>
                    <button class="btn btn-sm btn-outline-danger" onclick="confirmDelete(${defect.defect_id}, '${PaginationManager.escapeHtml(defect.name)}')" title="Delete">
                    <i class="bi bi-trash"></i>
                </button>
                ` : ''}
            </td>
        </tr>
    `}).join('');
}

function getStatusBadgeClass(status) {
    switch(status) {
        case 'Open': return 'primary';
        case 'Pending': return 'info text-dark';
        case 'In Progress': return 'warning text-dark';
        case 'Completed': return 'success';
        case 'Approved': return 'success';
        default: return 'secondary';
    }
}

function formatDateTime(dateString) {
    const date = new Date(dateString);
    return date.toLocaleString('en-US', {
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        hour12: false
    }).replace(',', '');
}

// Form submission handling
document.getElementById('defectForm').addEventListener('submit', function(e) {
    e.preventDefault();
    
    const formData = new FormData(this);
    const data = {};
    formData.forEach((value, key) => {
        data[key] = value;
    });
    
    const defectId = document.getElementById('defect_id').value;
    
    // For new defects, always set status to "Open"
    if (!defectId) {
        data.status = 'Open';
    }
    
    const endpoint = defectId ? './api/update_defect.php' : './api/add_defect.php';

    // Show loading state
    const submitButton = this.querySelector('button[type="submit"]');
    const originalText = submitButton.innerHTML;
    submitButton.disabled = true;
    submitButton.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Saving...';

    fetch(endpoint, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
        },
        body: JSON.stringify(data),
        credentials: 'same-origin'
    })
    .then(response => response.json().then(data => {
        if (!response.ok) {
            throw new Error(data.message || `Server error: ${response.status}`);
        }
        return data;
    }))
    .then(data => {
        if (data.success) {
            // Hide modal first
            const modal = bootstrap.Modal.getInstance(document.getElementById('defectModal'));
            if (modal) {
                modal.hide();
                
                // Wait for modal to fully close before showing success message
                document.getElementById('defectModal').addEventListener('hidden.bs.modal', function onModalHidden() {
                    // Remove the event listener to prevent multiple calls
                    document.getElementById('defectModal').removeEventListener('hidden.bs.modal', onModalHidden);
                    
                    // Show success message
                    Swal.fire({
                        icon: 'success',
                        title: 'Success!',
                        text: data.message,
                        timer: 1500,
                        showConfirmButton: false
                    });
                    
                    // Refresh pagination
                    pagination.refresh();
                }, { once: true });
            } else {
                // Fallback if modal is not found
                Swal.fire({
                    icon: 'success',
                    title: 'Success!',
                    text: data.message,
                    timer: 1500,
                    showConfirmButton: false
                });
                pagination.refresh();
            }
        } else {
            throw new Error(data.message || 'Failed to save defect');
        }
    })
    .catch(error => {
        Swal.fire({
            icon: 'error',
            title: 'Error',
            text: error.message
        });
    })
    .finally(() => {
        // Restore button state
        submitButton.disabled = false;
        submitButton.innerHTML = originalText;
    });
});

// Reset form when adding new defect
document.querySelector('[data-bs-target="#defectModal"]').addEventListener('click', function() {
    document.getElementById('defectForm').reset();
    document.getElementById('defect_id').value = '';
    document.getElementById('status').value = 'Open';
    document.getElementById('modalTitle').textContent = 'Add New Defect';
});

// Reset form when modal is hidden (for both add and edit)
document.getElementById('defectModal').addEventListener('hidden.bs.modal', function() {
    document.getElementById('defectForm').reset();
    document.getElementById('defect_id').value = '';
    document.getElementById('status').value = 'Open';
    document.getElementById('modalTitle').textContent = 'Add New Defect';
});

function editDefect(defectId) {
    fetch(`./api/get_defect.php?defect_id=${defectId}`, {
        credentials: 'same-origin'
    })
    .then(response => response.json().then(data => {
        if (!response.ok) {
            throw new Error(data.message || `Server error: ${response.status}`);
        }
        return data;
    }))
    .then(data => {
        if (data.success && data.data) {
            const defect = data.data;
            document.getElementById('defect_id').value = defect.defect_id;
            document.getElementById('vehicle_id').value = defect.vehicle_id;
            document.getElementById('name').value = defect.name;
            document.getElementById('description').value = defect.description;
            document.getElementById('status').value = defect.status;
            
            document.getElementById('modalTitle').textContent = 'Edit Defect';
            const modal = new bootstrap.Modal(document.getElementById('defectModal'));
            modal.show();
        } else {
            throw new Error(data.message || 'Error loading defect data');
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

function viewDefect(defectId) {
    fetch(`./api/get_defect.php?defect_id=${defectId}`, {
        credentials: 'same-origin'
    })
    .then(response => response.json().then(data => {
        if (!response.ok) {
            throw new Error(data.message || `Server error: ${response.status}`);
        }
        return data;
    }))
    .then(data => {
        if (data.success && data.data) {
            const defect = data.data;
            document.getElementById('viewVehicle').textContent = `${PaginationManager.escapeHtml(defect.unit_number)} - ${PaginationManager.escapeHtml(defect.year)} ${PaginationManager.escapeHtml(defect.make)} ${PaginationManager.escapeHtml(defect.model)}`;
            document.getElementById('viewName').textContent = PaginationManager.escapeHtml(defect.name);
            document.getElementById('viewDescription').textContent = PaginationManager.escapeHtml(defect.description);
            document.getElementById('viewStatus').textContent = PaginationManager.escapeHtml(defect.status);
            document.getElementById('viewCreatedAt').textContent = formatDateTime(defect.created_at);

            const viewModal = new bootstrap.Modal(document.getElementById('viewDefectModal'));
            viewModal.show();
        } else {
            throw new Error(data.message || 'Error loading defect data for viewing');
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

function confirmDelete(defectId, defectName) {
    Swal.fire({
        title: 'Delete Defect?',
        text: `Are you sure you want to delete the defect "${defectName}"?`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#3085d6',
        confirmButtonText: 'Yes, delete it',
        cancelButtonText: 'Cancel'
    }).then((result) => {
        if (result.isConfirmed) {
            deleteDefect(defectId);
        }
    });
}

function deleteDefect(defectId) {
    fetch('./api/delete_defect.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
        },
        body: JSON.stringify({ defect_id: defectId }),
        credentials: 'same-origin'
    })
    .then(response => response.json().then(data => {
        if (!response.ok) {
            throw new Error(data.message || `Server error: ${response.status}`);
        }
        return data;
    }))
    .then(data => {
        if (data.success) {
            // Show success message first, then refresh data
            Swal.fire({
                icon: 'success',
                title: 'Deleted!',
                text: data.message,
                timer: 1500,
                showConfirmButton: false
            }).then(() => {
                // Refresh pagination after success message closes
                pagination.refresh();
                updateStatusBadges();
            });
        } else {
            throw new Error(data.message || 'Failed to delete defect');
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

// Update status badge counts on the tabs
function updateStatusBadges() {
    fetch('defects.php?counts=1', {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(response => response.json())
    .then(data => {
        if (data.success && data.status_counts) {
            const counts = data.status_counts;
            const statusMappings = {
                'status=all': counts.all || 0,
                'status=Open': counts.Open || 0,
                'status=Pending': counts.Pending || 0,
                'status=In Progress': counts['In Progress'] || 0,
                'status=Completed': counts.Completed || 0,
                'status=Approved': counts.Approved || 0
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

<?php include 'includes/footer.php'; ?> 