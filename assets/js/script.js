// Initialize all components when the DOM is ready
document.addEventListener('DOMContentLoaded', function() {
    initializeDataTables();
    initializeTooltips();
    initializePopovers();
    initializeFormValidation();
    setupAjaxHandlers();
});

// Initialize DataTables with responsive features
function initializeDataTables() {
    const tables = document.querySelectorAll('.datatable');
    tables.forEach(table => {
        $(table).DataTable({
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
                 '<"row"<"col-sm-12 col-md-5"i><"col-sm-12 col-md-7"p>>',
            initComplete: function() {
                const api = this.api();
                api.columns().every(function() {
                    const column = this;
                    const header = $(column.header());
                    if (header.hasClass('filterable')) {
                        const select = $('<select class="form-select form-select-sm"><option value="">All</option></select>')
                            .appendTo(header)
                            .on('change', function() {
                                const val = $.fn.dataTable.util.escapeRegex($(this).val());
                                column.search(val ? '^'+val+'$' : '', true, false).draw();
                            });
                        
                        column.data().unique().sort().each(function(d) {
                            select.append('<option value="'+d+'">'+d+'</option>');
                        });
                    }
                });
            }
        });
    });
}

// Initialize Bootstrap Tooltips
function initializeTooltips() {
    const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    tooltipTriggerList.map(function(tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl, {
            trigger: 'hover'
        });
    });
}

// Initialize Bootstrap Popovers
function initializePopovers() {
    const popoverTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="popover"]'));
    popoverTriggerList.map(function(popoverTriggerEl) {
        return new bootstrap.Popover(popoverTriggerEl);
    });
}

// Initialize Form Validation
function initializeFormValidation() {
    const forms = document.querySelectorAll('.needs-validation');
    forms.forEach(form => {
        new FormValidationManager(form);
    });
}

// Setup Global Ajax Handlers
function setupAjaxHandlers() {
    $(document).ajaxStart(function() {
        $('#loading-overlay').fadeIn();
    });

    $(document).ajaxStop(function() {
        $('#loading-overlay').fadeOut();
    });

    $(document).ajaxError(function(event, jqXHR, settings, error) {
        const errorMessage = jqXHR.responseJSON?.message || 'An error occurred while processing your request.';
        showToast(errorMessage, 'error');
    });
}

// Utility Functions
function showToast(message, type = 'success') {
    window.toastManager.show(message, type);
}

function showLoading(element, size = 'md') {
    LoadingManager.show(element, size);
}

function hideLoading(element) {
    LoadingManager.hide(element);
}

// Form Submission Handler
function handleFormSubmit(form, options = {}) {
    const defaultOptions = {
        successMessage: 'Operation completed successfully',
        errorMessage: 'An error occurred',
        redirectUrl: null,
        reloadPage: false
    };
    
    const settings = { ...defaultOptions, ...options };
    
    return new Promise((resolve, reject) => {
        const formData = new FormData(form);
        
        showLoading(form.querySelector('[type="submit"]'));
        
        fetch(form.action, {
            method: form.method,
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                showToast(settings.successMessage, 'success');
                if (settings.redirectUrl) {
                    window.location.href = settings.redirectUrl;
                } else if (settings.reloadPage) {
                    window.location.reload();
                }
                resolve(data);
            } else {
                throw new Error(data.message || settings.errorMessage);
            }
        })
        .catch(error => {
            showToast(error.message, 'error');
            reject(error);
        })
        .finally(() => {
            hideLoading(form.querySelector('[type="submit"]'));
        });
    });
}

// Confirmation Dialog
function showConfirmDialog(options = {}) {
    const defaultOptions = {
        title: 'Confirm Action',
        message: 'Are you sure you want to proceed?',
        confirmText: 'Confirm',
        cancelText: 'Cancel',
        confirmButtonClass: 'btn-primary',
        size: 'md'
    };
    
    const settings = { ...defaultOptions, ...options };
    
    return new Promise((resolve, reject) => {
        const modalId = 'confirm-modal-' + Date.now();
        const modalHtml = `
            <div class="modal fade" id="${modalId}" tabindex="-1" role="dialog" aria-labelledby="${modalId}-title" aria-hidden="true">
                <div class="modal-dialog modal-${settings.size}" role="document">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title" id="${modalId}-title">${settings.title}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            ${settings.message}
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">${settings.cancelText}</button>
                            <button type="button" class="btn ${settings.confirmButtonClass}" id="${modalId}-confirm">${settings.confirmText}</button>
                        </div>
                    </div>
                </div>
            </div>
        `;
        
        document.body.insertAdjacentHTML('beforeend', modalHtml);
        
        const modalElement = document.getElementById(modalId);
        const modal = new bootstrap.Modal(modalElement);
        
        modalElement.querySelector(`#${modalId}-confirm`).addEventListener('click', () => {
            modal.hide();
            resolve(true);
        });
        
        modalElement.addEventListener('hidden.bs.modal', () => {
            modalElement.remove();
            resolve(false);
        });
        
        modal.show();
    });
}

// Handle Print Action
function handlePrint(elementId) {
    const element = document.getElementById(elementId);
    if (!element) return;
    
    const printWindow = window.open('', '_blank');
    printWindow.document.write(`
        <html>
            <head>
                <title>Print</title>
                <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
                <link href="assets/css/style.css" rel="stylesheet">
                <style>
                    @media print {
                        .no-print { display: none !important; }
                    }
                </style>
            </head>
            <body>
                ${element.innerHTML}
                <script>
                    window.onload = function() {
                        window.print();
                        window.onafterprint = function() {
                            window.close();
                        }
                    }
                </script>
            </body>
        </html>
    `);
    printWindow.document.close();
} 