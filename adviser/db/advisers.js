const { pool } = require('./pool');
const bcrypt = require('bcrypt');

const MAX_FAILED_LOGINS = 5;

async function authenticateAdviser(adviserEmail, password) {
    const [rows] = await pool.query(
        "SELECT adviserID, adviserEmail, adviserName, password, role, must_change_password, locked_until > NOW() AS isLocked, deactivated_on IS NOT NULL AS isDeactivated FROM advisers WHERE adviserEmail = ?",
        [adviserEmail]
    );
    const adviser = rows[0];
    if (!adviser || adviser.isLocked || !adviser.password) {
        return null;
    }

    if (await bcrypt.compare(password, adviser.password)) {
        await pool.query("UPDATE advisers SET failed_logins = 0, locked_until = NULL WHERE adviserID = ?", [adviser.adviserID]);
        return adviser;
    }

    // the 5th wrong try locks for 15 minutes and starts the count again
    await pool.query(
        `UPDATE advisers
         SET locked_until = IF(failed_logins + 1 >= ?, NOW() + INTERVAL 15 MINUTE, locked_until),
             failed_logins = IF(failed_logins + 1 >= ?, 0, failed_logins + 1)
         WHERE adviserID = ?`,
        [MAX_FAILED_LOGINS, MAX_FAILED_LOGINS, adviser.adviserID]
    );
    return null;
}

async function changeAdviserPassword(adviserID, currentPassword, newPassword) {
    const [rows] = await pool.query("SELECT password FROM advisers WHERE adviserID = ?", [adviserID]);
    const current = typeof currentPassword === 'string' ? currentPassword : '';
    if (!rows[0] || !rows[0].password || !(await bcrypt.compare(current, rows[0].password))) {
        return false;
    }
    const hashedPassword = await bcrypt.hash(newPassword, 10);
    await pool.query("UPDATE advisers SET password = ?, must_change_password = 0 WHERE adviserID = ?", [hashedPassword, adviserID]);
    return true;
}

async function fetchAdviser(adviserID) {
    const [rows] = await pool.query("SELECT * FROM advisers where adviserID=?", [adviserID]);

    if (rows.length == 1) {
        const adviser = rows[0]
        return adviser
    }
    return null
}

async function fetchAdvisersByDepartment(departmentid) {
    const [rows] = await pool.query(
        `SELECT adviserID, adviserName, adviserEmail, DATE_FORMAT(deactivated_on, '%b %e, %Y') AS deactivatedOn
         FROM advisers WHERE departmentid = ? AND role = 'adviser' ORDER BY adviserName`,
        [departmentid]
    );
    return rows;
}

async function insertAdviser(name, email, password, departmentid){
    const hashedPassword = password ? await bcrypt.hash(password, 10) : null;
    const [result] = await pool.query("INSERT INTO advisers (adviserName, adviserEmail, password, departmentid, role) VALUES (?, ?, ?, ?, 'adviser')", [name, email, hashedPassword, departmentid]);
    return result.insertId;
}

async function findAdviserByEmail(adviserEmail) {
    const [rows] = await pool.query("SELECT adviserID, adviserName, role, deactivated_on IS NOT NULL AS isDeactivated FROM advisers WHERE adviserEmail = ?", [adviserEmail]);
    return rows[0] || null;
}

// signs the adviser out on every other device, after a password change
async function endOtherSessions(adviserID, keepSessionID) {
    await pool.query("DELETE FROM sessions WHERE session_id <> ? AND JSON_EXTRACT(data, '$.adviserID') = ?", [keepSessionID, adviserID]);
}

// signs the adviser out on every device, after they are deactivated
async function endAllSessions(adviserID) {
    await pool.query("DELETE FROM sessions WHERE JSON_EXTRACT(data, '$.adviserID') = ?", [adviserID]);
}

async function fetchWeeklyDueDays(adviserID) {
    const [[rule]] = await pool.query(
        'SELECT due_days FROM weekly_due_rules WHERE adviserid = ? ORDER BY starts_on DESC LIMIT 1',
        [adviserID]
    );
    return rule ? rule.due_days : 3;
}

async function fetchWeeklyDueRules(adviserID) {
    const [rules] = await pool.query(
        "SELECT DATE_FORMAT(starts_on, '%Y-%m-%d') AS starts_on, due_days FROM weekly_due_rules WHERE adviserid = ? ORDER BY starts_on",
        [adviserID]
    );
    return rules;
}

// starts tomorrow so weeks that already ended keep their due date
async function setWeeklyDueDays(adviserID, dueDays) {
    await pool.query(
        `INSERT INTO weekly_due_rules (adviserid, starts_on, due_days) VALUES (?, CURDATE() + INTERVAL 1 DAY, ?) AS new
         ON DUPLICATE KEY UPDATE due_days = new.due_days`,
        [adviserID, dueDays]
    );
}

async function fetchAcceptsParentLetter(adviserID) {
    const [[adviser]] = await pool.query('SELECT accepts_parent_letter FROM advisers WHERE adviserID = ?', [adviserID]);
    return adviser.accepts_parent_letter === 1;
}

async function setAcceptsParentLetter(adviserID, accepts) {
    await pool.query('UPDATE advisers SET accepts_parent_letter = ? WHERE adviserID = ?', [accepts ? 1 : 0, adviserID]);
}

module.exports = {
    fetchWeeklyDueDays,
    fetchWeeklyDueRules,
    setWeeklyDueDays,
    fetchAcceptsParentLetter,
    setAcceptsParentLetter,
    authenticateAdviser,
    fetchAdviser,
    fetchAdvisersByDepartment,
    insertAdviser,
    changeAdviserPassword,
    findAdviserByEmail,
    endOtherSessions,
    endAllSessions,
};
