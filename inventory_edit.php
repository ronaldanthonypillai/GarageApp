<?php
require_once 'includes/init.php';
require_once 'includes/session_config.php';
require_once 'includes/auth_check.php';
require_once 'config/database.php';

// Validate and get inventory ID
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: inventory.php');
    exit;
}

$inventory_id = (int)$_GET['id'];

// Determine where the user came from for the back button
$return_to = isset($_GET['return_to']) ? $_GET['return_to'] : 'inventory';
$back_url = 'inventory.php';
$back_text = 'Back to Inventory';

if ($return_to === 'lot_history' && isset($_GET['part_id'])) {
    $back_url = 'inventory_lot_history.php?part_id=' . urlencode($_GET['part_id']);
    $back_text = 'Back to Lot History';
} elseif ($return_to === 'inventory') {
    $back_url = 'inventory.php';
    $back_text = 'Back to Inventory';
}

// Fetch inventory item details
$stmt = $conn->prepare("SELECT * FROM inventory WHERE inventory_id = ?");
$stmt->execute([$inventory_id]);
$item = $stmt->fetch(PDO::FETCH_ASSOC);

// If item not found, redirect back to inventory list
if (!$item) {
    header('Location: inventory.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo $_SESSION['csrf_token']; ?>">
    <title>Edit Inventory Item</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <style>
        .drag-drop-zone {
            border: 2px dashed #ccc;
            border-radius: 8px;
            padding: 20px;
            text-align: center;
            background: #f8f9fa;
            transition: all 0.3s ease;
        }
        .drag-drop-zone.dragover {
            background: #e9ecef;
            border-color: #6c757d;
        }
        .form-label {
            font-weight: 500;
        }
        .required::after {
            content: "*";
            color: red;
            margin-left: 4px;
        }
        .card {
            box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
        }
        .card-header {
            background-color: #f8f9fa;
            border-bottom: 1px solid rgba(0, 0, 0, 0.125);
        }
        .readonly-field {
            background-color: #e9ecef;
            cursor: not-allowed;
        }
    </style>
</head>
<body>
    <?php include 'includes/navbar.php'; ?>

    <div class="container-fluid mt-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="bi bi-pencil-square me-2"></i>Edit Inventory Item</h2>
            <a href="<?php echo $back_url; ?>" class="btn btn-secondary">
                <i class="bi bi-arrow-left me-2"></i><?php echo $back_text; ?>
            </a>
        </div>

        <form id="editForm" class="needs-validation" novalidate enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
            <input type="hidden" name="inventory_id" value="<?php echo $inventory_id; ?>">
            <input type="hidden" name="part_name_number" value="<?php echo htmlspecialchars($item['part_name_number']); ?>">
            <input type="hidden" name="manufacturer_part_number" value="<?php echo htmlspecialchars($item['manufacturer_part_number']); ?>">
            <input type="hidden" name="supplier_part_number" value="<?php echo htmlspecialchars($item['supplier_part_number']); ?>">

            <!-- Basic Information -->
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="card-title mb-0">
                        <i class="bi bi-info-circle me-2"></i>Basic Information
                    </h5>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label required">Part ID</label>
                            <input type="text" class="form-control readonly-field" value="<?php echo htmlspecialchars($item['part_id']); ?>" readonly>
                            <small class="text-muted">Part ID cannot be changed after creation</small>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label required">Part Name/Number</label>
                            <input type="text" class="form-control readonly-field" value="<?php echo htmlspecialchars($item['part_name_number']); ?>" readonly>
                            <small class="text-muted">Part number cannot be changed after creation</small>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label required">Manufacturer's Part Number</label>
                            <input type="text" class="form-control readonly-field" value="<?php echo htmlspecialchars($item['manufacturer_part_number']); ?>" readonly>
                            <small class="text-muted">Manufacturer's part number cannot be changed after creation</small>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label required">Supplier's Part Number</label>
                            <input type="text" class="form-control readonly-field" value="<?php echo htmlspecialchars($item['supplier_part_number']); ?>" readonly>
                            <small class="text-muted">Supplier's part number cannot be changed after creation</small>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Descriptions -->
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="card-title mb-0">
                        <i class="bi bi-file-text me-2"></i>Descriptions
                    </h5>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Description of the Part</label>
                            <textarea class="form-control" name="description" rows="3" placeholder="Enter a detailed description of the part"><?php echo htmlspecialchars($item['description']); ?></textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Description on Purchase</label>
                            <textarea class="form-control" name="description_purchase" rows="3" placeholder="Enter description for purchase documents"><?php echo htmlspecialchars($item['description_purchase']); ?></textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Description on Sale</label>
                            <textarea class="form-control" name="description_sale" rows="3" placeholder="Enter description for sale documents"><?php echo htmlspecialchars($item['description_sale']); ?></textarea>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Financial Information -->
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="card-title mb-0">
                        <i class="bi bi-currency-dollar me-2"></i>Financial Information
                    </h5>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Lot Number <span class="badge bg-info text-white">Auto-generated</span></label>
                            <input type="text" class="form-control readonly-field" value="<?php echo htmlspecialchars($item['lot_number']); ?>" readonly>
                            <small class="text-muted">Lot number is auto-generated and cannot be changed.</small>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">PO Number</label>
                            <input type="text" class="form-control readonly-field" value="<?php echo htmlspecialchars($item['po_number'] ?? ''); ?>" readonly>
                            <small class="text-muted">PO number cannot be changed after creation</small>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label required">Current Stock</label>
                            <input type="number" class="form-control readonly-field" value="<?php echo $item['current_stock']; ?>" readonly>
                            <small class="text-muted">Current stock is updated via transactions.</small>
                        </div>
                    </div>
                    
                    <div class="row g-3 mt-2">
                        <div class="col-md-4">
                            <label class="form-label required">Unit Cost</label>
                            <div class="input-group">
                                <span class="input-group-text">$</span>
                                <input type="number" class="form-control readonly-field" value="<?php echo $item['unit_cost']; ?>" readonly>
                            </div>
                            <small class="text-muted">Unit cost cannot be changed after creation.</small>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Sale Price</label>
                            <div class="input-group">
                                <span class="input-group-text">$</span>
                                <input type="number" class="form-control" name="sale_price" step="0.01" min="0" value="<?php echo $item['sale_price']; ?>" placeholder="Enter sale price">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Minimum Reorder Point</label>
                            <input type="number" class="form-control" name="min_reorder_point" min="0" value="<?php echo $item['min_reorder_point']; ?>" placeholder="Enter minimum stock level">
                        </div>
                    </div>
                </div>
            </div>

            <!-- Accounting Information -->
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="card-title mb-0">
                        <i class="bi bi-journal-text me-2"></i>Accounting Information
                    </h5>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Purchase Account</label>
                            <input type="text" class="form-control" name="purchase_account" value="<?php echo htmlspecialchars($item['purchase_account']); ?>" placeholder="Enter purchase account number">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Sales Account</label>
                            <input type="text" class="form-control" name="sales_account" value="<?php echo htmlspecialchars($item['sales_account']); ?>" placeholder="Enter sales account number">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">COGS Account</label>
                            <input type="text" class="form-control" name="cogs_account" value="<?php echo htmlspecialchars($item['cogs_account']); ?>" placeholder="Enter COGS account number">
                        </div>
                    </div>
                </div>
            </div>

            <!-- Media -->
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="card-title mb-0">
                        <i class="bi bi-image me-2"></i>Media
                    </h5>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Product Image</label>
                            <div class="drag-drop-zone" id="dropZone">
                                <input type="file" class="form-control" name="picture" accept="image/*" id="pictureInput" style="display: none;">
                                <div class="text-center">
                                    <i class="bi bi-cloud-upload fs-2"></i>
                                    <p class="mb-0">Drag and drop an image here or click to browse</p>
                                    <small class="text-muted">Supported formats: JPG, PNG, GIF (Max size: 5MB)</small>
                                </div>
                            </div>
                            <?php if (!empty($item['picture_url'])): ?>
                                <div class="mt-3">
                                    <label class="form-label">Current Image</label>
                                    <div class="d-flex align-items-center">
                                        <img src="<?php echo htmlspecialchars($item['picture_url']); ?>" alt="Current Product Image" class="img-thumbnail me-3" style="max-height: 100px;">
                                        <small class="text-muted">Upload a new image to replace the current one</small>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="d-flex gap-2 mb-4">
                <button type="submit" id="saveButton" class="btn btn-primary">
                    <i class="bi bi-save me-2"></i>Save Changes
                </button>
                <a href="inventory_view.php?id=<?php echo $inventory_id; ?>" class="btn btn-secondary">Cancel</a>
            </div>
        </form>
    </div>

    <!-- Add required JavaScript libraries -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const form = document.getElementById('editForm');
        const dropZone = document.getElementById('dropZone');
        const pictureInput = document.getElementById('pictureInput');
        
        // Handle drag and drop
        ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
            dropZone.addEventListener(eventName, preventDefaults, false);
        });

        function preventDefaults (e) {
            e.preventDefault();
            e.stopPropagation();
        }

        ['dragenter', 'dragover'].forEach(eventName => {
            dropZone.addEventListener(eventName, highlight, false);
        });

        ['dragleave', 'drop'].forEach(eventName => {
            dropZone.addEventListener(eventName, unhighlight, false);
        });

        function highlight(e) {
            dropZone.classList.add('dragover');
        }

        function unhighlight(e) {
            dropZone.classList.remove('dragover');
        }

        // Function to update preview
        function updatePreview(file) {
            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    const previewContainer = document.querySelector('.mt-3') || document.createElement('div');
                    previewContainer.className = 'mt-3';
                    previewContainer.innerHTML = `
                        <label class="form-label">Selected Image</label>
                        <div class="d-flex align-items-center">
                            <img src="${e.target.result}" alt="Selected Image" class="img-thumbnail me-3" style="max-height: 100px;">
                            <small class="text-muted">New image selected</small>
                        </div>
                    `;
                    if (!document.querySelector('.mt-3')) {
                        dropZone.parentNode.appendChild(previewContainer);
                    }
                };
                reader.readAsDataURL(file);
            }
        }

        // Handle click to browse
        dropZone.addEventListener('click', () => {
            pictureInput.click();
        });

        // Handle file selection via input
        pictureInput.addEventListener('change', function(e) {
            const file = this.files[0];
            if (file) {
                updatePreview(file);
            }
        });

        // Handle drop
        dropZone.addEventListener('drop', function(e) {
            const dt = e.dataTransfer;
            const file = dt.files[0];
            
            if (file) {
                pictureInput.files = dt.files;
                updatePreview(file);
            }
        });

        // Form validation
        form.addEventListener('submit', async function(e) {
            if (!form.checkValidity()) {
                e.preventDefault();
                e.stopPropagation();
                form.classList.add('was-validated');
                return;
            }

            e.preventDefault();
            const submitButton = document.getElementById('saveButton');
            submitButton.disabled = true;
            submitButton.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Saving...';

            try {
                const formData = new FormData(this);

                const response = await fetch('api/update_inventory.php', {
                    method: 'POST',
                    body: formData
                });

                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }

                const result = await response.json();
                
                if (result.success) {
                    await Swal.fire({
                        icon: 'success',
                        title: 'Success!',
                        text: 'Inventory item updated successfully',
                        timer: 1500,
                        showConfirmButton: false
                    });
                    
                    // Redirect based on where user came from
                    const urlParams = new URLSearchParams(window.location.search);
                    const returnTo = urlParams.get('return_to');
                    const partId = urlParams.get('part_id');
                    
                    let redirectUrl = 'inventory.php'; // default
                    if (returnTo === 'lot_history' && partId) {
                        redirectUrl = 'inventory_lot_history.php?part_id=' + encodeURIComponent(partId) + '&highlight_lot=' + <?php echo $inventory_id; ?>;
                    } else if (returnTo === 'inventory') {
                        redirectUrl = 'inventory.php?highlight_inventory=' + <?php echo $inventory_id; ?>;
                    }
                    
                    window.location.href = redirectUrl;
                } else {
                    throw new Error(result.message || 'Failed to save changes');
                }
            } catch (error) {
                console.error('Error during save:', error);
                await Swal.fire({
                    icon: 'error',
                    title: 'Error',
                    text: error.message || 'Failed to save changes. Please try again.'
                });
            } finally {
                submitButton.disabled = false;
                submitButton.innerHTML = '<i class="bi bi-save me-2"></i>Save Changes';
            }
        });
    });
    </script>
</body>
</html> 