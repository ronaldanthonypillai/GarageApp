// Global variables for filter state
let currentSearch = '';
let currentCategory = '';
let currentStockStatus = '';
let currentValueRange = '';

// Load More state
let currentOffset = 0;
let totalItems = 0;
let loadedItems = 0;

// Initialize the dashboard when DOM is loaded
document.addEventListener('DOMContentLoaded', function() {
    setupEventListeners();
    setupSearch();
    setupInventoryNotifications();
    setupLoadMore();
});

function setupEventListeners() {
    // Filter form submission
    document.getElementById('filterForm').addEventListener('submit', function(e) {
        e.preventDefault();
        applyFilters();
    });

    // Real-time search
    document.getElementById('searchInput').addEventListener('input', debounce(function() {
        applyFilters();
    }, 300));

    // Filter changes
    document.getElementById('categoryFilter').addEventListener('change', applyFilters);
    document.getElementById('stockStatusFilter').addEventListener('change', applyFilters);
    document.getElementById('valueRangeFilter').addEventListener('change', applyFilters);
}

function setupSearch() {
    const searchInput = document.getElementById('searchInput');
    
    // Add search suggestions/autocomplete here if needed
    searchInput.addEventListener('focus', function() {
        this.select();
    });
}

function applyFilters() {
    currentSearch = document.getElementById('searchInput').value;
    currentCategory = document.getElementById('categoryFilter').value;
    currentStockStatus = document.getElementById('stockStatusFilter').value;
    currentValueRange = document.getElementById('valueRangeFilter').value;
    
    // Reset pagination when filters change
    currentOffset = 0;
    loadedItems = 0;
    totalItems = 0;
    
    loadInventoryData(true);
}

function loadInventoryData(resetOffset = true) {
    if (resetOffset) {
        currentOffset = 0;
        loadedItems = 0;
    }
    
    showLoading(true);
    
    const url = `inventory_dashboard.php?search=${encodeURIComponent(currentSearch)}&category=${encodeURIComponent(currentCategory)}&stock_status=${encodeURIComponent(currentStockStatus)}&value_range=${encodeURIComponent(currentValueRange)}&offset=${currentOffset}`;
    
    fetch(url, {
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
    .then(response => {
        if (!response.ok) {
            throw new Error(`HTTP error! status: ${response.status}`);
        }
        return response.json();
    })
    .then(data => {
        if (data.error) {
            throw new Error(data.message || 'Server error occurred');
        }
        
        updateMetrics(data.metrics);
        
        if (resetOffset) {
            // Replace grid content
            updateInventoryGrid(data.inventory_items);
        } else {
            // Append to existing grid
            appendToInventoryGrid(data.inventory_items);
        }
        
        // Update pagination info
        if (data.pagination) {
            totalItems = data.pagination.total_items;
            loadedItems += data.pagination.loaded_items;
            currentOffset = data.pagination.offset + data.pagination.loaded_items;
            updatePaginationInfo(data.pagination);
        }
        
        updateLowStockAlerts(data.low_stock_items);
        updateURL();
    })
    .catch(error => {
        console.error('Error loading inventory data:', error);
        Swal.fire({
            icon: 'error',
            title: 'Error',
            text: error.message || 'Failed to load inventory data. Please try again.'
        });
    })
    .finally(() => {
        showLoading(false);
    });
}

function updateMetrics(metrics) {
    // Update metric values
    const metricElements = document.querySelectorAll('.metric-value');
    if (metricElements[0]) metricElements[0].textContent = Number(metrics.total_parts).toLocaleString();
    if (metricElements[1]) metricElements[1].textContent = '$' + Number(metrics.total_inventory_value).toLocaleString();
    if (metricElements[2]) metricElements[2].textContent = Number(metrics.total_quantity).toLocaleString();
    if (metricElements[3]) metricElements[3].textContent = metrics.low_stock_count;
    if (metricElements[4]) metricElements[4].textContent = metrics.out_of_stock_count;
    if (metricElements[5]) metricElements[5].textContent = metrics.recent_transactions;
}

function updateInventoryGrid(items) {
    const grid = document.getElementById('inventoryGrid');
    
            if (items.length === 0) {
            grid.innerHTML = `
            <div class="empty-state">
                <div class="empty-state-content">
                    <i class="bi bi-search empty-state-icon"></i>
                    <h4 class="empty-state-title">No items found</h4>
                    <p class="empty-state-message">Try adjusting your search criteria</p>
                </div>
            </div>
        `;
        return;
    }
    
    grid.innerHTML = items.map(item => `
        <div class="inventory-card">
            <div class="part-header">
                <div>
                    <div class="part-id">${escapeHtml(item.part_id)}</div>
                    <div class="part-name">${escapeHtml(item.part_name_number)}</div>
                </div>
                <span class="stock-badge ${item.stock_level}">
                    ${getStockLevelText(item.stock_level)}
                </span>
            </div>

            <div class="stock-progress">
                <div class="progress">
                    <div class="progress-bar ${item.stock_level}" style="width: ${item.stock_percentage}%"></div>
                </div>
                <div class="d-flex justify-content-between mt-1">
                    <small class="text-muted">Stock: ${Number(item.total_stock).toLocaleString()}</small>
                    <small class="text-muted">Min: ${Number(item.min_reorder_point).toLocaleString()}</small>
                </div>
            </div>

            <div class="part-details">
                <div class="detail-item">
                    <div class="detail-value">$${Number(item.avg_unit_cost).toFixed(2)}</div>
                    <div class="detail-label">Unit Cost</div>
                </div>
                <div class="detail-item">
                    <div class="detail-value">$${Number(item.total_value).toLocaleString()}</div>
                    <div class="detail-label">Total Value</div>
                </div>
            </div>

            ${item.description ? `
            <div class="mt-2">
                <small class="text-muted">${escapeHtml(item.description.substring(0, 100))}${item.description.length > 100 ? '...' : ''}</small>
            </div>
            ` : ''}

            <div class="part-actions">
                <a href="inventory_view.php?id=${item.inventory_id}&return_to=dashboard" class="btn-action btn-primary-action">
                    <i class="bi bi-eye me-1"></i>View
                </a>
                <a href="inventory_edit.php?id=${item.inventory_id}&return_to=dashboard" class="btn-action btn-secondary-action">
                    <i class="bi bi-pencil me-1"></i>Edit
                </a>
                <a href="inventory_lot_history.php?part_id=${encodeURIComponent(item.part_id)}" class="btn-action btn-secondary-action">
                    <i class="bi bi-clock-history me-1"></i>History
                </a>
            </div>
        </div>
    `).join('');
}

function updateLowStockAlerts(items) {
    // Update low stock section if needed
    // This would require more complex DOM manipulation
}

function getStockLevelText(level) {
    switch(level) {
        case 'in_stock': return 'In Stock';
        case 'low_stock': return 'Low Stock';
        case 'out_of_stock': return 'Out of Stock';
        default: return 'Unknown';
    }
}


function showLoading(show) {
    const overlay = document.getElementById('loadingOverlay');
    if (show) {
        overlay.classList.remove('d-none');
    } else {
        overlay.classList.add('d-none');
    }
}

function updateURL() {
    const params = new URLSearchParams();
    if (currentSearch) params.set('search', currentSearch);
    if (currentCategory) params.set('category', currentCategory);
    if (currentStockStatus) params.set('stock_status', currentStockStatus);
    if (currentValueRange) params.set('value_range', currentValueRange);
    
    const newURL = window.location.pathname + (params.toString() ? '?' + params.toString() : '');
    window.history.replaceState({}, '', newURL);
}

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

function escapeHtml(text) {
    const map = {
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
    };
    return text ? text.replace(/[&<>"']/g, m => map[m]) : '';
}

// Utility function to format numbers
function number_format(number, decimals = 0) {
    return new Intl.NumberFormat('en-US', {
        minimumFractionDigits: decimals,
        maximumFractionDigits: decimals
    }).format(number);
}

// Initialize filter values from PHP
function initializeFilters(search, category, stockStatus, valueRange) {
    currentSearch = search;
    currentCategory = category;
    currentStockStatus = stockStatus;
    currentValueRange = valueRange;
}

// Setup Load More functionality
function setupLoadMore() {
    const loadMoreBtn = document.getElementById('loadMoreBtn');
    if (!loadMoreBtn) return;

    loadMoreBtn.addEventListener('click', function() {
        loadMoreItems();
    });
}

// Load more items
function loadMoreItems() {
    const loadMoreBtn = document.getElementById('loadMoreBtn');
    const loadMoreSpinner = document.getElementById('loadMoreSpinner');
    
    // Show loading state
    loadMoreBtn.style.display = 'none';
    loadMoreSpinner.classList.remove('d-none');
    
    // Load more data
    loadInventoryData(false);
}

// Append items to existing grid
function appendToInventoryGrid(items) {
    const grid = document.getElementById('inventoryGrid');
    
    if (items.length === 0) {
        return;
    }
    
    // Remove empty state if it exists
    const emptyState = grid.querySelector('.empty-state');
    if (emptyState) {
        emptyState.remove();
    }
    
    // Append new items
    const newItemsHTML = items.map(item => createInventoryCardHTML(item)).join('');
    grid.insertAdjacentHTML('beforeend', newItemsHTML);
}

// Create inventory card HTML
function createInventoryCardHTML(item) {
    return `
        <div class="inventory-card">
            <div class="part-header">
                <div>
                    <div class="part-id">${escapeHtml(item.part_id)}</div>
                    <div class="part-name">${escapeHtml(item.part_name_number)}</div>
                </div>
                <div class="stock-badge ${item.stock_level}">
                    ${getStockLevelText(item.stock_level)}
                </div>
            </div>

            <div class="stock-progress">
                <div class="progress">
                    <div class="progress-bar ${item.stock_level}" 
                         style="width: ${item.stock_percentage}%"></div>
                </div>
                <div class="d-flex justify-content-between mt-1">
                    <small class="text-muted">Stock: ${number_format(item.total_stock)}</small>
                    <small class="text-muted">Min: ${number_format(item.min_reorder_point)}</small>
                </div>
            </div>

            <div class="part-details">
                <div class="detail-item">
                    <div class="detail-value">$${number_format(item.avg_unit_cost, 2)}</div>
                    <div class="detail-label">Unit Cost</div>
                </div>
                <div class="detail-item">
                    <div class="detail-value">$${number_format(item.total_value, 0)}</div>
                    <div class="detail-label">Total Value</div>
                </div>
            </div>

            ${item.description ? `
            <div class="mt-2">
                <small class="text-muted">${escapeHtml(item.description.substring(0, 100))}${item.description.length > 100 ? '...' : ''}</small>
            </div>
            ` : ''}

            <div class="part-actions">
                <a href="inventory_view.php?id=${item.inventory_id}&return_to=dashboard" 
                   class="btn-action btn-primary-action">
                    <i class="bi bi-eye me-1"></i>View
                </a>
                <a href="inventory_edit.php?id=${item.inventory_id}&return_to=dashboard" 
                   class="btn-action btn-secondary-action">
                    <i class="bi bi-pencil me-1"></i>Edit
                </a>
                <a href="inventory_lot_history.php?part_id=${encodeURIComponent(item.part_id)}" 
                   class="btn-action btn-secondary-action">
                    <i class="bi bi-clock-history me-1"></i>History
                </a>
            </div>
        </div>
    `;
}

// Update pagination info
function updatePaginationInfo(pagination) {
    const loadedCountEl = document.getElementById('loadedCount');
    const totalCountEl = document.getElementById('totalCount');
    const loadMoreBtn = document.getElementById('loadMoreBtn');
    const loadMoreSpinner = document.getElementById('loadMoreSpinner');
    
    if (loadedCountEl) loadedCountEl.textContent = loadedItems;
    if (totalCountEl) totalCountEl.textContent = totalItems;
    
    // Show/hide load more button
    if (pagination.has_more) {
        loadMoreBtn.style.display = 'inline-block';
    } else {
        loadMoreBtn.style.display = 'none';
    }
    
    // Hide loading spinner
    loadMoreSpinner.classList.add('d-none');
}

// Setup inventory notification bell
function setupInventoryNotifications() {
    const toggleBtn = document.getElementById('inventoryNotificationToggle');
    const panel = document.getElementById('inventoryNotificationPanel');
    const closeBtn = document.getElementById('closeInventoryNotification');

    if (!toggleBtn || !panel || !closeBtn) return;

    // Toggle notification panel
    toggleBtn.addEventListener('click', function(e) {
        e.stopPropagation();
        const isOpen = panel.classList.contains('show');
        
        if (isOpen) {
            closeNotificationPanel();
        } else {
            openNotificationPanel();
        }
    });

    // Close notification panel
    closeBtn.addEventListener('click', function(e) {
        e.stopPropagation();
        closeNotificationPanel();
    });

    // Close panel when clicking outside
    document.addEventListener('click', function(e) {
        if (!panel.contains(e.target) && !toggleBtn.contains(e.target)) {
            closeNotificationPanel();
        }
    });

    function openNotificationPanel() {
        panel.classList.add('show');
        toggleBtn.classList.add('active');
    }

    function closeNotificationPanel() {
        panel.classList.remove('show');
        toggleBtn.classList.remove('active');
    }
}
