<template>
  <view class="page" :class="{ 'circle-inbox': circleInbox, 'task-inbox': taskInbox }">
    <view v-if="taskInbox" class="task-nav">
      <view class="task-back" role="button" aria-label="返回" @click="backFromTasks">‹</view>
      <text>任务消息</text>
      <view class="task-options" role="button" aria-label="任务消息选项" @click="taskOptions">{{ unreadOnly ? '仅未读' : '•••' }}</view>
    </view>
    <template v-else>
    <CircleSky v-if="circleInbox" />
    <CirclePeopleHeader v-if="circleInbox" :preview="circlePreview" :title="showSettings ? '消息设置' : '消息中心'" :unread="unreadFor('circle') > 0" back @back="showSettings ? showSettings = false : goBack()" @messages="showSettings = !showSettings">
      <text v-if="!showSettings" class="open-alerts" @click="showSettings = true">设置</text>
    </CirclePeopleHeader>
    <view v-else class="msg-head">
      <image class="msg-head-sky" src="/static/campus-v2/messages.jpg" mode="aspectFill" />
      <view class="msg-head-bar">
        <view class="msg-back" role="button" aria-label="返回" @click="goBack">‹</view>
        <text class="msg-head-title">{{ showSettings ? '消息设置' : activeCategory === 'task' ? '任务消息' : '消息中心' }}</text>
        <view class="msg-head-right" :style="subnavRightStyle">
          <text v-if="unreadTotal > 0" class="head-pill pill-green" @click="readAll">全部已读</text>
          <view class="head-pill pill-white" @click="showSettings = !showSettings">
            <image class="head-pill-ic" src="/static/mine/settings.svg" mode="aspectFit" />
            <text>{{ showSettings ? '收起' : '设置' }}</text>
          </view>
        </view>
      </view>
    </view>

    <view v-if="circleInbox && showSettings" class="circle-alerts">
      <template v-if="preference?.circle_alerts">
        <view v-for="entry in alertOptions" :key="entry.key" class="alert-option">
          <view class="alert-art" :class="'alert-' + entry.key" />
          <view class="setting-copy"><text>{{ entry.name }}</text><text>{{ entry.hint }}</text></view>
          <switch color="#095aff" :disabled="savingPreference" :checked="preference.circle_alerts[entry.key]" @change="changeCircleAlert(entry.key, $event)" />
        </view>
        <text class="settings-note">设置适用于账号下的所有圈子。关闭后新消息保留在列表，不再提示未读。重要通知仍会送达。</text>
      </template>
      <view v-else class="state-card" @click="retryPreference">暂未取得圈子设置，点击重新加载</view>
    </view>
    <view v-else-if="showSettings && preference" class="settings-card">
      <view class="settings-head"><view class="settings-icon"><image class="settings-icon-img" src="/static/mine/msg-system.svg" mode="aspectFit" /></view><view><text>通知偏好</text><text>外部渠道可关闭，站内关键记录始终保留</text></view></view>
      <view v-if="externalNotificationsEnabled" class="setting-row"><view class="setting-copy"><text>服务通知</text><text>接收任务、订单与资产提醒</text></view><switch :color="circleInbox ? '#145eff' : '#0BBF63'"  :checked="preference.wechat_enabled" :disabled="savingPreference" @change="changePreference('wechat_enabled', $event)" /></view>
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
      <view v-if="externalNotificationsEnabled" class="setting-row"><view class="setting-copy"><text>短信通知</text><text>用于重要状态及安全验证</text></view><switch :color="circleInbox ? '#145eff' : '#0BBF63'"  :checked="preference.sms_enabled" :disabled="savingPreference" @change="changePreference('sms_enabled', $event)" /></view>
      <view class="setting-row"><view class="setting-copy"><text>营销订阅</text><text>接收校园活动与优惠推荐</text></view><switch :color="circleInbox ? '#145eff' : '#0BBF63'"  :checked="preference.marketing_subscribed" :disabled="savingPreference" @change="changePreference('marketing_subscribed', $event)" /></view>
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

    <view v-if="!circleInbox" class="msg-grid mine-card">
      <view v-for="entry in gridEntries" :key="entry.value" class="m" @click="selectCategory(entry.value)">
        <view class="mi">
          <image class="mi-img" :src="entry.icon" mode="aspectFit" />
          <text v-if="unreadFor(entry.value)" class="msg-badge">{{ unreadFor(entry.value) > 99 ? '99+' : unreadFor(entry.value) }}</text>
        </view>
        <text class="m-label">{{ entry.label }}</text>
      </view>
    </view>

    <scroll-view v-if="!circleInbox" class="category-scroll" scroll-x :show-scrollbar="false">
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

    <view v-if="!circleInbox || !showSettings" class="list-toolbar">
      <text class="list-title">{{ circleInbox ? '圈子消息' : listTitle }}</text>
      <text v-if="circleInbox && unreadFor('circle')" class="circle-read-all" @click="readAll">全部已读</text>
      <view :class="['unread-filter' , { active: unreadOnly }]" @click="toggleUnreadOnly">
        <text>仅看未读</text>
        <view class="filter-switch"><view class="filter-dot" /></view>
      </view>
    </view>

    </template>
    <template v-if="!circleInbox || !showSettings">
    <view v-if="errorMessage && !items.length" class="state-card error-card">
      <view class="state-icon">!</view><text class="state-title">消息加载失败</text><text class="state-copy">{{ errorMessage }}</text><button class="retry-button" @click="reload">重新加载</button>
    </view>
    <view v-else-if="loading && !items.length" class="skeleton-list"><view v-for="index in 3" :key="index" class="skeleton-card tm-skeleton" /></view>

    <view v-if="taskInbox && visibleItems.length" class="task-groups">
      <view v-for="(group,index) in taskGroups" :key="group.key" class="task-group">
        <view v-if="group.latest.batch" class="batch-notice">
          <text class="batch-account" @click="openNotification(group.latest)">{{ group.latest.account }}</text>
          <text class="batch-open" @click="openNotification(group.latest,true)">查看整批 ›</text>
        </view>
        <view class="task-summary" @click="openNotification(group.first)">
          <image v-if="index===0" class="task-art" src="/static/campus-v2/task.jpg" mode="aspectFill" />
          <view class="task-overview">
            <view class="task-copy">
              <view class="task-name"><text :class="['step-mark',{warn:group.first.warn}]">{{ group.first.warn ? '!' : '✓' }}</text>{{ group.first.title }}</view>
              <view class="task-desc">{{ group.first.body }}</view>
              <text v-if="!group.steps.length" class="step-time">{{ group.first.stamp }}</text>
            </view>
            <view v-if="group.first.points" class="step-coins">
              <image src="/static/mine/coin.svg" mode="aspectFit" /><text>+{{ group.first.points }}</text>
            </view>
            <text v-else class="task-link">查看详情 ›</text>
          </view>
        </view>
        <view v-if="group.steps.length" class="task-progress">
          <view v-for="(step,i) in group.steps" :key="step.id" class="task-step" :class="{connected:i+1<group.steps.length}" @click="openNotification(step)">
            <text :class="['step-mark',{warn:step.warn}]">{{ step.warn ? '!' : '✓' }}</text>
            <view class="task-copy">
              <view class="step-title">{{ step.title }}</view>
              <text class="step-time">{{ step.stamp }}</text>
              <view class="step-body">{{ step.body }}</view>
            </view>
            <view v-if="step.points" class="step-coins">
              <image src="/static/mine/coin.svg" mode="aspectFit" /><text>+{{ step.points }}</text>
            </view>
          </view>
          <button class="task-detail-btn" @click="openNotification(group.latest)">{{ group.latest.batch?'查看本份':'查看详情' }}　›</button>
        </view>
      </view>
    </view>
    <view v-else-if="visibleItems.length" class="msg-list mine-card">
      <view v-for="item in visibleItems" :key="item.id" class="msg-row" :class="{ unread: !item.read_at }" @click="openNotification(item)">
        <image v-if="circleInbox" class="inbox-art" :src="circleMessageArt(item.scene_code || '')" mode="aspectFit" />
        <view v-else :class="['msg-icon', `tone-${item.category}`]">
          <image class="msg-icon-img" :src="categoryIcon(item.category)" mode="aspectFit" />
        </view>
        <view class="msg-main">
          <view class="l1">
            <view class="msg-title">
              <text v-if="!item.read_at" class="title-dot" />
              <text class="title-txt">{{ item.title }}</text>
            </view>
            <text class="msg-time">{{ formatTime(item.created_at) }}</text>
          </view>
          <view v-if="batchRef(item)" class="batch-account">{{ batchAccount(item) }}</view>
          <view class="l2">{{ item.body }}</view>
        </view>
        <text class="msg-arrow">›</text>
      </view>
    </view>

    <view v-if="!loading && !visibleItems.length && !errorMessage" class="state-card">
      <view class="state-icon"><image class="state-icon-img" src="/static/mine/msg-community.svg" mode="aspectFit" /></view><text class="state-title">{{ unreadOnly ? '当前没有未读消息' : '暂无消息' }}</text><text class="state-copy">{{ activeCategory ? `有新的${categoryText(activeCategory)}消息时会在这里提醒你` : '有新的任务、订单或资产变化时会在这里提醒你' }}</text>
    </view>

    <button v-if="items.length && hasMore" class="load-more" :loading="loadingMore" :disabled="loadingMore" @click="loadMore">加载更多</button>
    <text v-else-if="items.length && !hasMore" class="list-end">已展示全部消息</text>
    </template>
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
    <CircleTabBar v-if="circleInbox && inboxCircle.circle" />
    <AppTabBar v-else-if="!taskInbox" current-target="account" />
  </view>
</template>

<script setup lang="ts">
import { mineArtwork } from '@/constants/mineArtwork'
import CircleSky from '@/components/circle/CircleSky.vue'
import CirclePeopleHeader from '@/components/circle/CirclePeopleHeader.vue'
import { getCircleHome, type CircleMemberBrief } from '@/api/circles'
import { useCircleStore } from '@/stores/circle'
import CircleTabBar from '@/components/circle/CircleTabBar.vue'
import type { CircleAlert } from '@/api/notifications'
const alertOptions = [
  { key: 'circle', icon: 'q_note', name: '圈子消息', hint: '圈内新动态、成员变动等' },
  { key: 'announcement', icon: 'megaphone', name: '公告提醒', hint: '圈内公告发布、更新及提醒' },
  { key: 'task', icon: 'q_task', name: '任务提醒', hint: '圈内任务发布提醒' },
  { key: 'interaction', icon: 'q_chat', name: '互动消息', hint: '圈内评论、回复及点赞' },
  { key: 'material', icon: 'q_folder', name: '资料更新', hint: '圈内新资料发布提醒' },
] as const
function retryPreference() {
  preference.value = null
  void loadPreference()
}
async function changeCircleAlert(key: CircleAlert, event: Event) {
  const alerts = preference.value?.circle_alerts
  if (!alerts || savingPreference.value) return
  const previous = alerts[key]
  alerts[key] = Boolean((event as CustomEvent<{ value: boolean }>).detail.value)
  await persistPreference(() => { alerts[key] = previous })
}
const inboxCircle = useCircleStore()
const circlePreview = ref<CircleMemberBrief[]>([])
function circleMessageArt(scene: string) {
  const icon = scene.includes('material') ? 'q_folder' : scene.includes('announcement') ? 'megaphone'
    : scene.includes('task') ? 'q_task' : scene.includes('course') ? 'q_book' : 'q_chat'
  return '/static/circle-ui/02/' + icon + '.png'
}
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
import { useNotificationStore } from '@/stores/notifications'
import { useModulesStore } from '@/stores/modules'
import { navigateToLogin, redirectToLogin } from '@/utils/authRedirect'

type CategoryFilter = '' | NotificationCategory
type CommunityFilter = 'all' | 'comments' | 'likes' | 'reviews'
type TogglePreferenceKey = 'wechat_enabled' | 'sms_enabled' | 'marketing_subscribed'
type QuietHourKey = 'quiet_hours_start' | 'quiet_hours_end'
interface PendingWechatSubscriptionResults { request_id: string; results: WechatSubscriptionResult[] }

const auth = useAuthStore()
const notificationStore = useNotificationStore()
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
  { value: 'second_hand', label: '闲置' },
  { value: 'after_sale', label: '售后' },
  { value: 'asset', label: '资产' },
  { value: 'community', label: '社区' },
  { value: 'circle', label: '圈子' },
  { value: 'material', label: '资料' },
  { value: 'system', label: '系统' },
]

/** 九宫格入口：与设计稿一致的五个常用分类 */
const gridCategories: Array<{ value: CategoryFilter; label: string }> = [
  { value: 'system', label: '系统通知' },
  { value: 'task', label: '任务消息' },
  { value: 'order', label: '订单物流' },
  { value: 'community', label: '互动消息' },
  { value: 'second_hand', label: '闲置订单' },
]

const categoryIcons: Record<string, string> = {
  system: mineArtwork.bell,
  task: '/static/mine/msg-task.svg',
  order: mineArtwork.truck,
  second_hand: mineArtwork.parcel,
  after_sale: '/static/mine/msg-aftersale.svg',
  asset: '/static/mine/msg-asset.svg',
  community: '/static/mine/msg-community.svg',
  circle: '/static/mine/msg-circle.svg',
  material: '/static/mine/msg-material.svg',
}

const inboxArt: Record<string,string> = { task: 'msg1', community: 'msg3' }
function categoryIcon(value: string) {
  if (!circleInbox.value && inboxArt[value]) return '/static/campus-v2/' + inboxArt[value] + '.jpg'
  return categoryIcons[value] || categoryIcons.system
}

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
/** 社区模块关闭（如审核期）时同步隐藏九宫格里的「互动消息」入口 */
const gridEntries = computed(() => gridCategories
  .filter((item) => item.value !== 'community' || communityEnabled.value)
  .map((item) => ({ ...item, icon: categoryIcon(item.value) })))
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
const taskInbox = computed(() => !circleInbox.value && !showSettings.value && activeCategory.value === 'task')
const directTask = ref(false)
function backFromTasks() {
  if (directTask.value) goBack()
  else selectCategory('')
}
function taskOptions() {
  uni.showActionSheet({
    itemList: [unreadOnly.value ? '显示全部任务消息' : '仅看未读', '全部通知', '消息设置'],
    success: ({tapIndex}) => {
      if (tapIndex === 0) toggleUnreadOnly()
      if (tapIndex === 1) selectCategory('')
      if (tapIndex === 2) showSettings.value = true
    }
  })
}
function batchRef(item: AppNotification) {
  const ref = item.data?.batch_ref
  return item.category==='task' && typeof ref==='string' && /^[0-9A-HJKMNP-TV-Z]{26}$/i.test(ref) ? ref : ''
}
function batchAccount(item: AppNotification) {
  const position = Number(item.data?.batch_position)
  const handle = firstString(item.data || {}, ['account_handle'])
  return [position>0 ? '第 '+position+' 份' : '',handle ? '账号 '+handle : ''].filter(Boolean).join(' · ')
}
function taskStep(item: AppNotification) {
  const points = item.scene_code === 'task_reward_delivered'
    ? item.body.match(/积分\s*[:：+]?\s*([\d,]+)|\+([\d,]+)\s*积分/)
    : null
  return { ...item, points:points?.[1] || points?.[2] || '',
    batch:batchRef(item), account:batchAccount(item),
    warn:/reject|cancel|fail|expired|revision_required|due_soon/.test(item.scene_code),
    stamp:formatTime(item.created_at).replace(/^\d{4}-(\d{2})-(\d{2})/, '$1月$2日') }
}
const taskGroups = computed(() => {
  const groups = new Map<string, AppNotification[]>()
  for (const item of visibleItems.value) {
    const claim = firstString(item.data || {}, ['task_claim_id','claim_id'])
    const key = claim ? 'claim-'+claim : 'notice-'+item.id
    if (!groups.has(key)) groups.set(key, [])
    groups.get(key)!.push(item)
  }
  return Array.from(groups, ([key, entries]) => {
    const ordered = entries.slice().reverse().map(taskStep)
    return { key, first:ordered[0], steps:ordered.slice(1), latest:ordered[ordered.length-1] }
  })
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

const circleInbox = ref(false)
onLoad((options?: Record<string, string | undefined>) => {
  initCapsuleInset()
  unreadOnly.value = options?.unread === '1'
  showSettings.value = options?.settings === '1'
  const category = options?.category
  directTask.value = category === 'task'
  circleInbox.value = category === 'circle'
  if (circleInbox.value) inboxCircle.hydrate()
  if (category && categories.some((item) => item.value === category)) activeCategory.value = category as NotificationCategory
})
onShow(() => { void initialize() })
onReachBottom(() => { if (hasMore.value && !loadingMore.value) void loadMore() })

async function initialize() {
  if (!auth.isAuthenticated) { navigateToLogin(); return }
  if (circleInbox.value && inboxCircle.circle) {
    const id = inboxCircle.circle.id
    void getCircleHome(id, auth.accessToken).then(home => {
      if (id !== inboxCircle.circle?.id) return
      circlePreview.value = home.member_preview ?? []
      inboxCircle.updateMeta({ member_count: home.circle.member_count })
    }).catch(() => { circlePreview.value = [] })
  }
  await modules.ensureReady()
  if (!communityEnabled.value && activeCategory.value === 'community') activeCategory.value = ''
  if (!materialEnabled.value && activeCategory.value === 'material') activeCategory.value = ''
  if (!externalNotificationsEnabled.value) wechatSubscriptions.value = null
  await Promise.all([loadNotifications(true), loadPreference(), externalNotificationsEnabled.value ? loadWechatSubscriptions() : Promise.resolve()])
}

async function loadPreference() {
  if (!auth.accessToken || preference.value) return
  try { preference.value = await getNotificationPreference(auth.accessToken) }
  catch (error) {
    // The list request handles authentication for this page.
    if (!(error instanceof ApiError && error.statusCode === 401)) toast(error, '通知偏好加载失败')
  }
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

async function loadNotifications(reset: boolean): Promise<void> {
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
    categoryUnreadCounts.value = response.category_unread_counts ?? {}
    syncNotificationStore()
  } catch (error) {
    if (version !== requestVersion) return
    if (error instanceof ApiError && error.statusCode === 401 && !auth.accessToken) {
      redirectToLogin()
      return
    }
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
  if (loading.value || !hasMore.value || loadingMore.value) return
  page.value += 1
  await loadNotifications(false)
  if (errorMessage.value) page.value = Math.max(1, page.value - 1)
}

function selectCategory(value: CategoryFilter) {
  if (activeCategory.value === value || loading.value) return
  items.value = []
  hasMore.value = false
  activeCategory.value = value
  communityFilter.value = 'all'
  void loadNotifications(true)
}

function toggleUnreadOnly() {
  if (loading.value) return
  items.value = []
  hasMore.value = false
  unreadOnly.value = !unreadOnly.value
  void loadNotifications(true)
}

async function readAll() {
  if (!auth.accessToken || unreadTotal.value === 0) return
  const confirmed = await uni.showModal({ title: '全部标记为已读', content: circleInbox.value ? `将 ${unreadFor('circle')} 条圈子消息标记为已读？` : `将 ${unreadTotal.value} 条未读消息全部标记为已读，是否继续？`, confirmText: '全部已读' })
  if (!confirmed.confirm) return
  markingAll.value = true
  try {
    const response = await markAllNotificationsRead(auth.accessToken, circleInbox.value ? 'circle' : undefined)
    unreadTotal.value = response.unread_total
    categoryUnreadCounts.value = circleInbox.value ? { ...categoryUnreadCounts.value, circle: 0 } : {}
    if (unreadOnly.value) {
      items.value = []
      total.value = 0
      hasMore.value = false
    } else {
      const readAt = new Date().toISOString()
      items.value.forEach((item) => { item.read_at ||= readAt })
    }
    syncNotificationStore()
    uni.showToast({ title: '已全部标记为已读', icon: 'success' })
  } catch (error) { toast(error, '操作失败') }
  finally { markingAll.value = false }
}

async function openNotification(notification: AppNotification, wholeBatch = false) {
  const item = items.value.find(entry => entry.id === notification.id) || notification
  if (!auth.accessToken) return
  if (!item.read_at) {
    try {
      const updated = await markNotificationRead(auth.accessToken, item.id)
      item.read_at = updated.read_at || new Date().toISOString()
      unreadTotal.value = Math.max(0, unreadTotal.value - 1)
      categoryUnreadCounts.value[item.category] = Math.max(0, unreadFor(item.category) - 1)
      syncNotificationStore()
      if (unreadOnly.value) {
        items.value = items.value.filter((entry) => entry.id !== item.id)
        total.value = Math.max(0, total.value - 1)
      }
    } catch {
      // 标记已读失败不阻断查看：仅提示状态同步失败，继续打开消息内容。
      uni.showToast({ title: '消息状态同步失败', icon: 'none' })
    }
  }
  const target = wholeBatch && batchRef(item)
    ? '/pages/task-claim/accounts?batch='+encodeURIComponent(batchRef(item))
    : notificationTarget(item)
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
function syncNotificationStore() {
  notificationStore.apply({
    unread_total: unreadTotal.value,
    category_unread_counts: categoryUnreadCounts.value as Record<string, number>,
  })
}
function categoryText(value: string) { return ({ second_hand: '闲置', task: '任务', asset: '资产', order: '订单', after_sale: '售后', community: '社区', circle: '圈子', material: '资料', system: '系统' } as Record<string, string>)[value] || '系统' }
function uniqueNotifications(values: AppNotification[]) { return Array.from(new Map(values.map((item) => [item.id, item])).values()) }

function communitySceneGroup(sceneCode: string): Exclude<CommunityFilter, 'all'> {
  if (sceneCode === 'community_post_liked') return 'likes'
  if (sceneCode === 'community_post_commented' || sceneCode === 'community_comment_replied') return 'comments'
  return 'reviews'
}

function notificationTarget(item: AppNotification): string {
  const meal = item.data?.meal_draw_id
  if (item.scene_code?.startsWith('meal_') && /^[1-9]\d*$/.test(String(meal))) {
    return '/pages/lottery/meal?activity=' + String(meal)
  }
  const data = item.data || {}
  if (item.scene_code === 'campus_calendar_reminder') {
    const id = firstString(data, ['calendar_event_id'])
    return id ? '/pages-calendar/detail?id=' + encodeURIComponent(id) : '/pages/campus-calendar/index'
  }
  if (item.scene_code === 'identity_verified' || item.scene_code === 'identity_rejected') {
    return '/pages/identity-verification/index'
  }
  if (item.category === 'second_hand') {
    const orderId = firstString(data, ['order_id'])
    if (orderId) return '/pages/second-hand-order-detail/index?id=' + encodeURIComponent(orderId)
    const itemId = firstString(data, ['item_id'])
    return itemId ? '/pages/second-hand-detail/index?id=' + encodeURIComponent(itemId) : '/pages/second-hand-orders/index'
  }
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
.batch-notice{display:flex;align-items:center;gap:20rpx;padding:16rpx 24rpx;border-radius:18rpx;background:#edf5ff;margin-bottom:16rpx}
.batch-account{flex:1;min-width:0;font-size:25rpx;line-height:1.55;color:#244569;overflow-wrap:anywhere}
.batch-open{flex:none;font-size:25rpx;color:#165db5;padding:10rpx 0}
.page{--green:#0BBF63;--green-deep:#08A152;--green-soft:#E7F9EF;--orange-soft:#FFF2E5;--orange-deep:#F2620A;--t1:#161D18;--t2:#7C8580;--t3:#AEB3BB;min-height:100vh;padding:0 24rpx 90rpx;background:#F5F8F5;box-sizing:border-box;color:var(--t1)}
/* 普通消息中心：蓝天校园头图 + 右上角胶囊操作 */
.msg-head{position:relative;margin:0 -24rpx;padding-bottom:26rpx;overflow:hidden}
.msg-head-sky{position:absolute;top:0;left:0;width:100%;height:100%}
.msg-head::after{content:'';position:absolute;right:0;bottom:0;left:0;height:44rpx;background:linear-gradient(180deg,rgba(245,248,245,0),#F5F8F5)}
.msg-head-bar{position:relative;z-index:2;display:flex;align-items:center;height:84rpx;padding:calc(var(--status-bar-height) + 6rpx) 24rpx 0}
.msg-back{display:flex;align-items:center;justify-content:center;width:64rpx;height:64rpx;flex:none;border-radius:50%;background:rgba(255,255,255,.78);color:#13251A;font-size:36rpx;font-weight:400;line-height:1}
.msg-head-title{position:absolute;top:calc(var(--status-bar-height) + 6rpx);right:0;left:0;display:flex;align-items:center;justify-content:center;height:84rpx;color:#13251A;font-size:34rpx;font-weight:800;letter-spacing:1rpx;pointer-events:none}
.msg-head-right{position:relative;z-index:3;display:flex;align-items:center;gap:12rpx;margin-left:auto}
.head-pill{display:inline-flex;align-items:center;gap:6rpx;height:52rpx;padding:0 20rpx;border-radius:26rpx;font-size:23rpx;font-weight:600;line-height:52rpx;white-space:nowrap}
.head-pill-ic{width:26rpx;height:26rpx}
.pill-green{background:#DDF7E8;color:#08A152}
.pill-white{background:rgba(255,255,255,.92);color:#161D18;box-shadow:0 4rpx 12rpx rgba(20,30,24,.06)}
.subnav{position:sticky;top:0;z-index:50;display:flex;align-items:center;height:88rpx;padding:calc(var(--status-bar-height) + 4rpx) 0 0;background:#F5F8F5}
.back{display:flex;align-items:center;justify-content:center;width:68rpx;height:68rpx;color:var(--t1);font-size:36rpx;font-weight:350}
.subnav-title{position:absolute;left:120rpx;right:120rpx;text-align:center;font-size:32rpx;font-weight:700}
.subnav-right{display:flex;align-items:center;margin-left:auto;gap:16rpx}
/* #ifdef MP-WEIXIN */
/* 兜底：拿不到胶囊矩形时，至少给右上角胶囊留出约 87px 宽度 */
.subnav-right,.msg-head-right{margin-right:196rpx}
/* #endif */
.right-action{color:var(--t2);font-size:24rpx}
.msg-grid{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));margin-top:4rpx;padding:26rpx 8rpx 22rpx}
.msg-grid .m{position:relative;display:flex;align-items:center;flex-direction:column;gap:12rpx}
.msg-grid .mi{position:relative;display:flex;align-items:center;justify-content:center;width:92rpx;height:92rpx}
.mi-img{width:84rpx;height:84rpx}
.m-label{color:#3A3D43;font-size:22rpx;font-weight:500;line-height:1.2;text-align:center;white-space:nowrap}
.msg-badge{position:absolute;top:-4rpx;right:0;display:flex;align-items:center;justify-content:center;min-width:32rpx;height:32rpx;padding:0 7rpx;border:3rpx solid #fff;border-radius:16rpx;background:#FF3B30;color:#fff;font-size:19rpx;font-weight:700;box-sizing:border-box}
.category-scroll{width:100%;margin-top:20rpx;white-space:nowrap}
.category-list{display:inline-flex;gap:12rpx;padding:2rpx}
.category-chip{display:inline-flex;align-items:center;gap:8rpx;flex:none;padding:12rpx 22rpx;border:0;border-radius:999rpx;background:#EFF3EF;color:#4A554F;font-size:25rpx;font-weight:600;line-height:1.2}
.category-chip.active{background:var(--green);color:#fff;box-shadow:0 8rpx 18rpx rgba(11,191,99,.22)}
.chip-count{font-size:23rpx;font-weight:700;color:inherit;opacity:.75}
.category-chip.active .chip-count{opacity:1}
.settings-card{margin-top:20rpx;padding:24rpx;border-radius:28rpx;background:#fff}
.settings-head{display:flex;align-items:center;gap:16rpx;margin-bottom:16rpx}
.settings-icon{display:flex;align-items:center;justify-content:center;width:58rpx;height:58rpx;flex:none;border-radius:18rpx;background:#FFF5E6;color:var(--green-deep);font-size:30rpx}
.settings-icon-img{width:36rpx;height:36rpx}
.settings-head view text{display:block}
.settings-head view text:first-child{font-size:30rpx;font-weight:850}
.settings-head view text:last-child{margin-top:4rpx;color:var(--t2);font-size:22rpx}
.setting-row,.quiet-row{display:flex;align-items:center;justify-content:space-between;gap:16rpx;padding:16rpx 0;border-top:1rpx solid #EDEFEF;font-size:28rpx}
.quiet-row{align-items:flex-start}
.quiet-pickers{display:flex;align-items:center;gap:10rpx}
.time-value{padding:10rpx 15rpx;border:1rpx solid #EDEFEF;border-radius:12rpx;background:#f8fafa;color:var(--green-deep);font-size:22rpx}
.settings-note{padding-top:13rpx;color:var(--t2);font-size:22rpx;line-height:1.5}
.list-toolbar{display:flex;align-items:center;justify-content:space-between;margin:26rpx 6rpx 14rpx}
.list-title{color:var(--t1);font-size:30rpx;font-weight:800}
.unread-filter{display:flex;align-items:center;gap:10rpx;color:var(--t3);font-size:23rpx}
.filter-switch{display:flex;align-items:center;width:56rpx;height:32rpx;padding:3rpx;border-radius:16rpx;background:#DFE5E1;box-sizing:border-box}
.filter-dot{width:26rpx;height:26rpx;border-radius:50%;background:#fff;box-shadow:0 2rpx 4rpx rgba(20,30,24,.16)}
.unread-filter.active{color:var(--green-deep)}
.unread-filter.active .filter-switch{background:var(--green)}
.unread-filter.active .filter-dot{transform:translateX(24rpx)}
.msg-list{margin-top:4rpx}
.msg-row{display:flex;align-items:center;gap:20rpx;padding:26rpx 24rpx}
.msg-row+.msg-row{border-top:1rpx solid #F1F4F2}
.msg-icon{display:flex;align-items:center;justify-content:center;width:60rpx;height:60rpx;flex:none;border-radius:18rpx;font-size:24rpx;font-weight:800}
.msg-icon-img{width:38rpx;height:38rpx}
.msg-main{flex:1;min-width:0}
.msg-main .l1{display:flex;align-items:center;justify-content:space-between;gap:14rpx}
.msg-title{display:flex;flex:1;align-items:center;gap:8rpx;min-width:0}
.title-dot{width:12rpx;height:12rpx;flex:none;border-radius:50%;background:#FF3B30}
.title-txt{overflow:hidden;color:var(--t1);font-size:28rpx;font-weight:700;text-overflow:ellipsis;white-space:nowrap}
.msg-time{flex:none;color:var(--t3);font-size:22rpx}
.msg-main .l2{display:-webkit-box;overflow:hidden;margin-top:8rpx;color:var(--t2);font-size:24rpx;line-height:1.45;white-space:normal;word-break:break-all;-webkit-box-orient:vertical;-webkit-line-clamp:2}
.msg-arrow{flex:none;color:#C6CCC9;font-size:32rpx;font-weight:300;line-height:1}
.tone-asset{background:#F1EAFF}
.tone-order{background:#E6F6F0}
.tone-after_sale{background:#FFF1E5}
.tone-community{background:#EAF2FF}
.tone-system{background:#FFF6E3}
.tone-material{background:#EEF6FF}
.tone-task{background:#E7F9EF}
.tone-circle{background:#FFEAF1}
.state-card{margin-top:20rpx;padding:64rpx 30rpx;text-align:center;border-radius:28rpx;background:#fff}
.state-icon{width:82rpx;height:82rpx;margin:0 auto;border-radius:25rpx;background:var(--green-soft);color:var(--green-deep);font-size:40rpx;display:flex;align-items:center;justify-content:center}
.state-icon-img{width:44rpx;height:44rpx}
.state-title{display:block;margin-top:18rpx;font-size:30rpx;font-weight:700}
.state-copy{display:block;margin-top:8rpx;color:var(--t2);font-size:24rpx;line-height:1.55}
.error-card .state-icon{background:#FFF0F1;color:#C84455}
.retry-button{width:230rpx;height:66rpx;margin-top:22rpx;border-radius:16rpx;background:var(--green);color:#fff;font-size:28rpx;line-height:66rpx}
.retry-button::after{border:0}
.skeleton-card{height:190rpx;margin-top:18rpx;border-radius:24rpx}
.load-more{display:flex;align-items:center;justify-content:center;width:240rpx;height:64rpx;margin:26rpx auto 0;border:0;border-radius:32rpx;background:#EFF3EF;color:var(--green-deep);font-size:25rpx;line-height:64rpx}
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
.page.circle-inbox { background:#eff4fd; color:#0d1b3e; position:relative; isolation:isolate; --tm-theme-brand:#145eff; --tm-theme-brand-soft:#e7efff }
.circle-inbox .subnav { background:transparent; margin-bottom:74rpx }
.circle-inbox .subnav-right { border-radius:40rpx; padding:8rpx 16rpx; background:#ffffffeb }
.circle-inbox .right-action,.circle-inbox .unread-filter.active { color:#145eff }
.circle-inbox .settings-card,.circle-inbox .msg-list,.circle-inbox .msg-grid { background:white; border-radius:28rpx; box-shadow:0 10rpx 30rpx #264e9614 }
.circle-inbox .category-chip { white-space:nowrap; flex:none }
.circle-inbox .category-chip.active,.circle-inbox .subscription-op.primary { background:#125eff; color:#fff }
.circle-inbox .unread-filter.active .filter-switch { background:#145eff }
.circle-inbox .settings-icon { background:#e6efff; color:#145eff }
.inbox-heading { display:flex; flex-direction:column; gap:10rpx; font-size:42rpx; font-weight:800; padding:0 10rpx 32rpx }
.inbox-note { font-size:22rpx; color:#334766; font-weight:400; max-width:68% }
.inbox-art { flex:none; width:76rpx; height:76rpx; margin-right:18rpx }
.circle-inbox .category-list { gap:14rpx }
.circle-inbox .msg-row { padding:26rpx 20rpx }

.page:not(.circle-inbox){background:#faf7f1}
.msg-head{background:linear-gradient(120deg,#d2f7ff,#f7fffb);padding-bottom:142rpx}
.msg-head-sky{top:auto;bottom:0;height:152rpx;mask-image:linear-gradient(transparent,#000 25%)}
.msg-head-title{justify-content:flex-start;left:94rpx;right:auto;font-size:34rpx}
.msg-grid.mine-card{margin:-16rpx -12rpx 24rpx;position:relative;border-radius:38rpx}
.msg-grid .mi-img{width:94rpx;height:84rpx;border-radius:24rpx}
.page:not(.circle-inbox) .msg-icon-img{width:82rpx;height:72rpx;border-radius:24rpx}
.page.task-inbox{background:linear-gradient(#d9f9ef,#faf7f0 480rpx);padding:env(safe-area-inset-top) 28rpx calc(48rpx + env(safe-area-inset-bottom));color:#131e2b;box-sizing:border-box}
.task-nav,.task-overview,.task-name,.task-step,.step-mark{display:flex;align-items:center}
.task-nav{position:relative;justify-content:center;height:164rpx;font-size:39rpx;font-weight:800}
.task-back,.task-options{position:absolute;line-height:80rpx;font-weight:500}
.task-back{left:0;width:84rpx;font-size:62rpx}.task-options{right:4rpx;font-size:24rpx;text-align:right;min-width:84rpx}
.task-group+.task-group{margin-top:36rpx}
.task-summary,.task-progress{background:#fffefa;border-radius:38rpx;box-shadow:0 12rpx 34rpx #7e623210;overflow:hidden}
.task-art{display:block;width:100%;height:262rpx}
.task-overview{padding:30rpx 26rpx;gap:14rpx}
.task-copy{flex:1;min-width:0;overflow-wrap:anywhere}
.task-name,.step-title{font-weight:800;font-size:33rpx;gap:14rpx;line-height:1.4}
.step-mark{background:linear-gradient(150deg,#06d57f,#00ac60);border-radius:50%;width:40rpx;height:40rpx;color:white;font-size:26rpx;justify-content:center;flex:none;font-weight:800}
.step-mark.warn{background:#e99131}
.task-desc,.step-time{font-size:26rpx;line-height:1.55;color:#667383;margin-top:8rpx;display:block}
.task-link{font-size:25rpx;font-weight:bold;border:2rpx solid #baf1d3;color:#00a45d;border-radius:60rpx;padding:14rpx 20rpx;flex:none}
.task-progress{margin-top:30rpx;padding:42rpx 32rpx 40rpx}
.task-step{position:relative;align-items:flex-start;gap:26rpx;padding-bottom:66rpx}
.task-step.connected::before{content:"";position:absolute;left:18rpx;top:40rpx;bottom:0;background:#baebd4;width:5rpx}
.task-step .step-mark{margin-top:3rpx}
.step-time{margin-top:2rpx;font-size:24rpx}
.step-body{font-size:30rpx;line-height:1.6;margin-top:12rpx}
.step-coins{position:relative;align-self:center;width:136rpx;height:124rpx;flex:none}
.step-coins image{width:114rpx;height:114rpx}
.step-coins text{position:absolute;right:0;bottom:0;padding:3rpx 14rpx;background:#00bc68;border-radius:30rpx;color:white;font-weight:800;font-size:25rpx}
.task-detail-btn{background:linear-gradient(125deg,#0ac976,#00b368);border-radius:70rpx;color:white;font-size:32rpx;font-weight:700;line-height:88rpx}
.task-detail-btn::after{border:0}


.circle-inbox .subnav {margin-bottom:24rpx}
.circle-inbox .inbox-heading {display:flex;flex-direction:column;align-items:flex-start;gap:18rpx;margin:0 0 38rpx;padding:0 6rpx;max-width:68%;font-size:44rpx;overflow-wrap:anywhere}
.circle-inbox .list-toolbar {background:white;border-radius:24rpx;padding:18rpx 22rpx;margin-bottom:16rpx}
.circle-inbox .list-title {color:#105aff;background:#edf3ff;padding:8rpx 18rpx;border-radius:16rpx;font-size:26rpx}
.circle-inbox .inbox-art {width:92rpx;height:92rpx;flex:none}
.circle-inbox .title-dot {background:#ff354d}
.alert-option {display:flex;align-items:center;gap:18rpx;padding:26rpx 20rpx;border-radius:26rpx;background:white;margin-bottom:12rpx;box-shadow:0 8rpx 24rpx #16418b0a}
.alert-option image {width:92rpx;height:92rpx;flex:none}
.alert-option .setting-copy {display:flex;flex-direction:column;gap:8rpx;flex:1;min-width:0;font-size:30rpx;font-weight:750;color:#101d3a}
.alert-option .setting-copy text + text {font-size:22rpx;line-height:1.5;font-weight:400;color:#596987}
.alert-option switch {transform:scale(.85);transform-origin:right}
.circle-alerts .settings-note {display:block;margin:22rpx 10rpx;color:#536585;line-height:1.65}
.circle-inbox .msg-list .msg-row {padding:28rpx 20rpx;gap:16rpx;align-items:center}
.circle-inbox .msg-list .title-txt {font-size:29rpx;color:#101e3b;font-weight:750}
.circle-inbox .msg-list .msg-main {min-width:0}
.circle-inbox .inbox-heading .inbox-note {font-size:24rpx;color:#304261;font-weight:500}
.page.circle-inbox {padding:0 24rpx 40rpx;background:#f1f6ff}
.open-alerts,.circle-read-all {font-size:25rpx;font-weight:550;color:#145eff}
.open-alerts {margin-left:auto}
.circle-alerts .alert-option {box-sizing:border-box;min-height:146rpx;padding:16rpx 18rpx;gap:12rpx;margin-bottom:2rpx;background:#ffffffed;box-shadow:0 6rpx 16rpx #17447408}
.alert-art {width:117rpx;height:117rpx;flex:none;background:url('/static/circle-ui/11/art-2.png') no-repeat;background-size:640% 1280%;background-position-x:6.71%;mix-blend-mode:multiply}
.alert-circle {background-position-y:37.82%}
.alert-announcement {background-position-y:48.52%}
.alert-task {background-position-y:58.9%}
.alert-interaction {background-position-y:69.6%}
.alert-material {background-position-y:80.3%}
.circle-alerts .setting-copy text:first-child {font-size:32rpx;font-weight:800}
.circle-alerts .setting-copy text + text {font-size:23rpx;color:#334465}
.circle-alerts .alert-option switch {flex:none;transform:scale(.8)}
.circle-alerts .settings-note {font-size:21rpx}
.page.circle-inbox {padding:0 24rpx;background:linear-gradient(180deg,#e8f2ff,#f2f6fe 52%,#edf4ff)}
.circle-inbox .list-toolbar {margin:0 0 14rpx;padding:20rpx 24rpx}
.circle-inbox .msg-list {margin:0}
.circle-inbox .msg-list .msg-row {padding:32rpx 24rpx}
.circle-alerts .alert-option {padding:20rpx 22rpx;min-height:150rpx}
.circle-alerts .settings-note {margin:24rpx 14rpx 0}

.circle-inbox .msg-list {background:transparent;box-shadow:none}
.circle-inbox .msg-list .msg-row {padding:32rpx 22rpx;margin-bottom:8rpx;background:#ffffffed;border-radius:24rpx;border:1rpx solid #e8effb}
.circle-inbox .msg-list .title-txt {font-size:31rpx}
.circle-alerts .alert-option {margin-bottom:6rpx;border-radius:24rpx}

</style>
