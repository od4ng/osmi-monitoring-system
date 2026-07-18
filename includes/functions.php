<?php
// ==========================================
// FUNCTIONS - OSMI SYSTEM (FULLY UPGRADED)
// ==========================================

// ==========================================
// STATUS BADGE FUNCTION
// ==========================================

/**
 * Get HTML badge for applicant status
 * @param string $status
 * @return string HTML badge
 */
function getStatusBadge($status) {
    $colors = [
        'Applied' => 'secondary',
        'Initial Screening' => 'info',
        'Interview' => 'primary',
        'Skill Assessment' => 'warning',
        'For Medical' => 'warning',
        'For Contract Signing' => 'info',
        'For OEC' => 'info',
        'For PDOS' => 'info',
        'For Visa' => 'info',
        'For Ticket' => 'info',
        'Ready for Deployment' => 'success',
        'Deployed' => 'success',
        'Failed' => 'danger',
        'Manpower Pooling' => 'dark',
        'Selected' => 'success',
        'Unselected' => 'secondary',
        'Unfit' => 'danger',
        'Backout' => 'secondary' 
    ];
    $color = $colors[$status] ?? 'secondary';
    return "<span class='badge bg-{$color}'>" . htmlspecialchars($status) . "</span>";
}

/**
 * Get status color for CSS (without HTML)
 * @param string $status
 * @return string Color name
 */
function getStatusColor($status) {
    $colors = [
        'Applied' => 'secondary',
        'Initial Screening' => 'info',
        'Interview' => 'primary',
        'Skill Assessment' => 'warning',
        'For Medical' => 'warning',
        'For Contract Signing' => 'info',
        'For OEC' => 'info',
        'For PDOS' => 'info',
        'For Visa' => 'info',
        'For Ticket' => 'info',
        'Ready for Deployment' => 'success',
        'Deployed' => 'success',
        'Failed' => 'danger',
        'Manpower Pooling' => 'dark',
        'Selected' => 'success',
        'Unselected' => 'secondary',
        'Unfit' => 'danger',
        'Backout' => 'secondary'
    ];
    return $colors[$status] ?? 'secondary';
}

/**
 * Get all valid statuses as array
 * @return array
 */
function getAllStatuses() {
    return [
        'Applied',
        'Initial Screening',
        'Interview',
        'Skill Assessment',
        'For Medical',
        'For Contract Signing',
        'For OEC',
        'For PDOS',
        'For Visa',
        'For Ticket',
        'Ready for Deployment',
        'Deployed',
        'Failed',
        'Manpower Pooling',
        'Selected',
        'Unselected',
        'Unfit',
        'Backout'
    ];
}

// ==========================================
// TIME AGO FUNCTION
// ==========================================

/**
 * Convert timestamp to "time ago" format
 * @param string $timestamp
 * @return string
 */
function timeAgo($timestamp) {
    if (empty($timestamp)) {
        return 'N/A';
    }
    
    $time = strtotime($timestamp);
    if ($time === false) {
        return 'Invalid date';
    }
    
    $diff = time() - $time;
    
    if ($diff < 0) {
        return 'Future date';
    } elseif ($diff < 60) {
        return 'Just now';
    } elseif ($diff < 3600) {
        $minutes = floor($diff / 60);
        return $minutes . 'm ago';
    } elseif ($diff < 86400) {
        $hours = floor($diff / 3600);
        return $hours . 'h ago';
    } elseif ($diff < 604800) {
        $days = floor($diff / 86400);
        return $days . 'd ago';
    } elseif ($diff < 2592000) { // 30 days
        $weeks = floor($diff / 604800);
        return $weeks . 'w ago';
    } else {
        return date('M d, Y', $time);
    }
}

// ==========================================
// DATE FORMATTING
// ==========================================

/**
 * Format date for display
 * @param string|null $date
 * @param string $format
 * @return string
 */
function formatDate($date, $format = 'M d, Y') {
    if (empty($date) || $date === '0000-00-00' || $date === '0000-00-00 00:00:00') {
        return 'N/A';
    }
    $timestamp = strtotime($date);
    if ($timestamp === false) {
        return 'Invalid date';
    }
    return date($format, $timestamp);
}

/**
 * Format date for database (Y-m-d)
 * @param string $date
 * @return string|null
 */
function formatDateForDb($date) {
    if (empty($date)) {
        return null;
    }
    $timestamp = strtotime($date);
    if ($timestamp === false) {
        return null;
    }
    return date('Y-m-d', $timestamp);
}

// ==========================================
// ROLE HELPER FUNCTIONS
// ==========================================

/**
 * Get role badge HTML
 * @param string $role
 * @return string HTML badge
 */
function getRoleBadge($role) {
    $colors = [
        'admin' => 'danger',
        'hr' => 'primary',
        'crew' => 'success'
    ];
    $labels = [
        'admin' => 'Admin',
        'hr' => 'HR Staff',
        'crew' => 'Crew'
    ];
    $color = $colors[$role] ?? 'secondary';
    $label = $labels[$role] ?? ucfirst($role);
    return "<span class='badge bg-{$color}'>" . htmlspecialchars($label) . "</span>";
}

/**
 * Check if current user is an applicant (Crew)
 * @return bool
 */
function isCrew() {
    return isset($_SESSION['user_type']) && $_SESSION['user_type'] === 'applicant';
}

/**
 * Check if current user is an admin
 * @return bool
 */
function isAdminUser() {
    return isset($_SESSION['user_type']) && $_SESSION['user_type'] === 'admin';
}

/**
 * Get current user ID from session
 * @return int|null
 */
function getCurrentUserId() {
    return $_SESSION['user_id'] ?? null;
}

/**
 * Get current user role from session
 * @return string|null
 */
function getCurrentUserRole() {
    return $_SESSION['role'] ?? null;
}

// ==========================================
// APPLICANT PERMISSIONS
// ==========================================

/**
 * Check if applicant can access documents based on status
 * @param string $status
 * @return bool
 */
function canAccessDocuments($status) {
    $restricted_statuses = ['Unselected', 'Unfit', 'Manpower Pooling', 'Backout', 'Failed'];
    return !in_array($status, $restricted_statuses);
}

/**
 * Check if applicant can edit their profile
 * @param string $status
 * @return bool
 */
function canEditProfile($status) {
    $restricted_statuses = ['Deployed', 'Failed', 'Unfit', 'Backout'];
    return !in_array($status, $restricted_statuses);
}

// ==========================================
// PASSWORD VALIDATION
// ==========================================

/**
 * Validate password strength
 * @param string $password
 * @param string|null &$error
 * @return bool
 */
function validatePasswordStrength($password, &$error = null) {
    $error = '';
    
    if (strlen($password) < 8) {
        $error = "Password must be at least 8 characters long.";
        return false;
    }
    if (!preg_match('/[A-Z]/', $password)) {
        $error = "Password must contain at least one uppercase letter.";
        return false;
    }
    if (!preg_match('/[a-z]/', $password)) {
        $error = "Password must contain at least one lowercase letter.";
        return false;
    }
    if (!preg_match('/[0-9]/', $password)) {
        $error = "Password must contain at least one number.";
        return false;
    }
    if (!preg_match('/[^a-zA-Z0-9]/', $password)) {
        $error = "Password must contain at least one special character (!@#$%^&*).";
        return false;
    }
    
    return true;
}

/**
 * Generate a secure random password
 * @param int $length
 * @return string
 */
function generateRandomPassword($length = 12) {
    $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*()';
    $password = '';
    for ($i = 0; $i < $length; $i++) {
        $password .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $password;
}

// ==========================================
// SANITIZATION & VALIDATION
// ==========================================

/**
 * Sanitize input string
 * @param string $input
 * @return string
 */
function sanitizeInput($input) {
    return htmlspecialchars(strip_tags(trim($input)), ENT_QUOTES, 'UTF-8');
}

/**
 * Validate email address
 * @param string $email
 * @return bool
 */
function isValidEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Validate mobile number (Philippine format)
 * @param string $number
 * @return bool
 */
function isValidMobileNumber($number) {
    $number = preg_replace('/[^0-9]/', '', $number);
    return preg_match('/^09[0-9]{9}$/', $number) === 1;
}

// ==========================================
// MAINTENANCE MODE
// ==========================================

/**
 * Check if system is in maintenance mode
 * @return bool
 */
function isMaintenanceMode() {
    try {
        $conn = getConnection();
        $query = $conn->query("SELECT setting_value FROM settings WHERE setting_key = 'maintenance_mode'");
        if ($query && $row = $query->fetch_assoc()) {
            return $row['setting_value'] == '1';
        }
        return false;
    } catch (Exception $e) {
        return false;
    } finally {
        if (isset($conn)) {
            $conn->close();
        }
    }
}

// ==========================================
// MAINTENANCE PAGE
// ==========================================

/**
 * Show maintenance mode page with auto-refresh
 * This will exit the script
 */
function showMaintenancePage() {
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Maintenance Mode - OSMI</title>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
        <style>
            * { font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif; }
            body {
                background: linear-gradient(135deg, #0a2b5e 0%, #1a3a7a 50%, #2a4a8a 100%);
                min-height: 100vh;
                display: flex;
                align-items: center;
                justify-content: center;
                margin: 0;
                padding: 20px;
            }
            .maintenance-card {
                background: #ffffff;
                border-radius: 24px;
                padding: 50px 40px;
                max-width: 550px;
                width: 100%;
                text-align: center;
                box-shadow: 0 20px 60px rgba(0,0,0,0.3);
                animation: fadeSlideUp 0.6s ease forwards;
            }
            @keyframes fadeSlideUp {
                from { opacity: 0; transform: translateY(30px); }
                to { opacity: 1; transform: translateY(0); }
            }
            .maintenance-card .icon-wrapper {
                width: 100px;
                height: 100px;
                border-radius: 50%;
                background: #fef3c7;
                display: flex;
                align-items: center;
                justify-content: center;
                margin: 0 auto 20px;
                font-size: 3rem;
                color: #f59e0b;
            }
            .maintenance-card h1 {
                font-weight: 800;
                color: #0a2b5e;
                font-size: 2rem;
                margin-bottom: 10px;
            }
            .maintenance-card .subtitle {
                color: #6b7280;
                font-size: 1rem;
                margin-bottom: 24px;
            }
            .maintenance-card .divider {
                height: 2px;
                background: linear-gradient(90deg, transparent, #0a2b5e, transparent);
                opacity: 0.1;
                margin: 20px 0;
            }
            .maintenance-card .status-badge {
                display: inline-block;
                background: #fef3c7;
                color: #92400e;
                padding: 6px 20px;
                border-radius: 30px;
                font-weight: 600;
                font-size: 0.8rem;
            }
            .maintenance-card .btn-group-custom {
                display: flex;
                flex-direction: column;
                gap: 10px;
                margin-top: 20px;
            }
            .maintenance-card .btn-group-custom .btn {
                padding: 12px 24px;
                border-radius: 12px;
                font-weight: 700;
                font-size: 0.95rem;
                transition: all 0.3s ease;
                text-decoration: none;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                gap: 8px;
                cursor: pointer;
                border: none;
                width: 100%;
            }
            .maintenance-card .btn-group-custom .btn:hover {
                transform: translateY(-2px);
                box-shadow: 0 4px 14px rgba(0,0,0,0.12);
            }
            .btn-login {
                background: #0a2b5e;
                color: #fff;
            }
            .btn-login:hover {
                background: #1a3a7a;
                color: #fff;
            }
            .btn-refresh {
                background: transparent;
                border: 2px solid #0a2b5e !important;
                color: #0a2b5e;
            }
            .btn-refresh:hover {
                background: #0a2b5e;
                color: #fff;
            }
            .maintenance-card .contact-info {
                font-size: 0.85rem;
                color: #6b7280;
            }
            .maintenance-card .contact-info a {
                color: #0a2b5e;
                text-decoration: none;
                font-weight: 600;
            }
            .maintenance-card .contact-info a:hover {
                text-decoration: underline;
            }
            .maintenance-card .auto-refresh {
                font-size: 0.75rem;
                color: #9ca3af;
                margin-top: 16px;
            }
            .maintenance-card .auto-refresh .countdown {
                font-weight: 700;
                color: #0a2b5e;
            }
            @media (max-width: 576px) {
                .maintenance-card {
                    padding: 30px 20px;
                }
                .maintenance-card h1 {
                    font-size: 1.5rem;
                }
                .maintenance-card .icon-wrapper {
                    width: 80px;
                    height: 80px;
                    font-size: 2.5rem;
                }
                .maintenance-card .btn-group-custom .btn {
                    padding: 10px 18px;
                    font-size: 0.85rem;
                }
            }
        </style>
    </head>
    <body>
        <div class="maintenance-card">
            <div class="icon-wrapper">
                <i class="bi bi-tools"></i>
            </div>
            <h1>🔧 Maintenance Mode</h1>
            <p class="subtitle">
                The system is currently undergoing scheduled maintenance. 
                Please check back later.
            </p>
            <span class="status-badge">
                <i class="bi bi-clock me-1"></i> Expected to resume shortly
            </span>
            
            <div class="divider"></div>
            
            <div class="btn-group-custom">
                <button onclick="goToLogin()" class="btn btn-login">
                    <i class="bi bi-box-arrow-in-left"></i> Back to Login
                </button>
                <button onclick="location.reload()" class="btn btn-refresh">
                    <i class="bi bi-arrow-repeat"></i> Try Again
                </button>
            </div>
            
            <div class="divider"></div>
            
            <p class="contact-info mb-2">
                <i class="bi bi-building me-1"></i>
                Oriental Service Manpower Inc.
            </p>
            <p class="contact-info">
                <i class="bi bi-envelope me-1"></i>
                <a href="mailto:info@osmi.ph">info@osmi.ph</a>
                &nbsp;|&nbsp;
                <i class="bi bi-telephone me-1"></i>
                <a href="tel:+6321234567">+63 (2) 123-4567</a>
            </p>
            <p class="contact-info small mt-2">
                We apologize for any inconvenience.
            </p>
            
            <div class="auto-refresh" id="autoRefresh">
                <i class="bi bi-clock me-1"></i>
                Auto-refresh in <span class="countdown" id="countdownTimer">30</span> seconds
            </div>
        </div>
    </body>
    </html>
    <script>
        function goToLogin() {
            var path = window.location.pathname;
            if (path.indexOf('/applicant_portal/') !== -1 || 
                path.indexOf('/admin/') !== -1 || 
                path.indexOf('/public/') !== -1) {
                window.location.href = '../login.php';
            } else {
                window.location.href = '/osmi_system/login.php';
            }
        }
        
        let seconds = 30;
        const timer = document.getElementById('countdownTimer');
        setInterval(function() {
            seconds--;
            if (seconds <= 0) {
                location.reload();
            } else {
                timer.textContent = seconds;
            }
        }, 1000);
        
        document.addEventListener('keydown', function(e) {
            if ((e.key === 'r' || e.key === 'R') && !e.ctrlKey && !e.metaKey) {
                e.preventDefault();
                location.reload();
            }
            if ((e.key === 'l' || e.key === 'L') && !e.ctrlKey && !e.metaKey) {
                e.preventDefault();
                goToLogin();
            }
        });
    </script>
    <?php
    exit();
}

// ==========================================
// USER HELPERS
// ==========================================

/**
 * Get user by ID from users table (admin/staff only)
 * @param int $id
 * @return array|null
 */
function getUserById($id) {
    $conn = getConnection();
    $stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();
    $conn->close();
    return $user;
}

// ==========================================
// NOTE: getApplicantByUniqueId() is defined in db.php
//       Do NOT redeclare it here!
// ==========================================

// ==========================================
// DEPLOYMENT HELPERS
// ==========================================

/**
 * Get deployment statuses for dropdown
 * @return array
 */
function getDeploymentStatuses() {
    return ['Pending', 'In Progress', 'Deployed', 'Completed', 'Cancelled'];
}

/**
 * Check if applicant is ready for deployment
 * @param array $applicant
 * @return bool
 */
function isReadyForDeployment($applicant) {
    // Check status
    if ($applicant['current_status'] !== 'Ready for Deployment') {
        return false;
    }
    
    // Check all required documents are uploaded
    $required_docs = ['resume_cv', 'psa', 'nbi_clearance', 'coe', 'training_certs', 'diploma_tor', 'ereg_peos', 'valid_passport'];
    foreach ($required_docs as $doc) {
        if ($applicant[$doc] !== 'Yes') {
            return false;
        }
    }
    
    // Check if passport is not expired
    if ($applicant['passport_expiry'] && strtotime($applicant['passport_expiry']) < time()) {
        return false;
    }
    
    return true;
}

// ==========================================
// NOTIFICATION HELPERS
// ==========================================

/**
 * Add notification for user
 * @param int $user_id
 * @param string $message
 * @param string $type
 * @param string $link
 * @return bool
 */
function addNotification($user_id, $message, $type = 'info', $link = '') {
    try {
        $conn = getConnection();
        $stmt = $conn->prepare("INSERT INTO notifications (user_id, message, type, link, is_read, created_at) VALUES (?, ?, ?, ?, 0, NOW())");
        $stmt->bind_param("isss", $user_id, $message, $type, $link);
        $result = $stmt->execute();
        $stmt->close();
        $conn->close();
        return $result;
    } catch (Exception $e) {
        return false;
    }
}   

// ==========================================
// FORMAT STATUS BADGE (Alias for consistency)
// ==========================================

function formatStatusBadge($status) {
    return getStatusBadge($status);
}
?>