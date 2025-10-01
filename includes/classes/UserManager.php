<?php
require_once __DIR__ . '/../../config/database.php';

class UserManager {
    private $conn;
    private $max_failed_attempts = 3;
    private $lockout_duration = 900; // 15 minutes in seconds

    public function __construct($conn) {
        $this->conn = $conn;
    }

    /**
     * Authenticate a user
     */
    public function authenticate($email, $password) {
        try {
            $stmt = $this->conn->prepare("
                SELECT user_id, username, password, role, status, failed_attempts, 
                       last_login, force_password_change,
                       TIMESTAMPDIFF(SECOND, last_login, NOW()) as seconds_since_login
                FROM users 
                WHERE email = ?
            ");
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$user) {
                return ['success' => false, 'message' => 'Invalid email or password'];
            }

            // Check if account is suspended and if lockout duration has passed
            if ($user['status'] === 'suspended') {
                if ($user['seconds_since_login'] >= $this->lockout_duration) {
                    // Lockout duration has passed, reactivate account
                    $stmt = $this->conn->prepare("
                        UPDATE users 
                        SET status = 'active',
                            failed_attempts = 0
                        WHERE user_id = ?
                    ");
                    $stmt->execute([$user['user_id']]);
                    $user['status'] = 'active';
                } else {
                    $remainingTime = ceil(($this->lockout_duration - $user['seconds_since_login']) / 60);
                    return ['success' => false, 'message' => "Account is suspended. Please try again in {$remainingTime} minutes."];
                }
            }

            // Check user status
            if ($user['status'] !== 'active') {
                return ['success' => false, 'message' => 'Account is ' . $user['status']];
            }

            // Verify password
            if (!password_verify($password, $user['password'])) {
                $this->incrementFailedAttempts($user['user_id']);
                
                // Calculate remaining attempts
                $remainingAttempts = $this->max_failed_attempts - ($user['failed_attempts'] + 1);
                $message = $remainingAttempts > 0 
                    ? "Invalid password. {$remainingAttempts} attempts remaining."
                    : "Account suspended for 15 minutes due to too many failed attempts.";
                
                return ['success' => false, 'message' => $message];
            }

            // Reset failed attempts if there was at least one failed attempt
            $this->resetFailedAttempts($user['user_id']);

            // Update last login
            $stmt = $this->conn->prepare("
                UPDATE users 
                SET last_login = NOW(), 
                    failed_attempts = 0 
                WHERE user_id = ?
            ");
            $stmt->execute([$user['user_id']]);

            // Create session record
            $this->createSession($user['user_id']);

            // Check if password change is required
            if ($user['force_password_change']) {
                return [
                    'success' => true,
                    'force_password_change' => true,
                    'user' => [
                        'user_id' => $user['user_id'],
                        'username' => $user['username'],
                        'role' => $user['role']
                    ]
                ];
            }

            return [
                'success' => true,
                'force_password_change' => false,
                'user' => [
                    'user_id' => $user['user_id'],
                    'username' => $user['username'],
                    'role' => $user['role']
                ]
            ];
        } catch (PDOException $e) {
            error_log("Authentication error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Authentication failed'];
        }
    }

    /**
     * Create a new user session
     */
    private function createSession($user_id) {
        $session_id = session_id();
        $ip_address = $_SERVER['REMOTE_ADDR'];
        $user_agent = $_SERVER['HTTP_USER_AGENT'];

        try {
            $stmt = $this->conn->prepare("
                INSERT INTO user_sessions (session_id, user_id, ip_address, user_agent, last_activity)
                VALUES (?, ?, ?, ?, NOW())
            ");
            $stmt->execute([$session_id, $user_id, $ip_address, $user_agent]);
        } catch (PDOException $e) {
            error_log("Error creating session: " . $e->getMessage());
        }
    }

    /**
     * Get user by username
     */
    public function getUserByUsername($username) {
        try {
            $stmt = $this->conn->prepare(
                "SELECT user_id, username, email, password, role, status, created_at, last_login 
                FROM users WHERE username = ?"
            );
            $stmt->execute([$username]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log("Error getting user: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Log user activity
     */
    public function logActivity($user_id, $activity_type, $description) {
        try {
            $stmt = $this->conn->prepare("
                INSERT INTO user_activity_log 
                (user_id, activity_type, description, ip_address, user_agent)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $user_id,
                $activity_type,
                $description,
                $_SERVER['REMOTE_ADDR'],
                $_SERVER['HTTP_USER_AGENT']
            ]);
            return true;
        } catch (PDOException $e) {
            error_log("Error logging activity: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Check user permissions
     */
    public function hasPermission($user_id, $permission_name) {
        try {
            $stmt = $this->conn->prepare("
                SELECT COUNT(*) 
                FROM users u
                JOIN roles r ON u.role = r.name
                JOIN role_permissions rp ON r.role_id = rp.role_id
                JOIN permissions p ON rp.permission_id = p.permission_id
                WHERE u.user_id = ? AND p.name = ?
            ");
            $stmt->execute([$user_id, $permission_name]);
            return $stmt->fetchColumn() > 0;
        } catch (PDOException $e) {
            error_log("Error checking permission: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Get user permissions
     */
    public function getUserPermissions($user_id) {
        try {
            $stmt = $this->conn->prepare("
                SELECT DISTINCT p.name
                FROM users u
                JOIN roles r ON u.role = r.name
                JOIN role_permissions rp ON r.role_id = rp.role_id
                JOIN permissions p ON rp.permission_id = p.permission_id
                WHERE u.user_id = ?
            ");
            $stmt->execute([$user_id]);
            return $stmt->fetchAll(PDO::FETCH_COLUMN);
        } catch (PDOException $e) {
            error_log("Error getting permissions: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Increment failed login attempts
     */
    private function incrementFailedAttempts($user_id) {
        try {
            $stmt = $this->conn->prepare("
                UPDATE users 
                SET failed_attempts = failed_attempts + 1,
                    status = CASE 
                        WHEN failed_attempts + 1 >= ? THEN 'suspended'
                        ELSE status 
                    END
                WHERE user_id = ?
            ");
            $stmt->execute([$this->max_failed_attempts, $user_id]);
        } catch (PDOException $e) {
            error_log("Error incrementing failed attempts: " . $e->getMessage());
        }
    }

    /**
     * Reset failed login attempts
     */
    private function resetFailedAttempts($user_id) {
        try {
            // Get current failed attempts
            $stmt = $this->conn->prepare("
                SELECT failed_attempts 
                FROM users 
                WHERE user_id = ?
            ");
            $stmt->execute([$user_id]);
            $failedAttempts = $stmt->fetchColumn();

            // Reset if it's the second attempt (1 failed attempt)
            if ($failedAttempts >= 1) {
                $stmt = $this->conn->prepare("
                    UPDATE users 
                    SET failed_attempts = 0,
                        status = 'active'
                    WHERE user_id = ?
                ");
                $stmt->execute([$user_id]);
            }
        } catch (PDOException $e) {
            error_log("Error resetting failed attempts: " . $e->getMessage());
        }
    }

    /**
     * Update user session activity
     */
    public function updateSessionActivity() {
        $session_id = session_id();
        try {
            $stmt = $this->conn->prepare("
                UPDATE user_sessions 
                SET last_activity = NOW() 
                WHERE session_id = ?
            ");
            $stmt->execute([$session_id]);
        } catch (PDOException $e) {
            error_log("Error updating session activity: " . $e->getMessage());
        }
    }

    /**
     * Clean up expired sessions
     */
    public function cleanupSessions() {
        try {
            // Remove sessions older than 24 hours
            $stmt = $this->conn->prepare("
                DELETE FROM user_sessions 
                WHERE last_activity < DATE_SUB(NOW(), INTERVAL 24 HOUR)
            ");
            $stmt->execute();
        } catch (PDOException $e) {
            error_log("Error cleaning up sessions: " . $e->getMessage());
        }
    }

    /**
     * Validate password strength
     */
    private function validatePassword($password) {
        $requirements = [];

        // Minimum 8 characters
        if (strlen($password) < 8) {
            $requirements[] = "at least 8 characters";
        }

        // Must contain at least one uppercase letter
        if (!preg_match('/[A-Z]/', $password)) {
            $requirements[] = "one uppercase letter (A-Z)";
        }

        // Must contain at least one lowercase letter
        if (!preg_match('/[a-z]/', $password)) {
            $requirements[] = "one lowercase letter (a-z)";
        }

        // Must contain at least one number
        if (!preg_match('/[0-9]/', $password)) {
            $requirements[] = "one number (0-9)";
        }

        // Must contain at least one special character
        if (!preg_match('/[!@#$%^&*(),.?":{}|<>]/', $password)) {
            $requirements[] = "one special character (!@#$%^&*(),.?\":{}|<>)";
        }

        if (!empty($requirements)) {
            return [
                'valid' => false, 
                'message' => "Password must contain: " . implode(", ", $requirements)
            ];
        }

        return ['valid' => true, 'message' => ''];
    }

    /**
     * Change user password
     */
    public function changePassword($user_id, $new_password) {
        // Validate password strength
        $validation = $this->validatePassword($new_password);
        if (!$validation['valid']) {
            return ['success' => false, 'message' => $validation['message']];
        }

        try {
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            $stmt = $this->conn->prepare("
                UPDATE users 
                SET password = ?,
                    force_password_change = FALSE,
                    last_password_change = NOW()
                WHERE user_id = ?
            ");
            $stmt->execute([$hashed_password, $user_id]);
            
            return ['success' => true, 'message' => 'Password updated successfully'];
        } catch (PDOException $e) {
            error_log("Error changing password: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to update password'];
        }
    }

    /**
     * Create new user
     */
    public function createUser($username, $email, $password, $role = 'user') {
        // Validate password strength
        $validation = $this->validatePassword($password);
        if (!$validation['valid']) {
            return ['success' => false, 'message' => $validation['message']];
        }

        try {
            $stmt = $this->conn->prepare("
                INSERT INTO users (username, email, password, role, created_at)
                VALUES (?, ?, ?, ?, NOW())
            ");
            
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $stmt->execute([$username, $email, $hashed_password, $role]);
            
            return ['success' => true, 'message' => 'User created successfully'];
        } catch (PDOException $e) {
            error_log("Error creating user: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to create user'];
        }
    }
} 