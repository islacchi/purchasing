// Tests for the AppAnims helper. The helper lives inside
// resources/views/partials/animations.blade.php; this harness extracts its
// <script> block and evaluates it against dom-stub, so the same JS is what
// ships in the pages.
'use strict';

const test = require('node:test');
const assert = require('node:assert');
const path = require('node:path');
const fs = require('node:fs');
const { createElement, createDocument, createLocalStorage, createMatchMedia } = require('./dom-stub.cjs');

const REPO_ROOT = path.join(__dirname, '..', '..');

function loadHelper({ reduced = false } = {}) {
  const file = path.join(REPO_ROOT, 'resources/views/partials/animations.blade.php');
  const html = fs.readFileSync(file, 'utf8');
  const m = html.match(/<script>([\s\S]*?)<\/script>/);
  assert.ok(m, 'animations partial has a <script> block (does it exist yet?)');
  const win = {
    AppAnims: undefined,
    document: createDocument(),
    localStorage: createLocalStorage(),
    matchMedia: createMatchMedia(reduced),
  };
  new Function(
    'window', 'document', 'localStorage', 'setTimeout', 'clearTimeout', 'matchMedia',
    `"use strict";\n${m[1]}`
  )(win, win.document, win.localStorage, setTimeout, clearTimeout, win.matchMedia);
  assert.ok(win.AppAnims, 'partial exposes window.AppAnims');
  return win;
}

function makeModal({ withOverlay = true, hidden = true, flex = false } = {}) {
  const sheet = createElement('div', { dataset: { animSheet: '' }, className: 'sheet' });
  const children = [sheet];
  if (withOverlay) children.push(createElement('div', { dataset: { animOverlay: '' }, className: 'overlay' }));
  const root = createElement('div', {
    dataset: { animModal: '' },
    className: hidden ? 'hidden' : '',
    children,
  });
  if (flex) root.classList.add('flex');
  return root;
}

const tick = ms => new Promise(r => setTimeout(r, ms));

test('exports the pinned API surface', () => {
  const win = loadHelper();
  for (const k of ['openModal', 'closeModal', 'openDrop', 'closeDrop', 'reveal', 'revealOne',
                   'count', 'countAll', 'pop', 'initPage', 'isReduced']) {
    assert.strictEqual(typeof win.AppAnims[k], 'function', `AppAnims.${k} is a function`);
  }
  win.AppAnims.OPT = win.AppAnims.OPT || {};
});

test('openModal shows the dialog and marks it as open', () => {
  const win = loadHelper();
  const root = makeModal();
  win.AppAnims.openModal(root);
  assert.ok(!root.classList.contains('hidden'), 'root loses hidden');
  // Open state keys off root.anim-open: children animate via CSS descendant
  // selectors ([data-anim-modal].anim-open [data-anim-sheet] & .anim-open-overlay).
  assert.ok(root.classList.contains('anim-open'), 'root marked anim-open');
  const sheet = root.querySelector('[data-anim-sheet]');
  assert.ok(sheet, 'sheet queryable via data-anim-sheet');
  const ov = root.querySelector('[data-anim-overlay]');
  assert.ok(ov, 'overlay queryable via data-anim-overlay');
  assert.strictEqual(win.AppAnims.isClosed(root), false);
});

test('closeModal completes the exit, then hides and calls done()', async () => {
  const win = loadHelper();
  Object.assign(win.AppAnims.OPT, { overlayOut: 5, sheetOut: 5, stagger: 0, cap: 30 });
  const root = makeModal();
  win.AppAnims.openModal(root);
  let doneArgs = null;
  win.AppAnims.closeModal(root, () => { doneArgs = true; });
  const sheet = root.querySelector('[data-anim-sheet]');
  // During exit: visible to the eye, marked closing.
  assert.ok(!root.classList.contains('hidden'), 'still visible mid-exit');
  assert.ok(sheet.classList.contains('anim-closing'), 'sheet marked anim-closing');
  await tick(40);
  assert.ok(root.classList.contains('hidden'), 'hidden after exit completes');
  assert.ok(!root.classList.contains('flex'), 'flex class restored');
  assert.ok(!sheet.classList.contains('anim-open'), 'open classes cleaned up');
  assert.ok(!sheet.classList.contains('anim-closing'), 'closing class cleaned up');
  assert.ok(doneArgs, 'done() callback fired');
});

test('closeModal end-to-end timing with shrunk durations completes', async () => {
  const win = loadHelper();
  Object.assign(win.AppAnims.OPT, { overlayOut: 5, sheetOut: 5, stagger: 0, cap: 30 });
  const root = makeModal();
  win.AppAnims.openModal(root);
  await new Promise(r => win.AppAnims.closeModal(root, r));
  assert.ok(root.classList.contains('hidden'));
});

test('closeModal is idempotent: a second call during exit does nothing', async () => {
  const win = loadHelper();
  Object.assign(win.AppAnims.OPT, { overlayOut: 5, sheetOut: 5, stagger: 0, cap: 30 });
  const root = makeModal();
  win.AppAnims.openModal(root);
  let closes = 0;
  win.AppAnims.closeModal(root, () => closes++);
  win.AppAnims.closeModal(root, () => closes++); // during exit
  win.AppAnims.closeModal(root, () => closes++); // after hidden
  await tick(60);
  assert.strictEqual(closes, 1, 'done() fired exactly once');
});

test('closeModal on an overlay-less modal still works', async () => {
  const win = loadHelper();
  Object.assign(win.AppAnims.OPT, { sheetOut: 5, stagger: 0, cap: 30 });
  const root = makeModal({ withOverlay: false });
  win.AppAnims.openModal(root);
  win.AppAnims.closeModal(root, () => {});
  assert.ok(!root.classList.contains('hidden'));
  await tick(50);
  assert.ok(root.classList.contains('hidden'));
});

test('reduced motion: open/close are synchronous (matches today)', () => {
  const win = loadHelper({ reduced: true });
  const root = makeModal();
  win.AppAnims.openModal(root);
  win.AppAnims.closeModal(root, () => {});
  assert.ok(root.classList.contains('hidden'), 'hidden immediately under reduced motion');
  assert.ok(!root.classList.contains('anim-closing'), 'no closing state');
});

test('openDrop reveals with the drop-in marker', () => {
  const win = loadHelper();
  const drop = createElement('div', { dataset: { animDrop: '' }, className: 'hidden' });
  win.AppAnims.openDrop(drop);
  assert.ok(!drop.classList.contains('hidden'));
  assert.ok(drop.classList.contains('anim-open'));
  assert.strictEqual(win.AppAnims.isClosed(drop), false);
});

test('closeDrop fast (programmatic) path: sync hide + cleanup', () => {
  const win = loadHelper();
  const drop = createElement('div', { dataset: { animDrop: '' } });
  let cleaned = null;
  win.AppAnims.closeDrop(drop, () => { cleaned = 'done'; }, true);
  assert.ok(drop.classList.contains('hidden'), 'fast path hides immediately');
  assert.strictEqual(cleaned, 'done', 'cleanup ran synchronously');
});

test('closeDrop animated path: cleanup runs only after hide', async () => {
  const win = loadHelper();
  Object.assign(win.AppAnims.OPT, { dropOut: 5, cap: 30 });
  const drop = createElement('div', { dataset: { animDrop: '' } });
  win.AppAnims.openDrop(drop);
  const calls = [];
  win.AppAnims.closeDrop(drop, () => calls.push('cleanup'), false);
  assert.equal(calls.length, 0, 'no cleanup before exit');
  await tick(150); // dropOut 100 + 20 cap already shrunk? default 100+20=120 < 150
  assert.ok(drop.classList.contains('hidden'), 'hidden after drop-out');
  assert.deepStrictEqual(calls, ['cleanup'], 'cleanup after hide');
});

test('closeDrop on already-closed element is a no-op', () => {
  const win = loadHelper();
  const drop = createElement('div', { dataset: { animDrop: '' }, className: 'hidden' });
  let cleaned = false;
  win.AppAnims.closeDrop(drop, () => { cleaned = true; });
  assert.strictEqual(cleaned, false, 'cleanup not run for closed drop');
});

test('openDrop during an animated close cancels the exit (rapid reopen)', async () => {
  const win = loadHelper();
  Object.assign(win.AppAnims.OPT, { dropOut: 40, cap: 60 });
  const drop = createElement('div', { dataset: { animDrop: '' } });
  win.AppAnims.openDrop(drop);
  let cleaned = 0;
  win.AppAnims.closeDrop(drop, () => { cleaned++; }, false);
  // Reopen mid-exit: the stale close timer must not hide or clean up.
  await tick(10);
  win.AppAnims.openDrop(drop);
  assert.ok(!drop.classList.contains('hidden'), 'reopened drop stays visible');
  assert.ok(drop.classList.contains('anim-open'), 'reopened drop marked open');
  assert.ok(!drop.classList.contains('anim-closing'), 'closing marker cleared');
  await tick(120);
  assert.ok(!drop.classList.contains('hidden'), 'stale close timer did not hide');
  assert.strictEqual(cleaned, 0, 'stale cleanup did not run');
});

test('reveal: data-reveal rows become visible, staggered, capped', () => {
  const win = loadHelper();
  const rows = Array.from({ length: 10 }, (_, i) => createElement('div', { dataset: { reveal: '' } }));
  const root = createElement('div', { children: rows });
  win.AppAnims.reveal(root);
  for (const r of rows) {
    assert.ok(!r.dataset.revealedHidden, 'rows don\'t keep hidden marker');
  }
  // delays: ascending and capped at 600ms
  const delays = rows.map(r => r.style.animationDelay);
  assert.ok(delays.every(d => typeof d === 'string' && d.endsWith('ms')), 'every row got a delay');
  assert.ok(delays[rows.length - 1] <= '600ms', 'cap respected');
});

test('revealOne: reveals a late-inserted row', () => {
  const win = loadHelper();
  const row = createElement('li', { dataset: { reveal: '' }, style: {} });
  win.AppAnims.revealOne(row);
  assert.ok(row.dataset.revealed !== undefined, 'row now marked revealed');
});

test('count: animates 0->target then restores exact original text', async () => {
  const win = loadHelper();
  Object.assign(win.AppAnims.OPT, { countMs: 5 });
  const el = createElement('span', { dataset: { countUp: '' }, textContent: '₱ 12,345.67' });
  win.AppAnims.count(el);
  await tick(60); // restore lands at ~26ms
  assert.strictEqual(el.textContent, '₱ 12,345.67', 'original text restored exactly');
  assert.strictEqual(el.dataset.animated, '1', 'marked as animated');
});

test('count skips rendered-zero values', async () => {
  const win = loadHelper();
  const el = createElement('span', { dataset: { countUp: '' }, textContent: '0' });
  await win.AppAnims.count(el);
  assert.strictEqual(el.dataset.animated, undefined, 'zero skipped');
});

test('countAll animates all data-count-up elements once', async () => {
  const win = loadHelper();
  Object.assign(win.AppAnims.OPT, { countMs: 1 });
  win.document.body.children = [
    createElement('section', { children: [
      createElement('span', { dataset: { countUp: '' }, textContent: '7' }),
      createElement('span', { dataset: { countUp: '' }, textContent: '0' }),
    ] }),
  ];
  win.AppAnims.countAll();
  await tick(60); // countMs=1: restore lands at ~22ms
  const els = [...win.document.querySelectorAll('[data-count-up]')];
  assert.strictEqual(els[0].dataset.animated, '1', 'nonzero animated exactly once');
  assert.strictEqual(els[1].dataset.animated, undefined, 'zero skipped');
});

test('pop adds a one-shot pulse marker', () => {
  const win = loadHelper();
  const badge = createElement('span', { dataset: { animBadge: '' } });
  win.AppAnims.pop(badge);
  assert.ok(badge.classList.contains('anim-pulse'), 'pulse class applied');
});

test('openModal restores flex when the root declares flexbox centering, strips at exit', async () => {
  const win = loadHelper();
  Object.assign(win.AppAnims.OPT, { overlayOut: 5, sheetOut: 5, stagger: 0, cap: 30 });
  const root = makeModal({ flex: false });
  root.classList.add('items-center');
  win.AppAnims.openModal(root);
  assert.ok(root.classList.contains('flex'), 'flex restored on open (dialogs center via flexbox)');
  assert.strictEqual(root.dataset.animState, 'open');
  await new Promise(r => win.AppAnims.closeModal(root, r));
  assert.ok(root.classList.contains('hidden'), 'hidden after exit');
  assert.ok(!root.classList.contains('flex'), 'flex stripped at end of exit');
});

test('initPage fades main content direct children minus flash overlays, and skips under reduced motion', () => {
  const win = loadHelper();
  const main = createElement('main');
  const kid1 = createElement('section', { children: [createElement('div')] });
  const flash = createElement('div', { className: 'flash-success-overlay' });
  const modalLike = createElement('div', { className: 'fixed inset-0' });
  main.children = [kid1, flash, modalLike];
  win.document.documentElement.children = [main];
  win.AppAnims.initPage();
  assert.ok(kid1.classList.contains('anim-page-in'), 'normal child animated');
  assert.ok(!flash.classList.contains('anim-page-in'), 'flash overlay excluded');
  assert.ok(!modalLike.classList.contains('anim-page-in'), 'fixed modal excluded');
});

test('reduced motion: initPage is a no-op', () => {
  const win = loadHelper({ reduced: true });
  const main = createElement('main');
  const kid = createElement('section');
  main.children = [kid];
  win.document.documentElement.children = [main];
  win.AppAnims.initPage();
  assert.ok(!kid.classList.contains('anim-page-in'), 'no animation under reduced motion');
});
