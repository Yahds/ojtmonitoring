<?php
requireDeployed(true);
$reports = getWeeklyReports($_SESSION['internid']);
$threads = getRemarks($_SESSION['internid']);
$profile = getInternProfile($_SESSION['internid']);
$adviser = displayName($profile['adviserName']);
$supervisor = getSupervisor($_SESSION['internid']);
$approvedHours = getApprovedHours($_SESSION['internid']);
$now = currentWeekFor($_SESSION['internid'], $profile);
$noWork = $noWork ?? ($_GET['week'] ?? '') === 'no-work';
$late = isLate($now, new DateTimeImmutable());
$sendingAgain = $now && $now['week'] !== null
    ? current(array_filter($reports, fn ($report) => (int) $report['weeknumber'] === $now['week'] && in_array($report['status'], SEND_AGAIN, true)))
    : false;
$form = $form ?? ['days' => [], 'accomplishment' => '', 'absences' => []];
$acceptsLetter = (bool) $profile['accepts_parent_letter'];
$errors = $errors ?? [];
$title = 'Weekly reports';
require __DIR__ . '/../views/header.php';
?>
<h1 class="page-title">Weekly reports</h1>
<p class="muted">Submit one report per week with your supervisor's signature.</p>

<?php if ($_SESSION['status'] === 'ACTIVE' && $now === null): ?>
<section class="card card-pad">
    <p class="muted">Your start date isn't recorded yet, so your weeks can't be counted. Please ask <?= e($adviser) ?> to check your deployment.</p>
</section>
<?php elseif ($_SESSION['status'] === 'ACTIVE' && $now['week'] === null): ?>
<section class="card card-pad">
    <p><b>You're up to date.</b> Your next report opens on <?= e($now['opensOn']->format('l, M j')) ?>.</p>
</section>
<?php elseif ($_SESSION['status'] === 'ACTIVE'): ?>
<?php $days = reportDays($now['range']); ?>
<h2 class="section-title">Week <?= (int) $now['week'] ?> report</h2>
<section class="card card-pad">
    <p class="meta"><?= e(weekLabel($now['range'])) ?><?= $profile['companyname'] ? ' · ' . e($profile['companyname']) : '' ?> · due <?= e($now['due']->format('l, M j')) ?>, 12 noon
        <?php if ($late): ?><span class="tag tag-bad">Late</span><?php endif; ?>
    </p>
    <?php if ($sendingAgain && $sendingAgain['status'] === 'UNSUBMITTED'): ?>
        <p class="note">You unsubmitted this week. Send it again below.</p>
    <?php elseif ($sendingAgain): ?>
        <div class="remark">
            <?= e($adviser) ?> asked for changes<?= $sendingAgain['remark'] ? ': “' . e($sendingAgain['remark']) . '”' : '.' ?>
            Send this week again below. It replaces the report that needed changes.
        </div>
    <?php endif; ?>
    <?php if ($late): ?>
        <p class="note">This report is past its due date. You can still send it, and it will be marked late.</p>
    <?php endif; ?>
    <?php if ($errors): ?>
        <div class="flash flash-error" role="alert">Please fix the items marked below. Attach your files again too.</div>
    <?php endif; ?>
    <nav class="switch" aria-label="Report type">
        <a href="/student/weekly-reports"<?= $noWork ? '' : ' aria-current="page"' ?>>I worked this week</a>
        <a href="/student/weekly-reports?week=no-work"<?= $noWork ? ' aria-current="page"' : '' ?>>No work this week</a>
    </nav>
    <?php if ($noWork): ?>
        <?php require __DIR__ . '/../views/no-work-form.php'; ?>
    <?php else: ?>
    <form class="form form-wide" action="/student/weekly-reports" method="post" enctype="multipart/form-data" data-time-record data-draft="weekly-draft-<?= (int) $_SESSION['internid'] ?>-<?= (int) $now['week'] ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="shown_week" value="<?= (int) $now['week'] ?>">
        <fieldset class="field" aria-describedby="<?= isset($errors['days']) ? 'days-error' : 'days-help' ?>">
            <legend class="label">Detailed time record</legend>
            <span class="help" id="days-help">Enter your morning and afternoon times separately, so lunch isn't counted. Leave a day empty if you didn't work.</span>
            <?php if (isset($errors['days'])): ?>
                <span class="error" id="days-error"><?= e($errors['days']) ?></span>
            <?php endif; ?>
            <div class="table-wrap">
                <table class="time-table">
                    <thead><tr><th scope="col">Date</th><th scope="col">Morning</th><th scope="col">Afternoon</th><th scope="col">Hours</th></tr></thead>
                    <tbody>
                        <?php foreach (array_filter($days, fn ($day) => !$day['weekend']) as $day): ?>
                            <?php require __DIR__ . '/../views/time-row.php'; ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <button class="btn btn-outline btn-sm" type="button" data-copy-days hidden>Copy first day to empty weekdays</button>
            <?php $weekend = array_filter($days, fn ($day) => $day['weekend']); ?>
            <?php $weekendFilled = (bool) array_filter(array_column($weekend, 'date'), fn ($date) => array_filter($form['days'][$date] ?? [])); ?>
            <details<?= $weekendFilled ? ' open' : '' ?>>
                <summary class="link-btn">Worked on the weekend?</summary>
                <div class="table-wrap">
                    <table class="time-table">
                        <tbody>
                            <?php foreach ($weekend as $day): ?>
                                <?php require __DIR__ . '/../views/time-row.php'; ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </details>
        </fieldset>
        <div class="field">
            <label for="accomplishment">Work accomplishment</label>
            <textarea class="input" id="accomplishment" name="accomplishment" rows="4" maxlength="2000" required<?= isset($errors['accomplishment']) ? ' aria-invalid="true" aria-describedby="accomplishment-error"' : '' ?>><?= e($form['accomplishment']) ?></textarea>
            <?php if (isset($errors['accomplishment'])): ?>
                <span class="error" id="accomplishment-error"><?= e($errors['accomplishment']) ?></span>
            <?php endif; ?>
        </div>
        <?php $absenceFilled = isset($errors['absences']) || array_filter($form['absences'], fn ($absence) => is_array($absence) && ($absence['part'] ?? '') !== ''); ?>
        <fieldset class="field" aria-describedby="<?= isset($errors['absences']) ? 'absences-error' : 'absences-help' ?>">
            <legend class="label">Absence report</legend>
            <span class="help" id="absences-help">
                Each absence needs proof. <?= e($adviser) ?> accepts
                <?= $acceptsLetter ? "a medical certificate or a letter signed by your parent or guardian." : 'a medical certificate only.' ?>
            </span>
            <?php if (isset($errors['absences'])): ?>
                <span class="error" id="absences-error"><?= e($errors['absences']) ?></span>
            <?php endif; ?>
            <details<?= $absenceFilled ? ' open' : '' ?>>
                <summary class="link-btn">Were you absent this week?</summary>
                <div class="table-wrap">
                    <table class="time-table">
                        <thead><tr><th scope="col">Date</th><th scope="col">Absent</th><th scope="col">Reason</th><th scope="col">Proof</th></tr></thead>
                        <tbody>
                            <?php foreach (array_filter($days, fn ($day) => !$day['weekend']) as $day): ?>
                                <?php require __DIR__ . '/../views/absence-row.php'; ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </details>
        </fieldset>
        <div class="field">
            <span class="label">Supervisor</span>
            <?php if ($supervisor): ?>
                <p><?= e($supervisor['supervisorname']) ?><?= $supervisor['position'] ? ' · ' . e($supervisor['position']) : '' ?> · <a href="/student/supervisor">Change</a></p>
            <?php else: ?>
                <p class="error">Add your supervisor before you submit. <a href="/student/supervisor">Add supervisor</a></p>
            <?php endif; ?>
        </div>
        <div class="field">
            <label for="report_file">Signed copy of this form</label>
            <input class="input" id="report_file" type="file" name="report_file" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" required aria-describedby="<?= isset($errors['report_file']) ? 'report_file-error' : 'report_file-help' ?>">
            <?php if (isset($errors['report_file'])): ?>
                <span class="error" id="report_file-error"><?= e($errors['report_file']) ?></span>
            <?php else: ?>
                <span class="help" id="report_file-help">Photo or PDF of the form your supervisor signed, up to 5 MB.</span>
            <?php endif; ?>
        </div>
        <?php require __DIR__ . '/../views/late-letter.php'; ?>
        <p class="note">
            This week: <b><output data-week-total>0</output> hours</b> · Approved so far: <b><?= e(hoursText($approvedHours)) ?> of <?= (int) $profile['target_hours'] ?> hours</b><br>
            This week's hours count toward your total after your adviser approves the report.
        </p>
        <div class="btn-row">
            <button class="btn btn-create" type="submit"<?= $supervisor ? '' : ' disabled' ?>>Submit week <?= (int) $now['week'] ?></button>
        </div>
    </form>
    <?php endif; ?>
</section>
<script src="/assets/js/time-record.js" defer></script>
<?php endif; ?>

<h2 class="section-title">Your reports · <?= count($reports) ?></h2>
<section class="card">
    <?php if (!$reports): ?>
        <div class="empty"><b>No reports yet</b>Your submitted weekly reports and your adviser's remarks will show up here.</div>
    <?php endif; ?>
    <?php foreach ($reports as $report): ?>
        <article class="item">
            <div class="item-head">
                <?php if ($report['kind'] === 'EXCUSED'): ?>
                    <h3>Week <?= (int) $report['weeknumber'] ?> · Excused</h3>
                <?php elseif ($report['kind'] === 'NO_WORK'): ?>
                    <h3>Week <?= (int) $report['weeknumber'] ?> · No work · <?= e(NO_WORK_REASONS[$report['no_work_reason']]) ?></h3>
                <?php else: ?>
                    <h3>Week <?= (int) $report['weeknumber'] ?> · <?= e(hoursText($report['hours'])) ?> hours</h3>
                <?php endif; ?>
                <span>
                    <?php if ($report['late']): ?><span class="tag tag-bad">Late</span><?php endif; ?>
                    <?php if ($report['kind'] === 'EXCUSED'): ?>
                        <span class="tag tag-ok">Excused by your adviser</span>
                    <?php else: ?>
                        <?php $status = $report['status']; require __DIR__ . '/../views/status-tag.php'; ?>
                    <?php endif; ?>
                </span>
            </div>
            <?php
            $meta = [];
            if ($profile['deployedOn'] && $report['week_start']) {
                $meta[] = e(weekLabel(weekRange($profile['deployedOn'], (int) $report['weeknumber'])));
            }
            if ($report['datesubmitted']) {
                $meta[] = 'Submitted ' . e($report['datesubmitted']);
            }
            $waiting = $report['status'] === 'PENDING' && $report['kind'] !== 'EXCUSED';
            if ($waiting && $report['adviser_opened_at'] !== null) {
                $meta[] = 'Opened by ' . e($adviser);
            }
            if ($report['late_letter_path']) {
                $meta[] = 'late letter attached';
            }
            if ($report['absences']) {
                $meta[] = (int) $report['absences'] . ($report['absences'] == 1 ? ' absence' : ' absences');
            }
            if ($report['file_path']) {
                $meta[] = '<a href="/student/weekly-reports/file?reportid=' . (int) $report['reportid'] . '">View your file</a>';
            }
            ?>
            <p class="meta"><?= implode(' · ', $meta) ?></p>
            <?php if ($report['workdescription']): ?>
                <p class="note"><?= e($report['workdescription']) ?></p>
            <?php endif; ?>
            <?php if ($report['kind'] === 'EXCUSED' && $report['remark']): ?>
                <div class="remark"><?= e($adviser) ?>: “<?= e($report['remark']) ?>”</div>
            <?php endif; ?>
            <?php $kind = 'week'; $itemID = (int) $report['reportid']; $canWrite = $report['kind'] !== 'EXCUSED'; ?>
            <?php require __DIR__ . '/../views/remark-thread.php'; ?>
            <?php if ($waiting && $report['adviser_opened_at'] === null): ?>
                <?php require __DIR__ . '/../views/unsubmit-form.php'; ?>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
</section>
<?php require __DIR__ . '/../views/footer.php'; ?>
