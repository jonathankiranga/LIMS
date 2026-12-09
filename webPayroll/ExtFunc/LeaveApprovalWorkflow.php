<?php
/*
 * Shared leave approval route resolver.
 * A route is resolved without writing application or approval records.
 */
if (!function_exists('LeaveApprovalEmployeeIsActive')) {
    function LeaveApprovalEmployeeIsActive($pfno, $connection) {
        $safe = DB_escape_string((string)$pfno);
        $result = DB_query("SELECT pf_no FROM prlemployeemaster
                            WHERE pf_no = '$safe'
                              AND COALESCE(Inactive, 0) = 0
                              AND (dateterminated IS NULL OR dateterminated = '0000-00-00'
                                   OR dateterminated >= CURDATE())
                            LIMIT 1", $connection, '', '', false, false);
        return $result && DB_num_rows($result) === 1;
    }
}

if (!function_exists('ResolveLeaveApprovalRoute')) {
    function ResolveLeaveApprovalRoute($pfno, $leaveTypeId, $daysApplied, $connection = null) {
        global $db;
        if ($connection === null) $connection = $db;
        $safePfno = DB_escape_string((string)$pfno);
        $leaveTypeId = (int)$leaveTypeId;
        $daysApplied = (float)$daysApplied;
        $route = array();
        $errors = array();

        $employeeResult = DB_query("SELECT pf_no, department
                                    FROM prlemployeemaster
                                    WHERE pf_no = '$safePfno'
                                      AND COALESCE(Inactive, 0) = 0
                                      AND (dateterminated IS NULL OR dateterminated = '0000-00-00'
                                           OR dateterminated >= CURDATE())
                                    LIMIT 1", $connection, '', '', false, false);
        $employee = $employeeResult ? DB_fetch_array($employeeResult) : false;
        if (!$employee) {
            return array('valid' => false, 'route' => array(), 'errors' => array('The employee record is missing or inactive.'));
        }

        $typeResult = DB_query("SELECT leavetype_code, requires_medical_certificate
                                FROM prlleavetypes
                                WHERE leavetype_id = $leaveTypeId AND active = 1 LIMIT 1", $connection, '', '', false, false);
        $leaveType = $typeResult ? DB_fetch_array($typeResult) : false;
        if (!$leaveType) {
            return array('valid' => false, 'route' => array(), 'errors' => array('The leave type is inactive or unavailable.'));
        }

        $workflowResult = DB_query("SELECT workflow_id, approval_level, approver_type, approver_pfno,
                                           department_id, min_days_threshold, max_days_threshold,
                                           requires_all_levels, active
                                    FROM prlleaveworkflows
                                    WHERE leavetype_id = $leaveTypeId AND active = 1
                                      AND (min_days_threshold IS NULL OR min_days_threshold <= $daysApplied)
                                      AND (max_days_threshold IS NULL OR max_days_threshold >= $daysApplied)
                                    ORDER BY approval_level, workflow_id", $connection, '', '', false, false);
        if (!$workflowResult) {
            return array('valid' => false, 'route' => array(), 'errors' => array('The approval workflow configuration could not be read.'));
        }

        $sequence = 1;
        $hrAdded = false;
        $seen = array();
        while ($workflow = DB_fetch_array($workflowResult)) {
            $approverPfno = '';
            $departmentId = ($workflow['department_id'] !== null && $workflow['department_id'] !== '')
                ? (int)$workflow['department_id'] : (int)$employee['department'];
            $approverType = strtoupper(trim($workflow['approver_type']));

            if ($approverType === 'HOD') {
                $deptResult = DB_query("SELECT hod FROM prldepartments WHERE code = $departmentId LIMIT 1", $connection, '', '', false, false);
                $dept = $deptResult ? DB_fetch_array($deptResult) : false;
                if ($dept && !empty($dept['hod'])) $approverPfno = trim($dept['hod']);
            } elseif ($approverType === 'HR') {
                $hrResult = DB_query("SELECT e.pf_no
                                      FROM prlemployeemaster e
                                      INNER JOIN prlpositions p ON e.position = p.code
                                      WHERE (p.name LIKE '%HR%' OR p.name LIKE '%Human Resource%')
                                        AND e.pf_no <> '$safePfno'
                                        AND COALESCE(e.Inactive, 0) = 0
                                        AND (e.dateterminated IS NULL OR e.dateterminated = '0000-00-00'
                                             OR e.dateterminated >= CURDATE())
                                      ORDER BY e.pf_no LIMIT 1", $connection, '', '', false, false);
                $hr = $hrResult ? DB_fetch_array($hrResult) : false;
                if ($hr) $approverPfno = $hr['pf_no'];
                if ($approverPfno !== '') $hrAdded = true;
            } elseif ($approverType === 'MANAGER') {
                $managerResult = DB_query("SELECT e.pf_no
                                           FROM prlemployeemaster e
                                           INNER JOIN prlpositions p ON e.position = p.code
                                           WHERE e.department = $departmentId
                                             AND p.name LIKE '%Manager%'
                                             AND e.pf_no <> '$safePfno'
                                             AND COALESCE(e.Inactive, 0) = 0
                                             AND (e.dateterminated IS NULL OR e.dateterminated = '0000-00-00'
                                                  OR e.dateterminated >= CURDATE())
                                           ORDER BY e.pf_no LIMIT 1", $connection, '', '', false, false);
                $manager = $managerResult ? DB_fetch_array($managerResult) : false;
                if ($manager) $approverPfno = $manager['pf_no'];
            } elseif ($approverType === 'SPECIFIC_USER') {
                $approverPfno = trim((string)$workflow['approver_pfno']);
            } else {
                $errors[] = 'Approval level ' . (int)$workflow['approval_level'] . ' has an unsupported approver type.';
                continue;
            }

            $requiredLevel = (int)$workflow['requires_all_levels'] === 1;
            if ($approverPfno === '' || !LeaveApprovalEmployeeIsActive($approverPfno, $connection)) {
                if ($requiredLevel) {
                    $errors[] = 'No active ' . $approverType . ' approver is assigned for required approval level ' . (int)$workflow['approval_level'] . '.';
                }
                continue;
            }
            if ($approverPfno === (string)$employee['pf_no']) {
                if ($requiredLevel) {
                    $errors[] = 'The employee cannot approve their own leave application (required level ' . (int)$workflow['approval_level'] . ').';
                }
                continue;
            }
            if (isset($seen[$approverPfno])) {
                if ($requiredLevel) {
                    $errors[] = 'The same employee is assigned to more than one required approval level (' . htmlspecialchars($approverPfno, ENT_QUOTES, 'UTF-8') . ').';
                }
                continue;
            }
            $seen[$approverPfno] = true;
            $route[] = array(
                'workflow_id' => (int)$workflow['workflow_id'],
                'approval_level' => (int)$workflow['approval_level'],
                'sequence_order' => $sequence,
                'approver_type' => $approverType,
                'approver_pfno' => $approverPfno,
                'department' => $departmentId,
                'requires_all_levels' => (int)$workflow['requires_all_levels']
            );
            $sequence++;
        }

        $requiresHr = (((int)$leaveType['requires_medical_certificate'] === 1 && $daysApplied > 3)
            || in_array($leaveType['leavetype_code'], array('SICK_FULL', 'SICK_HALF', 'MATERNITY'), true));
        if ($requiresHr && !$hrAdded) {
            $hrResult = DB_query("SELECT e.pf_no
                                  FROM prlemployeemaster e
                                  INNER JOIN prlpositions p ON e.position = p.code
                                  WHERE (p.name LIKE '%HR%' OR p.name LIKE '%Human Resource%' OR p.name LIKE '%Director%')
                                    AND e.pf_no <> '$safePfno'
                                    AND COALESCE(e.Inactive, 0) = 0
                                    AND (e.dateterminated IS NULL OR e.dateterminated = '0000-00-00'
                                         OR e.dateterminated >= CURDATE())
                                  ORDER BY e.pf_no LIMIT 1", $connection, '', '', false, false);
            $hr = $hrResult ? DB_fetch_array($hrResult) : false;
            if (!$hr || $hr['pf_no'] === $employee['pf_no'] || isset($seen[$hr['pf_no']])) {
                $errors[] = 'This leave type requires HR approval, but no eligible HR approver is available.';
            } else {
                $route[] = array(
                    'workflow_id' => 0,
                    'approval_level' => $sequence,
                    'sequence_order' => $sequence,
                    'approver_type' => 'HR',
                    'approver_pfno' => $hr['pf_no'],
                    'department' => (int)$employee['department'],
                    'requires_all_levels' => 1
                );
                $sequence++;
            }
        }

        if (count($route) === 0 && count($errors) === 0) {
            $errors[] = 'No active approval levels are configured for this leave type.';
        }
        return array('valid' => count($errors) === 0 && count($route) > 0, 'route' => $route, 'errors' => $errors);
    }
}

if (!function_exists('CreateLeaveApprovalTransactions')) {
    function CreateLeaveApprovalTransactions($applicationRef, $route, $connection = null) {
        global $db;
        if ($connection === null) $connection = $db;
        $safeRef = DB_escape_string((string)$applicationRef);
        foreach ($route as $step) {
            $safeApprover = DB_escape_string($step['approver_pfno']);
            $sql = sprintf("INSERT INTO prlleaveapprovaltrans
                (application_ref, approval_level, approver_pfno, department, approval_status, sequence_order)
                VALUES ('%s', %d, '%s', %d, 'PENDING', %d)",
                $safeRef, (int)$step['approval_level'], $safeApprover,
                (int)$step['department'], (int)$step['sequence_order']);
            if (!DB_query($sql, $connection, '', '', false, false)) return false;
        }
        return true;
    }
}
