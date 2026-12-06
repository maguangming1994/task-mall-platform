<template>
  <view class="page">
    <ModulePlaceholder v-if="modules.resolved && !followEnabled" code="module_follow" />
    <template v-else>
      <view class="topnav">
        <button class="nav-circle" aria-label="返回" @click="goBack">‹</button>
        <text class="nav-title">{{ title }}</text>
        <view class="nav-placeholder" />
      </view>

      <view class="tabs">
        <view
          v-for="tab in tabList"
          :key="tab.type"
          :class="['tab', { active: activeType === tab.type }]"
          @click="switchType(tab.type)"
        >
          <text>{{ tab.label }}</text>
          <text v-if="counts[tab.type] !== null" class="tab-count">{{ counts[tab.type] }}</text>
        </view>
      </view>

      <view v-if="loading" class="skeleton-list">
        <view v-for="i in 4" :key="i" class="skeleton-row tm-skeleton" />
      </view>

      <view v-else-if="loadError" class="list-state">
        <text class="state-title">列表暂时打不开</text>
        <text class="state-copy">{{ loadError }}</text>
        <button class="primary-btn" @click="loadList(true)">重新加载</button>
      </view>

      <view v-else-if="!items.length" class="list-state">
        <text class="state-title">{{ emptyTitle }}</text>
        <text class="state-copy">{{ emptyCopy }}</text>
      </view>

      <view v-else class="user-list">
        <view v-for="user in items" :key="user.id" class="user-row" @click="openProfile(user.id)">
          <image v-if="user.avatar_url" class="avatar" :src="user.avatar_url" mode="aspectFill" />
          <view v-else class="avatar avatar-fallback">{{ avatarText(user.nickname) }}</view>
          <view class="user-main">
            <view class="name-line">
              <text class="name">{{ user.nickname }}</text>
              <text v-if="user.verified" class="verified">已认证</text>
            </view>
            <text class="subline">{{ user.bio || user.campus_name || '校园用户' }}</text>
          </view>
          <button
            v-if="!user.is_self"
            :class="['follow-btn', { followed: user.is_followed }]"
            :disabled="pendingId === user.id"
            @click.stop="toggleFollow(user)"
          >
            {{ user.is_followed ? '已关注' : '＋ 关注' }}
          </button>
          <text v-else class="self-tag">我</text>
        </view>
        <view class="list-foot">{{ hasMore ? '上拉加载更多' : '没有更多了' }}</view>
      </view>
    </template>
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
const page = ref(1)
const pendingId = ref('')

const title = computed(() => activeType.value === 'followers' ? '粉丝' : '关注')
const emptyTitle = computed(() => activeType.value === 'followers' ? '还没有粉丝' : '还没有关注的人')
const emptyCopy = computed(() => activeType.value === 'followers'
  ? '分享更多校园动态，就会有同学来关注你。'
  : '去社区发现页看看，关注感兴趣的同学。')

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
    loadError.value = '用户信息无效，请稍后重试。'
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

function goBack() {
  const pages = getCurrentPages()
  if (pages.length > 1) uni.navigateBack()
  else uni.reLaunch({ url: '/pages/community/index' })
}

function avatarText(nickname: string) {
  return (nickname || '同学').slice(0, 1)
}

function errorMessage(error: unknown, fallback: string) {
  return error instanceof ApiError && error.message ? error.message : fallback
}
</script>

<style scoped>
.page { min-height: 100vh; background: #F4F6F4; color: #191B1F; padding-bottom: 40rpx; }
.topnav { position: sticky; top: 0; z-index: 10; display: flex; align-items: center; justify-content: space-between; height: 88rpx; padding: var(--status-bar-height) 24rpx 0; background: #fff; }
.nav-circle { width: 64rpx; height: 64rpx; border-radius: 50%; background: #F2F4F3; color: #191B1F; font-size: 46rpx; line-height: 58rpx; padding: 0; margin: 0; text-align: center; }
.nav-circle::after { border: 0; }
.nav-title { font-size: 32rpx; font-weight: 700; }
.nav-placeholder { width: 64rpx; }
.tabs { display: flex; gap: 16rpx; padding: 22rpx 24rpx 6rpx; }
.tab { display: flex; align-items: center; gap: 8rpx; height: 64rpx; padding: 0 28rpx; border-radius: 32rpx; background: #fff; color: #767C85; font-size: 27rpx; font-weight: 600; }
.tab.active { background: linear-gradient(135deg, #12D978, #08A152); color: #fff; }
.tab-count { font-size: 23rpx; opacity: .82; }
.skeleton-list { padding: 26rpx 24rpx 0; }
.skeleton-row { height: 148rpx; margin-bottom: 16rpx; border-radius: 24rpx; }
.user-list { padding: 14rpx 24rpx 0; }
.user-row { display: flex; align-items: center; gap: 20rpx; margin-top: 16rpx; padding: 26rpx 24rpx; border-radius: 24rpx; background: #fff; }
.avatar { width: 96rpx; height: 96rpx; flex: none; border-radius: 50%; background: #D9EEE3; }
.avatar-fallback { display: flex; align-items: center; justify-content: center; color: #27825C; font-size: 36rpx; font-weight: 800; }
.user-main { flex: 1; min-width: 0; }
.name-line { display: flex; align-items: center; gap: 10rpx; }
.name { max-width: 320rpx; overflow: hidden; color: #191B1F; font-size: 30rpx; font-weight: 700; white-space: nowrap; text-overflow: ellipsis; }
.verified { flex: none; padding: 3rpx 10rpx; border-radius: 8rpx; background: #E7F9EF; color: #08A152; font-size: 19rpx; }
.subline { display: block; margin-top: 8rpx; overflow: hidden; color: #767C85; font-size: 23rpx; white-space: nowrap; text-overflow: ellipsis; }
.follow-btn { flex: none; height: 60rpx; padding: 0 26rpx; border-radius: 30rpx; background: linear-gradient(135deg, #12D978, #08A152); color: #fff; font-size: 25rpx; font-weight: 700; line-height: 60rpx; }
.follow-btn.followed { background: #F2F4F3; color: #767C85; }
.follow-btn::after { border: 0; }
.self-tag { flex: none; color: #AEB3BB; font-size: 24rpx; }
.list-state { display: flex; align-items: center; flex-direction: column; padding: 160rpx 48rpx; text-align: center; }
.state-title { color: #191B1F; font-size: 30rpx; font-weight: 700; }
.state-copy { margin-top: 12rpx; color: #767C85; font-size: 24rpx; line-height: 1.7; }
.primary-btn { height: 76rpx; margin-top: 32rpx; padding: 0 48rpx; border-radius: 38rpx; background: linear-gradient(135deg, #12D978, #08A152); color: #fff; font-size: 27rpx; font-weight: 700; line-height: 76rpx; }
.primary-btn::after { border: 0; }
.list-foot { padding: 30rpx 0 10rpx; text-align: center; color: #AEB3BB; font-size: 23rpx; }
</style>
