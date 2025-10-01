<?php
require_once 'includes/session_config.php';
require_once 'includes/auth_check.php';
require_once 'config/database.php';
require_once 'includes/components/PaginationHelper.php';

// Get filter parameters
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$vehicle_type = isset($_GET['vehicle_type']) ? $_GET['vehicle_type'] : (isset($_GET['type']) ? $_GET['type'] : '');
$archive_filter = isset($_GET['archive']) ? $_GET['archive'] : '';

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
    $where_conditions[] = "(ri.name LIKE ? OR ri.description LIKE ? OR ri.work_description LIKE ?)";
    $params = array_merge($params, [$searchParam, $searchParam, $searchParam]);
}

if (!empty($vehicle_type)) {
    $where_conditions[] = "EXISTS (
        SELECT 1 FROM repair_item_vehicle_types rivt2 
        WHERE rivt2.repair_item_id = ri.repair_item_id 
        AND rivt2.vehicle_type_id = ?
    )";
    $params[] = $vehicle_type;
}

if ($archive_filter !== '') {
    if ($archive_filter == 'archived') {
        // Filter for archived items
        $where_conditions[] = "ri.is_active = FALSE";
    } else if ($archive_filter == 'active') {
        // Filter for active items
        $where_conditions[] = "ri.is_active = TRUE";
    }
    // If 'all', show both active and archived
}

$where_clause = !empty($where_conditions) ? "WHERE " . implode(" AND ", $where_conditions) : "";

// Build base queries
$countQuery = "
    SELECT COUNT(DISTINCT ri.repair_item_id) as total
    FROM repair_items ri
    LEFT JOIN repair_item_vehicle_types rivt ON ri.repair_item_id = rivt.repair_item_id
    {$where_clause}
";

$dataQuery = "
    SELECT 
        ri.*,
        (SELECT GROUP_CONCAT(vt.name) 
         FROM repair_item_vehicle_types rivt 
         JOIN vehicle_types vt ON rivt.vehicle_type_id = vt.vehicle_type_id 
         WHERE rivt.repair_item_id = ri.repair_item_id) as vehicle_types,
        CASE 
            WHEN ri.has_parts = 1 THEN (
                SELECT COUNT(DISTINCT inventory_id) 
                FROM repair_item_parts 
                WHERE repair_item_id = ri.repair_item_id
            )
            ELSE 0 
        END as parts_count,
        CASE 
            WHEN ri.has_parts = 1 THEN (
                SELECT GROUP_CONCAT(CONCAT(i.part_name_number, ' (', rip.quantity, ')')
                    ORDER BY i.part_name_number)
                FROM repair_item_parts rip
                JOIN inventory i ON rip.inventory_id = i.inventory_id
                WHERE rip.repair_item_id = ri.repair_item_id
            )
            ELSE NULL 
        END as parts_list
    FROM repair_items ri
    {$where_clause}
";

// Calculate pagination
$paginationHelper->calculatePagination($countQuery, $params);

// Check if this is an AJAX request
if ($paginationHelper->isAjaxRequest()) {
    // Get data with pagination
    $dataQueryResult = $paginationHelper->buildDataQuery($dataQuery, $params, "ORDER BY ri.name");
    $repair_items = $paginationHelper->executeDataQuery($dataQueryResult['query'], $dataQueryResult['params']);
    
    // Send AJAX response
    $paginationHelper->sendAjaxResponse($repair_items, 'repair_items');
}

// Set page title for header
$page_title = "Repair Items";
?>

<?php include 'includes/header.php'; ?>
    <style>
        /* Custom styles for the search area buttons */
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
        
        /* Match the Search/Clear buttons to Add Repair Item button */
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
        
        /* Make all primary buttons consistent */
        .btn-primary, .btn-secondary {
            border-radius: 0.5rem;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            transition: transform 0.3s, box-shadow 0.3s;
        }
        
        .btn-primary:hover, .btn-secondary:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }

        /* Table layout improvements */
        .table {
            margin-bottom: 0;
            table-layout: fixed;
            width: 100%;
        }

        .table th {
            background-color: #f8f9fa;
            padding: 12px 8px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .table td {
            padding: 12px 8px;
            vertical-align: middle;
        }

        /* Column width adjustments */
        .table th:nth-child(1), /* Name */
        .table td:nth-child(1) {
            width: 12%;
        }

        .table th:nth-child(2), /* Description */
        .table td:nth-child(2) {
            width: 15%;
        }

        .table th:nth-child(3), /* Work Description */
        .table td:nth-child(3) {
            width: 22%;
        }

        .table th:nth-child(4), /* Vehicle Types */
        .table td:nth-child(4) {
            width: 10%;
        }

        .table th:nth-child(5), /* Labor Hours */
        .table td:nth-child(5) {
            width: 8%;
        }

        .table th:nth-child(6), /* Parts */
        .table td:nth-child(6) {
            width: 10%;
        }

        .table th:nth-child(7), /* Status */
        .table td:nth-child(7) {
            width: 8%;
        }

        .table th:nth-child(8), /* Total Cost */
        .table td:nth-child(8) {
            width: 10%;
        }

        .table th:nth-child(9), /* Actions */
        .table td:nth-child(9) {
            width: 10%;
        }

        /* Cell content styling */
        .table td > div {
            max-height: 100px;
            overflow-y: auto;
        }

        .table td .text-wrap {
            white-space: pre-line;
            word-break: break-word;
        }

        /* Improve badge appearance */
        .badge {
            font-size: 0.85rem;
            padding: 0.4em 0.6em;
        }


        /* Vehicle type badges */
        .badge.badge-vehicle-type {
            background-color: #17a2b8;
            color: white;
            font-size: 0.75rem;
            margin: 1px;
        }

        /* Improve table responsiveness */
        .table-responsive {
            margin: 0;
            border-radius: 0.5rem;
            box-shadow: 0 0 10px rgba(0,0,0,0.05);
        }

        /* Row hover effect */
        .table-hover tbody tr:hover {
            background-color: rgba(0,0,0,0.02);
        }

        /* Action buttons styling */
        .btn-group-sm > .btn {
            padding: 0.25rem 0.5rem;
        }

        /* Ensure consistent row height */
        .table tbody tr {
            min-height: 60px;
        }

        
        /* Loading spinner */
        .loading-spinner {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 2rem;
        }
    </style>


    <div class="container-fluid">
        <div class="d-flex justify-content-between align-items-center mb-4 px-3">
            <h2 class="mb-0">Repair Items</h2>
            <a href="repair_item_add.php" class="btn btn-primary">
                <i class="bi bi-plus-circle"></i> Add Repair Item
            </a>
        </div>

        <!-- Message Container -->
        <div id="messageContainer" class="alert d-none mb-4"></div>

        <!-- Search and Filters -->
        <div class="card mb-4">
            <div class="card-body">
                <form id="searchForm" class="row g-3 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label">Search</label>
                        <input type="text" class="form-control" id="searchInput" name="search" 
                               value="<?php echo htmlspecialchars($search); ?>" 
                               placeholder="Search by name, description, or work details">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Vehicle Type</label>
                        <select class="form-select" id="vehicleTypeFilter" name="vehicle_type">
                            <option value="">All Vehicle Types</option>
                            <?php foreach ($vehicle_types as $vt): ?>
                                <option value="<?php echo $vt['vehicle_type_id']; ?>"
                                        <?php echo $vehicle_type == $vt['vehicle_type_id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($vt['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Status</label>
                        <select class="form-select" id="archiveFilter" name="archive">
                            <option value="">All Items</option>
                            <option value="active" <?php echo $archive_filter === 'active' ? 'selected' : ''; ?>>Active Only</option>
                            <option value="archived" <?php echo $archive_filter === 'archived' ? 'selected' : ''; ?>>Archived Only</option>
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

        <!-- Repair Items Table -->
        <div class="card">
            <div class="card-body">
                
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Description</th>
                                <th>Work Description</th>
                                <th>Vehicle Types</th>
                                <th>Labor Hours</th>
                                <th>Parts</th>
                                <th>Status</th>
                                <th>Total Cost</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody id="repairItemsTableBody">
                            <!-- Table content will be loaded via JavaScript -->
                                <tr>
                                    <td colspan="9" class="text-center py-4">
                                    <div class="loading-spinner">
                                        <div class="spinner-border text-primary mb-2" role="status">
                                            <span class="visually-hidden">Loading...</span>
                                        </div>
                                        <p>Loading repair items...</p>
                                        </div>
                                    </td>
                                </tr>
                        </tbody>
                    </table>
                </div>
                
                <?php
                // Configure pagination component
                $paginationConfig = [
                    'tableBodyId' => 'repairItemsTableBody',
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

    <script>
    // Initialize PaginationManager
    let pagination;
    let tooltipList = [];

    document.addEventListener('DOMContentLoaded', function() {
        // Initialize PaginationManager
        pagination = new PaginationManager({
            endpoint: 'repair_items.php',
            tableBodyId: 'repairItemsTableBody',
            searchFormId: 'searchForm',
            searchInputId: 'searchInput',
            clearSearchBtnId: 'clearFilters',
            rowsPerPageId: 'rowsPerPage',
            paginationInfoId: 'paginationInfo',
            prevPageBtnId: 'prevPageBtn',
            nextPageBtnId: 'nextPageBtn',
            loadingMessage: '',
            errorMessage: 'Error loading repair items. Please try again.',
            noDataMessage: 'No repair items found',
            loadingColspan: 8,
            currentPage: <?php echo $paginationHelper->getJavaScriptVars()['currentPage']; ?>,
            rowsPerPage: <?php echo $paginationHelper->getJavaScriptVars()['rowsPerPage']; ?>,
            totalPages: <?php echo $paginationHelper->getJavaScriptVars()['totalPages']; ?>,
            totalRecords: <?php echo $paginationHelper->getJavaScriptVars()['totalRecords']; ?>,
            renderDataCallback: renderRepairItemsTable
        });

        // Vehicle Type filter change
        document.getElementById('vehicleTypeFilter').addEventListener('change', function() {
            // Update URL with vehicle type filter (uses 'type' param expected by paginator)
            const url = new URL(window.location);
            if (this.value) { url.searchParams.set('type', this.value); }
            else { url.searchParams.delete('type'); }
            window.history.replaceState({}, '', url);
            
            pagination.currentPage = 1;
            pagination.loadData();
        });

        // Archive filter change
        document.getElementById('archiveFilter').addEventListener('change', function() {
            // Update URL with archive filter
            const url = new URL(window.location);
            if (this.value) { url.searchParams.set('archive', this.value); }
            else { url.searchParams.delete('archive'); }
            window.history.replaceState({}, '', url);
            
            pagination.currentPage = 1;
            pagination.loadData();
        });

        // Clear button resets all filters and URL params
        document.getElementById('clearFilters').addEventListener('click', function() {
            document.getElementById('searchInput').value = '';
            document.getElementById('vehicleTypeFilter').value = '';
            document.getElementById('archiveFilter').value = '';
            
            // Clear URL parameters
            const url = new URL(window.location);
            url.searchParams.delete('search');
            url.searchParams.delete('type');
            url.searchParams.delete('archive');
            window.history.replaceState({}, '', url);
            
            pagination.currentSearch = '';
            pagination.currentPage = 1;
            pagination.loadData();
        });
    });

    function renderRepairItemsTable(data, tableBody) {
        tableBody.innerHTML = ''; // Clear loading row
        const repairItems = data.repair_items || [];

        if (repairItems.length === 0) {
            tableBody.innerHTML = `
                <tr>
                    <td colspan="9" class="text-center py-4">
                        <i class="bi bi-tools fs-1 text-muted"></i>
                        <p class="mt-3">No repair items found</p>
                    </td>
                </tr>`;
            return;
        }

        repairItems.forEach(item => {
            const row = document.createElement('tr');
            
            // Vehicle types badges
            let vehicleTypesBadges = 'N/A';
            if (item.vehicle_types) {
                const types = item.vehicle_types.split(',');
                vehicleTypesBadges = types.map(type => 
                    `<span class="badge badge-vehicle-type me-1">${escapeHtml(type)}</span>`
                ).join('');
            }
            
            // Parts display
            let partsDisplay = '<span class="badge bg-secondary">No parts</span>';
            if (parseInt(item.parts_count) > 0) {
                const partsList = item.parts_list ? escapeHtml(item.parts_list).replace(/,/g, '<br>') : '';
                partsDisplay = `
                    <div class="d-flex align-items-center">
                        <span class="badge bg-success me-2">Yes</span>
                        <span class="badge bg-secondary" 
                              data-bs-toggle="tooltip" 
                              data-bs-html="true"
                              title="Associated Parts:<br>${partsList}">
                            ${item.parts_count} parts
                        </span>
                    </div>`;
            }
            
            // Status display
            const statusDisplay = item.is_active == 1 ? 'Active' : 'Archived';

            row.innerHTML = `
                <td>${escapeHtml(item.name)}</td>
                <td>${escapeHtml(item.description)}</td>
                <td>
                    <div class="text-wrap" style="max-width: 300px;">
                        ${item.work_description ? nl2br(escapeHtml(item.work_description)) : ''}
                    </div>
                </td>
                <td>${vehicleTypesBadges}</td>
                <td>
                    ${parseFloat(item.estimated_hours).toFixed(1)} hrs
                </td>
                <td>${partsDisplay}</td>
                <td>${statusDisplay}</td>
                <td>
                    $${parseFloat(item.total_estimated_cost).toFixed(2)}
                </td>
                <td>
                    <div class="btn-group btn-group-sm">
                        <button type="button" class="btn btn-outline-primary" 
                                onclick="viewRepairItem(${item.repair_item_id})"
                                title="View">
                            <i class="bi bi-eye"></i>
                        </button>
                        <button type="button" class="btn btn-outline-secondary"
                                onclick="editRepairItem(${item.repair_item_id})"
                                title="Edit">
                            <i class="bi bi-pencil"></i>
                        </button>
                        ${item.is_active == 1 ? 
                            `<button type="button" class="btn btn-outline-warning"
                                    onclick="confirmArchive(${item.repair_item_id}, '${escapeHtml(item.name)}')"
                                    title="Archive">
                                <i class="bi bi-archive"></i>
                            </button>` : 
                            `<button type="button" class="btn btn-outline-success"
                                    onclick="confirmUnarchive(${item.repair_item_id}, '${escapeHtml(item.name)}')"
                                    title="Unarchive">
                                <i class="bi bi-arrow-clockwise"></i>
                            </button>`
                        }
                        <button type="button" class="btn btn-outline-danger"
                                onclick="confirmDelete(${item.repair_item_id}, '${escapeHtml(item.name)}')"
                                title="Delete">
                            <i class="bi bi-trash"></i>
                        </button>
                    </div>
                </td>`;
                
            tableBody.appendChild(row);
        });
    }



    function initializeTooltips() {
        const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
        tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl, {
                placement: 'top'
            });
        });
    }

    function destroyTooltips() {
        tooltipList.forEach(tooltip => {
            if (tooltip && tooltip.dispose) {
                tooltip.dispose();
            }
        });
        tooltipList = [];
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

    function nl2br(str) {
        return str.replace(/\n/g, '<br>');
    }
    
    function viewRepairItem(id) {
        window.location.href = `repair_item_view.php?id=${id}`;
    }

    function editRepairItem(id) {
        window.location.href = `repair_item_edit.php?id=${id}`;
    }

    function confirmArchive(repairItemId, repairItemName) {
        Swal.fire({
            title: 'Archive Repair Item?',
            text: `Are you sure you want to archive repair item "${repairItemName}"?`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#f39c12',
            cancelButtonColor: '#3085d6',
            confirmButtonText: 'Yes, archive it!'
        }).then((result) => {
            if (result.isConfirmed) {
                archiveRepairItem(repairItemId, repairItemName);
            }
        });
    }

    function confirmUnarchive(repairItemId, repairItemName) {
        Swal.fire({
            title: 'Unarchive Repair Item?',
            text: `Are you sure you want to unarchive repair item "${repairItemName}"?`,
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#28a745',
            cancelButtonColor: '#3085d6',
            confirmButtonText: 'Yes, unarchive it!'
        }).then((result) => {
            if (result.isConfirmed) {
                unarchiveRepairItem(repairItemId, repairItemName);
            }
        });
    }

    function confirmDelete(repairItemId, repairItemName) {
        Swal.fire({
            title: 'Delete Repair Item?',
            text: `Are you sure you want to delete repair item "${repairItemName}"?`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#3085d6',
            confirmButtonText: 'Yes, delete it!'
        }).then((result) => {
            if (result.isConfirmed) {
                deleteRepairItem(repairItemId, repairItemName);
            }
            });
        }

    function archiveRepairItem(repairItemId, repairItemName) {
        fetch('./api/toggle_repair_item_status.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                repair_item_id: repairItemId,
                is_active: false
            }),
            credentials: 'same-origin'
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                Swal.fire({
                    icon: 'success',
                    title: 'Archived!',
                    text: `Repair item "${repairItemName}" has been archived successfully`,
                    timer: 1500,
                    showConfirmButton: false
                }).then(() => {
                    pagination.refresh();
                });
            } else {
                Swal.fire({
                    icon: 'error',
                    title: 'Error',
                    text: data.message || 'Error archiving repair item'
                });
            }
        })
        .catch(error => {
            console.error('Error:', error);
            Swal.fire({
                icon: 'error',
                title: 'Error',
                text: 'An error occurred while archiving the repair item.'
            });
        });
    }

    function unarchiveRepairItem(repairItemId, repairItemName) {
        fetch('./api/toggle_repair_item_status.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                repair_item_id: repairItemId,
                is_active: true
            }),
            credentials: 'same-origin'
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                Swal.fire({
                    icon: 'success',
                    title: 'Unarchived!',
                    text: `Repair item "${repairItemName}" has been unarchived successfully`,
                    timer: 1500,
                    showConfirmButton: false
                }).then(() => {
                    pagination.refresh();
                });
            } else {
                Swal.fire({
                    icon: 'error',
                    title: 'Error',
                    text: data.message || 'Error unarchiving repair item'
                });
            }
        })
        .catch(error => {
            console.error('Error:', error);
            Swal.fire({
                icon: 'error',
                title: 'Error',
                text: 'An error occurred while unarchiving the repair item.'
            });
        });
    }

    function deleteRepairItem(repairItemId, repairItemName) {
        fetch('./api/delete_repair_item.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        repair_item_id: repairItemId
            }),
            credentials: 'same-origin'
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        Swal.fire({
                            icon: 'success',
                            title: 'Deleted!',
                            text: `Repair item "${repairItemName}" has been deleted successfully`,
                            timer: 1500,
                            showConfirmButton: false
                        }).then(() => {
                            pagination.refresh();
                        });
                    } else {
                Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: data.message || 'Error deleting repair item'
                });
                }
            })
            .catch(error => {
                console.error('Error:', error);
            Swal.fire({
                icon: 'error',
                title: 'Error',
                text: 'An error occurred while deleting the repair item.'
            });
            });
        }
    </script>

<?php include 'includes/footer.php'; ?>