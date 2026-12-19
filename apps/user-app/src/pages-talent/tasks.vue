<script setup lang="ts">
import { talentArtwork } from '@/utils/talentArtwork'
import TalentArt from '@/components/TalentArt.vue'
import TalentBanner from '@/components/TalentBanner.vue'
import { computed, ref } from 'vue'
import { onLoad, onPullDownRefresh } from '@dcloudio/uni-app'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { useAuthStore } from '@/stores/auth'
import { listHallTasks, type HallSort, type HallTask } from '@/api/tasks'
import { taskRewardSummary } from '@/utils/taskReward'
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

const hasFilters = computed(() => !!(searchKeyword.value || talentCategory.value || levelCode.value))
const visibleTasks = computed(() => {
  if (loading.value || loadError.value) return []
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

let latestRequest = 0
async function loadHall() {
  if (!resolved.value || !moduleEnabled.value) return
  const request = ++latestRequest
  loading.value = true
  loadError.value = ''
  try {
    const data = await listHallTasks({
      scope: 'talent',
      talent_category: talentCategory.value || undefined,
      level_code: levelCode.value || undefined,
      sort: sortMode.value,
    }, auth.accessToken)
    if (request !== latestRequest) return
    tasks.value = data.items
    categories.value = data.task_categories || []
    levelOptions.value = data.levels || []
  } catch (error) {
    if (request !== latestRequest) return
    loadError.value = error instanceof Error ? error.message : '请检查网络后重试。'
  } finally {
    if (request === latestRequest) loading.value = false
  }
}

function selectCategory(code: string) { talentCategory.value = code; void loadHall() }
function selectLevel(code: string) { levelCode.value = code; void loadHall() }
function selectSort(value: HallSort) { sortMode.value = value; void loadHall() }
function openTask(id: string) { uni.navigateTo({ url: `/pages/task-detail/index?id=${encodeURIComponent(id)}` }) }

</script>

<template>
  <view class="page" :style="topSafeAreaStyle">
    <ModulePlaceholder v-if="resolved && !moduleEnabled" code="module_talent" />
    <template v-else>
      <TalentBanner variant="task" title="达人任务大厅" />
      <view class="search-full">
        <icon type="search" size="16" color="#6988ad" />
        <input v-model.trim="searchKeyword" class="search-input" placeholder="搜索达人任务" placeholder-class="search-ph" confirm-type="search" />
        <view v-if="searchKeyword" class="clear" @click="searchKeyword = ''">清空</view>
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

      <view v-for="(task, index) in visibleTasks" :key="task.id" :class="['tcard', { featured: index === 0 }]" @click="openTask(task.id)">
        <image v-if="task.cover_image_url" class="tcard-img" :src="resolveApiAssetUrl(task.cover_image_url)" mode="aspectFill" />
        <view v-else class="tcard-img art-icon"><TalentArt :name="talentArtwork(task.title, task.talent_category_name)" /></view>
        <view class="t-main">
          <text class="t-title">{{ task.title }}</text>
          <view class="t-tags">
            <text v-if="!task.talent_category_name" class="tag tag-talent">达人专属</text>
            <text v-if="task.talent_category_name" class="tag">{{ task.talent_category_name }}</text>
            <text v-if="task.min_level_name" class="tag">{{ task.min_level_name }}</text>
            <text v-if="task.urgent" class="tag tag-urgent">加急</text>
          </view>
          <text class="t-meta">{{ task.publisher?.display_name || '平台任务' }}<text v-if="task.location_text"> · {{ task.location_text }}</text></text>
          <text v-if="!task.can_claim && task.claim_unavailable_reason" class="t-lock">{{ task.claim_block_message || '暂不可领取' }}</text>
        </view>
        <text class="t-reward">{{ taskRewardSummary(task.rewards) }}</text>
      </view>

      <view v-if="!loading && !loadError && visibleTasks.length === 0" class="state-card">
        <text class="state-title">{{ hasFilters ? '没有匹配的任务' : '暂无达人专属任务' }}</text>
        <text class="state-copy">{{ hasFilters ? '试试其他关键词、分类或等级。' : '新任务发布后会显示在这里。' }}</text>
      </view>
    </template>
  </view>
</template>

<style scoped>
.page { min-height: 100vh; padding: 0 18rpx 60rpx; background: #eaf2ff; box-sizing: border-box; }
.clear { color: #1e5aff; font-size: 24rpx; padding: 16rpx; }
.search-full { gap: 16rpx; box-shadow: 0 12rpx 32rpx rgba(20,80,160,.06); display: flex; align-items: center; padding: 0 24rpx; height: 80rpx; border-radius: 20rpx; background: #fff; }
.search-input { flex: 1; font-size: 26rpx; }
.search-ph { color: #b6bec9; }
.cats { margin-top: 20rpx; white-space: nowrap; }
.cat-chip { display: inline-flex; align-items: center; margin-right: 14rpx; padding: 12rpx 24rpx; border-radius: 999rpx; background: #fff; color: #42526a; font-size: 24rpx; }
.cat-chip.on { background: linear-gradient(180deg,#568fff,#1e5aff); color: #fff; font-weight: 700; }
.level-chip { padding: 8rpx 18rpx; border: 2rpx solid #ffe8a8; border-radius: 20rpx; color: #856519; }
.level-chip.on { background: linear-gradient(135deg,#ffb020,#ffd84d); color: #704600; border-color: #ffb020; }
.filter-row { display: flex; gap: 32rpx; margin-top: 20rpx; padding: 0 4rpx; }
.sort-item { color: #748099; font-size: 24rpx; }
.sort-item.on { color: #1e5aff; font-weight: 800; }
.tcard { display: flex; align-items: center; gap: 18rpx; margin-top: 20rpx; padding: 28rpx 20rpx; background: #fbfcff; border-radius: 24rpx; box-shadow: 0 6rpx 16rpx #21468210; }
.featured { background: linear-gradient(115deg,#dbeaff,#c8dfff); }
.tcard-img { width: 144rpx; height: 144rpx; border-radius: 18rpx; flex-shrink: 0; }
.t-main { flex: 1; min-width: 0; }
.t-title { display: block; color: #0b1328; font-size: 34rpx; font-weight: 800; line-height: 1.35; overflow-wrap: anywhere; }
.t-tags { display: flex; flex-wrap: wrap; gap: 8rpx; margin-top: 10rpx; }
.tag { padding: 3rpx 12rpx; border-radius: 10rpx; background: #e4eeff; color: #1555b3; font-size: 21rpx; }
.tag-urgent,.t-lock { color: #a14512; font-size: 22rpx; }
.t-meta { display: block; margin-top: 8rpx; color: #38445c; font-size: 24rpx; }
.t-reward { max-width: 180rpx; overflow-wrap: anywhere; padding: 8rpx 16rpx; border-radius: 30rpx; background: #fff0c4; color: #96470c; font-size: 24rpx; font-weight: 700; }
.state-card { margin-top: 40rpx; padding: 48rpx 32rpx; border-radius: 24rpx; background: #fff; text-align: center; }
.state-title { display: block; color: #183a6a; font-size: 28rpx; font-weight: 800; }
.state-copy { display: block; margin-top: 12rpx; color: #748099; font-size: 24rpx; }
.state-action { margin-top: 24rpx; background: #1e5aff; color: #fff; font-size: 26rpx; border-radius: 16rpx; }

.search-full { height: 72rpx; background: #f9fbff; border-radius: 32rpx; }
.search-ph { color: #5d6575; }
.cats { margin-top: 32rpx; }
.cat-chip { color: #111929; background: transparent; font-size: 27rpx; padding: 11rpx 26rpx; font-weight: 600; }
.filter-row { background: #f9fbff; border-radius: 24rpx; padding: 22rpx 26rpx; justify-content: space-between; }
.sort-item { color: #33405b; font-size: 26rpx; }

.art-icon { mix-blend-mode: multiply; }
.featured .art-icon { border-radius: 50%; }
.tcard .t-main { overflow-wrap: anywhere; }

</style>
