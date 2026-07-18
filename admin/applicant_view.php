<?php
// ==========================================
// APPLICANT VIEW - OSMI SYSTEM
// ==========================================
// Shows complete applicant profile with:
// - Personal information
// - Document checklist with verification status
// - Status history timeline
// - Quick action buttons
// ==========================================

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ==========================================
// AUTHENTICATION CHECK
// ==========================================
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') {
    header('Location: ../login.php');
    exit();
}

// ==========================================
// INCLUDES
// ==========================================
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';
require_once '../includes/notification_functions.php';
require_once '../includes/offline_helper.php';

// ==========================================
// GET CONNECTION AND APPLICANT ID
// ==========================================
$conn = getConnection();
$applicant_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($applicant_id == 0) {
    $_SESSION['flash_message'] = '❌ Invalid applicant ID.';
    header('Location: applicants.php');
    exit();
}

// ==========================================
// FETCH APPLICANT DATA
// ==========================================
$app_query = $conn->prepare("SELECT * FROM applicants WHERE id = ?");
$app_query->bind_param('i', $applicant_id);
$app_query->execute();
$applicant = $app_query->get_result()->fetch_assoc();
$app_query->close();

if (!$applicant) {
    $_SESSION['flash_message'] = '❌ Applicant not found.';
    header('Location: applicants.php');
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
    LIMIT 50
");
$history_query->bind_param('i', $applicant_id);
$history_query->execute();
$history_result = $history_query->get_result();
$history_query->close();

// ==========================================
// FETCH DOCUMENT STATUS
// ==========================================
$required_docs = [
    'CV' => ['label' => 'CV / Resume', 'icon' => 'bi-file-earmark-text'],
    'PSA' => ['label' => 'PSA', 'icon' => 'bi-file-earmark'],
    'NBI' => ['label' => 'NBI Clearance', 'icon' => 'bi-shield-check'],
    'COE' => ['label' => 'Certificate of Employment', 'icon' => 'bi-file-earmark-check'],
    'Training' => ['label' => 'Training Certificates', 'icon' => 'bi-award'],
    'Diploma' => ['label' => 'Diploma & TOR', 'icon' => 'bi-mortarboard'],
    'EREG' => ['label' => 'E-Registration', 'icon' => 'bi-globe'],
    'PEOS' => ['label' => 'PEOS', 'icon' => 'bi-file-earmark'],
    'Passport_Photo' => ['label' => 'Passport Photo', 'icon' => 'bi-passport'],
    'Contract' => ['label' => 'Signed Contract', 'icon' => 'bi-file-earmark'],
    'DMW_Contract' => ['label' => 'DMW Employment Contract', 'icon' => 'bi-file-earmark'],
    'Medical' => ['label' => 'Medical Certificate', 'icon' => 'bi-file-earmark'],
    'OEC' => ['label' => 'OEC', 'icon' => 'bi-file-earmark'],
    'SSS' => ['label' => 'SSS', 'icon' => 'bi-file-earmark'],
    'PAGIBIG' => ['label' => 'PAG-IBIG', 'icon' => 'bi-file-earmark'],
    'PHILHEALTH' => ['label' => 'PhilHealth', 'icon' => 'bi-file-earmark'],
    'PDOS' => ['label' => 'PDOS Certificate', 'icon' => 'bi-file-earmark'],
    'AMWA_Insurance' => ['label' => 'AMWA Insurance', 'icon' => 'bi-file-earmark'],
    'VISA' => ['label' => 'VISA', 'icon' => 'bi-file-earmark'],
    'PTA' => ['label' => 'PTA / Ticket', 'icon' => 'bi-file-earmark']
];

$doc_status_map = [];
$doc_query = $conn->prepare("SELECT doc_type, status, expiry_date FROM applicant_documents WHERE applicant_id = ?");
$doc_query->bind_param('i', $applicant_id);
$doc_query->execute();
$doc_result = $doc_query->get_result();
while ($row = $doc_result->fetch_assoc()) {
    $doc_status_map[$row['doc_type']] = [
        'status' => $row['status'],
        'expiry' => $row['expiry_date']
    ];
}
$doc_query->close();

$total_required = count($required_docs);
$verified_count = 0;
$rejected_count = 0;
$uploaded_count = 0;
foreach ($required_docs as $doc_key => $doc_info) {
    $status = isset($doc_status_map[$doc_key]) ? $doc_status_map[$doc_key]['status'] : null;
    if ($status == 'Verified') {
        $verified_count++;
    } elseif ($status == 'Rejected') {
        $rejected_count++;
    } elseif ($status == 'Uploaded' || $status == 'Submitted' || $status == 'Pending') {
        $uploaded_count++;
    }
}

$doc_percentage = $total_required > 0 ? round(($verified_count / $total_required) * 100) : 0;
if ($verified_count >= $total_required) {
    $doc_percentage = 100;
}
$can_deploy = ($verified_count == $total_required);

// ==========================================
// FETCH NAVIGATION (Previous/Next)
// ==========================================
$total_query = $conn->query("SELECT COUNT(*) as total FROM applicants");
$total_applicants = $total_query->fetch_assoc()['total'];

$prev_query = $conn->prepare("SELECT id FROM applicants WHERE id < ? ORDER BY id DESC LIMIT 1");
$prev_query->bind_param('i', $applicant_id);
$prev_query->execute();
$prev_result = $prev_query->get_result();
$prev_id = $prev_result->num_rows > 0 ? $prev_result->fetch_assoc()['id'] : 0;
$prev_query->close();

$next_query = $conn->prepare("SELECT id FROM applicants WHERE id > ? ORDER BY id ASC LIMIT 1");
$next_query->bind_param('i', $applicant_id);
$next_query->execute();
$next_result = $next_query->get_result();
$next_id = $next_result->num_rows > 0 ? $next_result->fetch_assoc()['id'] : 0;
$next_query->close();

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Applicant - <?= htmlspecialchars($applicant['full_name']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        /* ==========================================================
           DESIGN SYSTEM - LIGHT THEME (Matches Sidebar & Topbar)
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
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -4px rgba(0, 0, 0, 0.1);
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

        /* ==========================================================
           HAMBURGER TOGGLE
           ========================================================== */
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
            color: var(--osmi-gray-700);
        }
        @media (max-width: 992px) {
            .hamburger-toggle {
                display: block !important;
            }
        }

        /* ==========================================================
           CARDS - LIGHT THEME
           ========================================================== */
        .card-light {
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-lg);
            overflow: hidden;
            box-shadow: var(--shadow-sm);
            transition: box-shadow 0.3s, border-color 0.3s;
            margin-bottom: 24px;
        }
        .card-light:hover {
            box-shadow: var(--shadow-md);
            border-color: var(--osmi-gray-300);
        }

        .card-header-light {
            padding: 16px 24px;
            border-bottom: 1px solid var(--osmi-gray-200);
            font-weight: 700;
            font-size: 0.85rem;
            color: var(--osmi-gray-700);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px;
            background: var(--osmi-gray-50);
        }
        .card-header-light .header-icon {
            color: var(--osmi-red);
            margin-right: 8px;
        }

        .card-body-light {
            padding: 20px 24px;
        }

        @media (max-width: 768px) {
            .card-header-light {
                padding: 12px 16px;
                font-size: 0.8rem;
                flex-direction: column;
                align-items: stretch;
            }
            .card-body-light {
                padding: 14px 16px;
            }
        }

        /* ==========================================================
           NAVIGATION ARROWS
           ========================================================== */
        .nav-arrows {
            display: flex;
            gap: 6px;
            align-items: center;
        }
        .nav-arrows .btn-nav {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            border: 1px solid var(--osmi-gray-200);
            background: #ffffff;
            color: var(--osmi-gray-500);
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s ease;
            text-decoration: none;
            font-size: 0.9rem;
        }
        .nav-arrows .btn-nav:hover:not(.disabled) {
            border-color: var(--osmi-red);
            color: var(--osmi-red);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(201, 34, 44, 0.1);
            background: var(--osmi-gray-50);
        }
        .nav-arrows .btn-nav.disabled {
            opacity: 0.3;
            cursor: not-allowed;
        }
        .nav-arrows .counter-text {
            color: var(--osmi-gray-500);
            font-size: 0.75rem;
            font-weight: 500;
            margin: 0 4px;
        }

        /* ==========================================================
           PROFILE IMAGE
           ========================================================== */
        .profile-image-wrapper {
            position: relative;
            display: inline-block;
        }
        .profile-image-wrapper .status-indicator {
            position: absolute;
            bottom: 4px;
            right: 4px;
            width: 16px;
            height: 16px;
            border-radius: 50%;
            border: 3px solid #ffffff;
            background: #059669;
            box-shadow: 0 0 0 2px rgba(5, 150, 105, 0.2);
            animation: pulse-dot 2s ease-in-out infinite;
        }
        @keyframes pulse-dot {
            0%, 100% { box-shadow: 0 0 0 2px rgba(5, 150, 105, 0.2); }
            50% { box-shadow: 0 0 0 6px rgba(5, 150, 105, 0.05); }
        }

        .profile-image {
            width: 130px;
            height: 130px;
            object-fit: cover;
            border: 4px solid var(--osmi-red);
            border-radius: 50%;
            box-shadow: 0 4px 20px rgba(201, 34, 44, 0.12);
            transition: transform 0.3s ease;
        }
        .profile-image:hover {
            transform: scale(1.03);
        }

        .profile-image-placeholder {
            width: 130px;
            height: 130px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--osmi-blue), var(--osmi-blue-light));
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 3.5rem;
            color: #fff;
            margin: 0 auto;
            border: 4px solid var(--osmi-red);
            box-shadow: 0 4px 20px rgba(201, 34, 44, 0.12);
            transition: transform 0.3s ease;
        }
        .profile-image-placeholder:hover {
            transform: scale(1.03);
        }

        @media (max-width: 768px) {
            .profile-image, .profile-image-placeholder { width: 100px; height: 100px; }
            .profile-image-placeholder { font-size: 2.8rem; }
        }
        @media (max-width: 480px) {
            .profile-image, .profile-image-placeholder { width: 80px; height: 80px; }
            .profile-image-placeholder { font-size: 2.2rem; }
        }

        /* ==========================================================
           DETAILS GRID
           ========================================================== */
        .details-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 12px 20px;
            background: var(--osmi-gray-50);
            padding: 16px 20px;
            border-radius: var(--radius-md);
            border-left: 4px solid var(--osmi-red);
        }
        .detail-item {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 0.85rem;
            flex-wrap: wrap;
        }
        .detail-item i {
            color: var(--osmi-red);
            width: 18px;
            text-align: center;
            flex-shrink: 0;
            font-size: 0.95rem;
        }
        .detail-item .label {
            color: var(--osmi-gray-500);
            font-weight: 500;
            flex-shrink: 0;
        }
        .detail-item .value {
            color: var(--osmi-gray-800);
            font-weight: 600;
            word-break: break-word;
        }
        .detail-item .value.warning {
            color: #d97706;
        }

        @media (max-width: 768px) {
            .details-grid {
                grid-template-columns: 1fr;
                padding: 12px 16px;
            }
            .detail-item { font-size: 0.8rem; }
        }

        /* ==========================================================
           STATUS BADGES (applicant status) - Light theme
           ========================================================== */
        .badge-status {
            display: inline-block;
            padding: 3px 14px;
            border-radius: 30px;
            font-weight: 700;
            font-size: 0.65rem;
            letter-spacing: 0.3px;
            text-transform: uppercase;
        }
        .badge-applied     { background: #dbeafe; color: #1e40af; }
        .badge-screening   { background: #fef3c7; color: #92400e; }
        .badge-processing  { background: #e0e7ff; color: #3730a3; }
        .badge-ready       { background: #d1fae5; color: #065f46; }
        .badge-deployed    { background: #a7f3d0; color: #064e3b; }
        .badge-failed      { background: #fecaca; color: #991b1b; }
        .badge-pooling     { background: #e5e7eb; color: #374151; }
        .badge-selected    { background: #dbeafe; color: #1e40af; }
        .badge-unselected  { background: #f3f4f6; color: #4b5563; }
        .badge-unfit       { background: #fecaca; color: #991b1b; }
        .badge-backout     { background: #fef3c7; color: #92400e; }
        .badge-default     { background: #f3f4f6; color: #4b5563; }

        /* ==========================================================
           PROGRESS
           ========================================================== */
        .progress-modern {
            height: 10px;
            border-radius: 30px;
            background: var(--osmi-gray-200);
            overflow: hidden;
            flex: 1;
            min-width: 80px;
        }
        .progress-modern .progress-bar {
            border-radius: 30px;
            transition: width 0.8s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
        }
        .progress-modern .progress-bar .progress-text {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            font-size: 0.65rem;
            font-weight: 700;
            color: #fff;
            text-shadow: 0 1px 2px rgba(0,0,0,0.2);
            white-space: nowrap;
        }
        .progress-modern .progress-bar[style*="width: 0%"] .progress-text {
            display: none;
        }

        /* ==========================================================
           DEPLOYMENT PILL
           ========================================================== */
        .deployment-pill {
            padding: 6px 18px;
            border-radius: 30px;
            font-weight: 700;
            font-size: 0.78rem;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        .deployment-pill.ready {
            background: #d1fae5;
            color: #065f46;
            border: 1px solid #a7f3d0;
        }
        .deployment-pill.not-ready {
            background: #fecaca;
            color: #991b1b;
            border: 1px solid #fca5a5;
        }

        /* ==========================================================
           DOCUMENT ITEMS (checklist)
           ========================================================== */
        .doc-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 8px 14px;
            border-radius: var(--radius-md);
            transition: all 0.25s ease;
            border: 1px solid var(--osmi-gray-200);
            background: #ffffff;
        }
        .doc-item:hover {
            background: var(--osmi-gray-50);
            transform: translateY(-2px);
            border-color: var(--osmi-gray-300);
            box-shadow: var(--shadow-sm);
        }
        .doc-item .doc-icon {
            font-size: 1.1rem;
            width: 26px;
            text-align: center;
            flex-shrink: 0;
        }
        .doc-item .doc-label {
            font-size: 0.8rem;
            font-weight: 500;
            flex: 1;
            color: var(--osmi-gray-700);
            min-width: 0;
            display: flex;
            align-items: center;
            gap: 4px;
            flex-wrap: wrap;
        }
        .doc-item .doc-label i {
            color: var(--osmi-gray-400);
        }
        .doc-item .doc-badge {
            font-size: 0.6rem;
            padding: 2px 12px;
            border-radius: 20px;
            font-weight: 600;
            white-space: nowrap;
            flex-shrink: 0;
        }

        /* ==========================================================
           TIMELINE
           ========================================================== */
        .timeline-container {
            max-height: 350px;
            overflow-y: auto;
            padding-right: 4px;
        }
        .timeline-container::-webkit-scrollbar {
            width: 4px;
        }
        .timeline-container::-webkit-scrollbar-track {
            background: transparent;
        }
        .timeline-container::-webkit-scrollbar-thumb {
            background: var(--osmi-gray-300);
            border-radius: 10px;
        }

        .timeline-item {
            display: flex;
            gap: 14px;
            padding: 12px 0;
            border-bottom: 1px solid var(--osmi-gray-100);
            transition: background 0.2s ease, padding 0.2s ease;
            border-radius: var(--radius-md);
        }
        .timeline-item:hover {
            background: var(--osmi-gray-50);
            padding: 12px 16px;
            margin: 0 -16px;
        }
        .timeline-item:last-child {
            border-bottom: none;
        }
        .timeline-item .timeline-icon {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.95rem;
            flex-shrink: 0;
            background: rgba(10, 43, 94, 0.08);
            color: var(--osmi-blue);
        }
        .timeline-item .timeline-content {
            flex: 1;
            min-width: 0;
        }
        .timeline-item .timeline-status {
            font-weight: 700;
            color: var(--osmi-gray-800);
            font-size: 0.9rem;
        }
        .timeline-item .timeline-notes {
            font-size: 0.82rem;
            color: var(--osmi-gray-600);
            margin-top: 2px;
            display: flex;
            align-items: flex-start;
            gap: 4px;
        }
        .timeline-item .timeline-notes i {
            color: var(--osmi-gray-400);
            margin-top: 2px;
        }
        .timeline-item .timeline-meta {
            font-size: 0.7rem;
            color: var(--osmi-gray-500);
            display: flex;
            align-items: center;
            gap: 14px;
            flex-wrap: wrap;
            margin-top: 4px;
        }
        .timeline-item .timeline-meta i {
            font-size: 0.7rem;
        }

        /* ==========================================================
           BUTTONS
           ========================================================== */
        .btn {
            border-radius: var(--radius-md);
            font-weight: 600;
            transition: all var(--transition);
            padding: 8px 22px;
            font-size: 0.85rem;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.06);
        }
        .btn:active { transform: translateY(0); }

        .btn-primary {
            background: var(--osmi-red);
            border: none;
            color: #fff;
            box-shadow: 0 4px 12px rgba(201, 34, 44, 0.15);
        }
        .btn-primary:hover { background: var(--osmi-red-dark); color: #fff; }

        .btn-danger {
            background: #dc2626;
            border: none;
            color: #fff;
        }
        .btn-danger:hover { background: #b91c1c; color: #fff; }

        .btn-success {
            background: #059669;
            border: none;
            color: #fff;
        }
        .btn-success:hover { background: #047857; color: #fff; }

        .btn-warning {
            background: #f59e0b;
            border: none;
            color: #1f2937;
        }
        .btn-warning:hover { background: #d97706; color: #fff; }

        .btn-outline-secondary {
            border: 1.5px solid var(--osmi-gray-200);
            color: var(--osmi-gray-600);
            background: transparent;
        }
        .btn-outline-secondary:hover {
            background: var(--osmi-gray-50);
            color: var(--osmi-gray-800);
            border-color: var(--osmi-gray-300);
        }

        .btn-outline-danger {
            border: 1.5px solid #dc2626;
            color: #dc2626;
            background: transparent;
        }
        .btn-outline-danger:hover {
            background: #dc2626;
            color: #fff;
            border-color: #dc2626;
        }

        .btn-sm {
            padding: 6px 14px;
            font-size: 0.78rem;
            border-radius: var(--radius-md);
        }

        .btn-back {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 18px;
            background: transparent;
            color: var(--osmi-gray-500);
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-md);
            font-weight: 600;
            font-size: 0.85rem;
            text-decoration: none;
            transition: all var(--transition);
            cursor: pointer;
        }
        .btn-back:hover {
            background: var(--osmi-gray-50);
            border-color: var(--osmi-gray-300);
            color: var(--osmi-gray-700);
            transform: translateX(-4px);
            text-decoration: none;
        }
        .btn-back i {
            transition: transform 0.3s ease;
        }
        .btn-back:hover i {
            transform: translateX(-4px);
        }

        /* ==========================================================
           EMPTY STATE
           ========================================================== */
        .empty-state i {
            color: var(--osmi-gray-300);
            font-size: 3rem;
        }
        .empty-state h6 {
            font-weight: 700;
            color: var(--osmi-gray-700);
        }
        .empty-state p {
            color: var(--osmi-gray-500);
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
            box-shadow: 0 4px 20px rgba(201, 34, 44, 0.25);
            transition: all 0.3s ease;
            z-index: 999;
        }
        .back-to-top:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 30px rgba(201, 34, 44, 0.35);
            background: var(--osmi-red-dark);
        }

        /* ==========================================================
           ANIMATIONS
           ========================================================== */
        @keyframes fadeSlideUp {
            from { opacity: 0; transform: translateY(24px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .animate-fade-in {
            animation: fadeSlideUp 0.5s ease forwards;
        }
        .animate-fade-in-d1 {
            animation-delay: 0.08s;
            opacity: 0;
        }
        .animate-fade-in-d2 {
            animation-delay: 0.16s;
            opacity: 0;
        }
        .animate-fade-in-d3 {
            animation-delay: 0.24s;
            opacity: 0;
        }

        /* ==========================================================
           RESPONSIVE TWEAKS
           ========================================================== */
        @media (max-width: 992px) {
            .details-grid { grid-template-columns: 1fr 1fr; }
        }
        @media (max-width: 768px) {
            .details-grid { grid-template-columns: 1fr; }
            .card-header-light { flex-direction: column; align-items: stretch; }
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
            <h5 class="mb-0 fw-bold text-osmi-gray-800">Applicant Profile</h5>
            <a href="applicants.php" class="btn-back"><i class="bi bi-arrow-left"></i> Back</a>
        </div>

        <!-- ========================================== -->
        <!-- PROFILE INFORMATION CARD -->
        <!-- ========================================== -->
        <div class="card-light animate-fade-in">
            <div class="card-header-light">
                <div>
                    <i class="bi bi-person-badge header-icon"></i>
                    <span class="fw-bold">Profile Information</span>
                    <span class="badge" style="background: rgba(201, 34, 44, 0.08); color: var(--osmi-red); padding: 4px 12px; border-radius: 30px; margin-left: 8px;"><?= htmlspecialchars($applicant['unique_id']) ?></span>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <div class="nav-arrows">
                        <?php if ($prev_id > 0): ?>
                            <a href="applicant_view.php?id=<?= $prev_id ?>" class="btn-nav" title="Previous applicant">
                                <i class="bi bi-chevron-left"></i>
                            </a>
                        <?php else: ?>
                            <span class="btn-nav disabled"><i class="bi bi-chevron-left"></i></span>
                        <?php endif; ?>

                        <span class="counter-text"><?= $applicant_id ?> of <?= $total_applicants ?></span>

                        <?php if ($next_id > 0): ?>
                            <a href="applicant_view.php?id=<?= $next_id ?>" class="btn-nav" title="Next applicant">
                                <i class="bi bi-chevron-right"></i>
                            </a>
                        <?php else: ?>
                            <span class="btn-nav disabled"><i class="bi bi-chevron-right"></i></span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="card-body-light">
                <div class="row g-4 align-items-center">
                    <div class="col-md-3 text-center">
                        <?php
                        $profile_img_path = $_SERVER['DOCUMENT_ROOT'] . '/osmi_system/assets/uploads/profile/' . $applicant['profile_picture'];
                        if (!empty($applicant['profile_picture']) && file_exists($profile_img_path)):
                        ?>
                            <div class="profile-image-wrapper">
                                <img src="/osmi_system/assets/uploads/profile/<?= htmlspecialchars($applicant['profile_picture']) ?>?v=<?= time() ?>"
                                     alt="Profile Picture"
                                     class="profile-image">
                                <span class="status-indicator"></span>
                            </div>
                        <?php else: ?>
                            <div class="profile-image-wrapper">
                                <div class="profile-image-placeholder">
                                    <i class="bi bi-person"></i>
                                </div>
                                <span class="status-indicator"></span>
                            </div>
                        <?php endif; ?>
                        <p class="mt-3 mb-0 fw-bold fs-5 text-osmi-gray-800"><?= htmlspecialchars($applicant['full_name']) ?></p>
                        <p class="text-muted small mb-0"><?= htmlspecialchars($applicant['unique_id']) ?></p>
                        <div class="mt-2">
                            <?= getStatusBadge($applicant['current_status']) ?>
                        </div>
                        <div class="mt-2">
                            <small class="text-muted">
                                <i class="bi bi-calendar3 me-1"></i>
                                Joined: <?= date('M d, Y', strtotime($applicant['created_at'])) ?>
                            </small>
                        </div>
                    </div>

                    <div class="col-md-9">
                        <div class="details-grid">
                            <div class="detail-item">
                                <i class="bi bi-telephone"></i>
                                <span class="label">Contact:</span>
                                <span class="value"><?= htmlspecialchars($applicant['contact_number'] ?: 'N/A') ?></span>
                            </div>
                            <div class="detail-item">
                                <i class="bi bi-envelope"></i>
                                <span class="label">Email:</span>
                                <span class="value"><?= htmlspecialchars($applicant['email']) ?></span>
                            </div>
                            <div class="detail-item">
                                <i class="bi bi-passport"></i>
                                <span class="label">Passport:</span>
                                <span class="value"><?= htmlspecialchars($applicant['passport_number'] ?: 'N/A') ?></span>
                            </div>
                            <div class="detail-item">
                                <i class="bi bi-calendar-event"></i>
                                <span class="label">Passport Expiry:</span>
                                <span class="value <?= (!empty($applicant['passport_expiry']) && strtotime($applicant['passport_expiry']) < strtotime('+30 days') && strtotime($applicant['passport_expiry']) > time()) ? 'warning' : '' ?>">
                                    <?= $applicant['passport_expiry'] ? date('M d, Y', strtotime($applicant['passport_expiry'])) : 'N/A' ?>
                                </span>
                            </div>
                            <div class="detail-item">
                                <i class="bi bi-geo-alt"></i>
                                <span class="label">Address:</span>
                                <span class="value"><?= htmlspecialchars($applicant['permanent_address'] ?: 'N/A') ?></span>
                            </div>
                            <div class="detail-item">
                                <i class="bi bi-calendar"></i>
                                <span class="label">Date of Birth:</span>
                                <span class="value"><?= $applicant['dob'] ? date('M d, Y', strtotime($applicant['dob'])) : 'N/A' ?></span>
                            </div>
                            <div class="detail-item">
                                <i class="bi bi-briefcase"></i>
                                <span class="label">Position Applied:</span>
                                <span class="value"><?= htmlspecialchars($applicant['position_applied'] ?: 'N/A') ?></span>
                            </div>
                            <div class="detail-item">
                                <i class="bi bi-person-plus"></i>
                                <span class="label">Source:</span>
                                <span class="value"><?= htmlspecialchars($applicant['applicant_source'] ?? 'N/A') ?></span>
                            </div>
                            <div class="detail-item">
                                <i class="bi bi-people"></i>
                                <span class="label">Civil Status:</span>
                                <span class="value"><?= htmlspecialchars($applicant['civil_status'] ?? 'N/A') ?></span>
                            </div>
                            <div class="detail-item">
                                <i class="bi bi-gender-ambiguous"></i>
                                <span class="label">Gender:</span>
                                <span class="value"><?= htmlspecialchars($applicant['gender'] ?? 'N/A') ?></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

     <!-- ========================================== -->
<!-- REQUIRED DOCUMENTS CHECKLIST (with progress) -->
<!-- ========================================== -->
<div class="card-light animate-fade-in animate-fade-in-d1">
    <div class="card-header-light">
        <span>
            <i class="bi bi-list-check header-icon"></i>Required Documents Checklist
        </span>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <!-- Badges (Verified, Rejected, Missing) -->
            <span class="badge" style="background: rgba(5,150,105,0.1); color: #059669; padding: 4px 14px; border-radius: 30px;">
                <i class="bi bi-check-circle me-1"></i> <?= $verified_count ?> Verified
            </span>
            <?php if ($rejected_count > 0): ?>
                <span class="badge" style="background: rgba(220,38,38,0.1); color: #dc2626; padding: 4px 14px; border-radius: 30px;">
                    <i class="bi bi-x-circle me-1"></i> <?= $rejected_count ?> Rejected
                </span>
            <?php endif; ?>
            <span class="badge" style="background: var(--osmi-gray-100); color: var(--osmi-gray-500); padding: 4px 14px; border-radius: 30px;">
                <i class="bi bi-clock me-1"></i> <?= $total_required - $verified_count - $rejected_count - $uploaded_count ?> Missing
            </span>
            <!-- Buttons moved here -->
            <div class="d-flex gap-1 ms-2">
                <a href="applicant_documents.php?id=<?= $applicant_id ?>" class="btn btn-danger btn-sm">
                    <i class="bi bi-folder"></i> Manage Documents
                </a>
                <?php if (can('update_status')): ?>
                    <a href="update_status.php?id=<?= $applicant_id ?>" class="btn btn-warning btn-sm">
                        <i class="bi bi-arrow-right-circle"></i> Update Status
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="card-body-light">
        <!-- Progress bar -->
        <div class="mb-3">
            <div class="d-flex justify-content-between align-items-center mb-1">
                <span class="text-muted small">Completion Progress</span>
                <span class="fw-bold <?= $doc_percentage == 100 ? 'text-success' : ($doc_percentage >= 60 ? 'text-warning' : 'text-danger') ?>">
                    <?= $doc_percentage ?>%
                </span>
            </div>
            <div class="progress" style="height: 8px; border-radius: 30px; background: var(--osmi-gray-200);">
                <div class="progress-bar <?= $doc_percentage == 100 ? 'bg-success' : ($doc_percentage >= 60 ? 'bg-warning' : 'bg-danger') ?>"
                     style="width: <?= $doc_percentage ?>%; border-radius: 30px; transition: width 0.6s ease;">
                </div>
            </div>
        </div>

        <!-- Deployment readiness pill (buttons removed from here) -->
        <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
            <span class="deployment-pill <?= $can_deploy ? 'ready' : 'not-ready' ?>">
                <?php if ($can_deploy): ?>
                    <i class="bi bi-check-circle-fill"></i> Ready for Deployment
                <?php else: ?>
                    <i class="bi bi-x-circle-fill"></i> Not Ready
                    <span class="badge" style="background: #dc2626; color: #fff; margin-left: 4px;"><?= $total_required - $verified_count ?> missing</span>
                <?php endif; ?>
            </span>
        </div>

        <!-- Document checklist grid with equal height items -->
        <div class="row g-2">
            <?php foreach ($required_docs as $doc_key => $doc_info):
                $status = isset($doc_status_map[$doc_key]) ? $doc_status_map[$doc_key]['status'] : null;
                $expiry = isset($doc_status_map[$doc_key]) ? $doc_status_map[$doc_key]['expiry'] : null;

                if ($status == 'Verified') {
                    $status_text = 'Verified';
                    $badge_color = 'success';
                    $bg_color = 'rgba(5, 150, 105, 0.06)';
                    $border_color = '#059669';
                    $icon_color = '#059669';
                    $status_icon = 'bi-check-circle-fill';
                } elseif ($status == 'Rejected') {
                    $status_text = 'Rejected';
                    $badge_color = 'danger';
                    $bg_color = 'rgba(220, 38, 38, 0.06)';
                    $border_color = '#dc2626';
                    $icon_color = '#dc2626';
                    $status_icon = 'bi-x-circle-fill';
                } elseif ($status == 'Uploaded' || $status == 'Submitted' || $status == 'Pending') {
                    $status_text = 'Uploaded';
                    $badge_color = 'warning';
                    $bg_color = 'rgba(245, 158, 11, 0.06)';
                    $border_color = '#f59e0b';
                    $icon_color = '#f59e0b';
                    $status_icon = 'bi-clock-fill';
                } else {
                    $status_text = 'Missing';
                    $badge_color = 'secondary';
                    $bg_color = 'rgba(255, 255, 255, 0.02)';
                    $border_color = 'var(--osmi-gray-300)';
                    $icon_color = 'var(--osmi-gray-400)';
                    $status_icon = 'bi-circle';
                }

                $is_expiring = $expiry && $expiry != '0000-00-00' && strtotime($expiry) <= strtotime('+30 days') && strtotime($expiry) > time();
            ?>
                <div class="col-xl-3 col-lg-4 col-md-6 col-sm-6 d-flex">
                    <div class="doc-item w-100" style="border-color: <?= $border_color ?>; background: <?= $bg_color ?>; min-height: 48px;">
                        <div class="doc-icon" style="color: <?= $icon_color ?>;">
                            <i class="bi <?= $status_icon ?>"></i>
                        </div>
                        <div class="doc-label">
                            <i class="bi <?= $doc_info['icon'] ?> me-1"></i>
                            <?= $doc_info['label'] ?>
                            <?php if ($is_expiring): ?>
                                <span class="badge bg-warning text-dark ms-1" title="Expiring soon">⏳</span>
                            <?php endif; ?>
                        </div>
                        <span class="doc-badge bg-<?= $badge_color ?> text-white">
                            <?= $status_text ?>
                        </span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

        <!-- ========================================== -->
        <!-- STATUS HISTORY -->
        <!-- ========================================== -->
        <div class="card-light animate-fade-in animate-fade-in-d3">
            <div class="card-header-light">
                <span><i class="bi bi-clock-history header-icon"></i>Status History</span>
                <span class="badge" style="background: var(--osmi-gray-100); color: var(--osmi-gray-500); padding: 4px 14px; border-radius: 30px;">
                    <i class="bi bi-list me-1"></i> <?= $history_result->num_rows ?> Entries
                </span>
            </div>
            <div class="card-body-light">
                <div class="timeline-container">
                    <?php if ($history_result->num_rows > 0): ?>
                        <?php while ($history = $history_result->fetch_assoc()): ?>
                            <div class="timeline-item">
                                <div class="timeline-icon">
                                    <i class="bi bi-arrow-right-circle"></i>
                                </div>
                                <div class="timeline-content">
                                    <div class="timeline-status">
                                        <?= htmlspecialchars($history['status']) ?>
                                    </div>
                                    <?php if (!empty($history['notes'])): ?>
                                        <div class="timeline-notes">
                                            <i class="bi bi-chat-quote"></i>
                                            <?= htmlspecialchars($history['notes']) ?>
                                        </div>
                                    <?php endif; ?>
                                    <div class="timeline-meta">
                                        <span>
                                            <i class="bi bi-clock"></i>
                                            <?= date('M d, Y h:i A', strtotime($history['created_at'])) ?>
                                        </span>
                                        <span>
                                            <i class="bi bi-person"></i>
                                            <?= htmlspecialchars($history['updated_by_name'] ?? 'System') ?>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div class="text-center py-4 empty-state">
                            <i class="bi bi-inbox d-block mb-2"></i>
                            <h6>No status history</h6>
                            <p class="mb-0 small">No status updates recorded for this applicant.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- QUICK ACTIONS -->
        <!-- ========================================== -->
        <div class="card-light animate-fade-in animate-fade-in-d3">
            <div class="card-body-light">
                <div class="d-flex flex-wrap gap-3 justify-content-center">
                    <a href="applicant_documents.php?id=<?= $applicant_id ?>" class="btn btn-danger">
                        <i class="bi bi-folder"></i> Manage Documents
                    </a>
                    <?php if (can('update_status')): ?>
                        <a href="update_status.php?id=<?= $applicant_id ?>" class="btn btn-warning">
                            <i class="bi bi-arrow-right-circle"></i> Update Status
                        </a>
                    <?php endif; ?>
                    <a href="applicants.php" class="btn btn-outline-secondary">
                        <i class="bi bi-arrow-left"></i> Back to List
                    </a>
                    <?php if (isAdmin()): ?>
                        <button class="btn btn-outline-danger" onclick="confirmDelete()">
                            <i class="bi bi-trash"></i> Delete Applicant
                        </button>
                    <?php endif; ?>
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
            <span class="mx-2">|</span>
            <i class="bi bi-hash me-1"></i> <?= $applicant['unique_id'] ?>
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
        // CONFIRM DELETE
        // ==========================================
        function confirmDelete() {
            if (confirm('⚠️ Are you sure you want to delete this applicant? This action cannot be undone!')) {
                window.location.href = 'delete_applicant.php?id=<?= $applicant_id ?>&confirm=yes';
            }
        }

        // ==========================================
        // SIDEBAR TOGGLE (uses global toggleSidebar from sidebar)
        // ==========================================
        // No need to redefine, sidebar provides toggleSidebar()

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
            if (e.key === 'ArrowLeft' && !e.ctrlKey && !e.altKey) {
                const prevBtn = document.querySelector('.nav-arrows .btn-nav:not(.disabled)');
                if (prevBtn && prevBtn.href) {
                    window.location.href = prevBtn.href;
                }
            }
            if (e.key === 'ArrowRight' && !e.ctrlKey && !e.altKey) {
                const btns = document.querySelectorAll('.nav-arrows .btn-nav:not(.disabled)');
                if (btns.length > 1 && btns[1].href) {
                    window.location.href = btns[1].href;
                }
            }
            if (e.key === 'Escape') {
                // Close sidebar if open on mobile
                const sidebar = document.getElementById('appSidebar');
                if (window.innerWidth <= 992 && sidebar && sidebar.classList.contains('open')) {
                    closeSidebar();
                }
            }
        });
    </script>
</body>
</html>