<?php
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
    // a week that needs changes is open again
    $rows = db()->execute_query("SELECT DISTINCT weeknumber FROM weeklyreports WHERE internid = ? AND status <> 'REJECTED'", [$internID])->fetch_all(MYSQLI_ASSOC);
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

// a report sent again replaces the one that needed changes (no history kept).
// it keeps the first send time, so fixing an on-time report doesn't make it late
function replaceRejectedWeek(mysqli $db, $internID, int $week): string
{
    $rejected = $db->execute_query(
        "SELECT reportid, submitted_at FROM weeklyreports WHERE internid = ? AND weeknumber = ? AND status = 'REJECTED' FOR UPDATE",
        [$internID, $week]
    )->fetch_assoc();
    if ($rejected) {
        $db->execute_query("DELETE FROM weeklyreports WHERE reportid = ?", [$rejected['reportid']]);
    }
    return $rejected['submitted_at'] ?? date('Y-m-d H:i:s');
}

// two sends of the same week or month at once: the second hits the one-per-week/month key (1062),
// or both wait on each other's lock and MySQL cancels one (1213). either way the other one saved it
function isSentTwice(Throwable $error): bool
{
    return $error instanceof mysqli_sql_exception && in_array($error->getCode(), [1062, 1213], true);
}

function submitNoWorkWeek($internID, array $week, string $reason, string $details, ?string $filePath, ?string $lateLetter = null): bool
{
    $db = db();
    $db->begin_transaction();
    try {
        $firstSent = replaceRejectedWeek($db, $internID, $week['number']);
        $db->execute_query(
            "INSERT INTO weeklyreports (internid, weeknumber, week_start, due_at, kind, no_work_reason, hours, workdescription, file_path, late_letter_path, status, datesubmitted, submitted_at)
             VALUES (?, ?, ?, ?, 'NO_WORK', ?, 0, ?, ?, ?, 'PENDING', ?, ?)",
            [$internID, $week['number'], $week['start'], $week['due'], $reason, $details, $filePath, $lateLetter, date('Y-m-d'), $firstSent]
        );
        $db->commit();
        return true;
    } catch (Throwable $error) {
        $db->rollback();
        if (isSentTwice($error)) {
            return false;
        }
        throw $error;
    }
}

function submitWeeklyReport($internID, array $week, array $days, string $accomplishment, string $supervisorName, ?string $filePath, array $absences = [], ?string $lateLetter = null): ?int
{
    $db = db();
    $db->begin_transaction();
    try {
        $firstSent = replaceRejectedWeek($db, $internID, $week['number']);
        $db->execute_query(
            "INSERT INTO weeklyreports (internid, weeknumber, week_start, due_at, hours, workdescription, supervisor_name, file_path, late_letter_path, status, datesubmitted, submitted_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'PENDING', ?, ?)",
            [$internID, $week['number'], $week['start'], $week['due'], array_sum(array_column($days, 'hours')), $accomplishment, $supervisorName, $filePath, $lateLetter, date('Y-m-d'), $firstSent]
        );
        $reportID = $db->insert_id;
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
        $db->commit();
        return $reportID;
    } catch (Throwable $error) {
        $db->rollback();
        if (isSentTwice($error)) {
            return null;
        }
        throw $error;
    }
}

function getApprovedHours($internID): float
{
    return (float) db()->execute_query(
        "SELECT COALESCE(SUM(hours), 0) FROM weeklyreports WHERE internid = ? AND status = 'APPROVED'",
        [$internID]
    )->fetch_row()[0];
}
