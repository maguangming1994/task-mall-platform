const test = require('node:test')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')
const ts = require('typescript')
const vm = require('node:vm')

// Execute the page handlers with fake platform adapters. Never call a live login service.
function loadPage(page, names, context) {
  const vue = fs.readFileSync(path.join(__dirname, '../src/pages', page, 'index.vue'), 'utf8')
  const source = vue.match(/<script[^>]*>([\s\S]*?)<\/script>/)[1]
  const ast = ts.createSourceFile('page.ts', source, ts.ScriptTarget.Latest, true)
  const methods = ast.statements.filter(s => ts.isFunctionDeclaration(s) && names.includes(s.name.text))
  assert.equal(methods.length, names.length)
  const code = methods.map(s => s.getText(ast)).join('\n')
  vm.runInNewContext(ts.transpile(code, {target: ts.ScriptTarget.ES2020}), context)
  return context
}
const ref = value => ({value})
function setup() {
  const actions = []
  const target = '/pages/tasks/index'
  const ctx = {
    target, actions, phoneAgreement:ref(false), agreed:ref(false), pendingLoginAction:null,
    showAgreementSheet:ref(false), formError:ref(''), wechatPhoneSubmitting:ref(false),
    needsPhoneBinding:ref(true), returnUrl:ref(target), phone:ref('test'), code:ref('test'),
    uni:{showToast(){},reLaunch:({url})=>actions.push(url),navigateTo:({url})=>actions.push(url)},
    setTimeout: fn=>fn(), clearReturnUrl(){}, loadPendingLegalDocuments:async()=>[],
    auth:{bindPhone:async()=>{actions.push('sms');return {}}},
    bindWechatPhoneWithSessionRecovery:async()=>{actions.push('wechat');return {}},
    showError: e=>{throw e}
  }
  return loadPage('login',['ensureAgreed','dismissAgreementSheet','agreeAndProceed','toggleAgreement',
    'authorizeWechatPhone','phoneAction','routeAfterAuthentication','finishLogin',
    'needsConsentBeforeBinding','openPendingConsent'],ctx)
}
test('pending account consent stops phone binding before SMS submission',async()=>{
  const c=setup()
  c.auth.accessToken='test'
  c.agreed.value=true
  c.loadPendingLegalDocuments=async()=>[{}]
  c.appendReturnUrl=(url,target)=>url+'&returnUrl='+target
  await c.phoneAction()
  assert.deepEqual(c.actions,['/pages/legal-consent/index?next=bind-phone&returnUrl='+c.target])
})
test('phone agreement rejection clears the pending action and requires a fresh grant', async()=>{
  const c=setup()
  assert.equal(c.ensureAgreed(),false)
  assert.ok(c.phoneAgreement.value && c.showAgreementSheet.value)
  c.dismissAgreementSheet()
  assert.ok(!c.agreed.value && !c.showAgreementSheet.value && !c.phoneAgreement.value)
  await c.authorizeWechatPhone({detail:{code:'stale'}})
  c.agreeAndProceed()
  assert.deepEqual(c.actions,[])
  assert.ok(c.agreed.value)
  c.toggleAgreement()
  assert.equal(c.agreed.value,false)
})
for(const reason of ['deny','cancel']) test(reason+' allows a new grant or SMS and restores the target',async()=>{
  const c=setup()
  c.ensureAgreed()
  c.agreeAndProceed()
  await c.authorizeWechatPhone({detail:{errMsg:'getPhoneNumber:fail '+reason}})
  assert.match(c.formError.value,/短信/)
  assert.deepEqual(c.actions,[])
  if(reason==='deny')await c.authorizeWechatPhone({detail:{code:'fresh'}})
  else await c.phoneAction()
  assert.deepEqual(c.actions,[reason==='deny'?'wechat':'sms',c.target])
})
test('return URL survives pending legal documents and phone binding',async()=>{
  const c=setup()
  c.loadPendingLegalDocuments=async()=>[{}]
  c.appendReturnUrl=(url,target)=>url+'&returnUrl='+target
  await c.routeAfterAuthentication(true)
  assert.equal(c.actions[0],'/pages/legal-consent/index?next=bind-phone&returnUrl='+c.target)
  const legal=loadPage('legal-consent',['continueFlow'],{
    next:ref('bind-phone'),returnUrl:c.returnUrl,redirectToLogin:url=>c.actions.push(url)
  })
  legal.continueFlow()
  assert.equal(c.actions[1],c.target)
})
test('SMS agreement does not reuse the cancelled WeChat action',async()=>{
  const c=setup()
  c.ensureAgreed()
  c.dismissAgreementSheet()
  await c.phoneAction()
  assert.equal(c.phoneAgreement.value,false)
  c.agreeAndProceed()
  await new Promise(resolve=>setImmediate(resolve))
  assert.deepEqual(c.actions,['sms',c.target])
})
