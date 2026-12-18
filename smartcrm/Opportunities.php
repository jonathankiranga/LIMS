<?php
// Opportunity Pipeline Management
$PageSecurity = 0;
$PathPrefix = './';
$inIframe = true;
$extraCrumb = 'Opportunity Pipeline';
error_reporting(E_ALL);
include($PathPrefix . 'includes/session.inc');
include($PathPrefix . 'includes/SQL_CommonFunctions.inc');
include($PathPrefix . 'includes/crm_scope.php');

$Title = _('Opportunity Pipeline');
include($PathPrefix . 'includes/header.inc');

// Handle expired API sessions consistently across SmartCRM pages.
echo '<script src="javascripts/crm-session.js"></script>';
echo '<link rel="stylesheet" href="odoo-crm.css">';

unset($extraCrumb);

$CurrencySymbol = isset($CurrencySymbol) ? $CurrencySymbol : 'KSh ';
?>
<link rel="stylesheet" href="kanban.css">
<script>
var CRM_CURRENCY_SYMBOL = '<?php echo $CurrencySymbol; ?>';
</script>
<style>
.crm-container { padding: 20px; max-width: 1600px; margin: 0 auto; }
.crm-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 10px; }
.crm-header h2 { margin: 0; color: #2c3e50; }
.crm-filters { display: flex; align-items: center; gap: 8px; }
.crm-filters label { display: flex; align-items: center; gap: 8px; color: #6f6c7a; font-size: 13px; font-weight: 600; }
.crm-filters select { min-width: 210px; padding: 8px 12px; border: 1px solid #e1dfe8; border-radius: 8px; background: #fff; color: #2f2b3a; font-size: 13px; }
.crm-filters select:focus { border-color: #6b4fd6; outline: none; box-shadow: 0 0 0 2px rgba(107,79,214,0.12); }
.crm-date-range { display: none; align-items: center; gap: 6px; }
.crm-date-range input { width: 135px; min-width: 0; padding: 8px 9px; border: 1px solid #e1dfe8; border-radius: 8px; background: #fff; color: #2f2b3a; font-size: 13px; }
.crm-date-range.visible { display: flex; }
@media (max-width: 700px) { .crm-date-range, .crm-date-range input { width: 100%; } .crm-date-range input { flex: 1; } }
@media (max-width: 700px) { .crm-filters, .crm-filters label { width: 100%; } .crm-filters select { flex: 1; min-width: 0; } }
.pipeline-stats {
    position: sticky;
    top: 74px;
    z-index: 89;
    display: flex;
    gap: 8px;
    margin-bottom: 20px;
    flex-wrap: nowrap;
    overflow-x: auto;
    overflow-y: hidden;
    padding: 4px 2px 8px;
    background: #f4f6f9;
    border-radius: 8px;
    box-shadow: 0 3px 10px rgba(0,0,0,0.10);
    scrollbar-width: thin;
}
.stat-card {
    box-sizing: border-box;
    flex: 1 0 130px;
    min-width: 130px;
    background: white;
    padding: 8px 10px;
    border-radius: 7px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.08);
    overflow: hidden;
}
.stat-card h4 {
    margin: 0 0 4px 0;
    color: #6c757d;
    font-size: 10px;
    line-height: 1.2;
    text-transform: uppercase;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.stat-card .value {
    font-size: 11px;
    line-height: 1.25;
    font-weight: 700;
    color: #2c3e50;
    white-space: nowrap;
    font-variant-numeric: tabular-nums;
}
.pipeline-board {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 141px), 1fr));
    gap: 12px;
    width: 100%;
    min-width: 0;
    padding-bottom: 12px;
    overflow-x: hidden;
    align-items: start;
}
.pipeline-column {
    box-sizing: border-box;
    min-width: 0;
    width: 100%;
    background: #f8f9fa;
    border-radius: 8px;
    padding: 10px;
}
.pipeline-column h3 {
    margin: 0 0 7px 0;
    font-size: 13px;
    line-height: 1.25;
    color: #2c3e50;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 6px;
    overflow-wrap: anywhere;
}
.pipeline-column .count { background: #e9ecef; padding: 2px 7px; border-radius: 10px; font-size: 11px; flex: 0 0 auto; }
.pipeline-column .value { font-size: 11px; color: #27ae60; font-weight: 600; margin-bottom: 7px; overflow-wrap: anywhere; }
.pipeline-cards { min-height: 110px; min-width: 0; }
.opp-card {
    box-sizing: border-box;
    min-width: 0;
    background: white;
    padding: 9px;
    border-radius: 6px;
    margin-bottom: 8px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.1);
    cursor: pointer;
    transition: transform 0.2s;
}
.opp-card:hover { transform: translateY(-2px); box-shadow: 0 4px 8px rgba(0,0,0,0.15); }
.opp-card .name { font-size: 12px; line-height: 1.35; font-weight: 600; color: #2c3e50; margin-bottom: 4px; overflow-wrap: anywhere; }
.opp-card .company { font-size: 10px; line-height: 1.3; color: #6c757d; overflow-wrap: anywhere; }
.opp-smart-buttons a { display:inline-flex; align-items:center; gap:8px; border-radius:6px; padding:8px 12px; font-weight:600; }
.opp-card .value { font-size: 13px; line-height: 1.3; font-weight: bold; color: #27ae60; margin-top: 5px; overflow-wrap: anywhere; }
.opp-card .date { font-size: 10px; color: #adb5bd; text-align: right; overflow-wrap: anywhere; }
.opp-card .probability { font-size: 10px; padding: 2px 5px; border-radius: 4px; background: #e9ecef; flex: 0 0 auto; }
.opp-card { position: relative; padding-top: 25px; }
.opp-classification-wrap{margin:7px 0 4px}
.opp-classification{display:inline-flex;align-items:center;padding:3px 8px;border-radius:999px;font-size:10px;font-weight:700;line-height:1.35;border:1px solid transparent}
.opp-classification-new{background:#e8f1ff;color:#174ea6;border-color:#c7dcff}
.opp-classification-expansion{background:#f1eaff;color:#6236a4;border-color:#d9c8ff}
.opp-card .archive-opp { position: absolute; top: 5px; right: 6px; border: 0; background: transparent; color: #9b2c2c; font-size: 15px; line-height: 18px; padding: 1px 4px; cursor: pointer; border-radius: 3px; }
.opp-card .archive-opp:hover { background: #fde8e8; color: #721c24; }
@media (max-width: 700px) {
    .crm-container { padding: 12px; }
    .pipeline-board { grid-template-columns: repeat(auto-fit, minmax(min(100%, 106px), 1fr)); gap: 8px; }
    .pipeline-column { padding: 8px; }
    .opp-card { padding: 8px; }
}
.funnel-summary { position: sticky; top: 8px; z-index: 90; display: flex; justify-content: space-between; padding: 10px 20px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); border-radius: 8px; color: white; margin-bottom: 20px; box-shadow: 0 3px 10px rgba(0,0,0,0.16); }
.funnel-summary .item { text-align: center; }
.funnel-summary .item .label { font-size: 12px; opacity: 0.9; }
.funnel-summary .item .num { font-size: 20px; font-weight: bold; }
.btn-success { background: #27ae60; color: white; border: none; padding: 8px 16px; border-radius: 4px; cursor: pointer; }
.btn-primary { background: #3498db; color: white; border: none; padding: 8px 16px; border-radius: 4px; cursor: pointer; }
.btn-secondary { background: #95a5a6; color: white; border: none; padding: 8px 16px; border-radius: 4px; cursor: pointer; }
.modal { display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); }
.modal.show { display: flex; align-items: center; justify-content: center; }
.modal-content { background: white; padding: 30px; border-radius: 8px; width: 90%; max-width: 700px; max-height: 90vh; overflow-y: auto; }
.modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; border-bottom: 1px solid #eee; padding-bottom: 10px; }
.close-modal { background: none; border: none; font-size: 24px; cursor: pointer; }
.form-group { margin-bottom: 15px; }
.form-group label { display: block; margin-bottom: 5px; font-weight: 500; color: #2c3e50; }
.form-group input, .form-group select, .form-group textarea { width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 4px; }
.form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
</style>

<div class="crm-container">
    <div class="crm-header">
        <h2><?php echo _('Opportunity Pipeline'); ?></h2>
        <div class="crm-filters">
            <label for="scopeFilter">Scope:
                <select id="scopeFilter" onchange="onScopeChange()">
                    <?php $CurrentOpportunityScope = crm_scope(); ?>
                    <optgroup label="Opportunities">
                        <option value="my"<?php echo $CurrentOpportunityScope === 'my' ? ' selected' : ''; ?>>My Opportunities</option>
                        <option value="unassigned"<?php echo $CurrentOpportunityScope === 'unassigned' ? ' selected' : ''; ?>>Unassigned Opportunities</option>
                        <option value="all"<?php echo $CurrentOpportunityScope === 'all' ? ' selected' : ''; ?>>All Opportunities</option>
                    </optgroup>
                </select>
            </label>
            <label for="pipelinePeriod">Time Period:
                <select id="pipelinePeriod" onchange="onPipelinePeriodChange()">
                    <option value="day">Today</option>
                    <option value="week">This Week</option>
                    <option value="month" selected>This Month</option>
                    <option value="year">This Year</option>
                    <option value="all">All Time</option>
                    <option value="custom">Custom Range</option>
                </select>
            </label>
            <div class="crm-date-range" id="pipelineCustomDateRange">
                <label for="pipelineFromDate">From:</label>
                <input type="date" id="pipelineFromDate" onchange="loadPipeline()">
                <label for="pipelineToDate">To:</label>
                <input type="date" id="pipelineToDate" onchange="loadPipeline()">
            </div>
        </div>
        <button class="btn-success" onclick="openOppModal()">+ New Opportunity</button>
    </div>
    
    <div class="funnel-summary" id="funnelSummary">
        <div class="item"><div class="label">Total Deals</div><div class="num" id="totalDeals">0</div></div>
        <div class="item"><div class="label">Pipeline Value</div><div class="num" id="pipelineValue">0</div></div>
        <div class="item"><div class="label">Expected Value</div><div class="num" id="expectedValue">0</div></div>
        <div class="item"><div class="label">Won Business Value</div><div class="num" id="wonBusinessValue">0</div></div>
        <div class="item"><div class="label">Avg Probability</div><div class="num" id="avgProb">0%</div></div>
    </div>
    
    <div class="pipeline-stats" id="pipelineStats"></div>
    <div id="pipelineDisplayInfo" style="font-size:12px;color:#6c757d;margin:0 0 10px 2px;">Loading opportunities...</div>
    
    <div class="pipeline-board" id="pipelineBoard">
        <div style="text-align:center; padding: 40px;">Loading pipeline...</div>
    </div>
</div>

<!-- Opportunity Modal -->
<div class="modal" id="oppModal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 id="oppModalTitle">New Opportunity</h3>
            <button class="close-modal" onclick="closeOppModal()">&times;</button>
        </div>
        <div id="oppSmartButtons" class="opp-smart-buttons" style="display:none; gap:10px; flex-wrap:wrap; padding:12px 0 4px;">
            <a id="oppActivitiesSmartButton" class="btn-secondary" href="#" style="text-decoration:none;">
                Activities <span id="oppActivityCount">0</span>
            </a>
            <a id="oppQuotationRequestsSmartButton" class="btn-secondary" href="#" style="text-decoration:none;">
                Quotation Requests <span id="oppQuotationRequestCount">0</span>
            </a>
            <a id="oppErpQuotationsSmartButton" class="btn-secondary" href="#" style="text-decoration:none;">
                ERP Quotations <span id="oppErpQuotationCount">0</span>
            </a>
        </div>
        <form id="oppForm">
            <input type="hidden" id="oppId" name="id" value="0">
            <div class="form-group">
                <label>Opportunity Name *</label>
                <input type="text" id="opportunity_name" name="opportunity_name" required>
            </div>
            <div class="form-group">
                <label for="opportunity_type">Opportunity Classification</label>
                <select id="opportunity_type" name="opportunity_type">
                    <option value="New Business">New Business</option>
                    <option value="Business Expansion">Business Expansion</option>
                </select>
                <small>Business Expansion classifies this opportunity only; it does not change the customer's category.</small>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>Lead</label>
                    <select id="lead_id" name="lead_id">
                        <option value="">Select Lead</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Stage</label>
                    <select id="pipeline_stage_id" name="pipeline_stage_id">
                        <option value="">Select Stage</option>
                    </select>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>Expected Value</label>
                    <input type="number" id="expected_value" name="expected_value" step="0.01" min="0" value="0">
                </div>
                <div class="form-group">
                    <label>Probability (%)</label>
                    <input type="number" id="probability" name="probability" min="0" max="100" value="50">
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>Expected Close Date</label>
                    <input type="date" id="expected_close_date" name="expected_close_date">
                </div>
                <div class="form-group">
                    <label>Assigned To</label>
                    <select id="assigned_to" name="assigned_to">
                        <option value="">Unassigned</option>
                    </select>
                </div>
            </div>
            <div class="form-group">
                <label>Description</label>
                <textarea id="description" name="description"></textarea>
            </div>
            <div class="form-group">
                <label>Next Step</label>
                <input type="text" id="next_step" name="next_step">
            </div>
            <div style="text-align: right; margin-top: 20px;">
                <button type="button" class="btn-secondary" onclick="closeOppModal()">Cancel</button>
                <button type="submit" class="btn-primary">Save Opportunity</button>
            </div>
        </form>
    </div>
</div>

<script>
<?php echo crm_scope_js(); ?>

let stages = [];
let opportunities = [];

function onScopeChange() {
    setCrmScope(document.getElementById('scopeFilter').value, false);
    loadPipeline();
}

function onPipelinePeriodChange() {
    const period = document.getElementById('pipelinePeriod').value;
    const dateRange = document.getElementById('pipelineCustomDateRange');
    dateRange.classList.toggle('visible', period === 'custom');
    loadPipeline();
}

function getPipelineDateRange(period) {
    if (period === 'all') {
        return { from: '', to: '', label: 'All time' };
    }
    if (period === 'custom') {
        const from = document.getElementById('pipelineFromDate').value;
        const to = document.getElementById('pipelineToDate').value;
        if (from && to && from > to) {
            throw new Error('The From date cannot be after the To date.');
        }
        let label = 'Custom range';
        if (from && to) label += ' (' + from + ' to ' + to + ')';
        else if (from) label += ' (from ' + from + ')';
        else if (to) label += ' (through ' + to + ')';
        return { from: from, to: to, label: label };
    }

    const now = new Date();
    const start = new Date(now.getFullYear(), now.getMonth(), now.getDate());
    const end = new Date(start.getTime());

    if (period === 'week') {
        const day = (start.getDay() + 6) % 7;
        start.setDate(start.getDate() - day);
        end.setDate(start.getDate() + 6);
    } else if (period === 'month') {
        start.setDate(1);
        end.setMonth(start.getMonth() + 1, 0);
    } else if (period === 'year') {
        start.setMonth(0, 1);
        end.setMonth(11, 31);
    }

    function formatDate(date) {
        return date.getFullYear() + '-' +
            String(date.getMonth() + 1).padStart(2, '0') + '-' +
            String(date.getDate()).padStart(2, '0');
    }

    const labels = { day: 'Today', week: 'This week', month: 'This month', year: 'This year' };
    return { from: formatDate(start), to: formatDate(end), label: labels[period] || 'Selected period' };
}

function loadPipeline() {
    const scope = document.getElementById('scopeFilter').value;
    const period = document.getElementById('pipelinePeriod').value;
    let dateRange;
    try {
        dateRange = getPipelineDateRange(period);
    } catch (error) {
        document.getElementById('pipelineDisplayInfo').textContent = error.message;
        return;
    }
    const dateParams = '&from_date=' + encodeURIComponent(dateRange.from) +
        '&to_date=' + encodeURIComponent(dateRange.to);
    const customerId = new URLSearchParams(window.location.search).get('contact_id');
    const customerParams = customerId ? '&contact_id=' + encodeURIComponent(customerId) : '';
    Promise.all([
        fetch('api.php?action=listPipelineStages').then(r => r.json()),
        fetch('api.php?action=listOpportunities&scope=' + encodeURIComponent(scope) + dateParams + customerParams).then(r => r.json()),
        fetch('api.php?action=getPipelineStats&scope=' + encodeURIComponent(scope) + dateParams).then(r => r.json())
    ]).then(([stagesRes, oppsRes, statsRes]) => {
        if (oppsRes.error || statsRes.error) {
            throw new Error(oppsRes.error || statsRes.error);
        }
        stages = stagesRes.data || [];
        opportunities = oppsRes.data || [];

        const returnedCount = opportunities.length;
        const totalCount = Number((statsRes.summary || {}).total_deals || 0);
        document.getElementById('pipelineDisplayInfo').textContent =
            'Showing ' + returnedCount.toLocaleString() + ' opportunities for ' +
            dateRange.label + ' (' + totalCount.toLocaleString() + ' total matching records).';

        window.pipelineWonBusinessValue = Number(statsRes.won_business_value || 0);
        renderFunnelSummary(statsRes.summary || {});
        renderPipelineBoard();
        renderStats(statsRes.data || []);
    }).catch(function(error) {
        console.error('Unable to load opportunity pipeline:', error);
        document.getElementById('pipelineDisplayInfo').textContent =
            'Unable to load opportunities: ' + (error.message || 'Please refresh the page.');
    });
}

function renderFunnelSummary(summary) {
    const totalDeals = Number(summary.total_deals || 0);
    const pipelineValue = Number(summary.pipeline_value || 0);
    const expectedValue = Number(summary.expected_value || 0);
    const avgProb = Math.round(Number(summary.average_probability || 0));

    document.getElementById('totalDeals').textContent = totalDeals.toLocaleString();
    document.getElementById('pipelineValue').textContent = CRM_CURRENCY_SYMBOL + pipelineValue.toLocaleString();
    document.getElementById('expectedValue').textContent = CRM_CURRENCY_SYMBOL + expectedValue.toLocaleString();
    const wonBusinessValue = Number(window.pipelineWonBusinessValue || 0);
    document.getElementById('wonBusinessValue').textContent = CRM_CURRENCY_SYMBOL + wonBusinessValue.toLocaleString();
    document.getElementById('avgProb').textContent = avgProb + '%';
}

function renderStats(stats) {
    const container = document.getElementById('pipelineStats');
    container.innerHTML = stats.map(s => `
        <div class="stat-card">
            <h4>${s.stage_name}</h4>
            <div class="value">${s.opportunity_count || 0} deals</div>
            <div class="value">${CRM_CURRENCY_SYMBOL}${(s.total_value || 0).toLocaleString()}</div>
        </div>
    `).join('');
}

function renderPipelineBoard() {
    const board = document.getElementById('pipelineBoard');
    board.innerHTML = stages.map(stage => {
        const stageOpps = opportunities.filter(o => o.pipeline_stage_id == stage.id);
        return `
        <div class="pipeline-column" data-stage-id="${stage.id}">
            <h3>${stage.stage_name} <span class="count">${stageOpps.length}</span></h3>
            <div class="value">${CRM_CURRENCY_SYMBOL}${stageOpps.reduce((sum, o) => sum + parseFloat(o.expected_value || 0), 0).toLocaleString()}</div>
            <div class="pipeline-cards">
                ${stageOpps.map(opp => `
                    <div class="opp-card" draggable="true" data-id="${opp.id}" data-stage-id="${opp.pipeline_stage_id}" onclick="editOpp(${opp.id})">
                        <button type="button" class="archive-opp" title="Archive opportunity" aria-label="Archive ${opp.opportunity_name}" onclick="event.stopPropagation(); archiveOpportunity(${opp.id}, event);">&times;</button>
                        <div class="name">${opp.opportunity_name}</div>
                        <div class="company">Owner: ${opp.created_by_name || 'Unknown user'}</div>
                        <div class="opp-classification-wrap"><span class="opp-classification ${opp.opportunity_type === 'Business Expansion' ? 'opp-classification-expansion' : 'opp-classification-new'}">${opp.opportunity_type === 'Business Expansion' ? 'Business Expansion' : 'New Business'}</span></div>
                        <div class="value">${CRM_CURRENCY_SYMBOL}${(opp.expected_value || 0).toLocaleString()}</div>
                        <div style="display:flex; justify-content:space-between; margin-top:5px;">
                            <span class="probability">${opp.probability}%</span>
                            <span class="date">${opp.expected_close_date || 'No date'}</span>
                        </div>
                    </div>
                `).join('')}
            </div>
        </div>
    `}).join('');
    
    initOppDragDrop();
}

function initOppDragDrop() {
    const cards = document.querySelectorAll('.opp-card');
    cards.forEach(card => {
        card.addEventListener('dragstart', function(e) {
            e.dataTransfer.setData('text/plain', card.dataset.id);
        });
    });
    
    const columns = document.querySelectorAll('.pipeline-column');
    columns.forEach(col => {
        col.addEventListener('dragover', function(e) { e.preventDefault(); });
        col.addEventListener('drop', function(e) {
            e.preventDefault();
            const oppId = e.dataTransfer.getData('text/plain');
            const newStageId = col.dataset.stageId;
            if (oppId && newStageId) {
                updateOppStage(oppId, newStageId);
            }
        });
    });
}

function archiveOpportunity(id, event) {
    if (event) {
        event.preventDefault();
        event.stopPropagation();
    }
    const opportunity = opportunities.find(function(item) { return Number(item.id) === Number(id); });
    const name = opportunity ? opportunity.opportunity_name : 'this opportunity';
    if (!window.confirm('Archive "' + name + '"? It will be removed from the active pipeline but retained in the database.')) {
        return;
    }

    const fd = new FormData();
    fd.append('action', 'archiveOpportunity');
    fd.append('id', id);
    fetch('api.php', { method: 'POST', body: fd })
    .then(function(r) { return r.json(); })
    .then(function(res) {
        if (res.ok) {
            loadPipeline();
        } else {
            toastError(res.error || 'Unable to archive opportunity');
        }
    })
    .catch(function() {
        toastError('Unable to archive opportunity. Please try again.');
    });
}

function updateOppStage(oppId, stageId) {
    const fd = new FormData();
    fd.append('action', 'updateOpportunityStage');
    fd.append('id', oppId);
    fd.append('stage_id', stageId);
    
    fetch('api.php', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(res => {
        if (res.ok) {
            loadPipeline();
        } else {
            toastError(res.error || 'Error updating opportunity');
        }
    });
}

function loadFormData() {
    fetch('api.php?action=listPipelineStages').then(r => r.json()).then(res => {
        const select = document.getElementById('pipeline_stage_id');
        res.data.forEach(s => {
            const opt = document.createElement('option');
            opt.value = s.id;
            opt.textContent = s.stage_name + ' (' + s.probability + '%)';
            select.appendChild(opt);
        });
    });
    
    fetch('api.php?action=listLeads').then(r => r.json()).then(res => {
        const select = document.getElementById('lead_id');
        if (res.data) {
            res.data.forEach(l => {
                const opt = document.createElement('option');
                opt.value = l.id;
                opt.textContent = l.company_name;
                select.appendChild(opt);
            });
        }
    });
    
    fetch('api.php?action=listUsers').then(r => r.json()).then(res => {
        const select = document.getElementById('assigned_to');
        if (res.data) {
            res.data.forEach(u => {
                const opt = document.createElement('option');
                opt.value = u.id;
                opt.textContent = u.name;
                select.appendChild(opt);
            });
        }
    });
}

function openOppModal(id = 0) {
    document.getElementById('oppSmartButtons').style.display = 'none';
    document.getElementById('oppModal').classList.add('show');
    document.getElementById('oppModalTitle').textContent = id ? 'Edit Opportunity' : 'New Opportunity';
    document.getElementById('oppForm').reset();
    document.getElementById('oppId').value = id;
}

function closeOppModal() {
    document.getElementById('oppModal').classList.remove('show');
}

function editOpp(id) {
    fetch('api.php?action=getOpportunity&id=' + id)
    .then(r => r.json())
    .then(res => {
        if (res.data) {
            const opp = res.data;
            openOppModal(opp.id);
            var smartButtons = document.getElementById('oppSmartButtons');
            var activitiesButton = document.getElementById('oppActivitiesSmartButton');
            document.getElementById('oppActivityCount').textContent = Number(opp.activity_count || 0).toLocaleString();
            activitiesButton.href = 'Communications.php?opportunity_id=' + encodeURIComponent(opp.id);
            document.getElementById('oppQuotationRequestCount').textContent = Number(opp.quotation_request_count || 0).toLocaleString();
            document.getElementById('oppQuotationRequestsSmartButton').href = 'QuotationRequests.php?opportunity_id=' + encodeURIComponent(opp.id);
            document.getElementById('oppErpQuotationCount').textContent = Number(opp.erp_quotation_count || 0).toLocaleString();
            document.getElementById('oppErpQuotationsSmartButton').href = 'QuotationRequests.php?opportunity_id=' + encodeURIComponent(opp.id) + '&linked_only=1';
            smartButtons.style.display = 'flex';
            Object.keys(opp).forEach(k => {
                const el = document.getElementById(k);
                if (el) el.value = opp[k] || '';
            });
        }
    });
}

document.getElementById('oppForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const fd = new FormData(this);
    fd.append('action', 'saveOpportunity');
    fetch('api.php', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(res => {
        if (res.ok) {
            closeOppModal();
            loadPipeline();
        } else {
            toastError(res.error || 'Error saving opportunity');
        }
    });
});

document.addEventListener('DOMContentLoaded', function() {
    loadPipeline();
    loadFormData();
});
</script>

<?php include($PathPrefix . 'includes/footer.inc'); ?>
