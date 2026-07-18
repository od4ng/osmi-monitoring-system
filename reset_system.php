<?php
// ==========================================
// RESET SYSTEM - KEEP ONLY ADMIN
// FIXED: Disables foreign key checks
// ==========================================

require_once 'includes/config.php';
require_once 'includes/db.php';

// Security: Only allow from localhost
if ($_SERVER['REMOTE_ADDR'] !== '127.0.0.1' && $_SERVER['REMOTE_ADDR'] !== '::1') {
    die('❌ This script can only be run locally.');
}

$conn = getConnection();

// Confirm
$confirm = isset($_GET['confirm']) && $_GET['confirm'] === 'yes';

if (!$confirm) {
    echo "<h2>⚠️ Reset System Confirmation</h2>";
    echo "<p>This will DELETE all:</p>";
    echo "<ul>
            <li>Applicants</li>
            <li>Notifications</li>
            <li>Status History</li>
            <li>Applicant Documents</li>
          </ul>";
    echo "<p><strong>Admin account will be preserved.</strong></p>";
    echo "<p><a href='?confirm=yes' style='color:red;font-weight:bold;'>Click here to confirm reset</a></p>";
    echo "<p><a href='admin/index.php'>Cancel</a></p>";
    exit;
}

try {
    // Disable foreign key checks
    $conn->query("SET FOREIGN_KEY_CHECKS = 0");
    
    // Begin transaction
    $conn->begin_transaction();

    // 1. Delete all notifications
    $conn->query("TRUNCATE TABLE notifications");
    echo "✅ Notifications cleared<br>";

    // 2. Delete all status history
    $conn->query("TRUNCATE TABLE status_history");
    echo "✅ Status history cleared<br>";

    // 3. Delete all applicant documents
    $conn->query("TRUNCATE TABLE applicant_documents");
    echo "✅ Applicant documents cleared<br>";

    // 4. Delete all applicants
    $conn->query("TRUNCATE TABLE applicants");
    echo "✅ Applicants cleared<br>";

    // 5. Reset auto-increment counters
    $conn->query("ALTER TABLE applicants AUTO_INCREMENT = 1");
    $conn->query("ALTER TABLE notifications AUTO_INCREMENT = 1");
    $conn->query("ALTER TABLE status_history AUTO_INCREMENT = 1");
    $conn->query("ALTER TABLE applicant_documents AUTO_INCREMENT = 1");
    echo "✅ Auto-increment counters reset<br>";

    // Commit transaction
    $conn->commit();

    // Re-enable foreign key checks
    $conn->query("SET FOREIGN_KEY_CHECKS = 1");

    echo "<hr>";
    echo "<h3 style='color:green;'>✅ System Reset Complete!</h3>";
    echo "<p>Only the admin account remains.</p>";
    echo "<p><a href='admin/index.php'>Go to Admin Dashboard</a></p>";

} catch (Exception $e) {
    $conn->rollback();
    // Re-enable checks even on error
    $conn->query("SET FOREIGN_KEY_CHECKS = 1");
    echo "❌ Error: " . $e->getMessage();
}

$conn->close();
?>