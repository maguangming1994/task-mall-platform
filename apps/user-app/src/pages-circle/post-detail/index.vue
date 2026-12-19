<template>
  <view :style="circleSafeArea" class="cu">
    <image class="cu-hero cu-hero-02" src="/static/circle-ui/02/hero.png" mode="scaleToFill" />
    <view class="cu-hero-fade" style="top: 300rpx" />
    <view class="cu-body cu-with-tabbar">
      <view class="cu-nav">
        <view class="cu-pill" @click="goBack">
          <text>‹</text>
          <text>动态详情</text>
        </view>
        <view class="cu-nav-spacer" />
        <view class="cu-nav-actions">
          <view class="cu-bell" @click="openMessages">
            <CircleIcon class="cu-bell-img" name="bell-ink" />
            <view v-if="home?.announcement_unread" class="cu-bell-dot" />
          </view>
          <view class="cu-pill cu-more" @click="postActions">
            <CircleIcon class="cu-pill-icon" name="more-muted" />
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

      <view v-if="loading" class="cu-card detail-loading">
        <view class="tm-skeleton skel-row" />
        <view class="tm-skeleton skel-row tall" />
      </view>

      <view v-else-if="loadError" class="cu-card detail-empty">
        <text class="empty-title">动态加载失败</text>
        <text class="empty-note">{{ loadError }}</text>
        <view class="cu-btn detail-retry" @click="load">重新加载</view>
      </view>

      <template v-else-if="post">
        <view class="cu-card detail-card">
          <view class="cu-post-head">
            <view class="cu-post-avatar">
              <image v-if="post.author.avatar_url" class="cu-post-avatar-img" :src="post.author.avatar_url" mode="aspectFill" />
              <CircleFace v-else :seed="post.author.nickname" />
            </view>
            <view class="cu-post-copy">
              <view class="detail-name-row">
                <text class="cu-post-name">{{ post.author.nickname }}</text>
                <text v-if="authorRoleLabel" class="cu-post-badge">{{ authorRoleLabel }}</text>
              </view>
              <text class="cu-post-time">{{ relativeTime(post.published_at || post.created_at) }}</text>
            </view>
            <view class="post-menu" @click.stop="postActions"><CircleIcon class="cu-post-more" name="more-muted" /></view>
          </view>

          <view class="cu-post-title-row">
            <text v-if="post.is_pinned" class="cu-tag pin">置顶</text>
            <text v-else-if="post.is_featured" class="cu-tag feature">精华</text>
            <text class="cu-post-title">{{ post.title }}</text>
          </view>

          <view class="detail-content"><text>{{ post.content }}</text></view>

          <view v-if="images.length" class="detail-imgs" :class="`count-${Math.min(images.length, 3)}`">
            <image
              v-for="(item, index) in images"
              :key="item.file_id"
              class="detail-img"
              :src="communityAttachmentUrl(item)"
              mode="aspectFill"
              @click="previewImages(index)"
            />
          </view>

          <text v-if="post.category_label" class="cu-post-topic"># {{ post.category_label }}</text>

          <view class="cu-post-foot">
            <view class="cu-post-act" @click="sharePost">
              <CircleIcon class="cu-post-act-icon" name="share-ink" />
              <text>分享</text>
            </view>
            <view class="cu-post-divider" />
            <view class="cu-post-act" @click="focusComment">
              <CircleIcon class="cu-post-act-icon" name="comment-muted" />
              <text>{{ commentTotal }}</text>
            </view>
            <view class="cu-post-divider" />
            <view class="cu-post-act" :class="{ liked: post.liked_by_me }" @click="toggleLike">
              <CircleIcon class="cu-post-act-icon" name="heart-coral" />
              <text>{{ post.like_count }}</text>
            </view>
          </view>
        </view>

        <view class="cu-card comment-card">
          <text class="comment-title">评论（{{ commentTotal }}）</text>
          <view v-if="commentsLoading" class="comment-state">正在加载评论…</view>
          <view v-else-if="!comments.length" class="comment-state">还没有评论，来说两句。</view>
          <view v-for="comment in comments" v-else :key="comment.id" class="comment">
            <view class="comment-avatar"><CircleFace :seed="comment.author.nickname" /></view>
            <view class="comment-main">
              <view class="comment-meta">
                <text class="comment-name">{{ comment.author.nickname }}</text>
                <text class="comment-time">{{ relativeTime(comment.created_at) }}</text>
              </view>
              <text class="comment-text">{{ comment.content }}</text>
            </view>
          </view>

          <view class="comment-input-row">
            <view class="comment-input-box">
              <input
                v-model="draft"
                class="comment-input"
                maxlength="500"
                placeholder="写评论…"
                placeholder-class="comment-ph"
                confirm-type="send"
                :focus="commentFocused"
                @confirm="submitComment"
                @blur="commentFocused = false"
              />
              <view class="comment-emoji" @click="appendEmoji">
                <CircleIcon class="comment-emoji-icon" name="emoji-muted" />
              </view>
            </view>
            <view class="comment-send" :class="{ ready: draft.trim().length > 0 }" @click="submitComment">
              {{ sending ? '发送中' : '发送' }}
            </view>
          </view>
        </view>
      </template>
    </view>
    <CirclePostActions ref="actionSheet" @changed="load" @removed="goBack" />
    <CircleTabBar current="posts" />

  </view>
</template>

<script setup lang="ts">
import { createTopSafeAreaStyle } from '@/utils/safeArea'
const circleSafeArea = createTopSafeAreaStyle()
import CircleFace from '@/components/circle/CircleFace.vue'
import { computed, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import CirclePostActions from '@/components/circle/CirclePostActions.vue'
import CircleTabBar from '@/components/circle/CircleTabBar.vue'
import CircleIcon from '@/components/circle/CircleIcon.vue'
import {
  createCirclePostComment,
  getCircleHome,
  likeCirclePost,
  listCirclePostComments,
  type CircleCommentItem,
  type CircleHomeResult,
} from '@/api/circles'
import {
  communityAttachmentUrl,
  getCommunityPost,
  type CommunityAttachment,
  type CommunityPost,
} from '@/api/community'
import { useAuthStore } from '@/stores/auth'
import { useCircleStore } from '@/stores/circle'
import { ensureCircleEntry } from '@/utils/circleGuard'

const actionSheet = ref<InstanceType<typeof CirclePostActions> | null>(null)
const auth = useAuthStore()
const circleStore = useCircleStore()

const postId = ref('')
const post = ref<CommunityPost | null>(null)
const home = ref<CircleHomeResult | null>(null)
const comments = ref<CircleCommentItem[]>([])
const commentTotal = ref(0)
const loading = ref(true)
const commentsLoading = ref(true)
const loadError = ref('')
const draft = ref('')
const sending = ref(false)
const commentFocused = ref(false)

const images = computed(() => (post.value?.attachments || []).filter((item): item is CommunityAttachment => item.type === 'image'))
const authorRoleLabel = computed(() => (post.value && auth.user?.id === post.value.author.id ? circleStore.roleLabel : ''))

onLoad((query) => {
  if (!ensureCircleEntry()) return
  postId.value = typeof query?.id === 'string' ? query.id.trim() : ''
  if (!postId.value) {
    loading.value = false
    loadError.value = '动态链接无效，请从圈子列表重新打开。'
    return
  }
  void load()
})

async function load() {
  const activeCircle = circleStore.circle
  if (!activeCircle) {
    loading.value = false
    loadError.value = '请先进入圈子后再查看动态。'
    return
  }
  loading.value = true
  loadError.value = ''
  const [postResult, homeResult] = await Promise.allSettled([
    getCommunityPost(postId.value, auth.accessToken || undefined),
    getCircleHome(activeCircle.id, auth.accessToken || null),
  ])
  if (postResult.status === 'fulfilled') {
    post.value = postResult.value
  } else {
    loadError.value = postResult.reason instanceof Error ? postResult.reason.message : '请稍后重试。'
  }
  if (homeResult.status === 'fulfilled') home.value = homeResult.value
  loading.value = false
  if (post.value) await loadComments()
}

async function loadComments() {
  const circle = circleStore.circle
  if (!circle) return
  commentsLoading.value = true
  try {
    const result = await listCirclePostComments(circle.id, postId.value, { page: 1, page_size: 50 }, auth.accessToken || null)
    comments.value = result.items
    commentTotal.value = Math.max(result.pagination.total, result.items.length)
    if (post.value) post.value.comment_count = commentTotal.value
  } catch {
    comments.value = []
  } finally {
    commentsLoading.value = false
  }
}

async function toggleLike() {
  const circle = circleStore.circle
  if (!post.value || !circle) return
  if (!auth.accessToken) {
    uni.showToast({ title: '登录后才能点赞', icon: 'none' })
    return
  }
  try {
    const result = await likeCirclePost(auth.accessToken, circle.id, post.value.id, post.value.liked_by_me)
    post.value.liked_by_me = result.liked_by_me
    post.value.like_count = result.like_count
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '点赞失败，请稍后重试', icon: 'none' })
  }
}

function focusComment() {
  commentFocused.value = true
}

function appendEmoji() {
  draft.value = `${draft.value}😊`
}

async function submitComment() {
  const circle = circleStore.circle
  const content = draft.value.trim()
  if (!circle || !content || sending.value) return
  if (!auth.accessToken) {
    uni.showToast({ title: '登录后才能评论', icon: 'none' })
    return
  }
  sending.value = true
  try {
    const result = await createCirclePostComment(auth.accessToken, circle.id, postId.value, content)
    draft.value = ''
    await loadComments()
    uni.showToast({ title: result.status === 'published' ? '评论成功' : '评论已提交审核', icon: 'none' })
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '评论失败，请稍后重试', icon: 'none' })
  } finally {
    sending.value = false
  }
}

function postActions() {
  if (post.value) void actionSheet.value?.open(post.value.id, post.value)
}
function sharePost() {
  actionSheet.value?.sharePost(postId.value)
}

function previewImages(index: number) {
  const urls = images.value.map((item) => communityAttachmentUrl(item)).filter(Boolean)
  if (urls.length) uni.previewImage({ urls, current: urls[index] })
}

function relativeTime(value: string | null | undefined) {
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

function goBack() {
  uni.navigateBack()
}

function openMembers() {
  uni.navigateTo({ url: '/pages-circle/members/index' })
}

function openMessages() {
  uni.navigateTo({ url: '/pages/notifications/index?category=circle' })
}
</script>

<style scoped>
@import "../circle-ui.css";

.cu-more { padding: 0 18rpx; }
.cu-members { margin-top: 6rpx; }
.detail-card .cu-post-title { font-size: 36rpx; }
.detail-loading { margin-top: 26rpx; }
.skel-row { height: 120rpx; border-radius: 22rpx; }
.skel-row + .skel-row { margin-top: 18rpx; }
.skel-row.tall { height: 320rpx; }
.detail-empty { margin-top: 26rpx; padding: 40rpx 30rpx; text-align: center; }
.empty-title { display: block; color: #0d1b3e; font-size: 30rpx; font-weight: 700; }
.empty-note { display: block; margin-top: 8rpx; color: #7a89a3; font-size: 24rpx; }
.detail-retry { width: 260rpx; height: 72rpx; margin: 24rpx auto 0; font-size: 27rpx; }

.detail-card { margin-top: 0; padding: 20rpx 28rpx 20rpx; }
.detail-card .cu-post-title-row { margin-top: 36rpx; }
.detail-name-row { display: flex; align-items: center; gap: 10rpx; }
.detail-content {
  margin-top: 14rpx;
  color: #33405a;
  font-size: 27rpx;
  line-height: 1.78;
  white-space: pre-wrap;
  word-break: break-word;
}
.detail-imgs { display: grid; gap: 10rpx; margin-top: 18rpx; grid-template-columns: repeat(2, minmax(0, 1fr)); }
.detail-imgs.count-1 { grid-template-columns: 1fr; }
.detail-imgs.count-3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
.detail-img { width: 100%; height: 260rpx; border-radius: 20rpx; background: #f2f5fb; }
.detail-imgs.count-1 .detail-img { height: 420rpx; }
.detail-imgs.count-3 .detail-img { height: 200rpx; }

.comment-card { margin-top: 18rpx; padding: 28rpx 28rpx 22rpx; }
.comment-title { display: block; color: #0d1b3e; font-size: 34rpx; font-weight: 800; }
.comment-state { padding: 36rpx 0 20rpx; color: #8b99b0; font-size: 24rpx; text-align: center; }
.comment { display: flex; padding: 22rpx 0 8rpx; gap: 18rpx; }
.comment-avatar {
  display: flex; width: 68rpx; height: 68rpx; align-items: center; justify-content: center; flex: none;
  overflow: hidden; border-radius: 50%; background: #ffe6cd; color: #8a4b1a; font-size: 26rpx; font-weight: 700;
}
.comment-main { display: flex; min-width: 0; flex: 1; flex-direction: column; gap: 8rpx; }
.comment-meta { display: flex; align-items: baseline; gap: 12rpx; }
.comment-name { color: #16233b; font-size: 28rpx; font-weight: 700; }
.comment-time { color: #93a1b8; font-size: 22rpx; }
.comment-text { color: #33405a; font-size: 27rpx; line-height: 1.6; }

.comment-input-row { display: flex; margin-top: 22rpx; align-items: center; gap: 16rpx; }
.comment-input-box {
  display: flex; min-width: 0; height: 80rpx; padding: 0 18rpx 0 26rpx; align-items: center; flex: 1;
  border-radius: 999rpx; background: #f1f4fa;
}
.comment-input { min-width: 0; flex: 1; height: 100%; color: #16233b; font-size: 26rpx; }
.comment-ph { color: #9aa8c0; }
.comment-emoji { display: flex; width: 56rpx; height: 56rpx; align-items: center; justify-content: center; }
.comment-emoji-icon { width: 40rpx; height: 40rpx; }
.comment-send {
  display: flex; width: 120rpx; height: 72rpx; align-items: center; justify-content: center; flex: none;
  border-radius: 999rpx; background: #dfe6f2; color: #fff; font-size: 27rpx; font-weight: 700;
}
.comment-send.ready { background: linear-gradient(135deg, #2b7bff 0%, #0a56fb 100%); }
.post-menu { padding:16rpx; margin:-16rpx; }
</style>
