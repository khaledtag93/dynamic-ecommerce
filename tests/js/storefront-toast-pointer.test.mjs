import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const layout = readFileSync(new URL('../../resources/views/layouts/app.blade.php', import.meta.url), 'utf8');
const source = readFileSync(new URL('../../public/js/storefront-cart-actions.js', import.meta.url), 'utf8');

test('hidden and leaving storefront toasts have independent pointer protection without CDN utilities', () => {
    assert.match(layout, /\.lc-flash-toast\.d-none\s*\{[^}]*display\s*:\s*none[^}]*pointer-events\s*:\s*none/);
    assert.match(layout, /\.lc-flash-toast\.is-leaving\s*\{[^}]*pointer-events\s*:\s*none/);
    assert.match(layout, /@media\s*\(max-width:575\.98px\)\s*\{[^}]*\.lc-toast-stack\s*\{[^}]*\}[^}]*\.lc-toast-stack--live\s*\{[^}]*top\s*:\s*auto/);
});

function setup() {
    let now = 0, id = 0;
    const timers = new Map(), classes = new Set(['d-none']), closeListeners = new Map();
    const close = {
        addEventListener(type, cb, options) {
            if (!closeListeners.has(cb)) closeListeners.set(cb, options);
        },
        click() {
            for (const [cb, options] of [...closeListeners]) {
                if (options?.once) closeListeners.delete(cb);
                cb();
            }
        }
    };
    const message = { textContent: '' };
    const feedback = {
        dataset: { error: 'Error' },
        classList: {
            contains: name => classes.has(name),
            add: (...names) => names.forEach(name => classes.add(name)),
            remove: (...names) => names.forEach(name => classes.delete(name)),
            toggle(name, force) { force ? classes.add(name) : classes.delete(name); }
        },
        querySelector(selector) {
            if (selector === '[data-live-cart-feedback-close]') return close;
            if (selector === '[data-live-cart-feedback-message]') return message;
            return null;
        }
    };
    const button = { dataset: {}, innerHTML: 'Add', setAttribute() {}, removeAttribute() {} };
    const form = { action: '/cart', dataset: {}, closest: () => form, querySelector: () => button,
        classList: { add() {}, remove() {} }, setAttribute() {}, removeAttribute() {} };
    let onSubmit, response = { ok: true, json: async () => ({ message: 'Added', cart: { items_count: 1 } }) };
    const document = { querySelector: () => feedback, querySelectorAll: () => [], dispatchEvent() {},
        addEventListener(type, fn) { if (type === 'submit') onSubmit = fn; } };
    const fetch = async () => response;
    const setTimeout = (fn, ms) => { timers.set(++id, { fn, at: now + ms }); return id; };
    const clearTimeout = timer => timers.delete(timer);
    vm.runInNewContext(source, { document, window: { fetch, setTimeout }, fetch, clearTimeout,
        FormData: class {}, CustomEvent: class {} });
    return {
        classes, close, closeListeners, message,
        async show(error = false) {
            response = error ? { ok: false, json: async () => ({ message: 'Rejected' }) } :
                { ok: true, json: async () => ({ message: 'Added', cart: { items_count: 1 } }) };
            await onSubmit({ target: form, submitter: button, preventDefault() {}, stopPropagation() {} });
        },
        tick(ms) {
            const end = now + ms;
            while (true) {
                const next = [...timers].filter(([, t]) => t.at <= end).sort((a,b) => a[1].at-b[1].at)[0];
                if (!next) break;
                timers.delete(next[0]); now = next[1].at; next[1].fn();
            }
            now = end;
        }
    };
}

test('fresh toast survives a previous dismissal transition and auto-hides on its own timer', async () => {
    const app = setup();
    await app.show();
    app.close.click();
    assert(app.classes.has('is-leaving'));
    app.tick(80);
    await app.show(true);
    app.tick(180);
    assert(!app.classes.has('d-none'), 'old transition must not hide the new error toast');
    assert(!app.classes.has('is-leaving'));
    assert.equal(app.message.textContent, 'Rejected');
    app.tick(4020);
    assert(app.classes.has('is-leaving'));
    app.tick(180);
    assert(app.classes.has('d-none'));
});

test('repeated feedback keeps one dismiss listener and a single hide lifecycle', async () => {
    const app = setup();
    await app.show();
    await app.show();
    await app.show(true);
    assert.equal(app.closeListeners.size, 1);
    app.close.click();
    app.tick(180);
    assert(app.classes.has('d-none'));
    await app.show();
    app.tick(4199);
    assert(!app.classes.has('d-none'));
    app.tick(1);
    assert(app.classes.has('is-leaving'));
    app.tick(180);
    assert(app.classes.has('d-none'));
});
