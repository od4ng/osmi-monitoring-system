<?php
// ==========================================
// INCLUDES
// ==========================================
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';
require_once '../includes/notification_functions.php';

$conn = getConnection();

// Only Admin can access settings
if (!isAdmin()) {
    header('Location: index.php');
    exit();
}

$success = '';
$error = '';

// ==========================================
// HANDLE FORM SUBMISSION
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    $settings = [
        'company_name' => trim($_POST['company_name'] ?? ''),
        'company_address' => trim($_POST['company_address'] ?? ''),
        'company_contact' => trim($_POST['company_contact'] ?? ''),
        'company_dmw_license' => trim($_POST['company_dmw_license'] ?? ''),
        'company_email' => trim($_POST['company_email'] ?? ''),
        'company_website' => trim($_POST['company_website'] ?? ''),
        'max_upload_size' => $_POST['max_upload_size'] ?? '5242880',
        'allowed_file_types' => $_POST['allowed_file_types'] ?? 'pdf,jpg,jpeg,png,doc,docx',
        'maintenance_mode' => isset($_POST['maintenance_mode']) && $_POST['maintenance_mode'] == 'on' ? '1' : '0',
        'applicant_auto_responder' => isset($_POST['applicant_auto_responder']) && $_POST['applicant_auto_responder'] == 'on' ? '1' : '0',
        'notify_on_status_change' => isset($_POST['notify_on_status_change']) && $_POST['notify_on_status_change'] == 'on' ? '1' : '0'
    ];
    
    $all_success = true;
    foreach ($settings as $key => $value) {
        $check = $conn->prepare("SELECT setting_key FROM settings WHERE setting_key = ?");
        $check->bind_param('s', $key);
        $check->execute();
        $exists = $check->get_result()->num_rows > 0;
        
        if ($exists) {
            $update = $conn->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = ?");
            $update->bind_param('ss', $value, $key);
            if (!$update->execute()) {
                $all_success = false;
                $error = "Error updating setting: $key - " . $conn->error;
                break;
            }
        } else {
            $insert = $conn->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)");
            $insert->bind_param('ss', $key, $value);
            if (!$insert->execute()) {
                $all_success = false;
                $error = "Error inserting setting: $key - " . $conn->error;
                break;
            }
        }
    }
    
    if ($all_success) {
        logAudit($_SESSION['user_id'], 'UPDATE', 'settings', 0, "Updated system settings");
        $success = "✅ Settings updated successfully!";
        
        $settings_query = $conn->prepare("SELECT * FROM settings");
        $settings_query->execute();
        $settings_result = $settings_query->get_result();
        $settings_data = [];
        while ($row = $settings_result->fetch_assoc()) {
            $settings_data[$row['setting_key']] = $row['setting_value'];
        }
    } else {
        if (empty($error)) {
            $error = "Error updating settings. Please try again.";
        }
    }
}

// ==========================================
// FETCH ALL SETTINGS
// ==========================================
$settings_query = $conn->prepare("SELECT * FROM settings");
$settings_query->execute();
$settings_result = $settings_query->get_result();
$settings_data = [];
while ($row = $settings_result->fetch_assoc()) {
    $settings_data[$row['setting_key']] = $row['setting_value'];
}

// ==========================================
// GET SYSTEM STATS
// ==========================================
$total_applicants = $conn->query("SELECT COUNT(*) as c FROM applicants")->fetch_assoc()['c'];
$total_users = $conn->query("SELECT COUNT(*) as c FROM users")->fetch_assoc()['c'];
$total_documents = $conn->query("SELECT COUNT(*) as c FROM applicant_documents")->fetch_assoc()['c'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Settings - OSMI</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        /* ==========================================================
           DESIGN SYSTEM - POLISHED LIGHT THEME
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
            --shadow-sm: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -2px rgba(0, 0, 0, 0.1);
            --radius-sm: 0.375rem;
            --radius-md: 0.5rem;
            --transition: 0.2s ease;
        }

        * { font-family: 'Inter', sans-serif; box-sizing: border-box; }

        body {
            background: var(--osmi-gray-100);
            margin: 0;
            padding: 0;
            min-height: 100vh;
            color: var(--osmi-gray-800);
        }

        .main-content {
            margin-left: 260px;
            padding: 20px 28px 32px;
            min-height: calc(100vh - 64px);
            transition: margin-left 0.35s cubic-bezier(0.16, 1, 0.3, 1);
        }
        @media (max-width: 992px) { .main-content { margin-left: 0; padding: 16px; } }
        @media (max-width: 576px) { .main-content { padding: 12px; } }

        .hamburger-toggle {
            display: none;
            background: transparent;
            border: none;
            color: var(--osmi-gray-500);
            padding: 6px 8px;
            border-radius: var(--radius-sm);
            cursor: pointer;
            font-size: 1.3rem;
        }
        .hamburger-toggle:hover { background: var(--osmi-gray-100); color: var(--osmi-gray-700); }
        @media (max-width: 992px) { .hamburger-toggle { display: block !important; } }

        /* ===== PAGE HEADER ===== */
        .page-header {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 16px;
            gap: 10px;
        }
        .page-header h2 {
            font-weight: 800;
            color: var(--osmi-gray-800);
            margin: 0;
            font-size: 1.4rem;
            letter-spacing: -0.3px;
        }
        .page-header h2 i { color: var(--osmi-red); }
        .page-header .subtitle {
            color: var(--osmi-gray-500);
            font-size: 0.8rem;
            font-weight: 400;
            margin: 2px 0 0;
        }
        .page-header .header-actions { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
        .header-badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 4px 12px;
            border-radius: 30px;
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            font-size: 0.65rem;
            color: var(--osmi-gray-600);
            box-shadow: var(--shadow-sm);
        }

        /* ===== CARDS ===== */
        .card-light {
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-md);
            overflow: hidden;
            box-shadow: var(--shadow-sm);
            transition: border-color 0.2s, box-shadow 0.2s;
        }
        .card-light:hover {
            border-color: var(--osmi-gray-300);
            box-shadow: var(--shadow-md);
        }

        .card-header-light {
            padding: 10px 16px;
            border-bottom: 1px solid var(--osmi-gray-200);
            font-weight: 700;
            font-size: 0.85rem;
            color: var(--osmi-gray-700);
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: var(--osmi-gray-50);
        }
        .card-header-light .header-icon { color: var(--osmi-red); margin-right: 6px; }
        .card-header-light .badge-light {
            background: var(--osmi-gray-100);
            color: var(--osmi-gray-500);
            padding: 2px 10px;
            border-radius: 30px;
            font-size: 0.6rem;
            font-weight: 600;
        }

        .card-body-light { padding: 16px 18px; }

        /* ===== SIDEBAR CARDS ===== */
        .card-light.sidebar-card .card-body-light {
            padding: 12px 14px;
        }
        .card-light.sidebar-card .card-header-light {
            padding: 8px 14px;
            font-size: 0.8rem;
        }
        .card-light.sidebar-card p {
            font-size: 0.7rem;
            color: var(--osmi-gray-500);
            margin-bottom: 8px;
        }
        .card-light.sidebar-card .btn {
            font-size: 0.7rem;
            padding: 5px 12px;
        }
        .card-light.sidebar-card .btn-sm {
            font-size: 0.65rem;
            padding: 4px 10px;
        }

        /* ===== STAT CARDS ===== */
        .stat-card-mini {
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-sm);
            padding: 12px 10px;
            text-align: center;
            height: 100%;
            box-shadow: var(--shadow-sm);
            transition: border-color 0.2s, box-shadow 0.2s;
        }
        .stat-card-mini:hover { border-color: var(--osmi-gray-300); box-shadow: var(--shadow-md); }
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
        .stat-card-mini .stat-icon { font-size: 0.85rem; display: block; margin-bottom: 2px; }
        .stat-card-mini .stat-icon.blue { color: var(--osmi-blue); }
        .stat-card-mini .stat-icon.yellow { color: #d97706; }
        .stat-card-mini .stat-icon.red { color: var(--osmi-red); }

        /* ===== FORM ===== */
        .form-label {
            font-weight: 600;
            font-size: 0.75rem;
            color: var(--osmi-gray-700);
            margin-bottom: 2px;
            display: flex;
            align-items: center;
            gap: 4px;
        }
        .form-label i { color: var(--osmi-red); font-size: 0.7rem; }
        .form-label .required { color: var(--osmi-red); }

        .form-control, .form-select {
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-sm);
            padding: 8px 12px;
            font-size: 0.85rem;
            color: var(--osmi-gray-800);
            transition: all 0.2s;
            height: auto;
            line-height: 1.5;
        }
        .form-control:focus, .form-select:focus {
            border-color: var(--osmi-blue);
            box-shadow: 0 0 0 3px rgba(10,43,94,0.08);
            color: var(--osmi-gray-800);
        }
        .form-control::placeholder { color: var(--osmi-gray-400); }
        .form-select option { background: #ffffff; color: var(--osmi-gray-800); }
        .form-hint {
            font-size: 0.6rem;
            color: var(--osmi-gray-500);
            margin-top: 1px;
        }
        textarea.form-control { min-height: 36px; resize: vertical; }

        /* ===== SECTION DIVIDER ===== */
        .section-divider {
            border: none;
            border-top: 1px solid var(--osmi-gray-200);
            margin: 12px 0 10px;
        }

        /* ===== SWITCH ===== */
        .switch-container {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 4px 0;
        }
        .switch {
            position: relative;
            display: inline-block;
            width: 32px;
            height: 18px;
            flex-shrink: 0;
        }
        .switch input { opacity: 0; width: 0; height: 0; }
        .switch .slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: var(--osmi-gray-300);
            transition: 0.2s;
            border-radius: 30px;
        }
        .switch .slider::before {
            content: '';
            position: absolute;
            height: 12px;
            width: 12px;
            left: 3px;
            bottom: 3px;
            background: #fff;
            transition: 0.2s;
            border-radius: 50%;
            box-shadow: 0 1px 3px rgba(0,0,0,0.15);
        }
        .switch input:checked + .slider { background: var(--osmi-red); }
        .switch input:checked + .slider::before { transform: translateX(14px); }

        .switch-label {
            font-weight: 600;
            color: var(--osmi-gray-800);
            font-size: 0.8rem;
        }
        .switch-description {
            font-size: 0.65rem;
            color: var(--osmi-gray-500);
        }

        /* ===== BUTTONS ===== */
        .btn {
            border-radius: var(--radius-sm);
            font-weight: 600;
            transition: all 0.2s;
            padding: 8px 18px;
            font-size: 0.8rem;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn:hover { transform: translateY(-1px); box-shadow: 0 4px 12px rgba(0,0,0,0.06); }
        .btn:active { transform: translateY(0); }

        .btn-success {
            background: #059669;
            border: none;
            color: #fff;
            box-shadow: 0 2px 8px rgba(5,150,105,0.15);
        }
        .btn-success:hover { background: #047857; color: #fff; }

        .btn-primary {
            background: var(--osmi-blue);
            border: none;
            color: #fff;
            box-shadow: 0 2px 8px rgba(10,43,94,0.15);
        }
        .btn-primary:hover { background: var(--osmi-blue-light); color: #fff; }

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

        .btn-sm { padding: 4px 10px; font-size: 0.7rem; border-radius: var(--radius-sm); }

        .btn-back {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 14px;
            background: transparent;
            color: var(--osmi-gray-500);
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-sm);
            font-weight: 600;
            font-size: 0.7rem;
            text-decoration: none;
            transition: all 0.2s;
            cursor: pointer;
        }
        .btn-back:hover {
            background: var(--osmi-gray-50);
            border-color: var(--osmi-gray-300);
            color: var(--osmi-gray-700);
            transform: translateX(-2px);
            text-decoration: none;
        }

        /* ===== ALERTS ===== */
        .alert-light {
            border-radius: var(--radius-sm);
            border: 1px solid var(--osmi-gray-200);
            padding: 10px 16px;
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
        .alert-light .alert-icon { font-size: 1rem; }

        /* ===== BACK TO TOP ===== */
        .back-to-top {
            position: fixed;
            bottom: 20px;
            right: 20px;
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
            box-shadow: 0 2px 12px rgba(201,34,44,0.25);
            transition: all 0.2s;
            z-index: 999;
        }
        .back-to-top:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 20px rgba(201,34,44,0.35);
            background: var(--osmi-red-dark);
        }

        /* ===== ANIMATIONS ===== */
        @keyframes fadeSlideUp {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .animate-fade-in { animation: fadeSlideUp 0.3s ease forwards; }
        .animate-fade-in-d1 { animation-delay: 0.05s; opacity: 0; }
        .animate-fade-in-d2 { animation-delay: 0.10s; opacity: 0; }

        /* ===== RESPONSIVE ===== */
        @media (max-width: 992px) {
            .page-header { flex-direction: column; align-items: stretch; }
            .page-header h2 { font-size: 1.2rem; }
            .card-body-light { padding: 12px 14px; }
            .card-light.sidebar-card .card-body-light { padding: 10px 12px; }
        }
        @media (max-width: 768px) {
            .main-content { padding: 12px; }
            .stat-card-mini .stat-number { font-size: 1.2rem; }
            .stat-card-mini { padding: 8px 6px; }
        }
        @media (max-width: 480px) {
            .main-content { padding: 8px; }
            .page-header h2 { font-size: 1rem; }
            .form-control, .form-select { font-size: 0.75rem; padding: 6px 10px; }
            .btn { font-size: 0.7rem; padding: 6px 12px; }
            .switch-label { font-size: 0.7rem; }
            .switch-description { font-size: 0.55rem; }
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
            <h5 class="mb-0 fw-bold text-osmi-gray-800" style="font-size:0.9rem;">System Settings</h5>
            <div></div>
        </div>

        <!-- Page Header -->
        <div class="page-header animate-fade-in">
            <div>
                <h2><i class="bi bi-gear-fill me-2"></i>System Settings</h2>
                <p class="subtitle">Manage company information, upload preferences, and system behaviour.</p>
            </div>
            <div class="header-actions">
                <span class="header-badge">
                    <i class="bi bi-shield-lock" style="color: var(--osmi-red);"></i>
                    Admin Only
                </span>
                <a href="index.php" class="btn-back d-none d-sm-inline-flex">
                    <i class="bi bi-arrow-left"></i> Back
                </a>
            </div>
        </div>

        <!-- Alerts -->
        <?php if ($success): ?>
            <div class="alert-light alert-success alert-dismissible fade show shadow-sm animate-fade-in" role="alert">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-check-circle-fill alert-icon"></i>
                    <span><?= $success ?></span>
                    <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
                </div>
            </div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert-light alert-danger alert-dismissible fade show shadow-sm animate-fade-in" role="alert">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-exclamation-triangle-fill alert-icon"></i>
                    <span><?= $error ?></span>
                    <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
                </div>
            </div>
        <?php endif; ?>

        <!-- Stats Cards -->
        <div class="row g-2 mb-4 animate-fade-in animate-fade-in-d1">
            <div class="col-4 col-md-4">
                <div class="stat-card-mini">
                    <span class="stat-icon blue"><i class="bi bi-people-fill"></i></span>
                    <div class="stat-number"><?= number_format($total_applicants) ?></div>
                    <div class="stat-label">Applicants</div>
                </div>
            </div>
            <div class="col-4 col-md-4">
                <div class="stat-card-mini">
                    <span class="stat-icon yellow"><i class="bi bi-person-badge"></i></span>
                    <div class="stat-number"><?= number_format($total_users) ?></div>
                    <div class="stat-label">Users</div>
                </div>
            </div>
            <div class="col-4 col-md-4">
                <div class="stat-card-mini">
                    <span class="stat-icon red"><i class="bi bi-file-earmark-text"></i></span>
                    <div class="stat-number"><?= number_format($total_documents) ?></div>
                    <div class="stat-label">Documents</div>
                </div>
            </div>
        </div>

        <!-- Main Settings Form -->
        <div class="row g-3">
            <div class="col-lg-8">
                <div class="card-light shadow-sm animate-fade-in animate-fade-in-d1">
                    <div class="card-header-light">
                        <div><i class="bi bi-sliders2 header-icon"></i> General Settings</div>
                        <span class="badge-light">Admin</span>
                    </div>
                    <div class="card-body-light">
                        <form method="POST" id="settingsForm">

                            <!-- Company Information -->
                            <h6 class="fw-bold text-osmi-gray-700 mb-2" style="font-size:0.75rem; border-bottom:1px solid var(--osmi-gray-200); padding-bottom:4px;">
                                <i class="bi bi-building" style="color: var(--osmi-red); margin-right:6px;"></i>Company Information
                            </h6>
                            <div class="row g-2">
                                <div class="col-12">
                                    <label class="form-label"><i class="bi bi-building"></i> Company Name <span class="required">*</span></label>
                                    <input type="text" name="company_name" class="form-control" 
                                           value="<?= htmlspecialchars($settings_data['company_name'] ?? 'OSMI - Oriental Service Manpower Inc.') ?>" required>
                                </div>
                                <div class="col-12">
                                    <label class="form-label"><i class="bi bi-geo-alt"></i> Company Address</label>
                                    <textarea name="company_address" class="form-control" rows="1"><?= htmlspecialchars($settings_data['company_address'] ?? '5th FL G.E. Antonino Bldg., Bocobo st., cor Kalaw Ave., Ermita, Manila, Philippines') ?></textarea>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label"><i class="bi bi-envelope"></i> Company Email</label>
                                    <input type="email" name="company_email" class="form-control" 
                                           value="<?= htmlspecialchars($settings_data['company_email'] ?? 'info@osmi.ph') ?>">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label"><i class="bi bi-telephone"></i> Contact Number</label>
                                    <input type="text" name="company_contact" class="form-control" 
                                           value="<?= htmlspecialchars($settings_data['company_contact'] ?? '(+632) 8404-4565') ?>">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label"><i class="bi bi-globe2"></i> Website</label>
                                    <input type="text" name="company_website" class="form-control" 
                                           value="<?= htmlspecialchars($settings_data['company_website'] ?? '') ?>" placeholder="www.osmi.ph">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label"><i class="bi bi-patch-check"></i> DMW License</label>
                                    <input type="text" name="company_dmw_license" class="form-control" 
                                           value="<?= htmlspecialchars($settings_data['company_dmw_license'] ?? '') ?>">
                                </div>
                            </div>

                            <hr class="section-divider">

                            <!-- File & Upload Settings -->
                            <h6 class="fw-bold text-osmi-gray-700 mb-2" style="font-size:0.75rem; border-bottom:1px solid var(--osmi-gray-200); padding-bottom:4px;">
                                <i class="bi bi-file-earmark-arrow-up" style="color: var(--osmi-red); margin-right:6px;"></i>File &amp; Upload Settings
                            </h6>
                            <div class="row g-2">
                                <div class="col-md-6">
                                    <label class="form-label"><i class="bi bi-file-earmark-arrow-up"></i> Max Upload Size (bytes)</label>
                                    <input type="number" name="max_upload_size" class="form-control" 
                                           value="<?= htmlspecialchars($settings_data['max_upload_size'] ?? '5242880') ?>">
                                    <div class="form-hint">Default: 5MB (5,242,880 bytes)</div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label"><i class="bi bi-filetype"></i> Allowed File Types</label>
                                    <input type="text" name="allowed_file_types" class="form-control" 
                                           value="<?= htmlspecialchars($settings_data['allowed_file_types'] ?? 'pdf,jpg,jpeg,png,doc,docx') ?>">
                                    <div class="form-hint">Comma separated: pdf,jpg,png,doc</div>
                                </div>
                            </div>

                            <hr class="section-divider">

                            <!-- System Preferences -->
                            <h6 class="fw-bold text-osmi-gray-700 mb-2" style="font-size:0.75rem; border-bottom:1px solid var(--osmi-gray-200); padding-bottom:4px;">
                                <i class="bi bi-toggle-on" style="color: var(--osmi-red); margin-right:6px;"></i>System Preferences
                            </h6>
                            <div class="row g-0">
                                <div class="col-12">
                                    <div class="switch-container">
                                        <label class="switch">
                                            <input type="checkbox" name="maintenance_mode" <?= (isset($settings_data['maintenance_mode']) && $settings_data['maintenance_mode'] == '1') ? 'checked' : '' ?>>
                                            <span class="slider"></span>
                                        </label>
                                        <div>
                                            <div class="switch-label">Maintenance Mode</div>
                                            <div class="switch-description">Only admins can access the system</div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-12">
                                    <div class="switch-container">
                                        <label class="switch">
                                            <input type="checkbox" name="applicant_auto_responder" <?= (isset($settings_data['applicant_auto_responder']) && $settings_data['applicant_auto_responder'] == '1') ? 'checked' : '' ?>>
                                            <span class="slider"></span>
                                        </label>
                                        <div>
                                            <div class="switch-label">Auto-responder</div>
                                            <div class="switch-description">Send automatic acknowledgment email to applicants</div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-12">
                                    <div class="switch-container">
                                        <label class="switch">
                                            <input type="checkbox" name="notify_on_status_change" <?= (isset($settings_data['notify_on_status_change']) && $settings_data['notify_on_status_change'] == '1') ? 'checked' : '' ?>>
                                            <span class="slider"></span>
                                        </label>
                                        <div>
                                            <div class="switch-label">Status Change Email</div>
                                            <div class="switch-description">Send email notification when applicant status changes</div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="mt-3">
                                <button type="submit" class="btn btn-success"><i class="bi bi-save"></i> Save Settings</button>
                                <button type="reset" class="btn btn-outline-secondary ms-2"><i class="bi bi-arrow-counterclockwise"></i> Reset</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Right Sidebar -->
            <div class="col-lg-4">
                <!-- Database Backup -->
                <div class="card-light sidebar-card shadow-sm animate-fade-in animate-fade-in-d2 mb-3">
                    <div class="card-header-light" style="border-color: rgba(245, 158, 11, 0.15);">
                        <div><i class="bi bi-database header-icon" style="color: #d97706;"></i> Database Backup</div>
                    </div>
                    <div class="card-body-light">
                        <p>Download a full SQL backup of your database.</p>
                        <a href="backup.php" class="btn btn-primary w-100" onclick="return confirm('Download backup?')">
                            <i class="bi bi-download"></i> Download Backup
                        </a>
                    </div>
                </div>

                <!-- Security -->
                <div class="card-light sidebar-card shadow-sm animate-fade-in animate-fade-in-d2 mb-3">
                    <div class="card-header-light" style="border-color: rgba(10, 43, 94, 0.1);">
                        <div><i class="bi bi-shield-check header-icon" style="color: var(--osmi-blue);"></i> Security</div>
                    </div>
                    <div class="card-body-light">
                        <p>Review audit trail and manage user accounts.</p>
                        <a href="audit_trail.php" class="btn btn-primary w-100 mb-2">
                            <i class="bi bi-list-ul"></i> View Audit Trail
                        </a>
                        <a href="users.php" class="btn btn-outline-secondary w-100">
                            <i class="bi bi-people"></i> Manage Users
                        </a>
                    </div>
                </div>

                <!-- Quick Actions -->
                <div class="card-light sidebar-card shadow-sm animate-fade-in animate-fade-in-d2">
                    <div class="card-header-light" style="border-color: rgba(5, 150, 105, 0.1);">
                        <div><i class="bi bi-lightning-fill header-icon" style="color: #059669;"></i> Quick Actions</div>
                    </div>
                    <div class="card-body-light">
                        <div class="d-grid gap-2">
                            <a href="applicants.php" class="btn btn-outline-secondary btn-sm">
                                <i class="bi bi-people-fill"></i> View Applicants
                            </a>
                            <a href="reports.php" class="btn btn-outline-secondary btn-sm">
                                <i class="bi bi-file-earmark-bar-graph-fill"></i> View Reports
                            </a>
                            <a href="audit_trail.php" class="btn btn-outline-secondary btn-sm">
                                <i class="bi bi-list-ul"></i> View Audit Trail
                            </a>
                        </div>
                    </div>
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
        function confirmLogout(e) {
            if (!confirm('Logout?')) { e.preventDefault(); return false; }
            return true;
        }

        const backToTopBtn = document.getElementById('backToTop');
        window.addEventListener('scroll', function() {
            backToTopBtn.style.display = window.scrollY > 300 ? 'flex' : 'none';
        });

        document.getElementById('settingsForm')?.addEventListener('submit', function(e) {
            const btn = this.querySelector('button[type="submit"]');
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span> Saving...';
            }
        });

        document.addEventListener('DOMContentLoaded', function() {
            document.querySelectorAll('.alert-light').forEach(a => {
                const c = a.querySelector('.btn-close');
                if (c) setTimeout(() => c.click(), 5000);
            });
        });

        document.addEventListener('keydown', function(e) {
            if ((e.ctrlKey || e.metaKey) && e.key === 's') {
                e.preventDefault();
                document.getElementById('settingsForm')?.submit();
            }
            if (e.key === 'Escape') {
                const s = document.getElementById('appSidebar');
                if (window.innerWidth <= 992 && s && s.classList.contains('open')) closeSidebar();
            }
        });
    </script>
</body>
</html>