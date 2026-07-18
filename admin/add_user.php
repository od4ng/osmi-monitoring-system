<?php
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

$conn = getConnection();

if (!isAdmin()) {
    header('Location: index.php');
    exit();
}

$error = '';
$success = '';

$edit_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$is_edit = ($edit_id > 0);
$user_data = null;

if ($is_edit) {
    $query = $conn->prepare("SELECT * FROM users WHERE id = ?");
    $query->bind_param('i', $edit_id);
    $query->execute();
    $result = $query->get_result();
    if ($result->num_rows > 0) {
        $user_data = $result->fetch_assoc();
    } else {
        header('Location: users.php');
        exit();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $full_name = trim($_POST['full_name'] ?? '');
    $role = $_POST['role'] ?? '';
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (empty($username) || empty($full_name) || empty($role)) {
        $error = "Username, Full Name, and Role are required.";
    } elseif ($is_edit) {
        $check = $conn->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
        $check->bind_param('si', $username, $edit_id);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            $error = "Username already exists.";
        } else {
            if (!empty($password)) {
                if (!validatePasswordStrength($password, $strength_error)) {
                    $error = $strength_error;
                } elseif ($password !== $confirm) {
                    $error = "Passwords do not match.";
                } else {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $update = $conn->prepare("UPDATE users SET username = ?, full_name = ?, role = ?, password_hash = ? WHERE id = ?");
                    $update->bind_param('ssssi', $username, $full_name, $role, $hash, $edit_id);
                }
            } else {
                $update = $conn->prepare("UPDATE users SET username = ?, full_name = ?, role = ? WHERE id = ?");
                $update->bind_param('sssi', $username, $full_name, $role, $edit_id);
            }
            if (isset($update) && $update->execute()) {
                logAudit($_SESSION['user_id'], 'UPDATE', 'users', $edit_id, "Updated user: $username ($role)");
                $success = "User updated successfully!";
                $query = $conn->prepare("SELECT * FROM users WHERE id = ?");
                $query->bind_param('i', $edit_id);
                $query->execute();
                $user_data = $query->get_result()->fetch_assoc();
            } elseif (!isset($update)) {
            } else {
                $error = "Error updating user: " . $conn->error;
            }
        }
    } else {
        $check = $conn->prepare("SELECT id FROM users WHERE username = ?");
        $check->bind_param('s', $username);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            $error = "Username already exists.";
        } elseif (!validatePasswordStrength($password, $strength_error)) {
            $error = $strength_error;
        } elseif ($password !== $confirm) {
            $error = "Passwords do not match.";
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $insert = $conn->prepare("INSERT INTO users (username, password_hash, full_name, role) VALUES (?, ?, ?, ?)");
            $insert->bind_param('ssss', $username, $hash, $full_name, $role);
            if ($insert->execute()) {
                $new_id = $conn->insert_id;
                logAudit($_SESSION['user_id'], 'INSERT', 'users', $new_id, "Added new user: $username ($role)");
                $success = "User created successfully!";
                header('Refresh: 2; url=users.php');
            } else {
                $error = "Database error: " . $conn->error;
            }
        }
    }
}

$roles = ['admin' => 'Admin (Full Access)', 'hr' => 'HR Staff (Limited Access)'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $is_edit ? 'Edit' : 'Add' ?> Staff User - OSMI</title>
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
           PAGE HEADER
           ========================================================== */
        .page-header {
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-lg);
            padding: 24px 28px;
            margin-bottom: 28px;
            box-shadow: var(--shadow-sm);
        }

        .page-header h2 {
            font-weight: 800;
            color: var(--osmi-gray-800);
            margin: 0;
            letter-spacing: -0.3px;
            font-size: 1.5rem;
        }

        .page-header h2 .icon-wrapper {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 36px;
            height: 36px;
            background: rgba(201, 34, 44, 0.08);
            border-radius: 10px;
            margin-right: 12px;
            color: var(--osmi-red);
            font-size: 1.2rem;
        }

        .page-header .subtitle {
            color: var(--osmi-gray-500);
            font-size: 0.9rem;
            margin: 4px 0 0 48px;
            font-weight: 400;
        }

        @media (max-width: 768px) {
            .page-header {
                padding: 18px 20px;
            }
            .page-header h2 {
                font-size: 1.2rem;
            }
            .page-header .subtitle {
                margin-left: 0;
            }
        }

        /* ==========================================================
           CARDS (Light)
           ========================================================== */
        .card-light {
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-lg);
            overflow: hidden;
            box-shadow: var(--shadow-sm);
            transition: box-shadow 0.3s, border-color 0.3s;
        }

        .card-light:hover {
            box-shadow: var(--shadow-md);
            border-color: var(--osmi-gray-300);
        }

        .card-header-light {
            padding: 16px 24px;
            border-bottom: 1px solid var(--osmi-gray-200);
            font-weight: 700;
            font-size: 0.85rem;
            color: var(--osmi-gray-700);
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: var(--osmi-gray-50);
        }

        .card-header-light .header-icon {
            color: var(--osmi-red);
            margin-right: 10px;
        }

        .card-body-light {
            padding: 24px;
        }

        @media (max-width: 576px) {
            .card-header-light {
                padding: 12px 16px;
                font-size: 0.8rem;
                flex-wrap: wrap;
                gap: 6px;
            }
            .card-body-light {
                padding: 16px;
            }
        }

        /* ==========================================================
           FORM ELEMENTS (Light)
           ========================================================== */
        .form-label {
            font-weight: 600;
            font-size: 0.78rem;
            color: var(--osmi-gray-700);
            margin-bottom: 4px;
            letter-spacing: 0.2px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .form-label .required {
            color: var(--osmi-red);
            font-weight: 700;
        }

        .form-control, .form-select {
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-md);
            padding: 10px 14px;
            font-size: 0.9rem;
            color: var(--osmi-gray-800);
            transition: all var(--transition);
        }

        .form-control::placeholder {
            color: var(--osmi-gray-400);
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--osmi-blue);
            box-shadow: 0 0 0 4px rgba(10, 43, 94, 0.08);
            background: #ffffff;
            color: var(--osmi-gray-800);
        }

        .form-control.is-invalid {
            border-color: var(--osmi-red);
            box-shadow: 0 0 0 4px rgba(201, 34, 44, 0.08);
        }

        .form-control.is-valid {
            border-color: #059669;
            box-shadow: 0 0 0 4px rgba(5, 150, 105, 0.08);
        }

        .form-text {
            color: var(--osmi-gray-500);
            font-size: 0.7rem;
            margin-top: 4px;
        }

        .input-group-light {
            display: flex;
            align-items: stretch;
        }

        .input-group-light .form-control {
            border-radius: var(--radius-md) 0 0 var(--radius-md);
            border-right: none;
        }

        .input-group-light .btn-toggle-password {
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            border-radius: 0 var(--radius-md) var(--radius-md) 0;
            color: var(--osmi-gray-500);
            padding: 0 14px;
            transition: all var(--transition);
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .input-group-light .btn-toggle-password:hover {
            background: var(--osmi-gray-50);
            color: var(--osmi-gray-700);
        }

        .input-group-light .btn-toggle-password:focus {
            outline: none;
        }

        /* Password strength */
        .password-strength {
            display: flex;
            gap: 4px;
            margin-top: 6px;
        }

        .password-strength .strength-bar {
            flex: 1;
            height: 4px;
            border-radius: 4px;
            background: var(--osmi-gray-200);
            transition: background 0.3s;
        }

        .password-strength .strength-bar.active.weak { background: var(--osmi-red); }
        .password-strength .strength-bar.active.fair { background: #f59e0b; }
        .password-strength .strength-bar.active.good { background: var(--osmi-blue); }
        .password-strength .strength-bar.active.strong { background: #059669; }

        .password-strength-text {
            font-size: 0.65rem;
            color: var(--osmi-gray-500);
            margin-top: 4px;
        }

        .password-match {
            font-size: 0.7rem;
            margin-top: 4px;
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .password-match.match {
            color: #059669;
        }

        .password-match.no-match {
            color: var(--osmi-red);
        }

        /* ==========================================================
           BUTTONS (OSMI)
           ========================================================== */
        .btn {
            border-radius: var(--radius-md);
            font-weight: 600;
            transition: all var(--transition);
            padding: 10px 24px;
            font-size: 0.85rem;
            letter-spacing: 0.2px;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-primary {
            background: var(--osmi-red);
            border: none;
            color: #fff;
            box-shadow: 0 4px 16px rgba(201, 34, 44, 0.15);
        }

        .btn-primary:hover {
            background: var(--osmi-red-dark);
            transform: translateY(-2px);
            box-shadow: 0 6px 24px rgba(201, 34, 44, 0.25);
            color: #fff;
        }

        .btn-primary:active {
            transform: translateY(0);
        }

        .btn-secondary {
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            color: var(--osmi-gray-600);
        }

        .btn-secondary:hover {
            background: var(--osmi-gray-50);
            border-color: var(--osmi-gray-300);
            color: var(--osmi-gray-800);
            transform: translateY(-1px);
        }

        .btn-sm {
            padding: 6px 16px;
            font-size: 0.75rem;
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
        }

        .btn-back:hover {
            background: var(--osmi-gray-50);
            border-color: var(--osmi-gray-300);
            color: var(--osmi-gray-700);
            transform: translateX(-3px);
            text-decoration: none;
        }

        /* ==========================================================
           ALERTS (Light)
           ========================================================== */
        .alert-light {
            border-radius: var(--radius-md);
            border: 1px solid var(--osmi-gray-200);
            padding: 16px 20px;
            background: #ffffff;
            border-left: 4px solid transparent;
            box-shadow: var(--shadow-sm);
        }

        .alert-light.alert-success {
            border-left-color: #059669;
            background: #ecfdf5;
        }

        .alert-light.alert-success .alert-icon {
            color: #059669;
        }

        .alert-light.alert-danger {
            border-left-color: var(--osmi-red);
            background: #fef2f2;
        }

        .alert-light.alert-danger .alert-icon {
            color: var(--osmi-red);
        }

        .alert-light .alert-title {
            color: var(--osmi-gray-800);
            font-weight: 600;
            margin: 0;
        }

        .alert-light .alert-message {
            color: var(--osmi-gray-600);
            font-size: 0.85rem;
            margin: 0;
        }

        .alert-light .alert-actions {
            margin-top: 12px;
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        /* ==========================================================
           PERMISSIONS TABLE (Light)
           ========================================================== */
        .permissions-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.85rem;
        }

        .permissions-table th {
            background: var(--osmi-gray-50);
            color: var(--osmi-gray-600);
            font-weight: 700;
            font-size: 0.7rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 12px 16px;
            border-bottom: 2px solid var(--osmi-gray-200);
            text-align: left;
        }

        .permissions-table td {
            padding: 12px 16px;
            border-bottom: 1px solid var(--osmi-gray-100);
            color: var(--osmi-gray-600);
            vertical-align: middle;
        }

        .permissions-table tbody tr:hover {
            background: var(--osmi-gray-50);
        }

        .permissions-table tbody tr:last-child td {
            border-bottom: none;
        }

        .permissions-table .role-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 3px 12px;
            border-radius: 30px;
            font-weight: 700;
            font-size: 0.7rem;
            text-transform: uppercase;
        }

        .role-badge.admin {
            background: rgba(201, 34, 44, 0.08);
            color: var(--osmi-red);
        }

        .role-badge.hr {
            background: rgba(10, 43, 94, 0.08);
            color: var(--osmi-blue);
        }

        .permissions-table .permission-icon {
            font-size: 1.1rem;
        }

        .permissions-table .permission-icon.allowed {
            color: #059669;
        }

        .permissions-table .permission-icon.denied {
            color: var(--osmi-gray-300);
        }

        .permissions-footer {
            padding: 12px 24px;
            border-top: 1px solid var(--osmi-gray-200);
            background: var(--osmi-gray-50);
            border-radius: 0 0 var(--radius-lg) var(--radius-lg);
            display: flex;
            align-items: center;
            gap: 16px;
            flex-wrap: wrap;
        }

        .permissions-footer .legend-item {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 0.75rem;
            color: var(--osmi-gray-500);
        }

        .permissions-footer .legend-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            display: inline-block;
        }

        .legend-dot.allowed { background: #059669; }
        .legend-dot.denied { background: var(--osmi-gray-300); }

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
           ANIMATIONS
           ========================================================== */
        @keyframes fadeSlideUp {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .animate-fade-in {
            animation: fadeSlideUp 0.5s ease forwards;
        }
        .animate-fade-in-d1 {
            animation-delay: 0.08s;
            opacity: 0;
        }

        /* ==========================================================
           RESPONSIVE HELPERS
           ========================================================== */
        @media (max-width: 768px) {
            .permissions-table {
                font-size: 0.75rem;
            }
            .permissions-table th,
            .permissions-table td {
                padding: 8px 10px;
            }
            .permissions-footer {
                padding: 10px 16px;
                flex-direction: column;
                align-items: flex-start;
                gap: 6px;
            }
        }

        @media (max-width: 480px) {
            .page-header h2 .icon-wrapper {
                width: 28px;
                height: 28px;
                font-size: 0.9rem;
                margin-right: 8px;
            }
            .btn {
                padding: 8px 14px;
                font-size: 0.8rem;
            }
            .permissions-table {
                font-size: 0.65rem;
            }
            .permissions-table th,
            .permissions-table td {
                padding: 6px 8px;
            }
        }
    </style>
</head>
<body>
    <?php include 'includes/sidebar.php'; ?>
    <?php include 'includes/topbar.php'; ?>

    <div class="main-content">
        <!-- Mobile top row -->
        <div class="d-flex justify-content-between align-items-center mb-3 d-lg-none">
            <button class="hamburger-toggle" onclick="toggleSidebar()">
                <i class="bi bi-list"></i>
            </button>
            <h5 class="mb-0 fw-bold text-osmi-gray-800"><?= $is_edit ? 'Edit' : 'Add' ?> Staff</h5>
            <a href="users.php" class="btn-back"><i class="bi bi-arrow-left"></i> Back</a>
        </div>

        <!-- Page Header -->
        <div class="page-header animate-fade-in">
            <div class="row align-items-center">
                <div class="col-md-7">
                    <h2>
                        <span class="icon-wrapper">
                            <i class="bi <?= $is_edit ? 'bi-pencil-square' : 'bi-person-plus' ?>"></i>
                        </span>
                        <?= $is_edit ? 'Edit Staff User' : 'Add New Staff User' ?>
                    </h2>
                    <p class="subtitle">
                        <?= $is_edit ? 'Update user details and permissions.' : 'Create a new user account with role-based access.' ?>
                    </p>
                </div>
                <div class="col-md-5 mt-2 mt-md-0 text-md-end">
                    <a href="users.php" class="btn-back d-none d-sm-inline-flex">
                        <i class="bi bi-arrow-left"></i> Back to Users
                    </a>
                </div>
            </div>
        </div>

        <div class="row justify-content-center">
            <div class="col-lg-8">
                <!-- Main Form Card -->
                <div class="card-light animate-fade-in animate-fade-in-d1">
                    <div class="card-header-light">
                        <span>
                            <i class="bi bi-person-badge header-icon"></i> User Information
                        </span>
                        <span class="badge" style="background: var(--osmi-red); color: #fff; font-weight: 600; padding: 4px 14px;">
                            Admin Only
                        </span>
                    </div>
                    <div class="card-body-light">
                        <?php if ($success): ?>
                            <div class="alert-light alert-success">
                                <div class="d-flex align-items-start gap-3">
                                    <i class="bi bi-check-circle-fill fs-4 alert-icon"></i>
                                    <div>
                                        <h6 class="alert-title"><?= $success ?></h6>
                                        <p class="alert-message">The user has been <?= $is_edit ? 'updated' : 'created' ?> successfully.</p>
                                    </div>
                                </div>
                                <div class="alert-actions">
                                    <a href="users.php" class="btn btn-primary btn-sm">View All Users</a>
                                    <?php if (!$is_edit): ?>
                                        <a href="add_user.php" class="btn btn-secondary btn-sm">Add Another</a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <?php if ($error): ?>
                            <div class="alert-light alert-danger">
                                <div class="d-flex align-items-start gap-3">
                                    <i class="bi bi-exclamation-triangle-fill fs-4 alert-icon"></i>
                                    <div>
                                        <h6 class="alert-title">Error</h6>
                                        <p class="alert-message"><?= $error ?></p>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <?php if (!$success): ?>
                            <form method="POST" id="userForm" novalidate>
                                <div class="row g-4">
                                    <!-- Username -->
                                    <div class="col-md-6">
                                        <label class="form-label">
                                            <i class="bi bi-person"></i> Username <span class="required">*</span>
                                        </label>
                                        <input type="text" name="username" class="form-control" 
                                               value="<?= htmlspecialchars($user_data['username'] ?? '') ?>" 
                                               placeholder="Enter username" required>
                                    </div>

                                    <!-- Full Name -->
                                    <div class="col-md-6">
                                        <label class="form-label">
                                            <i class="bi bi-person-badge"></i> Full Name <span class="required">*</span>
                                        </label>
                                        <input type="text" name="full_name" class="form-control" 
                                               value="<?= htmlspecialchars($user_data['full_name'] ?? '') ?>" 
                                               placeholder="Enter full name" required>
                                    </div>

                                    <!-- Role -->
                                    <div class="col-md-6">
                                        <label class="form-label">
                                            <i class="bi bi-shield-lock"></i> Role <span class="required">*</span>
                                        </label>
                                        <select name="role" class="form-select" required>
                                            <option value="">Select Role</option>
                                            <option value="admin" <?= ($user_data['role'] ?? '') == 'admin' ? 'selected' : '' ?>>Admin (Full Access)</option>
                                            <option value="hr" <?= ($user_data['role'] ?? '') == 'hr' ? 'selected' : '' ?>>HR Staff (Limited Access)</option>
                                        </select>
                                    </div>

                                    <!-- Password -->
                                    <div class="col-md-6">
                                        <label class="form-label">
                                            <i class="bi bi-key"></i>
                                            <?= $is_edit ? 'New Password' : 'Password <span class="required">*</span>' ?>
                                            <?php if ($is_edit): ?>
                                                <span class="text-muted" style="font-weight:400; font-size:0.7rem; margin-left:4px;">(leave blank to keep current)</span>
                                            <?php endif; ?>
                                        </label>
                                        <div class="input-group-light">
                                            <input type="password" name="password" class="form-control" id="passwordInput" 
                                                   <?= $is_edit ? '' : 'required' ?> 
                                                   placeholder="<?= $is_edit ? 'Optional' : 'Required' ?>"
                                                   autocomplete="new-password">
                                            <button type="button" class="btn-toggle-password" onclick="togglePassword('passwordInput', 'toggleIcon')" tabindex="-1">
                                                <i class="bi bi-eye" id="toggleIcon"></i>
                                            </button>
                                        </div>
                                        <!-- Password strength indicator -->
                                        <div class="password-strength" id="passwordStrength">
                                            <span class="strength-bar" data-index="0"></span>
                                            <span class="strength-bar" data-index="1"></span>
                                            <span class="strength-bar" data-index="2"></span>
                                            <span class="strength-bar" data-index="3"></span>
                                        </div>
                                        <div class="password-strength-text" id="passwordStrengthText"></div>
                                    </div>

                                    <!-- Confirm Password -->
                                    <div class="col-md-6">
                                        <label class="form-label">
                                            <i class="bi bi-check-circle"></i> Confirm Password
                                            <?= !$is_edit ? '<span class="required">*</span>' : '' ?>
                                        </label>
                                        <input type="password" name="confirm_password" class="form-control" id="confirmPasswordInput" 
                                               <?= $is_edit ? '' : 'required' ?> 
                                               placeholder="Re-enter password"
                                               autocomplete="new-password">
                                        <div class="password-match" id="passwordMatch"></div>
                                    </div>

                                    <!-- Submit -->
                                    <div class="col-12 mt-3">
                                        <hr style="border-color: var(--osmi-gray-200); opacity: 0.5;">
                                        <div class="d-flex gap-3 flex-wrap">
                                            <button type="submit" class="btn btn-primary" id="submitBtn">
                                                <i class="bi bi-save"></i> <?= $is_edit ? 'Update User' : 'Create User' ?>
                                            </button>
                                            <a href="users.php" class="btn btn-secondary">Cancel</a>
                                        </div>
                                    </div>
                                </div>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Role Permissions Table -->
                <div class="card-light mt-4 animate-fade-in animate-fade-in-d1">
                    <div class="card-header-light">
                        <span>
                            <i class="bi bi-info-circle header-icon"></i> Role Permissions
                        </span>
                        <span class="badge" style="background: var(--osmi-gray-100); color: var(--osmi-gray-600); font-weight: 500; padding: 4px 14px;">
                            <i class="bi bi-shield-check me-1"></i> Access Control
                        </span>
                    </div>
                    <div class="card-body-light p-0">
                        <div class="table-responsive">
                            <table class="permissions-table">
                                <thead>
                                    <tr>
                                        <th style="width: 25%;">Role</th>
                                        <th style="text-align: center;">View</th>
                                        <th style="text-align: center;">Update</th>
                                        <th style="text-align: center;">Manage Docs</th>
                                        <th style="text-align: center;">Add Users</th>
                                        <th style="text-align: center;">Delete</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td>
                                            <span class="role-badge admin">
                                                <i class="bi bi-shield-fill-check"></i> Admin
                                            </span>
                                        </td>
                                        <td style="text-align: center;"><i class="bi bi-check-circle-fill permission-icon allowed"></i></td>
                                        <td style="text-align: center;"><i class="bi bi-check-circle-fill permission-icon allowed"></i></td>
                                        <td style="text-align: center;"><i class="bi bi-check-circle-fill permission-icon allowed"></i></td>
                                        <td style="text-align: center;"><i class="bi bi-check-circle-fill permission-icon allowed"></i></td>
                                        <td style="text-align: center;"><i class="bi bi-check-circle-fill permission-icon allowed"></i></td>
                                    </tr>
                                    <tr>
                                        <td>
                                            <span class="role-badge hr">
                                                <i class="bi bi-person-badge"></i> HR Staff
                                            </span>
                                        </td>
                                        <td style="text-align: center;"><i class="bi bi-check-circle-fill permission-icon allowed"></i></td>
                                        <td style="text-align: center;"><i class="bi bi-check-circle-fill permission-icon allowed"></i></td>
                                        <td style="text-align: center;"><i class="bi bi-check-circle-fill permission-icon allowed"></i></td>
                                        <td style="text-align: center;"><i class="bi bi-x-circle-fill permission-icon denied"></i></td>
                                        <td style="text-align: center;"><i class="bi bi-x-circle-fill permission-icon denied"></i></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div class="permissions-footer">
                            <span class="legend-item">
                                <span class="legend-dot allowed"></span> Allowed
                            </span>
                            <span class="legend-item">
                                <span class="legend-dot denied"></span> Denied
                            </span>
                            <span class="legend-item" style="margin-left: auto;">
                                <i class="bi bi-shield-check me-1"></i>
                                <strong>Admin</strong> = Full access &nbsp;|&nbsp; <strong>HR</strong> = View/Update only
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // ==========================================================
        // TOGGLE PASSWORD VISIBILITY
        // ==========================================================
        function togglePassword(inputId, iconId) {
            const input = document.getElementById(inputId);
            const icon = document.getElementById(iconId);
            if (input.type === 'password') {
                input.type = 'text';
                icon.classList.replace('bi-eye', 'bi-eye-slash');
            } else {
                input.type = 'password';
                icon.classList.replace('bi-eye-slash', 'bi-eye');
            }
        }

        // ==========================================================
        // PASSWORD STRENGTH INDICATOR
        // ==========================================================
        const passwordInput = document.getElementById('passwordInput');

        if (passwordInput) {
            passwordInput.addEventListener('input', function() {
                const password = this.value;
                const bars = document.querySelectorAll('.strength-bar');
                const textEl = document.getElementById('passwordStrengthText');

                if (!password) {
                    bars.forEach(bar => bar.className = 'strength-bar');
                    if (textEl) textEl.textContent = '';
                    return;
                }

                let score = 0;
                if (password.length >= 8) score++;
                if (/[a-z]/.test(password) && /[A-Z]/.test(password)) score++;
                if (/\d/.test(password)) score++;
                if (/[^a-zA-Z0-9]/.test(password)) score++;

                const levels = ['', 'Weak', 'Fair', 'Good', 'Strong'];
                const classes = ['', 'weak', 'fair', 'good', 'strong'];

                bars.forEach((bar, index) => {
                    if (index < score) {
                        bar.className = 'strength-bar active ' + classes[score];
                    } else {
                        bar.className = 'strength-bar';
                    }
                });

                if (textEl) {
                    textEl.textContent = score > 0 ? 'Strength: ' + levels[score] : '';
                }
            });
        }

        // ==========================================================
        // PASSWORD MATCH CHECK
        // ==========================================================
        const confirmInput = document.getElementById('confirmPasswordInput');

        if (confirmInput) {
            confirmInput.addEventListener('input', function() {
                const pass = document.getElementById('passwordInput').value;
                const matchDiv = document.getElementById('passwordMatch');

                if (!this.value) {
                    matchDiv.className = 'password-match';
                    matchDiv.innerHTML = '';
                    return;
                }

                if (this.value === pass) {
                    matchDiv.className = 'password-match match';
                    matchDiv.innerHTML = '<i class="bi bi-check-circle"></i> Passwords match';
                } else {
                    matchDiv.className = 'password-match no-match';
                    matchDiv.innerHTML = '<i class="bi bi-x-circle"></i> Passwords do not match';
                }
            });
        }

        // ==========================================================
        // SIDEBAR TOGGLE (uses sidebar's toggleSidebar function)
        // ==========================================================
        // The sidebar has its own toggleSidebar() function
        // We'll just make sure the hamburger calls it

        // ==========================================================
        // AUTO-CLOSE SIDEBAR ON OUTSIDE CLICK (mobile)
        // ==========================================================
        document.addEventListener('click', function(event) {
            const sidebar = document.getElementById('appSidebar');
            const toggle = document.querySelector('.hamburger-toggle');
            if (window.innerWidth <= 992) {
                if (sidebar && toggle && !sidebar.contains(event.target) && !toggle.contains(event.target)) {
                    if (typeof closeSidebar === 'function') {
                        closeSidebar();
                    }
                }
            }
        });

        // ==========================================================
        // AUTO-DISMISS ALERTS
        // ==========================================================
        document.addEventListener('DOMContentLoaded', function() {
            const alerts = document.querySelectorAll('.alert-light');
            alerts.forEach(alert => {
                setTimeout(() => {
                    alert.style.transition = 'opacity 0.5s ease';
                    alert.style.opacity = '0';
                    setTimeout(() => { alert.style.display = 'none'; }, 500);
                }, 8000);
            });
        });
    </script>
</body>
</html>