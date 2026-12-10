-- keeps the demo dates near today: moves every date forward by whole weeks since the last run,
-- so week numbers and weekdays stay the same. demo data only; the real schema never runs this file.
-- flyway runs a repeatable file again when it changes, and the timestamp below changes on every migrate
SET @run_at = '${flyway:timestamp}';

CREATE TABLE IF NOT EXISTS demo_clock (
  id TINYINT PRIMARY KEY,
  shifted_on DATE NOT NULL
);

-- the first time: the dates were made relative to the day the demo files ran
INSERT IGNORE INTO demo_clock (id, shifted_on)
SELECT 1, COALESCE(DATE(MAX(installed_on)), CURDATE()) FROM flyway_schema_history WHERE version IN ('29.1', '33.1');

SET @days = (SELECT FLOOR(DATEDIFF(CURDATE(), shifted_on) / 7) * 7 FROM demo_clock WHERE id = 1);

UPDATE interns SET deployed_on = deployed_on + INTERVAL @days DAY, evaluation_received_on = evaluation_received_on + INTERVAL @days DAY,
  finished_on = finished_on + INTERVAL @days DAY, withdrawn_on = withdrawn_on + INTERVAL @days DAY
WHERE @days > 0;
UPDATE advisers SET deactivated_on = deactivated_on + INTERVAL @days DAY WHERE @days > 0;
UPDATE internrequirements SET datesubmitted = datesubmitted + INTERVAL @days DAY, due_date = due_date + INTERVAL @days DAY WHERE @days > 0;
UPDATE requirement_deadlines SET due_date = due_date + INTERVAL @days DAY WHERE @days > 0;
UPDATE requirement_versions SET submitted_at = submitted_at + INTERVAL @days DAY, reviewed_at = reviewed_at + INTERVAL @days DAY WHERE @days > 0;
UPDATE weeklyreports SET datesubmitted = datesubmitted + INTERVAL @days DAY, week_start = week_start + INTERVAL @days DAY,
  submitted_at = submitted_at + INTERVAL @days DAY, due_at = due_at + INTERVAL @days DAY
WHERE @days > 0;
-- newest first, so a moved day never lands on a day of the same report that hasn't moved yet
UPDATE weeklyreport_days SET work_date = work_date + INTERVAL @days DAY WHERE @days > 0 ORDER BY work_date DESC;
UPDATE weeklyreport_absences SET absent_date = absent_date + INTERVAL @days DAY WHERE @days > 0 ORDER BY absent_date DESC;
UPDATE weekly_due_rules SET starts_on = starts_on + INTERVAL @days DAY WHERE @days > 0;
UPDATE journals SET datesubmitted = datesubmitted + INTERVAL @days DAY WHERE @days > 0;
UPDATE announcements SET created_at = created_at + INTERVAL @days DAY, updated_at = updated_at + INTERVAL @days DAY WHERE @days > 0;
UPDATE intern_company_choices SET chosen_at = chosen_at + INTERVAL @days DAY WHERE @days > 0;
UPDATE endorsements SET start_date = start_date + INTERVAL @days DAY, requested_at = requested_at + INTERVAL @days DAY,
  sent_at = sent_at + INTERVAL @days DAY, accepted_at = accepted_at + INTERVAL @days DAY
WHERE @days > 0;

UPDATE demo_clock SET shifted_on = shifted_on + INTERVAL @days DAY WHERE id = 1;
