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
    return [`SELECT MAX(v.version_no) FROM journal_versions v JOIN journals j ON j.journalid = v.journalid
             WHERE j.internid = ? AND v.journalid = ?`, [internID, itemID]];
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

// a message without a decision; false when the intern isn't this adviser's or the item was never sent
async function addAdviserMessage(kind, internID, itemID, adviserID, body) {
    if (!ITEM_COLUMNS[kind]) return false;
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

module.exports = { MESSAGE_MAX, addRemark, addAdviserMessage, fetchRemarks };
