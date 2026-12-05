<?php
include('includes/session.inc');
include('includes/SQL_CommonFunctions.inc');

function ira_escape($value) {
    return DB_escape_string((string)$value);
}
function ira_h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/**
 * Run approval queries without DB_query's default fatal error handler.
 * Approval must be able to roll back and show a controlled message when SQL fails.
 */
function ira_query($sql, $db, &$error = '') {
    $result = DB_query($sql, $db, '', '', false, false);
    if ($result === false || DB_error_no($db) > 0) {
        $error = DB_error_msg($db);
        error_log('SmarterPLIMS inventory request approval SQL error (' . DB_error_no($db) . '): ' .
            $error . ' | SQL: ' . $sql);
        return false;
    }
    return $result;
}

function ira_get_total_available_balance($itemCode, $db, &$error = '') {
    // SmarterPLIMS is store-based. Tanks and productionunit are not valid stock locations.
    $sql = "SELECT GREATEST(0, COALESCE(SUM(StockIn - IFNULL(StockOut,0)),0)) AS balance
        FROM stockregister
        WHERE itemcode='" . ira_escape($itemCode) . "'
          AND store_code IS NOT NULL AND TRIM(store_code) <> ''
          AND (StockIn - IFNULL(StockOut,0)) > 0";
    $result = ira_query($sql, $db, $error);
    if (!$result) {
        return false;
    }
    $row = DB_fetch_array($result);
    return $row ? (float)$row['balance'] : 0;
}

$Title = _('Approve Reagent / Inventory Requests');
include('includes/header.inc');

$message = '';
$messageType = 'warn';

if ((isset($_POST['approve_request']) || isset($_POST['reject_request'])) &&
    (!isset($_POST['FormID']) || !isset($_SESSION['FormID']) ||
     !hash_equals((string)$_SESSION['FormID'], (string)$_POST['FormID']))) {
    $message = 'Your session validation has expired. Reload the page and try again.';
} elseif (isset($_POST['approve_request']) || isset($_POST['reject_request'])) {
    $requestId = isset($_POST['request_id']) ? (int)$_POST['request_id'] : 0;

    if ($requestId <= 0) {
        $message = 'Invalid request selected.';
    } else {
        $transactionStarted = false;
        $failureReason = '';
        try {
            DB_Txn_Begin($db);
            $transactionStarted = true;

            $headerResult = ira_query(
                "SELECT request_id, request_no, status FROM inventoryrequestheader
                 WHERE request_id=" . $requestId . " FOR UPDATE",
                $db,
                $failureReason
            );
            if (!$headerResult) {
                throw new Exception('Could not read the request header.');
            }
            $header = DB_fetch_array($headerResult);
            if (!$header || $header['status'] !== 'pending') {
                throw new Exception('This request is no longer pending approval.');
            }

            if (isset($_POST['reject_request'])) {
                $reason = isset($_POST['rejection_reason']) ? trim($_POST['rejection_reason']) : '';
                $updated = ira_query("UPDATE inventoryrequestheader SET status='rejected',
                    rejected_by='" . ira_escape($_SESSION['UserID']) . "',
                    rejected_at=NOW(), rejection_reason='" . ira_escape($reason) . "'
                    WHERE request_id=" . $requestId . " AND status='pending'", $db, $failureReason);
                if (!$updated || DB_affected_rows($updated) !== 1) {
                    throw new Exception('The request could not be rejected.');
                }
                DB_Txn_Commit($db);
                $transactionStarted = false;
                $message = 'Request ' . $header['request_no'] . ' rejected.';
                $messageType = 'success';
            } else {
                $lines = ira_query("SELECT l.line_id, l.itemcode, l.requested_base_qty,
                           sm.itemcode AS stockmaster_match, sm.isstock_2,
                           sm.requireserial, sm.isstock_3, sm.inactive
                    FROM inventoryrequestline l
                    LEFT JOIN stockmaster sm ON sm.itemcode=l.itemcode
                    WHERE l.request_id=" . $requestId . " ORDER BY l.line_no FOR UPDATE",
                    $db, $failureReason);
                if (!$lines) {
                    throw new Exception('Could not read the request items.');
                }

                $lineCount = 0;
                while ($line = DB_fetch_array($lines)) {
                    $lineCount++;
                    $lineId = (int)$line['line_id'];
                    $itemCode = $line['itemcode'];

                    if (empty($line['stockmaster_match'])) {
                        throw new Exception('Item ' . $itemCode . ' does not exist in the stock master.');
                    }
                    if ((int)$line['inactive'] === 1) {
                        throw new Exception('Item ' . $itemCode . ' is inactive. Activate or replace the item before approval.');
                    }
                    if (((int)$line['isstock_2'] !== 1 && (int)$line['requireserial'] !== 1) ||
                        (int)$line['isstock_3'] === 1) {
                        throw new Exception('Item ' . $itemCode . ' is not an eligible stock item. Services cannot be approved as stock requests.');
                    }

                    $available = ira_get_total_available_balance($itemCode, $db, $failureReason);
                    if ($available === false) {
                        throw new Exception('Could not calculate store stock for item ' . $itemCode . '.');
                    }

                    $requested = (float)$line['requested_base_qty'];
                    if ($requested <= 0) {
                        throw new Exception('Item ' . $itemCode . ' has an invalid requested stock-unit quantity.');
                    }
                    $issueQty = min($available, $requested);
                    $purchaseQty = max(0, $requested - $issueQty);
                    if ($issueQty > 0 && $purchaseQty > 0) {
                        $lineStatus = 'partially_fulfilled';
                    } elseif ($issueQty > 0) {
                        $lineStatus = 'ready_to_issue';
                    } else {
                        $lineStatus = 'ready_to_purchase';
                    }

                    $updated = ira_query("UPDATE inventoryrequestline SET
                        location_code=NULL,
                        available_qty=" . $available . ",
                        approved_qty=" . $requested . ",
                        issue_qty=" . $issueQty . ",
                        purchase_qty=" . $purchaseQty . ",
                        fulfilment_status='" . $lineStatus . "'
                        WHERE line_id=" . $lineId . " AND request_id=" . $requestId,
                        $db, $failureReason);
                    if (!$updated || DB_affected_rows($updated) !== 1) {
                        throw new Exception('Could not save the approval quantities for item ' . $itemCode . '.');
                    }
                }

                if ($lineCount === 0) {
                    throw new Exception('This request has no item lines to approve.');
                }

                $updated = ira_query("UPDATE inventoryrequestheader SET status='approved',
                    approved_by='" . ira_escape($_SESSION['UserID']) . "',
                    approved_at=NOW()
                    WHERE request_id=" . $requestId . " AND status='pending'", $db, $failureReason);
                if (!$updated || DB_affected_rows($updated) !== 1) {
                    throw new Exception('Could not change the request status to approved.');
                }

                DB_Txn_Commit($db);
                $transactionStarted = false;
                $message = 'Request ' . $header['request_no'] .
                    ' approved. Stock quantities are calculated from store-mapped FIFO batches. ' .
                    'No stock is issued during approval; store staff issue it in the Issue of Stock workflow.';
                $messageType = 'success';
            }
        } catch (Exception $e) {
            if ($transactionStarted) {
                DB_Txn_Rollback($db);
                $transactionStarted = false;
            }
            $message = 'Approval failed: ' . $e->getMessage() .
                ' No stock has been issued and no purchase order has been created. The request remains pending.';
            if ($failureReason !== '') {
                error_log('SmarterPLIMS inventory request ' . $requestId .
                    ' failed: ' . $e->getMessage() . ' | Database: ' . $failureReason);
            } else {
                error_log('SmarterPLIMS inventory request ' . $requestId .
                    ' failed: ' . $e->getMessage());
            }
        } catch (Throwable $e) {
            if ($transactionStarted) {
                DB_Txn_Rollback($db);
                $transactionStarted = false;
            }
            error_log('SmarterPLIMS inventory request ' . $requestId .
                ' unexpected approval error: ' . $e->getMessage());
            $message = 'Approval failed because of an unexpected system error. No stock has been issued and no purchase order has been created. The request remains pending. Contact the system administrator.';
        }
    }
}

echo '<div class="container-fluid">';
if ($message !== '') {
    prnMsg(ira_h($message), $messageType);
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
        echo '<div class="table-responsive"><table class="table table-bordered"><thead><tr><th>Item</th><th>Description</th><th>Requested quantity</th><th>Conversion to stock unit</th><th>Available across stores (stock units)</th><th>Planned issue (stock units)</th><th>Purchase shortage (stock units)</th></tr></thead><tbody>';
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
            echo '<td class="balance-available" data-value="' . ira_h($line['available_qty']) . '">' .
                ($line['available_qty'] === null ? 'Awaiting approval' : ira_h($line['available_qty'])) .
                '</td><td class="balance-issue">' . ira_h($line['issue_qty']) .
                '</td><td class="balance-shortage">' . ira_h($line['purchase_qty']) . '</td></tr>';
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
        echo '<tr><td><a href="' . ira_h($_SERVER['PHP_SELF']) . '?request_id=' . (int)$row['request_id'] . '">' .
            ira_h($row['request_no']) . '</a></td><td>' . ira_h($row['request_date']) .
            '</td><td>' . ira_h($row['requested_by']) . '</td><td>' . ira_h($row['department']) .
            '</td><td>' . ira_h($row['required_date']) . '</td><td>' . ira_h($row['purpose']) . '</td></tr>';
    }
    echo '</tbody></table></div>';
}
echo '</div>';
include('includes/footer.inc');
?>
