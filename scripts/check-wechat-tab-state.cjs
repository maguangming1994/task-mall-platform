// Execute the compiled component with local store doubles, without a WeChat session.
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')
const vm = require('node:vm')
const root = path.resolve(process.argv[2] || 'apps/user-app/dist/build/mp-weixin')
const names = ['home','tasks','products','community','discover','message','account']
const visibleItems = names.map(target => ({target, id:target, label:target}))
const identity = value => value
const vendor = {
  defineComponent:identity, _export_sfc:identity, onMounted:()=>{},
  ref:value=>({value}), computed:fn=>({get value(){return fn()}}),
  f:(list,fn)=>list.map(fn), e:Object.assign, unref:identity,
  n:identity, s:identity, o:identity, t:identity,
}
const style = {active_color:'#127755',text_color:'#666666'}
const modules = {
  '../common/vendor.js':vendor,
  '../api/navigation.js':{},
  '../stores/navigation.js':{useNavigationStore:()=>({visibleItems,config:{style}})},
  '../stores/modules.js':{useModulesStore:()=>({isEnabled:()=>true})},
  '../stores/icons.js':{useIconConfigStore:()=>({resolve:src=>src.endsWith('-active.svg') ? '/custom.svg' : src})},
  '../stores/notifications.js':{useNotificationStore:()=>({unreadTotal:0})},
}
let component
const read = ext => fs.readFileSync(path.join(root,'components/AppTabBar.'+ext),'utf8')
vm.runInNewContext(read('js'),{require:key=>modules[key],wx:{createComponent:c=>{component=c}}})
assert.match(read('wxml'), /aria-current="{{item.h}}"/)
assert.match(read('wxml'), /item.i && 'active'/)
for (const currentTarget of names) {
  const props = {currentTarget}
  const render = component.setup(props,{emit:()=>{}})
  const rows = render(props).a
  assert.equal(rows.length,7)
  for (const row of rows) {
    const active = row.f === currentTarget
    assert.equal(Boolean(row.i),active)
    assert.equal(row.h,active ? 'page' : undefined)
    assert.equal(row.k.color,active ? style.active_color : style.text_color)
    const name = row.f === 'products' ? 'mall' : row.f
    const local = '/static/icons/tabbar-'+name+(active ? '-active' : '')+'.svg'
    assert(fs.existsSync(path.join(root,local)))
    assert.equal(row.a,active ? '/custom.svg' : local)
    if (active) {
      row.b()
      assert.equal(render(props).a.find(item=>item.f===currentTarget).a,local)
    }
  }
}
console.log('PASS 7 active states, 49 icon/color checks and 7 failed-image fallbacks')
