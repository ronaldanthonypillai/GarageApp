// Dashboard Statistics
function updateDashboardStats() {
    fetch('api/dashboard_stats.php')
        .then(response => response.json())
        .then(data => {
            document.getElementById('active-orders').textContent = data.active_orders;
            document.getElementById('low-stock').textContent = data.low_stock;
            document.getElementById('today-revenue').textContent = `$${data.today_revenue.toFixed(2)}`;
            document.getElementById('pending-invoices').textContent = data.pending_invoices;
        })
        .catch(error => console.error('Error fetching dashboard stats:', error));
}

// QR Code Scanner
function initQRScanner() {
    if (typeof Instascan !== 'undefined') {
        let scanner = new Instascan.Scanner({ 
            video: document.getElementById('qr-scanner') 
        });
        
        scanner.addListener('scan', function(content) {
            handleQRCode(content);
        });
        
        Instascan.Camera.getCameras().then(function(cameras) {
            if (cameras.length > 0) {
                scanner.start(cameras[0]);
            }
        });
    }
}

// Handle QR Code Scan
function handleQRCode(content) {
    // Parse QR code content and handle accordingly
    const data = JSON.parse(content);
    
    switch(data.type) {
        case 'mechanic':
            handleMechanicQR(data);
            break;
        case 'part':
            handlePartQR(data);
            break;
        case 'work_order':
            handleWorkOrderQR(data);
            break;
    }
}

// Calendar View
function initCalendar() {
    const calendarEl = document.getElementById('calendar');
    if (calendarEl) {
        const calendar = new FullCalendar.Calendar(calendarEl, {
            initialView: 'timeGridWeek',
            headerToolbar: {
                left: 'prev,next today',
                center: 'title',
                right: 'dayGridMonth,timeGridWeek,timeGridDay'
            },
            events: 'api/calendar_events.php',
            eventClick: function(info) {
                showEventDetails(info.event);
            }
        });
        calendar.render();
    }
}

// Form Validation
function validateForm(formId) {
    const form = document.getElementById(formId);
    if (!form) return false;

    let isValid = true;
    const requiredFields = form.querySelectorAll('[required]');

    requiredFields.forEach(field => {
        if (!field.value.trim()) {
            isValid = false;
            field.classList.add('is-invalid');
        } else {
            field.classList.remove('is-invalid');
        }
    });

    return isValid;
}

// Dynamic Table Loading
function loadTable(tableId, apiEndpoint) {
    const table = document.getElementById(tableId);
    if (!table) return;

    fetch(apiEndpoint)
        .then(response => response.json())
        .then(data => {
            const tbody = table.querySelector('tbody');
            tbody.innerHTML = '';

            data.forEach(item => {
                const row = createTableRow(item);
                tbody.appendChild(row);
            });
        })
        .catch(error => console.error('Error loading table:', error));
}

// Create Table Row
function createTableRow(item) {
    const row = document.createElement('tr');
    
    Object.keys(item).forEach(key => {
        const cell = document.createElement('td');
        cell.textContent = item[key];
        row.appendChild(cell);
    });

    return row;
}

// Status Updates
function updateStatus(elementId, newStatus) {
    const element = document.getElementById(elementId);
    if (!element) return;

    element.className = `status-badge status-${newStatus.toLowerCase()}`;
    element.textContent = newStatus;
}

// Initialize Components
document.addEventListener('DOMContentLoaded', function() {
    // Check if we're on the dashboard page before updating dashboard stats
    const isDashboardPage = window.location.pathname.endsWith('/index.php') || 
                           window.location.pathname.endsWith('/') || 
                           window.location.pathname.endsWith('/dashboard.php');
    
    if (isDashboardPage) {
    // Update dashboard stats every 5 minutes
    updateDashboardStats();
    setInterval(updateDashboardStats, 300000);
    }

    // Initialize QR scanner if element exists
    if (document.getElementById('qr-scanner')) {
        initQRScanner();
    }

    // Initialize calendar if element exists
    if (document.getElementById('calendar')) {
        initCalendar();
    }

    // Initialize all select elements
    const selectElements = document.querySelectorAll('select.form-select');
    selectElements.forEach(function(select) {
        select.addEventListener('click', function(e) {
            e.stopPropagation();
        });
    });

    // Add form validation listeners
    const forms = document.querySelectorAll('form');
    forms.forEach(form => {
        form.addEventListener('submit', function(e) {
            if (!validateForm(this.id)) {
                e.preventDefault();
                alert('Please fill in all required fields');
            }
        });
    });
}); 