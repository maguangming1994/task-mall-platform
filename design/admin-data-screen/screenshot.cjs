const path = require('path');
const fs = require('fs');

const { chromium } = require(path.join(__dirname, '..', '在线UI-1', 'node_modules', 'playwright-core'));

const CHROME = 'C:\\Users\\Administrator\\AppData\\Local\\Temp\\browsers\\chrome\\win64-158.0.8127.88\\chrome-win64\\chrome.exe';

(async () => {
  const browser = await chromium.launch({ executablePath: CHROME, args: ['--no-sandbox'] });
  const page = await browser.newPage({ viewport: { width: 2020, height: 1200 }, deviceScaleFactor: 1 });
  await page.goto('file://' + path.join(__dirname, 'index.html').replace(/\\/g, '/'));
  await page.waitForTimeout(1200);

  const out = path.join(__dirname, 'screens');
  fs.mkdirSync(out, { recursive: true });

  await page.locator('.big-screen').screenshot({ path: path.join(out, '01-big-screen.png') });
  await page.locator('.admin-page').screenshot({ path: path.join(out, '02-admin-page.png') });
  await page.screenshot({ path: path.join(__dirname, 'preview-full.png'), fullPage: true });
  console.log('rendered');
  await browser.close();
})().catch((err) => {
  console.error(err);
  process.exit(1);
});