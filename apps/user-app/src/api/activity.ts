import { apiRequest, toQueryString } from '@/api/http'

export type ActivityTargetType = 'product' | 'second_hand' | 'post'

export interface ProductActivityCard {
  id: string
  name: string
  subtitle: string | null
  cover: string | null
  category: string | null
  published_at: string | null
}

export interface SecondHandActivityCard {
  id: string
  title: string
  cover: string | null
  price: number
  status: string
}

export interface PostActivityCard {
  id: string
  title: string
  excerpt: string
  category: string
  author: string
  published_at: string | null
}

export interface ActivityPage<T> {
  items: T[]
  pagination: { page: number; page_size: number; total: number }
}

/** 打开商品/帖子详情时记录浏览足迹，同一目标只保留最近一次。 */
export function recordBrowseView(token: string, targetType: ActivityTargetType, targetId: string) {
  return apiRequest<{ recorded: boolean }>({
    path: '/me/browse-history',
    method: 'POST',
    accessToken: token,
    data: { target_type: targetType, target_id: targetId },
  })
}

export function listBrowseProducts(token: string, page = 1, pageSize = 20) {
  return listActivity<ProductActivityCard>(token, '/me/browse-history', 'product', page, pageSize)
}

export function listBrowseSecondHand(token: string, page = 1, pageSize = 20) {
  return listActivity<SecondHandActivityCard>(token, '/me/browse-history', 'second_hand', page, pageSize)
}

export function listBrowsePosts(token: string, page = 1, pageSize = 20) {
  return listActivity<PostActivityCard>(token, '/me/browse-history', 'post', page, pageSize)
}

export function listFavoriteProducts(token: string, page = 1, pageSize = 20) {
  return listActivity<ProductActivityCard>(token, '/me/favorites', 'product', page, pageSize)
}

export function listFavoriteSecondHand(token: string, page = 1, pageSize = 20) {
  return listActivity<SecondHandActivityCard>(token, '/me/favorites', 'second_hand', page, pageSize)
}

export function listFavoritePosts(token: string, page = 1, pageSize = 20) {
  return listActivity<PostActivityCard>(token, '/me/favorites', 'post', page, pageSize)
}

export function favoriteProduct(token: string, productId: string) {
  return apiRequest<{ favorited: boolean }>({ path: `/products/${productId}/favorite`, method: 'POST', accessToken: token })
}

export function unfavoriteProduct(token: string, productId: string) {
  return apiRequest<{ favorited: boolean }>({ path: `/products/${productId}/favorite`, method: 'DELETE', accessToken: token })
}

export function favoriteSecondHandItem(token: string, itemId: string) {
  return apiRequest<{ favorited: boolean; favorite_count: number }>({ path: `/second-hand/items/${itemId}/favorite`, method: 'POST', accessToken: token })
}

export function unfavoriteSecondHandItem(token: string, itemId: string) {
  return apiRequest<{ favorited: boolean; favorite_count: number }>({ path: `/second-hand/items/${itemId}/favorite`, method: 'DELETE', accessToken: token })
}

function listActivity<T>(token: string, path: string, type: ActivityTargetType, page: number, pageSize: number) {
  const qs = toQueryString({ type, page, page_size: pageSize })
  return apiRequest<ActivityPage<T>>({ path: `${path}?${qs}`, accessToken: token })
}
