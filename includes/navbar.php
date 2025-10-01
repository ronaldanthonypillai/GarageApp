<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container-fluid">
        <a class="navbar-brand d-flex align-items-center" href="index.php">
            <i class="bi bi-tools me-2"></i>
            <span class="fw-bold">Diesel Garage</span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav">
                <!-- Operations Group -->
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" id="operationsDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-clipboard-check me-2"></i>
                        <span>Operations</span>
                    </a>
                    <ul class="dropdown-menu shadow-lg">
                        <li>
                            <a class="dropdown-item d-flex align-items-center" href="work_orders.php">
                                <i class="bi bi-clipboard-check me-2"></i>
                                <div>
                                    <span>Work Orders</span>
                                    <small class="d-block text-muted">Manage service requests</small>
                                </div>
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item d-flex align-items-center" href="schedule.php">
                                <i class="bi bi-calendar3 me-2"></i>
                                <div>
                                    <span>Schedule Center</span>
                                    <small class="d-block text-muted">Manage all work assignments</small>
                                </div>
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item d-flex align-items-center" href="perform_repair.php">
                                <i class="bi bi-tools me-2"></i>
                                <div>
                                    <span>Perform Repair</span>
                                    <small class="d-block text-muted">Execute repairs</small>
                                </div>
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item d-flex align-items-center" href="approve_parts.php">
                                <i class="bi bi-check-circle me-2"></i>
                                <div>
                                    <span>Approve Parts</span>
                                    <small class="d-block text-muted">Review part requests</small>
                                </div>
                            </a>
                        </li>
                    </ul>
                </li>

                <!-- Services Group -->
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" id="servicesDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-wrench me-2"></i>
                        <span>Services</span>
                    </a>
                    <ul class="dropdown-menu shadow-lg">
                        <li>
                            <a class="dropdown-item d-flex align-items-center" href="defect_catalog.php">
                                <i class="bi bi-collection me-2"></i>
                                <div>
                                    <span>Defect Catalog</span>
                                    <small class="d-block text-muted">Defect type library</small>
                                </div>
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item d-flex align-items-center" href="repair_items.php">
                                <i class="bi bi-wrench me-2"></i>
                                <div>
                                    <span>Repair Items</span>
                                    <small class="d-block text-muted">Service catalog</small>
                                </div>
                            </a>
                        </li>
                    </ul>
                </li>

                <!-- Fleet & Assets Group -->
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" id="assetsDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-truck me-2"></i>
                        <span>Fleet & Assets</span>
                    </a>
                    <ul class="dropdown-menu shadow-lg">
                        <li>
                            <a class="dropdown-item d-flex align-items-center" href="vehicles.php">
                                <i class="bi bi-truck me-2"></i>
                                <div>
                                    <span>Vehicles</span>
                                    <small class="d-block text-muted">Manage fleet</small>
                                </div>
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item d-flex align-items-center" href="vehicle_types.php">
                                <i class="bi bi-tags me-2"></i>
                                <div>
                                    <span>Vehicle Types</span>
                                    <small class="d-block text-muted">Manage vehicle categories</small>
                                </div>
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item d-flex align-items-center" href="bays.php">
                                <i class="bi bi-building me-2"></i>
                                <div>
                                    <span>Service Bays</span>
                                    <small class="d-block text-muted">Manage service bays</small>
                                </div>
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item d-flex align-items-center" href="inventory.php">
                                <i class="bi bi-box-seam me-2"></i>
                                <div>
                                    <span>Inventory</span>
                                    <small class="d-block text-muted">Track parts</small>
                                </div>
                            </a>
                        </li>
                    </ul>
                </li>

                <!-- People Group -->
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" id="peopleDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-people me-2"></i>
                        <span>People</span>
                    </a>
                    <ul class="dropdown-menu shadow-lg">
                        <li>
                            <a class="dropdown-item d-flex align-items-center" href="customers.php">
                                <i class="bi bi-people me-2"></i>
                                <div>
                                    <span>Customers</span>
                                    <small class="d-block text-muted">Client management</small>
                                </div>
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item d-flex align-items-center" href="mechanics.php">
                                <i class="bi bi-person-workspace me-2"></i>
                                <div>
                                    <span>Mechanics</span>
                                    <small class="d-block text-muted">Staff management</small>
                                </div>
                            </a>
                        </li>
                    </ul>
                </li>

                <!-- Financial Group -->
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" id="financialDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-cash-stack me-2"></i>
                        <span>Financial</span>
                    </a>
                    <ul class="dropdown-menu shadow-lg">
                        <li>
                            <a class="dropdown-item d-flex align-items-center" href="invoices.php">
                                <i class="bi bi-file-earmark-text me-2"></i>
                                <div>
                                    <span>Invoices</span>
                                    <small class="d-block text-muted">Billing & payments</small>
                                </div>
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item d-flex align-items-center" href="reports.php">
                                <i class="bi bi-graph-up me-2"></i>
                                <div>
                                    <span>Reports</span>
                                    <small class="d-block text-muted">Analytics & insights</small>
                                </div>
                            </a>
                        </li>
                    </ul>
                </li>
            </ul>

            <!-- Account and User Menu -->
            <ul class="navbar-nav ms-auto">
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" id="accountDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-person-circle me-2"></i>
                        <span><?php echo isset($_SESSION['name']) ? $_SESSION['name'] : (isset($_SESSION['role']) ? ucfirst($_SESSION['role']) : 'Profile'); ?></span>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end shadow-lg">
                        <?php if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin'): ?>
                        <li>
                            <a class="dropdown-item d-flex align-items-center" href="users.php">
                                <i class="bi bi-people me-2"></i>
                                <div>
                                    <span>User Management</span>
                                    <small class="d-block text-muted">System access control</small>
                                </div>
                            </a>
                        </li>
                        <?php endif; ?>
                        <li>
                            <a class="dropdown-item d-flex align-items-center" href="user_profile.php">
                                <i class="bi bi-person-circle me-2"></i>
                                <div>
                                    <span>My Profile</span>
                                    <small class="d-block text-muted">Account settings</small>
                                </div>
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item d-flex align-items-center text-danger" href="logout.php">
                                <i class="bi bi-box-arrow-right me-2"></i>
                                <div>
                                    <span>Logout</span>
                                    <small class="d-block text-muted">End your session</small>
                                </div>
                            </a>
                        </li>
                    </ul>
                </li>
            </ul>
        </div>
    </div>
</nav>

<style>
/* Enhanced Navbar Styles */
.navbar {
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    z-index: 1030;
    position: relative;
}

.navbar-brand {
    font-size: 1.25rem;
}

.nav-link {
    padding: 0.5rem 1rem;
    transition: all 0.2s ease;
}

.nav-link:hover {
    background-color: rgba(255,255,255,0.1);
    border-radius: 0.25rem;
}

.dropdown-menu {
    border: none;
    border-radius: 0.5rem;
    padding: 0.5rem;
}

.dropdown-item {
    padding: 0.75rem 1rem;
    border-radius: 0.25rem;
    transition: all 0.2s ease;
}

.dropdown-item:hover {
    background-color: rgba(0,0,0,0.05);
}

.dropdown-item small {
    font-size: 0.75rem;
}

/* Active state for current page */
.nav-item .nav-link.active {
    background-color: rgba(255,255,255,0.1);
    border-radius: 0.25rem;
}

/* Ensure dropdown appears above other content */
.dropdown-menu {
    z-index: 1050 !important;
    position: absolute !important;
}

.navbar .dropdown-menu {
    z-index: 1050 !important;
    position: absolute !important;
    top: 100% !important;
    left: auto !important;
    right: 0 !important;
}

/* Mobile responsiveness */
@media (max-width: 991.98px) {
    .navbar-nav {
        padding: 1rem 0;
    }
    
    .nav-item {
        margin: 0.25rem 0;
    }
    
    .dropdown-menu {
        border: none;
        box-shadow: none;
        z-index: 1050 !important;
    }
}
</style>

<script>
// Add active class to current page
document.addEventListener('DOMContentLoaded', function() {
    const currentPath = window.location.pathname;
    const navLinks = document.querySelectorAll('.nav-link');
    
    navLinks.forEach(link => {
        if (link.getAttribute('href') === currentPath.split('/').pop()) {
            link.classList.add('active');
        }
    });
});
</script> 