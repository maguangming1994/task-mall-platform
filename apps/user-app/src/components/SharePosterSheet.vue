<template>
  <view v-if="visible" class="poster-mask" :class="{ 'circle-overlay': qrTargetType === 'circle' }" @click.self="!savingPoster && emit('close')">
    <view class="poster-sheet" :class="{ 'circle-poster': qrTargetType === 'circle' }">
      <view class="poster-head">
        <view>
          <text class="poster-kicker">{{ kicker }}</text>
          <text class="poster-title">{{ heading }}</text>
        </view>
        <button class="poster-close" :disabled="savingPoster" aria-label="关闭海报" @click="emit('close')">×</button>
      </view>
      <view class="poster-preview" :style="previewStyle">
        <canvas :id="canvasId" :canvas-id="canvasId" class="poster-canvas" :style="previewStyle" :width="posterWidth" :height="posterHeight" />
        <view v-if="!posterReady" class="poster-loading"><view class="poster-loading-dot" /><text>正在生成分享海报</text></view>
      </view>
      <text class="poster-tip">保存海报后可发送给好友或发布到朋友圈，扫码即可查看详情。</text>
      <view class="poster-actions">
        <button v-if="inviteCode" class="poster-copy" @click="copyInviteCode">复制口令</button>
        <button class="poster-copy" @click="copyLink">复制链接</button>
        <button class="poster-save" :loading="savingPoster" :disabled="!posterReady || savingPoster" @click="savePoster">保存海报</button>
      </view>
    </view>

    <!-- #ifdef H5 -->
    <!-- H5 的 canvas 无法直接保存，展示生成的图片供用户长按保存 -->
    <view v-if="previewImage" class="poster-image-mask" @click.self="previewImage = ''">
      <view class="poster-image-card">
        <img class="poster-image" :src="previewImage" alt="分享海报" />
        <text class="poster-image-tip">长按图片保存到相册，再发布到朋友圈</text>
        <button class="poster-image-done" @click="previewImage = ''">完成</button>
      </view>
    </view>
    <!-- #endif -->
  </view>
</template>

<script setup lang="ts">
import qrcode from 'qrcode-generator'
import { computed, getCurrentInstance, nextTick, ref, watch } from 'vue'
import { getCachedPosterTemplate, getPosterBackground, prefetchPosterTemplate, type PosterTemplate } from '@/api/poster'
import type { ShareQrTargetType } from '@/api/share'
import { useAuthStore } from '@/stores/auth'
import { loadPosterQr, prefetchPosterQr, type PosterQr } from '@/utils/posterQr'
import { applyPosterVars, buildPosterVars } from '@/utils/posterVars'

const props = withDefaults(defineProps<{
  /** 是否显示海报弹层 */
  visible: boolean
  /** 后端海报模板编码，为空时直接使用内置默认模板 */
  inviteCode?: string
  templateCode?: string
  /** 弹层顶部小标题 */
  kicker?: string
  /** 弹层标题 */
  heading?: string
  /** 海报上的栏目标签（卡片顶部的 # 标签） */
  label?: string
  /** 海报主标题 */
  title?: string
  /** 海报正文摘要 */
  content?: string
  /** 二维码指向的完整地址（小程序码不可用时的 H5 兜底） */
  link?: string
  /** 分享二维码目标类型：提供后优先使用微信小程序码 */
  qrTargetType?: ShareQrTargetType
  /** 分享二维码目标 ID（public_id 或邀请码） */
  qrTargetId?: string
  /** 商品分销签名参数，同时传入小程序路径与 H5 链接 */
  shareToken?: string
  /** 可选图片，模板使用图片背景但未配置图片时作为兜底 */
  imageUrl?: string
  /** 学校名称，用于替换模板中的 {campus_name}/{campus_short} */
  campusName?: string
  /** 学校 ID，用于解析校区/区域级海报模板 */
  campusId?: number | null
  /** 门店名称，用于替换模板中的 {store} */
  storeName?: string
  /** canvas 元素 id，同一页面只挂载一个海报弹层时保持默认即可 */
  canvasId?: string
}>(), {
  templateCode: '',
  kicker: 'SHARE POSTER',
  heading: '分享海报',
  label: '任务商城',
  title: '',
  content: '',
  link: '',
  qrTargetId: '',
  shareToken: '',
  imageUrl: '',
  campusName: '',
  campusId: null,
  storeName: '',
  canvasId: 'sharePosterCanvas',
})

const emit = defineEmits<{ (e: 'close'): void }>()
const auth = useAuthStore()

// 小程序里 SharePosterSheet 是自定义组件，canvas 在组件作用域内；
// uni.createCanvasContext / canvasToTempFilePath 必须传组件实例才能定位到组件内的 canvas。
const instance = getCurrentInstance()

const posterReady = ref(false)
const savingPoster = ref(false)
const posterWidth = ref(330)
const posterHeight = ref(520)
// H5 保存时生成的图片地址，用于长按保存
const previewImage = ref('')
const template = ref<PosterTemplate>(createDefaultTemplate())
const posterQr = ref<PosterQr>({ link: '' })

let prepareToken = 0

const previewStyle = computed(() => `width:${posterWidth.value}px;height:${posterHeight.value}px`)

// 小程序端拿不到 H5 地址，兜底二维码和复制链接统一补全为可扫码的完整 H5 地址。
const shareLink = computed(() => {
  const value = String(props.link || '').trim()
  if (!value || /^https?:\/\//i.test(value)) return value
  const base = String(import.meta.env.VITE_H5_PUBLIC_URL || '').trim().replace(/\/$/, '')
  if (!base) return value
  if (value.startsWith('#/')) return `${base}/${value}`
  return `${base}/#${value.startsWith('/') ? value : `/${value}`}`
})

watch(() => props.visible, (open) => {
  if (!open) {
    prepareToken += 1
    previewImage.value = ''
    return
  }
  void preparePoster()
})

// 页面加载后预取小程序码和模板，点击生成海报时通常直接命中缓存。
watch(
  () => [props.qrTargetType, props.qrTargetId, props.shareToken, props.link, props.templateCode, props.campusId] as const,
  () => {
    if (props.visible) return
    if (props.qrTargetType && props.qrTargetId) {
      prefetchPosterQr(props.qrTargetType, props.qrTargetId, shareLink.value, props.shareToken, auth.accessToken)
    }
    if (props.templateCode) prefetchPosterTemplate(props.templateCode, props.campusId)
  },
  { immediate: true },
)

// 内置默认模板：后端模板不存在或接口失败时兜底，保证海报始终可生成
function createDefaultTemplate(): PosterTemplate {
  const circle = props.qrTargetType === 'circle'
  return {
    public_id: 'default',
    code: 'default',
    name: '默认模板',
    canvas_width: 330,
    canvas_height: 520,
    background_type: 'gradient',
    background_value: { stops: circle ? ['#387fff', '#164bdd'] : ['#0e799d', '#19c6d1', '#76df63'], angle: 135 },
    banner_config: {
      label_text: circle ? '校园圈子 · 邀请函' : '', label_color: '#10213a', label_bg: circle ? '#ffffff' : '#ffdb4d',
      title_text: '', title_color: circle ? '#102650' : '#ffffff',
    },
    body_config: { card_bg: 'rgba(255,255,255,.96)', category_color: '#60798d', content_color: '#173c58' },
    qrcode_config: {
      cta_text: circle ? '扫码加入圈子' : '扫码查看详情', cta_color: '#173c58',
      helper_text: circle ? '也可在探索圈子输入口令' : '扫码查看详情，分享给朋友', helper_color: '#173c58',
      brand_watermark: '任务商城 · 校园生活', brand_color: '#748895',
      footer_text: '任务商城 · 校园成长与奖励平台', footer_color: '#ffffff',
    },
  }
}

// 打开弹层：小程序码优先，模板与二维码并行获取，完成后再绘制；只有超时才使用 H5 二维码。
async function preparePoster() {
  const token = ++prepareToken
  posterReady.value = false
  previewImage.value = ''
  template.value = createDefaultTemplate()
  fitCanvas()

  await nextTick()
  const qrPromise = loadPosterQr(props.qrTargetType, props.qrTargetId, shareLink.value, props.shareToken, auth.accessToken)
  const templatePromise = props.templateCode ? loadTemplate(props.templateCode) : Promise.resolve(null)
  const [nextTemplate, nextQr] = await Promise.all([templatePromise, qrPromise])
  if (token !== prepareToken || !props.visible) return

  if (nextTemplate) {
    template.value = nextTemplate
    fitCanvas()
    void getPosterBackground(nextTemplate)
  }
  posterQr.value = nextQr

  await nextTick()
  setTimeout(() => { if (token === prepareToken && props.visible) drawPoster() }, 30)
}

async function loadTemplate(code: string): Promise<PosterTemplate | null> {
  return getCachedPosterTemplate(code, props.campusId)
}

// 根据屏幕宽度与模板比例计算展示尺寸
function fitCanvas() {
  const system = uni.getSystemInfoSync()
  const baseW = template.value.canvas_width || 330
  const baseH = template.value.canvas_height || 520
  // The circle sheet has 24rpx outer and 24rpx inner gutters on each side.
  const fitW = props.qrTargetType === 'circle'
    ? Math.floor(Math.min(360, system.windowWidth * (750 - 96) / 750))
    : Math.max(300, Math.min(360, system.windowWidth - 48))
  posterWidth.value = fitW
  posterHeight.value = Math.round(fitW * (baseH / baseW))
}

async function drawPoster() {
  if (!props.visible) return
  const tpl = template.value
  const backgroundTemplate = tpl.background_type === 'image' && !tpl.background_value?.image_url && props.imageUrl
    ? { ...tpl, background_value: { ...tpl.background_value, image_url: props.imageUrl } }
    : tpl
  const background = props.qrTargetType === 'circle' && tpl.public_id === 'default'
    ? await uni.getImageInfo({ src: '/static/circle-ui/02/hero.png' }).catch(() => null)
    : await getPosterBackground(backgroundTemplate)
  if (!props.visible) return
  let ctx: UniApp.CanvasContext
  // #ifdef MP
  ctx = uni.createCanvasContext(props.canvasId, instance?.proxy)
  // #endif
  // #ifndef MP
  ctx = uni.createCanvasContext(props.canvasId)
  // #endif
  paint(ctx, background)
  ctx.draw(false, () => { posterReady.value = true })
}

function roundedRect(ctx: UniApp.CanvasContext, x: number, y: number, width: number, height: number, radius: number) {
  const r = Math.min(radius, width / 2, height / 2)
  ctx.beginPath(); ctx.moveTo(x + r, y); ctx.lineTo(x + width - r, y); ctx.arcTo(x + width, y, x + width, y + r, r); ctx.lineTo(x + width, y + height - r); ctx.arcTo(x + width, y + height, x + width - r, y + height, r); ctx.lineTo(x + r, y + height); ctx.arcTo(x, y + height, x, y + height - r, r); ctx.lineTo(x, y + r); ctx.arcTo(x, y, x + r, y, r); ctx.closePath()
}

// 按字符数把长文本拆成两行，超出部分截断
function posterLines(value: string, limit = 14) {
  const chars = Array.from(value || '')
  return [chars.slice(0, limit).join(''), chars.slice(limit, limit * 2).join('')].filter(Boolean)
}

function applyBackground(ctx: UniApp.CanvasContext, width: number, height: number, scale: number, tpl: PosterTemplate) {
  const bg = tpl.background_value || {}
  if (tpl.background_type === 'solid') {
    ctx.setFillStyle((bg.color as string) || '#ffffff'); ctx.fillRect(0, 0, width, height)
    return
  }
  const stops = Array.isArray(bg.stops) && bg.stops.length >= 2 ? (bg.stops as string[]) : ['#0e799d', '#19c6d1', '#76df63']
  const gradient = ctx.createLinearGradient(0, 0, width, height)
  stops.forEach((color, index) => gradient.addColorStop(index / Math.max(1, stops.length - 1), color))
  ctx.setFillStyle(gradient); ctx.fillRect(0, 0, width, height)
  // 右上角圆形装饰
  ctx.setFillStyle('rgba(255,255,255,.14)'); ctx.beginPath(); ctx.arc(scale * 288, scale * 56, scale * 82, 0, Math.PI * 2); ctx.fill()
}

function paint(ctx: UniApp.CanvasContext, bg: { path: string; width: number; height: number } | null) {
  const tpl = template.value
  const width = posterWidth.value
  const height = posterHeight.value
  const scale = width / 330
  const px = (value: number) => value * scale
  const banner = tpl.banner_config || {}
  const body = tpl.body_config || {}
  const qr = tpl.qrcode_config || {}
  // 后台可视化编辑的可选数值字段：缺省时回退到原硬编码布局，保证存量模板渲染不变
  const opt = (v: unknown, d: number) => { const n = Number(v); return Number.isFinite(n) ? n : d }
  // 文案占位符：后台可在标签/标题/CTA/水印中插入参数，绘制时用真实数据替换
  const vars = buildPosterVars({
    label: props.label,
    title: props.title,
    content: props.content,
    campusName: props.campusName,
    storeName: props.storeName,
    customParams: tpl.custom_params,
  })
  const txt = (value: unknown, fallback: string) => applyPosterVars((value as string) || fallback, vars)

  // 背景：图片背景按 cover 铺满，避免拉伸变形
  if (props.qrTargetType === 'circle' && tpl.public_id === 'default') {
    applyBackground(ctx, width, height, scale, tpl)
    ctx.setFillStyle('#c8e4ff')
    ctx.fillRect(0, 0, width, px(225))
    if (bg) ctx.drawImage(bg.path, -width * 0.053, -px(44), width * 1.08, px(266))
    ctx.setFillStyle('rgba(255,255,255,.52)')
    roundedRect(ctx, px(12), px(54), px(306), px(115), px(16))
    ctx.fill()
  } else if (bg) {
    const imgRatio = bg.width / bg.height
    const canvasRatio = width / height
    let drawW = width
    let drawH = height
    let drawX = 0
    let drawY = 0
    if (imgRatio > canvasRatio) { drawW = height * imgRatio; drawX = (width - drawW) / 2 }
    else { drawH = width / imgRatio; drawY = (height - drawH) / 2 }
    ctx.drawImage(bg.path, drawX, drawY, drawW, drawH)
  } else {
    applyBackground(ctx, width, height, scale, tpl)
  }

  // 顶部 Banner 标签（offset_x/offset_y 为可视化编辑的整体平移量，默认 0）
  const bannerOx = opt(banner.offset_x, 0)
  const bannerOy = opt(banner.offset_y, 0)
  const labelBg = (banner.label_bg as string) || '#ffdb4d'
  const labelColor = (banner.label_color as string) || '#10213a'
  const titleColor = (banner.title_color as string) || '#ffffff'
  const labelText = txt(banner.label_text, 'TASK MALL · CAMPUS')
  roundedRect(ctx, px(22 + bannerOx), px(23 + bannerOy), px(140), px(24), px(12)); ctx.setFillStyle(labelBg); ctx.fill()
  ctx.setFillStyle(labelColor); ctx.setFontSize(px(11)); ctx.setTextAlign('center')
  ctx.fillText(labelText, px(92 + bannerOx), px(39 + bannerOy)); ctx.setTextAlign('left')

  // Banner 小标题 + 主标题
  ctx.setFillStyle(titleColor); ctx.setFontSize(px(15))
  ctx.fillText(txt(banner.title_text, props.label), px(22 + bannerOx), px(75 + bannerOy))
  ctx.setFontSize(px(25))
  // 基准画布宽 330，左右边距 44，可用 286px；286/25≈11，故每行最多 11 字
  posterLines(props.title || props.label, 11).forEach((line, index) => ctx.fillText(line, px(22 + bannerOx), px(116 + bannerOy + index * 34)))

  // 主体白卡：x/y/bg_w/bg_h/radius 为可视化编辑的可选覆盖，内部文案随卡片联动
  const cardBg = (body.card_bg as string) || 'rgba(255,255,255,.96)'
  const categoryColor = (body.category_color as string) || '#60798d'
  const contentColor = (body.content_color as string) || '#173c58'
  const cardX = opt(body.x, 18)
  const cardY = opt(body.y, 188)
  const cardW = opt(body.bg_w, 294)
  const cardH = opt(body.bg_h, 296)
  if (cardBg.trim().toLowerCase() !== 'transparent') {
    ctx.setFillStyle(cardBg); roundedRect(ctx, px(cardX), px(cardY), px(cardW), px(cardH), px(opt(body.radius, 24))); ctx.fill()
  }
  if (props.label) {
    ctx.setFillStyle(categoryColor); ctx.setFontSize(px(12))
    ctx.fillText(`# ${props.label}`, px(cardX + 20), px(cardY + 32))
  }
  if (props.content) {
    const circleInvite = props.qrTargetType === 'circle' && tpl.public_id === 'default'
    if (circleInvite) {
      ctx.setFillStyle('#edf4ff')
      roundedRect(ctx, px(cardX + 14), px(cardY + 42), px(cardW - 28), px(70), px(16))
      ctx.fill()
    }
    ctx.setFillStyle(circleInvite ? '#1059eb' : contentColor); ctx.setFontSize(px(16))
    // 卡片宽 294，内边距 40，可用 254px；254/16≈15.9，故每行最多 15 字
    posterLines(props.content, 15).slice(0, 2).forEach((line, index) => ctx.fillText(line, px(cardX + 20), px(cardY + (circleInvite ? 72 : 64) + index * 25)))
  }

  // CTA 小标签
  const ctaBg = (qr.cta_bg as string) || '#edf8fc'
  if (ctaBg.trim().toLowerCase() !== 'transparent') {
    ctx.setFillStyle(ctaBg); roundedRect(ctx, px(cardX + 18), px(cardY + 127), px(cardW - 36), px(48), px(14)); ctx.fill()
  }
  ctx.setFillStyle((qr.cta_color as string) || '#173c58'); ctx.setFontSize(px(12))
  ctx.fillText(txt(qr.cta_text, '扫码查看详情'), px(cardX + 33), px(cardY + 157))

  // 二维码：优先绘制微信小程序码，回退到 H5 链接本地二维码；x/y/size 为可视化编辑可选覆盖
  const qrImage = posterQr.value.imagePath
  const qrLink = posterQr.value.link
  const qrBaseX = opt(qr.x, 38)
  const qrBaseY = opt(qr.y, 382)
  if (qrImage || qrLink) {
    const qrSize = px(opt(qr.size, 86)); const qrX = px(qrBaseX); const qrY = px(qrBaseY)
    const qrBg = (qr.qr_bg as string) || '#ffffff'
    if (qrBg.trim().toLowerCase() !== 'transparent') {
      ctx.setFillStyle(qrBg); ctx.fillRect(qrX - px(7), qrY - px(7), qrSize + px(14), qrSize + px(14))
    }
    if (qrImage) {
      ctx.drawImage(qrImage, qrX, qrY, qrSize, qrSize)
    } else if (qrLink) {
      const qrc = qrcode(0, 'M'); qrc.addData(qrLink); qrc.make()
      const cells = qrc.getModuleCount(); const cell = qrSize / cells
      ctx.setFillStyle('#11344f')
      for (let row = 0; row < cells; row += 1) {
        for (let col = 0; col < cells; col += 1) {
          if (qrc.isDark(row, col)) ctx.fillRect(qrX + col * cell, qrY + row * cell, Math.ceil(cell), Math.ceil(cell))
        }
      }
    }
  }

  // 底部辅助文案与品牌水印（随二维码位置联动）
  ctx.setFillStyle((qr.helper_color as string) || '#173c58'); ctx.setFontSize(px(13))
  ctx.fillText(txt(qr.helper_text, '扫码查看详情，分享给朋友'), px(qrBaseX + 112), px(qrBaseY + 32))
  ctx.setFillStyle((qr.brand_color as string) || '#748895'); ctx.setFontSize(px(10))
  ctx.fillText(txt(qr.brand_watermark, '任务商城 · 校园生活'), px(qrBaseX + 112), px(qrBaseY + 56))
  ctx.setFillStyle((qr.footer_color as string) || '#fff'); ctx.setFontSize(px(10))
  ctx.fillText(txt(qr.footer_text, '任务商城 · 校园成长与奖励平台'), px(22), height - px(17))
}

function savePoster() {
  if (!posterReady.value || savingPoster.value) return
  savingPoster.value = true
  const options: UniApp.CanvasToTempFilePathOptions = {
    canvasId: props.canvasId,
    width: posterWidth.value,
    height: posterHeight.value,
    destWidth: posterWidth.value * 3,
    destHeight: posterHeight.value * 3,
    success: (result) => {
      // #ifdef H5
      // H5 无法直接写入相册，展示图片引导用户长按保存
      savingPoster.value = false
      previewImage.value = result.tempFilePath
      uni.showToast({ title: '长按图片可保存', icon: 'none' })
      // #endif
      // #ifndef H5
      uni.saveImageToPhotosAlbum({
        filePath: result.tempFilePath,
        complete: () => { savingPoster.value = false },
        success: () => uni.showToast({ title: '海报已保存', icon: 'success' }),
        fail: () => uni.showToast({ title: '请允许保存到相册', icon: 'none' }),
      })
      // #endif
    },
    fail: () => {
      savingPoster.value = false
      uni.showToast({ title: '海报生成失败，请重试', icon: 'none' })
    },
  }
  try {
    // #ifdef MP
    uni.canvasToTempFilePath(options, instance?.proxy)
    // #endif
    // #ifndef MP
    uni.canvasToTempFilePath(options)
    // #endif
  } catch {
    savingPoster.value = false
    uni.showToast({ title: '海报生成失败，请重试', icon: 'none' })
  }
}

function copyInviteCode() {
  if (props.inviteCode) uni.setClipboardData({ data: props.inviteCode })
}
function copyLink() {
  if (!shareLink.value) return
  uni.setClipboardData({ data: shareLink.value, success: () => uni.showToast({ title: '链接已复制', icon: 'success' }) })
}
</script>

<style scoped>
.poster-mask{position:fixed;z-index:90;inset:0;display:flex;align-items:center;justify-content:center;padding:28rpx;box-sizing:border-box;background:rgba(23,26,23,.45)}
.poster-sheet{max-height:90vh;overflow-y:auto;width:100%;max-width:720rpx;padding:30rpx 28rpx 28rpx;box-sizing:border-box;border-radius:36rpx;background:#fff;box-shadow:0 30rpx 80rpx rgba(23,26,23,.25)}
.poster-head{display:flex;align-items:center;justify-content:space-between}
.poster-kicker,.poster-title{display:block}
.poster-kicker{color:#08A152;font-size:22rpx;font-weight:800;letter-spacing:2rpx}
.poster-title{margin-top:6rpx;color:#191B1F;font-size:34rpx;font-weight:800}
.poster-close{width:62rpx;height:62rpx;margin:0;padding:0;border:0;border-radius:50%;background:#F2F4F3;color:#767C85;font-size:34rpx;line-height:58rpx}
.poster-close::after{border:0}
.poster-preview{position:relative;margin:24rpx auto 0;overflow:hidden;border-radius:24rpx;background:#F7F9F8}
.poster-canvas{display:block}
.poster-loading{position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:18rpx;background:rgba(244,246,244,.94);color:#767C85;font-size:26rpx}
.poster-loading-dot{width:42rpx;height:42rpx;border:6rpx solid #E7F9EF;border-top-color:#0BBF63;border-radius:50%;animation:poster-spin .8s linear infinite}
.poster-tip{display:block;margin-top:28rpx;padding:20rpx 22rpx;border-radius:20rpx;background:#F7F9F8;color:#767C85;font-size:24rpx;line-height:1.5}
.poster-actions{display:grid;grid-template-columns:1fr 1.35fr;gap:16rpx;margin-top:20rpx}
.poster-copy,.poster-save{height:80rpx;margin:0;border:0;border-radius:999rpx;font-size:26rpx;font-weight:700;line-height:80rpx}
.poster-copy::after,.poster-save::after{border:0}
.poster-copy{background:#F2F4F3;color:#767C85}
.poster-save{background:linear-gradient(135deg,#12D978,#08A152);color:#fff}
.poster-save[disabled]{background:#EDEFEF;color:#AEB3BB}
.poster-image-mask{position:fixed;z-index:99;inset:0;display:flex;align-items:center;justify-content:center;padding:40rpx;box-sizing:border-box;background:rgba(0,0,0,.72)}
.poster-image-card{display:flex;flex-direction:column;align-items:center;gap:22rpx;max-height:100%}
.poster-image{display:block;max-width:100%;max-height:72vh;border-radius:20rpx}
.poster-image-tip{color:#fff;font-size:26rpx}
.poster-image-done{height:72rpx;margin:0;padding:0 56rpx;border:0;border-radius:999rpx;background:#fff;color:#191B1F;font-size:28rpx;font-weight:700;line-height:72rpx}
.poster-image-done::after{border:0}
@keyframes poster-spin{to{transform:rotate(360deg)}}
.circle-poster { background:linear-gradient(180deg,#e9f3ff,#fff 30%); color:#0d1b3e }
.circle-poster .poster-kicker { color:#145eff }
.circle-poster .poster-copy { background:#e7efff; color:#145eff }
.circle-poster .poster-save { background:linear-gradient(125deg,#3384ff,#0c54ee); color:white }
.poster-mask.circle-overlay { z-index:1500; padding:20rpx 24rpx calc(20rpx + env(safe-area-inset-bottom)) }
.circle-overlay .circle-poster { max-height:100%; overflow-y:auto; padding:24rpx }
.circle-overlay .poster-actions { position:sticky; bottom:0; background:white; padding:10rpx 0 }
.circle-overlay .poster-actions {display:flex;gap:10rpx}
.circle-overlay .poster-actions button {flex:1;padding:0;font-size:24rpx;border-radius:40rpx}
.circle-overlay .poster-preview {margin:20rpx auto 0}
.circle-overlay .poster-actions {padding:14rpx 0 0}
.circle-overlay .poster-tip {margin:16rpx 0}
</style>
