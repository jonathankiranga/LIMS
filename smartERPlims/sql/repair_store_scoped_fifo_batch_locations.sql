-- Repair store ownership for FIFO batches created before the receipt-store fix.
-- Safe to run after upgrade_store_scoped_fifo.sql has added stockregister.store_code.
-- A batch is mapped only when its journal + item identifies exactly one store
-- in stockledger. Ambiguous batches remain unmapped and are not offered for issue.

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
WHERE sr.store_code IS NULL OR TRIM(sr.store_code) = '';
