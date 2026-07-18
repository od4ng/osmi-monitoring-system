<?php
// ==========================================
// AUTHENTICATION & AUTHORIZATION
// ==========================================

require_once 'config.php';



// Check if user is logged in
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') {
    header('Location: ../login.php');
    exit();
}

// Current user info
$current_user_id = $_SESSION['user_id'];
$current_user_role = $_SESSION['role'] ?? '';

// ==========================================
// PERMISSION FUNCTIONS (3 Roles)
// ==========================================

// Check if user has a specific role
function hasRole($role) {
    return isset($_SESSION['role']) && $_SESSION['role'] === $role;
}

// Check if user can perform an action
function can($action) {
    $role = $_SESSION['role'] ?? 'guest';
    
    // Admin can do EVERYTHING
    if ($role === 'admin') return true;
    
    // HR permissions
    if ($role === 'hr') {
        $hr_permissions = [
            'view_dashboard' => true,
            'view_applicants' => true,
            'update_status' => true,
            'manage_docs' => true,
            'view_reports' => true,
            'view_audit' => true,
            'add_staff' => false,        // HR CANNOT add staff
            'delete_anything' => false,   // HR CANNOT delete users/files
        ];
        return $hr_permissions[$action] ?? false;
    }
    
    // Crew (applicants) - only view their own stuff
    if ($role === 'crew') {
        return false; // Crew only access applicant portal
    }
    
    return false;
}

// Check if user is Admin (super admin)
function isAdmin() {
    return isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
}

// Check if user is HR
function isHR() {
    return isset($_SESSION['role']) && $_SESSION['role'] === 'hr';
}

// Get user role label
function getRoleLabel($role) {
    $labels = [
        'admin' => '🔴 Admin',
        'hr' => '🔵 HR Staff',
        'crew' => '🟢 Crew'
    ];
    return $labels[$role] ?? $role;
}
?>