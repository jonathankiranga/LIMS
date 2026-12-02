<?php
include('includes/session.inc');
include('includes/SQL_CommonFunctions.inc');

$Title = _('Reagent / Inventory Request');
include('includes/header.inc');

function ir_escape($value) {
    return DB_escape_string((string)$value);
}
function ir_h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$message = '';
if (isset($_POST['submit_request']) && (!isset($_POST['FormID']) || !hash_equals((string)$_SESSION['FormID'], (string)$_POST['FormID']))) {
    $message = 'Your session validation has expired. Reload the page and try again.';
} elseif (isset($_POST['submit_request'])) {
    $requester = isset($_SESSION['UserID']) ? trim($_SESSION['UserID']) : '';
    $store = isset($_POST['store_code']) ? trim($_POST['store_code']) : '';
    $purpose = isset($_POST['purpose']) ? trim($_POST['purpose']) : '';
    $requiredDate = isset($_POST['required_date']) ? trim($_POST['required_date']) : '';
    $items = (isset($_POST['itemcode']) && is_array($_POST['itemcode'])) ? $_POST['itemcode'] : array();
    $quantities = (isset($_POST['quantity']) && is_array($_POST['quantity'])) ? $_POST['quantity'] : array();
    $locations = (isset($_POST['location_code']) && is_array($_POST['location_code'])) ? $_POST['location_code'] : array();

    if ($requester === '' || $store === '' || $purpose === '' || count($items) === 0) {
        $message = 'Complete the store, purpose and at least one item.';
    } elseif ($requiredDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $requiredDate)) {
        $message = 'The required date is invalid.';
    } else {
        $storeCheck = DB_query("SELECT code FROM stores WHERE code='" . ir_escape($store) . "'", $db);
        if (!DB_fetch_row($storeCheck)) {
            $message = 'Select a valid store.';
        } else {
            $cleanLines = array();
            $seenItems = array();
            foreach ($items as $index => $rawCode) {
                $code = trim((string)$rawCode);
                $qty = isset($quantities[$index]) ? (float)$quantities[$index] : 0;
                $lineLocation = isset($locations[$index]) && trim((string)$locations[$index]) !== '' ? trim((string)$locations[$index]) : $store;
                if ($code === '' || $qty <= 0 || !is_finite($qty)) {
                    continue;
                }
                if (isset($seenItems[$code])) {
                    $message = 'An item appears more than once. Add each stock item only once.';
                    break;
                }
                $seenItems[$code] = true;
                $itemResult = DB_query(
                    "SELECT itemcode, descrip, units, partperunit FROM stockmaster
                     WHERE itemcode='" . ir_escape($code) . "' AND COALESCE(inactive,0)=0",
                    $db
                );
                $item = DB_fetch_array($itemResult);
                if (!$item) {
                    $message = 'One selected item is no longer active in the stock catalogue.';
                    break;
                }
                $tankCheck = DB_query("SELECT COUNT(*) FROM productionunit WHERE itemcode='" . ir_escape($code) . "'", $db);
                $tankCountRow = DB_fetch_row($tankCheck);
                if ((int)$tankCountRow[0] > 0) {
                    $locationCheck = DB_query("SELECT tankname FROM productionunit WHERE itemcode='" . ir_escape($code) . "' AND tankname='" . ir_escape($lineLocation) . "'", $db);
                    if (!DB_fetch_row($locationCheck)) {
                        $message = 'Select a tank assigned to the selected item.';
                        break;
                    }
                } else {
                    $locationCheck = DB_query("SELECT code FROM stores WHERE code='" . ir_escape($lineLocation) . "'", $db);
                    if (!DB_fetch_row($locationCheck)) {
                        $message = 'Select a valid store for each stock item.';
                        break;
                    }
                }
                $cleanLines[] = array(
                    'itemcode' => $item['itemcode'],
                    'location_code' => $lineLocation,
                    'description' => $item['descrip'],
                    'unit_code' => $item['units'],
                    'part_per_unit' => ((float)$item['partperunit'] > 0 ? (float)$item['partperunit'] : 1),
                    'quantity' => $qty
                );
            }
            if ($message === '' && count($cleanLines) === 0) {
                $message = 'Enter a quantity greater than zero for at least one catalogue item.';
            }
            if ($message === '') {
                $department = '';
                $userResult = DB_query("SELECT department FROM www_users WHERE userid='" . ir_escape($requester) . "'", $db);
                if ($userRow = DB_fetch_array($userResult)) {
                    $department = $userRow['department'];
                }
                $requestNo = 'IR-' . date('Ymd') . '-' . strtoupper(substr(sha1(uniqid((string)mt_rand(), true)), 0, 6));
                DB_Txn_Begin($db);
                $headerSql = "INSERT INTO inventoryrequestheader
                    (request_no, requested_by, department, store_code, purpose, required_date, status)
                    VALUES ('" . ir_escape($requestNo) . "', '" . ir_escape($requester) . "',
                    '" . ir_escape($department) . "', '" . ir_escape($store) . "',
                    '" . ir_escape($purpose) . "', " .
                    ($requiredDate === '' ? "NULL" : "'" . ir_escape($requiredDate) . "'") . ", 'pending')";
                DB_query($headerSql, $db);
                $insertFailed = DB_error_no($db) > 0;
                $requestIdResult = $insertFailed ? false : DB_query(
                    "SELECT request_id FROM inventoryrequestheader WHERE request_no='" . ir_escape($requestNo) . "'",
                    $db
                );
                $requestIdRow = $requestIdResult ? DB_fetch_row($requestIdResult) : false;
                $requestId = isset($requestIdRow[0]) ? (int)$requestIdRow[0] : 0;
                if ($requestId > 0 && !$insertFailed) {
                    $lineNo = 0;
                    foreach ($cleanLines as $line) {
                        $lineNo++;
                        $lineSql = "INSERT INTO inventoryrequestline
                            (request_id, line_no, itemcode, location_code, item_description, unit_code, part_per_unit, requested_qty)
                            VALUES (" . $requestId . ", " . $lineNo . ",
                            '" . ir_escape($line['itemcode']) . "', '" . ir_escape($line['location_code']) . "', '" . ir_escape($line['description']) . "',
                            '" . ir_escape($line['unit_code']) . "', " . (float)$line['part_per_unit'] . ",
                            " . (float)$line['quantity'] . ")";
                        DB_query($lineSql, $db);
                        if (DB_error_no($db) > 0) {
                            $insertFailed = true;
                            break;
                        }
                    }
                }
                if ($requestId <= 0 || $insertFailed || DB_error_no($db) > 0) {
                    DB_Txn_Rollback($db);
                    $message = 'The request could not be saved. No stock has been moved.';
                } else {
                    DB_Txn_Commit($db);
                    $message = 'Request ' . $requestNo . ' submitted for approval.';
                    $_POST = array();
                }
            }
        }
    }
}

echo '<div class="container-fluid">';
if ($message !== '') {
    prnMsg(ir_h($message), (strpos($message, 'submitted') !== false) ? 'success' : 'warn');
}
echo '<form method="post" action="' . ir_h($_SERVER['PHP_SELF']) . '" autocomplete="off">';
echo '<input type="hidden" name="FormID" value="' . ir_h($_SESSION['FormID']) . '">';
echo '<div class="row"><div class="col-md-4"><label>Store</label><select class="form-control" name="store_code" required><option value="">Select store</option>';
$stores = DB_query("SELECT code, Storename FROM stores ORDER BY Storename", $db);
while ($storeRow = DB_fetch_array($stores)) {
    $selected = (isset($_POST['store_code']) && $_POST['store_code'] === $storeRow['code']) ? ' selected' : '';
    echo '<option value="' . ir_h($storeRow['code']) . '"' . $selected . '>' . ir_h($storeRow['Storename']) . '</option>';
}
echo '</select></div><div class="col-md-4"><label>Required date</label><input class="form-control" type="date" name="required_date" value="' . ir_h(isset($_POST['required_date']) ? $_POST['required_date'] : '') . '"></div></div>';
echo '<div class="form-group"><label>Purpose / justification</label><textarea class="form-control" name="purpose" rows="3" required>' . ir_h(isset($_POST['purpose']) ? $_POST['purpose'] : '') . '</textarea></div>';
echo '<div class="table-responsive"><table class="table table-bordered" id="inventory-request-lines"><thead><tr><th>Stock item</th><th>Store / tank</th><th>Quantity</th></tr></thead><tbody>';
for ($i = 0; $i < 8; $i++) {
    $selectedCode = isset($_POST['itemcode'][$i]) ? $_POST['itemcode'][$i] : '';
    $selectedQty = isset($_POST['quantity'][$i]) ? $_POST['quantity'][$i] : '';
    $selectedLocation = isset($_POST['location_code'][$i]) ? $_POST['location_code'][$i] : '';
    echo '<tr><td><select class="form-control" name="itemcode[]"><option value="">Select catalogue item</option>';
    $itemsResult = DB_query("SELECT itemcode, descrip FROM stockmaster WHERE COALESCE(inactive,0)=0 ORDER BY descrip", $db);
    while ($stockRow = DB_fetch_array($itemsResult)) {
        $selected = ($selectedCode === $stockRow['itemcode']) ? ' selected' : '';
        echo '<option value="' . ir_h($stockRow['itemcode']) . '"' . $selected . '>' . ir_h($stockRow['descrip']) . ' (' . ir_h($stockRow['itemcode']) . ')</option>';
    }
    echo '</select></td><td><select class="form-control" name="location_code[]"><option value="">Use request store</option>';
    $locationOptions = DB_query("SELECT code AS location_code, Storename AS location_name FROM stores ORDER BY Storename", $db);
    while ($locationRow = DB_fetch_array($locationOptions)) {
        $selected = ($selectedLocation === $locationRow['location_code']) ? ' selected' : '';
        echo '<option value="' . ir_h($locationRow['location_code']) . '"' . $selected . '>' . ir_h($locationRow['location_name']) . '</option>';
    }
    $tankOptions = DB_query("SELECT DISTINCT tankname AS location_code, tankname AS location_name FROM productionunit ORDER BY tankname", $db);
    while ($tankRow = DB_fetch_array($tankOptions)) {
        $selected = ($selectedLocation === $tankRow['location_code']) ? ' selected' : '';
        echo '<option value="' . ir_h($tankRow['location_code']) . '"' . $selected . '>Tank: ' . ir_h($tankRow['location_name']) . '</option>';
    }
    echo '</select></td><td><input class="form-control" type="number" min="0.0001" step="0.0001" name="quantity[]" value="' . ir_h($selectedQty) . '"></td></tr>';
}
echo '</tbody></table></div><button class="btn btn-primary" type="submit" name="submit_request" value="1">Submit request</button></form>';

echo '<h3 class="mt-4">My recent requests</h3><div class="table-responsive"><table class="table table-bordered"><thead><tr><th>Request</th><th>Date</th><th>Store</th><th>Status</th><th>Purpose</th></tr></thead><tbody>';
$mine = DB_query("SELECT request_no, request_date, store_code, status, purpose
    FROM inventoryrequestheader WHERE requested_by='" . ir_escape($_SESSION['UserID']) . "'
    ORDER BY request_id DESC LIMIT 20", $db);
while ($mineRow = DB_fetch_array($mine)) {
    echo '<tr><td>' . ir_h($mineRow['request_no']) . '</td><td>' . ir_h($mineRow['request_date']) . '</td><td>' . ir_h($mineRow['store_code']) . '</td><td>' . ir_h($mineRow['status']) . '</td><td>' . ir_h($mineRow['purpose']) . '</td></tr>';
}
echo '</tbody></table></div></div>';
include('includes/footer.inc');
?>
