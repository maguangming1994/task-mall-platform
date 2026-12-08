import { DownloadOutlined, InboxOutlined } from '@ant-design/icons'
import {
  Alert,
  Button,
  Checkbox,
  Divider,
  Dropdown,
  Form,
  Input,
  InputNumber,
  Modal,
  Radio,
  Select,
  Space,
  Tag,
  Typography,
  Upload,
} from 'antd'
import type { MessageInstance } from 'antd/es/message/interface'
import type { UploadFile } from 'antd/es/upload/interface'
import { useEffect, useMemo, useState } from 'react'
import {
  ApiError,
  batchAdminStoreProducts,
  downloadAdminStoreProductTemplate,
  importAdminStoreProducts,
  listAdminStores,
  type AdminStore,
  type AdminStoreProduct,
  type AdminStoreProductBatchPayload,
  type AdminStoreProductImportResult,
} from '../../api/admin'

const failText = (error: unknown, fallback: string) => error instanceof ApiError ? error.message : fallback

interface StoreOption {
  value: string
  label: string
}

export function StoreProductImportModal({
  open,
  onClose,
  onDone,
  messageApi,
  canManage,
}: {
  open: boolean
  onClose: () => void
  onDone: () => void
  messageApi: MessageInstance
  canManage: boolean
}) {
  const [stores, setStores] = useState<StoreOption[]>([])
  const [storeId, setStoreId] = useState<string | undefined>(undefined)
  const [file, setFile] = useState<File | null>(null)
  const [fileList, setFileList] = useState<UploadFile[]>([])
  const [publish, setPublish] = useState(true)
  const [busy, setBusy] = useState(false)
  const [downloading, setDownloading] = useState(false)
  const [result, setResult] = useState<AdminStoreProductImportResult | null>(null)

  useEffect(() => {
    if (!open) return
    let cancelled = false
    void listAdminStores({ status: 'active', page_size: 100 })
      .then((response) => {
        if (cancelled) return
        setStores(response.items.map((store: AdminStore) => ({ value: store.id, label: store.name })))
      })
      .catch((error) => messageApi.error(failText(error, '门店列表加载失败。')))
    return () => { cancelled = true }
  }, [messageApi, open])

  useEffect(() => {
    if (open) return
    setStoreId(undefined)
    setFile(null)
    setFileList([])
    setPublish(true)
    setResult(null)
  }, [open])

  const downloadTemplate = async (format: 'xlsx' | 'csv' = 'xlsx') => {
    setDownloading(true)
    try {
      const blob = await downloadAdminStoreProductTemplate(format)
      const url = URL.createObjectURL(blob)
      const anchor = document.createElement('a')
      anchor.href = url
      anchor.download = `门店商品导入模板.${format}`
      anchor.click()
      URL.revokeObjectURL(url)
    } catch (error) {
      messageApi.error(failText(error, '模板下载失败。'))
    } finally {
      setDownloading(false)
    }
  }

  const submit = async () => {
    if (!storeId) return messageApi.warning('请选择要导入商品的门店。')
    if (!file) return messageApi.warning('请选择填写好的表格文件（.xlsx 或 .csv）。')
    setBusy(true)
    try {
      const response = await importAdminStoreProducts(storeId, file, publish)
      setResult(response)
      if (response.created_count > 0 || response.updated_count > 0) {
        messageApi.success(`新增 ${response.created_count} 个、更新 ${response.updated_count} 个商品${response.failed_count ? `，失败 ${response.failed_count} 行` : ''}。`)
        onDone()
      } else {
        messageApi.warning('没有成功导入的商品，请根据错误提示调整表格。')
      }
    } catch (error) {
      messageApi.error(failText(error, '商品导入失败。'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <Modal
      open={open}
      title="表格导入门店商品"
      width={760}
      onCancel={onClose}
      destroyOnHidden
      footer={[
        <Dropdown
          key="template"
          menu={{
            items: [
              { key: 'xlsx', label: 'Excel 模板（.xlsx）' },
              { key: 'csv', label: 'CSV 模板（.csv）' },
            ],
            onClick: ({ key }) => void downloadTemplate(key as 'xlsx' | 'csv'),
          }}
        >
          <Button icon={<DownloadOutlined />} loading={downloading}>下载模板</Button>
        </Dropdown>,
        <Button key="cancel" onClick={onClose}>取消</Button>,
        <Button key="submit" type="primary" loading={busy} disabled={!canManage || !storeId || !file} onClick={() => void submit()}>开始导入</Button>,
      ]}
    >
      <Alert
        type="info"
        showIcon
        style={{ marginBottom: 16 }}
        message="模板列结构与美团/饿了么商品表一致"
        description="支持 .xlsx 与 .csv 两种表格格式。请使用“商品导入”工作表填写数据（CSV 模板仅含表头与示例行）；“填写示例”工作表给出每一列的示例，“填写说明”工作表说明规格、属性、加料的写法。单次最多 500 个商品。"
      />
      <Form layout="vertical">
        <Form.Item label="导入到门店" required>
          <Select
            showSearch
            optionFilterProp="label"
            placeholder="选择营业中的门店"
            value={storeId}
            onChange={setStoreId}
            options={stores}
            notFoundContent="暂无营业中的门店"
          />
        </Form.Item>
        <Form.Item label="商品表格（.xlsx / .csv）" required>
          <Upload.Dragger
            accept=".xlsx,.csv"
            maxCount={1}
            fileList={fileList}
            beforeUpload={(selected) => {
              setFile(selected)
              setFileList([selected])
              return false
            }}
            onRemove={() => {
              setFile(null)
              setFileList([])
            }}
          >
            <p className="ant-upload-drag-icon"><InboxOutlined /></p>
            <p className="ant-upload-text">点击或拖拽 .xlsx / .csv 文件到此处</p>
            <p className="ant-upload-hint">请先下载模板，按列填写后上传；支持 .xlsx 与 .csv，.xls 请先在 Excel 中另存为这两种格式。</p>
          </Upload.Dragger>
        </Form.Item>
        <Form.Item>
          <Checkbox checked={publish} onChange={(event) => setPublish(event.target.checked)}>导入后立即上架</Checkbox>
          <Typography.Text type="secondary" style={{ marginLeft: 12 }}>不勾选时商品保存为草稿，可在门店商品中继续完善。</Typography.Text>
        </Form.Item>
      </Form>

      {result && (
        <>
          <Divider plain>导入结果</Divider>
          <Space wrap style={{ marginBottom: 12 }}>
            <Tag color="success">新增 {result.created_count} 个</Tag>
            {result.updated_count > 0 && <Tag color="processing">更新 {result.updated_count} 个</Tag>}
            <Tag color={result.failed_count ? 'error' : 'default'}>失败 {result.failed_count} 行</Tag>
          </Space>
          {result.errors.length > 0 && (
            <Alert
              type="warning"
              showIcon
              message="以下行未导入，可修正后再次上传"
              description={(
                <div style={{ maxHeight: 200, overflow: 'auto', marginTop: 8 }}>
                  {result.errors.map((error) => (
                    <div key={`${error.row}-${error.message}`} style={{ fontSize: 12, lineHeight: '20px' }}>
                      第 {error.row} 行：{error.message}
                    </div>
                  ))}
                </div>
              )}
            />
          )}
        </>
      )}
    </Modal>
  )
}

interface OptionDraft {
  name: string
  cash_amount: number
}

const parseOptions = (text: string): OptionDraft[] => text
  .split(/\n/)
  .map((line) => line.trim())
  .filter(Boolean)
  .map((line) => {
    const matched = line.match(/^(.+?)\s*[|,，\t]\s*([\d.]+)\s*元?$/)
    const plain = line.match(/^(.+?)\s+([\d.]+)\s*元?$/)
    const match = matched ?? plain
    if (match) return { name: match[1].trim(), cash_amount: Math.round(Number(match[2]) * 100) }
    return { name: line, cash_amount: 0 }
  })
  .filter((option) => option.name !== '')

export function StoreProductBatchModal({
  open,
  onClose,
  onDone,
  messageApi,
  canManage,
  storeId,
  products,
}: {
  open: boolean
  onClose: () => void
  onDone: () => void
  messageApi: MessageInstance
  canManage: boolean
  storeId: string | null
  products: AdminStoreProduct[]
}) {
  const [operation, setOperation] = useState<AdminStoreProductBatchPayload['operation']>('add_toppings')
  const [groupName, setGroupName] = useState('加料')
  const [selection, setSelection] = useState<'single' | 'multi'>('multi')
  const [minSelect, setMinSelect] = useState(0)
  const [maxSelect, setMaxSelect] = useState(0)
  const [optionsText, setOptionsText] = useState('加珍珠|2\n加椰果|2\n加布丁|3')
  const [priceMode, setPriceMode] = useState<'set' | 'delta' | 'percent'>('delta')
  const [priceDirection, setPriceDirection] = useState<'increase' | 'decrease'>('increase')
  const [priceValue, setPriceValue] = useState<number | null>(2)
  const [busy, setBusy] = useState(false)

  useEffect(() => {
    if (!open) return
    setOperation('add_toppings')
    setGroupName('加料')
    setSelection('multi')
    setMinSelect(0)
    setMaxSelect(0)
    setOptionsText('加珍珠|2\n加椰果|2\n加布丁|3')
    setPriceMode('delta')
    setPriceDirection('increase')
    setPriceValue(2)
  }, [open])

  const options = useMemo(() => parseOptions(optionsText), [optionsText])
  const previewNames = products.slice(0, 3).map((product) => product.name).join('、')

  const changeOperation = (value: AdminStoreProductBatchPayload['operation']) => {
    setOperation(value)
    if (value === 'add_attributes') {
      setGroupName('属性')
      setSelection('single')
      setMinSelect(1)
      setMaxSelect(1)
      setOptionsText('不辣|0\n微辣|0\n中辣|0\n特辣|0')
    } else if (value === 'add_toppings') {
      setGroupName('加料')
      setSelection('multi')
      setMinSelect(0)
      setMaxSelect(0)
      setOptionsText('加珍珠|2\n加椰果|2\n加布丁|3')
    }
  }

  const submit = async () => {
    if (!storeId) return messageApi.warning('批量操作只支持同一门店的商品。')
    if (products.length === 0) return messageApi.warning('请先勾选商品。')
    let payload: AdminStoreProductBatchPayload
    if (operation === 'update_price') {
      if (priceValue === null || priceValue < 0) return messageApi.warning('请填写有效的改价数值。')
      if (priceMode === 'percent' && priceValue > 1000) return messageApi.warning('百分比调整不能超过 1000%。')
      payload = {
        operation,
        price_mode: priceMode,
        price_direction: priceDirection,
        price_value: priceMode === 'percent' ? Math.round(priceValue) : Math.round(priceValue * 100),
      }
    } else {
      if (!groupName.trim()) return messageApi.warning('请填写分组名称。')
      if (options.length === 0) return messageApi.warning('请至少填写一个选项，例如“加珍珠|2”。')
      payload = {
        operation,
        group: {
          name: groupName.trim(),
          selection,
          min: minSelect,
          max: maxSelect,
          options,
        },
      }
    }

    setBusy(true)
    try {
      const result = await batchAdminStoreProducts(storeId, products.map((product) => product.id), payload)
      messageApi.success(`已更新 ${result.updated_count} 个商品${result.updated_sku_count ? `，涉及 ${result.updated_sku_count} 个规格价格` : ''}。`)
      onDone()
      onClose()
    } catch (error) {
      messageApi.error(failText(error, '批量操作失败。'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <Modal
      open={open}
      title="批量修改商品"
      width={680}
      onCancel={onClose}
      onOk={() => void submit()}
      okText="执行批量操作"
      cancelText="取消"
      confirmLoading={busy}
      okButtonProps={{ disabled: !canManage || !storeId || products.length === 0 }}
      destroyOnHidden
    >
      <Alert
        type="info"
        showIcon
        style={{ marginBottom: 16 }}
        message={`已选择 ${products.length} 个商品${previewNames ? `：${previewNames}${products.length > 3 ? ' 等' : ''}` : ''}`}
        description={!storeId ? '所选商品不属于同一门店，请只勾选同一门店的商品。' : '加料/属性会按分组名称合并：同名分组覆盖，新分组追加。'}
      />
      <Form layout="vertical">
        <Form.Item label="操作类型">
          <Radio.Group value={operation} onChange={(event) => changeOperation(event.target.value)} optionType="button" buttonStyle="solid">
            <Radio.Button value="add_toppings">批量加小料</Radio.Button>
            <Radio.Button value="add_attributes">批量加属性</Radio.Button>
            <Radio.Button value="update_price">批量改价格</Radio.Button>
          </Radio.Group>
        </Form.Item>

        {operation !== 'update_price' ? (
          <>
            <Space size={12} align="start" style={{ width: '100%' }}>
              <Form.Item label="分组名称" required>
                <Input value={groupName} onChange={(event) => setGroupName(event.target.value)} style={{ width: 180 }} placeholder="例如：加料 / 辣度" />
              </Form.Item>
              <Form.Item label="选择方式">
                <Select
                  value={selection}
                  onChange={setSelection}
                  style={{ width: 140 }}
                  options={[{ value: 'single', label: '单选' }, { value: 'multi', label: '多选' }]}
                />
              </Form.Item>
              <Form.Item label="最少选择">
                <InputNumber min={0} max={20} value={minSelect} onChange={(value) => setMinSelect(value ?? 0)} />
              </Form.Item>
              <Form.Item label="最多选择" extra="0 表示不限">
                <InputNumber min={0} max={20} value={maxSelect} onChange={(value) => setMaxSelect(value ?? 0)} />
              </Form.Item>
            </Space>
            <Form.Item label="选项（每行一个，格式：名称|加价元）" required extra="例如：加珍珠|2；不加价可写：少冰|0">
              <Input.TextArea rows={5} value={optionsText} onChange={(event) => setOptionsText(event.target.value)} />
            </Form.Item>
            <Space wrap>
              {options.map((option) => (
                <Tag key={option.name}>{option.name}{option.cash_amount > 0 ? ` +¥${(option.cash_amount / 100).toFixed(2)}` : ''}</Tag>
              ))}
            </Space>
          </>
        ) : (
          <>
            <Space size={12} align="start" style={{ width: '100%' }}>
              <Form.Item label="改价方式">
                <Select
                  value={priceMode}
                  onChange={setPriceMode}
                  style={{ width: 150 }}
                  options={[
                    { value: 'set', label: '统一设为' },
                    { value: 'delta', label: '固定加减' },
                    { value: 'percent', label: '按百分比' },
                  ]}
                />
              </Form.Item>
              {priceMode !== 'set' && (
                <Form.Item label="方向">
                  <Select
                    value={priceDirection}
                    onChange={setPriceDirection}
                    style={{ width: 120 }}
                    options={[{ value: 'increase', label: '上调' }, { value: 'decrease', label: '下调' }]}
                  />
                </Form.Item>
              )}
              <Form.Item label={priceMode === 'percent' ? '调整比例（%）' : '金额（元）'} required>
                <InputNumber
                  min={0}
                  max={priceMode === 'percent' ? 1000 : 100000}
                  precision={priceMode === 'percent' ? 0 : 2}
                  value={priceValue}
                  onChange={setPriceValue}
                  style={{ width: 160 }}
                  addonAfter={priceMode === 'percent' ? '%' : '元'}
                />
              </Form.Item>
            </Space>
            <Alert
              type="warning"
              showIcon
              message="改价会应用到所选商品的每一个规格，最低价格为 0.01 元。"
              description={priceMode === 'set' ? '“统一设为”会让所有规格使用同一个价格。' : '固定加减和按百分比会在每个规格现价基础上计算。'}
            />
          </>
        )}
      </Form>
    </Modal>
  )
}
