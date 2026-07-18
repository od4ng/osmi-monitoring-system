<?php
// ==========================================
// FORGOT PASSWORD - OSMI SYSTEM
// ==========================================
require_once 'includes/config.php';
require_once 'includes/db.php';
require_once 'includes/functions.php';
require_once 'includes/mail_functions.php';

$conn = getConnection();
$error = '';
$success = '';

// ==========================================
// HANDLE FORM SUBMISSION (with prepared statements)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email']);
    
    if (empty($email)) {
        $error = "Please enter your email address.";
    } else {
        // ==========================================
        // CHECK IF EMAIL EXISTS (Applicant or Admin)
        // ==========================================
        
        // Check in applicants table
        $check_applicant = $conn->prepare("SELECT id, full_name, 'applicant' as user_type FROM applicants WHERE email = ?");
        $check_applicant->bind_param("s", $email);
        $check_applicant->execute();
        $applicant_result = $check_applicant->get_result();
        
        // Check in users table (admin)
        $check_admin = $conn->prepare("SELECT id, full_name, 'admin' as user_type FROM users WHERE username = ?");
        $check_admin->bind_param("s", $email);
        $check_admin->execute();
        $admin_result = $check_admin->get_result();
        
        $user = null;
        $user_type = '';
        
        if ($applicant_result->num_rows > 0) {
            $user = $applicant_result->fetch_assoc();
            $user_type = 'applicant';
        } elseif ($admin_result->num_rows > 0) {
            $user = $admin_result->fetch_assoc();
            $user_type = 'admin';
        } else {
            $error = "No account found with that email address.";
        }
        
        if ($user) {
            $user_id = $user['id'];
            $full_name = $user['full_name'];
            
            // Generate unique token
            $token = bin2hex(random_bytes(32));
            $expires_at = date('Y-m-d H:i:s', strtotime('+1 hour'));
            
            // Delete any existing tokens for this email
            $delete = $conn->prepare("DELETE FROM password_resets WHERE email = ?");
            $delete->bind_param("s", $email);
            $delete->execute();
            
            // Insert new token
            $insert = $conn->prepare("INSERT INTO password_resets (email, token, user_type, expires_at, created_at) VALUES (?, ?, ?, ?, NOW())");
            $insert->bind_param("ssss", $email, $token, $user_type, $expires_at);
            
            if ($insert->execute()) {
                // Build reset link
                $reset_link = "http://localhost/osmi_system/reset_password.php?token=$token&email=" . urlencode($email);
                
                // Send email using mail_functions.php
                $email_sent = sendPasswordResetEmail($email, $full_name, $reset_link);
                
                if ($email_sent) {
                    $success = "A password reset link has been sent to your email. Please check your inbox (and spam folder).";
                } else {
                    $error = "Failed to send email. Please try again later.";
                }
            } else {
                $error = "Database error: " . $conn->error;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - OSMI</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');
        * { font-family: 'Inter', sans-serif; }
        body { background: #f0f2f5; min-height: 100vh; display: flex; align-items: center; }

        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .animate-fade-in { animation: fadeInUp 0.5s ease forwards; }

        .card { border: none; border-radius: 16px; box-shadow: 0 10px 40px rgba(0,0,0,0.08); }
        .card-header { background: linear-gradient(135deg, #0a2b5e 0%, #1a3a7a 100%); border-radius: 16px 16px 0 0 !important; }
        .form-control { border-radius: 10px; border: 1.5px solid #e5e7eb; padding: 10px 16px; transition: all 0.2s; }
        .form-control:focus { border-color: #0a2b5e; box-shadow: 0 0 0 3px rgba(10,43,94,0.1); }
        .btn-primary { background: #0a2b5e; border: none; border-radius: 8px; padding: 10px 24px; font-weight: 600; transition: all 0.3s; }
        .btn-primary:hover { background: #1a3a7a; transform: translateY(-2px); box-shadow: 0 5px 15px rgba(10,43,94,0.3); }
        .btn-secondary { background: #6b7280; border: none; border-radius: 8px; padding: 10px 24px; font-weight: 600; transition: all 0.3s; }
        .btn-secondary:hover { background: #4b5563; transform: translateY(-2px); }
        .btn-success { background: #065f46; border: none; border-radius: 8px; padding: 10px 24px; font-weight: 600; transition: all 0.3s; }
        .btn-success:hover { background: #0a7a5a; transform: translateY(-2px); box-shadow: 0 5px 15px rgba(6,95,70,0.3); }
        .alert { border: none; border-radius: 12px; padding: 16px 20px; }
        .alert-success { background: #ecfdf5; color: #065f46; border-left: 4px solid #065f46; }
        .alert-danger { background: #fef2f2; color: #7f1d1d; border-left: 4px solid #c9222c; }

        .logo-container { text-align: center; margin-bottom: 20px; }
        .logo-container .logo-img { max-height: 60px; width: auto; }

        @media (max-width: 576px) {
            .card-body { padding: 20px !important; }
            .logo-container .logo-img { max-height: 45px; }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-6">
                <div class="card shadow animate-fade-in">
                    <div class="card-header text-white text-center py-3">
                        <h4 class="mb-0"><i class="bi bi-key me-2"></i>Forgot Password</h4>
                        <p class="mb-0 opacity-75 small">Enter your email to receive a reset link</p>
                    </div>
                    <div class="card-body p-4">
                        <!-- Logo -->
                        <div class="logo-container">
                            <img src="assets/images/logo.png" alt="OSMI Logo" class="logo-img" onerror="this.style.display='none'">
                        </div>

                        <?php if ($success): ?>
                            <div class="alert alert-success animate-fade-in">
                                <div class="d-flex align-items-start gap-3">
                                    <i class="bi bi-check-circle-fill fs-4"></i>
                                    <div>
                                        <h6 class="mb-1 fw-bold">Email Sent!</h6>
                                        <p class="mb-0 small"><?= $success ?></p>
                                    </div>
                                </div>
                                <div class="mt-3">
                                    <a href="login.php" class="btn btn-success btn-sm">
                                        <i class="bi bi-box-arrow-in-right"></i> Back to Login
                                    </a>
                                </div>
                            </div>
                        <?php else: ?>
                            <?php if ($error): ?>
                                <div class="alert alert-danger animate-fade-in">
                                    <div class="d-flex align-items-start gap-3">
                                        <i class="bi bi-exclamation-triangle-fill fs-4"></i>
                                        <div>
                                            <h6 class="mb-1 fw-bold">Error</h6>
                                            <p class="mb-0 small"><?= $error ?></p>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <form method="POST">
                                <div class="mb-3">
                                    <label class="form-label"><i class="bi bi-envelope me-1"></i> Email Address</label>
                                    <input type="email" name="email" class="form-control" placeholder="Enter your registered email" required>
                                    <small class="text-muted">We'll send a password reset link to this email.</small>
                                </div>
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="bi bi-send"></i> Send Reset Link
                                </button>
                            </form>

                            <div class="text-center mt-3">
                                <a href="login.php" class="text-decoration-none text-muted small">
                                    <i class="bi bi-arrow-left"></i> Back to Login
                                </a>
                                <span class="text-muted mx-2">|</span>
                                <a href="public/apply.php" class="text-decoration-none text-muted small">
                                    <i class="bi bi-pencil-square"></i> New Applicant?
                                </a>
                            </div>

                            <hr class="my-3">
                            <div class="text-center">
                                <small class="text-muted">
                                    <i class="bi bi-info-circle me-1"></i> 
                                    This works for both <strong>Applicant</strong> and <strong>Admin</strong> accounts.
                                </small>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>