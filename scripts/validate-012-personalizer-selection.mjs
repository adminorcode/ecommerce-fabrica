import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { launchBrowser, routeCanonicalNavigation, createEvidenceDirectory } from './lib/browser-helpers.mjs';

const base = process.env.PETSHOP_BASE_URL || 'http://localhost:8888';
const fixture = JSON.parse(fs.readFileSync('.local/012-browser-fixture.json', 'utf8').replace(/^\uFEFF/, ''));
const evidence = createEvidenceDirectory('012-selection');
const browser = await launchBrowser();
const results = [];
const action = (page, name) => page.locator(`[data-action="${name}"]`);
const idle = page => page.waitForFunction(() => document.querySelector('[data-petshop-personalizer]').getAttribute('aria-busy') === 'false');
try {
  for (const width of [390, 768, 1024, 1440]) {
    const context = await browser.newContext({ viewport: { width, height: 900 }, hasTouch: width === 390 });
    const page = await context.newPage();
    if (new URL(base).hostname !== 'localhost') await routeCanonicalNavigation(page, base);
    await page.goto(new URL(new URL(fixture.products.bandana.editor).pathname, base).href, { waitUntil: 'networkidle' });
    await idle(page);
    assert.equal(await page.locator('#editor-panel').isVisible(), false, 'Tools must start collapsed');
    await page.locator('[data-panel="images"]').click();
    const png = await page.evaluate(() => { const c = document.createElement('canvas'); c.width = c.height = 400; const x = c.getContext('2d'); x.fillStyle = '#17676a'; x.fillRect(0, 0, 400, 400); return c.toDataURL().split(',')[1]; });
    await page.locator('[data-upload]').setInputFiles({ name: 'selection.png', mimeType: 'image/png', buffer: Buffer.from(png, 'base64') });
    await idle(page); await action(page, 'closePanel').click(); await action(page, 'zoomIn').click();
    const canvas = page.locator('canvas.upper-canvas');
    const before = await canvas.boundingBox(), zoom = await page.locator('[data-zoom]').innerText();
    const deselect = () => page.mouse.click(before.x + 10, before.y + before.height - 10);
    const select = () => page.mouse.click(before.x + before.width / 2, before.y + before.height / 2);
    for (let repeat = 0; repeat < 2; repeat++) {
      await deselect(); assert.equal(await action(page, 'editSelection').isVisible(), false, 'Empty canvas must clear contextual action');
      await select();
      assert.equal(await page.locator('#editor-panel').isVisible(), false, 'Selecting an image must never reopen the full panel');
      assert.equal(await action(page, 'editSelection').isVisible(), true, 'Selected image needs a compact editing action');
      assert.equal(await page.locator('[data-zoom]').innerText(), zoom, 'Selection must preserve zoom');
      const after = await canvas.boundingBox();
      for (const key of ['x', 'y', 'width', 'height']) assert(Math.abs(after[key] - before[key]) <= 1, `Selection changed canvas ${key}`);
      if (!repeat) {
        await action(page, 'editSelection').click();
        assert.equal(await page.locator('[data-panel="images"]').getAttribute('aria-expanded'), 'true');
        assert.equal(await page.locator('[data-properties]').isVisible(), true);
        await page.locator('[data-prop="angle"]').fill('17'); await page.locator('[data-prop="angle"]').blur();
        await action(page, 'closePanel').click();
      }
    }
    await page.screenshot({ path: path.join(evidence, `selection-${width}.png`), fullPage: true });
    await action(page, 'editSelection').click();
    assert.equal(await page.locator('[data-prop="angle"]').inputValue(), '17', 'Closing and selecting again must preserve properties');
    assert(await page.locator('[data-width]').inputValue(), 'Image properties must remain editable');
    results.push({ width, panelStaysClosed: true, canvasStable: true, zoomPreserved: true, explicitEditing: true });
    await context.unrouteAll({ behavior: 'ignoreErrors' }); await context.close();
  }
} finally { await browser.close(); }
fs.writeFileSync(path.join(evidence, 'results.json'), JSON.stringify(results, null, 2));
console.log(JSON.stringify(results, null, 2));
