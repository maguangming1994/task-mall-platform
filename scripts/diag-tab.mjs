import { chromium } from 'playwright';

const browser = await chromium.launch({ headless: true });
const page = await browser.newPage();
await page.goto('file:///C:/Users/Administrator/Desktop/trae/task-mall-platform/design/wuyou-home/circle-inside.html', { waitUntil: 'load' });
await page.waitForTimeout(300);

const checks = [];
const tabs = page.locator('.tabs .tab');

for (let i = 0; i < 4; i++) {
  const tab = tabs.nth(i);
  const label = await tab.textContent();
  const key = await tab.evaluate(e => e.dataset.tab);

  await tab.click();
  await page.waitForTimeout(150);

  const result = await page.evaluate((k) => {
    const activeTab = document.querySelector('.tabs .tab.active')?.dataset.tab;
    const activePanel = document.querySelector('.sheet .panel.active')?.dataset.panel;
    return { activeTab, activePanel, match: activeTab === activePanel && activeTab === k };
  }, key);

  checks.push({ label, key, ...result });
}

console.log('=== Tab 切换诊断 ===\n');
for (const c of checks) {
  console.log(`  ${c.label.padEnd(6)} [${c.key}] → tab=${c.activeTab} panel=${c.activePanel} ${c.match ? '✅' : '❌'}`);
}
console.log(`\n全通过：${checks.every(c => c.match) ? '✅ YES' : '❌ NO'}`);

await browser.close();
