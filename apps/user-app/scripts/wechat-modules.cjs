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
    // 组件不搬迁：微信允许分包页面用相对路径引用主包组件（本项目无独立分包），
    // 强行拆分会把 .js 与 .json/.wxml/.wxss 拆散导致组件失效。
    if (fs.existsSync(file.slice(0,-3)+'.json')) continue
    moved.add(file)
  }

  const updates = new Map()
  for (const [file, code] of modules) {
    for (const root of moved.has(file) ? owners.get(file) : [scope(file)]) {
      const dest = moved.has(file) ? root+file : file
      if (dest!==file && modules.has(dest)) throw Error('Module collision: '+dest)
      const output = code.replace(imports,(original,link)=>{
        const target = resolve(file,link)
        if (dest===file && !moved.has(target)) return original
        const next = moved.has(target) ? root+target : target
        // 微信小程序 require 只接受相对路径（官方文档：默认不支持绝对路径），
        // 分包引用主包模块也必须用相对路径，否则真机加载页面即报模块不存在并白屏。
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
