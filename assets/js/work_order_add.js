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

// Store data passed from PHP for dynamic updates
const vehicles = phpData.vehicles || [];
const repairItems = phpData.repairItems || [];
const mechanics = phpData.mechanics || [];
const repairBays = phpData.repairBays || [];
const existingDefects = phpData.existingDefects || [];
const customerVehicleCounts = phpData.customerVehicleCounts || {};
const vehicleLastService = phpData.vehicleLastService || {};
let selectedDefects = new Set();
let savedAssignments = new Map(); // Store assignments data
let savedRepairItemSelections = new Map();
let usedDefectTypes = new Set(); // Track used defect types to prevent duplicates

// Variables for defect catalog
let defectCatalogData = {
    items: [],
    currentPage: 1,
    totalPages: 1,
    perPage: 10,
    search: '',
    vehicleType: ''
};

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

// Filter vehicles based on selected customer
$('#customerSelect').change(function() {
    var selectedCustomerId = $(this).val();
    var vehicleSelect = $('#vehicleSelect');
    
    // Clear current selection
    vehicleSelect.val('').trigger('change');
    
    // Remove all options except the placeholder
    vehicleSelect.find('option').remove();
    
    // Add default option
    vehicleSelect.append($('<option>', {
        value: '',
        text: '-- Select --'
    }));
    
    // If a customer is selected, add their vehicles and enable the dropdown
    if (selectedCustomerId) {
        // Enable vehicle dropdown
        vehicleSelect.prop('disabled', false);
        
        // Filter vehicles for this customer
        const customerVehicles = vehicles.filter(vehicle => 
            vehicle.customer_id.toString() === selectedCustomerId
        );
        
        if (customerVehicles.length > 0) {
            // Add the vehicles to the dropdown
            customerVehicles.forEach(vehicle => {
                vehicleSelect.append($('<option>', {
                    value: vehicle.vehicle_id,
                    text: `${vehicle.unit_number} - ${vehicle.year} ${vehicle.make} ${vehicle.model} ${vehicle.trim || 'N/A'}`,
                    'data-vehicle-type-id': vehicle.vehicle_type_id
                }));
            });
        }

        // Show vehicle count for this customer
        const vehicleCount = customerVehicleCounts[selectedCustomerId] || 0;
        $('#customerFeedback').text(`Selected customer has ${vehicleCount} vehicles in fleet`);
    } else {
        // If no customer selected, disable the vehicle dropdown
        vehicleSelect.prop('disabled', true);
        $('#customerFeedback').text('');
    }
    
    // Refresh Select2
    vehicleSelect.trigger('change');
});

// Add vehicle last service date information
$('#vehicleSelect').change(function() {
    var selectedVehicleId = $(this).val();
    
    if (selectedVehicleId) {
        // Check if we have service history
        const lastServiceDate = vehicleLastService[selectedVehicleId];
        if (lastServiceDate) {
            const formattedDate = new Date(lastServiceDate).toLocaleDateString();
            $('#vehicleFeedback').text(`Last serviced: ${formattedDate}`);
        } else {
            $('#vehicleFeedback').text('No previous service history');
        }
    } else {
        $('#vehicleFeedback').text('');
    }
});

function showExistingDefects() {
    const selectedVehicleId = $('#vehicleSelect').val();
    if (!selectedVehicleId) {
        Swal.fire({
            title: 'Vehicle Required',
            text: 'Please select a vehicle first before adding defects',
            icon: 'warning'
        });
        return;
    }

    // Reset all checkboxes and make all rows visible first
    const defectCheckboxes = $('#existingDefectsModal input[type="checkbox"]');
    defectCheckboxes.prop('checked', false);
    defectCheckboxes.closest('tr').show();
    
    // Hide rows that don't match the vehicle
    let visibleRows = 0;
    defectCheckboxes.each(function() {
        const defectData = $(this).data('defect');
        
        // Check if this defect is already on the form
        const defectId = $(this).data('defectId');
        const isAlreadyOnForm = defectId ? $('#defectsContainer .defect-entry[data-defect-id="' + defectId + '"]').length > 0 : false;
        
        // Only show defects for the selected vehicle that aren't already on the form
        if (defectData && defectData.vehicle_id == selectedVehicleId && !isAlreadyOnForm) {
            $(this).closest('tr').show();
            visibleRows++;
        } else {
            $(this).closest('tr').hide();
        }
    });

    // Show message if no defects found
    const noDefectsMessage = $('#noDefectsMessage');
    if (visibleRows === 0) {
        if (noDefectsMessage.length === 0) {
            $('#existingDefectsModal .table-responsive').append(
                '<div id="noDefectsMessage" class="alert alert-info mt-3 mb-0">' +
                'No open defects found for this vehicle.' +
                '</div>'
            );
        } else {
            noDefectsMessage.show();
        }
    } else {
        noDefectsMessage.hide();
    }

    const modal = new bootstrap.Modal(document.getElementById('existingDefectsModal'));
    modal.show();
}

function addSelectedDefects() {
    const checkboxes = document.querySelectorAll('#existingDefectsModal input[type="checkbox"]:checked');
    
    // Track which defects we're about to add
    const defectsToAdd = [];
    
    checkboxes.forEach(checkbox => {
        // Get a clean copy of the defect data
        const defect = JSON.parse(checkbox.dataset.defect);
        
        // Clear any linked repair items to prevent auto-selection from previous
        defect.linked_repair_items = null;
        
        // Reset the work_order_id to ensure defect gets assigned to the new work order
        // This is especially important for defects from cancelled work orders
        defect.work_order_id = null;
        
        const isAlreadyOnForm = $('#defectsContainer .defect-entry[data-defect-id="' + defect.defect_id + '"]').length > 0;

        if (!isAlreadyOnForm) {
            defectsToAdd.push(defect);
        }
        
        // Uncheck the checkbox after processing (whether added or skipped)
        checkbox.checked = false;
    });
    
    // Now add the defects and ensure each one gets a clean start
    defectsToAdd.forEach(defect => {
        addDefectToContainer(defect, true);
        
        // Make sure we don't have any saved selections for this defect
        // This prevents auto-selecting repair items from a previously removed defect
        const defectKey = defect.defect_id;
        const selectName = `defect_repair_items[${defectKey}][]`;
        if (savedRepairItemSelections.has(selectName)) {
            savedRepairItemSelections.delete(selectName);
        }
    });
    
    bootstrap.Modal.getInstance(document.getElementById('existingDefectsModal')).hide();
    updateDefectRepairItems(); // Update repair items after adding defects
}

// Function to open new defect modal with validation
function openNewDefectModal() {
    const selectedVehicleId = $('#vehicleSelect').val();
    if (!selectedVehicleId) {
        Swal.fire({
            title: 'Vehicle Required',
            text: 'Please select a vehicle first before adding defects',
            icon: 'warning'
        });
        return;
    }
    
    // Open the modal
    const modal = new bootstrap.Modal(document.getElementById('newDefectModal'));
    modal.show();
}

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
    const selectedVehicle = vehicles.find(v => v.vehicle_id == selectedVehicleId);
    console.log('Selected Vehicle ID:', selectedVehicleId);
    console.log('Selected Vehicle:', selectedVehicle);
    console.log('Available Vehicles:', vehicles);
    
    if (selectedVehicle && selectedVehicle.vehicle_type_id) {
        defectCatalogData.vehicleType = selectedVehicle.vehicle_type_id;
        console.log('Setting vehicle type filter to:', selectedVehicle.vehicle_type_id);
        console.log('Vehicle Type Name:', selectedVehicle.vehicle_type_name);
    } else {
        defectCatalogData.vehicleType = '';
        console.log('No vehicle type found, clearing filter');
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
            <td ${isUsed ? 'class="text-decoration-line-through text-muted"' : ''}>${escapeHtml(item.vehicle_types || 'All Types')}</td>
        `;
        tableBody.appendChild(row);
    });
}

// Function to update catalog pagination controls
function updateCatalogPagination() {
    const paginationInfo = document.getElementById('catalogPaginationInfo');
    const prevPageBtn = document.getElementById('catalogPrevPage');
    const nextPageBtn = document.getElementById('catalogNextPage');
    
    // Update pagination info text
    const start = (defectCatalogData.currentPage - 1) * defectCatalogData.perPage + 1;
    const end = Math.min(start + defectCatalogData.perPage - 1, defectCatalogData.items.length);
    const total = defectCatalogData.items.length;
    
    paginationInfo.textContent = `${start}-${end} of ${total} items`;
    
    // Update button states
    prevPageBtn.disabled = defectCatalogData.currentPage <= 1;
    nextPageBtn.disabled = defectCatalogData.currentPage >= defectCatalogData.totalPages;
}

// Function to add selected defects from catalog
function addSelectedCatalogDefects() {
    const selectedVehicleId = $('#vehicleSelect').val();
    if (!selectedVehicleId) {
        Swal.fire({
            title: 'Vehicle Required',
            text: 'Please select a vehicle first before adding defects',
            icon: 'warning'
        });
        return;
    }
    
    const checkboxes = document.querySelectorAll('.catalog-defect-checkbox:checked');
    if (checkboxes.length === 0) {
        Swal.fire({
            title: 'No Selection',
            text: 'Please select at least one defect from the catalog',
            icon: 'info'
        });
        return;
    }
    
    // Check for already used defect types
    const alreadyUsedDefects = [];
    checkboxes.forEach(checkbox => {
        const defectTypeId = checkbox.value;
        if (usedDefectTypes.has(defectTypeId)) {
            const defectType = JSON.parse(checkbox.dataset.defectType);
            alreadyUsedDefects.push(defectType.name);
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
    const defectTypes = Array.from(checkboxes).map(checkbox => JSON.parse(checkbox.dataset.defectType));
    
    // Add defects one by one with a small delay to ensure unique keys
    defectTypes.forEach((defectType, index) => {
        setTimeout(() => {
            // Create a new defect object
            const newDefect = {
                name: defectType.name,
                description: defectType.description,
                vehicle_id: selectedVehicleId,
                status: 'Open',
                source: 'catalog',
                defect_type_id: defectType.defect_type_id
            };
            
            // Add to the container
            addDefectToContainer(newDefect, false, true);
            
            // Track this defect type as used
            usedDefectTypes.add(defectType.defect_type_id);
            
            // Uncheck the checkbox
            const checkbox = Array.from(checkboxes).find(cb => 
                JSON.parse(cb.dataset.defectType).defect_type_id === defectType.defect_type_id
            );
            if (checkbox) checkbox.checked = false;
        }, index * 10); // 10ms delay between each defect addition
    });
    
    // Close modal and update UI
    bootstrap.Modal.getInstance(document.getElementById('defectCatalogModal')).hide();
    
    // Wait for all defects to be added, then update UI
    setTimeout(() => {
        updateDefectRepairItems();
        
        // Debug: Log the number of defects added
        const defectCount = document.querySelectorAll('#defectsContainer .defect-entry').length;
        console.log(`Added ${defectTypes.length} defects from catalog. Total defects in container: ${defectCount}`);
        
        // Show confirmation to user
        if (defectTypes.length > 0) {
            Swal.fire({
                icon: 'success',
                title: 'Defects Added',
                text: `Successfully added ${defectTypes.length} defect(s) from the catalog`,
                timer: 2000,
                showConfirmButton: false
            });
        }
    }, (defectTypes.length * 10) + 100); // Wait for all defects to be added
}

// Helper function to escape HTML
function escapeHtml(str) {
    if (!str) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

// Handle new defect form submission
$(document).ready(function() {
    // Reset form when modal is opened
    $('#newDefectModal').on('show.bs.modal', function() {
        document.getElementById('newDefectForm').reset();
        document.getElementById('new_defect_status').value = 'Open';
        
        // Auto-set the current vehicle if one is selected in the main form
        const selectedVehicleId = $('#vehicleSelect').val();
        const selectedVehicleText = $('#vehicleSelect option:selected').text();
        
        if (selectedVehicleId && selectedVehicleText !== '-- Select --') {
            // Set the hidden field value
            $('#new_defect_vehicle_id').val(selectedVehicleId);
            // Set the display field text
            $('#new_defect_vehicle_display').val(selectedVehicleText);
        } else {
            // Clear fields if no vehicle selected
            $('#new_defect_vehicle_id').val('');
            $('#new_defect_vehicle_display').val('Please select a vehicle in the main form first');
        }
    });

    // Form submission handling
    $('#newDefectForm').on('submit', function(e) {
        e.preventDefault();
        
        const formData = new FormData(this);
        const data = {};
        formData.forEach((value, key) => {
            data[key] = value;
        });
        
        // Always set status to "Open" for new defects
        data.status = 'Open';
        
        // Show loading state
        const submitButton = this.querySelector('button[type="submit"]');
        const originalText = submitButton.innerHTML;
        submitButton.disabled = true;
        submitButton.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Saving...';

        fetch('./api/add_defect.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify(data),
            credentials: 'same-origin'
        })
        .then(response => response.json().then(data => {
            if (!response.ok) {
                throw new Error(data.message || `Server error: ${response.status}`);
            }
            return data;
        }))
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
                    name: document.getElementById('new_defect_name').value,
                    description: document.getElementById('new_defect_description').value,
                    vehicle_id: document.getElementById('new_defect_vehicle_id').value,
                    status: 'Open'
                };
                
                addDefectToContainer(newDefect, true);
                updateDefectRepairItems();
                
                // Close modal
                bootstrap.Modal.getInstance(document.getElementById('newDefectModal')).hide();
                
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

function addDefectToContainer(defect, isExisting = false, fromCatalog = false) {
    const container = document.getElementById('defectsContainer');
    const defectId = isExisting ? defect.defect_id : null;
    // Use a more reliable unique key generation to prevent conflicts
    const uniqueKey = isExisting ? defect.defect_id : 'new_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
    const defectTypeId = fromCatalog ? defect.defect_type_id : null;
    
    let sourceBadge = '';
    
    const template = `
        <div class="defect-entry row align-items-center py-2 border-bottom mx-0" 
             data-defect-id="${defectId}" 
             data-key="${uniqueKey}" 
             data-defect-type-id="${defectTypeId || ''}" 
             data-from-catalog="${fromCatalog ? 'true' : 'false'}">
            <div class="col-5">
                <div class="d-flex align-items-center">
                    <input type="text" class="form-control form-control-sm" name="defects[${uniqueKey}][name]" 
                           value="${isExisting || fromCatalog ? escapeHtml(defect.name) : ''}" 
                           ${isExisting || fromCatalog ? 'readonly' : ''} required>
                    ${sourceBadge}
                </div>
                ${isExisting ? `<input type="hidden" name="defects[${uniqueKey}][defect_id]" value="${defectId}">` : ''}
                ${fromCatalog ? `<input type="hidden" name="defects[${uniqueKey}][defect_type_id]" value="${defectTypeId}">` : ''}
                ${fromCatalog ? `<input type="hidden" name="defects[${uniqueKey}][from_catalog]" value="1">` : ''}
            </div>
            <div class="col-5">
                <textarea class="form-control form-control-sm" name="defects[${uniqueKey}][description]" 
                      rows="1" ${isExisting || fromCatalog ? 'readonly' : ''} required>${isExisting || fromCatalog ? escapeHtml(defect.description) : ''}</textarea>
            </div>
            <div class="col-2 text-center">
                <button type="button" class="btn btn-sm btn-outline-danger" 
                        onclick="removeDefectEntry(this)">
                <i class="bi bi-trash"></i>
                </button>
                ${isExisting && defect.linked_repair_items ? `
                    <small class="d-block mt-1 text-info">
                        <i class="bi bi-info-circle"></i> Has items
                    </small>
                ` : ''}
            </div>
        </div>
    `;
    container.insertAdjacentHTML('beforeend', template);
}

function addDefectEntry() {
    addDefectToContainer({}, false);
    updateDefectRepairItems();
}

function removeDefectEntry(buttonElement) {
    const defectEntry = buttonElement.closest('.defect-entry');
    const defectKey = defectEntry.dataset.key; // This is the unique key (defect_id or new_timestamp)
    const defectId = defectEntry.dataset.defectId; // Get the defect ID if it exists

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
    
    // 4. Free up used defect type if this was from catalog
    const defectTypeId = defectEntry.dataset.defectTypeId;
    const fromCatalog = defectEntry.dataset.fromCatalog === 'true';
    if (fromCatalog && defectTypeId) {
        usedDefectTypes.delete(parseInt(defectTypeId));
        // Re-render catalog to update disabled states
        renderDefectCatalog();
    }

    // 5. Remove the defect entry from the DOM
    defectEntry.remove();

    // 6. Reset the checkbox in the modal if this was an existing defect
    if (defectId) {
        // Find the checkbox for this defect in the modal and uncheck it
        const checkbox = document.querySelector(`#existingDefectsModal input[type="checkbox"][data-defect-id="${defectId}"]`);
        if (checkbox) {
            checkbox.checked = false;
            // Make the row visible again so it can be selected
            const row = checkbox.closest('tr');
            if (row) {
                row.style.display = '';
            }
            
            // IMPORTANT: Also clear any repair item selections from existingDefects data
            // so they don't get auto-loaded when the defect is added again
            const defectData = existingDefects.find(d => d.defect_id == defectId);
            if (defectData) {
                // Clear the linked repair items so they don't get auto-selected next time
                defectData.linked_repair_items = null;
            }
        }
    }

    // 6. Update the UI of subsequent sections
    updateDefectRepairItems();
    updateRepairItemAssignments();
}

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
        const defectKey = entry.dataset.key; // Use unique key instead of defect_id
        const defectName = entry.querySelector(`input[name="defects[${defectKey}][name]"]`).value || "(New Defect)";
        const defectDescription = entry.querySelector(`textarea[name="defects[${defectKey}][description]"]`).value || "(No description)";
        const defectId = entry.dataset.defectId;
        const existingDefect = defectId ? existingDefects.find(d => d.defect_id === defectId) : null;
        const selectName = `defect_repair_items[${defectKey}][]`;
        
        // Get saved selections for this defect
        const savedSelections = savedRepairItemSelections.get(selectName) || [];
        
        // Filter repair items by vehicle type if a vehicle is selected
        let filteredRepairItems = repairItems || [];
        if (selectedVehicleTypeId && repairItems && repairItems.length > 0) {
            filteredRepairItems = repairItems.filter(item => {
                const itemVehicleTypes = item.vehicle_type_ids ? item.vehicle_type_ids.split(',') : [];
                return itemVehicleTypes.includes(selectedVehicleTypeId.toString());
            });
        }
        
        // Check if repair items are available
        const hasRepairItems = filteredRepairItems.length > 0;
        
        html += `
            <div class="defect-card row align-items-center py-3 border-bottom mx-0" data-defect-key="${defectKey}">
                <div class="col-6">
                    <p class="mb-0 fw-bold">${defectName}</p>
                    <p class="mb-0 text-muted small">${defectDescription || 'No description'}</p>
                    </div>
                <div class="col-6">
                                <select class="form-select repair-items-select" name="${selectName}" multiple 
                                        ${!hasRepairItems ? 'disabled="disabled"' : ''}>
                                    ${hasRepairItems ? 
                                        filteredRepairItems.map(item => {
                            // Only use existingDefect.linked_repair_items if we don't have any saved selections
                            // This prevents auto-selecting items from a previously removed and re-added defect
                            const useLinkedItems = savedSelections.length === 0 && 
                                existingDefect && 
                                existingDefect.linked_repair_items;
                                
                            const isSelected = 
                                savedSelections.includes(item.repair_item_id.toString()) ||
                                (useLinkedItems && 
                                 existingDefect.linked_repair_items.split(',').includes(item.repair_item_id.toString()));
                            
                            return `
                                <option value="${item.repair_item_id}" 
                                    ${isSelected ? 'selected' : ''}>
                                    ${item.name} ${item.vehicle_types ? `(${item.vehicle_types})` : ''}
                                </option>
                            `;
                                        }).join('') 
                                    : `<option value="">-- Select --</option>`}
                        </select>
                                ${!hasRepairItems ? `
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

// Function to save current repair item selections
function saveCurrentRepairItemSelections() {
    $('.repair-items-select').each(function() {
        const selectName = $(this).attr('name');
        const selectedValues = $(this).val() || [];
        savedRepairItemSelections.set(selectName, selectedValues);
    });
}

// Add event listeners for defect changes
$(document).ready(function() {
    // When defects are changed, update repair items
    $('#defectsContainer').on('input change', 'input, textarea', function() {
        updateDefectRepairItems();
                });
});

// Handle form submission
$('#workOrderForm').on('submit', function(e) {
    e.preventDefault();
    
    // Use enhanced validation
    if (!validateForm()) {
        return;
    }
    
    // Clean up empty mechanic assignments before submitting
    cleanupEmptyAssignments();
    
    // Update form field names for catalog defects to use actual defect IDs
    updateFormFieldNamesForCatalogDefects();

    const formData = new FormData(this);

    // Debug: Log form data before submission
    console.log('Form submission - Defects data:');
    const defectEntries = document.querySelectorAll('#defectsContainer .defect-entry');
    defectEntries.forEach((entry, index) => {
        const key = entry.dataset.key;
        const nameInput = entry.querySelector(`input[name="defects[${key}][name]"]`);
        const descInput = entry.querySelector(`textarea[name="defects[${key}][description]"]`);
        console.log(`Defect ${index + 1}:`, {
            key: key,
            name: nameInput ? nameInput.value : 'MISSING',
            description: descInput ? descInput.value : 'MISSING',
            fromCatalog: entry.dataset.fromCatalog
        });
    });

    // Show loading state
    const submitBtn = $(this).find('button[type="submit"]');
    const originalText = submitBtn.html();
    submitBtn.html('<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Creating...');
    submitBtn.prop('disabled', true);
    
    // Hide any existing messages
    $('#errorMessage').hide();
    $('#workOrderNumber').hide();

    fetch('api/create_work_order.php', {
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
            
            // Show enhanced success message with next step option
            Swal.fire({
                icon: 'success',
                title: 'Work Order Created',
                text: `Work Order ${data.work_order_number} has been created successfully.${!hasDefects ? ' You can add defects, repair items, and assign mechanics later.' : ''}`,
                showConfirmButton: true,
                confirmButtonText: 'Next: Schedule Work',
                confirmButtonColor: '#6f42c1',
                showCancelButton: true,
                cancelButtonText: 'View Work Order',
                cancelButtonColor: '#6c757d'
            }).then((result) => {
                if (result.isConfirmed) {
                    window.location.href = 'schedule.php?work_order_id=' + data.work_order_id;
                } else if (result.isDismissed) {
                    window.location.href = 'work_order_view.php?id=' + data.work_order_id;
                }
            });
        } else {
            throw new Error(data.message || 'Failed to create work order. Please try again.');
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
        // Restore button state
        submitBtn.html(originalText);
        submitBtn.prop('disabled', false);
    });
});

// Custom validation function to ensure all required data is present
function validateForm() {
    const form = document.getElementById('workOrderForm');
    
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
        defectEntries.forEach((entry, index) => {
            const key = entry.dataset.key;
            const nameInput = entry.querySelector(`input[name="defects[${key}][name]"]`);
            const descInput = entry.querySelector(`textarea[name="defects[${key}][description]"]`);
            
            if (!nameInput || !descInput) {
                console.error(`Defect ${index + 1} missing required inputs`);
                return false;
            }
            
            if (!nameInput.value.trim() || !descInput.value.trim()) {
                Swal.fire({
                    title: 'Defect Information Required',
                    text: `Defect ${index + 1} is missing name or description`,
                    icon: 'warning'
                });
                entry.scrollIntoView({ behavior: 'smooth', block: 'center' });
                return false;
            }
        });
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

function loadVehicleDefects(vehicleId) {
    if (!vehicleId) return;
    
    // Fetch defects for the selected vehicle
    fetch(`api/get_vehicle_defects.php?vehicle_id=${vehicleId}`)
        .then(response => response.json())
        .then(data => {
            const defectsContainer = document.getElementById('defectsContainer');
            let html = '';
            
            // Keep the header row if it exists
            const headerRow = defectsContainer.querySelector('.row.bg-white.fw-bold');
            if (headerRow) {
                html = headerRow.outerHTML;
            }
            
            if (data.defects && data.defects.length > 0) {
                data.defects.forEach(defect => {
                    html += `
                        <div class="defect-entry row align-items-center py-2 border-bottom mx-0" data-defect-id="${defect.defect_id}">
                            <div class="col-5">
                                <input type="text" class="form-control form-control-sm" 
                                                       name="defects[${defect.defect_id}][name]" 
                                                       value="${defect.name}" readonly>
                                                <input type="hidden" name="defects[${defect.defect_id}][defect_id]" 
                                                       value="${defect.defect_id}">
                                            </div>
                            <div class="col-5">
                                <textarea class="form-control form-control-sm" 
                                                          name="defects[${defect.defect_id}][description]" 
                                          rows="1" readonly>${defect.description}</textarea>
                                            </div>
                            <div class="col-2 text-center">
                                <button type="button" class="btn btn-sm btn-outline-danger" 
                                        onclick="this.closest('.defect-entry').remove()">
                                    <i class="bi bi-trash"></i>
                                </button>
                                ${defect.linked_repair_items ? `
                                    <small class="d-block mt-1 text-info">
                                        <i class="bi bi-info-circle"></i> Has items
                                    </small>
                                ` : ''}
                            </div>
                        </div>
                    `;
                });
            } else {
                html += '<div class="alert alert-info mt-2">No open defects found for this vehicle.</div>';
            }
            
            defectsContainer.innerHTML = html;
        })
        .catch(error => {
            Swal.fire({
                icon: 'error',
                title: 'Error',
                text: 'Error loading vehicle defects. Please try again.'
            });
        });
}

function generateRepairItemOptions(vehicleTypeId, linkedRepairItems) {
    return repairItems
        .filter(item => {
            const itemVehicleTypes = item.vehicle_type_ids ? item.vehicle_type_ids.split(',') : [];
            return itemVehicleTypes.includes(vehicleTypeId.toString());
        })
        .map(item => {
            const isLinked = linkedRepairItems && linkedRepairItems.includes(item.repair_item_id.toString());
            return `
                <option value="${item.repair_item_id}" 
                        ${isLinked ? 'selected' : ''}>
                    ${item.name} (${item.estimated_hours} hrs)
                </option>
            `;
        })
        .join('');
}

// Update vehicle selection handler
document.getElementById('vehicleSelect').addEventListener('change', function() {
    loadVehicleDefects(this.value);
    // Also update repair items when vehicle changes
    updateDefectRepairItems();
});

// Function to update repair item assignments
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
        
        let defectName = "(Defect Name Missing)";
        let defectDescription = "(Description Missing)";
        
        if (defectEntry) {
            const nameInput = defectEntry.querySelector(`input[name="defects[${defectKey}][name]"]`);
            const descInput = defectEntry.querySelector(`textarea[name="defects[${defectKey}][description]"]`);
            defectName = nameInput ? nameInput.value.trim() : "(Defect Name Missing)";
            defectDescription = descInput ? descInput.value.trim() : "(Description Missing)";
        } else if (defectCard) {
            // Fallback to the repair items section data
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
                // Use saved assignments if they exist, otherwise default to one empty slot
                const assignmentKey = `${defectKey}_${repairItem.repair_item_id}`;
                const assignmentsToRender = savedAssignments.get(assignmentKey) || [null];
                const mechanicCount = assignmentsToRender.length;
                const mechanicLabel = mechanicCount > 1 ? `(${mechanicCount} mechanics)` : '';
                
                html += `
                    <div class="repair-item-assignment card mb-3" data-repair-item-id="${repairItem.repair_item_id}" data-defect-key="${defectKey}">
                        <div class="card-header bg-light">
                            <div class="row">
                                <div class="col-md-6">
                                    <p class="mb-1 text-warning"><i class="bi bi-exclamation-triangle me-1"></i> <b>Defect:</b> ${defectName}</p>
                                    <p class="mb-0 small text-muted"><b>Description:</b> ${defectDescription}</p>
                                </div>
                                <div class="col-md-6">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <h6 class="mb-0 text-primary"><i class="bi bi-wrench me-1"></i> <b>Repair Item:</b> ${repairItem.name} ${mechanicLabel}</h6>
                                <span class="badge bg-primary">
                                            <i class="bi bi-clock"></i> ${repairItem.estimated_hours || 'N/A'} hours
                                </span>
                                    </div>
                                </div>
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
                                    Estimated duration: ${repairItem.estimated_hours || 'N/A'} hours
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
    savedAssignments.forEach((_, assignmentKey) => {
        const parts = assignmentKey.split('_');
        const repairItemId = parts[parts.length - 1]; // Last part should be repair_item_id
        if (!validRepairItemIds.has(repairItemId)) {
            savedAssignments.delete(assignmentKey);
        }
    });
    
    // Update assignment keys for catalog defects (new_ keys to actual defect IDs)
    updateAssignmentKeysForCatalogDefects();

    if (!hasSelectedRepairItems) {
        container.innerHTML = `<div id="noRepairItemsToAssign" class="text-center py-4 text-muted">
                                <i class="bi bi-person-badge display-4"></i>
                                <p class="mt-3">No repair items available for assignment.</p>
                                <p>Please select repair items in the section above first.</p>
                            </div>`;
    } else {
    container.innerHTML = html;
    }
    
    $('#repairItemAssignments .select2').select2({
        width: '100%',
        placeholder: '-- Select --',
        selectionCssClass: 'select2-standard-height',
        dropdownCssClass: 'select2-standard-dropdown'
    });

    initializeDateTimePickers(document.getElementById('repairItemAssignments'));
}

// Function to update assignment keys for catalog defects
function updateAssignmentKeysForCatalogDefects() {
    const defectEntries = document.querySelectorAll('#defectsContainer .defect-entry');
    const newAssignmentKeys = new Map();
    
    defectEntries.forEach(entry => {
        const defectKey = entry.dataset.defectKey;
        const defectId = entry.querySelector('input[name*="[defect_id]"]')?.value;
        
        if (defectKey && defectId && defectKey.startsWith('new_')) {
            // This is a catalog defect that now has a real defect ID
            const repairItemSelects = entry.querySelectorAll('select[name*="[repair_items]"]');
            
            repairItemSelects.forEach(select => {
                const selectedRepairItems = Array.from(select.selectedOptions).map(option => option.value);
                
                selectedRepairItems.forEach(repairItemId => {
                    const oldKey = `${defectKey}_${repairItemId}`;
                    const newKey = `${defectId}_${repairItemId}`;
                    
                    if (savedAssignments.has(oldKey)) {
                        // Move assignments from old key to new key
                        newAssignmentKeys.set(newKey, savedAssignments.get(oldKey));
                        savedAssignments.delete(oldKey);
                    }
                });
            });
        }
    });
    
    // Add the new keys to savedAssignments
    newAssignmentKeys.forEach((assignments, newKey) => {
        savedAssignments.set(newKey, assignments);
    });
}

// Function to update form field names for catalog defects
function updateFormFieldNamesForCatalogDefects() {
    const defectEntries = document.querySelectorAll('#defectsContainer .defect-entry');
    
    defectEntries.forEach(entry => {
        const defectKey = entry.dataset.defectKey;
        const defectId = entry.querySelector('input[name*="[defect_id]"]')?.value;
        
        if (defectKey && defectId && defectKey.startsWith('new_')) {
            // This is a catalog defect that now has a real defect ID
            // Update all form fields that use the old defectKey to use the actual defectId
            const repairItemSelects = entry.querySelectorAll('select[name*="[repair_items]"]');
            
            repairItemSelects.forEach(select => {
                const selectedRepairItems = Array.from(select.selectedOptions).map(option => option.value);
                
                selectedRepairItems.forEach(repairItemId => {
                    // Update assignment form fields
                    const assignmentFields = document.querySelectorAll(`[name*="assignments[${defectKey}_${repairItemId}]"]`);
                    assignmentFields.forEach(field => {
                        const newName = field.name.replace(`assignments[${defectKey}_${repairItemId}]`, `assignments[${defectId}_${repairItemId}]`);
                        field.name = newName;
                    });
                });
            });
        }
    });
}

// Function to generate mechanic assignment HTML
function generateMechanicAssignmentHTML(repairItemId, defectKey, index, savedData = null) {
    const assignmentKey = `${defectKey}_${repairItemId}`;
    return `
        <div class="mechanic-assignment mb-3 p-2 border rounded" id="assignment-${repairItemId}-${defectKey}-${index}">
            ${index > 0 ? `
                <div class="d-flex justify-content-end mb-2">
                    <button type="button" class="btn btn-outline-danger btn-sm" onclick="removeMechanicAssignment('${repairItemId}', '${defectKey}', '${index}')">
                        <i class="bi bi-trash"></i> Remove This Mechanic
                    </button>
                </div>
            ` : ''}
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">
                        <i class="bi bi-person-badge"></i> Mechanic ${index + 1}
                    </label>
                    <select class="form-select select2 mechanic-select" 
                            name="assignments[${assignmentKey}][mechanics][${index}][mechanic_id]">
                        <option value="">-- Select --</option>
                        ${mechanics.map(mechanic => `
                            <option value="${mechanic.mechanic_id}" 
                                ${savedData && savedData.mechanic_id == mechanic.mechanic_id ? 'selected' : ''}>
                                ${mechanic.name} (${mechanic.specialties || 'No specialties'})
                            </option>
                        `).join('')}
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">
                        <i class="bi bi-building"></i> Bay
                    </label>
                    <select class="form-select select2 bay-select" 
                            name="assignments[${assignmentKey}][mechanics][${index}][bay_id]">
                        <option value="">-- Select --</option>
                        ${repairBays.map(bay => `
                            <option value="${bay.bay_id}"
                                ${savedData && savedData.bay_id == bay.bay_id ? 'selected' : ''}>
                                Bay ${bay.bay_number} - ${bay.bay_name}
                            </option>
                        `).join('')}
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">
                        <i class="bi bi-calendar-event"></i> Start Time
                    </label>
                    <div class="input-group">
                        <input type="text" class="form-control start-time" 
                           name="assignments[${assignmentKey}][mechanics][${index}][start_datetime]" 
                           value="${savedData ? savedData.start_datetime : ''}" placeholder="YYYY-MM-DD HH:MM">
                        <span class="input-group-text"><i class="bi bi-clock"></i></span>
                    </div>
                </div>
                <div class="col-md-6">
                    <label class="form-label">
                        <i class="bi bi-calendar-check"></i> End Time
                    </label>
                    <div class="input-group">
                        <input type="text" class="form-control end-time" 
                           name="assignments[${assignmentKey}][mechanics][${index}][end_datetime]" 
                           value="${savedData ? savedData.end_datetime : ''}" placeholder="YYYY-MM-DD HH:MM">
                        <span class="input-group-text"><i class="bi bi-clock"></i></span>
                    </div>
                </div>
            </div>
        </div>
    `;
}

// Function to save current assignments
function saveCurrentAssignments() {
    document.querySelectorAll('.repair-item-assignment').forEach(card => {
        const repairItemId = card.dataset.repairItemId;
        const defectKey = card.dataset.defectKey;
        const assignmentKey = `${defectKey}_${repairItemId}`;
        const assignments = [];
        
        card.querySelectorAll('.mechanic-assignment').forEach(assignment => {
            assignments.push({
                mechanic_id: assignment.querySelector('.mechanic-select').value,
                bay_id: assignment.querySelector('.bay-select').value,
                start_datetime: assignment.querySelector('.start-time').value,
                end_datetime: assignment.querySelector('.end-time').value
            });
        });
        
        savedAssignments.set(assignmentKey, assignments);
    });
}

// Function to add new mechanic assignment
function addMechanicAssignmentSlot(repairItemId, defectKey) {
    const container = document.querySelector('.mechanic-assignments-list[data-repair-item-id="' + repairItemId + '"][data-defect-key="' + defectKey + '"]');
    const assignmentCount = container.querySelectorAll('.mechanic-assignment').length;
    
    const newAssignmentHTML = generateMechanicAssignmentHTML(repairItemId, defectKey, assignmentCount, null); // Pass null for new empty slot
    container.insertAdjacentHTML('beforeend', newAssignmentHTML);
    
    // Update the mechanic count label in the card header
    const card = container.closest('.repair-item-assignment');
    const newCount = assignmentCount + 1;
    const mechanicLabel = newCount > 1 ? `(${newCount} mechanics)` : '';
    const headerLabel = card.querySelector('.text-primary');
    
    if (headerLabel) {
        // Extract the repair item name and update with the new mechanic count
        const repairItemName = headerLabel.textContent.split('Repair Item:')[1].split('(')[0].trim();
        headerLabel.innerHTML = `<i class="bi bi-wrench me-1"></i> <b>Repair Item:</b> ${repairItemName} ${mechanicLabel}`;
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
    // Find all time inputs
    const startTimeInputs = container.querySelectorAll('.start-time');
    const endTimeInputs = container.querySelectorAll('.end-time');

    // Current date/time
    const now = new Date();
    
    // Configuration for jQuery DateTimePicker
    const commonOptions = {
        format: 'Y-m-d H:i',
        step: 60, // 60 minutes (1 hour) steps
        scrollInput: false,
        theme: 'default',
        todayButton: true,
        closeOnDateSelect: true,
        validateOnBlur: true,
        yearStart: now.getFullYear() - 1,
        yearEnd: now.getFullYear() + 5,
        dayOfWeekStart: 1, // Monday
        timepickerScrollbar: false,
        position: 'bottom'
    };
    
    // Initialize start time pickers if not already initialized
    startTimeInputs.forEach(input => {
        if (!$(input).data('xdsoft_datetimepicker')) {
            $(input).datetimepicker({
                ...commonOptions,
                onShow: function(ct) {
                // Find the corresponding end time input
                const endInput = input.closest('.mechanic-assignment').querySelector('.end-time');
                    if (endInput && $(endInput).val()) {
                        // Set maximum selectable date to end time
                        this.setOptions({
                            maxDate: $(endInput).val() ? $(endInput).val() : false
                        });
                }
            },
            onChangeDateTime: function(dp, $input) {
                const $endTimeInput = $input.closest('.mechanic-assignment').find('.end-time');
                // Always auto-populate if dp (start date) is valid
                if (dp) { 
                    const repairItemId = $input.closest('.repair-item-assignment').data('repair-item-id');
                    if (repairItemId) {
                        const repairItem = repairItems.find(ri => ri.repair_item_id.toString() === repairItemId.toString());
                        if (repairItem && repairItem.estimated_hours) {
                            const estimatedHours = parseFloat(repairItem.estimated_hours);
                            if (!isNaN(estimatedHours)) {
                                const startDate = new Date(dp);
                                const endDate = new Date(startDate.getTime() + estimatedHours * 60 * 60 * 1000);
                                
                                const formattedEndDate = endDate.getFullYear() + '-' +
                                                       String(endDate.getMonth() + 1).padStart(2, '0') + '-' +
                                                       String(endDate.getDate()).padStart(2, '0') + ' ' +
                                                       String(endDate.getHours()).padStart(2, '0') + ':' +
                                                       String(endDate.getMinutes()).padStart(2, '0');
                                $endTimeInput.val(formattedEndDate).trigger('change'); // Update and trigger change for datetimepicker
                            }
                        }
                    }
                }
            }
        });
        }
    });

    // Initialize end time pickers if not already initialized
    endTimeInputs.forEach(input => {
        if (!$(input).data('xdsoft_datetimepicker')) {
            $(input).datetimepicker({
                ...commonOptions,
                onShow: function(ct) {
                // Find the corresponding start time input
                const startInput = input.closest('.mechanic-assignment').querySelector('.start-time');
                    if (startInput && $(startInput).val()) {
                        // Set minimum selectable date to start time
                        this.setOptions({
                            minDate: $(startInput).val() ? $(startInput).val() : false
                        });
                }
            }
        });
        }
    });
    
    // Re-initialize any date-only fields found in the container
    const dateOnlyInputs = container.querySelectorAll('.date-only');
    dateOnlyInputs.forEach(input => {
        if (!$(input).data('xdsoft_datetimepicker')) {
            $(input).datetimepicker({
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
        }
    });
}

// Add event listener for repair item selection changes
document.addEventListener('change', function(e) {
    if (e.target.matches('#defectRepairItems select')) {
            updateRepairItemAssignments();
        }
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

    // Real-time validation clearing for input fields
    $('input[name="current_kms"], input[name="requested_by"], input[name="estimated_completion"]').on('input change', function() {
        const input = this;
        if (input.checkValidity()) {
            input.classList.remove('is-invalid');
            input.classList.add('is-valid');
        } else {
            input.classList.remove('is-valid');
            input.classList.add('is-invalid');
        }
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



// Update mechanic assignments when repair items are changed
$(document).on('change', '.repair-items-select', function() {
    // Update UI when repair items selection changes
    saveCurrentRepairItemSelections();
    updateRepairItemAssignments();
});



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
    const headerLabel = card.querySelector('.text-primary');
    
    if (headerLabel) {
        // Extract the repair item name and update with the new mechanic count
        const repairItemName = headerLabel.textContent.split('Repair Item:')[1].split('(')[0].trim();
        headerLabel.innerHTML = `<i class="bi bi-wrench me-1"></i> <b>Repair Item:</b> ${repairItemName} ${mechanicLabel}`;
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