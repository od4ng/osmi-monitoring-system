<?php
// ==========================================
// LOGIN - OSMI SYSTEM (FINAL POLISHED)
// ==========================================

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'includes/config.php';
require_once 'includes/db.php';
require_once 'includes/functions.php';

$error = '';
$lock_remaining_seconds = 0;
$logout_message = '';

// ==========================================
// MISSING HELPER FUNCTIONS
// ==========================================
if (!function_exists('getAccountLockStatus')) {
    function getAccountLockStatus($table, $identifier) {
        $conn = getConnection();
        $result = ['locked' => false, 'remaining_seconds' => 0];
        if ($table === 'users') {
            $stmt = $conn->prepare("SELECT locked_until FROM users WHERE username = ?");
            $stmt->bind_param("s", $identifier);
        } else {
            $stmt = $conn->prepare("SELECT locked_until FROM applicants WHERE email = ? OR unique_id = ?");
            $stmt->bind_param("ss", $identifier, $identifier);
        }
        $stmt->execute();
        $data = $stmt->get_result()->fetch_assoc();
        if ($data && $data['locked_until'] && $data['locked_until'] > date('Y-m-d H:i:s')) {
            $remaining = strtotime($data['locked_until']) - time();
            if ($remaining > 0) {
                $result['locked'] = true;
                $result['remaining_seconds'] = $remaining;
            }
        }
        $stmt->close();
        $conn->close();
        return $result;
    }
}

if (!function_exists('getFailedLoginCount')) {
    function getFailedLoginCount($table, $identifier) {
        $conn = getConnection();
        if ($table === 'users') {
            $stmt = $conn->prepare("SELECT failed_login_attempts FROM users WHERE username = ?");
            $stmt->bind_param("s", $identifier);
        } else {
            $stmt = $conn->prepare("SELECT failed_login_attempts FROM applicants WHERE email = ? OR unique_id = ?");
            $stmt->bind_param("ss", $identifier, $identifier);
        }
        $stmt->execute();
        $data = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $conn->close();
        return $data['failed_login_attempts'] ?? 0;
    }
}

if (!function_exists('formatTime')) {
    function formatTime($seconds) {
        $seconds = max(0, (int)$seconds);
        if ($seconds < 60) {
            return $seconds . ' second' . ($seconds > 1 ? 's' : '');
        }
        $minutes = floor($seconds / 60);
        $remaining = $seconds % 60;
        if ($remaining == 0) {
            return $minutes . ' minute' . ($minutes > 1 ? 's' : '');
        }
        return $minutes . ' minute' . ($minutes > 1 ? 's' : '') . ' and ' . $remaining . ' second' . ($remaining > 1 ? 's' : '');
    }
}

// ==========================================
// CSRF TOKEN GENERATION
// ==========================================
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ==========================================
// CHECK FOR LOGOUT SUCCESS MESSAGE
// ==========================================
if (isset($_SESSION['logout_message'])) {
    $logout_message = $_SESSION['logout_message'];
    unset($_SESSION['logout_message']);
}

// ==========================================
// CHECK IF ALREADY LOGGED IN
// ==========================================
if (isset($_SESSION['user_id']) && isset($_SESSION['user_type'])) {
    if ($_SESSION['user_type'] === 'admin') {
        header('Location: admin/index.php');
        exit();
    } elseif ($_SESSION['user_type'] === 'applicant') {
        header('Location: applicant_portal/index.php');
        exit();
    }
}

// ==========================================
// HANDLE FORM SUBMISSION
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Clear any previous logout message
    $logout_message = '';
    if (isset($_SESSION['logout_message'])) {
        unset($_SESSION['logout_message']);
    }

    // CSRF TOKEN VALIDATION
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $error = 'Security validation failed. Please try again.';
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    } else {
        $email_or_user = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $conn = getConnection();

        if (empty($email_or_user) || empty($password)) {
            $error = 'Please enter your username/email/Applicant ID and password.';
        } else {
            // CHECK FOR ADMIN/STAFF LOCKOUT
            $lock_info = getAccountLockStatus('users', $email_or_user);
            if ($lock_info['locked'] && $lock_info['remaining_seconds'] > 0) {
                $lock_remaining_seconds = $lock_info['remaining_seconds'];
                $error = "Account is locked. Please try again in <strong id='lockTimer'>" . formatTime($lock_remaining_seconds) . "</strong>.";
            }
            // CHECK FOR APPLICANT LOCKOUT
            elseif (isAccountLocked('applicants', $email_or_user)) {
                $lock_remaining_seconds = getLockTimeRemaining('applicants', $email_or_user);
                if ($lock_remaining_seconds > 0) {
                    $error = "Account is locked. Please try again in <strong id='lockTimer'>" . formatTime($lock_remaining_seconds) . "</strong>.";
                } else {
                    resetLoginAttempts('applicants', $email_or_user);
                    $error = "Your account has been unlocked. Please try again.";
                }
            }
            else {
                $login_success = false;

                // CHECK ADMIN/STAFF LOGIN
                $stmt = $conn->prepare("SELECT * FROM users WHERE username = ?");
                $stmt->bind_param("s", $email_or_user);
                $stmt->execute();
                $user = $stmt->get_result()->fetch_assoc();

                if ($user && password_verify($password, $user['password_hash'])) {
                    resetLoginAttempts('users', $email_or_user);
                    session_regenerate_id(true);

                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['full_name'] = $user['full_name'];
                    $_SESSION['role'] = $user['role'];
                    $_SESSION['user_type'] = 'admin';
                    $_SESSION['login_time'] = time();
                    $_SESSION['ip_address'] = $_SERVER['REMOTE_ADDR'];
                    $_SESSION['user_agent'] = $_SERVER['HTTP_USER_AGENT'];

                    unset($_SESSION['last_failed_login_attempt']);

                    logAudit($user['id'], 'LOGIN', 'users', $user['id'], 'Admin/Staff logged in.');
                    $conn->close();
                    $login_success = true;
                    header('Location: admin/index.php');
                    exit();
                }

                // CHECK APPLICANT LOGIN (Email OR Unique ID)
                $stmt = $conn->prepare("SELECT * FROM applicants WHERE email = ? OR unique_id = ?");
                $stmt->bind_param("ss", $email_or_user, $email_or_user);
                $stmt->execute();
                $applicant = $stmt->get_result()->fetch_assoc();

                if ($applicant && password_verify($password, $applicant['password_hash'])) {
                    resetLoginAttempts('applicants', $email_or_user);
                    session_regenerate_id(true);

                    $_SESSION['user_id'] = $applicant['id'];
                    $_SESSION['full_name'] = $applicant['full_name'];
                    $_SESSION['unique_id'] = $applicant['unique_id'];
                    $_SESSION['user_type'] = 'applicant';
                    $_SESSION['login_time'] = time();
                    $_SESSION['ip_address'] = $_SERVER['REMOTE_ADDR'];
                    $_SESSION['user_agent'] = $_SERVER['HTTP_USER_AGENT'];

                    unset($_SESSION['last_failed_login_attempt']);

                    logAudit($applicant['id'], 'LOGIN', 'applicants', $applicant['id'], 'Applicant logged in.');
                    $conn->close();
                    $login_success = true;
                    header('Location: applicant_portal/index.php');
                    exit();
                }

                // FAILED LOGIN - RATE LIMITING
                if (!$login_success) {
                    $check_user = $conn->prepare("SELECT id FROM users WHERE username = ?");
                    $check_user->bind_param("s", $email_or_user);
                    $check_user->execute();
                    $user_exists = $check_user->get_result()->num_rows > 0;

                    $check_app = $conn->prepare("SELECT id FROM applicants WHERE email = ? OR unique_id = ?");
                    $check_app->bind_param("ss", $email_or_user, $email_or_user);
                    $check_app->execute();
                    $app_exists = $check_app->get_result()->num_rows > 0;

                    $last_attempt = $_SESSION['last_failed_login_attempt'] ?? 0;
                    $time_diff = time() - $last_attempt;
                    $should_record = ($time_diff > 5);

                    if ($should_record) {
                        $_SESSION['last_failed_login_attempt'] = time();
                    }

                    if ($user_exists) {
                        if ($should_record) {
                            $attempts = recordFailedLogin('users', $email_or_user);
                        } else {
                            $attempts = getFailedLoginCount('users', $email_or_user);
                        }
                        $remaining = 5 - $attempts;
                        if ($remaining > 0 && $attempts < 5) {
                            $error = "Invalid credentials. <strong>{$remaining}</strong> attempt(s) remaining before lockout.";
                        } else {
                            $lock_seconds = getLockTimeRemaining('users', $email_or_user);
                            if ($lock_seconds > 0) {
                                $error = "Account is locked. Please try again in <strong id='lockTimer'>" . formatTime($lock_seconds) . "</strong>.";
                                $lock_remaining_seconds = $lock_seconds;
                            } else {
                                $error = "Account is temporarily locked due to multiple failed attempts. Please try again later.";
                            }
                        }
                    } 
                    elseif ($app_exists) {
                        if ($should_record) {
                            $attempts = recordFailedLogin('applicants', $email_or_user);
                        } else {
                            $attempts = getFailedLoginCount('applicants', $email_or_user);
                        }
                        $remaining = 5 - $attempts;
                        if ($remaining > 0 && $attempts < 5) {
                            $error = "Invalid credentials. <strong>{$remaining}</strong> attempt(s) remaining before lockout.";
                        } else {
                            $lock_seconds = getLockTimeRemaining('applicants', $email_or_user);
                            if ($lock_seconds > 0) {
                                $error = "Account is locked. Please try again in <strong id='lockTimer'>" . formatTime($lock_seconds) . "</strong>.";
                                $lock_remaining_seconds = $lock_seconds;
                            } else {
                                $error = "Account is temporarily locked due to multiple failed attempts. Please try again later.";
                            }
                        }
                    } else {
                        $error = "Invalid credentials. Please check your username/email/Applicant ID and password.";
                        usleep(rand(200000, 500000));
                    }
                }
            }
        }
        $conn->close();
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
} else {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - OSMI Document Monitoring System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        /* ==========================================
           OSMI DESIGN SYSTEM - GLOBAL TOKENS
           ========================================== */
        :root {
            /* Primary Colors */
            --osmi-blue: #0a2b5e;
            --osmi-blue-light: #1a3a7a;
            --osmi-blue-lighter: #2a4a8a;
            --osmi-red: #c9222c;
            --osmi-red-dark: #a01a22;
            --osmi-red-light: #e53e3e;

            /* Neutral Colors */
            --osmi-white: #ffffff;
            --osmi-gray-50: #f8fafc;
            --osmi-gray-100: #f1f5f9;
            --osmi-gray-200: #e2e8f0;
            --osmi-gray-300: #cbd5e1;
            --osmi-gray-400: #94a3b8;
            --osmi-gray-500: #64748b;
            --osmi-gray-600: #475569;
            --osmi-gray-700: #334155;
            --osmi-gray-800: #1e293b;
            --osmi-gray-900: #0f172a;

            /* Semantic Colors */
            --osmi-success: #059669;
            --osmi-success-light: #d1fae5;
            --osmi-danger: #c9222c;
            --osmi-danger-light: #fef2f2;
            --osmi-warning: #d97706;
            --osmi-warning-light: #fef3c7;

            /* Spacing Scale */
            --space-1: 0.25rem;
            --space-2: 0.5rem;
            --space-3: 0.75rem;
            --space-4: 1rem;
            --space-5: 1.25rem;
            --space-6: 1.5rem;
            --space-8: 2rem;
            --space-10: 2.5rem;
            --space-12: 3rem;
            --space-16: 4rem;

            /* Border Radius */
            --radius-sm: 0.5rem;
            --radius-md: 0.75rem;
            --radius-lg: 1rem;
            --radius-xl: 1.25rem;
            --radius-2xl: 1.5rem;
            --radius-full: 9999px;

            /* Shadows */
            --shadow-sm: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -2px rgba(0, 0, 0, 0.1);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -4px rgba(0, 0, 0, 0.1);
            --shadow-xl: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 8px 10px -6px rgba(0, 0, 0, 0.1);
            --shadow-glow-red: 0 4px 20px rgba(201, 34, 44, 0.25);
            --shadow-glow-red-lg: 0 8px 32px rgba(201, 34, 44, 0.35);

            /* Transitions */
            --transition-fast: 150ms ease;
            --transition-base: 250ms ease;
            --transition-slow: 350ms ease;
        }

        /* ==========================================
           BASE STYLES
           ========================================== */
        *, *::before, *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        html {
            font-size: 16px;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            font-weight: 400;
            line-height: 1.6;
            color: var(--osmi-gray-700);
            background: var(--osmi-gray-100);
            min-height: 100vh;
            overflow-x: hidden;
        }

        /* ==========================================
           SPLIT SCREEN LAYOUT
           ========================================== */
        .osmi-login-container {
            display: flex;
            min-height: 100vh;
            position: relative;
        }

        /* ==========================================
           LEFT PANEL - BRANDING
           ========================================== */
        .osmi-brand-panel {
            flex: 0 0 45%;
            max-width: 600px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            padding: var(--space-12) var(--space-10);
            background: var(--osmi-white);
            position: relative;
            overflow: hidden;
        }

        .osmi-brand-panel::before {
            content: '';
            position: absolute;
            top: -100px;
            right: -100px;
            width: 350px;
            height: 350px;
            background: radial-gradient(circle, rgba(201, 34, 44, 0.04) 0%, transparent 70%);
            border-radius: 50%;
            pointer-events: none;
        }

        .osmi-brand-panel::after {
            content: '';
            position: absolute;
            bottom: -80px;
            left: -80px;
            width: 280px;
            height: 280px;
            background: radial-gradient(circle, rgba(10, 43, 94, 0.04) 0%, transparent 70%);
            border-radius: 50%;
            pointer-events: none;
        }

        .osmi-brand-content {
            text-align: center;
            max-width: 440px;
            width: 100%;
            position: relative;
            z-index: 1;
        }

        /* Logo */
        .osmi-logo-container {
            margin-bottom: var(--space-8);
            display: flex;
            flex-direction: column;
            align-items: center;
        }

        .osmi-logo-icon {
            width: 88px;
            height: 88px;
            background: linear-gradient(135deg, var(--osmi-blue) 0%, var(--osmi-blue-light) 100%);
            border-radius: var(--radius-2xl);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin-bottom: var(--space-5);
            box-shadow: var(--shadow-lg);
        }

        .osmi-logo-icon i {
            font-size: 42px;
            color: var(--osmi-white);
        }

        .osmi-logo-image {
            max-height: 72px;
            width: auto;
            margin-bottom: var(--space-5);
        }

        /* Brand Title */
        .osmi-brand-title {
            font-weight: 800;
            font-size: 2.25rem;
            letter-spacing: -0.03em;
            color: var(--osmi-blue);
            line-height: 1.2;
            margin-bottom: var(--space-2);
        }

        .osmi-brand-title .osmi-highlight {
            color: var(--osmi-red);
            position: relative;
        }

        .osmi-brand-title .osmi-highlight::after {
            content: '';
            position: absolute;
            bottom: 2px;
            left: 0;
            right: 0;
            height: 8px;
            background: rgba(201, 34, 44, 0.12);
            border-radius: var(--radius-full);
            z-index: -1;
        }

        /* Tagline */
        .osmi-tagline {
            color: var(--osmi-gray-500);
            font-weight: 400;
            font-size: 1rem;
            line-height: 1.7;
            margin-bottom: var(--space-6);
        }

        .osmi-tagline strong {
            color: var(--osmi-gray-700);
            font-weight: 600;
        }

        /* DMW Badge */
        .osmi-dmw-badge {
            display: inline-flex;
            align-items: center;
            gap: var(--space-2);
            background: linear-gradient(135deg, var(--osmi-red) 0%, var(--osmi-red-dark) 100%);
            color: var(--osmi-white);
            padding: var(--space-3) var(--space-6);
            border-radius: var(--radius-full);
            font-weight: 700;
            font-size: 0.8125rem;
            box-shadow: var(--shadow-glow-red);
            letter-spacing: 0.02em;
        }

        .osmi-dmw-badge i {
            font-size: 1rem;
        }

        /* Company Info Card */
        .osmi-company-card {
            margin-top: var(--space-8);
            padding: var(--space-6);
            background: var(--osmi-gray-50);
            border-radius: var(--radius-xl);
            border: 1px solid var(--osmi-gray-200);
            text-align: left;
            transition: box-shadow var(--transition-base);
        }

        .osmi-company-card:hover {
            box-shadow: var(--shadow-md);
        }

        .osmi-company-card p {
            font-size: 0.8125rem;
            color: var(--osmi-gray-600);
            line-height: 1.8;
            margin: 0;
        }

        .osmi-company-card strong {
            color: var(--osmi-blue);
            font-weight: 600;
        }

        /* About Us Button (outline) */
        .osmi-btn-outline {
            display: inline-flex;
            align-items: center;
            gap: var(--space-2);
            padding: 0.625rem 1.5rem;
            border-radius: var(--radius-full);
            border: 2px solid var(--osmi-blue);
            background: transparent;
            color: var(--osmi-blue);
            font-weight: 600;
            font-size: 0.875rem;
            transition: all var(--transition-base);
            cursor: pointer;
            text-decoration: none;
        }

        .osmi-btn-outline:hover {
            background: var(--osmi-blue);
            color: var(--osmi-white);
            box-shadow: var(--shadow-md);
            transform: translateY(-2px);
        }

        .osmi-btn-outline:focus-visible {
            outline: 3px solid var(--osmi-blue);
            outline-offset: 2px;
        }

        /* ==========================================
           RIGHT PANEL - AUTHENTICATION
           ========================================== */
        .osmi-auth-panel {
            flex: 1;
            background: linear-gradient(160deg, var(--osmi-blue) 0%, var(--osmi-blue-light) 40%, #1e3a6f 100%);
            display: flex;
            justify-content: center;
            align-items: center;
            padding: var(--space-10);
            position: relative;
            overflow: hidden;
        }

        .osmi-auth-panel::before {
            content: '';
            position: absolute;
            width: 500px;
            height: 500px;
            background: rgba(201, 34, 44, 0.05);
            border-radius: 50%;
            top: -200px;
            right: -150px;
        }

        .osmi-auth-panel::after {
            content: '';
            position: absolute;
            width: 350px;
            height: 350px;
            background: rgba(201, 34, 44, 0.03);
            border-radius: 50%;
            bottom: -120px;
            left: -100px;
        }

        .osmi-auth-pattern {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            opacity: 0.04;
            background-image:
                radial-gradient(circle at 25% 25%, var(--osmi-white) 1px, transparent 1px),
                radial-gradient(circle at 75% 75%, var(--osmi-white) 1px, transparent 1px);
            background-size: 48px 48px;
            pointer-events: none;
        }

        /* Login Card Container */
        .osmi-login-card {
            width: 100%;
            max-width: 420px;
            position: relative;
            z-index: 1;
            animation: osmiFadeUp 0.6s var(--transition-slow) forwards;
            opacity: 0;
            transform: translateY(20px);
        }

        @keyframes osmiFadeUp {
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Card Header */
        .osmi-card-header {
            margin-bottom: var(--space-6);
        }

        .osmi-card-header h2 {
            font-weight: 800;
            color: var(--osmi-white);
            margin-bottom: var(--space-1);
            font-size: 1.75rem;
            letter-spacing: -0.02em;
            display: flex;
            align-items: center;
            gap: var(--space-3);
        }

        .osmi-card-header h2 i {
            color: var(--osmi-red);
            font-size: 1.5rem;
        }

        .osmi-card-header .osmi-subtitle {
            color: rgba(255, 255, 255, 0.6);
            font-size: 0.9375rem;
            font-weight: 400;
            margin: 0;
        }

        /* Auth Card Body */
        .osmi-auth-card {
            background: rgba(255, 255, 255, 0.08);
            border: 1px solid rgba(255, 255, 255, 0.12);
            border-radius: var(--radius-2xl);
            padding: var(--space-8);
            backdrop-filter: blur(16px);
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.25);
        }

        /* ==========================================
           ALERTS
           ========================================== */
        .osmi-alert {
            border-radius: var(--radius-lg);
            border: none;
            padding: var(--space-4) var(--space-5);
            margin-bottom: var(--space-6);
            font-size: 0.875rem;
            font-weight: 500;
            display: flex;
            align-items: flex-start;
            gap: var(--space-3);
            animation: osmiSlideDown 0.35s var(--transition-base) forwards;
        }

        @keyframes osmiSlideDown {
            from {
                opacity: 0;
                transform: translateY(-8px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .osmi-alert-success {
            background: rgba(5, 150, 105, 0.15);
            color: #6ee7b7;
            border-left: 3px solid var(--osmi-success);
        }

        .osmi-alert-danger {
            background: rgba(201, 34, 44, 0.12);
            color: #fca5a5;
            border-left: 3px solid var(--osmi-red);
        }

        .osmi-alert i {
            font-size: 1.125rem;
            flex-shrink: 0;
            margin-top: 1px;
        }

        .osmi-alert .osmi-alert-content {
            flex: 1;
        }

        .osmi-alert .osmi-alert-close {
            background: none;
            border: none;
            color: inherit;
            opacity: 0.6;
            cursor: pointer;
            padding: 0;
            font-size: 1rem;
            line-height: 1;
            transition: opacity var(--transition-fast);
            flex-shrink: 0;
        }

        .osmi-alert .osmi-alert-close:hover {
            opacity: 1;
        }

        /* ==========================================
           FORM ELEMENTS
           ========================================== */
        .osmi-form-group {
            margin-bottom: var(--space-5);
        }

        .osmi-form-group:last-of-type {
            margin-bottom: 0;
        }

        .osmi-form-label {
            display: flex;
            align-items: center;
            gap: var(--space-2);
            font-weight: 600;
            font-size: 0.75rem;
            color: rgba(255, 255, 255, 0.75);
            margin-bottom: var(--space-2);
            letter-spacing: 0.05em;
            text-transform: uppercase;
        }

        .osmi-form-label i {
            color: rgba(255, 255, 255, 0.5);
            font-size: 0.875rem;
        }

        .osmi-input-wrapper {
            position: relative;
        }

        .osmi-input-icon {
            position: absolute;
            left: var(--space-4);
            top: 50%;
            transform: translateY(-50%);
            color: rgba(255, 255, 255, 0.35);
            font-size: 1.0625rem;
            transition: color var(--transition-fast);
            pointer-events: none;
            z-index: 2;
        }

        .osmi-form-control {
            width: 100%;
            padding: 0.875rem 2.75rem 0.875rem 2.75rem;
            border-radius: var(--radius-lg);
            border: 2px solid rgba(255, 255, 255, 0.12);
            background: rgba(255, 255, 255, 0.06);
            color: var(--osmi-white);
            font-size: 0.9375rem;
            font-weight: 400;
            transition: all var(--transition-fast);
            line-height: 1.5;
        }

        .osmi-form-control::placeholder {
            color: rgba(255, 255, 255, 0.35);
            font-weight: 400;
        }

        .osmi-form-control:focus {
            border-color: rgba(255, 255, 255, 0.45);
            box-shadow: 0 0 0 4px rgba(255, 255, 255, 0.08);
            background: rgba(255, 255, 255, 0.1);
            color: var(--osmi-white);
            outline: none;
        }

        /* Improved focus-visible for keyboard users */
        .osmi-form-control:focus-visible {
            outline: 3px solid rgba(255, 255, 255, 0.6);
            outline-offset: 2px;
        }

        .osmi-form-control:focus + .osmi-input-icon,
        .osmi-input-wrapper:focus-within .osmi-input-icon {
            color: rgba(255, 255, 255, 0.7);
        }

        .osmi-form-control:disabled {
            background: rgba(255, 255, 255, 0.03);
            opacity: 0.5;
            cursor: not-allowed;
        }

        .osmi-form-control.is-invalid {
            border-color: var(--osmi-red);
            box-shadow: 0 0 0 4px rgba(201, 34, 44, 0.1);
        }

        /* Help text */
        .osmi-form-help {
            font-size: 0.75rem;
            color: rgba(255, 255, 255, 0.4);
            margin-top: var(--space-2);
            display: block;
        }

        /* Toggle Password Button */
        .osmi-toggle-password {
            position: absolute;
            right: var(--space-3);
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: rgba(255, 255, 255, 0.35);
            cursor: pointer;
            padding: var(--space-2);
            border-radius: var(--radius-sm);
            transition: all var(--transition-fast);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 2;
        }

        .osmi-toggle-password:hover {
            color: rgba(255, 255, 255, 0.8);
            background: rgba(255, 255, 255, 0.08);
        }

        .osmi-toggle-password:focus-visible {
            outline: 2px solid rgba(255, 255, 255, 0.4);
            outline-offset: 2px;
        }

        /* ==========================================
           FORGOT PASSWORD
           ========================================== */
        .osmi-forgot-row {
            display: flex;
            justify-content: flex-end;
            margin: var(--space-3) 0 var(--space-6);
        }

        .osmi-forgot-link {
            color: rgba(255, 255, 255, 0.6);
            font-weight: 600;
            text-decoration: none;
            font-size: 0.8125rem;
            transition: color var(--transition-fast);
            display: inline-flex;
            align-items: center;
            gap: var(--space-1);
        }

        .osmi-forgot-link:hover {
            color: var(--osmi-white);
            text-decoration: underline;
            text-underline-offset: 3px;
        }

        /* ==========================================
           LOGIN BUTTON
           ========================================== */
        .osmi-btn-login {
            background: linear-gradient(135deg, var(--osmi-red) 0%, var(--osmi-red-dark) 100%);
            border: none;
            padding: 0.9375rem var(--space-6);
            border-radius: var(--radius-lg);
            font-weight: 700;
            font-size: 0.9375rem;
            color: var(--osmi-white);
            width: 100%;
            transition: all var(--transition-base);
            box-shadow: var(--shadow-glow-red);
            position: relative;
            overflow: hidden;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: var(--space-2);
            letter-spacing: 0.01em;
        }

        .osmi-btn-login::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.12), transparent);
            transition: left 0.6s ease;
        }

        .osmi-btn-login:hover::before {
            left: 100%;
        }

        .osmi-btn-login:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-glow-red-lg);
        }

        .osmi-btn-login:active {
            transform: translateY(0);
        }

        .osmi-btn-login:disabled {
            opacity: 0.55;
            cursor: not-allowed;
            transform: none !important;
            box-shadow: none;
        }

        .osmi-btn-login:disabled::before {
            display: none;
        }

        .osmi-btn-login:focus-visible {
            outline: 3px solid rgba(255, 255, 255, 0.4);
            outline-offset: 3px;
        }

        .osmi-btn-login .osmi-spinner {
            width: 1rem;
            height: 1rem;
            border: 2px solid rgba(255, 255, 255, 0.3);
            border-top-color: var(--osmi-white);
            border-radius: 50%;
            animation: osmiSpin 0.8s linear infinite;
        }

        @keyframes osmiSpin {
            to { transform: rotate(360deg); }
        }

        /* ==========================================
           DIVIDER & REGISTER
           ========================================== */
        .osmi-auth-divider {
            display: flex;
            align-items: center;
            gap: var(--space-4);
            margin: var(--space-6) 0 var(--space-5);
        }

        .osmi-auth-divider .osmi-divider-line {
            flex: 1;
            height: 1px;
            background: rgba(255, 255, 255, 0.1);
        }

        .osmi-auth-divider .osmi-divider-text {
            color: rgba(255, 255, 255, 0.4);
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            white-space: nowrap;
        }

        .osmi-register-row {
            text-align: center;
        }

        .osmi-register-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: var(--space-2);
            color: var(--osmi-white);
            font-weight: 600;
            font-size: 0.875rem;
            text-decoration: none;
            padding: var(--space-3) var(--space-6);
            border-radius: var(--radius-lg);
            border: 1.5px solid rgba(255, 255, 255, 0.2);
            background: rgba(255, 255, 255, 0.05);
            transition: all var(--transition-base);
            width: 100%;
        }

        .osmi-register-btn:hover {
            background: rgba(255, 255, 255, 0.12);
            border-color: rgba(255, 255, 255, 0.35);
            color: var(--osmi-white);
            text-decoration: none;
        }

        .osmi-register-btn:focus-visible {
            outline: 3px solid rgba(255, 255, 255, 0.3);
            outline-offset: 2px;
        }

        /* ==========================================
           CREDENTIAL HINT (DEMO MODE) - Collapsible
           ========================================== */
        .osmi-demo-hint {
            background: rgba(255, 255, 255, 0.04);
            border: 1px dashed rgba(255, 255, 255, 0.1);
            border-radius: var(--radius-lg);
            padding: var(--space-4);
            margin-top: var(--space-6);
            transition: all var(--transition-base);
        }

        .osmi-demo-hint:hover {
            background: rgba(255, 255, 255, 0.06);
            border-color: rgba(255, 255, 255, 0.15);
        }

        .osmi-demo-toggle {
            display: flex;
            align-items: center;
            justify-content: space-between;
            cursor: pointer;
            user-select: none;
        }

        .osmi-demo-toggle .osmi-demo-title {
            color: rgba(255, 255, 255, 0.7);
            font-weight: 700;
            font-size: 0.6875rem;
            display: flex;
            align-items: center;
            gap: var(--space-2);
            text-transform: uppercase;
            letter-spacing: 0.08em;
            margin: 0;
        }

        .osmi-demo-toggle .osmi-demo-title i {
            color: var(--osmi-red);
            font-size: 0.875rem;
        }

        .osmi-demo-toggle .osmi-demo-chevron {
            color: rgba(255, 255, 255, 0.3);
            transition: transform var(--transition-base);
        }

        .osmi-demo-toggle .osmi-demo-chevron.open {
            transform: rotate(180deg);
        }

        .osmi-demo-body {
            overflow: hidden;
            transition: max-height 0.3s ease, opacity 0.3s ease;
            max-height: 0;
            opacity: 0;
        }

        .osmi-demo-body.open {
            max-height: 300px;
            opacity: 1;
        }

        .osmi-demo-body-inner {
            padding-top: var(--space-4);
        }

        .osmi-credential-row {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: var(--space-2);
            margin-bottom: var(--space-2);
        }

        .osmi-credential-row:last-child {
            margin-bottom: 0;
        }

        .osmi-badge-role {
            display: inline-flex;
            align-items: center;
            gap: var(--space-1);
            padding: 0.25rem 0.625rem;
            border-radius: var(--radius-full);
            font-weight: 700;
            font-size: 0.625rem;
            letter-spacing: 0.03em;
        }

        .osmi-badge-role.osmi-badge-admin {
            background: var(--osmi-white);
            color: var(--osmi-blue);
        }

        .osmi-badge-role.osmi-badge-applicant {
            background: var(--osmi-red);
            color: var(--osmi-white);
        }

        .osmi-badge-pill {
            background: rgba(255, 255, 255, 0.1);
            color: rgba(255, 255, 255, 0.65);
            padding: 0.25rem 0.625rem;
            border-radius: var(--radius-full);
            font-weight: 500;
            font-size: 0.625rem;
            font-family: 'SF Mono', 'Fira Code', 'Consolas', monospace;
            letter-spacing: 0.02em;
        }

        .osmi-demo-note {
            display: block;
            margin-top: var(--space-3);
            color: rgba(255, 255, 255, 0.35);
            font-size: 0.6875rem;
        }

        /* ==========================================
           FOOTER
           ========================================== */
        .osmi-auth-footer {
            margin-top: var(--space-6);
            text-align: center;
            color: rgba(255, 255, 255, 0.25);
            font-size: 0.6875rem;
            font-weight: 400;
            letter-spacing: 0.02em;
            border-top: 1px solid rgba(255, 255, 255, 0.05);
            padding-top: var(--space-4);
        }

        .osmi-auth-footer .osmi-footer-link {
            color: rgba(255, 255, 255, 0.4);
            text-decoration: none;
            font-weight: 500;
            transition: color var(--transition-fast);
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
        }

        .osmi-auth-footer .osmi-footer-link:hover {
            color: var(--osmi-white);
        }

        /* ==========================================
           ABOUT MODAL - Custom Styles
           ========================================== */
        .osmi-modal-content {
            background: rgba(10, 43, 94, 0.95) !important;
            backdrop-filter: blur(20px);
            border: 1px solid rgba(255, 255, 255, 0.15);
            border-radius: var(--radius-2xl);
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.5);
            color: var(--osmi-white);
        }

        .osmi-modal-content .modal-header {
            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
            padding: 1.25rem 1.5rem 0.75rem;
        }

        .osmi-modal-content .modal-title {
            color: var(--osmi-white);
            font-weight: 800;
        }

        .osmi-modal-content .modal-body {
            padding: 1.5rem;
        }

        .osmi-modal-content .modal-body h6 {
            color: #fca5a5;
            font-weight: 700;
        }

        .osmi-modal-content .modal-body .osmi-about-detail {
            font-size: 0.9375rem;
            line-height: 1.8;
        }

        .osmi-modal-content .modal-body .osmi-about-detail i {
            color: var(--osmi-red);
            width: 1.5rem;
        }

        .osmi-modal-content .modal-footer {
            border-top: 1px solid rgba(255, 255, 255, 0.08);
            padding: 0.75rem 1.5rem 1.25rem;
        }

        .osmi-modal-content .osmi-btn-close-modal {
            background: linear-gradient(135deg, var(--osmi-red) 0%, var(--osmi-red-dark) 100%);
            border: none;
            padding: 0.5rem 2rem;
            border-radius: var(--radius-full);
            font-weight: 700;
            color: var(--osmi-white);
            transition: all var(--transition-base);
            box-shadow: var(--shadow-glow-red);
        }

        .osmi-modal-content .osmi-btn-close-modal:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-glow-red-lg);
        }

        .osmi-modal-content .btn-close-white {
            filter: brightness(0) invert(1);
        }

        /* ==========================================
           RESPONSIVE DESIGN
           ========================================== */
        @media (max-width: 991.98px) {
            .osmi-login-container {
                flex-direction: column;
            }

            .osmi-brand-panel {
                flex: none;
                max-width: 100%;
                padding: var(--space-8) var(--space-6);
                min-height: auto;
            }

            .osmi-brand-panel::before,
            .osmi-brand-panel::after {
                display: none;
            }

            .osmi-brand-title {
                font-size: 1.875rem;
            }

            .osmi-logo-icon {
                width: 72px;
                height: 72px;
            }

            .osmi-logo-icon i {
                font-size: 34px;
            }

            .osmi-auth-panel {
                padding: var(--space-8) var(--space-6);
                min-height: auto;
            }

            .osmi-auth-panel::before,
            .osmi-auth-panel::after {
                display: none;
            }

            .osmi-login-card {
                max-width: 100%;
            }

            .osmi-card-header h2 {
                font-size: 1.5rem;
            }

            .osmi-company-card {
                padding: var(--space-5);
            }

            .osmi-company-card p {
                font-size: 0.75rem;
            }
        }

        @media (max-width: 575.98px) {
            .osmi-brand-panel {
                padding: var(--space-6) var(--space-4);
            }

            .osmi-brand-title {
                font-size: 1.5rem;
            }

            .osmi-tagline {
                font-size: 0.875rem;
            }

            .osmi-logo-icon {
                width: 60px;
                height: 60px;
            }

            .osmi-logo-icon i {
                font-size: 28px;
            }

            .osmi-auth-panel {
                padding: var(--space-6) var(--space-4);
            }

            .osmi-auth-card {
                padding: var(--space-6);
            }

            .osmi-card-header h2 {
                font-size: 1.375rem;
            }

            .osmi-card-header .osmi-subtitle {
                font-size: 0.875rem;
            }

            .osmi-form-group {
                margin-bottom: var(--space-4);
            }

            .osmi-form-control {
                padding: 0.75rem 2.5rem 0.75rem 2.5rem;
                font-size: 0.875rem;
            }

            .osmi-btn-login {
                padding: 0.8125rem var(--space-4);
                font-size: 0.875rem;
            }

            .osmi-demo-hint {
                padding: var(--space-4);
            }

            .osmi-company-card {
                padding: var(--space-4);
            }

            .osmi-company-card p {
                font-size: 0.6875rem;
            }

            .osmi-btn-outline {
                padding: 0.5rem 1.25rem;
                font-size: 0.8125rem;
            }
        }

        /* ==========================================
           UTILITY
           ========================================== */
        input[name="csrf_token"] {
            display: none;
        }

        /* Reduced motion preference */
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: 0.01ms !important;
            }
        }
    </style>
</head>
<body>
    <div class="osmi-login-container">

        <!-- ==========================================
        LEFT PANEL - Brand Information
        ========================================== -->
        <div class="osmi-brand-panel">
            <div class="osmi-brand-content">
                <div class="osmi-logo-container">
                    <!-- Fallback icon if logo image fails to load -->
                    <div class="osmi-logo-icon" id="logoFallback">
                        <i class="bi bi-briefcase-fill"></i>
                    </div>
                    <img src="assets/images/logo.png" alt="OSMI Logo" class="osmi-logo-image" id="logoImage" style="display:none;">
                </div>

                <h1 class="osmi-brand-title">OSMI <span class="osmi-highlight">Portal</span></h1>
                <p class="osmi-tagline">
                    Oriental Service Manpower Inc.<br>
                    <strong>Applicant &amp; Deployment Document Monitoring System</strong>
                </p>

                <div class="mt-3">
                    <span class="osmi-dmw-badge">
                        <i class="bi bi-patch-check-fill"></i>
                        DMW Licensed Agency
                    </span>
                </div>

                <div class="osmi-company-card">
                    <p>
                        <strong>Oriental Service Manpower Inc. (OSMI)</strong> is a licensed Philippine manpower agency located in Manila and accredited by the <strong>Department of Migrant Workers (DMW)</strong>. OSMI recruits and deploys qualified land-based Overseas Filipino Workers (OFWs) to international employers.
                    </p>
                </div>

                <!-- ===== ABOUT US BUTTON ===== -->
                <div class="mt-4">
                    <button type="button" class="osmi-btn-outline" data-bs-toggle="modal" data-bs-target="#aboutModal">
                        <i class="bi bi-info-circle"></i> Learn More About OSMI
                    </button>
                </div>
            </div>
        </div>

        <!-- ==========================================
        RIGHT PANEL - Login Form
        ========================================== -->
        <div class="osmi-auth-panel">
            <div class="osmi-auth-pattern"></div>

            <div class="osmi-login-card">
                <div class="osmi-card-header">
                    <h2>
                        <i class="bi bi-box-arrow-in-right"></i>
                        Welcome Back
                    </h2>
                    <p class="osmi-subtitle">Sign in to access your dashboard</p>
                </div>

                <div class="osmi-auth-card">

                    <!-- ===== LOGOUT SUCCESS MESSAGE ===== -->
                    <?php if ($logout_message): ?>
                        <div class="osmi-alert osmi-alert-success" role="alert" aria-live="polite">
                            <i class="bi bi-check-circle-fill"></i>
                            <div class="osmi-alert-content">
                                <?= htmlspecialchars($logout_message) ?>
                            </div>
                            <button type="button" class="osmi-alert-close" data-bs-dismiss="alert" aria-label="Close alert">
                                <i class="bi bi-x-lg"></i>
                            </button>
                        </div>
                    <?php endif; ?>

                    <!-- ===== ERROR MESSAGE ===== -->
                    <?php if ($error): ?>
                        <div class="osmi-alert osmi-alert-danger" id="errorAlert" role="alert" aria-live="assertive">
                            <i class="bi bi-exclamation-triangle-fill"></i>
                            <div class="osmi-alert-content">
                                <?= $error ?>
                            </div>
                            <?php if ($lock_remaining_seconds > 0): ?>
                                <button type="button" class="osmi-alert-close" data-bs-dismiss="alert" aria-label="Close alert" onclick="location.reload();">
                                    <i class="bi bi-x-lg"></i>
                                </button>
                            <?php else: ?>
                                <button type="button" class="osmi-alert-close" data-bs-dismiss="alert" aria-label="Close alert">
                                    <i class="bi bi-x-lg"></i>
                                </button>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <!-- ===== LOGIN FORM ===== -->
                    <form method="POST" id="loginForm" autocomplete="off" novalidate>
                        <!-- CSRF Token -->
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

                        <!-- Username / Email / Applicant ID -->
                        <div class="osmi-form-group">
                            <label for="username" class="osmi-form-label">
                                <i class="bi bi-person"></i>Username / Email / Applicant ID
                            </label>
                            <div class="osmi-input-wrapper">
                                <i class="bi bi-person osmi-input-icon"></i>
                                <input
                                    type="text"
                                    class="osmi-form-control"
                                    id="username"
                                    name="username"
                                    placeholder="Enter your username, email, or Applicant ID"
                                    required
                                    <?= $lock_remaining_seconds > 0 ? 'disabled' : '' ?>
                                    value="<?= isset($_POST['username']) ? htmlspecialchars($_POST['username']) : '' ?>"
                                    autofocus
                                    autocomplete="username"
                                    aria-describedby="usernameHelp"
                                >
                            </div>
                            <small id="usernameHelp" class="osmi-form-help">
                                <i class="bi bi-info-circle"></i> Use your email, username, or Applicant ID (e.g., OSMI-2026-0001)
                            </small>
                        </div>

                        <!-- Password -->
                        <div class="osmi-form-group">
                            <label for="password" class="osmi-form-label">
                                <i class="bi bi-lock"></i>Password
                            </label>
                            <div class="osmi-input-wrapper">
                                <i class="bi bi-lock osmi-input-icon"></i>
                                <input
                                    type="password"
                                    class="osmi-form-control"
                                    id="password"
                                    name="password"
                                    placeholder="Enter your password"
                                    required
                                    <?= $lock_remaining_seconds > 0 ? 'disabled' : '' ?>
                                    autocomplete="current-password"
                                    aria-describedby="passwordHelp"
                                >
                                <button type="button" class="osmi-toggle-password" id="togglePassword" aria-label="Toggle password visibility" tabindex="0">
                                    <i class="bi bi-eye" id="toggleIcon"></i>
                                </button>
                            </div>
                        </div>

                        <!-- Forgot Password -->
                        <div class="osmi-forgot-row">
                            <a href="forgot_password.php" class="osmi-forgot-link">
                                <i class="bi bi-key"></i>Forgot Password?
                            </a>
                        </div>

                        <!-- Submit Button -->
                        <button type="submit" class="osmi-btn-login" id="loginBtn" <?= $lock_remaining_seconds > 0 ? 'disabled' : '' ?>>
                            <i class="bi bi-box-arrow-in-right" id="loginIcon"></i>
                            <span id="loginText"><?= $lock_remaining_seconds > 0 ? 'Account Locked' : 'Sign In' ?></span>
                        </button>
                    </form>

                    <!-- ===== DIVIDER ===== -->
                    <div class="osmi-auth-divider">
                        <span class="osmi-divider-line"></span>
                        <span class="osmi-divider-text">New Applicant?</span>
                        <span class="osmi-divider-line"></span>
                    </div>

                    <!-- ===== REGISTER LINK ===== -->
                    <div class="osmi-register-row">
                        <a href="public/apply.php" class="osmi-register-btn">
                            <i class="bi bi-pencil-square"></i> Apply Now
                        </a>
                    </div>

                    <!-- ===== CREDENTIAL HINT (DEMO) - Collapsible ===== -->
                    <div class="osmi-demo-hint" id="demoHint">
                        <div class="osmi-demo-toggle" id="demoToggle" role="button" tabindex="0" aria-expanded="false" aria-controls="demoBody">
                            <div class="osmi-demo-title">
                                <i class="bi bi-info-circle"></i>
                                Demo Credentials
                            </div>
                            <i class="bi bi-chevron-down osmi-demo-chevron" id="demoChevron"></i>
                        </div>
                        <div class="osmi-demo-body" id="demoBody">
                            <div class="osmi-demo-body-inner">
                                <div class="osmi-credential-row">
                                    <span class="osmi-badge-role osmi-badge-admin"><i class="bi bi-person-fill-gear"></i>Admin</span>
                                    <span class="osmi-badge-pill">admin</span>
                                    <span class="osmi-badge-pill">password</span>
                                </div>
                                <div class="osmi-credential-row">
                                    <span class="osmi-badge-role osmi-badge-applicant"><i class="bi bi-person-check-fill"></i>Applicant</span>
                                    <span class="osmi-badge-pill">delacruzjuan@gmail.com</span>
                                    <span class="osmi-badge-pill">osmi123</span>
                                </div>
                                <small class="osmi-demo-note">Or use Applicant ID: <span class="osmi-badge-pill">OSMI-2026-0001</span></small>
                            </div>
                        </div>
                    </div>

                    <!-- ===== FOOTER with ABOUT US link ===== -->
                    <div class="osmi-auth-footer">
                        &copy; <?= date('Y') ?> OSMI Document Monitoring System &bull; v1.0
                        <span class="mx-1">|</span>
                        <a href="#" class="osmi-footer-link" data-bs-toggle="modal" data-bs-target="#aboutModal">
                            <i class="bi bi-info-circle"></i> About Us
                        </a>
                    </div>

                </div><!-- /.osmi-auth-card -->
            </div>
        </div>
    </div>

    <!-- ==========================================
    ABOUT US MODAL
    ========================================== -->
    <div class="modal fade" id="aboutModal" tabindex="-1" aria-labelledby="aboutModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content osmi-modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="aboutModalLabel">
                        <i class="bi bi-building me-2"></i>About OSMI
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="osmi-about-detail">
                        <h6 class="mb-3">Oriental Service Manpower Inc.</h6>
                        <p><i class="bi bi-patch-check-fill"></i> <strong>DMW LICENSE:</strong> DMW-016-LB-03042024-PL</p>
                        <p><i class="bi bi-geo-alt-fill"></i> <strong>Address:</strong> 5th FL G.E. Antonino Bldg., Bocobo st., cor Kalaw Ave., Ermita, Manila, Philippines</p>
                        <p><i class="bi bi-envelope-fill"></i> <strong>Email:</strong> recruitment@osmi.ph</p>
                        <p><i class="bi bi-telephone-fill"></i> <strong>Tel. #:</strong> (+632) 8404-4565</p>
                        <hr style="border-color: rgba(255,255,255,0.1);">
                        <p><i class="bi bi-person-video"></i> We are conducting preliminary interview and screening via Walk-in or Zoom Apps.</p>
                        <p class="text-danger fw-bold"><i class="bi bi-exclamation-triangle-fill"></i> No fees in any form and/or will be collected from the applicants.</p>
                        <p><i class="bi bi-shield-exclamation"></i> Beware of illegal recruiters and human traffickers.</p>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="osmi-btn-close-modal" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // ==========================================
        // LOGO FALLBACK HANDLER
        // ==========================================
        (function() {
            const logoImg = document.getElementById('logoImage');
            const logoFallback = document.getElementById('logoFallback');
            if (logoImg && logoFallback) {
                logoImg.onload = function() {
                    logoImg.style.display = 'block';
                    logoFallback.style.display = 'none';
                };
                logoImg.onerror = function() {
                    logoImg.style.display = 'none';
                    logoFallback.style.display = 'inline-flex';
                };
                // Trigger load check
                if (logoImg.complete) {
                    if (logoImg.naturalWidth > 0) {
                        logoImg.onload();
                    } else {
                        logoImg.onerror();
                    }
                }
            }
        })();

        // ==========================================
        // LIVE COUNTDOWN TIMER FOR LOCKOUT
        // ==========================================
        <?php if ($lock_remaining_seconds > 0): ?>
        (function() {
            let remaining = <?= (int)$lock_remaining_seconds ?>;
            const timerElement = document.getElementById('lockTimer');

            function formatTime(seconds) {
                if (seconds < 60) {
                    return seconds + ' second' + (seconds > 1 ? 's' : '');
                }
                const minutes = Math.floor(seconds / 60);
                const remainingSeconds = seconds % 60;
                if (remainingSeconds === 0) {
                    return minutes + ' minute' + (minutes > 1 ? 's' : '');
                }
                return minutes + ' minute' + (minutes > 1 ? 's' : '') + ' and ' + remainingSeconds + ' second' + (remainingSeconds > 1 ? 's' : '');
            }

            function updateTimer() {
                remaining--;
                if (remaining <= 0) {
                    location.reload();
                    return;
                }
                if (timerElement) {
                    timerElement.textContent = formatTime(remaining);
                }
            }

            if (timerElement) {
                setInterval(updateTimer, 1000);
            }
        })();
        <?php endif; ?>

        // ==========================================
        // PREVENT DOUBLE SUBMIT WITH SPINNER
        // ==========================================
        document.getElementById('loginForm').addEventListener('submit', function(e) {
            const btn = document.getElementById('loginBtn');
            const icon = document.getElementById('loginIcon');
            const text = document.getElementById('loginText');

            if (btn.disabled) {
                e.preventDefault();
                return false;
            }

            btn.disabled = true;
            icon.className = '';
            icon.style.cssText = 'width:1rem;height:1rem;border:2px solid rgba(255,255,255,0.3);border-top-color:#fff;border-radius:50%;animation:osmiSpin 0.8s linear infinite;display:inline-block;';
            text.textContent = 'Signing in...';
        });

        // ==========================================
        // TOGGLE PASSWORD VISIBILITY
        // ==========================================
        const togglePassword = document.getElementById('togglePassword');
        const passwordInput = document.getElementById('password');
        const toggleIcon = document.getElementById('toggleIcon');

        if (togglePassword && passwordInput) {
            togglePassword.addEventListener('click', function() {
                const isPassword = passwordInput.getAttribute('type') === 'password';
                passwordInput.setAttribute('type', isPassword ? 'text' : 'password');
                toggleIcon.className = isPassword ? 'bi bi-eye-slash' : 'bi bi-eye';
                togglePassword.setAttribute('aria-label', isPassword ? 'Hide password' : 'Show password');
            });

            togglePassword.addEventListener('keydown', function(e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    togglePassword.click();
                }
            });
        }

        // ==========================================
        // CLEAR ERROR ON INPUT
        // ==========================================
        document.querySelectorAll('#username, #password').forEach(input => {
            input.addEventListener('input', function() {
                const alertEl = document.querySelector('.osmi-alert-danger');
                if (alertEl) {
                    alertEl.style.transition = 'opacity 0.25s ease, transform 0.25s ease';
                    alertEl.style.opacity = '0';
                    alertEl.style.transform = 'translateY(-8px)';
                    setTimeout(() => {
                        if (alertEl.parentNode) alertEl.remove();
                    }, 250);
                }
            });
        });

        // ==========================================
        // AUTO-DISMISS ERROR AFTER 8 SECONDS
        // ==========================================
        (function() {
            const errorAlert = document.getElementById('errorAlert');
            if (errorAlert) {
                setTimeout(() => {
                    if (errorAlert.parentNode) {
                        errorAlert.style.transition = 'opacity 0.4s ease, transform 0.4s ease';
                        errorAlert.style.opacity = '0';
                        errorAlert.style.transform = 'translateY(-10px)';
                        setTimeout(() => {
                            if (errorAlert.parentNode) errorAlert.remove();
                        }, 400);
                    }
                }, 8000);
            }
        })();

        // ==========================================
        // COLLAPSIBLE DEMO CREDENTIALS
        // ==========================================
        (function() {
            const toggle = document.getElementById('demoToggle');
            const body = document.getElementById('demoBody');
            const chevron = document.getElementById('demoChevron');

            if (toggle && body && chevron) {
                // Initially closed (for cleaner UI)
                body.classList.remove('open');
                chevron.classList.remove('open');
                toggle.setAttribute('aria-expanded', 'false');

                function toggleDemo() {
                    const isOpen = body.classList.toggle('open');
                    chevron.classList.toggle('open');
                    toggle.setAttribute('aria-expanded', isOpen);
                }

                toggle.addEventListener('click', toggleDemo);
                toggle.addEventListener('keydown', function(e) {
                    if (e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        toggleDemo();
                    }
                });
            }
        })();

        // ==========================================
        // FOCUS ON USERNAME FIELD
        // ==========================================
        document.addEventListener('DOMContentLoaded', function() {
            const usernameField = document.getElementById('username');
            if (usernameField && !usernameField.value && !usernameField.disabled) {
                setTimeout(() => usernameField.focus(), 100);
            }
        });

        // ==========================================
        // HANDLE PAGE REFRESH - Clear CSRF error
        // ==========================================
        if (window.performance && window.performance.navigation && window.performance.navigation.type === 1) {
            const alertEl = document.querySelector('.osmi-alert-danger');
            if (alertEl && alertEl.textContent.includes('Security validation failed')) {
                alertEl.style.display = 'none';
            }
        }
    </script>
</body>
</html>