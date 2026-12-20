// Verify published copies before switching non-navigation artwork to the bundle.
const {createHash}=require('node:crypto')
const {base,sha256,aliases}=require('../apps/user-app/scripts/wechat-bundle-art.json')
const assert=require('node:assert/strict')
assert.equal(new URL(base).origin,'https://jieyang-1466283611.cos.ap-guangzhou.myqcloud.com')
const keys=Object.keys(sha256).filter(k=>/^(icons\/circle\/|circle-ui\/01\/(cat_|key\.)|circle-ui\/02\/cal_checkin\.)/.test(k)&&!k.endsWith('active.png'))
async function verify(){
  assert.ok(keys.length)
  for(let i=0;i<keys.length;i+=4){
    await Promise.all(keys.slice(i,i+4).map(async key=>{
      const response=await fetch(base+(aliases[key]||key),{redirect:'error',signal:AbortSignal.timeout(12000)})
      assert.equal(response.status,200,key)
      assert.equal(createHash('sha256').update(new Uint8Array(await response.arrayBuffer())).digest('hex'),sha256[key],key)
    }))
  }
  console.log(keys.length,'published images verified')
}
verify().catch(e=>{console.error(e.message,e.cause?.code);process.exitCode=1})
