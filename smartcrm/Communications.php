<?php
// Communications Log Page
$PageSecurity = 0;
$PathPrefix = './';
$inIframe = true;
$extraCrumb = 'Communications';
error_reporting(E_ALL);
include($PathPrefix . 'includes/session.inc');
include($PathPrefix . 'includes/SQL_CommonFunctions.inc');

$Title = _('Communications');
include($PathPrefix . 'includes/header.inc');

// Handle expired API sessions consistently across SmartCRM pages.
echo '<script src="javascripts/crm-session.js"></script>';
echo '<link rel="stylesheet" href="odoo-crm.css">';

unset($extraCrumb);
?>
<link rel="stylesheet" href="kanban.css">
<style>
.crm-container { padding: 20px; max-width: 1400px; margin: 0 auto; }
.crm-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 10px; }
.crm-header h2 { margin: 0; color: #2c3e50; }
.comm-filters { display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 20px; align-items: center; }
.comm-filters select, .comm-filters input { padding: 8px 12px; border: 1px solid #ddd; border-radius: 4px; }
.comm-timeline { position: relative; padding-left: 30px; }
.comm-timeline::before { content: ''; position: absolute; left: 10px; top: 0; bottom: 0; width: 2px; background: #e9ecef; }
.comm-item { position: relative; background: white; padding: 15px; border-radius: 8px; margin-bottom: 15px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
.comm-item::before { content: ''; position: absolute; left: -24px; top: 20px; width: 12px; height: 12px; border-radius: 50%; background: #3498db; }
.comm-item.type-email::before { background: #27ae60; }
.comm-item.type-call::before { background: #f39c12; }
.comm-item.type-meeting::before { background: #9b59b6; }
.comm-item.type-note::before { background: #95a5a6; }
.comm-item .type-badge { display: inline-block; padding: 2px 8px; border-radius: 4px; font-size: 11px; text-transform: uppercase; font-weight: 600; }
.comm-item .type-badge.email { background: #d4edda; color: #155724; }
.comm-item .type-badge.call { background: #fff3cd; color: #856404; }
.comm-item .type-badge.meeting { background: #e2e3f5; color: #383d41; }
.comm-item .type-badge.note { background: #e9ecef; color: #383d41; }
.comm-item .subject { font-weight: 600; color: #2c3e50; margin: 5px 0; }
.comm-item .content { color: #6c757d; font-size: 14px; margin: 10px 0; white-space: pre-wrap; }
.comm-item .meta { font-size: 12px; color: #adb5bd; display: flex; gap: 15px; flex-wrap: wrap; }
.comm-item .direction-badge { padding: 2px 6px; border-radius: 3px; font-size: 10px; }
.comm-item .direction-badge.inbound { background: #cce5ff; color: #004085; }
.comm-item .direction-badge.outbound { background: #d4edda; color: #155724; }
.btn-success { background: #27ae60; color: white; border: none; padding: 8px 16px; border-radius: 4px; cursor: pointer; }
.btn-primary { background: #3498db; color: white; border: none; padding: 8px 16px; border-radius: 4px; cursor: pointer; }
.btn-secondary { background: #95a5a6; color: white; border: none; padding: 8px 16px; border-radius: 4px; cursor: pointer; }
.btn-danger { background: #e74c3c; color: white; border: none; padding: 8px 16px; border-radius: 4px; cursor: pointer; }
.modal { display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); }
.modal.show { display: flex; align-items: center; justify-content: center; }
.modal-content { background: white; padding: 30px; border-radius: 8px; width: 90%; max-width: 600px; max-height: 90vh; overflow-y: auto; }
.modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; border-bottom: 1px solid #eee; padding-bottom: 10px; }
.close-modal { background: none; border: none; font-size: 24px; cursor: pointer; }
.form-group { margin-bottom: 15px; }
.form-group label { display: block; margin-bottom: 5px; font-weight: 500; color: #2c3e50; }
.form-group input, .form-group select, .form-group textarea { width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 4px; }
.form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
.quick-actions { display: flex; gap: 10px; margin-bottom: 20px; flex-wrap: wrap; }
.quick-actions button { display: flex; align-items: center; gap: 5px; }
.entity-selector { display: flex; gap: 10px; margin-bottom: 20px; }
.entity-selector select { flex: 1; padding: 10px; border: 1px solid #ddd; border-radius: 4px; }
</style>

<div class="crm-container">
    <div class="crm-header">
        <h2><?php echo _('Communications Log'); ?></h2>
    </div>
    
    <div class="quick-actions">
        <button class="btn-success" onclick="openCommModal('email')">+ Log Email</button>
        <button class="btn-primary" onclick="openCommModal('call')">+ Log Call</button>
        <button class="btn-secondary" onclick="openCommModal('meeting')">+ Log Meeting</button>
        <button class="btn-secondary" onclick="openCommModal('note')">+ Add Note</button>
    </div>
    
    <div class="entity-selector">
        <select id="entityType" onchange="switchEntityType()">
            <option value="lead">Leads</option>
            <option value="opportunity">Opportunities</option>
            <option value="contact">Contacts</option>
        </select>
        <select id="entityId" onchange="loadCommunications()">
            <option value="">Select...</option>
        </select>
    </div>
    
    <div class="comm-timeline" id="commTimeline">
        <div style="text-align:center; padding: 40px;">Select an entity to view communications</div>
    </div>
</div>

<!-- Communication Modal -->
<div class="modal" id="commModal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 id="commModalTitle">Log Communication</h3>
            <button class="close-modal" onclick="closeCommModal()">&times;</button>
        </div>
        <form id="commForm">
            <input type="hidden" id="commId" name="id" value="0">
            <div class="form-row">
                <div class="form-group">
                    <label>Type</label>
                    <select id="communication_type" name="communication_type">
                        <option value="email">Email</option>
                        <option value="call">Call</option>
                        <option value="meeting">Meeting</option>
                        <option value="note">Note</option>
                        <option value="sms">SMS</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Direction</label>
                    <select id="direction" name="direction">
                        <option value="outbound">Outbound (I sent/made)</option>
                        <option value="inbound">Inbound (Received)</option>
                    </select>
                </div>
            </div>
            <div class="form-group">
                <label>Posting Date *</label>
                <input type="date" id="posting_date" name="posting_date" required>
            </div>
            <div class="form-group">
                <label>Subject *</label>
                <input type="text" id="subject" name="subject" required>
            </div>
            <div class="form-group">
                <label>Content</label>
                <textarea id="content" name="content" rows="4"></textarea>
            </div>
            <div id="opportunityFields" style="display:none; border:1px solid #dce3e8; border-radius:6px; padding:14px; margin:15px 0;">
                <h4>Opportunity Pipeline Update</h4>
                <div class="form-row">
                    <div class="form-group"><label>Expected Business Value</label><input type="number" id="expected_business_value" name="expected_business_value" min="0" step="0.01"></div>
                    <div class="form-group"><label>Pipeline Stage</label><select id="pipeline_stage_id" name="pipeline_stage_id"><option value="">Keep current stage</option></select></div>
                </div>
                <small>Saving updates the associated opportunity with the value and stage supplied.</small>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>From Email/Phone</label>
                    <input type="text" id="from_contact" name="from_contact">
                </div>
                <div class="form-group">
                    <label>To Email/Phone</label>
                    <input type="text" id="to_contact" name="to_contact">
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>Duration (seconds)</label>
                    <input type="number" id="duration_seconds" name="duration_seconds">
                </div>
                <div class="form-group">
                    <label>Outcome</label>
                    <select id="outcome" name="outcome">
                        <option value="">Select Outcome</option>
                        <option value="completed">Completed</option>
                        <option value="no_answer">No Answer</option>
                        <option value="left_voicemail">Left Voicemail</option>
                        <option value="callback_later">Callback Later</option>
                        <option value="scheduled">Scheduled</option>
                    </select>
                </div>
            </div>
            <div class="form-group">
                <label>Next Action</label>
                <input type="text" id="next_action" name="next_action">
            </div>
            <div class="form-group">
                <label>Next Follow-up Date</label>
                <input type="date" id="next_followup" name="next_followup">
            </div>
            <div style="text-align: right; margin-top: 20px;">
                <button type="button" class="btn-secondary" onclick="closeCommModal()">Cancel</button>
                <button type="submit" class="btn-primary">Save</button>
            </div>
        </form>
    </div>
</div>

<script>
let currentEntityType = 'lead';

function switchEntityType() {
    currentEntityType = document.getElementById('entityType').value;
    var select = document.getElementById('entityId');
    select.innerHTML = '<option value="">Loading...</option>';
    select.disabled = true;
    document.getElementById('commTimeline').innerHTML =
        '<div style="text-align:center; padding:40px;">Select an entity to view communications</div>';
    loadEntityList();
}

function loadEntityList() {
    const type = document.getElementById('entityType').value;
    const actions = {
        lead: 'listLeads',
        opportunity: 'listOpportunities',
        contact: 'listContacts'
    };
    const action = actions[type];
    const select = document.getElementById('entityId');

    if (!action) {
        select.innerHTML = '<option value="">Unsupported entity type</option>';
        select.disabled = true;
        return;
    }

    select.disabled = true;
    select.innerHTML = '<option value="">Loading...</option>';

    fetch('api.php?action=' + encodeURIComponent(action), {cache: 'no-store'})
    .then(function(response) {
        if (!response.ok) throw new Error('Server returned HTTP ' + response.status);
        return response.json();
    })
    .then(function(res) {
        if (!res || !Array.isArray(res.data)) {
            throw new Error((res && res.error) ? res.error : 'The server returned an invalid entity list');
        }

        select.innerHTML = '';
        var placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = res.data.length ? 'Select...' : 'No records available';
        select.appendChild(placeholder);

        res.data.forEach(function(entity) {
            if (!entity || entity.id === undefined || entity.id === null) return;
            var option = document.createElement('option');
            option.value = entity.id;
            var label = entity.company_name || entity.opportunity_name || entity.name ||
                ('Entity #' + entity.id);
            var owner = entity.owner || entity.assigned_to || '';
            option.textContent = owner ? label + ' (' + owner + ')' : label;
            select.appendChild(option);
        });

        select.disabled = false;
    })
    .catch(function(error) {
        select.innerHTML = '<option value="">Unable to load records</option>';
        select.disabled = true;
        document.getElementById('commTimeline').innerHTML =
            '<div style="text-align:center; padding:40px; color:#b42318;">' +
            'Unable to load ' + type + ': ' + error.message + '</div>';
        if (typeof toastError === 'function') toastError('Unable to load ' + type + ': ' + error.message);
    });
}

var communicationAssignmentUsers = [];

function loadCommunicationAssignmentUsers() {
    return fetch('api.php?action=listUsers', {cache: 'no-store'})
    .then(function(response) { return response.json(); })
    .then(function(result) {
        if (result.error) throw new Error(result.error);
        communicationAssignmentUsers = result.data || [];
        return communicationAssignmentUsers;
    });
}

function assignCommunicationLog(id, selectId) {
    var select = document.getElementById(selectId);
    var userId = select ? select.value : '';
    if (!userId) {
        toastWarning('Select a user before assigning this log');
        return;
    }
    if (!window.confirm('Assign this communication log to ' + userId + '? This assignment cannot be changed afterwards.')) return;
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
        toastSuccess('Log assigned to ' + userId);
        loadCommunications();
    })
    .catch(function(error) { toastError(error.message); });
}

function renderCommunicationLogOwner(c) {
    if (c.created_by && String(c.created_by).trim() !== '') {
        return '<span>By: ' + escapeHtml(c.created_by_name || c.created_by) + '</span>';
    }
    var selectId = 'assign-log-user-' + c.id;
    var options = '<option value="">Select User ID</option>' + communicationAssignmentUsers.map(function(user) {
        return '<option value="' + escapeHtml(user.id) + '">' + escapeHtml(user.id + ' — ' + user.name) + '</option>';
    }).join('');
    return '<span style="font-weight:600;color:#9a6700;">Assign Log</span>' +
        '<select id="' + selectId + '" style="padding:5px;border:1px solid #ccd3da;border-radius:4px;max-width:260px;">' + options + '</select>' +
        '<button type="button" onclick="assignCommunicationLog(' + Number(c.id) + ', \'' + selectId + '\')" style="padding:5px 9px;border:0;border-radius:4px;background:#245b87;color:#fff;cursor:pointer;">Assign</button>';
}

function escapeHtml(value) {
    return String(value === null || value === undefined ? '' : value)
        .replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')
        .replace(/"/g,'&quot;').replace(/'/g,'&#039;');
}

function loadCommunications() {
    const entityType = document.getElementById('entityType').value;
    const entityId = document.getElementById('entityId').value;
    const timeline = document.getElementById('commTimeline');

    if (!entityId) {
        timeline.innerHTML = '<div style="text-align:center; padding:40px;">Select an entity to view communications</div>';
        return;
    }

    const params = new URLSearchParams();
    params.set(entityType + '_id', entityId);
    timeline.innerHTML = '<div style="text-align:center; padding:40px;">Loading communications...</div>';

    fetch('api.php?action=listCommunications&' + params.toString(), {cache: 'no-store'})
    .then(function(response) {
        if (!response.ok) throw new Error('Server returned HTTP ' + response.status);
        return response.json();
    })
    .then(function(res) {
        if (!res || res.error) throw new Error((res && res.error) || 'Unable to load communications');
        if (!Array.isArray(res.data) || res.data.length === 0) {
            timeline.innerHTML = '<div style="text-align:center; padding:40px;">No communications found</div>';
            return;
        }
        timeline.innerHTML = res.data.map(function(c) {
            return `
                <div class="comm-item type-${c.communication_type}">
                    <span class="type-badge ${c.communication_type}">${c.communication_type}</span>
                    <span class="direction-badge ${c.direction}">${c.direction}</span>
                    <div class="subject">${c.subject || 'No subject'}</div>
                    <div class="content">${c.content || ''}</div>
                    <div class="meta">
                        ${c.created_by && String(c.created_by).trim() !== '' ? '<span>By: ' + escapeHtml(c.created_by_name || c.created_by) + '</span>' : '<span>' + renderCommunicationLogOwner(c) + '</span>'}
                        <span>${c.posting_date || c.created_at || ''}</span>
                        ${c.duration_seconds ? '<span>Duration: ' + c.duration_seconds + 's</span>' : ''}
                        ${c.outcome ? '<span>Outcome: ' + c.outcome + '</span>' : ''}
                        ${c.expected_business_value !== null && c.expected_business_value !== '' ? '<span>Expected Business Value: ' + c.expected_business_value + '</span>' : ''}
                        ${c.pipeline_stage_name ? '<span>Pipeline Stage: ' + c.pipeline_stage_name + '</span>' : ''}
                    </div>
                </div>
            `;
        }).join('');
    })
    .catch(function(error) {
        timeline.innerHTML = '<div style="text-align:center; padding:40px; color:#b42318;">' +
            'Unable to load communications: ' + error.message + '</div>';
    });
}

let communicationEditMode = false;

function openCommModal(type) {
    const entityType = document.getElementById('entityType').value;
    const entityId = document.getElementById('entityId').value;
    
        if (!entityId) {
            toastWarning('Please select a ' + entityType + ' first');
            return;
        }
    
    communicationEditMode = false;
    document.getElementById('commForm').reset();
    document.getElementById('commId').value = '0';
    var today = new Date();
    document.getElementById('posting_date').value = today.getFullYear() + '-' + String(today.getMonth() + 1).padStart(2, '0') + '-' + String(today.getDate()).padStart(2, '0');
    document.getElementById('commModal').classList.add('show');
    document.getElementById('commModalTitle').textContent = 'Log ' + type.charAt(0).toUpperCase() + type.slice(1);
    document.getElementById('communication_type').value = type;
    document.getElementById('opportunityFields').style.display = entityType === 'opportunity' ? 'block' : 'none';
    document.getElementById('expected_business_value').value = '';
    document.getElementById('pipeline_stage_id').value = '';
    if (entityType === 'opportunity') {
        fetch('api.php?action=getOpportunity&id=' + encodeURIComponent(entityId)).then(r => r.json()).then(res => {
            if (!res.data) { toastError(res.error || 'Unable to load opportunity details'); return; }
            document.getElementById('expected_business_value').value = res.data.expected_value === null ? '' : res.data.expected_value;
            document.getElementById('pipeline_stage_id').value = res.data.pipeline_stage_id || '';
        }).catch(() => toastError('Unable to load opportunity details'));
    }
}

function openCommunicationForEdit(id) {
    fetch('api.php?action=getCommunication&id=' + encodeURIComponent(id))
    .then(function(response) { return response.json(); })
    .then(function(result) {
        if (!result.data) throw new Error(result.error || 'Unable to load communication');
        var c = result.data;
        communicationEditMode = true;
        document.getElementById('commForm').reset();
        document.getElementById('commId').value = c.id;
        document.getElementById('communication_type').value = c.communication_type || 'note';
        document.getElementById('direction').value = c.direction || 'outbound';
        document.getElementById('posting_date').value = c.posting_date || (c.created_at || '').substring(0,10);
        document.getElementById('subject').value = c.subject || '';
        document.getElementById('content').value = c.content || '';
        document.getElementById('next_action').value = c.next_action || '';
        document.getElementById('next_followup').value = c.next_followup || '';
        document.getElementById('opportunityFields').style.display = 'none';
        document.getElementById('commModalTitle').textContent = 'Edit Communication #' + c.id;
        document.querySelector('#commForm button[type="submit"]').textContent = 'Save Changes';
        document.getElementById('commModal').classList.add('show');
    })
    .catch(function(error) { toastError(error.message); });
}

function closeCommModal() {
    document.getElementById('commModal').classList.remove('show');
    document.querySelector('#commForm button[type="submit"]').textContent = 'Save';
}

document.getElementById('commForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const fd = new FormData(this);
    const type = document.getElementById('entityType').value;
    if (communicationEditMode) {
        fd.append('action', 'updateCommunication');
        fd.set('id', document.getElementById('commId').value);
    } else {
        fd.append('action', 'saveCommunication');
        fd.append(type + '_id', document.getElementById('entityId').value);
    }

    fetch('api.php', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(res => {
            if (res.ok) {
                var wasEditing = communicationEditMode;
                closeCommModal();
                if (wasEditing) {
                    window.location.href = 'Reports.php';
                    return;
                }
                loadCommunications();
            } else {
                toastError(res.error || 'Error saving communication');
            }
    });
});

function loadCommunicationPipelineStages() {
    fetch('api.php?action=listPipelineStages').then(r => r.json()).then(res => {
        const select = document.getElementById('pipeline_stage_id');
        (res.data || []).forEach(stage => {
            const option = document.createElement('option');
            option.value = stage.id;
            option.textContent = stage.stage_name;
            select.appendChild(option);
        });
    }).catch(() => toastError('Unable to load pipeline stages'));
}
document.addEventListener('DOMContentLoaded', function() {
    var requestedOpportunityId = new URLSearchParams(window.location.search).get('opportunity_id');
    if (requestedOpportunityId) {
        document.getElementById('entityType').value = 'opportunity';
        currentEntityType = 'opportunity';
    }
    loadEntityList();
    loadCommunicationPipelineStages();
    loadCommunicationAssignmentUsers().then(function() {
        if (document.getElementById('entityId').value) loadCommunications();
    }).catch(function(error) { toastError('Unable to load user list for log assignment: ' + error.message); });
    var editId = new URLSearchParams(window.location.search).get('edit_id');
    if (editId) { openCommunicationForEdit(editId); }
});
</script>

<?php include($PathPrefix . 'includes/footer.inc'); ?>
