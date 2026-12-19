import type { MallProduct } from '@/api/products'

// Only the bundled campus demo catalog has matching artwork in the design sheets.
const positions: Record<string, [number, number]> = {
  'CAMPUS-SALAD-001': [534, 183], 'CAMPUS-LEMON-001': [774, 183],
  'CAMPUS-CUP-001': [534, 442], 'CAMPUS-HEADSET-001': [774, 442],
  'CAMPUS-BOOK-001': [534, 702], 'CAMPUS-PRINT-001': [774, 702],
}
export function demoArt(product: MallProduct, area: 'list' | 'detail' | 'intro' | 'orders' | 'orderDetail' = 'list') {
  const code = product.skus?.[0]?.sku_code
  if (product.gallery_images?.length || product.cover_file_id || !code || !Object.prototype.hasOwnProperty.call(positions, code)) return
  const orderArt = (area === 'orders' || area === 'orderDetail') && ['CAMPUS-LEMON-001','CAMPUS-CUP-001'].includes(code)
  const cup = code === 'CAMPUS-CUP-001'
  const salad = code === 'CAMPUS-SALAD-001' && (area === 'detail' || area === 'intro')
  const [x, y, w, h] = orderArt
    ? (area === 'orders' ? [29, cup ? 526 : 329, 134, 138] : [cup ? 1054 : 542, cup ? 250 : 247, 181, 143])
    : salad
    ? (area === 'intro' ? [1064, 399, 440, 111] : [18, 144, 474, 312])
    : [...positions[code], 228, positions[code][1] > 700 ? 122 : 150]
  return {
    backgroundImage: 'url(/static/mall-v2/' + (orderArt ? '04' : salad ? '02' : '01') + '.png)',
    backgroundSize: (153600 / w) + '% ' + (102400 / h) + '%',
    backgroundPosition: (100 * x / (1536 - w)) + '% ' + (100 * y / (1024 - h)) + '%',
    backgroundRepeat: 'no-repeat',
  }
}
