<template>
  <view class="page">
    <view v-if="loading" class="state">加载中…</view>
    <template v-else-if="item">
      <view class="head">
        <text class="cat">{{ item.category_label }}</text>
        <text class="campus">{{ item.campus_name || '校区代理' }}</text>
      </view>
      <view class="title">{{ item.title }}</view>
      <view class="meta">{{ item.author_name }} · {{ formatDate(item.published_at) }} · {{ item.view_count }} 阅读</view>
      <view v-if="item.images?.length" class="images">
        <image
          v-for="(img, index) in item.images"
          :key="`${item.public_id}-${index}`"
          :src="img"
          mode="widthFix"
          class="image"
        />
      </view>
      <view class="content">{{ item.content }}</view>

      <view v-if="item.is_mine" class="moment">
        <view class="moment-row">
          <text class="moment-label">朋友圈</text>
          <text class="moment-status" :class="item.moment_status || 'none'">{{ momentStatusLabel }}</text>
        </view>
        <text v-if="item.moment_error" class="moment-error">{{ item.moment_error }}</text>
        <button
          class="moment-btn"
          size="mini"
          :loading="sharing"
          @tap="shareMoment"
        >{{ item.moment_status === 'shared' ? '再发一次' : '发圈' }}</button>
      </view>
    </template>
    <view v-else class="state">加载失败或已删除</view>
  </view>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import {
  getCampusAgentPost,
  shareCampusAgentPostMoment,
  type CampusAgentPostItem,
} from '@/api/campusAgent'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const item = ref<CampusAgentPostItem | null>(null)
const loading = ref(true)
const sharing = ref(false)

const MOMENT_STATUS: Record<string, string> = {
  shared: '已发朋友圈',
  submitted: '已提交待确认',
  failed: '发圈失败',
  unknown: '发圈待确认',
}

const momentStatusLabel = computed(() =>
  item.value?.moment_status ? MOMENT_STATUS[item.value.moment_status] ?? item.value.moment_status : '未发朋友圈',
)

async function load(id: string) {
  if (!auth.accessToken) {
    item.value = null
    loading.value = false
    return
  }
  try {
    const res = await getCampusAgentPost(auth.accessToken, id)
    item.value = res.item
  } catch {
    item.value = null
  } finally {
    loading.value = false
  }
}

function formatDate(iso: string | null) {
  if (!iso) return ''
  const d = new Date(iso)
  return `${d.getMonth() + 1}/${d.getDate()} ${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`
}

async function shareMoment() {
  if (!item.value || !auth.accessToken || sharing.value) return
  const post = item.value
  const confirmed = await new Promise<boolean>((resolve) => {
    uni.showModal({
      title: '发布到朋友圈',
      content: '发布后无法从朋友圈撤回，确认使用平台账号发布？',
      success: (res) => resolve(!!res.confirm),
      fail: () => resolve(false),
    })
  })
  if (!confirmed) return

  sharing.value = true
  try {
    const result = await shareCampusAgentPostMoment(
      auth.accessToken,
      post.public_id,
      `campus-agent-moment-${post.public_id}-${Date.now()}`,
    )
    post.moment_status = result.moment_status
    post.moment_shared_at = result.moment_shared_at
    post.moment_sns_id = result.moment_sns_id
    post.moment_error = result.moment_error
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
    sharing.value = false
  }
}

onLoad((options) => { if (options?.id) void load(options.id) })
</script>

<style scoped>
.page { padding: 24rpx; background: #fff; min-height: 100vh; }
.state { text-align: center; color: #8a92a6; padding: 80rpx 0; font-size: 28rpx; }
.head { display: flex; gap: 12rpx; align-items: center; margin-bottom: 16rpx; }
.cat { font-size: 22rpx; color: #19b683; background: rgba(25,182,131,.1); padding: 2rpx 12rpx; border-radius: 6rpx; }
.campus { font-size: 22rpx; color: #8a92a6; }
.title { font-size: 36rpx; font-weight: 600; color: #1a1e28; margin-bottom: 12rpx; }
.meta { font-size: 22rpx; color: #8a92a6; margin-bottom: 24rpx; padding-bottom: 16rpx; border-bottom: 1rpx solid #eef1f6; }
.images { display: flex; flex-direction: column; gap: 12rpx; margin-bottom: 20rpx; }
.image { width: 100%; border-radius: 12rpx; }
.content { font-size: 30rpx; color: #2a2f3a; line-height: 1.7; white-space: pre-wrap; }
.moment { margin-top: 32rpx; padding-top: 24rpx; border-top: 1rpx solid #eef1f6; display: flex; flex-direction: column; gap: 16rpx; }
.moment-row { display: flex; align-items: center; justify-content: space-between; }
.moment-label { font-size: 28rpx; color: #1a1e28; font-weight: 500; }
.moment-status { font-size: 24rpx; color: #8a92a6; }
.moment-status.shared { color: #19b683; }
.moment-status.submitted { color: #d48806; }
.moment-status.failed { color: #c0392b; }
.moment-status.unknown { color: #d48806; }
.moment-error { font-size: 24rpx; color: #c0392b; }
.moment-btn { margin: 0; padding: 0 28rpx; height: 56rpx; line-height: 56rpx; font-size: 24rpx; border-radius: 999rpx; background: linear-gradient(135deg,#12D978,#08A152); color: #fff; }
.moment-btn::after { border: 0; }
.moment-btn[disabled] { opacity: .6; }
</style>
