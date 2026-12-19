import { ArrowLeftOutlined, DeleteOutlined, PlusOutlined } from '@ant-design/icons'
import { Alert, Button, Card, Col, Form, Input, InputNumber, Modal, Radio, Row, Select, Space, Spin, Switch, TreeSelect, Typography, message } from 'antd'
import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import {
  ApiError,
  createManagedProduct,
  getManagedProduct,
  listShippingTemplates,
  updateManagedProduct,
  type ManagedProduct,
  type ManagedProductInput,
  type ManagedProductSkuInput,
  type ManagedShippingTemplate,
  type ProductPurchaseMode,
} from '../../api/admin'
import { listProductCategories, type ManagedProductCategory } from '../../api/product-categories'
import { MediaGalleryInput, type GalleryImageValue } from '../../components/MediaGalleryInput'
import { RichTextEditor } from '../../components/RichTextEditor'
import { PageHead, Pill } from '../../components/xq'
import { navigate } from '../../routes'

interface SpecFormValue { key: string; value: string }
interface PurchaseOptionFormValue {
  enabled: boolean
  cash_yuan: number | null
  points: number | null
  starts_at?: string | null
  ends_at?: string | null
  persisted?: boolean
}
interface SkuFormValue {
  original_id?: string
  sku_code: string
  name: string
  specs: SpecFormValue[]
  image_file_public_id?: string | null
  fulfillment_type: 'logistics' | 'no_logistics' | 'virtual_delivery'
  shipping_template_id?: string | null
  weight_grams?: number | null
  free_shipping: boolean
  low_stock_threshold?: number | null
  limit_per_order?: number | null
  limit_per_day?: number | null
  limit_campaign?: number | null
  limit_lifetime?: number | null
  status: 'active' | 'inactive'
  stock?: number
  card_key_enabled: boolean
  card_key_copy_template?: string | null
  card_key_delivery_note?: string | null
  purchase_options: Record<ProductPurchaseMode, PurchaseOptionFormValue>
}
interface ProductEditorValues {
  product_type: 'retail' | 'dealer'
  name: string
  subtitle?: string | null
  category_id: string
  description: string
  gallery_images: GalleryImageValue[]
  skus: SkuFormValue[]
}
interface CategoryTreeNode { title: string; value: string; disabled: boolean; children: CategoryTreeNode[] }

const purchaseModes: Array<{ mode: ProductPurchaseMode; label: string }> = [
  { mode: 'cash', label: '纯现金' },
  { mode: 'points', label: '纯积分' },
  { mode: 'cash_points', label: '现金 + 积分' },
]
const statusLabels = { draft: '待上线', on_sale: '上架中', off_shelf: '已下架' }
const emptyOption = (enabled = false): PurchaseOptionFormValue => ({ enabled, cash_yuan: null, points: null })
const emptySku = (): SkuFormValue => ({
  sku_code: `SKU-${crypto.randomUUID().replace(/-/g, '').slice(0, 12).toUpperCase()}`,
  name: '',
  specs: [],
  fulfillment_type: 'logistics',
  shipping_template_id: null,
  weight_grams: null,
  free_shipping: false,
  low_stock_threshold: 10,
  limit_per_order: null,
  limit_per_day: null,
  limit_campaign: null,
  limit_lifetime: null,
  status: 'active',
  card_key_enabled: false,
  card_key_copy_template: null,
  card_key_delivery_note: null,
  purchase_options: { cash: emptyOption(true), points: emptyOption(), cash_points: emptyOption() },
})
const emptyValues = (): ProductEditorValues => ({
  product_type: 'retail', name: '', subtitle: '', category_id: '', description: '', gallery_images: [], skus: [emptySku()],
})

function toFormValues(product: ManagedProduct): ProductEditorValues {
  return {
    product_type: product.product_type,
    name: product.name,
    subtitle: product.subtitle ?? '',
    category_id: product.category?.id ?? '',
    description: product.description,
    gallery_images: product.gallery_images.map((image) => ({ ...image, alt: image.alt ?? '' })),
    skus: product.skus.map((sku) => {
      const options: Record<ProductPurchaseMode, PurchaseOptionFormValue> = {
        cash: emptyOption(), points: emptyOption(), cash_points: emptyOption(),
      }
      sku.purchase_options.forEach((option) => {
        options[option.purchase_mode] = {
          enabled: option.enabled,
          cash_yuan: option.cash_amount / 100,
          points: option.points,
          starts_at: option.starts_at,
          ends_at: option.ends_at,
          persisted: true,
        }
      })
      return {
        original_id: sku.id,
        sku_code: sku.sku_code,
        name: sku.name,
        specs: Object.entries(sku.specs).map(([key, value]) => ({ key, value })),
        image_file_public_id: sku.image_file_id,
        fulfillment_type: sku.fulfillment_type,
        shipping_template_id: sku.shipping_template_id,
        weight_grams: sku.weight_grams,
        free_shipping: sku.free_shipping,
        low_stock_threshold: sku.low_stock_threshold,
        limit_per_order: sku.purchase_limits.per_order,
        limit_per_day: sku.purchase_limits.per_day,
        limit_campaign: sku.purchase_limits.campaign,
        limit_lifetime: sku.purchase_limits.lifetime,
        status: sku.status,
        stock: sku.stock,
        card_key_enabled: Boolean(sku.card_key_enabled),
        card_key_copy_template: sku.card_key_copy_template ?? null,
        card_key_delivery_note: sku.card_key_delivery_note ?? null,
        purchase_options: options,
      }
    }),
  }
}

function toPayload(values: ProductEditorValues): ManagedProductInput {
  const skus: ManagedProductSkuInput[] = values.skus.map((sku, index) => {
    const specs: Record<string, string> = {}
    sku.specs.forEach((spec) => {
      const key = spec.key.trim()
      const value = spec.value.trim()
      if (!key && !value) return
      if (!key || !value) throw new Error(`第 ${index + 1} 个 SKU 的规格属性需要同时填写属性名和属性值。`)
      if (specs[key] !== undefined) throw new Error(`第 ${index + 1} 个 SKU 的规格属性“${key}”重复。`)
      specs[key] = value
    })
    if (sku.status === 'active' && !purchaseModes.some(({ mode }) => sku.purchase_options[mode].enabled)) {
      throw new Error(`第 ${index + 1} 个启用 SKU 至少需要一种已启用购买方式。`)
    }
    if (values.product_type === 'dealer' && sku.status === 'active' && !sku.purchase_options.cash.enabled) {
      throw new Error(`经销商商品的第 ${index + 1} 个启用 SKU 必须启用纯现金购买方式。`)
    }
    const purchaseOptions = purchaseModes.filter(({ mode }) => {
      const option = sku.purchase_options[mode]
      return option.enabled || option.persisted
    }).map(({ mode }) => {
      const option = sku.purchase_options[mode]
      return {
        purchase_mode: mode,
        cash_amount: Math.round((option.cash_yuan ?? 0) * 100),
        points: option.points ?? 0,
        enabled: option.enabled,
        starts_at: option.starts_at ?? null,
        ends_at: option.ends_at ?? null,
      }
    })
    if (!purchaseOptions.length) throw new Error(`第 ${index + 1} 个 SKU 至少需要配置一种购买方式。`)
    return {
      sku_code: sku.sku_code.trim(),
      name: sku.name.trim(),
      specs,
      image_file_public_id: sku.image_file_public_id ?? null,
      fulfillment_type: sku.fulfillment_type,
      shipping_template_id: sku.fulfillment_type === 'logistics' ? sku.shipping_template_id ?? null : null,
      weight_grams: sku.weight_grams ?? null,
      free_shipping: sku.free_shipping,
      low_stock_threshold: sku.low_stock_threshold ?? null,
      limit_per_order: sku.limit_per_order ?? null,
      limit_per_day: sku.limit_per_day ?? null,
      limit_campaign: sku.limit_campaign ?? null,
      limit_lifetime: sku.limit_lifetime ?? null,
      status: sku.status,
      sort_order: index,
      purchase_options: purchaseOptions,
      card_key_enabled: sku.fulfillment_type === 'virtual_delivery' && Boolean(sku.card_key_enabled),
      card_key_copy_template: sku.card_key_copy_template?.trim() || null,
      card_key_delivery_note: sku.card_key_delivery_note?.trim() || null,
    }
  })
  const galleryImages = values.gallery_images.map((image, sort_order) => ({
    asset_id: image.asset_id, url: image.url, alt: image.alt || null, sort_order,
  }))
  return {
    category_id: values.category_id,
    name: values.name.trim(),
    subtitle: values.subtitle?.trim() || null,
    product_type: values.product_type,
    description: values.description,
    cover_file_id: galleryImages[0]?.asset_id ?? null,
    gallery_images: galleryImages,
    skus,
  }
}

function categoryTree(items: ManagedProductCategory[]): CategoryTreeNode[] {
  const nodes = new Map<string, CategoryTreeNode>()
  items.forEach((item) => nodes.set(item.id, {
    title: `${item.name}${item.status === 'inactive' ? '（已停用）' : ''}`,
    value: item.id,
    disabled: item.status !== 'active',
    children: [],
  }))
  const roots: CategoryTreeNode[] = []
  items.forEach((item) => {
    const node = nodes.get(item.id)
    if (!node) return
    const parent = item.parent_id ? nodes.get(item.parent_id) : null
    if (parent) parent.children.push(node)
    else roots.push(node)
  })
  return roots
}

function richTextPresent(html: string): boolean {
  const text = html.replace(/<[^>]*>/g, '').replace(/&nbsp;/g, ' ').trim()
  return Boolean(text || /<img\b/i.test(html))
}

export function ProductEditorPage() {
  const [form] = Form.useForm<ProductEditorValues>()
  const [messageApi, contextHolder] = message.useMessage()
  const productId = useMemo(() => {
    const query = window.location.hash.replace(/^#/, '').split('?')[1] ?? ''
    return new URLSearchParams(query).get('id') ?? ''
  }, [])
  const [product, setProduct] = useState<ManagedProduct | null>(null)
  const [categories, setCategories] = useState<ManagedProductCategory[]>([])
  const [templates, setTemplates] = useState<ManagedShippingTemplate[]>([])
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState('')
  const [conflict, setConflict] = useState(false)
  const savingRef = useRef(false)
  const productType = Form.useWatch('product_type', form) ?? 'retail'
  const watchedSkus = Form.useWatch('skus', form) ?? []
  const gallery = Form.useWatch('gallery_images', form) ?? []
  const categoryNodes = useMemo(() => categoryTree(categories), [categories])

  const applyProduct = useCallback((detail: ManagedProduct) => {
    setProduct(detail)
    form.setFieldsValue(toFormValues(detail))
  }, [form])

  const load = useCallback(async () => {
    setLoading(true)
    setError('')
    setConflict(false)
    try {
      const [categoryResult, templateResult] = await Promise.all([listProductCategories(), listShippingTemplates()])
      setCategories(categoryResult.items)
      setTemplates(templateResult.items)
      if (productId) applyProduct(await getManagedProduct(productId))
      else {
        setProduct(null)
        form.setFieldsValue(emptyValues())
      }
    } catch (cause) {
      setError(cause instanceof ApiError ? cause.message : '商品资料加载失败，请稍后重试。')
    } finally {
      setLoading(false)
    }
  }, [applyProduct, form, productId])

  useEffect(() => { void load() }, [load])

  const save = async (values: ProductEditorValues) => {
    if (savingRef.current) return
    savingRef.current = true
    setSaving(true)
    setError('')
    setConflict(false)
    try {
      const payload = toPayload(values)
      if (product) await updateManagedProduct(product.id, { ...payload, version: product.version })
      else await createManagedProduct(payload)
      messageApi.success(product ? '商品资料已保存。' : '商品草稿已创建，请补货后再上架。')
      navigate('/mall/products')
    } catch (cause) {
      if (cause instanceof ApiError) {
        setConflict(Boolean(cause.validationErrors.version))
        setError(cause.message)
      } else setError(cause instanceof Error ? cause.message : '商品保存失败，请检查填写内容。')
    } finally {
      savingRef.current = false
      setSaving(false)
    }
  }

  const totalStock = watchedSkus.reduce((sum, sku) => sum + (sku?.stock ?? 0), 0)
  const activeSkus = watchedSkus.filter((sku) => sku?.status === 'active').length

  /** 关闭卡密自动发放会让该 SKU 待售卡密全部作废，先二次确认再写入表单值。 */
  const toggleCardKeyEnabled = (index: number, checked: boolean) => {
    if (checked) {
      form.setFieldValue(['skus', index, 'card_key_enabled'], true)
      return
    }
    const skuName = watchedSkus[index]?.name?.trim()
    Modal.confirm({
      title: `关闭${skuName ? `「${skuName}」的` : '该 SKU 的'}卡密自动发放？`,
      content: '关闭后该 SKU 的待售卡密将全部作废、不可恢复，已售出卡密不受影响；重新开售需要重新导入卡密。',
      okText: '确认关闭',
      okButtonProps: { danger: true },
      cancelText: '取消',
      onOk: () => form.setFieldValue(['skus', index, 'card_key_enabled'], false),
    })
  }
  const saveButton = <Button type="primary" loading={saving} onClick={() => form.submit()}>{product ? '保存修改' : '保存草稿'}</Button>

  return (
    <div className="xq-page">
      {contextHolder}
      <PageHead
        title={productId ? '编辑平台商品' : '新增平台商品'}
        extra={<Space wrap>
          {product ? <Pill tone={product.status === 'on_sale' ? 'green' : product.status === 'draft' ? 'blue' : 'gray'}>{statusLabels[product.status]}</Pill> : null}
          <Button icon={<ArrowLeftOutlined />} onClick={() => navigate('/mall/products')}>返回列表</Button>
          {saveButton}
        </Space>}
      />
      <Alert
        type="info"
        showIcon
        style={{ marginBottom: 16 }}
        message="保存只更新商品资料，不会自动上架或直接调整库存。新增 SKU 初始库存为 0；已有 SKU 只会停用，不会物理删除。"
      />
      {error ? <Alert
        type="error"
        showIcon
        closable
        style={{ marginBottom: 16 }}
        message={error}
        action={conflict ? <Button size="small" onClick={() => { void load() }}>重新加载最新资料</Button> : undefined}
        onClose={() => setError('')}
      /> : null}
      <Spin spinning={loading}>
        <Form<ProductEditorValues>
          form={form}
          layout="vertical"
          initialValues={emptyValues()}
          onFinish={(values) => { void save(values) }}
          scrollToFirstError
          disabled={saving}
        >
          <Row gutter={[16, 16]} align="top">
            <Col xs={24} xxl={18}>
              <Space direction="vertical" size={16} style={{ width: '100%' }}>
                <Card title="基础信息" extra={<Typography.Text type="secondary">用于商城列表、详情和订单展示</Typography.Text>}>
                  <Form.Item name="product_type" label="商品类型" extra={product?.status === 'on_sale' ? '上架商品不能直接变更商品类型，请先下架。' : undefined}>
                    <Radio.Group disabled={product?.status === 'on_sale'}>
                      <Radio.Button value="retail">普通商品</Radio.Button>
                      <Radio.Button value="dealer">经销商商品</Radio.Button>
                    </Radio.Group>
                  </Form.Item>
                  <Row gutter={16}>
                    <Col xs={24} md={12}>
                      <Form.Item name="name" label="商品名称" rules={[{ required: true, whitespace: true, message: '请输入商品名称' }, { max: 160, message: '商品名称不能超过 160 字' }]}>
                        <Input maxLength={160} showCount placeholder="例如：校圈定制帆布包" />
                      </Form.Item>
                    </Col>
                    <Col xs={24} md={12}>
                      <Form.Item name="category_id" label="商品分类" rules={[{ required: true, message: '请选择商品分类' }]}>
                        <TreeSelect
                          treeData={categoryNodes}
                          placeholder="选择已启用分类"
                          showSearch
                          allowClear
                          treeNodeFilterProp="title"
                          treeDefaultExpandAll
                          styles={{ popup: { root: { maxHeight: 360, overflow: 'auto' } } }}
                        />
                      </Form.Item>
                    </Col>
                  </Row>
                  <Form.Item name="subtitle" label="副标题" rules={[{ max: 255, message: '副标题不能超过 255 字' }]}>
                    <Input maxLength={255} placeholder="一句话说明商品核心卖点，可留空" />
                  </Form.Item>
                </Card>

                <Card title="商品图片与详情" extra={<Typography.Text type="secondary">首张自动作为主图，最多 9 张</Typography.Text>}>
                  <Form.Item name="gallery_images" label="商品图集" rules={[{ validator: async (_, images: GalleryImageValue[]) => {
                    if (!images?.length) throw new Error('请至少添加一张商品图片')
                  } }]}>
                    <MediaGalleryInput max={9} primaryLabel="商品主图" />
                  </Form.Item>
                  <Form.Item name="description" label="商品详情" rules={[{ validator: async (_, html: string) => {
                    if (!richTextPresent(html || '')) throw new Error('请填写有效的商品图文详情')
                  } }]}>
                    <RichTextEditor minHeight={280} placeholder="介绍商品卖点、材质、尺寸、使用说明和售后注意事项…" />
                  </Form.Item>
                </Card>

                <Card title="规格与价格" extra={<Typography.Text type="secondary">每个 SKU 独立设置购买方式、履约与限购</Typography.Text>}>
                  <Form.List name="skus" rules={[{ validator: async (_, skus: SkuFormValue[]) => {
                    if (!skus?.length) throw new Error('请至少保留一个 SKU')
                  } }]}>
                    {(fields, { add, remove }, { errors }) => (
                      <>
                        {fields.map(({ key, name, ...restField }, index) => {
                          const sku = watchedSkus[name] ?? emptySku()
                          const isExisting = Boolean(sku.original_id)
                          const isLogistics = sku.fulfillment_type === 'logistics'
                          const selectedTemplate = templates.find((template) => template.id === sku.shipping_template_id)
                          return (
                            <Card
                              key={key}
                              size="small"
                              style={{ marginBottom: 14, background: '#fbfdfb' }}
                              title={<Space wrap><span>SKU {String(index + 1).padStart(2, '0')}</span><Typography.Text type="secondary">{sku.sku_code}</Typography.Text><Pill tone={sku.status === 'active' ? 'green' : 'gray'}>{sku.status === 'active' ? '启用中' : '已停用'}</Pill></Space>}
                              extra={<Space>
                                {isExisting ? <Typography.Text type="secondary">可用库存 {sku.stock ?? 0}</Typography.Text> : <Typography.Text type="secondary">保存后库存为 0</Typography.Text>}
                                <Switch
                                  size="small"
                                  checked={sku.status === 'active'}
                                  checkedChildren="启用"
                                  unCheckedChildren="停用"
                                  onChange={(checked) => form.setFieldValue(['skus', name, 'status'], checked ? 'active' : 'inactive')}
                                />
                                {!isExisting ? <Button type="text" danger icon={<DeleteOutlined />} disabled={fields.length <= 1} onClick={() => remove(name)} aria-label="删除新规格" /> : null}
                              </Space>}
                            >
                              <Form.Item {...restField} name={[name, 'original_id']} hidden><Input /></Form.Item>
                              <Form.Item {...restField} name={[name, 'stock']} hidden><InputNumber /></Form.Item>
                              <Form.Item {...restField} name={[name, 'image_file_public_id']} hidden><Input /></Form.Item>
                              <Form.Item {...restField} name={[name, 'status']} hidden><Input /></Form.Item>
                              <Row gutter={16}>
                                <Col xs={24} md={12}>
                                  <Form.Item {...restField} name={[name, 'sku_code']} label="SKU 编码" extra={isExisting ? '已有规格编码不可修改，避免库存与订单关联错位。' : '建议使用全局唯一的商品编码。'} rules={[{ required: true, whitespace: true, message: '请输入 SKU 编码' }, { max: 80 }]}>
                                    <Input disabled={isExisting} maxLength={80} />
                                  </Form.Item>
                                </Col>
                                <Col xs={24} md={12}>
                                  <Form.Item {...restField} name={[name, 'name']} label="规格名称" rules={[{ required: true, whitespace: true, message: '请输入规格名称' }, { max: 160 }]}>
                                    <Input maxLength={160} placeholder="例如：米白色 / 标准款" />
                                  </Form.Item>
                                </Col>
                              </Row>
                              <Typography.Title level={5}>规格属性</Typography.Title>
                              <Form.List name={[name, 'specs']}>
                                {(specFields, { add: addSpec, remove: removeSpec }) => (
                                  <>
                                    {specFields.map(({ key: specKey, name: specName, ...specRest }) => (
                                      <Row key={specKey} gutter={8} align="middle">
                                        <Col flex="1"><Form.Item {...specRest} name={[specName, 'key']} rules={[{ max: 60 }]}><Input placeholder="属性名，如 颜色" /></Form.Item></Col>
                                        <Col flex="2"><Form.Item {...specRest} name={[specName, 'value']} rules={[{ max: 120 }]}><Input placeholder="属性值，如 米白色" /></Form.Item></Col>
                                        <Col><Form.Item><Button type="text" danger icon={<DeleteOutlined />} onClick={() => removeSpec(specName)} aria-label="删除规格属性" /></Form.Item></Col>
                                      </Row>
                                    ))}
                                    <Button type="dashed" size="small" icon={<PlusOutlined />} onClick={() => addSpec({ key: '', value: '' })}>添加属性</Button>
                                  </>
                                )}
                              </Form.List>

                              <Typography.Title level={5} style={{ marginTop: 22 }}>购买方式</Typography.Title>
                              {purchaseModes.map(({ mode, label }) => {
                                const option = sku.purchase_options?.[mode] ?? emptyOption()
                                const enabled = option.enabled
                                return (
                                  <Card key={mode} size="small" style={{ marginBottom: 8 }} styles={{ body: { padding: '10px 12px' } }}>
                                    <Row gutter={12} align="middle">
                                      <Col xs={12} md={4}><Form.Item {...restField} name={[name, 'purchase_options', mode, 'enabled']} valuePropName="checked" noStyle><Switch size="small" /></Form.Item><span style={{ marginLeft: 9, fontWeight: 600 }}>{label}</span></Col>
                                      <Col xs={12} md={10}>
                                        <Form.Item {...restField} name={[name, 'purchase_options', mode, 'cash_yuan']} style={{ marginBottom: 0 }} rules={[{ validator: async (_, value: number | null) => {
                                          if (enabled && mode !== 'points' && (!value || value <= 0)) throw new Error('请输入大于 0 的现金价格')
                                        } }]}>
                                          <InputNumber min={0} precision={2} addonBefore="¥" style={{ width: '100%' }} placeholder="现金售价（元）" disabled={!enabled || mode === 'points'} />
                                        </Form.Item>
                                      </Col>
                                      <Col xs={24} md={10}>
                                        <Form.Item {...restField} name={[name, 'purchase_options', mode, 'points']} style={{ marginBottom: 0 }} rules={[{ validator: async (_, value: number | null) => {
                                          if (enabled && mode !== 'cash' && (!value || value <= 0)) throw new Error('请输入大于 0 的积分数量')
                                        } }]}>
                                          <InputNumber min={0} precision={0} addonAfter="积分" style={{ width: '100%' }} placeholder="所需积分" disabled={!enabled || mode === 'cash'} />
                                        </Form.Item>
                                      </Col>
                                    </Row>
                                  </Card>
                                )
                              })}

                              <Typography.Title level={5} style={{ marginTop: 22 }}>履约与限购</Typography.Title>
                              <Row gutter={16}>
                                <Col xs={24} md={8}>
                                  <Form.Item {...restField} name={[name, 'fulfillment_type']} label="履约方式" rules={[{ required: true }]}>
                                    <Select options={[{ value: 'logistics', label: '物流配送' }, { value: 'no_logistics', label: '无需物流' }, { value: 'virtual_delivery', label: '虚拟交付' }]} onChange={() => form.setFieldValue(['skus', name, 'shipping_template_id'], null)} />
                                  </Form.Item>
                                </Col>
                                {isLogistics ? <Col xs={24} md={8}>
                                  <Form.Item {...restField} name={[name, 'shipping_template_id']} label="运费模板" rules={[{ required: true, message: '物流配送必须选择运费模板' }]}>
                                    <Select allowClear placeholder="选择运费模板" options={templates.map((template) => ({ value: template.id, label: `${template.name}${template.status !== 'active' ? '（已停用）' : ''}`, disabled: template.status !== 'active' && template.id !== sku.shipping_template_id }))} />
                                  </Form.Item>
                                </Col> : null}
                                {isLogistics ? <Col xs={24} md={8}>
                                  <Form.Item {...restField} name={[name, 'weight_grams']} label="重量（克）" rules={[{ validator: async (_, value: number | null) => {
                                    if (selectedTemplate?.charge_type === 'by_weight' && !value) throw new Error('按重量计费的 SKU 必须填写重量')
                                  } }]}>
                                    <InputNumber min={1} precision={0} addonAfter="g" style={{ width: '100%' }} placeholder="商品重量" />
                                  </Form.Item>
                                </Col> : null}
                                {sku.fulfillment_type === 'virtual_delivery' ? (
                                  <>
                                    <Col xs={24} md={8}>
                                      <Form.Item {...restField} name={[name, 'card_key_enabled']} hidden valuePropName="checked"><Switch /></Form.Item>
                                      <Form.Item label="卡密自动发放">
                                        <Switch checked={Boolean(sku.card_key_enabled)} onChange={(checked) => toggleCardKeyEnabled(name, checked)} />
                                      </Form.Item>
                                    </Col>
                                    <Col xs={24}>
                                      <Form.Item noStyle shouldUpdate={(prev, next) => prev.skus?.[name]?.card_key_enabled !== next.skus?.[name]?.card_key_enabled}>
                                        {({ getFieldValue }) => getFieldValue(['skus', name, 'card_key_enabled']) ? (
                                          <Row gutter={16}>
                                            <Col xs={24} md={12}>
                                              <Form.Item {...restField} name={[name, 'card_key_copy_template']} label="整条复制模板">
                                                <Input.TextArea rows={3} maxLength={500} placeholder={'账号：{账号}\n密码：{密码}\n到期：{到期时间}'} />
                                              </Form.Item>
                                            </Col>
                                            <Col xs={24} md={12}>
                                              <Form.Item {...restField} name={[name, 'card_key_delivery_note']} label="交付说明">
                                                <Input.TextArea rows={3} maxLength={500} placeholder="例如：付款后自动发放，不支持自助售后。" />
                                              </Form.Item>
                                            </Col>
                                            <Col xs={24}>
                                              <Typography.Text type="secondary" style={{ fontSize: 12 }}>
                                                开启后该 SKU 从卡密池自动发货；卡密字段与库存请在「卡密池管理」中导入和维护。
                                              </Typography.Text>
                                            </Col>
                                          </Row>
                                        ) : null}
                                      </Form.Item>
                                    </Col>
                                  </>
                                ) : null}
                                <Col xs={24} md={8}><Form.Item {...restField} name={[name, 'low_stock_threshold']} label="低库存预警"><InputNumber min={0} precision={0} style={{ width: '100%' }} placeholder="例如 10" /></Form.Item></Col>
                                <Col xs={24} md={8}><Form.Item {...restField} name={[name, 'limit_per_order']} label="每单限购"><InputNumber min={1} precision={0} style={{ width: '100%' }} placeholder="不限" /></Form.Item></Col>
                                <Col xs={24} md={8}><Form.Item {...restField} name={[name, 'limit_per_day']} label="每日限购"><InputNumber min={1} precision={0} style={{ width: '100%' }} placeholder="不限" /></Form.Item></Col>
                                <Col xs={24} md={8}><Form.Item {...restField} name={[name, 'limit_campaign']} label="活动限购"><InputNumber min={1} precision={0} style={{ width: '100%' }} placeholder="不限" /></Form.Item></Col>
                                <Col xs={24} md={8}><Form.Item {...restField} name={[name, 'limit_lifetime']} label="终身限购"><InputNumber min={1} precision={0} style={{ width: '100%' }} placeholder="不限" /></Form.Item></Col>
                              </Row>
                              <Form.Item {...restField} name={[name, 'free_shipping']} valuePropName="checked" noStyle><Switch size="small" /></Form.Item><span style={{ marginLeft: 9 }}>当前 SKU 免运费</span>
                            </Card>
                          )
                        })}
                        <Form.ErrorList errors={errors} />
                        <Button type="dashed" block icon={<PlusOutlined />} onClick={() => add(emptySku())}>添加新规格</Button>
                      </>
                    )}
                  </Form.List>
                </Card>
              </Space>
            </Col>

            <Col xs={24} xxl={6}>
              <Space direction="vertical" size={16} style={{ width: '100%', position: 'sticky', top: 76 }}>
                <Card title="商品摘要" size="small">
                  <Space direction="vertical" style={{ width: '100%' }}>
                    <div style={{ display: 'flex', justifyContent: 'space-between' }}><Typography.Text type="secondary">商品状态</Typography.Text><b>{product ? statusLabels[product.status] : '新草稿'}</b></div>
                    <div style={{ display: 'flex', justifyContent: 'space-between' }}><Typography.Text type="secondary">商品类型</Typography.Text><b>{productType === 'dealer' ? '经销商商品' : '普通商品'}</b></div>
                    <div style={{ display: 'flex', justifyContent: 'space-between' }}><Typography.Text type="secondary">SKU / 启用</Typography.Text><b>{watchedSkus.length} / {activeSkus}</b></div>
                    <div style={{ display: 'flex', justifyContent: 'space-between' }}><Typography.Text type="secondary">已有可用库存</Typography.Text><b>{totalStock} 件</b></div>
                    <div style={{ display: 'flex', justifyContent: 'space-between' }}><Typography.Text type="secondary">商品图片</Typography.Text><b>{gallery.length} / 9</b></div>
                    {product ? <div style={{ display: 'flex', justifyContent: 'space-between' }}><Typography.Text type="secondary">资料版本</Typography.Text><b>V{product.definition_version}</b></div> : null}
                  </Space>
                </Card>
                <Card title="保存前检查" size="small">
                  <Typography.Paragraph type="secondary" style={{ fontSize: 12, marginBottom: 0 }}>
                    请确认启用 SKU 均有有效购买方式；经销商 SKU 必须保留纯现金价；物流 SKU 必须绑定有效运费模板，按重量计费时还需填写重量。
                  </Typography.Paragraph>
                </Card>
                <Alert type="warning" showIcon message="保存后仍需单独上架" description="新 SKU 保存后请先在库存管理中补货，再回到商品列表执行上架。" />
                {saveButton}
                <Button block onClick={() => navigate('/mall/products')}>取消并返回</Button>
              </Space>
            </Col>
          </Row>
        </Form>
      </Spin>
    </div>
  )
}
