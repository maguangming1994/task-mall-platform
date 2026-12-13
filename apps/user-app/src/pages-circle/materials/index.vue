<template>
  <CirclePageShell current="home">
    <view class="search-row">
      <view class="search-box">
        <CircleIcon class="search-icon" name="search-muted" />
        <input v-model="keyword" class="search-input" placeholder="搜索圈内资料" confirm-type="search" @confirm="reload" />
        <text class="search-btn" @click="reload">搜索</text>
      </view>
    </view>

    <CircleSkeleton v-if="loading" :rows="3" :height="180" />

    <view v-else-if="items.length" class="list">
      <view v-for="material in items" :key="material.id" class="material-card" @click="openMaterial(material.id)">
        <view class="material-icon">
          <CircleIcon class="material-img" name="file-purple" />
        </view>
        <view class="material-main">
          <view class="material-head">
            <text class="material-title">{{ material.title }}</text>
            <text v-if="material.is_circle_material" class="badge">本圈资料</text>
          </view>
          <text v-if="material.description" class="material-desc">{{ material.description }}</text>
          <view class="material-foot">
            <text class="material-author">{{ material.uploader_name }}</text>
            <text class="material-stats">{{ material.fetch_count }} 次获取 · {{ material.view_count }} 浏览</text>
          </view>
        </view>
      </view>
      <view class="load-more" @click="loadMore">
        {{ hasMore ? (loadingMore ? '加载中…' : '加载更多') : '没有更多了' }}
      </view>
    </view>

    <CircleEmpty
      v-else
      icon="file-muted"
      title="圈内还没有资料"
      note="把好用的网盘资料投喂到圈子里，和同学一起共享。"
      action="投喂第一份资料"
      @action="openPost"
    />

    <view class="compose-fab" @click="openPost">
      <CircleIcon class="compose-icon" name="plus-white" />
      <text>投喂资料</text>
    </view>
  </CirclePageShell>
</template>

<script setup lang="ts">
import { ref } from 'vue'
import { onReachBottom, onShow } from '@dcloudio/uni-app'
import CirclePageShell from '@/components/circle/CirclePageShell.vue'
import { listCircleMaterials, type CircleMaterialItem } from '@/api/circles'
import { useAuthStore } from '@/stores/auth'
import { useCircleStore } from '@/stores/circle'
import { ensureCircleEntry } from '@/utils/circleGuard'
import CircleIcon from '@/components/circle/CircleIcon.vue'
import CircleEmpty from '@/components/circle/CircleEmpty.vue'
import CircleSkeleton from '@/components/circle/CircleSkeleton.vue'

const auth = useAuthStore()
const circleStore = useCircleStore()
const items = ref<CircleMaterialItem[]>([])
const keyword = ref('')
const page = ref(1)
const hasMore = ref(false)
const loading = ref(true)
const loadingMore = ref(false)

onShow(() => {
  if (!ensureCircleEntry()) return
  void reload()
})

onReachBottom(() => {
  if (hasMore.value && !loadingMore.value) void loadMore()
})

async function reload() {
  page.value = 1
  items.value = []
  await load(true)
}

async function load(reset: boolean) {
  const circle = circleStore.circle
  if (!circle) return
  if (reset) loading.value = true
  try {
    const result = await listCircleMaterials(circle.id, {
      keyword: keyword.value.trim() || undefined,
      page: page.value,
      page_size: 20,
    }, auth.accessToken || null)
    items.value = reset ? result.items : [...items.value, ...result.items]
    hasMore.value = result.pagination.has_more
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '资料加载失败', icon: 'none' })
  } finally {
    loading.value = false
    loadingMore.value = false
  }
}

async function loadMore() {
  loadingMore.value = true
  page.value += 1
  await load(false)
  if (!hasMore.value) page.value = Math.max(1, page.value - 1)
}

function openMaterial(id: string) {
  uni.navigateTo({ url: `/pages/material-detail/index?id=${encodeURIComponent(id)}` })
}

function openPost() {
  // 发帖接口会自动携带当前圈子上下文，资料归属本圈。
  uni.navigateTo({ url: '/pages/material-post/index' })
}
</script>

<style scoped>
.search-row { margin-bottom: 18rpx; }
.search-box { display: flex; align-items: center; gap: 10rpx; height: 76rpx; padding: 0 22rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 24rpx; background: #fff; }
.search-icon { width: 28rpx; height: 28rpx; flex: none; }
.search-input { flex: 1; min-width: 0; height: 100%; color: var(--tm-theme-ink); font-size: 24rpx; }
.search-btn { flex: none; color: var(--tm-theme-brand); font-size: 23rpx; font-weight: 700; }
.list { display: flex; flex-direction: column; gap: 16rpx; }
.material-card { display: flex; gap: 18rpx; padding: 22rpx 24rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 32rpx; background: #fff; box-shadow: var(--tm-theme-shadow); }
.material-icon { display: flex; width: 64rpx; height: 64rpx; align-items: center; justify-content: center; flex: none; border-radius: 20rpx; background: #f0eaff; }
.material-img { width: 34rpx; height: 34rpx; }
.material-main { display: flex; min-width: 0; flex: 1; flex-direction: column; gap: 8rpx; }
.material-head { display: flex; align-items: center; gap: 10rpx; }
.material-title { min-width: 0; flex: 1; overflow: hidden; color: var(--tm-theme-ink); font-size: 25rpx; font-weight: 700; text-overflow: ellipsis; white-space: nowrap; }
.badge { flex: none; height: 30rpx; padding: 0 12rpx; border-radius: 999rpx; background: var(--tm-theme-brand-soft); color: var(--tm-theme-brand-deep); font-size: 16rpx; font-weight: 700; line-height: 30rpx; }
.material-desc { display: -webkit-box; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 2; color: var(--tm-theme-ink-2); font-size: 21rpx; line-height: 1.55; }
.material-foot { display: flex; align-items: center; justify-content: space-between; margin-top: 4rpx; }
.material-author { color: var(--tm-theme-ink-3); font-size: 19rpx; }
.material-stats { color: var(--tm-theme-ink-3); font-size: 19rpx; }
.load-more { padding: 24rpx; color: var(--tm-theme-ink-3); font-size: 21rpx; text-align: center; }
.compose-fab {
  position: fixed; z-index: var(--tm-z-bottom-nav, 950); right: 28rpx; bottom: calc(150rpx + env(safe-area-inset-bottom));
  display: flex; height: 84rpx; padding: 0 30rpx; align-items: center; gap: 8rpx; border-radius: 999rpx;
  background: linear-gradient(135deg, #12a66a, #0b7a4d); color: #fff; font-size: 24rpx; font-weight: 700;
  box-shadow: 0 18rpx 34rpx rgba(11, 122, 77, .34);
}
.compose-icon { width: 28rpx; height: 28rpx; }
@media screen and (min-width: 768px) { .compose-fab { right: calc(50% - 375rpx + 28rpx); } }
</style>
