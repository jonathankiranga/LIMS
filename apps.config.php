<?php
/**
 * Application registry for the root Smart Suite launcher.
 *
 * Add, remove, or edit application entries here. The launcher reads this
 * configuration and renders one tile for each enabled application.
 *
 * Keep this file in the same directory as index.php.
 */

return [
    [
        'key'     => 'erp',
        'name'    => 'Accounting System',
        'tagline' => 'Finance | Inventory | Accounting',
        'url'     => 'https://finance.erplabworks.co.ke/',
        'badge'   => 'Core',
        'meta'    => 'Latest activity, analytics, approvals',
        'enabled' => true,
    ],
    [
        'key'     => 'lims',
        'name'    => 'Laboratory Management System',
        'tagline' => 'Laboratory | Compliance | QA',
        'url'     => 'https://limsv3.erplabworks.co.ke/',
        'badge'   => 'Quality',
        'meta'    => 'Sample flow, methods, certificates',
        'enabled' => true,
    ],
    [
        'key'     => 'payroll',
        'name'    => 'Smart Payroll',
        'tagline' => 'People | Pay | Leave',
        'url'     => 'https://payroll.erplabworks.co.ke/',
        'badge'   => 'People',
        'meta'    => 'Payroll runs, HR, statutory filings',
        'enabled' => true,
    ],
    [
        'key'     => 'crm',
        'name'    => 'SmartCRM',
        'tagline' => 'Kanban | Tasks | Activities',
        'url'     => 'https://crm.erplabworks.co.ke/',
        'badge'   => 'Boards',
        'meta'    => 'Drag-and-drop pipeline for Tasks/Activities',
        'enabled' => true,
    ],
];
