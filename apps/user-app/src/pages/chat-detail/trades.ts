import { computed, ref } from 'vue'
import { getSecondHandItem, getSecondHandOrder, listSecondHandItems, listSecondHandOrders } from '@/api/second-hand'
import { useAuthStore } from '@/stores/auth'
import { useModulesStore } from '@/stores/modules'
import { resolveApiAssetUrl } from '@/api/http'

type TradeTab = 'buyer' | 'seller' | 'item'
type Goods = { id: string; title: string; price: number; cover_url?: string | null }
export type TradeCard = Goods & { kind: TradeTab; note: string }
export const tradeTabs = [
  { code: 'buyer', label: '我买的' },
  { code: 'seller', label: '我卖的' },
  { code: 'item', label: '对方在售' },
] as const

function card(goods: Goods, kind: TradeTab): TradeCard {
  return { id: goods.id, title: goods.title, price: goods.price, cover_url: resolveApiAssetUrl(goods.cover_url),
    kind, note: tradeTabs.find(tab => tab.code === kind)!.label }
}

export function useChatTrades(conversation: () => string, peer: () => string) {
  const auth = useAuthStore()
  const modules = useModulesStore()
  const available = computed(() => !!peer() && !!auth.user?.id && !!auth.accessToken && modules.isEnabled('module_second_hand'))
  const key = () => 'campus-chat-trade:' + auth.user?.id + ':' + conversation()
  const selected = ref<TradeCard | null>(null)
  const tab = ref<TradeTab>('buyer')
  const rows = ref<TradeCard[]>([])
  const busy = ref(false)
  const failed = ref(false)
  const more = ref(false)
  let page = 0
  let request = 0
  let revision = 0

  async function query(kind: TradeTab, next = false) {
    if (!available.value || (next && (busy.value || !more.value))) return
    const version = ++request
    const user = peer()
    const session = key()
    if (!next) { rows.value = []; page = 0; more.value = false }
    tab.value = kind
    busy.value = true
    failed.value = false
    try {
      const params = { page: page + 1, page_size: 20 }
      const data = kind === 'item'
        ? await listSecondHandItems(auth.accessToken, { ...params, seller: user })
        : await listSecondHandOrders(auth.accessToken, { ...params, role: kind, counterparty_id: user })
      if (version !== request || key() !== session || peer() !== user) return
      for (const row of data.items) {
        const owner = 'counterparty' in row ? row.counterparty?.id : row.seller?.id
        if (owner === user && !rows.value.some(item => item.id === row.id)) rows.value.push(card(row, kind))
      }
      page = params.page
      more.value = page * params.page_size < data.pagination.total
    } catch {
      if (version === request) failed.value = true
    } finally {
      if (version === request) busy.value = false
    }
  }

  function select(value: TradeCard | null) {
    revision++
    selected.value = value
    if (value) uni.setStorageSync(key(), { kind: value.kind, id: value.id })
    else uni.removeStorageSync(key())
  }

  async function restore() {
    const version = ++revision
    const session = key()
    const saved = uni.getStorageSync(session)
    selected.value = null
    if (!available.value || !saved || !tradeTabs.some(t => t.code === saved.kind) || typeof saved.id !== 'string') return
    try {
      const id = encodeURIComponent(saved.id)
      const goods = saved.kind === 'item' ? await getSecondHandItem(auth.accessToken, id)
        : await getSecondHandOrder(auth.accessToken, id)
      if (version !== revision || key() !== session || !available.value) return
      const match = 'counterparty' in goods ? goods.role === saved.kind && goods.counterparty?.id === peer() : goods.seller?.id === peer()
      if (match) selected.value = card(goods, saved.kind)
      else select(null)
    } catch (error) {
      if (version === revision && key() === session && (error as {statusCode?:number})?.statusCode === 404) select(null)
    }
  }
  return { available, selected, query, select, restore, tab, rows, busy, failed, more }
}
