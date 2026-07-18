<?php
// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);
// ==========================================
// INCLUDES
// ==========================================
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

$conn = getConnection();

// ==========================================
// DEFINE REQUIRED DOCUMENT COUNT
// ==========================================
$required_docs = [
    'CV', 'PSA', 'NBI', 'COE', 'Training', 'Diploma', 'EREG', 'PEOS', 'Passport_Photo',
    'Contract', 'DMW_Contract', 'Medical', 'OEC', 'SSS', 'PAGIBIG', 'PHILHEALTH',
    'PDOS', 'AMWA_Insurance', 'VISA', 'PTA', 
];
$min_required = count($required_docs);

// ==========================================
// HANDLE CSV EXPORT
// ==========================================
if (isset($_GET['export']) && isset($_GET['type'])) {
    $export_type = $_GET['type'];
    $filename = date('Y-m-d') . "_" . $export_type . ".csv";
    
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    
    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF");
    
    if ($export_type == 'deployed') {
        fputcsv($output, ['ID', 'Full Name', 'Position', 'Passport', 'Email', 'Source', 'Date Deployed']);
        $query = "SELECT unique_id, full_name, position_applied, passport_number, email, applicant_source, created_at FROM applicants WHERE current_status = 'Deployed' ORDER BY created_at DESC";
        $result = $conn->query($query);
        while ($row = $result->fetch_assoc()) {
            fputcsv($output, [$row['unique_id'], $row['full_name'], $row['position_applied'], $row['passport_number'], $row['email'], $row['applicant_source'], $row['created_at']]);
        }
    }
    elseif ($export_type == 'expiring') {
        fputcsv($output, ['ID', 'Full Name', 'Passport #', 'Passport Expiry', 'NBI Expiry', 'Status']);
        $query = "SELECT unique_id, full_name, passport_number, passport_expiry, nbi_expiry, current_status FROM applicants WHERE passport_expiry <= DATE_ADD(NOW(), INTERVAL 3 MONTH) OR nbi_expiry <= DATE_ADD(NOW(), INTERVAL 3 MONTH) ORDER BY passport_expiry ASC";
        $result = $conn->query($query);
        while ($row = $result->fetch_assoc()) {
            fputcsv($output, [$row['unique_id'], $row['full_name'], $row['passport_number'], $row['passport_expiry'], $row['nbi_expiry'], $row['current_status']]);
        }
    } 
    elseif ($export_type == 'pooling') {
        fputcsv($output, ['ID', 'Full Name', 'Position', 'Passport', 'Email', 'Status']);
        $query = "SELECT unique_id, full_name, position_applied, passport_number, email, current_status FROM applicants WHERE current_status = 'Manpower Pooling' ORDER BY created_at DESC";
        $result = $conn->query($query);
        while ($row = $result->fetch_assoc()) {
            fputcsv($output, [$row['unique_id'], $row['full_name'], $row['position_applied'], $row['passport_number'], $row['email'], $row['current_status']]);
        }
    } 
    elseif ($export_type == 'pending') {
        fputcsv($output, ['Applicant ID', 'Full Name', 'Document Type', 'Status', 'Expiry', 'Uploaded']);
        $query = "
            SELECT a.unique_id, a.full_name, ad.doc_type, ad.status, ad.expiry_date, ad.uploaded_at 
            FROM applicant_documents ad
            JOIN applicants a ON ad.applicant_id = a.id
            WHERE ad.status IN ('Pending', 'Submitted')
            ORDER BY ad.uploaded_at DESC
        ";
        $result = $conn->query($query);
        while ($row = $result->fetch_assoc()) {
            fputcsv($output, [$row['unique_id'], $row['full_name'], $row['doc_type'], $row['status'], $row['expiry_date'], $row['uploaded_at']]);
        }
    }
    elseif ($export_type == 'ready') {
        fputcsv($output, ['Applicant ID', 'Full Name', 'Position', 'Passport', 'Email', 'Verified Docs', 'Total Required', 'Status']);
        $query = "
            SELECT 
                a.unique_id, 
                a.full_name, 
                a.position_applied, 
                a.passport_number, 
                a.email,
                a.current_status,
                COUNT(CASE WHEN ad.status = 'Verified' THEN 1 END) as verified_count,
                (SELECT COUNT(DISTINCT doc_type) FROM applicant_documents WHERE applicant_id = a.id) as total_uploaded
            FROM applicants a
            LEFT JOIN applicant_documents ad ON a.id = ad.applicant_id
            GROUP BY a.id
            HAVING verified_count >= ?
            ORDER BY verified_count DESC, a.full_name ASC
        ";
        $stmt = $conn->prepare($query);
        $threshold = 8;
        $stmt->bind_param('i', $threshold);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            fputcsv($output, [
                $row['unique_id'], 
                $row['full_name'], 
                $row['position_applied'], 
                $row['passport_number'], 
                $row['email'],
                $row['verified_count'],
                $row['total_uploaded'] + (8 - $row['verified_count']),
                $row['current_status']
            ]);
        }
    }
    elseif ($export_type == 'deployment') {
        fputcsv($output, ['ID', 'Full Name', 'Position', 'Country', 'Employer', 'Deployment Date', 'Contract Start', 'Contract End', 'Status']);
        $query = "
            SELECT unique_id, full_name, deployment_position, deployment_country, deployment_employer, 
                   deployment_date, contract_start, contract_end, deployment_status
            FROM applicants 
            WHERE current_status = 'Deployed'
            ORDER BY deployment_date DESC
        ";
        $result = $conn->query($query);
        while ($row = $result->fetch_assoc()) {
            fputcsv($output, [
                $row['unique_id'], 
                $row['full_name'], 
                $row['deployment_position'] ?? 'N/A', 
                $row['deployment_country'] ?? 'N/A', 
                $row['deployment_employer'] ?? 'N/A', 
                $row['deployment_date'] ?? 'N/A',
                $row['contract_start'] ?? 'N/A',
                $row['contract_end'] ?? 'N/A',
                $row['deployment_status'] ?? 'Deployed'
            ]);
        }
    }
    
    fclose($output);
    logAudit($_SESSION['user_id'], 'EXPORT', 'reports', 0, "Exported $export_type report");
    exit();
}

// ==========================================
// HANDLE PDF EXPORT - WORKING VERSION
// ==========================================
if (isset($_GET['export_pdf']) && isset($_GET['type'])) {
    // Clear any previous output
    if (ob_get_level()) {
        ob_end_clean();
    }
    
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
    
    require_once '../includes/pdf_functions.php';
    
    $export_type = $_GET['type'];
    $title = '';
    $subtitle = '';
    $headers = [];
    $data = [];
    
    if ($export_type == 'deployed') {
        $title = 'Deployed Workers Report';
        $subtitle = 'List of all deployed workers';
        $headers = ['ID', 'Full Name', 'Position', 'Passport', 'Email', 'Deployment Date'];
        $query = "SELECT unique_id, full_name, position_applied, passport_number, email, created_at FROM applicants WHERE current_status = 'Deployed' ORDER BY created_at DESC";
        $result = $conn->query($query);
        while ($row = $result->fetch_assoc()) {
            $data[] = [
                $row['unique_id'],
                $row['full_name'],
                $row['position_applied'],
                $row['passport_number'],
                $row['email'],
                date('M d, Y', strtotime($row['created_at']))
            ];
        }
        // If no data, add sample data for testing
        if (empty($data)) {
            $data[] = ['N/A', 'No deployed workers found', 'N/A', 'N/A', 'N/A', 'N/A'];
        }
        generateDMWReport($title, $headers, $data, $subtitle);
    }
    elseif ($export_type == 'ready') {
        $title = 'Ready for Deployment Report';
        $subtitle = 'Applicants ready for deployment with verified documents';
        $headers = ['ID', 'Full Name', 'Position', 'Passport', 'Verified Docs', 'Status'];
        $query = $conn->prepare("
            SELECT a.unique_id, a.full_name, a.position_applied, a.passport_number, a.current_status,
                COUNT(CASE WHEN ad.status = 'Verified' THEN 1 END) as verified_count
            FROM applicants a
            LEFT JOIN applicant_documents ad ON a.id = ad.applicant_id
            WHERE a.current_status = 'Ready for Deployment'
            GROUP BY a.id
            ORDER BY a.full_name ASC
        ");
        $query->execute();
        $result = $query->get_result();
        while ($row = $result->fetch_assoc()) {
            $data[] = [
                $row['unique_id'],
                $row['full_name'],
                $row['position_applied'],
                $row['passport_number'],
                $row['verified_count'] . '/21',
                formatStatusBadge($row['current_status'])
            ];
        }
        if (empty($data)) {
            $data[] = ['N/A', 'No ready applicants found', 'N/A', 'N/A', '0/21', 'N/A'];
        }
        generateDMWReport($title, $headers, $data, $subtitle);
    }
    elseif ($export_type == 'expiring') {
        $title = 'Expiring Documents Report';
        $subtitle = 'Documents expiring within 3 months';
        $headers = ['ID', 'Full Name', 'Passport #', 'Passport Expiry', 'NBI Expiry', 'Status'];
        $query = "
            SELECT unique_id, full_name, passport_number, passport_expiry, nbi_expiry, current_status 
            FROM applicants 
            WHERE (passport_expiry <= DATE_ADD(NOW(), INTERVAL 3 MONTH) OR nbi_expiry <= DATE_ADD(NOW(), INTERVAL 3 MONTH))
            ORDER BY passport_expiry ASC
        ";
        $result = $conn->query($query);
        while ($row = $result->fetch_assoc()) {
            $passport = $row['passport_expiry'] ?? 'N/A';
            $nbi = $row['nbi_expiry'] ?? 'N/A';
            if (strtotime($row['passport_expiry']) < strtotime('+1 month')) {
                $passport .= ' ⚠️';
            }
            if (strtotime($row['nbi_expiry']) < strtotime('+1 month')) {
                $nbi .= ' ⚠️';
            }
            $data[] = [
                $row['unique_id'],
                $row['full_name'],
                $row['passport_number'],
                $passport,
                $nbi,
                formatStatusBadge($row['current_status'])
            ];
        }
        if (empty($data)) {
            $data[] = ['N/A', 'No expiring documents found', 'N/A', 'N/A', 'N/A', 'N/A'];
        }
        generateDMWReport($title, $headers, $data, $subtitle);
    }
    elseif ($export_type == 'pooling') {
        $title = 'Manpower Pooling Report';
        $subtitle = 'Applicants in manpower pooling';
        $headers = ['ID', 'Full Name', 'Position', 'Passport', 'Email', 'Status'];
        $query = "SELECT unique_id, full_name, position_applied, passport_number, email, current_status FROM applicants WHERE current_status = 'Manpower Pooling' ORDER BY created_at DESC";
        $result = $conn->query($query);
        while ($row = $result->fetch_assoc()) {
            $data[] = [
                $row['unique_id'],
                $row['full_name'],
                $row['position_applied'],
                $row['passport_number'],
                $row['email'],
                formatStatusBadge($row['current_status'])
            ];
        }
        if (empty($data)) {
            $data[] = ['N/A', 'No applicants in pooling', 'N/A', 'N/A', 'N/A', 'N/A'];
        }
        generateDMWReport($title, $headers, $data, $subtitle);
    }
    elseif ($export_type == 'deployment') {
        $title = 'Deployment Report';
        $subtitle = 'List of all deployed workers with details';
        $headers = ['ID', 'Full Name', 'Position', 'Country', 'Employer', 'Deployment Date', 'Status'];
        $query = "
            SELECT unique_id, full_name, deployment_position, deployment_country, deployment_employer, 
                   deployment_date, deployment_status
            FROM applicants 
            WHERE current_status = 'Deployed'
            ORDER BY deployment_date DESC
        ";
        $result = $conn->query($query);
        while ($row = $result->fetch_assoc()) {
            $data[] = [
                $row['unique_id'],
                $row['full_name'],
                $row['deployment_position'] ?? 'N/A',
                $row['deployment_country'] ?? 'N/A',
                $row['deployment_employer'] ?? 'N/A',
                $row['deployment_date'] ? date('M d, Y', strtotime($row['deployment_date'])) : 'N/A',
                '<span class="badge badge-success">' . ($row['deployment_status'] ?? 'Deployed') . '</span>'
            ];
        }
        if (empty($data)) {
            $data[] = ['N/A', 'No deployed workers found', 'N/A', 'N/A', 'N/A', 'N/A', 'N/A'];
        }
        generateDMWReport($title, $headers, $data, $subtitle);
    }
    exit();
}



// ==========================================
// FETCH COUNTS
// ==========================================
$deployed_count = $conn->query("SELECT COUNT(*) as c FROM applicants WHERE current_status = 'Deployed'")->fetch_assoc()['c'];

$expiring_count_query = "
    SELECT COUNT(*) as c FROM applicants 
    WHERE (
        (passport_expiry IS NOT NULL AND passport_expiry != '0000-00-00' AND passport_expiry <= DATE_ADD(NOW(), INTERVAL 3 MONTH))
        OR 
        (nbi_expiry IS NOT NULL AND nbi_expiry != '0000-00-00' AND nbi_expiry <= DATE_ADD(NOW(), INTERVAL 3 MONTH))
    )
";
$expiring_count_result = $conn->query($expiring_count_query);
$expiring_count = $expiring_count_result->fetch_assoc()['c'] ?? 0;

$pooling_count = $conn->query("SELECT COUNT(*) as c FROM applicants WHERE current_status = 'Manpower Pooling'")->fetch_assoc()['c'];
$pending_count = $conn->query("SELECT COUNT(*) as c FROM applicant_documents WHERE status IN ('Pending', 'Submitted')")->fetch_assoc()['c'];

$ready_query = $conn->prepare("
    SELECT 
        a.id,
        COUNT(CASE WHEN ad.status = 'Verified' THEN 1 END) as verified_count
    FROM applicants a
    LEFT JOIN applicant_documents ad ON a.id = ad.applicant_id
    GROUP BY a.id
    HAVING verified_count >= ?
");
$threshold = 8;
$ready_query->bind_param('i', $threshold);
$ready_query->execute();
$ready_count = $ready_query->get_result()->num_rows;

// ==========================================
// FETCH DEPLOYMENT DATA
// ==========================================
$deployment_query = "
    SELECT 
        a.*,
        u.full_name as deployed_by_name
    FROM applicants a
    LEFT JOIN users u ON a.deployed_by = u.id
    WHERE a.current_status = 'Deployed'
    ORDER BY a.deployment_date DESC
    LIMIT 50
";
$deployment_result = $conn->query($deployment_query);

// ==========================================
// FETCH OTHER DATA
// ==========================================
$deployed_query = "SELECT * FROM applicants WHERE current_status = 'Deployed' ORDER BY created_at DESC LIMIT 50";
$deployed_result = $conn->query($deployed_query);

$expiring_query = "SELECT * FROM applicants WHERE (passport_expiry <= DATE_ADD(NOW(), INTERVAL 3 MONTH) OR nbi_expiry <= DATE_ADD(NOW(), INTERVAL 3 MONTH)) ORDER BY passport_expiry ASC LIMIT 50";
$expiring_result = $conn->query($expiring_query);

$pooling_query = "SELECT * FROM applicants WHERE current_status = 'Manpower Pooling' ORDER BY created_at DESC LIMIT 50";
$pooling_result = $conn->query($pooling_query);

$pending_query = "
    SELECT ad.*, a.unique_id, a.full_name 
    FROM applicant_documents ad
    JOIN applicants a ON ad.applicant_id = a.id
    WHERE ad.status IN ('Pending', 'Submitted')
    ORDER BY ad.uploaded_at DESC
    LIMIT 50
";
$pending_result = $conn->query($pending_query);

$ready_query = $conn->prepare("
    SELECT 
        a.id,
        a.unique_id, 
        a.full_name, 
        a.position_applied, 
        a.passport_number, 
        a.email,
        a.current_status,
        a.created_at,
        COUNT(CASE WHEN ad.status = 'Verified' THEN 1 END) as verified_count,
        COUNT(ad.id) as total_uploaded
    FROM applicants a
    LEFT JOIN applicant_documents ad ON a.id = ad.applicant_id
    GROUP BY a.id
    HAVING verified_count >= ?
    ORDER BY verified_count DESC, a.full_name ASC
    LIMIT 50
");
$ready_query->bind_param('i', $threshold);
$ready_query->execute();
$ready_result = $ready_query->get_result();

// Get deployment stats
$deployment_stats = $conn->query("
    SELECT 
        COUNT(*) as total_deployed,
        COUNT(DISTINCT deployment_country) as total_countries,
        SUM(CASE WHEN deployment_status = 'Deployed' THEN 1 ELSE 0 END) as active_deployments,
        SUM(CASE WHEN deployment_status = 'Completed' THEN 1 ELSE 0 END) as completed
    FROM applicants 
    WHERE current_status = 'Deployed'
");
$deployment_stats_data = $deployment_stats->fetch_assoc();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports - OSMI</title>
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

        /* ==========================================================
           PAGE HEADER
           ========================================================== */
        .page-header {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            gap: 10px;
        }
        .page-header h2 {
            font-weight: 800;
            color: var(--osmi-gray-800);
            margin: 0;
            font-size: 1.4rem;
            letter-spacing: -0.3px;
        }
        .page-header h2 i {
            color: var(--osmi-red);
        }
        .page-header .subtitle {
            color: var(--osmi-gray-500);
            font-size: 0.8rem;
            font-weight: 400;
            margin: 2px 0 0;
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
            gap: 5px;
            padding: 4px 12px;
            border-radius: 30px;
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            font-size: 0.65rem;
            color: var(--osmi-gray-600);
            box-shadow: var(--shadow-sm);
        }
        .header-badge .badge-count {
            font-weight: 800;
            font-size: 0.8rem;
            color: var(--osmi-gray-800);
        }

        /* ==========================================================
           REPORT CARD - LIGHT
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
            padding: 8px 14px;
            border-bottom: 1px solid var(--osmi-gray-200);
            font-weight: 700;
            font-size: 0.75rem;
            color: var(--osmi-gray-700);
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 4px;
            background: var(--osmi-gray-50);
        }
        .card-header-light .tab-btn {
            border: none;
            background: transparent;
            padding: 5px 14px;
            border-radius: 30px;
            font-weight: 600;
            font-size: 0.7rem;
            color: var(--osmi-gray-500);
            transition: all var(--transition);
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        .card-header-light .tab-btn:hover {
            background: var(--osmi-gray-100);
            color: var(--osmi-gray-700);
        }
        .card-header-light .tab-btn.active {
            background: rgba(201, 34, 44, 0.08);
            color: var(--osmi-red);
        }
        .card-header-light .tab-btn .badge {
            margin-left: 2px;
            font-size: 0.5rem;
            padding: 2px 8px;
            font-weight: 700;
        }

        .card-body-light {
            padding: 0;
        }

        .card-body-light .tab-content {
            padding: 14px 18px;
        }
        .card-body-light .tab-pane {
            display: none;
        }
        .card-body-light .tab-pane.active {
            display: block;
            animation: fadeSlideUp 0.3s ease forwards;
        }

        @media (max-width: 768px) {
            .card-header-light { padding: 6px 10px; gap: 2px; }
            .card-header-light .tab-btn { font-size: 0.6rem; padding: 4px 10px; }
            .card-body-light .tab-content { padding: 10px 12px; }
        }
        @media (max-width: 480px) {
            .card-header-light .tab-btn { font-size: 0.5rem; padding: 3px 8px; }
            .card-header-light .tab-btn .badge { display: none; }
        }

        /* ==========================================================
           EXPORT HEADER
           ========================================================== */
        .export-header {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            padding: 6px 0 10px;
            border-bottom: 1px solid var(--osmi-gray-200);
            margin-bottom: 10px;
            gap: 8px;
        }
        .export-header h5 {
            font-size: 0.85rem;
            font-weight: 700;
            margin: 0;
            color: var(--osmi-gray-800);
        }
        .export-header h5 i {
            color: var(--osmi-red);
        }
        .export-header .export-buttons {
            display: flex;
            gap: 4px;
            flex-wrap: wrap;
        }

        /* ==========================================================
           TABLE - LIGHT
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
            letter-spacing: 0.4px;
            padding: 8px 12px;
            border-bottom: 2px solid var(--osmi-gray-200);
            white-space: nowrap;
        }
        .table-light-premium tbody td {
            padding: 8px 12px;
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

        @media (max-width: 768px) {
            .table-light-premium thead th { font-size: 0.5rem; padding: 4px 6px; }
            .table-light-premium tbody td { font-size: 0.7rem; padding: 4px 6px; }
        }
        @media (max-width: 480px) {
            .table-light-premium thead th { font-size: 0.4rem; padding: 3px 4px; }
            .table-light-premium tbody td { font-size: 0.6rem; padding: 3px 4px; }
        }

        /* ==========================================================
           BUTTONS - LIGHT
           ========================================================== */
        .btn {
            border-radius: var(--radius-md);
            font-weight: 600;
            transition: all var(--transition);
            padding: 5px 14px;
            font-size: 0.72rem;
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

        .btn-warning {
            background: #f59e0b;
            border: none;
            color: #1f2937;
        }
        .btn-warning:hover { background: #d97706; color: #fff; }

        .btn-info {
            background: var(--osmi-blue);
            border: none;
            color: #fff;
            box-shadow: 0 4px 12px rgba(10, 43, 94, 0.15);
        }
        .btn-info:hover { background: var(--osmi-blue-light); color: #fff; }

        .btn-dark {
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            color: var(--osmi-gray-600);
        }
        .btn-dark:hover {
            background: var(--osmi-gray-50);
            color: var(--osmi-gray-800);
            border-color: var(--osmi-gray-300);
        }

        .btn-outline-warning {
            border: 1.5px solid #f59e0b;
            color: #f59e0b;
            background: transparent;
        }
        .btn-outline-warning:hover {
            background: #f59e0b;
            color: #fff;
            border-color: #f59e0b;
        }

        .btn-sm {
            padding: 3px 10px;
            font-size: 0.65rem;
            border-radius: var(--radius-md);
        }

        .btn-back {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 14px;
            background: transparent;
            color: var(--osmi-gray-500);
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-md);
            font-weight: 600;
            font-size: 0.8rem;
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
           BADGES - Light
           ========================================================== */
        .badge-status {
            font-weight: 600;
            padding: 3px 12px;
            border-radius: 30px;
            font-size: 0.55rem;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }
        .badge-applied { background: #dbeafe; color: #1e40af; }
        .badge-screening { background: #fef3c7; color: #92400e; }
        .badge-processing { background: #e0e7ff; color: #3730a3; }
        .badge-ready { background: #d1fae5; color: #065f46; }
        .badge-deployed { background: #a7f3d0; color: #064e3b; }
        .badge-failed { background: #fecaca; color: #991b1b; }
        .badge-pooling { background: #e5e7eb; color: #374151; }
        .badge-default { background: #f3f4f6; color: #4b5563; }

        .deployment-badge {
            padding: 2px 10px;
            border-radius: 20px;
            font-size: 0.55rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }
        .deployment-badge.Deployed { background: rgba(5, 150, 105, 0.1); color: #059669; }
        .deployment-badge.Completed { background: rgba(37, 99, 235, 0.1); color: #2563eb; }
        .deployment-badge.Pending { background: rgba(245, 158, 11, 0.1); color: #d97706; }

        .badge-light-dark {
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
           PROGRESS MINI
           ========================================================== */
        .progress-mini {
            height: 6px;
            width: 60px;
            border-radius: 10px;
            background: var(--osmi-gray-200);
            overflow: hidden;
            display: inline-block;
            vertical-align: middle;
        }
        .progress-mini .progress-bar {
            border-radius: 10px;
            transition: width 0.6s ease;
        }

        /* ==========================================================
           STATS MINI
           ========================================================== */
        .stat-mini-box {
            background: var(--osmi-gray-50);
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-md);
            padding: 6px 14px;
            text-align: center;
            min-width: 80px;
        }
        .stat-mini-box .stat-number {
            font-size: 1.1rem;
            font-weight: 800;
            color: var(--osmi-gray-800);
            line-height: 1.2;
        }
        .stat-mini-box .stat-label {
            font-size: 0.5rem;
            color: var(--osmi-gray-500);
            text-transform: uppercase;
            letter-spacing: 0.3px;
            font-weight: 600;
            margin: 0;
        }

        /* ==========================================================
           EMPTY STATE
           ========================================================== */
        .empty-state .empty-icon {
            font-size: 2rem;
            color: var(--osmi-gray-300);
        }
        .empty-state .empty-icon.success {
            color: #059669;
            opacity: 0.5;
        }

        /* ==========================================================
           BACK TO TOP
           ========================================================== */
        .back-to-top {
            position: fixed;
            bottom: 30px;
            right: 30px;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: var(--osmi-red);
            color: #fff;
            border: none;
            font-size: 1.1rem;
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
            from { opacity: 0; transform: translateY(16px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .animate-fade-in { animation: fadeSlideUp 0.5s ease forwards; }
        .animate-fade-in-d1 { animation-delay: 0.08s; opacity: 0; }
        .animate-fade-in-d2 { animation-delay: 0.16s; opacity: 0; }

        /* ==========================================================
           RESPONSIVE
           ========================================================== */
        @media (max-width: 992px) {
            .page-header { flex-direction: column; align-items: stretch; }
            .page-header h2 { font-size: 1.2rem; }
            .card-body-light .tab-content { padding: 10px 12px; }
        }

        @media (max-width: 768px) {
            .main-content { padding: 12px; }
            .page-header .subtitle { font-size: 0.75rem; }
            .export-header { flex-direction: column; align-items: stretch; }
            .export-header .export-buttons { justify-content: flex-start; }
            .stat-mini-box { padding: 4px 10px; min-width: 60px; }
            .stat-mini-box .stat-number { font-size: 0.9rem; }
        }

        @media (max-width: 480px) {
            .main-content { padding: 8px; }
            .page-header h2 { font-size: 1rem; }
            .stat-mini-box { padding: 3px 8px; min-width: 50px; }
            .stat-mini-box .stat-number { font-size: 0.8rem; }
            .stat-mini-box .stat-label { font-size: 0.4rem; }
            .badge-status { font-size: 0.45rem; padding: 2px 8px; }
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
            <h5 class="mb-0 fw-bold text-osmi-gray-800" style="font-size:1rem;">Reports</h5>
            <div></div>
        </div>

        <!-- ========================================== -->
        <!-- PAGE HEADER -->
        <!-- ========================================== -->
        <div class="page-header animate-fade-in">
            <div>
                <h2><i class="bi bi-file-earmark-bar-graph me-2"></i>Reports Module</h2>
                <p class="subtitle">Generate and export reports for DMW compliance and management review.</p>
            </div>
            <div class="header-actions">
                <span class="header-badge">
                    <i class="bi bi-patch-check-fill" style="color: var(--osmi-red);"></i>
                    <span style="font-size:0.6rem; color: var(--osmi-gray-500);">DMW Compliance Ready</span>
                </span>
                <a href="deployment.php" class="btn btn-success btn-sm">
                    <i class="bi bi-rocket-takeoff"></i> Manage Deployments
                </a>
                <a href="index.php" class="btn-back d-none d-sm-inline-flex">
                    <i class="bi bi-arrow-left"></i> Back
                </a>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- REPORT CARD -->
        <!-- ========================================== -->
        <div class="card-light animate-fade-in animate-fade-in-d1">
            <!-- Tabs as pills -->
            <div class="card-header-light">
                <button class="tab-btn active" data-tab="deployed">
                    <i class="bi bi-send-check"></i> Deployed
                    <span class="badge" style="background: rgba(5, 150, 105, 0.1); color: #059669;"><?= $deployed_count ?></span>
                </button>
                <button class="tab-btn" data-tab="ready">
                    <i class="bi bi-rocket-takeoff"></i> Ready
                    <span class="badge" style="background: rgba(10, 43, 94, 0.08); color: var(--osmi-blue);"><?= $ready_count ?></span>
                </button>
                <button class="tab-btn" data-tab="expiring">
                    <i class="bi bi-clock-history"></i> Expiring
                    <span class="badge" style="background: rgba(245, 158, 11, 0.1); color: #d97706;"><?= $expiring_count ?></span>
                </button>
                <button class="tab-btn" data-tab="pooling">
                    <i class="bi bi-people"></i> Pooling
                    <span class="badge" style="background: var(--osmi-gray-100); color: var(--osmi-gray-500);"><?= $pooling_count ?></span>
                </button>
                <button class="tab-btn" data-tab="pending">
                    <i class="bi bi-clock"></i> Pending
                    <span class="badge" style="background: rgba(245, 158, 11, 0.1); color: #d97706;"><?= $pending_count ?></span>
                </button>
                <button class="tab-btn" data-tab="deployment">
                    <i class="bi bi-rocket-takeoff"></i> Deployment
                    <span class="badge" style="background: rgba(5, 150, 105, 0.1); color: #059669;"><?= $deployment_stats_data['total_deployed'] ?? 0 ?></span>
                </button>
            </div>

            <!-- Card body with tab panes -->
            <div class="card-body-light">
                <div class="tab-content">

                    <!-- ======== DEPLOYED ======== -->
                    <div class="tab-pane active" id="tab-deployed">
                        <div class="export-header">
                            <h5>
                                <i class="bi bi-send-check text-success me-2" style="color: #059669 !important;"></i>
                                Deployed Workers
                                <span class="badge" style="background: rgba(5, 150, 105, 0.1); color: #059669; margin-left:4px;"><?= $deployed_count ?> Total</span>
                            </h5>
                            <div class="export-buttons">
                                <a href="?export=csv&type=deployed" class="btn btn-success btn-sm">
                                    <i class="bi bi-download"></i> CSV
                                </a>
                                <a href="?export_pdf=1&type=deployed" class="btn btn-danger btn-sm">
                                    <i class="bi bi-file-pdf"></i> PDF
                                </a>
                            </div>
                        </div>
                        <div class="table-responsive">
                            <table class="table-light-premium">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Full Name</th>
                                        <th>Position</th>
                                        <th>Passport</th>
                                        <th>Email</th>
                                        <th>Deployed Date</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if ($deployed_result->num_rows > 0): ?>
                                        <?php while($row = $deployed_result->fetch_assoc()): ?>
                                            <tr>
                                                <td><span class="fw-bold" style="font-size:0.75rem; color: var(--osmi-gray-800);"><?= $row['unique_id'] ?></span></td>
                                                <td style="color: var(--osmi-gray-800);"><?= htmlspecialchars($row['full_name']) ?></td>
                                                <td><?= htmlspecialchars($row['position_applied']) ?></td>
                                                <td><span class="badge-light-dark"><?= htmlspecialchars($row['passport_number']) ?></span></td>
                                                <td><?= htmlspecialchars($row['email']) ?></td>
                                                <td><?= date('M d, Y', strtotime($row['created_at'])) ?></td>
                                            </tr>
                                        <?php endwhile; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="6" class="text-center text-muted empty-state py-3" style="color: var(--osmi-gray-500) !important;">
                                                <i class="bi bi-inbox empty-icon d-block mb-1"></i>
                                                No deployed workers yet.
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- ======== READY ======== -->
                    <div class="tab-pane" id="tab-ready">
                        <div class="export-header">
                            <h5>
                                <i class="bi bi-rocket-takeoff text-info me-2" style="color: var(--osmi-blue) !important;"></i>
                                Ready for Deployment
                                <span class="badge" style="background: rgba(10, 43, 94, 0.08); color: var(--osmi-blue); margin-left:4px;"><?= $ready_count ?> Ready</span>
                            </h5>
                            <div class="export-buttons">
                                <a href="?export=csv&type=ready" class="btn btn-info btn-sm">
                                    <i class="bi bi-download"></i> CSV
                                </a>
                                <a href="?export_pdf=1&type=ready" class="btn btn-danger btn-sm">
                                    <i class="bi bi-file-pdf"></i> PDF
                                </a>
                            </div>
                        </div>
                        <div class="table-responsive">
                            <table class="table-light-premium">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Full Name</th>
                                        <th>Position</th>
                                        <th>Passport</th>
                                        <th>Verified</th>
                                        <th>Progress</th>
                                        <th>Status</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if ($ready_result->num_rows > 0): ?>
                                        <?php while($row = $ready_result->fetch_assoc()): 
                                            $verified = $row['verified_count'];
                                            $total = $row['total_uploaded'] + (8 - $verified);
                                            $pct = round(($verified / max($total, 8)) * 100);
                                            if ($pct > 100) $pct = 100;
                                        ?>
                                            <tr>
                                                <td><span class="fw-bold" style="font-size:0.75rem; color: var(--osmi-gray-800);"><?= $row['unique_id'] ?></span></td>
                                                <td style="color: var(--osmi-gray-800);"><?= htmlspecialchars($row['full_name']) ?></td>
                                                <td><?= htmlspecialchars($row['position_applied']) ?></td>
                                                <td><span class="badge-light-dark"><?= htmlspecialchars($row['passport_number']) ?></span></td>
                                                <td><span class="fw-bold" style="color: #059669;"><?= $verified ?></span> / <?= max($total, 8) ?></td>
                                                <td>
                                                    <div class="progress-mini"><div class="progress-bar bg-success" style="width: <?= $pct ?>%;"></div></div>
                                                    <span class="fw-bold" style="font-size:0.65rem; color: #059669; margin-left:4px;"><?= $pct ?>%</span>
                                                </td>
                                                <td><?= getStatusBadge($row['current_status']) ?></td>
                                                <td><a href="applicant_view.php?id=<?= $row['id'] ?>" class="btn btn-primary btn-sm" style="background: var(--osmi-red); border: none; color: #fff; padding:3px 8px; font-size:0.6rem;"><i class="bi bi-eye"></i></a></td>
                                            </tr>
                                        <?php endwhile; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="8" class="text-center text-muted empty-state py-3" style="color: var(--osmi-gray-500) !important;">
                                                <i class="bi bi-inbox empty-icon d-block mb-1"></i>
                                                No applicants fully verified.
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- ======== EXPIRING ======== -->
                    <div class="tab-pane" id="tab-expiring">
                        <div class="export-header">
                            <h5>
                                <i class="bi bi-clock-history text-warning me-2" style="color: #d97706 !important;"></i>
                                Expiring Documents
                                <span class="badge" style="background: rgba(245, 158, 11, 0.1); color: #d97706; margin-left:4px;"><?= $expiring_count ?> Expiring</span>
                            </h5>
                            <div class="export-buttons">
                                <a href="?export=csv&type=expiring" class="btn btn-warning btn-sm">
                                    <i class="bi bi-download"></i> CSV
                                </a>
                                <a href="?export_pdf=1&type=expiring" class="btn btn-danger btn-sm">
                                    <i class="bi bi-file-pdf"></i> PDF
                                </a>
                            </div>
                        </div>
                        <div class="table-responsive">
                            <table class="table-light-premium">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Full Name</th>
                                        <th>Passport #</th>
                                        <th>Passport Expiry</th>
                                        <th>NBI Expiry</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if ($expiring_result->num_rows > 0): ?>
                                        <?php while($row = $expiring_result->fetch_assoc()): ?>
                                            <tr>
                                                <td><span class="fw-bold" style="font-size:0.75rem; color: var(--osmi-gray-800);"><?= $row['unique_id'] ?></span></td>
                                                <td style="color: var(--osmi-gray-800);"><?= htmlspecialchars($row['full_name']) ?></td>
                                                <td><span class="badge-light-dark"><?= htmlspecialchars($row['passport_number']) ?></span></td>
                                                <td>
                                                    <?= $row['passport_expiry'] ? date('M d, Y', strtotime($row['passport_expiry'])) : 'N/A' ?>
                                                    <?php if (!empty($row['passport_expiry']) && strtotime($row['passport_expiry']) < strtotime('+1 month')): ?>
                                                        <span class="badge" style="background: rgba(220, 38, 38, 0.1); color: #dc2626; margin-left:4px;">URGENT</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?= $row['nbi_expiry'] ? date('M d, Y', strtotime($row['nbi_expiry'])) : 'N/A' ?>
                                                    <?php if (!empty($row['nbi_expiry']) && strtotime($row['nbi_expiry']) < strtotime('+1 month')): ?>
                                                        <span class="badge" style="background: rgba(220, 38, 38, 0.1); color: #dc2626; margin-left:4px;">URGENT</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?= getStatusBadge($row['current_status']) ?></td>
                                            </tr>
                                        <?php endwhile; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="6" class="text-center empty-state py-3" style="color: #059669 !important;">
                                                <i class="bi bi-check-circle-fill empty-icon success d-block mb-1"></i>
                                                <span style="color: var(--osmi-gray-600);">No expiring documents found.</span>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- ======== POOLING ======== -->
                    <div class="tab-pane" id="tab-pooling">
                        <div class="export-header">
                            <h5>
                                <i class="bi bi-people text-dark me-2" style="color: var(--osmi-gray-500) !important;"></i>
                                Manpower Pooling
                                <span class="badge" style="background: var(--osmi-gray-100); color: var(--osmi-gray-500); margin-left:4px;"><?= $pooling_count ?> Applicants</span>
                            </h5>
                            <div class="export-buttons">
                                <a href="?export=csv&type=pooling" class="btn btn-dark btn-sm">
                                    <i class="bi bi-download"></i> CSV
                                </a>
                                <a href="?export_pdf=1&type=pooling" class="btn btn-danger btn-sm">
                                    <i class="bi bi-file-pdf"></i> PDF
                                </a>
                            </div>
                        </div>
                        <div class="table-responsive">
                            <table class="table-light-premium">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Full Name</th>
                                        <th>Position</th>
                                        <th>Passport</th>
                                        <th>Email</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if ($pooling_result->num_rows > 0): ?>
                                        <?php while($row = $pooling_result->fetch_assoc()): ?>
                                            <tr>
                                                <td><span class="fw-bold" style="font-size:0.75rem; color: var(--osmi-gray-800);"><?= $row['unique_id'] ?></span></td>
                                                <td style="color: var(--osmi-gray-800);"><?= htmlspecialchars($row['full_name']) ?></td>
                                                <td><?= htmlspecialchars($row['position_applied']) ?></td>
                                                <td><span class="badge-light-dark"><?= htmlspecialchars($row['passport_number']) ?></span></td>
                                                <td><?= htmlspecialchars($row['email']) ?></td>
                                                <td><?= getStatusBadge($row['current_status']) ?></td>
                                            </tr>
                                        <?php endwhile; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="6" class="text-center text-muted empty-state py-3" style="color: var(--osmi-gray-500) !important;">
                                                <i class="bi bi-inbox empty-icon d-block mb-1"></i>
                                                No applicants in pooling.
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- ======== PENDING ======== -->
                    <div class="tab-pane" id="tab-pending">
                        <div class="export-header">
                            <h5>
                                <i class="bi bi-clock text-warning me-2" style="color: #d97706 !important;"></i>
                                Pending Documents
                                <span class="badge" style="background: rgba(245, 158, 11, 0.1); color: #d97706; margin-left:4px;"><?= $pending_count ?> Pending</span>
                            </h5>
                            <div class="export-buttons">
                                <a href="?export=csv&type=pending" class="btn btn-outline-warning btn-sm">
                                    <i class="bi bi-download"></i> CSV
                                </a>
                                <a href="?export_pdf=1&type=pending" class="btn btn-danger btn-sm">
                                    <i class="bi bi-file-pdf"></i> PDF
                                </a>
                            </div>
                        </div>
                        <div class="table-responsive">
                            <table class="table-light-premium">
                                <thead>
                                    <tr>
                                        <th>Applicant ID</th>
                                        <th>Full Name</th>
                                        <th>Document Type</th>
                                        <th>Status</th>
                                        <th>Expiry</th>
                                        <th>Uploaded</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if ($pending_result->num_rows > 0): ?>
                                        <?php while($row = $pending_result->fetch_assoc()): ?>
                                            <tr>
                                                <td><span class="fw-bold" style="font-size:0.75rem; color: var(--osmi-gray-800);"><?= $row['unique_id'] ?></span></td>
                                                <td style="color: var(--osmi-gray-800);"><?= htmlspecialchars($row['full_name']) ?></td>
                                                <td><span class="badge-light-dark"><?= htmlspecialchars($row['doc_type']) ?></span></td>
                                                <td><span class="badge" style="background: <?= ($row['status'] == 'Submitted') ? 'rgba(10, 43, 94, 0.08)' : 'rgba(245, 158, 11, 0.1)'; ?>; color: <?= ($row['status'] == 'Submitted') ? 'var(--osmi-blue)' : '#d97706'; ?>;"><?= $row['status'] ?></span></td>
                                                <td><?= $row['expiry_date'] ? date('M d, Y', strtotime($row['expiry_date'])) : 'N/A' ?></td>
                                                <td><small class="text-muted" style="color: var(--osmi-gray-500) !important;"><?= date('M d, Y', strtotime($row['uploaded_at'])) ?></small></td>
                                            </tr>
                                        <?php endwhile; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="6" class="text-center empty-state py-3" style="color: #059669 !important;">
                                                <i class="bi bi-check-circle-fill empty-icon success d-block mb-1"></i>
                                                <span style="color: var(--osmi-gray-600);">No pending documents.</span>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- ======== DEPLOYMENT ======== -->
                    <div class="tab-pane" id="tab-deployment">
                        <div class="export-header">
                            <h5>
                                <i class="bi bi-rocket-takeoff text-success me-2" style="color: #059669 !important;"></i>
                                Deployment Report
                            </h5>
                            <div class="export-buttons">
                                <a href="?export=csv&type=deployment" class="btn btn-success btn-sm">
                                    <i class="bi bi-download"></i> CSV
                                </a>
                                <a href="?export_pdf=1&type=deployment" class="btn btn-danger btn-sm">
                                    <i class="bi bi-file-pdf"></i> PDF
                                </a>
                            </div>
                        </div>
                        <?php if ($deployment_stats_data['total_deployed'] > 0): ?>
                            <div class="d-flex flex-wrap gap-2 mb-3">
                                <div class="stat-mini-box">
                                    <div class="stat-number" style="color: #059669;"><?= $deployment_stats_data['total_deployed'] ?></div>
                                    <div class="stat-label">Total Deployed</div>
                                </div>
                                <div class="stat-mini-box">
                                    <div class="stat-number" style="color: var(--osmi-blue);"><?= $deployment_stats_data['total_countries'] ?? 0 ?></div>
                                    <div class="stat-label">Countries</div>
                                </div>
                                <div class="stat-mini-box">
                                    <div class="stat-number" style="color: #059669;"><?= $deployment_stats_data['active_deployments'] ?? 0 ?></div>
                                    <div class="stat-label">Active</div>
                                </div>
                            </div>
                        <?php endif; ?>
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
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if ($deployment_result->num_rows > 0): ?>
                                        <?php while($row = $deployment_result->fetch_assoc()): ?>
                                            <tr>
                                                <td><span class="fw-bold" style="font-size:0.75rem; color: var(--osmi-gray-800);"><?= $row['unique_id'] ?></span></td>
                                                <td style="color: var(--osmi-gray-800);"><?= htmlspecialchars($row['full_name']) ?></td>
                                                <td><?= htmlspecialchars($row['deployment_position'] ?: $row['position_applied']) ?></td>
                                                <td>
                                                    <span class="badge" style="background: rgba(10, 43, 94, 0.08); color: var(--osmi-blue);">
                                                        <i class="bi bi-globe2 me-1"></i> <?= htmlspecialchars($row['deployment_country'] ?? 'N/A') ?>
                                                    </span>
                                                </td>
                                                <td><?= htmlspecialchars($row['deployment_employer'] ?? 'N/A') ?></td>
                                                <td><?= $row['deployment_date'] ? date('M d, Y', strtotime($row['deployment_date'])) : 'N/A' ?></td>
                                                <td>
                                                    <span class="deployment-badge <?= $row['deployment_status'] ?? 'Deployed' ?>">
                                                        <?= $row['deployment_status'] ?? 'Deployed' ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="7" class="text-center text-muted empty-state py-3" style="color: var(--osmi-gray-500) !important;">
                                                <i class="bi bi-inbox empty-icon d-block mb-1"></i>
                                                No deployed workers yet.
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                </div><!-- /tab-content -->
            </div><!-- /card-body-light -->
        </div><!-- /card-light -->

        <!-- ========================================== -->
        <!-- FOOTER -->
        <!-- ========================================== -->
        <div class="text-center text-muted small mt-4 pt-3 border-top" style="color: var(--osmi-gray-500) !important; border-color: var(--osmi-gray-200) !important;">
            <i class="bi bi-clock me-1"></i> Report generated: <?= date('Y-m-d H:i:s') ?>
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
        // TAB SWITCHING
        // ==========================================
        document.querySelectorAll('.tab-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                // Update tab buttons
                document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
                this.classList.add('active');
                
                // Update tab panes
                document.querySelectorAll('.tab-pane').forEach(p => p.classList.remove('active'));
                const targetPane = document.getElementById('tab-' + this.dataset.tab);
                if (targetPane) {
                    targetPane.classList.add('active');
                }
            });
        });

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
        // KEYBOARD SHORTCUTS
        // ==========================================
        document.addEventListener('keydown', function(e) {
            // Number keys 1-6 to switch tabs
            const tabMap = {
                '1': 'deployed',
                '2': 'ready',
                '3': 'expiring',
                '4': 'pooling',
                '5': 'pending',
                '6': 'deployment'
            };
            if (e.key >= '1' && e.key <= '6' && !e.ctrlKey && !e.altKey) {
                const tab = tabMap[e.key];
                if (tab) {
                    const btn = document.querySelector(`.tab-btn[data-tab="${tab}"]`);
                    if (btn) btn.click();
                }
            }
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