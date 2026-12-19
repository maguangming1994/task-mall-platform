<template>
  <view :style="navAreaStyle" class="members-page circle-theme circle-admin">
    <CircleSky />
    <view class="circle-back" role="button" @click="returnFromAdmin">‹　圈成员</view>
    <view class="hero">

      <text class="hero-title">{{ circleStore.circle?.name || '圈子成员' }}</text>
      <text class="directory-role">{{ circleStore.roleLabel }}</text>
      <view class="group-preview">
        <view v-for="(person,i) in initialMembers" :key="person.user_id || i" class="small-face"><CircleFace :seed="person.nickname" /></view>
        <text>{{ circleStore.circle?.member_count ?? 0 }} 位成员</text>
      </view>
      <view v-if="circleStore.isManager" class="admin-action" @click="openWorkbench">成员管理 ›</view>
    </view>

    <view class="directory-head"><view>圈成员<text>查看圈子成员，一起学习上岸！</text></view><view class="people-art" /></view>
    <view class="search-box">
      <CircleIcon class="search-icon" name="search-muted" />
      <input
        v-model="keyword"
        class="search-input"
        placeholder="搜索成员昵称"
        maxlength="30"
        confirm-type="search"
        @confirm="search"
      />
      <text class="search-btn" @click="search">{{ loading ? '搜索中' : '搜索' }}</text>
    </view>

    <view v-if="loading && !items.length" class="card empty">正在加载成员…</view>
    <view v-else-if="!items.length" class="card empty">没有找到匹配的成员。</view>
    <view v-else class="card list">
      <view v-for="item in items" :key="item.user_id ?? item.nickname" class="member-item">
        <view class="member-avatar"><CircleFace :seed="item.nickname" /></view>
        <view class="member-copy">
          <text class="member-name">{{ item.nickname }}</text>
          <text class="member-meta">{{ item.joined_at ? `加入于 ${item.joined_at.slice(0, 10)}` : '圈成员' }}</text>
        </view>
        <text class="member-role" :class="item.role">{{ roleLabel(item.role) }}</text>
      </view>
    </view>

    <button v-if="hasMore" class="load-more" :loading="loadingMore" @click="loadMore">加载更多</button>
    <CircleTabBar />
  </view>
</template>

<script setup lang="ts">
import { navigationArea } from '@/utils/safeArea'
const navAreaStyle = navigationArea()
import CircleSky from '@/components/circle/CircleSky.vue'
import CircleFace from '@/components/circle/CircleFace.vue'
import CircleTabBar from '@/components/circle/CircleTabBar.vue'
import { ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { listCircleMembers, type CircleRole } from '@/api/circles'
import { useAuthStore } from '@/stores/auth'
import { useCircleStore } from '@/stores/circle'
import { ensureCircleEntry } from '@/utils/circleGuard'
import CircleIcon from '@/components/circle/CircleIcon.vue'

interface MemberItem {
  user_id: string | null
  nickname: string
  role: CircleRole
  joined_at: string | null
}

const auth = useAuthStore()
const circleStore = useCircleStore()
function returnFromAdmin() {
  if (getCurrentPages().length > 1) uni.navigateBack()
  else uni.reLaunch({ url: '/pages-circle/mine/index' })
}
const keyword = ref('')
const loading = ref(true)
const loadingMore = ref(false)
const items = ref<MemberItem[]>([])
const initialMembers = ref<MemberItem[]>([])
const page = ref(1)
const hasMore = ref(false)

onLoad(() => {
  if (!ensureCircleEntry()) return
  void load(1)
})

async function load(nextPage: number) {
  const circle = circleStore.circle
  if (!circle) return
  if (nextPage === 1) {
    loading.value = true
  } else {
    loadingMore.value = true
  }
  try {
    const result = await listCircleMembers(
      circle.id,
      { keyword: keyword.value.trim() || undefined, page: nextPage, page_size: 20 },
      auth.accessToken || null,
    )
    if (nextPage === 1 && !keyword.value.trim()) initialMembers.value = result.items.slice(0, 6)
    items.value = nextPage === 1 ? result.items : [...items.value, ...result.items]
    page.value = result.pagination.page
    hasMore.value = result.pagination.has_more
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '成员加载失败', icon: 'none' })
  } finally {
    loading.value = false
    loadingMore.value = false
  }
}

function search() {
  void load(1)
}

function loadMore() {
  void load(page.value + 1)
}

function roleLabel(role: CircleRole) {
  if (role === 'owner') return '圈主'
  if (role === 'admin') return '管理员'
  return '成员'
}
function openWorkbench() {
  uni.navigateTo({ url: '/pages-circle/mine/index?section=members' })
}
</script>

<style scoped>
@import "../management.css";
.members-page { min-height: 100vh; padding: 28rpx 28rpx 60rpx; box-sizing: border-box; }
.hero-kicker { position: relative; z-index: 1; display: inline-flex; height: 34rpx; padding: 0 14rpx; align-items: center; border-radius: 999rpx; background: rgba(255, 255, 255, .18); font-size: 17rpx; font-weight: 700; letter-spacing: .08em; }
.hero-title { position: relative; z-index: 1; display: block; margin-top: 14rpx; font-size: 38rpx; font-weight: 800; }
.hero-sub { position: relative; z-index: 1; display: block; margin-top: 8rpx; color: rgba(255, 255, 255, .82); font-size: 21rpx; line-height: 1.6; }

.search-box { display: flex; align-items: center; gap: 10rpx; height: 76rpx; margin-top: 20rpx; padding: 0 22rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 24rpx; background: #fff; }
.search-icon { width: 28rpx; height: 28rpx; flex: none; }
.search-input { flex: 1; min-width: 0; height: 100%; color: var(--tm-theme-ink); font-size: 23rpx; }
.search-btn { flex: none; color: var(--tm-theme-brand); font-size: 22rpx; font-weight: 700; }

.card { margin-top: 18rpx; padding: 4rpx 24rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 30rpx; background: #fff; box-shadow: var(--tm-theme-shadow); }
.card.empty { padding: 44rpx 24rpx; color: var(--tm-theme-ink-3); font-size: 22rpx; text-align: center; }
.list { display: flex; flex-direction: column; }
.member-item { display: flex; align-items: center; gap: 16rpx; padding: 22rpx 0; border-bottom: 1rpx solid #f1f5f1; }
.member-item:last-child { border-bottom: 0; }
.member-avatar { display: flex; width: 68rpx; height: 68rpx; align-items: center; justify-content: center; flex: none; border-radius: 50%; background: #eaf7f0; color: #0b7a4d; font-size: 26rpx; font-weight: 700; }
.member-copy { display: flex; min-width: 0; flex: 1; flex-direction: column; gap: 4rpx; }
.member-name { overflow: hidden; color: var(--tm-theme-ink); font-size: 25rpx; font-weight: 600; text-overflow: ellipsis; white-space: nowrap; }
.member-meta { color: var(--tm-theme-ink-3); font-size: 19rpx; }
.member-role { flex: none; height: 36rpx; padding: 0 14rpx; border-radius: 999rpx; background: var(--tm-theme-soft); color: var(--tm-theme-ink-3); font-size: 17rpx; font-weight: 700; line-height: 36rpx; }
.member-role.owner { background: #fff1de; color: #a86912; }
.member-role.admin { background: var(--tm-theme-brand-soft); color: var(--tm-theme-brand-deep); }
.load-more { height: 76rpx; margin-top: 20rpx; border: 1rpx solid var(--tm-theme-line); border-radius: 20rpx; background: #fff; color: var(--tm-theme-ink-3); font-size: 22rpx; line-height: 74rpx; }
.circle-admin .member-avatar {background:#e6efff;color:#145eff;border-radius:50%}
.circle-admin .search-box {border-radius:42rpx;background:#f8faff}
.circle-admin .member-item {padding:22rpx 0}
.directory-head {font-weight:800;font-size:36rpx;margin:22rpx 10rpx}
.members-page .directory-head {display:flex;justify-content:space-between;align-items:center;padding:20rpx 24rpx;background:#ffffffed;border-radius:28rpx;margin:12rpx 0}
.directory-head text {display:block;font-size:23rpx;color:#657592;margin-top:8rpx;font-weight:450}
.directory-head image {width:120rpx;height:106rpx}
.members-page .member-name {font-size:28rpx}
.members-page .member-meta {font-size:22rpx}
.member-avatar,.sheet-avatar {flex:none;overflow:hidden;border-radius:50%}
.members-page .hero {padding:16rpx 10rpx;position:relative}
.members-page .hero-title {font-weight:850}
.members-page .admin-action {position:absolute;right:4rpx;top:0;margin:0}
.group-preview {display:flex;align-items:center;font-size:23rpx;color:#13244a}
.group-preview text {margin-left:14rpx}
.small-face {width:54rpx;height:54rpx;overflow:hidden;border-radius:50%;border:2rpx solid white}
.small-face + .small-face {margin-left:-12rpx}
.members-page .member-avatar {width:80rpx;height:80rpx}
.members-page .member-item {padding:16rpx 0}
.people-art {width:90rpx;height:90rpx;background:url('/static/circle-ui/11/art-2.png') 6.71% 37.82% / 640% 1280% no-repeat;mix-blend-mode:multiply}
.workbench .tools .people-art {width:76rpx;height:76rpx;margin:0 auto 10rpx;flex:none}
.overview-title .people-art {width:50rpx;height:50rpx}
.members-page .hero {padding:30rpx 16rpx 16rpx}
.members-page .hero-title {margin:12rpx 0 28rpx}
.members-page .admin-action {top:-52rpx;right:0}
.members-page .directory-head {margin:18rpx 0 0;padding:24rpx 26rpx;border-radius:30rpx 30rpx 0 0;background:#fff}
.members-page .search-box {margin:0;padding:0 26rpx;border:0;border-radius:0;box-shadow:none;background:#f7f9ff}
.members-page .card.list {margin:0;padding:6rpx 26rpx;border-radius:0 0 30rpx 30rpx}
.members-page .list .member-item {padding:20rpx 0}

.members-page .directory-role {display:inline-block;background:#457eff;color:white;border-radius:10rpx;padding:2rpx 12rpx;font-size:21rpx;margin-bottom:12rpx}
.members-page .hero-title {margin-bottom:12rpx}
.members-page .directory-head .people-art {width:180rpx;height:136rpx;flex:none;mask-image:radial-gradient(ellipse 62% 60%,black 69%,transparent 100%);background:url('/static/circle-ui/09/art-1.png') 89.7% 31.5% / 412.9% 1113% no-repeat}
.members-page .directory-head {padding:14rpx 24rpx}
.members-page .search-box {margin:0 10rpx;border-radius:44rpx;border:1px solid #dce5f5}
.members-page .card.list {padding:10rpx 14rpx}
.members-page .list .member-item {padding:13rpx 16rpx;background:#f8faff;border:1rpx solid #edf1fa;border-radius:22rpx;margin-bottom:5rpx}

</style>
