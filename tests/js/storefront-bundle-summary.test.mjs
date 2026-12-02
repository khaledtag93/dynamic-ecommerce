import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import test from 'node:test';
import vm from 'node:vm';

const source = readFileSync(resolve(dirname(fileURLToPath(import.meta.url)), '../../resources/views/frontend/products/show.blade.php'), 'utf8');
const summary = source.match(/function updateBundleSummary\(currentUnitPrice, optionLabel\) \{[\s\S]*?\n    \}(?=\s+const refreshBundleSummary)/)?.[0];

test('bundle summary computes anchor quantity and one of each selected extra in exact cents', () => {
    assert.ok(summary, 'actual Blade summary function must exist');
    const checkbox = (price, checked) => ({ checked, getAttribute: () => String(price) });
    const first = checkbox(0.10, true);
    const second = checkbox(75.25, false);
    const ctx = {
        qtyInput: { value: '3' },
        bundleQtyInput: { value: '' },
        bundleTotalPrice: { textContent: '' },
        bundleSelectedCount: { textContent: '' },
        bundleMainPrice: { textContent: '' },
        bundleMainVariantLabel: { textContent: '' },
        bundleCheckboxes: [first, second],
    };
    vm.createContext(ctx);
    vm.runInContext(summary, ctx);
    ctx.updateBundleSummary('0.10', 'Option A');
    assert.equal(ctx.bundleQtyInput.value, '3');
    assert.equal(ctx.bundleSelectedCount.textContent, 4);
    assert.equal(ctx.bundleTotalPrice.textContent, 'EGP 0.40');
    ctx.qtyInput.value = '2';
    second.checked = true;
    ctx.updateBundleSummary('50.50', 'Option B');
    assert.equal(ctx.bundleQtyInput.value, '2');
    assert.equal(ctx.bundleSelectedCount.textContent, 4);
    assert.equal(ctx.bundleTotalPrice.textContent, 'EGP 176.35');
    assert.equal(ctx.bundleMainPrice.textContent, 'EGP 50.50');
    assert.equal(ctx.bundleMainVariantLabel.textContent, 'Option B');
    first.checked = false;
    second.checked = false;
    ctx.updateBundleSummary('50.50', 'Option B');
    assert.equal(ctx.bundleTotalPrice.textContent, 'EGP 101.00');
    assert.equal(ctx.bundleSelectedCount.textContent, 2);
    ctx.qtyInput.value = '2.5';
    ctx.updateBundleSummary('50.50', 'Option B');
    assert.equal(ctx.bundleQtyInput.value, '2.5');
    assert.equal(ctx.bundleTotalPrice.textContent, '\u2014');
});

test('quantity controls and variant changes refresh the submitted bundle summary', () => {
    assert.ok(source.includes("qtyInput.addEventListener('input', refreshBundleSummary)"));
    assert.ok(source.includes("qtyInput.addEventListener('change', refreshBundleSummary)"));
    assert.match(source, /qtyInput\.value = next;\s+refreshBundleSummary\(\)/);
    assert.match(source, /qtyInput\.value = safeMax;[\s\S]*?updateBundleSummary\(optionPrice, optionLabel\)/);
});
