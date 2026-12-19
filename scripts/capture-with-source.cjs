const fs = require('node:fs')
const path = require('node:path')
const {createHash} = require('node:crypto')
const {execFileSync} = require('node:child_process')
const root = path.resolve(__dirname,'..')
const git = (...args)=>execFileSync('git',args,{cwd:root,encoding:'utf8'}).trim()
const digest = bytes=>createHash('sha256').update(bytes).digest('hex')
let revision

function sourceVersion() {
  const dir = path.join(root,'apps/user-app/src')
  const hash = createHash('sha256')
  for(const name of fs.readdirSync(dir,{recursive:true}).sort()){
    if(!/\.(vue|ts|js|json|css|scss)$/.test(name)) continue
    hash.update(name.replaceAll('\\','/')).update(digest(fs.readFileSync(path.join(dir,name))))
  }
  return git('rev-parse','--short','HEAD')+' / src '+hash.digest('hex').slice(0,16)
}

module.exports = async function capture(page,file,options={}) {
  const batch = path.basename(path.dirname(file))
  const audit = process.env.C12_SHOTS === '1'
  if(audit && batch==='b23' && path.basename(file)==='dev.png') return
  if(audit && batch==='b24') options.mask=[page.locator('.key-value')]
  const bytes = await page.screenshot({...options,path:file})
  if(!audit && !process.env.C14_SHOTS) return
  const url = new URL(page.url())
  const route = url.hash.slice(2)
  if(!/^pages[\w/-]+(?:\?.*)?$/.test(route) || /[?&](?:token|code|password|phone|access_token)=/i.test(route))
    throw Error('Unexpected capture route')
  const role = batch==='b23' ? '模拟游客' : batch==='b21' ? '模拟圈子管理用户' : '模拟登录用户'
  revision ??= sourceVersion()
  fs.writeFileSync(file+'.json',JSON.stringify({
    sha256:digest(bytes), revision, capturedAt:new Date().toISOString(),role,route,
    source:['b03','b07','b16','b24'].includes(batch)?'本地读取与模拟状态':'模拟状态',
    batch, script:path.basename(process.argv[1])
  },null,2))
}
