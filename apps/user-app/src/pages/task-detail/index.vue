<template>
  <view class="page task-theme" :class="{ 'talent-detail': task?.talent_only }">
    <TaskHeader :title="task?.talent_only ? '达人任务详情' : '任务详情'" compact />
    <ModulePlaceholder v-if="modules.resolved && !moduleEnabled" code="module_tasks" />
    <view v-else-if="!modules.resolved" class="mp-skeleton">
      <view class="tm-skeleton" style="height: 200rpx; border-radius: 24rpx; margin: 24rpx 28rpx;" />
      <view class="tm-skeleton" style="height: 320rpx; border-radius: 24rpx; margin: 20rpx 28rpx;" />
    </view>
    <template v-else>
    <view v-if="loading" class="detail-loading"><view class="detail-skeleton detail-skeleton-hero" /><view class="detail-skeleton detail-skeleton-card" /><view class="detail-skeleton detail-skeleton-card short" /></view>
    <view v-else-if="loadError" class="state-error"><text class="state-error-icon">!</text><text class="state-error-title">{{ loadErrorTitle }}</text><text class="state-error-copy">{{ loadError }}</text><button class="state-error-action" @click="loadTask">重试</button></view>
    <view v-else-if="!task" class="state-text">任务不存在或已经下线</view>
    <template v-else>
      <view v-if="!task.talent_only && !task.account_batch?.platform" class="detail-hero">
        <image class="detail-hero-img" :src="heroImageSrc" mode="aspectFill" @error="onHeroImageError" />
      </view>

      <view v-if="task.account_batch?.platform" class="batch-condition">
        <text>{{ batchPlatformNames[task.account_batch.platform] || task.account_batch.platform }} · 多账号任务</text>
        每人每周期最多 {{ task.account_batch.limit }} 份 · {{ task.account_batch.followers ? '至少 '+task.account_batch.followers+' 粉丝' : '不限粉丝数' }}
        <view>已审核账号各领一份，独立分配素材、交单和结算。</view>
      </view>
      <view v-if="task.talent_only" class="talent-summary">
        <view class="lead-art"><TalentArt :name="talentArtwork(task.title, task.talent_category_name)" /></view>
        <view class="summary-copy">
          <view class="summary-eyebrow"><text class="tag tag-talent">达人专属</text><text class="summary-cat">{{ task.talent_category_name || categoryLabel(task.category) }}</text></view>
          <view class="summary-name">{{ task.title }}</view>
          <view class="summary-meta">{{ task.is_platform_wide ? '全校' : fromCircle ? '圈内' : '本校' }} · {{ taskTypeLabel(task.task_type) }}</view>
          <view class="summary-meta">{{ task.view_count }} 人浏览 · 剩余 {{ task.remaining_reward_slots }} 份</view>
        </view>
        <text v-if="task.rewards.length" class="bonus">{{ primaryRewardText(task) }}</text>
      </view>
      <view v-if="task.talent_only && task.cover_image_url" class="talent-cover">
        <image class="talent-cover-img" :src="heroImageSrc" mode="aspectFill" @error="onHeroImageError" />
        <text class="talent-cover-tag">任务参考图</text>
      </view>
      <view v-else class="detail-title-card">
        <text class="detail-h1">{{ task.title }}</text>
        <view class="tags">
          <text :class="['tag', task.is_platform_wide ? 'tag-platform' : 'tag-campus']">{{ task.is_platform_wide ? '平台·全校' : fromCircle ? '圈内' : '本校' }}</text>
          <text v-if="task.rewards.length" class="tag tag-red">悬赏</text>
          <text class="tag tag-orange">{{ categoryLabel(task.category) }}</text>
          <text class="tag">{{ taskTypeLabel(task.task_type) }}</text>
        </view>
        <view class="price-row">
          <text class="big">{{ primaryRewardText(task) }}</text>
          <text class="sp" />
          <text class="people">{{ task.view_count }} 人浏览 · 剩余 {{ task.remaining_reward_slots }} 份</text>
        </view>
      </view>

      <view v-if="task.rewards.length" class="card reward-detail">
        <view class="reward-detail-head"><text class="reward-detail-title">奖励明细</text><text class="reward-detail-count">共 {{ task.rewards.length }} 项</text></view>
        <view v-for="(reward, index) in task.rewards" :key="index" class="reward-detail-row">
          <text class="reward-detail-name">奖励 {{ index + 1 }}</text>
          <text class="reward-detail-value">{{ taskRewardText(reward) }}</text>
        </view>
      </view>

      <view class="card">
        <view v-if="task.talent_category_name" class="info-row"><text class="info-ic">#</text><text>任务类目</text><text class="sp" /><text class="v">{{ task.talent_category_name }}</text></view>
        <view v-if="task.min_level_name" class="info-row"><text class="info-ic">★</text><text>参与等级</text><text class="sp" /><text class="v">Lv.{{ task.min_level_code?.replace('L', '') }} {{ task.min_level_name }} 及以上</text></view>
        <view class="info-row"><text class="info-ic">⏱</text><text>预计完成截止</text><text class="sp" /><text class="v">{{ deadlineText }}</text></view>
        <view class="info-row"><image src="/static/mine/calendar-7.svg" mode="aspectFit" style="width:28rpx;height:28rpx;vertical-align:middle;flex:none" /><text>领取截止</text><text class="sp" /><text class="v">{{ formatTime(task.claim_ends_at) }}</text></view>
        <view class="info-row"><text class="info-ic">✓</text><text>通过率</text><text class="sp" /><text class="v">{{ passRateText(task.pass_rate_percent) }} · 已完成 {{ task.completed_user_count }} 单</text></view>
        <view v-if="!automatic" class="info-row"><text class="info-ic">☎</text><text>联系方式</text><text class="sp" /><text class="v">接单后按步骤指引联系</text></view>
      </view>

      <view v-if="task.training && task.training.required && !task.training.passed" class="card training-card">
        <view class="sec-title"><text class="sec-h2">接单前需完成培训考核</text></view>
        <text class="training-copy">{{ task.training.message || '该分类任务需先完成课程学习并通过考试后才能接单。' }}</text>
        <view v-if="task.training.course_title" class="training-meta">
          <text class="training-meta-label">学习课程</text>
          <text class="training-meta-value">{{ task.training.course_title }}（{{ task.training.lesson_count }} 课时）</text>
        </view>
        <view v-if="task.training.paper_title" class="training-meta">
          <text class="training-meta-label">考核试卷</text>
          <text class="training-meta-value">{{ task.training.paper_title }}（{{ task.training.pass_score }} 分及格）</text>
        </view>
        <button class="training-btn" @click="goTraining">去学习并考试</button>
      </view>

      <view v-if="task.publisher" class="card">
        <view class="publisher">
          <view class="av">{{ (task.publisher?.display_name || '校').charAt(0) }}</view>
          <view class="publisher-main">
            <view class="nm">
              <text>{{ task.publisher?.display_name }}</text>
              <text v-if="!task.publisher?.masked && task.publisher?.publisher_badge" class="tag tag-orange">{{ task.publisher.publisher_badge }}</text>
            </view>
            <text class="sub">{{ task.publisher?.masked ? '接单后可见完整发布人信息与认证标识' : '已完成 ' + task.completed_user_count + ' 单 · 通过率 ' + passRateText(task.pass_rate_percent) }}</text>
          </view>
          <text class="sp" />
        </view>
      </view>

      <view class="card">
        <view class="sec-title"><view v-if="task.talent_only" class="section-art"><TalentArt name="requirements" /></view><text class="sec-h2">{{ task.talent_only ? '任务要求' : '任务说明' }}</text><text class="sec-more">{{ task.view_count }} 次浏览</text></view>
        <rich-text class="desc rich-content" :nodes="taskDescriptionContent(task.description)" />
        <view v-if="task.tags.length || task.talent_only || task.talent_category_name" class="tag-row">
          <text v-if="task.talent_only" class="tag tag-talent">达人专属</text>
          <text v-if="task.talent_category_name" class="tag tag-orange">{{ task.talent_category_name }}</text>
          <text v-if="task.min_level_name" class="tag">Lv.{{ task.min_level_code?.replace('L', '') }}+ 可领</text>
          <text v-for="tag in task.tags" :key="tag" class="tag tag-green">{{ tag }}</text>
        </view>
      </view>

      <view v-if="automatic" class="card">
        <view class="sec-title"><text class="sec-h2">{{ systemJoin ? '系统加入' : '接单后自动核验' }}</text></view>
        <text class="step-description">{{ systemJoin ? '满足条件后系统自动加入，无需手动接单。' : '先接单，再完成任务要求。' }}系统自动记录进度，无需上传材料。</text>
        <text v-if="task.current_cycle" class="step-description">本期目标 {{ task.current_cycle.progress_target }} 次</text>
      </view>
      <view v-if="task.steps.length" class="card steps-card">
        <view class="sec-title"><view v-if="task.talent_only" class="section-art"><TalentArt name="steps" /></view><text class="sec-h2">{{ task.talent_only ? '创作步骤' : '任务步骤 / 流程' }}</text><text v-if="evidenceSummary.requiredCount" class="sec-more">{{ evidenceSummary.requiredCount }} 项必做</text></view>
        <view v-for="(step, index) in task.steps" :key="step.id" class="step-row">
          <view class="step-index">{{ index + 1 }}</view>
          <view class="step-main">
            <view class="step-title-row"><text class="step-title">{{ step.title }}</text><text v-if="step.required" class="required-badge">必做</text></view>
            <text v-if="step.description" class="step-description">{{ step.description }}</text>
            <view v-if="step.example_image_url" class="step-guide-link" @click="previewStepImage(step.example_image_url)">查看示例图</view>
            <video v-if="step.example_video_url" class="step-guide-video" :src="step.example_video_url" controls :show-center-play-btn="true" object-fit="contain" />
            <view v-if="step.link_url || step.copy_text" class="step-actions"><button v-if="step.link_url" class="step-action" @click="openStepLink(step.link_url)">{{ step.button_text || '打开链接' }}</button><button class="step-action secondary" @click="copyStepValue(step.copy_text || step.link_url || '')">复制{{ step.copy_text ? '内容' : '链接' }}</button></view>
            <view v-if="!automatic" class="input-guide">
              <image :src="['image','text_image'].includes(step.input_type) ? '/static/task-v2/proof.jpg' : '/static/task-v2/note.jpg'" mode="aspectFit" />
              <text>{{ stepInputText(step.input_type) }}</text>
            </view>
          </view>
        </view>
      </view>

      <view class="card">
        <view class="sec-title"><text class="sec-h2">{{ automatic ? '参与与核验规则' : '领取与审核规则' }}</text></view>
        <view class="info-row"><text>领取截止</text><text class="sp" /><text class="v">{{ formatTime(task.claim_ends_at) }}</text></view>
        <view class="info-row"><text>预计完成截止</text><text class="sp" /><text class="v">{{ deadlineText }}</text></view>
        <view v-if="!automatic" class="info-row"><text>提交机会</text><text class="sp" /><text class="v">最多 {{ task.submission_limit }} 次</text></view>
        <view v-if="!automatic" class="info-row"><text>审核期限</text><text class="sp" /><text class="v">提交后 {{ task.review_deadline_hours }} 小时</text></view>
        <view v-if="!automatic" class="info-row"><text>申诉期限</text><text class="sp" /><text class="v">审核结果后 {{ task.appeal_deadline_days }} 天</text></view>
      </view>

      <view v-if="task.rules.length" class="card">
        <view class="sec-title"><text class="sec-h2">补充要求</text></view>
        <view class="rules-list"><text v-for="(rule, index) in task.rules" :key="index" class="rule-copy">{{ ruleText(rule, index) }}</text></view>
      </view>

      <view v-if="task.material_pack_hidden === true" class="card">
        <view class="sec-title"><text class="sec-h2">任务素材包</text></view>
        <view class="locked-material">
          <text class="locked-title">接单后可查看素材包</text>
          <text class="locked-copy">示例图、示例视频、外链与复制内容在接单前隐藏，接单后自动展示。</text>
        </view>
      </view>

      <text class="report-link" @click="reportCurrentTask">发现任务有问题？举报此任务</text>
      <view class="bottom-space" />

      <view class="action-bar">
        <view v-if="task.dispatch_accept === 'confirm' && task.viewer_stage === 'unclaimed'" class="ab-ic" @click="declineInvite"><text class="ab-ic-glyph">×</text><text>拒绝</text></view>
        <view v-else-if="task.dispatch_mode !== 'assigned'" class="ab-ic" @click="openSharePanel"><text class="ab-ic-glyph">↗</text><text>分享</text></view>
        <view class="ab-ic" @click="reportCurrentTask"><text class="ab-ic-glyph">!</text><text>举报</text></view>
        <button v-if="systemJoin" class="ab-main" disabled>系统自动加入</button>
        <button v-else class="ab-main" :disabled="claiming || (!task.can_claim && auth.isAuthenticated && !['talent_required', 'training_required', 'level_required'].includes(task.claim_unavailable_reason || ''))" :loading="claiming" @click="claimCurrentTask">{{ !auth.isAuthenticated ? '登录后接单' : task.can_claim ? (task.account_batch?.platform ? '选择账号与份数' : task.dispatch_accept === 'confirm' ? '接受邀请并接单' : task.dispatch_accept === 'direct' ? '接受指派' : automatic ? '接单并自动核验' : '立即接单') : task.claim_unavailable_reason === 'level_required' ? '等级不足 · 查看等级说明' : task.claim_unavailable_reason === 'talent_required' ? '达人专属 · 去认证' : task.claim_unavailable_reason === 'training_required' ? '先完成培训考核' : reasonText(task.claim_unavailable_reason) }}</button>
      </view>

      <template v-if="claimConfirmVisible">
        <view class="sheet-mask" @click.self="closeClaimConfirm" />
        <view class="sheet confirm-sheet">
          <image class="confirm-art" src="/static/task-v2/confirm.jpg" mode="aspectFit" />
          <text class="sheet-h3">确认接单该任务？</text>
          <text class="confirm-task">{{ task.title }}</text>
          <view class="task-sum">
            <image class="task-sum-icon" src="/static/task-v2/medal.jpg" mode="aspectFit" />
            <text class="pts">{{ primaryRewardText(task) }}</text>
            <text class="time-limit">最多 {{ task.completion_window_hours }} 小时</text>
          </view>
          <view class="info-row"><text>现在接单预计截止</text><text class="sp" /><text class="v">{{ deadlineText }}</text></view>
          <view class="claim-notes">
            剩余 {{ task.remaining_reward_slots }} 份，接单后为你预留奖励。{{ automatic ? '请在截止前完成要求，系统自动核验，无需提交材料。' : '请按步骤提交材料，审核通过后发放奖励。逾期未提交会释放名额。' }}
          </view>
          <view class="sheet-btns">
            <button class="cancel" @click="closeClaimConfirm">取消</button>
            <button class="ok" :loading="claiming" @click="confirmClaim">确认接单</button>
          </view>
        </view>
      </template>

      <template v-if="shareVisible">
        <view class="sheet-mask" @click.self="closeSharePanel" />
        <view class="sheet">
          <view class="sheet-grip" />
          <text class="sheet-h3">分享这个校园任务</text>
          <view class="share-options">
            <!-- #ifdef MP-WEIXIN -->
            <button class="share-option" open-type="share"><text class="share-option-icon friend">友</text><text class="share-option-name">好友</text></button>
            <!-- #endif -->
            <!-- #ifndef MP-WEIXIN -->
            <button class="share-option" @click="shareToFriend"><text class="share-option-icon friend">友</text><text class="share-option-name">分享好友</text></button>
            <!-- #endif -->
            <button class="share-option" @click="shareToTimeline"><text class="share-option-icon timeline">圈</text><text class="share-option-name">朋友圈</text></button>
            <button class="share-option" @click="openPoster"><text class="share-option-icon poster">报</text><text class="share-option-name">生成海报</text></button>
            <button class="share-option" @click="copyTaskLink"><text class="share-option-icon link">链</text><text class="share-option-name">复制链接</text></button>
          </view>
          <text class="share-tip">分享内容将带上任务标题、奖励和任务详情入口。</text>
        </view>
      </template>

      <SharePosterSheet
        :visible="posterVisible"
        template-code="task"
        kicker="TASK POSTER"
        heading="任务分享海报"
        qr-target-type="task"
        :qr-target-id="task?.id || ''"
        :link="taskShareLink()"
        :title="task?.title || '校园任务'"
        :label="categoryLabel(task?.category)"
        :content="task?.description"
        canvas-id="taskPosterCanvas"
        @close="posterVisible = false"
      />
    </template>
    </template>
  </view>
</template>

<script setup lang="ts">
const batchPlatformNames:Record<string,string>={xiaohongshu:'小红书',douyin:'抖音',kuaishou:'快手',wechat_channels:'视频号'}
import { talentArtwork } from '@/utils/talentArtwork'
import TalentArt from '@/components/TalentArt.vue'
import TaskHeader from '@/components/TaskHeader.vue'
import { taskDeadline } from '@/utils/taskDeadline'
import { formatDateTime as formatTime, timestampMs } from '@/utils/dateTime'
import { onHide, onUnload, onLoad, onShareAppMessage, onShareTimeline, onShow } from '@dcloudio/uni-app'
import { enableWechatShare } from '@/platform/wechatJssdk'
import { computed, ref } from 'vue'
import SharePosterSheet from '@/components/SharePosterSheet.vue'
import { ApiError } from '@/api/http'
import { declineTaskInvite, claimTask, getHallTask, reportTask, type HallTask } from '@/api/tasks'
import { taskRewardSummary, taskRewardText } from '@/utils/taskReward'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'
import { primeSubscription, requestSubscription } from '@/utils/wechatSubscription'
import { richTextContent } from '@/utils/richText'
import { openExternalLink } from '@/utils/externalLink'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useModulesStore } from '@/stores/modules'

const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_tasks'))

const auth = useAuthStore()
const task = ref<HallTask | null>(null)
const systemJoin = computed(() => task.value?.participation_mode === 'auto_enroll')
const automatic = computed(() => systemJoin.value || task.value?.participation_mode === 'claim_and_auto_verify')
const loading = ref(true)
const loadError = ref('')
const loadErrorTitle = ref('任务详情加载失败')
const claiming = ref(false)
const claimConfirmVisible = ref(false)
const shareVisible = ref(false)
const posterVisible = ref(false)
const heroImageFallback = ref(false)
const heroImageSrc = computed(() => {
  const configured = task.value?.cover_image_url?.trim()
  return !heroImageFallback.value && configured ? configured : task.value?.category === 'errand' ? '/static/task-v2/station.jpg' : '/static/tasks/hero-task-campus-v09-final.png'
})
const evidenceSummary = computed(() => {
  const required = (task.value?.steps ?? []).filter((step) => step.required)
  return {
    requiredCount: required.length,
    imageCount: required.filter((step) => ['image', 'text_image'].includes(step.input_type)).length,
    textCount: required.filter((step) => ['text', 'text_image'].includes(step.input_type)).length,
    confirmCount: required.filter((step) => ['none', 'link'].includes(step.input_type)).length,
  }
})
let taskId = ''
let fromCircle = false

onLoad(async (options) => {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  fromCircle = options?.from === 'circle'
  taskId = typeof options?.id === 'string' ? options.id : ''
  if (!taskId) { loading.value = false; return }
  await loadTask()
  // 小程序端预取任务进度订阅模板，领取时直接把授权面板拉在点击回调里。
  if (auth.accessToken) void primeSubscription(auth.accessToken, 'task')
  // 公众号内：配置 JSSDK 分享卡片；小程序端与浏览器端该调用会自动跳过。
  void enableWechatShare({ title: taskShareTitle(), link: taskShareLink(), imageUrl: heroImageSrc.value })
  // #ifdef MP-WEIXIN
  uni.showShareMenu({ withShareTicket: true, menus: ['shareAppMessage', 'shareTimeline'] })
  // #endif
})

onShareAppMessage(() => ({
  title: taskShareTitle(),
  path: taskSharePath(),
}))

onShareTimeline(() => ({
  title: taskShareTitle(),
  query: `id=${encodeURIComponent(task.value?.id || taskId)}`,
}))

// 从登录页或培训考核返回时刷新任务数据，避免沿用未登录/未通过考核时的旧领取资格。
let pageShown = false
const previewNow = ref(Date.now())
const deadlineText = computed(() => {
  const end = task.value && taskDeadline(task.value, previewNow.value)
  if (!end) return '以接单结果为准'
  return timestampMs(end) <= previewNow.value ? '已截止，请刷新' : formatTime(end)
})
let deadlineTimer: ReturnType<typeof setInterval> | undefined
function stopDeadlineTimer() {
  clearInterval(deadlineTimer)
}
onHide(stopDeadlineTimer)
onUnload(stopDeadlineTimer)
onShow(() => {
  stopDeadlineTimer()
  previewNow.value = Date.now()
  deadlineTimer = setInterval(() => { previewNow.value = Date.now() }, 10000)
  if (!pageShown) {
    pageShown = true
    return
  }
  if (taskId && auth.isAuthenticated) void loadTask()
})

async function loadTask() {
  loading.value = true
  loadError.value = ''
  loadErrorTitle.value = '任务详情加载失败'
  heroImageFallback.value = false
  try {
    task.value = await getHallTask(taskId, auth.accessToken)
  }
  catch (error) {
    task.value = null
    if (error instanceof ApiError && error.statusCode === 403) {
      loadErrorTitle.value = '不在该任务的派发名单中'
      loadError.value = '该任务仅限指定用户领取，你不在本次派发名单中。如需领取，请联系发布者在后台补派名额。'
    }
    else if (error instanceof ApiError && error.statusCode === 404) {
      // 后端对「已关闭」与「不在派发名单」统一返回 404，文案不能只写已结束。
      loadErrorTitle.value = '任务已结束或不可领取'
      loadError.value = '该任务已关闭、已下架，或仅限指定用户领取。已领取的任务请到「我的任务」中查看并提交。'
    }
    else loadError.value = error instanceof Error ? error.message : '请检查网络后重试。'
  }
  finally { loading.value = false }
}

function onHeroImageError() {
  heroImageFallback.value = true
}

async function declineInvite() {
  if (!task.value || !auth.accessToken || claiming.value) return
  const choice = await uni.showModal({title:'拒绝邀请',content:'拒绝后将无法再领取该任务，名额可由平台补派给其他人。',confirmText:'确认拒绝'})
  if (!choice.confirm || claiming.value) return
  claiming.value = true
  try {
    await declineTaskInvite(auth.accessToken,task.value.id)
    uni.showToast({title:'已拒绝邀请',icon:'none'})
    uni.navigateBack({fail:()=>uni.reLaunch({url:'/pages/tasks/index'})})
  } catch(error) { uni.showToast({title:claimErrorMessage(error),icon:'none'}) }
  finally { claiming.value=false }
}

async function claimCurrentTask() {
  if (!task.value) return
  if (!auth.isAuthenticated) return navigateToLogin()
  // 达人专属任务对非达人不再只报错：直接引导到达人入驻。
  if (task.value.claim_unavailable_reason === 'talent_required') {
    uni.navigateTo({ url: '/pages-talent/apply' })
    return
  }
  if (task.value.claim_unavailable_reason === 'level_required') {
    uni.navigateTo({ url: '/pages-talent/center?tab=level' })
    return
  }
  if (task.value.claim_unavailable_reason === 'training_required') {
    const requirementId = task.value.training?.requirement_id
    uni.navigateTo({ url: requirementId ? `/pages-exam/index?requirement=${requirementId}` : '/pages-exam/index' })
    return
  }
  if (!task.value.can_claim) return
  if(task.value.account_batch?.platform) {
    uni.navigateTo({url:'/pages/task-claim/accounts?task='+task.value.id})
    return
  }
  // 在点击回调内同步拉起任务进度订阅授权，未配置模板时会自动跳过。
  requestSubscription(auth.accessToken, 'task')
  previewNow.value = Date.now()
  claimConfirmVisible.value = true
}

function goTraining() {
  const requirementId = task.value?.training?.requirement_id
  uni.navigateTo({ url: requirementId ? `/pages-exam/index?requirement=${requirementId}` : '/pages-exam/index' })
}

function closeClaimConfirm() {
  if (claiming.value) return
  claimConfirmVisible.value = false
}

function goBack() {
  uni.navigateBack()
}

// 同一页面会话内复用同一幂等键：首次请求若已在服务端成功但响应丢失，重试会命中幂等返回原领取记录而不是报“本周期已领取”
const claimIdempotencyKey = `task-claim-${Date.now()}-${Math.random().toString(36).slice(2)}`

async function confirmClaim() {
  if (!task.value?.can_claim || !auth.accessToken || claiming.value) return
  claimConfirmVisible.value = false
  claiming.value = true
  let claimId: string
  try {
    claimId = (await claimTask(auth.accessToken, task.value.id, claimIdempotencyKey)).id
  } catch (error) {
    claiming.value = false
    await handleClaimError(error)
    return
  }
  claiming.value = false
  // 领取已在服务端成功：后续结果弹窗/跳转异常绝不能再报“领取失败”
  try {
    if (fromCircle && claimId) {
      uni.redirectTo({ url: '/pages/task-claim/index?id=' + encodeURIComponent(claimId) })
      return
    }
    const result = await uni.showModal({ title: '领取成功', content: automatic.value ? '请在截止前完成任务要求，系统将自动核验。' : '任务已加入“我的任务”，请在规定时间内提交完成材料。', confirmText: '查看我的任务', cancelText: '继续浏览' })
    if (result.confirm) {
      uni.setStorageSync('task_mall_open_my_tasks', task.value?.talent_only ? 'talent' : true)
      uni.reLaunch({ url: '/pages/tasks/index' })
    } else {
      await loadTask()
    }
  } catch {
    uni.showToast({ title: '领取成功，已加入我的任务', icon: 'success' })
    await loadTask()
  }
}

async function handleClaimError(error: unknown) {
  if (error instanceof ApiError && error.code === 'LEGAL_DOCUMENT_CONSENT_REQUIRED') {
    const returnUrl = encodeURIComponent(`/pages/task-detail/index?id=${taskId}${fromCircle ? '&from=circle' : ''}`)
    const choice = await uni.showModal({ title: '需要先确认协议', content: '领取任务前请先阅读并确认相关协议。', confirmText: '去确认', cancelText: '取消' }).catch(() => null)
    if (choice?.confirm) uni.navigateTo({ url: `/pages/legal-consent/index?scope=task&returnUrl=${returnUrl}` })
    return
  }
  uni.showToast({ title: claimErrorMessage(error), icon: 'none' })
  await loadTask()
}

function claimErrorMessage(error: unknown) {
  if (error instanceof ApiError && error.code === 'VALIDATION_FAILED') {
    // 422 时把后端真实原因（如“本周期已经领取过”）直接透传，而不是笼统的“请求参数校验失败”
    const errors = error.details?.errors
    if (errors && typeof errors === 'object') {
      for (const value of Object.values(errors)) {
        if (Array.isArray(value) && value.length) return String(value[0])
        if (typeof value === 'string' && value) return value
      }
    }
  }
  return error instanceof Error ? error.message : '领取失败'
}

async function reportCurrentTask() {
  if (!task.value) return
  if (!auth.isAuthenticated) return navigateToLogin()
  const result = await uni.showModal({ title: '举报任务', editable: true, placeholderText: '请描述风险或违规情况' })
  if (!result.confirm || !result.content?.trim()) return
  try { await reportTask(auth.accessToken, task.value.id, 'other', result.content.trim()); uni.showToast({ title: '举报已提交', icon: 'success' }) }
  catch (error) { uni.showToast({ title: error instanceof Error ? error.message : '举报失败', icon: 'none' }) }
}

function primaryRewardText(value: HallTask) { return taskRewardSummary(value.rewards) }
function categoryLabel(value: string) { return ({ onboarding: '新手', daily: '日常', community: '社区', commerce: '商城', research: '调研', campaign: '活动', errand: '跑腿', study: '学习', skill: '技能', lost_found: '失物招领', teamup: '组队' } as Record<string, string>)[value] || '其他' }
function taskTypeLabel(value: string) { return ({ one_time: '单次任务', daily: '每日任务', weekly: '每周任务', repeatable: '可重复任务' } as Record<string, string>)[value] || '常规任务' }
function durationText(value: number | null) { if (value === null) return '暂无'; if (value < 60) return `${value} 分钟`; return `${(value / 60).toFixed(value % 60 === 0 ? 0 : 1)} 小时` }
function passRateText(value: number | null) { return value == null ? '暂无' : `${value}%` }
function reasonText(reason: string | null) { return ({ not_started: '尚未开始', ended: '已结束', quota_exhausted: '名额已满', ineligible: '系统自动加入', login_required: '登录后接单', account_disabled: '账号已停用', phone_unverified: '请先验证手机', blacklisted: '已被限制领取', talent_required: '达人专属', level_required: '等级不足', training_required: '需先完成培训考核', already_claimed_cycle: '本周期已领取', cycle_quota_exhausted: '本周期名额已满' } as Record<string, string>)[reason || ''] || '暂不可领取' }
function ruleText(rule: string | Record<string, unknown>, index: number) { if (typeof rule === 'string') return `${index + 1}. ${rule}`; return `${index + 1}. ${String(rule.title || rule.description || JSON.stringify(rule))}` }
function stepInputText(value: string) { return ({ none: '按说明完成，无需单独填写', text: '需要填写文字结果', image: '需要上传截图凭证', text_image: '需要填写文字并上传截图', link: '需要访问或复制指定链接' } as Record<string, string>)[value] || '' }
function copyStepValue(value: string) { uni.setClipboardData({ data: value, success: () => uni.showToast({ title: '已复制', icon: 'success' }) }) }
function openStepLink(value: string) { void openExternalLink(value) }
function previewStepImage(value: string) { uni.previewImage({ urls: [value], current: value }) }

function taskDescriptionContent(value?: string | null) {
  return richTextContent(value).replace(/<(p|div|section|blockquote)([^>]*)>/gi, (_match, tag: string, attrs: string) => {
    const cleanAttrs = attrs.replace(/\sstyle=(["']).*?\1/gi, '')
    return `<${tag}${cleanAttrs} style="margin:0;padding:0;border:0;border-radius:0;background:transparent;box-shadow:none">`
  })
}

function taskSharePath() { return `/pages/task-detail/index?id=${task.value?.id || taskId}` }
function taskShareTitle() { return task.value ? `${task.value.title}｜完成可得 ${primaryRewardText(task.value)}` : '校园任务分享' }
function taskShareLink() {
  const configured = String(import.meta.env.VITE_H5_PUBLIC_URL || '').replace(/\/$/, '')
  if (configured) return `${configured}/#${taskSharePath()}`
  // #ifdef H5
  return `${window.location.origin}${window.location.pathname}#${taskSharePath()}`
  // #endif
  // #ifndef H5
  return taskSharePath()
  // #endif
}

function openSharePanel() { shareVisible.value = true }
function closeSharePanel() { shareVisible.value = false }

async function shareToFriend() {
  closeSharePanel()
  // #ifdef H5
  if (typeof navigator.share === 'function') {
    try {
      await navigator.share({ title: taskShareTitle(), text: taskShareTitle(), url: taskShareLink() })
      return
    } catch (error) {
      if (isShareAbort(error)) return
    }
  }
  // #endif
  copyTaskLink()
}

async function shareToTimeline() {
  closeSharePanel()
  // #ifdef MP-WEIXIN
  await uni.showModal({ title: '分享到朋友圈', content: '请点击右上角“…”并选择“分享到朋友圈”。分享卡片将自动带上任务标题和入口。', showCancel: false, confirmText: '我知道了' })
  return void 0
  // #endif
  // #ifdef H5
  if (typeof navigator.share === 'function') {
    try {
      await navigator.share({ title: taskShareTitle(), text: `推荐一个校园任务：${taskShareTitle()}`, url: taskShareLink() })
      return
    } catch (error) {
      if (isShareAbort(error)) return
    }
  }
  // #endif
  uni.setClipboardData({
    data: `${taskShareTitle()}\n${taskShareLink()}`,
    success: () => uni.showModal({ title: '分享文案已复制', content: '当前环境不能直接唤起朋友圈，请粘贴文案和链接后发布；也可以生成海报分享。', showCancel: false, confirmText: '好的' }),
  })
}

function isShareAbort(error: unknown) { return Boolean(error && typeof error === 'object' && 'name' in error && error.name === 'AbortError') }

function copyTaskLink() {
  if (!task.value) return
  closeSharePanel()
  uni.setClipboardData({ data: taskShareLink(), success: () => uni.showToast({ title: '任务链接已复制', icon: 'success' }) })
}

function openPoster() { closeSharePanel(); posterVisible.value = true }

function closePoster() { posterVisible.value = false }
</script>

<style scoped>
/* v13 任务详情 */
.page{min-height:100vh;padding:0 24rpx calc(140rpx + env(safe-area-inset-bottom));box-sizing:border-box;background:var(--tm-theme-canvas)}
.state-text{padding:180rpx 0;text-align:center;color:var(--tm-theme-ink-2)}
.detail-hero{position:relative;height:480rpx;margin:0 -24rpx;border-radius:0 0 32rpx 32rpx;overflow:hidden}
.detail-hero-img{width:100%;height:100%}
.hero-nav{position:absolute;top:calc(env(safe-area-inset-top) + 12rpx);left:0;right:0;display:flex;align-items:center;justify-content:space-between;padding:0 24rpx;z-index:2}
.hero-nav-btn{width:68rpx;height:68rpx;display:flex;align-items:center;justify-content:center;border-radius:50%;background:rgba(0,0,0,.35);color:#fff;font-size:32rpx;font-weight:300;line-height:1}
.detail-title-card{position:relative;z-index:2;margin:-32rpx 16rpx 0;padding:28rpx 26rpx;border-radius:32rpx;background:#fff;box-shadow:0 2rpx 4rpx rgba(23,72,48,.03),0 12rpx 40rpx rgba(23,72,48,.05)}
.detail-h1{display:block;font-size:36rpx;font-weight:800;color:var(--tm-theme-ink);line-height:1.45}
.tags{display:flex;flex-wrap:wrap;gap:8rpx;margin-top:18rpx}
.tag{display:inline-flex;align-items:center;height:36rpx;padding:0 12rpx;border-radius:10rpx;font-size:20rpx;font-weight:500;background:var(--tm-theme-soft);color:var(--tm-theme-ink-2)}
.tag-red{background:#fff0ef;color:var(--tm-theme-coral)}
.tag-orange{background:var(--tm-reward-100);color:var(--tm-reward-600)}
.reward-detail-head{display:flex;align-items:center;justify-content:space-between}
.reward-detail-title{font-size:30rpx;font-weight:800;color:#14241e}
.reward-detail-count{font-size:23rpx;color:#7b8b84}
.reward-detail-row{display:flex;align-items:center;justify-content:space-between;padding:18rpx 0;border-top:1rpx solid #eef2ef}
.reward-detail-head + .reward-detail-row{margin-top:14rpx}
.reward-detail-name{font-size:25rpx;color:#5f6f68}
.reward-detail-value{font-size:26rpx;font-weight:800;color:#08a152}
.tag-green{background:var(--tm-theme-brand-soft);color:var(--tm-theme-brand-deep)}
.tag-talent{background:#F3E8FF;color:#7E22CE;font-weight:700}
.tag-platform{background:linear-gradient(135deg,#4C8DFF,#2F6BDE);color:#fff}
.tag-campus{background:var(--tm-theme-brand-soft);color:var(--tm-theme-brand-deep)}
.price-row{display:flex;align-items:baseline;gap:16rpx;margin-top:18rpx}
.big{font-size:52rpx;font-weight:800;color:var(--tm-theme-coral);line-height:1}
.people{font-size:22rpx;color:var(--tm-theme-ink-3)}
.sp{flex:1}
.card{margin-top:20rpx;padding:12rpx 26rpx;border-radius:32rpx;background:#fff;box-shadow:0 2rpx 4rpx rgba(23,72,48,.03),0 12rpx 40rpx rgba(23,72,48,.05)}
.info-row{display:flex;align-items:center;gap:16rpx;padding:18rpx 0;font-size:26rpx;color:var(--tm-theme-ink-2);border-bottom:2rpx solid var(--tm-theme-line)}
.info-row:last-child{border-bottom:0}
.info-ic{font-size:26rpx;color:var(--tm-theme-brand);flex:none}
.info-row .v{font-size:24rpx;color:var(--tm-theme-ink-2)}
.sec-title{display:flex;align-items:center;justify-content:space-between;padding:22rpx 0 18rpx}
.sec-h2{font-size:30rpx;font-weight:700;color:var(--tm-theme-ink)}
.sec-h2::before{content:'';display:inline-block;width:8rpx;height:28rpx;border-radius:4rpx;background:linear-gradient(135deg,var(--tm-pine-500),var(--tm-theme-brand-deep));margin-right:14rpx;vertical-align:middle}
.sec-more{font-size:22rpx;color:var(--tm-theme-ink-3)}
.desc{padding:4rpx 0 18rpx;font-size:28rpx;line-height:1.75;color:var(--tm-theme-ink-2)}
.tag-row{display:flex;gap:10rpx;flex-wrap:wrap;margin-top:16rpx}
.step-row{display:flex;gap:28rpx;padding:22rpx 0;border-bottom:2rpx solid var(--tm-theme-line)}
.step-row:last-child{padding-bottom:0;border-bottom:0}
.step-index{display:flex;align-items:center;justify-content:center;width:48rpx;height:48rpx;flex:none;border-radius:16rpx;background:linear-gradient(135deg,var(--tm-pine-500),var(--tm-theme-brand-deep));color:#fff;font-size:24rpx;font-weight:700}
.step-main{min-width:0;flex:1}
.step-title-row{display:flex;align-items:center;gap:12rpx}
.step-title{font-size:28rpx;font-weight:700;color:var(--tm-theme-ink)}
.required-badge{padding:4rpx 10rpx;border-radius:8rpx;background:#fff0ef;color:var(--tm-theme-coral);font-size:20rpx}
.step-description{display:block;margin-top:10rpx;color:var(--tm-theme-ink-2);font-size:24rpx;line-height:1.55}
.step-guide-video{display:block;width:100%;height:360rpx;margin-top:14rpx;border-radius:16rpx;background:#111}
.step-input-tip{display:inline-block;margin-top:10rpx;padding:5rpx 12rpx;border-radius:999rpx;background:var(--tm-theme-brand-soft);color:var(--tm-theme-brand-deep);font-size:22rpx}
.step-actions{display:flex;gap:16rpx;margin-top:14rpx}
.step-action{height:58rpx;margin:0;padding:0 24rpx;border:0;border-radius:16rpx;background:linear-gradient(135deg,var(--tm-pine-500),var(--tm-theme-brand-deep));color:#fff;font-size:24rpx;line-height:58rpx}
.step-action.secondary{border:2rpx solid var(--tm-theme-brand);background:#fff;color:var(--tm-theme-brand-deep)}
.step-action::after{border:0}
.rule-row{display:flex;align-items:center;justify-content:space-between;gap:24rpx;padding:18rpx 0;border-bottom:2rpx solid var(--tm-theme-line)}
.rule-row:last-child{padding-bottom:0;border-bottom:0}
.rule-label{color:var(--tm-theme-ink-2);font-size:26rpx}
.rule-value{text-align:right;font-size:26rpx;font-weight:600;color:var(--tm-theme-ink-2)}
.rules-list{margin-top:10rpx;padding:12rpx 16rpx;border-radius:16rpx;background:var(--tm-theme-soft)}
.rule-copy{display:block;margin-top:6rpx;color:var(--tm-theme-ink-2);font-size:26rpx;line-height:1.5}
.rule-copy:first-child{margin-top:0}
.publisher{display:flex;align-items:center;gap:20rpx;padding:18rpx 0}
.av{width:84rpx;height:84rpx;border-radius:50%;background:linear-gradient(135deg,var(--tm-pine-500),var(--tm-theme-brand-deep));display:flex;align-items:center;justify-content:center;color:#fff;font-size:34rpx;font-weight:700;flex:none}
.publisher-main{min-width:0;flex:1}
.locked-av{background:var(--tm-theme-soft);color:var(--tm-theme-ink-3);font-size:26rpx}
.locked-material{padding:20rpx;border-radius:16rpx;background:var(--tm-theme-soft);border:1rpx dashed var(--tm-theme-line)}
.locked-title{display:block;font-size:25rpx;font-weight:700;color:var(--tm-theme-ink-2)}
.locked-copy{display:block;margin-top:8rpx;font-size:22rpx;line-height:1.6;color:var(--tm-theme-ink-3)}
.training-card{border:2rpx solid #FFE0B2;background:#FFF8EC}
.training-copy{display:block;margin-top:10rpx;font-size:25rpx;line-height:1.7;color:#8A5B00}
.training-meta{display:flex;align-items:center;gap:12rpx;margin-top:12rpx;font-size:23rpx;color:#8A5B00}
.training-meta-label{flex:0 0 auto;padding:2rpx 12rpx;border-radius:8rpx;background:rgba(255,167,38,.14);font-size:21rpx;color:#B26A00}
.training-meta-value{flex:1;min-width:0;word-break:break-all}
.training-btn{height:64rpx;margin:18rpx 0 8rpx;border:0;border-radius:16rpx;background:linear-gradient(135deg,var(--tm-pine-500),var(--tm-theme-brand-deep));color:#fff;font-size:26rpx;line-height:64rpx}
.training-btn::after{border:0}
.nm{display:flex;align-items:center;gap:10rpx;font-size:28rpx;font-weight:700;color:var(--tm-theme-ink)}
.sub{font-size:22rpx;color:var(--tm-theme-ink-3);margin-top:4rpx}
.report-link{display:block;padding:28rpx 0;text-align:center;color:var(--tm-theme-ink-2);font-size:26rpx}
.bottom-space{height:20rpx}
.action-bar{position:fixed;left:0;right:0;bottom:0;display:flex;align-items:center;padding:16rpx 24rpx calc(16rpx + env(safe-area-inset-bottom));gap:12rpx;background:#fff;border-top:2rpx solid var(--tm-theme-line);z-index:50}
.ab-ic{width:96rpx;display:flex;flex-direction:column;align-items:center;gap:4rpx;font-size:20rpx;color:var(--tm-theme-ink-2)}
.ab-ic-glyph{font-size:32rpx;line-height:1}
.ab-main{flex:1;height:84rpx;border-radius:42rpx;background:linear-gradient(135deg,var(--tm-pine-500),var(--tm-theme-brand-deep));color:#fff;font-size:30rpx;font-weight:700;display:flex;align-items:center;justify-content:center;box-shadow:0 12rpx 28rpx rgba(11,122,77,.3);margin:0;border:0;line-height:84rpx}
.ab-main::after{border:0}
.ab-main[disabled]{box-shadow:none;opacity:.5}
.sheet-mask{position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:80}
.sheet{position:fixed;left:0;right:0;bottom:0;z-index:90;padding:12rpx 32rpx calc(24rpx + env(safe-area-inset-bottom));background:#fff;border-radius:40rpx 40rpx 0 0}
.sheet-grip{width:72rpx;height:8rpx;border-radius:4rpx;background:var(--tm-theme-line);margin:16rpx auto 28rpx}
.sheet-h3{display:block;font-size:34rpx;font-weight:800;text-align:center;color:var(--tm-theme-ink)}
.task-sum{display:flex;gap:22rpx;background:var(--tm-theme-soft);border-radius:24rpx;padding:22rpx;margin-top:28rpx}
.task-sum-icon{width:116rpx;height:116rpx;border-radius:24rpx;background:linear-gradient(135deg,var(--tm-pine-500),var(--tm-theme-brand-deep));display:flex;align-items:center;justify-content:center;color:#fff;font-size:40rpx;font-weight:700;flex:none}
.task-sum-main{min-width:0;flex:1}
.task-sum-title{display:block;font-size:26rpx;font-weight:700;color:var(--tm-theme-ink);line-height:1.4}
.task-sum-sub{display:block;font-size:22rpx;color:var(--tm-theme-ink-2);margin-top:8rpx}
.pts{margin-left:auto;font-size:36rpx;font-weight:800;color:var(--tm-theme-coral);white-space:nowrap;flex:none}
.notice-list{margin-top:24rpx}
.notice-li{display:flex;gap:16rpx;font-size:24rpx;color:var(--tm-theme-ink-2);line-height:1.6;padding:6rpx 0}
.notice-check{color:var(--tm-theme-brand);flex:none;margin-top:2rpx}
.sheet-btns{display:flex;gap:20rpx;margin-top:28rpx}
.sheet-btns button{flex:1;height:88rpx;border-radius:44rpx;font-size:30rpx;font-weight:700;margin:0;border:0;line-height:88rpx}
.sheet-btns .cancel{background:var(--tm-theme-soft);color:var(--tm-theme-ink-2)}
.sheet-btns .ok{background:linear-gradient(135deg,var(--tm-pine-500),var(--tm-theme-brand-deep));color:#fff;box-shadow:0 12rpx 28rpx rgba(11,122,77,.3)}
.sheet-btns button::after{border:0}
.share-options{display:grid;grid-template-columns:repeat(4,1fr);gap:16rpx;margin-top:32rpx}
.share-option{display:flex;flex-direction:column;align-items:center;gap:12rpx;margin:0;padding:0;border:0;background:transparent;color:var(--tm-theme-ink-2);font-size:24rpx;line-height:1.25}
.share-option-icon{display:flex;align-items:center;justify-content:center;width:96rpx;height:96rpx;border-radius:32rpx;color:#fff;font-size:28rpx;font-weight:700;box-shadow:0 10rpx 22rpx rgba(24,88,130,.15)}
.share-option-icon.friend{background:linear-gradient(145deg,#14b769,#36d39b)}
.share-option-icon.timeline{background:linear-gradient(145deg,#1a77dc,#25b8d1)}
.share-option-icon.poster{background:linear-gradient(145deg,#f3a229,#ffcb4c)}
.share-option-icon.link{background:linear-gradient(145deg,#7658d8,#a284f4)}
.share-option-name{font-weight:700}
.share-tip{display:block;margin-top:28rpx;padding:18rpx 20rpx;border-radius:18rpx;background:var(--tm-theme-soft);color:var(--tm-theme-ink-2);font-size:22rpx;line-height:1.5}
.poster-mask{position:fixed;z-index:90;inset:0;display:flex;align-items:center;justify-content:center;padding:28rpx;background:rgba(0,0,0,.45)}
.poster-sheet{width:100%;max-width:720rpx;padding:30rpx 28rpx 28rpx;box-sizing:border-box;border-radius:34rpx;background:#fff}
.poster-head{display:flex;align-items:center;justify-content:space-between}
.poster-kicker,.poster-title{display:block}
.poster-kicker{color:var(--tm-theme-brand-deep);font-size:24rpx;font-weight:700;letter-spacing:2rpx}
.poster-title{margin-top:5rpx;color:var(--tm-theme-ink);font-size:36rpx;font-weight:800}
.poster-close{width:62rpx;height:62rpx;margin:0;padding:0;border:0;border-radius:50%;background:var(--tm-theme-soft);color:var(--tm-theme-ink-2);font-size:28rpx;line-height:60rpx}
.poster-close::after{border:0}
.poster-preview{position:relative;margin:24rpx auto 0;overflow:hidden;border-radius:24rpx;background:var(--tm-theme-soft)}
.poster-canvas{display:block}
.poster-loading{position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:18rpx;background:rgba(247,249,248,.94);color:var(--tm-theme-ink-2);font-size:26rpx}
.poster-loading-dot{width:42rpx;height:42rpx;border:6rpx solid var(--tm-theme-line);border-top-color:var(--tm-theme-brand);border-radius:50%;animation:poster-spin .8s linear infinite}
.poster-tip{display:block;margin-top:20rpx;color:var(--tm-theme-ink-2);font-size:24rpx}
.poster-actions{display:grid;grid-template-columns:1fr 1.35fr;gap:16rpx;margin-top:20rpx}
.poster-copy,.poster-save{height:76rpx;margin:0;border:0;border-radius:20rpx;font-size:26rpx;font-weight:700;line-height:76rpx}
.poster-copy{background:var(--tm-theme-soft);color:var(--tm-theme-ink-2)}
.poster-save{background:linear-gradient(135deg,var(--tm-pine-500),var(--tm-theme-brand-deep));color:#fff}
.poster-save[disabled]{background:var(--tm-theme-line);color:#fff}
@keyframes poster-spin{to{transform:rotate(360deg)}}
.state-error{display:flex;align-items:center;flex-direction:column;margin:120rpx 12rpx 0;padding:42rpx 28rpx;border-radius:28rpx;background:#fff;box-shadow:0 14rpx 30rpx rgba(23,72,48,.08);text-align:center}
.state-error-icon{display:flex;width:64rpx;height:64rpx;align-items:center;justify-content:center;border-radius:22rpx;background:#fff0ef;color:var(--tm-theme-coral);font-size:28rpx;font-weight:900}
.state-error-title{margin-top:18rpx;color:var(--tm-theme-ink);font-size:30rpx;font-weight:900}
.state-error-copy{margin-top:8rpx;color:var(--tm-theme-ink-2);font-size:24rpx;line-height:1.5}
.state-error-action{height:62rpx;margin-top:24rpx;padding:0 28rpx;border-radius:999rpx;background:var(--tm-theme-soft);color:var(--tm-theme-ink-2);font-size:26rpx;font-weight:700;line-height:60rpx}
.state-error-action::after{border:0}
.detail-loading{padding-top:24rpx}
.detail-skeleton{border-radius:28rpx;background:linear-gradient(100deg,#e7efe9 30%,#f7fbf7 45%,#e7efe9 60%);background-size:220% 100%;animation:detail-skeleton-shimmer 1.25s ease-in-out infinite}
.detail-skeleton-hero{height:480rpx}
.detail-skeleton-card{height:230rpx;margin-top:20rpx}
.detail-skeleton-card.short{height:150rpx}
@keyframes detail-skeleton-shimmer{0%{background-position:100% 0}100%{background-position:-100% 0}}
.rich-content{display:block;width:100%;margin-top:16rpx!important;padding:0!important;border:0!important;border-radius:0!important;background:transparent!important;box-shadow:none!important;overflow:visible;color:var(--tm-theme-ink-2);font-size:28rpx;line-height:1.75}
@media screen and (min-width:768px){.page{width:750rpx;margin:0 auto}.action-bar{left:50%;width:750rpx;box-sizing:border-box;transform:translateX(-50%)}.sheet{width:750rpx;margin:0 auto;left:50%;transform:translateX(-50%);border-radius:40rpx 40rpx 0 0}}
.page.task-theme{background:linear-gradient(#e4f5e9,#f7fbf5);padding-inline:22rpx}
.task-header,.detail-hero{margin:0 -22rpx}
.detail-hero{height:365rpx;border-radius:0}
.detail-title-card,.card{margin-inline:0;border-radius:32rpx;background:linear-gradient(115deg,#fff,#fffdfa);box-shadow:0 10rpx 26rpx #3054310b}
.detail-title-card{margin-top:-28rpx;padding:26rpx 28rpx}
.detail-h1{font-size:38rpx;font-weight:850;line-height:1.4}
.price-row .big,.task-sum .pts{color:#ff5428;font-size:38rpx;font-weight:850}
.info-row{padding:14rpx 0}
.card .sec-h2{font-size:32rpx;font-weight:800}
.step-row{gap:20rpx}
.input-guide{display:flex;align-items:center;gap:25rpx;padding:12rpx 24rpx;background:#edf8f1;border-radius:22rpx;color:#007443;font-size:25rpx;margin:16rpx 0}
.input-guide image{width:125rpx;height:99rpx;flex:none;mix-blend-mode:multiply}
.confirm-sheet{max-height:88vh;overflow:auto;box-sizing:border-box;background:linear-gradient(#effbf3,#fff 40%)}
.confirm-art{display:block;width:100%;height:218rpx;mix-blend-mode:multiply;mask-image:linear-gradient(transparent,black 12%,black 90%,transparent)}
.confirm-sheet .sheet-h3{font-size:39rpx;font-weight:850;margin:10rpx 0 24rpx}
.confirm-sheet .task-sum{background:#eaf9ef}
.confirm-sheet .task-sum-icon{width:64rpx;height:64rpx;mix-blend-mode:multiply}
.confirm-sheet .ok,.action-bar .ab-main{background:linear-gradient(110deg,#00d576,#00aa50);border-radius:70rpx}
.confirm-sheet .cancel{border:2rpx solid #b1bdb9;background:white;border-radius:70rpx}

.page.task-theme.talent-detail { background: #eaf2ff; padding-inline: 0; --tm-theme-brand: #1767fa; --tm-theme-brand-deep: #145edf; }
.talent-detail .task-header { margin: 0; background: linear-gradient(135deg, #d6e8ff, #eef5ff 68%, #f8fbff); }
.talent-detail .input-guide { background: #edf3ff; color: #245dbd; }
.talent-detail .sec-h2::before { background: #1767fa; }
.talent-detail .card { background: #fcfdff; margin: 16rpx 20rpx; padding: 24rpx; border-radius: 24rpx; box-shadow: 0 6rpx 16rpx #23468810; }
.talent-detail .step-index, .talent-detail .ab-main:not([disabled]) { background: #1767fa; color: white; }
.talent-detail .tag-talent { color: #155fe5; background: #e4eeff; }


.talent-summary { display: flex; gap: 16rpx; align-items: flex-start; padding: 28rpx 24rpx; margin: 18rpx 20rpx 0; background: #fcfdff; border-radius: 24rpx; box-shadow: 0 6rpx 16rpx #23468810; }
.lead-art { width: 134rpx; height: 132rpx; flex: none; }
.summary-copy { min-width: 0; flex: 1; overflow-wrap: anywhere; }
.summary-eyebrow { display: flex; align-items: center; gap: 10rpx; margin-bottom: 8rpx; }
.summary-cat { padding: 4rpx 12rpx; border-radius: 12rpx; background: #e9f1ff; color: #4c6a9a; font-size: 20rpx; }
.summary-name { font-size: 35rpx; color: #0b1328; font-weight: 800; line-height: 1.35; }
.summary-meta { margin-top: 9rpx; font-size: 22rpx; color: #475874; }
.bonus { flex: none; background: #fff0c4; color: #92470d; font-size: 24rpx; font-weight: 700; padding: 7rpx 14rpx; border-radius: 24rpx; max-width: 168rpx; }
.talent-cover { position: relative; height: 300rpx; margin: 16rpx 20rpx 0; border-radius: 24rpx; overflow: hidden; background: #dce8f8; }
.talent-cover-img { width: 100%; height: 100%; }
.talent-cover-tag { position: absolute; left: 16rpx; top: 16rpx; padding: 6rpx 14rpx; border-radius: 20rpx; background: rgba(11, 20, 40, 0.56); color: #fff; font-size: 20rpx; letter-spacing: 1rpx; }
.section-art { width: 84rpx; height: 88rpx; margin-right: 12rpx; mix-blend-mode: multiply; }
.talent-detail .sec-title .section-art + .sec-h2::before { display: none; }
.talent-detail .card .sec-h2 { font-size: 34rpx; color: #0a1429; }


.talent-detail .sec-title { padding: 0 0 14rpx; }
.talent-detail .sec-title .sec-h2 { flex: 1; }
.talent-detail .step-index { border-radius: 50%; width: 40rpx; height: 40rpx; }
.talent-detail .step-row { padding: 16rpx 0; }
.talent-detail .input-guide image { width: 64rpx; height: 54rpx; }
.talent-detail .input-guide { padding: 8rpx 16rpx; gap: 12rpx; }
.talent-detail .info-row { font-size: 25rpx; }


.confirm-sheet .confirm-task { display:block; font-size:27rpx; text-align:center; color:#41564a; overflow-wrap:anywhere; }
.confirm-sheet .task-sum { align-items:center; gap:12rpx; flex-wrap:wrap; justify-content:center; border-radius:28rpx; }
.confirm-sheet .task-sum .pts { font-size:36rpx; overflow-wrap:anywhere; }
.time-limit { font-size:26rpx; color:#1b4431; font-weight:700; margin-left:auto; }
.claim-notes { margin-top:24rpx; font-size:24rpx; color:#56655d; line-height:1.65; }
.steps-card .step-index { border-radius:50%; }
.steps-card .step-row { position:relative; }
.steps-card .step-row:not(:last-child)::before { content:''; position:absolute; left:23rpx; top:76rpx; bottom:0; border-left:2rpx dashed #92dbae; }

</style>
<style scoped>
.batch-condition{background:#edfaf2;color:#18543a;margin:24rpx;padding:26rpx;border-radius:24rpx;line-height:1.75;font-size:26rpx}
.batch-condition text{display:block;font-size:31rpx;font-weight:700}
.batch-condition{margin-bottom:54rpx}
</style>

<style scoped>
.page .batch-condition{background:white;margin:28rpx;padding:30rpx;border-radius:28rpx;box-shadow:0 4rpx 0 #112d1910}.page .batch-condition text:first-child{font-size:34rpx;color:#122d1e;font-weight:700}
</style>
