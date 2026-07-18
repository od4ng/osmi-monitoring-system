<?php
// ==========================================
// DATABASE - OSMI SYSTEM (FULLY UPGRADED)
// ==========================================

require_once 'config.php';

// ==========================================
// DATABASE CONNECTION
// ==========================================

/**
 * Get database connection
 * @return mysqli
 */
function getConnection() {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    if ($conn->connect_error) {
        error_log("Database connection failed: " . $conn->connect_error);
        die("Database connection failed. Please check your configuration.");
    }
    return $conn;
}

/**
 * Get connection or die with custom message
 * @param string $error_message
 * @return mysqli
 */
function getConnectionOrDie($error_message = 'Database connection failed.') {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    if ($conn->connect_error) {
        error_log("Database connection failed: " . $conn->connect_error);
        die($error_message);
    }
    return $conn;
}

/**
 * Execute a prepared query with parameters
 * @param string $sql
 * @param string $types
 * @param array $params
 * @return mysqli_result|bool
 */
function executeQuery($sql, $types = '', $params = []) {
    $conn = getConnection();
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        error_log("SQL prepare error: " . $conn->error);
        $conn->close();
        return false;
    }
    
    if (!empty($params) && !empty($types)) {
        $stmt->bind_param($types, ...$params);
    }
    
    if ($stmt->execute()) {
        $result = $stmt->get_result();
        $stmt->close();
        $conn->close();
        return $result;
    } else {
        error_log("SQL execute error: " . $stmt->error);
        $stmt->close();
        $conn->close();
        return false;
    }
}

// ==========================================
// APPLICANT ID GENERATION
// ==========================================

/**
 * Generate Unique Applicant ID (e.g., OSMI-2026-0001)
 * @return string
 */
function generateApplicantID() {
    $conn = getConnection();
    $year = date('Y');
    
    // Count applicants created this year
    $query = "SELECT COUNT(*) as total FROM applicants WHERE YEAR(created_at) = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $year);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $count = ($row['total'] ?? 0) + 1;
    
    $stmt->close();
    $conn->close();
    
    return 'OSMI-' . $year . '-' . str_pad($count, 4, '0', STR_PAD_LEFT);
}

// ==========================================
// AUDIT LOGGING
// ==========================================

/**
 * Log actions to audit trail
 * @param int $user_id
 * @param string $action
 * @param string $table_name
 * @param int $record_id
 * @param string $details
 * @param string $ip_address
 * @return bool
 */
function logAudit($user_id, $action, $table_name, $record_id, $details = '', $ip_address = null) {
    try {
        $conn = getConnection();
        $ip = $ip_address ?? ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
        $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
        
        $stmt = $conn->prepare("INSERT INTO audit_logs (user_id, action, table_name, record_id, details, ip_address, user_agent, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
        $stmt->bind_param("ississs", $user_id, $action, $table_name, $record_id, $details, $ip, $user_agent);
        $result = $stmt->execute();
        $stmt->close();
        $conn->close();
        return $result;
    } catch (Exception $e) {
        error_log("Audit log failed: " . $e->getMessage());
        return false;
    }
}

/**
 * Get audit logs with filters
 * @param int $limit
 * @param int $offset
 * @param string $table_name
 * @param int $user_id
 * @return array
 */
function getAuditLogs($limit = 50, $offset = 0, $table_name = '', $user_id = null) {
    $conn = getConnection();
    $sql = "SELECT * FROM audit_logs WHERE 1=1";
    $params = [];
    $types = "";
    
    if (!empty($table_name)) {
        $sql .= " AND table_name = ?";
        $params[] = $table_name;
        $types .= "s";
    }
    
    if ($user_id !== null) {
        $sql .= " AND user_id = ?";
        $params[] = $user_id;
        $types .= "i";
    }
    
    $sql .= " ORDER BY created_at DESC LIMIT ? OFFSET ?";
    $params[] = $limit;
    $params[] = $offset;
    $types .= "ii";
    
    $stmt = $conn->prepare($sql);
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $logs = [];
    while ($row = $result->fetch_assoc()) {
        $logs[] = $row;
    }
    $stmt->close();
    $conn->close();
    return $logs;
}

// ==========================================
// LOGIN ATTEMPT HELPER FUNCTIONS
// ==========================================

/**
 * Get the correct identifier column name based on table
 * @param string $table
 * @return string
 */
function getIdentifierColumn($table) {
    return ($table === 'users') ? 'username' : 'email';
}

/**
 * Check if an account is locked
 * @param string $table
 * @param string $identifier
 * @return bool
 */
function isAccountLocked($table, $identifier) {
    $conn = getConnection();
    $column = getIdentifierColumn($table);
    $stmt = $conn->prepare("SELECT locked_until FROM {$table} WHERE {$column} = ?");
    $stmt->bind_param("s", $identifier);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($row = $result->fetch_assoc()) {
        if ($row['locked_until'] && strtotime($row['locked_until']) > time()) {
            $stmt->close();
            $conn->close();
            return true;
        }
    }
    $stmt->close();
    $conn->close();
    return false;
}

/**
 * Get remaining lock time in seconds
 * @param string $table
 * @param string $identifier
 * @return int
 */
function getLockTimeRemaining($table, $identifier) {
    $conn = getConnection();
    $column = getIdentifierColumn($table);
    $stmt = $conn->prepare("SELECT locked_until FROM {$table} WHERE {$column} = ?");
    $stmt->bind_param("s", $identifier);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($row = $result->fetch_assoc()) {
        if ($row['locked_until']) {
            $remaining = strtotime($row['locked_until']) - time();
            $stmt->close();
            $conn->close();
            return max(0, $remaining);
        }
    }
    $stmt->close();
    $conn->close();
    return 0;
}

/**
 * Record failed login attempt with progressive lockout
 * @param string $table
 * @param string $identifier
 * @return int
 */
function recordFailedLogin($table, $identifier) {
    $conn = getConnection();
    $column = getIdentifierColumn($table);
    
    // Get current attempts and lock status
    $stmt = $conn->prepare("SELECT failed_login_attempts, locked_until FROM {$table} WHERE {$column} = ?");
    $stmt->bind_param("s", $identifier);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    
    if (!$user) {
        $stmt->close();
        $conn->close();
        return 0;
    }
    
    $attempts = 0;
    $locked_until = null;
    
    // Check if currently locked
    if ($user['locked_until'] && strtotime($user['locked_until']) > time()) {
        // Account is currently locked - increment attempts to track total
        $attempts = $user['failed_login_attempts'] + 1;
        $locked_until = $user['locked_until']; // Keep existing lock
    } else {
        // Account is NOT locked (lock expired or never set)
        if ($user['locked_until'] && strtotime($user['locked_until']) <= time()) {
            // Lock expired - reset attempts to 1 (current failed attempt)
            $attempts = 1;
        } else {
            // No lock - increment attempts
            $attempts = ($user['failed_login_attempts'] ?? 0) + 1;
        }
        
        // Determine lock duration based on attempt count
        if ($attempts >= 15) {
            $locked_until = date('Y-m-d H:i:s', strtotime('+5 minutes'));
        } elseif ($attempts >= 10) {
            $locked_until = date('Y-m-d H:i:s', strtotime('+1 minute'));
        } elseif ($attempts >= 5) {
            $locked_until = date('Y-m-d H:i:s', strtotime('+15 seconds'));
        }
        // If attempts < 5, no lock
    }
    
    $stmt2 = $conn->prepare("UPDATE {$table} SET failed_login_attempts = ?, last_login_attempt = NOW(), locked_until = ? WHERE {$column} = ?");
    $stmt2->bind_param("iss", $attempts, $locked_until, $identifier);
    $stmt2->execute();
    
    $stmt2->close();
    $stmt->close();
    $conn->close();
    
    return $attempts;
}

/**
 * Reset failed login attempts on successful login
 * @param string $table
 * @param string $identifier
 * @return bool
 */
function resetLoginAttempts($table, $identifier) {
    $conn = getConnection();
    $column = getIdentifierColumn($table);
    $stmt = $conn->prepare("UPDATE {$table} SET failed_login_attempts = 0, locked_until = NULL WHERE {$column} = ?");
    $stmt->bind_param("s", $identifier);
    $result = $stmt->execute();
    $stmt->close();
    $conn->close();
    return $result;
}

// ==========================================
// PASSWORD HELPERS
// ==========================================

/**
 * Hash a password
 * @param string $password
 * @return string
 */
function hashApplicantPassword($password) {
    return password_hash($password, PASSWORD_DEFAULT);
}

/**
 * Verify a password against a hash
 * @param string $password
 * @param string $hash
 * @return bool
 */
function verifyApplicantPassword($password, $hash) {
    return password_verify($password, $hash);
}

// ==========================================
// APPLICANT HELPERS
// ==========================================

/**
 * Get applicant by ID
 * @param int $id
 * @return array|null
 */
function getApplicantById($id) {
    $conn = getConnection();
    $stmt = $conn->prepare("SELECT * FROM applicants WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $applicant = $result->fetch_assoc();
    $stmt->close();
    $conn->close();
    return $applicant;
}

/**
 * Get applicant by email
 * @param string $email
 * @return array|null
 */
function getApplicantByEmail($email) {
    $conn = getConnection();
    $stmt = $conn->prepare("SELECT * FROM applicants WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();
    $applicant = $result->fetch_assoc();
    $stmt->close();
    $conn->close();
    return $applicant;
}

/**
 * Get applicant by unique_id
 * @param string $unique_id
 * @return array|null
 */
function getApplicantByUniqueId($unique_id) {
    $conn = getConnection();
    $stmt = $conn->prepare("SELECT * FROM applicants WHERE unique_id = ?");
    $stmt->bind_param("s", $unique_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $applicant = $result->fetch_assoc();
    $stmt->close();
    $conn->close();
    return $applicant;
}

/**
 * Update applicant status with audit logging
 * @param int $applicant_id
 * @param string $new_status
 * @param int $user_id
 * @param string $notes
 * @return bool
 */
function updateApplicantStatus($applicant_id, $new_status, $user_id = null, $notes = '') {
    $conn = getConnection();
    $old_status = null;
    
    // Get old status for audit
    $stmt = $conn->prepare("SELECT current_status FROM applicants WHERE id = ?");
    $stmt->bind_param("i", $applicant_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $old_status = $row['current_status'];
    }
    $stmt->close();
    
    if ($old_status === $new_status) {
        $conn->close();
        return true; // No change needed
    }
    
    // Update status
    $stmt = $conn->prepare("UPDATE applicants SET current_status = ?, last_updated = NOW() WHERE id = ?");
    $stmt->bind_param("si", $new_status, $applicant_id);
    $result = $stmt->execute();
    $stmt->close();
    
    if ($result && $user_id) {
        $details = "Status changed from '{$old_status}' to '{$new_status}'" . ($notes ? ". Notes: {$notes}" : "");
        logAudit($user_id, 'UPDATE_STATUS', 'applicants', $applicant_id, $details);
    }
    
    $conn->close();
    return $result;
}

// ==========================================
// DASHBOARD HELPERS
// ==========================================

/**
 * Get dashboard statistics
 * @return array
 */
function getDashboardStats() {
    $conn = getConnection();
    $stats = [];
    
    // Total applicants
    $result = $conn->query("SELECT COUNT(*) as total FROM applicants");
    $stats['total_applicants'] = $result->fetch_assoc()['total'] ?? 0;
    
    // By status
    $statuses = ['Applied', 'Initial Screening', 'Interview', 'Skill Assessment', 'Ready for Deployment', 'Deployed', 'Failed', 'Manpower Pooling'];
    foreach ($statuses as $status) {
        $result = $conn->query("SELECT COUNT(*) as count FROM applicants WHERE current_status = '" . $conn->real_escape_string($status) . "'");
        $stats['status_' . str_replace(' ', '_', $status)] = $result->fetch_assoc()['count'] ?? 0;
    }
    
    // Deployed this month
    $result = $conn->query("SELECT COUNT(*) as count FROM applicants WHERE current_status = 'Deployed' AND MONTH(deployed_at) = MONTH(NOW()) AND YEAR(deployed_at) = YEAR(NOW())");
    $stats['deployed_this_month'] = $result->fetch_assoc()['count'] ?? 0;
    
    // Expiring documents (passport expiry within 30 days)
    $result = $conn->query("SELECT COUNT(*) as count FROM applicants WHERE passport_expiry IS NOT NULL AND passport_expiry != '0000-00-00' AND passport_expiry <= DATE_ADD(NOW(), INTERVAL 30 DAY) AND current_status != 'Deployed'");
    $stats['expiring_passports'] = $result->fetch_assoc()['count'] ?? 0;
    
    // Incomplete documents
    $result = $conn->query("SELECT COUNT(*) as count FROM applicants WHERE (resume_cv != 'Yes' OR psa != 'Yes' OR nbi_clearance != 'Yes' OR coe != 'Yes' OR training_certs != 'Yes' OR diploma_tor != 'Yes' OR ereg_peos != 'Yes' OR valid_passport != 'Yes') AND current_status NOT IN ('Deployed', 'Failed', 'Unfit', 'Backout')");
    $stats['incomplete_documents'] = $result->fetch_assoc()['count'] ?? 0;
    
    $conn->close();
    return $stats;
}

/**
 * Get expiring documents list
 * @param int $days_threshold
 * @param int $limit
 * @return array
 */
function getExpiringDocuments($days_threshold = 30, $limit = 10) {
    $conn = getConnection();
    $stmt = $conn->prepare("
        SELECT id, unique_id, full_name, passport_number, passport_expiry, current_status 
        FROM applicants 
        WHERE passport_expiry IS NOT NULL 
        AND passport_expiry != '0000-00-00' 
        AND passport_expiry <= DATE_ADD(NOW(), INTERVAL ? DAY)
        AND current_status NOT IN ('Deployed', 'Failed', 'Unfit', 'Backout')
        ORDER BY passport_expiry ASC
        LIMIT ?
    ");
    $stmt->bind_param("ii", $days_threshold, $limit);
    $stmt->execute();
    $result = $stmt->get_result();
    $expiring = [];
    while ($row = $result->fetch_assoc()) {
        $expiring[] = $row;
    }
    $stmt->close();
    $conn->close();
    return $expiring;
}

// ==========================================
// DEPLOYMENT HELPERS
// ==========================================

/**
 * Get deployment statistics by country
 * @return array
 */
function getDeploymentByCountry() {
    $conn = getConnection();
    $result = $conn->query("
        SELECT deployment_country, COUNT(*) as count 
        FROM applicants 
        WHERE current_status = 'Deployed' AND deployment_country IS NOT NULL AND deployment_country != ''
        GROUP BY deployment_country 
        ORDER BY count DESC
    ");
    $data = [];
    while ($row = $result->fetch_assoc()) {
        $data[] = $row;
    }
    $conn->close();
    return $data;
}

// ==========================================
// SEARCH HELPERS
// ==========================================

/**
 * Search applicants with filters
 * @param string $search
 * @param string $status
 * @param int $limit
 * @param int $offset
 * @return array
 */
function searchApplicants($search = '', $status = '', $limit = 20, $offset = 0) {
    $conn = getConnection();
    $sql = "SELECT * FROM applicants WHERE 1=1";
    $params = [];
    $types = "";
    
    if (!empty($search)) {
        $sql .= " AND (full_name LIKE ? OR email LIKE ? OR unique_id LIKE ? OR passport_number LIKE ? OR contact_number LIKE ?)";
        $search_param = "%{$search}%";
        $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param, $search_param]);
        $types .= "sssss";
    }
    
    if (!empty($status)) {
        $sql .= " AND current_status = ?";
        $params[] = $status;
        $types .= "s";
    }
    
    $sql .= " ORDER BY created_at DESC LIMIT ? OFFSET ?";
    $params[] = $limit;
    $params[] = $offset;
    $types .= "ii";
    
    $stmt = $conn->prepare($sql);
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $applicants = [];
    while ($row = $result->fetch_assoc()) {
        $applicants[] = $row;
    }
    $stmt->close();
    $conn->close();
    return $applicants;
}

// ==========================================
// DOCUMENT HELPERS
// ==========================================

/**
 * Get document status for an applicant
 * @param int $applicant_id
 * @return array
 */
function getApplicantDocumentStatus($applicant_id) {
    $conn = getConnection();
    $stmt = $conn->prepare("
        SELECT resume_cv, psa, nbi_clearance, nbi_expiry, coe, training_certs, diploma_tor, ereg_peos, valid_passport, passport_expiry
        FROM applicants WHERE id = ?
    ");
    $stmt->bind_param("i", $applicant_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    $conn->close();
    return $data;
}

/**
 * Get document completion percentage
 * @param array $documents
 * @return int
 */
function getDocumentCompletion($documents) {
    $required = ['resume_cv', 'psa', 'nbi_clearance', 'coe', 'training_certs', 'diploma_tor', 'ereg_peos', 'valid_passport'];
    $count = 0;
    foreach ($required as $doc) {
        if (isset($documents[$doc]) && $documents[$doc] === 'Yes') {
            $count++;
        }
    }
    return round(($count / count($required)) * 100);
}
?>