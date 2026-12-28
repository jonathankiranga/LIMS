<link rel="stylesheet" href="css/quickbookslook.css">
<link rel="stylesheet" href="css/parameter-workflow-ux.css">
<link rel="stylesheet" href="js/quilljs/1.3.7/quill.snow.css">
<link rel="stylesheet" href="css/reducedcss.css">
<link rel="stylesheet" href="css/modalcss.css">
<link rel="stylesheet" href="css/cooltables.css">
<link rel="stylesheet" href="css/typing.css">
<link rel="stylesheet" href="css/parametersetup.css">
<link rel="stylesheet" href="js/tom-select/tom-select.css" type="text/css"/>

<style>
/* Parameter Management grid follows the Review Test Results grid */
.parameter-page { font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif; color:#1f2937; }
.parameter-page .grid-container { background:#fff; border:1px solid #e5edf5; border-radius:8px; padding:18px; box-shadow:0 2px 8px rgba(23,50,77,.06); }
.parameter-page .page-heading { color:#17324d; font-size:20px; font-weight:700; margin:0 0 16px; }
.parameter-page .filter-row { display:flex; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:16px; }
.parameter-page .filter-row label { color:#17324d; font-size:13px; font-weight:600; margin:0; }
.parameter-page .filter-row select { min-width:220px; }
.parameter-page .action-row { display:flex; flex-wrap:wrap; gap:8px; margin:12px 0 16px; }
.parameter-page .grid-table { width:100%; border-collapse:collapse; min-width:1000px; }
.parameter-page .grid-table th { background:#17324d; color:#fff; padding:12px 10px; text-align:left; font-size:12px; letter-spacing:.04em; text-transform:uppercase; white-space:nowrap; }
.parameter-page .grid-table td { padding:10px; border-bottom:1px solid #e5edf5; font-size:13px; color:#1f2937; vertical-align:middle; }
.parameter-page .grid-table tbody tr:nth-child(even) { background:#f9fbfd; }
.parameter-page .grid-table tbody tr:hover { background:#f0f6fb; }
.parameter-page #pagination { margin-top:14px; }
.parameter-page #pagination .page-link { color:#17324d; border-color:#d4deea; }
.parameter-page #pagination .page-item.active .page-link { background:#17324d; border-color:#17324d; color:#fff; }
@media(max-width:768px) { .parameter-page .grid-container { padding:12px; } .parameter-page .filter-row { align-items:stretch; flex-direction:column; } .parameter-page .filter-row select { width:100% !important; } }
</style>
<div class="container mt-4 parameter-page">
  <div class="grid-container">
    <h3 class="page-heading"><i class="fas fa-cogs"></i> Parameter Management</h3>
    <div class="filter-row">
      <label for="standardSearch"><i class="fas fa-search"></i> Standard</label>
      <select id="standardSearch" style="width:32%;" placeholder="Search Standards..."></select>
      <label for="contractedStandardsFilter">Standards</label>
      <select id="contractedStandardsFilter" class="form-select form-select-sm" style="width:220px;">
        <option value="0">All standards</option>
        <option value="1">Standards with contracted tests</option>
      </select>
    </div>
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
      <h5 class="mb-0">Manage Parameters for <span id="standardName"></span></h5>
      <div class="action-row">
        <button type="button" class="btn btn-primary btn-sm" data-id="" data-name="" id="addParameterBtn"><i class="fas fa-plus"></i> Add Parameters</button>
        <button type="button" class="btn btn-outline-primary btn-sm" data-id="" data-name="" id="importParametersBtn"><i class="fas fa-file-excel"></i> Import Parameters</button>
      </div>
    </div>
    <div class="filter-row mt-2">
      <label for="parameterAccreditationFilter">Test filter</label>
      <select id="parameterAccreditationFilter" class="form-select form-select-sm" style="width:240px;">
        <option value="">All tests for selected standard</option>
        <option value="contracted">Contracted tests only</option>
      </select>
    </div>
    <div class="table-responsive">
<table class="table table-sm table-hover grid-table" id="parametersTable">
<thead>
<tr>
<th>Parameter Name</th>
<th>Unit Of Measure</th>
<th>Standard Limits</th>
<th>Method</th>
<th>MRL</th>
<th>MRLUnit</th>
<th>Category</th>
<th>Accreditation</th>
<th>Status</th>
<th>Actions</th>
</tr>
</thead>
<tbody>
<!-- Parameters will be dynamically added here -->
</tbody>
</table>
    </div>
    <nav>
<ul class="pagination justify-content-center" id="pagination">
<!-- Pagination buttons will be generated dynamically -->
</ul>
    </nav>
  </div>
</div>

<!-- Nested Modal for Adding a Parameter -->
<div id="ParameterModalRecord" class="modal fade" tabindex="-1" aria-hidden="true">
<div class="modal-dialog modal-dialog-centered">
<div class="modal-content" style="padding: 10px;">
<div class="modal-header">
<h5 class="modal-title">Standard: <span id="addstandardName"></span></h5>
<button type="button" class="btn-close" data-bs-dismiss="modal" data-bs-target="#ParameterModalRecord" aria-label="Close"></button>
</div>
<div class="modal-body d-flex flex-column gap-3" style="padding: 10px;">
<form id="ParameterForm">
<input type="hidden" id="ParameterIDForm" name="ParameterID">
<input type="hidden" id="StandardIDForm" name="StandardID">
<input type="hidden" id="GlobalParameterForm" name="GlobalParameterID">
<input type="hidden" id="ParameterNameID" name="ParameterName">

<div class="mb-3" id="baseContainer">
<i class="fas fa-magnifying-glass"></i>
<select id="basesearch" placeholder="Search a parameter..."></select>
<label for="ParameterNameForm" class="form-label">Parameter Name</label>
<div class="form-control-sm" id="ParameterNameForm" name="ParameterNameForm"></div>
</div>

<div class="row g-2">
<div class="col-md-6">
<div class="mb-2">
<label for="UnitOfMeasure" class="form-label">Unit Of Measure</label>
<input type="text" class="form-control" id="unitofmeasure" name="UnitOfMeasure" readonly>
</div>
<div class="mb-2">
<label for="MinLimit" class="form-label">Min Limit</label>
<input type="number" step="0.01" class="form-control" id="MinLimit" name="MinLimit" readonly>
</div>
<div class="mb-2">
<label for="MaxLimit" class="form-label">Max Limit</label>
<input type="number" step="0.01" class="form-control" id="MaxLimit" name="MaxLimit" readonly>
</div>
<div class="mb-2">
<label for="Limits" class="form-label">Limits</label>
<input type="text" class="form-control" id="Limits" name="Limits" readonly>
</div>
</div>
<div class="col-md-6">
<div class="mb-2">
<label for="Method" class="form-label">Method</label>
<input type="text" class="form-control" id="method" name="Method" readonly>
</div>
<div class="mb-2">
<label for="Category" class="form-label">Category</label>
<input type="text" class="form-control" id="Category" name="Category" readonly>
</div>
<div class="mb-2">
<label for="AccreditationStatus" class="form-label">Accreditation Status</label>
<select class="form-control" id="AccreditationStatus" name="AccreditationStatus">
<option value="accredited">Accredited</option>
<option value="not_accredited" selected>Not Accredited</option>
<option value="contracted">Contracted</option>
</select>
</div>
<div class="mb-2">
<label for="MRL" class="form-label">MRL</label>
<input type="number" step="0.01" class="form-control" id="mrl" name="MRL">
</div>
<div class="mb-2">
<label for="MRLUnit" class="form-label">MRL Unit</label>
<select id="mrlunit" class="form-control" name="MRLUnit"></select>
</div>
</div>
</div>

<button type="submit" class="btn btn-success">
<i class="fas fa-save"></i> Save
</button>
</form>
</div>
</div>
</div>
</div>

<!-- Controlled sub-parameter definition editor -->
<div id="componentsModal" class="modal fade" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header py-2">
        <div><h5 class="modal-title mb-0">Test Components</h5><small class="text-muted" id="componentsParameterLabel"></small></div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body py-2">
        <input type="hidden" id="componentsParameterID"><input type="hidden" id="componentsStandardID"><input type="hidden" id="componentsRevisionID">
        <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
          <div class="d-flex align-items-center gap-2">
            <label for="parentResultMode" class="small fw-semibold mb-0">Parent result</label>
            <select id="parentResultMode" class="form-select form-select-sm" style="width:220px;">
              <option value="grouping">Grouping only</option><option value="independent">Parent has its own result</option><option value="calculated">Calculated from components</option>
            </select>
          </div>
          <span id="componentsRevisionStatus" class="badge bg-secondary">No revision</span>
        </div>
        <div id="parentCalculationWrap" class="mb-2" style="display:none;">
          <label for="parentCalculationExpression" class="form-label small mb-1">Approved calculation expression</label>
          <textarea id="parentCalculationExpression" class="form-control form-control-sm mb-1" rows="2" placeholder="Use component codes and arithmetic operators, e.g. PH + ALKALINITY."></textarea>
          <label for="parentRoundingScale" class="form-label small mb-1">Decimal places</label>
          <input type="number" id="parentRoundingScale" class="form-control form-control-sm" min="0" max="4" value="4" style="width:90px;">
        </div>
        <div class="d-flex align-items-center justify-content-between mb-1">
          <strong class="small">Component measurements</strong>
          <button type="button" class="btn btn-outline-primary btn-sm" id="addComponentRow"><i class="fas fa-plus"></i> Add component</button>
        </div>
        <div class="table-responsive border rounded">
          <table class="table table-sm table-bordered align-middle mb-0" id="componentsDefinitionTable">
            <thead class="table-light"><tr>
              <th style="min-width:105px;">Code</th><th style="min-width:150px;">Component</th><th style="min-width:130px;">Result type</th>
              <th style="min-width:75px;">Unit</th><th style="min-width:75px;">Min</th><th style="min-width:75px;">Max</th><th style="min-width:80px;">MRL</th><th style="min-width:85px;">MRL unit</th><th style="min-width:110px;">Limits</th><th style="min-width:145px;">Method / revision</th>
              <th class="text-center">Required</th><th class="text-center">COA</th><th></th>
            </tr></thead>
            <tbody id="componentsDefinitionRows"></tbody>
          </table>
        </div>
        <div class="small text-muted mt-2" id="componentsRevisionHelp">Changes are saved as a draft. They do not affect sample testing until a different administrator approves the revision.</div>
        <div class="alert alert-warning py-2 px-3 mt-2 mb-0 small" id="componentsReadOnlyNotice" style="display:none;"></div>
      </div>
      <div class="modal-footer py-2">
        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Close</button>
        <button type="button" class="btn btn-outline-primary btn-sm" id="submitComponentsBtn">Submit for review</button>
        <button type="button" class="btn btn-success btn-sm" id="saveComponentsBtn">Save draft</button>
        <button type="button" class="btn btn-outline-danger btn-sm" id="returnComponentsBtn" style="display:none;">Return for correction</button>
        <button type="button" class="btn btn-primary btn-sm" id="approveComponentsBtn" style="display:none;">Approve revision</button>
      </div>
    </div>
  </div>
</div>

<script src="js/quilljs/1.3.7/quill.min.js"></script>
<script src="js/tom-select/tom-select.complete.min.js" type="text/javascript"></script>
<script>
$(document).ready(function () {

const TS = new TomSelect('#basesearch', {
valueField: 'ParameterID',
labelField: 'ParameterName',
searchField: 'ParameterName',
maxItems: 1,
load: function (query, callback) {
if (!query.length) return callback();
fetch('ajax/fetchbaseselect2.php?q=' + encodeURIComponent(query))
.then(res => res.json())
.then(json => {
callback(json.data);
}).catch(() => {
callback();
});
},
onItemAdd: function (value, item) {
$('#GlobalParameterForm').val(value);
$('#ParameterNameID').val(value);
$('#ParameterNameForm').text(item.innerText);
fetch('ajax/fetchbaseselect2.php?id=' + encodeURIComponent(value))
.then(function(res) { return res.json(); })
.then(function(data) {
if (data.success && data.data) {
var bp = data.data;
if (bp.Limits) $('#Limits').val(bp.Limits);
if (bp.MinLimit) $('#MinLimit').val(bp.MinLimit);
if (bp.MaxLimit) $('#MaxLimit').val(bp.MaxLimit);
if (bp.UnitOfMeasure) $('#unitofmeasure').val(bp.UnitOfMeasure);
if (bp.Method) $('#method').val(bp.Method);
if (bp.Category) $('#Category').val(bp.Category);
}
}).catch(function() {});
},
});

$('#standardSearch').select2({
placeholder: 'Search Standards...',
allowClear: true,
minimumInputLength: 1,
ajax: {
url: 'ajax/fetchteststandards.php',
dataType: 'json',
delay: 250,
data: function (params) {
return {
q: params.term,
page: params.page || 1,
contractedOnly: $('#contractedStandardsFilter').val() || '0'
};
},
processResults: function (data, params) {
params.page = params.page || 1;
var results = data.data.map(function(standard) {
return {
id: standard.StandardID,
text: standard.StandardCode + ' - ' + standard.StandardName,
standardData: standard,
};
});
return {
results: results,
pagination: {
more: params.page < data.total_pages
}
};
},
cache: true,
}
});

$('#contractedStandardsFilter').on('change', function () {
  $('#standardSearch').val(null).trigger('change');
  $('#standardSearch').select2('open');
});

$('#standardSearch').on('select2:select', function (e) {
var selected = e.params.data;
console.log("Selected Standard:", selected);
var standard = selected.standardData || selected;
var stdID = standard.StandardID;
var stdName = standard.StandardName || (selected.text || '');

// FIX: propagate StandardID to Add/Import buttons and header
$('#addParameterBtn').data('id', stdID).attr('data-id', stdID).data('name', stdName).attr('data-name', stdName);
$('#importParametersBtn').data('id', stdID).attr('data-id', stdID).data('name', stdName).attr('data-name', stdName);
$('#standardName').text(stdName);
$('#StandardIDForm').val(stdID);

fetchParameters(stdID);
const pagination = $('#pagination');
pagination.empty();
});

$('#standardSearch').on('select2:clear', function(e) {
const savedPage = localStorage.getItem('currentPageforteststandards') || 1;
});

$('#addParameterBtn').on('click', function () {
const standardID = $(this).data('id');
$('#StandardIDForm').val(standardID);
$('#ParameterIDForm').val('');
$('#GlobalParameterForm').val('');
const standardName = $(this).data('name');
$('#addstandardName').text(standardName);
const editModal = new bootstrap.Modal(document.getElementById('ParameterModalRecord'), { backdrop: 'static' });
editModal.show();
});

$('#filterRow .filter-input').on('keyup', function () {
const column = $(this).data('column');
const filterValue = $(this).val().toLowerCase();
$('#standardsTable tbody tr').filter(function () {
$(this).toggle(
$(this).find('td').eq(column).text().toLowerCase().includes(filterValue)
);
});
});

$(document).on('click','.editParameter', function () {
var data = this.dataset;
if (!TS.options.hasOwnProperty(data.parameterid)) {
TS.addOption({ value: data.parameterid, label:data.parametername });
}
TS.setValue(data.parameterid);
$('#ParameterNameID').val(data.parametername);
$('#ParameterNameForm').text(data.parametername);
$('#addstandardName').text($(this).data('standardname'));
$('#GlobalParameterForm').val($(this).data('matrixid'));
$('#StandardIDForm').val($(this).data('standardid'));
$('#ParameterIDForm').val($(this).data('parameterid'));
$('#MinLimit').val($(this).data('minlimit'));
$('#MaxLimit').val($(this).data('maxlimit'));
$('#method').val($(this).data('method'));
$('#mrl').val($(this).data('mrl'));

const accreditationStatus = $(this).data('accreditationstatus') || 'not_accredited';
$('#AccreditationStatus').val(accreditationStatus);

const mrlunit = $(this).data('mrlunit') || 'ppm';
$('#mrlunit').val(mrlunit);

const category = $(this).data('category') || 'chemical';
$('#Category').val(category);

const unitofmeasure = $(this).data('unitofmeasure') || 'ppm';
$('#unitofmeasure').val(unitofmeasure);

new bootstrap.Modal(document.getElementById('ParameterModalRecord')).show();
});

$('#ParameterForm').submit(function (e) {
e.preventDefault();
// FIX: validate StandardID exists before saving
const stdIdVal = $('#StandardIDForm').val();
if (!stdIdVal) {
toastr.error('StandardID is missing. Please select a Standard again from the search box before saving.');
return;
}
const uploadButton = $('#ParameterForm button[type="submit"]');
uploadButton.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Saving...');
const formData = $(this).serializeArray();
$.ajax({
url: 'ajax/saveparameter.php',
type: 'POST',
data: formData,
dataType: 'json',
success: function (response) {
if (response.success) {
generalPurposeTypeLine('Parameter saved successfully!');
bootstrap.Modal.getOrCreateInstance($('#ParameterModalRecord')[0]).hide();
fetchParameters($('#StandardIDForm').val())
} else {
toastr.error('Error: ' + response.message);
}
},
error: function (xhr, status, error) {
toastr.error('An error occurred: ' + error + '\nResponse: ' + xhr.responseText);
},
complete: function () {
console.log('AJAX call completed.');
uploadButton.prop('disabled', false).html('<i class="fas fa-save"></i> Save');
}
});
});

$(document).on('shown.bs.modal', '.modal', function () {
const zIndex = 1050 + ($('.modal:visible').length * 10);
$(this).css('z-index', zIndex);
$('.modal-backdrop').not('.modal-stack').css('z-index', zIndex - 1).addClass('modal-stack');
});

$(document).on('hidden.bs.modal', '.modal', function () {
$('.modal:visible').each(function (index) {
const zIndex = 1050 + ((index + 1) * 10);
$(this).css('z-index', zIndex);
});
$('.modal-backdrop').not('.modal-stack').each(function (index) {
const zIndex = 1040 + ((index + 1) * 10);
$(this).css('z-index', zIndex);
});
if (!$('.modal:visible').length) {
$('.modal-backdrop').remove();
}
});

$('#importParametersBtn').on('click', function () {
$('#uploadStandardsForm').trigger('reset');
const standardID = $(this).data('id');
$('#uploadStandardID').val(standardID);
const standardName = $(this).data('name');
$('#uploadstandardName').text(standardName);
const editModal = new bootstrap.Modal($('#uploadStandardsModal'));
editModal.show();
});

$('#uploadStandardsForm').on('submit', function (e) {
e.preventDefault();
const uploadButton = $('#uploadStandardsForm button[type="submit"]');
uploadButton.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Uploading...');
let formData = new FormData(this);
const filterParameter = $('#uploadStandardID').val();
formData.append('StandardID', filterParameter);
var fileInput = $('#excelFile')[0];
var file = fileInput.files[0];
if (file && file.size > 5 * 1024 * 1024) {
toastr.error('File size exceeds the maximum allowed limit of 5MB.');
uploadButton.prop('disabled', false).html('<i class="fas fa-upload"></i> Upload');
return;
}
$.ajax({
url: 'ajax/importparameters.php',
type: 'POST',
data: formData,
contentType: false,
processData: false,
success: function (response) {
console.log(response)
const res = JSON.parse(response);
if (res.success) {
toastr.success(res.message);
bootstrap.Modal.getOrCreateInstance($('#uploadStandardsModal')[0]).hide();
fetchParameters(filterParameter)
} else {
toastr.error('Error: ' + res.message);
}
},
error: function (xhr, status, error) {
toastr.error('Error: ' + error + '\nStatus: ' + status + '\nResponse: ' + xhr.responseText);
},
complete: function() {
uploadButton.prop('disabled', false).html('<i class="fas fa-upload"></i> Upload');
}
});
});

$(document).off('click', '.toggleParameterStatus').on('click', '.toggleParameterStatus', function () {
const button = $(this);
const parameterID = parseInt(button.attr('data-parameterid'), 10);
const standardID = parseInt(button.attr('data-standardid'), 10);
const currentStatus = parseInt(button.attr('data-isactive'), 10);
const nextStatus = currentStatus === 1 ? 0 : 1;
if (!Number.isInteger(parameterID) || parameterID <= 0 ||
    !Number.isInteger(standardID) || standardID <= 0 ||
    (currentStatus !== 0 && currentStatus !== 1)) {
toastr.error('Cannot change status: invalid parameter identifiers or status.');
return;
}
const action = nextStatus === 1 ? 'activate' : 'hide';
if (!confirm('Are you sure you want to ' + action + ' this parameter?')) return;
button.prop('disabled', true);
$.ajax({
url: 'ajax/setparameterstatus.php',
type: 'POST',
data: { parameterID: parameterID, standardID: standardID, isActive: nextStatus },
dataType: 'json',
success: function (response) {
if (response.success) {
toastr.success(response.message);
fetchParameters(standardID);
} else {
toastr.error(response.message || 'Could not change parameter status.');
button.prop('disabled', false);
}
},
error: function (xhr, status, error) {
toastr.error('Could not change parameter status: ' + error);
console.error('Parameter status AJAX error:', xhr.responseText);
button.prop('disabled', false);
}
});
});

function updateLimits() {}
document.getElementById('MinLimit').addEventListener('input', updateLimits);
document.getElementById('MaxLimit').addEventListener('input', updateLimits);

function populateMRLUnitSelect() {
const mrlUnits = [
{
group: "Mass & Amount of Substance",
options: [
{ value: "g", label: "g (Gram)" },
{ value: "kg", label: "kg (Kilogram)" },
{ value: "mg", label: "mg (Milligram)" },
{ value: "µg", label: "µg (Microgram)" },
{ value: "ng", label: "ng (Nanogram)" },
{ value: "mol", label: "mol (Mole)" },
{ value: "µmol", label: "µmol (Micromole)" },
{ value: "nmol", label: "nmol (Nanomole)" }
]
},
{
group: "Volume & Concentration",
options: [
{ value: "L", label: "L (Liter)" },
{ value: "mL", label: "mL (Milliliter)" },
{ value: "µL", label: "µL (Microliter)" },
{ value: "nL", label: "nL (Nanoliter)" },
{ value: "ppm", label: "ppm (Parts per Million)" },
{ value: "ppb", label: "ppb (Parts per Billion)" },
{ value: "M", label: "M (Molarity, mol/L)" },
{ value: "m", label: "m (Molality, mol/kg)" }
],
},
{
group: "Temperature",
options: [
{ value: "C", label: "°C (Celsius)" },
{ value: "K", label: "K (Kelvin)" },
{ value: "F", label: "°F (Fahrenheit)" }
],
},
{
group: "Pressure",
options: [
{ value: "Pa", label: "Pa (Pascal)" },
{ value: "atm", label: "atm (Atmosphere)" },
{ value: "bar", label: "bar (Bar)" },
{ value: "torr", label: "torr (Torr)" },
{ value: "mmHg", label: "mmHg (Millimeters of Mercury)" }
]
}
];

const selectdropdown = document.getElementById('mrlunit');
selectdropdown.innerHTML = '<option value="">Select a Symbol</option>';
mrlUnits.forEach(group => {
const optgroup = document.createElement('optgroup');
optgroup.label = group.group;
group.options.forEach(option => {
const opt = document.createElement('option');
opt.value = option.value;
opt.textContent = option.label;
optgroup.appendChild(opt);
});
selectdropdown.appendChild(optgroup);
});
}
populateMRLUnitSelect();

function addComponentDefinitionRow(component = {}) {
    const $tr = $('<tr>');
    const $code = $('<input>', {type:'text', class:'form-control form-control-sm component-code', maxlength:60}).val(component.ComponentCode || '');
    const $name = $('<input>', {type:'text', class:'form-control form-control-sm component-name', maxlength:255}).val(component.ComponentName || '');
    const $type = $('<select>', {class:'form-select form-select-sm component-type'}).html(
        '<option value="quantitativeField">Quantitative</option><option value="qualitativeField">Qualitative</option><option value="rangeField">Range</option>'
    ).val(component.ResultType || 'quantitativeField');
    const $unit = $('<input>', {type:'text', class:'form-control form-control-sm component-unit', maxlength:50}).val(component.UnitOfMeasure || '');
    const $min = $('<input>', {type:'number', step:'any', class:'form-control form-control-sm component-min'}).val(component.MinLimit ?? '');
    const $max = $('<input>', {type:'number', step:'any', class:'form-control form-control-sm component-max'}).val(component.MaxLimit ?? '');
    const $mrl = $('<input>', {type:'number', step:'any', class:'form-control form-control-sm component-mrl'}).val(component.MRL ?? '');
    const $mrlUnit = $('<input>', {type:'text', class:'form-control form-control-sm component-mrl-unit', maxlength:50}).val(component.MRLUnit || '');
    const $limits = $('<input>', {type:'text', class:'form-control form-control-sm component-limits', maxlength:255}).val(component.Limits || '');
    const $method = $('<input>', {type:'text', class:'form-control form-control-sm component-method', maxlength:255}).val(component.Method || '');
    const $mandatory = $('<input>', {type:'checkbox', class:'form-check-input component-mandatory'}).prop('checked', component.IsMandatory === undefined ? true : Number(component.IsMandatory) === 1);
    const $reportable = $('<input>', {type:'checkbox', class:'form-check-input component-reportable'}).prop('checked', component.IsReportable === undefined ? true : Number(component.IsReportable) === 1);
    const $remove = $('<button>', {type:'button', class:'btn btn-outline-danger btn-sm remove-component', title:'Remove component'}).html('<i class="fas fa-times"></i>');
    [$('<td>').append($code), $('<td>').append($name), $('<td>').append($type), $('<td>').append($unit),
     $('<td>').append($min), $('<td>').append($max), $('<td>').append($mrl), $('<td>').append($mrlUnit), $('<td>').append($limits), $('<td>').append($method),
     $('<td class="text-center">').append($mandatory), $('<td class="text-center">').append($reportable),
     $('<td class="text-center">').append($remove)].forEach($td => $tr.append($td));
    $('#componentsDefinitionRows').append($tr);
}

function setComponentsEditorMode(canEdit, canApprove, revision) {
    $('#componentsDefinitionRows input, #componentsDefinitionRows select').prop('disabled', !canEdit);
    $('#addComponentRow').prop('disabled', !canEdit);
    $('#parentResultMode, #parentCalculationExpression, #parentRoundingScale').prop('disabled', !canEdit);
    $('#saveComponentsBtn, #submitComponentsBtn').toggle(canEdit);
    $('#approveComponentsBtn, #returnComponentsBtn').toggle(!!canApprove);
    const status = revision ? revision.RevisionStatus : 'not configured';
    $('#componentsRevisionStatus').text(status.replace('_', ' ').toUpperCase())
        .attr('class', 'badge ' + (status === 'approved' ? 'bg-success' : status === 'under_review' ? 'bg-warning text-dark' : status === 'draft' ? 'bg-secondary' : 'bg-light text-dark'));
    if (!canEdit && revision && revision.RevisionStatus === 'under_review') {
        $('#componentsReadOnlyNotice').text('This revision is awaiting independent approval. It cannot be edited while under review.').show();
    } else if (!canEdit) {
        $('#componentsReadOnlyNotice').text('This draft belongs to another administrator. You can review it, but cannot change it.').show();
    } else {
        $('#componentsReadOnlyNotice').hide();
    }
}

function loadComponentDefinition(parameterID, standardID, parameterName) {
    $('#componentsParameterID').val(parameterID);
    $('#componentsStandardID').val(standardID);
    $('#componentsRevisionID').val('');
    $('#componentsParameterLabel').text(parameterName + ' · Standard ' + standardID).data('parametername', parameterName);
    $('#componentsDefinitionRows').empty();
    $('#parentResultMode').val('grouping');
    $('#parentCalculationExpression').val('');
    $('#parentRoundingScale').val(4);
    $('#parentCalculationWrap').hide();
    $('#componentsRevisionHelp').text('Changes are saved as a draft. They do not affect sample testing until a different administrator approves the revision.');
    fetch('ajax/get_parameter_components.php?parameterID=' + encodeURIComponent(parameterID) + '&standardID=' + encodeURIComponent(standardID))
        .then(response => response.json())
        .then(data => {
            if (!data.success) throw new Error(data.message || 'Unable to load components.');
            const revision = data.revision;
            if (revision) {
                $('#componentsRevisionStatus').text(String(revision.RevisionStatus || '').toUpperCase());
                $('#parentResultMode').val(revision.ParentResultMode || 'grouping');
                $('#parentCalculationExpression').val(revision.ParentCalculationExpression || '');
                $('#parentRoundingScale').val(revision.ParentRoundingScale ?? 4);
                if (revision.RevisionStatus === 'draft' || revision.RevisionStatus === 'under_review') $('#componentsRevisionID').val(revision.RevisionID);
                (data.components || []).forEach(addComponentDefinitionRow);
            }
            if (!data.components || data.components.length === 0) addComponentDefinitionRow();
            $('#parentCalculationWrap').toggle($('#parentResultMode').val() === 'calculated');
            setComponentsEditorMode(!!data.canEditDraft, !!data.canApprove, revision);
            bootstrap.Modal.getOrCreateInstance(document.getElementById('componentsModal')).show();
        })
        .catch(error => toastr.error(error.message || 'Unable to load component definitions.'));
}

function collectComponentDefinitions() {
    const components = [];
    $('#componentsDefinitionRows tr').each(function(index) {
        const $row = $(this);
        components.push({
            ComponentCode: $row.find('.component-code').val().trim(),
            ComponentName: $row.find('.component-name').val().trim(),
            DisplayOrder: index + 1,
            ResultType: $row.find('.component-type').val(),
            UnitOfMeasure: $row.find('.component-unit').val().trim(),
            MinLimit: $row.find('.component-min').val(),
            MaxLimit: $row.find('.component-max').val(),
            MRL: $row.find('.component-mrl').val(),
            MRLUnit: $row.find('.component-mrl-unit').val().trim(),
            Limits: $row.find('.component-limits').val().trim(),
            Method: $row.find('.component-method').val().trim(),
            IsMandatory: $row.find('.component-mandatory').is(':checked') ? 1 : 0,
            IsReportable: $row.find('.component-reportable').is(':checked') ? 1 : 0
        });
    });
    return components;
}

function saveComponentDraft() {
    const components = collectComponentDefinitions();
    if (!components.length || components.some(component => !component.ComponentCode || !component.ComponentName)) {
        toastr.error('Every component needs a unique code and a name.');
        return Promise.reject(new Error('Component code and name are required.'));
    }
    const payload = {
        action: 'save',
        parameterID: Number($('#componentsParameterID').val()),
        standardID: Number($('#componentsStandardID').val()),
        revisionID: Number($('#componentsRevisionID').val()) || 0,
        parentResultMode: $('#parentResultMode').val(),
        parentCalculationExpression: $('#parentCalculationExpression').val(),
        parentRoundingScale: Number($('#parentRoundingScale').val() || 4),
        components: components
    };
    $('#saveComponentsBtn, #submitComponentsBtn').prop('disabled', true);
    return fetch('ajax/save_parameter_components.php', {
        method: 'POST', headers: {'Content-Type':'application/json'}, body: JSON.stringify(payload)
    }).then(response => response.json()).then(data => {
        if (!data.success) throw new Error(data.message || 'Draft could not be saved.');
        $('#componentsRevisionID').val(data.revisionID);
        $('#componentsRevisionStatus').text('DRAFT').attr('class', 'badge bg-secondary');
        toastr.success(data.message);
        return data;
    }).finally(() => $('#saveComponentsBtn, #submitComponentsBtn').prop('disabled', false));
}

$(document).on('click', '.manageComponents', function() {
    loadComponentDefinition($(this).data('parameterid'), $(this).data('standardid'), $(this).data('parametername') || 'Selected parameter');
});
$('#addComponentRow').on('click', () => addComponentDefinitionRow());
$(document).on('click', '.remove-component', function() { $(this).closest('tr').remove(); });
$('#parentResultMode').on('change', function() { $('#parentCalculationWrap').toggle($(this).val() === 'calculated'); });
$('#saveComponentsBtn').on('click', function() {
    saveComponentDraft().catch(error => toastr.error(error.message));
});
$('#submitComponentsBtn').on('click', function() {
    saveComponentDraft().then(() => {
        const payload = {action:'submit', parameterID:Number($('#componentsParameterID').val()), standardID:Number($('#componentsStandardID').val()), revisionID:Number($('#componentsRevisionID').val())};
        return fetch('ajax/save_parameter_components.php', {method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify(payload)});
    }).then(response => response.json()).then(data => {
        if (!data.success) throw new Error(data.message || 'Submission failed.');
        toastr.success(data.message);
        loadComponentDefinition($('#componentsParameterID').val(), $('#componentsStandardID').val(), $('#componentsParameterLabel').data('parametername') || 'Selected parameter');
    }).catch(error => toastr.error(error.message));
});
$('#returnComponentsBtn').on('click', function() {
    const reason = prompt('Enter the review findings and required corrections:');
    if (reason === null) return;
    if (!reason.trim()) {
        toastr.error('A review reason is required.');
        return;
    }
    const payload = {
        action:'return',
        parameterID:Number($('#componentsParameterID').val()),
        standardID:Number($('#componentsStandardID').val()),
        revisionID:Number($('#componentsRevisionID').val()) || 0,
        reason:reason.trim()
    };
    fetch('ajax/save_parameter_components.php', {method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify(payload)})
        .then(response => response.json()).then(data => {
            if (!data.success) throw new Error(data.message || 'Revision could not be returned.');
            toastr.success(data.message);
            loadComponentDefinition($('#componentsParameterID').val(), $('#componentsStandardID').val(), $('#componentsParameterLabel').data('parametername') || 'Selected parameter');
        }).catch(error => toastr.error(error.message));
});

$('#approveComponentsBtn').on('click', function() {
    if (!confirm('Approve this controlled test definition revision? It will apply to new sample executions only.')) return;
    const payload = {action:'approve', parameterID:Number($('#componentsParameterID').val()), standardID:Number($('#componentsStandardID').val()), revisionID:Number($('#componentsRevisionID').val()) || 0};
    fetch('ajax/save_parameter_components.php', {method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify(payload)})
        .then(response => response.json()).then(data => {
            if (!data.success) throw new Error(data.message || 'Approval failed.');
            toastr.success(data.message);
            loadComponentDefinition($('#componentsParameterID').val(), $('#componentsStandardID').val(), $('#componentsParameterLabel').data('parametername') || 'Selected parameter');
        }).catch(error => toastr.error(error.message));
});

function fetchParameters(standardID, page = 1) {
$.ajax({
url: 'ajax/fetchparameters.php',
type: 'GET',
data: { standardID, page, includeInactive: 1, accreditationStatus: $('#parameterAccreditationFilter').val() || '' },
dataType: 'json',
success: function (response) {
const tbody = $('#parametersTable tbody');
tbody.empty();
response.data.forEach(parameter => {
tbody.append(`
<tr>
<td>${$('<div>').text(parameter.ParameterName).html()}</td>
<td>${$('<div>').text(parameter.UnitOfMeasure).html()}</td>
<td>${$('<div>').text(parameter.Limits).html()}</td>
<td>${$('<div>').text(parameter.Method).html()}</td>
<td>${$('<div>').text(parameter.MRL).html()}</td>
<td>${$('<div>').text(parameter.MRLUnit).html()}</td>
<td>${$('<div>').text(parameter.Category).html()}</td>
<td>
${parameter.AccreditationStatus === 'accredited'
? '<span class="badge bg-success">Accredited</span>'
: parameter.AccreditationStatus === 'contracted'
? '<span class="badge bg-warning text-dark">Contracted</span>'
: '<span class="badge bg-secondary">Not Accredited</span>'
}
</td>
<td>
${Number(parameter.IsActive) === 1
? '<span class="badge bg-success">Active</span>'
: '<span class="badge bg-secondary">Inactive</span>'
}
</td>
<td>
<button class="btn btn-outline-primary btn-sm manageComponents"
data-parameterid="${parameter.ParameterID}"
data-standardid="${parameter.StandardID}"
data-parametername="${$('<div>').text(parameter.ParameterName).html()}"
title="Manage sub-parameters"><i class="fas fa-sitemap"></i> Components</button>
<button class="btn btn-warning btn-sm editParameter"
data-ParameterID="${parameter.ParameterID}"
data-matrixid="${parameter.BaseID}"
data-StandardName="${parameter.StandardName}"
data-StandardID="${parameter.StandardID}"
data-ParameterName="${$('<div>').text(parameter.ParameterName).html()}"
data-unitofmeasure="${parameter.UnitOfMeasure}"
data-limits="${parameter.Limits}"
data-MinLimit="${parameter.MinLimit}"
data-MaxLimit="${parameter.MaxLimit}"
data-Method="${parameter.Method}"
data-MRL="${parameter.MRL}"
data-MRLUnit="${parameter.MRLUnit}"
data-Category="${parameter.Category}"
data-AccreditationStatus="${parameter.AccreditationStatus || 'not_accredited'}">
<i class="fas fa-edit"></i>
</button>
<button class="btn btn-sm ${Number(parameter.IsActive) === 1 ? 'btn-outline-danger' : 'btn-outline-success'} toggleParameterStatus"
data-parameterid="${parameter.ParameterID}"
data-standardid="${parameter.StandardID}"
data-isactive="${Number(parameter.IsActive) === 1 ? 1 : 0}"
title="${Number(parameter.IsActive) === 1 ? 'Hide parameter' : 'Activate parameter'}">
<i class="fas ${Number(parameter.IsActive) === 1 ? 'fa-eye-slash' : 'fa-eye'}"></i>
${Number(parameter.IsActive) === 1 ? 'Hide' : 'Activate'}
</button>
</td>
</tr>
`);
});
renderPagination(response.current_page, response.total_pages, standardID);
},
error: function () {
toastr.error('Failed to fetch parameters.');
}
});
}

function renderPagination(currentPage, totalPages, standardID = null) {
const pagination = $('#pagination');
pagination.empty();

currentPage = parseInt(currentPage, 10) || 1;
totalPages = parseInt(totalPages, 10) || 0;
standardID = parseInt(standardID, 10) || 0;

if (totalPages <= 1 || standardID <= 0) {
return;
}

pagination.append(`
<li class="page-item ${currentPage <= 1 ? 'disabled' : ''}">
<a class="page-link" href="#" data-page="${currentPage - 1}" data-standard="${standardID}">Previous</a>
</li>
`);

for (let i = 1; i <= totalPages; i++) {
pagination.append(`
<li class="page-item ${i === currentPage ? 'active' : ''}">
<a class="page-link" href="#" data-page="${i}" data-standard="${standardID}">${i}</a>
</li>
`);
}

pagination.append(`
<li class="page-item ${currentPage >= totalPages ? 'disabled' : ''}">
<a class="page-link" href="#" data-page="${currentPage + 1}" data-standard="${standardID}">Next</a>
</li>
`);
}

$('#parameterAccreditationFilter').on('change', function () {
  const standardID = parseInt($('#addParameterBtn').attr('data-id'), 10) || 0;
  if (standardID > 0) fetchParameters(standardID, 1);
});

$(document).off('click', '#pagination .page-link').on('click', '#pagination .page-link', function (e) {
e.preventDefault();
const page = parseInt($(this).data('page'), 10);
const standardID = parseInt($(this).data('standard'), 10);
if (!Number.isInteger(page) || page < 1 || !Number.isInteger(standardID) || standardID < 1) {
return;
}
fetchParameters(standardID, page);
});

});
</script>
