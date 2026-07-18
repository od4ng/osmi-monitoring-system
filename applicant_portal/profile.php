<?php
// ==========================================
// MY PROFILE - APPLICANT PORTAL (LIGHT THEME)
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

// ==========================================
// FETCH APPLICANT DATA
// ==========================================
$query = $conn->prepare("SELECT * FROM applicants WHERE id = ?");
$query->bind_param('i', $applicant_id);
$query->execute();
$applicant = $query->get_result()->fetch_assoc();

if (!$applicant) {
    session_destroy();
    header('Location: ../login.php');
    exit();
}

// ==========================================
// GET UNREAD NOTIFICATION COUNT
// ==========================================
$unread_count = getUnreadNotificationCount($applicant_id, 'applicant');

// ==========================================
// GET DOCUMENT STATS
// ==========================================
$doc_query = $conn->prepare("
    SELECT 
        COUNT(DISTINCT doc_type) as total_uploaded,
        COUNT(CASE WHEN status = 'Verified' THEN 1 END) as verified_count,
        COUNT(CASE WHEN status = 'Rejected' THEN 1 END) as rejected_count
    FROM applicant_documents 
    WHERE applicant_id = ?
");
$doc_query->bind_param('i', $applicant_id);
$doc_query->execute();
$doc_stats = $doc_query->get_result()->fetch_assoc();

$uploaded = $doc_stats['total_uploaded'] ?? 0;
$verified = $doc_stats['verified_count'] ?? 0;
$rejected = $doc_stats['rejected_count'] ?? 0;
$total_required = 21;
$completion = $total_required > 0 ? round(($uploaded / $total_required) * 100) : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - OSMI Applicant Portal</title>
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
            margin-bottom: 20px;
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
           PROFILE IMAGE
           ========================================================== */
        .profile-img {
            width: 150px;
            height: 150px;
            object-fit: cover;
            border-radius: 50%;
            border: 4px solid var(--osmi-red);
            box-shadow: 0 4px 16px rgba(201, 34, 44, 0.12);
            transition: transform 0.3s ease;
        }
        .profile-img:hover {
            transform: scale(1.03);
        }

        .profile-placeholder {
            width: 150px;
            height: 150px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--osmi-blue), var(--osmi-blue-light));
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 4rem;
            color: #fff;
            border: 4px solid var(--osmi-red);
            margin: 0 auto;
            box-shadow: 0 4px 16px rgba(201, 34, 44, 0.12);
            transition: transform 0.3s ease;
        }
        .profile-placeholder:hover {
            transform: scale(1.03);
        }

        @media (max-width: 768px) {
            .profile-img, .profile-placeholder {
                width: 100px;
                height: 100px;
                font-size: 2.5rem;
            }
        }
        @media (max-width: 480px) {
            .profile-img, .profile-placeholder {
                width: 80px;
                height: 80px;
                font-size: 2rem;
            }
        }

        /* ==========================================================
           INFO GRID
           ========================================================== */
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            gap: 12px 20px;
        }
        .info-item {
            display: flex;
            flex-direction: column;
            padding: 8px 0;
            border-bottom: 1px solid var(--osmi-gray-100);
        }
        .info-item:last-child {
            border-bottom: none;
        }
        .info-item .info-label {
            font-size: 0.7rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: var(--osmi-gray-500);
            font-weight: 600;
        }
        .info-item .info-value {
            font-size: 0.9rem;
            font-weight: 600;
            color: var(--osmi-gray-800);
            margin-top: 2px;
        }
        .info-item .info-value i {
            color: var(--osmi-red);
            margin-right: 4px;
        }

        /* ==========================================================
           STAT CARDS - LIGHT
           ========================================================== */
        .stat-card-mini {
            background: var(--osmi-gray-50);
            padding: 12px 16px;
            border-radius: var(--radius-md);
            border: 1px solid var(--osmi-gray-200);
            text-align: center;
            transition: all 0.3s ease;
            height: 100%;
        }
        .stat-card-mini:hover {
            background: var(--osmi-gray-100);
            transform: translateY(-2px);
            box-shadow: var(--shadow-sm);
        }
        .stat-card-mini .stat-number {
            font-size: 1.5rem;
            font-weight: 800;
            color: var(--osmi-blue);
            line-height: 1.2;
        }
        .stat-card-mini .stat-label {
            font-size: 0.65rem;
            color: var(--osmi-gray-500);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-weight: 600;
        }
        .stat-card-mini .stat-icon {
            font-size: 1.2rem;
            color: var(--osmi-red);
            margin-bottom: 2px;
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
            box-shadow: 0 5px 15px rgba(201, 34, 44, 0.25);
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
            .info-grid {
                grid-template-columns: 1fr 1fr;
            }
        }

        @media (max-width: 768px) {
            .main-content {
                padding: 10px;
            }
            .page-header .subtitle {
                font-size: 0.7rem;
            }
            .stat-card-mini .stat-number {
                font-size: 1.2rem;
            }
            .btn {
                font-size: 0.75rem;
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
            .card-body-light {
                padding: 8px 10px;
            }
            .info-grid {
                grid-template-columns: 1fr;
            }
            .stat-card-mini {
                padding: 8px 10px;
            }
            .stat-card-mini .stat-number {
                font-size: 1rem;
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
            <h5 class="mb-0 fw-bold text-osmi-gray-800" style="font-size:0.9rem;">My Profile</h5>
            <a href="index.php" class="btn-back"><i class="bi bi-arrow-left"></i> Back</a>
        </div>

        <!-- ========================================== -->
        <!-- PAGE HEADER -->
        <!-- ========================================== -->
        <div class="page-header animate-fade-in">
            <div>
                <h2><i class="bi bi-person-badge me-2"></i>My Profile</h2>
                <p class="subtitle">View your personal information and application details.</p>
            </div>
            <div class="header-actions">
                <span class="header-badge">
                    <i class="bi bi-person"></i>
                    <span class="badge-count"><?= htmlspecialchars($applicant['unique_id']) ?></span>
                </span>
                <a href="edit_profile.php" class="btn btn-danger btn-sm">
                    <i class="bi bi-pencil"></i> Edit Profile
                </a>
                <a href="index.php" class="btn-back d-none d-sm-inline-flex">
                    <i class="bi bi-arrow-left"></i> Back
                </a>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- PROFILE CARD -->
        <!-- ========================================== -->
        <div class="card-light shadow-sm animate-fade-in animate-fade-in-d1 mb-4">
            <div class="card-body-light">
                <div class="row g-4">
                    <div class="col-md-3 text-center">
                        <?php 
                        $profile_img_path = $_SERVER['DOCUMENT_ROOT'] . '/osmi_system/assets/uploads/profile/' . $applicant['profile_picture'];
                        if (!empty($applicant['profile_picture']) && file_exists($profile_img_path)): 
                        ?>
                            <img src="/osmi_system/assets/uploads/profile/<?= htmlspecialchars($applicant['profile_picture']) ?>?v=<?= time() ?>" 
                                 alt="Profile Picture" 
                                 class="profile-img">
                        <?php else: ?>
                            <div class="profile-placeholder">
                                <i class="bi bi-person"></i>
                            </div>
                        <?php endif; ?>
                        <h5 class="mt-3 mb-0 fw-bold text-osmi-gray-800"><?= htmlspecialchars($applicant['full_name']) ?></h5>
                        <p class="text-muted small"><?= htmlspecialchars($applicant['unique_id']) ?></p>
                        <div class="mt-2">
                            <?php 
                            $status_color = 'primary';
                            if ($applicant['current_status'] == 'Deployed') $status_color = 'success';
                            elseif ($applicant['current_status'] == 'Failed' || $applicant['current_status'] == 'Unselected' || $applicant['current_status'] == 'Unfit') $status_color = 'danger';
                            elseif ($applicant['current_status'] == 'Manpower Pooling') $status_color = 'secondary';
                            ?>
                            <span class="badge bg-<?= $status_color ?> px-3 py-2">
                                <?= htmlspecialchars($applicant['current_status']) ?>
                            </span>
                        </div>
                    </div>
                    <div class="col-md-9">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="info-item">
                                    <span class="info-label"><i class="bi bi-envelope"></i> Email Address</span>
                                    <span class="info-value"><?= htmlspecialchars($applicant['email']) ?></span>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="info-item">
                                    <span class="info-label"><i class="bi bi-telephone"></i> Contact Number</span>
                                    <span class="info-value"><?= htmlspecialchars($applicant['contact_number'] ?: 'N/A') ?></span>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="info-item">
                                    <span class="info-label"><i class="bi bi-passport"></i> Passport Number</span>
                                    <span class="info-value"><?= htmlspecialchars($applicant['passport_number'] ?: 'N/A') ?></span>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="info-item">
                                    <span class="info-label"><i class="bi bi-calendar-event"></i> Passport Expiry</span>
                                    <span class="info-value"><?= $applicant['passport_expiry'] ? date('M d, Y', strtotime($applicant['passport_expiry'])) : 'N/A' ?></span>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="info-item">
                                    <span class="info-label"><i class="bi bi-calendar"></i> Date of Birth</span>
                                    <span class="info-value"><?= $applicant['dob'] ? date('M d, Y', strtotime($applicant['dob'])) : 'N/A' ?></span>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="info-item">
                                    <span class="info-label"><i class="bi bi-person"></i> Age</span>
                                    <span class="info-value"><?= $applicant['age'] ?? 'N/A' ?></span>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="info-item">
                                    <span class="info-label"><i class="bi bi-gender-ambiguous"></i> Gender</span>
                                    <span class="info-value"><?= htmlspecialchars($applicant['gender'] ?? 'N/A') ?></span>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="info-item">
                                    <span class="info-label"><i class="bi bi-heart"></i> Civil Status</span>
                                    <span class="info-value"><?= htmlspecialchars($applicant['civil_status'] ?? 'N/A') ?></span>
                                </div>
                            </div>
                            <div class="col-md-12">
                                <div class="info-item">
                                    <span class="info-label"><i class="bi bi-person"></i> Father's Name</span>
                                    <span class="info-value"><?= htmlspecialchars($applicant['father_name'] ?: 'N/A') ?></span>
                                </div>
                            </div>
                            <div class="col-md-12">
                                <div class="info-item">
                                    <span class="info-label"><i class="bi bi-geo-alt"></i> Permanent Address</span>
                                    <span class="info-value"><?= htmlspecialchars($applicant['permanent_address'] ?: 'N/A') ?></span>
                                </div>
                            </div>
                            <div class="col-md-12">
                                <div class="info-item">
                                    <span class="info-label"><i class="bi bi-house-door"></i> Current Address</span>
                                    <span class="info-value"><?= htmlspecialchars($applicant['current_address'] ?: 'N/A') ?></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- STATS CARDS -->
        <!-- ========================================== -->
        <div class="row g-3 mb-4 animate-fade-in animate-fade-in-d1">
            <div class="col-md-3 col-6">
                <div class="stat-card-mini">
                    <div class="stat-icon"><i class="bi bi-file-earmark-text"></i></div>
                    <div class="stat-number"><?= $uploaded ?></div>
                    <div class="stat-label">Documents Uploaded</div>
                </div>
            </div>
            <div class="col-md-3 col-6">
                <div class="stat-card-mini">
                    <div class="stat-icon"><i class="bi bi-check-circle text-success"></i></div>
                    <div class="stat-number"><?= $verified ?></div>
                    <div class="stat-label">Verified</div>
                </div>
            </div>
            <div class="col-md-3 col-6">
                <div class="stat-card-mini">
                    <div class="stat-icon"><i class="bi bi-x-circle text-danger"></i></div>
                    <div class="stat-number"><?= $rejected ?></div>
                    <div class="stat-label">Rejected</div>
                </div>
            </div>
            <div class="col-md-3 col-6">
                <div class="stat-card-mini">
                    <div class="stat-icon"><i class="bi bi-percent"></i></div>
                    <div class="stat-number"><?= $completion ?>%</div>
                    <div class="stat-label">Completion</div>
                </div>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- QUICK ACTIONS -->
        <!-- ========================================== -->
        <div class="card-light shadow-sm animate-fade-in animate-fade-in-d2">
            <div class="card-header-light">
                <div>
                    <i class="bi bi-lightning-fill header-icon"></i> Quick Actions
                </div>
            </div>
            <div class="card-body-light">
                <div class="d-flex flex-wrap gap-2">
                    <a href="edit_profile.php" class="btn btn-danger">
                        <i class="bi bi-pencil"></i> Edit Profile
                    </a>
                    <a href="documents.php" class="btn btn-primary">
                        <i class="bi bi-upload"></i> Upload Documents
                    </a>
                    <a href="change_password.php" class="btn btn-primary">
                        <i class="bi bi-key"></i> Change Password
                    </a>
                    <a href="status.php" class="btn btn-primary">
                        <i class="bi bi-arrow-right-circle"></i> View Status
                    </a>
                </div>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- FOOTER -->
        <!-- ========================================== -->
        <div class="text-center text-muted small mt-4 pt-3 border-top" style="color: var(--osmi-gray-500) !important; border-color: var(--osmi-gray-200) !important;">
            <i class="bi bi-clock me-1"></i> Profile loaded: <?= date('Y-m-d H:i:s') ?>
            <span class="mx-2">|</span>
            <i class="bi bi-person-check me-1"></i> <?= htmlspecialchars($applicant['full_name']) ?>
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