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
    $purpose = isset($_POST['purpose']) ? trim($_POST['purpose']) : '';
    $requiredDate = isset($_POST['required_date']) ? trim($_POST['required_date']) : '';
    $items = (isset($_POST['itemcode']) && is_array($_POST['itemcode'])) ? $_POST['itemcode'] : array();
    $quantities = (isset($_POST['quantity']) && is_array($_POST['quantity'])) ? $_POST['quantity'] : array();

    if ($requester === '' || $purpose === '' || count($items) === 0) {
        $message = 'Enter the purpose and at least one stock item.';
    } elseif ($requiredDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $requiredDate)) {
        $message = 'The required date is invalid.';
    } else {
        $cleanLines = array();
        $seenItems = array();
        foreach ($items as $index => $rawCode) {
            $code = trim((string)$rawCode);
            $rawQty = isset($quantities[$index]) ? trim((string)$quantities[$index]) : '';
            if ($code === '' && $rawQty === '') {
                continue;
            }
            if ($code === '' || $rawQty === '' || !is_numeric($rawQty) || (float)$rawQty <= 0 || !is_finite((float)$rawQty)) {
                $message = 'Every request line must have a stock item and a quantity greater than zero.';
                break;
            }
            $qty = (float)$rawQty;
            if (isset($seenItems[$code])) {
                $message = 'An item appears more than once. Add each stock item only once.';
                break;
            }
            $seenItems[$code] = true;
            $itemResult = DB_query(
                "SELECT sm.itemcode, sm.descrip, sm.units, sm.subunits, sm.partperunit,
                        mainunit.descrip AS main_unit_name, COALESCE(baseunit.descrip, mainunit.descrip) AS base_unit_name
                 FROM stockmaster sm
                 LEFT JOIN unit mainunit ON mainunit.code=sm.units
                 LEFT JOIN unit baseunit ON baseunit.code=sm.subunits
                 WHERE sm.itemcode='" . ir_escape($code) . "' AND COALESCE(sm.inactive,0)=0
                   AND (COALESCE(sm.requireserial,0)=1 OR COALESCE(sm.isstock_2,0)=1)
                   AND COALESCE(sm.isstock_3,0)=0",
                $db
            );
            $item = DB_fetch_array($itemResult);
            if (!$item) {
                $message = 'One selected item is no longer active in the stock catalogue.';
                break;
            }
            $factor = ((float)$item['partperunit'] > 0 ? (float)$item['partperunit'] : 1);
            if ($factor > 1 && trim((string)$item['subunits']) === '') {
                $message = 'The stock item ' . $item['itemcode'] . ' has a pack conversion but no base stock unit configured. Correct its stock-unit setup before requesting it.';
                break;
            }
            $baseUnitCode = (trim((string)$item['subunits']) !== '') ? $item['subunits'] : $item['units'];
            $baseUnitName = (trim((string)$item['base_unit_name']) !== '') ? $item['base_unit_name'] : $item['main_unit_name'];
            $cleanLines[] = array(
                'itemcode' => $item['itemcode'],
                'description' => $item['descrip'],
                'unit_code' => $item['units'],
                'base_unit_code' => $baseUnitCode,
                'part_per_unit' => $factor,
                'quantity' => $qty,
                'base_quantity' => $qty * $factor
            );
        }
        if ($message === '' && count($cleanLines) === 0) {
            $message = 'Enter at least one stock item with a quantity greater than zero.';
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
                '" . ir_escape($department) . "', NULL, '" . ir_escape($purpose) . "', " .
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
                        (request_id, line_no, itemcode, location_code, item_description, unit_code, base_unit_code, part_per_unit, requested_qty, requested_base_qty)
                        VALUES (" . $requestId . ", " . $lineNo . ",
                        '" . ir_escape($line['itemcode']) . "', NULL, '" . ir_escape($line['description']) . "',
                        '" . ir_escape($line['unit_code']) . "', '" . ir_escape($line['base_unit_code']) . "',
                        " . (float)$line['part_per_unit'] . ", " . (float)$line['quantity'] . ",
                        " . (float)$line['base_quantity'] . ")";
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

echo '<div class="container-fluid">';
if ($message !== '') {
    prnMsg(ir_h($message), (strpos($message, 'submitted') !== false) ? 'success' : 'warn');
}
echo '<form method="post" action="' . ir_h($_SERVER['PHP_SELF']) . '" autocomplete="off">';
echo '<input type="hidden" name="FormID" value="' . ir_h($_SESSION['FormID']) . '">';
echo '<div class="row"><div class="col-md-4"><label>Required date</label><input class="form-control" type="date" name="required_date" value="' . ir_h(isset($_POST['required_date']) ? $_POST['required_date'] : '') . '"></div></div>';
echo '<div class="form-group"><label>Purpose / justification</label><textarea class="form-control" name="purpose" rows="3" required>' . ir_h(isset($_POST['purpose']) ? $_POST['purpose'] : '') . '</textarea></div>';

$catalogueOptions = '';
$itemsResult = DB_query("SELECT sm.itemcode, sm.descrip, sm.units, sm.subunits, sm.partperunit,
    mainunit.descrip AS main_unit_name, baseunit.descrip AS base_unit_name
    FROM stockmaster sm
    LEFT JOIN unit mainunit ON mainunit.code=sm.units
    LEFT JOIN unit baseunit ON baseunit.code=sm.subunits
    WHERE COALESCE(sm.inactive,0)=0
      AND (COALESCE(sm.requireserial,0)=1 OR COALESCE(sm.isstock_2,0)=1)
      AND COALESCE(sm.isstock_3,0)=0
    ORDER BY sm.descrip", $db);
while ($stockRow = DB_fetch_array($itemsResult)) {
    $label = $stockRow['descrip'] . ' (' . $stockRow['itemcode'] . ')';
    $factor = (float)$stockRow['partperunit'] > 0 ? (float)$stockRow['partperunit'] : 1;
    $data = ' data-code="' . ir_h($stockRow['itemcode']) . '" data-factor="' . $factor . '" data-main-unit="' . ir_h($stockRow['main_unit_name']) . '" data-base-unit="' . ir_h($stockRow['base_unit_name']) . '"';
    $catalogueOptions .= '<option value="' . ir_h($label) . '"' . $data . '></option>';
    $catalogueOptions .= '<option value="' . ir_h($stockRow['itemcode'] . ' - ' . $stockRow['descrip']) . '"' . $data . '></option>';
}
$postedItems = (isset($_POST['itemcode']) && is_array($_POST['itemcode'])) ? $_POST['itemcode'] : array();
$postedQty = (isset($_POST['quantity']) && is_array($_POST['quantity'])) ? $_POST['quantity'] : array();
$rowCount = max(1, count($postedItems));

echo '<div class="clearfix"><h4 class="pull-left">Requested items</h4><button type="button" class="btn btn-default pull-right" id="add-request-line">Add item</button></div>';
echo '<datalist id="inventory-item-options">' . $catalogueOptions . '</datalist>';
echo '<div class="table-responsive"><table class="table table-bordered" id="inventory-request-lines"><thead><tr><th style="width:55%">Stock item</th><th>Requested quantity</th><th>Conversion to stock unit</th><th style="width:70px">Remove</th></tr></thead><tbody>';
for ($i = 0; $i < $rowCount; $i++) {
    $selectedCode = isset($postedItems[$i]) ? $postedItems[$i] : '';
    $selectedQty = isset($postedQty[$i]) ? $postedQty[$i] : '';
    $selectedLabel = '';
    if ($selectedCode !== '') {
        $selectedResult = DB_query("SELECT itemcode, descrip FROM stockmaster WHERE itemcode='" . ir_escape($selectedCode) . "' AND COALESCE(inactive,0)=0
            AND (COALESCE(requireserial,0)=1 OR COALESCE(isstock_2,0)=1)
            AND COALESCE(isstock_3,0)=0", $db);
        if ($selectedRow = DB_fetch_array($selectedResult)) {
            $selectedLabel = $selectedRow['descrip'] . ' (' . $selectedRow['itemcode'] . ')';
        }
    }
    echo '<tr><td><input class="form-control item-search" type="text" list="inventory-item-options" placeholder="Start typing item name or code..." value="' . ir_h($selectedLabel) . '" autocomplete="off">';
    echo '<input type="hidden" class="item-code" name="itemcode[]" value="' . ir_h($selectedCode) . '"></td>';
    echo '<td><input class="form-control request-quantity" type="number" min="0.0001" step="0.0001" name="quantity[]" value="' . ir_h($selectedQty) . '"></td><td class="conversion-display">Select an item</td><td><button type="button" class="btn btn-danger btn-sm remove-request-line">Remove</button></td></tr>';
}
echo '</tbody></table></div>';
echo '<button class="btn btn-primary" type="submit" name="submit_request" value="1">Submit request</button></form>';

echo '<template id="inventory-request-row-template"><tr><td><input class="form-control item-search" type="text" list="inventory-item-options" placeholder="Start typing item name or code..." autocomplete="off"><input type="hidden" class="item-code" name="itemcode[]" value=""></td><td><input class="form-control request-quantity" type="number" min="0.0001" step="0.0001" name="quantity[]"></td><td class="conversion-display">Select an item</td><td><button type="button" class="btn btn-danger btn-sm remove-request-line">Remove</button></td></tr></template>';
echo '<script>
(function () {
    var table = document.getElementById("inventory-request-lines");
    var addButton = document.getElementById("add-request-line");
    var template = document.getElementById("inventory-request-row-template");
    var options = document.getElementById("inventory-item-options");
    if (!table || !addButton || !template || !options) { return; }

    function syncItemCode(input) {
        var row = input.closest("tr");
        var hidden = row ? row.querySelector(".item-code") : null;
        if (!hidden) { return; }
        hidden.value = "";
        var value = input.value.trim();
        if (value === "") { updateConversion(row, null); return; }
        var matches = options.options;
        for (var i = 0; i < matches.length; i++) {
            if (matches[i].value === value) {
                hidden.value = matches[i].getAttribute("data-code") || "";
                updateConversion(row, matches[i]);
                return;
            }
        }
        updateConversion(row, null);
    }

    function updateConversion(row, option) {
        var cell = row ? row.querySelector(".conversion-display") : null;
        var qtyInput = row ? row.querySelector(".request-quantity") : null;
        if (!cell) { return; }
        if (!option) { cell.textContent = "Select an item"; return; }
        var factor = parseFloat(option.getAttribute("data-factor")) || 1;
        var mainUnit = option.getAttribute("data-main-unit") || "request unit";
        var baseUnit = option.getAttribute("data-base-unit") || "base stock unit";
        var qty = qtyInput ? (parseFloat(qtyInput.value) || 0) : 0;
        cell.textContent = "1 " + mainUnit + " = " + factor + " " + baseUnit +
            (qty > 0 ? " | " + qty + " = " + (qty * factor) + " " + baseUnit : "");
    }

    table.addEventListener("input", function (event) {
        if (event.target && event.target.classList.contains("request-quantity")) {
            var quantityRow = event.target.closest("tr");
            var quantityItem = quantityRow ? quantityRow.querySelector(".item-search") : null;
            if (quantityItem) { syncItemCode(quantityItem); }
        }
        if (event.target && event.target.classList.contains("item-search")) {
            syncItemCode(event.target);
        }
    });
    function refreshRow(row) {
        var input = row ? row.querySelector(".item-search") : null;
        if (input) { syncItemCode(input); }
    }
    var initialRows = table.querySelectorAll("tbody tr");
    for (var r = 0; r < initialRows.length; r++) { refreshRow(initialRows[r]); }

    table.addEventListener("change", function (event) {
        if (event.target && event.target.classList.contains("item-search")) {
            syncItemCode(event.target);
        }
        if (event.target && event.target.classList.contains("request-quantity")) {
            var row = event.target.closest("tr");
            var itemInput = row ? row.querySelector(".item-search") : null;
            if (itemInput) { syncItemCode(itemInput); }
        }
    });
    addButton.addEventListener("click", function () {
        table.querySelector("tbody").appendChild(template.content.firstElementChild.cloneNode(true));
    });
    table.addEventListener("click", function (event) {
        if (event.target && event.target.classList.contains("remove-request-line")) {
            var rows = table.querySelectorAll("tbody tr");
            if (rows.length > 1) {
                event.target.closest("tr").remove();
            } else {
                var row = event.target.closest("tr");
                row.querySelector(".item-search").value = "";
                row.querySelector(".item-code").value = "";
                row.querySelector("input[name=\"quantity[]\"]").value = "";
                updateConversion(row, null);
            }
        }
    });
    table.closest("form").addEventListener("submit", function () {
        var inputs = table.querySelectorAll(".item-search");
        for (var i = 0; i < inputs.length; i++) {
            syncItemCode(inputs[i]);
        }
    });
}());
</script>';

echo '<h3 class="mt-4">My recent requests</h3><div class="table-responsive"><table class="table table-bordered"><thead><tr><th>Request</th><th>Date</th><th>Status</th><th>Purpose</th></tr></thead><tbody>';
$mine = DB_query("SELECT request_no, request_date, status, purpose
    FROM inventoryrequestheader WHERE requested_by='" . ir_escape($_SESSION['UserID']) . "'
    ORDER BY request_id DESC LIMIT 20", $db);
while ($mineRow = DB_fetch_array($mine)) {
    echo '<tr><td>' . ir_h($mineRow['request_no']) . '</td><td>' . ir_h($mineRow['request_date']) . '</td><td>' . ir_h($mineRow['status']) . '</td><td>' . ir_h($mineRow['purpose']) . '</td></tr>';
}
echo '</tbody></table></div></div>';
include('includes/footer.inc');
?>
