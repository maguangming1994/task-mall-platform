<template>
  <view class="page task-theme" :class="{ 'talent-mine': fromTalent && tab === 'mine' }" :style="topSafeAreaStyle">
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_tasks" />
    <view v-else-if="!modules.resolved" class="mp-skeleton">
      <view class="tm-skeleton" style="height: 200rpx; border-radius: 32rpx; margin: 24rpx;" />
      <view class="tm-skeleton" style="height: 320rpx; border-radius: 32rpx; margin: 20rpx 24rpx;" />
    </view>
    <template v-else>
    <view v-if="fromTalent && tab === 'mine'" class="talent-intro">
      <TalentBanner variant="task" title="我的任务" />
      <view class="hall-return" @click="returnToHall">任务大厅 ›</view>
      <view class="scope-tabs" @touchstart="startScopeSwipe" @touchend="finishScopeSwipe" @touchcancel="cancelScopeSwipe">
        <view :class="{ selected: onlyTalent }" @click="onlyTalent = true">达人任务</view>
        <view :class="{ selected: !onlyTalent }" @click="onlyTalent = false">全部任务</view>
      </view>
    </view>
    <template v-else>
    <view class="campus-art" />
    <view class="page-head">
      <text class="page-head-title">任务大厅</text>
      <view class="page-head-actions">
        <view v-if="modules.isEnabled('module_exam')" class="exam-entry" @click="openExamCenter">培训考核</view>
        <view class="bell" @click="openNotifications">
          <image class="bell-icon" src="/static/icons/service-messages.svg" mode="aspectFit" />
          <view class="bell-dot" />
        </view>
      </view>
    </view>
    <view v-if="modules.isEnabled('module_meal_draw')" class="meal-link" @click="openMeals"><text>霸王餐抽奖</text><text>免费报名 · 我的餐券 ›</text></view>
    <view class="seg">
      <view :class="['seg-item', { on: tab === 'hall' }]" @click="tab = 'hall'; loadHall()">任务大厅</view>
      <view :class="['seg-item', { on: tab === 'mine' }]" @click="openMine">我的任务</view>
    </view>
    </template>
    <template v-if="tab === 'hall'">
      <view class="search-full" @click="focusSearch">
        <image class="search-icon" src="/static/icons/icon-search.svg" mode="aspectFit" />
        <input v-model.trim="searchKeyword" class="search-input" placeholder="搜索任务，如「取快递」「带饭」" placeholder-class="search-ph" confirm-type="search" :focus="searchFocused" @blur="searchFocused = false" @confirm="loadHall" />
      </view>
      <text v-if="!auth.isAuthenticated" class="guest-task-note">登录后可领取任务，并在「我的任务」中查看执行进度</text>
      <view v-if="myLevel?.code" class="my-level-bar" @click="openMyLevel">
        <text class="my-level-badge">{{ myLevel.code.replace('L', 'Lv.') }}</text>
        <text class="my-level-name">{{ myLevel.name }}</text>
        <text class="my-level-hint">我的等级 · 查看规则 ›</text>
      </view>
      <scroll-view scroll-x class="cats" :show-scrollbar="false">
        <view v-for="item in categories" :key="item.value" :class="['cat-chip', { on: category === item.value }]" @click="category = item.value; loadHall()">{{ item.label }}</view>
      </scroll-view>
      <view class="filter-row">
        <view v-for="item in sortOptions.slice(0, 3)" :key="item.value" :class="['sort-item', { on: sortMode === item.value }]" @click="selectSort(item.value)">{{ item.value === 'reward' ? '积分最高' : item.label }}</view>
        <view class="sp" />
        <view class="filter-btn" @click="showFilterHint">筛选{{ filterCount || '' }}<text class="filter-btn-ic">⌄</text></view>
      </view>
      <view v-if="activityFeed.length" class="notice">
        <text class="notice-ic">♪</text>
        <swiper class="notice-swiper" vertical autoplay circular :interval="3500" :duration="450">
          <swiper-item v-for="event in activityFeed" :key="event.id">
            <view class="notice-line"><text class="notice-user">{{ event.actor_masked }}</text><text>{{ feedEventText(event) }}</text></view>
          </swiper-item>
        </swiper>
      </view>
      <view v-else-if="withdrawalNotices.length && modules.isEnabled('module_withdraw')" class="notice">
        <text class="notice-ic">讯</text>
        <swiper class="notice-swiper" vertical autoplay circular :interval="3500" :duration="450">
          <swiper-item v-for="notice in withdrawalNotices" :key="notice.id">
            <view class="notice-line"><text class="notice-user">{{ notice.user_masked }}</text><text> 已提现，提现金额：</text><text class="notice-amount">¥{{ formatMoney(notice.withdrawal_amount) }}</text></view>
          </swiper-item>
        </swiper>
      </view>
      <view v-if="loadError" class="state-card state-error">
        <view class="state-error-icon">!</view>
        <view class="state-error-body"><text class="state-error-title">任务暂时加载失败</text><text class="state-error-copy">{{ loadError }}</text></view>
        <button class="state-error-action" @click="loadHall">重试</button>
      </view>
      <view v-if="loading" class="skeleton-list">
        <view v-for="index in 3" :key="index" class="tcard skeleton-tcard">
          <view class="tm-skeleton skeleton-img" />
          <view class="skeleton-main">
            <view class="tm-skeleton skeleton-line w80" />
            <view class="tm-skeleton skeleton-line w50" />
            <view class="tm-skeleton skeleton-line w65" />
          </view>
        </view>
      </view>
      <view v-for="task in visibleTasks" :key="task.id" class="tcard" @click="openTaskDetail(task.id)">
        <image v-if="task.cover_image_url" class="tcard-img" :src="resolveApiAssetUrl(task.cover_image_url)" mode="aspectFill" />
        <image v-else class="tcard-img" :src="taskArtwork(task.category, task.title)" mode="aspectFill" />
        <image class="helper" :src="helperImage(task.category, task.title)" mode="aspectFit" />
        <view class="t-main">
          <view class="t-title"><text v-if="task.dispatch_mode === 'assigned'" class="dispatch-badge">{{ task.dispatch_accept === 'direct' ? '指定给我' : task.dispatch_accept === 'confirm' ? '待确认邀请' : '邀请抢单' }}</text>{{ task.title }}</view>
          <view class="t-tags">
            <text :class="['tag', task.is_platform_wide ? 'tag-platform' : 'tag-campus']">{{ task.is_platform_wide ? '平台·全校' : '本校' }}</text>
            <text v-if="task.bounty" class="tag tag-red">悬赏</text>
            <text v-if="task.urgent" class="tag tag-orange">加急</text>
            <text v-if="task.account_batch?.platform" class="tag tag-blue">多账号 · 最多{{ task.account_batch.limit }}份</text>
            <text v-for="tag in displayTags(task)" :key="tag" class="tag" :class="tagClass(tag)">{{ tag }}</text>
          </view>
          <view class="t-meta">
            <text class="t-meta-name">{{ task.publisher?.display_name || '校园任务官' }}</text>
            <view class="dot" />
            <text>{{ formatRelativeTime(task.published_at) }}</text>
            <template v-if="task.location_text"><view class="dot" /><text class="t-meta-loc">{{ task.location_text }}</text></template>
            <template v-if="task.remaining_reward_slots <= 5"><view class="dot" /><text>剩{{ task.remaining_reward_slots }}名</text></template>
          </view>
          <view class="t-foot">
            <view :class="['t-pts', { plain: !rewardParts(task).matched }]">{{ rewardParts(task).main }}<text v-if="rewardParts(task).sub" class="t-pts-sub"> {{ rewardParts(task).sub }}</text></view>
            <view :class="['btn-go', { disabled: !task.can_claim }]">{{ actionLabel(task) }}</view>
          </view>
        </view>
      </view>
      <view v-if="!loading && !loadError && visibleTasks.length === 0" class="state-card task-empty">
        <view class="task-empty-mark">✦</view>
        <text class="task-empty-title">{{ strictCampus && !filterCount && !searchKeyword && !category ? '本校暂无任务' : '暂时没有符合条件的任务' }}</text>
        <text class="task-empty-copy">{{ strictCampus && !filterCount && !searchKeyword && !category ? '发布一个任务，让本校同学来帮忙。' : '换个分类看看，或刷新后获取最新任务。' }}</text>
        <text v-if="strictCampus" class="strict-note">严格校区模式：仅展示本校发布的任务，平台投放任务除外</text>
        <button v-if="strictCampus && !filterCount && !searchKeyword && !category" class="task-empty-action" @click="goPublishTask">去发布任务</button>
        <button v-else class="task-empty-action" @click="resetHall">查看全部任务</button>
      </view>
    </template>
    <template v-else>
      <scroll-view scroll-x class="cats mine-cats" :show-scrollbar="false">
        <view v-for="item in claimGroups" :key="item.value" :class="['cat-chip', { on: claimGroup === item.value }]" @click="claimGroup = item.value; loadMine()">{{ item.label }}</view>
      </scroll-view>
      <view :class="{ 'scope-list': fromTalent }" @touchstart="startScopeSwipe" @touchend="finishScopeSwipe" @touchcancel="cancelScopeSwipe">
      <view v-if="claimGroup === 'reviewing' && myClaims.length" class="mine-review-notice"><text class="mine-review-dot">●</text><text>正在审核 {{ myClaims.length }} 项任务，审核通过后奖励会自动发放</text></view>
      <view v-if="loadError" class="state-card state-error">
        <view class="state-error-icon">!</view>
        <view class="state-error-body"><text class="state-error-title">我的任务加载失败</text><text class="state-error-copy">{{ loadError }}</text></view>
        <button class="state-error-action" @click="loadMine">重试</button>
      </view>
      <view v-if="loading" class="skeleton-list">
        <view v-for="index in 3" :key="index" class="tcard skeleton-tcard">
          <view class="tm-skeleton skeleton-img" />
          <view class="skeleton-main">
            <view class="tm-skeleton skeleton-line w80" />
            <view class="tm-skeleton skeleton-line w50" />
          </view>
        </view>
      </view>
      <view v-for="item in mineCards" :key="item.id" class="mine-card" @click="item.group ? openBatch(item.batch_ref) : openClaimDetail(item.id)">
        <view v-if="item.group" class="mine-card-main">
          <view class="mine-title-row"><text class="mine-title">{{ item.title }}</text><text class="mine-reward">{{ item.group.total }} 份</text></view>
          <view class="mine-tag-row"><text class="tag">待提交 {{ item.group.todo }}</text><text class="tag">审核中 {{ item.group.review }}</text><text class="tag">已通过 {{ item.group.approved }}</text></view>
          <view class="mine-progress-track"><view :style="{width: item.group.approved * 100 / item.group.total + '%'}"/></view>
          <view class="mine-progress-row"><text>已发放 {{ item.group.paid }} 份</text><text>查看素材与交单 ›</text></view>
        </view>
        <template v-else>
        <view v-if="fromTalent && item.talent_only" class="claim-art"><TalentArt :name="talentArtwork(item.title, item.talent_category_name)" /></view>
        <image v-else class="mine-task-icon" :src="taskArtwork(item.category, item.title)" mode="aspectFill" />
        <view class="mine-card-main">
          <view v-if="item.selected_account" class="claimed-time" @click.stop="openBatch(item.batch_ref)">账号 {{ item.selected_account.nickname }} · {{ item.selected_account.handle }}　查看整批 ›</view>
          <view class="mine-title-row"><text class="mine-title">{{ item.title }}</text><text class="mine-reward">{{ claimRewardText(item) }}</text></view>
          <view class="mine-tag-row"><text class="tag">{{ categoryLabel(item.category) }}</text><text v-for="tag in visibleClaimTags(item)" :key="tag" class="tag">{{ tag }}</text><text :class="['status-pill', `status-${item.status}`]">{{ claimStatusLabel(item) }}</text><text v-if="item.review_status_label" class="review-status-pill">{{ item.review_status_label }}</text></view>
          <text class="claimed-time">领取时间：{{ formatTime(item.created_at) }}</text>
          <text v-if="item.last_review?.decision === 'reject'" class="reject-note">未通过原因：{{ item.last_review.note || '材料不符合任务要求，请修改后重新提交。' }}</text>
          <view class="mine-progress-row"><text :class="['deadline-countdown', { urgent: isUrgent(item.completion_deadline_at) }]">{{ deadlineText(item) }}</text><text class="submission-count">提交 {{ item.submission_count }}/{{ item.submission_limit }} 次</text></view>
          <view v-if="item.progress" class="mine-progress-track"><view :style="{ width: claimProgressWidth(item) }" /></view>
          <view class="mine-actions"><button class="outline-action" @click.stop="openClaimDetail(item.id)">{{ primaryActionText(item) }}</button><button v-if="canCancel(item)" class="outline-action muted" @click.stop="cancel(item)">放弃任务</button></view>
        </view>
        </template>
      </view>
      <view v-if="!loading && !loadError && myClaims.length === 0" class="state-card task-empty">
        <view class="task-empty-mark">▣</view>
        <text class="task-empty-title">当前分类下还没有任务</text>
        <text class="task-empty-copy">领取任务后，进度和审核状态会显示在这里。</text>
        <button class="task-empty-action" @click="claimGroup = ''; loadMine()">查看全部状态</button>
      </view>
      </view>
    </template>
    </template>
    <view v-if="filterVisible" class="filter-mask" @click.self="filterVisible = false">
      <view class="filter-sheet">
        <view class="filter-sheet-head"><text class="filter-sheet-title">筛选任务</text><text class="filter-sheet-close" @click="filterVisible = false">×</text></view>
        <view class="filter-block">
          <text>任务分类</text>
          <view class="filter-options categories">
            <view v-for="item in categories" :key="item.value" class="filter-option" :class="{active: draftCategory === item.value}" @click="draftCategory = item.value">{{ item.label }}</view>
          </view>
        </view>
        <view v-for="group in filterGroups" :key="group.key" class="filter-block">
          <text>{{ group.title }}</text>
          <view class="filter-options">
            <view v-for="(label, i) in group.labels" :key="label" class="filter-option" :class="{active: draft[group.key] === i}" @click="draft[group.key] = i">{{ label }}</view>
          </view>
        </view>
        <view class="filter-actions">
          <button @click="draft = emptyFilters(); draftCategory = ''">重置</button>
          <button @click="applyFilters">确定</button>
        </view>
      </view>
    </view>
    <AppTabBar v-if="!filterVisible" current-target="tasks" />
  </view>
</template>

<script setup lang="ts">
import { talentArtwork } from '@/utils/talentArtwork'
import TalentArt from '@/components/TalentArt.vue'
import TalentBanner from '@/components/TalentBanner.vue'
import { formatDateTime as formatTime, formatRelativeTime } from '@/utils/dateTime'
import { onPullDownRefresh, onShow } from '@dcloudio/uni-app'
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { taskArtwork } from '@/utils/taskArtwork'
import AppTabBar from '@/components/AppTabBar.vue'
import { cancelTaskClaim, listHallTasks, listMyTaskClaims, type HallTask, type TaskActivityEvent, type TaskClaim, type WithdrawalNotice } from '@/api/tasks'
import { taskRewardSummary } from '@/utils/taskReward'
import { useAuthStore } from '@/stores/auth'
import { getTalentCenter, type TalentLevelInfo } from '@/api/talent'
import { navigateToLogin } from '@/utils/authRedirect'
import { plainTextFromRich } from '@/utils/richText'
import { createTopSafeAreaStyle } from '@/utils/safeArea'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'
import { useCampusProfileStore } from '@/stores/campusProfile'
import { resolveApiAssetUrl } from '@/api/http'

const topSafeAreaStyle = createTopSafeAreaStyle()

const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_tasks'))
const campusProfile = useCampusProfileStore()
const strictCampus = computed(() => campusProfile.isStrict)

const auth = useAuthStore()
const tab = ref<'hall' | 'mine'>('hall')
const category = ref('')
const draftCategory = ref('')
const myLevel = ref<Pick<TalentLevelInfo, 'code' | 'name'> | null>(null)
const tasks = ref<HallTask[]>([])
const withdrawalNotices = ref<WithdrawalNotice[]>([])
const activityFeed = ref<TaskActivityEvent[]>([])
const fromTalent = ref(false)
const onlyTalent = ref(false)
type ScopeTouch = { clientX: number; clientY: number }
let scopeOrigin: ScopeTouch | undefined

function startScopeSwipe(event: { touches: ArrayLike<ScopeTouch> }) {
  scopeOrigin = fromTalent.value && event.touches.length === 1 ? event.touches[0] : undefined
}

function cancelScopeSwipe() {
  scopeOrigin = undefined
}

function finishScopeSwipe(event: { changedTouches: ArrayLike<ScopeTouch> }) {
  const start = scopeOrigin
  cancelScopeSwipe()
  const end = event.changedTouches[0]
  if (!start || !end || !fromTalent.value) return
  const dx = end.clientX - start.clientX
  const dy = end.clientY - start.clientY
  if (Math.abs(dx) < 44 || Math.abs(dx) < Math.abs(dy) * 1.5) return
  onlyTalent.value = dx > 0
}
const claims = ref<TaskClaim[]>([])
const myClaims = computed(() => onlyTalent.value ? claims.value.filter(item => item.talent_only) : claims.value)
const claimGroup = ref('')
const mineCards = computed(() => {
  type Counts = { total:number; todo:number; review:number; approved:number; paid:number }
  const groups = new Map<string, Counts>()
  const cards: Array<TaskClaim & {group?:Counts}> = []
  for (const row of myClaims.value) {
    if (!row.batch_ref || claimGroup.value) { cards.push(row); continue }
    let group = groups.get(row.batch_ref)
    if (!group) {
      group = {total:0,todo:0,review:0,approved:0,paid:0}
      groups.set(row.batch_ref,group)
      cards.push({...row,group})
    }
    group.total++
    if (row.workflow?.allowed_actions?.some(a=>a==='submit'||a==='resubmit_failed_steps')) group.todo++
    if (['reviewing','submitted'].includes(row.status)) group.review++
    if (row.status==='approved') group.approved++
    if (row.reward_status==='delivered') group.paid++
  }
  return cards
})
const searchKeyword = ref('')
const searchFocused = ref(false)

function focusSearch() {
  searchFocused.value = true
}
const filterVisible = ref(false)
const sortMode = ref<'default' | 'latest' | 'reward'>('default')
const loading = ref(false)
const loadError = ref('')
const totalSlots = computed(() => tasks.value.reduce((sum, task) => sum + task.remaining_reward_slots, 0))
const completedPeople = computed(() => tasks.value.reduce((sum, task) => sum + task.completed_user_count, 0))
const taskProgress = computed(() => Math.min(100, Math.max(18, myClaims.value.length * 18 + 36)))
const sortOptions = [
  { value: 'default' as const, label: '综合排序' },
  { value: 'latest' as const, label: '最新发布' },
  { value: 'reward' as const, label: '奖励优先' },
]
function helperImage(category: string, title: string) {
  const art = category === 'study' || /打印/.test(title) ? 'reader' : /带饭|取餐/.test(title) ? 'student' : 'runner'
  return `/static/task-v2/${art}.jpg`
}
const filterGroups = [
  { key: 'scope', title: '发布范围', labels: ['全部', '本校', '全平台'] },
  { key: 'points', title: '积分区间', labels: ['全部', '1–5 积分', '6–10 积分', '11–20 积分', '21 积分以上'] },
  { key: 'mode', title: '线上 / 线下', labels: ['全部', '线上', '线下'] },
] as const
const emptyFilters = () => ({ scope: 0, points: 0, mode: 0 })
const filters = ref(emptyFilters())
const draft = ref(emptyFilters())
const filterCount = computed(() => Object.values(filters.value).filter(Boolean).length)
function applyFilters() {
  filters.value = { ...draft.value }
  filterVisible.value = false
  if (category.value !== draftCategory.value) {
    category.value = draftCategory.value
    void loadHall()
  }
}
function resetHall() {
  category.value = ''
  searchKeyword.value = ''
  filters.value = emptyFilters()
  void loadHall()
}
function matchesFilters(task: HallTask) {
  const { scope, points, mode } = filters.value
  if (scope && (task.is_platform_wide ? 2 : 1) !== scope) return false
  if (points) {
    const total = task.rewards.reduce((sum, r) => sum + (r.type === 'points' ? r.points || 0 : 0), 0)
    if (total < 1 || (total <= 5 ? 1 : total <= 10 ? 2 : total <= 20 ? 3 : 4) !== points) return false
  }
  if (!mode) return true
  const tag = mode === 1 ? '线上' : '线下'
  return task.tags.some(label => label.includes(tag)) || (mode === 2 && !!task.location_text && !task.tags.some(label => label.includes('线上')))
}
const visibleTasks = computed(() => {
  const keyword = searchKeyword.value.trim().toLocaleLowerCase()
  return tasks.value.filter((task) => {
    if (!matchesFilters(task)) return false
    if (!keyword) return true
    const haystack = [task.title, task.description_text, plainTextFromRich(task.description), ...task.tags].filter(Boolean).join(' ').toLocaleLowerCase()
    return haystack.includes(keyword)
  })
})
const nowEpoch = ref(Date.now())
let clock: ReturnType<typeof setInterval> | undefined
const categories = [
  { value: '', label: '全部' },
  { value: 'errand', label: '跑腿' },
  { value: 'study', label: '学习' },
  { value: 'commerce', label: '二手' },
  { value: 'skill', label: '技能' },
  { value: 'lost_found', label: '失物' },
]
const claimGroups = [{ value: '', label: '全部' }, { value: 'to_submit', label: '待提交' }, { value: 'reviewing', label: '审核中' }, { value: 'rejected', label: '未通过' }, { value: 'completed', label: '已完成' }, { value: 'ended', label: '已结束' }]

onMounted(() => { clock = setInterval(() => { nowEpoch.value = Date.now() }, 1000) })
onUnmounted(() => { if (clock) clearInterval(clock) })

onShow(async () => {
  void campusProfile.ensure()
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  void loadMyLevel()
  if (uni.getStorageSync('task_mall_open_my_tasks') && auth.accessToken) {
    fromTalent.value = uni.getStorageSync('task_mall_open_my_tasks') === 'talent'
    onlyTalent.value = fromTalent.value
    claimGroup.value = ''
    uni.removeStorageSync('task_mall_open_my_tasks')
    tab.value = 'mine'
    void loadMine()
    return
  }
  const hallCategory = uni.getStorageSync('task_mall_hall_category')
  if (typeof hallCategory === 'string' && hallCategory) {
    uni.removeStorageSync('task_mall_hall_category')
    tab.value = 'hall'
    fromTalent.value = onlyTalent.value = false
    category.value = hallCategory
  }
  if (tab.value === 'hall') void loadHall(); else void loadMine()
})
onPullDownRefresh(async () => { try { await modules.ensureReady(); if (!moduleEnabled.value) return; if (tab.value === 'hall') await loadHall(); else await loadMine() } finally { uni.stopPullDownRefresh() } })
async function loadMyLevel() {
  if (!auth.accessToken || !modules.isEnabled('module_talent')) { myLevel.value = null; return }
  try {
    const center = await getTalentCenter(auth.accessToken)
    myLevel.value = center.level?.code ? { code: center.level.code, name: center.level.name || '' } : null
  } catch {
    myLevel.value = null
  }
}

function openMyLevel() {
  uni.navigateTo({ url: '/pages-talent/center?tab=level' })
}

async function loadHall() {
  loading.value = tasks.value.length === 0
  loadError.value = ''
  try {
    const data = await listHallTasks({ category: category.value || undefined, sort: sortMode.value }, auth.accessToken)
    tasks.value = data.items
    withdrawalNotices.value = data.withdrawal_notices || []
    activityFeed.value = data.activity_feed || []
  } catch (error) {
    loadError.value = error instanceof Error ? error.message : '请检查网络后重试。'
    uni.showToast({ title: error instanceof Error ? error.message : '任务加载失败', icon: 'none' })
  } finally { loading.value = false }
}
function returnToHall() {
  if (onlyTalent.value) return uni.navigateTo({ url: '/pages-talent/tasks' })
  fromTalent.value = false
  tab.value = 'hall'
  void loadHall()
}

async function openMine() { if (!auth.isAuthenticated) return navigateToLogin(); tab.value = 'mine'; await loadMine() }
function openNotifications() { uni.navigateTo({ url: '/pages/notifications/index' }) }
function openMeals() {
  // 审核期后端会关闭 module_meal_draw，这里再兜一层，避免旧页面直达仍能看到活动。
  if (!modules.isEnabled('module_meal_draw')) {
    uni.showToast({ title: modules.placeholder('module_meal_draw').title, icon: 'none' })
    return
  }
  if (!auth.isAuthenticated) return navigateToLogin()
  uni.navigateTo({ url: '/pages/lottery/meal' })
}
function openExamCenter() { uni.navigateTo({ url: '/pages-exam/index' }) }
let mineRequest = 0
async function loadMine() {
  if (!auth.accessToken) return
  const current = ++mineRequest
  loading.value = true
  loadError.value = ''
  claims.value = []
  try {
    const response = await listMyTaskClaims(auth.accessToken, claimGroup.value)
    if (current === mineRequest) claims.value = response.items
  } catch (error) {
    if (current === mineRequest) loadError.value = error instanceof Error ? error.message : '任务进度加载失败'
  } finally {
    if (current === mineRequest) loading.value = false
  }
}
function openTaskDetail(taskId: string) { uni.navigateTo({ url: `/pages/task-detail/index?id=${encodeURIComponent(taskId)}` }) }
function goPublishTask() { if (!auth.isAuthenticated) return navigateToLogin(); uni.navigateTo({ url: '/pages/publisher/index' }) }
function openBatch(id?:string){if(id)uni.navigateTo({url:'/pages/task-claim/accounts?batch='+id})}
function openClaimDetail(claimId: string) { uni.navigateTo({ url: `/pages/task-claim/index?id=${encodeURIComponent(claimId)}` }) }
function showFilterHint() { draftCategory.value = category.value; draft.value = { ...filters.value }; filterVisible.value = true }
function selectSort(value: 'default' | 'latest' | 'reward') { sortMode.value = value; filterVisible.value = false; void loadHall() }
async function cancel(item: TaskClaim) {
  if (!auth.accessToken) return
  const confirmed = await uni.showModal({ title: '取消任务', content: '名额和奖励预留会释放，但本周期不能再次领取。' })
  if (!confirmed.confirm) return
  try { await cancelTaskClaim(auth.accessToken, item.id); await loadMine(); uni.showToast({ title: '已取消', icon: 'success' }) }
  catch (error) { uni.showToast({ title: error instanceof Error ? error.message : '取消失败', icon: 'none' }) }
}
function primaryRewardText(task: HallTask) { return taskRewardSummary(task.rewards) }
function rewardParts(task: HallTask) {
  const text = primaryRewardText(task)
  const match = text.match(/^([+¥]*[\d.]+)\s*(.*)$/)
  return match ? { main: match[1], sub: match[2], matched: true } : { main: text, sub: '', matched: false }
}
const tagClassMap: Record<string, string> = { 组队: 'tag-blue', 学习助力: 'tag-green', 线下: 'tag-gray', 长期可约: 'tag-gray', 问卷调研: 'tag-yellow', 跑腿代办: 'tag-green', 失物招领: 'tag-pink' }
const tagClassCycle = ['tag-green', 'tag-orange', 'tag-blue', 'tag-gray']
function tagClass(tag: string) {
  if (tagClassMap[tag]) return tagClassMap[tag]
  const hash = [...tag].reduce((sum, char) => sum + char.charCodeAt(0), 0)
  return tagClassCycle[hash % tagClassCycle.length]
}
const categoryNameMap: Record<string, string> = { onboarding: '新手', daily: '日常', community: '社区', commerce: '二手闲置', research: '问卷调研', campaign: '活动', errand: '跑腿代办', study: '学习助力', skill: '技能服务', lost_found: '失物招领', teamup: '组队拼单' }
function categoryLabel(value: string) { return categoryNameMap[value] || '校园任务' }
function taskTypeLabel(value: string) { return ({ one_time: '单次任务', daily: '每日任务', weekly: '每周任务', monthly: '每月任务', milestone: '里程碑任务', repeatable: '可重复任务' } as Record<string, string>)[value] || '常规任务' }
function displayTags(task: HallTask) { const category = categoryLabel(task.category); return [...new Set(task.tags.filter((tag) => tag !== category))].slice(0, 3) }
function isTeamTask(task: HallTask) { return task.category === 'teamup' || task.tags.includes('组队') }
function actionLabel(task: HallTask) {
  if (isTeamTask(task)) return task.can_claim ? '报名' : reasonText(task.claim_unavailable_reason)
  return task.can_claim ? '接单' : reasonText(task.claim_unavailable_reason)
}
function feedEventText(event: TaskActivityEvent) {
  return ` ${formatRelativeTime(event.occurred_at)}${event.action_text}「${event.task_title}」，${event.reward_text}`
}
function durationText(value: number | null) { if (value === null) return '暂无'; if (value < 60) return `${value} 分钟`; return `${(value / 60).toFixed(value % 60 === 0 ? 0 : 1)} 小时` }
function reviewDurationText(task: HallTask) { return task.average_review_minutes === null ? `限时 ${task.review_deadline_hours} 小时` : durationText(task.average_review_minutes) }
function completionDurationText(task: HallTask) { return task.average_completion_minutes === null ? `领取后 ${task.completion_window_hours} 小时` : `约 ${durationText(task.average_completion_minutes)}` }
function formatMoney(value: number) { return (value / 100).toFixed(2) }
function reasonText(reason: string | null) { return ({ not_started: '尚未开始', ended: '已结束', quota_exhausted: '名额已满', ineligible: '系统自动加入', login_required: '登录后接单', account_disabled: '账号已停用', phone_unverified: '请先验证手机', blacklisted: '已被限制领取', talent_required: '达人专属', level_required: '等级不足', training_required: '需先完成培训考核', already_claimed_cycle: '本周期已领取', cycle_quota_exhausted: '本周期名额已满' } as Record<string, string>)[reason || ''] || '暂不可领取' }
function categoryMark(value: string) { return ({ onboarding: '新', daily: '学', community: '享', commerce: '闲', research: '研', campaign: '活', errand: '跑', study: '学', skill: '技', lost_found: '失', teamup: '队' } as Record<string, string>)[value] || '任' }
function visibleClaimTags(item: TaskClaim) { const category = categoryLabel(item.category); return [...new Set(item.tags.filter(tag => tag !== category))].slice(0, 1) }
function claimRewardText(item: TaskClaim) { return taskRewardSummary(item.rewards) }
function claimStatusText(status: string) { return ({ claimed: '待提交', withdrawn: '待重新提交', submitted: '已提交', reviewing: '审核中', rejected: '未通过', approved: '已完成', cancelled: '已放弃', expired: '已过期', appealed: '申诉中', appeal_reviewing: '申诉审核中', appeal_rejected: '申诉未通过' } as Record<string, string>)[status] || '状态待同步' }
// 后台取消与用户主动放弃共用 cancelled 状态，按执行状态区分展示。
function claimStatusLabel(item: TaskClaim) { if (item.status === 'cancelled' && item.execution_status === 'terminated') return '平台已取消'; return item.execution_status_label || claimStatusText(item.status) }
function primaryActionText(item: TaskClaim) { if (['claimed', 'withdrawn'].includes(item.status)) return '提交任务'; if (item.status === 'rejected' && item.submission_count < item.submission_limit) return '修改并重交'; if (['submitted', 'reviewing', 'appealed', 'appeal_reviewing'].includes(item.status)) return '查看进度'; if (item.status === 'approved') return '查看结果'; return '查看详情' }
function claimProgressWidth(item: TaskClaim) { const progress = item.progress?.percent ?? (item.status === 'approved' ? 100 : item.submission_count > 0 ? 52 : 0); return `${Math.max(0, Math.min(100, progress))}%` }
function canCancel(item: TaskClaim) { return item.status === 'claimed' && item.cancel_count === 0 && item.submission_count === 0 }
function remainingMilliseconds(value: string) { return new Date(value).getTime() - nowEpoch.value }
function isUrgent(value: string) { const remaining = remainingMilliseconds(value); return remaining > 0 && remaining < 3600000 }
function deadlineText(item: TaskClaim) {
  if (['submitted', 'reviewing'].includes(item.status)) return item.review_status_label || '等待审核'
  if (['appealed', 'appeal_reviewing', 'expired'].includes(item.status)) return claimStatusText(item.status)
  if (['approved', 'cancelled', 'appeal_rejected'].includes(item.status)) return claimStatusText(item.status)
  const remaining = remainingMilliseconds(item.completion_deadline_at)
  if (!item.completion_deadline_at || !Number.isFinite(remaining)) return '暂无提交期限'
  if (remaining <= 0) return '任务已超过提交期限'
  const hours = Math.floor(remaining / 3600000)
  const minutes = Math.floor((remaining % 3600000) / 60000)
  const seconds = Math.floor((remaining % 60000) / 1000)
  return `距提交截止 ${hours}时${minutes}分${seconds}秒`
}
</script>

<style scoped>
.dispatch-badge{display:inline-block;margin-right:10rpx;padding:3rpx 10rpx;color:#1552ae;background:#e8f1ff;border-radius:8rpx;font-size:22rpx;vertical-align:middle}
.meal-link{display:flex;position:relative;align-items:center;justify-content:space-between;margin:12rpx 28rpx;padding:22rpx 26rpx;background:#fff1d5;color:#903a0e;border-radius:22rpx;font-weight:700;font-size:30rpx}
.meal-link text:last-child{font-size:24rpx;font-weight:500}
.page{
  --green:var(--tm-theme-brand);
  --green-deep:var(--tm-theme-brand-deep);
  --green-grad:linear-gradient(135deg,var(--tm-pine-500),var(--tm-pine-800));
  --green-soft:var(--tm-theme-brand-soft);
  --orange-soft:#FFF2E5;
  --orange-deep:var(--tm-reward-600);
  --price:var(--tm-theme-coral);
  --t1:var(--tm-theme-ink);
  --t2:var(--tm-theme-ink-2);
  --t3:var(--tm-theme-ink-3);
  --line:var(--tm-theme-line);
  min-height:100vh;
  box-sizing:border-box;
  background:var(--tm-theme-canvas);
  padding:var(--tm-custom-header-top,calc(env(safe-area-inset-top) + 8px)) 24rpx calc(124rpx + env(safe-area-inset-bottom));
}
/* ============ 页头 ============ */
.page-head{display:flex;align-items:center;justify-content:space-between;padding:8rpx 8rpx 0}
.page-head-title{color:var(--t1);font-size:40rpx;font-weight:800;line-height:1.25}
.page-head-actions{display:flex;align-items:center;gap:12rpx}
.exam-entry{padding:10rpx 20rpx;border-radius:999rpx;background:var(--green-soft);color:var(--green-deep);font-size:23rpx;font-weight:800}
.bell{position:relative;display:flex;align-items:center;justify-content:center;width:68rpx;height:68rpx;flex:none;border:1rpx solid var(--line);border-radius:50%;background:#fff}
.bell-icon{width:36rpx;height:36rpx}
.bell-dot{position:absolute;top:13rpx;right:15rpx;width:14rpx;height:14rpx;border:3rpx solid #fff;border-radius:50%;background:var(--price)}
.seg{display:flex;gap:8rpx;margin-top:20rpx;padding:6rpx;border-radius:24rpx;background:var(--tm-theme-soft)}
.seg-item{display:flex;flex:1;align-items:center;justify-content:center;height:64rpx;border-radius:18rpx;color:var(--t2);font-size:26rpx;font-weight:600}
.seg-item.on{background:#fff;box-shadow:0 4rpx 12rpx rgba(23,72,48,.06);color:var(--green-deep);font-weight:700}
/* ============ 搜索 ============ */
.search-full{display:flex;align-items:center;gap:12rpx;height:72rpx;margin-top:20rpx;padding:0 28rpx;border:1rpx solid var(--line);border-radius:36rpx;background:#fff}
.search-icon{width:30rpx;height:30rpx;flex:none}
.search-input{min-width:0;height:70rpx;flex:1;color:var(--t1);font-size:26rpx}
.search-ph{color:var(--t3)}
.guest-task-note{display:block;margin:14rpx 8rpx 0;color:var(--t2);font-size:24rpx}
/* ============ 分类 chips ============ */
.cats{margin-top:24rpx;white-space:nowrap}
.cats::-webkit-scrollbar{display:none;width:0;height:0}
.cat-chip{display:inline-flex;align-items:center;height:60rpx;margin-right:16rpx;padding:0 28rpx;border:1rpx solid var(--line);border-radius:30rpx;background:#fff;color:var(--t2);font-size:24rpx;vertical-align:top}
.cat-chip.on{border-color:var(--green);background:var(--green);color:#fff;font-weight:600}
.my-level-bar{display:flex;align-items:center;gap:12rpx;margin:16rpx 12rpx 0;padding:18rpx 22rpx;border-radius:18rpx;background:linear-gradient(135deg,#F7F2FF,#FFF);border:1rpx solid #EDE4FF}
.my-level-badge{padding:4rpx 14rpx;border-radius:10rpx;background:#7E22CE;color:#fff;font-size:22rpx;font-weight:800}
.my-level-name{font-size:25rpx;font-weight:700;color:#3B1E63}
.my-level-hint{margin-left:auto;font-size:21rpx;color:#7E22CE}
/* ============ 排序与筛选行 ============ */
.filter-row{display:flex;align-items:center;gap:32rpx;padding:22rpx 8rpx 0;color:var(--t2);font-size:24rpx}
.sort-item.on{color:var(--t1);font-weight:700}
.filter-row .sp{flex:1}
.filter-btn{display:flex;align-items:center;gap:6rpx;color:var(--t1);font-weight:700}
.filter-btn-ic{color:var(--t3);font-size:22rpx}
/* ============ 提现跑马灯 ============ */
.notice{display:flex;align-items:center;gap:14rpx;height:64rpx;margin-top:20rpx;padding:0 22rpx;box-sizing:border-box;border-radius:18rpx;background:var(--green-soft);color:var(--green-deep);font-size:22rpx}
.notice-ic{display:flex;align-items:center;justify-content:center;width:32rpx;height:32rpx;flex:none;border-radius:50%;background:var(--green);color:#fff;font-size:18rpx;font-weight:700}
.notice-swiper{min-width:0;height:64rpx;flex:1}
.notice-swiper :deep(uni-swiper-item),.notice-swiper :deep(.uni-swiper-item),.notice-swiper :deep(.swiper-item){height:64rpx;overflow:hidden}
.notice-line{display:flex;align-items:center;height:64rpx;overflow:hidden;white-space:nowrap}
.notice-line text:last-child{min-width:0;overflow:hidden;text-overflow:ellipsis}
.notice-user,.notice-amount{font-weight:700}
/* ============ 任务横卡 ============ */
.tcard{display:flex;gap:22rpx;align-items:center;margin-top:20rpx;padding:24rpx;box-sizing:border-box;border-radius:32rpx;background:#fff;box-shadow:0 2rpx 4rpx rgba(23,72,48,.03),0 12rpx 40rpx rgba(23,72,48,.05)}
.tcard-img{width:184rpx;height:184rpx;flex:none;border-radius:20rpx;background:var(--tm-theme-soft)}
.tcard-fallback{display:flex;align-items:center;justify-content:center;background:linear-gradient(135deg,var(--tm-pine-500),var(--tm-pine-800));color:#fff;font-size:32rpx;font-weight:700}
.fb-onboarding{background:linear-gradient(135deg,#4C8DFF,#2F6BDE)}
.fb-daily{background:linear-gradient(135deg,var(--tm-pine-500),var(--tm-pine-800))}
.fb-community{background:linear-gradient(135deg,#9B7BFF,#6D4BD8)}
.fb-commerce{background:linear-gradient(135deg,#FF9A3D,#F2620A)}
.fb-research{background:linear-gradient(135deg,#33C6DD,#1493AD)}
.fb-campaign{background:linear-gradient(135deg,#FF6E6E,#E63B3B)}
.t-main{min-width:0;flex:1}
.t-title{display:-webkit-box;overflow:hidden;-webkit-box-orient:vertical;-webkit-line-clamp:2;color:var(--t1);font-size:28rpx;font-weight:600;line-height:1.4}
.t-tags{display:flex;flex-wrap:wrap;gap:8rpx;margin:12rpx 0}
.tag{display:inline-flex;align-items:center;height:36rpx;padding:0 12rpx;border-radius:10rpx;background:var(--tm-theme-soft);color:var(--t2);font-size:20rpx;font-weight:500}
.tag-red{background:#FFEEEA;color:var(--price)}
.tag-orange{background:var(--orange-soft);color:var(--orange-deep)}
.tag-green{background:var(--green-soft);color:var(--green-deep)}
.tag-blue{background:#EAF2FF;color:#3B82F6}
.tag-gray{background:#F0F2F5;color:#8A919C}
.tag-yellow{background:#FFF6DC;color:#C98A06}
.tag-pink{background:#FFEDF4;color:#E03E7C}
.tag-platform{background:linear-gradient(135deg,#4C8DFF,#2F6BDE);color:#fff}
.tag-campus{background:var(--green-soft);color:var(--green-deep)}
.strict-note{display:block;margin-top:16rpx;padding:10rpx 22rpx;border-radius:999rpx;background:var(--tm-theme-soft);color:var(--t2);font-size:22rpx;line-height:1.5}
.fb-errand{background:linear-gradient(135deg,var(--tm-pine-500),var(--tm-pine-800))}
.fb-study{background:linear-gradient(135deg,#5FA0FF,#2F6BDE)}
.fb-skill{background:linear-gradient(135deg,#A78BFA,#7C4DFF)}
.fb-lost_found{background:linear-gradient(135deg,#FF8FB6,#E03E7C)}
.fb-teamup{background:linear-gradient(135deg,#4FD1C5,#14939B)}
.fb-research{background:linear-gradient(135deg,#FFD66B,#F0A818)}
.t-meta{display:flex;align-items:center;gap:8rpx;overflow:hidden;color:var(--t3);font-size:22rpx;white-space:nowrap}
.t-meta-name{max-width:170rpx;overflow:hidden;text-overflow:ellipsis}
.t-meta .dot{width:4rpx;height:4rpx;flex:none;border-radius:50%;background:var(--t3)}
.t-meta-loc{max-width:220rpx;overflow:hidden;text-overflow:ellipsis}
.t-foot{display:flex;align-items:center;justify-content:space-between;gap:16rpx;margin-top:16rpx}
.t-pts{color:var(--green-deep);font-size:38rpx;font-weight:800;line-height:1}
.t-pts.plain{font-size:24rpx;line-height:1.2}
.t-pts-sub{margin-left:2rpx;color:var(--green);font-size:20rpx;font-weight:500}
.btn-go{display:flex;align-items:center;justify-content:center;height:60rpx;padding:0 32rpx;flex:none;border-radius:30rpx;background:var(--green-grad);box-shadow:0 8rpx 20rpx rgba(11,122,77,.24);color:#fff;font-size:24rpx;font-weight:600}
.btn-go.disabled{background:#DFE3E0;box-shadow:none;color:#fff}
/* ============ 状态卡（错误 / 空态） ============ */
.state-card{display:flex;align-items:center;gap:20rpx;margin-top:20rpx;padding:28rpx;box-sizing:border-box;border-radius:32rpx;background:#fff;box-shadow:0 2rpx 4rpx rgba(23,72,48,.03),0 12rpx 40rpx rgba(23,72,48,.05)}
.state-error-icon{display:flex;align-items:center;justify-content:center;width:56rpx;height:56rpx;flex:none;border-radius:50%;background:#FFEEEA;color:#D92D20;font-size:26rpx;font-weight:900}
.state-error-body{min-width:0;flex:1}
.state-error-title{display:block;color:#9B2C25;font-size:26rpx;font-weight:700}
.state-error-copy{display:block;margin-top:6rpx;overflow:hidden;color:#B07A72;font-size:22rpx;text-overflow:ellipsis;white-space:nowrap}
.state-error-action{height:56rpx;margin:0;padding:0 28rpx;border:1rpx solid #F0C8C2;border-radius:28rpx;background:#fff;color:#B43D32;font-size:24rpx;line-height:54rpx}
.state-error-action::after{border:0}
.task-empty{flex-direction:column;padding:64rpx 40rpx;text-align:center}
.task-empty-mark{display:flex;align-items:center;justify-content:center;width:96rpx;height:96rpx;border-radius:28rpx;background:var(--green-soft);color:var(--green-deep);font-size:36rpx}
.task-empty-title{margin-top:24rpx;color:var(--t1);font-size:30rpx;font-weight:700}
.task-empty-copy{margin-top:12rpx;color:var(--t2);font-size:24rpx;line-height:1.55}
.task-empty-action{display:flex;align-items:center;justify-content:center;width:auto;min-width:220rpx;height:64rpx;margin:32rpx 0 0;padding:0 40rpx;border-radius:32rpx;background:var(--green-grad);box-shadow:0 8rpx 20rpx rgba(11,122,77,.24);color:#fff;font-size:26rpx;font-weight:600;line-height:64rpx}
.task-empty-action::after{border:0}
/* ============ 骨架屏 ============ */
.skeleton-tcard{align-items:flex-start}
.skeleton-img{width:184rpx;height:184rpx;flex:none;border-radius:20rpx}
.skeleton-main{min-width:0;flex:1;padding-top:8rpx}
.skeleton-line{height:26rpx;margin-bottom:18rpx;border-radius:8rpx}
.skeleton-line.w80{width:80%}
.skeleton-line.w50{width:50%}
.skeleton-line.w65{width:65%}
/* ============ 筛选弹层 ============ */
.filter-mask{position:fixed;z-index:100;inset:0;display:flex;align-items:flex-end;justify-content:center;background:rgba(23,72,48,.4)}
.filter-sheet{width:100%;padding:32rpx 32rpx calc(32rpx + env(safe-area-inset-bottom));box-sizing:border-box;border-radius:40rpx 40rpx 0 0;background:#fff}
.filter-sheet-head{display:flex;align-items:center;justify-content:space-between}
.filter-sheet-title{color:var(--t1);font-size:32rpx;font-weight:800}
.filter-sheet-close{padding:0 12rpx;color:var(--t3);font-size:44rpx;line-height:1}
.filter-options{display:grid;gap:16rpx;margin-top:28rpx}
.filter-option{display:flex;align-items:center;justify-content:space-between;padding:26rpx 28rpx;border:1rpx solid var(--line);border-radius:24rpx;background:var(--tm-theme-soft);color:var(--t2);font-size:26rpx}
.filter-option.active{border-color:var(--green);background:var(--green-soft);color:var(--green-deep);font-weight:700}
/* ============ 我的任务 ============ */
.mine-cats{margin-top:24rpx}
.mine-review-notice{display:flex;align-items:center;gap:12rpx;margin-top:20rpx;padding:18rpx 24rpx;border-radius:18rpx;background:var(--green-soft);color:var(--green-deep);font-size:24rpx;line-height:1.45}
.mine-review-dot{color:var(--green);font-size:20rpx}
.mine-card{display:flex;gap:22rpx;margin-top:20rpx;padding:24rpx;box-sizing:border-box;border-radius:32rpx;background:#fff;box-shadow:0 2rpx 4rpx rgba(23,72,48,.03),0 12rpx 40rpx rgba(23,72,48,.05)}
.mine-task-icon{display:flex;align-items:center;justify-content:center;width:96rpx;height:96rpx;flex:none;border-radius:24rpx;background:linear-gradient(135deg,var(--tm-pine-500),var(--tm-pine-800));color:#fff;font-size:32rpx;font-weight:800}
.mine-card-main{min-width:0;flex:1}
.mine-title-row{display:flex;align-items:flex-start;justify-content:space-between;gap:16rpx}
.mine-title{min-width:0;overflow:hidden;color:var(--t1);font-size:28rpx;font-weight:700;text-overflow:ellipsis;white-space:nowrap}
.mine-reward{flex:none;color:var(--green-deep);font-size:26rpx;font-weight:800}
.mine-tag-row{display:flex;flex-wrap:wrap;align-items:center;gap:10rpx;margin-top:14rpx}
.status-pill{margin-left:auto;padding:8rpx 14rpx;border-radius:10rpx;background:var(--green-soft);color:var(--green-deep);font-size:22rpx;font-weight:600}
.status-rejected,.status-appeal_rejected{background:#FFEEEA;color:#D92D20}
.status-approved{background:var(--green-soft);color:var(--green-deep)}
.status-cancelled,.status-expired{background:var(--tm-theme-soft);color:var(--t3)}
.review-status-pill{padding:8rpx 14rpx;border-radius:10rpx;background:var(--orange-soft);color:var(--orange-deep);font-size:22rpx;font-weight:600}
.claimed-time{display:block;margin-top:16rpx;color:var(--t3);font-size:22rpx}
.reject-note{display:-webkit-box;margin-top:12rpx;overflow:hidden;-webkit-box-orient:vertical;-webkit-line-clamp:2;color:#D92D20;font-size:24rpx;line-height:1.5}
.mine-progress-row{display:flex;align-items:center;justify-content:space-between;gap:16rpx;margin-top:14rpx}
.deadline-countdown{color:#F04438;font-size:22rpx;font-weight:700}
.deadline-countdown.urgent{animation:pulse 1s infinite}
.submission-count{color:var(--t3);font-size:22rpx}
.mine-progress-track{height:10rpx;margin-top:12rpx;overflow:hidden;border-radius:999rpx;background:var(--tm-theme-line)}
.mine-progress-track view{height:100%;border-radius:999rpx;background:linear-gradient(90deg,var(--tm-pine-500),var(--tm-pine-800))}
.mine-actions{display:flex;justify-content:flex-end;gap:16rpx;margin-top:20rpx}
.outline-action{height:60rpx;margin:0;padding:0 28rpx;border:1rpx solid var(--green);border-radius:30rpx;background:#fff;color:var(--green-deep);font-size:24rpx;font-weight:600;line-height:58rpx}
.outline-action::after{border:0}
.outline-action.muted{border-color:var(--tm-theme-line);color:var(--t2)}
@keyframes pulse{50%{opacity:.55}}
@media screen and (min-width:768px){.page{width:750rpx;margin:0 auto}}
.page.task-theme{position:relative;isolation:isolate;background:linear-gradient(#c0edff,#e5f7ea 240rpx,#f8fbf6 640rpx,#edfaf4);padding-top:calc(var(--tm-custom-header-top,0px) + 60rpx);--green-grad:linear-gradient(115deg,#04d579,#00a749);--green:#00b75a;--green-deep:#008e46}
.campus-art{position:absolute;inset:0 0 auto;height:218rpx;background:url('/static/task-v2/hall.jpg') center/100% 100% no-repeat;mask-image:linear-gradient(#000 12%,transparent 100%);z-index:-1}
.page-head-title{font-size:49rpx;font-weight:850}
.exam-entry,.search-full,.cat-chip{background:#ffffffed;box-shadow:0 6rpx 18rpx #42612b0c;border:0}
.seg{background:#e2f1e7;border-radius:44rpx}
.seg-item{font-size:30rpx;border-radius:42rpx}
.cat-chip{padding:0 24rpx;margin-right:12rpx}
.filter-btn,.filter-btn-ic{color:#00974a}
.tcard,.mine-card{position:relative;border-radius:30rpx;padding:24rpx 20rpx;gap:22rpx;background:linear-gradient(115deg,white,#fffdf8);box-shadow:0 10rpx 28rpx #42612b0d}
.tcard-img,.mine-task-icon{width:156rpx;height:178rpx;border-radius:22rpx}
.mine-task-icon{align-self:center}
.helper{position:absolute;right:4rpx;bottom:72rpx;width:132rpx;height:152rpx;mask-image:linear-gradient(black 80%,transparent)}
.t-title,.t-tags,.t-meta{margin-right:123rpx}
.t-title,.mine-title{font-size:29rpx;font-weight:800;white-space:normal;overflow-wrap:anywhere;line-height:1.4}
.t-meta{color:#73817e;font-size:21rpx}
.t-pts,.mine-reward{color:#00a553;font-weight:850}
.btn-go{min-width:80rpx;font-size:26rpx}
.mine-actions .outline-action:first-child,.cat-chip.on{background:var(--green-grad);color:white;border:0}
.filter-mask{z-index:1100;background:#0a1a1b77}
.filter-sheet{max-height:88vh;overflow:auto}
.filter-sheet-head{justify-content:center;position:relative}
.filter-sheet-close{position:absolute;right:0}
.filter-block{margin:34rpx 0;font-weight:750;font-size:29rpx}
.filter-options{display:flex;flex-wrap:wrap;gap:10rpx;margin-top:16rpx}
.filter-option{border-radius:44rpx;justify-content:center;flex:1;min-width:90rpx;padding:14rpx 6rpx;font-size:23rpx;font-weight:500;white-space:nowrap;background:#f4f6f5}
.filter-option.active{background:#edfff4;border-color:#00b95a}
.filter-actions{display:flex;gap:24rpx;padding:24rpx 0 0;border-top:1px solid #ecf1ed}
.filter-actions button{flex:1;background:white;border:2rpx solid #00c76a;color:#00a04d;font-size:32rpx;font-weight:750;line-height:80rpx;border-radius:80rpx}
.filter-actions button:last-child{background:var(--green-grad);color:white}
.filter-actions button::after{border:0}

.page.task-theme.talent-mine { background: #eaf2ff; padding-top: var(--tm-custom-header-top, 0px); --green: #1767fa; --green-deep: #155acb; --green-grad: linear-gradient(115deg,#408aff,#155fe8); }
.talent-intro { padding: 0 18rpx; position: relative; }
.hall-return { position: absolute; right: 26rpx; top: 184rpx; padding: 10rpx 18rpx; background: #f8fbff; color: #145aca; border-radius: 28rpx; font-size: 24rpx; }
.scope-tabs { display: flex; background: #d8e7ff; padding: 8rpx; border-radius: 42rpx; }
.scope-tabs view { flex: 1; text-align: center; padding: 14rpx; font-weight: 700; font-size: 28rpx; color: #274674; border-radius: 38rpx; }
.scope-tabs .selected { background: #1767fa; color: white; }
.scope-list { min-height: 45vh; }
.scope-list, .scope-tabs { touch-action: pan-y; }
.talent-mine .mine-card { border-radius: 22rpx; background: #fcfdff; box-shadow: 0 6rpx 16rpx #23468810; }
.talent-mine .mine-cats .on { background: #1767fa; color: white; }


.claim-art { width: 130rpx; height: 128rpx; flex-shrink: 0; mix-blend-mode: multiply; }
.talent-mine .mine-title { color: #09142a; font-size: 32rpx; }
.talent-mine .mine-reward { font-size: 23rpx; background: #fff0c4; color: #95440b; border-radius: 26rpx; padding: 6rpx 14rpx; }
.talent-mine .mine-title-row { align-items: center; }
.talent-mine .mine-task-icon { width: 130rpx; height: 130rpx; }
.talent-mine .hall-return { top: 192rpx; }
.talent-mine .mine-card { padding: 26rpx 20rpx; gap: 18rpx; }
.talent-mine .mine-actions { margin-top: 14rpx; }
.talent-mine .claimed-time { margin-top: 10rpx; color: #505d71; }


.filter-sheet::before { content:''; display:block; width:74rpx; height:8rpx; margin:-10rpx auto 22rpx; background:#dce3e0; border-radius:8rpx; }
.filter-block > text::before { content:''; display:inline-block; width:8rpx; height:26rpx; margin-right:14rpx; vertical-align:middle; border-radius:6rpx; background:#06bc66; }
.filter-sheet .filter-block { margin:26rpx 0; }
.categories .filter-option { min-width:0; }
.filter-sheet .filter-option.active { background:#e4faee; color:#008843; font-weight:750; }
.notice-line .notice-user { flex:none; max-width:180rpx; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; margin-right:10rpx; }
.notice-line text:last-child { white-space:nowrap; }
.mine-progress-row,.mine-actions { flex-wrap:wrap; }
.mine-actions .outline-action { font-size:25rpx; padding:0 22rpx; }
.mine-progress-row .deadline-countdown { font-size:24rpx; font-weight:650; }

</style>
