<script setup lang="ts">
import { computed, ref, watch } from 'vue'

// [sheet, x, y, width, height] in the supplied 1200 × 800 design boards.
const art: Record<string, [string, number, number, number, number]> = {
  legalSky: ['login-2', 2, 81, 396, 76], summaryShield: ['login-2', 30, 173, 103, 100],
  plane: ['login-1', 244, 40, 61, 44],
  tower: ['login-1', 300, 42, 96, 244], leaves: ['login-1', 2, 81, 98, 210],
  bag: ['login-1', 243, 282, 125, 87], consent: ['login-1', 969, 509, 77, 76],
  policy: ['login-2', 32, 414, 54, 54], contract: ['login-2', 32, 345, 54, 54],
  security: ['login-2', 864, 156, 269, 136], albums: ['login-2', 32, 594, 54, 48],
  basic: ['login-2', 32, 542, 54, 48], messages: ['login-2', 32, 650, 54, 48],
  pickupSite: ['parcel-1', 430, 139, 28, 28],
  pickupCode: ['parcel-1', 430, 177, 28, 28],
  parcelBox: ['parcel-1', 430, 215, 28, 28],
  parcelCount: ['parcel-1', 430, 252, 28, 28],
  building: ['parcel-1', 430, 306, 28, 28],
  address: ['parcel-1', 430, 344, 28, 28],
  recipient: ['parcel-1', 430, 382, 28, 28],
  telephone: ['parcel-1', 430, 421, 28, 28],
  deadline: ['parcel-1', 430, 460, 28, 28],
  parcelFee: ['parcel-1', 430, 500, 28, 28],
  parcelNote: ['parcel-1', 430, 541, 28, 28],
  parcelSky: ['parcel-2', 404, 81, 391, 83], dispatch: ['parcel-1', 23, 147, 108, 86],
  running: ['parcel-1', 146, 145, 108, 88], runner: ['parcel-1', 280, 145, 100, 88],
  package: ['parcel-1', 294, 374, 84, 64], station: ['parcel-1', 294, 669, 84, 64],
  clock: ['parcel-1', 878, 136, 246, 148], delivery: ['parcel-2', 3, 81, 392, 325],
  pack: ['parcel-2', 620, 188, 161, 169], emptyParcel: ['parcel-2', 443, 468, 312, 198],
  applyForm: ['parcel-2', 20, 553, 91, 90], passed: ['parcel-2', 161, 553, 88, 90],
  routeCar: ['parcel-2', 293, 553, 90, 90],
  promoSky: ['promo-2', 3, 82, 392, 38], coins: ['promo-1', 242, 117, 138, 111],
  group: ['promo-1', 24, 308, 66, 52], checklist: ['promo-1', 121, 308, 60, 52],
  location: ['promo-1', 219, 308, 64, 52], income: ['promo-1', 314, 308, 67, 52],
  school: ['promo-1', 414, 251, 131, 136], athletes: ['promo-1', 414, 486, 131, 136],
  runningTeam: ['promo-1', 1022, 122, 164, 153], envelope: ['promo-1', 914, 459, 180, 111],
  speaker: ['promo-2', 34, 142, 109, 82], campaign: ['promo-2', 15, 253, 136, 116],
  board: ['promo-2', 15, 440, 136, 115], booth: ['promo-2', 15, 620, 136, 114],
  wallet: ['promo-2', 1026, 148, 150, 105], ledger: ['promo-2', 902, 546, 202, 143],
  concert: ['life-1', 414, 117, 373, 212],
  journey: ['life-2', 822, 258, 357, 161],
  landscape: ['life-4', 2, 98, 396, 83],
  car: ['life-2', 23, 410, 77, 76], suv: ['life-2', 24, 548, 76, 70],
  origin: ['life-2', 427, 159, 31, 31], destination: ['life-2', 427, 201, 31, 31],
  date: ['life-2', 427, 257, 31, 31], time: ['life-2', 427, 300, 31, 31],
  seats: ['life-2', 427, 359, 31, 31], fee: ['life-2', 427, 405, 31, 31],
  vehicle: ['life-2', 427, 449, 31, 31], flag: ['life-2', 427, 492, 31, 31], note: ['life-2', 427, 538, 31, 31],
  rider: ['life-3', 2, 86, 396, 166], checking: ['life-3', 494, 251, 214, 192],
  verified: ['life-3', 839, 245, 335, 221], person: ['life-3', 29, 278, 36, 35],
  phone: ['life-3', 29, 326, 36, 35], student: ['life-3', 29, 376, 36, 35], id: ['life-3', 29, 426, 36, 35],
  order: ['life-4', 30, 260, 76, 60], points: ['life-4', 30, 330, 76, 60],
  store: ['life-4', 30, 396, 76, 60], seller: ['life-4', 30, 468, 76, 56],
  assistant: ['life-4', 28, 556, 116, 130], headset: ['life-4', 479, 218, 242, 198],
}
const props = defineProps<{ name: string }>()
const failed = ref(false)
watch(() => props.name, () => { failed.value = false })
const sprite = computed(() => {
  const [sheet, x, y, w, h] = art[props.name] || art.landscape
  return {
    src: '/static/' + sheet + '.jpg',
    style: { width: 120000 / w + '%', height: 80000 / h + '%', left: -100 * x / w + '%', top: -100 * y / h + '%' },
  }
})
</script>

<template>
  <view class="campus-artwork"><image v-if="!failed" :key="sprite.src" :src="sprite.src" :style="sprite.style" mode="scaleToFill" @error="failed = true" /><image v-else class="fallback" src="/static/icons/cat-all.svg" mode="aspectFit" /></view>
</template>

<style scoped>
.campus-artwork { position: relative; overflow: hidden; flex-shrink: 0; }
.campus-artwork image { position: absolute; max-width: none; }
.campus-artwork .fallback { inset: 0; width: 100%; height: 100%; }
</style>
