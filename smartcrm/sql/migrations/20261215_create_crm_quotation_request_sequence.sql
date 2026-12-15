-- Register the dedicated document-number sequence for CRM quotation requests.
-- Transaction type 27 is reserved for CRM Quotation Requests.
-- The insert is idempotent and deliberately does not overwrite an existing type 27 row.
-- If type 27 is already configured with another meaning in the target database,
-- stop and resolve that conflict before deploying the CRM numbering change.

INSERT INTO `systypes_1` (`typeid`, `typename`, `typeno`, `prefix`)
SELECT 27, 'CRM Quotation Request', 0, 'QR-'
WHERE NOT EXISTS (
    SELECT 1
    FROM `systypes_1`
    WHERE `typeid` = 27
);
