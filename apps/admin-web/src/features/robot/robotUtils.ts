import type { XpRobotAccount, XpRobotDevice, XpRobotGroup } from '../../api/admin'
import type { PillTone } from '../../components/xq'

/** 浏览器记住的最后一次选择的机器人配置 ID，微信机器人与朋友圈手动发圈共用。 */
export const robotBotConfigStorageKey = 'robot.wechat.botConfigId'

export const robotMessageStatusLabels: Record<string, { label: string; tone: PillTone }> = {
  SCHEDULED: { label: '待发送（定时）', tone: 'blue' },
  SUBMITTING: { label: '提交中', tone: 'blue' },
  DISPATCHING: { label: '派发中', tone: 'blue' },
  SKIPPED: { label: '已跳过', tone: 'gray' },
  SUBMIT_UNKNOWN: { label: '提交结果未知', tone: 'orange' },
  SUBMIT_FAILED: { label: '提交失败', tone: 'red' },
  QUEUED: { label: '已入队（非终态）', tone: 'blue' },
  PROCESSING: { label: '设备处理中', tone: 'blue' },
  SUCCESS: { label: '已确认送达', tone: 'green' },
  ACCEPTED: { label: '已受理（未确认）', tone: 'orange' },
  FAILED: { label: '投递失败', tone: 'red' },
  TIMEOUT: { label: '投递超时', tone: 'red' },
  CANCELED: { label: '已取消', tone: 'gray' },
  ORPHANED: { label: '孤立请求', tone: 'red' },
}

const accountTypeLabels: Record<string, string> = { ENTERPRISE: '企业微信', PERSONAL: '个人微信', WECHAT: '个人微信' }
const accountStatusLabels: Record<string, string> = { ONLINE: '在线', OFFLINE: '离线', CACHED: '缓存', EXPIRED: '已过期' }

export const robotDeviceName = (item: XpRobotDevice) => item.description?.trim() || item.device_id
export const robotAccountName = (item: XpRobotAccount) => item.nickname?.trim() || item.wxid
export const robotGroupName = (item: XpRobotGroup) => item.name?.trim() || item.nickname?.trim() || item.group_name?.trim() || item.group_id
export const robotAccountTypeLabel = (value?: string | null) => value ? (accountTypeLabels[value.toUpperCase()] ?? value) : '微信'
export const robotAccountStatusLabel = (value?: string | null) => value ? (accountStatusLabels[value.toUpperCase()] ?? value) : ''
export const robotMessageStatus = (status: string) => robotMessageStatusLabels[status] ?? { label: status || '未知状态', tone: 'gray' as PillTone }
export const formatRobotTime = (value: string | null | undefined) => value ? new Date(value).toLocaleString('zh-CN', { hour12: false }) : '—'

export const robotXpErrorHint = (message: string) => {
  if (message.includes('COMMAND_BACKEND_UNAVAILABLE')) return 'XP 设备端不支持该命令：请升级手机端 XP 客户端/原生组件，或让 XP 服务端启用数据库读取实现。'
  if (message.includes('ACCOUNT_TYPE_NOT_SUPPORTED')) return '该账号类型不支持此操作，请选择个人微信账号。'
  if (message.includes('DEVICE_OFFLINE')) return '设备已离线，请先在 XP 控制台恢复设备在线。'
  if (message.includes('ACCOUNT_OFFLINE')) return '微信账号已离线，请先在 XP 控制台重新登录该账号。'
  return ''
}
