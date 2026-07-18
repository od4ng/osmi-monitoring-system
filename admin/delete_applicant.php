<?php
// ==========================================
// DELETE APPLICANT - ADMIN
// ==========================================
// Security: Admin only, CSRF protection, audit log
// Prevents deleting deployed applicants
// ==========================================

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ==========================================
// AUTHENTICATION CHECK
// ==========================================
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') {
    header('Location: ../login.php');
    exit();
}

// ==========================================
// INCLUDES
// ==========================================
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';

$conn = getConnection();

// ==========================================
// GET APPLICANT ID
// ==========================================
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$csrf_token = $_GET['csrf_token'] ?? '';

// ==========================================
// VALIDATE CSRF TOKEN
// ==========================================
if (!hash_equals($_SESSION['csrf_token'], $csrf_token)) {
    $_SESSION['delete_error'] = 'Security validation failed. Please try again.';
    header('Location: applicants.php');
    exit();
}

// ==========================================
// FETCH APPLICANT DATA
// ==========================================
$app_query = $conn->prepare("SELECT id, full_name, unique_id, current_status FROM applicants WHERE id = ?");
$app_query->bind_param("i", $id);
$app_query->execute();
$app_result = $app_query->get_result();
$applicant = $app_result->fetch_assoc();
$app_query->close();

if (!$applicant) {
    $_SESSION['delete_error'] = 'Applicant not found.';
    header('Location: applicants.php');
    exit();
}

// ==========================================
// PREVENT DELETING DEPLOYED APPLICANTS
// ==========================================
if ($applicant['current_status'] === 'Deployed') {
    $_SESSION['delete_error'] = 'Cannot delete an applicant who is already deployed.';
    header('Location: applicants.php');
    exit();
}

// ==========================================
// PERFORM DELETION (with transaction)
// ==========================================
$conn->begin_transaction();

try {
    // 1. Delete applicant documents
    $del_docs = $conn->prepare("DELETE FROM applicant_documents WHERE applicant_id = ?");
    $del_docs->bind_param("i", $id);
    $del_docs->execute();
    $del_docs->close();

    // 2. Delete status history (optional - keep for audit)
    $del_history = $conn->prepare("DELETE FROM status_history WHERE applicant_id = ?");
    $del_history->bind_param("i", $id);
    $del_history->execute();
    $del_history->close();

    // 3. Delete notifications (optional)
    $del_notif = $conn->prepare("DELETE FROM notifications WHERE user_id = ? AND user_type = 'applicant'");
    $del_notif->bind_param("i", $id);
    $del_notif->execute();
    $del_notif->close();

    // 4. Delete the applicant
    $del_app = $conn->prepare("DELETE FROM applicants WHERE id = ?");
    $del_app->bind_param("i", $id);
    $del_app->execute();
    $del_app->close();

    // 5. Log to audit trail
    $details = "Deleted applicant: {$applicant['full_name']} (ID: {$applicant['unique_id']})";
    logAudit($_SESSION['user_id'], 'DELETE', 'applicants', $id, $details);

    $conn->commit();
    $_SESSION['delete_success'] = "Applicant {$applicant['full_name']} deleted successfully.";

} catch (Exception $e) {
    $conn->rollback();
    $_SESSION['delete_error'] = 'Error deleting applicant: ' . $e->getMessage();
}

$conn->close();

// ==========================================
// REDIRECT BACK TO APPLICANTS LIST
// ==========================================
header('Location: applicants.php');
exit();
?>