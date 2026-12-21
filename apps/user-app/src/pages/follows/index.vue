<template>
  <view class="mine-page">
    <MineSkyHeader :title="title" />

    <view class="mine-body">
      <ModulePlaceholder v-if="modules.resolved && !followEnabled" code="module_follow" />
      <view v-else class="mine-card">
        <view class="fl-tabs">
          <view
            v-for="tab in tabList"
            :key="tab.type"
            :class="['fl-tab', { on: activeType === tab.type }]"
            role="button"
            :aria-label="tab.label"
            @click="switchType(tab.type)"
          >
            <text>{{ tab.label }}</text>
            <text v-if="counts[tab.type] !== null" class="fl-tab-count">{{ counts[tab.type] }}</text>
          </view>
        </view>

        <view v-if="loading" class="fl-skeleton">
          <view v-for="i in 4" :key="i" class="fl-skeleton-row tm-skeleton" />
        </view>

        <view v-else-if="needLogin" class="fl-state">
          <text class="mine-empty-title">登录后查看关注与粉丝</text>
          <text class="fl-state-copy">登录后可查看你关注的人和关注你的同学。</text>
          <button class="mine-btn-primary fl-retry" @click="goLogin">去登录</button>
        </view>

        <view v-else-if="loadError" class="fl-state">
          <text class="mine-empty-title">列表暂时打不开</text>
          <text class="fl-state-copy">{{ loadError }}</text>
          <button class="mine-btn-ghost fl-retry" @click="loadList(true)">重新加载</button>
        </view>

        <view v-else-if="!items.length" class="mine-empty">
          <image class="mine-empty-illus fl-illus" src="/static/mine/account/follow.jpg" mode="aspectFit" />
          <text class="mine-empty-title">{{ emptyTitle }}</text>
          <view class="fl-empty-copy">
            <text class="fl-empty-line">{{ emptyCopy[0] }}</text>
            <text class="fl-empty-line">{{ emptyCopy[1] }}</text>
          </view>
          <button v-if="activeType === 'following'" class="mine-btn-primary fl-cta" @click="goDiscover">
            <text>去社区发现</text>
            <text class="fl-cta-arrow">›</text>
          </button>
        </view>

        <view v-else class="fl-list">
          <view
            v-for="user in items"
            :key="user.id"
            class="fl-row"
            hover-class="fl-row-hover"
            :hover-stay-time="80"
            @click="openProfile(user.id)"
          >
            <image v-if="user.avatar_url" class="fl-avatar" :src="user.avatar_url" mode="aspectFill" />
            <view v-else class="fl-avatar fl-avatar-fallback">{{ avatarText(user.nickname) }}</view>
            <view class="fl-main">
              <view class="fl-name-line">
                <text class="fl-name">{{ user.nickname }}</text>
                <text v-if="user.verified" class="mine-pill fl-verified">已认证</text>
              </view>
              <text class="fl-subline">{{ user.bio || user.campus_name || '校园用户' }}</text>
            </view>
            <button
              v-if="!user.is_self"
              :class="['fl-follow', { followed: user.is_followed }]"
              :disabled="pendingId === user.id"
              @click.stop="toggleFollow(user)"
            >
              {{ user.is_followed ? '已关注' : '＋ 关注' }}
            </button>
            <text v-else class="fl-self">我</text>
          </view>
          <view class="fl-foot">{{ hasMore ? '上拉加载更多' : '没有更多了' }}</view>
        </view>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { onLoad, onReachBottom } from '@dcloudio/uni-app'
import {
  followCommunityUser,
  listCommunityFollowUsers,
  unfollowCommunityUser,
  type CommunityFollowListType,
  type CommunityFollowUser,
} from '@/api/community'
import { ApiError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import { useModulesStore } from '@/stores/modules'
import { navigateToLogin } from '@/utils/authRedirect'
import MineSkyHeader from '@/components/MineSkyHeader.vue'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'

const modules = useModulesStore()
const auth = useAuthStore()
const followEnabled = computed(() => modules.isLaunched('module_follow'))

const tabList: Array<{ type: CommunityFollowListType; label: string }> = [
  { type: 'following', label: '关注' },
  { type: 'followers', label: '粉丝' },
]

const targetUserId = ref('')
const activeType = ref<CommunityFollowListType>('following')
const items = ref<CommunityFollowUser[]>([])
const counts = reactive<Record<CommunityFollowListType, number | null>>({ following: null, followers: null })
const loading = ref(true)
const loadingMore = ref(false)
const hasMore = ref(false)
const loadError = ref('')
const needLogin = ref(false)
const page = ref(1)
const pendingId = ref('')

const title = computed(() => activeType.value === 'followers' ? '粉丝' : '关注')
const emptyTitle = computed(() => activeType.value === 'followers' ? '还没有粉丝' : '还没有关注的人')
const emptyCopy = computed<[string, string]>(() => (activeType.value === 'followers'
  ? ['分享更多校园动态，', '就会有同学来关注你。']
  : ['去社区发现页看看，', '关注感兴趣的同学。']))

onLoad(async (query) => {
  const type = String(query?.type || '')
  activeType.value = type === 'followers' ? 'followers' : 'following'
  targetUserId.value = String(query?.id || '') || (auth.user?.id ?? '')
  await modules.ensureReady()
  if (!followEnabled.value) {
    loading.value = false
    return
  }
  if (!targetUserId.value) {
    loading.value = false
    // 游客直接打开关注/粉丝页（无 id）时应引导登录，而不是报「用户信息无效」。
    if (!auth.isAuthenticated) needLogin.value = true
    else loadError.value = '用户信息无效，请稍后重试。'
    return
  }
  await loadList(true)
})

onReachBottom(() => {
  if (hasMore.value && !loading.value && !loadingMore.value) loadList(false)
})

async function loadList(reset = false) {
  if (loadingMore.value) return
  if (reset) {
    page.value = 1
    items.value = []
    hasMore.value = false
    loading.value = true
  } else {
    page.value += 1
    loadingMore.value = true
  }
  loadError.value = ''
  try {
    const result = await listCommunityFollowUsers(targetUserId.value, activeType.value, page.value, 20, auth.accessToken || undefined)
    items.value = reset ? result.items : [...items.value, ...result.items]
    hasMore.value = result.pagination.has_more
    counts[activeType.value] = result.pagination.total
  } catch (error) {
    if (!reset) page.value -= 1
    if (reset) loadError.value = errorMessage(error, '请稍后重试。')
    else uni.showToast({ title: errorMessage(error, '加载失败，请重试。'), icon: 'none' })
  } finally {
    loading.value = false
    loadingMore.value = false
  }
}

function switchType(type: CommunityFollowListType) {
  if (type === activeType.value || loading.value) return
  activeType.value = type
  loadList(true)
}

async function toggleFollow(user: CommunityFollowUser) {
  if (!auth.accessToken) {
    navigateToLogin(`/pages/follows/index?id=${targetUserId.value}&type=${activeType.value}`)
    return
  }
  if (pendingId.value) return
  pendingId.value = user.id
  try {
    const result = user.is_followed
      ? await unfollowCommunityUser(auth.accessToken, user.id)
      : await followCommunityUser(auth.accessToken, user.id)
    user.is_followed = result.is_followed
  } catch (error) {
    uni.showToast({ title: errorMessage(error, '操作失败，请重试。'), icon: 'none' })
  } finally {
    pendingId.value = ''
  }
}

function openProfile(id: string) {
  if (id === auth.user?.id) {
    uni.navigateTo({ url: '/pages/account/index' })
    return
  }
  uni.navigateTo({ url: `/pages/user-profile/index?id=${id}` })
}

function goDiscover() {
  uni.reLaunch({ url: '/pages/community/index' })
}

function goLogin() {
  navigateToLogin(`/pages/follows/index?type=${activeType.value}`)
}

function avatarText(nickname: string) {
  return (nickname || '同学').slice(0, 1)
}

function errorMessage(error: unknown, fallback: string) {
  return error instanceof ApiError && error.message ? error.message : fallback
}
</script>

<style scoped>
/* 关注 / 粉丝：蓝天头图 + 白卡胶囊 tab + 空状态双人插画，390 设计稿数值 ×2 = rpx。 */
.fl-tabs {
  display: flex;
  align-items: center;
  gap: 10rpx;
  padding: 26rpx 28rpx 22rpx;
  border-bottom: 1rpx solid #f1f4f2;
}

.fl-tab {
  display: flex;
  flex: 1;
  box-sizing: border-box;
  align-items: center;
  justify-content: center;
  gap: 10rpx;
  min-width: 148rpx;
  height: 60rpx;
  padding: 0 8rpx;
  border-radius: 30rpx;
  color: #161d18;
  font-size: 26rpx;
  font-weight: 600;
  white-space: nowrap;
}

.fl-tab.on {
  background: linear-gradient(135deg, #19cf78, #0aa957);
  box-shadow: 0 8rpx 20rpx rgba(11, 191, 99, .24);
  color: #fff;
  font-weight: 700;
}

.fl-tab-count {
  font-size: 23rpx;
  opacity: .82;
}

.fl-skeleton {
  padding: 24rpx 28rpx 8rpx;
}

.fl-skeleton-row {
  height: 132rpx;
  margin-bottom: 16rpx;
  border-radius: 24rpx;
}

.fl-state {
  display: flex;
  align-items: center;
  flex-direction: column;
  padding: 120rpx 48rpx;
  text-align: center;
}

.fl-state-copy {
  margin-top: 12rpx;
  color: #7c8580;
  font-size: 24rpx;
  line-height: 1.7;
}

.fl-retry {
  width: 300rpx;
  margin-top: 32rpx;
}

.fl-illus {
  width: 100%;
  max-width: 570rpx;
  height: 420rpx;
  margin-top: 16rpx;
}

.fl-empty-copy {
  display: flex;
  align-items: center;
  flex-direction: column;
  margin-top: 14rpx;
}

.fl-empty-line {
  color: #606a64;
  font-size: 28rpx;
  line-height: 1.7;
}

.fl-cta {
  gap: 10rpx;
  width: 420rpx;
  margin-top: 44rpx;
}

.fl-cta-arrow {
  font-size: 28rpx;
  font-weight: 700;
  line-height: 1;
}

.fl-list {
  padding: 8rpx 0 16rpx;
}

.fl-row {
  display: flex;
  align-items: center;
  gap: 20rpx;
  padding: 24rpx 28rpx;
}

.fl-row + .fl-row {
  border-top: 1rpx solid #f1f4f2;
}

.fl-row-hover {
  background: #f7faf8;
}

.fl-avatar {
  width: 96rpx;
  height: 96rpx;
  flex: none;
  overflow: hidden;
  border-radius: 28rpx;
  background: #e7f9ef;
}

.fl-avatar-fallback {
  display: flex;
  align-items: center;
  justify-content: center;
  color: #08a152;
  font-size: 36rpx;
  font-weight: 800;
}

.fl-main {
  min-width: 0;
  flex: 1;
}

.fl-name-line {
  display: flex;
  align-items: center;
  gap: 10rpx;
}

.fl-name {
  overflow: hidden;
  max-width: 300rpx;
  color: #161d18;
  font-size: 29rpx;
  font-weight: 700;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.fl-verified {
  flex: none;
}

.fl-subline {
  display: block;
  margin-top: 8rpx;
  overflow: hidden;
  color: #7c8580;
  font-size: 23rpx;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.fl-follow {
  flex: none;
  height: 60rpx;
  margin: 0;
  padding: 0 26rpx;
  border-radius: 30rpx;
  background: linear-gradient(135deg, #19cf78, #0aa957);
  box-shadow: 0 8rpx 20rpx rgba(11, 191, 99, .2);
  color: #fff;
  font-size: 24rpx;
  font-weight: 700;
  line-height: 60rpx;
}

.fl-follow.followed {
  background: #f2f4f3;
  box-shadow: none;
  color: #7c8580;
}

.fl-follow::after {
  border: 0;
}

.fl-self {
  flex: none;
  color: #aeb3bb;
  font-size: 24rpx;
}

.fl-foot {
  padding: 26rpx 0 10rpx;
  color: #aeb3bb;
  font-size: 22rpx;
  text-align: center;
}
.mine-empty .mine-empty-title { font-size: 40rpx; }
.mine-empty { padding-block: 86rpx; }
</style>
