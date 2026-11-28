import { DeleteOutlined, PlusOutlined } from '@ant-design/icons'
import { Button, Form, Input, InputNumber, Modal, Select, Space, Table, message } from 'antd'
import type { ColumnsType } from 'antd/es/table'
import { useCallback, useEffect, useState } from 'react'
import {
  ApiError,
  createAdminCloudProduct,
  getAdminCloudProduct,
  listAdminCloudProducts,
  updateAdminCloudProduct,
  updateAdminCloudProductStatus,
  type AdminCloudProduct,
  type AdminCloudProductInput,
  type AdminCloudProductStatus,
} from '../../api/admin'
import { MediaGalleryInput, type GalleryImageValue } from '../../components/MediaGalleryInput'
import { Links, PCell, PageHead, Pill, type PillTone } from '../../components/xq'

const formatMoney = (cents: number) => `¥${(cents / 100).toFixed(2)}`

const statusMeta: Record<AdminCloudProductStatus, { label: string; tone: PillTone }> = {
  draft: { label: '草稿', tone: 'blue' },
  published: { label: '已发布', tone: 'green' },
  archived: { label: '已归档', tone: 'gray' },
}

const specsToText = (specs: Record<string, string>) => Object.entries(specs || {}).map(([key, value]) => `${key}:${value}`).join(',')
const textToSpecs = (text: string) => {
  const specs: Record<string, string> = {}
  text.split(/[,，]/).map((part) => part.trim()).filter(Boolean).forEach((part) => {
    const [key, ...rest] = part.split(/[:：]/)
    if (key?.trim() && rest.join(':').trim()) specs[key.trim()] = rest.join(':').trim()
  })
  return specs
}

function priceRange(product: AdminCloudProduct) {
  const prices = product.skus.filter((sku) => sku.status === 'active').map((sku) => sku.suggested_cash_amount).filter((price) => price > 0)
  if (prices.length === 0) return '—'
  const min = Math.min(...prices)
  const max = Math.max(...prices)
  return min === max ? formatMoney(min) : `${formatMoney(min)} ~ ${formatMoney(max)}`
}

interface CloudSkuFormValue {
  id?: string
  name: string
  specText: string
  fulfillment_type: 'logistics' | 'no_logistics'
  weight_grams?: number | null
  priceYuan?: number
  status: 'active' | 'inactive'
}

interface CloudFormValues {
  name: string
  subtitle?: string
  category?: string
  sort_weight?: number
  description?: string
  gallery?: GalleryImageValue[]
  skus: CloudSkuFormValue[]
}

const emptySku = (): CloudSkuFormValue => ({
  name: '',
  specText: '',
  fulfillment_type: 'logistics',
  weight_grams: null,
  status: 'active',
})

interface EditorState {
  open: boolean
  product: AdminCloudProduct | null
}

export function CloudProductsPage() {
  const [items, setItems] = useState<AdminCloudProduct[]>([])
  const [loading, setLoading] = useState(false)
  const [submitting, setSubmitting] = useState(false)
  const [status, setStatus] = useState('')
  const [keyword, setKeyword] = useState('')
  const [page, setPage] = useState(1)
  const [pageSize, setPageSize] = useState(20)
  const [total, setTotal] = useState(0)
  const [editor, setEditor] = useState<EditorState | null>(null)
  const [form] = Form.useForm<CloudFormValues>()
  const [messageApi, contextHolder] = message.useMessage()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listAdminCloudProducts({ status, keyword, page, page_size: pageSize })
      setItems(result.items)
      setTotal(result.pagination.total)
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '云商品列表加载失败。')
    } finally {
      setLoading(false)
    }
  }, [keyword, messageApi, page, pageSize, status])

  useEffect(() => { void load() }, [load])

  useEffect(() => {
    if (!editor?.open) return
    form.resetFields()
    if (!editor.product) {
      form.setFieldsValue({ gallery: [], skus: [emptySku()], sort_weight: 0 })
      return
    }
    form.setFieldsValue({
      name: editor.product.name,
      subtitle: editor.product.subtitle ?? undefined,
      category: editor.product.category ?? undefined,
      sort_weight: editor.product.sort_weight,
      description: editor.product.description ?? undefined,
      gallery: editor.product.gallery_images.map((url, index) => ({ url, alt: '', sort_order: index })),
      skus: editor.product.skus.map((sku) => ({
        id: sku.id,
        name: sku.name,
        specText: specsToText(sku.specs),
        fulfillment_type: sku.fulfillment_type,
        weight_grams: sku.weight_grams,
        priceYuan: sku.suggested_cash_amount / 100,
        status: sku.status,
      })),
    })
  }, [editor, form])

  const openEditor = async (product: AdminCloudProduct | null) => {
    if (product === null) {
      setEditor({ open: true, product: null })
      return
    }
    try {
      const detail = await getAdminCloudProduct(product.id)
      setEditor({ open: true, product: detail })
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '云商品详情加载失败。')
    }
  }

  const submit = async () => {
    const values = await form.validateFields()
    const gallery = (values.gallery ?? []).map((item) => item.url).filter(Boolean)
    const payload: AdminCloudProductInput = {
      name: values.name.trim(),
      subtitle: values.subtitle?.trim() || null,
      description: values.description?.trim() || null,
      category: values.category?.trim() || null,
      cover_url: gallery[0] ?? null,
      gallery_images: gallery,
      sort_weight: values.sort_weight ?? 0,
      skus: values.skus.map((sku) => ({
        ...(sku.id ? { id: sku.id } : {}),
        name: sku.name.trim(),
        specs: textToSpecs(sku.specText ?? ''),
        fulfillment_type: sku.fulfillment_type,
        weight_grams: sku.weight_grams ?? null,
        suggested_cash_amount: Math.round(Number(sku.priceYuan ?? 0) * 100),
        status: sku.status,
      })),
    }
    setSubmitting(true)
    try {
      if (editor?.product) {
        await updateAdminCloudProduct(editor.product.id, { ...payload, version: editor.product.version })
        messageApi.success('云商品已更新。')
      } else {
        await createAdminCloudProduct(payload)
        messageApi.success('云商品已保存为草稿，发布后门店可导入。')
      }
      setEditor(null)
      await load()
    } catch (cause) {
      messageApi.error(cause instanceof ApiError ? cause.message : '云商品保存失败。')
    } finally {
      setSubmitting(false)
    }
  }

  const changeStatus = (product: AdminCloudProduct, action: 'publish' | 'archive' | 'draft') => {
    const labels = { publish: '发布', archive: '归档', draft: '转为草稿' } as const
    Modal.confirm({
      title: `${labels[action]}“${product.name}”`,
      content: action === 'publish'
        ? '发布后门店即可在云商品库中看到并导入该商品。'
        : action === 'archive'
          ? '归档后门店不可再导入，已导入的门店商品不受影响。'
          : '转为草稿后门店不可再导入，可继续编辑后重新发布。',
      okText: labels[action],
      cancelText: '取消',
      onOk: async () => {
        try {
          await updateAdminCloudProductStatus(product.id, action)
          messageApi.success(`已${labels[action]}。`)
          await load()
        } catch (cause) {
          messageApi.error(cause instanceof ApiError ? cause.message : '操作失败。')
        }
      },
    })
  }

  const columns: ColumnsType<AdminCloudProduct> = [
    {
      title: '云商品',
      dataIndex: 'name',
      render: (_, record) => <PCell name={record.name} sub={record.subtitle || '—'} img={record.cover_url} />,
    },
    { title: '分类', dataIndex: 'category', width: 120, render: (value: string | null) => value || '—' },
    { title: '规格', key: 'sku_count', dataIndex: 'skus', width: 90, render: (_, record) => `${record.skus.filter((sku) => sku.status === 'active').length} 个` },
    { title: '建议价', key: 'price_range', dataIndex: 'skus', width: 150, render: (_, record) => priceRange(record) },
    {
      title: '状态',
      dataIndex: 'status',
      width: 100,
      render: (value: AdminCloudProductStatus) => <Pill tone={statusMeta[value].tone}>{statusMeta[value].label}</Pill>,
    },
    { title: '排序', dataIndex: 'sort_weight', width: 80 },
    { title: '更新时间', dataIndex: 'updated_at', width: 180, render: (value: string | null) => value ? new Date(value).toLocaleString() : '—' },
    {
      title: '操作',
      width: 180,
      render: (_, record) => (
        <Links items={[
          { label: '编辑', onClick: () => { void openEditor(record) } },
          record.status === 'published'
            ? { label: '归档', onClick: () => changeStatus(record, 'archive') }
            : { label: '发布', onClick: () => changeStatus(record, 'publish') },
          record.status === 'archived' ? { label: '转草稿', onClick: () => changeStatus(record, 'draft') } : null,
        ]} />
      ),
    },
  ]

  return (
    <div className="xq-page">
      {contextHolder}
      <PageHead
        title="云商品库"
        extra={<Button type="primary" onClick={() => { void openEditor(null) }}>+ 新建云商品</Button>}
      />
      <p style={{ color: '#64748b', marginTop: -8, marginBottom: 16 }}>
        云商品库是平台统一维护的商品资料模板。发布后门店可在工作台导入为门店商品，导入后价格与库存由门店自行维护。
      </p>

      <div className="xq-card xq-filter" style={{ marginBottom: 16 }}>
        <Input.Search
          allowClear
          placeholder="搜索云商品名称或分类"
          style={{ width: 260 }}
          onSearch={(value) => { setKeyword(value.trim()); setPage(1) }}
        />
        <Select
          value={status || 'all'}
          style={{ minWidth: 140 }}
          onChange={(value) => { setStatus(value === 'all' ? '' : value); setPage(1) }}
          options={[
            { value: 'all', label: '全部状态' },
            { value: 'draft', label: '草稿' },
            { value: 'published', label: '已发布' },
            { value: 'archived', label: '已归档' },
          ]}
        />
        <Button onClick={() => { void load() }}>刷新</Button>
      </div>

      <Table<AdminCloudProduct>
        rowKey="id"
        loading={loading}
        dataSource={items}
        columns={columns}
        scroll={{ x: 960 }}
        pagination={{
          current: page,
          pageSize,
          total,
          showSizeChanger: false,
          onChange: (nextPage, nextSize) => { setPage(nextPage); setPageSize(nextSize) },
        }}
      />

      <Modal
        open={editor?.open ?? false}
        title={editor?.product ? '编辑云商品' : '新建云商品'}
        width={920}
        okText="保存"
        cancelText="取消"
        confirmLoading={submitting}
        onOk={() => { void submit().catch(() => undefined) }}
        onCancel={() => setEditor(null)}
      >
        <Form form={form} layout="vertical" preserve={false}>
          <Space size="middle" style={{ width: '100%' }} align="start">
            <Form.Item name="name" label="商品名称" rules={[{ required: true, message: '请填写商品名称' }, { max: 160 }]} style={{ width: 420 }}>
              <Input placeholder="例如：校园文创帆布袋" />
            </Form.Item>
            <Form.Item name="category" label="分类" style={{ width: 200 }}>
              <Input placeholder="例如：文创周边" maxLength={60} />
            </Form.Item>
            <Form.Item name="sort_weight" label="排序权重" style={{ width: 160 }}>
              <InputNumber min={0} max={1000000} style={{ width: '100%' }} placeholder="越大越靠前" />
            </Form.Item>
          </Space>

          <Form.Item name="subtitle" label="副标题" rules={[{ max: 255 }]}>
            <Input placeholder="一句话卖点，可留空" />
          </Form.Item>

          <Form.Item name="description" label="商品详情" rules={[{ max: 20000 }]}>
            <Input.TextArea rows={3} placeholder="商品介绍、材质、规格说明等" />
          </Form.Item>

          <Form.Item name="gallery" label="商品图片" extra="第一张自动作为商品主图，门店导入时一并复制">
            <MediaGalleryInput max={9} primaryLabel="主图" />
          </Form.Item>

          <Form.List name="skus">
            {(fields, { add, remove }) => (
              <div>
                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: 8 }}>
                  <span style={{ fontWeight: 600 }}>规格与建议售价</span>
                  <Button size="small" icon={<PlusOutlined />} onClick={() => add(emptySku())}>添加规格</Button>
                </div>
                {fields.map(({ key, name, ...restField }) => (
                  <div key={key} style={{ display: 'grid', gridTemplateColumns: '1.2fr 1.6fr 140px 150px 130px 40px', gap: 12, alignItems: 'start', padding: 12, border: '1px solid #e8ecf2', borderRadius: 10, marginBottom: 10 }}>
                    <Form.Item {...restField} name={[name, 'name']} rules={[{ required: true, message: '请填写规格名称' }, { max: 160 }]} style={{ marginBottom: 0 }}>
                      <Input placeholder="规格名称" />
                    </Form.Item>
                    <Form.Item {...restField} name={[name, 'specText']} style={{ marginBottom: 0 }}>
                      <Input placeholder="属性，如 颜色:红,尺码:L" />
                    </Form.Item>
                    <Form.Item {...restField} name={[name, 'priceYuan']} rules={[{ required: true, message: '请填写建议售价' }]} style={{ marginBottom: 0 }}>
                      <InputNumber min={0.01} precision={2} addonBefore="¥" style={{ width: '100%' }} placeholder="建议售价" />
                    </Form.Item>
                    <Form.Item {...restField} name={[name, 'fulfillment_type']} style={{ marginBottom: 0 }}>
                      <Select options={[{ value: 'logistics', label: '物流发货' }, { value: 'no_logistics', label: '无需物流' }]} />
                    </Form.Item>
                    <Form.Item {...restField} name={[name, 'weight_grams']} style={{ marginBottom: 0 }}>
                      <InputNumber min={0} max={100000} addonAfter="g" style={{ width: '100%' }} placeholder="重量" />
                    </Form.Item>
                    <div style={{ display: 'flex', alignItems: 'center', height: 32 }}>
                      <Form.Item {...restField} name={[name, 'status']} style={{ marginBottom: 0, width: '100%' }} hidden>
                        <Input />
                      </Form.Item>
                      <Button type="text" danger icon={<DeleteOutlined />} disabled={fields.length <= 1} onClick={() => remove(name)} aria-label="删除规格" />
                    </div>
                  </div>
                ))}
              </div>
            )}
          </Form.List>
        </Form>
      </Modal>
    </div>
  )
}
