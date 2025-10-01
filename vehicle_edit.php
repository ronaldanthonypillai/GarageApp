<?php
require_once 'includes/init.php';
require_once 'includes/session_config.php';
require_once 'includes/auth_check.php';
require_once 'config/database.php';

// Validate vehicle ID
if (!isset($_GET['id'])) {
    header('Location: vehicles.php');
    exit;
}

$vehicle_id = $_GET['id'];

// Fetch vehicle details
$stmt = $conn->prepare("SELECT * FROM vehicles WHERE vehicle_id = ?");
$stmt->execute([$vehicle_id]);
$vehicle = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$vehicle) {
    header('Location: vehicles.php');
    exit;
}

// Fetch customers for dropdown
$stmt = $conn->prepare("SELECT customer_id, name FROM customers ORDER BY name");
$stmt->execute();
$customers = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch vehicle types for dropdown
$stmt = $conn->prepare("SELECT vehicle_type_id, name FROM vehicle_types ORDER BY name");
$stmt->execute();
$vehicle_types = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get vehicle statuses
$vehicle_statuses = ['Drivable', 'In Service', 'Out of Service', 'Scrapped', 'Ordered'];

// Set page title for header
$page_title = "Edit Vehicle";
?>

<?php include 'includes/header.php'; ?>

<div class="container mt-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2>Edit Vehicle</h2>
            <a href="vehicles.php" class="btn btn-secondary">
                <i class="bi bi-arrow-left"></i> Back to Vehicles
            </a>
        </div>



        <div class="card">
            <div class="card-body">
                <form id="vehicleForm" onsubmit="return submitForm(event)">
                    <input type="hidden" name="vehicle_id" value="<?php echo htmlspecialchars($vehicle['vehicle_id']); ?>">
                    
                    <div class="row g-3">
                        <!-- Customer Information -->
                        <div class="col-md-6">
                            <label class="form-label">Customer</label>
                            <select name="customer_id" class="form-select" required>
                                <option value="">Select Customer</option>
                                <?php foreach ($customers as $customer): ?>
                                    <option value="<?php echo $customer['customer_id']; ?>" 
                                            <?php echo ($customer['customer_id'] == $vehicle['customer_id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($customer['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Vehicle Type -->
                        <div class="col-md-6">
                            <label class="form-label">Vehicle Type</label>
                            <select name="vehicle_type_id" class="form-select" required>
                                <option value="">Select Vehicle Type</option>
                                <?php foreach ($vehicle_types as $type): ?>
                                    <option value="<?php echo $type['vehicle_type_id']; ?>"
                                            <?php echo ($type['vehicle_type_id'] == $vehicle['vehicle_type_id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($type['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Vehicle Information -->
                        <div class="col-md-3">
                            <label class="form-label">Year</label>
                            <input type="number" name="year" class="form-control" 
                                   value="<?php echo htmlspecialchars($vehicle['year']); ?>" min="1900" max="9999" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Make</label>
                            <input type="text" name="make" class="form-control" 
                                   value="<?php echo htmlspecialchars($vehicle['make']); ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Model</label>
                            <input type="text" name="model" class="form-control" 
                                   value="<?php echo htmlspecialchars($vehicle['model']); ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Trim</label>
                            <input type="text" name="trim" class="form-control" 
                                   value="<?php echo htmlspecialchars($vehicle['trim']); ?>">
                        </div>

                        <!-- Vehicle Details -->
                        <div class="col-md-6">
                            <label class="form-label">VIN</label>
                            <div class="input-group">
                                <input type="text" name="vin" id="vin" class="form-control" required maxlength="17" 
                                       pattern="[A-HJ-NPR-Z0-9]{17}" value="<?php echo htmlspecialchars($vehicle['vin']); ?>">
                                <button type="button" class="btn btn-primary" onclick="lookupVIN()">
                                    <i class="bi bi-search"></i> Lookup VIN
                                </button>
                            </div>
                            <div class="form-text" id="vinHelp">Enter a 17-character VIN to lookup vehicle details</div>
                            <div class="invalid-feedback" id="vinError" style="display: none;"></div>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select" required>
                                <?php foreach ($vehicle_statuses as $status): ?>
                                    <option value="<?php echo $status; ?>"
                                            <?php echo ($status == $vehicle['status']) ? 'selected' : ''; ?>>
                                        <?php echo $status; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Unit Number</label>
                            <input type="text" name="unit_number" id="unit_number" class="form-control" 
                                   value="<?php echo htmlspecialchars($vehicle['unit_number']); ?>" required>
                            <div class="invalid-feedback" id="unitNumberError" style="display: none;"></div>
                        </div>
                    </div>

                    <div class="text-end mt-4">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-save"></i> Save Changes
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="assets/js/main.js"></script>
    <script>
        function showVINError(message) {
            const vinInput = document.getElementById('vin');
            const vinError = document.getElementById('vinError');
            vinInput.classList.add('is-invalid');
            vinError.textContent = message;
            vinError.style.display = 'block';
            
            // Scroll to the field with error
            vinInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
            vinInput.focus();
        }

        function clearVINError() {
            const vinInput = document.getElementById('vin');
            const vinError = document.getElementById('vinError');
            vinInput.classList.remove('is-invalid');
            vinError.textContent = '';
            vinError.style.display = 'none';
        }

        function showUnitNumberError(message) {
            const unitNumberInput = document.getElementById('unit_number');
            const unitNumberError = document.getElementById('unitNumberError');
            unitNumberInput.classList.add('is-invalid');
            unitNumberError.textContent = message;
            unitNumberError.style.display = 'block';
            
            // Scroll to the field with error
            unitNumberInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
            unitNumberInput.focus();
        }

        function clearUnitNumberError() {
            const unitNumberInput = document.getElementById('unit_number');
            const unitNumberError = document.getElementById('unitNumberError');
            unitNumberInput.classList.remove('is-invalid');
            unitNumberError.textContent = '';
            unitNumberError.style.display = 'none';
        }

        // Clear error when user starts typing
        document.getElementById('vin').addEventListener('input', function() {
            clearVINError();
        });

        document.getElementById('unit_number').addEventListener('input', function() {
            clearUnitNumberError();
        });

        function lookupVIN() {
            const vin = document.getElementById('vin').value.trim().toUpperCase();
            document.getElementById('vin').value = vin;
            
            if (!vin) {
                showVINError('Please enter a VIN');
                return;
            }

            if (!/^[A-HJ-NPR-Z0-9]{17}$/.test(vin)) {
                showVINError('VIN must be 17 characters (letters and numbers only, no I,O,Q)');
                return;
            }

            // Show loading state
            const lookupBtn = document.querySelector('button[onclick="lookupVIN()"]');
            const originalText = lookupBtn.innerHTML;
            lookupBtn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Loading...';
            lookupBtn.disabled = true;

            fetch(`api/vin_lookup.php?vin=${encodeURIComponent(vin)}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.data) {
                        // Auto-fill the form fields
                        document.querySelector('input[name="year"]').value = data.data.year || '';
                        document.querySelector('input[name="make"]').value = data.data.make || '';
                        document.querySelector('input[name="model"]').value = data.data.model || '';
                        
                        // Set trim to N/A only if lookup was successful but no trim data
                        const trimField = document.querySelector('input[name="trim"]');
                        if (data.data.trim) {
                            trimField.value = data.data.trim;
                        } else {
                            trimField.value = 'N/A';
                        }
                        
                        // Clear any previous error
                        clearVINError();
                    } else {
                        showVINError(data.error || 'Failed to decode VIN');
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    showVINError('Failed to lookup VIN');
                })
                .finally(() => {
                    // Restore button state
                    lookupBtn.innerHTML = originalText;
                    lookupBtn.disabled = false;
                });
        }

        function submitForm(event) {
            event.preventDefault();
            
            const formData = new FormData(event.target);
            const data = {
                vehicle_id: formData.get('vehicle_id'),
                customer_id: formData.get('customer_id'),
                vehicle_type_id: formData.get('vehicle_type_id'),
                year: formData.get('year'),
                make: formData.get('make'),
                model: formData.get('model'),
                trim: formData.get('trim'),
                status: formData.get('status'),
                vin: formData.get('vin'),
                unit_number: formData.get('unit_number')
            };
            
            // Show loading state
            const submitBtn = event.target.querySelector('button[type="submit"]');
            const originalText = submitBtn.innerHTML;
            submitBtn.innerHTML = '<i class="bi bi-hourglass-split"></i> Saving...';
            submitBtn.disabled = true;
            
            // Send data to API
            fetch('api/update_vehicle.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify(data)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Clear any previous errors
                    clearVINError();
                    clearUnitNumberError();
                    
                    // Show success message with SweetAlert2
                    Swal.fire({
                        icon: 'success',
                        title: 'Success!',
                        text: 'Vehicle has been updated successfully.',
                        timer: 2000,
                        showConfirmButton: false
                    }).then(() => {
                        window.location.href = 'vehicles.php';
                    });
                } else {
                    // Reset button state
                    submitBtn.innerHTML = originalText;
                    submitBtn.disabled = false;
                    
                    // Check if it's a VIN duplicate error
                    if (data.message && data.message.includes('VIN already exists')) {
                        showVINError(data.message);
                    } else if (data.message && data.message.includes('unit number already exists')) {
                        showUnitNumberError(data.message);
                    } else {
                        // Show generic error with SweetAlert2
                        Swal.fire({
                            icon: 'error',
                            title: 'Error!',
                            text: data.message || 'Failed to update vehicle. Please try again.',
                            confirmButtonText: 'OK',
                            confirmButtonColor: '#d33'
                        });
                    }
                }
            })
            .catch(error => {
                console.error('Error:', error);
                
                // Reset button state
                submitBtn.innerHTML = originalText;
                submitBtn.disabled = false;
                
                // Show error message with SweetAlert2
                Swal.fire({
                    icon: 'error',
                    title: 'Error!',
                    text: 'An error occurred while updating the vehicle. Please try again.',
                    confirmButtonText: 'OK',
                    confirmButtonColor: '#d33'
                });
            });
            
            return false;
        }
    </script>

<?php include 'includes/footer.php'; ?> 