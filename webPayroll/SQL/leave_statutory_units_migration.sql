-- Safe, additive migration for statutory leave duration units.
-- Run once against the WEBPAYROLL database after deploying the matching PHP files.
-- Unlike the original leave_management_migration.sql, this script does not DROP tables.

ALTER TABLE prlleavetypes
    ADD COLUMN entitlement_unit ENUM('WORKING_DAYS','CALENDAR_DAYS','CALENDAR_MONTHS') NOT NULL DEFAULT 'WORKING_DAYS' AFTER default_days,
    ADD COLUMN default_quantity DECIMAL(6,2) NOT NULL DEFAULT 0.00 AFTER entitlement_unit,
    ADD COLUMN pay_percentage DECIMAL(5,2) NOT NULL DEFAULT 100.00 AFTER paid_leave;

ALTER TABLE prlleaveapplications
    ADD COLUMN pay_percentage DECIMAL(5,2) NOT NULL DEFAULT 100.00 AFTER is_paid;

-- Preserve existing configured values as quantities before applying statutory defaults.
UPDATE prlleavetypes
SET default_quantity = default_days,
    entitlement_unit = 'WORKING_DAYS';

-- Existing annual-leave carryover records use the statutory 18-month period
-- measured from the end of the leave-earning year.
UPDATE prlleavecarrovers lc
INNER JOIN prlleavetypes lt ON lc.leavetype_id = lt.leavetype_id
SET lc.expiry_date = DATE_ADD(CONCAT(lc.from_year, '-12-31'), INTERVAL 18 MONTH)
WHERE lt.leavetype_code = 'ANNUAL' AND lc.status = 'ACTIVE';

-- Employment Act 2007, sections 28-30.
UPDATE prlleavetypes
SET default_days = 21,
    default_quantity = 21.00,
    entitlement_unit = 'WORKING_DAYS',
    paid_leave = 1,
    allow_carryover = 1,
    max_carryover_days = 0,
    pro_rata_applicable = 1,
    statutory_leave = 1,
    description = 'Statutory minimum: 21 working days with full pay after each 12 consecutive months of service. The current employer-configured balance policy pro-rates partial calendar years at 1.75 working days per completed month; section 28(1)(b) separately requires 1.75 days per completed month on qualifying termination.'
WHERE leavetype_code = 'ANNUAL';

UPDATE prlleavetypes
SET default_days = 3,
    default_quantity = 3.00,
    entitlement_unit = 'CALENDAR_MONTHS',
    paid_leave = 1,
    requires_medical_certificate = 0,
    pro_rata_applicable = 0,
    allow_carryover = 0,
    encashable = 0,
    statutory_leave = 1,
    gender_applicable = 'FEMALE',
    description = 'Three calendar months maternity leave with full pay. The end date is calculated by calendar months, not by converting months to a fixed number of days.'
WHERE leavetype_code = 'MATERNITY';

UPDATE prlleavetypes
SET default_days = 14,
    default_quantity = 14.00,
    entitlement_unit = 'CALENDAR_DAYS',
    paid_leave = 1,
    requires_medical_certificate = 0,
    pro_rata_applicable = 0,
    allow_carryover = 0,
    encashable = 0,
    statutory_leave = 1,
    gender_applicable = 'MALE',
    description = 'Two weeks paternity leave with full pay (14 calendar days).'
WHERE leavetype_code = 'PATERNITY';

UPDATE prlleavetypes
SET default_days = 7,
    default_quantity = 7.00,
    entitlement_unit = 'CALENDAR_DAYS',
    paid_leave = 1,
    requires_medical_certificate = 1,
    min_service_months = 2,
    pro_rata_applicable = 0,
    allow_carryover = 0,
    encashable = 0,
    statutory_leave = 1,
    description = 'First seven days of statutory sick leave at full pay in each 12 consecutive months of service, after two consecutive months of service and subject to the statutory medical certificate.'
WHERE leavetype_code = 'SICK_FULL';

UPDATE prlleavetypes
SET default_days = 7,
    default_quantity = 7.00,
    entitlement_unit = 'CALENDAR_DAYS',
    paid_leave = 1,
    requires_medical_certificate = 1,
    min_service_months = 2,
    pro_rata_applicable = 0,
    allow_carryover = 0,
    encashable = 0,
    statutory_leave = 1,
    description = 'Next seven days of statutory sick leave at half pay after the seven full-pay sick-leave days have been exhausted in the same 12 consecutive months of service.'
WHERE leavetype_code = 'SICK_HALF';

UPDATE prlleavetypes SET pay_percentage = 100.00;
UPDATE prlleavetypes SET pay_percentage = 50.00 WHERE leavetype_code = 'SICK_HALF';

-- New statutory entitlement introduced by section 29A: one month pre-adoptive leave with full pay.
INSERT INTO prlleavetypes
    (leavetype_code, leavetype_name, leavetype_name_short, default_days, entitlement_unit, default_quantity,
     paid_leave, requires_medical_certificate, requires_approval, allow_carryover, max_carryover_days,
     pro_rata_applicable, encashable, requires_handover, min_service_months, statutory_leave,
     can_be_advanced, gender_applicable, color_code, active, sort_order, description)
VALUES
    ('PRE_ADOPTIVE', 'Pre-Adoptive Leave', 'Pre-Adoptive', 1, 'CALENDAR_MONTHS', 1.00,
     1, 0, 1, 0, 0, 0, 0, 0, 0, 1, 0, 'ALL', '#20c997', 1, 8,
     'One calendar month pre-adoptive leave with full pay, subject to the statutory notice and supporting documentation requirements.')
ON DUPLICATE KEY UPDATE
    leavetype_name = VALUES(leavetype_name),
    leavetype_name_short = VALUES(leavetype_name_short),
    default_days = VALUES(default_days),
    entitlement_unit = VALUES(entitlement_unit),
    default_quantity = VALUES(default_quantity),
    paid_leave = VALUES(paid_leave),
    requires_medical_certificate = VALUES(requires_medical_certificate),
    statutory_leave = VALUES(statutory_leave),
    description = VALUES(description),
    active = 1;

-- Preserve the statutory pay rate on each existing application.
UPDATE prlleaveapplications la
INNER JOIN prlleavetypes lt ON la.leavetype_id = lt.leavetype_id
SET la.pay_percentage = lt.pay_percentage;

-- Correct existing balances created from the previous incorrect statutory defaults.
-- Only rows that still match the old seeded defaults are changed; manually adjusted
-- employee balances are preserved. Existing used/pending quantities are retained.
UPDATE prlleavebalances lb
INNER JOIN prlleavetypes lt ON lb.leavetype_id = lt.leavetype_id
INNER JOIN prlemployeemaster e ON lb.pfno = e.pf_no
SET lb.entitled_days = ROUND((21.00 / 12) *
    CASE
        WHEN e.dateemployed IS NULL THEN 12
        WHEN e.dateemployed > CONCAT(lb.year, '-12-31') THEN 0
        WHEN e.dateemployed <= CONCAT(lb.year, '-01-01') THEN 12
        ELSE 12 - MONTH(e.dateemployed) + CASE WHEN DAY(e.dateemployed) = 1 THEN 1 ELSE 0 END
    END, 2),
    lb.available_days = GREATEST(0,
        ROUND((21.00 / 12) *
            CASE
                WHEN e.dateemployed IS NULL THEN 12
        WHEN e.dateemployed > CONCAT(lb.year, '-12-31') THEN 0
                WHEN e.dateemployed <= CONCAT(lb.year, '-01-01') THEN 12
                ELSE 12 - MONTH(e.dateemployed) + CASE WHEN DAY(e.dateemployed) = 1 THEN 1 ELSE 0 END
            END, 2)
        + lb.carried_over_days - lb.used_days - lb.pending_days - lb.encashed_days)
WHERE lt.leavetype_code = 'ANNUAL'
  AND lb.entitled_days = ROUND((28.00 / 12) *
    CASE
        WHEN e.dateemployed IS NULL THEN 12
        WHEN e.dateemployed > CONCAT(lb.year, '-12-31') THEN 0
        WHEN e.dateemployed <= CONCAT(lb.year, '-01-01') THEN 12
        ELSE 12 - MONTH(e.dateemployed) + CASE WHEN DAY(e.dateemployed) = 1 THEN 1 ELSE 0 END
    END);

UPDATE prlleavebalances lb
INNER JOIN prlleavetypes lt ON lb.leavetype_id = lt.leavetype_id
SET lb.entitled_days = 3.00,
    lb.available_days = GREATEST(0, 3.00 + lb.carried_over_days - lb.used_days - lb.pending_days - lb.encashed_days)
WHERE lt.leavetype_code = 'MATERNITY' AND lb.entitled_days = 90.00;

UPDATE prlleavebalances lb
INNER JOIN prlleavetypes lt ON lb.leavetype_id = lt.leavetype_id
SET lb.entitled_days = 14.00,
    lb.available_days = GREATEST(0, 14.00 + lb.carried_over_days - lb.used_days - lb.pending_days - lb.encashed_days)
WHERE lt.leavetype_code = 'PATERNITY' AND lb.entitled_days = 10.00;

UPDATE prlleavebalances lb
INNER JOIN prlleavetypes lt ON lb.leavetype_id = lt.leavetype_id
SET lb.entitled_days = 7.00,
    lb.available_days = GREATEST(0, 7.00 + lb.carried_over_days - lb.used_days - lb.pending_days - lb.encashed_days)
WHERE lt.leavetype_code IN ('SICK_FULL', 'SICK_HALF') AND lb.entitled_days = 30.00;

-- Ensure the newly added leave type has an approval route.
INSERT INTO prlleaveworkflows
    (leavetype_id, approval_level, approver_type, requires_all_levels, allow_escalation, escalation_days, active)
SELECT leavetype_id, 1, 'HOD', 1, 1, 3, 1
FROM prlleavetypes
WHERE leavetype_code = 'PRE_ADOPTIVE'
  AND NOT EXISTS (
      SELECT 1 FROM prlleaveworkflows w
      WHERE w.leavetype_id = prlleavetypes.leavetype_id
        AND w.active = 1
  );
