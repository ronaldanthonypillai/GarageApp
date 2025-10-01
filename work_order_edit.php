<?php
require_once 'includes/init.php';
require_once 'includes/session_config.php';
require_once 'includes/auth_check.php';
require_once 'config/database.php';

// Validate work_order_id
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    // Redirect or show error if ID is missing or invalid
    header('Location: work_orders.php?error=invalid_id');
    exit;
}
$work_order_id = intval($_GET['id']);

// Fetch existing work order data
$stmt = $conn->prepare("SELECT * FROM work_orders WHERE work_order_id = ?");
$stmt->execute([$work_order_id]);
$work_order = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$work_order) {
    // Redirect or show error if work order not found
    header('Location: work_orders.php?error=not_found');
    exit;
}

// Get vehicle count per customer (for fleet info)
$stmt = $conn->prepare("
    SELECT customer_id, COUNT(*) as vehicle_count 
    FROM vehicles 
    GROUP BY customer_id
");
$stmt->execute();
$customer_vehicle_counts = [];
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $customer_vehicle_counts[$row['customer_id']] = $row['vehicle_count'];
}

// Get last service date per vehicle (from work orders, excluding the current work order)
$stmt = $conn->prepare("
    SELECT v.vehicle_id, MAX(wo.created_at) as last_service_date
    FROM vehicles v
    LEFT JOIN work_orders wo ON v.vehicle_id = wo.vehicle_id AND wo.work_order_id != ?
    WHERE wo.status IN ('Completed', 'Closed')
    GROUP BY v.vehicle_id
");
$stmt->execute([$work_order_id]);
$vehicle_last_service = [];
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    if ($row['last_service_date']) {  // Only store if there's actually a service date
        $vehicle_last_service[$row['vehicle_id']] = $row['last_service_date'];
    }
}

// Fetch associated defects
$stmt = $conn->prepare("
    SELECT 
        d.*,
        GROUP_CONCAT(dri.repair_item_id) as linked_repair_items
    FROM defects d
    LEFT JOIN defect_repair_items dri ON d.defect_id = dri.defect_id
    WHERE d.work_order_id = ?
    GROUP BY d.defect_id
");
$stmt->execute([$work_order_id]);
$work_order_defects = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch associated work order repair items
$stmt = $conn->prepare("
    SELECT wori.* 
    FROM work_order_repair_items wori 
    WHERE wori.work_order_id = ?
");
$stmt->execute([$work_order_id]);
$work_order_repair_items_assoc = $stmt->fetchAll(PDO::FETCH_ASSOC);


// Fetch customers
$stmt = $conn->prepare("SELECT customer_id, name FROM customers ORDER BY name");
$stmt->execute();
$customers = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch vehicles (initially for the selected customer, or all if needed for JS)
$stmt = $conn->prepare("
    SELECT 
        v.vehicle_id,
        v.unit_number,
        v.make,
        v.model,
        v.year,
        v.customer_id,
        v.trim,
        v.vin,
        v.status,
        c.name as customer_name,
        vt.name as vehicle_type_name,
        vt.vehicle_type_id
    FROM vehicles v 
    LEFT JOIN customers c ON v.customer_id = c.customer_id 
    LEFT JOIN vehicle_types vt ON v.vehicle_type_id = vt.vehicle_type_id
    WHERE (v.status != 'Scrapped' AND v.status != 'Ordered') OR v.vehicle_id = ?
    ORDER BY v.unit_number
");
$stmt->execute([$work_order['vehicle_id']]);
$vehicles = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch all existing defects (for the modal, if needed, or can be filtered by JS)
$stmt = $conn->prepare("
    SELECT 
        d.*,
        GROUP_CONCAT(dri.repair_item_id) as linked_repair_items,
        v.unit_number,
        v.make,
        v.model,
        v.year,
        v.vehicle_type_id,
        vt.name as vehicle_type_name,
        wo.status as work_order_status
    FROM defects d
    LEFT JOIN vehicles v ON d.vehicle_id = v.vehicle_id
    LEFT JOIN vehicle_types vt ON v.vehicle_type_id = vt.vehicle_type_id
    LEFT JOIN defect_repair_items dri ON d.defect_id = dri.defect_id
    LEFT JOIN work_orders wo ON d.work_order_id = wo.work_order_id
    WHERE (d.status = 'Open' AND d.work_order_id IS NULL) 
       OR d.work_order_id = ? 
       OR (d.status = 'Open' AND wo.status = 'Cancelled')
    GROUP BY d.defect_id
    ORDER BY d.created_at DESC
");
$stmt->execute([$work_order_id]);
$existing_defects_all = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch repair items (excluding archived items)
$stmt = $conn->prepare("
    SELECT 
        ri.*,
        GROUP_CONCAT(DISTINCT vt.name) as vehicle_types,
        GROUP_CONCAT(DISTINCT vt.vehicle_type_id) as vehicle_type_ids,
        (
            SELECT JSON_ARRAYAGG(
                JSON_OBJECT(
                    'part_id', p.inventory_id,
                    'name', p.part_name_number,
                    'part_number', COALESCE(p.manufacturer_part_number, p.part_name_number),
                    'quantity_required', rip.quantity,
                    'stock_available', COALESCE(p.current_stock, 0)
                )
            )
            FROM repair_item_parts rip
            JOIN inventory p ON rip.inventory_id = p.inventory_id
            WHERE rip.repair_item_id = ri.repair_item_id
        ) as parts
    FROM repair_items ri
    LEFT JOIN repair_item_vehicle_types rivt ON ri.repair_item_id = rivt.repair_item_id
    LEFT JOIN vehicle_types vt ON rivt.vehicle_type_id = vt.vehicle_type_id
    WHERE ri.is_active = TRUE
    GROUP BY ri.repair_item_id
    ORDER BY ri.name
");
$stmt->execute();
$repair_items = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch mechanics
$stmt = $conn->prepare("
    SELECT m.*, GROUP_CONCAT(ms.specialty) as specialties 
    FROM mechanics m
    LEFT JOIN mechanic_specialties ms ON m.mechanic_id = ms.mechanic_id
    WHERE m.status = 'Available' OR m.mechanic_id IN (
        SELECT mechanic_id FROM mechanic_assignments 
        WHERE work_order_repair_item_id IN (
            SELECT work_order_repair_item_id FROM work_order_repair_items
            WHERE work_order_id = ?
        )
    )
    GROUP BY m.mechanic_id
    ORDER BY m.name
");
$stmt->execute([$work_order_id]);
$mechanics = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch repair bays
$stmt = $conn->prepare("SELECT * FROM repair_bays WHERE status = 'Available' ORDER BY bay_number");
$stmt->execute();
$repair_bays = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch mechanic assignments for this work order
$stmt = $conn->prepare("
    SELECT ma.*
    FROM mechanic_assignments ma
    JOIN work_order_repair_items wori ON ma.work_order_repair_item_id = wori.work_order_repair_item_id
    WHERE wori.work_order_id = ?
");
$stmt->execute([$work_order_id]);
$work_order_assignments = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Work Order - <?php echo htmlspecialchars($work_order['work_order_number']); ?> - Diesel Garage</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/jquery-datetimepicker/2.5.20/jquery.datetimepicker.min.css" rel="stylesheet">
    <!-- SweetAlert2 for better alerts -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11.7.32/dist/sweetalert2.min.css">
    <link href="assets/css/style.css" rel="stylesheet">
    <link href="assets/css/work_order_edit.css" rel="stylesheet">

</head>
<body>
    <?php include 'includes/navbar.php'; ?>

    <div class="container-fluid mt-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2>Edit Work Order <span class="text-primary"><?php echo htmlspecialchars($work_order['work_order_number']); ?></span></h2>
            <div>
                <a href="work_order_view.php?id=<?php echo $work_order_id; ?>" class="btn btn-secondary">
                    <i class="bi bi-arrow-left"></i> Back to Work Order
                </a>
            </div>
        </div>

        <div id="workOrderUpdateMessage" class="alert alert-success shadow-sm" style="display: none;">
             <div class="d-flex align-items-center">
                <i class="bi bi-check-circle-fill fs-4 me-2"></i>
                <div>
                    <strong>Work Order Updated Successfully!</strong><br>
                    Work Order Number: <span id="updatedWorkOrderNumber" class="fw-bold"><?php echo htmlspecialchars($work_order['work_order_number']); ?></span>
                    <p class="mb-0 mt-1 small">You will be redirected to the work order details page in a moment...</p>
                </div>
            </div>
        </div>
        <div id="errorMessage" class="alert alert-danger" style="display: none;"></div>
        
        <form id="workOrderEditForm" class="needs-validation" novalidate>
            <input type="hidden" name="work_order_id" value="<?php echo $work_order_id; ?>">
            <div class="row">
                <div class="col-lg-9">
                    <!-- Tabs Navigation -->
                    <ul class="nav nav-tabs mb-3" id="workOrderTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active d-flex align-items-center" id="repair-info-tab" data-bs-toggle="tab" data-bs-target="#repair-info" type="button" role="tab" aria-controls="repair-info" aria-selected="true">
                                <i class="bi bi-clipboard-check me-2"></i> Repair Information
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link d-flex align-items-center" id="repair-items-tab" data-bs-toggle="tab" data-bs-target="#repair-items" type="button" role="tab" aria-controls="repair-items" aria-selected="false">
                                <i class="bi bi-wrench me-2"></i> Repair Items
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link d-flex align-items-center" id="mechanic-assignment-tab" data-bs-toggle="tab" data-bs-target="#mechanic-assignment" type="button" role="tab" aria-controls="mechanic-assignment" aria-selected="false">
                                <i class="bi bi-person-badge me-2"></i> Mechanic Assignment
                            </button>
                        </li>

                    </ul>

                    <div class="tab-content" id="workOrderTabContent">
                        <!-- Tab 1: Basic Repair Information -->
                        <div class="tab-pane fade show active" id="repair-info" role="tabpanel" aria-labelledby="repair-info-tab">
                            <div class="card shadow-sm">
                                <div class="card-body">
                                    <div class="row g-3">
                                        <div class="col-12 mb-2">
                                            <h6 class="border-bottom pb-2 text-primary"><i class="bi bi-info-circle me-2"></i>Order Details</h6>
                                        </div>
                                        
                                        <div class="col-md-6">
                                            <label class="form-label">Date</label>
                                            <div class="input-group">
                                                <input type="text" class="form-control" name="order_date" 
                                                   value="<?php echo htmlspecialchars(substr($work_order['created_at'], 0, 10)); ?>" readonly>
                                                <span class="input-group-text"><i class="bi bi-calendar3"></i></span>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Customer <span class="text-danger">*</span></label>
                                            <select class="form-select select2" name="customer_id" id="customerSelect" required>
                                                <option value="">-- Select --</option>
                                                <?php foreach ($customers as $customer): ?>
                                                    <option value="<?php echo $customer['customer_id']; ?>" <?php echo ($customer['customer_id'] == $work_order['customer_id']) ? 'selected' : ''; ?>>
                                                        <?php echo htmlspecialchars($customer['name']); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <div class="invalid-feedback">
                                                Please select a customer.
                                            </div>
                                            <div class="info-feedback" id="customerFeedback"></div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Unit # <span class="text-danger">*</span></label>
                                            <select class="form-select select2" name="vehicle_id" id="vehicleSelect" required>
                                                <option value="">-- Please select a customer first --</option>
                                                 <?php foreach ($vehicles as $vehicle): ?>
                                                    <?php if ($vehicle['customer_id'] == $work_order['customer_id']): ?>
                                                    <option value="<?php echo $vehicle['vehicle_id']; ?>" <?php echo ($vehicle['vehicle_id'] == $work_order['vehicle_id']) ? 'selected' : ''; ?>>
                                                        <?php echo htmlspecialchars($vehicle['unit_number'] . ' - ' . $vehicle['year'] . ' ' . $vehicle['make'] . ' ' . $vehicle['model'] . ($vehicle['trim'] ? ' ' . $vehicle['trim'] : '')); ?>
                                                    </option>
                                                    <?php endif; ?>
                                                <?php endforeach; ?>
                                            </select>
                                            <div class="invalid-feedback">
                                                Please select a vehicle.
                                            </div>
                                            <div class="info-feedback" id="vehicleFeedback"></div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Current KMS <span class="text-danger">*</span></label>
                                            <input type="number" class="form-control" name="current_kms" required
                                                   min="0" step="1" pattern="[0-9]+"
                                                   value="<?php echo htmlspecialchars($work_order['current_kms']); ?>"
                                                   title="Please enter a valid number">
                                            <div class="invalid-feedback">
                                                Please enter a valid kilometer reading (positive number only).
                                            </div>
                                            <div class="valid-feedback"></div>
                                            <div class="form-text">Enter the current odometer reading</div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Customer RO #</label>
                                            <input type="text" class="form-control" name="customer_ro_number"
                                                   value="<?php echo htmlspecialchars($work_order['customer_ro_number']); ?>"
                                                   pattern="[A-Za-z0-9-]+" title="Only letters, numbers, and hyphens are allowed" maxlength="50">
                                            <div class="invalid-feedback">
                                                Only letters, numbers, and hyphens are allowed (max 50 characters).
                                            </div>
                                            <div class="valid-feedback"></div>
                                            <div class="form-text">For Skyway Coach Lines only: Customer's repair order number reference</div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Requested By <span class="text-danger">*</span></label>
                                            <input type="text" class="form-control" name="requested_by" required
                                                   value="<?php echo htmlspecialchars($work_order['requested_by']); ?>"
                                                   pattern="[A-Za-z\s\-']+" minlength="2" maxlength="100" title="Please enter a valid name">
                                            <div class="invalid-feedback">
                                                Please enter who requested this work order (2-100 characters, letters only).
                                            </div>
                                            <div class="valid-feedback"></div>
                                            <div class="form-text">Name of the person who requested this work</div>
                                        </div>
                                        
                                        <div class="col-12 mt-4">
                                            <h6 class="border-bottom pb-2 text-primary"><i class="bi bi-exclamation-triangle me-2"></i>Repairs Needed / Defects</h6>
                                            <div class="mb-3">
                                                <div class="d-flex justify-content-end mb-2">
                                                     <button type="button" class="btn btn-outline-primary btn-sm me-2" onclick="showExistingDefectsModal()">
                                                        <i class="bi bi-list-check"></i> Select Existing Defects
                                                    </button>
                                                    <button type="button" class="btn btn-outline-primary btn-sm me-2" onclick="showDefectCatalog()">
                                                        <i class="bi bi-journal-text"></i> Select From Catalog
                                                    </button>
                                                    <button type="button" class="btn btn-outline-primary btn-sm" onclick="openNewDefectModal()">
                                                        <i class="bi bi-plus-circle"></i> Add New Defect
                                                    </button>
                                                </div>
                                                <div id="defectsContainer" class="border rounded p-3 bg-light">
                                                    <div class="row bg-white py-2 fw-bold border-bottom mb-2 mx-0">
                                                        <div class="col-5">Defect Name</div>
                                                        <div class="col-5">Description</div>
                                                        <div class="col-2 text-center">Action</div>
                                                    </div>
                                                    <!-- Defects will be added here by JS -->
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Tab 2: Repair Items -->
                        <div class="tab-pane fade" id="repair-items" role="tabpanel" aria-labelledby="repair-items-tab">
                            <div class="card shadow-sm">
                                <div class="card-body">
                                    <h6 class="border-bottom pb-2 text-success"><i class="bi bi-tools me-2"></i>Select Repair Items for Each Defect</h6>
                                    <div id="defectRepairItems" class="border rounded p-3 bg-light">
                                        <!-- Table-like header for repair items selection -->
                                        <div class="row bg-white py-2 fw-bold border-bottom mb-2 mx-0">
                                            <div class="col-3">Defect</div>
                                            <div class="col-3">Description</div>
                                            <div class="col-6">Repair Items</div>
                                    </div>
                                        
                                        <!-- Empty state message -->
                                        <div id="noRepairItemsMessage" class="text-center py-4 text-muted">
                                            <i class="bi bi-tools display-4"></i>
                                            <p class="mt-3">No repair items have been added yet.</p>
                                            <p>Please add defects in the Repair Information tab first.</p>
                                        </div>
                                    </div>
                                    
                                    <!-- Instructions for repair items -->
                                    <div class="alert alert-info mt-3">
                                        <i class="bi bi-info-circle me-2"></i>
                                        <span>Select appropriate repair items for each defect. You can add repair items later if needed.</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Tab 3: Mechanic Assignment -->
                        <div class="tab-pane fade" id="mechanic-assignment" role="tabpanel" aria-labelledby="mechanic-assignment-tab">
                            <div class="card shadow-sm">
                                <div class="card-body">
                                    <h6 class="border-bottom pb-2 text-warning"><i class="bi bi-person-badge me-2"></i>Assign Mechanics to Repair Tasks</h6>
                                    <div id="repairItemAssignments" class="border rounded p-3 bg-light">
                                        <div id="noRepairItemsToAssign" class="text-center py-4 text-muted">
                                            <i class="bi bi-person-badge display-4"></i>
                                            <p class="mt-3">No repair items available for assignment.</p>
                                            <p>Please add repair items in the Repair Items tab first.</p>
                                        </div>
                                    </div>
                                    <div class="alert alert-info mt-3">
                                        <i class="bi bi-info-circle me-2"></i>
                                        <span>Assign mechanics to repair items by selecting from the available options. Mechanics can be assigned later if needed.</span>
                                    </div>
                                </div>
                            </div>
                        </div>



                    </div>
                </div>

                <!-- Right Sidebar -->
                <div class="col-lg-3">
                    <div class="card sticky-top" style="top: 20px;">
                        <div class="card-header bg-secondary text-white">
                            <h5 class="mb-0"><i class="bi bi-clipboard-data me-2"></i>Work Order Summary</h5>
                        </div>
                        <div class="card-body">
                            <div class="mb-3">
                                <label class="form-label">Status</label>
                                <input type="text" class="form-control" name="status" value="<?php echo htmlspecialchars($work_order['status']); ?>" readonly 
                                       style="background-color: #f8f9fa; color: #6c757d;">
                                <small class="form-text text-muted">Status is automatically managed by the system.</small>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Priority</label>
                                <?php if (in_array($work_order['status'], ['Completed', 'Cancelled', 'Approved'])): ?>
                                    <input type="text" class="form-control" value="<?php echo htmlspecialchars($work_order['priority']); ?>" readonly 
                                           style="background-color: #f8f9fa; color: #6c757d;">
                                    <small class="form-text text-muted">Priority cannot be changed for <?php echo strtolower($work_order['status']); ?> work orders.</small>
                                <?php else: ?>
                                    <select class="form-select" name="priority" required>
                                        <option value="Low" <?php echo ($work_order['priority'] == 'Low') ? 'selected' : ''; ?>>Low</option>
                                        <option value="Medium" <?php echo ($work_order['priority'] == 'Medium') ? 'selected' : ''; ?>>Medium</option>
                                        <option value="High" <?php echo ($work_order['priority'] == 'High') ? 'selected' : ''; ?>>High</option>
                                        <option value="Urgent" <?php echo ($work_order['priority'] == 'Urgent') ? 'selected' : ''; ?>>Urgent</option>
                                    </select>
                                <?php endif; ?>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Estimated Completion</label>
                                <div class="input-group">
                                    <input type="text" class="form-control date-only" name="estimated_completion" 
                                           value="<?php echo htmlspecialchars($work_order['estimated_completion']); ?>" required>
                                    <span class="input-group-text"><i class="bi bi-calendar3"></i></span>
                                </div>
                            </div>
                        </div>
                        <div class="card-footer">
                            <div class="d-grid gap-2">
                                <button type="submit" class="btn btn-primary btn-lg">
                                    <i class="bi bi-save"></i> Save Changes
                                </button>
                            </div>
                        </div>
                    </div>


                </div>
            </div>
        </form>
    </div>

    <!-- Modal for existing defects selection -->
    <div class="modal fade" id="existingDefectsModal" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Select Existing Defects (for this vehicle)</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Select</th>
                                    <th>Unit #</th>
                                    <th>Vehicle</th>
                                    <th>Defect</th>
                                    <th>Description</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody id="existingDefectsModalTableBody">
                                <?php foreach ($existing_defects_all as $defect): ?>
                                    <?php // Filtered by JS, but can also be filtered here if preferred ?>
                                    <tr data-vehicle-id="<?php echo $defect['vehicle_id']; ?>" style="display:none;">
                                        <td>
                                            <input type="checkbox" class="form-check-input existing-defect-checkbox" 
                                                   value="<?php echo $defect['defect_id']; ?>"
                                                   data-defect-id="<?php echo $defect['defect_id']; ?>"
                                                   data-defect='<?php echo htmlspecialchars(json_encode($defect), ENT_QUOTES, 'UTF-8'); ?>'>
                                        </td>
                                        <td><?php echo htmlspecialchars($defect['unit_number']); ?></td>
                                        <td><?php echo htmlspecialchars($defect['year'] . ' ' . $defect['make'] . ' ' . $defect['model']); ?></td>
                                        <td><?php echo htmlspecialchars($defect['name']); ?></td>
                                        <td><?php echo htmlspecialchars($defect['description']); ?></td>
                                        <td><span class="badge bg-<?php echo $defect['status'] === 'Open' ? 'warning' : 'primary'; ?>">
                                            <?php echo htmlspecialchars($defect['status']); ?>
                                        </span></td>
                                    </tr>
                                <?php endforeach; ?>
                                <tr id="noExistingDefectsRow" style="display:none;">
                                    <td colspan="6" class="text-center text-muted">No open defects found for the selected vehicle.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" onclick="addSelectedDefectsFromModal()">Add Selected</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Add/Edit New Defect Modal -->
    <div class="modal fade" id="newDefectModal" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Add New Defect</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form id="newDefectForm">
                    <div class="modal-body">
                        <div class="row mb-3">
                            <div class="col-12">
                                <label for="new_defect_vehicle_display" class="form-label">Vehicle (Unit Number)*</label>
                                <input type="text" class="form-control" id="new_defect_vehicle_display" readonly 
                                       style="background-color: #f8f9fa; color: #6c757d;" 
                                       value="Vehicle will be set automatically">
                                <input type="hidden" id="new_defect_vehicle_id" name="vehicle_id" required>
                                <small class="form-text text-muted">Vehicle is automatically set based on the current work order.</small>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="new_defect_name" class="form-label">Defect Name*</label>
                            <input type="text" class="form-control" id="new_defect_name" name="name" required>
                        </div>
                        <div class="mb-3">
                            <label for="new_defect_description" class="form-label">Description*</label>
                            <textarea class="form-control" id="new_defect_description" name="description" rows="6" required style="min-height: 120px;"></textarea>
                        </div>
                        <div class="mb-3">
                            <label for="new_defect_status" class="form-label">Status</label>
                            <input type="text" class="form-control" id="new_defect_status" name="status" value="Open" readonly 
                                   style="background-color: #f8f9fa; color: #6c757d;">
                            <small class="form-text text-muted">Status is automatically set to "Open" for new defects.</small>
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
    
    <!-- Defect Catalog Modal -->
    <div class="modal fade" id="defectCatalogModal" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Select From Defect Catalog</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row mb-3">
                        <div class="col-md-8">
                            <div class="input-group">
                                <input type="text" class="form-control" id="catalogSearchInput" placeholder="Search defect catalog...">
                                <button class="btn btn-outline-secondary" type="button" id="catalogSearchButton">
                                    <i class="bi bi-search"></i>
                                </button>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <button class="btn btn-outline-secondary w-100" id="catalogResetFilters">
                                <i class="bi bi-x-circle"></i> Reset
                            </button>
                        </div>
                    </div>
                    
                    <div class="table-responsive mt-3">
                        <table class="table table-hover" id="defectCatalogTable">
                            <thead>
                                <tr>
                                    <th width="5%"></th>
                                    <th width="25%">Defect Name</th>
                                    <th width="45%">Description</th>
                                    <th width="25%">Vehicle Types</th>
                                </tr>
                            </thead>
                            <tbody id="defectCatalogTableBody">
                                <tr>
                                    <td colspan="4" class="text-center py-4">
                                        <div class="spinner-border text-primary" role="status">
                                            <span class="visually-hidden">Loading...</span>
                                        </div>
                                        <p class="mt-2">Loading defect catalog...</p>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    
                    <div class="mt-3 d-flex justify-content-between align-items-center">
                        <div>
                            <span id="catalogPaginationInfo">Loading...</span>
                        </div>
                        <div>
                            <button class="btn btn-sm btn-outline-secondary" id="catalogPrevPage" disabled>
                                <i class="bi bi-chevron-left"></i> Previous
                            </button>
                            <button class="btn btn-sm btn-outline-secondary ms-2" id="catalogNextPage" disabled>
                                Next <i class="bi bi-chevron-right"></i>
                            </button>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="addSelectedCatalogDefects">Add Selected</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery-datetimepicker/2.5.20/jquery.datetimepicker.full.min.js"></script>
    <!-- SweetAlert2 for better alerts -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.7.32/dist/sweetalert2.min.js"></script>

    <script>
        const phpData = {
            workOrder: <?php echo json_encode($work_order); ?>,
            workOrderDefects: <?php echo json_encode($work_order_defects); ?>,
            workOrderRepairItems: <?php echo json_encode($work_order_repair_items_assoc); ?>,
            workOrderAssignments: <?php echo json_encode($work_order_assignments); ?>,
            vehicles: <?php echo json_encode($vehicles); ?>,
            allVehicles: <?php echo json_encode($vehicles); ?>, // Keep a copy of all for customer change
            repairItems: <?php echo json_encode($repair_items); ?>,
            mechanics: <?php echo json_encode($mechanics); ?>,
            repairBays: <?php echo json_encode($repair_bays); ?>,
            existingDefectsForModal: <?php echo json_encode($existing_defects_all); ?>,
            customerVehicleCounts: <?php echo json_encode($customer_vehicle_counts); ?>,
            vehicleLastService: <?php echo json_encode($vehicle_last_service); ?>
        };

        // Handle tab parameter from URL
        document.addEventListener('DOMContentLoaded', function() {
            const urlParams = new URLSearchParams(window.location.search);
            const tabParam = urlParams.get('tab');
            
            if (tabParam) {
                // Remove active class from all tabs and panes
                document.querySelectorAll('.nav-link').forEach(tab => {
                    tab.classList.remove('active');
                    tab.setAttribute('aria-selected', 'false');
                });
                document.querySelectorAll('.tab-pane').forEach(pane => {
                    pane.classList.remove('show', 'active');
                });
                
                // Activate the specified tab
                const targetTab = document.querySelector(`#${tabParam}-tab`);
                const targetPane = document.querySelector(`#${tabParam}`);
                
                if (targetTab && targetPane) {
                    targetTab.classList.add('active');
                    targetTab.setAttribute('aria-selected', 'true');
                    targetPane.classList.add('show', 'active');
                }
            }
        });
    </script>
    <script src="assets/js/work_order_edit.js"></script>

</body>
</html> 