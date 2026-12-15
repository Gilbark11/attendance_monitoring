<?php
/**
 * Application Configuration
 * OJT Attendance Monitoring System
 */

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', 1);
    ini_set('session.cookie_secure', 0); // Set to 1 in production with HTTPS
    ini_set('session.use_strict_mode', 1);
    session_start();
}

// Application constants
define('APP_NAME', 'OJT Attendance Monitoring System');
define('APP_VERSION', '1.0.0');
define('BASE_URL', 'http://localhost/attendance_monitoring/');
define('ASSETS_URL', BASE_URL . 'assets/');

// Timezone
date_default_timezone_set('Asia/Manila');

// Error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/../logs/error.log');

// Security constants
define('PASSWORD_HASH_ALGO', PASSWORD_BCRYPT);
define('PASSWORD_HASH_COST', 10);
define('CSRF_TOKEN_NAME', 'csrf_token');
define('SESSION_TIMEOUT', 3600); // 1 hour

// Pagination
define('DEFAULT_PAGE_SIZE', 20);
define('MAX_PAGE_SIZE', 100);

// QR Code settings
define('QR_CODE_LENGTH', 32);
define('QR_CODE_EXPIRY_HOURS', 24);

// Geofence defaults
define('DEFAULT_GEOFENCE_RADIUS', 100); // meters

// Include database config
require_once __DIR__ . '/database.php';

/**
 * Generate CSRF token
 */
function generateCSRFToken() {
    if (empty($_SESSION[CSRF_TOKEN_NAME])) {
        $_SESSION[CSRF_TOKEN_NAME] = bin2hex(random_bytes(32));
    }
    return $_SESSION[CSRF_TOKEN_NAME];
}

/**
 * Validate CSRF token
 */
function validateCSRFToken($token) {
    if (empty($_SESSION[CSRF_TOKEN_NAME]) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION[CSRF_TOKEN_NAME], $token);
}

/**
 * Sanitize input
 */
function sanitize($input) {
    if (is_array($input)) {
        return array_map('sanitize', $input);
    }
    return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
}

/**
 * Redirect to URL
 */
function redirect($url) {
    header("Location: $url");
    exit();
}

/**
 * Check if user is logged in
 */
function isLoggedIn() {
    return isset($_SESSION['user_id']) && isset($_SESSION['role']);
}

/**
 * Check if user has specific role
 */
function hasRole($role) {
    return isLoggedIn() && $_SESSION['role'] === $role;
}

/**
 * Require login
 */
function requireLogin() {
    if (!isLoggedIn()) {
        redirect(BASE_URL . 'login.php');
    }
}

/**
 * Require specific role
 */
function requireRole($role) {
    requireLogin();
    if (!hasRole($role)) {
        // Log unauthorized access attempt
        logActivity('unauthorized_access', "Attempted to access $role-only page");
        redirect(BASE_URL . 'unauthorized.php');
    }
}

/**
 * Get current user
 */
function getCurrentUser() {
    if (!isLoggedIn()) {
        return null;
    }
    
    $db = getDB();
    $stmt = $db->prepare("SELECT * FROM users WHERE id = ? AND status = 'active'");
    $stmt->execute([$_SESSION['user_id']]);
    return $stmt->fetch();
}

/**
 * Log activity
 */
function logActivity($action, $description = null, $userId = null) {
    $db = getDB();
    $userId = $userId ?? ($_SESSION['user_id'] ?? null);
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
    
    $stmt = $db->prepare("INSERT INTO activity_logs (user_id, action, description, ip_address, user_agent) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([$userId, $action, $description, $ip, $userAgent]);
}

/**
 * Get system setting
 */
function getSetting($key, $default = null) {
    $db = getDB();
    $stmt = $db->prepare("SELECT setting_value FROM system_settings WHERE setting_key = ?");
    $stmt->execute([$key]);
    $result = $stmt->fetch();
    return $result ? $result['setting_value'] : $default;
}

/**
 * Set system setting
 */
function setSetting($key, $value, $description = null, $userId = null) {
    $db = getDB();
    $userId = $userId ?? ($_SESSION['user_id'] ?? null);
    
    $stmt = $db->prepare("
        INSERT INTO system_settings (setting_key, setting_value, description, updated_by)
        VALUES (?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE setting_value = ?, description = COALESCE(?, description), updated_by = ?
    ");
    return $stmt->execute([$key, $value, $description, $userId, $value, $description, $userId]);
}

/**
 * Get active geofence
 */
function getActiveGeofence() {
    $db = getDB();
    $stmt = $db->prepare("SELECT * FROM geofence_settings WHERE is_active = 1 ORDER BY created_at DESC LIMIT 1");
    $stmt->execute();
    return $stmt->fetch();
}

/**
 * Calculate distance between two coordinates (Haversine formula)
 */
function calculateDistance($lat1, $lon1, $lat2, $lon2) {
    $earthRadius = 6371000; // meters
    
    $lat1 = deg2rad($lat1);
    $lon1 = deg2rad($lon1);
    $lat2 = deg2rad($lat2);
    $lon2 = deg2rad($lon2);
    
    $dLat = $lat2 - $lat1;
    $dLon = $lon2 - $lon1;
    
    $a = sin($dLat/2) * sin($dLat/2) +
         cos($lat1) * cos($lat2) *
         sin($dLon/2) * sin($dLon/2);
    $c = 2 * atan2(sqrt($a), sqrt(1-$a));
    
    return $earthRadius * $c;
}

/**
 * Check if location is within geofence
 */
function isWithinGeofence($latitude, $longitude) {
    $geofence = getActiveGeofence();
    if (!$geofence) {
        return ['allowed' => false, 'message' => 'No active geofence configured'];
    }
    
    $distance = calculateDistance(
        $geofence['latitude'],
        $geofence['longitude'],
        $latitude,
        $longitude
    );
    
    $allowed = $distance <= $geofence['radius_meters'];
    
    return [
        'allowed' => $allowed,
        'distance' => round($distance, 2),
        'radius' => $geofence['radius_meters'],
        'message' => $allowed ? 'Location verified' : "You are " . round($distance) . " meters away from the authorized location (max: {$geofence['radius_meters']}m)"
    ];
}

/**
 * Format time duration
 */
function formatDuration($hours) {
    $h = floor($hours);
    $m = round(($hours - $h) * 60);
    return sprintf('%dh %02dm', $h, $m);
}

/**
 * Calculate rendered hours between time_in and time_out
 */
function calculateRenderedHours($timeIn, $timeOut) {
    if (!$timeIn || !$timeOut) return 0;
    
    $start = new DateTime($timeIn);
    $end = new DateTime($timeOut);
    $interval = $start->diff($end);
    
    return round($interval->h + ($interval->i / 60) + ($interval->s / 3600), 2);
}

/**
 * Generate QR code data
 */
function generateQRCode() {
    return bin2hex(random_bytes(QR_CODE_LENGTH / 2));
}

/**
 * Validate QR code
 */
function validateQRCode($code, $type) {
    $db = getDB();
    $stmt = $db->prepare("SELECT * FROM qr_codes WHERE code = ? AND type = ? AND is_active = 1");
    $stmt->execute([$code, $type]);
    $qr = $stmt->fetch();
    
    if (!$qr) {
        return ['valid' => false, 'message' => 'Invalid QR code'];
    }
    
    if ($qr['expires_at'] && new DateTime($qr['expires_at']) < new DateTime()) {
        return ['valid' => false, 'message' => 'QR code has expired'];
    }
    
    return ['valid' => true, 'qr' => $qr];
}

/**
 * Check if student already timed in today
 */
function hasTimedInToday($studentId) {
    $db = getDB();
    $today = date('Y-m-d');
    $stmt = $db->prepare("SELECT * FROM attendance WHERE student_id = ? AND date = ?");
    $stmt->execute([$studentId, $today]);
    $attendance = $stmt->fetch();
    
    return $attendance && $attendance['time_in'] !== null;
}

/**
 * Check if student already timed out today
 */
function hasTimedOutToday($studentId) {
    $db = getDB();
    $today = date('Y-m-d');
    $stmt = $db->prepare("SELECT * FROM attendance WHERE student_id = ? AND date = ?");
    $stmt->execute([$studentId, $today]);
    $attendance = $stmt->fetch();
    
    return $attendance && $attendance['time_out'] !== null;
}

/**
 * Get student's attendance stats
 */
function getStudentStats($studentId) {
    $db = getDB();
    
    // Total rendered hours
    $stmt = $db->prepare("SELECT COALESCE(SUM(rendered_hours), 0) as total_hours FROM attendance WHERE student_id = ? AND status IN ('present', 'incomplete')");
    $stmt->execute([$studentId]);
    $totalHours = $stmt->fetch()['total_hours'];
    
    // Required hours
    $stmt = $db->prepare("SELECT required_hours FROM users WHERE id = ?");
    $stmt->execute([$studentId]);
    $requiredHours = $stmt->fetch()['required_hours'];
    
    // Completed sessions
    $stmt = $db->prepare("SELECT COUNT(*) as completed FROM attendance WHERE student_id = ? AND status = 'present'");
    $stmt->execute([$studentId]);
    $completed = $stmt->fetch()['completed'];
    
    // Incomplete sessions
    $stmt = $db->prepare("SELECT COUNT(*) as incomplete FROM attendance WHERE student_id = ? AND status = 'incomplete'");
    $stmt->execute([$studentId]);
    $incomplete = $stmt->fetch()['incomplete'];
    
    return [
        'total_hours' => $totalHours,
        'required_hours' => $requiredHours,
        'remaining_hours' => max(0, $requiredHours - $totalHours),
        'completed_sessions' => $completed,
        'incomplete_sessions' => $incomplete,
        'progress_percent' => $requiredHours > 0 ? min(100, round(($totalHours / $requiredHours) * 100, 1)) : 0
    ];
}

/**
 * Get dashboard stats for admin
 */
function getAdminDashboardStats() {
    $db = getDB();
    $today = date('Y-m-d');
    
    $stats = [];
    
    // Total students
    $stmt = $db->query("SELECT COUNT(*) as count FROM users WHERE role = 'student'");
    $stats['total_students'] = $stmt->fetch()['count'];
    
    // Active students
    $stmt = $db->query("SELECT COUNT(*) as count FROM users WHERE role = 'student' AND status = 'active'");
    $stats['active_students'] = $stmt->fetch()['count'];
    
    // Present today
    $stmt = $db->prepare("SELECT COUNT(DISTINCT student_id) as count FROM attendance WHERE date = ? AND time_in IS NOT NULL");
    $stmt->execute([$today]);
    $stats['present_today'] = $stmt->fetch()['count'];
    
    // Completed sessions today
    $stmt = $db->prepare("SELECT COUNT(*) as count FROM attendance WHERE date = ? AND status = 'present'");
    $stmt->execute([$today]);
    $stats['completed_today'] = $stmt->fetch()['count'];
    
    // Total rendered hours (all time)
    $stmt = $db->query("SELECT COALESCE(SUM(rendered_hours), 0) as total FROM attendance WHERE status IN ('present', 'incomplete')");
    $stats['total_rendered_hours'] = $stmt->fetch()['total'];
    
    // Students who haven't completed required hours
    $stmt = $db->query("
        SELECT COUNT(*) as count FROM users u
        WHERE u.role = 'student' AND u.status = 'active'
        AND (
            SELECT COALESCE(SUM(rendered_hours), 0) FROM attendance a 
            WHERE a.student_id = u.id AND a.status IN ('present', 'incomplete')
        ) < u.required_hours
    ");
    $stats['incomplete_students'] = $stmt->fetch()['count'];
    
    return $stats;
}