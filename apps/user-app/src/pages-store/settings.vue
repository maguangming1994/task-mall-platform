<template>
  <view class="page">
    <view class="section">
      <text class="section-title">门店资料</text>
      <view class="field"><text class="label">门店名称</text><input v-model="form.name" class="input" :disabled="!canManageIdentity" maxlength="80" /></view>
      <view class="field"><text class="label">联系电话</text><input v-model="form.contact_phone" class="input" :disabled="!canManageIdentity" maxlength="11" /></view>
      <view class="field"><text class="label">门店简介</text><textarea v-model="form.description" class="textarea" maxlength="500" /></view>
      <view class="field"><text class="label">门店地址</text><input v-model="form.address" class="input" maxlength="255" /></view>
      <view class="field stack">
        <text class="label">门店 Logo</text>
        <view class="logo-box">
          <image v-if="form.logo_url" class="logo-preview" :src="form.logo_url" mode="aspectFill" @tap="chooseLogo" />
          <view v-else class="logo-empty" @tap="chooseLogo">＋</view>
          <view class="logo-actions">
            <text class="logo-action" @tap="chooseLogo">{{ form.logo_url ? '更换 Logo' : '上传 Logo' }}</text>
            <text v-if="form.logo_url" class="logo-action danger" @tap="form.logo_url = ''">移除</text>
          </view>
        </view>
      </view>
    </view>

    <view class="section">
      <text class="section-title">资质与门店实拍</text>

      <view class="credential-row">
        <view class="credential-main" @tap="chooseCredential('business_license')">
          <image v-if="credentialForm.business_license_url" class="credential-thumb" :src="credentialForm.business_license_url" mode="aspectFill" />
          <view v-else class="credential-empty">＋</view>
          <view class="credential-info">
            <text class="credential-name">营业执照</text>
            <text class="credential-status" :class="{ ok: Boolean(credentialForm.business_license_url) }">{{ credentialForm.business_license_url ? '已上传' : '待上传' }}</text>
          </view>
        </view>
        <view class="credential-actions">
          <text class="link" @tap="chooseCredential('business_license')">{{ credentialForm.business_license_url ? '更换图片' : '上传图片' }}</text>
        </view>
      </view>
      <view class="field"><text class="label">证照编号</text><input v-model="credentialForm.license_no" class="input" maxlength="60" placeholder="可手动填写或由 AI 识别" /></view>
      <view class="field">
        <text class="label">有效期至</text>
        <picker mode="date" :value="credentialForm.license_expire_at" @change="onCredentialDateChange('license_expire_at', $event)">
          <view class="pick-value">{{ credentialForm.license_expire_at || '请选择有效期' }}</view>
        </picker>
      </view>

      <view class="credential-row separated">
        <view class="credential-main" @tap="chooseCredential('food_license')">
          <image v-if="credentialForm.food_license_url" class="credential-thumb" :src="credentialForm.food_license_url" mode="aspectFill" />
          <view v-else class="credential-empty food">＋</view>
          <view class="credential-info">
            <text class="credential-name">食品经营许可证</text>
            <text class="credential-status" :class="{ ok: Boolean(credentialForm.food_license_url) }">{{ credentialForm.food_license_url ? '已上传' : '待上传' }}</text>
          </view>
        </view>
        <view class="credential-actions">
          <text class="link" @tap="chooseCredential('food_license')">{{ credentialForm.food_license_url ? '更换图片' : '上传图片' }}</text>
        </view>
      </view>
      <view class="field"><text class="label">许可证编号</text><input v-model="credentialForm.food_license_no" class="input" maxlength="60" placeholder="可手动填写或由 AI 识别" /></view>
      <view class="field">
        <text class="label">有效期至</text>
        <picker mode="date" :value="credentialForm.food_license_expire_at" @change="onCredentialDateChange('food_license_expire_at', $event)">
          <view class="pick-value">{{ credentialForm.food_license_expire_at || '请选择有效期' }}</view>
        </picker>
      </view>

      <view class="field stack">
        <text class="label">店内环境</text>
        <view class="env-grid">
          <view v-for="(url, index) in credentialForm.environment_images" :key="url" class="env-thumb-wrap">
            <image class="env-thumb" :src="url" mode="aspectFill" @tap="previewEnvironment(index)" />
            <text class="env-del" @tap.stop="removeEnvironment(index)">×</text>
          </view>
          <view v-if="credentialForm.environment_images.length < 6" class="env-add" @tap="chooseEnvironment">
            <text class="env-add-plus">＋</text>
            <text>上传实拍</text>
          </view>
        </view>
      </view>
      <text class="hint">请上传清晰证照图片并填写有效期；店内环境建议上传 3-6 张。</text>
      <button class="credential-save" :loading="credentialSaving" :disabled="credentialSaving" @tap="saveCredentials">保存资质信息</button>
    </view>

    <view class="section">
      <text class="section-title">营业时间</text>
      <view v-for="(period, index) in periods" :key="index" class="period-row">
        <picker mode="time" :value="period.start" @change="onPeriodChange(index, 'start', $event)">
          <view class="time-value">{{ period.start }}</view>
        </picker>
        <text class="period-sep">至</text>
        <picker mode="time" :value="period.end" @change="onPeriodChange(index, 'end', $event)">
          <view class="time-value">{{ period.end }}</view>
        </picker>
        <text class="period-remove" @tap="removePeriod(index)">×</text>
      </view>
      <text v-if="periods.length === 0" class="hint">未设置营业时间，将按全天营业处理。</text>
      <view class="hours-actions">
        <text v-if="periods.length < maxPeriods" class="hours-add" @tap="addPeriod">＋ 添加时段</text>
        <text class="hours-all-day" @tap="setAllDay">全天营业</text>
      </view>
      <text class="hint">支持多时段，例如 09:00-12:00、14:00-21:00，最多 {{ maxPeriods }} 段。</text>
    </view>

    <view class="section">
      <text class="section-title">履约与结算</text>
      <view class="field"><text class="label">门店运费（元）</text><input v-model="shippingFeeYuan" class="input" type="digit" placeholder="0.00" /></view>
      <view class="field"><text class="label">餐盒费（元/单）</text><input v-model="packageFeeYuan" class="input" type="digit" placeholder="0.00" /></view>
      <view class="field"><text class="label">包邮门槛（元）</text><input v-model="freeShippingYuan" class="input" type="digit" placeholder="不设置则留空" /></view>
      <view class="field stack">
        <text class="label">配送范围</text>
        <view class="stack-main">
          <view class="switch-row">
            <text class="switch-label">不限配送范围</text>
            <switch :checked="unlimitedRadius" color="#078653" @change="onUnlimitedChange" />
          </view>
          <input v-if="!unlimitedRadius" v-model="radiusMeters" class="input range-input" type="number" placeholder="100 - 50000 米" />
          <text v-else class="hint">开启后不再按距离限制下单范围，需先确认门店坐标正确。</text>
        </view>
      </view>
      <view class="field"><text class="label">库存预警阈值</text><input v-model="lowStockThreshold" class="input" type="number" placeholder="可售数量低于该值时预警" /></view>
      <view class="field stack">
        <text class="label">门店坐标</text>
        <view class="stack-main">
          <text class="location-text">{{ locationText }}</text>
          <view class="location-actions">
            <text class="location-btn" @tap="pickMapLocation">地图选点</text>
            <text class="location-btn ghost" @tap="manualLocation = !manualLocation">{{ manualLocation ? '收起手填' : '手动填写' }}</text>
            <text v-if="hasLocation" class="location-btn danger" @tap="clearLocation">清除</text>
          </view>
          <view v-if="manualLocation" class="location-inputs">
            <input v-model="latitude" class="input" type="digit" placeholder="纬度，如 39.9000000" />
            <input v-model="longitude" class="input" type="digit" placeholder="经度，如 116.4000000" />
          </view>
        </view>
      </view>
      <text class="hint">平台统一收款，按门店商品实付金额扣除平台抽成后结算。</text>
    </view>

    <button class="save" :loading="saving" :disabled="saving" @tap="save">保存门店设置</button>

    <view class="section members">
      <view class="section-head">
        <text class="section-title">门店成员</text>
        <text v-if="isOwner" class="add" @tap="memberModal = true">＋ 添加成员</text>
      </view>
      <view v-for="member in members" :key="member.id" class="member">
        <view class="member-main">
          <text class="member-name">{{ member.nickname || '未设置昵称' }}<text class="member-role">{{ member.role_label }}</text></text>
          <text class="member-phone">{{ member.phone_masked || '' }} · {{ member.status === 'active' ? '使用中' : '已移除' }}</text>
        </view>
        <text v-if="isOwner && member.role !== 'owner' && member.status === 'active'" class="remove" @tap="remove(member)">移除</text>
      </view>
      <text v-if="members.length === 0" class="hint">暂无成员。</text>
    </view>

    <view v-if="memberModal" class="mask" @tap="memberModal = false">
      <view class="sheet" @tap.stop>
        <text class="sheet-title">添加门店成员</text>
        <input v-model="memberPhone" class="sheet-input" type="number" maxlength="11" placeholder="成员注册手机号" />
        <view class="roles">
          <view class="role" :class="{ active: memberRole === 'staff' }" @tap="memberRole = 'staff'">店员</view>
          <view class="role" :class="{ active: memberRole === 'cashier' }" @tap="memberRole = 'cashier'">收银</view>
          <view class="role" :class="{ active: memberRole === 'finance' }" @tap="memberRole = 'finance'">财务</view>
          <view class="role" :class="{ active: memberRole === 'manager' }" @tap="memberRole = 'manager'">店长</view>
        </view>
        <button class="sheet-submit" :loading="adding" :disabled="adding" @tap="addMember">确认添加</button>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import {
  addStoreMember,
  getStoreManagerProfile,
  listStoreMembers,
  removeStoreMember,
  updateManagerStore,
  updateManagerStoreCredentials,
  uploadStoreImage,
  type StoreMemberView,
} from '@/api/stores'
import { requireStoreSession } from '@/utils/storeSession'

type BusinessPeriod = { start: string; end: string }

const maxPeriods = 4
const session = requireStoreSession()
const canManageIdentity = ref(false)
const form = reactive({ name: '', contact_phone: '', description: '', address: '', logo_url: '' })
const credentialForm = reactive({
  business_license_url: '',
  food_license_url: '',
  license_no: '',
  license_expire_at: '',
  food_license_no: '',
  food_license_expire_at: '',
  environment_images: [] as string[],
})
const credentialSaving = ref(false)
const periods = ref<BusinessPeriod[]>([])
const unlimitedRadius = ref(false)
const shippingFeeYuan = ref('')
const packageFeeYuan = ref('')
const freeShippingYuan = ref('')
const radiusMeters = ref('')
const lowStockThreshold = ref('5')
const latitude = ref('')
const longitude = ref('')
const manualLocation = ref(false)
const members = ref<StoreMemberView[]>([])
const saving = ref(false)
const memberModal = ref(false)
const memberPhone = ref('')
const memberRole = ref<'staff' | 'cashier' | 'finance' | 'manager'>('staff')
const adding = ref(false)
const isOwner = computed(() => members.value.some((member) => member.role === 'owner' && member.status === 'active'))
const hasLocation = computed(() => latitude.value.trim() !== '' && longitude.value.trim() !== '')
const locationText = computed(() => (hasLocation.value ? `纬度 ${latitude.value}，经度 ${longitude.value}` : '尚未设置门店坐标'))

const toast = (title: string) => uni.showToast({ title, icon: 'none' })

const padTime = (value: string) => {
  const [hour, minute] = value.split(':')
  return `${(hour || '00').padStart(2, '0')}:${(minute || '00').slice(0, 2)}`
}

const parseBusinessHours = (raw: string | null): BusinessPeriod[] => {
  if (!raw) return []
  const result: BusinessPeriod[] = []
  const pattern = /(\d{1,2}:\d{2})\s*[-~至]\s*(\d{1,2}:\d{2})/g
  let match: RegExpExecArray | null
  while ((match = pattern.exec(raw)) !== null && result.length < maxPeriods) {
    result.push({ start: padTime(match[1]), end: padTime(match[2]) })
  }
  return result
}

const serializeBusinessHours = (): string | null => {
  if (periods.value.length === 0) return null
  return periods.value.map((period) => `${period.start}-${period.end}`).join(',')
}

const onPeriodChange = (index: number, field: 'start' | 'end', event: any) => {
  const period = periods.value[index]
  if (!period) return
  period[field] = padTime(String(event.detail.value))
}

const addPeriod = () => {
  if (periods.value.length >= maxPeriods) return
  periods.value.push({ start: '09:00', end: '21:00' })
}

const removePeriod = (index: number) => {
  periods.value.splice(index, 1)
}

const setAllDay = () => {
  periods.value = [{ start: '00:00', end: '23:59' }]
}

const onUnlimitedChange = (event: any) => {
  unlimitedRadius.value = Boolean(event.detail.value)
  if (!unlimitedRadius.value && radiusMeters.value.trim() === '') {
    radiusMeters.value = '3000'
  }
}

const load = async () => {
  if (!session) return
  try {
    const [profile, memberList] = await Promise.all([getStoreManagerProfile(session.token), listStoreMembers(session.token)])
    canManageIdentity.value = profile.member.role === 'owner'
    form.name = profile.store.name
    form.contact_phone = profile.store.contact_phone
    form.description = profile.store.description || ''
    form.address = profile.store.address || ''
    form.logo_url = profile.store.logo_url || ''
    credentialForm.business_license_url = profile.store.business_license_url || ''
    credentialForm.food_license_url = profile.store.food_license_url || ''
    credentialForm.license_no = profile.store.license_no || ''
    credentialForm.license_expire_at = profile.store.license_expire_at || ''
    credentialForm.food_license_no = profile.store.food_license_no || ''
    credentialForm.food_license_expire_at = profile.store.food_license_expire_at || ''
    credentialForm.environment_images = [...(profile.store.environment_images || [])]
    periods.value = parseBusinessHours(profile.store.business_hours)
    shippingFeeYuan.value = (profile.store.shipping_fee_amount / 100).toFixed(2)
    packageFeeYuan.value = ((profile.store.package_fee_amount || 0) / 100).toFixed(2)
    freeShippingYuan.value = profile.store.free_shipping_threshold === null ? '' : (profile.store.free_shipping_threshold / 100).toFixed(2)
    const radius = profile.store.delivery_radius_meters ?? 0
    unlimitedRadius.value = radius <= 0
    radiusMeters.value = radius > 0 ? String(radius) : ''
    lowStockThreshold.value = String(profile.store.low_stock_threshold ?? 5)
    latitude.value = profile.store.latitude == null ? '' : String(profile.store.latitude)
    longitude.value = profile.store.longitude == null ? '' : String(profile.store.longitude)
    members.value = memberList.items
  } catch (error) {
    toast(error instanceof Error ? error.message : '加载失败')
  }
}

const chooseLogo = () => {
  if (!session) return
  uni.chooseImage({
    count: 1,
    sizeType: ['compressed'],
    success: async (result) => {
      uni.showLoading({ title: '上传中' })
      try {
        const uploaded = await uploadStoreImage(session.token, result.tempFilePaths[0])
        form.logo_url = uploaded.url
      } catch (error) {
        toast(error instanceof Error ? error.message : '上传失败')
      } finally {
        uni.hideLoading()
      }
    },
  })
}

const onCredentialDateChange = (field: 'license_expire_at' | 'food_license_expire_at', event: any) => {
  credentialForm[field] = String(event.detail.value)
}

const chooseCredential = (type: 'business_license' | 'food_license') => {
  if (!session) return
  uni.chooseImage({
    count: 1,
    sizeType: ['compressed'],
    success: async (result) => {
      uni.showLoading({ title: '上传中' })
      try {
        const uploaded = await uploadStoreImage(session.token, result.tempFilePaths[0])
        if (type === 'business_license') credentialForm.business_license_url = uploaded.url
        else credentialForm.food_license_url = uploaded.url
      } catch (error) {
        toast(error instanceof Error ? error.message : '上传失败')
        return
      } finally {
        uni.hideLoading()
      }
      toast('图片已上传，请填写证照信息')
    },
  })
}

const chooseEnvironment = () => {
  if (!session) return
  const remaining = 6 - credentialForm.environment_images.length
  if (remaining <= 0) return toast('最多上传 6 张店内实拍')
  uni.chooseImage({
    count: remaining,
    sizeType: ['compressed'],
    success: async (result) => {
      uni.showLoading({ title: '上传中' })
      try {
        for (const path of result.tempFilePaths) {
          if (credentialForm.environment_images.length >= 6) break
          const uploaded = await uploadStoreImage(session.token, path)
          credentialForm.environment_images.push(uploaded.url)
        }
      } catch (error) {
        toast(error instanceof Error ? error.message : '上传失败')
      } finally {
        uni.hideLoading()
      }
    },
  })
}

const removeEnvironment = (index: number) => {
  credentialForm.environment_images.splice(index, 1)
}

const previewEnvironment = (index: number) => {
  const current = credentialForm.environment_images[index]
  uni.previewImage({ urls: credentialForm.environment_images, ...(current ? { current } : {}) })
}

const saveCredentials = async () => {
  if (!session) return
  credentialSaving.value = true
  try {
    await updateManagerStoreCredentials(session.token, {
      business_license_url: credentialForm.business_license_url || null,
      food_license_url: credentialForm.food_license_url || null,
      environment_images: credentialForm.environment_images,
      license_no: credentialForm.license_no.trim() || null,
      license_expire_at: credentialForm.license_expire_at || null,
      food_license_no: credentialForm.food_license_no.trim() || null,
      food_license_expire_at: credentialForm.food_license_expire_at || null,
    })
    toast('资质信息已保存')
    await load()
  } catch (error) {
    toast(error instanceof Error ? error.message : '保存失败')
  } finally {
    credentialSaving.value = false
  }
}

const pickMapLocation = async () => {
  // #ifndef MP-WEIXIN
  manualLocation.value = true
  toast('当前平台请手动填写门店坐标')
  return
  // #endif
  // #ifdef MP-WEIXIN
  try {
    const options: UniApp.ChooseLocationOptions = {}
    if (hasLocation.value) {
      options.latitude = Number(latitude.value)
      options.longitude = Number(longitude.value)
    }
    const picked = await uni.chooseLocation(options)
    latitude.value = String(picked.latitude)
    longitude.value = String(picked.longitude)
    if (!form.address.trim()) {
      form.address = (picked.address || picked.name || '').slice(0, 255)
    }
  } catch (error) {
    const message = String((error as { errMsg?: unknown } | null)?.errMsg || '')
    if (/cancel/i.test(message)) return
    if (/auth deny|auth denied|authorize denied|user denied|permission denied/i.test(message)) {
      const guide = await uni.showModal({
        title: '需要位置权限',
        content: '请在设置中允许使用位置，再重新进行地图选点；也可以选择手动填写坐标。',
        confirmText: '去设置',
        cancelText: '手动填写',
      }).catch(() => null)
      if (guide?.confirm) uni.openSetting({ fail: () => toast('无法打开设置，请手动填写坐标') })
      else if (guide) manualLocation.value = true
      return
    }
    toast('地图选点失败，可重试或手动填写')
  }
  // #endif
}

const clearLocation = () => {
  latitude.value = ''
  longitude.value = ''
}

const save = async () => {
  if (!session) return
  const businessHours = serializeBusinessHours()
  if (businessHours !== null && businessHours.length > 60) return toast('营业时间过长，请减少时段')
  if (periods.value.some((period) => period.start === period.end)) return toast('营业时段的开始与结束时间不能相同')
  const onlyOneCoordinate = (latitude.value.trim() === '') !== (longitude.value.trim() === '')
  if (onlyOneCoordinate) return toast('请同时填写纬度与经度，或清除坐标')
  if (hasLocation.value) {
    const lat = Number(latitude.value)
    const lng = Number(longitude.value)
    if (!Number.isFinite(lat) || !Number.isFinite(lng) || lat < -90 || lat > 90 || lng < -180 || lng > 180) return toast('门店坐标格式不正确')
  }
  let radius = 0
  if (!unlimitedRadius.value) {
    const parsed = Number(radiusMeters.value)
    if (!Number.isInteger(parsed) || parsed < 100 || parsed > 50000) return toast('配送范围需在 100 - 50000 米之间')
    radius = parsed
  }
  const payload: Record<string, unknown> = {
    description: form.description.trim() || null,
    address: form.address.trim() || null,
    business_hours: businessHours,
    logo_url: form.logo_url.trim() || null,
    shipping_fee_amount: Math.round(Number(shippingFeeYuan.value || 0) * 100),
    package_fee_amount: Math.round(Number(packageFeeYuan.value || 0) * 100),
    free_shipping_threshold: freeShippingYuan.value.trim() === '' ? null : Math.round(Number(freeShippingYuan.value) * 100),
    latitude: latitude.value.trim() === '' ? null : Number(latitude.value),
    longitude: longitude.value.trim() === '' ? null : Number(longitude.value),
    low_stock_threshold: Math.max(0, Math.round(Number(lowStockThreshold.value || 5))),
    delivery_radius_meters: radius,
  }
  if (canManageIdentity.value) {
    payload.name = form.name.trim()
    payload.contact_phone = form.contact_phone.trim()
  }
  saving.value = true
  try {
    await updateManagerStore(session.token, payload)
    toast('已保存')
    await load()
  } catch (error) {
    toast(error instanceof Error ? error.message : '保存失败')
  } finally {
    saving.value = false
  }
}

const addMember = async () => {
  if (!session) return
  if (!/^1[3-9]\d{9}$/.test(memberPhone.value)) return toast('请输入正确的手机号')
  adding.value = true
  try {
    await addStoreMember(session.token, { phone: memberPhone.value, role: memberRole.value })
    toast('成员已添加')
    memberModal.value = false
    memberPhone.value = ''
    await load()
  } catch (error) {
    toast(error instanceof Error ? error.message : '添加失败')
  } finally {
    adding.value = false
  }
}

const remove = (member: StoreMemberView) => {
  if (!session) return
  uni.showModal({
    title: '移除成员',
    content: `确认移除 ${member.nickname || '该成员'} 的门店权限？`,
    success: async (result) => {
      if (!result.confirm) return
      try {
        await removeStoreMember(session.token, member.id)
        toast('已移除')
        await load()
      } catch (error) {
        toast(error instanceof Error ? error.message : '移除失败')
      }
    },
  })
}

onMounted(() => { void load() })
</script>

<style scoped>
@import './store-theme.css';
.page { min-height: 100vh; background: linear-gradient(180deg,#e3f7eb,#f5f8f6 420rpx); padding: 24rpx 24rpx 80rpx; box-sizing: border-box; }
.section { background: #fff; border-radius: 20rpx; padding: 8rpx 24rpx 24rpx; margin-bottom: 20rpx; }
.section-title { display: block; font-size: 28rpx; font-weight: 700; color: #111827; padding: 22rpx 0 8rpx; }
.section-head { display: flex; justify-content: space-between; align-items: center; }
.add { font-size: 24rpx; color: #078653; }
.field { display: flex; align-items: center; padding: 20rpx 0; border-bottom: 1rpx solid #f3f4f6; }
.field:last-child { border-bottom: none; }
.field.stack { align-items: flex-start; }
.stack-main { flex: 1; min-width: 0; }
.label { width: 210rpx; font-size: 24rpx; color: #6b7280; flex-shrink: 0; }
.input, .textarea { flex: 1; font-size: 27rpx; color: #111827; }
.textarea { height: 120rpx; padding-top: 12rpx; }
.logo-box { flex: 1; display: flex; align-items: center; gap: 20rpx; }
.logo-preview, .logo-empty { width: 112rpx; height: 112rpx; border-radius: 20rpx; background: #e5f8ec; }
.logo-empty { display: flex; align-items: center; justify-content: center; color: #078653; font-size: 44rpx; }
.logo-actions { display: flex; flex-direction: column; gap: 14rpx; }
.logo-action { font-size: 24rpx; color: #078653; }
.logo-action.danger { color: #dc2626; }
.credential-row { display: flex; align-items: center; justify-content: space-between; gap: 16rpx; padding: 18rpx 0 6rpx; }
.credential-row.separated { margin-top: 16rpx; border-top: 1rpx solid #f3f4f6; padding-top: 24rpx; }
.credential-main { flex: 1; min-width: 0; display: flex; align-items: center; gap: 16rpx; }
.credential-thumb, .credential-empty { width: 104rpx; height: 76rpx; border-radius: 12rpx; background: #e5f8ec; flex: none; }
.credential-empty { display: flex; align-items: center; justify-content: center; color: #078653; font-size: 40rpx; background: #f3f6ff; border: 1rpx dashed #c7d7ff; }
.credential-empty.food { color: #ad6800; background: #fff7e6; border-color: #ffe2b0; }
.credential-info { flex: 1; min-width: 0; }
.credential-name { display: block; font-size: 26rpx; color: #111827; font-weight: 600; }
.credential-status { display: inline-block; margin-top: 6rpx; font-size: 20rpx; color: #6b7280; background: #f3f4f6; padding: 2rpx 10rpx; border-radius: 8rpx; }
.credential-status.ok { color: #078653; background: #e5f8ec; }
.credential-status.warn { color: #ad6800; background: #fff7e6; }
.credential-actions { flex: none; display: flex; flex-direction: column; gap: 10rpx; align-items: flex-end; }
.link { font-size: 22rpx; color: #078653; }
.pick-value { font-size: 27rpx; color: #111827; }
.env-grid { flex: 1; min-width: 0; display: grid; grid-template-columns: repeat(3, 1fr); gap: 12rpx; }
.env-thumb-wrap { position: relative; aspect-ratio: 1 / 1; border-radius: 12rpx; overflow: hidden; background: #f3f4f6; }
.env-thumb { width: 100%; height: 100%; }
.env-del { position: absolute; top: 4rpx; right: 4rpx; width: 32rpx; height: 32rpx; line-height: 30rpx; text-align: center; border-radius: 50%; background: rgba(17, 24, 39, 0.55); color: #fff; font-size: 22rpx; }
.env-add { aspect-ratio: 1 / 1; border-radius: 12rpx; border: 1rpx dashed #c7d7ff; background: #f7f9ff; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 4rpx; color: #6b7280; font-size: 20rpx; }
.env-add-plus { font-size: 36rpx; color: #078653; line-height: 1; }
.credential-save { margin-top: 22rpx; background: #078653; color: #fff; border-radius: 999rpx; font-size: 26rpx; }
.period-row { display: flex; align-items: center; gap: 12rpx; padding: 16rpx 0; border-bottom: 1rpx solid #f3f4f6; }
.time-value { min-width: 132rpx; text-align: center; padding: 14rpx 0; border-radius: 14rpx; background: #f3f4f6; font-size: 26rpx; color: #111827; }
.period-sep { font-size: 24rpx; color: #9ca3af; }
.period-remove { margin-left: auto; width: 56rpx; text-align: center; font-size: 36rpx; color: #9ca3af; }
.hours-actions { display: flex; align-items: center; gap: 28rpx; padding-top: 18rpx; }
.hours-add, .hours-all-day { font-size: 24rpx; color: #078653; }
.hours-all-day { color: #6b7280; }
.switch-row { display: flex; align-items: center; justify-content: space-between; }
.switch-label { font-size: 26rpx; color: #374151; }
.range-input { margin-top: 12rpx; }
.location-text { display: block; font-size: 24rpx; color: #374151; }
.location-actions { display: flex; flex-wrap: wrap; gap: 20rpx; margin-top: 12rpx; }
.location-btn { font-size: 24rpx; color: #078653; }
.location-btn.ghost { color: #6b7280; }
.location-btn.danger { color: #dc2626; }
.location-inputs { display: flex; flex-direction: column; gap: 12rpx; margin-top: 14rpx; }
.hint { display: block; padding: 16rpx 0 0; font-size: 20rpx; color: #9ca3af; line-height: 1.6; }
.save { background: #078653; color: #fff; border-radius: 999rpx; font-size: 28rpx; margin-bottom: 20rpx; }
.members { padding-bottom: 12rpx; }
.member { display: flex; align-items: center; justify-content: space-between; padding: 18rpx 0; border-top: 1rpx solid #f3f4f6; }
.member-main { flex: 1; min-width: 0; }
.member-name { font-size: 26rpx; color: #111827; }
.member-role { margin-left: 10rpx; font-size: 18rpx; color: #078653; background: #e5f8ec; padding: 2rpx 10rpx; border-radius: 999rpx; }
.member-phone { display: block; margin-top: 4rpx; font-size: 20rpx; color: #9ca3af; }
.remove { font-size: 22rpx; color: #dc2626; }
.mask { position: fixed; inset: 0; background: rgba(17, 24, 39, 0.45); display: flex; align-items: flex-end; z-index: 20; }
.sheet { width: 100%; background: #fff; border-radius: 28rpx 28rpx 0 0; padding: 32rpx 32rpx 56rpx; box-sizing: border-box; }
.sheet-title { display: block; font-size: 28rpx; font-weight: 700; color: #111827; }
.sheet-input { margin-top: 20rpx; background: #f3f4f6; border-radius: 16rpx; padding: 20rpx 24rpx; font-size: 26rpx; }
.roles { display: flex; gap: 16rpx; margin-top: 20rpx; }
.role { flex: 1; text-align: center; padding: 16rpx 0; border-radius: 16rpx; background: #f3f4f6; color: #6b7280; font-size: 24rpx; }
.role.active { background: #e5f8ec; color: #078653; font-weight: 600; }
.sheet-submit { margin-top: 28rpx; background: #078653; color: #fff; border-radius: 999rpx; font-size: 28rpx; }
</style>
