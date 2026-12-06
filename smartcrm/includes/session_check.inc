<?php
// SmartCRM session identity check. The existing Logout.php handles cleanup and redirection.
if (!isset($_SESSION['UserID']) || !is_string($_SESSION['UserID']) || trim($_SESSION['UserID']) === '') {
    header('Location: ' . (isset($PathPrefix) ? $PathPrefix : './') . 'Logout.php');
    exit;
}
?>
