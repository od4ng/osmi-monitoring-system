<?php
// ==========================================
// UPDATE APPLICANT STATUS - OSMI SYSTEM
// LIGHT THEME
// ==========================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Security check: only admin can access
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

// Load required files
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';

// Get database connection
$conn = getConnection();

// Validate applicant ID
$applicant_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($applicant_id <= 0) {
    die("❌ Invalid or missing applicant ID.");
}

// Get applicant details
$stmt = $conn->prepare("SELECT * FROM applicants WHERE id = ?");
$stmt->bind_param("i", $applicant_id);
$stmt->execute();
$applicant = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$applicant) {
    die("❌ Applicant record not found.");
}

// Initialize messages
$success_msg = '';
$error_msg = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    $new_status = trim($_POST['status'] ?? '');
    $notes = trim($_POST['notes'] ?? '');
    $old_status = $applicant['current_status'];

    // Basic validation
    if (empty($new_status)) {
        $error_msg = "⚠️ Please select a status.";
    } elseif ($new_status === $old_status) {
        $error_msg = "ℹ️ Status is already set to '{$new_status}' — no changes made.";
    } else {
        // Update applicant status
        $update_stmt = $conn->prepare("UPDATE applicants SET current_status = ?, last_updated = NOW() WHERE id = ?");
        $update_stmt->bind_param("si", $new_status, $applicant_id);

        if ($update_stmt->execute()) {
            // Save to status history
            $history_stmt = $conn->prepare("INSERT INTO status_history (applicant_id, status, notes, updated_by, created_at) VALUES (?, ?, ?, ?, NOW())");
            $history_stmt->bind_param("issi", $applicant_id, $new_status, $notes, $_SESSION['user_id']);
            $history_stmt->execute();
            $history_stmt->close();

            // Log action to audit trail
            $audit_details = "Status changed from '{$old_status}' to '{$new_status}'";
            if (!empty($notes)) {
                $audit_details .= " | Notes: {$notes}";
            }
            logAudit(
                $_SESSION['user_id'],
                'UPDATE_STATUS',
                'applicants',
                $applicant_id,
                $audit_details
            );

            // ==========================================
            // 🔔 SEND NOTIFICATION TO APPLICANT
            // ==========================================
            $admin_name = $_SESSION['full_name'] ?? 'Admin';
            $notif_title = 'Status Updated';
            $notif_message = "Your application status has been updated to '{$new_status}' by {$admin_name}.";
            
            try {
                $notif_stmt = $conn->prepare("
                    INSERT INTO notifications 
                    (user_id, user_type, type, title, message, is_read, created_at) 
                    VALUES (?, 'applicant', 'status', ?, ?, 0, NOW())
                ");
                $notif_stmt->bind_param("iss", $applicant_id, $notif_title, $notif_message);
                $notif_stmt->execute();
                $notif_stmt->close();
            } catch (Exception $e) {
                // If the notifications table doesn't exist, we silently skip
                // (or you can log the error if needed)
                error_log("Notification insert failed: " . $e->getMessage());
            }

            // Refresh data
            $applicant['current_status'] = $new_status;
            $success_msg = "✅ Status updated successfully to: <strong>{$new_status}</strong>";
        } else {
            $error_msg = "❌ Error updating record: " . $update_stmt->error;
        }
        $update_stmt->close();
    }
}

// Get status history
$history_query = "
    SELECT sh.*, 
           COALESCE(u.username, 'System / Unknown') AS updated_by_name
    FROM status_history sh
    LEFT JOIN users u ON sh.updated_by = u.id
    WHERE sh.applicant_id = ?
    ORDER BY sh.created_at DESC
";
$history_stmt = $conn->prepare($history_query);
$history_stmt->bind_param("i", $applicant_id);
$history_stmt->execute();
$history = $history_stmt->get_result();
$history_count = $history->num_rows;
$history_stmt->close();
$conn->close();

// Helper function for status styling - Light Theme
function getStatusStyle($status) {
    $styles = [
        'Applied'               => ['bg' => '#dbeafe', 'text' => '#1e40af', 'icon' => 'bi-file-earmark'],
        'Initial Screening'     => ['bg' => '#e0f2fe', 'text' => '#0369a1', 'icon' => 'bi-search'],
        'Interview'             => ['bg' => '#d1fae5', 'text' => '#065f46', 'icon' => 'bi-chat-dots'],
        'Skill Assessment'      => ['bg' => '#fef3c7', 'text' => '#92400e', 'icon' => 'bi-clipboard-check'],
        'For Medical'           => ['bg' => '#d1fae5', 'text' => '#065f46', 'icon' => 'bi-heart-pulse'],
        'For Contract Signing'  => ['bg' => '#ede9fe', 'text' => '#5b21b6', 'icon' => 'bi-pen'],
        'For OEC'               => ['bg' => '#cffafe', 'text' => '#0e7490', 'icon' => 'bi-file-check'],
        'For PDOS'              => ['bg' => '#fed7aa', 'text' => '#9a3412', 'icon' => 'bi-person-video'],
        'For Visa'              => ['bg' => '#fce7f3', 'text' => '#9d174d', 'icon' => 'bi-passport'],
        'For Ticket'            => ['bg' => '#e0f2fe', 'text' => '#0369a1', 'icon' => 'bi-airplane'],
        'Ready for Deployment'  => ['bg' => '#d1fae5', 'text' => '#065f46', 'icon' => 'bi-check2-circle'],
        'Deployed'              => ['bg' => '#a7f3d0', 'text' => '#064e3b', 'icon' => 'bi-airplane-engines'],
        'Selected'              => ['bg' => '#dbeafe', 'text' => '#1e40af', 'icon' => 'bi-check-circle'],
        'Unselected'            => ['bg' => '#ede9fe', 'text' => '#5b21b6', 'icon' => 'bi-x-circle'],
        'Unfit'                 => ['bg' => '#fecaca', 'text' => '#991b1b', 'icon' => 'bi-exclamation-triangle'],
        'Failed'                => ['bg' => '#fecaca', 'text' => '#991b1b', 'icon' => 'bi-x-octagon'],
        'Manpower Pooling'      => ['bg' => '#fef3c7', 'text' => '#92400e', 'icon' => 'bi-people'],
        'Backout'               => ['bg' => '#fed7aa', 'text' => '#9a3412', 'icon' => 'bi-arrow-return-left']
    ];
    return $styles[$status] ?? ['bg' => '#f3f4f6', 'text' => '#4b5563', 'icon' => 'bi-question-circle'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Update Applicant Status - OSMI</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        /* ==========================================================
           DESIGN SYSTEM - LIGHT THEME
           ========================================================== */
        :root {
            --osmi-blue: #0a2b5e;
            --osmi-blue-light: #1a3a7a;
            --osmi-red: #c9222c;
            --osmi-red-dark: #a01a22;
            --osmi-gray-50: #f8fafc;
            --osmi-gray-100: #f1f5f9;
            --osmi-gray-200: #e2e8f0;
            --osmi-gray-300: #cbd5e1;
            --osmi-gray-400: #94a3b8;
            --osmi-gray-500: #64748b;
            --osmi-gray-600: #475569;
            --osmi-gray-700: #334155;
            --osmi-gray-800: #1e293b;
            --osmi-gray-900: #0f172a;
            --shadow-sm: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -2px rgba(0, 0, 0, 0.1);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -4px rgba(0, 0, 0, 0.1);
            --radius-md: 0.75rem;
            --radius-lg: 1rem;
            --transition: 0.25s cubic-bezier(0.16, 1, 0.3, 1);
        }

        * {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            box-sizing: border-box;
        }

        body {
            background: var(--osmi-gray-100);
            margin: 0;
            padding: 0;
            min-height: 100vh;
            color: var(--osmi-gray-800);
        }

        /* ==========================================================
           LAYOUT
           ========================================================== */
        .main-content {
            margin-left: 260px;
            padding: 20px 28px 30px;
            min-height: calc(100vh - 64px);
            transition: margin-left 0.35s cubic-bezier(0.16, 1, 0.3, 1);
        }

        @media (max-width: 992px) {
            .main-content {
                margin-left: 0;
                padding: 14px;
            }
        }
        @media (max-width: 576px) {
            .main-content {
                padding: 10px;
            }
        }

        .hamburger-toggle {
            display: none;
            background: transparent;
            border: none;
            color: var(--osmi-gray-500);
            padding: 6px 8px;
            border-radius: var(--radius-md);
            cursor: pointer;
            transition: background 0.2s, color 0.2s;
            font-size: 1.5rem;
        }
        .hamburger-toggle:hover {
            background: var(--osmi-gray-100);
            color: var(--osmi-gray-700);
        }
        @media (max-width: 992px) {
            .hamburger-toggle {
                display: block !important;
            }
        }

        /* ==========================================================
           PAGE HEADER
           ========================================================== */
        .page-header {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            gap: 10px;
        }
        .page-header h2 {
            font-weight: 800;
            color: var(--osmi-gray-800);
            margin: 0;
            font-size: 1.4rem;
            letter-spacing: -0.3px;
        }
        .page-header h2 i {
            color: var(--osmi-red);
        }
        .page-header .subtitle {
            color: var(--osmi-gray-500);
            font-size: 0.8rem;
            font-weight: 400;
            margin: 2px 0 0;
        }
        .page-header .header-actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            align-items: center;
        }

        .header-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 12px;
            border-radius: 30px;
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            font-size: 0.65rem;
            color: var(--osmi-gray-600);
            box-shadow: var(--shadow-sm);
        }
        .header-badge .badge-count {
            font-weight: 800;
            font-size: 0.8rem;
            color: var(--osmi-gray-800);
        }

        /* ==========================================================
           CARDS - LIGHT
           ========================================================== */
        .card-light {
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-lg);
            overflow: hidden;
            box-shadow: var(--shadow-sm);
            transition: border-color 0.3s, box-shadow 0.3s;
            height: 100%;
        }
        .card-light:hover {
            border-color: var(--osmi-gray-300);
            box-shadow: var(--shadow-md);
        }

        .card-header-light {
            padding: 12px 18px;
            border-bottom: 1px solid var(--osmi-gray-200);
            font-weight: 700;
            font-size: 0.8rem;
            color: var(--osmi-gray-700);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 6px;
            background: var(--osmi-gray-50);
        }
        .card-header-light .header-icon {
            color: var(--osmi-red);
            margin-right: 6px;
            font-size: 0.9rem;
        }
        .card-header-light .badge-light {
            background: var(--osmi-gray-100);
            color: var(--osmi-gray-500);
            padding: 2px 10px;
            border-radius: 30px;
            font-size: 0.55rem;
            font-weight: 600;
        }

        .card-body-light {
            padding: 16px 18px;
        }

        /* ==========================================================
           STATUS HERO
           ========================================================== */
        .status-hero {
            padding: 16px;
            border-radius: var(--radius-md);
            text-align: center;
            margin-top: 12px;
            background: var(--osmi-gray-50);
            border: 1px solid var(--osmi-gray-200);
        }
        .status-hero .status-label {
            font-size: 0.6rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: var(--osmi-gray-500);
            font-weight: 600;
            margin-bottom: 6px;
        }
        .status-hero .status-badge-lg {
            font-size: 1.2rem;
            font-weight: 700;
            padding: 8px 20px;
            border-radius: 9999px;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
        }

        /* ==========================================================
           FORM ELEMENTS - LIGHT
           ========================================================== */
        .form-label-light {
            font-weight: 600;
            font-size: 0.75rem;
            color: var(--osmi-gray-700);
            margin-bottom: 4px;
            display: flex;
            align-items: center;
            gap: 4px;
        }
        .form-label-light i {
            color: var(--osmi-red);
            font-size: 0.7rem;
        }
        .form-label-light .required {
            color: var(--osmi-red);
        }

        .form-control-light,
        .form-select-light {
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-md);
            padding: 8px 14px;
            font-size: 0.85rem;
            color: var(--osmi-gray-800);
            transition: all var(--transition);
        }
        .form-control-light::placeholder {
            color: var(--osmi-gray-400);
        }
        .form-control-light:focus,
        .form-select-light:focus {
            border-color: var(--osmi-blue);
            box-shadow: 0 0 0 3px rgba(10, 43, 94, 0.08);
            color: var(--osmi-gray-800);
        }
        .form-select-light option {
            background: #ffffff;
            color: var(--osmi-gray-800);
        }

        /* ==========================================================
           BUTTONS
           ========================================================== */
        .btn {
            border-radius: var(--radius-md);
            font-weight: 600;
            transition: all var(--transition);
            padding: 8px 20px;
            font-size: 0.82rem;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.06);
        }
        .btn:active {
            transform: translateY(0);
        }

        .btn-primary {
            background: var(--osmi-red);
            border: none;
            color: #fff;
            box-shadow: 0 4px 12px rgba(201, 34, 44, 0.15);
        }
        .btn-primary:hover {
            background: var(--osmi-red-dark);
            color: #fff;
        }

        .btn-secondary {
            background: #ffffff;
            border: 1px solid var(--osmi-gray-200);
            color: var(--osmi-gray-600);
        }
        .btn-secondary:hover {
            background: var(--osmi-gray-50);
            color: var(--osmi-gray-800);
            border-color: var(--osmi-gray-300);
        }

        .btn-danger {
            background: #dc2626;
            border: none;
            color: #fff;
        }
        .btn-danger:hover {
            background: #b91c1c;
            color: #fff;
        }

        .btn-sm {
            padding: 4px 12px;
            font-size: 0.72rem;
            border-radius: var(--radius-md);
        }

        .btn-back {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 14px;
            background: transparent;
            color: var(--osmi-gray-500);
            border: 1px solid var(--osmi-gray-200);
            border-radius: var(--radius-md);
            font-weight: 600;
            font-size: 0.8rem;
            text-decoration: none;
            transition: all var(--transition);
            cursor: pointer;
        }
        .btn-back:hover {
            background: var(--osmi-gray-50);
            border-color: var(--osmi-gray-300);
            color: var(--osmi-gray-700);
            transform: translateX(-3px);
            text-decoration: none;
        }

        /* ==========================================================
           ALERTS - LIGHT
           ========================================================== */
        .alert-light {
            border-radius: var(--radius-md);
            border: 1px solid var(--osmi-gray-200);
            padding: 12px 18px;
            background: #ffffff;
            border-left: 4px solid transparent;
            margin-bottom: 16px;
            box-shadow: var(--shadow-sm);
        }
        .alert-light.alert-success {
            border-left-color: #059669;
            background: #ecfdf5;
            color: #065f46;
        }
        .alert-light.alert-danger {
            border-left-color: var(--osmi-red);
            background: #fef2f2;
            color: #991b1b;
        }
        .alert-light.alert-info {
            border-left-color: var(--osmi-blue);
            background: #eff6ff;
            color: #1e40af;
        }
        .alert-light .alert-icon {
            font-size: 1.1rem;
        }
        .alert-light.alert-success .alert-icon {
            color: #059669;
        }
        .alert-light.alert-danger .alert-icon {
            color: var(--osmi-red);
        }
        .alert-light.alert-info .alert-icon {
            color: var(--osmi-blue);
        }

        /* ==========================================================
           TIMELINE - LIGHT
           ========================================================== */
        .timeline-container {
            max-height: 480px;
            overflow-y: auto;
            padding-right: 4px;
            position: relative;
        }
        .timeline-container::-webkit-scrollbar {
            width: 4px;
        }
        .timeline-container::-webkit-scrollbar-track {
            background: transparent;
        }
        .timeline-container::-webkit-scrollbar-thumb {
            background: var(--osmi-gray-300);
            border-radius: 10px;
        }

        .timeline-line {
            position: absolute;
            left: 14px;
            top: 0;
            height: 100%;
            width: 2px;
            background: var(--osmi-gray-200);
        }

        .timeline-item {
            position: relative;
            padding-left: 44px;
            padding-bottom: 20px;
        }
        .timeline-item:last-child {
            padding-bottom: 0;
        }

        .timeline-dot {
            position: absolute;
            left: 0;
            top: 4px;
            width: 28px;
            height: 28px;
            border-radius: 50%;
            background: #ffffff;
            border: 3px solid var(--osmi-blue);
            box-shadow: 0 0 0 4px rgba(10, 43, 94, 0.08);
            z-index: 2;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.7rem;
            color: var(--osmi-blue);
        }

        .timeline-content {
            background: var(--osmi-gray-50);
            border-radius: var(--radius-md);
            padding: 12px 16px;
            border: 1px solid var(--osmi-gray-200);
            transition: all 0.2s ease;
        }
        .timeline-content:hover {
            background: var(--osmi-gray-100);
            transform: translateX(4px);
            border-color: var(--osmi-gray-300);
        }

        .timeline-status {
            font-weight: 700;
            font-size: 0.88rem;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .timeline-notes {
            font-size: 0.8rem;
            color: var(--osmi-gray-600);
            font-style: italic;
            margin: 4px 0 6px;
        }
        .timeline-meta {
            font-size: 0.7rem;
            color: var(--osmi-gray-500);
            display: flex;
            flex-wrap: wrap;
            gap: 14px;
        }
        .timeline-meta i {
            font-size: 0.65rem;
        }

        /* ==========================================================
           INFO ITEMS - LIGHT
           ========================================================== */
        .info-item {
            display: flex;
            flex-direction: column;
            padding: 4px 0;
        }
        .info-item .info-label {
            font-size: 0.55rem;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: var(--osmi-gray-500);
            font-weight: 600;
        }
        .info-item .info-value {
            font-size: 0.85rem;
            font-weight: 600;
            color: var(--osmi-gray-800);
            margin-top: 1px;
        }

        /* ==========================================================
           EMPTY STATE
           ========================================================== */
        .empty-state {
            padding: 32px 20px;
            text-align: center;
            color: var(--osmi-gray-500);
        }
        .empty-state i {
            font-size: 2.5rem;
            opacity: 0.3;
            display: block;
            margin-bottom: 10px;
            color: var(--osmi-gray-300);
        }
        .empty-state h6 {
            font-weight: 700;
            color: var(--osmi-gray-700);
            margin: 0 0 4px;
        }
        .empty-state p {
            margin: 0;
            font-size: 0.85rem;
        }

        /* ==========================================================
           ACTION BAR
           ========================================================== */
        .action-bar {
            margin-top: 20px;
            background: #ffffff;
            border-radius: var(--radius-lg);
            padding: 12px 18px;
            border: 1px solid var(--osmi-gray-200);
            box-shadow: var(--shadow-sm);
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            justify-content: center;
        }
        .action-bar .btn {
            flex: 1;
            min-width: 140px;
            justify-content: center;
        }

        /* ==========================================================
           BACK TO TOP
           ========================================================== */
        .back-to-top {
            position: fixed;
            bottom: 24px;
            right: 24px;
            width: 38px;
            height: 38px;
            border-radius: 50%;
            background: var(--osmi-red);
            color: #fff;
            border: none;
            font-size: 1rem;
            cursor: pointer;
            display: none;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 16px rgba(201, 34, 44, 0.25);
            transition: all 0.3s ease;
            z-index: 999;
        }
        .back-to-top:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 24px rgba(201, 34, 44, 0.35);
            background: var(--osmi-red-dark);
        }

        /* ==========================================================
           ANIMATIONS
           ========================================================== */
        @keyframes fadeSlideUp {
            from {
                opacity: 0;
                transform: translateY(16px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        .animate-fade-in {
            animation: fadeSlideUp 0.4s ease forwards;
        }
        .animate-fade-in-d1 {
            animation-delay: 0.06s;
            opacity: 0;
        }
        .animate-fade-in-d2 {
            animation-delay: 0.12s;
            opacity: 0;
        }

        /* ==========================================================
           RESPONSIVE
           ========================================================== */
        @media (max-width: 992px) {
            .page-header {
                flex-direction: column;
                align-items: stretch;
            }
            .page-header h2 {
                font-size: 1.2rem;
            }
            .card-header-light {
                padding: 10px 14px;
                flex-direction: column;
                align-items: stretch;
            }
            .card-body-light {
                padding: 12px 14px;
            }
            .action-bar {
                flex-direction: column;
                align-items: stretch;
            }
            .action-bar .btn {
                flex: none;
                width: 100%;
            }
        }

        @media (max-width: 768px) {
            .main-content {
                padding: 10px;
            }
            .page-header .subtitle {
                font-size: 0.75rem;
            }
            .status-hero .status-badge-lg {
                font-size: 1rem;
                padding: 6px 14px;
            }
            .timeline-content {
                padding: 10px 12px;
            }
            .timeline-item {
                padding-left: 36px;
                padding-bottom: 14px;
            }
            .timeline-dot {
                width: 22px;
                height: 22px;
                font-size: 0.55rem;
            }
        }

        @media (max-width: 480px) {
            .main-content {
                padding: 6px;
            }
            .page-header h2 {
                font-size: 1rem;
            }
            .card-header-light {
                font-size: 0.75rem;
                padding: 8px 10px;
            }
            .card-body-light {
                padding: 8px 10px;
            }
            .status-hero .status-badge-lg {
                font-size: 0.85rem;
                padding: 4px 10px;
            }
            .form-control-light,
            .form-select-light {
                font-size: 0.75rem;
                padding: 6px 10px;
            }
            .btn {
                font-size: 0.7rem;
                padding: 6px 14px;
            }
            .info-item .info-value {
                font-size: 0.75rem;
            }
            .timeline-status {
                font-size: 0.78rem;
            }
            .timeline-notes {
                font-size: 0.7rem;
            }
            .timeline-meta {
                font-size: 0.6rem;
                gap: 8px;
            }
        }
    </style>
</head>
<body>
    <?php include 'includes/sidebar.php'; ?>
    <?php include 'includes/topbar.php'; ?>

    <div class="main-content">
        <!-- Mobile Toggle -->
        <div class="d-flex justify-content-between align-items-center mb-3 d-lg-none">
            <button class="hamburger-toggle" onclick="toggleSidebar()">
                <i class="bi bi-list"></i>
            </button>
            <h5 class="mb-0 fw-bold text-osmi-gray-800" style="font-size:0.95rem;">Update Status</h5>
            <a href="applicant_view.php?id=<?= $applicant_id ?>" class="btn-back">
                <i class="bi bi-arrow-left"></i> Back
            </a>
        </div>

        <!-- ========================================== -->
        <!-- PAGE HEADER -->
        <!-- ========================================== -->
        <div class="page-header animate-fade-in">
            <div>
                <h2><i class="bi bi-arrow-repeat me-2"></i>Update Applicant Status</h2>
                <p class="subtitle">
                    <?= htmlspecialchars($applicant['full_name']) ?>
                    <span class="header-badge ms-2" style="display:inline-flex;">
                        <i class="bi bi-hash"></i> <?= htmlspecialchars($applicant['unique_id']) ?>
                    </span>
                </p>
            </div>
            <div class="header-actions">
                <a href="applicant_view.php?id=<?= $applicant_id ?>" class="btn-back">
                    <i class="bi bi-arrow-left"></i> Back to Profile
                </a>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- ALERTS -->
        <!-- ========================================== -->
        <?php if ($success_msg): ?>
            <div class="alert-light alert-success animate-fade-in" role="alert">
                <div class="d-flex align-items-center gap-3">
                    <i class="bi bi-check-circle-fill alert-icon"></i>
                    <span><?= $success_msg ?></span>
                </div>
            </div>
        <?php endif; ?>
        <?php if ($error_msg): ?>
            <div class="alert-light alert-danger animate-fade-in" role="alert">
                <div class="d-flex align-items-center gap-3">
                    <i class="bi bi-exclamation-triangle-fill alert-icon"></i>
                    <span><?= $error_msg ?></span>
                </div>
            </div>
        <?php endif; ?>

        <!-- ========================================== -->
        <!-- MAIN CONTENT - TWO COLUMNS -->
        <!-- ========================================== -->
        <div class="row g-4">
            <!-- LEFT: Applicant Information -->
            <div class="col-lg-6">
                <div class="card-light animate-fade-in animate-fade-in-d1">
                    <div class="card-header-light">
                        <span>
                            <i class="bi bi-person-vcard header-icon"></i> Applicant Information
                        </span>
                        <span class="badge-light">
                            <i class="bi bi-hash"></i> <?= htmlspecialchars($applicant['unique_id']) ?>
                        </span>
                    </div>
                    <div class="card-body-light">
                        <div class="row g-2">
                            <div class="col-12">
                                <div class="info-item">
                                    <span class="info-label"><i class="bi bi-person"></i> Full Name</span>
                                    <span class="info-value" style="font-size:1.1rem;"><?= htmlspecialchars($applicant['full_name']) ?></span>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="info-item">
                                    <span class="info-label"><i class="bi bi-envelope"></i> Email</span>
                                    <span class="info-value"><?= htmlspecialchars($applicant['email'] ?? 'N/A') ?></span>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="info-item">
                                    <span class="info-label"><i class="bi bi-telephone"></i> Contact</span>
                                    <span class="info-value"><?= htmlspecialchars($applicant['contact_number'] ?? 'N/A') ?></span>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="info-item">
                                    <span class="info-label"><i class="bi bi-briefcase"></i> Position</span>
                                    <span class="info-value"><?= htmlspecialchars($applicant['position_applied'] ?? 'N/A') ?></span>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="info-item">
                                    <span class="info-label"><i class="bi bi-calendar-plus"></i> Applied On</span>
                                    <span class="info-value"><?= isset($applicant['created_at']) ? date('M d, Y', strtotime($applicant['created_at'])) : 'N/A' ?></span>
                                </div>
                            </div>
                        </div>

                        <!-- Current Status Hero -->
                        <?php $current = getStatusStyle($applicant['current_status']); ?>
                        <div class="status-hero" style="border-color: <?= $current['text'] ?>40;">
                            <div class="status-label">Current Status</div>
                            <span class="status-badge-lg" style="color: <?= $current['text'] ?>; background: <?= $current['bg'] ?>; border-color: <?= $current['text'] ?>30;">
                                <i class="bi <?= $current['icon'] ?>"></i>
                                <?= htmlspecialchars($applicant['current_status']) ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- RIGHT: Update Status Form -->
            <div class="col-lg-6">
                <div class="card-light animate-fade-in animate-fade-in-d1">
                    <div class="card-header-light">
                        <span>
                            <i class="bi bi-pencil-square header-icon"></i> Update Status
                        </span>
                        <span class="badge-light">Change Stage</span>
                    </div>
                    <div class="card-body-light">
                        <form method="POST" onsubmit="return confirm('Are you sure you want to change the status?');">
                            <div class="mb-3">
                                <label class="form-label-light">New Status <span class="required">*</span></label>
                                <select name="status" class="form-select-light form-select" required>
                                    <?php
                                    $all_statuses = [
                                        'Applied', 'Initial Screening', 'Interview', 'Skill Assessment',
                                        'For Medical', 'For Contract Signing', 'For OEC', 'For PDOS',
                                        'For Visa', 'For Ticket', 'Ready for Deployment', 'Deployed',
                                        'Selected', 'Unselected', 'Unfit', 'Failed', 'Manpower Pooling', 'Backout'
                                    ];
                                    foreach ($all_statuses as $status):
                                        $selected = ($status === $applicant['current_status']) ? 'selected' : '';
                                    ?>
                                        <option value="<?= htmlspecialchars($status) ?>" <?= $selected ?>>
                                            <?= htmlspecialchars($status) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label-light"><i class="bi bi-sticky"></i> Internal Notes</label>
                                <input type="text" name="notes" class="form-control-light form-control" placeholder="Reason / remarks..." value="<?= htmlspecialchars($_POST['notes'] ?? '') ?>">
                                <small class="text-muted" style="color: var(--osmi-gray-500) !important; font-size:0.65rem;">Only visible to admin/staff</small>
                            </div>
                            <button type="submit" name="update_status" class="btn btn-primary w-100">
                                <i class="bi bi-check-circle"></i> Save Update
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- STATUS HISTORY -->
        <!-- ========================================== -->
        <div class="row g-4 mt-3">
            <div class="col-12">
                <div class="card-light animate-fade-in animate-fade-in-d2">
                    <div class="card-header-light">
                        <span>
                            <i class="bi bi-clock-history header-icon"></i> Status History
                        </span>
                        <span class="badge-light">
                            <i class="bi bi-list"></i> <?= $history_count ?> record<?= $history_count !== 1 ? 's' : '' ?>
                        </span>
                    </div>
                    <div class="card-body-light">
                        <div class="timeline-container">
                            <?php if ($history_count > 0): ?>
                                <div class="timeline-line"></div>
                                <?php while ($row = $history->fetch_assoc()): ?>
                                    <?php $s = getStatusStyle($row['status']); ?>
                                    <div class="timeline-item">
                                        <div class="timeline-dot" style="border-color: <?= $s['text'] ?>; color: <?= $s['text'] ?>;">
                                            <i class="bi <?= $s['icon'] ?>"></i>
                                        </div>
                                        <div class="timeline-content">
                                            <div class="timeline-status" style="color: <?= $s['text'] ?>;">
                                                <i class="bi <?= $s['icon'] ?>"></i>
                                                <?= htmlspecialchars($row['status']) ?>
                                            </div>
                                            <?php if (!empty($row['notes'])): ?>
                                                <div class="timeline-notes">
                                                    <i class="bi bi-chat-quote"></i>
                                                    <?= htmlspecialchars($row['notes']) ?>
                                                </div>
                                            <?php endif; ?>
                                            <div class="timeline-meta">
                                                <span>
                                                    <i class="bi bi-calendar3"></i>
                                                    <?= date('M d, Y', strtotime($row['created_at'])) ?>
                                                </span>
                                                <span>
                                                    <i class="bi bi-clock"></i>
                                                    <?= date('h:i A', strtotime($row['created_at'])) ?>
                                                </span>
                                                <span>
                                                    <i class="bi bi-person"></i>
                                                    <?= htmlspecialchars($row['updated_by_name'] ?? 'System') ?>
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <div class="empty-state">
                                    <i class="bi bi-journal-text"></i>
                                    <h6>No status history</h6>
                                    <p>No status updates recorded for this applicant yet.</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- ACTION BAR -->
        <!-- ========================================== -->
        <div class="action-bar animate-fade-in animate-fade-in-d2">
            <a href="applicant_view.php?id=<?= $applicant_id ?>" class="btn btn-secondary">
                <i class="bi bi-eye"></i> View Full Profile
            </a>
            <a href="applicant_documents.php?id=<?= $applicant_id ?>" class="btn btn-danger">
                <i class="bi bi-folder"></i> Manage Documents
            </a>
            <a href="applicants.php" class="btn btn-secondary">
                <i class="bi bi-arrow-left"></i> Back to List
            </a>
        </div>

        <!-- ========================================== -->
        <!-- FOOTER -->
        <!-- ========================================== -->
        <div class="text-center text-muted small mt-4 pt-3 border-top" style="color: var(--osmi-gray-500) !important; border-color: var(--osmi-gray-200) !important;">
            <i class="bi bi-clock me-1"></i> Page generated: <?= date('Y-m-d H:i:s') ?>
            <span class="mx-2">|</span>
            <i class="bi bi-person-check me-1"></i> <?= htmlspecialchars($applicant['full_name']) ?>
            <span class="mx-2">|</span>
            <i class="bi bi-hash me-1"></i> <?= $applicant['unique_id'] ?>
        </div>
    </div>

    <!-- ========================================== -->
    <!-- BACK TO TOP -->
    <!-- ========================================== -->
    <button class="back-to-top" id="backToTop" onclick="window.scrollTo({top:0,behavior:'smooth'})">
        <i class="bi bi-chevron-up"></i>
    </button>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // ==========================================
        // SIDEBAR TOGGLE (uses global toggleSidebar)
        // ==========================================

        // ==========================================
        // BACK TO TOP
        // ==========================================
        const backToTopBtn = document.getElementById('backToTop');
        window.addEventListener('scroll', function() {
            if (backToTopBtn) {
                backToTopBtn.style.display = window.scrollY > 400 ? 'flex' : 'none';
            }
        });

        // ==========================================
        // AUTO-DISMISS ALERTS
        // ==========================================
        document.addEventListener('DOMContentLoaded', function() {
            const alerts = document.querySelectorAll('.alert-light');
            alerts.forEach(alert => {
                setTimeout(() => {
                    alert.style.transition = 'opacity 0.5s ease';
                    alert.style.opacity = '0';
                    setTimeout(() => {
                        alert.style.display = 'none';
                    }, 500);
                }, 6000);
            });
        });

        // ==========================================
        // KEYBOARD SHORTCUTS
        // ==========================================
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                const sidebar = document.getElementById('appSidebar');
                if (window.innerWidth <= 992 && sidebar && sidebar.classList.contains('open')) {
                    closeSidebar();
                }
            }
        });
    </script>
</body>
</html>