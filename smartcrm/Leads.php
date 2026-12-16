<?php
// Lead Management Page
$PageSecurity = 0;
$PathPrefix = './';
$inIframe = true;
$extraCrumb = 'Lead Management';
error_reporting(E_ALL);
include($PathPrefix . 'includes/session.inc');
include($PathPrefix . 'includes/SQL_CommonFunctions.inc');
include($PathPrefix . 'includes/crm_scope.php');

$Title = _('Lead Management');
include($PathPrefix . 'includes/header.inc');

// Handle expired API sessions consistently across SmartCRM pages.
echo '<script src="javascripts/crm-session.js"></script>';
echo '<link rel="stylesheet" href="odoo-crm.css">';

unset($extraCrumb);

$LeadStatusArray = array('new', 'contacted', 'qualified', 'quotation', 'negotiation', 'converted', 'lost');
$LeadSourceArray = array('Website', 'Referral', 'Google', 'Facebook', 'LinkedIn', 'Trade Show', 'Cold Call', 'Email Campaign', 'Walk-in', 'Other');
?>
<link rel="stylesheet" href="kanban.css">
<style>
.crm-container { padding: 20px; max-width: 1400px; margin: 0 auto; }
.crm-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 10px; }
.crm-header h2 { margin: 0; color: #2c3e50; }
.crm-filters { display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 20px; align-items: center; }
.crm-filters select, .crm-filters input { padding: 8px 12px; border: 1px solid #ddd; border-radius: 4px; }
.crm-filters button { padding: 8px 16px; border: none; border-radius: 4px; cursor: pointer; }
.btn-primary { background: #3498db; color: white; }
.btn-success { background: #27ae60; color: white; }
.btn-danger { background: #e74c3c; color: white; }
.btn-secondary { background: #95a5a6; color: white; }
.leads-table { width: 100%; border-collapse: collapse; background: white; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
.leads-table th, .leads-table td { padding: 12px; text-align: left; border-bottom: 1px solid #eee; }
.leads-table th { background: #f8f9fa; font-weight: 600; color: #2c3e50; }
.leads-table tr:hover { background: #f8f9fa; }
.status-badge { padding: 4px 10px; border-radius: 12px; font-size: 12px; font-weight: 500; }
.status-new { background: #e9ecef; color: #6c757d; }
.status-contacted { background: #e7f1ff; color: #0d6efd; }
.status-qualified { background: #e8e0ff; color: #6610f2; }
.status-quotation { background: #f0e8ff; color: #6f42c1; }
.status-negotiation { background: #ffe8f0; color: #d63384; }
.status-converted { background: #d4edda; color: #198754; }
.status-lost { background: #f8d7da; color: #dc3545; }
.modal { display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); }
.modal.show { display: flex; align-items: center; justify-content: center; }
.modal-content { background: white; padding: 30px; border-radius: 8px; width: 90%; max-width: 600px; max-height: 90vh; overflow-y: auto; }
#importModal .modal-content { width: 96vw; max-width: 1500px; max-height: 94vh; padding: 26px 30px; }
#importModal .import-mapping-table { min-width: 900px; }
#importModal .import-mapping-table th, #importModal .import-mapping-table td { padding: 10px 12px; }
#importModal .import-mapping-table td:nth-child(1) { min-width: 180px; }
#importModal .import-mapping-table td:nth-child(2) { min-width: 300px; max-width: 520px; overflow-wrap: anywhere; }
#importModal .import-mapping-table td:nth-child(3) { min-width: 260px; }
#importModal #importValueMappings { grid-template-columns: repeat(2, minmax(0, 1fr)); align-items: start; }
#importModal #importValueMappings .form-group { min-width: 0; padding: 14px; border: 1px solid #e5e7eb; border-radius: 6px; }
@media (max-width: 900px) { #importModal .modal-content { width: 98vw; padding: 16px; } #importModal #importValueMappings { grid-template-columns: 1fr; } }
.modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; border-bottom: 1px solid #eee; padding-bottom: 10px; }
.modal-header h3 { margin: 0; }
.close-modal { background: none; border: none; font-size: 24px; cursor: pointer; }
.form-group { margin-bottom: 15px; }
.form-group label { display: block; margin-bottom: 5px; font-weight: 500; color: #2c3e50; }
.form-group input, .form-group select, .form-group textarea { width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 4px; }
.form-group textarea { min-height: 80px; resize: vertical; }
.form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
.action-btns { display: flex; gap: 5px; }
.action-btns button { padding: 6px 10px; font-size: 12px; }
.search-box { padding: 8px 12px; border: 1px solid #ddd; border-radius: 4px; width: 250px; }
</style>

<div class="crm-container">
    <div class="crm-header">
        <h2><?php echo _('Lead Management'); ?></h2>
        <div style="display: flex; gap: 10px;">
            <button class="btn-primary" onclick="openImportModal()">Import from Excel</button>
            <button class="btn-success" onclick="openLeadModal()">+ New Lead</button>
        </div>
    </div>
    
    <div class="crm-filters">
        <input type="text" id="leadSearch" class="search-box" placeholder="Search leads..." onkeyup="loadLeads(true)">
        <select id="statusFilter" onchange="loadLeads(true)">
            <option value="">All Statuses</option>
            <?php foreach($LeadStatusArray as $s): ?>
            <option value="<?php echo $s; ?>"><?php echo ucfirst($s); ?></option>
            <?php endforeach; ?>
        </select>
        <select id="sourceFilter" onchange="loadLeads()">
            <option value="">All Sources</option>
            <?php foreach($LeadSourceArray as $s): ?>
            <option value="<?php echo $s; ?>"><?php echo $s; ?></option>
            <?php endforeach; ?>
        </select>
        <select id="assignedFilter" onchange="onScopeChange()">
            <?php echo crm_scope_options('My Leads', 'All Sales Reps'); ?>
        </select>
        <button class="btn-primary" onclick="loadLeads()">Search</button>
    </div>
    
    <table class="leads-table" id="leadsTable">
        <thead>
            <tr>
                <th>Company</th>
                <th>Contact</th>
                <th>Email</th>
                <th>Phone</th>
                <th>ERP Account</th>
                <th>Sector</th>
                <th>Source</th>
                <th>Status</th>
                <th>Assigned To</th>
                <th>Score</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody id="leadsBody">
            <tr><td colspan="11" style="text-align:center;">Loading leads...</td></tr>
        </tbody>
    </table>
    <div id="leadsPagination" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-top:14px;">
        <div style="display:flex;align-items:center;gap:8px;">
            <label for="leadsPerPage">Rows per page</label>
            <select id="leadsPerPage" onchange="changeLeadsPerPage()" style="padding:6px 8px;border:1px solid #ddd;border-radius:4px;">
                <option value="25">25</option>
                <option value="50" selected>50</option>
                <option value="100">100</option>
                <option value="200">200</option>
            </select>
            <span id="leadsPageSummary" aria-live="polite">Loading...</span>
        </div>
        <div id="leadsPageButtons" style="display:flex;align-items:center;gap:5px;flex-wrap:wrap;"></div>
    </div>
</div>

<!-- Lead Modal -->
<div class="modal" id="leadModal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 id="leadModalTitle">New Lead</h3>
            <button class="close-modal" onclick="closeLeadModal()">&times;</button>
        </div>
        <form id="leadForm">
            <input type="hidden" id="leadId" name="id" value="0">
            <div class="form-row">
                <div class="form-group">
                    <label><?php echo _('Company Name'); ?> *</label>
                    <input type="text" id="company_name" name="company_name" required>
                </div>
                <div class="form-group">
                    <label><?php echo _('Contact Name'); ?></label>
                    <input type="text" id="contact_name" name="contact_name">
                </div>
            </div>
            <div class="form-group">
                <label><?php echo _('Existing ERP Customer Account'); ?></label>
                <input type="search" id="debtorSearch" autocomplete="off"
                       placeholder="<?php echo _('Search by ERP account code, customer or company'); ?>"
                       oninput="searchDebtorAccounts()">
                <select id="debtor_pkey" name="debtor_pkey" onchange="updateDebtorSearchLabel()">
                    <option value="">Not linked to an ERP account</option>
                </select>
                <small><?php echo _('Leave this empty for a prospective lead. Link an account when the customer already exists in SmartERPLIMS.'); ?></small>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label><?php echo _('Email'); ?></label>
                    <input type="email" id="email" name="email">
                </div>
                <div class="form-group">
                    <label><?php echo _('Phone'); ?></label>
                    <input type="text" id="phone" name="phone">
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label><?php echo _('Mobile'); ?></label>
                    <input type="text" id="mobile" name="mobile">
                </div>
                <div class="form-group">
                    <label><?php echo _('Website'); ?></label>
                    <input type="text" id="website" name="website">
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label><?php echo _('Sector'); ?></label>
                    <select id="sector_id" name="sector_id"><option value="">Select Sector</option></select>
                </div>
                <div class="form-group">
                    <label><?php echo _('Source'); ?></label>
                    <select id="source" name="source">
                        <option value="">Select Source</option>
                        <?php foreach($LeadSourceArray as $s): ?>
                        <option value="<?php echo $s; ?>"><?php echo $s; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label><?php echo _('Status'); ?></label>
                    <select id="status" name="status">
                        <?php foreach($LeadStatusArray as $s): ?>
                        <option value="<?php echo $s; ?>"><?php echo ucfirst($s); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label><?php echo _('Lead Score'); ?></label>
                    <input type="number" id="lead_score" name="lead_score" min="0" max="100" value="0">
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label><?php echo _('Assigned To'); ?></label>
                    <select id="assigned_to" name="assigned_to">
                        <option value="">Unassigned</option>
                    </select>
                </div>
                <div class="form-group">
                    <label><?php echo _('Next Follow-up'); ?></label>
                    <input type="date" id="next_followup" name="next_followup">
                </div>
            </div>
            <div class="form-group">
                <label><?php echo _('Address'); ?></label>
                <textarea id="address" name="address"></textarea>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label><?php echo _('City'); ?></label>
                    <input type="text" id="city" name="city">
                </div>
                <div class="form-group">
                    <label><?php echo _('Country'); ?></label>
                    <input type="text" id="country" name="country">
                </div>
            </div>
            <div class="form-group">
                <label><?php echo _('PIN/VAT'); ?></label>
                <input type="text" id="pin_vat" name="pin_vat">
            </div>
            <div class="form-group">
                <label><?php echo _('Notes'); ?></label>
                <textarea id="notes" name="notes"></textarea>
            </div>
            <div style="text-align: right; margin-top: 20px;">
                <button type="button" class="btn-secondary" onclick="closeLeadModal()">Cancel</button>
                <button type="submit" class="btn-primary">Save Lead</button>
            </div>
        </form>
    </div>
</div>

<!-- Import Leads Modal -->
<div class="modal" id="importModal">
    <div class="modal-content import-modal-content">
        <div class="modal-header">
            <h3>Import Leads from Excel</h3>
            <button class="close-modal" onclick="closeImportModal()">&times;</button>
        </div>
        <div class="import-steps" style="display:flex;gap:12px;margin-bottom:18px;">
            <div id="importStep1" class="status-badge status-contacted">1. Upload</div>
            <div id="importStep2" class="status-badge status-new">2. Map columns and values</div>
            <div id="importStep3" class="status-badge status-new">3. Preview and confirm</div>
        </div>
        <div id="importUploadStage">
            <div class="form-group">
                <label>Excel File (.xlsx, .xls) *</label>
                <input type="file" id="importFile" accept=".xlsx,.xls">
                <small style="color:#666;">Upload a workbook with a header row. Company Name is required. User and Sector values are mapped in the next step.</small>
            </div>
            <button type="button" class="btn-secondary" onclick="downloadImportTemplate()">Download Template</button>
            <div style="text-align:right;margin-top:20px;">
                <button type="button" class="btn-primary" id="uploadLeadWorkbook">Upload and inspect</button>
            </div>
        </div>
        <div id="importMappingStage" style="display:none;">
            <p id="importWorkbookSummary"></p>
            <h4>Map spreadsheet columns</h4>
            <div style="overflow-x:auto;">
                <table class="leads-table import-mapping-table">
                    <thead><tr><th>Excel column</th><th>Sample values</th><th>CRM field</th></tr></thead>
                    <tbody id="importColumnMappings"></tbody>
                </table>
            </div>
            <div id="importValueMappings" class="form-row" style="margin-top:18px;"></div>
            <div style="display:flex;justify-content:space-between;margin-top:20px;">
                <button type="button" class="btn-secondary" onclick="resetLeadImport()">Back</button>
                <button type="button" class="btn-primary" id="previewLeadWorkbook">Validate and preview</button>
            </div>
        </div>
        <div id="importPreviewStage" style="display:none;">
            <div id="importPreviewSummary"></div>
            <ul id="importValidationErrors" style="color:#b02a37;margin-top:10px;"></ul>
            <div style="overflow-x:auto;margin-top:12px;">
                <table class="leads-table">
                    <thead><tr><th>Excel row</th><th>Company</th><th>Sector</th><th>Assigned To</th><th>Created_User</th><th>Validation</th></tr></thead>
                    <tbody id="importPreviewRows"></tbody>
                </table>
            </div>
            <div style="display:flex;justify-content:space-between;margin-top:20px;">
                <button type="button" class="btn-secondary" id="backToLeadMapping">Back to mapping</button>
                <button type="button" class="btn-primary" id="confirmLeadWorkbook" disabled>Confirm and import</button>
            </div>
            <p id="importConfirmMessage" style="margin-top:10px;color:#666;"></p>
        </div>
        <div id="importProgress" style="display:none;margin-top:15px;">
            <p id="importProgressText" role="status" aria-live="polite"></p>
        </div>
    </div>
</div>

<script>
<?php echo crm_scope_js(); ?>

function onScopeChange() {
    setCrmScope(document.getElementById('assignedFilter').value, false);
    loadLeads(true);
}

let leadsCurrentPage = 1;

function changeLeadsPage(page) {
    leadsCurrentPage = Math.max(1, parseInt(page, 10) || 1);
    loadLeads();
}

function changeLeadsPerPage() {
    leadsCurrentPage = 1;
    loadLeads();
}

function renderLeadsPagination(pagination) {
    const summary = document.getElementById('leadsPageSummary');
    const buttons = document.getElementById('leadsPageButtons');
    const totalPages = pagination.total_pages || 1;
    summary.textContent = 'Showing ' + pagination.from + '–' + pagination.to + ' of ' + pagination.total + ' leads';
    buttons.innerHTML = '';

    function addButton(label, page, disabled, active) {
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = label;
        button.disabled = disabled;
        button.className = active ? 'btn-primary' : 'btn-secondary';
        button.style.padding = '6px 10px';
        button.style.opacity = disabled ? '0.5' : '1';
        if (!disabled && !active) button.addEventListener('click', function(){ changeLeadsPage(page); });
        buttons.appendChild(button);
    }

    addButton('Previous', pagination.page - 1, pagination.page <= 1, false);
    let start = Math.max(1, pagination.page - 2);
    let end = Math.min(totalPages, pagination.page + 2);
    if (start > 1) {
        addButton('1', 1, false, pagination.page === 1);
        if (start > 2) {
            const dots = document.createElement('span'); dots.textContent = '…'; dots.style.padding = '0 4px'; buttons.appendChild(dots);
        }
    }
    for (let p = start; p <= end; p++) addButton(String(p), p, false, p === pagination.page);
    if (end < totalPages) {
        if (end < totalPages - 1) {
            const dots = document.createElement('span'); dots.textContent = '…'; dots.style.padding = '0 4px'; buttons.appendChild(dots);
        }
        addButton(String(totalPages), totalPages, false, pagination.page === totalPages);
    }
    addButton('Next', pagination.page + 1, pagination.page >= totalPages, false);
}

function loadLeads(resetPage) {
    if (resetPage === true) leadsCurrentPage = 1;
    const search = document.getElementById('leadSearch').value;
    const status = document.getElementById('statusFilter').value;
    const source = document.getElementById('sourceFilter').value;
    const assigned = document.getElementById('assignedFilter').value;
    const perPage = document.getElementById('leadsPerPage').value;

    const params = new URLSearchParams({
        action: 'listLeads',
        scope: assigned,
        search: search,
        status: status,
        source: source,
        page: String(leadsCurrentPage),
        per_page: perPage
    });
    fetch('api.php?' + params.toString())
    .then(r => r.json())
    .then(res => {
        const tbody = document.getElementById('leadsBody');
        if (!res.data || res.data.length === 0) {
            tbody.innerHTML = '<tr><td colspan="11" style="text-align:center;">No leads found</td></tr>';
        } else {
            tbody.innerHTML = res.data.map(lead => `
                <tr>
                    <td><strong>${lead.company_name || '-'}</strong></td>
                    <td>${lead.contact_name || '-'}</td>
                    <td>${lead.email || '-'}</td>
                    <td>${lead.phone || '-'}</td>
                    <td>${lead.debtor_itemcode || (lead.debtor_pkey ? 'Linked' : '-')}</td>
                    <td>${lead.sector_name || '-'}</td>
                    <td>${lead.source || '-'}</td>
                    <td><span class="status-badge status-${lead.status}">${lead.status || 'new'}</span></td>
                    <td>${lead.assigned_to_name || 'Unassigned'}</td>
                    <td>${lead.lead_score || 0}</td>
                    <td class="action-btns">
                        <button class="btn-primary" onclick="editLead(${lead.id})">Edit</button>
                        <button class="btn-success" onclick="convertLeadBtn(${lead.id}, '${lead.company_name || ''}', '${lead.contact_name || ''}')">Convert</button>
                        <button class="btn-secondary" onclick="viewLead(${lead.id})">View</button>
                    </td>
                </tr>
            `).join('');
        }
        if (res.pagination) {
            leadsCurrentPage = res.pagination.page;
            document.getElementById('leadsPerPage').value = String(res.pagination.per_page);
            renderLeadsPagination(res.pagination);
        }
    })
    .catch(error => {
        document.getElementById('leadsBody').innerHTML = '<tr><td colspan="11" style="text-align:center;">Unable to load leads. Please try again.</td></tr>';
        document.getElementById('leadsPageSummary').textContent = 'Lead list unavailable';
        document.getElementById('leadsPageButtons').innerHTML = '';
    });
}

let debtorSearchTimer = null;

function searchDebtorAccounts() {
    const query = document.getElementById('debtorSearch').value.trim();
    const select = document.getElementById('debtor_pkey');
    if (debtorSearchTimer) clearTimeout(debtorSearchTimer);
    if (query.length < 2) return;

    debtorSearchTimer = setTimeout(function() {
        fetch('api.php?action=searchDebtors&query=' + encodeURIComponent(query))
        .then(r => r.json())
        .then(res => {
            if (!res.data) return;
            const selected = select.value;
            const selectedText = selected && select.options[select.selectedIndex]
                ? select.options[select.selectedIndex].textContent : '';
            select.innerHTML = '<option value="">Not linked to an ERP account</option>';
            if (selected) {
                const current = document.createElement('option');
                current.value = selected;
                current.textContent = selectedText;
                select.appendChild(current);
            }
            res.data.forEach(function(debtor) {
                if (String(debtor.pkey) === String(selected)) return;
                const option = document.createElement('option');
                option.value = debtor.pkey;
                const account = debtor.itemcode ? debtor.itemcode + ' — ' : '';
                const company = debtor.company && debtor.company !== debtor.customer ? ' (' + debtor.company + ')' : '';
                option.textContent = account + (debtor.customer || debtor.company || 'Unnamed customer') + company + (debtor.inactive ? ' [Inactive]' : '');
                select.appendChild(option);
            });
            if (selected) select.value = selected;
        })
        .catch(function() {});
    }, 250);
}

function updateDebtorSearchLabel() {
    const select = document.getElementById('debtor_pkey');
    const option = select.options[select.selectedIndex];
    if (option && select.value) {
        document.getElementById('debtorSearch').value = option.textContent;
    } else {
        document.getElementById('debtorSearch').value = '';
    }
}

function setLeadDebtorAccount(lead) {
    const select = document.getElementById('debtor_pkey');
    const search = document.getElementById('debtorSearch');
    select.innerHTML = '<option value="">Not linked to an ERP account</option>';
    if (lead && lead.debtor_pkey) {
        const option = document.createElement('option');
        option.value = String(lead.debtor_pkey);
        const account = lead.debtor_itemcode ? lead.debtor_itemcode + ' — ' : '';
        option.textContent = account + (lead.debtor_customer || lead.debtor_company || 'Linked ERP customer');
        select.appendChild(option);
        select.value = String(lead.debtor_pkey);
        search.value = option.textContent;
    } else {
        search.value = '';
    }
}

function loadSectors(selectedId) {
    fetch('api.php?action=listSectors')
    .then(r => r.json())
    .then(res => {
        const select = document.getElementById('sector_id');
        if (!select || !res.data) return;
        const current = selectedId || select.value;
        select.innerHTML = '<option value="">Select Sector</option>';
        res.data.forEach(sector => {
            const option = document.createElement('option');
            option.value = sector.id;
            option.textContent = sector.sector_name;
            select.appendChild(option);
        });
        select.value = current;
    });
}

function loadUsers() {
    fetch('api.php?action=listUsers')
    .then(r => r.json())
    .then(res => {
        if (res.data) {
            const select = document.getElementById('assigned_to');
            res.data.forEach(u => {
                const opt = document.createElement('option');
                opt.value = u.id;
                opt.textContent = u.name;
                select.appendChild(opt);
            });
        }
    });
}

function openLeadModal(id = 0) {
    document.getElementById('leadModal').classList.add('show');
    document.getElementById('leadModalTitle').textContent = id ? 'Edit Lead' : 'New Lead';
    document.getElementById('leadForm').reset();
    document.getElementById('leadId').value = id;
    setLeadDebtorAccount(null);
    loadSectors();
}

function closeLeadModal() {
    document.getElementById('leadModal').classList.remove('show');
}

function editLead(id) {
    fetch('api.php?action=getLead&id=' + id)
    .then(r => r.json())
    .then(res => {
        if (res.data) {
            const lead = res.data;
            openLeadModal(lead.id);
            loadSectors(lead.sector_id);
            Object.keys(lead).forEach(k => {
                const el = document.getElementById(k);
                if (el && k !== 'debtor_pkey') el.value = lead[k] || '';
            });
            setLeadDebtorAccount(lead);
        }
    });
}

function viewLead(id) {
    window.location.href = 'lead_details.php?id=' + id;
}

function deleteLead(id) {
    if (!confirm('Are you sure you want to delete this lead?')) return;
    const fd = new FormData();
    fd.append('action', 'deleteLead');
    fd.append('id', id);
    fetch('api.php', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(res => {
        if (res.ok) loadLeads();
    });
}

document.getElementById('leadForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const fd = new FormData(this);
    fd.append('action', 'saveLead');
    fetch('api.php', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(res => {
        if (res.ok) {
            closeLeadModal();
            loadLeads();
            toastSuccess('Lead saved successfully');
            
            if (document.getElementById('leadId').value === '0') {
                const company = document.getElementById('company_name').value;
                const contact = document.getElementById('contact_name').value;
                if (confirm('Lead created! Would you like to convert it to an Opportunity in the Pipeline?')) {
                    convertLeadToOpportunity(res.id || 0, company, contact);
                }
            }
        } else {
            toastError(res.error || 'Error saving lead');
        }
    });
});

function convertLeadBtn(leadId, companyName, contactName) {
    if (!leadId) {
        toastError('Invalid lead');
        return;
    }
    convertLeadToOpportunity(leadId, companyName, contactName);
}

function convertLeadToOpportunity(leadId, companyName, contactName) {
    if (!leadId || leadId === 0) {
        toastError('Invalid lead ID');
        return;
    }
    
    const opportunity_name = companyName || 'New Opportunity';
    const fd = new FormData();
    fd.append('action', 'saveOpportunity');
    fd.append('opportunity_name', opportunity_name);
    fd.append('lead_id', leadId);
    fd.append('company_name', companyName);
    fd.append('contact_name', contactName);
    fd.append('pipeline_stage_id', '1');
    fd.append('expected_value', '0');
    fd.append('probability', '10');
    
    fetch('api.php', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(res => {
        if (res.ok) {
            toastSuccess('Lead converted to Opportunity!');
            window.location.href = 'Opportunities.php';
        } else {
            toastError(res.error || 'Error converting lead');
        }
    })
    .catch(err => {
        toastError('Network error: ' + err.message);
    });
}

// ===== IMPORT FUNCTIONS =====
function openImportModal() {
    resetLeadImport();
    document.getElementById('importModal').classList.add('show');
}

function closeImportModal() {
    document.getElementById('importModal').classList.remove('show');
}

function downloadImportTemplate() {
    // Generate a real XLSX workbook so Excel preserves phone numbers as text.
    window.location.href = 'api.php?action=downloadLeadImportTemplate';
}

let leadImportState = null;
const leadImportFields = [
    ['ignore', 'Do not import'],
    ['company_name', 'Company Name *'], ['contact_name', 'Contact Name'],
    ['email', 'Email'], ['phone', 'Phone'],
    ['website', 'Website'], ['location', 'Location / Address'], ['city', 'City'], ['country', 'Country'], ['sector', 'Sector'], ['assigned_to', 'Assigned To (CRM User)'], ['created_by', 'Created_User (CRM User)'],
    ['source', 'Source'], ['source_details', 'Source Details'], ['status', 'Status'],
    ['lead_score', 'Lead Score'], ['notes', 'Notes'], ['pin_vat', 'PIN / VAT'], ['next_followup', 'Next Follow-up']
];
function closeImportModal() {
    document.getElementById('importModal').classList.remove('show');
    if (leadImportState && leadImportState.token) {
        const fd = new FormData(); fd.append('action', 'cancelLeadImport'); fd.append('import_token', leadImportState.token);
        fetch('api.php', {method:'POST', body:fd}).catch(function(){});
    }
    leadImportState = null;
}
function downloadImportTemplate() {
    window.location.href = 'api.php?action=downloadLeadImportTemplate';
}
function resetLeadImport() {
    if (leadImportState && leadImportState.token) {
        const fd = new FormData(); fd.append('action','cancelLeadImport'); fd.append('import_token',leadImportState.token);
        fetch('api.php',{method:'POST',body:fd}).catch(function(){});
    }
    leadImportState = null;
    document.getElementById('importFile').value = '';
    document.getElementById('importUploadStage').style.display = 'block';
    document.getElementById('importMappingStage').style.display = 'none';
    document.getElementById('importPreviewStage').style.display = 'none';
    document.getElementById('importProgress').style.display = 'none';
    setImportStep(1);
}
function setImportStep(step) {
    [1,2,3].forEach(function(n) {
        const el = document.getElementById('importStep'+n);
        el.className = 'status-badge ' + (n === step ? 'status-contacted' : (n < step ? 'status-converted' : 'status-new'));
    });
}
function leadImportPost(action, data) {
    const fd = new FormData();
    fd.append('action', action);
    Object.keys(data || {}).forEach(function(key) {
        fd.append(key, typeof data[key] === 'string' ? data[key] : JSON.stringify(data[key]));
    });
    return fetch('api.php', {method:'POST',body:fd}).then(function(response) {
        return response.json().then(function(json) {
            if (!response.ok || json.ok === false) throw new Error(json.error || 'The import request could not be completed.');
            return json;
        });
    });
}
function selectedLeadColumnMap() {
    const map = {};
    document.querySelectorAll('.lead-import-column').forEach(function(select) {
        if (select.value !== 'ignore') map[select.dataset.index] = select.value;
    });
    return map;
}
function selectedLeadValueMaps() {
    const users = {}, sectors = {};
    document.querySelectorAll('.lead-import-user-map').forEach(function(select) {
        users[select.dataset.value] = select.value;
    });
    document.querySelectorAll('.lead-import-sector-map').forEach(function(select) {
        sectors[select.dataset.value] = select.value;
    });
    return {users:users,sectors:sectors};
}
function renderLeadValueMappings() {
    const host = document.getElementById('importValueMappings');
    const map = selectedLeadColumnMap();
    let html = '';
    const userColumns = Object.keys(map).filter(function(k){return map[k] === 'assigned_to' || map[k] === 'created_by';});
    const sectorColumn = Object.keys(map).find(function(k){return map[k] === 'sector';});
    userColumns.forEach(function(columnIndex) {
        const fieldName = map[columnIndex];
        const fieldLabel = fieldName === 'created_by' ? 'Created_User' : 'Assigned To';
        html += '<div class="form-group"><label>Map spreadsheet '+fieldLabel+' values to CRM users</label>';
        (leadImportState.column_values[columnIndex] || []).forEach(function(value) {
            html += '<div style="display:grid;grid-template-columns:minmax(0,1fr) minmax(180px,1fr);gap:10px;margin:8px 0;align-items:center;"><span>'+escapeImportHtml(value)+'</span><select class="lead-import-user-map" data-value="'+escapeImportAttr(value)+'"><option value="">Use importing user / leave unassigned</option>';
            leadImportState.users.forEach(function(user) {
                html += '<option value="'+escapeImportAttr(user.id)+'"'+(String((leadImportState.suggested_user_map || {})[value] || '') === String(user.id) ? ' selected' : '')+'>'+escapeImportHtml(user.name)+' ('+escapeImportHtml(user.id)+')</option>';
            });
            html += '</select></div>';
        });
        html += '<small>'+(fieldName === 'created_by' ? 'Blank values are attributed to the user performing this import. Mapped values preserve the source creator.' : 'Blank values remain unassigned. Every non-blank value must be mapped.')+'</small></div>';
    });
    if (sectorColumn !== undefined) {
        html += '<div class="form-group"><label>Map spreadsheet Sector values to configured Sectors</label>';
        (leadImportState.column_values[sectorColumn] || []).forEach(function(value) {
            html += '<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin:6px 0;align-items:center;"><span>'+escapeImportHtml(value)+'</span><select class="lead-import-sector-map" data-value="'+escapeImportAttr(value)+'"><option value="">Select Sector</option>';
            leadImportState.sectors.forEach(function(sector) {
                html += '<option value="'+sector.id+'"'+(String((leadImportState.suggested_sector_map || {})[value] || '') === String(sector.id) ? ' selected' : '')+'>'+escapeImportHtml(sector.name)+'</option>';
            });
            html += '</select></div>';
        });
        html += '<small>Blank values remain without a Sector. Unrecognised values must be mapped; the import will not create new Sectors.</small></div>';
    }
    host.innerHTML = html || '<p>No user or Sector mapping is needed for the selected columns.</p>';
}
function escapeImportHtml(value) {
    return String(value).replace(/[&<>"']/g,function(ch){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[ch];});
}
function escapeImportAttr(value) { return escapeImportHtml(value); }
function renderLeadColumnMappings() {
    const body = document.getElementById('importColumnMappings');
    body.innerHTML = '';
    leadImportState.headers.forEach(function(header,index) {
        const sample = (leadImportState.column_values[index] || []).slice(0,3).join(', ');
        const tr = document.createElement('tr');
        const td1 = document.createElement('td'); td1.textContent = header;
        const td2 = document.createElement('td'); td2.textContent = sample;
        const td3 = document.createElement('td');
        const select = document.createElement('select'); select.className='lead-import-column'; select.dataset.index=index;
        leadImportFields.forEach(function(field) {
            const option=document.createElement('option'); option.value=field[0]; option.textContent=field[1];
            if (leadImportState.suggested_column_map[index] === field[0]) option.selected=true;
            select.appendChild(option);
        });
        select.addEventListener('change',renderLeadValueMappings);
        td3.appendChild(select); tr.appendChild(td1);tr.appendChild(td2);tr.appendChild(td3);body.appendChild(tr);
    });
    renderLeadValueMappings();
}
document.addEventListener('DOMContentLoaded', function() {
    loadLeads();
    loadUsers();
    loadSectors();
    document.getElementById('uploadLeadWorkbook').addEventListener('click', function() {
        const input=document.getElementById('importFile');
        if (!input.files.length) { toastError('Please select an Excel file.'); return; }
        const fd=new FormData(); fd.append('action','importLeads'); fd.append('importFile',input.files[0]);
        document.getElementById('importProgress').style.display='block';
        document.getElementById('importProgressText').textContent='Uploading and inspecting workbook...';
        fetch('api.php',{method:'POST',body:fd}).then(r=>r.json()).then(function(res) {
            if (!res.ok) throw new Error(res.error || 'Upload failed.');
            leadImportState=res;
            document.getElementById('importWorkbookSummary').textContent=res.row_count+' data rows detected. Map the spreadsheet columns, then map any user and Sector values.';
            renderLeadColumnMappings();
            document.getElementById('importUploadStage').style.display='none';
            document.getElementById('importMappingStage').style.display='block';
            document.getElementById('importPreviewStage').style.display='none';
            document.getElementById('importProgress').style.display='none';
            setImportStep(2);
        }).catch(function(error) {
            document.getElementById('importProgressText').textContent=error.message;
            toastError(error.message);
        });
    });
    document.getElementById('previewLeadWorkbook').addEventListener('click', function() {
        if (!leadImportState) return;
        const maps=selectedLeadValueMaps();
        const payload={import_token:leadImportState.import_token,column_map:selectedLeadColumnMap(),user_map:maps.users,sector_map:maps.sectors};
        document.getElementById('importProgress').style.display='block';
        document.getElementById('importProgressText').textContent='Validating rows...';
        leadImportPost('previewLeadImport',payload).then(function(res) {
            document.getElementById('importPreviewSummary').textContent=res.valid_rows+' valid rows; '+res.invalid_rows+' rows need correction (of '+res.total_rows+').';
            const body=document.getElementById('importPreviewRows'); body.innerHTML='';
            res.preview.forEach(function(row) {
                const tr=document.createElement('tr');
                [row.row,row.company,row.sector,row.assigned_to,row.created_by,row.errors.join('; ') || 'Ready'].forEach(function(value) {
                    const td=document.createElement('td'); td.textContent=value; tr.appendChild(td);
                });
                body.appendChild(tr);
            });
            const errorList=document.getElementById('importValidationErrors'); errorList.innerHTML='';
            (res.errors || []).slice(0,100).forEach(function(item) {
                const li=document.createElement('li'); li.textContent='Excel row '+item.row+': '+item.errors.join('; '); errorList.appendChild(li);
            });
            if ((res.errors || []).length > 100) {
                const li=document.createElement('li'); li.textContent='Showing the first 100 validation errors.'; errorList.appendChild(li);
            }
            document.getElementById('confirmLeadWorkbook').disabled = res.invalid_rows > 0 || res.valid_rows === 0;
            document.getElementById('importConfirmMessage').textContent = res.invalid_rows > 0 ? 'No records will be imported while validation errors remain. Correct the workbook and upload it again.' : 'Review the preview. Nothing has been saved yet.';
            document.getElementById('importMappingStage').style.display='none';
            document.getElementById('importPreviewStage').style.display='block';
            document.getElementById('importProgress').style.display='none';
            setImportStep(3);
        }).catch(function(error) {
            document.getElementById('importProgressText').textContent=error.message;
            toastError(error.message);
        });
    });
    document.getElementById('backToLeadMapping').addEventListener('click',function(){
        document.getElementById('importPreviewStage').style.display='none';
        document.getElementById('importMappingStage').style.display='block';
        setImportStep(2);
    });
    document.getElementById('confirmLeadWorkbook').addEventListener('click',function(){
        if (!leadImportState) return;
        const maps=selectedLeadValueMaps();
        const payload={import_token:leadImportState.import_token,column_map:selectedLeadColumnMap(),user_map:maps.users,sector_map:maps.sectors};
        this.disabled=true;
        document.getElementById('importProgress').style.display='block';
        document.getElementById('importProgressText').textContent='Importing validated leads...';
        leadImportPost('confirmLeadImport',payload).then(function(res) {
            document.getElementById('importProgressText').textContent=res.imported+' leads imported; '+res.failed+' failed.';
            if (res.failed) toastError('Import completed with '+res.failed+' failed rows. Review the returned row errors.');
            else toastSuccess('Successfully imported '+res.imported+' leads.');
            leadImportState=null;
            loadLeads();
            setTimeout(function(){closeImportModal();},1200);
        }).catch(function(error) {
            document.getElementById('importProgressText').textContent=error.message;
            toastError(error.message);
            document.getElementById('confirmLeadWorkbook').disabled=false;
        });
    });
});

</script>

<?php include($PathPrefix . 'includes/footer.inc'); ?>
