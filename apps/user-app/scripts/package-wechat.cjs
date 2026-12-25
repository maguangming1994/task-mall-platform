// Work exclusively on generated mp-weixin files. Do not change source assets or H5 routes.
const fs = require('node:fs')
const path = require('node:path')
const Jimp = require('jimp')
const read = f => fs.readFileSync(f, 'utf8')
const write = (f, data) => {
  fs.mkdirSync(path.dirname(f), { recursive: true })
  fs.writeFileSync(f, data)
}
function walk(dir) {
  return fs.readdirSync(dir, { withFileTypes: true }).flatMap(entry => {
    const name = path.posix.join(dir, entry.name)
    return entry.isDirectory() ? walk(name) : [name]
  })
}

async function pack() {
  const app = JSON.parse(read('app.json'))
  const main = new Set([app.pages[0], ...(app.tabBar?.list || []).map(t => t.pagePath)])
  // Small utility screens cost less than another package request.
  const utilities = new Set(['webview','wechat-subscribe','decoration','services',
    'second-hand-rate','second-hand-ship','not-found','payment-result',
    'chat','message','phone-change','live-code','account-security'])
  for (const p of app.pages) if (utilities.has(p.split('/')[1])) main.add(p)
  const groups = new Map()
  for (const route of app.pages) {
    if (main.has(route)) continue
    const root = route.split('/').slice(0, 2).join('/')
    if (!groups.has(root)) groups.set(root, [])
    groups.get(root).push(route.slice(root.length + 1))
  }
  for (const [root, pages] of groups) app.subPackages.push({ root, pages })
  if (app.subPackages.length > 100) throw Error('WeChat subpackage count exceeds 100')
  app.pages = [...main]
  app.lazyCodeLoading = 'requiredComponents'
  write('app.json', JSON.stringify(app))
  const roots = app.subPackages.map(p => p.root.replace(/\/$/, '') + '/')
  const scope = file => roots.find(root => file.startsWith(root)) || ''
  const files = walk('.')
  const text = new Map(files.filter(f => /\.(js|wxml|wxss)$/.test(f)).map(f => [f, read(f)]))
  const assets = new Map([...text.get('common/assets.js').matchAll(/exports\.(\w[\w$]*)="([^"]+)"/g)].map(m => [m[1],m[2]]))
  if (!assets.size || app.subPackages.length !== new Set(roots).size) throw Error('Unexpected build layout')
  // Inline literal imports in their consuming page, leaving the shared module for non-image exports.
  for (const [file, source] of text) {
    const alias = source.match(/([\w$]+)=require\("(?:\.\.\/)+common\/assets.js"\)/)?.[1]
    if (!alias) continue
    text.set(file, source.replace(/([\w$]+)\.(_imports_[\w$]+|sheet[234])/g, (match, name, key) =>
      name === alias && assets.has(key) ? JSON.stringify(assets.get(key)) : match))
  }
  if ([...text].some(([f,s]) => f !== 'common/assets.js' && s.includes('._imports_'))) throw Error('Unresolved asset imports')
  text.set('common/assets.js', [...assets].filter(([k]) => !k.startsWith('_imports_') && !/^sheet[234]$/.test(k)).map(([k,v]) => 'exports.'+k+'='+JSON.stringify(v)+';').join(''))

  // WXSS backgrounds cannot reference local files. Store each board only once per stylesheet.
  const boards = new Map()
  async function dataUrl(file) {
    if (!boards.has(file)) {
      const img = await Jimp.read(file)
      if (img.bitmap.width>1000) img.resize(800,Jimp.AUTO)
      if (file.includes('circle-ui')) img.resize(382,Jimp.AUTO)
      const jpeg = await img.quality(62).getBufferAsync(Jimp.MIME_JPEG)
      boards.set(file, 'url("data:image/jpeg;base64,' + jpeg.toString('base64') + '")')
    }
    return boards.get(file)
  }
  for (const [f, source] of text) {
    if (!f.endsWith('.wxss')) continue
    if (f === 'components/TradeHeader.wxss') {
      // This component displays only the top-right corner of the cart board.
      const match = /url\(\.\.\/static\/mall-v2\/03\.png\) 100% 0 \/302% 477%/.exec(source)
      if (match) {
        const img=await Jimp.read('static/mall-v2/03.png')
        const w=Math.round(img.bitmap.width/3.02), h=Math.round(img.bitmap.height/4.77)
        const data=await img.crop(img.bitmap.width-w,0,w,h).quality(80).getBufferAsync(Jimp.MIME_JPEG)
        text.set(f,source.replace(match[0],'url("data:image/jpeg;base64,'+data.toString('base64')+'") 0 0 /100% 100%'))
        continue
      }
    }
    const vars = new Map()
    const css = source.replace(/url\((?:\.\.\/)+(static\/[^)]+)\)/g, (_, image) => {
      if (!vars.has(image)) vars.set(image,'--board-'+vars.size)
      return 'var('+vars.get(image)+')'
    })
    if (!vars.size) continue
    const declarations = []
    for (const [image,key] of vars) declarations.push(key+':'+await dataUrl(image))
    const host = JSON.parse(read(f.replace(/wxss$/, 'json'))).component ? ':host' : 'page'
    text.set(f, host+'{'+declarations.join(';')+'}'+css)
  }


  // CampusArt stores source rectangles in a 1200x800 coordinate space.
  const sharedArt = new Set()
  const campusFile = 'components/CampusArt.js'
  let campus = text.get(campusFile)
  const sheets = new Map()
  for (const [tuple, sheet, x,y,w,h] of campus.matchAll(/\["((?:login|promo|life|parcel)-\d+)",(\d+),(\d+),(\d+),(\d+)\]/g)) {
    const src='static/'+sheet+'.jpg'
    if (!sheets.has(src)) sheets.set(src,await Jimp.read(src))
    const key='art/'+[sheet,x,y,w,h].join('-')
    const img=sheets.get(src)
    if (+x + +w>img.bitmap.width || +y + +h>img.bitmap.height) throw Error(tuple)
    const part=new Jimp(+w,+h)
    part.blit(img,0,0,+x,+y,+w,+h)
    write('static/'+key+'.jpg',await part.quality(82).getBufferAsync(Jimp.MIME_JPEG))
    campus=campus.replace(tuple,JSON.stringify([key,0,0,1200,800]))
  }
  for (const src of sheets.keys()) {
    if (campus.includes('"'+path.basename(src,'.jpg')+'"')) throw Error('Incomplete sprite: '+src)
    fs.unlinkSync(src)
  }
  text.set(campusFile,campus)

  // Extract only the thumbnails actually returned by demoArt for the bundled catalog.
  const mall='utils/mallArtwork.js'
  const { demoArt }=require(path.resolve(mall))
  const thumbs={}
  const crops=new Map()
  for (const [sku] of text.get(mall).matchAll(/CAMPUS-[A-Z0-9-]+/g)) {
    if (thumbs[sku]) continue
    const entry=thumbs[sku]={}
    for (const area of ['list','detail','intro','orders','orderDetail']) {
      const style=demoArt({skus:[{sku_code:sku}]},area)
      if (!style) throw Error('Missing demo artwork: '+sku)
      const key=JSON.stringify(style)
      if (!crops.has(key)) {
        const file=style.backgroundImage.slice(5,-1)
        const image=await Jimp.read(file)
        const [w,h]=style.backgroundSize.split(' ').map((n,i)=>Math.round([153600,102400][i]/parseFloat(n)))
        const [x,y]=style.backgroundPosition.split(' ').map((n,i)=>Math.round([1536-w,1024-h][i]*parseFloat(n)/100))
        const jpg=await image.crop(x,y,w,h).quality(69).getBufferAsync(Jimp.MIME_JPEG)
        crops.set(key,'url(data:image/jpeg;base64,'+jpg.toString('base64')+')')
      }
      entry[area]=[...crops.keys()].indexOf(key)
    }
  }
  if (!crops.size) throw Error('No demo thumbnails')
  const mallModule = images => 'const map='+JSON.stringify(thumbs)+',images='+JSON.stringify(images)+';'+
    'exports.demoArt=function(p,a="list"){const code=p.skus&&p.skus[0]&&p.skus[0].sku_code;const row=Object.prototype.hasOwnProperty.call(map,code)&&map[code];if(!row||p.cover_file_id||(p.gallery_images&&p.gallery_images.length))return;return {backgroundImage:images[row[a]],backgroundRepeat:"no-repeat",backgroundSize:"100% 100%"}};'

  // Move parents first so nested components inherit their final package owners.
  const components = [
    'TaskHeader','TradeThumb','AiLabPageShell','CampusArt','TradeHeader',
    'circle/CircleInvitePoster','circle/CirclePeopleHeader','TalentBanner','TalentArt',
    'SharePosterSheet','admin/AdminReviewSheet','CommunityPostVideo','CommunityCommentComposer',
    'EmojiPicker','CampusAddressPicker','circle/CircleTabBar','circle/CircleContextHeader',
    'RequestFeedback','StoreOptionSheet','circle/CirclePostActions','circle/CircleCommentSheet',
    'circle/CircleSky','circle/CircleCodeBar','MarketPhoto','MajorSelector','AfterSaleLoading',
    'circle/CircleFace','circle/CircleIcon'
  ]
  const configs = new Set(files.filter(f=>f.endsWith('.json') && fs.existsSync(f.replace(/json$/, 'wxml'))))
  for (const name of components) {
    const component = 'components/'+name
    const owners=[...configs].filter(f=>Object.values(JSON.parse(read(f)).usingComponents || {}).some(link=>
      path.posix.join(path.posix.dirname(f),link)===component))
    if (!owners.length || owners.some(f=>!scope(f))) continue
    for (const owner of owners) {
      const dest=scope(owner)+component
      configs.add(dest+'.json')
      const rel=(file,target)=> {
        const p=path.posix.relative(path.posix.dirname(file),target)
        return p.startsWith('.')?p:'./'+p
      }
      for (const ext of ['.json','.js','.wxss','.wxml']) {
        const src=component+ext
        const data=text.get(src)??read(src)
        let out=data.replace(/"(\.\.?\/[^"]+)"/g,(_,link)=>JSON.stringify(rel(dest,path.posix.join(path.posix.dirname(src),link))))
        if(component==='components/TalentArt' && ext==='.js' && scope(owner)!=='pages-talent/') {
          for (const id of [2,3,4]) {
            const key='static/sheet-'+id+'.jpg'
            write(scope(owner)+key,fs.readFileSync('pages-talent/'+key))
            out=out.replace('/pages-talent/'+key,'/'+scope(owner)+key)
          }
        }
        if (component==='components/CampusArt' && ext==='.js') {
          // The names selected by pushArtwork and the support menu are data-driven.
          const root=scope(owner)
          const sheetsForPage = root.startsWith('pages/push-') ? ['promo'] :
            root==='pages-express/' ? ['parcel','promo','life'] :
            /^pages\/(login|legal|legal-consent)\//.test(root) ? ['login','life'] : ['life']
          const consumers=[...text].filter(([file])=>file.startsWith(root) && !file.includes('/components/')).map(([,s])=>s).join('\n')
          const names = new Map([...out.matchAll(/(\w+):\["art\/([^"]+)"/g)].map(m=>[m[2],m[1]]))
          for (const key of fs.readdirSync('static/art')) {
            const name=names.get(key.slice(0,-4))
            // Keep the common sky in the main package. Independent bundles must stay self-contained.
            if (name==='landscape' && !app.subPackages.some(p=>p.independent && root.startsWith(p.root))) {
              sharedArt.add(key)
              continue
            }
            if(name && name!=='landscape' && !root.includes('/push-') && !root.includes('/support/') && !consumers.includes('"'+name+'"')) continue
            if (name!=='landscape' && !sheetsForPage.includes(key.split('-')[0]) && !consumers.includes('"'+name+'"')) continue
            write(root+'static/art/'+key,fs.readFileSync('static/art/'+key))
          }
          const prefix=JSON.stringify('/'+root+'static/')
          const sky=out.match(/landscape:\["(art\/[^"]+)"/)?.[1]
          if (!app.subPackages.some(p=>p.independent && root.startsWith(p.root))) {
            if (!sky || !sharedArt.has(path.basename(sky)+'.jpg')) throw Error('Missing shared landscape: '+root)
            const source=/"\/static\/"\+(\w+)\+"\.jpg"/
            if (!source.test(out)) throw Error('CampusArt source expression changed')
            out=out.replace(source, (_,id)=>'('+id+'==='+JSON.stringify(sky)+'?"/static/":'+prefix+')+'+id+'+".jpg"')
          } else {
            out=out.replace('"/static/"',prefix)
          }
        }
        write(dest+ext,out)
        if(ext!=='.json') text.set(dest+ext,out)
      }
      const link=rel(owner,component)
      const next=rel(owner,dest)
      write(owner,read(owner).replaceAll('"'+link+'"','"'+next+'"'))
      const js=owner.replace(/json$/,'js')
      text.set(js,text.get(js).replaceAll('"'+link+'.js"','"'+next+'.js"'))
    }
    configs.delete(component+'.json')
    for (const ext of ['.json','.js','.wxss','.wxml']) {
      text.delete(component+ext)
      fs.unlinkSync(component+ext)
    }
  }
  // Keep the original JPEG bytes and indices. Only include crops used in each bundle.
  for (const [file, code] of text) {
    if (!code.includes('/'+mall+'"')) continue
    const bundle = scope(file)
    if (!bundle) throw Error('Unexpected main package artwork consumer: '+file)
    const page = text.get(bundle+'index.js')
    const areas = file.endsWith('/TradeThumb.js')
      ? [page.match(/area:"(orders|orderDetail)"/)?.[1] || 'list']
      : bundle==='pages/products/' ? ['list'] : Object.keys(Object.values(thumbs)[0])
    const used = new Set(Object.values(thumbs).flatMap(row=>areas.map(area=>row[area])))
    const target = bundle+mall
    const output = mallModule([...crops.values()].map((image,i)=>used.has(i)?image:null))
    if (text.has(target)) throw Error('Multiple artwork consumers: '+bundle)
    write(target,output)
    text.set(target,output)
    const link = path.posix.relative(path.posix.dirname(file),target)
    text.set(file,code.replace(/"(?:\.\.\/)+utils\/mallArtwork\.js"/g,JSON.stringify(link.startsWith('.')?link:'./'+link)))
  }
  text.delete(mall)
  fs.unlinkSync(mall)
  if (!text.has(campusFile)) for (const key of fs.readdirSync('static/art')) if (!sharedArt.has(key)) fs.unlinkSync('static/art/'+key)
  for (const [f,s] of text) if (f.startsWith('pages-ai-lab/')) text.set(f,s.replaceAll('/static/ai-lab/','/pages-ai-lab/static/ai-lab/'))
  for (const f of files.filter(f=>f.startsWith('static/ai-lab/'))) {
    write('pages-ai-lab/'+f,fs.readFileSync(f))
    fs.unlinkSync(f)
  }
  // Keep dynamic path families in the main package. Move fully resolved page images alongside their pages.
  for (const file of files.filter(f => f.startsWith('static/'))) {
    if (!fs.existsSync(file)) continue
    const refs = [...text].filter(([,s]) => s.includes('/'+file))
    if (process.env.WECHAT_LOCAL_ART !== '1' && /^static\/campus-v2\/activity-(art|sky)\.jpg$/.test(file)) {
      const {base,sha256} = require('./wechat-activity-art.json')
      const key = file.slice(7)
      if (new URL(base).origin !== new URL(require('./wechat-art.json').base).origin ||
          !refs.length || require('node:crypto').createHash('sha256').update(fs.readFileSync(file)).digest('hex') !== sha256[key])
        throw Error('Verify activity artwork before packaging: '+file)
      for (const [f,s] of refs) text.set(f,s.replaceAll('/'+file,base+key))
      fs.unlinkSync(file)
      continue
    }
    if (/^static\/campus-v2\/.+\.jpg$/.test(file) && !file.includes('/activity-') && fs.statSync(file).size>12000) {
      const original=fs.readFileSync(file)
      const compressed=await (await Jimp.read(original)).quality(75).getBufferAsync(Jimp.MIME_JPEG)
      if (compressed.length < original.length) write(file,compressed)
    }
    // Remove retired boards only when the compiled app no longer references them.
    if (['static/study-ui/books-raw.png','static/circle-ui/10/art-2.png','static/mall-hero-campus.jpg'].includes(file)
        && ![...text.values()].some(source => source.includes(file))) {
      fs.unlinkSync(file)
      continue
    }
    if (['static/circle-ui/10/art-3.png','static/study-ui/hero-material.png','static/market-ui/hero.png'].includes(file) && refs.length && refs.every(([f])=>scope(f))) {
      const image=await Jimp.read(file)
      if (image.hasAlpha()) throw Error('Cannot flatten transparent artwork: '+file)
      const jpg=await image.quality(82).getBufferAsync(Jimp.MIME_JPEG)
      for (const [f,s] of refs) {
        const key=scope(f)+file.replace('.png','.jpg')
        write(key,jpg)
        text.set(f,s.replaceAll('/'+file,'/'+key))
      }
      fs.unlinkSync(file)
      continue
    }
    if (boards.has(file) && !refs.length) {
      fs.unlinkSync(file)
      continue
    }
    if (/^static\/(?:study-ui|market-ui|mine|circle-ui|talent-|campus-v2\/activity-|circle-pilot|task-v2\/(?:badge|check|cheer|confirm|jackpot|sky|spin|station|success)|mall-v2\/(?:address-sky|tickets))/.test(file)
        && refs.length && refs.every(([f]) => scope(f)) && !file.includes('cover_') && !file.includes('circle-ui/02/')) {
      for (const [f,s] of refs) {
        const dest = scope(f)+file
        write(dest,fs.readFileSync(file))
        text.set(f,s.replaceAll('/'+file,'/'+dest))
      }
      fs.unlinkSync(file)
    }
  }
  // Poster source is shared, but does not require PNG when fully opaque.
  for (const f of ['static/circle-ui/02/hero.png','static/circle-pilot/sky.jpg']) {
    const img=await Jimp.read(f)
    if (img.hasAlpha()) continue
    const jpg=f.replace('.png','.jpg')
    write(jpg,await img.quality(74).getBufferAsync(Jimp.MIME_JPEG))
    if (jpg!==f) {
      for (const [key,s] of text) text.set(key,s.replaceAll(f,jpg))
      fs.unlinkSync(f)
    }
  }
  for (const [f,s] of text) if (s !== read(f)) write(f,s)
  for (const [file,code] of text) {
    if (!file.endsWith('/CampusArt.js') || app.subPackages.some(p=>p.independent && file.startsWith(p.root+'/'))) continue
    if (!code.includes('?"/static/":') || !code.includes('"/'+scope(file)+'static/"')) throw Error('Invalid art paths: '+file)
  }
  if (process.env.WECHAT_LOCAL_ART !== '1') {
    usePublishedArt()
    if (process.env.WECHAT_LOCAL_BUNDLE !== '1') require('./wechat-bundle.cjs')()
  }
  // Subpackages cannot resolve root-level API and utility modules through relative imports.
  // 搬迁与 require 重写统一交给 wechat-modules.cjs：它会把仅被分包引用的模块移入分包并改写路径。
  // 前置再拷贝一份会让搬迁目标提前存在，从而触发 Module collision 中断打包。
  require('./wechat-modules.cjs')(app, walk('.'), scope)
  for (const file of walk('.').filter(f => f.endsWith('.js'))) {
    const owner = scope(file)
    if (!owner) continue
    const code = read(file)
    for (const match of code.matchAll(/require\("(?:\.\.\/)+((?:api|utils|stores|constants|platform|components)\/[^"?]+)"\)/g)) {
      const relative = match[1]
      const source = relative.replaceAll('/', path.sep)
      const destination = path.posix.join(owner, relative)
      if (fs.existsSync(source) && !fs.existsSync(destination)) write(destination, fs.readFileSync(source))
    }
  }
  // 素材在 bundle 清单里的键是 art/life-4-30-396-76-60.jpg（没有 life/ 子目录），
  // 落到分包时必须保持同样的相对路径，否则运行时按清单拼接的地址取不到图。
  const supportArt = 'pages/support/static/art/life-4-30-396-76-60.jpg'
  const supportArtSource = path.resolve(__dirname, '../public/static/art/life/life-4-30-396-76-60.jpg')
  if (fs.existsSync(supportArtSource) && !fs.existsSync(supportArt)) write(supportArt, fs.readFileSync(supportArtSource))
  require('./wechat-tab-icons.cjs')(walk('.'))
  const sizes = {}
  for (const f of walk('.')) {
    const key=scope(f)||'main'
    sizes[key]=(sizes[key]||0)+fs.statSync(f).size
  }
  console.log('total',Object.values(sizes).reduce((a,b)=>a+b,0),'largest',Object.entries(sizes).sort((a,b)=>b[1]-a[1]).slice(0,6))
  if (Math.max(...Object.values(sizes)) > 2*1024*1024) throw Error('WeChat package exceeds the local 2 MiB budget')
}

// Only rewrite the generated package. Dynamic names share the same versioned directory.
function usePublishedArt() {
  const {createHash} = require('node:crypto')
  const {base, sha256} = require('./wechat-art.json')
  if (!/^https:\/\/[\w-]+\.cos\.[\w-]+\.myqcloud\.com\/media\/wechat\/[a-f0-9]{20}\/$/.test(base)) throw Error('Unexpected artwork origin')
  const art = walk('static').filter(f => /^static\/(?:(?:campus-v2|mall-v2|task-v2)\/[\w-]+|circle-pilot\/sky|tasks\/hero-task-campus-v09-final)\.jpg$/.test(f))
  if (art.length !== Object.keys(sha256).length || art.some(f =>
    createHash('sha256').update(fs.readFileSync(f)).digest('hex') !== sha256[f.slice(7)]
  )) throw Error('Artwork changed. Build with WECHAT_LOCAL_ART=1, run php scripts/publish-wechat-art.php from repository root, then rebuild normally.')
  let references = 0
  for (const file of walk('.').filter(f => /\.(js|wxss|wxml)$/.test(f))) {
    const input = read(file)
    const output = input.replace(/(["'`(])\/static\/((?:campus-v2|mall-v2|task-v2)\/(?![\w-]+\.(?:svg|png|webp))|circle-pilot\/sky\.jpg|tasks\/hero-task-campus-v09-final\.jpg)/g,
      (_, quote, name) => { references++; return quote + base + name })
    if (output !== input) write(file,output)
  }
  if (!references) throw Error('Missing WeChat artwork references')
  for (const file of art) fs.unlinkSync(file)
  console.log('COS artwork',art.length,'references',references)
}

const root = path.resolve(__dirname, '../dist/build')
process.chdir(path.join(root,'mp-weixin'))
pack().catch(e=>{console.error(e);process.exitCode=1})


