<?php
// ==========================================
// PDF FUNCTIONS FOR REPORTS (DOMPDF)
// ==========================================

require_once $_SERVER['DOCUMENT_ROOT'] . '/osmi_system/vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

// ==========================================
// CHECK IF FUNCTION EXISTS BEFORE DECLARING
// ==========================================
if (!function_exists('formatStatusBadge')) {
    function formatStatusBadge($status) {
        $map = [
            'Applied' => 'applied',
            'Initial Screening' => 'screening',
            'Interview' => 'interview',
            'Skill Assessment' => 'screening',
            'For Medical' => 'screening',
            'For Contract Signing' => 'screening',
            'For OEC' => 'screening',
            'For PDOS' => 'screening',
            'For Visa' => 'screening',
            'For Ticket' => 'screening',
            'Ready for Deployment' => 'ready',
            'Deployed' => 'deployed',
            'Failed' => 'failed',
            'Manpower Pooling' => 'pooling',
            'Selected' => 'ready',
            'Unselected' => 'failed',
            'Unfit' => 'failed',
            'Backout' => 'failed'
        ];
        $class = $map[$status] ?? 'secondary';
        return '<span class="status-badge ' . $class . '">' . htmlspecialchars($status) . '</span>';
    }
}

// ==========================================
// GENERATE DMW COMPLIANCE REPORT PDF
// ==========================================
function generateDMWReport($title, $headers, $data, $subtitle = '') {
    // Clear any previous output
    if (ob_get_level()) {
        ob_end_clean();
    }
    
    $options = new Options();
    $options->set('defaultFont', 'Arial');
    $options->set('isHtml5ParserEnabled', true);
    $options->set('isRemoteEnabled', true);
    $options->set('chroot', $_SERVER['DOCUMENT_ROOT']);
    
    $dompdf = new Dompdf($options);
    
    // Build HTML content
    $html = buildReportHTML($title, $headers, $data, $subtitle);
    
    $dompdf->loadHtml($html);
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();
    
    // Output PDF
    $filename = str_replace(' ', '_', $title) . '_' . date('Y-m-d') . '.pdf';
    $dompdf->stream($filename, array("Attachment" => 1));
    exit();
}

// ==========================================
// BUILD REPORT HTML
// ==========================================
function buildReportHTML($title, $headers, $data, $subtitle = '') {
    $html = '
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <style>
            @page {
                margin: 20px 25px;
            }
            body {
                font-family: Arial, sans-serif;
                font-size: 10pt;
                color: #333;
                line-height: 1.4;
            }
            .header {
                text-align: center;
                border-bottom: 3px solid #0a2b5e;
                padding-bottom: 15px;
                margin-bottom: 20px;
            }
            .header h1 {
                font-size: 18pt;
                color: #0a2b5e;
                margin: 5px 0;
                font-weight: 700;
            }
            .header .company {
                font-size: 9pt;
                color: #4b5563;
                margin: 2px 0;
            }
            .header .subtitle {
                font-size: 10pt;
                color: #6b7280;
                margin: 0;
            }
            .header .dmw-badge {
                display: inline-block;
                background: #c9222c;
                color: #fff;
                padding: 2px 12px;
                border-radius: 4px;
                font-size: 7pt;
                font-weight: 600;
                margin-top: 4px;
            }
            .report-info {
                font-size: 9pt;
                color: #6b7280;
                margin-bottom: 15px;
                text-align: right;
            }
            .report-info span {
                display: inline-block;
                margin-left: 15px;
            }
            table {
                width: 100%;
                border-collapse: collapse;
                margin-top: 10px;
            }
            table thead th {
                background: #0a2b5e;
                color: #fff;
                padding: 6px 8px;
                text-align: left;
                font-size: 8pt;
                text-transform: uppercase;
                letter-spacing: 0.5px;
                border: 1px solid #0a2b5e;
            }
            table tbody td {
                padding: 5px 8px;
                border: 1px solid #e5e7eb;
                font-size: 8.5pt;
            }
            table tbody tr:nth-child(even) {
                background: #f9fafb;
            }
            .badge {
                display: inline-block;
                padding: 1px 8px;
                border-radius: 12px;
                font-size: 7pt;
                font-weight: 600;
            }
            .badge-success { background: #d1fae5; color: #065f46; }
            .badge-danger { background: #fee2e2; color: #991b1b; }
            .badge-warning { background: #fef3c7; color: #92400e; }
            .badge-info { background: #dbeafe; color: #1e40af; }
            .badge-secondary { background: #f3f4f6; color: #4b5563; }
            .footer {
                position: fixed;
                bottom: 0;
                left: 0;
                right: 0;
                text-align: center;
                font-size: 7pt;
                color: #9ca3af;
                border-top: 1px solid #e5e7eb;
                padding-top: 8px;
                margin-top: 15px;
            }
            .footer .page-number:after {
                content: "Page " counter(page);
            }
            .text-center { text-align: center; }
            .status-badge { 
                display: inline-block; 
                padding: 2px 10px; 
                border-radius: 4px; 
                font-size: 7pt; 
                font-weight: 600; 
            }
            .status-badge.applied { background: #dbeafe; color: #1e40af; }
            .status-badge.screening { background: #e0e7ff; color: #4338ca; }
            .status-badge.interview { background: #f3e8ff; color: #6b21a5; }
            .status-badge.ready { background: #d1fae5; color: #065f46; }
            .status-badge.deployed { background: #065f46; color: #fff; }
            .status-badge.failed { background: #fee2e2; color: #991b1b; }
            .status-badge.pooling { background: #f3f4f6; color: #4b5563; }
            .status-badge.default { background: #e5e7eb; color: #374151; }
        </style>
    </head>
    <body>
        <div class="header">
            <h1>' . htmlspecialchars($title) . '</h1>
            <div class="company">Oriental Service Manpower Inc.</div>
            <div class="subtitle">Applicant & Deployment Document Monitoring System</div>
            <div class="dmw-badge">DMW Licensed Agency</div>
        </div>
        
        <div class="report-info">
            <span><strong>Date Generated:</strong> ' . date('F d, Y h:i A') . '</span>
            <span><strong>Generated By:</strong> ' . htmlspecialchars($_SESSION['full_name'] ?? 'System') . '</span>
            ' . ($subtitle ? '<br><span><strong>Report:</strong> ' . htmlspecialchars($subtitle) . '</span>' : '') . '
            <span><strong>Total Records:</strong> ' . count($data) . '</span>
        </div>
        
        <table>
            <thead>
                <tr>';
    
    foreach ($headers as $header) {
        $html .= '<th>' . htmlspecialchars($header) . '</th>';
    }
    
    $html .= '</tr></thead><tbody>';
    
    if (count($data) > 0) {
        foreach ($data as $row) {
            $html .= '<tr>';
            foreach ($row as $cell) {
                $html .= '<td>' . $cell . '</td>';
            }
            $html .= '</tr>';
        }
    } else {
        $html .= '<tr><td colspan="' . count($headers) . '" class="text-center" style="padding: 20px; color: #9ca3af;">No records found.</td></tr>';
    }
    
    $html .= '
            </tbody>
        </table>
        
        <div class="footer">
            <span>Oriental Service Manpower Inc. | DMW Licensed Agency</span>
            <span style="float: right;">Page <span class="page-number"></span></span>
        </div>
    </body>
    </html>
    ';
    
    return $html;
}

// ==========================================
// FORMAT STATUS FOR PDF (already declared above)
// ==========================================
// formatStatusBadge() is already declared with if !function_exists check
?>