<template>
 <view class="desk">
  <view v-if="!token" class="panel">
   <text class="title">供应商工作台</text>
   <input v-model="login" placeholder="供应商账号"/>
   <input v-model="password" password placeholder="密码"/>
   <input v-model="code" placeholder="多企业账号请填写供应商编号"/>
   <button :disabled="busy" @click="run(signIn)">登录查看采购单</button>
  </view>
  <view v-else>
   <view class="line"><text>{{ org }}</text><text @click="run(refresh)">刷新</text><text @click="run(exit)">退出</text></view>
   <view v-if="!busy&&!orders.length&&!error" class="panel">暂无采购单</view>
   <view v-for="s in statements" :key="s.public_id" class="panel">
    <text class="title">结算单 {{s.reference}}</text>
    <view>¥{{((s.amount_cents-s.credit_cents)/100).toFixed(2)}} · 到期 {{s.due_on}}</view>
    <view>冲减 ¥{{(s.credit_cents/100).toFixed(2)}} · 保证金余额 ¥{{(s.deposit_balance_cents/100).toFixed(2)}}</view>
    <view>{{financeStatus[s.status]}} {{s.invoice}}</view>
    <view v-if="s.receipt">付款回执 {{s.receipt}}</view>
    <view v-if="s.refund_receipt">退款回执 {{s.refund_receipt}}</view>
    <view v-if="s.status==='issued'">
     <input v-model="invoices[s.public_id]" maxlength="80" placeholder="发票编号"/>
     <button :disabled="busy" @click="invoice(s.public_id)">登记发票</button>
    </view>
   </view>
   <view v-for="o in orders"  :key="o.public_id" class="panel">
    <view class="line"><text class="title">{{o.reference}}</text><text>{{labels[o.status]}}</text></view>
    <view>{{o.sku}} × {{o.quantity}}<text v-if="o.return_units"> · 退货 {{o.return_units}} 件</text></view>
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
type Purchase={public_id:string,reference:string,sku:string,quantity:number,return_units?:number,status:string,tracking?:string,return_reason?:string}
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
function clear(){token.value='';statements.value=[];invoices.value={};orders.value=[];tracking.value={};org.value='';role.value=''}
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
 org.value=info.organization.name;role.value=info.role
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
