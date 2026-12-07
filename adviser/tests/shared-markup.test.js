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

test('a pop-up with extra data- attributes matches the shared markup', () => {
    expect(render("+dialog('idle', 'Are you still there?', { close: false })(data-keep-alive='/keep-alive?a=1&b=2' data-busy=true data-gone=false)\n  p Body")).toBe(contract('dialog-attrs'));
});

test.each(['class', 'onclick', 'href', 'data-open'])('a pop-up refuses the %s attribute', (name) => {
    expect(() => render(`+dialog('idle', 'Title')(${name}='x')\n  p Body`)).toThrow('only takes data- attributes');
});

test('the toast with Undo matches the shared markup', () => {
    expect(render("+toast('Approved Week 8 report.', { action: '/undo', id: 12 })", { csrfToken: 'test-token' })).toBe(contract('toast-undo'));
});

test.each(['https://evil.example/undo', '//evil.example/undo', '/\\evil.example/undo', '/\t/evil.example/undo', '/\n/evil.example/undo', '/undo\n', 'javascript:alert(1)', ''])('the toast refuses the Undo action %s', (action) => {
    expect(() => render(`+toast('Approved.', { action: ${JSON.stringify(action)}, id: 12 })`, { csrfToken: 'test-token' })).toThrow('path on this site');
});

test.each(['/adviser/reviews/12/undo', '/student/journals/undo?id=3'])('the toast accepts the Undo action %s', (action) => {
    expect(render(`+toast('Approved.', { action: ${JSON.stringify(action)}, id: 12 })`, { csrfToken: 'test-token' })).toContain(`action="${action}"`);
});

test('the toast escapes its text the same way as the student app', () => {
    expect(render(`+toast(${JSON.stringify('Saved "Tom & Jerry <b>" report.')})`)).toBe(contract('escaping'));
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
