const app = require('../app');
const { closeDatabase } = require('../db');
const { pool } = require('../db/pool');
const { createTestAdviser, deleteTestAdviser, loginAs, csrfTokenFrom } = require('./helpers/auth');

const STUDENT_ID = 9900086;
const OTHER_STUDENT_ID = 9900087;
const CHANGED = 'This changed while you had it open. Check the newest version, then decide again.';

let adviser;
let otherAdviser;
let agent;
let csrfToken;
let internId;
let otherInternId;

beforeAll(async () => {
    adviser = await createTestAdviser('opened');
    otherAdviser = await createTestAdviser('opened-other');
    await pool.query(
        "INSERT INTO students (studentID, studentName, course, year, classcode) VALUES (?, 'Test Opened', 'BSCS', '4', 'O1'), (?, 'Test Opened Other', 'BSCS', '4', 'O1')",
        [STUDENT_ID, OTHER_STUDENT_ID]
    );
    const [intern] = await pool.query("INSERT INTO interns (adviserid, studentid, status, deployed_on) VALUES (?, ?, 'ACTIVE', '2026-09-01')", [adviser.adviserID, STUDENT_ID]);
    internId = intern.insertId;
    const [other] = await pool.query("INSERT INTO interns (adviserid, studentid, status, deployed_on) VALUES (?, ?, 'ACTIVE', '2026-09-01')", [otherAdviser.adviserID, OTHER_STUDENT_ID]);
    otherInternId = other.insertId;
    agent = await loginAs(app, adviser.email);
    csrfToken = await csrfTokenFrom(agent, `/adviser/interns/${internId}/journals`);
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

// a sent week with the given number of versions; the newest one gets newestDecision
async function addReport(forIntern, week, status, versions = 1, newestDecision = null) {
    const [report] = await pool.query(
        "INSERT INTO weeklyreports (internid, weeknumber, kind, hours, status) VALUES (?, ?, 'WORK', 8, ?)",
        [forIntern, week, status]
    );
    for (let number = 1; number <= versions; number++) {
        await pool.query(
            "INSERT INTO weeklyreport_versions (reportid, version_no, kind, hours, submitted_at, decision) VALUES (?, ?, 'WORK', 8, '2026-09-14 09:00:00', ?)",
            [report.insertId, number, number === versions ? newestDecision : 'REJECTED']
        );
    }
    return report.insertId;
}

async function reportRow(reportId) {
    const [[row]] = await pool.query('SELECT status, adviser_opened_at IS NOT NULL AS opened FROM weeklyreports WHERE reportid = ?', [reportId]);
    return row;
}

function decide(reportId, version) {
    return agent.post(`/adviser/interns/${internId}/weekly-reports`).type('form')
        .send({ csrf_token: csrfToken, reportid: reportId, decision: 'APPROVED', remark: '', version });
}

test('opening the page marks only this intern\'s waiting reports as opened', async () => {
    const waiting = await addReport(internId, 1, 'PENDING');
    const decided = await addReport(internId, 2, 'APPROVED', 1, 'APPROVED');
    const othersWaiting = await addReport(otherInternId, 1, 'PENDING');

    await agent.get(`/adviser/interns/${internId}/weekly-reports`);

    expect(await reportRow(waiting)).toEqual({ status: 'PENDING', opened: 1 });
    expect(await reportRow(decided)).toEqual({ status: 'APPROVED', opened: 0 });
    expect(await reportRow(othersWaiting)).toEqual({ status: 'PENDING', opened: 0 });
});

test('a decision on an older version is refused, the newest one is saved', async () => {
    const reportId = await addReport(internId, 1, 'PENDING', 2);

    await decide(reportId, 1);
    expect((await reportRow(reportId)).status).toBe('PENDING');
    expect((await agent.get(`/adviser/interns/${internId}/weekly-reports`)).text).toContain(CHANGED);

    await decide(reportId, 2);
    expect((await reportRow(reportId)).status).toBe('APPROVED');
});

test('a report the intern unsubmitted can\'t be decided and shows no decision form', async () => {
    const reportId = await addReport(internId, 1, 'UNSUBMITTED', 1, 'UNSUBMITTED');

    await decide(reportId, 1);
    expect((await reportRow(reportId)).status).toBe('UNSUBMITTED');

    const page = await agent.get(`/adviser/interns/${internId}/weekly-reports`);
    expect(page.text).toContain(CHANGED);
    expect(page.text).toContain('Unsubmitted');
    expect(page.text).not.toContain('Change decision or remark');
});
