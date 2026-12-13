<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once('leave_link_access.inc.php');
require_once('includes/session.inc');
require_once('includes/SQL_CommonFunctions.inc');

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$response = ['success' => false, 'data' => null, 'message' => ''];

if ($LeaveLinkSessionExpired) {
    http_response_code(440);
    echo json_encode(['success' => false, 'message' => 'Your leave application session expired. Reopen the link sent by HR.']);
    exit;
}

if(!isset($db)) {
    echo json_encode(['success' => false, 'message' => 'Database connection not established']);
    exit;
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';

if ($LeaveLinkAccess) {
    /* Employee-link sessions may use only the three read-only helpers needed by the form. */
    if (!in_array($action, array('getLeaveBalance', 'calculateDates', 'checkMedicalCertRequired'), true)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'This action is not available in the employee leave portal.']);
        exit;
    }
    if ($action === 'getLeaveBalance') {
        /* Never trust a PF number supplied by the browser in a public employee session. */
        $_POST['pfno'] = $LeaveLinkPfno;
    }
}

switch($action) {
    case 'getLeaveBalance':
        getLeaveBalance($db, $_POST['pfno'] ?? '', $_POST['year'] ?? date('Y'));
        break;
    
    case 'calculateDates':
        calculateDates($db, $_POST['from_date'] ?? '', $_POST['days'] ?? 1, $_POST['leavetype_id'] ?? 0);
        break;
    
    case 'checkEligibility':
        checkEligibility($db, $_POST['pfno'] ?? '', $_POST['leavetype_id'] ?? 0);
        break;
    
    case 'checkMedicalCertRequired':
        checkMedicalCertRequired($db, $_POST['leavetype_id'] ?? 0, $_POST['days'] ?? 0);
        break;
    
    case 'getProRata':
        getProRata($db, $_POST['pfno'] ?? '', $_POST['leavetype_id'] ?? 0, $_POST['year'] ?? date('Y'));
        break;
    
    case 'calculateWorkingDays':
        calculateWorkingDays($db, $_POST['from_date'] ?? '', $_POST['to_date'] ?? '');
        break;
    
    case 'getUpcomingHolidays':
        getUpcomingHolidays($db);
        break;
    
    case 'getEmployees':
        getEmployees($db, $_POST['department'] ?? '');
        break;
    
    case 'getApprovalChain':
        getApprovalChain($db, $_POST['pfno'] ?? '');
        break;
    
    default:
        $response['message'] = 'Invalid action';
        echo json_encode($response);
}

function getLeaveBalance($db, $pfno, $year) {
    $sql = "SELECT lb.*, lt.leavetype_name, lt.leavetype_code, lt.color_code, lt.default_quantity, lt.entitlement_unit, lt.pay_percentage
            FROM prlleavebalances lb
            INNER JOIN prlleavetypes lt ON lb.leavetype_id = lt.leavetype_id
            WHERE lb.pfno = '$pfno' AND lb.year = $year AND lt.active = 1
            ORDER BY lt.sort_order";
    $result = DB_query($sql, $db);
    
    $balances = [];
    while($row = DB_fetch_array($result)) {
        $balances[] = [
            'leavetype_name' => $row['leavetype_name'],
            'leavetype_code' => $row['leavetype_code'],
            'color_code' => $row['color_code'],
            'entitlement_unit' => $row['entitlement_unit'],
            'pay_percentage' => (float)$row['pay_percentage'],
            'entitled' => (float)$row['entitled_days'],
            'carried_over' => (float)$row['carried_over_days'],
            'used' => (float)$row['used_days'],
            'pending' => (float)$row['pending_days'],
            'available' => max(0, (float)$row['entitled_days'] + (float)$row['carried_over_days'] - (float)$row['used_days'] - (float)$row['pending_days'] - (float)$row['encashed_days'])
        ];
    }
    
    echo json_encode(['success' => true, 'data' => $balances]);
}

function isConfiguredLeaveWorkingDay($db, $date) {
    $dow = (int)date('w', strtotime($date));
    $day_result = DB_query("SELECT is_working_day FROM prlweekends WHERE day_number = $dow AND active = 1 LIMIT 1", $db);
    $day = DB_fetch_array($day_result);
    $working = $day ? ((int)$day['is_working_day'] === 1) : ($dow != 0 && $dow != 6);
    if(!$working) return false;
    $holiday_result = DB_query("SELECT holiday_id FROM prlkenyaholidays WHERE holiday_date = '$date' AND active = 1 LIMIT 1", $db);
    return DB_num_rows($holiday_result) == 0;
}

function addLeaveCalendarMonths($dateString, $months) {
    $date = new DateTime($dateString);
    $startDay = (int)$date->format('j');
    $monthIndex = ((int)$date->format('Y')) * 12 + ((int)$date->format('n') - 1) + (int)$months;
    $year = (int)floor($monthIndex / 12);
    $month = ($monthIndex % 12) + 1;
    $lastDay = (int)date('t', strtotime(sprintf('%04d-%02d-01', $year, $month)));
    $endDate = new DateTime(sprintf('%04d-%02d-%02d', $year, $month, min($startDay, $lastDay)));
    if($startDay <= $lastDay) $endDate->modify('-1 day');
    return $endDate->format('Y-m-d');
}

function nextConfiguredWorkingDay($db, $date) {
    $date = new DateTime($date);
    $guard = 0;
    while(!isConfiguredLeaveWorkingDay($db, $date->format('Y-m-d')) && $guard < 740) {
        $date->modify('+1 day');
        $guard++;
    }
    return $guard < 740 ? $date->format('Y-m-d') : false;
}

function calculateDates($db, $from_date, $quantity, $leavetype_id) {
    $start = DateTime::createFromFormat('Y-m-d', $from_date);
    $quantity = (int)$quantity;
    $leavetype_id = (int)$leavetype_id;
    if(!$start || $start->format('Y-m-d') !== $from_date || $quantity < 1 || $quantity > 366 || $leavetype_id < 1) {
        echo json_encode(array('success' => false, 'message' => 'Invalid start date, leave type or entitlement quantity'));
        return;
    }

    $typeResult = DB_query("SELECT entitlement_unit FROM prlleavetypes WHERE leavetype_id = $leavetype_id AND active = 1", $db);
    $type = DB_fetch_array($typeResult);
    if(!$type) {
        echo json_encode(array('success' => false, 'message' => 'Leave type not found'));
        return;
    }

    $unit = $type['entitlement_unit'];
    $current = clone $start;
    if($unit == 'WORKING_DAYS') {
        $count = 0;
        $guard = 0;
        while($count < $quantity && $guard < 740) {
            if(isConfiguredLeaveWorkingDay($db, $current->format('Y-m-d'))) $count++;
            if($count < $quantity) $current->modify('+1 day');
            $guard++;
        }
        if($count != $quantity) {
            echo json_encode(array('success' => false, 'message' => 'Unable to calculate leave dates'));
            return;
        }
        $endDate = $current->format('Y-m-d');
    } elseif($unit == 'CALENDAR_DAYS') {
        $current->modify('+' . ($quantity - 1) . ' days');
        $endDate = $current->format('Y-m-d');
    } elseif($unit == 'CALENDAR_MONTHS') {
        $endDate = addLeaveCalendarMonths($from_date, $quantity);
    } else {
        echo json_encode(array('success' => false, 'message' => 'Unsupported leave entitlement unit'));
        return;
    }

    $returnDate = nextConfiguredWorkingDay($db, date('Y-m-d', strtotime($endDate . ' +1 day')));
    if(!$returnDate) {
        echo json_encode(array('success' => false, 'message' => 'Unable to calculate the return date'));
        return;
    }
    echo json_encode(array(
        'success' => true,
        'to_date' => $endDate,
        'to_date_display' => date('d/m/Y', strtotime($endDate)),
        'return_date' => $returnDate,
        'return_date_display' => date('d/m/Y', strtotime($returnDate)),
        'quantity' => $quantity,
        'entitlement_unit' => $unit
    ));
}

function checkMedicalCertRequired($db, $leavetype_id, $days) {
    if(empty($leavetype_id)) {
        echo json_encode(['success' => true, 'requires_cert' => false]);
        return;
    }
    
    $sql = "SELECT leavetype_code, requires_medical_certificate, leavetype_name FROM prlleavetypes WHERE leavetype_id = " . (int)$leavetype_id;
    $result = DB_query($sql, $db);
    $lt = DB_fetch_array($result);
    
    $requires_cert = false;
    $message = '';
    
    if($lt['requires_medical_certificate']) {
        $requires_cert = true;
        $message = $lt['leavetype_name'] . ' requires supporting medical documentation under the configured leave policy.';
    }
    
    if($lt['leavetype_code'] == 'SICK_FULL' || $lt['leavetype_code'] == 'SICK_HALF') {
        if($lt['requires_medical_certificate']) {
            $requires_cert = true;
            $message = 'Sick leave requires supporting medical documentation under the configured leave policy.';
        }
    }
    
    echo json_encode([
        'success' => true,
        'requires_cert' => $requires_cert,
        'message' => $message,
        'leavetype_name' => $lt['leavetype_name']
    ]);
}


function checkEligibility($db, $pfno, $leavetype_id) {
    $sql = "SELECT lt.*, e.dateemployed, e.status as gender
            FROM prlleavetypes lt
            INNER JOIN prlemployeemaster e ON 1=1
            WHERE lt.leavetype_id = $leavetype_id AND e.pf_no = '$pfno'";
    $result = DB_query($sql, $db);
    $lt = DB_fetch_array($result);
    
    if(!$lt) {
        echo json_encode(['success' => false, 'message' => 'Leave type not found']);
        return;
    }
    
    $eligible = true;
    $reasons = [];
    
    if($lt['gender_applicable'] != 'ALL') {
        $emp_gender = strtoupper(substr($lt['gender'], 0, 1));
        if($lt['gender_applicable'] == 'FEMALE' && $emp_gender != 'F') {
            $eligible = false;
            $reasons[] = 'This leave type is only for female employees';
        }
        if($lt['gender_applicable'] == 'MALE' && $emp_gender != 'M') {
            $eligible = false;
            $reasons[] = 'This leave type is only for male employees';
        }
    }

    if($lt['min_service_months'] > 0) {
        $serviceStart = new DateTime($lt['dateemployed']);
        $serviceEnd = new DateTime(date('Y-m-d'));
        $serviceDiff = $serviceStart->diff($serviceEnd);
        $months_worked = ($serviceDiff->y * 12) + $serviceDiff->m;
        if($months_worked < $lt['min_service_months']) {
            $eligible = false;
            $reasons[] = "Requires minimum {$lt['min_service_months']} months of service. You have $months_worked months.";
        }
    }
    
    echo json_encode([
        'success' => true,
        'eligible' => $eligible,
        'reasons' => $reasons,
        'requires_medical_cert' => (bool)$lt['requires_medical_certificate'],
        'requires_handover' => (bool)$lt['requires_handover']
    ]);
}

function getProRata($db, $pfno, $leavetype_id, $year) {
    $sql = "SELECT e.dateemployed, lt.pro_rata_applicable, lt.default_quantity
            FROM prlemployeemaster e
            CROSS JOIN prlleavetypes lt
            WHERE e.pf_no = '$pfno' AND lt.leavetype_id = $leavetype_id";
    $result = DB_query($sql, $db);
    $data = DB_fetch_array($result);
    
    if(!$data['pro_rata_applicable']) {
        echo json_encode([
            'success' => true,
            'pro_rata' => false,
            'entitled_days' => $data['default_quantity']
        ]);
        return;
    }
    
    $year_start = strtotime($year . '-01-01');
    $year_end = strtotime($year . '-12-31');
    $emp_start = !empty($data['dateemployed']) ? strtotime($data['dateemployed']) : false;
    if(!$emp_start || $emp_start > $year_end) {
        $months_worked = 0;
    } elseif($emp_start <= $year_start) {
        $months_worked = 12;
    } else {
        $months_worked = 12 - (int)date('n', $emp_start) + ((int)date('j', $emp_start) == 1 ? 1 : 0);
    }
    $months_worked = max(0, min(12, $months_worked));
    
    $pro_rata_days = round(((float)$data['default_quantity'] / 12) * $months_worked, 2);
    
    echo json_encode([
        'success' => true,
        'pro_rata' => true,
        'months_worked' => $months_worked,
        'entitled_days' => $pro_rata_days,
        'full_days' => $data['default_quantity']
    ]);
}

function calculateWorkingDays($db, $from_date, $to_date) {
    $start = DateTime::createFromFormat('Y-m-d', $from_date);
    $end = DateTime::createFromFormat('Y-m-d', $to_date);
    if(!$start || !$end || $start->format('Y-m-d') !== $from_date || $end->format('Y-m-d') !== $to_date || $start > $end) {
        echo json_encode(array('success' => false, 'message' => 'Invalid date range'));
        return;
    }
    $working = 0;
    $weekends = 0;
    $holidays = 0;
    while($start <= $end) {
        $date = $start->format('Y-m-d');
        $dow = (int)$start->format('w');
        $day_result = DB_query("SELECT is_working_day FROM prlweekends WHERE day_number = $dow AND active = 1 LIMIT 1", $db);
        $day = DB_fetch_array($day_result);
        $is_weekend = $day ? ((int)$day['is_working_day'] === 0) : ($dow == 0 || $dow == 6);
        $holiday_result = DB_query("SELECT holiday_id FROM prlkenyaholidays WHERE holiday_date = '$date' AND active = 1 LIMIT 1", $db);
        $is_holiday = DB_num_rows($holiday_result) > 0;
        if($is_holiday) $holidays++;
        elseif($is_weekend) $weekends++;
        else $working++;
        $start->modify('+1 day');
    }
    echo json_encode(array('success' => true, 'working_days' => $working, 'weekends_count' => $weekends, 'holidays_count' => $holidays));
}

function getUpcomingHolidays($db) {
    $sql = "SELECT holiday_name, holiday_date 
            FROM prlkenyaholidays 
            WHERE holiday_date >= CURDATE() 
            ORDER BY holiday_date 
            LIMIT 10";
    $result = DB_query($sql, $db);
    
    $holidays = [];
    while($row = DB_fetch_array($result)) {
        $holidays[] = [
            'name' => $row['holiday_name'],
            'date' => $row['holiday_date'],
            'display' => date('d M Y', strtotime($row['holiday_date']))
        ];
    }
    
    echo json_encode(['success' => true, 'data' => $holidays]);
}

function getEmployees($db, $department = '') {
    $dept_filter = !empty($department) ? "AND department = " . (int)$department : "";
    
    $sql = "SELECT pf_no, CONCAT(fname, ' ', mname, ' ', lname) as name, department
            FROM prlemployeemaster 
            WHERE (dateterminated IS NULL OR dateterminated > CURDATE())
            AND COALESCE(Inactive, 0) = 0
            $dept_filter
            ORDER BY name";
    $result = DB_query($sql, $db);
    
    $employees = [];
    while($row = DB_fetch_array($result)) {
        $employees[] = [
            'pfno' => $row['pf_no'],
            'name' => $row['name'],
            'department' => $row['department']
        ];
    }
    
    echo json_encode(['success' => true, 'data' => $employees]);
}

function getApprovalChain($db, $pfno) {
    $sql = "SELECT department FROM prlemployeemaster WHERE pf_no = '$pfno'";
    $result = DB_query($sql, $db);
    $emp = DB_fetch_array($result);
    
    if(!$emp) {
        echo json_encode(['success' => false, 'message' => 'Employee not found']);
        return;
    }
    
    $chain = [];
    
    $hod_sql = "SELECT e.pf_no, e.fname, e.mname, e.lname, p.name as position
                FROM prldepartments d
                INNER JOIN prlemployeemaster e ON d.hod = e.pf_no
                LEFT JOIN prlpositions p ON e.position = p.code
                WHERE d.code = " . (int)$emp['department'];
    $hod_result = DB_query($hod_sql, $db);
    if($hod = DB_fetch_array($hod_result)) {
        $chain[] = [
            'level' => 1,
            'type' => 'HOD',
            'name' => $hod['fname'] . ' ' . $hod['lname'],
            'position' => $hod['position']
        ];
    }
    
    $hr_sql = "SELECT e.pf_no, e.fname, e.mname, e.lname, p.name as position
               FROM prlemployeemaster e
               INNER JOIN prlpositions p ON e.position = p.code
               WHERE p.name LIKE '%HR%' OR p.name LIKE '%Human Resource%'
               LIMIT 1";
    $hr_result = DB_query($hr_sql, $db);
    if($hr = DB_fetch_array($hr_result)) {
        $chain[] = [
            'level' => 2,
            'type' => 'HR',
            'name' => $hr['fname'] . ' ' . $hr['lname'],
            'position' => $hr['position']
        ];
    }
    
    echo json_encode(['success' => true, 'data' => $chain]);
}
?>
