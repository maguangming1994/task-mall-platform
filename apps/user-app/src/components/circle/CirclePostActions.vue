<template>
    <view v-if="menuActions.length" class="post-overlay" @click.self="menuActions = []">
      <view class="post-options">
        <view class="post-choices">
          <button v-for="(action, i) in menuActions" :key="action.label" :class="{ danger: action.label === '删除动态' }" @click="runAction(i)">
            <text>{{ action.label.includes('置顶') ? '↑' : action.label.includes('精华') ? '☆' : action.label === '删除动态' ? '×' : '↗' }}</text>{{ action.label }}
          </button>
        </view>
        <button class="post-cancel" @click="menuActions = []">取消</button>
      </view>
    </view>
</template>
<script setup lang="ts">
import { ref } from 'vue'
import { getCommunityPost, deleteCommunityPost, type CommunityPost } from '@/api/community'
import { highlightCirclePost } from '@/api/circles'
import { useAuthStore } from '@/stores/auth'
import { useCircleStore } from '@/stores/circle'

const emit = defineEmits<{ changed: []; removed: [] }>()
const auth = useAuthStore()
const circleStore = useCircleStore()
const updating = ref(false)
const menuActions = ref<{ label: string; run: () => void | Promise<void> }[]>([])
async function open(id: string, existing?: CommunityPost) {
  if (updating.value || !id) return
  updating.value = true
  let item: CommunityPost
  try {
    item = existing ?? await getCommunityPost(id, auth.accessToken || undefined)
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '动态加载失败', icon: 'none' })
    return
  } finally {
    updating.value = false
  }
  const circle = circleStore.circle
  if (!item || !circle || updating.value) return
  const actions: typeof menuActions.value = []
  const token = auth.accessToken
  if (token && circleStore.isManager && (item.circle?.id === circle.id || item.circles?.some(c => c.id === circle.id))) {
    const update = async (change: { pinned?: boolean; featured?: boolean }) => {
      await highlightCirclePost(token, circle.id, item.id, change)
      emit('changed')
    }
    actions.push(
      { label: item.is_pinned ? '取消置顶' : '置顶', run: () => update({ pinned: !item.is_pinned }) },
      { label: item.is_featured ? '取消精华' : '设为精华', run: () => update({ featured: !item.is_featured }) },
    )
  }
  if (token && item.can_delete) {
    actions.push({ label: '删除动态', run: async () => {
      const choice = await uni.showModal({ title: '删除动态', content: '将删除原帖，包括它在其他圈子的展示。确认删除？', confirmText: '删除', confirmColor: '#d43142' })
      if (!choice.confirm) return
      await deleteCommunityPost(token, item.id)
      emit('removed')
    } })
  }
  actions.push({ label: '分享', run: () => sharePost(item.id) })
  menuActions.value = actions
}

async function runAction(index: number) {
  const action = menuActions.value[index]
  if (!action || updating.value) return
  menuActions.value = []
  updating.value = true
  try {
    await action.run()
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '操作失败，请重试', icon: 'none' })
  } finally {
    updating.value = false
  }
}

function sharePost(id: string) {
  const base = String(import.meta.env.VITE_H5_PUBLIC_URL || '').replace(/\/$/, '')
  const path = `/pages-circle/post-detail/index?id=${encodeURIComponent(id)}`
  const link = base ? `${base.replace(/#.*$/, '')}/#${path}` : path
  uni.setClipboardData({
    data: link,
    success: () => uni.showToast({ title: '链接已复制', icon: 'none' }),
  })
}
defineExpose({ open, sharePost })
</script>
<style scoped>
.post-overlay { position:fixed;inset:0;z-index:2000;display:flex;align-items:flex-end;background:#101b3966 }
.post-options { width:100%;padding:20rpx 22rpx calc(22rpx + env(safe-area-inset-bottom));box-sizing:border-box }
.post-choices,.post-cancel { overflow:hidden;border-radius:28rpx;background:white }
.post-options button { background:white;font-size:29rpx;color:#0e1935;line-height:86rpx;font-weight:650 }
.post-options button::after { border:0 }
.post-choices button { text-align:left;border-radius:0;border-bottom:1rpx solid #e7edfa }
.post-choices text { display:inline-block;width:64rpx;text-align:center;margin-right:15rpx;font-size:38rpx }
.post-choices .danger { color:#e53340 }
.post-cancel { margin-top:16rpx }
</style>
