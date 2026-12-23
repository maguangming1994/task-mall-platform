<template>
  <view class="sheet">
    <view v-if="code">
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
.sheet{text-align:center;background:#fff8e8;padding:80rpx 32rpx;color:#54220e;min-height:90vh;font-size:26rpx}
.title,.code{font-weight:bold;font-size:40rpx}
.qr{box-sizing:content-box;width:420rpx;height:420rpx;margin:40rpx auto;padding:84rpx;background:white}
.line{display:flex;height:20rpx}
.black,.white{flex:none;width:20rpx;height:20rpx}
.black{background:black}
.notice{margin:36rpx auto;color:#98421d}
button{background:#a5370c;color:white;border-radius:50rpx}
</style>