<template>
  <view class="page circle-theme">
    <view v-if="loading" class="state-card">正在加载圈子…</view>
    <view v-else-if="error" class="state-card">
      <text class="state-title">圈子加载失败</text>
      <text class="state-copy">{{ error }}</text>
      <button class="state-btn" @click="load">重新加载</button>
    </view>

    <template v-else-if="circle">
      <view class="hero" :class="`tone-${circle.category || 'general'}`">
        <view class="hero-deco" />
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
          <view v-if="canPost" class="compose-btn" @click="openCompose">
            <CircleIcon class="compose-icon" name="plus-white" />
            <text>发布动态</text>
          </view>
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
              <view class="meta-item">
                <CircleIcon class="meta-icon" name="heart-coral" />
                <text>{{ post.like_count || 0 }}</text>
              </view>
              <view class="meta-item">
                <CircleIcon class="meta-icon" name="comment-muted" />
                <text>{{ post.comment_count || 0 }}</text>
              </view>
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
            <text v-if="member.role === 'owner' || member.role === 'admin'" class="owner-tag" :class="member.role">{{ member.role === 'owner' ? '圈主' : '管理员' }}</text>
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
import CircleIcon from '@/components/circle/CircleIcon.vue'

const auth = useAuthStore()
const id = ref('')
const circle = ref<Circle | null>(null)
const members = ref<Array<{ user_id: string | null; nickname: string; role: 'owner' | 'admin' | 'member' }>>([])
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
.page { min-height: 100vh; padding: 24rpx 28rpx 60rpx; box-sizing: border-box; }
.hero { position: relative; overflow: hidden; padding: 30rpx; border-radius: 34rpx; color: #fff; box-shadow: 0 20rpx 44rpx rgba(11, 122, 77, .18); }
.hero-deco { position: absolute; right: -56rpx; top: -64rpx; width: 188rpx; height: 188rpx; border-radius: 50%; background: rgba(255, 255, 255, .14); }
.tone-general { background: linear-gradient(135deg, #0b7a4d, #12a66a 62%, #4fca8f); }
.tone-study { background: linear-gradient(135deg, #0e8a99, #1aaabd 62%, #5fd0dc); }
.tone-sports { background: linear-gradient(135deg, #0b7a4d, #76c968 70%); }
.tone-music { background: linear-gradient(135deg, #c98a10, #f2b233 70%); }
.tone-tech { background: linear-gradient(135deg, #4c2f9e, #6a49bc 68%); }
.tone-life { background: linear-gradient(135deg, #d9482b, #f26b4e 70%); }
.hero-top { position: relative; z-index: 1; display: flex; align-items: center; justify-content: space-between; gap: 16rpx; }
.hero-name { min-width: 0; overflow: hidden; font-size: 36rpx; font-weight: 800; text-overflow: ellipsis; white-space: nowrap; }
.category-tag { flex: none; height: 36rpx; padding: 0 14rpx; border-radius: 999rpx; background: rgba(255, 255, 255, .22); font-size: 18rpx; line-height: 36rpx; }
.hero-desc { position: relative; z-index: 1; display: -webkit-box; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 3; margin-top: 12rpx; color: rgba(255, 255, 255, .88); font-size: 22rpx; line-height: 1.6; }
.hero-foot { position: relative; z-index: 1; display: flex; align-items: center; justify-content: space-between; margin-top: 16rpx; }
.member-count { color: rgba(255, 255, 255, .86); font-size: 20rpx; }
.join-btn { height: 60rpx; padding: 0 30rpx; border-radius: 999rpx; background: #fff; color: var(--tm-theme-brand-deep); font-size: 22rpx; font-weight: 700; line-height: 60rpx; }
.join-btn.joined { background: rgba(255, 255, 255, .22); color: #fff; }

.tabs { display: flex; gap: 10rpx; margin-top: 18rpx; padding: 8rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 999rpx; background: #fff; box-shadow: var(--tm-theme-shadow); }
.tab { display: flex; flex: 1; height: 64rpx; align-items: center; justify-content: center; gap: 8rpx; border-radius: 999rpx; color: var(--tm-theme-ink-3); font-size: 23rpx; }
.tab.active { background: var(--tm-theme-brand-soft); color: var(--tm-theme-brand-deep); font-weight: 700; }
.tab-count { font-size: 18rpx; opacity: .8; }

.feed { display: flex; margin-top: 18rpx; flex-direction: column; gap: 16rpx; }
.feed-action { display: flex; justify-content: flex-end; }
.compose-btn { display: inline-flex; height: 68rpx; padding: 0 28rpx; align-items: center; gap: 6rpx; border-radius: 999rpx; background: linear-gradient(135deg, #12a66a, #0b7a4d); color: #fff; font-size: 22rpx; font-weight: 700; box-shadow: 0 12rpx 26rpx rgba(11, 122, 77, .24); }
.compose-icon { width: 24rpx; height: 24rpx; }
.join-hint { color: var(--tm-theme-brand); font-size: 22rpx; }

.post-list { display: flex; flex-direction: column; gap: 16rpx; }
.post-card { display: flex; padding: 24rpx; flex-direction: column; gap: 12rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 30rpx; background: #fff; box-shadow: var(--tm-theme-shadow); }
.post-head { display: flex; align-items: center; gap: 14rpx; }
.post-avatar { display: flex; width: 60rpx; height: 60rpx; align-items: center; justify-content: center; flex: none; overflow: hidden; border-radius: 50%; background: #eaf7f0; color: #0b7a4d; font-size: 24rpx; font-weight: 700; }
.post-avatar image { width: 100%; height: 100%; }
.post-author { display: flex; flex-direction: column; gap: 4rpx; }
.post-author-row { display: flex; align-items: center; gap: 8rpx; }
.post-author-name { color: var(--tm-theme-ink); font-size: 23rpx; font-weight: 700; }
.verified-badge { height: 28rpx; padding: 0 10rpx; border-radius: 999rpx; background: var(--tm-theme-brand-soft); color: var(--tm-theme-brand-deep); font-size: 16rpx; line-height: 28rpx; }
.post-time { color: var(--tm-theme-ink-3); font-size: 18rpx; }
.post-title { color: var(--tm-theme-ink); font-size: 27rpx; font-weight: 700; line-height: 1.5; }
.post-topic { color: var(--tm-theme-brand); font-weight: 600; }
.post-badge { height: 28rpx; padding: 0 10rpx; margin-right: 8rpx; border-radius: 8rpx; font-size: 16rpx; font-weight: 700; line-height: 28rpx; }
.post-badge.pin { background: #fff0df; color: #b76a12; }
.post-badge.feature { background: #e4f8ef; color: #0b7a4d; }
.post-manage { margin-left: auto; color: var(--tm-theme-brand); font-weight: 600; }
.post-content { display: -webkit-box; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 3; color: var(--tm-theme-ink-2); font-size: 22rpx; line-height: 1.7; }
.post-images { display: flex; gap: 10rpx; }
.post-images image { width: 0; height: 186rpx; flex: 1; border-radius: 18rpx; background: var(--tm-theme-soft); }
.post-meta { display: flex; align-items: center; gap: 24rpx; color: var(--tm-theme-ink-3); font-size: 19rpx; }
.meta-item { display: inline-flex; align-items: center; gap: 5rpx; }
.meta-icon { width: 24rpx; height: 24rpx; }
.pin-expiry { color: #b76a12; }
.empty-card { display: flex; padding: 60rpx 30rpx; align-items: center; flex-direction: column; gap: 12rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 30rpx; background: #fff; }
.empty-title { color: var(--tm-theme-ink); font-size: 27rpx; font-weight: 700; }
.empty-text { color: var(--tm-theme-ink-3); font-size: 21rpx; }
.card { display: flex; margin-top: 18rpx; padding: 24rpx; flex-direction: column; gap: 18rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 30rpx; background: #fff; box-shadow: var(--tm-theme-shadow); }
.card-head { display: flex; align-items: center; justify-content: space-between; }
.section-title { color: var(--tm-theme-ink); font-size: 26rpx; font-weight: 800; }
.member-total { color: var(--tm-theme-ink-3); font-size: 19rpx; }
.member-list { display: flex; flex-direction: column; gap: 16rpx; }
.member { display: flex; align-items: center; gap: 16rpx; }
.avatar { display: flex; width: 58rpx; height: 58rpx; align-items: center; justify-content: center; border-radius: 50%; background: #eaf7f0; color: #0b7a4d; font-size: 23rpx; font-weight: 700; }
.member-name { flex: 1; color: var(--tm-theme-ink); font-size: 23rpx; }
.owner-tag { height: 32rpx; padding: 0 12rpx; border-radius: 999rpx; background: #fff1de; color: #a86912; font-size: 17rpx; line-height: 32rpx; }
.owner-tag.admin { background: var(--tm-theme-brand-soft); color: var(--tm-theme-brand-deep); }
.more-btn { padding: 10rpx 0 2rpx; color: var(--tm-theme-brand); font-size: 21rpx; text-align: center; }
.state-card { display: flex; margin-top: 100rpx; padding: 60rpx 30rpx; align-items: center; flex-direction: column; gap: 16rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 30rpx; background: #fff; color: var(--tm-theme-ink-3); }
.state-card.small { margin-top: 0; padding: 40rpx 30rpx; }
.state-title { color: var(--tm-theme-ink); font-size: 27rpx; font-weight: 700; }
.state-copy { color: var(--tm-theme-ink-3); font-size: 21rpx; text-align: center; }
.state-btn { margin-top: 10rpx; height: 68rpx; padding: 0 36rpx; border-radius: 999rpx; background: var(--tm-theme-brand); color: #fff; font-size: 22rpx; line-height: 68rpx; }
</style>
