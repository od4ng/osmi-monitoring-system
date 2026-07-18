<?php
// ==========================================
// NOTIFICATION FUNCTIONS
// ==========================================

// Create a notification for a specific user
function createNotification($user_id, $user_type, $type, $title, $message, $link = null) {
    $conn = getConnection();
    $stmt = $conn->prepare("INSERT INTO notifications (user_id, user_type, type, title, message, link) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("isssss", $user_id, $user_type, $type, $title, $message, $link);
    $result = $stmt->execute();
    $stmt->close();
    $conn->close();
    return $result;
}

// ==========================================
// FIXED: Create notification for all ADMIN/HR users only
// ==========================================
function createAdminNotification($type, $title, $message, $link = null) {
    $conn = getConnection();
    // ✅ Only get admin and HR users
    $users = $conn->query("SELECT id FROM users WHERE role IN ('admin', 'hr')");
    $success = true;
    while ($user = $users->fetch_assoc()) {
        $stmt = $conn->prepare("INSERT INTO notifications (user_id, user_type, type, title, message, link) VALUES (?, 'admin', ?, ?, ?, ?)");
        $stmt->bind_param("issss", $user['id'], $type, $title, $message, $link);
        if (!$stmt->execute()) {
            $success = false;
        }
        $stmt->close();
    }
    $conn->close();
    return $success;
}

function createApplicantNotification($applicant_id, $type, $title, $message, $link = null) {
    $conn = getConnection();
    $stmt = $conn->prepare("INSERT INTO notifications (user_id, user_type, type, title, message, link, created_at) VALUES (?, 'applicant', ?, ?, ?, ?, NOW())");
    $stmt->bind_param("issss", $applicant_id, $type, $title, $message, $link);
    $result = $stmt->execute();
    $stmt->close();
    $conn->close();
    return $result;
}

// Get unread count for a user (with user_type filter)
function getUnreadNotificationCount($user_id, $user_type = null) {
    $conn = getConnection();
    if ($user_type) {
        $stmt = $conn->prepare("SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND user_type = ? AND is_read = 0");
        $stmt->bind_param("is", $user_id, $user_type);
    } else {
        $stmt = $conn->prepare("SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND is_read = 0");
        $stmt->bind_param("i", $user_id);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $count = $result->fetch_assoc()['count'];
    $conn->close();
    return $count;
}

// Get recent notifications for a user (with user_type filter)
function getRecentNotifications($user_id, $user_type = null, $limit = 10) {
    $conn = getConnection();
    if ($user_type) {
        $stmt = $conn->prepare("SELECT * FROM notifications WHERE user_id = ? AND user_type = ? ORDER BY created_at DESC LIMIT ?");
        $stmt->bind_param("isi", $user_id, $user_type, $limit);
    } else {
        $stmt = $conn->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT ?");
        $stmt->bind_param("ii", $user_id, $limit);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $notifications = [];
    while ($row = $result->fetch_assoc()) {
        $notifications[] = $row;
    }
    $conn->close();
    return $notifications;
}

// Mark a notification as read
function markNotificationRead($notification_id, $user_id) {
    $conn = getConnection();
    $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?");
    $stmt->bind_param("ii", $notification_id, $user_id);
    $result = $stmt->execute();
    $conn->close();
    return $result;
}

// Mark all notifications as read for a user
function markAllNotificationsRead($user_id, $user_type = null) {
    $conn = getConnection();
    if ($user_type) {
        $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND user_type = ?");
        $stmt->bind_param("is", $user_id, $user_type);
    } else {
        $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?");
        $stmt->bind_param("i", $user_id);
    }
    $result = $stmt->execute();
    $conn->close();
    return $result;
}
?>