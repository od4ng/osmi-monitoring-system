<?php
// ==========================================
// APPLICANT MANAGEMENT - ADMIN (LIGHT THEME)
// ==========================================

// Start session if not started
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
// CSRF TOKEN
// ==========================================
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';
require_once '../includes/notification_functions.php';

$conn = getConnection();

$required_docs = [
    'CV', 'PSA', 'NBI', 'COE', 'Training', 'Diploma', 'EREG', 'PEOS', 'Passport_Photo',
    'Contract', 'DMW_Contract', 'Medical', 'OEC', 'SSS', 'PAGIBIG', 'PHILHEALTH',
    'PDOS', 'AMWA_Insurance', 'VISA', 'PTA'
];
$min_required = count($required_docs);

$where_clause = "WHERE 1=1";
$params = [];
$types = "";
$debug_filters = [];

if (isset($_GET['incomplete']) && $_GET['incomplete'] == '1') {
    $where_clause .= " AND id IN (
        SELECT a.id
        FROM applicants a
        LEFT JOIN applicant_documents ad ON a.id = ad.applicant_id AND ad.status = 'Verified'
        WHERE a.current_status NOT IN ('Deployed', 'Failed', 'Backout')
        GROUP BY a.id
        HAVING COUNT(DISTINCT ad.doc_type) < ?
    )";
    $params[] = $min_required;
    $types .= "i";
    $debug_filters[] = "incomplete=1";
}

if (isset($_GET['search']) && !empty($_GET['search'])) {
    $search = "%" . $_GET['search'] . "%";
    $where_clause .= " AND (full_name LIKE ? OR unique_id LIKE ? OR passport_number LIKE ? OR email LIKE ?)";
    $params[] = $search;
    $params[] = $search;
    $params[] = $search;
    $params[] = $search;
    $types .= "ssss";
    $debug_filters[] = "search=" . $_GET['search'];
}

if (isset($_GET['status']) && !empty($_GET['status'])) {
    $where_clause .= " AND current_status = ?";
    $params[] = $_GET['status'];
    $types .= "s";
    $debug_filters[] = "status=" . $_GET['status'];
}

if (isset($_GET['source']) && !empty($_GET['source'])) {
    $source = "%" . $_GET['source'] . "%";
    $where_clause .= " AND applicant_source LIKE ?";
    $params[] = $source;
    $types .= "s";
    $debug_filters[] = "source=" . $_GET['source'];
}

$query = "SELECT * FROM applicants $where_clause ORDER BY created_at DESC";

$debug_sql = $query;
$debug_params = $params;

$stmt = $conn->prepare($query);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();
$total_records = $result->num_rows;

// ✅ STORE ALL ROWS IN AN ARRAY TO AVOID POINTER ISSUES
$applicants = [];
if ($total_records > 0) {
    while ($row = $result->fetch_assoc()) {
        $applicants[] = $row;
    }
}

// ==========================================
// HANDLE BULK ACTIONS
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_action'])) {
    $action = $_POST['bulk_action'];
    $selected_ids = $_POST['selected_ids'] ?? [];
    
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $_SESSION['flash_message'] = '❌ Security validation failed. Please try again.';
        header('Location: ' . $_SERVER['PHP_SELF'] . '?' . http_build_query($_GET));
        exit();
    }
    
    if (!empty($selected_ids) && is_array($selected_ids)) {
        $ids_placeholder = implode(',', array_fill(0, count($selected_ids), '?'));
        $types_str = str_repeat('i', count($selected_ids));
        
        if ($action === 'delete' && isAdmin()) {
            $check_query = "SELECT id, full_name, unique_id FROM applicants WHERE id IN ($ids_placeholder) AND current_status = 'Deployed'";
            $check_stmt = $conn->prepare($check_query);
            $check_stmt->bind_param($types_str, ...$selected_ids);
            $check_stmt->execute();
            $deployed = $check_stmt->get_result();
            
            if ($deployed->num_rows > 0) {
                $names = [];
                while ($row = $deployed->fetch_assoc()) {
                    $names[] = $row['full_name'] . " (ID: " . $row['unique_id'] . ")";
                }
                $_SESSION['flash_message'] = "❌ Cannot delete deployed applicants: " . implode(', ', $names);
                header('Location: ' . $_SERVER['PHP_SELF'] . '?' . http_build_query($_GET));
                exit();
            }
            $check_stmt->close();
            
            $conn->begin_transaction();
            try {
                $del_docs = $conn->prepare("DELETE FROM applicant_documents WHERE applicant_id IN ($ids_placeholder)");
                $del_docs->bind_param($types_str, ...$selected_ids);
                $del_docs->execute();
                $del_docs->close();
                
                $del_history = $conn->prepare("DELETE FROM status_history WHERE applicant_id IN ($ids_placeholder)");
                $del_history->bind_param($types_str, ...$selected_ids);
                $del_history->execute();
                $del_history->close();
                
                $del_notif = $conn->prepare("DELETE FROM notifications WHERE user_id IN ($ids_placeholder) AND user_type = 'applicant'");
                $del_notif->bind_param($types_str, ...$selected_ids);
                $del_notif->execute();
                $del_notif->close();
                
                $delete_stmt = $conn->prepare("DELETE FROM applicants WHERE id IN ($ids_placeholder)");
                $delete_stmt->bind_param($types_str, ...$selected_ids);
                $delete_stmt->execute();
                $deleted_count = $delete_stmt->affected_rows;
                $delete_stmt->close();
                
                $conn->commit();
                logAudit($_SESSION['user_id'], 'bulk_delete', 'applicants', implode(',', $selected_ids), "Deleted $deleted_count applicants");
                $_SESSION['flash_message'] = "✅ Successfully deleted $deleted_count applicant(s).";
            } catch (Exception $e) {
                $conn->rollback();
                $_SESSION['flash_message'] = "❌ Error deleting applicants: " . $e->getMessage();
            }
            
        } elseif ($action === 'export') {
            exportApplicants($selected_ids);
            exit;
            
        } elseif (strpos($action, 'status_') === 0) {
            $new_status = str_replace('status_', '', $action);
            $check_query = "SELECT id FROM applicants WHERE id IN ($ids_placeholder) AND current_status = 'Deployed'";
            $check_stmt = $conn->prepare($check_query);
            $check_stmt->bind_param($types_str, ...$selected_ids);
            $check_stmt->execute();
            if ($check_stmt->get_result()->num_rows > 0) {
                $_SESSION['flash_message'] = "❌ Cannot change status of deployed applicants.";
                $check_stmt->close();
                header('Location: ' . $_SERVER['PHP_SELF'] . '?' . http_build_query($_GET));
                exit();
            }
            $check_stmt->close();
            
            $update_stmt = $conn->prepare("UPDATE applicants SET current_status = ?, last_updated = NOW() WHERE id IN ($ids_placeholder)");
            $update_stmt->bind_param('s' . $types_str, $new_status, ...$selected_ids);
            if ($update_stmt->execute()) {
                $updated_count = $update_stmt->affected_rows;
                logAudit($_SESSION['user_id'], 'bulk_status_update', 'applicants', implode(',', $selected_ids), "Updated status to '$new_status' for $updated_count applicants");
                $_SESSION['flash_message'] = "✅ Successfully updated $updated_count applicant(s) to '$new_status'.";
            }
            $update_stmt->close();
        }
        header('Location: ' . $_SERVER['PHP_SELF'] . '?' . http_build_query($_GET));
        exit;
    }
}

function exportApplicants($ids) {
    $conn = getConnection();
    $ids_placeholder = implode(',', array_fill(0, count($ids), '?'));
    $types_str = str_repeat('i', count($ids));
    $stmt = $conn->prepare("SELECT * FROM applicants WHERE id IN ($ids_placeholder)");
    $stmt->bind_param($types_str, ...$ids);
    $stmt->execute();
    $result = $stmt->get_result();
    
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="applicants_export_' . date('Y-m-d') . '.csv"');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['ID', 'Unique ID', 'Full Name', 'Email', 'Position', 'Status', 'Passport', 'Created At']);
    
    while ($row = $result->fetch_assoc()) {
        fputcsv($output, [
            $row['id'],
            $row['unique_id'],
            $row['full_name'],
            $row['email'],
            $row['position_applied'],
            $row['current_status'],
            $row['passport_number'],
            $row['created_at']
        ]);
    }
    fclose($output);
    exit;
}

// Don't close $conn yet - we'll use it for document queries
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Applicants - OSMI</title>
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
           PAGE HEADER
           ========================================================== */
        .page-header {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
            gap: 12px;
        }
        .page-header h2 {
            font-weight: 800;
            color: var(--osmi-gray-800);
            margin: 0;
            font-size: 1.5rem;
            letter-spacing: -0.3px;
        }
        .page-header h2 i {
            color: var(--osmi-red);
        }
        .page-header .subtitle {
            color: var(--osmi-gray-500);
            font-size: 0.85rem;
            font-weight: 400;
            margin: 4px 0 0;
        }
        .page-header .header-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        /* ==========================================================
           SEARCH FILTER CONTAINER
           ========================================================== */
        .search-filter-container {
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-lg);
            padding: 20px 24px;
            box-shadow: var(--shadow-sm);
            margin-bottom: 20px;
            transition: border-color 0.3s, box-shadow 0.3s;
        }
        .search-filter-container:hover {
            border-color: var(--osmi-gray-300);
            box-shadow: var(--shadow-md);
        }
        .search-filter-container .form-label {
            font-weight: 600;
            font-size: 0.65rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: var(--osmi-gray-500);
            margin-bottom: 2px;
        }
        .search-filter-container .form-control,
        .search-filter-container .form-select {
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-md);
            padding: 8px 12px;
            font-size: 0.85rem;
            color: var(--osmi-gray-800);
            transition: all var(--transition);
            height: 38px;
        }
        .search-filter-container .form-control::placeholder {
            color: var(--osmi-gray-400);
        }
        .search-filter-container .form-control:focus,
        .search-filter-container .form-select:focus {
            border-color: var(--osmi-blue);
            box-shadow: 0 0 0 3px rgba(10, 43, 94, 0.08);
            color: var(--osmi-gray-800);
            background: #ffffff;
        }
        .search-filter-container .form-select option {
            background: #ffffff;
            color: var(--osmi-gray-800);
        }

        .btn-filter-mini {
            background: var(--osmi-red);
            border: none;
            border-radius: var(--radius-md);
            padding: 6px 14px;
            font-weight: 600;
            font-size: 0.78rem;
            color: #fff;
            transition: all var(--transition);
            display: inline-flex;
            align-items: center;
            gap: 4px;
            height: 38px;
            white-space: nowrap;
            flex: 1;
            justify-content: center;
        }
        .btn-filter-mini:hover {
            background: var(--osmi-red-dark);
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(201, 34, 44, 0.2);
            color: #fff;
        }
        .btn-filter-mini i {
            font-size: 0.85rem;
        }

        .btn-reset-mini {
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-md);
            padding: 6px 14px;
            font-weight: 600;
            font-size: 0.78rem;
            color: var(--osmi-gray-500);
            background: transparent;
            transition: all var(--transition);
            display: inline-flex;
            align-items: center;
            gap: 4px;
            height: 38px;
            white-space: nowrap;
            flex: 1;
            justify-content: center;
            text-decoration: none;
        }
        .btn-reset-mini:hover {
            background: var(--osmi-gray-50);
            border-color: var(--osmi-gray-300);
            color: var(--osmi-gray-700);
        }
        .btn-reset-mini i {
            font-size: 0.85rem;
        }

        .filter-badge {
            display: inline-block;
            background: rgba(245, 158, 11, 0.1);
            color: #92400e;
            padding: 4px 14px;
            border-radius: 30px;
            font-size: 0.75rem;
            font-weight: 600;
            margin-top: 8px;
        }

        /* ==========================================================
           BULK ACTIONS
           ========================================================== */
        .bulk-actions {
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-md);
            padding: 12px 20px;
            display: none;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 16px;
            animation: fadeSlideUp 0.3s ease forwards;
            box-shadow: var(--shadow-sm);
        }
        .bulk-actions.show {
            display: flex;
        }
        .bulk-actions .bulk-info {
            font-weight: 600;
            color: var(--osmi-gray-600);
            font-size: 0.9rem;
        }
        .bulk-actions .bulk-info span {
            color: var(--osmi-red);
            font-size: 1.1rem;
        }
        .bulk-actions .bulk-select {
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-md);
            padding: 6px 12px;
            font-size: 0.85rem;
            font-weight: 500;
            color: var(--osmi-gray-700);
            min-width: 180px;
            transition: border-color 0.2s;
            height: 38px;
        }
        .bulk-actions .bulk-select:focus {
            border-color: var(--osmi-blue);
            outline: none;
        }
        .bulk-actions .bulk-select option {
            background: #ffffff;
            color: var(--osmi-gray-700);
        }
        .btn-clear {
            border: none;
            background: transparent;
            color: var(--osmi-gray-500);
            font-weight: 600;
            font-size: 0.85rem;
            padding: 6px 12px;
            transition: color 0.2s;
        }
        .btn-clear:hover {
            color: var(--osmi-red);
        }

        /* ==========================================================
           TABLE CARD
           ========================================================== */
        .card-table {
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-lg);
            overflow: hidden;
            box-shadow: var(--shadow-sm);
            transition: border-color 0.3s, box-shadow 0.3s;
        }
        .card-table:hover {
            border-color: var(--osmi-gray-300);
            box-shadow: var(--shadow-md);
        }
        .card-table .card-header-custom {
            padding: 16px 24px;
            border-bottom: 1px solid var(--osmi-gray-200);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px;
            background: var(--osmi-gray-50);
        }
        .card-table .card-header-custom .table-title {
            font-weight: 700;
            color: var(--osmi-gray-700);
            font-size: 0.9rem;
        }
        .card-table .card-header-custom .table-title i {
            color: var(--osmi-red);
            margin-right: 8px;
        }
        .card-table .card-header-custom .table-badge {
            background: var(--osmi-gray-100);
            color: var(--osmi-gray-500);
            padding: 4px 16px;
            border-radius: 30px;
            font-size: 0.75rem;
            font-weight: 600;
        }

        /* ==========================================================
           TABLE - LIGHT PREMIUM
           ========================================================== */
        .table-light-premium {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.85rem;
            margin-bottom: 0;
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
            position: sticky;
            top: 0;
            z-index: 10;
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
        .table-light-premium tbody tr.selected {
            background: rgba(201, 34, 44, 0.04);
        }
        .table-light-premium tbody tr:last-child td {
            border-bottom: none;
        }

        .table-light-premium .checkbox-custom {
            width: 18px;
            height: 18px;
            accent-color: var(--osmi-red);
            cursor: pointer;
            background: #ffffff;
        }

        /* ==========================================================
           PROGRESS BAR (document progress)
           ========================================================== */
        .progress-docs {
            height: 6px;
            border-radius: 10px;
            background: var(--osmi-gray-200);
            min-width: 70px;
            overflow: hidden;
        }
        .progress-docs .progress-bar {
            border-radius: 10px;
            transition: width 0.8s ease;
            height: 100%;
        }

        /* ==========================================================
           STATUS BADGES - Light theme
           ========================================================== */
        .badge-status {
            display: inline-block;
            padding: 3px 14px;
            border-radius: 30px;
            font-weight: 700;
            font-size: 0.6rem;
            letter-spacing: 0.3px;
            text-transform: uppercase;
            white-space: nowrap;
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
           BUTTONS - Light theme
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
            border: 1px solid var(--osmi-gray-200);
            color: var(--osmi-gray-600);
            background: transparent;
        }
        .btn-outline-secondary:hover {
            background: var(--osmi-gray-50);
            color: var(--osmi-gray-800);
            border-color: var(--osmi-gray-300);
        }

        .btn-sm {
            padding: 4px 12px;
            font-size: 0.7rem;
            border-radius: var(--radius-md);
        }

        .btn-delete {
            color: var(--osmi-gray-500);
            border: 1px solid var(--osmi-gray-200);
            background: transparent;
            transition: all 0.2s ease;
            padding: 4px 12px;
            font-size: 0.7rem;
        }
        .btn-delete:hover {
            background: rgba(220, 38, 38, 0.06);
            border-color: #dc2626;
            color: #dc2626;
        }
        .btn-delete:disabled {
            opacity: 0.3;
            cursor: not-allowed;
        }
        .btn-delete:disabled:hover {
            background: transparent;
            border-color: var(--osmi-gray-200);
            color: var(--osmi-gray-500);
        }

        /* ==========================================================
           FLASH MESSAGES - Light
           ========================================================== */
        .flash-message {
            border-radius: var(--radius-md);
            padding: 14px 20px;
            margin-bottom: 16px;
            border-left: 4px solid transparent;
            display: flex;
            align-items: center;
            gap: 12px;
            animation: fadeSlideDown 0.4s ease forwards;
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            box-shadow: var(--shadow-sm);
        }
        .flash-message.success {
            border-left-color: #059669;
            background: #ecfdf5;
            color: #065f46;
        }
        .flash-message.error {
            border-left-color: var(--osmi-red);
            background: #fef2f2;
            color: #991b1b;
        }
        .flash-message .flash-close {
            margin-left: auto;
            background: none;
            border: none;
            font-size: 1.2rem;
            cursor: pointer;
            color: inherit;
            opacity: 0.5;
            transition: opacity 0.2s;
        }
        .flash-message .flash-close:hover { opacity: 1; }

        /* ==========================================================
           EMPTY STATE
           ========================================================== */
        .empty-state i {
            color: var(--osmi-gray-300);
            font-size: 3rem;
        }
        .empty-state h5 {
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
        @keyframes fadeSlideDown {
            from { opacity: 0; transform: translateY(-15px); }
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
           RESPONSIVE
           ========================================================== */
        @media (max-width: 992px) {
            .page-header { flex-direction: column; align-items: stretch; }
            .page-header h2 { font-size: 1.3rem; }
            .search-filter-container { padding: 16px 18px; }
            .search-filter-container .row > div { margin-bottom: 8px; }
            .table-light-premium thead th { font-size: 0.55rem; padding: 8px 8px; }
            .table-light-premium tbody td { padding: 8px 8px; font-size: 0.75rem; }
            .bulk-actions { flex-direction: column; align-items: stretch; }
            .bulk-actions .bulk-select { width: 100%; }
            .card-table .card-header-custom { padding: 12px 16px; flex-direction: column; align-items: stretch; gap: 6px; }
            .back-to-top { bottom: 16px; right: 16px; width: 38px; height: 38px; font-size: 1rem; }
        }

        @media (max-width: 768px) {
            .main-content { padding: 12px; }
            .page-header .subtitle { font-size: 0.8rem; }
        }

        @media (max-width: 480px) {
            .main-content { padding: 8px; }
            .page-header h2 { font-size: 1.1rem; }
            .search-filter-container { padding: 12px 14px; }
            .table-light-premium thead th { font-size: 0.45rem; padding: 4px 4px; }
            .table-light-premium tbody td { padding: 4px 4px; font-size: 0.65rem; }
            .btn-sm { font-size: 0.55rem; padding: 2px 6px; }
            .badge-status { font-size: 0.5rem; padding: 2px 8px; }
            .progress-docs { min-width: 40px; height: 4px; }
            .back-to-top { bottom: 16px; right: 16px; width: 36px; height: 36px; font-size: 0.9rem; }
        }
    </style>
</head>
<body>
    <?php include 'includes/sidebar.php'; ?>
    <?php include 'includes/topbar.php'; ?>

    <div class="main-content">
        <div class="d-flex justify-content-between align-items-center mb-3 d-lg-none">
            <button class="hamburger-toggle" onclick="toggleSidebar()">
                <i class="bi bi-list"></i>
            </button>
            <h5 class="mb-0 fw-bold text-osmi-gray-800">Applicant Management</h5>
            <div></div>
        </div>

        <!-- ========================================== -->
        <!-- FLASH MESSAGES -->
        <!-- ========================================== -->
        <?php if (isset($_SESSION['flash_message'])): ?>
            <div class="flash-message <?= strpos($_SESSION['flash_message'], '✅') !== false ? 'success' : 'error' ?> animate-fade-in">
                <i class="bi <?= strpos($_SESSION['flash_message'], '✅') !== false ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill' ?> fs-5"></i>
                <span><?= $_SESSION['flash_message'] ?></span>
                <button class="flash-close" onclick="this.parentElement.style.display='none'">&times;</button>
            </div>
            <?php unset($_SESSION['flash_message']); ?>
        <?php endif; ?>

        <!-- ========================================== -->
        <!-- PAGE HEADER -->
        <!-- ========================================== -->
        <div class="page-header animate-fade-in">
            <div>
                <h2><i class="bi bi-people-fill me-2"></i>Applicant Management</h2>
                <p class="subtitle">Manage all applicants, track their status, and monitor document compliance.</p>
            </div>
            <div class="header-actions">
                <a href="?incomplete=1" class="btn btn-warning btn-sm">
                    <i class="bi bi-exclamation-triangle"></i> Incomplete Docs
                    <?php if (isset($_GET['incomplete']) && $_GET['incomplete'] == '1'): ?>
                        <span class="badge bg-dark text-white ms-1">Active</span>
                    <?php endif; ?>
                </a>
                <a href="applicants.php" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-arrow-counterclockwise"></i> Reset
                </a>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- SEARCH & FILTER - COMPACT MINIMAL BUTTONS -->
        <!-- ========================================== -->
        <div class="search-filter-container animate-fade-in animate-fade-in-d1">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-md-4">
                    <label class="form-label"><i class="bi bi-search me-1"></i> Search</label>
                    <input type="text" name="search" class="form-control" placeholder="Name, ID, Passport, Email..." 
                           value="<?= htmlspecialchars($_GET['search'] ?? '') ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label"><i class="bi bi-funnel me-1"></i> Filter by Status</label>
                    <select name="status" class="form-select">
                        <option value="">All Statuses</option>
                        <option value="Applied" <?= ($_GET['status'] ?? '') == 'Applied' ? 'selected' : '' ?>>Applied</option>
                        <option value="Initial Screening" <?= ($_GET['status'] ?? '') == 'Initial Screening' ? 'selected' : '' ?>>Initial Screening</option>
                        <option value="Interview" <?= ($_GET['status'] ?? '') == 'Interview' ? 'selected' : '' ?>>Interview</option>
                        <option value="Skill Assessment" <?= ($_GET['status'] ?? '') == 'Skill Assessment' ? 'selected' : '' ?>>Skill Assessment</option>
                        <option value="For Medical" <?= ($_GET['status'] ?? '') == 'For Medical' ? 'selected' : '' ?>>For Medical</option>
                        <option value="For Contract Signing" <?= ($_GET['status'] ?? '') == 'For Contract Signing' ? 'selected' : '' ?>>For Contract Signing</option>
                        <option value="For OEC" <?= ($_GET['status'] ?? '') == 'For OEC' ? 'selected' : '' ?>>For OEC</option>
                        <option value="For PDOS" <?= ($_GET['status'] ?? '') == 'For PDOS' ? 'selected' : '' ?>>For PDOS</option>
                        <option value="For Visa" <?= ($_GET['status'] ?? '') == 'For Visa' ? 'selected' : '' ?>>For Visa</option>
                        <option value="For Ticket" <?= ($_GET['status'] ?? '') == 'For Ticket' ? 'selected' : '' ?>>For Ticket</option>
                        <option value="Ready for Deployment" <?= ($_GET['status'] ?? '') == 'Ready for Deployment' ? 'selected' : '' ?>>Ready for Deployment</option>
                        <option value="Deployed" <?= ($_GET['status'] ?? '') == 'Deployed' ? 'selected' : '' ?>>Deployed</option>
                        <option value="Failed" <?= ($_GET['status'] ?? '') == 'Failed' ? 'selected' : '' ?>>Failed</option>
                        <option value="Manpower Pooling" <?= ($_GET['status'] ?? '') == 'Manpower Pooling' ? 'selected' : '' ?>>Manpower Pooling</option>
                        <option value="Selected" <?= ($_GET['status'] ?? '') == 'Selected' ? 'selected' : '' ?>>Selected</option>
                        <option value="Unselected" <?= ($_GET['status'] ?? '') == 'Unselected' ? 'selected' : '' ?>>Unselected</option>
                        <option value="Unfit" <?= ($_GET['status'] ?? '') == 'Unfit' ? 'selected' : '' ?>>Unfit</option>
                        <option value="Backout" <?= ($_GET['status'] ?? '') == 'Backout' ? 'selected' : '' ?>>Backout</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label"><i class="bi bi-person-plus me-1"></i> Source</label>
                    <input type="text" name="source" class="form-control" placeholder="Filter by source..." 
                           value="<?= htmlspecialchars($_GET['source'] ?? '') ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label">&nbsp;</label>
                    <div class="d-flex gap-1">
                        <button type="submit" class="btn-filter-mini">
                            <i class="bi bi-search"></i> Filter
                        </button>
                        <a href="applicants.php" class="btn-reset-mini">
                            <i class="bi bi-x-lg"></i> Reset
                        </a>
                    </div>
                </div>
            </form>
            
            <?php if (isset($_GET['incomplete']) && $_GET['incomplete'] == '1'): ?>
                <div class="mt-2">
                    <span class="filter-badge">
                        <i class="bi bi-exclamation-triangle"></i> Showing applicants with incomplete documents
                    </span>
                </div>
            <?php endif; ?>
        </div>

        <!-- ========================================== -->
        <!-- BULK ACTIONS -->
        <!-- ========================================== -->
        <div class="bulk-actions" id="bulkActions">
            <div class="bulk-info">
                <i class="bi bi-check2-square"></i>
                <span id="selectedCount">0</span> selected
            </div>
            <form method="POST" class="d-flex flex-wrap gap-2 align-items-center" id="bulkForm">
                <input type="hidden" name="bulk_action" id="bulkAction" value="">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                <div id="selectedIdsContainer"></div>
                
                <select class="bulk-select" id="bulkActionSelect" onchange="handleBulkAction(this.value)">
                    <option value="">Bulk Actions</option>
                    <optgroup label="📌 Set Status">
                        <option value="status_Applied">Applied</option>
                        <option value="status_Initial Screening">Initial Screening</option>
                        <option value="status_Interview">Interview</option>
                        <option value="status_Skill Assessment">Skill Assessment</option>
                        <option value="status_For Medical">For Medical</option>
                        <option value="status_For Contract Signing">For Contract Signing</option>
                        <option value="status_For OEC">For OEC</option>
                        <option value="status_For PDOS">For PDOS</option>
                        <option value="status_For Visa">For Visa</option>
                        <option value="status_For Ticket">For Ticket</option>
                        <option value="status_Ready for Deployment">Ready for Deployment</option>
                        <option value="status_Deployed">Deployed</option>
                        <option value="status_Failed">Failed</option>
                        <option value="status_Manpower Pooling">Manpower Pooling</option>
                    </optgroup>
                    <optgroup label="📦 Actions">
                        <option value="export">📥 Export Selected (CSV)</option>
                        <?php if (isAdmin()): ?>
                            <option value="delete" style="color: #dc2626;">🗑️ Delete Selected</option>
                        <?php endif; ?>
                    </optgroup>
                </select>
                
                <button type="button" class="btn-clear" onclick="clearSelection()">
                    <i class="bi bi-x-lg"></i> Clear
                </button>
            </form>
        </div>

        <!-- ========================================== -->
        <!-- APPLICANT TABLE -->
        <!-- ========================================== -->
        <div class="card-table animate-fade-in animate-fade-in-d2">
            <div class="card-header-custom">
                <span class="table-title">
                    <i class="bi bi-table"></i>Applicant List
                </span>
                <span class="table-badge">
                    <i class="bi bi-person me-1"></i> <?= number_format($total_records) ?> Record(s)
                </span>
            </div>
            <div class="table-responsive" style="max-height: 600px; overflow-y: auto;">
                <table class="table-light-premium" id="applicantTable">
                    <thead>
                        <tr>
                            <th width="40">
                                <input type="checkbox" class="checkbox-custom" id="selectAll" onchange="toggleAll(this)">
                            </th>
                            <th width="50">Photo</th>
                            <th>ID</th>
                            <th>Full Name</th>
                            <th>Position</th>
                            <th>Passport</th>
                            <th>Status</th>
                            <th>Documents</th>
                            <th>Submitted</th>
                            <th width="130" class="text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($applicants) > 0): ?>
                            <?php foreach($applicants as $row): 
                                // Get document count
                                $doc_count_conn = getConnection();
                                $doc_count_stmt = $doc_count_conn->prepare("
                                    SELECT COUNT(DISTINCT doc_type) as verified_count 
                                    FROM applicant_documents 
                                    WHERE applicant_id = ? AND status = 'Verified'
                                ");
                                $doc_count_stmt->bind_param("i", $row['id']);
                                $doc_count_stmt->execute();
                                $doc_count_result = $doc_count_stmt->get_result();
                                $doc_count_data = $doc_count_result->fetch_assoc();
                                $verified_count = $doc_count_data['verified_count'] ?? 0;
                                $doc_count_stmt->close();
                                $doc_count_conn->close();
                                
                                $doc_percentage = min(100, round(($verified_count / $min_required) * 100));
                                
                                if ($doc_percentage >= 100) {
                                    $doc_color = 'success';
                                    $doc_icon = '✅';
                                    $doc_title = 'Complete';
                                } elseif ($doc_percentage >= 60) {
                                    $doc_color = 'warning';
                                    $doc_icon = '⚠️';
                                    $doc_title = 'Partial';
                                } else {
                                    $doc_color = 'danger';
                                    $doc_icon = '❌';
                                    $doc_title = 'Incomplete';
                                }
                                
                                $profile_img = '';
                                if (!empty($row['profile_picture'])) {
                                    $img_path = $_SERVER['DOCUMENT_ROOT'] . '/osmi_system/assets/uploads/profile/' . $row['profile_picture'];
                                    if (file_exists($img_path)) {
                                        $profile_img = '/osmi_system/assets/uploads/profile/' . htmlspecialchars($row['profile_picture']);
                                    }
                                }
                            ?>
                                <tr data-id="<?= $row['id'] ?>">
                                    <td>
                                        <input type="checkbox" class="checkbox-custom row-checkbox" value="<?= $row['id'] ?>" onchange="updateBulkActions()">
                                    </td>
                                    <td>
                                        <?php if ($profile_img): ?>
                                            <img src="<?= $profile_img ?>" 
                                                 alt="Profile" 
                                                 class="rounded-circle" 
                                                 style="width: 36px; height: 36px; object-fit: cover; border: 2px solid var(--osmi-gray-200);">
                                        <?php else: ?>
                                            <div class="rounded-circle d-flex align-items-center justify-content-center" 
                                                 style="width: 36px; height: 36px; font-size: 0.9rem; color: var(--osmi-gray-400); background: var(--osmi-gray-100); border: 1px solid var(--osmi-gray-200);">
                                                <i class="bi bi-person"></i>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="fw-bold" style="font-size: 0.8rem; color: var(--osmi-gray-800);"><?= htmlspecialchars($row['unique_id']) ?></span>
                                    </td>
                                    <td>
                                        <div class="fw-semibold" style="font-size: 0.85rem; color: var(--osmi-gray-800);"><?= htmlspecialchars($row['full_name']) ?></div>
                                        <div class="text-muted small"><?= htmlspecialchars($row['email']) ?></div>
                                    </td>
                                    <td><span style="font-size: 0.8rem; color: var(--osmi-gray-600);"><?= htmlspecialchars($row['position_applied'] ?: 'N/A') ?></span></td>
                                    <td>
                                        <?php if ($row['passport_number']): ?>
                                            <span class="badge" style="background: var(--osmi-gray-100); color: var(--osmi-gray-600); border: 1px solid var(--osmi-gray-200); font-size: 0.7rem;"><?= htmlspecialchars($row['passport_number']) ?></span>
                                        <?php else: ?>
                                            <span class="text-muted small">N/A</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= getStatusBadge($row['current_status']) ?></td>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="small fw-semibold" style="font-size: 0.7rem; color: var(--osmi-gray-600);"><?= $verified_count ?>/<?= $min_required ?></span>
                                            <div class="progress-docs" style="width: 60px;">
                                                <div class="progress-bar bg-<?= $doc_color ?>" 
                                                     style="width: <?= $doc_percentage ?>%;" 
                                                     role="progressbar"
                                                     aria-valuenow="<?= $doc_percentage ?>" 
                                                     aria-valuemin="0" 
                                                     aria-valuemax="100">
                                                </div>
                                            </div>
                                            <span title="<?= $doc_title ?> (<?= $doc_percentage ?>%)" style="font-size: 0.9rem;"><?= $doc_icon ?></span>
                                        </div>
                                    </td>
                                    <td>
                                        <div style="font-size: 0.65rem; color: var(--osmi-gray-500);">
                                            <i class="bi bi-calendar3 me-1"></i>
                                            <?= date('M d, Y', strtotime($row['created_at'])) ?>
                                        </div>
                                    </td>
                                    <td class="text-center">
                                        <div class="btn-group btn-group-sm" role="group">
                                            <a href="applicant_view.php?id=<?= $row['id'] ?>" class="btn btn-primary btn-sm" style="padding: 4px 12px; font-size: 0.7rem;" title="View">
                                                <i class="bi bi-eye"></i>
                                            </a>
                                            <?php if ($row['current_status'] !== 'Deployed' && isAdmin()): ?>
                                                <a href="delete_applicant.php?id=<?= $row['id'] ?>&csrf_token=<?= urlencode($_SESSION['csrf_token']) ?>" 
                                                   class="btn btn-delete btn-sm" 
                                                   title="Delete"
                                                   onclick="return confirmDelete('<?= htmlspecialchars($row['full_name']) ?>', '<?= htmlspecialchars($row['unique_id']) ?>')">
                                                    <i class="bi bi-trash"></i>
                                                </a>
                                            <?php else: ?>
                                                <button class="btn btn-delete btn-sm" disabled title="Cannot delete deployed applicants">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="10" class="text-center py-5 empty-state">
                                    <i class="bi bi-inbox d-block mb-3"></i>
                                    <h5>No applicants found</h5>
                                    <p class="text-muted">Try adjusting your filters or search criteria.</p>
                                    
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- FOOTER -->
        <!-- ========================================== -->
        <div class="text-center text-muted small mt-4 pt-3 border-top" style="color: var(--osmi-gray-500) !important; border-color: var(--osmi-gray-200) !important;">
            <i class="bi bi-clock me-1"></i> Page loaded: <?= date('Y-m-d H:i:s') ?>
            <span class="mx-2">|</span>
            <i class="bi bi-person-check me-1"></i> <?= number_format($total_records) ?> total records
            <?php if (isset($_GET['incomplete']) && $_GET['incomplete'] == '1'): ?>
                <span class="mx-2">|</span>
                <span class="badge" style="background: rgba(245, 158, 11, 0.1); color: #92400e;">Filter: Incomplete Documents</span>
            <?php endif; ?>
        </div>

    </div>

    <button class="back-to-top" id="backToTop" onclick="window.scrollTo({top:0,behavior:'smooth'})">
        <i class="bi bi-chevron-up"></i>
    </button>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // ==========================================
        // CONFIRM DELETE
        // ==========================================
        function confirmDelete(name, id) {
            return confirm('⚠️ Are you sure you want to delete applicant "' + name + '" (ID: ' + id + ')?\n\nThis action cannot be undone and will remove:\n- All uploaded documents\n- Status history\n- All notifications\n\nProceed?');
        }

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
        // BACK TO TOP
        // ==========================================
        const backToTopBtn = document.getElementById('backToTop');
        window.addEventListener('scroll', function() {
            if (backToTopBtn) {
                backToTopBtn.style.display = window.scrollY > 400 ? 'flex' : 'none';
            }
        });

        // ==========================================
        // BULK ACTIONS
        // ==========================================
        function toggleAll(masterCheckbox) {
            document.querySelectorAll('.row-checkbox').forEach(cb => {
                cb.checked = masterCheckbox.checked;
            });
            updateBulkActions();
        }

        function updateBulkActions() {
            const checked = document.querySelectorAll('.row-checkbox:checked');
            const count = checked.length;
            const bulkActions = document.getElementById('bulkActions');
            const selectedCount = document.getElementById('selectedCount');
            const container = document.getElementById('selectedIdsContainer');
            
            if (selectedCount) {
                selectedCount.textContent = count;
            }
            
            if (count > 0) {
                if (bulkActions) bulkActions.classList.add('show');
                if (container) {
                    let html = '';
                    checked.forEach(cb => {
                        html += `<input type="hidden" name="selected_ids[]" value="${cb.value}">`;
                    });
                    container.innerHTML = html;
                }
            } else {
                if (bulkActions) bulkActions.classList.remove('show');
                if (container) container.innerHTML = '';
            }
        }

        function clearSelection() {
            document.querySelectorAll('.row-checkbox').forEach(cb => cb.checked = false);
            const selectAll = document.getElementById('selectAll');
            if (selectAll) selectAll.checked = false;
            updateBulkActions();
        }

        function handleBulkAction(value) {
            if (!value) return;
            
            const form = document.getElementById('bulkForm');
            const actionInput = document.getElementById('bulkAction');
            const select = document.getElementById('bulkActionSelect');
            
            if (value === 'delete') {
                const count = document.querySelectorAll('.row-checkbox:checked').length;
                if (!confirm(`⚠️ Are you sure you want to DELETE ${count} applicant(s)? This action cannot be undone!`)) {
                    select.value = '';
                    return false;
                }
            }
            
            if (value === 'export') {
                const count = document.querySelectorAll('.row-checkbox:checked').length;
                if (count === 0) {
                    alert('Please select at least one applicant to export.');
                    select.value = '';
                    return false;
                }
            }
            
            if (actionInput) {
                actionInput.value = value;
            }
            
            form.submit();
        }

        // ==========================================
        // KEYBOARD SHORTCUTS
        // ==========================================
        document.addEventListener('keydown', function(e) {
            if (e.ctrlKey && e.key === 'a') {
                e.preventDefault();
                const selectAll = document.getElementById('selectAll');
                if (selectAll) {
                    selectAll.checked = !selectAll.checked;
                    toggleAll(selectAll);
                }
            }
            if (e.key === 'Escape') {
                clearSelection();
            }
            if (e.ctrlKey && e.key === 'f') {
                e.preventDefault();
                const searchInput = document.querySelector('input[name="search"]');
                if (searchInput) searchInput.focus();
            }
            if (e.key === 'Escape') {
                const sidebar = document.getElementById('appSidebar');
                if (window.innerWidth <= 992 && sidebar && sidebar.classList.contains('open')) {
                    closeSidebar();
                }
            }
        });

        document.addEventListener('DOMContentLoaded', function() {
            const flash = document.querySelector('.flash-message');
            if (flash) {
                setTimeout(() => {
                    flash.style.opacity = '0';
                    flash.style.transform = 'translateY(-10px)';
                    flash.style.transition = 'all 0.5s ease';
                    setTimeout(() => {
                        flash.style.display = 'none';
                    }, 500);
                }, 5000);
            }
            updateBulkActions();
        });
    </script>
</body>
</html>