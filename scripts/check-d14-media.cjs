// Local admin-web Vite at 5174. Only the component is real, all file responses are fixtures.
const {chromium} = require('playwright')
const {execFileSync} = require('node:child_process')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')

async function main() {
  const origin = 'http://127.0.0.1:5174'
  const out = path.resolve(__dirname, '../build/d14-media')
  fs.mkdirSync(out, {recursive:true})
  const browser = await chromium.launch({channel:'chrome'})
  try {
    const page = await browser.newPage({acceptDownloads:true})
    page.setDefaultTimeout(12000)
    await page.setContent('<p>Local attachment test</p>')
    const files = {
      clip: ['video/webm', execFileSync('ffmpeg', ['-loglevel','error','-f','lavfi','-i','testsrc2=size=320x180:rate=10','-t','2','-c:v','libvpx','-f','webm','pipe:1'])],
      paper: ['application/pdf', await page.pdf()],
      note: ['text/plain; charset=utf-8', Buffer.from('作品补充说明')],
    }
    const seen = []
    let broken = true
    await page.addInitScript(() => {
      const revoke = URL.revokeObjectURL.bind(URL)
      window.released = []
      URL.revokeObjectURL = url => { window.released.push(url); revoke(url) }
    })
    await page.route('**/*', async route => {
      const url = new URL(route.request().url())
      if (url.origin !== origin) return route.abort()
      if (url.pathname === '/src/main.tsx') {
        const response = await route.fetch()
        const body = (await response.text()).replace(/createRoot\(document.getElementById\("root"\)\)\.render/,
          '(window.testRoot=createRoot(document.getElementById("root"))).render')
        return route.fulfill({response,body})
      }
      if (url.pathname === '/src/App.tsx') {
        return route.fulfill({contentType:'application/javascript', body:`
          import {SubmissionEvidenceGallery} from '/src/features/tasks/SubmissionEvidenceGallery.tsx'
          export default function App() {
            return SubmissionEvidenceGallery({submissionId:'demo',fileIds:['clip','paper','note']})
          }`})
      }
      if (!url.pathname.startsWith('/api/')) return route.continue()
      const id = url.pathname.match(/^\/api\/v1\/admin\/task-submissions\/demo\/files\/(clip|paper|note)$/)?.[1]
      if (!id || route.request().method() !== 'GET') return route.abort()
      seen.push(id)
      const [contentType, body] = files[id]
      if (id === 'clip' && broken) {
        broken = false
        return route.fulfill({contentType,body:Buffer.from('broken')})
      }
      return route.fulfill({contentType,body})
    })
    await page.goto(origin)
    await page.getByText('视频无法播放，可下载原件查看。').waitFor()
    const brokenUrl = await page.locator('a[download="clip.webm"]').getAttribute('href')
    assert.match(brokenUrl,/^blob:/)
    await page.getByText('重新加载视频').click()
    await page.waitForFunction(url=>window.released.includes(url),brokenUrl)
    const video = page.locator('video')
    await video.evaluate(async v => { v.muted=true; await v.play() })
    await page.waitForFunction(() => document.querySelector('video').currentTime > 0)
    await video.evaluate(v => v.pause())
    for (const label of ['查看 PDF','查看文本']) {
      const link = page.getByText(label,{exact:true})
      assert.match(await link.getAttribute('href'), /^blob:/)
      assert.match(await link.getAttribute('rel'), /noopener/)
    }
    const links = page.getByText('下载原件',{exact:true})
    for (const [i,name] of ['clip.webm','paper.pdf','note.txt'].entries()) {
      const [file] = await Promise.all([page.waitForEvent('download'),links.nth(i).click()])
      assert.equal(file.suggestedFilename(),name)
      assert(fs.readFileSync(await file.path()).equals(files[name.split('.')[0]][1]))
    }
    assert.deepEqual(seen.sort(),['clip','clip','note','paper'])
    await page.screenshot({path:path.join(out,'gallery.png')})
    const urls = await links.evaluateAll(items=>items.map(a=>a.href))
    await page.evaluate(()=>window.testRoot.unmount())
    await page.waitForFunction(items=>items.every(url=>window.released.includes(url)),urls)
    console.log('PASS broken video fallback, isolated retry and URL cleanup')
    console.log('PASS WebM playback, PDF/text links, 3 exact downloads')
  } finally { await browser.close() }
}
main().catch(error=>{console.error(error);process.exitCode=1})
