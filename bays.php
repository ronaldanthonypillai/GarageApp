<?php
require_once 'includes/init.php';
require_once 'includes/session_config.php';
require_once 'includes/auth_check.php';
require_once 'config/database.php';

// Get all bays with their real-time status (checking if they're currently in use)
$query = "
    SELECT rb.*,
    CASE 
        WHEN EXISTS (
            SELECT 1 FROM mechanic_assignments ma 
            WHERE ma.bay_id = rb.bay_id 
            AND ma.status = 'In Progress'
        ) THEN 'In Use'
        ELSE rb.status
    END as effective_status
    FROM repair_bays rb
    ORDER BY rb.bay_number
";
$bays = $conn->query($query)->fetchAll();

// Set page title for header
$page_title = "Service Bays";
?>

<?php include 'includes/header.php'; ?>

<div class="container-fluid">
    <!-- Page Header -->
    <div class="d-flex justify-content-between align-items-center mb-4 px-3">
        <h2 class="mb-0">Service Bay Management</h2>
        <div>
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#bayModal">
                <i class="bi bi-plus-circle"></i> Add New Bay
            </button>
        </div>
    </div>

    <!-- Status Filter -->
    <div class="card mb-3">
        <div class="card-body">
            <div class="row align-items-center">
                <div class="col-md-6">
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-search"></i></span>
                        <input type="text" class="form-control" id="searchBay" placeholder="Search bays...">
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="btn-group float-end" role="group">
                        <button type="button" class="btn active" style="border-color: #455a64; color: #fff; background-color: #455a64; font-weight: 500;" data-filter="all">All</button>
                        <button type="button" class="btn" style="border-color: #2e7d32; color: #2e7d32; font-weight: 500;" data-filter="active">Active</button>
                        <button type="button" class="btn" style="border-color: #e65100; color: #e65100; font-weight: 500;" data-filter="maintenance">Maintenance</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bays Grid -->
    <div class="row g-4" id="baysGrid">
        <?php foreach ($bays as $bay): ?>
        <div class="col-xl-3 col-md-6">
            <div class="card h-100" style="border-left: 4px solid <?php echo $bay['effective_status'] == 'Available' ? '#2e7d32' : ($bay['effective_status'] == 'In Use' ? '#0d6efd' : '#e65100'); ?>; transition: transform 0.2s; overflow: hidden;" onmouseover="this.style.transform='translateY(-5px)'" onmouseout="this.style.transform='translateY(0)'">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0">Bay <?php echo htmlspecialchars($bay['bay_number']); ?></h5>
                    <span class="badge" style="background-color: <?php echo $bay['effective_status'] == 'Available' ? '#2e7d32' : ($bay['effective_status'] == 'In Use' ? '#0d6efd' : '#e65100'); ?>; color: #ffffff; font-weight: 500; padding: 0.5em 0.8em;">
                        <?php echo $bay['effective_status']; ?>
                    </span>
                </div>
                <div class="card-body">
                    <div class="mb-2">
                        <strong>Name:</strong> <?php echo htmlspecialchars($bay['bay_name']); ?>
                    </div>
                    <div class="mb-2">
                        <strong>Description: </strong><?php echo htmlspecialchars($bay['description']); ?>
                    </div>
                </div>
                <div class="card-footer bg-transparent border-top-0">
                    <div class="btn-group w-100">
                                                    <button class="btn btn-sm" style="border-color: #0d6efd; color: #0d6efd; font-weight: 500;" onclick="editBay(<?php echo $bay['bay_id']; ?>)">
                                <i class="bi bi-pencil"></i> Edit
                            </button>
                        <?php if ($bay['effective_status'] == 'Available'): ?>
                            <button class="btn btn-sm" style="border-color: #e65100; color: #e65100; font-weight: 500;" onclick="setToMaintenance(<?php echo $bay['bay_id']; ?>)">
                                <i class="bi bi-tools"></i> Set to Maintenance
                            </button>
                        <?php elseif ($bay['effective_status'] == 'Maintenance'): ?>
                            <button class="btn btn-sm" style="border-color: #2e7d32; color: #2e7d32; font-weight: 500;" onclick="setToAvailable(<?php echo $bay['bay_id']; ?>)">
                                <i class="bi bi-check-circle"></i> Set to Available
                            </button>
                        <?php else: ?>
                            <button class="btn btn-sm" style="border-color: #757575; color: #757575; font-weight: 500;" disabled>
                                <i class="bi bi-lock"></i> In Use
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- Add/Edit Bay Modal -->
<div class="modal fade" id="bayModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalTitle">Add New Bay</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="bayForm">
                <input type="hidden" id="bay_id" name="bay_id">
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="bay_number" class="form-label">Bay Number*</label>
                        <input type="text" class="form-control" id="bay_number" name="bay_number" required>
                    </div>
                    <div class="mb-3">
                        <label for="bay_name" class="form-label">Name*</label>
                        <input type="text" class="form-control" id="bay_name" name="bay_name" required>
                    </div>
                    <div class="mb-3">
                        <label for="description" class="form-label">Description</label>
                        <textarea class="form-control" id="description" name="description" rows="3"></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label d-block">Set Bay Status</label>
                        <div class="form-check form-check-inline">
                            <input class="form-check-input" type="radio" name="status" id="status_available" value="Available" checked style="accent-color: #2e7d32;">
                            <label class="form-check-label" for="status_available" style="color: #2e7d32; font-weight: 500;">Available</label>
                        </div>
                        <div class="form-check form-check-inline">
                            <input class="form-check-input" type="radio" name="status" id="status_maintenance" value="Maintenance" style="accent-color: #e65100;">
                            <label class="form-check-label" for="status_maintenance" style="color: #e65100; font-weight: 500;">Maintenance</label>
                        </div>
                        <div class="mt-2 small text-muted">
                            <i class="bi bi-info-circle"></i> "In Use" status is automatically managed by the system based on active mechanic assignments.
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Bay</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Reset modal when opening for new bay
document.querySelector('[data-bs-target="#bayModal"]').addEventListener('click', function() {
    document.getElementById('modalTitle').textContent = 'Add New Bay';
    document.getElementById('bayForm').reset();
    document.getElementById('bay_id').value = '';
    // Remove any existing alert messages
    const existingAlerts = document.querySelectorAll('.modal-body .alert');
    existingAlerts.forEach(alert => alert.remove());
    // Enable status radio buttons
    document.querySelectorAll('input[name="status"]').forEach(radio => {
        radio.disabled = false;
    });
});

// Form submission handling
document.getElementById('bayForm').addEventListener('submit', function(e) {
    e.preventDefault();
    
    // Get form data as an object
    const formData = new FormData(this);
    const data = {};
    formData.forEach((value, key) => {
        data[key] = value;
    });
    
    const bayId = document.getElementById('bay_id').value;
    const endpoint = bayId ? './api/update_bay.php' : './api/add_bay.php';

    // Log form data for debugging
    console.log('Submitting form data:', data);

    fetch(endpoint, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
        },
        body: JSON.stringify(data),
        credentials: 'same-origin'
    })
    .then(response => {
        if (!response.ok) {
            throw new Error(`HTTP error! status: ${response.status}`);
        }
        return response.json();
    })
    .then(data => {
        console.log('Response data:', data);
        if (data.success) {
            Swal.fire({
                icon: 'success',
                title: 'Success!',
                text: bayId ? 'Bay updated successfully!' : 'Bay added successfully!',
                timer: 1500,
                showConfirmButton: false
            }).then(() => {
                location.reload();
            });
        } else {
            Swal.fire({
                icon: 'error',
                title: 'Error',
                text: data.message || 'An error occurred while processing your request'
            });
        }
    })
    .catch(error => {
        console.error('Error:', error);
        Swal.fire({
            icon: 'error',
            title: 'Error',
            text: 'An error occurred while processing your request: ' + error.message
        });
    });
});

function editBay(bayId) {
    fetch(`./api/get_bay.php?bay_id=${bayId}`, {
        credentials: 'same-origin'
    })
    .then(response => {
        if (!response.ok) {
            return response.json().then(data => {
                throw new Error(data.message || `Server error: ${response.status}`);
            });
        }
        return response.json();
    })
    .then(data => {
        if (data.success && data.data) {
            const bay = data.data;
            document.getElementById('bay_id').value = bay.bay_id;
            document.getElementById('bay_number').value = bay.bay_number;
            document.getElementById('bay_name').value = bay.bay_name;
            document.getElementById('description').value = bay.description || '';

            // Find and check the correct status radio button
            const statusInput = document.querySelector(`input[name="status"][value="${bay.status}"]`);
            if (statusInput) {
                statusInput.checked = true;
            }
            
            // If bay is in use by a mechanic, disable status options and show warning
            if (bay.is_in_use == 1) {
                document.querySelectorAll('input[name="status"]').forEach(radio => {
                    radio.disabled = true;
                });
                // Add a note about the bay being in use
                const statusContainer = document.querySelector('.modal-body');
                const noteDiv = document.createElement('div');
                noteDiv.className = 'alert alert-info mt-3';
                noteDiv.innerHTML = '<i class="bi bi-info-circle"></i> This bay is currently in use by a mechanic and its status cannot be changed.';
                statusContainer.appendChild(noteDiv);
            } else {
                document.querySelectorAll('input[name="status"]').forEach(radio => {
                    radio.disabled = false;
                });
            }
            
            document.getElementById('modalTitle').textContent = 'Edit Bay';
            const modal = new bootstrap.Modal(document.getElementById('bayModal'));
            modal.show();
        } else {
            throw new Error(data.message || 'Error loading bay data');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        Swal.fire({
            icon: 'error',
            title: 'Error',
            text: error.message || 'Error loading bay data'
        });
    });
}

function setToMaintenance(bayId) {
    Swal.fire({
        title: 'Set Bay to Maintenance?',
        text: 'Are you sure you want to set this bay to maintenance? This will mark it as unavailable for assignments.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#e65100',
        cancelButtonColor: '#757575',
        confirmButtonText: 'Yes, set to maintenance',
        cancelButtonText: 'Cancel'
    }).then((result) => {
        if (result.isConfirmed) {
            fetch('./api/delete_bay.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({ bay_id: bayId }),
                credentials: 'same-origin'
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Success!',
                        text: 'Bay has been set to maintenance successfully!',
                        timer: 1500,
                        showConfirmButton: false
                    }).then(() => {
                        location.reload();
                    });
                } else {
                    throw new Error(data.message || 'Failed to set bay to maintenance');
                }
            })
            .catch(error => {
                Swal.fire({
                    icon: 'error',
                    title: 'Error',
                    text: 'Failed to set bay to maintenance: ' + error.message
                });
            });
        }
    });
}

function setToAvailable(bayId) {
    Swal.fire({
        title: 'Set Bay to Available?',
        text: 'Are you sure you want to set this bay to available? This will make it available for assignments.',
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#2e7d32',
        cancelButtonColor: '#757575',
        confirmButtonText: 'Yes, set to available',
        cancelButtonText: 'Cancel'
    }).then((result) => {
        if (result.isConfirmed) {
            fetch('./api/update_bay.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({ 
                    bay_id: bayId,
                    status: 'Available'
                }),
                credentials: 'same-origin'
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Success!',
                        text: 'Bay has been set to available successfully!',
                        timer: 1500,
                        showConfirmButton: false
                    }).then(() => {
                        location.reload();
                    });
                } else {
                    throw new Error(data.message || 'Failed to set bay to available');
                }
            })
            .catch(error => {
                Swal.fire({
                    icon: 'error',
                    title: 'Error',
                    text: 'Failed to set bay to available: ' + error.message
                });
            });
        }
    });
}

// Search functionality
document.getElementById('searchBay').addEventListener('input', function(e) {
    const searchText = e.target.value.toLowerCase();
    const cards = document.querySelectorAll('#baysGrid .col-xl-3');
    
    cards.forEach(card => {
        const bayNumber = card.querySelector('h5').textContent.toLowerCase();
        const bayName = card.querySelector('.card-body').textContent.toLowerCase();
        const shouldShow = bayNumber.includes(searchText) || bayName.includes(searchText);
        card.style.display = shouldShow ? '' : 'none';
    });
});

// Filter functionality
document.querySelectorAll('[data-filter]').forEach(button => {
    button.addEventListener('click', function() {
        const filter = this.dataset.filter;
        const cards = document.querySelectorAll('#baysGrid .col-xl-3');
        
        // Update active button
        document.querySelectorAll('[data-filter]').forEach(btn => {
            btn.classList.remove('active');
            btn.style.backgroundColor = '';
            btn.style.color = btn.style.borderColor;
        });
        this.classList.add('active');
        this.style.backgroundColor = this.style.borderColor;
        this.style.color = '#ffffff';
        
        cards.forEach(card => {
            const status = card.querySelector('.badge').textContent.trim();
            if (filter === 'all') {
                card.style.display = '';
            } else if (filter === 'active') {
                card.style.display = (status === 'Available' || status === 'In Use') ? '' : 'none';
            } else if (filter === 'maintenance') {
                card.style.display = status === 'Maintenance' ? '' : 'none';
            }
        });
    });
});
    </script>

    </div>

<?php include 'includes/footer.php'; ?> 