// Toast Notification System
class ToastManager {
    constructor() {
        this.createToastContainer();
    }

    createToastContainer() {
        if (!document.getElementById('toast-container')) {
            const container = document.createElement('div');
            container.id = 'toast-container';
            container.className = 'position-fixed bottom-0 end-0 p-3';
            container.style.zIndex = '1050';
            document.body.appendChild(container);
        }
    }

    show(message, type = 'success', duration = 3000) {
        const toast = document.createElement('div');
        const id = 'toast-' + Date.now();
        const bgClass = this.getBackgroundClass(type);
        
        toast.id = id;
        toast.className = `toast ${bgClass} text-white`;
        toast.setAttribute('role', 'alert');
        toast.setAttribute('aria-live', 'assertive');
        toast.setAttribute('aria-atomic', 'true');
        
        toast.innerHTML = `
            <div class="d-flex">
                <div class="toast-body">
                    ${this.getIcon(type)} ${message}
                </div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
            </div>
        `;
        
        document.getElementById('toast-container').appendChild(toast);
        const bsToast = new bootstrap.Toast(toast, { delay: duration });
        bsToast.show();
        
        toast.addEventListener('hidden.bs.toast', () => {
            toast.remove();
        });
    }

    getBackgroundClass(type) {
        const types = {
            success: 'bg-success',
            error: 'bg-danger',
            warning: 'bg-warning',
            info: 'bg-info'
        };
        return types[type] || types.info;
    }

    getIcon(type) {
        const icons = {
            success: '<i class="bi bi-check-circle-fill me-2"></i>',
            error: '<i class="bi bi-x-circle-fill me-2"></i>',
            warning: '<i class="bi bi-exclamation-triangle-fill me-2"></i>',
            info: '<i class="bi bi-info-circle-fill me-2"></i>'
        };
        return icons[type] || icons.info;
    }
}

// Loading State Manager
class LoadingManager {
    static show(element, size = 'md') {
        const spinner = this.createSpinner(size);
        const originalContent = element.innerHTML;
        
        element.setAttribute('data-original-content', originalContent);
        element.innerHTML = spinner;
        element.disabled = true;
    }

    static hide(element) {
        const originalContent = element.getAttribute('data-original-content');
        if (originalContent) {
            element.innerHTML = originalContent;
            element.removeAttribute('data-original-content');
            element.disabled = false;
        }
    }

    static createSpinner(size) {
        const sizes = {
            sm: 'spinner-border-sm',
            md: '',
            lg: 'spinner-border-lg'
        };
        const spinnerSize = sizes[size] || sizes.md;
        return `
            <span class="spinner-border ${spinnerSize}" role="status">
                <span class="visually-hidden">Loading...</span>
            </span>
        `;
    }
}

// Form Validation Manager
class FormValidationManager {
    constructor(form) {
        this.form = form;
        this.setupValidation();
    }

    setupValidation() {
        this.form.addEventListener('submit', (e) => this.handleSubmit(e));
        this.setupFieldValidation();
    }

    setupFieldValidation() {
        const inputs = this.form.querySelectorAll('input, select, textarea');
        inputs.forEach(input => {
            input.addEventListener('blur', () => this.validateField(input));
            input.addEventListener('input', () => this.validateField(input));
        });
    }

    validateField(field) {
        const validityState = field.validity;
        const feedback = this.getOrCreateFeedback(field);
        
        if (validityState.valid) {
            field.classList.remove('is-invalid');
            field.classList.add('is-valid');
            feedback.className = 'valid-feedback';
            feedback.textContent = 'Looks good!';
        } else {
            field.classList.remove('is-valid');
            field.classList.add('is-invalid');
            feedback.className = 'invalid-feedback';
            feedback.textContent = this.getValidationMessage(field);
        }
    }

    getOrCreateFeedback(field) {
        let feedback = field.nextElementSibling;
        if (!feedback || !feedback.classList.contains('valid-feedback') && !feedback.classList.contains('invalid-feedback')) {
            feedback = document.createElement('div');
            field.parentNode.insertBefore(feedback, field.nextSibling);
        }
        return feedback;
    }

    getValidationMessage(field) {
        const validity = field.validity;
        
        if (validity.valueMissing) return 'This field is required';
        if (validity.typeMismatch) {
            if (field.type === 'email') return 'Please enter a valid email address';
            if (field.type === 'url') return 'Please enter a valid URL';
        }
        if (validity.patternMismatch) return `Please match the requested format`;
        if (validity.tooShort) return `Please lengthen this text to ${field.minLength} characters or more`;
        if (validity.tooLong) return `Please shorten this text to ${field.maxLength} characters or less`;
        if (validity.rangeUnderflow) return `Please select a value that is no less than ${field.min}`;
        if (validity.rangeOverflow) return `Please select a value that is no more than ${field.max}`;
        
        return field.validationMessage || 'Please enter a valid value';
    }

    handleSubmit(e) {
        if (!this.form.checkValidity()) {
            e.preventDefault();
            e.stopPropagation();
        }
        
        this.form.classList.add('was-validated');
    }
}

// Initialize components
document.addEventListener('DOMContentLoaded', () => {
    // Initialize toast manager
    window.toastManager = new ToastManager();
    
    // Initialize form validation for all forms
    document.querySelectorAll('form').forEach(form => {
        new FormValidationManager(form);
    });
}); 