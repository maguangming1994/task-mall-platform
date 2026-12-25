<template>
  <view class="wrap" :class="{hasRecords:!detail && tab==='可报名',joining:detail&&visible.length&&!visible[0].state,staff:tab==='店员核销'}">
    <CampusReviewHeader :title="detail?'活动详情':tab==='店员核销'?'店员核销':'霸王餐抽奖'" fallback="/pages/index/index" />
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_meal_draw" />
    <template v-else>

    <view v-if="blocked" class="rules">报名受限 · {{ blocked }}，可在报名记录申诉</view>
    <view v-if="!detail" class="tabs">
      <view v-for="t in tabs" :key="t" :class="{selected: tab===t}" @click="tab=t">{{ t }}</view>
      <view @click="load">刷新</view>
    </view>
    <view v-if="!detail" class="section-label">{{tab==='店员核销'?'门店核销与统计':tab==='可报名'?'本校活动 · 正在报名':tab}}</view>
    <button v-if="!detail && tab==='可报名' && !error" class="my-records" @click="tab='我的报名'">查看报名记录</button>
    <view v-if="error" class="card">
      {{ error }}
      <button v-if="needsConsent" @click="consent">阅读任务协议</button>
    </view>
    <template v-else-if="tab==='店员核销'">
      <view v-for="s in stores" :key="s.public_id" class="card">
        <text class="title">{{ s.name }}</text>
        <!-- #ifdef MP-WEIXIN -->
        <button @click="scan(s)">扫码填入券码</button>
        <!-- #endif -->
        <view class="staff-note">请核对门店和用餐情况，核销后券码不可重复使用。</view>
        <input v-model="codes[s.public_id]" maxlength="16" placeholder="输入顾客的 16 位券码" />
        <button :disabled="busy || codes[s.public_id]?.length!==16" @click="redeem(s)">确认已用餐并核销</button>
        <view v-for="a in stats.filter(x=>x.shop===s.public_id)" :key="a.id" class="rules">
          <text class="strong">{{ a.title }}</text>
          <view class="meter"><view :style="{width:(a.used ? Math.min(100,a.completed/a.used*100) : 0)+'%'}" /></view>
          <view>报名 {{ a.total }} · 发券 {{ a.won }} · 核销 {{ a.used }}</view>
          <view>完成 {{ a.completed }} · 完成率 {{ a.used>0 ? Math.round(a.completed/a.used*100)+'%' : '—' }}</view>
        </view>
      </view>
    </template>
    <template v-else>
      <view v-if="!visible.length" class="card">{{ loading ? '加载中…' : detail ? '活动已结束或当前校区不可见' : tab==='可报名' ? '暂时没有可报名的活动' : '还没有报名记录' }}</view>
      <view v-for="d in visible" :key="d.id" class="card" :class="{compact:!detail&&!d.state,expanded:!!detail}">
        <view v-if="!detail&&!d.state" class="meal-tile" @click="details(d.id)">
          <image v-if="d.cover" class="dish" :src="d.cover" mode="aspectFill"/>
          <view class="dish-copy">
            <view class="title">{{ d.title }}</view>
            <view class="time">{{ d.store }}</view>
            <view class="tag">{{ d.mode==='instant'?'即时报名 · 中奖率 '+d.chance+'%':'统一开奖' }} · {{d.quota}} 个名额</view>
            <view class="time">{{d.draw_at}} {{ d.mode==='instant'?'截止':'开奖' }}</view>
          </view>
          <view class="dish-actions"><text class="dish-price">{{ d.price_cents?'原价 ¥'+(d.price_cents/100).toFixed(2)+' · ':'' }}中奖免费</text><button @click.stop="details(d.id)">查看详情 ›</button></view>
        </view>
        <template v-else>
        <image v-if="d.cover" class="cover" :class="{thumb:detail}" mode="aspectFill" :src="d.cover" @click="preview(d.cover)" />
        <view class="row"><text class="tag">{{ d.mode==='instant' ? '报名即抽 · 中奖率 '+d.chance+'%' : '统一开奖' }}</text><text>{{ labels[d.state] || d.quota+' 个名额' }}</text></view>
        <view class="row"><view class="title">{{ d.title }}</view>
          <text v-if="!detail" class="strong" @click="details(d.id)">活动详情 ›</text>
        </view>
        <view v-if="detail" class="rules">
          <view class="strong">如何参加</view>
          <view>1. 免费报名，每人一次，共 {{ d.quota }} 个名额。</view>
          <view>2. {{ d.mode==='instant'?'立即查看结果，名额用完即止。':'报名截止后统一随机开奖，请刷新查看。' }}</view>
          <view>3. 中奖后到指定门店用餐，餐后出示券码。</view>
          <view>4. 提交图文凭证，由平台审核。</view>
        </view>
        <view v-if="d.price_cents" class="strong">原价 ¥{{ (d.price_cents/100).toFixed(2) }} · 中奖免费</view>
        <view class="store">
          <view class="strong">{{ d.store }}</view>
          <view v-if="d.address || (d.latitude && d.longitude)" class="row" @click="locate(d)">
            <text>{{ d.address || '查看门店位置' }}</text>
            <text class="link">{{ d.latitude && d.longitude ? '导航 ›' : '复制地址 ›' }}</text>
          </view>
          <view v-else class="time">门店暂未提供地址</view>
        </view>
        <view v-if="d.rules" class="rules">{{ d.rules }}</view>
        <view v-if="d.reserve_hours">每轮券有效 {{ d.reserve_hours }} 小时，最晚不超过活动截止。逾期随机递补。</view>
        <view v-if="d.win_limit">近 30 天平台霸王餐中奖满 {{ d.win_limit }} 次不可再中</view>
        <view class="time">{{ d.mode==='instant' ? '报名截止' : '开奖时间' }} {{ d.draw_at }}</view>
        <view class="time">用餐核销截止 {{ d.expires_at }}</view>
        <view class="rules"><text class="strong">餐后任务</text><view>{{ d.requirements }}</view>
          <view class="time">核销或退回后 {{ d.hours }} 小时内交图文。首次逾期限制下一场，多次逾期限制报名，审核通过可恢复。</view>
          <view v-if="d.due_at && ['redeemed','returned'].includes(d.state)" class="strong">提交截止 {{ d.due_at }}</view>
        </view>
        <view v-if="d.decision">申诉结果 · {{ d.decision }}</view>
        <view v-else-if="d.appeal">申诉处理中</view>
        <button v-else-if="d.state && (blocked || (d.overdue_at && !d.waived_at && d.state!=='approved'))" @click="appeal(d)">申请解除限制</button>
        <button v-if="!d.state" class="join-action" :disabled="busy" @click="join(d)">免费报名{{ d.mode==='instant' ? '并抽奖' : '' }}</button>
        <view v-if="d.state==='joined'">开奖后请刷新查看结果</view>
        <view v-if="d.code" class="ticket">
          <view>用餐后向本店店员出示，核销后刷新</view>
          <button @click="ticket(d.id)">出示兑换二维码</button><text selectable class="code">{{ d.code }}</text>
        </view>
        <template v-if="['redeemed','returned'].includes(d.state)">
          <view v-if="d.feedback">请补交 · {{ d.feedback }}</view>
          <textarea v-model="notes[d.id]" maxlength="1500" placeholder="按活动要求填写任务说明" />
          <view @click="upload(d.id)">
            <image v-if="files[d.id]" :src="files[d.id].previewUrl" mode="aspectFill" />
            <view>{{ files[d.id] ? '更换图片' : '＋ 上传凭证图片' }}</view>
          </view>
          <button :disabled="busy || !notes[d.id]?.trim() || !files[d.id]" @click="submit(d.id)">提交平台审核</button>
        </template>
        </template>
      </view>
    </template>
    </template>
  </view>
</template>
<script setup lang="ts">
import CampusReviewHeader from '@/components/CampusReviewHeader.vue'
import { computed, reactive, ref } from 'vue'
import { onLoad, onShow, onPullDownRefresh } from '@dcloudio/uni-app'
import { apiRequest } from '@/api/http'
import { chooseAndUploadPrivateImage } from '@/api/upload'
import { useAuthStore } from '@/stores/auth'
import { useModulesStore } from '@/stores/modules'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
type Shop={public_id:string;name:string}
type Draw={cover?:string;price_cents?:number;latitude?:number;longitude?:number;rules?:string;hours:number;reserve_hours?:number;win_limit?:number;due_at?:string;overdue_at?:string;waived_at?:string;appeal?:string;decision?:string;id:number;title:string;mode:string;chance:number;quota:number;state:string;store:string;address:string;draw_at:string;expires_at:string;requirements:string;code?:string;feedback?:string}
const auth=useAuthStore()
const modules=useModulesStore()
const moduleEnabled=computed(()=>modules.isEnabled('module_meal_draw'))
const detail=ref(0)
onLoad(q=>{
  if(q?.activity){
    detail.value=Number(q.activity)
    uni.setNavigationBarTitle({title:'霸王餐活动详情'})
  }
})
function details(id:number){uni.navigateTo({url:'/pages/lottery/meal?activity='+id})}
const stats=ref<{id:number;shop:string;title:string;total:number;won:number;used:number;completed:number}[]>([])
const blocked=ref('')
function preview(url:string){uni.previewImage({urls:[url]})}
function locate(d:Draw){
  if(d.latitude && d.longitude)uni.openLocation({latitude:Number(d.latitude),longitude:Number(d.longitude),name:d.store,address:d.address})
  else if(d.address)uni.setClipboardData({data:d.address})
}
function ticket(id:number){uni.navigateTo({url:'/pages/lottery/voucher?id='+id})}
function scan(s:Shop){
  uni.scanCode({onlyFromCamera:true,success:r=>{
    if(/^[A-F0-9]{16}$/.test(r.result))codes[s.public_id]=r.result
    else uni.showToast({title:'无效餐券',icon:'none'})
  }})
}
function appeal(d:Draw){
  uni.showModal({title:'申诉说明',editable:true,placeholderText:'请说明原因',success:r=>{
    const appeal=r.content?.trim()
    if(r.confirm && appeal)run(async()=>{await post(d.id+'/appeal',{appeal});await load()})
  }})
}
const needsConsent=ref(false)
function consent(){
  uni.navigateTo({url:'/pages/legal-consent/index?scope=task&returnUrl='+encodeURIComponent('/pages/lottery/meal')})
}
const tab=ref('可报名'), busy=ref(false), loading=ref(false), error=ref('')
const items=ref<Draw[]>([]), stores=ref<Shop[]>([])
const notes=reactive<Record<number,string>>({}), codes=reactive<Record<string,string>>({})
const files=reactive<Record<number,{fileId:string;previewUrl:string}>>({})
const labels:Record<string,string>={sold:'名额已满',waiting:'候补中',joined:'等待开奖',won:'已中奖 · 待核销',expired:'餐券已过期',lost:'未中奖',redeemed:'待交任务',returned:'待补交',pending:'审核中',approved:'任务已完成'}
const tabs=computed(()=>stores.value.length?['可报名','我的报名','店员核销']:['可报名','我的报名'])
const visible=computed(()=>items.value.filter(d=>detail.value?d.id===detail.value:tab.value==='可报名'?!d.state:!!d.state&&d.state!=='sold'))
let version=0
async function load(){
  const current=++version
  loading.value=true
  try{
    const data=await apiRequest<{items:Draw[];stores:Shop[];stats:typeof stats.value;blocked:string}>({path:'/meal-draws',accessToken:auth.accessToken})
    if(current!==version)return
    items.value=data.items
    stores.value=data.stores
    stats.value=data.stats||[]
    blocked.value=data.blocked||''
    if(detail.value && items.value.some(d=>d.id===detail.value && d.state))tab.value='我的报名'
    if(!tabs.value.includes(tab.value))tab.value='可报名'
    error.value=''
    needsConsent.value=false
  }catch(e:any){
    if(current===version){
      needsConsent.value=e.code==='LEGAL_DOCUMENT_CONSENT_REQUIRED'
      error.value=e.message||'加载失败，请刷新'
    }
  }
  finally{if(current===version)loading.value=false;uni.stopPullDownRefresh()}
}
onShow(async()=>{
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  await load()
})
onPullDownRefresh(async()=>{
  // 与 onShow 一致：模块关闭时下拉刷新也不能绕过门禁去请求活动接口。
  await modules.ensureReady()
  if(!moduleEnabled.value){uni.stopPullDownRefresh();return}
  await load()
})
async function run(fn:()=>Promise<void>){
  if(busy.value)return
  busy.value=true
  try{await fn()}catch(e:any){uni.showToast({title:e.message||'操作失败，请刷新',icon:'none'})}
  finally{busy.value=false}
}
function post(path:string,data:Record<string,string>){
  return apiRequest({path:'/meal-draws/'+path,method:'POST',accessToken:auth.accessToken,data})
}
function join(d:Draw){
  uni.showModal({title:'确认报名',content:'已阅读用餐规则与逾期限制，同意核销后'+d.hours+'小时内提交图文。'+d.requirements,confirmText:'同意报名',success:r=>{
    if(r.confirm)run(async()=>{await post(d.id+'/join',{});tab.value='我的报名';await load()})
  }})
}
function redeem(s:Shop){
  const code=codes[s.public_id].trim()
  uni.showModal({title:s.name,content:'确认顾客已用餐？核销后券码不可再用。',success:r=>{
    if(r.confirm)run(async()=>{await post('redeem',{code,store:s.public_id});codes[s.public_id]='';await load();uni.showToast({title:'核销成功'})})
  }})
}
function upload(id:number){
  run(async()=>{files[id]=await chooseAndUploadPrivateImage(auth.accessToken!,'task_submission')})
}
function submit(id:number){
  run(async()=>{await post(id+'/submit',{note:notes[id].trim(),proof:files[id].fileId});delete files[id];delete notes[id];await load()})
}
</script>
<style scoped>
.wrap{background:#f6f5f1;min-height:100vh;padding:28rpx;color:#34241c;font-size:26rpx;line-height:1.65}
.hero,.card{padding:32rpx;border-radius:28rpx;background:white;margin-bottom:22rpx;overflow-wrap:anywhere}
.hero{background:linear-gradient(115deg,#8d2b0e,#ce521f);color:#fff4df}
.title{font-weight:750;font-size:36rpx;margin-top:16rpx}
.hero .title{font-size:46rpx}
.tabs,.row{display:flex;justify-content:space-between;align-items:center}
.tabs{padding:10rpx 6rpx 28rpx;color:#766960}
.selected,.strong{font-weight:bold;color:#a83810}
.tag,.ticket,.rules{background:#fff3df;color:#843010;border-radius:16rpx;padding:6rpx 16rpx}
.time{color:#736962;font-size:24rpx}
.ticket,.rules,input,textarea{padding:22rpx;margin:20rpx 0}
.ticket{text-align:center}
.code{font-size:36rpx;letter-spacing:3rpx;font-weight:bold}
.rules,input,textarea{background:#f8f7f4;color:#43382f;white-space:pre-wrap;border-radius:16rpx}
textarea{width:auto;height:160rpx}
button{border-radius:50rpx;background:#ab360e;color:white;font-size:29rpx;margin-top:24rpx}
image{width:150rpx;height:150rpx;border-radius:16rpx}
.cover{width:100%;height:294rpx;border-radius:20rpx;margin-bottom:16rpx}
.selected{border-bottom:5rpx solid #ab360e}
.time{margin-top:6rpx}
.store{margin:20rpx 0;padding:18rpx 0;border-top:1px solid #f0e7da;border-bottom:1px solid #f0e7da}
.row{gap:16rpx}
.link,.row>.strong{flex:none;color:#9a3716;font-weight:600}
.row>.title{min-width:0}
.card{border:1px solid #f1e4d0;box-shadow:0 6rpx 22rpx rgba(75,38,10,.04)}
.wrap{padding-bottom:calc(36rpx + env(safe-area-inset-bottom))}
@media(max-width:360px){.wrap{padding:12px;font-size:14px}.card{padding:14px}.time{font-size:13px}.tabs{font-size:13px}.title{font-size:18px}button{font-size:15px}}
</style>
<style scoped>
.wrap.staff{background:linear-gradient(180deg,#d9f6ed 0,#f4f8f6 350rpx);min-height:100vh;box-sizing:border-box;color:#162d23}
.staff .hero{background:linear-gradient(120deg,#077c55,#0ab56c);color:white;border-radius:28rpx}
.staff .hero .title{color:white}.staff .card{background:#fff;border:0;border-radius:28rpx;box-shadow:0 6rpx 20rpx #16523409;padding:32rpx}
.staff .card button{background:linear-gradient(120deg,#00bc70,#009d58);color:white;border-radius:50rpx}
.staff .card button[disabled]{opacity:.55}
.staff .card input{background:#f4f8f6;border:0;border-radius:18rpx;padding:24rpx;margin:24rpx 0}
.staff .rules{background:#f3faf6;color:#234637;border-radius:20rpx;padding:24rpx;margin-top:24rpx}
.staff .staff-note{color:#65776c;font-size:25rpx;line-height:1.6}
.staff .rules .strong{color:#00834b}
.staff .meter{height:10rpx;background:#dbeee3;border-radius:10rpx;overflow:hidden;margin-top:18rpx}
.staff .meter view{height:100%;background:#00ad60}
</style>
<style scoped>
.wrap:not(.staff){background:#f4f8f5 url('/static/task-v2/sky.jpg') center top / 100% 260rpx no-repeat;box-sizing:border-box}
.wrap:not(.staff) .hero{background:none;color:#123624;padding:36rpx 8rpx 24rpx}
.wrap:not(.staff) .tabs{background:#fff;border-radius:28rpx;padding:24rpx;margin-bottom:20rpx;color:#617167}
.wrap:not(.staff) .selected,.wrap:not(.staff) .strong{color:#00884e}
.wrap:not(.staff) .card{border:0;box-shadow:0 6rpx 21rpx #1736230c}
.wrap:not(.staff) .tag,.wrap:not(.staff) .rules,.wrap:not(.staff) .ticket{background:#ecfaf2;color:#175738}
.wrap:not(.staff) .cover{width:100%;height:306rpx;border-radius:20rpx;margin-bottom:18rpx}
.wrap:not(.staff) button:not([disabled]){background:linear-gradient(105deg,#00bc69,#009c55);border-radius:50rpx;color:#fff}
.wrap:not(.staff) .row .title{font-size:33rpx;flex:1}
.wrap:not(.staff) .store{border-color:#e4efe8}
.wrap:not(.staff) .link{color:#00884e}
.wrap:not(.staff) .hero{background:linear-gradient(90deg,#fffffffa,#ffffffce 70%,#ffffff55);padding:26rpx 24rpx}
</style>
<style scoped>
.wrap .hero{margin-bottom:14rpx}
.wrap:not(.staff) .card.compact{padding:28rpx}
.meal-tile{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:20rpx}
.meal-tile .dish{grid-row:1;grid-column:2;width:182rpx;height:182rpx;border-radius:24rpx}
.dish-copy{grid-column:1;grid-row:1;min-width:0}
.dish-copy .title{font-size:32rpx;margin:0;line-height:1.4}
.dish-copy .tag{display:inline-block;font-size:22rpx;margin:10rpx 0;padding:4rpx 10rpx}
.dish-actions{grid-column:1/-1;display:flex;align-items:center;justify-content:space-between;border-top:1px solid #eef2ee;padding-top:20rpx}
.dish-price{color:#ed621f;font-size:25rpx;font-weight:700}
.wrap .dish-actions button{width:auto;font-size:25rpx;line-height:68rpx;height:68rpx;padding:0 28rpx;margin:0}
.wrap:not(.staff) .expanded .cover{height:245rpx}
.wrap:not(.staff) .expanded .rules{background:#f5f8f5;border-radius:18rpx;padding:22rpx;line-height:1.85}
.wrap .tabs .selected{border-bottom:5rpx solid #00ad60}


.wrap:not(.staff) .expanded .cover.thumb{float:right;width:132rpx;height:132rpx;margin:0 0 20rpx 22rpx}
.wrap .expanded .row{gap:12rpx;flex-wrap:wrap}
.wrap .expanded .rules{clear:both;margin:22rpx 0}
.wrap.joining{padding-bottom:calc(170rpx + env(safe-area-inset-bottom))}
.expanded .join-action{position:fixed;bottom:calc(26rpx + env(safe-area-inset-bottom));left:28rpx;right:28rpx;width:auto;z-index:5;box-shadow:0 0 0 30rpx white}
</style>

<style scoped>

.wrap:not(.staff){background:#f4f8f5 url('/static/task-v2/sky.jpg') center top / 100% 240rpx no-repeat;padding-top:0;box-sizing:border-box;color:#162b21}
/* staff 保留自己的绿色渐变，这里只补齐布局，避免背景被上面这条选择器覆盖。 */
.wrap.staff{padding-top:0;box-sizing:border-box;color:#162d23}
.wrap .tabs{display:flex;align-items:center;background:#fff;padding:0;border-radius:26rpx;box-shadow:0 4rpx 0 #112d1910;justify-content:space-around}
.wrap .tabs>view{position:relative;line-height:98rpx;padding:0;font-size:27rpx;color:#68756e}
.wrap .tabs .selected{border:0;color:#009b52;font-weight:700}
.selected:after{content:'';position:absolute;bottom:10rpx;left:20%;width:60%;height:6rpx;border-radius:8rpx;background:#00b865}
.section-label{font-size:30rpx;font-weight:700;line-height:1.15;border-left:6rpx solid #00b96c;padding-left:14rpx;margin:40rpx 6rpx 24rpx}
.wrap .card{border:0;box-shadow:0 4rpx 0 #132f1c0c;border-radius:28rpx}
.wrap:not(.staff) .expanded .cover.thumb{float:left;margin:0 24rpx 24rpx 0}
.wrap .expanded .rules .strong{border-left:6rpx solid #00b96c;padding-left:14rpx}
.wrap .meal-tile .dish{width:200rpx;height:200rpx;border-radius:20rpx}

</style>

<style scoped>
.wrap.hasRecords{padding-bottom:calc(158rpx + env(safe-area-inset-bottom))}
.wrap .my-records{position:fixed;left:32rpx;right:32rpx;bottom:calc(26rpx + env(safe-area-inset-bottom));z-index:8;margin:auto;width:calc(100% - 64rpx);height:88rpx;line-height:88rpx;border-radius:48rpx;background:linear-gradient(115deg,#00bd70,#009955);color:white;box-shadow:0 0 0 32rpx #f4f8f5}
.wrap .dish-copy{background:#edfaf3;border-radius:18rpx;padding:18rpx}
.wrap .dish-actions .dish-price{color:#ea561d;font-size:28rpx}
.wrap.staff .card .rules{background:#f5faf6;border-radius:18rpx;margin-top:24rpx;padding:24rpx}
</style>