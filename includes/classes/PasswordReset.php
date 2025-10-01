<?php
require_once __DIR__ . '/Mailer.php';

class PasswordReset {
    private $conn;
    private $token_expiry_hours = 1; // Token expires after 1 hour
    private $mailer;

    public function __construct($conn) {
        $this->conn = $conn;
        $this->mailer = new Mailer();
    }

    /**
     * Create a password reset token for a user
     */
    public function createResetToken($email) {
        try {
            error_log("Creating reset token for email: " . $email);
            
            // Check if email exists
            $stmt = $this->conn->prepare("SELECT user_id FROM users WHERE email = ? AND status = 'active'");
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$user) {
                error_log("No active user found with email: " . $email);
                return ['success' => false, 'message' => 'If the email exists in our system, you will receive a reset link.'];
            }

            error_log("User found with ID: " . $user['user_id']);

            // Delete any existing tokens for this user
            $stmt = $this->conn->prepare("DELETE FROM password_reset_tokens WHERE user_id = ?");
            $stmt->execute([$user['user_id']]);

            // Generate new token
            $token = bin2hex(random_bytes(32)); // 64 characters long
            $expires_at = date('Y-m-d H:i:s', strtotime("+{$this->token_expiry_hours} hours"));

            error_log("Generated new token: " . $token);
            error_log("Token expires at: " . $expires_at);

            // Save token
            $stmt = $this->conn->prepare("
                INSERT INTO password_reset_tokens (token, user_id, expires_at)
                VALUES (?, ?, ?)
            ");
            $stmt->execute([$token, $user['user_id'], $expires_at]);

            error_log("Token saved successfully");

            return [
                'success' => true,
                'message' => 'If the email exists in our system, you will receive a reset link.',
                'token' => $token,
                'user_id' => $user['user_id']
            ];
        } catch (Exception $e) {
            error_log("Error creating reset token: " . $e->getMessage());
            error_log("Stack trace: " . $e->getTraceAsString());
            return ['success' => false, 'message' => 'An error occurred while processing your request.'];
        }
    }

    /**
     * Validate a reset token
     */
    public function validateToken($token) {
        try {
            if (empty($token)) {
                error_log("Empty token provided for validation");
                return ['success' => false, 'message' => 'Invalid reset link.'];
            }

            error_log("Validating token: " . $token);

            // First check if token exists
            $stmt = $this->conn->prepare("
                SELECT t.*, u.email, u.username 
                FROM password_reset_tokens t
                JOIN users u ON t.user_id = u.user_id
                WHERE t.token = ?
            ");
            $stmt->execute([$token]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$result) {
                error_log("Token not found in database: " . $token);
                
                // Check if token exists but is expired
                $stmt = $this->conn->prepare("
                    SELECT expires_at 
                    FROM password_reset_tokens 
                    WHERE token = ?
                ");
                $stmt->execute([$token]);
                $expired = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($expired) {
                    error_log("Token found but expired. Expiry: " . $expired['expires_at']);
                    // Delete expired token
                    $stmt = $this->conn->prepare("DELETE FROM password_reset_tokens WHERE token = ?");
                    $stmt->execute([$token]);
                    return ['success' => false, 'message' => 'This reset link has expired. Please request a new password reset.'];
                }
                
                return ['success' => false, 'message' => 'Invalid or expired reset link. Please request a new password reset.'];
            }

            // Check if token has expired
            $expires_at = strtotime($result['expires_at']);
            if ($expires_at < time()) {
                error_log("Token expired. Expiry: " . $result['expires_at'] . ", Current: " . date('Y-m-d H:i:s'));
                // Delete expired token
                $stmt = $this->conn->prepare("DELETE FROM password_reset_tokens WHERE token = ?");
                $stmt->execute([$token]);
                return ['success' => false, 'message' => 'This reset link has expired. Please request a new password reset.'];
            }

            error_log("Token validated successfully for user: " . $result['email']);
            return ['success' => true, 'data' => $result];
        } catch (Exception $e) {
            error_log("Error validating token: " . $e->getMessage());
            error_log("Stack trace: " . $e->getTraceAsString());
            return ['success' => false, 'message' => 'An error occurred while validating your reset link. Please try again.'];
        }
    }

    /**
     * Reset password using token
     */
    public function resetPassword($token, $new_password) {
        try {
            // Start transaction
            $this->conn->beginTransaction();

            // Get token info
            $token_info = $this->validateToken($token);
            if (!$token_info['success']) {
                return $token_info;
            }

            // Update password
            $password_hash = password_hash($new_password, PASSWORD_DEFAULT);
            $stmt = $this->conn->prepare("
                UPDATE users 
                SET password = ?,
                    force_password_change = 0,
                    last_password_change = NOW()
                WHERE user_id = ?
            ");
            $stmt->execute([$password_hash, $token_info['data']['user_id']]);

            // Delete used token
            $stmt = $this->conn->prepare("DELETE FROM password_reset_tokens WHERE token = ?");
            $stmt->execute([$token]);

            // Commit transaction
            $this->conn->commit();

            return ['success' => true, 'message' => 'Password has been reset successfully.'];
        } catch (Exception $e) {
            // Rollback transaction on error
            $this->conn->rollBack();
            error_log("Error resetting password: " . $e->getMessage());
            return ['success' => false, 'message' => 'An error occurred while resetting your password.'];
        }
    }

    /**
     * Send password reset email
     */
    public function sendResetEmail($email, $token) {
        try {
            // Get base URL from mail configuration
            $config = require __DIR__ . '/../../config/mail.php';
            $reset_link = $config['base_url'] . "/reset_password.php?token=" . $token;
            
            $subject = "Password Reset - Garage Assistant";
            
            $message = "
            <html>
            <body style='font-family: Arial, sans-serif; line-height: 1.6; color: #333;'>
                <div style='max-width: 600px; margin: 0 auto; padding: 20px;'>
                    <h2 style='color: #0d6efd;'>Password Reset Request</h2>
                    <p>We received a request to reset your password for your Garage Assistant account.</p>
                    <p>To reset your password, click the button below:</p>
                    <p style='text-align: center;'>
                        <a href='{$reset_link}' 
                           style='display: inline-block; padding: 10px 20px; background-color: #0d6efd; 
                                  color: white; text-decoration: none; border-radius: 5px;'>
                            Reset Password
                        </a>
                    </p>
                    <p>This link will expire in {$this->token_expiry_hours} hour(s).</p>
                    <p>If you didn't request this password reset, please ignore this email.</p>
                    <hr style='border: 1px solid #eee; margin: 20px 0;'>
                    <p style='font-size: 12px; color: #666;'>
                        This is an automated message, please do not reply.
                    </p>
                </div>
            </body>
            </html>";

            return $this->mailer->sendMail($email, $subject, $message);
        } catch (Exception $e) {
            error_log("Error sending reset email: " . $e->getMessage());
            return false;
        }
    }
} 