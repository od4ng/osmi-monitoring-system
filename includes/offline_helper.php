<?php
// ==========================================
// OFFLINE SYNC HELPER FUNCTIONS
// ==========================================

// Check if online - FIXED VERSION
function isOnline() {
    // ✅ Method 1: Try to fetch a real external URL
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, 'https://www.google.com');
    curl_setopt($ch, CURLOPT_TIMEOUT, 3); // 3 second timeout
    curl_setopt($ch, CURLOPT_NOBODY, true); // HEAD request only
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    
    $result = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    // If we got a response (any HTTP code), we're online
    if ($result !== false && $http_code > 0) {
        return true;
    }
    
    // ✅ Method 2: Try file_get_contents as fallback
    $ctx = stream_context_create([
        'http' => [
            'timeout' => 3,
        ],
        'ssl' => [
            'verify_peer' => false,
            'verify_peer_name' => false,
        ]
    ]);
    
    $response = @file_get_contents('https://www.google.com', false, $ctx);
    if ($response !== false) {
        return true;
    }
    
    // ✅ Method 3: Check via ping (Windows)
    if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
        $ping = @exec("ping -n 1 -w 2000 8.8.8.8 2>&1");
        if (strpos($ping, "Reply from") !== false || strpos($ping, "字节") !== false) {
            return true;
        }
    }
    
    return false;
}

// Store offline action
function storeOfflineAction($action, $table_name, $record_id, $data) {
    $conn = getConnection();
    if (!$conn) {
        error_log("storeOfflineAction: No database connection");
        return false;
    }
    
    $stmt = $conn->prepare("INSERT INTO pending_sync (table_name, action, record_id, data, created_at) VALUES (?, ?, ?, ?, NOW())");
    $json_data = json_encode($data);
    $stmt->bind_param("ssis", $table_name, $action, $record_id, $json_data);
    $result = $stmt->execute();
    
    if (!$result) {
        error_log("storeOfflineAction failed: " . $conn->error);
        error_log("Data: " . $json_data);
    }
    
    $stmt->close();
    $conn->close();
    return $result;
}

// Get pending sync items with human-readable descriptions
function getPendingSyncItems() {
    $conn = getConnection();
    if (!$conn) {
        return [];
    }
    
    $result = $conn->query("SELECT * FROM pending_sync ORDER BY id ASC");
    $items = [];
    while ($row = $result->fetch_assoc()) {
        $row['data'] = json_decode($row['data'], true);
        
        // Generate human-readable description
        $description = '';
        switch ($row['action']) {
            case 'insert_document':
                $data = $row['data'];
                $doc_label = isset($data['doc_type']) ? $data['doc_type'] : 'document';
                $applicant_id = isset($data['applicant_id']) ? $data['applicant_id'] : 'N/A';
                $file_name = isset($data['file_name']) ? $data['file_name'] : 'file';
                $description = "Applicant #$applicant_id uploaded '$doc_label' ($file_name)";
                break;
                
            case 'update_document':
                $data = $row['data'];
                $doc_label = isset($data['doc_type']) ? $data['doc_type'] : 'document';
                $applicant_id = isset($data['applicant_id']) ? $data['applicant_id'] : 'N/A';
                $description = "Applicant #$applicant_id re-uploaded '$doc_label'";
                break;
                
            case 'update':
                $table = $row['table_name'];
                if ($table === 'applicants') {
                    $status = isset($row['data']['current_status']) ? $row['data']['current_status'] : 'Unknown';
                    $description = "Updated applicant #{$row['record_id']} to status: $status";
                } else {
                    $description = "Updated record #{$row['record_id']} in $table";
                }
                break;
                
            case 'insert':
                $table = $row['table_name'];
                $data = $row['data'];
                if ($table === 'applicants') {
                    $name = isset($data['full_name']) ? $data['full_name'] : 'Unknown';
                    $description = "Added new applicant: $name";
                } else {
                    $description = "Inserted record into $table";
                }
                break;
                
            case 'delete':
                $table = $row['table_name'];
                $description = "Deleted record #{$row['record_id']} from $table";
                break;
                
            default:
                $description = $row['action'] . ' on ' . $row['table_name'];
                break;
        }
        
        $row['description'] = $description;
        $items[] = $row;
    }
    $conn->close();
    return $items;
}

// Get pending sync count
function getPendingSyncCount() {
    $conn = getConnection();
    if (!$conn) {
        return 0;
    }
    
    $result = $conn->query("SELECT COUNT(*) as count FROM pending_sync");
    if ($result) {
        $count = $result->fetch_assoc()['count'];
    } else {
        $count = 0;
    }
    $conn->close();
    return $count;
}

// Mark item as synced (delete from pending_sync)
function markItemSynced($id) {
    $conn = getConnection();
    if (!$conn) {
        return false;
    }
    
    $stmt = $conn->prepare("DELETE FROM pending_sync WHERE id = ?");
    $stmt->bind_param("i", $id);
    $result = $stmt->execute();
    $stmt->close();
    $conn->close();
    return $result;
}

// Mark item as failed
function markItemFailed($id) {
    $conn = getConnection();
    if (!$conn) {
        return false;
    }
    
    $stmt = $conn->prepare("DELETE FROM pending_sync WHERE id = ?");
    $stmt->bind_param("i", $id);
    $result = $stmt->execute();
    $stmt->close();
    $conn->close();
    return $result;
}

// Process sync - execute pending actions
function processSync() {
    $items = getPendingSyncItems();
    $synced = 0;
    $failed = 0;
    
    foreach ($items as $item) {
        $success = false;
        $conn = getConnection();
        
        if (!$conn) {
            $failed++;
            continue;
        }
        
        try {
            $data = $item['data'];
            
            switch ($item['action']) {
                case 'insert_document':
                    // Special handling for document uploads
                    $target_dir = "../assets/uploads/";
                    if (!file_exists($target_dir)) {
                        mkdir($target_dir, 0777, true);
                    }
                    
                    $file_name = time() . "_" . basename($data['file_name']);
                    $target_file = $target_dir . $file_name;
                    
                    if (isset($data['offline_file_path']) && file_exists($data['offline_file_path'])) {
                        rename($data['offline_file_path'], $target_file);
                        
                        $sql = "INSERT INTO applicant_documents (applicant_id, doc_type, file_name, file_path, expiry_date, status) 
                                VALUES (?, ?, ?, ?, ?, ?)";
                        $stmt = $conn->prepare($sql);
                        $expiry_date = isset($data['expiry_date']) ? $data['expiry_date'] : null;
                        $status = isset($data['status']) ? $data['status'] : 'Uploaded';
                        $stmt->bind_param("isssss", 
                            $data['applicant_id'], 
                            $data['doc_type'], 
                            $file_name, 
                            $target_file, 
                            $expiry_date, 
                            $status
                        );
                        $success = $stmt->execute();
                        $stmt->close();
                        
                        if ($success) {
                            // Log audit
                            logAudit($data['applicant_id'], 'INSERT', 'applicant_documents', $conn->insert_id, "Synced offline upload: " . $data['doc_type']);
                            
                            // Create notification
                            require_once 'notification_functions.php';
                            $app_query = $conn->query("SELECT full_name FROM applicants WHERE id = " . $data['applicant_id']);
                            if ($app_query && $app_query->num_rows > 0) {
                                $app = $app_query->fetch_assoc();
                                createAdminNotification(
                                    'document',
                                    'Document Uploaded (Offline Sync)',
                                    $app['full_name'] . ' uploaded ' . $data['doc_type'] . ' (synced from offline)',
                                    '../admin/applicant_documents.php?id=' . $data['applicant_id']
                                );
                            }
                        }
                    } else {
                        $success = false;
                    }
                    break;
                    
                case 'update_document':
                    $target_dir = "../assets/uploads/";
                    if (!file_exists($target_dir)) {
                        mkdir($target_dir, 0777, true);
                    }
                    
                    $file_name = time() . "_" . basename($data['file_name']);
                    $target_file = $target_dir . $file_name;
                    
                    if (isset($data['offline_file_path']) && file_exists($data['offline_file_path'])) {
                        rename($data['offline_file_path'], $target_file);
                        
                        $sql = "UPDATE applicant_documents SET 
                                file_name = ?, 
                                file_path = ?, 
                                status = 'Uploaded',
                                rejection_reason = NULL,
                                rejected_at = NULL,
                                uploaded_at = NOW()
                                WHERE id = ?";
                        $stmt = $conn->prepare($sql);
                        $stmt->bind_param("ssi", $file_name, $target_file, $item['record_id']);
                        $success = $stmt->execute();
                        $stmt->close();
                    }
                    break;
                    
                case 'update':
                    $table = $item['table_name'];
                    
                    if ($table === 'applicants') {
                        // Status update for applicants
                        $applicant_id = $item['record_id'];
                        $new_status = $data['current_status'];
                        $notes = isset($data['notes']) ? $data['notes'] : '';
                        $updated_by = isset($data['updated_by']) ? $data['updated_by'] : 0;
                        
                        $update_sql = $conn->prepare("UPDATE applicants SET current_status = ?, last_updated = NOW() WHERE id = ?");
                        $update_sql->bind_param('si', $new_status, $applicant_id);
                        
                        if ($update_sql->execute()) {
                            // Insert into status history
                            $hist_sql = $conn->prepare("INSERT INTO status_history (applicant_id, status, notes, updated_by, created_at) VALUES (?, ?, ?, ?, NOW())");
                            $hist_sql->bind_param('issi', $applicant_id, $new_status, $notes, $updated_by);
                            $hist_sql->execute();
                            $hist_sql->close();
                            
                            // Log audit
                            $details = "Synced offline status update to '$new_status'. Notes: '$notes'";
                            logAudit($updated_by, 'UPDATE', 'applicants', $applicant_id, $details);
                            
                            // Create notification
                            require_once 'notification_functions.php';
                            createApplicantNotification(
                                $applicant_id,
                                'status',
                                'Application Status Updated (Offline Sync)',
                                'Your application status has been changed to "' . $new_status . '".' . ($notes ? ' Notes: ' . $notes : ''),
                                '../applicant_portal/index.php'
                            );
                            
                            $success = true;
                        } else {
                            error_log("Failed to update applicant status: " . $conn->error);
                        }
                        $update_sql->close();
                    } else {
                        // Generic update for other tables
                        $set_parts = [];
                        foreach ($data as $key => $value) {
                            $set_parts[] = "$key = ?";
                        }
                        $sql = "UPDATE " . $table . " SET " . implode(', ', $set_parts) . " WHERE id = ?";
                        $values = array_values($data);
                        $values[] = $item['record_id'];
                        $stmt = $conn->prepare($sql);
                        $types = '';
                        foreach ($values as $v) {
                            if (is_int($v)) $types .= 'i';
                            elseif (is_float($v)) $types .= 'd';
                            else $types .= 's';
                        }
                        $stmt->bind_param($types, ...$values);
                        $success = $stmt->execute();
                        $stmt->close();
                    }
                    break;
                    
                case 'insert':
                    // Regular insert
                    $columns = array_keys($data);
                    $values = array_values($data);
                    $placeholders = implode(',', array_fill(0, count($values), '?'));
                    $sql = "INSERT INTO " . $item['table_name'] . " (" . implode(',', $columns) . ") VALUES ($placeholders)";
                    $stmt = $conn->prepare($sql);
                    $types = '';
                    foreach ($values as $v) {
                        if (is_int($v)) $types .= 'i';
                        elseif (is_float($v)) $types .= 'd';
                        else $types .= 's';
                    }
                    $stmt->bind_param($types, ...$values);
                    $success = $stmt->execute();
                    $stmt->close();
                    break;
                    
                case 'delete':
                    $sql = "DELETE FROM " . $item['table_name'] . " WHERE id = ?";
                    $stmt = $conn->prepare($sql);
                    $stmt->bind_param("i", $item['record_id']);
                    $success = $stmt->execute();
                    $stmt->close();
                    break;
            }
            
            if ($success) {
                markItemSynced($item['id']);
                $synced++;
            } else {
                markItemFailed($item['id']);
                $failed++;
            }
        } catch (Exception $e) {
            error_log("processSync error: " . $e->getMessage());
            markItemFailed($item['id']);
            $failed++;
        }
        
        $conn->close();
    }
    
    return ['synced' => $synced, 'failed' => $failed];
}
?>