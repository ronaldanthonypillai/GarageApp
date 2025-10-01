<?php
/**
 * PaginationHelper Class
 * 
 * Centralized pagination logic for all pages in the GarageApp
 * Extracted from customers.php to eliminate code duplication
 */
class PaginationHelper {
    private $conn;
    private $page;
    private $limit;
    private $offset;
    private $totalRecords;
    private $totalPages;

    public function __construct($conn) {
        $this->conn = $conn;
        $this->initializeParameters();
    }
    
    /**
     * Initialize pagination parameters from GET request
     */
    private function initializeParameters() {
        $this->page = isset($_GET['page']) ? intval($_GET['page']) : 1;
        $this->limit = isset($_GET['limit']) ? intval($_GET['limit']) : 10;
        $this->offset = ($this->page - 1) * $this->limit;
        
        // Validate parameters
        if ($this->page < 1) $this->page = 1;
        if ($this->limit < 1) $this->limit = 10;
        if ($this->limit > 100) $this->limit = 100; // Prevent excessive load
    }
    
    /**
     * Get status parameter from GET request
     */
    public function getStatus() {
        return isset($_GET['status']) ? $_GET['status'] : null;
    }
    
    /**
     * Check if this is an AJAX request
     */
    public function isAjaxRequest() {
        return !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && 
               strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest';
    }

    /**
     * Build count query for pagination
     * 
     * @param string $baseQuery - Base SELECT COUNT query
     * @param array $additionalParams - Additional parameters for the query
     * @return array - Array with query and parameters
     */
    public function buildCountQuery($baseQuery, $additionalParams = []) {
        $countQuery = $baseQuery;
        $countParams = $additionalParams;
        
        return ['query' => $countQuery, 'params' => $countParams];
    }
    
    /**
     * Build main data query with pagination
     * 
     * @param string $baseQuery - Base SELECT query
     * @param array $additionalParams - Additional parameters for the query
     * @param string $orderBy - ORDER BY clause (default: empty)
     * @return array - Array with query and parameters
     */
    public function buildDataQuery($baseQuery, $additionalParams = [], $orderBy = '') {
        $query = $baseQuery;
        $params = $additionalParams;
        
        if ($orderBy) {
            $query .= " " . $orderBy;
        }
        
        $query .= " LIMIT ? OFFSET ?";
        $params[] = $this->limit;
        $params[] = $this->offset;
        
        return ['query' => $query, 'params' => $params];
    }
    
    /**
     * Execute count query and calculate pagination info
     * 
     * @param string $countQuery - COUNT query
     * @param array $countParams - Parameters for count query
     */
    public function calculatePagination($countQuery, $countParams = []) {
        $stmt = $this->conn->prepare($countQuery);
        $stmt->execute($countParams);
        $this->totalRecords = $stmt->fetchColumn();
        $this->totalPages = ceil($this->totalRecords / $this->limit);
    }
    
    /**
     * Execute data query and return results
     * 
     * @param string $dataQuery - Data query
     * @param array $dataParams - Parameters for data query
     * @return array - Query results
     */
    public function executeDataQuery($dataQuery, $dataParams = []) {
        $stmt = $this->conn->prepare($dataQuery);
        $stmt->execute($dataParams);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    /**
     * Get pagination info for AJAX response
     * 
     * @return array - Pagination information
     */
    public function getPaginationInfo() {
        return [
                'currentPage' => $this->page,
            'totalPages' => $this->totalPages,
            'totalRecords' => $this->totalRecords,
                'limit' => $this->limit
        ];
    }

    /**
     * Send AJAX response with data and pagination info
     * 
     * @param array $data - Data to return
     * @param string $dataKey - Key name for data in response (default: 'data')
     */
    public function sendAjaxResponse($data, $dataKey = 'data') {
            header('Content-Type: application/json');
            echo json_encode([
            $dataKey => $data,
            'pagination' => $this->getPaginationInfo()
            ]);
            exit;
        }
    
    /**
     * Get individual pagination values
     */
    public function getPage() { return $this->page; }
    public function getLimit() { return $this->limit; }
    public function getOffset() { return $this->offset; }
    public function getTotalRecords() { return $this->totalRecords; }
    public function getTotalPages() { return $this->totalPages; }
    
    /**
     * Get pagination variables for JavaScript initialization
     * 
     * @return array - Variables for JavaScript
     */
    public function getJavaScriptVars() {
        return [
            'currentPage' => $this->page,
            'rowsPerPage' => $this->limit,
            'totalPages' => $this->totalPages,
            'totalRecords' => $this->totalRecords
        ];
    }
}
