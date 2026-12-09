'use strict';

// Module actions POST and redirect back, which reloads the page at the top.
// The layout remembers the scroll offset before submitting and restores it
// before the first paint, so the flash message does not move the user.

const test = require('node:test');
const assert = require('node:assert');
const path = require('node:path');
const fs = require('node:fs');
const { JSDOM } = require('jsdom');

const REPO_ROOT = path.join(__dirname, '..', '..');
const LAYOUT = path.join(REPO_ROOT, 'resources/views/layouts/app.blade.php');
const PAGE_URL = 'http://localhost/quotation?page=2';
const STORAGE_KEY = 'scroll-restore:/quotation?page=2';

function scriptSource() {
    const html = fs.readFileSync(LAYOUT, 'utf8');
    const scripts = [...html.matchAll(/<script>([\s\S]*?)<\/script>/g)].map((match) => match[1]);
    const script = scripts.find((source) => source.includes("scroll-restore:"));

    assert.ok(script, 'layout defines the scroll restore script');

    return script;
}

function makeDom(seed) {
    const dom = new JSDOM(
        '<!DOCTYPE html><html><body><main></main><form id="postForm" method="post"></form><form id="getForm" method="get"></form></body></html>',
        { url: PAGE_URL },
    );

    if (seed) {
        dom.window.sessionStorage.setItem(STORAGE_KEY, seed);
    }

    return dom;
}

function runScript(dom, source) {
    const run = new Function('window', 'document', 'location', 'sessionStorage', source);
    run(dom.window, dom.window.document, dom.window.location, dom.window.sessionStorage);
}

// jsdom has no layout, so scrollTop always reads 0. Track it ourselves.
function trackScrollTop(dom) {
    let value = 0;
    const main = dom.window.document.querySelector('main');

    Object.defineProperty(main, 'scrollTop', {
        configurable: true,
        get() { return value; },
        set(next) { value = Math.max(0, Number(next) || 0); },
    });

    return main;
}

test('stores the offset on a POST submit and restores it synchronously on return', () => {
    const source = scriptSource();

    const dom = makeDom();
    const main = trackScrollTop(dom);
    runScript(dom, source);

    main.scrollTop = 480;
    dom.window.document.getElementById('postForm').dispatchEvent(
        new dom.window.Event('submit', { bubbles: true, cancelable: true }),
    );

    const saved = dom.window.sessionStorage.getItem(STORAGE_KEY);
    assert.ok(saved, 'POST submit stores the offset');
    assert.strictEqual(JSON.parse(saved).top, 480);

    const reloaded = makeDom(saved);
    const restored = trackScrollTop(reloaded);
    runScript(reloaded, source);

    // Restored immediately, before awaiting a frame (no flash of the top).
    assert.strictEqual(restored.scrollTop, 480);
    assert.strictEqual(reloaded.window.sessionStorage.getItem(STORAGE_KEY), null);
});

test('does not store an offset for GET (search/filter) submits', () => {
    const source = scriptSource();
    const dom = makeDom();
    const main = trackScrollTop(dom);
    runScript(dom, source);

    main.scrollTop = 480;
    dom.window.document.getElementById('getForm').dispatchEvent(
        new dom.window.Event('submit', { bubbles: true, cancelable: true }),
    );

    assert.strictEqual(dom.window.sessionStorage.getItem(STORAGE_KEY), null);
});

test('ignores a stale saved offset', () => {
    const source = scriptSource();
    const dom = makeDom(JSON.stringify({ top: 480, at: Date.now() - 120000 }));
    const main = trackScrollTop(dom);
    runScript(dom, source);

    assert.strictEqual(main.scrollTop, 0);
});
