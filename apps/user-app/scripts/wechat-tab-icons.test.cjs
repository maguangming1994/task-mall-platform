const test = require('node:test')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')
const verify = require('./wechat-tab-icons.cjs')
const files = fs.readdirSync(path.join(__dirname, '../src/static/icons')).map(f => 'static/icons/' + f)

test('preserve both configurable tab icon paths', () => {
  verify(files)
  for (const file of files.filter(f => /tabbar-(home|tasks|mall|community|discover|message|account)(-active)?\.svg$/.test(f))) {
    assert.throws(() => verify(files.filter(p => p !== file)), {message: 'Missing configurable tab icon: ' + file})
  }
})
