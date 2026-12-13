<template>
  <view class="page circle-theme">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_circle" />
    <view v-else-if="!modules.resolved" class="mp-skeleton">
      <view class="tm-skeleton" style="height: 240rpx; border-radius: 32rpx; margin: 24rpx;" />
      <view class="tm-skeleton" style="height: 320rpx; border-radius: 32rpx; margin: 20rpx 24rpx;" />
    </view>
    <template v-else>
    <view class="hero">
      <view class="hero-deco" />
      <text class="hero-kicker">CAMPUS · 校园圈子</text>
      <text class="hero-title">找到同频的同学</text>
      <text class="hero-sub">一起学习、运动与生活，口令或直接加入都行</text>
    </view>

    <view class="filter-row">
      <view class="search-box">
        <CircleIcon class="search-icon" name="search-muted" />
        <input v-model="keyword" class="search" placeholder="搜索圈子名称" confirm-type="search" @confirm="load" />
      </view>
      <view :class="['scope-btn', { on: joinedOnly }]" @click="toggleScope">{{ joinedOnly ? '我加入的' : '全部圈子' }}</view>
    </view>

    <view v-if="loading" class="skeleton">
      <view v-for="i in 3" :key="i" class="skel-card tm-skeleton" />
    </view>

    <view v-else-if="items.length" class="list">
      <view v-for="circle in items" :key="circle.id" class="circle-card" @click="openDetail(circle.id)">
        <view class="cover" :class="`tone-${tone(circle.category)}`">
          <image v-if="circle.cover_url" class="cover-img" :src="circle.cover_url" mode="aspectFill" />
          <text v-else class="cover-text">{{ circle.name.slice(0, 1) }}</text>
        </view>
        <view class="circle-main">
          <view class="circle-head">
            <text class="circle-name">{{ circle.name }}</text>
            <text class="category-tag">{{ categoryLabel(circle.category) }}</text>
          </view>
          <text class="circle-desc">{{ circle.description || '暂无简介' }}</text>
          <view class="circle-foot">
            <text class="member-count">{{ circle.member_count }} 位成员</text>
            <view :class="['join-btn', circle.joined_by_me ? 'joined' : '']" @click.stop="toggleJoin(circle)">
              {{ circle.joined_by_me ? '已加入' : '加入' }}
            </view>
          </view>
        </view>
      </view>
    </view>

    <view v-else class="empty">
      <CircleIcon class="empty-icon" name="users-mist" />
      <text class="empty-title">{{ joinedOnly ? '还没有加入任何圈子' : '暂时没有可加入的圈子' }}</text>
      <text class="empty-sub">切换到全部圈子，发现感兴趣的校园圈子</text>
    </view>
  </template>
  </view>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import { joinCircle, leaveCircle, listCircles, type Circle } from '@/api/circles'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useAuthStore } from '@/stores/auth'
import { useModulesStore } from '@/stores/modules'
import { navigateToLogin } from '@/utils/authRedirect'
import CircleIcon from '@/components/circle/CircleIcon.vue'

const auth = useAuthStore()
const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_circle'))
const keyword = ref('')
const joinedOnly = ref(false)
const loading = ref(true)
const items = ref<Circle[]>([])

const categories: Record<string, string> = {
  general: '综合',
  study: '学习',
  sports: '运动',
  music: '音乐',
  tech: '科技',
  life: '生活',
}

onShow(async () => {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  await load()
})

async function load() {
  if (joinedOnly.value && !auth.isAuthenticated) {
    items.value = []
    loading.value = false
    return
  }
  loading.value = true
  try {
    const result = await listCircles({
      keyword: keyword.value.trim() || undefined,
      scope: joinedOnly.value ? 'joined' : undefined,
    }, auth.accessToken)
    items.value = result.items
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '圈子加载失败', icon: 'none' })
  } finally {
    loading.value = false
  }
}

function toggleScope() {
  if (!joinedOnly.value && !auth.isAuthenticated) {
    navigateToLogin('/pages/circles/index')
    return
  }
  joinedOnly.value = !joinedOnly.value
  void load()
}

function openDetail(id: string) {
  uni.navigateTo({ url: `/pages/circles-detail/index?id=${id}` })
}

async function toggleJoin(circle: Circle) {
  if (!auth.isAuthenticated) {
    navigateToLogin('/pages/circles/index')
    return
  }
  try {
    const updated = circle.joined_by_me
      ? await leaveCircle(auth.accessToken, circle.id)
      : await joinCircle(auth.accessToken, circle.id)
    circle.joined_by_me = updated.joined_by_me
    circle.member_count = updated.member_count
    if (joinedOnly.value && !updated.joined_by_me) {
      items.value = items.value.filter((item) => item.id !== circle.id)
    }
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '操作失败', icon: 'none' })
  }
}

function categoryLabel(value: string) {
  return categories[value] ?? value
}

function tone(value: string) {
  return value || 'general'
}
</script>

<style scoped>
.page { min-height: 100vh; padding: 28rpx 28rpx 60rpx; box-sizing: border-box; }
.hero { position: relative; overflow: hidden; padding: 32rpx 30rpx 34rpx; border-radius: 36rpx; background: linear-gradient(135deg, #0b7a4d, #12a66a 58%, #4fca8f); color: #fff; box-shadow: 0 22rpx 46rpx rgba(11, 122, 77, .22); }
.hero-deco { position: absolute; top: -72rpx; right: -52rpx; width: 196rpx; height: 196rpx; border-radius: 50%; background: rgba(255, 255, 255, .13); }
.hero-kicker { position: relative; z-index: 1; display: inline-flex; height: 34rpx; padding: 0 14rpx; align-items: center; border-radius: 999rpx; background: rgba(255, 255, 255, .18); font-size: 17rpx; font-weight: 700; letter-spacing: .08em; }
.hero-title { position: relative; z-index: 1; display: block; margin-top: 14rpx; font-size: 40rpx; font-weight: 800; }
.hero-sub { position: relative; z-index: 1; display: block; margin-top: 8rpx; color: rgba(255, 255, 255, .82); font-size: 21rpx; }

.filter-row { display: flex; gap: 14rpx; margin: 20rpx 0 18rpx; }
.search-box { display: flex; flex: 1; height: 76rpx; padding: 0 22rpx; align-items: center; gap: 10rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 22rpx; background: #fff; }
.search-icon { width: 28rpx; height: 28rpx; flex: none; }
.search { flex: 1; min-width: 0; height: 100%; color: var(--tm-theme-ink); font-size: 23rpx; }
.scope-btn { flex: none; height: 76rpx; padding: 0 24rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 22rpx; background: #fff; color: var(--tm-theme-brand-deep); font-size: 21rpx; font-weight: 600; line-height: 74rpx; white-space: nowrap; }
.scope-btn.on { border-color: var(--tm-theme-brand); background: var(--tm-theme-brand); color: #fff; }

.list { display: flex; flex-direction: column; gap: 16rpx; }
.circle-card { display: flex; gap: 20rpx; padding: 20rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 30rpx; background: #fff; box-shadow: var(--tm-theme-shadow); }
.cover { display: flex; width: 124rpx; height: 124rpx; align-items: center; justify-content: center; flex: none; overflow: hidden; border-radius: 26rpx; }
.cover-img { width: 100%; height: 100%; }
.cover-text { color: #fff; font-size: 46rpx; font-weight: 800; }
.tone-general { background: linear-gradient(135deg, #12a66a, #0b7a4d); }
.tone-study { background: linear-gradient(135deg, #1aaabd, #0e8a99); }
.tone-sports { background: linear-gradient(135deg, #76c968, #12a66a); }
.tone-music { background: linear-gradient(135deg, #f2b233, #e08a12); }
.tone-tech { background: linear-gradient(135deg, #6a49bc, #4c2f9e); }
.tone-life { background: linear-gradient(135deg, #f26b4e, #d9482b); }
.circle-main { display: flex; min-width: 0; flex: 1; flex-direction: column; gap: 8rpx; }
.circle-head { display: flex; align-items: center; gap: 10rpx; }
.circle-name { min-width: 0; overflow: hidden; color: var(--tm-theme-ink); font-size: 27rpx; font-weight: 700; text-overflow: ellipsis; white-space: nowrap; }
.category-tag { flex: none; height: 30rpx; padding: 0 12rpx; border-radius: 999rpx; background: var(--tm-theme-brand-soft); color: var(--tm-theme-brand-deep); font-size: 16rpx; line-height: 30rpx; }
.circle-desc { display: -webkit-box; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 2; color: var(--tm-theme-ink-3); font-size: 21rpx; line-height: 1.5; }
.circle-foot { display: flex; align-items: center; justify-content: space-between; margin-top: auto; }
.member-count { color: var(--tm-theme-ink-3); font-size: 19rpx; }
.join-btn { height: 52rpx; padding: 0 24rpx; border: 1rpx solid #cdefdf; border-radius: 999rpx; color: var(--tm-theme-brand-deep); font-size: 20rpx; font-weight: 600; line-height: 50rpx; }
.join-btn.joined { border-color: transparent; background: var(--tm-theme-brand-soft); }
.skeleton { display: flex; flex-direction: column; gap: 16rpx; }
.skel-card { height: 180rpx; border-radius: 30rpx; }
.empty { display: flex; padding: 70rpx 30rpx; align-items: center; flex-direction: column; gap: 12rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 30rpx; background: #fff; }
.empty-icon { width: 72rpx; height: 72rpx; }
.empty-title { color: var(--tm-theme-ink); font-size: 27rpx; font-weight: 700; }
.empty-sub { color: var(--tm-theme-ink-3); font-size: 21rpx; }
</style>
