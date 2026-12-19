const assert = require('node:assert/strict')
const { test } = require('node:test')
const fs = require('node:fs')
const path = require('node:path')
const vm = require('node:vm')
const ts = require('typescript')

function load(name, dependencies = {}) {
  const source = fs.readFileSync(path.join(__dirname, '../src/utils', name + '.ts'), 'utf8')
  const exports = {}
  vm.runInNewContext(ts.transpileModule(source, {
    compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2019 },
  }).outputText, { exports, require: key => dependencies[key] })
  return exports
}
const dates = load('dateTime')
const { taskDeadline } = load('taskDeadline', { './dateTime': dates })
const now = Date.parse('2026-12-18T23:50:00+08:00')
const task = { completion_window_hours: 24, submit_ends_at: '2026-12-25 23:50:00' }
test('one-time task uses the claim window', () => {
  assert.equal(dates.formatDateTime(taskDeadline(task, now)), '2026-12-19 23:50')
})
test('global submission limit wins over the remaining cycle', () => {
  assert.equal(taskDeadline({ ...task, submit_ends_at: '2026-12-18 23:55:00',
    current_cycle: { ends_at: '2026-12-18T23:59:59+08:00' } }, now), '2026-12-18T15:55:00.000Z')
})
test('near midnight the daily cycle leaves less than ten minutes', () => {
  const end = taskDeadline({ ...task, current_cycle: { ends_at: '2026-12-18T23:59:59+08:00' } }, now)
  assert.equal(dates.timestampMs(end) - now, 599000)
  assert.equal(dates.formatDateTime(end), '2026-12-18 23:59')
})
test('missing global cutoff does not promise a full window', () => {
  assert.equal(taskDeadline({ ...task, submit_ends_at: '' }, now), null)
})
