import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { launchBrowser, routeCanonicalNavigation, createEvidenceDirectory } from './lib/browser-helpers.mjs';

const base = process.env.PETSHOP_BASE_URL || 'http://localhost:8888';
const fixture = JSON.parse(fs.readFileSync('.local/012-browser-fixture.json', 'utf8').replace(/^\uFEFF/, ''));
const evidence = createEvidenceDirectory('012-v2');
const browser = await launchBrowser();
const widths = (process.env.PETSHOP_012_WIDTHS || '1440,1024,768,390').split(',').map(Number);
const results = [];
const contexts = [];
let lastPage;
const at = (url) => new URL(new URL(url).pathname + new URL(url).search, base).href;
const action = (page, key) => page.locator(`[data-action="${key}"]`);
const idle = (page) => page.waitForFunction(() => document.querySelector('[data-petshop-personalizer]')?.getAttribute('aria-busy') === 'false');
const change = async (page, selector, value) => { await page.locator(selector).fill(value); await page.locator(selector).blur(); };
const panel = async (page, name) => { const button = page.locator(`[data-panel="${name}"]`); if (await button.getAttribute('aria-expanded') !== 'true') await button.click(); };
const layers = (page) => page.locator('[data-layers] li');
const waitSaved = (page) => page.waitForFunction(() => /salvo/.test(document.querySelector('[data-session-status]')?.textContent));
const bodies = new Map();
const checkoutResponses = [];
function field(body, name) { return body.match(new RegExp('name="' + name + '"\\r\\n\\r\\n([\\s\\S]*?)\\r\\n--'))?.[1]; }
async function login(page) {
  await page.goto(`${base}/minha-conta/`, { waitUntil: 'networkidle' });
  await page.locator('#username').fill(fixture.customer.login);
  await page.locator('#password').fill(fixture.customer.password);
  await page.locator('button[name="login"]').click();
  await page.waitForLoadState('networkidle');
  assert(await page.locator('.woocommerce-MyAccount-navigation').count(), 'Customer login failed');
  let response = await page.request.get(`${base}/wp-json/wc/store/v1/cart`);
  let cart = await response.json();
  for (const item of cart.items) {
    assert(Object.values(fixture.products).some(product=>Object.values(product.packs).includes(item.id)), 'QA account contains unrelated cart data');
    response = await page.request.post(`${base}/wp-json/wc/store/v1/cart/remove-item`,{headers:{Nonce:response.headers().nonce},data:{key:item.key}});
    assert(response.ok(), 'Could not reset previous QA cart');
  }
  assert.equal((await (await page.request.get(`${base}/wp-json/wc/store/v1/cart`)).json()).items.length,0,'QA cart must start empty');
}
async function compose(page, product, rich) {
  const legacy=await page.request.get(at(product.legacy),{maxRedirects:0});assert.equal(legacy.status(),302);
  await page.goto(at(product.legacy).split('?')[0], { waitUntil: 'networkidle' });
  assert.equal(await page.locator('form.cart').count(),0,'Required customization must not offer a competing direct-buy form');
  await page.locator('[data-petshop-personalize-open]').click();await idle(page);
  const incompatible = await page.evaluate(async () => {
    const config=window.petshopPersonalizerConfig;
    const response=await fetch(config.ajaxUrl,{method:'POST',body:new URLSearchParams({action:config.draftAction,nonce:config.nonce,design:JSON.stringify({schema:3,objects:[]})})}); return response.status;
  });
  assert.equal(incompatible,400,'Unsupported schemas must never be silently converted');
  assert.equal(new URL(page.url()).pathname, new URL(product.editor).pathname, 'Legacy entry must redirect to the dedicated editor');
  assert.equal(await page.locator('.petshop-institutional-footer, header.ct-header').count(), 0, 'No commercial header/footer in editor');
  await panel(page, 'text');
  for (const value of ['Luna\nMeu pet', 'Feito com carinho', '2026']) {
    await action(page, 'addText').click(); await change(page, '[data-prop="text"]', value);
  }
  if (rich) {
    await page.locator('[data-prop="fontFamily"]').selectOption('Kalam');
    await action(page, 'bold').click(); await action(page, 'italic').click();
    await change(page, '[data-hex]', '#c723a8'); await change(page, '[data-prop="angle"]', '17');
  }
  const imageData = await page.evaluate(() => [1600,1200].map((size,i) => {
    const c = document.createElement('canvas'); c.width = size; c.height = 1200;
    const x = c.getContext('2d'); x.fillStyle = i ? '#e9b85c' : '#74b4a0'; x.fillRect(0,0,c.width,c.height);
    x.fillStyle = '#ffffff'; x.fillRect(80,80,240,240); return c.toDataURL('image/png').split(',')[1];
  }));
  await panel(page, 'images');
  await page.locator('[data-upload]').setInputFiles(imageData.map((data,i) => ({ name: `qa-image-${i + 1}.png`, mimeType: 'image/png', buffer: Buffer.from(data,'base64') })));
  await idle(page); await panel(page, 'layers');
  await layers(page).nth(0).locator('button').first().waitFor();
  assert.equal(await layers(page).count(), 5, 'Three texts + two images must coexist');
  await layers(page).nth(0).locator('button').first().click();
  await change(page, '[data-width]', '280');
  assert.match(await page.locator('[data-warnings]').innerText(), /resolu/i, 'Quality must follow the occupied physical size');
  await change(page, '[data-width]', '10');
  assert(!/resolu/i.test(await page.locator('[data-warnings]').innerText()), 'Quality warning must disappear when sufficient');
  await action(page,'undo').click(); await idle(page); assert.equal(await action(page,'redo').isEnabled(), true, 'Undo must preserve redo');
  await action(page,'redo').click(); await idle(page);
  await layers(page).nth(0).locator('button').first().click();
  await action(page,'lock').click(); assert.equal(await action(page,'remove').isDisabled(), true, 'Locked object cannot be deleted');
  await action(page,'lock').click();
  await action(page,'duplicate').click(); await idle(page); assert.equal(await layers(page).count(),6);
  await action(page,'remove').click(); assert.equal(await layers(page).count(),5);
  await action(page,'undo').click(); await idle(page); assert.equal(await layers(page).count(),6);
  await action(page,'redo').click(); await idle(page); assert.equal(await layers(page).count(),5);
  await layers(page).nth(0).locator('button').first().click(); await action(page,'backward').click(); await action(page,'forward').click();
  await waitSaved(page); await page.reload({ waitUntil: 'networkidle' }); await idle(page);
  assert.match(await page.locator('[data-session-status]').innerText(), /restaurado/i);
  await panel(page,'layers'); assert.equal(await layers(page).count(),5, 'Reload must restore every object and image');
  await action(page,'closePanel').click();
  await action(page,'zoomIn').click(); assert.match(await page.locator('[data-zoom]').innerText(), /120/);
  await action(page,'pan').click();
  const canvas = await page.locator('canvas.upper-canvas').boundingBox();
  await page.mouse.move(canvas.x + canvas.width / 2, canvas.y + canvas.height / 2); await page.mouse.down(); await page.mouse.move(canvas.x + canvas.width / 2 + 20, canvas.y + canvas.height / 2 + 20); await page.mouse.up();
  if(page.viewportSize().width===390) {
    const cdp=await page.context().newCDPSession(page),x=canvas.x+canvas.width/2,y=canvas.y+canvas.height/2;
    await cdp.send('Input.dispatchTouchEvent',{type:'touchStart',touchPoints:[{x,y}]});
    await cdp.send('Input.dispatchTouchEvent',{type:'touchMove',touchPoints:[{x:x+12,y:y+12}]});
    await cdp.send('Input.dispatchTouchEvent',{type:'touchEnd',touchPoints:[]});
    await cdp.send('Input.dispatchTouchEvent',{type:'touchStart',touchPoints:[{x:x-20,y},{x:x+20,y}]});
    await cdp.send('Input.dispatchTouchEvent',{type:'touchMove',touchPoints:[{x:x-25,y},{x:x+25,y}]});
    await cdp.send('Input.dispatchTouchEvent',{type:'touchEnd',touchPoints:[]}); await cdp.detach();
    assert(await page.locator('canvas.lower-canvas').evaluate(n=>{const pixels=n.getContext('2d').getImageData(0,0,n.width,n.height).data;return pixels.some((v,i)=>i%4===3&&v>0);}), 'Touch pan/pinch must preserve a finite rendered viewport');
  }
  await action(page,'pan').click();
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
  assert(overflow <= 1, `Horizontal overflow: ${overflow}`);
  const badTargets = await page.locator('.pe-tools button,.pe-primary').evaluateAll(nodes=>nodes.filter(n=>!n.hidden && n.getBoundingClientRect().height < 44).length);
  assert.equal(badTargets,0,'Main touch targets must be >=44px');
  await page.screenshot({ path: path.join(evidence, `editor-${page.viewportSize().width}-${product.id}.png`), fullPage: true });
}
async function reviewAndAdd(page, product, networkFailure=false) {
  let aborted = false;
  let releaseUpload, blockedUpload;
  const uploadBlocked=new Promise(resolve=>{blockedUpload=resolve;});
  const release=new Promise(resolve=>{releaseUpload=resolve;});
  let held=false;
  if (networkFailure) await page.route('**/wp-admin/admin-ajax.php', async route => {
    if(!held && (route.request().postData() || '').includes('petshop_personalization_upload')) { held=true; blockedUpload(); await release; }
    if (!aborted && (route.request().postData() || '').includes('petshop_personalization_draft')) { aborted = true; return route.abort('failed'); }
    return route.fallback();
  });
  await action(page,'review').click();
  if(networkFailure) {
    await uploadBlocked;
    assert(await page.locator('[data-layers] button').evaluateAll(nodes=>nodes.every(n=>n.disabled)),'Layers must remain disabled during finalize');
    const zoom=await page.locator('[data-zoom]').innerText();
    await page.locator('[data-layers] li button').last().dispatchEvent('click');
    await page.locator('canvas.upper-canvas').dispatchEvent('wheel',{ctrlKey:true,deltaY:-200});
    assert.equal(await page.locator('[data-zoom]').innerText(),zoom,'Gestures must not alter viewport while artifacts are generated');
    releaseUpload();
  }
  await idle(page);
  if (networkFailure) {
    assert(aborted); assert.equal(await page.locator('[data-review]').isVisible(),false,'Network failure must preserve editing');
    assert.match(await page.locator('[data-status]').innerText(), /mantida|concluir/i);
    await action(page,'review').click(); await idle(page);
  }
  assert.equal(await page.locator('[data-review]').isVisible(),true, await page.locator('[data-status]').innerText());
  const body = bodies.get(product.id); assert(body,'Finalize request was not observed');
  const design = JSON.parse(field(body,'design')); assert.equal(design.schema,2); assert.equal(design.objects.length,5);
  assert.equal(design.objects.filter(o=>o.type==='image').length,2); assert(design.objects.some(o=>o.text==='Luna\nMeu pet'));
  assert(design.objects.every(o=>!o.locked),'Freeze must reject synthetic layer changes during finalize');
  const png = Buffer.from(field(body,'production').split(',')[1],'base64');
  const expected = product.id === fixture.products.bandana.id ? [1658,847] : [1181,1181];
  assert.equal(png.readUInt32BE(16),expected[0]); assert.equal(png.readUInt32BE(20),expected[1]);
  await action(page,'edit').click(); await panel(page,'layers');
  const textRow = page.locator('[data-layers] li').filter({ hasText: '2026' }); await textRow.locator('button').first().click();
  await change(page,'[data-prop="text"]','Versão final'); await action(page,'review').click(); await idle(page);
  const updated = JSON.parse(field(bodies.get(product.id),'design')); assert(updated.objects.some(o=>o.text==='Versão final')); assert(!updated.objects.some(o=>o.text==='2026'));
  await page.screenshot({ path: path.join(evidence, `review-${page.viewportSize().width}-${product.id}.png`), fullPage: true });
  // Packs: 2 × "10 unidades" (R$ 1,00 each in QA). The size note is required before the cart.
  await page.locator('[data-pack]').selectOption(String(product.packs['10']));
  await page.locator('[data-quantity]').fill('2'); await page.locator('[data-quantity]').dispatchEvent('input');
  assert.match(await page.locator('[data-review-pack]').innerText(),/10 unidades/); assert.match(await page.locator('[data-review-total]').innerText(),/2,00/);
  await page.locator('[data-observation]').fill('');
  await action(page,'cart').click(); assert(await page.locator('[data-observation-error]').isVisible(),'Missing size note must block the cart');
  assert(!/\/carrinho\//.test(page.url()),'Cart must not open without the size note');
  await page.locator('[data-observation]').fill('QA 012: 5 P e 5 M');
  const navigation=page.waitForURL(url=>/\/carrinho\/?$/.test(url.pathname),{waitUntil:'domcontentloaded',timeout:30000}).then(()=>true,()=>false);
  await action(page,'cart').dblclick({timeout:5000}).catch(error=>{if(!/\/carrinho\//.test(page.url())) throw error;});
  if(!await navigation) throw new Error('Cart navigation failed: ' + (await page.locator('[data-status]').allTextContents()).join(' '));
  const cart = await (await page.request.get(`${base}/wp-json/wc/store/v1/cart`)).json();
  const lines = cart.items.filter(item=>item.id===product.packs['10']);
  if(lines.length!==1) console.error('QA cart lines:',lines.map(item=>({key:item.key,extensions:item.extensions})));
  assert.equal(lines.length,1,'Double click must not duplicate the cart line'); assert.equal(lines[0].quantity,2);
  assert(lines[0].images.some(image=>image.src.includes('personalizations/')),'Blocks must use the private personalization preview');
  return cart;
}
async function checkout(page, authenticated) {
  await page.goto(`${base}/finalizar-compra/`, { waitUntil: 'networkidle' });
  await page.locator('#shipping-first_name').waitFor({state:'attached'});
  const shippingGroup=page.getByRole('group',{name:'Endereço de entrega',exact:true});
  if(!await page.locator('#shipping-first_name').isVisible()) {
    await shippingGroup.getByRole('button',{name:/Editar/}).click();
  }
  await page.locator('#shipping-first_name').waitFor({state:'visible'});
  const values = { 'shipping-first_name':'Teste', 'shipping-last_name':'Editor', 'shipping-postcode':'01310930', 'shipping-address_1':'Avenida Paulista', 'shipping-petshop-number':'100', 'shipping-petshop-neighborhood':'Bela Vista', 'shipping-city':'São Paulo', 'shipping-phone':'11999999999' };
  if (await page.locator('#email').count()) await page.locator('#email').fill(authenticated ? 'qa012-editor@example.invalid' : 'qa012-guest@example.invalid');
  for (const [id,value] of Object.entries(values)) if (await page.locator(`#${id}`).count()) await page.locator(`#${id}`).fill(value);
  await page.locator('#shipping-state').selectOption('SP');
  const person = page.locator('select[id*="person-type"]'); if(await person.count()) await person.selectOption('PF');
  const document = page.locator('input[id*="petshop-document"]'); if(await document.count()) await document.fill('52998224725');
  await page.locator('input[type="radio"][value="cheque"]').check();
  await page.waitForFunction(() => {
    const checkout=wp.data.select('wc/store/checkout'),cart=wp.data.select('wc/store/cart');
    const ready=checkout.isIdle() && !checkout.isCalculating() && !cart.isCustomerDataUpdating() && !cart.isAddressFieldsForShippingRatesUpdating() && !cart.isShippingRateBeingSelected();
    if(!ready) { window.__qa012ReadySince=0; return false; }
    window.__qa012ReadySince=window.__qa012ReadySince || Date.now(); return Date.now()-window.__qa012ReadySince>750;
  });
  await page.getByRole('button',{name:'Finalizar pedido',exact:true}).click();
  try { await page.waitForURL(/order-received|pedido-recebido/, { waitUntil:'domcontentloaded', timeout: 45000 }); }
  catch(error) {
    console.error('Checkout state:',await page.evaluate(()=>({status:wp.data.select('wc/store/checkout').getCheckoutStatus(),hasError:wp.data.select('wc/store/checkout').hasError(),validation:wp.data.select('wc/store/validation').getValidationErrors()})));
    throw error;
  }
  // WordPress background updates can return a transient 503 after the order
  // already exists. Retry only its GET page, never the checkout POST.
  for(let attempt=0;attempt<3 && !await page.locator('main').count();attempt++) {
    if(!/scheduled maintenance/.test(await page.locator('body').innerText())) break;
    await page.waitForTimeout(2000);await page.reload({waitUntil:'networkidle'});
  }
  assert.equal(await page.locator('.petshop-personalization-order-item img').count(),2,'Both purchased arts must have confirmation previews');
  for(const image of await page.locator('.petshop-personalization-order-item img').all()) {
    assert((await page.request.get(await image.getAttribute('src'))).ok(), 'Buyer confirmation preview must be authorized');
  }
  assert.match(await page.locator('main').innerText(),/Versão final/,'Order confirmation must preserve the edited design summary');
  await page.screenshot({path:path.join(evidence,`order-${authenticated?'customer':'guest'}.png`),fullPage:true});
  return Number(page.url().match(/(?:order-received|pedido-recebido)\/(\d+)/)?.[1]);
}
async function recoveryChecks(page,product) {
  await page.goto(at(product.editor),{waitUntil:'networkidle'});await idle(page);await panel(page,'text');await action(page,'addText').click();await waitSaved(page);
  await page.evaluate(()=>{window.__qa012Put=IDBObjectStore.prototype.put;IDBObjectStore.prototype.put=function(){throw new DOMException('QA quota','QuotaExceededError');};});
  await change(page,'[data-prop="text"]','Edição com storage indisponível');
  await page.waitForFunction(()=>/guardar/.test(document.querySelector('[data-session-status]').textContent));
  assert(await page.evaluate(()=>{const event=new Event('beforeunload',{cancelable:true});window.dispatchEvent(event);return event.defaultPrevented;}),'Unsaved changes must retain navigation protection after storage failure');
  await page.evaluate(()=>{IDBObjectStore.prototype.put=window.__qa012Put;delete window.__qa012Put;});
  await change(page,'[data-prop="text"]','Edição salva');await waitSaved(page);
  assert.equal(await page.evaluate(()=>{const event=new Event('beforeunload',{cancelable:true});window.dispatchEvent(event);return event.defaultPrevented;}),false);
  await page.evaluate(()=>new Promise((resolve,reject)=>{const req=indexedDB.open('petshop-editor-session',1);req.onsuccess=()=>{const db=req.result,tx=db.transaction('drafts','readwrite'),store=tx.objectStore('drafts'),cursor=store.openCursor();cursor.onsuccess=()=>{if(cursor.result){const value=cursor.result.value;value.expires=Date.now()-1;cursor.result.update(value);cursor.result.continue();}};tx.oncomplete=()=>{db.close();resolve();};tx.onerror=reject;};}));
  await page.reload({waitUntil:'networkidle'});await idle(page);assert.match(await page.locator('[data-session-status]').innerText(),/expirou/);assert.equal(await layers(page).count(),0);
  assert.equal((await page.request.get(`${base}/personalize/editor/999999999/`)).status(),404,'Unavailable products must not open a usable editor');
}
try {
  for (const width of widths) {
    const context = await browser.newContext({ viewport:{width,height:1000}, hasTouch:width===390 }); contexts.push(context); const page = await context.newPage(); lastPage = page;
    const errors=[]; page.on('pageerror',error=>errors.push({message:error.message,stack:error.stack}));
    page.on('request',request=>{ const body=request.postData(); if(body?.includes('petshop_personalization_draft')) { const id=Number(field(body,'product_id')); bodies.set(id,body); } });
    page.on('response',async response=>{ if(response.url().includes('/wc/store/v1/checkout')) { const data=await response.json().catch(()=>({})); checkoutResponses.push({status:response.status(),code:data.code,message:data.message}); } });
    if (new URL(base).hostname !== 'localhost') await routeCanonicalNavigation(page,base);
    const authenticated = width===390; if(authenticated) await login(page);
    await compose(page, fixture.products.bandana, true);
    let cart = await reviewAndAdd(page,fixture.products.bandana,width===1440);
    assert.equal(cart.items.length,1);
    if(width===1440 || width===390) {
      await compose(page,fixture.products.adesivo,false); cart=await reviewAndAdd(page,fixture.products.adesivo);
      assert.equal(cart.items.length,2,'Different product arts must remain separate');
      const order=await checkout(page,authenticated); results.push({width,authenticated,order,objects:5});
      results[results.length-1].arts = await page.locator('img[src*="personalizations/"]').evaluateAll(nodes=>[...new Set(nodes.map(n=>n.src.match(/personalizations\/([^/]+)\/preview/)?.[1]).filter(Boolean))]);
      assert.equal(results[results.length-1].arts.length,2,'Two distinct art references are required');
      if(authenticated) {
        await page.goto(`${base}/minha-conta/view-order/${order}/`,{waitUntil:'networkidle'});
        assert.match(await page.locator('main').innerText(),/Versão final/,'My Account must retain the final design');
        assert.equal(await page.locator('.petshop-personalization-order-item img').count(),2,'My Account must retain both previews');
        for(const image of await page.locator('.petshop-personalization-order-item img').all()) assert((await page.request.get(await image.getAttribute('src'))).ok());
      }
    } else { results.push({width,objects:5}); if(width===768) await recoveryChecks(page,fixture.products.bandana); }
    // Same pre-existing payment telemetry classification as gate 041. Keep the
    // source stack: an identical error from our editor must still fail.
    const sdkErrors=errors.filter(({message,stack=''})=>/^(crypto.randomUUID is not a function|Melidata client load timed out)$/.test(message)
      && /woocommerce-mercadopago\/assets\/js\/melidata\/melidata-client\.min\.js|http2\.mlstatic\.com\/storage\/v1\/plugins\/melidata\/woocommerce\.min\.js/.test(stack)
      && !/petshop-core|petshop-theme/.test(stack));
    assert.deepEqual(errors.filter(error=>!sdkErrors.includes(error)),[],'No own or unknown browser exceptions');
    results[results.length-1].paymentTelemetryErrors=sdkErrors;
    await context.unrouteAll({behavior:'ignoreErrors'}); await context.close(); lastPage = null;
  }
  if(results.some(result=>result.order)) {
    const context=await browser.newContext({viewport:{width:1440,height:1000}});contexts.push(context);const page=await context.newPage();lastPage=page;
    if(new URL(base).hostname!=='localhost') await routeCanonicalNavigation(page,base);
    await page.goto(`${base}/wp-login.php`,{waitUntil:'networkidle'});
    await page.locator('#user_login').fill(fixture.operator.login);await page.locator('#user_pass').fill(fixture.operator.password);await page.locator('#wp-submit').click();await page.waitForLoadState('networkidle');
    const purchase=results.find(result=>result.order);assert.equal(purchase.arts.length,2,'Operator gate requires both purchased arts');const art=purchase.arts[0];
    await page.goto(`${base}/wp-admin/admin.php?page=petshop-personalizations&view=${art}`,{waitUntil:'networkidle'});
    assert.equal(await page.locator('a[href*="/files/original"]').count(),2,'Operator must see every original');
    for(const link of await page.locator('a[href*="/files/"]').all()) assert((await page.request.get(await link.getAttribute('href'))).ok(),'Protected operator download must work');
    const zipLink=await page.locator('a[href*="/package"]').getAttribute('href');const zip=await page.request.get(zipLink);assert(zip.ok());
    assert((await zip.body()).includes(Buffer.from('design.json')),'Order ZIP must include the editable document');
    await page.screenshot({path:path.join(evidence,'operator.png'),fullPage:true});await context.unrouteAll({behavior:'ignoreErrors'});await context.close();lastPage=null;
  }
} catch (error) {
  if(lastPage && !lastPage.isClosed()) { await lastPage.screenshot({path:path.join(evidence,'failure.png'),fullPage:true}).catch(()=>{}); console.error('Failure location:',lastPage.url(), await lastPage.locator('.wc-block-components-validation-error,.wc-block-components-notice-banner').allTextContents(), checkoutResponses, await lastPage.locator('input:invalid').evaluateAll(nodes=>nodes.map(n=>({id:n.id,message:n.validationMessage})))); }
  throw error;
} finally { await Promise.all(contexts.map(context=>context.unrouteAll({behavior:'ignoreErrors'}).catch(()=>{}))); await browser.close(); fs.writeFileSync(path.join(evidence,'results.json'),JSON.stringify(results,null,2)); }
console.log(JSON.stringify({results,evidence},null,2));
