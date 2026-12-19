export function taskArtwork(category: string, title: string) {
  const name = /打印|复印/.test(title) ? 'print' : /带饭|取餐|外卖/.test(title) ? 'meal'
    : category === 'lost_found' ? 'lost' : category === 'study' ? 'study'
    : category === 'errand' ? 'parcel' : category === 'commerce' ? 'shelf' : 'note'
  return `/static/task-v2/${name}.jpg`
}
