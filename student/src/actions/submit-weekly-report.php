<?php
requireDeployed();
verify_csrf();

// week comes from the deploy date, not the form
$profile = getInternProfile($_SESSION['internid']);
$now = currentWeekFor($_SESSION['internid'], $profile);
// a second click arrives after the first saved the week, so the open week has moved on
$shownWeek = (int) ($_POST['shown_week'] ?? 0);
if ($shownWeek > 0 && $shownWeek !== ($now['week'] ?? null)) {
    flash('error', in_array($shownWeek, getReportedWeeks($_SESSION['internid']), true)
        ? "You already sent your week $shownWeek report."
        : 'The week to report changed. Check it below and send again.');
    redirect('/weekly-reports');
}
if ($now === null || $now['week'] === null) {
    flash('error', 'There is no week to report right now. A week opens on its Friday.');
    redirect('/weekly-reports');
}

$supervisor = getSupervisor($_SESSION['internid']);
$form = [
    'days' => is_array($_POST['days'] ?? null) ? $_POST['days'] : [],
    'accomplishment' => is_string($_POST['accomplishment'] ?? null) ? trim($_POST['accomplishment']) : '',
    'absences' => is_array($_POST['absences'] ?? null) ? $_POST['absences'] : [],
];
$file = $_FILES['report_file'] ?? null;
$days = reportDays($now['range']);
$record = readTimeRecord($form['days'], array_column($days, 'date'));
$weekdays = array_column(array_filter($days, fn ($day) => !$day['weekend']), 'date');
$absent = readAbsences($form['absences'], $weekdays, (bool) $profile['accepts_parent_letter'], $record['days']);
$proofs = uploadedFiles('absence_proof');
$late = isLate($now, new DateTimeImmutable());
$letter = $late ? ($_FILES['late_letter'] ?? null) : null;

$errors = [];
if ($record['error'] !== null) {
    $errors['days'] = $record['error'];
} elseif (!$record['days'] && !$absent['absences']) {
    $errors['days'] = 'Enter your times for at least one day, or report your absences.';
}
if ($absent['error'] !== null) {
    $errors['absences'] = $absent['error'];
}
foreach (array_keys($absent['absences']) as $date) {
    $proof = $proofs[$date] ?? null;
    if ($proof === null || $proof['error'] === UPLOAD_ERR_NO_FILE) {
        $errors['absences'] = 'Attach your proof for ' . dayLabel($date) . '.';
    } elseif (($proofError = uploadError($proof)) !== null) {
        $errors['absences'] = 'Proof for ' . dayLabel($date) . ': ' . $proofError;
    }
    if (isset($errors['absences'])) {
        break;
    }
}
if ($form['accomplishment'] === '' || mb_strlen($form['accomplishment']) > 2000) {
    $errors['accomplishment'] = 'Write what you worked on this week, up to 2000 characters.';
}
if (!$supervisor) {
    $errors['supervisor'] = 'Add your supervisor first.';
}
if ($file === null || $file['error'] === UPLOAD_ERR_NO_FILE) {
    $errors['report_file'] = 'Attach the copy your supervisor signed.';
} elseif (($fileError = uploadError($file)) !== null) {
    $errors['report_file'] = $fileError;
}

if (($letterError = uploadError($letter)) !== null) {
    $errors['late_letter'] = $letterError;
}

if ($errors) {
    http_response_code(400);
    require __DIR__ . '/../pages/weekly-reports.php';
    exit();
}

$fileName = saveUpload($file, 'weekly');
$absences = $absent['absences'];
foreach ($absences as $date => $absence) {
    $absences[$date]['proof_path'] = saveUpload($proofs[$date], 'absence');
}
$letterName = $letter && $letter['error'] !== UPLOAD_ERR_NO_FILE ? saveUpload($letter, 'late') : null;
$reportID = submitWeeklyReport($_SESSION['internid'], weekRow($now), $record['days'], $form['accomplishment'], $supervisor['supervisorname'],
    $fileName, $absences, $letterName);
if ($reportID === null) {
    foreach (array_filter([$fileName, $letterName, ...array_column($absences, 'proof_path')]) as $name) {
        unlink(UPLOAD_DIR . $name);
    }
    flash('error', "You already sent your week {$now['week']} report.");
    redirect('/weekly-reports');
}

flash('success', "Your week {$now['week']} report has been sent for your adviser's review.");
redirect('/weekly-reports');
