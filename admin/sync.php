<?php
// ==========================================
// SYNC AJAX ENDPOINT
// ==========================================
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/offline_helper.php';

header('Content-Type: application/json');

// Check if logged in
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit();
}

$action = isset($_GET['action']) ? $_GET['action'] : 'status';

if ($action === 'status') {
    $is_online = isOnline();
    $pending_count = getPendingSyncCount();
    
    echo json_encode([
        'online' => $is_online,
        'pending' => $pending_count,
        'last_sync' => date('Y-m-d H:i:s')
    ]);
    exit();
}

if ($action === 'sync') {
    $result = processSync();
    echo json_encode([
        'success' => true,
        'synced' => $result['synced'],
        'failed' => $result['failed'],
        'pending' => getPendingSyncCount()
    ]);
    exit();
}

if ($action === 'pending') {
    $items = getPendingSyncItems();
    $formatted = [];
    foreach ($items as $item) {
        $formatted[] = [
            'id' => $item['id'],
            'action' => $item['action'],
            'table_name' => $item['table_name'],
            'record_id' => $item['record_id'],
            'description' => isset($item['description']) ? $item['description'] : 'No description',
            'created_at' => $item['created_at']
        ];
    }
    echo json_encode([
        'success' => true,
        'items' => $formatted,
        'total' => count($formatted)
    ]);
    exit();
}

echo json_encode(['success' => false, 'error' => 'Invalid action']);
exit();
?>