<?php
require_once 'includes/session_config.php';
require_once 'includes/auth_check.php';
require_once 'config/database.php';

// Check if ID is provided
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: repair_items.php');
    exit;
}

$repair_item_id = $_GET['id'];

// Fetch repair item details
$stmt = $conn->prepare("
    SELECT 
        ri.*,
        GROUP_CONCAT(DISTINCT rivt.vehicle_type_id) as selected_vehicle_types
    FROM repair_items ri
    LEFT JOIN repair_item_vehicle_types rivt ON ri.repair_item_id = rivt.repair_item_id
    WHERE ri.repair_item_id = ?
    GROUP BY ri.repair_item_id
");
$stmt->execute([$repair_item_id]);
$repair_item = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$repair_item) {
    header('Location: repair_items.php');
    exit;
}

// Get all vehicle types
$stmt = $conn->query("SELECT vehicle_type_id, name FROM vehicle_types ORDER BY name");
$vehicle_types = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get associated parts if any
$parts_query = "
    SELECT 
        rip.*,
        i.part_name_number,
        i.description,
        i.unit_cost
    FROM repair_item_parts rip
    JOIN inventory i ON rip.inventory_id = i.inventory_id
    WHERE rip.repair_item_id = ?
";
$stmt = $conn->prepare($parts_query);
$stmt->execute([$repair_item_id]);
$associated_parts = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get all active parts for dropdown (distinct parts only)
$stmt = $conn->query("SELECT inventory_id, part_id, part_name_number, description, unit_cost FROM inventory WHERE is_active = 1 GROUP BY part_id ORDER BY part_id");
$parts = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Convert selected vehicle types to array
$selected_vehicle_types = $repair_item['selected_vehicle_types'] ? explode(',', $repair_item['selected_vehicle_types']) : [];

// Set page title for header
$page_title = "Edit Repair Item";
?>

<?php include 'includes/header.php'; ?>

<div class="container-fluid mt-4">
        <div class="row">
            <div class="col-12 mb-4">
                <div class="d-flex justify-content-between align-items-center">
                    <h2>Edit Repair Item</h2>
                    <a href="repair_items.php" class="btn btn-outline-secondary">
                        <i class="bi bi-arrow-left"></i> Back to List
                    </a>
                </div>
            </div>
        </div>

        <form id="repairItemForm" class="needs-validation" novalidate>
            <input type="hidden" name="repair_item_id" value="<?php echo $repair_item_id; ?>">
            
            <div class="row">
                <!-- Left Column - Basic Information -->
                <div class="col-md-8">
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="card-title mb-0">Basic Information</h5>
                        </div>
                        <div class="card-body">
                            <div class="row mb-3">
                                <div class="col-md-8">
                                    <label class="form-label">Name <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" name="name" required 
                                           maxlength="100" placeholder="Enter repair item name"
                                           title="Please enter a repair item name"
                                           value="<?php echo htmlspecialchars($repair_item['name']); ?>">
                                    <div class="invalid-feedback">Please enter a valid repair item name</div>
                                    <div class="valid-feedback">Looks good!</div>
                                    <div class="form-text">A clear, concise name for the repair item</div>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Estimated Labor Hours <span class="text-danger">*</span></label>
                                    <input type="number" class="form-control" name="estimated_hours" 
                                           required step="0.5" min="0.5" placeholder="0.0"
                                           title="Please enter labor hours (minimum 0.5)"
                                           value="<?php echo $repair_item['estimated_hours']; ?>">
                                    <div class="invalid-feedback">Please enter valid labor hours (minimum 0.5)</div>
                                    <div class="valid-feedback">Looks good!</div>
                                    <div class="form-text">Minimum 0.5 hours</div>
                                </div>
                            </div>

                            <div class="row mb-3">
                                <div class="col-md-4">
                                    <label class="form-label">Labor Cost <span class="text-danger">*</span></label>
                                    <div class="input-group has-validation mb-1">
                                        <span class="input-group-text">$</span>
                                        <input type="number" class="form-control" name="labor_cost" 
                                               required step="0.01" min="0" placeholder="0.00"
                                               title="Please enter labor cost"
                                               value="<?php echo $repair_item['labor_cost'] ?? '0.00'; ?>">
                                        <div class="invalid-feedback">Please enter a valid labor cost amount</div>
                                    </div>
                                    <div class="form-text">Enter the total labor cost</div>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Short Description <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="description" 
                                       required maxlength="200" placeholder="Brief description of the repair"
                                       title="Please enter a short description"
                                       value="<?php echo htmlspecialchars($repair_item['description']); ?>">
                                <div class="invalid-feedback">Please enter a short description</div>
                                <div class="valid-feedback">Looks good!</div>
                                <div class="form-text">A short summary visible in the repair items list</div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Full Work Description <span class="text-danger">*</span></label>
                                <textarea class="form-control" name="work_description" 
                                        required rows="6" placeholder="Detailed description of the work to be performed"
                                        title="Please enter detailed work instructions"><?php 
                                    echo htmlspecialchars($repair_item['work_description']); 
                                ?></textarea>
                                <div class="invalid-feedback">Please enter detailed work instructions</div>
                                <div class="valid-feedback">Looks good!</div>
                                <div class="form-text">Include step-by-step instructions and important notes</div>
                            </div>
                        </div>
                    </div>

                    <!-- Vehicle Types Card -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="card-title mb-0">Vehicle Types</h5>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <?php foreach ($vehicle_types as $type): ?>
                                <div class="col-md-4 mb-2">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" 
                                               name="vehicle_types[]" 
                                               value="<?php echo $type['vehicle_type_id']; ?>"
                                               <?php echo in_array($type['vehicle_type_id'], $selected_vehicle_types) ? 'checked' : ''; ?>>
                                        <label class="form-check-label">
                                            <?php echo htmlspecialchars($type['name']); ?>
                                        </label>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                            <div class="form-text mt-2">Select all applicable vehicle types</div>
                        </div>
                    </div>
                </div>

                <!-- Right Column - Parts and Cost -->
                <div class="col-md-4">
                    <!-- Parts Section -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="card-title mb-0">Parts Information</h5>
                        </div>
                        <div class="card-body">
                            <div class="form-check mb-3">
                                <input class="form-check-input" type="checkbox" name="has_parts" id="has_parts">
                                <label class="form-check-label" for="has_parts">
                                    This repair requires parts
                                </label>
                            </div>

                            <div id="parts_section" style="display: none;">
                                <button type="button" class="btn btn-primary btn-sm mb-3" id="add_part_btn">
                                    <i class="bi bi-plus-circle"></i> Add Part from Inventory
                                </button>

                                <div id="parts_list" class="mb-3">
                                    <?php foreach ($associated_parts as $part): ?>
                                        <div class="card mb-2 part-entry">
                                            <div class="card-body p-2">
                                                <div class="row g-2">
                                                    <div class="col-12">
                                                        <select class="form-select form-select-sm" name="parts[]" required>
                                                            <option value="">Select Part</option>
                                                            <?php foreach ($parts as $p): ?>
                                                                <option value="<?php echo $p['inventory_id']; ?>" 
                                                                        data-price="<?php echo $p['unit_cost']; ?>"
                                                                        <?php echo $p['inventory_id'] == $part['inventory_id'] ? 'selected' : ''; ?>>
                                                                    <?php echo htmlspecialchars($p['part_id'] . ': ' . $p['part_name_number'] . ' - ' . $p['description']); ?>
                                                                </option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </div>
                                                    <div class="col-6">
                                                        <div class="input-group input-group-sm">
                                                            <span class="input-group-text">Qty</span>
                                                            <input type="number" class="form-control" name="quantities[]" 
                                                                   min="1" value="<?php echo $part['quantity']; ?>" required>
                                                        </div>
                                                    </div>
                                                    <div class="col-6">
                                                        <div class="d-flex justify-content-between align-items-center">
                                                            <span class="part-cost badge bg-success">
                                                                $<?php echo number_format($part['unit_cost'] * $part['quantity'], 2); ?>
                                                            </span>
                                                            <button type="button" class="btn btn-danger btn-sm remove-part">
                                                                <i class="bi bi-trash"></i>
                                                            </button>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>

                                <!-- Part Entry Template -->
                                <template id="part_entry_template">
                                    <div class="card mb-2 part-entry">
                                        <div class="card-body p-2">
                                            <div class="row g-2">
                                                <div class="col-12">
                                                    <select class="form-select form-select-sm" name="parts[]" required>
                                                        <option value="">Select Part</option>
                                                        <?php foreach ($parts as $part): ?>
                                                            <option value="<?php echo $part['inventory_id']; ?>" 
                                                                    data-price="<?php echo $part['unit_cost']; ?>">
                                                                <?php echo htmlspecialchars($part['part_id'] . ': ' . $part['part_name_number'] . ' - ' . $part['description']); ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>
                                                <div class="col-6">
                                                    <div class="input-group input-group-sm">
                                                        <span class="input-group-text">Qty</span>
                                                        <input type="number" class="form-control" name="quantities[]" 
                                                               min="1" value="1" required>
                                                    </div>
                                                </div>
                                                <div class="col-6">
                                                    <div class="d-flex justify-content-between align-items-center">
                                                        <span class="part-cost badge bg-success"></span>
                                                        <button type="button" class="btn btn-danger btn-sm remove-part">
                                                            <i class="bi bi-trash"></i>
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>

                    <!-- Cost Summary -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="card-title mb-0">Cost Summary</h5>
                        </div>
                        <div class="card-body">
                            <div class="d-flex justify-content-between mb-2">
                                <span>Labor Cost:</span>
                                <span id="labor_cost_display" class="fw-bold">$<?php echo number_format($repair_item['labor_cost'] ?? 0, 2); ?></span>
                            </div>
                            <div class="d-flex justify-content-between mb-2">
                                <span>Parts Cost:</span>
                                <span id="parts_cost" class="fw-bold">$0.00</span>
                            </div>
                            <hr>
                            <div class="d-flex justify-content-between">
                                <span>Total Estimated Cost:</span>
                                <span id="total_cost" class="fw-bold text-primary">$0.00</span>
                            </div>
                        </div>
                    </div>

                    <!-- Action Buttons -->
                    <div class="card">
                        <div class="card-body">
                            <button type="submit" class="btn btn-primary w-100 mb-2">
                                <i class="bi bi-save"></i> Save Changes
                            </button>
                            <a href="repair_items.php" class="btn btn-outline-secondary w-100">
                                <i class="bi bi-x-circle"></i> Cancel
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <script>
        // Initialize parts section visibility
        document.addEventListener('DOMContentLoaded', function() {
            const hasParts = <?php echo !empty($associated_parts) ? 'true' : 'false'; ?>;
            const partsSection = document.getElementById('parts_section');
            const hasPartsCheckbox = document.getElementById('has_parts');
            
            // Set checkbox based on existing parts
            hasPartsCheckbox.checked = hasParts;
            partsSection.style.display = hasParts ? 'block' : 'none';
            
            // Calculate initial costs
            calculateCosts();

            // Add event listener for labor cost changes
            document.querySelector('input[name="labor_cost"]').addEventListener('input', calculateCosts);
        });

        // Toggle parts section visibility
        document.getElementById('has_parts').addEventListener('change', function() {
            const partsSection = document.getElementById('parts_section');
            const partsList = document.getElementById('parts_list');
            
            partsSection.style.display = this.checked ? 'block' : 'none';
            
            // Clear parts list when unchecking
            if (!this.checked) {
                partsList.innerHTML = '';
                calculateCosts();
            }
        });

        // Add new part entry
        document.getElementById('add_part_btn').addEventListener('click', function() {
            const template = document.getElementById('part_entry_template');
            const clone = template.content.cloneNode(true);
            document.getElementById('parts_list').appendChild(clone);
            
            // Add event listeners to the new part entry
            const newEntry = document.getElementById('parts_list').lastElementChild;
            addPartEntryListeners(newEntry);
            calculateCosts();
        });

        // Add event listeners to existing part entries
        document.querySelectorAll('.part-entry').forEach(entry => {
            addPartEntryListeners(entry);
        });

        function addPartEntryListeners(entry) {
            // Remove part button
            entry.querySelector('.remove-part').addEventListener('click', function() {
                entry.remove();
                calculateCosts();
            });

            // Part selection change
            entry.querySelector('select[name="parts[]"]').addEventListener('change', function() {
                calculateCosts();
            });

            // Quantity change - listen to both input and change events for real-time updates
            const quantityInput = entry.querySelector('input[name="quantities[]"]');
            quantityInput.addEventListener('input', function() {
                calculateCosts();
            });
            quantityInput.addEventListener('change', function() {
                calculateCosts();
            });
        }

        // Calculate costs
        function calculateCosts() {
            // Get labor cost directly from input
            const laborCost = parseFloat(document.querySelector('input[name="labor_cost"]').value) || 0;
            let partsCost = 0;

            // Calculate parts cost
            if (document.getElementById('has_parts').checked) {
                document.querySelectorAll('.part-entry').forEach(entry => {
                    const select = entry.querySelector('select[name="parts[]"]');
                    const quantity = parseInt(entry.querySelector('input[name="quantities[]"]').value) || 0;
                    const selectedOption = select.options[select.selectedIndex];
                    
                    if (selectedOption && selectedOption.value) {
                        const price = parseFloat(selectedOption.dataset.price) || 0;
                        partsCost += price * quantity;
                        
                        // Update part cost display
                        const costDisplay = entry.querySelector('.part-cost');
                        if (costDisplay) {
                            costDisplay.textContent = `$${(price * quantity).toFixed(2)}`;
                        }
                    }
                });
            }

            // Update cost displays
            document.getElementById('labor_cost_display').textContent = `$${laborCost.toFixed(2)}`;
            document.getElementById('parts_cost').textContent = `$${partsCost.toFixed(2)}`;
            document.getElementById('total_cost').textContent = `$${(laborCost + partsCost).toFixed(2)}`;
        }

        // Validate form function
        function validateForm() {
            const form = document.getElementById('repairItemForm');
            
            if (!form.checkValidity()) {
                form.classList.add('was-validated');
                return false;
            }

            // Check vehicle types
            const vehicleTypes = document.querySelectorAll('input[name="vehicle_types[]"]:checked');
            if (vehicleTypes.length === 0) {
                Swal.fire({
                    title: 'Validation Error',
                    text: 'Please select at least one vehicle type',
                    icon: 'warning'
                });
                return false;
            }

            // Validate parts if required
            if (document.getElementById('has_parts').checked) {
                const parts = document.querySelectorAll('.part-entry');
                if (parts.length === 0) {
                    Swal.fire({
                        title: 'Validation Error',
                        text: 'Please add at least one part',
                        icon: 'warning'
                    });
                    return false;
                }

                // Check for duplicate parts
                const selectedParts = new Set();
                let valid = true;
                parts.forEach(part => {
                    const select = part.querySelector('select[name="parts[]"]');
                    const quantity = part.querySelector('input[name="quantities[]"]');
                    
                    if (!select.value) {
                        Swal.fire({
                            title: 'Validation Error',
                            text: 'Please select a part',
                            icon: 'warning'
                        });
                        valid = false;
                        return;
                    }
                    if (!quantity.value || quantity.value < 1) {
                        Swal.fire({
                            title: 'Validation Error',
                            text: 'Please enter a valid quantity',
                            icon: 'warning'
                        });
                        valid = false;
                        return;
                    }

                    if (selectedParts.has(select.value)) {
                        Swal.fire({
                            title: 'Validation Error',
                            text: 'Each part can only be added once. Please combine quantities for duplicate parts.',
                            icon: 'warning'
                        });
                        valid = false;
                        return;
                    }
                    selectedParts.add(select.value);
                });

                if (!valid) return false;
            }

            return true;
        }

        // Form submission
        document.getElementById('repairItemForm').addEventListener('submit', async function(e) {
            e.preventDefault();

            if (!validateForm()) {
                return;
            }

            // Gather form data
            const formData = {
                repair_item_id: this.querySelector('input[name="repair_item_id"]').value,
                name: this.querySelector('input[name="name"]').value,
                description: this.querySelector('input[name="description"]').value,
                estimated_hours: this.querySelector('input[name="estimated_hours"]').value,
                labor_cost: parseFloat(this.querySelector('input[name="labor_cost"]').value) || 0,
                work_description: this.querySelector('textarea[name="work_description"]').value,
                has_parts: this.querySelector('#has_parts').checked,
                vehicle_types: Array.from(this.querySelectorAll('input[name="vehicle_types[]"]:checked')).map(cb => cb.value),
                parts: [],
                quantities: []
            };

            // Gather parts data if has_parts is checked
            if (formData.has_parts) {
                this.querySelectorAll('.part-entry').forEach(entry => {
                    const partId = entry.querySelector('select[name="parts[]"]').value;
                    const quantity = entry.querySelector('input[name="quantities[]"]').value;
                    if (partId && quantity) {
                        formData.parts.push(partId);
                        formData.quantities.push(quantity);
                    }
                });
            }

            try {
                const submitBtn = this.querySelector('button[type="submit"]');
                const originalBtnText = submitBtn.innerHTML;
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Saving...';

                const response = await fetch('./api/update_repair_item.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify(formData),
                credentials: 'same-origin'
                });

                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }

                const data = await response.json();
                
                if (data.success) {
                    await Swal.fire({
                        icon: 'success',
                        title: 'Success!',
                        text: data.message || 'Repair item updated successfully',
                        timer: 1500,
                        showConfirmButton: false
                    });
                        window.location.href = 'repair_items.php';
                } else {
                    throw new Error(data.message || 'Failed to update repair item');
                }
            } catch (error) {
                console.error('Error:', error);
                await Swal.fire({
                    icon: 'error',
                    title: 'Error',
                    text: error.message || 'An unexpected error occurred while updating the repair item'
                });
            } finally {
                const submitBtn = this.querySelector('button[type="submit"]');
                submitBtn.disabled = false;
                submitBtn.innerHTML = '<i class="bi bi-save"></i> Save Changes';
            }
        });

        // Add this at the start of your script section
        (() => {
            'use strict'
            
            // Fetch all forms we want to apply custom validation to
            const forms = document.querySelectorAll('.needs-validation')
            
            // Loop over them and prevent submission
            Array.from(forms).forEach(form => {
                form.addEventListener('submit', event => {
                    if (!form.checkValidity()) {
                        event.preventDefault()
                        event.stopPropagation()
                    }
                    form.classList.add('was-validated')
                }, false)
            })
        })()
    </script>

<?php include 'includes/footer.php'; ?> 