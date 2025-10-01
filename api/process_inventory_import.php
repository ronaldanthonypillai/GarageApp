<?php
/**
 * Inventory Import Processor API
 * 
 * Processes Excel files for bulk inventory import using PhpSpreadsheet
 */

// Ensure proper error handling
error_reporting(E_ALL);
ini_set('display_errors', 0);

require_once '../includes/session_config.php';
require_once '../includes/auth_check.php';
require_once '../config/database.php';
require_once '../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

// Set JSON response headers
header('Content-Type: application/json');

// Function to send JSON response
function sendJsonResponse($success, $message, $data = null, $statusCode = 200) {
    http_response_code($statusCode);
    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data' => $data
    ]);
    exit;
}

// Check request method
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJsonResponse(false, 'Method not allowed. Only POST requests are accepted.', null, 405);
}

// Verify CSRF token
if (!isset($_POST['csrf_token']) || !isset($_SESSION['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
    sendJsonResponse(false, 'Security token validation failed.', null, 403);
}

// Check if file was uploaded
if (!isset($_FILES['excelFile']) || $_FILES['excelFile']['error'] !== UPLOAD_ERR_OK) {
    $errorMessage = isset($_FILES['excelFile']) ? 'Upload error: ' . $_FILES['excelFile']['error'] : 'No file uploaded';
    sendJsonResponse(false, $errorMessage, null, 400);
}

// Get duplicate handling preference
$duplicateHandling = 'create'; // Always create new entries

try {
    // Create upload directory if it doesn't exist
    $uploadDir = '../uploads/temp/';
    if (!file_exists($uploadDir)) {
        if (!mkdir($uploadDir, 0755, true)) {
            throw new Exception('Failed to create upload directory: ' . error_get_last()['message']);
        }
        chmod($uploadDir, 0755);
    }
    
    if (!is_writable($uploadDir)) {
        throw new Exception('Upload directory is not writable: ' . $uploadDir);
    }
    
    // Generate unique filename
    $tempFile = $uploadDir . uniqid('import_', true) . '.xlsx';
    
    // Move uploaded file
    if (!move_uploaded_file($_FILES['excelFile']['tmp_name'], $tempFile)) {
        throw new Exception('Failed to move uploaded file: ' . error_get_last()['message']);
    }
    
    // Identify file type and create reader
    $inputFileType = IOFactory::identify($tempFile);
    $reader = IOFactory::createReader($inputFileType);
    $reader->setReadDataOnly(true);
    
    // Load the spreadsheet
    $spreadsheet = $reader->load($tempFile);
    $worksheet = $spreadsheet->getActiveSheet();
    
    // Get highest row and column
    $highestRow = $worksheet->getHighestDataRow();
    $highestColumn = $worksheet->getHighestDataColumn();
    
    // Skip header row
    $startRow = 2;
    
    // Initialize results array
    $results = [];
    $successCount = 0;
    $errorCount = 0;
    $skipCount = 0;
    
    // Begin database transaction
    $conn->beginTransaction();
    
    // Process each row
    for ($row = $startRow; $row <= $highestRow; $row++) {
        // Skip empty rows
        if (empty(trim($worksheet->getCell('A' . $row)->getValue()))) {
            continue;
        }
        
        // Extract data from row
        $partId = trim($worksheet->getCell('A' . $row)->getValue());
        $partNameNumber = trim($worksheet->getCell('B' . $row)->getValue());
        $manufacturerPartNumber = trim($worksheet->getCell('C' . $row)->getValue() ?? '');
        $supplierPartNumber = trim($worksheet->getCell('D' . $row)->getValue() ?? '');
        $description = trim($worksheet->getCell('E' . $row)->getValue() ?? '');
        $descriptionPurchase = trim($worksheet->getCell('F' . $row)->getValue() ?? '');
        $descriptionSale = trim($worksheet->getCell('G' . $row)->getValue() ?? '');
        $poNumber = trim($worksheet->getCell('H' . $row)->getValue() ?? '');
        $currentStock = intval($worksheet->getCell('I' . $row)->getValue() ?? 0);
        $unitCost = floatval($worksheet->getCell('J' . $row)->getValue() ?? 0);
        $salePrice = floatval($worksheet->getCell('K' . $row)->getValue() ?? 0);
        $minReorderPoint = intval($worksheet->getCell('L' . $row)->getValue() ?? 0);
        $purchaseAccount = trim($worksheet->getCell('M' . $row)->getValue() ?? '');
        $salesAccount = trim($worksheet->getCell('N' . $row)->getValue() ?? '');
        $cogsAccount = trim($worksheet->getCell('O' . $row)->getValue() ?? '');
        
        // Validate required fields
        if (empty($partId)) {
            $results[] = [
                'part_id' => $partId,
                'part_name' => $partNameNumber,
                'status' => 'error',
                'message' => 'Part ID is required'
            ];
            $errorCount++;
            continue;
        }
        
        if (empty($partNameNumber)) {
            $results[] = [
                'part_id' => $partId,
                'part_name' => $partNameNumber,
                'status' => 'error',
                'message' => 'Part Name/Number is required'
            ];
            $errorCount++;
            continue;
        }
        
        if (empty($manufacturerPartNumber)) {
            $results[] = [
                'part_id' => $partId,
                'part_name' => $partNameNumber,
                'status' => 'error',
                'message' => 'Manufacturer Part Number is required'
            ];
            $errorCount++;
            continue;
        }
        
        if (empty($supplierPartNumber)) {
            $results[] = [
                'part_id' => $partId,
                'part_name' => $partNameNumber,
                'status' => 'error',
                'message' => 'Supplier Part Number is required'
            ];
            $errorCount++;
            continue;
        }
        
        if (empty($poNumber)) {
            $results[] = [
                'part_id' => $partId,
                'part_name' => $partNameNumber,
                'status' => 'error',
                'message' => 'PO Number is required'
            ];
            $errorCount++;
            continue;
        }
        
        if ($unitCost <= 0) {
            $results[] = [
                'part_id' => $partId,
                'part_name' => $partNameNumber,
                'status' => 'error',
                'message' => 'Unit Cost must be greater than 0'
            ];
            $errorCount++;
            continue;
        }
        
        // Generate lot number in format YYYYMMDDNNNN
        $today = date('Ymd');
        
        // Find the highest lot number for today
        $stmt = $conn->prepare("SELECT MAX(lot_number) as max_lot FROM inventory WHERE lot_number LIKE ?");
        $stmt->execute([$today . '%']);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $sequence = 1; // Default start with 0001
        if ($result && $result['max_lot']) {
            // Extract sequence number from the max lot number and increment
            $sequence = (int)substr($result['max_lot'], -4) + 1;
        }
        
        // Format the lot number
        $lotNumber = $today . str_pad($sequence, 4, '0', STR_PAD_LEFT);
        
        try {
            // Generate QR code first
            $qr_code_url = '';
            if (!empty($partId)) {
                $qr_dir = '../uploads/inventory/qrcodes/';
                if (!file_exists($qr_dir)) {
                    if (!mkdir($qr_dir, 0777, true)) {
                        throw new Exception('Failed to create upload directory for QR codes');
                    }
                }
                
                if (!is_writable($qr_dir)) {
                    throw new Exception('QR code directory is not writable');
                }
                
                // Generate unique QR code filename
                $qr_filename = uniqid() . '.png';
                $qr_path = $qr_dir . $qr_filename;
                
                // QR code data - use part_id for consistency
                $qr_data = $partId;
                
                // Generate QR code using PHP QR Code library
                require_once '../vendor/autoload.php';
                
                try {
                    $options = new \chillerlan\QRCode\QROptions([
                        'version'      => 5,
                        'outputType'   => 'png',
                        'eccLevel'     => \chillerlan\QRCode\QRCode::ECC_H,
                        'scale'        => 10,
                        'imageBase64'  => false,
                    ]);

                    // Create QR code and save to file
                    $qrcode = new \chillerlan\QRCode\QRCode($options);
                    $qrcode_image = $qrcode->render($qr_data);
                    
                    if (file_put_contents($qr_path, $qrcode_image) === false) {
                        throw new Exception('Failed to save QR code to file');
                    }

                    // Set proper permissions
                    chmod($qr_path, 0644);
                    
                    // Store relative path in database
                    $qr_code_url = str_replace('../', '', $qr_path);
                    
                } catch (Exception $e) {
                    error_log('QR Code Generation Error during import: ' . $e->getMessage());
                    // Continue without QR code rather than failing the entire import
                    $qr_code_url = '';
                }
            }
            
            // Insert inventory item
            $stmt = $conn->prepare("
                INSERT INTO inventory (
                    part_id, lot_number, po_number, part_name_number, 
                    manufacturer_part_number, supplier_part_number,
                    description, description_purchase, description_sale,
                    unit_cost, sale_price, 
                    initial_quantity, current_stock, min_reorder_point,
                    purchase_account, sales_account, cogs_account,
                    qr_code, is_active
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
            ");
            
            $stmt->execute([
                $partId,
                $lotNumber,
                $poNumber,
                $partNameNumber,
                $manufacturerPartNumber,
                $supplierPartNumber,
                $description,
                $descriptionPurchase,
                $descriptionSale,
                $unitCost,
                $salePrice,
                $currentStock,
                $currentStock,
                $minReorderPoint,
                $purchaseAccount,
                $salesAccount,
                $cogsAccount,
                $qr_code_url
            ]);
            
            // Get the new inventory ID
            $inventoryId = $conn->lastInsertId();
            
            // Create initial stock transaction if quantity > 0
            if ($currentStock > 0) {
                $transStmt = $conn->prepare("
                    INSERT INTO inventory_transactions 
                    (inventory_id, part_id, transaction_type, quantity, 
                    reference, notes, unit_price, total_amount, 
                    transaction_date, document_type, document_number, created_by) 
                    VALUES (?, ?, 'in', ?, 'Initial Stock', 'Initial stock entry from Excel import', 
                    ?, ?, CURRENT_DATE, 'Stock Adjustment', ?, ?)
                ");
                
                $totalAmount = $unitCost * $currentStock;
                $documentNumber = 'IMPORT-' . date('YmdHis') . '-' . str_pad($inventoryId, 3, '0', STR_PAD_LEFT);
                
                $transStmt->execute([
                    $inventoryId,
                    $partId,
                    $currentStock,
                    $unitCost,
                    $totalAmount,
                    $documentNumber,
                    $_SESSION['user_id'] ?? 0
                ]);
            }
            
            $results[] = [
                'part_id' => $partId,
                'part_name' => $partNameNumber,
                'status' => 'success',
                'message' => "Added successfully with Lot #$lotNumber"
            ];
            $successCount++;
            
        } catch (PDOException $e) {
            $results[] = [
                'part_id' => $partId,
                'part_name' => $partNameNumber,
                'status' => 'error',
                'message' => 'Database error: ' . $e->getMessage()
            ];
            $errorCount++;
        }
    }
    
    // Commit transaction if there were any successful imports
    if ($successCount > 0) {
        $conn->commit();
    } else {
        $conn->rollBack();
    }
    
    // Delete temporary file
    if (file_exists($tempFile)) {
        unlink($tempFile);
    }
    
    // Return results
    sendJsonResponse(true, "Import completed: $successCount added, $errorCount failed, $skipCount skipped", [
        'results' => $results,
        'summary' => [
            'success' => $successCount,
            'error' => $errorCount,
            'skipped' => $skipCount
        ]
    ]);
    
} catch (Exception $e) {
    // Roll back transaction if it exists
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    
    // Delete temporary file if it exists
    if (isset($tempFile) && file_exists($tempFile)) {
        unlink($tempFile);
    }
    
    sendJsonResponse(false, 'Error processing file: ' . $e->getMessage(), null, 500);
} 