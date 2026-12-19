<template>
  <view v-if="visible" class="sheet-mask" @click="close">
    <view class="sheet" @click.stop>
      <view class="sheet-grabber" />
      <view class="sheet-head">
        <text class="sheet-title">评论（{{ total }}）</text>
        <text class="sheet-close" @click="close">×</text>
      </view>
      <scroll-view scroll-y class="sheet-list">
        <view v-if="loading" class="sheet-empty">正在加载评论…</view>
        <view v-else-if="!comments.length" class="sheet-empty">还没有评论，来说两句。</view>
        <view v-for="(comment, index) in comments" :key="comment.id" class="comment">
          <view class="comment-avatar"><CircleFace :seed="comment.author.nickname" /></view>
          <view class="comment-main">
            <view class="comment-meta">
              <text class="comment-name">{{ comment.author.nickname }}</text>
              <text class="comment-time">{{ relativeTime(comment.created_at) }}</text>
            </view>
            <text class="comment-text">{{ comment.content }}</text>
          </view>
          <view v-if="index < comments.length - 1" class="comment-line" />
        </view>
      </scroll-view>
      <view class="sheet-input-row">
        <view class="sheet-input-box">
          <input
            v-model="draft"
            class="sheet-input"
            maxlength="500"
            placeholder="写评论…"
            placeholder-class="sheet-ph"
            confirm-type="send"
            @confirm="submit"
          />
          <view class="emoji-btn" @click="appendEmoji">
            <CircleIcon class="emoji-icon" name="emoji-muted" />
          </view>
        </view>
        <view class="send-btn" role="button" :aria-disabled="sending || !draft.trim()" :class="{ ready: !sending && draft.trim().length > 0 }" @click="submit">
          {{ sending ? '发送中' : '发送' }}
        </view>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import CircleFace from '@/components/circle/CircleFace.vue'
import { ref, watch } from 'vue'
import CircleIcon from '@/components/circle/CircleIcon.vue'
import {
  createCirclePostComment,
  listCirclePostComments,
  type CircleCommentItem,
} from '@/api/circles'
import { useAuthStore } from '@/stores/auth'
import { useCircleStore } from '@/stores/circle'

const props = defineProps<{ visible: boolean; postId: string; commentCount: number }>()
const emit = defineEmits<{ (e: 'close'): void; (e: 'change', total: number): void }>()

const auth = useAuthStore()
const circleStore = useCircleStore()
const comments = ref<CircleCommentItem[]>([])
const total = ref(props.commentCount)
const loading = ref(false)
const draft = ref('')
const sending = ref(false)

watch(
  () => props.visible,
  (visible) => {
    if (!visible) return
    total.value = props.commentCount
    void load()
  },
)

async function load() {
  const circle = circleStore.circle
  if (!circle || !props.postId) return
  loading.value = true
  try {
    const result = await listCirclePostComments(circle.id, props.postId, { page: 1, page_size: 50 }, auth.accessToken || null)
    comments.value = result.items
    total.value = Math.max(result.pagination.total, result.items.length)
  } catch {
    comments.value = []
  } finally {
    loading.value = false
  }
}

function close() {
  emit('close')
}

function appendEmoji() {
  draft.value = `${draft.value}😊`
}

async function submit() {
  const circle = circleStore.circle
  const content = draft.value.trim()
  if (!circle || !content || sending.value) return
  if (!auth.accessToken) {
    uni.showToast({ title: '登录后才能评论', icon: 'none' })
    return
  }
  sending.value = true
  try {
    const result = await createCirclePostComment(auth.accessToken, circle.id, props.postId, content)
    draft.value = ''
    await load()
    emit('change', total.value)
    uni.showToast({ title: result.status === 'published' ? '评论成功' : '评论已提交审核', icon: 'none' })
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '评论失败，请稍后重试', icon: 'none' })
  } finally {
    sending.value = false
  }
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
</script>

<style scoped>
.sheet-mask {
  position: fixed;
  z-index: 900;
  top: 0;
  right: 0;
  bottom: calc(112rpx + env(safe-area-inset-bottom));
  left: 0;
  display: flex;
  align-items: flex-end;
  justify-content: center;
  background: rgba(16, 28, 52, .42);
}
.sheet {
  width: 100%;
  padding: 0 0 calc(8rpx + env(safe-area-inset-bottom) / 3);
  border-radius: 36rpx 36rpx 0 0;
  background: #fff;
  box-shadow: 0 -16rpx 40rpx rgba(20, 42, 88, .12);
}
.sheet-grabber { width: 76rpx; height: 8rpx; margin: 14rpx auto 0; border-radius: 999rpx; background: #e2e8f4; }
.sheet-head { display: flex; padding: 22rpx 30rpx 8rpx; align-items: center; justify-content: space-between; }
.sheet-title { color: #0d1b3e; font-size: 34rpx; font-weight: 800; }
.sheet-close { padding: 0 8rpx; color: #8b99b0; font-size: 40rpx; line-height: 1; }
.sheet-list { max-height: 46vh; padding: 8rpx 30rpx 0; box-sizing: border-box; }
.sheet-empty { padding: 40rpx 0; color: #8b99b0; font-size: 25rpx; text-align: center; }
.comment { position: relative; display: flex; padding: 18rpx 0 22rpx; gap: 18rpx; }
.comment-avatar {
  display: flex; width: 68rpx; height: 68rpx; align-items: center; justify-content: center; flex: none;
  overflow: hidden; border-radius: 50%; background: #ffe6cd; color: #8a4b1a; font-size: 26rpx; font-weight: 700;
}
.comment-main { display: flex; min-width: 0; flex: 1; flex-direction: column; gap: 8rpx; }
.comment-meta { display: flex; align-items: baseline; gap: 12rpx; }
.comment-name { color: #16233b; font-size: 28rpx; font-weight: 700; }
.comment-time { color: #93a1b8; font-size: 22rpx; }
.comment-text { color: #33405a; font-size: 27rpx; line-height: 1.6; }
.comment-line { position: absolute; right: 0; bottom: 0; left: 86rpx; height: 2rpx; background: #f2f5fc; }
.sheet-input-row { display: flex; padding: 18rpx 26rpx 6rpx; align-items: center; gap: 16rpx; }
.sheet-input-box {
  display: flex; min-width: 0; height: 80rpx; padding: 0 18rpx 0 26rpx; align-items: center; flex: 1;
  border-radius: 999rpx; background: #f1f4fa;
}
.sheet-input { min-width: 0; flex: 1; height: 100%; color: #16233b; font-size: 26rpx; }
.sheet-ph { color: #9aa8c0; }
.emoji-btn { display: flex; width: 56rpx; height: 56rpx; align-items: center; justify-content: center; }
.emoji-icon { width: 40rpx; height: 40rpx; }
.send-btn {
  display: flex; width: 120rpx; height: 72rpx; align-items: center; justify-content: center; flex: none;
  border-radius: 999rpx; background: #dfe6f2; color: #fff; font-size: 27rpx; font-weight: 700;
}
.send-btn.ready { background: linear-gradient(135deg, #2b7bff 0%, #0a56fb 100%); }
@media screen and (min-width: 768px) {
  .sheet { width: 750rpx; border-radius: 36rpx 36rpx 0 0; }
}
</style>
