/** Direct entry and an unavailable previous page share the same fallback. */
export function headerBack(url: string) {
  const fallback = () => uni.reLaunch({ url })
  if (getCurrentPages().length > 1) uni.navigateBack({ fail: fallback })
  else fallback()
}
