'use strict';

// Tests for the project form's item-description suggestions. The behaviour
// lives in resources/views/partials/item-suggestions.blade.php; this harness
// extracts its <script> block and runs it against a real jsdom document, so
// the code under test is exactly what ships in the page.

const test = require('node:test');
const assert = require('node:assert');
const path = require('node:path');
const fs = require('node:fs');
const { JSDOM } = require('jsdom');

const REPO_ROOT = path.join(__dirname, '..', '..');
const PARTIAL = path.join(REPO_ROOT, 'resources/views/partials/item-suggestions.blade.php');

// The endpoint sends descriptions only.
const SUGGESTIONS = [
    { name: 'Paracetamol 500mg tablet' },
    { name: 'Paracetamol syrup' },
];

function rowMarkup(index = 0) {
    return `
        <div class="item-row">
            <input type="text" name="items[${index}][description]" value="">
            <select name="items[${index}][category]">
                <option value="">Select...</option>
                <option value="drugs and medicines">Drugs and medicines</option>
                <option value="supplies and equipments">Supplies and equipments</option>
            </select>
            <input type="text" name="items[${index}][unit]" value="">
            <input type="number" name="items[${index}][box_size]" value="">
            <input type="number" name="items[${index}][quantity]" value="7">
            <input type="number" name="items[${index}][unit_cost]" value="12.50">
            <input type="number" name="items[${index}][quoted_price]" value="9.75">
            <input type="number" name="items[${index}][in_stock]" value="3">
        </div>`;
}

function boot({ suggestions = SUGGESTIONS } = {}) {
    const dom = new JSDOM(
        `<!DOCTYPE html><html><body>
            <div id="itemRows" data-suggestions-url="/projects/item-suggestions">
                ${rowMarkup(0)}
            </div>
        </body></html>`,
        { url: 'http://localhost/projects/create', pretendToBeVisual: true },
    );

    const html = fs.readFileSync(PARTIAL, 'utf8');
    const match = html.match(/<script>([\s\S]*?)<\/script>/);
    assert.ok(match, 'item-suggestions partial has a <script> block');

    const calls = [];
    const fetchStub = (url, options) => {
        calls.push(String(url));
        return Promise.resolve({
            ok: true,
            json: async () => ({ items: suggestions }),
        });
    };

    new Function(
        'window', 'document', 'fetch', 'AbortController', 'setTimeout', 'clearTimeout',
        `"use strict";\n${match[1]}`,
    )(
        dom.window,
        dom.window.document,
        fetchStub,
        dom.window.AbortController,
        dom.window.setTimeout.bind(dom.window),
        dom.window.clearTimeout.bind(dom.window),
    );

    return {
        dom,
        document: dom.window.document,
        window: dom.window,
        input: dom.window.document.querySelector('input[name="items[0][description]"]'),
        panel: dom.window.document.getElementById('itemSuggestionPanel'),
        calls,
    };
}

const tick = ms => new Promise(r => setTimeout(r, ms));

function type(input, value) {
    input.value = value;
    input.dispatchEvent(new input.ownerDocument.defaultView.Event('input', { bubbles: true }));
}

function key(input, name) {
    return input.dispatchEvent(new input.ownerDocument.defaultView.KeyboardEvent('keydown', {
        key: name,
        bubbles: true,
        cancelable: true,
    }));
}

test('typing debounces and renders only previously used item descriptions', async () => {
    const { input, panel, calls } = boot();

    type(input, 'p');
    type(input, 'pa');
    type(input, 'para');
    await tick(260);

    assert.strictEqual(calls.length, 1, 'one request after the debounce window');
    assert.match(calls[0], /\/projects\/item-suggestions\?q=para$/);

    assert.ok(panel, 'suggestion panel exists');
    assert.ok(!panel.classList.contains('hidden'), 'panel is visible');
    assert.strictEqual(panel.getAttribute('aria-hidden'), null);

    const options = panel.querySelectorAll('[data-suggestion-index]');
    assert.strictEqual(options.length, 2);
    assert.strictEqual(options[0].textContent, 'Paracetamol 500mg tablet');
    assert.doesNotMatch(options[0].textContent, /drugs and medicines|Box of|Used/);
});

test('arrow keys and Enter fill only the description', async () => {
    const { document, input, panel } = boot();

    input.focus();
    type(input, 'para');
    await tick(260);

    key(input, 'ArrowDown');
    key(input, 'Enter');

    assert.strictEqual(input.value, 'Paracetamol 500mg tablet');

    // Everything else in the row is left exactly as the user had it.
    assert.strictEqual(document.querySelector('select[name="items[0][category]"]').value, '');
    assert.strictEqual(document.querySelector('input[name="items[0][unit]"]').value, '');
    assert.strictEqual(document.querySelector('input[name="items[0][box_size]"]').value, '');
    assert.strictEqual(document.querySelector('input[name="items[0][quantity]"]').value, '7');
    assert.strictEqual(document.querySelector('input[name="items[0][unit_cost]"]').value, '12.50');
    assert.strictEqual(document.querySelector('input[name="items[0][quoted_price]"]').value, '9.75');
    assert.strictEqual(document.querySelector('input[name="items[0][in_stock]"]').value, '3');

    assert.ok(panel.classList.contains('hidden'), 'panel closes after selection');
    assert.strictEqual(document.activeElement, input, 'focus stays on the description');
});

test('clicking a suggestion fills only the description', async () => {
    const { document, input, panel } = boot();

    type(input, 'para');
    await tick(260);

    const options = panel.querySelectorAll('[data-suggestion-index]');
    options[1].dispatchEvent(new document.defaultView.MouseEvent('click', { bubbles: true }));

    assert.strictEqual(input.value, 'Paracetamol syrup');
    assert.strictEqual(document.querySelector('input[name="items[0][unit]"]').value, '');
    assert.strictEqual(document.querySelector('input[name="items[0][box_size]"]').value, '');
    assert.ok(panel.classList.contains('hidden'));
});

test('Enter without a highlighted suggestion closes the list instead of overwriting', async () => {
    const { input, panel } = boot();

    type(input, 'para');
    await tick(260);
    assert.ok(!panel.classList.contains('hidden'));

    const notPrevented = key(input, 'Enter');

    assert.ok(notPrevented, 'Enter is left for the form to handle');
    assert.strictEqual(input.value, 'para');
    assert.ok(panel.classList.contains('hidden'));
});

test('Esc closes the suggestion panel', async () => {
    const { input, panel } = boot();

    type(input, 'para');
    await tick(260);
    assert.ok(!panel.classList.contains('hidden'));

    key(input, 'Escape');
    assert.ok(panel.classList.contains('hidden'));
});

test('moving focus from an old row to a newly added row keeps its first search', async () => {
    const { document, calls } = boot();

    const rows = document.getElementById('itemRows');
    const first = rows.querySelector('input[name="items[0][description]"]');
    first.focus();
    type(first, 'para');

    // Add item appends a row; the user then focuses and types in it before
    // the prior field's deferred focusout cleanup runs.
    rows.insertAdjacentHTML('beforeend', rowMarkup(1));
    const second = rows.querySelector('input[name="items[1][description]"]');
    second.focus();
    type(second, 'para');

    await tick(260);

    assert.strictEqual(calls.length, 1, 'the new row still searches');
    assert.ok(!document.getElementById('itemSuggestionPanel').classList.contains('hidden'));
});

test('clearing the query closes the panel without fetching', async () => {
    const { input, panel, calls } = boot();

    type(input, 'para');
    await tick(260);
    assert.strictEqual(calls.length, 1);

    type(input, '');
    assert.ok(panel.classList.contains('hidden'));

    await tick(260);
    assert.strictEqual(calls.length, 1, 'blank query is not sent to the server');
});
