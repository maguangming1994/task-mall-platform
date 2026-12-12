<script setup lang="ts">
import { computed, ref } from 'vue'
import { onLoad, onPullDownRefresh } from '@dcloudio/uni-app'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { useAuthStore } from '@/stores/auth'
import { listHallTasks, type HallSort, type HallTask, type TaskReward } from '@/api/tasks'
import { resolveApiAssetUrl } from '@/api/http'
import { createTopSafeAreaStyle } from '@/utils/safeArea'

interface CategoryOption { code: string; name: string; color: string | null; description: string | null }

const modules = useModulesStore()
const auth = useAuthStore()
const topSafeAreaStyle = createTopSafeAreaStyle()
const moduleEnabled = computed(() => modules.isEnabled('module_talent'))

const tasks = ref<HallTask[]>([])
const categories = ref<CategoryOption[]>([])
const levelOptions = ref<Array<{ code: string; name: string; min_growth_score: number }>>([])
const talentCategory = ref('')
const levelCode = ref('')
const sortMode = ref<HallSort>('default')
const searchKeyword = ref('')
const loading = ref(false)
const loadError = ref('')
const resolved = ref(false)

const sortOptions: Array<{ value: HallSort; label: string }> = [
  { value: 'default', label: '综合排序' },
  { value: 'latest', label: '最新发布' },
  { value: 'reward', label: '积分最高' },
]

const visibleTasks = computed(() => {
  const keyword = searchKeyword.value.trim().toLocaleLowerCase()
  if (!keyword) return tasks.value
  return tasks.value.filter((task) => [task.title, task.description_text, ...(task.tags || [])].filter(Boolean).join(' ').toLocaleLowerCase().includes(keyword))
})

onLoad(async () => {
  await modules.ensureReady()
  resolved.value = true
  if (moduleEnabled.value) void loadHall()
})

onPullDownRefresh(async () => {
  try { await loadHall() } finally { uni.stopPullDownRefresh() }
})

async function loadHall() {
  loading.value = tasks.value.length === 0
  loadError.value = ''
  try {
    const data = await listHallTasks({
      scope: 'talent',
      talent_category: talentCategory.value || undefined,
      level_code: levelCode.value || undefined,
      sort: sortMode.value,
    }, auth.accessToken)
    tasks.value = data.items
    categories.value = data.task_categories || []
    levelOptions.value = data.levels || []
  } catch (error) {
    loadError.value = error instanceof Error ? error.message : '请检查网络后重试。'
  } finally {
    loading.value = false
  }
}

function selectCategory(code: string) { talentCategory.value = code; void loadHall() }
function selectLevel(code: string) { levelCode.value = code; void loadHall() }
function selectSort(value: HallSort) { sortMode.value = value; void loadHall() }
function openTask(id: string) { uni.navigateTo({ url: `/pages/task-detail/index?id=${encodeURIComponent(id)}` }) }

function rewardText(reward: TaskReward) {
  if (reward.type === 'points') return `+${reward.points} 积分`
  if (reward.type === 'wallet_balance') return `+¥${((reward.balance_amount || 0) / 100).toFixed(2)} 余额`
  return '优惠券奖励'
}
function primaryReward(task: HallTask) { return task.rewards[0] ? rewardText(task.rewards[0]) : '任务奖励' }
</script>

<template>
  <view class="page" :style="topSafeAreaStyle">
    <ModulePlaceholder v-if="resolved && !moduleEnabled" code="module_talent" />
    <template v-else>
      <view class="page-head">
        <text class="page-head-title">达人任务大厅</text>
        <text class="page-head-sub">达人专属任务，完成创作赚取奖励</text>
      </view>

      <view class="search-full">
        <input v-model.trim="searchKeyword" class="search-input" placeholder="搜索达人任务" placeholder-class="search-ph" confirm-type="search" @confirm="loadHall" />
      </view>

      <scroll-view v-if="categories.length" scroll-x class="cats" :show-scrollbar="false">
        <view :class="['cat-chip', { on: talentCategory === '' }]" @click="selectCategory('')">全部</view>
        <view v-for="item in categories" :key="item.code" :class="['cat-chip', { on: talentCategory === item.code }]" @click="selectCategory(item.code)">{{ item.name }}</view>
      </scroll-view>

      <scroll-view v-if="levelOptions.length" scroll-x class="cats" :show-scrollbar="false">
        <view :class="['cat-chip', 'level-chip', { on: levelCode === '' }]" @click="selectLevel('')">全部等级</view>
        <view v-for="item in levelOptions" :key="item.code" :class="['cat-chip', 'level-chip', { on: levelCode === item.code }]" @click="selectLevel(item.code)">{{ item.code.replace('L', 'Lv.') }} 及以下可接</view>
      </scroll-view>

      <view class="filter-row">
        <view v-for="item in sortOptions" :key="item.value" :class="['sort-item', { on: sortMode === item.value }]" @click="selectSort(item.value)">{{ item.label }}</view>
      </view>

      <view v-if="loadError" class="state-card">
        <text class="state-title">任务加载失败</text>
        <text class="state-copy">{{ loadError }}</text>
        <button class="state-action" @click="loadHall">重试</button>
      </view>

      <view v-if="loading" class="state-card"><text class="state-copy">加载中…</text></view>

      <view v-for="task in visibleTasks" :key="task.id" class="tcard" @click="openTask(task.id)">
        <image v-if="task.cover_image_url" class="tcard-img" :src="resolveApiAssetUrl(task.cover_image_url)" mode="aspectFill" />
        <view v-else class="tcard-img tcard-fallback"><text>{{ task.talent_category_name || '达人' }}</text></view>
        <view class="t-main">
          <text class="t-title">{{ task.title }}</text>
          <view class="t-tags">
            <text class="tag tag-talent">达人专属</text>
            <text v-if="task.talent_category_name" class="tag">{{ task.talent_category_name }}</text>
            <text v-if="task.min_level_name" class="tag">{{ task.min_level_name }}</text>
            <text v-if="task.urgent" class="tag tag-urgent">加急</text>
          </view>
          <text class="t-meta">{{ task.publisher?.display_name || '平台任务' }}<text v-if="task.location_text"> · {{ task.location_text }}</text></text>
          <view class="t-foot">
            <text class="t-reward">{{ primaryReward(task) }}</text>
            <text v-if="!task.can_claim && task.claim_unavailable_reason" class="t-lock">{{ task.claim_unavailable_reason }}</text>
          </view>
        </view>
      </view>

      <view v-if="!loading && !loadError && visibleTasks.length === 0" class="state-card">
        <text class="state-title">暂无达人专属任务</text>
        <text class="state-copy">达人任务发布后会展现在这里，敬请期待。</text>
      </view>
    </template>
  </view>
</template>

<style scoped>
.page { min-height: 100vh; padding: 24rpx 24rpx 60rpx; background: #f4f6f8; box-sizing: border-box; }
.page-head { padding: 16rpx 8rpx 20rpx; }
.page-head-title { display: block; color: #10213a; font-size: 40rpx; font-weight: 900; }
.page-head-sub { display: block; margin-top: 8rpx; color: #748099; font-size: 22rpx; }
.search-full { display: flex; align-items: center; padding: 0 24rpx; height: 80rpx; border-radius: 20rpx; background: #fff; }
.search-input { flex: 1; font-size: 26rpx; }
.search-ph { color: #b6bec9; }
.cats { margin-top: 20rpx; white-space: nowrap; }
.cat-chip { display: inline-flex; align-items: center; margin-right: 14rpx; padding: 12rpx 24rpx; border-radius: 999rpx; background: #fff; color: #42526a; font-size: 24rpx; }
.cat-chip.on { background: #08a152; color: #fff; font-weight: 700; }
.level-chip.on { background: #1d4ed8; }
.filter-row { display: flex; gap: 32rpx; margin-top: 20rpx; padding: 0 4rpx; }
.sort-item { color: #748099; font-size: 24rpx; }
.sort-item.on { color: #10213a; font-weight: 800; }
.tcard { display: flex; gap: 20rpx; margin-top: 20rpx; padding: 24rpx; border-radius: 24rpx; background: #fff; }
.tcard-img { width: 140rpx; height: 140rpx; border-radius: 16rpx; flex-shrink: 0; background: #eef1f5; }
.tcard-fallback { display: flex; align-items: center; justify-content: center; color: #6d28d9; font-size: 24rpx; background: #f1eaff; }
.t-main { flex: 1; min-width: 0; }
.t-title { display: block; color: #10213a; font-size: 28rpx; font-weight: 800; line-height: 1.4; }
.t-tags { display: flex; flex-wrap: wrap; gap: 10rpx; margin-top: 12rpx; }
.tag { padding: 4rpx 14rpx; border-radius: 8rpx; background: #eef1f5; color: #475569; font-size: 20rpx; }
.tag-talent { background: #f1eaff; color: #6d28d9; }
.tag-urgent { background: #fff3e8; color: #c2410c; }
.t-meta { display: block; margin-top: 12rpx; color: #98a2b3; font-size: 22rpx; }
.t-foot { display: flex; align-items: center; justify-content: space-between; margin-top: 12rpx; }
.t-reward { color: #08a152; font-size: 30rpx; font-weight: 900; }
.t-lock { color: #c2410c; font-size: 20rpx; }
.state-card { margin-top: 40rpx; padding: 48rpx 32rpx; border-radius: 24rpx; background: #fff; text-align: center; }
.state-title { display: block; color: #10213a; font-size: 28rpx; font-weight: 800; }
.state-copy { display: block; margin-top: 12rpx; color: #748099; font-size: 24rpx; }
.state-action { margin-top: 24rpx; background: #08a152; color: #fff; font-size: 26rpx; border-radius: 16rpx; }
</style>
