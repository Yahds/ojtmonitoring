const { pool } = require('./pool');

// one row per adviser in the department: their interns by status and what waits for their review
async function fetchDepartmentOverview(departmentID) {
    const [rows] = await pool.query(
        `SELECT a.adviserID, a.adviserName, a.role,
                COALESCE(SUM(i.status = 'ENROLLED'), 0) AS choosing,
                COALESCE(SUM(i.status = 'PENDING'), 0) AS waiting,
                COALESCE(SUM(i.status = 'ACTIVE'), 0) AS deployed,
                COALESCE(SUM(i.status = 'FINISHED'), 0) AS finished,
                (SELECT COUNT(*) FROM internrequirements ir JOIN interns x ON x.internid = ir.internid
                 WHERE x.adviserid = a.adviserID AND x.status <> 'WITHDRAWN' AND ir.status = 'SUBMITTED')
              + (SELECT COUNT(*) FROM weeklyreports w JOIN interns x ON x.internid = w.internid
                 WHERE x.adviserid = a.adviserID AND x.status <> 'WITHDRAWN' AND w.status = 'PENDING')
              + (SELECT COUNT(*) FROM journals j JOIN interns x ON x.internid = j.internid
                 WHERE x.adviserid = a.adviserID AND x.status <> 'WITHDRAWN' AND j.status = 'PENDING') AS toReview
         FROM advisers a
         LEFT JOIN interns i ON i.adviserid = a.adviserID
         WHERE a.departmentid = ? AND a.deactivated_on IS NULL
         GROUP BY a.adviserID
         ORDER BY a.adviserName`,
        [departmentID]
    );
    return rows.map(row => ({
        ...row,
        choosing: Number(row.choosing),
        waiting: Number(row.waiting),
        deployed: Number(row.deployed),
        finished: Number(row.finished),
        toReview: Number(row.toReview),
    }));
}

async function fetchDepartmentName(departmentID) {
    const [[row]] = await pool.query('SELECT name FROM departments WHERE departmentid = ?', [departmentID]);
    return row ? row.name : '';
}

// interns still doing their OJT can move; finished and withdrawn ones stay with the adviser who had them
const MOVABLE = ['ENROLLED', 'PENDING', 'ACTIVE'];

// only advisers in the dept head's own department
async function fetchDepartmentAdviser(adviserID, departmentID) {
    const [[row]] = await pool.query(
        'SELECT adviserID, adviserName, role, deactivated_on IS NOT NULL AS isDeactivated FROM advisers WHERE adviserID = ? AND departmentid = ?',
        [adviserID, departmentID]
    );
    return row || null;
}

async function fetchMovableInterns(adviserID) {
    const [rows] = await pool.query(
        `SELECT i.internid, i.status, s.studentID, s.studentName, s.classcode
         FROM interns i JOIN students s ON s.studentID = i.studentid
         WHERE i.adviserid = ? AND i.status IN (?)
         ORDER BY s.classcode, s.studentName`,
        [adviserID, MOVABLE]
    );
    return rows;
}

// one UPDATE is all or none by itself; interns that are no longer movable are skipped
async function moveInterns(internIDs, fromAdviserID, toAdviserID) {
    const [result] = await pool.query(
        'UPDATE interns SET adviserid = ? WHERE internid IN (?) AND adviserid = ? AND status IN (?)',
        [toAdviserID, internIDs, fromAdviserID, MOVABLE]
    );
    return result.affectedRows;
}

// the intern check sits inside the UPDATE, so an intern moved to them a moment ago still blocks it
async function deactivateAdviser(adviserID, departmentID) {
    const [result] = await pool.query(
        `UPDATE advisers SET deactivated_on = NOW()
         WHERE adviserID = ? AND departmentid = ? AND role = 'adviser' AND deactivated_on IS NULL
           AND NOT EXISTS (SELECT 1 FROM interns WHERE adviserid = ? AND status IN (?))`,
        [adviserID, departmentID, adviserID, MOVABLE]
    );
    return result.affectedRows === 1;
}

async function reactivateAdviser(adviserID, departmentID) {
    const [result] = await pool.query(
        'UPDATE advisers SET deactivated_on = NULL WHERE adviserID = ? AND departmentid = ? AND deactivated_on IS NOT NULL',
        [adviserID, departmentID]
    );
    return result.affectedRows === 1;
}

module.exports = {
    fetchDepartmentOverview, fetchDepartmentName, fetchDepartmentAdviser, fetchMovableInterns, moveInterns,
    deactivateAdviser, reactivateAdviser,
};
