-- Upgrade existing inventory request tables for requester-independent store allocation.
-- Run once after backing up the database. Existing request allocations are preserved.
ALTER TABLE inventoryrequestheader
    MODIFY store_code VARCHAR(20) NULL;

ALTER TABLE inventoryrequestline
    MODIFY location_code VARCHAR(50) NULL;
