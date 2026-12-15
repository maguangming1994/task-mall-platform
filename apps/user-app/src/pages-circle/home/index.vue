<template>
  <CheckinPreview v-if="showPreview" />
  <view v-else class="circle-theme pilot">
    <image class="pilot-sky" src="../static/pilot/sky.jpg" mode="scaleToFill" />
    <view class="pilot-nav">
      <view class="pilot-pill" @click="backToCampus">‹　校园版</view>
      <view class="bell" @click="openMessages"><CircleIcon class="bell-img" name="bell-ink" /></view>
      <view v-if="home?.can_manage" class="pilot-pill" @click="go('/pages-circle/mine/index')">圈子管理</view>
    </view>
    <text class="pilot-title">{{ circleStore.circle?.name }}</text>
    <text class="role">{{ circleStore.roleLabel }}</text>
    <view class="people" @click="openMembers">
      <text v-for="m in home?.member_preview?.slice(0,6)" :key="m.user_id || m.nickname" class="face">{{ m.nickname.slice(0,1) }}</text>
      <text>　{{ circleStore.circle?.member_count || 0 }} 位成员 ›</text>
    </view>
    <view v-if="loading" class="skeleton">
      <view class="tm-skeleton skel-block" />
      <view class="tm-skeleton skel-block tall" />
    </view>

    <template v-else-if="home">
      <view v-if="customActive && customPage" class="custom-deco">
        <DecorationRenderer :page="customPage" :link-overrides="circleLinkOverrides" context="circle" />
      </view>
      <template v-else>
      <view v-if="home.my_membership?.muted_until" class="muted">
        <view class="muted-head">
          <text class="muted-label">你已被圈管理员禁言</text>
          <text class="muted-until">{{ home.my_membership.muted_until.slice(0, 16) }} 后恢复</text>
        </view>
        <text class="muted-note">禁言期间无法发布动态与评论{{ home.my_membership.mute_reason ? ` · 原因：${home.my_membership.mute_reason}` : '' }}</text>
      </view>

      <view v-if="home.circle.announcement" class="announce" @click="openAnnouncements">
        <view class="announce-head">
          <CircleIcon class="announce-icon" name="megaphone-amber" />
          <text class="announce-label">圈公告</text>
          <text v-if="home.announcement_unread" class="announce-new">新</text>
        </view>
        <text class="announce-text">{{ home.circle.announcement }}</text>
      </view>

      <view class="quick">
        <view class="quick-item" @click="go('/pages-circle/posts/index')">
          <image class="art" src="../static/pilot/icon0.png" />
          <text class="quick-name">动态</text>
        </view>
        <view class="quick-item" @click="go('/pages-circle/tasks/index')">
          <image class="art" src="../static/pilot/icon1.png" />
          <text class="quick-name">任务</text>
        </view>
        <view class="quick-item" @click="go('/pages-circle/courses/index')">
          <image class="art" src="../static/pilot/icon2.png" />
          <text class="quick-name">课程</text>
        </view>
        <view class="quick-item" @click="go('/pages-circle/materials/index')">
          <image class="art" src="../static/pilot/icon3.png" />
          <text class="quick-name">资料</text>
        </view>
        <view class="quick-item" @click="go('/pages-exam/index')">
          <image class="art" src="../static/pilot/icon4.png" />
          <text class="quick-name">考试</text>
        </view>
      </view>
      <view class="section">
        <view class="section-head">
          <text class="section-title">圈内任务</text>
          <text class="section-more" @click="go('/pages-circle/tasks/index')">全部 ›</text>
        </view>
        <view v-if="home.recent_tasks?.length" class="task-list">
          <view v-for="task in home.recent_tasks" :key="task.id" class="task-item" @click="openTask(task.id)">
            <view class="task-icon">
              <image class="art" src="../static/pilot/icon5.png" />
            </view>
            <text class="task-title">{{ task.title || '圈子任务' }}</text>
            <text class="task-reward">{{ rewardText(task) }}</text>
            <text class="task-chev">去查看</text>
          </view>
        </view>
        <view v-else class="empty">暂时没有圈内任务。</view>
      </view>
      <view class="section">
        <view class="section-head">
          <text class="section-title">最新动态</text>
          <text class="section-more" @click="go('/pages-circle/posts/index')">全部 ›</text>
        </view>
        <view v-if="home.recent_posts?.length" class="post-list">
          <view v-for="post in home.recent_posts" :key="post.id" class="post-item" @click="openPost(post.id)">
            <view class="author"><text class="face">{{ post.author.nickname.slice(0,1) }}</text>{{ post.author.nickname }}</view>
            <view class="post-title-row">
              <text class="post-title">{{ post.title }}</text>
              <text v-if="post.is_pinned" class="badge pin">置顶</text>
              <text v-else-if="post.is_featured" class="badge feature">精华</text>
            </view>
            <text class="post-content">{{ post.content }}</text>
            <view class="post-meta-row">

              <view class="post-meta act" :class="{ liked: post.liked_by_me }" @click.stop="togglePostLike(post)">
                <CircleIcon class="meta-icon" name="heart-coral" />
                <text>{{ post.liked_by_me ? '已赞' : '赞' }} {{ post.like_count }}</text>
              </view>
              <view class="post-meta act" @click.stop="openPost(post.id)">
                <CircleIcon class="meta-icon" name="comment-muted" />
                <text>评论 {{ post.comment_count }}</text>
              </view>
            </view>
          </view>
        </view>
        <view v-else class="empty">圈内还没有动态，稍后再来看看。</view>
      </view>

      <view class="stats">
        <view class="stat-cell">
          <text class="stat-value em">{{ home.stats?.member_count ?? 0 }}</text>
          <text class="stat-label">圈成员</text>
        </view>
        <view class="stat-cell">
          <text class="stat-value">{{ home.stats?.post_count ?? 0 }}</text>
          <text class="stat-label">圈动态</text>
        </view>
        <view class="stat-cell">
          <text class="stat-value">{{ home.stats?.task_count ?? 0 }}</text>
          <text class="stat-label">圈任务</text>
        </view>
        <view class="stat-cell">
          <text class="stat-value">{{ home.stats?.course_count ?? 0 }}</text>
          <text class="stat-label">圈课程</text>
        </view>
      </view>

      <view v-if="home.member_preview?.length" class="section" @click="openMembers">
        <view class="section-head">
          <text class="section-title">圈成员</text>
          <text class="section-more">详情 ›</text>
        </view>
        <view class="member-preview">
          <view v-for="member in home.member_preview" :key="member.user_id || member.nickname" class="member-chip">
            <text class="member-name">{{ member.nickname }}</text>
            <text v-if="member.role !== 'member'" class="member-role">{{ member.role === 'owner' ? '圈主' : '管理' }}</text>
          </view>
        </view>
      </view>
      </template>
    </template>

    <view v-else class="empty big">
      <text class="empty-title">圈子加载失败</text>
      <text class="empty-note">{{ error || '请检查网络后重试。' }}</text>
      <button class="retry" @click="load">重新加载</button>
    </view>
    <CircleTabBar current="home" />
  </view>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import CheckinPreview from "./CheckinPreview.vue"
import { onLoad, onShow } from '@dcloudio/uni-app'
import CircleTabBar from '@/components/circle/CircleTabBar.vue'
import DecorationRenderer from '@/components/decoration/DecorationRenderer.vue'
import { getCircleHome, likeCirclePost, type CircleHomeResult, type CirclePostItem, type CircleTaskItem } from '@/api/circles'
import { useAuthStore } from '@/stores/auth'
import { useCircleStore } from '@/stores/circle'
import { useCircleDecorationStore } from '@/stores/circleDecoration'
import { ensureCircleEntry } from '@/utils/circleGuard'
import { isDecorationSectionVisible } from '@/utils/decorationVisibility'
import CircleIcon from '@/components/circle/CircleIcon.vue'

const auth = useAuthStore()
const circleStore = useCircleStore()
const decorationStore = useCircleDecorationStore()
const loading = ref(true)
const home = ref<CircleHomeResult | null>(null)
const error = ref('')
const likingPostId = ref('')

/** 圈子 DIY：后台启用圈首页装修后整页替换默认布局 */
const customPage = computed(() => {
  const circle = circleStore.circle
  if (!circle || decorationStore.circleId !== circle.id) return null
  return decorationStore.page('home')
})
const customActive = computed(() => Boolean(customPage.value?.sections.some((section) => isDecorationSectionVisible(section))))

const circleLinkOverrides: Record<string, string> = {
  tasks: '/pages-circle/tasks/index',
  community: '/pages-circle/posts/index',
  mall: '/pages-circle/courses/index',
  material: '/pages-circle/materials/index',
}

// The design includes a standalone check-in flow not served by the task API.
const showPreview = ref(false)
onLoad(query => {
  showPreview.value = import.meta.env.DEV && query?.preview === 'checkin'
})
onShow(() => {
  if (showPreview.value) return
  if (!ensureCircleEntry()) return
  void load()
})

async function load() {
  const circle = circleStore.circle
  if (!circle) {
    uni.reLaunch({ url: '/pages-circle/join/index' })
    return
  }
  loading.value = true
  error.value = ''
  void decorationStore.ensure(circle.id, auth.accessToken || null)
  try {
    const result = await getCircleHome(circle.id, auth.accessToken || null)
    if (result.locked) {
      // 已不在圈内（被移出或退出）：回到口令页重新入圈
      circleStore.clear()
      uni.reLaunch({ url: '/pages-circle/join/index' })
      return
    }
    circleStore.updateRole(result.my_role ?? circle.role)
    circleStore.updateMeta({
      name: result.circle.name,
      cover_url: result.circle.cover_url,
      member_count: result.circle.member_count,
    })
    home.value = result
  } catch (err) {
    error.value = err instanceof Error ? err.message : ''
  } finally {
    loading.value = false
  }
}

function rewardText(task: CircleTaskItem) {
  const reward = (task.rewards ?? [])[0] as { type?: string; points?: number; balance_amount?: number } | undefined
  if (!reward) return '任务奖励'
  if (reward.type === 'points') return `+${reward.points ?? 0} 积分`
  if (reward.type === 'wallet_balance') return `+¥${(((reward.balance_amount ?? 0) / 100)).toFixed(2)}`
  return '优惠券奖励'
}

function go(url: string) {
  uni.reLaunch({ url })
}

function openPost(id: string) {
  uni.navigateTo({ url: `/pages/community-detail/index?id=${encodeURIComponent(id)}` })
}

async function togglePostLike(post: CirclePostItem) {
  const circle = circleStore.circle
  if (!circle || !auth.accessToken || likingPostId.value) return
  likingPostId.value = post.id
  try {
    const result = await likeCirclePost(auth.accessToken, circle.id, post.id, post.liked_by_me)
    const target = home.value?.recent_posts?.find((item) => item.id === post.id)
    if (target) {
      target.like_count = result.like_count
      target.liked_by_me = result.liked_by_me
    }
  } catch (err) {
    uni.showToast({ title: err instanceof Error ? err.message : '点赞失败，请稍后重试', icon: 'none' })
  } finally {
    likingPostId.value = ''
  }
}

function openAnnouncements() {
  uni.navigateTo({ url: '/pages-circle/announcements/index' })
}

function openMembers() {
  uni.navigateTo({ url: '/pages-circle/members/index' })
}

function openTask(id: string) {
  uni.navigateTo({ url: `/pages/task-detail/index?id=${encodeURIComponent(id)}` })
}
function openMessages() {
  uni.navigateTo({ url: '/pages/notifications/index?category=circle' })
}

function backToCampus() {
  uni.showModal({
    title: '返回校园版',
    content: '返回后将离开当前圈子入口，可随时凭口令再次进入。',
    confirmText: '返回',
    cancelText: '留在圈子',
    success(result) {
      if (!result.confirm) return
      circleStore.clear()
      uni.reLaunch({ url: '/pages/index/index' })
    },
  })
}
</script>

<style scoped>
@import "../pilot.css";
.skeleton { display: flex; flex-direction: column; gap: 20rpx; }
.custom-deco { padding-bottom: 8rpx; }
.skel-block { height: 150rpx; border-radius: 24rpx; }
.skel-block.tall { height: 360rpx; }

.muted { display: flex; flex-direction: column; gap: 8rpx; margin-bottom: 16rpx; padding: 22rpx 24rpx; border: 1rpx solid #f2c9c9; border-radius: 28rpx; background: #fdeeee; }
.muted-head { display: flex; align-items: center; justify-content: space-between; gap: 10rpx; }
.muted-label { color: #b33131; font-size: 24rpx; font-weight: 700; }
.muted-until { flex: none; color: #b33131; font-size: 20rpx; }
.muted-note { color: #8d4a4a; font-size: 20rpx; line-height: 1.5; }

.announce { position: relative; overflow: hidden; margin-bottom: 16rpx; padding: 22rpx 24rpx 22rpx 28rpx; border: 1rpx solid #f4e5ae; border-radius: 30rpx; background: #fff8df; }
.announce::before { content: ''; position: absolute; top: 22rpx; bottom: 22rpx; left: 0; width: 6rpx; border-radius: 0 6rpx 6rpx 0; background: #f2b233; }
.announce-head { display: flex; align-items: center; gap: 10rpx; }
.announce-icon { width: 26rpx; height: 26rpx; }
.announce-label { color: #9a6a0e; font-size: 20rpx; font-weight: 800; letter-spacing: .04em; }
.announce-new { display: inline-flex; height: 28rpx; padding: 0 10rpx; align-items: center; border-radius: 999rpx; background: #f26b4e; color: #fff; font-size: 16rpx; font-weight: 700; }
.announce-more { margin-left: auto; color: #b08423; font-size: 20rpx; }
.announce-text { display: block; margin-top: 8rpx; color: #7a5a1a; font-size: 22rpx; line-height: 1.55; }

.stats { display: flex; margin-bottom: 16rpx; padding: 22rpx 8rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 34rpx; background: #fff; box-shadow: var(--tm-theme-shadow); }
.stat-cell { position: relative; display: flex; flex: 1; align-items: center; flex-direction: column; gap: 2rpx; }
.stat-cell + .stat-cell::before { content: ''; position: absolute; top: 8rpx; bottom: 8rpx; left: 0; width: 1rpx; background: #edf2ed; }
.stat-value { color: var(--tm-theme-ink); font-size: 36rpx; font-weight: 800; letter-spacing: -.02em; }
.stat-value.em { color: var(--tm-theme-brand); }
.stat-label { color: var(--tm-theme-ink-3); font-size: 18rpx; }

.quick-name { display:block; font-weight:700 }
.section { margin-top: 20rpx; padding: 24rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 34rpx; background: #fff; box-shadow: var(--tm-theme-shadow); }
.section-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 16rpx; }
.section-title { color: var(--tm-theme-ink); font-size: 27rpx; font-weight: 800; letter-spacing: -.01em; }
.section-count { margin-left: 6rpx; color: var(--tm-theme-ink-3); font-size: 20rpx; font-weight: 600; }
.section-more { color: var(--tm-theme-ink-3); font-size: 20rpx; }

.member-preview { display: flex; flex-wrap: wrap; gap: 10rpx; }
.member-chip { display: flex; align-items: center; gap: 8rpx; padding: 6rpx 16rpx 6rpx 6rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 999rpx; background: #fff; }
.member-avatar { display: flex; width: 38rpx; height: 38rpx; align-items: center; justify-content: center; flex: none; border-radius: 50%; background: #eaf7f0; color: #0b7a4d; font-size: 18rpx; font-weight: 700; }
.member-name { color: var(--tm-theme-ink-2); font-size: 20rpx; }
.member-role { display: inline-flex; height: 28rpx; padding: 0 10rpx; align-items: center; border-radius: 999rpx; background: #fff1de; color: #a86912; font-size: 16rpx; font-weight: 700; }

.post-list, .task-list { display: flex; flex-direction: column; gap: 14rpx; }
.post-item { padding: 20rpx 22rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 26rpx; background: #fff; }
.post-title-row { display: flex; align-items: center; gap: 10rpx; }
.post-title { min-width: 0; flex: 1; overflow: hidden; color: var(--tm-theme-ink); font-size: 25rpx; font-weight: 700; text-overflow: ellipsis; white-space: nowrap; }
.badge { flex: none; height: 32rpx; padding: 0 12rpx; border-radius: 999rpx; font-size: 17rpx; font-weight: 700; line-height: 32rpx; }
.badge.pin { background: #fff0df; color: #b76a12; }
.badge.feature { background: #e4f8ef; color: #0b7a4d; }
.post-content { display: -webkit-box; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 2; margin-top: 8rpx; color: var(--tm-theme-ink-2); font-size: 21rpx; line-height: 1.55; }
.post-meta-row { display: flex; align-items: center; gap: 22rpx; margin-top: 12rpx; }
.post-author { color: var(--tm-theme-ink-3); font-size: 19rpx; }
.post-meta { display: inline-flex; align-items: center; gap: 4rpx; color: var(--tm-theme-ink-3); font-size: 19rpx; }
.meta-icon { width: 22rpx; height: 22rpx; }
.post-meta.act.liked { color: #e25b4a; font-weight: 600; }

.task-item { display: flex; align-items: center; gap: 12rpx; padding: 16rpx 20rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 24rpx; background: #fff; }
.task-icon { display: flex; width: 44rpx; height: 44rpx; align-items: center; justify-content: center; flex: none; border-radius: 14rpx; background: #fff6ce; }
.task-img { width: 26rpx; height: 26rpx; }
.task-title { min-width: 0; flex: 1; overflow: hidden; color: var(--tm-theme-ink); font-size: 23rpx; font-weight: 600; text-overflow: ellipsis; white-space: nowrap; }
.task-reward { flex: none; color: #e56a16; font-size: 22rpx; font-weight: 700; }
.task-chev { flex: none; color: #b9c6bd; font-size: 24rpx; }

.empty { padding: 30rpx 0; color: var(--tm-theme-ink-3); font-size: 21rpx; text-align: center; }
.empty.big { margin-top: 40rpx; padding: 60rpx 30rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 34rpx; background: #fff; }
.empty-title { display: block; color: var(--tm-theme-ink); font-size: 28rpx; font-weight: 700; }
.empty-note { display: block; margin-top: 10rpx; }
.retry { height: 84rpx; margin-top: 24rpx; border-radius: 20rpx; background: linear-gradient(135deg, #12a66a, #0b7a4d); color: #fff; font-size: 26rpx; font-weight: 700; line-height: 84rpx; }

.bell { width:46rpx; height:46rpx; margin-left:auto }
.role { background:#397aff; color:white; padding:4rpx 15rpx; font-size:20rpx; border-radius:12rpx }
.people { display:flex; align-items:center; height:92rpx; font-size:23rpx; margin:0 0 10rpx 8rpx }
.face { width:46rpx; line-height:46rpx; text-align:center; background:#ffe3c9; margin-left:-8rpx; border:3rpx solid white; border-radius:50%; color:#713817 }
.face:nth-child(even) { background:#dce8ff; color:#2756af }
.announce { display:flex; align-items:center; background:white; border-radius:28rpx 28rpx 0 0; padding:23rpx; margin:0; gap:18rpx }
.announce-head { flex:none }
.announce { border:0 }
.announce::before { display:none }
.bell-img { width:100%; height:100% }
.stats { margin-top:24rpx }
.quick-item { text-align:center }
.task-title { min-width:0 }
.task-chev { flex:none }
.announce-label { color:#ed720e; font-size:25rpx }
.announce-text { margin:0; color:#162440; font-size:24rpx }
.quick { display:grid; grid-template-columns:repeat(5,1fr); gap:0; margin:0; padding:20rpx 4rpx; background:white; border-radius:24rpx; box-shadow:var(--tm-theme-shadow) }
.announce + .quick { border-radius:0 0 24rpx 24rpx; border-top:1rpx solid #e8ecf6 }
.quick-item { min-width:0; padding:0; border:0; box-shadow:none; background:transparent }
.art { width:100rpx; height:100rpx; border-radius:25rpx; flex:none }
.quick-name { font-size:24rpx; margin:0 }
.section { margin-top:26rpx; padding:20rpx; border-radius:26rpx; box-shadow:var(--tm-theme-shadow) }
.section-title { font-size:31rpx }
.task-item { background:#dfeaff; border-radius:22rpx; padding:16rpx; margin-top:12rpx }
.task-icon { background:transparent; width:100rpx; height:100rpx }
.task-chev { color:white; border-radius:44rpx; background:#1764ff; padding:13rpx 22rpx; font-size:22rpx }
.post-title { font-size:28rpx }
.post-content { font-size:25rpx }
.author { display:flex; align-items:center; gap:12rpx; margin:0 0 15rpx 8rpx; font-size:24rpx; font-weight:700 }
.post-meta-row { justify-content:flex-end }
.post-item { padding:22rpx }
</style>
