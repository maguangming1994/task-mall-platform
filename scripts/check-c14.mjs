import fs from 'node:fs'
import path from 'node:path'

const root = path.resolve(import.meta.dirname,'../apps/user-app/src')
const report = path.resolve(import.meta.dirname,'../reports/latest-design-comparison')
const frames = JSON.parse(fs.readFileSync(path.join(report,'frames.json'),'utf8'))
const priority = /^(campus-ui-(8|9|10|11|12)|community-3|mall-([1-6]|9)|meui-3|study-10|talent-15)$/
const rows = []
function collect(file, seen) {
  if (seen.has(file) || !fs.existsSync(file)) return
  seen.add(file)
  const source = fs.readFileSync(file,'utf8')
  for (const [,name] of source.matchAll(/(?:from\s*|import\s*\(?\s*|@import\s*)['"]((?:@\/|\.\.?\/)[^'"]+)['"]/g)) {
    const base = name.startsWith('@/') ? path.resolve(root,name.slice(2)) : path.resolve(path.dirname(file),name)
    if (!base.startsWith(root+path.sep)) continue
    for (const suffix of ['','.vue','.ts','.scss','.css','/index.ts']) {
      const target = base+suffix
      if (/\.(vue|ts|scss|css|js)$/.test(target) && fs.existsSync(target)) {
        collect(target,seen)
        break
      }
    }
  }
}
for (const [key,frame] of Object.entries(frames).sort(([a],[b])=>Number(priority.test(b))-Number(priority.test(a)))) {
  const page = path.resolve(root,frame.route.split('?')[0]+'.vue')
  const deps = new Set()
  collect(page,deps)
  for (const global of ['App.vue','uni.scss']) collect(path.join(root,global),deps)
  const later = [...deps].filter(f=>fs.statSync(f).mtime.toISOString()>frame.modifiedAt)
  rows.push({key,priority:priority.test(key),image:frame.modifiedAt,
    page:!fs.existsSync(page)?'缺路径':later.includes(page)?'较新':'未晚于图片',
    dependencies:later.filter(f=>f!==page).map(f=>path.relative(root,f).replaceAll('\\','/'))})
}
fs.writeFileSync(path.join(report,'freshness.json'),JSON.stringify(rows,null,2)+'\n')
for(const group of [rows.filter(r=>r.priority),rows]) console.log({
  count:group.length,missing:group.filter(r=>r.page==='缺路径').length,
  later:group.filter(r=>r.page==='较新').length,dependencies:group.filter(r=>r.dependencies.length).length})
