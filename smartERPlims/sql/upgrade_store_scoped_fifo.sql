-- Store-scoped FIFO batch ownership.
-- Run once after backing up the database.
-- Existing batches are assigned only when their GRN maps to a purchase header.
-- Unmatched batches remain NULL and must not be issued against a selected store.
ALTER TABLE stockregister
    ADD COLUMN store_code VARCHAR(20) NULL AFTER itemcode;

UPDATE stockregister sr
INNER JOIN purchaseheader ph
    ON ph.documentno = sr.GRN
SET sr.store_code = ph.locationcode
WHERE sr.store_code IS NULL
  AND ph.locationcode IS NOT NULL
  AND ph.locationcode <> '';

CREATE INDEX idx_stockregister_item_store_fifo
    ON stockregister (itemcode, store_code, rowid);
