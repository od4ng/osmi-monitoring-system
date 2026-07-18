<?php
// ==========================================
// CHANGE PASSWORD - APPLICANT PORTAL
// LIGHT THEME
// ==========================================
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';
require_once '../includes/notification_functions.php';

// ==========================================
// CHECK MAINTENANCE MODE
// ==========================================
if (isMaintenanceMode() && !isAdminUser()) {
    showMaintenancePage();
    exit();
}

// Check if logged in as applicant
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'applicant') {
    header('Location: ../login.php');
    exit();
}

$conn = getConnection();
$applicant_id = $_SESSION['user_id'];
$error = '';
$success = '';

// ==========================================
// GET UNREAD NOTIFICATION COUNT
// ==========================================
$unread_count = getUnreadNotificationCount($applicant_id, 'applicant');

// ==========================================
// HANDLE PASSWORD UPDATE
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    // Fetch current password hash
    $query = $conn->prepare("SELECT password_hash FROM applicants WHERE id = ?");
    $query->bind_param('i', $applicant_id);
    $query->execute();
    $user = $query->get_result()->fetch_assoc();
    
    if (!password_verify($current_password, $user['password_hash'])) {
        $error = "Current password is incorrect.";
    } elseif ($new_password !== $confirm_password) {
        $error = "Passwords do not match.";
    } elseif (!validatePasswordStrength($new_password, $strength_error)) {
        $error = $strength_error;
    } else {
        $new_hash = password_hash($new_password, PASSWORD_DEFAULT);
        $update = $conn->prepare("UPDATE applicants SET password_hash = ? WHERE id = ?");
        $update->bind_param('si', $new_hash, $applicant_id);
        
        if ($update->execute()) {
            logAudit($applicant_id, 'UPDATE', 'applicants', $applicant_id, "Applicant changed their password.");
            
            createApplicantNotification(
                $applicant_id,
                'security',
                'Password Changed',
                'You changed your password successfully.',
                '../applicant_portal/change_password.php'
            );
            
            $success = "Password changed successfully!";
        } else {
            $error = "Database error: " . $conn->error;
        }
    }
}

// ==========================================
// GET APPLICANT INFO FOR DISPLAY
// ==========================================
$app_query = $conn->prepare("SELECT full_name, unique_id FROM applicants WHERE id = ?");
$app_query->bind_param('i', $applicant_id);
$app_query->execute();
$applicant = $app_query->get_result()->fetch_assoc();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Change Password - OSMI Applicant Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        /* ==========================================================
           DESIGN SYSTEM - LIGHT THEME
           ========================================================== */
        :root {
            --osmi-blue: #0a2b5e;
            --osmi-blue-light: #1a3a7a;
            --osmi-red: #c9222c;
            --osmi-red-dark: #a01a22;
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
            --shadow-sm: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -2px rgba(0, 0, 0, 0.1);
            --radius-md: 0.75rem;
            --radius-lg: 1rem;
            --transition: 0.25s cubic-bezier(0.16, 1, 0.3, 1);
        }

        * {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            box-sizing: border-box;
        }

        body {
            background: var(--osmi-gray-100);
            margin: 0;
            padding: 0;
            min-height: 100vh;
            color: var(--osmi-gray-800);
        }

        /* ==========================================================
           LAYOUT
           ========================================================== */
        .main-content {
            margin-left: 260px;
            padding: 20px 28px 30px;
            min-height: calc(100vh - 64px);
            transition: margin-left 0.35s cubic-bezier(0.16, 1, 0.3, 1);
        }

        @media (max-width: 992px) {
            .main-content {
                margin-left: 0;
                padding: 14px;
            }
        }
        @media (max-width: 576px) {
            .main-content {
                padding: 10px;
            }
        }

        .hamburger-toggle {
            display: none;
            background: transparent;
            border: none;
            color: var(--osmi-gray-500);
            padding: 6px 8px;
            border-radius: var(--radius-md);
            cursor: pointer;
            transition: background 0.2s, color 0.2s;
            font-size: 1.5rem;
        }
        .hamburger-toggle:hover {
            background: var(--osmi-gray-100);
            color: var(--osmi-blue);
        }
        @media (max-width: 992px) {
            .hamburger-toggle {
                display: block !important;
            }
        }

        /* ==========================================================
           PAGE HEADER
           ========================================================== */
        .page-header {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 16px;
            gap: 8px;
        }
        .page-header h2 {
            font-weight: 800;
            color: var(--osmi-gray-800);
            margin: 0;
            font-size: 1.3rem;
            letter-spacing: -0.3px;
        }
        .page-header h2 i {
            color: var(--osmi-red);
        }
        .page-header .subtitle {
            color: var(--osmi-gray-500);
            font-size: 0.75rem;
            font-weight: 400;
            margin: 0;
        }
        .page-header .header-actions {
            display: flex;
            gap: 6px;
            flex-wrap: wrap;
            align-items: center;
        }

        .header-badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 3px 12px;
            border-radius: 30px;
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            font-size: 0.6rem;
            color: var(--osmi-gray-600);
            box-shadow: var(--shadow-sm);
        }
        .header-badge .badge-count {
            font-weight: 800;
            font-size: 0.75rem;
            color: var(--osmi-gray-800);
        }

        /* ==========================================================
           CARDS - LIGHT
           ========================================================== */
        .card-light {
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-lg);
            overflow: hidden;
            box-shadow: var(--shadow-sm);
            transition: border-color 0.3s, box-shadow 0.3s;
        }
        .card-light:hover {
            border-color: var(--osmi-gray-300);
            box-shadow: var(--shadow-md);
        }

        .card-header-light {
            padding: 10px 18px;
            border-bottom: 1px solid var(--osmi-gray-200);
            font-weight: 700;
            font-size: 0.75rem;
            color: var(--osmi-gray-700);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 6px;
            background: var(--osmi-gray-50);
        }
        .card-header-light .header-icon {
            color: var(--osmi-red);
            margin-right: 5px;
        }
        .card-header-light .badge-light {
            background: var(--osmi-gray-100);
            color: var(--osmi-gray-500);
            padding: 2px 10px;
            border-radius: 30px;
            font-size: 0.55rem;
            font-weight: 600;
        }

        .card-body-light {
            padding: 16px 18px;
        }

        /* ==========================================================
           FORM ELEMENTS - LIGHT
           ========================================================== */
        .form-label-light {
            font-weight: 600;
            font-size: 0.7rem;
            color: var(--osmi-gray-700);
            margin-bottom: 4px;
            display: flex;
            align-items: center;
            gap: 4px;
        }
        .form-label-light i {
            color: var(--osmi-red);
            font-size: 0.7rem;
        }
        .form-label-light .required {
            color: var(--osmi-red);
        }

        .form-control-light {
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-md);
            padding: 8px 14px;
            font-size: 0.85rem;
            color: var(--osmi-gray-800);
            transition: all var(--transition);
        }
        .form-control-light::placeholder {
            color: var(--osmi-gray-400);
        }
        .form-control-light:focus {
            border-color: var(--osmi-blue);
            box-shadow: 0 0 0 3px rgba(10, 43, 94, 0.08);
            color: var(--osmi-gray-800);
        }

        .input-group-light {
            display: flex;
            align-items: stretch;
        }
        .input-group-light .form-control-light {
            border-radius: var(--radius-md) 0 0 var(--radius-md);
            border-right: none;
        }
        .input-group-light .btn-toggle-password {
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            border-radius: 0 var(--radius-md) var(--radius-md) 0;
            color: var(--osmi-gray-500);
            padding: 0 14px;
            transition: all var(--transition);
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .input-group-light .btn-toggle-password:hover {
            background: var(--osmi-gray-50);
            color: var(--osmi-gray-700);
        }
        .input-group-light .btn-toggle-password:focus {
            outline: none;
        }

        /* ==========================================================
           PASSWORD STRENGTH - LIGHT
           ========================================================== */
        .password-strength {
            height: 4px;
            border-radius: 10px;
            margin-top: 6px;
            background: var(--osmi-gray-200);
            overflow: hidden;
        }
        .password-strength .bar {
            height: 100%;
            width: 0%;
            border-radius: 10px;
            transition: width 0.4s ease;
        }
        .password-strength .bar.weak {
            width: 33%;
            background: #dc2626;
        }
        .password-strength .bar.medium {
            width: 66%;
            background: #f59e0b;
        }
        .password-strength .bar.strong {
            width: 100%;
            background: #059669;
        }

        .password-hint {
            font-size: 0.65rem;
            color: var(--osmi-gray-500);
            margin-top: 4px;
        }
        .password-hint.success {
            color: #059669;
        }
        .password-hint.danger {
            color: #dc2626;
        }
        .password-hint.warning {
            color: #d97706;
        }

        /* ==========================================================
           BUTTONS - LIGHT
           ========================================================== */
        .btn {
            border-radius: var(--radius-md);
            font-weight: 600;
            transition: all var(--transition);
            padding: 6px 16px;
            font-size: 0.75rem;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.06);
        }
        .btn:active {
            transform: translateY(0);
        }

        .btn-danger {
            background: #dc2626;
            border: none;
            color: #fff;
            box-shadow: 0 4px 12px rgba(220, 38, 38, 0.15);
        }
        .btn-danger:hover {
            background: #b91c1c;
            color: #fff;
        }

        .btn-secondary {
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            color: var(--osmi-gray-600);
        }
        .btn-secondary:hover {
            background: var(--osmi-gray-50);
            color: var(--osmi-gray-800);
            border-color: var(--osmi-gray-300);
        }

        .btn-back {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 12px;
            background: transparent;
            color: var(--osmi-gray-500);
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-md);
            font-weight: 600;
            font-size: 0.7rem;
            text-decoration: none;
            transition: all var(--transition);
            cursor: pointer;
        }
        .btn-back:hover {
            background: var(--osmi-gray-50);
            border-color: var(--osmi-gray-300);
            color: var(--osmi-gray-700);
            transform: translateX(-2px);
            text-decoration: none;
        }

        /* ==========================================================
           ALERTS - LIGHT
           ========================================================== */
        .alert-light {
            border-radius: var(--radius-md);
            border: 1px solid var(--osmi-gray-200);
            padding: 8px 14px;
            background: #ffffff;
            border-left: 4px solid transparent;
            margin-bottom: 12px;
            box-shadow: var(--shadow-sm);
        }
        .alert-light.alert-success {
            border-left-color: #059669;
            background: #ecfdf5;
            color: #065f46;
        }
        .alert-light.alert-danger {
            border-left-color: var(--osmi-red);
            background: #fef2f2;
            color: #991b1b;
        }
        .alert-light .alert-icon {
            font-size: 0.9rem;
        }
        .alert-light.alert-success .alert-icon {
            color: #059669;
        }
        .alert-light.alert-danger .alert-icon {
            color: var(--osmi-red);
        }

        /* ==========================================================
           SECURITY TIPS - LIGHT
           ========================================================== */
        .security-tip {
            display: flex;
            align-items: flex-start;
            gap: 8px;
            padding: 4px 0;
            font-size: 0.78rem;
            color: var(--osmi-gray-600);
        }
        .security-tip i {
            margin-top: 2px;
            font-size: 0.9rem;
            flex-shrink: 0;
        }
        .security-tip .text-success {
            color: #059669 !important;
        }
        .security-tip .text-danger {
            color: #dc2626 !important;
        }

        /* ==========================================================
           BACK TO TOP
           ========================================================== */
        .back-to-top {
            position: fixed;
            bottom: 24px;
            right: 24px;
            width: 36px;
            height: 36px;
            border-radius: 50%;
            background: var(--osmi-red);
            color: #fff;
            border: none;
            font-size: 0.9rem;
            cursor: pointer;
            display: none;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 16px rgba(201, 34, 44, 0.25);
            transition: all 0.3s ease;
            z-index: 999;
        }
        .back-to-top:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(201, 34, 44, 0.35);
            background: var(--osmi-red-dark);
        }

        /* ==========================================================
           ANIMATIONS
           ========================================================== */
        @keyframes fadeSlideUp {
            from {
                opacity: 0;
                transform: translateY(12px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        .animate-fade-in {
            animation: fadeSlideUp 0.4s ease forwards;
        }
        .animate-fade-in-d1 {
            animation-delay: 0.06s;
            opacity: 0;
        }
        .animate-fade-in-d2 {
            animation-delay: 0.12s;
            opacity: 0;
        }

        /* ==========================================================
           RESPONSIVE
           ========================================================== */
        @media (max-width: 992px) {
            .page-header {
                flex-direction: column;
                align-items: stretch;
            }
            .page-header h2 {
                font-size: 1.1rem;
            }
            .card-header-light {
                padding: 8px 12px;
            }
            .card-body-light {
                padding: 12px 14px;
            }
        }

        @media (max-width: 768px) {
            .main-content {
                padding: 10px;
            }
            .page-header .subtitle {
                font-size: 0.7rem;
            }
            .form-control-light {
                font-size: 0.78rem;
                padding: 6px 12px;
            }
            .btn {
                font-size: 0.7rem;
                padding: 5px 12px;
            }
            .back-to-top {
                bottom: 16px;
                right: 16px;
                width: 32px;
                height: 32px;
                font-size: 0.8rem;
            }
        }

        @media (max-width: 480px) {
            .main-content {
                padding: 6px;
            }
            .page-header h2 {
                font-size: 0.95rem;
            }
            .form-control-light {
                font-size: 0.7rem;
                padding: 5px 10px;
            }
            .card-body-light {
                padding: 8px 10px;
            }
            .security-tip {
                font-size: 0.7rem;
            }
        }
    </style>
</head>
<body>
    <?php include 'includes/sidebar.php'; ?>
    <?php include 'includes/topbar.php'; ?>

    <div class="main-content">
        <!-- Mobile Toggle -->
        <div class="d-flex justify-content-between align-items-center mb-2 d-lg-none">
            <button class="hamburger-toggle" onclick="toggleSidebar()">
                <i class="bi bi-list"></i>
            </button>
            <h5 class="mb-0 fw-bold text-osmi-gray-800" style="font-size:0.9rem;">Change Password</h5>
            <div></div>
        </div>

        <!-- ========================================== -->
        <!-- PAGE HEADER -->
        <!-- ========================================== -->
        <div class="page-header animate-fade-in">
            <div>
                <h2><i class="bi bi-key me-2"></i>Change Password</h2>
                <p class="subtitle">Secure your account with a new password.</p>
            </div>
            <div class="header-actions">
                <span class="header-badge">
                    <i class="bi bi-shield-lock" style="color: #d97706;"></i>
                    <span style="font-size:0.55rem; color: var(--osmi-gray-500);">Security</span>
                </span>
                <span class="header-badge">
                    <i class="bi bi-person"></i>
                    <span class="badge-count"><?= htmlspecialchars($applicant['unique_id'] ?? 'N/A') ?></span>
                </span>
                <a href="index.php" class="btn-back d-none d-sm-inline-flex">
                    <i class="bi bi-arrow-left"></i> Back
                </a>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- ALERTS -->
        <!-- ========================================== -->
        <?php if ($success): ?>
            <div class="alert-light alert-success alert-dismissible fade show shadow-sm animate-fade-in" role="alert">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-check-circle-fill alert-icon"></i>
                    <span><?= $success ?></span>
                    <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
                </div>
            </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert-light alert-danger alert-dismissible fade show shadow-sm animate-fade-in" role="alert">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-exclamation-triangle-fill alert-icon"></i>
                    <span><?= $error ?></span>
                    <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
                </div>
            </div>
        <?php endif; ?>

        <!-- ========================================== -->
        <!-- CHANGE PASSWORD FORM -->
        <!-- ========================================== -->
        <div class="card-light shadow-sm animate-fade-in animate-fade-in-d1">
            <div class="card-header-light">
                <div>
                    <i class="bi bi-lock header-icon"></i> Change Password
                </div>
                <span class="badge-light">Applicant</span>
            </div>
            <div class="card-body-light">
                <form method="POST" id="passwordForm">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label-light"><i class="bi bi-lock"></i> Current Password <span class="required">*</span></label>
                            <div class="input-group-light">
                                <input type="password" name="current_password" class="form-control-light form-control" id="currentPassword" placeholder="Enter your current password" required>
                                <button type="button" class="btn-toggle-password" onclick="togglePassword('currentPassword', 'currentIcon')" tabindex="-1">
                                    <i class="bi bi-eye" id="currentIcon"></i>
                                </button>
                            </div>
                        </div>
                        <div class="col-12">
                            <label class="form-label-light"><i class="bi bi-lock-fill"></i> New Password <span class="required">*</span></label>
                            <div class="input-group-light">
                                <input type="password" name="new_password" class="form-control-light form-control" id="newPassword" placeholder="Minimum 6 characters" required onkeyup="checkStrength(this.value)">
                                <button type="button" class="btn-toggle-password" onclick="togglePassword('newPassword', 'newIcon')" tabindex="-1">
                                    <i class="bi bi-eye" id="newIcon"></i>
                                </button>
                            </div>
                            <div class="password-strength">
                                <div class="bar" id="strengthBar"></div>
                            </div>
                            <div class="password-hint" id="strengthText">Enter a password with at least 6 characters.</div>
                        </div>
                        <div class="col-12">
                            <label class="form-label-light"><i class="bi bi-check-circle"></i> Confirm New Password <span class="required">*</span></label>
                            <div class="input-group-light">
                                <input type="password" name="confirm_password" class="form-control-light form-control" id="confirmPassword" placeholder="Re-enter your new password" required onkeyup="checkMatch()">
                                <button type="button" class="btn-toggle-password" onclick="togglePassword('confirmPassword', 'confirmIcon')" tabindex="-1">
                                    <i class="bi bi-eye" id="confirmIcon"></i>
                                </button>
                            </div>
                            <div class="password-hint" id="confirmMsg"></div>
                        </div>
                        <div class="col-12">
                            <hr style="border-color: var(--osmi-gray-200); margin: 4px 0;">
                            <div class="d-flex flex-wrap gap-2">
                                <button type="submit" class="btn btn-danger" id="submitBtn">
                                    <i class="bi bi-save"></i> Update Password
                                </button>
                                <a href="index.php" class="btn btn-secondary">Cancel</a>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- SECURITY TIPS -->
        <!-- ========================================== -->
        <div class="card-light shadow-sm mt-3 animate-fade-in animate-fade-in-d2">
            <div class="card-header-light" style="border-color: rgba(245, 158, 11, 0.15);">
                <div>
                    <i class="bi bi-info-circle header-icon" style="color: #d97706 !important;"></i> Password Security Tips
                </div>
                <span class="badge-light">Helpful</span>
            </div>
            <div class="card-body-light">
                <div class="security-tip">
                    <i class="bi bi-check-circle-fill text-success"></i>
                    <span>Use at least <strong>6 characters</strong>.</span>
                </div>
                <div class="security-tip">
                    <i class="bi bi-check-circle-fill text-success"></i>
                    <span>Use a mix of <strong>uppercase and lowercase</strong> letters.</span>
                </div>
                <div class="security-tip">
                    <i class="bi bi-check-circle-fill text-success"></i>
                    <span>Include <strong>numbers</strong> and <strong>special characters</strong> (e.g., !@#$%).</span>
                </div>
                <div class="security-tip">
                    <i class="bi bi-x-circle-fill text-danger"></i>
                    <span>Do not use common passwords like <strong>"123456"</strong> or <strong>"password"</strong>.</span>
                </div>
                <div class="security-tip">
                    <i class="bi bi-x-circle-fill text-danger"></i>
                    <span>Do not share your password with anyone.</span>
                </div>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- FOOTER -->
        <!-- ========================================== -->
        <div class="text-center text-muted small mt-4 pt-3 border-top" style="color: var(--osmi-gray-500) !important; border-color: var(--osmi-gray-200) !important;">
            <i class="bi bi-clock me-1"></i> Page loaded: <?= date('Y-m-d H:i:s') ?>
            <span class="mx-2">|</span>
            <i class="bi bi-shield-lock me-1"></i> Secure Area
        </div>
    </div>

    <!-- ========================================== -->
    <!-- BACK TO TOP -->
    <!-- ========================================== -->
    <button class="back-to-top" id="backToTop" onclick="window.scrollTo({top:0,behavior:'smooth'})">
        <i class="bi bi-chevron-up"></i>
    </button>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // ==========================================
        // CONFIRM LOGOUT
        // ==========================================
        function confirmLogout(event) {
            if (!confirm('Are you sure you want to logout?')) {
                event.preventDefault();
                return false;
            }
            return true;
        }

        // ==========================================
        // SIDEBAR TOGGLE (uses global toggleSidebar)
        // ==========================================

        // ==========================================
        // BACK TO TOP
        // ==========================================
        const backToTopBtn = document.getElementById('backToTop');
        window.addEventListener('scroll', function() {
            if (backToTopBtn) {
                backToTopBtn.style.display = window.scrollY > 400 ? 'flex' : 'none';
            }
        });

        // ==========================================
        // TOGGLE PASSWORD VISIBILITY
        // ==========================================
        function togglePassword(inputId, iconId) {
            const input = document.getElementById(inputId);
            const icon = document.getElementById(iconId);
            if (input && icon) {
                if (input.type === 'password') {
                    input.type = 'text';
                    icon.className = 'bi bi-eye-slash';
                } else {
                    input.type = 'password';
                    icon.className = 'bi bi-eye';
                }
            }
        }

        // ==========================================
        // PASSWORD STRENGTH
        // ==========================================
        function checkStrength(password) {
            const bar = document.getElementById('strengthBar');
            const text = document.getElementById('strengthText');
            
            if (password.length === 0) {
                bar.className = 'bar';
                text.textContent = 'Enter a password with at least 6 characters.';
                text.className = 'password-hint';
                return;
            }
            
            let strength = 0;
            if (password.length >= 6) strength++;
            if (password.length >= 10) strength++;
            if (/[a-z]/.test(password) && /[A-Z]/.test(password)) strength++;
            if (/\d/.test(password)) strength++;
            if (/[^a-zA-Z0-9]/.test(password)) strength++;
            
            if (strength <= 1) {
                bar.className = 'bar weak';
                text.textContent = 'Weak password. Add more characters and variety.';
                text.className = 'password-hint danger';
            } else if (strength <= 3) {
                bar.className = 'bar medium';
                text.textContent = 'Medium password. Add numbers and special characters.';
                text.className = 'password-hint warning';
            } else {
                bar.className = 'bar strong';
                text.textContent = 'Strong password! Good job.';
                text.className = 'password-hint success';
            }
        }

        // ==========================================
        // CONFIRM PASSWORD MATCH
        // ==========================================
        function checkMatch() {
            const newPass = document.getElementById('newPassword').value;
            const confirmPass = document.getElementById('confirmPassword').value;
            const msg = document.getElementById('confirmMsg');
            
            if (confirmPass.length === 0) {
                msg.textContent = '';
                msg.className = 'password-hint';
                return;
            }
            
            if (newPass === confirmPass) {
                msg.innerHTML = '<i class="bi bi-check-circle-fill"></i> Passwords match!';
                msg.className = 'password-hint success';
            } else {
                msg.innerHTML = '<i class="bi bi-x-circle-fill"></i> Passwords do not match.';
                msg.className = 'password-hint danger';
            }
        }

        // ==========================================
        // FORM VALIDATION
        // ==========================================
        document.getElementById('passwordForm')?.addEventListener('submit', function(e) {
            const newPass = document.getElementById('newPassword').value;
            const confirmPass = document.getElementById('confirmPassword').value;
            
            if (newPass !== confirmPass) {
                e.preventDefault();
                alert('Passwords do not match. Please check and try again.');
                return false;
            }
            
            if (newPass.length < 6) {
                e.preventDefault();
                alert('Password must be at least 6 characters long.');
                return false;
            }
            
            const btn = document.getElementById('submitBtn');
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span> Updating...';
            }
            return true;
        });

        // ==========================================
        // AUTO-DISMISS ALERTS
        // ==========================================
        document.addEventListener('DOMContentLoaded', function() {
            const alerts = document.querySelectorAll('.alert-light');
            alerts.forEach(alert => {
                const closeBtn = alert.querySelector('.btn-close');
                if (closeBtn) {
                    setTimeout(() => {
                        closeBtn.click();
                    }, 6000);
                }
            });
        });

        // ==========================================
        // KEYBOARD SHORTCUTS
        // ==========================================
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                const alerts = document.querySelectorAll('.alert-light');
                alerts.forEach(alert => {
                    const closeBtn = alert.querySelector('.btn-close');
                    if (closeBtn) closeBtn.click();
                });
                const sidebar = document.getElementById('appSidebar');
                if (window.innerWidth <= 992 && sidebar && sidebar.classList.contains('open')) {
                    closeSidebar();
                }
            }
        });
    </script>
</body>
</html>