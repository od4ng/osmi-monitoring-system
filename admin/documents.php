<?php
// ==========================================
// ADMIN DOCUMENT MANAGEMENT - LIGHT THEME
// ==========================================
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';
require_once '../includes/notification_functions.php';

// Only Admin and HR can access
if (!can('view_documents')) {
    header('Location: index.php');
    exit();
}

$conn = getConnection();

// ==========================================
// HANDLE BULK ACTIONS
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_action'])) {
    $action = $_POST['bulk_action'];
    $selected_ids = $_POST['selected_ids'] ?? [];
    
    if (!empty($selected_ids) && is_array($selected_ids)) {
        $ids_placeholder = implode(',', array_fill(0, count($selected_ids), '?'));
        $types_str = str_repeat('i', count($selected_ids));
        
        if ($action === 'verify') {
            $update = $conn->prepare("UPDATE applicant_documents SET status = 'Verified', verified_by = ? WHERE id IN ($ids_placeholder)");
            $update->bind_param('i' . $types_str, $_SESSION['user_id'], ...$selected_ids);
            if ($update->execute()) {
                $count = $update->affected_rows;
                logAudit($_SESSION['user_id'], 'bulk_update', 'applicant_documents', implode(',', $selected_ids), "Bulk verified $count documents");
                $_SESSION['flash_message'] = "✅ Successfully verified $count document(s).";
            }
        } elseif ($action === 'delete' && isAdmin()) {
            // Get file paths first
            $file_query = $conn->prepare("SELECT file_path FROM applicant_documents WHERE id IN ($ids_placeholder)");
            $file_query->bind_param($types_str, ...$selected_ids);
            $file_query->execute();
            $files = $file_query->get_result();
            while ($file = $files->fetch_assoc()) {
                if (file_exists($file['file_path'])) {
                    unlink($file['file_path']);
                }
            }
            
            $delete = $conn->prepare("DELETE FROM applicant_documents WHERE id IN ($ids_placeholder)");
            $delete->bind_param($types_str, ...$selected_ids);
            if ($delete->execute()) {
                $count = $delete->affected_rows;
                logAudit($_SESSION['user_id'], 'bulk_delete', 'applicant_documents', implode(',', $selected_ids), "Bulk deleted $count documents");
                $_SESSION['flash_message'] = "🗑️ Successfully deleted $count document(s).";
            }
        }
        header('Location: documents.php');
        exit();
    }
}

// ==========================================
// HANDLE SINGLE VERIFY
// ==========================================
if (isset($_GET['action']) && isset($_GET['id'])) {
    $doc_id = intval($_GET['id']);
    $action = $_GET['action'];
    
    if ($action === 'verify') {
        $update = $conn->prepare("UPDATE applicant_documents SET status = 'Verified', verified_by = ? WHERE id = ?");
        $update->bind_param('ii', $_SESSION['user_id'], $doc_id);
        if ($update->execute()) {
            logAudit($_SESSION['user_id'], 'UPDATE', 'applicant_documents', $doc_id, "Verified document");
            $_SESSION['flash_message'] = "✅ Document verified successfully!";
        }
    } elseif ($action === 'reject' && isset($_GET['reason'])) {
        $reason = $_GET['reason'];
        $update = $conn->prepare("UPDATE applicant_documents SET status = 'Rejected', rejection_reason = ?, rejected_at = NOW() WHERE id = ?");
        $update->bind_param('si', $reason, $doc_id);
        if ($update->execute()) {
            logAudit($_SESSION['user_id'], 'UPDATE', 'applicant_documents', $doc_id, "Rejected document: $reason");
            $_SESSION['flash_message'] = "❌ Document rejected.";
        }
    } elseif ($action === 'delete' && isAdmin()) {
        $file_query = $conn->prepare("SELECT file_path FROM applicant_documents WHERE id = ?");
        $file_query->bind_param('i', $doc_id);
        $file_query->execute();
        $file = $file_query->get_result()->fetch_assoc();
        if ($file && file_exists($file['file_path'])) {
            unlink($file['file_path']);
        }
        $delete = $conn->prepare("DELETE FROM applicant_documents WHERE id = ?");
        $delete->bind_param('i', $doc_id);
        if ($delete->execute()) {
            logAudit($_SESSION['user_id'], 'DELETE', 'applicant_documents', $doc_id, "Deleted document");
            $_SESSION['flash_message'] = "🗑️ Document deleted.";
        }
    }
    header('Location: documents.php');
    exit();
}

// ==========================================
// BUILD WHERE CLAUSE FOR FILTERS
// ==========================================
$where_clause = "WHERE 1=1";
$params = [];
$types = "";

// Search filter
if (isset($_GET['search']) && !empty($_GET['search'])) {
    $search = "%" . $_GET['search'] . "%";
    $where_clause .= " AND (a.full_name LIKE ? OR a.unique_id LIKE ? OR ad.doc_type LIKE ?)";
    $params[] = $search;
    $params[] = $search;
    $params[] = $search;
    $types .= "sss";
}

// Status filter
if (isset($_GET['status']) && !empty($_GET['status'])) {
    $where_clause .= " AND ad.status = ?";
    $params[] = $_GET['status'];
    $types .= "s";
}

// Document type filter
if (isset($_GET['doc_type']) && !empty($_GET['doc_type'])) {
    $where_clause .= " AND ad.doc_type = ?";
    $params[] = $_GET['doc_type'];
    $types .= "s";
}

// ==========================================
// FETCH DOCUMENTS
// ==========================================
$query = "
    SELECT 
        ad.*,
        a.full_name,
        a.unique_id,
        a.email,
        a.current_status,
        a.contact_number,
        u.full_name as verified_by_name
    FROM applicant_documents ad
    JOIN applicants a ON ad.applicant_id = a.id
    LEFT JOIN users u ON ad.verified_by = u.id
    $where_clause
    ORDER BY ad.uploaded_at DESC
";

$stmt = $conn->prepare($query);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$documents = $stmt->get_result();

// ==========================================
// GET STATISTICS
// ==========================================
$stats_query = $conn->query("
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'Verified' THEN 1 ELSE 0 END) as verified,
        SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status = 'Submitted' THEN 1 ELSE 0 END) as submitted,
        SUM(CASE WHEN status = 'Rejected' THEN 1 ELSE 0 END) as rejected,
        SUM(CASE WHEN status = 'Expired' THEN 1 ELSE 0 END) as expired
    FROM applicant_documents
");
$stats = $stats_query->fetch_assoc();

// Get unique document types for filter
$doc_types_result = $conn->query("SELECT DISTINCT doc_type FROM applicant_documents ORDER BY doc_type");
$doc_types = [];
while ($row = $doc_types_result->fetch_assoc()) {
    $doc_types[] = $row['doc_type'];
}

// Get flash message
$flash_message = $_SESSION['flash_message'] ?? '';
unset($_SESSION['flash_message']);

// ==========================================
// HELPER FUNCTION: getStatusBadgeClass
// ==========================================
function getStatusBadgeClass($status) {
    $map = [
        'Verified' => 'verified',
        'Pending' => 'pending',
        'Submitted' => 'submitted',
        'Rejected' => 'rejected',
        'Expired' => 'expired',
        'Uploaded' => 'uploaded'
    ];
    return $map[$status] ?? 'default';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Document Management - OSMI</title>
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
            gap: 8px;
            flex-wrap: wrap;
            align-items: center;
        }

        .header-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 14px;
            border-radius: 30px;
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            font-size: 0.7rem;
            color: var(--osmi-gray-600);
            box-shadow: var(--shadow-sm);
        }
        .header-badge .badge-count {
            font-weight: 800;
            font-size: 0.85rem;
            color: var(--osmi-gray-800);
        }

        /* ==========================================================
           STAT CARDS (mini) - Light
           ========================================================== */
        .stat-card-mini {
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-md);
            padding: 12px 14px;
            text-align: center;
            transition: all 0.3s ease;
            height: 100%;
            box-shadow: var(--shadow-sm);
        }
        .stat-card-mini:hover {
            border-color: var(--osmi-gray-300);
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }
        .stat-card-mini .stat-number {
            font-size: 1.5rem;
            font-weight: 800;
            color: var(--osmi-gray-800);
            line-height: 1.2;
        }
        .stat-card-mini .stat-label {
            font-size: 0.6rem;
            color: var(--osmi-gray-500);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-weight: 600;
            margin: 0;
        }
        .stat-card-mini .stat-icon {
            font-size: 1.1rem;
            display: block;
            margin-bottom: 2px;
        }
        .stat-card-mini .stat-icon.verified { color: #059669; }
        .stat-card-mini .stat-icon.pending { color: #f59e0b; }
        .stat-card-mini .stat-icon.rejected { color: #dc2626; }
        .stat-card-mini .stat-icon.expired { color: var(--osmi-gray-500); }
        .stat-card-mini .stat-icon.total { color: var(--osmi-blue); }

        /* ==========================================================
           CARDS - Light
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
            padding: 14px 22px;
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
            padding: 0;
        }

        /* Filter card body */
        .card-body-filter {
            padding: 16px 22px;
        }

        /* ==========================================================
           FILTER FORM (compact minimal) - Light
           ========================================================== */
        .filter-form .form-label {
            font-weight: 600;
            font-size: 0.6rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: var(--osmi-gray-500);
            margin-bottom: 2px;
        }
        .filter-form .form-control,
        .filter-form .form-select {
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-md);
            padding: 6px 12px;
            font-size: 0.8rem;
            color: var(--osmi-gray-800);
            transition: all var(--transition);
            height: 34px;
        }
        .filter-form .form-control::placeholder {
            color: var(--osmi-gray-400);
        }
        .filter-form .form-control:focus,
        .filter-form .form-select:focus {
            border-color: var(--osmi-blue);
            box-shadow: 0 0 0 3px rgba(10, 43, 94, 0.08);
            color: var(--osmi-gray-800);
            background: #ffffff;
        }
        .filter-form .form-select option {
            background: #ffffff;
            color: var(--osmi-gray-800);
        }

        .btn-filter-mini {
            background: var(--osmi-red);
            border: none;
            border-radius: var(--radius-md);
            padding: 5px 16px;
            font-weight: 600;
            font-size: 0.75rem;
            color: #fff;
            transition: all var(--transition);
            display: inline-flex;
            align-items: center;
            gap: 4px;
            height: 34px;
            white-space: nowrap;
        }
        .btn-filter-mini:hover {
            background: var(--osmi-red-dark);
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(201, 34, 44, 0.2);
            color: #fff;
        }
        .btn-filter-mini i {
            font-size: 0.8rem;
        }

        .btn-reset-mini {
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-md);
            padding: 5px 14px;
            font-weight: 600;
            font-size: 0.75rem;
            color: var(--osmi-gray-500);
            background: transparent;
            transition: all var(--transition);
            display: inline-flex;
            align-items: center;
            gap: 4px;
            height: 34px;
            white-space: nowrap;
            text-decoration: none;
        }
        .btn-reset-mini:hover {
            background: var(--osmi-gray-50);
            border-color: var(--osmi-gray-300);
            color: var(--osmi-gray-700);
        }
        .btn-reset-mini i {
            font-size: 0.8rem;
        }

        /* ==========================================================
           TABLE - LIGHT PREMIUM
           ========================================================== */
        .table-light-premium {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.82rem;
            margin-bottom: 0;
        }

        .table-light-premium thead th {
            background: var(--osmi-gray-50);
            color: var(--osmi-gray-600);
            font-weight: 700;
            font-size: 0.6rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 10px 14px;
            border-bottom: 2px solid var(--osmi-gray-200);
            white-space: nowrap;
            position: sticky;
            top: 0;
            z-index: 10;
        }

        .table-light-premium tbody td {
            padding: 10px 14px;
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

        .checkbox-custom {
            width: 18px;
            height: 18px;
            accent-color: var(--osmi-red);
            cursor: pointer;
            background: #ffffff;
        }

        /* ==========================================================
           STATUS BADGES - Light
           ========================================================== */
        .badge-status {
            font-weight: 700;
            padding: 3px 12px;
            border-radius: 30px;
            font-size: 0.6rem;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            display: inline-block;
        }
        .badge-status.verified   { background: rgba(5, 150, 105, 0.1); color: #059669; }
        .badge-status.pending    { background: rgba(245, 158, 11, 0.1); color: #d97706; }
        .badge-status.submitted  { background: rgba(59, 130, 246, 0.1); color: #2563eb; }
        .badge-status.rejected   { background: rgba(220, 38, 38, 0.1); color: #dc2626; }
        .badge-status.expired    { background: var(--osmi-gray-100); color: var(--osmi-gray-500); }
        .badge-status.uploaded   { background: rgba(99, 102, 241, 0.1); color: #4f46e5; }
        .badge-status.default    { background: var(--osmi-gray-100); color: var(--osmi-gray-500); }

        .doc-type-badge {
            display: inline-block;
            padding: 2px 10px;
            border-radius: 12px;
            background: var(--osmi-gray-100);
            border: 1px solid var(--osmi-gray-200);
            font-size: 0.6rem;
            font-weight: 600;
            color: var(--osmi-gray-600);
        }

        .file-link {
            color: var(--osmi-blue);
            font-weight: 600;
            text-decoration: none;
            transition: color 0.2s ease;
            font-size: 0.75rem;
        }
        .file-link:hover {
            color: var(--osmi-red);
            text-decoration: underline;
        }

        /* ==========================================================
           BULK ACTIONS - Light
           ========================================================== */
        .bulk-actions {
            padding: 10px 20px;
            background: var(--osmi-gray-50);
            border-top: 1px solid var(--osmi-gray-200);
            display: none;
            flex-wrap: wrap;
            align-items: center;
            gap: 10px;
        }
        .bulk-actions.show {
            display: flex;
        }
        .bulk-actions .bulk-info {
            font-weight: 600;
            color: var(--osmi-gray-600);
            font-size: 0.85rem;
        }
        .bulk-actions .bulk-info span {
            color: var(--osmi-red);
        }
        .bulk-actions .bulk-select {
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-md);
            padding: 4px 10px;
            font-size: 0.75rem;
            color: var(--osmi-gray-700);
            height: 32px;
            transition: border-color 0.2s;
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
            font-size: 0.8rem;
            padding: 4px 10px;
            transition: color 0.2s;
        }
        .btn-clear:hover {
            color: var(--osmi-red);
        }

        /* ==========================================================
           BUTTONS - Light
           ========================================================== */
        .btn {
            border-radius: var(--radius-md);
            font-weight: 600;
            transition: all var(--transition);
            padding: 5px 14px;
            font-size: 0.75rem;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.06);
        }
        .btn:active { transform: translateY(0); }

        .btn-success {
            background: #059669;
            border: none;
            color: #fff;
            box-shadow: 0 4px 12px rgba(5, 150, 105, 0.15);
        }
        .btn-success:hover { background: #047857; color: #fff; }

        .btn-danger {
            background: #dc2626;
            border: none;
            color: #fff;
        }
        .btn-danger:hover { background: #b91c1c; color: #fff; }

        .btn-primary {
            background: var(--osmi-blue);
            border: none;
            color: #fff;
        }
        .btn-primary:hover { background: var(--osmi-blue-light); color: #fff; }

        .btn-warning {
            background: #f59e0b;
            border: none;
            color: #1f2937;
        }
        .btn-warning:hover { background: #d97706; color: #fff; }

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
            padding: 3px 10px;
            font-size: 0.65rem;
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
           ALERTS - Light
           ========================================================== */
        .alert-light {
            border-radius: var(--radius-md);
            border: 1px solid var(--osmi-gray-200);
            padding: 14px 20px;
            background: #ffffff;
            border-left: 4px solid transparent;
            box-shadow: var(--shadow-sm);
            margin-bottom: 16px;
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
            font-size: 1.2rem;
        }
        .alert-light.alert-success .alert-icon { color: #059669; }
        .alert-light.alert-danger .alert-icon { color: var(--osmi-red); }

        /* ==========================================================
           MODALS - Light
           ========================================================== */
        .modal-content {
            border-radius: var(--radius-lg);
            border: 1px solid var(--osmi-gray-200);
            background: #ffffff;
            box-shadow: var(--shadow-lg);
        }
        .modal-header {
            border-bottom: 1px solid var(--osmi-gray-200);
            padding: 16px 24px;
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

        .modal .form-label {
            font-weight: 600;
            font-size: 0.8rem;
            color: var(--osmi-gray-700);
            margin-bottom: 4px;
        }
        .modal .form-control {
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-md);
            padding: 8px 14px;
            font-size: 0.85rem;
            color: var(--osmi-gray-800);
            transition: all var(--transition);
        }
        .modal .form-control:focus {
            border-color: var(--osmi-blue);
            box-shadow: 0 0 0 3px rgba(10, 43, 94, 0.08);
            color: var(--osmi-gray-800);
        }
        .modal .form-control::placeholder {
            color: var(--osmi-gray-400);
        }

        /* ==========================================================
           EMPTY STATE - Light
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
            .stat-card-mini .stat-number { font-size: 1.2rem; }
            .card-body-filter { padding: 12px 16px; }
            .table-light-premium thead th { font-size: 0.5rem; padding: 6px 8px; }
            .table-light-premium tbody td { padding: 6px 8px; font-size: 0.7rem; }
            .card-header-light { padding: 10px 16px; flex-direction: column; align-items: stretch; }
            .bulk-actions { flex-direction: column; align-items: stretch; }
            .back-to-top { bottom: 16px; right: 16px; width: 38px; height: 38px; font-size: 1rem; }
            .header-badge { font-size: 0.6rem; padding: 3px 10px; }
            .header-badge .badge-count { font-size: 0.7rem; }
        }

        @media (max-width: 768px) {
            .main-content { padding: 12px; }
            .page-header .subtitle { font-size: 0.8rem; }
        }

        @media (max-width: 480px) {
            .main-content { padding: 8px; }
            .page-header h2 { font-size: 1.1rem; }
            .stat-card-mini { padding: 8px 10px; }
            .stat-card-mini .stat-number { font-size: 1rem; }
            .stat-card-mini .stat-label { font-size: 0.5rem; }
            .table-light-premium thead th { font-size: 0.4rem; padding: 4px 4px; }
            .table-light-premium tbody td { padding: 4px 4px; font-size: 0.6rem; }
            .btn-sm { font-size: 0.5rem; padding: 2px 6px; }
            .badge-status { font-size: 0.5rem; padding: 2px 8px; }
            .back-to-top { bottom: 16px; right: 16px; width: 36px; height: 36px; font-size: 0.9rem; }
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
            <h5 class="mb-0 fw-bold text-osmi-gray-800">Document Management</h5>
            <div></div>
        </div>

        <!-- ========================================== -->
        <!-- ALERTS -->
        <!-- ========================================== -->
        <?php if ($flash_message): ?>
            <div class="alert-light alert-<?= strpos($flash_message, '✅') !== false ? 'success' : 'danger' ?> alert-dismissible fade show animate-fade-in" role="alert">
                <div class="d-flex align-items-center gap-3">
                    <i class="bi <?= strpos($flash_message, '✅') !== false ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill' ?> alert-icon"></i>
                    <span><?= $flash_message ?></span>
                    <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
                </div>
            </div>
        <?php endif; ?>

        <!-- ========================================== -->
        <!-- PAGE HEADER -->
        <!-- ========================================== -->
        <div class="page-header animate-fade-in">
            <div>
                <h2><i class="bi bi-file-earmark-text me-2"></i>Document Management</h2>
                <p class="subtitle">Manage all documents uploaded by applicants.</p>
            </div>
            <div class="header-actions">
                <span class="header-badge">
                    <i class="bi bi-file-earmark"></i>
                    <span class="badge-count"><?= number_format($stats['total'] ?? 0) ?></span>
                    <span>Total</span>
                </span>
                <span class="header-badge">
                    <i class="bi bi-check-circle" style="color: #059669;"></i>
                    <span class="badge-count"><?= $stats['verified'] ?? 0 ?></span>
                    <span>Verified</span>
                </span>
                <span class="header-badge">
                    <i class="bi bi-clock" style="color: #f59e0b;"></i>
                    <span class="badge-count"><?= ($stats['pending'] ?? 0) + ($stats['submitted'] ?? 0) ?></span>
                    <span>Pending</span>
                </span>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- STATS CARDS -->
        <!-- ========================================== -->
        <div class="row g-2 mb-4 animate-fade-in animate-fade-in-d1">
            <div class="col-md-2 col-4">
                <div class="stat-card-mini">
                    <span class="stat-icon verified"><i class="bi bi-check-circle-fill"></i></span>
                    <div class="stat-number"><?= $stats['verified'] ?? 0 ?></div>
                    <div class="stat-label">Verified</div>
                </div>
            </div>
            <div class="col-md-2 col-4">
                <div class="stat-card-mini">
                    <span class="stat-icon pending"><i class="bi bi-clock-fill"></i></span>
                    <div class="stat-number"><?= ($stats['pending'] ?? 0) + ($stats['submitted'] ?? 0) ?></div>
                    <div class="stat-label">Pending</div>
                </div>
            </div>
            <div class="col-md-2 col-4">
                <div class="stat-card-mini">
                    <span class="stat-icon rejected"><i class="bi bi-x-circle-fill"></i></span>
                    <div class="stat-number"><?= $stats['rejected'] ?? 0 ?></div>
                    <div class="stat-label">Rejected</div>
                </div>
            </div>
            <div class="col-md-2 col-4">
                <div class="stat-card-mini">
                    <span class="stat-icon expired"><i class="bi bi-clock-history"></i></span>
                    <div class="stat-number"><?= $stats['expired'] ?? 0 ?></div>
                    <div class="stat-label">Expired</div>
                </div>
            </div>
            <div class="col-md-2 col-4">
                <div class="stat-card-mini">
                    <span class="stat-icon total"><i class="bi bi-people-fill"></i></span>
                    <div class="stat-number"><?= $documents->num_rows ?></div>
                    <div class="stat-label">Showing</div>
                </div>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- FILTERS -->
        <!-- ========================================== -->
        <div class="card-light animate-fade-in animate-fade-in-d1">
            <div class="card-header-light">
                <div>
                    <i class="bi bi-funnel header-icon"></i> Filters
                </div>
                <div class="d-flex gap-1">
                    <?php if (!empty($_GET)): ?>
                        <a href="documents.php" class="btn-reset-mini">
                            <i class="bi bi-x-circle"></i> Clear All
                        </a>
                    <?php endif; ?>
                </div>
            </div>
            <div class="card-body-filter">
                <form method="GET" class="filter-form">
                    <div class="row g-1 align-items-end">
                        <div class="col-md-3 col-6">
                            <label class="form-label"><i class="bi bi-search me-1"></i> Search</label>
                            <input type="text" name="search" class="form-control" placeholder="Name, ID, Document..." 
                                   value="<?= htmlspecialchars($_GET['search'] ?? '') ?>">
                        </div>
                        <div class="col-md-3 col-6">
                            <label class="form-label"><i class="bi bi-tag me-1"></i> Status</label>
                            <select name="status" class="form-select">
                                <option value="">All Statuses</option>
                                <option value="Verified" <?= ($_GET['status'] ?? '') == 'Verified' ? 'selected' : '' ?>>Verified</option>
                                <option value="Pending" <?= ($_GET['status'] ?? '') == 'Pending' ? 'selected' : '' ?>>Pending</option>
                                <option value="Submitted" <?= ($_GET['status'] ?? '') == 'Submitted' ? 'selected' : '' ?>>Submitted</option>
                                <option value="Rejected" <?= ($_GET['status'] ?? '') == 'Rejected' ? 'selected' : '' ?>>Rejected</option>
                                <option value="Expired" <?= ($_GET['status'] ?? '') == 'Expired' ? 'selected' : '' ?>>Expired</option>
                            </select>
                        </div>
                        <div class="col-md-3 col-6">
                            <label class="form-label"><i class="bi bi-file-earmark me-1"></i> Document Type</label>
                            <select name="doc_type" class="form-select">
                                <option value="">All Types</option>
                                <?php foreach ($doc_types as $type): ?>
                                    <option value="<?= $type ?>" <?= ($_GET['doc_type'] ?? '') == $type ? 'selected' : '' ?>><?= $type ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3 col-6 d-flex align-items-end">
                            <div class="d-flex gap-1 w-100">
                                <button type="submit" class="btn-filter-mini w-100">
                                    <i class="bi bi-search"></i> Filter
                                </button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- BULK ACTIONS -->
        <!-- ========================================== -->
        <div class="bulk-actions" id="bulkActions">
            <span class="bulk-info">
                <i class="bi bi-check2-square"></i>
                <span id="selectedCount">0</span> selected
            </span>
            <form method="POST" class="d-flex flex-wrap gap-2 align-items-center" id="bulkForm">
                <input type="hidden" name="bulk_action" id="bulkAction" value="">
                <div id="selectedIdsContainer"></div>
                
                <select class="bulk-select" id="bulkActionSelect" onchange="handleBulkAction(this.value)">
                    <option value="">Bulk Actions</option>
                    <option value="verify">✅ Verify Selected</option>
                    <?php if (isAdmin()): ?>
                        <option value="delete" style="color: #dc2626;">🗑️ Delete Selected</option>
                    <?php endif; ?>
                </select>
                
                <button type="button" class="btn-clear" onclick="clearSelection()">
                    <i class="bi bi-x-lg"></i> Clear
                </button>
            </form>
        </div>

        <!-- ========================================== -->
        <!-- DOCUMENTS TABLE -->
        <!-- ========================================== -->
        <div class="card-light animate-fade-in animate-fade-in-d2">
            <div class="card-header-light">
                <div>
                    <i class="bi bi-list-ul header-icon"></i> All Documents
                </div>
                <span class="badge" style="background: var(--osmi-gray-100); color: var(--osmi-gray-500); padding: 4px 14px; border-radius: 30px;">
                    <i class="bi bi-file-earmark me-1"></i> <?= $documents->num_rows ?> Records
                </span>
            </div>
            <div class="card-body-light">
                <div class="table-responsive">
                    <table class="table-light-premium">
                        <thead>
                            <tr>
                                <th style="width:40px;">
                                    <input type="checkbox" class="checkbox-custom" id="selectAll" onchange="toggleAll(this)">
                                </th>
                                <th>Applicant</th>
                                <th>Document</th>
                                <th>File</th>
                                <th>Status</th>
                                <th>Uploaded</th>
                                <th class="text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($documents->num_rows > 0): ?>
                                <?php while($doc = $documents->fetch_assoc()): 
                                    $is_verified = ($doc['status'] == 'Verified');
                                    $is_rejected = ($doc['status'] == 'Rejected');
                                    $can_verify = (!$is_verified && !$is_rejected);
                                ?>
                                    <tr>
                                        <td>
                                            <?php if ($can_verify): ?>
                                                <input type="checkbox" class="checkbox-custom row-checkbox" value="<?= $doc['id'] ?>" onchange="updateBulkActions()">
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div>
                                                <span class="fw-bold" style="font-size:0.78rem; color: var(--osmi-gray-800);"><?= htmlspecialchars($doc['full_name']) ?></span>
                                                <div class="text-muted small" style="font-size:0.65rem;"><?= htmlspecialchars($doc['unique_id']) ?></div>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="doc-type-badge"><?= htmlspecialchars($doc['doc_type']) ?></span>
                                        </td>
                                        <td>
                                            <?php if (!empty($doc['file_path'])): ?>
                                                <a href="<?= $doc['file_path'] ?>" target="_blank" class="file-link">
                                                    <i class="bi bi-file-earmark"></i> <?= htmlspecialchars($doc['file_name']) ?>
                                                </a>
                                            <?php else: ?>
                                                <span class="text-muted small">No file</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="badge-status <?= getStatusBadgeClass($doc['status']) ?>">
                                                <?= $doc['status'] ?>
                                            </span>
                                            <?php if ($doc['status'] == 'Rejected' && !empty($doc['rejection_reason'])): ?>
                                                <div class="text-muted small" style="font-size:0.55rem; margin-top:2px;">
                                                    <i class="bi bi-info-circle"></i> <?= htmlspecialchars($doc['rejection_reason']) ?>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div style="font-size:0.65rem; color: var(--osmi-gray-500);">
                                                <i class="bi bi-calendar3 me-1"></i>
                                                <?= date('M d, Y', strtotime($doc['uploaded_at'])) ?>
                                            </div>
                                        </td>
                                        <td class="text-center">
                                            <div class="d-flex flex-wrap gap-1 justify-content-center">
                                                <?php if ($can_verify): ?>
                                                    <a href="?action=verify&id=<?= $doc['id'] ?>" class="btn btn-success btn-sm" 
                                                       onclick="return confirm('Verify this document?')" title="Verify">
                                                        <i class="bi bi-check-circle"></i>
                                                    </a>
                                                    <button class="btn btn-warning btn-sm" 
                                                            onclick="openRejectModal(<?= $doc['id'] ?>, '<?= addslashes($doc['doc_type']) ?>')" 
                                                            title="Reject">
                                                        <i class="bi bi-x-circle"></i>
                                                    </button>
                                                <?php endif; ?>
                                                <?php if (isAdmin()): ?>
                                                    <a href="?action=delete&id=<?= $doc['id'] ?>" class="btn btn-danger btn-sm" 
                                                       onclick="return confirm('Delete this document permanently?')" title="Delete">
                                                        <i class="bi bi-trash"></i>
                                                    </a>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="7" class="text-center py-5 empty-state">
                                        <i class="bi bi-inbox d-block mb-2"></i>
                                        <h5>No documents found</h5>
                                        <p>Try adjusting your filters or search criteria.</p>
                                        <?php if (!empty($_GET)): ?>
                                            <a href="documents.php" class="btn btn-primary btn-sm" style="background: var(--osmi-red); border: none; color: #fff;">
                                                <i class="bi bi-arrow-counterclockwise"></i> Clear Filters
                                            </a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- FOOTER -->
        <!-- ========================================== -->
        <div class="text-center text-muted small mt-4 pt-3 border-top" style="color: var(--osmi-gray-500) !important; border-color: var(--osmi-gray-200) !important;">
            <i class="bi bi-clock me-1"></i> Page loaded: <?= date('Y-m-d H:i:s') ?>
            <span class="mx-2">|</span>
            <i class="bi bi-file-earmark me-1"></i> <?= number_format($stats['total'] ?? 0) ?> total documents
        </div>
    </div>

    <!-- ========================================== -->
    <!-- REJECT MODAL -->
    <!-- ========================================== -->
    <div class="modal fade" id="rejectModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-x-circle text-danger me-2" style="color: #dc2626 !important;"></i>Reject Document
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-3">Please provide a reason for rejecting this document.</p>
                    <form id="rejectForm">
                        <input type="hidden" name="doc_id" id="rejectDocId" value="">
                        <div class="mb-3">
                            <label class="form-label">Rejection Reason <span class="text-danger">*</span></label>
                            <textarea name="reason" id="rejectReason" class="form-control" rows="3" 
                                      placeholder="Explain why this document is being rejected..." required></textarea>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-danger" onclick="submitReject()">
                        <i class="bi bi-x-circle"></i> Reject Document
                    </button>
                </div>
            </div>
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
        // SELECT ALL
        // ==========================================
        function toggleAll(masterCheckbox) {
            document.querySelectorAll('.row-checkbox').forEach(cb => {
                cb.checked = masterCheckbox.checked;
            });
            updateBulkActions();
        }

        // ==========================================
        // UPDATE BULK ACTIONS
        // ==========================================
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

        // ==========================================
        // CLEAR SELECTION
        // ==========================================
        function clearSelection() {
            document.querySelectorAll('.row-checkbox').forEach(cb => cb.checked = false);
            const selectAll = document.getElementById('selectAll');
            if (selectAll) selectAll.checked = false;
            updateBulkActions();
        }

        // ==========================================
        // HANDLE BULK ACTION
        // ==========================================
        function handleBulkAction(value) {
            if (!value) return;
            
            const form = document.getElementById('bulkForm');
            const actionInput = document.getElementById('bulkAction');
            const select = document.getElementById('bulkActionSelect');
            
            if (value === 'delete') {
                const count = document.querySelectorAll('.row-checkbox:checked').length;
                if (!confirm(`⚠️ Are you sure you want to DELETE ${count} document(s)? This action cannot be undone!`)) {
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
        // REJECT MODAL
        // ==========================================
        let rejectModal = null;

        function openRejectModal(docId, docType) {
            document.getElementById('rejectDocId').value = docId;
            document.getElementById('rejectReason').value = '';
            
            const titleEl = document.querySelector('#rejectModal .modal-title');
            if (titleEl) {
                titleEl.innerHTML = '<i class="bi bi-x-circle text-danger me-2" style="color: #dc2626 !important;"></i>Reject ' + docType;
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
            const url = '?action=reject&id=' + docId + '&reason=' + encodeURIComponent(reason);
            window.location.href = url;
        }

        // ==========================================
        // KEYBOARD SHORTCUTS
        // ==========================================
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                if (rejectModal) rejectModal.hide();
                const sidebar = document.getElementById('appSidebar');
                if (window.innerWidth <= 992 && sidebar && sidebar.classList.contains('open')) {
                    closeSidebar();
                }
            }
            if ((e.ctrlKey || e.metaKey) && e.key === 'f') {
                e.preventDefault();
                const searchInput = document.querySelector('input[name="search"]');
                if (searchInput) searchInput.focus();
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
            
            // Initialize bulk actions
            updateBulkActions();
        });
    </script>
</body>
</html>