<?php
$PageSecurity = 15;
include('includes/session.inc');
$Title = _('Leave Approval Workflow Configuration');
include('includes/header.inc');
include('ExtFunc/Payrollfunctions.php');
require_once 'ExtFunc/LeaveApprovalWorkflow.php';

echo '<link rel="stylesheet" href="' . $RootPath . '/css/smartpayroll.css">';
echo '<style>
.leave-workflow{max-width:1500px;margin:0 auto;padding:8px 16px 30px}.leave-workflow .hero{padding:20px 24px;background:#17365d;color:#fff;border-radius:10px;margin-bottom:18px}.leave-workflow .hero h1{color:#fff;margin:0;font-size:24px}.leave-workflow .panel{background:#fff;border:1px solid #dce3eb;border-radius:9px;margin-bottom:18px;overflow:hidden}.leave-workflow .panel h3{font-size:16px;margin:0;padding:14px 18px;background:#f4f7fa;border-bottom:1px solid #e1e7ee}.leave-workflow .body{padding:18px}.leave-workflow label{font-weight:600;font-size:12px;color:#405269;display:block;margin-bottom:5px}.leave-workflow input,.leave-workflow select{width:100%;min-height:38px;border:1px solid #cbd5e1;border-radius:6px;padding:7px 9px}.leave-workflow .grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:13px}.leave-workflow table{width:100%;border-collapse:collapse}.leave-workflow th,.leave-workflow td{padding:10px;border-bottom:1px solid #e8edf2;text-align:left}.leave-workflow th{background:#f4f7fa;font-size:11px;text-transform:uppercase}.leave-workflow .muted{color:#64748b;font-size:12px}.leave-workflow .action{display:inline-block;padding:7px 10px;border:1px solid #cbd5e1;border-radius:5px;background:#fff;color:#24445f;text-decoration:none}.leave-workflow .save{padding:10px 18px;border:0;border-radius:6px;background:#176b87;color:#fff;font-weight:700}.leave-workflow .status-ok{color:#147447;font-weight:700}.leave-workflow .status-bad{color:#a12b2b;font-weight:700}@media(max-width:900px){.leave-workflow .grid{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:560px){.leave-workflow .grid{grid-template-columns:1fr}}
</style>';

function leaveWorkflowActiveEmployee($pfno) {
    global $db;
    $safe = DB_escape_string($pfno);
    $r = DB_query("SELECT pf_no, CONCAT_WS(' ',fname,mname,lname) AS employee_name
                   FROM prlemployeemaster
                   WHERE pf_no='$safe' AND COALESCE(Inactive,0)=0
                     AND (dateterminated IS NULL OR dateterminated='0000-00-00' OR dateterminated>=CURDATE())
                   LIMIT 1", $db);
    return $r ? DB_fetch_array($r) : false;
}
function leaveWorkflowAudit($action, $id, $oldValue, $newValue) {
    global $db;
    $user = DB_escape_string(isset($_SESSION['UserID']) ? $_SESSION['UserID'] : 'SYSTEM');
    $ip = DB_escape_string(isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '');
    $agent = DB_escape_string(isset($_SERVER['HTTP_USER_AGENT']) ? substr($_SERVER['HTTP_USER_AGENT'],0,255) : '');
    $old = DB_escape_string($oldValue);
    $new = DB_escape_string($newValue);
    DB_query("INSERT INTO prlleaveaudit
        (audit_table,audit_action,record_id,field_name,old_value,new_value,user_id,ip_address,user_agent)
        VALUES ('prlleaveworkflows','$action','" . (int)$id . "','configuration','$old','$new','$user','$ip','$agent')",
        $db, '', '', false, false);
}

$editId = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$edit = false;
if ($editId > 0) {
    $editResult = DB_query("SELECT * FROM prlleaveworkflows WHERE workflow_id=$editId LIMIT 1", $db);
    $edit = $editResult ? DB_fetch_array($editResult) : false;
}
if (isset($_POST['save_workflow'])) {
    if (!isset($_POST['FormID']) || !isset($_SESSION['FormID']) || $_POST['FormID'] !== $_SESSION['FormID']) {
        prnMsg(_('Your session expired. Refresh the page and try again.'), 'error');
    } else {
        $id = isset($_POST['workflow_id']) ? (int)$_POST['workflow_id'] : 0;
        $typeId = isset($_POST['leavetype_id']) ? (int)$_POST['leavetype_id'] : 0;
        $level = isset($_POST['approval_level']) ? (int)$_POST['approval_level'] : 0;
        $approverType = isset($_POST['approver_type']) ? strtoupper(trim($_POST['approver_type'])) : '';
        $approverPfno = isset($_POST['approver_pfno']) ? trim($_POST['approver_pfno']) : '';
        $departmentId = isset($_POST['department_id']) && $_POST['department_id'] !== '' ? (int)$_POST['department_id'] : null;
        $minDays = isset($_POST['min_days_threshold']) && $_POST['min_days_threshold'] !== '' ? (float)$_POST['min_days_threshold'] : null;
        $maxDays = isset($_POST['max_days_threshold']) && $_POST['max_days_threshold'] !== '' ? (float)$_POST['max_days_threshold'] : null;
        $validTypes = array('HOD','HR','MANAGER','SPECIFIC_USER');
        $errors = array();
        if ($typeId < 1 || $level < 1 || !in_array($approverType,$validTypes,true)) $errors[] = _('Select a leave type, a positive level and a valid approver type.');
        if ($minDays !== null && $minDays < 0) $errors[] = _('Minimum days cannot be negative.');
        if ($maxDays !== null && $maxDays < 0) $errors[] = _('Maximum days cannot be negative.');
        if ($minDays !== null && $maxDays !== null && $minDays > $maxDays) $errors[] = _('Minimum days cannot exceed maximum days.');
        if ($approverType === 'SPECIFIC_USER' && !leaveWorkflowActiveEmployee($approverPfno)) $errors[] = _('Select an active employee for the specific approver.');
        $typeCheck = DB_query("SELECT leavetype_id FROM prlleavetypes WHERE leavetype_id=$typeId AND active=1", $db);
        if (!$typeCheck || DB_num_rows($typeCheck) !== 1) $errors[] = _('The selected leave type is inactive or invalid.');
        if (count($errors) === 0) {
            $safeApprover = $approverPfno !== '' ? "'" . DB_escape_string($approverPfno) . "'" : 'NULL';
            $deptSql = $departmentId !== null ? (string)$departmentId : 'NULL';
            $minSql = $minDays !== null ? (string)$minDays : 'NULL';
            $maxSql = $maxDays !== null ? (string)$maxDays : 'NULL';
            $all = isset($_POST['requires_all_levels']) ? 1 : 0;
            $escalate = isset($_POST['allow_escalation']) ? 1 : 0;
            $escalationDays = isset($_POST['escalation_days']) ? max(1,(int)$_POST['escalation_days']) : 3;
            if ($id > 0) {
                $oldResult = DB_query("SELECT * FROM prlleaveworkflows WHERE workflow_id=$id LIMIT 1", $db);
                $old = $oldResult ? DB_fetch_array($oldResult) : false;
                $sql = "UPDATE prlleaveworkflows SET leavetype_id=$typeId, approval_level=$level,
                        approver_type='$approverType', approver_pfno=$safeApprover, department_id=$deptSql,
                        min_days_threshold=$minSql, max_days_threshold=$maxSql,
                        requires_all_levels=$all, allow_escalation=$escalate,
                        escalation_days=$escalationDays, active=" . (isset($_POST['active']) ? 1 : 0) . "
                        WHERE workflow_id=$id";
                $saved = $old && DB_query($sql,$db,'','',false,false);
                if ($saved) leaveWorkflowAudit('UPDATE',$id,json_encode($old),json_encode($_POST));
            } else {
                $sql = "INSERT INTO prlleaveworkflows
                        (leavetype_id,approval_level,approver_type,approver_pfno,department_id,
                         min_days_threshold,max_days_threshold,requires_all_levels,allow_escalation,escalation_days,active)
                        VALUES ($typeId,$level,'$approverType',$safeApprover,$deptSql,$minSql,$maxSql,$all,$escalate,$escalationDays,1)";
                $saved = DB_query($sql,$db,'','',false,false);
                if ($saved) leaveWorkflowAudit('INSERT',mysqli_insert_id($db),'',json_encode($_POST));
            }
            if ($saved) {
                prnMsg(_('Approval workflow level saved. Existing submitted applications are not changed.'),'success');
                $edit = false;
            } else {
                prnMsg(_('The workflow level could not be saved.'),'error');
            }
        } else {
            foreach ($errors as $error) prnMsg($error,'error');
        }
    }
}
if (isset($_POST['delete_workflow'])) {
    if (isset($_POST['FormID'],$_SESSION['FormID']) && $_POST['FormID'] === $_SESSION['FormID']) {
        $id = (int)$_POST['workflow_id'];
        $oldResult = DB_query("SELECT * FROM prlleaveworkflows WHERE workflow_id=$id LIMIT 1",$db);
        $old = $oldResult ? DB_fetch_array($oldResult) : false;
        if ($old && DB_query("DELETE FROM prlleaveworkflows WHERE workflow_id=$id",$db,'','',false,false)) {
            leaveWorkflowAudit('DELETE',$id,json_encode($old),'');
            prnMsg(_('Workflow level deleted. Existing submitted applications are not changed.'),'success');
        }
    }
}

echo '<div class="leave-workflow"><div class="hero"><h1><i class="fa fa-diagram-project"></i> ' . _('Leave Approval Workflow Configuration') . '</h1><p>' . _('Define the approval sequence for each leave type. Routes are checked against active employee and department records before an application can be submitted.') . '</p></div>';


$types = DB_query("SELECT leavetype_id,leavetype_name,leavetype_code FROM prlleavetypes ORDER BY sort_order,leavetype_name",$db);
$typeRows = array();
while ($types && ($row=DB_fetch_array($types))) $typeRows[]=$row;
$departments = DB_query("SELECT code,name FROM prldepartments ORDER BY name",$db);
$departmentRows = array();
while ($departments && ($row=DB_fetch_array($departments))) $departmentRows[]=$row;
$employees = DB_query("SELECT pf_no,CONCAT_WS(' ',fname,mname,lname) AS employee_name
                       FROM prlemployeemaster WHERE COALESCE(Inactive,0)=0
                         AND (dateterminated IS NULL OR dateterminated='0000-00-00' OR dateterminated>=CURDATE())
                       ORDER BY employee_name",$db);
$employeeRows = array();
while ($employees && ($row=DB_fetch_array($employees))) $employeeRows[]=$row;
$testRoute = false;
$testPfno = isset($_POST['test_pfno']) ? trim($_POST['test_pfno']) : '';
$testTypeId = isset($_POST['test_leavetype_id']) ? (int)$_POST['test_leavetype_id'] : 0;
$testDays = isset($_POST['test_days']) ? (float)$_POST['test_days'] : 1;
if (isset($_POST['test_route']) && isset($_POST['FormID'],$_SESSION['FormID']) && $_POST['FormID'] === $_SESSION['FormID']) {
    if ($testPfno !== '' && $testTypeId > 0 && $testDays > 0) {
        $testRoute = ResolveLeaveApprovalRoute($testPfno, $testTypeId, $testDays, $db);
    }
}

echo '<section class="panel"><h3>' . _('Test an employee approval route') . '</h3><div class="body"><form method="post"><input type="hidden" name="FormID" value="' . htmlspecialchars($_SESSION['FormID'],ENT_QUOTES,'UTF-8') . '"><div class="grid"><div><label>' . _('Employee') . '</label><select name="test_pfno" required><option value="">' . _('Select employee') . '</option>';
foreach($employeeRows as $empRow) echo '<option value="' . htmlspecialchars($empRow['pf_no'],ENT_QUOTES,'UTF-8') . '"' . ($testPfno===$empRow['pf_no']?' selected':'') . '>' . htmlspecialchars($empRow['employee_name'].' ('.$empRow['pf_no'].')',ENT_QUOTES,'UTF-8') . '</option>';
echo '</select></div><div><label>' . _('Leave type') . '</label><select name="test_leavetype_id" required><option value="">' . _('Select leave type') . '</option>';
foreach($typeRows as $typeRow) echo '<option value="' . (int)$typeRow['leavetype_id'] . '"' . ($testTypeId===(int)$typeRow['leavetype_id']?' selected':'') . '>' . htmlspecialchars($typeRow['leavetype_name'],ENT_QUOTES,'UTF-8') . '</option>';
echo '</select></div><div><label>' . _('Requested quantity (days)') . '</label><input type="number" min="0.01" step="0.01" name="test_days" value="' . htmlspecialchars((string)$testDays,ENT_QUOTES,'UTF-8') . '" required></div><div style="align-self:end"><button class="save" type="submit" name="test_route" value="1">' . _('Test route') . '</button></div></div></form>';
if ($testRoute) {
    if ($testRoute['valid']) {
        echo '<p class="status-ok">' . _('Route is valid. Approval sequence:') . '</p><ol>';
        foreach($testRoute['route'] as $step) {
            echo '<li>' . htmlspecialchars($step['approver_type'].' — '.$step['approver_pfno'].' — level '.$step['approval_level'],ENT_QUOTES,'UTF-8') . '</li>';
        }
        echo '</ol>';
    } else {
        echo '<p class="status-bad">' . _('Route is not valid. No application should be submitted.') . '</p><ul>';
        foreach($testRoute['errors'] as $routeError) echo '<li>' . htmlspecialchars($routeError,ENT_QUOTES,'UTF-8') . '</li>';
        echo '</ul>';
    }
}
echo '</div></section>';

if (!$edit) $edit = array('workflow_id'=>0,'leavetype_id'=>isset($_GET['leavetype_id'])?(int)$_GET['leavetype_id']:0,'approval_level'=>1,'approver_type'=>'HOD','approver_pfno'=>'','department_id'=>'','min_days_threshold'=>'','max_days_threshold'=>'','requires_all_levels'=>1,'allow_escalation'=>1,'escalation_days'=>3,'active'=>1);
$e = function($key) use ($edit) { return isset($edit[$key]) ? htmlspecialchars((string)$edit[$key],ENT_QUOTES,'UTF-8') : ''; };
echo '<section class="panel"><h3>' . ($edit['workflow_id'] ? _('Edit approval level') : _('Add approval level')) . '</h3><div class="body"><form method="post"><input type="hidden" name="FormID" value="' . htmlspecialchars($_SESSION['FormID'],ENT_QUOTES,'UTF-8') . '"><input type="hidden" name="workflow_id" value="' . $e('workflow_id') . '"><div class="grid">';
echo '<div><label>' . _('Leave type') . '</label><select name="leavetype_id" required><option value="">' . _('Select leave type') . '</option>';
foreach($typeRows as $t) echo '<option value="' . (int)$t['leavetype_id'] . '"' . ((int)$edit['leavetype_id']===(int)$t['leavetype_id']?' selected':'') . '>' . htmlspecialchars($t['leavetype_name'],ENT_QUOTES,'UTF-8') . ' (' . htmlspecialchars($t['leavetype_code'],ENT_QUOTES,'UTF-8') . ')</option>';
echo '</select></div><div><label>' . _('Approval level / order') . '</label><input type="number" name="approval_level" min="1" required value="' . $e('approval_level') . '"></div><div><label>' . _('Approver type') . '</label><select name="approver_type" id="approver_type">';
foreach(array('HOD'=>'Head of Department','HR'=>'Human Resources','MANAGER'=>'Department Manager','SPECIFIC_USER'=>'Specific employee') as $key=>$label) echo '<option value="' . $key . '"' . ($edit['approver_type']===$key?' selected':'') . '>' . $label . '</option>';
echo '</select></div><div><label>' . _('Specific employee (only for Specific employee)') . '</label><select name="approver_pfno"><option value="">' . _('Select employee') . '</option>';
foreach($employeeRows as $emp) echo '<option value="' . htmlspecialchars($emp['pf_no'],ENT_QUOTES,'UTF-8') . '"' . ($edit['approver_pfno']===$emp['pf_no']?' selected':'') . '>' . htmlspecialchars($emp['employee_name'].' ('.$emp['pf_no'].')',ENT_QUOTES,'UTF-8') . '</option>';
echo '</select></div><div><label>' . _('Department override (blank = applicant department)') . '</label><select name="department_id"><option value="">' . _('Use applicant department') . '</option>';
foreach($departmentRows as $dept) echo '<option value="' . (int)$dept['code'] . '"' . ((string)$edit['department_id']===(string)$dept['code']?' selected':'') . '>' . htmlspecialchars($dept['name'],ENT_QUOTES,'UTF-8') . '</option>';
echo '</select></div><div><label>' . _('Minimum applied days (optional)') . '</label><input type="number" min="0" step="0.01" name="min_days_threshold" value="' . $e('min_days_threshold') . '"></div><div><label>' . _('Maximum applied days (optional)') . '</label><input type="number" min="0" step="0.01" name="max_days_threshold" value="' . $e('max_days_threshold') . '"></div><div><label>' . _('Escalate after days') . '</label><input type="number" min="1" name="escalation_days" value="' . $e('escalation_days') . '"></div></div>';
echo '<p><label><input type="checkbox" name="requires_all_levels" value="1"' . ((int)$edit['requires_all_levels']?' checked':'') . '> ' . _('This level is required') . '</label> <label><input type="checkbox" name="allow_escalation" value="1"' . ((int)$edit['allow_escalation']?' checked':'') . '> ' . _('Allow escalation') . '</label> ';
if ($edit['workflow_id']) echo '<label><input type="checkbox" name="active" value="1"' . ((int)$edit['active']?' checked':'') . '> ' . _('Active') . '</label>';
echo '</p><button class="save" type="submit" name="save_workflow" value="1"><i class="fa fa-save"></i> ' . _('Save workflow level') . '</button> ';
if ($edit['workflow_id']) echo '<a class="action" href="prlleaveworkflows.php">' . _('Cancel edit') . '</a>';
echo '</form></div></section>';

echo '<section class="panel"><h3>' . _('Configured approval levels and route readiness') . '</h3><div class="body" style="overflow-x:auto"><table><thead><tr><th>' . _('Leave type') . '</th><th>' . _('Level') . '</th><th>' . _('Approver') . '</th><th>' . _('Department') . '</th><th>' . _('Day range') . '</th><th>' . _('Status') . '</th><th>' . _('Actions') . '</th></tr></thead><tbody>';
$list = DB_query("SELECT w.*,lt.leavetype_name,d.name AS department_name,CONCAT_WS(' ',e.fname,e.mname,e.lname) AS approver_name
                  FROM prlleaveworkflows w
                  INNER JOIN prlleavetypes lt ON lt.leavetype_id=w.leavetype_id
                  LEFT JOIN prldepartments d ON d.code=w.department_id
                  LEFT JOIN prlemployeemaster e ON e.pf_no=w.approver_pfno
                  ORDER BY lt.sort_order,w.approval_level,w.workflow_id",$db);
while($list && ($row=DB_fetch_array($list))) {
    $approverLabel = $row['approver_type']==='SPECIFIC_USER' ? $row['approver_name'].' ('.$row['approver_pfno'].')' : $row['approver_type'];
    $range = ($row['min_days_threshold']===null?'Any':$row['min_days_threshold']) . ' – ' . ($row['max_days_threshold']===null?'Any':$row['max_days_threshold']);
    echo '<tr><td>' . htmlspecialchars($row['leavetype_name'],ENT_QUOTES,'UTF-8') . '</td><td>' . (int)$row['approval_level'] . '</td><td>' . htmlspecialchars($approverLabel,ENT_QUOTES,'UTF-8') . '</td><td>' . htmlspecialchars($row['department_name'] ? $row['department_name'] : 'Applicant department',ENT_QUOTES,'UTF-8') . '</td><td>' . htmlspecialchars($range,ENT_QUOTES,'UTF-8') . '</td><td class="' . ((int)$row['active']?'status-ok':'status-bad') . '">' . ((int)$row['active']?'Active':'Inactive') . '</td><td><a class="action" href="prlleaveworkflows.php?edit=' . (int)$row['workflow_id'] . '"><i class="fa fa-pencil"></i> ' . _('Edit') . '</a><form method="post" style="display:inline" onsubmit="return confirm(\'' . _('Delete this workflow level?') . '\')"><input type="hidden" name="FormID" value="' . htmlspecialchars($_SESSION['FormID'],ENT_QUOTES,'UTF-8') . '"><input type="hidden" name="workflow_id" value="' . (int)$row['workflow_id'] . '"><button class="action" type="submit" name="delete_workflow" value="1"><i class="fa fa-trash"></i> ' . _('Delete') . '</button></form></td></tr>';
}
echo '</tbody></table><p class="muted">' . _('Day thresholds are inclusive. Blank department uses the employee department. Editing configuration affects new applications only; existing approval transactions retain their assigned approvers.') . '</p></div></section>';

echo '<section class="panel"><h3>' . _('Route readiness by leave type') . '</h3><div class="body"><table><thead><tr><th>' . _('Leave type') . '</th><th>' . _('Active levels') . '</th><th>' . _('Readiness check') . '</th></tr></thead><tbody>';
foreach($typeRows as $type) {
    $countResult = DB_query("SELECT COUNT(*) AS total FROM prlleaveworkflows WHERE leavetype_id=" . (int)$type['leavetype_id'] . " AND active=1",$db);
    $countRow = $countResult ? DB_fetch_array($countResult) : false;
    $count = $countRow ? (int)$countRow['total'] : 0;
    echo '<tr><td>' . htmlspecialchars($type['leavetype_name'],ENT_QUOTES,'UTF-8') . '</td><td>' . $count . '</td><td class="' . ($count?'status-ok':'status-bad') . '">' . ($count?_('Configured; actual approver availability is employee/department dependent.'):_('No active route configured.')) . '</td></tr>';
}
echo '</tbody></table><p class="muted">' . _('The actual route is validated for the employee and requested quantity when the leave form is opened and again when it is submitted.') . '</p></div></section></div>';

include('includes/footer.inc');
?>
