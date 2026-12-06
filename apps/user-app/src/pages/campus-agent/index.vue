<template>
  <view class="page">
    <view v-if="loading" class="state">加载中…</view>
    <view v-else-if="error" class="state" :class="{ warn: isAgentForbidden }">
      {{ error }}
    </view>

    <template v-else>
      <view class="header">
        <text class="title">校区代理交流板</text>
        <button size="mini" @tap="goCompose">发帖</button>
      </view>

      <view class="tabs">
        <text class="tab" :class="{ active: activeTab === 'all' }" @tap="switchTab('all')">全部</text>
        <text class="tab" :class="{ active: activeTab === 'mine' }" @tap="switchTab('mine')">我的</text>
      </view>

      <view v-if="!items.length" class="state">
        {{ activeTab === 'mine' ? '你还没有发布帖子' : '还没有代理动态，发第一条试试' }}
      </view>

      <view v-for="item in items" :key="item.public_id" class="card" @tap="goDetail(item.public_id)">
        <view class="row">
          <text class="cat">{{ item.category_label }}</text>
          <text class="campus">{{ item.campus_name || '校区代理' }}</text>
        </view>
        <view class="title">{{ item.title }}</view>
        <view v-if="item.images?.length" class="images">
          <image
            v-for="(img, index) in item.images.slice(0, 3)"
            :key="`${item.public_id}-${index}`"
            :src="img"
            mode="aspectFill"
            class="thumb"
          />
          <text v-if="item.images.length > 3" class="more">+{{ item.images.length - 3 }}</text>
        </view>
        <view class="meta">
          {{ item.author_name }} · {{ formatDate(item.published_at) }}
        </view>
        <view v-if="item.is_mine" class="actions" @tap.stop>
          <text class="moment-status" :class="item.moment_status || 'none'">
            {{ momentStatusLabel(item.moment_status) }}
          </text>
          <button
            class="moment-btn"
            size="mini"
            :loading="sharing === item.public_id"
            :disabled="!!sharing"
            @tap.stop="shareMoment(item)"
          >
            {{ item.moment_status === 'shared' ? '再发一次' : '发圈' }}
          </button>
        </view>
      </view>
    </template>
  </view>
</template>

<script setup lang="ts">
import { ref } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import {
  listCampusAgentPosts,
  shareCampusAgentPostMoment,
  type CampusAgentPostItem,
} from '@/api/campusAgent'
import { ApiError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const items = ref<CampusAgentPostItem[]>([])
const loading = ref(false)
const error = ref('')
const isAgentForbidden = ref(false)
const activeTab = ref<'all' | 'mine'>('all')
const sharing = ref('')

const MOMENT_STATUS: Record<string, string> = {
  shared: '已发朋友圈',
  submitted: '已提交待确认',
  failed: '发圈失败',
  unknown: '发圈待确认',
}

function momentStatusLabel(status: CampusAgentPostItem['moment_status']) {
  return status ? MOMENT_STATUS[status] ?? status : '未发朋友圈'
}

async function load() {
  if (!auth.accessToken) {
    isAgentForbidden.value = true
    error.value = '请先登录'
    return
  }
  loading.value = items.value.length === 0
  error.value = ''
  isAgentForbidden.value = false
  try {
    const res = await listCampusAgentPosts(auth.accessToken, {
      page: 1,
      page_size: 30,
      mine: activeTab.value === 'mine',
    })
    items.value = res.items || []
  } catch (e) {
    if (e instanceof ApiError && e.code === 'NOT_CAMPUS_AGENT') {
      isAgentForbidden.value = true
      error.value = '仅校区代理可访问'
    } else {
      error.value = e instanceof Error ? e.message : '加载失败'
    }
  } finally {
    loading.value = false
  }
}

function switchTab(tab: 'all' | 'mine') {
  if (activeTab.value === tab) return
  activeTab.value = tab
  items.value = []
  void load()
}

function formatDate(iso: string | null) {
  if (!iso) return ''
  const d = new Date(iso)
  return `${d.getMonth() + 1}/${d.getDate()} ${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`
}

function goCompose() {
  uni.navigateTo({ url: '/pages/campus-agent/compose' })
}
function goDetail(pid: string) {
  uni.navigateTo({ url: `/pages/campus-agent/detail?id=${pid}` })
}

async function shareMoment(item: CampusAgentPostItem) {
  if (!auth.accessToken || sharing.value) return
  const confirmed = await new Promise<boolean>((resolve) => {
    uni.showModal({
      title: '发布到朋友圈',
      content: '发布后无法从朋友圈撤回，确认使用平台账号发布？',
      success: (res) => resolve(!!res.confirm),
      fail: () => resolve(false),
    })
  })
  if (!confirmed) return

  sharing.value = item.public_id
  try {
    const result = await shareCampusAgentPostMoment(
      auth.accessToken,
      item.public_id,
      `campus-agent-moment-${item.public_id}-${Date.now()}`,
    )
    item.moment_status = result.moment_status
    item.moment_shared_at = result.moment_shared_at
    item.moment_sns_id = result.moment_sns_id
    item.moment_error = result.moment_error
    uni.showToast({
      title: result.moment_status === 'shared'
        ? '已发朋友圈'
        : result.moment_status === 'submitted'
          ? '已提交，待确认'
          : result.moment_status === 'failed'
            ? '发圈失败'
            : '发圈待确认',
      icon: 'none',
    })
  } catch (e) {
    uni.showToast({ title: e instanceof Error ? e.message : '发圈失败', icon: 'none' })
  } finally {
    sharing.value = ''
  }
}

onShow(load)
</script>

<style scoped>
.page { padding: 24rpx; background: #f7f8fb; min-height: 100vh; }
.state { text-align: center; color: #8a92a6; padding: 80rpx 0; font-size: 28rpx; }
.state.warn { color: #c0392b; }
.header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 16rpx; }
.header .title { font-size: 34rpx; font-weight: 600; color: #1a1e28; }
.tabs { display: flex; gap: 12rpx; margin-bottom: 20rpx; }
.tab { font-size: 26rpx; color: #8a92a6; padding: 8rpx 24rpx; border-radius: 999rpx; background: #fff; }
.tab.active { color: #19b683; background: rgba(25,182,131,.12); font-weight: 600; }
.card { background: #fff; border-radius: 16rpx; padding: 24rpx; margin-bottom: 16rpx; box-shadow: 0 2rpx 8rpx rgba(0,0,0,.04); }
.row { display: flex; align-items: center; gap: 12rpx; margin-bottom: 8rpx; }
.cat { font-size: 22rpx; color: #19b683; background: rgba(25,182,131,.1); padding: 2rpx 12rpx; border-radius: 6rpx; }
.campus { font-size: 22rpx; color: #8a92a6; }
.card .title { font-size: 30rpx; color: #1a1e28; font-weight: 500; margin-bottom: 8rpx; }
.images { display: flex; align-items: center; gap: 8rpx; margin-bottom: 8rpx; }
.thumb { width: 150rpx; height: 150rpx; border-radius: 10rpx; }
.more { font-size: 22rpx; color: #8a92a6; }
.meta { font-size: 22rpx; color: #8a92a6; }
.actions { display: flex; align-items: center; justify-content: space-between; margin-top: 16rpx; padding-top: 16rpx; border-top: 1rpx solid #eef1f6; }
.moment-status { font-size: 24rpx; color: #8a92a6; }
.moment-status.shared { color: #19b683; }
.moment-status.submitted { color: #d48806; }
.moment-status.failed { color: #c0392b; }
.moment-status.unknown { color: #d48806; }
.moment-btn { margin: 0; padding: 0 28rpx; height: 56rpx; line-height: 56rpx; font-size: 24rpx; border-radius: 999rpx; background: linear-gradient(135deg,#12D978,#08A152); color: #fff; }
.moment-btn::after { border: 0; }
.moment-btn[disabled] { opacity: .6; }
</style>
