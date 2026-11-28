const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')
const vm = require('node:vm')
const { test } = require('node:test')
const ts = require('typescript')

class ApiError extends Error {
  constructor(statusCode) {
    super(`HTTP ${statusCode}`)
    this.statusCode = statusCode
  }
}

const source = fs.readFileSync(path.join(__dirname, '../src/api/distribution.ts'), 'utf8')
const output = ts.transpileModule(source, {
  compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2019 },
}).outputText
let storage = {}
let requests = []
let requestImpl = async () => ({ claimed: true })
const context = vm.createContext({
  exports: {},
  encodeURIComponent,
  uni: {
    setStorageSync: (key, value) => { storage[key] = value },
    getStorageSync: (key) => storage[key],
    removeStorageSync: (key) => { delete storage[key] },
  },
  require: (id) => {
    assert.equal(id, '@/api/http')
    return {
      ApiError,
      apiRequest: (options) => {
        requests.push(options)
        return requestImpl(options)
      },
    }
  },
})
vm.runInContext(output, context)
const {
  claimPendingDistributionShare,
  distributionSharePath,
  rememberDistributionShare,
} = context.exports

const reset = () => {
  storage = {}
  requests = []
  requestImpl = async () => ({ claimed: true })
}

test('分销分享路径保留已有查询参数并编码令牌', () => {
  assert.equal(distributionSharePath('/pages/product-detail/index?id=1', ''), '/pages/product-detail/index?id=1')
  assert.equal(distributionSharePath('/pages/product-detail/index?id=1', 'a+b/c='), '/pages/product-detail/index?id=1&share_token=a%2Bb%2Fc%3D')
  assert.equal(distributionSharePath('/pages-store/product', 'token'), '/pages-store/product?share_token=token')
})

test('待领取分享按商品类型和商品 ID 隔离', () => {
  reset()
  rememberDistributionShare('platform', 'product-1', 'token-1')
  rememberDistributionShare('store', 'product-1', 'token-2')
  rememberDistributionShare('platform', 'product-2', '')
  assert.deepEqual(storage, {
    'task_mall_distribution_pending:platform:product-1': 'token-1',
    'task_mall_distribution_pending:store:product-1': 'token-2',
  })
})

test('登录领取成功后清除对应商品的待处理令牌', async () => {
  reset()
  rememberDistributionShare('platform', 'product-1', 'signed-token')
  const claimed = await claimPendingDistributionShare('access-token', 'platform', 'product-1')
  assert.equal(claimed, true)
  assert.equal(requests.length, 1)
  assert.equal(requests[0].path, '/me/distribution/attributions/claim')
  assert.equal(requests[0].accessToken, 'access-token')
  // data 对象在 VM 沙箱 realm 内创建，原型与主 realm 不同；展开复制到主 realm 后再用 deepStrictEqual 比较。
  assert.deepEqual({ ...requests[0].data }, { share_token: 'signed-token', product_id: 'product-1' })
  assert.deepEqual(storage, {})
})

test('网络、鉴权、限流与服务端失败保留令牌等待重试', async () => {
  for (const error of [new Error('offline'), new ApiError(401), new ApiError(403), new ApiError(429), new ApiError(500)]) {
    reset()
    requestImpl = async () => { throw error }
    rememberDistributionShare('store', 'product-1', 'retry-token')
    const claimed = await claimPendingDistributionShare('access-token', 'store', 'product-1')
    assert.equal(claimed, false)
    assert.equal(storage['task_mall_distribution_pending:store:product-1'], 'retry-token')
  }
})

test('明确的参数校验失败清除无效令牌避免重复覆盖归因', async () => {
  for (const statusCode of [400, 404, 409, 422]) {
    reset()
    requestImpl = async () => { throw new ApiError(statusCode) }
    rememberDistributionShare('platform', 'product-1', 'invalid-token')
    const claimed = await claimPendingDistributionShare('access-token', 'platform', 'product-1')
    assert.equal(claimed, false)
    assert.deepEqual(storage, {})
  }
})
