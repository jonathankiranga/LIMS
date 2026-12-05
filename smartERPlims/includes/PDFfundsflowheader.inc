<?php
/* Standardized SmarterPLIMS financial PDF header. */
$PageNumber++;
if ($PageNumber > 1) {
    $pdf->newPage();
}
$company = isset($_SESSION['CompanyRecord']) && is_array($_SESSION['CompanyRecord']) ? $_SESSION['CompanyRecord'] : array();
$companyName = isset($company['coyname']) ? htmlspecialcharsLocal_decode($company['coyname']) : '';
$companyAddress = array();
foreach (array('regoffice1', 'regoffice2', 'regoffice3', 'regoffice4', 'regoffice5') as $key) {
    if (isset($company[$key]) && trim($company[$key]) !== '') {
        $companyAddress[] = trim($company[$key]);
    }
}
$leftEdge = $Left_Margin;
$rightEdge = $Page_Width - $Right_Margin;
$companyY = $Page_Height - $Top_Margin - 12;
// Company identity is printed as a text-only, left-aligned block.\n$textLeft = $leftEdge;
$pdf->addTextWrap($textLeft, $companyY, $rightEdge - $textLeft - 100, 14, $companyName, 'left');
$pdf->addTextWrap($rightEdge - 100, $companyY, 100, 8, _('Page') . ' ' . $PageNumber, 'right');
$metaY = $companyY - 14;
foreach ($companyAddress as $addressLine) {
    $pdf->addTextWrap($textLeft, $metaY, $rightEdge - $textLeft, 8, $addressLine, 'left');
    $metaY -= 10;
}
if (!empty($company['telephone'])) {
    $pdf->addTextWrap($textLeft, $metaY, $rightEdge - $textLeft, 8, _('Phone') . ': ' . $company['telephone'], 'left');
    $metaY -= 10;
}
if (!empty($company['email'])) {
    $pdf->addTextWrap($textLeft, $metaY, $rightEdge - $textLeft, 8, $company['email'], 'left');
    $metaY -= 10;
}
$vatNumber = isset($company['vat']) ? trim($company['vat']) : '';
if ($vatNumber !== '' && $vatNumber !== '.' && $vatNumber !== '-') {
    $pdf->addTextWrap($textLeft, $metaY, $rightEdge - $textLeft, 8, _('VAT') . ': ' . $vatNumber, 'left');
    $metaY -= 10;
}
$titleY = $metaY - 20;
$pdf->addTextWrap($leftEdge, $titleY, $rightEdge - $leftEdge, 15, $headerName, 'center');
$pdf->addTextWrap($leftEdge, $titleY - 17, $rightEdge - $leftEdge, 9, _('Reporting period') . ': ' . ConvertSQLDate($finacialdates[0]) . ' - ' . ConvertSQLDate($finacialdates[1]), 'center');
$pdf->addTextWrap($leftEdge, $titleY - 31, $rightEdge - $leftEdge, 8, _('Generated') . ': ' . date('d M Y'), 'right');
$pdf->line($leftEdge, $titleY - 39, $rightEdge, $titleY - 39);
$YPos = $titleY - 57;
$pdf->addTextWrap($leftEdge + 2, $YPos, 350, 9, _('Description'), 'left');
$pdf->addTextWrap(420, $YPos, 85, 9, _('Change in position'), 'right');
$pdf->line($leftEdge, $YPos - 7, $rightEdge, $YPos - 7);
$firstrowpos = $YPos - 25;
$lastrow = $Bottom_Margin + ($line_height * 2);
$YPos = $firstrowpos;
?>