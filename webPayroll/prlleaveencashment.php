<?php
include('includes/session.inc');
$Title = _('Leave Encashment Processing');
include('includes/header.inc');
include('ExtFunc/Payrollfunctions.php');

if(isset($_POST['submit_encashment'])) {
    $pfno = isset($_POST['pfno']) ? DB_escape_string(trim((string)$_POST['pfno'])) : '';
    $leavetype_id = isset($_POST['leavetype_id']) ? (int)$_POST['leavetype_id'] : 0;
    $requested_quantity = isset($_POST['days_to_encash']) && is_numeric($_POST['days_to_encash'])
        ? (float)$_POST['days_to_encash'] : 0;

    if($pfno === '' || $leavetype_id < 1 || $requested_quantity <= 0) {
        prnMsg(_('Employee, leave type and a positive quantity are required'), 'error');
    } else {
        $year = (int)date('Y');
        DB_Txn_Begin($db);
        $bal_result = DB_query("SELECT available_days, entitled_days, carried_over_days, used_days, pending_days, encashed_days
                                FROM prlleavebalances
                                WHERE pfno = '$pfno' AND leavetype_id = $leavetype_id AND year = $year
                                FOR UPDATE", $db, '', '', false, false);
        $bal = $bal_result ? DB_fetch_array($bal_result) : false;
        $lt_result = DB_query("SELECT encashable, max_encashment_days, entitlement_unit, pay_percentage
                               FROM prlleavetypes
                               WHERE leavetype_id = $leavetype_id AND active = 1", $db, '', '', false, false);
        $lt = $lt_result ? DB_fetch_array($lt_result) : false;
        $available = $bal
            ? max(0, (float)$bal['entitled_days'] + (float)$bal['carried_over_days'] - (float)$bal['used_days']
                - (float)$bal['pending_days'] - (float)$bal['encashed_days'])
            : 0;

        $validationError = '';
        if(!$lt || !$lt['encashable'] || $lt['entitlement_unit'] !== 'WORKING_DAYS') {
            $validationError = _('Only active encashable working-day leave types can be encashed');
        } elseif(!$bal || $requested_quantity > $available) {
            $validationError = _('Insufficient available leave balance for encashment');
        } elseif((float)$lt['max_encashment_days'] > 0 && $requested_quantity > (float)$lt['max_encashment_days']) {
            $validationError = _('The requested quantity exceeds the maximum configured encashment limit for this leave type');
        }

        if($validationError !== '') {
            DB_Txn_Rollback($db);
            prnMsg($validationError, 'error');
        } else {
            $emp = GetEmployeeRecord($pfno);
            $daily_rate = $emp ? (float)$emp['basicpay'] / 30 : 0;
            if($daily_rate <= 0) {
                DB_Txn_Rollback($db);
                prnMsg(_('The employee basic pay is missing or invalid. Encashment was not submitted.'), 'error');
            } else {
                $gross_amount = $daily_rate * $requested_quantity * ((float)$lt['pay_percentage'] / 100);
                $ref = 'EN' . date('Ymd') . strtoupper(substr(bin2hex(random_bytes(5)), 0, 6));
                $insert = sprintf("INSERT INTO prlleaveencashments
                    (encashment_ref, pfno, leavetype_id, days_encashed, daily_rate, gross_amount,
                     tax_deducted, net_amount, status, request_date)
                    VALUES ('%s', '%s', %d, %.2f, %.2f, %.2f, 0, %.2f, 'PENDING', CURDATE())",
                    DB_escape_string($ref), $pfno, $leavetype_id, $requested_quantity,
                    $daily_rate, $gross_amount, $gross_amount
                );
                $insertResult = DB_query($insert, $db, '', '', false, false);
                $balanceUpdate = $insertResult ? DB_query("UPDATE prlleavebalances
                    SET pending_days = pending_days + $requested_quantity,
                        available_days = GREATEST(0, entitled_days + carried_over_days - used_days
                            - (pending_days + $requested_quantity) - encashed_days)
                    WHERE pfno = '$pfno' AND leavetype_id = $leavetype_id AND year = $year", $db, '', '', false, false) : false;

                if(!$insertResult || !$balanceUpdate || mysqli_affected_rows($db) !== 1) {
                    DB_Txn_Rollback($db);
                    prnMsg(_('The encashment request and leave reservation could not both be saved. No changes were committed.'), 'error');
                } else {
                    DB_Txn_Commit($db);
                    prnMsg(sprintf(_('Encashment request for %.2f working days submitted for approval. Ref: %s. Estimated amount: KES %s'),
                        $requested_quantity, $ref, number_format($gross_amount, 2)), 'success');
                    unset($_POST);
                }
            }
        }
    }
}
if(isset($_POST['approve_encashment'])) {
    $encashment_id = isset($_POST['encashment_id']) ? (int)$_POST['encashment_id'] : 0;
    $status = strtoupper(isset($_POST['encashment_status']) ? $_POST['encashment_status'] : '');
    $rejection_reason = isset($_POST['rejection_reason']) ? DB_escape_string($_POST['rejection_reason']) : '';

    if($encashment_id < 1 || !in_array($status, array('APPROVED', 'REJECTED'), true)) {
        prnMsg(_('Invalid encashment decision'), 'error');
    } else {
        DB_Txn_Begin($db);
        $enc_result = DB_query("SELECT pfno, leavetype_id, days_encashed, request_date, status
                                FROM prlleaveencashments
                                WHERE encashment_id = $encashment_id
                                FOR UPDATE", $db, '', '', false, false);
        $enc = $enc_result ? DB_fetch_array($enc_result) : false;

        if(!$enc || $enc['status'] !== 'PENDING') {
            DB_Txn_Rollback($db);
            prnMsg(_('This encashment request has already been processed or no longer exists.'), 'error');
        } else {
            $pfno = DB_escape_string($enc['pfno']);
            $leavetype_id = (int)$enc['leavetype_id'];
            $quantity = (float)$enc['days_encashed'];
            $year = (int)date('Y', strtotime($enc['request_date']));

            $balance_result = DB_query("SELECT entitled_days, carried_over_days, used_days, pending_days, encashed_days
                                        FROM prlleavebalances
                                        WHERE pfno = '$pfno' AND leavetype_id = $leavetype_id AND year = $year
                                        FOR UPDATE", $db, '', '', false, false);
            $balance = $balance_result ? DB_fetch_array($balance_result) : false;

            if(!$balance || (float)$balance['pending_days'] < $quantity) {
                DB_Txn_Rollback($db);
                prnMsg(_('The matching pending leave reservation could not be verified. No encashment changes were made.'), 'error');
            } else {
                $balanceSql = $status === 'APPROVED'
                    ? "UPDATE prlleavebalances
                       SET pending_days = pending_days - $quantity,
                           encashed_days = encashed_days + $quantity,
                           available_days = GREATEST(0, entitled_days + carried_over_days - used_days
                               - (pending_days - $quantity) - (encashed_days + $quantity))
                       WHERE pfno = '$pfno' AND leavetype_id = $leavetype_id AND year = $year
                         AND pending_days >= $quantity"
                    : "UPDATE prlleavebalances
                       SET pending_days = pending_days - $quantity,
                           available_days = GREATEST(0, entitled_days + carried_over_days - used_days
                               - (pending_days - $quantity) - encashed_days)
                       WHERE pfno = '$pfno' AND leavetype_id = $leavetype_id AND year = $year
                         AND pending_days >= $quantity";
                $balanceUpdate = DB_query($balanceSql, $db, '', '', false, false);

                $requestSql = sprintf("UPDATE prlleaveencashments SET
                                       status = '%s',
                                       approval_date = CURDATE(),
                                       approved_by = '%s',
                                       rejection_reason = '%s'
                                       WHERE encashment_id = %d AND status = 'PENDING'",
                    $status,
                    DB_escape_string(isset($_SESSION['UserID']) ? $_SESSION['UserID'] : ''),
                    $rejection_reason,
                    $encashment_id
                );
                $requestUpdate = $balanceUpdate
                    ? DB_query($requestSql, $db, '', '', false, false)
                    : false;

                if(!$balanceUpdate || !$requestUpdate || mysqli_affected_rows($db) !== 1) {
                    DB_Txn_Rollback($db);
                    prnMsg(_('Encashment approval could not be completed. No changes were committed.'), 'error');
                } else {
                    DB_Txn_Commit($db);
                    prnMsg(_('Encashment request status updated'), 'success');
                }
            }
        }
    }
}

echo '<div class="container-fluid">';
echo '<p class="page_title_text"><img src="'.$RootPath.'/css/'.$Theme.'/images/transactions.png" title="' . _('Encashment') . '" alt="" /> ' . $Title . '</p>';

echo '<ul class="nav nav-tabs mb-3">';
echo '<li class="nav-item"><a class="nav-link active" href="#new" data-toggle="tab">' . _('New Request') . '</a></li>';
echo '<li class="nav-item"><a class="nav-link" href="#pending" data-toggle="tab">' . _('Pending Approval') . '</a></li>';
echo '<li class="nav-item"><a class="nav-link" href="#history" data-toggle="tab">' . _('History') . '</a></li>';
echo '</ul>';

echo '<div class="tab-content">';

echo '<div class="tab-pane active" id="new">';
echo '<div class="row">';
echo '<div class="col-md-6">';
echo '<form method="post">';
echo '<input type="hidden" name="FormID" value="' . $_SESSION['FormID'] . '" />';
echo '<table class="table table-bordered">';
echo '<tr><th colspan="2">' . _('New Encashment Request') . '</th></tr>';

echo '<tr><td>' . _('Employee') . '</td><td>';
echo '<select name="pfno" class="form-control select2" required>';
echo '<option value="">-- Select Employee --</option>';
$employee_result = DB_query("SELECT pf_no, fname, mname, lname, Inactive
                             FROM prlemployeemaster
                             ORDER BY fname, mname, lname, pf_no", $db);
$employee_count = 0;
$total_employee_count = 0;
while($emp = DB_fetch_array($employee_result)) {
    $total_employee_count++;
    /* NULL and 0 both represent active employees in prlemployeemaster. */
    if($emp['Inactive'] !== null && (int)$emp['Inactive'] !== 0) {
        continue;
    }
    $employee_count++;
    $emp_name = trim($emp['fname'] . ' ' . $emp['mname'] . ' ' . $emp['lname']);
    echo '<option value="' . htmlspecialchars($emp['pf_no'], ENT_QUOTES, 'UTF-8') . '">' .
         htmlspecialchars($emp['pf_no'] . ' - ' . $emp_name, ENT_QUOTES, 'UTF-8') . '</option>';
}
if($employee_count == 0) {
    $database_result = DB_query("SELECT DATABASE() AS database_name", $db);
    $database_row = DB_fetch_array($database_result);
    $connected_database = isset($database_row['database_name']) ? $database_row['database_name'] : 'unknown';
    echo '<option value="" disabled>No active employees found in ' .
         htmlspecialchars($connected_database, ENT_QUOTES, 'UTF-8') .
         ' (employee records: ' . (int)$total_employee_count . ')</option>';
}
echo '</select>';
echo '</td></tr>';

echo '<tr><td>' . _('Leave Type to Encash') . '</td><td>';
echo '<select name="leavetype_id" class="form-control" required>';
echo '<option value="">-- Select Leave Type --</option>';
$lt_result = DB_query("SELECT leavetype_id, leavetype_name, color_code, encashable, entitlement_unit, pay_percentage FROM prlleavetypes WHERE active = 1 AND encashable = 1 AND entitlement_unit = 'WORKING_DAYS' ORDER BY leavetype_name", $db);
while($lt = DB_fetch_array($lt_result)) {
    echo '<option value="' . $lt['leavetype_id'] . '" style="color: ' . $lt['color_code'] . ';">' . $lt['leavetype_name'] . ' (' . number_format((float)$lt['pay_percentage'], 0) . '% pay)</option>';
}
echo '</select>';
echo '</td></tr>';

echo '<tr><td>' . _('Working Days to Encash') . '</td><td>';
echo '<input type="number" name="days_to_encash" class="form-control" min="1" value="1" required />';
echo '<small class="text-muted">Only leave types configured as encashable and measured in working days are eligible. The configured leave-type limit applies.</small>';
echo '</td></tr>';

echo '<tr><td colspan="2"><input type="submit" name="submit_encashment" value="' . _('Process Encashment') . '" class="btn btn-success btn-block" /></td></tr>';
echo '</table>';
echo '</form>';
echo '</div>';

echo '<div class="col-md-6">';
echo '<div class="card">';
echo '<div class="card-header bg-info text-white">';
echo '<h5 class="mb-0">' . _('Encashment Policy') . '</h5>';
echo '</div>';
echo '<div class="card-body">';
echo '<ul>';
echo '<li>Only leave types marked encashable and measured in working days can be encashed</li>';
echo '<li>Maximum quantity is controlled by the leave type configuration and company policy; Kenyan law does not prescribe a universal seven-day cap</li>';
echo '<li>Encashment is calculated at daily rate (Basic Pay / 30)</li>';
echo '<li>Approved amounts remain subject to applicable payroll tax treatment</li>';
echo '<li>Requests remain pending until an authorised approver approves or rejects them</li>';

echo '</ul>';
echo '<hr/><h6>Leave Encashment Rates</h6>';
echo '<table class="table table-sm">';
echo '<thead><tr><th>Leave Type</th><th>Encashable</th><th>Unit</th><th>Pay %</th><th>Max Quantity</th></tr></thead><tbody>';
$encash_result = DB_query("SELECT leavetype_name, encashable, max_encashment_days, entitlement_unit, pay_percentage FROM prlleavetypes WHERE active = 1 ORDER BY leavetype_name", $db);
while($row = DB_fetch_array($encash_result)) {
    echo '<tr>';
    echo '<td>' . $row['leavetype_name'] . '</td>';
    echo '<td>' . ($row['encashable'] ? '<span class="badge badge-success">Yes</span>' : '<span class="badge badge-secondary">No</span>') . '</td>';
    echo '<td>' . strtolower(str_replace('_', ' ', $row['entitlement_unit'])) . '</td>';
    echo '<td>' . number_format((float)$row['pay_percentage'], 0) . '%</td>';
    echo '<td>' . ($row['max_encashment_days'] ?: 'Per policy') . '</td>';
    echo '</tr>';
}
echo '</tbody></table>';
echo '</div></div>';
echo '</div>';
echo '</div>';
echo '</div>';

echo '<div class="tab-pane" id="pending">';
$pending_result = DB_query("SELECT le.*, CONCAT(e.fname, ' ', e.mname, ' ', e.lname) as emp_name, lt.leavetype_name
                           FROM prlleaveencashments le
                           INNER JOIN prlemployeemaster e ON le.pfno = e.pf_no
                           INNER JOIN prlleavetypes lt ON le.leavetype_id = lt.leavetype_id
                           WHERE le.status = 'PENDING'
                           ORDER BY le.request_date DESC", $db);

echo '<div class="table-responsive">';
echo '<table class="table table-bordered">';
echo '<thead class="thead-dark"><tr>';
echo '<th>' . _('Ref') . '</th>';
echo '<th>' . _('Employee') . '</th>';
echo '<th>' . _('Leave Type') . '</th>';
echo '<th>' . _('Working Days') . '</th>';
echo '<th>' . _('Amount') . '</th>';
echo '<th>' . _('Request Date') . '</th>';
echo '<th>' . _('Actions') . '</th>';
echo '</tr></thead><tbody>';
while($row = DB_fetch_array($pending_result)) {
    echo '<tr>';
    echo '<td><strong>' . $row['encashment_ref'] . '</strong></td>';
    echo '<td>' . $row['emp_name'] . '</td>';
    echo '<td>' . $row['leavetype_name'] . '</td>';
    echo '<td class="text-right">' . $row['days_encashed'] . '</td>';
    echo '<td class="text-right">KES ' . number_format($row['gross_amount'], 2) . '</td>';
    echo '<td>' . ConvertSQLDate($row['request_date']) . '</td>';
    echo '<td>';
    echo '<form method="post" style="display:inline;">';
    echo '<input type="hidden" name="encashment_id" value="' . $row['encashment_id'] . '" />';
    echo '<select name="encashment_status" class="form-control form-control-sm" style="width:auto;display:inline;">';
    echo '<option value="APPROVED">Approve</option>';
    echo '<option value="REJECTED">Reject</option>';
    echo '</select> ';
    echo '<input type="text" name="rejection_reason" placeholder="Reason" class="form-control form-control-sm" style="width:150px;display:inline;" /> ';
    echo '<button type="submit" name="approve_encashment" class="btn btn-sm btn-success">Go</button>';
    echo '</form>';
    echo '</td>';
    echo '</tr>';
}
if(DB_num_rows($pending_result) == 0) {
    echo '<tr><td colspan="7" class="text-center text-muted">' . _('No pending encashment requests') . '</td></tr>';
}
echo '</tbody></table>';
echo '</div>';
echo '</div>';

echo '<div class="tab-pane" id="history">';
$history_result = DB_query("SELECT le.*, CONCAT(e.fname, ' ', e.mname, ' ', e.lname) as emp_name, lt.leavetype_name
                            FROM prlleaveencashments le
                            INNER JOIN prlemployeemaster e ON le.pfno = e.pf_no
                            INNER JOIN prlleavetypes lt ON le.leavetype_id = lt.leavetype_id
                            ORDER BY le.request_date DESC LIMIT 50", $db);

echo '<div class="table-responsive">';
echo '<table class="table table-bordered table-striped">';
echo '<thead class="thead-dark"><tr>';
echo '<th>' . _('Ref') . '</th>';
echo '<th>' . _('Employee') . '</th>';
echo '<th>' . _('Leave Type') . '</th>';
echo '<th>' . _('Days') . '</th>';
echo '<th>' . _('Amount') . '</th>';
echo '<th>' . _('Request Date') . '</th>';
echo '<th>' . _('Status') . '</th>';
echo '</tr></thead><tbody>';
while($row = DB_fetch_array($history_result)) {
    $status_class = $row['status'] == 'APPROVED' ? 'success' : ($row['status'] == 'REJECTED' ? 'danger' : 'warning');
    echo '<tr>';
    echo '<td><strong>' . $row['encashment_ref'] . '</strong></td>';
    echo '<td>' . $row['emp_name'] . '</td>';
    echo '<td>' . $row['leavetype_name'] . '</td>';
    echo '<td class="text-right">' . $row['days_encashed'] . '</td>';
    echo '<td class="text-right">KES ' . number_format($row['gross_amount'], 2) . '</td>';
    echo '<td>' . ConvertSQLDate($row['request_date']) . '</td>';
    echo '<td><span class="badge badge-' . $status_class . '">' . _($row['status']) . '</span></td>';
    echo '</tr>';
}
echo '</tbody></table>';
echo '</div>';
echo '</div>';

echo '</div>';
echo '</div>';

echo '<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">';
echo '<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>';
echo '<script>$(document).ready(function() { $(".select2").select2(); });</script>';

include('includes/footer.inc');
?>
