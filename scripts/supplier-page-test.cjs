// Run the actual page setup against the temporary Laravel server. Does not emulate WeChat rendering.
const fs = require('node:fs')
const path = require('node:path')
const assert = require('node:assert/strict')
const {createRequire} = require('node:module')
const app = createRequire(path.resolve(__dirname,'../apps/user-app/package.json'))
const ts = app('typescript')
module.exports = async function pageScript(origin,login,password){
  assert.match(origin,/^http:\/\/127\.0\.0\.1:\d+$/)
  const file=path.resolve(__dirname,'../apps/user-app/src/pages-supplier/orders/index.vue')
  const script=fs.readFileSync(file,'utf8').split('<script setup lang="ts">')[1].split('</script>')[0]
  const source=script.replace('import.meta.env.VITE_API_BASE_URL',JSON.stringify(origin+'/api/v1'))
  const code=ts.transpileModule(source,{compilerOptions:{module:ts.ModuleKind.CommonJS,target:ts.ScriptTarget.ES2022}}).outputText
  const paths=[]
  let show
  const modules={vue:app('vue'),'@dcloudio/uni-app':{onShow:fn=>{show=fn}}}
  const uni={async request({url,method,data,header}){
    assert.equal(new URL(url).origin,origin)
    paths.push(new URL(url).pathname.split('/supplier/')[1])
    const res=await fetch(url,{method,headers:{...header,'Content-Type':'application/json'},body:JSON.stringify(data),redirect:'error'})
    return {statusCode:res.status,data:await res.json()}
  }}
  const load=new Function('uni','require','exports',code+'\nreturn {login,password,token,orders,statements,exit,signIn}')
  const page=load(uni,name=>modules[name],{})
  page.login.value=login
  page.password.value=password
  await page.signIn()
  assert.ok(page.token.value)
  assert.equal(page.password.value,'')
  return {...page,show,paths}
}
