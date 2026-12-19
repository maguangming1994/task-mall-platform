export function communityPostPath(id: string) {
  return '/pages/community-detail/index?id=' + encodeURIComponent(id)
}

export function communityShareLink(path: string) {
  const configured = String(import.meta.env.VITE_H5_PUBLIC_URL || '').replace(/\/$/, '')
  if (configured) return configured.split('#')[0].split('?')[0].replace(/\/$/, '') + '/#' + path
  // #ifdef H5
  const url = new URL(window.location.href)
  url.search = ''
  url.hash = path
  return url.toString()
  // #endif
  // #ifndef H5
  return path
  // #endif
}
