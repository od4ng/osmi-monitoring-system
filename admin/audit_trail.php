<?php
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

$conn = getConnection();

$where_conditions = [];
$params = [];
$types = "";

$action_filter = isset($_GET['action']) && !empty($_GET['action']) ? $_GET['action'] : '';
if ($action_filter) {
    $where_conditions[] = "al.action = ?";
    $params[] = $action_filter;
    $types .= "s";
}

$table_filter = isset($_GET['table']) && !empty($_GET['table']) ? $_GET['table'] : '';
if ($table_filter) {
    $where_conditions[] = "al.table_name = ?";
    $params[] = $table_filter;
    $types .= "s";
}

$user_filter = isset($_GET['user']) && !empty($_GET['user']) ? intval($_GET['user']) : 0;
if ($user_filter > 0) {
    $where_conditions[] = "al.user_id = ?";
    $params[] = $user_filter;
    $types .= "i";
}

$date_from = isset($_GET['date_from']) && !empty($_GET['date_from']) ? $_GET['date_from'] : '';
if ($date_from) {
    $where_conditions[] = "DATE(al.created_at) >= ?";
    $params[] = $date_from;
    $types .= "s";
}

$date_to = isset($_GET['date_to']) && !empty($_GET['date_to']) ? $_GET['date_to'] : '';
if ($date_to) {
    $where_conditions[] = "DATE(al.created_at) <= ?";
    $params[] = $date_to;
    $types .= "s";
}

$search = isset($_GET['search']) && !empty($_GET['search']) ? $_GET['search'] : '';
if ($search) {
    $search_param = "%$search%";
    $where_conditions[] = "(al.details LIKE ? OR u.full_name LIKE ? OR u.username LIKE ? OR al.table_name LIKE ? OR al.action LIKE ?)";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $types .= "sssss";
}

$where_sql = !empty($where_conditions) ? "WHERE " . implode(" AND ", $where_conditions) : "";

$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = isset($_GET['limit']) ? intval($_GET['limit']) : 50;
$offset = ($page - 1) * $limit;

$count_sql = "
    SELECT COUNT(*) as total 
    FROM audit_logs al
    LEFT JOIN users u ON al.user_id = u.id
    $where_sql
";
$count_stmt = $conn->prepare($count_sql);
if (!empty($params)) {
    $count_stmt->bind_param($types, ...$params);
}
$count_stmt->execute();
$total_logs = $count_stmt->get_result()->fetch_assoc()['total'];
$total_pages = ceil($total_logs / $limit);
$count_stmt->close();

$logs_sql = "
    SELECT al.*, u.username, u.full_name 
    FROM audit_logs al
    LEFT JOIN users u ON al.user_id = u.id
    $where_sql
    ORDER BY al.id DESC
    LIMIT ? OFFSET ?
";
$logs_stmt = $conn->prepare($logs_sql);
$params[] = $limit;
$params[] = $offset;
$types .= "ii";
if (!empty($params)) {
    $logs_stmt->bind_param($types, ...$params);
}
$logs_stmt->execute();
$logs = $logs_stmt->get_result();
$logs_stmt->close();

$actions_result = $conn->query("SELECT DISTINCT action FROM audit_logs ORDER BY action");
$tables_result = $conn->query("SELECT DISTINCT table_name FROM audit_logs ORDER BY table_name");
$users_result = $conn->query("SELECT id, full_name, username FROM users ORDER BY full_name");

$stats_sql = "
    SELECT 
        action,
        COUNT(*) as count
    FROM audit_logs
    GROUP BY action
    ORDER BY count DESC
";
$stats_result = $conn->query($stats_sql);
$stats = [];
while ($row = $stats_result->fetch_assoc()) {
    $stats[$row['action']] = $row['count'];
}

$recent_query = $conn->query("
    SELECT al.*, u.full_name 
    FROM audit_logs al
    LEFT JOIN users u ON al.user_id = u.id
    ORDER BY al.id DESC
    LIMIT 5
");
$recent_activities = $recent_query->fetch_all(MYSQLI_ASSOC);

if (isset($_GET['export']) && $_GET['export'] == 'csv') {
    $filename = date('Y-m-d') . "_audit_trail.csv";
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    
    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF");
    fputcsv($output, ['ID', 'User', 'Action', 'Table', 'Record ID', 'Details', 'IP Address', 'Date & Time']);
    
    $export_sql = "
        SELECT al.*, u.full_name 
        FROM audit_logs al
        LEFT JOIN users u ON al.user_id = u.id
        $where_sql
        ORDER BY al.id DESC
    ";
    $export_stmt = $conn->prepare($export_sql);
    $export_params = array_slice($params, 0, -2);
    $export_types = substr($types, 0, -2);
    if (!empty($export_params)) {
        $export_stmt->bind_param($export_types, ...$export_params);
    }
    $export_stmt->execute();
    $export_result = $export_stmt->get_result();
    
    while ($row = $export_result->fetch_assoc()) {
        fputcsv($output, [
            $row['id'],
            $row['full_name'] ?? 'System',
            $row['action'],
            $row['table_name'],
            $row['record_id'],
            $row['details'],
            $row['ip_address'],
            $row['created_at']
        ]);
    }
    $export_stmt->close();
    fclose($output);
    
    logAudit($_SESSION['user_id'], 'EXPORT', 'audit_trail', 0, "Exported audit trail logs");
    exit();
}

function getActionBadgeClass($action) {
    $action = strtolower($action);
    if ($action === 'insert') return 'insert';
    if ($action === 'update') return 'update';
    if ($action === 'delete') return 'delete';
    if ($action === 'login') return 'login';
    if ($action === 'export') return 'export';
    if ($action === 'bulk_update' || $action === 'bulk_delete') return 'bulk';
    if ($action === 'logout') return 'logout';
    return 'default';
}

function getActionIcon($action) {
    $action = strtolower($action);
    $icons = [
        'insert' => 'bi-plus-circle',
        'update' => 'bi-pencil-square',
        'delete' => 'bi-trash',
        'login' => 'bi-box-arrow-in-right',
        'logout' => 'bi-box-arrow-right',
        'export' => 'bi-download',
        'bulk_update' => 'bi-check-all',
        'bulk_delete' => 'bi-trash3'
    ];
    return $icons[$action] ?? 'bi-record-circle';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Audit Trail - OSMI</title>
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
            gap: 10px;
            flex-wrap: wrap;
        }

        /* Stats badges - light */
        .stat-badge {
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
        .stat-badge .stat-count {
            font-weight: 800;
            font-size: 0.85rem;
            color: var(--osmi-gray-800);
        }
        .stat-badge .stat-label {
            color: var(--osmi-gray-500);
        }
        .stat-badge .stat-action {
            padding: 2px 8px;
            border-radius: 20px;
            font-size: 0.55rem;
            font-weight: 700;
            text-transform: uppercase;
        }
        .stat-action.insert { background: rgba(5, 150, 105, 0.1); color: #059669; }
        .stat-action.update { background: rgba(245, 158, 11, 0.1); color: #d97706; }
        .stat-action.delete { background: rgba(220, 38, 38, 0.1); color: #dc2626; }
        .stat-action.login { background: rgba(59, 130, 246, 0.1); color: #2563eb; }
        .stat-action.export { background: rgba(99, 102, 241, 0.1); color: #4f46e5; }
        .stat-action.bulk { background: rgba(236, 72, 153, 0.1); color: #db2777; }
        .stat-action.logout { background: rgba(168, 85, 247, 0.1); color: #9333ea; }
        .stat-action.default { background: var(--osmi-gray-100); color: var(--osmi-gray-500); }

        /* ==========================================================
           FILTER CARD - Light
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
            padding: 16px 22px;
        }

        /* Filter form - light */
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
            font-size: 0.82rem;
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
        .filter-form .input-group .input-group-text {
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            border-right: none;
            border-radius: var(--radius-md) 0 0 var(--radius-md);
            padding: 4px 10px;
            color: var(--osmi-gray-500);
            font-size: 0.8rem;
        }
        .filter-form .input-group .form-control {
            border-radius: 0 var(--radius-md) var(--radius-md) 0;
            border-left: none;
        }

        .btn-filter-mini {
            background: var(--osmi-red);
            border: none;
            border-radius: var(--radius-md);
            padding: 5px 14px;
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

        .btn-export-mini {
            background: rgba(5, 150, 105, 0.08);
            border: 1px solid rgba(5, 150, 105, 0.2);
            border-radius: var(--radius-md);
            padding: 5px 14px;
            font-weight: 600;
            font-size: 0.75rem;
            color: #059669;
            transition: all var(--transition);
            display: inline-flex;
            align-items: center;
            gap: 4px;
            height: 34px;
            white-space: nowrap;
            text-decoration: none;
        }
        .btn-export-mini:hover {
            background: rgba(5, 150, 105, 0.12);
            color: #047857;
            border-color: rgba(5, 150, 105, 0.3);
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

        .user-avatar-sm {
            width: 28px;
            height: 28px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--osmi-blue), var(--osmi-blue-light));
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.6rem;
            font-weight: 700;
            flex-shrink: 0;
            border: 1px solid var(--osmi-gray-200);
        }

        /* Action badges - light */
        .badge-action {
            font-weight: 700;
            padding: 2px 10px;
            border-radius: 20px;
            font-size: 0.55rem;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        .badge-action.insert { background: rgba(5, 150, 105, 0.1); color: #059669; }
        .badge-action.update { background: rgba(245, 158, 11, 0.1); color: #d97706; }
        .badge-action.delete { background: rgba(220, 38, 38, 0.1); color: #dc2626; }
        .badge-action.login { background: rgba(59, 130, 246, 0.1); color: #2563eb; }
        .badge-action.logout { background: rgba(168, 85, 247, 0.1); color: #9333ea; }
        .badge-action.export { background: rgba(99, 102, 241, 0.1); color: #4f46e5; }
        .badge-action.bulk { background: rgba(236, 72, 153, 0.1); color: #db2777; }
        .badge-action.default { background: var(--osmi-gray-100); color: var(--osmi-gray-500); }

        .badge-table {
            display: inline-block;
            padding: 2px 10px;
            border-radius: 12px;
            background: var(--osmi-gray-100);
            border: 1px solid var(--osmi-gray-200);
            font-size: 0.6rem;
            font-weight: 600;
            color: var(--osmi-gray-600);
        }

        /* ==========================================================
           PAGINATION - Light
           ========================================================== */
        .pagination .page-link {
            border-radius: var(--radius-md);
            margin: 0 2px;
            border: 1px solid var(--osmi-gray-200);
            color: var(--osmi-gray-600);
            font-weight: 500;
            font-size: 0.75rem;
            padding: 5px 12px;
            transition: all 0.2s ease;
            background: #ffffff;
        }
        .pagination .page-link:hover {
            background: var(--osmi-gray-50);
            color: var(--osmi-gray-800);
            border-color: var(--osmi-gray-300);
            transform: translateY(-1px);
        }
        .pagination .page-item.active .page-link {
            background: var(--osmi-red);
            border-color: var(--osmi-red);
            color: #fff;
        }
        .pagination .page-item.disabled .page-link {
            color: var(--osmi-gray-400);
            cursor: not-allowed;
            opacity: 0.5;
        }

        .limit-select {
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-md);
            padding: 3px 24px 3px 10px;
            font-size: 0.75rem;
            color: var(--osmi-gray-700);
            height: 30px;
            appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='10' height='6'%3E%3Cpath d='M0 0l5 6 5-6z' fill='%2364748b'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 8px center;
            cursor: pointer;
        }
        .limit-select:focus {
            border-color: var(--osmi-blue);
            outline: none;
            box-shadow: 0 0 0 2px rgba(10, 43, 94, 0.08);
        }
        .limit-select option {
            background: #ffffff;
            color: var(--osmi-gray-700);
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
           LEGEND - Light
           ========================================================== */
        .legend-container {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            align-items: center;
        }
        .legend-container .legend-label {
            color: var(--osmi-gray-500);
            font-size: 0.65rem;
            font-weight: 600;
            margin-right: 4px;
        }

        /* ==========================================================
           RESPONSIVE
           ========================================================== */
        @media (max-width: 992px) {
            .page-header { flex-direction: column; align-items: stretch; }
            .page-header h2 { font-size: 1.3rem; }
            .card-body-light { padding: 12px 16px; }
            .card-header-light { padding: 10px 16px; flex-direction: column; align-items: stretch; }
            .table-light-premium thead th { font-size: 0.5rem; padding: 6px 8px; }
            .table-light-premium tbody td { padding: 6px 8px; font-size: 0.7rem; }
            .filter-form .row > div { margin-bottom: 6px; }
            .back-to-top { bottom: 16px; right: 16px; width: 38px; height: 38px; font-size: 1rem; }
            .stat-badge { font-size: 0.6rem; padding: 3px 10px; }
            .stat-badge .stat-count { font-size: 0.7rem; }
        }

        @media (max-width: 768px) {
            .main-content { padding: 12px; }
            .page-header .subtitle { font-size: 0.8rem; }
        }

        @media (max-width: 480px) {
            .main-content { padding: 8px; }
            .page-header h2 { font-size: 1.1rem; }
            .table-light-premium thead th { font-size: 0.4rem; padding: 4px 4px; }
            .table-light-premium tbody td { padding: 4px 4px; font-size: 0.6rem; }
            .badge-action { font-size: 0.45rem; padding: 1px 6px; }
            .user-avatar-sm { width: 20px; height: 20px; font-size: 0.45rem; }
            .back-to-top { bottom: 16px; right: 16px; width: 36px; height: 36px; font-size: 0.9rem; }
            .stat-badge { font-size: 0.5rem; padding: 2px 8px; }
            .stat-badge .stat-count { font-size: 0.6rem; }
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
            <h5 class="mb-0 fw-bold text-osmi-gray-800">Audit Trail</h5>
            <div></div>
        </div>

        <!-- ========================================== -->
        <!-- PAGE HEADER -->
        <!-- ========================================== -->
        <div class="page-header animate-fade-in">
            <div>
                <h2><i class="bi bi-list-ul me-2"></i>Audit Trail</h2>
                <p class="subtitle">Complete history of all user actions across the system.</p>
            </div>
            <div class="header-actions">
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <span class="stat-badge">
                        <i class="bi bi-database"></i>
                        <span class="stat-count"><?= number_format($total_logs) ?></span>
                        <span class="stat-label">Records</span>
                    </span>
                    <?php foreach (array_slice($stats, 0, 3) as $action => $count): ?>
                        <span class="stat-badge">
                            <span class="stat-action <?= getActionBadgeClass($action) ?>"><?= strtoupper($action) ?></span>
                            <span class="stat-count"><?= $count ?></span>
                        </span>
                    <?php endforeach; ?>
                    <?php if (count($stats) > 3): ?>
                        <span class="stat-badge">
                            <span class="stat-label">+<?= count($stats) - 3 ?> more</span>
                        </span>
                    <?php endif; ?>
                    <a href="?export=csv<?= !empty($_GET) ? '&' . http_build_query(array_diff_key($_GET, ['export' => ''])) : '' ?>" class="btn-export-mini">
                        <i class="bi bi-download"></i> Export
                    </a>
                </div>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- FILTER CARD -->
        <!-- ========================================== -->
        <div class="card-light animate-fade-in animate-fade-in-d1">
            <div class="card-header-light">
                <div>
                    <i class="bi bi-funnel header-icon"></i> Filters
                </div>
                <div class="d-flex gap-1">
                    <?php if (!empty($_GET)): ?>
                        <a href="audit_trail.php" class="btn-reset-mini">
                            <i class="bi bi-x-circle"></i> Clear All
                        </a>
                    <?php endif; ?>
                </div>
            </div>
            <div class="card-body-light">
                <form method="GET" class="filter-form" id="filterForm">
                    <div class="row g-1 align-items-end">
                        <div class="col-md-2 col-6">
                            <label class="form-label"><i class="bi bi-tag me-1"></i> Action</label>
                            <select name="action" class="form-select" onchange="this.form.submit()">
                                <option value="">All Actions</option>
                                <?php while($row = $actions_result->fetch_assoc()): ?>
                                    <option value="<?= $row['action'] ?>" <?= $action_filter == $row['action'] ? 'selected' : '' ?>><?= ucfirst($row['action']) ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="col-md-2 col-6">
                            <label class="form-label"><i class="bi bi-table me-1"></i> Table</label>
                            <select name="table" class="form-select" onchange="this.form.submit()">
                                <option value="">All Tables</option>
                                <?php while($row = $tables_result->fetch_assoc()): ?>
                                    <option value="<?= $row['table_name'] ?>" <?= $table_filter == $row['table_name'] ? 'selected' : '' ?>><?= $row['table_name'] ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="col-md-2 col-6">
                            <label class="form-label"><i class="bi bi-person me-1"></i> User</label>
                            <select name="user" class="form-select" onchange="this.form.submit()">
                                <option value="">All Users</option>
                                <?php while($row = $users_result->fetch_assoc()): ?>
                                    <option value="<?= $row['id'] ?>" <?= $user_filter == $row['id'] ? 'selected' : '' ?>><?= htmlspecialchars($row['full_name'] ?? $row['username']) ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="col-md-2 col-6">
                            <label class="form-label"><i class="bi bi-calendar-start me-1"></i> From</label>
                            <input type="date" name="date_from" class="form-control" value="<?= $date_from ?>" onchange="this.form.submit()">
                        </div>
                        <div class="col-md-2 col-6">
                            <label class="form-label"><i class="bi bi-calendar-end me-1"></i> To</label>
                            <input type="date" name="date_to" class="form-control" value="<?= $date_to ?>" onchange="this.form.submit()">
                        </div>
                        <div class="col-md-2 col-6">
                            <label class="form-label"><i class="bi bi-search me-1"></i> Search</label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="bi bi-search"></i></span>
                                <input type="text" name="search" class="form-control" placeholder="Search..." value="<?= htmlspecialchars($search) ?>" onchange="this.form.submit()">
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- LOGS TABLE -->
        <!-- ========================================== -->
        <div class="card-light animate-fade-in animate-fade-in-d2">
            <div class="card-header-light">
                <div>
                    <i class="bi bi-clock-history header-icon"></i> Activity Log
                </div>
                <div class="d-flex gap-2 align-items-center">
                    <span class="text-muted small">
                        <?= $total_logs > 0 ? (($page - 1) * $limit + 1) : 0 ?> - <?= min($page * $limit, $total_logs) ?> of <?= number_format($total_logs) ?>
                    </span>
                </div>
            </div>
            <div class="card-body-light p-0">
                <div class="table-responsive">
                    <table class="table-light-premium" id="auditTable">
                        <thead>
                            <tr>
                                <th style="width:45px;">#</th>
                                <th style="width:130px;">User</th>
                                <th style="width:85px;">Action</th>
                                <th style="width:90px;">Table</th>
                                <th>Details</th>
                                <th style="width:155px;">Date &amp; Time</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($logs->num_rows > 0): ?>
                                <?php while($row = $logs->fetch_assoc()): 
                                    $user_initial = strtoupper(substr($row['full_name'] ?? $row['username'] ?? 'S', 0, 1));
                                ?>
                                    <tr>
                                        <td><span class="fw-bold text-muted" style="font-size:0.65rem; color: var(--osmi-gray-400) !important;">#<?= $row['id'] ?></span></td>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <div class="user-avatar-sm"><?= $user_initial ?></div>
                                                <span style="font-size:0.78rem;font-weight:500; color: var(--osmi-gray-800);">
                                                    <?= htmlspecialchars($row['full_name'] ?? $row['username'] ?? 'System') ?>
                                                </span>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="badge-action <?= getActionBadgeClass($row['action']) ?>">
                                                <i class="bi <?= getActionIcon($row['action']) ?>"></i>
                                                <?= htmlspecialchars($row['action']) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="badge-table">
                                                <?= htmlspecialchars($row['table_name']) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div style="max-width:350px;white-space:normal;word-break:break-word;font-size:0.75rem;color:var(--osmi-gray-700);">
                                                <?= htmlspecialchars($row['details'] ?? '') ?>
                                                <?php if ($row['record_id'] > 0): ?>
                                                    <span class="text-muted" style="font-size:0.6rem; color: var(--osmi-gray-400) !important;">
                                                        <i class="bi bi-hash"></i> <?= $row['record_id'] ?>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="d-flex flex-column gap-0">
                                                <div class="d-flex align-items-center gap-1">
                                                    <i class="bi bi-clock text-muted" style="font-size:0.65rem; color: var(--osmi-gray-400) !important;"></i>
                                                    <span style="font-size:0.65rem;color:var(--osmi-gray-600);">
                                                        <?= date('M d, Y h:i A', strtotime($row['created_at'])) ?>
                                                    </span>
                                                </div>
                                                <?php if (!empty($row['ip_address'])): ?>
                                                    <div class="text-muted" style="font-size:0.5rem; color: var(--osmi-gray-400) !important;">
                                                        <i class="bi bi-globe2"></i> <?= $row['ip_address'] ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" class="text-center py-5 empty-state">
                                        <i class="bi bi-inbox d-block mb-2"></i>
                                        <h5>No audit logs found</h5>
                                        <p>Try adjusting your filters or search criteria.</p>
                                        <?php if (!empty($_GET)): ?>
                                            <a href="audit_trail.php" class="btn btn-primary btn-sm" style="background: var(--osmi-red); border: none; color: #fff;">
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
        <!-- PAGINATION -->
        <!-- ========================================== -->
        <?php if ($total_pages > 1): ?>
            <div class="d-flex flex-wrap justify-content-between align-items-center mt-3 animate-fade-in animate-fade-in-d2">
                <div class="d-flex align-items-center gap-2">
                    <span class="text-muted small fw-semibold" style="color: var(--osmi-gray-500) !important;">Show:</span>
                    <select class="limit-select" onchange="updateLimit(this.value)">
                        <option value="25" <?= $limit == 25 ? 'selected' : '' ?>>25</option>
                        <option value="50" <?= $limit == 50 ? 'selected' : '' ?>>50</option>
                        <option value="100" <?= $limit == 100 ? 'selected' : '' ?>>100</option>
                        <option value="200" <?= $limit == 200 ? 'selected' : '' ?>>200</option>
                    </select>
                    <span class="text-muted small" style="color: var(--osmi-gray-500) !important;">per page</span>
                </div>
                <nav>
                    <ul class="pagination pagination-sm mb-0">
                        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>">
                                <i class="bi bi-chevron-left"></i>
                            </a>
                        </li>
                        <?php 
                        $start_page = max(1, $page - 2);
                        $end_page = min($total_pages, $page + 2);
                        if ($start_page > 1): ?>
                            <li class="page-item"><a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => 1])) ?>">1</a></li>
                            <?php if ($start_page > 2): ?>
                                <li class="page-item disabled"><span class="page-link">…</span></li>
                            <?php endif; ?>
                        <?php endif; ?>
                        <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
                            <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                                <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>"><?= $i ?></a>
                            </li>
                        <?php endfor; ?>
                        <?php if ($end_page < $total_pages): ?>
                            <?php if ($end_page < $total_pages - 1): ?>
                                <li class="page-item disabled"><span class="page-link">…</span></li>
                            <?php endif; ?>
                            <li class="page-item"><a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $total_pages])) ?>"><?= $total_pages ?></a></li>
                        <?php endif; ?>
                        <li class="page-item <?= $page >= $total_pages ? 'disabled' : '' ?>">
                            <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>">
                                <i class="bi bi-chevron-right"></i>
                            </a>
                        </li>
                    </ul>
                </nav>
            </div>
        <?php endif; ?>

        <!-- ========================================== -->
        <!-- LEGEND -->
        <!-- ========================================== -->
        <div class="mt-3 animate-fade-in animate-fade-in-d2">
            <div class="legend-container">
                <span class="legend-label">Legend:</span>
                <span class="badge-action insert"><i class="bi bi-plus-circle"></i> INSERT</span>
                <span class="badge-action update"><i class="bi bi-pencil-square"></i> UPDATE</span>
                <span class="badge-action delete"><i class="bi bi-trash"></i> DELETE</span>
                <span class="badge-action login"><i class="bi bi-box-arrow-in-right"></i> LOGIN</span>
                <span class="badge-action logout"><i class="bi bi-box-arrow-right"></i> LOGOUT</span>
                <span class="badge-action export"><i class="bi bi-download"></i> EXPORT</span>
                <span class="badge-action bulk"><i class="bi bi-check-all"></i> BULK</span>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- FOOTER -->
        <!-- ========================================== -->
        <div class="text-center text-muted small mt-4 pt-3 border-top" style="color: var(--osmi-gray-500) !important; border-color: var(--osmi-gray-200) !important;">
            <i class="bi bi-clock me-1"></i> Page loaded: <?= date('Y-m-d H:i:s') ?>
            <span class="mx-2">|</span>
            <i class="bi bi-database me-1"></i> <?= number_format($total_logs) ?> total records
            <?php if (!empty($_GET)): ?>
                <span class="mx-2">|</span>
                <span class="badge" style="background: rgba(201, 34, 44, 0.08); color: var(--osmi-red);">Filtered</span>
            <?php endif; ?>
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

        // ==========================================
        // SIDEBAR TOGGLE (uses global toggleSidebar)
        // ==========================================

        // ==========================================
        // LIMIT / PER PAGE
        // ==========================================
        function updateLimit(value) {
            const params = new URLSearchParams(window.location.search);
            params.set('limit', value);
            params.set('page', '1');
            window.location.href = '?' + params.toString();
        }

        // ==========================================
        // BACK TO TOP
        // ==========================================
        const backToTopBtn = document.getElementById('backToTop');
        window.addEventListener('scroll', function() {
            if (backToTopBtn) {
                backToTopBtn.style.display = window.scrollY > 300 ? 'flex' : 'none';
            }
        });

        // ==========================================
        // KEYBOARD SHORTCUTS
        // ==========================================
        document.addEventListener('keydown', function(e) {
            if ((e.ctrlKey || e.metaKey) && e.key === 'f') {
                e.preventDefault();
                const searchInput = document.querySelector('input[name="search"]');
                if (searchInput) searchInput.focus();
            }
            if (e.key === 'Escape') {
                const searchInput = document.querySelector('input[name="search"]');
                if (searchInput && document.activeElement === searchInput) {
                    searchInput.blur();
                }
                const sidebar = document.getElementById('appSidebar');
                if (window.innerWidth <= 992 && sidebar && sidebar.classList.contains('open')) {
                    closeSidebar();
                }
            }
        });

        // ==========================================
        // AUTO-SUBMIT ON CHANGE
        // ==========================================
        document.querySelectorAll('.filter-form select, .filter-form input[type="date"]').forEach(el => {
            el.addEventListener('change', function() {
                this.form.submit();
            });
        });

        // ==========================================
        // SEARCH WITH DEBOUNCE
        // ==========================================
        let searchTimeout;
        document.querySelector('input[name="search"]')?.addEventListener('input', function() {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(() => {
                this.form.submit();
            }, 500);
        });
    </script>
</body>
</html>