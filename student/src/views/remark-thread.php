<?php
// messages on one item, oldest first, and a box to write one.
// expects $threads (from getRemarks), $kind, $itemID and $canWrite (false until the item is sent)
$thread = $threads[$kind . '-' . $itemID] ?? [];
$canWrite = $canWrite && $_SESSION['status'] !== 'FINISHED';
$decisions = ['APPROVED' => ['ok', 'Approved'], 'REJECTED' => ['bad', 'Needs changes'], 'UNSUBMITTED' => ['', 'Unsubmitted']];
?>
<?php if ($thread || $canWrite): ?>
<div class="thread">
    <?php if ($thread): ?>
        <ol class="th-list">
            <?php foreach ($thread as $row): ?>
                <li class="th-item<?= $row['mine'] ? ' is-me' : '' ?>">
                    <div class="th-bubble">
                        <div class="th-who">
                            <b><?= e($row['who']) ?></b>
                            <?php if (isset($decisions[$row['decision']])): ?>
                                <?php [$tone, $label] = $decisions[$row['decision']]; ?>
                                <span class="th-dec <?= $tone ?>"><?= $label ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if ($row['body']): ?>
                            <p><?= e($row['body']) ?></p>
                        <?php endif; ?>
                    </div>
                    <span class="th-date"><?= e($row['created']) ?></span>
                </li>
            <?php endforeach; ?>
        </ol>
    <?php endif; ?>
    <?php if ($canWrite): ?>
        <form class="th-compose" action="/student/remarks" method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="kind" value="<?= e($kind) ?>">
            <input type="hidden" name="item_id" value="<?= (int) $itemID ?>">
            <div class="th-row">
                <label class="sr-only" for="message-<?= e($kind) ?>-<?= (int) $itemID ?>">Message to your adviser</label>
                <textarea class="input" id="message-<?= e($kind) ?>-<?= (int) $itemID ?>" name="body" rows="1" maxlength="1000" required placeholder="Write a message"></textarea>
                <button class="btn btn-outline btn-sm" type="submit">Send</button>
            </div>
        </form>
    <?php endif; ?>
</div>
<?php endif; ?>
