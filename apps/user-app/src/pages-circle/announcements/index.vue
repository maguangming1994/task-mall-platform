<template>
  <view class="announce-page circle-theme circle-admin">
    <image class="admin-sky" src="/static/circle-ui/02/hero.png" mode="scaleToFill" />
    <view class="hero">

      <text class="hero-title">{{ circleStore.circle?.name || '圈子公告' }}</text>
      <view class="notice-identity">
        <image :src="circleStore.circle?.cover_url || '/static/circle-ui/01/cover_campus.png'" mode="aspectFill" />
        <text>{{ circleStore.circle?.member_count ?? 0 }} 位成员</text>
      </view>
      <view v-if="circleStore.isManager && !items.length" class="admin-action" @click="openWorkbench">发布公告 ›</view>
    </view>

    <view v-if="loading" class="card">
      <view class="tm-skeleton skel-line" />
      <view class="tm-skeleton skel-line" />
    </view>

    <template v-else>
      <view v-if="circleStore.isManager && items.length" class="card mgr">
        <view class="mgr-head">
          <view class="mgr-title-row">
            <CircleIcon class="mgr-icon" name="megaphone-amber" />
            <text class="mgr-title">{{ unreadVisible ? '公告已读' : '圈公告' }}</text>
          </view>
          <view v-if="!unreadVisible" class="admin-action" @click="openWorkbench">发布公告 ›</view>
          <text v-else class="mgr-meta" @click="toggleUnread">‹ 返回公告</text>
        </view>
        <view v-if="items.length" class="latest-notice">
          <image src="/static/circle-ui/02/cal_checkin.png" mode="aspectFit" />
          <view class="latest-copy"><text class="latest-title">最新公告</text><text>{{ items[0].content }}</text>
            <text class="latest-by">{{ items[0].publisher?.nickname || '圈公告' }} · {{ formatTime(items[0].created_at) }}</text>
          </view>
        </view>
        <text v-if="!unreadVisible" class="read-caption">{{ readsSummary }}</text>
        <view v-if="reads && reads.total" class="read-bar">
          <view :style="{width: Math.min(100, reads.read_count * 100 / reads.total) + '%'}" />
        </view>
        <view class="mgr-actions" :class="{ expanded: unreadVisible }">
          <button v-if="!unreadVisible" class="mgr-btn" :loading="loadingReads" @click="toggleUnread">查看已读与未读 ›</button>
          <button
            class="mgr-btn primary"
            :loading="reminding"
            :disabled="!reads || reads.unread_count === 0"
            @click="remindUnread"
          >一键提醒未读成员</button>
        </view>
        <view v-if="unreadVisible" class="unread-list">
          <view class="read-tabs">
            <text :class="{ selected: readStatus === 'read' }" @click="selectReads('read')">已读 {{ reads?.read_count ?? '…' }} 人</text>
            <text :class="{ selected: readStatus === 'unread' }" @click="selectReads('unread')">未读 {{ reads?.unread_count ?? '…' }} 人</text>
          </view>
          <view v-for="member in reads?.items || []" :key="member.user_id || member.nickname" class="unread-item">
            <view class="read-avatar"><CircleFace :seed="member.nickname" /></view>
            <view class="read-copy">
              <text class="unread-name">{{ member.nickname }}</text>
            <text class="unread-meta">{{ member.last_active_at ? `最近活跃 ${member.last_active_at.slice(5, 16)}` : '暂无活跃记录' }}</text>
            </view>
            <text class="read-state">{{ readStatus === 'read' ? '已读' : '未读' }}</text>
          </view>
          <text v-if="!reads?.items.length" class="unread-empty">{{ loadingReads ? '正在查询…' : reads ? (readStatus === 'read' ? '暂时无人阅读' : '暂无未读成员') : '暂时无法获取名单' }}</text>
          <button v-if="reads?.pagination.has_more" class="load-more" :loading="loadingReads" @click="loadMoreUnread">加载更多成员</button>
        </view>
      </view>

      <template v-if="!unreadVisible">
      <view v-if="!items.length" class="card empty">圈主还没有发布公告。</view>
      <view v-if="items.length > (circleStore.isManager ? 1 : 0)" class="history-label">{{ circleStore.isManager ? '历史公告' : '全部公告' }}</view>
      <view v-for="(item, index) in (circleStore.isManager ? items.slice(1) : items)" :key="item.id || `legacy-${index}`" class="card announce">
        <image class="history-art" src="/static/circle-ui/02/megaphone.png" mode="aspectFit" />
        <view class="announce-head">
          <text class="announce-time">{{ formatTime(item.created_at) }}</text>
          <text v-if="!circleStore.isManager && index === 0 && unread" class="new-badge">新</text>
        </view>
        <text class="announce-content">{{ item.content }}</text>
        <text v-if="item.publisher" class="announce-publisher">发布人：{{ item.publisher.nickname }}</text>
      </view>
      <button v-if="hasMore" class="load-more wide" :loading="loadingMore" @click="loadMore">加载更多</button>
      </template>
    </template>
    <CircleTabBar />
  </view>
</template>

<script setup lang="ts">
import CircleFace from '@/components/circle/CircleFace.vue'
import { computed, ref } from 'vue'
import { onShow } from '@dcloudio/uni-app'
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
import CircleTabBar from '@/components/circle/CircleTabBar.vue'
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
const readStatus = ref<'read' | 'unread'>('unread')
function selectReads(status: 'read' | 'unread') {
  if (loadingReads.value || status === readStatus.value) return
  readStatus.value = status
  reads.value = null
  void loadReads()
}
const unreadVisible = ref(false)
const loadingReads = ref(false)
const reminding = ref(false)

const readsSummary = computed(() => {
  if (!reads.value) return loadingReads.value ? '加载中…' : '暂无阅读数据'
  return `已读 ${reads.value.read_count}/${reads.value.total} · 未读 ${reads.value.unread_count}`
})

onShow(() => {
  if (!ensureCircleEntry()) return
  void load()
})

async function load() {
  const circle = circleStore.circle
  if (!circle) return
  if (!circleStore.isManager) unreadVisible.value = false
  loading.value = true
  try {
    const result = await listCircleAnnouncements(circle.id, { page: 1 }, auth.accessToken || null)
    items.value = result.items
    if (!result.items.length) unreadVisible.value = false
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
    reads.value = await getCircleAnnouncementReads(auth.accessToken, circle.id, { status: readStatus.value, page: 1, page_size: 20 })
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
      status: readStatus.value, page: current.pagination.page + 1,
      page_size: current.pagination.page_size,
    })
    reads.value = { ...next, items: [...current.items, ...next.items] }
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '成员加载失败', icon: 'none' })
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
    readStatus.value = 'unread'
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
function openWorkbench() {
  uni.navigateTo({ url: '/pages-circle/mine/index?section=publish' })
}
</script>

<style scoped>
@import "../management.css";
.announce-page { min-height: 100vh; padding: 28rpx 28rpx 60rpx; box-sizing: border-box; }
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
.latest-notice { display:flex; gap:20rpx; margin:20rpx 0; background:#f1f6ff; border-radius:22rpx; padding:22rpx; font-size:24rpx; line-height:1.6; overflow-wrap:anywhere }
.latest-notice image { width:72rpx; height:72rpx; flex:none }
.latest-title { display:block; font-weight:700; color:#155aec }
.read-bar { height:12rpx; border-radius:8rpx; background:#e9effd; overflow:hidden }
.read-bar view { background:#1464ff; height:100% }
.read-tabs {display:flex;background:#e9f0ff;border-radius:40rpx;margin:16rpx 0}
.read-tabs text {flex:1;text-align:center;padding:14rpx 0;font-size:26rpx;border-radius:40rpx}
.read-tabs .selected {background:#095aff;color:white}
.history-label {font-size:34rpx;font-weight:800;margin:32rpx 10rpx 16rpx}
.announce-page .latest-notice {white-space:pre-wrap;overflow-wrap:anywhere}
.announce-page .mgr-btn.primary {background:#095aff;border-radius:40rpx;color:white}
.announce-page .admin-sky {top:-62rpx;height:420rpx;mask-image:linear-gradient(black 72%,transparent);-webkit-mask-image:linear-gradient(black 72%,transparent)}
.announce-page .mgr {display:flex;flex-direction:column}
.announce-page .mgr-title {font-size:34rpx}
.announce-page .mgr-meta {font-size:22rpx}
.announce-page .latest-notice {font-size:26rpx;line-height:1.65;background:#f6f8ff;padding:24rpx;gap:20rpx}
.latest-notice .latest-title {font-size:29rpx;color:#102045}
.announce-page .latest-notice image {width:106rpx;height:106rpx}
.mgr .mgr-actions {flex-direction:column;gap:12rpx}
.mgr .mgr-btn {flex:auto;width:100%;font-size:26rpx;border-radius:36rpx;background:#eff4ff;color:#125aff}
.mgr .mgr-btn.primary {height:76rpx;line-height:76rpx;font-size:28rpx;color:white;background:#095aff}
.mgr-actions.expanded {order:2}
.mgr .unread-list {padding:0;background:white;gap:0}
.unread-item {gap:18rpx;padding:15rpx 0;border-bottom:1rpx solid #edf1fa}
.read-copy {flex:1;min-width:0;overflow-wrap:anywhere}
.read-avatar {width:72rpx;height:72rpx;line-height:72rpx;text-align:center;border-radius:50%;font-weight:700;color:#2260d8;background:#e5efff}
.read-copy .unread-name {font-size:27rpx}
.read-copy .unread-meta {display:block;margin-top:6rpx;font-size:21rpx}
.read-state {padding:6rpx 18rpx;background:#e9f1ff;border-radius:28rpx;color:#095aff;font-size:22rpx}
.history-art {float:left;width:76rpx;height:76rpx;margin-right:18rpx}
.announce-page .announce-content {white-space:pre-wrap;overflow-wrap:anywhere;font-size:26rpx}
.latest-copy {min-width:0;flex:1;white-space:pre-wrap;overflow-wrap:anywhere}
.latest-by {display:block;color:#657591;font-size:21rpx;margin-top:10rpx}
.announce-page .mgr-head {flex-wrap:wrap;gap:8rpx}
.notice-identity {display:flex;align-items:center;gap:18rpx;font-size:24rpx;color:#263557}
.notice-identity image {width:94rpx;height:94rpx;border-radius:22rpx}
.announce-page .hero {padding:10rpx 12rpx 6rpx}
.announce-page .hero-title {font-weight:850}
.mgr-head .admin-action {margin:0}
.read-caption {font-size:23rpx;color:#435575;margin-top:18rpx}
.mgr .mgr-actions:not(.expanded) .mgr-btn:first-child {height:55rpx;line-height:55rpx;font-size:24rpx}
.announce-page .announce {margin-top:10rpx;padding:18rpx 24rpx}
.announce-page .announce-content {font-weight:650;margin-top:6rpx}
.announce-page .read-avatar {flex:none;overflow:hidden}
.mgr .mgr-meta {font-size:25rpx;color:#095aff;padding:10rpx}
.mgr .unread-item {padding:11rpx 0}
.mgr .read-avatar {width:64rpx;height:64rpx}
.mgr .read-tabs {margin:8rpx 0}
</style>
