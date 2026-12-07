jest.mock('../lib/sso', () => ({
    ssoEnabled: () => true,
    startLogin: jest.fn(),
    finishLogin: jest.fn(),
    logoutUrl: jest.fn(),
}));

const request = require('supertest');
const sso = require('../lib/sso');
const app = require('../app');
const { closeDatabase } = require('../db');
const { pool } = require('../db/pool');
const { createTestAdviser, deleteTestAdviser, loginAs, csrfTokenFrom } = require('./helpers/auth');

// [student id, status, which adviser]
const STUDENTS = [[9900221, 'ACTIVE', 'busy'], [9900222, 'FINISHED', 'free']];

let head;
let busy;
let free;
let outsider;
let agent;
let csrfToken;

beforeAll(async () => {
    head = await createTestAdviser('dahead');
    await pool.query("UPDATE advisers SET role = 'dept_head' WHERE adviserID = ?", [head.adviserID]);
    busy = await createTestAdviser('dabusy');
    free = await createTestAdviser('dafree');
    outsider = await createTestAdviser('daout');
    await pool.query("INSERT INTO departments (departmentid, name) VALUES (9902, 'Test Other Department')");
    await pool.query('UPDATE advisers SET departmentid = 9902 WHERE adviserID = ?', [outsider.adviserID]);
    const owners = { busy, free };
    for (const [studentID, status, owner] of STUDENTS) {
        await pool.query("INSERT INTO students (studentID, studentName, course, year, classcode) VALUES (?, ?, 'BSCS', '4', 'T1')", [studentID, `Test Deactivate ${studentID}`]);
        await pool.query('INSERT INTO interns (adviserid, studentid, status) VALUES (?, ?, ?)', [owners[owner].adviserID, studentID, status]);
    }
    agent = await loginAs(app, head.email);
    csrfToken = await csrfTokenFrom(agent, '/adviser/admin/advisers');
});

afterEach(async () => {
    await pool.query('UPDATE advisers SET deactivated_on = NULL WHERE adviserID IN (?)', [[busy.adviserID, free.adviserID]]);
});

afterAll(async () => {
    const ids = [head, busy, free, outsider].map(adviser => adviser.adviserID);
    await pool.query('DELETE FROM audit_log WHERE actor_adviser_id IN (?)', [ids]);
    await pool.query('DELETE FROM interns WHERE studentid IN (?)', [STUDENTS.map(([id]) => id)]);
    await pool.query('DELETE FROM students WHERE studentID IN (?)', [STUDENTS.map(([id]) => id)]);
    for (const id of ids) {
        await deleteTestAdviser(id);
    }
    await pool.query('DELETE FROM departments WHERE departmentid = 9902');
    await closeDatabase();
});

function deactivate(adviser) {
    return agent.post(`/adviser/admin/advisers/${adviser.adviserID}/deactivate`).type('form').send({ csrf_token: csrfToken });
}

async function isDeactivated(adviser) {
    const [[row]] = await pool.query('SELECT deactivated_on FROM advisers WHERE adviserID = ?', [adviser.adviserID]);
    return row.deactivated_on !== null;
}

test('an adviser with interns still in OJT is not deactivated', async () => {
    const page = await agent.get(`/adviser/admin/advisers/${busy.adviserID}/deactivate`);
    expect(page.text).toContain('Move them to another adviser first');

    const res = await deactivate(busy);

    expect(res.status).toBe(409);
    expect(await isDeactivated(busy)).toBe(false);
});

test('deactivating signs the adviser out and keeps them from logging in', async () => {
    const theirAgent = await loginAs(app, free.email);
    expect((await theirAgent.get('/adviser/dashboard')).status).toBe(200);

    const res = await deactivate(free);

    expect(res.headers.location).toBe('/adviser/admin/advisers');
    expect(await isDeactivated(free)).toBe(true);
    expect((await theirAgent.get('/adviser/dashboard')).headers.location).toBe('/adviser/login');

    const again = request.agent(app);
    const token = await csrfTokenFrom(again, '/adviser/login');
    const login = await again.post('/adviser/login').type('form')
        .send({ adviserEmail: free.email, password: 'test-password-123', csrf_token: token });
    expect(login.status).toBe(403);
    expect(login.text).toContain('Your account is deactivated');
});

test('a wrong password still gets the usual message, so it does not tell who is deactivated', async () => {
    await deactivate(free);
    const again = request.agent(app);
    const token = await csrfTokenFrom(again, '/adviser/login');

    const login = await again.post('/adviser/login').type('form')
        .send({ adviserEmail: free.email, password: 'wrong-password', csrf_token: token });

    expect(login.status).toBe(401);
    expect(login.text).not.toContain('deactivated');
});

test('a deactivated adviser who signs in with SLU is refused', async () => {
    await deactivate(free);
    sso.startLogin.mockResolvedValue({ url: 'http://sso.test/login', pending: { state: 'test-state' } });
    sso.finishLogin.mockResolvedValue({ email: free.email, idToken: 'test-id-token' });
    const theirAgent = request.agent(app);
    await theirAgent.get('/adviser/sso/start');

    const res = await theirAgent.get('/adviser/sso/callback?code=abc&state=test-state');

    expect(res.status).toBe(403);
    expect(res.text).toContain('Your account is deactivated');
});

test('a deactivated adviser cannot get moved interns', async () => {
    await deactivate(free);
    const page = await agent.get(`/adviser/admin/advisers/${busy.adviserID}/move`);
    expect(page.text).not.toContain(`value="${free.adviserID}"`);

    const [[intern]] = await pool.query('SELECT internid FROM interns WHERE studentid = 9900221');
    const res = await agent.post(`/adviser/admin/advisers/${busy.adviserID}/move`).type('form')
        .send({ csrf_token: csrfToken, internIds: String(intern.internid), toAdviser: String(free.adviserID) });

    expect(res.status).toBe(400);
});

test('the dept head cannot deactivate themselves or an adviser from another department', async () => {
    expect((await deactivate(head)).status).toBe(404);
    expect((await deactivate(outsider)).status).toBe(404);
    expect(await isDeactivated(outsider)).toBe(false);
});

test('let them sign in turns the account back on', async () => {
    await deactivate(free);
    const list = await agent.get('/adviser/admin/advisers');
    expect(list.text).toContain('Let them sign in');

    const res = await agent.post(`/adviser/admin/advisers/${free.adviserID}/reactivate`).type('form').send({ csrf_token: csrfToken });

    expect(res.headers.location).toBe('/adviser/admin/advisers');
    expect(await isDeactivated(free)).toBe(false);
    expect((await (await loginAs(app, free.email)).get('/adviser/dashboard')).status).toBe(200);
});

test('a plain adviser cannot use the deactivate page', async () => {
    const adviserAgent = await loginAs(app, busy.email);
    const res = await adviserAgent.get(`/adviser/admin/advisers/${free.adviserID}/deactivate`);
    expect(res.status).toBe(403);
});
