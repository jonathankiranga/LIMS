<link href="css/labresultsstyling.css" rel="stylesheet" type="text/css"/>

<div class="grid-container">
    <div class="filter-bar">
        <input type="text" id="filterValue" placeholder="Enter search term...">
        <select id="filterColumn">
            <option value="">Select Filter...</option>
            <option value="SampleID">Sample ID</option>
            <option value="ParameterName">Parameter</option>
        </select>
        <button onclick="loadGrid()">Search</button>
        
        <div id="globalResultTypeWrapper" style="display:none; margin:10px 0;">
          <label for="globalResultType">Global Result Type: </label>
          <select id="globalResultType">
            <option value="" disabled selected>Select a result type</option>
            <option value="quantitativeField">Quantitative Result</option>
            <option value="qualitativeField">Qualitative Result</option>
            <option value="rangeField">Range Result</option>
          </select>
        </div>
    </div>

    <div class="table-wrapper">
      <table id="resultsGrid" class="table table-bordered table-striped">
        <thead>
          <tr>
            <th>Sample ID</th>
            <th>Parameter</th>
            <th>Result Type</th>
            <th>Units</th>
            <th>Result Input</th>
            <th>
                Action 
                <span id="saveSpinner" style="display:none; margin-left:10px; color: #007bff;">
                    <i class="fas fa-spinner fa-spin"></i> Saving...
                </span>
            </th>
         </tr>
        </thead>
        <tbody></tbody>
      </table>
    </div>

    <div class="pagination" id="pagination"></div>
</div>


<script>
var currentPage = 1;
var qualitativeResultOptions = [];
var qualitativeOptionsLoaded = false;

function loadQualitativeOptions(callback) {
    $.ajax({
        url: 'ajax/get_qualitative_result_options.php',
        type: 'GET',
        dataType: 'json',
        cache: false,
        success: function(response) {
            if (response && response.success && Array.isArray(response.options)) {
                qualitativeResultOptions = response.options;
                qualitativeOptionsLoaded = true;
            } else {
                qualitativeResultOptions = [];
                qualitativeOptionsLoaded = false;
                console.error('Could not load qualitative result options:', response && response.message);
            }
        },
        error: function(xhr) {
            qualitativeResultOptions = [];
            qualitativeOptionsLoaded = false;
            console.error('Could not load qualitative result options:', xhr.responseText);
        },
        complete: function() {
            if (typeof callback === 'function') callback();
        }
    });
}

// Bind filter & global result type
function bindFilter() {
    $('#filterColumn').on('change', function() {
        if ($(this).val() === 'ParameterName') {
            $('#globalResultTypeWrapper').show();
        } else {
            $('#globalResultTypeWrapper').hide();
        }
    });

    $('#globalResultType').on('change', function() {
        const value = $(this).val();
        if (!value) return;
        $('#resultsGrid tbody select.result-type').val(value).trigger('change');
    });
}

// Load grid
function loadGrid(page = 1) {
    currentPage = page;
    const filterColumn = $('#filterColumn').val() || '';
    const filterValue  = $('#filterValue').val() || '';
    const category     =  'microbiological';

    $.post('ajax/getGridData.php', {
        page: page,
        filterColumn: filterColumn,
        filterValue: filterValue,
        category: category
    }, function(payload) {
        const $tbody = $('#resultsGrid tbody').empty();

        if (!payload.data || payload.data.length === 0) {
            $tbody.html('<tr><td colspan="6">No pending results</td></tr>');
            renderPagination(0, 1);
            return;
        }

        payload.data.forEach(row => $tbody.append(renderRow(row)));
        renderPagination(payload.pagination?.total || 1, payload.pagination?.current || 1);
    }, 'json').fail(err => console.error('loadGrid error:', err));
}

// Render row
function renderRow(row) {
    if (Array.isArray(row.components) && row.components.length > 0) {
        return renderComponentRows(row);
    }
    return renderSingleResultRow(row, false);
}

function createComponentToggle(parentID, componentCount) {
    const $toggle = $('<button>', {
        type: 'button',
        class: 'component-toggle',
        'aria-expanded': 'false'
    }).text('Show components (' + componentCount + ')');

    $toggle.on('click', function() {
        const isExpanded = $(this).attr('aria-expanded') === 'true';
        const $componentRows = $('#resultsGrid tbody tr[data-component-parent="' + parentID + '"]');
        if (isExpanded) {
            $componentRows.hide();
            $(this).attr('aria-expanded', 'false').text('Show components (' + componentCount + ')');
        } else {
            $componentRows.show();
            $(this).attr('aria-expanded', 'true').text('Hide components (' + componentCount + ')');
        }
    });

    return $toggle;
}

function renderComponentRows(parent) {
    const rows = [];
    const mode = parent.ParentResultMode || 'grouping';
    const parentID = String(parent.resultsID);
    const toggle = createComponentToggle(parentID, parent.components.length);

    if (mode === 'independent') {
        const $parentRow = renderSingleResultRow(parent, false);
        $parentRow.addClass('component-parent-row');
        $parentRow.children().eq(1).append(toggle);
        rows.push($parentRow);
    } else {
        const label = mode === 'calculated'
            ? parent.ParameterName + ' — calculated from components'
            : parent.ParameterName;
        const $heading = $('<tr>', {class:'component-parent-heading'});
        $heading.append($('<td>').text(parent.SampleID));
        const $labelCell = $('<td>', {colspan:5});
        $labelCell.append($('<strong>').text(label), toggle);
        rows.push($heading.append($labelCell));
    }

    parent.components.forEach(component => {
        const componentRow = {
            resultsID: parent.resultsID,
            SampleID: parent.SampleID,
            ParameterName: component.ComponentName + (Number(component.IsMandatory) === 1 ? ' *' : ' (optional)'),
            ResultType: component.ResultType,
            UnitOfMeasure: component.UnitOfMeasure,
            Limits: component.Limits,
            HasAuditTrail: false,
            ComponentResultID: component.ComponentResultID,
            ComponentStatusID: Number(component.StatusID || 1)
        };
        const $row = renderSingleResultRow(componentRow, true);
        $row.attr('data-component-parent', parentID).hide();
        const status = Number(component.StatusID || 1);
        let existingValue = '';
        if (component.ResultType === 'quantitativeField') existingValue = component.MRL_Result || component.ResultStatus || '';
        else if (component.ResultType === 'qualitativeField') existingValue = component.ResultStatus || '';
        else if (component.ResultType === 'rangeField') existingValue = component.RangeResult || component.ResultStatus || '';
        if (existingValue !== '') {
            const $resultControl = $row.find('.result-value');
            if (existingValue === 'Not tested') {
                if ($resultControl.is('select') && !$resultControl.find('option[value="Not tested"]').length) {
                    $resultControl.append($('<option>').val('Not tested').text('Not tested'));
                } else if ($resultControl.attr('type') === 'number') {
                    $resultControl.attr('type', 'text');
                }
            }
            $resultControl.val(existingValue);
        }
        $row.attr('data-existing-value', existingValue !== '' ? '1' : '0');
        $row.attr('data-saved-value', existingValue);

        if (status >= 2) {
            let savedValue = '';
            if (component.ResultType === 'quantitativeField') savedValue = component.MRL_Result || component.ResultStatus || '';
            else if (component.ResultType === 'qualitativeField') savedValue = component.ResultStatus || '';
            else if (component.ResultType === 'rangeField') savedValue = component.RangeResult || '';
            $row.find('.result-value').val(savedValue).prop('disabled', true);
            $row.find('.result-type').prop('disabled', true);
            $row.children().eq(5).empty().append(
                $('<span>', {class:'badge bg-secondary'}).text(status === 2 ? 'Submitted for review' : 'Reviewed')
            );
        }
        rows.push($row);
    });

    return rows;
}

function renderSingleResultRow(row, isComponent) {
    const $tr = $('<tr>').attr({
        'data-resultsid': row.resultsID,
        'data-componentresultid': isComponent ? row.ComponentResultID : '',
        'data-sampleid': row.SampleID,
        'data-parametername': row.ParameterName,
        'data-resulttype': row.ResultType || '',
        'data-limits': row.Limits || '',
        'data-unit': row.UnitOfMeasure || '',
        'data-parentresultmode': row.ParentResultMode || '',
        'data-has-audit': row.HasAuditTrail ? '1' : '0'
    });
    if (isComponent) $tr.addClass('component-result-row');

    const $tdSample = $('<td>').text(isComponent ? '↳' : row.SampleID);
    const $tdParam  = $('<td>').text(row.ParameterName);
    if ((isComponent || row.ParentResultMode) && row.Method) $tdParam.append($('<small>').addClass('d-block text-muted').text(row.Method));
    const $tdType   = $('<td>');
    const $tdUnits  = $('<td>').text(row.UnitOfMeasure || '');
    const $tdInput  = $('<td>');
    const $tdAction = $('<td>');

    const $sel = $('<select>', { class: 'result-type' }).html(`
        <option value="">-- Select --</option>
        <option value="quantitativeField">Quantitative</option>
        <option value="qualitativeField">Qualitative</option>
        <option value="rangeField">Range</option>
    `).on('change', function() {
        showRowEditor($tr, $(this).val());
    });

    const $continueBtn = $('<button>', { class: 'btn-save-row btn-save-continue', title: 'Record in audit trail and keep pending' })
        .html('<i class="fas fa-save"></i> Save and Continue')
        .on('click', function() { prepareSave($tr, 'continue'); });
    const $reviewBtn = $('<button>', { class: 'btn-save-row btn-save-review', title: 'Save and send for review' })
        .html('<i class="fas fa-check"></i> Save and Review')
        .on('click', function() { prepareSave($tr, 'review'); });

    $tdType.append($sel);
    $tdAction.append($continueBtn, $('<br>'), $reviewBtn);
    $tr.append($tdSample, $tdParam, $tdType, $tdUnits, $tdInput, $tdAction);

    if (row.ResultType) {
        $sel.val(row.ResultType);
        showRowEditor($tr, row.ResultType);
        if (!isComponent && row.ParentResultMode) {
            const parentValue = row.ResultType === 'quantitativeField'
                ? (row.MRL_Result || '')
                : (row.ResultType === 'qualitativeField' ? (row.ResultStatus || '') : (row.RangeResult || ''));
            if (parentValue !== '') $tr.find('.result-value').val(parentValue);
            $tr.attr('data-existing-value', parentValue !== '' ? '1' : '0');
            $tr.attr('data-saved-value', parentValue);
        }
    }

    return $tr;
}

function showRowEditor($tr, type) {
    const $tdInput = $tr.children().eq(4).empty();
    let $input;
//// 'ND','Absent','Detected','Below Limit','Detected Range','Trace','Above Limit','Inconclusive','Error','Invalid'
    if (type === 'quantitativeField') {
        $input = $('<input>', { type: 'number', class: 'result-value form-control', placeholder: 'Enter value' });
    } else if (type === 'qualitativeField') {
        $input = $('<select>', { class: 'result-value form-control' });
        $input.append($('<option>', { value: '' }).text(
            qualitativeOptionsLoaded ? '-- Select --' : 'Qualitative options unavailable'
        ));
        if (qualitativeOptionsLoaded) {
            qualitativeResultOptions.forEach(function(option) {
                $input.append(
                    $('<option>').val(option.value).text(option.label)
                );
            });
        }
    } else if (type === 'rangeField') {
        $input = $('<input>', { type: 'text', class: 'result-value form-control', placeholder: 'e.g. <2 or 1-5' });
    }
    
    $tdInput.append($input);
    if ($tr.attr('data-has-audit') === '1') applyLimitTooltip($tr);
}

// Prepare data for saving
function prepareSave($tr, saveAction) {
    const resultsid     = $tr.attr('data-resultsid');
    const componentResultID = $tr.attr('data-componentresultid') || '';
    const sampleID      = $tr.attr('data-sampleid');
    const parameterName = $tr.attr('data-parametername');
    const resultType    = $tr.find('.result-type').val();
    const resultValue   = $tr.find('.result-value').val();

    if (!resultType || resultValue === '' || resultValue === null) {
        alert('Please select a result type and enter a value.');
        return;
    }

    let correctionReason = '';
    const previousValue = String($tr.attr('data-saved-value') || '');
    if ((componentResultID || $tr.attr('data-parentresultmode') === 'independent') &&
        previousValue !== '' && previousValue !== String(resultValue)) {
        correctionReason = prompt('This component already has a result from an earlier analysis. Enter the reason for correcting it:');
        if (correctionReason === null) return;
        if (!correctionReason.trim()) {
            alert('A correction reason is required.');
            return;
        }
    }

    saveResult({
        resultsid,
        componentResultID,
        sampleID,
        parameterName,
        resultType,
        resultValue,
        correctionReason,
        saveAction: saveAction || 'review'
    });
}

function $trForResult(id, componentResultID) {
    const componentKey = String(componentResultID || '');
    return $('#resultsGrid tbody tr').filter(function() {
        return String($(this).attr('data-resultsid')) === String(id)
            && String($(this).attr('data-componentresultid') || '') === componentKey;
    });
}
function applyLimitTooltip($row) {
    const limit = $row.attr('data-limits') || 'Not configured';
    const unit = $row.attr('data-unit') || '';
    $row.find('.result-value').attr('title', 'Standard limit: ' + limit + (unit ? ' ' + unit : ''));
}

// Save result via AJAX
function saveResult(dataObj) {
    $('#saveSpinner').show();

    // Collect extra context from localStorage if needed
    const payload = { ...dataObj };
    for (let i = 0; i < localStorage.length; i++) {
        const key = localStorage.key(i);
        payload[key] = localStorage.getItem(key);
    }

    $.ajax({
        url: 'ajax/submit_test_results.php',
        type: 'POST',
        contentType: 'application/json',
        data: JSON.stringify(payload), // Full JSON conversion
        dataType: 'json',
        success: function(res) {
            $('#saveSpinner').hide();
            if (res.success) {
                const $row = $trForResult(dataObj.resultsid, dataObj.componentResultID);
                $row.addClass('saved-row').attr('data-has-audit', '1');
                applyLimitTooltip($row);
                if (dataObj.saveAction === 'continue' && ($row.attr('data-componentresultid') || $row.attr('data-parentresultmode') === 'independent')) {
                    $row.attr('data-existing-value', '1').attr('data-saved-value', dataObj.resultValue);
                }
                if (dataObj.saveAction === 'review') {
                    loadGrid(currentPage);
                } else {
                    $row.css('background-color', '#d4edda');
                    setTimeout(() => $row.css('background-color', ''), 2000);
                }
            } else {
                alert('Error: ' + (res.message || 'Unknown error'));
            }
        },
        error: function(err) {
            $('#saveSpinner').hide();
            console.error('Save failed:', err);
            alert('Server error occurred.');
        }
    });
}

// Pagination helper
function renderPagination(totalPages, page) {
    const $container = $('#pagination').empty();
    if (totalPages <= 1) return;

    const makeBtn = (label, target, disabled = false, active = false) => {
        return $('<button>', { text: label, disabled: disabled, class: active ? 'active' : '' })
            .on('click', () => loadGrid(target));
    };

    $container.append(makeBtn('«', Math.max(1, page - 1), page === 1));
    for (let i = 1; i <= totalPages; i++) {
        if(i === 1 || i === totalPages || (i >= page - 2 && i <= page + 2)) {
            $container.append(makeBtn(i, i, false, i === page));
        }
    }
    $container.append(makeBtn('»', Math.min(totalPages, page + 1), page === totalPages));
}

$(function() {
    bindFilter();
    loadQualitativeOptions(function() {
        loadGrid(1);
    });
});
</script>