<?php
include('includes/session.inc');

// The filter is a GET form. Read its values on normal page requests as well as
// AJAX requests; otherwise a refreshed/bookmarked URL falls back to the current year.
// Do not override values belonging to the leave assignment, synchronization or edit POST actions.
if (!isset($_POST['assign_leave']) && !isset($_POST['sync_balances']) && !isset($_POST['adjust_balance'])) {
    if (isset($_GET['year']) && (int)$_GET['year'] > 0) {
        $_POST['leave_year'] = (int)$_GET['year'];
    }
    if (isset($_GET['department'])) {
        $_POST['filter_dept'] = $_GET['department'];
    }
}

$Title = _(' Leave Balance Management');
include('includes/header.inc');
include('includes/SQL_CommonFunctions.inc');
include('ExtFunc/Payrollfunctions.php');

if(isset($_POST['assign_leave'])) {
    $year = (int)$_POST['leave_year'];
    $sql = "SELECT pf_no, dateemployed FROM prlemployeemaster 
            WHERE (dateterminated IS NULL OR dateterminated > CURDATE()) 
            AND COALESCE(Inactive, 0) = 0
            AND (freqcode = '1' OR freqcode = '2' OR freqcode = '3')";
    $result = DB_query($sql, $db);
    
    $leave_types_result = DB_query("SELECT leavetype_id, default_quantity, entitlement_unit, pro_rata_applicable FROM prlleavetypes WHERE active = 1", $db);
    $leave_types = [];
    while($lt = DB_fetch_array($leave_types_result)) {
        $leave_types[] = $lt;
    }
    
    $assigned = 0;
    while($emp = DB_fetch_array($result)) {
        $emp_start = strtotime($emp['dateemployed']);
        $year_start = mktime(0, 0, 0, 1, 1, $year);
        $year_end = mktime(0, 0, 0, 12, 31, $year);
        
        $months_worked = 12;
        if(!$emp_start || $emp_start > $year_end) {
            $months_worked = 0;
        } elseif($emp_start > $year_start) {
            $months_worked = 12 - (int)date('n', $emp_start) + ((int)date('j', $emp_start) == 1 ? 1 : 0);
        }
        $months_worked = max(0, min(12, $months_worked));
        
        foreach($leave_types as $lt) {
            $entitled = (float)$lt['default_quantity'];
            
            if($lt['pro_rata_applicable'] && $months_worked < 12) {
                $entitled = round(((float)$lt['default_quantity'] / 12) * $months_worked, 2);
            }
            
            if($entitled > 0) {
                $sql = sprintf("INSERT INTO prlleavebalances (pfno, leavetype_id, year, entitled_days, carried_over_days, used_days, pending_days, available_days)
                    VALUES ('%s', %d, %d, %.2f, 0, 0, 0, %.2f)
                    ON DUPLICATE KEY UPDATE entitled_days = VALUES(entitled_days), available_days = GREATEST(0, VALUES(entitled_days) + carried_over_days - used_days - pending_days - encashed_days)",
                    $emp['pf_no'], $lt['leavetype_id'], $year, $entitled, $entitled
                );
                DB_query($sql, $db);
                $assigned++;
            }
        }
    }
    prnMsg(sprintf(_('Leave assigned to %d employees for year %d'), $assigned, $year), 'success');
}

if(isset($_POST['adjust_balance'])) {
    $balanceId = isset($_POST['balance_id']) ? (int)$_POST['balance_id'] : 0;
    $newEntitled = isset($_POST['entitled_days']) && is_numeric($_POST['entitled_days']) ? (float)$_POST['entitled_days'] : -1;
    $newCarryover = isset($_POST['carried_over_days']) && is_numeric($_POST['carried_over_days']) ? (float)$_POST['carried_over_days'] : -1;

    if($balanceId < 1 || $newEntitled < 0 || $newCarryover < 0) {
        prnMsg(_('Enter valid non-negative entitlement and carryover quantities.'), 'error');
    } else {
        DB_Txn_Begin($db);
        $currentResult = DB_query("SELECT balance_id, pfno, leavetype_id, year, entitled_days,
                                          carried_over_days, used_days, pending_days, encashed_days
                                   FROM prlleavebalances
                                   WHERE balance_id = $balanceId
                                   FOR UPDATE", $db, '', '', false, false);
        $current = $currentResult ? DB_fetch_array($currentResult) : false;

        if(!$current) {
            DB_Txn_Rollback($db);
            prnMsg(_('The selected leave balance no longer exists. No changes were made.'), 'error');
        } else {
            $oldSnapshot = 'entitled_days=' . number_format((float)$current['entitled_days'], 2, '.', '') .
                '; carried_over_days=' . number_format((float)$current['carried_over_days'], 2, '.', '') .
                '; available_days=' . number_format((float)$current['entitled_days'] + (float)$current['carried_over_days'] -
                    (float)$current['used_days'] - (float)$current['pending_days'] - (float)$current['encashed_days'], 2, '.', '');
            $newAvailable = max(0, $newEntitled + $newCarryover - (float)$current['used_days'] -
                (float)$current['pending_days'] - (float)$current['encashed_days']);
            $newSnapshot = 'entitled_days=' . number_format($newEntitled, 2, '.', '') .
                '; carried_over_days=' . number_format($newCarryover, 2, '.', '') .
                '; available_days=' . number_format($newAvailable, 2, '.', '');
            $safePfno = DB_escape_string($current['pfno']);
            $safeUser = DB_escape_string(isset($_SESSION['UserID']) ? $_SESSION['UserID'] : 'SYSTEM');
            $safeOld = DB_escape_string($oldSnapshot);
            $safeNew = DB_escape_string($newSnapshot);
            $ipAddress = DB_escape_string(isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '');
            $userAgent = DB_escape_string(isset($_SERVER['HTTP_USER_AGENT']) ? substr($_SERVER['HTTP_USER_AGENT'], 0, 255) : '');

            $update = DB_query("UPDATE prlleavebalances
                                SET entitled_days = " . number_format($newEntitled, 2, '.', '') . ",
                                    carried_over_days = " . number_format($newCarryover, 2, '.', '') . ",
                                    available_days = " . number_format($newAvailable, 2, '.', '') . "
                                WHERE balance_id = $balanceId", $db, '', '', false, false);
            $audit = $update ? DB_query("INSERT INTO prlleaveaudit
                                (audit_table, audit_action, record_id, pfno, field_name, old_value, new_value,
                                 user_id, ip_address, user_agent)
                                VALUES
                                ('prlleavebalances', 'UPDATE', '$balanceId', '$safePfno',
                                 'manual_balance_adjustment', '$safeOld', '$safeNew',
                                 '$safeUser', '$ipAddress', '$userAgent')", $db, '', '', false, false) : false;

            if(!$update || !$audit) {
                DB_Txn_Rollback($db);
                prnMsg(_('The balance adjustment could not be saved to both the balance and audit trail. No changes were committed.'), 'error');
            } else {
                DB_Txn_Commit($db);
                $_GET['emp'] = isset($_POST['emp']) ? $_POST['emp'] : '';
                $_GET['year'] = isset($_POST['year']) ? (int)$_POST['year'] : (int)date('Y');
                prnMsg(_('Balance updated and audit trail recorded successfully'), 'success');
            }
        }
    }
}

if(isset($_POST['sync_balances'])) {
    $year = (int)$_POST['sync_year'];
    if(syncLeaveBalances($db, $year)) {
        prnMsg(_('Balances reconciled against approved/pending leave applications and encashment transactions.'), 'success');
    } else {
        prnMsg(_('Balance reconciliation failed. No success was reported; check the database error log.'), 'error');
    }
}

function syncLeaveBalances($db, $year) {
    $year = (int)$year;
    $sql = "UPDATE prlleavebalances lb
            LEFT JOIN (
                SELECT la.pfno, la.leavetype_id, la.year,
                       SUM(CASE WHEN la.status IN ('APPROVED', 'COMPLETED') THEN la.applied_days ELSE 0 END) AS used_days,
                       SUM(CASE WHEN la.status IN ('PENDING', 'PENDING_HOD', 'PENDING_HR') THEN la.applied_days ELSE 0 END) AS pending_days
                FROM prlleaveapplications la
                WHERE la.year = $year
                GROUP BY la.pfno, la.leavetype_id, la.year
            ) app ON app.pfno = lb.pfno
                 AND app.leavetype_id = lb.leavetype_id
                 AND app.year = lb.year
            LEFT JOIN (
                SELECT le.pfno, le.leavetype_id, YEAR(le.request_date) AS leave_year,
                       SUM(CASE WHEN le.status = 'PENDING' THEN le.days_encashed ELSE 0 END) AS pending_encashment_days,
                       SUM(CASE WHEN le.status IN ('APPROVED', 'PROCESSED', 'PAID') THEN le.days_encashed ELSE 0 END) AS encashed_days
                FROM prlleaveencashments le
                WHERE YEAR(le.request_date) = $year
                GROUP BY le.pfno, le.leavetype_id, YEAR(le.request_date)
            ) enc ON enc.pfno = lb.pfno
                 AND enc.leavetype_id = lb.leavetype_id
                 AND enc.leave_year = lb.year
            SET lb.used_days = COALESCE(app.used_days, 0),
                lb.pending_days = COALESCE(app.pending_days, 0) + COALESCE(enc.pending_encashment_days, 0),
                lb.encashed_days = COALESCE(enc.encashed_days, 0),
                lb.available_days = GREATEST(0,
                    lb.entitled_days + lb.carried_over_days
                    - COALESCE(app.used_days, 0)
                    - COALESCE(app.pending_days, 0)
                    - COALESCE(enc.pending_encashment_days, 0)
                    - COALESCE(enc.encashed_days, 0)
                )
            WHERE lb.year = $year";
    return DB_query($sql, $db, '', '', false, false);
}

if(!isset($_POST['leave_year'])) {
    $_POST['leave_year'] = date('Y');
}
if(!isset($_POST['filter_dept'])) {
    $_POST['filter_dept'] = '';
}
if(!isset($_POST['filter_employee'])) {
    $_POST['filter_employee'] = '';
}

// Load configured active leave types once; use the same list throughout.
$display_leave_types = [];
$display_leave_types_result = DB_query("SELECT leavetype_id, leavetype_code, leavetype_name, leavetype_name_short, color_code, entitlement_unit, pay_percentage, sort_order FROM prlleavetypes WHERE active = 1 ORDER BY sort_order, leavetype_name", $db);
while($display_leave_type = DB_fetch_array($display_leave_types_result)) {
    $display_leave_types[] = $display_leave_type;
}

echo '<div class="container-fluid">';
echo '<p class="page_title_text"><img src="'.$RootPath.'/css/'.$Theme.'/images/transactions.png" title="' . _('Leave Balances') . '" alt="" /> ' . $Title . '</p>';
echo '<div class="mb-3 text-right"><a class="btn btn-info" href="' . $RootPath . '/prlleavebalances_help.php" target="_blank"><i class="fas fa-question-circle"></i> ' . _('Leave Balances Help') . '</a></div>';

echo '<div class="row">';
echo '<div class="col-md-12">';

echo '<ul class="nav nav-tabs" role="tablist">';
echo '<li class="nav-item"><a class="nav-link active" href="#balances" data-toggle="tab">' . _('Leave Balances') . '</a></li>';
echo '<li class="nav-item"><a class="nav-link" href="#assign" data-toggle="tab">' . _('Assign Leave') . '</a></li>';
echo '<li class="nav-item"><a class="nav-link" href="#reports" data-toggle="tab">' . _('Summary Report') . '</a></li>';
echo '</ul>';

echo '<div class="tab-content">';

echo '<div role="tabpanel" class="tab-pane active" id="balances">';
echo '<form id="leaveBalanceFilter" method="get" class="form-inline mt-3" action="' . $RootPath . '/prlleavebalances.php">';
echo '<div class="form-group mr-2">';
echo '<label class="mr-2">Year:</label>';
echo '<select id="leave_year" name="year" class="form-control">';
for($y = date('Y') - 2; $y <= date('Y') + 1; $y++) {
    $selected = ($y == $_POST['leave_year']) ? ' selected' : '';
    echo '<option value="' . $y . '"' . $selected . '>' . $y . '</option>';
}
echo '</select></div>';
echo '<div class="form-group mr-2">';
echo '<label class="mr-2">Department:</label>';
echo '<select id="filter_dept" name="department" class="form-control">';
echo '<option value="">All Departments</option>';
$departments = sqlGetDepartments();
foreach($departments as $dept) {
    $selected = ($dept['code'] == $_POST['filter_dept']) ? ' selected' : '';
    echo '<option value="' . $dept['code'] . '"' . $selected . '>' . $dept['name'] . '</option>';
}
echo '</select></div>';
echo '<button type="submit" class="btn btn-primary" id="filterLeaveBalances">' . _('Filter') . '</button>';
echo '</form>';

$year = (int)$_POST['leave_year'];
echo '<div id="leaveEmployeeSelector">';
echo '<form method="get" class="form-inline mt-3 mb-3" action="' . $RootPath . '/prlleavebalances.php">';
echo '<input type="hidden" name="year" value="' . $year . '" />';
echo '<label class="mr-2 font-weight-bold">' . _('Select Employee to View or Adjust Balances:') . '</label>';
echo '<select name="emp" class="form-control mr-2" style="min-width:320px;" required>';
echo '<option value="">' . _('Choose an employee...') . '</option>';
$employee_dept_filter = '';
if($_POST['filter_dept'] !== '') {
    $employee_dept_filter = " AND (department = '" . DB_escape_string($_POST['filter_dept']) . "')";
}
$employee_options = DB_query("SELECT pf_no, TRIM(CONCAT(COALESCE(fname,''), ' ', COALESCE(mname,''), ' ', COALESCE(lname,''))) AS emp_name FROM prlemployeemaster WHERE dateemployed IS NOT NULL
        AND dateemployed < DATE_ADD('$year-12-31', INTERVAL 1 DAY)
        AND (
            dateterminated IS NULL
            OR dateterminated = '0000-00-00 00:00:00'
            OR dateterminated >= '$year-01-01'
        )
        $employee_dept_filter
        ORDER BY fname, mname, lname", $db);
while($employee_option = DB_fetch_array($employee_options)) {
    $option_pfno = $employee_option['pf_no'];
    $option_label = trim($employee_option['emp_name']) . ' (' . $option_pfno . ')';
    echo '<option value="' . htmlspecialchars($option_pfno, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($option_label, ENT_QUOTES, 'UTF-8') . '</option>';
}
echo '</select>';
echo '<button type="submit" class="btn btn-secondary">' . _('Open Employee Balances') . '</button>';
echo '</form>';
echo '</div>';
$dept_filter = '';
if($_POST['filter_dept'] !== '') {
    $dept_filter = " AND (e.department = '" . DB_escape_string($_POST['filter_dept']) . "')";
}
echo '<div id="leaveBalancesTable" class="table-responsive mt-3">';
echo '<table class="table table-bordered table-striped table-hover datatable">';
echo '<thead class="thead-dark"><tr>';
echo '<th>' . _('PF No') . '</th>';
echo '<th>' . _('Employee Name') . '</th>';
echo '<th>' . _('Department') . '</th>';
foreach($display_leave_types as $lt) {
    $unit_label = strtolower(str_replace('_', ' ', $lt['entitlement_unit']));
    echo '<th style="background-color: ' . htmlspecialchars($lt['color_code'], ENT_QUOTES, 'UTF-8') . '; color: white;" title="' . htmlspecialchars($unit_label, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($lt['leavetype_name_short'], ENT_QUOTES, 'UTF-8') . '<br><small>' . htmlspecialchars($unit_label, ENT_QUOTES, 'UTF-8') . ' / ' . number_format((float)$lt['pay_percentage'], 0) . '% pay</small></th>';
}
echo '<th>' . _('Actions') . '</th>';
echo '</tr></thead><tbody>';

$sql = "SELECT DISTINCT e.pf_no, 
        CONCAT(e.fname, ' ', e.mname, ' ', e.lname) as emp_name,
        d.name as dept_name,
        e.department
        FROM prlemployeemaster e
        LEFT JOIN prldepartments d ON e.department = d.code
        WHERE e.dateemployed IS NOT NULL
        AND e.dateemployed < DATE_ADD('$year-12-31', INTERVAL 1 DAY)
        AND (
            e.dateterminated IS NULL
            OR e.dateterminated = '0000-00-00 00:00:00'
            OR e.dateterminated >= '$year-01-01'
        )
        $dept_filter
        ORDER BY d.name, emp_name";
$emp_result = DB_query($sql, $db);
$employee_count = DB_num_rows($emp_result);
if($employee_count == 0) {
    echo '<tr><td colspan="' . (4 + count($display_leave_types)) . '" class="text-center text-muted py-4">No active employees match this filter. Check employee status, termination date and department assignments.</td></tr>';
}
while($emp = DB_fetch_array($emp_result)) {
    echo '<tr>';
    echo '<td><strong>' . $emp['pf_no'] . '</strong></td>';
    echo '<td>' . $emp['emp_name'] . '</td>';
    echo '<td>' . ($emp['dept_name'] ?: '-') . '</td>';
    
    foreach($display_leave_types as $lt) {
        $bal_sql = "SELECT entitled_days, carried_over_days, used_days, pending_days, available_days, balance_id
                    FROM prlleavebalances 
                    WHERE pfno = '" . $emp['pf_no'] . "' AND leavetype_id = " . $lt['leavetype_id'] . " AND year = $year";
        $bal_result = DB_query($bal_sql, $db);
        $bal = DB_fetch_array($bal_result);
        
        if($bal) {
            $available = $bal['available_days'];
            $bg_class = '';
            if($available <= 0) {
                $bg_class = 'bg-danger text-white';
            } elseif($available < 5) {
                $bg_class = 'bg-warning';
            }
            echo '<td class="text-center ' . $bg_class . '" data-balance-id="' . $bal['balance_id'] . '">';
            echo '<span title="Entitled: ' . $bal['entitled_days'] . ', Used: ' . $bal['used_days'] . ', Pending: ' . $bal['pending_days'] . '">';
            echo round($available, 1);
            echo '</span>';
            echo '</td>';
        } else {
            echo '<td class="text-center text-muted">-</td>';
        }
    }
    
    echo '<td>';
    echo '<a href="' . $RootPath . '/prlleavebalances.php?emp=' . rawurlencode($emp['pf_no']) . '&year=' . $year . '" class="btn btn-sm btn-secondary">' . _('View / Edit Balances') . '</a>';
    echo '</td>';
    echo '</tr>';
}
echo '</tbody></table>';
if(count($display_leave_types) == 0) {
    echo '<div class="alert alert-warning mt-2">No active leave types are configured. Open Leave Types Configuration, activate or create leave types, then return here.</div>';
}
echo '</div>';
echo '</div>';

echo '<div role="tabpanel" class="tab-pane" id="assign">';
echo '<div class="row mt-3">';
echo '<div class="col-md-6">';
echo '<form method="post">';
echo '<input type="hidden" name="FormID" value="' . $_SESSION['FormID'] . '" />';
echo '<table class="table table-bordered">';
echo '<tr><th colspan="2">' . _('Assign Leave for Year') . '</th></tr>';
echo '<tr><td>' . _('Year') . '</td><td>';
echo '<select name="leave_year" class="form-control">';
for($y = date('Y'); $y <= date('Y') + 1; $y++) {
    echo '<option value="' . $y . '">' . $y . '</option>';
}
echo '</select></td></tr>';
echo '<tr><td colspan="2" class="text-muted"><small>';
echo 'This will assign default leave days to all active employees based on their start date (pro-rata for those who joined mid-year).';
echo '</small></td></tr>';
echo '<tr><td colspan="2"><input type="submit" name="assign_leave" value="' . _('Assign Leave to All Employees') . '" class="btn btn-success btn-block" /></td></tr>';
echo '</table>';
echo '</form>';
echo '</div>';

echo '<div class="col-md-6">';
echo '<form method="post">';
echo '<input type="hidden" name="FormID" value="' . $_SESSION['FormID'] . '" />';
echo '<table class="table table-bordered">';
echo '<tr><th colspan="2">' . _('Sync Balances') . '</th></tr>';
echo '<tr><td>' . _('Year') . '</td><td>';
echo '<select name="sync_year" class="form-control">';
for($y = date('Y') - 1; $y <= date('Y'); $y++) {
    echo '<option value="' . $y . '">' . $y . '</option>';
}
echo '</select></td></tr>';
echo '<tr><td colspan="2" class="text-muted"><small>';
echo 'Recalculate balances based on approved leave applications.';
echo '</small></td></tr>';
echo '<tr><td colspan="2"><input type="submit" name="sync_balances" value="' . _('Sync Balances') . '" class="btn btn-warning btn-block" /></td></tr>';
echo '</table>';
echo '</form>';
echo '</div>';
echo '</div>';
echo '</div>';

echo '<div role="tabpanel" class="tab-pane" id="reports">';
echo '<div class="mt-3">';
echo '<form method="post" class="form-inline mb-3">';
echo '<input type="hidden" name="FormID" value="' . $_SESSION['FormID'] . '" />';
echo '<input type="hidden" name="leave_year" value="' . (int)$_POST['leave_year'] . '" />';
echo '<label class="mr-2">Employee:</label>';
echo '<select name="summary_employee" class="form-control mr-2" style="min-width:260px;">';
echo '<option value="">All Employees (Organisation-wide)</option>';
$summary_employee_options = DB_query("SELECT pf_no, TRIM(CONCAT(COALESCE(fname,''), ' ', COALESCE(mname,''), ' ', COALESCE(lname,''))) AS emp_name FROM prlemployeemaster ORDER BY fname, mname, lname", $db);
while($summary_employee_option = DB_fetch_array($summary_employee_options)) {
    $summary_pfno = $summary_employee_option['pf_no'];
    $summary_label = trim($summary_employee_option['emp_name']) . ' (' . $summary_pfno . ')';
    $summary_selected = (isset($_POST['summary_employee']) && $_POST['summary_employee'] == $summary_pfno) ? ' selected' : '';
    echo '<option value="' . htmlspecialchars($summary_pfno, ENT_QUOTES, 'UTF-8') . '"' . $summary_selected . '>' . htmlspecialchars($summary_label, ENT_QUOTES, 'UTF-8') . '</option>';
}
echo '</select>';
echo '<button type="submit" class="btn btn-primary">' . _('View Summary') . '</button>';
echo '</form>';

$summary_employee_filter = '';
if(isset($_POST['summary_employee']) && $_POST['summary_employee'] !== '') {
    $summary_employee_filter = " AND lb.pfno = '" . DB_escape_string($_POST['summary_employee']) . "'";
}

$summary_sql = "SELECT 
    lt.leavetype_name,
    lt.entitlement_unit,
    lt.pay_percentage,
    COUNT(DISTINCT lb.pfno) as employees,
    SUM(lb.entitled_days) as total_entitled,
    SUM(lb.carried_over_days) as total_carried,
    SUM(lb.used_days) as total_used,
    SUM(lb.pending_days) as total_pending,
    SUM(lb.available_days) as total_available
    FROM prlleavebalances lb
    INNER JOIN prlleavetypes lt ON lb.leavetype_id = lt.leavetype_id
    WHERE lb.year = $year AND lt.active = 1
    $summary_employee_filter
    GROUP BY lb.leavetype_id, lt.leavetype_name, lt.entitlement_unit, lt.pay_percentage
    ORDER BY lt.sort_order";

$summary_result = DB_query($summary_sql, $db);

echo '<h5>' . _('Leave Summary for Year ') . $year . '</h5>';
echo '<div class="table-responsive">';
echo '<table class="table table-bordered table-striped">';
echo '<thead class="thead-dark"><tr>';
echo '<th>' . _('Leave Type') . '</th>';
echo '<th>' . _('Unit') . '</th>';
echo '<th>' . _('Pay %') . '</th>';
echo '<th>' . _('Employees') . '</th>';
echo '<th>' . _('Entitled') . '</th>';
echo '<th>' . _('Carried Over') . '</th>';
echo '<th>' . _('Used') . '</th>';
echo '<th>' . _('Pending') . '</th>';
echo '<th>' . _('Available') . '</th>';
echo '</tr></thead><tbody>';

while($row = DB_fetch_array($summary_result)) {
    echo '<tr>';
    echo '<td><strong>' . $row['leavetype_name'] . '</strong></td>';
    echo '<td>' . strtolower(str_replace('_', ' ', $row['entitlement_unit'])) . '</td>';
    echo '<td>' . number_format((float)$row['pay_percentage'], 0) . '%</td>';
    echo '<td class="text-center">' . $row['employees'] . '</td>';
    echo '<td class="text-right">' . number_format($row['total_entitled'], 2) . '</td>';
    echo '<td class="text-right">' . number_format($row['total_carried'], 2) . '</td>';
    echo '<td class="text-right">' . number_format($row['total_used'], 2) . '</td>';
    echo '<td class="text-right">' . number_format($row['total_pending'], 2) . '</td>';
    echo '<td class="text-right"><strong>' . number_format($row['total_available'], 2) . '</strong></td>';
    echo '</tr>';
}
echo '</tbody></table>';
echo '</div>';
echo '</div>';
echo '</div>';

echo '</div>';
echo '</div></div>';

if(isset($_GET['emp']) && $_GET['emp'] !== '') {
    $emp_pfno = DB_escape_string($_GET['emp']);
    $emp_year = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');

    $emp_result = DB_query("SELECT TRIM(CONCAT(COALESCE(fname,''), ' ', COALESCE(mname,''), ' ', COALESCE(lname,''))) as name FROM prlemployeemaster WHERE pf_no = '" . $emp_pfno . "'", $db);
    $emp = DB_fetch_array($emp_result);
    if(!$emp) {
        prnMsg(_('The selected employee could not be found.'), 'error');
    } else {
    
    echo '<div class="modal fade" id="balanceModal" tabindex="-1" role="dialog">';
    echo '<div class="modal-dialog modal-lg" role="document">';
    echo '<div class="modal-content">';
    echo '<div class="modal-header">';
    echo '<h5 class="modal-title">' . _('Leave Balance Details') . ' - ' . $emp['name'] . ' (' . $emp_pfno . ')</h5>';
    echo '<button type="button" class="close" data-dismiss="modal">&times;</button>';
    echo '</div>';
    echo '<div class="modal-body">';
    
    echo '<div class="table-responsive">';
    echo '<table class="table table-bordered">';
    echo '<thead class="thead-dark"><tr>';
    echo '<th>Leave Type</th>';
    echo '<th>Entitled</th>';
    echo '<th>Carried Over</th>';
    echo '<th>Used</th>';
    echo '<th>Pending</th>';
    echo '<th>Available</th>';
    echo '<th>Actions</th>';
    echo '</tr></thead><tbody>';
    
    $bal_sql = "SELECT lb.*, lt.leavetype_name, lt.leavetype_code, lt.entitlement_unit, lt.pay_percentage
                FROM prlleavebalances lb
                INNER JOIN prlleavetypes lt ON lb.leavetype_id = lt.leavetype_id
                WHERE lb.pfno = '$emp_pfno' AND lb.year = $emp_year
                ORDER BY lt.sort_order";
    $bal_result = DB_query($bal_sql, $db);
    
    while($bal = DB_fetch_array($bal_result)) {
        $row_form_id = 'leave_balance_' . (int)$bal['balance_id'];
        echo '<tr>';
        echo '<td>' . htmlspecialchars($bal['leavetype_name'], ENT_QUOTES, 'UTF-8') . '<br><small class="text-muted">' . htmlspecialchars(strtolower(str_replace('_', ' ', $bal['entitlement_unit'])), ENT_QUOTES, 'UTF-8') . '</small></td>';
        echo '<td><input type="number" form="' . $row_form_id . '" name="entitled_days" value="' . htmlspecialchars($bal['entitled_days'], ENT_QUOTES, 'UTF-8') . '" class="form-control form-control-sm" min="0" step="0.01" required /></td>';
        echo '<td><input type="number" form="' . $row_form_id . '" name="carried_over_days" value="' . htmlspecialchars($bal['carried_over_days'], ENT_QUOTES, 'UTF-8') . '" class="form-control form-control-sm" min="0" step="0.01" required /></td>';
        echo '<td class="text-center">' . $bal['used_days'] . '</td>';
        echo '<td class="text-center">' . $bal['pending_days'] . '</td>';
        echo '<td class="text-center"><strong>' . $bal['available_days'] . '</strong></td>';
        echo '<td><form id="' . $row_form_id . '" method="post" action="' . $RootPath . '/prlleavebalances.php?emp=' . rawurlencode($emp_pfno) . '&year=' . $emp_year . '">';
        echo '<input type="hidden" name="FormID" value="' . $_SESSION['FormID'] . '" />';
        echo '<input type="hidden" name="balance_id" value="' . (int)$bal['balance_id'] . '" />';
        echo '<input type="hidden" name="emp" value="' . htmlspecialchars($emp_pfno, ENT_QUOTES, 'UTF-8') . '" />';
        echo '<input type="hidden" name="year" value="' . $emp_year . '" />';
        echo '<button type="submit" name="adjust_balance" class="btn btn-sm btn-secondary" title="' . _('Save balance') . '"><i class="glyphicon glyphicon-floppy-disk"></i> ' . _('Save') . '</button>';
        echo '</form></td>';
        echo '</tr>';
    }

    echo '</tbody></table>';
    echo '</div>';
    
    echo '</div>';
    echo '</div></div></div>';
    
    echo '<script>$(document).ready(function() { $("#balanceModal").modal("show"); });</script>';
    }
}

if(isset($_POST['summary_employee'])) {
    echo '<script>$(document).ready(function() { $(\'a[href="#reports"]\').tab("show"); });</script>';
}

echo '<link rel="stylesheet" type="text/css" href="https://cdn.datatables.net/1.10.24/css/dataTables.bootstrap4.min.css">';
echo '<script src="https://cdn.datatables.net/1.10.24/js/jquery.dataTables.min.js"></script>';
echo '<script src="https://cdn.datatables.net/1.10.24/js/dataTables.bootstrap4.min.js"></script>';
echo '<script>
$(document).ready(function() {
    if ($.fn.DataTable && !$.fn.DataTable.isDataTable("#leaveBalancesTable table")) {
        $("#leaveBalancesTable table").DataTable();
    }

    $(document).off("submit.leaveBalanceFilter", "#leaveBalanceFilter");
    $(document).on("submit.leaveBalanceFilter", "#leaveBalanceFilter", function(e) {
        e.preventDefault();
        var $form = $(this);
        var requestData = {
            ajax_filter: 1,
            year: $("#leave_year").val(),
            department: $("#filter_dept").val()
        };
        var $button = $("#filterLeaveBalances");
        $button.prop("disabled", true);

        $.ajax({
            url: $form.attr("action"),
            type: "GET",
            data: requestData,
            dataType: "html"
        }).done(function(response) {
            var $response = $("<div>").append($.parseHTML(response));
            var $newTable = $response.find("#leaveBalancesTable");
            var $newSelector = $response.find("#leaveEmployeeSelector");
            if (!$newTable.length || !$newSelector.length) {
                alert("The server response did not contain the filtered leave balances.");
                return;
            }
            if ($.fn.DataTable && $.fn.DataTable.isDataTable("#leaveBalancesTable table")) {
                $("#leaveBalancesTable table").DataTable().destroy();
            }
            $("#leaveBalancesTable").replaceWith($newTable);
            $("#leaveEmployeeSelector").replaceWith($newSelector);
            if ($.fn.DataTable) {
                $("#leaveBalancesTable table").DataTable();
            }
            if (window.history && window.history.replaceState) {
                var query = $.param({year: requestData.year, department: requestData.department});
                window.history.replaceState(null, "", $form.attr("action") + "?" + query);
            }
        }).fail(function(xhr) {
            alert("Unable to filter leave balances. Please try again. " + (xhr.status ? "(HTTP " + xhr.status + ")" : ""));
        }).always(function() {
            $button.prop("disabled", false);
        });
    });
});
</script>';

include('includes/footer.inc');
?>
