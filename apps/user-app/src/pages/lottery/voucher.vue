<template>
  <view class="sheet">
    <CampusReviewHeader :title="'中奖兑换券'" fallback="/pages/index/index" />
    <view v-if="code" class="voucher-paper">
      <view class="ticket-art">券</view>
      <view class="shop">{{ shop }}</view>
      <view class="title">{{ title }}</view>
      <view class="qr">
        <view v-for="(line,i) in cells" :key="i" class="line">
          <view v-for="(dark,j) in line" :key="j" :class="dark?'black':'white'" />
        </view>
      </view>
      <text selectable class="code">{{ code }}</text>
      <view>有效至 {{ until }}</view>
      <view class="notice">仅在用餐后向本店店员出示，请勿分享截图</view>
    </view>
    <view v-else>{{ message }}</view>
    <button @click="back">返回报名记录</button>
  </view>
</template>
<script setup lang="ts">
import CampusReviewHeader from '@/components/CampusReviewHeader.vue'
import {ref,computed} from 'vue'
import {onLoad,onShow,onHide,onUnload} from '@dcloudio/uni-app'
import qrcode from 'qrcode-generator'
import {apiRequest} from '@/api/http'
import {useAuthStore} from '@/stores/auth'
import {useModulesStore} from '@/stores/modules'
const auth=useAuthStore()
const modules=useModulesStore()
const moduleEnabled=computed(()=>modules.isEnabled('module_meal_draw'))
const title=ref(''),shop=ref(''),code=ref(''),until=ref(''),message=ref('正在验证餐券…')
let id=0,version=0,timer:ReturnType<typeof setInterval>|undefined
const cells=computed(()=>{
  if(!code.value)return []
  const qr=qrcode(1,'M')
  qr.addData(code.value,'Alphanumeric')
  qr.make()
  return Array.from({length:21},(_,i)=>Array.from({length:21},(_,j)=>qr.isDark(i,j)))
})
function back(){uni.navigateBack()}
function stop(){version++;clearInterval(timer);code.value=''}
onLoad(q=>{id=Number(q?.id)})
onShow(async()=>{
  stop()
  await modules.ensureReady()
  if(!moduleEnabled.value){message.value=modules.placeholder('module_meal_draw').title;return}
  const current=version
  async function refresh(){
    try{
      const res=await apiRequest<{items:{id:number;code?:string;expires_at:string;title:string;store:string;state:string}[]}>({path:'/meal-draws',accessToken:auth.accessToken})
      if(current!==version)return
      const item=res.items.find(x=>x.id===id)
      if(!item?.code){stop();message.value=item?.state==='redeemed'?'核销成功，请返回提交任务':'餐券不可用或已过期';return}
      code.value=item.code;title.value=item.title;shop.value=item.store;until.value=item.expires_at
    }catch{if(current===version){code.value='';message.value='验证失败，正在重试'}}
  }
  void refresh()
  timer=setInterval(refresh,6000)
})
onHide(stop)
onUnload(stop)
</script>
<style scoped>
.sheet{text-align:center;padding:80rpx 32rpx;color:#54220e;min-height:90vh;font-size:26rpx}
.title,.code{font-weight:bold;font-size:40rpx}
.qr{box-sizing:content-box;width:420rpx;height:420rpx;margin:40rpx auto;padding:84rpx;background:white}
.line{display:flex;height:20rpx}
.black,.white{flex:none;width:20rpx;height:20rpx}
.black{background:black}
.notice{margin:36rpx auto;color:#98421d}
button{background:#a5370c;color:white;border-radius:50rpx}
</style>
<style scoped>
.sheet{color:#16291e;box-sizing:border-box;padding:68rpx 28rpx;min-height:100vh}
.voucher-paper{background:white;padding:40rpx 20rpx;border-radius:34rpx;box-shadow:0 12rpx 42rpx #0c533413}
.sheet .shop{color:#00834d;font-weight:700}
.sheet .qr{margin:34rpx auto;background:white}
.sheet .code{display:block;border-top:2rpx dashed #d4eade;padding-top:34rpx;margin-bottom:12rpx;letter-spacing:2rpx}
.sheet .notice{color:#66766c;margin-bottom:10rpx}
.sheet button{background:linear-gradient(105deg,#00bc69,#009c55);border-radius:50rpx;color:#fff;margin-top:36rpx}
</style>

<style scoped>
.sheet{background:#f4f8f5 url('/static/task-v2/sky.jpg') center top / 100% 240rpx no-repeat;padding-top:0;box-sizing:border-box;min-height:100vh}.ticket-art{background:#ff9427;color:white;font-size:50rpx;line-height:98rpx;margin:auto;width:126rpx;height:98rpx;border-radius:16rpx;margin-bottom:18rpx}.sheet .voucher-paper{border-radius:28rpx;padding:40rpx 28rpx}.sheet .qr{margin:36rpx auto}.sheet .code{font-size:34rpx;letter-spacing:2rpx}
</style>

<style scoped>
.sheet{display:flex;flex-direction:column;align-items:stretch;padding-bottom:calc(32rpx + env(safe-area-inset-bottom))}
.sheet .voucher-paper{margin-bottom:30rpx}
.sheet button{margin-top:auto;width:100%;min-height:88rpx;line-height:88rpx}
.sheet .ticket-art{width:172rpx;height:98rpx;line-height:98rpx;border-radius:15rpx;background:linear-gradient(115deg,#ffbb3f,#ff8116)}
</style>
