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
        .coa-report { font-family: montserrat, sans-serif; font-size: 8pt; line-height: 1.2; color: #111; }
        .coa-report .coa-results-table { width: 100%; border-collapse: collapse; table-layout: fixed; margin: 0; font-size: 8pt; line-height: 1.2; }
        .coa-report .coa-results-table th { background-color: #3498db; color: #fff; font-size: 8pt; font-weight: bold; padding: 2px 3px; border: 0.5px solid #ddd; text-align: left; }
        .coa-report .coa-results-table td { font-size: 8pt; line-height: 1.2; padding: 2px 3px; border: 0.5px solid #ddd; vertical-align: top; }
        .coa-report .coa-results-table .coa-department-heading { font-size: 8.5pt; font-weight: bold; padding: 3px 3px 1px; border-left: 0; border-right: 0; border-top: 0.8px solid #888; border-bottom: 0.5px solid #bbb; }
        .coa-report .coa-results-table .coa-component-parameter td:first-child { padding-left: 12px; }
        .coa-report .coa-results-table .coa-parent-parameter td { font-weight: bold; padding: 2px 3px 1px; border-top: 0.5px solid #bbb; border-bottom: 0; }
        .coa-report .coa-section-label { margin: 4px 0 2px; padding: 0; font-size: 8pt; line-height: 1.2; }
        .coa-report p { margin: 0; padding: 0; }
    </style>';
}

/**
 * Render one result row using the existing COA validation/formatting functions.
 * $layout is 'full' for COA1/2 or 'simple' for COA3.
 */
function coaRenderResultRow(array $sample, $layout = 'full', $isComponent = false) {
    $validated = validateresults($sample);
    $resultHtml = (strpos($validated['results'], '<sup>') !== false)
        ? $validated['results']
        : htmlentities($validated['results'], ENT_QUOTES, 'UTF-8');
    $standardValue = (string)$validated['standard'];
    if (($standardValue === '' || $standardValue === '-') && !empty($sample['Limits'])) $standardValue = (string)$sample['Limits'];
    $standard = htmlentities($standardValue, ENT_QUOTES, 'UTF-8');
    $parameterName = accreditationParameterName($sample);
    if ($isComponent) $parameterName = '&nbsp;&nbsp;↳ ' . $parameterName;
    $unit = htmlspecialchars((string)($sample['UnitOfMeasure'] ?? ''), ENT_QUOTES, 'UTF-8');
    $method = htmlspecialchars((string)($sample['Method'] ?? ''), ENT_QUOTES, 'UTF-8');
    $rowClass = $isComponent ? ' class="coa-component-parameter"' : '';

    if ($layout === 'simple') {
        return '<tr' . $rowClass . '>
            <td style="width:50%;">' . $parameterName . '</td>
            <td style="width:15%;">' . $unit . '</td>
            <td style="width:20%;">' . $resultHtml . '</td>
            <td style="width:15%;">' . $method . '</td>
        </tr>';
    }

    $grade = (string)($validated['grade'] ?? '');
    $blue = ($grade === 'blue') ? 'background-color:#000000;color:#fff;' : '';
    $green = ($grade === 'green') ? 'background-color:green;color:#fff;' : '';
    $red = ($grade === 'red') ? 'background-color:red;color:#fff;' : '';

    return '<tr' . $rowClass . '>
        <td style="width:25%;">' . $parameterName . '</td>
        <td style="width:9%;">' . $unit . '</td>
        <td style="width:13%;">' . $resultHtml . '</td>
        <td style="width:15%;">' . $method . '</td>
        <td style="width:6%;' . $blue . '"></td>
        <td style="width:6%;' . $green . '"></td>
        <td style="width:6%;' . $red . '"></td>
        <td style="width:20%;">' . $standard . '</td>
    </tr>';
}

function coaRenderParentHeading(array $sample, $colspan) {
    return '<tr class="coa-parent-parameter"><td colspan="' . (int)$colspan . '">'
        . accreditationParameterName($sample) . '</td></tr>';
}
