<?php
// ==========================================
// CRON JOB: Check Expiring & Missing Documents
// ==========================================
// Run this daily: 0 0 * * * php /path/to/cron/check_documents.php
// Or manually: http://localhost/osmi_system/cron/check_documents.php
// ==========================================

// Disable time limit for cron
set_time_limit(0);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/notification_functions.php';
require_once __DIR__ . '/../includes/mail_functions.php';

$conn = getConnection();
$log = [];

// ==========================================
// PART 1: CHECK EXPIRING DOCUMENTS
// ==========================================
function checkExpiringDocuments($conn, &$log) {
    $log[] = "Checking expiring documents...";
    
    // Get documents expiring in 30 days
    $query = $conn->prepare("
        SELECT 
            ad.id as doc_id,
            ad.applicant_id,
            ad.doc_type,
            ad.expiry_date,
            a.id,
            a.email,
            a.full_name,
            a.unique_id
        FROM applicant_documents ad
        JOIN applicants a ON ad.applicant_id = a.id
        WHERE ad.expiry_date IS NOT NULL 
        AND ad.expiry_date != '0000-00-00'
        AND ad.status != 'Expired'
        AND ad.expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)
        AND ad.expiry_date >= CURDATE()
        AND a.current_status != 'Deployed'
        AND a.current_status != 'Failed'
        AND a.current_status != 'Backout'
    ");
    $query->execute();
    $expiring_docs = $query->get_result();
    
    $expiring_count = 0;
    $already_notified = 0;
    
    while ($doc = $expiring_docs->fetch_assoc()) {
        // Check if notification already sent for this document expiry
        $check_notification = $conn->prepare("
            SELECT id FROM notifications 
            WHERE user_id = ? 
            AND type = 'expiry' 
            AND title LIKE ?
            AND created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)
        ");
        $title_like = '%' . $doc['doc_type'] . '%expiring%';
        $check_notification->bind_param('is', $doc['applicant_id'], $title_like);
        $check_notification->execute();
        
        if ($check_notification->get_result()->num_rows > 0) {
            $already_notified++;
            continue;
        }
        
        // Calculate days remaining
        $days_remaining = ceil((strtotime($doc['expiry_date']) - time()) / 86400);
        
        // Send email to applicant
        $email_sent = sendDocumentExpiryEmail(
            $doc['email'],
            $doc['full_name'],
            $doc['doc_type'],
            $doc['expiry_date']
        );
        
        if ($email_sent) {
            $expiring_count++;
            
            // Create notification for applicant
            createApplicantNotification(
                $doc['applicant_id'],
                'expiry',
                'Document Expiring Soon: ' . $doc['doc_type'],
                'Your ' . $doc['doc_type'] . ' expires in ' . $days_remaining . ' days. Please renew it.',
                '../applicant_portal/documents.php'
            );
            
            // Create notification for admin
            createAdminNotification(
                'expiry',
                'Document Expiring: ' . $doc['full_name'] . ' - ' . $doc['doc_type'],
                $doc['full_name'] . '\'s ' . $doc['doc_type'] . ' expires in ' . $days_remaining . ' days (' . $doc['expiry_date'] . ')',
                '../admin/applicant_documents.php?id=' . $doc['applicant_id']
            );
            
            $log[] = "✅ Notified applicant #{$doc['applicant_id']} about {$doc['doc_type']} expiring in $days_remaining days";
        }
    }
    
    $log[] = "📊 Expiring documents: $expiring_count notified, $already_notified already notified recently";
    
    return $expiring_count;
}

// ==========================================
// PART 2: CHECK MISSING DOCUMENTS
// ==========================================
function checkMissingDocuments($conn, &$log) {
    $log[] = "Checking applicants with missing documents...";
    
    // Get all required document types
    $required_docs = [
        'CV', 'PSA', 'NBI', 'COE', 'Training', 'Diploma', 'EREG', 'PEOS', 'Passport_Photo',
        'Contract', 'DMW_Contract', 'Medical', 'OEC', 'SSS', 'PAGIBIG', 'PHILHEALTH',
        'PDOS', 'AMWA_Insurance', 'VISA', 'PTA', 'Others'
    ];
    $min_required = count($required_docs);
    
    // ✅ UPDATED: Changed from 7 days to 1 day for testing
    // Find applicants with incomplete documents (less than 50% verified)
    // and who have been in 'Applied' or 'Initial Screening' status for more than 1 day
    $query = $conn->prepare("
        SELECT 
            a.id,
            a.full_name,
            a.unique_id,
            a.email,
            a.current_status,
            a.created_at,
            COUNT(CASE WHEN ad.status = 'Verified' THEN 1 END) as verified_count,
            COUNT(ad.id) as total_uploaded,
            DATEDIFF(NOW(), a.created_at) as days_since_application
        FROM applicants a
        LEFT JOIN applicant_documents ad ON a.id = ad.applicant_id
        WHERE a.current_status NOT IN ('Deployed', 'Failed', 'Backout')
        AND a.current_status IN ('Applied', 'Initial Screening', 'Interview')
        AND a.created_at <= DATE_SUB(NOW(), INTERVAL 1 DAY)
        GROUP BY a.id
        HAVING verified_count < (? / 2)
        ORDER BY days_since_application DESC
    ");
    $threshold = $min_required / 2;
    $query->bind_param('i', $threshold);
    $query->execute();
    $incomplete_applicants = $query->get_result();
    
    $missing_count = 0;
    
    while ($applicant = $incomplete_applicants->fetch_assoc()) {
        // Check if admin notification already sent in last 7 days
        $check_notification = $conn->prepare("
            SELECT id FROM notifications 
            WHERE user_id IN (SELECT id FROM users WHERE role IN ('admin', 'hr'))
            AND type = 'system'
            AND title LIKE ?
            AND created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)
        ");
        $title_like = '%' . $applicant['full_name'] . '%missing%documents%';
        $check_notification->bind_param('s', $title_like);
        $check_notification->execute();
        
        if ($check_notification->get_result()->num_rows > 0) {
            continue;
        }
        
        $missing_count++;
        $verified = $applicant['verified_count'];
        $total_req = $min_required;
        $missing = $total_req - $verified;
        
        // Create admin notification
        createAdminNotification(
            'system',
            'Missing Documents Alert: ' . $applicant['full_name'],
            $applicant['full_name'] . ' (' . $applicant['unique_id'] . ') has only ' . $verified . '/' . $total_req . ' documents verified. ' . $missing . ' documents missing. Application submitted ' . $applicant['days_since_application'] . ' days ago.',
            '../admin/applicant_view.php?id=' . $applicant['id']
        );
        
        $log[] = "⚠️ Alerted admin about {$applicant['full_name']} - $verified/$total_req documents verified";
    }
    
    $log[] = "📊 Missing documents alerts: $missing_count sent";
    
    return $missing_count;
}

// ==========================================
// PART 3: RUN CHECKS
// ==========================================
$log[] = "========================================";
$log[] = "OSMI Document Check - " . date('Y-m-d H:i:s');
$log[] = "========================================";

$expiring_count = checkExpiringDocuments($conn, $log);
$missing_count = checkMissingDocuments($conn, $log);

$log[] = "========================================";
$log[] = "✅ Completed: $expiring_count expiry notifications, $missing_count missing document alerts";
$log[] = "========================================";

// ==========================================
// LOG RESULTS TO FILE
// ==========================================
$log_file = __DIR__ . '/logs/document_check.log';
$log_dir = __DIR__ . '/logs';

if (!is_dir($log_dir)) {
    mkdir($log_dir, 0777, true);
}

$log_content = implode("\n", $log) . "\n\n";
file_put_contents($log_file, $log_content, FILE_APPEND);

// ==========================================
// OUTPUT (if run via browser)
// ==========================================
if (php_sapi_name() !== 'cli') {
    echo "<pre>";
    echo implode("\n", $log);
    echo "</pre>";
}

$conn->close();
?>