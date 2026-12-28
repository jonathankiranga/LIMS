<?php
if (session_status() === PHP_SESSION_NONE) {
    session_name('BlockchainLIMS');
    session_start();
}
require_once(dirname(__FILE__) . '/../vendor/autoload.php'); // Adjust the path as necessary
require_once 'BarCodeClass.inc';
require_once 'functions.php';
require_once __DIR__ . '/coa_layout_support.php';

$config = include('../include/config.php'); // Load the config file
$secretKey   = $config['SECRET_KEY'];  // Access the SECRET_KEY from config
$db_host     = $config['DB_HOST'];
$db_name     = $config['DB_NAME'];
$db_username = $config['DB_USERNAME'];
$db_password = $config['DB_PASSWORD'];

$conn = new mysqli($db_host,$db_username,$db_password,$db_name);
if ($conn->connect_error) {
    die(json_encode(['success' => false, 'message' => 'Database connection failed']));
}
 
if (!isset($PathPrefix)) {
    $PathPrefix=dirname(__FILE__) . '/../';
}

if (empty($_SESSION['LogoFile'])) {
    $_SESSION['LogoFile'] = findLogoFile($PathPrefix);
}

if (empty($_SESSION['KenhasFile'])) {
    $_SESSION['KenhasFile'] = findkenhaFile($PathPrefix);
}

if (empty($_SESSION['NeemaFile'])) {
   $_SESSION['NeemaFile'] = findNeemaFile($PathPrefix);
}

if (empty($_SESSION['LABCODE'])) {
    $_SESSION['LABCODE'] = findLABCODEFile($PathPrefix);
 }

if (empty($_SESSION['ILAC'])) {
   $_SESSION['ILAC'] = findILACFile($PathPrefix);
}

$GLOBALS['QRcode'] = new makebarcode();
$QRcode = $GLOBALS['QRcode'];
$GLOBALS['reportFooterHtml'] = '';
$reportFooterHtml =& $GLOBALS['reportFooterHtml'];
$GLOBALS['includeCompanyWatermark'] = isset($_POST['include_watermark']) && $_POST['include_watermark'] === '1';
$includeCompanyWatermark =& $GLOBALS['includeCompanyWatermark'];

class CustomPDF extends TCPDF {
    public $picturePage = false;

public function Header() {
    // Decorative multi-line wave border matching the report reference.
    $borderLeft = 2;
    $borderTop = 2;
    $borderRight = 208;
    $borderBottom = 295;
    $this->SetLineStyle(['width' => 0.18, 'color' => [174, 198, 219]]);

    // Layer fine sine waves along the top and bottom edges.
    $waveCount = 8;
    $waveStep = 0.65;
    $waveAmplitude = 2.15;
    $waveLength = 22;
    $segment = 1.0;

    for ($i = 0; $i < $waveCount; $i++) {
        $offset = $i * $waveStep;
        $phase = $i * 0.42;

        for ($x = $borderLeft; $x < $borderRight; $x += $segment) {
            $nextX = min($x + $segment, $borderRight);
            $angle1 = (($x - $borderLeft) / $waveLength) * 2 * M_PI + $phase;
            $angle2 = (($nextX - $borderLeft) / $waveLength) * 2 * M_PI + $phase;

            $topY1 = $borderTop + $offset + $waveAmplitude * sin($angle1);
            $topY2 = $borderTop + $offset + $waveAmplitude * sin($angle2);
            $bottomY1 = $borderBottom - $offset + $waveAmplitude * sin($angle1);
            $bottomY2 = $borderBottom - $offset + $waveAmplitude * sin($angle2);

            $this->Line($x, $topY1, $nextX, $topY2);
            $this->Line($x, $bottomY1, $nextX, $bottomY2);
        }
    }

    // Continue the same layered wave motif down both vertical edges.
    for ($i = 0; $i < $waveCount; $i++) {
        $offset = $i * $waveStep;
        $phase = $i * 0.42;

        for ($y = $borderTop; $y < $borderBottom; $y += $segment) {
            $nextY = min($y + $segment, $borderBottom);
            $angle1 = (($y - $borderTop) / $waveLength) * 2 * M_PI + $phase;
            $angle2 = (($nextY - $borderTop) / $waveLength) * 2 * M_PI + $phase;

            $leftX1 = $borderLeft + $offset + $waveAmplitude * sin($angle1);
            $leftX2 = $borderLeft + $offset + $waveAmplitude * sin($angle2);
            $rightX1 = $borderRight - $offset + $waveAmplitude * sin($angle1);
            $rightX2 = $borderRight - $offset + $waveAmplitude * sin($angle2);

            $this->Line($leftX1, $y, $leftX2, $nextY);
            $this->Line($rightX1, $y, $rightX2, $nextY);
        }
    }

    // Corner medallions from the reference report.
    $this->SetLineStyle(['width' => 0.35, 'color' => [190, 211, 232]]);
    $cornerPoints = [
        [18, 18], [192, 18], [18, 279], [192, 279]
    ];
    foreach ($cornerPoints as $point) {
        $this->Circle($point[0], $point[1], 7, 0, 360, 'D');
        $this->Circle($point[0], $point[1], 10.5, 0, 360, 'D');
        $this->SetFillColor(218, 231, 247);
        $this->Circle($point[0], $point[1], 1.6, 0, 360, 'F');
    }

    global $conn,$QRcode,$includeCompanyWatermark;
    $sql = "SELECT * FROM company_master ORDER BY company_id DESC LIMIT 1";
    $result = $conn->query($sql);
    $record = $result->fetch_assoc();

    if ($includeCompanyWatermark && !empty($record['company_name'])) {
        $watermarkSeries = '';
        $wmStmt = $conn->prepare("SELECT sh.DocumentNo FROM sample_header sh JOIN test_results tr ON sh.HeaderID = tr.HeaderID WHERE tr.SampleID = ?");
        if ($wmStmt) {
            $wmSampleId = isset($_REQUEST['sampleID']) ? $_REQUEST['sampleID'] : '';
            $wmStmt->bind_param("s", $wmSampleId);
            $wmStmt->execute();
            $wmRow = $wmStmt->get_result()->fetch_assoc();
            if ($wmRow && !empty($wmRow['DocumentNo'])) {
                $watermarkSeries = trim((string)$wmRow['DocumentNo']);
            }
        }
        $watermarkText = ($watermarkSeries !== '' ? $watermarkSeries . ' - ' : '') . $record['company_name'];
        $this->drawCompanyWatermark($watermarkText);
    }

    
    // Keep the existing company query, ERP customer lookup and sample fields.
    $companyRecord = $record;
    $DefaultFont = 7;
    $sampleID = trim((string)($_POST['sampleID'] ?? ''));
    $record = [];
    $customerData = [];
    if ($sampleID !== '') {
        $stmt = $conn->prepare("
            SELECT
                sh.*,
                st.*,
                tr.SampleID AS ResultSampleID,
                tr.TestID AS ResultTestID,
                tr.StandardID AS ResultStandardID
            FROM sample_header sh
            JOIN test_results tr ON sh.HeaderID = tr.HeaderID
            LEFT JOIN sample_tests st ON st.TestID = tr.TestID
            WHERE tr.SampleID = ?
        ");
        if ($stmt) {
            $stmt->bind_param("s", $sampleID);
            $stmt->execute();
            $result = $stmt->get_result();
            $record = $result ? ($result->fetch_assoc() ?: []) : [];
            $stmt->close();
        }
        $customerCode = trim((string)($record['CustomerID'] ?? ''));
        $customerData = $this->fetchErpCustomerDetails($customerCode);
    }

    global $QRcode;
    $qrcodelink = ($sampleID !== '' && isset($QRcode)) ? $QRcode->getQr($sampleID) : '';

    // Letterhead: logo at left, title centred, QR at far right; no lab contact text here.
    if (!empty($_SESSION['LogoFile'])) {
        $this->Image($_SESSION['LogoFile'], 10, 9, 32, 12);
    }
    $this->SetFont('montserrat', 'B', 10);
    $this->SetXY(55, 12);
    $this->Cell(100, 5, 'CERTIFICATE OF ANALYSIS (COA)', 0, 0, 'C');
    if ($qrcodelink !== '') { $this->Image($qrcodelink, 185, 9, 15, 15); }

    $this->SetLineStyle(['width' => 0.25, 'color' => [190, 211, 232]]);
    $this->SetDrawColor(190, 211, 232);
    $this->SetTextColor(35, 45, 55);

    // Frame 1: Company Details.
    $this->Rect(10, 25, 95, 24, 'D');
    $this->SetFont('montserrat', 'B', 7);
    $this->SetXY(12, 25.5);
    // Company details shown without a heading.
    $companyPhone = $companyRecord['telephone'] ?? ($companyRecord['telephne'] ?? '');
    $companyRows = [
        $companyRecord['company_name'] ?? '',
        $companyRecord['address'] ?? '',
        $companyRecord['address1'] ?? '',
        $companyRecord['address2'] ?? '',
        $companyRecord['address3'] ?? '',
        $companyRecord['email'] ?? '',
        $companyPhone
    ];
    $this->SetFont('montserrat', '', 6.4);
    $cy = 26.5;
    foreach ($companyRows as $companyLine) {
        if (trim((string)$companyLine) !== '') {
            $this->SetXY(12, $cy);
            $this->Cell(91, 3.0, $this->truncateText((string)$companyLine, 80), 0, 0, 'L');
        }
        $cy += 3.0;
    }

    // Frame 2: Customer Details, using the existing ERP master lookup.
    $this->Rect(105, 25, 95, 24, 'D');
    $this->SetFont('montserrat', 'B', 7);
    $this->SetXY(107, 25.5);
    // Customer details shown without a heading.
    $customerRows = [
        ['Customer: ', $customerData['customer'] ?? ''],
        ['Company: ', $customerData['company'] ?? ''],
        ['Postal Code: ', $customerData['postcode'] ?? ''],
        ['City: ', $customerData['city'] ?? ''],
        ['Telephone: ', $customerData['phone'] ?? ''],
        ['Email: ', $customerData['email'] ?? '']
    ];
    $this->SetFont('montserrat', '', 6.4);
    $cy = 26.5;
    foreach ($customerRows as $customerRow) {
        $customerValue = trim((string)$customerRow[1]);
        if ($customerValue !== '') {
            $this->SetXY(107, $cy);
            $this->Cell(91, 3.0, $this->truncateText($customerValue, 80), 0, 0, 'L');
            $cy += 3.0;
        }
    }

    if (!$this->picturePage) {
    // Build both sample metadata groups first, then size both frames to the visible rows.
    $testreceived = getdatesamplereceived($sampleID);
    $testended = getdatesamplecompleteed($sampleID);
    $realsampleid = getdatesampleid($sampleID);

    $sampleRowsLeft = [
        ['Sample Batch No: ', $record['DocumentNo'] ?? ''],
        ['Sample ID: ', $realsampleid ?? ''],
        ['Sampling Date: ', formatDate($record['SamplingDate'] ?? null, 'dd-mm-yy')],
        ['Sampled By: ', $record['SampledBy'] ?? ''],
        ['Sampling Method: ', $record['SamplingMethod'] ?? ''],
        ['Sample Source: ', $record['ExternalSample'] ?? ''],
        ['Sample Name: ', $record['sample_name'] ?? '']
    ];
    $sampleRowsRight = [
        ['Date Received: ', formatDate($record['Date'] ?? null, 'dd-mm-yy')],
        ['Date Test Started: ', formatDate($testreceived, 'dd-mm-yy')],
        ['Date Test Completed: ', formatDate($testended, 'dd-mm-yy')],
        ['Report Issued Date: ', formatDate(getReportIssuedDate($sampleID), 'dd-mm-yy')],
        ['Sample Method: ', $record['sample_method'] ?? ''],
        ['B/No: ', $record['BatchNo'] ?? ''],
        ['B/size: ', $record['BatchSize'] ?? ''],
        ['Date of Man: ', formatDate($record['ManufactureDate'] ?? null, 'dd-mm-yy')],
        ['Date of Exp: ', formatDate($record['ExpDate'] ?? null, 'dd-mm-yy')],
        ['Chilled Exp: ', formatDate($record['chilled_date_of_expiry'] ?? null, 'dd-mm-yy')],
        ['Frozen Exp: ', formatDate($record['frozen_date_of_expiry'] ?? null, 'dd-mm-yy')],
        ['SKU: ', $record['SKU'] ?? ''],
        ['Condition: ', $record['condition_of_sample'] ?? '']
    ];
    $sampleRowsLeft = array_values(array_filter($sampleRowsLeft, function ($sampleRow) { return trim((string)$sampleRow[1]) !== ''; }));
    $sampleRowsRight = array_values(array_filter($sampleRowsRight, function ($sampleRow) { return trim((string)$sampleRow[1]) !== ''; }));
    $sampleFrameHeight = max(count($sampleRowsLeft), count($sampleRowsRight)) * 3.0 + 5.0;

    // Frames 3 and 4 share a height based on the visible metadata rows.
    $this->Rect(10, 51, 95, $sampleFrameHeight, 'D');
    $this->Rect(105, 51, 95, $sampleFrameHeight, 'D');

    $this->SetFont('montserrat', '', 7);
    $cy = 53.5;
    foreach ($sampleRowsLeft as $sampleRow) {
        $this->SetXY(12, $cy);
        $this->Cell(91, 3.0, $this->truncateText($sampleRow[0] . (string)$sampleRow[1], 85), 0, 0, 'L');
        $cy += 3.0;
    }

    $this->SetFont('montserrat', '', 6.4);
    $cy = 53.5;
    foreach ($sampleRowsRight as $sampleRow) {
        $this->SetXY(107, $cy);
        $this->Cell(91, 3.0, $this->truncateText($sampleRow[0] . (string)$sampleRow[1], 85), 0, 0, 'L');
        $cy += 3.0;
    }
    }
    $this->SetTextColor(0, 0, 0);
}



private function fetchErpCustomerDetails($customerCode) {
    global $config;

    static $customerCache = [];
    $customerCode = trim((string)$customerCode);
    $emptyDetails = [
        'customer' => '',
        'company' => '',
        'postcode' => '',
        'city' => '',
        'phone' => '',
        'email' => ''
    ];

    if ($customerCode === '') {
        return $emptyDetails;
    }
    if (array_key_exists($customerCode, $customerCache)) {
        return $customerCache[$customerCode];
    }

    $erpApiUrl = is_array($config) ? trim((string)($config['ERP_API_URL'] ?? '')) : '';
    if ($erpApiUrl === '' || !function_exists('curl_init')) {
        $customerCache[$customerCode] = $emptyDetails;
        return $customerCache[$customerCode];
    }

    $postData = json_encode([
        'action' => 'search_customers',
        'query' => $customerCode,
        'limit' => 10,
        'offset' => 0
    ]);

    $ch = curl_init($erpApiUrl);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    $erpResponse = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode === 200 && is_string($erpResponse) && $erpResponse !== '') {
        $erpData = json_decode($erpResponse, true);
        foreach (($erpData['customers'] ?? []) as $debtor) {
            $debtorCode = trim((string)($debtor['itemcode'] ?? $debtor['code'] ?? ''));
            if ($debtorCode !== '' && strcasecmp($debtorCode, $customerCode) === 0) {
                $customerCache[$customerCode] = [
                    'customer' => trim((string)($debtor['customer'] ?? $debtor['name'] ?? '')),
                    'company' => trim((string)($debtor['company'] ?? '')),
                    'postcode' => trim((string)($debtor['postcode'] ?? '')),
                    'city' => trim((string)($debtor['city'] ?? '')),
                    'phone' => trim((string)($debtor['phone'] ?? '')),
                    'email' => trim((string)($debtor['email'] ?? ''))
                ];
                return $customerCache[$customerCode];
            }
        }
    }

    $customerCache[$customerCode] = $emptyDetails;
    return $customerCache[$customerCode];
}

private function drawCompanyWatermark($watermarkText) {
    $watermarkText = trim((string)$watermarkText);
    if ($watermarkText === '') {
        return;
    }

    $centerX = $this->getPageWidth() / 2;
    $centerY = $this->getPageHeight() / 2;
    $fontSize = 30;

    $this->SetFont('montserrat', 'B', $fontSize);
    while ($this->GetStringWidth($watermarkText) > 150 && $fontSize > 18) {
        $fontSize--;
        $this->SetFont('montserrat', 'B', $fontSize);
    }

    $textWidth = $this->GetStringWidth($watermarkText);
    if (method_exists($this, 'SetAlpha')) {
        $this->SetAlpha(0.2);
    }
    $this->SetTextColor(140, 140, 140);
    $this->StartTransform();
    $this->Rotate(45, $centerX, $centerY);
    $this->Text($centerX - ($textWidth / 2), $centerY, $watermarkText);
    $this->StopTransform();
    if (method_exists($this, 'SetAlpha')) {
        $this->SetAlpha(1);
    }
    $this->SetTextColor(0, 0, 0);
}

private function truncateText($text, $maxLength) {
    return mb_strimwidth($text, 0, $maxLength, '...');
}

    function fitText($text, $width, $maxFontSize, $minFontSize = 8) {
        $currentFontSize = $maxFontSize;
        $this->SetFont('montserrat', '', $currentFontSize);

        while ($this->GetStringWidth($text) > $width && $currentFontSize > $minFontSize) {
            $currentFontSize--;
            $this->SetFont('montserrat', '', $currentFontSize);
        }

        return $currentFontSize; // Final font size that fits
    }

   
public function Footer() {

  // The dedicated picture page keeps its clean footer, but still carries the COA version ID.
  if ($this->picturePage && $this->getPage() > 1) {
      global $conn;
      static $picturePageCoaVersionId = null;
      if ($picturePageCoaVersionId === null) {
          $picturePageCoaVersionId = 'COA-V1.0.0';
          if (isset($conn) && $conn instanceof mysqli) {
              $versionResult = $conn->query("SELECT confvalue FROM config WHERE confname = 'COA Version ID' LIMIT 1");
              if ($versionResult && ($versionRow = $versionResult->fetch_assoc()) && trim((string)$versionRow['confvalue']) !== '') {
                  $picturePageCoaVersionId = trim((string)$versionRow['confvalue']);
              }
          }
      }
      $this->SetXY(150, -8);
      $this->SetFont('montserrat', '', 6);
      $this->Cell(50, 4, $picturePageCoaVersionId, 0, 0, 'R');
      return;
  }

  global $reportFooterHtml, $conn;
  static $printedBy = null;
  if ($printedBy === null) {
      $printedBy = trim((string)($_SESSION['full_name'] ?? ''));
      if ($printedBy === '') {
      }
      $printedByID = $_SESSION['UserID'] ?? '';
      if ($printedByID !== '' && isset($conn) && $conn instanceof mysqli) {
          $printedByStmt = $conn->prepare("SELECT full_name FROM users WHERE user_id = ? LIMIT 1");
          if ($printedByStmt) {
              $printedByStmt->bind_param("s", $printedByID);
              if ($printedByStmt->execute()) {
                  $printedByResult = $printedByStmt->get_result();
                  if ($printedByResult && ($printedByRow = $printedByResult->fetch_assoc()) && trim((string)$printedByRow['full_name']) !== '') {
                      $printedBy = trim((string)$printedByRow['full_name']);
                  }
              }
              $printedByStmt->close();
          }
      }
  }
  $this->SetAutoPageBreak(true, 15);
  $this->SetXY(10, -8);
  $this->SetFont('montserrat', '', 7);
  if ($printedBy !== '') {
      $this->Cell(65, 4, 'Printed By: ' . $printedBy, 0, 0, 'L');
  }
  $this->SetXY(75, -8);
  $this->SetFont('montserrat', 'I', 7);
  $pageNumber = 'Page ' . $this->getAliasNumPage() . ' of ' . $this->getAliasNbPages();
  $this->Cell(75, 4, $pageNumber, 0, 0, 'C');

  static $coaVersionId = null;
  if ($coaVersionId === null) {
      $coaVersionId = 'COA-V1.0.0';
      if (isset($conn) && $conn instanceof mysqli) {
          $versionResult = $conn->query("SELECT confvalue FROM config WHERE confname = 'COA Version ID' LIMIT 1");
          if ($versionResult && ($versionRow = $versionResult->fetch_assoc()) && trim((string)$versionRow['confvalue']) !== '') {
              $coaVersionId = trim((string)$versionRow['confvalue']);
          }
      }
  }
  $this->SetXY(150, -8);
  $this->SetFont('montserrat', '', 6);
  $this->Cell(50, 4, $coaVersionId, 0, 0, 'R');
}
}


if ($_SERVER['REQUEST_METHOD'] === 'POST' || !empty($_REQUEST['preview'])) {
    $sampleID = $_REQUEST['sampleID'];

    $savedCoaText = null;
    $savedCoaStmt = $conn->prepare("SELECT sct.ResultsInterpretation, sct.StatementOfConformity, sct.Notes
        FROM sample_coa_text sct
        WHERE sct.SampleID = ?
          AND sct.HeaderID = (SELECT tr.HeaderID FROM test_results tr
                              WHERE tr.SampleID = ? ORDER BY tr.resultsID DESC LIMIT 1)
        ORDER BY sct.UpdatedAt DESC LIMIT 1");
    if ($savedCoaStmt) {
        $savedCoaStmt->bind_param("ss", $sampleID, $sampleID);
        if ($savedCoaStmt->execute()) {
            $savedCoaText = $savedCoaStmt->get_result()->fetch_assoc() ?: null;
        }
        $savedCoaStmt->close();
    }
    $SampletypeNotes = ($savedCoaText !== null)
        ? (string)($savedCoaText['Notes'] ?? '')
        : TSDescription($sampleID);
    $samples = [];
 
    $stmt = $conn->prepare("SELECT tr.*,tp.*,ts.*,
    COALESCE(
        (SELECT exact_tp.Category FROM testparameters exact_tp
         WHERE exact_tp.ParameterID = tr.ParameterID AND exact_tp.StandardID = tr.StandardID
         LIMIT 1),
        (SELECT CASE WHEN COUNT(DISTINCT base_tp.Category) = 1 THEN MIN(base_tp.Category) ELSE NULL END
         FROM testparameters base_tp
         WHERE base_tp.BaseID = tr.ParameterID AND base_tp.StandardID = tr.StandardID)
    ) AS CoaDepartment
    FROM test_results tr
    LEFT JOIN testparameters tp
      ON tp.StandardID = tr.StandardID
     AND tp.ParameterID = COALESCE(
          (SELECT exact_tp.ParameterID
           FROM testparameters exact_tp
           WHERE exact_tp.ParameterID = tr.ParameterID AND exact_tp.StandardID = tr.StandardID
           LIMIT 1),
          (SELECT MIN(base_tp.ParameterID)
           FROM testparameters base_tp
           WHERE base_tp.BaseID = tr.ParameterID
             AND base_tp.StandardID = tr.StandardID
             AND (SELECT COUNT(DISTINCT category_check.Category)
                  FROM testparameters category_check
                  WHERE category_check.BaseID = tr.ParameterID
                    AND category_check.StandardID = tr.StandardID) = 1)
     )
    LEFT JOIN teststandards ts ON ts.StandardID=tr.StandardID
    WHERE tr.`SampleID` = ? AND tr.`StatusID` = 4
    ORDER BY CoaDepartment, tr.resultsID");
    $stmt->bind_param("s",$sampleID);
    $stmt->execute();
    $result = $stmt->get_result();
     while ($row = $result->fetch_assoc()) {
            $samples[] = $row;
        }
  
    // Initialize custom PDF
    $pdf = new CustomPDF('P', 'mm', 'A4', true, 'UTF-8', false);
    $pdf->SetCreator(PDF_CREATOR);
    $pdf->SetAuthor('Jonathan');
    $pdf->SetTitle('LIMS Report');
    $pdf->SetMargins(10,98,10); // Adjust top margin to avoid overlap with header
    $pdf->SetAutoPageBreak(true, 15); // Reserve only the bottom page-number line; long report footer flows with content
    $pdf->AddPage();

    // Start creating HTML content
    // Attach the approved component observations captured for each parent result.
// Only reportable components are rendered on the certificate.
$componentTable = $conn->query("SHOW TABLES LIKE 'test_result_component_results'");
$revisionTable = $conn->query("SHOW TABLES LIKE 'testparameter_revisions'");
if ($componentTable && $componentTable->num_rows > 0
    && $revisionTable && $revisionTable->num_rows > 0 && !empty($samples)) {
    $parentIDs = array_values(array_unique(array_map(function($sample) {
        return (int)$sample['resultsID'];
    }, $samples)));
    $placeholders = implode(',', array_fill(0, count($parentIDs), '?'));
    $componentSql = "SELECT cr.*, rev.ParentResultMode, rev.ParameterName AS RevisionParameterName,
                            rev.Category AS RevisionCategory, rev.ParentUnitOfMeasure,
                            rev.ParentMethod, rev.ParentLimits, rev.ParentMRL, rev.ParentMRLUnit,
                            rev.ParentMinLimit, rev.ParentMaxLimit
                     FROM test_result_component_results cr
                     INNER JOIN testparameter_revisions rev ON rev.RevisionID = cr.RevisionID
                     WHERE cr.ParentResultsID IN ($placeholders)
                     ORDER BY cr.ParentResultsID, cr.ComponentRevisionID";
    $componentStmt = $conn->prepare($componentSql);
    if ($componentStmt) {
        $componentTypes = str_repeat('i', count($parentIDs));
        $componentBind = array($componentTypes);
        foreach ($parentIDs as $index => $parentID) $componentBind[] = &$parentIDs[$index];
        call_user_func_array(array($componentStmt, 'bind_param'), $componentBind);
        if ($componentStmt->execute()) {
            $componentResult = $componentStmt->get_result();
            $componentsByParent = array();
            while ($component = $componentResult->fetch_assoc()) {
                $parentID = (int)$component['ParentResultsID'];
                if (!isset($componentsByParent[$parentID])) $componentsByParent[$parentID] = array();
                $componentsByParent[$parentID][] = $component;
            }
            foreach ($samples as &$sample) {
                $sample['components'] = $componentsByParent[(int)$sample['resultsID']] ?? array();
                if (!empty($sample['components'])) {
                    $revision = $sample['components'][0];
                    $sample['ParentResultMode'] = $revision['ParentResultMode'];
                    $sample['ParameterName'] = $revision['RevisionParameterName'] ?? $sample['ParameterName'];
                    $sample['CoaDepartment'] = $revision['RevisionCategory'] ?? $sample['CoaDepartment'];
                    if ($sample['ParentResultMode'] !== 'grouping') {
                        $sample['UnitOfMeasure'] = $revision['ParentUnitOfMeasure'] ?? $sample['UnitOfMeasure'];
                        $sample['Method'] = $revision['ParentMethod'] ?? $sample['Method'];
                        $sample['Limits'] = $revision['ParentLimits'] ?? $sample['Limits'];
                        $sample['MRL'] = $revision['ParentMRL'] ?? $sample['MRL'];
                        $sample['MRLUnit'] = $revision['ParentMRLUnit'] ?? $sample['MRLUnit'];
                        $sample['MinLimit'] = $revision['ParentMinLimit'] ?? $sample['MinLimit'];
                        $sample['MaxLimit'] = $revision['ParentMaxLimit'] ?? $sample['MaxLimit'];
                    }
                }
            }
            unset($sample);
        }
        $componentStmt->close();
    }
}

// Do not print an empty department when a grouping-only parent has no COA-visible components.
$samples = array_values(array_filter($samples, function($sample) {
    if (empty($sample['components']) || ($sample['ParentResultMode'] ?? '') !== 'grouping') return true;
    foreach ($sample['components'] as $component) {
        if ((int)($component['IsReportable'] ?? 0) === 1) return true;
    }
    return false;
}));

$html = coaCompactStyles() . '<div class="coa-report" style="width: 100%; font-family: montserrat, sans-serif; font-size: 8px; line-height: 1.2; margin-left: 10mm; margin-right: 10mm;">';
    $html .= '<div style="font-family: montserrat, sans-serif; font-size: 9px; font-weight: bold; margin-bottom: 3px;">' . htmlspecialchars((string)($samples[0]['StandardName'] ?? ''), ENT_QUOTES, 'UTF-8') . '</div>';
    // COA 1 and 2 must always display the color-limit columns (Low, Opt, High).
    $hasColorGrade = true;
        $html .= '<table class="coa-results-table" style="width: 100%; table-layout: fixed; border-collapse: collapse; border: 1px solid #ddd;">
                <thead>
    <tr style="background-color: #3498db; color: white; font-size: 10px;">
        <th nobr="true" style="font-family: montserrat; font-size: 8px; font-weight: bold; border: 1px solid #ddd; padding: 2px; text-align: left; width: 25%; white-space: nowrap;">Parameter</th>
        <th nobr="true" style="font-family: montserrat; font-size: 8px; font-weight: bold; border: 1px solid #ddd; padding: 2px; text-align: left; width: 9%; white-space: nowrap;">Unit</th>
        <th nobr="true" style="font-family: montserrat; font-size: 8px; font-weight: bold; border: 1px solid #ddd; padding: 2px; text-align: left; width: 13%; white-space: nowrap;">Results</th>
        <th nobr="true" style="font-family: montserrat; font-size: 8px; font-weight: bold; border: 1px solid #ddd; padding: 2px; text-align: left; width: 15%; white-space: nowrap;">Method</th>
        <th nobr="true" style="font-family: montserrat; font-size: 8px; font-weight: bold; border: 1px solid #ddd; padding: 2px; text-align: center; width: 6%; white-space: nowrap;">Low</th>
        <th nobr="true" style="font-family: montserrat; font-size: 8px; font-weight: bold; border: 1px solid #ddd; padding: 2px; text-align: center; width: 6%; white-space: nowrap;">Opt</th>
        <th nobr="true" style="font-family: montserrat; font-size: 8px; font-weight: bold; border: 1px solid #ddd; padding: 2px; text-align: center; width: 6%; white-space: nowrap;">High</th>
        <th nobr="true" style="font-family: montserrat; font-size: 8px; font-weight: bold; border: 1px solid #ddd; padding: 2px; text-align: left; width: 20%; white-space: nowrap;">Limit</th>
    </tr>
</thead><tbody>';
     // Generate table rows dynamically

     foreach (coaGroupResultsByDepartment($samples) as $departmentGroup) {
        $html .= '<tr><td colspan="8" class="coa-department-heading">' . htmlspecialchars($departmentGroup['label'], ENT_QUOTES, 'UTF-8') . '</td></tr>';
        foreach ($departmentGroup['samples'] as $sample) {
            $components = array_values(array_filter($sample['components'] ?? array(), function($component) {
                return (int)($component['IsReportable'] ?? 0) === 1;
            }));
            $hasComponents = !empty($sample['components']);
            $mode = $sample['ParentResultMode'] ?? 'grouping';

            if (!$hasComponents || $mode !== 'grouping') {
                $html .= coaRenderResultRow($sample, 'full', false);
            } elseif (!empty($components)) {
                $html .= coaRenderParentHeading($sample, 8);
            }

            foreach ($components as $component) {
                $componentSample = array_merge($sample, $component);
                $componentSample['ParameterName'] = $component['ComponentName'];
                $componentSample['UnitOfMeasure'] = $component['UnitOfMeasure'] ?? '';
                $componentSample['Method'] = ($component['Method'] ?? '') !== '' ? $component['Method'] : ($sample['Method'] ?? '');
                $componentSample['Limits'] = $component['Limits'] ?? '';
                $html .= coaRenderResultRow($componentSample, 'full', true);
            }
        }
    }

    $html .= '</tbody></table>';
    $html .= '<div style="text-align: center; margin-top: 4px;">*******End of Test Results*******</div>';
    $html .= '<div style="text-align: left; margin-top: 3px; font-size: 7px;">* Not Accredited &nbsp;&nbsp; ~ Subcontracted</div>'; // Add footer
    $html .= '<div style="text-align: left; margin-top: 4px;"><u>NOTES</u></div>';
    $notesText = (string)$SampletypeNotes;
    if ($savedCoaText !== null && trim((string)($savedCoaText['Notes'] ?? '')) !== '') {
        $html .= '<div style="text-align: left; font-family: montserrat, sans-serif; font-size: 8px; line-height: 0.8; margin: 0; padding: 0;color: #000000;">' . sanitizeCoaRichText($notesText) . '</div>';
    } else {
        foreach (explode("\n", $notesText) as $line) {
            $html .= '<div style="text-align: left; font-family: montserrat, sans-serif; font-size: 8px; line-height: 0.5; margin: 0; padding: 0;color: #000000;">' . htmlspecialchars($line, ENT_QUOTES, 'UTF-8') . '</div>';
        }
    }

    $html .= '<div style="text-align: left; margin-top: 4px;"><u>INTERPRETATION OF ANALYSIS RESULTS</u></div>';
    $html .= '<div style="text-align: left; font-family: montserrat, sans-serif; font-size: 8px; line-height: 1.0; margin: 0; padding: 0;color: grey;">';
    if ($savedCoaText !== null) {
        $html .= sanitizeCoaRichText((string)($savedCoaText['ResultsInterpretation'] ?? ''));
    } else {
        foreach ($samples as $sample) {
            $validatedresults = validateresults($sample);
            $parameterName = isset($sample['ParameterName']) ? $sample['ParameterName'] : accreditationParameterName($sample);
            $interpretation = ($validatedresults['grade'] == '' ? $validatedresults['results'] : '')
                . ($validatedresults['grade'] == 'blue' ? 'Below the minimum specified level' : '')
                . ($validatedresults['grade'] == 'green' ? 'Optimum' : '')
                . ($validatedresults['grade'] == 'red' ? ' above the maximum specified level' : '');
            $html .= ' Test Results for ' . htmlspecialchars((string)$parameterName, ENT_QUOTES, 'UTF-8') . ' are <u>'
                . htmlspecialchars((string)$interpretation, ENT_QUOTES, 'UTF-8') . '</u> ';
        }
    }
    $html .= '</div>';

$SamplePicture = TSamplePicture($sampleID);

$reportFooterHtml = '';
    $html .= buildFooterHtml(getsignature($sampleID), $sampleID);

    // Print the complete COA content before starting the dedicated picture page.
    $pdf->writeHTML($html, true, false, true, false, '');

    // TCPDF can leave the cursor on a newly-created page when the report content
    // ends at a page boundary. Remove that empty trailing page before adding the
    // dedicated picture page.
    $lastContentPage = $pdf->getPage();
    if ($lastContentPage > 1 && $pdf->GetY() <= 99) {
        $pdf->deletePage($lastContentPage);
    }

    // The picture page contains only the standard header, Frames 1 and 2, and the image.
    $pdf->picturePage = true;
    $pdf->AddPage();

    $pageWidth = $pdf->GetPageWidth();
    $pageHeight = $pdf->GetPageHeight();
    $marginLeft = 20;
    $marginRight = 20;
    $imageTop = 52;
    $bottomMargin = 18;
    $maxImageWidth = $pageWidth - $marginLeft - $marginRight;
    $maxImageHeight = $pageHeight - $imageTop - $bottomMargin;

    if ($SamplePicture !== '' && is_file($SamplePicture) && is_readable($SamplePicture)) {
        $imageDimensions = @getimagesize($SamplePicture);
        if ($imageDimensions && !empty($imageDimensions[0]) && !empty($imageDimensions[1])) {
            $imgWidth = $imageDimensions[0];
            $imgHeight = $imageDimensions[1];
            $scale = min($maxImageWidth / $imgWidth, $maxImageHeight / $imgHeight);
            $displayWidth = $imgWidth * $scale;
            $displayHeight = $imgHeight * $scale;
            $imageX = ($pageWidth - $displayWidth) / 2;
            $imageY = $imageTop + (($maxImageHeight - $displayHeight) / 2);
            $pdf->Image($SamplePicture, $imageX, $imageY, $displayWidth, $displayHeight);
        }
    }
// Output the PDF as a string for AJAX
$pdfContent = $pdf->Output('lims_report.pdf', 'S');
header('Content-Type: application/pdf');
echo $pdfContent;
}

function findLogoFile($PathPrefix) {
            $dir = $PathPrefix.'logos/' ;
            $DirHandle = dir($dir);
            while ($DirEntry = $DirHandle->read() ){
                    if ($DirEntry != '.' AND $DirEntry !='..'){
                            $InCompanyDir[] = $DirEntry; //make an array of all files under company directory
                    }
            } //loop through list of files in the company directory
            if ($InCompanyDir !== FALSE) {
                    foreach($InCompanyDir as $logofilename) {
                            if (strncasecmp($logofilename,'logo.png',8) === 0 AND
                                    is_readable($dir . $logofilename) AND
                                    is_file($dir . $logofilename)) {
                                    $logo = $logofilename;
                                    break;
                            }
                    }
                    if (!isset($logo)) {
                            foreach($InCompanyDir as $logofilename) {
                                    if (strncasecmp($logofilename,'logo.jpg',8) === 0 AND
                                            is_readable($dir . $logofilename) AND
                                            is_file($dir . $logofilename)) {
                                            $logo = $logofilename;
                                            break;
                                    }
                            }
                    }
                    if (empty($logo)) {
                            return null;
                    } else {
                            return '../logos/'. $logo;
                    }
            } //end listing of files under company directory is not empty
    }

function findILACFile($PathPrefix) {
            $dir = $PathPrefix.'logos/' ;
            $DirHandle = dir($dir);
            while ($DirEntry = $DirHandle->read() ){
                    if ($DirEntry != '.' AND $DirEntry !='..'){
                            $InCompanyDir[] = $DirEntry; //make an array of all files under company directory
                    }
            } //loop through list of files in the company directory
            if ($InCompanyDir !== FALSE) {
                    foreach($InCompanyDir as $logofilename) {
                            if (strncasecmp($logofilename,'ILAC.png',8) === 0 AND
                                    is_readable($dir . $logofilename) AND
                                    is_file($dir . $logofilename)) {
                                    $logo = $logofilename;
                                    break;
                            }
                    }
                    if (!isset($logo)) {
                            foreach($InCompanyDir as $logofilename) {
                                    if (strncasecmp($logofilename,'ILAC.jpg',8) === 0 AND
                                            is_readable($dir . $logofilename) AND
                                            is_file($dir . $logofilename)) {
                                            $logo = $logofilename;
                                            break;
                                    }
                            }
                    }
                    if (empty($logo)) {
                            return null;
                    } else {
                            return '../logos/'. $logo;
                    }
            } //end listing of files under company directory is not empty
    }

function findkenhaFile($PathPrefix) {
            $dir = $PathPrefix.'logos/';
            $DirHandle = dir($dir);
            while ($DirEntry = $DirHandle->read() ){
                    if ($DirEntry != '.' AND $DirEntry !='..'){
                            $InCompanyDir[] = $DirEntry; //make an array of all files under company directory
                    }
            } //loop through list of files in the company directory
            if ($InCompanyDir !== FALSE) {
                    foreach($InCompanyDir as $logofilename) {
                            if (strncasecmp($logofilename,'KenhasFile.png',8) === 0 AND
                                    is_readable($dir . $logofilename) AND
                                    is_file($dir . $logofilename)) {
                                    $logo = $logofilename;
                                    break;
                            }
                    }
                    if (!isset($logo)) {
                            foreach($InCompanyDir as $logofilename) {
                                    if (strncasecmp($logofilename,'KenhasFile.jpg',8) === 0 AND
                                            is_readable($dir . $logofilename) AND
                                            is_file($dir . $logofilename)) {
                                            $logo = $logofilename;
                                            break;
                                    }
                            }
                    }
                    if (empty($logo)) {
                            return null;
                    } else {
                            return '../logos/'. $logo;
                    }
            } //end listing of files under company directory is not empty
    }

function findNeemaFile($PathPrefix) {
            $dir = $PathPrefix.'logos/' ;
            $DirHandle = dir($dir);
            while ($DirEntry = $DirHandle->read() ){
                    if ($DirEntry != '.' AND $DirEntry !='..'){
                            $InCompanyDir[] = $DirEntry; //make an array of all files under company directory
                    }
            } //loop through list of files in the company directory
            if ($InCompanyDir !== FALSE) {
                    foreach($InCompanyDir as $logofilename) {
                            if (strncasecmp($logofilename,'neemaLogo.png',8) === 0 AND
                                    is_readable($dir . $logofilename) AND
                                    is_file($dir . $logofilename)) {
                                    $logo = $logofilename;
                                    break;
                            }
                    }
                    if (!isset($logo)) {
                            foreach($InCompanyDir as $logofilename) {
                                    if (strncasecmp($logofilename,'neemaLogo.jpg',8) === 0 AND
                                            is_readable($dir . $logofilename) AND
                                            is_file($dir . $logofilename)) {
                                            $logo = $logofilename;
                                            break;
                                    }
                            }
                    }
                    if (empty($logo)) {
                            return null;
                    } else {
                            return '../logos/'. $logo;
                    }
            } //end listing of files under company directory is not empty
    }
    
    

function checkPageSpace($pdf, $requiredHeight) {
    $currentY = $pdf->GetY(); // Current Y position
    $pageHeight = $pdf->getPageHeight(); // Total page height
    $bottomMargin = $pdf->getBreakMargin(); // Bottom margin
    $availableSpace = $pageHeight - $currentY - $bottomMargin;
    
    return $availableSpace >= $requiredHeight;
}
    
function findLABCODEFile($PathPrefix) {
            $dir = $PathPrefix.'logos/' ;
            $DirHandle = dir($dir);
            while ($DirEntry = $DirHandle->read() ){
                    if ($DirEntry != '.' AND $DirEntry !='..'){
                            $InCompanyDir[] = $DirEntry; //make an array of all files under company directory
                    }
            } //loop through list of files in the company directory
            if ($InCompanyDir !== FALSE) {
                    foreach($InCompanyDir as $logofilename) {
                            if (strncasecmp($logofilename,'labcode.png',8) === 0 AND
                                    is_readable($dir . $logofilename) AND
                                    is_file($dir . $logofilename)) {
                                    $logo = $logofilename;
                                    break;
                            }
                    }
                    if (!isset($logo)) {
                            foreach($InCompanyDir as $logofilename) {
                                    if (strncasecmp($logofilename,'labcode.jpg',8) === 0 AND
                                            is_readable($dir . $logofilename) AND
                                            is_file($dir . $logofilename)) {
                                            $logo = $logofilename;
                                            break;
                                    }
                            }
                    }
                    if (empty($logo)) {
                            return null;
                    } else {
                            return '../logos/'. $logo;
                    }
            } //end listing of files under company directory is not empty
    }

function getReportIssuedDate($sampleID){
    global $conn;
    $stmt = $conn->prepare("SELECT MAX(updated_at) AS approval_date FROM test_results WHERE SampleID = ? AND StatusID = 4 AND approvedby IS NOT NULL AND approvedby <> 0");
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param("s", $sampleID);
    if (!$stmt->execute()) {
        $stmt->close();
        return null;
    }
    $result = $stmt->get_result();
    $record = $result ? ($result->fetch_assoc() ?: []) : [];
    $stmt->close();
    return $record['approval_date'] ?? null;
}

function getdatesamplereceived($sampleID){
    global $conn;
    $stmt = $conn->prepare("SELECT  MIN(created_at) as last_created, 
            MAX(updated_at) as last_updated  FROM test_results WHERE SampleID = ?");
    
    
    $stmt->bind_param("s",$sampleID);
    $stmt->execute();
    $result = $stmt->get_result();
    $record = $result->fetch_assoc();
    return $record['last_created'];
}


function getdatesamplecompleteed($sampleID){
    global $conn;
    $stmt = $conn->prepare("SELECT  MIN(created_at) as last_created, 
            MAX(updated_at) as last_updated  FROM test_results WHERE SampleID = ?");
    
    
    $stmt->bind_param("s",$sampleID);
    $stmt->execute();
    $result = $stmt->get_result();
    $record = $result->fetch_assoc();
    return $record['last_updated'];
}


function getdatesampleid($sampleID){
    global $conn;
    $stmt = $conn->prepare("SELECT  SampleID,`rollback`  FROM test_results WHERE SampleID = ?");
    $stmt->bind_param("s",$sampleID);
    $stmt->execute();
    $result = $stmt->get_result();
    $record = $result->fetch_assoc();
    $sampleId = $record['SampleID'];
    $rollback = $record['rollback'] ?? null;
    if (!empty($rollback) && $rollback > 0) {
        return $sampleId . ' /' . $rollback . '';
    }
    return $sampleId;
}


function getlabenvironmenr($envID){
    global $conn;
    $stmt = $conn->prepare("SELECT * FROM environmental_parameters sh WHERE sh.param_id = ?");
    $stmt->bind_param("i",$envID);
    $stmt->execute();
    $result = $stmt->get_result();
    $record = $result->fetch_assoc();
     
    return array('temp'=>$record['temperature'],'hum'=>$record['humidity']);
}

function needsPowerNotation($value){
    $value = trim((string)$value);
    if ($value === '' || !is_numeric($value)) {
        return false;
    }
    $digits = preg_replace('/[^0-9]/', '', $value);
    if (abs((float)$value) < 1) {
        $digits = (string)substr($digits, 1);
    }
    return strlen($digits) > 2;
}

function formatCertNumber($value){
    $value = str_replace(',', '', trim((string)$value));
    if (!is_numeric($value) || (float)$value == 0) {
        return $value;
    }
    $f = (float)$value;
    $sign = $f < 0 ? '-' : '';
    $abs = abs($f);
    $exp10 = floor(log10($abs));
    $mant = $abs / pow(10, $exp10 - 1);
    $mantInt = (int)round($mant);
    if ($mantInt >= 100) {
        $mantInt = 10;
        $exp = $exp10;
    } else {
        $exp = $exp10 - 1;
    }
    return $sign . $mantInt . ' × 10<sup>' . $exp . '</sup>';
}

function formatResultNumber($row, $value){
    if (isset($row['Category'], $row['ResultType'])
        && $row['Category'] === 'microbiological'
        && $row['ResultType'] === 'quantitativeField'
        && needsPowerNotation($value)) {
        return formatCertNumber($value);
    }
    return $value;
}

function accreditationSymbol($status){
    $normalizedStatus = strtolower(trim((string)$status));
    $normalizedStatus = str_replace(array(' ', '-'), '_', $normalizedStatus);

    switch ($normalizedStatus) {
        case 'accredited': return '';
        case 'contracted':
        case 'sub_contracted':
        case 'subcontracted': return '~';
        case 'not_accredited':
        default: return '*';
    }
}

function accreditationParameterName($sample){
    $name = htmlspecialchars((string)($sample['ParameterName'] ?? ''), ENT_QUOTES, 'UTF-8');
    $symbol = accreditationSymbol($sample['AccreditationStatus'] ?? 'not_accredited');
    return $name . '<sup style="font-size:7px;">' . $symbol . '</sup>';
}

function validateresults($row){
     $results = array('results' => '', 'standard' => '', 'grade' => '');
     if(isset($row['MRL_Result']) && $row['MRL_Result'] !== null && $row['MRL_Result'] !== ''){
         $unit = trim((string)($row['MRLUnit'] ?? '')) !== '' ? $row['MRLUnit'] : ($row['UnitOfMeasure'] ?? '');
         $results['results'] = formatResultNumber($row, $row['MRL_Result']).' '.$unit;
         $hasMRL = isset($row['MRL']) && $row['MRL'] !== null && trim((string)$row['MRL']) !== '';
         $hasMin = isset($row['MinLimit']) && $row['MinLimit'] !== null && trim((string)$row['MinLimit']) !== '';
         $hasMax = isset($row['MaxLimit']) && $row['MaxLimit'] !== null && trim((string)$row['MaxLimit']) !== '';
         if ($hasMRL) {
             $results['standard'] = $row['MRL'];
             $results['grade'] = ((float)$row['MRL_Result'] < (float)$row['MRL']) ? 'green' : 'red';
         } elseif ($hasMin || $hasMax) {
             $results['standard'] = ($hasMin ? $row['MinLimit'] : '-') . ' - ' . ($hasMax ? $row['MaxLimit'] : '-');
             $results['grade'] = 'green';
             if ($hasMin && (float)$row['MRL_Result'] < (float)$row['MinLimit']) $results['grade'] = 'blue';
             if ($hasMax && (float)$row['MRL_Result'] > (float)$row['MaxLimit']) $results['grade'] = 'red';
         } else {
             $results['standard'] = $row['Limits'] ?? '';
             $results['grade'] = '';
         }
     }
     
     if(isset($row['ResultStatus']) && $row['ResultStatus'] !== null && $row['ResultStatus'] !== ''){
         $results['results'] = $row['ResultStatus'];
         $results['standard'] = '-';
         $results['grade']   ='';
     }
     
     if(isset($row['RangeResult']) && $row['RangeResult'] !== null && $row['RangeResult'] !== ''){
         $results['results']  = formatResultNumber($row, $row['RangeResult']).' '.$row['UnitOfMeasure'];
         $results['standard'] = $row['MinLimit'].' - '.$row['MaxLimit'];
         $results['grade']    = 'green';
         
         if($row['MinLimit']>$row['RangeResult']){
              $results['grade']    = 'blue';
         }
         
         if($row['RangeResult']>$row['MaxLimit']){
              $results['grade']    = 'red';
         }
        
     }
     return $results;
}
 
function TSDescription($sampleid){
  global $conn;
  $stmt = $conn->prepare("SELECT ts.Description
          FROM test_results tr
          JOIN teststandards ts ON ts.StandardID = tr.StandardID
          WHERE tr.SampleID = ?
          ORDER BY tr.resultsID DESC
          LIMIT 1");
  if (!$stmt) {
      return '';
  }
  $stmt->bind_param("s", $sampleid);
  if (!$stmt->execute()) {
      $stmt->close();
      return '';
  }
  $result = $stmt->get_result();
  $record = $result ? $result->fetch_assoc() : null;
  $stmt->close();
  return $record['Description'] ?? '';
}

function sanitizeCoaRichText($html) {
    $html = (string)$html;
    $html = str_replace(array("\r\n", "\r"), "\n", $html);

    // Keep Quill paragraph and line-break structure. Render paragraphs as
    // margin-free blocks so PDF layout does not inherit browser paragraph gaps.
    $html = strip_tags($html, '<sup><sub><b><strong><i><em><u><br><p><div><ul><ol><li><h1><h2>');

    return preg_replace_callback('/<\/?([a-zA-Z0-9]+)(?:\s[^>]*)?>/', function ($m) {
        $tag = strtolower($m[1]);
        $closing = (substr($m[0], 1, 1) === '/');
        $allowed = array('sup','sub','b','strong','i','em','u','br','p','div','ul','ol','li','h1','h2');
        if (!in_array($tag, $allowed, true)) return '';

        if ($tag === 'p') return $closing ? '</div>' : '<div>';
        if ($tag === 'h1' || $tag === 'h2') return $closing ? '</strong><br>' : '<strong>';

        return $closing ? '</' . $tag . '>' : '<' . $tag . '>';
    }, $html);
}

function statementofconformity($sampleID = '') {
    global $conn;
    $sampleID = trim((string)$sampleID);
    if ($sampleID !== '') {
        $stmt = $conn->prepare("SELECT ResultsInterpretation, StatementOfConformity, Notes FROM sample_coa_text
            WHERE SampleID = ? AND HeaderID = (SELECT tr.HeaderID FROM test_results tr
                WHERE tr.SampleID = ? ORDER BY tr.resultsID DESC LIMIT 1) ORDER BY UpdatedAt DESC LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("ss", $sampleID, $sampleID);
            if ($stmt->execute()) {
                $saved = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($saved !== null) return (string)($saved['StatementOfConformity'] ?? '');
            } else {
                $stmt->close();
            }
        }
    }
    $result = $conn->query("SELECT confvalue FROM config WHERE confname='Conformity' LIMIT 1");
    $record = $result ? $result->fetch_assoc() : null;
    return (string)($record['confvalue'] ?? '');
}
function getsignature($sampleID){
    global $conn;
    $sampleID = trim((string)$sampleID);
    $defaultSignaturePath = realpath(__DIR__ . '/../images/icons8-no-image-100.png') ?: (__DIR__ . '/../images/icons8-no-image-100.png');
    $resolveSignaturePath = function ($rawPath) use ($defaultSignaturePath) {
        $rawPath = trim((string)$rawPath); $normalizedPath = str_replace(chr(92), '/', $rawPath); $candidates = [];
        if ($rawPath !== '') {
            if (preg_match('/^[A-Za-z]:\\//', $normalizedPath) || strpos($normalizedPath, '/') === 0) $candidates[] = $rawPath;
            else { $candidates[] = __DIR__ . '/../' . ltrim($normalizedPath, '/'); $candidates[] = __DIR__ . '/' . ltrim($normalizedPath, '/'); }
            $pathPart = parse_url($normalizedPath, PHP_URL_PATH); $fileName = basename((string)($pathPart !== false && $pathPart !== null ? $pathPart : $normalizedPath));
            if ($fileName !== '' && $fileName !== '.' && $fileName !== '..') $candidates[] = dirname(__DIR__) . '/images/' . $fileName;
            if (strpos(ltrim($normalizedPath, '/'), 'images/') === 0) $candidates[] = dirname(__DIR__) . '/' . ltrim($normalizedPath, '/');
        }
        $candidates[] = $defaultSignaturePath;
        foreach ($candidates as $candidate) if ($candidate && is_file($candidate) && is_readable($candidate)) { $resolvedPath = realpath($candidate); return str_replace(chr(92), '/', $resolvedPath !== false ? $resolvedPath : $candidate); }
        return str_replace(chr(92), '/', $defaultSignaturePath);
    };
    $approverID = ''; $reviewers = [];
    if ($sampleID !== '') {
        $stmt = $conn->prepare("SELECT resultsID, reviewedby, approvedby FROM test_results WHERE SampleID = ? ORDER BY resultsID DESC");
        if ($stmt) {
            $stmt->bind_param("s", $sampleID);
            if ($stmt->execute()) {
                $res = $stmt->get_result();
                if ($res) while ($row = $res->fetch_assoc()) {
                    $reviewID = trim((string)($row['reviewedby'] ?? '')); $approveID = trim((string)($row['approvedby'] ?? ''));
                    if ($approverID === '' && $approveID !== '' && $approveID !== '0') $approverID = $approveID;
                    if ($reviewID !== '' && $reviewID !== '0' && !isset($reviewers[$reviewID])) $reviewers[$reviewID] = true;
                }
            }
            $stmt->close();
        }
    }
    $signatoryIDs = [];
    foreach (array_keys($reviewers) as $reviewID) { if (count($signatoryIDs) >= 2) break; if ($reviewID !== $approverID) $signatoryIDs[] = ['user_id'=>$reviewID,'approval_role'=>'Reviewed by']; }
    if ($approverID !== '') $signatoryIDs[] = ['user_id'=>$approverID,'approval_role'=>'Approved by'];
    $signatories = []; $seen = [];
    foreach ($signatoryIDs as $entry) {
        $userID = trim((string)$entry['user_id']); if ($userID === '' || isset($seen[$userID])) continue; $seen[$userID] = true;
        $userStmt = $conn->prepare("SELECT user_id, full_name, user_description, signature_path FROM users WHERE user_id = ? LIMIT 1");
        if (!$userStmt) continue;
        $userStmt->bind_param("s", $userID); $userStmt->execute(); $userRes = $userStmt->get_result(); $user = $userRes ? ($userRes->fetch_assoc() ?: []) : []; $userStmt->close();
        if (!$user) continue;
        $userDescription = trim((string)($user['user_description'] ?? ''));
        $signatories[] = ['user_id'=>$userID,'full_name'=>trim((string)($user['full_name'] ?? '')),'user_description'=>$userDescription,'approval_role'=>$entry['approval_role'],'signature_path'=>$resolveSignaturePath($user['signature_path'] ?? '')];
    }
    return ['signatories'=>$signatories];
}

function buildFooterHtml($wazito, $sampleID = ''){
    $kenhasLogo = str_replace('\\', '/', realpath($_SESSION['KenhasFile']) ?: $_SESSION['KenhasFile']);
    $ilacLogo = str_replace('\\', '/', realpath($_SESSION['ILAC']) ?: $_SESSION['ILAC']);
    $neemaLogo = str_replace('\\', '/', realpath($_SESSION['NeemaFile']) ?: $_SESSION['NeemaFile']);

    $footerImageTag = function ($path, $maxWidth, $maxHeight) {
        $path = (string)$path;
        if ($path === '' || !is_file($path) || !is_readable($path)) {
            return '';
        }
        $dimensions = @getimagesize($path);
        if (!$dimensions || empty($dimensions[0]) || empty($dimensions[1])) {
            return '';
        }
        $scale = min($maxWidth / $dimensions[0], $maxHeight / $dimensions[1]);
        $width = round($dimensions[0] * $scale, 2);
        $height = round($dimensions[1] * $scale, 2);
        $safePath = htmlspecialchars(str_replace('\\', '/', $path), ENT_QUOTES, 'UTF-8');
        return '<img src="' . $safePath . '" width="' . $width . '" height="' . $height . '">';
    };
    $signatoryCells = '';
    $signatoryCount = count($wazito['signatories'] ?? []);
    $cellWidth = $signatoryCount > 0 ? (100 / $signatoryCount) : 100;
    foreach (($wazito['signatories'] ?? []) as $signatory) {
        $signatureImage = $footerImageTag($signatory['signature_path'] ?? '', 28, 18);
        $roleLabel = (($signatory['approval_role'] ?? '') === 'Reviewed by') ? 'Verified by' : 'Approved by';
        $signatoryCells .= '<td style="width:' . $cellWidth . '%; text-align:left; vertical-align:middle;">'
            . '<span style="font-size:8px; font-weight:bold;">' . $roleLabel . '</span><br>'
            . $signatureImage . '<br><span style="font-size:9px; font-weight:bold;">'
            . htmlspecialchars($signatory['full_name'] ?? '', ENT_QUOTES, 'UTF-8')
            . '</span><br><span style="font-size:7px; color:#4a4a4a;">'
            . htmlspecialchars($signatory['user_description'] ?? '', ENT_QUOTES, 'UTF-8')
            . '</span></td>';
    }

    $kenhasImage = $footerImageTag(str_replace('\\', '/', realpath($_SESSION['KenhasFile']) ?: $_SESSION['KenhasFile']), 38, 10);
    $ilacImage = $footerImageTag(str_replace('\\', '/', realpath($_SESSION['ILAC']) ?: $_SESSION['ILAC']), 38, 10);
    $neemaImage = $footerImageTag(str_replace('\\', '/', realpath($_SESSION['NeemaFile']) ?: $_SESSION['NeemaFile']), 38, 10);
    $statement = sanitizeCoaRichText((string)statementofconformity($sampleID));

    $html = '<div style="font-family:montserrat,sans-serif; color:#111; font-size:7px;">
      <table style="width:100%; border-collapse:collapse;" cellpadding="2" cellspacing="0">
        <tr>' . $signatoryCells . '</tr>
        <tr>
          <td colspan="3" style="border:1px solid #9eacb5; font-size:6px; text-align:center; vertical-align:middle;">
            <span style="font-size:7px; font-weight:bold;">Statement of Conformity</span><br>' . $statement . '
          </td>
        </tr>
        <tr>
          <td style="width:33.33%; border-left:1px solid #9eacb5; border-right:1px solid #9eacb5; text-align:center;">' . $kenhasImage . '</td>
          <td style="width:33.33%; border-right:1px solid #9eacb5; text-align:center;">' . $ilacImage . '</td>
          <td style="width:33.33%; border-right:1px solid #9eacb5; text-align:center;">' . $neemaImage . '</td>
        </tr>
        <tr>
          <td colspan="2" style="border-left:1px solid #9eacb5; border-bottom:1px solid #9eacb5; font-size:6px; text-align:left; color:#2f2f2f;">
            Lab Works East Africa Ltd is an ISO/IEC 17025:2017 Accredited Testing Laboratory (KENAS/TL/57)
          </td>
          <td style="border-right:1px solid #9eacb5; border-bottom:1px solid #9eacb5; font-size:6px; text-align:right; color:#2f2f2f;">
            Lab Works East Africa Ltd is NEMA gazetted no 47
          </td>
        </tr>

      </table></div>';

    return $html;
}

function TSamplePicture( $sampleID) {
    global $conn;
    // Default image path
    $defaultImage = '../uploads/icons8-no-image-100.png';
    
    // Query to get the sample file key
    $query = "SELECT SampleFileKey FROM sample_tests WHERE SampleID = ?";
    
    // Prepare the statement
    $stmt = $conn->prepare($query);
    if (!$stmt) {
        return json_encode(['success' => false, 'message' => 'Statement preparation failed: ' . $conn->error]);
    }
    
    // Bind parameters
    $stmt->bind_param("s", $sampleID);
    
    // Execute the query
    $stmt->execute();
    if ($stmt->error) {
        return json_encode(['success' => false, 'message' => 'Statement execution failed: ' . $stmt->error]);
    }
    
    // Fetch the results
    $result = $stmt->get_result();
    $sampleFileKey = $defaultImage; // Initialize with default image
    
    if ($row = $result->fetch_assoc()) {
        $fileKey = trim($row['SampleFileKey']);
        if (file_exists($fileKey)) {
            $sampleFileKey = $fileKey;
        }
    }
    
    // Close the statement
    $stmt->close();
    
    // Return the file path
    return $sampleFileKey;
}




