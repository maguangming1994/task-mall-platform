const assert=require('node:assert/strict')
module.exports=async({page,php,quantity})=>{
 const order=php("echo DB::table('orders')->sole()->public_id;")
 const url='http://127.0.0.1:5173/#/pages/order-detail/index?id='+order
 const sold=()=>php("echo DB::table('card_key_items')->where('status','sold')->count();")
 assert.equal(sold(),String(quantity))
 await page.addInitScript(()=>{
   // Exercise the H5 clipboard callbacks without writing to the OS clipboard.
   window.copyCount=0
   const copy=()=>{if(window.denyCopy)return false;window.copyCount++;return true}
   document.execCommand=copy
   Object.defineProperty(navigator,'clipboard',{value:{writeText:async()=>{if(!copy())throw Error('denied')}}})
 })
 await page.goto('about:blank')
 const detail=page.waitForResponse(r=>new URL(r.url()).pathname.endsWith('/orders/'+order))
 await page.goto(url)
 const snapshot=await (await detail).json()
 snapshot.data.fulfillments=[]
 const blocks=page.locator('.key-block')
 await blocks.first().waitFor()
 assert.equal(await blocks.count(),quantity)
 for(let i=0;i<quantity;i++){
   const block=blocks.nth(i)
   const toggle=block.getByText('显示',{exact:true}).first()
   const masked=block.getByText('••••••',{exact:true})
   const n=await masked.count()
   assert.ok(n>0)
   await toggle.click()
   assert.equal(await masked.count(),n-1)
   await block.getByText('隐藏',{exact:true}).first().click()
   await block.locator('.key-copy').click()
   await block.getByText(/已复制到剪贴板/).waitFor()
 }
 assert.equal(await page.evaluate(()=>window.copyCount),quantity)
 await page.reload()
 await blocks.first().waitFor()
 assert.equal(await blocks.count(),quantity)
 assert.equal(sold(),String(quantity))
 await page.evaluate(()=>{window.denyCopy=true})
 await blocks.first().locator('.key-copy').click()
 await page.getByText('复制失败，请重试').waitFor()
 console.log('D21 mask/reveal/copy/reload/denied OK',quantity)
 // Use the real order schema without delivery data for exceptional UI states.
 snapshot.data.status='pending_fulfillment'
 await page.route('**/orders/'+order,route=>route.fulfill({json:snapshot}))
 await page.reload()
 await page.getByText('卡密尚未交付',{exact:true}).waitFor()
 assert.equal(await blocks.count(),0)
 snapshot.data.card_key_stockout_at=new Date().toISOString()
 await page.locator('.key-refresh').click()
 await page.getByText('卡密补货中，超时将自动原路退款').waitFor()
 assert.equal(await blocks.count(),0)
 assert.equal(await page.locator('.key-refresh').count(),0)
 console.log('D21 simulated pending and stockout OK')
}
