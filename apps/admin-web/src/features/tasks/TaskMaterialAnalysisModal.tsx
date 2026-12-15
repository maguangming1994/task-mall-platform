import { RobotOutlined } from '@ant-design/icons'
import { Alert, Button, Form, Image, Input, Modal, Progress, Radio, Select, Space, Table, Tag, Typography, Upload, message } from 'antd'
import { useEffect, useState } from 'react'
import {
  ApiError, applyTaskMaterialAnalysis, classifyTaskMaterialAnalysis, createTaskMaterialAnalysis,
  updateTaskMaterialAnalysisImage,
  type TaskMaterialAnalysisJob, type TaskMaterialBatch,
} from '../../api/admin'

interface Props { open: boolean; canManage: boolean; onClose: () => void; onApplied: (batch: TaskMaterialBatch) => void }
interface CreateForm {
  mode: 'upload' | 'zip' | 'netdisk'
  name: string
  source_url?: string
  extract_code?: string
  files?: Array<{ originFileObj?: File }>
  file?: Array<{ originFileObj?: File }>
}
interface SlotDraft { label: string; source_label: string; keep: boolean; count: number; surplus: number; average: number | null }
interface ApplyForm { name: string; release_policy: 'usage_based' | 'always_release' | 'always_void' }

/**
 * 素材包分析：一次导入一批图（上传 / ZIP / 阿里云盘链接），先由 AI 逐图打标，
 * 再由管理员确认槽位后配对成组写入任务素材包。
 */
export function TaskMaterialAnalysisModal({ open, canManage, onClose, onApplied }: Props) {
  const [job, setJob] = useState<TaskMaterialAnalysisJob | null>(null)
  const [drafts, setDrafts] = useState<SlotDraft[]>([])
  const [submitting, setSubmitting] = useState(false)
  const [classifying, setClassifying] = useState(false)
  const [form] = Form.useForm<CreateForm>()
  const [applyForm] = Form.useForm<ApplyForm>()
  const [messageApi, contextHolder] = message.useMessage()

  useEffect(() => {
    if (!open) { setJob(null); setDrafts([]); form.resetFields(); applyForm.resetFields() }
  }, [open, form, applyForm])

  // 分类完成后，把 AI 建议的槽位转成可编辑草稿。
  useEffect(() => {
    if (!job || job.unclassified_count > 0) return
    setDrafts((current) => job.suggested_slots.map((slot) => {
      const existing = current.find((item) => item.source_label === slot.label)
      return {
        label: existing?.label ?? slot.label,
        source_label: slot.label,
        keep: existing?.keep ?? true,
        count: slot.count,
        surplus: slot.surplus,
        average: slot.average_confidence,
      }
    }))
  }, [job?.id, job?.unclassified_count, job])

  useEffect(() => {
    if (job && !applyForm.getFieldValue('name')) applyForm.setFieldsValue({ name: `${job.name}素材包`, release_policy: job.release_policy as ApplyForm['release_policy'] })
  }, [job, applyForm])

  const create = async (values: CreateForm) => {
    if (!canManage) return messageApi.warning('当前角色没有任务管理权限。')
    setSubmitting(true)
    try {
      const files = (values.files ?? []).map((item) => item.originFileObj).filter((file): file is File => Boolean(file))
      const zip = values.file?.[0]?.originFileObj
      if (values.mode === 'upload' && files.length === 0) throw new Error('请至少选择一张图片。')
      if (values.mode === 'zip' && !zip) throw new Error('请选择 ZIP 压缩包。')
      if (values.mode === 'netdisk' && !values.source_url?.trim()) throw new Error('请粘贴阿里云盘分享链接。')
      const result = await createTaskMaterialAnalysis({
        mode: values.mode, name: values.name, files, file: zip,
        source_url: values.source_url?.trim(), extract_code: values.extract_code?.trim(),
      })
      setJob(result.job)
      messageApi.success(`已导入 ${result.job.total_images} 张图片${result.duplicates ? `，跳过 ${result.duplicates} 张重复图` : ''}。`)
    } catch (cause) { messageApi.error(cause instanceof ApiError ? cause.message : cause instanceof Error ? cause.message : '导入失败。') }
    finally { setSubmitting(false) }
  }

  const autoClassify = async () => {
    if (!job) return
    setClassifying(true)
    try {
      let current = job
      for (let round = 0; round < 80 && current.unclassified_count > 0; round++) {
        current = await classifyTaskMaterialAnalysis(current.id)
        setJob(current)
      }
      messageApi.success(current.unclassified_count > 0 ? '已分类一部分，可继续点击继续分析。' : 'AI 分类完成，请确认槽位。')
    } catch (cause) { messageApi.error(cause instanceof ApiError ? cause.message : 'AI 分类失败。') }
    finally { setClassifying(false) }
  }

  const relabel = async (imageId: string, label: string | null) => {
    if (!job) return
    try { setJob(await updateTaskMaterialAnalysisImage(job.id, imageId, label)) }
    catch (cause) { messageApi.error(cause instanceof ApiError ? cause.message : '修改类别失败。') }
  }

  const updateDraft = (sourceLabel: string, patch: Partial<SlotDraft>) => {
    setDrafts((current) => current.map((item) => item.source_label === sourceLabel ? { ...item, ...patch } : item))
  }

  const apply = async (values: ApplyForm) => {
    if (!job) return
    const slots = drafts.filter((item) => item.keep).map((item) => ({ label: item.label.trim(), source_label: item.source_label }))
    if (slots.length === 0) return messageApi.error('请至少保留一个槽位。')
    if (slots.some((item) => !item.label)) return messageApi.error('槽位名称不能为空。')
    setSubmitting(true)
    try {
      const result = await applyTaskMaterialAnalysis(job.id, { name: values.name, release_policy: values.release_policy, slots })
      setJob(result.job)
      onApplied(result.batch)
      messageApi.success(`已生成 ${result.batch.valid_set_count} 组素材，可在任务表单里绑定该素材包。`)
      onClose()
    } catch (cause) { messageApi.error(cause instanceof ApiError ? cause.message : '生成素材包失败。') }
    finally { setSubmitting(false) }
  }

  return <Modal open={open} width={980} title="素材包分析（AI 自动归类）" footer={null} onCancel={onClose} destroyOnHidden>
    {contextHolder}
    {!job && <Form form={form} layout="vertical" initialValues={{ mode: 'upload' }} onFinish={create}>
      <Alert showIcon type="info" style={{ marginBottom: 16 }} message="一次给一批图片，系统先去重，再让 AI 判断每张图是什么（门头 / 菜单 / 收银台 / 店内环境…类别不固定）。分类结果由你确认后才生成素材包。" />
      <Form.Item name="mode" label="图片来源">
        <Radio.Group optionType="button" options={[
          { value: 'upload', label: '批量上传图片' },
          { value: 'zip', label: '上传 ZIP 压缩包' },
          { value: 'netdisk', label: '阿里云盘链接' },
        ]} />
      </Form.Item>
      <Form.Item name="name" label="任务名称" rules={[{ required: true, message: '请填写名称' }]}><Input maxLength={120} placeholder="如：蜜雪冰城 40 店门店照片" /></Form.Item>
      <Form.Item noStyle shouldUpdate={(prev, next) => prev.mode !== next.mode}>
        {({ getFieldValue }) => {
          const mode = getFieldValue('mode') as CreateForm['mode']
          if (mode === 'upload') return <Form.Item name="files" label="图片" valuePropName="fileList" getValueFromEvent={(event) => event?.fileList} rules={[{ required: true, message: '请选择图片' }]}>
            <Upload multiple accept="image/jpeg,image/png,image/webp" beforeUpload={() => false} listType="picture"><Button>选择图片（最多 200 张）</Button></Upload>
          </Form.Item>
          if (mode === 'zip') return <Form.Item name="file" label="ZIP 压缩包" valuePropName="fileList" getValueFromEvent={(event) => event?.fileList} rules={[{ required: true, message: '请选择压缩包' }]} extra="图片可以在多层文件夹里，系统只挑 JPG / PNG / WebP，忽略其他文件。">
            <Upload accept=".zip" maxCount={1} beforeUpload={() => false}><Button>选择 ZIP 文件</Button></Upload>
          </Form.Item>
          return <Space align="start" wrap>
            <Form.Item name="source_url" label="阿里云盘分享链接" rules={[{ required: true, message: '请粘贴分享链接' }]} extra="形如 https://www.alipan.com/s/xxxxxx；抓取失败会自动提示改用压缩包上传。">
              <Input style={{ width: 520 }} maxLength={500} placeholder="https://www.alipan.com/s/xxxxxx" />
            </Form.Item>
            <Form.Item name="extract_code" label="提取码"><Input style={{ width: 140 }} maxLength={20} placeholder="无则留空" /></Form.Item>
          </Space>
        }}
      </Form.Item>
      <Button type="primary" htmlType="submit" loading={submitting}>导入并开始分析</Button>
    </Form>}

    {job && <Space direction="vertical" size="middle" style={{ width: '100%' }}>
      <Alert
        showIcon type={job.status === 'failed' ? 'error' : 'info'}
        message={`${job.name} · 共 ${job.total_images} 张，已分类 ${job.analyzed_images} 张`}
        description={job.status === 'failed' ? job.error_message : `来源：${job.source_type === 'netdisk' ? '阿里云盘链接' : job.source_type === 'zip' ? 'ZIP 压缩包' : '批量上传'}；重复图已在导入时自动剔除。`}
      />
      {job.status !== 'failed' && <Progress percent={job.progress_percent} status={job.unclassified_count > 0 ? 'active' : 'success'} />}

      {job.status === 'failed' && <Button onClick={() => setJob(null)}>重新选择来源</Button>}

      {job.status !== 'failed' && job.unclassified_count > 0 && <Space>
        <Button type="primary" icon={<RobotOutlined />} loading={classifying} onClick={() => void autoClassify()}>
          {job.progress_percent > 0 ? '继续 AI 分类' : '开始 AI 分类'}
        </Button>
        <Typography.Text type="secondary">每轮最多识别 5 张，可随时中断；识别完记得人工核对类别。</Typography.Text>
      </Space>}

      {job.status !== 'failed' && job.unclassified_count === 0 && <Space direction="vertical" size="middle" style={{ width: '100%' }}>
        <Alert
          showIcon type={drafts.length && drafts.every((item) => item.surplus === 0) ? 'success' : 'warning'}
          message={`按当前分类可配出 ${Math.min(...drafts.filter((item) => item.keep).map((item) => item.count).concat([0])) || 0} 组素材`}
          description="各槽位数量必须一致才能真正配对；多出的图片会被忽略，可删掉或改用人工分类补齐。"
        />
        <Table rowKey="source_label" dataSource={drafts} pagination={false} size="small" columns={[
          { title: '保留', width: 70, render: (_: unknown, draft: SlotDraft) => <Radio checked={draft.keep} onChange={(event) => updateDraft(draft.source_label, { keep: event.target.checked })} /> },
          { title: '槽位名称（可改名）', render: (_: unknown, draft: SlotDraft) => <Input size="small" style={{ width: 160 }} value={draft.label} onChange={(event) => updateDraft(draft.source_label, { label: event.target.value })} /> },
          { title: 'AI 原始类别', dataIndex: 'source_label', width: 120 },
          { title: '图片数', dataIndex: 'count', width: 80 },
          { title: '多出', dataIndex: 'surplus', width: 70, render: (value: number) => value > 0 ? <Tag color="warning">+{value}</Tag> : <Tag color="success">刚好</Tag> },
          { title: '平均置信度', dataIndex: 'average', width: 110, render: (value: number | null) => value === null ? '—' : `${Math.round(value * 100)}%` },
        ]} />

        <div>
          <Typography.Text strong>图片核对（点标签可直接改类别，忽略的图片不参与生成）</Typography.Text>
          <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(120px, 1fr))', gap: 10, marginTop: 10, maxHeight: 320, overflow: 'auto' }}>
            {(job.images ?? []).filter((image) => image.status !== 'duplicate').map((image) => <div key={image.id} style={{ border: '1px solid #eee', borderRadius: 8, padding: 6, opacity: image.status === 'ignored' ? 0.45 : 1 }}>
              {image.url ? <Image src={image.url} width="100%" height={78} style={{ objectFit: 'cover', borderRadius: 6 }} /> : <div style={{ height: 78, background: '#f5f5f5', borderRadius: 6 }} />}
              <Input
                key={`${image.id}-${image.label ?? ''}`}
                size="small" style={{ width: '100%', marginTop: 6 }} defaultValue={image.label ?? ''}
                placeholder="填写类别后回车"
                onBlur={(event) => { const value = event.target.value.trim(); if (value !== (image.label ?? '')) void relabel(image.id, value || null) }}
                onPressEnter={(event) => { const value = (event.target as HTMLInputElement).value.trim(); if (value !== (image.label ?? '')) void relabel(image.id, value || null) }}
              />
              <Button size="small" type="text" danger style={{ width: '100%' }} onClick={() => void relabel(image.id, null)}>{image.status === 'ignored' ? '已忽略' : '忽略此图'}</Button>
            </div>)}
          </div>
        </div>

        <Form form={applyForm} layout="inline" onFinish={apply}>
          <Form.Item name="name" label="素材包名称" rules={[{ required: true, message: '请填写素材包名称' }]}><Input style={{ width: 240 }} maxLength={120} /></Form.Item>
          <Form.Item name="release_policy" label="释放策略">
            <Select style={{ width: 220 }} options={[
              { value: 'usage_based', label: '按使用情况' },
              { value: 'always_release', label: '一律回收' },
              { value: 'always_void', label: '一律作废' },
            ]} />
          </Form.Item>
          <Button type="primary" htmlType="submit" loading={submitting}>确认生成素材包</Button>
        </Form>
      </Space>}

      {job.status === 'applied' && <Alert showIcon type="success" message={`已生成素材包「${job.batch_name ?? ''}」，请到任务表单里绑定它。`} />}
    </Space>}
  </Modal>
}
