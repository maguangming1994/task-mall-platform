const fs=require('node:fs')
const path=require('node:path')
const vue=require(require.resolve('vue/compiler-sfc',{paths:[path.resolve('apps/user-app')]}))
const root='apps/user-app/src/'
const files=require('../reports/c01/routes.json').map(r=>r.route+'.vue').concat(['components/TaskHeader.vue','components/TradeHeader.vue','components/AiLabPageShell.vue'])
let count=0
for(const file of files){
 const source=fs.readFileSync(root+file,'utf8')
 if(!/navigationArea\(|createTopSafeAreaStyle|headerBack|<TaskHeader|<CircleContextHeader|function backToOverview/.test(source))continue
 const {descriptor,errors}=vue.parse(source,{filename:file})
 if(errors.length)throw errors[0]
 if(descriptor.scriptSetup)vue.compileScript(descriptor,{id:'nav'})
 const result=vue.compileTemplate({source:descriptor.template.content,filename:file,id:'nav'})
 if(result.errors.length)throw result.errors[0]
 count++
}
console.log('compiled navigation SFCs:',count)