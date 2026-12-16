# Laboratory Turnaround Time (TAT) Monitoring — Feature Specification

**Status:** Planned feature / design decision only  
**Implementation status:** Not yet implemented or verified  
**Development branch:** `DAMARIS`  
**Scope:** Accounting System, Laboratory Management System, and CRM

## 1. Purpose

Provide operational control of laboratory turnaround time (TAT) and give salespeople and management visibility of customer commitments, sample progress, approaching deadlines, and overdue work.

The Laboratory Management System is the authoritative source for laboratory TAT calculations and operational status. The CRM is the customer-facing monitoring and reporting surface; it must not become a second laboratory workflow system or maintain competing laboratory timestamps.

## 2. System responsibilities

### Accounting System
- Holds the commercially agreed TAT commitment in the quotation and/or resulting order.
- Supplies the agreed TAT value and its applicable unit/rule to the Laboratory Management System when the work is handed over.
- The exact source document and transfer point must be confirmed during implementation.

### Laboratory Management System
- Associates the received TAT commitment with the relevant sample and, where necessary, the specific requested test or service.
- Records the authoritative start and stop events.
- Calculates elapsed TAT, remaining TAT, expected completion, actual completion, and whether the commitment was met.
- Publishes relevant lifecycle changes to the CRM through the existing integration/outbox mechanism.

### CRM
- Displays consolidated TAT information for sales and customer relationship management.
- Provides dashboard monitoring, customer-level TAT history, filters, and alerts.
- Links users to the relevant customer, opportunity, and sample context.
- Does not independently infer laboratory completion or overwrite authoritative laboratory timestamps.

## 3. TAT clock definition

**Proposed default start:** physical sample receipt by the laboratory, using the recorded receipt timestamp.

**Proposed default stop:** issuance/release of the final approved report or certificate to the customer.

Sample registration alone does not start the clock unless the agreed service definition explicitly says otherwise. Result submission, departmental review, or final approval alone does not stop the clock unless that event is formally defined as report issuance.

The contractual service definition takes precedence. Before implementation, confirm:
- Whether targets are measured in working hours/days or calendar hours/days.
- The applicable working calendar, weekends, public holidays, time zone, and cut-off times.
- Whether the target applies per sample, per test/parameter, per quotation line, or to the complete report.
- Whether any formally authorised customer hold, missing information, or other pause condition suspends the clock.
- How amended, corrected, reissued, or partial reports affect the stop event and measured TAT.

Do not silently pause or reset a TAT clock. Any pause, restart, or revised deadline must be supported by an explicit business rule and an auditable event.

## 4. User interfaces

### 4.1 CRM Dashboard — Laboratory TAT Monitoring

Add a dedicated **Laboratory TAT Monitoring** section and a direct menu entry. Do not bury the feature in Chatter.

The dashboard should provide summary counts for:
- Samples currently in progress.
- Samples within TAT.
- Samples approaching their deadline.
- Overdue samples.
- Completed samples, with performance against the agreed target.

Provide an attention table containing, at minimum:
- Customer.
- Related opportunity, where available.
- Sample reference.
- Test/service description.
- Date and time physically received.
- Agreed TAT and unit.
- Expected completion date/time.
- Current laboratory stage/status.
- Elapsed and remaining TAT.
- Actual completion date/time for completed work.
- TAT outcome: within target or breached.

Provide filters for salesperson, customer, date range, and TAT status. Users must be able to open the related customer and sample context from a row, subject to existing access controls.

### 4.2 CRM Customer Record — Laboratory TAT tab

Add a **Laboratory TAT** tab/section to the customer record.

Show the customer's sample history, including:
- Sample reference and test/service.
- Agreed TAT.
- Receipt timestamp.
- Expected completion.
- Current status.
- Actual report issuance timestamp.
- Actual TAT and whether the commitment was met.
- Overdue work and historical performance.

Provide customer-level historical performance and average actual TAT compared with agreed TAT. Define the averaging method and treatment of open samples before implementation.

### 4.3 Laboratory Management System — Sample Details

Add a TAT panel to the existing sample details screen, showing:
- Agreed TAT and unit/rule.
- Source quotation/order reference.
- Physical receipt timestamp (clock start).
- Expected completion date/time.
- Elapsed TAT.
- Remaining TAT or overdue duration.
- Current laboratory stage.
- Final report issuance timestamp (clock stop).
- Final TAT outcome.

Laboratory users should be able to understand the deadline while processing the sample. Any authorised change to a commitment or deadline must be recorded with who changed it, when, the previous value, the new value, and the reason.

## 5. Status and warning rules

The interface should distinguish:
- **Within TAT:** work is in progress and has not reached the warning threshold.
- **Approaching deadline:** work is in progress and has reached a configurable warning threshold.
- **Overdue:** the expected deadline has passed and the final report has not been issued.
- **Completed within TAT:** final report was issued on or before the applicable deadline.
- **Completed late:** final report was issued after the applicable deadline.

The warning threshold (for example, a configurable percentage of the allowed TAT remaining) must be agreed and configured rather than hard-coded without approval. Status calculations must use the authoritative TAT rules and timestamps from the Laboratory Management System.

## 6. Integration and data flow

1. A customer quotation/order establishes the agreed TAT in the Accounting System.
2. When the work is handed over for laboratory processing, the agreed TAT and source document reference are transferred to the Laboratory Management System.
3. The laboratory associates the commitment with the correct sample and, if required, individual tests/services.
4. Physical receipt starts the clock under the approved rule.
5. Processing, review, approval, and other relevant progress events update the laboratory record.
6. Final approved report issuance stops the clock under the approved rule.
7. The Laboratory Management System publishes receipt, progress, deadline/status, and completion events to the CRM through the existing integration.
8. The CRM updates its monitoring views from those authoritative events/data; it must handle duplicate delivery and retries idempotently.

The integration must preserve stable identifiers linking the customer, sample, relevant quotation/order, and CRM customer/opportunity where available. Do not rely on customer-name matching.

## 7. Notifications

Provide notifications for approaching deadlines and overdue samples. Define recipients and escalation rules with the business before implementation. Candidate recipients include the responsible salesperson and designated laboratory/management roles, but recipient rules must follow actual application roles and permissions.

Avoid sending repeated notifications for every polling cycle or duplicate event. Notifications should be deduplicated and auditable, with the sample reference, customer, deadline, current stage, and a link to the relevant record.

## 8. Acceptance criteria

The feature is ready only when all of the following are demonstrated:

1. An agreed TAT can be traced to its originating quotation/order.
2. The correct TAT commitment reaches the correct laboratory sample (and test/service where applicable).
3. Registration does not start the clock when physical receipt is the approved start event.
4. Physical receipt records the authoritative start timestamp.
5. Final approved report issuance records the authoritative stop timestamp.
6. Working-time/calendar rules, holidays, cut-offs, and any approved pause rules are applied consistently.
7. Expected completion, elapsed time, remaining time, overdue duration, and final outcome are calculated correctly.
8. The Laboratory Management System sample details screen displays the TAT information.
9. The CRM Dashboard displays accurate summary counts and an actionable sample list.
10. The CRM customer record displays the customer's TAT history and performance.
11. Filters and navigation work and respect existing access controls.
12. Approaching-deadline and overdue notifications are correctly routed, deduplicated, and auditable.
13. Duplicate, delayed, retried, and out-of-order integration events do not corrupt TAT status.
14. Tests cover on-time completion, late completion, open/overdue work, multiple tests with different targets, amended commitments, and any approved pause/resume rules.
15. The end-to-end flow is tested from quotation/order through physical receipt to final report issuance and CRM display.

## 9. Explicit non-goals

- Do not implement TAT as a separate CRM-only calculation disconnected from laboratory records.
- Do not use Chatter as the TAT monitoring interface.
- Do not treat sample registration, result submission, or an intermediate approval as the stop event by default.
- Do not use illustrative dashboard figures as live or verified application data.
- Do not introduce arbitrary access gates or new role restrictions; use the application's existing security model unless a specific requirement is approved.

## 10. Current implementation status

The feature is partially implemented. The UI scaffold, quotation-to-sample TAT capture, laboratory receipt clock-start, CRM event projection and CRM monitoring query are in code. The complete TAT workflow is **not yet operational or tested end to end**.

### Implemented in code

- ERP sales quotation lines expose `TAT (days)` and persist the value in `salesline.TAT`.
- Laboratory sample registration reads the quoted TAT for each standard bundle and submits it with each individual sample. Where multiple quoted lines map to the same standard, the current registration mapping takes the longest line TAT as the sample-level target because the sample's final completion depends on all included tests. This aggregation rule still requires business-owner confirmation if line-specific commitments must be tracked separately.
- `sample_header.QuoteNo` preserves the selected quotation reference.
- `sample_tat_commitments` stores a per-sample snapshot keyed to `TestID` and `SampleID`, including quotation, standard, quoted TAT days and physical receipt timestamp.
- Physical receipt updates `sample_tat_commitments.received_at` in the same laboratory transaction as the receipt and queues the CRM lifecycle event.
- Registration and physical receipt events are projected by the authenticated CRM webhook into `crm_tat_samples`.
- The CRM Dashboard displays actual projection counts for registered-not-received, physically received, missing quoted target and report-issued records.
- The dedicated CRM TAT Monitoring page queries the projection, supports customer/sample, salesperson, date and record-status filters, and respects the existing CRM ownership scope.
- The customer list has a Laboratory TAT smart button that opens the filtered monitoring page.

### Database migrations required

Run each migration against the correct database before deploying the corresponding code:

1. Laboratory database: `blockchain/sql/migrations/20261216_add_sample_header_quote_no.sql`
2. Laboratory database: `blockchain/sql/migrations/20261216_create_sample_tat_commitments.sql`
3. CRM database: `smartcrm/sql/migrations/20261216_create_crm_tat_samples.sql`

The CRM projection migration must be applied before enabling the laboratory event publisher to send the new TAT lifecycle events. The sample-header quotation-reference migration must be applied before using the updated registration handler.

### Still outstanding

- Confirm and implement the authoritative final approved report-issuance event. A successful COA email is a dispatch event and is not automatically treated as report issuance.
- Confirm whether the maximum quoted line TAT per standard is the correct sample-level commitment when quoted test lines have different TAT values; otherwise extend the model to retain separate test-level commitments.
- Add the Laboratory Management System sample-details TAT panel.
- Approve the contractual day-count policy: calendar days or working days, business hours/cut-offs, holidays, and any pause/resume rules.
- Calculate expected completion, remaining time, elapsed contractual TAT, overdue duration and final outcome using that approved policy.
- Complete the CRM customer-level TAT history and sample drill-down.
- Implement approaching-deadline and overdue notifications/escalation.
- Add automated tests for migration compatibility, registration mapping, receipt idempotency, webhook retries/out-of-order events, date calculations and the full workflow.

### Verification status

The changes have been committed to the `DAMARIS` branch. Repository source was inspected after the edits, but PHP linting, JavaScript linting, migration execution against live schemas, browser testing and end-to-end integration tests have **not** been run. Do not treat the feature as production-ready until those checks pass.

## 11. Reference rule for future development

Whenever TAT work is requested, use this specification as the baseline. Preserve the division of responsibility: the Laboratory Management System owns operational TAT truth; the Accounting System supplies the commercial commitment; the CRM presents customer and sales visibility. Record approved changes to these decisions in this document before allowing implementation to diverge.
