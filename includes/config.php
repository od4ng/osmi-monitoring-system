<?php
// Database configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');      // Change if you have a password
define('DB_PASS', '');          // Enter your MySQL password
define('DB_NAME', 'osmi_system');

// Base URL (Change this to your project path)
define('BASE_URL', 'http://localhost/osmi_system/');

// Start session if not started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
?>