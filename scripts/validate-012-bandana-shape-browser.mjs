import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { launchBrowser, routeCanonicalNavigation, createEvidenceDirectory } from './lib/browser-helpers.mjs';

const base = process.env.PETSHOP_BASE_URL || 'http://localhost:8888';
const fixture = JSON.parse(fs.readFileSync('.local/012-browser-fixture.json', 'utf8').replace(/^\uFEFF/, ''));
const evidence = createEvidenceDirectory('012-bandana-m');
const browser = await launchBrowser();
const results = [];
const action = (page, name) => page.locator(`[data-action="${name}"]`);
const idle = page => page.waitForFunction(() => document.querySelector('[data-petshop-personalizer]').getAttribute('aria-busy') === 'false');
const field = (body, name) => body.match(new RegExp('name="' + name + '"\\r\\n\\r\\n([\\s\\S]*?)\\r\\n--'))?.[1];
try {
  for (const width of [390, 1440]) {
    const context = await browser.newContext({ viewport: { width, height: 900 } });
    const page = await context.newPage(); let finalize;
    if (new URL(base).hostname !== 'localhost') await routeCanonicalNavigation(page, base);
    page.on('request', request => { const body = request.postData(); if (body?.includes('petshop_personalization_draft')) finalize = body; });
    await page.goto(new URL(new URL(fixture.products.bandana.editor).pathname, base).href, { waitUntil: 'networkidle' }); await idle(page);
    const physical = await page.evaluate(() => { const p = window.petshopPersonalizerConfig.product; return [p.widthMm, p.heightMm, p.dpi, p.bleedMm]; });
    assert.deepEqual(physical, [274.7, 137.4, 150, 3], 'QA must represent the confirmed M with a 3 mm bleed');
    const mockupEdge = await page.evaluate(async () => {
      const image = new Image(); image.src = window.petshopPersonalizerConfig.product.mockupUrl; await image.decode();
      const c = document.createElement('canvas'); c.width = c.height = 720; const x = c.getContext('2d'); x.drawImage(image, 0, 0, 720, 720);
      return [224, 227].map(y => [...x.getImageData(360, y, 1, 1).data]);
    });
    assert.deepEqual(mockupEdge, [[250,250,248,255],[252,252,250,255]], 'QA mockup must align with its own 3 mm bleed, not the public sample with zero bleed');
    await page.locator('[data-panel="images"]').click();
    const png = await page.evaluate(() => { const c = document.createElement('canvas'); c.width = 1200; c.height = 600; const x = c.getContext('2d'); x.fillStyle = '#17676a'; x.fillRect(0, 0, c.width, c.height); return c.toDataURL().split(',')[1]; });
    await page.locator('[data-upload]').setInputFiles({ name: 'full-triangle.png', mimeType: 'image/png', buffer: Buffer.from(png, 'base64') }); await idle(page);
    await page.locator('[data-width]').fill('400'); await page.locator('[data-width]').blur(); await action(page, 'closePanel').click();
    await page.screenshot({ path: path.join(evidence, `editor-${width}.png`), fullPage: true });
    await action(page, 'review').click(); await idle(page);
    assert.equal(await page.locator('[data-review]').isVisible(), true, await page.locator('[data-status]').innerText());
    assert(finalize, 'Finalize must preserve the production artifact');
    const production = field(finalize, 'production'), pngBytes = Buffer.from(production.split(',')[1], 'base64');
    assert.equal(pngBytes.readUInt32BE(16), 1658); assert.equal(pngBytes.readUInt32BE(20), 847);
    const pixels = await page.evaluate(async data => {
      const image = new Image(); image.src = data; await image.decode();
      const c = document.createElement('canvas'); c.width = image.width; c.height = image.height; const x = c.getContext('2d'); x.drawImage(image, 0, 0);
      return [[.2,.2],[.8,.2],[.5,.8],[.1,.8],[.9,.8]].map(([px, py]) => [...x.getImageData(Math.round(px*c.width), Math.round(py*c.height), 1, 1).data]);
    }, production);
    for (const pixel of pixels.slice(0, 3)) assert.deepEqual(pixel, [23,103,106,255], 'Production must keep the filled top and central tip without mockup/guides');
    for (const pixel of pixels.slice(3)) assert.equal(pixel[3], 0, 'Lower corners must be transparent outside the triangle');
    fs.writeFileSync(path.join(evidence, `production-${width}.png`), pngBytes);
    await page.screenshot({ path: path.join(evidence, `review-${width}.png`), fullPage: true });
    results.push({ width, size: 'M', mm: '274.7×137.4', pixels: '1658×847', triangularAlpha: true });
    await context.unrouteAll({ behavior: 'ignoreErrors' }); await context.close();
  }
} finally { await browser.close(); }
fs.writeFileSync(path.join(evidence, 'browser-results.json'), JSON.stringify(results, null, 2));
console.log(JSON.stringify(results, null, 2));
