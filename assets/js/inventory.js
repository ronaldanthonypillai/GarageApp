// Global variables and initialization
const API_ENDPOINTS = {
    READ: 'api/read_inventory.php',
    UPDATE: 'api/update_inventory.php',
    DELETE: 'api/delete_inventory.php',
    ADJUST: 'api/adjust_inventory.php'
};

let deletePartId = null;
const deleteModal = new bootstrap.Modal(document.getElementById('deleteConfirmModal'));
let currentInventoryId = null;

// Initialize all components when the DOM is ready
document.addEventListener('DOMContentLoaded', function() {
    initializeDataTable();
    initializeTooltips();
    initializeFilters();
    setupEventListeners();
    setupFormValidation();
});

// Initialize DataTable with responsive features
function initializeDataTable() {
    const table = $('.inventory-table').DataTable({
        responsive: true,
        pageLength: 10,
        language: {
            search: "_INPUT_",
            searchPlaceholder: "Search...",
            lengthMenu: "_MENU_ records per page",
            info: "Showing _START_ to _END_ of _TOTAL_ records",
            infoEmpty: "Showing 0 to 0 of 0 records",
            infoFiltered: "(filtered from _MAX_ total records)"
        },
        dom: '<"row"<"col-sm-12 col-md-6"l><"col-sm-12 col-md-6"f>>' +
             '<"row"<"col-sm-12"tr>>' +
             '<"row"<"col-sm-12 col-md-5"i><"col-sm-12 col-md-7"p>>'
    });

    // Quick search functionality
    $('#quickSearch').on('keyup', function() {
        table.search(this.value).draw();
    });
}

// Initialize tooltips
function initializeTooltips() {
    const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    tooltipTriggerList.map(function(tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl);
    });
}

// Initialize filters
function initializeFilters() {
    // Initialize select2 for category filter
    $('#categoryFilter').select2({
        placeholder: 'Filter by category',
        allowClear: true,
        width: '100%'
    });

    // Initialize select2 for manufacturer filter
    $('#manufacturerFilter').select2({
        placeholder: 'Filter by manufacturer',
        allowClear: true,
        width: '100%'
    });

    // Initialize select2 for status filter
    $('#statusFilter').select2({
        placeholder: 'Filter by status',
        allowClear: true,
        width: '100%'
    });

    // Remember filter collapse state
    const filterCollapse = document.getElementById('filterCollapse');
    if (filterCollapse) {
        const filterState = localStorage.getItem('filterCollapse');
        if (filterState === 'show') {
            filterCollapse.classList.add('show');
        }
        
        filterCollapse.addEventListener('shown.bs.collapse', () => {
            localStorage.setItem('filterCollapse', 'show');
        });
        
        filterCollapse.addEventListener('hidden.bs.collapse', () => {
            localStorage.setItem('filterCollapse', 'hide');
        });
    }
}

// Setup event listeners
function setupEventListeners() {
    // Add form validation listeners
    const forms = document.querySelectorAll('form');
    forms.forEach(form => {
        form.addEventListener('submit', function(e) {
            if (!validateForm(this)) {
                e.preventDefault();
                showToast('Error', 'Please fill in all required fields', 'error');
            }
        });
    });

    // Initialize drag and drop for pictures
    setupDragAndDrop();
}

// Form validation
function validateForm(form) {
    let isValid = true;
    const requiredFields = form.querySelectorAll('[required]');
    
    requiredFields.forEach(field => {
        // Skip validation for lot_number field as it's auto-generated
        if (field.name === 'lot_number') return;
        
        if (!field.value.trim()) {
            field.classList.add('is-invalid');
            isValid = false;
        } else {
            field.classList.remove('is-invalid');
        }
    });
    
    return isValid;
}

// LoadingManager utility
const LoadingManager = {
    show: function(element) {
        if (!element) return;
        
        // Save original content
        element.dataset.originalContent = element.innerHTML;
        
        // Set disabled attribute
        element.disabled = true;
        
        // Set loading state
        element.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Loading...';
    },
    
    hide: function(element) {
        if (!element) return;
        
        // Restore original content
        if (element.dataset.originalContent) {
            element.innerHTML = element.dataset.originalContent;
            delete element.dataset.originalContent;
        }
        
        // Remove disabled attribute
        element.disabled = false;
    }
};

// Part management functions
function confirmDelete(partId, partName) {
    showConfirmDialog({
        title: 'Delete Part',
        message: `Are you sure you want to delete ${partName}?`,
        confirmText: 'Delete',
        confirmButtonClass: 'btn-danger',
        size: 'md'
    }).then(confirmed => {
        if (confirmed) {
            deletePart(partId);
        }
    });
}

function deletePart(partId) {
    LoadingManager.show(document.querySelector('#deleteConfirmModal .btn-danger'));
    
    fetch(`${API_ENDPOINTS.DELETE}?id=${partId}`, {
        method: 'DELETE'
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showToast('Success', 'Part deleted successfully');
            window.location.reload();
        } else {
            showToast('Error', data.message || 'Error deleting part', 'error');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        showToast('Error', 'Error deleting part', 'error');
    })
    .finally(() => {
        LoadingManager.hide(document.querySelector('#deleteConfirmModal .btn-danger'));
        deleteModal.hide();
    });
}

// Show confirmation dialog
function showConfirmDialog(options) {
    return new Promise((resolve) => {
        const defaults = {
            title: 'Confirm',
            message: 'Are you sure?',
            confirmText: 'Confirm',
            cancelText: 'Cancel',
            confirmButtonClass: 'btn-primary',
            size: 'sm'
        };
        
        const settings = { ...defaults, ...options };
        
        const modalHtml = `
            <div class="modal fade" id="confirmDialog" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-${settings.size}">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title">${settings.title}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <p>${settings.message}</p>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">${settings.cancelText}</button>
                            <button type="button" class="btn ${settings.confirmButtonClass}" id="confirmBtn">${settings.confirmText}</button>
                        </div>
                    </div>
                </div>
            </div>
        `;
        
        // Remove existing dialog if any
        const existingDialog = document.getElementById('confirmDialog');
        if (existingDialog) {
            existingDialog.remove();
        }
        
        // Append new dialog
        document.body.insertAdjacentHTML('beforeend', modalHtml);
        
        const confirmDialog = document.getElementById('confirmDialog');
        const modal = new bootstrap.Modal(confirmDialog);
        const confirmBtn = document.getElementById('confirmBtn');
        
        confirmBtn.addEventListener('click', function() {
            modal.hide();
            resolve(true);
        });
        
        confirmDialog.addEventListener('hidden.bs.modal', function() {
            resolve(false);
            confirmDialog.remove();
        });
        
        modal.show();
    });
}

function showToast(title, message, type = 'info') {
    Swal.fire({
        toast: true,
        position: 'top-end',
        showConfirmButton: false,
        timer: 3000,
        timerProgressBar: true,
        title: message,
        icon: type === 'info' ? 'info' : type === 'error' ? 'error' : 'success'
    });
}

// Setup drag and drop for pictures
function setupDragAndDrop() {
    const pictureInput = document.querySelector('input[name="picture"]');
    if (!pictureInput) return;

    const pictureDropZone = pictureInput.parentElement;

    ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
        pictureDropZone.addEventListener(eventName, preventDefaults, false);
    });

    function preventDefaults(e) {
        e.preventDefault();
        e.stopPropagation();
    }

    ['dragenter', 'dragover'].forEach(eventName => {
        pictureDropZone.addEventListener(eventName, highlight, false);
    });

    ['dragleave', 'drop'].forEach(eventName => {
        pictureDropZone.addEventListener(eventName, unhighlight, false);
    });

    function highlight(e) {
        pictureDropZone.classList.add('highlight');
    }

    function unhighlight(e) {
        pictureDropZone.classList.remove('highlight');
    }

    pictureDropZone.addEventListener('drop', handleDrop, false);

    function handleDrop(e) {
        const dt = e.dataTransfer;
        const files = dt.files;
        pictureInput.files = files;
    }
}

// Stock adjustment functions
function adjustStockItem(inventoryId, quantity, adjustmentType, notes) {
    const formData = new FormData();
    formData.append('inventory_id', inventoryId);
    formData.append('quantity', quantity);
    formData.append('adjustment_type', adjustmentType);
    formData.append('notes', notes);
    formData.append('csrf_token', document.querySelector('meta[name="csrf-token"]')?.content || '');
    
    return fetch(API_ENDPOINTS.ADJUST, {
        method: 'POST',
        body: formData
    })
    .then(response => {
        if (!response.ok) {
            throw new Error('Network response was not ok');
        }
        return response.json();
    });
}

function viewPart(id) {
    window.location.href = `inventory_detail.php?id=${id}`;
}

function editPart(id) {
    const modal = new bootstrap.Modal(document.getElementById('addPartModal'));
    const form = document.getElementById('partForm');
    
    // Show loading state
    LoadingManager.show(form);
    
    // Load part data and show edit modal
    fetch(`api/get_inventory.php?id=${id}`, {
        headers: {
            'Accept': 'application/json'
        }
    })
    .then(response => {
        if (!response.ok) {
            throw new Error('Failed to load part details');
        }
        return response.json();
    })
    .then(data => {
        if (data.success) {
            const part = data.data;
            // Populate form fields
            Object.keys(part).forEach(key => {
                const field = form.querySelector(`[name="${key}"]`);
                if (field) {
                    field.value = part[key];
                }
            });
            
            // Show modal
            modal.show();
            showToast('Success', 'Part details loaded successfully');
        } else {
            throw new Error(data.message || 'Failed to load part details');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        showToast('Error', error.message, 'error');
    })
    .finally(() => {
        LoadingManager.hide(form);
    });
}

function generateQRCode() {
    const partNumber = document.querySelector('input[name="part_name_number"]').value;
    if (!partNumber) {
        showToast('Error', 'Please enter a Part Name/Number first', 'error');
        return;
    }

    // Generate QR code
    const qrCode = `INV-${partNumber}-${Date.now()}`;
    document.querySelector('input[name="qr_code"]').value = qrCode;
    showToast('Success', 'QR Code generated successfully');
}

// Load inventory item details
function loadInventoryItem(id) {
    fetch(`${API_ENDPOINTS.READ}?id=${id}`)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                populateForm(data.data);
            } else {
                throw new Error(data.message || 'Error loading inventory item');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            showToast('Error', error.message, 'error');
        });
}

// Save inventory item
function saveInventory() {
    const form = document.getElementById('inventoryForm');
    if (!validateForm(form)) {
        showToast('Error', 'Please fill in all required fields', 'error');
        return;
    }
    
    const formData = new FormData(form);
    
    // No need to validate lot_number field anymore
    
    fetch(API_ENDPOINTS.UPDATE, {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showToast('Success', 'Inventory item saved successfully');
            window.location.href = 'inventory_view.php?id=' + data.inventory_id;
        } else {
            showToast('Error', data.message || 'Error saving inventory item', 'error');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        showToast('Error', 'Error saving inventory item', 'error');
    });
}

// Populate form with inventory data
function populateForm(data) {
    for (const [key, value] of Object.entries(data)) {
        const element = document.getElementById(key);
        if (element) {
            if (element.type === 'file') {
                // Handle file preview
                if (value) {
                    document.getElementById('picturePreview').innerHTML = 
                        `<img src="${value}" class="img-thumbnail" style="max-height: 100px">`;
                }
            } else {
                element.value = value || '';
            }
        }
    }

    // Calculate margin if both unit cost and sale price are present
    if (data.unit_cost && data.sale_price) {
        const margin = ((data.sale_price - data.unit_cost) / data.sale_price * 100).toFixed(2);
        document.getElementById('margin').value = margin;
    }
}

// Delete inventory item
function deleteInventory(id, name) {
    if (confirm(`Are you sure you want to delete the inventory item: ${name}?`)) {
        fetch(`${API_ENDPOINTS.DELETE}?id=${id}`, {
            method: 'DELETE'
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                showToast('Success', 'Inventory item deleted successfully', 'success');
                window.location.reload();
            } else {
                showToast('Error', data.message || 'Error deleting inventory item', 'error');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            showToast('Error', 'Failed to delete inventory item', 'error');
        });
    }
}

// Clear form when modal is hidden
document.addEventListener('DOMContentLoaded', function() {
    const inventoryModal = document.getElementById('inventoryModal');
    if (inventoryModal) {
        inventoryModal.addEventListener('hidden.bs.modal', function () {
            document.getElementById('inventoryForm').reset();
            document.getElementById('inventory_id').value = '';
            document.getElementById('picturePreview').innerHTML = '';
            document.getElementById('inventoryForm').classList.remove('was-validated');
        });
    }
}); 