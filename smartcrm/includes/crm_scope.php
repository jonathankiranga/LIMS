<?php

/* Shared ownership scope for CRM records.
 *
 * Scope values:
 *   my          -> created/owned by the logged-in user
 *   unassigned  -> NULL or empty owner
 *   all         -> no ownership restriction
 *
 * Legacy task scopes (stalled/due and my-stalled/my-due) retain their
 * previous ownership interpretation.
 */
if (!defined('CRM_SCOPE_COOKIE')) {
    define('CRM_SCOPE_COOKIE', 'crm_scope');
}

function crm_user_id()
{
    return isset($_SESSION['UserID']) ? (string)$_SESSION['UserID'] : '';
}

/* The raw scope value, from the request if given, else the cookie, else 'my'.
 * Retains the day-window variants so a kanban scope survives the round trip. */
function crm_scope_raw()
{
    if (isset($_POST['scope'])) {
        return strtolower(trim((string)$_POST['scope']));
    }
    if (isset($_GET['scope'])) {
        return strtolower(trim((string)$_GET['scope']));
    }
    if (isset($_COOKIE[CRM_SCOPE_COOKIE])) {
        return strtolower(trim((string)$_COOKIE[CRM_SCOPE_COOKIE]));
    }
    return 'my';
}

function crm_scope_is_mine($scopeRaw)
{
    return in_array(
        strtolower(trim((string)$scopeRaw)),
        array('my', 'mine', 'me', 'my-stalled', 'my-due'),
        true
    );
}

function crm_scope()
{
    $scopeRaw = crm_scope_raw();

    if (crm_scope_is_mine($scopeRaw)) {
        return 'my';
    }
    if (in_array($scopeRaw, array('unassigned', 'unassigned-records', 'unclaimed'), true)) {
        return 'unassigned';
    }

    return in_array($scopeRaw, array('all', 'stalled', 'due'), true) ? 'all' : 'my';
}

/* The user id to restrict to, or '' when ownership should not restrict. */
function crm_scope_user()
{
    return crm_scope() === 'my' ? crm_user_id() : '';
}

/* Condition matching records owned by $user, or unowned when asked.
 * Returns '' when there is nothing to restrict on. */
function crm_owner_clause($user, $column, $includeUnassigned = true)
{
    $user = (string)$user;
    if ($user === '' || $column === '') {
        return '';
    }
    $safe = DB_escape_string($user);
    $clause = $column . " = '" . $safe . "'";
    if ($includeUnassigned) {
        $clause = '(' . $clause
            . ' OR ' . $column . ' IS NULL'
            . " OR " . $column . " = '')";
    }
    return $clause;
}

/* Builds the ownership predicate for the selected scope.
 * My is strict: unassigned records are not included.
 * Unassigned matches NULL and empty-string owners.
 * All returns no predicate.
 */
function crm_scope_owner_clause($column)
{
    if ($column === '') {
        return '';
    }

    $scope = crm_scope();
    if ($scope === 'all') {
        return '';
    }
    if ($scope === 'unassigned') {
        return '(' . $column . ' IS NULL OR ' . $column . " = '')";
    }

    $user = crm_user_id();
    if ($user === '') {
        return '1=0';
    }
    return crm_owner_clause($user, $column, false);
}

/* Scope records where the logged-in user is either the creator/requester or
 * the assigned responsible user. Unassigned is based on the assignee field. */
function crm_scope_owner_or_assignee_clause($ownerColumn, $assigneeColumn)
{
    if ($ownerColumn === '' || $assigneeColumn === '') {
        return '';
    }
    $scope = crm_scope();
    if ($scope === 'all') {
        return '';
    }
    if ($scope === 'unassigned') {
        return '(' . $assigneeColumn . ' IS NULL OR ' . $assigneeColumn . " = '')";
    }
    $user = crm_user_id();
    if ($user === '') {
        return '1=0';
    }
    $safe = DB_escape_string($user);
    return '(' . $ownerColumn . " = '" . $safe . "' OR " . $assigneeColumn . " = '" . $safe . "')";
}

/* Compatibility helper for callers that explicitly need strict ownership. */
function crm_scope_owner_strict_clause($column)
{
    return crm_scope_owner_clause($column);
}

/* Assembles a WHERE clause from condition fragments, or '' when there are none. */
function crm_scope_where(array $conditions)
{
    $kept = array();
    foreach ($conditions as $condition) {
        if ($condition !== '' && $condition !== null) {
            $kept[] = $condition;
        }
    }
    return empty($kept) ? '' : ' WHERE ' . implode(' AND ', $kept);
}

/* Option markup shared by the CRM ownership filters. */
function crm_scope_options($mineLabel, $allLabel, $unassignedLabel = 'Unassigned')
{
    $current = crm_scope();
    $html  = '<option value="unassigned"' . ($current === 'unassigned' ? ' selected' : '') . '>'
        . htmlspecialchars($unassignedLabel, ENT_QUOTES) . '</option>';
    $html .= '<option value="my"' . ($current === 'my' ? ' selected' : '') . '>'
        . htmlspecialchars($mineLabel, ENT_QUOTES) . '</option>';
    $html .= '<option value="all"' . ($current === 'all' ? ' selected' : '') . '>'
        . htmlspecialchars($allLabel, ENT_QUOTES) . '</option>';
    return $html;
}

/* Client side helper that persists a new scope and reloads.
 * $reload may be a URL string, or false to stay on the current page. */
function crm_scope_js()
{
    return "function setCrmScope(value, reload) {\n"
        . "    document.cookie = '" . CRM_SCOPE_COOKIE . "=' + encodeURIComponent(value)"
        . " + '; path=/; max-age=31536000; SameSite=Lax';\n"
        . "    if (reload !== false) { window.location.href = reload || window.location.href; }\n"
        . "}";
}
