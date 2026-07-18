<?php
// ==========================================
// EMAIL FUNCTIONS
// ==========================================

require_once __DIR__ . '/mail_config.php';

// ==========================================
// SEND WELCOME EMAIL TO NEW APPLICANT
// ==========================================
function sendWelcomeEmail($to_email, $to_name, $applicant_id, $applicant_password = 'osmi123') {
    $subject = "OSMI: Application Received Successfully";
    
    $html_body = "
    <html>
    <head>
        <style>
            body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
            .container { max-width: 600px; margin: 0 auto; padding: 20px; }
            .header { background: #0a2b5e; color: #fff; padding: 20px; text-align: center; border-radius: 8px 8px 0 0; }
            .content { padding: 20px; background: #f9fafb; }
            .id-box { background: #fff; border: 2px dashed #0a2b5e; padding: 15px; text-align: center; margin: 20px 0; border-radius: 8px; }
            .id-box h2 { color: #0a2b5e; margin: 0; }
            .footer { background: #f1f5f9; padding: 15px; text-align: center; font-size: 0.8rem; color: #6b7280; border-radius: 0 0 8px 8px; }
            .btn { display: inline-block; background: #0a2b5e; color: #fff; padding: 10px 20px; text-decoration: none; border-radius: 6px; }
            .credentials { background: #fef3c7; border: 1px solid #f59e0b; padding: 15px; border-radius: 8px; margin: 15px 0; }
        </style>
    </head>
    <body>
        <div class='container'>
            <div class='header'>
                <h2>OSMI - Application Received</h2>
            </div>
            <div class='content'>
                <p>Dear <strong>$to_name</strong>,</p>
                <p>Thank you for applying to <strong>Oriental Service Manpower Inc. (OSMI)</strong>. We have received your application and it is now being reviewed.</p>
                
                <div class='id-box'>
                    <p><strong>Your Applicant ID:</strong></p>
                    <h2>$applicant_id</h2>
                    <p style='font-size: 0.8rem;'>Please save this ID for future reference.</p>
                </div>
                
                <div class='credentials'>
                    <p><strong>🔑 Login Credentials:</strong></p>
                    <p><strong>Username/Email:</strong> $to_email</p>
                    <p><strong>Password:</strong> <code style='background: #1f2937; color: #fff; padding: 2px 10px; border-radius: 4px;'>$applicant_password</code></p>
                    <p style='font-size: 0.8rem;'>You can log in to your portal to track your application status.</p>
                </div>
                
                <p><strong>📋 What happens next?</strong></p>
                <ul>
                    <li>Your application will be reviewed by our HR team.</li>
                    <li>You will receive updates on your application status via email.</li>
                    <li>You can also check your status anytime by logging in to your applicant portal.</li>
                </ul>
                
                <p>If you have any questions, please contact us at <strong>hr@osmi.com.ph</strong>.</p>
                <p>Thank you for choosing OSMI!</p>
                <p>Best regards,<br><strong>OSMI HR Team</strong></p>
            </div>
            <div class='footer'>
                <p>Oriental Service Manpower Inc. | DMW Licensed Agency</p>
                <p>&copy; " . date('Y') . " OSMI. All rights reserved.</p>
            </div>
        </div>
    </body>
    </html>
    ";
    
    return sendEmail($to_email, $to_name, $subject, $html_body);
}

// ==========================================
// SEND STATUS UPDATE EMAIL TO APPLICANT
// ==========================================
function sendStatusUpdateEmail($to_email, $to_name, $new_status, $notes = '') {
    $subject = "OSMI: Application Status Updated";
    
    $status_colors = [
        'Applied' => '#6b7280',
        'Initial Screening' => '#3b82f6',
        'Interview' => '#8b5cf6',
        'Skill Assessment' => '#f59e0b',
        'For Medical' => '#ef4444',
        'For Contract Signing' => '#3b82f6',
        'For OEC' => '#3b82f6',
        'For PDOS' => '#3b82f6',
        'For Visa' => '#3b82f6',
        'For Ticket' => '#3b82f6',
        'Ready for Deployment' => '#10b981',
        'Deployed' => '#065f46',
        'Failed' => '#dc2626',
        'Manpower Pooling' => '#4b5563'
    ];
    
    $color = $status_colors[$new_status] ?? '#6b7280';
    
    $html_body = "
    <html>
    <head>
        <style>
            body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
            .container { max-width: 600px; margin: 0 auto; padding: 20px; }
            .header { background: #0a2b5e; color: #fff; padding: 20px; text-align: center; border-radius: 8px 8px 0 0; }
            .content { padding: 20px; background: #f9fafb; }
            .status-box { background: #fff; padding: 20px; text-align: center; margin: 20px 0; border-radius: 8px; border-left: 5px solid $color; }
            .status-box .status { font-size: 1.5rem; font-weight: 700; color: $color; }
            .footer { background: #f1f5f9; padding: 15px; text-align: center; font-size: 0.8rem; color: #6b7280; border-radius: 0 0 8px 8px; }
            .notes { background: #f8fafc; padding: 10px 15px; border-radius: 6px; margin: 10px 0; border-left: 3px solid $color; }
        </style>
    </head>
    <body>
        <div class='container'>
            <div class='header'>
                <h2>OSMI - Status Update</h2>
            </div>
            <div class='content'>
                <p>Dear <strong>$to_name</strong>,</p>
                <p>Your application status has been updated.</p>
                
                <div class='status-box'>
                    <p style='margin: 0; color: #6b7280;'>New Status:</p>
                    <p class='status'>$new_status</p>
                </div>
                
                " . ($notes ? "
                <div class='notes'>
                    <p><strong>📝 Notes:</strong></p>
                    <p style='margin: 0;'>$notes</p>
                </div>
                " : "") . "
                
                <p>You can view your full application status by logging in to your applicant portal.</p>
                <p><a href='http://localhost/osmi_system/login.php' style='background: #0a2b5e; color: #fff; padding: 10px 20px; text-decoration: none; border-radius: 6px; display: inline-block;'>Login to Portal</a></p>
                
                <p>If you have any questions, please contact us at <strong>hr@osmi.com.ph</strong>.</p>
                <p>Best regards,<br><strong>OSMI HR Team</strong></p>
            </div>
            <div class='footer'>
                <p>Oriental Service Manpower Inc. | DMW Licensed Agency</p>
                <p>&copy; " . date('Y') . " OSMI. All rights reserved.</p>
            </div>
        </div>
    </body>
    </html>
    ";
    
    return sendEmail($to_email, $to_name, $subject, $html_body);
}

// ==========================================
// SEND DOCUMENT EXPIRY REMINDER EMAIL
// ==========================================
function sendDocumentExpiryEmail($to_email, $to_name, $doc_type, $expiry_date) {
    $subject = "OSMI: Document Expiring Soon - $doc_type";
    
    $days_left = ceil((strtotime($expiry_date) - time()) / 86400);
    
    $html_body = "
    <html>
    <head>
        <style>
            body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
            .container { max-width: 600px; margin: 0 auto; padding: 20px; }
            .header { background: #c9222c; color: #fff; padding: 20px; text-align: center; border-radius: 8px 8px 0 0; }
            .content { padding: 20px; background: #f9fafb; }
            .warning-box { background: #fef2f2; border: 1px solid #c9222c; padding: 15px; text-align: center; margin: 20px 0; border-radius: 8px; }
            .footer { background: #f1f5f9; padding: 15px; text-align: center; font-size: 0.8rem; color: #6b7280; border-radius: 0 0 8px 8px; }
            .btn { display: inline-block; background: #0a2b5e; color: #fff; padding: 10px 20px; text-decoration: none; border-radius: 6px; }
        </style>
    </head>
    <body>
        <div class='container'>
            <div class='header'>
                <h2>⚠️ Document Expiring Soon</h2>
            </div>
            <div class='content'>
                <p>Dear <strong>$to_name</strong>,</p>
                <p>Your <strong>$doc_type</strong> is expiring in <strong>$days_left days</strong>.</p>
                
                <div class='warning-box'>
                    <p><strong>📄 Document:</strong> $doc_type</p>
                    <p><strong>📅 Expiry Date:</strong> $expiry_date</p>
                    <p><strong>⏰ Days Remaining:</strong> $days_left days</p>
                </div>
                
                <p>Please renew your document as soon as possible to avoid delays in your application process.</p>
                <p>You can upload the renewed document in your applicant portal.</p>
                
                <p style='margin-top: 20px;'>
                    <a href='http://localhost/osmi_system/login.php' class='btn'>Login to Upload</a>
                </p>
                
                <p>If you have already renewed it, please upload the new copy.</p>
                <p>Best regards,<br><strong>OSMI HR Team</strong></p>
            </div>
            <div class='footer'>
                <p>Oriental Service Manpower Inc. | DMW Licensed Agency</p>
                <p>&copy; " . date('Y') . " OSMI. All rights reserved.</p>
            </div>
        </div>
    </body>
    </html>
    ";
    
    return sendEmail($to_email, $to_name, $subject, $html_body);
}

// ==========================================
// SEND PASSWORD RESET EMAIL
// ==========================================
function sendPasswordResetEmail($to_email, $to_name, $reset_link) {
    $subject = "OSMI: Password Reset Request";
    
    $html_body = "
    <html>
    <head>
        <style>
            body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
            .container { max-width: 600px; margin: 0 auto; padding: 20px; }
            .header { background: #0a2b5e; color: #fff; padding: 20px; text-align: center; border-radius: 8px 8px 0 0; }
            .content { padding: 20px; background: #f9fafb; }
            .reset-box { background: #fff; padding: 20px; text-align: center; margin: 20px 0; border-radius: 8px; border: 2px dashed #0a2b5e; }
            .footer { background: #f1f5f9; padding: 15px; text-align: center; font-size: 0.8rem; color: #6b7280; border-radius: 0 0 8px 8px; }
            .btn { display: inline-block; background: #0a2b5e; color: #fff; padding: 12px 30px; text-decoration: none; border-radius: 6px; }
        </style>
    </head>
    <body>
        <div class='container'>
            <div class='header'>
                <h2>OSMI - Password Reset</h2>
            </div>
            <div class='content'>
                <p>Dear <strong>$to_name</strong>,</p>
                <p>We received a request to reset your password for your OSMI account.</p>
                
                <div class='reset-box'>
                    <p><strong>Click the button below to reset your password:</strong></p>
                    <p><a href='$reset_link' class='btn'>Reset Password</a></p>
                    <p style='font-size: 0.8rem; color: #6b7280;'>This link will expire in 1 hour.</p>
                </div>
                
                <p>If you did not request a password reset, please ignore this email.</p>
                <p>Best regards,<br><strong>OSMI HR Team</strong></p>
            </div>
            <div class='footer'>
                <p>Oriental Service Manpower Inc. | DMW Licensed Agency</p>
                <p>&copy; " . date('Y') . " OSMI. All rights reserved.</p>
            </div>
        </div>
    </body>
    </html>
    ";
    
    return sendEmail($to_email, $to_name, $subject, $html_body);
}

// ==========================================
// SEND DOCUMENT VERIFICATION EMAIL
// ==========================================
function sendDocumentVerificationEmail($to_email, $to_name, $doc_type) {
    $subject = "OSMI: Document Verified - $doc_type";
    
    $html_body = "
    <html>
    <head>
        <style>
            body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
            .container { max-width: 600px; margin: 0 auto; padding: 20px; }
            .header { background: #065f46; color: #fff; padding: 20px; text-align: center; border-radius: 8px 8px 0 0; }
            .content { padding: 20px; background: #f9fafb; }
            .success-box { background: #d1fae5; padding: 15px; border-radius: 8px; text-align: center; margin: 20px 0; }
            .footer { background: #f1f5f9; padding: 15px; text-align: center; font-size: 0.8rem; color: #6b7280; border-radius: 0 0 8px 8px; }
        </style>
    </head>
    <body>
        <div class='container'>
            <div class='header'>
                <h2>✅ Document Verified</h2>
            </div>
            <div class='content'>
                <p>Dear <strong>$to_name</strong>,</p>
                <p>Your document has been verified by our HR team.</p>
                
                <div class='success-box'>
                    <p><strong>📄 Document:</strong> $doc_type</p>
                    <p><strong>✅ Status:</strong> Verified</p>
                </div>
                
                <p>Your application is progressing. You can check your document status anytime by logging in to your applicant portal.</p>
                
                <p>Best regards,<br><strong>OSMI HR Team</strong></p>
            </div>
            <div class='footer'>
                <p>Oriental Service Manpower Inc. | DMW Licensed Agency</p>
                <p>&copy; " . date('Y') . " OSMI. All rights reserved.</p>
            </div>
        </div>
    </body>
    </html>
    ";
    
    return sendEmail($to_email, $to_name, $subject, $html_body);
}

// ==========================================
// SEND DOCUMENT REJECTION EMAIL
// ==========================================
function sendDocumentRejectionEmail($to_email, $to_name, $doc_type, $reason) {
    $subject = "OSMI: Document Rejected - $doc_type";
    
    $html_body = "
    <html>
    <head>
        <style>
            body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
            .container { max-width: 600px; margin: 0 auto; padding: 20px; }
            .header { background: #c9222c; color: #fff; padding: 20px; text-align: center; border-radius: 8px 8px 0 0; }
            .content { padding: 20px; background: #f9fafb; }
            .reject-box { background: #fef2f2; padding: 15px; border-radius: 8px; text-align: center; margin: 20px 0; border: 1px solid #c9222c; }
            .footer { background: #f1f5f9; padding: 15px; text-align: center; font-size: 0.8rem; color: #6b7280; border-radius: 0 0 8px 8px; }
        </style>
    </head>
    <body>
        <div class='container'>
            <div class='header'>
                <h2>❌ Document Rejected</h2>
            </div>
            <div class='content'>
                <p>Dear <strong>$to_name</strong>,</p>
                <p>Your document has been rejected by our HR team.</p>
                
                <div class='reject-box'>
                    <p><strong>📄 Document:</strong> $doc_type</p>
                    <p><strong>❌ Status:</strong> Rejected</p>
                    <p><strong>📝 Reason:</strong> $reason</p>
                </div>
                
                <p>Please upload a corrected version of this document in your applicant portal.</p>
                
                <p>If you have any questions, please contact us at <strong>hr@osmi.com.ph</strong>.</p>
                <p>Best regards,<br><strong>OSMI HR Team</strong></p>
            </div>
            <div class='footer'>
                <p>Oriental Service Manpower Inc. | DMW Licensed Agency</p>
                <p>&copy; " . date('Y') . " OSMI. All rights reserved.</p>
            </div>
        </div>
    </body>
    </html>
    ";
    
    return sendEmail($to_email, $to_name, $subject, $html_body);
}

// ==========================================
// SEND DEPLOYMENT CONFIRMATION EMAIL
// ==========================================
function sendDeploymentConfirmationEmail($to_email, $to_name, $country, $position, $employer, $deployment_date) {
    $subject = "OSMI: Congratulations! You Have Been Deployed";
    
    $html_body = "
    <html>
    <head>
        <style>
            body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
            .container { max-width: 600px; margin: 0 auto; padding: 20px; }
            .header { background: #065f46; color: #fff; padding: 20px; text-align: center; border-radius: 8px 8px 0 0; }
            .content { padding: 20px; background: #f9fafb; }
            .info-box { background: #fff; padding: 15px; border-radius: 8px; margin: 15px 0; border-left: 4px solid #065f46; }
            .footer { background: #f1f5f9; padding: 15px; text-align: center; font-size: 0.8rem; color: #6b7280; border-radius: 0 0 8px 8px; }
            .btn { display: inline-block; background: #0a2b5e; color: #fff; padding: 10px 20px; text-decoration: none; border-radius: 6px; }
        </style>
    </head>
    <body>
        <div class='container'>
            <div class='header'>
                <h2>🎉 Congratulations!</h2>
                <p>You have been deployed!</p>
            </div>
            <div class='content'>
                <p>Dear <strong>$to_name</strong>,</p>
                <p>We are pleased to inform you that you have been deployed!</p>
                
                <div class='info-box'>
                    <p><strong>📍 Country:</strong> $country</p>
                    <p><strong>💼 Position:</strong> $position</p>
                    <p><strong>🏢 Employer:</strong> $employer</p>
                    <p><strong>📅 Deployment Date:</strong> $deployment_date</p>
                </div>
                
                <p>Your deployment details have been recorded in the system. You can view your deployment status anytime by logging in to your applicant portal.</p>
                
                <p style='margin-top: 20px;'>
                    <a href='http://localhost/osmi_system/login.php' class='btn'>Login to Portal</a>
                </p>
                
                <p>Best regards,<br><strong>OSMI HR Team</strong></p>
            </div>
            <div class='footer'>
                <p>Oriental Service Manpower Inc. | DMW Licensed Agency</p>
                <p>&copy; " . date('Y') . " OSMI. All rights reserved.</p>
            </div>
        </div>
    </body>
    </html>
    ";
    
    return sendEmail($to_email, $to_name, $subject, $html_body);
}

?>