# SmartCRM User Guide
## Marketing and Business Development Workspace

**Application:** SmartCRM  
**Audience:** Marketers, Business Development staff and team leaders  
**Related systems:** Accounting System (Accounting ERP) and Laboratory Management System

---

## 1. What SmartCRM is for

SmartCRM is the workspace for managing customer relationships and marketing work. It helps the team record leads, develop opportunities, request quotations, record communications, follow up customers and monitor sales performance.

SmartCRM is not the accounting ledger and it is not the laboratory workflow system. Each application remains responsible for its own records:

| Application | Owns |
|---|---|
| SmartCRM | Leads, CRM customer classification, opportunities, quotation requests, communications, follow-ups and marketing reporting |
| Accounting System | Debtor accounts, formal quotations, sales orders, invoices, receipts, allocations and customer balances |
| Laboratory Management System | Sample registration and receipt, laboratory workflow, results, approvals and laboratory records |

A link or summary in CRM does not transfer ownership of the underlying ERP or laboratory record to CRM.

## 2. Opening SmartCRM

1. Sign in using your normal ERP/CRM account.
2. Open the SmartCRM workspace.
3. Use the left navigation to open Dashboard, Leads, Customers, Quotation Requests, Communications, Reports, Pipeline, Automation, Setup or Archived.
4. Use the top-right Logout link to end the session.

The Dashboard is the landing page. The left navigation opens each main workspace inside the CRM content area. The Help item opens the in-application guide. Some detail pages are opened contextually from a customer, opportunity or quotation request rather than from a separate main-menu item.

## 3. Dashboard and sales performance

The dashboard provides a summary of CRM activity and a read-only Sales Performance panel. Monthly target maintenance is handled separately in the Sales Targets workspace.

### Sales Performance KPI

The KPI reads posted sales transactions from Accounting System. It is not based on opportunity expected values or on the marketer who happens to be logged in.

- **Sales attribution:** the salesperson code on each ERP sales document (`salesheader.salespersoncode`).
- **Sales period:** ERP posting date, grouped into the selected calendar month.
- **Actual sales:** posted sales invoices less posted sales credit notes, converted to the company's functional currency using the ERP currency rates.
- **Monthly target:** a separately configured target for each active ERP sales representative and calendar month.
- **Variance:** net actual sales minus the configured target.
- **Achievement:** net actual sales divided by the configured target. If no target is configured, achievement is shown as not set.
- **Unassigned invoices:** posted sales documents without a valid active sales representative are shown separately; they are not silently attributed to the logged-in user.

### Set or change a monthly target

1. Open **Sales Targets** from the CRM navigation.
2. Select the target month.
3. Enter the monthly target for the required sales representative.
4. Select **Save** on that representative's row.
5. Confirm the saved status and refreshed values.

Targets are monthly. Setting a target for one month does not automatically create targets for other months. Enter amounts in the company's functional currency displayed by the KPI. The Dashboard is read-only; it does not provide target entry or saving.

**Important:** the KPI follows the salesperson recorded on each ERP sales document. If a transaction is attributed to the wrong salesperson in Accounting System, correct the source ERP attribution; do not try to correct the KPI by changing a CRM opportunity owner.

## 4. Sales Targets

Open **Sales Targets** from the main navigation to maintain monthly targets for Accounting System sales representatives. Select the target month, enter each representative's monthly target, and select **Save** on that row. Net actual sales, variance and achievement are calculated from posted ERP invoices less posted credit notes. The dashboard displays read-only performance figures; target editing is not available there.

## 5. Leads

A lead is a prospective customer or an unqualified business enquiry.

### Create a lead

1. Open **Leads**.
2. Select **New Lead**.
3. Enter the company name (required) and available contact details.
4. Select the sector, source, lead status and responsible CRM user where applicable.
5. Add notes and a next follow-up date where known.
6. Save the lead.

Use the search box and status/assignment filters to find records. The visibility selector supports My Leads, Unassigned Leads and All Sales Reps, subject to the current user's access.

### Lead statuses

The current lead screen uses these statuses:

- **New:** enquiry recorded and not yet contacted.
- **Contacted:** initial contact has been made.
- **Qualified:** the enquiry has been assessed as a genuine potential opportunity.
- **Quotation:** a quotation is being prepared or has been requested.
- **Negotiation:** commercial discussions are underway.
- **Converted:** the lead has been converted into an opportunity.
- **Lost:** the lead will not proceed.

Use the status that reflects the actual sales conversation. A lead status is not the status of an ERP quotation or laboratory sample.

### Convert a lead to an opportunity

Use **Convert** on the lead row. The system can also offer conversion after a new lead is saved. Conversion creates an opportunity in the Pipeline using the lead as its source. Continue managing the active sales pursuit from the opportunity record.

### Import leads from Excel

1. Select **Import from Excel**.
2. Upload an .xlsx or .xls workbook containing a header row.
3. Map workbook columns to CRM fields and map user/sector values.
4. Validate and preview the rows.
5. Resolve validation errors shown in the preview.
6. Confirm the import.

Use the downloadable template where available. Company Name is required. Review the preview before confirming; do not assume that a successful upload alone has imported the records.

## 6. Customers

The Customers workspace is used to view CRM customer records and maintain CRM classification. It does not create or alter the authoritative ERP debtor account.

Customer categories are maintained on the customer record:

- **New Client** — blue category badge.
- **Existing Client** — green category badge.

The Customers workspace provides a category filter as well as text search. Category colours are visual indicators; the category text remains visible and is the authoritative value.

**Business Expansion** is an opportunity classification, not a permanent replacement for the customer's category. It is shown with a purple badge on opportunity cards. A new-business opportunity uses a blue badge. An existing customer can therefore remain an Existing Client while pursuing a Business Expansion opportunity.

Customer workspace smart buttons provide contextual access to related Opportunities, Activities, Quotation Requests and ERP Quotations where records exist. Use these links to move between the customer and its related CRM work.

### ERP debtor creation and linking

Submitting a quotation request automatically resolves the ERP debtor for the opportunity's CRM customer:

1. CRM reuses an existing debtor link on the opportunity's lead or contact.
2. If no debtor is linked, CRM creates the debtor in SmartERPLIMS using the customer currency selected on the request.
3. The new debtor uses the first customer posting group returned by Accounting System's `postinggroups` table.
4. CRM stores the resulting `debtors.pkey` in the CRM contact's `debtor_pkey` field. If the opportunity has no contact record yet, CRM creates and attaches one.
5. If a debtor was already linked, its existing currency and posting group are retained; the currency selected on the form does not overwrite the debtor's settings.
6. Finance prepares the formal quotation in SmartERPLIMS against that linked debtor. CRM does not create quotation lines, prices or totals.

If an ERP quotation cannot be found for a request, check that the opportunity is associated with the intended CRM customer and that the ERP quotation was saved against the linked debtor. Do not manually create another debtor for a request that already has a valid debtor link.

## 7. Opportunities and Pipeline

An opportunity represents an active potential sale. Open **Pipeline** to view opportunities arranged by sales stage.

The sales pipeline stage at position 4 is **Quotation** (60% probability), followed by Negotiation. This is an opportunity pipeline stage; the Lead status list also uses **Quotation**.

### Create or edit an opportunity

1. Open **Pipeline**.
2. Select **New Opportunity**.
3. Enter the opportunity name.
4. Link the relevant lead and/or customer contact where applicable.
5. Select the opportunity classification and pipeline stage.
6. Enter expected value, probability, expected close date, assigned user, description and next step as applicable.
7. Save the opportunity.

Use the scope selector to view My Opportunities, Unassigned Opportunities or All Opportunities. Use the time-period filter to narrow the pipeline view.

### Opportunity classification

The classification describes the nature of this sales pursuit. Business Expansion identifies additional business being pursued from an existing customer; it does not change the customer's permanent category.

### Activities and quotation requests

The opportunity record provides access to its activity history and related quotation requests. When pricing is required, create the quotation request from the Quotation Requests workspace or the relevant opportunity context.

### Archive an opportunity

Use the archive control on the opportunity card when the opportunity should leave the active pipeline but its history must be retained. Archived opportunities can be reviewed from **Archived**. Archiving is not the same as deleting a customer, lead or ERP transaction.

## 8. Quotation Requests — complete end-to-end workflow

This is the formal hand-off between Marketing and Finance. A quotation request is an instruction to prepare a quotation; it is **not** the quotation itself.

### 7.1 Before submitting a request

The request must be attached to an existing, active CRM opportunity. Make sure the opportunity represents the correct customer and that its lead/contact relationship is correct.

For the later ERP quotation link to work, the CRM lead or contact must be mapped to the correct ERP debtor account. The debtor's ERP customer code must be unique. If the opportunity's lead and contact point to different ERP debtor accounts, resolve that conflict before linking an ERP quotation.

### 7.2 Submit the request in SmartCRM

1. Open **Quotation Requests**.
2. In **Submit a quotation request**, select the relevant **Opportunity**.
3. Confirm the **Request date**.
4. Enter the **Quotation scope / requirements**.
5. Include enough detail for Finance to price the work correctly: requested tests or services, quantities, sample/location details, client specifications, deliverables, assumptions and any special commercial requirements.
6. Select **Submit Request**.

The opportunity is required. The request date and scope are required. The request is recorded with a generated reference in the format `QR-YYYY-######`.

The system records the logged-in user as the requester. The responsible marketer is inherited from the opportunity assignment. The request form does not independently assign a different marketer; change the opportunity assignment first if responsibility needs to change.

### 7.3 Track the request

The request register shows:
- Request reference and date.
- Customer and opportunity.
- Requester and responsible marketer.
- Scope/requirements.
- Request status.
- Linked ERP quotation, if one has been linked.
- Available actions.

Use the visibility selector:
- **My Requests:** requests where you are the requester or responsible assigned marketer.
- **Unassigned Requests:** requests with no responsible marketer assigned.
- **All Requests:** team-wide request visibility permitted by your CRM access.

The register is limited to the most recent 250 matching requests. Use the customer/opportunity context or linked quotation view to narrow the work when appropriate.

### 7.4 Request status meanings and actions

| Status | Meaning | What the user can do |
|---|---|---|
| Submitted | The request has been captured and is awaiting work. | Mark it In Progress, link an ERP quotation when ready, or cancel it. |
| In Progress | The request is being handled. | Link the ERP quotation when ready, or cancel it. |
| Quoted | An ERP quotation has been linked. | Open the linked ERP quotation in read-only CRM view. |
| Cancelled | The request has been cancelled. | It remains visible for history; it cannot be linked through the normal workflow. |

The user can change an unlinked request between Submitted and In Progress, or cancel it. Once an ERP quotation is linked, the request status is controlled by that link and cannot be changed through the ordinary status action. A cancelled request cannot be linked.

### 7.5 Prepare the actual quotation in Accounting System

The marketer's CRM request does not generate prices, quotation lines, taxes or commercial terms.

1. Finance or another authorised quotation preparer opens **Accounting System**.
2. Locate the correct ERP debtor/customer account.
3. Prepare the actual customer quotation using the normal ERP quotation process.
4. Verify the customer, requested scope, quantities, prices, taxes, currency and terms.
5. Save/complete the quotation in Accounting System according to the ERP process.
6. Return to SmartCRM to link the resulting ERP quotation to the request.

The CRM integration searches existing Accounting System quotation documents (ERP document type 54) for the mapped debtor account. It does not create an ERP quotation.

### 7.6 Link the completed ERP quotation to the CRM request

1. In the request register, locate the correct request.
2. Select **Link ERP quotation**.
3. The quotation picker lists existing ERP quotations for the request's uniquely mapped debtor account that are not already linked to another CRM request.
4. Confirm the document number, date, customer, currency and ERP status.
5. Select the correct quotation.
6. Select **Link quotation**.

On success, the request becomes **Quoted** and the ERP quotation is associated with that request. Each ERP quotation can be linked to only one CRM request. The system checks that the quotation belongs to the mapped debtor account; it will reject a quotation for another customer.

### 7.7 View the linked quotation

Select the ERP quotation document link in the request register, or use the customer/opportunity smart button where available. SmartCRM opens **ERPQuotationView**.

The view displays the original ERP quotation header and lines, including item code, description, unit of measure, quantity, unit price, VAT, line amount, document date, customer, currency and ERP status. It is read-only. To amend prices, lines, taxes or terms, use the authorised Accounting System quotation screen.

### 7.8 Common quotation-request problems

| Message / symptom | Likely cause and resolution |
|---|---|
| No opportunities in the selector | Create or locate an active opportunity within your access scope. |
| Opportunity not found or outside access scope | Check that you have access to the opportunity and that it is not archived. |
| No ERP quotations found | Confirm that Finance has created the quotation in Accounting System for the correct debtor account. |
| Link this opportunity to an ERP debtor account | Map the CRM lead/contact to the correct ERP debtor account. |
| Lead and contact point to different ERP debtor accounts | Correct the conflicting CRM-to-debtor mapping before linking. |
| ERP debtor account code is not unique | Finance/ERP administration must resolve duplicate debtor item codes; CRM will not guess which account is correct. |
| Quotation does not belong to mapped debtor | Select the quotation for the correct customer, or correct the CRM debtor mapping. |
| Quotation already linked | That ERP quotation is already associated with another CRM request. Use the correct quotation/request relationship; do not create a duplicate link. |
| Cancelled request cannot be linked | Create a new request against the correct opportunity if the work is still required. |

### 7.9 Responsibilities at a glance

| Activity | Responsible application / team |
|---|---|
| Capture business need and request scope | SmartCRM / Marketer |
| Track request and responsible marketer | SmartCRM |
| Price tests/services and prepare formal quotation | Accounting System / authorised quotation preparer |
| Maintain quotation lines, tax, currency and terms | Accounting System |
| Link the ERP quotation to the request | SmartCRM / authorised user with request access |
| View linked quotation | SmartCRM (read-only view of ERP data) |
| Amend or issue the formal quotation | Accounting System |

## 9. Communications and follow-ups

Use **Communications** to record customer interactions and preserve the relationship history.

Available entry types include:
- Email
- Call
- Meeting
- Note

When logging an interaction:
1. Select the communication type.
2. Select direction where applicable.
3. Enter posting date and subject.
4. Record the content, outcome and relevant contact details.
5. Add the next action and next follow-up date when a further action is required.
6. Save the record.

Use the communication history to understand what was discussed and what the next commitment is. The record's creator is retained as **Logged By**; communication logs are not reassigned as if they were opportunities. Assignment controls, where shown for an unassigned log, are for assigning responsibility to the log and do not rewrite its creator.

## 10. Reports

Open **Reports** to review the Communications Report.

1. Select the communication visibility scope.
2. Optionally set From date and To date.
3. Select **Run Report**.
4. Review the returned communication history.
5. Select **Export to Excel (.xlsx)** when a spreadsheet copy is required.
6. Use **Clear Dates** to remove the date range.

The report includes interaction details such as customer/contact, sector, type, direction, subject, outcome, next action, follow-up date and Logged By. Report visibility follows the selected CRM scope.

## 11. Automation

Open **Automation** to configure CRM rules.

The screen provides quick setup examples for:
- Sending an email notification when a lead status changes.
- Creating a task when a follow-up becomes overdue.

A custom rule has a name, trigger, optional conditions, priority and one or more actions. Save the rule, then use the rule list to edit, enable/disable or delete it.

Automation should be used to support follow-up discipline. Check the trigger, conditions and actions carefully before enabling a rule. Do not assume that a rule has run merely because it has been saved; confirm the resulting task or notification.

## 12. Sector Setup

Open **Setup** to manage the sector classifications used by Leads and lead imports.

- **Sector Description:** readable name shown to users.
- **Sector Tag:** short identifier used to distinguish the sector.
- **Status:** Active or Inactive.

Create a sector by entering its description and tag, then selecting Save Sector. Use Edit to change an existing sector. Use Activate/Deactivate to control whether a sector is active for selection. Avoid creating duplicate descriptions or tags.

## 13. Archived opportunities

Open **Archived** to review opportunities removed from the active pipeline. Archiving retains the opportunity record; it is not a delete operation. Use the active Pipeline for current sales work.

## 14. Access, data quality and safe operating rules

- Use your own login. Do not share credentials.
- The CRM scope selector changes which records are displayed; it does not grant access beyond the user's permissions.
- Keep customer and debtor mappings accurate. Do not rely on company-name similarity to select an ERP customer.
- Keep opportunity ownership accurate because quotation-request responsibility is inherited from the opportunity.
- Put enough detail in the quotation scope for Finance to prepare a correct quotation without repeatedly chasing the marketer.
- Do not enter or change formal prices, taxes, receipts, invoice allocations or debtor balances in CRM.
- Do not use CRM to change sample status, laboratory results or approvals. Those belong to Laboratory Management System.
- If a page reports that your session has expired, sign in again and retry the action. Confirm whether the record was saved before submitting it a second time.

## 15. Current feature boundaries and deployment notes

- The quotation request feature requires the database migration `smartcrm/sql/migrations/20261215_create_quotation_requests.sql` to be applied to the shared CRM/ERP database before use.
- The sales KPI requires `smartcrm/sql/migrations/20261215_create_sales_kpi_monthly_targets.sql` to be applied before monthly targets can be saved.
- CRM quotation requests link existing ERP quotations; they do not create quotations.
- The CRM quotation view is read-only.
- The KPI reflects posted ERP transactions and the salesperson code stored on those transactions.
- Sample notifications, TAT monitoring and payment follow-up integrations are separate implementation areas; do not assume that every proposed integration is active merely because it is described in the Damaris implementation plan.

For operational issues, provide the CRM page, request reference or opportunity ID, the action attempted and the exact error message to the system administrator.


## Customer payment follow-ups

Open **Customers → Payments & Follow-ups** to view the selected ERP debtor account's current net balance, posted sales invoices, invoice due dates, remaining invoice balances, overdue invoices, and customer receipts with allocated and unallocated amounts.

Use **Record Marketer Follow-up** to log a call, email, meeting or note. A follow-up may be linked to an open invoice or recorded at customer level, and may include the outcome, next action and next follow-up date.

These financial details are read from SmartERPLIMS. SmartCRM follow-up records are communications only: they do not post receipts, allocate payments, change invoices or modify customer balances.
