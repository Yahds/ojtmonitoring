-- every send of a weekly report or journal is kept as its own version; the main row keeps only the current one
CREATE TABLE weeklyreport_versions (
  versionid INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  reportid INT NOT NULL,
  version_no INT NOT NULL,
  kind ENUM('WORK', 'NO_WORK') NOT NULL,
  no_work_reason ENUM('HOLIDAY', 'CLOSED', 'SCHOOL', 'OTHER') NULL,
  hours DECIMAL(5,2) NOT NULL,
  workdescription VARCHAR(2000) NULL,
  supervisor_name VARCHAR(100) NULL,
  file_path VARCHAR(255) NULL,
  late_letter_path VARCHAR(255) NULL,
  submitted_at DATETIME NOT NULL,
  decision VARCHAR(45) NULL, -- APPROVED or REJECTED; NULL while waiting
  remark VARCHAR(255) NULL,
  reviewed_at DATETIME NULL,
  reviewed_by INT NULL,
  UNIQUE KEY weeklyreport_versions_number (reportid, version_no),
  CONSTRAINT weeklyreport_versions_report FOREIGN KEY (reportid) REFERENCES weeklyreports (reportid) ON DELETE CASCADE,
  CONSTRAINT weeklyreport_versions_reviewer FOREIGN KEY (reviewed_by) REFERENCES advisers (adviserID) ON DELETE SET NULL
);

CREATE TABLE weeklyreport_version_days (
  versionid INT NOT NULL,
  work_date DATE NOT NULL,
  am_in TIME NULL,
  am_out TIME NULL,
  pm_in TIME NULL,
  pm_out TIME NULL,
  hours DECIMAL(4,2) NOT NULL,
  PRIMARY KEY (versionid, work_date),
  CONSTRAINT weeklyreport_version_days_version FOREIGN KEY (versionid) REFERENCES weeklyreport_versions (versionid) ON DELETE CASCADE
);

CREATE TABLE weeklyreport_version_absences (
  versionid INT NOT NULL,
  absent_date DATE NOT NULL,
  part ENUM('DAY', 'AM', 'PM') NOT NULL,
  reason VARCHAR(200) NOT NULL,
  proof_type ENUM('MEDICAL', 'LETTER') NOT NULL,
  proof_path VARCHAR(255) NOT NULL,
  PRIMARY KEY (versionid, absent_date),
  CONSTRAINT weeklyreport_version_absences_version FOREIGN KEY (versionid) REFERENCES weeklyreport_versions (versionid) ON DELETE CASCADE
);

CREATE TABLE journal_versions (
  versionid INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  journalid INT NOT NULL,
  version_no INT NOT NULL,
  notes VARCHAR(2000) NULL,
  file_path VARCHAR(255) NULL,
  submitted_at DATETIME NOT NULL,
  decision VARCHAR(45) NULL,
  remark VARCHAR(255) NULL,
  reviewed_at DATETIME NULL,
  reviewed_by INT NULL,
  UNIQUE KEY journal_versions_number (journalid, version_no),
  CONSTRAINT journal_versions_journal FOREIGN KEY (journalid) REFERENCES journals (journalid) ON DELETE CASCADE,
  CONSTRAINT journal_versions_reviewer FOREIGN KEY (reviewed_by) REFERENCES advisers (adviserID) ON DELETE SET NULL
);

-- what interns already sent becomes version 1 (excused weeks were set by the adviser, not sent)
INSERT INTO weeklyreport_versions (reportid, version_no, kind, no_work_reason, hours, workdescription, supervisor_name, file_path,
                                   late_letter_path, submitted_at, decision, remark)
SELECT reportid, 1, kind, no_work_reason, hours, workdescription, supervisor_name, file_path, late_letter_path,
       COALESCE(submitted_at, datesubmitted, CURRENT_TIMESTAMP), IF(status IN ('APPROVED', 'REJECTED'), status, NULL), remark
FROM weeklyreports
WHERE kind <> 'EXCUSED';

INSERT INTO weeklyreport_version_days (versionid, work_date, am_in, am_out, pm_in, pm_out, hours)
SELECT v.versionid, d.work_date, d.am_in, d.am_out, d.pm_in, d.pm_out, d.hours
FROM weeklyreport_days d JOIN weeklyreport_versions v ON v.reportid = d.reportid;

INSERT INTO weeklyreport_version_absences (versionid, absent_date, part, reason, proof_type, proof_path)
SELECT v.versionid, a.absent_date, a.part, a.reason, a.proof_type, a.proof_path
FROM weeklyreport_absences a JOIN weeklyreport_versions v ON v.reportid = a.reportid;

INSERT INTO journal_versions (journalid, version_no, notes, file_path, submitted_at, decision, remark)
SELECT journalid, 1, notes, file_path, COALESCE(datesubmitted, CURRENT_TIMESTAMP), IF(status IN ('APPROVED', 'REJECTED'), status, NULL), remark
FROM journals;
