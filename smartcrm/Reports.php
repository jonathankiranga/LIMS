<?php
// Communications Report
$PageSecurity = 0;
$PathPrefix = './';
$inIframe = true;
$extraCrumb = 'Communications Report';
include($PathPrefix . 'includes/session.inc');
include($PathPrefix . 'includes/SQL_CommonFunctions.inc');
include($PathPrefix . 'includes/crm_scope.php');

$Title = _('Communications Report');
include($PathPrefix . 'includes/header.inc');

// Handle expired API sessions consistently across SmartCRM pages.
echo '<script src="javascripts/crm-session.js"></script>';
echo '<link rel="stylesheet" href="odoo-crm.css">';
unset($extraCrumb);
?>
<style>
.report-wrap { padding:20px; max-width:1600px; margin:0 auto; }
.report-head { display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:18px; }
.report-filters { display:flex; align-items:end; gap:12px; flex-wrap:wrap; padding:16px; background:#f7f9fb; border:1px solid #e1e6eb; border-radius:8px; margin-bottom:16px; }
.report-filters label { display:block; font-weight:600; margin-bottom:5px; }
.report-filters input { padding:9px; border:1px solid #ccd3da; border-radius:4px; }
.report-btn { border:0; border-radius:4px; padding:10px 16px; cursor:pointer; color:#fff; background:#2878b9; }
.report-btn.excel { background:#218653; }
.report-summary { margin:12px 0; color:#45515c; font-weight:600; }
.report-table-wrap { overflow:auto; max-height:70vh; border:1px solid #e1e6eb; background:#fff; }
.report-table { border-collapse:collapse; width:100%; min-width:1900px; font-size:13px; }
.report-table th,.report-table td { padding:9px 10px; border-bottom:1px solid #e8edf1; text-align:left; vertical-align:top; max-width:360px; white-space:pre-wrap; overflow-wrap:anywhere; }
.report-table th { position:sticky; top:0; background:#eef2f6; z-index:1; white-space:nowrap; }
.report-muted { color:#7b8792; }
</style>
<div class="report-wrap">
    <div class="report-head">
        <div><h2 style="margin:0;">Communications Report</h2><p style="margin:5px 0 0;color:#6c757d;">Detailed history of every communication record within your selected CRM visibility scope.</p></div>
        <button class="report-btn excel" type="button" onclick="exportCommunicationsExcel()">Export to Excel (.xlsx)</button>
    </div>
    <div class="report-filters">
        <div><label for="reportScope">Communications</label><select id="reportScope" onchange="changeReportScope(this.value)" style="padding:9px;border:1px solid #ccd3da;border-radius:4px;"><?php echo crm_scope_options('My Communications', 'All Communications', 'Unassigned Communications'); ?></select></div>
        <div><label for="fromDate">From date</label><input type="date" id="fromDate"></div>
        <div><label for="toDate">To date</label><input type="date" id="toDate"></div>
        <button class="report-btn" type="button" onclick="loadCommunicationsReport()">Run Report</button>
        <button class="report-btn" type="button" style="background:#687782;" onclick="clearReportDates()">Clear Dates</button>
    </div>
    <div class="report-summary" id="reportSummary">Loading communication records…</div>
    <div class="report-table-wrap">
        <table class="report-table">
            <thead><tr>
                <th>Posting Date</th><th>Type</th><th>Direction</th><th>Subject</th><th>Full Details</th>
                <th>Lead / Company</th><th>Contact Person</th><th>Email</th><th>Phone</th><th>Sector</th>
                <th>Opportunity</th><th>Expected Business Value (Log)</th><th>Opportunity Expected Value</th><th>Stage at Log</th><th>Current Stage</th>
                <th>Contact ID</th><th>Linked Contact</th><th>Task ID</th><th>From Email</th><th>To Email</th><th>From Phone</th><th>To Phone</th>
                <th>Duration</th><th>Outcome</th><th>Result</th><th>Next Action</th><th>Next Follow-up</th><th>Logged By</th><th>Actions</th><th>Attachments (JSON)</th><th>Metadata (JSON)</th><th>Log ID</th>
            </tr></thead>
            <tbody id="reportRows"><tr><td colspan="32" class="report-muted">Loading…</td></tr></tbody>
        </table>
    </div>
</div>
<script>
function reportEscape(value) {
    return String(value === null || value === undefined || value === '' ? '—' : value)
        .replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')
        .replace(/"/g,'&quot;').replace(/'/g,'&#039;');
}
<?php echo crm_scope_js(); ?>
function changeReportScope(value) {
    setCrmScope(value, false);
    loadCommunicationsReport();
}
function reportParams() {
    var params = new URLSearchParams();
    params.set('scope', document.getElementById('reportScope').value);
    if (document.getElementById('fromDate').value) params.set('from_date', document.getElementById('fromDate').value);
    if (document.getElementById('toDate').value) params.set('to_date', document.getElementById('toDate').value);
    return params;
}
var reportAssignmentUsers = [];

function loadReportAssignmentUsers() {
    return fetch('api.php?action=listUsers', {cache: 'no-store'})
    .then(function(response) { return response.json(); })
    .then(function(result) {
        if (result.error) throw new Error(result.error);
        reportAssignmentUsers = result.data || [];
        return reportAssignmentUsers;
    });
}

function assignReportCommunicationLog(id, selectId) {
    var select = document.getElementById(selectId);
    var userId = select ? select.value : '';
    if (!userId) { window.alert('Select a user before assigning this log.'); return; }
    var selectedUserName = select && select.options[select.selectedIndex] ? select.options[select.selectedIndex].text : 'the selected user';
    if (!window.confirm('Assign this communication log to ' + selectedUserName + '? This assignment cannot be changed afterwards.')) return;
    var body = new URLSearchParams();
    body.set('communication_id', id);
    body.set('user_id', userId);
    fetch('api.php?action=assignCommunicationLog', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: body.toString()
    })
    .then(function(response) { return response.json(); })
    .then(function(result) {
        if (!result.ok) throw new Error(result.error || 'Unable to assign log');
        loadCommunicationsReport();
    })
    .catch(function(error) { window.alert(error.message); });
}

function reportAssignmentCell(row) {
    if (row.created_by && String(row.created_by).trim() !== '') {
        return '<td><a class="report-btn" style="display:inline-block;text-decoration:none;padding:6px 10px;" href="Communications.php?edit_id=' + encodeURIComponent(row.id) + '">Open Log</a></td>';
    }
    var selectId = 'report-assign-user-' + row.id;
    var options = '<option value="">Select User</option>' + reportAssignmentUsers.map(function(user) {
        return '<option value="' + reportEscape(user.id) + '">' + reportEscape(user.name || 'Unknown user') + '</option>';
    }).join('');
    return '<td><strong style="color:#9a6700;">Assign Log</strong><br><select id="' + selectId + '" style="padding:5px;max-width:210px;">' + options + '</select> <button class="report-btn" type="button" style="padding:6px 10px;" onclick="assignReportCommunicationLog(' + Number(row.id) + ', \'' + selectId + '\')">Assign</button></td>';
}

function loadCommunicationsReport() {
    var summary = document.getElementById('reportSummary');
    var body = document.getElementById('reportRows');
    summary.textContent = 'Loading communication records…';
    body.innerHTML = '<tr><td colspan="32">Loading…</td></tr>';
    fetch('api.php?action=communicationsReport&' + reportParams().toString())
    .then(function(response) { return response.json(); })
    .then(function(result) {
        if (result.error) throw new Error(result.error);
        var rows = result.data || [];
        summary.textContent = (result.count || 0) + ' communication record(s) found.';
        if (!rows.length) {
            body.innerHTML = '<tr><td colspan="32">No communication records found for the selected date range.</td></tr>';
            return;
        }
        body.innerHTML = rows.map(function(row) {
            var values = [
                row.posting_date, row.communication_type, row.direction, row.subject, row.content,
                row.lead_company, row.lead_contact, row.lead_email, row.lead_phone, row.lead_sector,
                row.opportunity_name, row.expected_business_value, row.opportunity_expected_value,
                row.logged_pipeline_stage, row.current_opportunity_stage, row.contact_id, row.linked_contact_company,
                row.task_id, row.from_email, row.to_email, row.from_phone, row.to_phone,
                row.duration_seconds ? row.duration_seconds + ' sec' : '',
                row.outcome, row.result, row.next_action, row.next_followup,
                (row.created_by && String(row.created_by).trim() !== '') ? row.logged_by : 'Assign Log',
                row.attachments, row.metadata, row.id
            ];
            var cells = values.map(function(value) { return '<td>' + reportEscape(value) + '</td>'; });
            cells.splice(28, 0, reportAssignmentCell(row));
            return '<tr>' + cells.join('') + '</tr>';
        }).join('');
    })
    .catch(function(error) {
        summary.textContent = 'Unable to load report: ' + error.message;
        body.innerHTML = '<tr><td colspan="32">The report could not be loaded.</td></tr>';
    });
}
function exportCommunicationsExcel() {
    window.location.href = 'api.php?action=exportCommunicationsExcel&' + reportParams().toString();
}
function clearReportDates() {
    document.getElementById('fromDate').value = '';
    document.getElementById('toDate').value = '';
    loadCommunicationsReport();
}
document.addEventListener('DOMContentLoaded', function() {
    loadReportAssignmentUsers().then(loadCommunicationsReport).catch(function(error) {
        document.getElementById('reportSummary').textContent = 'Unable to load assignment user list: ' + error.message;
    });
});
</script>
<?php include($PathPrefix . 'includes/footer.inc'); ?>
