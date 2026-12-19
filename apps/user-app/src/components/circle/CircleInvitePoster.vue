<template>
  <view>
    <view class="frame">
      <image v-if="url" class="picture" :src="url" mode="scaleToFill" show-menu-by-longpress @click="preview" />
      <view v-else class="waiting" @click="render">{{ failed ? '生成失败，点击重试' : '正在生成海报…' }}</view>
    </view>
    <view class="actions">
      <button @click="copy"><view class="copy-icon" />复制口令</button>
      <button class="save" :disabled="!url" @click="save"><text>⤓</text> 保存海报</button>
    </view>
    <canvas canvas-id="inviteArtwork" id="inviteArtwork" class="drawing" />
  </view>
</template>

<script setup lang="ts">
import { getCurrentInstance, onMounted, ref, watch } from 'vue'
const props = defineProps<{ name: string; description: string; code: string }>()
const instance = getCurrentInstance()
const url = ref('')
const failed = ref(false)
let revision = 0

function render() {
  const key = ++revision
  failed.value = false
  url.value = ''
  const fail = () => { if (key === revision) failed.value = true }
  uni.getImageInfo({
    src: '/static/circle-ui/10/art-3.png',
    fail,
    success: art => {
      if (key !== revision) return
      const ctx = uni.createCanvasContext('inviteArtwork', instance?.proxy)
      ctx.scale(2, 2)
      const sky = ctx.createLinearGradient(0, 0, 0, 156)
      sky.addColorStop(0, '#99ceff')
      sky.addColorStop(1, '#daeaff')
      ctx.setFillStyle(sky)
      ctx.fillRect(0, 0, 428, 563)
      // Only the illustration between the sample caption and code is used.
      ctx.drawImage(art.path, 43, 372, 428, 304, 0, 148, 428, 304)
      const fade = ctx.createLinearGradient(0, 148, 0, 180)
      fade.addColorStop(0, '#daeaff')
      fade.addColorStop(1, 'rgba(218,234,255,0)')
      ctx.setFillStyle(fade)
      ctx.fillRect(0, 148, 428, 32)
      const floor = ctx.createLinearGradient(0, 451, 0, 563)
      floor.addColorStop(0, '#f8e9e1')
      floor.addColorStop(1, '#e2ebff')
      ctx.setFillStyle(floor)
      ctx.fillRect(0, 451, 428, 112)
      ctx.setTextAlign('center')
      ctx.setTextBaseline('middle')
      function label(value: string, y: number, size: number, width: number, bold = false) {
        let text = value.trim().replace(/\s+/g, ' ')
        ctx.setFontSize(size)
        while (size > 14 && ctx.measureText(text).width > width) ctx.setFontSize(--size)
        const chars = Array.from(text)
        while (chars.length && ctx.measureText(text).width > width) {
          chars.pop()
          text = chars.join('') + '…'
        }
        ctx.setFillStyle('#071e55')
        if (bold) {
          ctx.setLineWidth(5)
          ctx.setStrokeStyle('#ffffff')
          ctx.strokeText(text, 214, y)
          ctx.setLineWidth(1.6)
          ctx.setStrokeStyle('#071e55')
          ctx.strokeText(text, 214, y)
        }
        ctx.fillText(text, 214, y)
      }
      ctx.save()
      ctx.translate(0, 7)
      ctx.rotate(-0.035)
      label(props.name, 69, 46, 378, true)
      ctx.restore()
      ctx.beginPath()
      ctx.moveTo(119, 108)
      ctx.bezierCurveTo(173, 86, 242, 117, 306, 96)
      ctx.setStrokeStyle('#ffcf15')
      ctx.setLineWidth(5)
      ctx.stroke()
      label(props.description || '欢迎加入，一起学习，共同成长', 136, 17, 385)
      ctx.beginPath()
      ctx.arc(74, 482, 27, Math.PI / 2, Math.PI * 1.5)
      ctx.arc(354, 482, 27, -Math.PI / 2, Math.PI / 2)
      ctx.closePath()
      ctx.setFillStyle('#f3f6ff')
      ctx.fill()
      ctx.setLineWidth(1)
      ctx.setStrokeStyle('#b8cdff')
      ctx.stroke()
      let size = 25
      ctx.setFontSize(size)
      while (size > 8 && ctx.measureText(props.code).width > 212) ctx.setFontSize(--size)
      const x = 214 - (ctx.measureText(props.code).width + 99) / 2
      ctx.setTextAlign('left')
      ctx.setFillStyle('#0755ff')
      ctx.setStrokeStyle('#0755ff')
      ctx.strokeText(props.code, x + 99, 482)
      ctx.fillText(props.code, x + 99, 482)
      ctx.setFontSize(19)
      ctx.setFillStyle('#081943')
      ctx.fillText('入圈口令：', x, 482)
      ctx.setTextAlign('center')
      label('——　欢迎加入，一起学习，共同成长！　——', 533, 14, 380)
      ctx.draw(false, () => {
        if (key !== revision) return
        uni.canvasToTempFilePath({
          canvasId: 'inviteArtwork', width: 856, height: 1126,
          destWidth: 856, destHeight: 1126, fileType: 'png',
          success: result => { if (key === revision) url.value = result.tempFilePath },
          fail,
        }, instance?.proxy)
      })
    },
  })
}
onMounted(render)
watch(() => [props.name, props.description, props.code], render)
function copy() {
  uni.setClipboardData({ data: props.code, success: () => uni.showToast({ title: '口令已复制' }) })
}
function preview() {
  uni.previewImage({ urls: [url.value] })
}
function save() {
  if (!url.value) return
  // #ifdef H5
  if (/Android|iPhone|iPad|MicroMessenger/i.test(navigator.userAgent)) {
    preview()
    uni.showToast({ title: '长按图片保存', icon: 'none' })
    return
  }
  const link = document.createElement('a')
  link.href = url.value
  link.download = '圈子邀请海报.png'
  document.body.appendChild(link)
  link.click()
  link.remove()
  preview()
  // #endif
  // #ifndef H5
  uni.saveImageToPhotosAlbum({
    filePath: url.value,
    success: () => uni.showToast({ title: '海报已保存' }),
    fail: preview,
  })
  // #endif
}
</script>

<style scoped>
.frame {margin:0 11rpx;padding:13rpx;border-radius:31rpx;background:#ffffffed;box-shadow:0 7rpx 24rpx #234eab25}
.picture,.waiting {display:flex;width:100%;height:823rpx;border-radius:22rpx;align-items:center;justify-content:center;background:#e8f3ff}
.actions {display:flex;gap:24rpx;margin-top:42rpx}
.actions button {display:flex;align-items:center;justify-content:center;gap:15rpx;flex:1;padding:0;height:80rpx;border:1px solid #6492ff;border-radius:60rpx;background:#ffffffaa;color:#061945;font-size:29rpx;font-weight:750}
.actions button::after {border:0}
.actions .save {color:white;background:#075aff;border-color:#075aff}
.save text {font-size:38rpx}
.copy-icon,.copy-icon::before {width:20rpx;height:23rpx;border:3rpx solid #075aff;border-radius:5rpx;background:white}
.copy-icon {position:relative;margin-right:6rpx}
.copy-icon::before {content:'';position:absolute;left:5rpx;top:-9rpx}
.drawing {position:fixed;left:-2000px;top:0;width:856px;height:1126px;pointer-events:none}
</style>
