<template>
  <view :style="circleSafeArea" class="cu cu-wide">
    <image class="cu-hero cu-hero-02" src="/static/circle-ui/02/hero.png" mode="scaleToFill" />
    <view class="cu-hero-fade" style="top: 300rpx" />
    <view class="cu-body cu-with-tabbar">
      <view class="cu-nav">
        <view class="cu-pill" @click="backToCampus">
          <text>‹</text>
          <text>校园版</text>
          <text>›</text>
        </view>
        <view class="cu-nav-spacer" />
        <view class="cu-nav-actions">
          <view class="cu-bell" @click="openMessages">
            <CircleIcon class="cu-bell-img" name="bell-ink" />
            <view v-if="home?.announcement_unread" class="cu-bell-dot" />
          </view>
          <view v-if="home?.can_manage" class="cu-pill" @click="go('/pages-circle/mine/index')">
            <CircleIcon class="cu-pill-icon" name="settings-ink" />
            <text>圈子管理</text>
          </view>
        </view>
      </view>

      <view class="cu-head">
        <text class="cu-title">{{ circleStore.circle?.name || '圈子' }}</text>
        <text class="cu-role">{{ circleStore.roleLabel || '圈成员' }}</text>
        <view class="cu-members" @click="openMembers">
          <view class="cu-faces">
            <view v-for="(m, faceIndex) in (home?.member_preview || []).slice(0, 6)" :key="m.user_id || m.nickname" class="cu-face">
              <CircleFace :src="m.avatar_url" :index="faceIndex" />
            </view>
          </view>
          <text class="cu-members-text">{{ circleStore.circle?.member_count || 0 }} 位成员</text>
          <text class="cu-members-chev">›</text>
        </view>
      </view>

      <view v-if="loading" class="cu-card loading-card">
        <view class="tm-skeleton skel-row" />
        <view class="tm-skeleton skel-row" />
        <view class="tm-skeleton skel-row tall" />
      </view>

      <template v-else-if="home">
        <view v-if="customActive && customPage" class="custom-deco">
          <DecorationRenderer :page="customPage" :link-overrides="circleLinkOverrides" context="circle" />
        </view>
        <template v-else>
          <view v-if="home.my_membership?.muted_until" class="muted">
            <text class="muted-label">你已被圈管理员禁言</text>
            <text class="muted-note">{{ home.my_membership.muted_until.slice(0, 16) }} 后恢复{{ home.my_membership.mute_reason ? ` · ${home.my_membership.mute_reason}` : '' }}</text>
          </view>

          <!-- 公告 + 快捷入口 -->
          <view class="cu-card top-card">
            <view v-if="home.circle.announcement" class="announce" @click="openAnnouncements">
              <image class="announce-art" src="/static/circle-ui/02/megaphone.png" mode="aspectFit" />
              <text class="announce-label">公告</text>
              <view class="announce-divider" />
              <text class="announce-text">{{ home.circle.announcement }}</text>
              <text class="announce-chev">›</text>
            </view>
            <view v-if="home.circle.announcement" class="card-divider" />
            <view class="cu-quick">
              <view class="cu-quick-item" @click="go('/pages-circle/posts/index')">
                <image class="cu-quick-art" src="/static/circle-ui/02/q_chat.png" mode="aspectFit" />
                <text class="cu-quick-name">动态</text>
              </view>
              <view class="cu-quick-item" @click="go('/pages-circle/tasks/index')">
                <image class="cu-quick-art" src="/static/circle-ui/02/q_task.png" mode="aspectFit" />
                <text class="cu-quick-name">任务</text>
              </view>
              <view class="cu-quick-item" @click="go('/pages-circle/courses/index')">
                <image class="cu-quick-art" src="/static/circle-ui/02/q_book.png" mode="aspectFit" />
                <text class="cu-quick-name">课程</text>
              </view>
              <view class="cu-quick-item" @click="go('/pages-circle/materials/index')">
                <image class="cu-quick-art" src="/static/circle-ui/02/q_folder.png" mode="aspectFit" />
                <text class="cu-quick-name">资料</text>
              </view>
              <view class="cu-quick-item" @click="go('/pages-exam/index?from=circle')">
                <image class="cu-quick-art" src="/static/circle-ui/02/q_note.png" mode="aspectFit" />
                <text class="cu-quick-name">考试</text>
              </view>
            </view>
          </view>

          <!-- 今日打卡 -->
          <view class="cu-checkin" @click="openCheckin">
            <image class="cu-checkin-art" src="/static/circle-ui/02/cal_checkin.png" mode="aspectFit" />
            <view class="cu-checkin-copy">
              <text class="cu-checkin-title">{{ checkinStatus?.today_checked ? '今日已打卡' : '今日学习打卡' }}</text>
              <text class="cu-checkin-note">
                <template v-if="checkinStatus?.today_checked">已连续打卡 {{ checkinStatus.streak_days }} 天，继续保持！</template>
                <template v-else-if="checkinStatus?.daily_reward_claimed">今日打卡积分已在其他圈子领取，本圈打卡不再加积分</template>
                <template v-else-if="!checkinStatus">暂未获取打卡状态，进入查看</template>
                <template v-else-if="!checkinStatus.reward_points">记录今日学习，分享备考进度</template>
                <template v-else>分享学习进度，赚 <text class="hi">{{ checkinStatus.reward_points }}</text> 积分</template>
              </text>
            </view>
            <view class="cu-checkin-btn" :class="{ done: checkinStatus?.today_checked }">
              {{ checkinStatus?.today_checked ? '已打卡' : '去打卡' }}
            </view>
          </view>

          <!-- 最新动态 -->
          <view class="feed-head">
            <text class="cu-h2">最新动态</text>
            <view class="feed-compose" @click="openCompose">
              <CircleIcon class="feed-compose-icon" name="pen-brand" />
              <text>发动态</text>
            </view>
          </view>

          <view v-if="home.recent_posts?.length" class="cu-posts">
            <view v-for="post in home.recent_posts" :key="post.id" class="cu-post" @click="openPost(post.id)">
              <view class="cu-post-head">
                <view class="cu-post-avatar"><CircleFace :seed="post.author.nickname" /></view>
                <view class="cu-post-copy">
                  <text class="cu-post-name">{{ post.author.nickname }}</text>
                  <text class="cu-post-time">{{ relativeTime(post.published_at) }}</text>
                </view>
                <view class="post-action-trigger" role="button" aria-label="动态操作" @click.stop="actionSheet?.open(post.id)">
                  <CircleIcon class="cu-post-more" name="more-muted" />
                </view>
              </view>
              <view class="cu-post-title-row">
                <text v-if="post.is_pinned" class="cu-tag pin">置顶</text>
                <text v-else-if="post.is_featured" class="cu-tag feature">精华</text>
                <text class="cu-post-title">{{ post.title }}</text>
              </view>
              <text class="cu-post-text">{{ post.content }}</text>
              <view class="cu-post-foot">
                <view class="cu-post-act">
                  <CircleIcon class="cu-post-act-icon" name="share-ink" />
                  <text>分享</text>
                </view>
                <view class="cu-post-divider" />
                <view class="cu-post-act" @click.stop="openComments(post)">
                  <CircleIcon class="cu-post-act-icon" name="comment-muted" />
                  <text>{{ post.comment_count }}</text>
                </view>
                <view class="cu-post-divider" />
                <view class="cu-post-act" :class="{ liked: post.liked_by_me }" @click.stop="togglePostLike(post)">
                  <CircleIcon class="cu-post-act-icon" name="heart-coral" />
                  <text>{{ post.like_count }}</text>
                </view>
              </view>
            </view>
          </view>
          <view v-else class="cu-card feed-empty">圈内还没有动态，点「发动态」发布第一条吧。</view>
        </template>
      </template>

      <view v-else class="cu-card feed-empty">
        <text class="empty-title">圈子加载失败</text>
        <text class="empty-note">{{ error || '请检查网络后重试。' }}</text>
        <view class="cu-btn retry" @click="load">重新加载</view>
      </view>
    </view>
    <CircleCommentSheet
      :visible="commentSheetVisible"
      :post-id="activeCommentPost?.id || ''"
      :comment-count="activeCommentPost?.comment_count || 0"
      @close="closeComments"
      @change="onCommentCountChange"
    />
    <CirclePostActions ref="actionSheet" @changed="load" @removed="load" />
    <CircleTabBar current="home" />
  </view>
</template>

<script setup lang="ts">
import { createTopSafeAreaStyle } from '@/utils/safeArea'
const circleSafeArea = createTopSafeAreaStyle()
import CircleFace from '@/components/circle/CircleFace.vue'
import { computed, ref } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import CirclePostActions from '@/components/circle/CirclePostActions.vue'
import CircleTabBar from '@/components/circle/CircleTabBar.vue'
import CircleCommentSheet from '@/components/circle/CircleCommentSheet.vue'
import DecorationRenderer from '@/components/decoration/DecorationRenderer.vue'
import { getCircleCheckinStatus, getCircleHome, likeCirclePost, type CircleCheckinStatus, type CircleHomeResult, type CirclePostItem } from '@/api/circles'
import { useAuthStore } from '@/stores/auth'
import { useCircleStore } from '@/stores/circle'
import { useCircleDecorationStore } from '@/stores/circleDecoration'
import { ensureCircleEntry } from '@/utils/circleGuard'
import { isDecorationSectionVisible } from '@/utils/decorationVisibility'
import CircleIcon from '@/components/circle/CircleIcon.vue'

const actionSheet = ref<InstanceType<typeof CirclePostActions> | null>(null)
const auth = useAuthStore()
const circleStore = useCircleStore()
const decorationStore = useCircleDecorationStore()
const loading = ref(true)
const home = ref<CircleHomeResult | null>(null)
const error = ref('')
const likingPostId = ref('')
const checkinStatus = ref<CircleCheckinStatus | null>(null)
const commentSheetVisible = ref(false)
const activeCommentPost = ref<CirclePostItem | null>(null)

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

// 打卡状态：用于横幅展示今日是否已打卡与连续天数
onShow(() => {
  if (!ensureCircleEntry()) return
  void load()
})

async function load() {
  const circle = circleStore.circle
  if (!circle) {
    uni.reLaunch({ url: '/pages/circles/index' })
    return
  }
  loading.value = true
  error.value = ''
  void decorationStore.ensure(circle.id, auth.accessToken || null)
  void loadCheckinStatus(circle.id)
  try {
    const result = await getCircleHome(circle.id, auth.accessToken || null)
    if (result.locked) {
      circleStore.clear()
      uni.reLaunch({ url: '/pages/circles/index' })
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

async function loadCheckinStatus(circleId: string) {
  try {
    checkinStatus.value = await getCircleCheckinStatus(circleId, auth.accessToken || null)
  } catch {
    checkinStatus.value = null
  }
}

function relativeTime(value: string | null) {
  if (!value) return ''
  const time = new Date(value.replace(' ', 'T')).getTime()
  if (Number.isNaN(time)) return value.slice(5, 16)
  const diff = Math.max(0, Date.now() - time)
  const minute = Math.floor(diff / 60000)
  if (minute < 1) return '刚刚'
  if (minute < 60) return `${minute}分钟前`
  const hour = Math.floor(minute / 60)
  if (hour < 24) return `${hour}小时前`
  const day = Math.floor(hour / 24)
  if (day < 7) return `${day}天前`
  return value.slice(5, 10)
}

function go(url: string) {
  uni.reLaunch({ url })
}

function openPost(id: string) {
  uni.navigateTo({ url: `/pages-circle/post-detail/index?id=${encodeURIComponent(id)}` })
}

function openComments(post: CirclePostItem) {
  activeCommentPost.value = post
  commentSheetVisible.value = true
}

function closeComments() {
  commentSheetVisible.value = false
  activeCommentPost.value = null
}

function onCommentCountChange(total: number) {
  const target = home.value?.recent_posts?.find((item) => item.id === activeCommentPost.value?.id)
  if (target) target.comment_count = total
  if (activeCommentPost.value) activeCommentPost.value.comment_count = total
}

function openCompose() {
  const circle = circleStore.circle
  if (!circle) return
  uni.navigateTo({ url: `/pages-circle/compose/index?circle_name=${encodeURIComponent(circle.name)}` })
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

function openCheckin() {
  uni.navigateTo({ url: '/pages-circle/checkin/index' })
}

function openAnnouncements() {
  uni.navigateTo({ url: '/pages-circle/announcements/index' })
}

function openMembers() {
  uni.navigateTo({ url: '/pages-circle/members/index' })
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
@import "../circle-ui.css";

.loading-card { margin-top: 96rpx; }
.skel-row { height: 140rpx; border-radius: 24rpx; }
.skel-row + .skel-row { margin-top: 18rpx; }
.skel-row.tall { height: 320rpx; }
.custom-deco { margin-top: 30rpx; padding-bottom: 8rpx; }

.muted { display: flex; margin-top: 30rpx; padding: 22rpx 26rpx; flex-direction: column; gap: 6rpx; border-radius: 28rpx; background: #fdeeee; }
.muted-label { color: #b33131; font-size: 26rpx; font-weight: 700; }
.muted-note { color: #8d4a4a; font-size: 22rpx; line-height: 1.5; }

.top-card { margin-top: 32rpx; padding: 0 26rpx; overflow: hidden; }
.announce { display: flex; height: 96rpx; align-items: center; gap: 14rpx; }
.announce-art { width: 60rpx; height: 60rpx; flex: none; }
.announce-label { flex: none; color: #f0862c; font-size: 32rpx; font-weight: 800; }
.announce-divider { width: 2rpx; height: 34rpx; margin: 0 8rpx; background: #e6ecf8; }
.announce-text {
  min-width: 0; flex: 1; overflow: hidden; color: #16233b; font-size: 28rpx;
  text-overflow: ellipsis; white-space: nowrap;
}
.announce-chev { flex: none; color: #9aa9c0; font-size: 32rpx; }
.card-divider { height: 2rpx; background: #eff3fb; }
.cu-quick { margin-top: 0; padding: 20rpx 0 16rpx; box-shadow: none; background: transparent; }

.feed-head { display: flex; margin-top: 34rpx; align-items: center; justify-content: space-between; }
.feed-compose { display: flex; align-items: center; gap: 8rpx; color: #0b5bff; font-size: 27rpx; font-weight: 700; }
.feed-compose-icon { width: 32rpx; height: 32rpx; }
.feed-empty { margin-top: 18rpx; color: #7a89a3; font-size: 25rpx; text-align: center; }
.empty-title { display: block; color: #0d1b3e; font-size: 30rpx; font-weight: 700; }
.empty-note { display: block; margin-top: 8rpx; }
.retry { margin-top: 24rpx; }

.cu-post-act-icon { width: 30rpx; height: 30rpx; }
.post-action-trigger {padding:16rpx;margin:-16rpx;display:flex;align-items:center}
</style>
