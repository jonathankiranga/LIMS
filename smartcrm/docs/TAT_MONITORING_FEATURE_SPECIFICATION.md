# Laboratory Turnaround Time (TAT) Monitoring

**Implementation status:** Implemented in source on `DAMARIS`; deployment and end-to-end verification remain outstanding.  
**Scope:** Accounting System, Laboratory Management System, and CRM.

## 1. Architecture and ownership

- The Accounting System supplies the quoted TAT commitment.
- The Laboratory Management System owns the authoritative commitment snapshot, receipt timestamp, final report issuance timestamp, day-count policy, holidays, pauses, deadline calculations, and TAT state.
- The CRM is a read-only projection for customer and sales visibility. It does not independently calculate deadlines.
- Laboratory lifecycle and metric changes use the existing signed event outbox and CRM webhook. Duplicate and out-of-order events are handled idempotently.

## 2. Clock start and stop

**Start:** physical receipt recorded by `blockchain/ajax/receiveSample.php`. The database timestamp in `sample_tat_commitments.received_at` is authoritative.

**Stop:** a user explicitly records formal final report issuance from the Approved Samples screen. The endpoint `blockchain/ajax/issue_sample_report.php` verifies that every `test_results` row for the sample has `StatusID = 4`, then records the issuance timestamp and issuer in the report-issue audit table.

COA preview and COA email dispatch are separate actions. Neither one automatically stops TAT. A successful email delivery is not treated as proof that the report was formally issued.

The original issue timestamp is retained if the user repeats the action. Report issue history is append-only in `sample_tat_report_issues`.

## 3. Deadline policy and calculation

The Laboratory database migration creates `sample_tat_policy` with an explicit initial policy:

- `day_count_mode = calendar_days`
- `warning_hours = 24`
- `timezone_name = Africa/Nairobi`

The initial calendar-day policy is a working default, not a substitute for contractual approval. To switch to working days, update the singleton policy row:

```sql
UPDATE sample_tat_policy
SET day_count_mode = 'working_days',
    updated_by = 'your-user-id'
WHERE policy_id = 1;
```

Working-day calculations exclude Saturdays, Sundays, and dates in `sample_tat_holidays`. Maintain the holiday calendar before enabling working-day mode:

```sql
INSERT INTO sample_tat_holidays (holiday_date, holiday_name, created_by)
VALUES ('2027-01-01', 'New Year', 'administrator');
```

The quoted TAT is stored as a number of days. The deadline uses the receipt time-of-day plus the configured number of calendar or working dates. The current implementation does not apply intraday business-hour windows, daily cut-off times, or partial-day service calendars.

Authorised pauses are recorded in `sample_tat_pauses`. The pause endpoint requires a reason, records the user and timestamp, prevents concurrent active pauses, and records the resume user/time. Paused duration is added back to the deadline and excluded from elapsed active time. An active hold is displayed as `paused`.

Runtime values are stored in `sample_tat_runtime`:
- `deadline_at`
- `tat_status`
- `elapsed_seconds`
- `remaining_seconds`
- `outcome`
- `calculated_at`

The current status values include `awaiting_receipt`, `missing_target`, `within_tat`, `approaching_deadline`, `overdue`, `paused`, `completed_within_tat`, and `completed_late`.

## 4. User interfaces

### Laboratory Management System

- `SampleTATDetails.php?sample_id=...` displays the quotation reference, quoted target, day-count mode, receipt time, deadline, elapsed time, remaining/overdue duration, issuance timestamp, outcome, and pause history.
- The sample receipt modal and Approved Samples list link to the TAT details panel.
- The TAT details panel exposes reasoned pause/resume controls.
- The Approved Samples list exposes an explicit **Mark final report issued** action after final approval.

### CRM

- Dashboard TAT KPIs show registered, approaching-deadline, overdue, within-TAT, paused, issued, and completed-late counts.
- `TATMonitoring.php` displays sample-level deadline, elapsed, remaining/overdue, report-issued timestamp, status, and status filters.
- `TATSample.php?sample_id=...` provides sample drill-down, customer TAT history, and the CRM lifecycle/alert event history.
- Existing customer ownership scope is applied to the monitoring list and sample detail.

## 5. Notifications and scheduled processing

Run `blockchain/cron/process_sample_tat.php` every five minutes. It recalculates current runtime metrics from laboratory source records and queues an event when a sample changes TAT status.

Approaching-deadline and overdue alerts are deduplicated by sample, alert type, and deadline in `sample_tat_notifications`. Alert events are published through the existing laboratory outbox and appear in CRM Chatter and the sample lifecycle history. Repeated cron runs do not create a new alert for the same sample/status/deadline.

The existing publisher `blockchain/cron/publish_crm_events.php` must continue running (normally every minute) to deliver queued events. Configure `CRM_WEBHOOK_URL` and `CRM_INTEGRATION_SECRET` in the laboratory CLI runtime, and the matching `CRM_INTEGRATION_SECRET` in the CRM web runtime.

## 6. Database migrations

Apply migrations to the correct databases, in this order.

**Laboratory database:**
1. `blockchain/sql/migrations/20261216_add_sample_header_quote_no.sql`
2. `blockchain/sql/migrations/20261216_create_sample_tat_commitments.sql`
3. `blockchain/sql/migrations/20261216_complete_tat_workflow.sql`

**CRM database:**
1. `smartcrm/sql/migrations/20261216_create_crm_tat_samples.sql`
2. `smartcrm/sql/migrations/20261216_create_crm_tat_sample_metrics.sql`

Apply the CRM migrations before enabling the laboratory event publisher for TAT events. Apply the laboratory migrations before deploying registration, receipt, pause, report-issuance, and scheduled calculation code.

## 7. Quotation aggregation rule

The current sample registration mapping takes the longest quoted line TAT when multiple quotation lines map to the same standard, because the sample is not complete until all included tests are ready. This is the existing implementation rule and still requires confirmation if the commercial commitment is intended to be measured independently per quotation line or test.

## 8. Verification and acceptance

Deployment instructions and scheduler configuration are in `blockchain/TAT_MONITORING_SETUP.md`.

The source now contains the implementation for the seven requested work areas:

1. Explicit final approved report issuance event and TAT stop timestamp.
2. Deadline, elapsed, remaining, overdue, and completion-outcome calculations.
3. Calendar-day/working-day policy, holiday exclusions, and auditable pause/resume.
4. Laboratory sample TAT details panel.
5. Scheduled approaching-deadline and overdue alert generation.
6. CRM customer history and sample drill-down.
7. Automated calendar/working-day unit tests and an opt-in MySQL-backed pause/resume smoke test are added under `blockchain/tests/`. The cross-system CRM/Laboratory end-to-end suite and its execution remain outstanding.

Before production use, verify:
- Apply all five migrations to the correct database instances.
- Configure the chosen contractual day-count policy and load the applicable holidays.
- Confirm that the 24-hour warning threshold and initial calendar-day default match business policy.
- Run the TAT processor every five minutes and the CRM event publisher every minute.
- Test receipt start, final issue stop, duplicate issue clicks, rejected/non-final samples, pauses/resumes, weekend/holiday deadlines, overdue transitions, CRM webhook retries, and out-of-order events.
- Run PHP lint and browser tests against the deployed PHP/MySQL versions.
- Test the full flow from quotation to sample registration, physical receipt, final approval, report issuance, and CRM projection.

No claim of production verification is made by this specification. The code must not be considered production-ready until the migrations, PHP checks, browser checks, and end-to-end tests pass.
