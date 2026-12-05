<?php
include('includes/session.inc');
include('includes/CurrenciesArray.php');
include('includes/CountriesArray.php');
include('includes/SQL_CommonFunctions.inc');
include('includes/PostStockCost.inc');

$Title = _('Issue of Stock');
include('includes/header.inc');

function ais_escape($value) {
    global $db;
    return mysqli_real_escape_string($db, (string)$value);
}
function ais_h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
function ais_store_balance($itemCode, $storeCode, $db) {
    $item = ais_escape($itemCode);
    $store = ais_escape($storeCode);
    $ledger = DB_query("SELECT GREATEST(0, COALESCE(SUM(COALESCE(fulqty,0) * COALESCE(PartPerUnit,1) + COALESCE(loosqty,0)),0)) AS balance
        FROM stockledger WHERE itemcode='$item' AND store='$store'", $db);
    $ledgerRow = DB_fetch_array($ledger);
    $ledgerQty = $ledgerRow ? (float)$ledgerRow['balance'] : 0;
    $fifo = DB_query("SELECT GREATEST(0, COALESCE(SUM(StockIn-IFNULL(StockOut,0)),0)) AS balance
        FROM stockregister WHERE itemcode='$item' AND store_code='$store'
          AND (StockIn-IFNULL(StockOut,0))>0", $db);
    $fifoRow = DB_fetch_array($fifo);
    $fifoQty = $fifoRow ? (float)$fifoRow['balance'] : 0;
    return min($ledgerQty, $fifoQty);
}
function ais_is_tank_item($itemCode, $db) {
    $result = DB_query("SELECT COUNT(*) AS total FROM productionunit WHERE itemcode='" . ais_escape($itemCode) . "'", $db);
    $row = DB_fetch_array($result);
    return $row && (int)$row['total'] > 0;
}

$message = '';
$messageType = 'warn';
if (isset($_POST['issue_request'])) {
    if (!isset($_POST['FormID']) || !hash_equals((string)$_SESSION['FormID'], (string)$_POST['FormID'])) {
        $message = 'Your session validation has expired. Reload the page and try again.';
    } else {
        $requestId = isset($_POST['request_id']) ? (int)$_POST['request_id'] : 0;
        $postedAllocations = isset($_POST['allocations']) && is_array($_POST['allocations']) ? $_POST['allocations'] : array();
        $allocationRows = array();
        foreach ($postedAllocations as $lineId => $allocation) {
            $lineId = (int)$lineId;
            if ($lineId <= 0 || !isset($allocation['store'], $allocation['qty']) ||
                !is_array($allocation['store']) || !is_array($allocation['qty'])) {
                continue;
            }
            foreach ($allocation['store'] as $index => $storeCode) {
                $qty = isset($allocation['qty'][$index]) ? (float)$allocation['qty'][$index] : 0;
                $storeCode = trim((string)$storeCode);
                if ($qty > 0 && $storeCode !== '') {
                    if (!isset($allocationRows[$lineId])) $allocationRows[$lineId] = array();
                    if (!isset($allocationRows[$lineId][$storeCode])) $allocationRows[$lineId][$storeCode] = 0;
                    $allocationRows[$lineId][$storeCode] += $qty;
                }
            }
        }

        if ($requestId <= 0 || empty($allocationRows)) {
            $message = 'Select an approved request and enter at least one store allocation quantity.';
        } else {
            DB_Txn_Begin($db);
            $headerResult = DB_query("SELECT request_id, request_no, requested_by, purpose, status
                FROM inventoryrequestheader WHERE request_id=$requestId FOR UPDATE", $db);
            $request = DB_fetch_array($headerResult);
            if (!$request || !in_array($request['status'], array('approved', 'partially_fulfilled'), true)) {
                DB_Txn_Rollback($db);
                $message = 'This request is not available for issue. It may already be fulfilled or cancelled.';
            } else {
                $lineIds = array_map('intval', array_keys($allocationRows));
                $lineResult = DB_query("SELECT l.*, sm.descrip AS stock_description, sm.averagestock,
                        sm.postinggroup, COALESCE(baseunit.descrip, l.base_unit_code, l.unit_code) AS base_unit_name
                    FROM inventoryrequestline l
                    JOIN stockmaster sm ON sm.itemcode=l.itemcode
                    LEFT JOIN unit baseunit ON baseunit.code=l.base_unit_code
                    WHERE l.request_id=$requestId AND l.line_id IN (" . implode(',', $lineIds) . ")
                      AND (COALESCE(sm.isstock_2,0)=1 OR COALESCE(sm.requireserial,0)=1)
                      AND COALESCE(sm.isstock_3,0)=0 AND COALESCE(sm.inactive,0)=0
                    ORDER BY l.line_no FOR UPDATE", $db);
                $requestLines = array();
                while ($line = DB_fetch_array($lineResult)) $requestLines[(int)$line['line_id']] = $line;

                $validationError = '';
                foreach ($allocationRows as $lineId => $stores) {
                    if (!isset($requestLines[$lineId])) {
                        $validationError = 'An allocation refers to a line that is not part of this request.';
                        break;
                    }
                    $line = $requestLines[$lineId];
                    if (ais_is_tank_item($line['itemcode'], $db)) {
                        $validationError = 'Tank-managed item ' . $line['itemcode'] . ' cannot be issued through the store FIFO screen. Its tank issue workflow must be handled separately.';
                        break;
                    }
                    $outstanding = max(0, (float)$line['issue_qty'] - (float)$line['issued_qty']);
                    $requestedAllocation = array_sum($stores);
                    if ($requestedAllocation <= 0 || $requestedAllocation - $outstanding > 0.000001) {
                        $validationError = 'The allocation for ' . $line['itemcode'] . ' exceeds its approved outstanding issue quantity.';
                        break;
                    }
                    foreach ($stores as $storeCode => $qty) {
                        $storeCheck = DB_query("SELECT code FROM stores WHERE code='" . ais_escape($storeCode) . "'", $db);
                        if (!DB_fetch_row($storeCheck)) {
                            $validationError = 'Invalid issuing store selected for ' . $line['itemcode'] . '.';
                            break 2;
                        }
                        // Lock the candidate FIFO rows before validating and consuming them.
                        $lockResult = DB_query("SELECT rowid FROM stockregister
                            WHERE itemcode='" . ais_escape($line['itemcode']) . "'
                              AND store_code='" . ais_escape($storeCode) . "'
                              AND (StockIn-IFNULL(StockOut,0))>0
                            ORDER BY COALESCE(expiry_date,'2099-12-31'), rowid FOR UPDATE", $db);
                        while (DB_fetch_row($lockResult)) {}
                        $available = ais_store_balance($line['itemcode'], $storeCode, $db);
                        if ($qty - $available > 0.000001) {
                            $validationError = 'Store ' . $storeCode . ' has only ' . number_format($available, 4) .
                                ' base units available for ' . $line['itemcode'] . '; requested allocation is ' . number_format($qty, 4) . '.';
                            break 2;
                        }
                    }
                }

                if ($validationError !== '') {
                    DB_Txn_Rollback($db);
                    $message = $validationError;
                } else {
                    $issueDisplayDate = date($_SESSION['DefaultDateFormat']);
                    $issueDate = FormatDateForSQL($issueDisplayDate);
                    $periodNo = GetPeriod($issueDisplayDate, $db, true);
                    $documentNo = GetNextTransNo(40, $db);
                    $journal = GetNextTransNo(0, $db);
                    $currency = isset($_SESSION['CompanyRecord']['currencydefault']) ? $_SESSION['CompanyRecord']['currencydefault'] : '';
                    $requester = $request['requested_by'];
                    $requesterName = $requester;
                    $submissionToken = isset($_POST['submission_token']) ? strtolower(trim($_POST['submission_token'])) : '';
                    if (!preg_match('/^[a-f0-9]{64}$/', $submissionToken)) {
                        $message = 'Invalid issue submission token. Reload the request and try again.';
                        $postingFailureMessage = $message;
                        $postingFailed = true;
                    } else {
                        DB_query("INSERT INTO inventoryrequestissuebatch
                            (request_id,submission_token,issue_documentno,created_by,created_at)
                            VALUES ($requestId,'" . ais_escape($submissionToken) . "','" .
                            ais_escape($documentNo) . "','" . ais_escape($_SESSION['UserID']) . "',NOW())", $db);
                        $duplicateSubmission = (mysqli_errno($db) === 1062);
                        $postingFailed = DB_error_no($db) > 0;
                        if ($postingFailed) {
                            $postingFailureMessage = $duplicateSubmission
                                ? 'This exact issue submission has already been processed. Duplicate posting was blocked.'
                                : 'The issue submission could not be registered. No stock was issued.';
                        }
                    }
                    $headerSql = "INSERT INTO salesheader
                        (documenttype,documentno,docdate,customercode,customername,yourreference,
                         locationcode,postinggroup,currencycode,salespersoncode,status,userid,period,
                         vatinclusive,Dimension_1,Dimension_2,released)
                        VALUES ('40','" . ais_escape($documentNo) . "','" . ais_escape($issueDate) . "',
                         '" . ais_escape($requester) . "','" . ais_escape($requesterName) . "',
                         '" . ais_escape($request['request_no']) . "','',' ','" . ais_escape($currency) . "',
                         '','2','" . ais_escape($_SESSION['UserID']) . "','" . ais_escape($periodNo) . "',
                         '0','','','1')";
                    if (!$postingFailed) {
                        DB_query($headerSql, $db);
                        $postingFailed = DB_error_no($db) > 0;
                    }
                    $issuedByLine = array();

                    if (!$postingFailed) {
                        foreach ($allocationRows as $lineId => $stores) {
                            $line = $requestLines[$lineId];
                            foreach ($stores as $storeCode => $qty) {
                                $qty = (float)$qty;
                                $unitPrice = (float)$line['averagestock'];
                                $amount = $unitPrice * $qty;
                                $itemCode = ais_escape($line['itemcode']);
                                $description = ais_escape($line['stock_description']);
                                $baseUnit = ais_escape($line['base_unit_name']);
                                $doc = ais_escape($documentNo);
                                $dateSql = ais_escape($issueDate);
                                $lineSql = "INSERT INTO salesline
                                    (documenttype,docdate,documentno,code,description,unitofmeasure,
                                     Quantity,UnitPrice,vatamount,invoiceamount,vatrate,inclusive,
                                     containerprice,containersunits,totalchargedcontainers,containercode,
                                     PartPerUnit,UOM,locationcode)
                                    VALUES ('40','$dateSql','$doc','$itemCode','$description','$baseUnit',
                                     $qty,$unitPrice,0,$amount,0,0,0,0,0,'',1,'loosqty','" . ais_escape($storeCode) . "')";
                                DB_query($lineSql, $db);
                                if (DB_error_no($db) > 0) {
                                    $postingFailed = true;
                                    break 2;
                                }
                                $salesLineId = (int)mysqli_insert_id($db);
                                $actualFifoCost = 0;
                                $fifoOk = GetFIFO($journal, $periodNo, $documentNo, $line['itemcode'],
                                    $qty, $salesLineId, 0, $storeCode, $actualFifoCost);
                                if (!$fifoOk || DB_error_no($db) > 0) {
                                    $postingFailed = true;
                                    break 2;
                                }
                                $amount = (float)$actualFifoCost;
                                $unitPrice = ($qty > 0) ? ($amount / $qty) : 0;
                                DB_query("UPDATE salesline SET UnitPrice=$unitPrice, invoiceamount=$amount
                                    WHERE entryno=$salesLineId AND documentno='$doc'", $db);
                                if (DB_error_no($db) > 0) {
                                    $postingFailed = true;
                                    break 2;
                                }
                                $stockLedgerSql = "INSERT INTO stockledger
                                    (date,stname,doctyp,itemcode,invref,netamt,vat,amount,
                                     fulqty,loosqty,price,store,journal,period,jobcard,dimension,PartPerUnit)
                                    VALUES ('$dateSql','$description','40','$itemCode','$doc',
                                     $amount,0,$amount,0,-$qty,$unitPrice,'" . ais_escape($storeCode) . "',
                                     '" . ais_escape($journal) . "','" . ais_escape($periodNo) . "',
                                     '$doc','','1')";
                                DB_query($stockLedgerSql, $db);
                                if (DB_error_no($db) > 0) {
                                    $postingFailed = true;
                                    break 2;
                                }
                                DB_query("INSERT INTO inventoryrequestissueallocation
                                    (request_id,request_line_id,issue_documentno,store_code,quantity_base,
                                     salesline_entryno,created_by,created_at)
                                    VALUES ($requestId,$lineId,'$doc','" . ais_escape($storeCode) . "',
                                     $qty,$salesLineId,'" . ais_escape($_SESSION['UserID']) . "',NOW())", $db);
                                if (DB_error_no($db) > 0) {
                                    $postingFailed = true;
                                    break 2;
                                }
                                if (!isset($issuedByLine[$lineId])) $issuedByLine[$lineId] = 0;
                                $issuedByLine[$lineId] += $qty;
                            }
                        }
                    }

                    if (!$postingFailed) {
                        foreach ($issuedByLine as $lineId => $qtyIssued) {
                            $line = $requestLines[$lineId];
                            $newIssuedQty = (float)$line['issued_qty'] + (float)$qtyIssued;
                            $lineStatus = ($newIssuedQty >= (float)$line['issue_qty'] - 0.000001)
                                ? (((float)$line['purchase_qty'] > 0) ? 'partially_fulfilled' : 'fulfilled')
                                : 'partially_fulfilled';
                            DB_query("UPDATE inventoryrequestline
                                SET issued_qty=issued_qty+" . (float)$qtyIssued . ",
                                    issue_documentno='" . ais_escape($documentNo) . "',
                                    fulfilment_status='" . $lineStatus . "'
                                WHERE line_id=" . (int)$lineId . "
                                  AND request_id=$requestId
                                  AND issued_qty+" . (float)$qtyIssued . " <= issue_qty+0.000001", $db);
                            if (DB_error_no($db) > 0 || mysqli_affected_rows($db) !== 1) {
                                $postingFailed = true;
                                break;
                            }
                        }
                    }
                    if (!$postingFailed) {
                        DB_query("UPDATE inventoryrequestheader SET status=CASE
                            WHEN NOT EXISTS (
                                SELECT 1 FROM inventoryrequestline
                                WHERE request_id=$requestId AND issued_qty < issue_qty-0.000001
                            ) THEN IF(EXISTS (
                                SELECT 1 FROM inventoryrequestline
                                WHERE request_id=$requestId AND purchase_qty>0
                            ),'partially_fulfilled','fulfilled')
                            ELSE 'partially_fulfilled' END
                            WHERE request_id=$requestId", $db);
                        $postingFailed = DB_error_no($db) > 0;
                    }
                    if ($postingFailed) {
                        DB_Txn_Rollback($db);
                        $message = isset($postingFailureMessage) ? $postingFailureMessage :
                            'The issue could not be posted. All database changes for this attempt have been rolled back. Check the database error log before retrying.';
                    } else {
                        DB_Txn_Commit($db);
                        $message = 'Stock issue ' . $documentNo . ' posted successfully for request ' . $request['request_no'] . '.';
                        $postedIssueDocumentNo = $documentNo;
                        $messageType = 'success';
                    }
                }
            }
        }
    }
}

echo '<div class="centre"><p class="page_title_text"><img src="' . $RootPath . '/css/' . $Theme . '/images/sales.png" title="' . _('Issue of Stock') . '" alt="" /> ' . _('Issue of Stock') . '</p></div>';
if ($message !== '') prnMsg(ais_h($message), $messageType);
if (!empty($postedIssueDocumentNo)) {
    echo '<p><a href="PDFPrintRequisition.php?No=' . rawurlencode($postedIssueDocumentNo) . '">Print stock issue ' .
        ais_h($postedIssueDocumentNo) . '</a></p>';
}

$selectedRequestId = isset($_GET['request_id']) ? (int)$_GET['request_id'] :
    (isset($_POST['request_id']) ? (int)$_POST['request_id'] : 0);

echo '<div class="container-fluid">';
echo '<h3>Approved requests awaiting issue</h3>';
$requests = DB_query("SELECT h.request_id,h.request_no,h.request_date,h.requested_by,h.department,h.purpose,h.status,
    SUM(GREATEST(0,l.issue_qty-l.issued_qty)) AS outstanding_lines
    FROM inventoryrequestheader h
    JOIN inventoryrequestline l ON l.request_id=h.request_id
    JOIN stockmaster sm ON sm.itemcode=l.itemcode
    WHERE h.status IN ('approved','partially_fulfilled')
    GROUP BY h.request_id,h.request_no,h.request_date,h.requested_by,h.department,h.purpose,h.status
    HAVING outstanding_lines>0
       AND SUM(CASE WHEN NOT EXISTS (
            SELECT 1 FROM productionunit pu WHERE pu.itemcode=l.itemcode
       ) AND (COALESCE(sm.isstock_2,0)=1 OR COALESCE(sm.requireserial,0)=1)
         AND COALESCE(sm.isstock_3,0)=0 AND COALESCE(sm.inactive,0)=0
       THEN GREATEST(0,l.issue_qty-l.issued_qty) ELSE 0 END)>0
    ORDER BY h.request_date ASC", $db);
echo '<div class="table-responsive"><table class="table table-bordered table-striped"><thead><tr>
    <th>Request</th><th>Date</th><th>Requester</th><th>Department</th><th>Purpose</th><th>Status</th><th>Action</th>
    </tr></thead><tbody>';
while ($requestRow = DB_fetch_array($requests)) {
    echo '<tr><td>' . ais_h($requestRow['request_no']) . '</td><td>' . ais_h($requestRow['request_date']) .
        '</td><td>' . ais_h($requestRow['requested_by']) . '</td><td>' . ais_h($requestRow['department']) .
        '</td><td>' . ais_h($requestRow['purpose']) . '</td><td>' . ais_h($requestRow['status']) .
        '</td><td><a class="btn btn-primary btn-sm" href="' . ais_h($_SERVER['PHP_SELF']) .
        '?request_id=' . (int)$requestRow['request_id'] . '">Select request</a></td></tr>';
}
echo '</tbody></table></div>';

if ($selectedRequestId > 0) {
    $headerResult = DB_query("SELECT * FROM inventoryrequestheader WHERE request_id=$selectedRequestId
        AND status IN ('approved','partially_fulfilled')", $db);
    $selectedHeader = DB_fetch_array($headerResult);
    if (!$selectedHeader) {
        prnMsg('The selected request is no longer available for issue.', 'warn');
    } else {
        echo '<h3>Issue request ' . ais_h($selectedHeader['request_no']) . '</h3>';
        echo '<p><strong>Requested by:</strong> ' . ais_h($selectedHeader['requested_by']) .
            ' &nbsp; <strong>Department:</strong> ' . ais_h($selectedHeader['department']) . '</p>';
        echo '<p><strong>Purpose:</strong> ' . nl2br(ais_h($selectedHeader['purpose'])) . '</p>';
        echo '<form method="post" action="' . ais_h($_SERVER['PHP_SELF']) . '?request_id=' . $selectedRequestId . '" id="issueRequestForm">';
        echo '<input type="hidden" name="FormID" value="' . ais_h($_SESSION['FormID']) . '">';
        echo '<input type="hidden" name="request_id" value="' . $selectedRequestId . '">';
        echo '<input type="hidden" name="submission_token" value="' . ais_h(bin2hex(random_bytes(32))) . '">';
        echo '<div class="table-responsive"><table class="table table-bordered table-striped"><thead><tr>
            <th>Item</th><th>Description</th><th>Approved request quantity</th><th>Conversion</th>
            <th>Approved stock issue quantity</th><th>Already issued</th><th>Outstanding to issue</th><th>Store allocations</th>
            </tr></thead><tbody>';
        $lines = DB_query("SELECT l.*,sm.averagestock,
                COALESCE(mainunit.descrip,l.unit_code) AS main_unit_name,
                COALESCE(baseunit.descrip,l.base_unit_code,l.unit_code) AS base_unit_name
            FROM inventoryrequestline l
            JOIN stockmaster sm ON sm.itemcode=l.itemcode
            LEFT JOIN unit mainunit ON mainunit.code=l.unit_code
            LEFT JOIN unit baseunit ON baseunit.code=l.base_unit_code
            WHERE l.request_id=$selectedRequestId
              AND l.issue_qty>l.issued_qty+0.000001
              AND (COALESCE(sm.isstock_2,0)=1 OR COALESCE(sm.requireserial,0)=1)
              AND COALESCE(sm.isstock_3,0)=0 AND COALESCE(sm.inactive,0)=0
            ORDER BY l.line_no", $db);
        $storeResult = DB_query("SELECT code,Storename FROM stores ORDER BY Storename", $db);
        $stores = array();
        while ($storeRow = DB_fetch_array($storeResult)) $stores[] = $storeRow;
        $renderedLines = 0;
        while ($line = DB_fetch_array($lines)) {
            $lineId = (int)$line['line_id'];
            // Tank-managed products are handled by their dedicated tank workflow,
            // never by this store/FIFO issue screen.
            if (ais_is_tank_item($line['itemcode'], $db)) {
                continue;
            }
            $outstanding = max(0, (float)$line['issue_qty'] - (float)$line['issued_qty']);
            $historyResult = DB_query("SELECT a.store_code, s.Storename, SUM(a.quantity_base) AS issued_from_store
                FROM inventoryrequestissueallocation a
                LEFT JOIN stores s ON s.code=a.store_code
                WHERE a.request_line_id=$lineId
                GROUP BY a.store_code,s.Storename ORDER BY s.Storename,a.store_code", $db);
            $issuedStoreHistory = array();
            while ($historyRow = DB_fetch_array($historyResult)) {
                $issuedStoreHistory[] = ais_h($historyRow['Storename'] ? $historyRow['Storename'] : $historyRow['store_code']) .
                    ': ' . number_format((float)$historyRow['issued_from_store'], 4);
            }
            echo '<tr><td>' . ais_h($line['itemcode']) . '</td><td>' . ais_h($line['item_description']) .
                '</td><td>' . number_format((float)$line['approved_qty'], 4) . ' ' . ais_h($line['base_unit_name']) .
                ( (float)$line['purchase_qty'] > 0 ? '<br><small>Purchase shortage: ' . number_format((float)$line['purchase_qty'], 4) . '</small>' : '' ) .
                '</td><td>1 ' . ais_h($line['main_unit_name']) . ' = ' . number_format((float)$line['part_per_unit'], 4) .
                ' ' . ais_h($line['base_unit_name']) . '<br><small>Requested: ' . number_format((float)$line['requested_qty'], 4) .
                ' ' . ais_h($line['main_unit_name']) . '</small></td><td>' .
                number_format((float)$line['issue_qty'], 4) . ' ' . ais_h($line['base_unit_name']) .
                '</td><td>' . number_format((float)$line['issued_qty'], 4) .
                ' ' . ais_h($line['base_unit_name']) .
                (empty($issuedStoreHistory) ? '' : '<br><small>Previously issued: ' . implode('; ', $issuedStoreHistory) . '</small>') .
                '</td><td><strong>' . number_format($outstanding, 4) .
                ' ' . ais_h($line['base_unit_name']) . '</strong></td><td>';
            echo '<div class="allocation-list" data-line-id="' . $lineId . '" data-outstanding="' . ais_h($outstanding) . '">';
            echo '<div class="allocation-row form-inline" style="margin-bottom:6px">';
            echo '<select class="form-control allocation-store" name="allocations[' . $lineId . '][store][]"><option value="">Select store</option>';
            foreach ($stores as $store) {
                $balance = ais_store_balance($line['itemcode'], $store['code'], $db);
                echo '<option value="' . ais_h($store['code']) . '" data-balance="' . ais_h($balance) . '">' .
                    ais_h($store['Storename']) . ' (' . ais_h($store['code']) . ') — available ' .
                    number_format($balance, 4) . '</option>';
            }
            echo '</select> <input type="number" min="0" step="0.0001" max="' . ais_h($outstanding) .
                '" class="form-control allocation-qty" name="allocations[' . $lineId . '][qty][]" placeholder="Base quantity" style="width:130px"> ';
            echo '<span class="allocation-balance small"></span> <button type="button" class="btn btn-default btn-sm add-store">Add Store</button>';
            echo '</div></div>';
            echo '</td></tr>';
            $renderedLines++;
        }
        echo '</tbody></table></div>';
        if ($renderedLines > 0) {
            echo '<p class="help-block">Tank-managed items are excluded and must be handled through the dedicated tank workflow. Enter quantities in the base stock unit. You may split one item across several stores. The total allocation for each item cannot exceed its approved outstanding quantity. Purchase shortages are not issuable. Batch depletion is store-scoped and expiry-first (FEFO), with receipt row order as the tie-breaker. Historical FIFO batches without a reliable store mapping are excluded from the available balances.</p>';
            echo '<button type="submit" name="issue_request" value="1" class="btn btn-primary" onclick="return confirmIssueAllocations();">Post Stock Issue</button>';
        } else {
            echo '<p>There are no outstanding stock quantities to issue on this request.</p>';
        }
        echo '</form>';
    }
}
echo '</div>';

echo '<script>
(function(){
    function updateRow(row) {
        var select = row.querySelector(".allocation-store");
        var qty = row.querySelector(".allocation-qty");
        var balance = row.querySelector(".allocation-balance");
        if (!select || !qty || !balance) return;
        var option = select.options[select.selectedIndex];
        var available = option ? parseFloat(option.getAttribute("data-balance") || "0") : 0;
        qty.max = available;
        balance.textContent = select.value ? ("Store balance: " + available) : "";
    }
    document.addEventListener("change", function(e) {
        if (e.target.classList.contains("allocation-store")) updateRow(e.target.closest(".allocation-row"));
    });
    document.addEventListener("click", function(e) {
        if (e.target.classList.contains("add-store")) {
            var list = e.target.closest(".allocation-list");
            var first = list.querySelector(".allocation-row");
            var clone = first.cloneNode(true);
            clone.querySelector(".allocation-store").selectedIndex = 0;
            clone.querySelector(".allocation-qty").value = "";
            clone.querySelector(".allocation-balance").textContent = "";
            var button = clone.querySelector(".add-store");
            button.textContent = "Remove";
            button.classList.remove("add-store");
            button.classList.add("remove-store");
            list.appendChild(clone);
        } else if (e.target.classList.contains("remove-store")) {
            e.target.closest(".allocation-row").remove();
        }
    });
    window.confirmIssueAllocations = function() {
        var lists = document.querySelectorAll(".allocation-list");
        var any = false;
        for (var i=0;i<lists.length;i++) {
            var total = 0;
            var rows = lists[i].querySelectorAll(".allocation-row");
            for (var j=0;j<rows.length;j++) {
                var store = rows[j].querySelector(".allocation-store").value;
                var qty = parseFloat(rows[j].querySelector(".allocation-qty").value || "0");
                if (qty > 0 && store) any = true;
                total += qty;
            }
            var outstanding = parseFloat(lists[i].getAttribute("data-outstanding") || "0");
            if (total - outstanding > 0.000001) {
                alert("An item allocation exceeds its outstanding approved quantity.");
                return false;
            }
        }
        if (!any) {
            alert("Enter at least one store allocation quantity.");
            return false;
        }
        return true;
    };
})();
</script>';

include('includes/footer.inc');
?>