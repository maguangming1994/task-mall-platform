import { useEffect, useState } from 'react'
import type { MessageInstance } from 'antd/es/message/interface'
import { ApiError, listCampusOptions } from '../../api/admin'

type CampusOption = { value: string; label: string }

// 模块级缓存：同一会话内多个 tab 共享一次全量校区请求，失败可重试
let cachedOptions: CampusOption[] | null = null
let inflight: Promise<CampusOption[]> | null = null

const failText = (error: unknown, fallback: string) => error instanceof ApiError ? error.message : fallback

export function useCampusOptions(messageApi: MessageInstance) {
  const [options, setOptions] = useState<CampusOption[]>(cachedOptions ?? [])
  const [loading, setLoading] = useState(cachedOptions === null)

  useEffect(() => {
    if (cachedOptions) return
    let active = true
    setLoading(true)
    inflight ??= listCampusOptions({ limit: 5000 })
      .then((result) => {
        cachedOptions = result.items.map((campus) => ({ value: campus.id, label: campus.name }))
        return cachedOptions
      })
      .catch((error: unknown) => {
        inflight = null
        throw error
      })
    inflight
      .then((items) => { if (active) { setOptions(items); setLoading(false) } })
      .catch((error: unknown) => { if (active) { messageApi.error(failText(error, '学校候选加载失败。')); setLoading(false) } })
    return () => { active = false }
  }, [messageApi])

  return { options, loading }
}
