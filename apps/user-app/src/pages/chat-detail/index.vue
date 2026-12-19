<template>
  <view :style="navAreaStyle" class="page">
    <view class="subnav">
      <view class="back" @click="goBack">‹</view>
      <view class="chat-heading">
        <view class="nav-title">{{ conv?.other_user?.nickname || '聊天' }}</view>
        <view class="presence"><view class="presence-dot" :class="{live:conv?.other_user?.is_online===true}" />{{ presenceLabel }}</view>
      </view>
      <view class="nav-right" role="button" aria-label="会话操作" @click="showActions"><text class="more">•••</text></view>
    </view>

    <view v-if="pinnedTask && !selected" class="chat-ctx task-context" @click="openPinned">
      <image class="parcel" src="/static/campus-v2/icon4.jpg" mode="aspectFit" />
      <view class="ctx-info">
        <text class="ctx-title">{{ pinnedTask.title }}</text>
        <text class="task-subtitle">{{ pinnedTask.description_text || pinnedTask.execution_status_label }}</text>
      </view>
      <text v-if="taskPoints" class="ctx-btn">+{{ taskPoints }} 积分</text>
    </view>
    <view v-else-if="goods" class="chat-ctx" @click="openItem">
      <image v-if="goods.cover_url && badCover !== goods.cover_url" class="ctx-cover" :src="resolveCover(goods.cover_url)" mode="aspectFill" @error="badCover = goods?.cover_url || ''" />
      <view v-else class="ctx-cover trade-placeholder">闲置</view>
      <view class="ctx-info">
        <text class="ctx-title">{{ goods.title }}</text>
        <text class="ctx-price">¥{{ goods.price }}</text>
        <text v-if="selected" class="pick-note">{{ selected.note }} · 仅自己可见</text>
      </view>
      <view class="ctx-btn">{{ orderSelected ? '查看订单' : '查看商品' }} ›</view>
    </view>
    <view v-if="conv" class="pin-actions">
      <text v-if="modules.isEnabled('module_tasks')" class="pin-entry" @click="pickTask">{{ pinnedTask ? '更换任务' : '＋ 关联我的任务' }}</text>
      <text v-if="available" class="pin-entry" @click="pickTrade">{{ selected ? '更换商品' : '＋ 关联闲置商品' }}</text>
      <text v-if="selected || pinnedTask" class="unpin" @click="clearPin">取消关联</text>
    </view>
    <view v-if="choosing || trading" class="pick-mask" @click.self="closePicker">
      <view class="pick-panel">
        <view class="pick-title">{{ trading ? '关联闲置商品' : '关联我的任务' }}<text @click="closePicker">关闭</text></view>
        <view class="pick-note">仅自己可见，不会向对方发送{{ trading ? '交易' : '任务' }}信息</view>
        <view v-if="trading" class="trade-tabs">
          <text v-for="t in tradeTabs" :key="t.code" :class="{active:tab === t.code}" @click="query(t.code)">{{ t.label }}</text>
        </view>
        <scroll-view v-if="trading" :key="tab" scroll-y class="pick-list" @scrolltolower="query(tab,true)">
          <view v-for="row in rows" :key="row.id" class="pick-row trade-row" @click="pinTrade(row)">
            <view class="ctx-info"><view class="ctx-title">{{ row.title }}</view><text class="pick-note">{{ row.kind === 'item' ? '在售商品' : '订单尾号 ' + row.id.slice(-6) }}</text></view>
            <text class="trade-price">¥{{ row.price }}</text>
          </view>
          <view v-if="busy" class="chat-state">加载中…</view>
          <view v-else-if="failed" class="chat-state" @click="query(tab,more)">加载失败，点击重试</view>
          <view v-else-if="more" class="chat-state" @click="query(tab,true)">加载更多</view>
          <view v-else-if="!rows.length" class="chat-state">{{ tab === 'item' ? '对方暂无在售闲置' : '与对方暂无此类订单' }}</view>
        </scroll-view>
        <scroll-view v-else scroll-y class="pick-list">
          <view v-for="claim in claims" :key="claim.id" class="pick-row" @click="pin(claim)">{{ claim.title }} · {{ claim.execution_status_label }}</view>
        </scroll-view>
      </view>
    </view>
    <view v-if="goods && !pinnedTask" class="chat-tip">
      <text class="tip-icon">✓</text>
      <view><view class="tip-title">交易提醒</view>请勿脱离平台私下转账，托管支付更安心。</view>
    </view>
    <scroll-view scroll-y class="chat-wrap" :scroll-into-view="scrollToId" scroll-with-animation>

      <view v-if="loadFailed && !messages.length" class="chat-state" @click="load(true)">消息加载失败，点击重试</view>
      <view v-else-if="conv && !messages.length && !sending" class="chat-state">还没有消息，打个招呼吧</view>
      <view v-for="m in messages" :key="m.id" :id="'msg-'+m.id" class="line" :class="{own:m.mine}">
        <image v-if="m.mine ? myAvatar : peerAvatar" class="face" :src="m.mine ? myAvatar : peerAvatar" @error="avatarFailed(m.mine)" mode="aspectFill" />
        <view v-else class="face" :class="{self:m.mine}">{{ (m.mine ? auth.user?.nickname || '我' : conv?.other_user?.nickname || '同').slice(0,1) }}</view>
        <view class="talk">
          <view class="bubble" :class="{me:m.mine}">{{ m.content }}</view>
          <text class="stamp">{{ formatDateTime(m.created_at).slice(-5) }}</text>
        </view>
      </view>
      <view v-if="sending" class="bubble me sending">发送中...</view>

    </scroll-view>

    <scroll-view v-if="showPhrases" scroll-x class="quick-chips" :show-scrollbar="false">
      <text v-for="p in quickPhrases" :key="p" class="chip" @click="applyPhrase(p)">{{ p }}</text>
    </scroll-view>

    <view v-if="showEmoji" class="emoji-row">
      <text v-for="symbol in emojis" :key="symbol" @click="applyPhrase(symbol)">{{ symbol }}</text>
    </view>
    <view class="chat-bar">
      <view class="plus" aria-label="快捷回复" @click="showEmoji=false;showPhrases = !showPhrases">{{ showPhrases ? '×' : '＋' }}</view>
      <input v-model="input" class="input" :disabled="sending" placeholder="输入消息…" confirm-type="send" @confirm="send" />
      <view class="emoji-toggle" role="button" aria-label="表情" @click="showPhrases=false;showEmoji=!showEmoji">☺</view>
      <view class="send" :class="{ muted: sending || !input.trim() }" aria-label="发送" @click="send">发送</view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { navigationArea } from '@/utils/safeArea'
const navAreaStyle = navigationArea()
import { onHide, onLoad, onShow, onUnload } from '@dcloudio/uni-app'
import { computed, nextTick, ref } from 'vue'
import { listMyTaskClaims, getTaskClaim, type TaskClaim } from '@/api/tasks'
import { useModulesStore } from '@/stores/modules'
import { useAuthStore } from '@/stores/auth'
import { useChatTrades, tradeTabs, type TradeCard } from './trades'
import { chatAvatar, listChatMessages, sendChatMessage, type ChatConversation, type ChatMessage } from '@/api/chat'
import { resolveApiAssetUrl } from '@/api/http'
import { formatDateTime } from '@/utils/dateTime'
import { getReverbClient } from '@/utils/reverb'

const auth = useAuthStore()
const convId = ref('')
const conv = ref<ChatConversation | null>(null)
const messages = ref<ChatMessage[]>([])
const input = ref('')
const sending = ref(false)
const scrollToId = ref('')
let timer: number | null = null
let reverbOff: (() => void) | null = null

const badMine = ref('')
const badPeer = ref('')
const badCover = ref('')
const myAvatar = computed(() => {
  const url = resolveApiAssetUrl(auth.user?.avatar_url)
  return url === badMine.value ? '' : url
})
const peerAvatar = computed(() => {
  const url = chatAvatar(conv.value?.other_user)
  return url === badPeer.value ? '' : url
})
function avatarFailed(mine: boolean) {
  if (mine) badMine.value = resolveApiAssetUrl(auth.user?.avatar_url)
  else badPeer.value = chatAvatar(conv.value?.other_user)
}
const showPhrases = ref(false)
const showEmoji = ref(false)
const emojis = ['😊','👍','🙏','🎉','🌿','🤝','❤️','😄']
const modules = useModulesStore()
const pinnedTask = ref<TaskClaim | null>(null)
const claims = ref<TaskClaim[]>([])
const choosing = ref(false)
const trading = ref(false)
const { available, selected, query, select, restore, tab, rows, busy, failed, more } =
  useChatTrades(() => convId.value, () => conv.value?.other_user?.id || '')
const goods = computed(() => selected.value || conv.value?.item)
const orderSelected = computed(() => !!selected.value && selected.value.kind !== 'item')
function closePicker() { trading.value = false; choosing.value = false }
function pickTrade() {
  trading.value = true
  choosing.value = false
  void query(selected.value?.kind || 'buyer')
}
function pinTrade(row: TradeCard) {
  pin(null)
  select(row)
  closePicker()
}
function clearPin() {
  pin(null)
  select(null)
}
const taskPoints = computed(() => pinnedTask.value?.rewards?.find(r => r.type === 'points')?.points)
const presenceLabel = computed(() => {
  const online = conv.value?.other_user?.is_online
  if (typeof online === 'boolean') return online ? '在线' : '离线'
  if (loadFailed.value) return '连接异常'
  return conv.value ? '会话中' : '正在连接'
})
const pinKey = () => 'campus-chat-task:' + auth.user?.id + ':' + convId.value
function pin(claim: TaskClaim | null) {
  if (claim) select(null)
  pinnedTask.value = claim
  choosing.value = false
  if (claim) uni.setStorageSync(pinKey(), claim.id)
  else uni.removeStorageSync(pinKey())
}
async function pickTask() {
  if (!auth.accessToken || !modules.isEnabled('module_tasks')) return
  try {
    claims.value = (await listMyTaskClaims(auth.accessToken)).items
    if (claims.value.length) choosing.value = true
    else uni.showToast({title:'暂无已领取任务', icon:'none'})
  } catch { uni.showToast({title:'任务加载失败，请重试',icon:'none'}) }
}
function openPinned() {
  if (pinnedTask.value) uni.navigateTo({url:'/pages/task-claim/index?id='+encodeURIComponent(pinnedTask.value.id)})
}
async function restorePin() {
  if (!auth.accessToken || !convId.value || !auth.user?.id) { pinnedTask.value = null; return }
  await modules.ensureReady()
  if (!modules.isEnabled('module_tasks')) return
  const key = pinKey()
  const id = uni.getStorageSync(key)
  if (pinnedTask.value?.id !== id) pinnedTask.value = null
  if (id && typeof id === 'string') {
    const claim = await getTaskClaim(auth.accessToken, id).catch(()=>null)
    if (pinKey() === key && uni.getStorageSync(key) === id) pinnedTask.value = claim
  }
}
const quickPhrases = computed(() => pinnedTask.value ? ['我已接单', '请问在哪里见面？', '马上就到', '辛苦啦！'] : ['还在吗？', '能刀一点吗？', '什么时候方便面交？', '可以看看实物吗？'])

const loadFailed = ref(false)
function applyPhrase(p: string) {
  if (sending.value) return
  input.value += p
  showPhrases.value = false
  showEmoji.value = false
}
function showActions() {
  const itemList = ['快捷回复']
  if (goods.value && !pinnedTask.value) itemList.push(orderSelected.value ? '查看订单' : '查看商品')
  if (modules.isEnabled('module_tasks')) itemList.push('关联我的任务')
  if (available.value) itemList.push('关联闲置商品')
  if (pinnedTask.value || selected.value) itemList.push('取消关联')
  uni.showActionSheet({ itemList, success: ({tapIndex}) => {
    switch (itemList[tapIndex]) {
      case '关联闲置商品': pickTrade(); break
      case '查看订单':
      case '查看商品': openItem(); break
      case '关联我的任务': void pickTask(); break
      case '取消关联': clearPin(); break
      default: showPhrases.value = true
    }
  }})
}

function resolveCover(id: string | null) { return resolveApiAssetUrl(id) }

onLoad((q) => { convId.value = q?.id || '' })

onShow(() => {
  void load(true)
  void modules.ensureReady()
  startPolling()
  startRealtime()
})
onHide(() => { stopPolling(); stopRealtime() })
onUnload(() => { stopPolling(); stopRealtime() })

function startPolling() {
  stopPolling()
  // 兜底：WebSocket 失效时仍然每 3s 轮询一次
  timer = setInterval(() => load(false), 3000) as unknown as number
}
function stopPolling() { if (timer) { clearInterval(timer); timer = null } }

function startRealtime() {
  if (!auth.accessToken || !convId.value) return
  stopRealtime()
  const client = getReverbClient(() => auth.accessToken)
  reverbOff = client.onMessage((payload) => {
    if (payload.conversation.id !== convId.value) return
    const msg = payload.message
    if (messages.value.some((m) => m.id === msg.id)) return
    ++requestVersion
    loadingMessages = false
    messages.value.push({
      id: msg.id,
      sender_id: msg.sender_id,
      mine: msg.sender_id === auth.user?.id,
      type: msg.type,
      content: msg.content,
      created_at: msg.created_at,
    })
    scrollBottom()
  })
  client.connect(convId.value)
}

function stopRealtime() {
  if (reverbOff) { reverbOff(); reverbOff = null }
}

let requestVersion = 0
let loadingMessages = false
async function load(full = false) {
  if (!auth.accessToken || !convId.value) return
  if (!full && loadingMessages) return
  loadingMessages = true
  const version = ++requestVersion
  try {
    const res = await listChatMessages(auth.accessToken, convId.value, { page: 1, page_size: 50 })
    if (version !== requestVersion) return
    loadFailed.value = false
    const first = !conv.value
    conv.value = res.conversation as unknown as ChatConversation
    if (full || first) void restorePin().then(restore)
    messages.value = res.items
    if (full) scrollBottom()
  } catch {
    if (version === requestVersion) loadFailed.value = true
  } finally {
    if (version === requestVersion) loadingMessages = false
  }
}

function scrollBottom() {
  nextTick(() => {
    const last = messages.value[messages.value.length - 1]
    if (last) scrollToId.value = `msg-${last.id}`
  })
}

async function send() {
  const text = input.value.trim()
  if (sending.value || !text || !auth.accessToken || !convId.value) return
  sending.value = true
  try {
    await sendChatMessage(auth.accessToken, convId.value, { content: text })
    input.value = ''
    await load(true)
  } catch (e: any) {
    uni.showToast({ title: e.message || '发送失败', icon: 'none' })
  } finally {
    sending.value = false
  }
}

function openItem() {
  if (!goods.value?.id) return
  const page = orderSelected.value ? 'second-hand-order-detail' : 'second-hand-detail'
  uni.navigateTo({ url: '/pages/' + page + '/index?id=' + encodeURIComponent(goods.value.id) })
}
function goBack() {
  if (getCurrentPages().length > 1) uni.navigateBack()
  else uni.redirectTo({ url: '/pages/chat/index' })
}
</script>

<style lang="scss" scoped>
.page { height: 100vh; display: flex; flex-direction: column; background: #F4F6F4; }
.subnav { height: 88rpx; background: #fff; display: flex; align-items: center; padding: 0 24rpx; position: relative; }
.back { width: 60rpx; font-size: 48rpx; color: #191B1F; }
.nav-title { position: absolute; left: 120rpx; right: 120rpx; text-align: center; font-size: 32rpx; font-weight: 700; color: #191B1F; }
.nav-right { margin-left: auto; width: 60rpx; text-align: right; }
.more { font-size: 36rpx; color: #191B1F; letter-spacing: 2rpx; }
.chat-ctx { display: flex; align-items: center; gap: 18rpx; background: #fff; margin: 16rpx 24rpx 0; border-radius: 24rpx; padding: 16rpx 20rpx; box-shadow: 0 4rpx 16rpx rgba(23,26,23,.04); }
.ctx-cover { width: 84rpx; height: 84rpx; border-radius: 16rpx; background: #eee; flex: none; }
.ctx-info { flex: 1; min-width: 0; }
.ctx-title { font-size: 24rpx; color: #191B1F; display: block; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.ctx-price { font-size: 26rpx; color: #FF2442; font-weight: 800; margin-top: 4rpx; display: inline-block; }
.ctx-btn { height: 54rpx; padding: 0 24rpx; border-radius: 27rpx; background: #E7F9EF; color: #08A152; font-size: 22rpx; font-weight: 700; display: flex; align-items: center; flex: none; }
.chat-wrap { flex: 1; padding: 28rpx 24rpx 12rpx; display: flex; flex-direction: column; box-sizing: border-box; }
.bubble-time { align-self: center; font-size: 20rpx; color: #AEB3BB; background: #E9ECE9; border-radius: 18rpx; padding: 6rpx 18rpx; margin-bottom: 22rpx; }
.bubble { max-width: 72%; background: #fff; border-radius: 8rpx 28rpx 28rpx 28rpx; padding: 20rpx 24rpx; font-size: 27rpx; line-height: 1.55; color: #191B1F; box-shadow: 0 2rpx 4rpx rgba(23,26,23,.04); align-self: flex-start; width: fit-content; margin-bottom: 22rpx; word-break: break-all; }
.bubble.me { background: linear-gradient(135deg,#12D978,#08A152); color: #fff; border-radius: 28rpx 8rpx 28rpx 28rpx; align-self: flex-end; box-shadow: 0 10rpx 24rpx rgba(11,191,99,.25); }
.bubble.sending { opacity: .6; }
.chat-tip { align-self: center; display: flex; align-items: center; gap: 10rpx; font-size: 20rpx; color: #AEB3BB; background: #F0F2F0; border-radius: 18rpx; padding: 10rpx 20rpx; margin-top: 4rpx; }
.tip-icon { width: 24rpx; height: 24rpx; border-radius: 50%; background: #0BBF63; color: #fff; font-size: 16rpx; display: flex; align-items: center; justify-content: center; }
.quick-chips { display: flex; gap: 16rpx; padding: 12rpx 24rpx 16rpx; white-space: nowrap; }
.chip { flex: none; height: 60rpx; padding: 0 26rpx; border-radius: 30rpx; background: #fff; border: 1rpx solid #EDEFEF; font-size: 24rpx; color: #767C85; display: inline-flex; align-items: center; margin-right: 16rpx; }
.chat-bar { background: #fff; border-top: 1rpx solid #EDEFEF; display: flex; align-items: center; gap: 18rpx; padding: 18rpx 24rpx calc(28rpx + env(safe-area-inset-bottom)); }
.plus { width: 68rpx; height: 68rpx; border-radius: 50%; background: #F2F4F3; display: flex; align-items: center; justify-content: center; color: #767C85; font-size: 36rpx; flex: none; }
.input { flex: 1; height: 72rpx; border-radius: 36rpx; background: #F2F4F3; padding: 0 28rpx; font-size: 26rpx; color: #191B1F; }
.send { width: 76rpx; height: 76rpx; border-radius: 50%; background: linear-gradient(135deg,#12D978,#08A152); display: flex; align-items: center; justify-content: center; color: #fff; font-size: 32rpx; box-shadow: 0 10rpx 24rpx rgba(11,191,99,.3); flex: none; }

.page{background:linear-gradient(170deg,#cff7ee,#faf7f1 360rpx);color:#142630}
.subnav{background:transparent;padding-top:max(env(safe-area-inset-top), var(--tm-custom-header-top, 0px));flex:none}
.chat-ctx{margin:14rpx 28rpx;border-radius:34rpx;box-shadow:0 10rpx 28rpx #7758230c;background:#fffdf8}
.chat-wrap{height:0;min-height:0}
.line{display:flex;align-items:flex-start;gap:18rpx;margin:16rpx 0 32rpx}.own{flex-direction:row-reverse}
.face{width:86rpx;height:86rpx;flex:none;border-radius:50%;background:#def6e9;color:#0a8b51;text-align:center;line-height:86rpx;font-weight:bold}
.talk{max-width:78%;min-width:0}
.talk .bubble{max-width:100%;box-sizing:border-box;border-radius:36rpx;padding:20rpx 26rpx;line-height:1.55;font-size:30rpx;box-shadow:0 8rpx 28rpx #83632b09}
.talk .me{background:linear-gradient(130deg,#00c878,#00b979)}
.stamp{display:block;margin-top:12rpx;color:#869099;text-align:center;font-size:22rpx}.own .stamp{text-align:right}
.chat-bar{background:#ffffffed}.plane{transform:rotate(-42deg);font-size:38rpx}

.nav-title{overflow:hidden;white-space:nowrap;text-overflow:ellipsis}
.chat-state{text-align:center;color:#64776e;padding:48rpx 0;font-size:26rpx}
.chat-ctx,.chat-bar,.quick-chips{flex:none;box-sizing:border-box}
.input{min-width:0;border:0;outline:none}
.chat-tip{color:#63766c;line-height:1.5}
.tip-icon{flex:none}
.talk .bubble{white-space:pre-wrap;margin-bottom:0}
.send.muted{opacity:.55;box-shadow:none}
@supports(height:100dvh){.page{height:100dvh}}
.page .subnav{height:132rpx;border-bottom:1rpx solid #183b2a0a}
.chat-heading{position:absolute;left:110rpx;right:110rpx;text-align:center}
.chat-heading .nav-title{position:static;font-size:34rpx}
.presence{display:flex;align-items:center;justify-content:center;gap:7rpx;font-size:21rpx;color:#54665e;margin-top:3rpx}
.presence-dot{width:12rpx;height:12rpx;border-radius:50%;background:#9aacaa}
.presence-dot.live{background:#00c16b}
.task-context{padding:24rpx 30rpx;gap:22rpx;background:#fffdf7}
.parcel{width:98rpx;height:98rpx;flex:none;border-radius:24rpx}
.task-context .ctx-title{font-size:32rpx;font-weight:800}
.task-subtitle{font-size:23rpx;color:#59645e;display:block;margin-top:7rpx;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.task-context .ctx-btn{font-size:26rpx;font-weight:800;padding:0 18rpx}
.pin-entry{align-self:center;color:#008952;font-size:25rpx;padding:16rpx 34rpx;background:#ffffffcf;border-radius:40rpx;margin-top:14rpx}
.pick-mask{position:fixed;inset:0;background:#14281c66;z-index:20;display:flex;align-items:flex-end}
.pick-panel{width:100%;background:#fff;border-radius:32rpx 32rpx 0 0;padding:32rpx 28rpx calc(32rpx + env(safe-area-inset-bottom));box-sizing:border-box}
.pick-title{display:flex;justify-content:space-between;font-weight:700}
.pick-title text,.pick-note{color:#64736e;font-weight:400;font-size:24rpx}
.pick-note{margin:16rpx 0}.pick-list{max-height:52vh}.pick-row{padding:26rpx 0;border-top:1px solid #edf0ea;font-size:28rpx}
.chat-wrap .line{margin:8rpx 0 38rpx}
.chat-wrap .face{width:76rpx;height:76rpx;line-height:76rpx}
.chat-wrap .stamp{text-align:left;margin-left:10rpx}
.chat-wrap .own .stamp{text-align:right;margin-right:10rpx}
.emoji-toggle{flex:none;font-size:48rpx;line-height:70rpx;text-align:center;min-width:58rpx}
.emoji-row{display:flex;justify-content:space-around;flex:none;padding:18rpx 12rpx;font-size:38rpx;background:#fff}
.chat-bar{gap:12rpx}
.face.self{background:#ffebd7;color:#ae5b21}
.chat-wrap .talk .bubble{border-radius:32rpx;line-height:1.56;padding:23rpx 26rpx}
.stamp{font-variant-numeric:tabular-nums}

.page .chat-wrap .bubble { font-size:28rpx; color:#14201c; box-shadow:0 5rpx 14rpx #34432509; }
.page .chat-wrap .bubble.me { background:linear-gradient(115deg,#00c782,#00b56a); color:white; }
.page .quick-chips .chip { background:#e5faee; color:#07683f; font-weight:600; padding:14rpx 20rpx; }
.page .chat-ctx { border-radius:26rpx; background:linear-gradient(115deg,#f4fffa,#fff); }
.page .chat-bar { padding-top:18rpx; }


.page .chat-tip { flex:none; align-self:stretch; background:#fffefd; margin:0 28rpx 14rpx; padding:20rpx 24rpx; border-radius:26rpx; gap:20rpx; font-size:22rpx; box-shadow:0 5rpx 18rpx #5038100a; }
.tip-title { font-size:28rpx; color:#14201c; font-weight:700; }
.tip-icon { width:50rpx; height:50rpx; font-size:32rpx; font-weight:800; }
.page .ctx-price { color:#009e59; font-size:33rpx; }
.page .ctx-cover { width:120rpx; height:120rpx; border-radius:22rpx; }
.page .send { flex:none; width:116rpx; height:74rpx; border-radius:40rpx; color:white; font-size:28rpx; font-weight:700; }

.pin-actions,.trade-tabs,.trade-row {display:flex;align-items:center;gap:12rpx}
.pin-actions {flex:none;justify-content:center;flex-wrap:wrap;padding:6rpx 12rpx 14rpx}
.pin-actions .pin-entry {font-size:24rpx;padding:14rpx 20rpx;margin:0}
.unpin {color:#52645a;font-size:23rpx;padding:12rpx}
.trade-tabs {padding-bottom:18rpx}
.trade-tabs text {padding:12rpx 24rpx;border-radius:32rpx;background:#f1f5f2;color:#54655d;font-size:26rpx}
.trade-tabs .active {background:#dff8ed;color:#007341;font-weight:700}
.trade-row .ctx-title {font-size:29rpx;font-weight:600}
.trade-price {font-size:30rpx;color:#008b50;font-weight:bold}
.trade-placeholder {display:flex;align-items:center;justify-content:center;color:#10824f;background:#e1f8ed;font-size:26rpx}
.pick-panel .pick-list {height:42vh}
</style>
