// Initialize all tooltips and tab functionality
document.addEventListener('DOMContentLoaded', function() {
    var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'))
    var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl)
    });
    
    // Initialize tab functionality
    initializeTabs();
});

// Tab functionality
function initializeTabs() {
    const tabButtons = document.querySelectorAll('#workOrderTabs .nav-link');
    const tabPanes = document.querySelectorAll('.tab-pane');
    
    // Add click event listeners to all tab buttons
    tabButtons.forEach(button => {
        button.addEventListener('click', function(e) {
            e.preventDefault();
            
            // Remove active class from all tabs and panes
            tabButtons.forEach(btn => {
                btn.classList.remove('active');
                btn.setAttribute('aria-selected', 'false');
            });
            
            tabPanes.forEach(pane => {
                pane.classList.remove('show', 'active');
            });
            
            // Add active class to clicked tab
            this.classList.add('active');
            this.setAttribute('aria-selected', 'true');
            
            // Show corresponding tab pane
            const targetId = this.getAttribute('data-bs-target');
            const targetPane = document.querySelector(targetId);
            if (targetPane) {
                targetPane.classList.add('show', 'active');
            }
            
            // Update URL hash without page reload
            const tabName = targetId.replace('#', '');
            window.history.replaceState(null, null, `#${tabName}`);
        });
    });
    
    // Handle browser back/forward buttons
    window.addEventListener('popstate', function() {
        const hash = window.location.hash.replace('#', '');
        if (hash) {
            const targetTab = document.querySelector(`[data-bs-target="#${hash}"]`);
            if (targetTab) {
                targetTab.click();
            }
        }
    });
    
    // Set initial tab from URL hash if present
    const initialHash = window.location.hash.replace('#', '');
    if (initialHash) {
        const targetTab = document.querySelector(`[data-bs-target="#${initialHash}"]`);
        if (targetTab) {
            targetTab.click();
        }
    }
}

// Custom confirmation modal functions
function showConfirmModal(title, message, onConfirm, onCancel = null) {
    const modalHtml = `
        <div class="modal fade" id="confirmModal" tabindex="-1" aria-labelledby="confirmModalLabel" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="confirmModalLabel">
                            <i class="bi bi-question-circle me-2"></i>${title}
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p>${message}</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="button" class="btn btn-primary" id="confirmBtn">Confirm</button>
                    </div>
                </div>
            </div>
        </div>
    `;
    
    // Remove existing modal if any
    const existingModal = document.getElementById('confirmModal');
    if (existingModal) {
        existingModal.remove();
    }
    
    // Add modal to body
    document.body.insertAdjacentHTML('beforeend', modalHtml);
    
    // Show modal
    const modal = new bootstrap.Modal(document.getElementById('confirmModal'));
    modal.show();
    
    // Handle confirm button click
    document.getElementById('confirmBtn').addEventListener('click', function() {
        modal.hide();
        if (onConfirm) onConfirm();
    });
    
    // Handle cancel
    if (onCancel) {
        document.getElementById('confirmModal').addEventListener('hidden.bs.modal', function() {
            onCancel();
        });
    }
}

function showRejectModal(title, message, onConfirm, onCancel = null) {
    const modalHtml = `
        <div class="modal fade" id="rejectModal" tabindex="-1" aria-labelledby="rejectModalLabel" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="rejectModalLabel">
                            <i class="bi bi-x-circle me-2"></i>${title}
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p>${message}</p>
                        <div class="mb-3">
                            <label for="rejectionReason" class="form-label">Rejection Reason <span class="text-danger">*</span></label>
                            <textarea class="form-control" id="rejectionReason" rows="3" placeholder="Please provide a reason for rejection..." required></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="button" class="btn btn-danger" id="rejectBtn">Reject</button>
                    </div>
                </div>
            </div>
        </div>
    `;
    
    // Remove existing modal if any
    const existingModal = document.getElementById('rejectModal');
    if (existingModal) {
        existingModal.remove();
    }
    
    // Add modal to body
    document.body.insertAdjacentHTML('beforeend', modalHtml);
    
    // Show modal
    const modal = new bootstrap.Modal(document.getElementById('rejectModal'));
    modal.show();
    
    // Handle reject button click
    document.getElementById('rejectBtn').addEventListener('click', function() {
        const reason = document.getElementById('rejectionReason').value.trim();
        if (!reason) {
            showToast('Please provide a rejection reason.', 'warning');
            return;
        }
        modal.hide();
        if (onConfirm) onConfirm(reason);
    });
    
    // Handle cancel
    if (onCancel) {
        document.getElementById('rejectModal').addEventListener('hidden.bs.modal', function() {
            onCancel();
        });
    }
}

// Custom toast notification function
function showToast(message, type = 'success') {
    const toastHtml = `
        <div class="toast-container position-fixed top-0 end-0 p-3" style="z-index: 9999;">
            <div class="toast align-items-center text-white bg-${type} border-0" role="alert" aria-live="assertive" aria-atomic="true">
                <div class="d-flex">
                    <div class="toast-body">
                        <i class="bi bi-${type === 'success' ? 'check-circle' : type === 'warning' ? 'exclamation-triangle' : 'x-circle'} me-2"></i>
                        ${message}
                    </div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
                </div>
            </div>
        </div>
    `;
    
    // Remove existing toast container if any
    const existingToast = document.querySelector('.toast-container');
    if (existingToast) {
        existingToast.remove();
    }
    
    // Add toast to body
    document.body.insertAdjacentHTML('beforeend', toastHtml);
    
    // Show toast
    const toastEl = document.querySelector('.toast');
    const toast = new bootstrap.Toast(toastEl, {
        autohide: true,
        delay: 3000
    });
    toast.show();
    
    // Remove toast element after it's hidden
    toastEl.addEventListener('hidden.bs.toast', function() {
        const container = document.querySelector('.toast-container');
        if (container) {
            container.remove();
        }
    });
}

// Perform Repair Functions
function startWork(assignmentId) {
    showConfirmModal(
        'Start Work Assignment',
        'Are you sure you want to start this work assignment?',
        function() {
            fetch('api/start_work.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    assignment_id: assignmentId
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Refresh the page to show updated status
                    location.reload();
                } else {
                    showToast('Error: ' + (data.error || 'Failed to start work'), 'danger');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showToast('Error starting work. Please try again.', 'danger');
            });
        }
    );
}

function showWorkModal(assignmentId, repairName, workOrderNumber) {
    // Create modal HTML
    const modalHtml = `
        <div class="modal fade" id="workModal" tabindex="-1" aria-labelledby="workModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="workModalLabel">
                            <i class="bi bi-tools me-2"></i>Work Actions - ${repairName}
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-md-6">
                                <h6>Work Order: ${workOrderNumber}</h6>
                                <p class="text-muted">Repair: ${repairName}</p>
                            </div>
                            <div class="col-md-6 text-end">
                                <button type="button" class="btn btn-success" onclick="completeWork(${assignmentId})">
                                    <i class="bi bi-check-circle me-2"></i>Complete Work
                                </button>
                            </div>
                        </div>
                        <hr>
                        <div class="mb-3">
                            <label for="workNotes" class="form-label">Work Notes</label>
                            <textarea class="form-control" id="workNotes" rows="4" placeholder="Add any notes about the work performed..."></textarea>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <label for="actualHours" class="form-label">Actual Hours</label>
                                <input type="number" class="form-control" id="actualHours" step="0.5" min="0" placeholder="Enter actual hours">
                            </div>
                            <div class="col-md-6">
                                <label for="partsUsed" class="form-label">Parts Used</label>
                                <input type="text" class="form-control" id="partsUsed" placeholder="List parts used (optional)">
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        <button type="button" class="btn btn-primary" onclick="updateWorkProgress(${assignmentId})">
                            <i class="bi bi-save me-2"></i>Update Progress
                        </button>
                    </div>
                </div>
            </div>
        </div>
    `;
    
    // Remove existing modal if any
    const existingModal = document.getElementById('workModal');
    if (existingModal) {
        existingModal.remove();
    }
    
    // Add modal to body
    document.body.insertAdjacentHTML('beforeend', modalHtml);
    
    // Show modal
    const modal = new bootstrap.Modal(document.getElementById('workModal'));
    modal.show();
}

function updateWorkProgress(assignmentId) {
    const notes = document.getElementById('workNotes').value;
    const actualHours = document.getElementById('actualHours').value;
    const partsUsed = document.getElementById('partsUsed').value;
    
    fetch('api/update_work_progress.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
        },
        body: JSON.stringify({
            assignment_id: assignmentId,
            notes: notes,
            actual_hours: actualHours,
            parts_used: partsUsed
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            // Close modal
            const modal = bootstrap.Modal.getInstance(document.getElementById('workModal'));
            modal.hide();
            // Refresh the page
            location.reload();
        } else {
            showToast('Error: ' + (data.error || 'Failed to update progress'), 'danger');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        showToast('Error updating progress. Please try again.', 'danger');
    });
}

function completeWork(assignmentId) {
    if (confirm('Are you sure you want to mark this work as completed?')) {
        fetch('api/complete_work.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                assignment_id: assignmentId
            })
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Close modal
                const modal = bootstrap.Modal.getInstance(document.getElementById('workModal'));
                modal.hide();
                // Refresh the page
                location.reload();
            } else {
                showToast('Error: ' + (data.error || 'Failed to complete work'), 'danger');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            showToast('Error completing work. Please try again.', 'danger');
        });
    }
}

function refreshRepairData() {
    // Refresh the current page to get updated data
    location.reload();
}

// Work Order Approval Functions
function approveWorkOrder() {
    showConfirmModal(
        'Approve Work Order',
        'Are you sure you want to approve this work order? This will update the status to "Approved".',
        function() {
            const workOrderId = new URLSearchParams(window.location.search).get('id');
            
            fetch('api/approve_work_order.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    work_order_id: workOrderId
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast('Work order approved successfully!', 'success');
                    // Add a small delay before reloading so the toast can be seen
                    setTimeout(() => {
                        location.reload();
                    }, 1500);
                } else {
                    showToast('Error: ' + (data.error || 'Failed to approve work order'), 'danger');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showToast('Error approving work order. Please try again.', 'danger');
            });
        }
    );
}

function rejectWorkOrder() {
    showRejectModal(
        'Reject Work Order',
        'Please provide a reason for rejecting this work order:',
        function(reason) {
            const workOrderId = new URLSearchParams(window.location.search).get('id');
            
            fetch('api/reject_work_order.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    work_order_id: workOrderId,
                    rejection_reason: reason
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast('Work order rejected successfully!', 'success');
                    // Add a small delay before reloading so the toast can be seen
                    setTimeout(() => {
                        location.reload();
                    }, 1500);
                } else {
                    showToast('Error: ' + (data.error || 'Failed to reject work order'), 'danger');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showToast('Error rejecting work order. Please try again.', 'danger');
            });
        }
    );
}

// Defect Approval Functions
function approveDefect(defectId) {
    showConfirmModal(
        'Approve Defect',
        'Are you sure you want to approve this defect?',
        function() {
            console.log('Approving defect ID:', defectId);
            
            // Get CSRF token from the page
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || 
                             document.querySelector('input[name="csrf_token"]')?.value;
            
            fetch('api/approve_defect.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    defect_id: defectId,
                    csrf_token: csrfToken
                })
            })
            .then(response => {
                console.log('Response status:', response.status);
                return response.json();
            })
            .then(data => {
                console.log('Response data:', data);
                if (data.success) {
                    showToast('Defect approved successfully!', 'success');
                    // Add a small delay before reloading so the toast can be seen
                    setTimeout(() => {
                        location.reload();
                    }, 1500);
                } else {
                    showToast('Error: ' + (data.error || 'Failed to approve defect'), 'danger');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showToast('Error approving defect. Please try again.', 'danger');
            });
        }
    );
}

function rejectDefect(defectId) {
    showRejectModal(
        'Reject Defect',
        'Please provide a reason for rejecting this defect:',
        function(reason) {
            // Get CSRF token from the page
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || 
                             document.querySelector('input[name="csrf_token"]')?.value;
            
            fetch('api/reject_defect.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    defect_id: defectId,
                    rejection_reason: reason,
                    csrf_token: csrfToken
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast('Defect rejected and returned to Open status for rework.', 'success');
                    // Add a small delay before reloading so the toast can be seen
                    setTimeout(() => {
                        location.reload();
                    }, 1500);
                } else {
                    showToast('Error: ' + (data.error || 'Failed to reject defect'), 'danger');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showToast('Error rejecting defect. Please try again.', 'danger');
            });
        }
    );
}

