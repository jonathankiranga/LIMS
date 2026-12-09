<?php
include('includes/session.inc');

$Title = _('Employee Leave Schedule');

/*
 * AJAX data endpoint. Use current leave application records so employee
 * submissions and approval decisions appear on the wallchart.
 */
if (isset($_GET['action']) && $_GET['action'] === 'load_schedule') {
    header('Content-Type: application/json; charset=utf-8');

    $year = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');
    $month = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('n');

    if ($year < 2000 || $year > 2100 || $month < 1 || $month > 12) {
        http_response_code(400);
        echo json_encode(array('success' => false, 'message' => 'Invalid month or year.'));
        exit;
    }

    $monthStart = sprintf('%04d-%02d-01', $year, $month);
    $monthEnd = date('Y-m-t', strtotime($monthStart));
    $monthStartSql = DB_escape_string($monthStart);
    $monthEndSql = DB_escape_string($monthEnd);

    $sql = "SELECT
                la.application_ref AS refno,
                la.pfno,
                la.handover_to AS handover,
                la.from_date AS leavedue,
                la.to_date AS leavend,
                la.applied_days AS days,
                la.leavetype_id AS typeofleave,
                CASE
                    WHEN la.status = 'APPROVED' THEN 1
                    WHEN la.status = 'COMPLETED' THEN 2
                    WHEN la.status IN ('REJECTED', 'CANCELLED') THEN 3
                    ELSE 0
                END AS status,
                CONCAT_WS(' ', e.fname, e.mname, e.lname) AS employee_name,
                e.department,
                d.name AS department_name,
                CONCAT_WS(' ', h.fname, h.mname, h.lname) AS handover_name
            FROM prlleaveapplications la
            INNER JOIN prlemployeemaster e ON e.pf_no = la.pfno
            LEFT JOIN prlemployeemaster h ON h.pf_no = la.handover_to
            LEFT JOIN prldepartments d ON d.code = e.department
            WHERE la.status <> 'CANCELLED'
              AND la.from_date < DATE_ADD('$monthEndSql', INTERVAL 1 DAY)
              AND la.to_date >= '$monthStartSql'
            ORDER BY d.name, employee_name, la.from_date";

    $result = DB_query($sql, $db);
    $entries = array();

    while ($row = DB_fetch_array($result)) {
        $entries[] = array(
            'refno' => $row['refno'],
            'pfno' => $row['pfno'],
            'employee_name' => trim($row['employee_name']),
            'department' => isset($row['department']) ? $row['department'] : '',
            'department_name' => isset($row['department_name']) && $row['department_name'] !== '' ? $row['department_name'] : 'Unassigned',
            'handover_name' => isset($row['handover_name']) ? trim($row['handover_name']) : '',
            'start_date' => substr($row['leavedue'], 0, 10),
            'end_date' => substr($row['leavend'], 0, 10),
            'days' => (int)$row['days'],
            'leave_type_id' => (int)$row['typeofleave'],
            'status' => (int)$row['status']
        );
    }

    echo json_encode(array(
        'success' => true,
        'year' => $year,
        'month' => $month,
        'days_in_month' => (int)date('t', strtotime($monthStart)),
        'entries' => $entries
    ));
    exit;
}

include('includes/header.inc');
?>

<style>
.leave-wallchart { margin: 18px 0 28px; color: #263445; }
.leave-wallchart .lw-toolbar { display:flex; flex-wrap:wrap; align-items:end; gap:12px; padding:16px; background:#f5f8fc; border:1px solid #dce5ef; border-radius:8px; }
.leave-wallchart .lw-control label { display:block; font-weight:600; margin-bottom:5px; }
.leave-wallchart .lw-control select,
.leave-wallchart .lw-control input { min-width:145px; height:36px; padding:6px 9px; border:1px solid #cbd5e1; border-radius:5px; background:#fff; }
.leave-wallchart .lw-actions { display:flex; gap:7px; flex-wrap:wrap; }
.leave-wallchart .lw-btn { height:36px; padding:7px 12px; border:1px solid #b9c8d8; border-radius:5px; background:#fff; color:#263445; cursor:pointer; }
.leave-wallchart .lw-btn-primary { background:#245b91; border-color:#245b91; color:#fff; }
.leave-wallchart .lw-summary { display:flex; flex-wrap:wrap; gap:10px; margin:14px 0; }
.leave-wallchart .lw-stat { min-width:135px; padding:10px 14px; border:1px solid #e0e7ef; border-radius:7px; background:#fff; }
.leave-wallchart .lw-stat strong { display:block; font-size:21px; }
.leave-wallchart .lw-legend { display:flex; flex-wrap:wrap; gap:14px; margin:12px 0; font-size:12px; }
.leave-wallchart .lw-legend span:before { content:''; display:inline-block; width:11px; height:11px; margin-right:5px; border-radius:3px; vertical-align:-1px; }
.leave-wallchart .lw-legend .approved:before { background:#25865a; }
.leave-wallchart .lw-legend .pending:before { background:#e0a126; }
.leave-wallchart .lw-legend .completed:before { background:#64748b; }
.leave-wallchart .lw-legend .rejected:before { background:#c84b4b; }
.leave-wallchart .lw-scroll { overflow:auto; border:1px solid #dce5ef; border-radius:8px; background:#fff; }
.leave-wallchart .lw-grid { min-width:1050px; }
.leave-wallchart .lw-row { display:grid; grid-template-columns:250px minmax(800px,1fr); min-height:43px; border-bottom:1px solid #edf1f5; }
.leave-wallchart .lw-row:last-child { border-bottom:0; }
.leave-wallchart .lw-name { position:sticky; left:0; z-index:3; display:flex; flex-direction:column; justify-content:center; padding:5px 10px; background:#fff; border-right:1px solid #e5ebf2; }
.leave-wallchart .lw-name strong { font-size:13px; }
.leave-wallchart .lw-name small { color:#718096; font-size:11px; }
.leave-wallchart .lw-days { position:relative; display:grid; grid-template-columns:repeat(var(--days), minmax(25px,1fr)); min-height:43px; background-image:linear-gradient(to right, #edf1f5 1px, transparent 1px); background-size:calc(100% / var(--days)) 100%; }
.leave-wallchart .lw-day-head { min-height:43px; background:#f7f9fc; }
.leave-wallchart .lw-day-head .lw-days { min-height:43px; align-items:center; text-align:center; font-size:11px; color:#526174; }
.leave-wallchart .lw-day-head .lw-name { font-weight:700; background:#f7f9fc; }
.leave-wallchart .lw-department { padding:8px 12px; background:#eaf1f8; color:#244765; font-weight:700; border-bottom:1px solid #d7e2ee; }
.leave-wallchart .lw-bar { position:absolute; top:8px; height:27px; display:flex; align-items:center; overflow:hidden; padding:0 7px; border-radius:5px; color:#fff; font-size:11px; font-weight:600; white-space:nowrap; text-overflow:ellipsis; box-shadow:0 1px 2px rgba(0,0,0,.12); cursor:pointer; }
.leave-wallchart .lw-bar.approved { background:#25865a; }
.leave-wallchart .lw-bar.pending { background:#d99719; color:#29200d; }
.leave-wallchart .lw-bar.completed { background:#64748b; }
.leave-wallchart .lw-bar.rejected { background:#c84b4b; }
.leave-wallchart .lw-empty { padding:28px; text-align:center; color:#718096; }
.leave-wallchart .lw-detail { margin-top:14px; padding:14px; border:1px solid #dce5ef; border-radius:7px; background:#f8fafc; }
.leave-wallchart .lw-detail[hidden] { display:none; }
.leave-wallchart .lw-today { position:absolute; z-index:2; top:0; bottom:0; width:2px; background:#e04444; pointer-events:none; }
.leave-wallchart .lw-today:before { content:'TODAY'; position:absolute; top:0; left:3px; color:#c53030; font-size:9px; font-weight:700; }
@media print {
    body { background:#fff !important; }
    .leave-wallchart .lw-toolbar, .leave-wallchart .lw-actions, .leave-wallchart .lw-detail { display:none !important; }
    .leave-wallchart .lw-scroll { overflow:visible; border:0; }
    .leave-wallchart .lw-grid { min-width:0; }
    .leave-wallchart .lw-row { grid-template-columns:190px minmax(0,1fr); break-inside:avoid; }
    .leave-wallchart .lw-name { position:static; }
    .leave-wallchart .lw-bar { print-color-adjust:exact; -webkit-print-color-adjust:exact; }
}
</style>

<div class="leave-wallchart" id="leaveWallchart">
    <div class="lw-toolbar">
        <div class="lw-control">
            <label for="lw-month">Month</label>
            <select id="lw-month">
                <?php
                $monthNames = array(1=>'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December');
                foreach ($monthNames as $monthNo => $monthName) {
                    echo '<option value="' . $monthNo . '"' . ((int)date('n') === $monthNo ? ' selected="selected"' : '') . '>' . $monthName . '</option>';
                }
                ?>
            </select>
        </div>
        <div class="lw-control">
            <label for="lw-year">Year</label>
            <select id="lw-year">
                <?php
                $currentYear = (int)date('Y');
                for ($y = $currentYear - 3; $y <= $currentYear + 2; $y++) {
                    echo '<option value="' . $y . '"' . ($y === $currentYear ? ' selected="selected"' : '') . '>' . $y . '</option>';
                }
                ?>
            </select>
        </div>
        <div class="lw-control">
            <label for="lw-department">Department</label>
            <select id="lw-department"><option value="">All departments</option></select>
        </div>
        <div class="lw-control">
            <label for="lw-search">Find employee</label>
            <input type="search" id="lw-search" placeholder="Name or payroll ID">
        </div>
        <div class="lw-actions">
            <button type="button" class="lw-btn" id="lw-prev">&laquo; Previous</button>
            <button type="button" class="lw-btn" id="lw-today">Today</button>
            <button type="button" class="lw-btn" id="lw-next">Next &raquo;</button>
            <button type="button" class="lw-btn lw-btn-primary" id="lw-print">Print wallchart</button>
        </div>
    </div>

    <div class="lw-summary">
        <div class="lw-stat"><strong id="lw-total">0</strong><span>Leave records</span></div>
        <div class="lw-stat"><strong id="lw-approved">0</strong><span>Approved</span></div>
        <div class="lw-stat"><strong id="lw-pending">0</strong><span>Pending</span></div>
        <div class="lw-stat"><strong id="lw-people">0</strong><span>Employees affected</span></div>
    </div>

    <div class="lw-legend">
        <span class="approved">Approved</span>
        <span class="pending">Pending</span>
        <span class="completed">Completed</span>
        <span class="rejected">Rejected</span>
    </div>

    <div class="lw-scroll">
        <div class="lw-grid" id="lw-grid" aria-live="polite">
            <div class="lw-empty">Loading leave schedule...</div>
        </div>
    </div>
    <div class="lw-detail" id="lw-detail" hidden></div>
</div>

<script>
(function($) {
    'use strict';

    var monthNames = ['January','February','March','April','May','June','July','August','September','October','November','December'];
    var scheduleEntries = [];
    var dayCount = 0;

    function escapeHtml(value) {
        return $('<div>').text(value === null || value === undefined ? '' : String(value)).html();
    }

    function statusInfo(status) {
        status = parseInt(status, 10);
        if (status === 1) return {name:'Approved', css:'approved'};
        if (status === 2) return {name:'Completed', css:'completed'};
        if (status === 3) return {name:'Rejected', css:'rejected'};
        return {name:'Pending', css:'pending'};
    }

    function selectedYear() { return parseInt($('#lw-year').val(), 10); }
    function selectedMonth() { return parseInt($('#lw-month').val(), 10); }

    function loadSchedule() {
        $('#lw-grid').html('<div class="lw-empty">Loading leave schedule...</div>');
        $('#lw-detail').prop('hidden', true);

        $.ajax({
            url: window.location.pathname,
            method: 'GET',
            dataType: 'json',
            cache: false,
            data: {action:'load_schedule', year:selectedYear(), month:selectedMonth()}
        }).done(function(response) {
            if (!response || !response.success) {
                $('#lw-grid').html('<div class="lw-empty">The leave schedule could not be loaded.</div>');
                return;
            }
            scheduleEntries = response.entries || [];
            dayCount = parseInt(response.days_in_month, 10) || 30;
            populateDepartments();
            renderWallchart();
        }).fail(function(xhr) {
            var message = 'Unable to load the leave schedule.';
            if (xhr.responseJSON && xhr.responseJSON.message) message = xhr.responseJSON.message;
            $('#lw-grid').html('<div class="lw-empty">' + escapeHtml(message) + '</div>');
        });
    }

    function populateDepartments() {
        var current = $('#lw-department').val() || '';
        var departments = {};
        $.each(scheduleEntries, function(_, entry) {
            departments[entry.department] = entry.department_name || 'Unassigned';
        });
        var options = '<option value="">All departments</option>';
        var keys = Object.keys(departments).sort(function(a,b) {
            return departments[a].localeCompare(departments[b]);
        });
        $.each(keys, function(_, key) {
            options += '<option value="' + escapeHtml(key) + '">' + escapeHtml(departments[key]) + '</option>';
        });
        $('#lw-department').html(options);
        if (departments[current] !== undefined) $('#lw-department').val(current);
    }

    function filteredEntries() {
        var department = $('#lw-department').val() || '';
        var search = $.trim($('#lw-search').val() || '').toLowerCase();
        return $.grep(scheduleEntries, function(entry) {
            var departmentMatch = !department || String(entry.department) === department;
            var haystack = (entry.employee_name + ' ' + entry.pfno).toLowerCase();
            return departmentMatch && (!search || haystack.indexOf(search) !== -1);
        });
    }

    function renderWallchart() {
        var entries = filteredEntries();
        var year = selectedYear();
        var month = selectedMonth();
        var firstDay = new Date(year, month - 1, 1);
        var today = new Date();
        var isCurrentMonth = today.getFullYear() === year && today.getMonth() + 1 === month;
        var html = '<div class="lw-row lw-day-head"><div class="lw-name">Employee / Payroll ID</div><div class="lw-days" style="--days:' + dayCount + '">';
        for (var day = 1; day <= dayCount; day++) {
            var date = new Date(year, month - 1, day);
            var weekend = date.getDay() === 0 || date.getDay() === 6;
            html += '<div style="' + (weekend ? 'background:#edf2f7;' : '') + '">' + day + '</div>';
        }
        html += '</div></div>';

        var groups = {};
        $.each(entries, function(_, entry) {
            var group = entry.department_name || 'Unassigned';
            if (!groups[group]) groups[group] = [];
            groups[group].push(entry);
        });
        var groupNames = Object.keys(groups).sort();

        if (!entries.length) {
            $('#lw-total').text('0');
            $('#lw-approved').text('0');
            $('#lw-pending').text('0');
            $('#lw-people').text('0');
            $('#lw-grid').html(html + '<div class="lw-empty">No leave records were found for this month and filter selection.</div>');
            return;
        }

        var people = {};
        var approved = 0;
        var pending = 0;

        $.each(groupNames, function(_, groupName) {
            html += '<div class="lw-department">' + escapeHtml(groupName) + '</div>';
            $.each(groups[groupName], function(_, entry) {
                people[entry.pfno] = true;
                var status = statusInfo(entry.status);
                if (status.css === 'approved') approved++;
                if (status.css === 'pending') pending++;

                var start = new Date(entry.start_date + 'T00:00:00');
                var end = new Date(entry.end_date + 'T00:00:00');
                var visibleStart = Math.max(1, start.getFullYear() === year && start.getMonth() + 1 === month ? start.getDate() : 1);
                var visibleEnd = Math.min(dayCount, end.getFullYear() === year && end.getMonth() + 1 === month ? end.getDate() : dayCount);
                if (isNaN(start.getTime()) || isNaN(end.getTime()) || visibleEnd < visibleStart) return;

                var left = ((visibleStart - 1) / dayCount) * 100;
                var width = ((visibleEnd - visibleStart + 1) / dayCount) * 100;
                var label = status.name + ' · ' + entry.days + ' day(s)';
                var details = 'Employee: ' + entry.employee_name +
                    '\nPayroll ID: ' + entry.pfno +
                    '\nLeave dates: ' + entry.start_date + ' to ' + entry.end_date +
                    '\nDays: ' + entry.days +
                    '\nStatus: ' + status.name +
                    '\nHandover: ' + (entry.handover_name || 'Not recorded') +
                    '\nReference: ' + entry.refno;

                html += '<div class="lw-row"><div class="lw-name"><strong>' + escapeHtml(entry.employee_name) +
                    '</strong><small>' + escapeHtml(entry.pfno) + '</small></div><div class="lw-days" style="--days:' + dayCount + '">';
                if (isCurrentMonth && today.getDate() >= visibleStart && today.getDate() <= visibleEnd) {
                    html += '<div class="lw-today" style="left:' + (((today.getDate() - 1) / dayCount) * 100) + '%"></div>';
                }
                html += '<div class="lw-bar ' + status.css + '" tabindex="0" role="button" title="' + escapeHtml(details) +
                    '" data-details="' + escapeHtml(details) + '" style="left:' + left + '%;width:' + width + '%">' +
                    escapeHtml(label) + '</div></div></div>';
            });
        });

        $('#lw-total').text(entries.length);
        $('#lw-approved').text(approved);
        $('#lw-pending').text(pending);
        $('#lw-people').text(Object.keys(people).length);
        $('#lw-grid').html(html);
    }

    $(document).on('click keydown', '.lw-bar', function(event) {
        if (event.type === 'keydown' && event.key !== 'Enter' && event.key !== ' ') return;
        event.preventDefault();
        var details = $(this).attr('data-details') || '';
        $('#lw-detail').text(details).prop('hidden', false);
    });

    $('#lw-month, #lw-year').on('change', loadSchedule);
    $('#lw-department, #lw-search').on('change keyup', renderWallchart);

    $('#lw-prev').on('click', function() {
        var date = new Date(selectedYear(), selectedMonth() - 2, 1);
        $('#lw-year').val(date.getFullYear());
        $('#lw-month').val(date.getMonth() + 1);
        loadSchedule();
    });
    $('#lw-next').on('click', function() {
        var date = new Date(selectedYear(), selectedMonth(), 1);
        $('#lw-year').val(date.getFullYear());
        $('#lw-month').val(date.getMonth() + 1);
        loadSchedule();
    });
    $('#lw-today').on('click', function() {
        var now = new Date();
        $('#lw-year').val(now.getFullYear());
        $('#lw-month').val(now.getMonth() + 1);
        $('#lw-search').val('');
        loadSchedule();
    });
    $('#lw-print').on('click', function() { window.print(); });

    loadSchedule();
})(jQuery);
</script>

<?php include('includes/footer.inc'); ?>
