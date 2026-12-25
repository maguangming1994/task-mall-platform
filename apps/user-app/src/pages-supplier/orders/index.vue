<template>
 <view class="desk">
  <view v-if="!token" class="panel vendor-login">
   <view class="vendor-mark">校</view>
   <view class="vendor-sub">校园供应链 · 采购履约</view>
   <text class="title">供应商工作台</text>
   <text>成员账号</text>
   <input v-model="login" placeholder="供应商账号"/>
   <text>登录密码</text>
   <input v-model="password" password placeholder="密码"/>
   <text>供应商编号（多企业时填写）</text>
   <input v-model="code" placeholder="多企业账号请填写供应商编号"/>
   <button :disabled="busy" @click="run(signIn)">登录查看采购单</button>
  </view>
  <view v-else>
   <view class="line vendor-head"><view><text>{{ org }}</text><view class="vendor-caption">{{billing?'财务管理 · 结算与开票':'采购管理 · 履约与售后'}}</view></view><text @click="run(refresh)">刷新</text><text @click="run(exit)">退出</text></view>
   <view v-if="role==='owner'||role==='finance'" class="vendor-tabs">
     <text :class="{chosen:!billing}" @click="billing=false">采购单 {{orders.length}}</text>
     <text :class="{chosen:billing}" @click="billing=true">结算单 {{statements.length}}</text>
   </view>
   <view v-if="billing&&!busy&&!statements.length&&!error" class="panel">暂无结算单</view>
   <view v-if="!billing&&!busy&&!orders.length&&!error" class="panel">暂无采购单</view>
   <view v-for="s in (billing ? statements : [])" :key="s.public_id" class="panel">
    <text class="title">结算单 {{s.reference}}</text>
    <view class="vendor-value">¥{{((s.amount_cents-s.credit_cents)/100).toFixed(2)}}</view><view>到期 {{s.due_on}}</view>
    <view class="bill-line">冲减 <text>¥{{(s.credit_cents/100).toFixed(2)}}</text></view><view class="bill-line">保证金余额 <text>¥{{(s.deposit_balance_cents/100).toFixed(2)}}</text></view>
    <view>{{financeStatus[s.status]}} {{s.invoice}}</view>
    <view v-if="s.receipt">付款回执 {{s.receipt}}</view>
    <view v-if="s.refund_receipt">退款回执 {{s.refund_receipt}}</view>
    <view v-if="s.status==='issued'">
     <input v-model="invoices[s.public_id]" maxlength="80" placeholder="发票编号"/>
     <button :disabled="busy" @click="invoice(s.public_id)">登记发票</button>
    </view>
   </view>
   <view v-for="o in (billing ? [] : orders)"  :key="o.public_id" class="panel">
    <view class="line"><text class="title">采购单 · {{o.reference}}</text><text class="order-state">{{labels[o.status] || o.status}}</text></view>
    <view class="stock-caption">
     <image class="stock-icon"  :src="o.image_url && !brokenImages[o.public_id] ? o.image_url : '/static/supplier-parcel.svg'" @error="brokenImages[o.public_id]=true" mode="aspectFit" />
     <view><text class="stock-name">{{ o.product_name || '采购商品' }}</text>商品编号　{{o.sku}} · {{o.quantity}} 件<text v-if="o.return_units"> · 退货 {{o.return_units}} 件</text></view></view>
    <view v-if="o.tracking">物流单号 {{o.tracking}}</view>
    <view v-if="o.return_reason">退货原因 {{o.return_reason}}</view>
    <view v-if="available(o.status)">
     <input v-if="o.status==='accepted'" v-model="tracking[o.public_id]" maxlength="100" placeholder="填写物流单号"/>
     <button :disabled="busy" @click="confirmOrder(o)">{{steps[o.status][1]}}</button>
    </view>
   </view>
  </view>
  <text v-if="error">{{error}}</text>
 </view>
</template>
<script setup lang="ts">
import {ref} from 'vue'
import {onShow} from '@dcloudio/uni-app'
type Purchase={public_id:string,reference:string,image_url?:string|null,product_name?:string|null,sku:string,quantity:number,return_units?:number,status:string,tracking?:string,return_reason?:string}
const billing=ref(false)
// 记录加载失败的缩略图，避免直接改接口对象字段污染订单数据。
const brokenImages=ref<Record<string,boolean>>({})
const token=ref(''),org=ref(''),role=ref(''),login=ref(''),password=ref(''),code=ref(''),error=ref(''),busy=ref(false)
const statements=ref<Array<{public_id:string,reference:string,amount_cents:number,credit_cents:number,deposit_balance_cents:number,due_on:string,status:string,invoice?:string,receipt?:string,refund_receipt?:string}>>([])
const invoices=ref<Record<string,string>>({})
const financeStatus:Record<string,string>={voided:'已冲销',refund_due:'待退款',refunded:'已退款',issued:'待开票',invoiced:'已开票',processing:'处理中',failed:'付款失败',paid:'已登记付款'}
function invoice(id:string){
 uni.showModal({title:'登记发票',content:invoices.value[id]||'请核对发票编号',success:r=>{
 if(r.confirm)run(async()=>{await request('statements/'+id,{invoice:invoices.value[id]||''});await refresh()})
 }})
}
const orders=ref<Purchase[]>([]),tracking=ref<Record<string,string>>({})
const labels:Record<string,string>={disputed:'待裁决',retained:'退货驳回',placed:'待接单',accepted:'待发货',shipped:'待收货',received:'待对账',confirmed:'待复核',verified:'已复核',returning:'退货中',returned:'已退货',cancelled:'已取消'}
const steps:Record<string,string[]>={placed:['accept','确认接单','warehouse','operations'],accepted:['ship','确认发货','warehouse'],returning:['restock','确认退货入库','warehouse']}
const available=(s:string)=>steps[s]&&(role.value==='owner'||steps[s].slice(2).includes(role.value))
function clear(){billing.value=false;token.value='';statements.value=[];invoices.value={};orders.value=[];tracking.value={};org.value='';role.value=''}
async function request(path:string,data?:Record<string,string>){
 const base=import.meta.env.VITE_API_BASE_URL||'https://rwsc.jxgxnxs.cn/api/v1'
 const response=await uni.request({url:base+'/supplier/'+path,method:data?'POST':'GET',data,header:{Accept:'application/json',...(token.value?{Authorization:'Bearer '+token.value}:{})}})
 const result=response.data as any
 if(response.statusCode===401 || (response.statusCode===403 && path==='workspace'))clear()
 if(result?.code!=='OK')throw new Error(result?.message||'请求失败')
 return result.data
}
async function run(fn:()=>Promise<void>){
 if(busy.value)return
 busy.value=true;error.value=''
 try{await fn()}catch(e){error.value=e instanceof Error?e.message:'请检查网络后刷新'}finally{busy.value=false}
}
onShow(()=>{
 if(token.value&&!busy.value)return run(refresh)
})
async function refresh(){
 orders.value=[];statements.value=[]
 const info=await request('workspace')
 org.value=info.organization.name;role.value=info.role;if(!['owner','finance'].includes(role.value))billing.value=false
 if(!['owner','warehouse','operations','finance','support'].includes(role.value))throw new Error('当前岗位无采购权限')
 orders.value=(await request('purchases')).items
 if(['owner','finance'].includes(role.value))statements.value=(await request('statements')).items
}
async function signIn(){
 const data=await request('login',{login:login.value,password:password.value,code:code.value})
 if(!data.token)throw new Error('请填写企业编号后重试')
 token.value=data.token;password.value='';await refresh()
}
async function exit(){try{await request('logout',{})}finally{clear()}}
function confirmOrder(o:Purchase){
 const [action,title]=steps[o.status]
 uni.showModal({title,content:'采购单 '+o.reference+'，本次 '+(o.return_units||o.quantity)+' 件',success:r=>{
 if(r.confirm)run(async()=>{await request('purchases/'+o.public_id,{action,tracking:tracking.value[o.public_id]||''});await refresh()})
 }})
}
</script>
<style scoped>
.desk{background:#f1f5f4;min-height:100vh;padding:30rpx;color:#163f39}
.panel{background:white;padding:32rpx;border-radius:24rpx;margin:24rpx 0;line-height:1.9;overflow-wrap:anywhere}
.title{font-weight:700;font-size:34rpx}
.line{display:flex;justify-content:space-between;gap:16rpx}
input{padding:22rpx 0;border-bottom:1px solid #ddd}
button{margin-top:24rpx;background:#116958;color:white;font-size:30rpx}
</style>
<style scoped>
.desk{background:#f3f4fb;min-height:100vh;padding:28rpx;box-sizing:border-box;color:#1e2144}
.desk .panel{background:#fff;border:0;border-radius:28rpx;box-shadow:0 6rpx 20rpx #16523409;padding:32rpx;margin:22rpx 0;line-height:1.8;overflow-wrap:anywhere}
.desk .panel button{background:#604bda;border-radius:50rpx;color:white;font-weight:600}
.desk input{background:#f5f5fb;border:0;border-radius:16rpx;padding:24rpx}
.desk .vendor-head{background:linear-gradient(115deg,#6e5cf0,#4938c9);padding:48rpx 28rpx;border-radius:30rpx;color:white}
.vendor-tabs{display:flex;justify-content:space-around;margin:30rpx 0;color:#676b80}
.vendor-tabs .chosen{color:#5946d0;font-weight:700;border-bottom:5rpx solid #604bda;padding-bottom:12rpx}
.desk .vendor-value{font-size:48rpx;font-weight:700;color:#242543}
.desk .panel .line{border-bottom:1px solid #eee;padding-bottom:20rpx;margin-bottom:16rpx;color:#5845d4}

.desk .vendor-login{margin-top:8vh;padding:42rpx;display:flex;flex-direction:column;gap:16rpx}
.vendor-mark{background:linear-gradient(140deg,#7e6aff,#4938c9);width:88rpx;line-height:88rpx;color:white;text-align:center;border-radius:25rpx;font-size:44rpx;font-weight:800}
.vendor-sub{font-size:25rpx;color:#7067a8}
.vendor-login .title{font-size:42rpx;font-weight:800}
.desk .vendor-login button{width:100%;margin-top:24rpx}
</style>
<style scoped>
.vendor-caption{font-size:24rpx;opacity:.85;margin-top:12rpx}
.vendor-head view>text{font-size:34rpx;font-weight:700}
.bill-line{display:flex;justify-content:space-between;padding:18rpx 0;border-bottom:1px solid #ececf4}
.stock-caption{padding:18rpx 0;font-weight:600}
.desk .panel:not(.vendor-login) button{width:54%;margin:24rpx 0 0 auto;font-size:28rpx}
</style>

<style scoped>
.desk .vendor-login{margin-top:12vh;border-radius:30rpx;padding:46rpx 38rpx;gap:22rpx}
.desk .vendor-head{padding:34rpx;border-radius:28rpx}
.desk .panel:not(.vendor-login){border-radius:26rpx;padding:34rpx;margin-top:26rpx}
.order-state{flex:none;padding:6rpx 16rpx;border-radius:24rpx;background:#f0ecff;color:#5646c1;font-size:23rpx}.desk .panel .line .title{font-size:30rpx;overflow-wrap:anywhere}.stock-icon{border-radius:16rpx;width:112rpx;height:112rpx;flex:none}.stock-name{display:block;font-size:30rpx;color:#24233b;font-weight:700}.desk .stock-caption{display:flex;gap:20rpx;align-items:center;overflow-wrap:anywhere;background:white;color:#767582;border-radius:16rpx;padding:12rpx 0;margin:22rpx 0}
.desk .bill-line{padding:20rpx 0;border-bottom:1px solid #eeeef6}
</style>
