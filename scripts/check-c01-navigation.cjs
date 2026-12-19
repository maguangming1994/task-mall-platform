const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')
const ts = require(require.resolve('typescript',{paths:[path.resolve('apps/user-app')]}))
function load(name,uni,stack){
 const src=fs.readFileSync('apps/user-app/src/utils/'+name+'.ts','utf8')
 const code=ts.transpile(src,{module:ts.ModuleKind.CommonJS,target:ts.ScriptTarget.ES2020})
 const api={}
 new Function('exports','uni','getCurrentPages',code)(api,uni,()=>stack)
 return api
}
for(const [status,bottom,expected] of [[0,0,8],[24,64,72],[48,92,100],[44,0,52],[24,NaN,32]]){
 const mock={getSystemInfoSync:()=>({statusBarHeight:status}),getMenuButtonBoundingClientRect:()=>({bottom})}
 const style=load('safeArea',mock,[]).createTopSafeAreaStyle()
 assert.equal(style['--tm-custom-header-top'],expected+'px')
}
for(const url of ['/pages/products/index','/pages/tasks/index','/pages/lottery/index']){
 for(const mode of ['direct','back','fail']){
 const calls=[]
 const mock={navigateBack:({fail})=>{calls.push('back');if(mode==='fail')fail()},reLaunch:opts=>calls.push(opts.url)}
 load('headerBack',mock,mode==='direct'?[{}]:[{},{}]).headerBack(url)
 assert.deepEqual(calls,mode==='direct'?[url]:mode==='fail'?['back',url]:['back'])
 }
}
console.log('5 safe area and 9 back cases passed')