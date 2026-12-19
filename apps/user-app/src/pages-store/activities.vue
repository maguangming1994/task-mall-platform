<template>
  <view class="page">
    <view class="section">
      <text class="section-title">{{ editingId ? '编辑活动' : '新建活动' }}</text>
      <view class="types">
        <view v-for="item in typeOptions" :key="item.value" class="type" :class="{ active: form.type === item.value }" @tap="form.type = item.value">{{ item.label }}</view>
      </view>
      <view class="field"><text class="label">活动标题</text><input v-model="form.title" class="input" maxlength="80" placeholder="如：满 30 减 5" /></view>
      <view v-if="form.type === 'full_reduction'" class="field"><text class="label">门槛金额（元）</text><input v-model="form.thresholdYuan" class="input" type="digit" placeholder="0.00" /></view>
      <view class="field"><text class="label">优惠金额（元）</text><input v-model="form.discountYuan" class="input" type="digit" placeholder="0.00" /></view>
      <button class="save" :loading="saving" :disabled="saving" @tap="save">{{ editingId ? '保存修改' : '创建活动' }}</button>
      <text v-if="editingId" class="cancel" @tap="resetForm">取消编辑</text>
    </view>

    <view class="section">
      <text class="section-title">门店活动</text>
      <view v-if="loading" class="hint">加载中…</view>
      <view v-else-if="activities.length === 0" class="hint">暂无活动。</view>
      <view v-for="activity in activities" :key="activity.id" class="activity">
        <view class="activity-main">
          <text class="activity-title">{{ activity.title }}</text>
          <text class="activity-meta">{{ typeLabel(activity.type) }} · {{ activity.running ? '进行中' : activity.enabled ? '未开始/已结束' : '已停用' }}</text>
        </view>
        <view class="activity-ops">
          <text class="op" @tap="edit(activity)">编辑</text>
          <text class="op danger" @tap="remove(activity)">删除</text>
        </view>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { onShow } from '@dcloudio/uni-app'
import { reactive, ref } from 'vue'
import {
  createManagerActivity,
  deleteManagerActivity,
  listManagerActivities,
  updateManagerActivity,
  type StoreActivity,
} from '@/api/stores'
import { requireStoreSession } from '@/utils/storeSession'

const session = requireStoreSession()
const activities = ref<StoreActivity[]>([])
const loading = ref(true)
const saving = ref(false)
const editingId = ref('')
const form = reactive({
  type: 'full_reduction' as 'full_reduction' | 'new_customer' | 'pickup_discount',
  title: '',
  thresholdYuan: '',
  discountYuan: '',
})
const typeOptions = [
  { value: 'full_reduction' as const, label: '满减活动' },
  { value: 'new_customer' as const, label: '新客优惠' },
  { value: 'pickup_discount' as const, label: '自提优惠' },
]
const toast = (title: string) => uni.showToast({ title, icon: 'none' })
const typeLabel = (value: string) => typeOptions.find((item) => item.value === value)?.label || value

const load = async () => {
  if (!session) return
  loading.value = true
  try {
    activities.value = (await listManagerActivities(session.token)).items
  } catch (error) {
    toast(error instanceof Error ? error.message : '活动加载失败')
  } finally {
    loading.value = false
  }
}

const resetForm = () => {
  editingId.value = ''
  form.title = ''
  form.thresholdYuan = ''
  form.discountYuan = ''
}

const edit = (activity: StoreActivity) => {
  editingId.value = activity.id
  form.type = activity.type
  form.title = activity.title
  form.thresholdYuan = activity.threshold_amount ? (activity.threshold_amount / 100).toFixed(2) : ''
  form.discountYuan = (activity.discount_amount / 100).toFixed(2)
}

const save = async () => {
  if (!session || saving.value) return
  if (form.title.trim() === '') return toast('请输入活动标题')
  const discount = Math.round(Number(form.discountYuan || 0) * 100)
  if (discount < 1) return toast('请输入优惠金额')
  const threshold = Math.round(Number(form.thresholdYuan || 0) * 100)
  if (form.type === 'full_reduction' && threshold < 1) return toast('满减活动需填写门槛金额')
  const payload = {
    type: form.type,
    title: form.title.trim(),
    threshold_amount: threshold,
    discount_amount: discount,
  }
  saving.value = true
  try {
    if (editingId.value) {
      await updateManagerActivity(session.token, editingId.value, payload)
    } else {
      await createManagerActivity(session.token, payload)
    }
    toast('已保存')
    resetForm()
    await load()
  } catch (error) {
    toast(error instanceof Error ? error.message : '保存失败')
  } finally {
    saving.value = false
  }
}

const remove = async (activity: StoreActivity) => {
  if (!session) return
  const modal = await uni.showModal({ title: '删除活动', content: `确认删除「${activity.title}」？`, confirmText: '删除', confirmColor: '#dc2626' }).catch(() => null)
  if (!modal?.confirm) return
  try {
    await deleteManagerActivity(session.token, activity.id)
    toast('已删除')
    await load()
  } catch (error) {
    toast(error instanceof Error ? error.message : '删除失败')
  }
}

onShow(() => { void load() })
</script>

<style scoped>
@import './store-theme.css';
.page { min-height: 100vh; background: linear-gradient(180deg,#e3f7eb,#f5f8f6 420rpx); padding: 24rpx 24rpx 80rpx; box-sizing: border-box; }
.section { padding: 24rpx; margin-bottom: 18rpx; border-radius: 20rpx; background: #fff; }
.section-title { display: block; margin-bottom: 16rpx; color: #111827; font-size: 28rpx; font-weight: 700; }
.types { display: flex; gap: 12rpx; margin-bottom: 8rpx; }
.type { flex: 1; padding: 12rpx 0; border-radius: 12rpx; background: #f2f4f3; color: #6b7280; font-size: 23rpx; text-align: center; }
.type.active { background: #e7f9ef; color: #08a152; font-weight: 600; }
.field { display: flex; align-items: center; gap: 16rpx; padding: 14rpx 0; border-bottom: 1rpx solid #f3f4f6; }
.label { width: 220rpx; color: #4b5563; font-size: 24rpx; }
.input { flex: 1; font-size: 24rpx; }
.save { margin-top: 20rpx; border-radius: 14rpx; background: #08a152; color: #fff; font-size: 26rpx; }
.save::after { border: 0; }
.cancel { display: block; margin-top: 12rpx; color: #6b7280; font-size: 23rpx; text-align: center; }
.hint { padding: 24rpx 0; color: #9ca3af; font-size: 24rpx; text-align: center; }
.activity { display: flex; align-items: center; justify-content: space-between; gap: 16rpx; padding: 18rpx 0; border-bottom: 1rpx solid #f3f4f6; }
.activity:last-child { border-bottom: 0; }
.activity-title { display: block; color: #111827; font-size: 26rpx; font-weight: 600; }
.activity-meta { display: block; margin-top: 6rpx; color: #9ca3af; font-size: 21rpx; }
.activity-ops { display: flex; gap: 20rpx; }
.op { color: #2563eb; font-size: 23rpx; }
.op.danger { color: #dc2626; }
</style>
