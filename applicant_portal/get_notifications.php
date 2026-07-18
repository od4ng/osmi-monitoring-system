<?php
// ==========================================
// APPLICANT GET NOTIFICATIONS (AJAX)
// ==========================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';
require_once '../includes/notification_functions.php';

header('Content-Type: application/json');

// Check if logged in as applicant
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'applicant') {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit();
}

$action = isset($_GET['action']) ? $_GET['action'] : 'get';
$user_id = $_SESSION['user_id'];

if ($action === 'get') {
    $limit = isset($_GET['limit']) ? intval($_GET['limit']) : 5;
    
    try {
        $notifications = getRecentNotifications($user_id, 'applicant', $limit);
        $unread_count = getUnreadNotificationCount($user_id, 'applicant');
        
        $formatted = [];
        foreach ($notifications as $notif) {
            $formatted[] = [
                'id' => $notif['id'],
                'title' => $notif['title'],
                'message' => $notif['message'],
                'link' => $notif['link'],
                'is_read' => (bool)$notif['is_read'],
                'type' => $notif['type'],
                'time_ago' => timeAgo($notif['created_at']),
                'created_at' => $notif['created_at']
            ];
        }
        
        echo json_encode([
            'success' => true,
            'unread_count' => $unread_count,
            'notifications' => $formatted
        ]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit();
}

if ($action === 'mark_read') {
    $notification_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
    if ($notification_id > 0) {
        $result = markNotificationRead($notification_id, $user_id);
        echo json_encode(['success' => $result]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Invalid notification ID']);
    }
    exit();
}

if ($action === 'mark_all_read') {
    try {
        $conn = getConnection();
        $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND user_type = 'applicant'");
        $stmt->bind_param("i", $user_id);
        $result = $stmt->execute();
        $stmt->close();
        $conn->close();
        echo json_encode(['success' => $result]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit();
}
?>