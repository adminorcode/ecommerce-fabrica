import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { launchBrowser, routeCanonicalNavigation, createEvidenceDirectory, contrast } from './lib/browser-helpers.mjs';

const base = process.env.PETSHOP_BASE_URL || 'http://localhost:8888';
const fixture = JSON.parse(fs.readFileSync('.local/012-browser-fixture.json', 'utf8').replace(/^\uFEFF/, ''));
const evidence = createEvidenceDirectory('012-v2');
const browser = await launchBrowser();
const results = [];
const action = (page, name) => page.locator(`[data-action="${name}"]`);
const idle = page => page.waitForFunction(() => document.querySelector('[data-petshop-personalizer]').getAttribute('aria-busy') === 'false');
const saved = page => page.waitForFunction(() => /salvo|restaurado/.test(document.querySelector('[data-session-status]').textContent));
async function documentFromStorage(page) {
  await saved(page);
  return page.evaluate(() => new Promise((resolve, reject) => {
    const request = indexedDB.open('petshop-editor-session', 1);
    request.onsuccess = () => {
      const db = request.result, transaction = db.transaction('drafts'), read = transaction.objectStore('drafts').getAll();
      read.onsuccess = () => resolve(read.result[0].design);
      transaction.oncomplete = () => db.close(); transaction.onerror = reject;
    };
    request.onerror = reject;
  }));
}
try {
  for (const width of [1440, 390]) {
    const context = await browser.newContext({ viewport: { width, height: 1000 }, reducedMotion: 'reduce' });
    const page = await context.newPage();
    if (new URL(base).hostname !== 'localhost') await routeCanonicalNavigation(page, base);
    await page.goto(new URL(new URL(fixture.products.bandana.editor).pathname, base).href, { waitUntil: 'networkidle' });
    await idle(page);
    await page.keyboard.press('Tab');
    assert(await page.locator('.pe-skip').evaluate(node => node === document.activeElement), 'First tab must expose the skip link');
    await page.keyboard.press('Tab');
    assert(await page.locator('.pe-back').evaluate(node => node === document.activeElement), 'Return to product must be keyboard reachable');
    const focus = await page.locator('.pe-back').evaluate(node => { const css = getComputedStyle(node); return { width: parseFloat(css.outlineWidth), style: css.outlineStyle }; });
    assert(focus.width >= 3 && focus.style !== 'none', 'Keyboard focus must be visible');
    await page.keyboard.press('Tab');
    const wasOpen = await page.locator('[data-panel="text"]').getAttribute('aria-expanded');
    await page.keyboard.press('Enter');
    assert.equal(await page.locator('[data-panel="text"]').getAttribute('aria-expanded'), wasOpen === 'true' ? 'false' : 'true');
    if (wasOpen === 'true') await page.keyboard.press('Enter');
    assert.equal(await page.locator('[data-panel="text"]').getAttribute('aria-expanded'), 'true');
    await action(page, 'addText').focus(); await page.keyboard.press('Enter');
    await page.locator('[data-prop="text"]').fill('Teclado\nArte preservada'); await page.locator('[data-prop="text"]').blur();
    await page.locator('[data-prop="fontFamily"]').selectOption('Kalam');
    await action(page, 'bold').click(); await action(page, 'italic').click();
    await page.locator('[data-hex]').fill('#c723a8'); await page.locator('[data-hex]').blur();
    const before = (await documentFromStorage(page)).objects[0];
    assert.equal(before.text, 'Teclado\nArte preservada');
    assert.equal(before.font, 'Kalam'); assert.equal(before.color, '#c723a8');
    assert.equal(before.bold, true); assert.equal(before.italic, true);
    await action(page, 'duplicate').focus(); await page.keyboard.press('Control+d'); await idle(page);
    const duplicated = (await documentFromStorage(page)).objects;
    assert.equal(duplicated.length, 2); assert.notEqual(duplicated[0].id, duplicated[1].id);
    for (const property of ['text', 'font', 'color', 'fontSize', 'align', 'bold', 'italic', 'angle', 'width', 'height']) {
      assert.equal(duplicated[1][property], before[property], `Duplicate lost ${property}`);
    }
    await action(page, 'duplicate').focus(); await page.keyboard.press('ArrowRight');
    assert((await documentFromStorage(page)).objects[1].left > duplicated[1].left, 'Arrow key must move the selected object');
    await page.keyboard.press('Delete'); assert.equal((await documentFromStorage(page)).objects.length, 1);
    await page.keyboard.press('Control+z'); await idle(page); assert.equal((await documentFromStorage(page)).objects.length, 2);
    await page.keyboard.press('Control+y'); await idle(page); assert.equal((await documentFromStorage(page)).objects.length, 1, 'Ctrl+Y must redo the deletion');
    await page.keyboard.press('Control+z'); await idle(page); assert.equal((await documentFromStorage(page)).objects.length, 2);
    await page.keyboard.press('Control+Shift+z'); await idle(page); assert.equal((await documentFromStorage(page)).objects.length, 1);
    await page.keyboard.press('Escape');
    assert.equal(await page.locator('#editor-panel').isVisible(), false);
    assert(await page.locator('[data-panel="text"]').evaluate(node => node === document.activeElement), 'Closing tools must return focus');
    const targets = await page.locator('.pe button,.pe-back').evaluateAll(nodes => nodes.filter(node => {
      const rect = node.getBoundingClientRect(); return rect.width && rect.height && (rect.width < 44 || rect.height < 44);
    }).map(node => node.textContent.trim()));
    assert.deepEqual(targets, [], 'Visible controls must have a 44 × 44 px target');
    const colors = await action(page, 'review').evaluate(node => { const css = getComputedStyle(node); return { foreground: css.color, background: css.backgroundColor }; });
    const ratio = contrast(colors.foreground, colors.background); assert(ratio >= 4.5, 'Primary action contrast must meet AA');
    await page.reload({ waitUntil: 'networkidle' }); await idle(page);
    const restored = (await documentFromStorage(page)).objects[0];
    assert.deepEqual(restored, before, 'Reload must retain the original text and all typography');
    await page.locator('[data-panel="layers"]').click();
    const layer = page.locator('[data-layers] li'); assert.equal(await layer.count(), 1);
    await layer.locator('button').first().click();
    assert.equal(await page.locator('[data-prop="text"]').inputValue(), before.text, 'Restored canvas text must be selectable');
    assert.equal(await page.locator('[data-prop="fontFamily"]').inputValue(), 'Kalam');
    assert.equal(await page.locator('[data-hex]').inputValue(), '#c723a8');
    assert.equal(await action(page, 'bold').getAttribute('aria-pressed'), 'true');
    assert.equal(await action(page, 'italic').getAttribute('aria-pressed'), 'true');
    await page.screenshot({ path: path.join(evidence, `keyboard-${width}.png`), fullPage: true });
    results.push({ width, keyboard: true, focus: true, target: '44×44', primaryContrast: Number(ratio.toFixed(2)), typographyPreserved: true });
    await context.unrouteAll({ behavior: 'ignoreErrors' }); await context.close();
  }
} finally { await browser.close(); }
fs.writeFileSync(path.join(evidence, 'accessibility.json'), JSON.stringify(results, null, 2));
console.log(JSON.stringify(results, null, 2));
