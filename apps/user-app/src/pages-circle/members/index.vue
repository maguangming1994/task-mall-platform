<template>
  <view class="members-page circle-theme">
    <view class="hero">
      <view class="hero-deco" />
      <text class="hero-kicker">CIRCLE · 圈成员</text>
      <text class="hero-title">{{ circleStore.circle?.name || '圈子成员' }}</text>
      <text class="hero-sub">按角色排序展示，支持按昵称搜索圈内成员。</text>
    </view>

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
        <view class="member-avatar">{{ item.nickname.slice(0, 1) }}</view>
        <view class="member-copy">
          <text class="member-name">{{ item.nickname }}</text>
          <text class="member-meta">{{ item.joined_at ? `加入于 ${item.joined_at.slice(0, 10)}` : '圈成员' }}</text>
        </view>
        <text class="member-role" :class="item.role">{{ roleLabel(item.role) }}</text>
      </view>
    </view>

    <button v-if="hasMore" class="load-more" :loading="loadingMore" @click="loadMore">加载更多</button>
  </view>
</template>

<script setup lang="ts">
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
const keyword = ref('')
const loading = ref(true)
const loadingMore = ref(false)
const items = ref<MemberItem[]>([])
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
</script>

<style scoped>
.members-page { min-height: 100vh; padding: 28rpx 28rpx 60rpx; box-sizing: border-box; }
.hero { position: relative; overflow: hidden; padding: 30rpx 30rpx 32rpx; border-radius: 34rpx; background: linear-gradient(135deg, #0b7a4d, #12a66a 58%, #4fca8f); color: #fff; box-shadow: 0 20rpx 44rpx rgba(11, 122, 77, .2); }
.hero-deco { position: absolute; top: -72rpx; right: -56rpx; width: 196rpx; height: 196rpx; border-radius: 50%; background: rgba(255, 255, 255, .13); }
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
</style>
