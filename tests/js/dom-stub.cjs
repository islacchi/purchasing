// Minimal fake DOM for node:test harnesses around the AppAnims helper.
// The helper only ever touches: classList, dataset, style, children/descendant
// queries, document globals, matchMedia, localStorage. No events are used by
// the helper itself (timeouts only), so none are modeled.

'use strict';

function makeClassList(initial) {
  const set = new Set((initial || '').trim().split(/\s+/).filter(Boolean));
  return {
    add: (...cs) => { cs.forEach(c => set.add(c)); },
    remove: (...cs) => { cs.forEach(c => set.delete(c)); },
    contains: c => set.has(c),
    toggle: (c, force) => {
      const want = force === undefined ? !set.has(c) : force;
      want ? set.add(c) : set.delete(c);
      return want;
    },
    toString: () => [...set].join(' '),
  };
}

// selectors supported: 'tag', '.class', '[data-x-...]'
// dataset keys follow real DOM semantics: [data-anim-sheet] reads dataset.animSheet.
function dashToCamel(s) { return s.replace(/-([a-z])/g, (_, c) => c.toUpperCase()); }
function matches(el, selector) {
  const m = selector.match(/^\[data-([\w-]+)\]$/);
  if (m) return el.dataset[dashToCamel(m[1])] !== undefined;
  const m2 = selector.match(/^\.([\w-]+)$/);
  if (m2) return el.classList && el.classList.contains(m2[1]);
  const m3 = selector.match(/^\[data-([\w-]+)\]\.([\w-]+)$/);
  if (m3) return el.dataset[dashToCamel(m3[1])] !== undefined && el.classList.contains(m3[2]);
  // plain tag name
  return selector === el.tag;
}

function queryAll(el, selector) {
  const out = [];
  const walk = node => {
    for (const ch of node.children || []) {
      if (matches(ch, selector)) out.push(ch);
      walk(ch);
    }
  };
  walk(el);
  return out;
}

function queryOne(el, selector) {
  return queryAll(el, selector)[0] || null;
}

function createElement(tag, opts = {}) {
  const el = {
    tag: tag || 'div',
    children: opts.children || [],
    classList: makeClassList(opts.className),
    dataset: { ...(opts.dataset || {}) },
    style: { ...(opts.style || {}) },
    textContent: opts.textContent !== undefined ? String(opts.textContent) : '',
    listeners: {},
    addEventListener: (t, fn) => { el.listeners[t] = fn; },
    removeEventListener: t => { delete el.listeners[t]; },
    querySelector: s => queryOne(el, s),
    querySelectorAll: s => queryAll(el, s),
  };
  el.children.forEach(ch => (ch.parent = el));
  return el;
}

function createDocument(rootChildren) {
  const docEl = createElement('html', { children: rootChildren || [] });
  return {
    documentElement: docEl,
    body: docEl,
    readyState: 'complete',
    querySelector: s => queryOne(docEl, s),
    querySelectorAll: s => queryAll(docEl, s),
    createElement: (t, o) => createElement(t, o),
    addEventListener: () => {},
    matchesMedia: null,
  };
}

function createLocalStorage(initial = {}) {
  const map = new Map(Object.entries(initial));
  return {
    getItem: k => (map.has(k) ? map.get(k) : null),
    setItem: (k, v) => { map.set(String(k), String(v)); },
    removeItem: k => { map.delete(k); },
    clear: () => map.clear(),
  };
}

function createMatchMedia(reduced) {
  return q => ({
    matches: q.includes('prefers-reduced-motion') ? reduced : false,
    media: q,
    addEventListener: () => {},
    removeEventListener: () => {},
  });
}

module.exports = { createElement, createDocument, createLocalStorage, createMatchMedia };
