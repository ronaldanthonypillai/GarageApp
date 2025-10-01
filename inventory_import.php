<?php
require_once 'includes/init.php';
require_once 'includes/session_config.php';
require_once 'includes/auth_check.php';
require_once 'config/database.php';

// Create template directory if it doesn't exist
$templateDir = 'templates';
if (!file_exists($templateDir)) {
    mkdir($templateDir, 0777, true);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventory Import - Diesel Garage</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <!-- Add CSRF token meta tag -->
    <meta name="csrf-token" content="<?php echo $_SESSION['csrf_token']; ?>">
</head>
<body>
    <?php include 'includes/navbar.php'; ?>
    
<div class="container-fluid mt-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="bi bi-file-earmark-excel me-2"></i>Import Inventory Items</h2>
        <div>
            <a href="inventory.php" class="btn btn-secondary">
                <i class="bi bi-arrow-left me-2"></i>Back to Inventory
            </a>
        </div>
    </div>

    <!-- Alert for messages -->
    <div id="alertContainer"></div>

    <div class="row">
        <div class="col-md-6">
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="card-title mb-0">
                        <i class="bi bi-upload me-2"></i>Upload Excel File
                    </h5>
                </div>
                <div class="card-body">
                    <form id="importForm" enctype="multipart/form-data">
                        <div class="mb-4">
                            <label class="form-label">Excel File</label>
                            <div class="drag-drop-zone" id="dropZone">
                                <input type="file" class="form-control" id="excelFile" name="excelFile" accept=".xlsx,.xls,.csv" style="display: none;">
                                <div id="dropZoneText">
                                    <i class="bi bi-cloud-upload display-4"></i>
                                    <p class="mb-0">Drag and drop an Excel file here or</p>
                                    <button type="button" class="btn btn-outline-primary mt-2" onclick="document.getElementById('excelFile').click()">
                                        Browse Files
                                    </button>
                                </div>
                                <div id="fileInfo" class="mt-3 d-none">
                                    <div class="d-flex align-items-center">
                                        <i class="bi bi-file-earmark-excel fs-1 me-3 text-success"></i>
                                        <div>
                                            <h5 id="fileName" class="mb-1"></h5>
                                            <p id="fileSize" class="text-muted mb-0"></p>
                                        </div>
                                        <button type="button" class="btn btn-sm btn-outline-danger ms-auto" id="clearFileBtn">
                                            <i class="bi bi-x-lg"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <small class="text-muted">Supported formats: XLSX, XLS, CSV (max 5MB)</small>
                        </div>

                        <div class="d-grid gap-2">
                            <button type="button" id="importBtn" class="btn btn-primary" disabled>
                                <i class="bi bi-cloud-upload me-2"></i>Import Inventory Items
                            </button>
                            <a href="<?php echo htmlspecialchars(dirname($_SERVER['PHP_SELF']) . '/templates/inventory_import_template.xlsx'); ?>" class="btn btn-outline-secondary">
                                <i class="bi bi-download me-2"></i>Download Template
                            </a>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-md-6">
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="card-title mb-0">
                        <i class="bi bi-info-circle me-2"></i>Import Instructions
                    </h5>
                </div>
                <div class="card-body">
                    <h6 class="fw-bold">How to Import Inventory Items:</h6>
                    <ol class="mb-4">
                        <li>Download the template Excel file using the button below</li>
                        <li>Fill in the required inventory information in the template</li>
                        <li>Upload the completed file using the form on the left</li>
                        <li>Review any validation messages after upload</li>
                        <li>Confirm the import when ready</li>
                    </ol>

                    <h6 class="fw-bold">Required Fields:</h6>
                    <ul class="mb-4">
                        <li><strong>Part ID</strong> - Unique identifier for the part</li>
                        <li><strong>Part Name/Number</strong> - Name or number of the part</li>
                        <li><strong>Manufacturer's Part Number</strong> - Manufacturer's part number</li>
                        <li><strong>Supplier's Part Number</strong> - Supplier's part number</li>
                        <li><strong>PO Number</strong> - Purchase Order number (mandatory)</li>
                        <li><strong>Unit Cost</strong> - Cost per unit</li>
                        <li><strong>Stock Quantity</strong> - Quantity in stock</li>
                    </ul>

                    <div class="alert alert-info">
                        <i class="bi bi-lightbulb me-2"></i>
                        <strong>Tip:</strong> Lot numbers will be automatically generated following the format YYYYMMDDNNNN.
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Import Results Card (initially hidden) -->
    <div class="card mb-4 d-none" id="resultsCard">
        <div class="card-header">
            <h5 class="card-title mb-0">
                <i class="bi bi-list-check me-2"></i>Import Results
            </h5>
        </div>
        <div class="card-body">
            <div class="d-flex justify-content-between mb-3">
                <div>
                    <span class="badge bg-success me-2" id="successCount">0 Successful</span>
                    <span class="badge bg-danger me-2" id="errorCount">0 Failed</span>
                    <span class="badge bg-warning text-dark" id="skipCount">0 Skipped</span>
                </div>
                <div>
                    <button type="button" class="btn btn-sm btn-outline-success" id="downloadResultsBtn">
                        <i class="bi bi-download me-1"></i>Download Results
                    </button>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-sm table-striped" id="resultsTable">
                    <thead>
                        <tr>
                            <th>Row</th>
                            <th>Part ID</th>
                            <th>Part Name</th>
                            <th>Status</th>
                            <th>Message</th>
                        </tr>
                    </thead>
                    <tbody id="resultsTableBody">
                        <!-- Results will be populated here -->
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Processing Modal -->
<div class="modal fade" id="processingModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-body text-center p-4">
                <div class="spinner-border text-primary mb-3" role="status" style="width: 3rem; height: 3rem;">
                    <span class="visually-hidden">Loading...</span>
                </div>
                <h5 class="mb-2">Processing Your File</h5>
                <p class="text-muted mb-4">Please wait while we process your inventory data...</p>
                <div class="progress">
                    <div class="progress-bar progress-bar-striped progress-bar-animated" id="importProgress" role="progressbar" style="width: 0%"></div>
                </div>
                <p class="mt-2 mb-0"><small id="progressText">Analyzing file...</small></p>
            </div>
        </div>
    </div>
</div>

<style>
    .drag-drop-zone {
        border: 2px dashed #ccc;
        border-radius: 8px;
        padding: 30px;
        text-align: center;
        background: #f8f9fa;
        transition: all 0.3s ease;
    }
    .drag-drop-zone.dragover {
        background: #e9ecef;
        border-color: #6c757d;
    }
    .status-success {
        color: #198754;
    }
    .status-error {
        color: #dc3545;
    }
    .status-warning {
        color: #fd7e14;
    }
</style>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        // Add CSRF token to all AJAX requests
        const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
        
        const dropZone = document.getElementById('dropZone');
        const fileInput = document.getElementById('excelFile');
        const fileName = document.getElementById('fileName');
        const fileSize = document.getElementById('fileSize');
        const fileInfo = document.getElementById('fileInfo');
        const dropZoneText = document.getElementById('dropZoneText');
        const importBtn = document.getElementById('importBtn');
        const importForm = document.getElementById('importForm');
        const clearFileBtn = document.getElementById('clearFileBtn');

        // Drag and drop handlers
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

        function highlight() {
            dropZone.classList.add('dragover');
        }

        function unhighlight() {
            dropZone.classList.remove('dragover');
        }

        // Handle file drop
        dropZone.addEventListener('drop', handleDrop, false);

        function handleDrop(e) {
            const dt = e.dataTransfer;
            const files = dt.files;
            fileInput.files = files;
            updateFileInfo();
        }

        // Handle file selection via input
        fileInput.addEventListener('change', updateFileInfo);

        function updateFileInfo() {
            if (fileInput.files && fileInput.files[0]) {
                const file = fileInput.files[0];
                
                // Validate file type
                const validTypes = [
                    'application/vnd.ms-excel',
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'application/vnd.oasis.opendocument.spreadsheet',
                    'text/csv'
                ];
                
                const fileExtension = file.name.split('.').pop().toLowerCase();
                const validExtensions = ['xls', 'xlsx', 'csv'];
                
                if (!validTypes.includes(file.type) && !validExtensions.includes(fileExtension)) {
                    showAlert('danger', 'Invalid file type. Please upload an Excel file (.xlsx, .xls, .csv).');
                    clearFileSelection();
                    return;
                }
                
                // Validate file size (5MB max)
                if (file.size > 5 * 1024 * 1024) {
                    showAlert('danger', 'File is too large. Maximum size is 5MB.');
                    clearFileSelection();
                    return;
                }
                
                // Display file info
                fileName.textContent = file.name;
                fileSize.textContent = formatFileSize(file.size);
                fileInfo.classList.remove('d-none');
                dropZoneText.classList.add('d-none');
                importBtn.disabled = false;
            } else {
                clearFileSelection();
            }
        }

        function formatFileSize(bytes) {
            if (bytes < 1024) return bytes + ' bytes';
            else if (bytes < 1048576) return (bytes / 1024).toFixed(1) + ' KB';
            else return (bytes / 1048576).toFixed(1) + ' MB';
        }

        function clearFileSelection() {
            // Reset the file input
            fileInput.value = '';
            // Hide file info and show drop zone text
            fileInfo.classList.add('d-none');
            dropZoneText.classList.remove('d-none');
            // Disable import button
            importBtn.disabled = true;
            // Clear the file name and size displays
            fileName.textContent = '';
            fileSize.textContent = '';
            // Reset the form
            importForm.reset();
        }

        // Add click event listener for the clear button
        clearFileBtn.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            clearFileSelection();
        });

        function showAlert(type, message) {
            const alertContainer = document.getElementById('alertContainer');
            const alert = document.createElement('div');
            alert.className = `alert alert-${type} alert-dismissible fade show`;
            alert.innerHTML = `
                ${message}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            `;
            alertContainer.appendChild(alert);
            
            // Auto-dismiss after 5 seconds
            setTimeout(() => {
                alert.classList.remove('show');
                setTimeout(() => alert.remove(), 150);
            }, 5000);
        }

        // Handle import button click
        importBtn.addEventListener('click', function() {
            // Show processing modal
            const processingModal = new bootstrap.Modal(document.getElementById('processingModal'));
            processingModal.show();
            
            // Create FormData object
            const formData = new FormData(importForm);
            
            // Add CSRF token
            formData.append('csrf_token', csrfToken);
            
            // Reset progress
            document.getElementById('importProgress').style.width = '0%';
            document.getElementById('progressText').textContent = 'Analyzing file...';
            
            // Hide results card
            document.getElementById('resultsCard').classList.add('d-none');
            
            // Simulate progress (in production, this would be updated via AJAX)
            let progress = 0;
            const progressBar = document.getElementById('importProgress');
            const progressText = document.getElementById('progressText');
            
            const progressInterval = setInterval(() => {
                if (progress < 90) {
                    progress += 5;
                    progressBar.style.width = progress + '%';
                    if (progress < 30) {
                        progressText.textContent = 'Validating data...';
                    } else if (progress < 60) {
                        progressText.textContent = 'Processing inventory items...';
                    } else {
                        progressText.textContent = 'Saving to database...';
                    }
                }
            }, 300);
            
            // Submit form via AJAX
            fetch('api/process_inventory_import.php', {
                method: 'POST',
                body: formData
            })
            .then(response => {
                if (!response.ok) {
                    throw new Error('Network response was not ok');
                }
                return response.json();
            })
            .then(data => {
                // Clear interval and set progress to 100%
                clearInterval(progressInterval);
                progressBar.style.width = '100%';
                progressText.textContent = 'Import complete!';
                
                // Hide modal after a short delay
                setTimeout(() => {
                    processingModal.hide();
                    
                    if (data.success) {
                        // Clear the file input and display
                        clearFileSelection();
                        
                        showAlert('success', data.message || 'Import completed successfully');
                        displayResults(data.results);
                    } else {
                        showAlert('danger', data.message || 'Import failed');
                    }
                }, 500);
            })
            .catch(error => {
                clearInterval(progressInterval);
                processingModal.hide();
                clearFileSelection(); // Also clear on error
                showAlert('danger', 'Import failed: ' + error.message);
                console.error('Error:', error);
            });
        });

        function displayResults(results) {
            if (!results) return;
            
            const resultsCard = document.getElementById('resultsCard');
            const resultsTableBody = document.getElementById('resultsTableBody');
            const successCount = document.getElementById('successCount');
            const errorCount = document.getElementById('errorCount');
            const skipCount = document.getElementById('skipCount');
            
            // Clear previous results
            resultsTableBody.innerHTML = '';
            
            // Count statuses
            let success = 0, error = 0, skipped = 0;
            
            // Add rows to table
            results.forEach((result, index) => {
                const row = document.createElement('tr');
                
                // Count by status
                if (result.status === 'success') success++;
                else if (result.status === 'error') error++;
                else if (result.status === 'skipped') skipped++;
                
                // Set row class based on status
                if (result.status === 'error') {
                    row.className = 'table-danger';
                } else if (result.status === 'skipped') {
                    row.className = 'table-warning';
                } else if (result.status === 'success') {
                    row.className = 'table-success';
                }
                
                row.innerHTML = `
                    <td>${index + 1}</td>
                    <td>${result.part_id || '-'}</td>
                    <td>${result.part_name || '-'}</td>
                    <td>
                        <span class="badge ${result.status === 'success' ? 'bg-success' : 
                                            result.status === 'error' ? 'bg-danger' : 
                                            'bg-warning text-dark'}">
                            ${result.status.charAt(0).toUpperCase() + result.status.slice(1)}
                        </span>
                    </td>
                    <td>${result.message}</td>
                `;
                
                resultsTableBody.appendChild(row);
            });
            
            // Update counters
            successCount.textContent = `${success} Successful`;
            errorCount.textContent = `${error} Failed`;
            skipCount.textContent = `${skipped} Skipped`;
            
            // Show results card
            resultsCard.classList.remove('d-none');
        }
    });
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</body>
</html>