// Initialize Select2
$(document).ready(function() {
    $('.select2').select2({
        width: '100%',
        placeholder: '-- Select --',
        selectionCssClass: 'select2-standard-height',
        dropdownCssClass: 'select2-standard-dropdown'
    });

    // Initialize date-only picker for all date inputs
    $('.date-only').datetimepicker({
        format: 'Y-m-d',
        formatDate: 'Y-m-d',
        timepicker: false,
        scrollMonth: false,
        scrollInput: false,
        closeOnDateSelect: true,
        mask: false,
        yearStart: 2000,
        yearEnd: 2030,
        position: 'bottom'
    });
    
    // Initialize date-time picker for time inputs
    $('.start-time, .end-time').datetimepicker({
        format: 'Y-m-d H:i',
        formatDate: 'Y-m-d',
        formatTime: 'H:i',
        step: 60, // 60 minutes (1 hour) steps
        scrollInput: false,
        theme: 'default',
        todayButton: true,
        closeOnDateSelect: true,
        validateOnBlur: true,
        yearStart: new Date().getFullYear() - 1,
        yearEnd: new Date().getFullYear() + 5,
        dayOfWeekStart: 1, // Monday
        timepickerScrollbar: false,
        position: 'bottom',
        onShow: function(ct) {
            this.setOptions({
                minDate: 0 // Prevent selecting dates in the past
            });
        },
        onChangeDateTime: function(dp, $input) {
            // Ensure proper date format when changed
            if (dp) {
                const formattedDate = dp.getFullYear() + '-' +
                    String(dp.getMonth() + 1).padStart(2, '0') + '-' +
                    String(dp.getDate()).padStart(2, '0') + ' ' +
                    String(dp.getHours()).padStart(2, '0') + ':' +
                    String(dp.getMinutes()).padStart(2, '0');
                $input.val(formattedDate);
            }
        }
    });

    initializeDateTimePickers(); // For assignment date-time pickers

    
    
    // Initialize tab navigation
    initTabNavigation();
    
    // Set up defect catalog event listeners
    $('#catalogSearchButton').on('click', function() {
        defectCatalogData.search = $('#catalogSearchInput').val();
        defectCatalogData.currentPage = 1;
        loadDefectCatalog();
    });
    
    $('#catalogSearchInput').on('keypress', function(e) {
        if (e.which === 13) {
            e.preventDefault();
            defectCatalogData.search = $(this).val();
            defectCatalogData.currentPage = 1;
            loadDefectCatalog();
        }
    });
    
    $('#catalogResetFilters').on('click', function() {
        $('#catalogSearchInput').val('');
        defectCatalogData.search = '';
        defectCatalogData.currentPage = 1;
        loadDefectCatalog();
    });
    
    $('#catalogPrevPage').on('click', function() {
        if (defectCatalogData.currentPage > 1) {
            defectCatalogData.currentPage--;
            loadDefectCatalog();
        }
    });
    
    $('#catalogNextPage').on('click', function() {
        if (defectCatalogData.currentPage < defectCatalogData.totalPages) {
            defectCatalogData.currentPage++;
            loadDefectCatalog();
        }
    });
    
    $('#addSelectedCatalogDefects').on('click', function() {
        addSelectedCatalogDefects();
    });
});

// Initialize tab navigation and validation
function initTabNavigation() {
    // Handle tab clicks with validation
    $('#workOrderTabs .nav-link').on('click', function(e) {
        const targetTabId = $(this).attr('data-bs-target');
        const currentTabId = $('.tab-pane.active').attr('id');
        
        // If moving from repair-info tab, validate required fields first
        if (currentTabId === 'repair-info') {
            const requiredFields = ['customer_id', 'vehicle_id', 'current_kms', 'requested_by'];
            let isValid = true;
            
            requiredFields.forEach(field => {
                const element = document.querySelector(`[name="${field}"]`);
                if (element && !element.value.trim()) {
                    isValid = false;
                    element.classList.add('is-invalid');
                    element.focus();
                }
            });
            
            if (!isValid) {
                e.preventDefault();
                e.stopPropagation();
                
                // Show validation message
                Swal.fire({
                    title: 'Required Fields Missing',
                    text: 'Please complete all required fields before proceeding',
                    icon: 'warning'
                });
                return false;
            }
        }
        
        // Update progress indicators when changing tabs
        updateTabProgressIndicators(targetTabId.substring(1));
    });
    
    // Add next/prev buttons to tab content
    // (REMOVED: No next/prev buttons)
    // Handle next/prev button clicks
    // (REMOVED: No next/prev button event handlers)
    // Update badge indicators on tab headers
    function updateTabProgressIndicators(activeTabId) {
        // Scroll to top of tab content
        $('#workOrderTabContent').get(0).scrollIntoView({ behavior: 'smooth' });
    }
}

// Helper functions for tab navigation
function getNextTabId(currentTabId) {
    const tabIds = ['repair-info', 'repair-items', 'mechanic-assignment'];
    const currentIndex = tabIds.indexOf(currentTabId);
    return (currentIndex < tabIds.length - 1) ? tabIds[currentIndex + 1] : null;
}

function getPreviousTabId(currentTabId) {
    const tabIds = ['repair-info', 'repair-items', 'mechanic-assignment'];
    const currentIndex = tabIds.indexOf(currentTabId);
    return (currentIndex > 0) ? tabIds[currentIndex - 1] : null;
}

// Store data passed from PHP
const workOrderData = phpData.workOrder || {};
const workOrderDefectsData = phpData.workOrderDefects || [];
const workOrderRepairItemsData = phpData.workOrderRepairItems || [];
const workOrderAssignmentsData = phpData.workOrderAssignments || [];

const allVehicles = phpData.allVehicles || []; // All vehicles for dynamic loading
const repairItems = phpData.repairItems || [];
const mechanics = phpData.mechanics || [];
const repairBays = phpData.repairBays || [];
const existingDefectsForModal = phpData.existingDefectsForModal || [];
const customerVehicleCounts = phpData.customerVehicleCounts || {};
const vehicleLastService = phpData.vehicleLastService || {};

let selectedDefects = new Set();
let savedAssignments = new Map();
let savedRepairItemSelections = new Map();
let usedDefectTypes = new Set(); // Track used defect types to prevent duplicates
let usedDefectNames = new Set(); // Track used defect names to prevent duplicates

// --- Initialization and Pre-filling ---
$(document).ready(function() {
    // Pre-fill customer and vehicle (already done by PHP, but ensure Select2 reflects it)
    $('#customerSelect').val(workOrderData.customer_id).trigger('change');
    // Vehicle select options are populated by PHP based on initial customer
    // We just need to set the value and trigger change for Select2
    $('#vehicleSelect').val(workOrderData.vehicle_id).trigger('change.select2');

    // Show initial vehicle fleet count and service information
    updateCustomerFleetInfo(workOrderData.customer_id);
    updateVehicleServiceInfo(workOrderData.vehicle_id);

    // Pre-fill defects
    loadInitialDefects();
    // Trigger update for repair items tab based on initially loaded defects
    updateDefectRepairItems();
    // Trigger update for assignments tab based on initially selected repair items
    updateRepairItemAssignments();

});

// Function to update customer fleet information
function updateCustomerFleetInfo(customerId) {
    if (customerId) {
        const vehicleCount = customerVehicleCounts[customerId] || 0;
        $('#customerFeedback').text(`Selected customer has ${vehicleCount} vehicles in fleet`);
    } else {
        $('#customerFeedback').text('');
    }
}

// Function to update vehicle service information
function updateVehicleServiceInfo(vehicleId) {
    if (vehicleId) {
        const lastServiceDate = vehicleLastService[vehicleId];
        if (lastServiceDate) {
            const formattedDate = new Date(lastServiceDate).toLocaleDateString();
            $('#vehicleFeedback').text(`Last serviced: ${formattedDate}`);
        } else {
            $('#vehicleFeedback').text('No previous service history');
        }
    } else {
        $('#vehicleFeedback').text('');
    }
}

function loadInitialDefects() {
    const container = document.getElementById('defectsContainer');
    workOrderDefectsData.forEach(defect => {
        addDefectToContainer(defect, true, defect.linked_repair_items ? defect.linked_repair_items.split(',') : []);
        
        // Track used defect types for catalog defects
        if (defect.defect_type_id) {
            usedDefectTypes.add(defect.defect_type_id);
        }
        
        // Track used defect names for all defects (catalog and manual)
        if (defect.name) {
            usedDefectNames.add(defect.name.toLowerCase().trim());
        }
    });
}

// --- Customer and Vehicle Selection Logic (Mostly same as add form) ---
$('#customerSelect').change(function() {
    var selectedCustomerId = $(this).val();
    var vehicleSelect = $('#vehicleSelect');
    
    vehicleSelect.val('').trigger('change.select2'); // Reset vehicle selection
    vehicleSelect.find('option').remove();
    vehicleSelect.append($('<option>', { value: '', text: '-- Select --' }));
    
    if (selectedCustomerId) {
        vehicleSelect.prop('disabled', false);
        const customerVehicles = allVehicles.filter(vehicle => 
            vehicle.customer_id.toString() === selectedCustomerId
        );
        if (customerVehicles.length > 0) {
            customerVehicles.forEach(vehicle => {
                vehicleSelect.append($('<option>', {
                    value: vehicle.vehicle_id,
                    text: `${vehicle.unit_number} - ${vehicle.year} ${vehicle.make} ${vehicle.model} ${vehicle.trim || ''}`,
                    'data-vehicle-type-id': vehicle.vehicle_type_id
                }));
            });
        } else {
             vehicleSelect.append($('<option>', { value: '', text: 'No vehicles for this customer' }));
        }
        
        // Update customer fleet info
        updateCustomerFleetInfo(selectedCustomerId);
    } else {
        vehicleSelect.prop('disabled', true);
        vehicleSelect.append($('<option>', { value: '', text: '-- Please select a customer first --' }));
        
        // Clear customer feedback
        $('#customerFeedback').text('');
    }
    vehicleSelect.trigger('change.select2'); // Refresh Select2
});

// Add vehicle last service date information
$('#vehicleSelect').change(function() {
    var selectedVehicleId = $(this).val();
    updateVehicleServiceInfo(selectedVehicleId);
    // Also update repair items when vehicle changes
    updateDefectRepairItems();
});

// --- Defect Management (Adapted from add form) ---
function showExistingDefectsModal() {
    const selectedVehicleId = $('#vehicleSelect').val();
    if (!selectedVehicleId) {
        Swal.fire({
            title: 'Vehicle Required',
            text: 'Please select a vehicle first to see its open defects',
            icon: 'warning'
        });
        return;
    }

    // Reset all checkboxes and make all rows hidden first
    const defectCheckboxes = $('#existingDefectsModal input.existing-defect-checkbox');
    defectCheckboxes.prop('checked', false);
    defectCheckboxes.closest('tr').hide();
    
    // Hide the no defects message initially
    $('#noExistingDefectsRow').hide();
    
    let visibleRows = 0;
    
    // Show rows matching our criteria
    defectCheckboxes.each(function() {
        const defectData = $(this).data('defect');
        const defectId = $(this).data('defectId');
        
        // Only show defects that are: 
        // 1. For the selected vehicle
        // 2. Have status 'Open'
        // 3. Not already on the form
        const isAlreadyOnForm = $('.defect-entry[data-defect-id="' + defectId + '"]').length > 0;
        
        if (defectData && 
            defectData.vehicle_id.toString() === selectedVehicleId.toString() && 
            defectData.status === 'Open' && 
            !isAlreadyOnForm) {
            
            $(this).closest('tr').show();
            visibleRows++;
        }
    });

    // Show message if no defects found
    if (visibleRows === 0) {
        $('#noExistingDefectsRow').show();
    }

    const modal = new bootstrap.Modal(document.getElementById('existingDefectsModal'));
    modal.show();
}

function addSelectedDefectsFromModal() {
    const checkboxes = document.querySelectorAll('#existingDefectsModal input.existing-defect-checkbox:checked');
    
    // Track which defects we're about to add
    const defectsToAdd = [];
    
    checkboxes.forEach(checkbox => {
        // Get a clean copy of the defect data
        const defect = JSON.parse(checkbox.dataset.defect);
        
        // Clear any linked repair items to prevent auto-selection from previous
        defect.linked_repair_items = null;
        
        // Reset the work_order_id to ensure defect gets assigned to the current work order
        // This is especially important for defects from cancelled work orders
        defect.work_order_id = null;
        
        // Check if defect is already on the form (additional safeguard)
        const defectId = checkbox.dataset.defectId;
        const isAlreadyOnForm = document.querySelector(`.defect-entry[data-defect-id="${defectId}"]`) !== null;

        if (!isAlreadyOnForm) {
            defectsToAdd.push(defect);
        }
        
        // Uncheck the checkbox
        checkbox.checked = false;
    });
    
    // Now add the defects and ensure each one gets a clean start
    defectsToAdd.forEach(defect => {
        // Add the defect without any linked repair items (pass empty array)
        addDefectToContainer(defect, true, []);
        
        // Make sure we don't have any saved selections for this defect
        // This prevents auto-selecting repair items from a previously removed defect
        const defectKey = defect.defect_id;
        const selectName = `defect_repair_items[${defectKey}][]`;
        if (savedRepairItemSelections.has(selectName)) {
            savedRepairItemSelections.delete(selectName);
        }
    });
    
    bootstrap.Modal.getInstance(document.getElementById('existingDefectsModal')).hide();
    updateDefectRepairItems();
}

// Function to open new defect modal with validation
function openNewDefectModal() {
    // In edit mode, we always have a vehicle selected
    const selectedVehicleId = workOrderData.vehicle_id;
    const vehicleText = $('#vehicleSelect option:selected').text();
    
    if (!selectedVehicleId) {
        Swal.fire({
            title: 'Vehicle Required',
            text: 'Unable to determine the vehicle for this work order',
            icon: 'error'
        });
        return;
    }
    
    // Open the modal
    const modal = new bootstrap.Modal(document.getElementById('newDefectModal'));
    modal.show();
}

// Handle new defect form submission
$(document).ready(function() {
    // Reset form when modal is opened
    $('#newDefectModal').on('show.bs.modal', function() {
        document.getElementById('newDefectForm').reset();
        document.getElementById('new_defect_status').value = 'Open';
        
        // Auto-set the current vehicle from the work order
        const vehicleId = workOrderData.vehicle_id;
        const vehicleText = $('#vehicleSelect option:selected').text();
        
        if (vehicleId && vehicleText !== '-- Select --') {
            // Set the hidden field value
            $('#new_defect_vehicle_id').val(vehicleId);
            // Set the display field text
            $('#new_defect_vehicle_display').val(vehicleText);
        } else {
            // This shouldn't happen in edit mode, but just in case
            $('#new_defect_vehicle_id').val('');
            $('#new_defect_vehicle_display').val('Vehicle not available');
        }
    });

    // Form submission handling for new defect modal
    $('#newDefectForm').on('submit', function(e) {
        e.preventDefault();
        
        // Get form data
        const name = document.getElementById('new_defect_name').value.trim();
        const description = document.getElementById('new_defect_description').value.trim();
        const vehicleId = document.getElementById('new_defect_vehicle_id').value;
        const workOrderId = document.querySelector('input[name="work_order_id"]').value;
        
        // Validate required fields
        if (!name || !description || !vehicleId || !workOrderId) {
            Swal.fire({
                icon: 'warning',
                title: 'Required Fields',
                text: 'Please fill in all required fields'
            });
            return;
        }
        
        // Check for duplicate defect name
        if (usedDefectNames.has(name.toLowerCase().trim())) {
            Swal.fire({
                icon: 'warning',
                title: 'Defect Already Exists',
                text: `A defect with the name "${name}" is already added to this work order. Please choose a different name.`
            });
            return;
        }
        
        // Show loading state
        const submitButton = this.querySelector('button[type="submit"]');
        const originalText = submitButton.innerHTML;
        submitButton.disabled = true;
        submitButton.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Creating...';

        // Create form data for API
        const formData = new FormData();
        formData.append('work_order_id', workOrderId);
        formData.append('vehicle_id', vehicleId);
        formData.append('name', name);
        formData.append('description', description);
        formData.append('status', 'Open');

        // Call the new API
        fetch('./api/create_defect_for_workorder_edit.php', {
            method: 'POST',
            body: formData,
            credentials: 'same-origin'
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Show success message
                Swal.fire({
                    icon: 'success',
                    title: 'Success!',
                    text: 'Defect created successfully',
                    timer: 1500,
                    showConfirmButton: false
                });

                // Add the new defect to the container
                const newDefect = {
                    defect_id: data.data.defect_id,
                    name: name,
                    description: description,
                    vehicle_id: vehicleId,
                    status: 'Open',
                    work_order_id: workOrderId
                };
                
                // Track this defect name as used
                usedDefectNames.add(name.toLowerCase().trim());
                
                addDefectToContainer(newDefect, true, []);
                updateDefectRepairItems();
                
                // Close modal and reset form
                bootstrap.Modal.getInstance(document.getElementById('newDefectModal')).hide();
                this.reset();
                
            } else {
                throw new Error(data.message || 'Failed to create defect');
            }
        })
        .catch(error => {
            Swal.fire({
                icon: 'error',
                title: 'Error',
                text: error.message
            });
        })
        .finally(() => {
            // Restore button state
            submitButton.disabled = false;
            submitButton.innerHTML = originalText;
        });
    });
});

function addDefectToContainer(defect, isExisting = false, initialRepairItemIds = []) {
    const container = document.getElementById('defectsContainer');
    // Use a more reliable unique key generation to prevent conflicts
    const uniqueKey = isExisting ? defect.defect_id : 'new_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
    const defectIdInputName = 'defects[' + uniqueKey + '][defect_id]';
    const defectNameInputName = 'defects[' + uniqueKey + '][name]';
    const defectDescInputName = 'defects[' + uniqueKey + '][description]';
    
    // Debug: Log the defect data being processed
    console.log('addDefectToContainer called with:', {
        defect: defect,
        isExisting: isExisting,
        uniqueKey: uniqueKey,
        name: defect.name,
        description: defect.description,
        source: defect.source
    });

    // Store initial repair items for this defect only if explicitly provided
    // Don't automatically use linked_repair_items from defect data
    if (initialRepairItemIds && initialRepairItemIds.length > 0) {
        savedRepairItemSelections.set('defect_repair_items[' + uniqueKey + '][]', initialRepairItemIds);
    }

    const template = `
        <div class="defect-entry row align-items-center py-2 border-bottom mx-0" 
             data-defect-id="${isExisting ? defect.defect_id : uniqueKey}" 
             data-key="${uniqueKey}"
             data-defect-type-id="${defect.defect_type_id || ''}"
             data-from-catalog="${defect.source === 'catalog' ? 'true' : 'false'}">
            <div class="col-5">
                <input type="text" class="form-control form-control-sm" name="${defectNameInputName}" 
                       value="${defect.name || ''}" ${isExisting && defect.work_order_id ? 'readonly' : ''} required placeholder="New Defect Name">
                ${isExisting ? `<input type="hidden" name="${defectIdInputName}" value="${defect.defect_id}">` : ''}
                ${defect.source === 'catalog' ? `<input type="hidden" name="defects[${uniqueKey}][defect_type_id]" value="${defect.defect_type_id}">` : ''}
                ${defect.source === 'catalog' ? `<input type="hidden" name="defects[${uniqueKey}][from_catalog]" value="1">` : ''}
            </div>
            <div class="col-5">
                <textarea class="form-control form-control-sm" name="${defectDescInputName}" 
                      rows="1" ${isExisting && defect.work_order_id ? 'readonly' : ''} required placeholder="New Defect Description">${defect.description || ''}</textarea>
            </div>
            <div class="col-2 text-center">
                <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeDefectEntry(this)">
                    <i class="bi bi-trash"></i>
                </button>
            </div>
        </div>
    `;
    container.insertAdjacentHTML('beforeend', template);
    
    // Track this defect name as used (for new defects)
    if (!isExisting && defect.name) {
        usedDefectNames.add(defect.name.toLowerCase().trim());
    }
}

function removeDefectEntry(buttonElement) {
    const defectEntry = buttonElement.closest('.defect-entry');
    const defectKey = defectEntry.dataset.key; // This is the unique key (defect_id or new_timestamp)
    const defectId = defectEntry.dataset.defectId; // The actual defect ID (if it's an existing defect)

    // Construct the key used in savedRepairItemSelections map
    const repairItemSelectionKey = 'defect_repair_items[' + defectKey + '][]';

    // 1. Get the list of repair item IDs associated with this defect *before* removing from savedRepairItemSelections
    const repairItemIdsToClearAssignmentsFor = savedRepairItemSelections.get(repairItemSelectionKey) || [];

    // 2. Remove the entry for this defect's repair items from savedRepairItemSelections
    savedRepairItemSelections.delete(repairItemSelectionKey);

    // 3. For each of those repair items, remove their individual entries from savedAssignments
    //    The keys in savedAssignments are the repair_item_id (as a string).
    repairItemIdsToClearAssignmentsFor.forEach(repairItemId => {
        savedAssignments.delete(repairItemId.toString());
    });
    
    // 4. Make the defect available again in the modal (if it was an existing defect)
    if (defectId) {
        // Find the checkbox in the modal that corresponds to this defect
        const modalCheckbox = document.querySelector(`#existingDefectsModal input[data-defect-id="${defectId}"]`);
        if (modalCheckbox) {
            // Uncheck it
            modalCheckbox.checked = false;
            
            // Clear any linked repair items in the existingDefects data
            // This ensures they won't be auto-selected if the defect is added again
            const defectData = JSON.parse(modalCheckbox.dataset.defect);
            if (defectData) {
                defectData.linked_repair_items = null;
                modalCheckbox.dataset.defect = JSON.stringify(defectData);
            }
        }
    }
    
    // 5. Free up used defect type if this was from catalog
    const defectTypeId = defectEntry.dataset.defectTypeId;
    const fromCatalog = defectEntry.dataset.fromCatalog === 'true';
    if (fromCatalog && defectTypeId) {
        usedDefectTypes.delete(parseInt(defectTypeId));
        // Re-render catalog to update disabled states
        renderDefectCatalog();
    }
    
    // 6. Free up used defect name
    const defectName = defectEntry.querySelector('input[name*="[name]"]')?.value;
    if (defectName) {
        usedDefectNames.delete(defectName.toLowerCase().trim());
    }

    // 7. Remove the defect entry from the DOM
    defectEntry.remove();

    // 8. Save current repair item selections to ensure they're up to date
    saveCurrentRepairItemSelections();

    // 9. Update the UI of subsequent tabs, which will now use the cleaned state
    updateDefectRepairItems();
    updateRepairItemAssignments();
    

}

// --- Repair Item Management (Adapted from add form) ---
function updateDefectRepairItems() {
    const container = document.getElementById('defectRepairItems');
    const defectEntries = document.querySelectorAll('#defectsContainer .defect-entry');
    
    // Store current selections before updating
    saveCurrentRepairItemSelections();
    
    // Get the selected vehicle's type
    const selectedVehicleId = $('#vehicleSelect').val();
    let selectedVehicleTypeId = null;
    
    if (selectedVehicleId) {
        // Find the vehicle type ID for the selected vehicle
        const vehicleSelect = document.getElementById('vehicleSelect');
        const selectedOption = vehicleSelect.options[vehicleSelect.selectedIndex];
        if (selectedOption && selectedOption.dataset.vehicleTypeId) {
            selectedVehicleTypeId = selectedOption.dataset.vehicleTypeId;
        }
    }
    
    let html = '';
    let hasAnyDefects = defectEntries.length > 0;

    defectEntries.forEach(entry => {
        const defectKey = entry.dataset.key; // Use unique key
        const defectName = entry.querySelector(`input[name="defects[${defectKey}][name]"]`).value || "(New Defect)";
        const defectDescription = entry.querySelector(`textarea[name="defects[${defectKey}][description]"]`).value || "(No description)";
        
        const selectName = 'defect_repair_items[' + defectKey + '][]';
        
        // Prioritize user selections over default linked items
        // Check if we already have saved selections for this defect
        let currentSelections = [];
        if (savedRepairItemSelections.has(selectName)) {
            // Use existing user selections
            currentSelections = savedRepairItemSelections.get(selectName);
        } else {
            // Try to find existing defect linked items only if we don't have user selections
            const defectId = entry.dataset.defectId;
            if (defectId) {
                // Find the defect in the workOrderDefectsData
                const existingDefect = workOrderDefectsData.find(d => d.defect_id.toString() === defectId.toString());
                if (existingDefect && existingDefect.linked_repair_items) {
                    currentSelections = existingDefect.linked_repair_items.split(',');
                    // Store these as the current selections
                    savedRepairItemSelections.set(selectName, currentSelections);
                }
            }
        }
        
        // Filter repair items by vehicle type if a vehicle is selected
        let filteredRepairItems = repairItems || [];
        if (selectedVehicleTypeId && repairItems && repairItems.length > 0) {
            filteredRepairItems = repairItems.filter(item => {
                const itemVehicleTypes = item.vehicle_type_ids ? item.vehicle_type_ids.split(',') : [];
                return itemVehicleTypes.includes(selectedVehicleTypeId.toString());
            });
        }
        
        const hasRepairItemsList = filteredRepairItems.length > 0;
        
        html += `
            <div class="defect-card row align-items-center py-3 border-bottom mx-0" data-defect-key="${defectKey}">
                <div class="col-6">
                    <p class="mb-0 fw-bold">${defectName}</p>
                    <p class="mb-0 text-muted small">${defectDescription || 'No description'}</p>
                </div>
                <div class="col-6">
                                <select class="form-select repair-items-select" name="${selectName}" multiple 
                                        ${!hasRepairItemsList ? 'disabled="disabled"' : ''}>
                                    ${hasRepairItemsList ? 
                                        filteredRepairItems.map(item => {
                                            const isSelected = currentSelections.includes(item.repair_item_id.toString());
                                            return `
                                                <option value="${item.repair_item_id}" ${isSelected ? 'selected' : ''}>
                                                    ${item.name} ${item.vehicle_types ? `(${item.vehicle_types})` : ''}
                                                </option>
                                            `;
                                        }).join('') 
                        : `<option value="">-- Select --</option>`}
                                </select>
                    ${!hasRepairItemsList ? `
                        <div class="text-muted small mt-1">
                            <i class="bi bi-info-circle"></i> ${selectedVehicleTypeId ? 'No repair items available for the selected vehicle type.' : 'No repair items are available for selection.'}
                        </div>
                    ` : ''}
                </div>
            </div>
        `;
    });
    
    if (!hasAnyDefects) {
        container.innerHTML = `<div id="noRepairItemsMessage" class="text-center py-4 text-muted">
                                <i class="bi bi-tools display-4"></i>
                                <p class="mt-3">No defects added yet.</p>
                                <p>Please add defects in the section above first.</p>
                            </div>`;
    } else {
        container.innerHTML = html;
    }
    
    // Initialize Select2 for repair items and restore selections
    $('.repair-items-select').each(function() {
        const selectName = $(this).attr('name');
        const selections = savedRepairItemSelections.get(selectName) || [];
        $(this).select2({
            width: '100%',
            placeholder: '-- Select Repair Items --',
            allowClear: true,
            multiple: true,
            disabled: $(this).is(':disabled'),
            closeOnSelect: false,
            selectionCssClass: 'select2-standard-height',
            dropdownCssClass: 'select2-standard-dropdown'
        }).val(selections).trigger('change.select2');
    });
    

}

function saveCurrentRepairItemSelections() {
    // Capture all current repair item selections
    $('.repair-items-select').each(function() {
        const selectName = $(this).attr('name');
        const selectedValues = $(this).val() || [];
        
        // Only store if there are actual selections or if the key already exists
        if (selectedValues.length > 0 || savedRepairItemSelections.has(selectName)) {
            savedRepairItemSelections.set(selectName, selectedValues);
        }
    });
}

// --- Mechanic Assignment (Adapted from add form) ---
function updateRepairItemAssignments() {
    const container = document.getElementById('repairItemAssignments');
    saveCurrentAssignments(); // Save before rebuilding
    let html = '';
    let hasSelectedRepairItems = false;
    
    // Create a new set to track which repair items are still valid
    const validRepairItemIds = new Set();

    savedRepairItemSelections.forEach((selectedIds, defectSelectName) => {
        const defectKey = defectSelectName.match(/\w+\[(.*?)\]\[/)[1]; // Extract key like 'defect_id' or 'new_timestamp'
        const defectCard = $('#defectRepairItems .defect-card[data-defect-key="' + defectKey + '"]');
        
        // Get the defect information from the original source in defectsContainer
        const defectEntry = document.querySelector('#defectsContainer .defect-entry[data-key="' + defectKey + '"]');
        
        // Check if the defect still exists, if not - skip this defect
        if (!defectEntry) {
            return;
        }
        
        // Find defect name and description from the card with the new structure
        let defectName = "(Defect Name Missing)";
        let defectDescription = "(Description Missing)";
        
        if (defectCard.length) {
            const nameElem = defectCard.find('.col-6:first-child p:first-child');
            const descElem = defectCard.find('.col-6:first-child p:last-child');
            defectName = nameElem.length ? nameElem.text().trim() : "(Defect Name Missing)";
            defectDescription = descElem.length ? descElem.text().trim() : "(Description Missing)";
        }

        selectedIds.forEach(repairItemId => {
            // Add this repair item to the valid set
            validRepairItemIds.add(repairItemId.toString());
            
            const repairItem = repairItems.find(ri => ri.repair_item_id.toString() === repairItemId.toString());
            if (repairItem) {
                hasSelectedRepairItems = true;
                
                // For newly added repair items, there won't be existing assignments from DB yet.
                const workOrderRepairItemInfo = workOrderRepairItemsData.find(wori => wori.work_order_id == workOrderData.work_order_id && wori.repair_item_id == repairItemId);
                let initialAssignmentsForThisItem = [];
                if (workOrderRepairItemInfo) {
                    initialAssignmentsForThisItem = workOrderAssignmentsData.filter(woa => woa.work_order_repair_item_id == workOrderRepairItemInfo.work_order_repair_item_id);
                }
                
                // Use saved assignments if they exist, otherwise use initial or default to one empty slot
                const assignmentKey = `${defectKey}_${repairItem.repair_item_id}`;
                const assignmentsToRender = savedAssignments.get(assignmentKey) || 
                                           (initialAssignmentsForThisItem.length > 0 ? initialAssignmentsForThisItem : [null]);
                
                const mechanicCount = assignmentsToRender.length;
                const mechanicLabel = mechanicCount > 1 ? `(${mechanicCount} mechanics)` : '';

                html += `
                    <div class="repair-item-assignment card mb-3" data-repair-item-id="${repairItem.repair_item_id}" data-defect-key="${defectKey}">
                        <div class="card-header bg-light">
                            <p class="mb-1"><b>Defect:</b> ${defectName}</p>
                            <p class="mb-0"><b>Description:</b> ${defectDescription}</p>
                            <div class="d-flex justify-content-between align-items-center mt-2">
                                <h6 class="mb-0 text-primary">Repair Item: ${repairItem.name} ${mechanicLabel}</h6>
                                <span class="badge bg-primary">
                                    <i class="bi bi-clock"></i> ${repairItem.estimated_hours} hours
                                </span>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="mechanic-assignments-list" data-repair-item-id="${repairItem.repair_item_id}" data-defect-key="${defectKey}">
                                ${assignmentsToRender.map((assignmentData, index) => 
                                    generateMechanicAssignmentHTML(repairItem.repair_item_id, defectKey, index, assignmentData)
                                ).join('')}
                            </div>
                            <div class="d-flex justify-content-between align-items-center mt-3">
                                <div class="form-text text-muted">
                                    <i class="bi bi-info-circle"></i> 
                                    Estimated duration: ${repairItem.estimated_hours} hours
                                </div>
                                <button type="button" class="btn btn-outline-primary btn-sm" 
                                        onclick="addMechanicAssignmentSlot('${repairItem.repair_item_id}', '${defectKey}')">
                                    <i class="bi bi-plus-circle"></i> Add Mechanic
                                </button>
                            </div>
                        </div>
                    </div>
                `;
            }
        });
    });

    // Clean up savedAssignments by removing any repair items that are no longer valid
    // (this happens when their associated defect has been removed)
    savedAssignments.forEach((_, repairItemId) => {
        if (!validRepairItemIds.has(repairItemId)) {
            savedAssignments.delete(repairItemId);
        }
    });

    if (!hasSelectedRepairItems) {
        container.innerHTML = `<div id="noRepairItemsToAssign" class="text-center py-4 text-muted">
                                <i class="bi bi-person-badge display-4"></i>
                                <p class="mt-3">No repair items available for assignment.</p>
                                <p>Please add repair items in the section above first.</p>
                            </div>`;
    } else {
        container.innerHTML = html;
    }
    
    // Initialize Select2 for dropdowns
    $('#repairItemAssignments .select2').select2({
        width: '100%',
        placeholder: '-- Select --',
        selectionCssClass: 'select2-standard-height',
        dropdownCssClass: 'select2-standard-dropdown'
    });
    
    initializeDateTimePickers(document.getElementById('repairItemAssignments'));
}

function generateMechanicAssignmentHTML(repairItemId, defectKey, index, assignmentData = null) {
    // assignmentData here would be one entry from workOrderAssignmentsData or null
    const mechanicId = assignmentData ? assignmentData.mechanic_id : '';
    const bayId = assignmentData ? assignmentData.bay_id : '';
    const startTime = assignmentData ? (assignmentData.start_datetime || '').substring(0,16).replace('T', ' ') : '';
    const endTime = assignmentData ? (assignmentData.end_datetime || '').substring(0,16).replace('T', ' ') : '';
    // Add a unique ID for each assignment div for easier removal
    const assignmentDivId = 'assignment-' + repairItemId + '-' + defectKey + '-' + index;
    const assignmentKey = `${defectKey}_${repairItemId}`;

    return `
        <div class="mechanic-assignment mb-3 p-2 border rounded" id="${assignmentDivId}">
            ${index > 0 ? `
                <div class="d-flex justify-content-end mb-2">
                    <button type="button" class="btn btn-outline-danger btn-sm" onclick="removeMechanicAssignment('${repairItemId}', '${defectKey}', '${index}')">
                        <i class="bi bi-trash"></i> Remove This Mechanic
                    </button>
                </div>
            ` : ''}
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label"><i class="bi bi-person-badge"></i> Mechanic ${index + 1}</label>
                    <select class="form-select select2 mechanic-select" 
                            name="assignments[${assignmentKey}][mechanics][${index}][mechanic_id]">
                        <option value="">-- Select --</option>
                        ${mechanics.map(m => `
                            <option value="${m.mechanic_id}" ${mechanicId == m.mechanic_id ? 'selected' : ''}>
                                ${m.name} (${m.specialties || 'N/A'})
                            </option>
                        `).join('')}
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label"><i class="bi bi-building"></i> Bay</label>
                    <select class="form-select select2 bay-select" 
                            name="assignments[${assignmentKey}][mechanics][${index}][bay_id]">
                        <option value="">-- Select --</option>
                        ${repairBays.map(b => `
                            <option value="${b.bay_id}" ${bayId == b.bay_id ? 'selected' : ''}>
                                Bay ${b.bay_number} - ${b.bay_name}
                            </option>
                        `).join('')}
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label"><i class="bi bi-calendar-event"></i> Start Time</label>
                    <input type="text" class="form-control start-time" 
                           name="assignments[${assignmentKey}][mechanics][${index}][start_datetime]" 
                           value="${startTime}" placeholder="YYYY-MM-DD HH:MM">
                </div>
                <div class="col-md-6">
                    <label class="form-label"><i class="bi bi-calendar-check"></i> End Time</label>
                    <input type="text" class="form-control end-time" 
                           name="assignments[${assignmentKey}][mechanics][${index}][end_datetime]" 
                           value="${endTime}" placeholder="YYYY-MM-DD HH:MM">
                </div>
            </div>
        </div>
    `;
}

function saveCurrentAssignments() {
    document.querySelectorAll('.repair-item-assignment').forEach(card => {
        const repairItemId = card.dataset.repairItemId;
        const defectKey = card.dataset.defectKey;
        const assignmentKey = `${defectKey}_${repairItemId}`;
        const assignmentsList = [];
        card.querySelectorAll('.mechanic-assignment').forEach(assignmentDiv => {
            assignmentsList.push({
                mechanic_id: assignmentDiv.querySelector('.mechanic-select').value,
                bay_id: assignmentDiv.querySelector('.bay-select').value,
                start_datetime: assignmentDiv.querySelector('.start-time').value,
                end_datetime: assignmentDiv.querySelector('.end-time').value
            });
        });
        if (assignmentsList.length > 0) {
            savedAssignments.set(assignmentKey, assignmentsList);
        } else {
            savedAssignments.delete(assignmentKey); // Remove if no assignments for this item
        }
    });
}

function addMechanicAssignmentSlot(repairItemId, defectKey) {
    const container = document.querySelector('.mechanic-assignments-list[data-repair-item-id="' + repairItemId + '"][data-defect-key="' + defectKey + '"]');
    const assignmentCount = container.querySelectorAll('.mechanic-assignment').length;
    
    const newAssignmentHTML = generateMechanicAssignmentHTML(repairItemId, defectKey, assignmentCount, null); // Pass null for new empty slot
    container.insertAdjacentHTML('beforeend', newAssignmentHTML);
    
    // Update the mechanic count label in the card header
    const card = container.closest('.repair-item-assignment');
    const newCount = assignmentCount + 1;
    const mechanicLabel = newCount > 1 ? `(${newCount} mechanics)` : '';
    const headerLabel = card.querySelector('h6.text-primary');
    
    if (headerLabel) {
        // Extract the repair item name and update with the new mechanic count
        const repairItemName = headerLabel.textContent.split('Repair Item:')[1].split('(')[0].trim();
        headerLabel.innerHTML = `Repair Item: ${repairItemName} ${mechanicLabel}`;
    }
    
    const newAssignmentElement = container.lastElementChild;
    $(newAssignmentElement).find('.select2').select2({
        width: '100%',
        placeholder: '-- Select --',
        selectionCssClass: 'select2-standard-height',
        dropdownCssClass: 'select2-standard-dropdown'
    });
    initializeDateTimePickers(newAssignmentElement);

}

function initializeDateTimePickers(container = document) {
    const commonOptions = {
        format: 'Y-m-d H:i',
        step: 60, // 60 minutes step
        scrollInput: false,
        theme: 'default',
        todayButton: true,
        closeOnDateSelect: false, // Keep open to select time
        validateOnBlur: true,
        yearStart: new Date().getFullYear() -1,
        yearEnd: new Date().getFullYear() + 5,
        dayOfWeekStart: 1,
        timepickerScrollbar: false,
        position: 'bottom'
    };

    $(container).find('.start-time').not('.xdsoft_input').datetimepicker({
        ...commonOptions,
        onShow: function(ct, $input) {
            const $endTimeInput = $input.closest('.mechanic-assignment').find('.end-time');
            this.setOptions({ maxDate: $endTimeInput.val() ? $endTimeInput.val().split(' ')[0] : false });
        },
         onChangeDateTime:function(dp,$input){
            const $endTimeInput = $input.closest('.mechanic-assignment').find('.end-time');
            // Always auto-populate if dp (start date) is valid
            if (dp) { 
                const repairItemId = $input.closest('.repair-item-assignment').data('repair-item-id');
                const repairItem = repairItems.find(ri => ri.repair_item_id == repairItemId); // Ensure comparison is not strict if types differ
                if (repairItem && repairItem.estimated_hours && dp) {
                    const estimatedHours = parseFloat(repairItem.estimated_hours);
                    if (!isNaN(estimatedHours)) {
                        const startDate = new Date(dp);
                        const endDate = new Date(startDate.getTime() + estimatedHours * 60 * 60 * 1000);
                        const formattedEndDate = endDate.getFullYear() + '-' +
                                               String(endDate.getMonth() + 1).padStart(2, '0') + '-' +
                                               String(endDate.getDate()).padStart(2, '0') + ' ' +
                                               String(endDate.getHours()).padStart(2, '0') + ':' +
                                               String(endDate.getMinutes()).padStart(2, '0');
                        $endTimeInput.val(formattedEndDate).trigger('change'); // Trigger change for datetimepicker
                    }
                }
            }
        }
    });
    $(container).find('.end-time').not('.xdsoft_input').datetimepicker({
        ...commonOptions,
        onShow: function(ct, $input) {
            const $startTimeInput = $input.closest('.mechanic-assignment').find('.start-time');
            this.setOptions({ minDate: $startTimeInput.val() ? $startTimeInput.val().split(' ')[0] : false });
        }
    });
}



// --- Event Listeners for Single Page Layout ---
// Update assignments when repair items change
$(document).on('change', '.repair-items-select', function() {
    saveCurrentRepairItemSelections(); // Save the new selection
    updateRepairItemAssignments();
});

// Custom validation function to ensure all required data is present
function validateForm() {
    const form = document.getElementById('workOrderEditForm');
    
    // Basic form validation
    if (!form.checkValidity()) {
        form.classList.add('was-validated');
        
        // Find the first invalid element and scroll to it
        const firstInvalid = form.querySelector(':invalid');
        if (firstInvalid) {
            firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
            firstInvalid.focus();
        }
        return false;
    }
    
    // Check if customer is selected
    const customerSelect = document.getElementById('customerSelect');
    if (!customerSelect.value) {
        Swal.fire({
            title: 'Customer Required',
            text: 'Please select a customer for this work order',
            icon: 'warning'
        });
        customerSelect.scrollIntoView({ behavior: 'smooth', block: 'center' });
        customerSelect.focus();
        return false;
    }
    
    // Check if vehicle is selected
    const vehicleSelect = document.getElementById('vehicleSelect');
    if (!vehicleSelect.value) {
        Swal.fire({
            title: 'Vehicle Required',
            text: 'Please select a vehicle for this work order',
            icon: 'warning'
        });
        vehicleSelect.scrollIntoView({ behavior: 'smooth', block: 'center' });
        vehicleSelect.focus();
        return false;
    }
    
    // Validate defects structure if any are present
    const defectEntries = document.querySelectorAll('#defectsContainer .defect-entry');
    if (defectEntries.length > 0) {
        console.log(`Validating ${defectEntries.length} defect entries...`);
        
        // Check each defect entry for proper structure
        for (let i = 0; i < defectEntries.length; i++) {
            const entry = defectEntries[i];
            const key = entry.dataset.key;
            const nameInput = entry.querySelector(`input[name="defects[${key}][name]"]`);
            const descInput = entry.querySelector(`textarea[name="defects[${key}][description]"]`);
            
            if (!nameInput || !descInput) {
                console.error(`Defect ${i + 1} missing required inputs`);
                return false;
            }
            
            if (!nameInput.value.trim() || !descInput.value.trim()) {
                Swal.fire({
                    title: 'Defect Information Required',
                    text: `Defect ${i + 1} is missing name or description`,
                    icon: 'warning'
                });
                entry.scrollIntoView({ behavior: 'smooth', block: 'center' });
                return false;
            }
        }
    }
    
    // Note: Defects, repair items, and mechanic assignments are optional
    // They can be added later after the work order is created
    
    // Validate date field
    const estimatedCompletionField = document.querySelector('input[name="estimated_completion"]');
    if (!estimatedCompletionField.value) {
        Swal.fire({
            title: 'Completion Date Required',
            text: 'Please enter an estimated completion date',
            icon: 'warning'
        });
        estimatedCompletionField.scrollIntoView({ behavior: 'smooth', block: 'center' });
        estimatedCompletionField.focus();
        return false;
    }
    
    return true;
}

// --- Form Submission (Update) ---
$('#workOrderEditForm').on('submit', function(e) {
    e.preventDefault();
    
    // Use enhanced validation
    console.log('Starting form validation...');
    if (!validateForm()) {
        console.log('Form validation failed');
        return;
    }
    console.log('Form validation passed');

    // Clean up empty mechanic assignments before submitting
    cleanupEmptyAssignments();

    const formData = new FormData(this);
    
    // Debug: Log form data before submission
    console.log('Form submission - Defects data:');
    console.log('Work Order ID from form:', formData.get('work_order_id'));
    console.log('Vehicle ID from form:', formData.get('vehicle_id'));
    
    const defectEntries = document.querySelectorAll('#defectsContainer .defect-entry');
    defectEntries.forEach((entry, index) => {
        const key = entry.dataset.key;
        const nameInput = entry.querySelector(`input[name="defects[${key}][name]"]`);
        const descInput = entry.querySelector(`textarea[name="defects[${key}][description]"]`);
        const defectTypeIdInput = entry.querySelector(`input[name="defects[${key}][defect_type_id]"]`);
        const fromCatalogInput = entry.querySelector(`input[name="defects[${key}][from_catalog]"]`);
        
        console.log(`Defect ${index + 1}:`, {
            key: key,
            name: nameInput ? nameInput.value : 'MISSING',
            description: descInput ? descInput.value : 'MISSING',
            fromCatalog: entry.dataset.fromCatalog,
            defectTypeId: defectTypeIdInput ? defectTypeIdInput.value : 'NONE',
            fromCatalogFlag: fromCatalogInput ? fromCatalogInput.value : 'NONE'
        });
    });
    
    // Ensure work_order_id is included in form data
    if (!formData.get('work_order_id')) {
        console.error('Work Order ID is missing from form data!');
        console.log('Available form data keys:', Array.from(formData.keys()));
        
        // Try to get work order ID from the hidden input directly
        const workOrderIdInput = document.querySelector('input[name="work_order_id"]');
        if (workOrderIdInput) {
            console.log('Work Order ID from hidden input:', workOrderIdInput.value);
            formData.append('work_order_id', workOrderIdInput.value);
        } else {
            console.error('Work Order ID hidden input not found!');
        }
    }

    const submitBtn = $(this).find('button[type="submit"]');
    const originalText = submitBtn.html();
    submitBtn.html('<span class="spinner-border spinner-border-sm"></span> Saving...').prop('disabled', true);
    $('#errorMessage').hide();
    $('#workOrderUpdateMessage').hide();

    // Debug: Log all form data being sent
    console.log('All form data being sent:');
    for (let [key, value] of formData.entries()) {
        console.log(`${key}: ${value}`);
    }

    fetch('api/update_work_order.php', {
        method: 'POST',
        body: formData
    })
    .then(response => {
        return response.json().then(data => {
            if (!response.ok) {
                // Server returned an error status, but we have the error message in data
                throw new Error(data.message || `Server error (${response.status})`);
            }
            return data;
        });
    })
    .then(data => {
        if (data.success) {
            // Check if defects were added
            const hasDefects = document.querySelectorAll('#defectsContainer .defect-entry').length > 0;
            
            // Show success message using SweetAlert2
            Swal.fire({
                icon: 'success',
                title: 'Work Order Updated',
                text: `Work Order ${data.work_order_number || workOrderData.work_order_number} has been updated successfully.${!hasDefects ? ' You can add defects, repair items, and assign mechanics later.' : ''}`,
                timer: 3000,
                showConfirmButton: false
            }).then(() => {
                // Redirect after alert is closed
                window.location.href = 'work_order_view.php?id=' + (data.work_order_id || workOrderData.work_order_id);
            });
        } else {
            throw new Error(data.message || 'Failed to update work order. Please try again.');
        }
    })
    .catch(error => {
        // Show the actual error message from the server
        const errorMsg = error.message || 'An unexpected error occurred. Please try again.';
        
        // Use SweetAlert2 for error message
        Swal.fire({
            icon: 'error',
            title: 'Error',
            text: errorMsg
        });
    })
    .finally(() => {
        submitBtn.html(originalText).prop('disabled', false);
    });
});

// Form validation
(function () {
    'use strict'

    // Fetch all forms we want to apply custom validation to
    const forms = document.querySelectorAll('.needs-validation');

    // Loop over them and prevent submission
    Array.prototype.slice.call(forms).forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (!form.checkValidity()) {
                event.preventDefault();
                event.stopPropagation();
                
                // Find the first invalid element and scroll to it
                const firstInvalid = form.querySelector(':invalid');
                if (firstInvalid) {
                        firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    firstInvalid.focus();
                }
            }
            form.classList.add('was-validated');
        }, false);
    });

    // Custom validation for Select2
    $('#customerSelect, #vehicleSelect').on('change', function() {
        if ($(this).val()) {
            $(this).removeClass('is-invalid').addClass('is-valid');
        } else {
            $(this).removeClass('is-valid').addClass('is-invalid');
        }
    });
})();


// Function to remove a mechanic assignment and update the counter
function removeMechanicAssignment(repairItemId, defectKey, index) {
    const assignmentElement = document.getElementById(`assignment-${repairItemId}-${defectKey}-${index}`);
    if (!assignmentElement) return;
    
    const container = assignmentElement.closest('.mechanic-assignments-list');
    assignmentElement.remove();
    
    // Update the mechanic count label in the card header
    const card = container.closest('.repair-item-assignment');
    const remainingCount = container.querySelectorAll('.mechanic-assignment').length;
    const mechanicLabel = remainingCount > 1 ? `(${remainingCount} mechanics)` : '';
    const headerLabel = card.querySelector('h6.text-primary');
    
    if (headerLabel) {
        // Extract the repair item name and update with the new mechanic count
        const repairItemName = headerLabel.textContent.split('Repair Item:')[1].split('(')[0].trim();
        headerLabel.innerHTML = `Repair Item: ${repairItemName} ${mechanicLabel}`;
    }
    
    // Renumber the remaining mechanic labels
    const assignments = container.querySelectorAll('.mechanic-assignment');
    assignments.forEach((assignment, newIndex) => {
        const mechanicLabel = assignment.querySelector('.form-label');
        if (mechanicLabel) {
            mechanicLabel.innerHTML = `<i class="bi bi-person-badge"></i> Mechanic ${newIndex + 1}`;
        }
    });
    
    // Save current assignments after removal
    saveCurrentAssignments();
}

// Function to clean up empty mechanic assignments
function cleanupEmptyAssignments() {
    $('.mechanic-assignment').each(function() {
        const mechanicSelect = $(this).find('.mechanic-select');
        const baySelect = $(this).find('.bay-select');
        const startTime = $(this).find('.start-time');
        const endTime = $(this).find('.end-time');
        
        // If all fields are empty, remove the assignment
        if (!mechanicSelect.val() && !baySelect.val() && !startTime.val() && !endTime.val()) {
            $(this).remove();
        }
    });
}

// Defect Catalog Data Structure
let defectCatalogData = {
    items: [],
    currentPage: 1,
    totalPages: 1,
    perPage: 10,
    search: '',
    vehicleType: ''
};

// Function to show defect catalog modal
function showDefectCatalog() {
    const selectedVehicleId = $('#vehicleSelect').val();
    if (!selectedVehicleId) {
        Swal.fire({
            title: 'Vehicle Required',
            text: 'Please select a vehicle first before adding defects from catalog',
            icon: 'warning'
        });
        return;
    }
    
    // Get the vehicle type ID for the selected vehicle and set it as the filter
    const selectedVehicle = phpData.vehicles.find(v => v.vehicle_id == selectedVehicleId);
    console.log('Selected Vehicle ID:', selectedVehicleId);
    console.log('Selected Vehicle:', selectedVehicle);
    console.log('Available Vehicles:', phpData.vehicles);
    
    if (selectedVehicle && selectedVehicle.vehicle_type_id) {
        defectCatalogData.vehicleType = selectedVehicle.vehicle_type_id;
        console.log('Setting vehicle type filter to:', selectedVehicle.vehicle_type_id);
        console.log('Vehicle Type Name:', selectedVehicle.vehicle_type_name);
    } else {
        // Try to find the vehicle in allVehicles as fallback
        const fallbackVehicle = phpData.allVehicles.find(v => v.vehicle_id == selectedVehicleId);
        if (fallbackVehicle && fallbackVehicle.vehicle_type_id) {
            defectCatalogData.vehicleType = fallbackVehicle.vehicle_type_id;
            console.log('Found vehicle in fallback, setting vehicle type filter to:', fallbackVehicle.vehicle_type_id);
        } else {
            defectCatalogData.vehicleType = '';
            console.log('No vehicle type found, clearing filter');
        }
    }
    
    // Reset search and pagination, load first page
    defectCatalogData.search = '';
    defectCatalogData.currentPage = 1;
    loadDefectCatalog();
    
    // Open the modal
    const modal = new bootstrap.Modal(document.getElementById('defectCatalogModal'));
    modal.show();
    
    // Refresh catalog display to show current used states
    setTimeout(() => {
        renderDefectCatalog();
    }, 100);
}

// Function to load defect catalog data
function loadDefectCatalog() {
    const tableBody = document.getElementById('defectCatalogTableBody');
    
    // Show loading indicator
    tableBody.innerHTML = `
        <tr>
            <td colspan="4" class="text-center py-4">
                <div class="spinner-border text-primary" role="status">
                    <span class="visually-hidden">Loading...</span>
                </div>
                <p class="mt-2">Loading defect catalog...</p>
            </td>
        </tr>`;
    
    // Build URL with filters - use relative path to avoid origin issues
    let url = 'defect_catalog.php?';
    const params = new URLSearchParams();
    params.append('page', defectCatalogData.currentPage);
    params.append('per_page', defectCatalogData.perPage);
    
    if (defectCatalogData.search) {
        params.append('search', defectCatalogData.search);
    }
    
    if (defectCatalogData.vehicleType) {
        params.append('vehicle_type', defectCatalogData.vehicleType.toString());
    }
    
    url += params.toString();
    
    // Log the URL for debugging
    console.log('Fetching from URL:', url);
    console.log('Vehicle Type Filter:', defectCatalogData.vehicleType);
    console.log('Search Filter:', defectCatalogData.search);
    
    // Fetch data from server
    fetch(url, {
        method: 'GET',
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'Accept': 'application/json'
        },
        credentials: 'same-origin'
    })
    .then(response => {
        if (!response.ok) {
            throw new Error(`HTTP error! Status: ${response.status}`);
        }
        return response.json();
    })
    .then(data => {
        console.log('Received data:', data);
        if (!data.defect_types) {
            throw new Error('Invalid response format: missing defect_types');
        }
        
        defectCatalogData.items = data.defect_types;
        defectCatalogData.currentPage = data.pagination.currentPage;
        defectCatalogData.totalPages = data.pagination.totalPages;
        
        renderDefectCatalog();
        updateCatalogPagination();
    })
    .catch(error => {
        tableBody.innerHTML = `
            <tr>
                <td colspan="4" class="text-center py-4 text-danger">
                    <i class="bi bi-exclamation-triangle fs-1"></i>
                    <p class="mt-3">Error loading defect catalog. Please try again.</p>
                    <p class="small text-muted">Error details: ${error.message}</p>
                </td>
            </tr>`;
    });
}

// Function to render defect catalog table
function renderDefectCatalog() {
    const tableBody = document.getElementById('defectCatalogTableBody');
    tableBody.innerHTML = '';
    
    if (defectCatalogData.items.length === 0) {
        tableBody.innerHTML = `
            <tr>
                <td colspan="4" class="text-center py-4">
                    <i class="bi bi-journal-x fs-1 text-muted"></i>
                    <p class="mt-3">No defect types found matching your criteria.</p>
                </td>
            </tr>`;
        return;
    }
    
    defectCatalogData.items.forEach(item => {
        const isUsed = usedDefectTypes.has(item.defect_type_id);
        const row = document.createElement('tr');
        
        if (isUsed) {
            row.classList.add('table-secondary');
        }
        
        row.innerHTML = `
            <td>
                <input type="checkbox" class="form-check-input catalog-defect-checkbox" 
                       value="${item.defect_type_id}" 
                       data-defect-type='${JSON.stringify(item)}'
                       ${isUsed ? 'disabled' : ''}>
            </td>
            <td ${isUsed ? 'class="text-decoration-line-through text-muted"' : ''}>${escapeHtml(item.name)}</td>
            <td ${isUsed ? 'class="text-decoration-line-through text-muted"' : ''}>${escapeHtml(item.description)}</td>
            <td ${isUsed ? 'class="text-decoration-line-through text-muted"' : ''}>${escapeHtml(item.vehicle_types || 'All')}</td>
        `;
        tableBody.appendChild(row);
    });
}

// Function to update catalog pagination
function updateCatalogPagination() {
    const startItem = (defectCatalogData.currentPage - 1) * defectCatalogData.perPage + 1;
    const endItem = Math.min(defectCatalogData.currentPage * defectCatalogData.perPage, defectCatalogData.totalPages * defectCatalogData.perPage);
    const totalItems = defectCatalogData.totalPages * defectCatalogData.perPage;
    
    document.getElementById('catalogPaginationInfo').textContent = `${startItem}-${endItem} of ${totalItems} items`;
    
    // Update pagination buttons
    document.getElementById('catalogPrevPage').disabled = defectCatalogData.currentPage <= 1;
    document.getElementById('catalogNextPage').disabled = defectCatalogData.currentPage >= defectCatalogData.totalPages;
}

// Function to add selected catalog defects
function addSelectedCatalogDefects() {
    const selectedCheckboxes = document.querySelectorAll('.catalog-defect-checkbox:checked');
    
    if (selectedCheckboxes.length === 0) {
        Swal.fire({
            title: 'No Defects Selected',
            text: 'Please select at least one defect from the catalog',
            icon: 'warning'
        });
        return;
    }
    
    // Check for already used defect types and names
    const alreadyUsedDefects = [];
    selectedCheckboxes.forEach(checkbox => {
        const defectTypeId = checkbox.value;
        const defectType = JSON.parse(checkbox.dataset.defectType);
        
        // Check by defect type ID (for catalog defects)
        if (usedDefectTypes.has(parseInt(defectTypeId))) {
            alreadyUsedDefects.push(defectType.name);
        }
        
        // Check by defect name (for any defect with same name)
        if (usedDefectNames.has(defectType.name.toLowerCase().trim())) {
            if (!alreadyUsedDefects.includes(defectType.name)) {
                alreadyUsedDefects.push(defectType.name);
            }
        }
    });
    
    if (alreadyUsedDefects.length > 0) {
        Swal.fire({
            title: 'Defect Already Used',
            text: `The following defects are already added to this work order: ${alreadyUsedDefects.join(', ')}`,
            icon: 'warning'
        });
        return;
    }
    
    // Create defects from catalog items with improved handling
    console.log('Selected checkboxes:', selectedCheckboxes);
    console.log('First checkbox dataset:', selectedCheckboxes[0]?.dataset);
    
    const defectTypes = Array.from(selectedCheckboxes).map(checkbox => {
        const defectData = JSON.parse(checkbox.dataset.defectType);
        console.log('Parsed defect data from checkbox:', defectData);
        return defectData;
    });
    
    // Debug: Log the parsed defect types
    console.log('Parsed defect types from checkboxes:', defectTypes);
    
    // Get work order ID and vehicle ID
    const workOrderId = document.querySelector('input[name="work_order_id"]').value;
    const selectedVehicleId = $('#vehicleSelect').val();
    
    if (!workOrderId || !selectedVehicleId) {
        Swal.fire({
            title: 'Missing Information',
            text: 'Work order ID or vehicle ID is missing',
            icon: 'error'
        });
        return;
    }
    
    // Create defects from catalog using the new API
    let createdCount = 0;
    const totalDefects = defectTypes.length;
    
    defectTypes.forEach((defectType, index) => {
        setTimeout(() => {
            // Create form data for API
            const formData = new FormData();
            formData.append('work_order_id', workOrderId);
            formData.append('vehicle_id', selectedVehicleId);
            formData.append('defect_type_id', defectType.defect_type_id);
            formData.append('status', 'Open');

            // Call the new API
            fetch('./api/create_defect_from_catalog_workorder_edit.php', {
                method: 'POST',
                body: formData,
                credentials: 'same-origin'
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Add the new defect to the container
            const newDefect = {
                        defect_id: data.data.defect_id,
                name: defectType.name,
                description: defectType.description,
                        vehicle_id: selectedVehicleId,
                status: 'Open',
                        work_order_id: workOrderId,
                source: 'catalog',
                defect_type_id: defectType.defect_type_id
            };
            
                    addDefectToContainer(newDefect, true);
                    
                    // Track this defect type as used
                    usedDefectTypes.add(defectType.defect_type_id);
                    
                    // Track this defect name as used
                    usedDefectNames.add(defectType.name.toLowerCase().trim());
                    
                    createdCount++;
            
            // Uncheck the checkbox
            const checkbox = Array.from(selectedCheckboxes).find(cb => 
                JSON.parse(cb.dataset.defectType).defect_type_id === defectType.defect_type_id
            );
            if (checkbox) checkbox.checked = false;
                    
                    // If this is the last defect, show completion message
                    if (createdCount === totalDefects) {
    setTimeout(() => {
        updateDefectRepairItems();
            Swal.fire({
                icon: 'success',
                                title: 'Defects Created',
                                text: `Successfully created ${createdCount} defect(s) from catalog`,
                timer: 2000,
                showConfirmButton: false
            });
                        }, 100);
                    }
                } else {
                    // Failed to create defect - handled silently
                }
            })
            .catch(error => {
                // Error creating defect - handled silently
            });
        }, index * 100); // 100ms delay between each API call
    });
    
    // Close modal
    const modal = bootstrap.Modal.getInstance(document.getElementById('defectCatalogModal'));
    modal.hide();
}

// Function to add a defect from catalog (DEPRECATED - now using addDefectToContainer)
// This function is kept for backward compatibility but should not be used
function addDefectFromCatalog(defectData) {
    console.warn('addDefectFromCatalog is deprecated. Use addDefectToContainer instead.');
    
    // Create a new defect object and use the standard container function
    const newDefect = {
        name: defectData.name,
        description: defectData.description,
        status: 'Open',
        source: 'catalog',
        defect_type_id: defectData.defect_type_id
    };
    
    addDefectToContainer(newDefect, false);
    

}

// Helper function to escape HTML
function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
} 