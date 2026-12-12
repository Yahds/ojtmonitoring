-- moves demo dates forward by whole weeks; the timestamp changes on every migrate, so flyway reruns this file
SET @run_at = '${flyway:timestamp}';

CREATE TABLE IF NOT EXISTS demo_clock (
  id TINYINT PRIMARY KEY,
  shifted_on DATE NOT NULL
);

-- the first time: the dates were made relative to the day the demo files ran
INSERT IGNORE INTO demo_clock (id, shifted_on)
SELECT 1, COALESCE(DATE(MAX(installed_on)), CURDATE()) FROM flyway_schema_history WHERE version IN ('29.1', '33.1');

-- the newest thing that already happened, so no row moves past today's date and every row keeps its order
SET @newest = (SELECT MAX(d) FROM (
  SELECT MAX(GREATEST(COALESCE(evaluation_received_on, '1000-01-01'), COALESCE(finished_on, '1000-01-01'), COALESCE(withdrawn_on, '1000-01-01'))) d FROM interns
  UNION ALL SELECT MAX(deactivated_on) FROM advisers
  UNION ALL SELECT MAX(datesubmitted) FROM internrequirements
  UNION ALL SELECT MAX(GREATEST(COALESCE(submitted_at, '1000-01-01'), COALESCE(reviewed_at, '1000-01-01'))) FROM requirement_versions
  UNION ALL SELECT MAX(GREATEST(COALESCE(datesubmitted, '1000-01-01'), COALESCE(submitted_at, '1000-01-01'))) FROM weeklyreports
  UNION ALL SELECT MAX(work_date) FROM weeklyreport_days
  UNION ALL SELECT MAX(absent_date) FROM weeklyreport_absences
  UNION ALL SELECT MAX(GREATEST(submitted_at, COALESCE(reviewed_at, submitted_at))) FROM weeklyreport_versions
  UNION ALL SELECT MAX(work_date) FROM weeklyreport_version_days
  UNION ALL SELECT MAX(absent_date) FROM weeklyreport_version_absences
  UNION ALL SELECT MAX(datesubmitted) FROM journals
  UNION ALL SELECT MAX(GREATEST(submitted_at, COALESCE(reviewed_at, submitted_at))) FROM journal_versions
  UNION ALL SELECT MAX(created_at) FROM item_remarks
  UNION ALL SELECT MAX(GREATEST(created_at, COALESCE(updated_at, created_at))) FROM announcements
  UNION ALL SELECT MAX(chosen_at) FROM intern_company_choices
  UNION ALL SELECT MAX(GREATEST(COALESCE(requested_at, '1000-01-01'), COALESCE(sent_at, '1000-01-01'), COALESCE(accepted_at, '1000-01-01'))) FROM endorsements
) happened);

SET @days = (SELECT FLOOR(DATEDIFF(CURDATE(), shifted_on) / 7) * 7 FROM demo_clock WHERE id = 1);
SET @days = LEAST(@days, GREATEST(0, FLOOR(DATEDIFF(CURDATE(), COALESCE(@newest, CURDATE())) / 7) * 7));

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
UPDATE weeklyreport_versions SET submitted_at = submitted_at + INTERVAL @days DAY, reviewed_at = reviewed_at + INTERVAL @days DAY WHERE @days > 0;
UPDATE weeklyreport_version_days SET work_date = work_date + INTERVAL @days DAY WHERE @days > 0 ORDER BY work_date DESC;
UPDATE weeklyreport_version_absences SET absent_date = absent_date + INTERVAL @days DAY WHERE @days > 0 ORDER BY absent_date DESC;
UPDATE weekly_due_rules SET starts_on = starts_on + INTERVAL @days DAY WHERE @days > 0;
UPDATE journals SET datesubmitted = datesubmitted + INTERVAL @days DAY WHERE @days > 0;
UPDATE journal_versions SET submitted_at = submitted_at + INTERVAL @days DAY, reviewed_at = reviewed_at + INTERVAL @days DAY WHERE @days > 0;
UPDATE item_remarks SET created_at = created_at + INTERVAL @days DAY WHERE @days > 0;
UPDATE announcements SET created_at = created_at + INTERVAL @days DAY, updated_at = updated_at + INTERVAL @days DAY WHERE @days > 0;
UPDATE intern_company_choices SET chosen_at = chosen_at + INTERVAL @days DAY WHERE @days > 0;
UPDATE endorsements SET start_date = start_date + INTERVAL @days DAY, requested_at = requested_at + INTERVAL @days DAY,
  sent_at = sent_at + INTERVAL @days DAY, accepted_at = accepted_at + INTERVAL @days DAY
WHERE @days > 0;

UPDATE demo_clock SET shifted_on = shifted_on + INTERVAL @days DAY WHERE id = 1;
