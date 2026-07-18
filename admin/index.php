<?php
// ==========================================
// ADMIN DASHBOARD - LIGHT THEME
// ==========================================

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ==========================================
// AUTHENTICATION CHECK
// ==========================================
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'admin') {
    header('Location: ../login.php');
    exit();
}

// ==========================================
// INCLUDES
// ==========================================
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';

// Check if optional files exist before including
$optional_includes = [
    '../includes/auth.php',
    '../includes/notification_functions.php',
    '../includes/offline_helper.php'
];

foreach ($optional_includes as $file) {
    if (file_exists($file)) {
        require_once $file;
    }
}

$conn = getConnection();

// ==========================================
// HELPER FUNCTIONS (Fallback if not defined)
// ==========================================
if (!function_exists('timeAgo')) {
    function timeAgo($timestamp) {
        if (empty($timestamp)) return 'N/A';
        $time = strtotime($timestamp);
        if ($time === false) return 'Invalid date';
        $diff = time() - $time;
        if ($diff < 0) return date('M d, Y h:i A', $time);
        if ($diff < 60) return 'Just now';
        if ($diff < 3600) return floor($diff / 60) . 'm ago';
        if ($diff < 86400) return floor($diff / 3600) . 'h ago';
        if ($diff < 604800) return floor($diff / 86400) . 'd ago';
        return date('M d, Y', $time);
    }
}

if (!function_exists('isOnline')) {
    function isOnline() {
        $connected = @fsockopen("www.google.com", 80, $errno, $errstr, 3);
        if ($connected) {
            fclose($connected);
            return true;
        }
        return false;
    }
}

if (!function_exists('getPendingSyncCount')) {
    function getPendingSyncCount() {
        try {
            $conn = getConnection();
            $result = $conn->query("SELECT COUNT(*) as count FROM pending_sync WHERE synced = 0");
            if ($result) {
                $row = $result->fetch_assoc();
                $conn->close();
                return (int)($row['count'] ?? 0);
            }
            $conn->close();
            return 0;
        } catch (Exception $e) {
            return 0;
        }
    }
}

if (!function_exists('getUnreadNotificationCount')) {
    function getUnreadNotificationCount($user_id, $type = 'admin') {
        try {
            $conn = getConnection();
            $stmt = $conn->prepare("SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND is_read = 0");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $row = $result->fetch_assoc();
            $stmt->close();
            $conn->close();
            return (int)($row['count'] ?? 0);
        } catch (Exception $e) {
            return 0;
        }
    }
}

// ==========================================
// DASHBOARD STATISTICS
// ==========================================
try {
    $total = $conn->query("SELECT COUNT(*) as c FROM applicants")->fetch_assoc()['c'] ?? 0;
    $deployed = $conn->query("SELECT COUNT(*) as c FROM applicants WHERE current_status='Deployed'")->fetch_assoc()['c'] ?? 0;
    $processing = $conn->query("SELECT COUNT(*) as c FROM applicants WHERE current_status NOT IN ('Deployed','Failed','Manpower Pooling','Backout')")->fetch_assoc()['c'] ?? 0;
    $pooling = $conn->query("SELECT COUNT(*) as c FROM applicants WHERE current_status='Manpower Pooling'")->fetch_assoc()['c'] ?? 0;
    $for_deployment = $conn->query("SELECT COUNT(*) as c FROM applicants WHERE current_status = 'Ready for Deployment'")->fetch_assoc()['c'] ?? 0;
    
    $expiring_passports = $conn->query("
        SELECT COUNT(*) as c FROM applicants 
        WHERE passport_expiry IS NOT NULL   
        AND passport_expiry != '0000-00-00'
        AND passport_expiry <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)
        AND current_status != 'Deployed'
    ")->fetch_assoc()['c'] ?? 0;

    $expiring_nbi = $conn->query("
        SELECT COUNT(*) as c FROM applicants 
        WHERE nbi_expiry IS NOT NULL 
        AND nbi_expiry != '0000-00-00'
        AND nbi_expiry <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)
        AND current_status != 'Deployed'
    ")->fetch_assoc()['c'] ?? 0;

    $today_applications = $conn->query("SELECT COUNT(*) as c FROM applicants WHERE DATE(created_at) = CURDATE()")->fetch_assoc()['c'] ?? 0;
    $this_week_deployments = $conn->query("SELECT COUNT(*) as c FROM applicants WHERE current_status='Deployed' AND WEEK(created_at) = WEEK(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE())")->fetch_assoc()['c'] ?? 0;

    $expiring_7_days = $conn->query("
        SELECT COUNT(*) as c FROM applicants 
        WHERE (passport_expiry IS NOT NULL AND passport_expiry != '0000-00-00' AND passport_expiry <= DATE_ADD(CURDATE(), INTERVAL 7 DAY))
        OR (nbi_expiry IS NOT NULL AND nbi_expiry != '0000-00-00' AND nbi_expiry <= DATE_ADD(CURDATE(), INTERVAL 7 DAY))
    ")->fetch_assoc()['c'] ?? 0;

    $pending_docs = $conn->query("
        SELECT COUNT(*) as c FROM applicant_documents 
        WHERE status IN ('Pending', 'Submitted')
    ")->fetch_assoc()['c'] ?? 0;

    $deployed_this_month = $conn->query("
        SELECT COUNT(*) as c FROM applicants 
        WHERE current_status = 'Deployed' 
        AND MONTH(created_at) = MONTH(CURDATE()) 
        AND YEAR(created_at) = YEAR(CURDATE())
    ")->fetch_assoc()['c'] ?? 0;

    // Advanced Analytics - KPI
    $avg_days_query = $conn->query("
        SELECT AVG(DATEDIFF(COALESCE(deployed_at, created_at), created_at)) as avg_days 
        FROM applicants 
        WHERE current_status = 'Deployed'
    ");
    $avg_days = round(($avg_days_query->fetch_assoc()['avg_days'] ?? 0), 1);

    $rate_query = $conn->query("
        SELECT 
            (SELECT COUNT(*) FROM applicants WHERE current_status = 'Deployed') * 100.0 / 
            NULLIF((SELECT COUNT(*) FROM applicants), 0) as rate
    ");
    $deployment_rate = round(($rate_query->fetch_assoc()['rate'] ?? 0), 1);

    $month_query = $conn->query("
        SELECT 
            (SELECT COUNT(*) FROM applicants WHERE MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE())) as this_month,
            (SELECT COUNT(*) FROM applicants WHERE MONTH(created_at) = MONTH(CURDATE() - INTERVAL 1 MONTH) AND YEAR(created_at) = YEAR(CURDATE() - INTERVAL 1 MONTH)) as last_month
    ");
    $month_data = $month_query->fetch_assoc();
    $this_month = $month_data['this_month'] ?? 0;
    $last_month = $month_data['last_month'] ?? 0;
    $growth = $last_month > 0 ? round((($this_month - $last_month) / $last_month) * 100, 1) : 0;

    $total_processed = $processing + $deployed;

    // Funnel Data
    $funnel_query = $conn->query("
        SELECT 
            (SELECT COUNT(*) FROM applicants WHERE current_status = 'Applied') as applied,
            (SELECT COUNT(*) FROM applicants WHERE current_status IN ('Initial Screening', 'Interview', 'Skill Assessment')) as screening,
            (SELECT COUNT(*) FROM applicants WHERE current_status IN ('For Medical', 'For Contract Signing', 'For OEC', 'For PDOS', 'For Visa', 'For Ticket')) as processing_stage,
            (SELECT COUNT(*) FROM applicants WHERE current_status = 'Ready for Deployment') as ready,
            (SELECT COUNT(*) FROM applicants WHERE current_status = 'Deployed') as deployed
    ");
    $funnel = $funnel_query->fetch_assoc();

    $funnel_labels = ['Applied', 'Screening', 'Processing', 'Ready', 'Deployed'];
    $funnel_values = [
        (int)($funnel['applied'] ?? 0),
        (int)($funnel['screening'] ?? 0),
        (int)($funnel['processing_stage'] ?? 0),
        (int)($funnel['ready'] ?? 0),
        (int)($funnel['deployed'] ?? 0)
    ];
    $funnel_colors = ['#0a2b5e', '#1a3a7a', '#2a5a8f', '#c9222c', '#065f46'];

    // Chart: Status Breakdown
    $status_query = "SELECT current_status, COUNT(*) as count FROM applicants GROUP BY current_status";
    $status_result = $conn->query($status_query);
    $status_labels = [];
    $status_counts = [];
    if ($status_result) {
        while ($row = $status_result->fetch_assoc()) {
            $status_labels[] = $row['current_status'];
            $status_counts[] = $row['count'];
        }
    }

    // Chart: Monthly Recruitment
    $monthly_query = "
        SELECT DATE_FORMAT(created_at, '%b %Y') as month, COUNT(*) as count 
        FROM applicants 
        WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 5 MONTH)
        GROUP BY YEAR(created_at), MONTH(created_at)
        ORDER BY created_at ASC
    ";
    $monthly_result = $conn->query($monthly_query);
    $month_labels = [];
    $month_counts = [];
    if ($monthly_result) {
        while ($row = $monthly_result->fetch_assoc()) {
            $month_labels[] = $row['month'];
            $month_counts[] = $row['count'];
        }
    }

    // Chart: 6-Month Deployment Trend
    $deploy_query = "
        SELECT DATE_FORMAT(created_at, '%b %Y') as month, COUNT(*) as count 
        FROM applicants 
        WHERE current_status = 'Deployed' 
        AND created_at >= DATE_SUB(CURDATE(), INTERVAL 5 MONTH)
        GROUP BY YEAR(created_at), MONTH(created_at)
        ORDER BY created_at ASC
    ";
    $deploy_result = $conn->query($deploy_query);
    $deploy_labels = [];
    $deploy_counts = [];
    if ($deploy_result) {
        while ($row = $deploy_result->fetch_assoc()) {
            $deploy_labels[] = $row['month'];
            $deploy_counts[] = $row['count'];
        }
    }

    // Chart: Deployment per Country
    $country_query = "
        SELECT deployment_country, COUNT(*) as count 
        FROM applicants 
        WHERE current_status = 'Deployed' AND deployment_country IS NOT NULL AND deployment_country != ''
        GROUP BY deployment_country
        ORDER BY count DESC
    ";
    $country_result = $conn->query($country_query);
    $country_labels = [];
    $country_counts = [];
    if ($country_result) {
        while ($row = $country_result->fetch_assoc()) {
            $country_labels[] = $row['deployment_country'];
            $country_counts[] = $row['count'];
        }
    }

    // ==========================================
    // RECENT ACTIVITY - FIXED: Shows who updated
    // ==========================================
    $recent_activity = $conn->query("
        (SELECT 
            'New Applicant' as type,
            a.full_name as title,
            'submitted an application' as description,
            a.created_at as created_at,
            'applicant' as icon,
            CONCAT('applicant_view.php?id=', a.id) as link,
            'System' as updated_by
        FROM applicants a
        ORDER BY a.created_at DESC
        LIMIT 3)
        UNION ALL
        (SELECT 
            'Status Update' as type,
            a.full_name as title,
            CONCAT('status changed to ', a.current_status) as description,
            a.last_updated as created_at,
            'status' as icon,
            CONCAT('applicant_view.php?id=', a.id) as link,
            COALESCE(u.full_name, 'System') as updated_by
        FROM applicants a
        LEFT JOIN users u ON a.deployed_by = u.id
        WHERE a.last_updated IS NOT NULL
        ORDER BY a.last_updated DESC
        LIMIT 3)
        UNION ALL
        (SELECT 
            'Deployment' as type,
            a.full_name as title,
            CONCAT('deployed to ', a.deployment_country) as description,
            a.deployment_date as created_at,
            'deployment' as icon,
            CONCAT('applicant_view.php?id=', a.id) as link,
            COALESCE(u.full_name, 'System') as updated_by
        FROM applicants a
        LEFT JOIN users u ON a.deployed_by = u.id
        WHERE a.current_status = 'Deployed'
        ORDER BY a.deployment_date DESC
        LIMIT 3)
        ORDER BY created_at DESC
        LIMIT 10
    ");
    $activities = [];
    if ($recent_activity) {
        $activities = $recent_activity->fetch_all(MYSQLI_ASSOC);
    }

    // ==========================================
    // MISSING DOCUMENTS
    // ==========================================
    $required_docs = [
        'CV', 'PSA', 'NBI', 'COE', 'Training', 'Diploma', 'EREG', 'PEOS', 'Passport_Photo',
        'Contract', 'DMW_Contract', 'Medical', 'OEC', 'SSS', 'PAGIBIG', 'PHILHEALTH',
        'PDOS', 'AMWA_Insurance', 'VISA', 'PTA', 
    ];
    $min_required = count($required_docs);

    $missing_docs_query = "
        SELECT a.id, a.full_name, a.unique_id,
        COUNT(DISTINCT ad.doc_type) as verified_count
        FROM applicants a
        LEFT JOIN applicant_documents ad ON a.id = ad.applicant_id AND ad.status = 'Verified'
        WHERE a.current_status NOT IN ('Deployed', 'Failed', 'Backout')
        GROUP BY a.id
        HAVING verified_count < ?
        LIMIT 5
    ";
    $stmt = $conn->prepare($missing_docs_query);
    $stmt->bind_param("i", $min_required);
    $stmt->execute();
    $missing_docs_result = $stmt->get_result();
    $missing_docs_count = $missing_docs_result->num_rows;

} catch (Exception $e) {
    error_log("Dashboard error: " . $e->getMessage());
    // Set fallback values
    $total = $deployed = $processing = $pooling = $for_deployment = 0;
    $expiring_passports = $expiring_nbi = $expiring_7_days = 0;
    $today_applications = $this_week_deployments = 0;
    $pending_docs = $deployed_this_month = 0;
    $avg_days = 0;
    $deployment_rate = 0;
    $growth = 0;
    $total_processed = 0;
    $funnel_values = [0,0,0,0,0];
    $status_labels = [];
    $status_counts = [];
    $month_labels = [];
    $month_counts = [];
    $deploy_labels = [];
    $deploy_counts = [];
    $country_labels = [];
    $country_counts = [];
    $activities = [];
    $missing_docs_count = 0;
    $missing_docs_result = null;
    $min_required = 0;
}

// ==========================================
// Get online status with fallback
// ==========================================
$is_online = function_exists('isOnline') ? isOnline() : true;
$pending_count = function_exists('getPendingSyncCount') ? getPendingSyncCount() : 0;

// ==========================================
// Get unread notification count
// ==========================================
$unread_count = 0;
if (function_exists('getUnreadNotificationCount') && isset($_SESSION['user_id'])) {
    $unread_count = getUnreadNotificationCount($_SESSION['user_id'], 'admin');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Executive Dashboard - OSMI</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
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

        .main-content {
            margin-left: 260px;
            padding: 24px 32px 40px;
            min-height: calc(100vh - 64px);
            transition: margin-left 0.35s cubic-bezier(0.16, 1, 0.3, 1);
        }

        @media (max-width: 992px) {
            .main-content { margin-left: 0; padding: 16px; }
        }
        @media (max-width: 576px) {
            .main-content { padding: 12px; }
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
            color: var(--osmi-gray-700);
        }
        @media (max-width: 992px) {
            .hamburger-toggle { display: block !important; }
        }

        /* Sync Bar - Light */
        .sync-bar {
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-md);
            padding: 6px 18px;
            box-shadow: var(--shadow-sm);
            margin-bottom: 16px;
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 8px;
            min-height: 42px;
            transition: border-color 0.3s;
        }
        .sync-bar:hover { border-color: var(--osmi-gray-300); }
        .sync-bar .sync-status { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
        .sync-bar .sync-status .status-badge {
            font-weight: 700; padding: 3px 12px; border-radius: 30px; font-size: 0.6rem;
            display: inline-flex; align-items: center; gap: 4px; letter-spacing: 0.2px;
        }
        .sync-bar .sync-status .status-badge.online { background: rgba(5, 150, 105, 0.1); color: #059669; }
        .sync-bar .sync-status .status-badge.offline { background: rgba(220, 38, 38, 0.1); color: #dc2626; }
        .sync-bar .sync-status .status-badge .dot {
            display: inline-block; width: 6px; height: 6px; border-radius: 50%; margin-right: 2px;
        }
        .sync-bar .sync-status .status-badge.online .dot { background: #059669; animation: pulse-dot 2s infinite; }
        .sync-bar .sync-status .status-badge.offline .dot { background: #dc2626; }
        @keyframes pulse-dot { 0%, 100% { opacity: 1; transform: scale(1); } 50% { opacity: 0.5; transform: scale(0.8); } }
        .sync-bar .sync-status .pending-badge {
            background: rgba(245, 158, 11, 0.1); color: #d97706; padding: 2px 10px; border-radius: 30px;
            font-size: 0.55rem; font-weight: 600; display: none;
        }
        .sync-bar .sync-status .last-sync { font-size: 0.55rem; color: var(--osmi-gray-500); }
        .sync-bar .sync-actions .btn-sync {
            background: transparent; color: var(--osmi-gray-600); border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-md); padding: 3px 14px; font-weight: 600; font-size: 0.6rem;
            transition: all 0.3s ease; display: inline-flex; align-items: center; gap: 5px;
        }
        .sync-bar .sync-actions .btn-sync:hover { background: var(--osmi-gray-50); border-color: var(--osmi-red); color: var(--osmi-red); }

        /* Stat Cards - Light */
        .stat-card {
            border: none; border-radius: var(--radius-lg); padding: 0;
            transition: all 0.3s cubic-bezier(0.16, 1, 0.3, 1);
            position: relative; overflow: hidden; height: 100%;
            box-shadow: var(--shadow-sm);
        }
        .stat-card:hover { transform: translateY(-6px); box-shadow: var(--shadow-md) !important; }
        .stat-card .card-body { padding: 20px 24px; position: relative; z-index: 1; }
        .stat-card .stat-icon {
            position: absolute; right: 16px; top: 50%; transform: translateY(-50%);
            font-size: 3rem; opacity: 0.08; color: #fff; z-index: 0;
        }
        .stat-card .stat-number { font-size: 2rem; font-weight: 900; margin: 0; line-height: 1.2; letter-spacing: -0.5px; color: #fff; }
        .stat-card .stat-label { font-size: 0.65rem; text-transform: uppercase; letter-spacing: 0.6px; opacity: 0.9; font-weight: 600; color: #fff; }
        .stat-card .stat-change { font-size: 0.65rem; font-weight: 600; margin-top: 4px; display: inline-flex; align-items: center; gap: 3px; color: rgba(255,255,255,0.8); }
        .stat-card .stat-change.positive { color: #a7f3d0; }
        .stat-card .stat-change.negative { color: #fca5a5; }

        .bg-gradient-primary { background: linear-gradient(145deg, #1a3a7a 0%, #0a2b5e 100%); }
        .bg-gradient-success { background: linear-gradient(145deg, #059669 0%, #065f46 100%); }
        .bg-gradient-danger { background: linear-gradient(145deg, #c9222c 0%, #991b1b 100%); }
        .bg-gradient-purple { background: linear-gradient(145deg, #7c3aed 0%, #4c1d95 100%); }
        .bg-gradient-secondary { background: linear-gradient(145deg, #4b5563 0%, #1f2937 100%); }
        .bg-gradient-warning { background: linear-gradient(145deg, #f59e0b 0%, #92400e 100%); }
        .bg-gradient-info { background: linear-gradient(145deg, #06b6d4 0%, #0e7490 100%); }

        /* Alerts - Light */
        .alert-light {
            border-radius: var(--radius-md);
            border: 1px solid var(--osmi-gray-200);
            padding: 14px 20px;
            background: #ffffff;
            border-left: 4px solid transparent;
            box-shadow: var(--shadow-sm);
            margin-bottom: 16px;
        }
        .alert-light.alert-success { border-left-color: #059669; background: #ecfdf5; color: #065f46; }
        .alert-light.alert-danger { border-left-color: var(--osmi-red); background: #fef2f2; color: #991b1b; }
        .alert-light.alert-warning { border-left-color: #f59e0b; background: #fffbeb; color: #92400e; }
        .alert-light .alert-icon { font-size: 1.2rem; }
        .alert-light.alert-success .alert-icon { color: #059669; }
        .alert-light.alert-danger .alert-icon { color: var(--osmi-red); }
        .alert-light.alert-warning .alert-icon { color: #f59e0b; }

        /* Cards - Light */
        .card-light {
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-lg);
            overflow: hidden;
            box-shadow: var(--shadow-sm);
            transition: border-color 0.3s, box-shadow 0.3s;
            height: 100%;
        }
        .card-light:hover { border-color: var(--osmi-gray-300); box-shadow: var(--shadow-md); }

        .card-header-light {
            background: var(--osmi-gray-50);
            border-bottom: 1px solid var(--osmi-gray-200);
            padding: 14px 22px;
            font-weight: 700;
            font-size: 0.85rem;
            color: var(--osmi-gray-700);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px;
        }
        .card-header-light .header-icon { color: var(--osmi-red); margin-right: 8px; }
        .card-header-light .badge-light {
            background: var(--osmi-gray-100);
            color: var(--osmi-gray-500);
            padding: 2px 12px;
            border-radius: 30px;
            font-size: 0.6rem;
            font-weight: 600;
        }
        .card-body-light { padding: 18px 22px; }

        /* Activity Feed - Light */
        .activity-item {
            display: flex; align-items: flex-start; gap: 14px; padding: 10px 0;
            border-bottom: 1px solid var(--osmi-gray-100);
            transition: background 0.2s ease; border-radius: var(--radius-md);
        }
        .activity-item:hover { background: var(--osmi-gray-50); padding: 10px 14px; margin: 0 -14px; }
        .activity-item:last-child { border-bottom: none; }
        .activity-item .activity-icon {
            width: 38px; height: 38px; border-radius: 50%;
            display: flex; align-items: center; justify-content: center; font-size: 1rem; flex-shrink: 0;
        }
        .activity-item .activity-icon.applicant { background: rgba(59, 130, 246, 0.1); color: #2563eb; }
        .activity-item .activity-icon.status { background: rgba(5, 150, 105, 0.1); color: #059669; }
        .activity-item .activity-icon.deployment { background: rgba(245, 158, 11, 0.1); color: #d97706; }
        .activity-item .activity-icon.document { background: rgba(99, 102, 241, 0.1); color: #4f46e5; }
        .activity-item .activity-content { flex: 1; min-width: 0; }
        .activity-item .activity-title { font-weight: 600; font-size: 0.85rem; color: var(--osmi-gray-800); }
        .activity-item .activity-description { font-size: 0.78rem; color: var(--osmi-gray-600); }
        .activity-item .activity-description .updated-by { color: var(--osmi-gray-800); font-weight: 600; }
        .activity-item .activity-time { font-size: 0.65rem; color: var(--osmi-gray-500); display: flex; align-items: center; gap: 4px; margin-top: 2px; }
        .activity-item .activity-link { color: var(--osmi-gray-400); text-decoration: none; padding: 4px 8px; border-radius: var(--radius-md); transition: all 0.2s; flex-shrink: 0; }
        .activity-item .activity-link:hover { background: var(--osmi-gray-100); color: var(--osmi-gray-700); }

        /* Quick Stats - Light */
        .quick-stat-box {
            background: var(--osmi-gray-50);
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-md);
            padding: 12px 14px;
            text-align: center;
            transition: border-color 0.3s;
        }
        .quick-stat-box:hover { border-color: var(--osmi-gray-300); }
        .quick-stat-box .qs-label { font-size: 0.55rem; text-transform: uppercase; color: var(--osmi-gray-500); font-weight: 600; letter-spacing: 0.5px; }
        .quick-stat-box .qs-number { font-size: 1.6rem; font-weight: 800; color: var(--osmi-gray-800); line-height: 1.2; }

        /* Missing Docs - Light */
        .missing-doc-item {
            display: flex; justify-content: space-between; align-items: center; padding: 8px 12px; border-bottom: 1px solid var(--osmi-gray-100);
        }
        .missing-doc-item:last-child { border-bottom: none; }
        .missing-doc-item .badge-count { background: rgba(245, 158, 11, 0.1); color: #d97706; padding: 2px 12px; border-radius: 20px; font-size: 0.65rem; font-weight: 600; }

        /* Back to Top */
        .back-to-top {
            position: fixed; bottom: 30px; right: 30px; width: 44px; height: 44px;
            border-radius: 50%; background: var(--osmi-red); color: #fff; border: none;
            font-size: 1.2rem; cursor: pointer; display: none; align-items: center; justify-content: center;
            box-shadow: 0 4px 20px rgba(201, 34, 44, 0.25); transition: all 0.3s ease; z-index: 999;
        }
        .back-to-top:hover { transform: translateY(-3px); box-shadow: 0 8px 30px rgba(201, 34, 44, 0.35); background: var(--osmi-red-dark); }

        /* Modal - Light */
        .modal-content {
            border-radius: var(--radius-lg);
            border: 1px solid var(--osmi-gray-200);
            background: #ffffff;
            box-shadow: var(--shadow-lg);
        }
        .modal-header { border-bottom: 1px solid var(--osmi-gray-200); padding: 16px 24px; }
        .modal-title { font-weight: 700; color: var(--osmi-gray-800); }
        .modal-body { padding: 20px 24px; color: var(--osmi-gray-700); }
        .modal-footer { border-top: 1px solid var(--osmi-gray-200); padding: 14px 24px; }
        .modal .btn-close { opacity: 0.6; }
        .modal .btn-close:hover { opacity: 1; }
        .modal .sync-item {
            display: flex; justify-content: space-between; align-items: center; padding: 8px 0; border-bottom: 1px solid var(--osmi-gray-100);
        }
        .modal .sync-item:last-child { border-bottom: none; }
        .modal .sync-item .action-badge { padding: 2px 10px; border-radius: 20px; font-size: 0.55rem; font-weight: 700; text-transform: uppercase; }
        .modal .sync-item .action-badge.insert { background: rgba(59, 130, 246, 0.1); color: #2563eb; }
        .modal .sync-item .action-badge.update { background: rgba(245, 158, 11, 0.1); color: #d97706; }
        .modal .sync-item .action-badge.delete { background: rgba(220, 38, 38, 0.1); color: #dc2626; }

        /* Animations */
        @keyframes fadeSlideUp { from { opacity: 0; transform: translateY(24px); } to { opacity: 1; transform: translateY(0); } }
        .animate-fade-in { animation: fadeSlideUp 0.5s ease forwards; }
        .stat-card { animation: fadeSlideUp 0.5s ease forwards; }
        .stat-card:nth-child(1) { animation-delay: 0.05s; }
        .stat-card:nth-child(2) { animation-delay: 0.10s; }
        .stat-card:nth-child(3) { animation-delay: 0.15s; }
        .stat-card:nth-child(4) { animation-delay: 0.20s; }
        .stat-card:nth-child(5) { animation-delay: 0.25s; }
        .stat-card:nth-child(6) { animation-delay: 0.30s; }

        /* Responsive */
        @media (max-width: 992px) {
            .stat-card .stat-number { font-size: 1.6rem; }
            .stat-card .stat-icon { font-size: 2.4rem; }
        }
        @media (max-width: 768px) {
            .stat-card .card-body { padding: 16px 18px; }
            .stat-card .stat-number { font-size: 1.4rem; }
            .stat-card .stat-icon { font-size: 2rem; }
            .card-header-light { padding: 12px 16px; font-size: 0.8rem; flex-wrap: wrap; gap: 4px; }
            .card-body-light { padding: 14px 16px; }
            .activity-item { padding: 8px 0; }
            .back-to-top { bottom: 16px; right: 16px; width: 38px; height: 38px; font-size: 1rem; }
            .quick-stat-box .qs-number { font-size: 1.2rem; }
        }
        @media (max-width: 480px) {
            .stat-card .stat-number { font-size: 1.2rem; }
            .stat-card .stat-label { font-size: 0.55rem; }
            .stat-card .card-body { padding: 12px 14px; }
            .stat-card .stat-icon { font-size: 1.6rem; right: 10px; }
            .alert-light { padding: 10px 14px; font-size: 0.8rem; }
            .quick-stat-box .qs-number { font-size: 1rem; }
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
            <h5 class="mb-0 fw-bold text-osmi-gray-800">OSMI Dashboard</h5>
            <div></div>
        </div>

        <!-- Sync Bar -->
        <div class="sync-bar animate-fade-in" id="syncBar">
            <div class="sync-status">
                <span id="onlineStatus" class="status-badge online">
                    <span class="dot"></span> Online
                </span>
                <span id="pendingSyncBadge" class="pending-badge" style="display:none;">
                    <i class="bi bi-arrow-repeat"></i> <span id="pendingCount">0</span>
                </span>
                <span class="last-sync" id="lastSyncTime">
                    <i class="bi bi-clock"></i> <span id="lastSyncLabel">Just now</span>
                </span>
            </div>
            <div class="sync-actions">
                <button class="btn-sync" id="syncBtn" onclick="openSyncModal()">
                    <i class="bi bi-arrow-repeat"></i> <span>Sync</span>
                </button>
            </div>
        </div>

        <!-- Expiry Alerts -->
        <?php if ($expiring_passports > 0 || $expiring_nbi > 0 || $expiring_7_days > 0): ?>
            <div class="alert-light alert-danger shadow-sm mb-3 animate-fade-in" role="alert">
                <div class="d-flex align-items-start gap-3">
                    <i class="bi bi-exclamation-triangle-fill alert-icon"></i>
                    <div>
                        <h6 class="mb-1 fw-bold">⚠️ Document Expiry Alerts</h6>
                        <ul class="mb-0 ps-3">
                            <?php if ($expiring_passports > 0): ?>
                                <li><strong><?= $expiring_passports ?></strong> Passport(s) expiring within 30 days</li>
                            <?php endif; ?>
                            <?php if ($expiring_nbi > 0): ?>
                                <li><strong><?= $expiring_nbi ?></strong> NBI Clearance(s) expiring within 30 days</li>
                            <?php endif; ?>
                            <?php if ($expiring_7_days > 0): ?>
                                <li class="text-danger"><strong><?= $expiring_7_days ?></strong> document(s) expiring <strong>within 7 days</strong> ⚠️</li>
                            <?php endif; ?>
                        </ul>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <div class="alert-light alert-success shadow-sm mb-3 animate-fade-in" role="alert">
                <div class="d-flex align-items-center gap-3">
                    <i class="bi bi-check-circle-fill alert-icon"></i>
                    <div>
                        <h6 class="mb-0 fw-bold">✅ All clear!</h6>
                        <p class="mb-0 small">No documents expiring in the next 30 days.</p>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($pending_docs > 0): ?>
            <div class="alert-light alert-warning shadow-sm mb-3 animate-fade-in" role="alert">
                <div class="d-flex align-items-start gap-3">
                    <i class="bi bi-clock-history alert-icon"></i>
                    <div>
                        <h6 class="mb-1 fw-bold">📋 Pending Documents</h6>
                        <p class="mb-0 small">
                            <strong><?= $pending_docs ?></strong> document(s) waiting for verification.
                            <a href="reports.php?tab=pending" class="text-decoration-none fw-bold" style="color: #d97706;">Review now</a>
                        </p>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Statistics Cards -->
        <div class="row g-3 mb-4">
            <div class="col-xl-2 col-lg-4 col-md-6 col-sm-6">
                <div class="card stat-card bg-gradient-primary shadow-sm">
                    <div class="card-body d-flex flex-column">
                        <i class="bi bi-people-fill stat-icon"></i>
                        <div class="stat-label">Total Applicants</div>
                        <div class="stat-number"><?= number_format($total) ?></div>
                        <div class="stat-change <?= $growth >= 0 ? 'positive' : 'negative' ?>">
                            <i class="bi bi-arrow-<?= $growth >= 0 ? 'up' : 'down' ?>"></i> <?= abs($growth) ?>% from last month
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-xl-2 col-lg-4 col-md-6 col-sm-6">
                <div class="card stat-card bg-gradient-success shadow-sm">
                    <div class="card-body d-flex flex-column">
                        <i class="bi bi-send-check-fill stat-icon"></i>
                        <div class="stat-label">Deployed</div>
                        <div class="stat-number"><?= number_format($deployed) ?></div>
                        <div class="stat-change positive">
                            <i class="bi bi-arrow-up"></i> <?= $deployment_rate ?>% of total
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-xl-2 col-lg-4 col-md-6 col-sm-6">
                <div class="card stat-card bg-gradient-danger shadow-sm">
                    <div class="card-body d-flex flex-column">
                        <i class="bi bi-clock-history stat-icon"></i>
                        <div class="stat-label">In Processing</div>
                        <div class="stat-number"><?= number_format($processing) ?></div>
                        <div class="stat-change">
                            <i class="bi bi-hourglass"></i> <?= $total_processed > 0 ? round(($processing / $total_processed) * 100, 1) : 0 ?>% active
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-xl-2 col-lg-4 col-md-6 col-sm-6">
                <div class="card stat-card bg-gradient-purple shadow-sm">
                    <div class="card-body d-flex flex-column">
                        <i class="bi bi-rocket-takeoff stat-icon"></i>
                        <div class="stat-label">Ready for Deployment</div>
                        <div class="stat-number"><?= number_format($for_deployment) ?></div>
                        <div class="stat-change positive">
                            <i class="bi bi-check-circle"></i> Ready to deploy
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-xl-2 col-lg-4 col-md-6 col-sm-6">
                <div class="card stat-card bg-gradient-secondary shadow-sm">
                    <div class="card-body d-flex flex-column">
                        <i class="bi bi-person-fill-down stat-icon"></i>
                        <div class="stat-label">Manpower Pooling</div>
                        <div class="stat-number"><?= number_format($pooling) ?></div>
                        <div class="stat-change">
                            <i class="bi bi-people"></i> For future openings
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-xl-2 col-lg-4 col-md-6 col-sm-6">
                <div class="card stat-card bg-gradient-warning shadow-sm">
                    <div class="card-body d-flex flex-column">
                        <i class="bi bi-calendar-check stat-icon"></i>
                        <div class="stat-label">Today's Applications</div>
                        <div class="stat-number"><?= number_format($today_applications) ?></div>
                        <div class="stat-change <?= $today_applications > 0 ? 'positive' : '' ?>">
                            <i class="bi bi-calendar"></i> <?= date('M d, Y') ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Widgets Row 1: Recent Activity + Quick Stats -->
        <div class="row g-4 mb-4">
            <div class="col-xl-7">
                <div class="card-light shadow-sm animate-fade-in">
                    <div class="card-header-light">
                        <div><i class="bi bi-clock-history header-icon"></i> Recent Activity</div>
                        <span class="badge-light">Latest Updates</span>
                    </div>
                    <div class="card-body-light">
                        <?php if (count($activities) > 0): ?>
                            <?php foreach ($activities as $activity): 
                                $icon_map = [
                                    'applicant' => 'bi-person-plus',
                                    'status' => 'bi-arrow-right-circle',
                                    'deployment' => 'bi-rocket-takeoff',
                                    'document' => 'bi-file-earmark'
                                ];
                                $icon = $icon_map[$activity['icon']] ?? 'bi-bell';
                                $updated_by = $activity['updated_by'] ?? 'System';
                            ?>
                                <div class="activity-item">
                                    <div class="activity-icon <?= htmlspecialchars($activity['icon']) ?>">
                                        <i class="bi <?= $icon ?>"></i>
                                    </div>
                                    <div class="activity-content">
                                        <div class="activity-title"><?= htmlspecialchars($activity['title']) ?></div>
                                        <div class="activity-description">
                                            <?= htmlspecialchars($activity['description']) ?>
                                            <span class="updated-by">
                                                <i class="bi bi-person-circle ms-1"></i> <?= htmlspecialchars($updated_by) ?>
                                            </span>
                                        </div>
                                        <div class="activity-time">
                                            <i class="bi bi-clock me-1"></i><?= timeAgo($activity['created_at']) ?>
                                        </div>
                                    </div>
                                    <a href="<?= htmlspecialchars($activity['link']) ?>" class="activity-link" title="View">
                                        <i class="bi bi-eye"></i>
                                    </a>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="text-center py-4" style="color: var(--osmi-gray-500);">
                                <i class="bi bi-inbox fs-1 d-block mb-2 opacity-25"></i>
                                <p class="mb-0">No recent activity yet.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="col-xl-5">
                <!-- Quick Stats -->
                <div class="card-light shadow-sm mb-3 animate-fade-in">
                    <div class="card-header-light">
                        <div><i class="bi bi-graph-up header-icon"></i> Quick Stats</div>
                    </div>
                    <div class="card-body-light">
                        <div class="row g-2">
                            <div class="col-6">
                                <div class="quick-stat-box">
                                    <div class="qs-label">Today</div>
                                    <div class="qs-number" style="color: var(--osmi-blue);"><?= $today_applications ?></div>
                                    <div class="qs-label" style="font-size:0.5rem;">New Applications</div>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="quick-stat-box">
                                    <div class="qs-label">This Week</div>
                                    <div class="qs-number" style="color: #059669;"><?= $this_week_deployments ?></div>
                                    <div class="qs-label" style="font-size:0.5rem;">Deployments</div>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="quick-stat-box">
                                    <div class="qs-label">Pending Docs</div>
                                    <div class="qs-number" style="color: #d97706;"><?= $pending_docs ?></div>
                                    <div class="qs-label" style="font-size:0.5rem;">Need Verification</div>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="quick-stat-box">
                                    <div class="qs-label">Expiring Soon</div>
                                    <div class="qs-number" style="color: #dc2626;"><?= $expiring_7_days ?></div>
                                    <div class="qs-label" style="font-size:0.5rem;">Within 7 Days</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- CHARTS ROW 1 - LIGHT THEME -->
        <!-- ========================================== -->
        <div class="row g-4 mb-4">
            <div class="col-xl-6">
                <div class="card-light shadow-sm animate-fade-in">
                    <div class="card-header-light">
                        <span><i class="bi bi-pie-chart-fill header-icon"></i> Applicant Status Breakdown</span>
                        <span class="badge-light">Distribution</span>
                    </div>
                    <div class="card-body-light" style="padding: 10px;">
                        <?php if (!empty($status_labels) && !empty($status_counts) && array_sum($status_counts) > 0): ?>
                            <canvas id="statusChart" style="width:100%; height:300px; display:block;"></canvas>
                        <?php else: ?>
                            <div style="display:flex; align-items:center; justify-content:center; height:300px; color: var(--osmi-gray-500);">
                                <div style="text-align:center;">
                                    <i class="bi bi-inbox" style="font-size:2.5rem; opacity:0.25; display:block; margin-bottom:8px;"></i>
                                    <p style="margin:0;">No data available</p>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="col-xl-6">
                <div class="card-light shadow-sm animate-fade-in">
                    <div class="card-header-light">
                        <span><i class="bi bi-bar-chart-fill header-icon"></i> Monthly Recruitment</span>
                        <span class="badge-light">Last 6 Months</span>
                    </div>
                    <div class="card-body-light" style="padding: 10px;">
                        <?php if (!empty($month_labels) && !empty($month_counts) && array_sum($month_counts) > 0): ?>
                            <canvas id="recruitmentChart" style="width:100%; height:300px; display:block;"></canvas>
                        <?php else: ?>
                            <div style="display:flex; align-items:center; justify-content:center; height:300px; color: var(--osmi-gray-500);">
                                <div style="text-align:center;">
                                    <i class="bi bi-inbox" style="font-size:2.5rem; opacity:0.25; display:block; margin-bottom:8px;"></i>
                                    <p style="margin:0;">No data available</p>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- CHARTS ROW 2 - LIGHT THEME -->
        <!-- ========================================== -->
        <div class="row g-4 mb-4">
            <div class="col-xl-6">
                <div class="card-light shadow-sm animate-fade-in">
                    <div class="card-header-light">
                        <span><i class="bi bi-graph-up-arrow header-icon"></i> Deployment Trend</span>
                        <span class="badge-light" style="background: rgba(5, 150, 105, 0.1); color: #059669;">Last 6 Months</span>
                    </div>
                    <div class="card-body-light" style="padding: 10px;">
                        <?php if (!empty($deploy_labels) && !empty($deploy_counts) && array_sum($deploy_counts) > 0): ?>
                            <canvas id="deploymentChart" style="width:100%; height:260px; display:block;"></canvas>
                        <?php else: ?>
                            <div style="display:flex; align-items:center; justify-content:center; height:260px; color: var(--osmi-gray-500);">
                                <div style="text-align:center;">
                                    <i class="bi bi-inbox" style="font-size:2.5rem; opacity:0.25; display:block; margin-bottom:8px;"></i>
                                    <p style="margin:0;">No deployment data available</p>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="col-xl-6">
                <div class="card-light shadow-sm animate-fade-in">
                    <div class="card-header-light">
                        <span><i class="bi bi-globe-americas header-icon"></i> Deployment per Country</span>
                        <span class="badge-light" style="background: rgba(124, 58, 237, 0.1); color: #7c3aed;">Distribution</span>
                    </div>
                    <div class="card-body-light" style="padding: 10px;">
                        <?php if (!empty($country_labels) && !empty($country_counts) && array_sum($country_counts) > 0): ?>
                            <canvas id="countryChart" style="width:100%; height:260px; display:block;"></canvas>
                        <?php else: ?>
                            <div style="display:flex; align-items:center; justify-content:center; height:260px; color: var(--osmi-gray-500);">
                                <div style="text-align:center;">
                                    <i class="bi bi-inbox" style="font-size:2.5rem; opacity:0.25; display:block; margin-bottom:8px;"></i>
                                    <p style="margin:0;">No deployment data available</p>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- APPLICANT FUNNEL CHART - LIGHT THEME -->
        <!-- ========================================== -->
        <div class="row g-4 mb-4">
            <div class="col-12">
                <div class="card-light shadow-sm animate-fade-in">
                    <div class="card-header-light">
                        <span><i class="bi bi-funnel-fill header-icon"></i> Applicant Funnel</span>
                        <span class="badge-light" style="background: rgba(201, 34, 44, 0.1); color: var(--osmi-red);">Conversion Pipeline</span>
                    </div>
                    <div class="card-body-light" style="padding: 10px;">
                        <?php if (!empty($funnel_values) && array_sum($funnel_values) > 0): ?>
                            <canvas id="funnelChart" style="width:100%; height:300px; display:block;"></canvas>
                        <?php else: ?>
                            <div style="display:flex; align-items:center; justify-content:center; height:300px; color: var(--osmi-gray-500);">
                                <div style="text-align:center;">
                                    <i class="bi bi-inbox" style="font-size:2.5rem; opacity:0.25; display:block; margin-bottom:8px;"></i>
                                    <p style="margin:0;">No funnel data available</p>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Missing Documents -->
        <?php if ($missing_docs_count > 0 && $missing_docs_result): ?>
            <div class="card-light shadow-sm animate-fade-in">
                <div class="card-header-light" style="cursor:pointer;" onclick="toggleMissingDocs()">
                    <span>
                        <i class="bi bi-exclamation-triangle-fill text-warning me-2" style="color: #d97706 !important;"></i> 
                        Missing Documents
                        <span class="badge" style="background: #f59e0b; color: #0f172a; margin-left: 6px;"><?= $missing_docs_count ?></span>
                    </span>
                    <div>
                        <span class="text-muted small me-2"><?= $missing_docs_count ?> applicant(s) need attention</span>
                        <i class="bi bi-chevron-down" id="missingDocsIcon" style="color: var(--osmi-gray-500);"></i>
                    </div>
                </div>
                <div id="missingDocsContent" style="display: none; padding: 0;">
                    <div class="card-body-light">
                        <p class="text-muted small mb-2">
                            <i class="bi bi-info-circle me-1"></i> 
                            <strong><?= $missing_docs_count ?></strong> applicant(s) have incomplete documents (less than <strong><?= $min_required ?></strong> verified).
                        </p>
                        <div class="border rounded-3 p-2" style="background: var(--osmi-gray-50); border-color: var(--osmi-gray-200) !important;">
                            <?php while($row = $missing_docs_result->fetch_assoc()): ?>
                                <div class="missing-doc-item">
                                    <span>
                                        <strong style="color: var(--osmi-gray-800);"><?= htmlspecialchars($row['full_name']) ?></strong>
                                        <span class="text-muted small ms-2">(<?= htmlspecialchars($row['unique_id']) ?>)</span>
                                    </span>
                                    <span class="badge-count"><?= $row['verified_count'] ?>/<?= $min_required ?> verified</span>
                                </div>
                            <?php endwhile; ?>
                            <?php if ($missing_docs_count > 5): ?>
                                <div class="text-center mt-2">
                                    <a href="applicants.php?incomplete=1" class="btn btn-sm" style="background: var(--osmi-red); border: none; color: #fff; border-radius: var(--radius-md);">
                                        <i class="bi bi-eye"></i> View All <?= $missing_docs_count ?> Applicants
                                    </a>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Footer -->
        <div class="text-center text-muted small mt-4 pt-3 border-top" style="color: var(--osmi-gray-500) !important; border-color: var(--osmi-gray-200) !important;">
            <i class="bi bi-clock me-1"></i> Dashboard last updated: <?= date('Y-m-d H:i:s') ?>
            <span class="mx-2">|</span>
            <i class="bi bi-person-check me-1"></i> Welcome, <?= htmlspecialchars($_SESSION['full_name'] ?? 'User') ?>
        </div>
    </div>

    <!-- Sync Modal -->
    <div class="modal fade" id="syncModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold"><i class="bi bi-arrow-repeat text-danger me-2" style="color: var(--osmi-red) !important;"></i>Sync Changes</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="syncModalContent">
                    <div class="text-center py-4">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                        <p class="mt-2 text-muted">Loading pending changes...</p>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" style="border-radius:var(--radius-md);font-weight:600; background: var(--osmi-gray-100); border: 1px solid var(--osmi-gray-200); color: var(--osmi-gray-600);">Cancel</button>
                    <button type="button" class="btn btn-danger" id="confirmSyncBtn" onclick="confirmSync()" style="border-radius:var(--radius-md);font-weight:700;padding:10px 28px; background: var(--osmi-red); border: none; color: #fff;">
                        <i class="bi bi-arrow-repeat"></i> Sync Now
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Back to Top -->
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
        // TOGGLE MISSING DOCS
        // ==========================================
        let missingDocsVisible = false;
        
        function toggleMissingDocs() {
            const content = document.getElementById('missingDocsContent');
            const icon = document.getElementById('missingDocsIcon');
            if (content) {
                if (missingDocsVisible) {
                    content.style.display = 'none';
                    if (icon) icon.className = 'bi bi-chevron-down';
                    missingDocsVisible = false;
                } else {
                    content.style.display = 'block';
                    if (icon) icon.className = 'bi bi-chevron-up';
                    missingDocsVisible = true;
                }
            }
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
        // SYNC FUNCTIONALITY
        // ==========================================
        let syncModal = null;

        function updateStatus() {
            fetch('sync.php?action=status')
                .then(response => response.json())
                .then(data => {
                    const statusBadge = document.getElementById('onlineStatus');
                    const pendingBadge = document.getElementById('pendingSyncBadge');
                    const pendingCount = document.getElementById('pendingCount');
                    
                    if (statusBadge) {
                        if (data.online) {
                            statusBadge.className = 'status-badge online';
                            statusBadge.innerHTML = '<span class="dot"></span> Online';
                        } else {
                            statusBadge.className = 'status-badge offline';
                            statusBadge.innerHTML = '<span class="dot"></span> Offline';
                        }
                    }
                    
                    if (pendingBadge && pendingCount) {
                        if (data.pending > 0) {
                            pendingBadge.style.display = 'inline-block';
                            pendingCount.textContent = data.pending;
                        } else {
                            pendingBadge.style.display = 'none';
                        }
                    }
                    
                    const lastSyncLabel = document.getElementById('lastSyncLabel');
                    if (lastSyncLabel) {
                        lastSyncLabel.textContent = data.last_sync || 'Just now';
                    }
                })
                .catch(() => {
                    const statusBadge = document.getElementById('onlineStatus');
                    if (statusBadge) {
                        statusBadge.className = 'status-badge offline';
                        statusBadge.innerHTML = '<span class="dot"></span> Offline';
                    }
                });
        }

        function openSyncModal() {
            const modalEl = document.getElementById('syncModal');
            if (!modalEl) return;
            
            syncModal = new bootstrap.Modal(modalEl);
            
            const content = document.getElementById('syncModalContent');
            if (content) {
                content.innerHTML = `
                    <div class="text-center py-4">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                        <p class="mt-2 text-muted">Loading pending changes...</p>
                    </div>
                `;
            }
            
            syncModal.show();
            
            const confirmBtn = document.getElementById('confirmSyncBtn');
            if (confirmBtn) confirmBtn.disabled = true;
            
            fetch('sync.php?action=pending')
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.items && data.items.length > 0) {
                        let html = `
                            <p class="text-muted small mb-3">The following changes are pending sync. Review them before confirming.</p>
                            <div class="border rounded-3 overflow-hidden" style="border-color: var(--osmi-gray-200) !important;">
                        `;
                        data.items.forEach(item => {
                            const actionClass = item.action || 'update';
                            const actionLabel = (item.action || 'update').toUpperCase();
                            html += `
                                <div class="sync-item">
                                    <div>
                                        <span class="action-badge ${actionClass}">${actionLabel}</span>
                                        <span class="ms-2 fw-semibold">${item.table_name || 'Unknown'}</span>
                                        <span class="text-muted small ms-2">#${item.record_id || 'N/A'}</span>
                                    </div>
                                    <div>
                                        <span class="text-muted small">${item.created_at || ''}</span>
                                        <i class="bi bi-arrow-right text-muted ms-2"></i>
                                    </div>
                                </div>
                            `;
                        });
                        html += `</div>`;
                        html += `
                            <div class="mt-3">
                                <span class="badge" style="background: rgba(245, 158, 11, 0.1); color: #d97706;">
                                    <i class="bi bi-info-circle"></i> ${data.items.length} item(s) pending
                                </span>
                            </div>
                        `;
                        if (content) content.innerHTML = html;
                        if (confirmBtn) confirmBtn.disabled = false;
                    } else {
                        if (content) {
                            content.innerHTML = `
                                <div class="text-center py-4">
                                    <i class="bi bi-check-circle-fill text-success fs-1 d-block mb-2" style="color: #059669 !important;"></i>
                                    <h5 class="text-success fw-bold" style="color: #059669 !important;">All synced!</h5>
                                    <p class="text-muted">No pending changes to sync.</p>
                                </div>
                            `;
                        }
                        if (confirmBtn) confirmBtn.disabled = true;
                    }
                })
                .catch(() => {
                    if (content) {
                        content.innerHTML = `
                            <div class="text-center py-4">
                                <i class="bi bi-exclamation-triangle-fill text-danger fs-1 d-block mb-2" style="color: #dc2626 !important;"></i>
                                <h5 class="text-danger fw-bold" style="color: #dc2626 !important;">Error loading pending items</h5>
                                <p class="text-muted">Please check your connection and try again.</p>
                            </div>
                        `;
                    }
                    if (confirmBtn) confirmBtn.disabled = true;
                });
        }

        function confirmSync() {
            const btn = document.getElementById('confirmSyncBtn');
            if (!btn) return;
            
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span> Syncing...';
            
            const content = document.getElementById('syncModalContent');
            if (content) {
                content.innerHTML = `
                    <div class="text-center py-4">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                        <p class="mt-2 text-muted">Syncing changes...</p>
                    </div>
                `;
            }
            
            fetch('sync.php?action=sync')
                .then(response => response.json())
                .then(data => {
                    if (content) {
                        let html = `
                            <div class="text-center py-4">
                                <i class="bi bi-check-circle-fill text-success fs-1 d-block mb-2" style="color: #059669 !important;"></i>
                                <h5 class="text-success fw-bold" style="color: #059669 !important;">Sync Complete!</h5>
                                <p class="mb-0"><strong>${data.synced || 0}</strong> items synced successfully</p>
                        `;
                        if (data.failed > 0) {
                            html += `<p class="text-danger mb-0"><strong>${data.failed}</strong> items failed</p>`;
                        }
                        if (data.pending > 0) {
                            html += `<p class="text-warning mb-0"><strong>${data.pending}</strong> items still pending</p>`;
                        }
                        html += `</div>`;
                        content.innerHTML = html;
                    }
                    
                    btn.innerHTML = '<i class="bi bi-check"></i> Done';
                    btn.disabled = true;
                    
                    setTimeout(() => {
                        if (syncModal) syncModal.hide();
                        updateStatus();
                    }, 2500);
                })
                .catch(() => {
                    if (content) {
                        content.innerHTML = `
                            <div class="text-center py-4">
                                <i class="bi bi-exclamation-triangle-fill text-danger fs-1 d-block mb-2" style="color: #dc2626 !important;"></i>
                                <h5 class="text-danger fw-bold" style="color: #dc2626 !important;">Sync Failed</h5>
                                <p class="text-muted">Please check your connection and try again.</p>
                            </div>
                        `;
                    }
                    btn.innerHTML = '<i class="bi bi-arrow-repeat"></i> Retry';
                    btn.disabled = false;
                });
        }

        // ==========================================
        // ✅ CHARTS - INITIALIZE AFTER DOM LOAD
        // ==========================================
        document.addEventListener('DOMContentLoaded', function() {
            // Status Chart (Doughnut)
            <?php if (!empty($status_labels) && !empty($status_counts) && array_sum($status_counts) > 0): ?>
            const ctx1 = document.getElementById('statusChart');
            if (ctx1) {
                new Chart(ctx1, {
                    type: 'doughnut',
                    data: {
                        labels: <?= json_encode($status_labels) ?>,
                        datasets: [{
                            data: <?= json_encode($status_counts) ?>,
                            backgroundColor: ['#6c757d', '#0dcaf0', '#0d6efd', '#ffc107', '#fd7e14', '#20c997', '#198754', '#dc3545', '#212529', '#7c3aed'],
                            borderWidth: 2,
                            borderColor: '#ffffff'
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { 
                                position: 'right', 
                                labels: { 
                                    boxWidth: 12, 
                                    font: { size: 11, weight: '500', color: '#334155' }, 
                                    padding: 12,
                                    usePointStyle: true,
                                    pointStyle: 'circle'
                                } 
                            }
                        },
                        cutout: '68%'
                    }
                });
            }
            <?php endif; ?>

            // Monthly Recruitment (Bar)
            <?php if (!empty($month_labels) && !empty($month_counts) && array_sum($month_counts) > 0): ?>
            const ctx2 = document.getElementById('recruitmentChart');
            if (ctx2) {
                new Chart(ctx2, {
                    type: 'bar',
                    data: {
                        labels: <?= json_encode($month_labels) ?>,
                        datasets: [{
                            label: 'New Applicants',
                            data: <?= json_encode($month_counts) ?>,
                            backgroundColor: 'rgba(10, 43, 94, 0.6)',
                            borderColor: '#0a2b5e',
                            borderWidth: 2,
                            borderRadius: 6
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { 
                            legend: { display: false },
                            tooltip: {
                                callbacks: {
                                    label: function(context) {
                                        return context.parsed.y + ' applicants';
                                    }
                                }
                            }
                        },
                        scales: {
                            y: { 
                                beginAtZero: true, 
                                grid: { drawBorder: false, color: 'rgba(0,0,0,0.04)' },
                                ticks: { stepSize: 1, color: '#64748b' }
                            },
                            x: { grid: { display: false }, ticks: { color: '#64748b' } }
                        }
                    }
                });
            }
            <?php endif; ?>

            // Deployment Trend (Line)
            <?php if (!empty($deploy_labels) && !empty($deploy_counts) && array_sum($deploy_counts) > 0): ?>
            const ctx3 = document.getElementById('deploymentChart');
            if (ctx3) {
                new Chart(ctx3, {
                    type: 'line',
                    data: {
                        labels: <?= json_encode($deploy_labels) ?>,
                        datasets: [{
                            label: 'Workers Deployed',
                            data: <?= json_encode($deploy_counts) ?>,
                            backgroundColor: 'rgba(201, 34, 44, 0.10)',
                            borderColor: '#c9222c',
                            borderWidth: 3,
                            tension: 0.3,
                            fill: true,
                            pointBackgroundColor: '#c9222c',
                            pointBorderColor: '#ffffff',
                            pointBorderWidth: 2,
                            pointRadius: 5,
                            pointHoverRadius: 7
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { 
                            legend: { display: false },
                            tooltip: {
                                callbacks: {
                                    label: function(context) {
                                        return context.parsed.y + ' deployed';
                                    }
                                }
                            }
                        },
                        scales: {
                            y: { 
                                beginAtZero: true, 
                                grid: { drawBorder: false, color: 'rgba(0,0,0,0.04)' },
                                ticks: { stepSize: 1, color: '#64748b' }
                            },
                            x: { grid: { display: false }, ticks: { color: '#64748b' } }
                        }
                    }
                });
            }
            <?php endif; ?>

            // Deployment per Country (Bar)
            <?php if (!empty($country_labels) && !empty($country_counts) && array_sum($country_counts) > 0): ?>
            const ctx4 = document.getElementById('countryChart');
            if (ctx4) {
                new Chart(ctx4, {
                    type: 'bar',
                    data: {
                        labels: <?= json_encode($country_labels) ?>,
                        datasets: [{
                            label: 'Workers Deployed',
                            data: <?= json_encode($country_counts) ?>,
                            backgroundColor: [
                                'rgba(124, 58, 237, 0.6)',
                                'rgba(59, 130, 246, 0.6)',
                                'rgba(16, 185, 129, 0.6)',
                                'rgba(245, 158, 11, 0.6)',
                                'rgba(239, 68, 68, 0.6)'
                            ],
                            borderColor: '#7c3aed',
                            borderWidth: 2,
                            borderRadius: 6
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { 
                            legend: { display: false },
                            tooltip: {
                                callbacks: {
                                    label: function(context) {
                                        return context.parsed.y + ' deployed';
                                    }
                                }
                            }
                        },
                        scales: {
                            y: { 
                                beginAtZero: true, 
                                grid: { drawBorder: false, color: 'rgba(0,0,0,0.04)' },
                                ticks: { stepSize: 1, color: '#64748b' }
                            },
                            x: { grid: { display: false }, ticks: { color: '#64748b' } }
                        }
                    }
                });
            }
            <?php endif; ?>

            // Applicant Funnel (Horizontal Bar)
            <?php if (!empty($funnel_values) && array_sum($funnel_values) > 0): ?>
            const ctx5 = document.getElementById('funnelChart');
            if (ctx5) {
                new Chart(ctx5, {
                    type: 'bar',
                    data: {
                        labels: <?= json_encode($funnel_labels) ?>,
                        datasets: [{
                            label: 'Applicants',
                            data: <?= json_encode($funnel_values) ?>,
                            backgroundColor: <?= json_encode($funnel_colors) ?>,
                            borderColor: <?= json_encode($funnel_colors) ?>,
                            borderWidth: 2,
                            borderRadius: 4,
                            barPercentage: 0.6
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        indexAxis: 'y',
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                callbacks: {
                                    label: function(context) {
                                        return context.parsed.x + ' applicants';
                                    }
                                }
                            }
                        },
                        scales: {
                            x: { 
                                beginAtZero: true, 
                                grid: { drawBorder: false, color: 'rgba(0,0,0,0.04)' },
                                ticks: { stepSize: 1, color: '#64748b' }
                            },
                            y: { grid: { display: false }, ticks: { color: '#64748b' } }
                        }
                    }
                });
            }
            <?php endif; ?>
        });

        // ==========================================
        // INIT
        // ==========================================
        updateStatus();
        setInterval(updateStatus, 60000);
    </script>
</body>
</html>