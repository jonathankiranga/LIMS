# Inventory / reagent request workflow

## Scope agreed
- Requests may contain active items already registered in `stockmaster` only.
- The existing approval process is to be reused.
- A request may be fulfilled by stock issue, purchasing, or a combination of both.
- Existing ERP stock, purchase-order, RFQ and GRN posting routines remain authoritative.
- New database table and column names are lowercase.

## Migration
Apply `smartERPlims/sql/create_inventory_request_tables.sql` only after backing up the database. It creates:
- `inventoryrequestheader`: request ownership, store, purpose, dates and approval state.
- `inventoryrequestline`: requested/available/approved/issued/purchased/received quantities and links to existing fulfilment documents.

The migration deliberately does not add foreign keys to legacy ERP tables because their key definitions and storage engines vary across installations. The line-to-header relationship is enforced by a foreign key within the new tables.

## Important integration rules
1. Do not create stock ledger entries when a request is submitted or approved.
2. Calculate availability from `stockledger` for the selected item and store; do not trust `stockmaster.averagestock`.
3. Recheck stock inside the issue-posting transaction immediately before posting.
4. Use existing type-40 stock issue and FIFO/batch/serial routines for actual issues.
5. Pass shortages to the existing procurement/RFQ/PO workflow. Do not fabricate supplier, price, currency or purchasing data.
6. Persist the linked issue/RFQ/PO document references and enforce one-time fulfilment to prevent duplicate postings.
7. Keep request approval distinct from the existing type-40 issue authorisation. A request must be approved before issue or procurement hand-off.
8. Do not expose direct SQL writes to the browser; all writes must be server-side, validated and protected by the ERP session/FormID conventions.

## Current implementation status
This branch contains the additive schema migration and integration contract only. The PHP workflow pages and posting adapters are not yet implemented. This is intentional: the existing type-40 page has an approval/posting split, and the purchasing process has mandatory supplier, pricing and RFQ details. Those paths must be integrated and tested before enabling the workflow in a live ERP.

## Deployment
1. Back up the database.
2. Review the migration and run it in a test database first.
3. Implement and test the PHP request, approval and fulfilment pages against the target installation.
4. Test mixed fulfilment, partial receipts, rejected requests, insufficient stock at posting, duplicate submissions, and rollback behaviour.
5. Only then deploy the PHP pages and migration to production.
