<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

class Mailer {
    private $mailer;
    private $config;

    public function __construct() {
        require_once __DIR__ . '/../../vendor/autoload.php';
        $this->config = require __DIR__ . '/../../config/mail.php';
        
        $this->mailer = new PHPMailer(true);
        $this->setupMailer();
    }

    private function setupMailer() {
        try {
            // Server settings
            $this->mailer->isSMTP();
            $this->mailer->Host = $this->config['host'];
            $this->mailer->SMTPAuth = true;
            $this->mailer->Username = $this->config['username'];
            $this->mailer->Password = $this->config['password'];
            $this->mailer->SMTPSecure = $this->config['encryption'];
            $this->mailer->Port = $this->config['port'];

            // Default sender
            $this->mailer->setFrom(
                $this->config['from_email'],
                $this->config['from_name']
            );

            // Set charset
            $this->mailer->CharSet = 'UTF-8';
        } catch (Exception $e) {
            error_log("Error setting up mailer: " . $e->getMessage());
            throw new Exception('Failed to setup email configuration');
        }
    }

    public function sendMail($to, $subject, $body, $isHTML = true) {
        try {
            // Reset all recipients and attachments
            $this->mailer->clearAllRecipients();
            $this->mailer->clearAttachments();

            // Set recipient
            $this->mailer->addAddress($to);

            // Set email format
            $this->mailer->isHTML($isHTML);

            // Content
            $this->mailer->Subject = $subject;
            $this->mailer->Body = $body;

            // Plain text version for non-HTML mail clients
            if ($isHTML) {
                $this->mailer->AltBody = strip_tags($body);
            }

            // Send the email
            $this->mailer->send();
            return true;
        } catch (Exception $e) {
            error_log("Error sending email: " . $e->getMessage());
            return false;
        }
    }
} 