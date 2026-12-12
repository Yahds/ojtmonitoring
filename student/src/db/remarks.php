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

// which row a kind of item lives in, the status it waits in, the status Unsubmit gives it, and its versions
const UNSUBMIT_ITEMS = [
    'requirement' => ['table' => 'internrequirements', 'waiting' => 'SUBMITTED', 'back' => 'PENDING', 'versions' => 'requirement_versions'],
    'week' => ['table' => 'weeklyreports', 'waiting' => 'PENDING', 'back' => 'UNSUBMITTED', 'versions' => 'weeklyreport_versions'],
    'journal' => ['table' => 'journals', 'waiting' => 'PENDING', 'back' => 'UNSUBMITTED', 'versions' => 'journal_versions'],
];

// takes back an item the adviser hasn't opened yet. null when it worked, else the reason it didn't
function unsubmitItem($internID, string $kind, int $itemID): ?string
{
    if (!isset(UNSUBMIT_ITEMS[$kind])) {
        return 'That item was not found.';
    }
    $item = UNSUBMIT_ITEMS[$kind];
    $column = REMARK_ITEMS[$kind];
    $result = saveOnce(function (mysqli $db) use ($internID, $kind, $itemID, $item, $column) {
        $row = $db->execute_query(
            "SELECT status, adviser_opened_at FROM {$item['table']} WHERE internid = ? AND $column = ? FOR UPDATE",
            [$internID, $itemID]
        )->fetch_assoc();
        if ($row === null || $row['status'] !== $item['waiting']) {
            return 'That item is not waiting for review, so there is nothing to unsubmit.';
        }
        if ($row['adviser_opened_at'] !== null) {
            return 'Your adviser already opened it, so you can no longer unsubmit it.';
        }
        $db->execute_query("UPDATE {$item['table']} SET status = ? WHERE internid = ? AND $column = ?", [$item['back'], $internID, $itemID]);
        // the row above is locked and is the intern's, so its newest version is the one waiting
        $versionOf = $kind === 'requirement' ? 'internid = ? AND reqid = ?' : "$column = ?";
        $db->execute_query(
            "UPDATE {$item['versions']} SET decision = 'UNSUBMITTED' WHERE $versionOf ORDER BY version_no DESC LIMIT 1",
            $kind === 'requirement' ? [$internID, $itemID] : [$itemID]
        );
        $db->execute_query(
            "INSERT INTO item_remarks (internid, $column, version_no, author, decision)
             VALUES (?, ?, (" . newestVersionQuery($kind) . "), 'STUDENT', 'UNSUBMITTED')",
            [$internID, $itemID, $internID, $itemID]
        );
        return true;
    });
    return $result === true ? null : ($result ?? 'That did not go through. Please try again.');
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
