import { createContext, useContext } from 'react'

export interface FavoritesContextValue {
  favoritePaths: string[]
  favoriteSyncing: boolean
  toggleFavorite: (path: string, title?: string | null) => void
}

/** 常用收藏状态由 App 统一维护（服务端同步 + 本地缓存），页面通过该上下文读取与切换 */
export const FavoritesContext = createContext<FavoritesContextValue | null>(null)

export function useFavorites() {
  return useContext(FavoritesContext)
}