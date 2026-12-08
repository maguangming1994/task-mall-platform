const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')
const vm = require('node:vm')
const { test } = require('node:test')
const ts = require('typescript')

const source = fs.readFileSync(path.join(__dirname, '../src/utils/decorationLink.ts'), 'utf8')
const output = ts.transpileModule(source, {
  compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2019 },
}).outputText
const calls = []
let failNextNavigation = false
const context = vm.createContext({
  exports: {},
  require: (id) => {
    if (id === '@/api/navigation') {
      return { navigationRoutes: { home: '/pages/index/index', tasks: '/pages/tasks/index', products: '/pages/products/index', community: '/pages/community/index' } }
    }
    throw new Error(`Unexpected module: ${id}`)
  },
  uni: {
    navigateTo: (options) => {
      calls.push(['navigateTo', options.url])
      if (failNextNavigation) {
        failNextNavigation = false
        options.fail?.()
      }
    },
    reLaunch: (options) => calls.push(['reLaunch', options.url]),
    setStorageSync: () => {},
    showToast: (options) => calls.push(['showToast', options.title]),
  },
})
vm.runInContext(output, context)
const { decorationPublishPath, openDecorationLink, openDecorationPublishPage, publishRoutes } = context.exports

test('发布入口直达链接均指向已注册的真实发布页面', () => {
  const pages = JSON.parse(fs.readFileSync(path.join(__dirname, '../src/pages.json'), 'utf8'))
  const registered = new Set([
    ...pages.pages.map((page) => page.path),
    ...(pages.subPackages || pages.subpackages || []).flatMap((group) => group.pages.map((page) => `${group.root}/${page.path}`)),
  ])
  assert.deepEqual(Object.keys(publishRoutes), [
    'community_publish',
    'task_publish',
    'second_hand_publish',
    'activity_publish',
  ])
  const adminSource = fs.readFileSync(path.join(__dirname, '../../admin-web/src/features/decoration/sectionRegistry.tsx'), 'utf8')
  const adminTargets = [...adminSource.matchAll(/value: '([a-z_]+)', label: '[^']+', pagePath: '([^']+)'/g)]
    .map((match) => [match[1], match[2]])
  assert.deepEqual(adminTargets, Object.entries(publishRoutes), '后台直达选项必须与用户端页面映射一致')
  const backendSource = fs.readFileSync(path.join(__dirname, '../../api/app/Modules/Settings/Services/PageDecorationService.php'), 'utf8')
  const backendTargets = [...backendSource.matchAll(/'([a-z_]+_publish)'\s*=>\s*'([^']+)'/g)]
    .map((match) => [match[1], match[2]])
  assert.deepEqual(backendTargets, Object.entries(publishRoutes), '后端目标映射必须与用户端页面映射一致')
  Object.entries(publishRoutes).forEach(([link, pagePath]) => {
    assert.equal(decorationPublishPath(link), pagePath)
    assert.ok(registered.has(pagePath.replace(/^\//, '')), `${link} 对应页面未注册：${pagePath}`)
    openDecorationLink(link)
    assert.deepEqual(calls.at(-1), ['navigateTo', pagePath])
  })
  assert.equal(calls.length, 4)
})

test('未知或路径非法的发布入口会明确提示且不会发起跳转', () => {
  const navigationBefore = calls.filter((call) => call[0] === 'navigateTo').length
  assert.equal(openDecorationPublishPage('missing_publish'), true)
  assert.deepEqual(calls.at(-1), ['showToast', '发布入口暂不可用，请检查装修配置'])

  const original = publishRoutes.task_publish
  try {
    publishRoutes.task_publish = 'https://example.com/not-a-page'
    assert.equal(decorationPublishPath('task_publish'), '')
    openDecorationLink('task_publish')
    assert.deepEqual(calls.at(-1), ['showToast', '发布入口暂不可用，请检查装修配置'])
  } finally {
    publishRoutes.task_publish = original
  }
  assert.equal(calls.filter((call) => call[0] === 'navigateTo').length, navigationBefore)
})

test('发布页面打开失败时给出反馈', () => {
  failNextNavigation = true
  openDecorationLink('community_publish')
  assert.deepEqual(calls.slice(-2), [
    ['navigateTo', '/pages/community-compose/index'],
    ['showToast', '发布页面打开失败，请稍后重试'],
  ])
})

test('普通装修跳转不受发布直达链接影响', () => {
  assert.equal(openDecorationPublishPage('community'), false)
  assert.equal(decorationPublishPath('community'), '')
  assert.equal(decorationPublishPath('none'), '')
  openDecorationLink('community')
  assert.deepEqual(calls.at(-1), ['reLaunch', '/pages/community/index'])
})
