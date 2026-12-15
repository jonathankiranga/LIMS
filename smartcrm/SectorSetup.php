<?php
$PageSecurity = 0;
$PathPrefix = './';
$inIframe = true;
include($PathPrefix . 'includes/session.inc');
include($PathPrefix . 'includes/SQL_CommonFunctions.inc');
$Title = _('Sector Setup');
include($PathPrefix . 'includes/header.inc');
echo '<script src="javascripts/crm-session.js"></script>';
echo '<link rel="stylesheet" href="odoo-crm.css">';
?>
<style>
.crm-page{max-width:1100px;margin:24px auto;padding:0 18px;font-family:Arial,sans-serif;color:#263445}
.crm-head{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:18px}
.crm-panel{background:#fff;border:1px solid #e5eaf0;border-radius:10px;padding:18px;margin-bottom:16px}
.crm-table{width:100%;border-collapse:collapse}.crm-table th,.crm-table td{padding:12px;border-bottom:1px solid #edf0f4;text-align:left}
.crm-table th{background:#f6f8fb}.crm-btn{border:0;border-radius:6px;padding:8px 12px;cursor:pointer}.primary{background:#315edc;color:#fff}.muted{background:#e9edf3;color:#344054}.success{background:#16834a;color:#fff}
.crm-input{padding:9px 11px;border:1px solid #ccd4df;border-radius:6px;min-width:260px}
.crm-status{font-size:12px;padding:4px 8px;border-radius:12px;background:#e7f5ec;color:#176b3a}.crm-status.off{background:#f1f2f4;color:#596273}
</style>
<div class="crm-page">
 <div class="crm-head"><div><h2>Sector Setup</h2><div>Manage the Sector classifications used by Leads and Excel imports.</div></div><a href="Leads.php">Back to Leads</a></div>
 <div class="crm-panel">
  <form id="sectorForm"><input type="hidden" id="sectorId" value="0"><input class="crm-input" id="sectorName" maxlength="150" required placeholder="Sector description"><input class="crm-input" id="sectorKey" maxlength="150" required placeholder="Sector tag (e.g. HORT)"><button class="crm-btn primary" type="submit">Save Sector</button><button class="crm-btn muted" type="button" onclick="resetSectorForm()">Clear</button></form>
  <p id="sectorMessage" role="status"></p>
 </div>
 <div class="crm-panel"><table class="crm-table"><thead><tr><th>Sector Description</th><th>Sector Tag</th><th>Status</th><th>Actions</th></tr></thead><tbody id="sectorRows"><tr><td colspan="4">Loading sectors...</td></tr></tbody></table></div>
</div>
<script>
function sectorRequest(data) {
    var fd = new FormData();
    Object.keys(data).forEach(function (key) {
        fd.append(key, data[key]);
    });
    return fetch('api.php', {method: 'POST', body: fd}).then(function (response) {
        return response.json();
    });
}

function setSectorMessage(message) {
    document.getElementById('sectorMessage').textContent = message || '';
}

function makeSectorButton(label, className, handler) {
    var button = document.createElement('button');
    button.type = 'button';
    button.className = 'crm-btn ' + className;
    button.textContent = label;
    button.addEventListener('click', handler);
    return button;
}

function editSector(id, name, key) {
    document.getElementById('sectorId').value = id;
    document.getElementById('sectorName').value = name;
    document.getElementById('sectorKey').value = key;
    document.getElementById('sectorName').focus();
}

function resetSectorForm() {
    document.getElementById('sectorId').value = '0';
    document.getElementById('sectorForm').reset();
}

function loadSectors() {
    var body = document.getElementById('sectorRows');
    sectorRequest({action: 'manageSectors', mode: 'list'}).then(function (response) {
        if (response.error) {
            body.textContent = '';
            var errorRow = document.createElement('tr');
            var errorCell = document.createElement('td');
            errorCell.colSpan = 4;
            errorCell.textContent = response.error;
            errorRow.appendChild(errorCell);
            body.appendChild(errorRow);
            return;
        }

        body.textContent = '';
        (response.data || []).forEach(function (sector) {
            var row = document.createElement('tr');
            var nameCell = document.createElement('td');
            var keyCell = document.createElement('td');
            var statusCell = document.createElement('td');
            var actionsCell = document.createElement('td');
            var status = document.createElement('span');

            nameCell.textContent = sector.sector_name || '';
            keyCell.textContent = sector.sector_key || '';
            status.className = 'crm-status' + (Number(sector.is_active) ? '' : ' off');
            status.textContent = Number(sector.is_active) ? 'Active' : 'Inactive';
            statusCell.appendChild(status);

            actionsCell.appendChild(makeSectorButton('Edit', 'muted', function () {
                editSector(sector.id, sector.sector_name || '', sector.sector_key || '');
            }));
            actionsCell.appendChild(document.createTextNode(' '));
            actionsCell.appendChild(makeSectorButton(
                Number(sector.is_active) ? 'Deactivate' : 'Activate',
                Number(sector.is_active) ? 'muted' : 'success',
                function () {
                    sectorRequest({
                        action: 'manageSectors',
                        mode: 'toggle',
                        id: sector.id,
                        is_active: Number(sector.is_active) ? 0 : 1
                    }).then(function (result) {
                        if (result.error) {
                            setSectorMessage(result.error);
                            return;
                        }
                        setSectorMessage('Sector status updated.');
                        loadSectors();
                    }).catch(function () {
                        setSectorMessage('Unable to update sector status.');
                    });
                }
            ));

            row.appendChild(nameCell);
            row.appendChild(keyCell);
            row.appendChild(statusCell);
            row.appendChild(actionsCell);
            body.appendChild(row);
        });

        if (!body.children.length) {
            var emptyRow = document.createElement('tr');
            var emptyCell = document.createElement('td');
            emptyCell.colSpan = 4;
            emptyCell.textContent = 'No sectors configured.';
            emptyRow.appendChild(emptyCell);
            body.appendChild(emptyRow);
        }
    }).catch(function () {
        body.textContent = '';
        var errorRow = document.createElement('tr');
        var errorCell = document.createElement('td');
        errorCell.colSpan = 4;
        errorCell.textContent = 'Unable to load sectors. Check the API response and database connection.';
        errorRow.appendChild(errorCell);
        body.appendChild(errorRow);
    });
}

document.getElementById('sectorForm').addEventListener('submit', function (event) {
    event.preventDefault();
    sectorRequest({
        action: 'manageSectors',
        mode: 'save',
        id: document.getElementById('sectorId').value,
        sector_name: document.getElementById('sectorName').value,
        sector_key: document.getElementById('sectorKey').value
    }).then(function (response) {
        setSectorMessage(response.error || 'Sector saved.');
        if (!response.error) {
            resetSectorForm();
            loadSectors();
        }
    }).catch(function () {
        setSectorMessage('Unable to save sector. Check the API response and database connection.');
    });
});

loadSectors();
</script>
<?php include($PathPrefix . 'includes/footer.inc'); ?>