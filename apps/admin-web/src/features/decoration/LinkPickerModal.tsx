import { CopyOutlined } from '@ant-design/icons'
import { Button, Empty, Input, List, Modal, Space, Tabs, Tag, Typography, message } from 'antd'
import { useEffect, useState } from 'react'
import { getDecorationSchemes, type DecorationScheme } from '../../api/admin'
import { DECORATION_LINK_OPTIONS, DECORATION_PAGE_TABS, decorationPublishLinkError } from './sectionRegistry'

/** 装修组件统一的跳转字段。 */
export interface DecorationLinkFields {
  link_type: string
  link_value: string
  link_scheme_id: string
  link_app_id: string
  link_path: string
}

export const EMPTY_DECORATION_LINK: DecorationLinkFields = {
  link_type: 'none',
  link_value: '',
  link_scheme_id: '',
  link_app_id: '',
  link_path: '',
}

function internalLabel(type: string): string {
  return DECORATION_LINK_OPTIONS.find((option) => option.value === type)?.label ?? type
}

/** 生成“点击跳转”输入框里的展示文案。 */
export function describeDecorationLink(fields: Partial<DecorationLinkFields>): string {
  const type = fields.link_type || 'none'
  if (type === 'custom_page') {
    return `自定义页面：${fields.link_path || fields.link_scheme_id || ''}`
  }
  if (type === 'mini_program') {
    const target = [fields.link_app_id, fields.link_path].filter(Boolean).join(' / ')
    return `其他小程序：${target || '未填写 AppID'}`
  }
  if (type === 'web') {
    return `网页：${fields.link_value || '未填写地址'}`
  }
  return internalLabel(type)
}

/** 可以复制/落地到小程序配置的链接（仅小程序类跳转有值）。 */
export function decorationLinkCopyText(fields: Partial<DecorationLinkFields>): string {
  if (fields.link_type === 'custom_page' || fields.link_type === 'mini_program') {
    return fields.link_path || ''
  }
  return ''
}

async function copyText(text: string): Promise<void> {
  try {
    await navigator.clipboard.writeText(text)
  } catch {
    const textarea = document.createElement('textarea')
    textarea.value = text
    document.body.appendChild(textarea)
    textarea.select()
    document.execCommand('copy')
    document.body.removeChild(textarea)
  }
  message.success('已复制到剪贴板')
}

interface Props {
  value: DecorationLinkFields
  onSelect: (patch: DecorationLinkFields) => void
  onClose: () => void
}

/**
 * 「选择链接」弹窗：参考页面 DIY 系统的链接选择器，支持站内页面、
 * 装修页面（自定义 DIY 页面）、其他小程序（AppID + 路径）和网页链接。
 */
export function LinkPickerModal({ value, onSelect, onClose }: Props) {
  const [tab, setTab] = useState('internal')
  const [schemes, setSchemes] = useState<DecorationScheme[]>([])
  const [loadingSchemes, setLoadingSchemes] = useState(false)
  const [appId, setAppId] = useState(value.link_app_id)
  const [path, setPath] = useState(value.link_path)
  const [url, setUrl] = useState(value.link_value)

  useEffect(() => {
    if (tab !== 'scheme' || schemes.length) return
    setLoadingSchemes(true)
    getDecorationSchemes()
      .then((overview) => setSchemes(overview.schemes))
      .catch(() => message.error('页面方案加载失败。'))
      .finally(() => setLoadingSchemes(false))
  }, [tab, schemes.length])

  const pick = (patch: DecorationLinkFields) => {
    onSelect(patch)
    onClose()
  }

  const copyable = decorationLinkCopyText(value)

  const pageLabel = (key: string) => DECORATION_PAGE_TABS.find((item) => item.key === key)?.label ?? key

  const tabs = [
    {
      key: 'internal',
      label: '站内页面',
      children: <Space wrap size={[8, 8]}>
        {DECORATION_LINK_OPTIONS.map((option) => <Button
          key={option.value}
          size="small"
          type={value.link_type === option.value ? 'primary' : 'default'}
          onClick={() => {
            const error = decorationPublishLinkError(option.value)
            if (error) {
              message.error(error)
              return
            }
            pick({ ...EMPTY_DECORATION_LINK, link_type: option.value })
          }}
        >{option.label}</Button>)}
      </Space>,
    },
    {
      key: 'scheme',
      label: '装修页面',
      children: loadingSchemes
        ? <Empty description="加载中…" image={Empty.PRESENTED_IMAGE_SIMPLE} />
        : schemes.length === 0
          ? <Empty description="暂无页面方案，可先到「页面方案」新建。" image={Empty.PRESENTED_IMAGE_SIMPLE} />
          : <List
            size="small"
            dataSource={schemes}
            style={{ maxHeight: 320, overflow: 'auto' }}
            renderItem={(scheme) => <List.Item
              actions={[<Button
                key="pick"
                size="small"
                type={value.link_scheme_id === scheme.id ? 'primary' : 'default'}
                onClick={() => pick({
                  ...EMPTY_DECORATION_LINK,
                  link_type: 'custom_page',
                  link_scheme_id: scheme.id,
                  link_path: scheme.mini_path,
                })}
              >选择</Button>]}
            >
              <List.Item.Meta
                title={<Space size={6}><span>{scheme.name}</span><Tag>{pageLabel(scheme.page_key)}</Tag><Tag color={scheme.campus_name ? 'blue' : 'default'}>{scheme.campus_name ?? '全站'}</Tag></Space>}
                description={<Typography.Text type="secondary" code>{scheme.mini_path}</Typography.Text>}
              />
            </List.Item>}
          />,
    },
    {
      key: 'mini',
      label: '其他小程序',
      children: <Space direction="vertical" style={{ width: '100%' }} size={10}>
        <Typography.Text type="secondary">需先在微信公众平台「小程序管理」中关联目标小程序，否则无法跳转。</Typography.Text>
        <div>
          <Typography.Text type="secondary">目标小程序 AppID</Typography.Text>
          <Input value={appId} placeholder="如 wx1234567890abcdef" maxLength={64} onChange={(event) => setAppId(event.target.value)} />
        </div>
        <div>
          <Typography.Text type="secondary">目标页面路径（可留空）</Typography.Text>
          <Input value={path} placeholder="如 pages/index/index?id=1" maxLength={255} onChange={(event) => setPath(event.target.value)} />
        </div>
        <Button
          type="primary"
          block
          disabled={!appId.trim()}
          onClick={() => pick({
            ...EMPTY_DECORATION_LINK,
            link_type: 'mini_program',
            link_app_id: appId.trim(),
            link_path: path.trim(),
          })}
        >确定</Button>
      </Space>,
    },
    {
      key: 'web',
      label: '网页链接',
      children: <Space direction="vertical" style={{ width: '100%' }} size={10}>
        <Typography.Text type="secondary">仅支持 https:// / http:// 地址，需为已配置的业务域名。</Typography.Text>
        <Input value={url} placeholder="https://…" maxLength={500} onChange={(event) => setUrl(event.target.value)} />
        <Button
          type="primary"
          block
          disabled={!url.trim()}
          onClick={() => pick({ ...EMPTY_DECORATION_LINK, link_type: 'web', link_value: url.trim() })}
        >确定</Button>
      </Space>,
    },
  ]

  return <Modal
    title="选择链接"
    open
    width={620}
    onCancel={onClose}
    footer={<Button onClick={onClose}>取消</Button>}
  >
    <Tabs activeKey={tab} items={tabs} onChange={setTab} />
    <div style={{ borderTop: '1px solid #F0F0F0', marginTop: 8, paddingTop: 12 }}>
      <Typography.Text type="secondary">当前跳转</Typography.Text>
      <Space.Compact style={{ width: '100%', marginTop: 6 }}>
        <Input readOnly value={describeDecorationLink(value)} />
        <Button
          icon={<CopyOutlined />}
          disabled={!copyable}
          onClick={() => copyable && void copyText(copyable)}
        >复制链接</Button>
      </Space.Compact>
      {copyable ? <Typography.Text type="secondary" style={{ display: 'block', marginTop: 4 }}>复制的是小程序页面路径，可直接用于小程序配置或分享。</Typography.Text> : null}
    </div>
  </Modal>
}
