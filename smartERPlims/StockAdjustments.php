<?php
include('includes/session.inc');
include('includes/SQL_CommonFunctions.inc');
include('includes/StockAdjustmentEngine.inc');

if (isset($_GET['download_inventory_csv'])) {
    $exportCategory = isset($_GET['category']) ? trim((string)$_GET['category']) : '';
    $exportSql = "SELECT sm.itemcode,sm.descrip,sm.barcode,sm.category,sc.categorydescription
        FROM stockmaster sm
        LEFT JOIN stockcategory sc ON sc.categoryid=sm.category
        WHERE COALESCE(sm.inactive,0)=0 AND COALESCE(sm.isstock_2,0)=1 AND COALESCE(sm.isstock_3,0)=0
          AND (sm.labid IS NULL OR TRIM(CAST(sm.labid AS CHAR)) = '')
          AND COALESCE(sm.is_test_parameter,0)=0 AND COALESCE(sm.is_standard_method,0)=0
          AND NOT EXISTS (SELECT 1 FROM productionunit pu WHERE pu.itemcode=sm.itemcode)";
    if ($exportCategory !== '') {
        $exportSql .= " AND sm.category='".sa_escape($exportCategory)."'";
    }
    $exportSql .= " ORDER BY sm.descrip,sm.itemcode";
    $exportResult = DB_query($exportSql, $db);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="stock-adjustment-inventory.csv"');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
    $out = fopen('php://output', 'w');
    // UTF-8 BOM helps Excel open the CSV with the correct character encoding.
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, array('Stock Description','Stock Code','Barcode','Category','Store','Counted Quantity','Adjustment Type','Reason'));
    while ($exportItem = DB_fetch_array($exportResult)) {
        fputcsv($out, array(
            $exportItem['descrip'],
            $exportItem['itemcode'],
            isset($exportItem['barcode']) ? $exportItem['barcode'] : '',
            isset($exportItem['categorydescription']) ? $exportItem['categorydescription'] : '',
            '',
            '',
            '',
            ''
        ));
    }
    fclose($out);
    exit;
}

function sa_h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function sa_normalize_description($v) { return mb_strtolower(trim((string)$v), 'UTF-8'); }
function sa_find_import_item($description, $itemCode, $barcode) {
    global $db;
    $description = trim((string)$description);
    $itemCode = trim((string)$itemCode);
    $barcode = trim((string)$barcode);
    if ($itemCode !== '') {
        $r = DB_query("SELECT itemcode,descrip FROM stockmaster
            WHERE itemcode='".sa_escape($itemCode)."' AND COALESCE(inactive,0)=0
              AND COALESCE(isstock_2,0)=1 AND COALESCE(isstock_3,0)=0
              AND (labid IS NULL OR TRIM(CAST(labid AS CHAR)) = '')
              AND COALESCE(is_test_parameter,0)=0 AND COALESCE(is_standard_method,0)=0
              AND NOT EXISTS (SELECT 1 FROM productionunit pu WHERE pu.itemcode=stockmaster.itemcode)
            LIMIT 2", $db);
        if (DB_num_rows($r) !== 1) return array('status'=>'ambiguous-code','itemcode'=>'','matches'=>array());
        $row = DB_fetch_array($r);
        if (!$row || sa_normalize_description($row['descrip']) !== sa_normalize_description($description)) {
            return array('status'=>'invalid-code','itemcode'=>'','matches'=>array());
        }
        return array('status'=>'matched','itemcode'=>$row['itemcode'],'matches'=>array($row));
    }
    if ($barcode !== '') {
        $r = DB_query("SELECT itemcode,descrip FROM stockmaster
            WHERE barcode='".sa_escape($barcode)."' AND COALESCE(inactive,0)=0
              AND COALESCE(isstock_2,0)=1 AND COALESCE(isstock_3,0)=0
              AND NOT EXISTS (SELECT 1 FROM productionunit pu WHERE pu.itemcode=stockmaster.itemcode)
            LIMIT 2", $db);
        $matches = array();
        while ($row=DB_fetch_array($r)) $matches[]=$row;
        if (count($matches) === 1) {
            if (sa_normalize_description($matches[0]['descrip']) !== sa_normalize_description($description)) return array('status'=>'invalid-barcode','itemcode'=>'','matches'=>$matches);
            return array('status'=>'matched','itemcode'=>$matches[0]['itemcode'],'matches'=>$matches);
        }
        if (count($matches) > 1) return array('status'=>'ambiguous','itemcode'=>'','matches'=>$matches);
    }
    $r = DB_query("SELECT itemcode,descrip FROM stockmaster
        WHERE LOWER(TRIM(descrip))='".sa_escape(sa_normalize_description($description))."'
          AND COALESCE(inactive,0)=0 AND COALESCE(isstock_2,0)=1 AND COALESCE(isstock_3,0)=0
          AND (labid IS NULL OR TRIM(CAST(labid AS CHAR)) = '')
          AND COALESCE(is_test_parameter,0)=0 AND COALESCE(is_standard_method,0)=0
          AND NOT EXISTS (SELECT 1 FROM productionunit pu WHERE pu.itemcode=stockmaster.itemcode)
        ORDER BY itemcode", $db);
    $matches = array();
    while ($row=DB_fetch_array($r)) $matches[]=$row;
    if (count($matches) === 1) return array('status'=>'matched','itemcode'=>$matches[0]['itemcode'],'matches'=>$matches);
    if (count($matches) > 1) return array('status'=>'ambiguous','itemcode'=>'','matches'=>$matches);
    return array('status'=>'unmatched','itemcode'=>'','matches'=>array());
}
function sa_adjustment_type($v) {
    $v = mb_strtolower(trim((string)$v), 'UTF-8');
    $v = str_replace(array('-', '_'), ' ', $v);
    if ($v === 'value neutral' || $v === 'quantity only' || $v === 'value neutral correction') return 'value_neutral';
    if ($v === 'quantity and value' || $v === 'quantity value' || $v === 'financial') return 'quantity_value';
    return '';
}

function sa_read_xlsx_rows($filePath) {
    if (!class_exists('ZipArchive') || !function_exists('simplexml_load_string')) {
        throw new Exception('PHP ZipArchive and SimpleXML extensions are required to read XLSX files.');
    }
    $zip = new ZipArchive();
    if ($zip->open($filePath) !== true) throw new Exception('The XLSX file is not a valid Excel workbook.');
    $totalUncompressed = 0;
    for ($i=0; $i<$zip->numFiles; $i++) {
        $stat = $zip->statIndex($i);
        $totalUncompressed += isset($stat['size']) ? (int)$stat['size'] : 0;
        if ($totalUncompressed > 25000000) {
            $zip->close();
            throw new Exception('The Excel workbook expands beyond the 25 MB import safety limit.');
        }
    }
    $mainNs = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    $officeRelNs = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    $packageRelNs = 'http://schemas.openxmlformats.org/package/2006/relationships';
    $workbookXml = $zip->getFromName('xl/workbook.xml');
    $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');
    if ($workbookXml === false || $relsXml === false) {
        $zip->close();
        throw new Exception('The XLSX workbook is missing its workbook metadata.');
    }
    $workbook = simplexml_load_string($workbookXml, 'SimpleXMLElement', LIBXML_NONET);
    $rels = simplexml_load_string($relsXml, 'SimpleXMLElement', LIBXML_NONET);
    if (!$workbook || !$rels) {
        $zip->close();
        throw new Exception('The XLSX workbook metadata could not be parsed.');
    }
    $workbookMain = $workbook->children($mainNs);
    $sheets = $workbookMain->sheets->sheet;
    if (!isset($sheets[0])) {
        $zip->close();
        throw new Exception('The Excel workbook does not contain a worksheet.');
    }
    $sheetRid = (string)$sheets[0]->attributes($officeRelNs)['id'];
    $relsMain = $rels->children($packageRelNs);
    $sheetTarget = '';
    foreach ($relsMain->Relationship as $relationship) {
        if ((string)$relationship['Id'] === $sheetRid) {
            $sheetTarget = (string)$relationship['Target'];
            break;
        }
    }
    $sheetTarget = ltrim($sheetTarget, '/');
    if ($sheetTarget !== '' && strpos($sheetTarget, 'xl/') !== 0) $sheetTarget = 'xl/'.$sheetTarget;
    if ($sheetTarget === '' || strpos($sheetTarget, '..') !== false) {
        $zip->close();
        throw new Exception('The first worksheet reference is invalid.');
    }
    $sheetXml = $zip->getFromName($sheetTarget);
    if ($sheetXml === false) {
        $zip->close();
        throw new Exception('The first worksheet could not be found in the workbook.');
    }
    $sharedStrings = array();
    $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
    if ($sharedXml !== false) {
        $sharedDoc = simplexml_load_string($sharedXml, 'SimpleXMLElement', LIBXML_NONET);
        if (!$sharedDoc) {
            $zip->close();
            throw new Exception('The Excel shared-string table could not be parsed.');
        }
        $sharedMain = $sharedDoc->children($mainNs);
        foreach ($sharedMain->si as $sharedItem) {
            $itemMain = $sharedItem->children($mainNs);
            $textValue = '';
            if (isset($itemMain->t)) {
                $textValue = (string)$itemMain->t;
            } else {
                foreach ($itemMain->r as $run) {
                    $runMain = $run->children($mainNs);
                    $textValue .= isset($runMain->t) ? (string)$runMain->t : '';
                }
            }
            $sharedStrings[] = $textValue;
        }
    }
    $sheetDoc = simplexml_load_string($sheetXml, 'SimpleXMLElement', LIBXML_NONET);
    if (!$sheetDoc) {
        $zip->close();
        throw new Exception('The first worksheet XML could not be parsed.');
    }
    $sheetMain = $sheetDoc->children($mainNs);
    $records = array();
    $rowCount = 0;
    foreach ($sheetMain->sheetData->row as $sheetRow) {
        $rowCount++;
        if ($rowCount > 10001) {
            $zip->close();
            throw new Exception('The Excel import is limited to 10,000 data rows.');
        }
        $rowMain = $sheetRow->children($mainNs);
        $cells = array();
        $maxColumn = -1;
        foreach ($rowMain->c as $cell) {
            $reference = (string)$cell['r'];
            if (!preg_match('/^([A-Z]+)[0-9]+$/i', $reference, $columnMatch)) continue;
            $columnIndex = 0;
            $letters = strtoupper($columnMatch[1]);
            for ($letterIndex=0; $letterIndex<strlen($letters); $letterIndex++) {
                $columnIndex = ($columnIndex * 26) + (ord($letters[$letterIndex]) - 64);
            }
            $columnIndex--;
            if ($columnIndex > 99) {
                $zip->close();
                throw new Exception('The Excel import is limited to 100 columns.');
            }
            $cellMain = $cell->children($mainNs);
            $cellType = (string)$cell['t'];
            $value = isset($cellMain->v) ? (string)$cellMain->v : '';
            if ($cellType === 's' && $value !== '') {
                $sharedIndex = (int)$value;
                $value = isset($sharedStrings[$sharedIndex]) ? $sharedStrings[$sharedIndex] : '';
            } elseif ($cellType === 'inlineStr' && isset($cellMain->is)) {
                $inlineMain = $cellMain->is->children($mainNs);
                $value = isset($inlineMain->t) ? (string)$inlineMain->t : '';
                if ($value === '') {
                    foreach ($inlineMain->r as $run) {
                        $runMain = $run->children($mainNs);
                        $value .= isset($runMain->t) ? (string)$runMain->t : '';
                    }
                }
            }
            $cells[$columnIndex] = $value;
            if ($columnIndex > $maxColumn) $maxColumn = $columnIndex;
        }
        $rowValues = array();
        for ($column=0; $column<=$maxColumn; $column++) {
            $rowValues[] = isset($cells[$column]) ? $cells[$column] : '';
        }
        $records[] = $rowValues;
    }
    $zip->close();
    return $records;
}

$Title = _('Stock Adjustments');
include('includes/header.inc');
$stores = array();
$storeResult = DB_query("SELECT code,Storename FROM stores ORDER BY Storename", $db);
while ($storeRow=DB_fetch_array($storeResult)) $stores[]=$storeRow;
$categories = array();
$categoryResult = DB_query("SELECT categoryid,categorydescription FROM stockcategory ORDER BY categorydescription", $db);
while ($categoryRow=DB_fetch_array($categoryResult)) $categories[]=$categoryRow;
$items = array();
$itemResult = DB_query("SELECT sm.itemcode,sm.descrip,sm.category,sc.categorydescription FROM stockmaster sm
    LEFT JOIN stockcategory sc ON sc.categoryid=sm.category
    WHERE COALESCE(sm.inactive,0)=0 AND COALESCE(sm.isstock_2,0)=1 AND COALESCE(sm.isstock_3,0)=0
      AND (sm.labid IS NULL OR TRIM(CAST(sm.labid AS CHAR)) = '')
      AND COALESCE(sm.is_test_parameter,0)=0 AND COALESCE(sm.is_standard_method,0)=0
      AND NOT EXISTS (SELECT 1 FROM productionunit pu WHERE pu.itemcode=sm.itemcode)
    ORDER BY sm.descrip,sm.itemcode", $db);
while ($itemRow=DB_fetch_array($itemResult)) $items[]=$itemRow;

$message = '';
$messageType = 'info';
$previewRows = array();
$dateValue = isset($_POST['adjustment_date']) ? $_POST['adjustment_date'] : date($_SESSION['DefaultDateFormat']);

$fifoColumnCheck = DB_query("SHOW COLUMNS FROM stockregister LIKE 'store_code'", $db);
$fifoStoreColumnReady = DB_num_rows($fifoColumnCheck) > 0;
$expiryColumnCheck = DB_query("SHOW COLUMNS FROM stockregister LIKE 'expiry_date'", $db);
$fifoExpiryColumnReady = DB_num_rows($expiryColumnCheck) > 0;
$auditTableReady = DB_Find_Table('stockadjustment_audit') == 1;

if (isset($_POST['post_manual']) || isset($_POST['post_import']) || isset($_POST['preview_import']) || isset($_POST['refresh_balance'])) {
    if (!isset($_POST['FormID']) || !isset($_SESSION['FormID']) ||
        !hash_equals((string)$_SESSION['FormID'], (string)$_POST['FormID'])) {
        $message = 'Your session validation has expired. Reload this page and try again.';
        $messageType = 'error';
    } elseif ((isset($_POST['post_manual']) || isset($_POST['post_import'])) && (!$fifoStoreColumnReady || !$fifoExpiryColumnReady || !$auditTableReady)) {
        $message = !$fifoStoreColumnReady
            ? 'Store-scoped FIFO is not installed. Apply smartERPlims/sql/upgrade_store_scoped_fifo.sql before posting adjustments.'
            : (!$fifoExpiryColumnReady
                ? 'FIFO expiry tracking is not installed. Apply smartERPlims/migration/add_expiry_tracking.sql before posting adjustments.'
                : 'The stock adjustment audit table is missing. Apply smartERPlims/sql/upgrade_stock_adjustment_audit.sql before posting adjustments.');
        $messageType = 'error';
    } elseif (isset($_POST['post_manual'])) {
        try {
            $row = array(
                'itemcode'=>isset($_POST['itemcode']) ? trim($_POST['itemcode']) : '',
                'store'=>isset($_POST['store']) ? trim($_POST['store']) : '',
                'quantity'=>isset($_POST['counted_quantity']) ? (float)$_POST['counted_quantity'] : -1,
                'type'=>isset($_POST['adjustment_type']) ? $_POST['adjustment_type'] : '',
                'reason'=>isset($_POST['reason']) ? trim($_POST['reason']) : ''
            );
            $result = sa_post_batch(array($row), $dateValue);
            $message = (!empty($result[0]['noop']))
                ? 'No adjustment was necessary. The counted quantity already matches the ledger balance.'
                : 'Adjustment '.$result[0]['document'].' posted. Quantity: '.number_format($result[0]['before_qty'],4).' → '.number_format($result[0]['after_qty'],4).'. Inventory value change: '.number_format($result[0]['gl_value'],2).'.';
            $messageType = 'success';
        } catch (Exception $e) {
            $message = $e->getMessage();
            $messageType = 'error';
        }
    } elseif (isset($_POST['preview_import'])) {
        if (!isset($_FILES['adjustment_file']) || $_FILES['adjustment_file']['error'] !== UPLOAD_ERR_OK) {
            $message = 'Select a valid XLSX workbook or CSV file.';
            $messageType = 'error';
        } else {
            $extension = strtolower(pathinfo($_FILES['adjustment_file']['name'], PATHINFO_EXTENSION));
            $records = array();
            $readError = '';
            if ((int)$_FILES['adjustment_file']['size'] > 10000000) {
                $readError = 'The uploaded file exceeds the 10 MB limit.';
            } elseif ($extension === 'csv') {
                $fh = fopen($_FILES['adjustment_file']['tmp_name'], 'r');
                if ($fh) {
                    while (($record=fgetcsv($fh)) !== false) $records[]=$record;
                    fclose($fh);
                } else {
                    $readError = 'The uploaded CSV file could not be read.';
                }
            } elseif ($extension === 'xlsx') {
                try {
                    $records = sa_read_xlsx_rows($_FILES['adjustment_file']['tmp_name']);
                } catch (Exception $excelError) {
                    $readError = $excelError->getMessage();
                }
            } else {
                $readError = 'Unsupported file type. Upload an XLSX workbook or CSV file. Save legacy XLS workbooks as XLSX first.';
            }
            if ($readError !== '') {
                $message = $readError;
                $messageType = 'error';
            } else {
                $headers = count($records) ? array_shift($records) : array();
                $headerMap = array();
                if (is_array($headers)) {
                    foreach ($headers as $i=>$header) $headerMap[mb_strtolower(trim((string)$header),'UTF-8')] = $i;
                }
                $required = array('stock description','store','counted quantity','adjustment type','reason');
                $missing = array();
                foreach ($required as $key) if (!isset($headerMap[$key])) $missing[]=$key;
                if (count($missing)) {
                    $message = 'The workbook is missing required columns: '.implode(', ', $missing).'.';
                    $messageType = 'error';
                } else {
                    $line = 1;
                    foreach ($records as $values) {
                        $line++;
                        if ($line > 10001) {
                            $message = 'The import is limited to 10,000 adjustment rows.';
                            $messageType = 'error';
                            $previewRows = array();
                            break;
                        }
                        if (!is_array($values) || count(array_filter($values, function($v){ return trim((string)$v) !== ''; })) === 0) continue;
                        $get = function($name) use ($headerMap,$values) {
                            return isset($headerMap[$name],$values[$headerMap[$name]]) ? trim((string)$values[$headerMap[$name]]) : '';
                        };
                        $description = $get('stock description');
                        $store = $get('store');
                        $quantityText = str_replace(',', '', $get('counted quantity'));
                        $type = sa_adjustment_type($get('adjustment type'));
                        $reason = $get('reason');
                        $quantityValid = ($quantityText !== '' && is_numeric($quantityText) && (float)$quantityText >= 0);
                        $match = sa_find_import_item($description, $get('stock code'), $get('barcode'));
                        $storeCheck = DB_query("SELECT code FROM stores WHERE code='".sa_escape($store)."' LIMIT 1", $db);
                        $validStore = (bool)DB_fetch_row($storeCheck);
                        $rowStatus = 'Ready';
                        if ($description === '' || !$quantityValid || $type === '' || $reason === '' || !$validStore) $rowStatus = 'Invalid row';
                        elseif ($match['status'] !== 'matched') $rowStatus = $match['status'];
                        $previewRows[] = array('line'=>$line,'description'=>$description,'itemcode'=>$match['itemcode'],
                            'store'=>$store,'quantity'=>$quantityValid?(float)$quantityText:0,'type'=>$type,
                            'reason'=>$reason,'status'=>$rowStatus,'matches'=>$match['matches']);
                    }
                    if (!count($previewRows)) {
                        $message = 'The workbook contains no adjustment rows.';
                        $messageType = 'error';
                    } else {
                        $message = 'Import preview loaded. Resolve ambiguous or unmatched items. Correct invalid rows in the worksheet and upload it again before posting.';
                        $messageType = 'info';
                    }
                }
            }
            }
        }
    } elseif (isset($_POST['post_import'])) {
        $raw = isset($_POST['import_rows']) ? json_decode($_POST['import_rows'], true) : false;
        $resolutions = isset($_POST['resolve_item']) && is_array($_POST['resolve_item']) ? $_POST['resolve_item'] : array();
        if (!is_array($raw) || !count($raw)) {
            $message = 'The import preview has expired. Upload the file again.';
            $messageType = 'error';
        } else {
            $batch = array();
            $validationError = '';
            foreach ($raw as $i=>$entry) {
                $itemcode = isset($resolutions[$i]) && trim($resolutions[$i]) !== '' ? trim($resolutions[$i]) : (isset($entry['itemcode']) ? $entry['itemcode'] : '');
                $match = sa_find_import_item($entry['description'], $itemcode, '');
                if ($match['status'] !== 'matched') {
                    $validationError = 'Import row '.(int)$entry['line'].': select a valid stock item whose description matches the uploaded description.';
                    break;
                }
                if (!isset($entry['status']) || $entry['status'] === 'Invalid row' ||
                    !isset($entry['quantity'],$entry['type'],$entry['reason'],$entry['store']) ||
                    !is_numeric($entry['quantity']) || (float)$entry['quantity'] < 0 ||
                    !in_array($entry['type'],array('value_neutral','quantity_value'),true) ||
                    trim($entry['reason']) === '') {
                    $validationError = 'CSV line '.(int)$entry['line'].' contains invalid data. Correct the worksheet and upload it again.';
                    break;
                }
                $batch[] = array('itemcode'=>$match['itemcode'],'store'=>$entry['store'],
                    'quantity'=>(float)$entry['quantity'],'type'=>$entry['type'],'reason'=>$entry['reason']);
            }
            if ($validationError !== '') {
                $message = $validationError;
                $messageType = 'error';
            } else {
                try {
                    $posted = sa_post_batch($batch, $dateValue);
                    $count = 0;
                    foreach ($posted as $one) if (empty($one['noop'])) $count++;
                    $message = $count.' stock adjustment row(s) posted in one transaction. No-op rows: '.(count($posted)-$count).'.';
                    $messageType = 'success';
                } catch (Exception $e) {
                    $message = 'Import was not posted. '.$e->getMessage();
                    $messageType = 'error';
                }
            }
        }
    }

echo '<div class="container-fluid sa-page">';
echo '<div class="sa-heading"><div><h2>Stock Adjustments</h2><p>Correct physical quantities by store, with valuation and posting controls.</p></div>';
echo '<a class="btn btn-default" id="sa_download_inventory_csv" href="'.sa_h($_SERVER['PHP_SELF']).'?download_inventory_csv=1">Download CSV template</a></div>';
if ($message !== '') echo '<div class="alert alert-'.($messageType==='success'?'success':($messageType==='error'?'danger':'info')).'">'.sa_h($message).'</div>';

?>
<script>
var saStockItems = <?php echo json_encode($items, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
function saUpdateInventoryCsvLink() {
    var categorySelect = document.getElementById('sa_category_filter');
    var downloadLink = document.getElementById('sa_download_inventory_csv');
    if (!categorySelect || !downloadLink) return;
    var url = downloadLink.href.split('?')[0] + '?download_inventory_csv=1';
    if (categorySelect.value !== '') url += '&category=' + encodeURIComponent(categorySelect.value);
    downloadLink.href = url;
}
function saFilterStockCategories() {
    var category = document.getElementById('sa_category_filter').value;
    saUpdateInventoryCsvLink();
    var list = document.getElementById('sa_stock_items');
    var items = saStockItems;
    list.innerHTML = '';
    items.forEach(function(item) {
        if (category !== '' && String(item.category) !== category) return;
        var option = document.createElement('option');
        option.value = item.descrip + ' — ' + item.itemcode;
        option.setAttribute('data-code', item.itemcode);
        list.appendChild(option);
    });
    var search = document.getElementById('sa_item_search');
    var selected = document.getElementById('sa_itemcode').value;
    if (selected) {
        var exists = items.some(function(item) { return item.itemcode === selected && (category === '' || String(item.category) === category); });
        if (!exists) { search.value = ''; document.getElementById('sa_itemcode').value = ''; }
    }
}
function saSelectStockItem(input) {
    var list = document.getElementById("sa_stock_items");
    var code = "";
    for (var i = 0; i < list.options.length; i++) {
        if (list.options[i].value === input.value) {
            code = list.options[i].getAttribute("data-code") || "";
            break;
        }
    }
    document.getElementById("sa_itemcode").value = code;
    if (code) input.form.submit();
}
</script>
<?php

echo '<style>
.sa-page{padding:12px 18px}.sa-heading{display:flex;justify-content:space-between;align-items:center;gap:16px;margin:12px 0 22px}.sa-heading h2{margin:0 0 5px;font-weight:600}.sa-heading p{margin:0;color:#687386}.sa-panel{background:#fff;border:1px solid #dfe4ea;border-radius:9px;padding:20px;margin-bottom:20px;box-shadow:0 2px 7px rgba(20,35,55,.04)}.sa-panel h3{font-size:17px;font-weight:600;margin:0 0 17px}.sa-grid{display:grid;grid-template-columns:repeat(3,minmax(180px,1fr));gap:15px}.sa-field label{display:block;font-weight:600;margin-bottom:6px}.sa-field input,.sa-field select{width:100%;min-height:38px;border:1px solid #cbd3dd;border-radius:5px;padding:7px 9px}.sa-field-full{grid-column:1/-1}.sa-help{font-size:12px;color:#6b7280;margin-top:5px}.sa-preview{font-size:12px}.sa-status{font-weight:600}.sa-table-wrap{overflow-x:auto}.sa-table-wrap table{min-width:760px}.sa-actions{display:flex;gap:8px;align-items:center;margin-top:16px}.sa-kpis{display:flex;gap:12px;flex-wrap:wrap;margin:12px 0}.sa-kpi{background:#f5f7fa;border-radius:6px;padding:10px 14px}.sa-kpi strong{display:block;font-size:16px}@media(max-width:800px){.sa-grid{grid-template-columns:1fr}.sa-heading{align-items:flex-start;flex-direction:column}}
</style>';

echo '<section class="sa-panel"><h3>Manual adjustment</h3>';
echo '<form method="post" action="'.sa_h($_SERVER['PHP_SELF']).'"><input type="hidden" name="FormID" value="'.sa_h($_SESSION['FormID']).'">';
echo '<div class="sa-grid"><input type="hidden" name="refresh_balance" value="1">';
$selectedItem = isset($_POST['itemcode']) ? trim($_POST['itemcode']) : (isset($_GET['StockID']) ? trim((string)$_GET['StockID']) : '');
$selectedStore = isset($_POST['store']) ? trim($_POST['store']) : '';
$selectedItemLabel = '';
foreach ($items as $item) {
    if ($selectedItem === $item['itemcode']) {
        $selectedItemLabel = $item['descrip'].' — '.$item['itemcode'];
        break;
    }
}
echo '<div class="sa-field"><label>Filter by category</label><select id="sa_category_filter" name="category_filter" onchange="saFilterStockCategories()"><option value="">All categories</option>';
$selectedCategory = isset($_POST['category_filter']) ? trim($_POST['category_filter']) : '';
foreach ($categories as $category) echo '<option value="'.sa_h($category['categoryid']).'" '.($selectedCategory===(string)$category['categoryid']?'selected':'').'>'.sa_h($category['categorydescription']).'</option>';
echo '</select><div class="sa-help">Choose a category to narrow the stock item selector.</div></div>';
echo '<div class="sa-field"><label>Search stock item</label><input type="text" id="sa_item_search" list="sa_stock_items" autocomplete="off" value="'.sa_h($selectedItemLabel).'" placeholder="Type stock description or code" onchange="saSelectStockItem(this)" required>';
echo '<datalist id="sa_stock_items">';
foreach ($items as $item) echo '<option value="'.sa_h($item['descrip'].' — '.$item['itemcode']).'" data-code="'.sa_h($item['itemcode']).'"></option>';
echo '</datalist><input type="hidden" name="itemcode" id="sa_itemcode" value="'.sa_h($selectedItem).'"></div>';
echo '<div class="sa-field"><label>Store</label><select name="store" required onchange="this.form.submit()"><option value="">Select store</option>';
foreach ($stores as $store) echo '<option value="'.sa_h($store['code']).'" '.($selectedStore===$store['code']?'selected':'').'>'.sa_h($store['Storename']).' ('.sa_h($store['code']).')</option>';
echo '</select></div>';
echo '<div class="sa-field"><label>Adjustment date</label><input type="text" name="adjustment_date" class="date" readonly value="'.sa_h($dateValue).'"></div>';
echo '<div class="sa-field"><label>Counted quantity (loose/base units)</label><input type="number" name="counted_quantity" min="0" step="0.0001" required></div>';
echo '<div class="sa-field"><label>Adjustment method</label><select name="adjustment_type" required><option value="value_neutral">Quantity-only / value-neutral</option><option value="quantity_value">Quantity and value (GL variance)</option></select><div class="sa-help">Value-neutral keeps the store inventory carrying value unchanged and recalculates unit cost.</div></div>';
echo '<div class="sa-field"><label>Reason</label><input type="text" name="reason" maxlength="255" required placeholder="Explain why the count is being corrected"></div>';
echo '</div><script>saFilterStockCategories();</script>';
if ($selectedItem !== '' && $selectedStore !== '' && $fifoStoreColumnReady) {
    $balanceResult = DB_query("SELECT COALESCE(SUM(COALESCE(fulqty,0)*COALESCE(PartPerUnit,1)+COALESCE(loosqty,0)),0) AS qty FROM stockledger WHERE itemcode='".sa_escape($selectedItem)."' AND store='".sa_escape($selectedStore)."'", $db);
    $balanceRow = DB_fetch_array($balanceResult);
    $valueResult = DB_query("SELECT COALESCE(SUM((COALESCE(StockIn,0)-COALESCE(StockOut,0))*COALESCE(cost,0)),0) AS value FROM stockregister WHERE itemcode='".sa_escape($selectedItem)."' AND store_code='".sa_escape($selectedStore)."' AND (COALESCE(StockIn,0)-COALESCE(StockOut,0))>0", $db);
    $valueRow = DB_fetch_array($valueResult);
    echo '<div class="sa-kpis"><div class="sa-kpi"><span>Current store quantity</span><strong>'.number_format((float)$balanceRow['qty'],4).'</strong></div><div class="sa-kpi"><span>Current FIFO carrying value</span><strong>'.number_format((float)$valueRow['value'],2).'</strong></div></div>';
}
echo '<div class="sa-actions"><button type="submit" name="post_manual" class="btn btn-primary">Review and post adjustment</button></div></form></section>';

echo '<section class="sa-panel"><h3>Import stock count from Excel</h3><p>Upload an .xlsx or CSV worksheet. Internal stock codes are optional; unique exact descriptions are matched automatically. Duplicate and unknown descriptions must be resolved manually. Upload never posts stock.</p>';
echo '<form method="post" enctype="multipart/form-data"><input type="hidden" name="FormID" value="'.sa_h($_SESSION['FormID']).'"><div class="sa-grid">';
echo '<div class="sa-field"><label>Adjustment date</label><input type="text" name="adjustment_date" class="date" readonly value="'.sa_h($dateValue).'"></div>';
echo '<div class="sa-field sa-field-full"><label>Excel workbook or CSV file</label><input type="file" name="adjustment_file" accept=".csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required><div class="sa-help">Required columns: Stock Description, Store, Counted Quantity, Adjustment Type, Reason. Optional: Stock Code, Barcode.</div></div>';
echo '</div><div class="sa-actions"><button type="submit" name="preview_import" class="btn btn-default">Upload and validate</button></div></form></section>';

if (count($previewRows)) {
    echo '<section class="sa-panel"><h3>Import validation preview</h3><form method="post"><input type="hidden" name="FormID" value="'.sa_h($_SESSION['FormID']).'"><input type="hidden" name="adjustment_date" value="'.sa_h($dateValue).'">';
    echo '<input type="hidden" name="import_rows" value="'.sa_h(json_encode($previewRows)).'"><div class="sa-table-wrap"><table class="table table-bordered table-striped"><thead><tr><th>CSV line</th><th>Description</th><th>Matched stock item</th><th>Store</th><th>Counted</th><th>Method</th><th>Reason</th><th>Status</th></tr></thead><tbody>';
    foreach ($previewRows as $i=>$row) {
        echo '<tr><td>'.(int)$row['line'].'</td><td>'.sa_h($row['description']).'</td><td>';
        if ($row['itemcode'] !== '') echo sa_h($row['itemcode']);
        else {
            echo '<select name="resolve_item['.(int)$i.']"><option value="">Resolve stock item</option>';
            foreach ($items as $item) echo '<option value="'.sa_h($item['itemcode']).'">'.sa_h($item['descrip']).' — '.sa_h($item['itemcode']).'</option>';
            echo '</select>';
        }
        echo '</td><td>'.sa_h($row['store']).'</td><td>'.number_format((float)$row['quantity'],4).'</td><td>'.sa_h($row['type']).'</td><td>'.sa_h($row['reason']).'</td><td class="sa-status">'.sa_h($row['status']).'</td></tr>';
    }
    echo '</tbody></table></div><div class="sa-actions"><button type="submit" name="post_import" class="btn btn-primary">Confirm and post all rows</button><span class="sa-help">All rows post in one database transaction. If any row fails, the entire import rolls back.</span></div></form></section>';
}

echo '<section class="sa-panel"><h3>Recent stock adjustment audit</h3><div class="sa-table-wrap"><table class="table table-striped table-bordered"><thead><tr><th>Document</th><th>Date/time</th><th>Item</th><th>Store</th><th>Method</th><th>Before qty</th><th>Counted qty</th><th>Qty change</th><th>Value before</th><th>Value after</th><th>Posted by</th></tr></thead><tbody>';
$auditCount=0;
if ($auditTableReady) {
$auditResult = DB_query("SELECT document_no,created_at,itemcode,description,store_code,adjustment_type,
    quantity_before,counted_quantity,quantity_delta,value_before,value_after,created_by
    FROM stockadjustment_audit ORDER BY audit_id DESC LIMIT 50", $db);
while ($a=DB_fetch_array($auditResult)) {
    $auditCount++;
    echo '<tr><td>'.sa_h($a['document_no']).'</td><td>'.sa_h($a['created_at']).'</td><td>'.sa_h($a['description']).' ('.sa_h($a['itemcode']).')</td><td>'.sa_h($a['store_code']).'</td><td>'.($a['adjustment_type']==='value_neutral'?'Value-neutral':'Quantity and value').'</td><td>'.number_format((float)$a['quantity_before'],4).'</td><td>'.number_format((float)$a['counted_quantity'],4).'</td><td>'.number_format((float)$a['quantity_delta'],4).'</td><td>'.number_format((float)$a['value_before'],2).'</td><td>'.number_format((float)$a['value_after'],2).'</td><td>'.sa_h($a['created_by']).'</td></tr>';
}
if ($auditTableReady && !$auditCount) echo '<tr><td colspan="11" class="text-muted">No stock adjustments have been posted yet.</td></tr>';
if (!$auditTableReady) echo '<tr><td colspan="11" class="text-muted">Apply upgrade_stock_adjustment_audit.sql to enable the structured audit history and posting.</td></tr>';
}
echo '</tbody></table></div></section></div>';
include('includes/footer.inc');
?>
