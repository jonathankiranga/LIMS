<?php
$PageSecurity = 0;
include('includes/session.inc');
$Title = _('Leave Balances Help');
include('includes/header.inc');

echo '<div class="container-fluid">';
echo '<div class="d-flex justify-content-between align-items-center mb-3">';
echo '<h3><i class="fas fa-question-circle"></i> ' . _('Understanding Employee Leave Balances') . '</h3>';
echo '<a class="btn btn-secondary" href="prlleavebalances.php"><i class="fas fa-arrow-left"></i> ' . _('Back to Leave Balances') . '</a>';
echo '</div>';

echo '<div class="card mb-3"><div class="card-body">';
echo '<h4>1. Where do employees get their leave days?</h4>';
echo '<p>HR creates the annual leave balances from <strong>Leave Balance Management → Assign Leave</strong>. Select the leave year and click <strong>Assign Leave to All Employees</strong>. The system reads active employees and active leave types, calculates each employee\'s entitlement and records it against that employee and leave type.</p>';
echo '<p>The balance records are stored in <code>prlleavebalances</code>. The employee number used to link the balance to the employee is <code>prlemployeemaster.pf_no</code>.</p>';
echo '</div></div>';

echo '<div class="card mb-3"><div class="card-body">';
echo '<h4>2. Important terms explained</h4>';
echo '<dl>';
echo '<dt>Leave type</dt><dd>The category of leave, such as Annual, Maternity, Paternity or Sick Leave. HR configures these under <strong>Leave Types Setup</strong>.</dd>';
echo '<dt>Default quantity</dt><dd>The normal quantity configured for a leave type. For example, Annual Leave may be configured as 21 working days. It is the starting value used when assigning leave.</dd>';
echo '<dt>Entitlement</dt><dd>The number of leave units an employee is allocated for the selected year before adding carryover or subtracting leave already used or reserved. It is shown as <code>entitled_days</code>.</dd>';
echo '<dt>Pro-rata</dt><dd>A proportional allocation for an employee who joined part-way through the year, where the leave type is configured for pro-rata calculation. The current assignment process calculates completed months from the employee\'s employment date.</dd>';
echo '<dt>Entitlement unit</dt><dd>How the quantity is measured: <strong>Working Days</strong>, <strong>Calendar Days</strong> or <strong>Calendar Months</strong>. These units are not interchangeable. For example, three calendar months is not the same as 90 days.</dd>';
echo '<dt>Carryover</dt><dd>Eligible unused leave transferred from the previous year. It is processed separately under <strong>Leave Carryover</strong>, subject to the leave type\'s carryover settings and limits.</dd>';
echo '<dt>Used</dt><dd>Leave recorded against approved or completed applications when balances are synchronized.</dd>';
echo '<dt>Pending</dt><dd>Leave requested but not yet finally approved, together with pending leave encashment quantities included by the balance synchronization process. Pending quantities reduce what is available.</dd>';
echo '<dt>Encashed</dt><dd>Leave days paid out instead of taken as time off. The balance calculation deducts the encashed quantity recorded for the employee.</dd>';
echo '<dt>Available</dt><dd>The remaining quantity HR can see as available for the year. The calculation is entitlement plus carryover, less used, pending and encashed quantities. The system does not display a negative available balance; it floors the result at zero.</dd>';
echo '</dl>';
echo '</div></div>';

echo '<div class="card mb-3"><div class="card-body">';
echo '<h4>3. How the annual assignment works</h4>';
echo '<ol>';
echo '<li>HR selects the year in the <strong>Assign Leave</strong> tab.</li>';
echo '<li>The system selects employees who are active, not terminated before the current date, and whose employment frequency code is 1, 2 or 3.</li>';
echo '<li>The system loads all active leave types and their default quantities.</li>';
echo '<li>For leave types marked for pro-rata, the system adjusts the quantity according to the employee\'s completed months in that year.</li>';
echo '<li>A balance is inserted or updated for each employee, leave type and year.</li>';
echo '</ol>';
echo '<p><strong>Important:</strong> Running assignment again for a year can replace the existing entitled quantity for matching employee/leave-type/year records. It can therefore overwrite a manual entitlement adjustment. Review existing balances before running the assignment again.</p>';
echo '</div></div>';

echo '<div class="card mb-3"><div class="card-body">';
echo '<h4>4. What each tab does</h4>';
echo '<dl>';
echo '<dt>Leave Balances</dt><dd>Shows each active employee and their available balance by leave type for the selected year. Use the year and department filters to narrow the list. Select the view button to inspect or adjust an employee\'s detailed balance.</dd>';
echo '<dt>Assign Leave</dt><dd>Creates or updates annual balances from configured leave types. This is the normal HR allocation step.</dd>';
echo '<dt>Sync Balances</dt><dd>Recalculates used and pending quantities from leave applications and pending encashment requests, then refreshes available balances. Synchronization does not create missing annual entitlement records; use Assign Leave for that.</dd>';
echo '<dt>Summary Report</dt><dd>Totals employees, entitlement, carryover, used, pending and available quantities by leave type for the selected year.</dd>';
echo '</dl>';
echo '</div></div>';

echo '<div class="card mb-3"><div class="card-body">';
echo '<h4>5. Carryover is a separate process</h4>';
echo '<p>Use <strong>Leave Management → Leave Carryover</strong> to move eligible unused leave from one year to the next. The process checks the leave type\'s carryover setting and maximum carryover quantity. A maximum of zero is treated by the current code as no numeric cap (all eligible unused quantity may be carried).</p>';
echo '<p>Carryover processing creates a carryover record and adds the carried quantity to the next year\'s balance. It does not replace the annual assignment process. The page also provides an expiry process for carryover records whose expiry date has passed.</p>';
echo '</div></div>';

echo '<div class="card mb-3"><div class="card-body">';
echo '<h4>6. Recommended HR sequence</h4>';
echo '<ol>';
echo '<li>Configure the leave types, default quantities, units and carryover rules in <strong>Leave Types Setup</strong>.</li>';
echo '<li>Assign leave for the relevant year using <strong>Assign Leave</strong>.</li>';
echo '<li>Process eligible prior-year carryover using <strong>Leave Carryover</strong>.</li>';
echo '<li>Review employee balances and make any authorised individual corrections.</li>';
echo '<li>Run <strong>Sync Balances</strong> after leave applications or encashments have been processed, then review the summary.</li>';
echo '</ol>';
echo '</div></div>';

echo '<div class="alert alert-info"><strong>Remember:</strong> Assign Leave creates the annual entitlement. Carryover transfers eligible unused leave from a previous year. Sync Balances recalculates usage and availability from transactions. These are three different operations.</div>';
echo '<div class="text-right mb-4"><a class="btn btn-primary" href="prlleavebalances.php">' . _('Return to Leave Balances') . '</a></div>';
echo '</div>';

include('includes/footer.inc');
?>