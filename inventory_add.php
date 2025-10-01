<?php
require_once 'includes/init.php';
require_once 'includes/session_config.php';
require_once 'includes/auth_check.php';
require_once 'config/database.php';

// Initialize $cloned_item_data to null
$cloned_item_data = null;

// Generate a preview of the next lot number
$today = date('Ymd');
$stmt = $conn->prepare("SELECT MAX(lot_number) as max_lot FROM inventory WHERE lot_number LIKE ?");
$stmt->execute([$today . '%']);
$result = $stmt->fetch(PDO::FETCH_ASSOC);

$sequence = 1; // Default start with 0001
if ($result && $result['max_lot']) {
    // Extract sequence number from the max lot number and increment
    $sequence = (int)substr($result['max_lot'], -4) + 1;
}
$preview_lot_number = $today . str_pad($sequence, 4, '0', STR_PAD_LEFT);

// Check if clone_id is set in the URL
if (isset($_GET['clone_id']) && !empty($_GET['clone_id'])) {
    $clone_id = filter_var($_GET['clone_id'], FILTER_SANITIZE_NUMBER_INT);
    
    // Fetch the inventory item to clone
    // We need to fetch the latest version of the part using part_id, not inventory_id directly,
    // as inventory_id might point to an older record if multiple entries for the same part_id exist.
    // However, the inventory_id passed is from the main list which already gets the latest.
    // Let's adjust the query slightly if we expect to clone from any inventory_id.
    // For simplicity and given the current setup in inventory.php, using inventory_id directly is fine
    // as it already points to the 'latest' representation via the view logic there.
    
    $stmt = $conn->prepare("SELECT * FROM inventory WHERE inventory_id = :inventory_id");
    $stmt->bindParam(':inventory_id', $clone_id, PDO::PARAM_INT);
    $stmt->execute();
    $cloned_item_data = $stmt->fetch(PDO::FETCH_ASSOC);

    // If cloning, we might want to clear or suggest new unique fields like Part ID and Lot Number
    // For now, we'll pre-fill them, and the user can change them.
    // Or, we can append "-CLONE" to part_id to suggest a new one.
    if ($cloned_item_data) {
        // $cloned_item_data['part_id'] .= '-CLONE'; // Optional: Modify part_id
        // $cloned_item_data['lot_number'] = ''; // Optional: Clear lot number or generate new
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo $_SESSION['csrf_token']; ?>">
    <title><?php echo $cloned_item_data ? 'Clone & Add New Inventory Item' : 'Add New Inventory Item'; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css" rel="stylesheet">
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
        
        .highlight-updated-inventory {
            background-color: #fff3cd !important;
            animation: highlightPulse 2s ease-in-out;
        }
        
        @keyframes highlightPulse {
            0% { background-color: #fff3cd; }
            50% { background-color: #ffeaa7; }
            100% { background-color: #fff3cd; }
        }
        
        .highlight-updated-inventory:hover {
            background-color: #ffeaa7 !important;
        }
    </style>
</head>
<body>
    <?php include 'includes/navbar.php'; ?>

    <div class="container-fluid mt-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="bi bi-box-seam me-2"></i><?php echo $cloned_item_data ? 'Clone & Add New Inventory Item' : 'Add New Inventory Item'; ?></h2>
            <a href="<?php echo (isset($_GET['return_to']) && $_GET['return_to'] === 'lot_history' && isset($_GET['part_id'])) ? 'inventory_lot_history.php?part_id=' . urlencode($_GET['part_id']) : 'inventory.php'; ?>" class="btn btn-secondary">
                <i class="bi bi-arrow-left me-2"></i>Back to <?php echo (isset($_GET['return_to']) && $_GET['return_to'] === 'lot_history') ? 'Lot History' : 'Inventory'; ?>
            </a>
        </div>
        
        <?php if ($cloned_item_data): ?>
        <div class="alert alert-info mb-4">
            <i class="bi bi-info-circle me-2"></i>
            <strong>Cloning from:</strong> Lot <?php echo htmlspecialchars($cloned_item_data['lot_number']); ?> - <?php echo htmlspecialchars($cloned_item_data['part_name_number']); ?>
            <br><small class="text-muted">All fields have been pre-filled with data from the original item. You can modify any values before saving.</small>
        </div>
        <?php endif; ?>

        <form id="inventoryForm" method="post" enctype="multipart/form-data">
            <!-- Hidden fields to preserve return parameters -->
            <?php if (isset($_GET['return_to']) && $_GET['return_to'] === 'lot_history' && isset($_GET['part_id'])): ?>
                <input type="hidden" name="return_to" value="<?php echo htmlspecialchars($_GET['return_to']); ?>">
                <input type="hidden" name="part_id" value="<?php echo htmlspecialchars($_GET['part_id']); ?>">
            <?php endif; ?>
            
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
                            <input type="text" class="form-control" name="part_id" required value="<?php echo htmlspecialchars($cloned_item_data['part_id'] ?? ''); ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label required">Part Name/Number</label>
                            <input type="text" class="form-control" name="part_name_number" required value="<?php echo htmlspecialchars($cloned_item_data['part_name_number'] ?? ''); ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label required">Manufacturer's Part Number</label>
                            <input type="text" class="form-control" name="manufacturer_part_number" required value="<?php echo htmlspecialchars($cloned_item_data['manufacturer_part_number'] ?? ''); ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label required">Supplier's Part Number</label>
                            <input type="text" class="form-control" name="supplier_part_number" required value="<?php echo htmlspecialchars($cloned_item_data['supplier_part_number'] ?? ''); ?>">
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
                            <textarea class="form-control" name="description" rows="3"><?php echo htmlspecialchars($cloned_item_data['description'] ?? ''); ?></textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Description on Purchase</label>
                            <textarea class="form-control" name="description_purchase" rows="3"><?php echo htmlspecialchars($cloned_item_data['description_purchase'] ?? ''); ?></textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Description on Sale</label>
                            <textarea class="form-control" name="description_sale" rows="3"><?php echo htmlspecialchars($cloned_item_data['description_sale'] ?? ''); ?></textarea>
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
                            <div class="input-group">
                                <input type="text" class="form-control bg-light" value="<?php echo $preview_lot_number; ?>" readonly>
                                <span class="input-group-text bg-light" data-bs-toggle="tooltip" data-bs-placement="top" title="Format: YYYYMMDD followed by a sequential number starting with 0001 each day. This number increments for each new inventory item added on the same day."><i class="bi bi-info-circle"></i></span>
                            </div>
                            <small class="form-text text-muted">Preview only. Actual lot number will be auto-generated when saved.</small>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label required">PO Number</label>
                            <input type="text" class="form-control" name="po_number" required value="<?php echo htmlspecialchars($cloned_item_data['po_number'] ?? ''); ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label required">Stock Quantity</label>
                            <input type="number" class="form-control" name="current_stock" min="0" required value="<?php echo htmlspecialchars($cloned_item_data['current_stock'] ?? ''); ?>">
                        </div>
                    </div>
                    
                    <div class="row g-3 mt-2">
                        <div class="col-md-4">
                            <label class="form-label required">Unit Cost</label>
                            <div class="input-group">
                                <span class="input-group-text">$</span>
                                <input type="number" class="form-control" name="unit_cost" step="0.01" min="0" required value="<?php echo htmlspecialchars($cloned_item_data['unit_cost'] ?? ''); ?>">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Sale Price</label>
                            <div class="input-group">
                                <span class="input-group-text">$</span>
                                <input type="number" class="form-control" name="sale_price" step="0.01" min="0" value="<?php echo htmlspecialchars($cloned_item_data['sale_price'] ?? ''); ?>">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Minimum Reorder Point</label>
                            <input type="number" class="form-control" name="min_reorder_point" min="0" value="<?php echo htmlspecialchars($cloned_item_data['min_reorder_point'] ?? ''); ?>">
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
                            <input type="text" class="form-control" name="purchase_account" value="<?php echo htmlspecialchars($cloned_item_data['purchase_account'] ?? ''); ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Sales Account</label>
                            <input type="text" class="form-control" name="sales_account" value="<?php echo htmlspecialchars($cloned_item_data['sales_account'] ?? ''); ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">COGS Account</label>
                            <input type="text" class="form-control" name="cogs_account" value="<?php echo htmlspecialchars($cloned_item_data['cogs_account'] ?? ''); ?>">
                        </div>
                    </div>
                </div>
            </div>

            <!-- Media & Identification -->
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="card-title mb-0">
                        <i class="bi bi-image me-2"></i>Media & Identification
                    </h5>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Picture</label>
                            <div class="drag-drop-zone" id="dropZone">
                                <input type="file" class="form-control" id="picture" name="picture" accept="image/*" onchange="previewImage(this)" style="display: none;">
                                <div id="dropZoneText">
                                    <i class="bi bi-cloud-upload display-4"></i>
                                    <p class="mb-0">Drag and drop an image here or</p>
                                    <button type="button" class="btn btn-outline-primary mt-2" onclick="document.getElementById('picture').click()">
                                        Browse Files
                                    </button>
                                </div>
                                <div id="imagePreview" class="mt-3 d-none">
                                    <img src="" alt="Preview" class="img-thumbnail" style="max-width: 200px;">
                                    <button type="button" class="btn btn-sm btn-danger mt-2" onclick="clearImagePreview()">
                                        <i class="bi bi-x-circle"></i> Remove
                                    </button>
                                </div>
                            </div>
                            <small class="text-muted">Supported formats: JPG, PNG, GIF (max 5MB)</small>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">QR Code</label>
                            <div id="qrPreview" class="text-center">
                                <p class="text-muted mb-2">QR Code will be generated automatically using the Part ID</p>
                                <div class="qr-placeholder">
                                    <i class="bi bi-qr-code" style="font-size: 100px; color: #dee2e6;"></i>
                                </div>
                                <?php if ($cloned_item_data && !empty($cloned_item_data['qr_code_url'])): ?>
                                <p class="mt-2 text-muted small">Previous QR code existed. A new one will be generated upon saving with the new Part ID.</p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="d-flex justify-content-end gap-2 mb-4">
                <button type="button" class="btn btn-secondary" onclick="window.location.href='inventory.php'">
                    <i class="bi bi-x-circle me-2"></i>Cancel
                </button>
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-save me-2"></i>Save Item
                </button>
            </div>
        </form>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        // Handle drag and drop
        const dropZone = document.getElementById('dropZone');
        const imageInput = document.getElementById('picture');

        ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
            dropZone.addEventListener(eventName, preventDefaults, false);
        });

        function preventDefaults(e) {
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

        dropZone.addEventListener('drop', handleDrop, false);

        function handleDrop(e) {
            const dt = e.dataTransfer;
            const files = dt.files;

            imageInput.files = files;
            previewImage(imageInput);
        }

        // Image preview
        function previewImage(input) {
            const preview = document.getElementById('imagePreview');
            const previewImg = preview.querySelector('img');
            const dropZoneText = document.getElementById('dropZoneText');
            
            if (input.files && input.files[0]) {
                // Validate file type
                const file = input.files[0];
                const validTypes = ['image/jpeg', 'image/png', 'image/gif'];
                if (!validTypes.includes(file.type)) {
                    Swal.fire({
                        icon: 'error',
                        title: 'Invalid File Type',
                        text: 'Please select a valid image file (JPG, PNG, or GIF)'
                    });
                    input.value = '';
                    return;
                }
                
                // Validate file size (5MB)
                if (file.size > 5 * 1024 * 1024) {
                    Swal.fire({
                        icon: 'error',
                        title: 'File Too Large',
                        text: 'Please select an image smaller than 5MB'
                    });
                    input.value = '';
                    return;
                }
                
                const reader = new FileReader();
                reader.onload = function(e) {
                    previewImg.src = e.target.result;
                    preview.classList.remove('d-none');
                    dropZoneText.classList.add('d-none');
                };
                reader.readAsDataURL(file);
            }
        }

        function clearImagePreview() {
            const input = document.getElementById('picture');
            const preview = document.getElementById('imagePreview');
            const previewImg = preview.querySelector('img');
            const dropZoneText = document.getElementById('dropZoneText');
            
            input.value = '';
            previewImg.src = '';
            preview.classList.add('d-none');
            dropZoneText.classList.remove('d-none');
        }

        // Form submission
        document.getElementById('inventoryForm').addEventListener('submit', async function(e) {
            e.preventDefault();
            
            const formData = new FormData(this);
            formData.append('csrf_token', document.querySelector('meta[name="csrf-token"]').content);
            
            // Generate QR code content using only part_id
            const partId = formData.get('part_id');
            formData.append('qr_code_content', partId);
            
            try {
                const submitBtn = this.querySelector('button[type="submit"]');
                const originalBtnText = submitBtn.innerHTML;
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Saving...';
                
                const response = await fetch('api/add_inventory.php', {
                    method: 'POST',
                    body: formData
                });
                
                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }
                
                const data = await response.json();
                
                if (data.success) {
                    await Swal.fire({
                        icon: 'success',
                        title: 'Success!',
                        text: 'Inventory item added successfully',
                        timer: 1500,
                        showConfirmButton: false
                    });
                    
                    // Check if we should return to lot history page
                    const returnTo = formData.get('return_to');
                    const partId = formData.get('part_id');
                    const newInventoryId = data.inventory_id; // Get the new inventory ID from response
                    
                    if (returnTo === 'lot_history' && partId) {
                        window.location.href = `inventory_lot_history.php?part_id=${encodeURIComponent(partId)}&highlight_lot=${newInventoryId}`;
                    } else {
                        window.location.href = `inventory.php?highlight_inventory=${newInventoryId}`;
                    }
                } else {
                    throw new Error(data.message || 'Failed to add inventory item');
                }
            } catch (error) {
                console.error('Error:', error);
                await Swal.fire({
                    icon: 'error',
                    title: 'Error',
                    text: error.message || 'An unexpected error occurred'
                });
            } finally {
                const submitBtn = this.querySelector('button[type="submit"]');
                submitBtn.disabled = false;
                submitBtn.innerHTML = '<i class="bi bi-save me-2"></i>Save Item';
            }
        });
    </script>
</body>
</html> 