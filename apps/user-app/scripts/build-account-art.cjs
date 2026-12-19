// 从 meui 04–15 原稿中按区域分离页面插画，不包含标题和业务数据。
const Jimp = require('jimp')
const path = require('node:path')
const fs = require('node:fs')
const sheets = [
  { favorites: [45, 279, 310, 238], follow: [431, 265, 339, 252] },
  { balance: [20, 158, 111, 113], recharge: [820, 158, 106, 92], voucher: [824, 378, 158, 108] },
  { withdrawal: [21, 126, 161, 125], bank: [420, 174, 356, 254], identity: [896, 127, 208, 144] },
  { export: [505, 158, 190, 158], cancel: [903, 149, 194, 161], requests: [518, 580, 168, 112] },
]
async function build() {
  const out = path.resolve(__dirname, '../src/static/mine/account')
  fs.mkdirSync(out, { recursive: true })
  for (const [index, entries] of sheets.entries()) {
    const sheet = await Jimp.read(path.resolve(__dirname, '../../../design/最新设计稿/meui/meui' + (index+1) + '.jpg'))
    for (const [key, rect] of Object.entries(entries)) {
      const image = sheet.clone().crop(...rect.map(v => Math.round(v * sheet.bitmap.width / 1200)))
      fs.writeFileSync(path.join(out, key + '.jpg'), await image.quality(82).getBufferAsync(Jimp.MIME_JPEG))
    }
  }
}
build().catch(error => { console.error(error); process.exitCode = 1 })
