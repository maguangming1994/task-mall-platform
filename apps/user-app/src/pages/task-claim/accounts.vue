<template>
 <view class="multi">
    <CampusReviewHeader :title="batch?'批次交单':taskId?'选择账号':'我的平台账号'" fallback="/pages/index/index" />
  <view class="hero">
   <view v-if="batch||taskId" class="batch-emblem"><image src="/static/task-v2/note.jpg" mode="aspectFill"/><text>{{ batch?paid+' / '+orders.length+' 份已发放':'已选 '+selected.length+' 份' }}</text></view>
   <view v-if="batch" class="big">{{ batch ? orders[0]?.title || '批次详情' : taskId ? '选择接单账号' : '我的平台账号' }}</view>
   <view v-if="batch">共 {{ orders.length }} 份 · 已通过 {{ approved }} 份 · 已发放 {{ paid }} 份</view>
   <view v-else-if="taskId">{{ platformName(rule.platform) }} · 最低 {{ rule.followers }} 粉丝 · 本次最多 {{ limit }} 份</view>
   <view v-else>实名登记后，每个平台账号独立审核</view>
  </view>
  <view v-if="error" class="box warn" @click="load">{{ error }} · 点击刷新</view>
  <view v-if="busy" class="box">正在处理…</view>
  <template v-if="batch">
   <view class="filters">
    <text v-for="f in filters" :key="f" class="batch-filter" :class="{active:filter===f}" @click="filter=f">{{ f }} {{ counts[f] }}</text>
   </view>
   <view v-if="!visible.length&&!busy&&!error" class="box">当前筛选下没有任务</view>
   <view v-for="o in visible" :key="o.id" class="box batch-order" @click="detail(o.id)">
    <view class="row"><text>{{ o.sequence }} · {{ o.account.nickname }}</text><text class="link">{{ o.group==='待补交'?'去补交':o.status==='claimed'&&!o.can_submit?'查看详情':state(o.status) }} ›</text></view>
    <view class="sub">{{ platformName(o.account.platform) }} · {{ o.account.handle }}</view>
    <view class="sub">第 {{ o.sequence }} 份素材与交单材料 · {{ reward(o) }}</view>
    <view v-if="o.can_submit&&o.deadline" class="sub">交单截止 {{ localTime(o.deadline) }}</view>
   </view>
  </template>
  <template v-else>
   <view v-if="taskId" class="box">
    <view v-if="!limit&&!busy&&!error" class="warn">{{ capacity>0?'暂无符合条件且本周期未接单的账号':'当前不可领取，请返回任务详情查看条件和剩余名额' }}</view>
    <view class="row">领取份数 <button v-if="limit" class="select-all" :disabled="busy" @click="selectAll">选满 {{ limit }} 份</button></view>
    <view class="row"><button size="mini" @click="resize(-1)">−</button>{{ selected.length }} 份<button size="mini" @click="resize(1)">＋</button></view>
    <view class="sub">一号一份，每份独立领取素材、交单和结算。取消不返还本周期领取次数。</view>
   </view>
   <view v-for="a in rows" :key="a.id" class="box" :class="{chosen:selected.includes(a.id)}" @click="toggle(a)">
    <view class="row"><text class="account-name"><text class="initial">{{ (a.nickname||a.handle||'账').slice(0,1) }}</text>{{ a.nickname }}</text><text class="link">{{ selected.includes(a.id)?'✓ 已选择':label(a) }}</text></view>
    <view class="sub">{{ platformName(a.platform) }} · {{ a.handle }} · {{ a.followers }} 粉丝</view>
    <view v-if="a.status==='pending'" class="sub">请在账号主页简介暂填核验码 {{ a.challenge }}，审核后可移除。</view>
    <view v-if="a.status==='rejected'" class="warn">{{ a.note }}</view>
    <button v-if="!taskId && a.status==='rejected'" size="mini" @click.stop="revise(a)">修改后重新提交</button>
   </view>
   <view v-if="taskId" class="claim-dock"><button class="primary" :disabled="busy||!selected.length" @click="claim">确认领取 {{ selected.length }} 份素材与任务</button></view>
   <button v-if="taskId" @click="register">登记其他平台账号</button>
   <view v-else id="registration" class="box">
    <view class="big">{{ revision?'修改账号资料':'登记新账号' }}</view>
    <view v-if="revision" class="sub">原平台与账号 ID 保持不变。重提后请更换主页核验码。</view>
    <picker :disabled="!!revision" :range="names" @change="platform=platforms[Number($event.detail.value)]"><view class="line">{{ platformName(platform) }} ›</view></picker>
    <input v-model="form.handle" :disabled="!!revision" placeholder="平台账号 ID（不是昵称）" maxlength="64"/>
    <input v-model="form.nickname" placeholder="账号昵称" maxlength="80"/>
    <input v-model="form.homepage" placeholder="https:// 开头的主页链接" maxlength="500"/>
    <input v-model="form.followers" type="number" placeholder="粉丝数量" maxlength="10"/>
    <button class="primary" :disabled="busy" @click="save">{{ revision?'重新提交审核':'提交登记' }}</button>
    <button v-if="revision" :disabled="busy" @click="resetForm">取消修改</button>
   </view>
  </template>
 </view>
</template>
<script setup lang="ts">
import CampusReviewHeader from '@/components/CampusReviewHeader.vue'
import {computed,ref} from 'vue'
import {onLoad,onShow} from '@dcloudio/uni-app'
import {apiRequest} from '@/api/http'
import {getHallTask} from '@/api/tasks'
import {useAuthStore} from '@/stores/auth'
type Account={id:string;nickname:string;handle:string;homepage:string;platform:string;followers:number;used:boolean;status:string;challenge:string;note:string}
type Order={id:string;account:Account;title:string;status:string;reward_status:string;can_submit:boolean;deadline?:string}
const platforms=['xiaohongshu','douyin','kuaishou','wechat_channels'],names=['小红书','抖音','快手','视频号']
const platformName=(p:string)=>names[platforms.indexOf(p)]||p
const auth=useAuthStore(), platform=ref(platforms[0]),taskId=ref(''),batch=ref(''),busy=ref(false),error=ref('')
const empty=()=>({nickname:'',handle:'',homepage:'',followers:''})
const form=ref(empty()),rows=ref<Account[]>([]),orders=ref<Order[]>([]),selected=ref<string[]>([])
const approved=computed(()=>orders.value.filter(o=>o.status==='approved').length)
const paid=computed(()=>orders.value.filter(o=>o.reward_status==='delivered').length)
const filters=['全部','待交单','审核中','待补交','已通过','其他']
const filter=ref('全部')
function group(o:Order){
 if(o.can_submit)return o.status==='claimed'?'待交单':'待补交'
 if(['submitted','reviewing'].includes(o.status))return '审核中'
 return o.status==='approved'?'已通过':'其他'
}
const indexed=computed(()=>orders.value.map((o,i)=>({...o,sequence:i+1,group:group(o)})))
const counts=computed(()=>Object.fromEntries(filters.map(f=>[f,indexed.value.filter(o=>f==='全部'||o.group===f).length])))
const visible=computed(()=>indexed.value.filter(o=>filter.value==='全部'||o.group===filter.value))
function localTime(value:string){
 const d=new Date(value)
 return [d.getMonth()+1,d.getDate()].join('/')+' '+[d.getHours(),d.getMinutes()].map(n=>String(n).padStart(2,'0')).join(':')
}
function reward(o:Order){
 return ({delivered:'奖励已发放',delivery_failed:'奖励发放失败',partially_delivered:'奖励部分发放'} as Record<string,string>)[o.reward_status]||(o.status==='approved'?'查看奖励进度':'查看详情')
}
const rule=ref({platform:'',followers:0,limit:0}),capacity=ref(0)
const available=computed(()=>rows.value.filter(a=>a.status==='approved'&&!a.used&&a.followers>=rule.value.followers))
const limit=computed(()=>Math.max(0,Math.min(capacity.value,available.value.length)))
function label(a:Account){return a.status==='pending'?'待审核':a.status==='rejected'?'未通过':!taskId.value?'已审核':a.used?'本周期已接':a.followers<rule.value.followers?'粉丝不足':'可选择'}
function state(s:string){return ({claimed:'查看素材并交单',submitted:'待审核',reviewing:'审核中',rejected:'查看驳回意见',withdrawn:'已撤回',approved:'已通过',expired:'已过期',cancelled:'已取消',appealed:'申诉中',appeal_rejected:'申诉未通过'} as Record<string,string>)[s]||'查看详情'}
function detail(id:string){uni.navigateTo({url:'/pages/task-claim/index?id='+id})}
function register(){uni.navigateTo({url:'/pages/task-claim/accounts'})}
function toggle(a:Account){
 if(!taskId.value||!available.value.includes(a))return
 if(selected.value.includes(a.id))selected.value=selected.value.filter(id=>id!==a.id)
 else if(selected.value.length<limit.value)selected.value.push(a.id)
}
function resize(step:number){
 if(step<0)selected.value.pop()
 else {const a=available.value.find(a=>!selected.value.includes(a.id));if(a)toggle(a)}
}
function selectAll(){ if(!busy.value) selected.value=available.value.slice(0,limit.value).map(a=>a.id) }
onLoad(q=>{taskId.value=q?.task||'';batch.value=q?.batch||''})
onShow(()=>{void load()})
async function load(){
 error.value='';busy.value=true;selected.value=[]
 try{
  const accessToken=auth.accessToken
  if(!accessToken)throw Error('请先登录')
  if(batch.value){orders.value=(await apiRequest<{items:Order[]}>({path:'/task-batches/'+batch.value,accessToken})).items;return}
  const t=taskId.value?await getHallTask(taskId.value,accessToken):null
  if(t?.account_batch?.platform)rule.value=t.account_batch
  const result=await apiRequest<{items:Account[];taken:number}>({path:'/task-accounts'+(t?'?task='+t.id+'&cycle='+encodeURIComponent(t.cycle_key):''),accessToken})
  rows.value=result.items.filter(a=>!t||a.platform===rule.value.platform)
  capacity.value=t?.can_claim?Math.min(t.remaining_reward_slots,rule.value.limit-result.taken):0
  selected.value=selected.value.filter(id=>available.value.some(a=>a.id===id)).slice(0,limit.value)
 }catch(e){error.value=e instanceof Error?e.message:'加载失败'}finally{busy.value=false}
}
const revision=ref('')
function resetForm(){revision.value='';form.value=empty()}
function revise(a:Account){
 if(busy.value)return
 revision.value=a.id
 platform.value=a.platform
 form.value={nickname:a.nickname,handle:a.handle,homepage:a.homepage,followers:String(a.followers)}
 uni.pageScrollTo({selector:'#registration',duration:200})
}
async function save(){
 if(busy.value)return
 if(!form.value.handle.trim()||!form.value.nickname.trim()||!form.value.homepage.trim()||!form.value.followers)return uni.showToast({title:'请填完整账号资料',icon:'none'})
 busy.value=true
 try{
  await apiRequest({path:'/task-accounts',method:'POST',accessToken:auth.accessToken,data:{...form.value,revision:revision.value,platform:platform.value,followers:Number(form.value.followers)}})
  resetForm();await load()
  uni.pageScrollTo({scrollTop:0,duration:200})
 }catch(e){error.value=e instanceof Error?e.message:'登记失败'}finally{busy.value=false}
}
let key='',selection=''
async function claim(){
 if(busy.value||!selected.value.length)return
 busy.value=true
 const accounts=selected.value.slice()
 if(selection!==accounts.join(',')){selection=accounts.join(',');key='multi-'+Date.now()+'-'+Math.random().toString(36).slice(2)}
 try{
  const result=await apiRequest<{id:string}>({path:'/tasks/'+taskId.value+'/claims',method:'POST',accessToken:auth.accessToken,headers:{'Idempotency-Key':key},data:{accounts}})
  batch.value=result.id;await load()
 }catch(e){error.value=e instanceof Error?e.message:'领取失败，请核对我的任务'}finally{busy.value=false}
}
</script>
<style scoped>
.filters{display:flex;flex-wrap:wrap;gap:12rpx;margin:24rpx 0}
.batch-filter{background:#fff;color:#44536b;padding:14rpx 22rpx;border-radius:32rpx;font-size:25rpx}
.batch-filter.active{background:#194cb2;color:#fff}
.batch-order{overflow-wrap:anywhere}
.multi{min-height:100vh;background:#f3f6fa;padding:28rpx 26rpx 120rpx;color:#17283f;font-size:28rpx}
.hero,.box{border-radius:24rpx;padding:30rpx;margin-bottom:20rpx;background:white;overflow-wrap:anywhere}
.hero{background:#193d57;color:white;line-height:1.9}
.big{font-size:35rpx;font-weight:700;margin-bottom:12rpx}
.row{display:flex;align-items:center;justify-content:space-between;gap:14rpx;font-weight:600}
.row button{margin:18rpx 0}.link{color:#047b69;flex-shrink:0}
.sub{color:#63728a;font-size:25rpx;line-height:1.6;margin-top:12rpx}
.warn{color:#ad451f}.chosen{box-shadow:inset 0 0 0 3rpx #159480;background:#f3fffc}
.primary{background:#087c6c;color:white;margin:24rpx 0;border-radius:18rpx}
input,.line{padding:24rpx 8rpx;border-bottom:1px solid #edf0f4}
</style>
<style scoped>
.multi{background:#f4f8f5 url('/static/task-v2/sky.jpg') center top / 100% 260rpx no-repeat;padding-bottom:calc(140rpx + env(safe-area-inset-bottom))}
.multi .hero{background:none;color:#163729;padding:44rpx 16rpx}
.multi .hero .sub{color:#3e604d}
.multi .box{background:white;border-radius:26rpx;box-shadow:0 6rpx 18rpx #0b4f2809}
.multi .box.chosen{background:#ecfaf2;border-color:#00ad60}
.multi .box .link,.multi .select-all{color:#00884e}
.multi .batch-filter.active,.multi .primary:not([disabled]){background:linear-gradient(105deg,#00bc69,#009c55);border-radius:50rpx;color:#fff}
.multi .claim-dock{position:fixed;bottom:0;left:0;right:0;background:white;padding:18rpx 28rpx calc(18rpx + env(safe-area-inset-bottom));z-index:10}
.multi .claim-dock .primary{margin:0;width:100%}
.multi .hero{background:linear-gradient(90deg,#fffffffa,#ffffffe6 68%,#ffffff85);border-radius:28rpx;padding:32rpx;margin-bottom:18rpx}
</style>
<style scoped>
.multi .hero{margin-top:40rpx;background:white;padding:24rpx}
.batch-emblem{display:flex;align-items:center;gap:20rpx;font-size:36rpx;font-weight:750;color:#087949}
.batch-emblem image{width:84rpx;height:84rpx;border-radius:20rpx}
.multi .hero .big{font-size:28rpx;margin:12rpx 0}
.multi .box.batch-order{border-radius:0;margin:0;padding:30rpx;border-bottom:1px solid #eef2ef;box-shadow:none}
.multi .filters{padding:18rpx 0}
.account-name{display:flex;align-items:center;gap:14rpx;font-weight:700}
.initial{display:inline-block;text-align:center;background:#dff4e8;color:#096f41;width:54rpx;line-height:54rpx;border-radius:50%}
</style>

<style scoped>
.multi{background:#f4f8f5 url('/static/task-v2/sky.jpg') center top / 100% 240rpx no-repeat;padding-top:0;box-sizing:border-box}.multi .hero{padding:28rpx;background:white;border-radius:28rpx;box-shadow:0 4rpx 0 #112d1910}.multi .batch-emblem{font-size:34rpx;font-weight:700}.multi .hero>view:last-child{margin-top:18rpx;padding:12rpx;background:#effaf3;color:#24794c;border-radius:12rpx}
</style>
