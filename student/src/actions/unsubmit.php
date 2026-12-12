<?php
// takes back a requirement, weekly report or journal the adviser hasn't opened yet
requireLogin();
verify_csrf();

$pages = ['requirement' => '/requirements', 'week' => '/weekly-reports', 'journal' => '/journals'];
$kind = $_POST['kind'] ?? '';
$backTo = is_string($kind) && isset($pages[$kind]) ? $pages[$kind] : '/dashboard';

if ($_SESSION['status'] === 'FINISHED') {
    flash('info', 'Your OJT is finished, so you can no longer unsubmit.');
    redirect($backTo);
}

$itemID = wholeNumberIn($_POST['item_id'] ?? null, 1, PHP_INT_MAX);
$error = $backTo === '/dashboard' || $itemID === null ? 'That item was not found.' : unsubmitItem($_SESSION['internid'], $kind, $itemID);

if ($error !== null) {
    flash('error', $error);
} else {
    flash('success', 'Unsubmitted. Send it again when it is ready.');
}
redirect($backTo);
