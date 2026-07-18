<?php
// ==========================================
// ADMIN NOTIFICATIONS PAGE - LIGHT THEME
// ==========================================
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';
require_once '../includes/notification_functions.php';

// Check if logged in as admin
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') {
    header('Location: ../login.php');
    exit();
}

$conn = getConnection();
$user_id = $_SESSION['user_id'];

// ==========================================
// HANDLE ACTIONS
// ==========================================

// Mark single notification as read
if (isset($_GET['action']) && $_GET['action'] === 'mark_read' && isset($_GET['id'])) {
    $notification_id = intval($_GET['id']);
    markNotificationRead($notification_id, $user_id);
    header('Location: notifications.php');
    exit();
}

// Mark all as read
if (isset($_GET['action']) && $_GET['action'] === 'mark_all_read') {
    markAllNotificationsRead($user_id, 'admin');
    header('Location: notifications.php');
    exit();
}

// Delete notification
if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])) {
    $notification_id = intval($_GET['id']);
    $delete = $conn->prepare("DELETE FROM notifications WHERE id = ? AND user_id = ?");
    $delete->bind_param('ii', $notification_id, $user_id);
    $delete->execute();
    header('Location: notifications.php');
    exit();
}

// ==========================================
// FILTERS
// ==========================================
$where_clause = "WHERE user_id = $user_id AND user_type = 'admin'";
$params = [];
$types = "";

// Filter by type
if (isset($_GET['type']) && !empty($_GET['type'])) {
    $type = $_GET['type'];
    $where_clause .= " AND type = ?";
    $params[] = $type;
    $types .= "s";
}

// Filter by read status
if (isset($_GET['read']) && $_GET['read'] === 'unread') {
    $where_clause .= " AND is_read = 0";
}

// Search
if (isset($_GET['search']) && !empty($_GET['search'])) {
    $search = "%" . $_GET['search'] . "%";
    $where_clause .= " AND (title LIKE ? OR message LIKE ?)";
    $params[] = $search;
    $params[] = $search;
    $types .= "ss";
}

// ==========================================
// PAGINATION
// ==========================================
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = 20;
$offset = ($page - 1) * $limit;

// Count total
$count_sql = "SELECT COUNT(*) as total FROM notifications $where_clause";
$count_stmt = $conn->prepare($count_sql);
if (!empty($params)) {
    $count_stmt->bind_param($types, ...$params);
}
$count_stmt->execute();
$total_notifications = $count_stmt->get_result()->fetch_assoc()['total'];
$total_pages = ceil($total_notifications / $limit);

// Fetch notifications
$sql = "
    SELECT * FROM notifications 
    $where_clause 
    ORDER BY created_at DESC 
    LIMIT ? OFFSET ?
";
$stmt = $conn->prepare($sql);
$params[] = $limit;
$params[] = $offset;
$types .= "ii";
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$notifications = $stmt->get_result();

// Get unread count
$unread_count = getUnreadNotificationCount($user_id, 'admin');

// ==========================================
// GET NOTIFICATION TYPE STATS
// ==========================================
$type_stats = [];
$type_query = $conn->query("
    SELECT type, COUNT(*) as count 
    FROM notifications 
    WHERE user_id = $user_id AND user_type = 'admin' 
    GROUP BY type
");
while ($row = $type_query->fetch_assoc()) {
    $type_stats[$row['type']] = $row['count'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications - OSMI Admin</title>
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
           TYPE STATS - Light
           ========================================================== */
        .type-stats {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin-bottom: 16px;
        }

        .type-stat-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 14px;
            border-radius: 30px;
            font-size: 0.65rem;
            font-weight: 600;
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            color: var(--osmi-gray-600);
            box-shadow: var(--shadow-sm);
        }
        .type-stat-badge .stat-count {
            font-weight: 800;
            color: var(--osmi-gray-800);
        }
        .type-stat-badge .stat-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            display: inline-block;
        }
        .type-stat-badge .stat-dot.document { background: #2563eb; }
        .type-stat-badge .stat-dot.status { background: #059669; }
        .type-stat-badge .stat-dot.expiry { background: #dc2626; }
        .type-stat-badge .stat-dot.system { background: var(--osmi-gray-500); }
        .type-stat-badge .stat-dot.applicant { background: #f59e0b; }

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
        .card-header-light .badge-light {
            background: var(--osmi-gray-100);
            color: var(--osmi-gray-500);
            padding: 2px 12px;
            border-radius: 30px;
            font-size: 0.6rem;
            font-weight: 600;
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
           NOTIFICATION ITEMS - Light
           ========================================================== */
        .notification-item {
            display: flex;
            align-items: flex-start;
            padding: 14px 22px;
            border-bottom: 1px solid var(--osmi-gray-100);
            transition: all 0.2s ease;
            gap: 14px;
            position: relative;
        }
        .notification-item:hover {
            background: var(--osmi-gray-50);
        }
        .notification-item.unread {
            background: rgba(10, 43, 94, 0.04);
            border-left: 4px solid var(--osmi-blue);
        }
        .notification-item.unread:hover {
            background: rgba(10, 43, 94, 0.06);
        }
        .notification-item:last-child {
            border-bottom: none;
        }

        .notification-item .notif-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.1rem;
            flex-shrink: 0;
            margin-top: 2px;
        }
        .notification-item .notif-icon.document { background: rgba(37, 99, 235, 0.1); color: #2563eb; }
        .notification-item .notif-icon.status { background: rgba(5, 150, 105, 0.1); color: #059669; }
        .notification-item .notif-icon.expiry { background: rgba(220, 38, 38, 0.1); color: #dc2626; }
        .notification-item .notif-icon.system { background: var(--osmi-gray-100); color: var(--osmi-gray-500); }
        .notification-item .notif-icon.applicant { background: rgba(245, 158, 11, 0.1); color: #d97706; }

        .notification-item .notif-content {
            flex: 1;
            min-width: 0;
        }
        .notification-item .notif-title {
            font-weight: 700;
            font-size: 0.9rem;
            color: var(--osmi-gray-800);
        }
        .notification-item .notif-message {
            font-size: 0.82rem;
            color: var(--osmi-gray-600);
            margin-top: 2px;
            word-wrap: break-word;
        }
        .notification-item .notif-time {
            font-size: 0.65rem;
            color: var(--osmi-gray-500);
            margin-top: 4px;
            display: flex;
            align-items: center;
            gap: 4px;
        }
        .notification-item .notif-actions {
            display: flex;
            gap: 4px;
            flex-shrink: 0;
            align-items: center;
            margin-left: 8px;
        }
        .notification-item .notif-actions .btn {
            padding: 3px 8px;
            font-size: 0.6rem;
            border-radius: var(--radius-md);
        }
        .notification-item .notif-badge {
            position: absolute;
            top: 14px;
            right: 14px;
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: var(--osmi-red);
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

        .btn-primary {
            background: var(--osmi-blue);
            border: none;
            color: #fff;
            box-shadow: 0 4px 12px rgba(10, 43, 94, 0.15);
        }
        .btn-primary:hover { background: var(--osmi-blue-light); color: #fff; }

        .btn-success {
            background: #059669;
            border: none;
            color: #fff;
        }
        .btn-success:hover { background: #047857; color: #fff; }

        .btn-danger {
            background: #dc2626;
            border: none;
            color: #fff;
        }
        .btn-danger:hover { background: #b91c1c; color: #fff; }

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

        /* ==========================================================
           EMPTY STATE - Light
           ========================================================== */
        .empty-state {
            padding: 40px 20px;
            text-align: center;
            color: var(--osmi-gray-500);
        }
        .empty-state i {
            font-size: 3rem;
            display: block;
            margin-bottom: 12px;
            color: var(--osmi-gray-300);
        }
        .empty-state h5 {
            font-weight: 700;
            color: var(--osmi-gray-700);
        }
        .empty-state p {
            color: var(--osmi-gray-500);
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
           RESPONSIVE
           ========================================================== */
        @media (max-width: 992px) {
            .page-header { flex-direction: column; align-items: stretch; }
            .page-header h2 { font-size: 1.3rem; }
            .card-body-filter { padding: 12px 16px; }
            .notification-item { padding: 12px 16px; }
            .card-header-light { padding: 10px 16px; flex-direction: column; align-items: stretch; }
            .header-badge { font-size: 0.6rem; padding: 3px 10px; }
            .header-badge .badge-count { font-size: 0.7rem; }
        }

        @media (max-width: 768px) {
            .main-content { padding: 12px; }
            .page-header .subtitle { font-size: 0.8rem; }
            .notification-item { flex-wrap: wrap; }
            .notification-item .notif-actions {
                width: 100%;
                margin-top: 8px;
                justify-content: flex-start;
                padding-left: 54px;
            }
            .notification-item .notif-badge { top: 12px; right: 12px; }
            .type-stats { gap: 4px; }
            .type-stat-badge { font-size: 0.55rem; padding: 3px 10px; }
        }

        @media (max-width: 480px) {
            .main-content { padding: 8px; }
            .page-header h2 { font-size: 1.1rem; }
            .notification-item { padding: 10px 12px; }
            .notification-item .notif-icon { width: 32px; height: 32px; font-size: 0.9rem; }
            .notification-item .notif-title { font-size: 0.8rem; }
            .notification-item .notif-message { font-size: 0.7rem; }
            .notification-item .notif-actions { padding-left: 46px; }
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
            <h5 class="mb-0 fw-bold text-osmi-gray-800">Notifications</h5>
            <div></div>
        </div>

        <!-- ========================================== -->
        <!-- PAGE HEADER -->
        <!-- ========================================== -->
        <div class="page-header animate-fade-in">
            <div>
                <h2><i class="bi bi-bell me-2"></i>Notifications</h2>
                <p class="subtitle">View all your notifications and alerts from the system.</p>
            </div>
            <div class="header-actions">
                <span class="header-badge">
                    <i class="bi bi-envelope"></i>
                    <span class="badge-count"><?= number_format($total_notifications) ?></span>
                    <span>Total</span>
                </span>
                <span class="header-badge">
                    <i class="bi bi-envelope-open" style="color: var(--osmi-red);"></i>
                    <span class="badge-count" style="color: var(--osmi-red);"><?= $unread_count ?></span>
                    <span>Unread</span>
                </span>
                <?php if ($unread_count > 0): ?>
                    <a href="?action=mark_all_read" class="btn btn-success btn-sm" onclick="return confirm('Mark all notifications as read?')">
                        <i class="bi bi-check2-all"></i> Mark All Read
                    </a>
                <?php endif; ?>
                <a href="index.php" class="btn-back d-none d-sm-inline-flex">
                    <i class="bi bi-arrow-left"></i> Back
                </a>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- TYPE STATS -->
        <!-- ========================================== -->
        <div class="type-stats animate-fade-in animate-fade-in-d1">
            <span class="type-stat-badge">
                <span class="stat-dot document"></span>
                Documents <span class="stat-count"><?= $type_stats['document'] ?? 0 ?></span>
            </span>
            <span class="type-stat-badge">
                <span class="stat-dot status"></span>
                Status <span class="stat-count"><?= $type_stats['status'] ?? 0 ?></span>
            </span>
            <span class="type-stat-badge">
                <span class="stat-dot expiry"></span>
                Expiry <span class="stat-count"><?= $type_stats['expiry'] ?? 0 ?></span>
            </span>
            <span class="type-stat-badge">
                <span class="stat-dot system"></span>
                System <span class="stat-count"><?= $type_stats['system'] ?? 0 ?></span>
            </span>
            <span class="type-stat-badge">
                <span class="stat-dot applicant"></span>
                Applicant <span class="stat-count"><?= $type_stats['applicant'] ?? 0 ?></span>
            </span>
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
                        <a href="notifications.php" class="btn-reset-mini">
                            <i class="bi bi-x-circle"></i> Clear All
                        </a>
                    <?php endif; ?>
                </div>
            </div>
            <div class="card-body-filter">
                <form method="GET" class="filter-form">
                    <div class="row g-1 align-items-end">
                        <div class="col-md-3 col-6">
                            <label class="form-label"><i class="bi bi-tag me-1"></i> Type</label>
                            <select name="type" class="form-select" onchange="this.form.submit()">
                                <option value="">All Types</option>
                                <option value="document" <?= ($_GET['type'] ?? '') == 'document' ? 'selected' : '' ?>>Document</option>
                                <option value="status" <?= ($_GET['type'] ?? '') == 'status' ? 'selected' : '' ?>>Status</option>
                                <option value="expiry" <?= ($_GET['type'] ?? '') == 'expiry' ? 'selected' : '' ?>>Expiry</option>
                                <option value="system" <?= ($_GET['type'] ?? '') == 'system' ? 'selected' : '' ?>>System</option>
                                <option value="applicant" <?= ($_GET['type'] ?? '') == 'applicant' ? 'selected' : '' ?>>Applicant</option>
                            </select>
                        </div>
                        <div class="col-md-2 col-6">
                            <label class="form-label"><i class="bi bi-envelope me-1"></i> Status</label>
                            <select name="read" class="form-select" onchange="this.form.submit()">
                                <option value="">All</option>
                                <option value="unread" <?= ($_GET['read'] ?? '') == 'unread' ? 'selected' : '' ?>>Unread</option>
                            </select>
                        </div>
                        <div class="col-md-4 col-6">
                            <label class="form-label"><i class="bi bi-search me-1"></i> Search</label>
                            <input type="text" name="search" class="form-control" placeholder="Search notifications..." 
                                   value="<?= htmlspecialchars($_GET['search'] ?? '') ?>" 
                                   onchange="this.form.submit()">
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
        <!-- NOTIFICATIONS LIST -->
        <!-- ========================================== -->
        <div class="card-light animate-fade-in animate-fade-in-d2">
            <div class="card-header-light">
                <div>
                    <i class="bi bi-list-ul header-icon"></i> All Notifications
                </div>
                <span class="badge-light">
                    <i class="bi bi-envelope me-1"></i> <?= $notifications->num_rows ?> of <?= number_format($total_notifications) ?>
                </span>
            </div>
            <div class="card-body-light">
                <?php if ($notifications->num_rows > 0): ?>
                    <?php while($notif = $notifications->fetch_assoc()): 
                        $icon_class = $notif['type'];
                        $icon_map = [
                            'document' => 'bi-file-earmark',
                            'status' => 'bi-arrow-right-circle',
                            'expiry' => 'bi-clock',
                            'system' => 'bi-gear',
                            'applicant' => 'bi-person-plus'
                        ];
                        $icon = $icon_map[$notif['type']] ?? 'bi-bell';
                    ?>
                        <div class="notification-item <?= $notif['is_read'] ? '' : 'unread' ?>">
                            <?php if (!$notif['is_read']): ?>
                                <span class="notif-badge"></span>
                            <?php endif; ?>
                            <div class="notif-icon <?= $icon_class ?>">
                                <i class="bi <?= $icon ?>"></i>
                            </div>
                            <div class="notif-content">
                                <div class="notif-title"><?= htmlspecialchars($notif['title']) ?></div>
                                <div class="notif-message"><?= htmlspecialchars($notif['message']) ?></div>
                                <div class="notif-time">
                                    <i class="bi bi-clock me-1"></i> <?= timeAgo($notif['created_at']) ?>
                                </div>
                            </div>
                            <div class="notif-actions">
                                <?php if (!$notif['is_read']): ?>
                                    <a href="?action=mark_read&id=<?= $notif['id'] ?>" class="btn btn-primary btn-sm" title="Mark as read">
                                        <i class="bi bi-check"></i>
                                    </a>
                                <?php endif; ?>
                                <?php if ($notif['link']): ?>
                                    <a href="<?= $notif['link'] ?>" class="btn btn-secondary btn-sm" title="View">
                                        <i class="bi bi-eye"></i>
                                    </a>
                                <?php endif; ?>
                                <a href="?action=delete&id=<?= $notif['id'] ?>" class="btn btn-danger btn-sm" onclick="return confirm('Delete this notification?')" title="Delete">
                                    <i class="bi bi-trash"></i>
                                </a>
                            </div>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="bi bi-inbox"></i>
                        <h5>No notifications found</h5>
                        <p>You're all caught up! <?= !empty($_GET) ? 'Try adjusting your filters.' : '' ?></p>
                        <?php if (!empty($_GET)): ?>
                            <a href="notifications.php" class="btn btn-primary btn-sm mt-2" style="background: var(--osmi-red); border: none; color: #fff;">
                                <i class="bi bi-arrow-counterclockwise"></i> Clear Filters
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- PAGINATION -->
        <!-- ========================================== -->
        <?php if ($total_pages > 1): ?>
            <div class="d-flex justify-content-center mt-4 animate-fade-in animate-fade-in-d2">
                <nav>
                    <ul class="pagination">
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
        <!-- FOOTER -->
        <!-- ========================================== -->
        <div class="text-center text-muted small mt-4 pt-3 border-top" style="color: var(--osmi-gray-500) !important; border-color: var(--osmi-gray-200) !important;">
            <i class="bi bi-clock me-1"></i> Page loaded: <?= date('Y-m-d H:i:s') ?>
            <span class="mx-2">|</span>
            <i class="bi bi-bell me-1"></i> <?= $unread_count ?> unread notifications
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // ==========================================
        // SIDEBAR TOGGLE (uses global toggleSidebar)
        // ==========================================

        // ==========================================
        // AUTO-SUBMIT ON FILTER CHANGE
        // ==========================================
        document.querySelectorAll('.filter-form select').forEach(el => {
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
        // AUTO-DISMISS FLASH MESSAGES (if any)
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
    </script>
</body>
</html>