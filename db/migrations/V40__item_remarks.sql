-- one row per message on a requirement, weekly report or journal, from the adviser or the student.
-- exactly one of reqid / reportid / journalid is set (the code makes sure; MySQL can't CHECK columns with ON DELETE CASCADE).
-- the old single remark columns stay until both apps stop reading them
CREATE TABLE item_remarks (
  remarkid INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  internid INT NOT NULL,
  reqid INT NULL,
  reportid INT NULL,
  journalid INT NULL,
  version_no INT NULL, -- the newest version when it was written
  author ENUM('ADVISER', 'STUDENT') NOT NULL,
  adviserid INT NULL,
  decision VARCHAR(45) NULL, -- APPROVED or REJECTED when the remark came with a decision
  body VARCHAR(1000) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY item_remarks_by_intern (internid, created_at),
  CONSTRAINT item_remarks_intern FOREIGN KEY (internid) REFERENCES interns (internid) ON DELETE CASCADE,
  CONSTRAINT item_remarks_requirement FOREIGN KEY (internid, reqid)
    REFERENCES internrequirements (internid, reqid) ON DELETE CASCADE,
  CONSTRAINT item_remarks_report FOREIGN KEY (reportid) REFERENCES weeklyreports (reportid) ON DELETE CASCADE,
  CONSTRAINT item_remarks_journal FOREIGN KEY (journalid) REFERENCES journals (journalid) ON DELETE CASCADE,
  CONSTRAINT item_remarks_adviser FOREIGN KEY (adviserid) REFERENCES advisers (adviserID) ON DELETE SET NULL
) DEFAULT CHARSET=utf8mb4;

-- the remarks already given become the first messages; old weekly report and journal versions have no
-- review time, so they get the time they were sent
INSERT INTO item_remarks (internid, reqid, version_no, author, adviserid, decision, body, created_at)
SELECT internid, reqid, version_no, 'ADVISER', reviewed_by, decision, NULLIF(remarks, ''), COALESCE(reviewed_at, submitted_at)
FROM requirement_versions
WHERE decision IS NOT NULL OR NULLIF(remarks, '') IS NOT NULL;

INSERT INTO item_remarks (internid, reportid, version_no, author, adviserid, decision, body, created_at)
SELECT w.internid, v.reportid, v.version_no, 'ADVISER', v.reviewed_by, v.decision, NULLIF(v.remark, ''), COALESCE(v.reviewed_at, v.submitted_at)
FROM weeklyreport_versions v
JOIN weeklyreports w ON w.reportid = v.reportid
WHERE v.decision IS NOT NULL OR NULLIF(v.remark, '') IS NOT NULL;

INSERT INTO item_remarks (internid, journalid, version_no, author, adviserid, decision, body, created_at)
SELECT j.internid, v.journalid, v.version_no, 'ADVISER', v.reviewed_by, v.decision, NULLIF(v.remark, ''), COALESCE(v.reviewed_at, v.submitted_at)
FROM journal_versions v
JOIN journals j ON j.journalid = v.journalid
WHERE v.decision IS NOT NULL OR NULLIF(v.remark, '') IS NOT NULL;
