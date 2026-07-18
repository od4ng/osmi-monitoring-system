<?php
// ==========================================
// APPLICANT AUTHENTICATION & SESSION TIMEOUT
// ==========================================

// Check if logged in as applicant
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'applicant') {
    header('Location: ../login.php');
    exit();
}

// ==========================================
// SESSION TIMEOUT (30 minutes)
// ==========================================
$inactive_time = 1800; // 30 minutes

if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > $inactive_time) {
    session_unset();
    session_destroy();
    header('Location: ../login.php?timeout=1');
    exit();
}
$_SESSION['last_activity'] = time();
?>