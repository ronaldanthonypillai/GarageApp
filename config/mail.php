<?php
return [
    'host' => 'smtp.gmail.com',
    'username' => 'ronaldanthonypillai.2024@gmail.com', // Your Gmail address
    'password' => 'xiyp xxvl imqg vfrq', // Replace this with your 16-character App Password (without spaces)
    'port' => 587,
    'encryption' => PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS,
    'from_email' => 'ronaldanthonypillai.2024@gmail.com', // Your Gmail address
    'from_name' => 'Garage Assistant',
    'smtp_auth' => true,
    'smtp_debug' => 0, // 0 = off, 1 = client messages, 2 = client and server messages
    'smtp_secure' => PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS,
    // Base URL for password reset links - dynamically set based on current environment
    'base_url' => (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://$_SERVER[HTTP_HOST]/GarageApp/"
]; 