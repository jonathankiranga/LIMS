<?php
/*
 * Standalone employee leave portal bootstrap.
 * Uses a separate PHP session from the payroll administration application.
 */
$PathPrefix = '';
require_once 'config.php';

$requestedCompany = isset($_REQUEST['company']) ? trim($_REQUEST['company']) : '';
$allowedCompany = '';
if(isset($CompanyList) && is_array($CompanyList)) {
    foreach($CompanyList as $companyEntry) {
        if($companyEntry['database'] === $requestedCompany && is_dir('companies/' . $companyEntry['database'])) {
            $allowedCompany = $companyEntry['database'];
            break;
        }
    }
}
if($allowedCompany === '' && isset($DefaultDatabase) && is_dir('companies/' . $DefaultDatabase)) {
    $allowedCompany = $DefaultDatabase;
}
if($allowedCompany === '') {
    http_response_code(503);
    exit('The employee portal company database is not configured.');
}

ini_set('session.use_strict_mode', '1');
ini_set('session.cookie_httponly', '1');
if(!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') {
    ini_set('session.cookie_secure', '1');
}
session_name('EmployeeLeavePortal');
session_start();
/* Employee leave portal sessions expire after five minutes without activity. */
if(isset($_SESSION['portal_pfno']) && isset($_SESSION['portal_last_activity']) &&
   (time() - (int)$_SESSION['portal_last_activity']) > 300) {
    unset($_SESSION['portal_pfno'], $_SESSION['portal_last_activity']);
    $_SESSION['portal_session_expired'] = 1;
}
if(!isset($_SESSION['portal_database']) || $_SESSION['portal_database'] !== $allowedCompany) {
    $_SESSION = array();
    session_regenerate_id(true);
    $_SESSION['portal_database'] = $allowedCompany;
}
$_SESSION['DatabaseName'] = $allowedCompany;
$_SESSION['CompanyName'] = $allowedCompany;

require_once 'includes/PHPobjects.inc';
require_once 'includes/ConnectDB_mysqli.inc';
require_once 'includes/DateFunctions.inc';

$portalCompany = $allowedCompany;
$portalCompanySql = DB_escape_string($portalCompany);
$portalCompanyName = $portalCompany;
$companyResult = DB_query("SELECT coyname FROM companies WHERE coycode = 1 LIMIT 1", $db, '', '', false, false);
if($companyResult && ($companyRow = DB_fetch_array($companyResult))) {
    $portalCompanyName = $companyRow['coyname'];
}

function portal_h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
function portal_url($query = '') {
    global $portalCompany;
    $https = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off');
    $scheme = $https ? 'https://' : 'http://';
    $host = isset($_SERVER['HTTP_HOST']) ? preg_replace('/[^A-Za-z0-9.\\-:\\[\\]]/', '', $_SERVER['HTTP_HOST']) : '';
    $scriptDir = str_replace('\\', '/', dirname(isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '/employeeportal.php'));
    $scriptDir = rtrim($scriptDir, '/');
    return $scheme . $host . $scriptDir . '/employeeportal.php?company=' . rawurlencode($portalCompany) . ($query !== '' ? '&' . ltrim($query, '&') : '');
}
function portal_csrf_valid() {
    return isset($_POST['portal_csrf'], $_SESSION['portal_csrf']) && is_string($_POST['portal_csrf']) && is_string($_SESSION['portal_csrf']) && hash_equals($_SESSION['portal_csrf'], $_POST['portal_csrf']);
}
if(empty($_SESSION['portal_csrf'])) {
    $_SESSION['portal_csrf'] = bin2hex(random_bytes(32));
}
