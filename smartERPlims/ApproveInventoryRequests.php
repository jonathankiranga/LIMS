<?php
include('includes/session.inc');
include('includes/SQL_CommonFunctions.inc');

function ira_escape($value) {
    return DB_escape_string((string)$value);
}
function ira_h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function ira_get_total_available_balance($itemCode, $db) {
    $tankCheck = DB_query("SELECT COUNT(*) FROM productionunit WHERE itemcode='" . ira_escape($itemCode) . "'", $db);
    $tankCountRow = DB_fetch_row($tankCheck);
    if ((int)$tankCountRow[0] > 0) {
        $balanceResult = DB_query("SELECT COALESCE(SUM(units),0) AS balance
            FROM tanktrans WHERE itemcode='" . ira_escape($itemCode) . "'", $db);
    } else {
        $ledgerResult = DB_query("SELECT
            COALESCE(SUM(fulqty * partperunit),0) + COALESCE(SUM(loosqty),0) AS balance
            FROM stockledger WHERE itemcode='" . ira_escape($itemCode) . "'", $db);
        $ledgerRow = DB_fetch_array($ledgerResult);
        $ledgerBalance = $ledgerRow ? max(0, (float)$ledgerRow['balance']) : 0;

        // Only stockregister batches assigned to a real store are eligible for
        // store-specific FIFO issue. Unmapped legacy batches are deliberately excluded.
        $fifoResult = DB_query("SELECT COALESCE(SUM(StockIn - IFNULL(StockOut,0)),0) AS balance
            FROM stockregister
            WHERE itemcode='" . ira_escape($itemCode) . "'
              AND store_code IS NOT NULL AND store_code <> ''
              AND (StockIn - IFNULL(StockOut,0)) > 0", $db);
        $fifoRow = DB_fetch_array($fifoResult);
        $fifoBalance = $fifoRow ? max(0, (float)$fifoRow['balance']) : 0;
        return min($ledgerBalance, $fifoBalance);
    }
    $balanceRow = DB_fetch_array($balanceResult);
    return $balanceRow ? max(0, (float)$balanceRow['balance']) : 0;
}
$Title = _('Approve Reagent / Inventory Requests');
include('includes/header.inc');

function ira_is_valid_allocation($itemCode, $locationCode, $db) {
    $tankCheck = DB_query("SELECT COUNT(*) FROM productionunit WHERE itemcode='" . ira_escape($itemCode) . "'", $db);
    $tankCountRow = DB_fetch_row($tankCheck);
    if ((int)$tankCountRow[0] > 0) {
        $check = DB_query("SELECT tankname FROM productionunit WHERE itemcode='" . ira_escape($itemCode) .
            "' AND tankname='" . ira_escape($locationCode) . "'", $db);
    } else {
        $check = DB_query("SELECT code FROM stores WHERE code='" . ira_escape($locationCode) . "'", $db);
    }
    return DB_fetch_row($check) ? true : false;
}

$message = '';
if ((isset($_POST['approve_request']) || isset($_POST['reject_request'])) && (!isset($_POST['FormID']) || !hash_equals((string)$_SESSION['FormID'], (string)$_POST['FormID']))) {
    $message = 'Your session validation has expired. Reload the page and try again.';
} elseif (isset($_POST['approve_request']) || isset($_POST['reject_request'])) {
    $requestId = isset($_POST['request_id']) ? (int)$_POST['request_id'] : 0;
    if ($requestId <= 0) {
        $message = 'Invalid request selected.';
    } else {
        DB_Txn_Begin($db);
        $headerResult = DB_query(
            "SELECT request_id, request_no, status FROM inventoryrequestheader
             WHERE request_id=" . $requestId . " FOR UPDATE",
            $db
        );
        $header = DB_fetch_array($headerResult);
        if (!$header || $header['status'] !== 'pending') {
            DB_Txn_Rollback($db);
            $message = 'This request is no longer pending approval.';
        } elseif (isset($_POST['reject_request'])) {
            $reason = isset($_POST['rejection_reason']) ? trim($_POST['rejection_reason']) : '';
            DB_query("UPDATE inventoryrequestheader SET status='rejected',
                rejected_by='" . ira_escape($_SESSION['UserID']) . "',
                rejected_at=NOW(), rejection_reason='" . ira_escape($reason) . "'
                WHERE request_id=" . $requestId . " AND status='pending'", $db);
            if (DB_error_no($db) > 0) {
                DB_Txn_Rollback($db);
                $message = 'The request could not be rejected.';
            } else {
                DB_Txn_Commit($db);
                $message = 'Request ' . $header['request_no'] . ' rejected.';
            }
        } else {
            $lines = DB_query("SELECT l.line_id, l.itemcode, l.requested_base_qty,
                       sm.isstock_2, sm.requireserial, sm.isstock_3, sm.inactive
                FROM inventoryrequestline l
                LEFT JOIN stockmaster sm ON sm.itemcode=l.itemcode
                WHERE l.request_id=" . $requestId . " ORDER BY line_no FOR UPDATE", $db);
            $failed = false;
            while ($line = DB_fetch_array($lines)) {
                $lineId = (int)$line['line_id'];
                if (!$line || (int)$line['inactive'] === 1 ||
                    ((int)$line['isstock_2'] !== 1 && (int)$line['requireserial'] !== 1) ||
                    (int)$line['isstock_3'] === 1) {
                    $failed = true;
                    break;
                }
                // Approval records the approved stock quantity only. Store selection
                // belongs to the issuing storekeeper, who may split across stores.
                $available = ira_get_total_available_balance($line['itemcode'], $db);
                $requested = (float)$line['requested_base_qty'];
                $issueQty = min($available, $requested);
                $purchaseQty = max(0, $requested - $issueQty);
                if ($issueQty > 0 && $purchaseQty > 0) {
                    $lineStatus = 'partially_fulfilled';
                } elseif ($issueQty > 0) {
                    $lineStatus = 'ready_to_issue';
                } else {
                    $lineStatus = 'ready_to_purchase';
                }
                DB_query("UPDATE inventoryrequestline SET
                    location_code=NULL,
                    available_qty=" . $available . ",
                    approved_qty=" . $requested . ",
                    issue_qty=" . $issueQty . ",
                    purchase_qty=" . $purchaseQty . ",
                    fulfilment_status='" . $lineStatus . "'
                    WHERE line_id=" . $lineId, $db);
                if (DB_error_no($db) > 0) {
                    $failed = true;
                    break;
                }
            }
            if (!$failed) {
                DB_query("UPDATE inventoryrequestheader SET status='approved',
                    approved_by='" . ira_escape($_SESSION['UserID']) . "',
                    approved_at=NOW()
                    WHERE request_id=" . $requestId . " AND status='pending'", $db);
                $failed = (DB_error_no($db) > 0);
            }
            if ($failed) {
                DB_Txn_Rollback($db);
                $message = 'Approval failed. No stock has been issued and no purchase order has been created.';
            } else {
                DB_Txn_Commit($db);
                $message = 'Request ' . $header['request_no'] . ' approved. The approved quantity is based on both store ledger balances and store-mapped FIFO batches. Store staff select one or more stores when issuing.';
            }
        }
    }
}

echo '<div class="container-fluid">';
if ($message !== '') {
    prnMsg(ira_h($message), (strpos($message, 'approved') !== false || strpos($message, 'rejected') !== false) ? 'success' : 'warn');
}
if (isset($_GET['request_id']) && ctype_digit((string)$_GET['request_id'])) {
    $requestId = (int)$_GET['request_id'];
    $headerResult = DB_query("SELECT * FROM inventoryrequestheader WHERE request_id=" . $requestId, $db);
    $header = DB_fetch_array($headerResult);
    if ($header) {
        echo '<h3>Request ' . ira_h($header['request_no']) . '</h3>';
        echo '<p><strong>Requested by:</strong> ' . ira_h($header['requested_by']) .
            ' &nbsp; <strong>Department:</strong> ' . ira_h($header['department']) .
            ' &nbsp; <strong>Required date:</strong> ' . ira_h($header['required_date']) . '</p>';
        echo '<p><strong>Purpose:</strong> ' . nl2br(ira_h($header['purpose'])) . '</p>';
        echo '<form method="post" action="' . ira_h($_SERVER['PHP_SELF']) . '">';
        echo '<input type="hidden" name="FormID" value="' . ira_h($_SESSION['FormID']) . '">';
        echo '<input type="hidden" name="request_id" value="' . $requestId . '">';
        echo '<div class="table-responsive"><table class="table table-bordered"><thead><tr><th>Item</th><th>Description</th><th>Requested quantity</th><th>Conversion to stock unit</th><th>Available across stores / tanks (stock units; mapped FIFO stock only)</th><th>Planned issue (stock units)</th><th>Purchase shortage (stock units)</th></tr></thead><tbody>';
        $lines = DB_query("SELECT l.line_id, l.itemcode, l.item_description, l.location_code, l.requested_qty,
                   l.requested_base_qty, l.unit_code, l.base_unit_code, l.part_per_unit,
                   COALESCE(mainunit.descrip, l.unit_code) AS main_unit_name,
                   COALESCE(baseunit.descrip, mainunit.descrip, l.unit_code) AS base_unit_name,
                   l.available_qty, l.issue_qty, l.purchase_qty
            FROM inventoryrequestline l
            LEFT JOIN unit mainunit ON mainunit.code=l.unit_code
            LEFT JOIN unit baseunit ON baseunit.code=l.base_unit_code
            WHERE l.request_id=" . $requestId . " ORDER BY l.line_no", $db);
        while ($line = DB_fetch_array($lines)) {
            echo '<tr><td>' . ira_h($line['itemcode']) . '</td><td>' . ira_h($line['item_description']) .
                '</td><td>' . ira_h($line['requested_qty']) . ' ' . ira_h($line['main_unit_name']) .
                '</td><td>1 ' . ira_h($line['main_unit_name']) . ' = ' .
                ira_h($line['part_per_unit']) . ' ' . ira_h($line['base_unit_name']) .
                '<br><small>Total: ' . ira_h($line['requested_base_qty']) . ' ' .
                ira_h($line['base_unit_name']) . '</small></td>';
            echo '<td class="balance-available" data-value="' . ira_h($line['available_qty']) . '">' . ($line['available_qty'] === null ? 'Awaiting approval' : ira_h($line['available_qty'])) . '</td><td class="balance-issue">' . ira_h($line['issue_qty']) . '</td><td class="balance-shortage">' . ira_h($line['purchase_qty']) . '</td></tr>';
        }
        echo '</tbody></table></div>';
        if ($header['status'] === 'pending') {
            echo '<button class="btn btn-success" type="submit" name="approve_request" value="1">Approve request</button> ';
            echo '<input class="form-control" style="max-width:420px;display:inline-block" name="rejection_reason" placeholder="Reason for rejection (if rejecting)">';
            echo '<button class="btn btn-danger" type="submit" name="reject_request" value="1">Reject request</button>';
        }
        echo '</form>';
    } else {
        prnMsg('Request not found.', 'warn');
    }
} else {
    echo '<h3>Pending reagent / inventory requests</h3>';
    echo '<div class="table-responsive"><table class="table table-bordered"><thead><tr><th>Request</th><th>Date</th><th>Requested by</th><th>Department</th><th>Required date</th><th>Purpose</th></tr></thead><tbody>';
    $pending = DB_query("SELECT request_id, request_no, request_date, requested_by, department, required_date, purpose
        FROM inventoryrequestheader WHERE status='pending' ORDER BY request_date ASC", $db);
    while ($row = DB_fetch_array($pending)) {
        echo '<tr><td><a href="' . ira_h($_SERVER['PHP_SELF']) . '?request_id=' . (int)$row['request_id'] . '">' . ira_h($row['request_no']) .
            '</a></td><td>' . ira_h($row['request_date']) . '</td><td>' . ira_h($row['requested_by']) .
            '</td><td>' . ira_h($row['department']) . '</td><td>' . ira_h($row['required_date']) .
            '</td><td>' . ira_h($row['purpose']) . '</td></tr>';
    }
    echo '</tbody></table></div>';
}
echo '</div>';
include('includes/footer.inc');
?>
