<?php
// ==========================================
// ADMIN PROFILE PAGE - LIGHT THEME
// ==========================================
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';
require_once '../includes/notification_functions.php';

// Only Admin can access
if (!isAdmin()) {
    header('Location: index.php');
    exit();
}

$conn = getConnection();
$user_id = $_SESSION['user_id'];

// ==========================================
// FETCH USER DATA
// ==========================================
$query = $conn->prepare("SELECT * FROM users WHERE id = ?");
$query->bind_param('i', $user_id);
$query->execute();
$user = $query->get_result()->fetch_assoc();

if (!$user) {
    header('Location: index.php');
    exit();
}

// ==========================================
// GET UNREAD NOTIFICATION COUNT
// ==========================================
$unread_count = 0;
if (function_exists('getUnreadNotificationCount')) {
    $unread_count = getUnreadNotificationCount($user_id, 'admin');
}

// ==========================================
// GET LAST LOGIN
// ==========================================
$last_login = $_SESSION['last_activity'] ?? date('Y-m-d H:i:s');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - OSMI Admin</title>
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
           CARDS - LIGHT
           ========================================================== */
        .card-light {
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-lg);
            overflow: hidden;
            box-shadow: var(--shadow-sm);
            transition: border-color 0.3s, box-shadow 0.3s;
            height: 100%;
        }
        .card-light:hover {
            border-color: var(--osmi-gray-300);
            box-shadow: var(--shadow-md);
        }

        .card-header-light {
            padding: 12px 20px;
            border-bottom: 1px solid var(--osmi-gray-200);
            font-weight: 700;
            font-size: 0.8rem;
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
            margin-right: 6px;
            font-size: 0.9rem;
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
            padding: 16px 20px;
        }

        /* ==========================================================
           PROFILE AVATAR
           ========================================================== */
        .profile-avatar {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2.5rem;
            font-weight: 700;
            color: #fff;
            margin: 0 auto;
            border: 3px solid var(--osmi-red);
            box-shadow: 0 4px 16px rgba(201, 34, 44, 0.12);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }
        .profile-avatar:hover {
            transform: scale(1.04);
            box-shadow: 0 8px 30px rgba(201, 34, 44, 0.2);
        }

        @media (max-width: 768px) {
            .profile-avatar { width: 80px; height: 80px; font-size: 2rem; }
        }
        @media (max-width: 480px) {
            .profile-avatar { width: 64px; height: 64px; font-size: 1.6rem; }
        }

        /* ==========================================================
           ROLE BADGE - Light
           ========================================================== */
        .badge-role {
            font-weight: 700;
            padding: 3px 12px;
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
        .badge-role.management { background: rgba(99, 102, 241, 0.1); color: #4f46e5; }
        .badge-role.staff { background: var(--osmi-gray-100); color: var(--osmi-gray-500); }

        /* ==========================================================
           INFO ITEMS
           ========================================================== */
        .info-item {
            display: flex;
            flex-direction: column;
            padding: 8px 0;
            border-bottom: 1px solid var(--osmi-gray-100);
        }
        .info-item:last-child {
            border-bottom: none;
        }
        .info-item .info-label {
            font-size: 0.55rem;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: var(--osmi-gray-500);
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 4px;
        }
        .info-item .info-label i {
            color: var(--osmi-red);
            font-size: 0.65rem;
        }
        .info-item .info-value {
            font-size: 0.9rem;
            font-weight: 600;
            color: var(--osmi-gray-800);
            margin-top: 1px;
        }

        /* ==========================================================
           BUTTONS - Light
           ========================================================== */
        .btn {
            border-radius: var(--radius-md);
            font-weight: 600;
            transition: all var(--transition);
            padding: 6px 14px;
            font-size: 0.75rem;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.06);
        }

        .btn-danger {
            background: #dc2626;
            border: none;
            color: #fff;
            box-shadow: 0 4px 12px rgba(220, 38, 38, 0.15);
        }
        .btn-danger:hover { background: #b91c1c; color: #fff; }

        .btn-primary {
            background: var(--osmi-red);
            border: none;
            color: #fff;
            box-shadow: 0 4px 12px rgba(201, 34, 44, 0.15);
        }
        .btn-primary:hover { background: var(--osmi-red-dark); color: #fff; }

        .btn-sm {
            padding: 4px 10px;
            font-size: 0.68rem;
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
            from { opacity: 0; transform: translateY(20px); }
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
            .card-header-light { padding: 10px 16px; flex-direction: column; align-items: stretch; }
            .card-body-light { padding: 12px 16px; }
        }

        @media (max-width: 768px) {
            .main-content { padding: 12px; }
            .page-header .subtitle { font-size: 0.75rem; }
        }

        @media (max-width: 480px) {
            .main-content { padding: 8px; }
            .page-header h2 { font-size: 1rem; }
            .info-item .info-value { font-size: 0.78rem; }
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
            <h5 class="mb-0 fw-bold text-osmi-gray-800" style="font-size:1rem;">My Profile</h5>
            <div></div>
        </div>

        <!-- ========================================== -->
        <!-- PAGE HEADER -->
        <!-- ========================================== -->
        <div class="page-header animate-fade-in">
            <div>
                <h2><i class="bi bi-person-badge me-2"></i>My Profile</h2>
                <p class="subtitle">View your account information.</p>
            </div>
            <div class="header-actions">
                <span class="header-badge">
                    <i class="bi bi-person"></i>
                    <span class="badge-count"><?= htmlspecialchars($user['username']) ?></span>
                </span>
                <span class="header-badge">
                    <i class="bi bi-shield-lock" style="color: var(--osmi-red);"></i>
                    <span class="badge-count" style="font-size:0.6rem; color: var(--osmi-gray-500);"><?= ucfirst($user['role']) ?></span>
                </span>
                <a href="../logout.php" class="btn btn-danger btn-sm" onclick="return confirm('Are you sure you want to logout?')">
                    <i class="bi bi-box-arrow-right"></i> Logout
                </a>
                <a href="index.php" class="btn-back d-none d-sm-inline-flex">
                    <i class="bi bi-arrow-left"></i> Back
                </a>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- PROFILE - CLEAN & SIMPLE -->
        <!-- ========================================== -->
        <div class="row g-3">
            <!-- LEFT: Profile Card -->
            <div class="col-md-4">
                <div class="card-light animate-fade-in animate-fade-in-d1">
                    <div class="card-body-light text-center">
                        <div class="profile-avatar" style="background: linear-gradient(135deg, var(--osmi-blue), var(--osmi-blue-light));">
                            <?= strtoupper(substr($user['full_name'] ?? 'U', 0, 1)) ?>
                        </div>
                        <h5 class="mt-2 mb-0 fw-bold text-osmi-gray-800" style="font-size:1.1rem;"><?= htmlspecialchars($user['full_name'] ?? 'N/A') ?></h5>
                        <p class="text-muted small" style="color: var(--osmi-gray-500) !important; font-size:0.7rem;">@<?= htmlspecialchars($user['username']) ?></p>
                        <div class="mt-1">
                            <span class="badge-role <?= $user['role'] ?>">
                                <?= ucfirst($user['role']) ?>
                            </span>
                        </div>
                        <div class="mt-3">
                            <a href="settings.php" class="btn btn-primary btn-sm w-100" style="padding:6px 12px; font-size:0.7rem;">
                                <i class="bi bi-gear-fill"></i> Account Settings
                            </a>
                        </div>
                        <div class="mt-2">
                            <span class="text-muted" style="color: var(--osmi-gray-500) !important; font-size:0.55rem;">
                                <i class="bi bi-clock"></i> Last login: <?= date('M d, Y h:i A', strtotime($last_login)) ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- RIGHT: Account Information -->
            <div class="col-md-8">
                <div class="card-light animate-fade-in animate-fade-in-d1">
                    <div class="card-header-light">
                        <div><i class="bi bi-info-circle header-icon"></i> Account Information</div>
                        <span class="badge-light"><i class="bi bi-shield-check me-1"></i> Verified</span>
                    </div>
                    <div class="card-body-light">
                        <div class="row g-2">
                            <div class="col-md-6">
                                <div class="info-item">
                                    <span class="info-label"><i class="bi bi-person"></i> Full Name</span>
                                    <span class="info-value"><?= htmlspecialchars($user['full_name'] ?? 'N/A') ?></span>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="info-item">
                                    <span class="info-label"><i class="bi bi-person-badge"></i> Username</span>
                                    <span class="info-value"><?= htmlspecialchars($user['username']) ?></span>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="info-item">
                                    <span class="info-label"><i class="bi bi-shield-lock"></i> Role</span>
                                    <span class="info-value"><span class="badge-role <?= $user['role'] ?>"><?= ucfirst($user['role']) ?></span></span>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="info-item">
                                    <span class="info-label"><i class="bi bi-calendar"></i> Joined</span>
                                    <span class="info-value"><?= isset($user['created_at']) ? date('M d, Y', strtotime($user['created_at'])) : 'N/A' ?></span>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="info-item">
                                    <span class="info-label"><i class="bi bi-envelope"></i> Email</span>
                                    <span class="info-value"><?= htmlspecialchars($user['email'] ?? 'recruitment@osmi.ph') ?></span>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="info-item">
                                    <span class="info-label"><i class="bi bi-bell"></i> Notifications</span>
                                    <span class="info-value"><?= $unread_count > 0 ? '<span style="color: var(--osmi-red);">' . $unread_count . ' unread</span>' : '<span style="color: var(--osmi-gray-500);">All read</span>' ?></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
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
        const backToTopBtn = document.getElementById('backToTop');
        window.addEventListener('scroll', function() {
            if (backToTopBtn) {
                backToTopBtn.style.display = window.scrollY > 400 ? 'flex' : 'none';
            }
        });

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