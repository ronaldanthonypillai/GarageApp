// Initialize Select2
$(document).ready(function() {
    // Ensure moment.js uses the correct timezone consistently
    if (typeof moment !== 'undefined' && moment.tz) {
        moment.tz.setDefault('America/Toronto');
    }
    
    $('.select2').select2({
        width: '100%'
    });

    // Add filter change handlers for board view
    $('#mechanicFilter, #bayFilter, #priorityFilter').on('change', function() {
        const currentView = $('.view-toggle .btn.active').data('view');
        if (currentView === 'board') {
            loadBoardView();
        } else if (currentView === 'calendar') {
            refreshCalendarEvents();
        }
    });

    // Add reset filters functionality
    $('#resetFilters').on('click', function() {
        // Reset Select2 dropdowns
        $('#mechanicFilter, #bayFilter, #priorityFilter').val('').trigger('change');
        
        // Get current view
        const currentView = $('.view-toggle .btn.active').data('view');
        
        if (currentView === 'calendar' && window.scheduleCalendar) {
            // Show all events in calendar by refreshing with no filters
            refreshCalendarEvents();
        } else if (currentView === 'board') {
            // Reload board view
            loadBoardView();
        } else if (currentView === 'timeline') {
            // Reload timeline view
            loadTimelineView();
        }
    });
});

let filterTimeout = null;

// Function to refresh calendar events with current filters
function refreshCalendarEvents() {
    if (!window.scheduleCalendar) return;

    // Clear any pending filter timeout
    if (filterTimeout) clearTimeout(filterTimeout);

    filterTimeout = setTimeout(() => {
        const calendar = window.scheduleCalendar;
        
        // Get filter values
        const mechanicId = $('#mechanicFilter').val();
        const bayId = $('#bayFilter').val();
        const priority = $('#priorityFilter').val();

        // Filter events from window.scheduleData based on current filters
        const allEvents = window.scheduleData || [];
        const filteredEvents = allEvents.filter(event => {
            const props = event.extendedProps || {};
            
            // Filter by mechanic
            if (mechanicId && props.mechanic_id != mechanicId) return false;
            
            // Filter by bay
            if (bayId && props.bay_id != bayId) return false;
            
            // Filter by priority
            if (priority && props.priority != priority) return false;
            
            return true;
        });

        // Clear existing events and add filtered events
        calendar.removeAllEvents();
        calendar.addEventSource(filteredEvents);
    }, 300); // 300ms debounce
}

// Calendar initialization
document.addEventListener('DOMContentLoaded', function() {
    // Ensure Select2 is initialized for any dynamic content if not already handled
    if (typeof $.fn.select2 !== 'undefined') {
        $('.select2').select2({
        width: '100%'
    });
    }

    const calendarEl = document.getElementById('calendar');
    if (!calendarEl) return; // Exit if calendar element doesn't exist

    const calendar = new FullCalendar.Calendar(calendarEl, {
        initialView: 'timeGridWeek',
        timeZone: 'America/Toronto',
        now: moment().tz('America/Toronto').format(),
        headerToolbar: {
            left: 'prev,next today',
            center: 'title',
            right: 'timeGridDay,timeGridWeek,dayGridMonth'
        },
        slotMinTime: '00:00:00',
        slotMaxTime: '24:00:00',
        allDaySlot: false,
        height: 'auto',
        expandRows: true,
        stickyHeaderDates: true,
        nowIndicator: true,
        slotDuration: '01:00:00',
        scrollTime: moment().tz('America/Toronto').format('HH:00:00'),
        editable: true,
        droppable: true,
        eventDurationEditable: true,
        
        events: window.scheduleData || [], // Use window.scheduleData instead of AJAX

        slotLabelFormat: {
            hour: '2-digit',
            minute: '2-digit',
            hour12: false
        },
        eventTimeFormat: { // For consistency on events
            hour: '2-digit',
            minute: '2-digit',
            hour12: false
        },

        eventClick: function(info) {
            const props = info.event.extendedProps;
            const isCompleted = props.work_order_status === 'Completed' || props.assignment_status === 'Completed';
            
            if (isCompleted) {
                showAlert('info', 'Completed work orders cannot be edited');
                return;
            }
            
            showAssignmentModal(props);
        },

        drop: function(info) {
            // Handle drop from unscheduled work panel
            const droppedElement = info.draggedEl;
            const workOrderRepairItemId = $(droppedElement).data('work-order-repair-item-id');
            const workOrderId = $(droppedElement).data('work-order-id');
            
            // Get the dropped time and create schedule data
            // FullCalendar v6 with timeZone: 'America/Toronto' shows Toronto time in the calendar
            // The ISO string is UTC, and we need to interpret it as what the calendar displays
            const dropDateTimeUTC = moment.utc(info.date.toISOString());
            const dropDateTime = moment(dropDateTimeUTC.format('YYYY-MM-DD HH:mm:ss'));
            
            // Fetch the work order repair item data and open modal
            fetchWorkOrderRepairItemData(workOrderRepairItemId, dropDateTime);
            
            // Remove the dragged element from the panel since we're handling this manually
            $(droppedElement).remove();
        },

        eventDrop: function(info) {
            // Check if the event is completed - if so, revert the drop
            const props = info.event.extendedProps;
            const isCompleted = props.work_order_status === 'Completed' || props.assignment_status === 'Completed';
            
            if (isCompleted) {
                info.revert();
                showAlert('warning', 'Cannot move completed work orders');
                return;
            }
            
            // Add a small delay to batch operations
            clearTimeout(window.dragTimeout);
            window.dragTimeout = setTimeout(() => {
                handleEventUpdate(info.event, calendar, info.revert);
                // Force immediate visual update for all views
                setTimeout(() => {
                    updateMonthViewEvent(info.event, calendar);
                }, 100);
            }, 50);
        },

        eventResize: function(info) {
            // Check if the event is completed - if so, revert the resize
            const props = info.event.extendedProps;
            const isCompleted = props.work_order_status === 'Completed' || props.assignment_status === 'Completed';
            
            if (isCompleted) {
                info.revert();
                showAlert('warning', 'Cannot resize completed work orders');
                return;
            }
            
            // Add a small delay to batch operations
            clearTimeout(window.resizeTimeout);
            window.resizeTimeout = setTimeout(() => {
                handleEventUpdate(info.event, calendar, info.revert);
                // Force immediate visual update for all views
                setTimeout(() => {
                    updateMonthViewEvent(info.event, calendar);
                }, 100);
            }, 50);
        },
        
        // Event for any changes to events - helps with dynamic color updates
        eventChange: function(info) {
            // Keep this handler for any edge cases, but we now update colors immediately in handleEventUpdate
            // No need to debounce or check view type since we're now handling updates directly
        },
        
        // FullCalendar v6 uses eventContent instead of eventContent callback
        eventContent: function(arg) {
            const event = arg.event;
            const props = event.extendedProps;
            const viewType = calendar.view.type;

            // For month view, use compact layout
            if (viewType === 'dayGridMonth') {
                const workOrderNumber = props.work_order_number;
                const repairItemName = props.repair_item_name;
                const unitNumber = props.unit_number;
                const mechanicName = props.mechanic_name ? props.mechanic_name.split(',')[0] : 'Unassigned';
                const bayNumber = props.bay_number ? `Bay ${props.bay_number}` : 'No Bay';
                
                return {
                    html: `
                        <div class="compact-event">
                            <div class="event-title">${workOrderNumber} • ${repairItemName}</div>
                            <div class="event-details">Unit ${unitNumber} • ${mechanicName} • ${bayNumber}</div>
                        </div>
                    `
                };
            }

            // For other views, keep the existing detailed layout
            const titleText = event.title || `${props.work_order_number} - ${props.repair_item_name}`;
            const priorityText = props.priority ? ` [${props.priority.toUpperCase()}]` : '';
            const customerLine = props.customer_name ? `<i class="bi bi-person"></i> ${props.customer_name}<br>` : '';
            const vehicleLine = props.unit_number ? `<i class="bi bi-truck"></i> Unit ${props.unit_number}<br>` : '';
            const mechanicNameText = props.mechanic_name ? props.mechanic_name.split(',').join(', ') : 'Not Assigned';
            const mechanicLine = `<i class="bi bi-person-circle"></i> ${mechanicNameText}<br>`;
            const bayNameText = props.bay_number ? `Bay ${props.bay_number}` : 'No Bay';
            const bayLine = `<i class="bi bi-tools"></i> ${bayNameText}`;
            
            return {
                html: `
                    <div class="fc-event-main-frame" style="padding: 2px 4px;">
                        <div class="fc-event-title-container">
                            <div class="fc-event-title" style="font-size: 0.85em; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${titleText}${priorityText}</div>
                            <div class="small" style="font-size: 0.75em; line-height: 1.3;">
                                ${customerLine}
                                ${vehicleLine}
                                ${mechanicLine}
                                ${bayLine}
                            </div>
                        </div>
                    </div>
                `
            };
        },
        
        // Handle styling for all calendar views with consistent appearance
        eventDidMount: function(info) {
            const event = info.event;
            const props = event.extendedProps;
            const viewType = calendar.view.type;
            const status = props.assignment_status || 'Scheduled';
            
            // Add data attributes to all event elements for easier DOM manipulation
            info.el.setAttribute('data-event-id', event.id);
            info.el.setAttribute('data-event-title', event.title);
            info.el.setAttribute('data-status', status);
            
            // Check if this is an overdue scheduled task
            let isOverdue = false;
            if (status === 'Scheduled' && props.end_datetime) {
                const endDateTime = moment.tz(props.end_datetime, 'America/Toronto');
                const now = moment.tz('America/Toronto');
                isOverdue = endDateTime < now;
            }
            
        // Apply status-based classes for consistent styling
        info.el.classList.add('status-' + status.toLowerCase().replace(' ', '-'));
        
        // Make completed events non-draggable
        const isCompleted = props.work_order_status === 'Completed' || props.assignment_status === 'Completed';
        if (isCompleted) {
            info.el.style.cursor = 'not-allowed';
            info.el.style.opacity = '0.7';
            // Disable dragging for this specific event
            info.event.setProp('editable', false);
        }
        
        // Apply overdue class if needed
            if (isOverdue) {
                info.el.classList.add('overdue-event');
            }
            
            // Get the appropriate color (this function handles overdue logic internally)
            const statusColor = getStatusColorForBoard(status, props.start_datetime, props.end_datetime);
            info.el.style.backgroundColor = statusColor;
            info.el.style.borderColor = statusColor;
            info.el.style.color = 'white';
        }
    });
    calendar.render();
    window.scheduleCalendar = calendar; // Store for global access if needed by filters
    
    // Set up periodic refresh to update overdue status
    setInterval(function() {
        updateOverdueEvents();
    }, 60000);

    // Filter logic
    let filterTimeout = null;



    // Add filter change handlers
    $('#mechanicFilter, #bayFilter, #priorityFilter').on('change', function() {
        const currentView = $('.view-toggle .btn.active').data('view');
        if (currentView === 'calendar') {
            refreshCalendarEvents();
        } else if (currentView === 'board') {
            loadBoardView();
        } else if (currentView === 'timeline') {
            loadTimelineView();
        }
    });

    // Initialize zoom controls
    initializeZoomControls();

    // View toggle handling
    document.querySelectorAll('.view-toggle .btn').forEach(button => {
        button.addEventListener('click', function() {
            const view = this.dataset.view;
            document.querySelectorAll('.view-toggle .btn').forEach(btn => btn.classList.remove('active', 'btn-primary'));
            this.classList.add('active', 'btn-primary');
            document.getElementById('calendarContainer').style.display = view === 'calendar' ? 'block' : 'none';
            document.getElementById('boardContainer').style.display = view === 'board' ? 'block' : 'none';
            document.getElementById('timelineContainer').style.display = view === 'timeline' ? 'block' : 'none';
            
            // Reset zoom when switching views
            resetZoomOnViewChange();
            
            if (view === 'board') {
                loadBoardView();
            } else if (view === 'calendar' && window.scheduleCalendar) {
                refreshCalendarEvents();
            } else if (view === 'timeline') {
                loadTimelineView();
            }
        });
    });
});

function handleEventUpdate(event, calendar, revertCallback) {
    // Prepare the data for update
    const eventData = event.extendedProps;
    
    // FullCalendar v6 with timeZone: 'America/Toronto' shows Toronto time in the calendar
    // The ISO string is UTC, and we need to interpret it as what the calendar displays
    const startUTC = moment.utc(event.start.toISOString());
    const endUTC = moment.utc(event.end.toISOString());
    
    // Format the UTC time as if it's local Toronto time (which is what FullCalendar displays)
    const startFormatted = startUTC.format('YYYY-MM-DD HH:mm:ss');
    const endFormatted = endUTC.format('YYYY-MM-DD HH:mm:ss');
    const workOrderRepairItemId = event.id;
    
    // Always apply the updated start/end times from the event itself
    const data = {
        work_order_repair_item_id: workOrderRepairItemId,
        start_datetime: startFormatted,
        end_datetime: endFormatted,
        update_type: 'dates_only', // Use dates_only for drag/drop operations
        mechanic_id: eventData.mechanic_id,
        bay_id: eventData.bay_id,
        status: eventData.assignment_status || 'Scheduled'
    };
    
    // Send the update to the server
    $.ajax({
        url: 'api/update_schedule.php',
        type: 'POST',
        dataType: 'json',
        data: data,
        success: function(response) {
            if (response.success) {
                // Update the extendedProps with the new date/time values
                event.setExtendedProp('start_datetime', startFormatted);
                event.setExtendedProp('end_datetime', endFormatted);
                
                // Check if we need to update the event color (e.g., if it's now overdue)
                const newStatus = eventData.assignment_status || 'Scheduled';
                
                // Always update the event visuals immediately regardless of view type
                updateMonthViewEvent(event, calendar);
                
                // Force multiple updates to ensure the change sticks in all views
                setTimeout(() => {
                    updateMonthViewEvent(event, calendar);
                    // Force a complete refresh for weekly view if needed
                    if (calendar.view.type === 'timeGridWeek' || calendar.view.type === 'timeGridDay') {
                        calendar.render();
                    }
                }, 100);
                
                showAlert('success', 'Schedule updated successfully!');
            } else {
                if (typeof revertCallback === 'function') {
                    revertCallback();
                }
                showAlert('danger', 'Error updating schedule: ' + response.message);
            }
        },
        error: function(xhr, status, error) {
            if (typeof revertCallback === 'function') {
                revertCallback();
            }
            showAlert('danger', 'Network error while updating schedule');
        }
    });
}

function showAlert(type, message, timeout = 3000) {
    // Create toast container if it doesn't exist
    let toastContainer = document.getElementById('toast-container');
    if (!toastContainer) {
        toastContainer = document.createElement('div');
        toastContainer.id = 'toast-container';
        toastContainer.style.cssText = `
            position: fixed;
            bottom: 20px;
            right: 20px;
            z-index: 9999;
            max-width: 350px;
        `;
        document.body.appendChild(toastContainer);
    }
    
    // Create the toast element
    const toastId = 'toast-' + Date.now();
    const alertHtml = `
        <div id="${toastId}" class="alert alert-${type} alert-dismissible fade show mb-2" role="alert" style="box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);">
            ${message}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    `;
    
    // Insert the toast
    toastContainer.insertAdjacentHTML('beforeend', alertHtml);
    
    // Auto-dismiss after the specified timeout
    if (timeout > 0) {
        setTimeout(() => {
            const toastElement = document.getElementById(toastId);
            if (toastElement) {
                const alert = new bootstrap.Alert(toastElement);
                alert.close();
            }
        }, timeout);
    }
}

function showAssignmentModal(data) {
    // Populate the modal with the data
    $('#workOrderRepairItemId').val(data.work_order_repair_item_id);
    $('#workOrderId').val(data.work_order_id);
    $('#workOrderInfo').val(`#${data.work_order_number}`);
    $('#vehicleInfo').val(`${data.year} ${data.make} ${data.model} - Unit ${data.unit_number}`);
    $('#repairItemInfo').val(`${data.repair_item_name} (${data.estimated_hours || 0} hrs)`);
    
    // Handle defect information
    let defectText = 'No defects linked';
    if (data.defect_name) {
        const defectNames = data.defect_name.split(',');
        const defectDescriptions = data.defect_description ? data.defect_description.split(',') : [];
        
        let defectDetails = [];
        for (let i = 0; i < defectNames.length; i++) {
            const desc = defectDescriptions[i] ? `: ${defectDescriptions[i]}` : '';
            defectDetails.push(`${defectNames[i]}${desc}`);
        }
        
        defectText = defectDetails.join('\n');
    }
    $('#defectInfo').val(defectText);
    
    // Set the assigned mechanic and bay if they exist
    $('select[name="mechanic_id"]').val(data.mechanic_id?.split(',')[0] || '').trigger('change');
    $('select[name="bay_id"]').val(data.bay_id || '').trigger('change');
    
    // Format datetime for the datepicker - convert server data to Toronto timezone for display
    const startDatetime = data.start_datetime ? moment.tz(data.start_datetime, 'America/Toronto').format('YYYY-MM-DD HH:mm') : moment().tz('America/Toronto').format('YYYY-MM-DD HH:mm');
    const endDatetime = data.end_datetime ? moment.tz(data.end_datetime, 'America/Toronto').format('YYYY-MM-DD HH:mm') : moment().tz('America/Toronto').add(1, 'hours').format('YYYY-MM-DD HH:mm');
    
    $('input[name="start_datetime"]').val(startDatetime);
    $('input[name="end_datetime"]').val(endDatetime);
    
    // Set the status
    $('select[name="status"]').val(data.assignment_status || 'Scheduled');
    
    // Clear any previous availability results
    $('#availabilityResults').hide();
    $('#availabilityContent').empty();
    
    // Show the modal
    const modal = new bootstrap.Modal(document.getElementById('assignmentModal'));
    modal.show();
    
    // Event handler for saving the assignment
    $('#saveAssignment').off('click').on('click', function() {
        // Get the form data
        const formData = {
            work_order_repair_item_id: $('#workOrderRepairItemId').val(),
            mechanic_id: $('select[name="mechanic_id"]').val(),
            bay_id: $('select[name="bay_id"]').val(),
            start_datetime: $('input[name="start_datetime"]').val(),
            end_datetime: $('input[name="end_datetime"]').val(),
            status: $('select[name="status"]').val(),
            update_type: 'standard' // Use standard mode for full updates
        };
        
        // Validate required fields
        if (!formData.start_datetime || !formData.end_datetime) {
            showAlert('danger', 'Start and end date/time are required');
            return;
        }
        
        // Convert to proper datetime format for the server - input is in Toronto timezone
        formData.start_datetime = moment.tz(formData.start_datetime, 'YYYY-MM-DD HH:mm', 'America/Toronto').format('YYYY-MM-DD HH:mm:ss');
        formData.end_datetime = moment.tz(formData.end_datetime, 'YYYY-MM-DD HH:mm', 'America/Toronto').format('YYYY-MM-DD HH:mm:ss');
        
        // Send the data to the server
        $.ajax({
            url: 'api/update_schedule.php',
            type: 'POST',
            dataType: 'json',
            data: formData,
            success: function(response) {
                if (response.success) {
                    // Close the modal
                    modal.hide();
                    
                    // Show success message
                    showAlert('success', 'Schedule updated successfully!');
                    
                    // Refresh unscheduled work count
                    loadUnscheduledWorkCount();
                    
                    // Hard refresh the page immediately to show all changes
                    window.location.reload();
                } else {
                    showAlert('danger', 'Error updating schedule: ' + response.message);
                }
            },
            error: function(xhr, status, error) {
                showAlert('danger', 'Network error while updating schedule');
            }
        });
    });

    // Event handler for checking availability
    $('#checkAvailability').off('click').on('click', function() {
        checkScheduleAvailability();
    });
    
    // Event handler for viewing work order
    $('#viewWorkOrder').off('click').on('click', function() {
        const workOrderId = $('#workOrderId').val();
        if (workOrderId) {
            // Open work order view in new tab
            window.open(`work_order_view.php?id=${workOrderId}`, '_blank');
        } else {
            showAlert('warning', 'Work order ID not found');
        }
    });
}

// Function to fetch work order repair item data and open modal for scheduling
function fetchWorkOrderRepairItemData(workOrderRepairItemId, startDateTime) {
    $.ajax({
        url: 'api/get_unscheduled_work.php',
        type: 'GET',
        dataType: 'json',
        success: function(response) {
            if (response.success && response.data && response.data.unscheduled_work) {
                // Find the specific work order repair item
                const item = response.data.unscheduled_work.find(work => 
                    work.work_order_repair_item_id == workOrderRepairItemId
                );
                
                if (item) {
                    // Calculate end time based on estimated hours (default to 1 hour if not specified)
                    const estimatedHours = parseFloat(item.estimated_hours) || 1;
                    const endDateTime = startDateTime.clone().add(estimatedHours, 'hours');
                    
                    // Prepare data for the modal with the drop time
                    const modalData = {
                        work_order_repair_item_id: item.work_order_repair_item_id,
                        work_order_number: item.work_order_number,
                        work_order_status: item.work_order_status,
                        repair_item_name: item.repair_item_name,
                        estimated_hours: item.estimated_hours,
                        customer_name: item.customer_name,
                        year: item.year,
                        make: item.make,
                        model: item.model,
                        unit_number: item.unit_number,
                        priority: item.priority,
                        defect_name: item.defect_names,
                        defect_description: item.defect_descriptions,
                        // Set the drop time as start/end times
                        start_datetime: startDateTime.format('YYYY-MM-DD HH:mm:ss'),
                        end_datetime: endDateTime.format('YYYY-MM-DD HH:mm:ss'),
                        assignment_status: 'Scheduled',
                        // Clear mechanic and bay for new assignment
                        mechanic_id: '',
                        bay_id: ''
                    };
                    
                    // Open the assignment modal with the data
                    showAssignmentModal(modalData);
                    
                    // Close the unscheduled work panel
                    closeUnscheduledWorkPanel();
                } else {
                    showAlert('danger', 'Work order repair item not found');
                }
            } else {
                showAlert('danger', 'Error loading work order data');
            }
        },
        error: function(xhr, status, error) {
            console.error('Error fetching work order data:', error);
            showAlert('danger', 'Network error while loading work order data');
        }
    });
}

function checkScheduleAvailability() {
    // Get the form data
    const formData = {
        work_order_repair_item_id: $('#workOrderRepairItemId').val(),
        mechanic_id: $('select[name="mechanic_id"]').val(),
        bay_id: $('select[name="bay_id"]').val(),
        start_datetime: $('input[name="start_datetime"]').val(),
        end_datetime: $('input[name="end_datetime"]').val(),
        estimated_hours: parseFloat($('#repairItemInfo').val().match(/\(([0-9.]+) hrs\)/)?.[1] || '0')
    };

    // Validate required fields
    if (!formData.start_datetime || !formData.end_datetime) {
        showAlert('danger', 'Start and end date/time are required to check availability');
        return;
    }

    // Convert to proper datetime format for the server
    formData.start_datetime = moment.tz(formData.start_datetime, 'YYYY-MM-DD HH:mm', 'America/Toronto').format('YYYY-MM-DD HH:mm:ss');
    formData.end_datetime = moment.tz(formData.end_datetime, 'YYYY-MM-DD HH:mm', 'America/Toronto').format('YYYY-MM-DD HH:mm:ss');

    // Show loading state
    const checkBtn = $('#checkAvailability');
    const originalText = checkBtn.html();
    checkBtn.html('<i class="bi bi-hourglass-split"></i> Checking...').prop('disabled', true);

    // Clear previous results
    $('#availabilityResults').hide();
    $('#availabilityContent').empty();

    // Send request to availability check API
    $.ajax({
        url: 'api/check_availability_schedule.php',
        type: 'POST',
        dataType: 'json',
        data: formData,
        success: function(response) {
            displayAvailabilityResults(response);
        },
        error: function(xhr, status, error) {
            console.error('Availability check error:', error);
            displayAvailabilityResults({
                success: false,
                message: 'Error checking availability: ' + error,
                availability_status: 'error'
            });
        },
        complete: function() {
            // Restore button state
            checkBtn.html(originalText).prop('disabled', false);
        }
    });
}

function displayAvailabilityResults(response) {
    const resultsContainer = $('#availabilityResults');
    const contentContainer = $('#availabilityContent');
    
    if (!response.success) {
        resultsContainer.removeClass('alert-info alert-success alert-warning alert-danger')
                      .addClass('alert-danger');
        contentContainer.html(`
            <div class="d-flex align-items-center">
                <i class="bi bi-exclamation-triangle-fill me-2"></i>
                <strong>Error:</strong> ${response.message || 'Unknown error occurred'}
            </div>
        `);
        resultsContainer.show();
        return;
    }

    let alertClass = 'alert-info';
    let icon = 'bi-info-circle-fill';
    
    if (response.availability_status === 'available') {
        alertClass = 'alert-success';
        icon = 'bi-check-circle-fill';
    } else if (response.availability_status === 'conflict') {
        alertClass = 'alert-warning';
        icon = 'bi-exclamation-triangle-fill';
    }

    resultsContainer.removeClass('alert-info alert-success alert-warning alert-danger')
                   .addClass(alertClass);

    let html = `
        <div class="d-flex align-items-start">
            <i class="${icon} me-2 mt-1"></i>
            <div class="flex-grow-1">
                <div class="fw-bold mb-2">
                    ${response.availability_status === 'available' ? 'Available' : 
                      response.availability_status === 'conflict' ? 'Conflicts Found' : 'Availability Check'}
                </div>
    `;

    // Display suggestions/conflicts
    if (response.suggestions && response.suggestions.length > 0) {
        html += '<ul class="mb-3">';
        response.suggestions.forEach(suggestion => {
            html += `<li>${suggestion}</li>`;
        });
        html += '</ul>';
    }

    // Display details if available
    if (response.details) {
        const details = response.details;
        
        html += '<div class="row g-3">';
        
        // Duration info
        if (details.duration) {
            html += `
                <div class="col-md-6">
                    <strong>Duration:</strong> ${details.duration}
                </div>
            `;
        }

        // Estimated completion
        if (details.estimated_completion) {
            html += `
                <div class="col-md-6">
                    <strong>Est. Completion:</strong> ${details.estimated_completion}
                </div>
            `;
        }

        html += '</div>';

        // Available alternatives
        if (details.available_mechanics && details.available_mechanics.length > 0) {
            html += `
                <div class="mt-3">
                    <strong>Available Mechanics:</strong>
                    <div class="mt-1">
                        ${details.available_mechanics.map(mechanic => 
                            `<span class="badge bg-primary me-1">${mechanic.name}</span>`
                        ).join('')}
                    </div>
                </div>
            `;
        }

        if (details.available_bays && details.available_bays.length > 0) {
            html += `
                <div class="mt-3">
                    <strong>Available Bays:</strong>
                    <div class="mt-1">
                        ${details.available_bays.map(bay => 
                            `<span class="badge bg-secondary me-1">Bay ${bay.bay_number}</span>`
                        ).join('')}
                    </div>
                </div>
            `;
        }
    }

    html += '</div></div>';
    
    contentContainer.html(html);
    resultsContainer.show();

    // Scroll to results
    resultsContainer[0].scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

// Function to load unscheduled work count
function loadUnscheduledWorkCount() {
    $.ajax({
        url: 'api/get_unscheduled_work.php',
        type: 'GET',
        dataType: 'json',
        success: function(response) {
            if (response.success && response.data && response.data.summary) {
                const count = response.data.summary.total_items || 0;
                updateUnscheduledNotification(count);
            }
        },
        error: function(xhr, status, error) {
            console.error('Error loading unscheduled work count:', error);
            // Hide notification on error
            $('#unscheduledWorkNotification').hide();
        }
    });
}

// Function to update the notification badge
function updateUnscheduledNotification(count) {
    const notification = $('#unscheduledWorkNotification');
    const badge = $('#unscheduledCount');
    
    if (count > 0) {
        badge.text(count);
        notification.attr('data-count', count).show();
    } else {
        notification.attr('data-count', '0').hide();
    }
}

// Load unscheduled work count on page load
$(document).ready(function() {
    loadUnscheduledWorkCount();
    
    // Refresh count every 30 seconds
    setInterval(loadUnscheduledWorkCount, 30000);

    // Handle notification click
    $('#unscheduledWorkNotification').on('click', function() {
        openUnscheduledWorkPanel();
    });

    // Handle panel close
    $('#closeUnscheduledPanel, #panelOverlay').on('click', function() {
        closeUnscheduledWorkPanel();
    });

    // Handle filter changes
    $('#unscheduledCustomerFilter, #unscheduledPriorityFilter').on('change', function() {
        loadUnscheduledWorkData();
    });
});

// Function to open unscheduled work panel
function openUnscheduledWorkPanel() {
    $('#unscheduledWorkPanel').addClass('open');
    $('#panelOverlay').addClass('active');
    $('body').css('overflow', 'hidden');
    loadUnscheduledWorkData();
}

// Function to close unscheduled work panel
function closeUnscheduledWorkPanel() {
    $('#unscheduledWorkPanel').removeClass('open');
    $('#panelOverlay').removeClass('active');
    $('body').css('overflow', '');
}

// Function to load unscheduled work data for the panel
function loadUnscheduledWorkData() {
    const customerFilter = $('#unscheduledCustomerFilter').val();
    const priorityFilter = $('#unscheduledPriorityFilter').val();
    
    const params = {};
    if (customerFilter) params.customer = customerFilter;
    if (priorityFilter) params.priority = priorityFilter;
    
    $('#unscheduledWorkContent').html(`
        <div class="loading-state">
            <i class="bi bi-hourglass-split"></i>
            Loading unscheduled work...
        </div>
    `);

    $.ajax({
        url: 'api/get_unscheduled_work.php',
        type: 'GET',
        dataType: 'json',
        data: params,
        success: function(response) {
            if (response.success) {
                displayUnscheduledWork(response.data);
                populateCustomerFilter(response.data.customers);
            } else {
                $('#unscheduledWorkContent').html(`
                    <div class="no-work-orders">
                        <i class="bi bi-exclamation-circle"></i><br>
                        Error loading unscheduled work
                    </div>
                `);
            }
        },
        error: function(xhr, status, error) {
            console.error('Error loading unscheduled work data:', error);
            $('#unscheduledWorkContent').html(`
                <div class="no-work-orders">
                    <i class="bi bi-wifi-off"></i><br>
                    Network error loading data
                </div>
            `);
        }
    });
}

// Function to populate customer filter
function populateCustomerFilter(customers) {
    const customerFilter = $('#unscheduledCustomerFilter');
    const currentValue = customerFilter.val();
    
    customerFilter.find('option:not(:first)').remove();
    
    customers.forEach(customer => {
        customerFilter.append(`<option value="${customer.customer_id}">${customer.name}</option>`);
    });
    
    customerFilter.val(currentValue);
}

// Function to display unscheduled work by priority
function displayUnscheduledWork(data) {
    const content = $('#unscheduledWorkContent');
    
    if (!data.grouped_work || Object.keys(data.grouped_work).every(key => data.grouped_work[key].length === 0)) {
        content.html(`
            <div class="no-work-orders">
                <i class="bi bi-check-circle"></i><br>
                No unscheduled work orders
            </div>
        `);
        return;
    }

    let html = '';
    const priorities = ['urgent', 'high', 'medium', 'low'];
    
    priorities.forEach(priority => {
        const items = data.grouped_work[priority] || [];
        if (items.length > 0) {
            html += createPrioritySection(priority, items);
        }
    });

    content.html(html);
    
    // Make draggable items draggable for calendar
    initializeDraggableItems();
}

// Function to create priority section HTML
function createPrioritySection(priority, items) {
    const priorityLabel = priority.charAt(0).toUpperCase() + priority.slice(1);
    const count = items.length;
    
    let html = `
        <div class="priority-section">
            <div class="priority-header">
                <div class="priority-icon ${priority}"></div>
                ${priorityLabel} Priority (${count})
            </div>
    `;
    
    items.forEach(item => {
        html += createWorkOrderCard(item);
    });
    
    html += '</div>';
    return html;
}

// Function to create work order card HTML
function createWorkOrderCard(item) {
    const hasRepairItems = item.repair_item_id && item.repair_item_id !== '0';
    const isCompleted = item.work_order_status === 'Completed' || item.assignment_status === 'Completed';
    const isDraggable = hasRepairItems && !isCompleted;
    const cardClasses = `work-order-card ${isDraggable ? 'draggable' : ''}`;
    
    // Format vehicle info
    const vehicleInfo = `${item.year} ${item.make} ${item.model} - Unit ${item.unit_number}`;
    
    // Determine if this is a work order without repair items
    const isWorkOrderOnly = !hasRepairItems || item.repair_item_name === 'Work Order - No Repair Items Defined';
    
    let html = `
        <div class="${cardClasses}" 
             data-work-order-id="${item.work_order_id}"
             data-work-order-repair-item-id="${item.work_order_repair_item_id}"
             data-repair-item-id="${item.repair_item_id || ''}"
             data-draggable="${isDraggable}">
            
            <div class="work-order-title">
                ${isWorkOrderOnly ? 'Work Order - No Repair Items Defined' : item.repair_item_name}
                <span class="work-order-id"># ${item.work_order_number}</span>
            </div>
            
            <div class="work-order-subtitle">
                <i class="bi bi-building"></i>
                ${item.customer_name}
            </div>
            
            <div class="work-order-vehicle">
                <i class="bi bi-truck"></i>
                ${vehicleInfo}
            </div>
    `;
    
    if (isWorkOrderOnly) {
        html += `
            <div class="work-order-actions">
                <a href="work_order_edit.php?id=${item.work_order_id}" class="btn-edit-work-order">
                    <i class="bi bi-pencil"></i> Edit Work Order
                </a>
            </div>
        `;
    } else if (hasRepairItems) {
        html += `
            <div class="work-order-subtitle">
                <i class="bi bi-clock"></i>
                ${item.estimated_hours || 0} hours estimated
            </div>
        `;
    }
    
    html += '</div>';
    return html;
}

// Function to initialize draggable items
function initializeDraggableItems() {
    $('.work-order-card.draggable').each(function() {
        const element = this;
        
        // Add drag and drop functionality for FullCalendar
        // Remove eventData since we'll handle the drop manually
        new FullCalendar.Draggable(element, {
            itemSelector: '.work-order-card.draggable'
        });
    });
    
    // Handle click events for non-draggable items
    $('.work-order-card:not(.draggable)').on('click', function() {
        const workOrderId = $(this).data('work-order-id');
        const workOrderRepairItemId = $(this).data('work-order-repair-item-id');
        
        // Check if this is a completed work order
        const eventData = window.scheduleData?.find(event => 
            event.extendedProps.work_order_repair_item_id == workOrderRepairItemId
        )?.extendedProps;
        
        if (eventData) {
            const isCompleted = eventData.work_order_status === 'Completed' || eventData.assignment_status === 'Completed';
            
            if (isCompleted) {
                showAlert('info', 'Completed work orders cannot be edited');
                return;
            }
        }
        
        window.open(`work_order_edit.php?id=${workOrderId}`, '_blank');
    });
}

function loadBoardView() {
    const mechanicId = $('#mechanicFilter').val();
    const bayId = $('#bayFilter').val();
    const priority = $('#priorityFilter').val();
    
    // Create statuses
    const statusColumns = ['Scheduled', 'In Progress', 'Completed'];
    const boardContainer = document.getElementById('boardContainer');
    const boardRow = boardContainer.querySelector('.row');
    
    // Clear the current board
    boardRow.innerHTML = '';
    
    // Create columns for each status
    statusColumns.forEach(status => {
        boardRow.innerHTML += `
            <div class="col-md-4 mb-4">
                <div class="card h-100">
                    <div class="card-header bg-${getHeaderClass(status)}">
                        <h5 class="card-title mb-0 text-white">${status}</h5>
                    </div>
                    <div class="card-body p-2">
                        <div class="status-column" data-status="${status}">
                            ${createBoardCards(status)}
                        </div>
                    </div>
                </div>
            </div>
        `;
    });
    
    // Helper function to determine header class
    function getHeaderClass(status) {
        switch (status) {
            case 'Scheduled': return 'secondary';
            case 'In Progress': return 'primary';
            case 'Completed': return 'success';
            default: return 'secondary';
        }
    }
}

function getStatusColorForBoard(status, startDatetime, endDatetime) {
    // Check for overdue items - convert server data to Toronto timezone
    if (status === 'Scheduled' && endDatetime) {
        const end = moment.tz(endDatetime, 'America/Toronto');
        const now = moment.tz('America/Toronto');
        if (end < now) {
            return '#DC2626'; // Bright red color for overdue items
        }
    }
    
    // Regular status colors
    switch (status) {
        case 'Scheduled':
            return '#4F46E5'; // A rich indigo color
        case 'In Progress':
            return '#F97316'; // Professional orange
        case 'Completed':
            return '#059669'; // A darker emerald green
        default:
            return '#6B7280'; // A neutral gray for unknown status
    }
}

function createBoardCards(status) {
    // Filter events for this status column and apply any additional filters
    const mechanicId = $('#mechanicFilter').val();
    const bayId = $('#bayFilter').val();
    const priority = $('#priorityFilter').val();
    
    let filteredEvents = window.scheduleData.filter(event => {
        // Match status
        if (event.extendedProps.assignment_status !== status) return false;
        
        // Apply additional filters if set
        if (mechanicId && (!event.extendedProps.mechanic_id || !event.extendedProps.mechanic_id.toString().split(',').includes(mechanicId))) {
            return false;
        }
        if (bayId && event.extendedProps.bay_id?.toString() !== bayId) {
            return false;
        }
        if (priority && event.extendedProps.priority !== priority) {
            return false;
        }
        
        return true;
    });
    
    // If no events match, show empty message
    if (filteredEvents.length === 0) {
        return '<div class="text-center text-muted p-3">No assignments</div>';
    }
    
    // Create HTML for each card
    return filteredEvents.map(event => {
        const props = event.extendedProps;
        const priorityBadge = props.priority ? 
            `<span class="badge bg-${getPriorityClass(props.priority)}">${props.priority}</span>` : '';
        
        const startTime = props.start_datetime ? 
            moment.tz(props.start_datetime, 'America/Toronto').format('MMM D, HH:mm') : 'Not scheduled';
        const endTime = props.end_datetime ? 
            moment.tz(props.end_datetime, 'America/Toronto').format('MMM D, HH:mm') : '';
        
        const isOverdue = props.assignment_status === 'Scheduled' && props.end_datetime && 
            moment.tz(props.end_datetime, 'America/Toronto') < moment.tz('America/Toronto');
        
        const cardBorderClass = isOverdue ? 'border-danger' : '';
        const cardHeaderClass = isOverdue ? 'text-white bg-danger' : '';
        
        return `
  <div class="card mb-2 clickable-card" data-id="${props.work_order_repair_item_id}">
    <div class="card-body p-2">
      <div class="fw-bold mb-1" style="font-size: 1rem;">
        ${props.work_order_number || ''} |
        Unit ${props.unit_number || 'N/A'} |
        ${props.repair_item_name || ''} |
        ${props.priority || ''}
                    </div>
      <div class="mb-1" style="font-size: 0.95rem;">
        ${props.start_datetime ? moment.tz(props.start_datetime, 'America/Toronto').format('MMM D, HH:mm') : ''} –
        ${props.end_datetime ? moment.tz(props.end_datetime, 'America/Toronto').format('MMM D, HH:mm') : ''} |
        ${props.mechanic_name ? props.mechanic_name.split(',').join(', ') : 'Not Assigned'} |
        ${props.bay_number ? 'Bay ' + props.bay_number : 'No Bay'}
      </div>
                </div>
            </div>
        `;
    }).join('');
    
    // Helper function to determine priority badge class
    function getPriorityClass(priority) {
        switch (priority) {
            case 'Urgent': return 'danger';
            case 'High': return 'warning';
            case 'Medium': return 'primary';
            case 'Low': return 'success';
            default: return 'secondary';
        }
    }
}

// After the board view is created, attach event handlers
$(document).on('click', '.edit-assignment', function() {
    const id = $(this).data('id');
    const eventData = window.scheduleData.find(event => event.id === id)?.extendedProps;
    if (eventData) {
        const isCompleted = eventData.work_order_status === 'Completed' || eventData.assignment_status === 'Completed';
        
        if (isCompleted) {
            showAlert('info', 'Completed work orders cannot be edited');
            return;
        }
        
        showAssignmentModal(eventData);
    }
});

// Add event handler for clickable cards
$(document).on('click', '.clickable-card', function() {
    const id = $(this).data('id');
    const eventData = window.scheduleData.find(event => event.id === id)?.extendedProps;
    if (eventData) {
        const isCompleted = eventData.work_order_status === 'Completed' || eventData.assignment_status === 'Completed';
        
        if (isCompleted) {
            showAlert('info', 'Completed work orders cannot be edited');
            return;
        }
        
        showAssignmentModal(eventData);
    }
});

// Helper function to update events across all calendar views
function updateMonthViewEvent(event, calendar) {
    const props = event.extendedProps;
    const status = props.assignment_status || 'Scheduled';
    
    // Check if this is an overdue scheduled task
    let isOverdue = false;
    if (status === 'Scheduled' && props.end_datetime) {
        const endDateTime = moment.tz(props.end_datetime, 'America/Toronto');
        const now = moment.tz('America/Toronto');
        isOverdue = endDateTime < now;
    }
    
    // Get appropriate color based on status and overdue state
    const color = isOverdue ? '#DC2626' : getStatusColorForBoard(status, props.start_datetime, props.end_datetime);
    
    // Update the event colors directly - this works for all views
    event.setProp('backgroundColor', color);
    event.setProp('borderColor', color);
    
    // Apply DOM manipulation for all calendar views (not just month)
    const eventElement = document.querySelector(`[data-event-id="${event.id}"]`);
    if (eventElement) {
        // Use requestAnimationFrame for smooth updates
        requestAnimationFrame(() => {
            eventElement.style.backgroundColor = color;
            eventElement.style.borderColor = isOverdue ? '#B91C1C' : color;
            eventElement.style.color = 'white';
            
            if (isOverdue) {
                eventElement.classList.add('overdue-event');
            } else {
                eventElement.classList.remove('overdue-event');
            }
        });
    }
}

// This helper will be used for new events too, keeping the color consistent with the status
function getEventColor(status, startDatetime, endDatetime) {
    return getStatusColorForBoard(status, startDatetime, endDatetime);
}

// Function to update overdue events periodically
function updateOverdueEvents() {
    if (!window.scheduleCalendar) return;
    
    const events = window.scheduleCalendar.getEvents();
    const now = moment.tz('America/Toronto');
    
    events.forEach(event => {
        const props = event.extendedProps;
        const status = props.assignment_status || 'Scheduled';
        
        // Check if this should be marked as overdue
        if (status === 'Scheduled' && props.end_datetime) {
            const endDateTime = moment.tz(props.end_datetime, 'America/Toronto');
            const isOverdue = endDateTime < now;
            
            // Get the correct color
            const newColor = isOverdue ? '#DC2626' : getStatusColorForBoard(status, props.start_datetime, props.end_datetime);
            
            // Update the event color if it has changed
            if (event.backgroundColor !== newColor) {
                event.setProp('backgroundColor', newColor);
                event.setProp('borderColor', newColor);
                
                // Update DOM element if it exists for all views
                const eventElement = document.querySelector(`[data-event-id="${event.id}"]`);
                if (eventElement) {
                    requestAnimationFrame(() => {
                        eventElement.style.backgroundColor = newColor;
                        eventElement.style.borderColor = newColor;
                        eventElement.style.color = 'white';
                        
                        if (isOverdue) {
                            eventElement.classList.add('overdue-event');
                        } else {
                            eventElement.classList.remove('overdue-event');
                        }
                    });
                }
            }
        }
    });
}

// Timeline View Functions
function loadTimelineView() {
    const mechanicId = $('#mechanicFilter').val();
    const bayId = $('#bayFilter').val();
    const priority = $('#priorityFilter').val();
    
    // Get current date for timeline
    const currentDate = moment().tz('America/Toronto');
    const timelineDate = currentDate.clone();
    
    // Clear and rebuild timeline
    const timelineBody = document.getElementById('timelineBody');
    const timelineTimeHeader = document.getElementById('timelineTimeHeader');
    
    // Build time header (24 hours)
    buildTimelineHeader(timelineTimeHeader, timelineDate);
    
    // Get mechanics for timeline rows
    const mechanics = getUniqueMechanics();
    
    // Clear timeline body
    timelineBody.innerHTML = '';
    
    if (mechanics.length === 0) {
        timelineBody.innerHTML = `
            <div class="timeline-empty-state">
                <i class="bi bi-person-x"></i>
                <h5>No Mechanics Available</h5>
                <p>No mechanics found with current filter settings.</p>
            </div>
        `;
        return;
    }
    
    // Create timeline rows for each mechanic
    mechanics.forEach(mechanic => {
        createTimelineRow(timelineBody, mechanic, timelineDate);
    });
    
    // Add current time indicator
    addCurrentTimeIndicator(timelineTimeHeader.parentElement);
}

function buildTimelineHeader(container, date) {
    container.innerHTML = '';
    
    // Create 24 hour slots
    for (let hour = 0; hour < 24; hour++) {
        const hourDiv = document.createElement('div');
        hourDiv.className = 'timeline-hour';
        
        const currentHour = moment().tz('America/Toronto').hour();
        if (hour === currentHour) {
            hourDiv.classList.add('current-hour');
        }
        
        // Format hour display
        const hourMoment = moment().tz('America/Toronto').hour(hour).minute(0);
        hourDiv.textContent = hourMoment.format('HH:mm');
        hourDiv.dataset.hour = hour;
        
        container.appendChild(hourDiv);
    }
}

function getUniqueMechanics() {
    const mechanicsMap = new Map();
    const mechanicFilter = $('#mechanicFilter').val();
    
    window.scheduleData.forEach(event => {
        const props = event.extendedProps;
        if (props.mechanic_id && props.mechanic_name) {
            // Handle multiple mechanics (comma-separated)
            const mechanicIds = props.mechanic_id.toString().split(',');
            const mechanicNames = props.mechanic_name.split(',');
            
            mechanicIds.forEach((id, index) => {
                const trimmedId = id.trim();
                const trimmedName = mechanicNames[index] ? mechanicNames[index].trim() : `Mechanic ${trimmedId}`;
                
                if (trimmedId && (!mechanicFilter || mechanicFilter === trimmedId)) {
                    mechanicsMap.set(trimmedId, {
                        id: trimmedId,
                        name: trimmedName
                    });
                }
            });
        }
    });
    
    // Add unassigned row
    if (!mechanicFilter) {
        mechanicsMap.set('unassigned', {
            id: 'unassigned',
            name: 'Unassigned'
        });
    }
    
    return Array.from(mechanicsMap.values()).sort((a, b) => {
        if (a.id === 'unassigned') return 1;
        if (b.id === 'unassigned') return -1;
        return a.name.localeCompare(b.name);
    });
}

function createTimelineRow(container, mechanic, date) {
    const row = document.createElement('div');
    row.className = 'timeline-resource-row';
    row.dataset.mechanicId = mechanic.id;
    
    // Resource label
    const label = document.createElement('div');
    label.className = 'timeline-resource-label';
    label.innerHTML = `
        <div class="timeline-resource-name">${mechanic.name}</div>
        <div class="timeline-resource-info">${getResourceInfo(mechanic.id)}</div>
    `;
    
    // Resource content (24 hour slots)
    const content = document.createElement('div');
    content.className = 'timeline-resource-content';
    
    // Create time slots
    for (let hour = 0; hour < 24; hour++) {
        const slot = document.createElement('div');
        slot.className = 'timeline-time-slot';
        slot.dataset.hour = hour;
        slot.dataset.mechanicId = mechanic.id;
        content.appendChild(slot);
    }
    
    // Add events to this mechanic's row
    addEventsToTimelineRow(content, mechanic.id, date);
    
    row.appendChild(label);
    row.appendChild(content);
    container.appendChild(row);
}

function getResourceInfo(mechanicId) {
    if (mechanicId === 'unassigned') {
        return 'Pending assignment';
    }
    
    // Count assignments for this mechanic today
    const today = moment().tz('America/Toronto').format('YYYY-MM-DD');
    const assignments = window.scheduleData.filter(event => {
        const props = event.extendedProps;
        const mechanicIds = props.mechanic_id ? props.mechanic_id.toString().split(',').map(id => id.trim()) : [];
        const eventDate = props.start_datetime ? moment.tz(props.start_datetime, 'America/Toronto').format('YYYY-MM-DD') : null;
        return mechanicIds.includes(mechanicId) && eventDate === today;
    });
    
    return `${assignments.length} assignment${assignments.length !== 1 ? 's' : ''} today`;
}

function addEventsToTimelineRow(contentElement, mechanicId, date) {
    const mechanicFilter = $('#mechanicFilter').val();
    const bayFilter = $('#bayFilter').val();
    const priorityFilter = $('#priorityFilter').val();
    
    // Filter events for this mechanic
    const mechanicEvents = window.scheduleData.filter(event => {
        const props = event.extendedProps;
        
        // Check mechanic assignment
        let mechanicMatch = false;
        if (mechanicId === 'unassigned') {
            mechanicMatch = !props.mechanic_id || props.mechanic_id === '';
        } else {
            const mechanicIds = props.mechanic_id ? props.mechanic_id.toString().split(',').map(id => id.trim()) : [];
            mechanicMatch = mechanicIds.includes(mechanicId);
        }
        
        if (!mechanicMatch) return false;
        
        // Apply additional filters
        if (bayFilter && props.bay_id?.toString() !== bayFilter) return false;
        if (priorityFilter && props.priority !== priorityFilter) return false;
        
        // Check if event is on the current timeline date
        if (props.start_datetime) {
            const eventDate = moment.tz(props.start_datetime, 'America/Toronto').format('YYYY-MM-DD');
            const timelineDate = date.format('YYYY-MM-DD');
            return eventDate === timelineDate;
        }
        
        return false;
    });
    
    // Position events on timeline
    mechanicEvents.forEach(event => {
        createTimelineEvent(contentElement, event);
    });
}

function createTimelineEvent(container, event) {
    const props = event.extendedProps;
    
    if (!props.start_datetime || !props.end_datetime) return;
    
    const start = moment.tz(props.start_datetime, 'America/Toronto');
    const end = moment.tz(props.end_datetime, 'America/Toronto');
    
    // Calculate position and width
    const startHour = start.hour() + (start.minute() / 60);
    const duration = end.diff(start, 'hours', true);
    
    // Create event element
    const eventEl = document.createElement('div');
    eventEl.className = `timeline-event status-${props.assignment_status.toLowerCase().replace(' ', '-')}`;
    eventEl.dataset.eventId = event.id;
    
    // Check if overdue
    const now = moment.tz('America/Toronto');
    if (props.assignment_status === 'Scheduled' && end < now) {
        eventEl.classList.add('overdue');
    }
    
    // Position the event
    const slotWidth = 60; // matches CSS .timeline-time-slot width
    const left = startHour * slotWidth;
    const width = duration * slotWidth;
    
    eventEl.style.left = `${left}px`;
    eventEl.style.width = `${Math.max(width, 20)}px`; // Minimum width for visibility
    
    // Event content
    const title = `${props.work_order_number} - ${props.repair_item_name}`;
    const unitInfo = props.unit_number ? `Unit: ${props.unit_number}` : '';
    const details = `${start.format('HH:mm')} - ${end.format('HH:mm')} | ${props.customer_name || 'N/A'} ${unitInfo ? '| ' + unitInfo : ''}`;
    
    eventEl.innerHTML = `
        <div class="timeline-event-title">${title}</div>
        <div class="timeline-event-details">${details}</div>
    `;
    
    // Add click handler
    eventEl.addEventListener('click', () => {
        const isCompleted = props.work_order_status === 'Completed' || props.assignment_status === 'Completed';
        
        if (isCompleted) {
            showAlert('info', 'Completed work orders cannot be edited');
            return;
        }
        
        showAssignmentModal(props);
    });
    
    container.appendChild(eventEl);
}

function addCurrentTimeIndicator(timelineWrapper) {
    // Remove existing indicator
    const existing = timelineWrapper.querySelector('.timeline-current-time');
    if (existing) {
        existing.remove();
    }
    
    const now = moment().tz('America/Toronto');
    const currentHour = now.hour() + (now.minute() / 60);
    const slotWidth = 60;
    const left = currentHour * slotWidth + 200; // 200px for resource label width
    
    const indicator = document.createElement('div');
    indicator.className = 'timeline-current-time';
    indicator.style.left = `${left}px`;
    
    timelineWrapper.appendChild(indicator);
}

// Update timeline filters
$(document).ready(function() {
    $('#mechanicFilter, #bayFilter, #priorityFilter').on('change', function() {
        const currentView = $('.view-toggle .btn.active').data('view');
        if (currentView === 'timeline') {
            loadTimelineView();
        }
    });

    // Handle notification click
    $('#unscheduledWorkNotification').on('click', function() {
        openUnscheduledWorkPanel();
    });

    // Handle panel close
    $('#closeUnscheduledPanel, #panelOverlay').on('click', function() {
        closeUnscheduledWorkPanel();
    });

    // Handle filter changes
    $('#unscheduledCustomerFilter, #unscheduledPriorityFilter').on('change', function() {
        loadUnscheduledWorkData();
    });
});

// Helper function to get priority colors
function getPriorityColor(priority) {
    switch (priority) {
        case 'Urgent': return '#EF4444';  // Red
        case 'High': return '#F59E0B';    // Orange
        case 'Medium': return '#3B82F6';  // Blue
        case 'Low': return '#10B981';     // Green
        default: return '#6B7280';        // Gray
    }
}

// Zoom Controls Functionality
let currentZoomLevel = 1;
const minZoomLevel = 0.5;
const maxZoomLevel = 2.0;
const zoomStep = 0.1;

function initializeZoomControls() {
    // Zoom Out button
    $('#zoomOut').on('click', function() {
        zoomOut();
    });

    // Zoom Reset button
    $('#zoomReset').on('click', function() {
        resetZoom();
    });

    // Zoom In button
    $('#zoomIn').on('click', function() {
        zoomIn();
    });

    // Keyboard shortcuts for zoom
    $(document).on('keydown', function(e) {
        // Ctrl + Plus for zoom in
        if (e.ctrlKey && (e.key === '+' || e.key === '=')) {
            e.preventDefault();
            zoomIn();
        }
        // Ctrl + Minus for zoom out
        if (e.ctrlKey && e.key === '-') {
            e.preventDefault();
            zoomOut();
        }
        // Ctrl + 0 for reset zoom
        if (e.ctrlKey && e.key === '0') {
            e.preventDefault();
            resetZoom();
        }
    });
}

function zoomIn() {
    if (currentZoomLevel < maxZoomLevel) {
        currentZoomLevel = Math.min(currentZoomLevel + zoomStep, maxZoomLevel);
        applyZoom();
    }
}

function zoomOut() {
    if (currentZoomLevel > minZoomLevel) {
        currentZoomLevel = Math.max(currentZoomLevel - zoomStep, minZoomLevel);
        applyZoom();
    }
}

function resetZoom() {
    currentZoomLevel = 1;
    applyZoom();
}

function applyZoom() {
    const currentView = $('.view-toggle .btn.active').data('view');
    
    // Update zoom level display
    updateZoomDisplay();
    
    // Apply zoom based on current view
    switch (currentView) {
        case 'calendar':
            applyCalendarZoom();
            break;
        case 'board':
            applyBoardZoom();
            break;
        case 'timeline':
            applyTimelineZoom();
            break;
    }
}

function updateZoomDisplay() {
    const zoomPercentage = Math.round(currentZoomLevel * 100);
    $('#zoomReset').html(`<i class="bi bi-zoom-in"></i> ${zoomPercentage}%`);
}

function applyCalendarZoom() {
    if (!window.scheduleCalendar) return;
    
    const calendarEl = document.getElementById('calendar');
    if (calendarEl) {
        // Apply zoom to calendar container
        calendarEl.style.transform = `scale(${currentZoomLevel})`;
        calendarEl.style.transformOrigin = 'top left';
        
        // Adjust container height to accommodate zoom
        const container = document.getElementById('calendarContainer');
        if (container) {
            container.style.height = `${100 * currentZoomLevel}%`;
            container.style.overflow = 'auto';
        }
    }
}

function applyBoardZoom() {
    const boardContainer = document.getElementById('boardContainer');
    if (boardContainer) {
        boardContainer.style.transform = `scale(${currentZoomLevel})`;
        boardContainer.style.transformOrigin = 'top left';
        
        // Adjust container height
        boardContainer.style.height = `${100 * currentZoomLevel}%`;
        boardContainer.style.overflow = 'auto';
    }
}

function applyTimelineZoom() {
    const timelineContainer = document.getElementById('timelineContainer');
    if (timelineContainer) {
        timelineContainer.style.transform = `scale(${currentZoomLevel})`;
        timelineContainer.style.transformOrigin = 'top left';
        
        // Adjust container height
        timelineContainer.style.height = `${100 * currentZoomLevel}%`;
        timelineContainer.style.overflow = 'auto';
        
        // Adjust timeline-specific elements
        const timelineWrapper = timelineContainer.querySelector('.timeline-wrapper');
        if (timelineWrapper) {
            timelineWrapper.style.fontSize = `${currentZoomLevel}em`;
        }
    }
}

// Reset zoom when switching views
function resetZoomOnViewChange() {
    currentZoomLevel = 1;
    applyZoom();
}
