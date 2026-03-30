<?php
// logout.php — fully clear session and prevent cached pages from "sticking"
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }

// Invalidate session array
$_SESSION = [];

// Delete the session cookie
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}

// Destroy the session
session_destroy();

// Prevent caching of any previous protected pages
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

// Back to login
header('Location: login.php');
exit;
