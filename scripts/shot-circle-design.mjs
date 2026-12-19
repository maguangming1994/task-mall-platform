import { chromium } from 'playwright';
import fs from 'node:fs';
import path from 'node:path';

const ROOT = 'C:\\Users\\Administrator\\Desktop\\trae\\task-mall-platform\\design\\wuyou-home';
const OUT_DIR = 'C:\\Users\\Administrator\\Desktop\\trae\\task-mall-platform\\design\\audit\\circle-design';

fs.mkdirSync(OUT_DIR, { recursive: true });
try { for (const f of fs.readdirSync(OUT_DIR)) fs.unlinkSync(path.join(OUT_DIR, f)); } catch {}

const pages = [
  'circle-inside.html',
  'circle-tasks.html',
  'circle-posts.html',
  'circle-members.html',
  'circle.html',
  'circles-detail.html',
];

const browser = await chromium.launch({ headless: true });
console.log('🎨 圈模块原型截图：\n');

for (const f of pages) {
  const url = `file:///${path.join(ROOT, f).replace(/\\/g, '/')}`;
  const name = f.replace('.html', '.png');
  const out = path.join(OUT_DIR, name);
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 });
  try {
    await page.goto(url, { waitUntil: 'load', timeout: 10000 });
    await page.waitForTimeout(500);
    await page.screenshot({ path: out, fullPage: true });
    console.log(`  ✅ ${name}`);
  } catch (e) { console.log(`  ❌ ${f}: ${e.message}`); }
  await page.close();
}
await browser.close();
console.log(`\n📁 ${OUT_DIR}`);
