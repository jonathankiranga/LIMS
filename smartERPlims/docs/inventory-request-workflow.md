# Inventory / reagent request workflow

## Agreed scope
- Users request active items already registered in `stockmaster`; no catalogue creation.
- Existing approval conventions are reused.
- A request can be fulfilled by stock issue, purchasing, or both.
- Existing ERP stock ledger, FIFO/batch/serial, RFQ/PO and GRN routines remain authoritative.
- All newly introduced table and column names are lowercase.

## Files
- `sql/create_inventory_request_tables.sql`: additive schema migration.
- `InventoryRequest.php`: submit requests and view the current user's recent requests.
- `ApproveInventoryRequests.php`: review, approve or reject pending requests.

## Approval behaviour
Approval records the approver and calculates a stock-ledger balance snapshot for the request's selected store. It splits each line into a planned issue quantity and a purchase shortage. The balance is not reserved: it must be rechecked at actual issue posting. Approval does not create a type-40 issue document, post a ledger movement, create an RFQ or create a purchase order.

## Deployment steps
1. Back up the database and apply the SQL migration in a test database.
2. Copy the two PHP pages into the SmartERPlims application directory.
3. Register both pages in Page Security and grant access to the appropriate requester and approver roles.
4. Add menu links only after the security tokens are assigned.
5. Test request submission, duplicate item prevention, inactive items, approval, rejection, no stock, partial stock, concurrent approvals and database rollback.

## Known integration boundary
The PHP pages establish request capture and approval only. The issue and procurement fulfilment adapters remain separate work. This is deliberate: issue posting must use the existing FIFO/batch/serial-aware type-40 process, while procurement requires the ERP's supplier, price, currency, RFQ and PO details. No automated stock posting or purchasing is enabled by these pages.

## Stock balance limitation
The approval snapshot uses the existing stock ledger by item and store. Tank-managed stock uses the separate production/tank balance path in the legacy application and must be integrated with that path before tank items are approved for automated issue allocation.
