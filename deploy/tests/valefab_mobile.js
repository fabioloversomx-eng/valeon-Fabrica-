// Prueba "como un cliente" de valefab.mx en teléfonos simulados.
// Toca la pantalla como una persona (sin clics por código) y falla si un botón
// no se ve o está tapado. Recorre: datos a mano, foto del recibo, PDF → WhatsApp.
// Uso: php -S 127.0.0.1:8099 -t deploy/valefab_site  &&  node deploy/tests/valefab_mobile.js
const { chromium, devices } = require('playwright');
const fs = require('fs');
const BASE = process.env.VF_URL || 'http://127.0.0.1:8099/index.html';
const OUT = process.env.VF_OUT || 'vf-test-shots';
fs.mkdirSync(OUT, { recursive: true });

const PHONES = ['iPhone SE', 'iPhone 13', 'Pixel 7', 'Desktop Chrome'];
const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', 'base64');

async function visibleAndFree(page, loc, what) {
  await loc.waitFor({ state: 'visible', timeout: 15000 });
  let r;
  for (let i = 0; i < 6; i++) { // una persona espera ~2 s a que la página se acomode
  r = await loc.evaluate(el => {
    const b = el.getBoundingClientRect();
    const x = b.left + b.width / 2, y = b.top + b.height / 2;
    const inView = b.top >= 0 && b.bottom <= innerHeight + 1 && b.left >= 0 && b.right <= innerWidth + 1;
    const top = document.elementFromPoint(x, y);
    return { inView, free: !!top && (top === el || el.contains(top)), b: [Math.round(b.top), Math.round(b.bottom)], vh: innerHeight };
  });
  if (r.inView && r.free) break;
  await page.waitForTimeout(400);
  }
  if (!r.inView || !r.free) throw new Error(`${what}: no se ve completo o está tapado (top/bottom ${r.b}, pantalla ${r.vh})`);
}
async function tap(page, loc, what) { await visibleAndFree(page, loc, what); if (page.context()._vfTouch) await loc.tap(); else await loc.click(); }

async function start(browser, phone) {
  const ctx = await browser.newContext({ ...devices[phone] });
  ctx._vfTouch = !!devices[phone].hasTouch;
  const page = await ctx.newPage();
  const errs = [];
  page.on('pageerror', e => errs.push(e.message));
  // Nunca mandar leads de prueba a n8n ni medir en Google
  await page.route(/n8n\.cloud|googletagmanager|google-analytics|facebook/, r => r.fulfill({ status: 200, body: '{}' }));
  await page.goto(BASE, { waitUntil: 'domcontentloaded' });
  await tap(page, page.locator('#enter'), 'Botón Entrar');
  await tap(page, page.getByRole('button', { name: /Quiero mi cotización/ }), 'Botón Quiero mi cotización');
  await page.locator('#card').waitFor({ state: 'visible' });
  return { ctx, page, errs };
}
async function dejaWhatsApp(page, what, nombre = true) {
  if (nombre) { await tap(page, page.locator('#tnom'), `Campo nombre (${what})`); await page.keyboard.type('Juan Prueba'); }
  await tap(page, page.locator('#tel'), `Campo WhatsApp (${what})`);
  await page.keyboard.type('9840000000');
  await tap(page, page.locator('#telok'), `Botón Continuar (${what})`);
}
// Desde el 27/12 (Fabio): el precio NO se ve en pantalla; se pide el WhatsApp y se manda por ahí
async function expectQuote(page, what) {
  await page.locator('#enviada').waitFor({ state: 'visible', timeout: 15000 });
  if (await page.locator('#quote').isVisible()) throw new Error(`${what}: se ve la cotización en pantalla`);
  const t = await page.locator('#enviada').innerText();
  if (!/VF-\d+-\d+/.test(t) || !/9840000000/.test(t)) throw new Error(`${what}: falta el aviso de envío por WhatsApp`);
}

const FLOWS = {
  async manual(page) {
    await tap(page, page.locator('#manBtn'), 'Botón escribir mis datos');
    await tap(page, page.locator('#kwh'), 'Campo kWh');
    await page.keyboard.type('611');
    await tap(page, page.locator('#calc'), 'Botón Ver mi cotización (datos a mano)');
    await dejaWhatsApp(page, 'datos a mano');
    await expectQuote(page, 'Datos a mano');
  },
  async foto(page) {
    await page.locator('#file').setInputFiles({ name: 'recibo.png', mimeType: 'image/png', buffer: PNG });
    await tap(page, page.locator('#kwh'), 'Campo kWh (foto)');
    await page.keyboard.type('1500');
    await tap(page, page.locator('#calc'), 'Botón Ver mi cotización (foto)');
    await dejaWhatsApp(page, 'foto');
    await expectQuote(page, 'Foto');
  },
  async pdf(page) {
    // La lectura del PDF de CFE se simula; desde aquí todo es con toques
    await page.evaluate(() => pedirTel({ kwhMax: 1500, pago: 3000, nombre: 'JUAN PRUEBA', tarifa: '1C' }));
    await tap(page, page.locator('#tel'), 'Campo WhatsApp');
    await page.keyboard.type('9840000000');
    await tap(page, page.locator('#telok'), 'Botón Ver mi cotización (PDF)');
    await expectQuote(page, 'PDF');
  },
};

(async () => {
  const browser = await chromium.launch();
  const fails = [];
  for (const phone of PHONES) for (const [name, run] of Object.entries(FLOWS)) {
    const tag = `${phone.replace(/\s/g, '')}_${name}`;
    let s;
    try {
      s = await start(browser, phone);
      await run(s.page);
      if (s.errs.length) throw new Error('Errores JS: ' + s.errs.join(' | '));
      console.log('OK   ', tag);
    } catch (e) {
      fails.push(`${tag}: ${e.message}`);
      console.log('FALLA', tag, '-', e.message);
    } finally {
      if (s) { await s.page.screenshot({ path: `${OUT}/${tag}.png` }).catch(() => {}); await s.ctx.close(); }
    }
  }
  await browser.close();
  if (fails.length) { console.log('\n' + fails.length + ' recorrido(s) fallaron'); process.exit(1); }
  console.log('\nTodos los recorridos llegan a la cotización enviada por WhatsApp.');
})();
