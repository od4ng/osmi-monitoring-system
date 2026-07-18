<?php
// ==========================================
// ADMIN SIDEBAR - BLUE THEME
// ✅ UPDATED: Blue gradient background, white circular logo
// ✅ Collapsed state shows only logo, avatar, and icons
// ✅ Removed search bar and collapse tooltip
// ✅ Profile picture displayed if uploaded
// ✅ Logo and avatar same size (36px collapsed, 40px expanded)
// ✅ NO BACKEND LOGIC CHANGED
// ==========================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$current_page = basename($_SERVER['PHP_SELF']);

$is_admin = false;
if (function_exists('isAdminUser')) {
    $is_admin = isAdminUser();
} elseif (isset($_SESSION['role']) && strtolower($_SESSION['role']) === 'admin') {
    $is_admin = true;
}

$user_name = $_SESSION['full_name'] ?? 'User';
$user_role = $_SESSION['role'] ?? 'Staff';
$avatar_letter = strtoupper(substr($user_name, 0, 1));

// Fetch profile picture
$profile_picture = null;
if (isset($_SESSION['user_id']) && function_exists('getConnection')) {
    try {
        $conn = getConnection();
        $query = $conn->prepare("SELECT profile_picture FROM users WHERE id = ?");
        $query->bind_param('i', $_SESSION['user_id']);
        $query->execute();
        $result = $query->get_result();
        if ($row = $result->fetch_assoc()) {
            $profile_picture = $row['profile_picture'];
        }
        $query->close();
        $conn->close();
    } catch (Exception $e) {
        $profile_picture = null;
    }
}

$profile_image_path = '';
if (!empty($profile_picture)) {
    $full_path = $_SERVER['DOCUMENT_ROOT'] . '/osmi_system/assets/uploads/profile/' . $profile_picture;
    if (file_exists($full_path)) {
        $profile_image_path = '/osmi_system/assets/uploads/profile/' . $profile_picture;
    }
}

if (!function_exists('isActive')) {
    function isActive($pages, $current) {
        if (!is_array($pages)) {
            $pages = [$pages];
        }
        return in_array($current, $pages) ? 'active' : '';
    }
}
?>

<aside class="app-sidebar" id="appSidebar" data-collapsed="false">

    <!-- Mobile overlay -->
    <div class="sidebar-overlay" onclick="closeSidebar()"></div>

    <!-- ===== SIDEBAR HEADER ===== -->
    <div class="sidebar-header">
        <div class="brand">
            <div class="brand-logo-wrapper">
                <img src="../assets/images/logo.png" alt="OSMI" class="brand-logo">
            </div>
            <span class="brand-name">OSMI</span>
            <span class="brand-full">Portal</span>
        </div>
        <div class="sidebar-header-actions">
            <button class="sidebar-toggle-btn" onclick="toggleCollapse()" aria-label="Toggle sidebar collapse">
                <i class="bi bi-chevron-left"></i>
            </button>
            
        </div>
    </div>

    <!-- ===== USER PROFILE ===== -->
    <div class="sidebar-user">
        <div class="user-avatar-container">
            <?php if ($profile_image_path): ?>
                <img src="<?= $profile_image_path ?>?v=<?= time() ?>" alt="Profile" class="user-avatar">
            <?php else: ?>
                <div class="user-avatar">
                    <?= $avatar_letter ?>
                </div>
            <?php endif; ?>
            <span class="status-dot"></span>
        </div>
        <div class="user-info">
            <div class="user-name"><?= htmlspecialchars($user_name) ?></div>
            <div class="user-role"><?= htmlspecialchars(ucfirst($user_role)) ?></div>
        </div>
    </div>

    <!-- ===== NAVIGATION ===== -->
    <nav class="sidebar-nav" aria-label="Main Navigation">

        <!-- MAIN GROUP -->
        <div class="nav-group">
            <div class="nav-group-header" onclick="toggleGroup(this)">
                <span class="nav-group-label">Main</span>
                <i class="bi bi-chevron-down group-toggle-icon"></i>
            </div>
            <div class="nav-group-body">
                <a href="index.php" class="nav-link <?= isActive('index.php', $current_page) ?>">
                    <span class="nav-icon"><i class="bi bi-grid-1x2-fill"></i></span>
                    <span class="nav-label">Dashboard</span>
                </a>
                <a href="applicants.php" class="nav-link <?= isActive(['applicants.php', 'applicant_view.php', 'applicant_edit.php'], $current_page) ?>">
                    <span class="nav-icon"><i class="bi bi-people-fill"></i></span>
                    <span class="nav-label">Applicants</span>
                </a>
                <a href="deployment.php" class="nav-link <?= isActive(['deployment.php', 'deployment_view.php'], $current_page) ?>">
                    <span class="nav-icon"><i class="bi bi-airplane-engines-fill"></i></span>
                    <span class="nav-label">Deployment</span>
                </a>
                <a href="documents.php" class="nav-link <?= isActive(['documents.php', 'document_checklist.php'], $current_page) ?>">
                    <span class="nav-icon"><i class="bi bi-file-earmark-text-fill"></i></span>
                    <span class="nav-label">Documents</span>
                </a>
            </div>
        </div>

        <!-- MANAGEMENT GROUP -->
        <div class="nav-group">
            <div class="nav-group-header" onclick="toggleGroup(this)">
                <span class="nav-group-label">Management</span>
                <i class="bi bi-chevron-down group-toggle-icon"></i>
            </div>
            <div class="nav-group-body">
                <a href="reports.php" class="nav-link <?= isActive('reports.php', $current_page) ?>">
                    <span class="nav-icon"><i class="bi bi-bar-chart-line-fill"></i></span>
                    <span class="nav-label">Reports</span>
                </a>
                <a href="audit_trail.php" class="nav-link <?= isActive(['audit_trail.php', 'audit_log.php'], $current_page) ?>">
                    <span class="nav-icon"><i class="bi bi-shield-lock-fill"></i></span>
                    <span class="nav-label">Audit Trail</span>
                </a>
            </div>
        </div>

        <!-- SYSTEM GROUP (Admin only) -->
        <?php if ($is_admin): ?>
        <div class="nav-group">
            <div class="nav-group-header" onclick="toggleGroup(this)">
                <span class="nav-group-label">System</span>
                <i class="bi bi-chevron-down group-toggle-icon"></i>
            </div>
            <div class="nav-group-body">
                <a href="users.php" class="nav-link <?= isActive(['users.php', 'user_edit.php'], $current_page) ?>">
                    <span class="nav-icon"><i class="bi bi-person-gear"></i></span>
                    <span class="nav-label">Users</span>
                </a>
                <a href="settings.php" class="nav-link <?= isActive('settings.php', $current_page) ?>">
                    <span class="nav-icon"><i class="bi bi-sliders"></i></span>
                    <span class="nav-label">Settings</span>
                </a>
            </div>
        </div>
        <?php endif; ?>

        <div class="nav-spacer"></div>
    </nav>

    <!-- ===== SIDEBAR FOOTER ===== -->
    <div class="sidebar-footer">
        <a href="../logout.php" class="nav-link logout-link" onclick="return confirmLogout(event)">
            <span class="nav-icon"><i class="bi bi-box-arrow-right"></i></span>
            <span class="nav-label">Sign Out</span>
        </a>
        <div class="sidebar-meta">
            <span class="version">v2.0.1</span>
            <span class="env">Production</span>
        </div>
    </div>

</aside>

<style>
/* ==========================================================
   DESIGN SYSTEM - BLUE SIDEBAR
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
    --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -2px rgba(0, 0, 0, 0.1);
    --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -4px rgba(0, 0, 0, 0.1);
    --radius-md: 0.75rem;
    --radius-lg: 1rem;
    --transition: all 0.3s cubic-bezier(0.16, 1, 0.3, 1);
}

/* ==========================================================
   SIDEBAR BASE - BLUE BACKGROUND
   ========================================================== */
.app-sidebar {
    position: fixed;
    top: 0;
    left: 0;
    height: 100vh;
    width: 260px;
    background: linear-gradient(180deg, var(--osmi-blue) 0%, var(--osmi-blue-light) 100%);
    display: flex;
    flex-direction: column;
    z-index: 1050;
    border-right: 1px solid rgba(255, 255, 255, 0.08);
    box-shadow: 4px 0 30px rgba(0, 0, 0, 0.25);
    transition: width 0.3s cubic-bezier(0.16, 1, 0.3, 1), transform 0.3s cubic-bezier(0.16, 1, 0.3, 1);
    overflow: hidden;
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
    color: #fff;
}

/* ==========================================================
   COLLAPSED STATE - Logo (no text), Avatar, Icons Only
   ========================================================== */
.app-sidebar[data-collapsed="true"] {
    width: 72px;
}

/* Hide text labels, keep icons */
.app-sidebar[data-collapsed="true"] .brand-full,
.app-sidebar[data-collapsed="true"] .user-info,
.app-sidebar[data-collapsed="true"] .nav-label,
.app-sidebar[data-collapsed="true"] .nav-badge,
.app-sidebar[data-collapsed="true"] .nav-group-label,
.app-sidebar[data-collapsed="true"] .sidebar-meta,
.app-sidebar[data-collapsed="true"] .sidebar-footer .nav-label,
.app-sidebar[data-collapsed="true"] .brand-name {
    display: none !important;
}

/* Keep only the circular logo */
.app-sidebar[data-collapsed="true"] .brand-logo-wrapper {
    width: 36px;
    height: 36px;
    margin: 0 auto;
}
.app-sidebar[data-collapsed="true"] .brand-logo {
    width: 24px;
    height: 24px;
}

/* Keep navigation icons centered */
.app-sidebar[data-collapsed="true"] .nav-link {
    padding: 10px;
    justify-content: center;
    gap: 0;
}
.app-sidebar[data-collapsed="true"] .nav-link .nav-icon {
    margin: 0;
    font-size: 1.2rem;
}

/* Keep user avatar centered and same size as logo */
.app-sidebar[data-collapsed="true"] .sidebar-user {
    padding: 12px 0;
    justify-content: center;
    gap: 0;
}
.app-sidebar[data-collapsed="true"] .user-avatar-container {
    width: 36px;
    height: 36px;
    margin: 0 auto;
}
.app-sidebar[data-collapsed="true"] .user-avatar {
    width: 36px;
    height: 36px;
    font-size: 0.8rem;
}
.app-sidebar[data-collapsed="true"] .user-avatar-container img.user-avatar {
    width: 36px;
    height: 36px;
}

/* Keep header centered with only logo */
.app-sidebar[data-collapsed="true"] .sidebar-header {
    padding: 14px 0;
    justify-content: center;
    gap: 0;
}
.app-sidebar[data-collapsed="true"] .sidebar-header .brand {
    gap: 0;
    justify-content: center;
}

/* Rotate toggle icon */
.app-sidebar[data-collapsed="true"] .sidebar-toggle-btn i {
    transform: rotate(180deg);
}

/* Keep nav groups expanded but show only icons */
.app-sidebar[data-collapsed="true"] .nav-group-body {
    max-height: 500px !important;
}
.app-sidebar[data-collapsed="true"] .nav-group-header .group-toggle-icon {
    display: none;
}
.app-sidebar[data-collapsed="true"] .nav-group-header {
    padding: 0 12px 4px;
    justify-content: center;
}

/* Tooltips for collapsed items (show on hover) */
.app-sidebar[data-collapsed="true"] .nav-link {
    position: relative;
}
.app-sidebar[data-collapsed="true"] .nav-link .nav-label {
    display: none;
}
.app-sidebar[data-collapsed="true"] .nav-link:hover::after {
    content: attr(data-tooltip);
    position: absolute;
    left: 110%;
    top: 50%;
    transform: translateY(-50%);
    background: var(--osmi-gray-900);
    color: #fff;
    padding: 4px 10px;
    border-radius: var(--radius-md);
    font-size: 0.75rem;
    font-weight: 500;
    white-space: nowrap;
    z-index: 1060;
    box-shadow: var(--shadow-md);
    pointer-events: none;
}
.app-sidebar[data-collapsed="true"] .nav-link:hover::before {
    content: '';
    position: absolute;
    left: 100%;
    top: 50%;
    transform: translateY(-50%);
    border: 6px solid transparent;
    border-right-color: var(--osmi-gray-900);
    z-index: 1060;
}

/* ==========================================================
   OVERLAY (mobile)
   ========================================================== */
.sidebar-overlay {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(15, 23, 42, 0.6);
    backdrop-filter: blur(4px);
    z-index: 1049;
    opacity: 0;
    transition: opacity 0.3s ease;
    pointer-events: none;
}

/* ==========================================================
   HEADER
   ========================================================== */
.sidebar-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 18px 20px 14px;
    border-bottom: 1px solid rgba(255, 255, 255, 0.08);
    flex-shrink: 0;
    gap: 8px;
    background: rgba(255, 255, 255, 0.02);
}
.brand {
    display: flex;
    align-items: center;
    gap: 10px;
    overflow: hidden;
}
.brand-logo-wrapper {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: #ffffff;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15);
    transition: var(--transition);
    overflow: hidden;
}
.brand-logo {
    width: 28px;
    height: 28px;
    object-fit: contain;
    display: block;
}
.brand-name {
    font-size: 1.15rem;
    font-weight: 800;
    color: #fff;
    letter-spacing: -0.3px;
    white-space: nowrap;
}
.brand-full {
    font-size: 1.15rem;
    font-weight: 400;
    color: rgba(255, 255, 255, 0.6);
    white-space: nowrap;
}
.sidebar-header-actions {
    display: flex;
    align-items: center;
    gap: 4px;
    flex-shrink: 0;
}
.sidebar-toggle-btn {
    background: transparent;
    border: none;
    color: rgba(255, 255, 255, 0.5);
    padding: 6px;
    cursor: pointer;
    border-radius: var(--radius-md);
    transition: var(--transition);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.1rem;
}
.sidebar-toggle-btn:hover {
    background: rgba(255, 255, 255, 0.08);
    color: #fff;
}
.sidebar-close-btn {
    display: none;
    background: transparent;
    border: none;
    color: rgba(255, 255, 255, 0.5);
    padding: 6px;
    cursor: pointer;
    border-radius: var(--radius-md);
    transition: var(--transition);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.1rem;
}
.sidebar-close-btn:hover {
    background: rgba(255, 255, 255, 0.08);
    color: #fff;
}

/* ==========================================================
   USER PROFILE
   ========================================================== */
.sidebar-user {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 14px 20px 18px 24px;
    border-bottom: 1px solid rgba(255, 255, 255, 0.08);
    flex-shrink: 0;
}
.user-avatar-container {
    position: relative;
    flex-shrink: 0;
    width: 40px;
    height: 40px;
}
.user-avatar {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: linear-gradient(135deg, var(--osmi-red), var(--osmi-red-dark));
    color: #ffffff;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 600;
    font-size: 0.9rem;
    box-shadow: 0 2px 8px rgba(201, 34, 44, 0.2);
    transition: transform var(--transition);
}
.user-avatar:hover {
    transform: scale(1.05);
}
.user-avatar-container img.user-avatar {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    object-fit: cover;
    border: 2px solid rgba(255, 255, 255, 0.15);
}
.status-dot {
    position: absolute;
    bottom: -1px;
    right: -1px;
    width: 11px;
    height: 11px;
    border-radius: 50%;
    background: #22C55E;
    border: 2.5px solid var(--osmi-blue);
    box-shadow: 0 0 0 1px rgba(34, 197, 94, 0.2);
    animation: pulse 2s infinite;
}
@keyframes pulse {
    0%, 100% { box-shadow: 0 0 0 0 rgba(34, 197, 94, 0.4); }
    50% { box-shadow: 0 0 0 4px rgba(34, 197, 94, 0); }
}
.user-info {
    flex: 1;
    min-width: 0;
}
.user-name {
    font-size: 0.85rem;
    font-weight: 600;
    color: #fff;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.user-role {
    font-size: 0.65rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: #f87171;
    background: rgba(201, 34, 44, 0.15);
    padding: 2px 8px;
    border-radius: 4px;
    display: inline-block;
    margin-top: 2px;
}

/* ==========================================================
   NAVIGATION
   ========================================================== */
.sidebar-nav {
    flex: 1;
    padding: 16px 12px;
    overflow-y: auto;
    scrollbar-width: thin;
    scrollbar-color: rgba(255, 255, 255, 0.08) transparent;
}
.sidebar-nav::-webkit-scrollbar {
    width: 4px;
}
.sidebar-nav::-webkit-scrollbar-track {
    background: transparent;
}
.sidebar-nav::-webkit-scrollbar-thumb {
    background: rgba(255, 255, 255, 0.1);
    border-radius: 10px;
}

.nav-group {
    margin-bottom: 24px;
}
.nav-group-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0 12px 8px;
    cursor: pointer;
    user-select: none;
}
.nav-group-label {
    font-size: 0.7rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 1px;
    color: rgba(255, 255, 255, 0.4);
}
.group-toggle-icon {
    font-size: 0.7rem;
    color: rgba(255, 255, 255, 0.4);
    transition: transform 0.3s ease;
}
.nav-group-header.collapsed .group-toggle-icon {
    transform: rotate(-90deg);
}
.nav-group-body {
    overflow: hidden;
    transition: max-height 0.3s ease;
    max-height: 500px;
}
.nav-group-body.collapsed {
    max-height: 0;
}
.nav-link {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 10px 12px;
    margin: 2px 0;
    border-radius: var(--radius-md);
    color: rgba(255, 255, 255, 0.6);
    text-decoration: none;
    font-size: 0.9rem;
    font-weight: 500;
    transition: var(--transition);
    position: relative;
    white-space: nowrap;
}
.nav-link .nav-icon {
    width: 20px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    color: rgba(255, 255, 255, 0.4);
    font-size: 1.1rem;
    transition: var(--transition);
}
.nav-link .nav-label {
    flex: 1;
    overflow: hidden;
    text-overflow: ellipsis;
}
.nav-link .nav-badge {
    font-size: 0.65rem;
    font-weight: 700;
    background: var(--osmi-red);
    color: #fff;
    padding: 2px 8px;
    border-radius: 10px;
    min-width: 20px;
    text-align: center;
    flex-shrink: 0;
}
.nav-link:hover {
    background: rgba(255, 255, 255, 0.08);
    color: #fff;
}
.nav-link:hover .nav-icon {
    color: #fff;
}
.nav-link.active {
    background: rgba(201, 34, 44, 0.12);
    color: #fff;
    font-weight: 600;
}
.nav-link.active .nav-icon {
    color: #f87171;
}
.nav-link.active::before {
    content: '';
    position: absolute;
    left: 0;
    top: 50%;
    transform: translateY(-50%);
    width: 3px;
    height: 24px;
    background: var(--osmi-red);
    border-radius: 0 4px 4px 0;
}
.nav-spacer {
    flex: 1;
    min-height: 20px;
}

/* ==========================================================
   FOOTER
   ========================================================== */
.sidebar-footer {
    padding: 12px 20px 20px;
    border-top: 1px solid rgba(255, 255, 255, 0.08);
    flex-shrink: 0;
}
.logout-link {
    color: rgba(255, 255, 255, 0.5);
    margin-top: 4px;
}
.logout-link:hover {
    background: rgba(220, 38, 38, 0.08);
    color: #f87171;
}
.logout-link:hover .nav-icon {
    color: #f87171;
}
.sidebar-meta {
    display: flex;
    justify-content: space-between;
    padding: 8px 12px 0;
    font-size: 0.65rem;
    color: rgba(255, 255, 255, 0.3);
    letter-spacing: 0.5px;
}
.sidebar-meta .env {
    background: rgba(34, 197, 94, 0.12);
    color: #4ade80;
    padding: 2px 8px;
    border-radius: 4px;
    font-weight: 600;
}

/* ==========================================================
   RESPONSIVE
   ========================================================== */
@media (max-width: 992px) {
    .app-sidebar {
        transform: translateX(-100%);
        width: 280px;
        box-shadow: var(--shadow-lg);
        border-right: none;
    }
    .app-sidebar.open {
        transform: translateX(0);
    }
    .app-sidebar.open + .sidebar-overlay,
    .sidebar-overlay.active {
        display: block;
        opacity: 1;
        pointer-events: auto;
    }
    .sidebar-close-btn {
        display: flex;
    }
    .sidebar-toggle-btn {
        display: none !important;
    }
    .app-sidebar[data-collapsed="true"] {
        width: 280px;
    }
    .app-sidebar[data-collapsed="true"] .brand-full,
    .app-sidebar[data-collapsed="true"] .user-info,
    .app-sidebar[data-collapsed="true"] .nav-label,
    .app-sidebar[data-collapsed="true"] .nav-badge,
    .app-sidebar[data-collapsed="true"] .nav-group-label,
    .app-sidebar[data-collapsed="true"] .sidebar-meta,
    .app-sidebar[data-collapsed="true"] .sidebar-footer .nav-label,
    .app-sidebar[data-collapsed="true"] .brand-name {
        display: block !important;
    }
    .app-sidebar[data-collapsed="true"] .nav-link {
        padding: 10px 12px;
        justify-content: flex-start;
        gap: 12px;
    }
    .app-sidebar[data-collapsed="true"] .sidebar-user {
        padding: 16px 20px;
        justify-content: flex-start;
        gap: 12px;
    }
    .app-sidebar[data-collapsed="true"] .sidebar-header {
        padding: 20px;
        justify-content: space-between;
    }
    .app-sidebar[data-collapsed="true"] .brand-logo-wrapper {
        width: 40px;
        height: 40px;
    }
    .app-sidebar[data-collapsed="true"] .nav-group-body {
        max-height: 500px !important;
    }
    .app-sidebar[data-collapsed="true"] .nav-group-header .group-toggle-icon {
        display: inline-block;
    }
    .app-sidebar[data-collapsed="true"] .nav-link:hover::after,
    .app-sidebar[data-collapsed="true"] .nav-link:hover::before {
        display: none;
    }
}

@media (max-width: 480px) {
    .app-sidebar {
        width: 100%;
        max-width: 320px;
    }
}

/* ==========================================================
   HAMBURGER TOGGLE (for topbar)
   ========================================================== */
.hamburger-toggle {
    display: none;
    background: transparent;
    border: none;
    color: #fff;
    padding: 6px 8px;
    border-radius: var(--radius-md);
    cursor: pointer;
    font-size: 1.5rem;
    transition: var(--transition);
}
.hamburger-toggle:hover {
    background: rgba(255, 255, 255, 0.08);
}
@media (max-width: 992px) {
    .hamburger-toggle {
        display: block !important;
    }
}
</style>

<script>
// ==========================================================
// SIDEBAR TOGGLE (hamburger from topbar)
// ==========================================================
function toggleSidebar() {
    const sidebar = document.getElementById('appSidebar');
    const overlay = document.querySelector('.sidebar-overlay');
    sidebar.classList.toggle('open');
    if (overlay) overlay.classList.toggle('active');
}

function closeSidebar() {
    const sidebar = document.getElementById('appSidebar');
    const overlay = document.querySelector('.sidebar-overlay');
    sidebar.classList.remove('open');
    if (overlay) overlay.classList.remove('active');
}

// Click outside to close (mobile)
document.addEventListener('click', function(e) {
    const sidebar = document.getElementById('appSidebar');
    const toggle = document.querySelector('.hamburger-toggle');
    if (window.innerWidth <= 992) {
        if (sidebar && toggle && !sidebar.contains(e.target) && !toggle.contains(e.target)) {
            closeSidebar();
        }
    }
});

// Escape key closes sidebar
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeSidebar();
    }
});

// ==========================================================
// COLLAPSE / EXPAND - WORKS BOTH WAYS
// ==========================================================
function toggleCollapse() {
    const sidebar = document.getElementById('appSidebar');
    const isCollapsed = sidebar.getAttribute('data-collapsed') === 'true';
    sidebar.setAttribute('data-collapsed', isCollapsed ? 'false' : 'true');
    localStorage.setItem('sidebarCollapsed', isCollapsed ? 'false' : 'true');
}

// Restore collapsed state on load
document.addEventListener('DOMContentLoaded', function() {
    const sidebar = document.getElementById('appSidebar');
    const saved = localStorage.getItem('sidebarCollapsed');
    if (saved === 'true' && window.innerWidth > 992) {
        sidebar.setAttribute('data-collapsed', 'true');
    }
    restoreGroupStates();
});

// ==========================================================
// COLLAPSIBLE NAV GROUPS WITH PERSISTENCE
// ==========================================================
function toggleGroup(headerElement) {
    const body = headerElement.nextElementSibling;
    const icon = headerElement.querySelector('.group-toggle-icon');
    const groupId = headerElement.closest('.nav-group').dataset.groupId || 
                    headerElement.querySelector('.nav-group-label')?.textContent.trim() || 'group';
    
    const isCollapsed = body.classList.contains('collapsed');
    if (isCollapsed) {
        body.classList.remove('collapsed');
        headerElement.classList.remove('collapsed');
        icon.style.transform = 'rotate(0deg)';
        localStorage.setItem('navGroup_' + groupId, 'expanded');
    } else {
        body.classList.add('collapsed');
        headerElement.classList.add('collapsed');
        icon.style.transform = 'rotate(-90deg)';
        localStorage.setItem('navGroup_' + groupId, 'collapsed');
    }
}

function restoreGroupStates() {
    const groups = document.querySelectorAll('.nav-group');
    groups.forEach((group, index) => {
        const header = group.querySelector('.nav-group-header');
        const body = group.querySelector('.nav-group-body');
        if (!header || !body) return;
        const label = header.querySelector('.nav-group-label')?.textContent.trim() || 'group' + index;
        const state = localStorage.getItem('navGroup_' + label);
        const hasActive = body.querySelector('.nav-link.active') !== null;
        if (state === 'collapsed') {
            body.classList.add('collapsed');
            header.classList.add('collapsed');
            const icon = header.querySelector('.group-toggle-icon');
            if (icon) icon.style.transform = 'rotate(-90deg)';
        } else if (state === 'expanded') {
            body.classList.remove('collapsed');
            header.classList.remove('collapsed');
            const icon = header.querySelector('.group-toggle-icon');
            if (icon) icon.style.transform = 'rotate(0deg)';
        } else {
            if (!hasActive) {
                body.classList.add('collapsed');
                header.classList.add('collapsed');
                const icon = header.querySelector('.group-toggle-icon');
                if (icon) icon.style.transform = 'rotate(-90deg)';
            }
        }
    });
}

// ==========================================================
// CONFIRM LOGOUT
// ==========================================================
function confirmLogout(event) {
    if (!confirm('Are you sure you want to sign out?')) {
        event.preventDefault();
        return false;
    }
    return true;
}

// ==========================================================
// KEYBOARD SHORTCUT: ⌘K / Ctrl+K to focus search
// ==========================================================
document.addEventListener('keydown', function(e) {
    if ((e.metaKey || e.ctrlKey) && e.key === 'k') {
        e.preventDefault();
        const searchInput = document.querySelector('.search-input-wrapper input');
        if (searchInput) {
            searchInput.focus();
        }
    }
});

// ==========================================================
// TOOLTIPS FOR COLLAPSED SIDEBAR
// ==========================================================
document.addEventListener('DOMContentLoaded', function() {
    const navLinks = document.querySelectorAll('.nav-link');
    navLinks.forEach(link => {
        const label = link.querySelector('.nav-label');
        if (label) {
            link.setAttribute('data-tooltip', label.textContent.trim());
        }
    });
});
</script>