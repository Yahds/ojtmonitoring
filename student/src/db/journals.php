<?php
function getMonthlyJournals($internID)
{
    $query = "SELECT * FROM journals WHERE internid = ? ORDER BY monthnumber";
    $statement = db()->prepare($query);
    $statement->bind_param("i", $internID);
    $statement->execute();
    $journals = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
    $statement->close();
    return $journals;
}

function getMonthlyJournalFile($internID, $journalID)
{
    $query = "SELECT file_path FROM journals WHERE internid = ? AND journalid = ?";
    $statement = db()->prepare($query);
    $statement->bind_param("ii", $internID, $journalID);
    $statement->execute();
    $row = $statement->get_result()->fetch_assoc();
    $statement->close();
    return $row ? $row['file_path'] : null;
}

// false when the month was already sent and isn't waiting for changes or unsubmitted.
// a month sent again keeps its row, and the old send stays as a version
function submitJournal($internID, $monthnumber, $notes, $filePath): bool
{
    return saveOnce(function (mysqli $db) use ($internID, $monthnumber, $notes, $filePath) {
        $sent = $db->execute_query(
            "SELECT journalid, status FROM journals WHERE internid = ? AND monthnumber = ? FOR UPDATE",
            [$internID, $monthnumber]
        )->fetch_assoc();
        if ($sent && !in_array($sent['status'], SEND_AGAIN, true)) {
            return false;
        }
        if ($sent) {
            $journalID = (int) $sent['journalid'];
            $db->execute_query(
                "UPDATE journals SET notes = ?, file_path = ?, status = 'PENDING', remark = NULL, datesubmitted = ?, adviser_opened_at = NULL
                 WHERE journalid = ?",
                [$notes, $filePath, date('Y-m-d'), $journalID]
            );
        } else {
            $db->execute_query(
                "INSERT INTO journals (internid, monthnumber, notes, file_path, status, datesubmitted) VALUES (?, ?, ?, ?, 'PENDING', ?)",
                [$internID, $monthnumber, $notes, $filePath, date('Y-m-d')]
            );
            $journalID = $db->insert_id;
        }
        $next = (int) $db->execute_query("SELECT COALESCE(MAX(version_no), 0) + 1 FROM journal_versions WHERE journalid = ?", [$journalID])->fetch_row()[0];
        $db->execute_query(
            "INSERT INTO journal_versions (journalid, version_no, notes, file_path, submitted_at) VALUES (?, ?, ?, ?, ?)",
            [$journalID, $next, $notes, $filePath, date('Y-m-d H:i:s')]
        );
        return true;
    }) ?? false;
}
