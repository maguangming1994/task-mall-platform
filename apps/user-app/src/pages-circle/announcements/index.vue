<template>
  <view class="announce-page circle-theme">
    <view class="hero">
      <view class="hero-deco" />
      <text class="hero-kicker">CIRCLE · 圈公告</text>
      <text class="hero-title">{{ circleStore.circle?.name || '圈子公告' }}</text>
      <text class="hero-sub">圈主发布的公告会保留在这里，方便随时回看。</text>
    </view>

    <view v-if="loading" class="card">
      <view class="tm-skeleton skel-line" />
      <view class="tm-skeleton skel-line" />
    </view>

    <template v-else>
      <view v-if="circleStore.isManager" class="card mgr">
        <view class="mgr-head">
          <view class="mgr-title-row">
            <CircleIcon class="mgr-icon" name="megaphone-amber" />
            <text class="mgr-title">公告已读</text>
          </view>
          <text class="mgr-meta">{{ readsSummary }}</text>
        </view>
        <view class="mgr-actions">
          <button class="mgr-btn" :loading="loadingReads" @click="toggleUnread">查看未读成员</button>
          <button
            class="mgr-btn primary"
            :loading="reminding"
            :disabled="!reads || reads.unread_count === 0"
            @click="remindUnread"
          >一键提醒</button>
        </view>
        <view v-if="unreadVisible" class="unread-list">
          <view v-for="member in reads?.items || []" :key="member.user_id || member.nickname" class="unread-item">
            <text class="unread-name">{{ member.nickname }}</text>
            <text class="unread-meta">{{ member.last_active_at ? `最近活跃 ${member.last_active_at.slice(5, 16)}` : '暂无活跃记录' }}</text>
          </view>
          <text v-if="!reads?.items.length" class="unread-empty">所有成员都看过最新公告了。</text>
          <button v-if="reads?.pagination.has_more" class="load-more" :loading="loadingReads" @click="loadMoreUnread">加载更多未读</button>
        </view>
      </view>

      <view v-if="!items.length" class="card empty">圈主还没有发布公告。</view>
      <view v-for="(item, index) in items" :key="item.id || `legacy-${index}`" class="card announce">
        <view class="announce-head">
          <text class="announce-time">{{ formatTime(item.created_at) }}</text>
          <text v-if="index === 0 && unread" class="new-badge">新</text>
        </view>
        <text class="announce-content">{{ item.content }}</text>
        <text v-if="item.publisher" class="announce-publisher">发布人：{{ item.publisher.nickname }}</text>
      </view>
      <button v-if="hasMore" class="load-more wide" :loading="loadingMore" @click="loadMore">加载更多</button>
    </template>
  </view>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import {
  getCircleAnnouncementReads,
  listCircleAnnouncements,
  markCircleAnnouncementsRead,
  remindCircleAnnouncement,
  type CircleAnnouncementItem,
  type CircleAnnouncementReadResult,
} from '@/api/circles'
import { useAuthStore } from '@/stores/auth'
import { useCircleStore } from '@/stores/circle'
import { ensureCircleEntry } from '@/utils/circleGuard'
import CircleIcon from '@/components/circle/CircleIcon.vue'

const auth = useAuthStore()
const circleStore = useCircleStore()
const loading = ref(true)
const loadingMore = ref(false)
const unread = ref(false)
const items = ref<CircleAnnouncementItem[]>([])
const page = ref(1)
const hasMore = ref(false)
const reads = ref<CircleAnnouncementReadResult | null>(null)
const unreadVisible = ref(false)
const loadingReads = ref(false)
const reminding = ref(false)

const readsSummary = computed(() => {
  if (!reads.value) return '加载中…'
  return `已读 ${reads.value.read_count}/${reads.value.total} · 未读 ${reads.value.unread_count}`
})

onLoad(() => {
  if (!ensureCircleEntry()) return
  void load()
})

async function load() {
  const circle = circleStore.circle
  if (!circle) return
  loading.value = true
  try {
    const result = await listCircleAnnouncements(circle.id, { page: 1 }, auth.accessToken || null)
    items.value = result.items
    unread.value = result.unread
    page.value = result.pagination.page
    hasMore.value = result.pagination.has_more
    await markRead()
    void loadReads()
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '公告加载失败', icon: 'none' })
  } finally {
    loading.value = false
  }
}

/** 未读明细仅圈主与管理员可见，用于点名提醒 */
async function loadReads() {
  const circle = circleStore.circle
  if (!circle || !auth.accessToken || !circleStore.isManager) return
  loadingReads.value = true
  try {
    reads.value = await getCircleAnnouncementReads(auth.accessToken, circle.id, { page: 1, page_size: 20 })
  } catch {
    reads.value = null
  } finally {
    loadingReads.value = false
  }
}

function toggleUnread() {
  unreadVisible.value = !unreadVisible.value
  if (unreadVisible.value && !reads.value) void loadReads()
}

async function loadMoreUnread() {
  const circle = circleStore.circle
  const current = reads.value
  if (!circle || !auth.accessToken || !current || !current.pagination.has_more || loadingReads.value) return
  loadingReads.value = true
  try {
    const next = await getCircleAnnouncementReads(auth.accessToken, circle.id, {
      page: current.pagination.page + 1,
      page_size: current.pagination.page_size,
    })
    reads.value = { ...next, items: [...current.items, ...next.items] }
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '未读成员加载失败', icon: 'none' })
  } finally {
    loadingReads.value = false
  }
}

async function remindUnread() {
  const circle = circleStore.circle
  if (!circle || !auth.accessToken || reminding.value) return
  reminding.value = true
  try {
    const result = await remindCircleAnnouncement(auth.accessToken, circle.id)
    uni.showToast({ title: `已提醒 ${result.notified_count} 人`, icon: 'none' })
    unreadVisible.value = true
    await loadReads()
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '提醒失败，请稍后重试', icon: 'none' })
  } finally {
    reminding.value = false
  }
}

async function loadMore() {
  const circle = circleStore.circle
  if (!circle || loadingMore.value) return
  loadingMore.value = true
  try {
    const result = await listCircleAnnouncements(
      circle.id,
      { page: page.value + 1 },
      auth.accessToken || null,
    )
    items.value = [...items.value, ...result.items]
    page.value = result.pagination.page
    hasMore.value = result.pagination.has_more
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '公告加载失败', icon: 'none' })
  } finally {
    loadingMore.value = false
  }
}

async function markRead() {
  const circle = circleStore.circle
  if (!circle || !unread.value || !auth.accessToken) return
  try {
    await markCircleAnnouncementsRead(auth.accessToken, circle.id)
    unread.value = false
  } catch {
    // 已读上报失败不阻断浏览，下次进入会再次尝试
  }
}

function formatTime(value: string | null) {
  if (!value) return ''
  return value.slice(0, 16)
}
</script>

<style scoped>
.announce-page { min-height: 100vh; padding: 28rpx 28rpx 60rpx; box-sizing: border-box; }
.hero { position: relative; overflow: hidden; padding: 30rpx 30rpx 32rpx; border-radius: 34rpx; background: linear-gradient(135deg, #0b7a4d, #12a66a 58%, #4fca8f); color: #fff; box-shadow: 0 20rpx 44rpx rgba(11, 122, 77, .2); }
.hero-deco { position: absolute; right: -50rpx; bottom: -64rpx; width: 176rpx; height: 176rpx; border-radius: 50%; background: rgba(255, 219, 77, .18); }
.hero-kicker { position: relative; z-index: 1; display: inline-flex; height: 34rpx; padding: 0 14rpx; align-items: center; border-radius: 999rpx; background: rgba(255, 255, 255, .18); font-size: 17rpx; font-weight: 700; letter-spacing: .08em; }
.hero-title { position: relative; z-index: 1; display: block; margin-top: 14rpx; font-size: 38rpx; font-weight: 800; }
.hero-sub { position: relative; z-index: 1; display: block; margin-top: 8rpx; color: rgba(255, 255, 255, .82); font-size: 21rpx; line-height: 1.6; }

.card { margin-top: 18rpx; padding: 24rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 30rpx; background: #fff; box-shadow: var(--tm-theme-shadow); }
.card.empty { color: var(--tm-theme-ink-3); font-size: 22rpx; text-align: center; }
.mgr-head { display: flex; align-items: center; justify-content: space-between; gap: 12rpx; }
.mgr-title-row { display: flex; align-items: center; gap: 8rpx; }
.mgr-icon { width: 28rpx; height: 28rpx; }
.mgr-title { color: var(--tm-theme-ink); font-size: 25rpx; font-weight: 800; }
.mgr-meta { color: var(--tm-theme-ink-3); font-size: 19rpx; }
.mgr-actions { display: flex; gap: 14rpx; margin-top: 16rpx; }
.mgr-btn { flex: 1; height: 64rpx; margin: 0; border: 1rpx solid var(--tm-theme-line); border-radius: 18rpx; background: #fff; color: var(--tm-theme-ink-2); font-size: 21rpx; line-height: 62rpx; }
.mgr-btn.primary { border-color: var(--tm-theme-brand); background: var(--tm-theme-brand); color: #fff; font-weight: 700; }
.mgr-btn[disabled] { opacity: .5; }
.unread-list { display: flex; flex-direction: column; gap: 12rpx; margin-top: 16rpx; padding: 16rpx 18rpx; border-radius: 20rpx; background: var(--tm-theme-soft); }
.unread-item { display: flex; align-items: center; justify-content: space-between; }
.unread-name { color: var(--tm-theme-ink); font-size: 21rpx; font-weight: 600; }
.unread-meta { color: var(--tm-theme-ink-3); font-size: 18rpx; }
.unread-empty { color: var(--tm-theme-ink-3); font-size: 20rpx; }
.announce-head { display: flex; align-items: center; justify-content: space-between; }
.announce-time { color: var(--tm-theme-ink-3); font-size: 19rpx; }
.new-badge { height: 30rpx; padding: 0 12rpx; border-radius: 999rpx; background: #f26b4e; color: #fff; font-size: 16rpx; font-weight: 700; line-height: 30rpx; }
.announce-content { display: block; margin-top: 14rpx; color: var(--tm-theme-ink); font-size: 24rpx; line-height: 1.7; white-space: pre-wrap; }
.announce-publisher { display: block; margin-top: 14rpx; color: var(--tm-theme-ink-3); font-size: 19rpx; }
.load-more { height: 62rpx; margin-top: 16rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 16rpx; background: #fff; color: var(--tm-theme-ink-3); font-size: 20rpx; line-height: 60rpx; }
.load-more.wide { height: 76rpx; margin-top: 20rpx; border-radius: 20rpx; font-size: 22rpx; line-height: 74rpx; }
.skel-line { height: 40rpx; margin-top: 18rpx; border-radius: 12rpx; }
</style>
