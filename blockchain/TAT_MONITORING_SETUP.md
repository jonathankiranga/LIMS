# Laboratory TAT Monitoring — Deployment and Operations

This document applies to the `DAMARIS` implementation.

## 1. Apply migrations

Apply in order.

ERP database:
```text
smartERPlims/database/migrations/20261216_add_salesline_tat.sql
```

Laboratory database:
```text
Laboratory database:
```text
blockchain/sql/migrations/20261216_add_sample_header_quote_no.sql
blockchain/sql/migrations/20261216_create_sample_tat_commitments.sql
blockchain/sql/migrations/20261216_complete_tat_workflow.sql
blockchain/sql/migrations/20261216_add_sample_test_start_timestamp.sql
```

CRM database:
```text
smartcrm/sql/migrations/20261216_create_crm_tat_samples.sql
smartcrm/sql/migrations/20261216_create_crm_tat_sample_metrics.sql
```

Do not enable the laboratory event publisher for the new TAT events until both CRM migrations have been applied. The outbox retries failed deliveries, but the missing projection table will cause avoidable retries.

## 2. Configure the day-count rule

The initial policy row uses calendar days, a 24-hour warning threshold, and the Africa/Nairobi timezone.

To use working days:
```sql
UPDATE sample_tat_policy
SET day_count_mode = 'working_days',
    updated_by = 'administrator'
WHERE policy_id = 1;
```

Working-day mode excludes Saturday and Sunday and dates entered into `sample_tat_holidays`. Load the applicable Kenyan public holidays before changing the policy:

```sql
INSERT INTO sample_tat_holidays (holiday_date, holiday_name, created_by)
VALUES
('2027-01-01', 'New Year', 'administrator'),
('2027-04-02', 'Good Friday', 'administrator');
```

The example dates above are examples only; maintain the actual approved annual holiday calendar. The current implementation is day-based. It does not yet apply business-hour windows or intraday cut-off times.

## 3. Schedule the two laboratory jobs

Run the TAT calculator every five minutes and the CRM event publisher every minute. On Windows Task Scheduler, create two recurring tasks using the same PHP executable/configuration used by the Laboratory Management System.

Example Linux cron entries:
```cron
*/5 * * * * php /path/to/blockchain/cron/process_sample_tat.php >> /path/to/logs/sample_tat.log 2>&1
* * * * * php /path/to/blockchain/cron/publish_crm_events.php >> /path/to/logs/crm_events.log 2>&1
```

The publisher requires `CRM_WEBHOOK_URL` and `CRM_INTEGRATION_SECRET` in its CLI configuration. The CRM web runtime must have the same `CRM_INTEGRATION_SECRET`. Keep the secret outside Git and outside the public web root.

## 4. Laboratory testing timestamps and report issuance

The COA records three separate laboratory milestones: physical receipt from `samples_received.received_at`, first actual result-entry action from `sample_tests.dateteststarted`, and completion of all required test-result review from `sample_tests.datetestended`. Registration does not set the testing-start timestamp. The first result-entry action queues `testing_started`; completion queues `testing_completed`. Neither changes the contractual TAT start, which remains physical receipt.



1. All test result rows for a sample must be finally approved (`StatusID = 4`).
2. The Approved Samples screen displays **Mark final report issued**.
3. The user confirms formal issuance.
4. The endpoint records the database timestamp and issuing user in `sample_tat_report_issues`; for samples with a TAT commitment it also sets `sample_tat_commitments.report_issued_at`.
5. The event is queued to the existing CRM outbox.
6. Email dispatch remains a separate action and does not stop TAT.

Samples registered before TAT capture may not have a commitment row. The report can still be formally issued and audited, but no TAT outcome can be calculated for that sample.

## 5. Pause and resume

Open the sample's TAT Details panel. Enter a reason before pausing. Resume closes the active pause. The user, reason, pause timestamp, and resume timestamp are retained in `sample_tat_pauses`.

Use pauses only for authorised holds under the laboratory's contractual procedure. Pausing does not delete or overwrite the original receipt timestamp.

## 6. Automated checks

Run the pure calculation tests:
```bash
php blockchain/tests/tat_calculation_test.php
```

Optional database smoke test against a disposable Laboratory test database:
```bash
TAT_TEST_DB_HOST=127.0.0.1 TAT_TEST_DB_NAME=lims_test TAT_TEST_DB_USER=lims_test TAT_TEST_DB_PASSWORD=secret php blockchain/tests/tat_database_smoke_test.php
```

The database smoke test creates synthetic records inside a transaction and rolls them back. Do not point it at production.

## 7. End-to-end verification

Verify the complete path in a test environment:
- Contractual TAT is read from the ERP quotation's `salesline.TAT`, transferred through the quotation API, and copied to the matching LIMS standard/sample; browser-posted TAT values are not authoritative.
- Registration does not start the clock.
- Physical receipt starts the clock using the database timestamp.
- Calendar and working-day deadlines are correct, including weekends and configured holidays.
- Pause/resume extends the deadline and excludes paused duration from elapsed active time.
- Warning and overdue transitions generate one CRM event per sample/status/deadline.
- Final report issuance is rejected until every test row is finally approved.
- Formal issuance stops the clock; preview and email dispatch do not.
- Duplicate requests and retried/out-of-order events do not regress the CRM projection.
- CRM dashboard, monitoring filters, customer history, and sample drill-down show the same values as the Laboratory system.

PHP lint, live database migration execution, browser verification, and full cross-system end-to-end tests must be completed in the deployment environment before production release.
