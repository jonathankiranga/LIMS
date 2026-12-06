<?php
/*
 * SmarterPLIMS stock adjustment posting engine.
 * All posting is store-scoped and transactional. PHP 7.2 compatible.
 */
function sa_escape($value) {
    global $db;
    return mysqli_real_escape_string($db, (string)$value);
}
function sa_query($sql) {
    global $db;
    $result = DB_query($sql, $db, '', '', false, false);
    if (DB_error_no($db) > 0) {
        throw new Exception(DB_error_msg($db));
    }
    return $result;
}
function sa_balance($item, $store, $lock) {
    $suffix = $lock ? ' FOR UPDATE' : '';
    $sql = "SELECT COALESCE(SUM(COALESCE(fulqty,0)*COALESCE(PartPerUnit,1)+COALESCE(loosqty,0)),0) AS qty
            FROM stockledger WHERE itemcode='".sa_escape($item)."' AND store='".sa_escape($store)."'".$suffix;
    $r = sa_query($sql);
    $row = DB_fetch_array($r);
    return (float)$row['qty'];
}
function sa_fifo_rows($item, $store) {
    $sql = "SELECT sr.rowid, sr.StockIn, COALESCE(sr.StockOut,0) AS StockOut,
                   COALESCE(NULLIF(sr.cost,0),sm.averagestock,0) AS cost
            FROM stockregister sr
            JOIN stockmaster sm ON sm.itemcode=sr.itemcode
            WHERE sr.itemcode='".sa_escape($item)."' AND sr.store_code='".sa_escape($store)."'
              AND (COALESCE(sr.StockIn,0)-COALESCE(sr.StockOut,0)) > 0
            ORDER BY COALESCE(sr.expiry_date,'2099-12-31'), sr.rowid FOR UPDATE";
    $r = sa_query($sql);
    $rows = array();
    while ($row = DB_fetch_array($r)) $rows[] = $row;
    return $rows;
}
function sa_fifo_qty_value($rows) {
    $qty = 0; $value = 0;
    foreach ($rows as $row) {
        $open = (float)$row['StockIn'] - (float)$row['StockOut'];
        $qty += $open;
        $value += $open * (float)$row['cost'];
    }
    return array($qty, $value);
}
function sa_consume_fifo($rows, $qty) {
    $remaining = (float)$qty;
    $cost = 0;
    foreach ($rows as $row) {
        if ($remaining <= 0.0000001) break;
        $open = (float)$row['StockIn'] - (float)$row['StockOut'];
        if ($open <= 0) continue;
        $take = min($open, $remaining);
        $cost += $take * (float)$row['cost'];
        $newOut = (float)$row['StockOut'] + $take;
        sa_query("UPDATE stockregister SET StockOut=".$newOut." WHERE rowid=".(int)$row['rowid']);
        $remaining -= $take;
    }
    if ($remaining > 0.0001) throw new Exception('FIFO batches do not contain enough stock. Reconcile the store FIFO register before adjusting.');
    return $cost;
}
function sa_post_one($row, $dateDisplay) {
    global $db;
    $item = trim((string)$row['itemcode']);
    $store = trim((string)$row['store']);
    $counted = (float)$row['quantity'];
    $type = $row['type'];
    $reason = trim((string)$row['reason']);
    if ($item === '' || $store === '' || $counted < 0 || !is_finite($counted) || $reason === '') {
        throw new Exception('Each adjustment requires a valid stock item, store, non-negative counted quantity and reason.');
    }
    if (!in_array($type, array('value_neutral','quantity_value'), true)) {
        throw new Exception('Invalid adjustment type.');
    }
    $itemSafe = sa_escape($item);
    $storeSafe = sa_escape($store);
    $itemResult = sa_query("SELECT itemcode, descrip, averagestock, postinggroup, partperunit
        FROM stockmaster WHERE itemcode='$itemSafe' AND COALESCE(inactive,0)=0
          AND COALESCE(isstock_2,0)=1 AND COALESCE(isstock_3,0)=0
          AND (labid IS NULL OR TRIM(CAST(labid AS CHAR)) = '')
          AND COALESCE(is_test_parameter,0)=0 AND COALESCE(is_standard_method,0)=0
          AND NOT EXISTS (SELECT 1 FROM productionunit pu WHERE pu.itemcode=stockmaster.itemcode)
        LIMIT 2 FOR UPDATE");
    if (DB_num_rows($itemResult) !== 1) throw new Exception('Stock item '.$item.' is missing, duplicated, inactive, or not eligible for store stock adjustment.');
    $stock = DB_fetch_array($itemResult);
    $storeResult = sa_query("SELECT code FROM stores WHERE code='$storeSafe' LIMIT 1");
    if (!DB_fetch_row($storeResult)) throw new Exception('Invalid store: '.$store);
    $ledgerQty = sa_balance($item, $store, true);
    $fifoRows = sa_fifo_rows($item, $store);
    list($fifoQty, $valueBefore) = sa_fifo_qty_value($fifoRows);
    if (abs($ledgerQty - $fifoQty) > 0.0001) {
        throw new Exception('Stock ledger and store FIFO quantity do not agree for '.$item.' at '.$store.'. Reconcile FIFO before posting.');
    }
    $delta = $counted - $ledgerQty;
    if (abs($delta) < 0.0000001) return array('noop'=>true);
    $dateSql = FormatDateForSQL($dateDisplay);
    if (!$dateSql) throw new Exception('Invalid adjustment date.');
    $docNo = GetNextTransNo(17, $db);
    $journal = GetNextTransNo(0, $db);
    $period = GetPeriod($dateDisplay, $db, true);
    $newValue = $valueBefore;
    $costUsed = 0;
    if ($type === 'value_neutral') {
        if ($counted <= 0 && $valueBefore > 0.0001) {
            throw new Exception('A value-neutral adjustment cannot reduce quantity to zero while retaining a non-zero inventory value.');
        }
        if ($delta < 0) sa_consume_fifo($fifoRows, abs($delta));
        $newUnitCost = ($counted > 0) ? ($valueBefore / $counted) : 0;
        if ($counted > 0 && $newUnitCost <= 0 && (float)$stock['averagestock'] > 0.000001) {
            throw new Exception('This store has no carrying value, but the item has a non-zero global average cost. Use Quantity and value so the new stock is valued consistently with FIFO.');
        }
        if ($delta > 0) {
            sa_query("INSERT INTO stockregister (itemcode,store_code,StockIn,StockOut,cost,journal,GRN,PartPerUnit)
                VALUES ('$itemSafe','$storeSafe',".abs($delta).",0,$newUnitCost,'".sa_escape($journal)."','".sa_escape($docNo)."',1)");
        }
        if ($counted > 0) {
            sa_query("UPDATE stockregister SET cost=$newUnitCost
                WHERE itemcode='$itemSafe' AND store_code='$storeSafe'
                  AND (COALESCE(StockIn,0)-COALESCE(StockOut,0))>0");
        }
        $newValue = $valueBefore;
        $costUsed = $newUnitCost;
    } else {
        if ($delta > 0) {
            $costUsed = (float)$stock['averagestock'];
            if ($costUsed < 0) throw new Exception('The stock item has an invalid average cost.');
            sa_query("INSERT INTO stockregister (itemcode,store_code,StockIn,StockOut,cost,journal,GRN,PartPerUnit)
                VALUES ('$itemSafe','$storeSafe',".abs($delta).",0,$costUsed,'".sa_escape($journal)."','".sa_escape($docNo)."',1)");
        } else {
            $costUsed = sa_consume_fifo($fifoRows, abs($delta)) / abs($delta);
        }
        $afterRows = sa_fifo_rows($item, $store);
        list($afterQty, $newValue) = sa_fifo_qty_value($afterRows);
        if (abs($afterQty - $counted) > 0.0001) throw new Exception('FIFO quantity did not reconcile to the requested count.');
    }
    $afterRows = sa_fifo_rows($item, $store);
    list($verifiedQty, $verifiedValue) = sa_fifo_qty_value($afterRows);
    if (abs($verifiedQty - $counted) > 0.0001) throw new Exception('The updated FIFO balance does not equal the counted quantity.');
    $newValue = $verifiedValue;
    $unitAverage = ($counted > 0) ? ($newValue / $counted) : 0;
    $currency = isset($_SESSION['CompanyRecord']['currencydefault']) ? sa_escape($_SESSION['CompanyRecord']['currencydefault']) : '';
    $user = isset($_SESSION['UserID']) ? sa_escape($_SESSION['UserID']) : '';
    if ($user === '') throw new Exception('The logged-in user could not be identified. Please log in again.');
    $glVariance = $newValue - $valueBefore;
    sa_query("INSERT INTO stockledger
        (date,stname,doctyp,itemcode,invref,netamt,vat,amount,fulqty,loosqty,price,store,journal,period,PartPerUnit,stockvalue)
        VALUES ('$dateSql','Stock Adjust','17','$itemSafe','".sa_escape($docNo)."',0,0,0,0,$delta,$unitAverage,
        '$storeSafe','".sa_escape($journal)."','".sa_escape($period)."',1,$glVariance)");
    if (abs($glVariance) > 0.005) {
        $posting = sa_query("SELECT balancesheet, stockvariance FROM inventorypostinggroup
            WHERE code='".sa_escape($stock['postinggroup'])."' LIMIT 1");
        $accounts = DB_fetch_array($posting);
        if (!$accounts || trim((string)$accounts['balancesheet']) === '' || trim((string)$accounts['stockvariance']) === '') {
            throw new Exception('Inventory posting group '.$stock['postinggroup'].' is missing its Balance Sheet or Stock Variance account.');
        }
        $debit = ($glVariance > 0) ? $accounts['balancesheet'] : $accounts['stockvariance'];
        $credit = ($glVariance > 0) ? $accounts['stockvariance'] : $accounts['balancesheet'];
        sa_query("INSERT INTO generalledger
            (journalno,Docdate,period,DocumentNo,DocumentType,accountcode,balaccountcode,VATaccountcode,
             amount,VATamount,currencycode,ExchangeRate,narration)
            VALUES ('".sa_escape($journal)."','$dateSql','".sa_escape($period)."','".sa_escape($docNo)."',17,
             '".sa_escape($debit)."','".sa_escape($credit)."','',".abs($glVariance).",0,'$currency',1,
             '".sa_escape('Stock adjustment '.$docNo.' - '.$stock['descrip'].' ('.$store.')')."')");
    }
            $globalCostResult = sa_query("SELECT
            COALESCE(SUM((COALESCE(sr.StockIn,0)-COALESCE(sr.StockOut,0)) *
                COALESCE(NULLIF(sr.cost,0),sm.averagestock,0)),0) AS total_value,
            COALESCE(SUM(COALESCE(sr.StockIn,0)-COALESCE(sr.StockOut,0)),0) AS total_qty
            FROM stockregister sr JOIN stockmaster sm ON sm.itemcode=sr.itemcode
            WHERE sr.itemcode='$itemSafe' AND (COALESCE(sr.StockIn,0)-COALESCE(sr.StockOut,0))>0");
        $globalCostRow = DB_fetch_array($globalCostResult);
        $globalAverageCost = ((float)$globalCostRow['total_qty'] > 0)
            ? ((float)$globalCostRow['total_value'] / (float)$globalCostRow['total_qty']) : 0;
        sa_query("UPDATE stockmaster SET averagestock=$globalAverageCost WHERE itemcode='$itemSafe'");
    sa_query("INSERT INTO stockadjustment_audit
        (document_no,journal_no,itemcode,store_code,adjustment_type,description,quantity_before,counted_quantity,
         quantity_delta,value_before,value_after,unit_cost,reason,created_by,created_at)
        VALUES ('".sa_escape($docNo)."','".sa_escape($journal)."','$itemSafe','$storeSafe','".sa_escape($type)."',
         '".sa_escape($stock['descrip'])."',$ledgerQty,$counted,$delta,$valueBefore,$newValue,$unitAverage,
         '".sa_escape($reason)."','$user',NOW())");
    return array('noop'=>false,'document'=>$docNo,'journal'=>$journal,'before_qty'=>$ledgerQty,
        'after_qty'=>$counted,'delta'=>$delta,'before_value'=>$valueBefore,'after_value'=>$newValue,
        'gl_value'=>$glVariance);
}
function sa_post_batch($rows, $dateDisplay) {
    global $db;
    DB_Txn_Begin($db);
    try {
        $results = array();
        foreach ($rows as $row) $results[] = sa_post_one($row, $dateDisplay);
        DB_Txn_Commit($db);
        return $results;
    } catch (Exception $e) {
        DB_Txn_Rollback($db);
        throw $e;
    }
}
?>
