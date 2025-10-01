<?php
session_start();
require_once '../config/database.php';

// Check if user is admin@garage.com specifically
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit;
}

// Get user email to verify it's admin@garage.com
$stmt = $conn->prepare("SELECT email FROM users WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user || $user['email'] !== 'admin@garage.com') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit;
}

// Function to get location from IP address
function getLocationFromIP($ip) {
    // Skip localhost and private IPs
    if (in_array($ip, ['127.0.0.1', '::1']) || 
        filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
        return 'Local/Private Network';
    }
    
    try {
        // Use cURL if available (more reliable in cPanel)
        if (function_exists('curl_init')) {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, "http://ip-api.com/json/{$ip}?fields=status,message,country,regionName,city,zip,lat,lon,isp,org");
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 10);
            curl_setopt($ch, CURLOPT_USERAGENT, 'GarageApp/1.0');
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            
            if ($response === false || $httpCode !== 200) {
                // Try alternative service
                $ch = curl_init();
                curl_setopt($ch, CURLOPT_URL, "https://ipapi.co/{$ip}/json/");
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_TIMEOUT, 10);
                curl_setopt($ch, CURLOPT_USERAGENT, 'GarageApp/1.0');
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
                
                $response = curl_exec($ch);
                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                
                if ($response === false || $httpCode !== 200) {
                    return 'Location unavailable';
                }
                
                $data = json_decode($response, true);
                
                if ($data && !isset($data['error'])) {
                    $location = [];
                    if (!empty($data['city'])) $location[] = $data['city'];
                    if (!empty($data['region'])) $location[] = $data['region'];
                    if (!empty($data['country_name'])) $location[] = $data['country_name'];
                    
                    $locationStr = implode(', ', $location);
                    if (!empty($data['latitude']) && !empty($data['longitude'])) {
                        $locationStr .= " ({$data['latitude']}, {$data['longitude']})";
                    }
                    
                    return $locationStr;
                }
                
                return 'Location unavailable';
            }
        } else {
            // Fallback to file_get_contents if cURL not available
            $url = "http://ip-api.com/json/{$ip}?fields=status,message,country,regionName,city,zip,lat,lon,isp,org";
            
            // Set up context with timeout and user agent
            $context = stream_context_create([
                'http' => [
                    'timeout' => 10,
                    'user_agent' => 'GarageApp/1.0',
                    'method' => 'GET'
                ]
            ]);
            
            $response = @file_get_contents($url, false, $context);
            
            if ($response === false) {
                // Try alternative service if primary fails
                $altUrl = "https://ipapi.co/{$ip}/json/";
                $response = @file_get_contents($altUrl, false, $context);
                
                if ($response === false) {
                    return 'Location unavailable';
                }
                
                $data = json_decode($response, true);
                
                if ($data && !isset($data['error'])) {
                    $location = [];
                    if (!empty($data['city'])) $location[] = $data['city'];
                    if (!empty($data['region'])) $location[] = $data['region'];
                    if (!empty($data['country_name'])) $location[] = $data['country_name'];
                    
                    $locationStr = implode(', ', $location);
                    if (!empty($data['latitude']) && !empty($data['longitude'])) {
                        $locationStr .= " ({$data['latitude']}, {$data['longitude']})";
                    }
                    
                    return $locationStr;
                }
                
                return 'Location unavailable';
            }
        }
        
        $data = json_decode($response, true);
        
        if ($data && isset($data['status']) && $data['status'] === 'success') {
            $location = [];
            if (!empty($data['city'])) $location[] = $data['city'];
            if (!empty($data['regionName'])) $location[] = $data['regionName'];
            if (!empty($data['country'])) $location[] = $data['country'];
            
            $locationStr = implode(', ', $location);
            if (!empty($data['lat']) && !empty($data['lon'])) {
                $locationStr .= " ({$data['lat']}, {$data['lon']})";
            }
            
            return $locationStr;
        } else {
            return 'Location unavailable';
        }
    } catch (Exception $e) {
        return 'Location unavailable';
    }
}

// Handle AJAX request
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (isset($input['ip'])) {
        $ip = trim($input['ip']);
        $location = getLocationFromIP($ip);
        
        header('Content-Type: application/json');
        echo json_encode([
            'success' => true,
            'ip' => $ip,
            'location' => $location
        ]);
    } else {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'IP address required']);
    }
} else {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
}
?>
