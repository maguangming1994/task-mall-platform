const assert = require('node:assert/strict')
const withTestApi = require('./local-h5-test-api.cjs')

const {login,verifyConsent}=require('./local-h5-login.cjs')

withTestApi(async ({newPage,php})=>{
  await verifyConsent(await newPage(),false)
  const history=()=>JSON.parse(php(String.raw`
    echo App\Modules\Legal\Models\UserLegalConsent::query()->orderBy('id')->pluck('legal_document_version_id')->toJson();
  `))
  const initial=history()
  assert.ok(initial.length>0)
  const version=php(String.raw`
    echo App\Modules\Legal\Models\LegalDocumentVersion::create([
      'document_type'=>'user_agreement','version'=>'d01-v2','title'=>'D01新版用户协议',
      'content'=>'仅供临时库回归测试','content_format'=>'markdown','consent_required'=>true,
      'withdrawal_allowed'=>true,'status'=>'published','effective_at'=>now(),'published_at'=>now(),
    ])->id;
  `)
  await verifyConsent(await newPage(),true)
  assert.deepEqual(history(),[...initial,Number(version)])
  assert.equal(php(String.raw`
    $id=App\Modules\Legal\Models\UserLegalConsent::query()->distinct()->pluck('user_id')->sole();
    echo App\Models\User::query()->whereKey($id)->update(['status'=>'disabled']);
  `),'1')
  const page=await newPage()
  const result=await login(page)
  assert.equal(result.status(),403)
  assert.equal((await result.json()).code,'ACCOUNT_DISABLED')
  await page.getByText('账号当前不可登录。',{exact:true}).first().waitFor()
  assert.ok(page.url().includes('#/pages/login/index'))
  assert.deepEqual(history(),[...initial,Number(version)])
  console.log('disabled 403, UI and consent history OK')
}).catch(error=>{console.error(error.name,error.actual,error.expected,error.message.split('\n')[0].slice(0,140),error.stack.split('\n').find(s=>s.includes('check-d01-consent.cjs:')));process.exitCode=1})
