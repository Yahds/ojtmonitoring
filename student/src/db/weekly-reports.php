<?php
// a weekly report or journal with one of these can be sent again
const SEND_AGAIN = ['REJECTED', 'UNSUBMITTED'];

function getWeeklyReports($internID)
{
    $query = "SELECT w.*, (SELECT COUNT(*) FROM weeklyreport_absences a WHERE a.reportid = w.reportid) AS absences,
                     w.submitted_at > w.due_at AS late
              FROM weeklyreports w WHERE w.internid = ? ORDER BY w.weeknumber";
    $statement = db()->prepare($query);
    $statement->bind_param("i", $internID);
    $statement->execute();
    $reports = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
    $statement->close();
    return $reports;
}

function getWeeklyReportFile($internID, $reportID)
{
    $query = "SELECT file_path FROM weeklyreports WHERE internid = ? AND reportid = ?";
    $statement = db()->prepare($query);
    $statement->bind_param("ii", $internID, $reportID);
    $statement->execute();
    $row = $statement->get_result()->fetch_assoc();
    $statement->close();
    return $row ? $row['file_path'] : null;
}

function getDueRules($adviserID): array
{
    return db()->execute_query(
        "SELECT DATE_FORMAT(starts_on, '%Y-%m-%d') AS starts_on, due_days FROM weekly_due_rules WHERE adviserid = ? ORDER BY starts_on",
        [$adviserID]
    )->fetch_all(MYSQLI_ASSOC);
}

function getReportedWeeks($internID): array
{
    // a week that needs changes or was unsubmitted is open again
    $rows = db()->execute_query(
        "SELECT DISTINCT weeknumber FROM weeklyreports WHERE internid = ? AND status NOT IN ('REJECTED', 'UNSUBMITTED')",
        [$internID]
    )->fetch_all(MYSQLI_ASSOC);
    return array_map(fn ($row) => (int) $row['weeknumber'], $rows);
}

// null when the start date isn't recorded yet
function currentWeekFor($internID, array $profile): ?array
{
    if (!$profile['deployedOn']) {
        return null;
    }
    return reportingWeek($profile['deployedOn'], getDueRules($profile['adviserid']), getReportedWeeks($internID), date('Y-m-d'));
}

// null when the form is for the open week; a second click finds its week already sent
function staleWeekMessage($internID, ?array $now, int $shownWeek): ?string
{
    if ($shownWeek <= 0 || $shownWeek === ($now['week'] ?? null)) {
        return null;
    }
    return in_array($shownWeek, getReportedWeeks($internID), true)
        ? "You already sent your week $shownWeek report."
        : 'The week to report changed. Check it below and send again.';
}

// a week sent again after "needs changes" or Unsubmit keeps its row, and the old send stays as a version.
// the first send time stays too, so fixing an on-time report doesn't make it late.
// a send the intern unsubmitted doesn't count, so after Unsubmit the earliest send still counting is used, or now
// null when the week was already sent and can't be sent again (sent twice)
function saveWeek(mysqli $db, $internID, array $week, array $report): ?int
{
    $sent = $db->execute_query(
        "SELECT reportid, status FROM weeklyreports WHERE internid = ? AND weeknumber = ? FOR UPDATE",
        [$internID, $week['number']]
    )->fetch_assoc();
    if ($sent && !in_array($sent['status'], SEND_AGAIN, true)) {
        return null;
    }
    $fields = [$week['start'], $week['due'], $report['kind'], $report['no_work_reason'], $report['hours'], $report['workdescription'],
               $report['supervisor_name'], $report['file_path'], $report['late_letter_path'], date('Y-m-d')];
    if (!$sent) {
        $db->execute_query(
            "INSERT INTO weeklyreports (week_start, due_at, kind, no_work_reason, hours, workdescription, supervisor_name, file_path, late_letter_path, datesubmitted,
                                        internid, weeknumber, status, submitted_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'PENDING', ?)",
            [...$fields, $internID, $week['number'], date('Y-m-d H:i:s')]
        );
        return $db->insert_id;
    }
    $db->execute_query(
        "UPDATE weeklyreports SET week_start = ?, due_at = ?, kind = ?, no_work_reason = ?, hours = ?, workdescription = ?, supervisor_name = ?,
                                  file_path = ?, late_letter_path = ?, datesubmitted = ?, status = 'PENDING', remark = NULL, adviser_opened_at = NULL,
                                  submitted_at = COALESCE(?, submitted_at)
         WHERE reportid = ?",
        [...$fields, $sent['status'] === 'UNSUBMITTED' ? firstCountedSend($db, (int) $sent['reportid']) : null, $sent['reportid']]
    );
    $db->execute_query("DELETE FROM weeklyreport_days WHERE reportid = ?", [$sent['reportid']]);
    $db->execute_query("DELETE FROM weeklyreport_absences WHERE reportid = ?", [$sent['reportid']]);
    return (int) $sent['reportid'];
}

// copies what the week holds now, days and absences too, as its next version
function firstCountedSend(mysqli $db, int $reportID): string
{
    $first = $db->execute_query(
        "SELECT MIN(submitted_at) FROM weeklyreport_versions WHERE reportid = ? AND (decision IS NULL OR decision <> 'UNSUBMITTED')",
        [$reportID]
    )->fetch_row()[0];
    return $first ?? date('Y-m-d H:i:s');
}

function addWeekVersion(mysqli $db, int $reportID): void
{
    $next = (int) $db->execute_query("SELECT COALESCE(MAX(version_no), 0) + 1 FROM weeklyreport_versions WHERE reportid = ?", [$reportID])->fetch_row()[0];
    $db->execute_query(
        "INSERT INTO weeklyreport_versions (reportid, version_no, kind, no_work_reason, hours, workdescription, supervisor_name, file_path, late_letter_path, submitted_at)
         SELECT reportid, ?, kind, no_work_reason, hours, workdescription, supervisor_name, file_path, late_letter_path, ? FROM weeklyreports WHERE reportid = ?",
        [$next, date('Y-m-d H:i:s'), $reportID]
    );
    $versionID = $db->insert_id;
    $db->execute_query(
        "INSERT INTO weeklyreport_version_days (versionid, work_date, am_in, am_out, pm_in, pm_out, hours)
         SELECT ?, work_date, am_in, am_out, pm_in, pm_out, hours FROM weeklyreport_days WHERE reportid = ?",
        [$versionID, $reportID]
    );
    $db->execute_query(
        "INSERT INTO weeklyreport_version_absences (versionid, absent_date, part, reason, proof_type, proof_path)
         SELECT ?, absent_date, part, reason, proof_type, proof_path FROM weeklyreport_absences WHERE reportid = ?",
        [$versionID, $reportID]
    );
}

function submitNoWorkWeek($internID, array $week, string $reason, string $details, ?string $filePath, ?string $lateLetter = null): bool
{
    return saveOnce(function (mysqli $db) use ($internID, $week, $reason, $details, $filePath, $lateLetter) {
        $reportID = saveWeek($db, $internID, $week, [
            'kind' => 'NO_WORK', 'no_work_reason' => $reason, 'hours' => 0, 'workdescription' => $details,
            'supervisor_name' => null, 'file_path' => $filePath, 'late_letter_path' => $lateLetter,
        ]);
        if ($reportID === null) {
            return null;
        }
        addWeekVersion($db, $reportID);
        return true;
    }) ?? false;
}

function submitWeeklyReport($internID, array $week, array $days, string $accomplishment, string $supervisorName, ?string $filePath, array $absences = [], ?string $lateLetter = null): ?int
{
    return saveOnce(function (mysqli $db) use ($internID, $week, $days, $accomplishment, $supervisorName, $filePath, $absences, $lateLetter) {
        $reportID = saveWeek($db, $internID, $week, [
            'kind' => 'WORK', 'no_work_reason' => null, 'hours' => array_sum(array_column($days, 'hours')), 'workdescription' => $accomplishment,
            'supervisor_name' => $supervisorName, 'file_path' => $filePath, 'late_letter_path' => $lateLetter,
        ]);
        if ($reportID === null) {
            return null;
        }
        foreach ($days as $date => $day) {
            $db->execute_query(
                "INSERT INTO weeklyreport_days (reportid, work_date, am_in, am_out, pm_in, pm_out, hours) VALUES (?, ?, ?, ?, ?, ?, ?)",
                [$reportID, $date, $day['am_in'], $day['am_out'], $day['pm_in'], $day['pm_out'], $day['hours']]
            );
        }
        foreach ($absences as $date => $absence) {
            $db->execute_query(
                "INSERT INTO weeklyreport_absences (reportid, absent_date, part, reason, proof_type, proof_path) VALUES (?, ?, ?, ?, ?, ?)",
                [$reportID, $date, $absence['part'], $absence['reason'], $absence['proof_type'], $absence['proof_path']]
            );
        }
        addWeekVersion($db, $reportID);
        return $reportID;
    });
}

function getApprovedHours($internID): float
{
    return (float) db()->execute_query(
        "SELECT COALESCE(SUM(hours), 0) FROM weeklyreports WHERE internid = ? AND status = 'APPROVED'",
        [$internID]
    )->fetch_row()[0];
}
