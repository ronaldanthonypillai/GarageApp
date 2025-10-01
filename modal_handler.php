<?php
// Modal request handling
if ($isModalRequest) {
    // Capture the output buffer
    ob_start();
    
    // Determine which tab to render
    $activeTab = $_GET['tab'] ?? 'repair-info';
    
    // Render only the specific tab content
    switch ($activeTab) {
        case 'repair-info':
            ?>
            <div class="container-fluid">
                <div class="row">
                    <div class="col-md-8">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="card-title">Repair Information</h5>
                            </div>
                            <div class="card-body">
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Date</label>
                                        <input type="text" class="form-control" name="order_date" 
                                               value="<?php echo htmlspecialchars(substr($work_order['created_at'], 0, 10)); ?>" readonly>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Customer <span class="text-danger">*</span></label>
                                        <select class="form-select select2" name="customer_id" id="customerSelect" required>
                                            <?php foreach ($customers as $customer): ?>
                                                <option value="<?php echo $customer['customer_id']; ?>" <?php echo ($customer['customer_id'] == $work_order['customer_id']) ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($customer['name']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Unit # <span class="text-danger">*</span></label>
                                        <select class="form-select select2" name="vehicle_id" id="vehicleSelect" required>
                                            <?php foreach ($vehicles as $vehicle): ?>
                                                <?php if ($vehicle['customer_id'] == $work_order['customer_id']): ?>
                                                <option value="<?php echo $vehicle['vehicle_id']; ?>" <?php echo ($vehicle['vehicle_id'] == $work_order['vehicle_id']) ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($vehicle['unit_number'] . ' - ' . $vehicle['year'] . ' ' . $vehicle['make'] . ' ' . $vehicle['model'] . ($vehicle['trim'] ? ' ' . $vehicle['trim'] : '')); ?>
                                                </option>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Current KMS <span class="text-danger">*</span></label>
                                        <input type="number" class="form-control" name="current_kms" required
                                               min="0" step="1" pattern="[0-9]+"
                                               value="<?php echo htmlspecialchars($work_order['current_kms']); ?>"
                                               title="Please enter a valid number">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="card-title">Work Order Summary</h5>
                            </div>
                            <div class="card-body">
                                <div class="mb-3">
                                    <label class="form-label">Status</label>
                                    <select class="form-select" name="status" required>
                                        <?php 
                                        $statuses = ['Open', 'Scheduled', 'In Progress', 'Completed', 'Invoiced', 'Closed', 'Cancelled'];
                                        foreach ($statuses as $status): 
                                        ?>
                                            <option value="<?php echo $status; ?>" <?php echo ($work_order['status'] == $status) ? 'selected' : ''; ?>>
                                                <?php echo $status; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Priority</label>
                                    <select class="form-select" name="priority" required>
                                        <?php 
                                        $priorities = ['Low', 'Medium', 'High', 'Urgent'];
                                        foreach ($priorities as $priority): 
                                        ?>
                                            <option value="<?php echo $priority; ?>" <?php echo ($work_order['priority'] == $priority) ? 'selected' : ''; ?>>
                                                <?php echo $priority; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Estimated Completion</label>
                                    <input type="text" class="form-control date-only" name="estimated_completion" 
                                           value="<?php echo htmlspecialchars($work_order['estimated_completion']); ?>" required>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php
            break;
        
        case 'repair-items':
            ?>
            <div class="container-fluid">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title">Repair Items</h5>
                    </div>
                    <div class="card-body">
                        <div id="defectsContainer" class="border rounded p-3 bg-light">
                            <div class="row bg-white py-2 fw-bold border-bottom mb-2 mx-0">
                                <div class="col-5">Defect Name</div>
                                <div class="col-5">Description</div>
                                <div class="col-2 text-center">Action</div>
                            </div>
                            <!-- Defects will be added here by JS -->
                        </div>
                        <div id="defectRepairItems" class="border rounded p-3 bg-light mt-3">
                            <div class="row bg-white py-2 fw-bold border-bottom mb-2 mx-0">
                                <div class="col-3">Defect</div>
                                <div class="col-3">Description</div>
                                <div class="col-6">Repair Items</div>
                            </div>
                            <!-- Repair items will be added here by JS -->
                        </div>
                    </div>
                </div>
            </div>
            <?php
            break;
        
        case 'mechanic-assignment':
            ?>
            <div class="container-fluid">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title">Mechanic Assignment</h5>
                    </div>
                    <div class="card-body">
                        <div id="repairItemAssignments" class="border rounded p-3 bg-light">
                            <div id="noRepairItemsToAssign" class="text-center py-4 text-muted">
                                <i class="bi bi-person-badge display-4"></i>
                                <p class="mt-3">No repair items available for assignment.</p>
                                <p>Please add repair items in the Repair Items tab first.</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php
            break;
        
        default:
            echo '<div class="alert alert-danger">Invalid tab selected</div>';
            break;
    }
    
    // Get the captured output
    $tabContent = ob_get_clean();
    
    // Output only the tab content
    echo $tabContent;
    exit;
}
