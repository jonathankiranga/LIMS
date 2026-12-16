<?php
$PageSecurity = 0;
$PathPrefix = './';
$AllowAnyone = false;
$inIframe = true;
error_reporting(E_ALL);
include($PathPrefix . 'includes/session.inc');
include($PathPrefix . 'includes/SQL_CommonFunctions.inc');
include($PathPrefix . 'includes/crm_scope.php');

$Title = _('Dashboard');
include($PathPrefix . 'includes/header.inc');
echo '<link rel="stylesheet" href="odoo-crm.css">';

// Handle expired API sessions consistently across the CRM pages.
echo '<script src="javascripts/crm-session.js"></script>';

$CurrencySymbol = isset($CurrencySymbol) ? $CurrencySymbol : 'KSh ';
?>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="kanban.css">
<style>
:root {
    --kanban-bg: #f5f2f8;
    --kanban-accent: #6b4fd6;
}
* { font-family: 'Poppins', sans-serif; }
body, html { background: var(--kanban-bg); }
#smartcrm-shell { padding: 12px 16px 24px; }

.page-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 12px;
    gap: 10px;
    background: white;
    padding: 14px 18px;
    border-radius: 10px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.06);
}
.page-header h2 { margin: 0; font-weight: 700; color: #2f2b3a; font-size: 20px; }
.page-header p { margin: 2px 0 0; color: #6f6c7a; font-size: 12px; }

.dashboard-stats { display: flex; gap: 16px; margin-bottom: 16px; flex-wrap: wrap; }
.stat-card {
    padding: 16px 20px;
    border-radius: 10px;
    color: white;
    min-width: 180px;
    flex: 1;
    max-width: 260px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
    transition: transform 120ms ease;
}
.stat-card:hover { transform: scale(1.02); }
.stat-card h4 { margin: 0 0 4px; font-size: 11px; opacity: 0.9; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; }
.stat-card .value { font-size: 28px; font-weight: 700; margin-bottom: 2px; }
.stat-card .sub { font-size: 11px; opacity: 0.85; }

.stat-card:nth-child(1) { background: linear-gradient(135deg, #ff6b6b, #feca57); }
.stat-card:nth-child(2) { background: linear-gradient(135deg, #4facfe, #00f2fe); }
.stat-card:nth-child(3) { background: linear-gradient(135deg, #a8edea, #fed6e3); color: #333; }


/* Monthly sales KPI */
.sales-kpi-panel { background:#fff; border:1px solid #e7e4ed; border-radius:10px; padding:16px; margin:0 0 18px; box-shadow:0 2px 8px rgba(0,0,0,.04); }
.sales-kpi-heading { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px; margin-bottom:14px; }
.sales-kpi-heading h3 { margin:0; color:#302b3b; font-size:17px; font-weight:700; }
.sales-kpi-heading p { margin:3px 0 0; color:#777282; font-size:12px; }
.sales-kpi-controls { display:flex; gap:8px; align-items:end; flex-wrap:wrap; }
.sales-kpi-controls label { display:block; color:#6f6c7a; font-size:11px; font-weight:600; }
.sales-kpi-controls input, .sales-kpi-controls button { margin-top:4px; padding:8px 10px; border:1px solid #dedbe6; border-radius:7px; font-size:13px; }
.sales-kpi-controls button { border:0; background:#315c75; color:#fff; cursor:pointer; }
.sales-kpi-cards { display:grid; grid-template-columns:repeat(4,minmax(140px,1fr)); gap:10px; margin-bottom:14px; }
.sales-kpi-card { background:#f7f9fb; border:1px solid #e8edf1; border-radius:8px; padding:12px 14px; min-width:0; }
.sales-kpi-card .kpi-label { color:#6d7780; font-size:10px; text-transform:uppercase; letter-spacing:.45px; font-weight:700; }
.sales-kpi-card .kpi-value { color:#263d4b; font-size:21px; font-weight:700; margin-top:4px; overflow-wrap:anywhere; }
.sales-kpi-card .kpi-note { color:#7d858c; font-size:11px; margin-top:2px; }
.sales-kpi-table-wrap { overflow-x:auto; }
.sales-kpi-table { width:100%; border-collapse:collapse; font-size:12px; }
.sales-kpi-table th { background:#f1f4f6; color:#4e5b64; text-align:left; padding:10px 9px; white-space:nowrap; }
.sales-kpi-table td { border-bottom:1px solid #edf0f2; padding:9px; vertical-align:middle; }
.sales-kpi-table input { width:125px; max-width:100%; padding:7px; border:1px solid #d8dfe4; border-radius:6px; }
.sales-kpi-save { background:#315c75; color:#fff; border:0; border-radius:6px; padding:7px 10px; cursor:pointer; }
.sales-kpi-save:disabled { opacity:.55; cursor:wait; }
.sales-kpi-status { min-height:18px; color:#68747c; font-size:11px; margin-top:8px; }
.sales-kpi-unassigned { color:#8a4b2c; }
@media(max-width:900px) { .sales-kpi-cards { grid-template-columns:repeat(2,minmax(130px,1fr)); } }
@media(max-width:520px) { .sales-kpi-cards { grid-template-columns:1fr 1fr; } .sales-kpi-card .kpi-value { font-size:17px; } }

#kanban { display: flex; gap: 12px; overflow-x: auto; padding-bottom: 8px; }

.actions { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
.actions select, .actions input { padding: 8px 12px; border: 1px solid #e1dfe8; border-radius: 8px; font-size: 13px; }
.actions select:focus, .actions input:focus { border-color: #6b4fd6; outline: none; }
.actions button { padding: 8px 16px; border: none; border-radius: 8px; cursor: pointer; font-size: 13px; font-weight: 500; }
.btn-success { background: #27ae60; color: white; }
.btn-primary { background: #6b4fd6; color: white; }

.form-group { margin-bottom: 12px; }
.form-group label { display: block; font-size: 12px; font-weight: 600; color: #6f6c7a; margin-bottom: 4px; }
.form-group input, .form-group select, .form-group textarea { width: 100%; padding: 8px 10px; border: 1px solid #e1dfe8; border-radius: 8px; font-size: 13px; }
.form-group input:focus, .form-group select:focus, .form-group textarea:focus { border-color: #6b4fd6; outline: none; }
.form-group textarea { min-height: 70px; resize: vertical; }
.modal-actions { display: flex; justify-content: flex-end; gap: 8px; margin-top: 16px; }
.modal-actions button { padding: 8px 16px; border: none; border-radius: 8px; cursor: pointer; font-weight: 500; }
.modal-actions button[type="button"] { background: #e1dfe8; color: #6f6c7a; }
.modal-actions button[type="submit"] { background: #6b4fd6; color: white; }

#taskModal { display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(25,20,38,0.65); z-index:1000; backdrop-filter: blur(2px); }
.modal-backdrop { position: fixed; inset: 0; display: none; align-items: center; justify-content: center; }
.modal-backdrop.show { display: flex; }
.modal-sheet { background: #fff; width: min(480px, 90vw); border-radius: 12px; box-shadow: 0 18px 36px rgba(0,0,0,0.16); padding: 20px; }

#kanban > .kanban-col.collapsed { opacity: 0.6; }
#kanban > .kanban-col.collapsed header { background: #f0e8ff; }
.toggle-icon { font-size: 10px; cursor: pointer; }
</style>

<?php
$TaskstatusArray = array(
    "0" => 'Not yet begun',
    "1" => 'In progress',
    "2" => 'Almost Done',
    "3" => 'Taking Longer than expected',
    "4" => 'Complete'
);

$PriorityArray = array(
    "0" => 'High',
    "1" => 'Moderate',
    "2" => 'Low'
);

$CurrentUser = crm_user_id();
$CurrentScope = crm_scope_raw();

$tasks = array();
$SQL = "SELECT pkey, Taskname, Status, Priority, TaskOwner, datedue, taskdetails, datecreated
        FROM tasks" . crm_scope_where(array(crm_scope_owner_clause('TaskOwner'))) . "
        ORDER BY datecreated DESC
        LIMIT 200";
$Result = DB_query($SQL, $db);
while ($row = DB_fetch_array($Result)) {
    $tasks[] = array(
        'id'        => (int)$row['pkey'],
        'title'     => $row['Taskname'],
        'status'    => (string)$row['Status'],
        'priority'  => (string)$row['Priority'],
        'owner'     => $row['TaskOwner'],
        'due'       => $row['datedue'],
        'details'   => $row['taskdetails'],
        'created'   => $row['datecreated']
    );
}

$myOpenTasks = count(array_filter($tasks, function ($t) use ($CurrentUser) {
    if ($t['status'] === '4') {
        return false;
    }
    return $t['owner'] === $CurrentUser || $t['owner'] === null || $t['owner'] === '';
}));

$leadStats = array('new' => 0, 'contacted' => 0, 'qualified' => 0, 'converted' => 0);
$totalLeads = 0;
$SQL = "SELECT status, COUNT(*) as cnt FROM crm_leads"
    . crm_scope_where(array(crm_scope_owner_clause('assigned_to')))
    . " GROUP BY status";
$Result = DB_query($SQL, $db);
while ($row = DB_fetch_array($Result)) {
    $cnt = (int)$row['cnt'];
    // total must include every status, including proposal/negotiation/lost,
    // otherwise the card undercounts.
    $totalLeads += $cnt;
    $statusKey = strtolower(trim((string)$row['status']));
    if (isset($leadStats[$statusKey])) {
        $leadStats[$statusKey] = $cnt;
    }
}

$OpportunityScope = isset($_GET['opportunity_scope']) ? strtolower(trim((string)$_GET['opportunity_scope'])) : 'my';
if (!in_array($OpportunityScope, array('my', 'unassigned', 'all'), true)) {
    $OpportunityScope = 'my';
}
$OpportunityOwnerClause = '';
if ($OpportunityScope === 'my') {
    $OpportunityOwnerClause = crm_owner_clause($CurrentUser, 'created_by', false);
    if ($CurrentUser === '') {
        $OpportunityOwnerClause = '1=0';
    }
} elseif ($OpportunityScope === 'unassigned') {
    $OpportunityOwnerClause = "(created_by IS NULL OR created_by = '')";
}

$oppStats = array('count' => 0, 'value' => 0);
$SQL = "SELECT COUNT(*) as cnt, COALESCE(SUM(expected_value), 0) as val FROM crm_opportunities"
    . crm_scope_where(array($OpportunityOwnerClause));
$Result = DB_query($SQL, $db);
if ($row = DB_fetch_array($Result)) {
    $oppStats = array('count' => (int)$row['cnt'], 'value' => (float)$row['val']);
}

$customerCountResult = DB_query("SELECT COUNT(*) AS cnt FROM debtors", $db);
$customerCountRow = $customerCountResult ? DB_fetch_array($customerCountResult) : false;
$customerCount = $customerCountRow ? (int)$customerCountRow['cnt'] : 0;

/* Structured TAT counts are read from the CRM projection, never fabricated.
 * Deadline and outcome counts are projected from laboratory calculations.
 */
$tatProjectionInstalled = false;
$tatStats = array('registered' => 0, 'received' => 0, 'missing_target' => 0, 'issued' => 0, 'approaching' => 0, 'overdue' => 0, 'within' => 0, 'paused' => 0, 'completed_late' => 0);
$tatTableResult = $db->query("SHOW TABLES LIKE 'crm_tat_samples'");
$tatMetricsTableResult = $db->query("SHOW TABLES LIKE 'crm_tat_sample_metrics'");
$tatTablesReady = $tatTableResult instanceof mysqli_result && $tatTableResult->num_rows > 0 && $tatMetricsTableResult instanceof mysqli_result && $tatMetricsTableResult->num_rows > 0;
if ($tatTableResult instanceof mysqli_result) $tatTableResult->free();
if ($tatMetricsTableResult instanceof mysqli_result) $tatMetricsTableResult->free();
if ($tatTablesReady) {
    $tatProjectionInstalled = true;
    $tatConditions = array();
    $tatScope = crm_scope();
    if ($tatScope === 'my') {
        if ($CurrentUser === '') {
            $tatConditions[] = '1=0';
        } else {
            $safeTatUser = $db->real_escape_string($CurrentUser);
            $tatConditions[] = "EXISTS (SELECT 1 FROM newcontacts nc WHERE nc.debtor_pkey=t.debtor_pkey AND nc.owner='{$safeTatUser}')";
        }
    } elseif ($tatScope === 'unassigned') {
        $tatConditions[] = "NOT EXISTS (SELECT 1 FROM newcontacts nc WHERE nc.debtor_pkey=t.debtor_pkey AND nc.owner IS NOT NULL AND TRIM(nc.owner)<>'')";
    }
    $tatWhere = count($tatConditions) ? ' WHERE ' . implode(' AND ', $tatConditions) : '';
    $tatSql = "SELECT
        COALESCE(SUM(received_at IS NULL),0) AS registered_count,
        COALESCE(SUM(received_at IS NOT NULL AND report_issued_at IS NULL),0) AS received_count,
        COALESCE(SUM(tat_days IS NULL OR tat_days<=0),0) AS missing_target_count,
        COALESCE(SUM(t.report_issued_at IS NOT NULL),0) AS issued_count,
        COALESCE(SUM(m.tat_status='approaching_deadline'),0) AS approaching_count,
        COALESCE(SUM(m.tat_status='overdue'),0) AS overdue_count,
        COALESCE(SUM(m.tat_status='within_tat'),0) AS within_count,
        COALESCE(SUM(m.tat_status='paused'),0) AS paused_count,
        COALESCE(SUM(m.tat_status='completed_late'),0) AS completed_late_count
        FROM crm_tat_samples t
        LEFT JOIN crm_tat_sample_metrics m ON m.source_system=t.source_system AND m.sample_id=t.sample_id" . $tatWhere;
    $tatResult = $db->query($tatSql);
    if ($tatResult instanceof mysqli_result) {
        $tatRow = $tatResult->fetch_assoc();
        if ($tatRow) {
            $tatStats = array(
                'registered' => (int)$tatRow['registered_count'],
                'received' => (int)$tatRow['received_count'],
                'missing_target' => (int)$tatRow['missing_target_count'],
                'issued' => (int)$tatRow['issued_count'],
                'approaching' => (int)$tatRow['approaching_count'],
                'overdue' => (int)$tatRow['overdue_count'],
                'within' => (int)$tatRow['within_count'],
                'paused' => (int)$tatRow['paused_count'],
                'completed_late' => (int)$tatRow['completed_late_count']
            );
        }
        $tatResult->free();
    } else {
        $tatProjectionInstalled = false;
        error_log('[CRM TAT dashboard] Projection query failed: ' . $db->error);
    }
}

$CurrencySymbol = isset($CurrencySymbol) ? $CurrencySymbol : 'KSh ';
?>

<div id="smartcrm-shell">
    <div class="page-header">
        <div>
            <h2>tasks</h2>
            <p>Drag cards between stages to update task status.</p>
        </div>
        <div class="actions">
            <label>Scope:
                <select id="scopeFilter" onchange="applyScope()">
                    <optgroup label="Tasks">
                        <option value="all"<?php echo $CurrentScope === 'all' ? ' selected' : ''; ?>>All tasks</option>
                        <option value="my"<?php echo $CurrentScope === 'my' ? ' selected' : ''; ?>>My tasks</option>
                        <option value="stalled"<?php echo $CurrentScope === 'stalled' ? ' selected' : ''; ?>>Stalled (>= days)</option>
                        <option value="my-stalled"<?php echo $CurrentScope === 'my-stalled' ? ' selected' : ''; ?>>My stalled</option>
                        <option value="due"<?php echo $CurrentScope === 'due' ? ' selected' : ''; ?>>Due soon (<= days)</option>
                        <option value="my-due"<?php echo $CurrentScope === 'my-due' ? ' selected' : ''; ?>>My due soon</option>
                    </optgroup>
                    <optgroup label="Opportunities">
                        <option value="opportunity:my">My Opportunities</option>
                        <option value="opportunity:unassigned">Unassigned Opportunities</option>
                        <option value="opportunity:all">All Opportunities</option>
                    </optgroup>
                </select>
            </label>
            <label>Stage days: <input type="number" id="stageDays" value="<?php echo isset($_GET['stageDays']) ? (int)$_GET['stageDays'] : 3; ?>" min="1" style="width:60px;"></label>
            <label>Due days: <input type="number" id="dueDays" value="<?php echo isset($_GET['dueDays']) ? (int)$_GET['dueDays'] : 7; ?>" min="1" style="width:60px;"></label>
            <button class="btn-success" onclick="openTaskModal()">+ Add Task</button>
            <button class="btn-primary" id="refreshTasksBtn" onclick="refreshDashboard()">Refresh</button>
        </div>
    </div>
    
    <div class="dashboard-stats">
        <div class="stat-card">
            <h4>Total Leads</h4>
            <div class="value" id="statTotalLeads"><?php echo $totalLeads; ?></div>
            <div class="sub">New: <span id="statLeadsNew"><?php echo $leadStats['new']; ?></span> | Converted: <span id="statLeadsConverted"><?php echo $leadStats['converted']; ?></span></div>
        </div>
        <div class="stat-card">
            <h4>Opportunities</h4>
            <div class="value" id="statOppCount"><?php echo $oppStats['count']; ?></div>
            <div class="sub">Value: <span id="statOppValue"><?php echo $CurrencySymbol . number_format($oppStats['value']); ?></span></div>
        </div>
        <div class="stat-card">
            <h4>Total Customers</h4>
            <div class="value" id="statTotalCustomers"><?php echo $customerCount; ?></div>
            <div class="sub">Accounting debtor accounts</div>
        </div>
        <div class="stat-card">
            <h4>My tasks</h4>
            <div class="value" id="myTaskCount"><?php echo $myOpenTasks; ?></div>
            <div class="sub">Active (excludes completed)</div>
        </div>
    </div>
    

    <section class="sales-kpi-panel tat-dashboard-panel" aria-labelledby="tatDashboardTitle">
        <div class="sales-kpi-heading">
            <div>
                <h3 id="tatDashboardTitle">Laboratory TAT Monitoring</h3>
                <p>Laboratory-calculated deadlines, approaching commitments, overdue work and issued-report outcomes.</p>
            </div>
            <a href="TATMonitoring.php" style="display:inline-block;background:#315c75;color:#fff;padding:9px 13px;border-radius:7px;text-decoration:none;font-size:13px">Open TAT Monitoring</a>
        </div>
        <div class="sales-kpi-cards">
            <div class="sales-kpi-card"><div class="kpi-label">Registered, not received</div><div class="kpi-value"><?php echo $tatProjectionInstalled ? $tatStats['registered'] : '—'; ?></div><div class="kpi-note">TAT clock not started</div></div>
            <div class="sales-kpi-card"><div class="kpi-label">Approaching deadline</div><div class="kpi-value"><?php echo $tatProjectionInstalled ? $tatStats['approaching'] : '—'; ?></div><div class="kpi-note">Warning threshold reached</div></div>
            <div class="sales-kpi-card"><div class="kpi-label">Overdue</div><div class="kpi-value"><?php echo $tatProjectionInstalled ? $tatStats['overdue'] : '—'; ?></div><div class="kpi-note">Deadline passed, not issued</div></div>
            <div class="sales-kpi-card"><div class="kpi-label">Within TAT</div><div class="kpi-value"><?php echo $tatProjectionInstalled ? $tatStats['within'] : '—'; ?></div><div class="kpi-note">In progress and on time</div></div>
            <div class="sales-kpi-card"><div class="kpi-label">Paused</div><div class="kpi-value"><?php echo $tatProjectionInstalled ? $tatStats['paused'] : '—'; ?></div><div class="kpi-note">Authorised hold active</div></div>
            <div class="sales-kpi-card"><div class="kpi-label">Report issued</div><div class="kpi-value"><?php echo $tatProjectionInstalled ? $tatStats['issued'] : '—'; ?></div><div class="kpi-note">Final issuance event recorded</div></div>
            <div class="sales-kpi-card"><div class="kpi-label">Completed late</div><div class="kpi-value"><?php echo $tatProjectionInstalled ? $tatStats['completed_late'] : '—'; ?></div><div class="kpi-note">Issued after deadline</div></div>
        </div>
        <div class="sales-kpi-status" role="status"><?php echo $tatProjectionInstalled ? 'Counts are read from the CRM projection of authoritative laboratory TAT calculations.' : 'Apply both CRM TAT migrations and enable the laboratory event publisher to populate these counts.'; ?> The initial laboratory policy is calendar days; working-day mode uses the configured holiday calendar.</div>
    </section>

    <section class="sales-kpi-panel" aria-labelledby="salesKpiTitle">
        <div class="sales-kpi-heading">
            <div>
                <h3 id="salesKpiTitle">Sales Performance</h3>
                <p>Posted the Accounting System sales invoices less posted credit notes, converted to the company functional currency and compared with each representative's monthly target.</p>
            </div>
            <div class="sales-kpi-controls">
                <label>Performance month
                    <input type="month" id="salesKpiMonth" value="<?php echo date('Y-m'); ?>">
                </label>
                <button type="button" onclick="loadSalesKpi()">Refresh KPI</button>
            </div>
        </div>
        <div class="sales-kpi-cards">
            <div class="sales-kpi-card"><div class="kpi-label">Monthly target</div><div class="kpi-value" id="salesKpiTarget">KSh 0.00</div><div class="kpi-note">Total configured targets</div></div>
            <div class="sales-kpi-card"><div class="kpi-label">Actual sales</div><div class="kpi-value" id="salesKpiActual">KSh 0.00</div><div class="kpi-note">Posted invoices in selected month</div></div>
            <div class="sales-kpi-card"><div class="kpi-label">Variance</div><div class="kpi-value" id="salesKpiVariance">KSh 0.00</div><div class="kpi-note">Actual less monthly target</div></div>
            <div class="sales-kpi-card"><div class="kpi-label">Achievement</div><div class="kpi-value" id="salesKpiAchievement">0%</div><div class="kpi-note">Actual divided by configured target</div></div>
        </div>
        <div class="sales-kpi-table-wrap">
            <table class="sales-kpi-table">
                <thead><tr><th>Sales Representative</th><th>Monthly Target</th><th>Net Actual Sales</th><th>Variance</th><th>Achievement</th><th>Save Target</th></tr></thead>
                <tbody id="salesKpiRows"><tr><td colspan="6">Loading sales performance…</td></tr></tbody>
            </table>
        </div>
        <div class="sales-kpi-status" id="salesKpiStatus" role="status"></div>
    </section>

    <div id="kanban" data-update-url="api.php"></div>
</div>

<div id="taskModal" class="modal-backdrop">
    <div class="modal-sheet">
        <h3 id="taskModalTitle">New Task</h3>
        <form id="taskForm">
            <input type="hidden" id="taskId" value="0">
            <div class="form-group">
                <label>Task Name:</label>
                <input type="text" id="taskName" required>
            </div>
            <div class="form-group">
                <label>Status:</label>
                <select id="taskStatus">
                    <option value="0">Not yet begun</option>
                    <option value="1">In progress</option>
                    <option value="2">Almost Done</option>
                    <option value="3">Taking Longer than expected</option>
                    <option value="4">Complete</option>
                </select>
            </div>
            <div class="form-group">
                <label>Priority:</label>
                <select id="taskPriority">
                    <option value="0">High</option>
                    <option value="1">Moderate</option>
                    <option value="2">Low</option>
                </select>
            </div>
            <div class="form-group">
                <label>Due Date:</label>
                <input type="date" id="taskDueDate">
            </div>
            <div class="form-group">
                <label>Details:</label>
                <textarea id="taskDetails" rows="3"></textarea>
            </div>
            <div class="modal-actions">
                <button type="button" onclick="closeTaskModal()">Cancel</button>
                <button type="submit">Save</button>
            </div>
        </form>
    </div>
</div>

<script>
var SMARTCRM_STATUSES = <?php echo json_encode($TaskstatusArray); ?>;
var SMARTCRM_PRIORITIES = <?php echo json_encode($PriorityArray); ?>;
var SMARTCRM_TASKS = <?php echo json_encode($tasks); ?>;
var SMARTCRM_FETCH_URL = 'api.php';
var LEAD_STATS = <?php echo json_encode($leadStats); ?>;
var TOTAL_LEADS = <?php echo $totalLeads; ?>;
var OPP_STATS = <?php echo json_encode($oppStats); ?>;
var CRM_CURRENCY_SYMBOL = '<?php echo $CurrencySymbol; ?>';
var CRM_KPI_CURRENCY = <?php echo json_encode(isset($_SESSION['CompanyRecord']['currencydefault']) ? $_SESSION['CompanyRecord']['currencydefault'] : 'KES'); ?>;
<?php echo crm_scope_js(); ?>

var allTasks = SMARTCRM_TASKS.slice();
var collapsedStages = [];
var TASK_SCOPE = <?php echo json_encode($CurrentScope); ?>;
var OPPORTUNITY_SCOPE = <?php echo json_encode($OpportunityScope); ?>;


function kpiEscapeHtml(value) {
    return String(value == null ? '' : value).replace(/[&<>"']/g, function(ch) {
        return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[ch];
    });
}
function kpiMoney(value) {
    return CRM_KPI_CURRENCY + ' ' + Number(value || 0).toLocaleString(undefined, {minimumFractionDigits:2, maximumFractionDigits:2});
}
function loadSalesKpi() {
    var monthInput = document.getElementById('salesKpiMonth');
    var month = monthInput ? monthInput.value : '';
    var status = document.getElementById('salesKpiStatus');
    if (!/^\d{4}-\d{2}$/.test(month)) {
        if (status) status.textContent = 'Select a valid performance month.';
        return;
    }
    if (status) status.textContent = 'Loading sales performance…';
    fetch('api.php?action=getSalesKpi&month=' + encodeURIComponent(month))
        .then(function(response) { return response.json(); })
        .then(function(result) {
            if (!result.data) throw new Error(result.error || 'Unable to load sales KPI.');
            var data = result.data;
            document.getElementById('salesKpiTarget').textContent = kpiMoney(data.total_target);
            document.getElementById('salesKpiActual').textContent = kpiMoney(data.total_actual);
            document.getElementById('salesKpiVariance').textContent = kpiMoney(data.total_actual - data.total_target);
            document.getElementById('salesKpiAchievement').textContent = data.total_target > 0
                ? (Number(data.total_actual) / Number(data.total_target) * 100).toFixed(1) + '%'
                : 'Not set';
            var rows = document.getElementById('salesKpiRows');
            if (!data.representatives || !data.representatives.length) {
                rows.innerHTML = '<tr><td colspan="6">No active sales representatives found in the Accounting System.</td></tr>';
            } else {
                rows.innerHTML = data.representatives.map(function(rep) {
                    var target = Number(rep.target_amount || 0);
                    var actual = Number(rep.actual_sales || 0);
                    var variance = actual - target;
                    var achievement = target > 0 ? (actual / target * 100).toFixed(1) + '%' : 'Not set';
                    return '<tr>' +
                        '<td>' + kpiEscapeHtml(rep.salesman) + '</td>' +
                        '<td><input type="number" min="0" step="0.01" class="sales-kpi-target-input" data-code="' + kpiEscapeHtml(rep.code) + '" value="' + target.toFixed(2) + '" aria-label="Monthly target for ' + kpiEscapeHtml(rep.salesman) + '"></td>' +
                        '<td>' + kpiMoney(actual) + '</td>' +
                        '<td>' + kpiMoney(variance) + '</td>' +
                        '<td>' + achievement + '</td>' +
                        '<td><button type="button" class="sales-kpi-save" onclick="saveSalesKpiTarget(this)">Save</button></td>' +
                    '</tr>';
                }).join('');
            }
            var unassigned = Number(data.unassigned_actual || 0);
            if (unassigned > 0) {
                rows.innerHTML += '<tr class="sales-kpi-unassigned"><td>Unassigned invoices</td><td>—</td><td>' + kpiMoney(unassigned) + '</td><td>Not attributed</td><td>—</td><td>—</td></tr>';
            }
            if (status) status.textContent = 'Updated for ' + month + '. ' + Number(data.invoice_count || 0) + ' posted sales document(s) included. Amounts in ' + (data.currency_code || CRM_KPI_CURRENCY) + '.';
        })
        .catch(function(error) {
            if (status) status.textContent = error.message || 'Unable to load sales KPI.';
        });
}
function saveSalesKpiTarget(button) {
    var row = button.closest('tr');
    var input = row ? row.querySelector('.sales-kpi-target-input') : null;
    if (!input) return;
    var amount = input.value;
    if (amount === '' || !isFinite(Number(amount)) || Number(amount) < 0) {
        document.getElementById('salesKpiStatus').textContent = 'Enter a valid non-negative monthly target.';
        return;
    }
    button.disabled = true;
    var payload = new FormData();
    payload.append('action', 'saveSalesKpiTarget');
    payload.append('month', document.getElementById('salesKpiMonth').value);
    payload.append('salespersoncode', input.getAttribute('data-code'));
    payload.append('target_amount', amount);
    fetch('api.php', {method:'POST', body:payload})
        .then(function(response) { return response.json(); })
        .then(function(result) {
            if (!result.ok) throw new Error(result.error || 'Unable to save target.');
            document.getElementById('salesKpiStatus').textContent = 'Monthly target saved.';
            loadSalesKpi();
        })
        .catch(function(error) {
            document.getElementById('salesKpiStatus').textContent = error.message || 'Unable to save target.';
        })
        .then(function() { button.disabled = false; });
}

function loadTasks() {
    var scopeFilter = TASK_SCOPE;
    var stageDays = parseInt(document.getElementById('stageDays').value) || 3;
    var dueDays = parseInt(document.getElementById('dueDays').value) || 7;
    var userId = '<?php echo $CurrentUser; ?>';
    
    var now = new Date();
    
    allTasks = SMARTCRM_TASKS.filter(function(t) {
        var isMy = t.owner === userId;
        
        switch(scopeFilter) {
            case 'all': return true;
            case 'my': return isMy;
            case 'stalled':
            case 'my-stalled':
                if (t.status != '4') {
                    var created = new Date(t.created);
                    var daysInStage = Math.floor((now - created) / (1000 * 60 * 60 * 24));
                    return scopeFilter === 'stalled' || (scopeFilter === 'my-stalled' && isMy) ? daysInStage >= stageDays : false;
                }
                return false;
            case 'due':
            case 'my-due':
                if (t.due) {
                    var due = new Date(t.due);
                    var daysUntilDue = Math.floor((due - now) / (1000 * 60 * 60 * 24));
                    return daysUntilDue <= dueDays && (scopeFilter === 'due' || (scopeFilter === 'my-due' && isMy));
                }
                return false;
            default: return isMy;
        }
    });
    
    var myOpen = SMARTCRM_TASKS.filter(function(t) {
        return t.status !== '4' && (t.owner === userId || !t.owner);
    }).length;
    var myTaskCount = document.getElementById('myTaskCount');
    if (myTaskCount) {
        myTaskCount.textContent = myOpen;
    }
    
    renderKanban();
}

function renderKanban() {
    var container = document.getElementById('kanban');
    var columns = ['0','1','2','3','4'];
    var columnNames = SMARTCRM_STATUSES;
    
    container.innerHTML = columns.map(function(status) {
        var tasksInColumn = allTasks.filter(function(t) { return t.status === status; });
        var isCollapsed = collapsedStages.indexOf(status) !== -1;
        var toggleIcon = status === '4' ? '<span class="toggle-icon" onclick="toggleStage(' + status + ')" style="cursor:pointer;margin-left:8px;">' + (isCollapsed ? '&#9654;' : '&#9660;') + '</span>' : '';
        return '<div class="kanban-col' + (isCollapsed ? ' collapsed' : '') + '" data-status="' + status + '"><header>' + columnNames[status] + ' <span class="pill">' + tasksInColumn.length + '</span>' + toggleIcon + '</header>' +
            '<div class="kanban-list"' + (isCollapsed ? ' style="display:none;"' : '') + '>' +
            tasksInColumn.map(function(task) {
                var priorityClass = 'priority-' + task.priority;
                return '<div class="kanban-card" draggable="true" data-id="' + task.id + '" data-status="' + task.status + '" style="cursor:grab;">' +
                    '<h4 onclick="event.stopPropagation(); openTaskModal(' + task.id + ')" style="cursor:pointer;">' + task.title + '</h4>' +
                    '<div class="meta-row" style="cursor:pointer;">' +
                    '<span class="tag ' + priorityClass + '" onclick="event.stopPropagation(); openTaskModal(' + task.id + ')">' + (task.priority === '0' ? 'High' : task.priority === '1' ? 'Moderate' : 'Low') + '</span>' +
                    '<span onclick="event.stopPropagation(); openTaskModal(' + task.id + ')">' + (task.due ? 'Due: ' + task.due : 'No due date') + '</span>' +
                    '</div></div>';
            }).join('') +
        '</div></div>';
    });
    
    initDragDrop();
}

function toggleStage(status) {
    var idx = collapsedStages.indexOf(status);
    if (idx === -1) {
        collapsedStages.push(status);
    } else {
        collapsedStages.splice(idx, 1);
    }
    renderKanban();
}

function initDragDrop() {
    var cards = document.querySelectorAll('.kanban-card');
    cards.forEach(function(card) {
        card.addEventListener('dragstart', function(e) {
            e.dataTransfer.setData('text/plain', card.dataset.id);
        });
    });
    
    var columns = document.querySelectorAll('#kanban > .kanban-col');
    columns.forEach(function(col) {
        col.addEventListener('dragover', function(e) { e.preventDefault(); });
        col.addEventListener('drop', function(e) {
            e.preventDefault();
            var taskId = e.dataTransfer.getData('text/plain');
            var newStatus = col.dataset.status;
            if (taskId && newStatus !== undefined) {
                updateTaskStatus(taskId, newStatus);
            }
        });
    });
}

function updateTaskStatus(taskId, status) {
    var fd = new FormData();
    fd.append('action', 'updateTaskStatus');
    fd.append('id', taskId);
    fd.append('status', status);
    
    fetch('api.php', { method: 'POST', body: fd })
    .then(function(r) { return r.json(); })
    .then(function(res) {
        if (res.ok) {
            refreshTasksFromAPI();
        } else {
            toastError(res.error || 'Error updating task');
        }
    });
}

function refreshTasksFromAPI() {
    var btn = document.getElementById('refreshTasksBtn');
    var scope = TASK_SCOPE;
    var stageDays = parseInt(document.getElementById('stageDays').value) || 3;
    var dueDays = parseInt(document.getElementById('dueDays').value) || 7;
    if (btn) { btn.disabled = true; btn.textContent = 'Refreshing...'; }
    return fetch('api.php?action=listTasks&scope=' + encodeURIComponent(scope) +
          '&stageDays=' + stageDays + '&dueDays=' + dueDays)
    .then(function(r) { return r.json(); })
    .then(function(res) {
        if (res.data) {
            SMARTCRM_TASKS = res.data.map(function(t) {
                return {
                    id: t.id,
                    title: t.title,
                    status: String(t.status),
                    priority: String(t.priority),
                    owner: t.owner || '',
                    due: t.due || '',
                    details: t.details || '',
                    created: t.created || ''
                };
            });
            loadTasks();
        } else {
            toastError(res.error || 'Could not refresh tasks');
        }
    })
    .catch(function() { toastError('Could not refresh tasks'); })
    .then(function() {
        if (btn) { btn.disabled = false; btn.textContent = 'Refresh'; }
    });
}

function refreshDashboardStats() {
    return fetch('api.php?action=getDashboardStats&opportunity_scope=' + encodeURIComponent(OPPORTUNITY_SCOPE))
    .then(function(r) { return r.json(); })
    .then(function(res) {
        if (!res.data) { return; }
        var d = res.data;
        var set = function(id, val) {
            var el = document.getElementById(id);
            if (el) { el.textContent = val; }
        };
        set('statTotalLeads', d.totalLeads);
        set('statLeadsNew', d.new);
        set('statLeadsConverted', d.converted);
        set('statOppCount', d.oppCount);
        set('statOppValue', <?php echo json_encode(isset($CurrencySymbol) ? $CurrencySymbol : 'KSh '); ?> + Number(d.oppValue).toLocaleString());
        set('statTotalCustomers', d.totalCustomers);
    })
    .catch(function() {
        // Stats are supplementary: never let a failure here break the kanban.
    });
}

function refreshDashboard() {
    refreshDashboardStats();
    return refreshTasksFromAPI();
}

function openTaskModal(id) {
    id = id || 0;
    document.getElementById('taskModal').classList.add('show');
    document.getElementById('taskModalTitle').textContent = id ? 'Edit Task' : 'New Task';
    document.getElementById('taskId').value = id;
    document.getElementById('taskForm').reset();
    
    if (id > 0) {
        var task = SMARTCRM_TASKS.find(function(t) { return Number(t.id) === Number(id); });
        if (task) {
            document.getElementById('taskName').value = task.title;
            document.getElementById('taskStatus').value = task.status;
            document.getElementById('taskPriority').value = task.priority;
            document.getElementById('taskDueDate').value = task.due || '';
            document.getElementById('taskDetails').value = task.details || '';
        }
    }
}

function closeTaskModal() {
    document.getElementById('taskModal').classList.remove('show');
}

document.getElementById('taskForm').addEventListener('submit', function(e) {
    e.preventDefault();
    var fd = new FormData();
    fd.append('action', 'saveTask');
    fd.append('id', document.getElementById('taskId').value);
    fd.append('title', document.getElementById('taskName').value);
    fd.append('status', document.getElementById('taskStatus').value);
    fd.append('priority', document.getElementById('taskPriority').value);
    fd.append('duedate', document.getElementById('taskDueDate').value);
    fd.append('details', document.getElementById('taskDetails').value);
    
    fetch('api.php', { method: 'POST', body: fd })
    .then(function(r) { return r.json(); })
    .then(function(res) {
        if (res.ok) {
            closeTaskModal();
            toastSuccess('Task saved successfully');
            window.location.reload();
        } else {
            toastError(res.error || 'Error saving task');
        }
    });
});

document.getElementById('stageDays').addEventListener('change', loadTasks);
document.getElementById('dueDays').addEventListener('change', loadTasks);

function applyScope() {
    var selectedScope = document.getElementById('scopeFilter').value;

    if (selectedScope.indexOf('opportunity:') === 0) {
        OPPORTUNITY_SCOPE = selectedScope.substring('opportunity:'.length);
        refreshDashboardStats();
        return;
    }

    TASK_SCOPE = selectedScope;
    setCrmScope(TASK_SCOPE, false);
    refreshDashboard();
}

loadTasks();
loadSalesKpi();
document.getElementById('salesKpiMonth').addEventListener('change', loadSalesKpi);
</script>

<?php include($PathPrefix . 'includes/footer.inc'); ?>
