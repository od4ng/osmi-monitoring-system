<?php
// ==========================================
// INCLUDES
// ==========================================
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';
require_once '../includes/offline_helper.php';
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
// CHECK IF APPLICANT CAN ACCESS DOCUMENTS
// ==========================================
$status_check = $conn->prepare("SELECT current_status FROM applicants WHERE id = ?");
$status_check->bind_param('i', $applicant_id);
$status_check->execute();
$applicant_status = $status_check->get_result()->fetch_assoc()['current_status'];

if (!canAccessDocuments($applicant_status)) {
    $_SESSION['error_msg'] = "You cannot access documents because your application status is '$applicant_status'. Please contact HR for more information.";
    header('Location: index.php');
    exit();
}

// ==========================================
// HANDLE DOCUMENT DELETE
// ==========================================
if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['doc_id'])) {
    $doc_id = intval($_GET['doc_id']);
    $check = $conn->prepare("SELECT status, file_path FROM applicant_documents WHERE id = ? AND applicant_id = ?");
    $check->bind_param('ii', $doc_id, $applicant_id);
    $check->execute();
    $result = $check->get_result();
    
    if ($result->num_rows > 0) {
        $doc = $result->fetch_assoc();
        if ($doc['status'] !== 'Verified') {
            if (file_exists($doc['file_path'])) {
                unlink($doc['file_path']);
            }
            $delete = $conn->prepare("DELETE FROM applicant_documents WHERE id = ?");
            $delete->bind_param('i', $doc_id);
            if ($delete->execute()) {
                $_SESSION['flash_success'] = "Document deleted successfully.";
            }
        } else {
            $_SESSION['flash_error'] = "Cannot delete a verified document.";
        }
    }
    header("Location: documents.php");
    exit();
}

// ==========================================
// DEFINE REQUIRED DOCUMENT TYPES
// ==========================================
$document_types = [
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
    'PTA' => 'PTA / Ticket',
    
];

// ==========================================
// FETCH EXISTING UPLOADED DOCUMENTS
// ==========================================
$existing_docs_query = $conn->prepare("SELECT doc_type, file_name, file_path, status, id, rejection_reason, uploaded_at FROM applicant_documents WHERE applicant_id = ?");
$existing_docs_query->bind_param('i', $applicant_id);
$existing_docs_query->execute();
$existing_docs_result = $existing_docs_query->get_result();

$uploaded_types = [];
$doc_file_info = [];
$doc_status_map = [];
$doc_id_map = [];
$doc_rejection_reason = [];
$doc_uploaded_at = [];
while ($row = $existing_docs_result->fetch_assoc()) {
    $uploaded_types[] = $row['doc_type'];
    $doc_file_info[$row['doc_type']] = ['file_name' => $row['file_name'], 'file_path' => $row['file_path']];
    $doc_status_map[$row['doc_type']] = $row['status'];
    $doc_id_map[$row['doc_type']] = $row['id'];
    $doc_rejection_reason[$row['doc_type']] = $row['rejection_reason'];
    $doc_uploaded_at[$row['doc_type']] = $row['uploaded_at'];
}

// ==========================================
// HANDLE FILE UPLOADS
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_docs'])) {
    $upload_count = 0;
    $error_msgs = [];
    $offline_mode = !isOnline();

    foreach ($_FILES['doc_files']['name'] as $doc_type => $file_name) {
        if (empty($file_name)) continue;

        $file_tmp = $_FILES['doc_files']['tmp_name'][$doc_type];
        $file_size = $_FILES['doc_files']['size'][$doc_type];
        $file_type = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
        $allowed_types = ['pdf', 'jpg', 'jpeg', 'png'];

        if (!in_array($file_type, $allowed_types)) {
            $error_msgs[] = "Invalid file type for {$document_types[$doc_type]}. Only PDF, JPG, PNG allowed.";
            continue;
        }
        if ($file_size > 5000000) {
            $error_msgs[] = "File too large for {$document_types[$doc_type]}. Max 5MB.";
            continue;
        }

        $existing_id = isset($doc_id_map[$doc_type]) ? $doc_id_map[$doc_type] : 0;
        $existing_status = isset($doc_status_map[$doc_type]) ? $doc_status_map[$doc_type] : null;

        if ($offline_mode) {
            // OFFLINE MODE: Store file and queue sync action
            $target_dir = "../assets/uploads/offline/";
            if (!file_exists($target_dir)) {
                mkdir($target_dir, 0777, true);
            }
            $offline_filename = time() . "_" . basename($file_name);
            $target_file = $target_dir . $offline_filename;

            if (move_uploaded_file($file_tmp, $target_file)) {
                if ($existing_id > 0) {
                    $data = [
                        'id' => $existing_id,
                        'applicant_id' => $applicant_id,
                        'doc_type' => $doc_type,
                        'file_name' => $file_name,
                        'offline_file_path' => $target_file,
                        'expiry_date' => null,
                        'status' => 'Uploaded',
                        'rejection_reason' => null,
                        'rejected_at' => null
                    ];
                    $result = storeOfflineAction('update_document', 'applicant_documents', $existing_id, $data);
                } else {
                    $data = [
                        'applicant_id' => $applicant_id,
                        'doc_type' => $doc_type,
                        'file_name' => $file_name,
                        'offline_file_path' => $target_file,
                        'expiry_date' => null,
                        'status' => 'Uploaded'
                    ];
                    $result = storeOfflineAction('insert_document', 'applicant_documents', 0, $data);
                }
                if ($result) {
                    $upload_count++;
                } else {
                    $error_msgs[] = "Failed to save {$document_types[$doc_type]} offline.";
                }
            } else {
                $error_msgs[] = "Failed to save {$document_types[$doc_type]} file.";
            }
        } else {
            // ONLINE MODE: Upload directly
            $target_dir = "../assets/uploads/";
            if (!file_exists($target_dir)) {
                mkdir($target_dir, 0777, true);
            }
            $file_name_db = time() . "_" . basename($file_name);
            $target_file = $target_dir . $file_name_db;

            if (move_uploaded_file($file_tmp, $target_file)) {
                if ($existing_id > 0) {
                    $update_sql = $conn->prepare("UPDATE applicant_documents SET 
                        file_name = ?,
                        file_path = ?,
                        status = 'Uploaded',
                        rejection_reason = NULL,
                        rejected_at = NULL,
                        uploaded_at = NOW()
                    WHERE id = ?");
                    $update_sql->bind_param('ssi', $file_name_db, $target_file, $existing_id);
                    
                    if ($update_sql->execute()) {
                        $upload_count++;
                        createAdminNotification(
                            'document',
                            'Document Re-uploaded by ' . $_SESSION['full_name'],
                            $_SESSION['full_name'] . ' re-uploaded ' . $doc_type . ' (was rejected)',
                            '../admin/applicant_documents.php?id=' . $applicant_id
                        );
                    } else {
                        $error_msgs[] = "Database error updating {$document_types[$doc_type]}.";
                    }
                } else {
                    $insert = $conn->prepare("INSERT INTO applicant_documents (applicant_id, doc_type, file_name, file_path, expiry_date, status) VALUES (?, ?, ?, ?, ?, 'Uploaded')");
                    $expiry_date = null;
                    $insert->bind_param("issss", $applicant_id, $doc_type, $file_name_db, $target_file, $expiry_date);
                    
                    if ($insert->execute()) {
                        $upload_count++;
                        createAdminNotification(
                            'document',
                            'Document Uploaded by ' . $_SESSION['full_name'],
                            $_SESSION['full_name'] . ' uploaded ' . $doc_type,
                            '../admin/applicant_documents.php?id=' . $applicant_id
                        );
                    } else {
                        $error_msgs[] = "Database error for {$document_types[$doc_type]}.";
                    }
                }
            } else {
                $error_msgs[] = "Failed to upload {$document_types[$doc_type]}.";
            }
        }
    }

    // Prepare flash messages
    if ($upload_count > 0) {
        $success_msg = "$upload_count document(s) uploaded successfully!";
        if ($offline_mode) {
            $success_msg .= " (Offline mode - will sync when online)";
        }
        $_SESSION['flash_success'] = $success_msg;
    }
    if (!empty($error_msgs)) {
        $_SESSION['flash_error'] = implode('<br>', $error_msgs);
    }

    // Redirect to avoid resubmission on refresh (PRG pattern)
    header("Location: documents.php");
    exit();
}

// ==========================================
// RETRIEVE FLASH MESSAGES FROM SESSION
// ==========================================
$success_msg = $_SESSION['flash_success'] ?? '';
$error_msg = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

// ==========================================
// REFRESH DATA AFTER REDIRECT
// ==========================================
// Re-fetch documents (in case of any updates after redirect)
$existing_docs_query = $conn->prepare("SELECT doc_type, file_name, file_path, status, id, rejection_reason, uploaded_at FROM applicant_documents WHERE applicant_id = ?");
$existing_docs_query->bind_param('i', $applicant_id);
$existing_docs_query->execute();
$existing_docs_result = $existing_docs_query->get_result();

$uploaded_types = [];
$doc_file_info = [];
$doc_status_map = [];
$doc_id_map = [];
$doc_rejection_reason = [];
$doc_uploaded_at = [];
while ($row = $existing_docs_result->fetch_assoc()) {
    $uploaded_types[] = $row['doc_type'];
    $doc_file_info[$row['doc_type']] = ['file_name' => $row['file_name'], 'file_path' => $row['file_path']];
    $doc_status_map[$row['doc_type']] = $row['status'];
    $doc_id_map[$row['doc_type']] = $row['id'];
    $doc_rejection_reason[$row['doc_type']] = $row['rejection_reason'];
    $doc_uploaded_at[$row['doc_type']] = $row['uploaded_at'];
}

// Calculate completion
$required_count = count($document_types);
$uploaded_count = count($uploaded_types);
$completion = round(($uploaded_count / $required_count) * 100);

// Get last upload time
$last_upload_query = $conn->prepare("SELECT MAX(uploaded_at) as last FROM applicant_documents WHERE applicant_id = ?");
$last_upload_query->bind_param('i', $applicant_id);
$last_upload_query->execute();
$last_upload = $last_upload_query->get_result()->fetch_assoc();
$last_upload_time = $last_upload['last'] ? date('M d, Y h:i A', strtotime($last_upload['last'])) : 'Never';

// Fetch applicant info for profile picture
$app_query = $conn->prepare("SELECT full_name, unique_id, profile_picture, current_status FROM applicants WHERE id = ?");
$app_query->bind_param('i', $applicant_id);
$app_query->execute();
$applicant_info = $app_query->get_result()->fetch_assoc();

// Get total uploaded documents count
$total_docs = count($uploaded_types);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Documents - OSMI Applicant Portal</title>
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
           PROFILE IMAGE
           ========================================================== */
        .profile-img {
            width: 100px;
            height: 100px;
            object-fit: cover;
            border-radius: 50%;
            border: 3px solid var(--osmi-red);
            box-shadow: 0 4px 16px rgba(201, 34, 44, 0.12);
            transition: transform 0.3s ease;
        }
        .profile-img:hover {
            transform: scale(1.03);
        }

        .profile-placeholder {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--osmi-blue), var(--osmi-blue-light));
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2.5rem;
            color: #fff;
            border: 3px solid var(--osmi-red);
            margin: 0 auto;
            box-shadow: 0 4px 16px rgba(201, 34, 44, 0.12);
            transition: transform 0.3s ease;
        }
        .profile-placeholder:hover {
            transform: scale(1.03);
        }

        @media (max-width: 768px) {
            .profile-img, .profile-placeholder {
                width: 72px;
                height: 72px;
                font-size: 1.8rem;
            }
        }
        @media (max-width: 480px) {
            .profile-img, .profile-placeholder {
                width: 56px;
                height: 56px;
                font-size: 1.4rem;
            }
        }

        /* ==========================================================
           PROGRESS BAR - FIXED
           ========================================================== */
        .progress {
            height: 10px;
            background: var(--osmi-gray-200);
            border-radius: 30px;
            overflow: hidden;
            position: relative;
        }
        .progress .progress-bar {
            border-radius: 30px;
            transition: width 0.6s ease;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
        }
        .progress .progress-text {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            font-size: 0.6rem;
            font-weight: 700;
            white-space: nowrap;
        }

        /* ==========================================================
           UPLOAD GRID
           ========================================================== */
        .upload-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 10px;
        }

        .upload-item {
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-md);
            padding: 10px 12px;
            transition: all 0.2s ease;
            background: #ffffff;
        }
        .upload-item:hover {
            background: var(--osmi-gray-50);
            border-color: var(--osmi-gray-300);
        }

        .upload-item .doc-label {
            font-weight: 600;
            font-size: 0.78rem;
            color: var(--osmi-gray-800);
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 4px;
        }

        .upload-item .status-badge {
            font-size: 0.55rem;
            padding: 2px 10px;
            border-radius: 20px;
            font-weight: 600;
            white-space: nowrap;
        }
        .upload-item .status-badge.verified {
            background: rgba(5, 150, 105, 0.1);
            color: #059669;
        }
        .upload-item .status-badge.uploaded {
            background: rgba(10, 43, 94, 0.08);
            color: var(--osmi-blue);
        }
        .upload-item .status-badge.rejected {
            background: rgba(148, 163, 184, 0.1);
            color: var(--osmi-gray-500);
        }
        .upload-item .status-badge.expired {
            background: rgba(220, 38, 38, 0.1);
            color: #dc2626;
        }
        .upload-item .status-badge.pending {
            background: var(--osmi-gray-100);
            color: var(--osmi-gray-500);
        }

        .upload-item .file-name-display {
            font-size: 0.65rem;
            color: var(--osmi-gray-500);
            margin-top: 2px;
            word-break: break-all;
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 4px;
        }
        .upload-item .file-name-display i {
            color: var(--osmi-gray-400);
        }

        .upload-item .rejection-reason {
            font-size: 0.6rem;
            color: #dc2626;
            margin-top: 2px;
        }

        .upload-item .form-control-sm {
            border-radius: var(--radius-md);
            border: 1px solid var(--osmi-gray-200);
            background: #ffffff;
            padding: 4px 8px;
            font-size: 0.7rem;
            color: var(--osmi-gray-800);
            margin-top: 4px;
            transition: all var(--transition);
        }
        .upload-item .form-control-sm:focus {
            border-color: var(--osmi-blue);
            box-shadow: 0 0 0 3px rgba(10, 43, 94, 0.08);
            background: #ffffff;
            color: var(--osmi-gray-800);
        }
        .upload-item .form-control-sm:disabled {
            opacity: 0.3;
            cursor: not-allowed;
        }
        .upload-item .form-control-sm::file-selector-button {
            background: var(--osmi-gray-100);
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-md);
            color: var(--osmi-gray-600);
            padding: 2px 8px;
            font-size: 0.6rem;
            cursor: pointer;
        }
        .upload-item .form-control-sm::file-selector-button:hover {
            background: var(--osmi-gray-200);
        }

        .upload-item .btn-delete {
            padding: 1px 6px;
            font-size: 0.55rem;
            border-radius: var(--radius-md);
            background: transparent;
            border: 1px solid var(--osmi-gray-200);
            color: var(--osmi-gray-500);
            transition: all var(--transition);
        }
        .upload-item .btn-delete:hover {
            background: rgba(220, 38, 38, 0.06);
            border-color: #dc2626;
            color: #dc2626;
        }

        .upload-item .info-text {
            font-size: 0.6rem;
            color: var(--osmi-gray-500);
            margin-top: 2px;
        }
        .upload-item .info-text.success {
            color: #059669;
        }
        .upload-item .info-text.danger {
            color: #dc2626;
        }

        @media (max-width: 992px) {
            .upload-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }
        @media (max-width: 768px) {
            .upload-grid {
                grid-template-columns: 1fr 1fr;
                gap: 6px;
            }
            .upload-item {
                padding: 8px 10px;
            }
            .upload-item .doc-label {
                font-size: 0.7rem;
            }
        }
        @media (max-width: 480px) {
            .upload-grid {
                grid-template-columns: 1fr;
            }
            .upload-item .doc-label {
                font-size: 0.65rem;
            }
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

        .btn-success {
            background: #059669;
            border: none;
            color: #fff;
            box-shadow: 0 4px 12px rgba(5, 150, 105, 0.15);
        }
        .btn-success:hover {
            background: #047857;
            color: #fff;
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

        .btn-primary {
            background: var(--osmi-blue);
            border: none;
            color: #fff;
            box-shadow: 0 4px 12px rgba(10, 43, 94, 0.15);
        }
        .btn-primary:hover {
            background: var(--osmi-blue-light);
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

        .btn-sm {
            padding: 4px 10px;
            font-size: 0.65rem;
            border-radius: var(--radius-md);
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
            .card-body-light {
                padding: 8px 10px;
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
            <h5 class="mb-0 fw-bold text-osmi-gray-800" style="font-size:0.9rem;">My Documents</h5>
            <div></div>
        </div>

        <!-- ========================================== -->
        <!-- PAGE HEADER -->
        <!-- ========================================== -->
        <div class="page-header animate-fade-in">
            <div>
                <h2><i class="bi bi-folder me-2"></i>My Documents</h2>
                <p class="subtitle">Upload your requirements here. HR will verify them.</p>
            </div>
            <div class="header-actions">
                <span class="header-badge">
                    <i class="bi bi-file-earmark"></i>
                    <span class="badge-count"><?= $uploaded_count ?>/<?= $required_count ?></span>
                    <span style="color: var(--osmi-gray-500);">Uploaded</span>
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
        <!-- PROFILE & INFO -->
        <!-- ========================================== -->
        <div class="row g-3 mb-4 animate-fade-in animate-fade-in-d1">
            <div class="col-md-3">
                <div class="card-light shadow-sm h-100">
                    <div class="card-body-light text-center">
                        <?php 
                        $profile_img_path = $_SERVER['DOCUMENT_ROOT'] . '/osmi_system/assets/uploads/profile/' . $applicant_info['profile_picture'];
                        if (!empty($applicant_info['profile_picture']) && file_exists($profile_img_path)): 
                        ?>
                            <img src="/osmi_system/assets/uploads/profile/<?= htmlspecialchars($applicant_info['profile_picture']) ?>?v=<?= time() ?>" 
                                 alt="Profile Picture" 
                                 class="profile-img">
                        <?php else: ?>
                            <div class="profile-placeholder">
                                <i class="bi bi-person"></i>
                            </div>
                        <?php endif; ?>
                        <p class="mt-2 mb-0 fw-bold text-osmi-gray-800" style="font-size:0.9rem;"><?= htmlspecialchars($applicant_info['full_name'] ?? '') ?></p>
                        <p class="text-muted small" style="color: var(--osmi-gray-500) !important; font-size:0.7rem;"><?= htmlspecialchars($applicant_info['unique_id'] ?? '') ?></p>
                        <p class="mt-1 mb-0">
                            <span class="badge" style="background: rgba(201, 34, 44, 0.08); color: var(--osmi-red); font-size:0.6rem; padding:3px 12px;"><?= htmlspecialchars($applicant_info['current_status'] ?? '') ?></span>
                        </p>
                    </div>
                </div>
            </div>
            <div class="col-md-9">
                <div class="card-light shadow-sm h-100">
                    <div class="card-header-light">
                        <div><i class="bi bi-info-circle header-icon"></i> Document Upload Instructions</div>
                    </div>
                    <div class="card-body-light">
                        <p class="mb-0 small" style="color: var(--osmi-gray-600);">
                            Please upload the required documents below. Once uploaded, HR will verify them.
                            <br>
                            <strong style="color: var(--osmi-gray-800);">Note:</strong> You can re-upload documents if they are rejected or expired.
                        </p>
                        <div class="mt-2 d-flex flex-wrap gap-1">
                            <span class="badge" style="background: rgba(5, 150, 105, 0.1); color: #059669; font-size:0.55rem;">PDF</span>
                            <span class="badge" style="background: rgba(10, 43, 94, 0.08); color: var(--osmi-blue); font-size:0.55rem;">JPG</span>
                            <span class="badge" style="background: rgba(245, 158, 11, 0.1); color: #d97706; font-size:0.55rem;">PNG</span>
                            <span class="badge" style="background: var(--osmi-gray-100); color: var(--osmi-gray-500); font-size:0.55rem;">Max 5MB</span>
                            <?php if (!isOnline()): ?>
                                <span class="badge" style="background: rgba(245, 158, 11, 0.1); color: #d97706; font-size:0.55rem;">
                                    <i class="bi bi-wifi-off"></i> Offline Mode
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- COMPLETION PROGRESS - FIXED -->
        <!-- ========================================== -->
        <div class="card-light shadow-sm animate-fade-in animate-fade-in-d1 mb-4">
            <div class="card-header-light">
                <div>
                    <i class="bi bi-clipboard-check header-icon"></i> Document Completion
                </div>
                <span class="fw-bold <?= $completion == 100 ? 'text-success' : ($completion >= 60 ? 'text-warning' : 'text-danger') ?>" style="font-size:0.75rem;"><?= $completion ?>%</span>
            </div>
            <div class="card-body-light">
                <div class="progress">
                    <div class="progress-bar <?= $completion == 100 ? 'bg-success' : ($completion >= 60 ? 'bg-warning' : 'bg-danger') ?>"
                         role="progressbar"
                         style="width: <?= max(1, $completion) ?>%;"
                         aria-valuenow="<?= $completion ?>"
                         aria-valuemin="0"
                         aria-valuemax="100">
                        <span class="progress-text" style="color: <?= $completion > 0 ? '#ffffff' : '#64748b' ?>;">
                            <?= $completion ?>%
                        </span>
                    </div>
                </div>
                <div class="d-flex justify-content-between mt-2">
                    <small class="text-muted" style="color: var(--osmi-gray-500) !important;">
                        <i class="bi bi-check-circle" style="color: #059669;"></i>
                        <strong style="color: var(--osmi-gray-800);"><?= $uploaded_count ?></strong> of <strong style="color: var(--osmi-gray-800);"><?= $required_count ?></strong> documents uploaded
                    </small>
                    <small class="text-muted" style="color: var(--osmi-gray-500) !important;">
                        <i class="bi bi-clock"></i> Last upload: <strong style="color: var(--osmi-gray-800);"><?= $last_upload_time ?></strong>
                    </small>
                </div>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- ALERTS -->
        <!-- ========================================== -->
        <?php if ($success_msg): ?>
            <div class="alert-light alert-success alert-dismissible fade show shadow-sm animate-fade-in" role="alert">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-check-circle-fill alert-icon"></i>
                    <span><?= $success_msg ?></span>
                    <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
                </div>
            </div>
        <?php endif; ?>
        
        <?php if ($error_msg): ?>
            <div class="alert-light alert-danger alert-dismissible fade show shadow-sm animate-fade-in" role="alert">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-exclamation-triangle-fill alert-icon"></i>
                    <span><?= $error_msg ?></span>
                    <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
                </div>
            </div>
        <?php endif; ?>

        <!-- ========================================== -->
        <!-- UPLOAD GRID -->
        <!-- ========================================== -->
        <div class="card-light shadow-sm animate-fade-in animate-fade-in-d2">
            <div class="card-header-light">
                <div>
                    <i class="bi bi-upload header-icon"></i> Upload Documents
                </div>
                <span class="badge-light">Select files for each document type</span>
            </div>
            <div class="card-body-light">
                <form method="POST" enctype="multipart/form-data">
                    <div class="upload-grid">
                        <?php foreach ($document_types as $doc_key => $doc_label): 
                            $is_uploaded = in_array($doc_key, $uploaded_types);
                            $file_info = isset($doc_file_info[$doc_key]) ? $doc_file_info[$doc_key] : null;
                            $status = isset($doc_status_map[$doc_key]) ? $doc_status_map[$doc_key] : null;
                            $doc_id = isset($doc_id_map[$doc_key]) ? $doc_id_map[$doc_key] : 0;
                            $rejection_reason = isset($doc_rejection_reason[$doc_key]) ? $doc_rejection_reason[$doc_key] : '';
                            $uploaded_at = isset($doc_uploaded_at[$doc_key]) ? $doc_uploaded_at[$doc_key] : null;

                            // Determine badge color and label
                            if ($status == 'Verified') {
                                $badge_class = 'verified';
                                $badge_label = 'Verified ✅';
                                $is_uploaded = true;
                            } elseif ($status == 'Rejected') {
                                $badge_class = 'rejected';
                                $badge_label = 'Rejected ❌';
                                $is_uploaded = true;
                            } elseif ($status == 'Expired') {
                                $badge_class = 'expired';
                                $badge_label = 'Expired ⏰';
                                $is_uploaded = true;
                            } elseif ($status == 'Uploaded' || $status == 'Submitted' || $status == 'Pending') {
                                $badge_class = 'uploaded';
                                $badge_label = 'Uploaded';
                                $is_uploaded = true;
                            } else {
                                $badge_class = 'pending';
                                $badge_label = 'Pending';
                                $is_uploaded = false;
                            }

                            $enable_input = (!$is_uploaded) || ($status == 'Rejected');
                            $disabled_attr = $enable_input ? '' : 'disabled';
                        ?>
                            <div class="upload-item">
                                <div class="doc-label">
                                    <span><?= $doc_label ?></span>
                                    <span class="status-badge <?= $badge_class ?>">
                                        <?= $badge_label ?>
                                    </span>
                                </div>
                                <?php if ($is_uploaded && $file_info): ?>
                                    <div class="file-name-display">
                                        <i class="bi bi-file-earmark"></i> <?= htmlspecialchars($file_info['file_name']) ?>
                                        <?php if ($doc_id > 0 && $status != 'Verified' && $status != 'Rejected'): ?>
                                            <a href="?action=delete&doc_id=<?= $doc_id ?>" 
                                               class="btn-delete" 
                                               onclick="return confirm('Delete this document? This action cannot be undone.')"
                                               title="Delete Document">
                                                <i class="bi bi-trash"></i>
                                            </a>
                                        <?php endif; ?>
                                        <?php if ($uploaded_at): ?>
                                            <span class="text-muted" style="font-size:0.5rem; color: var(--osmi-gray-400) !important;">
                                                <i class="bi bi-clock"></i> <?= date('M d, Y', strtotime($uploaded_at)) ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                                <?php if ($status == 'Rejected' && !empty($rejection_reason)): ?>
                                    <div class="rejection-reason">
                                        <i class="bi bi-info-circle"></i> Reason: <?= htmlspecialchars($rejection_reason) ?>
                                    </div>
                                <?php endif; ?>
                                <input type="file" class="form-control form-control-sm" 
                                       name="doc_files[<?= $doc_key ?>]" 
                                       accept=".pdf,.jpg,.jpeg,.png"
                                       <?= $disabled_attr ?>>
                                <?php if ($status == 'Rejected'): ?>
                                    <div class="info-text danger">
                                        <i class="bi bi-info-circle"></i> Rejected – please re‑upload a corrected file.
                                    </div>
                                <?php endif; ?>
                                <?php if ($is_uploaded && $status == 'Verified'): ?>
                                    <div class="info-text success">
                                        <i class="bi bi-check-circle"></i> Verified by HR
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="mt-3 d-flex flex-wrap align-items-center gap-2">
                        <button type="submit" name="upload_docs" class="btn btn-success">
                            <i class="bi bi-cloud-upload"></i> Upload All
                        </button>
                        <span class="text-muted small" style="color: var(--osmi-gray-500) !important; font-size:0.65rem;">Files: PDF, JPG, PNG (max 5MB each)</span>
                        <?php if (!isOnline()): ?>
                            <span class="badge" style="background: rgba(245, 158, 11, 0.1); color: #d97706; font-size:0.55rem;">
                                <i class="bi bi-wifi-off"></i> Offline - Will sync later
                            </span>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- FOOTER -->
        <!-- ========================================== -->
        <div class="text-center text-muted small mt-4 pt-3 border-top" style="color: var(--osmi-gray-500) !important; border-color: var(--osmi-gray-200) !important;">
            <i class="bi bi-clock me-1"></i> Page loaded: <?= date('Y-m-d H:i:s') ?>
            <span class="mx-2">|</span>
            <i class="bi bi-file-earmark me-1"></i> <?= $uploaded_count ?>/<?= $required_count ?> documents uploaded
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
                const sidebar = document.getElementById('appSidebar');
                if (window.innerWidth <= 992 && sidebar && sidebar.classList.contains('open')) {
                    closeSidebar();
                }
            }
        });
    </script>
</body>
</html>