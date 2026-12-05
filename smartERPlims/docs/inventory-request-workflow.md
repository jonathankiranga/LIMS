# Inventory / reagent request workflow

## Agreed workflow

- Requesters select active stock items already registered in `stockmaster`; they do not select a store.
- The request captures the entered quantity, unit, configured pack conversion and converted base-stock quantity.
- Approvers authorise the requested quantity. The approval page is read-only for quantities and does not inspect stock balances, choose stores, reserve stock or split the request into stock and purchasing quantities.
- The approved base quantity becomes the maximum quantity that may be issued.
- Store selection and multi-store allocation happen only in `Approvedstock.php`, presented as **Issue of Stock — Multi-store Allocation**.
- One request line may be split across multiple stores. Each allocation is checked against that store's current stock-ledger and FIFO batch balance.
- Stock issue posting creates the type-40 document, consumes store-scoped FIFO batches, posts the stock ledger and records each store allocation for audit/history.
- Partial issues remain outstanding. The request is fulfilled only when the full approved issue quantity has been posted.
- SmarterPLIMS is store-based; this workflow does not use tanks or production workflows.
- All newly introduced table and column names are lowercase.

## Files

- `sql/create_inventory_request_tables.sql`: additive request, line, allocation-history and idempotency schema.
- `sql/upgrade_inventory_request_allocation.sql`: upgrade for existing request headers/lines and base-unit conversion fields.
- `sql/upgrade_inventory_request_issue_allocations.sql`: allocation-history and duplicate-submission protection tables.
- `sql/repair_approved_request_issue_quantities.sql`: safely reclassifies earlier approved lines whose apparent purchasing shortage was created by the old approval-time stock calculation; it leaves lines linked to a purchase document or receipt untouched.
- `InventoryRequest.php`: submit requests and view the current user's recent requests.
- `ApproveInventoryRequests.php`: authorise or reject requests without allocating stock.
- `Approvedstock.php`: Issue of Stock — Multi-store Allocation window.
- `includes/MainMenuLinksArray_lims.php`: exposes the workflow in the Inventory menu.
- `homepageApp.php`: exposes the request, approval, issue and stock-report links in the Stock Request app.

## Approval rules

For each valid request line:

- `approved_qty = requested_base_qty`
- `issue_qty = approved_qty`
- `purchase_qty = 0` at approval
- No store is selected and no stock balance is reserved or deducted.

The storekeeper later allocates the approved outstanding quantity across one or more stores. If stock is insufficient, the storekeeper can post a partial allocation; the unissued approved quantity remains outstanding for a later issue. Any procurement decision is a separate workflow and must not silently reduce the approved quantity.

## Issue of Stock — Multi-store Allocation

1. Select an approved request from the outstanding request list.
2. The window pre-fills the requester, department, purpose, item, approved quantity, unit conversion, previously issued quantity and remaining quantity.
3. Add one or more stores against each item and enter the base-unit quantity to issue from each store.
4. The server validates the combined allocations against the approved outstanding quantity and rechecks each selected store's stock-ledger and FIFO availability inside the posting transaction.
5. FIFO is consumed only from the selected store. Each store allocation is retained in `inventoryrequestissueallocation`.
6. The issue is posted as a type-40 document. Failed posting rolls back the complete submission; a repeated submission token is rejected.
7. A partial issue leaves the remaining quantity available for another issue. The request status changes to fulfilled only when the approved issue quantity has been fully posted.

## Deployment and validation

1. Back up the database.
2. Confirm the request tables and the two issue-allocation tables exist. Apply only the migration scripts not already applied; do not rerun non-idempotent ALTER statements.
3. Review and, after backup, run `sql/repair_approved_request_issue_quantities.sql` if existing approved requests were processed by the old approval-time stock calculation.
4. Deploy the changed PHP files and menu definitions.
5. Test with a restored database copy: request conversion, approval without store selection, multiple stores for one item, store-level shortage, partial issue followed by a second issue, FIFO batch depletion, duplicate submission, and rollback after a posting error.
6. Confirm the user's role has access to the new menu entry and `Approvedstock.php`.

The source has been reviewed, but no live PHP/MySQL, browser or posting test has been performed in this change.
