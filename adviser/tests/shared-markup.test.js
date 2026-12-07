const fs = require('fs');
const path = require('path');
const pug = require('pug');

// the student app's SharedMarkupTest checks its PHP against the same files
const MARKUP = path.join(__dirname, '../../shared/markup');
const VIEWS = path.join(__dirname, '../ojt-monitoring-files');

// comments and the spaces between tags do not count
const tidy = html => html.replace(/<!--[\s\S]*?-->/g, '').replace(/>\s+</g, '><').trim();
const contract = name => tidy(fs.readFileSync(path.join(MARKUP, `${name}.html`), 'utf8'));
const render = (source, locals = {}) => tidy(pug.render(`include partials/components\n${source}`,
    { filename: path.join(VIEWS, 'test.pug'), doctype: 'html', ...locals }));

test('the pop-up matches the shared markup', () => {
    expect(render("+dialog('remove-item', 'Remove Week 8 report?')\n  p Ana sees it is removed.")).toBe(contract('dialog'));
});

test('a pop-up without Close that opens on page load matches the shared markup', () => {
    expect(render("+dialog('still-there', 'Are you still there?', { close: false, open: true })\n  p Body")).toBe(contract('dialog-open-no-close'));
});

test('the toast with Undo matches the shared markup', () => {
    expect(render("+toast('Approved Week 8 report.', { action: '/undo', id: 12, csrfToken: 'test-token' })")).toBe(contract('toast-undo'));
});

test('the toast without Undo matches the shared markup', () => {
    expect(render("+toast('Saved changes.')")).toBe(contract('toast'));
});

test.each([
    ['error', 'Pick a date.'],
    ['success', 'Saved changes.'],
])('the %s message matches the shared markup', (type, text) => {
    expect(render('include partials/flash', { flash: { type, text } })).toBe(contract(`flash-${type}`));
});
