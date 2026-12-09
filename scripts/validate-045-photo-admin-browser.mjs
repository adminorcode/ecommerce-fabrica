// Plan 045: "Fotos de prévia" panel in wp-admin (criteria 1, 2, 3 and 10).
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { launchBrowser, routeCanonicalNavigation, createEvidenceDirectory } from './lib/browser-helpers.mjs';

const base = process.env.PETSHOP_BASE_URL || 'http://localhost:8888';
const fixture = JSON.parse(fs.readFileSync('.local/045-photo-preview-fixture.json', 'utf8').replace(/^﻿/, ''));
const evidence = createEvidenceDirectory('045-admin');
const at = (url) => new URL(new URL(url).pathname + new URL(url).search, base).href;
const browser = await launchBrowser();
const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
const page = await context.newPage();
await routeCanonicalNavigation(page, base);
const [first, second] = fixture.photos;
const stored = async () => JSON.parse(await page.locator('[data-preview-photos-input]').inputValue());
const item = (index) => page.locator(`[data-preview-photo="${index}"]`);

async function openPanel() {
  await page.goto(at(fixture.products.admin.edit), { waitUntil: 'domcontentloaded' });
  await page.locator('li.petshop_personalization_options a').click();
  await page.locator('[data-preview-photos-add]').waitFor({ state: 'visible' });
}

async function choose(button, attachmentId) {
  await button.click();
  const modal = page.locator('.media-modal:visible');
  await modal.waitFor();
  const browse = modal.locator('#menu-item-browse');
  if (await browse.isVisible()) await browse.click();
  await modal.locator('#media-search-input').fill('Teste 045');
  const attachment = modal.locator(`li.attachment[data-id="${attachmentId}"]`);
  await attachment.waitFor({ timeout: 15000 });
  await attachment.click();
  await modal.locator('.media-button-select').click();
  await modal.waitFor({ state: 'hidden' });
}

async function mark(index, points) {
  const stage = item(index).locator('[data-preview-stage]');
  await stage.locator('img').first().evaluate((image) => image.decode());
  await stage.scrollIntoViewIfNeeded();
  const box = await stage.boundingBox();
  for (const [x, y] of points) {
    await page.mouse.click(box.x + box.width * x / 100, box.y + box.height * y / 100);
  }
  assert.equal(await item(index).locator('[data-preview-point]').count(), 3, 'Three numbered points are shown');
  return box;
}

const close = (a, b, tolerance = 0.6) => a.every((point, i) => Math.abs(point[0] - b[i][0]) <= tolerance && Math.abs(point[1] - b[i][1]) <= tolerance);
const twoDecimals = (points) => points.every((point) => point.every((value) => Math.round(value * 100) === value * 100));

try {
  await page.goto(`${base}/wp-login.php`, { waitUntil: 'domcontentloaded' });
  await page.locator('#user_login').fill(fixture.admin.login);
  await page.locator('#user_pass').fill(fixture.admin.password);
  await page.locator('#wp-submit').click();
  await page.waitForURL(/wp-admin/);
  await openPanel();
  assert.equal(await page.locator('[data-preview-photo]').count(), 0, 'Admin QA product starts without photos');

  // Criterion 1: photo, cutout over the photo and 3 clicks.
  await page.locator('[data-preview-photos-add]').click();
  await choose(item(0).locator('[data-preview-select-photo]'), first.photoId);
  assert.match(await item(0).locator('[data-preview-hint]').innerText(), /recorte/i, 'The hint asks for the cutout');
  await choose(item(0).locator('[data-preview-select-cutout]'), first.cutoutId);
  assert.equal(await item(0).locator('[data-preview-cutout]').count(), 1, 'The cutout is drawn over the photo');
  assert.match(await item(0).locator('[data-preview-hint]').innerText(), /superior esquerda/i);
  const box = await mark(0, first.points);

  // Criterion 2: drag a point; percentages with 2 decimals.
  const marker = item(0).locator('[data-preview-point="1"]');
  const markerBox = await marker.boundingBox();
  await page.mouse.move(markerBox.x + markerBox.width / 2, markerBox.y + markerBox.height / 2);
  await page.mouse.down();
  await page.mouse.move(markerBox.x + markerBox.width / 2 - box.width * 0.05, markerBox.y + markerBox.height / 2, { steps: 4 });
  await page.mouse.up();
  let value = await stored();
  assert(Math.abs(value[0].points[0][0] - (first.points[0][0] - 5)) < 0.8, `Dragging moves point 1 (${value[0].points[0][0]})`);
  const dragged = value[0].points;

  await page.locator('[data-preview-photos-add]').click();
  await choose(item(1).locator('[data-preview-select-photo]'), second.photoId);
  await choose(item(1).locator('[data-preview-select-cutout]'), second.cutoutId);
  await mark(1, second.points);

  // Criterion 3: an invalid item (cutout without transparency, no points) is reported and kept out.
  await page.locator('[data-preview-photos-add]').click();
  await choose(item(2).locator('[data-preview-select-photo]'), first.photoId);
  await choose(item(2).locator('[data-preview-select-cutout]'), fixture.opaqueCutoutId);

  // Order: move photo 2 up.
  await item(1).locator('[data-preview-move="up"]').click();
  value = await stored();
  assert.deepEqual(value.map((entry) => entry.photoId), [second.photoId, first.photoId, first.photoId]);
  await page.screenshot({ path: path.join(evidence, 'panel-before-save.png'), fullPage: true });

  await Promise.all([page.waitForURL(/message=/), page.locator('#publish').click()]);
  await openPanel();
  value = await stored();
  assert.deepEqual(value.map((entry) => [entry.photoId, entry.cutoutId]), [[second.photoId, second.cutoutId], [first.photoId, first.cutoutId], [first.photoId, fixture.opaqueCutoutId]], 'Order is saved');
  assert(close(value[0].points, second.points) && close(value[1].points, dragged, 0.01), 'Points are saved as percentages');
  assert(twoDecimals(value[0].points) && twoDecimals(value[1].points), 'Points keep 2 decimals');
  const notice = await page.locator('[data-petshop-preview-notice]').innerText();
  assert.match(notice, /Foto 3: o recorte da peça precisa ser PNG com fundo transparente\./);
  assert.match(notice, /Foto 3: marque os 3 pontos da peça\./);
  assert.doesNotMatch(notice, /Foto [12]:/, 'Valid items have no warning');

  // Criterion 10: replace a photo; points and order are preserved.
  const before = value;
  await choose(item(0).locator('[data-preview-select-photo]'), first.photoId);
  await item(2).locator('[data-preview-remove]').click();
  await Promise.all([page.waitForURL(/message=/), page.locator('#publish').click()]);
  await openPanel();
  value = await stored();
  assert.equal(value.length, 2, 'Removed item is gone');
  assert.equal(value[0].photoId, first.photoId, 'Replaced photo is saved');
  assert.deepEqual(value[0].points, before[0].points, 'Replacing the photo keeps its points');
  assert.deepEqual(value[1], before[1], 'Other item is untouched');
  assert.equal(await page.locator('[data-petshop-preview-notice]').count(), 0, 'No warning once every item is valid');

  // Criterion 10: the slide uses the alt text edited in the Media Library.
  const alt = 'Pet de teste 045 com texto alternativo editado';
  await page.goto(at(`${base}/wp-admin/post.php?post=${first.photoId}&action=edit`), { waitUntil: 'domcontentloaded' });
  await page.locator('#attachment_alt').fill(alt);
  await Promise.all([page.waitForURL(/message=/), page.locator('#publish').click()]);
  await page.goto(at(fixture.products.admin.editor), { waitUntil: 'networkidle' });
  await page.waitForFunction(() => document.querySelector('[data-petshop-personalizer]')?.getAttribute('aria-busy') === 'false');
  await page.locator('[data-panel="text"]').click();
  await page.locator('[data-action="addText"]').click();
  await page.locator('[data-prop="text"]').fill('Alt 045');
  await page.locator('[data-prop="text"]').blur();
  await page.locator('[data-action="review"]').click();
  await page.waitForFunction(() => document.querySelectorAll('.pe-carousel__photo').length === 2, null, { timeout: 30000 });
  const labels = await page.locator('.pe-carousel__photo').evaluateAll((nodes) => nodes.map((node) => node.getAttribute('aria-label')));
  assert.deepEqual(labels, [alt, alt], 'Both slides use photo 1 and its edited alt text');
  fs.writeFileSync(path.join(evidence, 'report.json'), JSON.stringify({ ok: true, stored: value }, null, 2));
  console.log('045 photo preview admin: ok');
} catch (error) {
  await page.screenshot({ path: path.join(evidence, 'failure.png'), fullPage: true }).catch(() => {});
  fs.writeFileSync(path.join(evidence, 'report.json'), JSON.stringify({ ok: false, error: String(error?.stack || error) }, null, 2));
  throw error;
} finally {
  await browser.close();
}
