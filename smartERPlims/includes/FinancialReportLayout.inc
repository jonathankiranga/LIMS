<?php
/*
 * Shared presentation layer for SmarterPLIMS financial reports.
 * This file changes report presentation only; it does not calculate balances.
 */
if (!function_exists('FinancialReportStyles')) {
    function FinancialReportStyles() {
        echo '<style>
        .centre{font-size:14px;font-weight:700;color:#1e344d;text-align:center;margin:16px auto 8px}.centre + .centre{font-size:12px;font-weight:400;color:#5d6b7c;margin:0 auto 18px}\n        .financial-report-page{max-width:1180px;margin:24px auto;padding:0 18px;color:#243247;font-family:Arial,sans-serif}
        .financial-report-heading{background:#fff;border:1px solid #dce3ec;border-top:4px solid #24476b;padding:22px 26px;margin:18px 0 20px;text-align:left}
        .financial-report-company{font-size:13px;font-weight:700;letter-spacing:.04em;color:#52657b;text-transform:uppercase;text-align:left}
        .financial-report-title{font-size:23px;font-weight:700;color:#1e344d;margin:10px 0 6px}
        .financial-report-period{font-size:13px;color:#5d6b7c}
        .financial-report-generated{font-size:11px;color:#8290a0;margin-top:10px}
        .financial-report-table{width:100%;border-collapse:collapse;background:#fff;border:1px solid #dce3ec;font-size:13px}
        .financial-report-table thead th{background:#edf2f7;color:#34465b;font-weight:700;text-transform:uppercase;font-size:11px;letter-spacing:.035em;padding:12px 14px;border-bottom:2px solid #cbd5e1;text-align:left}
        .financial-report-table td{padding:9px 14px;border-bottom:1px solid #e7ecf2;vertical-align:middle}
        .financial-report-table tbody tr:nth-child(even){background:#fafbfd}
        .financial-report-table .number{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}
        .financial-report-table .section-row td{background:#eef3f8;font-weight:700;color:#263c55;border-top:1px solid #cbd5e1}
        .financial-report-table .total-row td{font-weight:700;border-top:2px solid #8798aa;background:#f1f5f9}
        .financial-report-actions{display:flex;gap:10px;justify-content:flex-end;margin:14px 0}
        .financial-report-form{max-width:760px;margin:22px auto;padding:22px;background:#fff;border:1px solid #dce3ec;border-radius:4px}
        .financial-report-form table{width:100%;border-collapse:collapse}
        .financial-report-form td{padding:10px;border-bottom:1px solid #edf0f4}
        .financial-report-form input[type=submit],.financial-report-actions input{background:#24476b;color:#fff;border:0;padding:10px 18px;border-radius:3px;cursor:pointer}
        @media print{.financial-report-actions,.financial-report-form,.page_title_text{display:none!important}.financial-report-page{max-width:none;margin:0;padding:0}.financial-report-heading{border:0;border-bottom:2px solid #243b53;padding:10px 0}.financial-report-table{font-size:10pt}.financial-report-table thead{display:table-header-group}.financial-report-table tr{page-break-inside:avoid}}
        </style>';
    }

    function FinancialReportHeading($title, $startDate, $endDate, $subtitle = '') {
        $companyName = '';
        if (isset($_SESSION['CompanyRecord']['coyname'])) {
            $companyName = htmlspecialchars(htmlspecialcharsLocal_decode($_SESSION['CompanyRecord']['coyname']), ENT_QUOTES, 'UTF-8');
        }
        echo '<div class="financial-report-heading">';
        if ($companyName !== '') {
            echo '<div class="financial-report-company">' . $companyName . '</div>';
        }
        echo '<div class="financial-report-title">' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</div>';
        if ($subtitle !== '') {
            echo '<div class="financial-report-period">' . htmlspecialchars($subtitle, ENT_QUOTES, 'UTF-8') . '</div>';
        }
        echo '<div class="financial-report-period">' . _('Reporting period') . ': <strong>' .
            htmlspecialchars(ConvertSQLDate($startDate), ENT_QUOTES, 'UTF-8') . ' – ' .
            htmlspecialchars(ConvertSQLDate($endDate), ENT_QUOTES, 'UTF-8') . '</strong></div>';
        echo '<div class="financial-report-generated">' . _('Generated') . ': ' . date('d M Y H:i') . '</div>';
        echo '</div>';
    }
}
?>