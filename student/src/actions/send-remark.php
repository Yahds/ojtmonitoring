<?php
// a student's message in the remark thread of a requirement, weekly report or journal
requireLogin();
verify_csrf();

$pages = ['requirement' => '/requirements', 'week' => '/weekly-reports', 'journal' => '/journals'];
$kind = $_POST['kind'] ?? '';
$backTo = is_string($kind) && isset($pages[$kind]) ? $pages[$kind] : '/dashboard';

if ($_SESSION['status'] === 'FINISHED') {
    flash('info', 'Your OJT is finished, so you can no longer send messages.');
    redirect($backTo);
}

$itemID = wholeNumberIn($_POST['item_id'] ?? null, 1, PHP_INT_MAX);
$body = trim(is_string($_POST['body'] ?? null) ? $_POST['body'] : '');

if ($body === '' || mb_strlen($body) > MESSAGE_MAX) {
    flash('error', 'Write your message, up to ' . MESSAGE_MAX . ' characters.');
} elseif ($backTo === '/dashboard' || $itemID === null || !addStudentMessage($_SESSION['internid'], $kind, $itemID, $body)) {
    flash('error', 'That item was not found, or it has not been sent yet.');
} else {
    flash('success', 'Message sent.');
}
redirect($backTo);
