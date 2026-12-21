const assert=require('node:assert/strict')
const fs=require('node:fs')
const path=require('node:path')
const vm=require('node:vm')
const ts=require('../apps/user-app/node_modules/typescript')
const {webcrypto}=require('node:crypto')
async function check(os){
  const origin='https://local.example.test'
  const store=new Map(),calls=[],signed=[]
  let redirect
  const location=new URL(origin+'/?entry=1#/home')
  location.replace=url=>{redirect=new URL(url)}
  const sdk={ready:fn=>fn(),error(){},config(opts){assert(opts.jsApiList.includes('updateTimelineShareData'))},
    updateTimelineShareData:o=>calls.push(o),updateAppMessageShareData:o=>assert(o.desc)}
  const window={location,crypto:webcrypto,jWeixin:sdk,history:{replaceState(a,b,url){location.href=new URL(url,origin).href}}}
  const uni={getStorageSync:k=>store.get(k),setStorageSync:(k,v)=>store.set(k,v),removeStorageSync:k=>store.delete(k)}
  function load(file,deps={}){
    const source=fs.readFileSync(path.join(__dirname,'../apps/user-app/src',file+'.ts'),'utf8')
      .replace(/\/\/ #ifndef H5[\s\S]*?\/\/ #endif/g,'').replaceAll('import.meta.env',"({MODE:'production'})")
    const code=ts.transpileModule(source,{compilerOptions:{module:ts.ModuleKind.CommonJS,target:ts.ScriptTarget.ES2021}}).outputText
    const exports={}
    vm.runInNewContext(code,{exports,require:k=>deps[k],window,uni,document:{},navigator:{userAgent:os+' MicroMessenger/8.0'},setTimeout,clearTimeout,URL,URLSearchParams,console})
    return exports
  }
  const auth=load('platform/auth',{'./runtime':{clientPlatform:'h5-wechat'},'@/utils/query':load('utils/query')})
  for(const valid of [false,true]){
    await auth.requestWechatLoginCode('test-app')
    assert.equal(redirect.searchParams.get('scope'),'snsapi_userinfo')
    assert.equal(redirect.searchParams.get('redirect_uri'),origin+'/')
    location.search='?code=fixture&state='+(valid?redirect.searchParams.get('state'):'wrong')
    assert(auth.capturePendingH5Code())
    assert(!location.search)
    if(valid)assert.equal((await auth.requestWechatLoginCode()).code,'fixture')
    else await assert.rejects(auth.requestWechatLoginCode(),/授权状态/)
    assert(!auth.hasPendingH5Code())
  }
  const share=load('platform/wechatJssdk',{'@/api/http':{apiRequest:async({path})=>{
    signed.push(new URL(path,origin).searchParams.get('url'))
    return {appId:'test-app',timestamp:123,nonceStr:'test',signature:'fixture'}
  }}})
  location.search='?route=2'
  for(const title of ['活动一','活动二'])await share.enableWechatShare({title,desc:'测试',link:'/pages/tasks/index?id=42',imageUrl:'/static/cover.png'})
  assert.deepEqual(signed,[os==='iPhone'?origin+'/':origin+'/?route=2'])
  assert.deepEqual(calls.map(x=>x.title),['活动一','活动二'])
  assert(calls[1].link.includes('#/pages/tasks/index?id=42'))
  assert.equal(calls[1].imgUrl,origin+'/static/cover.png')
  console.log('PASS',os,'simulated OAuth state, signature URL and timeline card refresh')
}
check('iPhone').then(()=>check('Android')).catch(e=>{console.error(e.message);process.exitCode=1})
