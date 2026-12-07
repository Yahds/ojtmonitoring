const app = require('../app');
const { closeDatabase } = require('../db');
const { pool } = require('../db/pool');
const { createTestAdviser, deleteTestAdviser, loginAs } = require('./helpers/auth');

// [student id, status, a weekly report waiting for review]
const STUDENTS = [[9900101, 'ACTIVE', true], [9900102, 'ACTIVE', false], [9900103, 'PENDING', false], [9900104, 'WITHDRAWN', true]];

let head;
let adviser;
let headAgent;
const interns = [];

beforeAll(async () => {
    head = await createTestAdviser('ovhead');
    await pool.query("UPDATE advisers SET role = 'dept_head' WHERE adviserID = ?", [head.adviserID]);
    adviser = await createTestAdviser('ovadv');
    await pool.query("UPDATE advisers SET adviserName = 'Test, Overview Adviser' WHERE adviserID = ?", [adviser.adviserID]);
    for (const [studentID, status, waitingReport] of STUDENTS) {
        await pool.query("INSERT INTO students (studentID, studentName, course, year, classcode) VALUES (?, 'Test Overview', 'BSCS', '4', 'T1')", [studentID]);
        const [{ insertId }] = await pool.query('INSERT INTO interns (adviserid, studentid, status) VALUES (?, ?, ?)', [adviser.adviserID, studentID, status]);
        if (waitingReport) {
            await pool.query("INSERT INTO weeklyreports (internid, weeknumber, hours, status) VALUES (?, 1, 8, 'PENDING')", [insertId]);
        }
        interns.push(insertId);
    }
    headAgent = await loginAs(app, head.email);
});

afterAll(async () => {
    await pool.query('DELETE FROM weeklyreports WHERE internid IN (?)', [interns]);
    await pool.query('DELETE FROM interns WHERE internid IN (?)', [interns]);
    await pool.query('DELETE FROM students WHERE studentID IN (?)', [STUDENTS.map(([id]) => id)]);
    await deleteTestAdviser(adviser.adviserID);
    await deleteTestAdviser(head.adviserID);
    await closeDatabase();
});

// the cells of the row that starts with the adviser's name
function rowOf(html, name) {
    const row = html.split('<tr>').find(part => part.includes(`<b>${name}</b>`));
    return [...row.matchAll(/<td>(?:<span class="tag tag-warn">)?(\d+)/g)].map(match => Number(match[1]));
}

test('the overview counts each adviser\'s interns by status and what waits for review', async () => {
    const res = await headAgent.get('/adviser/admin');

    expect(res.status).toBe(200);
    expect(res.text).toContain('Computer Science');
    // choosing, waiting, deployed, finished, to review; the withdrawn intern and their report are left out
    expect(rowOf(res.text, 'Test, Overview Adviser')).toEqual([0, 1, 2, 0, 1]);
});

test('an adviser cannot open the overview', async () => {
    const adviserAgent = await loginAs(app, adviser.email);

    expect((await adviserAgent.get('/adviser/admin')).status).toBe(403);
});
