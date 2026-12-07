<template>
  <view class="page">
    <view v-if="loading" class="state-card">正在加载圈子…</view>
    <view v-else-if="error" class="state-card">
      <text class="state-title">圈子加载失败</text>
      <text class="state-copy">{{ error }}</text>
      <button class="state-btn" @click="load">重新加载</button>
    </view>

    <template v-else-if="circle">
      <view class="hero" :class="`tone-${circle.category || 'general'}`">
        <view class="hero-top">
          <text class="hero-name">{{ circle.name }}</text>
          <text class="category-tag">{{ categoryLabel(circle.category) }}</text>
        </view>
        <text class="hero-desc">{{ circle.description || '暂无简介' }}</text>
        <view class="hero-foot">
          <text class="member-count">{{ circle.member_count }} 位成员 · {{ circle.post_count ?? postsTotal }} 条动态</text>
          <view :class="['join-btn', circle.joined_by_me ? 'joined' : '']" @click="toggleJoin">
            {{ circle.joined_by_me ? (circle.my_role === 'owner' ? '圈主' : '已加入') : '加入圈子' }}
          </view>
        </view>
      </view>

      <view class="tabs">
        <view :class="['tab', { active: activeTab === 'posts' }]" @click="activeTab = 'posts'">
          <text class="tab-label">动态</text>
          <text class="tab-count">{{ circle.post_count ?? postsTotal }}</text>
        </view>
        <view :class="['tab', { active: activeTab === 'members' }]" @click="activeTab = 'members'">
          <text class="tab-label">成员</text>
          <text class="tab-count">{{ circle.member_count }}</text>
        </view>
      </view>

      <view v-if="activeTab === 'posts'" class="feed">
        <view class="feed-action">
          <button v-if="canPost" class="compose-btn" @click="openCompose">＋ 发布动态</button>
          <text v-else class="join-hint" @click="toggleJoin">加入圈子后即可发布动态</text>
        </view>

        <view v-if="postsLoading" class="state-card small">正在加载动态…</view>
        <view v-else-if="postsError" class="state-card small">
          <text class="state-title">动态加载失败</text>
          <text class="state-copy">{{ postsError }}</text>
          <button class="state-btn" @click="loadPosts(true)">重新加载</button>
        </view>
        <view v-else-if="!posts.length" class="empty-card">
          <text class="empty-title">还没有动态</text>
          <text class="empty-text">成为第一个在圈子里分享的同学</text>
        </view>
        <view v-else class="post-list">
          <view v-for="post in posts" :key="post.id" class="post-card" @click="openPost(post.id)">
            <view class="post-head">
              <view class="post-avatar">
                <image v-if="post.author.avatar_url" :src="post.author.avatar_url" mode="aspectFill" />
                <text v-else>{{ avatarText(post.author.nickname) }}</text>
              </view>
              <view class="post-author">
                <view class="post-author-row">
                  <text class="post-author-name">{{ post.author.nickname }}</text>
                  <text v-if="post.author.verified" class="verified-badge">校园认证</text>
                </view>
                <text class="post-time">{{ formatRelativeTime(post.published_at || post.created_at) }}</text>
              </view>
            </view>
            <text class="post-title"><text v-if="post.is_pinned" class="post-badge pin">置顶</text><text v-if="post.is_featured" class="post-badge feature">精华</text><text class="post-topic">#{{ post.category_label }}</text> {{ post.title }}</text>
            <text class="post-content">{{ post.content }}</text>
            <view v-if="postImages(post).length" class="post-images">
              <image
                v-for="(image, imageIndex) in postImages(post).slice(0, 3)"
                :key="image.file_id"
                :src="communityAttachmentUrl(image)"
                mode="aspectFill"
                @click.stop="previewImages(post, imageIndex)"
              />
            </view>
            <view class="post-meta">
              <text>♡ {{ post.like_count || 0 }}</text>
              <text>💬 {{ post.comment_count || 0 }}</text>
              <text v-if="post.is_pinned" class="pin-expiry">{{ pinExpiryLabel(post) }}</text>
              <text v-else-if="post.is_featured && post.circle_featured_until" class="pin-expiry">精华至 {{ formatDate(post.circle_featured_until) }}</text>
              <text v-if="isOwner" class="post-manage" @click.stop="managePost(post)">管理</text>
            </view>
          </view>
          <view v-if="postsHasMore" class="more-btn" @click="loadMorePosts">
            {{ postsLoadingMore ? '加载中…' : '加载更多动态' }}
          </view>
        </view>
      </view>

      <view v-else class="card">
        <view class="card-head">
          <text class="section-title">圈子成员</text>
          <text class="member-total">共 {{ circle.member_count }} 人</text>
        </view>
        <view v-if="members.length" class="member-list">
          <view v-for="member in members" :key="member.user_id || member.nickname" class="member">
            <view class="avatar">{{ member.nickname.slice(0, 1) }}</view>
            <text class="member-name">{{ member.nickname }}</text>
            <text v-if="member.role === 'owner'" class="owner-tag">圈主</text>
          </view>
        </view>
        <text v-else class="empty-text">还没有成员，快来成为第一个加入的人</text>
        <view v-if="hasMore" class="more-btn" @click="loadMoreMembers">加载更多成员</view>
      </view>
    </template>
  </view>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { onLoad, onPullDownRefresh, onShow } from '@dcloudio/uni-app'
import { getCircle, highlightCirclePost, joinCircle, leaveCircle, listCircleMembers, type Circle } from '@/api/circles'
import { communityAttachmentUrl, listCircleCommunityPosts, type CommunityAttachment, type CommunityPost } from '@/api/community'
import { formatDate, formatRelativeTime } from '@/utils/dateTime'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'

const auth = useAuthStore()
const id = ref('')
const circle = ref<Circle | null>(null)
const members = ref<Array<{ user_id: string | null; nickname: string; role: 'owner' | 'member' }>>([])
const loading = ref(true)
const error = ref('')
const page = ref(1)
const total = ref(0)
const acting = ref(false)
const activeTab = ref<'posts' | 'members'>('posts')

const posts = ref<CommunityPost[]>([])
const postsPage = ref(1)
const postsTotal = ref(0)
const postsLoading = ref(false)
const postsLoadingMore = ref(false)
const postsError = ref('')

const hasMore = computed(() => members.value.length < total.value)
const postsHasMore = computed(() => posts.value.length < postsTotal.value)
const canPost = computed(() => circle.value?.can_post ?? circle.value?.joined_by_me ?? false)
const isOwner = computed(() => circle.value?.my_role === 'owner')

const categories: Record<string, string> = {
  general: '综合',
  study: '学习',
  sports: '运动',
  music: '音乐',
  tech: '科技',
  life: '生活',
}

onLoad((options?: Record<string, string | undefined>) => {
  id.value = options?.id ?? ''
  void load()
})

let firstShow = true
onShow(() => {
  if (firstShow) {
    firstShow = false
    return
  }
  if (!id.value) return
  void refreshCircle()
  if (activeTab.value === 'posts') void loadPosts(true)
})

onPullDownRefresh(async () => {
  if (!id.value) {
    uni.stopPullDownRefresh()
    return
  }
  try {
    await refreshCircle()
    if (activeTab.value === 'posts') await loadPosts(true)
    else await reloadMembers()
  } finally {
    uni.stopPullDownRefresh()
  }
})

async function refreshCircle() {
  try {
    const result = await getCircle(id.value, auth.accessToken)
    circle.value = circle.value ? { ...circle.value, ...result, members: circle.value.members } : result
  } catch {
    // 静默失败，保留当前页面内容。
  }
}

async function load() {
  if (!id.value) {
    error.value = '缺少圈子编号'
    loading.value = false
    return
  }
  loading.value = true
  error.value = ''
  try {
    const result = await getCircle(id.value, auth.accessToken)
    circle.value = result
    members.value = result.members ?? []
    total.value = result.member_count
    page.value = 1
    await loadPosts(true)
  } catch (err) {
    error.value = err instanceof Error ? err.message : '圈子不存在或已下架'
  } finally {
    loading.value = false
  }
}

async function loadPosts(reset = false) {
  if (!id.value || postsLoading.value) return
  postsLoading.value = true
  postsError.value = ''
  try {
    const target = reset ? 1 : postsPage.value + 1
    const result = await listCircleCommunityPosts(id.value, target, 10, auth.accessToken)
    posts.value = reset ? result.items : [...posts.value, ...result.items]
    postsPage.value = target
    postsTotal.value = result.pagination.total
  } catch (err) {
    postsError.value = err instanceof Error ? err.message : '动态加载失败'
  } finally {
    postsLoading.value = false
  }
}

async function loadMorePosts() {
  if (postsLoadingMore.value || !postsHasMore.value) return
  postsLoadingMore.value = true
  try {
    const next = postsPage.value + 1
    const result = await listCircleCommunityPosts(id.value, next, 10, auth.accessToken)
    posts.value = [...posts.value, ...result.items]
    postsPage.value = next
    postsTotal.value = result.pagination.total
  } catch (err) {
    uni.showToast({ title: err instanceof Error ? err.message : '动态加载失败', icon: 'none' })
  } finally {
    postsLoadingMore.value = false
  }
}

async function loadMoreMembers() {
  const next = page.value + 1
  try {
    const result = await listCircleMembers(id.value, { page: next, page_size: 20 }, auth.accessToken)
    members.value = [...members.value, ...result.items]
    total.value = result.pagination.total
    page.value = next
  } catch (err) {
    uni.showToast({ title: err instanceof Error ? err.message : '成员加载失败', icon: 'none' })
  }
}

async function reloadMembers() {
  try {
    const result = await listCircleMembers(id.value, { page: 1, page_size: 20 }, auth.accessToken)
    members.value = result.items
    total.value = result.pagination.total
    page.value = 1
  } catch {
    // 下拉刷新失败时保留当前成员列表。
  }
}

async function toggleJoin() {
  if (!circle.value || acting.value) return
  if (!auth.isAuthenticated) return navigateToLogin(`/pages/circles-detail/index?id=${id.value}`)
  if (circle.value.joined_by_me) {
    if (circle.value.my_role === 'owner') {
      uni.showToast({ title: '圈主不能退出圈子', icon: 'none' })
      return
    }
  }
  acting.value = true
  try {
    const updated = circle.value.joined_by_me
      ? await leaveCircle(auth.accessToken, circle.value.id)
      : await joinCircle(auth.accessToken, circle.value.id)
    circle.value = { ...circle.value, ...updated, members: circle.value.members, my_role: updated.joined_by_me ? (circle.value.my_role ?? 'member') : null }
    if (!updated.joined_by_me) {
      members.value = members.value.filter((member) => member.user_id !== auth.user?.id)
    } else if (auth.user) {
      members.value = [{ user_id: auth.user.id, nickname: auth.user.nickname, role: 'member' }, ...members.value]
    }
    total.value = updated.member_count
  } catch (err) {
    uni.showToast({ title: err instanceof Error ? err.message : '操作失败', icon: 'none' })
  } finally {
    acting.value = false
  }
}

function openCompose() {
  if (!circle.value) return
  const name = encodeURIComponent(circle.value.name)
  uni.navigateTo({ url: `/pages/community-compose/index?circle_id=${encodeURIComponent(circle.value.id)}&circle_name=${name}` })
}

function openPost(postId: string) {
  uni.navigateTo({ url: `/pages/community-detail/index?id=${encodeURIComponent(postId)}` })
}

function managePost(post: CommunityPost) {
  if (!isOwner.value || !auth.accessToken) return
  const itemList = [post.is_pinned ? '取消置顶' : '置顶动态', post.is_featured ? '取消精华' : '设为精华']
  if (post.is_pinned) itemList.push('置顶上移', '置顶下移')
  uni.showActionSheet({
    itemList,
    success: async ({ tapIndex }) => {
      try {
        if (tapIndex === 2) {
          await movePin(post, 'up')
          return
        }
        if (tapIndex === 3) {
          await movePin(post, 'down')
          return
        }
        await highlightCirclePost(
          auth.accessToken as string,
          id.value,
          post.id,
          tapIndex === 0 ? { pinned: !post.is_pinned } : { featured: !post.is_featured },
        )
        uni.showToast({ title: '已更新', icon: 'none' })
        await loadPosts(true)
      } catch (err) {
        uni.showToast({ title: err instanceof Error ? err.message : '操作失败', icon: 'none' })
      }
    },
  })
}

/** 按当前置顶列表顺序上移/下移，并批量写回从高到低的置顶排序值。 */
async function movePin(post: CommunityPost, direction: 'up' | 'down') {
  const pinned = posts.value.filter((item) => item.is_pinned)
  const index = pinned.findIndex((item) => item.id === post.id)
  const target = direction === 'up' ? index - 1 : index + 1
  if (index < 0 || target < 0 || target >= pinned.length) {
    uni.showToast({ title: direction === 'up' ? '已经在最前面' : '已经在最后面', icon: 'none' })
    return
  }
  const reordered = [...pinned]
  const [moved] = reordered.splice(index, 1)
  reordered.splice(target, 0, moved as CommunityPost)
  try {
    await Promise.all(
      reordered.map((item, position) =>
        highlightCirclePost(auth.accessToken as string, id.value, item.id, { pin_order: reordered.length - position }),
      ),
    )
    uni.showToast({ title: '置顶顺序已更新', icon: 'none' })
    await loadPosts(true)
  } catch (err) {
    uni.showToast({ title: err instanceof Error ? err.message : '排序失败', icon: 'none' })
  }
}

function pinExpiryLabel(post: CommunityPost) {
  return post.circle_pinned_until ? `置顶至 ${formatDate(post.circle_pinned_until)}` : '长期置顶'
}

function postImages(post: CommunityPost): CommunityAttachment[] {
  return post.attachments.filter((item) => item.type === 'image' && item.url)
}

function previewImages(post: CommunityPost, current: number) {
  const urls = postImages(post).map((item) => communityAttachmentUrl(item)).filter(Boolean)
  if (urls.length) uni.previewImage({ urls, current })
}

function avatarText(name: string) {
  return (name || '同').trim().slice(0, 1)
}

function categoryLabel(value: string) {
  return categories[value] ?? value
}
</script>

<style scoped>
.page { min-height: 100vh; background: #f6f9f9; padding: 24rpx 28rpx 60rpx; box-sizing: border-box; }
.hero { border-radius: 28rpx; padding: 32rpx; color: #fff; display: flex; flex-direction: column; gap: 14rpx; box-shadow: 0 18rpx 40rpx rgba(15, 23, 42, 0.18); }
.tone-general { background: linear-gradient(135deg, #7c3aed, #a78bfa); }
.tone-study { background: linear-gradient(135deg, #1d4ed8, #38bdf8); }
.tone-sports { background: linear-gradient(135deg, #0f766e, #34d399); }
.tone-music { background: linear-gradient(135deg, #db2777, #f472b6); }
.tone-tech { background: linear-gradient(135deg, #0f172a, #475569); }
.tone-life { background: linear-gradient(135deg, #ea580c, #fbbf24); }
.hero-top { display: flex; align-items: center; justify-content: space-between; gap: 16rpx; }
.hero-name { font-size: 36rpx; font-weight: 700; }
.category-tag { font-size: 22rpx; background: rgba(255, 255, 255, 0.22); border-radius: 999rpx; padding: 4rpx 16rpx; }
.hero-desc { font-size: 25rpx; opacity: 0.9; line-height: 1.6; }
.hero-foot { display: flex; align-items: center; justify-content: space-between; margin-top: 4rpx; }
.member-count { font-size: 25rpx; opacity: 0.9; }
.join-btn { background: #fff; color: #7c3aed; font-size: 26rpx; padding: 12rpx 36rpx; border-radius: 999rpx; font-weight: 600; }
.join-btn.joined { background: rgba(255, 255, 255, 0.22); color: #fff; }
.tabs { display: flex; gap: 12rpx; margin-top: 22rpx; background: #fff; border-radius: 999rpx; padding: 8rpx; box-shadow: 0 8rpx 24rpx rgba(15, 23, 42, 0.05); }
.tab { flex: 1; display: flex; align-items: center; justify-content: center; gap: 8rpx; padding: 16rpx 0; border-radius: 999rpx; font-size: 27rpx; color: #64748b; }
.tab.active { background: #f3e8ff; color: #7c3aed; font-weight: 600; }
.tab-count { font-size: 22rpx; opacity: 0.8; }
.feed { margin-top: 20rpx; display: flex; flex-direction: column; gap: 18rpx; }
.feed-action { display: flex; justify-content: flex-end; }
.compose-btn { margin: 0; background: linear-gradient(135deg, #7c3aed, #a78bfa); color: #fff; font-size: 26rpx; border-radius: 999rpx; padding: 0 34rpx; height: 68rpx; line-height: 68rpx; }
.join-hint { font-size: 25rpx; color: #7c3aed; padding: 12rpx 0; }
.post-list { display: flex; flex-direction: column; gap: 18rpx; }
.post-card { background: #fff; border-radius: 24rpx; padding: 26rpx; display: flex; flex-direction: column; gap: 14rpx; box-shadow: 0 10rpx 30rpx rgba(15, 23, 42, 0.05); }
.post-head { display: flex; align-items: center; gap: 16rpx; }
.post-avatar { width: 64rpx; height: 64rpx; border-radius: 50%; background: #f3e8ff; color: #7c3aed; display: flex; align-items: center; justify-content: center; font-size: 26rpx; font-weight: 600; overflow: hidden; }
.post-avatar image { width: 100%; height: 100%; }
.post-author { display: flex; flex-direction: column; gap: 4rpx; }
.post-author-row { display: flex; align-items: center; gap: 8rpx; }
.post-author-name { font-size: 27rpx; font-weight: 600; color: #0f172a; }
.verified-badge { font-size: 20rpx; color: #1d4ed8; background: #dbeafe; border-radius: 999rpx; padding: 2rpx 10rpx; }
.post-time { font-size: 22rpx; color: #94a3b8; }
.post-title { font-size: 30rpx; font-weight: 600; color: #0f172a; line-height: 1.5; }
.post-topic { color: #7c3aed; font-weight: 500; }
.post-badge { font-size: 20rpx; border-radius: 6rpx; padding: 2rpx 10rpx; margin-right: 8rpx; font-weight: 600; }
.post-badge.pin { color: #dc2626; background: #fee2e2; }
.post-badge.feature { color: #b45309; background: #fef3c7; }
.post-manage { margin-left: auto; color: #7c3aed; font-weight: 500; }
.post-content { font-size: 26rpx; color: #475569; line-height: 1.7; display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; }
.post-images { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10rpx; }
.post-images image { width: 100%; height: 190rpx; border-radius: 14rpx; background: #f1f5f9; }
.post-meta { display: flex; gap: 28rpx; font-size: 23rpx; color: #94a3b8; }
.pin-expiry { color: #dc2626; }
.empty-card { background: #fff; border-radius: 24rpx; padding: 60rpx 30rpx; display: flex; flex-direction: column; align-items: center; gap: 12rpx; box-shadow: 0 10rpx 30rpx rgba(15, 23, 42, 0.05); }
.empty-title { font-size: 29rpx; font-weight: 600; color: #0f172a; }
.card { background: #fff; border-radius: 24rpx; padding: 28rpx; margin-top: 22rpx; display: flex; flex-direction: column; gap: 18rpx; box-shadow: 0 10rpx 30rpx rgba(15, 23, 42, 0.05); }
.card-head { display: flex; align-items: center; justify-content: space-between; }
.section-title { font-size: 29rpx; font-weight: 600; color: #0f172a; }
.member-total { font-size: 23rpx; color: #94a3b8; }
.member-list { display: flex; flex-direction: column; gap: 16rpx; }
.member { display: flex; align-items: center; gap: 16rpx; }
.avatar { width: 60rpx; height: 60rpx; border-radius: 50%; background: #f3e8ff; color: #7c3aed; display: flex; align-items: center; justify-content: center; font-size: 26rpx; font-weight: 600; }
.member-name { font-size: 27rpx; color: #0f172a; flex: 1; }
.owner-tag { font-size: 22rpx; color: #b45309; background: #fef3c7; border-radius: 999rpx; padding: 4rpx 14rpx; }
.empty-text { font-size: 25rpx; color: #94a3b8; }
.more-btn { text-align: center; font-size: 25rpx; color: #7c3aed; padding: 16rpx 0 4rpx; }
.state-card { margin-top: 120rpx; background: #fff; border-radius: 24rpx; padding: 60rpx 30rpx; display: flex; flex-direction: column; align-items: center; gap: 16rpx; color: #64748b; }
.state-card.small { margin-top: 0; padding: 40rpx 30rpx; }
.state-title { font-size: 30rpx; font-weight: 600; color: #0f172a; }
.state-copy { font-size: 25rpx; color: #94a3b8; text-align: center; }
.state-btn { margin-top: 10rpx; background: #7c3aed; color: #fff; border-radius: 999rpx; font-size: 26rpx; padding: 0 40rpx; height: 72rpx; line-height: 72rpx; }
</style>