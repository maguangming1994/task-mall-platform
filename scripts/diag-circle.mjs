import { chromium } from 'playwright';

const browser = await chromium.launch({ headless: true });
const page = await browser.newPage();
const msgs = [];
page.on('console', m => msgs.push(`[console:${m.type()}] ${m.text()}`));
page.on('pageerror', e => msgs.push(`[pageerror] ${e.message}`));

const url = 'file:///C:/Users/Administrator/Desktop/trae/task-mall-platform/design/wuyou-home/circle-inside.html';
await page.goto(url, { waitUntil: 'load' });
await page.waitForTimeout(300);

console.log('=== Console & Errors ===');
console.log(msgs.join('\n') || '(无)');

// 检查 tab 切换
const tabTask = page.locator('.tab').nth(1); // "任务" tab
console.log('\n=== 点击前 ===');
console.log('tab[0] active:', await page.locator('.tab').nth(0).evaluate(e => e.classList.contains('active')));
console.log('tab[1] active:', await tabTask.evaluate(e => e.classList.contains('active')));

await tabTask.click();
await page.waitForTimeout(200);

console.log('\n=== 点击后 ===');
console.log('tab[0] active:', await page.locator('.tab').nth(0).evaluate(e => e.classList.contains('active')));
console.log('tab[1] active:', await page.locator('.tab').nth(1).evaluate(e => e.classList.contains('active')));

// 再检查 JS 是否注册了事件
console.log('\n=== JS 函数检查 ===');
const protoHasInit = await page.evaluate(() => {
  const scripts = Array.from(document.scripts).map(s => s.src);
  return {
    scripts,
    tabCount: document.querySelectorAll('.tab').length,
    hasWuyou: !!window.__toast,
    scriptLoadsOK: scripts.some(s => s.includes('wuyou-proto')),
  };
});
console.log(JSON.stringify(protoHasInit, null, 2));

await browser.close();
