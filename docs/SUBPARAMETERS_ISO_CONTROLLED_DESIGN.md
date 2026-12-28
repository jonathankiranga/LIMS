# Sub-Parameters: Controlled Laboratory Test Design

**Repository:** `jonathankiranga/LIMS`  
**Branch:** `Subparameters`  
**Status:** Implementation in progress on `Subparameters`; database migration has not been applied  
**Intended reference:** ISO/IEC 17025:2017 and the laboratory's approved quality-management procedures

## 1. Purpose

This document defines a controlled design for supporting sub-parameters, component measurements and calculated test results in the LIMS. The objective is to improve technical traceability, result integrity, review and authorization while preserving existing laboratory workflows and historical records.

This is a software design specification. It does not by itself establish ISO/IEC 17025 conformity or accreditation. The laboratory must validate the design against its scope, methods, documented procedures and accreditation body's requirements.

## Implementation progress

The following implementation work has been committed to this branch:

- A compact, department-grouped COA layout shared by all three COA generators, with reportable component rows beneath their parent tests.
- A shared COA stylesheet with compact typography, minimal table padding and restrained department/parent headings.
- Revision-controlled parent/component definitions with Draft → Under Review → Approved lifecycle and independent approval.
- An additive SQL migration at `blockchain/data/migrations/2026-12-28_subparameters_controlled_schema.sql`.
- Sample-registration snapshots of the approved component definition, preserving the definition used for each new execution.
- Component-level result entry in the existing chemical and microbiological grids, with expandable parent rows, indented child rows, required/optional indicators, persisted drafts, required/optional completion rules, calculated parent results using a restricted arithmetic evaluator, and unit-consistency checks.
- Component review/authorization status propagation, authenticated department/analyst checks that respect existing result assignments, reviewer return-for-correction, sample reopening, and append-only audit events for entry, correction, optional not-tested dispositions, reanalysis, departmental decisions and final authorization.
- Component display in departmental review, final review, COA interpretation defaults and AI interpretation context.
- A focused calculation-engine test script at `blockchain/tests/subparameter_calculation_test.php`.

**Release control:** the SQL migration has not been run against any database. Existing standalone tests and quotations/ERP billing are intended to remain unchanged. Production release remains blocked until the migration is reviewed and applied in a controlled environment, PHP lint and functional tests pass, and historical/ordinary test regression checks are completed. The attempted GitHub Actions validation job failed before any job steps or logs were available, so it provided no PHP lint result; the temporary workflow was removed rather than leaving a permanently failing check. No merge to `master` has been made.

## 2. Existing data model to preserve

The current database relationships must remain meaningful:

- `standard_methods.MethodID` identifies a standard method.
- `teststandards.StandardID` identifies a standard/specification and its `sm` field references the selected standard method.
- `testparameters.ParameterID` identifies a parameter as configured for a particular standard through `StandardID`.
- `testparameters.BaseID` links that standard-specific parameter to a reusable `baseparameters.ParameterID`.
- Existing `testresults` records and their parameter/standard relationships must continue to resolve as they do today.

Do not repurpose `ParameterID`, `BaseID` or `StandardID`. Existing records must not be reinterpreted or silently migrated to a different meaning.

The current COA and result workflows include joins using the standard-specific `ParameterID + StandardID` relationship, and some legacy paths also support `BaseID`-based result references. Both behaviours must be inventoried and regression-tested before changes.

## 3. Supported test structures

The system should support three explicit structures.

### 3.1 Standalone parameter

A normal parameter with one result. This remains the default and must retain existing behaviour.

### 3.2 Parent parameter with component results

A parent test groups multiple component measurements. Each component has its own identity, result type, unit, method reference where applicable, acceptance criteria and completion status. The parent may be a heading/package and need not have a result of its own.

### 3.3 Parent parameter with calculated result

Individual component results are inputs to a documented calculation. The calculation definition, version, inputs, units, rounding and output must be traceable. The current implementation accepts only arithmetic expressions using component codes, decimal constants, parentheses and +, -, * or /. It rejects unknown/non-quantitative inputs, division by zero, incompatible units and a result unit that differs from the configured parent unit. The calculation scale is captured in the approved revision. The calculated result must not replace or erase the underlying observations.

The configuration must explicitly state whether a parent is:
- a grouping-only parent;
- a parent that also has its own independent result; or
- a calculated-result parent.

Do not infer this from whether child records happen to exist.

### 3.4 Result-entry interface

Keep the existing chemical and microbiological result-entry pages and their save/review flow. Do not introduce a separate sample-registration or billing workflow.

- Display the parent test as the primary row.
- Show a compact disclosure control for its component count; component rows are collapsed initially and expand beneath the parent when requested.
- Keep child rows indented and clearly distinguish mandatory from optional components.
- For an independent-result parent, retain its own result editor on the parent row; its components remain accessible beneath it.
- For grouping-only and calculated parents, show the parent as a heading/summary row and enter observations on the component rows.
- Display the configured unit and method context with each applicable row.
- Keep draft entry separate from submission for review. “Save and Continue” persists a draft without advancing its review status; “Save and Review” submits that result and refreshes the affected parent group.
- Use the same behaviour in both laboratory departments. Do not change the existing sample, assignment, departmental review or final authorization navigation.

## 4. Logical data model and migration

The following logical model is implemented by an additive migration at `blockchain/data/migrations/2026-12-28_subparameters_controlled_schema.sql`. The migration has not been applied. Its keys, column types and foreign-key compatibility must still be verified against the target database before deployment.

### 4.1 Component definitions

Use `testparameter_revisions` for the parent definition revision and `testparameter_component_revisions` for the immutable component definitions belonging to that revision. Each parent revision is linked to the standard-specific `testparameters.ParameterID`.

Each component definition should support:

- Primary key `ComponentID`.
- Parent `ParentParameterID` referencing `testparameters.ParameterID`.
- Optional reusable base definition reference, if required by the final normalization design.
- Component name and stable code.
- Sequence/display order.
- Result type: quantitative, qualitative, text, calculated or other explicitly supported type.
- Unit of measure.
- Minimum/maximum or other structured acceptance criteria.
- Method reference, where applicable.
- Mandatory/optional flag.
- Reportable-on-COA flag.
- Calculation role/expression reference, where applicable.
- Active status.

A component definition must be scoped to the applicable standard-specific test definition. Reuse should happen through a controlled master definition or explicit mapping, not by assuming that the same component has identical meaning under every standard.

### 4.2 Controlled revisions

Approved test definitions and method references must be versioned.

Use controlled revision records for:
- method identity and revision label captured in the controlled test-definition revision;
- parameter/component definition and revision;
- acceptance criteria and units;
- calculation definitions.

A revision should have a lifecycle such as Draft → Under Review → Approved → Superseded/Withdrawn. Only approved revisions may be selected for new work. The system must record the approver and approval time.

Do not update an approved definition in place where doing so would change the meaning of historical test records. Create a new revision instead.

### 4.3 Execution records

At test execution, `test_result_component_results` records each component against the approved parent and component revision IDs, while retaining the component name, code, result type, method, unit and criteria used for that sample.

The execution record should identify:
- sample and requested test;
- standard-specific parameter and component;
- method and revision;
- applicable specification/acceptance-criteria revision;
- assigned department and analyst;
- execution status and timestamps;
- relevant equipment/instrument identity and calibration status where required;
- relevant QC, environmental or other method-required execution evidence.

The snapshot/reference must remain stable even if master definitions later change.

### 4.4 Results and review history

Each component result should be individually identifiable and linked to its execution record. Preserve:
- original observation/value as entered;
- unit as recorded;
- normalized or converted value, if applicable;
- calculation and calculation version, if applicable;
- acceptance criteria used for evaluation;
- analyst and entry timestamp;
- reviewer, review decision and timestamp;
- authorization status;
- correction/retest reason and links to prior records.

A result correction must be append-only or otherwise preserve the complete prior value and history. Never silently overwrite an approved result.

Keep a separate review/authorization history rather than relying only on a mutable status field.

## 5. Result evaluation and parent completion rules

- Mandatory components must be completed before the parent test can be marked complete.
- Optional components must be visibly identified as optional.
- Missing, invalid or pending results must never be treated as passing.
- A component's status must be evaluated against the criteria applicable to that execution.
- A grouping-only parent must not receive an invented numeric result.
- A calculated parent result may be produced only from its approved calculation definition and valid required inputs.
- A parent must not automatically pass if a mandatory component fails.
- The system must support an overall outcome such as Pass, Fail, Inconclusive or Not Evaluated where the method and laboratory procedure define such outcomes.
- Out-of-specification and other nonconforming results must be flagged for documented review and handling.

The exact aggregation rule for a parent must be configurable and approved for the relevant test. Do not assume that every component failure always maps to the same parent outcome without considering the method/specification.

## 6. Analyst, reviewer and authorization controls

Separate test assignment/authorization from technical result review.

### Test assignment

The laboratory assigns the test package and its required components to an authorized department/analyst. The system should check role and competence authorization where those records are available.

### Result review

Reviewers inspect individual component results, methods, units, limits, calculations and relevant QC evidence. Where required by the laboratory's procedure, the reviewer must be independent of the analyst who performed the work.

### Final authorization

A test or certificate must not be released until all required results and reviews are complete and all blocking issues have been resolved or formally dispositioned.

Controls:
1. Restrict result entry and approval actions by role and authorization.
2. Prevent self-authorization where independent review is required.
3. Record every review decision and reason for rejection/rework.
4. Prevent direct edits to authorized results.
5. Require a reason and appropriate authorization to reopen or amend a result.
6. Preserve the complete audit history.
7. Ensure department approval progress is based on the actual required components, not only the parent row.

## 7. COA requirements

All COA implementations must use the same approved result-selection, department-grouping and status rules. The repository currently contains three COA generation paths — `certificateofanalysis1.php`, `certificateofanalysis2.php` and `certificateofanalysis3.php` — and all three must be updated consistently so that equivalent samples do not produce differently grouped or selected results.

### 7.1 Group results by department

- Group reportable tests under their actual department classification in the LIMS.
- Use the department assigned to the test/execution record or the authoritative existing department relationship. Do not infer a department from a test name, parameter name or hard-coded category list.
- Display a department heading once, immediately before that department's results.
- Omit a department heading when it has no reportable results on the certificate.
- Keep the existing test and component order within each department unless an approved sequence/display order is defined.
- A test must appear under one authoritative department for that execution; do not duplicate it across departments merely because it has multiple components.

### 7.2 Compact report layout

The COA must be space-efficient. Use the available page area to present the maximum readable amount of technical information without decorative spacing.

- Use a short, bold department heading; do not use large banners, shaded panels or oversized section blocks.
- Use compact tables with minimal cell padding, narrow row heights and restrained borders.
- Do not insert blank rows between department headings, parent tests or components.
- Indent component names only slightly beneath their parent; keep components directly adjacent to the parent and to one another.
- Avoid unnecessary paragraph margins, large line spacing, repeated labels and excess whitespace.
- Keep column headings concise and avoid repeating them for every parent test. Repeat table headings only when required by a page break or readability.
- Use compact, legible typography (approximately 8pt result text) and minimal cell padding (approximately 2px vertically). Do not reduce text to an unreadable size to force content onto a page.
- Display the unit once in the Unit column; do not repeat it in the result cell.
- Keep a parent test heading with its first component where practical; do not create large empty areas solely to keep an entire component group together.
- Apply the same compact spacing and grouping behaviour in all three COA templates.

### 7.3 CSS implementation requirements

The compact layout must be enforced through the COA stylesheet, not by scattered inline styles in individual PHP templates. Use shared, COA-scoped classes so all three templates render consistently without changing unrelated application pages.

Recommended class roles:
- `.coa-report`: scope all COA-specific styles.
- `.coa-department-heading`: compact department label.
- `.coa-results-table`: results table.
- `.coa-parent-parameter`: parent/grouping row.
- `.coa-component-parameter`: indented component row.

CSS rules should follow these principles:
- Set small, consistent table cell padding (target approximately 2–3px vertically and 4–5px horizontally).
- Use a compact but readable line height (approximately 1.15–1.25).
- Remove default paragraph and heading margins inside result sections; use only a small controlled gap before a department heading.
- Keep department headings bold and modest in size, with minimal top/bottom spacing and no oversized padding.
- Use thin table borders and avoid decorative backgrounds, shadows, rounded cards or large section containers.
- Apply only a small left padding to component rows to show hierarchy.
- Avoid fixed row heights; allow text and long result values to wrap when necessary.
- Preserve print styles, page dimensions, existing certificate header/footer, logos and signature layout. Use the available page width efficiently while retaining safe print margins.
- Ensure the compact styles work in the actual PDF/print renderer used by the COA, not only in a browser preview.
- Do not use broad selectors such as `table td` or `h2` outside the COA scope; avoid unintended changes to other pages.

Illustrative shared CSS (final selectors must be aligned with the existing markup):

```css
.coa-report .coa-department-heading {
    margin: 4px 0 2px;
    padding: 0;
    font-size: 9pt;
    line-height: 1.15;
    font-weight: 700;
}

.coa-report .coa-results-table {
    width: 100%;
    border-collapse: collapse;
    margin: 0;
    font-size: 8pt;
    line-height: 1.2;
}

.coa-report .coa-results-table th,
.coa-report .coa-results-table td {
    padding: 2px 4px;
    border: 0.5px solid #888;
    vertical-align: top;
}

.coa-report .coa-parent-parameter td {
    padding-top: 2px;
    padding-bottom: 1px;
    font-weight: 700;
}

.coa-report .coa-component-parameter td:first-child {
    padding-left: 12px;
}

.coa-report p {
    margin: 0;
}
```

These values are starting targets, not permission to reduce readability. Verify the rendered PDF and adjust only where the existing paper size, font metrics or renderer requires it. Keep one shared stylesheet/rule set wherever the three COA templates can use the same markup; do not maintain three divergent copies.

### 7.4 Result content and traceability

The COA should:
- show the parent as a compact heading/row when it is grouping-only;
- show reportable component results with their own units and applicable specification/limits;
- show a calculated parent result only where the approved test definition requires it;
- include an independently reportable parent result where configured;
- omit components not configured as reportable on the COA;
- identify the applicable test method and revision where required;
- distinguish missing, not tested, not applicable and invalid results where those states are reportable;
- include the authorized signatory and issue details;
- retain certificate number, issue date and amendment/replacement history.

COA generation must use the approved result records and the department classification applicable to that sample execution, not current mutable master definitions or limits. A later change to a parameter, department assignment or definition must not rewrite a previously issued certificate. The issued certificate and its audit history must retain the information actually used at the time of authorization.

## 8. Interpretation and reporting

Interpretation must use the actual approved result records, their units, criteria and method context. It must not invent values, infer missing measurements or claim overall compliance where the required evidence is incomplete.

The interpretation process must distinguish:
- measured observations;
- calculated results;
- specification comparisons;
- explanatory comments.

Any AI-assisted interpretation must remain advisory unless the laboratory has formally validated and approved its use. It must not replace technical review or authorization.

## 9. ERP and commercial separation

The laboratory execution structure must remain separate from commercial billing.

A parent test/package may remain one ERP billable item while the LIMS records several component measurements. Components must not automatically become separate stock items or invoice lines.

Only components explicitly configured as separately purchasable services should affect ERP pricing. Existing stock/category and standard-to-parameter synchronization must continue to work unless a separately approved ERP change is made.

## 10. Audit trail and data integrity

The system should provide a tamper-evident, access-controlled history for critical actions, including:
- creating and revising methods, parameters and components;
- approval, withdrawal and supersession of definitions;
- assignment and reassignment of work;
- result creation, correction, retest and deletion attempts;
- review, rejection, approval and reopening;
- COA generation, issue, amendment and replacement;
- changes to user roles and authorization.

Each event should record the actor, timestamp, affected record, action, previous and new values where relevant, reason, and related sample/test/certificate identifiers.

The existing Laboratory Audit report is the single read interface for these event families:
- `test_result_audit_trail`: parent result entries and corrections, including old value, new value and correction reason.
- `test_result_component_audit`: component result entries and corrections.
- `testparameter_revision_audit`: parameter-definition revision actions and approval lifecycle.

Do not create a separate parent-correction audit table. Parent corrections belong in `test_result_audit_trail`; the consolidation migration copies any existing correction rows before removing the redundant table. The report combines the three sources and identifies definition events as `DEFINITION`.

The revision audit table and report query are in place, but the parameter-definition save/submit/approve endpoints still need to write revision events. Until those endpoints are implemented, the report cannot show definition changes that have not been recorded.

Use database constraints and transactions to prevent orphaned records and partial updates. Access to audit history should be restricted, but authorized auditors must be able to retrieve it.

## 11. Impacted existing workflows

Implementation must assess and test all of the following:

1. Standard and method setup.
2. Base parameter management.
3. Standard-specific parameter setup.
4. Sample registration and quotation/test selection.
5. Test assignment and department authorization.
6. Result entry, validation and calculations.
7. Department approval progress.
8. Result review and final authorization.
9. All COA generation paths.
10. Sample COA text and result interpretation.
11. ERP synchronization and billing.
12. Search, grids, exports and historical reporting.

Known repository areas requiring coordinated review include:
- `blockchain/teststandards.php`;
- `blockchain/ajax/saveparameter.php`;
- `blockchain/ajax/syncTeststandardsToERP.php`;
- `blockchain/ajax/getGridData.php`;
- `blockchain/ajax/get_department_approval_progress.php`;
- `blockchain/ajax/generate_results_interpretation.php`;
- `blockchain/ajax/sample_coa_text.php`;
- `blockchain/functions/certificateofanalysis1.php`;
- `blockchain/functions/certificateofanalysis2.php`;
- `blockchain/functions/certificateofanalysis3.php`;
- `smartERPlims/api/LimsSalesApi.php`.

This list is an impact checklist, not a claim that every file must necessarily be modified.

## 12. Implementation sequence

### Phase 1 — Discovery and baseline
- Inspect the complete live schema and all result-entry/authorization paths.
- Map every use of `ParameterID`, `BaseID` and `StandardID`.
- Record current COA outputs and existing ERP synchronization behaviour.
- Establish regression tests for existing standalone parameters.

### Phase 2 — Definition and revision control
- Add component definitions and revision lifecycle.
- Add validation for approved methods, units, criteria and calculation definitions.
- Keep existing parameters operating without component configuration.

### Phase 3 — Execution and results
- Add component-level execution and result records.
- Capture the applicable definition revisions at execution.
- Add controlled calculation and result evaluation.

### Phase 4 — Review and authorization
- Update assignments and department progress.
- Add component-level review and authorization controls.
- Enforce completion and nonconforming-result rules.

### Phase 5 — COA, interpretation and ERP
- Update all COA paths consistently.
- Update interpretation and reporting.
- Preserve the separation between laboratory components and ERP billing.

### Phase 6 — Verification and controlled release
- Run schema, functional, security and regression tests.
- Verify historical samples and certificates.
- Test corrections, retests, failed results and incomplete component sets.
- Obtain laboratory technical/quality approval before production activation.

### Current implementation status — 28 December 2026

The implementation is being developed on the `Subparameters` branch. The following code is present on that branch:

- Revision-controlled parent/component definitions and independent review in `blockchain/parameters.php` and the related component AJAX endpoints.
- Additive schema in `blockchain/data/migrations/2026-12-28_subparameters_controlled_schema.sql`.
- Approved-definition snapshots and component result/audit records in `blockchain/functions/subparameter_support.php`.
- Component-aware result entry in the chemical and biological result grids.
- Component-aware departmental review, final authorization and sample reopening.
- Department-grouped component output in all three COA generators.
- Shared compact COA stylesheet at `blockchain/css/coa.css`, embedded for TCPDF through `blockchain/functions/coa_layout_support.php`.
- Arithmetic calculation tests in `blockchain/tests/subparameter_calculation_test.php`.

The migration is a separate SQL script. It has not been automatically applied to any database. The branch has not been merged into `master`.

**Verification is still pending.** The calculation test file is present, but the complete PHP lint, database migration test, functional workflow tests, PDF rendering checks, security checks and regression tests have not yet been demonstrated against a working LIMS database. Do not treat the feature as production-ready until Phase 6 is complete.

The code provides controlled calculation expressions and records component-level results. It does not invent a laboratory-specific pass/fail aggregation policy for a parent. The laboratory must approve and configure those technical rules before production use.

The current branch enforces authenticated user identity, department scope and existing analyst assignments for result entry, and restricts definition/assignment administration and final sample approval. It does **not yet enforce analyst-versus-result-reviewer separation** for every result approval; that control must be confirmed against the laboratory's procedure and completed before production if independent result review is required. Competence records and method-specific QC/equipment evidence also require validation against the laboratory's existing records and procedures.

## 13. Minimum acceptance tests

The implementation is not complete until it demonstrates that:

1. An existing standalone parameter works unchanged.
2. A parent with mandatory components cannot complete while a required component is missing.
3. Each component stores and displays its own unit, method and criteria.
4. A failed component remains visible during review and on the COA; no automatic parent pass may conceal it.
5. A calculated result can be reproduced from retained inputs and its approved calculation revision.
6. A definition change does not alter an in-progress or historical sample's applicable criteria.
7. A calculated parent rejects unknown or non-quantitative inputs, incompatible units, output-unit mismatches, division by zero and values outside the supported result range.
8. An omitted optional component is explicitly recorded as Not tested before parent completion; it is not silently treated as passing.
9. A component correction preserves the previous value and requires a reason when the value changes.
10. Departmental review, reanalysis, rejection, final authorization and sample reopening create component-level audit events.
11. An analyst cannot perform a prohibited approval action, and a reviewer cannot approve their own definition revision.
12. All three COA paths group results by the authoritative department classification and produce consistent approved results using the compact layout and shared CSS requirements in Section 7.
13. Reissued certificates retain the original certificate history.
14. ERP billing remains unchanged for a package unless explicitly configured otherwise.
15. Historical records using existing `ParameterID` and `BaseID` relationships remain readable.
16. “Save and Continue” retains component and independent-parent draft values after the grid is refreshed or the user returns to the sample.
17. An explicitly assigned result can only be entered by its assigned analyst; unassigned work continues to follow the existing department workflow.
18. Department reviewers can only review their own department, while final whole-sample authorization is restricted to the authorized final approver.
19. Reopening a sample resets component review states for reanalysis without deleting prior observations or audit events.

## 14. Decisions requiring laboratory approval

Before technical configuration is finalized and before production activation, the laboratory must approve:
- whether each parent is grouping-only, independently reportable or calculated;
- which components are mandatory;
- how parent outcomes are derived;
- which methods and revisions apply to each component;
- which component results appear on the COA;
- which review/authorization separation is required;
- how uncertainty, QC, retests and nonconforming work are handled for each applicable method.

These are technical and quality-system decisions. They must not be guessed by developers.

## 15. Governing principle

The LIMS must preserve an unbroken, reviewable chain:

**Approved standard and method → approved test definition and revision → sample execution → original observations and calculations → technical review → authorization → issued report/COA.**

The design must protect historical meaning, prevent silent changes, and make the evidence available to authorized laboratory personnel and auditors.
