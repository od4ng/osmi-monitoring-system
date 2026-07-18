<?php
// ==========================================
// APPLICANT PORTAL TOPBAR - UPGRADED UI
// ✅ All PHP logic preserved – no changes
// ✅ Only HTML/CSS improved
// ✅ Perfect match with upgraded sidebar
// ==========================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';

$conn = getConnection();
$user_id = $_SESSION['user_id'] ?? 0;

// Get unread count
$unread_count = 0;
try {
   $stmt = $conn->prepare("SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND user_type = 'applicant' AND is_read = 0");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $unread_count = (int)($row['count'] ?? 0);
    $stmt->close();
} catch (Exception $e) {
    $unread_count = 0;
}

// User info
$user_name = $_SESSION['full_name'] ?? 'User';
$avatar_letter = strtoupper(substr($user_name, 0, 1));
$unique_id = $_SESSION['unique_id'] ?? 'N/A';

// Profile picture
$profile_picture = null;
if ($user_id > 0) {
    try {
        $query = $conn->prepare("SELECT profile_picture FROM applicants WHERE id = ?");
        $query->bind_param('i', $user_id);
        $query->execute();
        $result = $query->get_result();
        if ($row = $result->fetch_assoc()) {
            $profile_picture = $row['profile_picture'];
        }
        $query->close();
    } catch (Exception $e) {
        $profile_picture = null;
    }
}
$conn->close();

$profile_image_path = '';
if (!empty($profile_picture)) {
    $full_path = $_SERVER['DOCUMENT_ROOT'] . '/osmi_system/assets/uploads/profile/' . $profile_picture;
    if (file_exists($full_path)) {
        $profile_image_path = '/osmi_system/assets/uploads/profile/' . $profile_picture;
    }
}
?>

<!-- ========================================== -->
<!-- TOPBAR - UPGRADED LIGHT THEME              -->
<!-- ========================================== -->
<header class="app-topbar" id="appTopbar">
    <div class="topbar-left">
        <!-- Hamburger (mobile) -->
        <button class="hamburger-toggle" onclick="toggleSidebar()" aria-label="Toggle sidebar">
            <i class="bi bi-list"></i>
        </button>

        <!-- Page Title & Breadcrumb -->
        <div class="page-title-area">
            <h1 class="page-title" id="pageTitle">Dashboard</h1>
            <nav aria-label="Breadcrumb">
                <ol class="breadcrumb" id="breadcrumb">
                    <li class="breadcrumb-item"><a href="index.php">
                        <i class="bi bi-house"></i>
                    </a></li>
                    <li class="breadcrumb-item active" id="breadcrumbCurrent">Dashboard</li>
                </ol>
            </nav>
        </div>
    </div>

    <div class="topbar-right">
        <!-- ======== NOTIFICATION BELL ======== -->
        <div class="notification-wrapper">
            <button class="bell-btn" id="bellBtn" onclick="toggleNotificationDropdown(event)" aria-label="Notifications">
                <i class="bi bi-bell"></i>
                <?php if ($unread_count > 0): ?>
                    <span class="bell-badge" id="bellBadge">
                        <?= $unread_count > 99 ? '99+' : $unread_count ?>
                    </span>
                <?php else: ?>
                    <span class="bell-badge" id="bellBadge" style="display:none;">0</span>
                <?php endif; ?>
            </button>

            <div class="notification-dropdown" id="notificationDropdown">
                <div class="dropdown-header">
                    <span>
                        <i class="bi bi-bell me-2"></i>Notifications
                    </span>
                    <a href="#" class="mark-read-link" onclick="markAllRead(event)">
                        <i class="bi bi-check-all me-1"></i> Mark all read
                    </a>
                </div>
                <div id="notificationList" class="notification-list">
                    <div class="loading-state">
                        <div class="spinner-border spinner-border-sm" role="status"></div>
                        <span>Loading notifications...</span>
                    </div>
                </div>
                <div class="dropdown-footer">
                    <a href="notifications.php" class="btn btn-primary w-100">
                        <i class="bi bi-eye me-1"></i> View All
                    </a>
                </div>
            </div>
        </div>

        <!-- ======== USER DROPDOWN ======== -->
        <div class="user-dropdown-wrapper">
            <button class="user-dropdown-btn" onclick="toggleUserDropdown(event)" aria-label="User menu">
                <div class="user-avatar-wrapper">
                    <?php if ($profile_image_path): ?>
                        <img src="<?= $profile_image_path ?>?v=<?= time() ?>" alt="<?= htmlspecialchars($user_name) ?>" class="user-avatar-placeholder" style="object-fit:cover; width:38px; height:38px; border-radius:50%;">
                    <?php else: ?>
                        <div class="user-avatar-placeholder">
                            <?= $avatar_letter ?>
                        </div>
                    <?php endif; ?>
                    <span class="online-indicator"></span>
                </div>
            </button>

            <div class="user-dropdown-menu" id="userDropdownMenu">
                <div class="dropdown-user-header">
                    <?php if ($profile_image_path): ?>
                        <img src="<?= $profile_image_path ?>?v=<?= time() ?>" alt="<?= htmlspecialchars($user_name) ?>" class="user-avatar-lg" style="object-fit:cover; width:44px; height:44px; border-radius:50%;">
                    <?php else: ?>
                        <div class="user-avatar-lg">
                            <?= $avatar_letter ?>
                        </div>
                    <?php endif; ?>
                    <div class="dropdown-user-info">
                        <div class="dropdown-user-name"><?= htmlspecialchars($user_name) ?></div>
                        <div class="dropdown-user-role"><?= htmlspecialchars(ucfirst($_SESSION['role'] ?? 'Applicant')) ?></div>
                        <div class="dropdown-user-id"><?= htmlspecialchars($unique_id) ?></div>
                    </div>
                </div>

                <div class="dropdown-divider"></div>

                <a href="profile.php" class="dropdown-item">
                    <i class="bi bi-person-badge"></i>
                    <span>My Profile</span>
                </a>
                <a href="change_password.php" class="dropdown-item">
                    <i class="bi bi-key"></i>
                    <span>Change Password</span>
                </a>
                <a href="settings.php" class="dropdown-item">
                    <i class="bi bi-gear-fill"></i>
                    <span>Settings</span>
                </a>

                <div class="dropdown-divider"></div>

                <a href="../logout.php" class="dropdown-item text-danger" onclick="return confirmLogout(event)">
                    <i class="bi bi-box-arrow-right"></i>
                    <span>Sign Out</span>
                </a>
            </div>
        </div>
    </div>
</header>

<!-- ========================================== -->
<!-- STYLES - UPGRADED                         -->
<!-- ========================================== -->
<style>
/* ==========================================================
   DESIGN SYSTEM - UPGRADED LIGHT THEME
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

/* ==========================================================
   TOPBAR BASE - UPGRADED
   ========================================================== */
.app-topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 0 32px;
    height: 64px;
    background: rgba(255, 255, 255, 0.85);
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
    border-bottom: 1px solid var(--osmi-gray-200);
    box-shadow: 0 2px 12px rgba(0, 0, 0, 0.03);
    position: sticky;
    top: 0;
    z-index: 1040;
    gap: 20px;
    margin-left: 260px;
    transition: margin-left 0.35s cubic-bezier(0.16, 1, 0.3, 1);
}

/* When sidebar is collapsed, topbar width adjusts */
.app-sidebar[data-collapsed="true"] ~ .app-topbar {
    margin-left: 72px;
}

/* When sidebar is hidden on mobile, topbar goes full width */
@media (max-width: 992px) {
    .app-topbar {
        margin-left: 0 !important;
        padding: 0 20px;
        height: 60px;
        background: #ffffff;
        backdrop-filter: none;
    }
}

.topbar-left {
    display: flex;
    align-items: center;
    gap: 16px;
    flex: 1;
    min-width: 0;
}

.topbar-right {
    display: flex;
    align-items: center;
    gap: 16px;
    flex-shrink: 0;
}

/* ==========================================================
   HAMBURGER TOGGLE (mobile)
   ========================================================== */
.hamburger-toggle {
    display: none;
    background: transparent;
    border: none;
    color: var(--osmi-gray-500);
    padding: 6px 8px;
    border-radius: var(--radius-md);
    cursor: pointer;
    transition: all var(--transition);
    font-size: 1.4rem;
    line-height: 1;
}
.hamburger-toggle:hover {
    background: var(--osmi-gray-100);
    color: var(--osmi-blue);
    transform: scale(1.06);
}
.hamburger-toggle:active {
    transform: scale(0.94);
}
@media (max-width: 992px) {
    .hamburger-toggle {
        display: block !important;
    }
}

/* ==========================================================
   PAGE TITLE & BREADCRUMB
   ========================================================== */
.page-title-area {
    display: flex;
    flex-direction: column;
    gap: 2px;
    min-width: 0;
}

.page-title {
    font-size: 1.15rem;
    font-weight: 800;
    color: var(--osmi-gray-800);
    margin: 0;
    letter-spacing: -0.3px;
    line-height: 1.2;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.page-title::before {
    content: '';
    display: inline-block;
    width: 4px;
    height: 22px;
    background: linear-gradient(135deg, var(--osmi-red), var(--osmi-red-dark));
    border-radius: 4px;
    margin-right: 14px;
    vertical-align: middle;
}

.breadcrumb {
    background: transparent;
    padding: 0;
    margin: 0;
    font-size: 0.7rem;
    display: flex;
    align-items: center;
    gap: 4px;
}
.breadcrumb-item {
    display: flex;
    align-items: center;
    gap: 4px;
}
.breadcrumb-item a {
    color: var(--osmi-gray-500);
    text-decoration: none;
    transition: color 0.2s;
    display: flex;
    align-items: center;
}
.breadcrumb-item a:hover {
    color: var(--osmi-red);
}
.breadcrumb-item.active {
    color: var(--osmi-gray-700);
    font-weight: 600;
}
.breadcrumb-item + .breadcrumb-item::before {
    content: '/';
    color: var(--osmi-gray-300);
    padding: 0 4px;
}

@media (max-width: 768px) {
    .page-title {
        font-size: 1rem;
    }
    .breadcrumb {
        display: none;
    }
}

/* ==========================================================
   NOTIFICATION BELL - UPGRADED
   ========================================================== */
.notification-wrapper {
    position: relative;
}

.bell-btn {
    background: transparent;
    border: none;
    color: var(--osmi-gray-500);
    padding: 8px 10px;
    border-radius: var(--radius-md);
    position: relative;
    cursor: pointer;
    transition: all var(--transition);
    line-height: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.2rem;
}
.bell-btn:hover {
    background: var(--osmi-gray-100);
    color: var(--osmi-blue);
    transform: scale(1.06);
}
.bell-btn:active {
    transform: scale(0.94);
}
.bell-btn::after {
    content: '';
    position: absolute;
    inset: 0;
    border-radius: var(--radius-md);
    background: var(--osmi-red);
    opacity: 0;
    transform: scale(0.8);
    transition: all 0.3s ease;
    pointer-events: none;
}
.bell-btn:active::after {
    opacity: 0.1;
    transform: scale(1);
}

.bell-badge {
    position: absolute;
    top: 2px;
    right: 2px;
    background: linear-gradient(135deg, var(--osmi-red), var(--osmi-red-dark));
    color: #fff;
    font-size: 0.5rem;
    font-weight: 700;
    padding: 1px 5px;
    border-radius: 30px;
    min-width: 18px;
    height: 18px;
    display: flex;
    align-items: center;
    justify-content: center;
    border: 2px solid #ffffff;
    box-shadow: 0 2px 10px rgba(201, 34, 44, 0.35);
    line-height: 1;
    animation: pulse-badge 2.5s ease-in-out infinite;
}

@keyframes pulse-badge {
    0%, 100% { transform: scale(1); }
    50% { transform: scale(1.08); }
}

/* ==========================================================
   NOTIFICATION DROPDOWN - UPGRADED
   ========================================================== */
.notification-dropdown {
    position: absolute;
    top: calc(100% + 12px);
    right: -10px;
    width: 420px;
    max-height: 520px;
    background: #ffffff;
    border: 1px solid var(--osmi-gray-200);
    border-radius: var(--radius-lg);
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.1);
    display: none;
    flex-direction: column;
    overflow: hidden;
    z-index: 1060;
    animation: dropdown-appear 0.25s cubic-bezier(0.16, 1, 0.3, 1) forwards;
}
.notification-dropdown.show {
    display: flex;
}

@keyframes dropdown-appear {
    from { opacity: 0; transform: translateY(-8px) scale(0.97); }
    to { opacity: 1; transform: translateY(0) scale(1); }
}

.dropdown-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 14px 20px;
    border-bottom: 1px solid var(--osmi-gray-200);
    font-weight: 600;
    font-size: 0.85rem;
    color: var(--osmi-gray-800);
    background: var(--osmi-gray-50);
}
.dropdown-header span {
    display: flex;
    align-items: center;
}
.dropdown-header span i {
    color: var(--osmi-red);
}
.mark-read-link {
    font-size: 0.7rem;
    color: var(--osmi-gray-500);
    text-decoration: none;
    font-weight: 500;
    transition: all 0.2s;
    display: flex;
    align-items: center;
    padding: 4px 10px;
    border-radius: 20px;
}
.mark-read-link:hover {
    color: var(--osmi-blue);
    background: rgba(10, 43, 94, 0.06);
}

.notification-list {
    flex: 1;
    overflow-y: auto;
    padding: 4px 0;
    max-height: 360px;
}
.notification-list::-webkit-scrollbar {
    width: 4px;
}
.notification-list::-webkit-scrollbar-track {
    background: transparent;
}
.notification-list::-webkit-scrollbar-thumb {
    background: var(--osmi-gray-300);
    border-radius: 10px;
}

.loading-state {
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 40px 16px;
    color: var(--osmi-gray-500);
    font-size: 0.85rem;
    gap: 12px;
}
.loading-state .spinner-border {
    color: var(--osmi-red);
}

.notification-item {
    display: flex;
    padding: 12px 20px;
    gap: 14px;
    cursor: pointer;
    transition: all 0.2s ease;
    border-left: 3px solid transparent;
    align-items: flex-start;
}
.notification-item:hover {
    background: var(--osmi-gray-50);
}
.notification-item.unread {
    background: rgba(10, 43, 94, 0.03);
    border-left-color: var(--osmi-blue);
}
.notif-icon {
    font-size: 1.1rem;
    width: 26px;
    text-align: center;
    margin-top: 2px;
    flex-shrink: 0;
    color: var(--osmi-gray-400);
}
.notification-item.unread .notif-icon {
    color: var(--osmi-blue);
}
.notif-content {
    flex: 1;
    min-width: 0;
}
.notif-title {
    font-weight: 600;
    font-size: 0.85rem;
    color: var(--osmi-gray-800);
}
.notif-message {
    font-size: 0.78rem;
    color: var(--osmi-gray-600);
    line-height: 1.4;
    margin-top: 2px;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}
.notif-time {
    font-size: 0.65rem;
    color: var(--osmi-gray-400);
    display: flex;
    align-items: center;
    gap: 4px;
    margin-top: 4px;
}
.empty-state {
    padding: 40px 20px;
    text-align: center;
    color: var(--osmi-gray-500);
}
.empty-state i {
    font-size: 2.8rem;
    opacity: 0.2;
    display: block;
    margin-bottom: 12px;
    color: var(--osmi-gray-300);
}
.empty-state h6 {
    font-weight: 600;
    color: var(--osmi-gray-700);
    margin: 0 0 4px;
}
.empty-state p {
    margin: 0;
    font-size: 0.8rem;
}

.dropdown-footer {
    padding: 12px 20px;
    border-top: 1px solid var(--osmi-gray-200);
    background: var(--osmi-gray-50);
}
.dropdown-footer .btn {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    background: linear-gradient(135deg, var(--osmi-red), var(--osmi-red-dark));
    border: none;
    color: #fff;
    border-radius: var(--radius-md);
    padding: 8px 16px;
    font-size: 0.8rem;
    font-weight: 600;
    width: 100%;
    transition: all 0.2s;
}
.dropdown-footer .btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 16px rgba(201, 34, 44, 0.25);
}
.dropdown-footer .btn:active {
    transform: translateY(0);
}

@media (max-width: 768px) {
    .notification-dropdown {
        width: calc(100vw - 32px);
        right: -8px;
        max-height: 460px;
    }
}

/* ==========================================================
   USER DROPDOWN - UPGRADED
   ========================================================== */
.user-dropdown-wrapper {
    position: relative;
}

.user-dropdown-btn {
    background: transparent;
    border: none;
    padding: 0;
    cursor: pointer;
    border-radius: 50%;
    transition: all var(--transition);
    outline: none;
}
.user-dropdown-btn:hover {
    transform: scale(1.06);
}
.user-dropdown-btn:active {
    transform: scale(0.95);
}

.user-avatar-wrapper {
    position: relative;
    width: 38px;
    height: 38px;
}

.user-avatar-placeholder {
    width: 38px;
    height: 38px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #fff;
    font-weight: 700;
    font-size: 0.9rem;
    background: linear-gradient(135deg, var(--osmi-blue), var(--osmi-blue-light));
    border: 2px solid var(--osmi-gray-200);
    box-shadow: 0 2px 8px rgba(10, 43, 94, 0.08);
    transition: all var(--transition);
}
.user-dropdown-btn:hover .user-avatar-placeholder {
    border-color: var(--osmi-blue);
    box-shadow: 0 4px 16px rgba(10, 43, 94, 0.15);
}
.user-avatar-wrapper img.user-avatar-placeholder {
    object-fit: cover;
}

.online-indicator {
    position: absolute;
    bottom: 1px;
    right: 1px;
    width: 11px;
    height: 11px;
    border-radius: 50%;
    background: #22c55e;
    border: 2px solid #ffffff;
    box-shadow: 0 0 0 2px rgba(34, 197, 94, 0.15);
    animation: pulse-dot 2s ease-in-out infinite;
}

@keyframes pulse-dot {
    0%, 100% { box-shadow: 0 0 0 2px rgba(34, 197, 94, 0.15); }
    50% { box-shadow: 0 0 0 6px rgba(34, 197, 94, 0.04); }
}

/* ==========================================================
   USER DROPDOWN MENU - UPGRADED
   ========================================================== */
.user-dropdown-menu {
    position: absolute;
    top: calc(100% + 12px);
    right: -10px;
    width: 270px;
    background: #ffffff;
    border: 1px solid var(--osmi-gray-200);
    border-radius: var(--radius-lg);
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.1);
    display: none;
    overflow: hidden;
    z-index: 1060;
    animation: dropdown-appear 0.25s cubic-bezier(0.16, 1, 0.3, 1) forwards;
}
.user-dropdown-menu.show {
    display: block;
}

.dropdown-user-header {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 16px 20px;
    border-bottom: 1px solid var(--osmi-gray-200);
    background: var(--osmi-gray-50);
}

.user-avatar-lg {
    width: 44px;
    height: 44px;
    border-radius: 50%;
    background: linear-gradient(135deg, var(--osmi-blue), var(--osmi-blue-light));
    color: #fff;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    font-size: 1.1rem;
    flex-shrink: 0;
    border: 2px solid var(--osmi-gray-200);
    box-shadow: 0 2px 8px rgba(10, 43, 94, 0.06);
}
.user-avatar-lg img {
    object-fit: cover;
    width: 44px;
    height: 44px;
    border-radius: 50%;
}

.dropdown-user-info {
    flex: 1;
    min-width: 0;
}
.dropdown-user-name {
    font-weight: 600;
    font-size: 0.9rem;
    color: var(--osmi-gray-800);
}
.dropdown-user-role {
    font-size: 0.6rem;
    font-weight: 600;
    color: var(--osmi-red);
    text-transform: uppercase;
    letter-spacing: 0.3px;
    background: rgba(201, 34, 44, 0.08);
    padding: 1px 10px;
    border-radius: 20px;
    display: inline-block;
    margin-top: 2px;
}
.dropdown-user-id {
    font-size: 0.65rem;
    color: var(--osmi-gray-500);
    margin-top: 2px;
}

.dropdown-divider {
    height: 1px;
    background: var(--osmi-gray-200);
    margin: 6px 12px;
}

.dropdown-item {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 10px 16px;
    margin: 2px 8px;
    border-radius: var(--radius-md);
    color: var(--osmi-gray-600);
    text-decoration: none;
    transition: all var(--transition);
    font-size: 0.85rem;
    font-weight: 500;
}
.dropdown-item:hover {
    background: var(--osmi-gray-50);
    color: var(--osmi-blue);
    transform: translateX(4px);
}
.dropdown-item i {
    font-size: 1.05rem;
    width: 20px;
    text-align: center;
    color: var(--osmi-gray-400);
    transition: color 0.2s;
}
.dropdown-item:hover i {
    color: var(--osmi-blue);
}
.dropdown-item.text-danger {
    color: #dc2626;
}
.dropdown-item.text-danger:hover {
    background: rgba(220, 38, 38, 0.06);
    color: #b91c1c;
}
.dropdown-item.text-danger:hover i {
    color: #b91c1c;
}

@media (max-width: 768px) {
    .user-dropdown-menu {
        width: calc(100vw - 32px);
        right: -8px;
    }
}

/* ==========================================================
   RESPONSIVE - WITH SIDEBAR
   ========================================================== */
@media (max-width: 992px) {
    .app-topbar {
        margin-left: 0;
        padding: 0 20px;
        height: 60px;
    }
}
@media (max-width: 480px) {
    .app-topbar {
        padding: 0 12px;
        height: 54px;
    }
    .page-title {
        font-size: 0.9rem;
    }
    .hamburger-toggle {
        padding: 4px 6px;
        font-size: 1.2rem;
    }
    .bell-btn {
        padding: 6px 8px;
        font-size: 1.1rem;
    }
    .user-avatar-wrapper {
        width: 32px;
        height: 32px;
    }
    .user-avatar-placeholder {
        width: 32px;
        height: 32px;
        font-size: 0.8rem;
    }
    .online-indicator {
        width: 9px;
        height: 9px;
        bottom: 0;
        right: 0;
        border-width: 2px;
    }
    .topbar-right {
        gap: 8px;
    }
}
</style>

<!-- ========================================== -->
<!-- SCRIPTS - ALL LOGIC PRESERVED             -->
<!-- ========================================== -->
<script>
// ==========================================
// USER DROPDOWN TOGGLE
// ==========================================
function toggleUserDropdown(event) {
    event.stopPropagation();
    const dropdown = document.getElementById('userDropdownMenu');
    dropdown.classList.toggle('show');
}

document.addEventListener('click', function(event) {
    const wrapper = document.querySelector('.user-dropdown-wrapper');
    if (wrapper && !wrapper.contains(event.target)) {
        const dropdown = document.getElementById('userDropdownMenu');
        if (dropdown) dropdown.classList.remove('show');
    }
});

// ==========================================
// CONFIRM LOGOUT
// ==========================================
function confirmLogout(event) {
    if (!confirm('Are you sure you want to sign out?')) {
        event.preventDefault();
        return false;
    }
    return true;
}

// ==========================================
// NOTIFICATIONS
// ==========================================
function toggleNotificationDropdown(event) {
    event.stopPropagation();
    const dropdown = document.getElementById('notificationDropdown');
    const isShowing = dropdown.classList.contains('show');

    if (isShowing) {
        dropdown.classList.remove('show');
    } else {
        dropdown.classList.add('show');
        loadNotifications();
    }
}

function loadNotifications() {
    const list = document.getElementById('notificationList');

    fetch('get_notifications.php?action=get&limit=5')
        .then(response => response.json())
        .then(data => {
            if (data.success && data.notifications && data.notifications.length > 0) {
                let html = '';
                data.notifications.forEach(notif => {
                    const isUnread = !notif.is_read ? 'unread' : '';
                    html += `
                        <div class="notification-item ${isUnread}" onclick="markAsRead(${notif.id})">
                            <div class="notif-icon"><i class="bi bi-${getIconForType(notif.type)}"></i></div>
                            <div class="notif-content">
                                <div class="notif-title">${escapeHtml(notif.title)}</div>
                                <div class="notif-message">${escapeHtml(notif.message)}</div>
                                <div class="notif-time">
                                    <i class="bi bi-clock"></i> ${escapeHtml(notif.time_ago)}
                                </div>
                            </div>
                        </div>
                    `;
                });
                list.innerHTML = html;
            } else {
                list.innerHTML = `
                    <div class="empty-state">
                        <i class="bi bi-inbox"></i>
                        <h6>No notifications</h6>
                        <p>You're all caught up!</p>
                    </div>
                `;
            }
        })
        .catch(() => {
            list.innerHTML = `
                <div class="empty-state">
                    <i class="bi bi-exclamation-triangle"></i>
                    <h6>Could not load</h6>
                    <p>Please try again later</p>
                </div>
            `;
        });
}

function getIconForType(type) {
    const icons = {
        'applicant': 'person-plus',
        'document': 'file-earmark',
        'status': 'arrow-right-circle',
        'expiry': 'clock-history',
        'system': 'gear',
        'deployment': 'airplane',
        'interview': 'people'
    };
    return icons[type] || 'bell';
}

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

function markAsRead(notificationId) {
    fetch('get_notifications.php?action=mark_read&id=' + notificationId)
        .then(() => {
            loadNotifications();
            updateBadge();
        })
        .catch(() => {});
}

function markAllRead(event) {
    event.preventDefault();
    event.stopPropagation();

    fetch('get_notifications.php?action=mark_all_read')
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                document.getElementById('bellBadge').style.display = 'none';
                loadNotifications();
                updateBadge();
            } else {
                console.error('Mark all read failed:', data.error);
            }
        })
        .catch(error => {
            console.error('Error:', error);
        });
}

document.addEventListener('click', function(event) {
    const wrapper = document.querySelector('.notification-wrapper');
    if (wrapper && !wrapper.contains(event.target)) {
        const dropdown = document.getElementById('notificationDropdown');
        if (dropdown) dropdown.classList.remove('show');
    }
});

function updateBadge() {
    fetch('get_notifications.php?action=get&limit=0')
        .then(response => response.json())
        .then(data => {
            const badge = document.getElementById('bellBadge');
            if (data.unread_count > 0) {
                badge.style.display = 'flex';
                badge.textContent = data.unread_count > 99 ? '99+' : data.unread_count;
            } else {
                badge.style.display = 'none';
            }
        })
        .catch(() => {});
}

setInterval(updateBadge, 30000);

// ==========================================
// AUTO UPDATE PAGE TITLE & BREADCRUMB
// ==========================================
document.addEventListener('DOMContentLoaded', function() {
    const pageTitle = document.getElementById('pageTitle');
    const breadcrumbCurrent = document.getElementById('breadcrumbCurrent');

    if (pageTitle) {
        const path = window.location.pathname;
        const page = path.substring(path.lastIndexOf('/') + 1);

        const titles = {
            'index.php': 'Dashboard',
            'profile.php': 'My Profile',
            'documents.php': 'My Documents',
            'status.php': 'Application Status',
            'settings.php': 'Settings',
            'edit_profile.php': 'Edit Profile',
            'change_password.php': 'Change Password',
            'notifications.php': 'Notifications'
        };

        const title = titles[page] || 'Dashboard';
        pageTitle.textContent = title;

        if (breadcrumbCurrent) breadcrumbCurrent.textContent = title;
    }
});

// ==========================================
// ESC KEY CLOSE ALL MENUS
// ==========================================
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        document.getElementById('userDropdownMenu')?.classList.remove('show');
        document.getElementById('notificationDropdown')?.classList.remove('show');
    }
});

// ==========================================
// TOPBAR ADJUSTMENT ON SIDEBAR COLLAPSE
// ==========================================
document.addEventListener('DOMContentLoaded', function() {
    const sidebar = document.getElementById('appSidebar');
    const topbar = document.getElementById('appTopbar');
    if (sidebar && topbar) {
        const observer = new MutationObserver(() => {
            const isCollapsed = sidebar.getAttribute('data-collapsed') === 'true';
            if (window.innerWidth > 992) {
                topbar.style.marginLeft = isCollapsed ? '72px' : '260px';
            }
        });
        observer.observe(sidebar, { attributes: true, attributeFilter: ['data-collapsed'] });
    }
});
</script>