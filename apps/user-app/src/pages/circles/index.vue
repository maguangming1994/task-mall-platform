<template>
  <view class="page">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_circle" />
    <view v-else-if="!modules.resolved" class="mp-skeleton">
      <view class="tm-skeleton" style="height: 240rpx; border-radius: 32rpx; margin: 24rpx;" />
      <view class="tm-skeleton" style="height: 320rpx; border-radius: 32rpx; margin: 20rpx 24rpx;" />
    </view>
    <template v-else>
    <view class="hero">
      <text class="hero-title">校园圈子</text>
      <text class="hero-sub">找到同频的同学，一起学习、运动与生活</text>
    </view>

    <view class="filter-row">
      <input v-model="keyword" class="search" placeholder="搜索圈子名称" confirm-type="search" @confirm="load" />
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
      <text class="empty-icon">◍</text>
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
.page { min-height: 100vh; background: #f6f9f9; padding: 24rpx 28rpx 60rpx; box-sizing: border-box; }
.hero { background: linear-gradient(135deg, #7c3aed, #a78bfa); border-radius: 28rpx; padding: 32rpx; color: #fff; display: flex; flex-direction: column; gap: 10rpx; box-shadow: 0 18rpx 40rpx rgba(124, 58, 237, 0.22); }
.hero-title { font-size: 38rpx; font-weight: 700; }
.hero-sub { font-size: 25rpx; opacity: 0.9; }
.filter-row { display: flex; gap: 16rpx; margin: 24rpx 0 22rpx; }
.search { flex: 1; height: 76rpx; background: #fff; border-radius: 16rpx; padding: 0 24rpx; font-size: 26rpx; border: 1rpx solid #e2e8f0; }
.scope-btn { height: 76rpx; line-height: 76rpx; padding: 0 26rpx; border-radius: 16rpx; background: #fff; color: #7c3aed; font-size: 25rpx; border: 1rpx solid #ddd6fe; white-space: nowrap; }
.scope-btn.on { background: #7c3aed; color: #fff; border-color: #7c3aed; }
.list { display: flex; flex-direction: column; gap: 20rpx; }
.circle-card { background: #fff; border-radius: 24rpx; padding: 24rpx; display: flex; gap: 22rpx; box-shadow: 0 10rpx 30rpx rgba(15, 23, 42, 0.05); }
.cover { width: 128rpx; height: 128rpx; border-radius: 22rpx; overflow: hidden; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
.cover-img { width: 100%; height: 100%; }
.cover-text { font-size: 52rpx; font-weight: 700; color: #fff; }
.tone-general { background: linear-gradient(135deg, #7c3aed, #a78bfa); }
.tone-study { background: linear-gradient(135deg, #1d4ed8, #38bdf8); }
.tone-sports { background: linear-gradient(135deg, #0f766e, #34d399); }
.tone-music { background: linear-gradient(135deg, #db2777, #f472b6); }
.tone-tech { background: linear-gradient(135deg, #0f172a, #475569); }
.tone-life { background: linear-gradient(135deg, #ea580c, #fbbf24); }
.circle-main { flex: 1; display: flex; flex-direction: column; gap: 8rpx; min-width: 0; }
.circle-head { display: flex; align-items: center; gap: 12rpx; }
.circle-name { font-size: 30rpx; font-weight: 600; color: #0f172a; }
.category-tag { font-size: 21rpx; color: #7c3aed; background: #f3e8ff; border-radius: 999rpx; padding: 2rpx 12rpx; }
.circle-desc { font-size: 24rpx; color: #64748b; overflow: hidden; text-overflow: ellipsis; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; }
.circle-foot { display: flex; align-items: center; justify-content: space-between; margin-top: 4rpx; }
.member-count { font-size: 23rpx; color: #94a3b8; }
.join-btn { font-size: 24rpx; color: #7c3aed; border: 1rpx solid #ddd6fe; border-radius: 999rpx; padding: 8rpx 26rpx; }
.join-btn.joined { background: #f3e8ff; color: #7c3aed; border-color: transparent; }
.skeleton { display: flex; flex-direction: column; gap: 20rpx; }
.skel-card { height: 190rpx; border-radius: 24rpx; }
.empty { background: #fff; border-radius: 24rpx; padding: 80rpx 30rpx; display: flex; flex-direction: column; align-items: center; gap: 12rpx; }
.empty-icon { font-size: 60rpx; color: #7c3aed; }
.empty-title { font-size: 30rpx; font-weight: 600; color: #0f172a; }
.empty-sub { font-size: 25rpx; color: #94a3b8; }
</style>