<?php
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';
require_once '../includes/notification_functions.php';
require_once '../includes/mail_functions.php';

function getStatusBadgeClass($status) {
    $status = trim($status);
    $map = [
        'Applied' => 'badge-applied',
        'Initial Screening' => 'badge-screening',
        'Interview' => 'badge-screening',
        'Skill Assessment' => 'badge-screening',
        'For Medical' => 'badge-processing',
        'For Contract Signing' => 'badge-processing',
        'For OEC' => 'badge-processing',
        'For PDOS' => 'badge-processing',
        'For Visa' => 'badge-processing',
        'For Ticket' => 'badge-processing',
        'Ready for Deployment' => 'badge-ready',
        'Deployed' => 'badge-deployed',
        'Failed' => 'badge-failed',
        'Manpower Pooling' => 'badge-pooling',
        'Selected' => 'badge-selected',
        'Unselected' => 'badge-unselected',
        'Unfit' => 'badge-unfit',
        'Backout' => 'badge-backout',
    ];
    return $map[$status] ?? 'badge-default';
}

$conn = getConnection();
$applicant_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($applicant_id == 0) {
    header('Location: applicants.php');
    exit();
}

$app_query = $conn->prepare("SELECT * FROM applicants WHERE id = ?");
$app_query->bind_param('i', $applicant_id);
$app_query->execute();
$applicant = $app_query->get_result()->fetch_assoc();

if (!$applicant) {
    header('Location: applicants.php');
    exit();
}

$restricted_statuses = ['Unselected', 'Unfit', 'Manpower Pooling', 'Backout'];
$is_restricted = in_array($applicant['current_status'], $restricted_statuses);

$all_doc_types = [
    'CV', 'PSA', 'NBI', 'COE', 'Training', 'Diploma', 'EREG', 'PEOS', 'Passport_Photo',
    'Contract', 'DMW_Contract', 'Medical', 'OEC', 'SSS', 'PAGIBIG', 'PHILHEALTH',
    'PDOS', 'AMWA_Insurance', 'VISA', 'PTA', 
];
sort($all_doc_types);
$min_required = count($all_doc_types);

$check_columns = $conn->query("SHOW COLUMNS FROM applicant_documents LIKE 'rejection_reason'");
if ($check_columns->num_rows == 0) {
    $conn->query("ALTER TABLE applicant_documents ADD COLUMN rejection_reason TEXT DEFAULT NULL");
    $conn->query("ALTER TABLE applicant_documents ADD COLUMN rejected_at DATETIME DEFAULT NULL");
}

if (isset($_GET['action']) && $_GET['action'] === 'reject' && isset($_GET['doc_id'])) {
    $doc_id = intval($_GET['doc_id']);
    $reason = isset($_GET['reason']) ? $_GET['reason'] : 'No reason provided';
    
    $update = $conn->prepare("UPDATE applicant_documents SET status = 'Rejected', rejection_reason = ?, rejected_at = NOW() WHERE id = ?");
    $update->bind_param('si', $reason, $doc_id);
    
    if ($update->execute() && $update->affected_rows > 0) {
        logAudit($_SESSION['user_id'], 'UPDATE', 'applicant_documents', $doc_id, "Rejected document: $reason");
        
        $doc_info = $conn->prepare("SELECT doc_type FROM applicant_documents WHERE id = ?");
        $doc_info->bind_param('i', $doc_id);
        $doc_info->execute();
        $doc_type = $doc_info->get_result()->fetch_assoc()['doc_type'] ?? 'Document';
        
        createApplicantNotification(
            $applicant_id,
            'document',
            'Document Rejected',
            'Your ' . $doc_type . ' was rejected. Reason: ' . $reason,
            '../applicant_portal/documents.php'
        );
        
        require_once '../includes/mail_functions.php';
        $app_email_query = $conn->prepare("SELECT email, full_name FROM applicants WHERE id = ?");
        $app_email_query->bind_param('i', $applicant_id);
        $app_email_query->execute();
        $app_email_result = $app_email_query->get_result();
        if ($app_email_result->num_rows > 0) {
            $applicant_data = $app_email_result->fetch_assoc();
            sendDocumentRejectionEmail(
                $applicant_data['email'],
                $applicant_data['full_name'],
                $doc_type,
                $reason
            );
        }
        $app_email_query->close();
        
        $_SESSION['success_msg'] = "Document rejected successfully!";
    } else {
        $_SESSION['error_msg'] = "Error rejecting document: " . $conn->error;
    }
    header("Location: applicant_documents.php?id=$applicant_id");
    exit();
}

if (isset($_POST['bulk_verify']) && isset($_POST['doc_ids']) && is_array($_POST['doc_ids'])) {
    $doc_ids = array_map('intval', $_POST['doc_ids']);
    $success_count = 0;
    $doc_types = [];
    
    foreach ($doc_ids as $doc_id) {
        $update = $conn->prepare("UPDATE applicant_documents SET status = 'Verified', verified_by = ? WHERE id = ?");
        $update->bind_param('ii', $_SESSION['user_id'], $doc_id);
        
        if ($update->execute()) {
            $success_count++;
            logAudit($_SESSION['user_id'], 'UPDATE', 'applicant_documents', $doc_id, "Bulk verified document");
            
            $doc_info = $conn->prepare("SELECT doc_type FROM applicant_documents WHERE id = ?");
            $doc_info->bind_param('i', $doc_id);
            $doc_info->execute();
            $doc_type = $doc_info->get_result()->fetch_assoc()['doc_type'] ?? 'Document';
            $doc_types[] = $doc_type;
            $doc_info->close();
        }
    }
    
    if ($success_count > 0) {
        createAdminNotification(
            'document',
            'Document Verified for ' . $applicant['full_name'],
            $applicant['full_name'] . ' - Document verified by ' . $_SESSION['full_name'],
            '../admin/applicant_documents.php?id=' . $applicant_id
        );
        
        createApplicantNotification(
            $applicant_id,
            'document',
            'Documents Verified',
            $success_count . ' of your documents have been verified by HR.',
            '../applicant_portal/documents.php'
        );
        
        require_once '../includes/mail_functions.php';
        $app_email_query = $conn->prepare("SELECT email, full_name FROM applicants WHERE id = ?");
        $app_email_query->bind_param('i', $applicant_id);
        $app_email_query->execute();
        $app_email_result = $app_email_query->get_result();
        if ($app_email_result->num_rows > 0) {
            $applicant_data = $app_email_result->fetch_assoc();
            sendDocumentVerificationEmail(
                $applicant_data['email'],
                $applicant_data['full_name'],
                implode(', ', $doc_types) . ' (' . $success_count . ' documents)'
            );
        }
        $app_email_query->close();
        
        $_SESSION['success_msg'] = "$success_count document(s) verified successfully!";
    }
    header("Location: applicant_documents.php?id=$applicant_id");
    exit();
}

if (isset($_GET['action']) && isset($_GET['doc_id']) && $_GET['action'] !== 'reject') {
    $doc_id = intval($_GET['doc_id']);
    $action = $_GET['action'];
    
    if ($action === 'verify') {
        $update = $conn->prepare("UPDATE applicant_documents SET status = 'Verified', verified_by = ? WHERE id = ?");
        $update->bind_param('ii', $_SESSION['user_id'], $doc_id);
        
        if ($update->execute()) {  
            logAudit($_SESSION['user_id'], 'UPDATE', 'applicant_documents', $doc_id, "Verified document");
            $_SESSION['success_msg'] = "Document verified!";
            
            $doc_info = $conn->prepare("SELECT doc_type FROM applicant_documents WHERE id = ?");
            $doc_info->bind_param('i', $doc_id);
            $doc_info->execute();
            $doc_type = $doc_info->get_result()->fetch_assoc()['doc_type'] ?? 'Document';
            
            createApplicantNotification(
                $applicant_id,
                'document',
                'Document Verified',
                'Your ' . $doc_type . ' has been verified by HR.',
                '../applicant_portal/documents.php'
            );
            
            require_once '../includes/mail_functions.php';
            $app_email_query = $conn->prepare("SELECT email, full_name FROM applicants WHERE id = ?");
            $app_email_query->bind_param('i', $applicant_id);
            $app_email_query->execute();
            $app_email_result = $app_email_query->get_result();
            if ($app_email_result->num_rows > 0) {
                $applicant_data = $app_email_result->fetch_assoc();
                sendDocumentVerificationEmail(
                    $applicant_data['email'],
                    $applicant_data['full_name'],
                    $doc_type
                );
            }
            $app_email_query->close();
        }
    } elseif ($action === 'expire') {
        $update = $conn->prepare("UPDATE applicant_documents SET status = 'Expired' WHERE id = ?");
        $update->bind_param('i', $doc_id);
        
        if ($update->execute()) {
            logAudit($_SESSION['user_id'], 'UPDATE', 'applicant_documents', $doc_id, "Marked document as Expired");
            $_SESSION['success_msg'] = "Document marked as expired.";
        }
    } elseif ($action === 'delete' && isAdmin()) {
        $file_query = $conn->prepare("SELECT file_path FROM applicant_documents WHERE id = ?");
        $file_query->bind_param('i', $doc_id);
        $file_query->execute();
        $file_row = $file_query->get_result()->fetch_assoc();
        
        if ($file_row && file_exists($file_row['file_path'])) {
            unlink($file_row['file_path']);
        }
        
        $delete = $conn->prepare("DELETE FROM applicant_documents WHERE id = ?");
        $delete->bind_param('i', $doc_id);
        
        if ($delete->execute()) {
            logAudit($_SESSION['user_id'], 'DELETE', 'applicant_documents', $doc_id, "Deleted document");
            $_SESSION['success_msg'] = "Document deleted.";
        }
    } elseif ($action === 'reupload' && isset($_FILES['reupload_file'])) {
        $upload_dir = '../uploads/documents/';
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        
        $file = $_FILES['reupload_file'];
        $file_name = time() . '_' . basename($file['name']);
        $target_path = $upload_dir . $file_name;
        
        if (move_uploaded_file($file['tmp_name'], $target_path)) {
            $update = $conn->prepare("UPDATE applicant_documents SET file_path = ?, file_name = ?, status = 'Uploaded', uploaded_at = NOW() WHERE id = ?");
            $update->bind_param('ssi', $target_path, $file_name, $doc_id);
            
            if ($update->execute()) {
                logAudit($_SESSION['user_id'], 'UPDATE', 'applicant_documents', $doc_id, "Re-uploaded document");
                $_SESSION['success_msg'] = "Document re-uploaded successfully!";
                
                createApplicantNotification(
                    $applicant_id,
                    'document',
                    'Document Re-uploaded',
                    'You have successfully re-uploaded a document.',
                    '../applicant_portal/documents.php'
                );
            }
        }
    }
    header("Location: applicant_documents.php?id=$applicant_id");
    exit();
}

$success_msg = isset($_SESSION['success_msg']) ? $_SESSION['success_msg'] : '';
$error_msg = isset($_SESSION['error_msg']) ? $_SESSION['error_msg'] : '';
unset($_SESSION['success_msg'], $_SESSION['error_msg']);

$docs_query = $conn->prepare("SELECT * FROM applicant_documents WHERE applicant_id = ? ORDER BY uploaded_at DESC");
$docs_query->bind_param('i', $applicant_id);
$docs_query->execute();
$documents = $docs_query->get_result();

$doc_status_map = [];
$doc_file_map = [];
$doc_id_map = [];
$doc_reason_map = [];
$doc_expiry_map = [];

$doc_query = $conn->prepare("SELECT id, doc_type, status, file_name, expiry_date, rejection_reason FROM applicant_documents WHERE applicant_id = ?");
$doc_query->bind_param('i', $applicant_id);
$doc_query->execute();
$doc_result = $doc_query->get_result();

while ($doc = $doc_result->fetch_assoc()) {
    $doc_status_map[$doc['doc_type']] = $doc['status'];
    $doc_file_map[$doc['doc_type']] = $doc['file_name'];
    $doc_id_map[$doc['doc_type']] = $doc['id'];
    $doc_reason_map[$doc['doc_type']] = $doc['rejection_reason'];
    $doc_expiry_map[$doc['doc_type']] = $doc['expiry_date'];
}

$verified_count = 0;
foreach ($all_doc_types as $type) {
    if (isset($doc_status_map[$type]) && $doc_status_map[$type] == 'Verified') {
        $verified_count++;
    }
}

$percentage = ($min_required > 0) ? round(($verified_count / $min_required) * 100) : 0;
if ($percentage > 100) $percentage = 100;

$expiring_docs = [];
$expiring_query = $conn->prepare("
    SELECT doc_type, expiry_date, file_name 
    FROM applicant_documents 
    WHERE applicant_id = ? 
    AND expiry_date IS NOT NULL 
    AND expiry_date != '0000-00-00'
    AND expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)
    AND status != 'Expired'
");
$expiring_query->bind_param('i', $applicant_id);
$expiring_query->execute();
$expiring_result = $expiring_query->get_result();

while ($row = $expiring_result->fetch_assoc()) {
    $expiring_docs[] = $row;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Documents - <?= htmlspecialchars($applicant['full_name']) ?></title>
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
           CARDS
           ========================================================== */
        .card-light {
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-lg);
            overflow: hidden;
            box-shadow: var(--shadow-sm);
            transition: box-shadow 0.3s, border-color 0.3s;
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
           PAGE HEADER
           ========================================================== */
        .page-header-light {
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-lg);
            padding: 20px 28px;
            margin-bottom: 28px;
            box-shadow: var(--shadow-sm);
        }

        .page-header-light .applicant-name {
            font-weight: 800;
            color: var(--osmi-gray-800);
            letter-spacing: -0.3px;
        }
        .page-header-light .applicant-id {
            font-weight: 500;
            color: var(--osmi-gray-500);
            font-size: 0.85rem;
        }

        @media (max-width: 768px) {
            .page-header-light {
                padding: 16px 18px;
            }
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
           PROGRESS BAR
           ========================================================== */
        .completion-container {
            display: flex;
            align-items: center;
            gap: 14px;
        }
        .completion-container .progress {
            height: 8px;
            border-radius: 30px;
            background: var(--osmi-gray-200);
            flex-grow: 1;
            min-width: 100px;
            overflow: hidden;
        }
        .completion-container .progress-bar {
            border-radius: 30px;
            transition: width 0.8s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .completion-container .progress-label {
            font-weight: 700;
            font-size: 1rem;
            min-width: 46px;
        }
        .completion-container .count-label {
            font-size: 0.75rem;
            color: var(--osmi-gray-500);
            font-weight: 500;
        }

        /* ==========================================================
           CHECKLIST GRID
           ========================================================== */
        .checklist-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
            gap: 10px;
        }

        .checklist-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 10px 14px;
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-md);
            border-left: 4px solid var(--osmi-gray-400);
            transition: all 0.25s ease;
        }
        .checklist-item:hover {
            background: var(--osmi-gray-50);
            transform: translateX(4px);
            border-color: var(--osmi-gray-300);
        }
        .checklist-item .doc-info {
            flex: 1;
            min-width: 0;
        }
        .checklist-item .doc-name {
            font-size: 0.8rem;
            font-weight: 600;
            color: var(--osmi-gray-800);
        }
        .checklist-item .doc-status {
            font-size: 0.65rem;
            margin-top: 2px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 6px;
        }
        .checklist-item .doc-status .badge {
            font-size: 0.55rem;
            padding: 2px 10px;
            font-weight: 600;
        }
        .checklist-item .doc-actions {
            display: flex;
            gap: 3px;
            flex-shrink: 0;
            margin-left: 8px;
        }
        .checklist-item .doc-actions .btn {
            padding: 2px 6px;
            font-size: 0.6rem;
            border-radius: 6px;
        }
        .checklist-item.verified   { border-left-color: #059669; }
        .checklist-item.uploaded   { border-left-color: #f59e0b; }
        .checklist-item.missing    { border-left-color: var(--osmi-red); }
        .checklist-item.rejected   { border-left-color: var(--osmi-gray-400); }
        .checklist-item.expired    { border-left-color: #991b1b; }

        @media (max-width: 768px) {
            .checklist-grid {
                grid-template-columns: 1fr 1fr;
                gap: 6px;
            }
            .checklist-item .doc-name { font-size: 0.7rem; }
        }
        @media (max-width: 480px) {
            .checklist-grid { grid-template-columns: 1fr; }
        }

        /* ==========================================================
           TABLE
           ========================================================== */
        .table-light-premium {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.85rem;
        }

        .table-light-premium thead th {
            background: var(--osmi-gray-50);
            color: var(--osmi-gray-600);
            font-weight: 700;
            font-size: 0.65rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 12px 16px;
            border-bottom: 2px solid var(--osmi-gray-200);
            white-space: nowrap;
        }

        .table-light-premium tbody td {
            padding: 12px 16px;
            border-bottom: 1px solid var(--osmi-gray-100);
            color: var(--osmi-gray-700);
            vertical-align: middle;
        }

        .table-light-premium tbody tr {
            transition: background 0.2s ease;
        }
        .table-light-premium tbody tr:hover {
            background: var(--osmi-gray-50);
        }
        .table-light-premium tbody tr:last-child td {
            border-bottom: none;
        }

        .file-link {
            color: var(--osmi-blue);
            font-weight: 600;
            text-decoration: none;
            transition: color 0.2s ease;
        }
        .file-link:hover {
            color: var(--osmi-red);
            text-decoration: underline;
        }

        .checkbox-custom {
            width: 18px;
            height: 18px;
            accent-color: var(--osmi-red);
            cursor: pointer;
            background: #ffffff;
        }

        /* ==========================================================
           BUTTONS
           ========================================================== */
        .btn {
            border-radius: var(--radius-md);
            font-weight: 600;
            transition: all var(--transition);
            padding: 8px 20px;
            font-size: 0.82rem;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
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

        .btn-outline-success {
            border: 1.5px solid #059669;
            color: #059669;
            background: transparent;
        }
        .btn-outline-success:hover {
            background: #059669;
            color: #fff;
        }

        .btn-outline-warning {
            border: 1.5px solid #f59e0b;
            color: #f59e0b;
            background: transparent;
        }
        .btn-outline-warning:hover {
            background: #f59e0b;
            color: #fff;
        }

        .btn-outline-danger {
            border: 1.5px solid #dc2626;
            color: #dc2626;
            background: transparent;
        }
        .btn-outline-danger:hover {
            background: #dc2626;
            color: #fff;
        }

        .btn-outline-secondary {
            border: 1.5px solid var(--osmi-gray-200);
            color: var(--osmi-gray-600);
            background: transparent;
        }
        .btn-outline-secondary:hover {
            background: var(--osmi-gray-100);
            color: var(--osmi-gray-800);
            border-color: var(--osmi-gray-300);
        }

        .btn-outline-primary {
            border: 1.5px solid var(--osmi-red);
            color: var(--osmi-red);
            background: transparent;
        }
        .btn-outline-primary:hover {
            background: var(--osmi-red);
            color: #fff;
        }

        .btn-sm {
            padding: 4px 10px;
            font-size: 0.7rem;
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
           ALERTS
           ========================================================== */
        .alert-light {
            border-radius: var(--radius-md);
            border: 1px solid var(--osmi-gray-200);
            padding: 16px 20px;
            background: #ffffff;
            border-left: 4px solid transparent;
            box-shadow: var(--shadow-sm);
        }
        .alert-light.alert-success {
            border-left-color: #059669;
            background: #ecfdf5;
        }
        .alert-light.alert-danger {
            border-left-color: var(--osmi-red);
            background: #fef2f2;
        }
        .alert-light.alert-warning {
            border-left-color: #f59e0b;
            background: #fffbeb;
        }
        .alert-light .alert-icon { font-size: 1.4rem; }
        .alert-light.alert-success .alert-icon { color: #059669; }
        .alert-light.alert-danger .alert-icon { color: var(--osmi-red); }
        .alert-light.alert-warning .alert-icon { color: #f59e0b; }

        .alert-expiry {
            border-radius: var(--radius-md);
            border: 1px solid #fde68a;
            padding: 16px 20px;
            background: #fffbeb;
            border-left: 4px solid #f59e0b;
            color: var(--osmi-gray-700);
        }
        .alert-expiry strong { color: var(--osmi-gray-800); }
        .alert-expiry ul { color: var(--osmi-gray-600); }

        /* ==========================================================
           BULK ACTIONS
           ========================================================== */
        .bulk-actions {
            padding: 12px 20px;
            background: var(--osmi-gray-50);
            border-top: 1px solid var(--osmi-gray-200);
            display: none;
            flex-wrap: wrap;
            align-items: center;
            gap: 12px;
        }
        .bulk-actions.show { display: flex; }
        .bulk-actions .bulk-info {
            font-weight: 600;
            color: var(--osmi-gray-600);
            font-size: 0.85rem;
        }
        .bulk-actions .bulk-info span { color: var(--osmi-red); }

        /* ==========================================================
           MODALS
           ========================================================== */
        .modal-content {
            border-radius: var(--radius-lg);
            border: 1px solid var(--osmi-gray-200);
            background: #ffffff;
            box-shadow: var(--shadow-lg);
        }
        .modal-header {
            border-bottom: 1px solid var(--osmi-gray-200);
            padding: 18px 24px;
        }
        .modal-title {
            font-weight: 700;
            color: var(--osmi-gray-800);
        }
        .modal-body {
            padding: 20px 24px;
            color: var(--osmi-gray-700);
        }
        .modal-footer {
            border-top: 1px solid var(--osmi-gray-200);
            padding: 14px 24px;
        }
        .modal .btn-close {
            opacity: 0.6;
        }
        .modal .btn-close:hover { opacity: 1; }

        /* ==========================================================
           FORM ELEMENTS (for modals)
           ========================================================== */
        .form-label {
            font-weight: 600;
            font-size: 0.78rem;
            color: var(--osmi-gray-700);
            margin-bottom: 4px;
        }
        .form-label .text-danger { color: var(--osmi-red); }

        .form-control, .form-select {
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-md);
            padding: 10px 14px;
            font-size: 0.9rem;
            color: var(--osmi-gray-800);
            transition: all var(--transition);
        }
        .form-control::placeholder { color: var(--osmi-gray-400); }
        .form-control:focus, .form-select:focus {
            border-color: var(--osmi-blue);
            box-shadow: 0 0 0 4px rgba(10, 43, 94, 0.08);
            color: var(--osmi-gray-800);
        }
        .form-text {
            color: var(--osmi-gray-500);
            font-size: 0.7rem;
            margin-top: 4px;
        }

        /* ==========================================================
           EMPTY STATE
           ========================================================== */
        .empty-state i {
            color: var(--osmi-gray-300);
            font-size: 3rem;
        }
        .empty-state h5 {
            font-weight: 700;
            color: var(--osmi-gray-800);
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

        /* ==========================================================
           RESPONSIVE HELPERS
           ========================================================== */
        @media (max-width: 992px) {
            .page-header-light { padding: 16px 20px; }
            .card-header-light { flex-direction: column; align-items: stretch; }
            .card-body-light { padding: 14px 16px; }
        }

        @media (max-width: 768px) {
            .page-header-light .row > div { margin-bottom: 10px; }
            .completion-container { flex-wrap: wrap; gap: 8px; }
            .table-light-premium thead th { font-size: 0.55rem; padding: 8px 8px; }
            .table-light-premium tbody td { padding: 8px 8px; font-size: 0.7rem; }
            .bulk-actions { flex-direction: column; align-items: stretch; }
            .back-to-top { bottom: 16px; right: 16px; width: 38px; height: 38px; font-size: 1rem; }
        }

        @media (max-width: 480px) {
            .page-header-light .applicant-name { font-size: 1rem; }
            .table-light-premium thead th { font-size: 0.45rem; padding: 4px 4px; }
            .table-light-premium tbody td { padding: 4px 4px; font-size: 0.6rem; }
            .btn-sm { font-size: 0.55rem; padding: 2px 6px; }
        }
    </style>
</head>
<body>
    <?php include 'includes/sidebar.php'; ?>
    <?php include 'includes/topbar.php'; ?>

    <div class="main-content">
        <!-- Mobile top row -->
        <div class="d-flex justify-content-between align-items-center mb-3 d-lg-none">
            <button class="hamburger-toggle" onclick="toggleSidebar()">
                <i class="bi bi-list"></i>
            </button>
            <h5 class="mb-0 fw-bold text-osmi-gray-800">Document Management</h5>
            <a href="applicant_view.php?id=<?= $applicant_id ?>" class="btn-back">
                <i class="bi bi-arrow-left"></i> Back
            </a>
        </div>

        <!-- Alerts -->
        <?php if ($success_msg): ?>
            <div class="alert-light alert-success alert-dismissible fade show animate-fade-in" role="alert">
                <div class="d-flex align-items-center gap-3">
                    <i class="bi bi-check-circle-fill alert-icon"></i>
                    <span><?= $success_msg ?></span>
                    <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
                </div>
            </div>
        <?php endif; ?>
        <?php if ($error_msg): ?>
            <div class="alert-light alert-danger alert-dismissible fade show animate-fade-in" role="alert">
                <div class="d-flex align-items-center gap-3">
                    <i class="bi bi-exclamation-triangle-fill alert-icon"></i>
                    <span><?= $error_msg ?></span>
                    <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
                </div>
            </div>
        <?php endif; ?>

        <!-- Page Header -->
        <div class="page-header-light animate-fade-in">
            <div class="row align-items-center">
                <div class="col-md-7">
                    <div class="d-flex align-items-center gap-3 flex-wrap">
                        <div>
                            <h4 class="mb-0">
                                <i class="bi bi-folder text-danger me-2" style="color: var(--osmi-red) !important;"></i>
                                Documents of <span class="applicant-name"><?= htmlspecialchars($applicant['full_name']) ?></span>
                            </h4>
                            <div class="d-flex align-items-center gap-2 mt-1">
                                <span class="applicant-id"><i class="bi bi-hash"></i> <?= $applicant['unique_id'] ?></span>
                                <span class="badge-status <?= getStatusBadgeClass($applicant['current_status']) ?>">
                                    <?= $applicant['current_status'] ?>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-5 mt-3 mt-md-0">
                    <div class="completion-container">
                        <span class="fw-bold text-muted small text-uppercase">Progress</span>
                        <div class="progress">
                            <div class="progress-bar <?= $percentage == 100 ? 'bg-success' : ($percentage >= 60 ? 'bg-warning' : 'bg-danger') ?>"
                                style="width: <?= $percentage ?>%;">
                            </div>
                        </div>
                        <span class="progress-label <?= $percentage == 100 ? 'text-success' : ($percentage >= 60 ? 'text-warning' : 'text-danger') ?>">
                            <?= $percentage ?>%
                        </span>
                        <span class="count-label">
                            <?= $verified_count ?>/<?= $min_required ?>
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Expiring docs alert -->
        <?php if (!empty($expiring_docs)): ?>
            <div class="alert-expiry shadow-sm mb-4 animate-fade-in" role="alert">
                <div class="d-flex align-items-start gap-3">
                    <i class="bi bi-clock-history fs-3" style="color: #f59e0b;"></i>
                    <div>
                        <h6 class="mb-1 fw-bold">⚠️ Documents Expiring Soon</h6>
                        <ul class="mb-0 ps-3">
                            <?php foreach ($expiring_docs as $doc): ?>
                                <li>
                                    <strong><?= htmlspecialchars($doc['doc_type']) ?></strong>
                                    – expires on <?= date('M d, Y', strtotime($doc['expiry_date'])) ?>
                                    <span class="badge bg-warning text-dark ms-1">
                                        <?php
                                        $days = ceil((strtotime($doc['expiry_date']) - time()) / 86400);
                                        echo $days . ' day' . ($days > 1 ? 's' : '');
                                        ?>
                                    </span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <small class="text-muted">Please remind the applicant to renew these documents.</small>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Restricted status lock alert -->
        <?php if ($is_restricted): ?>
            <div class="alert-light alert-warning shadow-sm mb-4 animate-fade-in" role="alert">
                <div class="d-flex align-items-start gap-3">
                    <i class="bi bi-lock-fill alert-icon"></i>
                    <div>
                        <h6 class="fw-bold mb-1">🔒 Document Uploads Locked</h6>
                        <p class="mb-0 small">
                            This applicant's status is <strong><?= $applicant['current_status'] ?></strong>.
                            They cannot upload new documents at this time.
                        </p>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Document Status Checklist -->
        <div class="card-light animate-fade-in animate-fade-in-d1 mb-4">
            <div class="card-header-light">
                <div>
                    <i class="bi bi-check2-square header-icon"></i> Document Status
                </div>
                <span class="badge" style="background: rgba(201, 34, 44, 0.08); color: var(--osmi-red); padding: 4px 14px; border-radius: 30px; font-weight: 600;">
                    <i class="bi bi-check-circle me-1"></i> <?= $verified_count ?>/<?= $min_required ?> Verified
                </span>
            </div>
            <div class="card-body-light">
                <div class="checklist-grid">
                    <?php foreach ($all_doc_types as $doc_type):
                        $status = isset($doc_status_map[$doc_type]) ? $doc_status_map[$doc_type] : 'Missing';
                        $doc_id = isset($doc_id_map[$doc_type]) ? $doc_id_map[$doc_type] : 0;
                        $rejection_reason = isset($doc_reason_map[$doc_type]) ? $doc_reason_map[$doc_type] : '';
                        $expiry_date = isset($doc_expiry_map[$doc_type]) ? $doc_expiry_map[$doc_type] : '';

                        if ($status == 'Verified') {
                            $status_class = 'verified';
                            $status_icon = '<i class="bi bi-check-circle-fill text-success"></i>';
                            $status_text = 'Verified';
                            $badge_class = 'bg-success';
                        } elseif ($status == 'Rejected') {
                            $status_class = 'rejected';
                            $status_icon = '<i class="bi bi-x-circle-fill text-secondary"></i>';
                            $status_text = 'Rejected';
                            $badge_class = 'bg-secondary';
                        } elseif ($status == 'Expired') {
                            $status_class = 'expired';
                            $status_icon = '<i class="bi bi-clock-fill text-danger"></i>';
                            $status_text = 'Expired';
                            $badge_class = 'bg-danger';
                        } elseif ($status == 'Uploaded' || $status == 'Submitted' || $status == 'Pending') {
                            $status_class = 'uploaded';
                            $status_icon = '<i class="bi bi-clock text-warning"></i>';
                            $status_text = 'Pending';
                            $badge_class = 'bg-warning text-dark';
                        } else {
                            $status_class = 'missing';
                            $status_icon = '<i class="bi bi-x-circle-fill text-danger"></i>';
                            $status_text = 'Missing';
                            $badge_class = 'bg-danger';
                        }

                        $is_expiring = !empty($expiry_date) && $expiry_date != '0000-00-00' && strtotime($expiry_date) <= strtotime('+30 days') && strtotime($expiry_date) > time();
                    ?>
                        <div class="checklist-item <?= $status_class ?>">
                            <div class="doc-info">
                                <div class="doc-name">
                                    <?= htmlspecialchars($doc_type) ?>
                                    <?php if ($is_expiring): ?>
                                        <span class="badge bg-warning text-dark ms-1" title="Expiring soon">⏳</span>
                                    <?php endif; ?>
                                </div>
                                <div class="doc-status">
                                    <?= $status_icon ?>
                                    <span class="badge <?= $badge_class ?>"><?= $status_text ?></span>
                                    <?php if ($status == 'Rejected' && !empty($rejection_reason)): ?>
                                        <span class="text-muted small d-block mt-1">
                                            <i class="bi bi-info-circle"></i> <?= htmlspecialchars($rejection_reason) ?>
                                        </span>
                                    <?php endif; ?>
                                    <?php if ($is_expiring): ?>
                                        <span class="text-muted small d-block mt-1">
                                            <i class="bi bi-calendar"></i> Expires: <?= date('M d, Y', strtotime($expiry_date)) ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php if ($doc_id > 0 && !$is_restricted && $status != 'Verified' && $status != 'Rejected' && $status != 'Expired'): ?>
                                <div class="doc-actions">
                                    <a href="?id=<?= $applicant_id ?>&action=verify&doc_id=<?= $doc_id ?>"
                                        class="btn btn-outline-success btn-sm"
                                        onclick="return confirm('Verify this document?')"
                                        title="Verify Document">
                                        <i class="bi bi-check-circle"></i>
                                    </a>
                                    <button class="btn btn-outline-secondary btn-sm"
                                            onclick="openRejectModal(<?= $doc_id ?>, '<?= addslashes($doc_type) ?>')"
                                            title="Reject Document">
                                        <i class="bi bi-x-circle"></i>
                                    </button>
                                    <?php if (isAdmin()): ?>
                                        <a href="?id=<?= $applicant_id ?>&action=delete&doc_id=<?= $doc_id ?>"
                                            class="btn btn-outline-danger btn-sm"
                                            onclick="return confirm('Delete this document permanently?')"
                                            title="Delete Document">
                                            <i class="bi bi-trash"></i>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            <?php elseif ($doc_id > 0 && $status == 'Rejected' && !$is_restricted): ?>
                                <div class="doc-actions">
                                    <button class="btn btn-outline-primary btn-sm"
                                            onclick="openReuploadModal(<?= $doc_id ?>, '<?= addslashes($doc_type) ?>')"
                                            title="Re-upload Document">
                                        <i class="bi bi-arrow-up-circle"></i>
                                    </button>
                                </div>
                            <?php elseif ($doc_id > 0 && $is_restricted): ?>
                                <div class="doc-actions">
                                    <span class="badge" style="background: var(--osmi-gray-100); color: var(--osmi-gray-500);"><i class="bi bi-lock"></i> Locked</span>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- Uploaded Documents Table -->
        <div class="card-light animate-fade-in animate-fade-in-d2">
            <div class="card-header-light">
                <div>
                    <i class="bi bi-list-check header-icon"></i> Uploaded Documents
                </div>
                <span class="badge" style="background: var(--osmi-gray-100); color: var(--osmi-gray-600); padding: 4px 14px; border-radius: 30px; font-weight: 500;">
                    <i class="bi bi-file-earmark me-1"></i> <?= $documents->num_rows ?> Document(s)
                </span>
            </div>
            <div class="card-body-light p-0">
                <form method="POST" id="bulkForm">
                    <div class="table-responsive">
                        <table class="table-light-premium">
                            <thead>
                                <tr>
                                    <th style="width: 40px;">
                                        <input type="checkbox" class="checkbox-custom" id="selectAll" onclick="toggleAllCheckboxes()">
                                    </th>
                                    <th>Type</th>
                                    <th>File Name</th>
                                    <th>Status</th>
                                    <th>Expiry</th>
                                    <th>Uploaded</th>
                                    <th class="text-center" style="min-width: 180px;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($documents->num_rows > 0): ?>
                                    <?php while($doc = $documents->fetch_assoc()):
                                        $is_verified = ($doc['status'] == 'Verified');
                                        $can_verify = ($doc['status'] != 'Verified' && $doc['status'] != 'Rejected');
                                        $is_rejected = ($doc['status'] == 'Rejected');
                                        $is_expired = ($doc['status'] == 'Expired');

                                        $badge_color = 'secondary';
                                        if ($doc['status'] == 'Verified') $badge_color = 'success';
                                        elseif ($doc['status'] == 'Expired') $badge_color = 'danger';
                                        elseif ($doc['status'] == 'Rejected') $badge_color = 'secondary';
                                        elseif ($doc['status'] == 'Uploaded' || $doc['status'] == 'Submitted' || $doc['status'] == 'Pending') $badge_color = 'warning';
                                    ?>
                                        <tr>
                                            <td>
                                                <?php if ($can_verify && !$is_restricted): ?>
                                                    <input type="checkbox" class="checkbox-custom doc-checkbox" name="doc_ids[]" value="<?= $doc['id'] ?>">
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge" style="background: var(--osmi-gray-100); color: var(--osmi-gray-600); border: 1px solid var(--osmi-gray-200);">
                                                    <?= htmlspecialchars($doc['doc_type']) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if (!empty($doc['file_path'])): ?>
                                                    <a href="<?= $doc['file_path'] ?>" target="_blank" class="file-link">
                                                        <i class="bi bi-file-earmark"></i> <?= htmlspecialchars($doc['file_name']) ?>
                                                    </a>
                                                <?php else: ?>
                                                    <span class="text-muted">No file</span>
                                                <?php endif; ?>
                                                <?php if ($is_rejected && !empty($doc['rejection_reason'])): ?>
                                                    <br><small class="text-muted"><i class="bi bi-info-circle"></i> <?= htmlspecialchars($doc['rejection_reason']) ?></small>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?= $badge_color ?>"><?= $doc['status'] ?></span>
                                            </td>
                                            <td>
                                                <?php if (!empty($doc['expiry_date']) && $doc['expiry_date'] != '0000-00-00'): ?>
                                                    <?= date('M d, Y', strtotime($doc['expiry_date'])) ?>
                                                    <?php if (strtotime($doc['expiry_date']) <= strtotime('+30 days') && strtotime($doc['expiry_date']) > time()): ?>
                                                        <span class="badge bg-warning text-dark ms-1">Soon</span>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <span class="text-muted">N/A</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div style="font-size: 0.65rem; color: var(--osmi-gray-500);">
                                                    <i class="bi bi-calendar3 me-1"></i>
                                                    <?= date('M d, Y', strtotime($doc['uploaded_at'])) ?>
                                                </div>
                                            </td>
                                            <td class="text-center">
                                                <?php if ($is_restricted): ?>
                                                    <span class="badge" style="background: var(--osmi-gray-100); color: var(--osmi-gray-500);"><i class="bi bi-lock"></i> Locked</span>
                                                <?php else: ?>
                                                    <div class="d-flex flex-wrap gap-1 justify-content-center">
                                                        <?php if ($can_verify): ?>
                                                            <a href="?id=<?= $applicant_id ?>&action=verify&doc_id=<?= $doc['id'] ?>"
                                                               class="btn btn-outline-success btn-sm"
                                                               onclick="return confirm('Verify this document?')"
                                                               title="Verify Document">
                                                                <i class="bi bi-check-circle"></i>
                                                            </a>
                                                            <button type="button" class="btn btn-outline-secondary btn-sm"
                                                                    onclick="openRejectModal(<?= $doc['id'] ?>, '<?= addslashes($doc['doc_type']) ?>')"
                                                                    title="Reject Document">
                                                                <i class="bi bi-x-circle"></i>
                                                            </button>
                                                        <?php endif; ?>
                                                        <?php if ($is_rejected): ?>
                                                            <button type="button" class="btn btn-outline-primary btn-sm"
                                                                    onclick="openReuploadModal(<?= $doc['id'] ?>, '<?= addslashes($doc['doc_type']) ?>')"
                                                                    title="Re-upload Document">
                                                                <i class="bi bi-arrow-up-circle"></i>
                                                            </button>
                                                        <?php endif; ?>
                                                        <?php if ($doc['status'] != 'Expired' && $doc['status'] != 'Rejected'): ?>
                                                            <a href="?id=<?= $applicant_id ?>&action=expire&doc_id=<?= $doc['id'] ?>"
                                                               class="btn btn-outline-warning btn-sm"
                                                               onclick="return confirm('Mark this document as expired?')"
                                                               title="Mark as Expired">
                                                                <i class="bi bi-clock"></i>
                                                            </a>
                                                        <?php endif; ?>
                                                        <?php if (isAdmin()): ?>
                                                            <a href="?id=<?= $applicant_id ?>&action=delete&doc_id=<?= $doc['id'] ?>"
                                                               class="btn btn-outline-danger btn-sm"
                                                               onclick="return confirm('Delete this document permanently?')"
                                                               title="Delete Document">
                                                                <i class="bi bi-trash"></i>
                                                            </a>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="7" class="text-center py-5 empty-state">
                                            <i class="bi bi-inbox d-block mb-3"></i>
                                            <h5>No documents uploaded</h5>
                                            <p>This applicant hasn't uploaded any documents yet.</p>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if ($documents->num_rows > 0 && !$is_restricted): ?>
                        <div class="bulk-actions show" id="bulkActions">
                            <span class="bulk-info">
                                <i class="bi bi-check2-square"></i>
                                <span id="selectedCount">0</span> selected
                            </span>
                            <button type="submit" name="bulk_verify" class="btn btn-success btn-sm" onclick="return confirm('Verify selected documents?')">
                                <i class="bi bi-check-all"></i> Verify Selected
                            </button>
                            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="deselectAll()">
                                <i class="bi bi-x-circle"></i> Deselect All
                            </button>
                        </div>
                    <?php endif; ?>
                </form>
            </div>
        </div>

        <!-- Footer actions -->
        <div class="mt-3">
            <a href="applicant_view.php?id=<?= $applicant_id ?>" class="btn-back">
                <i class="bi bi-arrow-left"></i> Back to Applicant Profile
            </a>
        </div>

        <div class="text-center text-muted small mt-4 pt-3 border-top" style="color: var(--osmi-gray-500) !important; border-color: var(--osmi-gray-200) !important;">
            <i class="bi bi-clock me-1"></i> Page loaded: <?= date('Y-m-d H:i:s') ?>
            <span class="mx-2">|</span>
            <i class="bi bi-person-check me-1"></i> <?= htmlspecialchars($applicant['full_name']) ?> (<?= $applicant['unique_id'] ?>)
        </div>
    </div>

    <!-- Reject Modal -->
    <div class="modal fade" id="rejectModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-x-circle text-danger me-2" style="color: var(--osmi-red) !important;"></i>Reject Document
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-3">Please provide a reason for rejecting this document. The applicant will be notified.</p>
                    <form id="rejectForm" method="GET">
                        <input type="hidden" name="id" value="<?= $applicant_id ?>">
                        <input type="hidden" name="doc_id" id="rejectDocId" value="">
                        <input type="hidden" name="action" value="reject">
                        <div class="mb-3">
                            <label class="form-label"><i class="bi bi-chat-text me-1"></i> Rejection Reason <span class="text-danger">*</span></label>
                            <textarea name="reason" id="rejectReason" class="form-control" rows="3"
                                      placeholder="Explain why this document is being rejected..." required></textarea>
                            <div class="form-text">This reason will be sent to the applicant via email and notification.</div>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-danger" onclick="submitReject()">
                        <i class="bi bi-x-circle"></i> Reject Document
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Re-upload Modal -->
    <div class="modal fade" id="reuploadModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-arrow-up-circle text-primary me-2" style="color: var(--osmi-red) !important;"></i>Re-upload Document
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" enctype="multipart/form-data" id="reuploadForm">
                    <div class="modal-body">
                        <p>Upload a corrected file for the rejected document.</p>
                        <input type="hidden" name="doc_id" id="reuploadDocId" value="">
                        <div class="mb-3">
                            <label class="form-label"><i class="bi bi-file-earmark me-1"></i> Select New File <span class="text-danger">*</span></label>
                            <input type="file" name="reupload_file" class="form-control" accept=".pdf,.jpg,.jpeg,.png" required>
                            <div class="form-text">PDF, JPG, PNG (max 5MB)</div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-upload"></i> Upload
                        </button>
                    </div>
                </form>
            </div>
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

        // Sidebar toggle - uses global toggleSidebar() from sidebar
        // No need to redefine

        const backToTopBtn = document.getElementById('backToTop');
        window.addEventListener('scroll', function() {
            if (backToTopBtn) {
                backToTopBtn.style.display = window.scrollY > 400 ? 'flex' : 'none';
            }
        });

        function toggleAllCheckboxes() {
            const selectAll = document.getElementById('selectAll');
            const checkboxes = document.querySelectorAll('.doc-checkbox');
            checkboxes.forEach(cb => cb.checked = selectAll.checked);
            updateSelectedCount();
        }

        document.addEventListener('change', function(e) {
            if (e.target.classList.contains('doc-checkbox')) {
                updateSelectedCount();
            }
        });

        function updateSelectedCount() {
            const checkboxes = document.querySelectorAll('.doc-checkbox:checked');
            const count = checkboxes.length;
            const selectedCount = document.getElementById('selectedCount');
            if (selectedCount) {
                selectedCount.textContent = count;
            }
        }

        function deselectAll() {
            document.querySelectorAll('.doc-checkbox').forEach(cb => cb.checked = false);
            const selectAll = document.getElementById('selectAll');
            if (selectAll) selectAll.checked = false;
            updateSelectedCount();
        }

        let rejectModal = null;
        let reuploadModal = null;

        function openRejectModal(docId, docType) {
            document.getElementById('rejectDocId').value = docId;
            document.getElementById('rejectReason').value = '';
            const titleEl = document.querySelector('#rejectModal .modal-title');
            if (titleEl) {
                titleEl.innerHTML = '<i class="bi bi-x-circle text-danger me-2" style="color: var(--osmi-red) !important;"></i>Reject ' + docType;
            }
            if (!rejectModal) {
                rejectModal = new bootstrap.Modal(document.getElementById('rejectModal'));
            }
            rejectModal.show();
        }

        function submitReject() {
            const reason = document.getElementById('rejectReason').value.trim();
            if (!reason) {
                alert('Please provide a reason for rejecting this document.');
                document.getElementById('rejectReason').focus();
                return;
            }
            const docId = document.getElementById('rejectDocId').value;
            const url = '?id=<?= $applicant_id ?>&action=reject&doc_id=' + docId + '&reason=' + encodeURIComponent(reason);
            window.location.href = url;
        }

        function openReuploadModal(docId, docType) {
            document.getElementById('reuploadDocId').value = docId;
            document.getElementById('reuploadForm').action = '?id=<?= $applicant_id ?>&action=reupload&doc_id=' + docId;
            const titleEl = document.querySelector('#reuploadModal .modal-title');
            if (titleEl) {
                titleEl.innerHTML = '<i class="bi bi-arrow-up-circle text-primary me-2" style="color: var(--osmi-red) !important;"></i>Re-upload ' + docType;
            }
            document.querySelector('#reuploadForm input[type="file"]').value = '';
            if (!reuploadModal) {
                reuploadModal = new bootstrap.Modal(document.getElementById('reuploadModal'));
            }
            reuploadModal.show();
        }

        document.addEventListener('DOMContentLoaded', function() {
            const alerts = document.querySelectorAll('.alert-light');
            alerts.forEach(alert => {
                const closeBtn = alert.querySelector('.btn-close');
                if (closeBtn) {
                    setTimeout(() => { closeBtn.click(); }, 8000);
                }
            });
            updateSelectedCount();
        });

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                if (rejectModal) rejectModal.hide();
                if (reuploadModal) reuploadModal.hide();
            }
        });
    </script>
</body>
</html>