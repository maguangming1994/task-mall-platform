import { onHide, onShow, onUnload } from '@dcloudio/uni-app'
import { ref } from 'vue'

export function usePushPositionClock() {
  const now = ref(Date.now())
  let timer: ReturnType<typeof setInterval> | undefined
  function stop() {
    if (timer !== undefined) clearInterval(timer)
    timer = undefined
  }
  onShow(() => {
    stop()
    now.value = Date.now()
    timer = setInterval(() => { now.value = Date.now() }, 1000)
  })
  onHide(stop)
  onUnload(stop)
  return now
}
