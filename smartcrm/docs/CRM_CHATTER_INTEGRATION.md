# SmartCRM Chatter — Accounting and SmartLIMS Integration

## Purpose

SmartCRM is the marketer-facing customer timeline. It stores CRM messages and compact, idempotent event summaries from the two authoritative systems:

- SmartERPLIMS owns quotations, sales orders, invoices, receipts, allocations and debtor balances.
- SmartLIMS owns sample registration, physical receipt, analysis/review workflow, approvals and COA delivery.

CRM Chatter does not create or modify those source transactions.

## CRM database migration

Run `smartcrm/sql/migrations/20261215_create_crm_chatter.sql` against the shared Accounting/CRM database (normally `mozillaerpv2`).

The customer smart button depends on the existing canonical customer-link migration:

`smartcrm/sql/migrations/20261215_link_crm_customers_to_debtors.sql`

That migration adds `newcontacts.debtor_pkey`. Apply it if it has not already been run. CRM customer Chatter links use `debtors.pkey`, not company-name matching.

## SmartLIMS outbox migration

Run `blockchain/sql/migrations/20261215_create_crm_event_outbox.sql` against the database configured by `blockchain/include/config.php` (`DB_NAME`).

The outbox is written in the same database transaction as the relevant SmartLIMS operation. A separate worker retries delivery so an unavailable CRM endpoint does not cause the laboratory operation to be repeated by the user.

## Server configuration

Set the following environment variables in the SmartCRM PHP web runtime and in the SmartLIMS PHP CLI/Task Scheduler runtime:

- `CRM_INTEGRATION_SECRET`: the same randomly generated secret in both runtimes; minimum 32 characters.
- `CRM_WEBHOOK_URL`: the absolute HTTPS URL of `smartcrm/CRMChatterWebhook.php`, configured only for SmartLIMS.

Do not commit the secret to Git. The CRM webhook authenticates requests with an HMAC-SHA256 signature over the timestamp and exact JSON request body and rejects requests older than five minutes.

Run `blockchain/cron/publish_crm_events.php` every minute (or at a suitable shorter interval) using PHP CLI. Failed deliveries are retained in `crm_event_outbox` and retried up to 20 attempts. Successful delivery is idempotent at the CRM end using `source_event_key`.

## Events currently published

### SmartERPLIMS — direct shared-database publication

- Sales quotation created.
- Sales quotation revised.
- Sales quotation confirmed.
- Sales order created.
- Sales order confirmed.
- Sales invoice posted to the General Ledger.
- Customer payment/receipt recorded through Cash Journal.
- Receipt allocation to an invoice.

The Accounting publisher resolves the ERP customer code to exactly one `debtors.pkey`. If the code is missing or ambiguous, it logs the issue and does not attach the event to a possibly incorrect customer.

### SmartLIMS — transactional outbox

- Sample registered.
- Sample physically received by the laboratory.
- Test results submitted for review.
- Departmental review decision.
- Final sample approval, rejection or return for reanalysis.
- Previously approved sample reopened for analysis.
- COA successfully emailed to the customer.

The SmartLIMS publisher uses the sample's `sample_header.CustomerID` as the ERP customer code. CRM resolves it to `debtors.pkey` only when the mapping is unambiguous. Unresolved events are retained in CRM without a customer link and remain visible in the global Chatter feed for reconciliation.

## CRM interface

- `smartcrm/CRMChatter.php` displays the consolidated event timeline.
- `smartcrm/Customers.php` exposes a Customer Chatter smart button when the CRM contact has a `debtor_pkey`.
- Users can post CRM messages and internal notes to the customer timeline.
- Creating or changing a CRM quotation request writes a CRM Chatter event.
- Linking an ERP quotation to a CRM request writes a CRM event and a system handover message into that ERP quotation's Chatter.
- When opened for a specific debtor, Chatter also displays live ERP net balance, open invoice balance and overdue invoice balance. These are read from Accounting tables; CRM does not store a second financial balance.

## Current boundaries

The CRM request-to-ERP quotation association currently occurs through the existing CRM **Link ERP quotation** action after the ERP quotation exists. Opening the request picker or smart button does not create the link. Once the user selects and links the quotation, the CRM request is updated and the original request summary is copied into the ERP quotation Chatter in the same database transaction.

The current event publishers cover the listed lifecycle milestones. They do not yet publish every possible ERP or laboratory mutation. In particular, quotation dispatch/delivery, credit-note posting, receipt reversal/deletion, manual allocation reversal, dispatch/delivery of sales orders, and COA download without email need their own confirmed source transaction hooks before they can be represented as events.

Do not infer a source status from a screen view or from a document number alone. Add an event only after the authoritative source operation succeeds.

## Deployment and verification

1. Apply the CRM Chatter migration.
2. Apply the existing CRM customer-to-debtor link migration if it has not already been applied.
3. Apply the SmartLIMS outbox migration to the configured LIMS database.
4. Set the shared HMAC secret in the SmartCRM web runtime and SmartLIMS web/CLI runtimes; set the webhook URL in SmartLIMS.
5. Deploy the updated SmartCRM, SmartERPLIMS and SmartLIMS files from the `DAMARIS` branch.
6. Schedule the SmartLIMS outbox worker.
7. Test one customer end-to-end: create/revise/confirm a quotation, create/confirm a sales order, post an invoice, record a customer payment, allocate it, register and physically receive a sample, submit results, approve the sample and email its COA.
8. Confirm each event appears once in the customer's Chatter, the global feed, and that the financial snapshot agrees with the ERP account statement.
9. Test an ambiguous customer code and a temporarily unavailable webhook. Neither should attach an event to the wrong debtor; the LIMS outbox should retain failed deliveries for retry.

PHP lint, database migration execution, browser testing and live end-to-end integration testing have not been run by this repository edit.
