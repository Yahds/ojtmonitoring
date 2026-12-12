const app = require('../app');
const { closeDatabase } = require('../db');
const { pool } = require('../db/pool');
const { createTestAdviser, deleteTestAdviser, loginAs, csrfTokenFrom } = require('./helpers/auth');

const STUDENT_ID = 9900086;
const OTHER_STUDENT_ID = 9900087;
const CHANGED = 'This changed while you had it open. Check the newest version, then decide again.';
const APPLICATION_LETTER = 1;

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
    await pool.query("INSERT INTO internrequirements (internid, reqid, status) VALUES (?, ?, 'PENDING')", [internId, APPLICATION_LETTER]);
    agent = await loginAs(app, adviser.email);
    csrfToken = await csrfTokenFrom(agent, `/adviser/interns/${internId}/journals`);
});

afterEach(async () => {
    await pool.query('DELETE FROM weeklyreports WHERE internid IN (?, ?)', [internId, otherInternId]);
    await pool.query('DELETE FROM journals WHERE internid IN (?, ?)', [internId, otherInternId]);
    await pool.query('DELETE FROM requirement_versions WHERE internid = ?', [internId]);
    await pool.query('DELETE FROM item_remarks WHERE internid = ?', [internId]);
    await pool.query("UPDATE internrequirements SET status = 'PENDING', due_date = NULL, adviser_opened_at = NULL WHERE internid = ?", [internId]);
});

afterAll(async () => {
    await pool.query('DELETE FROM audit_log WHERE actor_adviser_id = ?', [adviser.adviserID]);
    await pool.query('DELETE FROM internrequirements WHERE internid = ?', [internId]);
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
    expect(page.text).not.toContain('Change decision');
});

// a sent journal for month 1 with the given number of versions; the newest one gets newestDecision
async function addJournal(status, versions = 1, newestDecision = null) {
    const [journal] = await pool.query(
        "INSERT INTO journals (internid, monthnumber, file_path, status) VALUES (?, 1, 'test-opened-journal.pdf', ?)",
        [internId, status]
    );
    for (let number = 1; number <= versions; number++) {
        await pool.query(
            "INSERT INTO journal_versions (journalid, version_no, submitted_at, decision) VALUES (?, ?, '2026-09-30 09:00:00', ?)",
            [journal.insertId, number, number === versions ? newestDecision : 'REJECTED']
        );
    }
    return journal.insertId;
}

// the requirement as the student app leaves it: status plus versions sent on the given days
async function sendRequirement(status, sentOn, newestDecision = null) {
    await pool.query('UPDATE internrequirements SET status = ? WHERE internid = ? AND reqid = ?', [status, internId, APPLICATION_LETTER]);
    for (const [i, day] of sentOn.entries()) {
        await pool.query(
            'INSERT INTO requirement_versions (internid, reqid, version_no, submitted_at, decision) VALUES (?, ?, ?, ?, ?)',
            [internId, APPLICATION_LETTER, i + 1, `${day} 09:00:00`, i === sentOn.length - 1 ? newestDecision : 'UNSUBMITTED']
        );
    }
}

async function requirementStatus() {
    const [[row]] = await pool.query('SELECT status FROM internrequirements WHERE internid = ? AND reqid = ?', [internId, APPLICATION_LETTER]);
    return row.status;
}

test('a journal or requirement decision on an older version is refused, the newest one is saved', async () => {
    const journalId = await addJournal('PENDING', 2);
    const decideJournal = version => agent.post(`/adviser/interns/${internId}/journals`).type('form')
        .send({ csrf_token: csrfToken, journalid: journalId, decision: 'APPROVED', remark: '', version });
    await decideJournal(1);
    expect((await pool.query('SELECT status FROM journals WHERE journalid = ?', [journalId]))[0][0].status).toBe('PENDING');
    await decideJournal(2);
    expect((await pool.query('SELECT status FROM journals WHERE journalid = ?', [journalId]))[0][0].status).toBe('APPROVED');

    await sendRequirement('SUBMITTED', ['2026-09-01', '2026-09-02']);
    const decideRequirement = version => agent.post(`/adviser/interns/${internId}/requirements`).type('form')
        .send({ csrf_token: csrfToken, reqid: APPLICATION_LETTER, decision: 'APPROVED', remarks: '', version });
    await decideRequirement(1);
    expect(await requirementStatus()).toBe('SUBMITTED');
    expect((await agent.get(`/adviser/interns/${internId}/requirements`)).text).toContain(CHANGED);
    await decideRequirement(2);
    expect(await requirementStatus()).toBe('APPROVED');
});

test('an unsubmitted journal can\'t be decided', async () => {
    const journalId = await addJournal('UNSUBMITTED', 1, 'UNSUBMITTED');

    await agent.post(`/adviser/interns/${internId}/journals`).type('form')
        .send({ csrf_token: csrfToken, journalid: journalId, decision: 'APPROVED', remark: '', version: 1 });

    expect((await pool.query('SELECT status FROM journals WHERE journalid = ?', [journalId]))[0][0].status).toBe('UNSUBMITTED');
});

test('downloading a file marks only that item as opened', async () => {
    const opened = await addJournal('PENDING');
    await pool.query("UPDATE journals SET monthnumber = 2 WHERE journalid = ?", [opened]);
    const notOpened = await addJournal('PENDING');

    await agent.get(`/adviser/journals/${opened}/file`);

    const [rows] = await pool.query('SELECT journalid, adviser_opened_at IS NOT NULL AS opened FROM journals WHERE internid = ? ORDER BY journalid', [internId]);
    expect(rows).toEqual([{ journalid: opened, opened: 1 }, { journalid: notOpened, opened: 0 }]);
});

test('a send the intern unsubmitted doesn\'t count when checking if a requirement was late', async () => {
    await pool.query("UPDATE internrequirements SET due_date = '2026-09-10' WHERE internid = ? AND reqid = ?", [internId, APPLICATION_LETTER]);
    await sendRequirement('SUBMITTED', ['2026-09-05', '2026-09-20']);

    const page = await agent.get(`/adviser/interns/${internId}/requirements`);

    expect(page.text).toContain('Sent late');
});

test('a message with kind sent as a list is refused, not saved on the wrong item', async () => {
    // before the fix the journal's version was looked up and the message saved as a requirement with that id
    const journalId = await addJournal('PENDING');

    const res = await agent.post(`/adviser/interns/${internId}/remarks`).type('form')
        .send(`csrf_token=${encodeURIComponent(csrfToken)}&kind[]=requirement&item_id=${journalId}&body=hello`);

    expect(res.status).toBe(302);
    const [rows] = await pool.query('SELECT remarkid FROM item_remarks WHERE internid = ?', [internId]);
    expect(rows).toEqual([]);
});

test('a change with the same decision and no new remark keeps the old remark and adds nothing to the thread', async () => {
    const reportId = await addReport(internId, 1, 'REJECTED', 1, 'REJECTED');
    await pool.query("UPDATE weeklyreports SET remark = 'missing signature' WHERE reportid = ?", [reportId]);
    await pool.query("UPDATE weeklyreport_versions SET remark = 'missing signature' WHERE reportid = ?", [reportId]);

    await agent.post(`/adviser/interns/${internId}/weekly-reports/change`).type('form')
        .send({ csrf_token: csrfToken, reportid: reportId, decision: 'REJECTED', remark: '', version: 1 });

    const [[week]] = await pool.query('SELECT w.remark, v.remark AS versionRemark FROM weeklyreports w JOIN weeklyreport_versions v ON v.reportid = w.reportid WHERE w.reportid = ?', [reportId]);
    expect(week).toEqual({ remark: 'missing signature', versionRemark: 'missing signature' });
    const [[{ total }]] = await pool.query('SELECT COUNT(*) AS total FROM item_remarks WHERE reportid = ?', [reportId]);
    expect(total).toBe(0);
    expect((await agent.get(`/adviser/interns/${internId}/weekly-reports`)).text).toContain('Nothing changed.');
});
