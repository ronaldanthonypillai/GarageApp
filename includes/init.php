<?php
// Error reporting
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/../logs/php_errors.log');

// Create logs directory if it doesn't exist
if (!file_exists(__DIR__ . '/../logs')) {
    mkdir(__DIR__ . '/../logs', 0777, true);
}

// Set default timezone
date_default_timezone_set('America/Toronto');

// Enable error handling
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    if (!(error_reporting() & $errno)) {
        return false;
    }
    
    $error_message = date('Y-m-d H:i:s') . " - Error ($errno): $errstr in $errfile on line $errline\n";
    error_log($error_message);
    
    return true;
});

// Enable exception handling
set_exception_handler(function($exception) {
    $error_message = date('Y-m-d H:i:s') . " - Uncaught Exception: " . $exception->getMessage() . 
                    " in " . $exception->getFile() . " on line " . $exception->getLine() . "\n";
    error_log($error_message);
    
    http_response_code(500);
    if (php_sapi_name() === 'cli') {
        echo $error_message;
    } else {
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false,
            'error' => 'An unexpected error occurred'
        ]);
    }
}); 