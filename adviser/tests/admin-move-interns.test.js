const app = require('../app');
const { closeDatabase } = require('../db');
const { pool } = require('../db/pool');
const { createTestAdviser, deleteTestAdviser, loginAs, csrfTokenFrom } = require('./helpers/auth');

// [student id, status]
const STUDENTS = [[9900111, 'ACTIVE'], [9900112, 'ENROLLED'], [9900113, 'FINISHED']];

let head;
let from;
let to;
let outsider;
let agent;
let csrfToken;
const interns = {};

beforeAll(async () => {
    head = await createTestAdviser('mvhead');
    await pool.query("UPDATE advisers SET role = 'dept_head' WHERE adviserID = ?", [head.adviserID]);
    from = await createTestAdviser('mvfrom');
    to = await createTestAdviser('mvto');
    outsider = await createTestAdviser('mvout');
    await pool.query("INSERT INTO departments (departmentid, name) VALUES (9901, 'Test Other Department')");
    await pool.query('UPDATE advisers SET departmentid = 9901 WHERE adviserID = ?', [outsider.adviserID]);
    for (const [studentID, status] of STUDENTS) {
        await pool.query("INSERT INTO students (studentID, studentName, course, year, classcode) VALUES (?, ?, 'BSCS', '4', 'T1')", [studentID, `Test Move ${studentID}`]);
        const [{ insertId }] = await pool.query('INSERT INTO interns (adviserid, studentid, status) VALUES (?, ?, ?)', [from.adviserID, studentID, status]);
        interns[studentID] = insertId;
    }
    agent = await loginAs(app, head.email);
    csrfToken = await csrfTokenFrom(agent, `/adviser/admin/advisers/${from.adviserID}/move`);
});

afterEach(async () => {
    await pool.query('UPDATE interns SET adviserid = ? WHERE internid IN (?)', [from.adviserID, Object.values(interns)]);
});

afterAll(async () => {
    await pool.query('DELETE FROM audit_log WHERE actor_adviser_id IN (?)', [[head, from, to, outsider].map(adviser => adviser.adviserID)]);
    await pool.query('DELETE FROM interns WHERE internid IN (?)', [Object.values(interns)]);
    await pool.query('DELETE FROM students WHERE studentID IN (?)', [STUDENTS.map(([id]) => id)]);
    for (const adviser of [head, from, to, outsider]) {
        await deleteTestAdviser(adviser.adviserID);
    }
    await pool.query('DELETE FROM departments WHERE departmentid = 9901');
    await closeDatabase();
});

function move(fields, fromID = from.adviserID) {
    return agent.post(`/adviser/admin/advisers/${fromID}/move`).type('form').send({ csrf_token: csrfToken, ...fields });
}

async function adviserOf(studentID) {
    const [[row]] = await pool.query('SELECT adviserid FROM interns WHERE internid = ?', [interns[studentID]]);
    return row.adviserid;
}

test('the page lists only interns still doing their OJT', async () => {
    const res = await agent.get(`/adviser/admin/advisers/${from.adviserID}/move`);

    expect(res.status).toBe(200);
    expect(res.text).toContain('Test Move 9900111');
    expect(res.text).toContain('Test Move 9900112');
    expect(res.text).not.toContain('Test Move 9900113');
    expect(res.text).not.toContain(`value="${outsider.adviserID}"`);
});

test('moving interns gives them to the other adviser and logs it', async () => {
    const res = await move({ internIds: [String(interns[9900111]), String(interns[9900112])], toAdviser: String(to.adviserID) });

    expect(res.headers.location).toBe('/adviser/admin');
    expect(await adviserOf(9900111)).toBe(to.adviserID);
    expect(await adviserOf(9900112)).toBe(to.adviserID);
    const [[logged]] = await pool.query("SELECT target FROM audit_log WHERE actor_adviser_id = ? AND action = 'interns_moved'", [head.adviserID]);
    expect(logged.target).toBe(`2 from adviser ${from.adviserID} to ${to.adviserID}`);
});

test('a finished intern is not moved even if the form sends them', async () => {
    await move({ internIds: [String(interns[9900113])], toAdviser: String(to.adviserID) });

    expect(await adviserOf(9900113)).toBe(from.adviserID);
});

test.each([
    [() => ({ internIds: [], toAdviser: String(to.adviserID) }), 'Select at least one intern.'],
    [() => ({ internIds: [String(interns[9900111])], toAdviser: '' }), 'Choose the adviser who takes over'],
    [() => ({ internIds: [String(interns[9900111])], toAdviser: String(from.adviserID) }), 'Choose the adviser who takes over'],
    [() => ({ internIds: [String(interns[9900111])], toAdviser: String(outsider.adviserID) }), 'Choose the adviser who takes over'],
])('a bad move form is shown again with an error (%#)', async (fields, message) => {
    const res = await move(fields());

    expect(res.status).toBe(400);
    expect(res.text).toContain(message);
    expect(await adviserOf(9900111)).toBe(from.adviserID);
});

test('an adviser from another department gives 404', async () => {
    expect((await agent.get(`/adviser/admin/advisers/${outsider.adviserID}/move`)).status).toBe(404);
});

test('an adviser cannot move interns', async () => {
    const adviserAgent = await loginAs(app, from.email);

    expect((await adviserAgent.get(`/adviser/admin/advisers/${from.adviserID}/move`)).status).toBe(403);
});
