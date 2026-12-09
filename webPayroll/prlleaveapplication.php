<?php
include('includes/session.inc');
$Title = _('Leave Application');
include('includes/header.inc');
include('includes/SQL_CommonFunctions.inc');
include('ExtFunc/Payrollfunctions.php');
include_once('ExtFunc/humanresource.inc');
require_once 'ExtFunc/LeaveApprovalWorkflow.php';

$PageSecurity = 1;

/*
 * Employee identity comes from prlemployeemaster.pf_no, never from
 * www_users.payrollid. A mailed link carries an HMAC signed employee number.
 * The signed token is checked again on form submission so the hidden employee
 * number cannot be changed in the browser.
 */
$leaveLinkConfigFile = dirname(__FILE__) . '/Mailer/EmailConfig.php';
if (!defined('PAYROLL_MAILER_CONFIG')) {
    define('PAYROLL_MAILER_CONFIG', true);
}
$leaveLinkConfig = is_file($leaveLinkConfigFile) && is_readable($leaveLinkConfigFile)
    ? require $leaveLinkConfigFile : array();
$leaveLinkSecret = isset($leaveLinkConfig['leave_link_secret'])
    ? trim((string)$leaveLinkConfig['leave_link_secret']) : '';

$requestPfno = isset($_GET['emp']) ? trim((string)$_GET['emp']) :
    (isset($_POST['leave_link_emp']) ? trim((string)$_POST['leave_link_emp']) : '');
$requestToken = isset($_GET['token']) ? trim((string)$_GET['token']) :
    (isset($_POST['leave_link_token']) ? trim((string)$_POST['leave_link_token']) : '');
$hasValidLeaveLink = false;
$isPayrollUser = isset($_SESSION['UserID']) && trim((string)$_SESSION['UserID']) !== '';

if($requestPfno !== '' && $requestToken !== '' && strlen($leaveLinkSecret) >= 32) {
    $expectedToken = hash_hmac('sha256', $requestPfno, $leaveLinkSecret);
    $hasValidLeaveLink = function_exists('hash_equals')
        ? hash_equals($expectedToken, $requestToken)
        : ($expectedToken === $requestToken);
}

if($requestToken !== '' && !$hasValidLeaveLink) {
    prnMsg(_('This employee leave link is invalid or has been altered. Request a new link from HR.'), 'error');
    $emp_pfno = '';
} elseif($hasValidLeaveLink) {
    $emp_pfno = $requestPfno;
    $_POST['selected_pfno'] = $emp_pfno;
} else {
    // The HR employee selector is used only inside the authenticated payroll session.
    // Do not silently replace the selected employee with the logged-in HR user's PF number.
    $emp_pfno = isset($_POST['selected_pfno']) ? trim((string)$_POST['selected_pfno']) : '';
}

if(isset($_POST['submit_application'])) {
    $postedPfno = isset($_POST['selected_pfno']) ? trim((string)$_POST['selected_pfno']) : '';
    $identityValid = $hasValidLeaveLink
        ? ($postedPfno !== '' && $postedPfno === $requestPfno)
        : ($isPayrollUser && $postedPfno !== '');

    if(!$identityValid) {
        prnMsg(_('A valid employee leave link or an authenticated payroll session with an employee selection is required.'), 'error');
        unset($_POST['submit_application']);
    } else {
        $emp_pfno = $postedPfno;
    }
}

echo '<link rel="stylesheet" href="' . $RootPath . '/css/smartpayroll.css">';

function generateApplicationRef() {
    return 'LV' . date('Ymd') . strtoupper(substr(uniqid(), -6));
}

function getLeaveBalance($pfno, $leavetype_id, $year) {
    global $db;
    $sql = "SELECT available_days, entitled_days, carried_over_days, used_days, pending_days, encashed_days 
            FROM prlleavebalances 
            WHERE pfno = '$pfno' AND leavetype_id = $leavetype_id AND year = $year";
    $result = DB_query($sql, $db);
    return DB_fetch_array($result);
}

function getEmployeeInfo($pfno) {
    global $db;
    $sql = "SELECT e.*, d.name as dept_name, p.name as position_name
            FROM prlemployeemaster e
            LEFT JOIN prldepartments d ON e.department = d.code
            LEFT JOIN prlpositions p ON e.position = p.code
            WHERE e.pf_no = '$pfno'";
    $result = DB_query($sql, $db);
    return DB_fetch_array($result);
}

function isLeaveWorkingDay($date) {
    global $db;
    $dow = (int)date('w', strtotime($date));
    $day_result = DB_query("SELECT is_working_day FROM prlweekends WHERE day_number = $dow AND active = 1 LIMIT 1", $db);
    $day = DB_fetch_array($day_result);
    $is_working = $day ? ((int)$day['is_working_day'] === 1) : ($dow != 0 && $dow != 6);
    if(!$is_working) return false;
    $holiday_result = DB_query("SELECT holiday_id FROM prlkenyaholidays WHERE holiday_date = '$date' AND active = 1 LIMIT 1", $db);
    return DB_num_rows($holiday_result) == 0;
}
function addApplicationCalendarMonths($dateString, $months) {
    $date = new DateTime($dateString);
    $startDay = (int)$date->format('j');
    $targetMonth = ((int)$date->format('Y')) * 12 + ((int)$date->format('n') - 1) + (int)$months;
    $year = (int)floor($targetMonth / 12);
    $month = ($targetMonth % 12) + 1;
    $lastDay = (int)date('t', strtotime(sprintf('%04d-%02d-01', $year, $month)));
    $endDate = new DateTime(sprintf('%04d-%02d-%02d', $year, $month, min($startDay, $lastDay)));
    if($startDay <= $lastDay) $endDate->modify('-1 day');
    return $endDate->format('Y-m-d');
}

function getExpectedReturnDate($from_date, $quantity, $unit) {
    $quantity = (int)$quantity;
    if($quantity < 1 || $quantity > 366) return false;
    $date = new DateTime($from_date);

    if($unit == 'WORKING_DAYS') {
        $count = 0;
        $guard = 0;
        while($count < $quantity && $guard < 740) {
            if(isLeaveWorkingDay($date->format('Y-m-d'))) $count++;
            if($count < $quantity) $date->modify('+1 day');
            $guard++;
        }
        if($count != $quantity) return false;
        $end_date = $date->format('Y-m-d');
    } elseif($unit == 'CALENDAR_DAYS') {
        $date->modify('+' . ($quantity - 1) . ' days');
        $end_date = $date->format('Y-m-d');
    } elseif($unit == 'CALENDAR_MONTHS') {
        $end_date = addApplicationCalendarMonths($from_date, $quantity);
    } else {
        return false;
    }

    $date = new DateTime(date('Y-m-d', strtotime($end_date . ' +1 day')));
    $guard = 0;
    while(!isLeaveWorkingDay($date->format('Y-m-d')) && $guard < 740) {
        $date->modify('+1 day');
        $guard++;
    }
    if($guard >= 740) return false;
    return array('to_date' => $end_date, 'return_date' => $date->format('Y-m-d'));
}

if(isset($_POST['submit_application'])) {
    $errors = 0;
    
    if(empty($_POST['leavetype_id'])) {
        prnMsg(_('Please select a leave type'), 'error');
        $errors++;
    }
    if(empty($_POST['from_date'])) {
        prnMsg(_('Please select a start date'), 'error');
        $errors++;
    }
    if(empty($_POST['no_of_days']) || $_POST['no_of_days'] <= 0) {
        prnMsg(_('Please enter the number of days'), 'error');
        $errors++;
    }
    
    $year = date('Y', strtotime($_POST['from_date']));
    $balance = getLeaveBalance($_POST['selected_pfno'], $_POST['leavetype_id'], $year);
    
    if(!$balance) {
        prnMsg(_('No leave balance exists for this employee, leave type and year. Assign the balance before submitting this application.'), 'error');
        $errors++;
    } else {
        $available_days = max(0, (float)$balance['entitled_days'] + (float)$balance['carried_over_days'] - (float)$balance['used_days'] - (float)$balance['pending_days'] - (float)$balance['encashed_days']);
        if((float)$_POST['no_of_days'] > $available_days) {
            prnMsg(_('Insufficient leave balance. Available: ') . number_format($available_days, 2), 'error');
            $errors++;
        }
    }
    
    $leavetype_check = DB_query("SELECT * FROM prlleavetypes WHERE leavetype_id = " . (int)$_POST['leavetype_id'], $db);
    $leavetype = DB_fetch_array($leavetype_check);
    if(!$leavetype) {
        prnMsg(_('The selected leave type is invalid or inactive.'), 'error');
        $errors++;
    } else {
    $eligibility = CheckLeaveEligibility($_POST['selected_pfno'], (int)$_POST['leavetype_id'], $_POST['from_date']);
    if(!$eligibility['eligible']) {
        prnMsg(_($eligibility['reason']), 'error');
        $errors++;
    }
    $applicationDate = $_POST['from_date'];
    $todayDate = date('Y-m-d');
    if(in_array($leavetype['leavetype_code'], array('SICK_FULL', 'SICK_HALF'))) {
        if($applicationDate > $todayDate) {
            prnMsg(_('Sick leave cannot start on a future date.'), 'error');
            $errors++;
        }
    } elseif($applicationDate < $todayDate) {
        prnMsg(_('Only sick leave can be backdated. Select today or a future date for this leave type.'), 'error');
        $errors++;
    }

    if($leavetype['requires_medical_certificate']) {
        if(empty($_POST['medical_cert_no']) || empty($_POST['medical_cert_date'])) {
            prnMsg(_('A medical certificate and its date are required for this leave type under the configured policy and statutory requirements.'), 'error');
            $errors++;
        }
    }

    if($leavetype['leavetype_code'] == 'MATERNITY') {
        $maternityNoticeDeadline = new DateTime(date('Y-m-d'));
        $maternityNoticeDeadline->modify('+7 days');
        $plannedMaternityStart = new DateTime($_POST['from_date']);
        if($plannedMaternityStart < $maternityNoticeDeadline && empty($_POST['reason'])) {
            prnMsg(_('Maternity leave normally requires seven days written notice. If shorter notice is necessary, record the circumstances in Reason / Notes for approver review.'), 'error');
            $errors++;
        }
    }

    if($leavetype['leavetype_code'] == 'PATERNITY' && empty($_POST['reason'])) {
        prnMsg(_('Record the birth evidence reference in Reason / Notes for paternity leave.'), 'error');
        $errors++;
    }

    if($leavetype['leavetype_code'] == 'PRE_ADOPTIVE') {
        $noticeDeadline = new DateTime(date('Y-m-d'));
        $noticeDeadline->modify('+14 days');
        $plannedStart = new DateTime($_POST['from_date']);
        if($plannedStart < $noticeDeadline) {
            prnMsg(_('Pre-adoptive leave requires at least 14 days written notice before the leave start date.'), 'error');
            $errors++;
        }
        if(empty($_POST['reason'])) {
            prnMsg(_('Enter the adoption society placement notice/reference in Reason / Notes for pre-adoptive leave.'), 'error');
            $errors++;
        }
    }

    if(in_array($leavetype['leavetype_code'], array('SICK_FULL', 'SICK_HALF'))) {
        $employee_result = DB_query("SELECT dateemployed FROM prlemployeemaster WHERE pf_no = '" . addslashes($_POST['selected_pfno']) . "'", $db);
        $employee_row = DB_fetch_array($employee_result);
        $service_start = new DateTime($employee_row['dateemployed']);
        $application_start = new DateTime($_POST['from_date']);
        if($application_start < $service_start) {
            prnMsg(_('Sick leave cannot be recorded before the employee\'s start date.'), 'error');
            $errors++;
        }
        $service_diff = $service_start->diff($application_start);
        $service_months = ($service_diff->y * 12) + $service_diff->m;
        if($service_months < 2) {
            prnMsg(_('Statutory sick leave becomes available after two consecutive months of service.'), 'error');
            $errors++;
        }

        $yearsFromHire = (int)$application_start->format('Y') - (int)$service_start->format('Y');
        $hireDay = (int)$service_start->format('j');
        $hireMonth = (int)$service_start->format('n');
        $periodYear = (int)$service_start->format('Y') + $yearsFromHire;
        $periodLastDay = (int)date('t', strtotime(sprintf('%04d-%02d-01', $periodYear, $hireMonth)));
        $periodStart = new DateTime(sprintf('%04d-%02d-%02d', $periodYear, $hireMonth, min($hireDay, $periodLastDay)));
        if($periodStart > $application_start) {
            $periodYear--;
            $periodLastDay = (int)date('t', strtotime(sprintf('%04d-%02d-01', $periodYear, $hireMonth)));
            $periodStart = new DateTime(sprintf('%04d-%02d-%02d', $periodYear, $hireMonth, min($hireDay, $periodLastDay)));
        }
        $nextPeriodYear = $periodYear + 1;
        $nextPeriodLastDay = (int)date('t', strtotime(sprintf('%04d-%02d-01', $nextPeriodYear, $hireMonth)));
        $periodEnd = new DateTime(sprintf('%04d-%02d-%02d', $nextPeriodYear, $hireMonth, min($hireDay, $nextPeriodLastDay)));
        $periodStartSql = $periodStart->format('Y-m-d');
        $periodEndSql = $periodEnd->format('Y-m-d');
        $sickSql = "SELECT lt.leavetype_code,
                           SUM(CASE WHEN la.status IN ('APPROVED','COMPLETED') THEN la.applied_days ELSE 0 END) AS used_quantity,
                           SUM(CASE WHEN la.status IN ('PENDING','PENDING_HOD','PENDING_HR') THEN la.applied_days ELSE 0 END) AS pending_quantity
                    FROM prlleaveapplications la
                    INNER JOIN prlleavetypes lt ON la.leavetype_id = lt.leavetype_id
                    WHERE la.pfno = '" . addslashes($_POST['selected_pfno']) . "'
                      AND lt.leavetype_code IN ('SICK_FULL','SICK_HALF')
                      AND la.from_date >= '$periodStartSql' AND la.from_date < '$periodEndSql'
                      AND la.status IN ('APPROVED','COMPLETED','PENDING','PENDING_HOD','PENDING_HR')
                    GROUP BY lt.leavetype_code";
        $sickResult = DB_query($sickSql, $db);
        $sickUsed = array(
            'SICK_FULL' => array('used' => 0, 'pending' => 0),
            'SICK_HALF' => array('used' => 0, 'pending' => 0)
        );
        while($sickRow = DB_fetch_array($sickResult)) {
            $sickUsed[$sickRow['leavetype_code']]['used'] = (float)$sickRow['used_quantity'];
            $sickUsed[$sickRow['leavetype_code']]['pending'] = (float)$sickRow['pending_quantity'];
        }
        $requested = (float)$_POST['no_of_days'];
        if($leavetype['leavetype_code'] == 'SICK_FULL' && $sickUsed['SICK_FULL']['used'] + $sickUsed['SICK_FULL']['pending'] + $requested > 7.00) {
            prnMsg(_('The statutory full-pay sick-leave limit is seven days in each 12-month service period.'), 'error');
            $errors++;
        }
        if($leavetype['leavetype_code'] == 'SICK_HALF') {
            if($sickUsed['SICK_FULL']['used'] < 7.00) {
                prnMsg(_('Half-pay sick leave can only be used after seven full-pay sick-leave days have been approved and exhausted.'), 'error');
                $errors++;
            } elseif($sickUsed['SICK_HALF']['used'] + $sickUsed['SICK_HALF']['pending'] + $requested > 7.00) {
                prnMsg(_('The statutory half-pay sick-leave limit is seven additional days in each 12-month service period.'), 'error');
                $errors++;
            }
        }
    }
    
    }

    if($errors == 0) {
        $approvalRouteCheck = ResolveLeaveApprovalRoute($_POST['selected_pfno'], (int)$_POST['leavetype_id'], (float)$_POST['no_of_days'], $db);
        if(!$approvalRouteCheck['valid']) {
            error_log('[WebPayroll leave route] PF=' . $_POST['selected_pfno'] . ' leave_type=' . (int)$_POST['leavetype_id'] . ' errors=' . implode(' | ', $approvalRouteCheck['errors']));
            prnMsg(_('Leave applications for this leave type are temporarily unavailable. Please contact HR.'), 'error');
            $errors++;
        }
    }

    if($errors == 0) {
        $app_ref = generateApplicationRef();
        $date_range = getExpectedReturnDate($_POST['from_date'], $_POST['no_of_days'], $leavetype['entitlement_unit']);
        if(!$date_range) {
            prnMsg(_('Unable to calculate the requested leave dates using the configured working days and public holidays.'), 'error');
            $errors++;
        } else {
            $to_date = $date_range['to_date'];
            $expected_return = $date_range['return_date'];
            if($leavetype['entitlement_unit'] !== 'CALENDAR_MONTHS' &&
               date('Y', strtotime($_POST['from_date'])) !== date('Y', strtotime($to_date))) {
                prnMsg(_('This leave balance is maintained by calendar year. Split the application at 31 December and submit a separate request for each year.'), 'error');
                $errors++;
            }
            if(in_array($leavetype['leavetype_code'], array('SICK_FULL', 'SICK_HALF')) && $to_date >= $periodEndSql) {
                prnMsg(_('A sick-leave application must fall within one 12-month service period. Split the request at the service anniversary.'), 'error');
                $errors++;
            }
        
        if($errors == 0) {
        $safePfno = DB_escape_string($_POST['selected_pfno']);
        $safeFrom = DB_escape_string($_POST['from_date']);
        $safeTo = DB_escape_string($to_date);
        $safeReturn = DB_escape_string($expected_return);
        $safeHandover = !empty($_POST['handover_to']) ? "'" . DB_escape_string($_POST['handover_to']) . "'" : 'NULL';
        $safeReason = DB_escape_string(isset($_POST['reason']) ? $_POST['reason'] : '');
        $safeMedicalNo = !empty($_POST['medical_cert_no']) ? "'" . DB_escape_string($_POST['medical_cert_no']) . "'" : 'NULL';
        $safeMedicalDate = !empty($_POST['medical_cert_date']) ? "'" . DB_escape_string($_POST['medical_cert_date']) . "'" : 'NULL';
        $safeCreatedBy = DB_escape_string(isset($_SESSION['UserID']) ? $_SESSION['UserID'] : '');

        DB_Txn_Begin($db);
        $lockedBalanceResult = DB_query("SELECT entitled_days, carried_over_days, used_days, pending_days, encashed_days
                                         FROM prlleavebalances
                                         WHERE pfno = '$safePfno'
                                           AND leavetype_id = " . (int)$_POST['leavetype_id'] . "
                                           AND year = $year
                                         FOR UPDATE", $db, '', '', false, false);
        $lockedBalance = $lockedBalanceResult ? DB_fetch_array($lockedBalanceResult) : false;
        $lockedAvailable = $lockedBalance
            ? max(0, (float)$lockedBalance['entitled_days'] + (float)$lockedBalance['carried_over_days']
                - (float)$lockedBalance['used_days'] - (float)$lockedBalance['pending_days'] - (float)$lockedBalance['encashed_days'])
            : 0;

        if(!$lockedBalance || (float)$_POST['no_of_days'] > $lockedAvailable) {
            DB_Txn_Rollback($db);
            prnMsg(_('The leave balance changed while this application was being submitted. Refresh the page and verify the available balance.'), 'error');
        } else {
            $sql = sprintf("INSERT INTO prlleaveapplications
                (application_ref, pfno, leavetype_id, applied_days, from_date, to_date,
                 expected_return_date, handover_to, reason, medical_certificate_no, medical_certificate_date,
                 status, is_paid, pay_percentage, year, created_by, requires_hr_approval)
                VALUES ('%s', '%s', %d, %.2f, '%s', '%s', '%s', %s, '%s', %s, %s,
                        'PENDING', %d, %.2f, %d, '%s', %d)",
                DB_escape_string($app_ref),
                $safePfno,
                (int)$_POST['leavetype_id'],
                (float)$_POST['no_of_days'],
                $safeFrom,
                $safeTo,
                $safeReturn,
                $safeHandover,
                $safeReason,
                $safeMedicalNo,
                $safeMedicalDate,
                (int)$leavetype['paid_leave'],
                (float)$leavetype['pay_percentage'],
                $year,
                $safeCreatedBy,
                (int)$leavetype['requires_medical_certificate']
            );
            $insertResult = DB_query($sql, $db, '', '', false, false);
            $balanceUpdate = $insertResult ? DB_query("UPDATE prlleavebalances
                SET pending_days = pending_days + " . (float)$_POST['no_of_days'] . ",
                    available_days = GREATEST(0, entitled_days + carried_over_days - used_days
                        - (pending_days + " . (float)$_POST['no_of_days'] . ") - encashed_days)
                WHERE pfno = '$safePfno'
                  AND leavetype_id = " . (int)$_POST['leavetype_id'] . "
                  AND year = $year", $db, '', '', false, false) : false;

            if(!$insertResult || !$balanceUpdate || mysqli_affected_rows($db) !== 1) {
                DB_Txn_Rollback($db);
                prnMsg(_('The application and pending balance reservation could not both be saved. No changes were committed.'), 'error');
            } else {
                $workflowCreated = CreateLeaveApprovalTransactions($app_ref, $approvalRouteCheck['route'], $db);
                $approvalCountResult = $workflowCreated ? DB_query("SELECT COUNT(*) AS approval_count
                                                 FROM prlleaveapprovaltrans
                                                 WHERE application_ref = '" . DB_escape_string($app_ref) . "'
                                                   AND approval_status = 'PENDING'", $db, '', '', false, false) : false;
                $approvalCount = $approvalCountResult ? DB_fetch_array($approvalCountResult) : false;
                $notificationQueued = ($approvalCount && (int)$approvalCount['approval_count'] > 0)
                    ? NotifyCurrentLeaveApprovers($app_ref, $db) : false;

                if(!$approvalCount || (int)$approvalCount['approval_count'] < 1 || !$notificationQueued) {
                    DB_Txn_Rollback($db);
                    prnMsg(_('No active approver could be assigned or notified. The application was not submitted; configure the leave approval workflow and approver records.'), 'error');
                } else {
                    DB_Txn_Commit($db);
                    prnMsg(_('Leave application submitted successfully. Reference: ') . $app_ref, 'success');
                    unset($_POST);
                }
            }
        }
        }
        }
    }
}

function createApprovalWorkflow($app_ref, $pfno, $leavetype_id, $days_applied, $db) {
    /*
     * Do not depend on GetEmployee(): this page does not load salary.inc,
     * where the legacy GETEMPLOYEE() helper is defined. Fetch only the
     * employee field required by approval routing.
     */
    $safePfno = DB_escape_string($pfno);
    $employeeResult = DB_query("SELECT department
                                FROM prlemployeemaster
                                WHERE pf_no = '$safePfno'
                                LIMIT 1", $db, '', '', false, false);
    $employee = $employeeResult ? DB_fetch_array($employeeResult) : false;
    if(!$employee) {
        return false;
    }
    $emp_dept = (int)$employee['department'];

    $workflow_sql = "SELECT * FROM prlleaveworkflows WHERE leavetype_id = " . (int)$leavetype_id . " AND active = 1 ORDER BY approval_level";
    $workflow_result = DB_query($workflow_sql, $db);
    
    $level = 1;
    $requires_hr = false;
    $hr_added = false;

    while($workflow = DB_fetch_array($workflow_result)) {
        $approver_pfno = null;
        if($workflow['approver_type'] == 'HOD') {
            $dept = GetDepartment($emp_dept);
            if($dept && !empty($dept['hod'])) $approver_pfno = $dept['hod'];
        } elseif($workflow['approver_type'] == 'HR') {
            $hr_result = DB_query("SELECT e.pf_no FROM prlemployeemaster e INNER JOIN prlpositions p ON e.position = p.code WHERE (p.name LIKE '%HR%' OR p.name LIKE '%Human Resource%') AND (e.dateterminated IS NULL OR e.dateterminated = '0000-00-00' OR e.dateterminated >= CURDATE()) AND COALESCE(e.Inactive, 0) = 0 ORDER BY e.pf_no LIMIT 1", $db);
            if($hr = DB_fetch_array($hr_result)) $approver_pfno = $hr['pf_no'];
            if($approver_pfno) $hr_added = true;
        } elseif($workflow['approver_type'] == 'MANAGER') {
            $manager_result = DB_query("SELECT e.pf_no FROM prlemployeemaster e INNER JOIN prlpositions p ON e.position = p.code WHERE e.department = " . (int)$emp_dept . " AND p.name LIKE '%Manager%' AND e.pf_no <> '" . addslashes($pfno) . "' AND (e.dateterminated IS NULL OR e.dateterminated > CURDATE()) AND COALESCE(e.Inactive, 0) = 0 ORDER BY e.pf_no LIMIT 1", $db);
            if($manager = DB_fetch_array($manager_result)) $approver_pfno = $manager['pf_no'];
        } elseif($workflow['approver_type'] == 'SPECIFIC_USER' && !empty($workflow['approver_pfno'])) {
            $approver_pfno = $workflow['approver_pfno'];
        }

        if($approver_pfno) {
            $sql = sprintf("INSERT INTO prlleaveapprovaltrans 
                (application_ref, approval_level, approver_pfno, department, approval_status, sequence_order)
                VALUES ('%s', %d, '%s', %d, 'PENDING', %d)",
                $app_ref, (int)$workflow['approval_level'], $approver_pfno, $emp_dept, $level
            );
            DB_query($sql, $db);
        }
        $level++;
    }
    
    $lt_result = DB_query("SELECT leavetype_code, requires_medical_certificate FROM prlleavetypes WHERE leavetype_id = $leavetype_id", $db);
    $lt = DB_fetch_array($lt_result);
    
    if(($lt['requires_medical_certificate'] && $days_applied > 3) || 
       $lt['leavetype_code'] == 'SICK_FULL' || $lt['leavetype_code'] == 'SICK_HALF' ||
       $lt['leavetype_code'] == 'MATERNITY') {
        $requires_hr = true;
    }
    
    if($requires_hr && !$hr_added) {
        $hr_result = DB_query("SELECT e.pf_no FROM prlemployeemaster e
                              INNER JOIN prlpositions p ON e.position = p.code
                              WHERE (p.name LIKE '%HR%' OR p.name LIKE '%Human Resource%' OR p.name LIKE '%Director%')
                                AND (e.dateterminated IS NULL OR e.dateterminated = '0000-00-00' OR e.dateterminated >= CURDATE())
                                AND COALESCE(e.Inactive, 0) = 0
                              ORDER BY e.pf_no
                              LIMIT 1", $db);
        if($hr = DB_fetch_array($hr_result)) {
            $sql = sprintf("INSERT INTO prlleaveapprovaltrans 
                (application_ref, approval_level, approver_pfno, department, approval_status, sequence_order)
                VALUES ('%s', %d, '%s', %d, 'PENDING', %d)",
                $app_ref, $level, $hr['pf_no'], $emp_dept, $level
            );
            DB_query($sql, $db);
        }
    }
}

$current_year = date('Y');
?>

<div class="sp-page">
    <div class="sp-header">
        <div class="sp-header-icon">
            <i class="fas fa-calendar-plus"></i>
        </div>
        <div class="sp-header-title">
            <h1><?php echo $Title; ?></h1>
            <p><?php echo _('Submit a new leave request for approval'); ?></p>
        </div>
    </div>

    <div class="sp-content">
        <?php if($emp_pfno === ''): ?>
            
            <div class="sp-card" style="max-width: 600px; margin: 0 auto;">
                <div class="sp-card-header">
                    <i class="fas fa-user"></i>
                    <h3><?php echo _('Select Employee'); ?></h3>
                </div>
                <div class="sp-card-body">
                    <form method="post">
                        <input type="hidden" name="FormID" value="<?php echo htmlspecialchars($_SESSION['FormID'], ENT_QUOTES, 'UTF-8'); ?>" />
                        <div class="sp-form-group">
                            <label class="sp-label"><?php echo _('Employee'); ?></label>
                            <select name="selected_pfno" class="sp-select" onchange="this.form.submit();" style="font-size: 16px; padding: 12px;">
                                <option value="">-- <?php echo _('Select Employee'); ?> --</option>
                                <?php
                                $sql = "SELECT pf_no, CONCAT(fname, ' ', mname, ' ', lname) as name, department
                                        FROM prlemployeemaster 
                                        WHERE (dateterminated IS NULL OR dateterminated = '0000-00-00' OR dateterminated >= CURDATE())
                                        AND COALESCE(Inactive, 0) = 0
                                        ORDER BY name";
                                $result = DB_query($sql, $db);
                                while($row = DB_fetch_array($result)) {
                                    echo '<option value="' . $row['pf_no'] . '">' . $row['pf_no'] . ' - ' . $row['name'] . '</option>';
                                }
                                ?>
                            </select>
                        </div>
                    </form>
                </div>
            </div>

        <?php else:
            $emp = getEmployeeInfo($emp_pfno);
        ?>

        <div class="sp-row">
            <div class="sp-col-8">
                <div class="sp-card">
                    <div class="sp-card-header">
                        <i class="fas fa-user-circle"></i>
                        <h3><?php echo _('Employee Information'); ?></h3>
                    </div>
                    <div class="sp-card-body">
                        <div class="sp-row">
                            <div class="sp-col-6">
                                <p><strong><?php echo _('Name:'); ?></strong> <?php echo $emp['fname'] . ' ' . $emp['mname'] . ' ' . $emp['lname']; ?></p>
                            </div>
                            <div class="sp-col-6">
                                <p><strong><?php echo _('Department:'); ?></strong> <?php echo $emp['dept_name'] ?: '-'; ?></p>
                            </div>
                            <div class="sp-col-6">
                                <p><strong><?php echo _('Position:'); ?></strong> <?php echo $emp['position_name'] ?: '-'; ?></p>
                            </div>
                            <div class="sp-col-6">
                                <p><strong><?php echo _('Date Employed:'); ?></strong> <?php echo ConvertSQLDate($emp['dateemployed']); ?></p>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="sp-card" style="margin-top: var(--sp-spacing-md);">
                    <div class="sp-card-header">
                        <i class="fas fa-calendar-alt"></i>
                        <h3><?php echo _('Leave Application Form'); ?></h3>
                    </div>
                    <div class="sp-card-body">
                        <form method="post" id="leaveApplicationForm">
                            <input type="hidden" name="FormID" value="<?php echo $_SESSION['FormID']; ?>" />
                            <input type="hidden" name="selected_pfno" value="<?php echo $emp_pfno; ?>" />
                            <?php if($hasValidLeaveLink): ?>
                                <input type="hidden" name="leave_link_emp" value="<?php echo htmlspecialchars($emp_pfno, ENT_QUOTES, 'UTF-8'); ?>" />
                                <input type="hidden" name="leave_link_token" value="<?php echo htmlspecialchars($requestToken, ENT_QUOTES, 'UTF-8'); ?>" />
                            <?php endif; ?>

                            <div class="sp-form-group">
                                <label class="sp-label"><?php echo _('Leave Type'); ?> *</label>
                                <select name="leavetype_id" id="leavetype_id" class="sp-select" required>
                                    <option value="">-- <?php echo _('Select Leave Type'); ?> --</option>
                                    <?php
                                    $sql = "SELECT lt.*, lb.available_days 
                                            FROM prlleavetypes lt
                                            LEFT JOIN prlleavebalances lb ON lt.leavetype_id = lb.leavetype_id 
                                                AND lb.pfno = '$emp_pfno' AND lb.year = $current_year
                                            WHERE lt.active = 1 
                                            ORDER BY lt.sort_order";
                                    $result = DB_query($sql, $db);
                                    while($row = DB_fetch_array($result)) {
                                        $available = $row['available_days'] ?: 0;
                                        echo '<option value="' . $row['leavetype_id'] . '" data-balance="' . $available . '" data-code="' . $row['leavetype_code'] . '" data-unit="' . $row['entitlement_unit'] . '">';
                                        echo $row['leavetype_name'] . ' (Available: ' . number_format((float)$available, 2) . ' ' . strtolower(str_replace('_', ' ', $row['entitlement_unit'])) . '; Pay: ' . number_format((float)$row['pay_percentage'], 0) . '%)';
                                        echo '</option>';
                                    }
                                    ?>
                                </select>
                                <small class="sp-text-muted"><?php echo _('Balance shown may not reflect pending applications'); ?></small>
                            </div>

                            <div class="sp-row">
                                <div class="sp-col-4">
                                    <div class="sp-form-group">
                                        <label class="sp-label"><?php echo _('Start Date'); ?> *</label>
                                        <input type="date" name="from_date" id="from_date" class="sp-input" required min="<?php echo date('Y-m-d'); ?>" onchange="refreshLeaveBalance(); calculateEndDate();" />
                                    </div>
                                </div>
                                <div class="sp-col-4">
                                    <div class="sp-form-group">
                                        <label class="sp-label" id="quantityLabel"><?php echo _('Leave Quantity'); ?> *</label>
                                        <input type="number" name="no_of_days" id="no_of_days" class="sp-input" required min="1" step="1" value="1" />
                                    </div>
                                </div>
                                <div class="sp-col-4">
                                    <div class="sp-form-group">
                                        <label class="sp-label"><?php echo _('End Date'); ?></label>
                                        <input type="text" id="to_date_display" class="sp-input" readonly style="background: #f8f9fa;" />
                                        <input type="hidden" name="to_date" id="to_date" />
                                    </div>
                                </div>
                            </div>

                            <div class="sp-row">
                                <div class="sp-col-6">
                                    <div class="sp-form-group">
                                        <label class="sp-label"><?php echo _('Expected Return Date'); ?></label>
                                        <input type="text" id="return_date_display" class="sp-input" readonly style="background: #f8f9fa;" />
                                    </div>
                                </div>
                                <div class="sp-col-6">
                                    <div class="sp-form-group">
                                        <label class="sp-label"><?php echo _('Hand Over To'); ?></label>
                                        <select name="handover_to" id="handover_to" class="sp-select">
                                            <option value="">-- <?php echo _('Select Replacement'); ?> --</option>
                                            <?php
                                            $handover_sql = "SELECT pf_no, CONCAT(fname, ' ', mname, ' ', lname) as name 
                                                              FROM prlemployeemaster 
                                                              WHERE pf_no != '$emp_pfno' 
                                                              AND (dateterminated IS NULL OR dateterminated = '0000-00-00' OR dateterminated >= CURDATE())
                                                              AND COALESCE(Inactive, 0) = 0
                                                              ORDER BY name";
                                            $handover_result = DB_query($handover_sql, $db);
                                            while($row = DB_fetch_array($handover_result)) {
                                                echo '<option value="' . $row['pf_no'] . '">' . $row['name'] . '</option>';
                                            }
                                            ?>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <div id="medicalCertRow" style="display: none;">
                                <div class="sp-alert sp-alert-danger">
                                    <i class="fas fa-exclamation-triangle fa-lg"></i>
                                    <div>
                                        <h5><?php echo _('Medical Certificate Required'); ?></h5>
                                        <p><?php echo _('Supporting medical documentation is required for this leave type under the configured leave policy.'); ?></p>
                                        <div class="sp-row">
                                            <div class="sp-col-4">
                                                <label class="sp-label"><?php echo _('Certificate Number'); ?> *</label>
                                                <input type="text" name="medical_cert_no" id="medical_cert_no" class="sp-input" placeholder="MC/2024/001" />
                                            </div>
                                            <div class="sp-col-4">
                                                <label class="sp-label"><?php echo _('Certificate Date'); ?> *</label>
                                                <input type="date" name="medical_cert_date" id="medical_cert_date" class="sp-input" max="<?php echo date('Y-m-d'); ?>" />
                                            </div>
                                            <div class="sp-col-4">
                                                <label class="sp-label"><?php echo _('Issuing Hospital/Doctor'); ?></label>
                                                <input type="text" name="medical_cert_hospital" id="medical_cert_hospital" class="sp-input" placeholder="Kenyatta Hospital" />
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="sp-form-group">
                                <label class="sp-label"><?php echo _('Reason / Notes'); ?></label>
                                <textarea name="reason" class="sp-textarea" rows="3" placeholder="<?php echo _('Provide additional details for your leave request...'); ?>"></textarea>
                                <small class="text-muted">For short-notice maternity leave, explain the circumstances. For paternity leave, record the birth-evidence reference. For pre-adoptive leave, record the adoption society placement notice, custody agreement and exit certificate references; HR must retain the actual documents. For annual leave, note any agreement that varies the usual two-week uninterrupted portion.</small>
                            </div>

                            <div id="ajaxMessage" class="sp-mb-3"></div>

                            <button type="submit" name="submit_application" class="sp-btn sp-btn-success sp-btn-lg sp-btn-block">
                                <i class="fas fa-paper-plane"></i> <?php echo _('Submit Leave Application'); ?>
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="sp-col-4">
                <div class="sp-card">
                    <div class="sp-card-header" style="background: var(--sp-primary); color: white;">
                        <i class="fas fa-wallet"></i>
                        <h3><?php echo _('Leave Balances'); ?></h3>
                    </div>
                    <div class="sp-card-body sp-p-0">
                        <?php
                        $sql = "SELECT lt.leavetype_name, lt.color_code, lt.leavetype_code, lt.entitlement_unit, lt.pay_percentage, lb.available_days, lb.entitled_days, lb.used_days, lb.pending_days
                                FROM prlleavetypes lt
                                LEFT JOIN prlleavebalances lb ON lt.leavetype_id = lb.leavetype_id 
                                    AND lb.pfno = '$emp_pfno' AND lb.year = $current_year
                                WHERE lt.active = 1 AND lt.paid_leave = 1
                                ORDER BY lt.sort_order";
                        $result = DB_query($sql, $db);
                        ?>
                        <ul style="list-style: none; padding: 0; margin: 0;">
                            <?php while($row = DB_fetch_array($result)):
                                $available = $row['available_days'] ?: 0;
                                $bar_class = $available > 10 ? 'sp-badge-success' : ($available > 5 ? 'sp-badge-warning' : 'sp-badge-danger');
                            ?>
                            <li style="padding: 12px 16px; border-bottom: 1px solid var(--sp-border); display: flex; justify-content: space-between; align-items: center;">
                                <div>
                                    <span class="sp-badge" style="background: <?php echo $row['color_code']; ?>; font-size: 8px; padding: 4px 6px;">&nbsp;</span>
                                    <?php echo $row['leavetype_name']; ?>
                                    <?php if($row['leavetype_code'] == 'ANNUAL'): ?>
                                        <br><small class="sp-text-muted">Entitled: <?php echo $row['entitled_days']; ?>, Used: <?php echo $row['used_days']; ?></small>
                                    <?php endif; ?>
                                </div>
                                <span class="sp-badge <?php echo $bar_class; ?>"><?php echo number_format((float)$available, 2) . " " . strtolower(str_replace("_", " ", $row["entitlement_unit"])); ?></span>
                            </li>
                            <?php endwhile; ?>
                        </ul>
                    </div>
                </div>

                <div class="sp-card" style="margin-top: var(--sp-spacing-md);">
                    <div class="sp-card-header" style="background: var(--sp-info); color: white;">
                        <i class="fas fa-umbrella-beach"></i>
                        <h3><?php echo _('Upcoming Holidays'); ?></h3>
                    </div>
                    <div class="sp-card-body sp-p-0">
                        <?php
                        $holidays_sql = "SELECT holiday_name, holiday_date FROM prlkenyaholidays 
                                         WHERE holiday_date >= CURDATE() AND holiday_date <= DATE_ADD(CURDATE(), INTERVAL 6 MONTH)
                                         ORDER BY holiday_date LIMIT 5";
                        $holidays_result = DB_query($holidays_sql, $db);
                        ?>
                        <ul style="list-style: none; padding: 0; margin: 0;">
                            <?php while($h = DB_fetch_array($holidays_result)):
                                $is_today = $h['holiday_date'] == date('Y-m-d');
                            ?>
                            <li style="padding: 10px 16px; border-bottom: 1px solid var(--sp-border); <?php echo $is_today ? 'background: var(--sp-bg-success);' : ''; ?>">
                                <i class="fas fa-star" style="color: var(--sp-warning); margin-right: 8px;"></i>
                                <?php echo $h['holiday_name']; ?>
                                <br><small class="sp-text-muted"><?php echo ConvertSQLDate($h['holiday_date']); ?></small>
                            </li>
                            <?php endwhile; ?>
                        </ul>
                    </div>
                </div>

                <div class="sp-alert sp-alert-info" style="margin-top: var(--sp-spacing-md);">
                    <i class="fas fa-lightbulb"></i>
                    <div>
                        <strong><?php echo _('Quick Tips'); ?></strong>
                        <ul style="margin: 8px 0 0; padding-left: 20px;">
                            <li><?php echo _('Working days, calendar days or calendar months are applied according to the selected leave type'); ?></li>
                            <li><?php echo _('Public holidays are excluded only when calculating working-day leave'); ?></li>
                            <li><?php echo _('Provide a medical certificate where required by the selected leave type and statutory rules.'); ?></li>
                        </ul>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
function calculateEndDate() {
    var fromDate = $("#from_date").val();
    var days = parseFloat($("#no_of_days").val()) || 1;
    
    if(fromDate && days > 0 && $("#leavetype_id").val()) {
        $.ajax({
            url: "<?php echo $RootPath; ?>/AjaxLeaveCalculator.php",
            type: "POST",
            dataType: "json",
            data: {
                action: "calculateDates",
                from_date: fromDate,
                days: days,
                leavetype_id: $("#leavetype_id").val()
            },
            success: function(data) {
                $("#to_date_display").val(data.to_date_display);
                $("#to_date").val(data.to_date);
                $("#return_date_display").val(data.return_date_display);
                
                var balance = parseFloat($("#leavetype_id option:selected").data("balance")) || 0;
                var unit = ($("#leavetype_id option:selected").data("unit") || "WORKING_DAYS").toString().toLowerCase().replace(/_/g, " ");
                if(days > balance) {
                    $("#ajaxMessage").html('<div class="sp-alert sp-alert-warning"><i class="fas fa-exclamation-triangle"></i> Insufficient balance. You have only ' + balance + ' ' + unit + ' available.</div>');
                } else {
                    $("#ajaxMessage").html('');
                }
            }
        });
    }
}

function updateLeaveDateLimits() {
    var code = $("#leavetype_id option:selected").data("code") || "";
    var today = "<?php echo date('Y-m-d'); ?>";
    if(code === "SICK_FULL" || code === "SICK_HALF") {
        $("#from_date").removeAttr("min").attr("max", today);
    } else {
        $("#from_date").attr("min", today).removeAttr("max");
    }
}

function refreshLeaveBalance() {
    var selectedYear = ($("#from_date").val() || "<?php echo date('Y'); ?>").substring(0, 4);
    var pfno = $("input[name='selected_pfno']").val();
    if(!pfno) return;
    $.ajax({
        url: "<?php echo $RootPath; ?>/AjaxLeaveCalculator.php",
        type: "POST",
        dataType: "json",
        data: {action: "getLeaveBalance", pfno: pfno, year: selectedYear},
        success: function(response) {
            if(!response.success) return;
            var selectedCode = $("#leavetype_id option:selected").data("code");
            var selectedBalance = 0;
            $.each(response.data, function(index, item) {
                var option = $("#leavetype_id option[data-code='" + item.leavetype_code + "']");
                option.attr("data-balance", item.available).data("balance", item.available);
                if(item.leavetype_code === selectedCode) selectedBalance = item.available;
            });
            $("#leavetype_id option:selected").attr("data-balance", selectedBalance).data("balance", selectedBalance);
            updateBalance();
        }
    });
}

function updateBalance() {
    var selected = $("#leavetype_id option:selected");
    var balance = parseFloat(selected.data("balance")) || 0;
    var quantity = parseFloat($("#no_of_days").val()) || 0;
    var unit = (selected.data("unit") || "WORKING_DAYS").toString().toLowerCase().replace(/_/g, " ");

    $("#quantityLabel").text("Leave quantity (" + unit + ") *");
    if(quantity > balance && balance >= 0) {
        $("#ajaxMessage").html('<div class="sp-alert sp-alert-warning"><i class="fas fa-exclamation-triangle"></i> Insufficient balance. You have only ' + balance + ' ' + unit + ' available.</div>');
    } else {
        $("#ajaxMessage").html('');
    }

    checkMedicalCertRequirement();
}

function checkMedicalCertRequirement() {
    var leavetypeId = $("#leavetype_id").val();
    var days = parseFloat($("#no_of_days").val()) || 0;
    if(!leavetypeId) {
        $("#medicalCertRow").slideUp();
        $("#medical_cert_no, #medical_cert_date").prop("required", false);
        return;
    }
    $.ajax({
        url: "<?php echo $RootPath; ?>/AjaxLeaveCalculator.php",
        type: "POST",
        dataType: "json",
        data: {action: "checkMedicalCertRequired", leavetype_id: leavetypeId, days: days},
        success: function(data) {
            var required = data.success && data.requires_cert;
            $("#medicalCertRow").toggle(required);
            $("#medical_cert_no, #medical_cert_date").prop("required", required);
        }
    });
}

$("#leavetype_id, #no_of_days").on("change", function() {
    if(this.id === "leavetype_id") { updateLeaveDateLimits(); refreshLeaveBalance(); }
    updateBalance();
    calculateEndDate();
});
</script>

<?php include('includes/footer.inc'); ?>
