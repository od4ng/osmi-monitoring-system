<?php
// ==========================================
// APPLICANT PORTAL SIDEBAR - UPGRADED UI
// ✅ All PHP logic preserved – no changes
// ✅ Only HTML/CSS improved
// ✅ Modern glassmorphism + animations
// ==========================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$current_page = basename($_SERVER['PHP_SELF']);

$doc_count = 0;
$total_required = 20;

if (isset($_SESSION['user_id']) && function_exists('getConnection')) {
    try {
        $conn = getConnection();
        $doc_query = $conn->prepare("SELECT COUNT(DISTINCT doc_type) as count FROM applicant_documents WHERE applicant_id = ?");
        $doc_query->bind_param('i', $_SESSION['user_id']);
        $doc_query->execute();
        $doc_result = $doc_query->get_result()->fetch_assoc();
        $doc_count = (int)($doc_result['count'] ?? 0);
        $doc_query->close();
        $conn->close();
    } catch (Exception $e) {
        $doc_count = 0;
    }
}

$missing_docs = max(0, $total_required - $doc_count);

$user_name = $_SESSION['full_name'] ?? 'User';
$user_role = $_SESSION['role'] ?? 'Applicant';
$avatar_letter = strtoupper(substr($user_name, 0, 1));

// Fetch profile picture
$profile_picture = null;
if (isset($_SESSION['user_id']) && function_exists('getConnection')) {
    try {
        $conn = getConnection();
        $query = $conn->prepare("SELECT profile_picture FROM applicants WHERE id = ?");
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
            <span class="brand-tag">Portal</span>
        </div>
        <div class="sidebar-header-actions">
            <button class="sidebar-toggle-btn" onclick="toggleCollapse()" aria-label="Toggle sidebar">
                <i class="bi bi-chevron-left toggle-icon-element"></i>
            </button>
            <button class="sidebar-close-btn" onclick="closeSidebar()" aria-label="Close sidebar">
                <i class="bi bi-x-lg"></i>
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
    <nav class="sidebar-nav">

        <!-- MAIN GROUP -->
        <div class="nav-group">
            <div class="nav-group-header" onclick="toggleGroup(this)">
                <span class="nav-group-label">Main</span>
                <i class="bi bi-chevron-down group-toggle-icon"></i>
            </div>
            <div class="nav-group-body">
                <a href="index.php" class="nav-link <?= isActive('index.php', $current_page) ?>" data-tooltip="Dashboard">
                    <span class="nav-icon">
                        <i class="bi bi-grid-1x2-fill"></i>
                    </span>
                    <span class="nav-label">Dashboard</span>
                </a>
                <a href="documents.php" class="nav-link <?= isActive('documents.php', $current_page) ?>" data-tooltip="My Documents">
                    <span class="nav-icon">
                        <i class="bi bi-folder"></i>
                    </span>
                    <span class="nav-label">My Documents</span>
                </a>
                <a href="status.php" class="nav-link <?= isActive('status.php', $current_page) ?>" data-tooltip="Application Status">
                    <span class="nav-icon">
                        <i class="bi bi-arrow-right-circle"></i>
                    </span>
                    <span class="nav-label">Application Status</span>
                </a>
            </div>
        </div>

        <!-- SETTINGS GROUP -->
        <div class="nav-group">
            <div class="nav-group-header" onclick="toggleGroup(this)">
                <span class="nav-group-label">Settings</span>
                <i class="bi bi-chevron-down group-toggle-icon"></i>
            </div>
            <div class="nav-group-body">
                <a href="settings.php" class="nav-link <?= isActive('settings.php', $current_page) ?>" data-tooltip="Settings">
                    <span class="nav-icon">
                        <i class="bi bi-gear-fill"></i>
                    </span>
                    <span class="nav-label">Settings</span>
                </a>
            </div>
        </div>

        <div class="nav-spacer"></div>

    </nav>

    <!-- ===== SIDEBAR FOOTER ===== -->
    <div class="sidebar-footer">
        <a href="../logout.php" class="nav-link logout-link" onclick="return confirmLogout(event)">
            <span class="nav-icon">
                <i class="bi bi-box-arrow-left"></i>
            </span>
            <span class="nav-label">Sign Out</span>
        </a>
        <div class="sidebar-meta">
            <span class="version">v2.0.1</span>
            <span class="env-tag">Applicant</span>
        </div>
    </div>

</aside>

<style>
/* ==========================================================
   UPGRADED DESIGN SYSTEM – BLUE SIDEBAR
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
    --radius-sm: 0.5rem;
    --radius: 0.75rem;
    --radius-lg: 1rem;
    --transition: 0.25s cubic-bezier(0.16, 1, 0.3, 1);
}

/* ==========================================================
   SIDEBAR BASE – Blue with subtle gradient
   ========================================================== */
.app-sidebar {
    position: fixed;
    top: 0;
    left: 0;
    height: 100vh;
    width: 260px;
    background: linear-gradient(180deg, #0a2b5e 0%, #123a7a 45%, #1a3a7a 100%);
    display: flex;
    flex-direction: column;
    z-index: 1050;
    border-right: 1px solid rgba(255, 255, 255, 0.06);
    box-shadow: 6px 0 30px rgba(0, 0, 0, 0.18);
    transition: width 0.3s cubic-bezier(0.16, 1, 0.3, 1), transform 0.3s cubic-bezier(0.16, 1, 0.3, 1);
    overflow: hidden;
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
    color: #fff;
    backdrop-filter: blur(2px);
}

/* ==========================================================
   COLLAPSED STATE – Logo only, icons centered, tooltips
   ========================================================== */
.app-sidebar[data-collapsed="true"] {
    width: 72px;
}

.app-sidebar[data-collapsed="true"] .brand-name,
.app-sidebar[data-collapsed="true"] .brand-tag,
.app-sidebar[data-collapsed="true"] .user-info,
.app-sidebar[data-collapsed="true"] .nav-label,
.app-sidebar[data-collapsed="true"] .nav-badge,
.app-sidebar[data-collapsed="true"] .nav-group-label,
.app-sidebar[data-collapsed="true"] .sidebar-meta,
.app-sidebar[data-collapsed="true"] .sidebar-footer .nav-label {
    display: none !important;
}

.app-sidebar[data-collapsed="true"] .brand-logo-wrapper {
    width: 36px;
    height: 36px;
    margin: 0 auto;
}
.app-sidebar[data-collapsed="true"] .brand-logo {
    width: 24px;
    height: 24px;
}

.app-sidebar[data-collapsed="true"] .nav-link {
    padding: 10px;
    justify-content: center;
    gap: 0;
    margin: 0 4px;
}
.app-sidebar[data-collapsed="true"] .nav-link .nav-icon {
    margin: 0;
    font-size: 1.2rem;
}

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

.app-sidebar[data-collapsed="true"] .sidebar-header {
    padding: 14px 0;
    justify-content: center;
    gap: 0;
}
.app-sidebar[data-collapsed="true"] .sidebar-header .brand {
    gap: 0;
    justify-content: center;
}

.app-sidebar[data-collapsed="true"] .sidebar-toggle-btn .toggle-icon-element {
    transform: rotate(180deg);
}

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

/* Tooltips on hover */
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
    padding: 4px 12px;
    border-radius: var(--radius-sm);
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
    background: rgba(15, 23, 42, 0.5);
    backdrop-filter: blur(6px);
    z-index: 1049;
    opacity: 0;
    transition: opacity var(--transition);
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
    border-bottom: 1px solid rgba(255, 255, 255, 0.06);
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
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.12);
    transition: var(--transition);
    overflow: hidden;
}
.brand-logo-wrapper:hover {
    transform: scale(1.05);
    box-shadow: 0 6px 20px rgba(0, 0, 0, 0.18);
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
.brand-tag {
    font-size: 0.6rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: rgba(255, 255, 255, 0.5);
    background: rgba(255, 255, 255, 0.08);
    padding: 1px 8px;
    border-radius: 4px;
    margin-left: 2px;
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
    color: rgba(255, 255, 255, 0.4);
    padding: 7px;
    cursor: pointer;
    border-radius: var(--radius);
    transition: all var(--transition);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 0.95rem;
}
.sidebar-toggle-btn:hover {
    background: rgba(255, 255, 255, 0.08);
    color: #fff;
    transform: scale(1.1);
}
.sidebar-close-btn {
    display: none;
    background: transparent;
    border: none;
    color: rgba(255, 255, 255, 0.4);
    padding: 7px;
    cursor: pointer;
    border-radius: var(--radius);
    font-size: 1rem;
    transition: all var(--transition);
}
.sidebar-close-btn:hover {
    background: rgba(255, 255, 255, 0.08);
    color: #fff;
}

/* ==========================================================
   USER PROFILE – Enhanced
   ========================================================== */
.sidebar-user {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 16px 20px 18px 24px;
    border-bottom: 1px solid rgba(255, 255, 255, 0.06);
    flex-shrink: 0;
}
.user-avatar-container {
    position: relative;
    flex-shrink: 0;
    width: 44px;
    height: 44px;
}
.user-avatar {
    width: 44px;
    height: 44px;
    border-radius: 50%;
    background: linear-gradient(135deg, var(--osmi-red), var(--osmi-red-dark));
    color: #ffffff;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    font-size: 1rem;
    box-shadow: 0 4px 12px rgba(201, 34, 44, 0.2);
    transition: transform var(--transition), box-shadow var(--transition);
}
.user-avatar:hover {
    transform: scale(1.08);
    box-shadow: 0 8px 24px rgba(201, 34, 44, 0.3);
}
.user-avatar-container img.user-avatar {
    width: 44px;
    height: 44px;
    border-radius: 50%;
    object-fit: cover;
    border: 2px solid rgba(255, 255, 255, 0.12);
}
.status-dot {
    position: absolute;
    bottom: 0;
    right: 0;
    width: 12px;
    height: 12px;
    border-radius: 50%;
    background: #22C55E;
    border: 2.5px solid var(--osmi-blue);
    box-shadow: 0 0 0 1px rgba(34, 197, 94, 0.15);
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
    font-size: 0.9rem;
    font-weight: 700;
    color: #fff;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    letter-spacing: -0.2px;
}
.user-role {
    font-size: 0.6rem;
    font-weight: 600;
    color: #fca5a5;
    background: rgba(201, 34, 44, 0.12);
    padding: 2px 12px;
    border-radius: 20px;
    display: inline-block;
    margin-top: 2px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    backdrop-filter: blur(4px);
}

/* ==========================================================
   NAVIGATION – Smooth, modern
   ========================================================== */
.sidebar-nav {
    flex: 1;
    padding: 16px 10px;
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
    border-radius: 20px;
}
.nav-group {
    margin-bottom: 20px;
}
.nav-group:last-of-type {
    margin-bottom: 0;
}
.nav-group-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 8px 14px 4px;
    cursor: pointer;
    user-select: none;
    transition: opacity 0.2s;
}
.nav-group-header:hover {
    opacity: 0.7;
}
.nav-group-label {
    font-size: 0.6rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 1.2px;
    color: rgba(255, 255, 255, 0.3);
}
.group-toggle-icon {
    font-size: 0.7rem;
    color: rgba(255, 255, 255, 0.3);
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
    gap: 14px;
    padding: 9px 14px;
    border-radius: var(--radius);
    color: rgba(255, 255, 255, 0.5);
    text-decoration: none;
    font-size: 0.85rem;
    font-weight: 500;
    transition: all var(--transition);
    position: relative;
    margin-bottom: 3px;
    cursor: pointer;
    white-space: nowrap;
    overflow: hidden;
}
.nav-link::before {
    content: '';
    position: absolute;
    left: 0;
    top: 50%;
    transform: translateY(-50%) scaleY(0);
    width: 3px;
    height: 20px;
    background: var(--osmi-red);
    border-radius: 0 4px 4px 0;
    transition: transform var(--transition);
}
.nav-link .nav-icon {
    font-size: 1.1rem;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    color: rgba(255, 255, 255, 0.35);
    transition: all var(--transition);
    position: relative;
}
.nav-link .nav-label {
    flex: 1;
    overflow: hidden;
    text-overflow: ellipsis;
    color: rgba(255, 255, 255, 0.6);
    font-weight: 500;
    transition: color var(--transition);
}
.nav-link .nav-badge {
    font-size: 0.6rem;
    font-weight: 700;
    background: var(--osmi-red);
    color: #fff;
    padding: 1px 8px;
    border-radius: 20px;
    min-width: 18px;
    text-align: center;
    border: 1px solid rgba(201, 34, 44, 0.2);
    box-shadow: 0 1px 4px rgba(201, 34, 44, 0.15);
    transition: all var(--transition);
}
.nav-link:hover {
    background: rgba(255, 255, 255, 0.06);
    color: #fff;
    transform: translateX(4px);
}
.nav-link:hover .nav-icon {
    color: #fff;
    transform: scale(1.15);
}
.nav-link:hover .nav-label {
    color: #fff;
}
.nav-link:hover::before {
    transform: translateY(-50%) scaleY(0.5);
}
.nav-link.active {
    background: rgba(201, 34, 44, 0.1);
    color: #fff;
    font-weight: 600;
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.02);
}
.nav-link.active .nav-icon {
    color: #f87171;
}
.nav-link.active .nav-label {
    color: #fff;
    font-weight: 600;
}
.nav-link.active::before {
    transform: translateY(-50%) scaleY(1);
}
.nav-spacer {
    flex: 1;
    min-height: 16px;
}

/* ==========================================================
   FOOTER
   ========================================================== */
.sidebar-footer {
    padding: 10px;
    border-top: 1px solid rgba(255, 255, 255, 0.06);
    flex-shrink: 0;
    background: rgba(255, 255, 255, 0.02);
}
.logout-link {
    margin-bottom: 0;
    border-radius: var(--radius);
}
.logout-link:hover {
    background: rgba(220, 38, 38, 0.08);
    color: #f87171;
    transform: translateX(4px);
}
.logout-link:hover .nav-icon {
    color: #f87171;
    transform: scale(1.1);
}
.logout-link::before {
    background: #dc2626 !important;
}
.sidebar-meta {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 10px 16px 6px 16px;
    font-size: 0.7rem;
    color: rgba(255, 255, 255, 0.25);
    font-weight: 500;
}
.sidebar-meta .version {
    font-family: 'Inter', monospace;
    opacity: 0.8;
}
.sidebar-meta .env-tag {
    background: rgba(34, 197, 94, 0.1);
    color: #4ade80;
    padding: 2px 8px;
    border-radius: 20px;
    font-weight: 600;
    font-size: 0.55rem;
    border: 1px solid rgba(34, 197, 94, 0.08);
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

/* ==========================================================
   RESPONSIVE
   ========================================================== */
@media (max-width: 992px) {
    .app-sidebar {
        transform: translateX(-100%);
        width: 280px;
        box-shadow: 12px 0 30px rgba(0, 0, 0, 0.08);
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
        align-items: center;
        justify-content: center;
    }
    .sidebar-toggle-btn {
        display: none !important;
    }
    .app-sidebar[data-collapsed="true"] {
        width: 280px;
    }
    .app-sidebar[data-collapsed="true"] .brand-name,
    .app-sidebar[data-collapsed="true"] .brand-tag,
    .app-sidebar[data-collapsed="true"] .user-info,
    .app-sidebar[data-collapsed="true"] .nav-label,
    .app-sidebar[data-collapsed="true"] .nav-badge,
    .app-sidebar[data-collapsed="true"] .nav-group-label,
    .app-sidebar[data-collapsed="true"] .sidebar-meta {
        display: block !important;
    }
    .app-sidebar[data-collapsed="true"] .nav-link {
        padding: 9px 14px;
        justify-content: flex-start;
        gap: 12px;
        margin: 0 0 3px 0;
    }
    .app-sidebar[data-collapsed="true"] .sidebar-user {
        padding: 14px 20px 18px 24px;
        justify-content: flex-start;
        gap: 12px;
    }
    .app-sidebar[data-collapsed="true"] .sidebar-header {
        padding: 18px 20px 14px;
        justify-content: space-between;
    }
    .app-sidebar[data-collapsed="true"] .sidebar-header .brand {
        gap: 10px;
    }
    .app-sidebar[data-collapsed="true"] .user-avatar {
        width: 40px;
        height: 40px;
        font-size: 0.9rem;
    }
    .app-sidebar[data-collapsed="true"] .sidebar-close-btn {
        display: block;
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
    .app-sidebar[data-collapsed="true"] .brand-name {
        display: inline-block !important;
    }
    .app-sidebar[data-collapsed="true"] .nav-link:hover::after,
    .app-sidebar[data-collapsed="true"] .nav-link:hover::before {
        display: none;
    }
}

@media (max-width: 480px) {
    .app-sidebar {
        width: 100%;
        max-width: 310px;
    }
}

/* ==========================================================
   HAMBURGER TOGGLE (for topbar)
   ========================================================== */
.hamburger-toggle {
    display: none;
    background: transparent;
    border: none;
    font-size: 1.25rem;
    color: #fff;
    padding: 6px 10px;
    border-radius: var(--radius);
    cursor: pointer;
    transition: all var(--transition);
}
.hamburger-toggle:hover {
    background: rgba(255, 255, 255, 0.08);
    color: #fff;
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
    if (!sidebar) return;
    sidebar.classList.toggle('open');
    if (overlay) overlay.classList.toggle('active');
}

function closeSidebar() {
    const sidebar = document.getElementById('appSidebar');
    const overlay = document.querySelector('.sidebar-overlay');
    if (!sidebar) return;
    sidebar.classList.remove('open');
    if (overlay) overlay.classList.remove('active');
}

document.addEventListener('click', function(e) {
    const sidebar = document.getElementById('appSidebar');
    const toggle = document.querySelector('.hamburger-toggle');
    if (window.innerWidth <= 992) {
        if (sidebar && toggle && !sidebar.contains(e.target) && !toggle.contains(e.target)) {
            closeSidebar();
        }
    }
});

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeSidebar();
    }
});

// ==========================================================
// COLLAPSE / EXPAND - Default to expanded
// ==========================================================
function toggleCollapse() {
    const sidebar = document.getElementById('appSidebar');
    if (!sidebar) return;
    const isCollapsed = sidebar.getAttribute('data-collapsed') === 'true';
    sidebar.setAttribute('data-collapsed', isCollapsed ? 'false' : 'true');
    localStorage.setItem('applicantSidebarCollapsed', isCollapsed ? 'false' : 'true');
}

document.addEventListener('DOMContentLoaded', function() {
    const sidebar = document.getElementById('appSidebar');
    if (!sidebar) return;
    const saved = localStorage.getItem('applicantSidebarCollapsed');
    if (saved === 'true' && window.innerWidth > 992) {
        sidebar.setAttribute('data-collapsed', 'true');
    } else {
        sidebar.setAttribute('data-collapsed', 'false');
    }
});

// ==========================================================
// COLLAPSIBLE NAV GROUPS
// ==========================================================
function toggleGroup(headerElement) {
    const body = headerElement.nextElementSibling;
    const icon = headerElement.querySelector('.group-toggle-icon');
    if (!body) return;
    if (body.classList.contains('collapsed')) {
        body.classList.remove('collapsed');
        headerElement.classList.remove('collapsed');
        if (icon) icon.style.transform = 'rotate(0deg)';
    } else {
        body.classList.add('collapsed');
        headerElement.classList.add('collapsed');
        if (icon) icon.style.transform = 'rotate(-90deg)';
    }
}

document.addEventListener('DOMContentLoaded', function() {
    const activeLinks = document.querySelectorAll('.nav-link.active');
    activeLinks.forEach(link => {
        const groupBody = link.closest('.nav-group-body');
        if (groupBody) {
            const header = groupBody.previousElementSibling;
            if (header && header.classList.contains('nav-group-header')) {
                groupBody.classList.remove('collapsed');
                header.classList.remove('collapsed');
                const icon = header.querySelector('.group-toggle-icon');
                if (icon) icon.style.transform = 'rotate(0deg)';
            }
        }
    });
});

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
// KEYBOARD SHORTCUT: ⌘K / Ctrl+K to focus search (if exists)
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
</script>