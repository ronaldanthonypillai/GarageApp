// Initialize filters
document.addEventListener('DOMContentLoaded', function() {
    // Initialize date range picker
    const dateRangePicker = new DateRangePicker(document.getElementById('dateRange'), {
        format: 'yyyy-mm-dd',
        minDate: new Date(),
        maxDate: new Date(new Date().setMonth(new Date().getMonth() + 3)),
        showWeekNumbers: true,
        language: 'en'
    });

    // Initialize select2 for mechanics filter
    $('#mechanicFilter').select2({
        placeholder: 'Filter by mechanic',
        allowClear: true,
        width: '100%'
    });

    // Initialize select2 for customers filter
    $('#customerFilter').select2({
        placeholder: 'Filter by customer',
        allowClear: true,
        width: '100%'
    });

    // Initialize select2 for status filter
    $('#statusFilter').select2({
        placeholder: 'Filter by status',
        allowClear: true,
        width: '100%'
    });

    // Initialize select2 for priority filter
    $('#priorityFilter').select2({
        placeholder: 'Filter by priority',
        allowClear: true,
        width: '100%'
    });

    // Add event listeners for filter changes
    document.getElementById('dateRange').addEventListener('changeDate', applyFilters);
    document.getElementById('mechanicFilter').addEventListener('change', applyFilters);
    document.getElementById('customerFilter').addEventListener('change', applyFilters);
    document.getElementById('statusFilter').addEventListener('change', applyFilters);
    document.getElementById('priorityFilter').addEventListener('change', applyFilters);
    document.getElementById('searchInput').addEventListener('input', debounce(applyFilters, 300));

    // Initial load
    applyFilters();
});

// Apply filters to work orders
async function applyFilters() {
    const dateRange = document.getElementById('dateRange').value;
    const mechanicId = document.getElementById('mechanicFilter').value;
    const customerId = document.getElementById('customerFilter').value;
    const status = document.getElementById('statusFilter').value;
    const priority = document.getElementById('priorityFilter').value;
    const searchQuery = document.getElementById('searchInput').value.toLowerCase();

    try {
        // Show loading state
        document.getElementById('workOrdersContainer').classList.add('loading');

        // Fetch work orders with filters
        const response = await fetch('/api/work_orders/unassigned.php?' + new URLSearchParams({
            date_range: dateRange,
            mechanic_id: mechanicId,
            customer_id: customerId,
            status: status,
            priority: priority,
            search: searchQuery
        }));

        const data = await response.json();
        if (!data.success) {
            throw new Error(data.error || 'Failed to fetch work orders');
        }

        // Update work order lists
        updateWorkOrderLists(data.work_orders);

        // Update calendar events if in calendar view
        if (window.calendar) {
            updateCalendarEvents(data.work_orders);
        }

        // Show success message
        showToast('Filters applied successfully', 'success');

    } catch (error) {
        console.error('Error applying filters:', error);
        showToast(error.message, 'error');
    } finally {
        // Hide loading state
        document.getElementById('workOrdersContainer').classList.remove('loading');
    }
}

// Update work order lists in board view
function updateWorkOrderLists(workOrders) {
    // Clear existing lists
    document.getElementById('unassigned-list').innerHTML = '';
    document.getElementById('scheduled-list').innerHTML = '';
    document.getElementById('in-progress-list').innerHTML = '';
    document.getElementById('completed-list').innerHTML = '';

    // Group work orders by status
    const groupedOrders = workOrders.reduce((acc, order) => {
        const status = order.status.toLowerCase();
        if (!acc[status]) {
            acc[status] = [];
        }
        acc[status].push(order);
        return acc;
    }, {});

    // Update each list
    Object.entries(groupedOrders).forEach(([status, orders]) => {
        const listId = `${status}-list`;
        const list = document.getElementById(listId);
        if (list) {
            orders.forEach(order => {
                list.appendChild(createWorkOrderCard(order));
            });
        }
    });

    // Update counters
    updateStatusCounters(groupedOrders);
}

// Update calendar events
function updateCalendarEvents(workOrders) {
    // Remove existing events
    window.calendar.removeAllEvents();

    // Add filtered events
    workOrders.forEach(order => {
        if (order.assignment) {
            window.calendar.addEvent({
                id: order.assignment.assignment_id,
                title: `WO#${order.work_order_number}`,
                start: order.assignment.start_datetime,
                end: order.assignment.end_datetime,
                extendedProps: {
                    workOrderId: order.work_order_id,
                    repairItemId: order.repair_item_id,
                    priority: order.priority,
                    status: order.status
                },
                backgroundColor: getPriorityColor(order.priority),
                borderColor: getStatusColor(order.status)
            });
        }
    });
}

// Create work order card element
function createWorkOrderCard(order) {
    const card = document.createElement('div');
    card.className = `work-order-card status-${order.status.toLowerCase()}`;
    card.dataset.workOrderId = order.work_order_id;
    card.dataset.repairItemId = order.repair_item_id;

    card.innerHTML = `
        <div class="d-flex justify-content-between align-items-start mb-2">
            <h6 class="mb-0">WO#${order.work_order_number}</h6>
            <span class="badge priority-${order.priority.toLowerCase()}">${order.priority}</span>
        </div>
        <div class="mb-2">
            <small class="text-muted">${order.customer_name}</small>
        </div>
        <div class="mb-2">
            <small>${order.repair_item_name}</small>
        </div>
        <div class="d-flex justify-content-between align-items-center">
            <span class="status-badge badge ${getStatusBadgeClass(order.status)}">${order.status}</span>
            <small class="text-muted">${order.estimated_hours}h</small>
        </div>
    `;

    return card;
}

// Update status counters
function updateStatusCounters(groupedOrders) {
    Object.entries(groupedOrders).forEach(([status, orders]) => {
        const counter = document.getElementById(`${status}-counter`);
        if (counter) {
            counter.textContent = orders.length;
        }
    });
}

// Get color for priority
function getPriorityColor(priority) {
    switch (priority.toLowerCase()) {
        case 'high':
            return '#dc3545';
        case 'medium':
            return '#ffc107';
        case 'low':
            return '#198754';
        default:
            return '#6c757d';
    }
}

// Get color for status
function getStatusColor(status) {
    switch (status.toLowerCase()) {
        case 'unassigned':
            return '#6c757d';
        case 'scheduled':
            return '#0d6efd';
        case 'in-progress':
            return '#ffc107';
        case 'completed':
            return '#198754';
        default:
            return '#6c757d';
    }
}

// Debounce function for search input
function debounce(func, wait) {
    let timeout;
    return function executedFunction(...args) {
        const later = () => {
            clearTimeout(timeout);
            func(...args);
        };
        clearTimeout(timeout);
        timeout = setTimeout(later, wait);
    };
} 