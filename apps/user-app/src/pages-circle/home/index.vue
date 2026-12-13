<template>
  <CirclePageShell current="home">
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
          <text class="announce-more">全部 ›</text>
        </view>
        <text class="announce-text">{{ home.circle.announcement }}</text>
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

      <view class="quick">
        <view class="quick-item" @click="go('/pages-circle/posts/index')">
          <view class="quick-icon tint-green">
            <CircleIcon class="quick-img" name="chat-brand-deep" />
          </view>
          <text class="quick-name">圈动态</text>
          <text class="quick-note">同学在聊什么</text>
        </view>
        <view class="quick-item" @click="go('/pages-circle/tasks/index')">
          <view class="quick-icon tint-amber">
            <CircleIcon class="quick-img" name="task-amber" />
          </view>
          <text class="quick-name">圈任务</text>
          <text class="quick-note">做任务赚积分</text>
        </view>
        <view class="quick-item" @click="go('/pages-circle/courses/index')">
          <view class="quick-icon tint-cyan">
            <CircleIcon class="quick-img" name="book-cyan" />
          </view>
          <text class="quick-name">圈课程</text>
          <text class="quick-note">一起学习成长</text>
        </view>
        <view class="quick-item" @click="go('/pages-circle/materials/index')">
          <view class="quick-icon tint-purple">
            <CircleIcon class="quick-img" name="file-purple" />
          </view>
          <text class="quick-name">圈资料</text>
          <text class="quick-note">网盘互助共享</text>
        </view>
      </view>

      <view class="exam-entry" @click="go('/pages-exam/index')">
        <view class="exam-icon">
          <CircleIcon class="exam-img" name="check-brand" />
        </view>
        <view class="exam-copy">
          <text class="exam-name">圈考试</text>
          <text class="exam-note">学习与资格考核</text>
        </view>
        <text class="row-more">进入 ›</text>
      </view>

      <view v-if="home.can_manage" class="manage-entry" @click="go('/pages-circle/mine/index')">
        <view class="manage-icon">
          <CircleIcon class="manage-img" name="shield-brand" />
        </view>
        <view class="manage-copy">
          <text class="manage-title">圈子管理</text>
          <text class="manage-note">口令、成员与最近活跃</text>
        </view>
        <text class="row-more">进入 ›</text>
      </view>

      <view v-if="home.member_preview?.length" class="section">
        <view class="section-head">
          <text class="section-title">圈成员 <text class="section-count">{{ home.stats?.member_count ?? home.member_preview.length }}</text></text>
          <text class="section-more" @click="openMembers">详情 ›</text>
        </view>
        <view class="member-preview">
          <view v-for="member in home.member_preview" :key="member.user_id ?? member.nickname" class="member-chip">
            <view class="member-avatar">{{ member.nickname.slice(0, 1) }}</view>
            <text class="member-name">{{ member.nickname }}</text>
            <text v-if="member.role !== 'member'" class="member-role">{{ member.role === 'owner' ? '圈主' : '管理' }}</text>
          </view>
        </view>
      </view>

      <view class="section">
        <view class="section-head">
          <text class="section-title">最新动态</text>
          <text class="section-more" @click="go('/pages-circle/posts/index')">全部 ›</text>
        </view>
        <view v-if="home.recent_posts?.length" class="post-list">
          <view v-for="post in home.recent_posts" :key="post.id" class="post-item" @click="openPost(post.id)">
            <view class="post-title-row">
              <text class="post-title">{{ post.title }}</text>
              <text v-if="post.is_pinned" class="badge pin">置顶</text>
              <text v-else-if="post.is_featured" class="badge feature">精华</text>
            </view>
            <text class="post-content">{{ post.content }}</text>
            <view class="post-meta-row">
              <text class="post-author">{{ post.author.nickname }}</text>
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

      <view class="section">
        <view class="section-head">
          <text class="section-title">圈内任务</text>
          <text class="section-more" @click="go('/pages-circle/tasks/index')">全部 ›</text>
        </view>
        <view v-if="home.recent_tasks?.length" class="task-list">
          <view v-for="task in home.recent_tasks" :key="task.id" class="task-item" @click="openTask(task.id)">
            <view class="task-icon">
              <CircleIcon class="task-img" name="task-amber" />
            </view>
            <text class="task-title">{{ task.title || '圈子任务' }}</text>
            <text class="task-reward">{{ rewardText(task) }}</text>
            <text class="task-chev">›</text>
          </view>
        </view>
        <view v-else class="empty">暂时没有圈内任务。</view>
      </view>
      </template>
    </template>

    <view v-else class="empty big">
      <text class="empty-title">圈子加载失败</text>
      <text class="empty-note">{{ error || '请检查网络后重试。' }}</text>
      <button class="retry" @click="load">重新加载</button>
    </view>
  </CirclePageShell>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import CirclePageShell from '@/components/circle/CirclePageShell.vue'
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

onShow(() => {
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
</script>

<style scoped>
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

.quick { display: flex; gap: 14rpx; }
.quick-item { flex: 1; min-width: 0; padding: 20rpx 10rpx 18rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 30rpx; background: #fff; box-shadow: var(--tm-theme-shadow); text-align: center; }
.quick-icon { display: flex; width: 58rpx; height: 58rpx; margin: 0 auto; align-items: center; justify-content: center; border-radius: 20rpx; }
.quick-img { width: 30rpx; height: 30rpx; }
.tint-green { background: #e4f8ef; }
.tint-amber { background: #fff6ce; }
.tint-cyan { background: #dcf7fa; }
.tint-purple { background: #f0eaff; }
.quick-name { display: block; margin-top: 10rpx; color: var(--tm-theme-ink); font-size: 20rpx; font-weight: 700; }
.quick-note { display: block; margin-top: 2rpx; color: var(--tm-theme-ink-3); font-size: 16rpx; }

.exam-entry, .manage-entry { display: flex; align-items: center; gap: 16rpx; margin-top: 16rpx; padding: 20rpx 24rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 30rpx; background: #fff; box-shadow: var(--tm-theme-shadow); }
.manage-entry { border-color: #d5efdf; background: linear-gradient(135deg, #eaf8f0, #f8fdf9); }
.exam-icon, .manage-icon { display: flex; width: 52rpx; height: 52rpx; align-items: center; justify-content: center; flex: none; border-radius: 18rpx; background: #e4f8ef; }
.exam-img, .manage-img { width: 30rpx; height: 30rpx; }
.exam-copy, .manage-copy { display: flex; min-width: 0; flex: 1; flex-direction: column; gap: 4rpx; }
.exam-name, .manage-title { color: var(--tm-theme-ink); font-size: 24rpx; font-weight: 700; }
.exam-note, .manage-note { color: var(--tm-theme-ink-3); font-size: 18rpx; }
.row-more { flex: none; color: var(--tm-theme-brand); font-size: 20rpx; font-weight: 700; }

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
</style>
