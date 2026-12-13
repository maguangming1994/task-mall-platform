<template>
  <CirclePageShell current="posts">
    <view v-if="customActive && customPage" class="custom-deco">
      <DecorationRenderer :page="customPage" :link-overrides="circleLinkOverrides" context="circle" />
    </view>
    <template v-else>
    <view v-if="myStatusPosts.length" class="review-banner">
      <view class="review-head">
        <CircleIcon class="review-icon" name="clock-gold" />
        <text class="review-title">你有 {{ myStatusPosts.length }} 条动态未在圈内展示</text>
      </view>
      <view v-for="item in myStatusPosts" :key="item.id" class="review-item">
        <view class="review-row">
          <text class="review-post-title">{{ item.title }}</text>
          <text class="review-badge" :class="item.status">{{ item.status === 'pending_review' ? '审核中' : '未通过' }}</text>
        </view>
        <text v-if="item.status === 'rejected' && item.review_note" class="review-note">原因：{{ item.review_note }}</text>
      </view>
    </view>

    <view class="search-row">
      <view class="search-box">
        <CircleIcon class="search-icon" name="search-muted" />
        <input v-model="keyword" class="search-input" placeholder="搜索圈内动态" confirm-type="search" @confirm="reload" />
        <text class="search-btn" @click="reload">搜索</text>
      </view>
    </view>

    <CircleSkeleton v-if="loading" :rows="3" :height="300" />

    <view v-else-if="items.length" class="list">
      <view v-for="post in items" :key="post.id" class="post-card" @click="openPost(post.id)">
        <view class="post-head">
          <text v-if="post.is_pinned" class="badge pin">置顶</text>
          <text v-if="post.is_featured" class="badge feature">精华</text>
          <text class="post-time">{{ formatTime(post.published_at) }}</text>
        </view>
        <text class="post-title">{{ post.title }}</text>
        <text class="post-content">{{ post.content }}</text>
        <view class="post-author">
          <view class="post-avatar">{{ post.author.nickname.slice(0, 1) }}</view>
          <view class="post-author-copy">
            <text class="post-author-name">{{ post.author.nickname }}</text>
            <text class="post-author-note">圈成员</text>
          </view>
        </view>
        <view class="post-actions">
          <view class="act-btn" :class="{ liked: post.liked_by_me }" @click.stop="toggleLike(post)">
            <CircleIcon class="act-icon" :class="{ dim: !post.liked_by_me }" name="heart-coral" />
            <text>{{ post.liked_by_me ? '已赞' : '赞' }} {{ post.like_count }}</text>
          </view>
          <view class="act-btn" @click.stop="openComments(post)">
            <CircleIcon class="act-icon" name="comment-muted" />
            <text>评论 {{ post.comment_count }}</text>
          </view>
          <text v-if="circleStore.isManager" class="act-btn manage" @click.stop="togglePin(post)">{{ post.is_pinned ? '取消置顶' : '置顶' }}</text>
          <text v-if="circleStore.isManager" class="act-btn manage" @click.stop="toggleFeature(post)">{{ post.is_featured ? '取消精华' : '设为精华' }}</text>
        </view>
      </view>
      <view class="load-more" @click="loadMore">
        {{ hasMore ? (loadingMore ? '加载中…' : '加载更多') : '没有更多了' }}
      </view>
    </view>

    <CircleEmpty v-else icon="chat-muted" title="圈内还没有动态" note="点击右下角「发动态」，把第一条内容发到圈子里。" />

    <view v-if="circleStore.circle" class="compose-fab" @click="openCompose">
      <CircleIcon class="compose-icon" name="plus-white" />
      <text>发动态</text>
    </view>

    <view v-if="commentPost" class="comment-mask" @click="closeComments">
      <view class="comment-sheet" @click.stop>
        <view class="comment-head">
          <text class="comment-title">评论（{{ commentPost.comment_count }}）</text>
          <text class="comment-close" @click="closeComments">关闭</text>
        </view>
        <scroll-view scroll-y class="comment-list">
          <view v-if="commentLoading" class="comment-empty">正在加载评论…</view>
          <view v-else-if="!comments.length" class="comment-empty">还没有评论，来说两句。</view>
          <view v-for="comment in comments" :key="comment.id" class="comment-item">
            <view class="comment-meta">
              <text class="comment-author">{{ comment.author.nickname }}</text>
              <text class="comment-time">{{ (comment.created_at || '').slice(5, 16) }}</text>
            </view>
            <text class="comment-content">{{ comment.content }}</text>
          </view>
        </scroll-view>
        <view class="comment-input-row">
          <input
            v-model="commentText"
            class="comment-input"
            maxlength="500"
            placeholder="友善评论，一起交流"
            confirm-type="send"
            @confirm="submitComment"
          />
          <button class="comment-send" :loading="commentSending" @click="submitComment">发送</button>
        </view>
      </view>
    </view>
    </template>
  </CirclePageShell>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { onReachBottom, onShow } from '@dcloudio/uni-app'
import CirclePageShell from '@/components/circle/CirclePageShell.vue'
import DecorationRenderer from '@/components/decoration/DecorationRenderer.vue'
import {
  listCirclePosts,
  highlightCirclePost,
  likeCirclePost,
  listCirclePostComments,
  createCirclePostComment,
  getMyCirclePosts,
  type CircleCommentItem,
  type CircleMyPostItem,
  type CirclePostItem,
} from '@/api/circles'
import { useAuthStore } from '@/stores/auth'
import { useCircleStore } from '@/stores/circle'
import { useCircleDecorationStore } from '@/stores/circleDecoration'
import { ensureCircleEntry } from '@/utils/circleGuard'
import { isDecorationSectionVisible } from '@/utils/decorationVisibility'
import CircleIcon from '@/components/circle/CircleIcon.vue'
import CircleEmpty from '@/components/circle/CircleEmpty.vue'
import CircleSkeleton from '@/components/circle/CircleSkeleton.vue'

const auth = useAuthStore()
const circleStore = useCircleStore()
const decorationStore = useCircleDecorationStore()
const items = ref<CirclePostItem[]>([])
const keyword = ref('')
const page = ref(1)
const hasMore = ref(false)
const loading = ref(true)
const loadingMore = ref(false)
const likingPostId = ref('')
const myStatusPosts = ref<CircleMyPostItem[]>([])
const commentPost = ref<CirclePostItem | null>(null)
const comments = ref<CircleCommentItem[]>([])
const commentLoading = ref(false)
const commentText = ref('')
const commentSending = ref(false)

const customPage = computed(() => {
  const circle = circleStore.circle
  if (!circle || decorationStore.circleId !== circle.id) return null
  return decorationStore.page('posts')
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
  void reload()
})

onReachBottom(() => {
  if (hasMore.value && !loadingMore.value) void loadMore()
})

async function reload() {
  page.value = 1
  items.value = []
  const circle = circleStore.circle
  if (circle) void decorationStore.ensure(circle.id, auth.accessToken || null)
  await load(true)
  void loadMyStatuses()
}

async function loadMyStatuses() {
  const circle = circleStore.circle
  if (!circle || !auth.accessToken) {
    myStatusPosts.value = []
    return
  }
  try {
    const result = await getMyCirclePosts(circle.id, auth.accessToken)
    myStatusPosts.value = result.items
  } catch {
    myStatusPosts.value = []
  }
}

async function load(reset: boolean) {
  const circle = circleStore.circle
  if (!circle) return
  if (reset) loading.value = true
  try {
    const result = await listCirclePosts(circle.id, {
      keyword: keyword.value.trim() || undefined,
      page: page.value,
      page_size: 20,
    }, auth.accessToken || null)
    items.value = reset ? result.items : [...items.value, ...result.items]
    hasMore.value = result.pagination.has_more
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '动态加载失败', icon: 'none' })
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

function formatTime(value: string | null) {
  return value ? value.slice(5, 16) : ''
}

function openPost(id: string) {
  uni.navigateTo({ url: `/pages/community-detail/index?id=${encodeURIComponent(id)}` })
}

function openCompose() {
  const circle = circleStore.circle
  if (!circle) return
  // 带上当前圈子，发帖后直接归属本圈，无需再回社区选择圈子。
  uni.navigateTo({
    url: `/pages/community-compose/index?circle_id=${encodeURIComponent(circle.id)}&circle_name=${encodeURIComponent(circle.name)}`,
  })
}

async function toggleLike(post: CirclePostItem) {
  const circle = circleStore.circle
  if (!circle || !auth.accessToken || likingPostId.value) return
  likingPostId.value = post.id
  try {
    const result = await likeCirclePost(auth.accessToken, circle.id, post.id, post.liked_by_me)
    const target = items.value.find((item) => item.id === post.id)
    if (target) {
      target.like_count = result.like_count
      target.liked_by_me = result.liked_by_me
    }
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '点赞失败，请稍后重试', icon: 'none' })
  } finally {
    likingPostId.value = ''
  }
}

async function openComments(post: CirclePostItem) {
  commentPost.value = post
  comments.value = []
  commentText.value = ''
  const circle = circleStore.circle
  if (!circle) return
  commentLoading.value = true
  try {
    const result = await listCirclePostComments(circle.id, post.id, { page: 1, page_size: 50 }, auth.accessToken || null)
    comments.value = result.items
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '评论加载失败', icon: 'none' })
  } finally {
    commentLoading.value = false
  }
}

function closeComments() {
  commentPost.value = null
  comments.value = []
  commentText.value = ''
}

async function submitComment() {
  const circle = circleStore.circle
  const post = commentPost.value
  const content = commentText.value.trim()
  if (!circle || !post || !content || commentSending.value) return
  if (!auth.accessToken) {
    uni.showToast({ title: '请先登录后评论', icon: 'none' })
    return
  }
  commentSending.value = true
  try {
    const result = await createCirclePostComment(auth.accessToken, circle.id, post.id, content)
    commentText.value = ''
    if (result.status === 'published') {
      comments.value.push(result)
      post.comment_count += 1
      const target = items.value.find((item) => item.id === post.id)
      if (target) target.comment_count += 1
      uni.showToast({ title: '评论成功', icon: 'success' })
    } else {
      uni.showToast({ title: '评论已提交审核', icon: 'none' })
    }
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '评论失败，请稍后重试', icon: 'none' })
  } finally {
    commentSending.value = false
  }
}

async function togglePin(post: CirclePostItem) {
  await updateHighlight(post, { pinned: !post.is_pinned })
}

async function toggleFeature(post: CirclePostItem) {
  await updateHighlight(post, { featured: !post.is_featured })
}

async function updateHighlight(post: CirclePostItem, payload: { pinned?: boolean; featured?: boolean }) {
  const circle = circleStore.circle
  if (!circle || !auth.accessToken) return
  try {
    await highlightCirclePost(auth.accessToken, circle.id, post.id, payload)
    uni.showToast({ title: '已更新圈内展示', icon: 'success' })
    await reload()
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '操作失败，请稍后重试', icon: 'none' })
  }
}
</script>

<style scoped>
.custom-deco { padding-bottom: 8rpx; }
.review-banner { margin-bottom: 16rpx; padding: 20rpx 24rpx; border: 1rpx solid #f3e3b9; border-radius: 26rpx; background: #fff8e7; }
.review-head { display: flex; align-items: center; gap: 8rpx; }
.review-icon { width: 26rpx; height: 26rpx; }
.review-title { color: #8a6717; font-size: 21rpx; font-weight: 700; }
.review-item { margin-top: 14rpx; padding-top: 14rpx; border-top: 1rpx dashed #eeddb9; }
.review-row { display: flex; align-items: center; gap: 12rpx; }
.review-post-title { min-width: 0; flex: 1; overflow: hidden; color: #5b421d; font-size: 22rpx; font-weight: 600; text-overflow: ellipsis; white-space: nowrap; }
.review-badge { flex: none; height: 32rpx; padding: 0 12rpx; border-radius: 999rpx; background: #f3e2c4; color: #8a5a16; font-size: 17rpx; font-weight: 700; line-height: 32rpx; }
.review-badge.rejected { background: #fde8e8; color: #b3261e; }
.review-note { display: block; margin-top: 6rpx; color: #9a6a2a; font-size: 19rpx; line-height: 1.5; }

.search-row { margin-bottom: 18rpx; }
.search-box { display: flex; align-items: center; gap: 10rpx; height: 76rpx; padding: 0 22rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 24rpx; background: #fff; }
.search-icon { width: 28rpx; height: 28rpx; flex: none; }
.search-input { flex: 1; min-width: 0; height: 100%; color: var(--tm-theme-ink); font-size: 24rpx; }
.search-btn { flex: none; color: var(--tm-theme-brand); font-size: 23rpx; font-weight: 700; }

.list { display: flex; flex-direction: column; gap: 16rpx; }
.post-card { padding: 24rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 32rpx; background: #fff; box-shadow: var(--tm-theme-shadow); }
.post-head { display: flex; align-items: center; gap: 10rpx; }
.badge { flex: none; height: 32rpx; padding: 0 12rpx; border-radius: 999rpx; font-size: 17rpx; font-weight: 700; line-height: 32rpx; }
.badge.pin { background: #fff0df; color: #b76a12; }
.badge.feature { background: #e4f8ef; color: #0b7a4d; }
.post-time { margin-left: auto; color: var(--tm-theme-ink-3); font-size: 18rpx; }
.post-title { display: block; margin-top: 12rpx; color: var(--tm-theme-ink); font-size: 29rpx; font-weight: 800; line-height: 1.4; }
.post-content { display: -webkit-box; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 3; margin-top: 10rpx; color: var(--tm-theme-ink-2); font-size: 23rpx; line-height: 1.6; }
.post-author { display: flex; align-items: center; gap: 12rpx; margin-top: 18rpx; }
.post-avatar { display: flex; width: 48rpx; height: 48rpx; align-items: center; justify-content: center; flex: none; border-radius: 50%; background: #eaf7f0; color: #0b7a4d; font-size: 22rpx; font-weight: 700; }
.post-author-copy { display: flex; flex-direction: column; gap: 2rpx; }
.post-author-name { color: var(--tm-theme-ink); font-size: 21rpx; font-weight: 700; }
.post-author-note { color: var(--tm-theme-ink-3); font-size: 17rpx; }
.post-actions { display: flex; align-items: center; flex-wrap: wrap; gap: 14rpx 28rpx; margin-top: 18rpx; padding-top: 16rpx; border-top: 1rpx solid #f1f5f1; }
.act-btn { display: inline-flex; align-items: center; gap: 5rpx; color: var(--tm-theme-ink-3); font-size: 20rpx; }
.act-icon { width: 26rpx; height: 26rpx; }
.act-icon.dim { opacity: .4; }
.act-btn.liked { color: #e25b4a; font-weight: 700; }
.act-btn.manage { color: var(--tm-theme-brand); font-weight: 600; }
.load-more { padding: 24rpx; color: var(--tm-theme-ink-3); font-size: 21rpx; text-align: center; }

.compose-fab {
  position: fixed; z-index: var(--tm-z-bottom-nav, 950); right: 28rpx; bottom: calc(150rpx + env(safe-area-inset-bottom));
  display: flex; height: 84rpx; padding: 0 30rpx; align-items: center; gap: 8rpx; border-radius: 999rpx;
  background: linear-gradient(135deg, #12a66a, #0b7a4d); color: #fff; font-size: 24rpx; font-weight: 700;
  box-shadow: 0 18rpx 34rpx rgba(11, 122, 77, .34);
}
.compose-icon { width: 28rpx; height: 28rpx; }
@media screen and (min-width: 768px) { .compose-fab { right: calc(50% - 375rpx + 28rpx); } }

.comment-mask { position: fixed; z-index: 1200; inset: 0; display: flex; align-items: flex-end; background: rgba(10, 30, 20, .45); }
.comment-sheet { display: flex; width: 100%; max-height: 76vh; flex-direction: column; border-radius: 36rpx 36rpx 0 0; background: #fff; padding-bottom: env(safe-area-inset-bottom); }
.comment-head { display: flex; align-items: center; justify-content: space-between; padding: 26rpx 30rpx 16rpx; }
.comment-title { color: var(--tm-theme-ink); font-size: 28rpx; font-weight: 800; }
.comment-close { color: var(--tm-theme-ink-3); font-size: 23rpx; }
.comment-list { max-height: 46vh; padding: 0 30rpx; box-sizing: border-box; }
.comment-empty { padding: 40rpx 0; color: var(--tm-theme-ink-3); font-size: 21rpx; text-align: center; }
.comment-item { padding: 16rpx 0; border-bottom: 1rpx solid #f1f5f1; }
.comment-meta { display: flex; align-items: center; justify-content: space-between; }
.comment-author { color: var(--tm-theme-ink); font-size: 21rpx; font-weight: 600; }
.comment-time { color: var(--tm-theme-ink-3); font-size: 18rpx; }
.comment-content { display: block; margin-top: 6rpx; color: var(--tm-theme-ink-2); font-size: 23rpx; line-height: 1.6; }
.comment-input-row { display: flex; gap: 14rpx; padding: 18rpx 30rpx 24rpx; border-top: 1rpx solid #f1f5f1; }
.comment-input { flex: 1; height: 76rpx; padding: 0 20rpx; border-radius: 20rpx; background: var(--tm-theme-soft); font-size: 23rpx; }
.comment-send { flex: none; height: 76rpx; margin: 0; padding: 0 30rpx; border-radius: 20rpx; background: var(--tm-theme-brand); color: #fff; font-size: 23rpx; font-weight: 700; line-height: 76rpx; }
</style>
