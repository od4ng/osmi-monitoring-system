<?php
// ==========================================
// ADMIN TOPBAR - MINIMAL (BELL + PROFILE)
// ✅ Removed search bar and quick actions
// ✅ Enhanced bell and user dropdown
// ✅ ALL ORIGINAL LOGIC & FEATURES PRESERVED
// ✅ NO DATABASE CHANGES
// ==========================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$user_name = $_SESSION['full_name'] ?? 'User';
$user_role = $_SESSION['role'] ?? 'Staff';
$avatar_letter = strtoupper(substr($user_name, 0, 1));

// Get unread count (read-only, no updates)
$unread_count = 0;
try {
    $conn = getConnection();
    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND user_type = 'admin' AND is_read = 0");
    $stmt->bind_param("i", $_SESSION['user_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $unread_count = (int)($row['count'] ?? 0);
    $stmt->close();
    $conn->close();
} catch (Exception $e) {
    $unread_count = 0;
}
?>

<!-- ========================================== -->
<!-- TOPBAR - MINIMAL                           -->
<!-- ========================================== -->
<header class="app-topbar" id="appTopbar">
    <div class="topbar-left">
        <!-- Hamburger (mobile) -->
        <button class="hamburger-toggle" onclick="toggleSidebar()" aria-label="Toggle sidebar">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>
            </svg>
        </button>

        <!-- Page Title & Breadcrumb -->
        <div class="page-title-area">
            <h1 class="page-title" id="pageTitle">Dashboard</h1>
            <nav aria-label="Breadcrumb">
                <ol class="breadcrumb" id="breadcrumb">
                    <li class="breadcrumb-item"><a href="index.php">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12l9-9 9 9"/><path d="M5 10v10a1 1 0 0 0 1 1h3a1 1 0 0 0 1-1v-4a1 1 0 0 1 1-1h2a1 1 0 0 1 1 1v4a1 1 0 0 0 1 1h3a1 1 0 0 0 1-1V10"/></svg>
                    </a></li>
                    <li class="breadcrumb-item active" id="breadcrumbCurrent">Dashboard</li>
                </ol>
            </nav>
        </div>
    </div>

    <div class="topbar-right">
        <!-- ======== NOTIFICATION BELL ======== -->
        <div class="notification-wrapper">
            <button class="bell-btn" id="bellBtn" onclick="toggleNotificationDropdown(event)" aria-label="<?= $unread_count > 0 ? $unread_count . ' unread notifications' : 'No notifications' ?>">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/>
                    <path d="M13.73 21a2 2 0 0 1-3.46 0"/>
                </svg>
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
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:8px;"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                        Notifications
                    </span>
                    <a href="#" class="mark-read-link" onclick="markAllRead(event)">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:4px;"><polyline points="20 6 9 17 4 12"/></svg>
                        Mark all read
                    </a>
                </div>
                <div id="notificationList" class="notification-list">
                    <div class="loading-state">
                        <div class="spinner"></div>
                        <span>Loading notifications...</span>
                    </div>
                </div>
                <div class="dropdown-footer">
                    <a href="notifications.php" class="btn btn-primary w-100">
                        View All Notifications
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
                    </a>
                </div>
            </div>
        </div>

        <!-- ======== USER DROPDOWN (Enhanced) ======== -->
        <div class="user-dropdown-wrapper">
            <button class="user-dropdown-btn" onclick="toggleUserDropdown(event)" aria-label="User menu">
                <div class="user-avatar-wrapper">
                    <?php
                    // Attempt to fetch profile picture
                    $profile_picture = null;
                    if (isset($_SESSION['user_id']) && function_exists('getConnection')) {
                        try {
                            $conn2 = getConnection();
                            $query = $conn2->prepare("SELECT profile_picture FROM users WHERE id = ?");
                            $query->bind_param('i', $_SESSION['user_id']);
                            $query->execute();
                            $result = $query->get_result();
                            if ($row = $result->fetch_assoc()) {
                                $profile_picture = $row['profile_picture'];
                            }
                            $query->close();
                            $conn2->close();
                        } catch (Exception $e) {}
                    }
                    $profile_img_path = '';
                    if (!empty($profile_picture)) {
                        $full_path = $_SERVER['DOCUMENT_ROOT'] . '/osmi_system/assets/uploads/profile/' . $profile_picture;
                        if (file_exists($full_path)) {
                            $profile_img_path = '/osmi_system/assets/uploads/profile/' . $profile_picture;
                        }
                    }
                    ?>
                    <?php if ($profile_img_path): ?>
                        <img src="<?= $profile_img_path ?>?v=<?= time() ?>" alt="<?= htmlspecialchars($user_name) ?>" class="user-avatar-placeholder" style="object-fit:cover; width:38px; height:38px; border-radius:50%;">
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
                    <?php if ($profile_img_path): ?>
                        <img src="<?= $profile_img_path ?>?v=<?= time() ?>" alt="<?= htmlspecialchars($user_name) ?>" class="user-avatar-lg" style="object-fit:cover; width:44px; height:44px; border-radius:50%;">
                    <?php else: ?>
                        <div class="user-avatar-lg">
                            <?= $avatar_letter ?>
                        </div>
                    <?php endif; ?>
                    <div class="dropdown-user-info">
                        <div class="dropdown-user-name"><?= htmlspecialchars($user_name) ?></div>
                        <div class="dropdown-user-role"><?= htmlspecialchars(ucfirst($user_role)) ?></div>
                    </div>
                </div>

                <div class="dropdown-divider"></div>

                <a href="profile.php" class="dropdown-item">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                    <span>My Profile</span>
                </a>
                <a href="settings.php" class="dropdown-item">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83-2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
                    <span>Account Settings</span>
                </a>
                <a href="notifications.php" class="dropdown-item">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                    <span>Notifications</span>
                    <?php if ($unread_count > 0): ?>
                        <span class="badge-unread"><?= $unread_count > 99 ? '99+' : $unread_count ?></span>
                    <?php endif; ?>
                </a>

                <div class="dropdown-divider"></div>

                <a href="../logout.php" class="dropdown-item text-danger" onclick="return confirmLogout(event)">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                    <span>Sign Out</span>
                </a>
            </div>
        </div>
    </div>
</header>

<!-- ========================================== -->
<!-- STYLES                                     -->
<!-- ========================================== -->
<style>
/* ==========================================
   DESIGN SYSTEM - MINIMAL
========================================== */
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

/* ==========================================
   TOPBAR BASE
========================================== */
.app-topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 0 24px;
    height: 64px;
    background: linear-gradient(135deg, #ffffff 0%, #fafbfc 100%);
    border-bottom: 1px solid var(--osmi-gray-200);
    box-shadow: 0 2px 12px rgba(0, 0, 0, 0.03);
    position: sticky;
    top: 0;
    z-index: 1040;
    gap: 12px;
    margin-left: 260px;
    transition: margin-left 0.35s cubic-bezier(0.16, 1, 0.3, 1);
}

.app-sidebar[data-collapsed="true"] ~ .app-topbar {
    margin-left: 72px;
}

@media (max-width: 992px) {
    .app-topbar {
        margin-left: 0 !important;
        padding: 0 16px;
        height: 60px;
    }
}

.topbar-left {
    display: flex;
    align-items: center;
    gap: 12px;
    flex: 1;
    min-width: 0;
}

.topbar-right {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-shrink: 0;
}

/* ==========================================
   HAMBURGER TOGGLE
========================================== */
.hamburger-toggle {
    display: none;
    background: transparent;
    border: none;
    color: var(--osmi-gray-600);
    padding: 6px 8px;
    border-radius: var(--radius-md);
    cursor: pointer;
    transition: background 0.2s, color 0.2s, transform 0.2s;
    line-height: 0;
}
.hamburger-toggle:hover {
    background: var(--osmi-gray-100);
    color: var(--osmi-red);
    transform: scale(1.04);
}
@media (max-width: 992px) {
    .hamburger-toggle {
        display: block !important;
    }
}

/* ==========================================
   PAGE TITLE & BREADCRUMB
========================================== */
.page-title-area {
    display: flex;
    flex-direction: column;
    gap: 2px;
    min-width: 0;
}
.page-title {
    font-size: 1.1rem;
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
    height: 20px;
    background: var(--osmi-red);
    border-radius: 4px;
    margin-right: 10px;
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
    font-weight: 500;
}
.breadcrumb-item + .breadcrumb-item::before {
    content: '/';
    color: var(--osmi-gray-300);
    padding: 0 4px;
}
@media (max-width: 768px) {
    .page-title { font-size: 1rem; }
    .breadcrumb { display: none; }
}

/* ==========================================
   NOTIFICATION BELL
========================================== */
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
    line-height: 0;
    display: flex;
    align-items: center;
    justify-content: center;
}
.bell-btn:hover {
    background: var(--osmi-gray-100);
    color: var(--osmi-red);
    transform: scale(1.04);
}
.bell-btn svg {
    stroke: currentColor;
}
.bell-badge {
    position: absolute;
    top: 4px;
    right: 4px;
    background: var(--osmi-red);
    color: #fff;
    font-size: 0.5rem;
    font-weight: 700;
    padding: 1px 6px;
    border-radius: 30px;
    min-width: 16px;
    height: 16px;
    display: flex;
    align-items: center;
    justify-content: center;
    border: 2px solid #fff;
    box-shadow: 0 2px 8px rgba(201, 34, 44, 0.3);
    line-height: 1;
    animation: pulse-badge 3s ease-in-out infinite;
}
@keyframes pulse-badge {
    0%, 100% { transform: scale(1); }
    50% { transform: scale(1.08); }
}

/* ==========================================
   NOTIFICATION DROPDOWN
========================================== */
.notification-dropdown {
    position: absolute;
    top: calc(100% + 12px);
    right: -10px;
    width: 380px;
    max-height: 500px;
    background: #ffffff;
    border: 1px solid var(--osmi-gray-200);
    border-radius: var(--radius-lg);
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.1);
    display: none;
    flex-direction: column;
    overflow: hidden;
    z-index: 1060;
    animation: dropdown-appear 0.2s ease forwards;
}
.notification-dropdown.show {
    display: flex;
}
@keyframes dropdown-appear {
    from { opacity: 0; transform: translateY(-8px) scale(0.98); }
    to { opacity: 1; transform: translateY(0) scale(1); }
}
.dropdown-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 12px 16px;
    border-bottom: 1px solid var(--osmi-gray-200);
    font-weight: 600;
    font-size: 0.8rem;
    color: var(--osmi-gray-800);
}
.dropdown-header span svg {
    stroke: var(--osmi-red);
}
.mark-read-link {
    font-size: 0.65rem;
    color: var(--osmi-gray-500);
    text-decoration: none;
    font-weight: 500;
    transition: color 0.2s;
    display: flex;
    align-items: center;
}
.mark-read-link:hover {
    color: var(--osmi-red);
}
.notification-list {
    flex: 1;
    overflow-y: auto;
    padding: 4px 0;
    max-height: 340px;
}
.notification-list::-webkit-scrollbar { width: 4px; }
.notification-list::-webkit-scrollbar-thumb { background: var(--osmi-gray-300); border-radius: 10px; }
.loading-state {
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 40px 16px;
    color: var(--osmi-gray-500);
    font-size: 0.8rem;
    gap: 12px;
}
.spinner {
    width: 20px;
    height: 20px;
    border: 2px solid var(--osmi-gray-200);
    border-top: 2px solid var(--osmi-red);
    border-radius: 50%;
    animation: spin 0.8s linear infinite;
}
@keyframes spin { to { transform: rotate(360deg); } }
.notification-item {
    display: flex;
    padding: 10px 16px;
    gap: 12px;
    cursor: pointer;
    transition: background 0.2s ease;
    border-left: 3px solid transparent;
    align-items: flex-start;
}
.notification-item:hover {
    background: var(--osmi-gray-50);
}
.notification-item.unread {
    background: rgba(10, 43, 94, 0.04);
    border-left-color: var(--osmi-red);
}
.notif-icon {
    font-size: 1rem;
    width: 24px;
    text-align: center;
    margin-top: 2px;
    flex-shrink: 0;
    color: var(--osmi-gray-500);
}
.notification-item.unread .notif-icon {
    color: var(--osmi-red);
}
.notif-content {
    flex: 1;
    min-width: 0;
}
.notif-title {
    font-weight: 600;
    font-size: 0.8rem;
    color: var(--osmi-gray-800);
}
.notif-message {
    font-size: 0.72rem;
    color: var(--osmi-gray-600);
    line-height: 1.4;
    margin-top: 2px;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}
.notif-time {
    font-size: 0.6rem;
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
.empty-state svg {
    width: 48px;
    height: 48px;
    stroke: var(--osmi-gray-300);
    opacity: 0.5;
    display: block;
    margin: 0 auto 12px;
}
.empty-state h6 {
    font-weight: 600;
    color: var(--osmi-gray-700);
    margin: 0 0 4px;
}
.empty-state p {
    margin: 0;
    font-size: 0.75rem;
}
.dropdown-footer {
    padding: 10px 16px;
    border-top: 1px solid var(--osmi-gray-200);
}
.dropdown-footer .btn {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    background: var(--osmi-red);
    border: none;
    color: #fff;
    border-radius: var(--radius-md);
    padding: 6px 14px;
    font-size: 0.75rem;
    font-weight: 600;
    width: 100%;
    transition: background 0.2s, transform 0.1s;
}
.dropdown-footer .btn:hover {
    background: var(--osmi-red-dark);
    transform: translateY(-1px);
}
@media (max-width: 768px) {
    .notification-dropdown { width: calc(100vw - 32px); right: -8px; max-height: 460px; }
}

/* ==========================================
   USER DROPDOWN
========================================== */
.user-dropdown-wrapper {
    position: relative;
}
.user-dropdown-btn {
    background: transparent;
    border: none;
    padding: 0;
    cursor: pointer;
    border-radius: 50%;
    transition: transform 0.2s, box-shadow 0.2s;
    outline: none;
    line-height: 0;
}
.user-dropdown-btn:hover {
    transform: scale(1.05);
    box-shadow: 0 0 0 4px rgba(201, 34, 44, 0.1);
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
    background: linear-gradient(135deg, var(--osmi-red), var(--osmi-red-dark));
    border: 2px solid var(--osmi-gray-200);
    box-shadow: 0 2px 8px rgba(201, 34, 44, 0.15);
    transition: border-color 0.2s, box-shadow 0.2s;
}
.user-dropdown-btn:hover .user-avatar-placeholder {
    border-color: var(--osmi-red);
    box-shadow: 0 4px 16px rgba(201, 34, 44, 0.2);
}
.online-indicator {
    position: absolute;
    bottom: 1px;
    right: 1px;
    width: 11px;
    height: 11px;
    border-radius: 50%;
    background: #16A34A;
    border: 2px solid #ffffff;
    box-shadow: 0 0 0 2px rgba(22, 163, 74, 0.2);
    animation: pulse-dot 2s ease-in-out infinite;
}
@keyframes pulse-dot {
    0%, 100% { box-shadow: 0 0 0 2px rgba(22, 163, 74, 0.2); }
    50% { box-shadow: 0 0 0 6px rgba(22, 163, 74, 0.06); }
}
.user-dropdown-menu {
    position: absolute;
    top: calc(100% + 12px);
    right: -10px;
    width: 260px;
    background: #ffffff;
    border: 1px solid var(--osmi-gray-200);
    border-radius: var(--radius-lg);
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.1);
    display: none;
    overflow: hidden;
    z-index: 1060;
    animation: dropdown-appear 0.2s ease forwards;
}
.user-dropdown-menu.show {
    display: block;
}
.dropdown-user-header {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 14px 16px;
    border-bottom: 1px solid var(--osmi-gray-200);
}
.user-avatar-lg {
    width: 44px;
    height: 44px;
    border-radius: 50%;
    background: linear-gradient(135deg, var(--osmi-red), var(--osmi-red-dark));
    color: #fff;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    font-size: 1.1rem;
    flex-shrink: 0;
    border: 2px solid var(--osmi-gray-200);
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
.dropdown-divider {
    height: 1px;
    background: var(--osmi-gray-200);
    margin: 6px 12px;
}
.dropdown-item {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 8px 16px;
    margin: 2px 8px;
    border-radius: var(--radius-md);
    color: var(--osmi-gray-600);
    text-decoration: none;
    transition: all var(--transition);
    font-size: 0.8rem;
    font-weight: 500;
}
.dropdown-item:hover {
    background: var(--osmi-gray-50);
    color: var(--osmi-red);
    padding-left: 20px;
}
.dropdown-item svg {
    width: 18px;
    height: 18px;
    stroke: var(--osmi-gray-400);
    transition: stroke 0.2s;
    flex-shrink: 0;
}
.dropdown-item:hover svg {
    stroke: var(--osmi-red);
}
.dropdown-item.text-danger {
    color: #dc2626;
}
.dropdown-item.text-danger:hover {
    background: rgba(220, 38, 38, 0.06);
    color: #b91c1c;
}
.dropdown-item.text-danger:hover svg {
    stroke: #b91c1c;
}
.badge-unread {
    margin-left: auto;
    background: var(--osmi-red);
    color: #fff;
    font-size: 0.55rem;
    font-weight: 700;
    padding: 1px 8px;
    border-radius: 30px;
    min-width: 18px;
    text-align: center;
    line-height: 1.4;
}
@media (max-width: 768px) {
    .user-dropdown-menu { width: calc(100vw - 32px); right: -8px; }
}

/* ==========================================
   RESPONSIVE
========================================== */
@media (max-width: 992px) {
    .app-topbar { margin-left: 0; padding: 0 16px; height: 60px; }
}
@media (max-width: 480px) {
    .app-topbar { padding: 0 12px; height: 54px; }
    .page-title { font-size: 0.85rem; }
    .hamburger-toggle { padding: 4px 6px; }
    .bell-btn { padding: 6px 8px; }
    .user-avatar-wrapper { width: 32px; height: 32px; }
    .user-avatar-placeholder { width: 32px; height: 32px; font-size: 0.75rem; }
    .online-indicator { width: 9px; height: 9px; border-width: 2px; }
    .topbar-right { gap: 8px; }
}
</style>

<!-- ========================================== -->
<!-- SCRIPTS (unchanged)                       -->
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
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                                    ${escapeHtml(notif.time_ago)}
                                </div>
                            </div>
                        </div>
                    `;
                });
                list.innerHTML = html;
            } else {
                list.innerHTML = `
                    <div class="empty-state">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                        <h6>No notifications</h6>
                        <p>You're all caught up!</p>
                    </div>
                `;
            }
        })
        .catch(() => {
            list.innerHTML = `
                <div class="empty-state">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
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
            'applicants.php': 'Applicants',
            'applicant_view.php': 'Applicant Profile',
            'applicant_edit.php': 'Edit Applicant',
            'documents.php': 'Documents',
            'document_checklist.php': 'Document Checklist',
            'reports.php': 'Reports',
            'settings.php': 'Settings',
            'users.php': 'User Management',
            'user_edit.php': 'Edit User',
            'notifications.php': 'Notifications',
            'deployment.php': 'Deployment',
            'deployment_view.php': 'Deployment Details',
            'audit_trail.php': 'Audit Trail',
            'profile.php': 'My Profile',
            'add_user.php': 'Add User'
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