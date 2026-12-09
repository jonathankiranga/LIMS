<?php
// API fallback guard. The main SmartCRM session include enforces this first,
// but keep this check safe for endpoints that include this file independently.
if (!isset($_SESSION['UserID']) || !is_string($_SESSION['UserID']) || trim($_SESSION['UserID']) === '') {
    $scriptName = isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\\\', '/', $_SERVER['SCRIPT_NAME']) : '';
    $basePath = rtrim(str_replace('\\\\', '/', dirname($scriptName)), '/');
    if ($basePath === '.' || $basePath === '/') {
        $basePath = '';
    }

    $hadSessionCookie = isset($_COOKIE['ErpWithCRM']) && $_COOKIE['ErpWithCRM'] !== '';
    $message = $hadSessionCookie
        ? 'Your session has expired. Please sign in again to continue.'
        : 'Please sign in to continue.';

    $returnTo = $basePath . '/dashboard.php';
    if (!empty($_SERVER['HTTP_REFERER'])) {
        $parts = parse_url($_SERVER['HTTP_REFERER']);
        $host = isset($parts['host']) ? strtolower($parts['host']) : '';
        $requestHost = isset($_SERVER['HTTP_HOST']) ? strtolower(preg_replace('/:\\d+$/', '', $_SERVER['HTTP_HOST'])) : '';
        $refererPath = isset($parts['path']) ? $parts['path'] : '';
        if ($host !== '' && $host === $requestHost && strpos($refererPath, $basePath . '/') === 0) {
            $returnTo = $refererPath . (isset($parts['query']) ? '?' . $parts['query'] : '');
        }
    }

    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    echo json_encode(array(
        'error' => $message,
        'code' => $hadSessionCookie ? 'SESSION_EXPIRED' : 'AUTH_REQUIRED',
        'message' => $message,
        'login_url' => $basePath . '/index.php?session_expired=' . ($hadSessionCookie ? '1' : '0')
            . '&return_to=' . rawurlencode($returnTo)
    ));
    exit;
}
?>
