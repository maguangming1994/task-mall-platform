import { useEffect, useRef } from 'react'

/**
 * 后台窗口重新获得焦点时刷新数据。
 * 用户端刚改完头像/昵称，切回后台即可看到最新结果，无需重新部署或整页刷新。
 */
export function useRefreshOnFocus(refresh: () => void) {
  const refreshRef = useRef(refresh)
  refreshRef.current = refresh

  useEffect(() => {
    const onFocus = () => refreshRef.current()
    window.addEventListener('focus', onFocus)
    return () => window.removeEventListener('focus', onFocus)
  }, [])
}
