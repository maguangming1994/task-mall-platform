import { Button, Image, Space, Spin, Typography } from 'antd'
import { useEffect, useState } from 'react'
import { downloadTaskSubmissionFile } from '../../api/admin'

const extensions: Record<string, string> = {
  'image/png': 'png', 'image/jpeg': 'jpg', 'image/webp': 'webp',
  'video/mp4': 'mp4', 'video/quicktime': 'mov', 'video/webm': 'webm',
  'application/pdf': 'pdf', 'text/plain': 'txt', 'application/zip': 'zip',
  'application/msword': 'doc', 'application/vnd.ms-excel': 'xls',
  'application/vnd.openxmlformats-officedocument.wordprocessingml.document': 'docx',
  'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet': 'xlsx',
}

type Attachment = { url: string; type: string }
type Props = { submissionId: string; fileIds: string[]; labels?: Record<string, string> }

function Evidence({ submissionId, fileId, label }: { submissionId: string; fileId: string; label: string }) {
  const [file, setFile] = useState<Attachment | null>()
  const [attempt, retry] = useState(0)
  const [videoError, setVideoError] = useState(false)

  useEffect(() => {
    let disposed = false
    let url: string | undefined
    setFile(undefined)
    setVideoError(false)
    // Avoid fetching twice when React immediately disposes the first effect.
    void Promise.resolve().then(async () => {
      if (disposed) return
      try {
        const blob = await downloadTaskSubmissionFile(submissionId, fileId)
        if (disposed) return
        if (!blob.size) throw new Error('Empty file')
        url = URL.createObjectURL(blob)
        setFile({ url, type: blob.type.split(';')[0] })
      } catch {
        if (!disposed) setFile(null)
      }
    })
    return () => {
      disposed = true
      if (url) URL.revokeObjectURL(url)
    }
  }, [submissionId, fileId, attempt])

  if (file === undefined) return <Space><Spin size="small" />{label} 加载中</Space>
  if (!file) return <Space direction="vertical" size={2}>
    <Typography.Text type="danger">{label} 加载失败</Typography.Text>
    <Button size="small" onClick={() => retry(n => n + 1)}>重新加载</Button>
  </Space>

  return <Space direction="vertical" size={4} align="center" style={{ maxWidth: '100%' }}>
    {file.type.startsWith('image/') && <Image width={120} height={100} src={file.url} alt={label}
      onError={() => setFile(null)} style={{ objectFit: 'contain', background: '#f5f7fa', borderRadius: 8 }} />}
    {file.type.startsWith('video/') && (videoError
      ? <Space direction="vertical" size={2}>
          <Typography.Text type="warning" role="alert">视频无法播放，可下载原件查看。</Typography.Text>
          <Button size="small" onClick={() => retry(n => n + 1)}>重新加载视频</Button>
        </Space>
      : <video aria-label={label} controls preload="metadata" src={file.url} width={280}
          onError={() => setVideoError(true)} style={{ maxWidth: '100%' }} />)}
    {file.type === 'text/plain' && <a href={file.url} target="_blank" rel="noopener noreferrer">查看文本</a>}
    <Typography.Text style={{ overflowWrap: 'anywhere' }}>{label}</Typography.Text>
    {file.type === 'application/pdf' && <a href={file.url} target="_blank" rel="noopener noreferrer">查看 PDF</a>}
    <a href={file.url} download={fileId + '.' + (extensions[file.type] ?? 'bin')}>下载原件</a>
  </Space>
}

export function SubmissionEvidenceGallery({ submissionId, fileIds, labels }: Props) {
  if (!fileIds.length) return <Typography.Text type="secondary">未提交附件</Typography.Text>
  return <Image.PreviewGroup><Space wrap align="start" size={16} style={{ marginTop: 8 }}>
    {fileIds.map((id, index) => <Evidence key={submissionId + ':' + id} submissionId={submissionId}
      fileId={id} label={['凭证 ' + (index + 1), labels?.[id]].filter(Boolean).join(' · ')} />)}
  </Space></Image.PreviewGroup>
}
