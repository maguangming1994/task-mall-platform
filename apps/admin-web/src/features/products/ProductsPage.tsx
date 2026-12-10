import { Button, Form, Input, InputNumber, Modal, Select, Table, message } from 'antd'
import { useCallback, useEffect, useMemo, useState } from 'react'
import {
  ApiError,
  adjustInventory,
  changeManagedProductStatus,
  listInventories,
  listManagedProducts,
  updateManagedProductDistribution,
  type ManagedInventory,
  type ManagedProduct,
} from '../../api/admin'
import { listProductCategories, type ManagedProductCategory } from '../../api/product-categories'
import { ListPageHeader } from '../../components/ListPageHeader'
import type { ListTab } from '../../components/ListPageHeader'
import { Links, PCell, Pill, type PillTone } from '../../components/xq'
import { navigate } from '../../routes'

const formatMoney = (cents: number) => `¥${(cents / 100).toFixed(2)}`
const LOW_STOCK = 10

const productStatusTabs: ListTab[] = [
  { key: 'all', label: '全部' },
  { key: 'on_sale', label: '上架中' },
  { key: 'off_shelf', label: '已下架' },
  { key: 'draft', label: '待上线' },
]

function priceOf(product: ManagedProduct) {
  const cash: number[] = []
  const points: number[] = []
  product.skus.forEach((sku) => sku.purchase_options.forEach((option) => {
    if (!option.enabled) return
    if (option.cash_amount > 0) cash.push(option.cash_amount)
    if (option.points > 0) points.push(option.points)
  }))
  if (cash.length) {
    const min = Math.min(...cash)
    const max = Math.max(...cash)
    return min === max ? formatMoney(min) : `${formatMoney(min)} 起`
  }
  if (points.length) return `${Math.min(...points)} 积分`
  return '—'
}

const stockOf = (product: ManagedProduct) => product.skus.reduce((sum, sku) => sum + sku.stock, 0)

function statusOf(product: ManagedProduct): { label: string; tone: PillTone } {
  if (product.status === 'on_sale') {
    return stockOf(product) <= LOW_STOCK
      ? { label: '库存预警', tone: 'orange' }
      : { label: '上架中', tone: 'green' }
  }
  if (product.status === 'off_shelf') return { label: '已下架', tone: 'gray' }
  return { label: '待上线', tone: 'blue' }
}

interface RestockForm {
  quantity: number
  reason: string
}

interface DistributionForm {
  level1_percent: number
  level2_percent: number
}

export function ProductsPage() {
  const [items, setItems] = useState<ManagedProduct[]>([])
  const [categories, setCategories] = useState<ManagedProductCategory[]>([])
  const [inventories, setInventories] = useState<ManagedInventory[]>([])
  const [loading, setLoading] = useState(false)
  const [submitting, setSubmitting] = useState(false)
  const [status, setStatus] = useState('')
  const [categoryId, setCategoryId] = useState('')
  const [keywordInput, setKeywordInput] = useState('')
  const [keyword, setKeyword] = useState('')
  const [restockTarget, setRestockTarget] = useState<ManagedProduct | null>(null)
  const [distributionTarget, setDistributionTarget] = useState<ManagedProduct | null>(null)
  const [restockForm] = Form.useForm<RestockForm>()
  const [distributionForm] = Form.useForm<DistributionForm>()
  const [messageApi, contextHolder] = message.useMessage()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const [productResult, inventoryResult, categoryResult] = await Promise.all([listManagedProducts(), listInventories(), listProductCategories()])
      setItems(productResult.items)
      setInventories(inventoryResult.items)
      setCategories(categoryResult.items)
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '商品列表加载失败。')
    } finally {
      setLoading(false)
    }
  }, [messageApi])

  useEffect(() => { void load() }, [load])

  // 分类 + 关键词是“全局”筛选（所有状态页签共用），状态由页签切换。
  const baseItems = useMemo(() => items.filter((item) => {
    if (categoryId && item.category?.id !== categoryId) return false
    if (keyword) {
      const lower = keyword.toLowerCase()
      const hitName = item.name.toLowerCase().includes(lower)
      const hitSku = item.skus.some((sku) => sku.sku_code.toLowerCase().includes(lower))
      if (!hitName && !hitSku) return false
    }
    return true
  }), [items, categoryId, keyword])

  const filtered = useMemo(() => (status ? baseItems.filter((item) => item.status === status) : baseItems), [baseItems, status])

  const productSummary = useMemo(() => {
    const tabCounts: Record<string, number> = { all: baseItems.length, on_sale: 0, off_shelf: 0, draft: 0 }
    baseItems.forEach((item) => { tabCounts[item.status] = (tabCounts[item.status] ?? 0) + 1 })
    const lowStock = baseItems.filter((item) => item.status === 'on_sale' && stockOf(item) <= LOW_STOCK).length
    return { total: baseItems.length, tab_counts: tabCounts, low_stock_count: lowStock }
  }, [baseItems])

  const transition = (product: ManagedProduct, action: 'publish' | 'off_shelf') => Modal.confirm({
    title: action === 'publish' ? `上架“${product.name}”` : `下架“${product.name}”`,
    content: action === 'publish' ? '上架前会再次校验每个 SKU 至少有一种有效购买方式。' : '下架只阻止新下单，不影响历史订单与售后。',
    okText: action === 'publish' ? '确认上架' : '确认下架',
    cancelText: '取消',
    onOk: async () => {
      try {
        await changeManagedProductStatus(product.id, action, action === 'publish' ? '后台完成商品资料与价格复核。' : '后台运营下架商品。')
        messageApi.success(action === 'publish' ? '商品已上架。' : '商品已下架。')
        await load()
      } catch (cause) {
        messageApi.error(cause instanceof ApiError ? cause.message : '商品状态变更失败。')
      }
    },
  })

  const saveDistribution = async (values: DistributionForm) => {
    if (!distributionTarget) return
    if (values.level1_percent + values.level2_percent > 100) {
      messageApi.error('一级与二级分销比例合计不能超过 100%。')
      return
    }
    setSubmitting(true)
    try {
      await updateManagedProductDistribution(distributionTarget.id, {
        distribution_l1_bps: Math.round(values.level1_percent * 100),
        distribution_l2_bps: Math.round(values.level2_percent * 100),
        version: distributionTarget.version,
      })
      messageApi.success('商品分销比例已保存，新订单将按新比例计算。')
      setDistributionTarget(null)
      distributionForm.resetFields()
      await load()
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '分销比例保存失败。')
    } finally {
      setSubmitting(false)
    }
  }

  const restock = async (values: RestockForm) => {
    if (!restockTarget) return
    const sku = [...restockTarget.skus].sort((a, b) => a.stock - b.stock)[0]
    if (!sku) return messageApi.warning('该商品还没有 SKU，无法补货。')
    const inventory = inventories.find((item) => item.sku_id === sku.id)
    if (!inventory) return messageApi.warning('未找到该 SKU 的库存记录。')
    setSubmitting(true)
    try {
      await adjustInventory(sku.id, { action: 'increase', quantity: values.quantity, version: inventory.version, reason: values.reason })
      messageApi.success(`已为 SKU ${sku.sku_code} 补货 ${values.quantity} 件。`)
      setRestockTarget(null)
      restockForm.resetFields()
      await load()
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '补货失败。')
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <div className="xq-page">
      {contextHolder}
      <ListPageHeader
        title="商品管理"
        extra={<Button type="primary" onClick={() => navigate('/mall/products/editor')}>+ 新增商品</Button>}
        loading={loading}
        stats={[
          { title: '总商品', value: productSummary.total, delta: '当前分类/关键词范围' },
          { title: '上架中', value: productSummary.tab_counts.on_sale ?? 0, delta: '可下单', valueColor: 'var(--xq-green-deep)' },
          { title: '已下架', value: productSummary.tab_counts.off_shelf ?? 0, delta: '不可下单' },
          { title: '库存预警', value: productSummary.low_stock_count, delta: `上架且库存 ≤ ${LOW_STOCK}`, valueColor: 'var(--xq-danger)' },
        ]}
        tabs={productStatusTabs}
        activeTab={status || 'all'}
        tabCounts={productSummary.tab_counts}
        onTabChange={(key) => setStatus(key === 'all' ? '' : key)}
      />

      <div className="xq-card xq-filter" style={{ marginBottom: 16 }}>
        <Select
          value={categoryId || 'all'}
          style={{ minWidth: 160 }}
          onChange={(value) => setCategoryId(value === 'all' ? '' : value)}
          options={[
            { value: 'all', label: '全部分类' },
            ...categories.map((category) => ({ value: category.id, label: category.parent_name ? `${category.parent_name} / ${category.name}` : category.name })),
          ]}
        />
        <Input
          placeholder="商品名称/SKU"
          style={{ maxWidth: 220 }}
          value={keywordInput}
          onChange={(event) => setKeywordInput(event.target.value)}
          onPressEnter={() => setKeyword(keywordInput.trim())}
          allowClear
        />
        <Button type="primary" onClick={() => setKeyword(keywordInput.trim())}>查询</Button>
        <Button onClick={() => { setCategoryId(''); setStatus(''); setKeywordInput(''); setKeyword('') }}>重置</Button>
      </div>

      <div className="xq-card xq-table">
        <Table
          rowKey="id"
          size="middle"
          loading={loading}
          dataSource={filtered}
          pagination={{ pageSize: 10, showTotal: (total) => `共 ${total} 条` }}
          columns={[
            {
              title: '商品信息',
              render: (_: unknown, item: ManagedProduct) => (
                <PCell name={item.name} sub={`SKU: ${item.skus[0]?.sku_code ?? '—'}`} img={item.gallery_images[0]?.url ?? null} />
              ),
            },
            { title: '分类', render: (_: unknown, item: ManagedProduct) => item.category?.name ?? '—' },
            { title: '售价', render: (_: unknown, item: ManagedProduct) => priceOf(item) },
            { title: '分销比例', width: 150, render: (_: unknown, item: ManagedProduct) => (
              <span>一级 {(item.distribution_l1_bps / 100).toFixed(2)}%<span style={{ display: 'block', color: '#6b7280', fontSize: 12 }}>二级 {(item.distribution_l2_bps / 100).toFixed(2)}%</span></span>
            ) },
            { title: '库存', render: (_: unknown, item: ManagedProduct) => {
              const stock = stockOf(item)
              return <span style={stock <= LOW_STOCK ? { color: '#dc2626', fontWeight: 700 } : undefined}>{stock}</span>
            } },
            { title: '状态', render: (_: unknown, item: ManagedProduct) => {
              const meta = statusOf(item)
              return <Pill tone={meta.tone}>{meta.label}</Pill>
            } },
            {
              title: '操作',
              render: (_: unknown, item: ManagedProduct) => (
                <Links items={[
                  { label: '编辑', onClick: () => navigate(`/mall/products/editor?id=${encodeURIComponent(item.id)}`) },
                  { label: '分佣', onClick: () => {
                    distributionForm.setFieldsValue({ level1_percent: item.distribution_l1_bps / 100, level2_percent: item.distribution_l2_bps / 100 })
                    setDistributionTarget(item)
                  } },
                  item.status === 'on_sale'
                    ? { label: '下架', onClick: () => transition(item, 'off_shelf') }
                    : { label: '上架', onClick: () => transition(item, 'publish') },
                  item.status === 'on_sale' && stockOf(item) <= LOW_STOCK && { label: '补货', onClick: () => { restockForm.resetFields(); setRestockTarget(item) } },
                ]} />
              ),
            },
          ]}
        />
      </div>

      <Modal
        title={distributionTarget ? `分销配置 · ${distributionTarget.name}` : '分销配置'}
        open={distributionTarget !== null}
        onCancel={() => setDistributionTarget(null)}
        onOk={() => distributionForm.submit()}
        okText="保存比例"
        cancelText="取消"
        confirmLoading={submitting}
        destroyOnHidden
      >
        <Form form={distributionForm} layout="vertical" onFinish={saveDistribution}>
          <Form.Item name="level1_percent" label="一级分销比例（直接分享人）" rules={[{ required: true, message: '请输入一级分销比例' }]}>
            <InputNumber min={0} max={100} precision={2} addonAfter="%" style={{ width: '100%' }} />
          </Form.Item>
          <Form.Item name="level2_percent" label="二级分销比例（分享人的永久推荐人）" rules={[{ required: true, message: '请输入二级分销比例' }]}>
            <InputNumber min={0} max={100} precision={2} addonAfter="%" style={{ width: '100%' }} />
          </Form.Item>
          <span style={{ color: '#6b7280', fontSize: 12 }}>比例按订单商品实付现金扣除退款后的金额计算，不含积分与运费；两级比例合计不能超过 100%。</span>
        </Form>
      </Modal>

      <Modal
        title={restockTarget ? `补货 · ${restockTarget.name}` : '补货'}
        open={restockTarget !== null}
        onCancel={() => setRestockTarget(null)}
        onOk={() => restockForm.submit()}
        okText="确认补货"
        cancelText="取消"
        confirmLoading={submitting}
        destroyOnHidden
      >
        <Form form={restockForm} layout="vertical" onFinish={restock}>
          <Form.Item name="quantity" label="补货数量" rules={[{ required: true, message: '请输入补货数量' }]}>
            <InputNumber min={1} precision={0} style={{ width: '100%' }} placeholder="入库数量将写入库存流水" />
          </Form.Item>
          <Form.Item name="reason" label="补货原因" rules={[{ required: true, min: 2, message: '请填写补货原因' }]}>
            <Input.TextArea rows={3} maxLength={500} placeholder="例如 采购到货入库" />
          </Form.Item>
        </Form>
      </Modal>
    </div>
  )
}
