import { DownloadOutlined, InboxOutlined } from '@ant-design/icons'
import { Alert, Button, Dropdown, Modal, Space, Table, Typography, Upload } from 'antd'
import type { MessageInstance } from 'antd/es/message/interface'
import type { ColumnsType } from 'antd/es/table'
import type { UploadFile } from 'antd/es/upload/interface'
import { useEffect, useState } from 'react'
import {
  ApiError,
  downloadAdminStoreImportTemplate,
  importAdminStores,
  type AdminStoreBulkImportError,
  type AdminStoreBulkImportResult,
} from '../../api/admin'

const failText = (error: unknown, fallback: string) => error instanceof ApiError ? error.message : fallback

export function StoreBulkImportModal({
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
  const [file, setFile] = useState<File | null>(null)
  const [fileList, setFileList] = useState<UploadFile[]>([])
  const [busy, setBusy] = useState(false)
  const [downloading, setDownloading] = useState(false)
  const [result, setResult] = useState<AdminStoreBulkImportResult | null>(null)

  useEffect(() => {
    if (open) return
    setFile(null)
    setFileList([])
    setResult(null)
  }, [open])

  const downloadTemplate = async (format: 'xlsx' | 'csv' = 'xlsx') => {
    setDownloading(true)
    try {
      const blob = await downloadAdminStoreImportTemplate(format)
      const url = URL.createObjectURL(blob)
      const anchor = document.createElement('a')
      anchor.href = url
      anchor.download = `门店批量建店模板.${format}`
      anchor.click()
      URL.revokeObjectURL(url)
    } catch (error) {
      messageApi.error(failText(error, '模板下载失败。'))
    } finally {
      setDownloading(false)
    }
  }

  const submit = async () => {
    if (!file) return messageApi.warning('请选择填写好的表格文件（.xlsx 或 .csv）。')
    setBusy(true)
    try {
      const response = await importAdminStores(file)
      setResult(response)
      if (response.created_count > 0) {
        messageApi.success(`已创建 ${response.created_count} 家门店${response.failed_count ? `，失败 ${response.failed_count} 行` : ''}。`)
        onDone()
      } else {
        messageApi.warning('没有成功创建的门店，请根据错误提示调整表格。')
      }
    } catch (error) {
      messageApi.error(failText(error, '批量建店失败。'))
    } finally {
      setBusy(false)
    }
  }

  const errorColumns: ColumnsType<AdminStoreBulkImportError> = [
    { title: '行号', dataIndex: 'row', width: 90 },
    { title: '失败原因', dataIndex: 'message' },
  ]

  return (
    <Modal
      open={open}
      title="批量建店"
      width={860}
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
        <Button key="cancel" onClick={onClose}>关闭</Button>,
        <Button key="submit" type="primary" loading={busy} disabled={!canManage || !file} onClick={() => void submit()}>开始导入</Button>,
      ]}
    >
      <Alert
        type="info"
        showIcon
        style={{ marginBottom: 16 }}
        message="表格批量创建门店并绑定店主、店长"
        description="支持 .xlsx 与 .csv 两种表格格式：请使用“批量建店”工作表填写数据（CSV 模板仅含表头与示例行）；“填写示例”给出示例，“填写说明”说明每一列的格式。店主、店长手机号必须是平台已注册且状态正常的用户；导入成功后门店直接为营业中。单次最多 200 家门店。校区/区域代理账号只能在本校范围内建店，所属校区留空时默认当前校区。每次导入均记录操作管理员、导入结果与失败明细。"
      />
      <Upload.Dragger
        accept=".xlsx,.csv"
        maxCount={1}
        fileList={fileList}
        beforeUpload={(selected) => {
          setFile(selected as File)
          setFileList([selected])
          setResult(null)
          return false
        }}
        onRemove={() => {
          setFile(null)
          setFileList([])
          setResult(null)
        }}
      >
        <p className="ant-upload-drag-icon"><InboxOutlined /></p>
        <p className="ant-upload-text">点击或拖拽 .xlsx / .csv 文件到此处</p>
        <p className="ant-upload-hint">请先下载模板，按列填写后上传；支持 .xlsx 与 .csv（.xls 请先另存为这两种格式），单次最多 200 行。</p>
      </Upload.Dragger>

      {result ? (
        <Space direction="vertical" size={12} style={{ width: '100%', marginTop: 20 }}>
          <Alert
            type={result.failed_count > 0 ? 'warning' : 'success'}
            showIcon
            message={`成功创建 ${result.created_count} 家门店${result.failed_count ? `，失败 ${result.failed_count} 行` : ''}`}
          />
          <Typography.Text type="secondary">
            导入批次：<Typography.Text copyable>{result.batch_id}</Typography.Text>；操作人及导入结果已写入操作日志。
          </Typography.Text>
          {result.items.length > 0 ? (
            <Table
              size="small"
              rowKey="id"
              pagination={false}
              dataSource={result.items}
              columns={[
                { title: '门店名称', dataIndex: 'name' },
                { title: '店主手机号', dataIndex: 'owner_phone', width: 150 },
                { title: '店长数', dataIndex: 'manager_count', width: 90 },
                { title: '门店 ID', dataIndex: 'id', render: (value: string) => <Typography.Text copyable style={{ fontSize: 12 }}>{value}</Typography.Text> },
              ]}
            />
          ) : null}
          {result.errors.length > 0 ? (
            <div>
              <Typography.Text type="secondary">失败明细</Typography.Text>
              <Table<AdminStoreBulkImportError>
                size="small"
                rowKey={(record) => `${record.row}-${record.message}`}
                style={{ marginTop: 8 }}
                pagination={false}
                dataSource={result.errors}
                columns={errorColumns}
              />
            </div>
          ) : null}
        </Space>
      ) : null}
    </Modal>
  )
}
