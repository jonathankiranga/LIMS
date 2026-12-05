<?php
/* Consistent financial-statement PDF header for SmarterPLIMS. */
$PageNumber++;
if ($PageNumber > 1) {
    $pdf->newPage();
}

$company = isset($_SESSION['CompanyRecord']) && is_array($_SESSION['CompanyRecord'])
    ? $_SESSION['CompanyRecord'] : array();
$companyName = isset($company['coyname']) ? htmlspecialcharsLocal_decode($company['coyname']) : '';
$companyAddress = array();
foreach (array('regoffice1', 'regoffice2', 'regoffice3', 'regoffice4', 'regoffice5') as $addressKey) {
    if (isset($company[$addressKey]) && trim($company[$addressKey]) !== '') {
        $companyAddress[] = trim($company[$addressKey]);
    }
}
$companyContact = array();
if (!empty($company['telephone'])) {
    $companyContact[] = _('Phone') . ': ' . $company['telephone'];
}
if (!empty($company['email'])) {
    $companyContact[] = $company['email'];
}
$vatNumber = isset($company['vat']) ? trim($company['vat']) : '';
if ($vatNumber !== '' && $vatNumber !== '.' && $vatNumber !== '-') {
    $companyContact[] = _('VAT') . ': ' . $vatNumber;
}

$rightEdge = $Page_Width - $Right_Margin;
$leftEdge = $Left_Margin;
$companyY = $Page_Height - $Top_Margin - 12;

if (isset($_SESSION['LogoFile']) && $_SESSION['LogoFile'] !== '' && is_file($_SESSION['LogoFile'])) {
    // Use a bounded logo box. A zero width asks the PDF library to preserve
    // the source image's full width and can make it overlap the company name.
    $pdf->addJpegFromFile($_SESSION['LogoFile'], $leftEdge, $companyY - 34, 132, 32);
    $textLeft = $leftEdge + 148;
} else {
    $textLeft = $leftEdge;
}

$pdf->addTextWrap($textLeft, $companyY, $rightEdge - $textLeft - 82, 14, $companyName, 'left');
$pdf->addTextWrap($rightEdge - 82, $companyY, 82, 8, _('Page') . ' ' . $PageNumber, 'right');

$metaY = $companyY - 14;
foreach ($companyAddress as $addressLine) {
    $pdf->addTextWrap($textLeft, $metaY, $rightEdge - $textLeft, 8, $addressLine, 'left');
    $metaY -= 10;
}
foreach ($companyContact as $contactLine) {
    $pdf->addTextWrap($textLeft, $metaY, $rightEdge - $textLeft, 8, $contactLine, 'left');
    $metaY -= 10;
}

$titleY = $metaY - 20;
$pdf->addTextWrap($leftEdge, $titleY, $rightEdge - $leftEdge, 15, $headerName, 'center');
$pdf->addTextWrap(
    $leftEdge,
    $titleY - 17,
    $rightEdge - $leftEdge,
    9,
    _('Reporting period') . ': ' . ConvertSQLDate($finacialdates[0]) . ' - ' . ConvertSQLDate($finacialdates[1]),
    'center'
);
$pdf->addTextWrap(
    $leftEdge,
    $titleY - 31,
    $rightEdge - $leftEdge,
    8,
    _('Generated') . ': ' . date('d M Y'),
    'right'
);
$pdf->line($leftEdge, $titleY - 39, $rightEdge, $titleY - 39);

$YPos = $titleY - 57;
$pdf->addTextWrap($leftEdge + 2, $YPos, 250, 9, _('Account'), 'left');
$pdf->addTextWrap(320, $YPos, 85, 9, _('This Year'), 'right');
$pdf->addTextWrap(420, $YPos, 85, 9, _('Last Year'), 'right');
$pdf->line($leftEdge, $YPos - 7, $rightEdge, $YPos - 7);

$firstrowpos = $YPos - 25;
$lastrow = $Bottom_Margin + ($line_height * 2);
$YPos = $firstrowpos;
?>