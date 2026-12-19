<template>
  <view class="address-page">
    <TradeHeader centered address :title="title" />
    <view class="sheet">
      <template v-if="screen === 'privacy'">
        <view v-for="link in privacyLinks" :key="link.url" class="link card" @click="open(link.url)">
          <image :src="'/static/mall-v2/' + link.icon + '.jpg'" mode="aspectFit" />
          <view class="main">
            <text class="name">{{ link.title }}</text>
            <text class="sub">{{ link.hint }}</text>
          </view>
          <text class="arrow">›</text>
        </view>
      </template>
      <view v-else-if="loading && !addresses.length" class="card state" role="status">正在加载收货地址…</view>
      <view v-else-if="loadError" class="card state" role="alert">
        <text>{{ loadError }}</text>
        <button class="pill" @click="load">重新加载</button>
      </view>
      <template v-else-if="screen === 'form'">
        <view class="card fields">
          <label class="field">
            <image src="/static/mall-v2/person.jpg" />
            <text>收货人</text>
            <input v-model="form.recipient_name" maxlength="80" placeholder="请输入收货人姓名" />
          </label>
          <label class="field">
            <image src="/static/mall-v2/mobile.jpg" />
            <text>手机</text>
            <input v-model="form.phone" type="number" maxlength="20" placeholder="请输入手机号" />
          </label>
          <CampusAddressPicker v-if="campusConfig?.requires_node" v-model="form.campus_address_node_id" :config="campusConfig" @change="onAddressNode" />
          <view v-if="!specificAddress" class="field">
            <image src="/static/mall-v2/pin.jpg" />
            <text>所在地区</text>
            <!-- #ifdef H5 -->
            <view class="region-fields">
              <input v-model="form.province" maxlength="50" placeholder="省份" />
              <input v-model="form.city" maxlength="50" placeholder="城市" />
              <input v-model="form.district" maxlength="50" placeholder="区县" />
            </view>
            <!-- #endif -->
            <!-- #ifndef H5 -->
            <picker mode="region" :value="[form.province, form.city, form.district]" @change="selectRegion">
              {{ form.province ? [form.province, form.city, form.district].join(' ') : '请选择省市区' }} ›
            </picker>
            <!-- #endif -->
          </view>
          <label class="field detail-field">
            <image src="/static/mall-v2/house.jpg" />
            <text>详细地址</text>
            <textarea v-model="form.detail" maxlength="255" auto-height :placeholder="specificAddress ? '房间号、门牌号或补充说明' : '请输入详细地址，如前湖校区 3 栋 502'" />
          </label>
          <view class="field postal">
            <text>邮政编码</text>
            <input v-model="form.postal_code" maxlength="20" placeholder="选填" />
          </view>
        </view>
        <view class="card default-row">
          <text>设为默认</text>
          <switch color="#00c764" :checked="form.is_default" @change="onDefaultChange" />
        </view>
        <view v-if="formError" class="form-error" role="alert">{{ formError }}</view>
        <button class="pill save" :loading="saving" :disabled="saving || loading" @click="save">保存</button>
      </template>
      <template v-else>
        <view class="section-head">
          <text>收货地址</text>
          <button class="pill add" @click="startCreate">＋ 新增地址</button>
        </view>
        <text class="sub lead">管理配送地址，物流商品下单前需要先添加地址</text>
        <view v-for="(item, index) in addresses" :key="item.id" class="address-card card">
          <image class="place" :src="index % 2 ? '/static/mall-v2/building.jpg' : '/static/mall-v2/campus.jpg'" mode="aspectFill" />
          <view class="main">
            <view class="address-top">
              <text class="name">{{ item.recipient_name }}</text>
              <text class="phone">{{ maskPhone(item.phone) }}</text>
              <text v-if="item.is_default" class="tag">默认</text>
            </view>
            <text class="address-detail">{{ fullAddress(item) }}</text>
            <view class="card-actions">
              <button v-if="!item.is_default" @click="setDefault(item)">设为默认</button>
              <button @click="edit(item)">编辑</button>
              <button @click="remove(item.id)">删除</button>
            </view>
          </view>
        </view>
        <view v-if="!addresses.length" class="card state">还没有收货地址</view>
        <view class="card link privacy" @click="open('/pages/addresses/index?view=privacy')">
          <image src="/static/mall-v2/safe.jpg" mode="aspectFit" />
          <view class="main">
            <text class="name">隐私与数据管理</text>
            <text class="sub">保护账户信息与个人数据</text>
          </view>
          <text class="arrow">›</text>
        </view>
      </template>
      <view v-if="screen !== 'form'" class="note"><text>ⓘ</text> 地址仅用于商城履约。</view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { onLoad, onShow } from '@dcloudio/uni-app'
import { computed, reactive, ref } from 'vue'
import { createAddress, deleteAddress, listAddresses, updateAddress, type AddressInput, type UserAddress } from '@/api/account'
import { getCampusAddressConfig, type CampusAddressConfig, type CampusAddressNode } from '@/api/campus-address'
import TradeHeader from '@/components/TradeHeader.vue'
import CampusAddressPicker from '@/components/CampusAddressPicker.vue'
import { useAuthStore } from '@/stores/auth'
import { navigateToLogin } from '@/utils/authRedirect'

const auth = useAuthStore()
const addresses = ref<UserAddress[]>([])
const campusConfig = ref<CampusAddressConfig | null>(null)
const loading = ref(false)
const loadError = ref('')
const saving = ref(false)
const formError = ref('')
const screen = ref<'list' | 'form' | 'privacy'>('list')
const initialized = ref(false)
const privacyLinks = [
  { title: '数据使用说明', hint: '了解平台如何使用你的个人信息', icon: 'document', url: '/pages/legal/index?key=privacy_policy' },
  { title: '隐私权限设置', hint: '管理账号安全与系统权限', icon: 'shield', url: '/pages/privacy/index' },
  { title: '个人信息导出', hint: '申请导出账户及相关数据', icon: 'folder', url: '/pages/data-export/index' },
  { title: '注销账户', hint: '查看注销条件和申请进度', icon: 'bin', url: '/pages/account-cancel/index' },
  { title: '联系客服', hint: '如有疑问，可联系平台客服', icon: 'support', url: '/pages/support/index' },
]
const title = computed(() => screen.value === 'privacy' ? '隐私与数据管理' : screen.value === 'form' ? (editingId.value ? '编辑收货地址' : '新增收货地址') : '收货地址')
const editingId = ref('')
const form = reactive<AddressInput>({ recipient_name: '', phone: '', province: '', city: '', district: '', detail: '', campus_address_node_id: null, postal_code: '', is_default: false })
const specificAddress = computed(() => campusConfig.value?.settings.address_mode === 'specific')

onLoad(query => {
  if (query?.view === 'form' || query?.view === 'privacy') screen.value = query.view
  if (screen.value === 'form' && typeof query?.id === 'string') editingId.value = query.id
})
onShow(() => {
  if (screen.value !== 'privacy' && (screen.value === 'list' || !initialized.value)) void load()
})
async function load() {
  if (!auth.isAuthenticated) return navigateToLogin()
  loading.value = true
  loadError.value = ''
  try {
    const [items, config] = await Promise.all([listAddresses(auth.accessToken), getCampusAddressConfig(auth.accessToken)])
    addresses.value = items
    campusConfig.value = config
    if (screen.value === 'form' && !initialized.value) {
      const current = items.find(item => item.id === editingId.value)
      if (editingId.value && !current) {
        loadError.value = '该地址已不存在，请返回地址列表'
        return
      }
      if (current) {
        const { id, campus_address_path, ...input } = current
        Object.assign(form, input)
      } else form.is_default = !items.length
      initialized.value = true
    }
  }
  catch (error) { loadError.value = error instanceof Error ? error.message : '请检查网络后重试'; toast(error, '地址加载失败') }
  finally { loading.value = false }
}
function open(url: string) { uni.navigateTo({ url }) }
function startCreate() { open('/pages/addresses/index?view=form') }
function edit(item: UserAddress) { open('/pages/addresses/index?view=form&id=' + encodeURIComponent(item.id)) }
function onAddressNode(node: CampusAddressNode) {
  form.campus_address_node_id = node.id
  if (specificAddress.value && campusConfig.value?.campus) {
    form.province = campusConfig.value.campus.province || ''
    form.city = campusConfig.value.campus.city || ''
    form.district = campusConfig.value.campus.district || ''
  }
}
function selectRegion(event: { detail: { value: string[] } }) { [form.province, form.city, form.district] = event.detail.value }
function onDefaultChange(event: Event) { form.is_default = (event as CustomEvent<{ value: boolean }>).detail.value }
async function save() {
  if (saving.value || !initialized.value) return
  if (!form.recipient_name || !form.phone) return uni.showToast({ title: '请填写收货人与联系电话', icon: 'none' })
  if (campusConfig.value?.requires_node && !form.campus_address_node_id) return uni.showToast({ title: '请选择校区楼栋或点位', icon: 'none' })
  if (!specificAddress.value && (!form.province || !form.city || !form.district || !form.detail)) return uni.showToast({ title: '请填写完整收货信息', icon: 'none' })
  saving.value = true
  formError.value = ''
  try {
    if (editingId.value) await updateAddress(auth.accessToken, editingId.value, { ...form })
    else await createAddress(auth.accessToken, { ...form })
    if (getCurrentPages().length > 1) uni.navigateBack()
    else uni.redirectTo({ url: '/pages/addresses/index' })
  } catch (error) { formError.value = error instanceof Error ? error.message : '地址保存失败，请稍后重试'; toast(error, '保存失败') }
  finally { saving.value = false }
}
async function setDefault(item: UserAddress) { try { await updateAddress(auth.accessToken, item.id, { is_default: true }); await load() } catch (error) { toast(error, '设置失败') } }
async function remove(id: string) {
  const result = await uni.showModal({ title: '删除地址', content: '删除后无法恢复，确认继续？' })
  if (!result.confirm) return
  try { await deleteAddress(auth.accessToken, id); await load() } catch (error) { toast(error, '删除失败') }
}
function fullAddress(item: UserAddress) { return item.campus_address_path ? `${item.campus_address_path} ${item.detail || ''}` : `${item.province}${item.city}${item.district}${item.detail}` }
function maskPhone(value: string) {
  const digits = (value || '').replace(/\D/g, '')
  if (!digits) return '未填写电话'
  if (digits.length <= 4) return '****'
  const prefix = digits.length === 11 ? digits.slice(0, 3) : ''
  return prefix + '****' + digits.slice(-4)
}
function toast(error: unknown, fallback: string) { uni.showToast({ title: error instanceof Error ? error.message : fallback, icon: 'none' }) }
</script>

<style scoped>
.address-page{min-height:100vh;background:#ecfaf3;color:#10191b;font-size:30rpx}
.sheet{position:relative;margin-top:-22rpx;background:linear-gradient(155deg,#e6f9ed,#fcfcf6 42%,#e9faf5);border-radius:44rpx 44rpx 0 0;padding:40rpx 26rpx calc(90rpx + env(safe-area-inset-bottom));min-height:calc(100vh - 312rpx);box-sizing:border-box}
.section-head,.address-card,.address-top,.link,.field,.default-row,.card-actions,.note{display:flex;align-items:center}
.section-head,.default-row{justify-content:space-between;font-size:45rpx;font-weight:850;margin:0 10rpx}
button{margin:0;padding:0;border:0;background:transparent;line-height:1.55;border-radius:0;color:#52606f;font-size:28rpx}
button::after{border:0}
.pill{background:linear-gradient(120deg,#00d779,#00a84f);font-size:29rpx;color:white;font-weight:750;border-radius:90rpx;line-height:68rpx;padding:0 24rpx}
.sub{display:block;color:#687482;font-size:27rpx;line-height:1.5;margin-top:6rpx}
.lead{margin:12rpx 10rpx 24rpx;font-size:26rpx}
.card{background:white;border-radius:36rpx;box-shadow:0 9rpx 24rpx #4c775407}
.address-card{padding:26rpx 28rpx 24rpx 16rpx;gap:24rpx;margin-bottom:24rpx}
.place{width:181rpx;height:226rpx;border-radius:25rpx;flex:none}
.main{min-width:0;flex:1;overflow-wrap:anywhere}
.address-top{flex-wrap:wrap;gap:12rpx}
.name{font-size:33rpx;font-weight:800}
.phone{font-size:26rpx;color:#5d6772}
.tag{margin-left:auto;background:#ddfbea;font-size:24rpx;color:#009446;padding:5rpx 14rpx;border-radius:14rpx}
.address-detail{display:block;min-height:82rpx;line-height:1.45;margin:16rpx 0;font-size:29rpx}
.card-actions{border-top:1px solid #eef1f1;padding-top:14rpx;justify-content:flex-end}
.card-actions button+button{margin-left:24rpx;padding-left:24rpx;border-left:1px solid #e6eaef}
.link{padding:22rpx 30rpx 22rpx 22rpx;gap:26rpx;margin-bottom:5rpx}
.link image{height:111rpx;width:122rpx;flex:none}
.arrow{font-size:46rpx;color:#6b7681}
.note{gap:20rpx;margin-top:32rpx;background:#fff3df;color:#d8570a;padding:25rpx 34rpx;border-radius:48rpx;font-weight:650;font-size:28rpx}
.note text{font-size:38rpx}
.fields{padding:8rpx 30rpx}
.field{gap:22rpx;min-height:126rpx;border-bottom:1px solid #edf0f3;font-weight:750;font-size:32rpx}
.field image{width:69rpx;height:69rpx;flex:none}
.field input,.field picker,.field textarea,.region-fields{flex:1;min-width:0;text-align:right;font-size:28rpx;color:#495767;font-weight:400}
.region-fields{display:flex;gap:12rpx}
.region-fields input{border-bottom:1px solid #e6ece9;text-align:center}
.field textarea{min-height:96rpx;line-height:1.5;text-align:left}
.detail-field{padding:22rpx 0}
.postal{min-height:92rpx;font-size:28rpx;font-weight:500;color:#536176;border:0}
.default-row{margin:24rpx 0;padding:24rpx 32rpx;font-size:34rpx}
.save{margin-top:66rpx;line-height:100rpx;font-size:40rpx}
.form-error{color:#c34319;padding:10rpx 24rpx}
.state{text-align:center;padding:70rpx 30rpx;margin-bottom:24rpx}
.state button{margin:24rpx auto 0;width:260rpx}
</style>
