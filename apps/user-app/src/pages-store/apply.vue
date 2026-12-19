<template>
  <view class="page">
    <view v-if="!modules.resolved" class="empty">正在加载门店…</view>
    <ModulePlaceholder v-else-if="!moduleEnabled" code="module_store_apply" />
    <template v-else>
    <view class="shop-intro">
      <view class="shop-lead"><text class="shop-eyebrow">商家入驻</text><text class="shop-headline">{{ editingStoreId ? '修改门店资料' : '开一家校园门店' }}</text><text class="shop-caption">填写资料后提交，审核通过即可上架商品</text></view>
      <view class="shop-front"><view class="shop-awning" /><view class="shop-door" /><view class="shop-window" /></view>
    </view>

    <view class="form">
      <view class="field">
        <text class="label">门店名称</text>
        <input v-model="form.name" class="input" placeholder="例如：青禾文创店" maxlength="80" />
      </view>
      <view class="field">
        <text class="label">联系电话</text>
        <input v-model="form.contact_phone" class="input" type="number" placeholder="11 位手机号" maxlength="11" />
      </view>
      <view class="field">
        <text class="label">门店简介</text>
        <textarea v-model="form.description" class="textarea" placeholder="介绍你的门店与主营商品" maxlength="500" />
      </view>
      <view class="field">
        <text class="label">门店地址</text>
        <input v-model="form.address" class="input" placeholder="例如：东区生活广场 1 号" maxlength="255" />
      </view>
      <view class="field">
        <text class="label">营业时间</text>
        <input v-model="form.business_hours" class="input" placeholder="例如：09:00-21:00" maxlength="60" />
      </view>
    </view>

    <text class="tip">审核通过后可在「门店设置」中上传门店 Logo；平台统一收款，按结算周期打款。</text>
    <button class="submit" :loading="submitting" :disabled="submitting" @tap="submit">{{ editingStoreId ? '保存并重新提交审核' : '提交开店申请' }}</button>
    </template>
  </view>
</template>

<script setup lang="ts">
import { onLoad } from '@dcloudio/uni-app'
import { computed, reactive, ref } from 'vue'
import { applyStore, listMyStores, resubmitStore, updateMyStore } from '@/api/stores'
import ModulePlaceholder from '@/components/ModulePlaceholder.vue'
import { useAuthStore } from '@/stores/auth'
import { useModulesStore } from '@/stores/modules'

const auth = useAuthStore()
const modules = useModulesStore()
const moduleEnabled = computed(() => modules.isEnabled('module_store_apply'))
const submitting = ref(false)
const editingStoreId = ref('')
const form = reactive({ name: '', contact_phone: '', description: '', address: '', business_hours: '' })

const toast = (title: string) => uni.showToast({ title, icon: 'none' })

const submit = async () => {
  if (!auth.accessToken) {
    uni.navigateTo({ url: '/pages/login/index' })
    return
  }
  if (form.name.trim().length < 2) return toast('请填写门店名称')
  if (!/^1[3-9]\d{9}$/.test(form.contact_phone)) return toast('请填写正确的手机号')
  submitting.value = true
  try {
    const payload = {
      name: form.name.trim(),
      contact_phone: form.contact_phone,
      description: form.description.trim() || undefined,
      address: form.address.trim() || undefined,
      business_hours: form.business_hours.trim() || undefined,
    }
    if (editingStoreId.value) {
      await updateMyStore(auth.accessToken, editingStoreId.value, payload)
      await resubmitStore(auth.accessToken, editingStoreId.value)
      toast('已重新提交，等待平台审核')
    } else {
      await applyStore(auth.accessToken, payload)
      toast('申请已提交，等待平台审核')
    }
    setTimeout(() => uni.navigateBack(), 800)
  } catch (error) {
    toast(error instanceof Error ? error.message : '提交失败')
  } finally {
    submitting.value = false
  }
}

onLoad(async (query) => {
  await modules.ensureReady()
  if (!moduleEnabled.value) return
  const storeId = String(query?.id || '')
  if (!storeId || !auth.accessToken) return
  try {
    const stores = await listMyStores(auth.accessToken)
    const store = stores.items.find((item) => item.id === storeId)
    if (!store) return
    editingStoreId.value = storeId
    form.name = store.name
    form.contact_phone = store.contact_phone
    form.description = store.description || ''
    form.address = store.address || ''
    form.business_hours = store.business_hours || ''
  } catch (error) {
    toast(error instanceof Error ? error.message : '加载门店资料失败')
  }
})
</script>

<style scoped>
@import './store-theme.css';
.page { min-height: 100vh; background: linear-gradient(180deg,#e3f7eb,#f5f8f6 420rpx); padding: 24rpx 24rpx 80rpx; box-sizing: border-box; }
.intro { padding: 16rpx 8rpx 24rpx; }
.intro-title { display: block; font-size: 34rpx; font-weight: 700; color: #111827; }
.intro-copy { display: block; margin-top: 10rpx; font-size: 24rpx; color: #6b7280; line-height: 1.7; }
.form { background: #fff; border-radius: 20rpx; padding: 8rpx 24rpx; }
.field { padding: 24rpx 0; border-bottom: 1rpx solid #f3f4f6; }
.field:last-child { border-bottom: none; }
.label { display: block; font-size: 24rpx; color: #6b7280; margin-bottom: 12rpx; }
.input, .textarea { width: 100%; font-size: 28rpx; color: #111827; }
.textarea { height: 140rpx; line-height: 1.6; }
.tip { display: block; padding: 24rpx 8rpx; font-size: 22rpx; color: #9ca3af; line-height: 1.6; }
.submit { background: #078653; color: #fff; border-radius: 999rpx; font-size: 30rpx; }

.shop-intro{display:flex;align-items:center;justify-content:space-between;gap:20rpx;padding:36rpx 34rpx;margin-bottom:24rpx;border-radius:34rpx;background:linear-gradient(118deg,#084839,#087855);color:white}
.shop-lead{flex:1;min-width:0}.shop-eyebrow,.shop-headline,.shop-caption{display:block}
.shop-eyebrow{font-size:21rpx;color:#cffba9;font-weight:700;letter-spacing:3rpx}
.shop-headline{font-size:42rpx;font-weight:800;margin:10rpx 0}.shop-caption{font-size:23rpx;color:#e3f9ed;line-height:1.55}
.shop-front{width:134rpx;height:99rpx;background:#fff5ce;border-radius:9rpx;position:relative;flex:none;transform:rotate(5deg);margin:24rpx 14rpx 0 0;box-shadow:8rpx 12rpx #034f42}
.shop-awning{position:absolute;top:-24rpx;left:-10rpx;width:154rpx;height:44rpx;background:repeating-linear-gradient(90deg,#ff9c55 0,#ff9c55 22rpx,#fff 22rpx,#fff 44rpx);border-radius:16rpx 16rpx 10rpx 10rpx;box-shadow:0 7rpx #edcc93}
.shop-door,.shop-window{position:absolute;background:#17665c;border-radius:6rpx 6rpx 0 0;bottom:0;right:14rpx;width:37rpx;height:60rpx}
.shop-window{left:14rpx;bottom:20rpx;width:52rpx;height:39rpx;background:linear-gradient(135deg,#7adac3 50%,#43b69c 50%);border-bottom:6rpx solid #d79043}
</style>
