(function (window, document) {
    'use strict';

    var noticeShown = false;

    function currentLoginUrl() {
        var returnTo = window.location.pathname + window.location.search;
        return 'index.php?session_expired=1&return_to=' + encodeURIComponent(returnTo);
    }

    function showExpiredSession(payload) {
        if (noticeShown) return;
        noticeShown = true;
        payload = payload || {};

        var loginUrl = typeof payload.login_url === 'string' && payload.login_url
            ? payload.login_url
            : currentLoginUrl();

        var overlay = document.createElement('div');
        overlay.setAttribute('role', 'dialog');
        overlay.setAttribute('aria-modal', 'true');
        overlay.setAttribute('aria-labelledby', 'crm-session-expired-title');
        overlay.style.cssText = 'position:fixed;inset:0;z-index:2147483000;background:rgba(15,23,42,.58);display:flex;align-items:center;justify-content:center;padding:20px;';

        var panel = document.createElement('div');
        panel.style.cssText = 'width:100%;max-width:440px;background:#fff;border-radius:10px;padding:24px;box-shadow:0 18px 55px rgba(0,0,0,.25);font:14px/1.55 Arial,sans-serif;color:#263238;';

        var title = document.createElement('h2');
        title.id = 'crm-session-expired-title';
        title.textContent = 'Your session has expired';
        title.style.cssText = 'margin:0 0 10px;font-size:20px;color:#263238;';

        var message = document.createElement('p');
        message.textContent = 'Please sign in again to continue. Any changes that have not yet been saved may need to be entered again.';
        message.style.cssText = 'margin:0 0 20px;color:#52616b;';

        var button = document.createElement('button');
        button.type = 'button';
        button.textContent = 'Sign in again';
        button.style.cssText = 'border:0;border-radius:6px;padding:10px 18px;background:#2878b9;color:#fff;font-weight:600;cursor:pointer;';
        button.addEventListener('click', function () {
            window.location.assign(loginUrl);
        });

        panel.appendChild(title);
        panel.appendChild(message);
        panel.appendChild(button);
        overlay.appendChild(panel);
        document.body.appendChild(overlay);
        button.focus();
    }

    function isSessionResponse(status, payload) {
        return status === 401 && payload && (
            payload.code === 'SESSION_EXPIRED' || payload.code === 'AUTH_REQUIRED'
        );
    }

    function installJQueryHandler() {
        if (!window.jQuery || window.__crmSessionHandlerInstalled) return;
        window.__crmSessionHandlerInstalled = true;
        window.jQuery(document).ajaxError(function (event, xhr) {
            var payload = xhr.responseJSON;
            if (!payload && xhr.responseText) {
                try { payload = JSON.parse(xhr.responseText); } catch (ignore) {}
            }
            if (isSessionResponse(xhr.status, payload)) {
                showExpiredSession(payload);
            }
        });
    }

    installJQueryHandler();
    window.addEventListener('load', installJQueryHandler);

    if (typeof window.fetch === 'function') {
        var originalFetch = window.fetch;
        window.fetch = function () {
            return originalFetch.apply(this, arguments).then(function (response) {
                if (response.status === 401) {
                    response.clone().json().then(function (payload) {
                        if (isSessionResponse(response.status, payload)) {
                            showExpiredSession(payload);
                        }
                    }).catch(function () {});
                }
                return response;
            });
        };
    }
})(window, document);
