<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/init.php';

// Check if VIN is provided
if (!isset($_GET['vin'])) {
    http_response_code(400);
    echo json_encode(['error' => 'VIN parameter is required']);
    exit;
}

$vin = trim($_GET['vin']);

// Validate VIN format (17 characters alphanumeric)
if (!preg_match('/^[A-HJ-NPR-Z0-9]{17}$/', $vin)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid VIN format']);
    exit;
}

try {
    // Call NHTSA API
    $url = "https://vpic.nhtsa.dot.gov/api/vehicles/decodevin/" . urlencode($vin) . "?format=json";
    $response = file_get_contents($url);
    
    if ($response === false) {
        throw new Exception('Failed to fetch data from NHTSA API');
    }
    
    $data = json_decode($response, true);
    
    if (!$data || !isset($data['Results'])) {
        throw new Exception('Invalid response from NHTSA API');
    }
    
    // Extract relevant vehicle information
    $vehicleInfo = [];
    foreach ($data['Results'] as $result) {
        if ($result['Value'] !== null && $result['Value'] !== '') {
            switch ($result['Variable']) {
                case 'Make':
                    $vehicleInfo['make'] = $result['Value'];
                    break;
                case 'Model':
                    $vehicleInfo['model'] = $result['Value'];
                    break;
                case 'Model Year':
                    $vehicleInfo['year'] = $result['Value'];
                    break;
                case 'Trim':
                    $vehicleInfo['trim'] = $result['Value'];
                    break;
            }
        }
    }
    
    // Return the decoded vehicle information
    echo json_encode([
        'success' => true,
        'data' => $vehicleInfo
    ]);

} catch (Exception $e) {
    error_log("VIN Lookup Error for VIN {$vin}: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'VIN lookup failed: ' . $e->getMessage()
    ]);
} 