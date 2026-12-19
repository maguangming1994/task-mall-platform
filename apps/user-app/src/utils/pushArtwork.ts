export function pushArtwork(title?: string) {
  if (/海报|张贴|展板/.test(title || '')) return 'board'
  if (/扫码|摊位|摆摊|线下/.test(title || '')) return 'booth'
  return 'campaign'
}
