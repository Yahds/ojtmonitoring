<?php // the Unsubmit button for one waiting item; expects $kind and $itemID ?>
<?php if ($_SESSION['status'] !== 'FINISHED'): ?>
    <form class="btn-row" action="/student/unsubmit" method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="kind" value="<?= e($kind) ?>">
        <input type="hidden" name="item_id" value="<?= (int) $itemID ?>">
        <button class="btn btn-outline btn-sm" type="submit">Unsubmit</button>
    </form>
<?php endif; ?>
