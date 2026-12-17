# SmartCRM Marketing and Business Development — Implementation Reference

## Purpose

This document records the proposed design for implementing the Marketing and Business Development requirements raised by Damaris.

The design borrows workflow concepts from Odoo CRM: lead and opportunity management, quotation links, scheduled activities, customer history and cross-application visibility. It is an architectural reference, not a proposal to reproduce Odoo or introduce a second ERP.

The governing requirement is that the three existing applications work together as one business environment. **Do not create parallel records, duplicate transactions or competing workflows.**

## 1. Application responsibilities

### SmartCRM — customer relationship and marketing workspace

SmartCRM is the primary workspace for the Marketing and Business Development team. It is responsible for leads, clients, contacts and opportunities; client categorisation and opportunity classification; quotation-request intake and tracking; links to quotations maintained in Accounting ERP; customer communications and scheduled follow-ups; notifications; marketer-facing sample progress and TAT; and payment follow-up activities with visibility of relevant outstanding balances.

CRM must not independently calculate or maintain authoritative quotations, invoices, receipts, allocations, laboratory results or sample workflow records.

### SmartERPLIMS — Accounting ERP

Accounting ERP remains authoritative for customer accounts and financial identifiers, preparing and issuing quotations, sales orders and invoices, recording payments and allocating receipts, customer balances and ageing, and financial records and LPO references.

CRM should display relevant accounting information and link to the source accounting records. Financial transactions must be created and maintained in Accounting ERP, not duplicated in CRM.

### SmartLIMS — laboratory operations

SmartLIMS remains authoritative for sample registration and receipt, laboratory processing and workflow status, laboratory TAT and progress, and recording, reviewing and approving laboratory results.

CRM consumes relevant sample events and status information for marketer visibility and notifications. It must not become a second laboratory workflow application.

## 2. Odoo CRM concepts to adapt

| Odoo concept | SmartCRM adaptation |
|---|---|
| Leads and opportunities | Existing CRM leads and opportunities |
| Quotations smart button | Linked Accounting ERP quotations on the CRM opportunity |
| Activities and activity plans | Calls, emails, meetings, reminders and scheduled follow-ups |
| Customer tags | Client categories and opportunity classifications |
| Chatter / record history | Existing CRM communications and activity history |
| Cross-application links | Links to authoritative ERP and SmartLIMS records |
| Follow-up management | Marketer activities driven by customer, quotation, sample and payment events |

Adapt the concepts to the existing PHP application and database. Do not introduce Odoo itself as a dependency.

## 3. Proposed customer journey

1. A lead or client is recorded in SmartCRM.
2. A business opportunity is created and assigned to a responsible marketer.
3. If pricing is required, the marketer submits a quotation request in CRM.
4. The quotation is prepared and issued in Accounting ERP.
5. CRM links the resulting ERP quotation to the originating request and opportunity.
6. When the client submits samples, SmartLIMS records the sample registration and subsequent physical receipt.
7. Relevant SmartLIMS events update the CRM-facing sample view and trigger notifications to the responsible marketer.
8. CRM displays sample progress, the agreed TAT and expected completion information.
9. Accounting ERP maintains invoices, receipts, allocations and balances.
10. The marketer records payment-related communications and next follow-up activities in CRM, using financial information supplied by Accounting ERP.

This provides one connected customer journey without making CRM the owner of every transaction.

## 4. Functional design

### 4.1 Quotation requests

Create a CRM quotation-request record with a unique request reference, client and contact inherited from the related opportunity, requesting marketer, responsible marketer, request date, description or scope, status and timestamps. The request register shows the requester and responsible marketer and exposes the linked ERP quotation's live document number, date, currency and status from the ERP record. The requester and assigned responsible marketer can access the request; the Unassigned scope is based on the request's assignee, while All remains team-wide. Supported request states are submitted, in progress, cancelled and quoted (the last is set when an ERP quotation is linked). If the ERP debtor mapping is added after the request was submitted, the link workflow resolves the current opportunity mapping and stores the resolved debtor key when the quotation is linked.

The quotation request and the quotation are separate records with separate responsibilities. The CRM request tracks the work requested; Accounting ERP owns the actual quotation, its lines, prices, taxes, terms and issued document.

Do not build a second quotation calculator or duplicate quotation document in CRM.

### 4.2 Quotation links

Show quotations related to the client and opportunity in CRM. Display live summary information from Accounting ERP (document number, date, customer, currency and ERP status) and provide a read-only CRM link to the actual ERP quotation record. The link resolves only when the quotation is linked to a CRM request visible to the current user.

The ERP quotation remains the authoritative record. Avoid independently maintained copies of quotation amounts or statuses.

### 4.3 Client categorisation

Support the requested client categories:

- New Client
- Existing Client
- Business Expansion

Important modelling rule: **Business Expansion should normally classify an opportunity, not permanently replace the client's category.** An existing client can pursue a new business expansion opportunity while remaining an existing client.

Colour coding is a CRM presentation concern. Use a consistent mapping derived from the category; do not use colour as the only representation of category.

### 4.4 Communications and follow-up activities

Use the existing CRM communications/activity model wherever possible. Support calls, emails, meetings, notes, next-action descriptions and follow-up dates.

Follow-up activities should be associated with the relevant client and, where applicable, the opportunity, quotation request, sample or invoice. Preserve the responsible marketer and the activity history.

Odoo-style activity plans may be considered for repeatable sequences of follow-up tasks, but do not add a separate activity engine if the existing CRM structures can support the requirement.

### 4.5 Sample submission notifications

Integrate with SmartLIMS events. Distinguish at least:

- Sample registered / submitted.
- Sample physically received by the laboratory.

These are not necessarily the same event. Notifications should identify the client, sample reference, event and responsible marketer. Prevent duplicate notifications when the same event is delivered more than once.

CRM should show the authoritative SmartLIMS sample reference and current status rather than creating a second sample record.

### 4.6 TAT monitoring

Display the agreed TAT and current laboratory progress in CRM using information from the authoritative source.

Before implementation, agree on the exact TAT start and stop events. A possible default is:

- Start: physical sample receipt by the laboratory.
- Stop: final approved report issued.

This is a proposed rule, not an assumption to hard-code. Contractual or laboratory-specific TAT rules may differ. Clarify treatment of partial submissions, additional tests, client holds, rejected samples and amended reports.

The CRM view should make expected completion and overdue status understandable to marketers without exposing controls that alter laboratory workflow.

### 4.7 Payment follow-ups

Accounting ERP supplies the authoritative invoice, receipt, allocation, outstanding balance and ageing information.

CRM supports the marketer's follow-up work, such as date and method of contact, person contacted, client response or payment commitment, promised payment date, LPO request or follow-up, and next action and follow-up date.

Marketers should not post receipts, change allocations or edit authoritative financial balances through CRM.

## 5. Integration and identity principles

- Use stable application identifiers to link records; do not rely on matching company names alone.
- Establish and document the canonical customer/account mapping between CRM, Accounting ERP and SmartLIMS.
- Retain each application's native record ID and store explicit cross-system references where required.
- Where the existing ERP customer account code is the established shared identifier, use it as the customer mapping key only after verifying the actual schema and data.
- Treat integration messages/events as potentially repeatable. Design idempotent processing to avoid duplicate links, notifications or status history.
- Preserve source timestamps and distinguish event time from the time CRM received the event.
- Define behaviour for missing mappings, inactive clients, failed integrations and records updated after initial synchronisation.
- Prefer existing integration mechanisms and configuration over introducing a second integration path.

The existing smartERPlims/includes/SampleSalesSyncConfig.php indicates that sample-to-sales integration configuration exists. Inspect its actual implementation and deployment configuration before deciding how CRM should consume sample or accounting information. Do not assume that the existing integration already provides every event or field required here.

## 6. Access and permissions

CRM should provide the team with a consolidated view, subject to role-based permissions.

- Marketers should see and manage their permitted client, opportunity, quotation-request and follow-up records.
- Team leaders should have the appropriate team-wide visibility.
- Accounting transaction creation, receipt posting and allocation remain restricted to authorised finance users.
- Laboratory workflow changes, result review and result approval remain restricted to authorised laboratory users.

Visibility in CRM does not imply permission to modify the source record in another application. Links and integrations must respect the permissions of the target application.

## 7. Suggested implementation sequence

1. **Audit existing CRM structures:** inspect client/lead identity, opportunity relationships, ownership, communications and automation before changing schema or UI.
2. **Client and opportunity classification:** implement category/classification behaviour and consistent colour presentation without breaking existing records.
3. **Quotation requests:** implement request tracking, requester/responsible-marketer visibility, request status handling, debtor-safe ERP quotation lookup, one-to-one quotation linking and a read-only view of the authoritative ERP quotation.
4. **Sample event integration:** identify available SmartLIMS registration and receipt events; implement reliable CRM notifications and linked sample visibility.
5. **TAT view:** agree start/stop rules and expose progress, expected completion and overdue state.
6. **Payment follow-ups:** expose relevant ERP financial information and add marketer activity tracking without permitting financial posting in CRM.
7. **Consolidated customer view:** bring the relevant records and actions together in the CRM client/opportunity workspace.
8. **Verification:** test permissions, cross-system identity mapping, duplicate event handling, failed synchronisation, record links and end-to-end customer journeys.

## 8. Non-negotiable design rules

1. One authoritative owner for each record type.
2. No duplicate quotation, invoice, receipt, sample or laboratory-result records in CRM.
3. CRM is the central marketing workspace, not a replacement for Accounting ERP or SmartLIMS.
4. Integrations must use stable identifiers, not names as the sole matching mechanism.
5. Marketer visibility must not grant unauthorised write access to finance or laboratory operations.
6. Preserve existing functionality and extend the current modules where practical.
7. Confirm business rules such as TAT calculation and category semantics before hard-coding them.

## 9. Existing code areas to inspect

The following paths were identified as relevant starting points during the initial repository review. Re-verify current contents and dependencies before implementation.

### SmartCRM

- smartcrm/Leads.php
- smartcrm/lead_details.php
- smartcrm/SectorSetup.php
- smartcrm/includes/crm_scope.php
- smartcrm/sql/crm_schema.sql

Relevant existing concepts include crm_leads, crm_opportunities, crm_opportunity_items and crm_communications.

### SmartERPLIMS

- smartERPlims/SalesQuotation.php
- smartERPlims/SalesInvoice.php
- smartERPlims/ReceitsAllocation.php
- smartERPlims/PrintCustAgeing.php
- smartERPlims/LaboratoryOder.php
- smartERPlims/includes/SampleSalesSyncConfig.php

### SmartLIMS

- blockchain/sampleregistration.php
- blockchain/Sample_Received.php
- blockchain/ajax/receiveSample.php
- blockchain/ajax/SampleRegistrationList.php
- blockchain/ajax/SamplesRecievedList.php

These are audit starting points, not confirmation that all required integration logic already exists.

## 10. Reference outcome

The target is a coordinated business environment in which a marketer can follow a client from lead and opportunity, through quotation and sample submission, to laboratory completion and payment follow-up—all from CRM—while the Accounting ERP and SmartLIMS remain authoritative for their own operations.

**Borrow Odoo's workflow discipline; preserve the existing three-application architecture and its sources of truth.**

## 11. Step 3 — Quotation request and ERP quotation workflow implementation

The Step 3 application code has been developed on the `DAMARIS` branch.

Implemented components:

- `smartcrm/QuotationRequests.php`: quotation request submission, request register, request status actions, marketer visibility scope, ERP quotation selection and linking.
- `smartcrm/api.php`: request creation and listing, ownership/assignee access, ERP quotation lookup by the mapped debtor account, one-to-one linking and live ERP quotation summary fields.
- `smartcrm/ERPQuotationView.php`: read-only display of the original ERP quotation header and lines.
- `smartcrm/Customers.php` and `smartcrm/Opportunities.php`: customer/opportunity smart-button access to requests and linked ERP quotations.
- `smartcrm/includes/crm_scope.php`: shared request visibility rule. The requester and assigned responsible marketer can access a request; Unassigned is based on the assignee field; All provides team-wide visibility.
- `smartcrm/sql/migrations/20261215_create_quotation_requests.sql`: CRM request table, debtor/opportunity relationships and a unique ERP quotation link constraint.

Integration rules:

1. The CRM request stores the business requirement, not quotation lines, prices, taxes or totals.
2. ERP quotation lookup is restricted to document type `54` and the uniquely mapped ERP debtor account code.
3. An ERP quotation can be linked to only one CRM request. The database unique key is the final duplicate-link safeguard.
4. A request created before its CRM lead/contact receives an ERP debtor mapping can resolve that mapping later when the marketer links the quotation. Conflicting lead/contact debtor mappings are rejected.
5. Linking sets the request status to `quoted`. CRM reads the document number, date, customer, currency and status from the live ERP sales header.
6. The CRM quotation view is read-only; changes to the actual quotation remain in SmartERPLIMS.

**Deployment dependency:** apply `smartcrm/sql/migrations/20261215_create_quotation_requests.sql` to the shared CRM/ERP database before using the request workflow. The code commits do not execute the database migration. PHP lint, live database integration and browser workflow verification remain outstanding; these are verification tasks after the development sequence is complete.

## 12. SmartCRM Odoo-inspired UI pass

A shared presentation layer has been added in `smartcrm/odoo-crm.css` and applied to the CRM workspace pages. The application shell now uses a compact purple top bar, a light left navigation rail, a breadcrumb strip and a light-grey content workspace. The navigation includes a direct Quotation Requests entry.

The page styling standardises list views, table headers/hover states, form controls, action buttons, status pills, modal surfaces and pipeline cards. Customer Workspace smart buttons now use compact count-bearing links for Opportunities, Activities, Quotation Requests and ERP Quotations, with client-side customer search. Quotation request states use distinct status treatments.

This is an Odoo-inspired visual treatment, not an Odoo code or framework dependency. Existing PHP endpoints, database ownership and business workflow behaviour are unchanged by the theme. Browser-level visual review and responsive testing are still required before calling the UI pass fully verified.


## 13. Sales performance KPI and monthly targets

The SmartCRM dashboard includes a monthly pipeline-performance panel backed by CRM opportunities and SmartCRM users.

### Monthly target configuration

- Each unblocked SmartCRM user has an independently configurable target for each calendar month.
- Targets are stored in `crm_sales_kpi_monthly_targets`, keyed by `userid` and the first day of the target month.
- Targets are assigned directly to the SmartCRM login user. No ERP salesperson mapping is required.
- A target is not copied forward automatically. Each month is independently configured so management can vary targets by season or business plan.
- Target changes are auditable through the shared database audit trail and retain created/updated user metadata.

### Pipeline performance calculation

- Source: `crm_opportunities`, grouped by `assigned_to`.
- Include non-archived opportunities whose `expected_close_date` falls within the selected calendar month.
- Sum `expected_value` as the user's pipeline value.
- Exclude opportunities in stages whose names contain "Won" or "Lost"; those are closed outcomes, not open pipeline.
- Attribute pipeline directly to `crm_opportunities.assigned_to`, which stores the SmartCRM user ID.
- Opportunities with a blank assignee or an assignee who is blocked/deleted remain visible as unassigned/unattributed pipeline rather than being credited to another user.

### Dashboard measures

For the selected month, show total configured target, open pipeline value, variance (pipeline value less target), and achievement percentage (pipeline value / target × 100). The representative table shows each user's target, open pipeline value, variance and achievement. A zero target is shown as "Not set".

Apply `smartcrm/sql/migrations/20261217_sales_targets_use_crm_user_pipeline.sql` after the original target-table migration. It renames the target key to `userid` and maps existing ERP salesperson-code targets to a matching SmartERPLIMS user where possible. Live database and browser testing are still required.
### Monthly target configuration

- Each active SmartERPLIMS sales representative has an independently configurable target for each calendar month.
- Targets are stored in `crm_sales_kpi_monthly_targets`, keyed by `salespersoncode` and the first day of the target month.
- A target is not copied forward automatically. Each month is independently configured so management can vary targets by season or business plan.
- Target changes are auditable through the shared database audit trail and retain created/updated user metadata.

### Actual sales calculation

- Source: `salesheader` joined to `salesline` on document number and document type.
- Include posted sales invoices (`documenttype=10`, `released=2`) and subtract posted sales credit notes (`documenttype=13`, `released=3`).
- Use `postingdate` to assign each document to the month in which it was posted.
- Sum `salesline.invoiceamount` as the line gross amount, applying a negative sign to credit notes.
- Convert each document currency to the company's functional currency using the same `currencies.rate` basis used by SmartERPLIMS General Ledger posting. Targets and dashboard amounts are expressed in that functional currency.
- Attribute each invoice using `salesheader.salespersoncode`; do not silently substitute `debtors.salesman` or the logged-in ERP user.
- Invoices with a blank, inactive or unknown representative remain visible in the unassigned/unattributed amount rather than being credited to another representative.

### Dashboard measures

For the selected month, show total configured target, actual posted sales, variance (actual less target), and achievement percentage (actual / target × 100). The representative table shows each person's target, actual, variance and achievement. A zero target is shown as “Not set” for achievement to avoid division by zero.

### Deployment and validation

Apply `smartcrm/sql/migrations/20261215_create_sales_kpi_monthly_targets.sql` to the shared `mozillaerpv2` database before enabling the KPI. Validate representative codes, posted invoice status and sales-line amount semantics against the live database. The current source review confirms the invoice posting flow writes document type 10 and sets `released=2`, while credit notes use document type 13 and `released=3`. Both preserve `salespersoncode`. The General Ledger posting uses the currency rate from `currencies`; the KPI converts to the company functional currency on the same rate basis. Live database and browser testing are still required.


## 14. SmartCRM user documentation

A user-facing manual is maintained at `smartcrm/docs/USER_GUIDE.md`. It documents the CRM workspaces, operational boundaries between SmartCRM, SmartERPLIMS and SmartLIMS, lead-to-opportunity handling, customer/debtor mapping, the full quotation-request-to-ERP-quotation workflow, monthly sales KPI targets, communications, reports, automation, sector setup, archived opportunities and common quotation-link errors. The in-application `smartcrm/Help.php` page provides an accessible quick guide and links to the full manual. `smartcrm/dashboard.php` exposes Help in the primary CRM navigation. Keep the manual aligned with actual implemented controls and update it whenever workflow or UI behaviour changes.


## 14. Step 6 — Customer payment visibility and marketer follow-ups

The first implementation pass is committed on `DAMARIS`.

Implemented:
- `smartcrm/CustomerPayments.php` provides a customer payment workspace linked from the Customers register.
- `listCustomerPaymentData` reads the customer's account balance and posted invoice/receipt information directly from Accounting ERP tables.
- Invoice remaining balance is calculated from `customerstatement.Grossamount` plus the signed allocations in `receiptsallocation`, matching the existing ERP ageing and allocation convention.
- Invoice overdue status is based on a positive remaining invoice balance and the ERP invoice `salesheader.duedate`.
- Receipts display posted amount, allocated amount and unallocated amount using the receipt journal reference in `receiptsallocation`.
- Marketer follow-ups are stored as ordinary `crm_communications` records, with the ERP debtor and optional invoice reference retained in the existing JSON `metadata` field.
- The CRM API exposes read-only ERP financial data. The follow-up save action writes only a CRM communication; it does not post or allocate financial transactions.

Accounting ownership:
- `customerstatement` is the source for posted customer account movements and net account balance.
- `salesheader` supplies invoice header dates, due dates and currency.
- `receiptsallocation` supplies invoice settlement and receipt allocation values.
- CRM does not create local invoice, receipt, allocation or balance copies.

Verification still required before production sign-off:
- PHP lint and browser testing of the new page and API actions.
- Run against the deployed `mozillaerpv2` schema and representative accounts containing fully paid, partially paid, overdue, unallocated-receipt and credit-note cases.
- Reconcile displayed account balance, invoice outstanding and receipt allocation values against ERP customer statements and ageing.
- Confirm that the production MySQL version supports the JSON functions used to retrieve payment follow-up metadata.
