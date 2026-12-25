import { MaterialUploadContext } from './MaterialUploadContext'
import { useContext } from 'react'
import { CloudUploadOutlined, DeleteOutlined, DownloadOutlined, EyeOutlined, PlusOutlined, RobotOutlined } from '@ant-design/icons'
import { Alert, Button, Card, Form, Image, Input, Modal, Popconfirm, Progress, Select, Space, Table, Tag, Typography, Upload, message } from 'antd'
import { useCallback, useEffect, useState } from 'react'
import { TaskMaterialAnalysisModal } from './TaskMaterialAnalysisModal'
import { MaterialAiUsageButton } from './MaterialAiUsageButton'
import {
  ApiError, createTaskMaterialBatch, deleteTaskMaterialSet, downloadTaskMaterialBatch, getTaskMaterialBatch,
  listTaskMaterialBatches, replaceTaskMaterialAsset, uploadTaskMaterialSets,
  type TaskMaterialBatch, type TaskMaterialSetRow, type TaskMaterialSlot,
} from '../../api/admin'

interface Props { canManage: boolean; onChanged?: () => void }
interface CreateForm { name: string; release_policy: string; slot_definitions: TaskMaterialSlot[] }

const releasePolicyMeta: Record<string, { label: string; color: string; hint: string }> = {
  usage_based: { label: '按使用情况', color: 'processing', hint: '用户未查看、未提交则回收可再次发放；看过或提交过则作废。' },
  always_release: { label: '按使用情况（旧配置）', color: 'blue', hint: '仅未查看且未提交的素材可回收。' },
  always_void: { label: '一律作废', color: 'warning', hint: '只要发出过就作废，图片不会重复发给其他人。' },
}

const setStatusMeta: Record<string, { label: string; color: string }> = {
  available: { label: '待分配', color: 'default' }, allocated: { label: '已分配', color: 'processing' },
  used: { label: '已使用', color: 'success' }, void: { label: '已作废', color: 'error' }, invalid: { label: '无效组', color: 'warning' },
}

function fileListToFiles(fileList: Array<{ originFileObj?: File }>): File[] {
  return fileList.map((item) => item.originFileObj).filter((file): file is File => Boolean(file))
}

function FilePreview({file}: {file: File}) {
  const [url, setUrl] = useState('')
  useEffect(() => {
    const objectUrl = URL.createObjectURL(file)
    setUrl(objectUrl)
    return () => URL.revokeObjectURL(objectUrl)
  }, [file])
  return <Space>{url && <Image width={44} height={44} style={{objectFit:'cover',borderRadius:6}} src={url} alt={file.name}/>}{file.name}</Space>
}

export function TaskMaterialBatchPanel({ canManage, onChanged }: Props) {
  const [items, setItems] = useState<TaskMaterialBatch[]>([])
  const [preview, setPreview] = useState<TaskMaterialBatch | null>(null)
  const [createOpen, setCreateOpen] = useState(false)
  const [analysisOpen, setAnalysisOpen] = useState(false)
  const UploadSurface = useContext(MaterialUploadContext)
  const [uploadTarget, setUploadTarget] = useState<TaskMaterialBatch | null>(null)
  const [uploadFiles, setUploadFiles] = useState<Record<string, Array<{ originFileObj?: File }>>>({})
  const [loading, setLoading] = useState(false)
  const [form] = Form.useForm<CreateForm>()
  const [messageApi, contextHolder] = message.useMessage()

  const load = useCallback(async () => {
    setLoading(true)
    try { setItems((await listTaskMaterialBatches()).items) } catch (cause) { messageApi.error(cause instanceof ApiError ? cause.message : '素材包加载失败。') }
    finally { setLoading(false) }
  }, [messageApi])
  useEffect(() => { void load() }, [load])

  const create = async (values: CreateForm) => {
    setLoading(true)
    try {
      await createTaskMaterialBatch({ name: values.name, slot_definitions: values.slot_definitions, release_policy: values.release_policy })
      setCreateOpen(false); form.resetFields(); await load(); onChanged?.()
      messageApi.success('素材包已创建，接下来按槽位上传统一数量的图片。')
    } catch (cause) { messageApi.error(cause instanceof ApiError ? cause.message : '素材包创建失败。') }
    finally { setLoading(false) }
  }

  const inspect = async (item: TaskMaterialBatch) => {
    try { setPreview(await getTaskMaterialBatch(item.id)) } catch (cause) { messageApi.error(cause instanceof ApiError ? cause.message : '素材组预览加载失败。') }
  }

  const openUpload = (item: TaskMaterialBatch) => { setUploadTarget(item); setUploadFiles({}) }

  const pairing = (uploadTarget?.slot_definitions ?? []).map(slot => ({
    ...slot, files: fileListToFiles(uploadFiles[slot.key] ?? []),
  }))
  const pairCount = Math.max(0, ...pairing.map(slot => slot.files.length))
  const filledSlots = pairing.reduce((total, slot) => total + slot.files.length, 0)
  const slotCapacity = pairCount * pairing.length
  const complete = pairCount > 0 && pairing.every(slot => slot.files.length === pairCount)
  const submitUpload = async () => {
    if (!uploadTarget) return
    const groups = uploadTarget.slot_definitions.map((slot) => ({ slot, files: fileListToFiles(uploadFiles[slot.key] ?? []) }))
    if (groups.some((group) => group.files.length === 0)) return messageApi.error('每个槽位都需要选择图片，否则无法配对成组。')
    if (new Set(groups.map((group) => group.files.length)).size !== 1) return messageApi.error('各槽位图片数量必须一致，否则无法配对成组。')
    setLoading(true)
    try {
      const payload: Record<string, File[]> = {}
      groups.forEach((group) => { payload[group.slot.key] = group.files })
      const result = await uploadTaskMaterialSets(uploadTarget.id, payload)
      setUploadTarget(null); setUploadFiles({}); setItems((current) => current.map((item) => item.id === result.id ? result : item)); await load(); onChanged?.()
      messageApi.success(`已配对生成 ${result.set_count} 组素材，每组图片互不相同。`)
    } catch (cause) { messageApi.error(cause instanceof ApiError ? cause.message : '素材上传失败。') }
    finally { setLoading(false) }
  }

  const refreshPreview = async (batchId: string) => {
    const fresh = await getTaskMaterialBatch(batchId)
    setPreview(fresh)
    await load()
  }

  const removeSet = async (set: TaskMaterialSetRow) => {
    if (!preview) return
    try { await deleteTaskMaterialSet(preview.id, set.id); await refreshPreview(preview.id); messageApi.success('素材组已删除。') }
    catch (cause) { messageApi.error(cause instanceof ApiError ? cause.message : '素材组删除失败。') }
  }

  const replaceAsset = async (set: TaskMaterialSetRow, slotKey: string, file: File) => {
    if (!preview) return false
    try { await replaceTaskMaterialAsset(preview.id, set.id, slotKey, file); await refreshPreview(preview.id); messageApi.success('图片已替换。') }
    catch (cause) { messageApi.error(cause instanceof ApiError ? cause.message : '图片替换失败。') }
    return false
  }

  const download = async (item: TaskMaterialBatch) => {
    try { const blob = await downloadTaskMaterialBatch(item.id); const url = URL.createObjectURL(blob); const link = document.createElement('a'); link.href = url; link.download = `${item.name}-分配结果.csv`; link.click(); URL.revokeObjectURL(url) }
    catch (cause) { messageApi.error(cause instanceof ApiError ? cause.message : '分配结果导出失败。') }
  }

  return <Card bordered={false} style={{ marginTop: 16 }} title="任务素材组（一对一分发）" extra={canManage && <Space>
    <Button icon={<RobotOutlined />} onClick={() => setAnalysisOpen(true)}>素材包分析</Button>
    <MaterialAiUsageButton />
    <Button icon={<PlusOutlined />} onClick={() => { form.setFieldsValue({ release_policy: 'usage_based', slot_definitions: [{ key: 'storefront', label: '门头图' }, { key: 'menu', label: '菜单图' }, { key: 'cashier', label: '收银图' }] }); setCreateOpen(true) }}>新建素材包</Button>
  </Space>}>
    {contextHolder}
    <Alert showIcon type="info" message="按槽位分栏上传图片，各栏数量一致时按选择顺序配对成组：第 1 组拿每栏第 1 张，第 2 组拿每栏第 2 张。发布任务时锁定快照，领取时每份一组、全批次不重复；组数必须不少于奖励总名额。" style={{ marginBottom: 16 }} />
    <Table rowKey="id" loading={loading} dataSource={items} pagination={false} locale={{ emptyText: '暂无素材包' }} columns={[
      { title: '素材包', render: (_: unknown, item: TaskMaterialBatch) => <Space direction="vertical" size={0}><strong>{item.name}</strong><Typography.Text type="secondary">{item.slot_definitions.map((slot) => slot.label).join(' + ')}</Typography.Text></Space> },
      { title: '组数', render: (_: unknown, item: TaskMaterialBatch) => `${item.valid_set_count} 组 / 每组 ${item.slot_definitions.length} 张` },
      { title: '分配', render: (_: unknown, item: TaskMaterialBatch) => `${item.available_count} 待分配 / ${item.allocated_count} 已分配 / ${item.used_count} 已用 / ${item.void_count} 作废` },
      { title: '释放策略', render: (_: unknown, item: TaskMaterialBatch) => { const meta = releasePolicyMeta[item.release_policy] ?? releasePolicyMeta.usage_based; return <Space direction="vertical" size={0}><Tag color={meta.color}>{meta.label}</Tag><Typography.Text type="secondary" style={{ fontSize: 12 }}>{meta.hint}</Typography.Text></Space> } },
      { title: '状态', dataIndex: 'status', render: (value: string) => value === 'locked' ? <Tag color="processing">已随任务锁定</Tag> : <Tag color="success">可编辑</Tag> },
      { title: '操作', render: (_: unknown, item: TaskMaterialBatch) => <Space>
        <Button icon={<EyeOutlined />} onClick={() => void inspect(item)}>预览</Button>
        {canManage && item.status === 'ready' && <Button icon={<CloudUploadOutlined />} onClick={() => openUpload(item)}>上传素材</Button>}
        <Button icon={<DownloadOutlined />} onClick={() => void download(item)}>导出</Button>
      </Space> },
    ]} />

    <TaskMaterialAnalysisModal
      open={analysisOpen} canManage={canManage} onClose={() => setAnalysisOpen(false)}
      onApplied={() => { void load(); onChanged?.() }}
    />

    <Modal title="新建任务素材包" open={createOpen} onCancel={() => setCreateOpen(false)} onOk={() => form.submit()} okText="创建" confirmLoading={loading} width={640} destroyOnHidden>
      <Form form={form} layout="vertical" onFinish={create}>
        <Form.Item name="name" label="素材包名称" rules={[{ required: true, message: '请填写素材包名称' }]}><Input maxLength={120} placeholder="如：蜜雪冰城 40 店素材" /></Form.Item>
        <Form.Item label="槽位定义" required extra="每个槽位代表接单人需要提交的一组图片中的一个位置，例如门头图 / 菜单图 / 收银图。发布后不可修改。">
          <Form.List name="slot_definitions">
            {(fields, { add, remove }) => <Space direction="vertical" style={{ width: '100%' }}>
              {fields.map((field, index) => <Space key={field.key} align="baseline">
                <Form.Item {...field} name={[field.name, 'label']} rules={[{ required: true, message: '请填写槽位名称' }]} noStyle><Input maxLength={20} placeholder={`槽位 ${index + 1} 名称`} style={{ width: 160 }} /></Form.Item>
                <Form.Item {...field} name={[field.name, 'key']} rules={[{ required: true, pattern: /^[a-z][a-z0-9_]{0,39}$/, message: '小写字母开头，可含数字和下划线' }]} noStyle><Input maxLength={40} placeholder="标识，如 storefront" style={{ width: 180 }} /></Form.Item>
                {fields.length > 1 && <Button type="text" danger icon={<DeleteOutlined />} onClick={() => remove(field.name)} />}
              </Space>)}
              {fields.length < 9 && <Button type="dashed" block icon={<PlusOutlined />} onClick={() => add({ key: '', label: '' })}>增加槽位</Button>}
            </Space>}
          </Form.List>
        </Form.Item>
        <Form.Item name="release_policy" label="未完成时素材如何处理" required extra="任务发布时还可以单独覆盖该策略。">
          <Select options={Object.entries(releasePolicyMeta).filter(([value]) => value !== 'always_release').map(([value, meta]) => ({ value, label: `${meta.label}：${meta.hint}` }))} />
        </Form.Item>
      </Form>
    </Modal>

    <UploadSurface title={uploadTarget ? `上传素材 · ${uploadTarget.name}` : '上传素材'} open={uploadTarget !== null} onCancel={() => setUploadTarget(null)} onOk={() => void submitUpload()} okButtonProps={{ disabled: !complete }} okText="配对并生成素材组" confirmLoading={loading} width={760} destroyOnHidden>
      {UploadSurface === Modal ? <Alert showIcon type="warning" message="每个槽位选择的图片数量必须一致；数量不一致会直接拒绝，避免出现半组素材。同一张图片不能重复使用。" style={{ marginBottom: 16 }} /> : (
        <div className="nx-pair-progress">
          <div><b>批量导入素材</b><p>按下方类别选择图片，按顺序配对。每类数量须一致，图片不可重复。</p></div>
          <div>
            <b>已选 {filledSlots} 张　/　预计 {pairCount} 组</b>
            <Progress percent={slotCapacity ? Math.round(100 * filledSlots / slotCapacity) : 0} showInfo={false} strokeColor="#00ae62" />
            <small>{complete ? '数量已对齐，提交后校验重复图片' : pairCount ? '还缺 ' + (slotCapacity - filledSlots) + ' 张' : '每份领取独立分配一组素材'}</small>
          </div>
        </div>
      )}
      <Space direction="vertical" style={{ width: '100%' }} size="large">
        {uploadTarget?.slot_definitions.map((slot) => <div key={slot.key}>
          <Typography.Text strong>{slot.label}</Typography.Text>
          <Typography.Text type="secondary" style={{ marginLeft: 8 }}>{fileListToFiles(uploadFiles[slot.key] ?? []).length} 张</Typography.Text>
          <Upload multiple accept="image/jpeg,image/png,image/webp" beforeUpload={() => false} fileList={(uploadFiles[slot.key] ?? []) as never} onChange={({ fileList }) => setUploadFiles((current) => ({ ...current, [slot.key]: fileList as Array<{ originFileObj?: File }> }))} listType={UploadSurface === Modal ? "picture" : "text"}>
            <Button icon={<CloudUploadOutlined />} block>选择{slot.label}</Button>
          </Upload>
        </div>)}
      </Space>
      {pairCount > 0 && <>
        <Alert style={{ marginTop: 16 }} type={complete ? 'success' : 'warning'}
          message={complete ? '预计生成 ' + pairCount + ' 组 · 每份领取分配一组' : '素材数量不齐，请补全缺少的图片'} />
        <Table<number> size="small" rowKey={i => String(i)} pagination={{ pageSize: 4, hideOnSinglePage: true }}
          dataSource={Array.from({ length: pairCount }, (_, i) => i)} scroll={{ x: true }}
          columns={[{ title: '组号', render: (_, i) => i + 1 }, ...pairing.map(slot => ({
            key: slot.key, title: slot.label, render: (_: unknown, i: number) => slot.files[i] ? (UploadSurface === Modal ? slot.files[i].name : <FilePreview file={slot.files[i]}/>) : <Typography.Text type="danger">缺图</Typography.Text>,
          })), ...(UploadSurface === Modal ? [] : [{
            key: 'pairing', title: '分组状态', render: (_: unknown, i: number) =>
              pairing.every(slot => slot.files[i]) ? <Tag color="green">待分配</Tag> : <Tag color="orange">待补齐</Tag>,
          }]) ]} />
      </>}
    </UploadSurface>

    <Modal title={preview ? `素材组预览 · ${preview.name}` : '素材组预览'} width={900} open={preview !== null} onCancel={() => setPreview(null)} footer={null} destroyOnHidden>
      {preview && <Alert showIcon type="info" style={{ marginBottom: 12 }} message={`共 ${preview.valid_set_count} 组，按上传顺序配对；每组内图片互不相同，不同组之间也不重复。`} />}
      <Table rowKey="id" dataSource={preview?.sets ?? []} pagination={false} scroll={{ x: true }} columns={[
        { title: '组号', dataIndex: 'set_no', width: 70 },
        ...(preview?.slot_definitions ?? []).map((slot) => ({
          title: slot.label,
          render: (_: unknown, row: TaskMaterialSetRow) => {
            const asset = row.slots.find((item) => item.slot_key === slot.key)
            if (!asset?.url) return <Tag color="warning">缺失</Tag>
            return <Space direction="vertical" size={4}>
              <Image src={asset.url} width={72} height={72} style={{ objectFit: 'cover', borderRadius: 6 }} />
              {canManage && preview?.status === 'ready' && <Upload showUploadList={false} accept="image/jpeg,image/png,image/webp" beforeUpload={(file) => replaceAsset(row, slot.key, file as File)}><Button size="small">替换</Button></Upload>}
            </Space>
          },
        })),
        { title: '状态', dataIndex: 'status', render: (value: string) => { const meta = setStatusMeta[value] ?? { label: value, color: 'default' }; return <Tag color={meta.color}>{meta.label}</Tag> } },
        { title: '操作', render: (_: unknown, row: TaskMaterialSetRow) => canManage && preview?.status === 'ready' && row.status === 'available'
          ? <Popconfirm title="删除该组素材？" onConfirm={() => void removeSet(row)}><Button size="small" danger>删除</Button></Popconfirm>
          : <Typography.Text type="secondary">已锁定</Typography.Text> },
      ]} />
    </Modal>
  </Card>
}
