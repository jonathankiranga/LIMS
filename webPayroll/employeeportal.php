<?php
require_once 'employeeportal_bootstrap.php';
require_once 'ExtFunc/humanresource.inc';
require_once 'ExtFunc/Payrollfunctions.php';

$action = isset($_GET['action']) ? $_GET['action'] : '';
$message = '';
$error = '';

/* Refresh the idle timer for every request in an authenticated portal session. */
if(!empty($_SESSION['portal_pfno'])) {
    $_SESSION['portal_last_activity'] = time();
}

/* A signed email link opens only the employee identified by its PF number. */
if(isset($_GET['emp']) && isset($_GET['token']) &&
   is_string($_GET['emp']) && is_string($_GET['token'])) {
    $linkPfno = trim($_GET['emp']);
    $linkToken = trim($_GET['token']);
    $configFile = dirname(__FILE__) . '/Mailer/EmailConfig.php';
    $mailConfig = is_file($configFile) && is_readable($configFile) ? require $configFile : array();
    $linkSecret = isset($mailConfig['leave_link_secret']) ? trim((string)$mailConfig['leave_link_secret']) : '';
    $expectedToken = ($linkPfno !== '' && strlen($linkSecret) >= 32)
        ? hash_hmac('sha256', $linkPfno, $linkSecret) : '';
    if($expectedToken !== '' && hash_equals($expectedToken, $linkToken)) {
        $linkedEmployee = portal_employee_active($linkPfno);
        if($linkedEmployee) {
            session_regenerate_id(true);
            $_SESSION['portal_pfno'] = $linkedEmployee['pf_no'];
            $_SESSION['portal_last_activity'] = time();
            unset($_SESSION['portal_session_expired']);
            header('Location: ' . portal_url());
            exit;
        }
    }
    $error = 'This employee leave link is invalid, or the employee record is inactive. Ask HR to resend the link.';
}

function portal_employee_active($pfno) {
    global $db;
    $safe = DB_escape_string($pfno);
    $result = DB_query("SELECT pf_no, fname, mname, lname, email, department, dateemployed, dateterminated, Inactive, status
                        FROM prlemployeemaster
                        WHERE pf_no = '$safe' AND COALESCE(Inactive,0) = 0
                          AND (dateterminated IS NULL OR dateterminated = '0000-00-00' OR dateterminated >= CURDATE())
                        LIMIT 1", $db, '', '', false, false);
    return $result ? DB_fetch_array($result) : false;
}
function portal_leave_dates($from, $quantity, $unit) {
    global $db;
    $quantity = (int)$quantity;
    if($quantity < 1 || $quantity > 366) return false;
    $date = new DateTime($from);
    if($unit === 'WORKING_DAYS') {
        $count = 0; $guard = 0;
        while($count < $quantity && $guard < 740) {
            $dow = (int)$date->format('w');
            $dayResult = DB_query("SELECT is_working_day FROM prlweekends WHERE day_number = $dow AND active = 1 LIMIT 1", $db, '', '', false, false);
            $dayRow = $dayResult ? DB_fetch_array($dayResult) : false;
            $working = $dayRow ? ((int)$dayRow['is_working_day'] === 1) : ($dow !== 0 && $dow !== 6);
            if($working) {
                $day = $date->format('Y-m-d');
                $holiday = DB_query("SELECT holiday_id FROM prlkenyaholidays WHERE holiday_date = '$day' AND active = 1 LIMIT 1", $db, '', '', false, false);
                if(!$holiday || DB_num_rows($holiday) === 0) $count++;
            }
            if($count < $quantity) $date->modify('+1 day');
            $guard++;
        }
        if($count !== $quantity) return false;
        $end = $date->format('Y-m-d');
    } elseif($unit === 'CALENDAR_DAYS') {
        $date->modify('+' . ($quantity - 1) . ' days');
        $end = $date->format('Y-m-d');
    } elseif($unit === 'CALENDAR_MONTHS') {
        $startDay = (int)$date->format('j');
        $target = ((int)$date->format('Y')) * 12 + ((int)$date->format('n') - 1) + $quantity;
        $year = (int)floor($target / 12);
        $month = ($target % 12) + 1;
        $last = (int)date('t', strtotime(sprintf('%04d-%02d-01', $year, $month)));
        $date = new DateTime(sprintf('%04d-%02d-%02d', $year, $month, min($startDay, $last)));
        if($startDay <= $last) $date->modify('-1 day');
        $end = $date->format('Y-m-d');
    } else {
        return false;
    }
    $return = new DateTime($end);
    $return->modify('+1 day');
    for($guard=0; $guard<740; $guard++) {
        $dow = (int)$return->format('w');
        $dayResult = DB_query("SELECT is_working_day FROM prlweekends WHERE day_number = $dow AND active = 1 LIMIT 1", $db, '', '', false, false);
        $dayRow = $dayResult ? DB_fetch_array($dayResult) : false;
        $working = $dayRow ? ((int)$dayRow['is_working_day'] === 1) : ($dow !== 0 && $dow !== 6);
        $day = $return->format('Y-m-d');
        $holiday = $working ? DB_query("SELECT holiday_id FROM prlkenyaholidays WHERE holiday_date = '$day' AND active = 1 LIMIT 1", $db, '', '', false, false) : false;
        if($working && (!$holiday || DB_num_rows($holiday) === 0)) break;
        $return->modify('+1 day');
    }
    return array('to_date'=>$end, 'return_date'=>$return->format('Y-m-d'));
}
function portal_create_approval_workflow($appRef, $employee, $leaveTypeId) {
    global $db;
    $pfno = DB_escape_string($employee['pf_no']);
    $department = DB_escape_string($employee['department']);
    $workflowResult = DB_query("SELECT * FROM prlleaveworkflows WHERE leavetype_id = " . (int)$leaveTypeId . " AND active = 1 ORDER BY approval_level", $db);
    $sequence = 1;
    $hrAdded = false;
    while($workflowResult && ($workflow = DB_fetch_array($workflowResult))) {
        $approver = '';
        if($workflow['approver_type'] === 'HOD') {
            $deptResult = DB_query("SELECT hod FROM prldepartments WHERE code = '$department' LIMIT 1", $db);
            $dept = $deptResult ? DB_fetch_array($deptResult) : false;
            if($dept && !empty($dept['hod'])) $approver = $dept['hod'];
        } elseif($workflow['approver_type'] === 'HR') {
            $hrResult = DB_query("SELECT e.pf_no FROM prlemployeemaster e
                                  INNER JOIN prlpositions p ON e.position = p.code
                                  WHERE (p.name LIKE '%HR%' OR p.name LIKE '%Human Resource%')
                                    AND COALESCE(e.Inactive,0) = 0
                                    AND (e.dateterminated IS NULL OR e.dateterminated >= CURDATE())
                                  ORDER BY e.pf_no LIMIT 1", $db);
            $hr = $hrResult ? DB_fetch_array($hrResult) : false;
            if($hr) { $approver = $hr['pf_no']; $hrAdded = true; }
        } elseif($workflow['approver_type'] === 'MANAGER') {
            $managerResult = DB_query("SELECT e.pf_no FROM prlemployeemaster e
                                       INNER JOIN prlpositions p ON e.position = p.code
                                       WHERE e.department = '$department' AND p.name LIKE '%Manager%'
                                         AND e.pf_no <> '$pfno' AND COALESCE(e.Inactive,0) = 0
                                         AND (e.dateterminated IS NULL OR e.dateterminated >= CURDATE())
                                       ORDER BY e.pf_no LIMIT 1", $db);
            $manager = $managerResult ? DB_fetch_array($managerResult) : false;
            if($manager) $approver = $manager['pf_no'];
        } elseif($workflow['approver_type'] === 'SPECIFIC_USER' && !empty($workflow['approver_pfno'])) {
            $approver = $workflow['approver_pfno'];
        }
        if($approver !== '') {
            $safeApprover = DB_escape_string($approver);
            DB_query(sprintf("INSERT INTO prlleaveapprovaltrans
                (application_ref, approval_level, approver_pfno, department, approval_status, sequence_order)
                VALUES ('%s', %d, '%s', %d, 'PENDING', %d)",
                DB_escape_string($appRef), (int)$workflow['approval_level'], $safeApprover, (int)$department, $sequence), $db);
        }
        $sequence++;
    }
    $typeResult = DB_query("SELECT leavetype_code, requires_medical_certificate FROM prlleavetypes WHERE leavetype_id = " . (int)$leaveTypeId, $db);
    $type = $typeResult ? DB_fetch_array($typeResult) : false;
    if($type && in_array($type['leavetype_code'], array('SICK_FULL','SICK_HALF','MATERNITY')) && !$hrAdded) {
        $hrResult = DB_query("SELECT e.pf_no FROM prlemployeemaster e
                              INNER JOIN prlpositions p ON e.position = p.code
                              WHERE (p.name LIKE '%HR%' OR p.name LIKE '%Human Resource%' OR p.name LIKE '%Director%')
                                AND COALESCE(e.Inactive,0) = 0
                              ORDER BY e.pf_no LIMIT 1", $db);
        $hr = $hrResult ? DB_fetch_array($hrResult) : false;
        if($hr) {
            $sequence++;
            DB_query(sprintf("INSERT INTO prlleaveapprovaltrans
                (application_ref, approval_level, approver_pfno, department, approval_status, sequence_order)
                VALUES ('%s', %d, '%s', %d, 'PENDING', %d)",
                DB_escape_string($appRef), $sequence, DB_escape_string($hr['pf_no']), (int)$department, $sequence), $db);
        }
    }
    $countResult = DB_query("SELECT COUNT(*) AS total FROM prlleaveapprovaltrans WHERE application_ref = '" . DB_escape_string($appRef) . "'", $db);
    $countRow = $countResult ? DB_fetch_array($countResult) : false;
    if(!$countRow || (int)$countRow['total'] === 0) {
        DB_query("UPDATE prlleaveapplications SET status = 'PENDING_HR' WHERE application_ref = '" . DB_escape_string($appRef) . "'", $db);
    }
}

if(isset($_GET['action']) && $_GET['action'] === 'activate') {
    $token = (isset($_GET['token']) && is_string($_GET['token'])) ? $_GET['token'] : '';
    $tokenHash = hash('sha256', $token);
    $safeHash = DB_escape_string($tokenHash);
    $inviteResult = DB_query("SELECT u.portal_user_id, u.pf_no, u.email, u.activation_expires, e.fname, e.lname
                              FROM employee_leave_portal_users u
                              INNER JOIN prlemployeemaster e ON e.pf_no = u.pf_no
                              WHERE u.activation_token_hash = '$safeHash'
                                AND u.activation_expires >= NOW()
                                AND u.is_active = 1
                                AND COALESCE(e.Inactive,0) = 0
                                AND (e.dateterminated IS NULL OR e.dateterminated = '0000-00-00' OR e.dateterminated >= CURDATE())
                              LIMIT 1", $db, '', '', false, false);
    $invite = $inviteResult ? DB_fetch_array($inviteResult) : false;
    if(!$invite) {
        $error = 'This activation link is invalid or has expired. Ask HR to issue a new invitation.';
    } elseif(isset($_POST['activate_account'])) {
        if(!portal_csrf_valid()) {
            $error = 'Your form session expired. Refresh the page and try again.';
        } elseif(strlen($_POST['password']) < 10 || $_POST['password'] !== $_POST['confirm_password']) {
            $error = 'Choose a password of at least 10 characters and enter it identically twice.';
        } else {
            $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
            $safePasswordHash = DB_escape_string($passwordHash);
            DB_query("UPDATE employee_leave_portal_users
                      SET password_hash = '$safePasswordHash', activated_at = NOW(),
                          activation_token_hash = NULL, activation_expires = NULL,
                          is_active = 1
                      WHERE portal_user_id = " . (int)$invite['portal_user_id'], $db);
            $_SESSION['portal_pfno'] = $invite['pf_no'];
            session_regenerate_id(true);
            header('Location: ' . portal_url());
            exit;
        }
    }
}

if(isset($_POST['portal_login'])) {
    if(!portal_csrf_valid()) {
        $error = 'Your login session expired. Refresh the page and try again.';
    } else {
        $email = (isset($_POST['email']) && is_string($_POST['email'])) ? strtolower(trim($_POST['email'])) : '';
        $safeEmail = DB_escape_string($email);
        $loginPfno = (isset($_POST['pf_no']) && is_string($_POST['pf_no'])) ? DB_escape_string(trim($_POST['pf_no'])) : '';
        $loginPassword = (isset($_POST['password']) && is_string($_POST['password'])) ? $_POST['password'] : '';
        $loginResult = DB_query("SELECT u.pf_no, u.password_hash
                                 FROM employee_leave_portal_users u
                                 INNER JOIN prlemployeemaster e ON e.pf_no = u.pf_no
                                 WHERE u.pf_no = '$loginPfno' AND LOWER(u.email) = '$safeEmail' AND u.is_active = 1
                                   AND u.password_hash IS NOT NULL
                                   AND COALESCE(e.Inactive,0) = 0
                                   AND (e.dateterminated IS NULL OR e.dateterminated = '0000-00-00' OR e.dateterminated >= CURDATE())
                                 LIMIT 1", $db, '', '', false, false);
        $account = $loginResult ? DB_fetch_array($loginResult) : false;
        if($account && $loginPassword !== '' && password_verify($loginPassword, $account['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['portal_pfno'] = $account['pf_no'];
            DB_query("UPDATE employee_leave_portal_users SET last_login = NOW() WHERE pf_no = '" . DB_escape_string($account['pf_no']) . "'", $db);
            header('Location: ' . portal_url());
            exit;
        }
        $error = 'The email address or password is incorrect, or the employee account is inactive.';
    }
}

if(isset($_GET['action']) && $_GET['action'] === 'logout') {
    unset($_SESSION['portal_pfno']);
    session_regenerate_id(true);
    header('Location: ' . portal_url());
    exit;
}

$employee = false;
if(!empty($_SESSION['portal_pfno'])) {
    $employee = portal_employee_active($_SESSION['portal_pfno']);
    if(!$employee) {
        unset($_SESSION['portal_pfno'], $_SESSION['portal_last_activity']);
    }
}
if(!empty($_SESSION['portal_session_expired'])) {
    $error = 'Your leave portal session expired after five minutes of inactivity. Reopen the link in your email to continue.';
    unset($_SESSION['portal_session_expired']);
}

if($employee && isset($_POST['submit_leave'])) {
    if(!portal_csrf_valid()) {
        $error = 'Your form session expired. Refresh the page and try again.';
    } else {
        $typeId = (int)$_POST['leavetype_id'];
        $quantity = (isset($_POST['quantity']) && is_scalar($_POST['quantity'])) ? (float)$_POST['quantity'] : 0;
        $from = (isset($_POST['from_date']) && is_string($_POST['from_date'])) ? trim($_POST['from_date']) : '';
        $reason = (isset($_POST['reason']) && is_string($_POST['reason'])) ? trim($_POST['reason']) : '';
        $medicalNo = (isset($_POST['medical_certificate_no']) && is_string($_POST['medical_certificate_no'])) ? trim($_POST['medical_certificate_no']) : '';
        $medicalDate = (isset($_POST['medical_certificate_date']) && is_string($_POST['medical_certificate_date'])) ? trim($_POST['medical_certificate_date']) : '';
        $safePfno = DB_escape_string($employee['pf_no']);
        $typeResult = DB_query("SELECT * FROM prlleavetypes WHERE leavetype_id = $typeId AND active = 1 LIMIT 1", $db);
        $leaveType = DB_fetch_array($typeResult);
        $errors = array();
        if(!$leaveType) $errors[] = 'Select a valid active leave type.';
        if(!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || strtotime($from) === false) $errors[] = 'Enter a valid leave start date.';
        if($leaveType && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) && strtotime($from) !== false) {
            $eligibility = CheckLeaveEligibility($employee['pf_no'], $typeId, $from);
            if(!$eligibility['eligible']) $errors[] = $eligibility['reason'];
        }
        if($quantity <= 0 || $quantity > 366) $errors[] = 'Enter a valid leave quantity.';
        if($leaveType && $leaveType['requires_medical_certificate'] && ($medicalNo === '' || $medicalDate === '')) $errors[] = 'A medical certificate reference and date are required.';
        if($leaveType && $leaveType['requires_handover'] && empty($_POST['handover_to'])) $errors[] = 'Select the employee who will receive your handover.';
        if($leaveType && $leaveType['leavetype_code'] === 'PATERNITY' && $reason === '') $errors[] = 'Enter the birth-evidence reference in the notes.';
        if($leaveType && $leaveType['leavetype_code'] === 'PRE_ADOPTIVE' && $reason === '') $errors[] = 'Enter the adoption placement document references in the notes.';
        if($leaveType && $leaveType['leavetype_code'] === 'MATERNITY' && strtotime($from) < strtotime('+7 days') && $reason === '') $errors[] = 'Explain the circumstances for shorter maternity notice.';
        if($leaveType && $leaveType['leavetype_code'] === 'PRE_ADOPTIVE' && strtotime($from) < strtotime('+14 days')) $errors[] = 'Pre-adoptive leave requires at least 14 days notice.';
        if($leaveType && in_array($leaveType['leavetype_code'], array('SICK_FULL','SICK_HALF')) && $from > date('Y-m-d')) $errors[] = 'Sick leave cannot start on a future date.';
        if($leaveType && !in_array($leaveType['leavetype_code'], array('SICK_FULL','SICK_HALF')) && $from < date('Y-m-d')) $errors[] = 'Only sick leave can be backdated.';
        if($leaveType && $from < date('Y-m-d', strtotime($employee['dateemployed']))) $errors[] = 'Leave cannot be recorded before the employee start date.';
        if($leaveType && (int)$leaveType['min_service_months'] > 0) {
            $hireDate = new DateTime($employee['dateemployed']);
            $leaveStart = new DateTime($from);
            $serviceMonths = ($hireDate->diff($leaveStart)->y * 12) + $hireDate->diff($leaveStart)->m;
            if($serviceMonths < (int)$leaveType['min_service_months']) $errors[] = 'The minimum service requirement for this leave type has not been met.';
        }
        $handoverTo = (isset($_POST['handover_to']) && is_string($_POST['handover_to'])) ? trim($_POST['handover_to']) : '';
        if($leaveType && $leaveType['requires_handover'] && $handoverTo !== '') {
            $safeHandover = DB_escape_string($handoverTo);
            $handoverResult = DB_query("SELECT pf_no FROM prlemployeemaster
                                        WHERE pf_no = '$safeHandover' AND pf_no <> '$safePfno'
                                          AND COALESCE(Inactive,0) = 0
                                          AND (dateterminated IS NULL OR dateterminated >= CURDATE())
                                        LIMIT 1", $db);
            if(!$handoverResult || DB_num_rows($handoverResult) === 0) $errors[] = 'Select a valid active colleague for the handover.';
        }
        if($leaveType && in_array($leaveType['leavetype_code'], array('SICK_FULL','SICK_HALF')) && $from >= date('Y-m-d', strtotime($employee['dateemployed'] . ' +2 months'))) {
            $hireDate = new DateTime($employee['dateemployed']);
            $leaveStart = new DateTime($from);
            $periodStart = clone $hireDate;
            while($periodStart > $leaveStart) $periodStart->modify('-1 year');
            while((clone $periodStart)->modify('+1 year') <= $leaveStart) $periodStart->modify('+1 year');
            $periodEnd = clone $periodStart;
            $periodEnd->modify('+1 year');
            $periodStartSql = $periodStart->format('Y-m-d');
            $periodEndSql = $periodEnd->format('Y-m-d');
            $sickResult = DB_query("SELECT lt.leavetype_code,
                                           SUM(CASE WHEN la.status IN ('APPROVED','COMPLETED') THEN la.applied_days ELSE 0 END) AS used_quantity,
                                           SUM(CASE WHEN la.status IN ('PENDING','PENDING_HOD','PENDING_HR') THEN la.applied_days ELSE 0 END) AS pending_quantity
                                    FROM prlleaveapplications la
                                    INNER JOIN prlleavetypes lt ON la.leavetype_id = lt.leavetype_id
                                    WHERE la.pfno = '$safePfno'
                                      AND lt.leavetype_code IN ('SICK_FULL','SICK_HALF')
                                      AND la.from_date >= '$periodStartSql' AND la.from_date < '$periodEndSql'
                                      AND la.status IN ('APPROVED','COMPLETED','PENDING','PENDING_HOD','PENDING_HR')
                                    GROUP BY lt.leavetype_code", $db);
            $sick = array('SICK_FULL'=>array('used'=>0,'pending'=>0),'SICK_HALF'=>array('used'=>0,'pending'=>0));
            while($sickResult && ($sickRow = DB_fetch_array($sickResult))) {
                $sick[$sickRow['leavetype_code']]['used'] = (float)$sickRow['used_quantity'];
                $sick[$sickRow['leavetype_code']]['pending'] = (float)$sickRow['pending_quantity'];
            }
            if($leaveType['leavetype_code'] === 'SICK_FULL' &&
               $sick['SICK_FULL']['used'] + $sick['SICK_FULL']['pending'] + $quantity > 7.00) {
                $errors[] = 'The seven-day full-pay sick leave limit for this 12-month service period would be exceeded.';
            }
            if($leaveType['leavetype_code'] === 'SICK_HALF') {
                if($sick['SICK_FULL']['used'] < 7.00) $errors[] = 'Half-pay sick leave is available only after seven full-pay sick-leave days have been approved and exhausted.';
                elseif($sick['SICK_HALF']['used'] + $sick['SICK_HALF']['pending'] + $quantity > 7.00) $errors[] = 'The additional seven-day half-pay sick leave limit would be exceeded.';
            }
        } elseif($leaveType && in_array($leaveType['leavetype_code'], array('SICK_FULL','SICK_HALF'))) {
            $errors[] = 'Statutory sick leave becomes available after two consecutive months of service.';
        }
        $year = (int)date('Y', strtotime($from));
        $balanceResult = DB_query("SELECT entitled_days, carried_over_days, used_days, pending_days, encashed_days
                                   FROM prlleavebalances WHERE pfno = '$safePfno' AND leavetype_id = $typeId AND year = $year LIMIT 1", $db);
        $balance = DB_fetch_array($balanceResult);
        if(!$balance) $errors[] = 'No leave balance has been assigned for this leave type and year. Contact HR.';
        $available = $balance ? max(0, (float)$balance['entitled_days'] + (float)$balance['carried_over_days'] - (float)$balance['used_days'] - (float)$balance['pending_days'] - (float)$balance['encashed_days']) : 0;
        if($balance && $quantity > $available) $errors[] = 'Insufficient leave balance. Available: ' . number_format($available, 2);
        $dateRange = ($leaveType && $from && $quantity > 0) ? portal_leave_dates($from, $quantity, $leaveType['entitlement_unit']) : false;
        if(!$dateRange) {
            $errors[] = 'Unable to calculate the leave dates using the configured working days and public holidays.';
        } elseif($leaveType['entitlement_unit'] !== 'CALENDAR_MONTHS' &&
                 date('Y', strtotime($from)) !== date('Y', strtotime($dateRange['to_date']))) {
            $errors[] = 'This leave balance is maintained by calendar year. Split the application at 31 December and submit a separate request for each year.';
        }
        if(count($errors) === 0) {
            $appRef = 'LV' . date('Ymd') . strtoupper(substr(bin2hex(random_bytes(5)), 0, 6));
            $safeRef = DB_escape_string($appRef);
            $safeReason = DB_escape_string($reason);
            $safeHandoverSql = $handoverTo !== '' ? "'" . DB_escape_string($handoverTo) . "'" : 'NULL';
            $safeMedicalNo = $medicalNo !== '' ? "'" . DB_escape_string($medicalNo) . "'" : 'NULL';
            $safeMedicalDate = $medicalDate !== '' ? "'" . DB_escape_string($medicalDate) . "'" : 'NULL';
            $payPercentage = (float)$leaveType['pay_percentage'];
            $paid = (int)$leaveType['paid_leave'];
            $requiresHr = ((int)$leaveType['requires_medical_certificate'] || in_array($leaveType['leavetype_code'], array('SICK_FULL','SICK_HALF','MATERNITY'))) ? 1 : 0;
            DB_Txn_Begin($db);
            $lockedBalanceResult = DB_query("SELECT entitled_days, carried_over_days, used_days, pending_days, encashed_days
                                             FROM prlleavebalances
                                             WHERE pfno = '$safePfno' AND leavetype_id = $typeId AND year = $year
                                             FOR UPDATE", $db, '', '', false, false);
            $lockedBalance = $lockedBalanceResult ? DB_fetch_array($lockedBalanceResult) : false;
            $lockedAvailable = $lockedBalance
                ? max(0, (float)$lockedBalance['entitled_days'] + (float)$lockedBalance['carried_over_days']
                    - (float)$lockedBalance['used_days'] - (float)$lockedBalance['pending_days'] - (float)$lockedBalance['encashed_days'])
                : 0;

            if(!$lockedBalance || $quantity > $lockedAvailable) {
                DB_Txn_Rollback($db);
                $errors[] = 'Your available balance changed while submitting. Refresh the page and check your balance.';
            } else {
                $insert = sprintf("INSERT INTO prlleaveapplications
                    (application_ref, pfno, leavetype_id, applied_days, from_date, to_date,
                     expected_return_date, handover_to, reason, medical_certificate_no, medical_certificate_date,
                     status, is_paid, pay_percentage, year, created_by, requires_hr_approval)
                    VALUES ('%s','%s',%d,%.2f,'%s','%s','%s',%s,'%s',%s,%s,'PENDING',%d,%.2f,%d,'%s',%d)",
                    $safeRef, $safePfno, $typeId, $quantity, DB_escape_string($from),
                    DB_escape_string($dateRange['to_date']), DB_escape_string($dateRange['return_date']),
                    $safeHandoverSql, $safeReason, $safeMedicalNo, $safeMedicalDate, $paid, $payPercentage,
                    $year, $safePfno, $requiresHr);
                $insertResult = DB_query($insert, $db, '', '', false, false);
                $balanceUpdate = $insertResult ? DB_query("UPDATE prlleavebalances
                    SET pending_days = pending_days + $quantity,
                        available_days = GREATEST(0, entitled_days + carried_over_days - used_days
                            - (pending_days + $quantity) - encashed_days)
                    WHERE pfno = '$safePfno' AND leavetype_id = $typeId AND year = $year", $db, '', '', false, false) : false;

                if(!$insertResult || !$balanceUpdate || mysqli_affected_rows($db) !== 1) {
                    DB_Txn_Rollback($db);
                    $errors[] = 'The leave request and balance reservation could not both be saved. Contact HR.';
                } else {
                    portal_create_approval_workflow($appRef, $employee, $typeId);
                    $approvalCountResult = DB_query("SELECT COUNT(*) AS approval_count
                                                     FROM prlleaveapprovaltrans
                                                     WHERE application_ref = '$safeRef'
                                                       AND approval_status = 'PENDING'", $db, '', '', false, false);
                    $approvalCount = $approvalCountResult ? DB_fetch_array($approvalCountResult) : false;
                    $notificationQueued = ($approvalCount && (int)$approvalCount['approval_count'] > 0)
                        ? NotifyCurrentLeaveApprovers($appRef, $db) : false;

                    if(!$approvalCount || (int)$approvalCount['approval_count'] < 1 || !$notificationQueued) {
                        DB_Txn_Rollback($db);
                        $errors[] = 'No active approver could be assigned. Contact HR to configure the approval workflow.';
                    } else {
                        DB_Txn_Commit($db);
                        $message = 'Leave application submitted. Your reference is ' . $appRef . '.';
                    }
                }
            }
        } else {
            $error = implode(' ', $errors);
        }
        if(count($errors) > 0) $error = implode(' ', $errors);
    }
}

if($employee) {
    $year = (int)date('Y');
    $safePfno = DB_escape_string($employee['pf_no']);
    $balanceResult = DB_query("SELECT lt.leavetype_name, lt.entitlement_unit, lt.pay_percentage,
                                      lb.entitled_days, lb.carried_over_days, lb.used_days,
                                      lb.pending_days, lb.encashed_days,
                                      GREATEST(0, lb.entitled_days + lb.carried_over_days - lb.used_days - lb.pending_days - lb.encashed_days) AS available_days
                               FROM prlleavebalances lb
                               INNER JOIN prlleavetypes lt ON lt.leavetype_id = lb.leavetype_id
                               WHERE lb.pfno = '$safePfno' AND lb.year = $year
                               ORDER BY lt.sort_order", $db);
    $applicationResult = DB_query("SELECT la.application_ref, lt.leavetype_name, la.from_date, la.to_date,
                                          la.expected_return_date, la.applied_days, lt.entitlement_unit,
                                          la.status, la.reason, la.created_at
                                   FROM prlleaveapplications la
                                   INNER JOIN prlleavetypes lt ON lt.leavetype_id = la.leavetype_id
                                   WHERE la.pfno = '$safePfno'
                                   ORDER BY la.created_at DESC LIMIT 50", $db);
    $typeResult = DB_query("SELECT leavetype_id, leavetype_name, entitlement_unit, pay_percentage, requires_medical_certificate
                            FROM prlleavetypes WHERE active = 1 ORDER BY sort_order", $db);
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Employee Leave Portal - <?php echo portal_h($portalCompanyName); ?></title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f3f6fa;color:#1d2939;font-family:Arial,sans-serif}.top{background:#132b45;color:#fff;padding:20px 5%;display:flex;justify-content:space-between;align-items:center}.top a{color:#fff}.wrap{max-width:1120px;margin:30px auto;padding:0 18px}.card{background:#fff;border:1px solid #e3e8ef;border-radius:12px;padding:22px;margin-bottom:18px;box-shadow:0 3px 14px rgba(16,24,40,.04)}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:14px}.metric{background:#f8fafc;border-radius:9px;padding:16px}.metric strong{display:block;font-size:25px;margin-top:8px}.field{margin:12px 0}.field label{display:block;font-weight:600;margin-bottom:6px}.field input,.field select,.field textarea{width:100%;padding:11px;border:1px solid #cfd7e3;border-radius:7px;font:inherit}.btn{background:#1769aa;color:#fff;border:0;padding:11px 17px;border-radius:7px;cursor:pointer;text-decoration:none;display:inline-block}.muted{color:#667085}.alert{padding:12px;border-radius:7px;margin:14px 0;background:#eaf5ff}.error{background:#fff0f0;color:#9d2020}.success{background:#ecfdf3;color:#067647}table{width:100%;border-collapse:collapse}th,td{text-align:left;padding:10px;border-bottom:1px solid #e7ebf0;font-size:14px}th{background:#f8fafc}.login{max-width:440px;margin:55px auto}.pill{font-size:12px;padding:4px 8px;background:#edf2f7;border-radius:20px}
</style>
</head>
<body>
<header class="top"><div><strong><?php echo portal_h($portalCompanyName); ?></strong><div class="muted" style="color:#d6e0ea">Employee Leave Portal</div></div>
<?php if($employee): ?><div><?php echo portal_h($employee['fname'].' '.$employee['lname']); ?> &nbsp; <a href="<?php echo portal_h(portal_url('action=logout')); ?>">Close portal</a></div><?php endif; ?></header>
<main class="wrap">
<?php if($message !== ''): ?><div class="alert success"><?php echo portal_h($message); ?></div><?php endif; ?>
<?php if($error !== ''): ?><div class="alert error"><?php echo portal_h($error); ?></div><?php endif; ?>

<?php if($action === 'activate' && !$employee): ?>
<section class="card login"><h2>Activate your employee account</h2>
<?php if(isset($invite) && $invite): ?>
<p class="muted">Set a password for your employee leave portal account associated with <?php echo portal_h($invite['email']); ?>.</p>
<form method="post" action="<?php echo portal_h(portal_url('action=activate&token=' . rawurlencode($token))); ?>">
<input type="hidden" name="portal_csrf" value="<?php echo portal_h($_SESSION['portal_csrf']); ?>">
<div class="field"><label>New password</label><input type="password" name="password" minlength="10" autocomplete="new-password" required></div>
<div class="field"><label>Confirm password</label><input type="password" name="confirm_password" minlength="10" autocomplete="new-password" required></div>
<button class="btn" name="activate_account" value="1">Activate account</button></form>
<?php endif; ?></section>
<?php elseif(!$employee): ?>
<section class="card login"><h2>Employee access required</h2><p class="muted">Open the personal leave portal link sent to your email address. If you need access, contact HR and request that the link be resent.</p>
</section>
<?php else: ?>
<section class="card"><h2>My leave balances — <?php echo $year; ?></h2><div class="grid">
<?php while($bal = DB_fetch_array($balanceResult)): ?>
<div class="metric"><span><?php echo portal_h($bal['leavetype_name']); ?></span><strong><?php echo number_format((float)$bal['available_days'],2); ?></strong><small class="muted"><?php echo portal_h(strtolower(str_replace('_',' ',$bal['entitlement_unit']))); ?> available</small><div class="muted">Entitled: <?php echo number_format((float)$bal['entitled_days'],2); ?> · Used: <?php echo number_format((float)$bal['used_days'],2); ?> · Pending: <?php echo number_format((float)$bal['pending_days'],2); ?></div></div>
<?php endwhile; ?></div></section>
<section class="card"><h2>Apply for leave</h2><form method="post" action="<?php echo portal_h(portal_url()); ?>">
<input type="hidden" name="portal_csrf" value="<?php echo portal_h($_SESSION['portal_csrf']); ?>">
<div class="grid"><div class="field"><label>Leave type</label><select name="leavetype_id" required><option value="">Select leave type</option>
<?php while($type = DB_fetch_array($typeResult)): ?><option value="<?php echo (int)$type['leavetype_id']; ?>"><?php echo portal_h($type['leavetype_name'].' — '.strtolower(str_replace('_',' ',$type['entitlement_unit'])).' — '.$type['pay_percentage'].'% pay'); ?></option><?php endwhile; ?>
</select></div><div class="field"><label>Start date</label><input type="date" name="from_date" min="<?php echo date('Y-m-d'); ?>" required></div><div class="field"><label>Quantity</label><input type="number" name="quantity" min="1" max="366" step="1" value="1" required></div></div>
<div class="grid"><div class="field"><label>Medical certificate reference (if required)</label><input type="text" name="medical_certificate_no"></div><div class="field"><label>Medical certificate date</label><input type="date" name="medical_certificate_date"></div></div>
<div class="field"><label>Handover to (if required)</label><input type="text" name="handover_to" placeholder="Colleague payroll number"></div><div class="field"><label>Reason / supporting document references</label><textarea name="reason" rows="3"></textarea></div>
<button class="btn" type="submit" name="submit_leave" value="1">Submit leave application</button></form></section>
<section class="card"><h2>My leave applications</h2><div style="overflow-x:auto"><table><thead><tr><th>Reference</th><th>Leave type</th><th>Dates</th><th>Quantity</th><th>Status</th><th>Submitted</th></tr></thead><tbody>
<?php if(DB_num_rows($applicationResult) === 0): ?><tr><td colspan="6" class="muted">No leave applications found.</td></tr><?php else: while($app = DB_fetch_array($applicationResult)): ?><tr><td><?php echo portal_h($app['application_ref']); ?></td><td><?php echo portal_h($app['leavetype_name']); ?></td><td><?php echo portal_h($app['from_date'].' to '.$app['to_date']); ?><br><small class="muted">Return: <?php echo portal_h($app['expected_return_date']); ?></small></td><td><?php echo number_format((float)$app['applied_days'],2); ?> <?php echo portal_h(strtolower(str_replace('_',' ',$app['entitlement_unit']))); ?></td><td><span class="pill"><?php echo portal_h($app['status']); ?></span></td><td><?php echo portal_h($app['created_at']); ?></td></tr><?php endwhile; endif; ?></tbody></table></div></section>
<?php endif; ?>
</main></body></html>
