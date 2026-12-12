const { pool } = require('./pool');
const { addRemark, changedSince, nothingNew } = require('./remarks');

async function fetchJournalsForReview(internID, adviserID) {
    const [rows] = await pool.query(`
        SELECT 
            j.journalid,
            j.monthnumber,
            j.notes,
            j.file_path,
            j.status,
            j.remark,
            j.datesubmitted,
            (SELECT MAX(v.version_no) FROM journal_versions v WHERE v.journalid = j.journalid) AS version,
            students.studentName
        FROM journals j
        JOIN interns ON j.internid = interns.internid
        JOIN students ON interns.studentid = students.studentID
        WHERE j.internid = ? AND interns.adviserid = ?
        ORDER BY j.monthnumber
    `, [internID, adviserID]);
    return rows;
}

async function fetchJournalFileForAdviser(journalID, adviserID) {
    const [rows] = await pool.query(
        `SELECT j.file_path
            FROM journals j
            JOIN interns i ON j.internid = i.internid
            WHERE j.journalid = ? AND i.adviserid = ?`,
            [journalID, adviserID]);
    return rows[0] ? rows[0].file_path : null;
}

// the decision is also saved on the newest version and added to the remark thread.
// 'changed' when the version the adviser had open is no longer the newest,
// 'same' when the decision stays and there is no new remark
async function updateJournalReview(journalID, internID, adviserID, decision, remark, fromStatuses, version = null) {
    const connection = await pool.getConnection();
    try {
        await connection.beginTransaction();
        if (await changedSince(connection, 'journal', internID, journalID, adviserID, version)) {
            await connection.rollback();
            return 'changed';
        }
        if (await nothingNew(connection, 'journal', internID, journalID, adviserID, decision, remark)) {
            await connection.rollback();
            return 'same';
        }
        const [result] = await connection.query(
            `UPDATE journals j
             JOIN interns i ON j.internid = i.internid
             SET j.status = ?, j.remark = ?
             WHERE j.journalid = ? AND j.internid = ? AND i.adviserid = ? AND j.status IN (?)`,
            [decision, remark, journalID, internID, adviserID, fromStatuses]
        );
        if (result.affectedRows === 1) {
            await connection.query(
                `UPDATE journal_versions SET decision = ?, remark = ?, reviewed_at = NOW(), reviewed_by = ?
                 WHERE journalid = ? ORDER BY version_no DESC LIMIT 1`,
                [decision, remark, adviserID, journalID]
            );
            await addRemark(connection, { kind: 'journal', internID, itemID: journalID, adviserID, decision, body: remark });
        }
        await connection.commit();
        return result.affectedRows;
    } catch (error) {
        await connection.rollback();
        throw error;
    } finally {
        connection.release();
    }
}

module.exports = {
    fetchJournalsForReview,
    fetchJournalFileForAdviser,
    updateJournalReview,
};
