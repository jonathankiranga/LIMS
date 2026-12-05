-- Repair requests approved by the earlier availability-splitting logic.
-- Back up first. This only reclassifies unissued/unreceived purchasing shortages
-- that have no linked purchase document; it preserves quantities already issued
-- and leaves lines with an actual purchase document or receipt untouched.
--
-- The correct workflow authorises the full requested quantity. Store availability
-- is checked later in Issue of Stock — Multi-store Allocation.
UPDATE inventoryrequestline l
INNER JOIN inventoryrequestheader h ON h.request_id=l.request_id
SET l.issue_qty=GREATEST(COALESCE(l.approved_qty,0),COALESCE(l.requested_base_qty,0)),
    l.purchase_qty=0,
    l.available_qty=0,
    l.fulfilment_status=CASE
        WHEN l.issued_qty >= GREATEST(COALESCE(l.approved_qty,0),COALESCE(l.requested_base_qty,0))-0.000001
            THEN 'fulfilled'
        WHEN l.issued_qty > 0 THEN 'partially_fulfilled'
        ELSE 'ready_to_issue'
    END
WHERE h.status IN ('approved','partially_fulfilled')
  AND COALESCE(l.purchase_qty,0)>0
  AND COALESCE(l.purchase_documentno,'')=''
  AND COALESCE(l.received_qty,0)=0;
