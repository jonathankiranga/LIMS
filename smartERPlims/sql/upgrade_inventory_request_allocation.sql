-- Upgrade existing inventory request tables for requester-independent store allocation.
-- Run once after backing up the database. Existing request allocations are preserved.
ALTER TABLE inventoryrequestheader
    MODIFY store_code VARCHAR(20) NULL;

ALTER TABLE inventoryrequestline
    MODIFY location_code VARCHAR(50) NULL;

 
-- Snapshot the stock/base unit and converted quantity at request submission.
-- Existing requests are backfilled using their saved part_per_unit factor.
ALTER TABLE inventoryrequestline
    ADD COLUMN base_unit_code VARCHAR(30) NULL AFTER unit_code,
    ADD COLUMN requested_base_qty DECIMAL(18,4) NOT NULL DEFAULT 0 AFTER requested_qty;

UPDATE inventoryrequestline l
LEFT JOIN stockmaster sm ON sm.itemcode=l.itemcode
SET l.base_unit_code=sm.subunits,
    l.requested_base_qty=ROUND(l.requested_qty * l.part_per_unit, 4)
WHERE l.requested_base_qty=0;
