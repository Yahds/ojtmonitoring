const { pool } = require('./pool');

const MESSAGE_MAX = 1000;
const ITEM_COLUMNS = { requirement: 'reqid', week: 'reportid', journal: 'journalid' };

// the newest version of one of the intern's items; NULL when it was never sent
function newestVersion(kind, internID, itemID) {
    if (kind === 'requirement') {
        return ['SELECT MAX(version_no) FROM requirement_versions WHERE internid = ? AND reqid = ?', [internID, itemID]];
    }
    if (kind === 'week') {
        return [`SELECT MAX(v.version_no) FROM weeklyreport_versions v JOIN weeklyreports w ON w.reportid = v.reportid
                 WHERE w.internid = ? AND v.reportid = ?`, [internID, itemID]];
    }
    if (kind === 'journal') {
        return [`SELECT MAX(v.version_no) FROM journal_versions v JOIN journals j ON j.journalid = v.journalid
                 WHERE j.internid = ? AND v.journalid = ?`, [internID, itemID]];
    }
    throw new Error(`Unknown item kind: ${kind}`);
}

// db is the pool or a connection inside a transaction. Ownership is checked by the caller.
async function addRemark(db, { kind, internID, itemID, adviserID, decision = null, body = null }) {
    const [versionSql, versionParams] = newestVersion(kind, internID, itemID);
    await db.query(
        `INSERT INTO item_remarks (internid, ${ITEM_COLUMNS[kind]}, version_no, author, adviserid, decision, body)
         SELECT ?, ?, (${versionSql}), 'ADVISER', ?, ?, ?`,
        [internID, itemID, ...versionParams, adviserID, decision, body]
    );
}

// the newest version of an item this adviser reviews, with its decision; versionOf takes [internID, itemID, adviserID]
const NEWEST_VERSION = {
    requirement: `SELECT v.version_no, v.decision FROM requirement_versions v JOIN interns i ON i.internid = v.internid
                  WHERE v.internid = ? AND v.reqid = ? AND i.adviserid = ?`,
    week: `SELECT v.version_no, v.decision FROM weeklyreport_versions v JOIN weeklyreports w ON w.reportid = v.reportid
           JOIN interns i ON i.internid = w.internid WHERE w.internid = ? AND v.reportid = ? AND i.adviserid = ?`,
    journal: `SELECT v.version_no, v.decision FROM journal_versions v JOIN journals j ON j.journalid = v.journalid
              JOIN interns i ON i.internid = j.internid WHERE j.internid = ? AND v.journalid = ? AND i.adviserid = ?`,
};

// true when the version the adviser had open is no longer the one to decide on:
// the intern sent a newer one or unsubmitted it. No version (an old form) skips the check.
// the item row stays locked until the decision is saved, so a resend waits instead of slipping in between
async function changedSince(db, kind, internID, itemID, adviserID, version) {
    if (version === null) return false;
    const { table, id } = OPENABLE[kind];
    await db.query(`SELECT 1 FROM ${table} WHERE internid = ? AND ${id} = ? FOR UPDATE`, [internID, itemID]);
    const [[newest]] = await db.query(`${NEWEST_VERSION[kind]} ORDER BY v.version_no DESC LIMIT 1`, [internID, itemID, adviserID]);
    return Boolean(newest) && (newest.version_no !== version || newest.decision === 'UNSUBMITTED');
}

const OPENABLE = {
    requirement: { table: 'internrequirements', waiting: 'SUBMITTED', id: 'reqid' },
    week: { table: 'weeklyreports', waiting: 'PENDING', id: 'reportid' },
    journal: { table: 'journals', waiting: 'PENDING', id: 'journalid' },
};

// a change with the same decision and no new remark would only repeat the old one, so it isn't saved.
// call it inside the transaction, after changedSince
async function nothingNew(db, kind, internID, itemID, adviserID, decision, remark) {
    if (remark !== null) return false;
    const { table, id } = OPENABLE[kind];
    const [[item]] = await db.query(
        `SELECT t.status FROM ${table} t JOIN interns i ON i.internid = t.internid
         WHERE t.internid = ? AND t.${id} = ? AND i.adviserid = ? FOR UPDATE`,
        [internID, itemID, adviserID]
    );
    return Boolean(item) && item.status === decision;
}

// the adviser saw the waiting items on the intern's page, or opened one item's file.
// after this the intern can't unsubmit them. Give internID, itemID or both
async function markOpened(kind, adviserID, { internID = null, itemID = null }) {
    if (internID === null && itemID === null) return;
    const { table, waiting, id } = OPENABLE[kind];
    await pool.query(
        `UPDATE ${table} t JOIN interns i ON i.internid = t.internid
         SET t.adviser_opened_at = NOW()
         WHERE i.adviserid = ? AND t.status = ? AND t.adviser_opened_at IS NULL
           AND (? IS NULL OR t.internid = ?) AND (? IS NULL OR t.${id} = ?)`,
        [adviserID, waiting, internID, internID, itemID, itemID]
    );
}

// a message without a decision; false when the intern isn't this adviser's or the item was never sent
async function addAdviserMessage(kind, internID, itemID, adviserID, body) {
    if (typeof kind !== 'string' || !Object.hasOwn(ITEM_COLUMNS, kind)) return false;
    const [versionSql, versionParams] = newestVersion(kind, internID, itemID);
    const [[row]] = await pool.query(
        `SELECT (${versionSql}) AS version FROM interns WHERE internid = ? AND adviserid = ?`,
        [...versionParams, internID, adviserID]
    );
    if (!row || row.version === null) return false;
    await addRemark(pool, { kind, internID, itemID, adviserID, body });
    return true;
}

// every message on the intern's items, oldest first, keyed "week-12", "journal-3", "requirement-5"
async function fetchRemarks(internID, adviserID) {
    const [rows] = await pool.query(
        `SELECT r.reqid, r.reportid, r.journalid, r.author, r.adviserid, r.decision, r.body,
                DATE_FORMAT(r.created_at, '%b %e, %l:%i %p') AS created, a.adviserName, s.studentName
         FROM item_remarks r
         JOIN interns i ON i.internid = r.internid
         JOIN students s ON s.studentID = i.studentid
         LEFT JOIN advisers a ON a.adviserID = r.adviserid
         WHERE r.internid = ? AND i.adviserid = ?
         ORDER BY r.created_at, r.remarkid`,
        [internID, adviserID]
    );
    const threads = {};
    rows.forEach(row => {
        const key = row.reqid !== null ? `requirement-${row.reqid}` : row.reportid !== null ? `week-${row.reportid}` : `journal-${row.journalid}`;
        let who = row.studentName;
        if (row.author === 'ADVISER') who = Number(row.adviserid) === Number(adviserID) ? 'You' : row.adviserName || 'Former adviser';
        (threads[key] = threads[key] || []).push({ who, mine: row.author === 'ADVISER', decision: row.decision, body: row.body, created: row.created });
    });
    return threads;
}

module.exports = { MESSAGE_MAX, addRemark, addAdviserMessage, fetchRemarks, changedSince, nothingNew, markOpened };
