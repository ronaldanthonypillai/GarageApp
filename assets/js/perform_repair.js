let currentAssignmentId = null;

// Global variable to store requested parts
let requestedParts = [];

// Section collapse/expand functionality
document.addEventListener('DOMContentLoaded', function() {
    // Handle section header clicks
    const sectionHeaders = document.querySelectorAll('.section-header');
    sectionHeaders.forEach(header => {
        header.addEventListener('click', function() {
            const targetId = this.getAttribute('data-bs-target');
            const targetElement = document.querySelector(targetId);
            const toggleIcon = this.querySelector('.section-toggle');
            
            if (targetElement) {
                const isExpanded = targetElement.classList.contains('show');
                
                // Toggle the section
                if (isExpanded) {
                    targetElement.classList.remove('show');
                    this.setAttribute('aria-expanded', 'false');
                    if (toggleIcon) {
                        toggleIcon.style.transform = 'rotate(-90deg)';
                    }
                } else {
                    targetElement.classList.add('show');
                    this.setAttribute('aria-expanded', 'true');
                    if (toggleIcon) {
                        toggleIcon.style.transform = 'rotate(0deg)';
                    }
                }
            }
        });
    });
    
    // Initialize all sections as expanded by default
    const allSections = document.querySelectorAll('.collapse');
    allSections.forEach(section => {
        section.classList.add('show');
    });
});

// Helper function to return to Work Actions modal
function returnToWorkActionsModal() {
    setTimeout(() => {
        const workActionsModal = new bootstrap.Modal(document.getElementById('workActionsModal'));
        workActionsModal.show();
    }, 300);
}

// Helper function to update table row data without full page reload
function updateTableRowProgress(assignmentId) {
    // Find the table row for this assignment and update any progress indicators
    const rows = document.querySelectorAll('#repairsTable tbody tr, #assignmentsTable tbody tr');
    rows.forEach(row => {
        const actionButtons = row.querySelector('.btn-group');
        if (actionButtons) {
            const toolsButton = actionButtons.querySelector('[onclick*="' + assignmentId + '"]');
            if (toolsButton) {
                // Update the last updated time
                const lastUpdatedCell = row.cells[row.cells.length - 2]; // Second to last cell
                if (lastUpdatedCell) {
                    const now = new Date();
                    lastUpdatedCell.innerHTML = `
                        <div>${now.toLocaleTimeString('en-US', {hour: 'numeric', minute: '2-digit', hour12: true})}</div>
                        <div class="small text-muted">${now.toLocaleDateString('en-US', {month: 'short', day: 'numeric', year: 'numeric'})}</div>
                    `;
                }
            }
        }
    });
}

function startWork(assignmentId) {
    Swal.fire({
        title: 'Start Work?',
        text: 'Start work on this repair item?',
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#28a745',
        cancelButtonColor: '#6c757d',
        confirmButtonText: 'Yes, Start Work',
        cancelButtonText: 'Cancel'
    }).then((result) => {
        if (result.isConfirmed) {
            makeApiCall('start_work', { assignment_id: assignmentId });
        }
    });
}

function endWork(assignmentId) {
    currentAssignmentId = assignmentId;
    const modal = new bootstrap.Modal(document.getElementById('endWorkModal'));
    document.getElementById('endWorkAssignmentId').value = assignmentId;
    modal.show();
}

function pauseWork(assignmentId) {
    // Set the assignment ID in the form
    document.getElementById('pauseAssignmentId').value = assignmentId;
    
    // Clear any previous notes
    document.getElementById('pauseNotes').value = '';
    
    // Hide the work actions modal and show pause modal
    bootstrap.Modal.getInstance(document.getElementById('workActionsModal')).hide();
    const modal = new bootstrap.Modal(document.getElementById('pauseWorkModal'));
    modal.show();
}

function resumeWork(assignmentId) {
    Swal.fire({
        title: 'Resume Work?',
        text: 'Resume work on this repair item?',
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#28a745',
        cancelButtonColor: '#6c757d',
        confirmButtonText: 'Yes, Resume Work',
        cancelButtonText: 'Cancel'
    }).then((result) => {
        if (result.isConfirmed) {
            makeApiCall('resume_work', { assignment_id: assignmentId });
        }
    });
}

function submitPauseWork() {
    const assignmentId = document.getElementById('pauseAssignmentId').value;
    const pauseNotes = document.getElementById('pauseNotes').value;
    
    if (!assignmentId) {
        Swal.fire('Error', 'Assignment ID is missing', 'error');
        return;
    }
    
    // Close the pause modal
    bootstrap.Modal.getInstance(document.getElementById('pauseWorkModal')).hide();
    
    // Make the API call
    makeApiCall('pause_work', { 
        assignment_id: assignmentId,
        pause_notes: pauseNotes
    });
}

function showWorkModal(assignmentId, repairName, workOrderNumber, currentStatus = 'Scheduled') {
    currentAssignmentId = assignmentId;
    document.getElementById('repairInfo').textContent = repairName;
    document.getElementById('workOrderInfo').textContent = workOrderNumber;
    
    // Show/hide pause and resume buttons based on current status
    const pauseBtn = document.getElementById('pauseWorkBtn');
    const resumeBtn = document.getElementById('resumeWorkBtn');
    
    if (pauseBtn && resumeBtn) {
        // Hide both buttons initially
        pauseBtn.style.display = 'none';
        resumeBtn.style.display = 'none';
        
        // Show appropriate button based on status
        if (currentStatus === 'In Progress') {
            pauseBtn.style.display = 'block';
        } else if (currentStatus === 'Paused') {
            resumeBtn.style.display = 'block';
        }
    }
    
    const modal = new bootstrap.Modal(document.getElementById('workActionsModal'));
    modal.show();
}

function showWorkHistoryModal(assignmentId, repairName) {
    document.getElementById('workHistoryContent').innerHTML = '<div class="text-center"><div class="spinner-border" role="status"><span class="visually-hidden">Loading...</span></div></div>';
    
    fetch(`api/get_work_history_perform_repair.php?assignment_id=${assignmentId}`)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                let historyHtml = `<h6>${repairName} - Work History</h6>`;
                if (data.notes && data.notes.trim()) {
                    historyHtml += `<div class="border p-3 rounded"><pre class="mb-0">${data.notes}</pre></div>`;
                } else {
                    historyHtml += '<p class="text-muted">No work history available.</p>';
                }
                document.getElementById('workHistoryContent').innerHTML = historyHtml;
            } else {
                document.getElementById('workHistoryContent').innerHTML = '<div class="alert alert-danger">Error loading work history.</div>';
            }
        })
        .catch(error => {
            console.error('Error:', error);
            document.getElementById('workHistoryContent').innerHTML = '<div class="alert alert-danger">Error loading work history.</div>';
        });
    
    const modal = new bootstrap.Modal(document.getElementById('workHistoryModal'));
    modal.show();
}

function addRepairPerformed() {
    document.getElementById('repairAssignmentId').value = currentAssignmentId;
    bootstrap.Modal.getInstance(document.getElementById('workActionsModal')).hide();
    const modal = new bootstrap.Modal(document.getElementById('repairPerformedModal'));
    modal.show();
}

function addPartsUsed() {
    document.getElementById('partsAssignmentId').value = currentAssignmentId;
    bootstrap.Modal.getInstance(document.getElementById('workActionsModal')).hide();
    
    // Clear the requested parts array
    requestedParts = [];
    
    loadRequiredParts(currentAssignmentId);
    loadAdditionalParts(currentAssignmentId);
    
    // Clear any previous search results and selections
    document.getElementById('partsList').innerHTML = '';
    document.getElementById('selectedPartName').value = '';
    document.getElementById('selectedInventoryId').value = '';
    document.getElementById('partQuantity').value = '';
    document.getElementById('partSearch').value = '';
    
    // Show the modal
    const modal = new bootstrap.Modal(document.getElementById('partsUsedModal'));
    modal.show();
    
    // Focus on the search field after modal is shown
    document.getElementById('partsUsedModal').addEventListener('shown.bs.modal', function() {
        document.getElementById('partSearch').focus();
    }, { once: true });
}

function loadRequiredParts(assignmentId) {
    fetch(`api/get_required_parts.php?assignment_id=${assignmentId}`)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                let html = '';
                if (data.parts.length > 0) {
                    html = '<div class="table-responsive"><table class="table table-sm">';
                    html += '<thead><tr><th>Part</th><th>Required Qty</th><th>Used Qty</th><th>Stock</th><th>Action</th></tr></thead><tbody>';
                    data.parts.forEach(part => {
                        const isComplete = part.used_quantity >= part.required_quantity;
                        const isRejected = part.part_status === 'Not Required';
                        const isAccepted = part.part_status === 'Accepted' || isComplete;
                        
                        let statusBadge = '';
                        if (isRejected) {
                            statusBadge = '<span class="badge bg-danger">Not Required</span>';
                        } else if (isAccepted) {
                            statusBadge = '<span class="badge bg-success">Accepted</span>';
                        } else {
                            statusBadge = '<span class="badge bg-secondary">Pending Approval</span>';
                        }
                        
                        html += `<tr>
                            <td>${part.part_name_number}</td>
                            <td>${part.required_quantity}</td>
                            <td>${part.used_quantity || 0}</td>
                            <td>${part.current_stock}</td>
                            <td>
                                ${isAccepted ? 
                                    '<span class="badge bg-success">Accepted</span>' :
                                    isRejected ?
                                        '<span class="badge bg-danger">Not Required</span>' :
                                    `<div class="btn-group btn-group-sm">
                                        <button type="button" class="btn btn-sm btn-primary" onclick="useRequiredPart(${part.inventory_id}, ${part.required_quantity}, '${part.part_name_number}')">Accept</button>
                                            <button type="button" class="btn btn-sm btn-outline-danger" onclick="markAsNotRequired(${part.inventory_id}, '${part.part_name_number}')">Not Required</button>
                                    </div>`
                                }
                            </td>
                        </tr>`;
                    });
                    html += '</tbody></table></div>';
                } else {
                    html = '<div class="alert alert-info">No required parts for this repair item.</div>';
                }
                document.getElementById('requiredPartsList').innerHTML = html;
            } else {
                document.getElementById('requiredPartsList').innerHTML = '<div class="alert alert-danger">Error loading required parts.</div>';
            }
        })
        .catch(error => {
            console.error('Error:', error);
            document.getElementById('requiredPartsList').innerHTML = '<div class="alert alert-danger">Error loading required parts.</div>';
        });
}

function loadAdditionalParts(assignmentId) {
    fetch(`api/get_additional_parts.php?assignment_id=${assignmentId}`)
        .then(response => response.json())
        .then(data => {
            const requestedPartsList = document.getElementById('requestedPartsList');
            requestedPartsList.innerHTML = ''; // Clear existing list
            
            if (data.success && data.additional_parts.length > 0) {
                
                data.additional_parts.forEach(part => {
                    const row = document.createElement('tr');
                    const statusBadge = getAdditionalPartStatusBadge(part.status);
                    
                    row.innerHTML = `
                        <td>${part.part_name_number}</td>
                        <td>${part.quantity}</td>
                        <td>${part.current_stock}</td>
                        <td>${statusBadge}</td>
                    `;
                    
                    requestedPartsList.appendChild(row);
                });
            }
        })
        .catch(error => {
            console.error('Error loading additional parts:', error);
        });
}

function getAdditionalPartStatusBadge(status) {
    switch (status) {
        case 'Pending Approval':
            return '<span class="badge bg-warning text-dark">Pending</span>';
        case 'Approved':
            return '<span class="badge bg-success">Approved</span>';
        case 'Rejected':
            return '<span class="badge bg-danger">Rejected</span>';
        default:
            return '<span class="badge bg-secondary">Unknown</span>';
    }
}

function useRequiredPart(inventoryId, requiredQuantity, partName) {
    // Get current stock from the parts list
    const partsTable = document.getElementById('requiredPartsList');
    const rows = partsTable.querySelectorAll('tr');
    let currentStock = 0;
    
    for (let row of rows) {
        const cells = row.querySelectorAll('td');
        if (cells.length > 0 && cells[0].textContent.trim() === partName) {
            currentStock = parseInt(cells[3].textContent) || 0;
            break;
        }
    }
    
    // Check if sufficient stock is available and warn if not
    if (currentStock < requiredQuantity) {
        Swal.fire({
            title: 'Low Stock Warning',
            html: `
                <div class="text-start">
                    <p><strong>Part:</strong> ${partName}</p>
                    <p><strong>Required:</strong> ${requiredQuantity} | <strong>Available:</strong> ${currentStock}</p>
                    <p class="text-warning"><strong>⚠️ Insufficient stock available</strong></p>
                </div>
            `,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#28a745',
            cancelButtonColor: '#6c757d',
            confirmButtonText: 'Accept Anyway',
            cancelButtonText: 'Cancel',
            width: '400px'
        }).then((result) => {
            if (result.isConfirmed) {
                acceptPart(inventoryId, requiredQuantity, partName);
            }
        });
    } else {
        // Sufficient stock - accept directly
        acceptPart(inventoryId, requiredQuantity, partName);
    }
}

function acceptPart(inventoryId, requiredQuantity, partName) {
    const data = {
        assignment_id: currentAssignmentId,
        inventory_id: inventoryId,
        quantity: requiredQuantity
    };
    
    makeApiCall('add_parts_used', data, () => {
        loadRequiredParts(currentAssignmentId);
        Swal.fire({
            title: 'Part Accepted',
            text: `${partName} has been accepted for this repair.`,
            icon: 'success',
            timer: 1500,
            showConfirmButton: false
        });
    });
}

function markAsNotRequired(inventoryId, partName) {
    Swal.fire({
        title: 'Mark as Not Required?',
        text: `Are you sure ${partName} is not needed for this repair?`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#dc3545',
        cancelButtonColor: '#6c757d',
        confirmButtonText: 'Yes, Not Required',
        cancelButtonText: 'Cancel'
    }).then((result) => {
        if (result.isConfirmed) {
            const data = {
                assignment_id: currentAssignmentId,
                inventory_id: inventoryId
            };
            
            makeApiCall('reject_part', data, () => {
                loadRequiredParts(currentAssignmentId);
    Swal.fire({
                    title: 'Success!',
                    text: `${partName} marked as not required`,
                    icon: 'success',
                    timer: 1500,
                    showConfirmButton: false
                });
            });
        }
    });
}

function submitPartsUsed() {
    const inventoryId = document.getElementById('selectedInventoryId').value;
    const partName = document.getElementById('selectedPartName').value;
    const quantity = document.getElementById('partQuantity').value;
    
    if (!inventoryId || !partName) {
        Swal.fire({
            title: 'Missing Information',
            text: 'Please select a part first',
            icon: 'warning',
            confirmButtonColor: '#ffc107',
            confirmButtonText: 'OK'
        });
        return;
    }
    
    if (!quantity || quantity < 1) {
        Swal.fire({
            title: 'Missing Information',
            text: 'Please enter a valid quantity',
            icon: 'warning',
            confirmButtonColor: '#ffc107',
            confirmButtonText: 'OK'
        });
        return;
    }
    
    // Add to requested parts list
    const partInfo = partName.split(' - ')[0];
    const stockInfo = partName.match(/\(Stock: (\d+)\)/);
    const stock = stockInfo ? stockInfo[1] : 'N/A';
    
    // Add to the table
    const requestedPartsList = document.getElementById('requestedPartsList');
    const rowId = 'part-' + inventoryId;
    
    // Check if part already exists in the table
    const existingRow = document.getElementById(rowId);
    if (existingRow) {
        // Update quantity
        const currentQty = parseInt(existingRow.querySelector('.part-qty').textContent);
        existingRow.querySelector('.part-qty').textContent = currentQty + parseInt(quantity);
    } else {
        // Add new row
        const row = document.createElement('tr');
        row.id = rowId;
        row.innerHTML = `
            <td>${partInfo}</td>
            <td class="part-qty">${quantity}</td>
            <td>${stock}</td>
            <td>
                <span class="badge bg-warning text-dark">Pending</span>
            </td>
        `;
        requestedPartsList.appendChild(row);
        
        // Add to requested parts array
        requestedParts.push({
            inventory_id: inventoryId,
            part_name: partInfo,
            quantity: parseInt(quantity)
        });
    }
    
    // Clear selection
        document.getElementById('selectedPartName').value = '';
        document.getElementById('selectedInventoryId').value = '';
    document.getElementById('partQuantity').value = '';
        document.getElementById('partsList').innerHTML = '';
    document.getElementById('partSearch').value = '';
}

function removeRequestedPart(rowId) {
    const row = document.getElementById(rowId);
    if (row) {
        // Remove from DOM
        row.remove();
        
        // Remove from array
        const inventoryId = rowId.replace('part-', '');
        requestedParts = requestedParts.filter(part => part.inventory_id !== inventoryId);
    }
}

function finishPartsSelection() {
    if (requestedParts.length === 0) {
        bootstrap.Modal.getInstance(document.getElementById('partsUsedModal')).hide();
        returnToWorkActionsModal();
        return;
    }
    
    // Close the modal first to prevent duplicate submissions
    bootstrap.Modal.getInstance(document.getElementById('partsUsedModal')).hide();
    
    // Process all requested parts
    const processNextPart = (index) => {
        if (index >= requestedParts.length) {
            // All parts processed
            requestedParts = []; // Clear the array
            
            // Update the table row to show updated time
            updateTableRowProgress(currentAssignmentId);
            
            // Show success message
            Swal.fire({
                title: 'Success!',
                text: 'All parts have been submitted for manager approval',
                icon: 'success',
                timer: 1500,
                showConfirmButton: false,
                timerProgressBar: true
            }).then(() => {
                returnToWorkActionsModal();
            });
            
            return;
        }
        
        const part = requestedParts[index];
        const data = {
            assignment_id: currentAssignmentId,
            inventory_id: part.inventory_id,
            quantity: part.quantity,
            action: 'request_inventory_parts'
        };
        
        // Make API call for this part
        fetch('api/mechanic_perform_repair.php', {
            method: 'POST',
            body: new URLSearchParams(data)
        })
        .then(response => response.json())
        .then(() => {
            // Process next part
            processNextPart(index + 1);
        })
        .catch(error => {
            console.error('Error:', error);
            // Continue with next part despite error
            processNextPart(index + 1);
        });
    };
    
    // Start processing parts
    processNextPart(0);
}

function requestAdditionalParts() {
    document.getElementById('additionalAssignmentId').value = currentAssignmentId;
    bootstrap.Modal.getInstance(document.getElementById('workActionsModal')).hide();
    const modal = new bootstrap.Modal(document.getElementById('additionalPartsModal'));
    modal.show();
}

function requestAdditionalRepair() {
    document.getElementById('additionalRepairAssignmentId').value = currentAssignmentId;
    bootstrap.Modal.getInstance(document.getElementById('workActionsModal')).hide();
    const modal = new bootstrap.Modal(document.getElementById('additionalRepairModal'));
    modal.show();
}

function addSpecialNotes() {
    document.getElementById('specialAssignmentId').value = currentAssignmentId;
    bootstrap.Modal.getInstance(document.getElementById('workActionsModal')).hide();
    const modal = new bootstrap.Modal(document.getElementById('specialNotesModal'));
    modal.show();
}

function submitEndWork() {
    const assignmentId = document.getElementById('endWorkAssignmentId').value;
    
    makeApiCall('end_work', { assignment_id: assignmentId }, () => {
        // The makeApiCall function will handle the redirect to Completed tab
        // No need to manually hide modal since we're redirecting
    });
}

function submitRepairPerformed() {
    const form = document.getElementById('repairPerformedForm');
    const formData = new FormData(form);
    formData.append('action', 'add_repair_performed');
    
    makeApiCall('add_repair_performed', Object.fromEntries(formData), () => {
        // Close the repair performed modal
        bootstrap.Modal.getInstance(document.getElementById('repairPerformedModal')).hide();
        form.reset();
        
        // Update the table row to show updated time
        updateTableRowProgress(currentAssignmentId);
        
        // Show the Work Actions modal again (like other functions)
        returnToWorkActionsModal();
    });
}

function submitAdditionalPartsRequest() {
    const form = document.getElementById('additionalPartsForm');
    const formData = new FormData(form);
    formData.append('action', 'request_additional_parts');
    
    makeApiCall('request_additional_parts', Object.fromEntries(formData), () => {
        // Close the additional parts modal
        bootstrap.Modal.getInstance(document.getElementById('additionalPartsModal')).hide();
        form.reset();
        
        // Update the table row to show updated time
        updateTableRowProgress(currentAssignmentId);
        
        // Show the Work Actions modal again
        returnToWorkActionsModal();
    });
}

function submitAdditionalRepairRequest() {
    const form = document.getElementById('additionalRepairForm');
    const formData = new FormData(form);
    formData.append('action', 'add_additional_repair');
    
    if (!formData.get('repair_description').trim()) {
        Swal.fire({
            title: 'Missing Information',
            text: 'Please describe the additional repair item needed',
            icon: 'warning',
            confirmButtonColor: '#ffc107',
            confirmButtonText: 'OK'
        });
        return;
    }
    
    makeApiCall('add_additional_repair', Object.fromEntries(formData), () => {
        // Close the additional repair modal
        bootstrap.Modal.getInstance(document.getElementById('additionalRepairModal')).hide();
        form.reset();
        
        // Update the table row to show updated time
        updateTableRowProgress(currentAssignmentId);
        
        // Show the Work Actions modal again
        returnToWorkActionsModal();
    });
}

function submitSpecialNotes() {
    const form = document.getElementById('specialNotesForm');
    const notesText = form.querySelector('#specialNotes').value.trim();
    
    if (!notesText) {
        Swal.fire({
            title: 'Missing Information',
            text: 'Please enter special attention notes before submitting',
            icon: 'warning',
            confirmButtonColor: '#dc3545',
            confirmButtonText: 'OK'
        });
        return;
    }
    
    const formData = new FormData(form);
    formData.append('action', 'add_special_notes');
    
    makeApiCall('add_special_notes', Object.fromEntries(formData), () => {
        // Close the special notes modal
        bootstrap.Modal.getInstance(document.getElementById('specialNotesModal')).hide();
        form.reset();
        
        // Update the table row to show updated time
        updateTableRowProgress(currentAssignmentId);
        
        // Show the Work Actions modal again
        returnToWorkActionsModal();
    });
}

function makeApiCall(action, data, onSuccess = null) {
    const formData = new FormData();
    for (const key in data) {
        formData.append(key, data[key]);
    }
    formData.append('action', action);
    
    fetch('api/mechanic_perform_repair.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            Swal.fire({
                title: 'Success!',
                text: data.message,
                icon: 'success',
                timer: 1500,
                showConfirmButton: false,
                timerProgressBar: true
            }).then(() => {
                if (onSuccess) onSuccess();
                
                // Only reload for certain actions that require full page refresh
                if (action === 'start_work' || action === 'end_work' || action === 'pause_work' || action === 'resume_work') {
                    // Reload the page to show updated data
                    // Time-based tabs will automatically show the correct data
                        window.location.reload();
                }
                // For other actions, we'll handle them in their specific onSuccess callbacks
            });
        } else {
            Swal.fire({
                title: 'Error!',
                text: data.message,
                icon: 'error',
                confirmButtonColor: '#dc3545',
                confirmButtonText: 'OK'
            });
        }
    })
    .catch(error => {
        console.error('Error:', error);
        Swal.fire({
            title: 'Error!',
            text: 'An error occurred. Please try again.',
            icon: 'error',
            confirmButtonColor: '#dc3545',
            confirmButtonText: 'OK'
        });
    });
}

// Parts search functionality
document.addEventListener('DOMContentLoaded', function() {
    // Initialize the parts search functionality
    const partSearch = document.getElementById('partSearch');
    if (partSearch) {
        partSearch.addEventListener('input', function() {
    const searchTerm = this.value;
    if (searchTerm.length >= 2) {
        fetch(`api/get_inventory_for_parts_perform_repair.php?search=${encodeURIComponent(searchTerm)}&limit=10`)
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    displayPartsList(data.inventory);
                }
            })
            .catch(error => console.error('Error:', error));
    } else {
        document.getElementById('partsList').innerHTML = '';
            }
        });
    }
});

// Parts list display function
function displayPartsList(parts) {
    const partsList = document.getElementById('partsList');
    if (parts.length === 0) {
        partsList.innerHTML = '<div class="text-muted">No parts found</div>';
        return;
    }
    
    let html = '';
    parts.forEach(part => {
        const partName = part.part_name_number.replace(/'/g, "\\'");
        const description = part.description.replace(/'/g, "\\'");
        html += `
            <div class="border p-2 mb-1 cursor-pointer" onclick="selectPart(${part.inventory_id}, '${partName}', '${description}', ${part.sale_price || part.unit_cost}, ${part.current_stock})">
                <strong>${part.part_name_number}</strong><br>
                <small>${part.description}</small><br>
                <small class="text-muted">Stock: ${part.current_stock} | Price: $${part.sale_price || part.unit_cost}</small>
            </div>
        `;
    });
    partsList.innerHTML = html;
}

function selectPart(inventoryId, partName, description, price, stock) {
    document.getElementById('selectedInventoryId').value = inventoryId;
    document.getElementById('selectedPartName').value = `${partName} - ${description} (Stock: ${stock})`;
    document.getElementById('partsList').innerHTML = '';
    document.getElementById('partSearch').value = partName;
    
    // Set default price
    const priceInput = document.querySelector('input[name="unit_price"]');
    if (priceInput) {
        priceInput.value = price;
    }
}

function toggleCustomDates() {
    const dateRange = document.getElementById('dateRange').value;
    const customDateContainer = document.getElementById('customDateContainer');
    const customDateEndContainer = document.getElementById('customDateEndContainer');
    
    if (dateRange === 'custom') {
        customDateContainer.style.display = 'block';
        customDateEndContainer.style.display = 'block';
    } else {
        customDateContainer.style.display = 'none';
        customDateEndContainer.style.display = 'none';
    }
}

// Custom applyFilters function specifically for perform_repair.php
function applyFilters() {
    const mechanicFilter = document.getElementById('mechanicFilter')?.value;
    const priorityFilter = document.getElementById('priorityFilter')?.value;
    const searchInput = document.getElementById('searchInput')?.value.toLowerCase();

    const rows = document.querySelectorAll('#repairsTable tbody tr');
    
    // Debug: Log available priorities in the table
    if (priorityFilter && priorityFilter !== '') {
        console.log('Filtering by priority:', priorityFilter);
        const availablePriorities = [];
        rows.forEach(row => {
            const priority = row.getAttribute('data-priority');
            if (priority && !availablePriorities.includes(priority)) {
                availablePriorities.push(priority);
            }
        });
        console.log('Available priorities in table:', availablePriorities);
    }

    rows.forEach(row => {
        const rowMechanic = row.getAttribute('data-mechanic-id');
        const rowPriority = row.getAttribute('data-priority');

        // Get text content for search
        const rowText = row.textContent.toLowerCase();

        // Mechanic filter
        const mechanicMatch = !mechanicFilter || mechanicFilter === '' || rowMechanic === mechanicFilter;

        // Priority filter
        const priorityMatch = !priorityFilter || priorityFilter === '' || rowPriority === priorityFilter;

        // Search filter
        const searchMatch = !searchInput || searchInput === '' || rowText.includes(searchInput);

        // Combine all filters (date filtering is handled by server-side tabs)
        row.style.display = mechanicMatch && priorityMatch && searchMatch ? '' : 'none';
    });
}

// Function to reset all filters
function resetFilters() {
    // Reset filters
    document.getElementById('mechanicFilter').value = '';
    document.getElementById('priorityFilter').value = '';
    document.getElementById('searchInput').value = '';
    
    // Apply filters with current status tab (don't change the active tab)
    applyFilters();
}

// Initialize event listeners when the DOM is fully loaded
document.addEventListener('DOMContentLoaded', function() {
    // Initialize event listeners for filters
    const mechanicFilter = document.getElementById('mechanicFilter');
    const priorityFilter = document.getElementById('priorityFilter');
    const searchInput = document.getElementById('searchInput');
    const searchBtn = document.getElementById('searchBtn');

    // Apply filters immediately when mechanic or priority changes
    if (mechanicFilter) mechanicFilter.addEventListener('change', applyFilters);
    if (priorityFilter) priorityFilter.addEventListener('change', applyFilters);
    
    // Apply search on button click
    if (searchBtn) searchBtn.addEventListener('click', applyFilters);
    
    // Apply search on Enter key press
    if (searchInput) {
        searchInput.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
        applyFilters();
            }
    });
    }

    // Reset filters button
    const resetButton = document.getElementById('resetFilters');
    if (resetButton) {
        resetButton.addEventListener('click', resetFilters);
    }

    // Apply initial filters based on the active tab
    applyFilters();
}); 