<?php
// ==========================================
// INCLUDES
// ==========================================
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

// Only Admin can access
if (!isAdmin()) {
    header('Location: index.php');
    exit();
}

$conn = getConnection();

// ==========================================
// HANDLE DELETE USER (with prepared statement)
// ==========================================
if (isset($_GET['delete']) && isAdmin()) {
    $user_id = intval($_GET['delete']);
    if ($user_id == $_SESSION['user_id']) {
        $_SESSION['error_msg'] = "You cannot delete your own account!";
    } else {
        $delete = $conn->prepare("DELETE FROM users WHERE id = ?");
        $delete->bind_param('i', $user_id);
        if ($delete->execute()) {
            logAudit($_SESSION['user_id'], 'DELETE', 'users', $user_id, "Deleted user ID: $user_id");
            $_SESSION['success_msg'] = "User deleted successfully!";
        } else {
            $_SESSION['error_msg'] = "Error deleting user: " . $conn->error;
        }
    }
    header("Location: users.php");
    exit();
}

// ==========================================
// FETCH ALL USERS (with prepared statement)
// ==========================================
$users_query = $conn->prepare("SELECT * FROM users ORDER BY id ASC");
$users_query->execute();
$users = $users_query->get_result();
$total_users = $users->num_rows;

// ==========================================
// FETCH ROLE STATS
// ==========================================
$role_stats = [];
$role_query = $conn->query("SELECT role, COUNT(*) as count FROM users GROUP BY role");
while ($row = $role_query->fetch_assoc()) {
    $role_stats[$row['role']] = $row['count'];
}

// ==========================================
// GET SUCCESS/ERROR MESSAGES FROM SESSION
// ==========================================
$success_msg = $_SESSION['success_msg'] ?? '';
$error_msg = $_SESSION['error_msg'] ?? '';
unset($_SESSION['success_msg'], $_SESSION['error_msg']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Management - OSMI</title>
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
            padding: 20px 28px 30px;
            min-height: calc(100vh - 64px);
            transition: margin-left 0.35s cubic-bezier(0.16, 1, 0.3, 1);
        }

        @media (max-width: 992px) {
            .main-content { margin-left: 0; padding: 14px; }
        }
        @media (max-width: 576px) {
            .main-content { padding: 10px; }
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
           ROLE STATS - LIGHT
           ========================================================== */
        .role-stats {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin-bottom: 14px;
        }
        .role-stat-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 12px;
            border-radius: 30px;
            font-size: 0.65rem;
            font-weight: 600;
            background: #ffffff;
            color: var(--osmi-gray-600);
            border: 1px solid var(--osmi-gray-200);
            box-shadow: var(--shadow-sm);
            transition: border-color 0.3s, box-shadow 0.3s;
        }
        .role-stat-badge:hover {
            border-color: var(--osmi-gray-300);
            box-shadow: var(--shadow-md);
        }
        .role-stat-badge .stat-count {
            font-weight: 800;
            color: var(--osmi-gray-800);
        }
        .role-stat-badge .stat-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            display: inline-block;
            flex-shrink: 0;
        }
        .role-stat-badge .stat-dot.admin { background: #dc2626; }
        .role-stat-badge .stat-dot.recruitment { background: #2563eb; }
        .role-stat-badge .stat-dot.documentation { background: #059669; }
        .role-stat-badge .stat-dot.processing { background: #f59e0b; }
        .role-stat-badge .stat-dot.management { background: #7c3aed; }
        .role-stat-badge .stat-dot.staff { background: var(--osmi-gray-400); }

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
            padding: 0;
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
            letter-spacing: 0.4px;
            padding: 8px 14px;
            border-bottom: 2px solid var(--osmi-gray-200);
            white-space: nowrap;
            position: sticky;
            top: 0;
            z-index: 5;
        }

        .table-light-premium tbody td {
            padding: 8px 14px;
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

        .table-light-premium .user-avatar-sm {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--osmi-blue), var(--osmi-blue-light));
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 0.65rem;
            flex-shrink: 0;
            border: 1px solid var(--osmi-gray-200);
        }

        /* ==========================================================
           ROLE BADGE - LIGHT
           ========================================================== */
        .badge-role {
            font-weight: 600;
            padding: 2px 12px;
            border-radius: 30px;
            font-size: 0.55rem;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            display: inline-block;
        }
        .badge-role.admin { background: rgba(220, 38, 38, 0.1); color: #dc2626; }
        .badge-role.recruitment { background: rgba(37, 99, 235, 0.1); color: #2563eb; }
        .badge-role.documentation { background: rgba(5, 150, 105, 0.1); color: #059669; }
        .badge-role.processing { background: rgba(245, 158, 11, 0.1); color: #d97706; }
        .badge-role.management { background: rgba(124, 58, 237, 0.1); color: #7c3aed; }
        .badge-role.staff { background: var(--osmi-gray-100); color: var(--osmi-gray-500); }

        /* ==========================================================
           BUTTONS - LIGHT
           ========================================================== */
        .btn {
            border-radius: var(--radius-md);
            font-weight: 600;
            transition: all var(--transition);
            padding: 5px 14px;
            font-size: 0.7rem;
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

        .btn-primary {
            background: var(--osmi-blue);
            border: none;
            color: #fff;
            box-shadow: 0 4px 12px rgba(10, 43, 94, 0.15);
        }
        .btn-primary:hover { background: var(--osmi-blue-light); color: #fff; }

        .btn-danger {
            background: #dc2626;
            border: none;
            color: #fff;
            box-shadow: 0 4px 12px rgba(220, 38, 38, 0.15);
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
            font-size: 0.6rem;
            border-radius: var(--radius-md);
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
        .alert-light .alert-icon { font-size: 0.9rem; }
        .alert-light.alert-success .alert-icon { color: #059669; }
        .alert-light.alert-danger .alert-icon { color: var(--osmi-red); }

        /* ==========================================================
           EMPTY STATE
           ========================================================== */
        .empty-state i {
            color: var(--osmi-gray-300);
            font-size: 2.5rem;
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
            from { opacity: 0; transform: translateY(12px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .animate-fade-in { animation: fadeSlideUp 0.4s ease forwards; }
        .animate-fade-in-d1 { animation-delay: 0.06s; opacity: 0; }
        .animate-fade-in-d2 { animation-delay: 0.12s; opacity: 0; }

        /* ==========================================================
           RESPONSIVE
           ========================================================== */
        @media (max-width: 992px) {
            .page-header { flex-direction: column; align-items: stretch; }
            .page-header h2 { font-size: 1.1rem; }
            .card-header-light { padding: 8px 12px; }
            .table-light-premium thead th { font-size: 0.5rem; padding: 6px 8px; }
            .table-light-premium tbody td { padding: 6px 8px; font-size: 0.7rem; }
            .role-stats { gap: 4px; }
            .role-stat-badge { font-size: 0.55rem; padding: 3px 8px; }
        }

        @media (max-width: 768px) {
            .main-content { padding: 10px; }
            .page-header .subtitle { font-size: 0.7rem; }
            .table-light-premium thead th { font-size: 0.45rem; padding: 4px 6px; }
            .table-light-premium tbody td { font-size: 0.65rem; padding: 4px 6px; }
            .btn { font-size: 0.6rem; padding: 4px 10px; }
            .back-to-top { bottom: 16px; right: 16px; width: 32px; height: 32px; font-size: 0.8rem; }
        }

        @media (max-width: 480px) {
            .main-content { padding: 6px; }
            .page-header h2 { font-size: 0.95rem; }
            .role-stat-badge { font-size: 0.45rem; padding: 2px 6px; }
            .role-stat-badge .stat-dot { width: 6px; height: 6px; }
            .table-light-premium thead th { font-size: 0.4rem; padding: 3px 4px; }
            .table-light-premium tbody td { font-size: 0.55rem; padding: 3px 4px; }
            .btn-sm { font-size: 0.5rem; padding: 2px 6px; }
            .user-avatar-sm { width: 22px; height: 22px; font-size: 0.5rem; }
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
            <h5 class="mb-0 fw-bold text-osmi-gray-800" style="font-size:0.9rem;">User Management</h5>
            <div></div>
        </div>

        <!-- ========================================== -->
        <!-- PAGE HEADER -->
        <!-- ========================================== -->
        <div class="page-header animate-fade-in">
            <div>
                <h2><i class="bi bi-people me-2"></i>User Management</h2>
                <p class="subtitle">Manage admin and staff accounts for the OSMI system.</p>
            </div>
            <div class="header-actions">
                <span class="header-badge">
                    <i class="bi bi-person"></i>
                    <span class="badge-count"><?= $total_users ?></span>
                    <span style="color: var(--osmi-gray-500);">Users</span>
                </span>
                <a href="add_user.php" class="btn btn-success btn-sm">
                    <i class="bi bi-person-plus"></i> Add User
                </a>
                <a href="index.php" class="btn-back d-none d-sm-inline-flex">
                    <i class="bi bi-arrow-left"></i> Back
                </a>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- ROLE STATS -->
        <!-- ========================================== -->
        <div class="role-stats animate-fade-in animate-fade-in-d1">
            <?php
            $role_labels = [
                'admin' => ['label' => 'Admin', 'dot' => 'admin'],
                'recruitment' => ['label' => 'Recruitment', 'dot' => 'recruitment'],
                'documentation' => ['label' => 'Documentation', 'dot' => 'documentation'],
                'processing' => ['label' => 'Processing', 'dot' => 'processing'],
                'management' => ['label' => 'Management', 'dot' => 'management'],
                'staff' => ['label' => 'Staff', 'dot' => 'staff']
            ];
            foreach ($role_labels as $key => $info):
                $count = $role_stats[$key] ?? 0;
            ?>
                <span class="role-stat-badge">
                    <span class="stat-dot <?= $info['dot'] ?>"></span>
                    <?= $info['label'] ?>
                    <span class="stat-count"><?= $count ?></span>
                </span>
            <?php endforeach; ?>
        </div>

        <!-- ========================================== -->
        <!-- ALERTS -->
        <!-- ========================================== -->
        <?php if ($success_msg): ?>
            <div class="alert-light alert-success alert-dismissible fade show shadow-sm animate-fade-in" role="alert">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-check-circle-fill alert-icon"></i>
                    <span><?= $success_msg ?></span>
                    <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
                </div>
            </div>
        <?php endif; ?>
        
        <?php if ($error_msg): ?>
            <div class="alert-light alert-danger alert-dismissible fade show shadow-sm animate-fade-in" role="alert">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-exclamation-triangle-fill alert-icon"></i>
                    <span><?= $error_msg ?></span>
                    <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
                </div>
            </div>
        <?php endif; ?>

        <!-- ========================================== -->
        <!-- USERS TABLE -->
        <!-- ========================================== -->
        <div class="card-light shadow-sm animate-fade-in animate-fade-in-d1">
            <div class="card-header-light">
                <div>
                    <i class="bi bi-list-ul header-icon"></i> All Staff Accounts
                </div>
                <span class="badge-light">
                    <i class="bi bi-person me-1"></i> <?= $total_users ?> Records
                </span>
            </div>
            <div class="card-body-light">
                <div class="table-responsive">
                    <table class="table-light-premium" id="usersTable">
                        <thead>
                            <tr>
                                <th style="width:40px;">#</th>
                                <th style="width:36px;"></th>
                                <th>Username</th>
                                <th>Full Name</th>
                                <th>Role</th>
                                <th>Created</th>
                                <th class="text-center" style="width:110px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($total_users > 0): ?>
                                <?php while($user = $users->fetch_assoc()): 
                                    $user_initial = strtoupper(substr($user['full_name'] ?? $user['username'], 0, 1));
                                    $is_current_user = ($user['id'] == $_SESSION['user_id']);
                                ?>
                                    <tr>
                                        <td>
                                            <span class="text-muted" style="font-size:0.65rem; color: var(--osmi-gray-400);">#<?= $user['id'] ?></span>
                                        </td>
                                        <td>
                                            <div class="user-avatar-sm"><?= $user_initial ?></div>
                                        </td>
                                        <td>
                                            <span class="fw-bold" style="color: var(--osmi-gray-800);"><?= htmlspecialchars($user['username']) ?></span>
                                            <?php if ($is_current_user): ?>
                                                <span class="badge" style="background: rgba(5, 150, 105, 0.1); color: #059669; font-size:0.5rem; padding:1px 8px; border-radius:30px; margin-left:4px;">You</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= htmlspecialchars($user['full_name'] ?? 'N/A') ?></td>
                                        <td>
                                            <span class="badge-role <?= $user['role'] ?>">
                                                <?= ucfirst($user['role']) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div style="font-size:0.65rem; color: var(--osmi-gray-500);">
                                                <i class="bi bi-calendar3 me-1"></i>
                                                <?= date('M d, Y', strtotime($user['created_at'])) ?>
                                            </div>
                                        </td>
                                        <td class="text-center">
                                            <a href="add_user.php?id=<?= $user['id'] ?>" class="btn btn-primary btn-sm" title="Edit User">
                                                <i class="bi bi-pencil"></i>
                                            </a>
                                            <?php if (!$is_current_user): ?>
                                                <a href="?delete=<?= $user['id'] ?>" class="btn btn-danger btn-sm" onclick="return confirmDelete(<?= $user['id'] ?>)" title="Delete User">
                                                    <i class="bi bi-trash"></i>
                                                </a>
                                            <?php else: ?>
                                                <button class="btn btn-secondary btn-sm" disabled title="Cannot delete your own account">
                                                    <i class="bi bi-lock"></i>
                                                </button>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="7" class="text-center py-4 empty-state">
                                        <i class="bi bi-inbox d-block mb-2"></i>
                                        <h5>No users found</h5>
                                        <p>Click "Add User" to create your first staff account.</p>
                                        <a href="add_user.php" class="btn btn-success btn-sm" style="margin-top:6px;">
                                            <i class="bi bi-person-plus"></i> Add User
                                        </a>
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
            <i class="bi bi-people me-1"></i> <?= $total_users ?> total users
            <span class="mx-2">|</span>
            <i class="bi bi-shield-lock me-1"></i> Admin Only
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
        // CONFIRM DELETE
        // ==========================================
        function confirmDelete(userId) {
            return confirm('⚠️ Are you sure you want to delete this user? This action cannot be undone!');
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
            // Ctrl + A = Add User
            if ((e.ctrlKey || e.metaKey) && e.key === 'a') {
                e.preventDefault();
                const addBtn = document.querySelector('a[href="add_user.php"]');
                if (addBtn) window.location.href = addBtn.href;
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