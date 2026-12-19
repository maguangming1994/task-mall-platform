const fs=require('node:fs')
const path=require('node:path')
const {spawnSync}=require('node:child_process')
const vm=require('node:vm')
const input=path.resolve(process.argv[2])
const report=path.resolve(process.argv[3])
const compiler=process.argv[4]
process.chdir(input)
const files=fs.readdirSync('.',{recursive:true}).map(f=>f.replaceAll('\\','/')).filter(f=>fs.statSync(f).isFile())
const routes=require(path.join(input,'app.json'))
const roots=routes.subPackages.map(p=>p.root.replace(/\/$/,'')+'/')
const scope=f=>roots.find(r=>f.startsWith(r))||'main'
const sizes={},large={},errors=[],count={}
let mediaBytes=0
const known=new Set(files)
const dependencies=new Map()
const jsImports=new Map()
const check=(from,f)=>{
  if(!known.has(f)) errors.push('missing '+from+' -> '+f)
  else if(scope(f)!=='main' && scope(from)!==scope(f)) errors.push('cross '+from+' -> '+f)
}
for(const p of [...routes.pages,...routes.subPackages.flatMap(r=>r.pages.map(p=>r.root.replace(/\/$/,'')+'/'+p))]){
  for(const ext of ['js','json','wxml','wxss']) check(p,p+'.'+ext)
}
for(const f of files){
  const size=fs.statSync(f).size
  if(/\.(png|jpe?g|webp|gif|svg|bmp|avif|mp3|m4a|aac|wav|ogg|flac|amr)$/i.test(f))mediaBytes+=size
  if(size>100*1024)large[f]=size
  const root=scope(f)
  sizes[root]=(sizes[root]||0)+size
  if(!/\.(js|json|wxml|wxss)$/.test(f)) continue
  const text=fs.readFileSync(f,'utf8')
  const resolve=p=>p.startsWith('/')?p.slice(1):path.posix.join(path.posix.dirname(f),p)
  if(f.endsWith('.json')){
    const targets=[]
    for(const p of Object.values(JSON.parse(text).usingComponents||{})){
      if(p.startsWith('plugin://'))continue
      const target=resolve(p)
      check(f,target+'.js')
      check(f,target+'.json')
      targets.push(target)
    }
    dependencies.set(f.slice(0,-5),targets)
  }
  if(f.endsWith('.js')){
    new vm.Script(text,{filename:f})
    const imports=[]
    for(const [,p] of text.matchAll(/"((?:\.\.?\/)+[^"]*?\.js)"/g)){
      check(f,resolve(p))
      imports.push(resolve(p))
    }
    jsImports.set(f,imports)
  }
  for(const [,p] of text.matchAll(/["'\x60]\/((?:[\w-]+\/)*static\/[\w./-]+\.(?:jpg|png|svg|webp))["'\x60]/g))check(f,p)
}
// Include nested components shared by both main and subpackage pages.
function reachable(entries){
  const visited=new Set(entries)
  for(const entry of visited)for(const child of dependencies.get(entry)||[])visited.add(child)
  return visited
}
const mainGraph=reachable(['app',...routes.pages])
const mainScripts=new Set([...mainGraph].map(p=>p+'.js'))
for(const file of mainScripts)for(const target of jsImports.get(file)||[])mainScripts.add(target)
for(const file of jsImports.keys()){
  if(scope(file)==='main' && !mainScripts.has(file))errors.push('unused main JS '+file)
}
const subGraph=reachable(routes.subPackages.flatMap(r=>r.pages.map(p=>path.posix.join(r.root,p))))
for(const component of subGraph){
  if(scope(component)==='main' && !mainGraph.has(component))errors.push('subpackage-only component in main '+component)
}
if(compiler)for(const [exe,ext] of [['wcc','wxml'],['wcsc','wxss']]){
  const list=files.filter(f=>f.endsWith('.'+ext)).map(f=>'./'+f)
  count[ext]=list.length
  for(let i=0;i<list.length;i+=50){
    const res=spawnSync(path.join(compiler,exe+'.exe'),list.slice(i,i+50),{stdio:['ignore','ignore','pipe'],encoding:'utf8',windowsHide:true})
    if(res.status!==0) errors.push(exe+' '+(res.error||res.stderr||res.status).toString().slice(0,250))
  }
}
const total=Object.values(sizes).reduce((a,b)=>a+b,0)
if(mediaBytes>200*1024) errors.push('combined media over 200 KiB: '+mediaBytes)
if(routes.lazyCodeLoading!=='requiredComponents') errors.push('component lazy loading disabled')
const stats={bytes:{...sizes,total},mediaBytes,large_files_over_100_KiB:large,compilerFiles:count,errors:[...new Set(errors)]}
fs.writeFileSync(report,JSON.stringify(stats,null,2))
console.log('main',sizes.main,'total',total,'compiler',count,'issues',stats.errors.length,stats.errors.slice(0,10))
if(errors.length||Math.max(...Object.values(sizes))>2097152) process.exitCode=1
