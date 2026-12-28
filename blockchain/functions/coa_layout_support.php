<?php
/**
 * Shared COA presentation helpers.
 * Department is taken from the authoritative testparameters.Category value.
 */
function coaGroupResultsByDepartment(array $samples) {
    $groups = [];

    foreach ($samples as $sample) {
        $department = strtolower(trim((string)($sample['CoaDepartment'] ?? $sample['Category'] ?? '')));
        $key = ($department !== '') ? $department : '__unassigned__';

        if (!isset($groups[$key])) {
            switch ($department) {
                case 'chemical':
                    $label = 'CHEMICAL ANALYSIS';
                    break;
                case 'microbiological':
                    $label = 'MICROBIOLOGICAL ANALYSIS';
                    break;
                default:
                    $label = ($department !== '')
                        ? strtoupper(str_replace('_', ' ', $department))
                        : 'DEPARTMENT NOT ASSIGNED';
                    break;
            }

            $groups[$key] = [
                'label' => $label,
                'samples' => []
            ];
        }

        $groups[$key]['samples'][] = $sample;
    }

    return array_values($groups);
}

function coaCompactStyles() {
    return '<style>
        .coa-report { font-family: montserrat, sans-serif; font-size: 8px; line-height: 1.2; color: #111; }
        .coa-report .coa-results-table { width: 100%; border-collapse: collapse; table-layout: fixed; margin: 0; font-size: 8px; line-height: 1.2; }
        .coa-report .coa-results-table th { background-color: #3498db; color: #fff; font-size: 8px; font-weight: bold; padding: 2px 3px; border: 0.5px solid #ddd; text-align: left; }
        .coa-report .coa-results-table td { font-size: 8px; line-height: 1.2; padding: 2px 3px; border: 0.5px solid #ddd; vertical-align: top; }
        .coa-report .coa-results-table .coa-department-heading { font-size: 8px; font-weight: bold; padding: 3px 3px 1px; border-left: 0; border-right: 0; border-top: 0.8px solid #888; border-bottom: 0.5px solid #bbb; }
        .coa-report .coa-results-table .coa-component-parameter { padding-left: 10px; }
        .coa-report .coa-section-label { margin: 4px 0 2px; padding: 0; font-size: 8px; line-height: 1.2; }
        .coa-report p { margin: 0; padding: 0; }
    </style>';
}
