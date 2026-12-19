// Run after the original WeChat artwork pass. Refresh with WECHAT_LOCAL_BUNDLE=1
// and php scripts/publish-wechat-art.php --bundle before changing the manifest.
const fs = require('node:fs')
const {createHash} = require('node:crypto')

module.exports = function useBundleArt() {
  const {base,sha256,aliases} = require('./wechat-bundle-art.json')
  if (new URL(base).origin !== new URL(require('./wechat-art.json').base).origin ||
      !/^\/media\/wechat\/[a-f0-9]{20}\/$/.test(new URL(base).pathname)) throw Error('Unexpected bundle origin')
  const files = fs.readdirSync('.',{recursive:true}).map(f=>f.replaceAll('\\','/'))
  const images = files.filter(f=>/^(?:pages[\w/-]+\/static\/|static\/(?:icons\/(?:market|circle)\/|circle-ui\/0[12]\/|mine\/meui\/))[\w/-]+\.(jpg|png)$/.test(f))
  const names = new Set()
  for (const file of images) {
    const key = file.split('static/')[1]
    const digest = createHash('sha256').update(fs.readFileSync(file)).digest('hex')
    if (sha256[key] !== digest || sha256[aliases[key] || key] !== digest)
      throw Error('Unpublished bundle artwork: '+file)
    names.add(key)
  }
  // The published directory still contains the retired legal-page sprite crops.
  const missing = Object.keys(sha256).filter(key => !names.has(key) && !key.startsWith('art/login-2-'))
  if (missing.length) throw Error('Bundle artwork inventory changed: '+missing.join(', '))
  // Keep navigation and shortcut icons available before the network is ready.
  const localIcon = key => /^(?:icons\/circle\/|circle-ui\/01\/(?:cat_|key\.)|circle-ui\/02\/(?:q_|megaphone\.|cal_checkin\.))/.test(key)
  const updates = new Map()
  for (const file of files.filter(f=>/\.(js|wxss|wxml)$/.test(f))) {
    const input = fs.readFileSync(file,'utf8')
    // Preserve already published URLs and local SVGs. CampusArt, circle covers,
    // notifications and AI tools assemble filenames dynamically.
    const output = input.replace(/(["'`(])\/(pages[\w/-]+\/)?static\/([\w./-]*)/g,
      (match,quote,root,key)=>{
        if (localIcon(key)) return match
        if (names.has(key)) return quote+base+(aliases[key] || key)
        if ((root && !key && file.endsWith('/CampusArt.js')) ||
            (root && key==='ai-lab/') || (!root && ['circle-ui/01/cover_','circle-ui/02/'].includes(key)))
          return quote+base+key
        return match
      })
    if (input!==output) updates.set(file,output)
  }
  if (!updates.size) throw Error('No bundle artwork references')
  for (const [file,output] of updates) fs.writeFileSync(file,output)
  const remote = images.filter(file => !localIcon(file.split('static/')[1]))
  for (const file of remote) fs.unlinkSync(file)
  console.log('COS bundle artwork',names.size,'local copies removed',remote.length)
}
