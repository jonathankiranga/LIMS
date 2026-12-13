<?php
/*
 * Persistent passwordless employee leave-link validation.
 *
 * The URL is a bearer credential. Its random token is stored only as a SHA-256
 * hash in the selected company's payroll database. No employee identity or
 * link validity is stored in a PHP session.
 */
$PathPrefix = '';
include('config.php');

header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$LeaveLinkCandidate = false;
$LeaveLinkAccess = false;
$LeaveLinkPfno = '';
$LeaveLinkCompany = '';
$LeaveLinkToken = '';
$LeaveLinkUrlSuffix = '';

function leave_link_reject($message, $statusCode) {
    http_response_code($statusCode);
    if (defined('LEAVE_LINK_AJAX_REQUEST') && LEAVE_LINK_AJAX_REQUEST) {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(array('success' => false, 'message' => $message));
        exit;
    }
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Employee Leave Application</title></head><body style="font-family:Arial,sans-serif;background:#f4f6f8;padding:30px"><main style="max-width:620px;margin:40px auto;background:#fff;padding:28px;border:1px solid #ddd;border-radius:8px"><h2>Employee Leave Application</h2><p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p><p>Please contact HR if you need a replacement link.</p></main></body></html>';
    exit;
}

$leaveLinkPfnoRequest = isset($_GET['emp']) ? trim((string)$_GET['emp']) : '';
$leaveLinkTokenRequest = isset($_GET['token']) ? trim((string)$_GET['token']) : '';
$leaveLinkCompanyRequest = isset($_GET['company']) ? trim((string)$_GET['company']) : '';

if ($leaveLinkPfnoRequest !== '' || $leaveLinkTokenRequest !== '' || $leaveLinkCompanyRequest !== '') {
    if ($leaveLinkPfnoRequest === '' || $leaveLinkTokenRequest === '' || $leaveLinkCompanyRequest === '') {
        leave_link_reject('This leave application link is incomplete.', 403);
    }

    if (!preg_match('/^[A-Za-z0-9._-]{1,20}$/', $leaveLinkPfnoRequest) ||
        !preg_match('/^[a-f0-9]{64}$/i', $leaveLinkTokenRequest)) {
        leave_link_reject('This employee leave link is invalid or has been altered.', 403);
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

    /* Select the tenant before the legacy database bootstrap; bypass login only for this request. */
    $DatabaseName = $leaveLinkCompanyRequest;
    $AllowAnyone = true;
    /* Isolate the legacy bootstrap from any normal payroll login cookie. */
    $SessionName = 'EmployeeLeaveLink';
    $LeaveLinkCandidate = true;
    $LeaveLinkPfno = $leaveLinkPfnoRequest;
    $LeaveLinkCompany = $leaveLinkCompanyRequest;
    $LeaveLinkToken = strtolower($leaveLinkTokenRequest);
    $LeaveLinkUrlSuffix = '?company=' . rawurlencode($LeaveLinkCompany) .
        '&emp=' . rawurlencode($LeaveLinkPfno) . '&token=' . rawurlencode($LeaveLinkToken);
}

/* Call after includes/session.inc has selected the company database and established $db. */
function leave_link_validate($db) {
    global $LeaveLinkCandidate, $LeaveLinkAccess, $LeaveLinkPfno, $LeaveLinkToken;

    if (!$LeaveLinkCandidate || !isset($db)) {
        return false;
    }

    $safePfno = DB_escape_string($LeaveLinkPfno);
    $tokenHash = hash('sha256', $LeaveLinkToken);
    $linkResult = DB_query(
        "SELECT token_hash
         FROM prlemployeeleavelinks
         WHERE pf_no = '$safePfno' AND revoked_at IS NULL
         LIMIT 1",
        $db,
        '',
        '',
        false,
        false
    );

    if (!$linkResult) {
        leave_link_reject('The employee leave-link service has not been installed for this payroll company. Please contact HR.', 503);
    }

    $linkRow = DB_fetch_array($linkResult);
    if (!$linkRow || !isset($linkRow['token_hash']) ||
        !hash_equals(strtolower(trim((string)$linkRow['token_hash'])), $tokenHash)) {
        leave_link_reject('This leave application link is invalid or has been revoked. Please contact HR for a replacement link.', 403);
    }

    $employeeResult = DB_query(
        "SELECT pf_no
         FROM prlemployeemaster
         WHERE pf_no = '$safePfno'
           AND COALESCE(Inactive, 0) = 0
           AND (dateterminated IS NULL OR dateterminated = '0000-00-00' OR dateterminated >= CURDATE())
         LIMIT 1",
        $db,
        '',
        '',
        false,
        false
    );
    if (!$employeeResult || DB_num_rows($employeeResult) !== 1) {
        leave_link_reject('This leave link is no longer available because the employee record is inactive or terminated. Please contact HR.', 403);
    }

    $LeaveLinkAccess = true;
    return true;
}
