<?php
/**
 * Logout
 * OJT Attendance Monitoring System
 */

require_once __DIR__ . '/config/app.php';

if (isLoggedIn()) {
    logActivity('logout', "User logged out");
}

// Destroy session
$_SESSION = [];
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}
session_destroy();

redirect(BASE_URL . 'login.php?logout=1');