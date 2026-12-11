-- moves demo dates forward by whole weeks; the timestamp changes on every migrate, so flyway reruns this file
SET @run_at = '${flyway:timestamp}';

CREATE TABLE IF NOT EXISTS demo_clock (
  id TINYINT PRIMARY KEY,
  shifted_on DATE NOT NULL
);

-- the first time: the dates were made relative to the day the demo files ran
INSERT IGNORE INTO demo_clock (id, shifted_on)
SELECT 1, COALESCE(DATE(MAX(installed_on)), CURDATE()) FROM flyway_schema_history WHERE version IN ('29.1', '33.1');

SET @days = (SELECT FLOOR(DATEDIFF(CURDATE(), shifted_on) / 7) * 7 FROM demo_clock WHERE id = 1);

-- things that already happened (sent, made, chosen) never move past today
UPDATE interns SET deployed_on = deployed_on + INTERVAL @days DAY,
  evaluation_received_on = LEAST(evaluation_received_on + INTERVAL @days DAY, CURDATE()),
  finished_on = LEAST(finished_on + INTERVAL @days DAY, CURDATE()), withdrawn_on = LEAST(withdrawn_on + INTERVAL @days DAY, CURDATE())
WHERE @days > 0;
UPDATE advisers SET deactivated_on = LEAST(deactivated_on + INTERVAL @days DAY, NOW()) WHERE @days > 0;
UPDATE internrequirements SET datesubmitted = LEAST(datesubmitted + INTERVAL @days DAY, CURDATE()), due_date = due_date + INTERVAL @days DAY WHERE @days > 0;
UPDATE requirement_deadlines SET due_date = due_date + INTERVAL @days DAY WHERE @days > 0;
UPDATE requirement_versions SET submitted_at = LEAST(submitted_at + INTERVAL @days DAY, NOW()), reviewed_at = LEAST(reviewed_at + INTERVAL @days DAY, NOW()) WHERE @days > 0;
UPDATE weeklyreports SET datesubmitted = LEAST(datesubmitted + INTERVAL @days DAY, CURDATE()), week_start = week_start + INTERVAL @days DAY,
  submitted_at = LEAST(submitted_at + INTERVAL @days DAY, NOW()), due_at = due_at + INTERVAL @days DAY
WHERE @days > 0;
-- newest first, so a moved day never lands on a day of the same report that hasn't moved yet
UPDATE weeklyreport_days SET work_date = work_date + INTERVAL @days DAY WHERE @days > 0 ORDER BY work_date DESC;
UPDATE weeklyreport_absences SET absent_date = absent_date + INTERVAL @days DAY WHERE @days > 0 ORDER BY absent_date DESC;
UPDATE weekly_due_rules SET starts_on = starts_on + INTERVAL @days DAY WHERE @days > 0;
UPDATE journals SET datesubmitted = LEAST(datesubmitted + INTERVAL @days DAY, CURDATE()) WHERE @days > 0;
UPDATE announcements SET created_at = LEAST(created_at + INTERVAL @days DAY, NOW()), updated_at = LEAST(updated_at + INTERVAL @days DAY, NOW()) WHERE @days > 0;
UPDATE intern_company_choices SET chosen_at = LEAST(chosen_at + INTERVAL @days DAY, NOW()) WHERE @days > 0;
UPDATE endorsements SET start_date = start_date + INTERVAL @days DAY, requested_at = LEAST(requested_at + INTERVAL @days DAY, NOW()),
  sent_at = LEAST(sent_at + INTERVAL @days DAY, NOW()), accepted_at = LEAST(accepted_at + INTERVAL @days DAY, NOW())
WHERE @days > 0;

UPDATE demo_clock SET shifted_on = shifted_on + INTERVAL @days DAY WHERE id = 1;
