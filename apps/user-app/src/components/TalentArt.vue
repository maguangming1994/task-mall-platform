<script setup lang="ts">
import { computed } from 'vue'
// #ifdef MP-WEIXIN
defineOptions({ options: { virtualHost: true } })
// #endif

import sheet2 from '@/pages-talent/static/sheet-2.jpg'
import sheet3 from '@/pages-talent/static/sheet-3.jpg'
import sheet4 from '@/pages-talent/static/sheet-4.jpg'
// Design coordinates [left, top, width, height, optional sheet number].
const sources: Record<number, string> = {
  1: '/static/talent-sheet.jpg',
  2: sheet2,
  3: sheet3,
  4: sheet4,
  5: '/static/talent-tasks.jpg',
}
const regions: Record<string, number[]> = {
  profile: [41,200,65,61,2], chat: [426,202,65,55,2], video: [814,202,74,58,2],
  platform: [36,265,30,30,2], pencil: [36,305,30,30,2], gender: [36,344,30,30,2],
  crown: [36,392,30,30,2], wechat: [429,262,30,30,2], phone: [429,321,30,30,2],
  check: [429,380,30,30,2], note: [429,457,32,32,2], folder: [429,564,32,32,2],
  layers: [825,339,30,30,2], person: [825,376,30,30,2], nickname: [825,413,30,30,2],
  link: [825,451,30,30,2], fans: [825,491,30,30,2], likes: [825,530,30,30,2],
  star: [825,570,30,30,2], warning: [835,626,24,24,2],
  noApplication: [97,285,218,194,3], pending: [441,257,119,111,3], rejected: [842,257,119,111,3],
  contact: [39,397,65,67,4], red: [41,553,52,50,4], douyin: [41,625,52,50,4],
  broadcast: [812,228,74,72,5], photo: [812,367,74,72,5], writing: [33,666,80,85,5],
  requirements: [428,266,47,50,5], steps: [428,439,47,50,5], medal: [426,669,58,70,5],
  campus: [18, 3, 373, 147], creator: [413, 153, 373, 227],
  talent_center: [43, 201, 66, 61], talent_apply: [131, 201, 66, 61],
  talent_progress: [216, 201, 66, 61], talent_accounts: [302, 201, 66, 61],
  task_hall: [38, 364, 66, 61], my_tasks: [108, 364, 66, 61],
  exclusive_tasks: [176, 364, 66, 61], growth_level: [242, 364, 66, 61],
  cooperations: [313, 364, 66, 61], talent_publisher: [446, 510, 72, 72],
  publish_task: [446, 510, 72, 72], talent_earnings: [44, 660, 66, 61],
  assets: [134, 660, 66, 61], withdraw: [222, 660, 66, 61],
  identity_verification: [307, 660, 66, 61],
}
const props = defineProps<{ name: string }>()
const region = computed(() => regions[props.name] || regions.talent_center)
const source = computed(() => sources[region.value[4] || 1])
const position = computed(() => {
  const [x, y, w, h] = region.value
  return { width: 120000 / w + '%', height: 80000 / h + '%', left: -100 * x / w + '%', top: -100 * y / h + '%' }
})
</script>

<template>
  <view class="art"><image :src="source" mode="scaleToFill" :style="position" /></view>
</template>

<style scoped>

.art { width: 100%; height: 100%; position: relative; overflow: hidden; flex-shrink: 0; }
.art image { position: absolute; max-width: none; }
</style>
