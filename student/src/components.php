<?php
// pieces both apps share; the HTML must match shared/markup (tests/SharedMarkupTest.php checks it)

// the start of a pop-up: $close false hides the Close button, $open true opens it on page load.
// $attrs adds data-… attributes only (true prints the name alone, false or null leaves it out).
// put the body after it, then dialogEnd()
function dialogStart(string $id, string $title, bool $close = true, bool $open = false, array $attrs = []): string
{
    $html = '<dialog class="modal" id="' . e($id) . '" aria-labelledby="' . e($id) . '-title"' . ($open ? ' data-open' : '');
    foreach ($attrs as $name => $value) {
        if (!preg_match('/^data-[a-z0-9-]+\z/', $name) || $name === 'data-open') {
            throw new InvalidArgumentException("A pop-up only takes data- attributes (for data-open use \$open), not \"$name\".");
        }
        if ($value === true) {
            $html .= ' ' . $name;
        } elseif ($value !== false && $value !== null) {
            $html .= ' ' . $name . '="' . e((string) $value) . '"';
        }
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

// a toast after an action; $undo = ['action' => ..., 'id' => ...] adds the Undo button.
// the action must be a path on this site, because the form sends the CSRF token there.
// only plain path characters: browsers drop tabs and newlines, so "/<tab>/evil.example" would leave the site
function toast(string $text, ?array $undo = null): string
{
    $html = '<div class="toast" data-toast><span class="toast-text">' . e($text) . '</span>';
    if ($undo !== null) {
        $action = $undo['action'] ?? '';
        if (!preg_match('#^/([A-Za-z0-9._?=&-][A-Za-z0-9/._?=&-]*)?\z#', $action)) {
            throw new InvalidArgumentException("The Undo action must be a path on this site, not \"$action\".");
        }
        $html .= '<form class="toast-undo" action="' . e($action) . '" method="post">' . csrf_field()
            . '<input type="hidden" name="undo_id" value="' . e((string) $undo['id']) . '">'
            . '<button type="submit">Undo</button></form>'
            . '<button class="toast-close" type="button" aria-label="Close">×</button>';
    }
    return $html . '</div>';
}
