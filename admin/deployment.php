<?php
// ==========================================
// DEPLOYMENT MANAGEMENT - LIGHT THEME
// ==========================================
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';
require_once '../includes/notification_functions.php';
require_once '../includes/mail_functions.php';

// Only HR and Admin can access
if (!can('update_status')) {
    header('Location: index.php');
    exit();
}

$conn = getConnection();
$success_msg = '';
$error_msg = '';

// ==========================================
// HANDLE DEPLOYMENT ACTIONS
// ==========================================

// Deploy Applicant
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['deploy_applicant'])) {
    $applicant_id = intval($_POST['applicant_id']);
    $deployment_date = $_POST['deployment_date'];
    $country = trim($_POST['country']);
    $employer = trim($_POST['employer']);
    $position = trim($_POST['position']);
    $contract_start = $_POST['contract_start'];
    $contract_end = $_POST['contract_end'];
    $notes = trim($_POST['notes']);
    
    // Validate
    if (empty($applicant_id) || empty($deployment_date) || empty($country)) {
        $error_msg = "Deployment date and country are required.";
    } else {
        // Check if applicant is eligible for deployment
        $check_query = $conn->prepare("
            SELECT a.id, a.full_name, a.current_status, 
                COUNT(CASE WHEN ad.status = 'Verified' THEN 1 END) as verified_count
            FROM applicants a
            LEFT JOIN applicant_documents ad ON a.id = ad.applicant_id
            WHERE a.id = ? AND a.current_status = 'Ready for Deployment'
            GROUP BY a.id
        ");
        $check_query->bind_param('i', $applicant_id);
        $check_query->execute();
        $applicant = $check_query->get_result()->fetch_assoc();
        
        if (!$applicant) {
            $error_msg = "Applicant is not ready for deployment. Status must be 'Ready for Deployment'.";
        } else {
            // Update applicant
            $update = $conn->prepare("
                UPDATE applicants SET 
                    deployment_date = ?,
                    deployment_country = ?,
                    deployment_employer = ?,
                    deployment_position = ?,
                    contract_start = ?,
                    contract_end = ?,
                    deployment_status = 'Deployed',
                    deployment_notes = ?,
                    deployed_by = ?,
                    deployed_at = NOW(),
                    current_status = 'Deployed'
                WHERE id = ?
            ");
            $update->bind_param(
                'sssssssii', 
                $deployment_date, 
                $country, 
                $employer, 
                $position, 
                $contract_start, 
                $contract_end, 
                $notes, 
                $_SESSION['user_id'],
                $applicant_id
            );
            
            if ($update->execute()) {
                // Log to history
                $history = $conn->prepare("
                    INSERT INTO deployment_history (
                        applicant_id, action, deployment_date, country, employer, 
                        position, contract_start, contract_end, notes, performed_by
                    ) VALUES (?, 'Deployed', ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $history->bind_param(
                    'isssssssi',
                    $applicant_id,
                    $deployment_date,
                    $country,
                    $employer,
                    $position,
                    $contract_start,
                    $contract_end,
                    $notes,
                    $_SESSION['user_id']
                );
                $history->execute();
                
                // Update status history
                $status_hist = $conn->prepare("
                    INSERT INTO status_history (applicant_id, status, notes, updated_by, created_at) 
                    VALUES (?, 'Deployed', ?, ?, NOW())
                ");
                $deployment_note = "Deployed to $country as $position. Employer: $employer";
                $status_hist->bind_param('iss', $applicant_id, $deployment_note, $_SESSION['user_id']);
                $status_hist->execute();
                
                // Log audit
                logAudit($_SESSION['user_id'], 'DEPLOY', 'applicants', $applicant_id, "Deployed applicant to $country");
                
                // Send notification to applicant
                createApplicantNotification(
                    $applicant_id,
                    'status',
                    '🎉 You Have Been Deployed!',
                    "Congratulations! You have been deployed to $country as $position. Employer: $employer",
                    '../applicant_portal/index.php'
                );
                
                // Send email to applicant
                $app_email = $conn->prepare("SELECT email, full_name FROM applicants WHERE id = ?");
                $app_email->bind_param('i', $applicant_id);
                $app_email->execute();
                $applicant_data = $app_email->get_result()->fetch_assoc();
                
                if ($applicant_data) {
                    sendDeploymentConfirmationEmail(
                        $applicant_data['email'],
                        $applicant_data['full_name'],
                        $country,
                        $position,
                        $employer,
                        $deployment_date
                    );
                }
                
                // Admin notification
                createAdminNotification(
                    'system',
                    'Applicant Deployed: ' . $applicant['full_name'],
                    $applicant['full_name'] . ' has been deployed to ' . $country . ' as ' . $position,
                    '../admin/applicant_view.php?id=' . $applicant_id
                );
                
                $success_msg = "✅ Applicant deployed successfully!";
            } else {
                $error_msg = "Error deploying applicant: " . $conn->error;
            }
        }
    }
}

// ==========================================
// HANDLE DEPLOYMENT UPDATE
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_deployment'])) {
    $applicant_id = intval($_POST['applicant_id']);
    $deployment_date = $_POST['deployment_date'];
    $country = trim($_POST['country']);
    $employer = trim($_POST['employer']);
    $position = trim($_POST['position']);
    $contract_start = $_POST['contract_start'];
    $contract_end = $_POST['contract_end'];
    $notes = trim($_POST['notes']);
    
    $update = $conn->prepare("
        UPDATE applicants SET 
            deployment_date = ?,
            deployment_country = ?,
            deployment_employer = ?,
            deployment_position = ?,
            contract_start = ?,
            contract_end = ?,
            deployment_notes = ?
        WHERE id = ?
    ");
    $update->bind_param('sssssssi', 
        $deployment_date, $country, $employer, $position, 
        $contract_start, $contract_end, $notes, $applicant_id
    );
    
    if ($update->execute()) {
        // Log to history
        $history = $conn->prepare("
            INSERT INTO deployment_history (
                applicant_id, action, deployment_date, country, employer, 
                position, contract_start, contract_end, notes, performed_by
            ) VALUES (?, 'Updated', ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $history->bind_param(
            'isssssssi',
            $applicant_id,
            $deployment_date,
            $country,
            $employer,
            $position,
            $contract_start,
            $contract_end,
            $notes,
            $_SESSION['user_id']
        );
        $history->execute();
        
        logAudit($_SESSION['user_id'], 'UPDATE', 'applicants', $applicant_id, "Updated deployment details");
        $success_msg = "✅ Deployment details updated successfully!";
    } else {
        $error_msg = "Error updating deployment: " . $conn->error;
    }
}

// ==========================================
// HANDLE UNDEPLOY (Return to Ready for Deployment)
// ==========================================
if (isset($_GET['action']) && $_GET['action'] === 'undeploy' && isset($_GET['id'])) {
    $applicant_id = intval($_GET['id']);
    
    // Get applicant info
    $app_query = $conn->prepare("SELECT full_name, deployment_country FROM applicants WHERE id = ?");
    $app_query->bind_param('i', $applicant_id);
    $app_query->execute();
    $applicant = $app_query->get_result()->fetch_assoc();
    
    if ($applicant) {
        $update = $conn->prepare("
            UPDATE applicants SET 
                current_status = 'Ready for Deployment',
                deployment_status = 'Pending',
                deployed_at = NULL
            WHERE id = ?
        ");
        $update->bind_param('i', $applicant_id);
        
        if ($update->execute()) {
            // Log to history
            $history = $conn->prepare("
                INSERT INTO deployment_history (
                    applicant_id, action, notes, performed_by
                ) VALUES (?, 'Undeployed', ?, ?)
            ");
            $note = "Undeployed from " . $applicant['deployment_country'];
            $history->bind_param('isi', $applicant_id, $note, $_SESSION['user_id']);
            $history->execute();
            
            logAudit($_SESSION['user_id'], 'UPDATE', 'applicants', $applicant_id, "Undeployed applicant");
            $success_msg = "✅ Applicant returned to 'Ready for Deployment' status.";
        } else {
            $error_msg = "Error undeleting applicant: " . $conn->error;
        }
    }
}

// ==========================================
// GET DEPLOYMENT DATA
// ==========================================

// Get deployed applicants with filters
$where_clause = "WHERE a.current_status = 'Deployed'";
$params = [];
$types = "";

// Search filter
if (isset($_GET['search']) && !empty($_GET['search'])) {
    $search = "%" . $_GET['search'] . "%";
    $where_clause .= " AND (a.full_name LIKE ? OR a.unique_id LIKE ? OR a.deployment_country LIKE ? OR a.deployment_employer LIKE ?)";
    $params[] = $search;
    $params[] = $search;
    $params[] = $search;
    $params[] = $search;
    $types .= "ssss";
}

// Country filter
if (isset($_GET['country']) && !empty($_GET['country'])) {
    $where_clause .= " AND a.deployment_country = ?";
    $params[] = $_GET['country'];
    $types .= "s";
}

$query = "
    SELECT 
        a.*,
        u.full_name as deployed_by_name
    FROM applicants a
    LEFT JOIN users u ON a.deployed_by = u.id
    $where_clause
    ORDER BY a.deployment_date DESC
";

$stmt = $conn->prepare($query);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$deployed_applicants = $stmt->get_result();

// Get ready for deployment applicants
$ready_query = $conn->prepare("
    SELECT a.*, 
        COUNT(CASE WHEN ad.status = 'Verified' THEN 1 END) as verified_count
    FROM applicants a
    LEFT JOIN applicant_documents ad ON a.id = ad.applicant_id
    WHERE a.current_status = 'Ready for Deployment'
    GROUP BY a.id
    ORDER BY a.created_at ASC
");
$ready_query->execute();
$ready_applicants = $ready_query->get_result();

// Get countries for filter
$countries_query = $conn->query("SELECT DISTINCT deployment_country FROM applicants WHERE deployment_country IS NOT NULL ORDER BY deployment_country");
$countries = [];
while ($row = $countries_query->fetch_assoc()) {
    $countries[] = $row['deployment_country'];
}

// Get deployment stats
$stats_query = $conn->query("
    SELECT 
        COUNT(*) as total_deployed,
        COUNT(DISTINCT deployment_country) as total_countries,
        SUM(CASE WHEN deployment_status = 'Deployed' THEN 1 ELSE 0 END) as active_deployments,
        SUM(CASE WHEN deployment_status = 'Completed' THEN 1 ELSE 0 END) as completed
    FROM applicants 
    WHERE current_status = 'Deployed'
");
$stats = $stats_query->fetch_assoc();

// Get recent deployments
$recent_query = $conn->query("
    SELECT a.*, u.full_name as deployed_by_name
    FROM applicants a
    LEFT JOIN users u ON a.deployed_by = u.id
    WHERE a.current_status = 'Deployed'
    ORDER BY a.deployed_at DESC
    LIMIT 5
");
$recent_deployments = $recent_query->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Deployment Management - OSMI</title>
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
           STAT CARDS - Light
           ========================================================== */
        .stat-card {
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-lg);
            padding: 20px 24px;
            position: relative;
            overflow: hidden;
            transition: border-color 0.3s, box-shadow 0.3s, transform 0.3s;
            box-shadow: var(--shadow-sm);
            height: 100%;
        }
        .stat-card:hover {
            border-color: var(--osmi-gray-300);
            box-shadow: var(--shadow-md);
            transform: translateY(-4px);
        }
        .stat-card .stat-icon {
            position: absolute;
            right: 16px;
            top: 50%;
            transform: translateY(-50%);
            font-size: 2.8rem;
            opacity: 0.06;
            color: var(--osmi-gray-800);
            z-index: 0;
        }
        .stat-card .stat-number {
            font-size: 2rem;
            font-weight: 900;
            margin: 0;
            line-height: 1.2;
            letter-spacing: -0.5px;
            color: var(--osmi-gray-800);
            position: relative;
            z-index: 1;
        }
        .stat-card .stat-label {
            font-size: 0.65rem;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            color: var(--osmi-gray-500);
            font-weight: 600;
            margin: 0;
            position: relative;
            z-index: 1;
        }
        .stat-card .stat-accent {
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            height: 3px;
            border-radius: 0 0 var(--radius-lg) var(--radius-lg);
        }
        .stat-card .stat-accent.blue { background: var(--osmi-blue); }
        .stat-card .stat-accent.green { background: #059669; }
        .stat-card .stat-accent.cyan { background: #06b6d4; }
        .stat-card .stat-accent.orange { background: #f59e0b; }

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

        /* Ready for deployment special header */
        .card-header-ready {
            border-left: 3px solid #f59e0b;
        }
        .card-header-ready .header-icon {
            color: #f59e0b;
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

        /* ==========================================================
           STATUS BADGES (deployment) - Light
           ========================================================== */
        .deployment-badge {
            display: inline-block;
            padding: 2px 12px;
            border-radius: 20px;
            font-size: 0.6rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }
        .deployment-badge.active {
            background: rgba(5, 150, 105, 0.1);
            color: #059669;
        }
        .deployment-badge.completed {
            background: rgba(59, 130, 246, 0.1);
            color: #2563eb;
        }
        .deployment-badge.pending {
            background: rgba(245, 158, 11, 0.1);
            color: #d97706;
        }

        /* ==========================================================
           APPLICANT STATUS BADGES - Light
           ========================================================== */
        .badge-status {
            display: inline-block;
            padding: 3px 14px;
            border-radius: 30px;
            font-weight: 700;
            font-size: 0.55rem;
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
           BUTTONS - Light
           ========================================================== */
        .btn {
            border-radius: var(--radius-md);
            font-weight: 600;
            transition: all var(--transition);
            padding: 6px 16px;
            font-size: 0.78rem;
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
            box-shadow: 0 4px 12px rgba(5, 150, 105, 0.15);
        }
        .btn-success:hover { background: #047857; color: #fff; }

        .btn-danger {
            background: #dc2626;
            border: none;
            color: #fff;
        }
        .btn-danger:hover { background: #b91c1c; color: #fff; }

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
           FILTER FORM (compact) - Light
           ========================================================== */
        .filter-form .form-control,
        .filter-form .form-select {
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-md);
            padding: 5px 10px;
            font-size: 0.75rem;
            color: var(--osmi-gray-800);
            transition: all var(--transition);
            height: 32px;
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
            font-size: 0.72rem;
            color: var(--osmi-gray-700);
            margin-bottom: 2px;
        }
        .modal .form-control,
        .modal .form-select {
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-md);
            padding: 8px 14px;
            font-size: 0.85rem;
            color: var(--osmi-gray-800);
            transition: all var(--transition);
        }
        .modal .form-control:focus,
        .modal .form-select:focus {
            border-color: var(--osmi-blue);
            box-shadow: 0 0 0 3px rgba(10, 43, 94, 0.08);
            color: var(--osmi-gray-800);
            background: #ffffff;
        }
        .modal .form-select option {
            background: #ffffff;
            color: var(--osmi-gray-800);
        }
        .modal .form-control::placeholder {
            color: var(--osmi-gray-400);
        }

        .modal .info-box {
            background: var(--osmi-gray-50);
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-md);
            padding: 12px 16px;
            margin-bottom: 16px;
        }
        .modal .info-box .info-label {
            font-size: 0.6rem;
            text-transform: uppercase;
            color: var(--osmi-gray-500);
            letter-spacing: 0.5px;
        }
        .modal .info-box .info-value {
            font-weight: 700;
            color: var(--osmi-gray-800);
            font-size: 0.95rem;
        }
        .modal .info-box .info-value.text-primary {
            color: var(--osmi-red);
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
           RESPONSIVE
           ========================================================== */
        @media (max-width: 992px) {
            .page-header { flex-direction: column; align-items: stretch; }
            .page-header h2 { font-size: 1.3rem; }
            .stat-card .stat-number { font-size: 1.5rem; }
            .stat-card .stat-icon { font-size: 2rem; }
            .table-light-premium thead th { font-size: 0.5rem; padding: 6px 8px; }
            .table-light-premium tbody td { padding: 6px 8px; font-size: 0.7rem; }
            .card-header-light { padding: 10px 16px; flex-direction: column; align-items: stretch; }
            .back-to-top { bottom: 16px; right: 16px; width: 38px; height: 38px; font-size: 1rem; }
        }

        @media (max-width: 768px) {
            .main-content { padding: 12px; }
            .page-header .subtitle { font-size: 0.8rem; }
            .header-badge { font-size: 0.6rem; padding: 3px 10px; }
            .header-badge .badge-count { font-size: 0.7rem; }
        }

        @media (max-width: 480px) {
            .main-content { padding: 8px; }
            .page-header h2 { font-size: 1.1rem; }
            .table-light-premium thead th { font-size: 0.4rem; padding: 4px 4px; }
            .table-light-premium tbody td { padding: 4px 4px; font-size: 0.6rem; }
            .btn-sm { font-size: 0.55rem; padding: 2px 6px; }
            .badge-status { font-size: 0.45rem; padding: 2px 8px; }
            .stat-card { padding: 14px 16px; }
            .stat-card .stat-number { font-size: 1.2rem; }
            .stat-card .stat-icon { font-size: 1.5rem; }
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
            <h5 class="mb-0 fw-bold text-osmi-gray-800">Deployment Management</h5>
            <div></div>
        </div>

        <!-- ========================================== -->
        <!-- ALERTS -->
        <!-- ========================================== -->
        <?php if ($success_msg): ?>
            <div class="alert-light alert-success alert-dismissible fade show shadow-sm animate-fade-in" role="alert">
                <div class="d-flex align-items-center gap-3">
                    <i class="bi bi-check-circle-fill alert-icon"></i>
                    <span><?= $success_msg ?></span>
                    <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
                </div>
            </div>
        <?php endif; ?>
        
        <?php if ($error_msg): ?>
            <div class="alert-light alert-danger alert-dismissible fade show shadow-sm animate-fade-in" role="alert">
                <div class="d-flex align-items-center gap-3">
                    <i class="bi bi-exclamation-triangle-fill alert-icon"></i>
                    <span><?= $error_msg ?></span>
                    <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
                </div>
            </div>
        <?php endif; ?>

        <!-- ========================================== -->
        <!-- PAGE HEADER -->
        <!-- ========================================== -->
        <div class="page-header animate-fade-in">
            <div>
                <h2><i class="bi bi-rocket-takeoff me-2"></i>Deployment Management</h2>
                <p class="subtitle">Manage deployed workers and track deployment history.</p>
            </div>
            <div class="header-actions">
                <span class="header-badge">
                    <i class="bi bi-people"></i>
                    <span class="badge-count"><?= $stats['total_deployed'] ?? 0 ?></span>
                    <span>Deployed</span>
                </span>
                <span class="header-badge">
                    <i class="bi bi-globe"></i>
                    <span class="badge-count"><?= $stats['total_countries'] ?? 0 ?></span>
                    <span>Countries</span>
                </span>
                <span class="header-badge">
                    <i class="bi bi-check-circle"></i>
                    <span class="badge-count"><?= $stats['active_deployments'] ?? 0 ?></span>
                    <span>Active</span>
                </span>
                <a href="index.php" class="btn-back d-none d-sm-inline-flex">
                    <i class="bi bi-arrow-left"></i> Back
                </a>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- STATISTICS CARDS -->
        <!-- ========================================== -->
        <div class="row g-3 mb-4 animate-fade-in animate-fade-in-d1">
            <div class="col-xl-3 col-lg-6">
                <div class="stat-card">
                    <i class="bi bi-people-fill stat-icon"></i>
                    <div class="stat-number"><?= $stats['total_deployed'] ?? 0 ?></div>
                    <div class="stat-label">Total Deployed</div>
                    <div class="stat-accent blue"></div>
                </div>
            </div>
            <div class="col-xl-3 col-lg-6">
                <div class="stat-card">
                    <i class="bi bi-globe stat-icon"></i>
                    <div class="stat-number"><?= $stats['total_countries'] ?? 0 ?></div>
                    <div class="stat-label">Countries</div>
                    <div class="stat-accent green"></div>
                </div>
            </div>
            <div class="col-xl-3 col-lg-6">
                <div class="stat-card">
                    <i class="bi bi-check-circle stat-icon"></i>
                    <div class="stat-number"><?= $stats['active_deployments'] ?? 0 ?></div>
                    <div class="stat-label">Active Deployments</div>
                    <div class="stat-accent cyan"></div>
                </div>
            </div>
            <div class="col-xl-3 col-lg-6">
                <div class="stat-card">
                    <i class="bi bi-clock-history stat-icon"></i>
                    <div class="stat-number"><?= $stats['completed'] ?? 0 ?></div>
                    <div class="stat-label">Completed</div>
                    <div class="stat-accent orange"></div>
                </div>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- READY FOR DEPLOYMENT LIST -->
        <!-- ========================================== -->
        <?php if ($ready_applicants->num_rows > 0): ?>
            <div class="card-light animate-fade-in animate-fade-in-d1">
                <div class="card-header-light card-header-ready">
                    <div>
                        <i class="bi bi-clock header-icon"></i> Ready for Deployment
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge" style="background: rgba(245, 158, 11, 0.1); color: #d97706; padding: 4px 14px;">
                            <?= $ready_applicants->num_rows ?> Ready
                        </span>
                        <span class="text-muted small">Click "Deploy" to process</span>
                    </div>
                </div>
                <div class="card-body-light">
                    <div class="table-responsive">
                        <table class="table-light-premium">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Full Name</th>
                                    <th>Position</th>
                                    <th>Verified Docs</th>
                                    <th>Status</th>
                                    <th class="text-center">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while($row = $ready_applicants->fetch_assoc()): ?>
                                    <tr>
                                        <td><span class="fw-bold" style="font-size:0.75rem; color: var(--osmi-gray-800);"><?= $row['unique_id'] ?></span></td>
                                        <td style="color: var(--osmi-gray-800);"><?= htmlspecialchars($row['full_name']) ?></td>
                                        <td><?= htmlspecialchars($row['position_applied']) ?></td>
                                        <td>
                                            <span class="badge" style="background: rgba(5, 150, 105, 0.1); color: #059669;"><?= $row['verified_count'] ?? 0 ?>/21</span>
                                            <?php if (($row['verified_count'] ?? 0) >= 21): ?>
                                                <span class="badge" style="background: rgba(5, 150, 105, 0.15); color: #059669; margin-left: 4px;">✅ Complete</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= getStatusBadge($row['current_status']) ?></td>
                                        <td class="text-center">
                                            <button class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#deployModal" 
                                                    data-id="<?= $row['id'] ?>" 
                                                    data-name="<?= htmlspecialchars($row['full_name']) ?>"
                                                    data-position="<?= htmlspecialchars($row['position_applied']) ?>">
                                                <i class="bi bi-rocket-takeoff"></i> Deploy
                                            </button>
                                            <a href="applicant_view.php?id=<?= $row['id'] ?>" class="btn btn-primary btn-sm">
                                                <i class="bi bi-eye"></i>
                                            </a>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- ========================================== -->
        <!-- DEPLOYED WORKERS LIST -->
        <!-- ========================================== -->
        <div class="card-light animate-fade-in animate-fade-in-d2">
            <div class="card-header-light">
                <div>
                    <i class="bi bi-list-ul header-icon"></i> Deployed Workers
                </div>
                <div class="d-flex gap-2 align-items-center flex-wrap">
                    <span class="badge" style="background: rgba(5, 150, 105, 0.1); color: #059669; padding: 4px 14px;">
                        <i class="bi bi-person me-1"></i> <?= $deployed_applicants->num_rows ?> Workers
                    </span>
                    <form method="GET" class="d-flex gap-1 filter-form align-items-center">
                        <input type="text" name="search" class="form-control form-control-sm" 
                               placeholder="Search..." value="<?= htmlspecialchars($_GET['search'] ?? '') ?>" style="width: 130px;">
                        <select name="country" class="form-select form-select-sm" style="width: 120px;">
                            <option value="">All Countries</option>
                            <?php foreach ($countries as $country): ?>
                                <option value="<?= $country ?>" <?= ($_GET['country'] ?? '') == $country ? 'selected' : '' ?>><?= $country ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-search"></i></button>
                        <a href="deployment.php" class="btn btn-secondary btn-sm"><i class="bi bi-x-circle"></i></a>
                    </form>
                </div>
            </div>
            <div class="card-body-light">
                <div class="table-responsive">
                    <table class="table-light-premium">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Full Name</th>
                                <th>Position</th>
                                <th>Country</th>
                                <th>Employer</th>
                                <th>Deployment Date</th>
                                <th>Status</th>
                                <th class="text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($deployed_applicants->num_rows > 0): ?>
                                <?php while($row = $deployed_applicants->fetch_assoc()): ?>
                                    <tr>
                                        <td><span class="fw-bold" style="font-size:0.75rem; color: var(--osmi-gray-800);"><?= $row['unique_id'] ?></span></td>
                                        <td style="color: var(--osmi-gray-800);"><?= htmlspecialchars($row['full_name']) ?></td>
                                        <td><?= htmlspecialchars($row['deployment_position'] ?: $row['position_applied']) ?></td>
                                        <td>
                                            <span class="badge" style="background: rgba(10, 43, 94, 0.08); color: var(--osmi-blue);">
                                                <i class="bi bi-globe2 me-1"></i> <?= htmlspecialchars($row['deployment_country']) ?>
                                            </span>
                                        </td>
                                        <td><?= htmlspecialchars($row['deployment_employer'] ?? 'N/A') ?></td>
                                        <td><?= $row['deployment_date'] ? date('M d, Y', strtotime($row['deployment_date'])) : 'N/A' ?></td>
                                        <td>
                                            <span class="deployment-badge <?= strtolower($row['deployment_status'] ?? 'active') ?>">
                                                <?= $row['deployment_status'] ?? 'Active' ?>
                                            </span>
                                        </td>
                                        <td class="text-center">
                                            <div class="d-flex flex-wrap gap-1 justify-content-center">
                                                <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#editDeploymentModal"
                                                        data-id="<?= $row['id'] ?>"
                                                        data-name="<?= htmlspecialchars($row['full_name']) ?>"
                                                        data-country="<?= htmlspecialchars($row['deployment_country']) ?>"
                                                        data-employer="<?= htmlspecialchars($row['deployment_employer']) ?>"
                                                        data-position="<?= htmlspecialchars($row['deployment_position']) ?>"
                                                        data-date="<?= $row['deployment_date'] ?>"
                                                        data-contract-start="<?= $row['contract_start'] ?>"
                                                        data-contract-end="<?= $row['contract_end'] ?>"
                                                        data-notes="<?= htmlspecialchars($row['deployment_notes'] ?? '') ?>">
                                                    <i class="bi bi-pencil"></i>
                                                </button>
                                                <a href="?action=undeploy&id=<?= $row['id'] ?>" class="btn btn-warning btn-sm" 
                                                   onclick="return confirm('⚠️ Return this applicant to Ready for Deployment status? This will undo the deployment.')">
                                                    <i class="bi bi-arrow-counterclockwise"></i>
                                                </a>
                                                <a href="applicant_view.php?id=<?= $row['id'] ?>" class="btn btn-secondary btn-sm">
                                                    <i class="bi bi-eye"></i>
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="8" class="text-center py-5 empty-state">
                                        <i class="bi bi-inbox d-block mb-2"></i>
                                        <h5>No deployed workers found</h5>
                                        <p><?= !empty($_GET) ? 'Try adjusting your search filters.' : 'Start by deploying ready applicants.' ?></p>
                                        <?php if (!empty($_GET)): ?>
                                            <a href="deployment.php" class="btn btn-primary btn-sm">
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
            <i class="bi bi-rocket-takeoff me-1"></i> <?= $stats['total_deployed'] ?? 0 ?> deployed workers
        </div>
    </div>

    <!-- ========================================== -->
    <!-- DEPLOY MODAL -->
    <!-- ========================================== -->
    <div class="modal fade" id="deployModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-rocket-takeoff text-success me-2" style="color: #059669 !important;"></i>Deploy Applicant
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="applicant_id" id="deploy_applicant_id">
                        <input type="hidden" name="deploy_applicant" value="1">
                        
                        <div class="info-box">
                            <div class="info-label">Applicant</div>
                            <div class="info-value text-primary" id="deploy_applicant_name"></div>
                            <div class="info-label mt-2">Position</div>
                            <div class="info-value" id="deploy_applicant_position"></div>
                        </div>

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label"><i class="bi bi-calendar-event me-1"></i> Deployment Date <span class="text-danger">*</span></label>
                                <input type="date" name="deployment_date" class="form-control" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label"><i class="bi bi-globe me-1"></i> Country <span class="text-danger">*</span></label>
                                <select name="country" class="form-select" required>
                                    <option value="">Select Country</option>
                                    <option value="Saudi Arabia">🇸🇦 Saudi Arabia</option>
                                    <option value="UAE">🇦🇪 UAE</option>
                                    <option value="Qatar">🇶🇦 Qatar</option>
                                    <option value="Kuwait">🇰🇼 Kuwait</option>
                                    <option value="Oman">🇴🇲 Oman</option>
                                    <option value="Bahrain">🇧🇭 Bahrain</option>
                                    <option value="Singapore">🇸🇬 Singapore</option>
                                    <option value="Malaysia">🇲🇾 Malaysia</option>
                                    <option value="Japan">🇯🇵 Japan</option>
                                    <option value="South Korea">🇰🇷 South Korea</option>
                                    <option value="Taiwan">🇹🇼 Taiwan</option>
                                    <option value="Hong Kong">🇭🇰 Hong Kong</option>
                                    <option value="Macau">🇲🇴 Macau</option>
                                    <option value="United Kingdom">🇬🇧 United Kingdom</option>
                                    <option value="USA">🇺🇸 USA</option>
                                    <option value="Canada">🇨🇦 Canada</option>
                                    <option value="Australia">🇦🇺 Australia</option>
                                    <option value="New Zealand">🇳🇿 New Zealand</option>
                                    <option value="Others">🌍 Others</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label"><i class="bi bi-building me-1"></i> Employer</label>
                                <input type="text" name="employer" class="form-control" placeholder="Employer name">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label"><i class="bi bi-briefcase me-1"></i> Position</label>
                                <input type="text" name="position" class="form-control" placeholder="Position title">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label"><i class="bi bi-calendar-plus me-1"></i> Contract Start</label>
                                <input type="date" name="contract_start" class="form-control">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label"><i class="bi bi-calendar-minus me-1"></i> Contract End</label>
                                <input type="date" name="contract_end" class="form-control">
                            </div>
                            <div class="col-12">
                                <label class="form-label"><i class="bi bi-chat-text me-1"></i> Notes</label>
                                <textarea name="notes" class="form-control" rows="3" placeholder="Additional notes about the deployment..."></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-success">
                            <i class="bi bi-rocket-takeoff"></i> Deploy Applicant
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ========================================== -->
    <!-- EDIT DEPLOYMENT MODAL -->
    <!-- ========================================== -->
    <div class="modal fade" id="editDeploymentModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-pencil text-primary me-2" style="color: var(--osmi-blue) !important;"></i>Update Deployment
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="applicant_id" id="edit_applicant_id">
                        <input type="hidden" name="update_deployment" value="1">
                        
                        <div class="info-box">
                            <div class="info-label">Applicant</div>
                            <div class="info-value text-primary" id="edit_applicant_name"></div>
                        </div>

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label"><i class="bi bi-calendar-event me-1"></i> Deployment Date</label>
                                <input type="date" name="deployment_date" id="edit_deployment_date" class="form-control">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label"><i class="bi bi-globe me-1"></i> Country</label>
                                <select name="country" id="edit_country" class="form-select">
                                    <option value="">Select Country</option>
                                    <option value="Saudi Arabia">🇸🇦 Saudi Arabia</option>
                                    <option value="UAE">🇦🇪 UAE</option>
                                    <option value="Qatar">🇶🇦 Qatar</option>
                                    <option value="Kuwait">🇰🇼 Kuwait</option>
                                    <option value="Oman">🇴🇲 Oman</option>
                                    <option value="Bahrain">🇧🇭 Bahrain</option>
                                    <option value="Singapore">🇸🇬 Singapore</option>
                                    <option value="Malaysia">🇲🇾 Malaysia</option>
                                    <option value="Japan">🇯🇵 Japan</option>
                                    <option value="South Korea">🇰🇷 South Korea</option>
                                    <option value="Taiwan">🇹🇼 Taiwan</option>
                                    <option value="Hong Kong">🇭🇰 Hong Kong</option>
                                    <option value="Macau">🇲🇴 Macau</option>
                                    <option value="United Kingdom">🇬🇧 United Kingdom</option>
                                    <option value="USA">🇺🇸 USA</option>
                                    <option value="Canada">🇨🇦 Canada</option>
                                    <option value="Australia">🇦🇺 Australia</option>
                                    <option value="New Zealand">🇳🇿 New Zealand</option>
                                    <option value="Others">🌍 Others</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label"><i class="bi bi-building me-1"></i> Employer</label>
                                <input type="text" name="employer" id="edit_employer" class="form-control">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label"><i class="bi bi-briefcase me-1"></i> Position</label>
                                <input type="text" name="position" id="edit_position" class="form-control">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label"><i class="bi bi-calendar-plus me-1"></i> Contract Start</label>
                                <input type="date" name="contract_start" id="edit_contract_start" class="form-control">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label"><i class="bi bi-calendar-minus me-1"></i> Contract End</label>
                                <input type="date" name="contract_end" id="edit_contract_end" class="form-control">
                            </div>
                            <div class="col-12">
                                <label class="form-label"><i class="bi bi-chat-text me-1"></i> Notes</label>
                                <textarea name="notes" id="edit_notes" class="form-control" rows="3"></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-save"></i> Update Deployment
                        </button>
                    </div>
                </form>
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
        // DEPLOY MODAL - POPULATE DATA
        // ==========================================
        const deployModal = document.getElementById('deployModal');
        if (deployModal) {
            deployModal.addEventListener('show.bs.modal', function(event) {
                const button = event.relatedTarget;
                document.getElementById('deploy_applicant_id').value = button.getAttribute('data-id');
                document.getElementById('deploy_applicant_name').textContent = button.getAttribute('data-name');
                document.getElementById('deploy_applicant_position').textContent = button.getAttribute('data-position');
            });
        }

        // ==========================================
        // EDIT DEPLOYMENT MODAL - POPULATE DATA
        // ==========================================
        const editDeploymentModal = document.getElementById('editDeploymentModal');
        if (editDeploymentModal) {
            editDeploymentModal.addEventListener('show.bs.modal', function(event) {
                const button = event.relatedTarget;
                document.getElementById('edit_applicant_id').value = button.getAttribute('data-id');
                document.getElementById('edit_applicant_name').textContent = button.getAttribute('data-name');
                document.getElementById('edit_country').value = button.getAttribute('data-country') || '';
                document.getElementById('edit_employer').value = button.getAttribute('data-employer') || '';
                document.getElementById('edit_position').value = button.getAttribute('data-position') || '';
                document.getElementById('edit_deployment_date').value = button.getAttribute('data-date') || '';
                document.getElementById('edit_contract_start').value = button.getAttribute('data-contract-start') || '';
                document.getElementById('edit_contract_end').value = button.getAttribute('data-contract-end') || '';
                document.getElementById('edit_notes').value = button.getAttribute('data-notes') || '';
            });
        }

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
                    }, 8000);
                }
            });
        });

        // ==========================================
        // KEYBOARD SHORTCUTS
        // ==========================================
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                const modals = document.querySelectorAll('.modal.show');
                modals.forEach(modal => {
                    const instance = bootstrap.Modal.getInstance(modal);
                    if (instance) instance.hide();
                });
                const sidebar = document.getElementById('appSidebar');
                if (window.innerWidth <= 992 && sidebar && sidebar.classList.contains('open')) {
                    closeSidebar();
                }
            }
        });
    </script>
</body>
</html>