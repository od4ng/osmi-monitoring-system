<?php
// ==========================================
// DATABASE BACKUP
// ==========================================
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';

if (!isAdmin()) {
    header('Location: index.php');
    exit();
}

// Get all tables
$conn = getConnection();
$tables = [];
$result = $conn->query("SHOW TABLES");
while ($row = $result->fetch_row()) {
    $tables[] = $row[0];
}

$output = "-- OSMI System Database Backup\n";
$output .= "-- Generated: " . date('Y-m-d H:i:s') . "\n\n";

foreach ($tables as $table) {
    $output .= "DROP TABLE IF EXISTS `$table`;\n";
    
    $create = $conn->query("SHOW CREATE TABLE `$table`");
    $row = $create->fetch_row();
    $output .= $row[1] . ";\n\n";
    
    $data = $conn->query("SELECT * FROM `$table`");
    while ($row = $data->fetch_assoc()) {
        $output .= "INSERT INTO `$table` VALUES (";
        $values = array_map(function($val) use ($conn) {
            return $val === null ? 'NULL' : "'" . $conn->real_escape_string($val) . "'";
        }, $row);
        $output .= implode(', ', $values);
        $output .= ");\n";
    }
    $output .= "\n";
}

$filename = 'osmi_backup_' . date('Y-m-d_H-i-s') . '.sql';

header('Content-Type: application/sql');
header('Content-Disposition: attachment; filename="' . $filename . '"');
echo $output;

logAudit($_SESSION['user_id'], 'EXPORT', 'backup', 0, "Downloaded database backup");
exit();