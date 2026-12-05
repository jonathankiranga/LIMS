-- Store-scoped FIFO batch ownership.
-- Run once after backing up the database.
-- Existing batches are assigned only when their GRN maps to a purchase header.
-- Unmatched batches remain NULL and must not be issued against a selected store.
ALTER TABLE stockregister
    ADD COLUMN store_code VARCHAR(20) NULL AFTER itemcode;

UPDATE stockregister sr
INNER JOIN (
    SELECT journal, itemcode, MIN(store) AS store_code
    FROM stockledger
    WHERE store IS NOT NULL AND TRIM(store) <> ''
    GROUP BY journal, itemcode
    HAVING COUNT(DISTINCT store) = 1
) ledger_store
    ON ledger_store.journal = sr.journal
   AND ledger_store.itemcode = sr.itemcode
SET sr.store_code = ledger_store.store_code
WHERE sr.store_code IS NULL OR sr.store_code = '';

CREATE INDEX idx_stockregister_item_store_fifo
    ON stockregister (itemcode, store_code, rowid);
