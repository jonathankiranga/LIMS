<?php
$PageSecurity = 0;
include('includes/session.inc');

$documentType = isset($_GET['documenttype']) ? (int)$_GET['documenttype'] : 0;
$entryNo = isset($_GET['entryno']) ? (int)$_GET['entryno'] : 0;
$allowedPage = ($documentType === 54) ? 'SalesQuotation.php' : '';
$pageSecurity = ($allowedPage !== '' && isset($_SESSION['PageSecurityArray'][$allowedPage])) ? $_SESSION['PageSecurityArray'][$allowedPage] : null;
if ($pageSecurity === null || !isset($_SESSION['AllowedPageSecurityTokens']) || !in_array($pageSecurity, $_SESSION['AllowedPageSecurityTokens'])) {
    http_response_code(403);
    die('You do not have permission to access this transaction Chatter.');
}
if ($entryNo <= 0 || $documentType !== 54) {
    http_response_code(400);
    die('Invalid Chatter transaction reference.');
}

$stmt = $db->prepare('SELECT documentno, customername, docdate FROM salesheader WHERE entryno = ? AND documenttype = 54 LIMIT 1');
$stmt->bind_param('i', $entryNo);
$stmt->execute();
$stmt->bind_result($documentNo, $customerName, $docDate);
$found = $stmt->fetch();
$stmt->close();
if (!$found) {
    http_response_code(404);
    die('The requested quotation was not found.');
}

$Title = _('SALES QUOTATION CHATTER') . ' - ' . $documentNo;
include('includes/header.inc');
include('includes/ERPChatterComponent.inc');
?>
<div class="container-fluid" style="max-width:1100px;margin:20px auto;">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
        <div>
            <h2><?php echo _('Sales Quotation'); ?> <?php echo htmlspecialchars($documentNo, ENT_QUOTES, 'UTF-8'); ?></h2>
            <div><?php echo htmlspecialchars($customerName, ENT_QUOTES, 'UTF-8'); ?> · <?php echo htmlspecialchars((string)$docDate, ENT_QUOTES, 'UTF-8'); ?></div>
        </div>
        <a class="btn btn-default" href="SalesQuotation.php?new=1"><?php echo _('Back to Sales Quotations'); ?></a>
    </div>
    <?php ERPChatterRender(54, $entryNo, $documentNo); ?>
</div>
<?php include('includes/footer.inc'); ?>
