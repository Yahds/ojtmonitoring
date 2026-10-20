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
         WHERE a.departmentid = ?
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

module.exports = { fetchDepartmentOverview, fetchDepartmentName };
