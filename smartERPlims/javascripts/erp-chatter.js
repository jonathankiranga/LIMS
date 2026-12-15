(function () {
    'use strict';
    var root = document.getElementById('erpChatter');
    if (!root || root.getAttribute('data-initialized') === '1') return;
    root.setAttribute('data-initialized', '1');

    var documentType = root.getAttribute('data-document-type');
    var entryNo = root.getAttribute('data-entryno');
    var formId = root.getAttribute('data-form-id');
    var list = document.getElementById('erpChatterList');
    var status = document.getElementById('erpChatterStatus');
    var currentTab = 'messages';
    var cache = {messages: [], activities: []};

    function request(action, data, done) {
        var xhr = new XMLHttpRequest();
        var payload = data || {};
        payload.action = action;
        payload.document_type = documentType;
        payload.entryno = entryNo;
        payload.FormID = formId;
        xhr.open('POST', 'includes/ERPChatterAjax.php', true);
        xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded; charset=UTF-8');
        xhr.onreadystatechange = function () {
            if (xhr.readyState !== 4) return;
            var response;
            try { response = JSON.parse(xhr.responseText); }
            catch (e) { done({status: 'error', message: 'Invalid server response.'}); return; }
            done(response);
        };
        var fields = [];
        Object.keys(payload).forEach(function (key) {
            fields.push(encodeURIComponent(key) + '=' + encodeURIComponent(payload[key] == null ? '' : payload[key]));
        });
        xhr.send(fields.join('&'));
    }

    function escapeHtml(value) {
        return String(value == null ? '' : value).replace(/[&<>"']/g, function (ch) {
            return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[ch];
        });
    }

    function renderMessages(messages, historyOnly) {
        var rows = messages.filter(function (item) {
            return historyOnly ? item.message_type === 'system' : item.message_type !== 'system';
        });
        if (!rows.length) return '<div class="erp-chatter-empty">No ' + (historyOnly ? 'history' : 'messages') + ' recorded yet.</div>';
        return rows.map(function (item) {
            return '<article class="erp-chatter-item"><div class="erp-chatter-item-head"><span><strong>' + escapeHtml(item.created_by) + '</strong> · ' + escapeHtml(item.created_at) + '</span><span class="erp-chatter-kind ' + escapeHtml(item.message_type) + '">' + escapeHtml(item.message_type) + '</span></div><div class="erp-chatter-item-body">' + escapeHtml(item.message) + '</div></article>';
        }).join('');
    }

    function renderActivities(items) {
        if (!items.length) return '<div class="erp-chatter-empty">No activities scheduled.</div>';
        return items.map(function (item) {
            var meta = 'Assigned to: ' + (item.assigned_name || 'Unassigned') + ' · Due: ' + (item.due_at || 'No due date') + ' · ' + item.status;
            var action = item.status === 'open' ? '<div class="erp-chatter-activity-actions"><button type="button" data-complete-activity="' + Number(item.id) + '">Mark done</button></div>' : '';
            return '<article class="erp-chatter-item"><div class="erp-chatter-item-head"><strong>' + escapeHtml(item.subject) + '</strong><span class="erp-chatter-kind">' + escapeHtml(item.activity_type) + '</span></div><div class="erp-chatter-item-body">' + escapeHtml(item.description || '') + '</div><div class="erp-chatter-activity-meta">' + escapeHtml(meta) + '</div>' + action + '</article>';
        }).join('');
    }

    function render() {
        if (currentTab === 'messages') {
            document.getElementById('erpChatterActivityForm').hidden = true;
            document.querySelector('.erp-chatter-compose').hidden = false;
            list.innerHTML = renderMessages(cache.messages, false);
        } else if (currentTab === 'history') {
            document.getElementById('erpChatterActivityForm').hidden = true;
            document.querySelector('.erp-chatter-compose').hidden = true;
            list.innerHTML = renderMessages(cache.messages, true);
        } else {
            document.querySelector('.erp-chatter-compose').hidden = true;
            document.getElementById('erpChatterActivityForm').hidden = false;
            list.innerHTML = renderActivities(cache.activities);
        }
        Array.prototype.forEach.call(root.querySelectorAll('[data-chatter-tab]'), function (button) {
            button.classList.toggle('active', button.getAttribute('data-chatter-tab') === currentTab);
        });
    }

    function load() {
        list.innerHTML = '<div class="erp-chatter-loading">Loading Chatter…</div>';
        request('list', {}, function (response) {
            if (response.status !== 'success') {
                list.innerHTML = '<div class="erp-chatter-empty">' + escapeHtml(response.message || 'Unable to load Chatter.') + '</div>';
                return;
            }
            cache.messages = response.messages || [];
            cache.activities = response.activities || [];
            var assigneeSelect = document.getElementById('erpChatterActivityAssignee');
            if (assigneeSelect && response.users) {
                var currentAssignee = assigneeSelect.value;
                assigneeSelect.innerHTML = '<option value="">Unassigned</option>' + response.users.map(function (user) {
                    return '<option value="' + escapeHtml(user.userid) + '">' + escapeHtml(user.realname || user.userid) + '</option>';
                }).join('');
                assigneeSelect.value = currentAssignee;
            }
            render();
        });
    }

    root.addEventListener('click', function (event) {
        var tab = event.target.closest ? event.target.closest('[data-chatter-tab]') : null;
        if (tab) {
            currentTab = tab.getAttribute('data-chatter-tab');
            render();
            return;
        }
        var complete = event.target.closest ? event.target.closest('[data-complete-activity]') : null;
        if (complete) {
            request('complete_activity', {activity_id: complete.getAttribute('data-complete-activity')}, function (response) {
                status.textContent = response.message || '';
                if (response.status === 'success') load();
            });
        }
    });

    document.getElementById('erpChatterSend').addEventListener('click', function () {
        var message = document.getElementById('erpChatterMessage').value.trim();
        var type = root.querySelector('input[name="erpChatterType"]:checked').value;
        if (!message) { status.textContent = 'Enter a message first.'; return; }
        this.disabled = true;
        request('post_message', {message: message, message_type: type}, function (response) {
            document.getElementById('erpChatterSend').disabled = false;
            status.textContent = response.message || '';
            if (response.status === 'success') {
                document.getElementById('erpChatterMessage').value = '';
                currentTab = 'messages';
                load();
            }
        });
    });

    document.getElementById('erpChatterActivityCreate').addEventListener('click', function () {
        var subject = document.getElementById('erpChatterActivitySubject').value.trim();
        if (!subject) { status.textContent = 'Enter an activity title.'; return; }
        this.disabled = true;
        request('create_activity', {
            subject: subject,
            description: document.getElementById('erpChatterActivityDescription').value,
            assigned_to: document.getElementById('erpChatterActivityAssignee').value,
            due_at: document.getElementById('erpChatterActivityDue').value
        }, function (response) {
            document.getElementById('erpChatterActivityCreate').disabled = false;
            status.textContent = response.message || '';
            if (response.status === 'success') {
                document.getElementById('erpChatterActivitySubject').value = '';
                document.getElementById('erpChatterActivityDescription').value = '';
                document.getElementById('erpChatterActivityAssignee').value = '';
                document.getElementById('erpChatterActivityDue').value = '';
                currentTab = 'activities';
                load();
            }
        });
    });

    load();
}());
