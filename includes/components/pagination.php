<?php
/**
 * Pagination HTML Template Component
 * 
 * Reusable pagination controls extracted from customers.php
 * Maintains the exact same look and feel as the original
 * 
 * Required variables:
 * - $tableBodyId: ID of the table tbody element (for loading states)
 * - $paginationConfig: Array with pagination configuration options
 */

// Default configuration
$defaultConfig = [
    'tableBodyId' => 'tableBody',
    'rowsPerPageId' => 'rowsPerPage',
    'paginationInfoId' => 'paginationInfo',
    'prevPageBtnId' => 'prevPageBtn',
    'nextPageBtnId' => 'nextPageBtn',
    'pageSizeOptions' => [10, 25, 50, 100],
    'showRowsPerPage' => true,
    'showPaginationInfo' => true
];

// Merge with provided configuration
$config = array_merge($defaultConfig, $paginationConfig ?? []);
?>

<!-- Pagination Controls -->
<div class="d-flex justify-content-between align-items-center mt-2">
    <?php if ($config['showRowsPerPage']): ?>
    <div>
        <label for="<?php echo $config['rowsPerPageId']; ?>" class="me-2">Rows per page:</label>
        <select id="<?php echo $config['rowsPerPageId']; ?>" class="form-select form-select-sm d-inline-block w-auto">
            <?php foreach ($config['pageSizeOptions'] as $option): ?>
            <option value="<?php echo $option; ?>"><?php echo $option; ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php else: ?>
    <div></div> <!-- Empty div to maintain flex layout -->
    <?php endif; ?>
    
    <div class="d-flex align-items-center">
        <?php if ($config['showPaginationInfo']): ?>
        <span id="<?php echo $config['paginationInfoId']; ?>" class="me-3"></span>
        <?php endif; ?>
        <button id="<?php echo $config['prevPageBtnId']; ?>" class="btn btn-outline-secondary btn-sm me-2" disabled>
            <i class="bi bi-chevron-left"></i>
        </button>
        <button id="<?php echo $config['nextPageBtnId']; ?>" class="btn btn-outline-secondary btn-sm" disabled>
            <i class="bi bi-chevron-right"></i>
        </button>
    </div>
</div>
<!-- End Pagination Controls -->
