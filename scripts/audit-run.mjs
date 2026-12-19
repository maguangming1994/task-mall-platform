/**
 * Playwright screenshot script — plain Node.js + chromium
 * 使用：cd 临时目录 → npm i playwright → node audit-run.mjs
 */
import { chromium } from 'playwright';
import fs from 'node:fs';
import path from 'node:path';

const BASE_URL = 'http://localhost:5173';
const OUT_DIR = 'C:\\Users\\Administrator\\Desktop\\trae\\task-mall-platform\\design\\audit\\screenshots';

const PAGES = [
  { n: '01-core-home',            h: '#/pages/index/index' },
  { n: '02-core-discover',        h: '#/pages/discover/index' },
  { n: '03-core-tasks-hall',      h: '#/pages/tasks/index' },
  { n: '04-core-task-detail',     h: '#/pages/task-detail/index' },
  { n: '05-core-product-detail',  h: '#/pages/product-detail/index' },
  { n: '06-flow-cart',            h: '#/pages/cart/index' },
  { n: '07-flow-checkout',        h: '#/pages/checkout/index' },
  { n: '08-flow-orders',          h: '#/pages/orders/index' },
  { n: '09-flow-order-detail',    h: '#/pages/order-detail/index' },
  { n: '10-soc-community',        h: '#/pages/community/index' },
  { n: '11-soc-circles',          h: '#/pages/circles/index' },
  { n: '12-soc-circles-detail',   h: '#/pages/circles-detail/index' },
  { n: '13-soc-community-detail', h: '#/pages/community-detail/index' },
  { n: '14-me-account',           h: '#/pages/account/index' },
  { n: '15-me-assets',            h: '#/pages/assets/index' },
  { n: '16-me-addresses',         h: '#/pages/addresses/index' },
  { n: '17-me-wallet-recharge',   h: '#/pages/wallet-recharge/index' },
  { n: '18-me-withdraw',          h: '#/pages/withdraw/index' },
  { n: '19-me-login',             h: '#/pages/login/index' },
  { n: '20-feat-second-hand',     h: '#/pages/second-hand/index' },
  { n: '21-feat-carpool',         h: '#/pages/carpool/index' },
  { n: '22-feat-push-center',     h: '#/pages/push-center/index' },
  { n: '23-feat-check-in',        h: '#/pages/check-in/index' },
  { n: '24-feat-search',          h: '#/pages/search/index' },
  { n: '25-feat-coupon-center',   h: '#/pages/coupon-center/index' },
];

fs.mkdirSync(OUT_DIR, { recursive: true });

const browser = await chromium.launch({ headless: true });
const ctx = await browser.newContext({
  viewport: { width: 390, height: 844 },
  deviceScaleFactor: 2,
  userAgent: 'Mozilla/5.0 (iPhone; CPU iPhone OS 16_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/16.0 Mobile/15E148 Safari/604.1',
});

const report = [];
let ok = 0, warn = 0, fail = 0;

for (const p of PAGES) {
  const page = await ctx.newPage();
  const url = `${BASE_URL}/${p.h}`;
  const fp = path.join(OUT_DIR, `${p.n}.png`);

  process.stdout.write(`📸 ${p.n.padEnd(24)} `);
  try {
    const resp = await page.goto(url, { waitUntil: 'networkidle', timeout: 15000 });
    if (!resp?.ok()) process.stdout.write(`⚠️${resp?.status() ?? 'TO'} `);

    await page.waitForTimeout(900);

    // 关弹窗
    const dismiss = async (sel) => {
      try { const l = page.locator(sel).first(); if (await l.isVisible({timeout:300}).catch(()=>false)) await l.click({timeout:1000}).catch(()=>{}); } catch {}
    };
    await dismiss('[class*="school"] [class*="close"]');
    await dismiss('[class*="welcome"] [class*="close"]');
    await dismiss('[class*="welcome"] [class*="skip"]');
    await dismiss('.modal-mask');
    await page.keyboard.press('Escape').catch(()=>{});
    await page.waitForTimeout(400);

    await page.screenshot({ path: fp, fullPage: true });

    const diag = await page.evaluate(() => {
      const t = document.body?.innerText || '';
      const kws = ['加载失败', 'request:fail', '404', '正在准备中', '暂时没有', '服务不存在'];
      const hits = kws.filter(k => t.includes(k));
      const cs = getComputedStyle(document.documentElement);
      const brand = cs.getPropertyValue('--tm-brand-600').trim()
        || cs.getPropertyValue('--tm-theme-brand').trim()
        || cs.getPropertyValue('--primary').trim()
        || '未检测到';
      return { hits, brand, h: document.body?.scrollHeight || 0 };
    });

    if (diag.hits.length) { warn++; process.stdout.write(`🟡 [${diag.hits.join(',')}] `); }
    else { ok++; process.stdout.write('✅ '); }
    process.stdout.write(`🎨${diag.brand}\n`);

    report.push({ name: p.n, url, status: diag.hits.length ? 'WARN' : 'OK', brand: diag.brand, height: diag.h, hits: diag.hits });
  } catch (err) {
    fail++;
    process.stdout.write(`❌ ${err.message}\n`);
    report.push({ name: p.n, url, status: 'FAIL', error: err.message });
  } finally {
    await page.close().catch(() => {});
  }
}

await browser.close();

// 写 JSON 报告
const reportPath = path.join(OUT_DIR, '_report.json');
fs.writeFileSync(reportPath, JSON.stringify({ generatedAt: new Date().toISOString(), ok, warn, fail, pages: report }, null, 2));
console.log(`\n📊 统计 OK:${ok}  WARN:${warn}  FAIL:${fail}`);
console.log(`📄 报告: ${reportPath}`);
console.log(`🖼️  截图: ${OUT_DIR}`);
