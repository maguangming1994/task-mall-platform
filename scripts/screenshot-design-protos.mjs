/**
 * 渲染 A 设计稿原型的截图脚本
 * 跑在临时目录，node run-design-protos.mjs
 */
import { chromium } from 'playwright';
import fs from 'node:fs';
import path from 'node:path';

const DESIGN_ROOT = 'C:\\Users\\Administrator\\Desktop\\trae\\task-mall-platform\\design\\wuyou-home';
const OUT_DIR = 'C:\\Users\\Administrator\\Desktop\\trae\\task-mall-platform\\design\\audit\\design-protos';

fs.mkdirSync(OUT_DIR, { recursive: true });

// 清空旧截图
try { for (const f of fs.readdirSync(OUT_DIR)) fs.unlinkSync(path.join(OUT_DIR, f)); } catch {}

// 设计稿原型 ↔ 代码页面 映射
const Pairs = [
  { design: 'index.html',           name: 'A-design-home' },
  { design: 'tasks.html',           name: 'A-design-tasks-hall' },
  { design: 'task-detail.html',     name: 'A-design-task-detail' },
  { design: 'product-detail.html',  name: 'A-design-product-detail' },
  { design: 'discover.html',        name: 'A-design-discover' },
  { design: 'community.html',       name: 'A-design-community' },
  { design: 'circles.html',         name: 'A-design-circles' },
  { design: 'orders.html',          name: 'A-design-orders' },
  { design: 'checkout.html',        name: 'A-design-checkout' },
  { design: 'profile.html',         name: 'A-design-account' },
];

const browser = await chromium.launch({ headless: true });

console.log('🎨 设计稿原型截图（wuyou-home）：\n');

for (const p of Pairs) {
  const file = path.join(DESIGN_ROOT, p.design);
  const url = `file:///${file.replace(/\\/g, '/')}`;
  const out = path.join(OUT_DIR, `${p.name}.png`);

  const page = await browser.newPage({
    viewport: { width: 390, height: 844 },
    deviceScaleFactor: 2,
  });

  try {
    await page.goto(url, { waitUntil: 'load', timeout: 10000 });
    await page.waitForTimeout(500);
    await page.screenshot({ path: out, fullPage: true });
    console.log(`  ✅ ${p.name}.png`);
  } catch (err) {
    console.log(`  ❌ ${p.name}: ${err.message}`);
  }
  await page.close();
}

await browser.close();
console.log(`\n📁 输出目录: ${OUT_DIR}`);
