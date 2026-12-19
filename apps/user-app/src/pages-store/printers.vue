<template>
  <view class="page">
    <view class="nav-row" @tap="openJobs">
      <view><text class="nav-title">打印记录</text><text class="nav-caption">查看自动打印结果，失败可重试</text></view>
      <text class="nav-arrow">›</text>
    </view>
    <view class="section">
      <text class="section-title">{{ editingId ? '编辑小票机' : '添加小票机' }}</text>
      <view class="field"><text class="label">名称</text><input v-model="form.name" class="input" maxlength="60" placeholder="如：前台小票机" /></view>
      <view class="types">
        <view v-for="vendor in vendors" :key="vendor.code" class="type" :class="{ active: form.vendor === vendor.code }" @tap="form.vendor = vendor.code">{{ vendor.label }}</view>
      </view>
      <view class="field"><text class="label">{{ vendorMeta.snLabel }}</text><input v-model="form.sn" class="input" maxlength="64" :placeholder="vendorMeta.snPlaceholder" /></view>
      <view class="field"><text class="label">{{ vendorMeta.accountLabel }}</text><input v-model="form.username" class="input" maxlength="64" :placeholder="vendorMeta.accountPlaceholder" /></view>
      <view class="field"><text class="label">{{ vendorMeta.secretLabel }}</text><input v-model="form.secret" class="input" maxlength="200" password :placeholder="vendorMeta.secretPlaceholder" /></view>
      <view class="field"><text class="label">默认小票机</text><switch :checked="form.isDefault" color="#08a152" @change="toggleDefault" /></view>
      <button class="save" :loading="saving" :disabled="saving" @tap="save">{{ editingId ? '保存修改' : '添加小票机' }}</button>
      <text v-if="editingId" class="cancel" @tap="resetForm">取消编辑</text>
    </view>

    <view class="section">
      <text class="section-title">已配置小票机</text>
      <view v-if="loading" class="hint">加载中…</view>
      <view v-else-if="printers.length === 0" class="hint">还没有配置小票机。</view>
      <view v-for="printer in printers" :key="printer.id" class="printer">
        <view class="printer-main">
          <text class="printer-name">{{ printer.name }}<text class="printer-tag">{{ printer.vendor_label }}</text><text v-if="printer.is_default" class="printer-tag primary">默认</text></text>
          <text class="printer-meta">SN {{ printer.sn }} · {{ printer.status === 'enabled' ? '启用中' : '已停用' }}</text>
          <text v-if="printer.last_test_message" class="printer-meta">最近测试：{{ printer.last_test_message }}</text>
        </view>
        <view class="printer-ops">
          <text class="op" @tap="test(printer)">测试</text>
          <text class="op" @tap="edit(printer)">编辑</text>
          <text class="op danger" @tap="remove(printer)">删除</text>
        </view>
      </view>
    </view>
    <text class="tip">{{ vendorMeta.tip }}</text>
    <text class="tip">订单支付后可自动打印，也可在订单列表手动补打。</text>
  </view>
</template>

<script setup lang="ts">
import { onShow } from '@dcloudio/uni-app'
import { computed, reactive, ref } from 'vue'
import {
  createManagerPrinter,
  deleteManagerPrinter,
  listManagerPrinters,
  testManagerPrinter,
  updateManagerPrinter,
  type StorePrinterView,
} from '@/api/stores'
import { requireStoreSession } from '@/utils/storeSession'

const session = requireStoreSession()
const printers = ref<StorePrinterView[]>([])
const vendors = ref<Array<{ code: string; label: string; ready: boolean }>>([])
const loading = ref(true)
const saving = ref(false)
const editingId = ref('')
const form = reactive({ name: '', vendor: 'feie', sn: '', username: '', secret: '', isDefault: false })

const VENDOR_META: Record<string, { snLabel: string; snPlaceholder: string; accountLabel: string; accountPlaceholder: string; secretLabel: string; secretPlaceholder: string; tip: string }> = {
  feie: {
    snLabel: '打印机 SN',
    snPlaceholder: '飞鹅打印机底部 SN',
    accountLabel: '飞鹅账号（user）',
    accountPlaceholder: '飞鹅开放平台注册账号',
    secretLabel: '飞鹅接口密钥（ukey）',
    secretPlaceholder: '飞鹅开放平台 ukey',
    tip: '先在飞鹅开放平台把该 SN 添加到账号下，再填写账号与 ukey。',
  },
  daqu: {
    snLabel: '打印机 SN',
    snPlaceholder: '大趋打印机编号',
    accountLabel: '应用 ID（APPID）',
    accountPlaceholder: '大趋开放平台 APPID',
    secretLabel: '应用密钥（APPKEY）',
    secretPlaceholder: '大趋开放平台 APPKEY',
    tip: '先在大趋开放平台把设备绑定到该 APPID，再填写 APPID 与 APPKEY。',
  },
  shangpeng: {
    snLabel: '打印机 SN',
    snPlaceholder: '商鹏打印机编号',
    accountLabel: '应用 ID（appid）',
    accountPlaceholder: '商鹏开放平台 appid',
    secretLabel: '应用密钥（appsecret）',
    secretPlaceholder: '商鹏开放平台 appsecret',
    tip: '先在商鹏开放平台完成设备绑定，再填写 appid 与 appsecret。',
  },
}

const vendorMeta = computed(() => VENDOR_META[form.vendor] ?? VENDOR_META.feie)

const toast = (title: string) => uni.showToast({ title, icon: 'none' })

const load = async () => {
  if (!session) return
  loading.value = true
  try {
    const result = await listManagerPrinters(session.token)
    printers.value = result.items
    vendors.value = result.vendors
  } catch (error) {
    toast(error instanceof Error ? error.message : '加载失败')
  } finally {
    loading.value = false
  }
}

const toggleDefault = (event: Event) => {
  form.isDefault = Boolean((event as unknown as { detail?: { value?: boolean } }).detail?.value)
}

const resetForm = () => {
  editingId.value = ''
  form.name = ''
  form.vendor = 'feie'
  form.sn = ''
  form.username = ''
  form.secret = ''
  form.isDefault = false
}

const edit = (printer: StorePrinterView) => {
  editingId.value = printer.id
  form.name = printer.name
  form.vendor = printer.vendor
  form.sn = printer.sn
  form.username = printer.username || ''
  form.secret = ''
  form.isDefault = printer.is_default
}

const save = async () => {
  if (!session || saving.value) return
  if (!form.name.trim() || !form.sn.trim()) return toast('请填写名称和设备编号')
  const payload = {
    name: form.name.trim(),
    vendor: form.vendor,
    sn: form.sn.trim(),
    username: form.username.trim() || null,
    secret: form.secret.trim() || null,
    is_default: form.isDefault,
  }
  saving.value = true
  try {
    if (editingId.value) {
      await updateManagerPrinter(session.token, editingId.value, payload)
    } else {
      await createManagerPrinter(session.token, payload)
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

const test = async (printer: StorePrinterView) => {
  if (!session) return
  try {
    const result = await testManagerPrinter(session.token, printer.id)
    toast(result.message || '测试完成')
    await load()
  } catch (error) {
    toast(error instanceof Error ? error.message : '测试失败')
  }
}

const remove = async (printer: StorePrinterView) => {
  if (!session) return
  const modal = await uni.showModal({ title: '删除小票机', content: `确认删除「${printer.name}」？`, confirmText: '删除', confirmColor: '#dc2626' }).catch(() => null)
  if (!modal?.confirm) return
  try {
    await deleteManagerPrinter(session.token, printer.id)
    toast('已删除')
    await load()
  } catch (error) {
    toast(error instanceof Error ? error.message : '删除失败')
  }
}

onShow(() => { void load() })

const openJobs = () => uni.navigateTo({ url: '/pages-store/print-jobs' })
</script>

<style scoped>
@import './store-theme.css';
.page { min-height: 100vh; background: linear-gradient(180deg,#e3f7eb,#f5f8f6 420rpx); padding: 24rpx 24rpx 80rpx; box-sizing: border-box; }
.nav-row { display: flex; align-items: center; justify-content: space-between; gap: 16rpx; padding: 22rpx 24rpx; margin-bottom: 18rpx; border-radius: 20rpx; background: #fff; }
.nav-title { display: block; color: #111827; font-size: 27rpx; font-weight: 700; }
.nav-caption { display: block; margin-top: 6rpx; color: #9ca3af; font-size: 21rpx; }
.nav-arrow { flex: none; color: #9ca3af; font-size: 32rpx; }
.section { padding: 24rpx; margin-bottom: 18rpx; border-radius: 20rpx; background: #fff; }
.section-title { display: block; margin-bottom: 16rpx; color: #111827; font-size: 28rpx; font-weight: 700; }
.types { display: flex; gap: 12rpx; padding: 12rpx 0; }
.type { flex: 1; padding: 12rpx 0; border-radius: 12rpx; background: #f2f4f3; color: #6b7280; font-size: 23rpx; text-align: center; }
.type.active { background: #e7f9ef; color: #08a152; font-weight: 600; }
.field { display: flex; align-items: center; gap: 16rpx; padding: 14rpx 0; border-bottom: 1rpx solid #f3f4f6; }
.label { width: 220rpx; color: #4b5563; font-size: 24rpx; }
.input { flex: 1; font-size: 24rpx; }
.save { margin-top: 20rpx; border-radius: 14rpx; background: #08a152; color: #fff; font-size: 26rpx; }
.save::after { border: 0; }
.cancel { display: block; margin-top: 12rpx; color: #6b7280; font-size: 23rpx; text-align: center; }
.hint { padding: 24rpx 0; color: #9ca3af; font-size: 24rpx; text-align: center; }
.printer { padding: 18rpx 0; border-bottom: 1rpx solid #f3f4f6; }
.printer:last-child { border-bottom: 0; }
.printer-name { display: block; color: #111827; font-size: 26rpx; font-weight: 600; }
.printer-tag { margin-left: 10rpx; padding: 2rpx 10rpx; border-radius: 999rpx; background: #f2f4f3; color: #6b7280; font-size: 19rpx; font-weight: 400; }
.printer-tag.primary { background: #e7f9ef; color: #08a152; }
.printer-meta { display: block; margin-top: 6rpx; color: #9ca3af; font-size: 21rpx; }
.printer-ops { display: flex; gap: 22rpx; margin-top: 12rpx; }
.op { color: #2563eb; font-size: 23rpx; }
.op.danger { color: #dc2626; }
.tip { display: block; padding: 8rpx 6rpx; color: #9ca3af; font-size: 21rpx; line-height: 1.6; }
</style>
