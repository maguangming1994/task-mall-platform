import { apiRequest } from '@/api/http'

interface UploadTicket {
  file_id: string
  upload_url: string
  method: 'PUT'
  headers: Record<string, string>
  status: string
}

interface PrivateFile {
  file_id: string
  status: 'issued' | 'uploaded' | 'scanning' | 'clean' | 'rejected' | 'expired'
  rejection_code: string | null
}

function chooseImage(): Promise<UniApp.ChooseImageSuccessCallbackResult> {
  return new Promise((resolve, reject) => uni.chooseImage({ count: 1, sizeType: ['compressed'], success: resolve, fail: reject }))
}

function chooseVideo(): Promise<UniNamespace.ChooseVideoSuccess> {
  return new Promise((resolve, reject) => uni.chooseVideo({
    sourceType: ['album', 'camera'], compressed: true, extension: ['mp4', 'mov', 'webm'], success: resolve, fail: reject,
  }))
}

function readFile(path: string): Promise<ArrayBuffer> {
  // #ifdef H5
  return fetch(path).then((response) => response.arrayBuffer())
  // #endif
  // #ifndef H5
  return new Promise((resolve, reject) => {
    uni.getFileSystemManager().readFile({ filePath: path, success: (result) => resolve(result.data as ArrayBuffer), fail: reject })
  })
  // #endif
}

function putFile(url: string, data: ArrayBuffer, headers: Record<string, string>): Promise<void> {
  return new Promise((resolve, reject) => uni.request({
    url, method: 'PUT', data, header: headers,
    success: (response) => response.statusCode >= 200 && response.statusCode < 300 ? resolve() : reject(new Error(`上传失败（${response.statusCode}）`)),
    fail: reject,
  }))
}

function delay(ms: number) {
  return new Promise((resolve) => setTimeout(resolve, ms))
}

interface PrivateUploadOptions {
  purpose: string
  filename: string
  contentType: string
  size: number
  data: ArrayBuffer
  mediaLabel: string
}

async function uploadPrivateFile(token: string, options: PrivateUploadOptions): Promise<string> {
  const ticket = await apiRequest<UploadTicket>({
    path: '/files/upload-tickets', method: 'POST', accessToken: token,
    headers: { 'Idempotency-Key': `${options.purpose}-${Date.now()}-${Math.random().toString(36).slice(2)}` },
    data: { filename: options.filename, content_type: options.contentType, size: options.size, purpose: options.purpose },
  })
  await putFile(ticket.upload_url, options.data, ticket.headers)
  let file = await apiRequest<PrivateFile>({ path: `/files/${ticket.file_id}/complete`, method: 'POST', accessToken: token, data: {} })
  for (let attempt = 0; attempt < 10 && ['uploaded', 'scanning'].includes(file.status); attempt += 1) {
    await delay(800)
    file = await apiRequest<PrivateFile>({ path: `/files/${ticket.file_id}`, accessToken: token })
  }
  if (file.status !== 'clean') throw new Error(file.rejection_code ? `${options.mediaLabel}未通过安全检查：${file.rejection_code}` : `${options.mediaLabel}仍在安全检查中，请稍后重试。`)

  return ticket.file_id
}

function detectImageFormat(data: ArrayBuffer) {
  const bytes = new Uint8Array(data)
  if (bytes.length >= 3 && bytes[0] === 0xff && bytes[1] === 0xd8 && bytes[2] === 0xff) {
    return { extension: 'jpg', contentType: 'image/jpeg' } as const
  }
  if (bytes.length >= 8 && bytes[0] === 0x89 && bytes[1] === 0x50 && bytes[2] === 0x4e && bytes[3] === 0x47) {
    return { extension: 'png', contentType: 'image/png' } as const
  }
  if (bytes.length >= 12
    && bytes[0] === 0x52 && bytes[1] === 0x49 && bytes[2] === 0x46 && bytes[3] === 0x46
    && bytes[8] === 0x57 && bytes[9] === 0x45 && bytes[10] === 0x42 && bytes[11] === 0x50) {
    return { extension: 'webp', contentType: 'image/webp' } as const
  }

  throw new Error('头像仅支持 JPG、PNG 或 WebP 图片。')
}

export async function uploadAvatarFromPath(token: string, path: string): Promise<string> {
  const data = await readFile(path)
  const size = data.byteLength
  const { extension, contentType } = detectImageFormat(data)
  const ticket = await apiRequest<UploadTicket>({
    path: '/files/upload-tickets', method: 'POST', accessToken: token,
    headers: { 'Idempotency-Key': `avatar-${Date.now()}-${Math.random().toString(36).slice(2)}` },
    data: { filename: `avatar-${Date.now()}.${extension}`, content_type: contentType, size, purpose: 'avatar' },
  })
  await putFile(ticket.upload_url, data, ticket.headers)
  let file = await apiRequest<PrivateFile>({ path: `/files/${ticket.file_id}/complete`, method: 'POST', accessToken: token, data: {} })
  for (let attempt = 0; attempt < 10 && ['uploaded', 'scanning'].includes(file.status); attempt += 1) {
    await delay(800)
    file = await apiRequest<PrivateFile>({ path: `/files/${ticket.file_id}`, accessToken: token })
  }
  if (file.status !== 'clean') throw new Error(file.rejection_code ? `头像未通过安全检查：${file.rejection_code}` : '头像仍在安全检查中，请稍后重试。')

  return ticket.file_id
}

export async function chooseAndUploadAvatar(token: string): Promise<string> {
  const selected = await chooseImage()
  const path = selected.tempFilePaths[0]

  return uploadAvatarFromPath(token, path)
}

export async function chooseAndUploadTaskImage(token: string): Promise<string> {
  const selected = await chooseImage()
  const path = selected.tempFilePaths[0]
  const selectedFiles = Array.isArray(selected.tempFiles) ? selected.tempFiles : [selected.tempFiles]
  const size = selectedFiles[0]?.size ?? (await readFile(path)).byteLength
  const extension = /\.png(?:$|\?)/i.test(path) ? 'png' : 'jpg'
  const contentType = extension === 'png' ? 'image/png' : 'image/jpeg'
  const ticket = await apiRequest<UploadTicket>({
    path: '/files/upload-tickets', method: 'POST', accessToken: token,
    headers: { 'Idempotency-Key': `task-evidence-${Date.now()}-${Math.random().toString(36).slice(2)}` },
    data: { filename: `task-evidence-${Date.now()}.${extension}`, content_type: contentType, size, purpose: 'task_submission' },
  })
  await putFile(ticket.upload_url, await readFile(path), ticket.headers)
  let file = await apiRequest<PrivateFile>({ path: `/files/${ticket.file_id}/complete`, method: 'POST', accessToken: token, data: {} })
  for (let attempt = 0; attempt < 10 && ['uploaded', 'scanning'].includes(file.status); attempt += 1) {
    await delay(800)
    file = await apiRequest<PrivateFile>({ path: `/files/${ticket.file_id}`, accessToken: token })
  }
  if (file.status !== 'clean') throw new Error(file.rejection_code ? `附件未通过安全检查：${file.rejection_code}` : '附件仍在安全检查中，请稍后重试。')

  return ticket.file_id
}

export type PrivateImagePurpose = 'support_feedback' | 'task_submission' | 'task_report' | 'refund_evidence' | 'return_shipping' | 'community' | 'campus_agent_post' | 'second_hand' | 'offline_recharge' | 'rider_application' | 'circle_cover'

export async function chooseAndUploadPrivateImage(token: string, purpose: PrivateImagePurpose): Promise<{ fileId: string; previewUrl: string }> {
  const selected = await chooseImage()
  const path = selected.tempFilePaths[0]
  const selectedFiles = Array.isArray(selected.tempFiles) ? selected.tempFiles : [selected.tempFiles]
  const data = await readFile(path)
  const size = selectedFiles[0]?.size ?? data.byteLength
  const extension = /\.png(?:$|\?)/i.test(path) ? 'png' : 'jpg'
  const contentType = extension === 'png' ? 'image/png' : 'image/jpeg'
  const fileId = await uploadPrivateFile(token, {
    purpose, filename: `${purpose}-${Date.now()}.${extension}`, contentType, size, data, mediaLabel: '图片',
  })

  return { fileId, previewUrl: path }
}

const MAX_PRIVATE_VIDEO_SIZE = 100 * 1024 * 1024

function detectVideoFormat(selected: UniNamespace.ChooseVideoSuccess) {
  const candidates = [selected.name, selected.tempFile?.name, selected.tempFilePath]
  let extension = ''
  for (const candidate of candidates) {
    extension = /\.(mp4|mov|webm)(?:$|[?#])/i.exec(candidate || '')?.[1]?.toLowerCase() || ''
    if (extension) break
  }
  if (!extension) {
    const mimeExtensions: Record<string, string> = { 'video/mp4': 'mp4', 'video/quicktime': 'mov', 'video/webm': 'webm' }
    extension = mimeExtensions[selected.tempFile?.type?.toLowerCase() || ''] || ''
  }
  const contentTypes: Record<string, string> = { mp4: 'video/mp4', mov: 'video/quicktime', webm: 'video/webm' }
  if (!contentTypes[extension]) throw new Error('视频仅支持 MP4、MOV 或 WebM 格式。')
  return { extension, contentType: contentTypes[extension]! }
}

export async function chooseAndUploadPrivateVideo(token: string): Promise<{ fileId: string; previewUrl: string }> {
  const selected = await chooseVideo()
  if (Number.isFinite(selected.size) && selected.size > MAX_PRIVATE_VIDEO_SIZE) throw new Error('视频大小不能超过 100MB。')
  const path = selected.tempFilePath
  const { extension, contentType } = detectVideoFormat(selected)
  const data = await readFile(path)
  if (data.byteLength > MAX_PRIVATE_VIDEO_SIZE) throw new Error('视频大小不能超过 100MB。')
  const fileId = await uploadPrivateFile(token, {
    purpose: 'community', filename: `community-${Date.now()}.${extension}`, contentType, size: data.byteLength, data, mediaLabel: '视频',
  })

  return { fileId, previewUrl: path }
}
