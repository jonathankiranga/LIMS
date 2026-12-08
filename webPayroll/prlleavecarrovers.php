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
                             GREATEST(0, lb.entitled_days - GREATEST(0, lb.used_days + lb.pending_days + lb.encashed_days - lb.carried_over_days)) AS current_year_available,
                             lt.max_carryover_days, lt.allow_carryover, lt.default_quantity,
                             lt.pro_rata_applicable, lt.entitlement_unit, e.dateemployed
                      FROM prlleavebalances lb
                      INNER JOIN prlleavetypes lt ON lb.leavetype_id = lt.leavetype_id
                      INNER JOIN prlemployeemaster e ON lb.pfno = e.pf_no
                      WHERE lb.year = $from_year
                        AND GREATEST(0, lb.entitled_days - GREATEST(0, lb.used_days + lb.pending_days + lb.encashed_days - lb.carried_over_days)) > 0
                        AND lt.allow_carryover = 1
                        AND lt.active = 1
                        AND NOT EXISTS (
                            SELECT 1 FROM prlleavecarrovers lc
                            WHERE lc.pfno = lb.pfno
                              AND lc.leavetype_id = lb.leavetype_id
                              AND lc.from_year = $from_year
                              AND lc.to_year = $to_year
                        )";
    $result = DB_query($employees_sql, $db);

    $processed = 0;
    while($row = DB_fetch_array($result)) {
        $max_allowed = (float)$row['max_carryover_days'];
        $carryover_quantity = $max_allowed > 0 ? min((float)$row['current_year_available'], $max_allowed) : (float)$row['current_year_available'];

        if($carryover_quantity > 0) {
            $check_sql = "SELECT balance_id FROM prlleavebalances
                          WHERE pfno = '" . addslashes($row['pfno']) . "'
                            AND leavetype_id = " . (int)$row['leavetype_id'] . "
                            AND year = $to_year";
            $check_result = DB_query($check_sql, $db);

            if(DB_num_rows($check_result) > 0) {
                DB_query("UPDATE prlleavebalances
                          SET carried_over_days = carried_over_days + " . $carryover_quantity . ",
                              available_days = GREATEST(0, entitled_days + carried_over_days + " . $carryover_quantity . " - used_days - pending_days - encashed_days)
                          WHERE pfno = '" . addslashes($row['pfno']) . "'
                            AND leavetype_id = " . (int)$row['leavetype_id'] . "
                            AND year = $to_year", $db);
            } else {
                $entitled = (float)$row['default_quantity'];
                if($row['pro_rata_applicable']) {
                    $yearStart = strtotime($to_year . '-01-01');
                    $yearEnd = strtotime($to_year . '-12-31');
                    $empStart = !empty($row['dateemployed']) ? strtotime($row['dateemployed']) : false;
                    if(!$empStart) {
                        $monthsWorked = 12;
                    } elseif($empStart > $yearEnd) {
                        $monthsWorked = 0;
                    } elseif($empStart <= $yearStart) {
                        $monthsWorked = 12;
                    } else {
                        $monthsWorked = 12 - (int)date('n', $empStart) + ((int)date('j', $empStart) == 1 ? 1 : 0);
                    }
                    $monthsWorked = max(0, min(12, $monthsWorked));
                    $entitled = round(((float)$row['default_quantity'] / 12) * $monthsWorked, 2);
                }
                $available = max(0, $entitled + $carryover_quantity);
                $sql = sprintf("INSERT INTO prlleavebalances
                    (pfno, leavetype_id, year, entitled_days, carried_over_days, used_days, pending_days, available_days)
                    VALUES ('%s', %d, %d, %.2f, %.2f, 0, 0, %.2f)",
                    addslashes($row['pfno']), (int)$row['leavetype_id'], $to_year,
                    $entitled, $carryover_quantity, $available
                );
                DB_query($sql, $db);
            }

            $expiry_date = date('Y-m-d', strtotime("+18 months", strtotime("$from_year-12-31")));
            $sql = sprintf("INSERT INTO prlleavecarrovers (pfno, leavetype_id, from_year, to_year, days_carried, expiry_date)
                            VALUES ('%s', %d, %d, %d, %.2f, '%s')",
                addslashes($row['pfno']), (int)$row['leavetype_id'], $from_year, $to_year, $carryover_quantity, $expiry_date
            );
            DB_query($sql, $db);
            $processed++;
        }
    }
    prnMsg(sprintf(_('Processed carryover for %d employee leave balances'), $processed), 'success');
}
if(isset($_POST['expire_carryover'])) {
    $expiry_year = (int)$_POST['expire_year'];
    $expired_result = DB_query("SELECT * FROM prlleavecarrovers
                                WHERE to_year = $expiry_year
                                  AND status = 'ACTIVE'
                                  AND expiry_date < CURDATE()", $db);
    $expired_count = 0;
    while($expired = DB_fetch_array($expired_result)) {
        $remaining = max(0, (float)$expired['days_carried'] - (float)$expired['days_used'] - (float)$expired['days_forfeited']);
        $pfno = addslashes($expired['pfno']);
        $leavetype_id = (int)$expired['leavetype_id'];
        if($remaining > 0) {
            DB_query("UPDATE prlleavebalances
                      SET carried_over_days = GREATEST(0, carried_over_days - $remaining),
                          available_days = GREATEST(0, entitled_days + GREATEST(0, carried_over_days - $remaining) - used_days - pending_days - encashed_days)
                      WHERE pfno = '$pfno' AND leavetype_id = $leavetype_id AND year = $expiry_year", $db);
        }
        DB_query("UPDATE prlleavecarrovers
                  SET status = 'EXPIRED', days_forfeited = days_forfeited + $remaining
                  WHERE carryover_id = " . (int)$expired['carryover_id'] . " AND status = 'ACTIVE'", $db);
        $expired_count++;
    }
    prnMsg(sprintf(_('Expired %d carryover records and released unused balances'), $expired_count), 'success');
}
if(isset($_GET['delete'])) {
    $carryover_id = (int)$_GET['delete'];
    $carryover_result = DB_query("SELECT * FROM prlleavecarrovers WHERE carryover_id = $carryover_id", $db);
    $carryover = DB_fetch_array($carryover_result);
    if($carryover && $carryover['status'] == 'ACTIVE' && (float)$carryover['days_used'] <= 0) {
        $carried = (float)$carryover['days_carried'];
        DB_query("UPDATE prlleavebalances
                  SET carried_over_days = GREATEST(0, carried_over_days - $carried),
                      available_days = GREATEST(0, entitled_days + GREATEST(0, carried_over_days - $carried) - used_days - pending_days - encashed_days)
                  WHERE pfno = '" . addslashes($carryover['pfno']) . "'
                    AND leavetype_id = " . (int)$carryover['leavetype_id'] . "
                    AND year = " . (int)$carryover['to_year'], $db);
        DB_query("DELETE FROM prlleavecarrovers WHERE carryover_id = $carryover_id", $db);
        prnMsg(_('Carryover record deleted and balance reversed'), 'success');
    } else {
        prnMsg(_('Only unused active carryover records can be deleted'), 'error');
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
        echo '<a href="?delete=' . $row['carryover_id'] . '" class="btn btn-xs btn-danger" onclick="return confirm(\'' . _('Delete this carryover?') . '\');"><i class="fas fa-trash"></i></a>';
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
