<?php
// ==========================================
// APPLICANT STATUS PAGE - LIGHT THEME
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
$app_query = $conn->prepare("SELECT * FROM applicants WHERE id = ?");
$app_query->bind_param('i', $applicant_id);
$app_query->execute();
$applicant = $app_query->get_result()->fetch_assoc();

if (!$applicant) {
    session_destroy();
    header('Location: ../login.php');
    exit();
}

// ==========================================
// FETCH STATUS HISTORY
// ==========================================
$history_query = $conn->prepare("
    SELECT h.*, u.full_name as updated_by_name 
    FROM status_history h 
    LEFT JOIN users u ON h.updated_by = u.id 
    WHERE h.applicant_id = ? 
    ORDER BY h.created_at DESC
");
$history_query->bind_param('i', $applicant_id);
$history_query->execute();
$history_result = $history_query->get_result();

// ==========================================
// FETCH DOCUMENT PROGRESS
// ==========================================
$doc_query = $conn->prepare("
    SELECT 
        COUNT(DISTINCT doc_type) as total_uploaded,
        COUNT(CASE WHEN status = 'Verified' THEN 1 END) as verified_count
    FROM applicant_documents 
    WHERE applicant_id = ?
");
$doc_query->bind_param('i', $applicant_id);
$doc_query->execute();
$doc_stats = $doc_query->get_result()->fetch_assoc();

$total_required = 20;
$uploaded = $doc_stats['total_uploaded'] ?? 0;
$verified = $doc_stats['verified_count'] ?? 0;
$completion = $total_required > 0 ? round(($uploaded / $total_required) * 100) : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Application Status - OSMI Applicant Portal</title>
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
           STATUS BADGE LARGE
           ========================================================== */
        .status-badge-lg {
            font-size: 2rem;
            font-weight: 800;
            padding: 12px 36px;
            border-radius: 30px;
            display: inline-block;
        }

        @media (max-width: 768px) {
            .status-badge-lg {
                font-size: 1.3rem;
                padding: 8px 20px;
            }
        }
        @media (max-width: 480px) {
            .status-badge-lg {
                font-size: 1rem;
                padding: 6px 14px;
            }
        }

        /* ==========================================================
           PROGRESS BAR - FIXED
           ========================================================== */
        .progress-modern {
            height: 20px;
            border-radius: 30px;
            background: var(--osmi-gray-200);
            overflow: hidden;
            position: relative;
        }
        .progress-modern .progress-bar {
            border-radius: 30px;
            transition: width 0.6s ease;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            font-size: 0.7rem;
            font-weight: 700;
        }

        /* ==========================================================
           TIMELINE - LIGHT
           ========================================================== */
        .timeline {
            position: relative;
            padding-left: 32px;
        }
        .timeline::before {
            content: '';
            position: absolute;
            left: 10px;
            top: 0;
            bottom: 0;
            width: 2px;
            background: var(--osmi-gray-200);
        }
        .timeline-item {
            position: relative;
            padding: 12px 14px 12px 0;
            margin-bottom: 2px;
            border-radius: var(--radius-md);
            transition: background 0.2s ease;
        }
        .timeline-item:hover {
            background: var(--osmi-gray-50);
        }
        .timeline-item .dot {
            position: absolute;
            left: -28px;
            top: 16px;
            width: 14px;
            height: 14px;
            border-radius: 50%;
            border: 2px solid var(--osmi-blue);
            background: #ffffff;
            z-index: 1;
        }
        .timeline-item .dot.success {
            background: #059669;
            border-color: #059669;
        }
        .timeline-item .dot.danger {
            background: var(--osmi-red);
            border-color: var(--osmi-red);
        }
        .timeline-item .dot.warning {
            background: #f59e0b;
            border-color: #f59e0b;
        }
        .timeline-item .dot.info {
            background: #3b82f6;
            border-color: #3b82f6;
        }
        .timeline-item .content {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: flex-start;
            gap: 8px 16px;
        }
        .timeline-item .content .left {
            flex: 1 1 60%;
        }
        .timeline-item .content .left .notes {
            font-size: 0.8rem;
            color: var(--osmi-gray-600);
            margin-top: 2px;
        }
        .timeline-item .content .right {
            flex: 0 0 auto;
            text-align: right;
            font-size: 0.7rem;
            color: var(--osmi-gray-400);
            white-space: nowrap;
        }
        .timeline-item .content .right .user {
            color: var(--osmi-blue);
            font-weight: 600;
        }
        @media (max-width: 768px) {
            .timeline-item .content {
                flex-direction: column;
                align-items: stretch;
            }
            .timeline-item .content .right {
                text-align: left;
                white-space: normal;
            }
        }

        /* ==========================================================
           STAT MINI BOXES
           ========================================================== */
        .stat-box {
            background: var(--osmi-gray-50);
            padding: 12px 16px;
            border-radius: var(--radius-md);
            border: 1px solid var(--osmi-gray-200);
            text-align: center;
            height: 100%;
            transition: all 0.3s ease;
        }
        .stat-box:hover {
            background: var(--osmi-gray-100);
            transform: translateY(-2px);
            box-shadow: var(--shadow-sm);
        }
        .stat-box .stat-label {
            font-size: 0.65rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: var(--osmi-gray-500);
            font-weight: 600;
        }
        .stat-box .stat-number {
            font-size: 1.5rem;
            font-weight: 800;
            color: var(--osmi-blue);
            line-height: 1.2;
        }
        @media (max-width: 768px) {
            .stat-box .stat-number {
                font-size: 1.2rem;
            }
        }
        @media (max-width: 480px) {
            .stat-box .stat-number {
                font-size: 1rem;
            }
            .stat-box {
                padding: 8px 10px;
            }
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

        .btn-primary {
            background: var(--osmi-blue);
            border: none;
            color: #fff;
        }
        .btn-primary:hover {
            background: var(--osmi-blue-light);
            box-shadow: 0 5px 15px rgba(10, 43, 94, 0.2);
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

        .btn-warning {
            background: #f59e0b;
            border: none;
            color: #1f2937;
        }
        .btn-warning:hover {
            background: #d97706;
            box-shadow: 0 5px 15px rgba(245, 158, 11, 0.25);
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
        }

        @media (max-width: 768px) {
            .main-content {
                padding: 10px;
            }
            .page-header .subtitle {
                font-size: 0.7rem;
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
            .timeline-item {
                padding: 8px 0;
            }
            .timeline-item .content .left .notes {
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
            <h5 class="mb-0 fw-bold text-osmi-gray-800" style="font-size:0.9rem;">Application Status</h5>
            <a href="index.php" class="btn-back"><i class="bi bi-arrow-left"></i> Back</a>
        </div>

        <!-- ========================================== -->
        <!-- PAGE HEADER -->
        <!-- ========================================== -->
        <div class="page-header animate-fade-in">
            <div>
                <h2><i class="bi bi-arrow-right-circle me-2"></i>Application Status</h2>
                <p class="subtitle">Track your application progress and status history.</p>
            </div>
            <div class="header-actions">
                <span class="header-badge">
                    <i class="bi bi-file-earmark"></i>
                    <span class="badge-count"><?= $uploaded ?>/<?= $total_required ?></span>
                    <span>Documents</span>
                </span>
                <span class="header-badge">
                    <i class="bi bi-percent" style="color: <?= $completion == 100 ? '#059669' : ($completion >= 60 ? '#d97706' : '#dc2626') ?>;"></i>
                    <span class="badge-count" style="color: <?= $completion == 100 ? '#059669' : ($completion >= 60 ? '#d97706' : '#dc2626') ?>;"><?= $completion ?>%</span>
                </span>
                <a href="index.php" class="btn-back d-none d-sm-inline-flex">
                    <i class="bi bi-arrow-left"></i> Back
                </a>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- CURRENT STATUS CARD -->
        <!-- ========================================== -->
        <div class="card-light shadow-sm animate-fade-in animate-fade-in-d1 mb-4">
            <div class="card-header-light">
                <div>
                    <i class="bi bi-check2-circle header-icon"></i> Current Application Status
                </div>
                <span class="badge-light">Last Updated: <?= date('M d, Y', strtotime($applicant['last_updated'] ?? $applicant['created_at'])) ?></span>
            </div>
            <div class="card-body-light text-center py-4">
                <?php 
                $status_color = 'primary';
                if ($applicant['current_status'] == 'Deployed') $status_color = 'success';
                elseif ($applicant['current_status'] == 'Failed' || $applicant['current_status'] == 'Unselected' || $applicant['current_status'] == 'Unfit') $status_color = 'danger';
                elseif ($applicant['current_status'] == 'Manpower Pooling') $status_color = 'secondary';
                elseif ($applicant['current_status'] == 'Ready for Deployment') $status_color = 'info';
                ?>
                <span class="status-badge-lg bg-<?= $status_color ?> text-white">
                    <?= htmlspecialchars($applicant['current_status']) ?>
                </span>

                <div class="mt-4">
                    <div class="row justify-content-center g-3">
                        <div class="col-md-3 col-6">
                            <div class="stat-box">
                                <div class="stat-label">Total Required</div>
                                <div class="stat-number"><?= $total_required ?></div>
                            </div>
                        </div>
                        <div class="col-md-3 col-6">
                            <div class="stat-box">
                                <div class="stat-label">Uploaded</div>
                                <div class="stat-number" style="color: var(--osmi-blue);"><?= $uploaded ?></div>
                            </div>
                        </div>
                        <div class="col-md-3 col-6">
                            <div class="stat-box">
                                <div class="stat-label">Verified</div>
                                <div class="stat-number" style="color: #059669;"><?= $verified ?></div>
                            </div>
                        </div>
                        <div class="col-md-3 col-6">
                            <div class="stat-box">
                                <div class="stat-label">Progress</div>
                                <div class="stat-number" style="color: <?= $completion == 100 ? '#059669' : ($completion >= 60 ? '#d97706' : '#dc2626') ?>;">
                                    <?= $completion ?>%
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="mt-3">
                    <div class="progress-modern">
                        <div class="progress-bar <?= $completion == 100 ? 'bg-success' : ($completion >= 60 ? 'bg-warning' : 'bg-danger') ?>"
                             role="progressbar"
                             style="width: <?= max(1, $completion) ?>%;"
                             aria-valuenow="<?= $completion ?>"
                             aria-valuemin="0"
                             aria-valuemax="100">
                            <span class="fw-bold text-white" style="font-size:0.7rem;"><?= $completion ?>%</span>
                        </div>
                    </div>
                </div>

                <p class="text-muted mt-3 mb-0 small" style="color: var(--osmi-gray-500) !important;">
                    <i class="bi bi-info-circle me-1"></i>
                    <?php if ($applicant['current_status'] == 'Applied'): ?>
                        Your application is being reviewed by HR. Please wait for further updates.
                    <?php elseif ($applicant['current_status'] == 'Deployed'): ?>
                        🎉 Congratulations! You have been successfully deployed.
                    <?php elseif ($applicant['current_status'] == 'Ready for Deployment'): ?>
                        ✅ You are ready for deployment! HR will contact you soon.
                    <?php elseif ($applicant['current_status'] == 'Manpower Pooling'): ?>
                        You are in the Manpower Pooling. We will contact you when a suitable position opens.
                    <?php elseif ($applicant['current_status'] == 'Failed'): ?>
                        Your application was not successful. You have been placed in the Manpower Pooling for future opportunities.
                    <?php elseif ($applicant['current_status'] == 'Unselected' || $applicant['current_status'] == 'Unfit'): ?>
                        Your application was not selected. Please contact HR for more information.
                    <?php elseif ($applicant['current_status'] == 'Backout'): ?>
                        Your application has been withdrawn or cancelled. Please contact HR for more information.
                    <?php else: ?>
                        Your application is in progress. Please check back regularly for updates.
                    <?php endif; ?>
                </p>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- STATUS TIMELINE -->
        <!-- ========================================== -->
        <div class="card-light shadow-sm animate-fade-in animate-fade-in-d2">
            <div class="card-header-light">
                <div>
                    <i class="bi bi-clock-history header-icon"></i> Application Timeline
                </div>
                <span class="badge-light">
                    <i class="bi bi-list-ul me-1"></i> <?= $history_result->num_rows ?> Events
                </span>
            </div>
            <div class="card-body-light" style="max-height: 400px; overflow-y: auto;">
                <?php if ($history_result->num_rows > 0): ?>
                    <div class="timeline">
                        <?php while($h = $history_result->fetch_assoc()): 
                            $dot_class = '';
                            $status_lower = strtolower($h['status']);
                            if ($status_lower === 'deployed' || $status_lower === 'ready for deployment') {
                                $dot_class = 'success';
                            } elseif ($status_lower === 'failed' || $status_lower === 'unselected' || $status_lower === 'unfit' || $status_lower === 'backout') {
                                $dot_class = 'danger';
                            } elseif ($status_lower === 'manpower pooling') {
                                $dot_class = 'warning';
                            } else {
                                $dot_class = 'info';
                            }
                        ?>
                            <div class="timeline-item">
                                <span class="dot <?= $dot_class ?>"></span>
                                <div class="content">
                                    <div class="left">
                                        <span class="badge bg-<?= $dot_class ?> text-white">
                                            <?= htmlspecialchars($h['status']) ?>
                                        </span>
                                        <?php if (!empty($h['notes'])): ?>
                                            <div class="notes">
                                                <i class="bi bi-chat-quote me-1"></i><?= htmlspecialchars($h['notes']) ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="right">
                                        <div><i class="bi bi-clock me-1"></i><?= date('M d, Y h:i A', strtotime($h['created_at'])) ?></div>
                                        <div class="user"><i class="bi bi-person-circle me-1"></i><?= $h['updated_by_name'] ?? 'System' ?></div>
                                    </div>
                                </div>
                            </div>
                        <?php endwhile; ?>
                    </div>
                <?php else: ?>
                    <div class="text-center py-5" style="color: var(--osmi-gray-500);">
                        <i class="bi bi-inbox fs-1 d-block mb-2" style="color: var(--osmi-gray-300);"></i>
                        <h5 class="fw-bold text-osmi-gray-700">No status updates yet</h5>
                        <p class="text-muted" style="color: var(--osmi-gray-500);">Your application status history will appear here.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- QUICK ACTIONS -->
        <!-- ========================================== -->
        <div class="card-light shadow-sm mt-4 animate-fade-in animate-fade-in-d2">
            <div class="card-header-light">
                <div>
                    <i class="bi bi-lightning-fill header-icon"></i> Quick Actions
                </div>
            </div>
            <div class="card-body-light">
                <div class="d-flex flex-wrap gap-2">
                    <a href="documents.php" class="btn btn-danger">
                        <i class="bi bi-upload"></i> Upload Documents
                    </a>
                    <a href="edit_profile.php" class="btn btn-primary">
                        <i class="bi bi-person-gear"></i> Edit Profile
                    </a>
                    <a href="change_password.php" class="btn btn-warning">
                        <i class="bi bi-key"></i> Change Password
                    </a>
                </div>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- FOOTER -->
        <!-- ========================================== -->
        <div class="text-center text-muted small mt-4 pt-3 border-top" style="color: var(--osmi-gray-500) !important; border-color: var(--osmi-gray-200) !important;">
            <i class="bi bi-clock me-1"></i> Page loaded: <?= date('Y-m-d H:i:s') ?>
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