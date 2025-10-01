// Initialize view switching
document.addEventListener('DOMContentLoaded', function() {
    // Get view elements
    const boardView = document.getElementById('boardView');
    const calendarView = document.getElementById('calendarView');
    const viewToggleButtons = document.querySelectorAll('[data-view]');

    // Add click event listeners to view toggle buttons
    viewToggleButtons.forEach(button => {
        button.addEventListener('click', function() {
            const view = this.dataset.view;
            switchView(view);
            
            // Update active state of buttons
            viewToggleButtons.forEach(btn => btn.classList.remove('active'));
            this.classList.add('active');

            // Store view preference
            localStorage.setItem('preferredView', view);
        });
    });

    // Load preferred view or default to board
    const preferredView = localStorage.getItem('preferredView') || 'board';
    const preferredButton = document.querySelector(`[data-view="${preferredView}"]`);
    if (preferredButton) {
        preferredButton.click();
    }
});

// Switch between views
function switchView(view) {
    const boardView = document.getElementById('boardView');
    const calendarView = document.getElementById('calendarView');
    
    switch (view) {
        case 'board':
            boardView.classList.remove('d-none');
            calendarView.classList.add('d-none');
            break;
            
        case 'calendar':
            boardView.classList.add('d-none');
            calendarView.classList.remove('d-none');
            // Trigger calendar resize to fix any layout issues
            if (window.calendar) {
                window.calendar.updateSize();
            }
            break;
            
        default:
            console.error('Invalid view:', view);
            return;
    }

    // Update URL without reloading
    const url = new URL(window.location);
    url.searchParams.set('view', view);
    window.history.pushState({}, '', url);

    // Trigger resize event to fix any layout issues
    window.dispatchEvent(new Event('resize'));
}

// Handle browser back/forward
window.addEventListener('popstate', function() {
    const url = new URL(window.location);
    const view = url.searchParams.get('view') || 'board';
    const viewButton = document.querySelector(`[data-view="${view}"]`);
    if (viewButton) {
        viewButton.click();
    }
});

// Handle view-specific keyboard shortcuts
document.addEventListener('keydown', function(e) {
    // Only handle shortcuts if no input is focused
    if (document.activeElement.tagName === 'INPUT' || 
        document.activeElement.tagName === 'TEXTAREA' || 
        document.activeElement.tagName === 'SELECT') {
        return;
    }

    switch (e.key.toLowerCase()) {
        case 'b':
            if (e.ctrlKey || e.metaKey) {
                e.preventDefault();
                const boardButton = document.querySelector('[data-view="board"]');
                if (boardButton) {
                    boardButton.click();
                }
            }
            break;

        case 'c':
            if (e.ctrlKey || e.metaKey) {
                e.preventDefault();
                const calendarButton = document.querySelector('[data-view="calendar"]');
                if (calendarButton) {
                    calendarButton.click();
                }
            }
            break;
    }
});

// Handle calendar view options
document.addEventListener('DOMContentLoaded', function() {
    const viewOptions = document.querySelectorAll('[data-calendar-view]');
    
    viewOptions.forEach(option => {
        option.addEventListener('click', function() {
            const calendarView = this.dataset.calendarView;
            
            // Update calendar view
            if (window.calendar) {
                window.calendar.changeView(calendarView);
                
                // Update active state of options
                viewOptions.forEach(opt => opt.classList.remove('active'));
                this.classList.add('active');
                
                // Store calendar view preference
                localStorage.setItem('preferredCalendarView', calendarView);
            }
        });
    });
    
    // Load preferred calendar view
    const preferredCalendarView = localStorage.getItem('preferredCalendarView') || 'timeGridWeek';
    const preferredOption = document.querySelector(`[data-calendar-view="${preferredCalendarView}"]`);
    if (preferredOption) {
        preferredOption.click();
    }
});

// Handle board view options
document.addEventListener('DOMContentLoaded', function() {
    const groupingOptions = document.querySelectorAll('[data-board-group]');
    
    groupingOptions.forEach(option => {
        option.addEventListener('click', function() {
            const grouping = this.dataset.boardGroup;
            
            // Update board grouping
            updateBoardGrouping(grouping);
            
            // Update active state of options
            groupingOptions.forEach(opt => opt.classList.remove('active'));
            this.classList.add('active');
            
            // Store board grouping preference
            localStorage.setItem('preferredBoardGrouping', grouping);
        });
    });
    
    // Load preferred board grouping
    const preferredGrouping = localStorage.getItem('preferredBoardGrouping') || 'status';
    const preferredOption = document.querySelector(`[data-board-group="${preferredGrouping}"]`);
    if (preferredOption) {
        preferredOption.click();
    }
});

// Update board grouping
function updateBoardGrouping(grouping) {
    const boardContainer = document.getElementById('boardContainer');
    
    switch (grouping) {
        case 'status':
            boardContainer.innerHTML = `
                <div class="row g-4">
                    <div class="col-md-3">
                        <div class="board-column">
                            <div class="board-column-header">
                                <h5 class="mb-0">Unassigned <span id="unassigned-counter" class="badge bg-secondary">0</span></h5>
                            </div>
                            <div id="unassigned-list" class="repair-items-list" data-status="unassigned"></div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="board-column">
                            <div class="board-column-header">
                                <h5 class="mb-0">Scheduled <span id="scheduled-counter" class="badge bg-primary">0</span></h5>
                            </div>
                            <div id="scheduled-list" class="repair-items-list" data-status="scheduled"></div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="board-column">
                            <div class="board-column-header">
                                <h5 class="mb-0">In Progress <span id="in-progress-counter" class="badge bg-warning">0</span></h5>
                            </div>
                            <div id="in-progress-list" class="repair-items-list" data-status="in-progress"></div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="board-column">
                            <div class="board-column-header">
                                <h5 class="mb-0">Completed <span id="completed-counter" class="badge bg-success">0</span></h5>
                            </div>
                            <div id="completed-list" class="repair-items-list" data-status="completed"></div>
                        </div>
                    </div>
                </div>
            `;
            break;
            
        case 'priority':
            boardContainer.innerHTML = `
                <div class="row g-4">
                    <div class="col-md-4">
                        <div class="board-column">
                            <div class="board-column-header">
                                <h5 class="mb-0">High Priority <span id="high-counter" class="badge bg-danger">0</span></h5>
                            </div>
                            <div id="high-list" class="repair-items-list" data-priority="high"></div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="board-column">
                            <div class="board-column-header">
                                <h5 class="mb-0">Medium Priority <span id="medium-counter" class="badge bg-warning">0</span></h5>
                            </div>
                            <div id="medium-list" class="repair-items-list" data-priority="medium"></div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="board-column">
                            <div class="board-column-header">
                                <h5 class="mb-0">Low Priority <span id="low-counter" class="badge bg-success">0</span></h5>
                            </div>
                            <div id="low-list" class="repair-items-list" data-priority="low"></div>
                        </div>
                    </div>
                </div>
            `;
            break;
            
        case 'mechanic':
            // Fetch mechanics and create columns dynamically
            fetch('/api/mechanics/list.php')
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        const columns = data.mechanics.map(mechanic => `
                            <div class="col-md-4 mb-4">
                                <div class="board-column">
                                    <div class="board-column-header">
                                        <h5 class="mb-0">${mechanic.name} <span id="mechanic-${mechanic.mechanic_id}-counter" class="badge bg-secondary">0</span></h5>
                                    </div>
                                    <div id="mechanic-${mechanic.mechanic_id}-list" class="repair-items-list" data-mechanic-id="${mechanic.mechanic_id}"></div>
                                </div>
                            </div>
                        `).join('');
                        
                        boardContainer.innerHTML = `
                            <div class="row g-4">
                                <div class="col-md-4 mb-4">
                                    <div class="board-column">
                                        <div class="board-column-header">
                                            <h5 class="mb-0">Unassigned <span id="unassigned-counter" class="badge bg-secondary">0</span></h5>
                                        </div>
                                        <div id="unassigned-list" class="repair-items-list" data-mechanic-id=""></div>
                                    </div>
                                </div>
                                ${columns}
                            </div>
                        `;
                    }
                })
                .catch(error => {
                    console.error('Error fetching mechanics:', error);
                    showToast(error.message, 'error');
                });
            break;
    }
    
    // Reinitialize Sortable for new lists
    initializeSortable();
    
    // Reapply filters to populate new lists
    applyFilters();
} 