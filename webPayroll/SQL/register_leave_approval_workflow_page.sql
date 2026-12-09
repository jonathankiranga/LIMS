-- Register the Leave Approval Workflow Configuration page.
-- Safe to run repeatedly on an existing WebPayroll database.
INSERT INTO scripts (script, pagesecurity, description)
SELECT 'prlleaveworkflows.php', 15, 'Configure and validate leave approval workflows'
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM scripts WHERE script = 'prlleaveworkflows.php'
);
