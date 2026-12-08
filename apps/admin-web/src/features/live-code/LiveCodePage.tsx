import { DownloadOutlined } from '@ant-design/icons'
import { Alert, Button, Form, Image, Input, Modal, Select, Space, Table, Typography, message } from 'antd'
import type { ColumnsType } from 'antd/es/table'
import { useCallback, useEffect, useState } from 'react'
import { ApiError } from '../../api/admin'
import {
  createLiveCode,
  deleteLiveCode,
  listLiveCodes,
  updateLiveCode,
  type LiveCodeRow,
  type LiveCodeStatus,
} from '../../api/liveCode'
import { ImageSourceModal } from '../../components/ImageSourceModal'
import { Links, PageHead, Pill } from '../../components/xq'

interface FormValues {
  title: string
  status: LiveCodeStatus
}

export function LiveCodePage() {
  const [messageApi, contextHolder] = message.useMessage()
  const [items, setItems] = useState<LiveCodeRow[]>([])
  const [loading, setLoading] = useState(false)
  const [editorOpen, setEditorOpen] = useState(false)
  const [editing, setEditing] = useState<LiveCodeRow | null>(null)
  const [qrImageUrl, setQrImageUrl] = useState('')
  const [imagePickerOpen, setImagePickerOpen] = useState(false)
  const [submitting, setSubmitting] = useState(false)
  const [deleteTarget, setDeleteTarget] = useState<LiveCodeRow | null>(null)
  const [miniTarget, setMiniTarget] = useState<LiveCodeRow | null>(null)
  const [miniError, setMiniError] = useState(false)
  const [form] = Form.useForm<FormValues>()

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const res = await listLiveCodes()
      setItems(res.items)
    } catch {
      messageApi.error('活码加载失败，请稍后重试。')
    } finally {
      setLoading(false)
    }
  }, [messageApi])

  useEffect(() => { void load() }, [load])

  const openCreate = () => {
    setEditing(null)
    setQrImageUrl('')
    form.setFieldsValue({ title: '', status: 'active' })
    setEditorOpen(true)
  }

  const openEdit = (row: LiveCodeRow) => {
    setEditing(row)
    setQrImageUrl(row.qr_image_url)
    form.setFieldsValue({ title: row.title, status: row.status })
    setEditorOpen(true)
  }

  const submit = async (values: FormValues) => {
    if (!qrImageUrl.trim()) {
      messageApi.warning('请先上传或选择扫码后展示的二维码图片。')
      return
    }
    setSubmitting(true)
    try {
      if (editing) {
        await updateLiveCode(editing.id, { ...values, qr_image_url: qrImageUrl })
        messageApi.success('活码已更新。')
      } else {
        await createLiveCode({ ...values, qr_image_url: qrImageUrl })
        messageApi.success('活码已创建。')
      }
      setEditorOpen(false)
      await load()
    } catch (error) {
      messageApi.error(error instanceof ApiError ? error.message : '保存失败，请稍后重试。')
    } finally {
      setSubmitting(false)
    }
  }

  const toggleStatus = async (row: LiveCodeRow) => {
    try {
      await updateLiveCode(row.id, { status: row.status === 'active' ? 'disabled' : 'active' })
      messageApi.success(row.status === 'active' ? '活码已停用。' : '活码已启用。')
      await load()
    } catch {
      messageApi.error('操作失败，请稍后重试。')
    }
  }

  const remove = async () => {
    if (!deleteTarget) return
    setSubmitting(true)
    try {
      await deleteLiveCode(deleteTarget.id)
      messageApi.success('活码已删除。')
      setDeleteTarget(null)
      await load()
    } catch {
      messageApi.error('删除失败，请稍后重试。')
    } finally {
      setSubmitting(false)
    }
  }

  const openMiniCode = (row: LiveCodeRow) => {
    setMiniError(false)
    setMiniTarget(row)
  }

  const downloadMiniCode = async (row: LiveCodeRow) => {
    try {
      const response = await fetch(row.minicode_url)
      if (!response.ok) throw new Error('download failed')
      const blob = await response.blob()
      const url = URL.createObjectURL(blob)
      const anchor = document.createElement('a')
      anchor.href = url
      anchor.download = `${row.title}-小程序码.png`
      anchor.click()
      URL.revokeObjectURL(url)
    } catch {
      messageApi.error('小程序码下载失败，请确认小程序配置已生效。')
    }
  }

  const columns: ColumnsType<LiveCodeRow> = [
    {
      title: '二维码',
      dataIndex: 'qr_image_url',
      width: 96,
      render: (value: string) => (
        <Image
          src={value}
          width={56}
          height={56}
          style={{ objectFit: 'contain', background: '#fff', border: '1px solid #eef0f2', borderRadius: 8 }}
        />
      ),
    },
    { title: '标题', dataIndex: 'title' },
    {
      title: '状态',
      dataIndex: 'status',
      width: 100,
      render: (_, row) => (
        <Pill tone={row.status === 'active' ? 'green' : 'gray'}>{row.status === 'active' ? '启用' : '停用'}</Pill>
      ),
    },
    { title: '扫码次数', dataIndex: 'scan_count', width: 110 },
    {
      title: '创建时间',
      dataIndex: 'created_at',
      width: 180,
      render: (value: string | null) => (value ? new Date(value).toLocaleString('zh-CN') : '-'),
    },
    {
      title: '操作',
      width: 280,
      render: (_, row) => (
        <Links items={[
          { label: '编辑', onClick: () => openEdit(row) },
          { label: row.status === 'active' ? '停用' : '启用', onClick: () => void toggleStatus(row) },
          { label: '小程序码', onClick: () => openMiniCode(row) },
          { label: '删除', danger: true, onClick: () => setDeleteTarget(row) },
        ]} />
      ),
    },
  ]

  return (
    <div className="xq-page">
      {contextHolder}
      <PageHead
        title="活码管理"
        extra={<Button type="primary" onClick={openCreate}>新增活码</Button>}
      />
      <div className="xq-card xq-table">
        <Table
          rowKey="id"
          size="middle"
          loading={loading}
          columns={columns}
          dataSource={items}
          pagination={{ pageSize: 10, hideOnSinglePage: true }}
          locale={{ emptyText: '暂无活码，点击右上角「新增活码」创建。' }}
        />
      </div>

      <Modal
        title={editing ? '编辑活码' : '新增活码'}
        open={editorOpen}
        onCancel={() => setEditorOpen(false)}
        onOk={() => form.submit()}
        confirmLoading={submitting}
        okText="保存"
        cancelText="取消"
        destroyOnClose
      >
        <Form form={form} layout="vertical" onFinish={submit}>
          <Form.Item
            name="title"
            label="标题"
            rules={[{ required: true, message: '请输入活码标题' }]}
            extra="标题会显示在扫码后的页面上。"
          >
            <Input maxLength={60} showCount placeholder="例如：2026 新生群二维码" />
          </Form.Item>
          <Form.Item
            name="status"
            label="状态"
            rules={[{ required: true, message: '请选择状态' }]}
          >
            <Select
              options={[
                { value: 'active', label: '启用（可扫码查看）' },
                { value: 'disabled', label: '停用（扫码提示不存在）' },
              ]}
            />
          </Form.Item>
          <Form.Item label="扫码后展示的二维码" required>
            <Space direction="vertical" size="small" style={{ width: '100%' }}>
              {qrImageUrl ? (
                <Image
                  src={qrImageUrl}
                  width={160}
                  height={160}
                  style={{ objectFit: 'contain', background: '#fff', border: '1px solid #eef0f2', borderRadius: 12 }}
                />
              ) : (
                <Typography.Text type="secondary">暂未选择二维码图片。</Typography.Text>
              )}
              <Button onClick={() => setImagePickerOpen(true)}>{qrImageUrl ? '重新选择二维码' : '上传二维码图片'}</Button>
            </Space>
          </Form.Item>
        </Form>
      </Modal>

      <ImageSourceModal
        open={imagePickerOpen}
        title="上传扫码后展示的二维码"
        onCancel={() => setImagePickerOpen(false)}
        onSelect={(image) => {
          setQrImageUrl(image.url)
          setImagePickerOpen(false)
        }}
      />

      <Modal
        title="小程序码"
        open={!!miniTarget}
        onCancel={() => setMiniTarget(null)}
        footer={null}
        destroyOnClose
      >
        {miniTarget && (
          <Space direction="vertical" align="center" size="middle" style={{ width: '100%' }}>
            <Typography.Text strong>{miniTarget.title}</Typography.Text>
            <Typography.Text type="secondary">扫码后打开小程序页面，展示已上传的二维码。</Typography.Text>
            {miniError ? (
              <Alert
                type="warning"
                showIcon
                message="小程序码暂不可用"
                description="请先在配置中心完成微信小程序凭据配置，并确认小程序已发布后重试。"
              />
            ) : (
              <Image
                src={miniTarget.minicode_url}
                width={220}
                height={220}
                preview={false}
                onError={() => setMiniError(true)}
                style={{ border: '1px solid #eef0f2', borderRadius: 12 }}
              />
            )}
            <Space>
              <Button
                icon={<DownloadOutlined />}
                disabled={miniError}
                onClick={() => void downloadMiniCode(miniTarget)}
              >
                下载小程序码
              </Button>
              <Button href={miniTarget.page_url} target="_blank">打开 H5 预览</Button>
            </Space>
          </Space>
        )}
      </Modal>

      <Modal
        title="删除活码"
        open={!!deleteTarget}
        onCancel={() => setDeleteTarget(null)}
        onOk={() => void remove()}
        confirmLoading={submitting}
        okText="确认删除"
        okButtonProps={{ danger: true }}
        cancelText="取消"
      >
        确认删除活码「{deleteTarget?.title}」？删除后已印刷的小程序码将无法再展示内容。
      </Modal>
    </div>
  )
}