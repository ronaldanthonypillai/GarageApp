/**
 * Pagination JavaScript Component
 * 
 * Reusable pagination functionality extracted from customers.php
 * Maintains the exact same behavior and structure as the original
 */

class PaginationManager {
    constructor(config) {
        // Default configuration
        this.config = {
            // Required
            endpoint: '',                    // AJAX endpoint URL
            tableBodyId: 'tableBody',       // Table tbody element ID
            loadingMessage: 'Loading...',   // Loading message
            errorMessage: 'Error loading data. Please try again.',
            noDataMessage: 'No data found',
            
            // Pagination elements
            rowsPerPageId: 'rowsPerPage',
            paginationInfoId: 'paginationInfo',
            prevPageBtnId: 'prevPageBtn',
            nextPageBtnId: 'nextPageBtn',
            
            // Search elements (optional)
            searchFormId: null,
            searchInputId: null,
            clearSearchBtnId: null,
            
            // Callbacks
            renderDataCallback: null,       // Function to render table data
            
            // Initial values
            currentPage: 1,
            rowsPerPage: 10,
            totalPages: 0,
            totalRecords: 0,
            currentSearch: '',
            
            // Loading config
            loadingColspan: 7,
            
            ...config
        };
        
        // State variables
        this.currentPage = this.config.currentPage;
        this.rowsPerPage = this.config.rowsPerPage;
        this.totalPages = this.config.totalPages;
        this.totalRecords = this.config.totalRecords;
        this.currentSearch = this.config.currentSearch;
        
        this.init();
    }
    
    init() {
        this.setupEventListeners();
        this.loadData();
    }

    setupEventListeners() {
        // Rows per page change
        const rowsPerPageSelect = document.getElementById(this.config.rowsPerPageId);
        if (rowsPerPageSelect) {
            rowsPerPageSelect.value = this.rowsPerPage;
            rowsPerPageSelect.addEventListener('change', () => {
                this.rowsPerPage = parseInt(rowsPerPageSelect.value, 10);
                this.currentPage = 1; // Reset to first page
                this.loadData();
            });
        }

        // Previous page button
        const prevPageBtn = document.getElementById(this.config.prevPageBtnId);
        if (prevPageBtn) {
            prevPageBtn.addEventListener('click', () => {
                if (this.currentPage > 1) {
                    this.currentPage--;
                    this.loadData();
                }
            });
        }

        // Next page button
        const nextPageBtn = document.getElementById(this.config.nextPageBtnId);
        if (nextPageBtn) {
            nextPageBtn.addEventListener('click', () => {
                if (this.currentPage < this.totalPages) {
                    this.currentPage++;
                    this.loadData();
                }
            });
        }
        
        // Search form submission
        if (this.config.searchFormId) {
            const searchForm = document.getElementById(this.config.searchFormId);
            if (searchForm) {
                searchForm.addEventListener('submit', (e) => {
                    e.preventDefault();
                    const searchInput = document.getElementById(this.config.searchInputId);
                    if (searchInput) {
                        this.currentSearch = searchInput.value;
                    }
                    
                    // Get type filter value if present
                    const typeFilter = document.getElementById('typeFilter');
                    if (typeFilter) {
                        const typeValue = typeFilter.value;
                        if (typeValue) {
                            // Update URL with type parameter
                            const url = new URL(window.location.href);
                            url.searchParams.set('type', typeValue);
                            window.history.replaceState({}, '', url);
                        } else {
                            // Remove type parameter if empty
                            const url = new URL(window.location.href);
                            url.searchParams.delete('type');
                            window.history.replaceState({}, '', url);
                        }
                    }
                    
                    // Get has_parts filter value if present
                    const hasPartsFilter = document.getElementById('hasPartsFilter');
                    if (hasPartsFilter) {
                        const hasPartsValue = hasPartsFilter.value;
                        if (hasPartsValue) {
                            // Update URL with has_parts parameter
                            const url = new URL(window.location.href);
                            url.searchParams.set('has_parts', hasPartsValue);
                            window.history.replaceState({}, '', url);
                        } else {
                            // Remove has_parts parameter if empty
                            const url = new URL(window.location.href);
                            url.searchParams.delete('has_parts');
                            window.history.replaceState({}, '', url);
                        }
                    }
                    
                    this.currentPage = 1; // Reset to first page
                    this.loadData();
                });
            }
        }
        
        // Clear search button
        if (this.config.clearSearchBtnId) {
            const clearSearchBtn = document.getElementById(this.config.clearSearchBtnId);
            if (clearSearchBtn) {
                clearSearchBtn.addEventListener('click', () => {
                    const searchInput = document.getElementById(this.config.searchInputId);
                    if (searchInput) {
                        searchInput.value = '';
                        this.currentSearch = '';
                    }
                    
                    // Clear type filter if present
                    const typeFilter = document.getElementById('typeFilter');
                    if (typeFilter) {
                        typeFilter.value = '';
                        // Remove type parameter from URL
                        const url = new URL(window.location.href);
                        url.searchParams.delete('type');
                        window.history.replaceState({}, '', url);
                    }
                    
                    // Clear has_parts filter if present
                    const hasPartsFilter = document.getElementById('hasPartsFilter');
                    if (hasPartsFilter) {
                        hasPartsFilter.value = '';
                        // Remove has_parts parameter from URL
                        const url = new URL(window.location.href);
                        url.searchParams.delete('has_parts');
                        window.history.replaceState({}, '', url);
                    }
                    
                    // Clear sort filter if present
                    const sortFilter = document.getElementById('sortFilter');
                    if (sortFilter) {
                        sortFilter.value = 'name';
                        // Remove sort parameter from URL
                        const url = new URL(window.location.href);
                        url.searchParams.delete('sort');
                        window.history.replaceState({}, '', url);
                    }
                    
                    this.currentPage = 1; // Reset to first page
                    this.loadData();
                });
            }
        }
        
        // Type filter change event (for vehicle type filter)
        const typeFilter = document.getElementById('typeFilter');
        if (typeFilter) {
            typeFilter.addEventListener('change', () => {
                const typeValue = typeFilter.value;
                if (typeValue) {
                    // Update URL with type parameter
                    const url = new URL(window.location.href);
                    url.searchParams.set('type', typeValue);
                    window.history.replaceState({}, '', url);
                } else {
                    // Remove type parameter if empty
                    const url = new URL(window.location.href);
                    url.searchParams.delete('type');
                    window.history.replaceState({}, '', url);
                }
                
                this.currentPage = 1; // Reset to first page
                this.loadData();
            });
        }
    }
    
    loadData() {
        const tableBody = document.getElementById(this.config.tableBodyId);
        if (!tableBody) {
            console.error('Table body element not found:', this.config.tableBodyId);
            return;
        }
        
        // Show loading indicator
        this.showLoading(tableBody);
        
        // Build URL with parameters
        const urlParams = new URLSearchParams();
        urlParams.append('page', this.currentPage);
        urlParams.append('limit', this.rowsPerPage);
        if (this.currentSearch) {
            urlParams.append('search', this.currentSearch);
        }
        
        // Add known parameters from current URL
        const currentUrl = new URL(window.location.href);
        const statusParam = currentUrl.searchParams.get('status');
        if (statusParam) {
            urlParams.append('status', statusParam);
        }
        const typeParam = currentUrl.searchParams.get('type');
        if (typeParam) {
            urlParams.append('type', typeParam);
        }
        const hasPartsParam = currentUrl.searchParams.get('has_parts');
        if (hasPartsParam) {
            urlParams.append('has_parts', hasPartsParam);
        }
        const sortParam = currentUrl.searchParams.get('sort');
        if (sortParam) {
            urlParams.append('sort', sortParam);
        }
        
        // Pass-through any additional query params from the current URL
        // This ensures page-specific filters (e.g., mechanic, priority, date ranges) are preserved
        currentUrl.searchParams.forEach((value, key) => {
            if (!urlParams.has(key) && !['page', 'limit', 'search'].includes(key)) {
                urlParams.append(key, value);
            }
        });
        
        const url = `${this.config.endpoint}?${urlParams.toString()}`;
        
        // Fetch data with AJAX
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
            // Update pagination variables
            if (data.pagination) {
                this.totalPages = data.pagination.totalPages;
                this.totalRecords = data.pagination.totalRecords;
            }
            
            // Render data using callback or default method
            if (this.config.renderDataCallback && typeof this.config.renderDataCallback === 'function') {
                this.config.renderDataCallback(data, tableBody);
            } else {
                this.renderDefaultTable(data, tableBody);
            }
            
            this.updatePaginationInfo();
        })
        .catch(error => {
            console.error('Error loading data:', error);
            this.showError(tableBody);
        });
    }
    
    showLoading(tableBody) {
        tableBody.innerHTML = `
            <tr>
                <td colspan="${this.config.loadingColspan}" class="text-center py-4">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <p class="mt-2">${this.config.loadingMessage}</p>
                </td>
            </tr>`;
    }
    
    showError(tableBody) {
        tableBody.innerHTML = `
            <tr>
                <td colspan="${this.config.loadingColspan}" class="text-center py-4 text-danger">
                    <i class="bi bi-exclamation-triangle fs-1"></i>
                    <p class="mt-3">${this.config.errorMessage}</p>
                </td>
            </tr>`;
    }
    
    showNoData(tableBody) {
        tableBody.innerHTML = `
            <tr>
                <td colspan="${this.config.loadingColspan}" class="text-center py-4">
                    <i class="bi bi-inbox fs-1 text-muted"></i>
                    <p class="mt-3">${this.config.noDataMessage}</p>
                </td>
            </tr>`;
    }
    
    renderDefaultTable(data, tableBody) {
        // Default implementation - should be overridden by renderDataCallback
        tableBody.innerHTML = '';
        
        const dataKey = Object.keys(data).find(key => key !== 'pagination');
        const items = data[dataKey] || [];
        
        if (items.length === 0) {
            this.showNoData(tableBody);
            return;
        }

        // Basic rendering - pages should provide their own renderDataCallback
        items.forEach(item => {
            const row = document.createElement('tr');
            row.innerHTML = `<td colspan="${this.config.loadingColspan}">Data: ${JSON.stringify(item)}</td>`;
            tableBody.appendChild(row);
        });
    }
    
    updatePaginationInfo() {
        const paginationInfo = document.getElementById(this.config.paginationInfoId);
        const prevPageBtn = document.getElementById(this.config.prevPageBtnId);
        const nextPageBtn = document.getElementById(this.config.nextPageBtnId);
        
        if (paginationInfo) {
            if (this.totalRecords === 0) {
                paginationInfo.textContent = '0-0 of 0';
            } else {
                const startRecord = (this.currentPage - 1) * this.rowsPerPage + 1;
                const endRecord = Math.min(this.currentPage * this.rowsPerPage, this.totalRecords);
                paginationInfo.textContent = `${startRecord}-${endRecord} of ${this.totalRecords}`;
            }
        }
        
        if (prevPageBtn) {
            prevPageBtn.disabled = this.currentPage === 1;
        }
        
        if (nextPageBtn) {
            nextPageBtn.disabled = this.currentPage === this.totalPages || this.totalPages === 0;
        }
    }
    
    // Utility function for HTML escaping (from customers.php)
    static escapeHtml(str) {
        if (str === null || str === undefined) return '';
        return str.toString()
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;");
    }
    
    // Public methods for external control
    goToPage(page) {
        if (page >= 1 && page <= this.totalPages) {
            this.currentPage = page;
            this.loadData();
        }
    }

    setSearch(searchTerm) {
        this.currentSearch = searchTerm;
        this.currentPage = 1;
        this.loadData();
    }

    setRowsPerPage(rows) {
        this.rowsPerPage = rows;
        this.currentPage = 1;
        this.loadData();
    }
    
    refresh() {
        this.loadData();
    }
}

// Export for use in other scripts
window.PaginationManager = PaginationManager;
