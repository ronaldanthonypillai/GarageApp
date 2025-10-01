<?php
require_once 'includes/init.php';
require_once 'includes/session_config.php';
require_once 'includes/auth_check.php';
require_once 'config/database.php';

// Check if customer ID is provided
if (!isset($_GET['id'])) {
    header('Location: customers.php');
    exit;
}

$customer_id = $_GET['id'];

// Fetch customer details
$stmt = $conn->prepare("
    SELECT * FROM customers 
    WHERE customer_id = ?
");
$stmt->execute([$customer_id]);
$customer = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$customer) {
    header('Location: customers.php');
    exit;
}

// Set page title for header
$page_title = "Edit Customer";
?>

<?php include 'includes/header.php'; ?>

    <div class="container mt-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2>Edit Customer</h2>
            <a href="customer_view.php?id=<?php echo $customer_id; ?>" class="btn btn-secondary">
                <i class="bi bi-arrow-left"></i> Back to Customer
            </a>
        </div>



        <div class="card">
            <div class="card-body">
                <form id="customerForm" onsubmit="return submitCustomer(event)">
                    <input type="hidden" name="customer_id" value="<?php echo $customer_id; ?>">
                    
                    <!-- Basic Information -->
                    <div class="row mb-4">
                        <div class="col-12">
                            <h5 class="mb-3 border-bottom pb-2">
                                <i class="bi bi-building me-2"></i>Company Information
                            </h5>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="name" class="form-label">Company Name *</label>
                                <input type="text" class="form-control" id="name" name="name" value="<?php echo htmlspecialchars($customer['name']); ?>" required>
                                <div class="form-text">This will be the primary identifier for the customer</div>
                                <div id="nameError" class="invalid-feedback" style="display: none;"></div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="phone" class="form-label">Phone</label>
                                <input type="tel" class="form-control" id="phone" name="phone" 
                                       pattern="[\d\s\-\(\)\+\.]{10,}" 
                                       title="Enter a valid phone number (10-15 digits)"
                                       value="<?php echo htmlspecialchars($customer['phone'] ?? ''); ?>">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="email" class="form-label">Email</label>
                                <input type="email" class="form-control" id="email" name="email" value="<?php echo htmlspecialchars($customer['email'] ?? ''); ?>">
                            </div>
                        </div>
                        <div class="col-12">
                            <div class="mb-3">
                                <label for="address" class="form-label">Street Address</label>
                                <textarea class="form-control" id="address" name="address" rows="2"><?php echo htmlspecialchars($customer['address'] ?? ''); ?></textarea>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="mb-3">
                                <label for="city" class="form-label">City</label>
                                <input type="text" class="form-control" id="city" name="city" 
                                       value="<?php echo htmlspecialchars($customer['city'] ?? ''); ?>">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="mb-3">
                                <label for="state" class="form-label">State/Province</label>
                                <input type="text" class="form-control" id="state" name="state" 
                                       value="<?php echo htmlspecialchars($customer['state'] ?? ''); ?>">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="mb-3">
                                <label for="postal_code" class="form-label">Postal Code</label>
                                <input type="text" class="form-control" id="postal_code" name="postal_code" 
                                       value="<?php echo htmlspecialchars($customer['postal_code'] ?? ''); ?>">
                            </div>
                        </div>
                    </div>

                    <!-- Contact Person -->
                    <div class="row mb-4">
                        <div class="col-12">
                            <h5 class="mb-3 border-bottom pb-2">
                                <i class="bi bi-person me-2"></i>Primary Contact
                            </h5>
                        </div>
                        <div class="col-md-4">
                            <div class="mb-3">
                                <label for="contact_person" class="form-label">Name</label>
                                <input type="text" class="form-control" id="contact_person" name="contact_person" value="<?php echo htmlspecialchars($customer['contact_person'] ?? ''); ?>">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="mb-3">
                                <label for="contact_phone" class="form-label">Phone</label>
                                <input type="tel" class="form-control" id="contact_phone" name="contact_phone" 
                                       pattern="[\d\s\-\(\)\+\.]{10,}" 
                                       title="Enter a valid phone number (10-15 digits)"
                                       value="<?php echo htmlspecialchars($customer['contact_phone'] ?? ''); ?>">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="mb-3">
                                <label for="contact_email" class="form-label">Email</label>
                                <input type="email" class="form-control" id="contact_email" name="contact_email" value="<?php echo htmlspecialchars($customer['contact_email'] ?? ''); ?>">
                            </div>
                        </div>
                    </div>

                    <!-- Accounts Receivable Contact -->
                    <div class="row mb-4">
                        <div class="col-12">
                            <h5 class="mb-3 border-bottom pb-2">
                                <i class="bi bi-credit-card me-2"></i>Accounts Receivable Contact
                            </h5>
                        </div>
                        <div class="col-md-4">
                            <div class="mb-3">
                                <label for="ar_contact" class="form-label">Name</label>
                                <input type="text" class="form-control" id="ar_contact" name="ar_contact" value="<?php echo htmlspecialchars($customer['ar_contact'] ?? ''); ?>">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="mb-3">
                                <label for="ar_phone" class="form-label">Phone</label>
                                <input type="tel" class="form-control" id="ar_phone" name="ar_phone" 
                                       pattern="[\d\s\-\(\)\+\.]{10,}" 
                                       title="Enter a valid phone number (10-15 digits)"
                                       value="<?php echo htmlspecialchars($customer['ar_phone'] ?? ''); ?>">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="mb-3">
                                <label for="ar_email" class="form-label">Email</label>
                                <input type="email" class="form-control" id="ar_email" name="ar_email" value="<?php echo htmlspecialchars($customer['ar_email'] ?? ''); ?>">
                            </div>
                        </div>
                    </div>

                    <div class="text-end">
                        <button type="submit" class="btn btn-primary btn-lg">
                            <i class="bi bi-save"></i> Save Changes
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="assets/js/main.js"></script>
    <script>
    function submitCustomer(event) {
        event.preventDefault();

        const formData = new FormData(event.target);
        const data = Object.fromEntries(formData.entries());
        
        // Show loading state
        const submitBtn = event.target.querySelector('button[type="submit"]');
        const originalText = submitBtn.innerHTML;
        submitBtn.innerHTML = '<i class="bi bi-hourglass-split"></i> Saving...';
        submitBtn.disabled = true;

        fetch('api/update_customer.php', {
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
                clearValidationErrors();
                
                // Show success message with SweetAlert2
                Swal.fire({
                    icon: 'success',
                    title: 'Success!',
                    text: 'Customer has been updated successfully.',
                    timer: 2000,
                    showConfirmButton: false
                }).then(() => {
                    window.location.href = 'customer_view.php?id=' + data.customer_id;
                });
            } else {
                // Clear any previous errors
                clearValidationErrors();
                
                // Reset button state
                submitBtn.innerHTML = originalText;
                submitBtn.disabled = false;
                
                // Check if it's a duplicate name error
                if (data.message.includes('company name already exists')) {
                    showFieldError('name', data.message);
                } else {
                    // Show generic error with SweetAlert2
                    Swal.fire({
                        icon: 'error',
                        title: 'Error!',
                        text: data.message || 'Failed to update customer. Please try again.',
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
                text: 'An error occurred while saving the customer. Please try again.',
                confirmButtonText: 'OK',
                confirmButtonColor: '#d33'
            });
        });

        return false;
    }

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
    document.getElementById('name').addEventListener('input', function() {
        if (this.classList.contains('is-invalid')) {
            this.classList.remove('is-invalid');
            document.getElementById('nameError').style.display = 'none';
        }
    });
    </script>

<?php include 'includes/footer.php'; ?> 