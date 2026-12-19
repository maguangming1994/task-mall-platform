<template>
  <view :style="circleSafeArea" class="cu cu-wide">
    <image class="cu-hero cu-hero-02" src="/static/circle-ui/02/hero.png" mode="scaleToFill" />
    <view class="cu-hero-fade" style="top: 300rpx" />
    <view class="cu-body cu-with-tabbar">
      <view class="cu-nav">
        <view class="cu-pill" @click="backToHome">
          <text>‹</text>
          <text>圈内动态</text>
        </view>
        <view class="cu-nav-spacer" />
        <view class="cu-bell" @click="openMessages">
          <CircleIcon class="cu-bell-img" name="bell-ink" />
        </view>
      </view>

      <view class="cu-head">
        <text class="cu-title">{{ circleStore.circle?.name || '圈子' }}</text>
      </view>

      <view class="cu-search">
        <CircleIcon class="cu-search-icon" name="search-muted" />
        <input
          v-model="keyword"
          class="cu-search-input"
          placeholder="搜索圈内动态、资料、成员"
          placeholder-class="search-ph"
          confirm-type="search"
          @confirm="reload"
        />
      </view>

      <view class="cu-filters">
        <view
          v-for="item in filters"
          :key="item.value"
          class="cu-filter"
          :class="{ on: activeFilter === item.value }"
          @click="selectFilter(item.value)"
        >{{ item.label }}</view>
      </view>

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

      <view v-if="loading" class="cu-card loading-card">
        <view class="tm-skeleton skel-row" />
        <view class="tm-skeleton skel-row tall" />
      </view>

      <view v-else-if="items.length" class="cu-posts">
        <view v-for="post in items" :key="post.id" class="cu-post" @click="openPost(post.id)">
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
            <view class="cu-post-act" :class="{ liked: post.liked_by_me }" @click.stop="toggleLike(post)">
              <CircleIcon class="cu-post-act-icon" name="heart-coral" />
              <text>{{ post.like_count }}</text>
            </view>
          </view>
          <view v-if="circleStore.isManager" class="manager-row">
            <text class="manager-btn" @click.stop="togglePin(post)">{{ post.is_pinned ? '取消置顶' : '置顶' }}</text>
            <text class="manager-btn" @click.stop="toggleFeature(post)">{{ post.is_featured ? '取消精华' : '设为精华' }}</text>
          </view>
        </view>
        <view class="load-more" @click="loadMore">
          {{ hasMore ? (loadingMore ? '加载中…' : '加载更多') : '没有更多了' }}
        </view>
      </view>

      <view v-else class="cu-empty feed-empty">
        <image class="cu-empty-art" src="/static/circle-ui/01/empty_box.png" mode="aspectFit" />
        <text class="cu-empty-title">圈内还没有动态</text>
        <text class="cu-empty-note">点击「发动态」，把第一条内容发到圈子里。</text>
      </view>

      <view class="cu-fab" @click="openCompose">
        <CircleIcon class="cu-fab-icon" name="pen-white" />
        <text>发动态</text>
      </view>
    </view>

    <CircleCommentSheet
      :visible="commentSheetVisible"
      :post-id="activeCommentPost?.id || ''"
      :comment-count="activeCommentPost?.comment_count || 0"
      @close="closeComments"
      @change="onCommentCountChange"
    />
    <CirclePostActions ref="actionSheet" @changed="reload" @removed="reload" />
    <CircleTabBar current="posts" />
  </view>
</template>

<script setup lang="ts">
import { createTopSafeAreaStyle } from '@/utils/safeArea'
const circleSafeArea = createTopSafeAreaStyle()
import CircleFace from '@/components/circle/CircleFace.vue'
import { ref } from 'vue'
import { onReachBottom, onShow } from '@dcloudio/uni-app'
import CirclePostActions from '@/components/circle/CirclePostActions.vue'
import CircleTabBar from '@/components/circle/CircleTabBar.vue'
import CircleCommentSheet from '@/components/circle/CircleCommentSheet.vue'
import {
  listCirclePosts,
  highlightCirclePost,
  likeCirclePost,
  getMyCirclePosts,
  type CircleMyPostItem,
  type CirclePostFilter,
  type CirclePostItem,
} from '@/api/circles'
import { useAuthStore } from '@/stores/auth'
import { useCircleStore } from '@/stores/circle'
import { ensureCircleEntry } from '@/utils/circleGuard'
import CircleIcon from '@/components/circle/CircleIcon.vue'

const actionSheet = ref<InstanceType<typeof CirclePostActions> | null>(null)
const auth = useAuthStore()
const circleStore = useCircleStore()
const items = ref<CirclePostItem[]>([])
const keyword = ref('')
const activeFilter = ref<CirclePostFilter>('all')
const page = ref(1)
const hasMore = ref(false)
const loading = ref(true)
const loadingMore = ref(false)
const likingPostId = ref('')
const myStatusPosts = ref<CircleMyPostItem[]>([])
const commentSheetVisible = ref(false)
const activeCommentPost = ref<CirclePostItem | null>(null)

const filters: Array<{ value: CirclePostFilter; label: string }> = [
  { value: 'all', label: '全部' },
  { value: 'featured', label: '精华' },
  { value: 'question', label: '问答' },
  { value: 'experience', label: '经验' },
  { value: 'guide', label: '资料' },
]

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

function selectFilter(value: CirclePostFilter) {
  if (activeFilter.value === value) return
  activeFilter.value = value
  void reload()
}

async function load(reset: boolean) {
  const circle = circleStore.circle
  if (!circle) return
  if (reset) loading.value = true
  try {
    const result = await listCirclePosts(circle.id, {
      keyword: keyword.value.trim() || undefined,
      filter: activeFilter.value === 'all' ? undefined : activeFilter.value,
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

function openPost(id: string) {
  uni.navigateTo({ url: `/pages-circle/post-detail/index?id=${encodeURIComponent(id)}` })
}

function backToHome() {
  uni.reLaunch({ url: '/pages-circle/home/index' })
}

function openMessages() {
  uni.navigateTo({ url: '/pages/notifications/index?category=circle' })
}

function openCompose() {
  const circle = circleStore.circle
  if (!circle) return
  uni.navigateTo({ url: `/pages-circle/compose/index?circle_name=${encodeURIComponent(circle.name)}` })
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

function openComments(post: CirclePostItem) {
  activeCommentPost.value = post
  commentSheetVisible.value = true
}

function closeComments() {
  commentSheetVisible.value = false
  activeCommentPost.value = null
}

function onCommentCountChange(total: number) {
  const target = items.value.find((item) => item.id === activeCommentPost.value?.id)
  if (target) target.comment_count = total
  if (activeCommentPost.value) activeCommentPost.value.comment_count = total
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
@import "../circle-ui.css";

.search-ph { color: #9aa8c0; }
.loading-card { margin-top: 24rpx; }
.skel-row { height: 150rpx; border-radius: 24rpx; }
.skel-row + .skel-row { margin-top: 18rpx; }
.skel-row.tall { height: 420rpx; }

.review-banner { margin-top: 22rpx; padding: 22rpx 26rpx; border-radius: 28rpx; background: #fff8e7; }
.review-head { display: flex; align-items: center; gap: 8rpx; }
.review-icon { width: 26rpx; height: 26rpx; }
.review-title { color: #8a6717; font-size: 23rpx; font-weight: 700; }
.review-item { margin-top: 12rpx; padding-top: 12rpx; border-top: 1rpx dashed #eeddb9; }
.review-row { display: flex; align-items: center; gap: 12rpx; }
.review-post-title { min-width: 0; flex: 1; overflow: hidden; color: #5b421d; font-size: 23rpx; font-weight: 600; text-overflow: ellipsis; white-space: nowrap; }
.review-badge { flex: none; height: 32rpx; padding: 0 12rpx; border-radius: 999rpx; background: #f3e2c4; color: #8a5a16; font-size: 17rpx; font-weight: 700; line-height: 32rpx; }
.review-badge.rejected { background: #fde8e8; color: #b3261e; }
.review-note { display: block; margin-top: 6rpx; color: #9a6a2a; font-size: 19rpx; line-height: 1.5; }

.feed-empty { padding-top: 60rpx; }
.load-more { padding: 26rpx; color: #7a89a3; font-size: 23rpx; text-align: center; }
.manager-row { display: flex; gap: 22rpx; margin-top: 12rpx; padding-top: 12rpx; border-top: 1rpx solid #f1f5fb; }
.manager-btn { color: #0b5bff; font-size: 22rpx; font-weight: 600; }
.post-action-trigger {padding:16rpx;margin:-16rpx;display:flex;align-items:center}
</style>
