<?php
// ==========================================
// INCLUDES
// ==========================================
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';
require_once '../includes/notification_functions.php';
require_once '../includes/offline_helper.php';
require_once '../includes/mail_functions.php';

// ==========================================
// CHECK MAINTENANCE MODE
// ==========================================
if (isMaintenanceMode() && !isAdminUser()) {
    showMaintenancePage();
    exit();
}


$error = '';
$success = false;
$new_id = '';

// ==========================================
// FORM PROCESSING
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate Data Privacy Consent
    if (!isset($_POST['data_consent']) || $_POST['data_consent'] !== 'I Agree') {
        $error = "You must agree to the Data Privacy Consent to proceed with your application.";
    } else {
        // Check if online
        $is_online = isOnline();
        
        // Generate unique ID
        $unique_id = generateApplicantID();
        $conn = getConnection();
        
        // Set default values
        $default_status = 'Applied';
        $default_password_hash = password_hash('osmi123', PASSWORD_DEFAULT);
        $consent_date = date('Y-m-d H:i:s');

        // ==========================================
        // HANDLE PROFILE PICTURE UPLOAD
        // ==========================================
        $profile_picture = NULL;

        if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['profile_picture'];
            $allowed_types = ['image/jpeg', 'image/png', 'image/jpg'];
            $max_size = 2 * 1024 * 1024; // 2MB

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
                
                $target_dir = __DIR__ . '/../assets/uploads/profile/';

                if (!is_dir($target_dir)) {
                    mkdir($target_dir, 0777, true);
                }

                $target_file = $target_dir . $new_filename;
                if (move_uploaded_file($file['tmp_name'], $target_file)) {
                    $profile_picture = $new_filename;
                } else {
                    $error = "Failed to move uploaded file.";
                }
            }
        } elseif (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] !== UPLOAD_ERR_NO_FILE) {
            $error = "File upload error: " . $_FILES['profile_picture']['error'];
        }

        // If no error so far, proceed with insert
        if (empty($error)) {
            // Prepare all form data
            $data = [
                'unique_id' => $unique_id,
                'position_applied' => trim($_POST['position'] ?? ''),
                'full_name' => trim($_POST['fullname'] ?? ''),
                'contact_number' => trim($_POST['contact'] ?? ''),
                'email' => trim($_POST['email'] ?? ''),
                'father_name' => trim($_POST['father'] ?? ''),
                'permanent_address' => trim($_POST['perm_address'] ?? ''),
                'current_address' => trim($_POST['curr_address'] ?? ''),
                'dob' => $_POST['dob'] ?? null,
                'place_of_birth' => trim($_POST['pob'] ?? ''),
                'age' => !empty($_POST['age']) ? intval($_POST['age']) : null,
                'passport_number' => trim($_POST['passport'] ?? ''),
                'place_of_issue' => trim($_POST['place_issue'] ?? ''),
                'date_of_issue' => $_POST['date_issue'] ?? null,
                'passport_expiry' => $_POST['expiry'] ?? null,
                'gender' => $_POST['gender'] ?? 'Male',
                'civil_status' => $_POST['civil'] ?? 'Single',
                'educ_attainment' => trim($_POST['educ_attain'] ?? ''),
                'course' => trim($_POST['course'] ?? ''),
                'year_graduated' => !empty($_POST['grad_year']) ? intval($_POST['grad_year']) : null,
                'company' => trim($_POST['company'] ?? ''),
                'last_position' => trim($_POST['last_pos'] ?? ''),
                'employment_from_to' => trim($_POST['from_to'] ?? ''),
                'reason_for_leaving' => trim($_POST['reason'] ?? ''),
                'resume_cv' => $_POST['resume'] ?? 'No',
                'psa' => $_POST['psa'] ?? 'No',
                'nbi_clearance' => $_POST['nbi'] ?? 'No',
                'nbi_expiry' => $_POST['nbi_exp'] ?? null,
                'coe' => $_POST['coe'] ?? 'No',
                'training_certs' => $_POST['training'] ?? 'No',
                'diploma_tor' => $_POST['diploma'] ?? 'No',
                'ereg_peos' => $_POST['ereg'] ?? 'No',
                'valid_passport' => $_POST['valid_pass'] ?? 'No',
                'form_experience' => trim($_POST['experience'] ?? ''),
                'applicant_source' => trim($_POST['applicant_source'] ?? ''),
                'profile_picture' => $profile_picture,
                'data_consent' => $_POST['data_consent'],
                'consent_date' => $consent_date,
                'current_status' => $default_status,
                'password_hash' => $default_password_hash
            ];

            // ✅ CHECK IF ONLINE
            if ($is_online) {
                // ✅ ONLINE: Insert directly into database
                $columns = [
                    'unique_id', 'position_applied', 'full_name', 'contact_number', 'email',
                    'father_name', 'permanent_address', 'current_address', 'dob', 'place_of_birth',
                    'age', 'passport_number', 'place_of_issue', 'date_of_issue', 'passport_expiry',
                    'gender', 'civil_status', 'educ_attainment', 'course', 'year_graduated',
                    'company', 'last_position', 'employment_from_to', 'reason_for_leaving',
                    'resume_cv', 'psa', 'nbi_clearance', 'nbi_expiry', 'coe', 'training_certs',
                    'diploma_tor', 'ereg_peos', 'valid_passport', 'form_experience',
                    'applicant_source', 'profile_picture', 'data_consent', 'consent_date',
                    'current_status', 'password_hash'
                ];

                $placeholders = implode(', ', array_fill(0, count($columns), '?'));
                $sql = "INSERT INTO applicants (" . implode(', ', $columns) . ") VALUES ($placeholders)";
                $stmt = $conn->prepare($sql);

                if (!$stmt) {
                    $error = "Prepare failed: " . $conn->error;
                } else {
                    // Build values array in the same order as columns
                    $values = [
                        $data['unique_id'],
                        $data['position_applied'],
                        $data['full_name'],
                        $data['contact_number'],
                        $data['email'],
                        $data['father_name'],
                        $data['permanent_address'],
                        $data['current_address'],
                        $data['dob'],
                        $data['place_of_birth'],
                        $data['age'],
                        $data['passport_number'],
                        $data['place_of_issue'],
                        $data['date_of_issue'],
                        $data['passport_expiry'],
                        $data['gender'],
                        $data['civil_status'],
                        $data['educ_attainment'],
                        $data['course'],
                        $data['year_graduated'],
                        $data['company'],
                        $data['last_position'],
                        $data['employment_from_to'],
                        $data['reason_for_leaving'],
                        $data['resume_cv'],
                        $data['psa'],
                        $data['nbi_clearance'],
                        $data['nbi_expiry'],
                        $data['coe'],
                        $data['training_certs'],
                        $data['diploma_tor'],
                        $data['ereg_peos'],
                        $data['valid_passport'],
                        $data['form_experience'],
                        $data['applicant_source'],
                        $data['profile_picture'],
                        $data['data_consent'],
                        $data['consent_date'],
                        $data['current_status'],
                        $data['password_hash']
                    ];

                    $types = str_repeat('s', count($values));
                    $stmt->bind_param($types, ...$values);

                    if ($stmt->execute()) {
                        $applicant_id = $stmt->insert_id;
                        $new_id = $unique_id;

                        // Insert initial status into history
                        $status_stmt = $conn->prepare("INSERT INTO status_history (applicant_id, status, notes, updated_by) VALUES (?, 'Applied', 'Initial application submitted.',NULL)");
                        $status_stmt->bind_param("i", $applicant_id);
                        $status_stmt->execute();
                        $status_stmt->close();

                        $success = true;

                        // ==========================================
                        // SEND WELCOME EMAIL
                        // ==========================================
                        $applicant_email = $_POST['email'];
                        $applicant_name = $_POST['fullname'];
                        $applicant_id = $unique_id;
                        $applicant_password = 'osmi123';

                        sendWelcomeEmail($applicant_email, $applicant_name, $applicant_id, $applicant_password);

                        // ==========================================
                        // SEND ADMIN NOTIFICATION
                        // ==========================================
                        $admin_link = "../admin/applicant_view.php?id=$applicant_id";
                        createAdminNotification(
                            'applicant',
                            'New Applicant: ' . $applicant_name,
                            $applicant_name . ' has submitted an application (ID: ' . $unique_id . ')',
                            $admin_link
                        );
                    } else {
                        $error = "Database Error: " . $stmt->error;
                    }
                    $stmt->close();
                }
                $conn->close();
                
            } else {
                // ✅ OFFLINE: Store in pending_sync table
                $result = storeOfflineAction('insert', 'applicants', 0, $data);
                
                if ($result) {
                    $success = true;
                    $new_id = $unique_id;
                    
                    // Store offline notification
                    createAdminNotification(
                        'applicant',
                        'New Applicant (Offline): ' . $data['full_name'],
                        $data['full_name'] . ' has submitted an application offline (ID: ' . $unique_id . '). Will sync when online.',
                        '../admin/applicants.php'
                    );
                    
                } else {
                    $error = "Error saving application offline. Please try again or contact support.";
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>OSMI - Online Application Form</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css">
    <style>
        /* ==========================================
           OSMI DESIGN SYSTEM - GLOBAL TOKENS
           ========================================== */
        :root {
            /* Primary Colors (matching login) */
            --osmi-blue: #0a2b5e;
            --osmi-blue-light: #1a3a7a;
            --osmi-blue-lighter: #2a4a8a;
            --osmi-red: #c9222c;
            --osmi-red-dark: #a01a22;
            --osmi-red-light: #e53e3e;

            /* Neutral Colors */
            --osmi-white: #ffffff;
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

            /* Semantic Colors */
            --osmi-success: #059669;
            --osmi-success-light: #d1fae5;
            --osmi-danger: #c9222c;
            --osmi-danger-light: #fef2f2;
            --osmi-warning: #d97706;
            --osmi-warning-light: #fef3c7;

            /* Spacing Scale */
            --space-1: 0.25rem;
            --space-2: 0.5rem;
            --space-3: 0.75rem;
            --space-4: 1rem;
            --space-5: 1.25rem;
            --space-6: 1.5rem;
            --space-8: 2rem;
            --space-10: 2.5rem;
            --space-12: 3rem;
            --space-16: 4rem;

            /* Border Radius */
            --radius-sm: 0.5rem;
            --radius-md: 0.75rem;
            --radius-lg: 1rem;
            --radius-xl: 1.25rem;
            --radius-2xl: 1.5rem;
            --radius-full: 9999px;

            /* Shadows */
            --shadow-sm: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -2px rgba(0, 0, 0, 0.1);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -4px rgba(0, 0, 0, 0.1);
            --shadow-xl: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 8px 10px -6px rgba(0, 0, 0, 0.1);
            --shadow-glow-red: 0 4px 20px rgba(201, 34, 44, 0.25);
            --shadow-glow-red-lg: 0 8px 32px rgba(201, 34, 44, 0.35);
            --shadow-glow-blue: 0 4px 20px rgba(10, 43, 94, 0.15);

            /* Transitions */
            --transition-fast: 150ms ease;
            --transition-base: 250ms ease;
            --transition-slow: 350ms ease;
        }

        /* ==========================================
           BASE STYLES
           ========================================== */
        *, *::before, *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            font-weight: 400;
            line-height: 1.6;
            color: var(--osmi-gray-700);
            background: var(--osmi-gray-100);
            min-height: 100vh;
            padding: 20px 0;
        }

        /* ==========================================
           MAIN CARD
           ========================================== */
        .main-card {
            border: none;
            border-radius: var(--radius-2xl);
            box-shadow: var(--shadow-xl);
            overflow: hidden;
            background: var(--osmi-white);
        }

        .card-header-custom {
            background: linear-gradient(135deg, var(--osmi-blue) 0%, var(--osmi-blue-light) 40%, #1e3a6f 100%);
            padding: 28px 30px 22px;
            position: relative;
            overflow: hidden;
        }

        .card-header-custom::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -20%;
            width: 300px;
            height: 300px;
            background: rgba(255,255,255,0.05);
            border-radius: 50%;
            pointer-events: none;
        }

        .card-header-custom::after {
            content: '';
            position: absolute;
            bottom: -40%;
            left: -10%;
            width: 200px;
            height: 200px;
            background: rgba(201, 34, 44, 0.08);
            border-radius: 50%;
            pointer-events: none;
        }

        .card-header-custom h3 {
            font-weight: 800;
            letter-spacing: -0.5px;
            position: relative;
            z-index: 1;
            font-size: 1.5rem;
        }

        .card-header-custom .subtitle {
            opacity: 0.8;
            font-size: 0.85rem;
            position: relative;
            z-index: 1;
        }

        .header-badge {
            background: rgba(255,255,255,0.15);
            backdrop-filter: blur(10px);
            padding: 4px 16px;
            border-radius: var(--radius-full);
            font-size: 0.7rem;
            font-weight: 600;
            letter-spacing: 0.5px;
            display: inline-block;
            border: 1px solid rgba(255,255,255,0.1);
        }

        .card-body-custom {
            padding: 35px 40px 40px;
        }

        /* ==========================================
           STEP INDICATORS
           ========================================== */
        .step-progress-wrapper {
            margin-bottom: 35px;
            padding: 0 10px;
        }

        .step-progress-bar {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            position: relative;
            padding: 0 20px;
        }

        .step-progress-bar::before {
            content: '';
            position: absolute;
            top: 18px;
            left: 40px;
            right: 40px;
            height: 3px;
            background: var(--osmi-gray-200);
            border-radius: 10px;
            z-index: 0;
        }

        .step-progress-bar .step-line-fill {
            position: absolute;
            top: 18px;
            left: 40px;
            height: 3px;
            background: linear-gradient(90deg, var(--osmi-blue), var(--osmi-red));
            border-radius: 10px;
            z-index: 0;
            transition: width 0.5s ease;
            width: 0%;
        }

        .step-item {
            display: flex;
            flex-direction: column;
            align-items: center;
            position: relative;
            z-index: 1;
            flex: 1;
            cursor: pointer;
            transition: all var(--transition-base);
        }

        .step-item .step-circle {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            background: var(--osmi-gray-200);
            color: var(--osmi-gray-500);
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 0.8rem;
            transition: all var(--transition-base);
            border: 3px solid transparent;
            position: relative;
        }

        .step-item .step-circle .step-icon {
            font-size: 0.9rem;
        }

        .step-item.active .step-circle {
            background: var(--osmi-blue);
            color: #fff;
            border-color: var(--osmi-red);
            box-shadow: 0 0 0 6px rgba(201, 34, 44, 0.15);
            transform: scale(1.05);
        }

        .step-item.completed .step-circle {
            background: var(--osmi-success);
            color: #fff;
            border-color: var(--osmi-success);
            box-shadow: 0 0 0 4px rgba(5, 150, 105, 0.12);
        }

        .step-item .step-label {
            font-size: 0.6rem;
            margin-top: 8px;
            color: var(--osmi-gray-400);
            font-weight: 600;
            text-align: center;
            transition: color var(--transition-base);
            letter-spacing: 0.3px;
            text-transform: uppercase;
        }

        .step-item.active .step-label {
            color: var(--osmi-blue);
            font-weight: 700;
        }

        .step-item.completed .step-label {
            color: var(--osmi-success);
        }

        .step-item:hover .step-label {
            color: var(--osmi-blue);
        }

        /* ==========================================
           STEP CONTENT
           ========================================== */
        .step-content {
            animation: fadeSlideIn 0.4s ease forwards;
        }

        @keyframes fadeSlideIn {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .step-title {
            font-weight: 800;
            color: var(--osmi-blue);
            font-size: 1.3rem;
            margin-bottom: 0;
        }

        .step-subtitle {
            color: var(--osmi-gray-500);
            font-size: 0.85rem;
            font-weight: 400;
        }

        .step-divider {
            border: none;
            height: 2px;
            background: linear-gradient(90deg, var(--osmi-blue) 0%, var(--osmi-red) 100%);
            opacity: 0.15;
            margin: 15px 0 25px;
            border-radius: 10px;
        }

        /* ==========================================
           FORM ELEMENTS (using OSMI tokens)
           ========================================== */
        .form-label {
            font-weight: 600;
            color: var(--osmi-gray-700);
            font-size: 0.8rem;
            letter-spacing: 0.3px;
            margin-bottom: 5px;
        }

        .form-control, .form-select {
            border-radius: var(--radius-lg);
            border: 1.5px solid var(--osmi-gray-200);
            padding: 10px 14px;
            transition: all var(--transition-fast);
            font-size: 0.9rem;
            background: var(--osmi-gray-50);
            color: var(--osmi-gray-800);
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--osmi-blue);
            box-shadow: 0 0 0 4px rgba(10, 43, 94, 0.08);
            background: var(--osmi-white);
        }

        .form-control.is-invalid, .form-select.is-invalid {
            border-color: var(--osmi-red);
            box-shadow: 0 0 0 4px rgba(201, 34, 44, 0.08);
        }

        .form-control[readonly] {
            background: var(--osmi-gray-100);
            cursor: not-allowed;
        }

        .required-asterisk {
            color: var(--osmi-red);
            font-weight: 700;
            margin-left: 2px;
        }

        .form-hint {
            font-size: 0.7rem;
            color: var(--osmi-gray-400);
            margin-top: 4px;
        }

        .form-icon {
            position: relative;
        }

        .form-icon .form-control, .form-icon .form-select {
            padding-left: 40px;
        }

        .form-icon .input-icon {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--osmi-gray-400);
            font-size: 1.1rem;
            pointer-events: none;
        }

        /* ==========================================
           BUTTONS (OSMI style)
           ========================================== */
        .btn-osmi-primary {
            background: var(--osmi-blue);
            border: none;
            border-radius: var(--radius-lg);
            padding: 11px 32px;
            font-weight: 700;
            font-size: 0.9rem;
            color: #fff;
            transition: all var(--transition-base);
            position: relative;
            overflow: hidden;
            box-shadow: var(--shadow-sm);
        }

        .btn-osmi-primary:hover {
            background: var(--osmi-blue-light);
            transform: translateY(-2px);
            box-shadow: var(--shadow-glow-blue);
            color: #fff;
        }

        .btn-osmi-primary:active {
            transform: translateY(0);
        }

        .btn-osmi-danger {
            background: var(--osmi-red);
            border: none;
            border-radius: var(--radius-lg);
            padding: 11px 32px;
            font-weight: 700;
            font-size: 0.9rem;
            color: #fff;
            transition: all var(--transition-base);
            box-shadow: var(--shadow-glow-red);
        }

        .btn-osmi-danger:hover {
            background: var(--osmi-red-dark);
            transform: translateY(-2px);
            box-shadow: var(--shadow-glow-red-lg);
            color: #fff;
        }

        .btn-osmi-danger:active {
            transform: translateY(0);
        }

        .btn-osmi-success {
            background: var(--osmi-success);
            border: none;
            border-radius: var(--radius-lg);
            padding: 11px 32px;
            font-weight: 700;
            font-size: 0.9rem;
            color: #fff;
            transition: all var(--transition-base);
        }

        .btn-osmi-success:hover {
            background: #047857;
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(5, 150, 105, 0.3);
            color: #fff;
        }

        .btn-osmi-secondary {
            background: var(--osmi-gray-200);
            border: none;
            border-radius: var(--radius-lg);
            padding: 11px 28px;
            font-weight: 600;
            font-size: 0.9rem;
            color: var(--osmi-gray-600);
            transition: all var(--transition-base);
        }

        .btn-osmi-secondary:hover {
            background: var(--osmi-gray-300);
            transform: translateY(-2px);
            color: var(--osmi-gray-800);
        }

        .btn-osmi-outline {
            background: transparent;
            border: 2px solid var(--osmi-blue);
            border-radius: var(--radius-lg);
            padding: 9px 28px;
            font-weight: 700;
            font-size: 0.9rem;
            color: var(--osmi-blue);
            transition: all var(--transition-base);
        }

        .btn-osmi-outline:hover {
            background: var(--osmi-blue);
            color: #fff;
            transform: translateY(-2px);
        }

        .btn-navigation {
            display: flex;
            gap: 12px;
            align-items: center;
        }

        /* ==========================================
           CONSENT SECTION
           ========================================== */
        .consent-box {
            background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%);
            border-left: 5px solid var(--osmi-red);
            border-radius: var(--radius-xl);
            padding: 22px 28px;
            position: relative;
        }

        .consent-box .consent-text {
            font-size: 0.8rem;
            line-height: 1.7;
            color: var(--osmi-gray-700);
            max-height: 200px;
            overflow-y: auto;
            padding-right: 8px;
        }

        .consent-box .consent-text::-webkit-scrollbar {
            width: 4px;
        }
        .consent-box .consent-text::-webkit-scrollbar-track {
            background: var(--osmi-gray-100);
            border-radius: 10px;
        }
        .consent-box .consent-text::-webkit-scrollbar-thumb {
            background: var(--osmi-red);
            border-radius: 10px;
        }

        .consent-box .consent-text strong {
            color: var(--osmi-blue);
        }

        .consent-toggle-btn {
            background: none;
            border: none;
            color: var(--osmi-blue);
            font-weight: 600;
            font-size: 0.8rem;
            cursor: pointer;
            padding: 0;
            margin-top: 8px;
            text-decoration: underline;
            transition: color var(--transition-fast);
        }

        .consent-toggle-btn:hover {
            color: var(--osmi-red);
        }

        .consent-radio-group-custom {
            display: flex;
            gap: 40px;
            justify-content: center;
            margin-top: 18px;
            flex-wrap: wrap;
        }

        .consent-option {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 10px 24px;
            border-radius: var(--radius-lg);
            border: 2px solid var(--osmi-gray-200);
            transition: all var(--transition-base);
            cursor: pointer;
            background: var(--osmi-white);
        }

        .consent-option:hover {
            border-color: var(--osmi-blue);
            transform: translateY(-2px);
            box-shadow: var(--shadow-sm);
        }

        .consent-option.active-agree {
            border-color: var(--osmi-success);
            background: var(--osmi-success-light);
        }

        .consent-option.active-disagree {
            border-color: var(--osmi-red);
            background: var(--osmi-danger-light);
        }

        .consent-option input[type="radio"] {
            display: none;
        }

        .consent-option .consent-radio-custom {
            width: 22px;
            height: 22px;
            border-radius: 50%;
            border: 2px solid var(--osmi-gray-300);
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all var(--transition-base);
            flex-shrink: 0;
        }

        .consent-option.active-agree .consent-radio-custom {
            border-color: var(--osmi-success);
            background: var(--osmi-success);
        }

        .consent-option.active-disagree .consent-radio-custom {
            border-color: var(--osmi-red);
            background: var(--osmi-red);
        }

        .consent-option .consent-radio-custom::after {
            content: '✓';
            color: #fff;
            font-size: 12px;
            font-weight: 700;
            opacity: 0;
            transition: opacity var(--transition-base);
        }

        .consent-option.active-agree .consent-radio-custom::after,
        .consent-option.active-disagree .consent-radio-custom::after {
            opacity: 1;
        }

        .consent-option .consent-label {
            font-weight: 700;
            font-size: 1rem;
            transition: color var(--transition-base);
        }

        .consent-option.active-agree .consent-label {
            color: var(--osmi-success);
        }

        .consent-option.active-disagree .consent-label {
            color: var(--osmi-red);
        }

        .consent-error {
            color: var(--osmi-red);
            font-size: 0.85rem;
            font-weight: 600;
            margin-top: 10px;
            display: none;
            text-align: center;
        }

        .consent-error.show {
            display: block;
            animation: shake 0.4s ease;
        }

        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            25% { transform: translateX(-8px); }
            75% { transform: translateX(8px); }
        }

        /* ==========================================
           SUCCESS PAGE
           ========================================== */
        .success-page {
            text-align: center;
            padding: 20px 0;
        }

        .success-icon {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, var(--osmi-success), #047857);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            font-size: 40px;
            color: #fff;
            box-shadow: 0 12px 40px rgba(5, 150, 105, 0.25);
        }

        .success-title {
            font-weight: 800;
            font-size: 1.8rem;
            color: var(--osmi-success);
        }

        .success-id {
            background: var(--osmi-gray-50);
            padding: 12px 28px;
            border-radius: var(--radius-lg);
            display: inline-block;
            font-size: 1.4rem;
            font-weight: 800;
            color: var(--osmi-blue);
            border: 2px dashed var(--osmi-blue);
            letter-spacing: 1px;
        }

        .success-credentials {
            background: var(--osmi-gray-50);
            border-radius: var(--radius-lg);
            padding: 18px 24px;
            text-align: left;
            max-width: 400px;
            margin: 0 auto;
            border: 1px solid var(--osmi-gray-200);
        }

        .success-credentials .cred-label {
            font-weight: 600;
            color: var(--osmi-gray-500);
            font-size: 0.8rem;
        }

        .success-credentials .cred-value {
            font-weight: 700;
            color: var(--osmi-gray-700);
            font-size: 0.95rem;
        }

        .success-credentials .cred-password {
            background: var(--osmi-gray-800);
            color: #fff;
            padding: 2px 14px;
            border-radius: var(--radius-sm);
            font-family: 'SF Mono', monospace;
            font-size: 0.9rem;
        }

        /* ==========================================
           RESPONSIVE
           ========================================== */
        @media (max-width: 992px) {
            .card-body-custom {
                padding: 25px 20px 30px;
            }
        }

        @media (max-width: 768px) {
            .step-progress-bar {
                display: none;
            }
            
            .card-header-custom {
                padding: 20px 18px 16px;
            }
            
            .card-header-custom h3 {
                font-size: 1.2rem;
            }
            
            .card-body-custom {
                padding: 18px 14px 24px;
            }
            
            .consent-radio-group-custom {
                flex-direction: column;
                gap: 12px;
                align-items: center;
            }
            
            .consent-option {
                width: 100%;
                max-width: 280px;
                justify-content: center;
            }
            
            .btn-navigation {
                flex-direction: column;
                width: 100%;
            }
            
            .btn-navigation .btn {
                width: 100%;
                justify-content: center;
            }
            
            .step-title {
                font-size: 1.1rem;
            }
            
            .success-id {
                font-size: 1.1rem;
                padding: 10px 20px;
            }
            
            .success-title {
                font-size: 1.4rem;
            }
        }

        @media (max-width: 480px) {
            .card-header-custom h3 {
                font-size: 1rem;
            }
            
            .card-header-custom .subtitle {
                font-size: 0.7rem;
            }
            
            .form-control, .form-select {
                font-size: 0.8rem;
                padding: 8px 12px;
            }
            
            .consent-box {
                padding: 16px 18px;
            }
            
            .consent-box .consent-text {
                font-size: 0.7rem;
            }
        }

        /* ==========================================
           LOADING SPINNER
           ========================================== */
        .spinner-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(255,255,255,0.85);
            backdrop-filter: blur(4px);
            z-index: 9999;
            justify-content: center;
            align-items: center;
            flex-direction: column;
        }

        .spinner-overlay.show {
            display: flex;
        }

        .spinner-overlay .spinner {
            width: 60px;
            height: 60px;
            border: 4px solid var(--osmi-gray-200);
            border-top-color: var(--osmi-blue);
            border-radius: 50%;
            animation: spin 0.8s linear infinite;
        }

        .spinner-overlay .spinner-text {
            margin-top: 16px;
            font-weight: 600;
            color: var(--osmi-blue);
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        /* ==========================================
           FILE UPLOAD PREVIEW
           ========================================== */
        .file-upload-wrapper {
            position: relative;
        }

        .file-upload-wrapper .file-preview {
            display: none;
            margin-top: 8px;
            padding: 8px 12px;
            background: var(--osmi-gray-50);
            border-radius: var(--radius-md);
            font-size: 0.8rem;
            color: var(--osmi-blue);
            border: 1px solid var(--osmi-gray-200);
            align-items: center;
            gap: 8px;
        }

        .file-upload-wrapper .file-preview.show {
            display: flex;
        }

        .file-upload-wrapper .file-preview img.thumbnail {
            width: 40px;
            height: 40px;
            border-radius: var(--radius-sm);
            object-fit: cover;
            border: 1px solid var(--osmi-gray-200);
        }

        .file-upload-wrapper .file-preview .file-info {
            flex: 1;
        }

        .file-upload-wrapper .file-preview i {
            margin-right: 8px;
        }

        /* ==========================================
           MOBILE STEP INDICATOR
           ========================================== */
        .mobile-step-indicator {
            display: none;
            text-align: center;
            margin-bottom: 20px;
        }

        .mobile-step-indicator .step-counter {
            font-weight: 700;
            color: var(--osmi-blue);
            font-size: 0.85rem;
        }

        .mobile-step-indicator .step-progress-mobile {
            width: 100%;
            height: 4px;
            background: var(--osmi-gray-200);
            border-radius: 10px;
            margin-top: 8px;
            overflow: hidden;
        }

        .mobile-step-indicator .step-progress-mobile .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, var(--osmi-blue), var(--osmi-red));
            border-radius: 10px;
            transition: width 0.5s ease;
            width: 0%;
        }

        @media (max-width: 768px) {
            .mobile-step-indicator {
                display: block;
            }
        }

        /* ==========================================
           ADDITIONAL UTILITIES
           ========================================== */
        .text-osmi-blue { color: var(--osmi-blue); }
        .text-osmi-red { color: var(--osmi-red); }
        .bg-osmi-blue { background: var(--osmi-blue); }
        .bg-osmi-red { background: var(--osmi-red); }
        .border-osmi-blue { border-color: var(--osmi-blue); }
    </style>
</head>
<body>

    <!-- ==========================================
    LOADING SPINNER
    ========================================== -->
    <div class="spinner-overlay" id="loadingSpinner">
        <div class="spinner"></div>
        <div class="spinner-text">Submitting your application...</div>
    </div>

    <div class="container py-3 py-md-5">
        <div class="row justify-content-center">
            <div class="col-lg-10 col-xl-9">

                <!-- ==========================================
                MAIN CARD
                ========================================== -->
                <div class="main-card">

                    <!-- HEADER -->
                    <div class="card-header-custom">
                        <div class="d-flex justify-content-between align-items-start flex-wrap">
                            <div>
                                <h3 class="text-white mb-0">
                                    <i class="bi bi-building me-2"></i>OSMI Application Form
                                </h3>
                                <p class="subtitle text-white-50 mb-0">
                                    <i class="bi bi-patch-check me-1"></i>Oriental Service Manpower Inc. &bull; DMW Licensed Agency
                                </p>
                            </div>
                            <div class="header-badge text-white">
                                <i class="bi bi-clock me-1"></i> Complete in 5 mins
                            </div>
                        </div>
                    </div>

                    <!-- BODY -->
                    <div class="card-body-custom">

                        <!-- ==========================================
                        SUCCESS MESSAGE
                        ========================================== -->
                        <?php if ($success): ?>
                            <div class="success-page animate__animated animate__fadeInUp">
                                <div class="success-icon">
                                    <i class="bi bi-check-lg"></i>
                                </div>
                                <h4 class="success-title">Application Submitted Successfully!</h4>
                                <p class="text-muted">Your application has been received and is now being processed.</p>
                                
                                <div class="my-4">
                                    <span class="success-id">
                                        <i class="bi bi-hash me-1"></i><?= htmlspecialchars($new_id) ?>
                                    </span>
                                    <p class="text-muted small mt-2">
                                        <i class="bi bi-info-circle me-1"></i>Please save this ID to check your application status later.
                                    </p>
                                </div>

                                <div class="success-credentials">
                                    <div class="d-flex justify-content-between py-1">
                                        <span class="cred-label">Username:</span>
                                        <span class="cred-value"><?= htmlspecialchars($_POST['email'] ?? '') ?></span>
                                    </div>
                                    <div class="d-flex justify-content-between py-1">
                                        <span class="cred-label">Password:</span>
                                        <span class="cred-password">osmi123</span>
                                    </div>
                                    <div class="text-muted small mt-2 text-center">
                                        <i class="bi bi-envelope me-1"></i> A confirmation email has been sent to your email address.
                                    </div>
                                </div>

                                <?php if (!$is_online): ?>
                                    <div class="alert alert-warning border-0 rounded-4 mt-3">
                                        <i class="bi bi-wifi-off me-2"></i> 
                                        <strong>Offline Mode:</strong> Your application has been saved offline and will be synced when you're back online.
                                    </div>
                                <?php endif; ?>

                                <div class="mt-4 d-flex flex-wrap gap-2 justify-content-center">
                                    <a href="apply.php" class="btn btn-osmi-primary">
                                        <i class="bi bi-plus-circle me-2"></i>Apply Again
                                    </a>
                                    <a href="../login.php" class="btn btn-osmi-success">
                                        <i class="bi bi-box-arrow-in-right me-2"></i>Go to Login
                                    </a>
                                    <button onclick="window.print()" class="btn btn-osmi-secondary">
                                        <i class="bi bi-printer me-2"></i>Print
                                    </button>
                                </div>
                            </div>
                        <?php else: ?>

                            <!-- ==========================================
                            ERROR MESSAGE
                            ========================================== -->
                            <?php if ($error): ?>
                                <div class="alert alert-danger border-0 rounded-4 animate__animated animate__shakeX">
                                    <div class="d-flex align-items-center">
                                        <i class="bi bi-exclamation-triangle-fill me-2 fs-4"></i>
                                        <div>
                                            <strong>Oops! Something went wrong:</strong>
                                            <div><?= $error ?></div>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <!-- ==========================================
                            FORM
                            ========================================== -->
                            <form method="POST" action="" id="multiStepForm" enctype="multipart/form-data">

                                <!-- ==========================================
                                STEP PROGRESS BAR
                                ========================================== -->
                                <div class="step-progress-wrapper">
                                    <div class="step-progress-bar" id="stepProgressBar">
                                        <div class="step-line-fill" id="stepLineFill"></div>
                                        
                                        <div class="step-item active" data-step="0">
                                            <div class="step-circle">
                                                <i class="bi bi-shield-lock step-icon"></i>
                                            </div>
                                            <span class="step-label">Consent</span>
                                        </div>
                                        <div class="step-item" data-step="1">
                                            <div class="step-circle">
                                                <i class="bi bi-person step-icon"></i>
                                            </div>
                                            <span class="step-label">Personal</span>
                                        </div>
                                        <div class="step-item" data-step="2">
                                            <div class="step-circle">
                                                <i class="bi bi-passport step-icon"></i>
                                            </div>
                                            <span class="step-label">Passport</span>
                                        </div>
                                        <div class="step-item" data-step="3">
                                            <div class="step-circle">
                                                <i class="bi bi-mortarboard step-icon"></i>
                                            </div>
                                            <span class="step-label">Education</span>
                                        </div>
                                        <div class="step-item" data-step="4">
                                            <div class="step-circle">
                                                <i class="bi bi-briefcase step-icon"></i>
                                            </div>
                                            <span class="step-label">Employment</span>
                                        </div>
                                        <div class="step-item" data-step="5">
                                            <div class="step-circle">
                                                <i class="bi bi-files step-icon"></i>
                                            </div>
                                            <span class="step-label">Requirements</span>
                                        </div>
                                    </div>
                                </div>

                                <!-- ==========================================
                                MOBILE STEP INDICATOR
                                ========================================== -->
                                <div class="mobile-step-indicator">
                                    <div class="step-counter">Step <span id="mobileStepCurrent">1</span> of <span id="mobileStepTotal">6</span></div>
                                    <div class="step-progress-mobile">
                                        <div class="progress-fill" id="mobileProgressFill"></div>
                                    </div>
                                </div>

                                <!-- ==========================================
                                STEP 0: DATA PRIVACY CONSENT
                                ========================================== -->
                                <div class="step-content" id="step0">
                                    <div class="d-flex align-items-center gap-2 mb-1">
                                        <span class="badge bg-danger px-3 py-2">Required</span>
                                        <span class="badge bg-secondary px-3 py-2">Step 1 of 6</span>
                                    </div>
                                    
                                    <h4 class="step-title">
                                        <i class="bi bi-shield-lock text-danger me-2"></i>Data Privacy Consent
                                    </h4>
                                    <p class="step-subtitle">In compliance with the Data Privacy Act of 2012 (RA 10173)</p>
                                    <hr class="step-divider">

                                    <div class="consent-box">
                                        <div class="consent-text" id="consentText">
                                            <p><strong>Purpose of Collection:</strong> My personal data will be used exclusively for assessing my qualifications for employment, background checks, verification of documents, and communication related to my application.</p>
                                            <p><strong>Data Protection:</strong> The company shall maintain the confidentiality of my personal information and shall protect it using reasonable and appropriate organizational, physical, and technical security measures.</p>
                                            <p><strong>Data Access &amp; Sharing:</strong> My information may be shared only with authorized personnel, government agencies, partner employers, or organizations directly involved in the recruitment and deployment process—solely for lawful and legitimate purposes.</p>
                                            <p><strong>Data Retention:</strong> My information will be retained only for as long as necessary to fulfill the purposes stated, or as required by law, after which it will be securely disposed of.</p>
                                            <p><strong>My Rights as a Data Subject:</strong> In accordance with RA 10173, I am aware of my rights to: access, correct, withdraw consent, object to processing, and file a complaint with the National Privacy Commission (NPC).</p>
                                            <p><strong>No Guarantee of Employment:</strong> I understand that submitting this application does not guarantee employment and that the company reserves the right to accept or reject my application.</p>
                                        </div>
                                        <button type="button" class="consent-toggle-btn" id="consentToggleBtn">Read more</button>
                                    </div>

                                    <div class="mt-4">
                                        <p class="fw-bold text-center mb-3">Do you agree to the collection of your information?</p>
                                        
                                        <div class="consent-radio-group-custom">
                                            <label class="consent-option" id="consentAgreeOption">
                                                <input class="form-check-input" type="radio" name="data_consent" id="consentAgree" value="I Agree" required>
                                                <span class="consent-radio-custom"></span>
                                                <span class="consent-label">✅ I Agree</span>
                                            </label>
                                            <label class="consent-option" id="consentDisagreeOption">
                                                <input class="form-check-input" type="radio" name="data_consent" id="consentDisagree" value="I Disagree">
                                                <span class="consent-radio-custom"></span>
                                                <span class="consent-label">❌ I Disagree</span>
                                            </label>
                                        </div>
                                        
                                        <div class="consent-error" id="consentError">
                                            <i class="bi bi-exclamation-circle me-1"></i>
                                            You must select "I Agree" to continue with your application.
                                        </div>
                                    </div>

                                    <div class="mt-4 text-center">
                                        <button type="button" class="btn btn-osmi-primary" onclick="validateConsent()">
                                            Continue <i class="bi bi-arrow-right ms-2"></i>
                                        </button>
                                    </div>
                                </div>

                                <!-- ==========================================
                                STEP 1: Personal Information
                                ========================================== -->
                                <div class="step-content" id="step1" style="display:none;">
                                    <div class="d-flex justify-content-between align-items-center flex-wrap">
                                        <div>
                                            <h4 class="step-title">
                                                <i class="bi bi-person-badge text-danger me-2"></i>Personal Information
                                            </h4>
                                            <p class="step-subtitle">Tell us about yourself</p>
                                        </div>
                                        <span class="badge bg-primary rounded-pill px-3 py-2">Step 2 of 6</span>
                                    </div>
                                    <hr class="step-divider">

                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label class="form-label">Position Applied <span class="required-asterisk">*</span></label>
                                            <div class="form-icon">
                                                <i class="bi bi-briefcase input-icon"></i>
                                                <input name="position" class="form-control" placeholder="e.g., Welder, Driver, Carpenter" required>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Full Name <span class="required-asterisk">*</span></label>
                                            <div class="form-icon">
                                                <i class="bi bi-person input-icon"></i>
                                                <input name="fullname" class="form-control" placeholder="e.g., Dela Cruz, Juan A." required>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Contact Number <span class="required-asterisk">*</span></label>
                                            <div class="form-icon">
                                                <i class="bi bi-phone input-icon"></i>
                                                <input name="contact" class="form-control" placeholder="e.g., 09123456789" required>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Email Address <span class="required-asterisk">*</span></label>
                                            <div class="form-icon">
                                                <i class="bi bi-envelope input-icon"></i>
                                                <input type="email" name="email" class="form-control" placeholder="youremail@example.com" required>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Father's Fullname <span class="text-muted">(optional)</span></label>
                                            <div class="form-icon">
                                                <i class="bi bi-person input-icon"></i>
                                                <input name="father" class="form-control" placeholder="Father's full name">
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Source / Referral <span class="required-asterisk">*</span></label>
                                            <div class="form-icon">
                                                <i class="bi bi-share input-icon"></i>
                                                <input type="text" name="applicant_source" class="form-control" placeholder="e.g., Juan Dela Cruz, Facebook, Walk-in" required>
                                            </div>
                                            <div class="form-hint">Please specify how you found out about us or who referred you.</div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Upload 2x2 Picture <span class="required-asterisk">*</span></label>
                                            <div class="file-upload-wrapper">
                                                <input type="file" name="profile_picture" class="form-control" accept=".jpg,.jpeg,.png" required onchange="previewFile(this)">
                                                <div class="file-preview" id="filePreview">
                                                    <i class="bi bi-image"></i>
                                                    <div class="file-info">
                                                        <span id="fileNameDisplay">No file selected</span>
                                                    </div>
                                                    <img id="fileThumbnail" class="thumbnail" style="display:none;" alt="Preview">
                                                </div>
                                            </div>
                                            <div class="form-hint">Upload a recent 2x2 ID picture (JPG or PNG, max 2MB)</div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Permanent Address <span class="text-muted">(optional)</span></label>
                                            <div class="form-icon">
                                                <i class="bi bi-geo-alt input-icon"></i>
                                                <textarea name="perm_address" class="form-control" rows="2" placeholder="Complete permanent address"></textarea>
                                            </div>
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label">Current Address <span class="text-muted">(optional)</span></label>
                                            <div class="form-icon">
                                                <i class="bi bi-house input-icon"></i>
                                                <textarea name="curr_address" class="form-control" rows="2" placeholder="Complete current address"></textarea>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="mt-4 d-flex justify-content-between flex-wrap gap-2">
                                        <button type="button" class="btn btn-osmi-secondary prev-step">
                                            <i class="bi bi-arrow-left me-2"></i>Back
                                        </button>
                                        <button type="button" class="btn btn-osmi-primary next-step">
                                            Next <i class="bi bi-arrow-right ms-2"></i>
                                        </button>
                                    </div>
                                </div>

                                <!-- ==========================================
                                STEP 2: Passport Details
                                ========================================== -->
                                <div class="step-content" id="step2" style="display:none;">
                                    <div class="d-flex justify-content-between align-items-center flex-wrap">
                                        <div>
                                            <h4 class="step-title">
                                                <i class="bi bi-passport text-danger me-2"></i>Passport Details
                                            </h4>
                                            <p class="step-subtitle">Your travel document information</p>
                                        </div>
                                        <span class="badge bg-primary rounded-pill px-3 py-2">Step 3 of 6</span>
                                    </div>
                                    <hr class="step-divider">

                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label class="form-label">Date of Birth <span class="required-asterisk">*</span></label>
                                            <div class="form-icon">
                                                <i class="bi bi-calendar input-icon"></i>
                                                <input type="date" name="dob" class="form-control" id="dob" onchange="calculateAge()" required>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Age <span class="required-asterisk">*</span></label>
                                            <div class="form-icon">
                                                <i class="bi bi-clock input-icon"></i>
                                                <input type="number" name="age" class="form-control" id="age" readonly style="background:#f3f4f6;">
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Place of Birth <span class="text-muted">(optional)</span></label>
                                            <div class="form-icon">
                                                <i class="bi bi-globe input-icon"></i>
                                                <input name="pob" class="form-control" placeholder="City, Province, Country">
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Passport Number <span class="text-muted">(optional)</span></label>
                                            <div class="form-icon">
                                                <i class="bi bi-card-text input-icon"></i>
                                                <input name="passport" class="form-control" placeholder="Passport number">
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Place of Issue <span class="text-muted">(optional)</span></label>
                                            <div class="form-icon">
                                                <i class="bi bi-geo-alt input-icon"></i>
                                                <input name="place_issue" class="form-control" placeholder="Where the passport was issued">
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Date of Issue <span class="text-muted">(optional)</span></label>
                                            <div class="form-icon">
                                                <i class="bi bi-calendar input-icon"></i>
                                                <input type="date" name="date_issue" class="form-control">
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Expiry Date <span class="text-muted">(optional)</span></label>
                                            <div class="form-icon">
                                                <i class="bi bi-calendar-check input-icon"></i>
                                                <input type="date" name="expiry" class="form-control">
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label">Gender <span class="required-asterisk">*</span></label>
                                            <select name="gender" class="form-select">
                                                <option value="Male">Male</option>
                                                <option value="Female">Female</option>
                                            </select>
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label">Civil Status <span class="required-asterisk">*</span></label>
                                            <select name="civil" class="form-select">
                                                <option value="Single">Single</option>
                                                <option value="Married">Married</option>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="mt-4 d-flex justify-content-between flex-wrap gap-2">
                                        <button type="button" class="btn btn-osmi-secondary prev-step">
                                            <i class="bi bi-arrow-left me-2"></i>Back
                                        </button>
                                        <button type="button" class="btn btn-osmi-primary next-step">
                                            Next <i class="bi bi-arrow-right ms-2"></i>
                                        </button>
                                    </div>
                                </div>

                                <!-- ==========================================
                                STEP 3: Educational Background
                                ========================================== -->
                                <div class="step-content" id="step3" style="display:none;">
                                    <div class="d-flex justify-content-between align-items-center flex-wrap">
                                        <div>
                                            <h4 class="step-title">
                                                <i class="bi bi-mortarboard text-danger me-2"></i>Educational Background
                                            </h4>
                                            <p class="step-subtitle">Your academic history</p>
                                        </div>
                                        <span class="badge bg-primary rounded-pill px-3 py-2">Step 4 of 6</span>
                                    </div>
                                    <hr class="step-divider">

                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label class="form-label">Educational Attainment <span class="text-muted">(optional)</span></label>
                                            <div class="form-icon">
                                                <i class="bi bi-trophy input-icon"></i>
                                                <input name="educ_attain" class="form-control" placeholder="e.g., College Graduate, High School Graduate">
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Course / Degree <span class="text-muted">(optional)</span></label>
                                            <div class="form-icon">
                                                <i class="bi bi-book input-icon"></i>
                                                <input name="course" class="form-control" placeholder="e.g., BSIT, BSBA">
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Year Graduated <span class="text-muted">(optional)</span></label>
                                            <div class="form-icon">
                                                <i class="bi bi-calendar input-icon"></i>
                                                <input type="number" name="grad_year" class="form-control" placeholder="e.g., 2020" min="1950" max="<?= date('Y') ?>">
                                            </div>
                                        </div>
                                    </div>

                                    <div class="mt-4 d-flex justify-content-between flex-wrap gap-2">
                                        <button type="button" class="btn btn-osmi-secondary prev-step">
                                            <i class="bi bi-arrow-left me-2"></i>Back
                                        </button>
                                        <button type="button" class="btn btn-osmi-primary next-step">
                                            Next <i class="bi bi-arrow-right ms-2"></i>
                                        </button>
                                    </div>
                                </div>

                                <!-- ==========================================
                                STEP 4: Employment History
                                ========================================== -->
                                <div class="step-content" id="step4" style="display:none;">
                                    <div class="d-flex justify-content-between align-items-center flex-wrap">
                                        <div>
                                            <h4 class="step-title">
                                                <i class="bi bi-briefcase text-danger me-2"></i>Employment History
                                            </h4>
                                            <p class="step-subtitle">Starting from your latest employment</p>
                                        </div>
                                        <span class="badge bg-primary rounded-pill px-3 py-2">Step 5 of 6</span>
                                    </div>
                                    <hr class="step-divider">

                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label class="form-label">Company <span class="text-muted">(optional)</span></label>
                                            <div class="form-icon">
                                                <i class="bi bi-building input-icon"></i>
                                                <input name="company" class="form-control" placeholder="Company name">
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Position <span class="text-muted">(optional)</span></label>
                                            <div class="form-icon">
                                                <i class="bi bi-briefcase input-icon"></i>
                                                <input name="last_pos" class="form-control" placeholder="Job title / position">
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">From / To <span class="text-muted">(optional)</span></label>
                                            <div class="form-icon">
                                                <i class="bi bi-calendar-range input-icon"></i>
                                                <input name="from_to" class="form-control" placeholder="e.g., Jan 2020 - Dec 2022">
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Reason For Leaving <span class="text-muted">(optional)</span></label>
                                            <div class="form-icon">
                                                <i class="bi bi-chat input-icon"></i>
                                                <textarea name="reason" class="form-control" rows="2" placeholder="Reason for leaving the company"></textarea>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="mt-4 d-flex justify-content-between flex-wrap gap-2">
                                        <button type="button" class="btn btn-osmi-secondary prev-step">
                                            <i class="bi bi-arrow-left me-2"></i>Back
                                        </button>
                                        <button type="button" class="btn btn-osmi-primary next-step">
                                            Next <i class="bi bi-arrow-right ms-2"></i>
                                        </button>
                                    </div>
                                </div>

                                <!-- ==========================================
                                STEP 5: Basic Requirements
                                ========================================== -->
                                <div class="step-content" id="step5" style="display:none;">
                                    <div class="d-flex justify-content-between align-items-center flex-wrap">
                                        <div>
                                            <h4 class="step-title">
                                                <i class="bi bi-files text-danger me-2"></i>Basic Requirements
                                            </h4>
                                            <p class="step-subtitle">Indicate which documents you have ready</p>
                                        </div>
                                        <span class="badge bg-primary rounded-pill px-3 py-2">Step 6 of 6</span>
                                    </div>
                                    <hr class="step-divider">
                                    
                                    <?php
                                    // Check if all docs are marked "Yes"
                                    $doc_fields = ['resume', 'psa', 'nbi', 'coe', 'training', 'diploma', 'ereg', 'valid_pass'];
                                    $all_yes = true;
                                    foreach ($doc_fields as $field) {
                                        if (($_POST[$field] ?? 'No') !== 'Yes') {
                                            $all_yes = false;
                                            break;
                                        }
                                    }
                                    ?>
                                    
                                    <?php if (!$all_yes): ?>
                                        <div class="alert alert-info border-0 rounded-4">
                                            <i class="bi bi-info-circle me-2"></i>
                                            Please indicate which documents you have ready to upload. 
                                            You can upload them later in your applicant portal.
                                        </div>
                                    <?php endif; ?>

                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label class="form-label">📄 Resume/CV <span class="required-asterisk">*</span></label>
                                            <select name="resume" class="form-select" required>
                                                <option value="Yes">✅ I have it ready</option>
                                                <option value="No">❌ I don't have it yet</option>
                                            </select>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">📋 PSA <span class="required-asterisk">*</span></label>
                                            <select name="psa" class="form-select" required>
                                                <option value="Yes">✅ I have it ready</option>
                                                <option value="No">❌ I don't have it yet</option>
                                            </select>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">🪪 NBI Clearance <span class="required-asterisk">*</span></label>
                                            <select name="nbi" class="form-select" required>
                                                <option value="Yes">✅ I have it ready</option>
                                                <option value="No">❌ I don't have it yet</option>
                                            </select>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">NBI Expiration <span class="text-muted">(optional)</span></label>
                                            <div class="form-icon">
                                                <i class="bi bi-calendar input-icon"></i>
                                                <input type="date" name="nbi_exp" class="form-control">
                                            </div>
                                            <div class="form-hint">Required only if you have NBI Clearance</div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">📋 Certificate of Employment <span class="required-asterisk">*</span></label>
                                            <select name="coe" class="form-select" required>
                                                <option value="Yes">✅ I have it ready</option>
                                                <option value="No">❌ I don't have it yet</option>
                                            </select>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">📚 Training Certificates <span class="required-asterisk">*</span></label>
                                            <select name="training" class="form-select" required>
                                                <option value="Yes">✅ I have it ready</option>
                                                <option value="No">❌ I don't have it yet</option>
                                            </select>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">🎓 Diploma & TOR <span class="required-asterisk">*</span></label>
                                            <select name="diploma" class="form-select" required>
                                                <option value="Yes">✅ I have it ready</option>
                                                <option value="No">❌ I don't have it yet</option>
                                            </select>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">📑 E-Registration & PEOS <span class="required-asterisk">*</span></label>
                                            <select name="ereg" class="form-select" required>
                                                <option value="Yes">✅ I have it ready</option>
                                                <option value="No">❌ I don't have it yet</option>
                                            </select>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">🛂 Valid Passport (2yrs validity) <span class="required-asterisk">*</span></label>
                                            <select name="valid_pass" class="form-select" required>
                                                <option value="Yes">✅ I have it ready</option>
                                                <option value="No">❌ I don't have it yet</option>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="mb-3 mt-3">
                                        <label class="form-label">How was your experience using our application form? <span class="text-muted">(optional)</span></label>
                                        <div class="form-icon">
                                            <i class="bi bi-chat-dots input-icon"></i>
                                            <textarea name="experience" class="form-control" rows="2" placeholder="Your feedback helps us improve..."></textarea>
                                        </div>
                                    </div>

                                    <div class="mt-4 d-flex justify-content-between flex-wrap gap-2">
                                        <button type="button" class="btn btn-osmi-secondary prev-step">
                                            <i class="bi bi-arrow-left me-2"></i>Back
                                        </button>
                                        <button type="submit" class="btn btn-osmi-danger" id="submitBtn">
                                            <i class="bi bi-send me-2"></i>Submit Application
                                        </button>
                                    </div>
                                </div>

                            </form>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- ==========================================
                FOOTER
                ========================================== -->
                <div class="text-center mt-3">
                    <small class="text-muted">
                        <i class="bi bi-shield-check me-1"></i>
                        Oriental Service Manpower Inc. &bull; DMW Licensed &bull; 
                        <span id="currentYear"></span>
                    </small>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // ==========================================
        // CURRENT YEAR
        // ==========================================
        document.getElementById('currentYear').textContent = new Date().getFullYear();

        // ==========================================
        // FILE PREVIEW WITH THUMBNAIL
        // ==========================================
        function previewFile(input) {
            const preview = document.getElementById('filePreview');
            const fileName = document.getElementById('fileNameDisplay');
            const thumbnail = document.getElementById('fileThumbnail');
            
            if (input.files && input.files[0]) {
                const file = input.files[0];
                fileName.textContent = file.name + ' (' + (file.size / 1024).toFixed(1) + ' KB)';
                preview.classList.add('show');
                
                // Show thumbnail
                const reader = new FileReader();
                reader.onload = function(e) {
                    thumbnail.src = e.target.result;
                    thumbnail.style.display = 'block';
                };
                reader.readAsDataURL(file);
            } else {
                fileName.textContent = 'No file selected';
                thumbnail.style.display = 'none';
                preview.classList.remove('show');
            }
        }

        // ==========================================
        // CONSENT TOGGLE (Read more/less)
        // ==========================================
        (function() {
            const consentText = document.getElementById('consentText');
            const toggleBtn = document.getElementById('consentToggleBtn');
            let expanded = false;

            if (consentText && toggleBtn) {
                // Initially, limit height
                consentText.style.maxHeight = '200px';
                consentText.style.overflow = 'hidden';

                toggleBtn.addEventListener('click', function() {
                    expanded = !expanded;
                    if (expanded) {
                        consentText.style.maxHeight = 'none';
                        toggleBtn.textContent = 'Read less';
                    } else {
                        consentText.style.maxHeight = '200px';
                        toggleBtn.textContent = 'Read more';
                    }
                });
            }
        })();

        // ==========================================
        // CONSENT VALIDATION
        // ==========================================
        function validateConsent() {
            const agreeRadio = document.getElementById('consentAgree');
            const errorDiv = document.getElementById('consentError');

            if (agreeRadio.checked) {
                goToStep(1);
                errorDiv.classList.remove('show');
            } else {
                errorDiv.textContent = 'You must select "I Agree" to continue with your application.';
                errorDiv.classList.add('show');
                // Highlight disagree option
                document.getElementById('consentDisagreeOption').classList.add('active-disagree');
                setTimeout(() => {
                    document.getElementById('consentDisagreeOption').classList.remove('active-disagree');
                }, 1500);
            }
        }

        // ==========================================
        // CONSENT RADIO BUTTON VISUAL FEEDBACK
        // ==========================================
        document.querySelectorAll('.consent-option input[type="radio"]').forEach(radio => {
            radio.addEventListener('change', function() {
                document.querySelectorAll('.consent-option').forEach(opt => {
                    opt.classList.remove('active-agree', 'active-disagree');
                });
                if (this.value === 'I Agree') {
                    document.getElementById('consentAgreeOption').classList.add('active-agree');
                    document.getElementById('consentError').classList.remove('show');
                } else {
                    document.getElementById('consentDisagreeOption').classList.add('active-disagree');
                }
            });
        });

        // ==========================================
        // AUTO-COMPUTE AGE
        // ==========================================
        function calculateAge() {
            const dobInput = document.getElementById('dob');
            const ageInput = document.getElementById('age');
            if (dobInput.value) {
                const birthDate = new Date(dobInput.value);
                const today = new Date();
                let age = today.getFullYear() - birthDate.getFullYear();
                const monthDiff = today.getMonth() - birthDate.getMonth();
                if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < birthDate.getDate())) {
                    age--;
                }
                ageInput.value = age >= 0 ? age : '';
            }
        }

        // ==========================================
        // STEP NAVIGATION
        // ==========================================
        let currentStep = 0;
        const totalSteps = 6;
        const stepLabels = ['Consent', 'Personal', 'Passport', 'Education', 'Employment', 'Requirements'];

        function goToStep(step) {
            // Hide all steps
            document.querySelectorAll('.step-content').forEach(el => {
                el.style.display = 'none';
            });
            
            // Show target step
            const target = document.getElementById('step' + step);
            if (target) {
                target.style.display = 'block';
                target.style.animation = 'none';
                target.offsetHeight; // trigger reflow
                target.style.animation = 'fadeSlideIn 0.4s ease forwards';
            }
            
            currentStep = step;
            updateProgress();
            updateMobileIndicator();
            // Scroll to top of the card body
            document.querySelector('.card-body-custom').scrollIntoView({ behavior: 'smooth', block: 'start' });
        }

        function updateProgress() {
            const items = document.querySelectorAll('.step-item');
            const fill = document.getElementById('stepLineFill');
            
            items.forEach((item, index) => {
                item.classList.remove('active', 'completed');
                if (index < currentStep) {
                    item.classList.add('completed');
                } else if (index === currentStep) {
                    item.classList.add('active');
                }
            });
            
            // Update line fill
            const percent = (currentStep / (totalSteps - 1)) * 100;
            fill.style.width = percent + '%';
        }

        function updateMobileIndicator() {
            document.getElementById('mobileStepCurrent').textContent = currentStep + 1;
            const percent = (currentStep / (totalSteps - 1)) * 100;
            document.getElementById('mobileProgressFill').style.width = percent + '%';
        }

        // ==========================================
        // NEXT / PREV BUTTONS
        // ==========================================
        document.querySelectorAll('.next-step').forEach(btn => {
            btn.addEventListener('click', function(e) {
                e.preventDefault();
                // Simple validation for required fields in current step
                const currentStepDiv = document.getElementById('step' + currentStep);
                const requiredFields = currentStepDiv.querySelectorAll('[required]');
                let valid = true;
                requiredFields.forEach(field => {
                    if (!field.value.trim()) {
                        field.classList.add('is-invalid');
                        valid = false;
                    } else {
                        field.classList.remove('is-invalid');
                    }
                });
                if (!valid) {
                    // Focus first invalid field
                    const firstInvalid = currentStepDiv.querySelector('.is-invalid');
                    if (firstInvalid) firstInvalid.focus();
                    return;
                }
                if (currentStep < totalSteps - 1) {
                    goToStep(currentStep + 1);
                }
            });
        });

        document.querySelectorAll('.prev-step').forEach(btn => {
            btn.addEventListener('click', function(e) {
                e.preventDefault();
                if (currentStep > 0) {
                    goToStep(currentStep - 1);
                }
            });
        });

        // ==========================================
        // STEP ITEM CLICK (progress bar navigation)
        // ==========================================
        document.querySelectorAll('.step-item').forEach((item, index) => {
            item.addEventListener('click', function() {
                // Allow going to previous steps and the immediate next step
                if (index <= currentStep + 1) {
                    goToStep(index);
                }
            });
        });

        // ==========================================
        // FORM SUBMIT – ENSURE CONSENT IS "I AGREE"
        // ==========================================
        document.getElementById('multiStepForm').addEventListener('submit', function(e) {
            const agreeRadio = document.getElementById('consentAgree');
            if (!agreeRadio.checked) {
                e.preventDefault();
                document.getElementById('consentError').textContent = 'You must agree to the Data Privacy Consent to submit your application.';
                document.getElementById('consentError').classList.add('show');
                goToStep(0);
                return false;
            }
            
            // Show loading spinner
            document.getElementById('loadingSpinner').classList.add('show');
            document.getElementById('submitBtn').disabled = true;
            document.getElementById('submitBtn').innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status"></span> Submitting...';
            
            return true;
        });

        // ==========================================
        // KEYBOARD SHORTCUTS
        // ==========================================
        document.addEventListener('keydown', function(e) {
            // Ctrl + Left Arrow = Previous Step
            if (e.ctrlKey && e.key === 'ArrowLeft') {
                e.preventDefault();
                const prevBtn = document.querySelector('.prev-step');
                if (prevBtn) prevBtn.click();
            }
            // Ctrl + Right Arrow = Next Step
            if (e.ctrlKey && e.key === 'ArrowRight') {
                e.preventDefault();
                const nextBtn = document.querySelector('.next-step');
                if (nextBtn) nextBtn.click();
            }
            // Ctrl + Enter = Submit (if on last step)
            if (e.ctrlKey && e.key === 'Enter') {
                const submitBtn = document.getElementById('submitBtn');
                if (submitBtn && submitBtn.offsetParent !== null) {
                    e.preventDefault();
                    submitBtn.click();
                }
            }
        });

        // ==========================================
        // INITIALIZE
        // ==========================================
        goToStep(0);
    </script>
</body>
</html>