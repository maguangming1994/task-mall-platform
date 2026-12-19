<template>
  <view class="page">
    <view v-if="campus" class="campus-bar"><text>当前校区</text><text class="campus-name">{{ campus.campus_name }}</text></view>

    <view class="section">
      <text class="section-title">表格导入商品</text>
      <text class="hint">模板列结构与美团/饿了么商品表一致：商品名称、分类、价格、库存、规格、属性、加料等。单次最多导入 500 个商品。</text>
      <view class="steps">
        <view class="step"><text class="step-index">1</text><text class="step-text">下载模板，按“填写示例”和“填写说明”填写“商品导入”工作表。</text></view>
        <view class="step"><text class="step-index">2</text><text class="step-text">保存为 .xlsx 或 .csv 文件，.xls 请先在 Excel 中另存为这两种格式。</text></view>
        <view class="step"><text class="step-index">3</text><text class="step-text">上传表格，确认导入结果；失败行可按提示修正后再次上传。</text></view>
      </view>
      <button class="btn ghost" :loading="downloading" :disabled="downloading" @tap="downloadTemplate('xlsx')">下载 Excel 模板（.xlsx）</button>
      <!-- #ifdef H5 -->
      <button class="btn ghost" :loading="downloading" :disabled="downloading" @tap="downloadTemplate('csv')">下载 CSV 模板（.csv）</button>
      <!-- #endif -->
    </view>

    <view class="section">
      <text class="section-title">上传商品表格</text>
      <view class="file-row" @tap="chooseFile">
        <text class="file-name">{{ filePath ? (fileName || '已选择表格') : '点击选择 .xlsx / .csv 文件' }}</text>
        <text class="file-action">{{ filePath ? '重新选择' : '选择文件' }}</text>
      </view>
      <view class="publish-row">
        <view>
          <text class="publish-title">导入后立即上架</text>
          <text class="hint">关闭时商品保存为草稿，可在商品管理中继续完善。</text>
        </view>
        <switch :checked="publish" color="#078653" @change="onPublishChange" />
      </view>
      <button class="btn primary" :loading="importing" :disabled="importing || !filePath" @tap="submit">开始导入</button>
    </view>

    <view v-if="result" class="section">
      <text class="section-title">导入结果</text>
      <view class="result-tags">
        <text class="tag success">新增 {{ result.created_count }} 个</text>
        <text v-if="result.updated_count" class="tag success">更新 {{ result.updated_count }} 个</text>
        <text class="tag" :class="{ danger: result.failed_count > 0 }">失败 {{ result.failed_count }} 行</text>
      </view>
      <view v-if="result.errors.length" class="errors">
        <text v-for="error in result.errors" :key="`${error.row}-${error.message}`" class="error-line">第 {{ error.row }} 行：{{ error.message }}</text>
      </view>
    </view>
  </view>
</template>

<script setup lang="ts">
import { ref } from 'vue'
import { importManagerProducts, managerProductImportTemplateUrl, type StoreProductImportResult } from '@/api/stores'
import { getSelectedStoreCampus, requireStoreSession } from '@/utils/storeSession'

const session = requireStoreSession()
const campus = ref(session ? getSelectedStoreCampus(session.storeId) : null)
const filePath = ref('')
const fileName = ref('')
const publish = ref(true)
const downloading = ref(false)
const importing = ref(false)
const result = ref<StoreProductImportResult | null>(null)

const toast = (title: string) => uni.showToast({ title, icon: 'none' })

const onPublishChange = (event: any) => {
  publish.value = Boolean(event.detail.value)
}

const downloadTemplate = (format: 'xlsx' | 'csv' = 'xlsx') => {
  if (!session || downloading.value) return
  downloading.value = true
  const url = managerProductImportTemplateUrl(format)
  // #ifdef H5
  void fetch(url, { headers: { Authorization: `Bearer ${session.token}` } })
    .then((response) => {
      if (!response.ok) throw new Error('模板下载失败')
      return response.blob()
    })
    .then((blob) => {
      const link = document.createElement('a')
      link.href = URL.createObjectURL(blob)
      link.download = `门店商品导入模板.${format}`
      link.click()
      URL.revokeObjectURL(link.href)
    })
    .catch(() => toast('模板下载失败'))
    .finally(() => { downloading.value = false })
  // #endif
  // #ifndef H5
  uni.downloadFile({
    url,
    header: { Authorization: `Bearer ${session.token}` },
    success(response) {
      if (response.statusCode !== 200) {
        toast('模板下载失败')
        return
      }
      uni.openDocument({ filePath: response.tempFilePath, fileType: 'xlsx', showMenu: true, fail: () => toast('请用浏览器打开并下载模板') })
    },
    fail: () => toast('模板下载失败'),
    complete: () => { downloading.value = false },
  })
  // #endif
}

const chooseFile = () => {
  // #ifdef H5
  const h5Chooser = (uni as any).chooseFile
  h5Chooser({
    count: 1,
    type: 'file',
    extension: ['.xlsx', '.csv'],
    success: (response: any) => {
      filePath.value = response.tempFilePaths?.[0] ?? ''
      fileName.value = response.tempFiles?.[0]?.name ?? ''
    },
    fail: () => toast('未选择文件'),
  })
  // #endif
  // #ifdef MP-WEIXIN
  const mpChooser = (uni as any).chooseMessageFile
  mpChooser({
    count: 1,
    type: 'file',
    extension: ['xlsx', 'csv'],
    success: (response: any) => {
      filePath.value = response.tempFiles?.[0]?.path ?? ''
      fileName.value = response.tempFiles?.[0]?.name ?? ''
    },
    fail: () => toast('未选择文件'),
  })
  // #endif
}

const submit = async () => {
  if (!session || !filePath.value || importing.value) return
  importing.value = true
  try {
    const response = await importManagerProducts(session.token, filePath.value, {
      campusId: campus.value?.campus_id,
      publish: publish.value,
    })
    result.value = response
    if (response.created_count > 0 || response.updated_count > 0) {
      toast(`新增 ${response.created_count} 个、更新 ${response.updated_count} 个商品`)
    } else {
      toast('没有成功导入的商品')
    }
  } catch (error) {
    toast(error instanceof Error ? error.message : '导入失败')
  } finally {
    importing.value = false
  }
}
</script>

<style scoped>
@import './store-theme.css';
.page { min-height: 100vh; background: linear-gradient(180deg,#e3f7eb,#f5f8f6 420rpx); padding: 24rpx 24rpx 60rpx; box-sizing: border-box; }
.campus-bar { display: flex; gap: 12rpx; margin-bottom: 16rpx; padding: 0 4rpx; font-size: 22rpx; color: #6b7280; }
.campus-name { color: #078653; font-weight: 600; }
.section { background: #fff; border-radius: 20rpx; padding: 8rpx 24rpx 24rpx; margin-bottom: 20rpx; }
.section-title { display: block; font-size: 28rpx; font-weight: 700; color: #111827; padding: 22rpx 0 8rpx; }
.hint { display: block; font-size: 22rpx; line-height: 1.6; color: #9ca3af; padding: 6rpx 0; }
.steps { margin: 8rpx 0 16rpx; }
.step { display: flex; align-items: flex-start; gap: 16rpx; padding: 8rpx 0; }
.step-index { width: 36rpx; height: 36rpx; border-radius: 50%; background: #e5f8ec; color: #078653; font-size: 22rpx; text-align: center; line-height: 36rpx; flex-shrink: 0; }
.step-text { flex: 1; font-size: 23rpx; line-height: 1.6; color: #4b5563; }
.btn { margin-top: 20rpx; border-radius: 999rpx; font-size: 28rpx; }
.btn.ghost { background: #e5f8ec; color: #078653; }
.btn.primary { background: #078653; color: #fff; }
.file-row { display: flex; align-items: center; justify-content: space-between; gap: 16rpx; padding: 24rpx; margin-top: 12rpx; background: #f8fafc; border: 1rpx dashed #cbd5e1; border-radius: 16rpx; }
.file-name { flex: 1; font-size: 24rpx; color: #374151; word-break: break-all; }
.file-action { font-size: 24rpx; color: #078653; flex-shrink: 0; }
.publish-row { display: flex; align-items: center; justify-content: space-between; gap: 16rpx; padding: 20rpx 0; }
.publish-title { display: block; font-size: 26rpx; color: #111827; font-weight: 600; }
.result-tags { display: flex; gap: 16rpx; padding: 8rpx 0; }
.tag { font-size: 22rpx; padding: 8rpx 20rpx; border-radius: 999rpx; background: #f3f4f6; color: #6b7280; }
.tag.success { background: #ecfdf5; color: #059669; }
.tag.danger { background: #fef2f2; color: #dc2626; }
.errors { margin-top: 10rpx; padding: 16rpx; background: #fff7ed; border-radius: 12rpx; }
.error-line { display: block; font-size: 22rpx; line-height: 1.7; color: #b45309; }
</style>
