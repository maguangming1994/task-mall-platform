<template>
  <view class="page">
    <view class="card">
      <text class="section-title">路线信息</text>
      <view class="field">
        <text class="label">出发地</text>
        <input v-model="form.origin" class="input" maxlength="120" placeholder="例如：东校区南门" />
      </view>
      <view class="field">
        <text class="label">目的地</text>
        <input v-model="form.destination" class="input" maxlength="120" placeholder="例如：高铁站 / 机场" />
      </view>
      <view class="field-row">
        <view class="field half">
          <text class="label">出发日期</text>
          <picker mode="date" :value="form.date" :start="today" @change="onDateChange">
            <view class="input picker">{{ form.date || '选择日期' }}</view>
          </picker>
        </view>
        <view class="field half">
          <text class="label">出发时间</text>
          <picker mode="time" :value="form.time" @change="onTimeChange">
            <view class="input picker">{{ form.time || '选择时间' }}</view>
          </picker>
        </view>
      </view>
      <view class="field-row">
        <view class="field half">
          <text class="label">可坐人数</text>
          <view class="stepper">
            <text class="step-btn" @click="changeSeats(-1)">−</text>
            <text class="step-value">{{ form.seats_total }} 座</text>
            <text class="step-btn" @click="changeSeats(1)">＋</text>
          </view>
        </view>
        <view class="field half">
          <text class="label">人均费用（元）</text>
          <input v-model="form.price" class="input" type="digit" placeholder="留空为面议" />
        </view>
      </view>
      <view class="field">
        <text class="label">车型</text>
        <picker :range="vehicleOptions" :value="vehicleIndex" @change="onVehicleChange">
          <view class="input picker">{{ vehicleOptions[vehicleIndex] }}</view>
        </picker>
      </view>
    </view>

    <view class="card">
      <text class="section-title">补充说明</text>
      <view class="field">
        <text class="label">集合方式</text>
        <input v-model="form.contact_note" class="input" maxlength="255" placeholder="例如：提前十分钟在南门集合" />
      </view>
      <view class="field">
        <text class="label">行程说明</text>
        <textarea v-model="form.description" class="textarea" maxlength="1000" placeholder="行李数量、是否接受中途上下车等（选填）" />
      </view>
    </view>

    <button class="submit" :disabled="submitting" @click="submit">{{ submitting ? '发布中…' : '发布拼车行程' }}</button>
    <text class="tip">发布后你默认占 1 座，可在详情页取消行程</text>
  </view>
</template>

<script setup lang="ts">
import { reactive, ref } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import { createCarpoolTrip } from '@/api/carpool'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'

const auth = useAuthStore()
const submitting = ref(false)
const today = new Date().toISOString().slice(0, 10)
const vehicleOptions = ['轿车', 'SUV', '七座商务', '其他']
const vehicleIndex = ref(0)
const form = reactive({
  origin: '',
  destination: '',
  date: today,
  time: '08:00',
  seats_total: 3,
  price: '',
  contact_note: '',
  description: '',
})

onShow(() => {
  if (!auth.isAuthenticated) navigateToLogin('/pages/carpool/index')
})

function onDateChange(event: { detail: { value: string } }) {
  form.date = event.detail.value
}

function onTimeChange(event: { detail: { value: string } }) {
  form.time = event.detail.value
}

function onVehicleChange(event: { detail: { value: string } }) {
  vehicleIndex.value = Number(event.detail.value)
}

function changeSeats(delta: number) {
  form.seats_total = Math.min(8, Math.max(2, form.seats_total + delta))
}

async function submit() {
  if (submitting.value) return
  if (!auth.isAuthenticated) return navigateToLogin('/pages/carpool/index')
  if (!form.origin.trim() || !form.destination.trim()) {
    return uni.showToast({ title: '请填写出发地和目的地', icon: 'none' })
  }
  if (!form.date || !form.time) {
    return uni.showToast({ title: '请选择出发日期和时间', icon: 'none' })
  }
  const price = form.price.trim() === '' ? null : Number(form.price)
  if (price !== null && (Number.isNaN(price) || price < 0)) {
    return uni.showToast({ title: '请填写有效的人均费用', icon: 'none' })
  }

  submitting.value = true
  try {
    const trip = await createCarpoolTrip(auth.accessToken, {
      origin: form.origin.trim(),
      destination: form.destination.trim(),
      depart_at: `${form.date} ${form.time}:00`,
      seats_total: form.seats_total,
      price_per_person: price,
      vehicle_type: vehicleOptions[vehicleIndex.value],
      contact_note: form.contact_note.trim() || null,
      description: form.description.trim() || null,
    })
    uni.showToast({ title: '发布成功', icon: 'success' })
    setTimeout(() => {
      uni.redirectTo({ url: `/pages/carpool-detail/index?id=${trip.id}` })
    }, 400)
  } catch (error) {
    uni.showToast({ title: error instanceof Error ? error.message : '发布失败，请稍后重试', icon: 'none' })
  } finally {
    submitting.value = false
  }
}
</script>

<style scoped>
.page { min-height: 100vh; background: #f6f9f9; padding: 24rpx 28rpx 60rpx; box-sizing: border-box; display: flex; flex-direction: column; gap: 22rpx; }
.card { background: #fff; border-radius: 24rpx; padding: 28rpx; box-shadow: 0 10rpx 30rpx rgba(15, 23, 42, 0.05); display: flex; flex-direction: column; gap: 22rpx; }
.section-title { font-size: 30rpx; font-weight: 600; color: #0f172a; }
.field { display: flex; flex-direction: column; gap: 10rpx; }
.field-row { display: flex; gap: 20rpx; }
.half { flex: 1; min-width: 0; }
.label { font-size: 25rpx; color: #64748b; }
.input { height: 80rpx; background: #f8fafc; border-radius: 16rpx; padding: 0 22rpx; font-size: 27rpx; color: #0f172a; border: 1rpx solid #e2e8f0; box-sizing: border-box; }
.picker { display: flex; align-items: center; }
.textarea { width: 100%; min-height: 160rpx; background: #f8fafc; border-radius: 16rpx; padding: 20rpx 22rpx; font-size: 27rpx; color: #0f172a; border: 1rpx solid #e2e8f0; box-sizing: border-box; }
.stepper { display: flex; align-items: center; justify-content: space-between; background: #f8fafc; border-radius: 16rpx; border: 1rpx solid #e2e8f0; height: 80rpx; padding: 0 12rpx; box-sizing: border-box; }
.step-btn { width: 52rpx; height: 52rpx; border-radius: 50%; background: #e0e7ff; color: #1d4ed8; font-size: 34rpx; display: flex; align-items: center; justify-content: center; }
.step-value { font-size: 27rpx; color: #0f172a; font-weight: 600; }
.submit { height: 92rpx; line-height: 92rpx; background: #1d4ed8; color: #fff; font-size: 30rpx; border-radius: 999rpx; box-shadow: 0 16rpx 30rpx rgba(29, 78, 216, 0.26); }
.submit[disabled] { opacity: 0.6; }
.tip { text-align: center; font-size: 23rpx; color: #94a3b8; }
</style>