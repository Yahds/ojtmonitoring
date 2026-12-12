-- when the adviser first opened the item they review. the student can unsubmit only while it is NULL,
-- and a new send clears it again
ALTER TABLE internrequirements ADD COLUMN adviser_opened_at DATETIME NULL;
ALTER TABLE weeklyreports ADD COLUMN adviser_opened_at DATETIME NULL;
ALTER TABLE journals ADD COLUMN adviser_opened_at DATETIME NULL;

-- items already waiting count as opened, so nobody can unsubmit something the adviser may be checking
UPDATE internrequirements SET adviser_opened_at = NOW() WHERE status = 'SUBMITTED';
UPDATE weeklyreports SET adviser_opened_at = NOW() WHERE status = 'PENDING';
UPDATE journals SET adviser_opened_at = NOW() WHERE status = 'PENDING';
