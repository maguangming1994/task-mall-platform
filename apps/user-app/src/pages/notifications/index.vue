<template>
  <view class="page">
    <view class="subnav">
      <view class="back" role="button" aria-label="返回" @click="goBack">‹</view>
      <text class="subnav-title">消息中心</text>
      <view class="subnav-right" :style="subnavRightStyle">
        <text v-if="unreadTotal > 0" class="right-action" @click="readAll">全部已读</text>
        <text class="right-action" @click="showSettings = !showSettings">{{ showSettings ? '收起' : '设置' }}</text>
      </view>
    </view>

    <view v-if="showSettings && preference" class="settings-card">
      <view class="settings-head"><view class="settings-icon">🔔</view><view><text>通知偏好</text><text>外部渠道可关闭，站内关键记录始终保留</text></view></view>
      <view v-if="externalNotificationsEnabled" class="setting-row"><view class="setting-copy"><text>服务通知</text><text>接收任务、订单与资产提醒</text></view><switch color="#0BBF63" :checked="preference.wechat_enabled" :disabled="savingPreference" @change="changePreference('wechat_enabled', $event)" /></view>
      <!-- #ifdef MP-WEIXIN -->
      <view v-if="externalNotificationsEnabled && wechatSubscriptions?.configured" class="subscription-section">
        <view class="subscription-heading"><text>小程序订阅提醒</text><text>一次授权可接收一次微信通知，次数不足时请及时补充</text></view>
        <view class="subscription-list">
          <view v-for="group in wechatSubscriptions.groups" :key="group.context" class="subscription-row">
            <view class="subscription-info">
              <view class="subscription-line">
                <text class="subscription-name">{{ group.label }}</text>
                <text :class="['subscription-status', subscriptionStatusClass(group)]">{{ subscriptionStatusText(group) }}</text>
              </view>
              <text class="subscription-desc">{{ subscriptionSceneHint(group) }}</text>
            </view>
            <button v-if="isGroupBanned(group)" class="subscription-op" @click="openWechatSettings">去开启</button>
            <button v-else class="subscription-op" :class="{ primary: needsSubscriptionTopUp(group) }" :loading="subscribingContext === group.context" :disabled="Boolean(subscribingContext)" @click="subscribeWechat(group)">{{ needsSubscriptionTopUp(group) ? '补充授权' : '增加次数' }}</button>
          </view>
        </view>
      </view>
      <!-- #endif -->
      <!-- #ifdef H5 -->
      <view v-if="externalNotificationsEnabled" class="setting-row" @click="openOfficialAccountSubscription">
        <view class="setting-copy"><text>公众号订阅提醒</text><text>订阅后评论与回复消息推送到公众号</text></view>
        <text class="right-action">去订阅 ›</text>
      </view>
      <!-- #endif -->
      <view v-if="externalNotificationsEnabled" class="setting-row"><view class="setting-copy"><text>短信通知</text><text>用于重要状态及安全验证</text></view><switch color="#0BBF63" :checked="preference.sms_enabled" :disabled="savingPreference" @change="changePreference('sms_enabled', $event)" /></view>
      <view class="setting-row"><view class="setting-copy"><text>营销订阅</text><text>接收校园活动与优惠推荐</text></view><switch color="#0BBF63" :checked="preference.marketing_subscribed" :disabled="savingPreference" @change="changePreference('marketing_subscribed', $event)" /></view>
      <view class="quiet-row">
        <view class="setting-copy"><text>免打扰时间</text><text>非关键消息将在此时段静默</text></view>
        <view class="quiet-pickers">
          <picker mode="time" :value="preference.quiet_hours_start" @change="changeQuietHour('quiet_hours_start', $event)"><view class="time-value">{{ preference.quiet_hours_start }}</view></picker>
          <text>至</text>
          <picker mode="time" :value="preference.quiet_hours_end" @change="changeQuietHour('quiet_hours_end', $event)"><view class="time-value">{{ preference.quiet_hours_end }}</view></picker>
        </view>
      </view>
      <text class="settings-note">支付、退款、提现和安全类关键消息不受免打扰限制。</text>
    </view>

    <!-- #ifdef MP-WEIXIN -->
    <view v-if="subscriptionReminder" class="subscription-reminder" @click="handleSubscriptionReminder">
      <view class="reminder-icon">!</view>
      <view class="reminder-body">
        <text class="reminder-title">{{ subscriptionReminder.title }}</text>
        <text class="reminder-copy">{{ subscriptionReminder.copy }}</text>
      </view>
      <text class="reminder-action">{{ subscriptionReminder.action }} ›</text>
    </view>
    <!-- #endif -->

    <view class="msg-grid">
      <view class="m" @click="selectCategory('system')">
        <view class="mi" style="background:#EAF2FF;color:#3B82F6"><text>🔔</text><text v-if="unreadFor('system')" class="msg-badge">{{ unreadFor('system') }}</text></view>
        <text>系统通知</text>
      </view>
      <view class="m" @click="selectCategory('task')">
        <view class="mi" style="background:#E7F9EF;color:#0BBF63"><text>📋</text><text v-if="unreadFor('task')" class="msg-badge">{{ unreadFor('task') }}</text></view>
        <text>任务消息</text>
      </view>
      <view class="m" @click="selectCategory('order')">
        <view class="mi" style="background:#FFF2E5;color:#F2620A"><text>📦</text><text v-if="unreadFor('order')" class="msg-badge">{{ unreadFor('order') }}</text></view>
        <text>订单物流</text>
      </view>
      <view v-if="communityEnabled" class="m" @click="selectCategory('community')">
        <view class="mi" style="background:#FFEAF1;color:#F43F7F"><text>❤️</text><text v-if="unreadFor('community')" class="msg-badge">{{ unreadFor('community') }}</text></view>
        <text>互动消息</text>
      </view>
      <view class="m" @click="selectCategory('after_sale')">
        <view class="mi" style="background:#F1EAFF;color:#8B5CF6"><text>🏷️</text><text v-if="unreadFor('after_sale')" class="msg-badge">{{ unreadFor('after_sale') }}</text></view>
        <text>闲置订单</text>
      </view>
    </view>

    <scroll-view class="category-scroll" scroll-x :show-scrollbar="false">
      <view class="category-list">
        <view v-for="category in visibleCategories" :key="category.value || 'all'" :class="['category-chip', { active: activeCategory === category.value }]" @click="selectCategory(category.value)">
          <text>{{ category.label }}</text><text v-if="unreadFor(category.value)" class="chip-count">{{ unreadFor(category.value) }}</text>
        </view>
      </view>
    </scroll-view>

    <view v-if="communityEnabled && activeCategory === 'community'" class="community-shortcuts">
      <view
        v-for="shortcut in communityShortcuts"
        :key="shortcut.value"
        :class="['community-shortcut', `shortcut-${shortcut.value}`, { active: communityFilter === shortcut.value }]"
        @click="communityFilter = communityFilter === shortcut.value ? 'all' : shortcut.value"
      >
        <view class="shortcut-top"><text class="shortcut-icon">{{ shortcut.icon }}</text><text class="shortcut-count">{{ shortcut.count }}</text></view>
        <text class="shortcut-label">{{ shortcut.label }}</text>
        <text class="shortcut-hint">{{ shortcut.hint }}</text>
      </view>
    </view>

    <view class="list-toolbar">
      <text class="list-title">{{ listTitle }}</text>
      <view :class="['unread-filter', { active: unreadOnly }]" @click="toggleUnreadOnly"><view class="filter-dot" /><text>仅看未读</text></view>
    </view>

    <view v-if="errorMessage && !items.length" class="state-card error-card">
      <view class="state-icon">!</view><text class="state-title">消息加载失败</text><text class="state-copy">{{ errorMessage }}</text><button class="retry-button" @click="reload">重新加载</button>
    </view>
    <view v-else-if="loading && !items.length" class="skeleton-list"><view v-for="index in 3" :key="index" class="skeleton-card tm-skeleton" /></view>

    <view v-if="visibleItems.length" class="msg-list">
      <view v-for="item in visibleItems" :key="item.id" class="msg-row" :class="{ unread: !item.read_at }" @click="openNotification(item)">
        <view :class="['msg-icon', `tone-${item.category}`]">{{ categoryMark(item.category) }}</view>
        <view class="msg-main">
          <view class="l1"><b>{{ item.title }}</b><text>{{ formatTime(item.created_at) }}</text></view>
          <view class="l2">{{ item.body }}</view>
        </view>
        <text v-if="!item.read_at" class="msg-dot" />
      </view>
    </view>

    <view v-if="!loading && !visibleItems.length && !errorMessage" class="state-card">
      <view class="state-icon">📭</view><text class="state-title">{{ unreadOnly ? '当前没有未读消息' : '暂无消息' }}</text><text class="state-copy">{{ activeCategory ? `有新的${categoryText(activeCategory)}消息时会在这里提醒你` : '有新的任务、订单或资产变化时会在这里提醒你' }}</text>
    </view>

    <button v-if="items.length && hasMore" class="load-more" :loading="loadingMore" :disabled="loadingMore" @click="loadMore">加载更多</button>
    <text v-else-if="items.length && !hasMore" class="list-end">已展示全部消息</text>
    <!-- #ifdef MP-WEIXIN -->
    <view v-if="showSubscriptionPopup" class="subscription-mask" @click="closeSubscriptionPopup">
      <view class="subscription-popup" @click.stop>
        <view class="popup-close" @click="closeSubscriptionPopup">✕</view>
        <view class="popup-title">剩余通知次数：<text class="popup-count">{{ totalAvailableGrants }}</text></view>
        <text class="popup-copy">当你离开小程序，有新消息时，我们将通过微信「服务通知」提醒。「剩余通知次数」代表你能收到提醒的次数。</text>
        <button v-if="!allGroupsBanned" class="popup-plus" :loading="Boolean(subscribingContext)" :disabled="Boolean(subscribingContext)" @click="increaseSubscription">+1</button>
        <view v-else class="popup-banned">
          <text>你已在微信设置中关闭订阅消息，开启后才能收到提醒。</text>
          <button class="popup-settings" @click="openWechatSettings">去开启</button>
        </view>
        <view class="popup-oa">
          <text>关注公众号可无限次接收消息提醒</text>
          <text class="popup-oa-link" @click="openOfficialAccountSubscription">了解详情 ›</text>
        </view>
      </view>
    </view>
    <!-- #endif -->
    <AppTabBar current-target="account" />
  </view>
</template>

<script setup lang="ts">
import { formatDateTime as formatTime } from '@/utils/dateTime'
import { onLoad, onReachBottom, onShow } from '@dcloudio/uni-app'
import { computed, ref } from 'vue'
import {
  getNotificationPreference,
  getWechatSubscriptionOptions,
  listNotifications,
  markAllNotificationsRead,
  markNotificationRead,
  updateNotificationPreference,
  recordWechatSubscriptionResults,
  type AppNotification,
  type NotificationCategory,
  type NotificationPreference,
  type NotificationSubscriptionContext,
  type WechatSubscriptionGroup,
  type WechatSubscriptionOptions,
  type WechatSubscriptionResult,
} from '@/api/notifications'
import { ApiError } from '@/api/http'
import AppTabBar from '@/components/AppTabBar.vue'
import { useAuthStore } from '@/stores/auth'
import { useModulesStore } from '@/stores/modules'
import { navigateToLogin } from '@/utils/authRedirect'

type CategoryFilter = '' | NotificationCategory
type CommunityFilter = 'all' | 'comments' | 'likes' | 'reviews'
type TogglePreferenceKey = 'wechat_enabled' | 'sms_enabled' | 'marketing_subscribed'
type QuietHourKey = 'quiet_hours_start' | 'quiet_hours_end'
interface PendingWechatSubscriptionResults { request_id: string; results: WechatSubscriptionResult[] }

const auth = useAuthStore()
const modules = useModulesStore()
const externalNotificationsEnabled = computed(() => modules.externalNotifications)
const items = ref<AppNotification[]>([])
const preference = ref<NotificationPreference | null>(null)
const wechatSubscriptions = ref<WechatSubscriptionOptions | null>(null)
const activeCategory = ref<CategoryFilter>('')
const communityFilter = ref<CommunityFilter>('all')
const unreadOnly = ref(false)
const unreadTotal = ref(0)
const categoryUnreadCounts = ref<Partial<Record<NotificationCategory, number>>>({})
const total = ref(0)
const page = ref(1)
const pageSize = 10
const hasMore = ref(false)
const loading = ref(false)
const loadingMore = ref(false)
const markingAll = ref(false)
const savingPreference = ref(false)
const subscribingContext = ref<NotificationSubscriptionContext | ''>('')
const loadingWechatSubscriptions = ref(false)
const subscriptionCursors = ref<Partial<Record<NotificationSubscriptionContext, number>>>({})
const showSettings = ref(false)
const errorMessage = ref('')
let requestVersion = 0

const categories: Array<{ value: CategoryFilter; label: string }> = [
  { value: '', label: '全部' },
  { value: 'task', label: '任务' },
  { value: 'order', label: '订单' },
  { value: 'after_sale', label: '售后' },
  { value: 'asset', label: '资产' },
  { value: 'community', label: '社区' },
  { value: 'circle', label: '圈子' },
  { value: 'material', label: '资料' },
  { value: 'system', label: '系统' },
]

const communityFilterMeta: Array<{ value: CommunityFilter; label: string; hint: string; icon: string }> = [
  { value: 'comments', label: '评论与回复', hint: '同学正在回应你', icon: '评' },
  { value: 'likes', label: '收到的赞', hint: '看看谁为你点赞', icon: '赞' },
  { value: 'reviews', label: '审核与组团', hint: '内容与活动进度', icon: '审' },
]

const communityShortcuts = computed(() => communityFilterMeta.map((item) => ({
  ...item,
  count: items.value.filter((notification) => communitySceneGroup(notification.scene_code) === item.value).length,
})))
/** 社区模块关闭时（如审核期），互动消息入口/分类/内容整体隐藏 */
const communityEnabled = computed(() => modules.isEnabled('module_community'))
const materialEnabled = computed(() => modules.isLaunched('module_material'))
const visibleCategories = computed(() => categories.filter((item) => (item.value !== 'community' || communityEnabled.value) && (item.value !== 'material' || materialEnabled.value)))
const visibleItems = computed(() => {
  const source = communityEnabled.value
    ? items.value
    : items.value.filter((notification) => notification.category !== 'community')
  const filtered = materialEnabled.value
    ? source
    : source.filter((notification) => notification.category !== 'material')
  return activeCategory.value !== 'community' || communityFilter.value === 'all'
    ? filtered
    : filtered.filter((notification) => communitySceneGroup(notification.scene_code) === communityFilter.value)
})
const listTitle = computed(() => {
  if (activeCategory.value !== 'community') return activeCategory.value ? categoryText(activeCategory.value) : '全部消息'
  return communityFilterMeta.find((item) => item.value === communityFilter.value)?.label || '社区消息'
})

// 微信小程序原生胶囊覆盖右上角，右侧操作需按胶囊位置避让，否则按钮点击会被胶囊拦截。
const subnavRightStyle = ref<Record<string, string>>({})
function initCapsuleInset() {
  // #ifdef MP-WEIXIN
  try {
    const menu = uni.getMenuButtonBoundingClientRect()
    const system = uni.getSystemInfoSync()
    if (!menu || !menu.left || !system.windowWidth) return
    subnavRightStyle.value = { marginRight: `${system.windowWidth - menu.left + 12}px` }
  } catch {
    // 旧基础库拿不到胶囊信息时回退到样式表中的固定内边距
  }
  // #endif
}

onLoad((options?: Record<string, string | undefined>) => {
  initCapsuleInset()
  const category = options?.category
  if (category && categories.some((item) => item.value === category)) activeCategory.value = category as NotificationCategory
})
onShow(() => { void initialize() })
onReachBottom(() => { if (hasMore.value && !loadingMore.value) void loadMore() })

async function initialize() {
  if (!auth.isAuthenticated) { navigateToLogin(); return }
  await modules.ensureReady()
  if (!communityEnabled.value && activeCategory.value === 'community') activeCategory.value = ''
  if (!materialEnabled.value && activeCategory.value === 'material') activeCategory.value = ''
  if (!externalNotificationsEnabled.value) wechatSubscriptions.value = null
  await Promise.all([loadNotifications(true), loadPreference(), externalNotificationsEnabled.value ? loadWechatSubscriptions() : Promise.resolve()])
}

async function loadPreference() {
  if (!auth.accessToken || preference.value) return
  try { preference.value = await getNotificationPreference(auth.accessToken) }
  catch (error) { toast(error, '通知偏好加载失败') }
}

async function loadWechatSubscriptions() {
  // #ifndef MP-WEIXIN
  return
  // #endif
  if (!externalNotificationsEnabled.value || !auth.accessToken || loadingWechatSubscriptions.value) return
  loadingWechatSubscriptions.value = true
  subscriptionPopupAutoChecked = false
  try {
    const pendingStatus = await syncPendingWechatSubscriptionResults()
    if (pendingStatus === 'synced') { maybeAutoOpenSubscriptionPopup(); return }
    if (pendingStatus === 'discarded') uni.showToast({ title: '订阅模板已更新，请重新授权', icon: 'none' })
    wechatSubscriptions.value = await getWechatSubscriptionOptions(auth.accessToken)
    maybeAutoOpenSubscriptionPopup()
  } catch (error) {
    wechatSubscriptions.value = null
    toast(error, '订阅配置加载失败')
  } finally {
    loadingWechatSubscriptions.value = false
  }
}

async function subscribeWechat(group: WechatSubscriptionGroup) {
  if (!externalNotificationsEnabled.value || !auth.accessToken || subscribingContext.value || !group.template_ids.length) return
  subscribingContext.value = group.context
  try {
    // #ifdef MP-WEIXIN
    const pendingStatus = await syncPendingWechatSubscriptionResults()
    if (pendingStatus === 'pending') {
      uni.showToast({ title: '上次授权结果仍待同步', icon: 'none' })
      return
    }
    if (pendingStatus === 'discarded') {
      wechatSubscriptions.value = await getWechatSubscriptionOptions(auth.accessToken)
      uni.showToast({ title: '订阅模板已更新，请重新点击授权', icon: 'none' })
    }

    const currentGroup = wechatSubscriptions.value?.groups.find((item) => item.context === group.context) ?? group
    const templateIds = selectableWechatTemplateIds(currentGroup)
    if (!templateIds.length) {
      uni.showToast({ title: '当前提醒已有可用授权', icon: 'none' })
      return
    }

    let result: Awaited<ReturnType<typeof uni.requestSubscribeMessage>>
    try {
      result = await uni.requestSubscribeMessage({ tmplIds: templateIds })
    } catch (error) {
      toast(error, '订阅授权未完成')
      return
    }

    const statuses: WechatSubscriptionResult[] = templateIds.map((templateId) => ({ template_id: templateId, status: String((result as unknown as Record<string, unknown>)[templateId] || 'reject') }))
    const requestId = `wechat-subscription-${Date.now()}-${Math.random().toString(36).slice(2, 12)}`
    uni.setStorageSync(pendingWechatSubscriptionStorageKey(), { request_id: requestId, results: statuses } satisfies PendingWechatSubscriptionResults)
    const syncStatus = await syncPendingWechatSubscriptionResults()
    if (syncStatus === 'pending') {
      uni.showToast({ title: '授权已完成，结果稍后自动同步', icon: 'none' })
      return
    }
    if (syncStatus === 'discarded') {
      wechatSubscriptions.value = await getWechatSubscriptionOptions(auth.accessToken)
      uni.showToast({ title: '订阅模板已更新，请重新授权', icon: 'none' })
      return
    }
    const accepted = statuses.filter((item) => item.status === 'accept' || item.status === 'acceptWithAudio').length
    uni.showToast({ title: accepted > 0 ? '订阅授权成功' : '未开启订阅提醒', icon: accepted > 0 ? 'success' : 'none' })
    // #endif
    // #ifndef MP-WEIXIN
    uni.showToast({ title: '请在小程序中完成订阅授权', icon: 'none' })
    // #endif
  } catch (error) { toast(error, '订阅操作失败') }
  finally { subscribingContext.value = '' }
}

function availableGrantCount(group: WechatSubscriptionGroup) { return group.grants.reduce((sum, grant) => sum + grant.available_count, 0) }

interface SubscriptionReminder { title: string; copy: string; action: string; kind: 'settings' | 'subscribe'; group: WechatSubscriptionGroup | null }

/** 分组内全部模板都被用户在微信设置中关闭时，只能引导用户去设置页开启。 */
function isGroupBanned(group: WechatSubscriptionGroup) {
  const statuses = group.template_ids.map((templateId) => group.grants.find((grant) => grant.template_id === templateId)?.status ?? 'not_requested')
  return statuses.length > 0 && statuses.every((status) => status === 'ban')
}
/** 剩余次数低于 3 次即提示补充，避免下一次业务通知恰好发不出去。 */
function needsSubscriptionTopUp(group: WechatSubscriptionGroup) { return !isGroupBanned(group) && availableGrantCount(group) < 3 }
function subscriptionStatusText(group: WechatSubscriptionGroup) {
  if (isGroupBanned(group)) return '已关闭'
  const total = availableGrantCount(group)
  if (total > 0) return `剩余 ${total} 次`
  return group.grants.some((grant) => grant.status === 'reject') ? '未开启' : '已用完'
}
function subscriptionStatusClass(group: WechatSubscriptionGroup) {
  if (isGroupBanned(group)) return 'closed'
  return availableGrantCount(group) < 3 ? 'warn' : 'ok'
}
function subscriptionSceneHint(group: WechatSubscriptionGroup) {
  return ({ task: '任务接取、进度与审核结果提醒', order: '订单支付、发货与售后状态提醒', community: '评论、回复与内容审核提醒' } as Record<string, string>)[group.context] || '服务进度提醒'
}

/** 消息列表上方的主动提醒：次数耗尽或微信中关闭时给出直达入口。 */
const subscriptionReminder = computed<SubscriptionReminder | null>(() => {
  if (!externalNotificationsEnabled.value || !wechatSubscriptions.value?.configured) return null
  const groups = wechatSubscriptions.value.groups
  const banned = groups.filter(isGroupBanned)
  if (banned.length) {
    return {
      title: '订阅消息已在微信中关闭',
      copy: `${banned.map((group) => group.label).join('、')}无法推送，请到微信设置中重新开启。`,
      action: '去设置',
      kind: 'settings',
      group: null,
    }
  }
  const exhausted = groups.filter((group) => availableGrantCount(group) <= 0)
  if (exhausted.length) {
    return {
      title: '订阅提醒次数不足',
      copy: `${exhausted.map((group) => group.label).join('、')}的可用次数已用完，补充授权后才能继续接收微信通知。`,
      action: '立即补充',
      kind: 'subscribe',
      group: exhausted[0],
    }
  }
  return null
})

function handleSubscriptionReminder() {
  const reminder = subscriptionReminder.value
  if (!reminder) return
  if (reminder.kind === 'settings') { openWechatSettings(); return }
  openSubscriptionPopup()
}

/** 剩余次数弹窗：与「+1」交互对应，所有分组的可用授权次数之和。 */
const showSubscriptionPopup = ref(false)
let subscriptionPopupAutoChecked = false
const totalAvailableGrants = computed(() => (wechatSubscriptions.value?.groups ?? []).reduce((sum, group) => sum + availableGrantCount(group), 0))
const allGroupsBanned = computed(() => {
  const groups = wechatSubscriptions.value?.groups ?? []
  return groups.length > 0 && groups.every(isGroupBanned)
})

function openSubscriptionPopup() {
  if (wechatSubscriptions.value?.configured) showSubscriptionPopup.value = true
}
function closeSubscriptionPopup() { showSubscriptionPopup.value = false }

/** 每次进入消息中心时，若已没有任何可用次数则自动弹出补充入口。 */
function maybeAutoOpenSubscriptionPopup() {
  if (subscriptionPopupAutoChecked) return
  subscriptionPopupAutoChecked = true
  // #ifdef MP-WEIXIN
  if (wechatSubscriptions.value?.configured && totalAvailableGrants.value <= 0) showSubscriptionPopup.value = true
  // #endif
}

/** +1：优先补充剩余次数最少的分组，次数在授权成功后实时累加。 */
async function increaseSubscription() {
  const candidates = (wechatSubscriptions.value?.groups ?? []).filter((group) => !isGroupBanned(group))
  if (!candidates.length) { openWechatSettings(); return }
  const target = [...candidates].sort((a, b) => availableGrantCount(a) - availableGrantCount(b))[0]
  await subscribeWechat(target)
}

function openWechatSettings() {
  // #ifdef MP-WEIXIN
  uni.openSetting({ success: () => { void loadWechatSubscriptions() } })
  // #endif
}

function pendingWechatSubscriptionStorageKey() { return `task_mall_wechat_subscription_results:${auth.user?.id ?? 'anonymous'}` }
function wechatSubscriptionCursorStorageKey(context: NotificationSubscriptionContext) { return `task_mall_wechat_subscription_cursor:${auth.user?.id ?? 'anonymous'}:${context}` }

function pendingWechatSubscriptionResults(): PendingWechatSubscriptionResults | null {
  const stored = uni.getStorageSync(pendingWechatSubscriptionStorageKey()) as unknown
  if (!stored || typeof stored !== 'object' || Array.isArray(stored)) return null
  const candidate = stored as Record<string, unknown>
  if (typeof candidate.request_id !== 'string' || !candidate.request_id.trim() || !Array.isArray(candidate.results)) return null
  const results = candidate.results.filter((item): item is WechatSubscriptionResult => {
    if (!item || typeof item !== 'object' || Array.isArray(item)) return false
    const result = item as Record<string, unknown>
    return typeof result.template_id === 'string' && Boolean(result.template_id.trim()) && typeof result.status === 'string' && Boolean(result.status.trim())
  })
  return results.length === candidate.results.length && results.length ? { request_id: candidate.request_id, results } : null
}

async function syncPendingWechatSubscriptionResults(): Promise<'none' | 'synced' | 'discarded' | 'pending'> {
  if (!externalNotificationsEnabled.value) return 'none'
  const pending = pendingWechatSubscriptionResults()
  if (!pending || !auth.accessToken) return 'none'
  try {
    wechatSubscriptions.value = await recordWechatSubscriptionResults(auth.accessToken, pending.results, pending.request_id)
    uni.removeStorageSync(pendingWechatSubscriptionStorageKey())
    return 'synced'
  } catch (error) {
    if (!isTerminalWechatSubscriptionSyncFailure(error)) return 'pending'
    uni.removeStorageSync(pendingWechatSubscriptionStorageKey())
    return 'discarded'
  }
}

function isTerminalWechatSubscriptionSyncFailure(error: unknown) {
  return error instanceof ApiError
    && error.statusCode >= 400
    && error.statusCode < 500
    && ![401, 408, 425, 429].includes(error.statusCode)
}

function selectableWechatTemplateIds(group: WechatSubscriptionGroup) {
  const grants = new Map(group.grants.map((grant) => [grant.template_id, grant]))
  const templateIds = [...new Set(group.template_ids)]
  const neverRequested = templateIds.filter((templateId) => {
    const grant = grants.get(templateId)
    return !grant || grant.status === 'not_requested'
  })
  const exhausted = templateIds.filter((templateId) => {
    const grant = grants.get(templateId)
    return grant && grant.status !== 'not_requested' && grant.status !== 'ban' && grant.available_count <= 0
  })
  const selected = neverRequested.slice(0, 3)
  if (selected.length === 3 || !exhausted.length) return selected

  const storedCursor = Number(uni.getStorageSync(wechatSubscriptionCursorStorageKey(group.context)))
  const cursor = (subscriptionCursors.value[group.context] ?? (Number.isInteger(storedCursor) && storedCursor >= 0 ? storedCursor : 0)) % exhausted.length
  const rotated = [...exhausted.slice(cursor), ...exhausted.slice(0, cursor)]
  const exhaustedSelection = rotated.slice(0, 3 - selected.length)
  subscriptionCursors.value[group.context] = (cursor + exhaustedSelection.length) % exhausted.length
  uni.setStorageSync(wechatSubscriptionCursorStorageKey(group.context), subscriptionCursors.value[group.context])
  return [...selected, ...exhaustedSelection]
}

async function loadNotifications(reset: boolean) {
  if (!auth.accessToken) return
  const version = reset ? ++requestVersion : requestVersion
  errorMessage.value = ''
  if (reset) {
    loading.value = true
    page.value = 1
  } else {
    loadingMore.value = true
  }
  try {
    const response = await listNotifications(auth.accessToken, {
      page: page.value,
      page_size: pageSize,
      ...(activeCategory.value ? { category: activeCategory.value } : {}),
      unread_only: unreadOnly.value,
    })
    if (version !== requestVersion) return
    items.value = reset ? response.items : uniqueNotifications([...items.value, ...response.items])
    total.value = response.pagination.total
    hasMore.value = response.pagination.has_more
    unreadTotal.value = response.unread_total
    categoryUnreadCounts.value = response.category_unread_counts
  } catch (error) {
    if (version !== requestVersion) return
    errorMessage.value = error instanceof Error ? error.message : '请检查网络后重试'
    if (!reset) toast(error, '加载更多失败')
  } finally {
    if (version === requestVersion) {
      loading.value = false
      loadingMore.value = false
    }
  }
}

function reload() { void loadNotifications(true) }

async function loadMore() {
  if (!hasMore.value || loadingMore.value) return
  page.value += 1
  await loadNotifications(false)
  if (errorMessage.value) page.value = Math.max(1, page.value - 1)
}

function selectCategory(value: CategoryFilter) {
  if (activeCategory.value === value || loading.value) return
  activeCategory.value = value
  communityFilter.value = 'all'
  void loadNotifications(true)
}

function toggleUnreadOnly() {
  if (loading.value) return
  unreadOnly.value = !unreadOnly.value
  void loadNotifications(true)
}

async function readAll() {
  if (!auth.accessToken || unreadTotal.value === 0) return
  const confirmed = await uni.showModal({ title: '全部标记为已读', content: `将 ${unreadTotal.value} 条未读消息全部标记为已读，是否继续？`, confirmText: '全部已读' })
  if (!confirmed.confirm) return
  markingAll.value = true
  try {
    const response = await markAllNotificationsRead(auth.accessToken)
    unreadTotal.value = response.unread_total
    categoryUnreadCounts.value = {}
    if (unreadOnly.value) {
      items.value = []
      total.value = 0
      hasMore.value = false
    } else {
      const readAt = new Date().toISOString()
      items.value.forEach((item) => { item.read_at ||= readAt })
    }
    uni.showToast({ title: '已全部标记为已读', icon: 'success' })
  } catch (error) { toast(error, '操作失败') }
  finally { markingAll.value = false }
}

async function openNotification(item: AppNotification) {
  if (!auth.accessToken) return
  if (!item.read_at) {
    try {
      const updated = await markNotificationRead(auth.accessToken, item.id)
      item.read_at = updated.read_at || new Date().toISOString()
      unreadTotal.value = Math.max(0, unreadTotal.value - 1)
      categoryUnreadCounts.value[item.category] = Math.max(0, unreadFor(item.category) - 1)
      if (unreadOnly.value) {
        items.value = items.value.filter((entry) => entry.id !== item.id)
        total.value = Math.max(0, total.value - 1)
      }
    } catch (error) { toast(error, '消息状态更新失败'); return }
  }
  const target = notificationTarget(item)
  if (target) uni.navigateTo({ url: target })
}

async function changePreference(key: TogglePreferenceKey, event: Event) {
  if (!auth.accessToken || !preference.value || savingPreference.value) return
  const previous = preference.value[key]
  preference.value[key] = Boolean((event as CustomEvent<{ value: boolean }>).detail.value)
  await persistPreference(() => { if (preference.value) preference.value[key] = previous })
}

async function changeQuietHour(key: QuietHourKey, event: Event) {
  if (!preference.value || savingPreference.value) return
  const value = String((event as CustomEvent<{ value: string }>).detail.value || '')
  if (!/^\d{2}:\d{2}$/.test(value)) return
  const previous = preference.value[key]
  preference.value[key] = value
  await persistPreference(() => { if (preference.value) preference.value[key] = previous })
}

async function persistPreference(rollback: () => void) {
  if (!auth.accessToken || !preference.value) return
  savingPreference.value = true
  try {
    preference.value = await updateNotificationPreference(auth.accessToken, preference.value)
    uni.showToast({ title: '通知设置已保存', icon: 'success' })
  } catch (error) { rollback(); toast(error, '保存失败') }
  finally { savingPreference.value = false }
}

function unreadFor(category: CategoryFilter) { return category ? Number(categoryUnreadCounts.value[category] || 0) : unreadTotal.value }
function categoryText(value: string) { return ({ task: '任务', asset: '资产', order: '订单', after_sale: '售后', community: '社区', circle: '圈子', material: '资料', system: '系统' } as Record<string, string>)[value] || '系统' }
function categoryMark(value: string) { return ({ task: '任', asset: '资', order: '单', after_sale: '售', community: '聊', circle: '圈', material: '料', system: '系' } as Record<string, string>)[value] || '信' }
function uniqueNotifications(values: AppNotification[]) { return Array.from(new Map(values.map((item) => [item.id, item])).values()) }

function communitySceneGroup(sceneCode: string): Exclude<CommunityFilter, 'all'> {
  if (sceneCode === 'community_post_liked') return 'likes'
  if (sceneCode === 'community_post_commented' || sceneCode === 'community_comment_replied') return 'comments'
  return 'reviews'
}

function notificationTarget(item: AppNotification): string {
  const data = item.data || {}
  // 圈子公告：已入圈成员从通知直接切回对应圈子
  if (item.scene_code === 'circle_announcement_updated') {
    const circleId = firstString(data, ['circle_id'])
    return circleId ? `/pages-circle/join/index?circle=${encodeURIComponent(circleId)}` : '/pages-circle/join/index'
  }
  if (item.category === 'task') {
    const claimId = firstString(data, ['task_claim_id', 'claim_id'])
    if (claimId) return `/pages/task-claim/index?id=${encodeURIComponent(claimId)}`
    const taskId = firstString(data, ['task_id', 'task_public_id'])
    if (taskId) return `/pages/task-detail/index?id=${encodeURIComponent(taskId)}`
    return '/pages/tasks/index'
  }
  if (item.category === 'order') {
    const orderId = firstString(data, ['order_id', 'order_public_id'])
    return orderId ? `/pages/order-detail/index?id=${encodeURIComponent(orderId)}` : '/pages/orders/index'
  }
  if (item.category === 'after_sale') {
    const refundId = firstString(data, ['refund_id', 'after_sale_id', 'refund_public_id'])
    return refundId ? `/pages/after-sale-detail/index?id=${encodeURIComponent(refundId)}` : '/pages/after-sales/index'
  }
  if (item.category === 'asset') return '/pages/assets/index'
  if (item.category === 'circle') {
    const circleId = firstString(data, ['circle_id'])
    // 治理结果与公告类通知：回到对应圈子的入口页
    if ([
      'circle_announcement_updated', 'circle_announcement_reminded',
      'circle_member_muted', 'circle_member_unmuted', 'circle_member_role_changed', 'circle_member_removed',
    ].includes(item.scene_code)) {
      return circleId ? `/pages-circle/join/index?circle=${encodeURIComponent(circleId)}` : '/pages-circle/join/index'
    }
    const circlePostId = firstString(data, ['post_id', 'post_public_id'])
    if (circlePostId) return `/pages/community-detail/index?id=${encodeURIComponent(circlePostId)}`
    const circleTaskId = firstString(data, ['task_id', 'task_public_id'])
    if (circleTaskId) return `/pages/task-detail/index?id=${encodeURIComponent(circleTaskId)}`
    if (item.scene_code.startsWith('circle_material')) return '/pages-circle/materials/index'
    return circleId ? `/pages-circle/join/index?circle=${encodeURIComponent(circleId)}` : ''
  }
  if (item.category === 'community') {
    if (['post_review_pending', 'post_review_rejected', 'post_hidden', 'post_deleted', 'post_appeal_submitted', 'post_appeal_rejected'].includes(item.scene_code)) {
      return '/pages/community/index?view=mine'
    }
    const postId = firstString(data, ['post_id', 'post_public_id'])
    if (postId) return `/pages/community-detail/index?id=${encodeURIComponent(postId)}`
    const activityId = firstString(data, ['activity_id', 'activity_public_id'])
    if (activityId) return `/pages/community-activity-detail/index?id=${encodeURIComponent(activityId)}`
    return '/pages/community/index'
  }
  if (item.category === 'material') {
    if (item.scene_code === 'material_request_replied') return '/pages/material-request/index?tab=mine'
    if (item.scene_code === 'material_report_result') return '/pages/material/index'
    return '/pages/material-post/index?tab=mine'
  }
  return ''
}

function firstString(data: Record<string, unknown>, keys: string[]) {
  for (const key of keys) {
    const value = data[key]
    if (typeof value === 'string' && value.trim()) return value.trim()
  }
  return ''
}

function toast(error: unknown, fallback: string) { uni.showToast({ title: error instanceof Error ? error.message : fallback, icon: 'none' }) }

function goBack() {
  const pages = getCurrentPages()
  if (pages.length > 1) {
    uni.navigateBack()
    return
  }
  uni.reLaunch({ url: '/pages/account/index' })
}

function openOfficialAccountSubscription() {
  if (!externalNotificationsEnabled.value) return
  uni.navigateTo({ url: '/pages/wechat-subscribe/index' })
}
</script>

<style scoped>
.page{--green:#0BBF63;--green-deep:#08A152;--green-soft:#E7F9EF;--orange-soft:#FFF2E5;--orange-deep:#F2620A;--t1:#191B1F;--t2:#767C85;--t3:#AEB3BB;min-height:100vh;padding:0 24rpx 90rpx;background:#F4F6F4;box-sizing:border-box;color:var(--t1)}
.subnav{position:sticky;top:0;z-index:50;display:flex;align-items:center;height:88rpx;padding:calc(var(--status-bar-height) + 4rpx) 0 0;background:#F4F6F4}
.back{display:flex;align-items:center;justify-content:center;width:68rpx;height:68rpx;color:var(--t1);font-size:36rpx;font-weight:350}
.subnav-title{position:absolute;left:120rpx;right:120rpx;text-align:center;font-size:32rpx;font-weight:700}
.subnav-right{display:flex;align-items:center;margin-left:auto;gap:16rpx}
/* #ifdef MP-WEIXIN */
/* 兜底：拿不到胶囊矩形时，至少给右上角胶囊留出约 87px 宽度 */
.subnav-right{margin-right:196rpx}
/* #endif */
.right-action{color:var(--t2);font-size:24rpx}
.msg-grid{display:flex;margin-top:10rpx;padding:24rpx 0;border-radius:32rpx;background:#fff}
.msg-grid .m{display:flex;flex:1;align-items:center;flex-direction:column;gap:14rpx;font-size:22rpx;position:relative}
.msg-grid .mi{position:relative;display:flex;align-items:center;justify-content:center;width:92rpx;height:92rpx;border-radius:30rpx;font-size:40rpx}
.msg-badge{position:absolute;top:-10rpx;left:calc(50% + 16rpx);min-width:34rpx;height:34rpx;padding:0 8rpx;border-radius:17rpx;background:#FF3B30;color:#fff;font-size:20rpx;font-weight:700;display:flex;align-items:center;justify-content:center;border:4rpx solid #fff}
.category-scroll{width:100%;margin-top:20rpx;white-space:nowrap}
.category-list{display:inline-flex;gap:12rpx;padding:2rpx}
.category-chip{display:flex;align-items:center;gap:8rpx;padding:14rpx 21rpx;border:1rpx solid #EDEFEF;border-radius:999rpx;background:#fff;color:var(--t3);font-size:26rpx}
.category-chip.active{border-color:var(--green);background:var(--green);color:#fff}
.chip-count{display:flex;align-items:center;justify-content:center;min-width:28rpx;height:28rpx;padding:0 6rpx;border-radius:999rpx;background:#EDEFEF;color:var(--t2);font-size:24rpx}
.category-chip.active .chip-count{background:rgba(255,255,255,.2);color:#fff}
.settings-card{margin-top:18rpx;padding:22rpx;border-radius:24rpx;background:#fff}
.settings-head{display:flex;align-items:center;gap:16rpx;margin-bottom:16rpx}
.settings-icon{display:flex;align-items:center;justify-content:center;width:58rpx;height:58rpx;flex:none;border-radius:18rpx;background:var(--green-soft);color:var(--green-deep);font-size:30rpx}
.settings-head view text{display:block}
.settings-head view text:first-child{font-size:30rpx;font-weight:850}
.settings-head view text:last-child{margin-top:4rpx;color:var(--t2);font-size:22rpx}
.setting-row,.quiet-row{display:flex;align-items:center;justify-content:space-between;gap:16rpx;padding:16rpx 0;border-top:1rpx solid #EDEFEF;font-size:28rpx}
.quiet-row{align-items:flex-start}
.quiet-pickers{display:flex;align-items:center;gap:10rpx}
.time-value{padding:10rpx 15rpx;border:1rpx solid #EDEFEF;border-radius:12rpx;background:#f8fafa;color:var(--green-deep);font-size:22rpx}
.settings-note{padding-top:13rpx;color:var(--t2);font-size:22rpx;line-height:1.5}
.list-toolbar{display:flex;align-items:center;justify-content:space-between;margin:28rpx 4rpx 8rpx}
.list-title{font-size:28rpx;font-weight:700}
.unread-filter{display:flex;align-items:center;gap:8rpx;color:var(--t3);font-size:24rpx}
.filter-dot{width:24rpx;height:24rpx;border:2rpx solid #aebcbc;border-radius:50%;box-sizing:border-box}
.unread-filter.active{color:var(--green-deep)}
.unread-filter.active .filter-dot{border:7rpx solid var(--green)}
.msg-list{margin-top:8rpx;border-radius:32rpx;background:#fff;overflow:hidden}
.msg-row{display:flex;align-items:center;gap:22rpx;padding:24rpx 24rpx}
.msg-row+.msg-row{border-top:1rpx solid #F5F6F6}
.msg-icon{display:flex;align-items:center;justify-content:center;width:60rpx;height:60rpx;flex:none;border-radius:18rpx;font-size:24rpx;font-weight:800}
.msg-main{flex:1;min-width:0}
.msg-main .l1{display:flex;align-items:baseline;justify-content:space-between}
.msg-main .l1 b{font-size:28rpx;font-weight:700}
.msg-main .l1 text{font-size:22rpx;color:var(--t3)}
.msg-main .l2{font-size:24rpx;color:var(--t2);margin-top:6rpx;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.msg-dot{width:20rpx;height:20rpx;flex:none;border-radius:50%;background:#FF3B30}
.tone-asset{background:#FFF3DF;color:#B46600}
.tone-order{background:#EDF4F4;color:#214B52}
.tone-after_sale{background:#FFF0EF;color:#CE4D55}
.tone-community{background:#E8F8F3;color:#16866C}
.tone-system{background:#EEF1F2;color:#53656B}
.tone-material{background:#EEF6FF;color:#2563EB}
.state-card{margin-top:20rpx;padding:64rpx 30rpx;text-align:center;border-radius:24rpx;background:#fff}
.state-icon{width:82rpx;height:82rpx;margin:0 auto;border-radius:25rpx;background:var(--green-soft);color:var(--green-deep);font-size:40rpx;display:flex;align-items:center;justify-content:center}
.state-title{display:block;margin-top:18rpx;font-size:30rpx;font-weight:700}
.state-copy{display:block;margin-top:8rpx;color:var(--t2);font-size:24rpx;line-height:1.55}
.error-card .state-icon{background:#FFF0F1;color:#C84455}
.retry-button{width:230rpx;height:66rpx;margin-top:22rpx;border-radius:16rpx;background:var(--green);color:#fff;font-size:28rpx;line-height:66rpx}
.retry-button::after{border:0}
.skeleton-card{height:190rpx;margin-top:18rpx;border-radius:24rpx}
.load-more{width:260rpx;height:68rpx;margin:28rpx auto 0;border:1rpx solid #EDEFEF;border-radius:16rpx;background:#fff;color:var(--green-deep);font-size:28rpx;line-height:66rpx}
.load-more::after{border:0}
.list-end{padding:30rpx 0 4rpx;text-align:center;color:var(--t3);font-size:24rpx}
.community-shortcuts{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12rpx;margin-top:18rpx}
.community-shortcut{min-width:0;padding:18rpx 14rpx;border-radius:22rpx;background:#fff;box-sizing:border-box}
.community-shortcut.active{background:#E7F9EF}
.shortcut-top{display:flex;align-items:center;justify-content:space-between;gap:8rpx}
.shortcut-icon{display:flex;align-items:center;justify-content:center;width:46rpx;height:46rpx;border-radius:14rpx;background:#fff;color:var(--green-deep);font-size:22rpx;font-weight:800}
.shortcut-count{color:var(--t1);font-size:28rpx;font-weight:800}
.shortcut-label,.shortcut-hint{display:block}
.shortcut-label{margin-top:13rpx;color:var(--t1);font-size:26rpx;font-weight:700}
.shortcut-hint{margin-top:5rpx;overflow:hidden;color:var(--t2);font-size:22rpx;text-overflow:ellipsis;white-space:nowrap}
.subscription-section{margin-top:10rpx;padding:16rpx 15rpx;border-radius:17rpx;background:#F7F9F8}
.subscription-heading text{display:block}
.subscription-heading text:first-child{color:var(--t1);font-size:28rpx;font-weight:700}
.subscription-heading text:last-child{margin-top:4rpx;color:var(--t2);font-size:22rpx}
.subscription-list{display:flex;flex-direction:column;gap:12rpx;margin-top:14rpx}
.subscription-row{display:flex;align-items:center;gap:16rpx;padding:18rpx;border:1rpx solid #EDEFEF;border-radius:16rpx;background:#fff}
.subscription-info{flex:1;min-width:0}
.subscription-line{display:flex;align-items:center;justify-content:space-between;gap:12rpx}
.subscription-name{color:var(--t1);font-size:26rpx;font-weight:700}
.subscription-status{flex:none;font-size:22rpx}
.subscription-status.ok{color:var(--green-deep)}
.subscription-status.warn{color:#F2620A}
.subscription-status.closed{color:var(--t3)}
.subscription-desc{display:block;margin-top:6rpx;color:var(--t2);font-size:22rpx;line-height:1.4}
.subscription-op{flex:none;min-width:132rpx;height:60rpx;margin:0;padding:0 18rpx;border:1rpx solid #EDEFEF;border-radius:999rpx;background:#fff;color:var(--t2);font-size:24rpx;line-height:58rpx}
.subscription-op.primary{border-color:var(--green);background:var(--green);color:#fff}
.subscription-op::after{border:0}
.subscription-reminder{display:flex;align-items:center;gap:18rpx;margin-top:18rpx;padding:22rpx;border-radius:24rpx;background:#FFF7E8}
.reminder-icon{display:flex;align-items:center;justify-content:center;width:52rpx;height:52rpx;flex:none;border-radius:16rpx;background:#F2620A;color:#fff;font-size:28rpx;font-weight:800}
.reminder-body{flex:1;min-width:0}
.reminder-title{display:block;color:#191B1F;font-size:26rpx;font-weight:700}
.reminder-copy{display:block;margin-top:6rpx;color:#8A6D3B;font-size:22rpx;line-height:1.45}
.reminder-action{flex:none;color:#F2620A;font-size:24rpx;font-weight:700}
.subscription-mask{position:fixed;inset:0;z-index:200;display:flex;align-items:center;justify-content:center;padding:48rpx;background:rgba(0,0,0,.45)}
.subscription-popup{position:relative;width:100%;max-width:600rpx;padding:48rpx 40rpx 32rpx;border-radius:32rpx;background:linear-gradient(160deg,#E9FBF3,#D6F5EC);box-sizing:border-box}
.popup-close{position:absolute;top:20rpx;right:20rpx;display:flex;align-items:center;justify-content:center;width:48rpx;height:48rpx;color:#3E5A50;font-size:32rpx}
.popup-title{display:block;color:#191B1F;font-size:40rpx;font-weight:800}
.popup-count{margin-left:8rpx;color:#08A152;font-size:64rpx;font-weight:900}
.popup-copy{display:block;margin-top:20rpx;color:#3E5A50;font-size:24rpx;line-height:1.6}
.popup-plus{display:flex;align-items:center;justify-content:center;width:180rpx;height:180rpx;margin:36rpx auto 24rpx;border-radius:50%;background:linear-gradient(135deg,#7CE7B0,#3ED598);box-shadow:0 16rpx 32rpx rgba(11,191,99,.25);color:#fff;font-size:56rpx;font-weight:800;line-height:180rpx}
.popup-plus::after{border:0}
.popup-banned{margin:32rpx 0 20rpx;text-align:center;color:#3E5A50;font-size:24rpx;line-height:1.6}
.popup-settings{margin-top:16rpx;height:72rpx;border-radius:999rpx;background:#0BBF63;color:#fff;font-size:26rpx;line-height:72rpx}
.popup-settings::after{border:0}
.popup-oa{display:flex;align-items:center;justify-content:space-between;gap:16rpx;margin-top:12rpx;padding-top:20rpx;border-top:1rpx solid rgba(8,161,82,.15);color:#3E5A50;font-size:22rpx}
.popup-oa-link{flex:none;color:#08A152;font-weight:700}
@media screen and (max-width:360px){.quiet-row{align-items:flex-start;flex-direction:column}.quiet-pickers{align-self:stretch;justify-content:flex-end}}
</style>
