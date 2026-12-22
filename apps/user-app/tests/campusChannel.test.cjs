const {test} = require('node:test')
const assert = require('node:assert/strict')
const vm = require('node:vm')
const fs = require('node:fs')
const path = require('node:path')
const ts = require('typescript')

test('channel clients keep access and refresh credentials separate', async () => {
  const calls = []
  const env = vm.createContext({exports:{}, require: () => ({
    apiRequest: async options => {
      calls.push(options)
      return {access_token:'access'+calls.length,refresh_token:'refresh'+calls.length,restricted:true}
    },
  })})
  const source = fs.readFileSync(path.join(__dirname,'../src/api/campusChannel.ts'),'utf8')
  vm.runInContext(ts.transpileModule(source,{compilerOptions:{module:ts.ModuleKind.CommonJS,target:ts.ScriptTarget.ES2019}}).outputText, env)
  const make = env.exports.createCampusChannel
  assert.throws(()=>make(''))
  const a = make('wx1111111111111111'), b = make('wx2222222222222222')
  await a.login('a')
  await b.login('b')
  await a.profile()
  await b.profile()
  assert.equal(calls[2].accessToken,'access1')
  assert.equal(calls[3].accessToken,'access2')
  assert.equal(calls[3].headers['X-App-Id'],'wx2222222222222222')
  await a.refresh()
  assert.equal(calls[4].accessToken,undefined)
  assert.equal(calls[4].data.refresh_token,'refresh1')
  await a.logout()
  assert.equal(calls[5].accessToken,'access5')
  await assert.rejects(a.profile())
  await b.profile()
  assert.equal(calls[6].accessToken,'access2')
})
