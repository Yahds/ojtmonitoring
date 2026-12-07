<?php
// pieces both apps share; the HTML must match shared/markup (tests/SharedMarkupTest.php checks it)

// the start of a pop-up: $close false hides the Close button, $open true opens it on page load.
// put the body after it, then dialogEnd()
function dialogStart(string $id, string $title, bool $close = true, bool $open = false, array $attrs = []): string
{
    $html = '<dialog class="modal" id="' . e($id) . '" aria-labelledby="' . e($id) . '-title"' . ($open ? ' data-open' : '');
    foreach ($attrs as $name => $value) {
        $html .= ' ' . e($name) . '="' . e($value) . '"';
    }
    $html .= '><div class="modal-head"><h2 id="' . e($id) . '-title">' . e($title) . '</h2>';
    if ($close) {
        $html .= '<button class="modal-close" type="button" data-close aria-label="Close">×</button>';
    }
    return $html . '</div><div class="modal-body">';
}

function dialogEnd(): string
{
    return '</div></dialog>';
}

// a toast after an action; $undo = ['action' => ..., 'id' => ...] adds the Undo button
function toast(string $text, ?array $undo = null): string
{
    $html = '<div class="toast" data-toast><span class="toast-text">' . e($text) . '</span>';
    if ($undo) {
        $html .= '<form class="toast-undo" action="' . e($undo['action']) . '" method="post">' . csrf_field()
            . '<input type="hidden" name="undo_id" value="' . e((string) $undo['id']) . '">'
            . '<button type="submit">Undo</button></form>'
            . '<button class="toast-close" type="button" aria-label="Close">×</button>';
    }
    return $html . '</div>';
}
