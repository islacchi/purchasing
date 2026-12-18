'use strict';

// Regression test for the project form's row unlink helper. When an edit form
// adds a line it clones the first row; if that row is locked (sourced into a
// prep list) the clone must shed both the lock attributes and the greyed-out
// field styling, otherwise the fresh line looks disabled.

const test = require('node:test');
const assert = require('node:assert');
const path = require('node:path');
const fs = require('node:fs');
const { JSDOM } = require('jsdom');

const REPO_ROOT = path.join(__dirname, '..', '..');
const FORM = path.join(REPO_ROOT, 'resources/views/Projects/form.blade.php');

function unlinkRowFor(dom) {
    const html = fs.readFileSync(FORM, 'utf8');
    const match = html.match(/window\.__unlinkRow = function unlinkRow\(template\) \{[\s\S]*?\n        \};/);
    assert.ok(match, 'project form defines the row unlink helper');

    return new Function('window', `"use strict";\n${match[0]}\nreturn window.__unlinkRow;`)(dom.window);
}

function boot() {
    const dom = new JSDOM(`<!DOCTYPE html><html><body>
        <div class="item-row is-locked bg-gray-50">
            <textarea name="items[0][description]" readonly
                      title="Locked — used in PL-2026-0201. Remove it from the prep list first to change it."
                      class="w-full px-2.5 py-1.5 rounded-md border text-sm cursor-not-allowed border-gray-200 bg-gray-50 text-gray-500 pr-7">Amoxicillin 500mg capsule</textarea>
            <select name="items[0][category]" disabled
                    class="w-full px-2.5 py-1.5 rounded-md border text-sm cursor-not-allowed border-gray-200 bg-gray-50 text-gray-500">
                <option value="drugs and medicines" selected>Drugs and medicines</option>
            </select>
            <input type="hidden" name="items[0][category]" value="drugs and medicines" class="locked-category-value">
            <svg class="locked-indicator"></svg>
            <input type="number" name="items[0][quantity]" value="7" readonly
                   class="w-full px-2.5 py-1.5 rounded-md border text-sm cursor-not-allowed border-gray-200 bg-gray-50 text-gray-500 text-right">
            <input type="checkbox" class="item-select w-4 h-4 rounded border-gray-300" disabled>
        </div>
    </body></html>`, { url: 'http://localhost/projects/4/edit' });

    const row = dom.window.document.querySelector('.item-row');
    unlinkRowFor(dom)(row);

    return { dom, document: dom.window.document, row };
}

test('unlink strips the lock state and greyed-out styling from a cloned row', () => {
    const { document, row } = boot();
    const description = document.querySelector('textarea[name="items[0][description]"]');
    const category = document.querySelector('select[name="items[0][category]"]');
    const quantity = document.querySelector('input[name="items[0][quantity]"]');
    const checkbox = document.querySelector('.item-select');

    assert.ok(!row.classList.contains('is-locked'));
    assert.ok(!row.classList.contains('bg-gray-50'));

    assert.strictEqual(description.readOnly, false);
    assert.strictEqual(description.getAttribute('title'), null);
    assert.match(description.className, /\bborder-gray-300\b/);
    assert.match(description.className, /\bbg-white\b/);
    assert.doesNotMatch(description.className, /cursor-not-allowed|border-gray-200|bg-gray-50|text-gray-500|pr-7/);

    assert.strictEqual(category.disabled, false);
    assert.doesNotMatch(category.className, /cursor-not-allowed|border-gray-200|bg-gray-50|text-gray-500/);
    assert.match(category.className, /\bbg-white\b/);

    assert.match(quantity.className, /\btext-right\b/, 'per-field classes survive the reset');
    assert.doesNotMatch(quantity.className, /cursor-not-allowed|bg-gray-50/);

    assert.strictEqual(document.querySelector('.locked-indicator'), null);
    assert.strictEqual(document.querySelector('.locked-category-value'), null);
    assert.strictEqual(checkbox.disabled, false);
});
