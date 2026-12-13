<?php
/*
 * Public employee leave-link bootstrap.
 * A signed invitation establishes a restricted SmartPayrollsystem session;
 * it does not create or authenticate a normal payroll user account.
 */
$PathPrefix = '';
include('config.php');

header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.use_trans_sid', '0');
ini_set('session.cookie_httponly', '1');
if (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') {
    ini_set('session.cookie_secure', '1');
}

$LeaveLinkAccess = false;
$LeaveLinkBootstrapNew = false;
$LeaveLinkSessionExpired = false;
$LeaveLinkPfno = '';
$LeaveLinkCompany = '';

function leave_link_reject($message, $statusCode) {
    http_response_code($statusCode);
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Employee Leave Application</title></head><body style="font-family:Arial,sans-serif;background:#f4f6f8;padding:30px"><main style="max-width:620px;margin:40px auto;background:#fff;padding:28px;border:1px solid #ddd;border-radius:8px"><h2>Employee Leave Application</h2><p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p><p>Please contact HR and ask for a new leave application link.</p></main></body></html>';
    exit;
}

$leaveLinkPfnoRequest = isset($_GET['emp']) ? trim((string)$_GET['emp']) : '';
$leaveLinkTokenRequest = isset($_GET['token']) ? trim((string)$_GET['token']) : '';
$leaveLinkCompanyRequest = isset($_GET['company']) ? trim((string)$_GET['company']) : '';

if ($leaveLinkPfnoRequest !== '' || $leaveLinkTokenRequest !== '') {
    if ($leaveLinkPfnoRequest === '' || $leaveLinkTokenRequest === '' || $leaveLinkCompanyRequest === '') {
        leave_link_reject('This leave application link is incomplete.', 403);
    }

    $companyAllowed = false;
    if (isset($CompanyList) && is_array($CompanyList)) {
        foreach ($CompanyList as $companyEntry) {
            if (isset($companyEntry['database']) &&
                $companyEntry['database'] === $leaveLinkCompanyRequest &&
                is_dir('companies/' . $companyEntry['database'])) {
                $companyAllowed = true;
                break;
            }
        }
    }
    if (!$companyAllowed) {
        leave_link_reject('This leave application link does not identify a valid payroll company.', 403);
    }

    if (!defined('PAYROLL_MAILER_CONFIG')) {
        define('PAYROLL_MAILER_CONFIG', true);
    }
    $leaveLinkConfigFile = 'Mailer/EmailConfig.php';
    $leaveLinkConfig = is_file($leaveLinkConfigFile) && is_readable($leaveLinkConfigFile)
        ? require $leaveLinkConfigFile : array();
    $leaveLinkSecret = isset($leaveLinkConfig['leave_link_secret'])
        ? trim((string)$leaveLinkConfig['leave_link_secret']) : '';
    if (strlen($leaveLinkSecret) < 32) {
        leave_link_reject('The employee leave-link service is not configured. Please contact HR.', 503);
    }

    /* Bind the signature to both the payroll company and employee number. */
    $expectedLeaveToken = hash_hmac(
        'sha256',
        $leaveLinkCompanyRequest . '|' . $leaveLinkPfnoRequest,
        $leaveLinkSecret
    );
    if (!preg_match('/^[A-Za-z0-9._-]{1,20}$/', $leaveLinkPfnoRequest) ||
        !preg_match('/^[a-f0-9]{64}$/i', $leaveLinkTokenRequest) ||
        !hash_equals($expectedLeaveToken, strtolower($leaveLinkTokenRequest))) {
        leave_link_reject('This employee leave link is invalid or has been altered.', 403);
    }

    $DatabaseName = $leaveLinkCompanyRequest;
    $AllowAnyone = true;
    $LeaveLinkBootstrapNew = true;
    $LeaveLinkPfno = $leaveLinkPfnoRequest;
    $LeaveLinkCompany = $leaveLinkCompanyRequest;
} else {
    /* Resume only the restricted employee-link session, never a payroll login. */
    if (isset($SessionSavePath)) {
        session_save_path($SessionSavePath);
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_httponly', '1');
    if (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') {
        ini_set('session.cookie_secure', '1');
    }
    session_name('Smartpayrollsystem');
    session_start();

    if (!empty($_SESSION['LeaveLinkSessionExpired'])) {
        $LeaveLinkSessionExpired = true;
        $LeaveLinkCompany = isset($_SESSION['DatabaseName']) ? (string)$_SESSION['DatabaseName'] : '';
        if ($LeaveLinkCompany !== '') {
            $DatabaseName = $LeaveLinkCompany;
            $AllowAnyone = true;
        }
    } elseif (!empty($_SESSION['LeaveLinkPFNo']) &&
        !empty($_SESSION['LeaveLinkCompany']) &&
        !empty($_SESSION['LeaveLinkLastActivity'])) {
        $LeaveLinkCompany = (string)$_SESSION['LeaveLinkCompany'];
        $LeaveLinkPfno = (string)$_SESSION['LeaveLinkPFNo'];
        $lastActivity = (int)$_SESSION['LeaveLinkLastActivity'];

        if ((time() - $lastActivity) > 300) {
            unset($_SESSION['LeaveLinkPFNo'], $_SESSION['LeaveLinkCompany'], $_SESSION['LeaveLinkLastActivity']);
            $_SESSION['LeaveLinkSessionExpired'] = 1;
            $LeaveLinkSessionExpired = true;
        } else {
            $companyAllowed = false;
            if (isset($CompanyList) && is_array($CompanyList)) {
                foreach ($CompanyList as $companyEntry) {
                    if (isset($companyEntry['database']) &&
                        $companyEntry['database'] === $LeaveLinkCompany &&
                        is_dir('companies/' . $companyEntry['database'])) {
                        $companyAllowed = true;
                        break;
                    }
                }
            }
            if ($companyAllowed) {
                $_SESSION['LeaveLinkLastActivity'] = time();
                $LeaveLinkAccess = true;
                $DatabaseName = $LeaveLinkCompany;
                $AllowAnyone = true;
            } else {
                unset($_SESSION['LeaveLinkPFNo'], $_SESSION['LeaveLinkCompany'], $_SESSION['LeaveLinkLastActivity']);
                $_SESSION['LeaveLinkSessionExpired'] = 1;
                $LeaveLinkSessionExpired = true;
            }
        }
    }

    if ($LeaveLinkSessionExpired) {
        $DatabaseName = $LeaveLinkCompany;
        $AllowAnyone = true;
    }

    session_write_close();
}
