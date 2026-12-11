<?php
require_once __DIR__ . '/../helpers.php';

const MESSAGE_MAX = 1000;
const REMARK_ITEMS = ['requirement' => 'reqid', 'week' => 'reportid', 'journal' => 'journalid'];

// the newest version of one of the intern's items; NULL when it was never sent
function newestVersionQuery(string $kind): string
{
    return match ($kind) {
        'requirement' => "SELECT MAX(version_no) FROM requirement_versions WHERE internid = ? AND reqid = ?",
        'week' => "SELECT MAX(v.version_no) FROM weeklyreport_versions v JOIN weeklyreports w ON w.reportid = v.reportid
                   WHERE w.internid = ? AND v.reportid = ?",
        'journal' => "SELECT MAX(v.version_no) FROM journal_versions v JOIN journals j ON j.journalid = v.journalid
                      WHERE j.internid = ? AND v.journalid = ?",
    };
}

// false when the item isn't this intern's or was never sent
function addStudentMessage($internID, string $kind, int $itemID, string $body): bool
{
    if (!isset(REMARK_ITEMS[$kind])) {
        return false;
    }
    $db = db();
    $version = $db->execute_query(newestVersionQuery($kind), [$internID, $itemID])->fetch_row()[0];
    if ($version === null) {
        return false;
    }
    $db->execute_query(
        "INSERT INTO item_remarks (internid, " . REMARK_ITEMS[$kind] . ", version_no, author, body) VALUES (?, ?, ?, 'STUDENT', ?)",
        [$internID, $itemID, $version, $body]
    );
    return true;
}

// every message on the intern's items, oldest first, keyed "week-12", "journal-3", "requirement-5"
function getRemarks($internID): array
{
    $rows = db()->execute_query(
        "SELECT r.reqid, r.reportid, r.journalid, r.author, r.decision, r.body,
                DATE_FORMAT(r.created_at, '%b %e, %l:%i %p') AS created, a.adviserName
         FROM item_remarks r
         LEFT JOIN advisers a ON a.adviserID = r.adviserid
         WHERE r.internid = ?
         ORDER BY r.created_at, r.remarkid",
        [$internID]
    )->fetch_all(MYSQLI_ASSOC);

    $threads = [];
    foreach ($rows as $row) {
        $key = match (true) {
            $row['reqid'] !== null => 'requirement-' . $row['reqid'],
            $row['reportid'] !== null => 'week-' . $row['reportid'],
            default => 'journal-' . $row['journalid'],
        };
        $mine = $row['author'] === 'STUDENT';
        $threads[$key][] = [
            'who' => $mine ? 'You' : ($row['adviserName'] ? displayName($row['adviserName']) : 'Your adviser'),
            'mine' => $mine,
            'decision' => $row['decision'],
            'body' => $row['body'],
            'created' => $row['created'],
        ];
    }
    return $threads;
}
