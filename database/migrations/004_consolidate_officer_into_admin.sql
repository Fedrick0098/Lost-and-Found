-- Consolidate legacy Officer accounts into the Admin role.
-- Run once after the previous migrations on an existing database.
START TRANSACTION;
UPDATE users
SET role_id = (SELECT id FROM roles WHERE name = 'admin' LIMIT 1)
WHERE role_id = (SELECT id FROM roles WHERE name = 'officer' LIMIT 1);
DELETE FROM roles WHERE name = 'officer';
COMMIT;
