<?php
// ==========================================
// INCLUDES
// ==========================================
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';
require_once '../includes/notification_functions.php';
require_once '../includes/offline_helper.php';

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
$error = '';
$success = '';

// ==========================================
// FETCH CURRENT DATA
// ==========================================
$query = $conn->prepare("SELECT * FROM applicants WHERE id = ?");
$query->bind_param('i', $applicant_id);
$query->execute();
$applicant = $query->get_result()->fetch_assoc();

if (!$applicant) {
    session_destroy();
    header('Location: ../login.php');
    exit();
}

// ==========================================
// HANDLE FORM SUBMISSION
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $contact = trim($_POST['contact'] ?? '');
    $father = trim($_POST['father'] ?? '');
    $perm_address = trim($_POST['perm_address'] ?? '');
    $curr_address = trim($_POST['curr_address'] ?? '');
    $place_of_birth = trim($_POST['place_of_birth'] ?? '');
    $civil_status = trim($_POST['civil_status'] ?? '');
    $educ_attainment = trim($_POST['educ_attainment'] ?? '');
    $course = trim($_POST['course'] ?? '');
    
    $update_fields = [];
    $update_values = [];
    $types = '';
    
    $text_fields = [
        'contact_number' => $contact,
        'father_name' => $father,
        'permanent_address' => $perm_address,
        'current_address' => $curr_address,
        'place_of_birth' => $place_of_birth,
        'civil_status' => $civil_status,
        'educ_attainment' => $educ_attainment,
        'course' => $course
    ];
    
    foreach ($text_fields as $field => $value) {
        $update_fields[] = "$field = ?";
        $update_values[] = $value;
        $types .= 's';
    }
    
    // Profile picture upload
    $profile_picture_updated = false;
    $new_profile_picture = $applicant['profile_picture'];
    
    if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['profile_picture'];
        $allowed_types = ['image/jpeg', 'image/png', 'image/jpg'];
        $max_size = 2 * 1024 * 1024;

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);

        if (!in_array($mime, $allowed_types)) {
            $error = "Only JPEG, JPG and PNG images are allowed.";
        } elseif ($file['size'] > $max_size) {
            $error = "File size exceeds 2MB limit.";
        } else {
            $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
            $new_filename = 'profile_' . time() . '_' . uniqid() . '.' . $ext;
            
            $target_dir = $_SERVER['DOCUMENT_ROOT'] . '/osmi_system/assets/uploads/profile/';

            if (!is_dir($target_dir)) {
                mkdir($target_dir, 0777, true);
            }

            $target_file = $target_dir . $new_filename;
            if (move_uploaded_file($file['tmp_name'], $target_file)) {
                if (!empty($applicant['profile_picture']) && file_exists($target_dir . $applicant['profile_picture'])) {
                    unlink($target_dir . $applicant['profile_picture']);
                }
                
                $new_profile_picture = $new_filename;
                $profile_picture_updated = true;
                
                $update_fields[] = "profile_picture = ?";
                $update_values[] = $new_filename;
                $types .= 's';
            } else {
                $error = "Failed to move uploaded file.";
            }
        }
    } elseif (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] !== UPLOAD_ERR_NO_FILE) {
        $error = "File upload error: " . $_FILES['profile_picture']['error'];
    }
    
    if (empty($error)) {
        $update_fields[] = "last_updated = NOW()";
        $update_values[] = $applicant_id;
        $types .= 'i';
        
        $sql = "UPDATE applicants SET " . implode(', ', $update_fields) . " WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param($types, ...$update_values);
        
        if ($stmt->execute()) {
            logAudit($applicant_id, 'UPDATE', 'applicants', $applicant_id, "Applicant updated their profile.");
            
            createApplicantNotification(
                $applicant_id,
                'profile',
                'Profile Updated',
                'Your profile information was updated successfully.' . ($profile_picture_updated ? ' Your profile picture was also updated.' : ''),
                '../applicant_portal/edit_profile.php'
            );
            
            $success = "Profile updated successfully!";
            if ($profile_picture_updated) {
                $success .= " Your profile picture has been updated.";
            }
            
            // Refresh data
            $query = $conn->prepare("SELECT * FROM applicants WHERE id = ?");
            $query->bind_param('i', $applicant_id);
            $query->execute();
            $applicant = $query->get_result()->fetch_assoc();
        } else {
            $error = "Error updating profile: " . $conn->error;
        }
        $stmt->close();
    }
}

// Get unread notification count
$unread_count = getUnreadNotificationCount($applicant_id, 'applicant');

// Get online status
$is_online = isOnline();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Profile - OSMI Applicant Portal</title>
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
           PROFILE PICTURE
           ========================================================== */
        .profile-picture-container {
            position: relative;
            display: inline-block;
        }
        .profile-picture-container .profile-img {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            object-fit: cover;
            border: 3px solid var(--osmi-red);
            box-shadow: 0 4px 16px rgba(201, 34, 44, 0.12);
            transition: all 0.3s ease;
        }
        .profile-picture-container .profile-img:hover {
            opacity: 0.85;
            transform: scale(1.02);
        }
        .profile-picture-container .profile-placeholder {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--osmi-blue), var(--osmi-blue-light));
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 3rem;
            color: #fff;
            border: 3px solid var(--osmi-red);
            margin: 0 auto;
            box-shadow: 0 4px 16px rgba(201, 34, 44, 0.12);
            transition: all 0.3s ease;
        }
        .profile-picture-container .profile-placeholder:hover {
            transform: scale(1.02);
        }
        .profile-picture-container .upload-overlay {
            position: absolute;
            bottom: 4px;
            left: 50%;
            transform: translateX(-50%);
            background: rgba(15, 23, 42, 0.85);
            backdrop-filter: blur(8px);
            color: #fff;
            padding: 4px 14px;
            border-radius: 30px;
            font-size: 0.6rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            white-space: nowrap;
            border: 1px solid rgba(255,255,255,0.1);
        }
        .profile-picture-container .upload-overlay:hover {
            background: var(--osmi-red);
            transform: translateX(-50%) translateY(-2px);
            border-color: var(--osmi-red);
        }
        .profile-picture-container .upload-overlay i {
            margin-right: 4px;
        }
        .profile-picture-container input[type="file"] {
            display: none;
        }

        @media (max-width: 768px) {
            .profile-picture-container .profile-img,
            .profile-picture-container .profile-placeholder {
                width: 90px;
                height: 90px;
                font-size: 2.2rem;
            }
        }
        @media (max-width: 480px) {
            .profile-picture-container .profile-img,
            .profile-picture-container .profile-placeholder {
                width: 72px;
                height: 72px;
                font-size: 1.8rem;
            }
        }

        /* ==========================================================
           FORM ELEMENTS - LIGHT
           ========================================================== */
        .form-label {
            font-weight: 600;
            font-size: 0.8rem;
            color: var(--osmi-gray-700);
            margin-bottom: 4px;
            display: flex;
            align-items: center;
            gap: 4px;
        }
        .form-label i {
            color: var(--osmi-red);
            font-size: 0.8rem;
        }

        .form-control,
        .form-select {
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-md);
            padding: 8px 14px;
            font-size: 0.9rem;
            color: var(--osmi-gray-800);
            transition: all var(--transition);
        }
        .form-control::placeholder {
            color: var(--osmi-gray-400);
        }
        .form-control:focus,
        .form-select:focus {
            border-color: var(--osmi-blue);
            box-shadow: 0 0 0 3px rgba(10, 43, 94, 0.08);
            color: var(--osmi-gray-800);
            background: #ffffff;
        }
        .form-control:disabled,
        .form-control[readonly] {
            opacity: 0.5;
            cursor: not-allowed;
            background: var(--osmi-gray-50);
        }
        .form-select option {
            background: #ffffff;
            color: var(--osmi-gray-800);
        }

        textarea.form-control {
            resize: vertical;
            min-height: 60px;
        }

        /* ==========================================================
           BUTTONS - LIGHT
           ========================================================== */
        .btn {
            border-radius: var(--radius-md);
            font-weight: 600;
            transition: all var(--transition);
            padding: 6px 16px;
            font-size: 0.8rem;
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
           NOTE CARD - LIGHT
           ========================================================== */
        .note-card {
            border-color: rgba(245, 158, 11, 0.15);
        }
        .note-card .card-header-light {
            border-color: rgba(245, 158, 11, 0.15);
        }
        .note-card .header-icon {
            color: #d97706 !important;
        }
        .note-card .badge-light {
            background: rgba(148, 163, 184, 0.1);
            color: var(--osmi-gray-500);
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
            .form-control,
            .form-select {
                font-size: 0.85rem;
                padding: 6px 12px;
            }
            .form-label {
                font-size: 0.75rem;
            }
            .btn {
                font-size: 0.75rem;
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
            .form-control,
            .form-select {
                font-size: 0.8rem;
                padding: 5px 10px;
            }
            .form-label {
                font-size: 0.7rem;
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
            <h5 class="mb-0 fw-bold text-osmi-gray-800" style="font-size:0.9rem;">Edit Profile</h5>
            <div></div>
        </div>

        <!-- ========================================== -->
        <!-- PAGE HEADER -->
        <!-- ========================================== -->
        <div class="page-header animate-fade-in">
            <div>
                <h2><i class="bi bi-person-gear me-2"></i>Edit Profile</h2>
                <p class="subtitle">Update your personal information and profile picture.</p>
            </div>
            <div class="header-actions">
                <span class="header-badge">
                    <i class="bi bi-person"></i>
                    <span class="badge-count"><?= htmlspecialchars($_SESSION['full_name'] ?? 'User') ?></span>
                </span>
                <a href="index.php" class="btn-back d-none d-sm-inline-flex">
                    <i class="bi bi-arrow-left"></i> Back
                </a>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- ALERTS -->
        <!-- ========================================== -->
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

        <!-- ========================================== -->
        <!-- EDIT PROFILE FORM -->
        <!-- ========================================== -->
        <div class="card-light shadow-sm animate-fade-in animate-fade-in-d1">
            <div class="card-header-light">
                <div>
                    <i class="bi bi-person-badge header-icon"></i> Personal Information
                </div>
                <span class="badge-light">Applicant</span>
            </div>
            <div class="card-body-light">
                <form method="POST" enctype="multipart/form-data">
                    <!-- Profile Picture Upload -->
                    <div class="text-center mb-4">
                        <div class="profile-picture-container">
                            <?php 
                            $profile_img_path = $_SERVER['DOCUMENT_ROOT'] . '/osmi_system/assets/uploads/profile/' . $applicant['profile_picture'];
                            if (!empty($applicant['profile_picture']) && file_exists($profile_img_path)): 
                            ?>
                                <img src="/osmi_system/assets/uploads/profile/<?= htmlspecialchars($applicant['profile_picture']) ?>?v=<?= time() ?>" 
                                     alt="Profile Picture" 
                                     class="profile-img">
                            <?php else: ?>
                                <div class="profile-placeholder">
                                    <i class="bi bi-person"></i>
                                </div>
                            <?php endif; ?>
                            <label for="profile_picture" class="upload-overlay">
                                <i class="bi bi-camera"></i> Change Photo
                            </label>
                            <input type="file" id="profile_picture" name="profile_picture" accept=".jpg,.jpeg,.png">
                        </div>
                        <small class="text-muted d-block mt-2" style="color: var(--osmi-gray-500) !important; font-size:0.65rem;">Upload a 2x2 photo (JPG, PNG, max 2MB)</small>
                    </div>

                    <div class="row g-3">
                        <!-- Read-only fields -->
                        <div class="col-md-6">
                            <label class="form-label"><i class="bi bi-person-badge"></i> Applicant ID</label>
                            <input type="text" class="form-control" value="<?= htmlspecialchars($applicant['unique_id']) ?>" readonly>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label"><i class="bi bi-person"></i> Full Name</label>
                            <input type="text" class="form-control" value="<?= htmlspecialchars($applicant['full_name']) ?>" readonly>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label"><i class="bi bi-envelope"></i> Email</label>
                            <input type="email" class="form-control" value="<?= htmlspecialchars($applicant['email']) ?>" readonly>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label"><i class="bi bi-passport"></i> Passport Number</label>
                            <input type="text" class="form-control" value="<?= htmlspecialchars($applicant['passport_number']) ?>" readonly>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label"><i class="bi bi-calendar-date"></i> Date of Birth</label>
                            <input type="text" class="form-control" value="<?= htmlspecialchars($applicant['dob']) ?>" readonly>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label"><i class="bi bi-person"></i> Age</label>
                            <input type="text" class="form-control" value="<?= htmlspecialchars($applicant['age']) ?>" readonly>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label"><i class="bi bi-gender-ambiguous"></i> Gender</label>
                            <input type="text" class="form-control" value="<?= htmlspecialchars($applicant['gender']) ?>" readonly>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label"><i class="bi bi-heart"></i> Civil Status</label>
                            <select name="civil_status" class="form-select">
                                <option value="Single" <?= $applicant['civil_status'] == 'Single' ? 'selected' : '' ?>>Single</option>
                                <option value="Married" <?= $applicant['civil_status'] == 'Married' ? 'selected' : '' ?>>Married</option>
                                <option value="Divorced" <?= $applicant['civil_status'] == 'Divorced' ? 'selected' : '' ?>>Divorced</option>
                                <option value="Widowed" <?= $applicant['civil_status'] == 'Widowed' ? 'selected' : '' ?>>Widowed</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label"><i class="bi bi-telephone"></i> Contact Number</label>
                            <input type="text" name="contact" class="form-control" value="<?= htmlspecialchars($applicant['contact_number']) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label"><i class="bi bi-person"></i> Father's Name</label>
                            <input type="text" name="father" class="form-control" value="<?= htmlspecialchars($applicant['father_name']) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label"><i class="bi bi-geo-alt"></i> Place of Birth</label>
                            <input type="text" name="place_of_birth" class="form-control" value="<?= htmlspecialchars($applicant['place_of_birth']) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label"><i class="bi bi-mortarboard"></i> Educational Attainment</label>
                            <input type="text" name="educ_attainment" class="form-control" value="<?= htmlspecialchars($applicant['educ_attainment']) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label"><i class="bi bi-book"></i> Course</label>
                            <input type="text" name="course" class="form-control" value="<?= htmlspecialchars($applicant['course']) ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label"><i class="bi bi-house"></i> Permanent Address</label>
                            <textarea name="perm_address" class="form-control" rows="2"><?= htmlspecialchars($applicant['permanent_address']) ?></textarea>
                        </div>
                        <div class="col-12">
                            <label class="form-label"><i class="bi bi-house-door"></i> Current Address</label>
                            <textarea name="curr_address" class="form-control" rows="2"><?= htmlspecialchars($applicant['current_address']) ?></textarea>
                        </div>
                    </div>
                    <hr style="border-color: var(--osmi-gray-200); margin: 16px 0;">
                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="btn btn-danger"><i class="bi bi-save"></i> Update Profile</button>
                        <a href="index.php" class="btn btn-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- NOTE CARD -->
        <!-- ========================================== -->
        <div class="card-light shadow-sm mt-3 animate-fade-in animate-fade-in-d2 note-card">
            <div class="card-header-light" style="border-color: rgba(245, 158, 11, 0.15);">
                <div>
                    <i class="bi bi-info-circle header-icon" style="color: #d97706 !important;"></i> Note
                </div>
                <span class="badge-light">Important</span>
            </div>
            <div class="card-body-light">
                <p class="mb-0 small" style="color: var(--osmi-gray-600);">
                    Some fields like <strong style="color: var(--osmi-gray-800);">Applicant ID, Full Name, Email, Passport, Date of Birth, Age, and Gender</strong> are locked and cannot be changed here.
                    If you need to update these, please contact HR.
                </p>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- FOOTER (REMOVED) -->
        <!-- ========================================== -->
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
        // PROFILE PICTURE PREVIEW
        // ==========================================
        document.getElementById('profile_picture')?.addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    const img = document.querySelector('.profile-img');
                    const placeholder = document.querySelector('.profile-placeholder');
                    if (img) {
                        img.src = e.target.result;
                    } else if (placeholder) {
                        const newImg = document.createElement('img');
                        newImg.src = e.target.result;
                        newImg.className = 'profile-img';
                        newImg.alt = 'Profile Picture';
                        const container = document.querySelector('.profile-picture-container');
                        container.insertBefore(newImg, placeholder);
                        placeholder.remove();
                    }
                };
                reader.readAsDataURL(file);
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