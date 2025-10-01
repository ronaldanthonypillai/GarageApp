<?php
require_once 'includes/session_config.php';
require_once 'includes/auth_check.php';
require_once 'config/database.php';
require_once 'includes/components/PaginationHelper.php';

// Get filter parameters
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$vehicle_type = isset($_GET['vehicle_type']) ? $_GET['vehicle_type'] : (isset($_GET['type']) ? $_GET['type'] : '');

// Initialize PaginationHelper
$paginationHelper = new PaginationHelper($conn);

// Get all vehicle types for filter
$stmt = $conn->query("SELECT vehicle_type_id, name FROM vehicle_types ORDER BY name");
$vehicle_types = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Build WHERE conditions for search and filter
$where_conditions = [];
$params = [];

if (!empty($search)) {
    $searchParam = '%' . $search . '%';
    $where_conditions[] = "(dt.name LIKE ? OR dt.description LIKE ?)";
    $params = array_merge($params, [$searchParam, $searchParam]);
}

if (!empty($vehicle_type)) {
    $where_conditions[] = "EXISTS (
        SELECT 1 FROM defect_type_vehicle_types dtvt2 
        WHERE dtvt2.defect_type_id = dt.defect_type_id 
        AND dtvt2.vehicle_type_id = ?
    )";
    $params[] = $vehicle_type;
}

$where_clause = !empty($where_conditions) ? "WHERE " . implode(" AND ", $where_conditions) : "";

// Build base queries
$countQuery = "
    SELECT COUNT(DISTINCT dt.defect_type_id) as total
    FROM defect_types dt
    LEFT JOIN defect_type_vehicle_types dtvt ON dt.defect_type_id = dtvt.defect_type_id
    {$where_clause}
";

$dataQuery = "
    SELECT 
        dt.*,
        (SELECT GROUP_CONCAT(vt.name) 
         FROM defect_type_vehicle_types dtvt 
         JOIN vehicle_types vt ON dtvt.vehicle_type_id = vt.vehicle_type_id 
         WHERE dtvt.defect_type_id = dt.defect_type_id) as vehicle_types
    FROM defect_types dt
    {$where_clause}
";

// Calculate pagination
$paginationHelper->calculatePagination($countQuery, $params);

// Check if this is an AJAX request
if ($paginationHelper->isAjaxRequest()) {
    // Get data with pagination
    $dataQueryResult = $paginationHelper->buildDataQuery($dataQuery, $params, "ORDER BY dt.name");
    $defect_types = $paginationHelper->executeDataQuery($dataQueryResult['query'], $dataQueryResult['params']);
    
    // Send AJAX response
    $paginationHelper->sendAjaxResponse($defect_types, 'defect_types');
}

// Set page title for header
$page_title = "Defect Catalog";
?>

<?php include 'includes/header.php'; ?>
    <link href="assets/css/style.css" rel="stylesheet">
    <style>
        .search-buttons .btn { height: 38px; border-radius: 0.5rem; display: flex; align-items: center; justify-content: center; padding: 0.375rem 0.75rem; font-weight: 500; font-size: 1rem; line-height: 1.5; }
        .search-buttons { display: flex; gap: 0.5rem; }
        .search-buttons .btn-primary, .search-buttons .btn-secondary { flex: 1; min-width: auto; box-shadow: 0 2px 4px rgba(0,0,0,0.1); transition: transform 0.3s, box-shadow 0.3s; }
        .search-buttons .btn:hover { transform: translateY(-1px); box-shadow: 0 4px 8px rgba(0,0,0,0.1); }
        .btn-primary, .btn-secondary { border-radius: 0.5rem; box-shadow: 0 2px 4px rgba(0,0,0,0.1); transition: transform 0.3s, box-shadow 0.3s; }
        .btn-primary:hover, .btn-secondary:hover { transform: translateY(-1px); box-shadow: 0 4px 8px rgba(0,0,0,0.1); }
        .table { margin-bottom: 0; table-layout: fixed; width: 100%; }
        .table th, .table td { padding: 12px 8px; vertical-align: middle; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .table th:nth-child(1), .table td:nth-child(1) { width: 20%; }
        .table th:nth-child(2), .table td:nth-child(2) { width: 35%; }
        .table th:nth-child(3), .table td:nth-child(3) { width: 20%; }
        .table th:nth-child(4), .table td:nth-child(4) { width: 15%; }
        .table th:nth-child(5), .table td:nth-child(5) { width: 10%; }
        .badge { font-size: 0.85rem; padding: 0.4em 0.6em; }
        .table-responsive { margin: 0; border-radius: 0.5rem; box-shadow: 0 0 10px rgba(0,0,0,0.05); }
        .table-hover tbody tr:hover { background-color: rgba(0,0,0,0.02); }
        .btn-group-sm > .btn { padding: 0.25rem 0.5rem; }
        .table tbody tr { min-height: 60px; }
        .loading-spinner { display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 2rem; }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="d-flex justify-content-between align-items-center mb-4 px-3">
            <h2 class="mb-0">Defect Catalog</h2>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addDefectTypeModal">
                <i class="bi bi-plus-circle"></i> Add Defect Type
            </button>
        </div>
        <div id="messageContainer" class="alert d-none mb-4"></div>
        <div class="card mb-4">
            <div class="card-body">
                <form id="searchForm" class="row g-3 align-items-end">
                    <div class="col-md-5">
                        <label class="form-label">Search</label>
                        <input type="text" class="form-control" id="searchInput" name="search" 
                               value="<?php echo htmlspecialchars($search); ?>" 
                               placeholder="Search by name or description">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Vehicle Type</label>
                        <select class="form-select" id="typeFilter" name="vehicle_type">
                            <option value="">All Vehicle Types</option>
                            <?php foreach ($vehicle_types as $vt): ?>
                                <option value="<?php echo $vt['vehicle_type_id']; ?>"
                                        <?php echo $vehicle_type == $vt['vehicle_type_id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($vt['name']); ?> 
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3 search-buttons">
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
        <div class="card">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Description</th>
                                <th>Vehicle Types</th>
                                <th>Created</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody id="defectTypesTableBody">
                            <tr>
                                <td colspan="5" class="text-center py-4">
                                    <div class="loading-spinner">
                                        <div class="spinner-border text-primary mb-2" role="status">
                                            <span class="visually-hidden">Loading...</span>
                                        </div>
                                        <p>Loading defect types...</p>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <?php
                // Configure pagination component
                $paginationConfig = [
                    'tableBodyId' => 'defectTypesTableBody',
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
    <!-- Add Defect Type Modal -->
    <div class="modal fade" id="addDefectTypeModal" tabindex="-1" aria-labelledby="addDefectTypeModalLabel" aria-hidden="true">
      <div class="modal-dialog">
        <div class="modal-content">
          <form id="addDefectTypeForm">
            <div class="modal-header">
              <h5 class="modal-title" id="addDefectTypeModalLabel">Add Defect Type</h5>
              <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
              <div class="mb-3">
                <label for="defectTypeName" class="form-label">Name <span class="text-danger">*</span></label>
                <input type="text" class="form-control" id="defectTypeName" name="name" required maxlength="100">
              </div>
              <div class="mb-3">
                <label for="defectTypeDescription" class="form-label">Description <span class="text-danger">*</span></label>
                <textarea class="form-control" id="defectTypeDescription" name="description" rows="3" maxlength="500" required></textarea>
              </div>
              <div class="mb-3">
                <label for="defectTypeVehicleTypes" class="form-label">Vehicle Types <span class="text-danger">*</span></label>
                <select class="form-select" id="defectTypeVehicleTypes" name="vehicle_types[]" multiple required>
                  <?php foreach ($vehicle_types as $vt): ?>
                    <option value="<?php echo $vt['vehicle_type_id']; ?>"><?php echo htmlspecialchars($vt['name']); ?></option>
                  <?php endforeach; ?>
                </select>
                <div class="form-text">Search and select multiple vehicle types.</div>
              </div>
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
              <button type="submit" class="btn btn-primary">Add Defect Type</button>
            </div>
          </form>
        </div>
      </div>
    </div>
    <!-- Edit Defect Type Modal -->
    <div class="modal fade" id="editDefectTypeModal" tabindex="-1" aria-labelledby="editDefectTypeModalLabel" aria-hidden="true">
      <div class="modal-dialog">
        <div class="modal-content">
          <form id="editDefectTypeForm">
            <div class="modal-header">
              <h5 class="modal-title" id="editDefectTypeModalLabel">Edit Defect Type</h5>
              <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
              <input type="hidden" id="editDefectTypeId" name="defect_type_id">
              <div class="mb-3">
                <label for="editDefectTypeName" class="form-label">Name <span class="text-danger">*</span></label>
                <input type="text" class="form-control" id="editDefectTypeName" name="name" required maxlength="100">
              </div>
              <div class="mb-3">
                <label for="editDefectTypeDescription" class="form-label">Description <span class="text-danger">*</span></label>
                <textarea class="form-control" id="editDefectTypeDescription" name="description" rows="3" maxlength="500" required></textarea>
              </div>
              <div class="mb-3">
                <label for="editDefectTypeVehicleTypes" class="form-label">Vehicle Types <span class="text-danger">*</span></label>
                <select class="form-select" id="editDefectTypeVehicleTypes" name="vehicle_types[]" multiple required>
                  <?php foreach ($vehicle_types as $vt): ?>
                    <option value="<?php echo $vt['vehicle_type_id']; ?>"><?php echo htmlspecialchars($vt['name']); ?></option>
                  <?php endforeach; ?>
                </select>
                <div class="form-text">Search and select multiple vehicle types.</div>
              </div>
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
              <button type="submit" class="btn btn-primary">Save Changes</button>
            </div>
          </form>
        </div>
      </div>
    </div>
    <!-- View Defect Type Modal -->
    <div class="modal fade" id="viewDefectTypeModal" tabindex="-1" aria-labelledby="viewDefectTypeModalLabel" aria-hidden="true">
      <div class="modal-dialog">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title" id="viewDefectTypeModalLabel">View Defect Type</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            <div class="mb-3">
              <label class="form-label fw-bold">Name</label>
              <p id="viewDefectTypeName" class="form-control-plaintext"></p>
            </div>
            <div class="mb-3">
              <label class="form-label fw-bold">Description</label>
              <p id="viewDefectTypeDescription" class="form-control-plaintext"></p>
            </div>
            <div class="mb-3">
              <label class="form-label fw-bold">Vehicle Types</label>
              <p id="viewDefectTypeVehicleTypes" class="form-control-plaintext"></p>
            </div>
            <div class="mb-3">
              <label class="form-label fw-bold">Created At</label>
              <p id="viewDefectTypeCreatedAt" class="form-control-plaintext"></p>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
          </div>
        </div>
      </div>
    </div>
    <script>
    let deleteDefectTypeId = null;
    let deleteDefectTypeName = null;
    let pagination = null;

    document.addEventListener('DOMContentLoaded', function() {
        // Initialize Select2 for vehicle type dropdowns
        $('#defectTypeVehicleTypes').select2({
            placeholder: "Select vehicle types...",
            allowClear: true,
            width: '100%',
            theme: 'bootstrap-5',
            closeOnSelect: false
        });
        
        $('#editDefectTypeVehicleTypes').select2({
            placeholder: "Select vehicle types...",
            allowClear: true,
            width: '100%',
            theme: 'bootstrap-5',
            closeOnSelect: false
        });
        
        // Initialize pagination with new component
        pagination = new PaginationManager({
            endpoint: 'defect_catalog.php',
            tableBodyId: 'defectTypesTableBody',
            searchFormId: 'searchForm',
            searchInputId: 'searchInput',
            clearSearchBtnId: 'clearFilters',
            rowsPerPageId: 'rowsPerPage',
            paginationInfoId: 'paginationInfo',
            prevPageBtnId: 'prevPageBtn',
            nextPageBtnId: 'nextPageBtn',
            loadingMessage: '',
            errorMessage: 'Error loading defect types. Please try again.',
            noDataMessage: 'No defect types found',
            loadingColspan: 5,
            currentPage: <?php echo $paginationHelper->getJavaScriptVars()['currentPage']; ?>,
            rowsPerPage: <?php echo $paginationHelper->getJavaScriptVars()['rowsPerPage']; ?>,
            totalPages: <?php echo $paginationHelper->getJavaScriptVars()['totalPages']; ?>,
            totalRecords: <?php echo $paginationHelper->getJavaScriptVars()['totalRecords']; ?>,
            renderDataCallback: renderDefectTypesTable
        });

        // Add Defect Type Modal submit handler
        document.getElementById('addDefectTypeForm').addEventListener('submit', function(e) {
            e.preventDefault();
            const form = e.target;
            const name = form.name.value.trim();
            const description = form.description.value.trim();
            const vehicleTypes = $('#defectTypeVehicleTypes').val() || [];
            if (!name || !description || vehicleTypes.length === 0) {
                Swal.fire('Required', 'Name, description, and at least one vehicle type are required.', 'warning');
                return;
            }
            fetch('api/add_defect_type.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ name, description, vehicle_types: vehicleTypes })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Success',
                        text: 'Defect type added successfully!',
                        timer: 1500,
                        showConfirmButton: false
                    });
                    var modal = bootstrap.Modal.getInstance(document.getElementById('addDefectTypeModal'));
                    modal.hide();
                    form.reset();
                    pagination.refresh();
                } else {
                    Swal.fire('Error', data.message || 'Failed to add defect type.', 'error');
                }
            })
            .catch(() => {
                Swal.fire('Error', 'Failed to add defect type.', 'error');
            });
        });

        // Search form submission (Enter key or Search button click)
        document.getElementById('searchForm').addEventListener('submit', function(e) {
            e.preventDefault();
            const searchInput = document.getElementById('searchInput');
            pagination.currentSearch = searchInput.value;
            pagination.currentPage = 1;
            pagination.loadData();
        });

        // Vehicle type filter change
        document.getElementById('typeFilter').addEventListener('change', function() {
            // Update URL with vehicle type filter (uses 'type' param expected by paginator)
            const url = new URL(window.location);
            if (this.value) { url.searchParams.set('type', this.value); }
            else { url.searchParams.delete('type'); }
            window.history.replaceState({}, '', url);
            
            pagination.currentPage = 1;
            pagination.loadData();
        });

        // Clear button resets filters and URL params
        const clearBtn = document.getElementById('clearFilters');
        if (clearBtn) {
            clearBtn.addEventListener('click', function() {
                const searchInput = document.getElementById('searchInput');
                const typeFilter = document.getElementById('typeFilter');
                if (searchInput) searchInput.value = '';
                if (typeFilter) typeFilter.value = '';

                const url = new URL(window.location);
                url.searchParams.delete('search');
                url.searchParams.delete('type');
                window.history.replaceState({}, '', url);

                pagination.currentSearch = '';
                pagination.currentPage = 1;
                pagination.loadData();
            });
        }
        
        // Reinitialize Select2 when modals are shown
        $('#addDefectTypeModal').on('shown.bs.modal', function() {
            $('#defectTypeVehicleTypes').select2({
                placeholder: "Select vehicle types...",
                allowClear: true,
                width: '100%',
                theme: 'bootstrap-5',
                closeOnSelect: false
            });
        });
        
        $('#editDefectTypeModal').on('shown.bs.modal', function() {
            $('#editDefectTypeVehicleTypes').select2({
                placeholder: "Select vehicle types...",
                allowClear: true,
                width: '100%',
                theme: 'bootstrap-5',
                closeOnSelect: false
            });
        });
        
        // Destroy Select2 when modals are hidden to prevent conflicts
        $('#addDefectTypeModal').on('hidden.bs.modal', function() {
            $('#defectTypeVehicleTypes').select2('destroy');
        });
        
        $('#editDefectTypeModal').on('hidden.bs.modal', function() {
            $('#editDefectTypeVehicleTypes').select2('destroy');
        });
    });
    function renderDefectTypesTable(data, tableBody) {
        tableBody.innerHTML = ''; // Clear loading row
        const defectTypes = data.defect_types || [];
        
        if (defectTypes.length === 0) {
            tableBody.innerHTML = `
                <tr>
                    <td colspan="5" class="text-center py-4">
                        <i class="bi bi-collection fs-1 text-muted"></i>
                        <p class="mt-3">No defect types found</p>
                    </td>
                </tr>`;
            return;
        }
        
        defectTypes.forEach(item => {
            let vehicleTypesDisplay = 'N/A';
            if (item.vehicle_types) {
                const types = item.vehicle_types.split(',');
                vehicleTypesDisplay = types.map(type => PaginationManager.escapeHtml(type)).join(', ');
            }
            const createdDate = item.created_at ? PaginationManager.escapeHtml(item.created_at.substr(0, 10)) : '';
            const row = document.createElement('tr');
            row.innerHTML = `
                <td>${PaginationManager.escapeHtml(item.name)}</td>
                <td>${PaginationManager.escapeHtml(item.description)}</td>
                <td>${vehicleTypesDisplay}</td>
                <td>${createdDate}</td>
                <td>
                    <div class="btn-group btn-group-sm">
                        <button type="button" class="btn btn-outline-primary" 
                                onclick="viewDefectType(${item.defect_type_id})"
                                title="View">
                            <i class="bi bi-eye"></i>
                        </button>
                        <button type="button" class="btn btn-outline-secondary"
                                onclick="editDefectType(${item.defect_type_id})"
                                title="Edit">
                            <i class="bi bi-pencil"></i>
                        </button>
                        <button type="button" class="btn btn-outline-danger"
                                onclick="confirmDelete(${item.defect_type_id}, '${PaginationManager.escapeHtml(item.name)}')"
                                title="Delete">
                            <i class="bi bi-trash"></i>
                        </button>
                    </div>
                </td>`;
            tableBody.appendChild(row);
        });
    }
    function escapeHtml(str) {
        if (str === null || str === undefined) return '';
        return str.toString()
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;");
    }
    function viewDefectType(id) {
        // Fetch defect type details via AJAX
        fetch(`api/get_defect_type.php?id=${id}`)
            .then(response => response.json())
            .then(data => {
                if (data.success && data.data) {
                    const defect = data.data;
                    document.getElementById('viewDefectTypeName').textContent = defect.name;
                    document.getElementById('viewDefectTypeDescription').textContent = defect.description || 'N/A';
                    
                    // Format vehicle types
                    const vehicleTypes = defect.vehicle_type_names ? 
                        defect.vehicle_type_names.join(', ') : 
                        'N/A';
                    document.getElementById('viewDefectTypeVehicleTypes').textContent = vehicleTypes;
                    
                    // Format created date
                    const createdAt = defect.created_at ? 
                        new Date(defect.created_at).toLocaleString() : 
                        'N/A';
                    document.getElementById('viewDefectTypeCreatedAt').textContent = createdAt;
                    
                    // Show modal
                    var modal = new bootstrap.Modal(document.getElementById('viewDefectTypeModal'));
                    modal.show();
                } else {
                    Swal.fire('Error', data.message || 'Failed to load defect type details.', 'error');
                }
            })
            .catch(() => {
                Swal.fire('Error', 'Failed to load defect type details.', 'error');
            });
    }
    function editDefectType(id) {
        // Fetch defect type details via AJAX
        fetch(`api/get_defect_type.php?id=${id}`)
            .then(response => response.json())
            .then(data => {
                if (data.success && data.data) {
                    const defect = data.data;
                    document.getElementById('editDefectTypeId').value = defect.defect_type_id;
                    document.getElementById('editDefectTypeName').value = defect.name;
                    document.getElementById('editDefectTypeDescription').value = defect.description || '';
                    // Set vehicle types for Select2
                    if (defect.vehicle_type_ids && defect.vehicle_type_ids.length > 0) {
                        $('#editDefectTypeVehicleTypes').val(defect.vehicle_type_ids).trigger('change');
                    } else {
                        $('#editDefectTypeVehicleTypes').val(null).trigger('change');
                    }
                    var modal = new bootstrap.Modal(document.getElementById('editDefectTypeModal'));
                    modal.show();
                } else {
                    Swal.fire('Error', data.message || 'Failed to load defect type details.', 'error');
                }
            })
            .catch(() => {
                Swal.fire('Error', 'Failed to load defect type details.', 'error');
            });
    }
    // Handle edit form submit
    document.getElementById('editDefectTypeForm').addEventListener('submit', function(e) {
        e.preventDefault();
        const form = e.target;
        const defect_type_id = form.defect_type_id.value;
        const name = form.name.value.trim();
        const description = form.description.value.trim();
        const vehicleTypes = $('#editDefectTypeVehicleTypes').val() || [];
        if (!name || !description || vehicleTypes.length === 0) {
            Swal.fire('Required', 'Name, description, and at least one vehicle type are required.', 'warning');
            return;
        }
        fetch('api/update_defect+defect_type.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ defect_type_id, name, description, vehicle_types: vehicleTypes })
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                Swal.fire({
                    icon: 'success',
                    title: 'Success',
                    text: 'Defect type updated successfully!',
                    timer: 1500,
                    showConfirmButton: false
                });
                var modal = bootstrap.Modal.getInstance(document.getElementById('editDefectTypeModal'));
                modal.hide();
                form.reset();
                pagination.refresh();
            } else {
                Swal.fire('Error', data.message || 'Failed to update defect type.', 'error');
            }
        })
        .catch(() => {
            Swal.fire('Error', 'Failed to update defect type.', 'error');
        });
    });
    function confirmDelete(defectTypeId, defectTypeName) {
        Swal.fire({
            icon: 'warning',
            title: 'Delete Defect Type?',
            text: `Are you sure you want to delete defect type "${PaginationManager.escapeHtml(defectTypeName)}"?`,
            showCancelButton: true,
            confirmButtonText: 'Yes, delete it!',
            cancelButtonText: 'Cancel',
            confirmButtonColor: '#d33',
            cancelButtonColor: '#3085d6',
            focusCancel: true
        }).then((result) => {
            if (result.isConfirmed) {
                fetch('api/delete_defect_type.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ defect_type_id: defectTypeId })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        Swal.fire({
                            icon: 'success',
                            title: 'Deleted!',
                            text: `Defect type "${defectTypeName}" has been deleted successfully`,
                            timer: 1500,
                            showConfirmButton: false
                        }).then(() => {
                            pagination.refresh();
                        });
                    } else {
                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: data.message || 'Error deleting defect type'
                        });
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    Swal.fire({
                        icon: 'error',
                        title: 'Error',
                        text: 'An error occurred while deleting the defect type'
                    });
                });
            }
        });
    }
    </script>

<?php include 'includes/footer.php'; ?> 