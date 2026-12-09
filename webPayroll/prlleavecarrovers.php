<?php
include('includes/session.inc');
$Title = _('Leave Carryover Management');
include('includes/header.inc');
include('ExtFunc/Payrollfunctions.php');

if(!isset($_POST['carryover_year'])) {
    $_POST['carryover_year'] = date('Y') - 1;
}

if(isset($_POST['process_carryover'])) {
    $from_year = (int)$_POST['carryover_year'];
    $to_year = $from_year + 1;

    $employees_sql = "SELECT lb.pfno, lb.leavetype_id,
                             lt.max_carryover_days, lt.allow_carryover, lt.default_quantity,
                             lt.pro_rata_applicable, lt.entitlement_unit, e.dateemployed
                      FROM prlleavebalances lb
                      INNER JOIN prlleavetypes lt ON lb.leavetype_id = lt.leavetype_id
                      INNER JOIN prlemployeemaster e ON lb.pfno = e.pf_no
                      WHERE lb.year = $from_year
                        AND lt.allow_carryover = 1
                        AND lt.active = 1
                      ORDER BY lb.pfno, lb.leavetype_id";
    $result = DB_query($employees_sql, $db);

    $processed = 0;
    $skipped = 0;
    while($row = DB_fetch_array($result)) {
        $pfno = DB_escape_string($row['pfno']);
        $leavetype_id = (int)$row['leavetype_id'];
        DB_Txn_Begin($db);

        $sourceResult = DB_query("SELECT entitled_days, carried_over_days, used_days, pending_days, encashed_days
                                  FROM prlleavebalances
                                  WHERE pfno = '$pfno' AND leavetype_id = $leavetype_id AND year = $from_year
                                  FOR UPDATE", $db, '', '', false, false);
        $source = $sourceResult ? DB_fetch_array($sourceResult) : false;
        $duplicateResult = DB_query("SELECT carryover_id FROM prlleavecarrovers
                                     WHERE pfno = '$pfno' AND leavetype_id = $leavetype_id
                                       AND from_year = $from_year AND to_year = $to_year
                                     LIMIT 1 FOR UPDATE", $db, '', '', false, false);
        $duplicate = $duplicateResult ? DB_fetch_array($duplicateResult) : false;

        if(!$sourceResult || !$duplicateResult || !$source || $duplicate) {
            DB_Txn_Rollback($db);
            $skipped++;
            continue;
        }

        $currentYearAvailable = max(0, (float)$source['entitled_days'] -
            max(0, (float)$source['used_days'] + (float)$source['pending_days'] +
                (float)$source['encashed_days'] - (float)$source['carried_over_days']));
        $maxAllowed = (float)$row['max_carryover_days'];
        $carryoverQuantity = $maxAllowed > 0 ? min($currentYearAvailable, $maxAllowed) : $currentYearAvailable;

        if($carryoverQuantity <= 0) {
            DB_Txn_Rollback($db);
            $skipped++;
            continue;
        }

        $targetResult = DB_query("SELECT balance_id, entitled_days, carried_over_days, used_days, pending_days, encashed_days
                                  FROM prlleavebalances
                                  WHERE pfno = '$pfno' AND leavetype_id = $leavetype_id AND year = $to_year
                                  FOR UPDATE", $db, '', '', false, false);
        $target = $targetResult ? DB_fetch_array($targetResult) : false;
        if(!$targetResult) {
            DB_Txn_Rollback($db);
            $skipped++;
            continue;
        }

        if($target) {
            $newCarryover = (float)$target['carried_over_days'] + $carryoverQuantity;
            $newAvailable = max(0, (float)$target['entitled_days'] + $newCarryover -
                (float)$target['used_days'] - (float)$target['pending_days'] - (float)$target['encashed_days']);
            $balanceResult = DB_query("UPDATE prlleavebalances
                                       SET carried_over_days = " . number_format($newCarryover, 2, '.', '') . ",
                                           available_days = " . number_format($newAvailable, 2, '.', '') . "
                                       WHERE balance_id = " . (int)$target['balance_id'], $db, '', '', false, false);
            $balanceId = (int)$target['balance_id'];
        } else {
            $entitled = (float)$row['default_quantity'];
            if($row['pro_rata_applicable']) {
                $yearStart = strtotime($to_year . '-01-01');
                $yearEnd = strtotime($to_year . '-12-31');
                $empStart = !empty($row['dateemployed']) ? strtotime($row['dateemployed']) : false;
                if(!$empStart) $monthsWorked = 12;
                elseif($empStart > $yearEnd) $monthsWorked = 0;
                elseif($empStart <= $yearStart) $monthsWorked = 12;
                else $monthsWorked = 12 - (int)date('n', $empStart) + ((int)date('j', $empStart) === 1 ? 1 : 0);
                $monthsWorked = max(0, min(12, $monthsWorked));
                $entitled = round(((float)$row['default_quantity'] / 12) * $monthsWorked, 2);
            }
            $newAvailable = max(0, $entitled + $carryoverQuantity);
            $balanceSql = sprintf("INSERT INTO prlleavebalances
                (pfno, leavetype_id, year, entitled_days, carried_over_days, used_days, pending_days, available_days)
                VALUES ('%s', %d, %d, %.2f, %.2f, 0, 0, %.2f)",
                $pfno, $leavetype_id, $to_year, $entitled, $carryoverQuantity, $newAvailable);
            $balanceResult = DB_query($balanceSql, $db, '', '', false, false);
            $balanceId = $balanceResult ? mysqli_insert_id($db) : 0;
        }

        $expiryDate = date('Y-m-d', strtotime("+18 months", strtotime($from_year . "-12-31")));
        $carrySql = sprintf("INSERT INTO prlleavecarrovers
            (pfno, leavetype_id, from_year, to_year, days_carried, expiry_date)
            VALUES ('%s', %d, %d, %d, %.2f, '%s')",
            $pfno, $leavetype_id, $from_year, $to_year, $carryoverQuantity, $expiryDate);
        $carryResult = $balanceResult ? DB_query($carrySql, $db, '', '', false, false) : false;

        $userId = DB_escape_string(isset($_SESSION['UserID']) ? $_SESSION['UserID'] : 'SYSTEM');
        $oldValue = DB_escape_string('carried_over_days=' . ($target ? number_format((float)$target['carried_over_days'], 2, '.', '') : '0.00'));
        $newValue = DB_escape_string('carried_over_days=' . number_format(($target ? (float)$target['carried_over_days'] : 0) + $carryoverQuantity, 2, '.', ''));
        $auditResult = ($carryResult && $balanceId > 0)
            ? DB_query("INSERT INTO prlleaveaudit
                (audit_table, audit_action, record_id, pfno, field_name, old_value, new_value, user_id, ip_address, user_agent)
                VALUES ('prlleavebalances', 'UPDATE', '$balanceId', '$pfno', 'carryover_grant',
                        '$oldValue', '$newValue', '$userId',
                        '" . DB_escape_string(isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '') . "',
                        '" . DB_escape_string(isset($_SERVER['HTTP_USER_AGENT']) ? substr($_SERVER['HTTP_USER_AGENT'], 0, 255) : '') . "')",
                $db, '', '', false, false)
            : false;

        if(!$balanceResult || !$carryResult || !$auditResult) {
            DB_Txn_Rollback($db);
            $skipped++;
        } else {
            DB_Txn_Commit($db);
            $processed++;
        }
    }
    prnMsg(sprintf(_('Processed carryover for %d employee leave balances; %d were skipped because they were already processed or could not be reconciled.'), $processed, $skipped), 'success');
}

if(isset($_POST['expire_carryover'])) {
    $expiry_year = (int)$_POST['expire_year'];
    $expired_result = DB_query("SELECT carryover_id FROM prlleavecarrovers
                                WHERE to_year = $expiry_year
                                  AND status = 'ACTIVE'
                                  AND expiry_date < CURDATE()", $db);
    $expired_count = 0;
    $skipped_count = 0;
    while($candidate = DB_fetch_array($expired_result)) {
        $carryoverId = (int)$candidate['carryover_id'];
        DB_Txn_Begin($db);
        $lockedResult = DB_query("SELECT pfno, leavetype_id, to_year, days_carried, days_used, days_forfeited, status
                                  FROM prlleavecarrovers
                                  WHERE carryover_id = $carryoverId
                                  FOR UPDATE", $db, '', '', false, false);
        $expired = $lockedResult ? DB_fetch_array($lockedResult) : false;
        if(!$expired || $expired['status'] !== 'ACTIVE') {
            DB_Txn_Rollback($db);
            $skipped_count++;
            continue;
        }

        $remaining = max(0, (float)$expired['days_carried'] - (float)$expired['days_used'] - (float)$expired['days_forfeited']);
        $pfno = DB_escape_string($expired['pfno']);
        $leavetype_id = (int)$expired['leavetype_id'];
        $balanceResult = DB_query("SELECT balance_id, entitled_days, carried_over_days, used_days, pending_days, encashed_days
                                   FROM prlleavebalances
                                   WHERE pfno = '$pfno' AND leavetype_id = $leavetype_id
                                     AND year = " . (int)$expired['to_year'] . "
                                   FOR UPDATE", $db, '', '', false, false);
        $balance = $balanceResult ? DB_fetch_array($balanceResult) : false;

        if(!$balanceResult || ($remaining > 0 && !$balance)) {
            DB_Txn_Rollback($db);
            $skipped_count++;
            continue;
        }

        $balanceUpdate = true;
        if($remaining > 0) {
            $newCarry = max(0, (float)$balance['carried_over_days'] - $remaining);
            $newAvailable = max(0, (float)$balance['entitled_days'] + $newCarry -
                (float)$balance['used_days'] - (float)$balance['pending_days'] - (float)$balance['encashed_days']);
            $balanceUpdate = DB_query("UPDATE prlleavebalances
                                       SET carried_over_days = " . number_format($newCarry, 2, '.', '') . ",
                                           available_days = " . number_format($newAvailable, 2, '.', '') . "
                                       WHERE balance_id = " . (int)$balance['balance_id'], $db, '', '', false, false);
        }
        $carryUpdate = $balanceUpdate ? DB_query("UPDATE prlleavecarrovers
                                                   SET status = 'EXPIRED',
                                                       days_forfeited = days_forfeited + $remaining
                                                   WHERE carryover_id = $carryoverId
                                                     AND status = 'ACTIVE'", $db, '', '', false, false) : false;

        $userId = DB_escape_string(isset($_SESSION['UserID']) ? $_SESSION['UserID'] : 'SYSTEM');
        $oldValue = DB_escape_string('remaining_days=' . number_format($remaining, 2, '.', ''));
        $newValue = DB_escape_string('remaining_days=0.00; status=EXPIRED');
        $auditResult = $carryUpdate
            ? DB_query("INSERT INTO prlleaveaudit
                (audit_table, audit_action, record_id, pfno, field_name, old_value, new_value, user_id, ip_address, user_agent)
                VALUES ('prlleavecarrovers', 'UPDATE', '$carryoverId', '$pfno', 'carryover_expiry',
                        '$oldValue', '$newValue', '$userId',
                        '" . DB_escape_string(isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '') . "',
                        '" . DB_escape_string(isset($_SERVER['HTTP_USER_AGENT']) ? substr($_SERVER['HTTP_USER_AGENT'], 0, 255) : '') . "')",
                $db, '', '', false, false)
            : false;

        if(!$balanceUpdate || !$carryUpdate || !$auditResult) {
            DB_Txn_Rollback($db);
            $skipped_count++;
        } else {
            DB_Txn_Commit($db);
            $expired_count++;
        }
    }
    prnMsg(sprintf(_('Expired %d carryover records; %d could not be processed.'), $expired_count, $skipped_count), 'success');
}

if(isset($_POST['delete_carryover'])) {
    $carryover_id = isset($_POST['carryover_id']) ? (int)$_POST['carryover_id'] : 0;
    DB_Txn_Begin($db);
    $carryoverResult = DB_query("SELECT * FROM prlleavecarrovers
                                 WHERE carryover_id = $carryover_id
                                 FOR UPDATE", $db, '', '', false, false);
    $carryover = $carryoverResult ? DB_fetch_array($carryoverResult) : false;

    if(!$carryover || $carryover['status'] !== 'ACTIVE' ||
       (float)$carryover['days_used'] > 0 || (float)$carryover['days_forfeited'] > 0) {
        DB_Txn_Rollback($db);
        prnMsg(_('Only unused active carryover records can be reversed.'), 'error');
    } else {
        $pfno = DB_escape_string($carryover['pfno']);
        $leaveTypeId = (int)$carryover['leavetype_id'];
        $toYear = (int)$carryover['to_year'];
        $pendingResult = DB_query("SELECT COUNT(*) AS pending_count
                                   FROM prlleaveapplications
                                   WHERE pfno = '$pfno' AND leavetype_id = $leaveTypeId AND year = $toYear
                                     AND status IN ('PENDING', 'PENDING_HOD', 'PENDING_HR')", $db, '', '', false, false);
        $pendingRow = $pendingResult ? DB_fetch_array($pendingResult) : false;
        $balanceResult = DB_query("SELECT balance_id, entitled_days, carried_over_days, used_days, pending_days, encashed_days
                                   FROM prlleavebalances
                                   WHERE pfno = '$pfno' AND leavetype_id = $leaveTypeId AND year = $toYear
                                   FOR UPDATE", $db, '', '', false, false);
        $balance = $balanceResult ? DB_fetch_array($balanceResult) : false;

        if(!$pendingRow || (int)$pendingRow['pending_count'] > 0 || !$balance ||
           (float)$balance['carried_over_days'] < (float)$carryover['days_carried']) {
            DB_Txn_Rollback($db);
            prnMsg(_('The carryover cannot be reversed because a leave request is pending or the balance no longer matches the carryover record.'), 'error');
        } else {
            $newCarry = max(0, (float)$balance['carried_over_days'] - (float)$carryover['days_carried']);
            $newAvailable = max(0, (float)$balance['entitled_days'] + $newCarry -
                (float)$balance['used_days'] - (float)$balance['pending_days'] - (float)$balance['encashed_days']);
            $balanceUpdate = DB_query("UPDATE prlleavebalances
                                       SET carried_over_days = " . number_format($newCarry, 2, '.', '') . ",
                                           available_days = " . number_format($newAvailable, 2, '.', '') . "
                                       WHERE balance_id = " . (int)$balance['balance_id'], $db, '', '', false, false);
            $deleteResult = $balanceUpdate ? DB_query("DELETE FROM prlleavecarrovers
                                                       WHERE carryover_id = $carryover_id AND status = 'ACTIVE'", $db, '', '', false, false) : false;
            $userId = DB_escape_string(isset($_SESSION['UserID']) ? $_SESSION['UserID'] : 'SYSTEM');
            $auditResult = $deleteResult ? DB_query("INSERT INTO prlleaveaudit
                (audit_table, audit_action, record_id, pfno, field_name, old_value, new_value, user_id, ip_address, user_agent)
                VALUES ('prlleavecarrovers', 'DELETE', '$carryover_id', '$pfno', 'carryover_reversal',
                        '" . DB_escape_string('days_carried=' . number_format((float)$carryover['days_carried'], 2, '.', '')) . "',
                        'reversed',
                        '$userId',
                        '" . DB_escape_string(isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '') . "',
                        '" . DB_escape_string(isset($_SERVER['HTTP_USER_AGENT']) ? substr($_SERVER['HTTP_USER_AGENT'], 0, 255) : '') . "')",
                $db, '', '', false, false) : false;

            if(!$balanceUpdate || !$deleteResult || !$auditResult) {
                DB_Txn_Rollback($db);
                prnMsg(_('Carryover reversal and audit logging failed. No changes were committed.'), 'error');
            } else {
                DB_Txn_Commit($db);
                prnMsg(_('Carryover record reversed and balance audit recorded.'), 'success');
            }
        }
    }
}

$from_year = (int)$_POST['carryover_year'];
$to_year = $from_year + 1;

echo '<div class="container-fluid">';
echo '<p class="page_title_text"><img src="'.$RootPath.'/css/'.$Theme.'/images/maintenance.png" title="' . _('Carryover') . '" alt="" /> ' . $Title . '</p>';

echo '<div class="row">';
echo '<div class="col-md-4">';

echo '<div class="card mb-3">';
echo '<div class="card-header bg-primary text-white">';
echo '<h5 class="mb-0">' . _('Process Carryover') . '</h5>';
echo '</div>';
echo '<div class="card-body">';
echo '<form method="post">';
echo '<input type="hidden" name="FormID" value="' . $_SESSION['FormID'] . '" />';
echo '<table class="table table-sm">';
echo '<tr><td>' . _('From Year') . '</td><td>';
echo '<select name="carryover_year" class="form-control">';
for($y = date('Y') - 3; $y <= date('Y') - 1; $y++) {
    $selected = ($y == $from_year) ? ' selected' : '';
    echo '<option value="' . $y . '"' . $selected . '>' . $y . '</option>';
}
echo '</select></td></tr>';
echo '<tr><td>' . _('To Year') . '</td><td><input type="text" class="form-control" value="' . $to_year . '" readonly /></td></tr>';
echo '<tr><td colspan="2"><small class="text-muted">The leave type limit applies. A zero maximum means all available eligible quantity is carried forward. Statutory annual leave carryover expires 18 months after the end of the leave-earning year.</small></td></tr>';
echo '<tr><td colspan="2">';
echo '<p class="text-muted small">This carries forward only unused entitlement earned in the selected year. Previously carried leave retains its original expiry date.</p>';
echo '</td></tr>';
echo '<tr><td colspan="2"><input type="submit" name="process_carryover" value="' . _('Process Carryover') . '" class="btn btn-success btn-block" /></td></tr>';
echo '</table>';
echo '</form>';
echo '</div></div>';

echo '<div class="card">';
echo '<div class="card-header bg-warning text-dark">';
echo '<h5 class="mb-0">' . _('Expire Carryover') . '</h5>';
echo '</div>';
echo '<div class="card-body">';
echo '<form method="post">';
echo '<input type="hidden" name="FormID" value="' . $_SESSION['FormID'] . '" />';
echo '<table class="table table-sm">';
echo '<tr><td>' . _('Year') . '</td><td>';
echo '<select name="expire_year" class="form-control">';
for($y = date('Y') - 2; $y <= date('Y'); $y++) {
    echo '<option value="' . $y . '">' . $y . '</option>';
}
echo '</select></td></tr>';
echo '<tr><td colspan="2"><input type="submit" name="expire_carryover" value="' . _('Expire Unused Carryover') . '" class="btn btn-warning btn-block" /></td></tr>';
echo '</table>';
echo '</form>';
echo '</div></div>';
echo '</div>';

echo '<div class="col-md-8">';
echo '<h5>' . _('Carryover Summary for ') . $from_year . ' -> ' . $to_year . '</h5>';

$sql = "SELECT lc.*, 
        CONCAT(e.fname, ' ', e.mname, ' ', e.lname) as emp_name,
        lt.leavetype_name, lt.color_code, lt.entitlement_unit
        FROM prlleavecarrovers lc
        INNER JOIN prlemployeemaster e ON lc.pfno = e.pf_no
        INNER JOIN prlleavetypes lt ON lc.leavetype_id = lt.leavetype_id
        WHERE lc.from_year = $from_year AND lc.to_year = $to_year
        ORDER BY lc.status, lt.leavetype_name";
$result = DB_query($sql, $db);

echo '<div class="table-responsive">';
echo '<table class="table table-bordered table-striped">';
echo '<thead class="thead-dark"><tr>';
echo '<th>' . _('Employee') . '</th>';
echo '<th>' . _('Leave Type') . '</th>';
echo '<th>' . _('Quantity Carried') . '</th>';
echo '<th>' . _('Unit') . '</th>';
echo '<th>' . _('Quantity Used') . '</th>';
echo '<th>' . _('Quantity Forfeited') . '</th>';
echo '<th>' . _('Expiry Date') . '</th>';
echo '<th>' . _('Status') . '</th>';
echo '<th>' . _('Actions') . '</th>';
echo '</tr></thead><tbody>';

while($row = DB_fetch_array($result)) {
    echo '<tr style="border-left: 4px solid ' . $row['color_code'] . ';">';
    echo '<td>' . $row['emp_name'] . '</td>';
    echo '<td>' . $row['leavetype_name'] . '</td>';
    echo '<td class="text-right">' . number_format((float)$row['days_carried'], 2) . '</td>';
    echo '<td>' . strtolower(str_replace('_', ' ', $row['entitlement_unit'])) . '</td>';
    echo '<td class="text-right">' . number_format((float)$row['days_used'], 2) . '</td>';
    echo '<td class="text-right">' . number_format((float)$row['days_forfeited'], 2) . '</td>';
    echo '<td>' . ConvertSQLDate($row['expiry_date']) . '</td>';
    echo '<td><span class="badge badge-' . ($row['status'] == 'ACTIVE' ? 'success' : ($row['status'] == 'EXPIRED' ? 'danger' : 'info')) . '">' . $row['status'] . '</span></td>';
    echo '<td>';
    if($row['status'] == 'ACTIVE') {
        echo '<form method="post" style="display:inline;" onsubmit="return confirm(\'' . _('Reverse this unused carryover?') . '\');">';
        echo '<input type="hidden" name="FormID" value="' . htmlspecialchars($_SESSION['FormID'], ENT_QUOTES, 'UTF-8') . '" />';
        echo '<input type="hidden" name="carryover_id" value="' . (int)$row['carryover_id'] . '" />';
        echo '<button type="submit" name="delete_carryover" value="1" class="btn btn-xs btn-danger" title="' . _('Reverse carryover') . '"><i class="fas fa-undo"></i></button>';
        echo '</form>';
    }
    echo '</td>';
    echo '</tr>';
    
}


if(DB_num_rows($result) == 0) {
    echo '<tr><td colspan="9" class="text-center text-muted">' . _('No carryover records found for this period') . '</td></tr>';
}
echo '</tbody></table>';
echo '</div>';

echo '<h5>' . _('Carryover by Leave Type') . '</h5>';
$summary_sql = "SELECT lt.leavetype_name, lt.color_code, lt.entitlement_unit,
                SUM(lc.days_carried) as total_carried,
                SUM(lc.days_used) as total_used,
                SUM(lc.days_forfeited) as total_forfeited,
                COUNT(DISTINCT lc.pfno) as employees
                FROM prlleavecarrovers lc
                INNER JOIN prlleavetypes lt ON lc.leavetype_id = lt.leavetype_id
                WHERE lc.from_year = $from_year AND lc.to_year = $to_year
                GROUP BY lc.leavetype_id, lt.leavetype_name, lt.entitlement_unit";
$summary_result = DB_query($summary_sql, $db);

echo '<div class="table-responsive">';
echo '<table class="table table-bordered">';
echo '<thead class="thead-dark"><tr>';
echo '<th>' . _('Leave Type') . '</th>';
echo '<th>' . _('Unit') . '</th>';
echo '<th>' . _('Employees') . '</th>';
echo '<th>' . _('Total Carried') . '</th>';
echo '<th>' . _('Total Used') . '</th>';
echo '<th>' . _('Total Forfeited') . '</th>';
echo '</tr></thead><tbody>';
while($row = DB_fetch_array($summary_result)) {
    echo '<tr>';
    echo '<td><span class="badge" style="background-color: ' . $row['color_code'] . '; color: white;">&nbsp;</span> ' . $row['leavetype_name'] . '</td>';
    echo '<td>' . strtolower(str_replace('_', ' ', $row['entitlement_unit'])) . '</td>';
    echo '<td class="text-center">' . $row['employees'] . '</td>';
    echo '<td class="text-right">' . $row['total_carried'] . '</td>';
    echo '<td class="text-right">' . $row['total_used'] . '</td>';
    echo '<td class="text-right">' . $row['total_forfeited'] . '</td>';
    echo '</tr>';
}
echo '</tbody></table>';
echo '</div>';
echo '</div></div>';

include('includes/footer.inc');
?>
