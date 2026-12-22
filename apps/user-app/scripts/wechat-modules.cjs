const fs = require('node:fs')
const path = require('node:path').posix

// uni-app emits literal CommonJS imports and component references in page JSON.
// Resolve the full graph before changing paths, including cycles and shared helpers.
module.exports = function splitModules(app, files, scope) {
  const modules = new Map(files.filter(f => f.endsWith('.js')).map(f => [f, fs.readFileSync(f, 'utf8')]))
  const imports = /\brequire\("((?:\.\.?\/)+[^"]+\.js)"\)/g
  const resolve = (file, link) => link.startsWith('/') ? link.slice(1) : path.join(path.dirname(file), link)
  const edges = new Map()
  for (const [file, code] of modules) {
    const refs = [...code.matchAll(imports)].map(([, link]) => resolve(file, link))
    if (refs.length !== (code.match(/\brequire\(/g) || []).length)
      throw Error('Unsupported WeChat require in '+file)
    const config = file.slice(0,-3)+'.json'
    if (fs.existsSync(config)) {
      const components = JSON.parse(fs.readFileSync(config,'utf8')).usingComponents || {}
      for (const link of Object.values(components)) {
        if (!link.startsWith('plugin://')) refs.push(resolve(file,link)+'.js')
      }
    }
    edges.set(file, refs)
  }

  const owners = new Map()
  function trace(root, entries) {
    const queue = new Set(entries.map(page => root+page+'.js'))
    for (const file of queue) {
      if (!modules.has(file) || (scope(file) && scope(file)!==root))
        throw Error('Invalid dependency from '+(root || 'main')+' to '+file)
      if (!owners.has(file)) owners.set(file,new Set())
      owners.get(file).add(root)
      for (const target of edges.get(file)) queue.add(target)
    }
  }
  trace('', ['app', ...app.pages])
  for (const pkg of app.subPackages) trace(pkg.root.replace(/\/$/,'')+'/', pkg.pages)

  const moved = new Set()
  const empty = []
  for (const [file, code] of modules) {
    if (scope(file) || owners.get(file)?.has('')) continue
    if (!owners.has(file)) {
      if (code.trim() !== '"use strict";') throw Error('Review unreferenced module '+file)
      empty.push(file)
      continue
    }
    if (fs.existsSync(file.slice(0,-3)+'.json')) throw Error('Relocate component first: '+file)
    moved.add(file)
  }

  const updates = new Map()
  for (const [file, code] of modules) {
    for (const root of moved.has(file) ? owners.get(file) : [scope(file)]) {
      const dest = moved.has(file) ? root+file : file
      if (dest!==file && modules.has(dest)) throw Error('Module collision: '+dest)
      const output = code.replace(imports,(original,link)=>{
        const target = resolve(file,link)
        if (dest===file && !moved.has(target) && root === '') return original
        const next = moved.has(target) ? root+target : target
        // 分包页面引用主包模块时必须用绝对路径：微信编译器会把分包内的相对路径
        // 按分包根目录解析（../../api/x.js 会被解析成 <root>/api/x.js）并报文件不存在。
        if (root !== '' && !next.startsWith(root)) return 'require(' + JSON.stringify('/'+next) + ')'
        const relative = path.relative(path.dirname(dest),next)
        return 'require('+JSON.stringify(relative.startsWith('.') ? relative : './'+relative)+')'
      })
      if (dest!==file || output!==code) updates.set(dest,output)
    }
  }
  for (const [file, code] of updates) {
    fs.mkdirSync(path.dirname(file),{recursive:true})
    fs.writeFileSync(file,code)
  }
  for (const file of [...moved,...empty]) fs.unlinkSync(file)
  console.log('WeChat JS moved',moved.size,'empty',empty.length)
}
