<?php
/**
 * Inventory Import Template Generator
 * 
 * Creates an Excel template file for inventory imports
 */

require_once '../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

// Create new Spreadsheet object
$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Inventory Import');

// Define header row
$headers = [
    'A' => 'Part ID*',
    'B' => 'Part Name/Number*',
    'C' => 'Manufacturer Part Number*',
    'D' => 'Supplier Part Number*',
    'E' => 'Description of the Part',
    'F' => 'Description on Purchase',
    'G' => 'Description on Sale',
    'H' => 'PO Number*',
    'I' => 'Stock Quantity*',
    'J' => 'Unit Cost*',
    'K' => 'Sale Price',
    'L' => 'Minimum Reorder Point',
    'M' => 'Purchase Account',
    'N' => 'Sales Account',
    'O' => 'COGS Account'
];

// Set column widths
$sheet->getColumnDimension('A')->setWidth(15);
$sheet->getColumnDimension('B')->setWidth(25);
$sheet->getColumnDimension('C')->setWidth(22);
$sheet->getColumnDimension('D')->setWidth(22);
$sheet->getColumnDimension('E')->setWidth(35);
$sheet->getColumnDimension('F')->setWidth(35);
$sheet->getColumnDimension('G')->setWidth(35);
$sheet->getColumnDimension('H')->setWidth(15);
$sheet->getColumnDimension('I')->setWidth(15);
$sheet->getColumnDimension('J')->setWidth(15);
$sheet->getColumnDimension('K')->setWidth(15);
$sheet->getColumnDimension('L')->setWidth(18);
$sheet->getColumnDimension('M')->setWidth(18);
$sheet->getColumnDimension('N')->setWidth(18);
$sheet->getColumnDimension('O')->setWidth(18);

// Add headers
foreach ($headers as $column => $header) {
    $sheet->setCellValue($column . '1', $header);
}

// Style headers
$headerStyle = [
    'font' => [
        'bold' => true,
        'color' => ['rgb' => 'FFFFFF'],
    ],
    'fill' => [
        'fillType' => Fill::FILL_SOLID,
        'startColor' => ['rgb' => '4472C4'],
    ],
    'alignment' => [
        'horizontal' => Alignment::HORIZONTAL_CENTER,
        'vertical' => Alignment::VERTICAL_CENTER,
    ],
    'borders' => [
        'allBorders' => [
            'borderStyle' => Border::BORDER_THIN,
            'color' => ['rgb' => '000000'],
        ],
    ],
];

$sheet->getStyle('A1:O1')->applyFromArray($headerStyle);
$sheet->getRowDimension(1)->setRowHeight(25);

// Add sample data
$sampleData = [
    [
        'BT4321', 
        'Brake Pad Set', 
        'MFR-BP-4321', 
        'SUP-BP-4321', 
        'Front brake pad set for Toyota models',
        'Brake pad set for vehicle maintenance',
        'High-quality brake pad replacement',
        'PO-2023-001',
        10,
        45.99,
        69.99,
        5,
        '5001',
        '4001',
        '5501'
    ],
    [
        'EC1234', 
        'Engine Oil Filter', 
        'MFR-OF-1234', 
        'SUP-OF-1234', 
        'Oil filter for Honda engines',
        'OEM quality oil filter',
        'Premium engine oil filter',
        'PO-2023-002',
        25,
        12.50,
        19.99,
        10,
        '5001',
        '4001',
        '5501'
    ],
    [
        'WT5678', 
        'Wiper Blade Set', 
        'MFR-WB-5678', 
        'SUP-WB-5678', 
        '18" wiper blade set',
        'All-weather wiper blades',
        'Premium all-season wiper blade set',
        'PO-2023-003',
        15,
        15.75,
        29.99,
        8,
        '5001',
        '4001',
        '5501'
    ]
];

$row = 2;
foreach ($sampleData as $data) {
    $sheet->fromArray($data, null, 'A' . $row);
    $row++;
}

// Style sample data
$dataStyle = [
    'borders' => [
        'allBorders' => [
            'borderStyle' => Border::BORDER_THIN,
            'color' => ['rgb' => 'CCCCCC'],
        ],
    ],
];

$sheet->getStyle('A2:O' . ($row - 1))->applyFromArray($dataStyle);

// Add validation for numeric fields
$sheet->getStyle('I2:L100')->getNumberFormat()->setFormatCode('#,##0');
$sheet->getStyle('J2:K100')->getNumberFormat()->setFormatCode('#,##0.00');

// Add instructions sheet
$instructionSheet = $spreadsheet->createSheet();
$instructionSheet->setTitle('Instructions');

// Set column width
$instructionSheet->getColumnDimension('A')->setWidth(20);
$instructionSheet->getColumnDimension('B')->setWidth(60);

// Add instruction headers
$instructionSheet->setCellValue('A1', 'Field');
$instructionSheet->setCellValue('B1', 'Description');
$instructionSheet->getStyle('A1:B1')->applyFromArray($headerStyle);

// Add instruction data
$instructions = [
    ['Part ID*', 'Required. Unique identifier for the part. Example: BT4321'],
    ['Part Name/Number*', 'Required. The name or number of the part. Example: Brake Pad Set'],
    ['Manufacturer Part Number*', 'Required. The manufacturer\'s part number. Example: MFR-BP-4321'],
    ['Supplier Part Number*', 'Required. The supplier\'s part number. Example: SUP-BP-4321'],
    ['Description of the Part', 'Optional. Detailed description of the part.'],
    ['Description on Purchase', 'Optional. Description of the part on purchase.'],
    ['Description on Sale', 'Optional. Description of the part on sale.'],
    ['PO Number*', 'Required. Purchase order number. Example: PO-2023-001'],
    ['Stock Quantity*', 'Required. Initial quantity of the part (numeric). Example: 10'],
    ['Unit Cost*', 'Required. Cost per unit (numeric). Example: 45.99'],
    ['Sale Price', 'Optional. Price per unit for sale (numeric). Example: 69.99'],
    ['Minimum Reorder Point', 'Optional. Minimum stock level before reordering (numeric). Example: 5'],
    ['Purchase Account', 'Optional. Account for purchase transactions. Example: 5001'],
    ['Sales Account', 'Optional. Account for sales transactions. Example: 4001'],
    ['COGS Account', 'Optional. Account for cost of goods sold transactions. Example: 5501'],
];

$row = 2;
foreach ($instructions as $instruction) {
    $instructionSheet->setCellValue('A' . $row, $instruction[0]);
    $instructionSheet->setCellValue('B' . $row, $instruction[1]);
    $row++;
}

// Style instruction data
$instructionSheet->getStyle('A2:B' . ($row - 1))->applyFromArray($dataStyle);
$instructionSheet->getStyle('A2:A' . ($row - 1))->getFont()->setBold(true);
$instructionSheet->getStyle('B2:B' . ($row - 1))->getAlignment()->setWrapText(true);
$instructionSheet->getRowDimension(1)->setRowHeight(25);

// General note
$instructionSheet->mergeCells('A' . ($row + 1) . ':B' . ($row + 1));
$instructionSheet->setCellValue('A' . ($row + 1), 'Note: Fields marked with * are required. Sample data is provided for reference.');
$instructionSheet->getStyle('A' . ($row + 1))->getFont()->setBold(true);
$instructionSheet->getStyle('A' . ($row + 1))->getAlignment()->setWrapText(true);
$instructionSheet->getRowDimension($row + 1)->setRowHeight(40);

// Set the first sheet as active
$spreadsheet->setActiveSheetIndex(0);

// Save the Excel file
$writer = new Xlsx($spreadsheet);
$templatePath = __DIR__ . '/inventory_import_template.xlsx';
$writer->save($templatePath);

echo "Template created successfully at: " . $templatePath; 