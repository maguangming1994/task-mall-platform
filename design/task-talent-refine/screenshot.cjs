const path = require('path');
const fs = require('fs');

const { chromium } = require(path.join(__dirname, '..', '在线UI-1', 'node_modules', 'playwright-core'));

const CHROME = 'C:\\Users\\Administrator\\AppData\\Local\\Temp\\browsers\\chrome\\win64-158.0.8127.88\\chrome-win64\\chrome.exe';

(async () => {
  const browser = await chromium.launch({ executablePath: CHROME, args: ['--no-sandbox'] });
  const page = await browser.newPage({ viewport: { width: 1340, height: 1000 }, deviceScaleFactor: 1 });
  await page.goto('file://' + path.join(__dirname, 'index.html').replace(/\\/g, '/'));
  await page.waitForTimeout(1500);

  const out = path.join(__dirname, 'screens');
  fs.mkdirSync(out, { recursive: true });

  const frames = await page.locator('.frame').all();
  for (let i = 0; i < frames.length; i++) {
    const cap = await frames[i].locator('.frame-cap b').innerText();
    const slug = cap.split('·')[0].trim().replace(/[^\w-]/g, '');
    const name = String(i + 1).padStart(2, '0') + '-' + slug + '.png';
    await frames[i].screenshot({ path: path.join(out, name) });
    console.log('saved', name);
  }

  await page.screenshot({ path: path.join(__dirname, 'preview-full.png'), fullPage: true });
  console.log('frames:', frames.length);
  await browser.close();
})().catch((err) => {
  console.error(err);
  process.exit(1);
});