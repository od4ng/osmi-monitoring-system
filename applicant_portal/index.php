<?php
// ==========================================
// APPLICANT PORTAL - DASHBOARD (LIGHT THEME)
// ==========================================

if (session_status() === PHP_SESSION_NONE) session_start();

require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';
require_once '../includes/notification_functions.php';

if (isMaintenanceMode() && !isAdminUser()) {
    showMaintenancePage();
    exit();
}

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'applicant') {
    header('Location: ../login.php');
    exit();
}

$conn = getConnection();
$applicant_id = $_SESSION['user_id'];

$app_query = $conn->prepare("SELECT * FROM applicants WHERE id = ?");
$app_query->bind_param('i', $applicant_id);
$app_query->execute();
$applicant = $app_query->get_result()->fetch_assoc();
$app_query->close();

if (!$applicant) {
    session_destroy();
    header('Location: ../login.php');
    exit();
}

// ==========================================
// DOCUMENT COMPLETION - 20 DOCUMENTS
// ==========================================
$required_docs = [
    'CV' => 'CV / Resume',
    'PSA' => 'PSA',
    'NBI' => 'NBI Clearance',
    'COE' => 'Certificate of Employment',
    'Training' => 'Training Certificates',
    'Diploma' => 'Diploma & TOR',
    'EREG' => 'E-Registration',
    'PEOS' => 'PEOS',
    'Passport_Photo' => 'Passport Photo',
    'Contract' => 'Signed Contract',
    'DMW_Contract' => 'DMW Employment Contract',
    'Medical' => 'Medical Certificate',
    'OEC' => 'OEC',
    'SSS' => 'SSS',
    'PAGIBIG' => 'PAG-IBIG',
    'PHILHEALTH' => 'PhilHealth',
    'PDOS' => 'PDOS Certificate',
    'AMWA_Insurance' => 'AMWA Insurance',
    'VISA' => 'VISA',
    'PTA' => 'PTA / Ticket'
];

$total_required = count($required_docs);

$doc_query = $conn->prepare("SELECT doc_type, status FROM applicant_documents WHERE applicant_id = ?");
$doc_query->bind_param('i', $applicant_id);
$doc_query->execute();
$doc_result = $doc_query->get_result();
$uploaded_docs = [];
$verified_count = 0;
while ($row = $doc_result->fetch_assoc()) {
    $uploaded_docs[$row['doc_type']] = $row['status'];
    if ($row['status'] === 'Verified') {
        $verified_count++;
    }
}
$doc_query->close();

$uploaded_count = 0;
foreach ($required_docs as $doc_key => $doc_label) {
    if (isset($uploaded_docs[$doc_key])) {
        $uploaded_count++;
    }
}

$completion = $total_required > 0 ? round(($uploaded_count / $total_required) * 100) : 0;

// ==========================================
// STATUS HISTORY
// ==========================================
$history_query = $conn->prepare("
    SELECT h.*, u.full_name as updated_by_name 
    FROM status_history h 
    LEFT JOIN users u ON h.updated_by = u.id 
    WHERE h.applicant_id = ? 
    ORDER BY h.created_at DESC
    LIMIT 10
");
$history_query->bind_param('i', $applicant_id);
$history_query->execute();
$history_result = $history_query->get_result();
$history_count = $history_result->num_rows;
$history_query->close();

$status = $applicant['current_status'];

$profile_img_path = '';
if (!empty($applicant['profile_picture'])) {
    $full_path = $_SERVER['DOCUMENT_ROOT'] . '/osmi_system/assets/uploads/profile/' . $applicant['profile_picture'];
    if (file_exists($full_path)) {
        $profile_img_path = '/osmi_system/assets/uploads/profile/' . $applicant['profile_picture'];
    }
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - OSMI Applicant Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css">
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
            padding: 24px 32px 40px;
            min-height: calc(100vh - 64px);
            transition: margin-left 0.35s cubic-bezier(0.16, 1, 0.3, 1);
        }

        @media (max-width: 992px) {
            .main-content {
                margin-left: 0;
                padding: 16px;
            }
        }
        @media (max-width: 576px) {
            .main-content {
                padding: 12px;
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
            background: #ffffff;
            padding: 20px 28px;
            border-radius: var(--radius-lg);
            box-shadow: var(--shadow-sm);
            margin-bottom: 24px;
            border: 1px solid var(--osmi-gray-200);
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
        }
        .page-header .profile-img {
            width: 80px;
            height: 80px;
            object-fit: cover;
            border-radius: 50%;
            border: 3px solid var(--osmi-red);
        }
        .page-header .profile-placeholder {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--osmi-blue), var(--osmi-blue-light));
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            color: #fff;
            border: 3px solid var(--osmi-red);
        }
        .page-header .status-badge-lg {
            font-size: 1rem;
            padding: 8px 24px;
            border-radius: 30px;
            display: inline-block;
            font-weight: 700;
        }
        .page-header .subtitle {
            color: var(--osmi-gray-500);
            font-size: 0.85rem;
            margin: 0;
        }
        .page-header h4 {
            color: var(--osmi-gray-800);
        }

        /* ==========================================================
           STATUS BADGES (light)
           ========================================================== */
        .badge-status {
            font-weight: 600;
            padding: 6px 20px;
            border-radius: 30px;
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            display: inline-block;
        }
        .badge-applied { background: #dbeafe; color: #1e40af; }
        .badge-screening { background: #fef3c7; color: #92400e; }
        .badge-processing { background: #e0e7ff; color: #3730a3; }
        .badge-ready { background: #d1fae5; color: #065f46; }
        .badge-deployed { background: #065f46; color: #fff; }
        .badge-failed { background: #fee2e2; color: #991b1b; }
        .badge-pooling { background: #f1f5f9; color: #4b5563; }
        .badge-default { background: #e5e7eb; color: #374151; }
        .badge-selected { background: #dbeafe; color: #1e40af; }
        .badge-unselected { background: #f3f4f6; color: #6b7280; }
        .badge-unfit { background: #fee2e2; color: #991b1b; }
        .badge-backout { background: #fef2f2; color: #7f1d1d; }

        /* ==========================================================
           STAT CARDS - LIGHT
           ========================================================== */
        .stat-card {
            background: #ffffff;
            border-radius: var(--radius-lg);
            padding: 18px 20px;
            border: 1px solid var(--osmi-gray-200);
            text-align: center;
            transition: all .3s;
            height: 100%;
            box-shadow: var(--shadow-sm);
        }
        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-md);
        }
        .stat-card .stat-number {
            font-size: 1.8rem;
            font-weight: 800;
            color: var(--osmi-blue);
        }
        .stat-card .stat-label {
            font-size: 0.7rem;
            text-transform: uppercase;
            color: var(--osmi-gray-500);
            font-weight: 600;
            letter-spacing: 0.5px;
        }
        .stat-card .stat-icon {
            font-size: 1.5rem;
            color: var(--osmi-red);
            margin-bottom: 4px;
        }

        /* ==========================================================
           CARDS - LIGHT
           ========================================================== */
        .card-modern {
            border: none;
            border-radius: var(--radius-lg);
            background: #ffffff;
            box-shadow: var(--shadow-sm);
            overflow: hidden;
            margin-bottom: 20px;
            border: 1px solid var(--osmi-gray-200);
            height: 100%;
        }
        .card-modern:hover {
            box-shadow: var(--shadow-md);
        }

        .card-header-modern {
            padding: 14px 20px;
            border-bottom: 1px solid var(--osmi-gray-100);
            font-weight: 700;
            font-size: 0.85rem;
            color: var(--osmi-blue);
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: var(--osmi-gray-50);
        }
        .card-header-modern i {
            color: var(--osmi-red);
        }

        .card-body-modern {
            padding: 16px 20px;
            max-height: 320px;
            overflow-y: auto;
        }
        .card-body-modern::-webkit-scrollbar {
            width: 4px;
        }
        .card-body-modern::-webkit-scrollbar-track {
            background: var(--osmi-gray-100);
            border-radius: 10px;
        }
        .card-body-modern::-webkit-scrollbar-thumb {
            background: var(--osmi-gray-300);
            border-radius: 10px;
        }

        /* ==========================================================
           DOCUMENT GRID
           ========================================================== */
        .doc-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 6px;
        }
        .doc-item-compact {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 4px 10px;
            border-radius: var(--radius-md);
            font-size: 0.75rem;
            background: var(--osmi-gray-50);
            border: 1px solid var(--osmi-gray-200);
        }
        .doc-item-compact .doc-icon {
            font-size: 0.8rem;
            flex-shrink: 0;
        }
        .doc-item-compact .doc-label {
            flex: 1;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            color: var(--osmi-gray-700);
        }
        .doc-item-compact .doc-status {
            font-size: 0.55rem;
            padding: 1px 8px;
            border-radius: 20px;
            font-weight: 600;
            flex-shrink: 0;
        }
        .doc-status-verified { background: #d1fae5; color: #065f46; }
        .doc-status-uploaded { background: #dbeafe; color: #1e40af; }
        .doc-status-missing { background: var(--osmi-gray-200); color: var(--osmi-gray-500); }

        /* ==========================================================
           TIMELINE - LIGHT
           ========================================================== */
        .timeline-compact {
            position: relative;
            padding-left: 20px;
        }
        .timeline-compact::before {
            content: '';
            position: absolute;
            left: 4px;
            top: 0;
            bottom: 0;
            width: 2px;
            background: var(--osmi-gray-200);
        }
        .timeline-item-compact {
            position: relative;
            padding: 4px 0 4px 12px;
            border-bottom: 1px solid var(--osmi-gray-100);
        }
        .timeline-item-compact:last-child {
            border-bottom: none;
        }
        .timeline-item-compact .dot {
            position: absolute;
            left: -6px;
            top: 8px;
            width: 10px;
            height: 10px;
            border-radius: 50%;
            border: 2px solid var(--osmi-blue);
            background: #ffffff;
        }
        .timeline-item-compact .dot.success { background: #059669; border-color: #059669; }
        .timeline-item-compact .dot.danger { background: var(--osmi-red); border-color: var(--osmi-red); }
        .timeline-item-compact .dot.warning { background: #f59e0b; border-color: #f59e0b; }
        .timeline-item-compact .dot.info { background: #3b82f6; border-color: #3b82f6; }
        .timeline-item-compact .status {
            font-weight: 600;
            font-size: 0.8rem;
            color: var(--osmi-blue);
        }
        .timeline-item-compact .notes {
            font-size: 0.7rem;
            color: var(--osmi-gray-600);
        }
        .timeline-item-compact .meta {
            font-size: 0.6rem;
            color: var(--osmi-gray-400);
        }

        /* ==========================================================
           PROGRESS BAR - FIXED
           ========================================================== */
        .progress-modern {
            height: 20px;
            border-radius: 30px;
            background: var(--osmi-gray-200);
            overflow: hidden;
            margin-bottom: 12px;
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
           BUTTONS - LIGHT
           ========================================================== */
        .btn {
            border-radius: var(--radius-md);
            font-weight: 600;
            transition: all .3s;
            padding: 8px 18px;
            font-size: 0.85rem;
        }
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.06);
        }
        .btn-primary {
            background: var(--osmi-blue);
            border: none;
            color: #fff;
        }
        .btn-primary:hover {
            background: var(--osmi-blue-light);
        }
        .btn-danger {
            background: var(--osmi-red);
            border: none;
            color: #fff;
        }
        .btn-danger:hover {
            background: var(--osmi-red-dark);
        }
        .btn-success {
            background: #059669;
            border: none;
            color: #fff;
        }
        .btn-success:hover {
            background: #047857;
        }
        .btn-sm {
            padding: 4px 12px;
            font-size: 0.75rem;
        }
        .btn-outline-primary {
            border: 1.5px solid var(--osmi-blue);
            color: var(--osmi-blue);
            background: transparent;
        }
        .btn-outline-primary:hover {
            background: var(--osmi-blue);
            color: #fff;
        }
        .btn-outline-secondary {
            border: 1.5px solid var(--osmi-gray-400);
            color: var(--osmi-gray-600);
            background: transparent;
        }
        .btn-outline-secondary:hover {
            background: var(--osmi-gray-400);
            color: #fff;
        }

        /* ==========================================================
           BACK TO TOP
           ========================================================== */
        .back-to-top {
            position: fixed;
            bottom: 30px;
            right: 30px;
            width: 44px;
            height: 44px;
            border-radius: 50%;
            background: var(--osmi-red);
            color: #fff;
            border: none;
            font-size: 1.2rem;
            cursor: pointer;
            display: none;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 20px rgba(201,34,44,0.25);
            transition: all .3s;
            z-index: 999;
        }
        .back-to-top:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 30px rgba(201,34,44,0.35);
            background: var(--osmi-red-dark);
        }

        /* ==========================================================
           RESPONSIVE
           ========================================================== */
        @media (max-width: 992px) {
            .main-content {
                margin-left: 0;
                padding: 16px;
            }
            .hamburger-toggle {
                display: block !important;
            }
            .doc-grid {
                grid-template-columns: 1fr 1fr;
            }
            .page-header {
                flex-direction: column;
                align-items: stretch;
                gap: 12px;
                text-align: center;
            }
            .page-header .profile-img,
            .page-header .profile-placeholder {
                width: 60px;
                height: 60px;
                font-size: 1.5rem;
            }
            .page-header .status-badge-lg {
                font-size: 0.8rem;
                padding: 6px 16px;
            }
        }

        @media (max-width: 768px) {
            .main-content {
                padding: 12px;
            }
            .stat-card .stat-number {
                font-size: 1.4rem;
            }
            .card-body-modern {
                max-height: 250px;
            }
            .doc-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 480px) {
            .main-content {
                padding: 8px;
            }
            .page-header {
                padding: 12px 14px;
            }
            .page-header .profile-img,
            .page-header .profile-placeholder {
                width: 50px;
                height: 50px;
                font-size: 1.2rem;
            }
            .stat-card {
                padding: 12px 14px;
            }
            .stat-card .stat-number {
                font-size: 1.2rem;
            }
            .doc-item-compact {
                font-size: 0.65rem;
                padding: 3px 8px;
            }
            .card-body-modern {
                padding: 10px 12px;
                max-height: 200px;
            }
            .timeline-item-compact .status {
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
        <div class="d-flex justify-content-between align-items-center mb-3 d-lg-none">
            <button class="hamburger-toggle" onclick="toggleSidebar()">
                <i class="bi bi-list"></i>
            </button>
            <h5 class="mb-0 fw-bold text-osmi-gray-800">Dashboard</h5>
            <a href="profile.php" class="btn btn-sm btn-outline-primary">
                <i class="bi bi-person"></i>
            </a>
        </div>

        <!-- ========================================== -->
        <!-- PAGE HEADER (WITH PROFILE) -->
        <!-- ========================================== -->
        <div class="page-header">
            <div class="d-flex align-items-center gap-3">
                <?php if ($profile_img_path): ?>
                    <img src="<?= $profile_img_path ?>?v=<?= time() ?>" alt="Profile" class="profile-img">
                <?php else: ?>
                    <div class="profile-placeholder">
                        <i class="bi bi-person"></i>
                    </div>
                <?php endif; ?>
                <div>
                    <h4 class="mb-0">
                        <i class="bi bi-person-badge text-danger me-2"></i>
                        Welcome, <?= htmlspecialchars($applicant['full_name']) ?>
                    </h4>
                    <p class="subtitle mb-0">
                        <i class="bi bi-hash me-1"></i> Applicant ID: <strong><?= htmlspecialchars($applicant['unique_id']) ?></strong>
                        <span class="mx-2">|</span>
                        <i class="bi bi-person-plus me-1"></i> Source: <strong><?= htmlspecialchars($applicant['applicant_source'] ?? 'N/A') ?></strong>
                    </p>
                </div>
            </div>
            <div>
                <span class="badge-status <?= $status == 'Deployed' ? 'badge-deployed' : ($status == 'Failed' || $status == 'Unselected' || $status == 'Unfit' ? 'badge-failed' : ($status == 'Ready for Deployment' ? 'badge-ready' : ($status == 'Manpower Pooling' ? 'badge-pooling' : 'badge-applied'))) ?>">
                    <i class="bi bi-clock me-1"></i> <?= htmlspecialchars($applicant['current_status']) ?>
                </span>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- STATS ROW -->
        <!-- ========================================== -->
        <div class="row g-3 mb-4">
            <div class="col-6 col-md-3">
                <div class="stat-card animate__animated animate__fadeInUp" style="animation-delay:0.05s;">
                    <div class="stat-icon"><i class="bi bi-file-earmark-check"></i></div>
                    <div class="stat-number"><?= $uploaded_count ?>/<?= $total_required ?></div>
                    <div class="stat-label">Documents Uploaded</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="stat-card animate__animated animate__fadeInUp" style="animation-delay:0.10s;">
                    <div class="stat-icon"><i class="bi bi-check-circle"></i></div>
                    <div class="stat-number"><?= $verified_count ?>/<?= $total_required ?></div>
                    <div class="stat-label">Verified</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="stat-card animate__animated animate__fadeInUp" style="animation-delay:0.15s;">
                    <div class="stat-icon"><i class="bi bi-percent"></i></div>
                    <div class="stat-number"><?= $completion ?>%</div>
                    <div class="stat-label">Completion</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="stat-card animate__animated animate__fadeInUp" style="animation-delay:0.20s;">
                    <div class="stat-icon"><i class="bi bi-clock-history"></i></div>
                    <div class="stat-number"><?= $history_count ?></div>
                    <div class="stat-label">Status Events</div>
                </div>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- TWO COLUMN LAYOUT: DOCUMENTS + TIMELINE -->
        <!-- ========================================== -->
        <div class="row g-4">
            
            <!-- LEFT: Documents -->
            <div class="col-lg-6">
                <div class="card-modern animate__animated animate__fadeInUp" style="animation-delay:0.10s;">
                    <div class="card-header-modern">
                        <span><i class="bi bi-list-check me-2"></i>Required Documents</span>
                        <span class="badge <?= $completion == 100 ? 'bg-success' : 'bg-warning' ?> rounded-pill">
                            <?= $uploaded_count ?>/<?= $total_required ?> Uploaded
                        </span>
                    </div>
                    <div class="card-body-modern">
                        <!-- Progress -->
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
                        
                        <!-- Document List -->
                        <div class="doc-grid">
                            <?php foreach ($required_docs as $doc_key => $doc_label):
                                $status = $uploaded_docs[$doc_key] ?? null;
                                if ($status === 'Verified') {
                                    $status_class = 'doc-status-verified';
                                    $status_label = '✅';
                                    $icon = 'bi-check-circle-fill text-success';
                                } elseif ($status === 'Uploaded' || $status === 'Pending' || $status === 'Submitted') {
                                    $status_class = 'doc-status-uploaded';
                                    $status_label = '⏳';
                                    $icon = 'bi-clock-fill text-warning';
                                } else {
                                    $status_class = 'doc-status-missing';
                                    $status_label = '❌';
                                    $icon = 'bi-circle text-muted';
                                }
                            ?>
                                <div class="doc-item-compact">
                                    <i class="bi <?= $icon ?> doc-icon"></i>
                                    <span class="doc-label" title="<?= htmlspecialchars($doc_label) ?>"><?= htmlspecialchars($doc_label) ?></span>
                                    <span class="doc-status <?= $status_class ?>"><?= $status_label ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        
                        <div class="mt-3 text-center">
                            <a href="documents.php" class="btn btn-danger btn-sm">
                                <i class="bi bi-folder"></i> Manage Documents
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- RIGHT: Status Timeline -->
            <div class="col-lg-6">
                <div class="card-modern animate__animated animate__fadeInUp" style="animation-delay:0.20s;">
                    <div class="card-header-modern">
                        <span><i class="bi bi-clock-history me-2"></i>Application Timeline</span>
                        <span class="badge bg-secondary rounded-pill"><?= $history_count ?> Events</span>
                    </div>
                    <div class="card-body-modern">
                        <?php if ($history_count > 0): ?>
                            <div class="timeline-compact">
                                <?php while ($row = $history_result->fetch_assoc()): 
                                    $dot_class = 'info';
                                    $status_lower = strtolower($row['status']);
                                    if ($status_lower === 'deployed' || $status_lower === 'ready for deployment') {
                                        $dot_class = 'success';
                                    } elseif ($status_lower === 'failed' || $status_lower === 'unselected' || $status_lower === 'unfit' || $status_lower === 'backout') {
                                        $dot_class = 'danger';
                                    } elseif ($status_lower === 'manpower pooling') {
                                        $dot_class = 'warning';
                                    }
                                ?>
                                    <div class="timeline-item-compact">
                                        <span class="dot <?= $dot_class ?>"></span>
                                        <div class="status"><?= htmlspecialchars($row['status']) ?></div>
                                        <?php if (!empty($row['notes'])): ?>
                                            <div class="notes"><i class="bi bi-chat-quote me-1"></i><?= htmlspecialchars($row['notes']) ?></div>
                                        <?php endif; ?>
                                        <div class="meta">
                                            <i class="bi bi-clock"></i> <?= date('M d, Y h:i A', strtotime($row['created_at'])) ?>
                                            <span class="mx-1">|</span>
                                            <i class="bi bi-person"></i> <?= htmlspecialchars($row['updated_by_name'] ?? 'System') ?>
                                        </div>
                                    </div>
                                <?php endwhile; ?>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-4 text-muted">
                                <i class="bi bi-inbox fs-2 d-block mb-2 opacity-25"></i>
                                <p class="mb-0">No status updates yet.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- QUICK ACTIONS -->
        <!-- ========================================== -->
        <div class="row g-3 mt-2">
            <div class="col-12">
                <div class="card-modern animate__animated animate__fadeInUp" style="animation-delay:0.25s;">
                    <div class="card-header-modern">
                        <span><i class="bi bi-lightning-fill me-2"></i>Quick Actions</span>
                    </div>
                    <div class="card-body-modern" style="max-height: none;">
                        <div class="d-flex flex-wrap gap-2">
                            <a href="documents.php" class="btn btn-danger btn-sm">
                                <i class="bi bi-upload"></i> Upload Documents
                            </a>
                            <a href="status.php" class="btn btn-primary btn-sm">
                                <i class="bi bi-arrow-right-circle"></i> View Status
                            </a>
                            <a href="profile.php" class="btn btn-outline-primary btn-sm">
                                <i class="bi bi-person"></i> My Profile
                            </a>
                            <a href="edit_profile.php" class="btn btn-outline-primary btn-sm">
                                <i class="bi bi-pencil"></i> Edit Profile
                            </a>
                            <a href="settings.php" class="btn btn-outline-secondary btn-sm">
                                <i class="bi bi-gear"></i> Settings
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- FOOTER -->
        <!-- ========================================== -->
        <div class="text-center text-muted small mt-4 pt-3 border-top" style="color: var(--osmi-gray-500) !important; border-color: var(--osmi-gray-200) !important;">
            <i class="bi bi-clock me-1"></i> Dashboard loaded: <?= date('Y-m-d H:i:s') ?>
            <span class="mx-2">|</span>
            <i class="bi bi-person-check me-1"></i> <?= htmlspecialchars($applicant['full_name']) ?>
        </div>
    </div>

    <button class="back-to-top" id="backToTop" onclick="window.scrollTo({top:0,behavior:'smooth'})">
        <i class="bi bi-chevron-up"></i>
    </button>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function confirmLogout(event) {
            if (!confirm('Are you sure you want to logout?')) {
                event.preventDefault();
                return false;
            }
            return true;
        }

        // Sidebar toggle uses global toggleSidebar() from sidebar include
        // No need to redefine

        const backToTopBtn = document.getElementById('backToTop');
        window.addEventListener('scroll', function() {
            backToTopBtn.style.display = window.scrollY > 300 ? 'flex' : 'none';
        });

        // Close sidebar on outside click (mobile)
        document.addEventListener('click', function(event) {
            const sidebar = document.getElementById('appSidebar');
            const toggle = document.querySelector('.hamburger-toggle');
            if (window.innerWidth <= 992) {
                if (sidebar && toggle && !sidebar.contains(event.target) && !toggle.contains(event.target)) {
                    if (typeof closeSidebar === 'function') {
                        closeSidebar();
                    }
                }
            }
        });
    </script>
</body>
</html>