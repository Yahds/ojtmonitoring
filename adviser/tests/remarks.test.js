const app = require('../app');
const { closeDatabase } = require('../db');
const { pool } = require('../db/pool');
const { createTestAdviser, deleteTestAdviser, loginAs, csrfTokenFrom } = require('./helpers/auth');

const STUDENT_ID = 9900097;
const OTHER_STUDENT_ID = 9900098;

let adviser;
let otherAdviser;
let agent;
let csrfToken;
let internId;
let otherInternId;

beforeAll(async () => {
    adviser = await createTestAdviser('remarks');
    otherAdviser = await createTestAdviser('remarks-other');
    await pool.query(
        "INSERT INTO students (studentID, studentName, course, year, classcode) VALUES (?, 'Test Remarks', 'BSCS', '4', 'R1'), (?, 'Test Other', 'BSCS', '4', 'R1')",
        [STUDENT_ID, OTHER_STUDENT_ID]
    );
    const [intern] = await pool.query("INSERT INTO interns (adviserid, studentid, status, deployed_on) VALUES (?, ?, 'ACTIVE', '2026-09-01')", [adviser.adviserID, STUDENT_ID]);
    internId = intern.insertId;
    const [other] = await pool.query("INSERT INTO interns (adviserid, studentid, status, deployed_on) VALUES (?, ?, 'ACTIVE', '2026-09-01')", [otherAdviser.adviserID, OTHER_STUDENT_ID]);
    otherInternId = other.insertId;
    agent = await loginAs(app, adviser.email);
    csrfToken = await csrfTokenFrom(agent, `/adviser/interns/${internId}/weekly-reports`);
});

afterEach(async () => {
    await pool.query('DELETE FROM weeklyreports WHERE internid IN (?, ?)', [internId, otherInternId]);
});

afterAll(async () => {
    await pool.query('DELETE FROM audit_log WHERE actor_adviser_id = ?', [adviser.adviserID]);
    await pool.query('DELETE FROM interns WHERE internid IN (?, ?)', [internId, otherInternId]);
    await pool.query('DELETE FROM students WHERE studentID IN (?, ?)', [STUDENT_ID, OTHER_STUDENT_ID]);
    await deleteTestAdviser(adviser.adviserID);
    await deleteTestAdviser(otherAdviser.adviserID);
    await closeDatabase();
});

// a sent report with the given number of versions; versions: 0 means it was never sent
async function addReport(forIntern, status, versions = 1) {
    const [report] = await pool.query(
        "INSERT INTO weeklyreports (internid, weeknumber, kind, hours, status) VALUES (?, 1, 'WORK', 8, ?)",
        [forIntern, status]
    );
    for (let number = 1; number <= versions; number++) {
        await pool.query(
            "INSERT INTO weeklyreport_versions (reportid, version_no, kind, hours, submitted_at) VALUES (?, ?, 'WORK', 8, '2026-09-14 09:00:00')",
            [report.insertId, number]
        );
    }
    return report.insertId;
}

async function threadOf(reportId) {
    const [rows] = await pool.query(
        'SELECT internid, version_no, author, adviserid, decision, body FROM item_remarks WHERE reportid = ? ORDER BY remarkid',
        [reportId]
    );
    return rows;
}

function send(fields, forIntern = internId) {
    return agent.post(`/adviser/interns/${forIntern}/remarks`).type('form').send({ csrf_token: csrfToken, ...fields });
}

test('a decision is added to the thread with the version it was about', async () => {
    const reportId = await addReport(internId, 'PENDING', 2);

    await agent.post(`/adviser/interns/${internId}/weekly-reports`).type('form')
        .send({ csrf_token: csrfToken, reportid: reportId, decision: 'REJECTED', remark: 'Add the signature' });

    expect(await threadOf(reportId)).toEqual([
        { internid: internId, version_no: 2, author: 'ADVISER', adviserid: adviser.adviserID, decision: 'REJECTED', body: 'Add the signature' },
    ]);
});

test('the adviser can write a message on a sent report, and the page shows it as text', async () => {
    const reportId = await addReport(internId, 'REJECTED');

    const res = await send({ kind: 'week', item_id: reportId, body: ' <b>Any update?</b> ' });

    expect(res.headers.location).toBe(`/adviser/interns/${internId}/weekly-reports`);
    expect(await threadOf(reportId)).toEqual([
        { internid: internId, version_no: 1, author: 'ADVISER', adviserid: adviser.adviserID, decision: null, body: '<b>Any update?</b>' },
    ]);
    const page = await agent.get(`/adviser/interns/${internId}/weekly-reports`);
    expect(page.text).toContain('&lt;b&gt;Any update?&lt;/b&gt;');
});

test('no message on a report that was never sent, another adviser\'s intern, or an unknown kind', async () => {
    const neverSent = await addReport(internId, 'REJECTED', 0);
    const othersReport = await addReport(otherInternId, 'REJECTED');

    await send({ kind: 'week', item_id: neverSent, body: 'hello' });
    await send({ kind: 'week', item_id: othersReport, body: 'hello' }, otherInternId);
    await send({ kind: 'week', item_id: othersReport, body: 'hello' });
    const res = await send({ kind: 'constructor', item_id: neverSent, body: 'hello' });

    expect(res.headers.location).toBe(`/adviser/interns/${internId}/requirements`);
    expect(await threadOf(neverSent)).toEqual([]);
    expect(await threadOf(othersReport)).toEqual([]);
});

test('an empty or too long message is not saved', async () => {
    const reportId = await addReport(internId, 'APPROVED');

    await send({ kind: 'week', item_id: reportId, body: '   ' });
    await send({ kind: 'week', item_id: reportId, body: 'x'.repeat(1001) });

    expect(await threadOf(reportId)).toEqual([]);
});
