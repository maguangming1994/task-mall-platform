<template>
  <view class="page">
    <view v-if="resolvingAccount" class="state-page" aria-live="polite">
      <view class="state-card">
        <view class="state-mark loading-mark">···</view>
        <text class="state-title">正在确认登录状态</text>
        <text class="state-copy">请稍候</text>
      </view>
    </view>

    <view v-else-if="!hasCompletedLogin" class="state-page">
      <view class="guest-account" role="button" tabindex="0" @click="goLogin">
        <view class="state-mark">未</view>
        <text class="guest-title">未登录</text>
        <text class="guest-copy">{{ modules.reviewing ? '登录后查看任务进度、积分和订单。' : '登录后查看任务进度、校园钱包、积分和订单。' }}</text>
        <button class="guest-login-button" @click.stop="goLogin">{{ guestActionText }}</button>
      </view>
      <view class="guest-admin-entry" @click="openAdminWorkbench"><image src="/static/mine/shield-user.svg" mode="aspectFit" style="width:28rpx;height:28rpx;vertical-align:middle;flex:none" /> 审核管理员入口</view>
    </view>

    <template v-else>
    <view class="acc-head" :style="headStyle">
      <image class="acc-sky" src="/static/circle-pilot/sky.jpg" mode="aspectFill" />
      <view class="acc-bar">
        <text class="acc-bar-title">我的</text>
        <view class="acc-top" :style="topBarStyle">
          <button class="acc-icon-btn" aria-label="消息中心" @click="openNotifications">
            <image class="acc-icon-img" src="/static/mine/bell.svg" mode="aspectFit" />
            <text v-if="notificationStore.unreadTotal > 0" class="acc-msg-badge">{{ notificationStore.badgeText }}</text>
          </button>
          <button class="acc-icon-btn" aria-label="设置" @click="openPrivacy">
            <image class="acc-icon-img" src="/static/mine/settings.svg" mode="aspectFit" />
          </button>
        </view>
      </view>
    </view>

    <view class="user-card">
      <view class="user-main">
        <!-- #ifdef MP-WEIXIN -->
        <button class="user-avatar" open-type="chooseAvatar" :disabled="uploading" aria-label="更新头像" @click="chooseLegacyAvatar" @chooseavatar="onChooseWechatAvatar">
          <image v-if="displayAvatarUrl" :src="displayAvatarUrl" mode="aspectFill" @error="clearBrokenAvatar" />
          <text v-else>{{ uploading ? '···' : (auth.user?.nickname || '我').slice(0, 1) }}</text>
        </button>
        <!-- #endif -->
        <!-- #ifndef MP-WEIXIN -->
        <button class="user-avatar" :disabled="uploading" aria-label="更新头像" @click="chooseFallbackAvatar">
          <image v-if="displayAvatarUrl" :src="displayAvatarUrl" mode="aspectFill" @error="clearBrokenAvatar" />
          <text v-else>{{ uploading ? '···' : (auth.user?.nickname || '我').slice(0, 1) }}</text>
        </button>
        <!-- #endif -->
        <view class="user-info">
          <view class="user-name-row">
            <view v-if="nicknameEditing" class="user-name-box">
              <!-- #ifdef MP-WEIXIN -->
              <input v-model="nickname" class="user-nickname" type="nickname" maxlength="80" confirm-type="done" :focus="nicknameFocused" :disabled="savingNickname" placeholder="设置昵称" placeholder-style="color:#AEB3BB" @change="onNicknameChange" @blur="endNicknameEdit" @nicknamereview="onNicknameReview" />
              <!-- #endif -->
              <!-- #ifndef MP-WEIXIN -->
              <input v-model="nickname" class="user-nickname" type="text" maxlength="80" confirm-type="done" :focus="nicknameFocused" :disabled="savingNickname" placeholder="设置昵称" placeholder-style="color:#AEB3BB" @change="onNicknameChange" @blur="endNicknameEdit" />
              <!-- #endif -->
            </view>
            <text v-else class="user-name-text" @click="startNicknameEdit">{{ nickname || '设置昵称' }}</text>
          </view>
          <view class="user-school">
            <image class="user-school-ic" src="/static/mine/school.svg" mode="aspectFit" />
            <text class="user-school-name">{{ accountSubline }}</text>
          </view>
          <view class="user-tag">
            <image class="user-tag-ic" src="/static/mine/leaf.svg" mode="aspectFit" />
            <text>{{ memberLevel }}</text>
          </view>
        </view>
        <text class="user-arrow" aria-label="账号与安全" @click="openAccountSecurity">›</text>
      </view>
      <view class="user-stats">
        <view v-if="followEnabled" class="ust" @click="openFollows('following')"><b>{{ followingCount }}</b><span>关注</span></view>
        <view v-if="followEnabled" class="ust" @click="openFollows('followers')"><b>{{ followerCount }}</b><span>粉丝</span></view>
        <view class="ust"><b>0</b><span>信用分</span></view>
        <view class="ust"><b>{{ assets?.points.available ?? 0 }}</b><span>总积分</span></view>
      </view>
    </view>

    <DecorationRenderer
      v-if="decoration.sections.length"
      :page="decoration"
      @navigate="handleDecorationLink"
    />

    <view v-if="modules.isLaunched('module_membership')" class="vip-card">
      <image class="vip-crown" src="/static/mine/crown.png" mode="aspectFit" />
      <view class="vip-main">
        <text class="vip-title">校园PLUS会员</text>
        <text class="vip-sub">校园专属权益筹备中</text>
      </view>
      <text class="vip-btn">即将上线</text>
    </view>

    <view v-if="modules.isEnabled('module_wallet')" class="asset-card">
      <view v-for="item in assetEntries" :key="item.code" class="asset-item" @click="item.action">
        <view class="asset-frame">
          <image :class="['asset-ic', 'asset-' + item.code]" :src="item.icon" mode="aspectFit" />
        </view>
        <text class="asset-value">{{ item.value }}</text>
        <text class="asset-label">{{ item.label }}</text>
      </view>
    </view>

    <view v-if="activeTab" class="sec-card">
      <view class="sec-head">
        <view class="sec-tabs" role="tablist">
          <view v-for="tab in accountTabs" :key="tab.code" role="tab"
            :aria-selected="activeTab.code === tab.code"
            :class="['sec-tab', { selected: activeTab.code === tab.code }]"
            @click="selectedTab = tab.code">{{ tab.label }}</view>
        </view>
        <view class="sec-arrow" role="button" :aria-label="'进入' + activeTab.label" @click="activeTab.open()">›</view>
      </view>
      <swiper class="account-panels" :class="{ expanded: activeTab.code === 'module_community' }"
        :current="activeTabIndex" :duration="230" @change="changeAccountPanel">
        <swiper-item v-for="panel in accountTabs" :key="panel.code">
          <view v-if="panel.code === 'module_second_hand'" class="sec-row">
            <view class="sec-item" @click="openMySecondHand">
              <image class="sec-ic" src="/static/mine/publish.png" mode="aspectFit" />
              <text class="sec-num">{{ centerStats.second_hand.published }}</text>
              <text class="sec-label">我发布的</text>
            </view>
            <view class="sec-item" @click="openSecondHandOrders('seller')">
              <image class="sec-ic" src="/static/mine/gift.svg" mode="aspectFit" />
              <text class="sec-num">{{ centerStats.second_hand.sold }}</text>
              <text class="sec-label">我卖出的</text>
            </view>
            <view class="sec-item" @click="openSecondHandOrders('buyer')">
              <image class="sec-ic" src="/static/mine/cart.svg" mode="aspectFit" />
              <text class="sec-num">{{ centerStats.second_hand.bought }}</text>
              <text class="sec-label">我买到的</text>
            </view>
          </view>
          <view v-if="panel.code === 'module_tasks'" class="sec-row">
            <view v-if="auth.user?.can_publish_tasks || auth.user?.can_publish_talent_tasks" class="sec-item" @click="openPublisher">
              <image class="sec-ic" src="/static/mine/megaphone.svg" mode="aspectFit" />
              <text class="sec-num">{{ centerStats.tasks.published }}</text>
              <text class="sec-label">我发布的</text>
            </view>
            <view class="sec-item" @click="openTasks">
              <image class="sec-ic" src="/static/mine/accept.svg" mode="aspectFit" />
              <text class="sec-num">{{ centerStats.tasks.accepted }}</text>
              <text class="sec-label">我接的</text>
            </view>
            <view class="sec-item" @click="openTasks">
              <image class="sec-ic" src="/static/mine/play.svg" mode="aspectFit" />
              <text class="sec-num">{{ centerStats.tasks.in_progress }}</text>
              <text class="sec-label">进行中</text>
            </view>
            <view class="sec-item" @click="openTasks">
              <image class="sec-ic" src="/static/mine/favorite.png" mode="aspectFit" />
              <text class="sec-num">0</text>
              <text class="sec-label">待评价</text>
            </view>
          </view>
          <view v-if="panel.code === 'module_mall_trade'" class="sec-row">
            <view v-for="item in orderStatuses" :key="item.code" class="sec-item" @click="item.action">
              <image class="sec-ic" :src="item.iconSrc" mode="aspectFit" />
              <text class="sec-num">{{ item.count }}</text>
              <text class="sec-label">{{ item.displayLabel }}</text>
            </view>
          </view>
          <view v-if="panel.code === 'module_community'" class="cm-grid">
            <view v-for="item in communityServices" :key="item.code" class="cm-item" @click="item.action">
              <image class="sec-ic" :src="item.iconSrc" mode="aspectFit" />
              <text class="cm-label">{{ item.displayLabel }}</text>
            </view>
          </view>
        </swiper-item>
      </swiper>
    </view>

    <view class="fn-card">
      <view class="fn-head">
        <text class="fn-title">常用服务</text>
        <text class="fn-more" @click="openServices">全部服务 ›</text>
      </view>
      <view class="fn-grid">
        <view v-for="item in quickServices" :key="item.code" class="fn-cell" @click="item.action">
          <image class="fn-cell-ic" :src="item.iconSrc" mode="aspectFit" />
          <text class="fn-cell-label">{{ item.displayLabel }}</text>
        </view>
      </view>
    </view>

    <navigator url="/pages/task-claim/accounts" style="padding:28rpx;margin:24rpx;background:white;border-radius:20rpx">平台账号管理　›</navigator>
    <button class="logout" @click="logout">退出当前账号</button>
    </template>
    <text class="app-version">版本 {{ versionLabel }}</text>
    <AppTabBar current-target="account" variant="flat" />
  </view>
</template>

<script setup lang="ts">
import { mineArtwork } from '@/constants/mineArtwork'
import { onShow } from '@dcloudio/uni-app'
import { computed, nextTick, ref } from 'vue'
import AppTabBar from '@/components/AppTabBar.vue'
import DecorationRenderer from '@/components/decoration/DecorationRenderer.vue'
import { emptyDecorationPage, loadPageDecoration, type DecorationPageConfig } from '@/api/decoration'
import { loadAssetOverview, loadCenterStats, updateProfile, type AssetOverview, type CenterStats } from '@/api/account'
import { getOrderStats, type OrderStats } from '@/api/orders'
import { getCommunitySocialStats } from '@/api/community'
import { loadAppearanceContent, type AccountAppearance } from '@/api/appearance'
import { getSystemVersion } from '@/api/system'
import { resolveApiAssetUrl } from '@/api/http'
import { chooseAndUploadAvatar, uploadAvatarFromPath } from '@/api/upload'
import {
  accountCommunityCodes,
  accountQuickServiceCodes,
  visibleMineServices,
  type MineService,
  type MineServiceContext,
} from '@/constants/mineServices'
import { useAuthStore } from '@/stores/auth'
import { useNotificationStore } from '@/stores/notifications'
import { useAdminStore } from '@/stores/admin'
import { useModulesStore } from '@/stores/modules'
import { useIconConfigStore } from '@/stores/icons'
import { navigateToLogin } from '@/utils/authRedirect'

declare const wx: { canIUse(schema: string): boolean }

const auth = useAuthStore()
const notificationStore = useNotificationStore()
const admin = useAdminStore()
const releaseShort = ref('')
const versionLabel = computed(() => releaseShort.value ? `v${releaseShort.value}` : '版本未知')
const modules = useModulesStore()
const followEnabled = computed(() => modules.isLaunched('module_follow'))
const icons = useIconConfigStore()
const nickname = ref(auth.user?.nickname ?? '')
const avatarFileId = ref(auth.user?.avatar_file_id ?? '')
const avatarPreviewUrl = ref('')
const avatarLoadFailed = ref(false)
const brokenIcons = ref<Record<string,string>>({})
const assets = ref<AssetOverview | null>(null)
const orderStats = ref<OrderStats>({ pending_payment: 0, pending_fulfillment: 0, completed: 0, refund: 0 })
const centerStats = ref<CenterStats>({
  second_hand: { published: 0, sold: 0, bought: 0 },
  tasks: { published: 0, accepted: 0, in_progress: 0 },
  favorites: { product: 0, second_hand: 0, post: 0 },
  history: { product: 0, second_hand: 0, post: 0 },
})
const followingCount = ref(0)
const followerCount = ref(0)
const savingNickname = ref(false)
const nicknameEditing = ref(false)
const nicknameFocused = ref(false)

function startNicknameEdit() {
  nicknameEditing.value = true
  nextTick(() => { nicknameFocused.value = true })
}

function endNicknameEdit() {
  nicknameEditing.value = false
  nicknameFocused.value = false
}
const uploading = ref(false)
const accountAppearance = ref<AccountAppearance>({ profile_icon_url: '', service_icons: [] })
// 只有本地没有缓存用户、确实需要确认登录态时才展示全屏等待，避免每次返回页面都闪一次。
const resolvingAccount = ref(Boolean(auth.accessToken) && !auth.user)
const decoration = ref<DecorationPageConfig>(emptyDecorationPage())
// 微信小程序原生胶囊（右上角 ••• ⊙）不可遮挡、不可覆盖触摸；
// 用胶囊矩形把自定义图标行定位到胶囊左侧，并让头部内容下移避开。
const headStyle = ref<Record<string, string>>({})
const topBarStyle = ref<Record<string, string>>({})
function initCapsuleInset() {
  // #ifdef MP-WEIXIN
  try {
    const menu = uni.getMenuButtonBoundingClientRect()
    const system = uni.getSystemInfoSync()
    if (!menu || !menu.left || !menu.width || !system.windowWidth) return
    topBarStyle.value = {
      position: 'absolute',
      top: `${menu.top}px`,
      right: `${system.windowWidth - menu.left + 8}px`,
      height: `${menu.height}px`,
    }
    headStyle.value = { paddingTop: `${menu.bottom + 10}px` }
  } catch {
    // 旧基础库拿不到胶囊信息时保持默认流式布局
  }
  // #endif
}
let pendingReviewedNickname: string | null = null
let supportsNicknameReview = false
let supportsChooseAvatar = false
// #ifdef MP-WEIXIN
supportsNicknameReview = wx.canIUse('input.bindnicknamereview')
supportsChooseAvatar = wx.canIUse('button.open-type.chooseAvatar')
// #endif
const hasCompletedLogin = computed(() => Boolean(auth.isAuthenticated && auth.user?.phone_bound))
const guestActionText = computed(() => auth.accessToken && auth.user && !auth.user.phone_bound ? '继续完成登录' : '登录 / 注册')
const displayAvatarUrl = computed(() => resolveApiAssetUrl(avatarPreviewUrl.value || (avatarLoadFailed.value
  ? ''
  : auth.user?.avatar_url || (!avatarFileId.value ? accountAppearance.value.profile_icon_url : ''))))
const profileCompletion = computed(() => Math.min(100, (auth.user?.nickname.trim() ? 35 : 0) + (avatarFileId.value ? 35 : 0) + (auth.user ? 30 : 0)))
const memberLevel = computed(() => (profileCompletion.value >= 65 ? '成长成员' : '新同学'))
const accountSubline = computed(() => auth.user?.campus?.name || '校园用户')
const accountServiceContext = computed<MineServiceContext>(() => ({
  isEnabled: (code) => modules.isEnabled(code),
  isLaunched: (code) => modules.isLaunched(code),
  reviewing: modules.reviewing,
  phoneBound: Boolean(auth.user?.phone_bound),
  loggedIn: Boolean(auth.accessToken),
  campusAgent: false,
}))

// 入口定义集中在 constants/mineServices，这里只补图标来源与跳转动作。
function decorateService(item: MineService) {
  const resolved = icons.resolve(item.icon)
  const configured = accountAppearance.value.service_icons.find((icon) => icon.id === item.code)
  const src = resolveApiAssetUrl(configured?.icon_url) || (resolved === item.icon ? mineArtwork[item.code] || resolved : resolved)
  return {
    ...item,
    iconSrc: src && brokenIcons.value[item.code] !== src ? src : mineArtwork[item.code] || item.icon,
    displayLabel: item.label,
    action: () => openService(item),
  }
}

const selectedTab = ref('')
const accountTabs = computed(() => ([
  { code: 'module_second_hand', label: '我的闲置', open: openSecondHand },
  { code: 'module_tasks', label: '我的任务', open: openTasks },
  { code: 'module_mall_trade', label: '我的订单', open: () => openOrders() },
  { code: 'module_community', label: '校园社区', open: () => openCommunity() },
] as const).filter(tab => modules.isEnabled(tab.code)))
const activeTabIndex = computed(() => Math.max(0, accountTabs.value.findIndex(tab => tab.code === selectedTab.value)))
const activeTab = computed(() => accountTabs.value[activeTabIndex.value])

function changeAccountPanel(event: { detail: { current: number; source?: string } }) {
  const tab = accountTabs.value[event.detail.current]
  if (tab && event.detail.source === 'touch') selectedTab.value = tab.code
}

const orderStatuses = computed(() => [
  { code: 'order-pending', mark: '待', label: '待付款', count: orderStats.value.pending_payment, tone: 'blue', action: () => openOrders('pending'), icon: '/static/mine/wallet.png' },
  { code: 'order-review', mark: '审', label: '待履约', count: orderStats.value.pending_fulfillment, tone: 'orange', action: () => openOrders('reviewing'), icon: '/static/mine/chat.svg' },
  { code: 'order-completed', mark: '成', label: '已完成', count: orderStats.value.completed, tone: 'green', action: () => openOrders('completed'), icon: '/static/mine/done.svg' },
  { code: 'order-refund', mark: '售', label: '售后退款', count: orderStats.value.refund, tone: 'red', action: openAfterSales, icon: '/static/mine/refund.svg' },
].map((item) => ({ ...item, iconSrc: icons.resolve(item.icon), displayLabel: item.label })))
const assetEntries = computed(() => [
  {
    code: 'wallet',
    label: modules.reviewing ? '积分' : '钱包',
    value: modules.reviewing
      ? String(assets.value?.points.available ?? 0)
      : `¥${money(assets.value?.wallet.available_amount ?? 0)}`,
    icon: '/static/mine/wallet.png',
    action: openAssets,
  },
  {
    code: 'coupon',
    label: '优惠券',
    value: String(assets.value?.coupons.available ?? 0),
    icon: '/static/mine/coupon.png',
    action: openCoupons,
  },
  {
    code: 'favorite',
    label: '收藏',
    value: String(centerStats.value.favorites.product + centerStats.value.favorites.second_hand + centerStats.value.favorites.post),
    icon: '/static/mine/favorite.png',
    action: openFavorites,
  },
  {
    code: 'history',
    label: '足迹',
    value: String(centerStats.value.history.product + centerStats.value.history.second_hand + centerStats.value.history.post),
    icon: '/static/mine/footprint.png',
    action: openBrowseHistory,
  },
])
// 「常用服务」卡片：按优先级取过滤后的前 8 个入口，更多入口进「全部服务」页
const quickServices = computed(() => visibleMineServices(accountQuickServiceCodes, accountServiceContext.value)
  .slice(0, 8)
  .map(decorateService))
const communityServices = computed(() => visibleMineServices(accountCommunityCodes, accountServiceContext.value)
  .map((item) => ({
    ...item,
    iconSrc: decorateService(item).iconSrc,
    displayLabel: item.label,
    action: () => openService(item),
  })))

async function loadSystemVersion() {
  try {
    const version = await getSystemVersion()
    releaseShort.value = version.short || ''
  } catch {
    releaseShort.value = ''
  }
}

onShow(() => {
  void notificationStore.refresh()
  initCapsuleInset()
  void loadSystemVersion()
  void modules.ensureReady()
  void load()
  void loadDecoration()
})

async function loadDecoration() { decoration.value = (await loadPageDecoration()).pages.account }
function handleDecorationLink(link: string) {
  if (link.startsWith('tasks:')) {
    const categoryValue = link.slice('tasks:'.length)
    if (categoryValue) uni.setStorageSync('task_mall_hall_category', categoryValue)
    return uni.navigateTo({ url: '/pages/tasks/index' })
  }
  const routes: Record<string, string> = {
    tasks: '/pages/tasks/index',
    products: '/pages/products/index',
    community: '/pages/community/index',
    notifications: '/pages/notifications/index',
    orders: '/pages/orders/index',
    assets: '/pages/assets/index',
    push: '/pages/push-center/index',
    second_hand: '/pages/second-hand/index',
    secondhand: '/pages/second-hand/index',
    material: '/pages/material/index',
    express_pickup: '/pages-express/index',
    referrals: '/pages/referrals/index',
    identity: '/pages/identity-verification/index',
    address: '/pages/addresses/index',
    invite: '/pages/distribution/invite',
    mall: '/pages/products/index',
  }
  const url = routes[link]
  if (url) uni.navigateTo({ url })
}

async function load() {
  void modules.ensureReady()
  // 已缓存用户信息时静默刷新，不再展示「正在确认登录状态」。
  resolvingAccount.value = Boolean(auth.accessToken) && !auth.user
  if (!auth.accessToken) {
    assets.value = null
    orderStats.value = { pending_payment: 0, pending_fulfillment: 0, completed: 0, refund: 0 }
    centerStats.value = {
      second_hand: { published: 0, sold: 0, bought: 0 },
      tasks: { published: 0, accepted: 0, in_progress: 0 },
      favorites: { product: 0, second_hand: 0, post: 0 },
      history: { product: 0, second_hand: 0, post: 0 },
    }
    followingCount.value = 0
    followerCount.value = 0
    return
  }

  try {
    await auth.fetchCurrentUser()
    if (!hasCompletedLogin.value || !auth.accessToken) return
    const appearanceResult = await loadAppearanceContent()
    accountAppearance.value = appearanceResult.account
    nickname.value = auth.user?.nickname ?? ''
    avatarFileId.value = auth.user?.avatar_file_id ?? ''
    avatarPreviewUrl.value = ''
    avatarLoadFailed.value = false
    assets.value = await loadAssetOverview(auth.accessToken)
    // 关注未上线或父级社区关闭时不请求社交统计，避免触发 MODULE_DISABLED 提示。
    await modules.ensureReady()
    const [centerResult, orderResult] = await Promise.allSettled([
      loadCenterStats(auth.accessToken),
      modules.isEnabled('module_mall_trade') ? getOrderStats(auth.accessToken) : Promise.resolve(null),
    ])
    if (centerResult.status === 'fulfilled') centerStats.value = centerResult.value
    if (orderResult.status === 'fulfilled' && orderResult.value) orderStats.value = orderResult.value
    if (modules.isLaunched('module_follow')) {
      try {
        const stats = await getCommunitySocialStats(auth.accessToken)
        followingCount.value = stats.following_count
        followerCount.value = stats.follower_count
      } catch {
        followingCount.value = 0
        followerCount.value = 0
      }
    } else {
      followingCount.value = 0
      followerCount.value = 0
    }
  } finally {
    resolvingAccount.value = false
  }
}

async function onChooseWechatAvatar(event: { detail?: { avatarUrl?: string } }) {
  const path = event.detail?.avatarUrl
  if (path) await uploadAndSaveAvatar(path)
}

async function chooseLegacyAvatar() {
  if (supportsChooseAvatar || uploading.value) return
  await chooseFallbackAvatar()
}

async function chooseFallbackAvatar() {
  uploading.value = true
  try {
    const fileId = await chooseAndUploadAvatar(auth.accessToken)
    await saveAvatarFile(fileId)
  } catch (error) {
    if (!isSelectionCancelled(error)) showError(error, '头像更新失败')
  } finally { uploading.value = false }
}

async function uploadAndSaveAvatar(path: string) {
  const previousPreview = avatarPreviewUrl.value
  const previousLoadFailed = avatarLoadFailed.value
  avatarPreviewUrl.value = path
  avatarLoadFailed.value = false
  uploading.value = true
  try {
    await saveAvatarFile(await uploadAvatarFromPath(auth.accessToken, path))
  } catch (error) {
    avatarPreviewUrl.value = previousPreview
    avatarLoadFailed.value = previousLoadFailed
    showError(error, '头像更新失败')
  } finally { uploading.value = false }
}

async function saveAvatarFile(fileId: string) {
  applyUpdatedUser(await updateProfile(auth.accessToken, { avatar_file_id: fileId }))
  avatarFileId.value = auth.user?.avatar_file_id ?? ''
  avatarPreviewUrl.value = ''
  avatarLoadFailed.value = false
  await refreshAssets()
  uni.showToast({ title: '头像已更新', icon: 'success' })
}

async function onNicknameChange(event: unknown) {
  const inputEvent = event as { detail?: { value?: string }; target?: { value?: string } } | undefined
  const nextNickname = (inputEvent?.detail?.value ?? inputEvent?.target?.value ?? nickname.value).trim()
  nickname.value = nextNickname
  if (supportsNicknameReview) {
    pendingReviewedNickname = nextNickname
    return
  }

  await saveNickname(nextNickname)
}

async function onNicknameReview(event: unknown) {
  if (!supportsNicknameReview) return
  const detail = (event as { detail?: { pass?: boolean; timeout?: boolean } })?.detail
  const nextNickname = pendingReviewedNickname ?? nickname.value.trim()
  pendingReviewedNickname = null
  if (detail?.pass && !detail.timeout) {
    await saveNickname(nextNickname)
    return
  }

  nickname.value = auth.user?.nickname ?? ''
  uni.showToast({ title: detail?.timeout ? '昵称审核超时，请重试' : '昵称未通过安全审核', icon: 'none' })
}

async function saveNickname(nextNickname: string) {
  if (savingNickname.value) return
  const previousNickname = auth.user?.nickname ?? ''
  if (!nextNickname) {
    nickname.value = previousNickname
    uni.showToast({ title: '昵称不能为空', icon: 'none' })
    return
  }
  nickname.value = nextNickname
  if (nextNickname === previousNickname) return

  savingNickname.value = true
  try {
    applyUpdatedUser(await updateProfile(auth.accessToken, { nickname: nextNickname }))
    nickname.value = auth.user?.nickname ?? nextNickname
    await refreshAssets()
    uni.showToast({ title: '昵称已更新', icon: 'success' })
  } catch (error) {
    nickname.value = previousNickname
    showError(error, '昵称更新失败')
  } finally { savingNickname.value = false }
}

function applyUpdatedUser(user: NonNullable<typeof auth.user>) {
  auth.user = user
  auth.persist()
}

async function refreshAssets() {
  try { assets.value = await loadAssetOverview(auth.accessToken) }
  catch { /* 资料已保存，资产摘要可在下次进入页面时刷新。 */ }
}
function clearBrokenAvatar() {
  if (avatarPreviewUrl.value) {
    avatarPreviewUrl.value = ''
    return
  }
  avatarLoadFailed.value = true
}
function isSelectionCancelled(error: unknown) {
  return typeof error === 'object' && error !== null && 'errMsg' in error && String(error.errMsg).includes('cancel')
}
function showError(error: unknown, fallback: string) {
  const message = error instanceof Error
    ? error.message
    : typeof error === 'object' && error !== null && 'errMsg' in error ? String(error.errMsg) : fallback
  uni.showToast({ title: message || fallback, icon: 'none' })
}

function money(cents: number) { return (cents / 100).toFixed(2) }
function goLogin() { navigateToLogin('/pages/account/index') }
function openAssets() { uni.navigateTo({ url: '/pages/assets/index' }) }
function openFavorites() { uni.navigateTo({ url: '/pages/user-activity/index?mode=favorites' }) }
function openBrowseHistory() { uni.navigateTo({ url: '/pages/user-activity/index?mode=history' }) }
function openFollows(type: 'following' | 'followers') {
  const id = auth.user?.id
  if (!id) return
  uni.navigateTo({ url: `/pages/follows/index?id=${id}&type=${type}` })
}
function openCoupons() { uni.navigateTo({ url: '/pages/coupons/index' }) }

function openTasks() { uni.setStorageSync('task_mall_open_my_tasks', true); uni.reLaunch({ url: '/pages/tasks/index' }) }
function openPublisher() { uni.navigateTo({ url: '/pages/publisher/index' }) }
function openOrders(status?: string) { uni.navigateTo({ url: `/pages/orders/index${status ? `?status=${status}` : ''}` }) }
function openAfterSales() { uni.navigateTo({ url: '/pages/after-sales/index' }) }
function openNotifications() { uni.navigateTo({ url: '/pages/notifications/index' }) }
function openSecondHand() { uni.navigateTo({ url: '/pages/second-hand/index' }) }
function openMySecondHand() { uni.navigateTo({ url: '/pages/second-hand-my/index' }) }
function openSecondHandOrders(role?: 'buyer' | 'seller') { uni.navigateTo({ url: `/pages/second-hand-orders/index${role ? `?role=${role}` : ''}` }) }
function openPrivacy() { uni.navigateTo({ url: '/pages/privacy/index' }) }
function openAccountSecurity() { uni.navigateTo({ url: '/pages/account-security/index' }) }
function openAdminWorkbench() {
  // 管理员会话与普通用户会话独立：已登录直接进工作台，否则进管理员登录页
  const url = admin.isLoggedIn ? '/pages/admin/review/index' : '/pages/admin/login/index'
  uni.navigateTo({ url })
}
function openCommunity(category?: string) { uni.reLaunch({ url: `/pages/community/index${category ? `?category=${category}` : ''}` }) }
function openServices() { uni.navigateTo({ url: '/pages/services/index' }) }
/** 统一按入口定义里的真实落地页跳转 */
function openService(item: MineService) {
  const url = !admin.isLoggedIn && item.guestUrl ? item.guestUrl : item.url
  if (item.nav === 'reLaunch') {
    uni.reLaunch({ url })
    return
  }
  uni.navigateTo({ url })
}
async function logout() {
  const result = await uni.showModal({ title: '退出账号', content: '确认退出当前登录账号？' })
  if (!result.confirm) return
  await auth.logout()
  uni.reLaunch({ url: '/pages/index/index' })
}
</script>

<style scoped>
/* 校圈 v14 我的：蓝天校园头图 + 白色用户卡 + 黑金会员卡 + 3D 图标数据卡，390 设计稿数值 ×2 = rpx。 */
.page{--green:#0BBF63;--green-deep:#08A152;--green-soft:#E7F9EF;--gold:#F2C266;--t1:#161D18;--t2:#7C8580;--t3:#AFB6B2;--line:#F1F4F2;min-height:100vh;padding-bottom:24rpx;box-sizing:border-box;background:#F5F8F5;color:var(--t1)}
.acc-head{position:relative;min-height:304rpx;padding-top:calc(var(--status-bar-height) + 16rpx);overflow:hidden}
.acc-sky{position:absolute;top:0;left:0;width:100%;height:100%}
.acc-bar{position:relative;z-index:3;display:flex;align-items:center;justify-content:center;padding:14rpx 32rpx 0}
.acc-bar-title{font-size:36rpx;font-weight:800;color:#13251A;letter-spacing:1rpx}
.acc-top{position:absolute;right:0;display:flex;align-items:center;gap:14rpx;height:68rpx}
/* #ifndef MP-WEIXIN */
.acc-top{top:50%;transform:translateY(-50%)}
/* #endif */
.acc-icon-btn{position:relative;display:flex;align-items:center;justify-content:center;width:68rpx;height:68rpx;margin:0;padding:0;border-radius:50%;background:transparent}
.acc-msg-badge{position:absolute;top:-2rpx;right:-4rpx;min-width:26rpx;height:26rpx;padding:0 6rpx;box-sizing:border-box;border-radius:26rpx;background:#FF3B30;color:#fff;font-size:18rpx;line-height:26rpx;font-weight:800;text-align:center}
.acc-icon-btn::after{border:0}
.acc-icon-img{display:block;width:42rpx;height:42rpx}
.user-card{position:relative;z-index:5;margin:-104rpx 18rpx 0;padding:14rpx 24rpx 4rpx;border-radius:32rpx;background:#fff;box-shadow:0 2rpx 4rpx rgba(20,30,24,.03),0 16rpx 44rpx rgba(20,30,24,.07)}
.user-main{display:flex;align-items:center;gap:24rpx}
.user-avatar{display:flex;align-items:center;justify-content:center;width:176rpx;height:176rpx;flex:none;margin:0;padding:0;overflow:hidden;border:4rpx solid #fff;border-radius:50%;background:var(--green-soft);box-shadow:0 8rpx 24rpx rgba(11,191,99,.18);color:var(--green-deep);font-size:40rpx;font-weight:800;line-height:1}
.user-avatar::after{border:0}
.user-avatar image{width:100%;height:100%;border-radius:50%}
.user-info{min-width:0;flex:1}
.user-name-row{display:flex;align-items:center;gap:14rpx}
.user-name-box{width:260rpx;flex:none;overflow:hidden}
.user-name-text{overflow:hidden;max-width:320rpx;font-size:34rpx;font-weight:800;text-overflow:ellipsis;white-space:nowrap}
.user-nickname{width:100%;height:52rpx;padding:0;background:transparent;color:var(--t1);font-size:34rpx;font-weight:800;line-height:52rpx}
.user-school{display:flex;align-items:center;gap:8rpx;margin-top:10rpx}
.user-school-ic{width:26rpx;height:26rpx}
.user-school-name{overflow:hidden;max-width:420rpx;color:var(--t2);font-size:22rpx;text-overflow:ellipsis;white-space:nowrap}
.user-tag{display:inline-flex;align-items:center;gap:6rpx;height:34rpx;margin-top:12rpx;padding:0 14rpx;border-radius:17rpx;background:var(--green-soft);color:var(--green-deep);font-size:20rpx;font-weight:600}
.user-tag-ic{width:20rpx;height:20rpx}
.user-arrow{flex:none;padding:0 4rpx;color:var(--t3);font-size:34rpx;font-weight:300;line-height:1}
.user-stats{display:flex;padding:18rpx 0}
.ust{display:flex;flex:1;align-items:center;flex-direction:column;gap:6rpx}
.ust b{font-size:32rpx;font-weight:800;font-variant-numeric:tabular-nums}
.ust span{order:-1;color:var(--t1);font-size:24rpx}
.vip-card{position:relative;z-index:4;display:flex;align-items:center;gap:20rpx;margin:14rpx 18rpx 0;padding:18rpx 26rpx;overflow:hidden;border-radius:28rpx;background:linear-gradient(118deg,#2B2E33,#464B53 58%,#2A2D32);box-shadow:0 14rpx 36rpx rgba(30,33,38,.22);color:#F5C76A}
.vip-card::after{content:'';position:absolute;top:-160rpx;right:-60rpx;width:300rpx;height:300rpx;border-radius:50%;background:rgba(245,199,106,.08)}
.vip-crown{position:relative;width:62rpx;height:62rpx;flex:none}
.vip-main{position:relative;min-width:0;flex:1}
.vip-title{display:block;font-size:32rpx;font-weight:800;letter-spacing:1rpx}
.vip-sub{display:block;margin-top:8rpx;color:rgba(245,199,106,.7);font-size:20rpx}
.vip-btn{position:relative;display:flex;flex:none;align-items:center;height:54rpx;margin:0;padding:0 24rpx;border-radius:27rpx;background:linear-gradient(135deg,#F8D98A,#E8B84B);color:#5A3D00;font-size:21rpx;font-weight:800;line-height:54rpx;white-space:nowrap}
.vip-btn::after{border:0}
.asset-card{display:flex;margin:14rpx 18rpx 0;padding:14rpx 0;border-radius:28rpx;background:#fff;box-shadow:0 2rpx 4rpx rgba(20,30,24,.03),0 14rpx 40rpx rgba(20,30,24,.05)}
.asset-item{display:flex;min-width:0;flex:1;align-items:center;flex-direction:column;gap:8rpx}
.asset-frame{width:66rpx;height:66rpx;overflow:hidden;flex:none}
.asset-ic{display:block;width:100%;height:100%}
/* 原图为176px方形，券面约76×91，星标约118×117且偏右下。 */
.asset-coupon{transform:scale(1.78)}
.asset-favorite{transform:translate(-21%, -21%) scale(1.38)}
.asset-value{order:1;color:var(--green-deep);overflow:hidden;max-width:100%;padding:0 6rpx;font-size:30rpx;font-weight:800;font-variant-numeric:tabular-nums;text-overflow:ellipsis;white-space:nowrap}
.asset-label{color:var(--t1);font-size:23rpx}
.sec-card{margin:14rpx 18rpx 0;padding-bottom:8rpx;overflow:hidden;border-radius:28rpx;background:#fff;box-shadow:0 2rpx 4rpx rgba(20,30,24,.03),0 14rpx 40rpx rgba(20,30,24,.05)}
.sec-head{display:flex;align-items:center;padding:0 6rpx 0 12rpx;border-bottom:1rpx solid #edf3ef}
.sec-tabs{display:flex;flex:1}
.sec-tab{flex:1;text-align:center;position:relative;font-size:26rpx;line-height:88rpx;color:#64716b;white-space:nowrap}
.sec-tab.selected{color:var(--green-deep);font-weight:700}
.sec-tab.selected::after{content:'';position:absolute;bottom:0;left:50%;transform:translateX(-50%);width:44rpx;height:6rpx;border-radius:6rpx;background:var(--green)}
.sec-h{display:flex;align-items:center;gap:14rpx;color:var(--t1);font-size:32rpx;font-weight:700}
.sec-h::before{content:'';width:8rpx;height:26rpx;border-radius:4rpx;background:var(--green)}
.sec-arrow{width:66rpx;line-height:88rpx;text-align:center;color:#798780;font-size:40rpx}
.account-panels{height:190rpx}
.account-panels.expanded{height:276rpx}
.sec-row{display:flex;padding:24rpx 8rpx 12rpx}
.sec-item,.cm-item{display:flex;min-width:0;flex:1;align-items:center;flex-direction:column;gap:6rpx}
.sec-ic{display:block;width:72rpx;height:64rpx}
.sec-num{order:1;color:var(--green-deep);font-size:26rpx;font-weight:800;font-variant-numeric:tabular-nums}
.sec-label{color:var(--t1);font-size:24rpx;white-space:nowrap}
.cm-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:22rpx;padding:24rpx 12rpx 16rpx}
.cm-label{overflow:hidden;max-width:100%;color:var(--t1);font-size:24rpx;text-overflow:ellipsis;white-space:nowrap}
.fn-card{margin:14rpx 18rpx 0;overflow:hidden;border-radius:28rpx;background:#fff;box-shadow:0 2rpx 4rpx rgba(20,30,24,.03),0 14rpx 40rpx rgba(20,30,24,.05)}
.fn-head{display:flex;align-items:center;justify-content:space-between;padding:22rpx 24rpx 4rpx}
.fn-title{color:var(--t1);font-size:30rpx;font-weight:700}
.fn-more{color:var(--t3);font-size:24rpx}
.fn-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:22rpx 0;padding:12rpx 8rpx 18rpx}
.fn-cell{display:flex;min-width:0;align-items:center;flex-direction:column;gap:8rpx;padding:6rpx 0}
.fn-cell-ic{display:block;width:72rpx;height:64rpx}
.fn-cell-label{overflow:hidden;max-width:100%;color:var(--t1);font-size:23rpx;text-overflow:ellipsis;white-space:nowrap}
.logout{height:88rpx;margin:24rpx 24rpx 0;border-radius:24rpx;background:#fff;color:#D14343;font-size:28rpx;line-height:88rpx}
.logout::after{border:0}
.app-version{display:block;padding:20rpx 0 8rpx;color:#AEB3BB;font-size:22rpx;text-align:center}
.state-page{padding:calc(var(--status-bar-height) + 20rpx) 24rpx 0}
.state-card{display:flex;align-items:center;flex-direction:column;padding:120rpx 48rpx;border-radius:32rpx;background:#fff;box-shadow:0 2rpx 4rpx rgba(23,26,23,.03),0 12rpx 40rpx rgba(23,26,23,.05);text-align:center}
.state-mark{display:flex;align-items:center;justify-content:center;width:104rpx;height:104rpx;border-radius:32rpx;background:var(--green);color:#fff;font-size:40rpx;font-weight:800}
.loading-mark{background:var(--green-soft);color:var(--green-deep)}
.state-title{display:block;margin-top:32rpx;color:var(--t1);font-size:34rpx;font-weight:700}
.state-copy{display:block;margin-top:12rpx;color:var(--t2);font-size:26rpx}
.guest-account{position:relative;display:flex;align-items:center;flex-direction:column;padding:140rpx 48rpx 100rpx;overflow:hidden;border-radius:32rpx;background:linear-gradient(135deg,#12D978,#08A152);box-shadow:0 20rpx 48rpx rgba(8,161,82,.25);text-align:center}
.guest-account::before{content:'';position:absolute;top:-220rpx;right:-120rpx;width:440rpx;height:440rpx;border-radius:50%;background:rgba(255,255,255,.09)}
.guest-account .state-mark{position:relative;background:rgba(255,255,255,.2)}
.guest-title{display:block;margin-top:32rpx;color:#fff;font-size:44rpx;font-weight:800}
.guest-copy{display:block;max-width:520rpx;margin-top:16rpx;color:rgba(255,255,255,.85);font-size:26rpx;line-height:1.6}
.guest-login-button{position:relative;width:100%;height:88rpx;margin-top:56rpx;border-radius:44rpx;background:#fff;color:var(--green-deep);font-size:30rpx;font-weight:800;line-height:88rpx}
.guest-login-button::after{border:0}
.guest-admin-entry{display:block;margin-top:32rpx;color:#767C85;font-size:24rpx;text-align:center}
</style>
