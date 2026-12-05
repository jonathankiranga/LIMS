-- Add configurable equity classifications for SmarterPLIMS financial reporting.
-- Run once against each SmarterPLIMS company database before deploying the PHP changes.
ALTER TABLE `acct`
    ADD COLUMN `EquityRole` VARCHAR(32) NOT NULL DEFAULT '' AFTER `Calculation`;
