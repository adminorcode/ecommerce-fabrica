// Plan 046: product gallery opens full screen on click (criteria 1–10).
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { launchBrowser, routeCanonicalNavigation, createEvidenceDirectory } from './lib/browser-helpers.mjs';

const base = process.env.PETSHOP_BASE_URL || 'http://localhost:8888';
const samples = JSON.parse(fs.readFileSync('.local/046-lightbox-samples.json', 'utf8').replace(/^﻿/, ''));
const evidence = createEvidenceDirectory('046');
const at = (url) => new URL(new URL(url).pathname + new URL(url).search, base).href;
const pathOf = (url) => decodeURIComponent(new URL(url, base).pathname);
const widths = [390, 768, 1024, 1440];
const results = [];

const TRIGGER = '.woocommerce-product-gallery__trigger';
const MAIN = '.woocommerce-product-gallery .flexy-items .ct-media-container, .woocommerce-product-gallery > .ct-media-container, .woocommerce-product-gallery .ct-product-gallery-container > .ct-media-container';

const isOpen = (page) => page.evaluate(() => document.querySelector('.pswp')?.classList.contains('pswp--open') === true);
const waitOpen = (page) => page.waitForFunction(() => document.querySelector('.pswp')?.classList.contains('pswp--open'), null, { timeout: 5000 });
const waitClosed = (page) => page.waitForFunction(() => !document.querySelector('.pswp')?.classList.contains('pswp--open'), null, { timeout: 5000 });
const counter = (page) => page.locator('.pswp__counter').innerText();
const currentSrc = (page) => page.evaluate(() => {
  const items = [...document.querySelectorAll('.pswp__item')];
  const center = items.find((item) => {
    const box = item.getBoundingClientRect();
    return box.left >= -1 && box.left < window.innerWidth / 2;
  }) || items[1];
  return center?.querySelector('.pswp__img:not(.pswp__img--placeholder)')?.getAttribute('src') || '';
});

async function open(context, url) {
  const page = await context.newPage();
  await routeCanonicalNavigation(page, base);
  // One reload absorbs a transient slow response from the local stack; a second miss fails.
  for (let attempt = 1; ; attempt++) {
    try {
      await page.goto(at(url), { waitUntil: 'load', timeout: 45000 });
      await page.locator('.woocommerce-product-gallery').first().waitFor({ state: 'visible', timeout: 20000 });
      return page;
    } catch (error) {
      if (attempt >= 2) {
        await page.screenshot({ path: path.join(evidence, `fail-open-${Date.now()}.png`) }).catch(() => {});
        throw error;
      }
      console.log(`046: recarregando ${url} após ${error.name}`);
    }
  }
}

async function clickMain(page) {
  const media = page.locator(MAIN).first();
  await media.scrollIntoViewIfNeeded();
  const box = await media.boundingBox();
  assert.ok(box, 'Foto principal da galeria ausente');
  await page.mouse.click(box.x + box.width * 0.35, box.y + box.height * 0.6);
}

async function close(page, how) {
  if (how === 'button') await page.locator('.pswp__button--close').click();
  else if (how === 'outside') {
    const viewport = page.viewportSize();
    await page.mouse.click(viewport.width / 2, viewport.height - 8);
  } else await page.keyboard.press('Escape');
  try {
    await waitClosed(page);
  } catch (error) {
    const file = path.join(evidence, `fail-close-${how}-${Date.now()}.png`);
    await page.screenshot({ path: file });
    const state = await page.evaluate(() => ({ cls: document.querySelector('.pswp').className, active: document.activeElement?.className }));
    throw new Error(`Tela cheia não fechou por ${how}: ${JSON.stringify(state)} (${file})`);
  }
}

async function assertControls(page, width, multi) {
  const layout = await page.evaluate(() => {
    const pswp = document.querySelector('.pswp').getBoundingClientRect();
    const visible = (el) => { const s = getComputedStyle(el); const b = el.getBoundingClientRect(); return s.display !== 'none' && s.visibility !== 'hidden' && s.opacity !== '0' && b.width > 0; };
    return {
      pswp: { w: pswp.width, h: pswp.height },
      viewport: { w: window.innerWidth, h: window.innerHeight },
      overflow: document.documentElement.scrollWidth - window.innerWidth,
      buttons: [...document.querySelectorAll('.pswp__button--close, .pswp__button--arrow--left, .pswp__button--arrow--right')]
        .filter(visible).map((el) => ({ name: el.getAttribute('title') || el.getAttribute('aria-label') || '', w: el.getBoundingClientRect().width, h: el.getBoundingClientRect().height, cls: el.className })),
    };
  });
  assert.ok(layout.pswp.w >= layout.viewport.w - 1 && layout.pswp.h >= layout.viewport.h - 1, `${width}px: tela cheia deve ocupar a janela`);
  assert.ok(layout.overflow <= 1, `${width}px: rolagem horizontal ${layout.overflow}px`);
  for (const button of layout.buttons) {
    assert.ok(button.name, `${width}px: controle sem nome acessível (${button.cls})`);
    assert.ok(button.w >= 44 && button.h >= 44, `${width}px: controle ${button.name} menor que 44 px (${button.w}x${button.h})`);
  }
  const arrows = layout.buttons.filter((button) => /arrow/.test(button.cls)).length;
  assert.equal(arrows, multi ? 2 : 0, `${width}px: setas ${multi ? 'ausentes' : 'visíveis com uma foto'}`);
}

const browser = await launchBrowser();
try {
  for (const width of widths) {
    const context = await browser.newContext({ viewport: { width, height: width < 768 ? 844 : 900 }, hasTouch: width < 768 });
    const report = { width };

    // Criteria 1, 3, 4, 5, 10: gallery product.
    let page = await open(context, samples.gallery.url);
    const scrollBefore = await page.evaluate(() => window.scrollY);
    await clickMain(page);
    await waitOpen(page);
    const scrollOpen = await page.evaluate(() => window.scrollY);
    assert.equal(await counter(page), `1 / ${samples.gallery.images.length}`, `${width}px: contador inicial`);
    assert.equal(pathOf(await currentSrc(page)), pathOf(samples.gallery.images[0]), `${width}px: deve abrir o arquivo original da primeira foto`);
    await assertControls(page, width, true);
    await page.screenshot({ path: path.join(evidence, `${width}-gallery-open.png`) });
    await page.keyboard.press('ArrowRight');
    await page.waitForFunction((total) => document.querySelector('.pswp__counter')?.textContent.trim() === `2 / ${total}`, samples.gallery.images.length);
    await page.waitForTimeout(400);
    assert.equal(pathOf(await currentSrc(page)), pathOf(samples.gallery.images[1]), `${width}px: seta deve levar à segunda foto, na ordem da galeria`);
    await page.locator('.pswp__button--arrow--left').click();
    await page.waitForFunction(() => document.querySelector('.pswp__counter')?.textContent.trim().startsWith('1 /'));
    await close(page, 'escape');
    assert.equal(await page.evaluate(() => window.scrollY), scrollOpen, `${width}px: rolagem deve voltar à posição`);
    report.scroll = { before: scrollBefore, open: scrollOpen };

    await clickMain(page);
    await waitOpen(page);
    await close(page, 'button');
    await clickMain(page);
    await waitOpen(page);
    await close(page, 'outside');

    // Criterion 2: trigger name, size and keyboard (Enter and Space).
    const trigger = page.locator(TRIGGER);
    assert.equal(await trigger.getAttribute('aria-label'), 'Ampliar imagem', `${width}px: nome acessível do gatilho`);
    const triggerBox = await trigger.boundingBox();
    assert.ok(triggerBox.width >= 44 && triggerBox.height >= 44, `${width}px: gatilho menor que 44 px`);
    for (const key of ['Enter', 'Space']) {
      await trigger.focus();
      await page.keyboard.press(key);
      await waitOpen(page);
      await close(page, 'escape');
    }

    // Criterion 9: wishlist stays on top, works and does not open the lightbox.
    const wishlist = page.locator('.petshop-wishlist-single .petshop-wishlist-toggle');
    if (await wishlist.count()) {
      await page.evaluate(() => window.scrollTo(0, 0));
      await page.waitForTimeout(200);
      const box = await wishlist.boundingBox();
      const triggerBox = await trigger.boundingBox();
      const onTop = await page.evaluate(({ x, y }) => {
        const el = document.elementFromPoint(x, y);
        return el?.closest('.petshop-wishlist-toggle') ? true : (el ? el.outerHTML.slice(0, 120) : 'nada');
      }, { x: box.x + box.width / 2, y: box.y + box.height / 2 });
      assert.equal(onTop, true, `${width}px: favoritar encoberto no centro`);
      const overlap = !(triggerBox.y >= box.y + box.height || box.y >= triggerBox.y + triggerBox.height || triggerBox.x >= box.x + box.width || box.x >= triggerBox.x + triggerBox.width);
      assert.ok(!overlap, `${width}px: gatilho e favoritar se sobrepõem`);
      const pressed = await wishlist.getAttribute('aria-pressed');
      await wishlist.click();
      await page.waitForFunction((before) => document.querySelector('.petshop-wishlist-single .petshop-wishlist-toggle')?.getAttribute('aria-pressed') !== before, pressed, { timeout: 5000 });
      assert.equal(await isOpen(page), false, `${width}px: favoritar não pode abrir a tela cheia`);
      await wishlist.click();
      await page.waitForFunction((before) => document.querySelector('.petshop-wishlist-single .petshop-wishlist-toggle')?.getAttribute('aria-pressed') === before, pressed, { timeout: 5000 });
      report.wishlist = true;
    }

    // Drag on the carousel must not open the lightbox.
    const media = await page.locator(MAIN).first().boundingBox();
    await page.mouse.move(media.x + media.width * 0.7, media.y + media.height / 2);
    await page.mouse.down();
    await page.mouse.move(media.x + media.width * 0.3, media.y + media.height / 2, { steps: 8 });
    await page.mouse.up();
    await page.waitForTimeout(500);
    assert.equal(await isOpen(page), false, `${width}px: arrastar o carrossel não pode abrir a tela cheia`);
    await page.close();

    // Criterion 6: one photo, no arrows.
    page = await open(context, samples.single.url);
    await clickMain(page);
    await waitOpen(page);
    assert.equal(pathOf(await currentSrc(page)), pathOf(samples.single.images[0]), `${width}px: produto com uma foto`);
    await assertControls(page, width, false);
    await close(page, 'escape');
    await page.close();

    // Criterion 7: placeholder product has no trigger and does not open.
    page = await open(context, samples.placeholder.url);
    assert.equal(await page.locator(TRIGGER).count(), 0, `${width}px: placeholder não pode ter gatilho`);
    const placeholder = page.locator('.woocommerce-product-gallery img').first();
    await placeholder.click({ force: true });
    await page.waitForTimeout(800);
    assert.equal(await isOpen(page), false, `${width}px: placeholder não pode abrir a tela cheia`);
    await page.close();

    // Criterion 8: variation image.
    page = await open(context, samples.variable.url);
    for (const [name, value] of Object.entries(samples.variable.attributes)) {
      await page.locator(`select[name="${name}"]`).selectOption(value);
    }
    const variationPath = pathOf(samples.variable.variationImage);
    await page.waitForFunction((target) => [...document.querySelectorAll('.woocommerce-product-gallery .ct-media-container')]
      .some((el) => decodeURIComponent(new URL(el.dataset.src || el.getAttribute('href') || 'about:blank', location.href).pathname) === target), variationPath, { timeout: 10000 });
    await page.waitForTimeout(300);
    await clickMain(page);
    await waitOpen(page);
    assert.equal(pathOf(await currentSrc(page)), variationPath, `${width}px: tela cheia deve mostrar a imagem da variação`);
    await page.screenshot({ path: path.join(evidence, `${width}-variation-open.png`) });
    await close(page, 'escape');
    await page.close();

    await context.close();
    results.push({ ...report, passed: true });
    console.log(`046 ${width}px ok`);
  }
} finally {
  fs.writeFileSync(path.join(evidence, 'report.json'), JSON.stringify({ samples, results }, null, 2));
  await browser.close();
}

console.log('Gate browser 046 aprovado.');
