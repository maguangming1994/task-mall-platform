<template>
  <view class="page" :style="topSafeAreaStyle">
    <DecorationRenderer
      v-if="decoration.sections.length"
      :page="decoration"
      @navigate="onNavigate"
    />
    <template v-else>
      <view class="hero">
        <image src="/static/campus-v2/messages.jpg" mode="scaleToFill" />
        <view class="head"><text class="title">消息</text><text v-if="unreadTotal" @click="markAll">✓ 全部已读</text><text @click="open('settings')">设置</text></view>
        <text class="sub">及时沟通，高效协同</text>
      </view>
      <view class="panel shortcuts">
        <view v-for="item in shortcuts" :key="item.code" @click="open(item.code)">
          <image :src="item.icon" mode="aspectFit" />{{ item.title }}
        </view>
      </view>
      <view class="filters"><text :class="{active:!unread}" @click="unread=false">全部</text><text :class="{active:unread}" @click="unread=true">未读</text><text class="all" @click="open('')">全部通知 ›</text></view>
      <view class="panel">
        <view v-if="!auth.isAuthenticated" class="empty" @click="navigateToLogin()">登录查看消息 ›</view>
        <view v-else-if="loading" class="empty">加载中…</view>
        <view v-else-if="!rows.length && !failed" class="empty">{{ unread ? '暂无未读消息' : '暂无消息' }}</view>
        <view v-for="row in rows" :key="row.key" class="inbox-row" @click="open(row.category,row.chat)">
          <image v-if="row.icon && broken[row.key] !== row.icon" @error="broken[row.key] = row.icon" class="avatar" :src="row.icon" mode="aspectFill" />
          <view v-else class="avatar initials">{{ row.name.slice(0,1) }}</view>
          <view class="desc"><view class="name">{{ row.name }}</view><view class="preview">{{ row.preview }}</view></view>
          <view class="side">{{ row.time ? formatDateTime(row.time).slice(5,16) : '' }}<view v-if="row.count" class="badge">{{ row.count }}</view></view>
        </view>
        <view v-if="failed && !loading" class="empty" @click="loadDecoration">消息未能全部加载，点击重试</view>
      </view>
      <view v-if="auth.isAuthenticated && modules.isEnabled('module_chat')" class="empty" @click="goChat">全部会话 ›</view>
    </template>
    <AppTabBar current-target="message" />
  </view>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { listChatConversations, type ChatConversation } from '@/api/chat'
import { listNotifications, markAllNotificationsRead, type NotificationListResponse } from '@/api/notifications'
import { useModulesStore } from '@/stores/modules'
import { useAuthStore } from '@/stores/auth'
import { useNotificationStore } from '@/stores/notifications'
import { navigateToLogin } from '@/utils/authRedirect'
import { formatDateTime } from '@/utils/dateTime'
import { chatAvatar } from '@/api/chat'
import { onPullDownRefresh, onShow } from '@dcloudio/uni-app'
import AppTabBar from '@/components/AppTabBar.vue'
import DecorationRenderer from '@/components/decoration/DecorationRenderer.vue'
import { emptyDecorationPage, fetchPageDecoration, type DecorationPageConfig } from '@/api/decoration'
import { createTopSafeAreaStyle } from '@/utils/safeArea'
import { openDecorationLink } from '@/utils/decorationLink'

const topSafeAreaStyle = createTopSafeAreaStyle()
const decoration = ref<DecorationPageConfig>(emptyDecorationPage())

const modules = useModulesStore()
const auth = useAuthStore()
const notificationStore = useNotificationStore()
const unread = ref(false)
const loading = ref(false)
const failed = ref(false)
const chats = ref<ChatConversation[]>([])
const notifications = ref<NotificationListResponse>()
const unreadTotal = computed(()=>notifications.value?.unread_total || 0)
const shortcuts = computed(()=>[
  {code:'system',title:'系统通知',icon:'/static/campus-v2/msg0.jpg'},
  {code:'task',title:'任务消息',icon:'/static/campus-v2/msg1.jpg'},
  {code:'order',title:'订单物流',icon:'/static/campus-v2/msg2.jpg'},
  {code:'community',title:'互动消息',icon:'/static/campus-v2/msg3.jpg'}
].filter(entry=>entry.code!=='community'||modules.isEnabled('module_community')))
const broken = ref<Record<string,string>>({})
const rows = computed(()=>{
  const data = notifications.value
  const categories = [
    ...shortcuts.value,
    {code:'second_hand',title:'二手闲置',icon:'/static/campus-v2/msg2.jpg'},
    {code:'circle',title:'圈子消息',icon:'/static/mine/msg-circle.svg'},
    {code:'asset',title:'资产消息',icon:'/static/mine/msg-asset.svg'},
    {code:'after_sale',title:'售后消息',icon:'/static/mine/msg-aftersale.svg'},
    {code:'material',title:'资料消息',icon:'/static/mine/msg-material.svg'}
  ]
  const inbox = categories.filter(item=>item.code!=='material'||modules.isLaunched('module_material')).map(item=>{
    const latest = data?.items.find(n=>n.category===item.code && (!unread.value || !n.read_at))
    const count = data?.category_unread_counts?.[item.code as keyof NotificationListResponse['category_unread_counts']] || 0
    return {key:item.code,name:item.title,icon:item.icon,preview:latest?.body || latest?.title || (count ? '查看未读消息' : ''),time:latest?.created_at || '',count,category:item.code,chat:''}
  }).filter(item=>item.preview)
  const conversations = chats.value.map(c=>({key:'chat-'+c.id,name:c.other_user?.nickname || '同学',icon:chatAvatar(c.other_user),preview:c.last_message || '查看会话',time:c.last_message_at || '',count:c.unread,category:'',chat:c.id}))
  // 认证等通知可以出现在列表中，但接口未提供独立分类筛选。
  const extra = data?.items.filter(n => !categories.some(c => c.code === n.category)) || []
  const latest = extra.find(n => !unread.value || !n.read_at)
  const missing = (data?.unread_total || 0) - inbox.reduce((sum, row) => sum + row.count, 0)
  const count = Math.max(missing, extra.filter(n => !n.read_at).length)
  if (latest || count > 0) {
    inbox.push({key:'other',name:'全部通知',icon:'/static/campus-v2/msg0.jpg',
      preview:latest?.title || '查看未读通知',time:latest?.created_at || '',count,category:'',chat:''})
  }
  return [...conversations,...inbox].filter(item=>!unread.value || item.count>0).sort((a,b)=>b.time.localeCompare(a.time))
})
function goChat(){uni.navigateTo({url:'/pages/chat/index'})}
function open(category:string,chat=''){
  if(!auth.isAuthenticated)return navigateToLogin()
  const filters = [category && 'category='+category, unread.value && 'unread=1'].filter(Boolean)
  const suffix = category==='settings' ? '?settings=1' : filters.length ? '?'+filters.join('&') : ''
  uni.navigateTo({url:chat?'/pages/chat-detail/index?id='+encodeURIComponent(chat):'/pages/notifications/index'+suffix})
}
async function markAll(){
  if(!auth.accessToken || !unreadTotal.value)return
  const answer=await uni.showModal({title:'全部通知设为已读',content:'聊天会话的未读状态将保留。'})
  if(!answer.confirm)return
  try{const result=await markAllNotificationsRead(auth.accessToken);notificationStore.unreadTotal=Number(result.unread_total||0);await loadDecoration()}
  catch{uni.showToast({title:'操作失败，请重试',icon:'none'})}
}
let version=0
async function loadDecoration(){
  const request=++version
  loading.value=true
  failed.value=false
  chats.value=[]
  notifications.value=undefined
  try{
    const config=await fetchPageDecoration().catch(()=>null)
    if(request!==version)return
    decoration.value=config?.pages.message || emptyDecorationPage()
    if(decoration.value.sections.length || !auth.accessToken)return
    const token=auth.accessToken
    const [notices,threads]=await Promise.allSettled([
      listNotifications(token,{page_size:30}),
      modules.isEnabled('module_chat')?listChatConversations(token):Promise.resolve({items:[]})
    ])
    if(request!==version || auth.accessToken!==token)return
    if(notices.status==='fulfilled'){notifications.value=notices.value;notificationStore.apply(notices.value)}
    if(threads.status==='fulfilled')chats.value=threads.value.items
    failed.value=notices.status==='rejected'||threads.status==='rejected'
  }finally{if(request===version)loading.value=false}
}

onShow(() => { void loadDecoration() })
onPullDownRefresh(async () => {
  try { await loadDecoration() } finally { uni.stopPullDownRefresh() }
})

function onNavigate(link: string) { openDecorationLink(link) }
</script>

<style scoped>
.page{min-height:100vh;background:#faf7f1;padding-bottom:168rpx;color:#101d2a;font-size:26rpx}
.hero{height:384rpx;background:linear-gradient(110deg,#e5fbff,#b9eaff);position:relative;padding:calc(66rpx + var(--tm-custom-header-top,10rpx)) 44rpx 0;box-sizing:border-box}
.hero image{position:absolute;bottom:0;left:0;width:100%;height:218rpx;mask-image:linear-gradient(transparent,#000 32%)}
.head,.filters,.inbox-row,.shortcuts{display:flex;align-items:center;gap:18rpx}
.head,.sub{position:relative}
.head text:not(.title){background:#ffffffcc;border-radius:45rpx;padding:12rpx 18rpx;color:#008441;font-weight:bold}
.title{font-size:54rpx;font-weight:900;margin-right:auto}
.sub,.preview,.side,.empty{color:#697688}
.sub{display:block;margin-top:8rpx}
.panel{margin:0 26rpx;border-radius:40rpx;padding:0 24rpx;background:white;box-shadow:0 10rpx 36rpx #79511c09}
.shortcuts{position:relative;margin:-30rpx 0 28rpx;padding:25rpx 12rpx;font-weight:600;text-align:center}
.shortcuts>view{flex:1}.shortcuts image{width:112rpx;height:96rpx;border-radius:30rpx;display:block;margin:auto auto 8rpx}
.filters{margin:22rpx 40rpx}.filters text{padding:12rpx 30rpx;border-radius:42rpx;background:#eeece8}
.filters .active,.badge{background:#00b65f;color:white}.filters .all{background:none;margin-left:auto;color:#607068;padding:0}
.inbox-row{padding:19rpx 0}.inbox-row+.inbox-row{border-top:1px solid #f3f2ee}
.avatar{width:100rpx;height:96rpx;border-radius:42rpx}
.desc{flex:1;min-width:0}.name,.preview{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.name{font-size:30rpx;font-weight:800;margin-bottom:6rpx}
.side{font-size:21rpx;text-align:right;flex:none}.badge{margin:10rpx 0 0 auto;background:#ff3832;width:fit-content;min-width:34rpx;border-radius:34rpx;text-align:center;line-height:34rpx}
.empty{text-align:center;padding:48rpx 0}
.avatar{flex:none;width:92rpx;height:92rpx;border-radius:50%}
.initials{background:linear-gradient(145deg,#dffaf2,#bcf1d1);display:flex;justify-content:center;align-items:center;color:#00724b;font-size:36rpx;font-weight:700}
.inbox-row:nth-child(even) .initials{background:#fff0dd;color:#9e541a}
.panel .badge{min-width:34rpx;padding:0 6rpx;box-sizing:border-box}
</style>
