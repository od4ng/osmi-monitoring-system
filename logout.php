<?php
// ==========================================
// LOGOUT - OSMI System (FIXED)
// ==========================================

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ==========================================
// CLEAR REMEMBER ME COOKIE
// ==========================================
if (isset($_COOKIE['remember_token'])) {
    // Clear the cookie
    setcookie('remember_token', '', time() - 3600, '/');
    
    // Clear the token from database
    if (isset($_SESSION['user_id']) && isset($_SESSION['user_type'])) {
        $conn = null;
        try {
            require_once 'includes/db.php';
            $conn = getConnection();
            
            if ($_SESSION['user_type'] === 'admin') {
                $stmt = $conn->prepare("UPDATE users SET remember_token = NULL, remember_token_expiry = NULL WHERE id = ?");
                $stmt->bind_param("i", $_SESSION['user_id']);
                $stmt->execute();
                $stmt->close();
            } elseif ($_SESSION['user_type'] === 'applicant') {
                $stmt = $conn->prepare("UPDATE applicants SET remember_token = NULL, remember_token_expiry = NULL WHERE id = ?");
                $stmt->bind_param("i", $_SESSION['user_id']);
                $stmt->execute();
                $stmt->close();
            }
        } catch (Exception $e) {
            // Silently handle - don't break logout
        }
        if ($conn) {
            $conn->close();
        }
    }
}

// ==========================================
// LOG AUDIT (if user was logged in)
// ==========================================
if (isset($_SESSION['user_id']) && isset($_SESSION['user_type'])) {
    try {
        require_once 'includes/db.php';
        require_once 'includes/functions.php';
        $conn = getConnection();
        $user_id = $_SESSION['user_id'];
        $user_type = $_SESSION['user_type'];
        
        if ($user_type === 'admin') {
            logAudit($user_id, 'LOGOUT', 'users', $user_id, 'Admin logged out.');
        } elseif ($user_type === 'applicant') {
            logAudit($user_id, 'LOGOUT', 'applicants', $user_id, 'Applicant logged out.');
        }
        $conn->close();
    } catch (Exception $e) {
        // Silently handle
    }
}

// ==========================================
// STORE LOGOUT MESSAGE
// ==========================================
$_SESSION['logout_message'] = 'You have been logged out successfully.';

// ==========================================
// CLEAR ALL OTHER SESSION VARIABLES
// ==========================================
$logout_message = $_SESSION['logout_message'];
unset($_SESSION['user_id']);
unset($_SESSION['full_name']);
unset($_SESSION['role']);
unset($_SESSION['unique_id']);
unset($_SESSION['user_type']);
unset($_SESSION['login_time']);
unset($_SESSION['last_failed_login_attempt']);

// Keep only the logout message
$_SESSION['logout_message'] = $logout_message;

// ==========================================
// DESTROY SESSION COOKIE
// ==========================================
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

// ==========================================
// REGENERATE SESSION ID
// ==========================================
session_regenerate_id(true);

// ==========================================
// REDIRECT TO LOGIN
// ==========================================
header('Location: login.php');
exit();
?>