# Inventory / reagent request workflow

## Agreed scope
- Users request active items already registered in `stockmaster`; no catalogue creation.
- Existing approval permissions are reused: requesters inherit the stock-issue page permission and approvers inherit the stock-issue approval permission.
- Each request line can use a normal store or the tank assigned to that item.
- A request can be fulfilled by stock issue, purchasing, or both.
- Existing ERP stock ledger, FIFO/batch/serial, RFQ/PO and GRN routines remain authoritative.
- All newly introduced table and column names are lowercase.

## Files
- `sql/create_inventory_request_tables.sql`: additive schema migration and page-security registration.
- `InventoryRequest.php`: submit requests and view the current user's recent requests.
- `ApproveInventoryRequests.php`: review, approve or reject pending requests.
- `includes/MainMenuLinksArray_lims.php`: adds both menu entries.

## Approval behaviour
Approval records the approver and calculates an availability snapshot for each line:
- Normal store items: sum of the existing `stockledger` quantities for the selected item and store.
- Tank-managed items: sum of `tanktrans.units` for the selected item and tank.

It splits each approved line into a planned issue quantity and a purchasing shortage. The balance is not reserved: it must be rechecked at actual issue posting. Approval does not create a type-40 issue document, post a ledger movement, create an RFQ or create a purchase order.

## Deployment steps
1. Back up the database and apply the SQL migration in a test database.
2. Copy the two PHP pages into the SmartERPlims application directory.
3. The migration registers the pages in `scripts`, copying the current security token from the corresponding stock issue and approval pages.
4. Test requester and approver access with their existing security roles.
5. Test request submission, duplicate item prevention, inactive items, store/tank validation, approval, rejection, no stock, partial stock, concurrent approvals and database rollback.
6. Review the issue and procurement fulfilment adapters before enabling fulfilment.

## Known integration boundary
The PHP pages establish request capture and approval only. The issue and procurement fulfilment adapters remain separate work. This is deliberate: issue posting must use the existing FIFO/batch/serial-aware type-40 process, while procurement requires the ERP's supplier, price, currency, RFQ and PO details. No automated stock posting or purchasing is enabled by these pages.

## Validation
The PHP files have been reviewed against the repository's existing DB/session conventions, but have not been executed against a working PHP/MySQL installation. The migration and pages must be tested against a restored copy of the target database before production deployment.
