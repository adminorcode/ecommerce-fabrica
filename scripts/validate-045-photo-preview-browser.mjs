// Plan 045: review carousel with the buyer's art applied to product photos (criteria 4–9, 11 and 12).
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { launchBrowser, routeCanonicalNavigation, createEvidenceDirectory } from './lib/browser-helpers.mjs';

const base = process.env.PETSHOP_BASE_URL || 'http://localhost:8888';
const fixture = JSON.parse(fs.readFileSync('.local/045-photo-preview-fixture.json', 'utf8').replace(/^﻿/, ''));
const evidence = createEvidenceDirectory('045');
const browser = await launchBrowser();
const at = (url) => new URL(new URL(url).pathname + new URL(url).search, base).href;
const results = [];
const draftBodies = [];
const field = (body, name) => body.match(new RegExp('name="' + name + '"\\r\\n\\r\\n([\\s\\S]*?)\\r\\n--'))?.[1];
const idle = (page) => page.waitForFunction(() => document.querySelector('[data-petshop-personalizer]')?.getAttribute('aria-busy') === 'false');
const photoCount = (page) => page.locator('.pe-carousel__photo').count();

async function open(context, product, options = {}) {
  const page = await context.newPage();
  await routeCanonicalNavigation(page, base);
  if (options.abort) await page.route(`**${new URL(options.abort).pathname}`, (route) => route.abort());
  if (options.delay) await page.route(`**${new URL(options.delay).pathname}`, async (route) => { await new Promise((resolve) => setTimeout(resolve, 12000)); await route.fallback(); });
  if (options.withoutPhotos) {
    await page.addInitScript(() => {
      let value;
      Object.defineProperty(window, 'petshopPersonalizerConfig', { configurable: true, get: () => value, set: (config) => { config.product.photos = []; value = config; } });
    });
  }
  page.on('request', (request) => {
    const body = request.postDataBuffer()?.toString('latin1') || '';
    if (request.method() === 'POST' && /name="action"\r\n\r\npetshop_personalization_draft/.test(body)) draftBodies.push(body);
  });
  await page.goto(at(product.editor), { waitUntil: 'domcontentloaded' });
  await idle(page);
  return page;
}

async function compose(page) {
  if (await page.locator('[data-layers] li').count()) return;
  const button = page.locator('[data-panel="text"]');
  if (await button.getAttribute('aria-expanded') !== 'true') await button.click();
  await page.locator('[data-action="addText"]').click();
  await page.locator('[data-prop="text"]').fill('Luna 045');
  await page.locator('[data-prop="text"]').blur();
  await page.waitForFunction(() => /salvo/.test(document.querySelector('[data-session-status]')?.textContent || ''));
}

async function review(page) {
  await page.locator('[data-action="review"]').click();
  await page.locator('[data-review]').waitFor({ state: 'visible', timeout: 30000 });
  return Date.now();
}

const slideState = (page) => page.evaluate(() => {
  const slides = [...document.querySelectorAll('[data-carousel-viewport] [data-slide]')];
  return {
    total: slides.length,
    active: slides.findIndex((slide) => !slide.hidden),
    labels: slides.map((slide) => slide.getAttribute('aria-label')),
    images: slides.map((slide) => slide.querySelector('img[data-review-image]') ? 'flat' : slide.querySelector('canvas')?.getAttribute('aria-label') || 'loading'),
    status: document.querySelector('[data-carousel-status]').textContent.trim(),
    controlsHidden: document.querySelector('[data-carousel-controls]').hidden,
  };
});

// Pixels inside the piece never keep the original stripes; pixels clearly outside it are unchanged.
const composition = (page, slideIndex, photo) => page.evaluate(async ({ slideIndex, photo }) => {
  const canvas = document.querySelectorAll('[data-carousel-viewport] [data-slide]')[slideIndex].querySelector('canvas');
  const image = new Image(); image.crossOrigin = 'anonymous'; image.src = photo.url.replace(/^https?:\/\/[^/]+/, location.origin); await image.decode();
  const reference = document.createElement('canvas'); reference.width = canvas.width; reference.height = canvas.height;
  reference.getContext('2d').drawImage(image, 0, 0);
  const original = reference.getContext('2d').getImageData(0, 0, canvas.width, canvas.height).data;
  const result = canvas.getContext('2d').getImageData(0, 0, canvas.width, canvas.height).data;
  const t = photo.triangle; const v = [[t[0], t[1]], [t[2], t[3]], [t[4], t[5]]];
  const edge = (a, b, x, y) => ((b[0] - a[0]) * (y - a[1]) - (b[1] - a[1]) * (x - a[0])) / Math.hypot(b[0] - a[0], b[1] - a[1]);
  const orientation = Math.sign(edge(v[0], v[1], v[2][0], v[2][1]));
  let inside = 0, stripes = 0, outside = 0, changed = 0;
  for (let y = 0; y < canvas.height; y += 2) for (let x = 0; x < canvas.width; x += 2) {
    const d = Math.min(edge(v[0], v[1], x, y) * orientation, edge(v[1], v[2], x, y) * orientation, edge(v[2], v[0], x, y) * orientation);
    const i = (y * canvas.width + x) * 4, r = result[i], g = result[i + 1], b = result[i + 2];
    if (d > 4) { inside++; if ((r > 180 && g < 90 && b < 90) || (b > 180 && r < 90 && g < 90)) stripes++; }
    else if (d < -4) { outside++; if (r !== original[i] || g !== original[i + 1] || b !== original[i + 2] || result[i + 3] !== original[i + 3]) changed++; }
  }
  return { width: canvas.width, inside, stripes, outside, changed };
}, { slideIndex, photo });

try {
  // Criteria 4–7 and 9 at desktop width.
  const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  let page = await open(context, fixture.products.bandana);
  await compose(page);
  const shownAt = await review(page);
  await page.waitForFunction(() => document.querySelectorAll('.pe-carousel__photo').length === 2, null, { timeout: Math.max(1, 1000 - (Date.now() - shownAt)) });
  const elapsed = Date.now() - shownAt;
  assert(elapsed <= 1000, `Photo slides must be ready within 1 s (took ${elapsed} ms)`);
  let state = await slideState(page);
  assert.equal(state.total, 3, 'Flat preview + 2 valid photos');
  assert.deepEqual(state.images, ['flat', fixture.photos[0].alt, fixture.photos[1].alt], 'Slide order and alt text follow the panel');
  assert.equal(state.active, 0, 'The flat preview opens first');
  assert.equal(state.controlsHidden, false, 'Controls are shown with more than one slide');
  assert.deepEqual(state.labels, ['Prévia 1 de 3', 'Prévia 2 de 3', 'Prévia 3 de 3']);
  for (const [index, photo] of fixture.photos.entries()) {
    const check = await composition(page, index + 1, photo);
    assert(check.inside > 1000 && check.outside > 1000, 'Sampling must cover both regions');
    assert.equal(check.stripes, 0, `Photo ${index + 1}: no original stripe may show inside the cutout`);
    assert.equal(check.changed, 0, `Photo ${index + 1}: pixels outside the cutout must be unchanged`);
    results.push({ check: `composition-${index + 1}`, ...check });
  }
  await page.locator('[data-carousel-next]').click();
  state = await slideState(page); assert.equal(state.active, 1); assert.equal(state.status, 'Prévia 2 de 3');
  await page.locator('[data-carousel-viewport]').focus();
  await page.keyboard.press('ArrowRight'); state = await slideState(page); assert.equal(state.active, 2, 'ArrowRight moves forward');
  await page.keyboard.press('ArrowLeft'); state = await slideState(page); assert.equal(state.active, 1, 'ArrowLeft moves back');
  await page.locator('[data-carousel-prev]').click(); state = await slideState(page); assert.equal(state.active, 0);
  const box = await page.locator('[data-carousel-viewport]').boundingBox();
  await page.mouse.move(box.x + box.width * 0.7, box.y + box.height / 2); await page.mouse.down();
  await page.mouse.move(box.x + box.width * 0.2, box.y + box.height / 2, { steps: 5 }); await page.mouse.up();
  state = await slideState(page); assert.equal(state.active, 1, 'Swipe to the left shows the next slide');
  await page.locator('.pe-carousel__dot').nth(2).click(); state = await slideState(page);
  assert.equal(state.active, 2); assert.equal(state.status, 'Prévia 3 de 3');
  assert.equal(await page.locator('.pe-carousel__dot[aria-current="true"]').innerText(), '3');
  await page.screenshot({ path: path.join(evidence, 'carousel-1440.png'), fullPage: true });
  assert.equal(await page.locator('[data-action="cart"]').isEnabled(), true, 'Purchase continues from the review');

  // Criterion 9: production art and flat preview are the same with and without photos.
  const withPhotos = draftBodies.at(-1);
  await page.close();
  page = await open(context, fixture.products.bandana, { withoutPhotos: true });
  await review(page);
  state = await slideState(page);
  assert.equal(state.total, 1, 'Without photos the review keeps only the flat preview');
  const withoutPhotos = draftBodies.at(-1);
  assert.notEqual(withPhotos, withoutPhotos, 'Two draft requests must be captured');
  for (const name of ['production', 'preview', 'design']) {
    assert.equal(field(withoutPhotos, name), field(withPhotos, name), `${name} must not depend on preview photos`);
  }
  await page.close();
  await context.close();

  // Criterion 7: a slow photo keeps its final size reserved while it loads (fresh context: no HTTP cache).
  const slow = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  page = await open(slow, fixture.products.bandana, { delay: fixture.photos[0].url });
  await compose(page);
  await review(page);
  await page.locator('[data-carousel-next]').click();
  const loading = await page.locator('.pe-carousel__slide--loading').first().boundingBox();
  assert(loading, 'A loading slide must be visible while the photo loads');
  await page.waitForFunction(() => document.querySelectorAll('.pe-carousel__photo').length === 2, null, { timeout: 30000 });
  const loaded = await page.locator('.pe-carousel__photo').first().boundingBox();
  assert(Math.abs(loading.width - loaded.width) <= 1 && Math.abs(loading.height - loaded.height) <= 1, `Reserved ${loading.width}×${loading.height} must match ${loaded.width}×${loaded.height}`);
  await slow.close();

  // Criterion 11: a cutout that does not load drops only its slide.
  const failing = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  page = await open(failing, fixture.products.bandana, { abort: fixture.photos[1].cutoutUrl });
  await compose(page); await review(page);
  await page.waitForFunction(() => document.querySelectorAll('[data-carousel-viewport] [data-slide]').length === 2);
  state = await slideState(page);
  assert.deepEqual(state.images, ['flat', fixture.photos[0].alt]);
  assert.equal(state.status, 'Uma prévia em foto ficou indisponível.');
  assert.equal(await page.locator('[data-action="cart"]').isEnabled(), true, 'Purchase continues after a failed photo');
  await failing.close();

  // Criterion 8: a product without photos keeps today's review.
  const plain = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  page = await open(plain, fixture.products.adesivo);
  await compose(page); await review(page);
  state = await slideState(page);
  assert.equal(state.total, 1); assert.equal(state.controlsHidden, true);
  assert.equal(await page.locator('[data-carousel-viewport]').getAttribute('tabindex'), null, 'A single slide is not a focus stop');
  await plain.close();

  // Criterion 12: widths, no horizontal scroll, 44 × 44 controls with accessible names.
  for (const width of [390, 768, 1024, 1440]) {
    const sized = await browser.newContext({ viewport: { width, height: width < 768 ? 844 : 900 }, hasTouch: width < 768 });
    page = await open(sized, fixture.products.bandana);
    await compose(page); await review(page);
    await page.waitForFunction(() => document.querySelectorAll('.pe-carousel__photo').length === 2);
    await page.locator('[data-carousel-next]').click();
    const layout = await page.evaluate(() => ({
      overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
      controls: [...document.querySelectorAll('[data-carousel-controls] button')].map((button) => {
        const rect = button.getBoundingClientRect();
        return { name: button.getAttribute('aria-label') || button.textContent.trim(), width: rect.width, height: rect.height };
      }),
      photo: document.querySelector('[data-slide]:not([hidden]) canvas')?.getBoundingClientRect().width || 0,
    }));
    assert(layout.overflow <= 0, `${width}px: no horizontal page scroll (${layout.overflow}px)`);
    assert(layout.photo > 0, `${width}px: active photo slide is visible`);
    for (const control of layout.controls) {
      assert(control.name, `${width}px: every control has an accessible name`);
      assert(control.width >= 44 && control.height >= 44, `${width}px: ${control.name} is ${control.width}×${control.height}`);
    }
    await page.screenshot({ path: path.join(evidence, `carousel-${width}.png`), fullPage: true });
    results.push({ width, ...layout, controls: layout.controls.length });
    await sized.close();
  }
  fs.writeFileSync(path.join(evidence, 'report.json'), JSON.stringify({ ok: true, results }, null, 2));
  console.log('045 photo preview browser: ok');
} catch (error) {
  fs.writeFileSync(path.join(evidence, 'report.json'), JSON.stringify({ ok: false, error: String(error?.stack || error), results }, null, 2));
  throw error;
} finally {
  await browser.close();
}
