<?php
   
$ConfirmationURL = $_SERVER["SERVER_NAME"].':'.$_SERVER["SERVER_PORT"] ;
$pathtourlapprove = htmlspecialchars($ConfirmationURL.'/smartpayroll/prlapproveleave.php',ENT_QUOTES,'UTF-8');

function mydatediff($dateto,$datefrom){
/*
    Note: Be aware of dates in the m/d/y or d-m-y formats;
     * if the separator is a slash (/), then the American m/d/y is assumed.
     * If the separator is a dash (-) or a dot (.), then the European d-m-y format is assumed.
     * To avoid potential errors, you should YYYY-MM-DD dates or date_create_from_format() when possible.
*/
        $x = strtotime($dateto);
        $y = strtotime($datefrom);
        $str = ($x - $y) ;
        return  floor($str/3600/24/365.25);
}

function mydaysdiff($dateto,$datefrom){
/*
    Note: Be aware of dates in the m/d/y or d-m-y formats;
     * if the separator is a slash (/), then the American m/d/y is assumed.
     * If the separator is a dash (-) or a dot (.), then the European d-m-y format is assumed.
     * To avoid potential errors, you should YYYY-MM-DD dates or date_create_from_format() when possible.
*/
        $x = strtotime($dateto);
        $y = strtotime($datefrom);
        $str = ($x - $y) ;
        return  floor($str/3600/24);
}

function chkemployee(){
    global $db;
    $status=false;

    $sql="select * from prlemployeemaster where pf_no='".$_POST['pfno']."'";
    $results = DB_query($sql,$db);
    if(DB_num_rows($results)>= 1){
       $status=true;
    }

    return $status;
}


/**
 * Employee date inputs use native HTML date controls (ISO YYYY-MM-DD).
 * Accept ISO directly; retain configured-format compatibility for older callers.
 */
function PayrollEmployeeDateToSQL($value, $optional = false) {
    $value = trim((string)$value);
    if ($value === '') {
        return $optional ? null : false;
    }
    if (preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/', $value, $matches)) {
        if (checkdate((int)$matches[2], (int)$matches[3], (int)$matches[1])) {
            return $value;
        }
        return false;
    }
    if (!Is_date($value)) {
        return false;
    }
    $converted = FormatDateForSQL($value);
    if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', $converted)) {
        return false;
    }
    return $converted;
}

function savemployee(){
    global $db;
    
    $dateOfBirthInput = trim(isset($_POST['dob']) ? $_POST['dob'] : '');
    $dateEmployedInput = trim(isset($_POST['doe']) ? $_POST['doe'] : '');
    $dateTerminatedInput = trim(isset($_POST['dot']) ? $_POST['dot'] : '');

    $dateOfBirth = PayrollEmployeeDateToSQL($dateOfBirthInput);
    $dateEmployed = PayrollEmployeeDateToSQL($dateEmployedInput);
    $dateTerminated = PayrollEmployeeDateToSQL($dateTerminatedInput, true);

    if ($dateOfBirth === false || $dateEmployed === false || $dateTerminated === false) {
        prnMsg(_('Enter valid dates. Employee date fields use YYYY-MM-DD.'), 'error');
        return false;
    }

    $birthDate = DateTime::createFromFormat('Y-m-d', $dateOfBirth);
    $today = new DateTime(date('Y-m-d'));
    if (!$birthDate || $birthDate > $today || $birthDate->diff($today)->y < 18) {
        prnMsg(_('Check the Date of Birth. The employee must be at least 18 years old.'), 'warn');
        return false;
    }
    if ($dateTerminated !== null && $dateTerminated < $dateEmployed) {
        prnMsg(_('Contract End Date must be on or after Date Employed.'), 'error');
        return false;
    }

    $password = rand(9999,99999999);
    $Encrpt = New Encryptme();
    $emailpassword = $Encrpt::encrypt($password);

    if(chkemployee()){
        $Msg='This Personal file number or payroll number is currently in use';
        prnMsg($Msg,'warn');
    } else {
        $sql = sprintf("INSERT INTO prlemployeemaster
           ([pf_no],[status] ,[fname] ,[mname],[lname],[idno],[pin_no],[nssf_no] ,[nhif_no],[telno] 
           ,[email],[noofhrsperday],[dateob],[dateemployed],[dateterminated],[freqcode],[branch],[bankacno],
           [bankcode],[bankcode2] ,[position]
           ,[property1],[property2],[property3],[property4],[property5],[property6],[property7]
           ,[property8],[property9],[property10],[department],[userid] ,[userpassword])
     VALUES
           ('%s','%s','%s','%s','%s','%s','%s','%s','%s','%s','%s','%s',
            '%s','%s',NULLIF('%s',''),'%s','%s','%s','%s','%s','%s',
            '%s','%s','%s','%s','%s','%s','%s','%s','%s','%s','%s','%s',N'%s') ;",
           $_POST['pfno'],
           $_POST['status']
           ,$_POST['fname']
           ,$_POST['mname']
           ,$_POST['lname']
           ,$_POST['idno']
           ,$_POST['pinno']
           ,$_POST['nssfno']
           ,$_POST['nhifno']
           ,$_POST['telno']
           ,$_POST['email']
           ,$_POST['noofhrsperday']
           ,$dateOfBirth
           ,$dateEmployed
           ,$dateTerminated
           ,$_POST['freqcode']
           ,$_POST['branch']
           ,$_POST['bankaccount']
           ,$_POST['bank']
            ,$_POST['bankbranch']
            ,$_POST['position']
            ,$_POST['property1']
            ,$_POST['property2']
            ,$_POST['property3']
            ,$_POST['property4']
            ,$_POST['property5']
            ,$_POST['property6']
            ,$_POST['property7']
            ,$_POST['property8']
            ,$_POST['property9']
            ,$_POST['property10'],
            $_POST['department'],
            $_POST['email'],
            $password);

      
    $saveResult = DB_query($sql, $db, '', '', false, false);
    if (!$saveResult || DB_error_no($db) != 0) {
        error_log('Employee record insert failed for PF number ' . $_POST['pfno'] . ': ' . DB_error_msg($db));
        prnMsg(_('Employee record could not be saved. Check the database error log.'), 'error');
        return false;
    }

    $employeeName = trim($_POST['fname'] . ' ' . $_POST['mname'] . ' ' . $_POST['lname']);
    createEmployeeLeavePortalInvitation($_POST['pfno'], $_POST['email'], $employeeName);
    return true;
    }
    return false;
}

function createEmployeeLeavePortalInvitation($pfno, $email, $employeeName) {
    global $db;
    $email = trim($email);
    if(!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        prnMsg(_('Employee record was saved, but no valid email address was supplied. The employee portal invitation was not sent.'), 'warn');
        return false;
    }
    $token = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token);
    $safePfno = DB_escape_string($pfno);
    $safeEmail = DB_escape_string(strtolower($email));
    $safeTokenHash = DB_escape_string($tokenHash);
    $sql = "INSERT INTO employee_leave_portal_users
                (pf_no, email, activation_token_hash, activation_expires, is_active)
            VALUES
                ('$safePfno', '$safeEmail', '$safeTokenHash', DATE_ADD(NOW(), INTERVAL 48 HOUR), 1)
            ON DUPLICATE KEY UPDATE
                email = VALUES(email),
                activation_token_hash = VALUES(activation_token_hash),
                activation_expires = VALUES(activation_expires),
                is_active = 1";
    $result = DB_query($sql, $db, '', '', false, false);
    if(!$result || DB_error_no($db) != 0) {
        prnMsg(_('Employee record was saved, but the employee portal account could not be created. Run the employee portal database migration and retry the invitation.'), 'warn');
        return false;
    }
    $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : (isset($_SERVER['SERVER_NAME']) ? $_SERVER['SERVER_NAME'] : '');
    if(!preg_match('/^[A-Za-z0-9.\\-]+(?::[0-9]{1,5})?$/', $host)) {
        prnMsg(_('Employee portal account was created, but the activation email could not be sent because the portal host URL is invalid.'), 'warn');
        return false;
    }
    $https = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off');
    $scheme = $https ? 'https://' : 'http://';
    $scriptDirectory = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
    $company = isset($_SESSION['DatabaseName']) ? $_SESSION['DatabaseName'] : '';
    $activationUrl = $scheme . $host . $scriptDirectory . '/employeeportal.php?company=' . rawurlencode($company) .
                     '&action=activate&token=' . rawurlencode($token);
    try {
        require_once 'Autoloadmailsettings.php';
        $mailer = new Autoloadmailsettings();
        $mailer->load();
        $mailer->clearReplyTos();
        $mailer->addReplyTo($mailer->Username, 'HR / Payroll');
        $mailer->addAddress($email, $employeeName);
        $mailer->Subject = _('Activate your Employee Leave Portal account');
        $safeName = htmlspecialchars($employeeName, ENT_QUOTES, 'UTF-8');
        $safeUrl = htmlspecialchars($activationUrl, ENT_QUOTES, 'UTF-8');
        $mailer->isHTML(true);
        $mailer->Body = '<p>Hello ' . $safeName . ',</p>' .
                        '<p>Your employee leave portal account has been created. Use the secure link below to set your own password and access your leave information.</p>' .
                        '<p><a href="' . $safeUrl . '">Activate Employee Leave Portal</a></p>' .
                        '<p>This link expires in 48 hours and can only be used to activate your account once. If you did not expect this email, contact HR.</p>';
        $mailer->AltBody = "Hello " . $employeeName . ",\n\nYour employee leave portal account has been created. Set your password using this link: " .
                           $activationUrl . "\n\nThe link expires in 48 hours and can only be used once.";
        if(!$mailer->send()) {
            error_log('Employee leave portal invitation email failed for PF number ' . $pfno . ': ' . $mailer->ErrorInfo);
            prnMsg(_('Employee record and portal account were created, but the activation email could not be sent. Check SMTP settings and resend the invitation.'), 'warn');
            return false;
        }
    } catch(Exception $e) {
        error_log('Employee leave portal invitation error for PF number ' . $pfno . ': ' . $e->getMessage());
        prnMsg(_('Employee record and portal account were created, but the activation email could not be sent. Check SMTP settings.'), 'warn');
        return false;
    }
    prnMsg(_('Employee record saved. An employee portal activation link has been emailed to ') . htmlspecialchars($email, ENT_QUOTES, 'UTF-8'), 'success');
    return true;
}

function editemployee(){
    global $db;

    if (!chkemployee()) {
        prnMsg(_('This Personal file number or payroll number is not found.'), 'warn');
        return false;
    }

    $dateOfBirthInput = trim(isset($_POST['dob']) ? $_POST['dob'] : '');
    $dateEmployedInput = trim(isset($_POST['doe']) ? $_POST['doe'] : '');
    $dateTerminatedInput = trim(isset($_POST['dot']) ? $_POST['dot'] : '');

    $dateOfBirth = PayrollEmployeeDateToSQL($dateOfBirthInput);
    $dateEmployed = PayrollEmployeeDateToSQL($dateEmployedInput);
    $dateTerminated = PayrollEmployeeDateToSQL($dateTerminatedInput, true);

    if ($dateOfBirth === false || $dateEmployed === false || $dateTerminated === false) {
        prnMsg(_('Enter valid dates. Employee date fields use YYYY-MM-DD.'), 'error');
        return false;
    }

    $birthDate = DateTime::createFromFormat('Y-m-d', $dateOfBirth);
    $today = new DateTime(date('Y-m-d'));
    if (!$birthDate || $birthDate > $today || $birthDate->diff($today)->y < 18) {
        prnMsg(_('Check the Date of Birth. The employee must be at least 18 years old.'), 'warn');
        return false;
    }
    if ($dateTerminated !== null && $dateTerminated < $dateEmployed) {
        prnMsg(_('Contract End Date must be on or after Date Employed.'), 'error');
        return false;
    }

    $dateOfBirth = DB_escape_string($dateOfBirth);
    $dateEmployed = DB_escape_string($dateEmployed);
    $dateTerminatedSql = ($dateTerminated === null) ? '' : DB_escape_string($dateTerminated);
    $pfno = DB_escape_string(trim($_POST['pfno']));

    $sql = sprintf("UPDATE prlemployeemaster SET
           `status`='%s', `fname`='%s', `mname`='%s', `lname`='%s',
           `idno`='%s', `pin_no`='%s', `nssf_no`='%s', `nhif_no`='%s',
           `telno`='%s', `email`='%s', `noofhrsperday`='%s', `dateob`='%s',
           `dateemployed`='%s', `dateterminated`=NULLIF('%s',''), `freqcode`='%s',
           `branch`='%s', `bankacno`='%s', `bankcode`='%s', `bankcode2`='%s',
           `position`='%s', `property1`='%s', `property2`='%s', `property3`='%s',
           `property4`='%s', `property5`='%s', `property6`='%s', `property7`='%s',
           `property8`='%s', `property9`='%s', `property10`='%s', `department`='%s'
           WHERE pf_no='%s'",
            $_POST['status'],
            $_POST['fname'],
            $_POST['mname'],
            $_POST['lname'],
            $_POST['idno'],
            $_POST['pinno'],
            $_POST['nssfno'],
            $_POST['nhifno'],
            $_POST['telno'],
            $_POST['email'],
            $_POST['noofhrsperday'],
            $dateOfBirth,
            $dateEmployed,
            $dateTerminatedSql,
            $_POST['freqcode'],
            $_POST['branch'],
            $_POST['bankaccount'],
            $_POST['bank'],
            $_POST['bankbranch'],
            $_POST['position'],
            $_POST['property1'],
            $_POST['property2'],
            $_POST['property3'],
            $_POST['property4'],
            $_POST['property5'],
            $_POST['property6'],
            $_POST['property7'],
            $_POST['property8'],
            $_POST['property9'],
            $_POST['property10'],
            $_POST['department'],
            $pfno
    );

    $result = DB_query($sql, $db, '', '', false, false);
    if (!$result || DB_error_no($db) != 0) {
        error_log('Employee record update failed for PF number ' . $pfno . ': ' . DB_error_msg($db));
        prnMsg(_('Employee record could not be saved. Check the database error log.'), 'error');
        return false;
    }

    prnMsg(_('Employee record and all supplied dates were saved successfully.'), 'success');
    return true;
}

function showemployee(){
    global $db;

    $sql="select M.* from prlemployeemaster  M where pf_no='".$_POST['pfno']."'";

    $results = DB_query($sql,$db);
    while($row = DB_fetch_array($results)){
        $_POST['idno'] = $row['idno'] ;
        $_POST['pfno'] = $row['pf_no'] ;
        $_POST['status'] = $row['status'] ;
        $_POST['fname'] = $row['fname'] ;
        $_POST['mname'] = $row['mname'] ;
        $_POST['lname'] = $row['lname'] ;
        $_POST['pinno'] = $row['pin_no'] ;
        $_POST['nssfno'] = $row['nssf_no'] ;
        $_POST['nhifno'] = $row['nhif_no'] ;
        $_POST['telno'] = $row['telno'] ;
        $_POST['email'] = trim($row['email']) ;
        $_POST['noofhrsperday'] = $row['noofhrsperday'] ;
        $_POST['freqcode'] = $row['freqcode'] ;
        $_POST['branch'] = $row['branch'] ;
        $_POST['bankaccount'] = $row['bankacno'];
        $_POST['bank'] = $row['bankcode'];
        $_POST['bankbranch'] = $row['bankcode2']; 
       
        if(isset($row['dateob']) && $row['dateob'] != '0000-00-00 00:00:00' && !empty($row['dateob'])){
           $_POST['dob']  = substr($row['dateob'], 0, 10) ;
        }else{
            $_POST['dob'] = '';
        }
        
        if(isset($row['dateemployed']) && $row['dateemployed'] != '0000-00-00 00:00:00' && !empty($row['dateemployed'])){
           $_POST['doe']  = substr($row['dateemployed'], 0, 10) ;
        }else{
            $_POST['doe'] = '';
        }
        
        
        $diff  = mydatediff($row['dateterminated'],$row['dateemployed']);
        if($diff > 0 && isset($row['dateterminated']) && $row['dateterminated'] != '0000-00-00 00:00:00' && !empty($row['dateterminated'])){
             $_POST['dot'] = substr($row['dateterminated'], 0, 10) ;
        } else {
            $_POST['dot'] = '';
        }
           $_POST['position']    = $row['position'];
           // The employee master columns and form controls use property1..property10.
           // Some installations have fewer configured custom-property columns.
           for ($propertyNumber = 1; $propertyNumber <= 10; $propertyNumber++) {
               $propertyKey = 'property' . $propertyNumber;
               $_POST[$propertyKey] = isset($row[$propertyKey]) ? $row[$propertyKey] : '';
           }
           $_POST['department']   = $row['department'];
    }
}

function cleardata(){
    unset($_POST['pfno']);
    unset($_POST['status']);
    unset($_POST['fname']);
    unset($_POST['mname']);
    unset($_POST['lname']);
    unset($_POST['idno']);
    unset($_POST['pinno']);
    unset($_POST['nssfno']);
    unset($_POST['nhifno']);
    unset($_POST['telno']);
    unset($_POST['email']);
    unset($_POST['dob']);
    unset($_POST['doe']);
    unset($_POST['dot']);
    unset($_POST['freqcode']);
    unset($_POST['branch']);
    unset($_POST['bankaccount']);
    unset($_POST['bank']);
    unset($_POST['bankbranch']);
    unset($_POST['position']);
    $_POST['noofhrsperday'] = 8;
}

function GetleaveDaysBalance($pfno){
    Global $db;
    
    $SQL="Select COALESCE(sum([days]),0) from [prlstaffleavemaster] where  pfno='".$pfno."'";
    $ResultIndex=DB_query($SQL,$db);
    $rows=DB_fetch_row($ResultIndex);
    $Days[0]= $rows[0];
        
    $SQL="SELECT COALESCE(sum([days]),0)  from [prlstaffleaveplanner] where pfno='".$pfno."' and [status]=1 ";
    $ResultIndex=DB_query($SQL,$db);
    $rows=DB_fetch_row($ResultIndex);
    $Days[1]= $rows[0];
    
    $SQL="SELECT  COALESCE(sum([days]),0)  from [prlstaffleaveplanner] where pfno='".$pfno."' and ([status]=2 or [status]=3) ";
    $ResultIndex=DB_query($SQL,$db);
    $rows = DB_fetch_row($ResultIndex);
    $Days[2] = $rows[0];
    
    
    $status = sprintf('<div><ul><li>Annual Days Balance:%s</li>'
            . '<li>Days Applied For and Not yet approved:%s</li>'
            . '<li>Days Already Taken:%s</li>'
            . '<li>Days Eligible:%s</li></ul></div>',
            $Days[0]-$Days[2],$Days[1],$Days[2],($Days[0]-($Days[1]+$Days[2])));
    $status . '</table>';
    
    echo $status;
    
    return ($Days[0]-($Days[1]+$Days[2]));
}

function GetNewLeaveBalance($pfno, $leavetype_id = null, $year = null) {
    Global $db;
    
    if($year === null) $year = date('Y');
    
    $whereClause = "WHERE lb.pfno = '".$pfno."' AND lb.year = " . (int)$year;
    if($leavetype_id !== null) {
        $whereClause .= " AND lb.leavetype_id = " . (int)$leavetype_id;
    }
    
    $SQL = "SELECT lb.*, lt.leavetype_name, lt.color_code, lt.leavetype_code
            FROM prlleavebalances lb
            INNER JOIN prlleavetypes lt ON lb.leavetype_id = lt.leavetype_id
            $whereClause
            ORDER BY lt.sort_order";
    $ResultIndex = DB_query($SQL, $db);
    
    $balances = [];
    while($row = DB_fetch_array($ResultIndex)) {
        $balances[] = $row;
    }
    
    return $balances;
}

function GetLeaveTypeInfo($leavetype_code) {
    Global $db;
    
    $SQL = "SELECT * FROM prlleavetypes WHERE leavetype_code = '".$leavetype_code."'";
    $ResultIndex = DB_query($SQL, $db);
    return DB_fetch_array($ResultIndex);
}

function GetWorkingDaysNew($from_date, $to_date) {
    Global $db;
    
    $from_ts = strtotime($from_date);
    $to_ts = strtotime($to_date);
    $working_days = 0;
    
    $holidays_result = DB_query("SELECT holiday_date FROM prlkenyaholidays WHERE year = " . date('Y', $from_ts), $db);
    $holidays = [];
    while($row = DB_fetch_array($holidays_result)) {
        $holidays[] = $row['holiday_date'];
    }
    
    while($from_ts <= $to_ts) {
        $day_of_week = date('w', $from_ts);
        $current_date = date('Y-m-d', $from_ts);
        
        if($day_of_week != 0 && $day_of_week != 6 && !in_array($current_date, $holidays)) {
            $working_days++;
        }
        $from_ts = strtotime('+1 day', $from_ts);
    }
    return $working_days;
}

function GetExpectedReturnDateNew($from_date, $days) {
    Global $db;
    
    $from_ts = strtotime($from_date);
    $days_counted = 0;
    
    $holidays_result = DB_query("SELECT holiday_date FROM prlkenyaholidays WHERE year = " . date('Y', $from_ts), $db);
    $holidays = [];
    while($row = DB_fetch_array($holidays_result)) {
        $holidays[] = $row['holiday_date'];
    }
    
    while($days_counted < $days) {
        $from_ts = strtotime('+1 day', $from_ts);
        $day_of_week = date('w', $from_ts);
        $current_date = date('Y-m-d', $from_ts);
        
        if($day_of_week != 0 && $day_of_week != 6 && !in_array($current_date, $holidays)) {
            $days_counted++;
        }
    }
    
    return date('Y-m-d', $from_ts);
}

function CalculateProRataLeave($pfno, $leavetype_id, $year) {
    Global $db;

    $emp_result = DB_query("SELECT dateemployed FROM prlemployeemaster WHERE pf_no = '".$pfno."'", $db);
    $emp = DB_fetch_array($emp_result);

    $lt_result = DB_query("SELECT default_quantity, pro_rata_applicable FROM prlleavetypes WHERE leavetype_id = " . (int)$leavetype_id, $db);
    $lt = DB_fetch_array($lt_result);

    if(!$lt || !$lt['pro_rata_applicable']) {
        return $lt ? (float)$lt['default_quantity'] : 0;
    }

    $year_start = strtotime($year . '-01-01');
    $year_end = strtotime($year . '-12-31');
    $emp_start = !empty($emp['dateemployed']) ? strtotime($emp['dateemployed']) : false;
    if(!$emp_start || $emp_start > $year_end) {
        $months_worked = 0;
    } elseif($emp_start <= $year_start) {
        $months_worked = 12;
    } else {
        $months_worked = 12 - (int)date('n', $emp_start) + ((int)date('j', $emp_start) == 1 ? 1 : 0);
    }

    $months_worked = max(0, min(12, $months_worked));
    return round(((float)$lt['default_quantity'] / 12) * $months_worked, 2);
}

function CheckLeaveEligibility($pfno, $leavetype_id, $application_date = null) {
    global $db;

    $safePfno = DB_escape_string(trim((string)$pfno));
    $leavetype_id = (int)$leavetype_id;
    $checkDate = ($application_date !== null && $application_date !== '')
        ? trim((string)$application_date) : date('Y-m-d');

    $dateObject = DateTime::createFromFormat('Y-m-d', $checkDate);
    if(!$dateObject || $dateObject->format('Y-m-d') !== $checkDate) {
        return array('eligible' => false, 'reason' => 'A valid leave start date is required to check eligibility');
    }

    $sql = "SELECT lt.*, e.dateemployed, e.dateterminated, e.Inactive, e.status AS gender
            FROM prlleavetypes lt
            INNER JOIN prlemployeemaster e ON e.pf_no = '$safePfno'
            WHERE lt.leavetype_id = $leavetype_id
              AND lt.active = 1
            LIMIT 1";
    $result = DB_query($sql, $db, '', '', false, false);
    $leaveType = $result ? DB_fetch_array($result) : false;

    if(!$leaveType) {
        return array('eligible' => false, 'reason' => 'The employee or active leave type could not be found');
    }

    if($leaveType['Inactive'] !== null && (int)$leaveType['Inactive'] !== 0) {
        return array('eligible' => false, 'reason' => 'The employee record is inactive');
    }
    if(!empty($leaveType['dateemployed']) && $leaveType['dateemployed'] !== '0000-00-00' &&
       $checkDate < substr($leaveType['dateemployed'], 0, 10)) {
        return array('eligible' => false, 'reason' => 'The leave start date is before the employee start date');
    }
    if(!empty($leaveType['dateterminated']) && $leaveType['dateterminated'] !== '0000-00-00' &&
       $checkDate > substr($leaveType['dateterminated'], 0, 10)) {
        return array('eligible' => false, 'reason' => 'The leave start date is after the employee termination date');
    }

    if($leaveType['gender_applicable'] !== 'ALL') {
        $gender = strtoupper(substr(trim((string)$leaveType['gender']), 0, 1));
        if($leaveType['gender_applicable'] === 'FEMALE' && $gender !== 'F') {
            return array('eligible' => false, 'reason' => 'This leave type is only available to female employees');
        }
        if($leaveType['gender_applicable'] === 'MALE' && $gender !== 'M') {
            return array('eligible' => false, 'reason' => 'This leave type is only available to male employees');
        }
        if(!in_array($gender, array('F', 'M'), true)) {
            return array('eligible' => false, 'reason' => 'The employee gender is not configured; HR must correct the employee record before this leave can be submitted');
        }
    }

    if((int)$leaveType['min_service_months'] > 0) {
        if(empty($leaveType['dateemployed']) || $leaveType['dateemployed'] === '0000-00-00') {
            return array('eligible' => false, 'reason' => 'The employee start date is missing; HR must correct the employee record');
        }
        $hireDate = DateTime::createFromFormat('Y-m-d', substr($leaveType['dateemployed'], 0, 10));
        if(!$hireDate || $dateObject < $hireDate) {
            return array('eligible' => false, 'reason' => 'The leave start date is before the employee start date');
        }
        $service = $hireDate->diff($dateObject);
        $monthsWorked = ($service->y * 12) + $service->m;
        if($monthsWorked < (int)$leaveType['min_service_months']) {
            return array(
                'eligible' => false,
                'reason' => 'This leave type requires at least ' . (int)$leaveType['min_service_months'] . ' completed months of service'
            );
        }
    }

    return array('eligible' => true, 'reason' => 'Eligible');
}

function GetLeaveStatistics($year = null) {
    Global $db;
    
    if($year === null) $year = date('Y');
    
    $SQL = "SELECT 
        lt.leavetype_name,
        COUNT(DISTINCT lb.pfno) as employees,
        SUM(lb.entitled_days) as total_entitled,
        SUM(lb.carried_over_days) as total_carried,
        SUM(lb.used_days) as total_used,
        SUM(lb.pending_days) as total_pending,
        SUM(lb.available_days) as total_available
        FROM prlleavebalances lb
        INNER JOIN prlleavetypes lt ON lb.leavetype_id = lt.leavetype_id
        WHERE lb.year = " . (int)$year . " AND lt.active = 1
        GROUP BY lb.leavetype_id, lt.leavetype_name
        ORDER BY lt.sort_order";
    $ResultIndex = DB_query($SQL, $db);
    
    $stats = [];
    while($row = DB_fetch_array($ResultIndex)) {
        $stats[] = $row;
    }
    
    return $stats;
}

?>
