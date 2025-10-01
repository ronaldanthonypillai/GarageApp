<?php
require_once 'includes/init.php';
require_once 'includes/session_config.php';
require_once 'includes/auth_check.php';
require_once 'config/database.php';

// Set page title for header
$page_title = "Add Mechanic";
?>

<link href="assets/css/mechanic.css" rel="stylesheet">

<?php include 'includes/header.php'; ?>

<div class="container mt-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2>Add Mechanic</h2>
            <a href="mechanics.php" class="btn btn-secondary">
                <i class="bi bi-arrow-left"></i> Back to Mechanics
            </a>
        </div>

        <div class="card">
            <div class="card-body">
                <form id="addMechanicForm" method="POST">
                    <!-- Basic Information -->
                    <h5 class="mb-3">Basic Information</h5>
                    <div class="row mb-4">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="name" class="form-label">Name *</label>
                                <input type="text" class="form-control" id="name" name="name" required>
                            </div>

                            <div class="mb-3">
                                <label for="employee_id" class="form-label">Employee ID *</label>
                                <input type="text" class="form-control" id="employee_id" name="employee_id" required>
                                <div id="employee_idError" class="invalid-feedback" style="display: none;"></div>
                            </div>

                            <div class="mb-3">
                                <label for="contact_number" class="form-label">Contact Number</label>
                                <input type="tel" class="form-control" id="contact_number" name="contact_number">
                            </div>

                            <div class="mb-3">
                                <label for="status" class="form-label">Status *</label>
                                <select class="form-select" id="status" name="status" required>
                                    <option value="Available">Available</option>
                                    <option value="Inactive">Inactive</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Specialties -->
                    <h5 class="mb-3">Specialties</h5>
                    <div class="row mb-4">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <select class="form-select" id="specialties" name="specialties[]" multiple>
                                    <option value="Engine">Engine</option>
                                    <option value="Transmission">Transmission</option>
                                    <option value="Electrical">Electrical</option>
                                    <option value="Brakes">Brakes</option>
                                    <option value="Suspension">Suspension</option>
                                    <option value="HVAC">HVAC</option>
                                </select>
                                <div class="form-text">Hold Ctrl/Cmd to select multiple specialties</div>
                            </div>
                        </div>
                    </div>

                    <div class="text-end">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-save"></i> Save Mechanic
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Success Modal -->
    <div class="modal fade" id="successModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Mechanic Added Successfully</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body text-center">
                    <div class="mb-3">
                        <img id="qrCodeImage" src="" alt="Mechanic QR Code" class="img-fluid" style="max-width: 200px;">
                    </div>
                    <p>QR Code has been generated for the mechanic.</p>
                    <a id="downloadQrCode" href="" download class="btn btn-primary">
                        <i class="bi bi-download"></i> Download QR Code
                    </a>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-primary" onclick="window.location.reload()">Add Another Mechanic</button>
                    <a href="mechanics.php" class="btn btn-success">Go to Mechanics List</a>
                </div>
            </div>
        </div>
    </div>

    <script>
    document.getElementById('addMechanicForm').addEventListener('submit', function(e) {
        e.preventDefault();
        const formData = new FormData(this);
        
        fetch('api/add_mechanic.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Clear any previous errors
                clearValidationErrors();
                
                // Show QR code in modal
                const qrCodePath = 'uploads/mechanic/mechanic_' + data.mechanic_id + '.png';
                document.getElementById('qrCodeImage').src = qrCodePath;
                document.getElementById('downloadQrCode').href = qrCodePath;
                
                // Show success modal
                const successModal = new bootstrap.Modal(document.getElementById('successModal'));
                successModal.show();
            } else {
                // Clear any previous errors
                clearValidationErrors();
                
                // Check if it's a duplicate Employee ID error
                if (data.message.includes('Employee ID already exists')) {
                    showFieldError('employee_id', data.message);
                } else {
                    // Show generic error
                    alert('Failed to add mechanic: ' + (data.message || 'Unknown error'));
                }
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('An error occurred while adding the mechanic');
        });
    });

    function showFieldError(fieldId, message) {
        const field = document.getElementById(fieldId);
        const errorDiv = document.getElementById(fieldId + 'Error');
        
        if (field && errorDiv) {
            field.classList.add('is-invalid');
            errorDiv.textContent = message;
            errorDiv.style.display = 'block';
            
            // Scroll to the field with error
            field.scrollIntoView({ behavior: 'smooth', block: 'center' });
            field.focus();
        }
    }

    function clearValidationErrors() {
        const invalidFields = document.querySelectorAll('.is-invalid');
        const errorDivs = document.querySelectorAll('.invalid-feedback');
        
        invalidFields.forEach(field => {
            field.classList.remove('is-invalid');
        });
        
        errorDivs.forEach(div => {
            div.style.display = 'none';
            div.textContent = '';
        });
    }

    // Clear validation errors when user starts typing
    document.getElementById('employee_id').addEventListener('input', function() {
        if (this.classList.contains('is-invalid')) {
            this.classList.remove('is-invalid');
            document.getElementById('employee_idError').style.display = 'none';
        }
    });
    </script>

<?php include 'includes/footer.php'; ?> 