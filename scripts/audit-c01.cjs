const fs=require('node:fs')
const path=require('node:path')
const root=path.resolve(__dirname,'../apps/user-app/src')
const config=JSON.parse(fs.readFileSync(path.join(root,'pages.json'),'utf8'))
const pages=[...config.pages,...config.subPackages.flatMap(p=>p.pages.map(r=>({...r,path:p.root+'/'+r.path})))]
function inspect(file,seen=new Set()){
 if(seen.has(file)||!fs.existsSync(file))return ''
 seen.add(file)
 const src=fs.readFileSync(file,'utf8')
 const css=[...src.matchAll(/@import\s+['"]([^'"]+\.css)['"]/g)].map(m=>inspect(m[1].startsWith('@/')?path.join(root,m[1].slice(2)):path.resolve(path.dirname(file),m[1]),seen)).join('\n')
 return src+'\n'+css+'\n'+[...src.matchAll(/from ['"]((?:@\/components\/|\.\.?\/)[^'"]+\.vue)['"]/g)].map(m=>inspect(m[1].startsWith('@/')?path.join(root,m[1].slice(2)):path.resolve(path.dirname(file),m[1]),seen)).join('\n')
}
const rows=pages.map(p=>{
 const custom=p.style?.navigationStyle==='custom'
 const src=inspect(path.join(root,p.path+'.vue'))
 const type=p.path==='pages-circle/join/index'&&src.includes('join-redirect')?'redirect':!custom?'native':/navigationArea\(|createTopSafeAreaStyle|useMarketNav|getMenuButtonBoundingClientRect|menuButtonBottom/.test(src)?'capsule-reference':/statusBarHeight|status-bar-height|safe-area-inset-top/.test(src)?'status-only':'review'
 return {route:p.path,type}
})
fs.mkdirSync('reports/c01',{recursive:true})
fs.writeFileSync('reports/c01/routes.json',JSON.stringify(rows,null,2))
for(const type of new Set(rows.map(r=>r.type)))console.log(type,rows.filter(r=>r.type===type).length)
console.log(rows.filter(r=>r.type==='review').slice(0,12).map(r=>r.route))