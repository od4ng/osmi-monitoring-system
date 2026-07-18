<?php
// ==========================================
// RESET PASSWORD - OSMI SYSTEM
// ==========================================
require_once 'includes/config.php';
require_once 'includes/db.php';
require_once 'includes/functions.php';

$conn = getConnection();

$error = '';
$success = '';
$valid_token = false;
$email = '';
$token = '';
$user_type = '';

// ==========================================
// VALIDATE TOKEN (with prepared statements)
// ==========================================
if (isset($_GET['token']) && isset($_GET['email'])) {
    $token = $_GET['token'];
    $email = urldecode($_GET['email']);
    
    // Verify token
    $check = $conn->prepare("SELECT * FROM password_resets WHERE email = ? AND token = ? AND expires_at > NOW() AND used = 0");
    $check->bind_param("ss", $email, $token);
    $check->execute();
    $result = $check->get_result();
    
    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $user_type = $row['user_type'] ?? 'applicant';
        $valid_token = true;
    } else {
        $error = "Invalid or expired reset link. Please request a new one.";
    }
}

// ==========================================
// HANDLE PASSWORD RESET (with prepared statements)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = $_POST['email'];
    $token = $_POST['token'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];
    $user_type = $_POST['user_type'] ?? 'applicant';
    
    // Validate token again
    $check = $conn->prepare("SELECT * FROM password_resets WHERE email = ? AND token = ? AND expires_at > NOW() AND used = 0");
    $check->bind_param("ss", $email, $token);
    $check->execute();
    $result = $check->get_result();
    
    if ($result->num_rows === 0) {
        $error = "Invalid or expired reset link. Please request a new one.";
    } elseif (!validatePasswordStrength($new_password, $strength_error)) {
        $error = $strength_error;
    } elseif ($new_password !== $confirm_password) {
        $error = "Passwords do not match.";
    } else {
        // Update the password based on user type
        $new_hash = password_hash($new_password, PASSWORD_DEFAULT);
        
        if ($user_type === 'admin') {
            // Update admin password
            $update = $conn->prepare("UPDATE users SET password_hash = ? WHERE username = ?");
            $update->bind_param("ss", $new_hash, $email);
        } else {
            // Update applicant password
            $update = $conn->prepare("UPDATE applicants SET password_hash = ? WHERE email = ?");
            $update->bind_param("ss", $new_hash, $email);
        }
        
        if ($update->execute()) {
            // Mark token as used
            $mark_used = $conn->prepare("UPDATE password_resets SET used = 1 WHERE email = ? AND token = ?");
            $mark_used->bind_param("ss", $email, $token);
            $mark_used->execute();
            
            $success = "Password reset successfully! You can now login with your new password.";
            
            // Log audit
            require_once 'includes/functions.php';
            if ($user_type === 'admin') {
                logAudit(0, 'UPDATE', 'users', 0, "Admin password reset for $email");
            } else {
                logAudit(0, 'UPDATE', 'applicants', 0, "Applicant password reset for $email");
            }
        } else {
            $error = "Database error: " . $conn->error;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - OSMI</title>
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
        .btn-success { background: #065f46; border: none; border-radius: 8px; padding: 10px 24px; font-weight: 600; transition: all 0.3s; }
        .btn-success:hover { background: #0a7a5a; transform: translateY(-2px); box-shadow: 0 5px 15px rgba(6,95,70,0.3); }
        .btn-secondary { background: #6b7280; border: none; border-radius: 8px; padding: 10px 24px; font-weight: 600; transition: all 0.3s; }
        .btn-secondary:hover { background: #4b5563; transform: translateY(-2px); }
        .alert { border: none; border-radius: 12px; padding: 16px 20px; }
        .alert-success { background: #ecfdf5; color: #065f46; border-left: 4px solid #065f46; }
        .alert-danger { background: #fef2f2; color: #7f1d1d; border-left: 4px solid #c9222c; }

        .password-strength {
            height: 4px;
            border-radius: 10px;
            margin-top: 6px;
            background: #e5e7eb;
            transition: all 0.3s;
            overflow: hidden;
        }
        .password-strength .bar {
            height: 100%;
            width: 0%;
            border-radius: 10px;
            transition: all 0.3s;
        }
        .password-strength .bar.weak { width: 33%; background: #c9222c; }
        .password-strength .bar.medium { width: 66%; background: #f59e0b; }
        .password-strength .bar.strong { width: 100%; background: #065f46; }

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
                        <h4 class="mb-0"><i class="bi bi-key me-2"></i>Reset Password</h4>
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
                                        <h6 class="mb-1 fw-bold">Password Reset Successful!</h6>
                                        <p class="mb-0 small"><?= $success ?></p>
                                    </div>
                                </div>
                                <div class="mt-3">
                                    <a href="login.php" class="btn btn-success btn-sm">
                                        <i class="bi bi-box-arrow-in-right"></i> Go to Login
                                    </a>
                                </div>
                            </div>
                        <?php elseif ($error && !$valid_token): ?>
                            <div class="alert alert-danger animate-fade-in">
                                <div class="d-flex align-items-start gap-3">
                                    <i class="bi bi-exclamation-triangle-fill fs-4"></i>
                                    <div>
                                        <h6 class="mb-1 fw-bold">Invalid Link</h6>
                                        <p class="mb-0 small"><?= $error ?></p>
                                    </div>
                                </div>
                                <div class="mt-3">
                                    <a href="forgot_password.php" class="btn btn-primary btn-sm">
                                        <i class="bi bi-send"></i> Request New Link
                                    </a>
                                </div>
                            </div>
                        <?php elseif ($valid_token): ?>
                            <div class="alert alert-info border-0 rounded-4">
                                <i class="bi bi-info-circle me-2"></i> 
                                Resetting password for: <strong><?= htmlspecialchars($email) ?></strong>
                                <?php if ($user_type === 'admin'): ?>
                                    <span class="badge bg-danger ms-1">Admin</span>
                                <?php else: ?>
                                    <span class="badge bg-primary ms-1">Applicant</span>
                                <?php endif; ?>
                            </div>

                            <form method="POST">
                                <input type="hidden" name="email" value="<?= htmlspecialchars($email) ?>">
                                <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">
                                <input type="hidden" name="user_type" value="<?= htmlspecialchars($user_type) ?>">
                                
                                <div class="mb-3">
                                    <label class="form-label"><i class="bi bi-envelope me-1"></i> Email</label>
                                    <input type="email" class="form-control" value="<?= htmlspecialchars($email) ?>" disabled style="background: #f8f9fa;">
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label"><i class="bi bi-lock-fill me-1"></i> New Password</label>
                                    <input type="password" name="new_password" class="form-control" id="newPassword" placeholder="Minimum 8 characters" required onkeyup="checkStrength(this.value)">
                                    <div class="password-strength"><div class="bar" id="strengthBar"></div></div>
                                    <small class="text-muted" id="strengthText">Enter a password with at least 8 characters, uppercase, lowercase, number, and special character.</small>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label"><i class="bi bi-check-circle me-1"></i> Confirm New Password</label>
                                    <input type="password" name="confirm_password" class="form-control" id="confirmPassword" placeholder="Re-enter your new password" required>
                                    <small class="text-muted" id="confirmMsg"></small>
                                </div>
                                
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="bi bi-save"></i> Reset Password
                                </button>
                            </form>
                            
                            <div class="text-center mt-3">
                                <a href="login.php" class="text-decoration-none text-muted small">
                                    <i class="bi bi-arrow-left"></i> Back to Login
                                </a>
                            </div>
                        <?php else: ?>
                            <div class="alert alert-danger animate-fade-in">
                                <div class="d-flex align-items-start gap-3">
                                    <i class="bi bi-exclamation-triangle-fill fs-4"></i>
                                    <div>
                                        <h6 class="mb-1 fw-bold">Invalid Request</h6>
                                        <p class="mb-0 small">Please provide a valid reset link.</p>
                                    </div>
                                </div>
                                <div class="mt-3">
                                    <a href="forgot_password.php" class="btn btn-primary btn-sm">
                                        <i class="bi bi-send"></i> Request New Link
                                    </a>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Password Strength
        function checkStrength(password) {
            const bar = document.getElementById('strengthBar');
            const text = document.getElementById('strengthText');
            
            if (password.length === 0) {
                bar.className = 'bar';
                text.textContent = 'Enter a password with at least 8 characters, uppercase, lowercase, number, and special character.';
                return;
            }
            
            let strength = 0;
            if (password.length >= 8) strength++;
            if (password.length >= 12) strength++;
            if (/[a-z]/.test(password) && /[A-Z]/.test(password)) strength++;
            if (/\d/.test(password)) strength++;
            if (/[^a-zA-Z0-9]/.test(password)) strength++;
            
            if (strength <= 1) {
                bar.className = 'bar weak';
                text.textContent = '⚠️ Weak password. Add more characters and variety.';
                text.style.color = '#c9222c';
            } else if (strength <= 3) {
                bar.className = 'bar medium';
                text.textContent = '⚠️ Medium password. Add numbers and special characters.';
                text.style.color = '#f59e0b';
            } else {
                bar.className = 'bar strong';
                text.textContent = '✅ Strong password! Good job.';
                text.style.color = '#065f46';
            }
        }

        // Confirm Password Match
        document.getElementById('confirmPassword')?.addEventListener('keyup', function() {
            const newPass = document.getElementById('newPassword').value;
            const confirmPass = this.value;
            const msg = document.getElementById('confirmMsg');
            
            if (confirmPass.length === 0) {
                msg.textContent = '';
                return;
            }
            
            if (newPass === confirmPass) {
                msg.textContent = '✅ Passwords match!';
                msg.style.color = '#065f46';
            } else {
                msg.textContent = '❌ Passwords do not match.';
                msg.style.color = '#c9222c';
            }
        });
    </script>
</body>
</html>