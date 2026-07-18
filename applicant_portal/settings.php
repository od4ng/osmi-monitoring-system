<?php
// ==========================================
// INCLUDES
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
$id = $_SESSION['user_id'];

// ==========================================
// FETCH APPLICANT DATA
// ==========================================
$app_query = $conn->prepare("SELECT * FROM applicants WHERE id = ?");
$app_query->bind_param('i', $id);
$app_query->execute();
$app = $app_query->get_result()->fetch_assoc();

if (!$app) {
    session_destroy();
    header('Location: ../login.php');
    exit();
}

// ==========================================
// GET UNREAD NOTIFICATION COUNT
// ==========================================
$unread_count = getUnreadNotificationCount($id, 'applicant');

// ==========================================
// FETCH SETTINGS FOR CONTACT INFO
// ==========================================
$settings_query = $conn->query("SELECT * FROM settings");
$settings_data = [];
while ($row = $settings_query->fetch_assoc()) {
    $settings_data[$row['setting_key']] = $row['setting_value'];
}

// ==========================================
// CALCULATE DOCUMENT COMPLETION
// ==========================================
$requirements = ['resume_cv', 'psa', 'nbi_clearance', 'coe', 'training_certs', 'diploma_tor', 'ereg_peos', 'valid_passport'];
$total_req = count($requirements);
$met_req = 0;
foreach ($requirements as $req) {
    if (isset($app[$req]) && $app[$req] === 'Yes') {
        $met_req++;
    }
}
$completion_percentage = ($total_req > 0) ? round(($met_req / $total_req) * 100) : 0;

// ==========================================
// GET DOCUMENT UPLOAD COUNT
// ==========================================
$doc_query = $conn->prepare("SELECT COUNT(DISTINCT doc_type) as uploaded FROM applicant_documents WHERE applicant_id = ?");
$doc_query->bind_param('i', $id);
$doc_query->execute();
$doc_result = $doc_query->get_result()->fetch_assoc();
$uploaded_count = $doc_result['uploaded'] ?? 0;

// ==========================================
// TOTAL REQUIRED DOCUMENTS - FIXED TO 20
// ==========================================
$total_required_docs = 20;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings - OSMI Applicant Portal</title>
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
           SETTINGS GRID
           ========================================================== */
        .settings-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 16px;
        }

        .settings-card {
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-lg);
            padding: 24px 20px;
            text-align: center;
            transition: all 0.3s ease;
            text-decoration: none;
            color: var(--osmi-gray-700);
            background: #ffffff;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 10px;
            height: 100%;
            position: relative;
            overflow: hidden;
            box-shadow: var(--shadow-sm);
        }

        .settings-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: transparent;
            transition: background 0.3s ease;
        }

        .settings-card:hover::before {
            background: var(--osmi-red);
        }

        .settings-card:hover {
            border-color: var(--osmi-blue);
            background: #ffffff;
            transform: translateY(-6px);
            box-shadow: var(--shadow-md);
        }

        .settings-card .card-icon {
            font-size: 2.8rem;
            color: var(--osmi-red);
            transition: transform 0.3s ease;
        }

        .settings-card:hover .card-icon {
            transform: scale(1.05);
        }

        .settings-card .card-title {
            font-weight: 700;
            font-size: 1.05rem;
            color: var(--osmi-blue);
        }

        .settings-card .card-desc {
            font-size: 0.82rem;
            color: var(--osmi-gray-500);
            line-height: 1.5;
        }

        .settings-card .card-badge {
            font-size: 0.6rem;
            padding: 3px 12px;
            border-radius: 30px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }

        .settings-card .card-badge.primary {
            background: #dbeafe;
            color: #1e40af;
        }

        .settings-card .card-badge.success {
            background: #d1fae5;
            color: #065f46;
        }

        .settings-card .card-badge.warning {
            background: #fef3c7;
            color: #92400e;
        }

        .settings-card .card-badge.danger {
            background: #fee2e2;
            color: #991b1b;
        }

        .settings-card .card-badge.info {
            background: #e0e7ff;
            color: #3730a3;
        }

        /* ==========================================================
           ACCOUNT INFO CARD - LIGHT
           ========================================================== */
        .account-info-card {
            background: var(--osmi-gray-50);
            border-radius: var(--radius-lg);
            padding: 24px 28px;
            border: 1px solid var(--osmi-gray-200);
            transition: all 0.3s ease;
        }

        .account-info-card:hover {
            border-color: var(--osmi-blue);
            box-shadow: var(--shadow-md);
            transform: translateY(-2px);
        }

        .account-info-card .info-header {
            display: flex;
            align-items: center;
            gap: 12px;
            padding-bottom: 14px;
            border-bottom: 1px solid var(--osmi-gray-200);
            margin-bottom: 16px;
        }

        .account-info-card .info-header .header-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: rgba(10, 43, 94, 0.08);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            color: var(--osmi-blue);
            flex-shrink: 0;
        }

        .account-info-card .info-header .header-title {
            font-weight: 700;
            font-size: 1rem;
            color: var(--osmi-blue);
            margin: 0;
        }

        .account-info-card .info-header .header-badge {
            margin-left: auto;
            font-size: 0.6rem;
            padding: 4px 14px;
            border-radius: 20px;
            font-weight: 600;
            background: rgba(201, 34, 44, 0.08);
            color: var(--osmi-red);
        }

        .account-info-card .info-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 12px;
        }

        .account-info-card .info-item {
            padding: 6px 0;
            border-bottom: 1px solid rgba(229, 233, 240, 0.4);
        }

        .account-info-card .info-item:last-child {
            border-bottom: none;
        }

        .account-info-card .info-item .info-label {
            font-size: 0.6rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: var(--osmi-gray-500);
            font-weight: 600;
        }

        .account-info-card .info-item .info-value {
            font-size: 0.9rem;
            font-weight: 600;
            color: var(--osmi-gray-800);
            margin-top: 1px;
        }

        .account-info-card .info-item .info-value.text-success {
            color: #059669;
        }

        .account-info-card .info-item .info-value.text-warning {
            color: #d97706;
        }

        /* ==========================================================
           SUPPORT CARD - LIGHT
           ========================================================== */
        .support-card-upgraded {
            background: #ffffff;
            border-radius: var(--radius-lg);
            padding: 28px 30px;
            border: 1px solid var(--osmi-gray-200);
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
            box-shadow: var(--shadow-sm);
        }

        .support-card-upgraded:hover {
            border-color: var(--osmi-red);
            box-shadow: var(--shadow-md);
            transform: translateY(-2px);
        }

        .support-card-upgraded .support-icon-wrapper {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--osmi-red), var(--osmi-red-dark));
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            color: #fff;
            margin-bottom: 16px;
            box-shadow: 0 4px 16px rgba(201, 34, 44, 0.2);
        }

        .support-card-upgraded .support-title {
            font-weight: 800;
            font-size: 1.2rem;
            color: var(--osmi-blue);
            margin-bottom: 4px;
        }

        .support-card-upgraded .support-desc {
            color: var(--osmi-gray-500);
            font-size: 0.9rem;
            margin-bottom: 16px;
        }

        .support-card-upgraded .support-divider {
            height: 1px;
            background: linear-gradient(90deg, var(--osmi-gray-200), transparent);
            margin: 12px 0 16px;
        }

        .support-card-upgraded .support-contact-item {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 6px 0;
            transition: all 0.2s ease;
        }

        .support-card-upgraded .support-contact-item:hover {
            transform: translateX(4px);
        }

        .support-card-upgraded .support-contact-item .contact-icon {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            background: rgba(201, 34, 44, 0.08);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1rem;
            color: var(--osmi-red);
            flex-shrink: 0;
            transition: all 0.3s ease;
        }

        .support-card-upgraded .support-contact-item:hover .contact-icon {
            background: rgba(201, 34, 44, 0.15);
            transform: scale(1.05);
        }

        .support-card-upgraded .support-contact-item .contact-label {
            font-size: 0.65rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: var(--osmi-gray-400);
            font-weight: 600;
        }

        .support-card-upgraded .support-contact-item .contact-value {
            font-weight: 600;
            color: var(--osmi-gray-800);
            font-size: 0.9rem;
            text-decoration: none;
            transition: color 0.2s ease;
        }

        .support-card-upgraded .support-contact-item .contact-value:hover {
            color: var(--osmi-red);
        }

        .support-card-upgraded .support-footer {
            margin-top: 16px;
            padding-top: 14px;
            border-top: 1px solid var(--osmi-gray-200);
            font-size: 0.7rem;
            color: var(--osmi-gray-400);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .support-card-upgraded .support-footer i {
            color: #22c55e;
        }

        /* ==========================================================
           BUTTONS - LIGHT
           ========================================================== */
        .btn {
            border-radius: var(--radius-md);
            font-weight: 600;
            transition: all var(--transition);
            padding: 8px 20px;
            font-size: 0.85rem;
        }
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.06);
        }

        .btn-danger {
            background: var(--osmi-red);
            border: none;
            color: #fff;
        }
        .btn-danger:hover {
            background: var(--osmi-red-dark);
            box-shadow: 0 5px 15px rgba(201, 34, 44, 0.2);
        }

        .btn-primary {
            background: var(--osmi-blue);
            border: none;
            color: #fff;
        }
        .btn-primary:hover {
            background: var(--osmi-blue-light);
            box-shadow: 0 5px 15px rgba(10, 43, 94, 0.2);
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
            animation-delay: 0.05s;
            opacity: 0;
        }
        .animate-fade-in-d2 {
            animation-delay: 0.10s;
            opacity: 0;
        }
        .animate-fade-in-d3 {
            animation-delay: 0.15s;
            opacity: 0;
        }
        .animate-fade-in-d4 {
            animation-delay: 0.20s;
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
            .settings-grid {
                grid-template-columns: 1fr 1fr;
                gap: 10px;
            }
            .settings-card {
                padding: 16px 14px;
            }
            .settings-card .card-icon {
                font-size: 2rem;
            }
            .settings-card .card-title {
                font-size: 0.9rem;
            }
            .settings-card .card-desc {
                font-size: 0.7rem;
            }
            .account-info-card {
                padding: 18px 16px;
            }
            .account-info-card .info-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 8px;
            }
            .support-card-upgraded {
                padding: 20px;
            }
            .support-card-upgraded .support-icon-wrapper {
                width: 48px;
                height: 48px;
                font-size: 1.4rem;
            }
            .back-to-top {
                bottom: 16px;
                right: 16px;
                width: 32px;
                height: 32px;
                font-size: 0.8rem;
            }
        }

        @media (max-width: 768px) {
            .main-content {
                padding: 10px;
            }
            .page-header .subtitle {
                font-size: 0.7rem;
            }
            .settings-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 480px) {
            .main-content {
                padding: 6px;
            }
            .page-header h2 {
                font-size: 0.95rem;
            }
            .account-info-card {
                padding: 12px 10px;
            }
            .account-info-card .info-grid {
                grid-template-columns: 1fr 1fr;
                gap: 4px;
            }
            .account-info-card .info-item .info-value {
                font-size: 0.8rem;
            }
            .support-card-upgraded {
                padding: 14px;
            }
            .support-card-upgraded .support-contact-item {
                flex-wrap: wrap;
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
            <h5 class="mb-0 fw-bold text-osmi-gray-800" style="font-size:0.9rem;">Settings</h5>
            <a href="index.php" class="btn-back"><i class="bi bi-arrow-left"></i> Back</a>
        </div>

        <!-- ========================================== -->
        <!-- PAGE HEADER -->
        <!-- ========================================== -->
        <div class="page-header animate-fade-in">
            <div>
                <h2><i class="bi bi-gear-fill me-2"></i>Account Settings</h2>
                <p class="subtitle">Manage your profile, security, and preferences.</p>
            </div>
            <div class="header-actions">
                <span class="header-badge">
                    <i class="bi bi-person"></i>
                    <span class="badge-count"><?= htmlspecialchars($_SESSION['full_name'] ?? 'User') ?></span>
                </span>
            
                <a href="index.php" class="btn-back d-none d-sm-inline-flex">
                    <i class="bi bi-arrow-left"></i> Back
                </a>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- SETTINGS GRID -->
        <!-- ========================================== -->
        <div class="settings-grid">
            <!-- 1. My Profile -->
            <a href="profile.php" class="settings-card animate-fade-in animate-fade-in-d1">
                <div class="card-icon"><i class="bi bi-person-badge"></i></div>
                <div class="card-title">My Profile</div>
                <div class="card-desc">View your complete personal information.</div>
                <span class="card-badge primary">View</span>
            </a>

            <!-- 2. Edit Profile -->
            <a href="edit_profile.php" class="settings-card animate-fade-in animate-fade-in-d2">
                <div class="card-icon"><i class="bi bi-person-gear"></i></div>
                <div class="card-title">Edit Profile</div>
                <div class="card-desc">Update your personal information and contact details.</div>
                <span class="card-badge warning">Update</span>
            </a>

            <!-- 3. Change Password -->
            <a href="change_password.php" class="settings-card animate-fade-in animate-fade-in-d3">
                <div class="card-icon"><i class="bi bi-key"></i></div>
                <div class="card-title">Change Password</div>
                <div class="card-desc">Secure your account with a new password.</div>
                <span class="card-badge danger">Security</span>
            </a>

            <!-- 4. My Documents -->
            <a href="documents.php" class="settings-card animate-fade-in animate-fade-in-d4">
                <div class="card-icon"><i class="bi bi-folder"></i></div>
                <div class="card-title">My Documents</div>
                <div class="card-desc">Upload and manage your required documents.</div>
                <span class="card-badge <?= $uploaded_count >= $total_required_docs ? 'success' : 'warning' ?>">
                    <?= $uploaded_count ?>/<?= $total_required_docs ?> Uploaded
                </span>
            </a>
        </div>

        <!-- ========================================== -->
        <!-- ACCOUNT INFORMATION - LIGHT CARD -->
        <!-- ========================================== -->
        <div class="account-info-card mt-4 animate-fade-in">
            <div class="info-header">
                <div class="header-icon">
                    <i class="bi bi-person-vcard"></i>
                </div>
                <div class="header-title">Account Information</div>
                <span class="header-badge">Applicant</span>
            </div>
            <div class="info-grid">
                <div class="info-item">
                    <div class="info-label">Applicant ID</div>
                    <div class="info-value"><?= htmlspecialchars($_SESSION['unique_id'] ?? 'N/A') ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Full Name</div>
                    <div class="info-value"><?= htmlspecialchars($app['full_name'] ?? 'N/A') ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Email</div>
                    <div class="info-value"><?= htmlspecialchars($app['email'] ?? 'N/A') ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Status</div>
                    <div class="info-value"><?= htmlspecialchars($app['current_status'] ?? 'N/A') ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Source</div>
                    <div class="info-value"><?= htmlspecialchars($app['applicant_source'] ?? 'N/A') ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Joined</div>
                    <div class="info-value"><?= isset($app['created_at']) ? date('M d, Y', strtotime($app['created_at'])) : 'N/A' ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Documents</div>
                    <div class="info-value"><?= $uploaded_count ?>/<?= $total_required_docs ?> Uploaded</div>
                </div>
                <div class="info-item">
                    <div class="info-label">Completion</div>
                    <div class="info-value <?= $completion_percentage == 100 ? 'text-success' : 'text-warning' ?>">
                        <?= $completion_percentage ?>%
                    </div>
                </div>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- SUPPORT CARD - LIGHT -->
        <!-- ========================================== -->
        <div class="support-card-upgraded mt-4 animate-fade-in">
            <div class="d-flex align-items-start gap-4 flex-wrap">
                <div>
                    <div class="support-icon-wrapper">
                        <i class="bi bi-headset"></i>
                    </div>
                </div>
                <div class="flex-1" style="flex:1; min-width:200px;">
                    <h5 class="support-title">
                        <i class="bi bi-question-circle-fill text-danger me-2" style="font-size:1rem;"></i>Need Help?
                    </h5>
                    <p class="support-desc">
                        If you need assistance with your application or documents, please contact HR.
                    </p>

                    <div class="support-divider"></div>

                    <div class="d-flex flex-wrap gap-3">
                        <!-- Email -->
                        <div class="support-contact-item">
                            <div class="contact-icon">
                                <i class="bi bi-envelope-fill"></i>
                            </div>
                            <div>
                                <div class="contact-label">Email</div>
                                <a href="mailto:<?= htmlspecialchars($settings_data['company_email'] ?? 'info@osmi.ph') ?>" class="contact-value">
                                    <?= htmlspecialchars($settings_data['company_email'] ?? 'info@osmi.ph') ?>
                                </a>
                            </div>
                        </div>

                        <!-- Phone -->
                        <div class="support-contact-item">
                            <div class="contact-icon">
                                <i class="bi bi-telephone-fill"></i>
                            </div>
                            <div>
                                <div class="contact-label">Phone</div>
                                <a href="tel:<?= htmlspecialchars($settings_data['company_contact'] ?? '+63284044565') ?>" class="contact-value">
                                    <?= htmlspecialchars($settings_data['company_contact'] ?? '(+632) 8404-4565') ?>
                                </a>
                            </div>
                        </div>

                        <!-- Hours -->
                        <div class="support-contact-item">
                            <div class="contact-icon">
                                <i class="bi bi-clock-history"></i>
                            </div>
                            <div>
                                <div class="contact-label">Support Hours</div>
                                <span class="contact-value" style="font-weight:500; font-size:0.85rem;">
                                    <i class="bi bi-clock me-1" style="font-size:0.7rem; color:#22c55e;"></i>
                                    Mon-Fri, 8AM - 5PM
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="support-footer">
                        <i class="bi bi-shield-check"></i>
                        Your inquiries are handled with confidentiality and care.
                    </div>
                </div>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- FOOTER -->
        <!-- ========================================== -->
        <div class="text-center text-muted small mt-4 pt-3 border-top" style="color: var(--osmi-gray-500) !important; border-color: var(--osmi-gray-200) !important;">
            <i class="bi bi-clock me-1"></i> Settings loaded: <?= date('Y-m-d H:i:s') ?>
            <span class="mx-2">|</span>
            <i class="bi bi-person-check me-1"></i> <?= htmlspecialchars($app['full_name'] ?? 'User') ?>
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
        // KEYBOARD SHORTCUTS
        // ==========================================
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                const sidebar = document.getElementById('appSidebar');
                if (window.innerWidth <= 992 && sidebar && sidebar.classList.contains('open')) {
                    closeSidebar();
                }
            }
        });
    </script>
</body>
</html>