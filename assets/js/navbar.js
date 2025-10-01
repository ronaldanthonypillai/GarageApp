// Namespace for Diesel Garage navbar functionality
const DGNavbar = {
    // Store dropdown instances
    dropdownInstances: new Map(),
    
    // Initialize navbar functionality
    init: function() {
        if (document.querySelector('[data-dg-navbar-initialized]')) {
            return; // Prevent double initialization
        }
        
        this.initializeDropdowns();
        this.setupEventListeners();
        
        // Mark as initialized
        document.querySelector('.navbar').setAttribute('data-dg-navbar-initialized', 'true');
    },
    
    // Initialize dropdown components
    initializeDropdowns: function() {
        const dropdowns = document.querySelectorAll('.navbar .dropdown-toggle');
        dropdowns.forEach(dropdown => {
            // Clean up existing instance if any
            const existingInstance = bootstrap.Dropdown.getInstance(dropdown);
            if (existingInstance) {
                existingInstance.dispose();
            }
            
            // Create new instance with consistent configuration
            const instance = new bootstrap.Dropdown(dropdown, {
                hover: false,
                autoClose: true
            });
            
            // Store instance reference
            this.dropdownInstances.set(dropdown, instance);
        });
    },
    
    // Setup event listeners
    setupEventListeners: function() {
        // Handle dropdown toggle clicks (only for elements with data-bs-toggle="dropdown")
        document.querySelectorAll('.navbar .dropdown-toggle[data-bs-toggle="dropdown"]').forEach(dropdown => {
            dropdown.addEventListener('click', (e) => this.handleDropdownClick(e));
        });
        
        // Handle clicks outside dropdowns
        document.addEventListener('click', (e) => this.handleOutsideClick(e));
        
        // Handle escape key
        document.addEventListener('keydown', (e) => this.handleEscapeKey(e));
        
        // Handle page navigation
        window.addEventListener('popstate', () => this.hideAllDropdowns());
    },
    
    // Handle dropdown toggle clicks
    handleDropdownClick: function(e) {
        e.preventDefault();
        e.stopPropagation();
        
        const dropdown = e.currentTarget;
        const instance = this.dropdownInstances.get(dropdown);
        
        if (instance) {
            // Hide other dropdowns first
            this.hideAllDropdowns(dropdown);
            // Toggle current dropdown
            instance.toggle();
        }
    },
    
    // Handle clicks outside dropdowns
    handleOutsideClick: function(e) {
        if (!e.target.matches('.dropdown-toggle') && !e.target.closest('.dropdown-menu')) {
            this.hideAllDropdowns();
        }
    },
    
    // Handle escape key press
    handleEscapeKey: function(e) {
        if (e.key === 'Escape') {
            this.hideAllDropdowns();
        }
    },
    
    // Hide all dropdowns except the specified one
    hideAllDropdowns: function(except = null) {
        this.dropdownInstances.forEach((instance, element) => {
            if (element !== except) {
                instance.hide();
            }
        });
    }
};

// Initialize when DOM is ready
document.addEventListener('DOMContentLoaded', function() {
    DGNavbar.init();
});

// Use MutationObserver instead of deprecated DOMNodeInserted
const navbarObserver = new MutationObserver(function(mutations) {
    mutations.forEach(function(mutation) {
        if (mutation.addedNodes.length) {
            mutation.addedNodes.forEach(function(node) {
                // Check if added node is an Element and matches navbar
                if (node.nodeType === 1 && node.matches && node.matches('.navbar')) {
        DGNavbar.init();
    }
            });
        }
    });
});

// Start observing the document with the configured parameters
navbarObserver.observe(document.body, { 
    childList: true, 
    subtree: true 
}); 