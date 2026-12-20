const assert = require('node:assert/strict')
const withTestApi = require('./local-h5-test-api.cjs')
const {verifyConsent} = require('./local-h5-login.cjs')
const go = (page, route) => page.goto('http://127.0.0.1:5173/#/pages/'+route)
withTestApi(async ({newPage,php}) => {
  php("DB::table('feature_flags')->whereIn('code',['module_store','module_store_apply','module_second_hand','module_tasks','module_mall_trade','module_community','module_community_ad','module_community_post','module_circle'])->update(['mode'=>'enabled','rollout_percentage'=>100]);")
  const p = await newPage()
  const errors = []
  p.on('pageerror', e=>errors.push(e.message))
  p.setDefaultTimeout(15000)
  await verifyConsent(p,false,'13800000001')
  await go(p,'account/index')
  await p.locator('.fn-grid .fn-cell').first().waitFor()
  assert.ok(await p.locator('.fn-grid .fn-cell').count()<=8)
  const tabs = p.locator('.sec-tab')
  await tabs.nth(3).waitFor().catch(async error=>{
    console.log('Tabs',await tabs.allTextContents(),errors)
    throw error
  })
  assert.deepEqual(await tabs.allTextContents(),['我的闲置','我的任务','我的订单','校园社区'])
  for (const i of [0,1,2,3,0]) {
    await tabs.nth(i).click()
    await p.waitForFunction(index=>{
      const box=document.querySelector('.account-panels').getBoundingClientRect()
      const panel=document.querySelectorAll('.sec-row,.cm-grid')[index]
      return panel && Math.abs(panel.getBoundingClientRect().left-box.left)<1
    },i)
    await p.waitForFunction(()=>{
      const ref=document.querySelector('.fn-cell-ic').getBoundingClientRect()
      const icons=[...document.querySelectorAll('.sec-ic,.fn-cell-ic')]
      return icons.length>8 && icons.every(el=>{
        const rect=el.getBoundingClientRect()
        return el.querySelector('img')?.naturalWidth && rect.width===ref.width && rect.height===ref.height
      })
    })
  }
  await p.locator('.sec-card').scrollIntoViewIfNeeded()
  const cdp=await p.context().newCDPSession(p)
  async function swipe(dx,dy,expected) {
    const box=await p.locator('.account-panels').boundingBox()
    const x=box.x+box.width*(dx<0?.85:.15), y=box.y+box.height/2
    for(let i=0;i<=10;i++){
      const point={x:x+dx*i/10,y:y+dy*i/10}
      await cdp.send('Input.dispatchTouchEvent',{type:i?'touchMove':'touchStart',touchPoints:[point]})
      await p.waitForTimeout(18)
    }
    await cdp.send('Input.dispatchTouchEvent',{type:'touchEnd',touchPoints:[]})
    await p.waitForTimeout(400)
    assert.equal(await p.locator('.sec-tab.selected').innerText(),expected)
    assert.ok(p.url().includes('account/index'))
  }
  await swipe(-230,0,'我的任务')
  await swipe(230,0,'我的闲置')
  await swipe(230,0,'我的闲置')
  await swipe(0,-65,'我的闲置')
  await cdp.detach()
  await p.screenshot({path:'apps/user-app/dist/a06-tools/account-tabs.png',fullPage:true})
  console.log('Four tabs, single panel and matching loaded icons OK')
  await p.locator('.fn-more').click()
  await p.locator('.svc-group').first().waitFor()
  for (const label of ['消息聊天','我的店铺','校园门店','协议与隐私']) await p.getByText(label,{exact:true}).last().waitFor()
  console.log('Services OK')
  await p.getByText('协议与隐私',{exact:true}).last().click()
  await p.locator('.document-row').first().waitFor()
  const icons=await p.locator('.document-row .row-icon img').evaluateAll(nodes=>nodes.map(n=>n.src))
  assert.equal(new Set(icons).size,await p.locator('.document-row').count())
  await p.waitForFunction(()=>[...document.querySelectorAll('.legal-body uni-image img')].every(el=>el.naturalWidth>0))
  await p.screenshot({path:'apps/user-app/dist/a06-tools/legal.png',fullPage:true})
  await p.locator('.document-row').first().click()
  await p.locator('.reading-body').waitFor()
  assert.equal(await p.locator('.reading-body').count(),1)
  await p.locator('.secondary').click()
  await p.getByText('管理授权 ›').click()
  await p.locator('.back-docs').waitFor()
  assert.equal(await p.locator('.permission-row:visible').count(),3)
  await p.locator('.back-docs').click()
  console.log('Legal overview, single document, permissions OK')
  await go(p,'community/index')
  await p.locator('.wall-head').waitFor()
  await p.waitForTimeout(1000)
  const gap = await p.evaluate(()=>document.querySelector('.wall-dock .feed-tabs').getBoundingClientRect().top-document.querySelector('.wall-head .green-heading').getBoundingClientRect().bottom)
  console.log('Wall title line gap',gap)
  await p.screenshot({path:'apps/user-app/dist/a06-tools/wall.png'})
  assert.ok(gap>=14)
  for (const route of ['community-ad/index','community-compose/index','circles/index?from=community','community-activities/index?from=community']) {
    const packages = () => p.waitForResponse(r=>r.url().includes('/community/ad-packages?'))
    const ad = route==='community-ad/index'
    const first = ad && packages()
    await go(p,route)
    if (first) {
      const response=await first
      assert.ok(response.request().headers().authorization)
      assert.equal(response.status(),200)
    }
    const title=p.locator('.green-top .green-heading')
    await title.waitFor()
    for (const top of [0,88]) {
      const space=await title.evaluate((el,px)=>{
        const header=el.closest('.green-top')
        header.style.setProperty('--tm-custom-header-top',px+'px')
        return header.nextElementSibling.getBoundingClientRect().top-el.getBoundingClientRect().bottom
      },top)
      console.log(route,top,space)
      assert.ok(space>=14)
    }
    if (ad) {
      const next=packages()
      await p.locator('.school-summary').click()
      const response=await next
      assert.ok(response.request().headers().authorization)
      assert.equal(response.status(),200)
      await p.locator('.school-row').first().waitFor()
      assert.equal(await p.locator('.error-card').count(),0)
      console.log('Ad and school picker packages authenticated, schools visible on first load')
    }
  }
  const seed = String.raw`
    use App\Models\User;
    use App\Modules\SecondHand\Models\SecondHandItem;
    use App\Modules\SecondHand\Models\SecondHandOrder;
    $me=User::findOrFail(App\Modules\Legal\Models\UserLegalConsent::latest('id')->first()->user_id);
    $campus=App\Modules\Campus\Models\Campus::where('status','active')->firstOrFail();
    $me->update(['campus_id'=>$campus->id]);
    $peer=User::factory()->create(['nickname'=>'聊天同学','status'=>'active','campus_id'=>$campus->id]);
    $third=User::factory()->create(['status'=>'active','campus_id'=>$campus->id]);
    $file=App\Modules\Upload\Models\UploadedFile::create([
      'owner_user_id'=>$peer->id,'purpose'=>'avatar','original_name'=>'test.png','extension'=>'png',
      'declared_mime'=>'image/png','detected_mime'=>'image/png','declared_size'=>8,'actual_size'=>8,
      'sha256'=>hash('sha256','test'),'disk'=>'s3','quarantine_path'=>'avatar/test.png','status'=>'clean',
      'idempotency_key_hash'=>hash('sha256','test'),'ticket_expires_at'=>now()->addHour(),'uploaded_at'=>now(),'scanned_at'=>now()]);
    $peer->update(['avatar_file_id'=>$file->id]);
    $c=App\Modules\Chat\Models\ChatConversation::create(['user_a_id'=>$me->id,'user_b_id'=>$peer->id]);
    App\Modules\Chat\Models\ChatMessage::create(['conversation_id'=>$c->id,'sender_id'=>$peer->id,'type'=>'text','content'=>'你好']);
    foreach ([[$me,$peer,'买入教材'],[$peer,$me,'卖出书包'],[$me,$third,'无关订单'],[null,$peer,'在售篮球']] as [$buyer,$seller,$title]) {
      $key=hash('sha256',$title);
      $item=SecondHandItem::create(['campus_id'=>$campus->id,'seller_user_id'=>$seller->id,'title'=>$title,'price'=>1200,'status'=>$buyer?'sold':'on_sale','audit_status'=>'approved','idempotency_key_hash'=>$key]);
      if ($buyer) SecondHandOrder::create(['buyer_user_id'=>$buyer->id,'seller_user_id'=>$seller->id,'item_id'=>$item->id,'title_snapshot'=>$title,'price'=>1200,'status'=>'completed','idempotency_key_hash'=>$key]);
    }
    echo json_encode([$c->public_id,$file->public_id]);
  `
  const [id,file]=JSON.parse(php(seed))
  await p.route(url=>url.pathname.endsWith('/avatars/'+file),route=>route.fulfill({contentType:'image/svg+xml',body:'<svg xmlns="http://www.w3.org/2000/svg" width="40" height="40"><circle cx="20" cy="20" r="20" fill="green"/></svg>'}))
  await go(p,'chat/index')
  await p.locator('.conv .avatar img').first().waitFor({state:'attached'})
  assert.ok((await p.locator('.conv .avatar img').first().getAttribute('src')).includes(file))
  await p.locator('.conv').first().click()
  await p.locator('.line .face img').first().waitFor({state:'attached'})
  const response=p.waitForResponse(r=>r.url().includes('second-hand/orders?'))
  await p.getByText('＋ 关联闲置商品').click()
  assert.equal((await (await response).json()).data.pagination.total,1)
  await p.getByText('买入教材').first().waitFor()
  await p.getByText('我卖的',{exact:true}).click()
  await p.getByText('卖出书包').waitFor()
  await p.getByText('对方在售',{exact:true}).click()
  await p.getByText('在售篮球').waitFor()
  await p.getByText('我买的',{exact:true}).click()
  await p.getByText('买入教材').click()
  await p.locator('.chat-ctx').waitFor()
  await p.reload()
  await p.getByText('查看订单 ›').waitFor()
  await p.getByText('取消关联').click()
  await p.locator('.chat-ctx').waitFor({state:'detached'})
  assert.equal(php(String.raw`echo App\Modules\Chat\Models\ChatMessage::count();`),'1')
  assert.deepEqual(errors,[])
  console.log('Chat',!!id,'avatar URL, counterpart filter, buyer/seller/listing, restore, unpin, no sent messages OK')
}).catch(e=>{console.error(e.message.slice(0,450),e.stack.split('\n').slice(-3));process.exitCode=1})
