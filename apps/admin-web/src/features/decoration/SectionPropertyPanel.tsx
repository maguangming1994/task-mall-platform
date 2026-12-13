import { Button, Card, Checkbox, Divider, Empty, Input, InputNumber, Select, Slider, Space, Switch, Tag, Typography } from 'antd'
import { useState } from 'react'
import type { DecorationSection, DecorationStyle } from '../../api/admin'
import { MediaGalleryInput } from '../../components/MediaGalleryInput'
import { RichTextEditor } from '../../components/RichTextEditor'
import { describeDecorationLink, type DecorationLinkFields } from './linkFields'
import { LinkPickerModal } from './LinkPickerModal'
import { COMMUNITY_ACTIVITY_CATEGORIES, createDecorationStyle, sectionTypeLabel } from './sectionRegistry'

interface Props {
  section: DecorationSection | null
  onChange: (section: DecorationSection) => void
}

function FieldLabel({ children }: { children: string }) {
  return <Typography.Text type="secondary" style={{ display: 'block', marginBottom: 4 }}>{children}</Typography.Text>
}

function TextField({ label, value, onChange, maxLength, placeholder, textarea }: {
  label: string
  value: string
  onChange: (value: string) => void
  maxLength?: number
  placeholder?: string
  textarea?: boolean
}) {
  return <div style={{ marginBottom: 12 }}>
    <FieldLabel>{label}</FieldLabel>
    {textarea
      ? <Input.TextArea rows={3} value={value} maxLength={maxLength} placeholder={placeholder} onChange={(event) => onChange(event.target.value)} />
      : <Input value={value} maxLength={maxLength} placeholder={placeholder} onChange={(event) => onChange(event.target.value)} />}
  </div>
}

function NumberField({ label, value, min, max, onChange }: { label: string; value: number; min: number; max: number; onChange: (value: number) => void }) {
  return <div style={{ marginBottom: 12 }}>
    <FieldLabel>{label}</FieldLabel>
    <InputNumber style={{ width: '100%' }} min={min} max={max} value={value} onChange={(next) => onChange(next ?? min)} />
  </div>
}

function LinkField({ source, fallback = 'none', onChange }: {
  source: Record<string, unknown>
  fallback?: string
  onChange: (patch: Record<string, unknown>) => void
}) {
  const [open, setOpen] = useState(false)
  const text = (key: string) => typeof source[key] === 'string' ? source[key] as string : ''
  const value: DecorationLinkFields = {
    link_type: text('link_type') || fallback,
    link_value: text('link_value'),
    link_scheme_id: text('link_scheme_id'),
    link_app_id: text('link_app_id'),
    link_path: text('link_path'),
  }
  return <div style={{ marginBottom: 12 }}>
    <FieldLabel>点击跳转</FieldLabel>
    <Space.Compact style={{ width: '100%' }}>
      <Input readOnly value={describeDecorationLink(value)} />
      <Button onClick={() => setOpen(true)}>选择链接</Button>
    </Space.Compact>
    {open ? <LinkPickerModal
      value={value}
      onSelect={(patch) => onChange(patch as unknown as Record<string, unknown>)}
      onClose={() => setOpen(false)}
    /> : null}
  </div>
}

function ImageField({ label, value, onChange }: { label: string; value: string; onChange: (value: string) => void }) {
  return <div style={{ marginBottom: 12 }}>
    <FieldLabel>{label}</FieldLabel>
    <MediaGalleryInput
      value={value ? [{ url: value, alt: label, sort_order: 0 }] : []}
      onChange={(images) => onChange(images[0]?.url ?? '')}
      max={1}
      primaryLabel={label}
      helperText="支持本地上传、HTTPS 链接转存或直接外链；留空则不显示图片。"
    />
  </div>
}

function ColorField({ label, value, onChange }: { label: string; value: string; onChange: (value: string) => void }) {
  return <div style={{ marginBottom: 12 }}>
    <FieldLabel>{label}</FieldLabel>
    <Space.Compact style={{ width: '100%' }}>
      <input type="color" value={value || '#FFFFFF'} onChange={(event) => onChange(event.target.value.toUpperCase())} style={{ width: 38, height: 32, border: '1px solid #DDE2DF', borderRadius: '6px 0 0 6px', background: '#fff', padding: 2 }} aria-label={label} />
      <Input value={value} placeholder="#RRGGBB（留空为透明）" onChange={(event) => onChange(event.target.value)} style={{ flex: 1 }} />
    </Space.Compact>
  </div>
}

function SpacingField({ label, value, onChange }: { label: string; value: DecorationStyle['margin']; onChange: (value: DecorationStyle['margin']) => void }) {
  const sides: Array<{ key: keyof DecorationStyle['margin']; label: string }> = [
    { key: 'top', label: '上' }, { key: 'right', label: '右' }, { key: 'bottom', label: '下' }, { key: 'left', label: '左' },
  ]
  return <div style={{ marginBottom: 12 }}>
    <FieldLabel>{label}</FieldLabel>
    <Space.Compact style={{ width: '100%' }}>
      {sides.map((side) => <InputNumber
        key={side.key}
        style={{ width: '25%' }}
        min={0}
        max={100}
        value={value[side.key]}
        addonBefore={side.label}
        onChange={(next) => onChange({ ...value, [side.key]: next ?? 0 })}
      />)}
    </Space.Compact>
  </div>
}

function StyleEditor({ style, onChange }: { style: DecorationStyle; onChange: (style: DecorationStyle) => void }) {
  const patch = (partial: Partial<DecorationStyle>) => onChange({ ...style, ...partial })
  const corners = style.radius_corners ?? { top_left: 0, top_right: 0, bottom_left: 0, bottom_right: 0 }
  const cornerItems: Array<{ key: keyof typeof corners; label: string }> = [
    { key: 'top_left', label: '左上' }, { key: 'top_right', label: '右上' }, { key: 'bottom_left', label: '左下' }, { key: 'bottom_right', label: '右下' },
  ]
  return <Card size="small" title="组件布局与样式" style={{ marginTop: 8 }}>
    <SpacingField label="外边距（0–100）" value={style.margin} onChange={(value) => patch({ margin: value })} />
    <SpacingField label="内边距（0–100）" value={style.padding} onChange={(value) => patch({ padding: value })} />
    <NumberField label="统一圆角（0–100）" min={0} max={100} value={style.radius} onChange={(value) => patch({ radius: value })} />
    <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 10 }}>
      <span>四角独立圆角</span>
      <Switch checked={style.corner_radius === true} onChange={(checked) => patch({ corner_radius: checked })} />
    </div>
    {style.corner_radius === true && <Space.Compact style={{ width: '100%', marginBottom: 12 }}>
      {cornerItems.map((corner) => <InputNumber
        key={corner.key}
        style={{ width: '25%' }}
        min={0}
        max={100}
        value={corners[corner.key]}
        addonBefore={corner.label}
        onChange={(next) => patch({ radius_corners: { ...corners, [corner.key]: next ?? 0 } })}
      />)}
    </Space.Compact>}
    <div style={{ marginBottom: 12 }}>
      <FieldLabel>整体透明度（20–100）</FieldLabel>
      <Slider min={20} max={100} value={style.opacity ?? 100} onChange={(value) => patch({ opacity: value })} />
    </div>
    <div style={{ marginBottom: 12 }}>
      <FieldLabel>背景</FieldLabel>
      <Select
        style={{ width: '100%' }}
        value={style.background_type}
        options={[{ value: 'none', label: '无背景' }, { value: 'color', label: '纯色' }, { value: 'image', label: '图片' }, { value: 'gradient', label: '渐变' }]}
        onChange={(value) => patch({ background_type: value as DecorationStyle['background_type'] })}
      />
    </div>
    {style.background_type === 'color' && <ColorField label="背景颜色" value={style.background_color} onChange={(value) => patch({ background_color: value })} />}
    {style.background_type === 'image' && <ImageField label="背景图片" value={style.background_image} onChange={(value) => patch({ background_image: value })} />}
    {style.background_type === 'gradient' && <TextField label="CSS 渐变" value={style.background_gradient} maxLength={120} placeholder="linear-gradient(135deg,#12D978,#08A152)" onChange={(value) => patch({ background_gradient: value })} />}
    <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 10 }}>
      <span>显示边框</span>
      <Switch checked={style.border} onChange={(checked) => patch({ border: checked })} />
    </div>
    {style.border && <ColorField label="边框颜色" value={style.border_color} onChange={(value) => patch({ border_color: value })} />}
    <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 10 }}>
      <span>卡片阴影</span>
      <Switch checked={style.shadow} onChange={(checked) => patch({ shadow: checked })} />
    </div>
    <Divider style={{ margin: '10px 0' }} />
    <div style={{ marginBottom: 12 }}>
      <FieldLabel>显示渠道</FieldLabel>
      <Checkbox.Group
        value={style.channels}
        options={[{ value: 'h5', label: 'H5' }, { value: 'miniapp', label: '小程序' }]}
        onChange={(value) => patch({ channels: (value.length ? value : ['h5', 'miniapp']) as DecorationStyle['channels'] })}
      />
    </div>
    <TextField label="开始显示（YYYY-MM-DDTHH:mm）" value={style.display_start} maxLength={16} placeholder="留空表示立即显示" onChange={(value) => patch({ display_start: value })} />
    <TextField label="结束显示（YYYY-MM-DDTHH:mm）" value={style.display_end} maxLength={16} placeholder="留空表示长期显示" onChange={(value) => patch({ display_end: value })} />
    <Divider style={{ margin: '10px 0' }} />
    <TextField label="每日开始显示（HH:mm）" value={style.display_daily_start ?? ''} maxLength={5} placeholder="如 09:00，留空表示全天" onChange={(value) => patch({ display_daily_start: value })} />
    <TextField label="每日结束显示（HH:mm）" value={style.display_daily_end ?? ''} maxLength={5} placeholder="如 22:00，小于开始时间视为跨零点" onChange={(value) => patch({ display_daily_end: value })} />
  </Card>
}

export function SectionPropertyPanel({ section, onChange }: Props) {
  if (!section) {
    return <Empty description="选择一个区块以编辑属性" image={Empty.PRESENTED_IMAGE_SIMPLE} />
  }

  const props = section.props
  const style = section.style ?? createDecorationStyle()
  const updateStyle = (next: DecorationStyle) => onChange({ ...section, style: next })
  const setProp = (key: string, value: unknown) => onChange({ ...section, props: { ...props, [key]: value } })
  const stringProp = (key: string, fallback = '') => typeof props[key] === 'string' ? props[key] as string : fallback
  const numberProp = (key: string, fallback: number) => typeof props[key] === 'number' ? props[key] as number : fallback
  const listProp = (key: string) => Array.isArray(props[key]) ? props[key] as Record<string, unknown>[] : []
  const patchProps = (patch: Record<string, unknown>) => onChange({ ...section, props: { ...props, ...patch } })
  const sectionLink = (fallback = 'none') => <LinkField source={props} fallback={fallback} onChange={patchProps} />
  const itemLink = (listKey: string, item: Record<string, unknown>, index: number, fallback = 'none') => <LinkField
    source={item}
    fallback={fallback}
    onChange={(patch) => setProp(listKey, listProp(listKey).map((entry, entryIndex) => entryIndex === index ? { ...entry, ...patch } : entry))}
  />

  return <Space direction="vertical" style={{ width: '100%' }} size="small">
    <Space style={{ justifyContent: 'space-between', width: '100%' }}>
      <Space><Tag color="blue">{sectionTypeLabel(section.type)}</Tag><Typography.Text type="secondary">{section.id}</Typography.Text></Space>
      <Space><Switch checked={section.enabled} onChange={(checked) => onChange({ ...section, enabled: checked })} /><span>在页面显示</span></Space>
    </Space>

    {section.type === 'banner' && <>
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>数据来源</FieldLabel>
        <Select style={{ width: '100%' }} value={stringProp('data_source', 'manual')} options={[{ value: 'manual', label: '手动上传' }, { value: 'platform', label: '读取平台幻灯片' }]} onChange={(value) => setProp('data_source', value)} />
      </div>
      {stringProp('data_source', 'manual') === 'platform'
        ? <>
          <NumberField label="读取数量（1–10）" min={1} max={10} value={numberProp('limit', 5)} onChange={(value) => setProp('limit', value)} />
          <Typography.Text type="secondary" style={{ display: 'block', marginBottom: 12 }}>读取「设置 → 首页内容 → 轮播图」的图片、标题、描述、按钮与跳转；为空时回退到下方手动配置。</Typography.Text>
        </>
        : null}
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>自动轮播</FieldLabel>
        <Switch checked={props.autoplay !== false} onChange={(checked) => setProp('autoplay', checked)} />
      </div>
      <NumberField label="轮播间隔（毫秒）" min={1000} max={15000} value={numberProp('interval_ms', 4500)} onChange={(value) => setProp('interval_ms', value)} />
      <NumberField label="切换动画时长（毫秒）" min={200} max={1000} value={numberProp('duration_ms', 300)} onChange={(value) => setProp('duration_ms', value)} />
      <NumberField label="轮播高度（rpx）" min={200} max={600} value={numberProp('height_rpx', 280)} onChange={(value) => setProp('height_rpx', value)} />
      <NumberField label="图片圆角（rpx）" min={0} max={48} value={numberProp('radius_rpx', 24)} onChange={(value) => setProp('radius_rpx', value)} />
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>指示器样式</FieldLabel>
        <Select style={{ width: '100%' }} value={stringProp('indicator', 'dots')} options={[{ value: 'dots', label: '圆点' }, { value: 'bars', label: '短条' }, { value: 'numbers', label: '数字' }, { value: 'none', label: '不显示' }]} onChange={(value) => setProp('indicator', value)} />
      </div>
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>指示器位置</FieldLabel>
        <Select style={{ width: '100%' }} value={stringProp('indicator_position', 'bottom-right')} options={[{ value: 'bottom-left', label: '下左' }, { value: 'bottom-center', label: '下中' }, { value: 'bottom-right', label: '下右' }, { value: 'top-left', label: '上左' }, { value: 'top-center', label: '上中' }, { value: 'top-right', label: '上右' }]} onChange={(value) => setProp('indicator_position', value)} />
      </div>
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 10 }}>
        <span>显示标题层</span>
        <Switch checked={props.show_title !== false} onChange={(checked) => setProp('show_title', checked)} />
      </div>
      {stringProp('data_source', 'manual') === 'manual' && <>
        {listProp('items').map((item, index) => {
          const update = (key: string, value: unknown) => setProp('items', listProp('items').map((entry, entryIndex) => entryIndex === index ? { ...entry, [key]: value } : entry))
          const text = (key: string, fallback = '') => typeof item[key] === 'string' ? item[key] as string : fallback
          return <Card key={index} size="small" title={`轮播图 ${index + 1}`} extra={<Button danger size="small" onClick={() => setProp('items', listProp('items').filter((_, entryIndex) => entryIndex !== index))}>删除</Button>}>
            <ImageField label="轮播图片" value={text('image_url')} onChange={(value) => update('image_url', value)} />
            <TextField label="主标题" value={text('title')} maxLength={30} onChange={(value) => update('title', value)} />
            <TextField label="副标题" value={text('subtitle')} maxLength={60} onChange={(value) => update('subtitle', value)} />
            <TextField label="按钮文字" value={text('button_text')} maxLength={12} onChange={(value) => update('button_text', value)} />
            {itemLink('items', item, index)}
          </Card>
        })}
        <Button type="dashed" block onClick={() => setProp('items', [...listProp('items'), { image_url: '', title: '新的轮播标题', subtitle: '', button_text: '立即查看', link_type: 'none', link_value: '' }])}>新增轮播图</Button>
      </>}
    </>}

    {section.type === 'announcement' && <>
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>数据来源</FieldLabel>
        <Select style={{ width: '100%' }} value={stringProp('data_source', 'manual')} options={[{ value: 'manual', label: '手动填写' }, { value: 'system', label: '读取系统公告' }]} onChange={(value) => setProp('data_source', value)} />
      </div>
      {stringProp('data_source', 'manual') === 'system'
        ? <>
          <NumberField label="读取数量（1–10）" min={1} max={10} value={numberProp('limit', 3)} onChange={(value) => setProp('limit', value)} />
          <Typography.Text type="secondary" style={{ display: 'block', marginBottom: 12 }}>读取当前用户的系统公告，按时间倒序拼接播放；未登录或暂无公告时回退到下方手动内容。</Typography.Text>
        </>
        : null}
      <TextField label="图标文字" value={stringProp('icon_text')} maxLength={2} onChange={(value) => setProp('icon_text', value)} />
      <ImageField label="图标图片" value={stringProp('icon_url')} onChange={(value) => setProp('icon_url', value)} />
      <TextField label="标题" value={stringProp('title')} maxLength={30} onChange={(value) => setProp('title', value)} />
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>公告内容</FieldLabel>
        <RichTextEditor compact value={stringProp('content')} minHeight={160} placeholder="请输入公告内容，可设置加粗、列表、对齐和链接…" onChange={(html) => setProp('content', html)} />
      </div>
      {sectionLink('none')}
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 10 }}>
        <span>内容滚动播放</span>
        <Switch checked={props.scroll !== false} onChange={(checked) => setProp('scroll', checked)} />
      </div>
      <NumberField label="滚动速度（1 慢 – 5 快）" min={1} max={5} value={numberProp('speed', 3)} onChange={(value) => setProp('speed', value)} />
      <NumberField label="标题字号（rpx）" min={22} max={36} value={numberProp('title_size_rpx', 28)} onChange={(value) => setProp('title_size_rpx', value)} />
      <ColorField label="公告文字颜色" value={stringProp('text_color', '#8A6A1F')} onChange={(value) => setProp('text_color', value)} />
      <NumberField label="图标尺寸（rpx）" min={32} max={72} value={numberProp('icon_size_rpx', 48)} onChange={(value) => setProp('icon_size_rpx', value)} />
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 10 }}>
        <span>显示右侧箭头</span>
        <Switch checked={props.show_arrow !== false} onChange={(checked) => setProp('show_arrow', checked)} />
      </div>
    </>}

    {section.type === 'quick_grid' && <>
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>数据来源</FieldLabel>
        <Select style={{ width: '100%' }} value={stringProp('data_source', 'manual')} options={[{ value: 'manual', label: '手动填写' }, { value: 'product_category', label: '调用商品分类' }]} onChange={(value) => setProp('data_source', value)} />
      </div>
      {stringProp('data_source', 'manual') === 'product_category' && <>
        <NumberField label="读取数量（1–10）" min={1} max={10} value={numberProp('limit', 8)} onChange={(value) => setProp('limit', value)} />
        <Typography.Text type="secondary" style={{ display: 'block', marginBottom: 12 }}>按商城分类顺序生成入口，点击直达对应分类；暂无分类时回退到手动入口。</Typography.Text>
      </>}
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>图标形状</FieldLabel>
        <Select style={{ width: '100%' }} value={stringProp('icon_shape', 'rounded')} options={[{ value: 'rounded', label: '圆角方形' }, { value: 'circle', label: '圆形' }]} onChange={(value) => setProp('icon_shape', value)} />
      </div>
      <NumberField label="图标尺寸（rpx）" min={56} max={120} value={numberProp('icon_size_rpx', 84)} onChange={(value) => setProp('icon_size_rpx', value)} />
      <NumberField label="文字字号（rpx）" min={20} max={32} value={numberProp('label_size_rpx', 24)} onChange={(value) => setProp('label_size_rpx', value)} />
      <ColorField label="文字颜色" value={stringProp('label_color', '#3C4961')} onChange={(value) => setProp('label_color', value)} />
      <NumberField label="行间距（rpx）" min={0} max={48} value={numberProp('row_gap_rpx', 20)} onChange={(value) => setProp('row_gap_rpx', value)} />
      <NumberField label="每行列数（3–5）" min={3} max={5} value={numberProp('columns', 4)} onChange={(value) => setProp('columns', value)} />
      {stringProp('data_source', 'manual') === 'manual' && <>
        {listProp('items').map((item, index) => {
          const update = (key: string, value: unknown) => setProp('items', listProp('items').map((entry, entryIndex) => entryIndex === index ? { ...entry, [key]: value } : entry))
          const text = (key: string, fallback = '') => typeof item[key] === 'string' ? item[key] as string : fallback
          return <Card key={index} size="small" title={`入口 ${index + 1}`} extra={<Button danger size="small" onClick={() => setProp('items', listProp('items').filter((_, entryIndex) => entryIndex !== index))}>删除</Button>}>
            <TextField label="入口名称" value={text('label')} maxLength={8} onChange={(value) => update('label', value)} />
            <TextField label="图片为空时显示的文字" value={text('mark')} maxLength={2} onChange={(value) => update('mark', value)} />
            {itemLink('items', item, index)}
            <div style={{ marginBottom: 12 }}>
              <FieldLabel>角标样式</FieldLabel>
              <Select style={{ width: '100%' }} value={text('badge_type', 'none')} options={[{ value: 'none', label: '不显示' }, { value: 'text', label: '数字文字' }, { value: 'dot', label: '圆点' }, { value: 'image', label: '图片' }]} onChange={(value) => update('badge_type', value)} />
            </div>
            {text('badge_type', 'none') === 'text' && <TextField label="角标文字" value={text('badge_text')} maxLength={4} placeholder="如 新 / 热" onChange={(value) => update('badge_text', value)} />}
            {text('badge_type', 'none') === 'image' && <ImageField label="角标图片" value={text('badge_image')} onChange={(value) => update('badge_image', value)} />}
            <Space><Switch checked={item.enabled !== false} onChange={(checked) => update('enabled', checked)} /><span>显示该入口</span></Space>
          </Card>
        })}
        <Button type="dashed" block onClick={() => setProp('items', [...listProp('items'), { id: `entry-${Date.now().toString(36)}`, label: '新入口', mark: '新', icon_url: '', link_type: 'none', link_ext_type: 'none', mini_app_id: '', mini_path: '', h5_url: '', enabled: true, badge_type: 'none', badge_text: '', badge_image: '' }])}>新增入口</Button>
      </>}
    </>}

    {section.type === 'campus_page_hero' && <>
      <ImageField label="页面背景图" value={stringProp('background_url')} onChange={(value) => setProp('background_url', value)} />
      <TextField label="品牌文字" value={stringProp('brand_text')} maxLength={8} onChange={(value) => setProp('brand_text', value)} />
      <TextField label="定位文字" value={stringProp('location_text')} maxLength={20} onChange={(value) => setProp('location_text', value)} />
      <TextField label="3D 标题" value={stringProp('title')} maxLength={8} onChange={(value) => setProp('title', value)} />
      <TextField label="副标题（缎带）" value={stringProp('ribbon')} maxLength={24} onChange={(value) => setProp('ribbon', value)} />
      <TextField label="搜索占位文字" value={stringProp('search_placeholder')} maxLength={30} onChange={(value) => setProp('search_placeholder', value)} />
      <NumberField label="头部高度（rpx）" min={300} max={900} value={numberProp('height_rpx', 460)} onChange={(value) => setProp('height_rpx', value)} />
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 10 }}>
        <span>显示顶部品牌栏</span>
        <Switch checked={props.show_brand !== false} onChange={(checked) => setProp('show_brand', checked)} />
      </div>
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 10 }}>
        <span>显示搜索框</span>
        <Switch checked={props.show_search !== false} onChange={(checked) => setProp('show_search', checked)} />
      </div>
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 10 }}>
        <span>显示消息铃铛</span>
        <Switch checked={props.show_bell !== false} onChange={(checked) => setProp('show_bell', checked)} />
      </div>
    </>}

    {section.type === 'campus_hero' && <>
      <ImageField label="校园背景图" value={stringProp('background_url')} onChange={(value) => setProp('background_url', value)} />
      <ImageField label="蓝狐吉祥物" value={stringProp('mascot_url')} onChange={(value) => setProp('mascot_url', value)} />
      <ImageField label="左侧悬浮道具（可选）" value={stringProp('prop_tea_url')} onChange={(value) => setProp('prop_tea_url', value)} />
      <ImageField label="右侧悬浮道具（可选）" value={stringProp('prop_bag_url')} onChange={(value) => setProp('prop_bag_url', value)} />
      <TextField label="品牌文字" value={stringProp('brand_text')} maxLength={8} onChange={(value) => setProp('brand_text', value)} />
      <TextField label="定位文字" value={stringProp('location_text')} maxLength={20} onChange={(value) => setProp('location_text', value)} />
      <TextField label="3D 标题" value={stringProp('title')} maxLength={8} onChange={(value) => setProp('title', value)} />
      <TextField label="副标题（缎带）" value={stringProp('subtitle')} maxLength={20} onChange={(value) => setProp('subtitle', value)} />
      <TextField label="标语" value={stringProp('tagline')} maxLength={20} onChange={(value) => setProp('tagline', value)} />
      <TextField label="热线时间" value={stringProp('hotline_time')} maxLength={8} onChange={(value) => setProp('hotline_time', value)} />
      <TextField label="热线说明" value={stringProp('hotline_label')} maxLength={8} onChange={(value) => setProp('hotline_label', value)} />
      <NumberField label="首屏高度（rpx）" min={600} max={1600} value={numberProp('height_rpx', 1180)} onChange={(value) => setProp('height_rpx', value)} />
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 10 }}>
        <span>显示顶部品牌栏</span>
        <Switch checked={props.show_brand !== false} onChange={(checked) => setProp('show_brand', checked)} />
      </div>
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 10 }}>
        <span>显示悬浮热线卡</span>
        <Switch checked={props.show_hotline !== false} onChange={(checked) => setProp('show_hotline', checked)} />
      </div>
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 10 }}>
        <span>显示标语</span>
        <Switch checked={props.show_tagline !== false} onChange={(checked) => setProp('show_tagline', checked)} />
      </div>
      {listProp('items').map((item, index) => {
        const update = (key: string, value: unknown) => setProp('items', listProp('items').map((entry, entryIndex) => entryIndex === index ? { ...entry, [key]: value } : entry))
        const text = (key: string, fallback = '') => typeof item[key] === 'string' ? item[key] as string : fallback
        return <Card key={index} size="small" title={`服务卡片 ${index + 1}`} extra={<Button danger size="small" onClick={() => setProp('items', listProp('items').filter((_, entryIndex) => entryIndex !== index))}>删除</Button>}>
          <TextField label="服务名称" value={text('label')} maxLength={8} onChange={(value) => update('label', value)} />
          <TextField label="服务说明" value={text('subtitle')} maxLength={14} onChange={(value) => update('subtitle', value)} />
          <TextField label="图片为空时显示的文字" value={text('mark')} maxLength={2} onChange={(value) => update('mark', value)} />
          <ImageField label="服务图标" value={text('icon_url')} onChange={(value) => update('icon_url', value)} />
          <div style={{ marginBottom: 12 }}>
            <FieldLabel>卡片配色</FieldLabel>
            <Select style={{ width: '100%' }} value={text('tone', 'blue')} options={[{ value: 'blue', label: '蓝色' }, { value: 'green', label: '绿色' }, { value: 'purple', label: '紫色' }, { value: 'yellow', label: '黄色' }]} onChange={(value) => update('tone', value)} />
          </div>
          {itemLink('items', item, index)}
          <Space><Switch checked={item.enabled !== false} onChange={(checked) => update('enabled', checked)} /><span>显示该服务</span></Space>
        </Card>
      })}
      <Button type="dashed" block onClick={() => setProp('items', [...listProp('items'), { id: `svc-${Date.now().toString(36)}`, label: '新服务', subtitle: '', mark: '新', tone: 'blue', icon_url: '', link_type: 'none', link_value: '', enabled: true }])}>新增服务卡片</Button>
    </>}

    {section.type === 'image_banner' && <>
      <ImageField label="横幅图片" value={stringProp('image_url')} onChange={(value) => setProp('image_url', value)} />
      <NumberField label="图片高度（rpx）" min={80} max={600} value={numberProp('height_rpx', 200)} onChange={(value) => setProp('height_rpx', value)} />
      {sectionLink('none')}
    </>}

    {section.type === 'image_text' && <>
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>图文布局</FieldLabel>
        <Select style={{ width: '100%' }} value={stringProp('layout', 'left')} options={[{ value: 'left', label: '左图右文' }, { value: 'right', label: '右图左文' }]} onChange={(value) => setProp('layout', value)} />
      </div>
      <ImageField label="图片" value={stringProp('image_url')} onChange={(value) => setProp('image_url', value)} />
      <TextField label="标题" value={stringProp('title')} maxLength={30} onChange={(value) => setProp('title', value)} />
      <TextField label="描述" value={stringProp('description')} maxLength={120} textarea onChange={(value) => setProp('description', value)} />
      {sectionLink('none')}
    </>}

    {section.type === 'product_grid' && <>
      <TextField label="区块标题" value={stringProp('title')} maxLength={20} onChange={(value) => setProp('title', value)} />
      <TextField label="副标题" value={stringProp('subtitle')} maxLength={40} onChange={(value) => setProp('subtitle', value)} />
      <NumberField label="展示数量" min={1} max={20} value={numberProp('limit', 6)} onChange={(value) => setProp('limit', value)} />
      <TextField label="商品分类 ID（可留空）" value={stringProp('category_id')} maxLength={64} onChange={(value) => setProp('category_id', value)} />
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>价格展示</FieldLabel>
        <Select style={{ width: '100%' }} value={stringProp('price_mode', 'default')} options={[{ value: 'default', label: '按商品默认价格' }, { value: 'points', label: '仅积分' }, { value: 'cash', label: '仅现金' }, { value: 'cash_points', label: '现金 + 积分' }]} onChange={(value) => setProp('price_mode', value)} />
      </div>
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>每行列数</FieldLabel>
        <Select style={{ width: '100%' }} value={numberProp('columns', 2)} options={[{ value: 1, label: '单列大卡' }, { value: 2, label: '两列' }, { value: 3, label: '三列' }]} onChange={(value) => setProp('columns', value)} />
      </div>
      <Space style={{ marginBottom: 10 }}><Switch size="small" checked={props.show_price !== false} onChange={(checked) => setProp('show_price', checked)} /><span>显示价格</span></Space>
      <Space style={{ marginBottom: 10 }}><Switch size="small" checked={props.show_subtitle !== false} onChange={(checked) => setProp('show_subtitle', checked)} /><span>显示副标题</span></Space>
      <Space style={{ marginBottom: 10 }}><Switch size="small" checked={props.show_category === true} onChange={(checked) => setProp('show_category', checked)} /><span>显示分类标签</span></Space>
    </>}

    {section.type === 'campus_stores' && <>
      <TextField label="区块标题" value={stringProp('title')} maxLength={20} onChange={(value) => setProp('title', value)} />
      <TextField label="副标题" value={stringProp('subtitle')} maxLength={40} onChange={(value) => setProp('subtitle', value)} />
      <TextField label="更多文案" value={stringProp('more_text')} maxLength={10} onChange={(value) => setProp('more_text', value)} />
      <NumberField label="展示数量" min={1} max={20} value={numberProp('limit', 6)} onChange={(value) => setProp('limit', value)} />
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>展示形态</FieldLabel>
        <Select style={{ width: '100%' }} value={stringProp('layout', 'list')} options={[{ value: 'list', label: '列表' }, { value: 'grid', label: '宫格' }]} onChange={(value) => setProp('layout', value)} />
      </div>
      <NumberField label="宫格列数" min={1} max={3} value={numberProp('columns', 2)} onChange={(value) => setProp('columns', value)} />
      <Space style={{ marginBottom: 10 }}><Switch size="small" checked={props.show_rating !== false} onChange={(checked) => setProp('show_rating', checked)} /><span>显示评分</span></Space>
      <Space style={{ marginBottom: 10 }}><Switch size="small" checked={props.show_status !== false} onChange={(checked) => setProp('show_status', checked)} /><span>显示营业状态</span></Space>
      <Space style={{ marginBottom: 10 }}><Switch size="small" checked={props.show_products !== false} onChange={(checked) => setProp('show_products', checked)} /><span>显示商品数</span></Space>
      {sectionLink('stores')}
    </>}

    {section.type === 'special_products' && <>
      <TextField label="区块标题" value={stringProp('title')} maxLength={20} onChange={(value) => setProp('title', value)} />
      <TextField label="副标题" value={stringProp('subtitle')} maxLength={40} onChange={(value) => setProp('subtitle', value)} />
      <TextField label="更多文案" value={stringProp('more_text')} maxLength={10} onChange={(value) => setProp('more_text', value)} />
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>数据来源</FieldLabel>
        <Select style={{ width: '100%' }} value={stringProp('data_source', 'auto')} options={[{ value: 'auto', label: '自动读取本校特价' }, { value: 'manual', label: '手动配置商品' }]} onChange={(value) => setProp('data_source', value)} />
      </div>
      {stringProp('data_source', 'auto') === 'auto'
        ? <Typography.Text type="secondary" style={{ display: 'block', marginBottom: 12 }}>自动读取本校已设置「会员促销价」且在售的商品，按商家上架顺序展示。</Typography.Text>
        : null}
      <NumberField label="展示数量" min={1} max={30} value={numberProp('limit', 6)} onChange={(value) => setProp('limit', value)} />
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>展示形态</FieldLabel>
        <Select style={{ width: '100%' }} value={stringProp('layout', 'carousel')} options={[{ value: 'carousel', label: '横向轮播' }, { value: 'grid', label: '网格' }]} onChange={(value) => setProp('layout', value)} />
      </div>
      <NumberField label="网格列数" min={1} max={3} value={numberProp('columns', 2)} onChange={(value) => setProp('columns', value)} />
      <Space style={{ marginBottom: 10 }}><Switch size="small" checked={props.show_countdown !== false} onChange={(checked) => setProp('show_countdown', checked)} /><span>显示倒计时</span></Space>
      <TextField label="活动结束时间（如 2026-12-31 22:00）" value={stringProp('ends_at')} maxLength={32} onChange={(value) => setProp('ends_at', value)} />
      <TextField label="倒计时文案" value={stringProp('countdown_text', '距结束')} maxLength={20} onChange={(value) => setProp('countdown_text', value)} />
      {stringProp('data_source', 'auto') === 'manual' && <>
        {listProp('items').map((item, index) => {
          const update = (key: string, value: unknown) => setProp('items', listProp('items').map((entry, entryIndex) => entryIndex === index ? { ...entry, [key]: value } : entry))
          const text = (key: string, fallback = '') => typeof item[key] === 'string' ? item[key] as string : fallback
          return <Card key={index} size="small" title={`特价商品 ${index + 1}`} extra={<Button danger size="small" onClick={() => setProp('items', listProp('items').filter((_, entryIndex) => entryIndex !== index))}>删除</Button>}>
            <ImageField label="商品图片" value={text('cover_url')} onChange={(value) => update('cover_url', value)} />
            <TextField label="商品名称" value={text('name')} maxLength={30} onChange={(value) => update('name', value)} />
            <TextField label="特价文案" value={text('price_text')} maxLength={12} onChange={(value) => update('price_text', value)} />
            <TextField label="原价文案" value={text('original_price_text')} maxLength={12} onChange={(value) => update('original_price_text', value)} />
            <TextField label="角标文字" value={text('tag_text')} maxLength={6} onChange={(value) => update('tag_text', value)} />
            <TextField label="商家名称" value={text('store_name')} maxLength={20} onChange={(value) => update('store_name', value)} />
            {itemLink('items', item, index, 'products')}
          </Card>
        })}
        <Button type="dashed" block onClick={() => setProp('items', [...listProp('items'), { product_id: '', name: '特价商品', cover_url: '', price_text: '¥9.9', original_price_text: '¥19.9', tag_text: '特价', store_name: '', link_type: 'products', link_value: '' }])}>新增特价商品</Button>
      </>}
      {sectionLink('products')}
    </>}

    {section.type === 'post_list' && <>
      <TextField label="区块标题" value={stringProp('title')} maxLength={20} onChange={(value) => setProp('title', value)} />
      <TextField label="副标题" value={stringProp('subtitle')} maxLength={40} onChange={(value) => setProp('subtitle', value)} />
      <NumberField label="展示数量" min={1} max={20} value={numberProp('limit', 6)} onChange={(value) => setProp('limit', value)} />
      <TextField label="帖子分类标识（可留空）" value={stringProp('category_code')} maxLength={32} onChange={(value) => setProp('category_code', value)} />
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>展示形态</FieldLabel>
        <Select style={{ width: '100%' }} value={stringProp('layout', 'card')} options={[{ value: 'card', label: '卡片' }, { value: 'list', label: '列表' }]} onChange={(value) => setProp('layout', value)} />
      </div>
      <Space style={{ marginBottom: 10 }}><Switch size="small" checked={props.show_avatar !== false} onChange={(checked) => setProp('show_avatar', checked)} /><span>显示头像</span></Space>
      <Space style={{ marginBottom: 10 }}><Switch size="small" checked={props.show_excerpt === true} onChange={(checked) => setProp('show_excerpt', checked)} /><span>显示摘要</span></Space>
      <Space style={{ marginBottom: 10 }}><Switch size="small" checked={props.show_stats !== false} onChange={(checked) => setProp('show_stats', checked)} /><span>显示评论数</span></Space>
      <Space style={{ marginBottom: 10 }}><Switch size="small" checked={props.show_like_button !== false} onChange={(checked) => setProp('show_like_button', checked)} /><span>显示点赞按钮</span></Space>
      <Space style={{ marginBottom: 10 }}><Switch size="small" checked={props.show_category_badge !== false} onChange={(checked) => setProp('show_category_badge', checked)} /><span>显示分类标签</span></Space>
      <Space style={{ marginBottom: 10 }}><Switch size="small" checked={props.show_pin_badge !== false} onChange={(checked) => setProp('show_pin_badge', checked)} /><span>显示置顶标识</span></Space>
      <Space style={{ marginBottom: 10 }}><Switch size="small" checked={props.show_comment_button === true} onChange={(checked) => setProp('show_comment_button', checked)} /><span>显示评论按钮</span></Space>
    </>}

    {section.type === 'task_list' && <>
      <TextField label="区块标题" value={stringProp('title')} maxLength={20} onChange={(value) => setProp('title', value)} />
      <TextField label="副标题" value={stringProp('subtitle')} maxLength={40} onChange={(value) => setProp('subtitle', value)} />
      <NumberField label="展示数量" min={1} max={10} value={numberProp('limit', 4)} onChange={(value) => setProp('limit', value)} />
      <TextField label="任务分类（可留空）" value={stringProp('category')} maxLength={32} onChange={(value) => setProp('category', value)} />
    </>}

    {section.type === 'rich_text' && <div>
      <FieldLabel>富文本内容</FieldLabel>
      <RichTextEditor compact value={stringProp('html')} minHeight={220} placeholder="请输入富文本内容，可设置加粗、列表、对齐和链接…" onChange={(html) => setProp('html', html)} />
    </div>}

    {section.type === 'spacer' && <NumberField label="间距高度（rpx）" min={0} max={200} value={numberProp('height_rpx', 24)} onChange={(value) => setProp('height_rpx', value)} />}

    {section.type === 'nav_bar' && <>
      <TextField label="标题" value={stringProp('title')} maxLength={20} onChange={(value) => setProp('title', value)} />
      <TextField label="副标题" value={stringProp('subtitle')} maxLength={40} onChange={(value) => setProp('subtitle', value)} />
      {sectionLink('none')}
      <Space><Switch checked={props.show_border === true} onChange={(checked) => setProp('show_border', checked)} /><span>显示底部分割线</span></Space>
    </>}

    {section.type === 'search_box' && <>
      <TextField label="占位文案" value={stringProp('placeholder')} maxLength={20} onChange={(value) => setProp('placeholder', value)} />
      {sectionLink('products')}
    </>}

    {section.type === 'category_nav' && <>
      {listProp('items').map((item, index) => {
        const update = (key: string, value: unknown) => setProp('items', listProp('items').map((entry, entryIndex) => entryIndex === index ? { ...entry, [key]: value } : entry))
        return <Card key={index} size="small" title={`分类 ${index + 1}`} extra={<Button danger size="small" onClick={() => setProp('items', listProp('items').filter((_, entryIndex) => entryIndex !== index))}>删除</Button>}>
          <TextField label="分类名称" value={typeof item.label === 'string' ? item.label : ''} maxLength={8} onChange={(value) => update('label', value)} />
          <TextField label="商城分类 ID（可选）" value={typeof item.category_id === 'string' ? item.category_id : ''} maxLength={64} placeholder="填写后点击直达该分类" onChange={(value) => update('category_id', value)} />
          {itemLink('items', item, index)}
        </Card>
      })}
      <Button type="dashed" block disabled={listProp('items').length >= 8} onClick={() => setProp('items', [...listProp('items'), { label: '新分类', link_type: 'products' }])}>新增分类</Button>
    </>}

    {section.type === 'coupon' && <>
      <TextField label="区块标题" value={stringProp('title')} maxLength={20} onChange={(value) => setProp('title', value)} />
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>数据来源</FieldLabel>
        <Select
          style={{ width: '100%' }}
          value={stringProp('source', 'manual')}
          options={[{ value: 'manual', label: '手动配置（展示 + 跳转）' }, { value: 'center', label: '优惠券中心（展示 + 直接领取）' }]}
          onChange={(value) => setProp('source', value)}
        />
      </div>
      {stringProp('source', 'manual') === 'center'
        ? <><NumberField label="展示数量" min={1} max={6} value={numberProp('limit', 3)} onChange={(value) => setProp('limit', value)} />
          <Typography.Text type="secondary">读取优惠券中心的可领取模板，按钮会直接调用领取接口；用户未登录时跳转登录。</Typography.Text></>
        : <>
          {listProp('items').map((item, index) => {
            const update = (key: string, value: unknown) => setProp('items', listProp('items').map((entry, entryIndex) => entryIndex === index ? { ...entry, [key]: value } : entry))
            const text = (key: string, fallback = '') => typeof item[key] === 'string' ? item[key] as string : fallback
            return <Card key={index} size="small" title={`优惠券 ${index + 1}`} extra={<Button danger size="small" onClick={() => setProp('items', listProp('items').filter((_, entryIndex) => entryIndex !== index))}>删除</Button>}>
              <TextField label="优惠券名称" value={text('title')} maxLength={16} onChange={(value) => update('title', value)} />
              <TextField label="优惠额度" value={text('value_text')} maxLength={8} placeholder="如 ¥10 / 8 折" onChange={(value) => update('value_text', value)} />
              <TextField label="使用条件" value={text('condition')} maxLength={20} placeholder="如 满 50 元可用" onChange={(value) => update('condition', value)} />
              <TextField label="按钮文字" value={text('button_text')} maxLength={10} onChange={(value) => update('button_text', value)} />
              {itemLink('items', item, index)}
            </Card>
          })}
          <Button type="dashed" block disabled={listProp('items').length >= 6} onClick={() => setProp('items', [...listProp('items'), { title: '新优惠券', value_text: '¥10', condition: '满 50 元可用', button_text: '立即领取', link_type: 'products' }])}>新增优惠券</Button>
        </>}
    </>}

    {section.type === 'floating_box' && <>
      <ImageField label="悬浮图片" value={stringProp('image_url')} onChange={(value) => setProp('image_url', value)} />
      <TextField label="图片为空时的文字" value={stringProp('icon_text')} maxLength={2} onChange={(value) => setProp('icon_text', value)} />
      <NumberField label="距底部距离（rpx）" min={80} max={400} value={numberProp('bottom_rpx', 180)} onChange={(value) => setProp('bottom_rpx', value)} />
      {sectionLink('none')}
    </>}

    {section.type === 'page_title' && <>
      <TextField label="标题" value={stringProp('title')} maxLength={30} onChange={(value) => setProp('title', value)} />
      <TextField label="副标题" value={stringProp('subtitle')} maxLength={60} onChange={(value) => setProp('subtitle', value)} />
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>对齐方式</FieldLabel>
        <Select style={{ width: '100%' }} value={stringProp('align', 'left')} options={[{ value: 'left', label: '左对齐' }, { value: 'center', label: '居中' }]} onChange={(value) => setProp('align', value)} />
      </div>
    </>}

    {section.type === 'list_nav' && <>
      {listProp('items').map((item, index) => {
        const update = (key: string, value: unknown) => setProp('items', listProp('items').map((entry, entryIndex) => entryIndex === index ? { ...entry, [key]: value } : entry))
        const text = (key: string, fallback = '') => typeof item[key] === 'string' ? item[key] as string : fallback
        return <Card key={index} size="small" title={`入口 ${index + 1}`} extra={<Button danger size="small" onClick={() => setProp('items', listProp('items').filter((_, entryIndex) => entryIndex !== index))}>删除</Button>}>
          <ImageField label="图标" value={text('icon_url')} onChange={(value) => update('icon_url', value)} />
          <TextField label="标题" value={text('title')} maxLength={20} onChange={(value) => update('title', value)} />
          <TextField label="描述" value={text('subtitle')} maxLength={40} onChange={(value) => update('subtitle', value)} />
          {itemLink('items', item, index)}
        </Card>
      })}
      <Button type="dashed" block disabled={listProp('items').length >= 6} onClick={() => setProp('items', [...listProp('items'), { icon_url: '', title: '新入口', subtitle: '', link_type: 'none' }])}>新增入口</Button>
    </>}

    {section.type === 'tag_group' && <>
      <TextField label="区块标题" value={stringProp('title')} maxLength={20} onChange={(value) => setProp('title', value)} />
      {listProp('items').map((item, index) => {
        const update = (key: string, value: unknown) => setProp('items', listProp('items').map((entry, entryIndex) => entryIndex === index ? { ...entry, [key]: value } : entry))
        return <Card key={index} size="small" title={`标签 ${index + 1}`} extra={<Button danger size="small" onClick={() => setProp('items', listProp('items').filter((_, entryIndex) => entryIndex !== index))}>删除</Button>}>
          <TextField label="标签文字" value={typeof item.label === 'string' ? item.label : ''} maxLength={12} onChange={(value) => update('label', value)} />
          {itemLink('items', item, index)}
        </Card>
      })}
      <Button type="dashed" block disabled={listProp('items').length >= 10} onClick={() => setProp('items', [...listProp('items'), { label: '新标签', link_type: 'none' }])}>新增标签</Button>
    </>}

    {section.type === 'image_group' && <>
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>每行列数</FieldLabel>
        <Select style={{ width: '100%' }} value={numberProp('columns', 2)} options={[{ value: 2, label: '两列' }, { value: 3, label: '三列' }]} onChange={(value) => setProp('columns', value)} />
      </div>
      {listProp('items').map((item, index) => {
        const update = (key: string, value: unknown) => setProp('items', listProp('items').map((entry, entryIndex) => entryIndex === index ? { ...entry, [key]: value } : entry))
        return <Card key={index} size="small" title={`图片 ${index + 1}`} extra={<Button danger size="small" onClick={() => setProp('items', listProp('items').filter((_, entryIndex) => entryIndex !== index))}>删除</Button>}>
          <ImageField label="图片" value={typeof item.image_url === 'string' ? item.image_url : ''} onChange={(value) => update('image_url', value)} />
          {itemLink('items', item, index)}
        </Card>
      })}
      <Button type="dashed" block disabled={listProp('items').length >= 9} onClick={() => setProp('items', [...listProp('items'), { image_url: '', link_type: 'none' }])}>新增图片</Button>
    </>}

    {section.type === 'button_group' && <>
      {listProp('items').map((item, index) => {
        const update = (key: string, value: unknown) => setProp('items', listProp('items').map((entry, entryIndex) => entryIndex === index ? { ...entry, [key]: value } : entry))
        return <Card key={index} size="small" title={`按钮 ${index + 1}`} extra={<Button danger size="small" onClick={() => setProp('items', listProp('items').filter((_, entryIndex) => entryIndex !== index))}>删除</Button>}>
          <TextField label="按钮文字" value={typeof item.label === 'string' ? item.label : ''} maxLength={10} onChange={(value) => update('label', value)} />
          {itemLink('items', item, index)}
        </Card>
      })}
      <Button type="dashed" block disabled={listProp('items').length >= 3} onClick={() => setProp('items', [...listProp('items'), { label: '新按钮', link_type: 'none' }])}>新增按钮</Button>
    </>}

    {section.type === 'divider' && <>
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>线条样式</FieldLabel>
        <Select style={{ width: '100%' }} value={stringProp('line_style', 'solid')} options={[{ value: 'solid', label: '实线' }, { value: 'dashed', label: '虚线' }]} onChange={(value) => setProp('line_style', value)} />
      </div>
      <ColorField label="线条颜色" value={stringProp('color')} onChange={(value) => setProp('color', value)} />
    </>}

    {section.type === 'activity_group' && <>
      <TextField label="区块标题" value={stringProp('title')} maxLength={20} onChange={(value) => setProp('title', value)} />
      {listProp('items').map((item, index) => {
        const update = (key: string, value: unknown) => setProp('items', listProp('items').map((entry, entryIndex) => entryIndex === index ? { ...entry, [key]: value } : entry))
        const text = (key: string, fallback = '') => typeof item[key] === 'string' ? item[key] as string : fallback
        return <Card key={index} size="small" title={`活动 ${index + 1}`} extra={<Button danger size="small" onClick={() => setProp('items', listProp('items').filter((_, entryIndex) => entryIndex !== index))}>删除</Button>}>
          <ImageField label="活动图片" value={text('image_url')} onChange={(value) => update('image_url', value)} />
          <TextField label="活动标题" value={text('title')} maxLength={20} onChange={(value) => update('title', value)} />
          <TextField label="活动说明" value={text('subtitle')} maxLength={40} onChange={(value) => update('subtitle', value)} />
          {itemLink('items', item, index)}
        </Card>
      })}
      <Button type="dashed" block disabled={listProp('items').length >= 4} onClick={() => setProp('items', [...listProp('items'), { image_url: '', title: '新活动', subtitle: '', link_type: 'none' }])}>新增活动</Button>
    </>}

    {section.type === 'member_card' && <>
      <TextField label="标题" value={stringProp('title')} maxLength={20} onChange={(value) => setProp('title', value)} />
      <TextField label="描述" value={stringProp('description')} maxLength={60} onChange={(value) => setProp('description', value)} />
      <TextField label="按钮文字" value={stringProp('button_text')} maxLength={10} onChange={(value) => setProp('button_text', value)} />
      {sectionLink('none')}
    </>}

    {section.type === 'cart_entry' && <>
      <TextField label="标题" value={stringProp('title')} maxLength={20} onChange={(value) => setProp('title', value)} />
      <TextField label="描述" value={stringProp('description')} maxLength={60} onChange={(value) => setProp('description', value)} />
      <TextField label="按钮文字" value={stringProp('button_text')} maxLength={10} onChange={(value) => setProp('button_text', value)} />
    </>}

    {section.type === 'qr_code' && <>
      <ImageField label="二维码图片" value={stringProp('image_url')} onChange={(value) => setProp('image_url', value)} />
      <TextField label="标题" value={stringProp('title')} maxLength={20} onChange={(value) => setProp('title', value)} />
      <TextField label="描述" value={stringProp('description')} maxLength={60} onChange={(value) => setProp('description', value)} />
    </>}

    {section.type === 'location_search' && <>
      <TextField label="校区文字" value={stringProp('campus_text')} maxLength={12} onChange={(value) => setProp('campus_text', value)} />
      <TextField label="搜索占位文案" value={stringProp('placeholder')} maxLength={20} onChange={(value) => setProp('placeholder', value)} />
      {sectionLink('products')}
    </>}

    {section.type === 'order_marquee' && <>
      <TextField label="图标文字" value={stringProp('icon_text')} maxLength={2} onChange={(value) => setProp('icon_text', value)} />
      {listProp('items').map((item, index) => <Card key={index} size="small" title={`动态 ${index + 1}`} extra={<Button danger size="small" onClick={() => setProp('items', listProp('items').filter((_, entryIndex) => entryIndex !== index))}>删除</Button>}>
        <TextField label="动态文字" value={typeof item.text === 'string' ? item.text : ''} maxLength={40} onChange={(value) => setProp('items', listProp('items').map((entry, entryIndex) => entryIndex === index ? { ...entry, text: value } : entry))} />
      </Card>)}
      <Button type="dashed" block disabled={listProp('items').length >= 8} onClick={() => setProp('items', [...listProp('items'), { text: '新的动态播报' }])}>新增动态</Button>
      {sectionLink('none')}
      <NumberField label="滚动速度（1 慢 – 5 快）" min={1} max={5} value={numberProp('speed', 3)} onChange={(value) => setProp('speed', value)} />
      <ColorField label="弹幕背景色" value={stringProp('bg_color', '#FFF8E8')} onChange={(value) => setProp('bg_color', value)} />
      <ColorField label="弹幕文字颜色" value={stringProp('text_color', '#8A6A1F')} onChange={(value) => setProp('text_color', value)} />
      <NumberField label="整体透明度（20–100）" min={20} max={100} value={numberProp('opacity', 100)} onChange={(value) => setProp('opacity', value)} />
    </>}

    {section.type === 'video' && <>
      <TextField label="视频地址" value={stringProp('video_url')} maxLength={500} placeholder="https://…（mp4）" onChange={(value) => setProp('video_url', value)} />
      <ImageField label="视频封面" value={stringProp('poster_url')} onChange={(value) => setProp('poster_url', value)} />
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>视频比例</FieldLabel>
        <Select style={{ width: '100%' }} value={stringProp('ratio', 'auto')} options={[{ value: 'auto', label: '按高度设置' }, { value: '16:9', label: '16 : 9' }, { value: '4:3', label: '4 : 3' }, { value: '1:1', label: '1 : 1' }]} onChange={(value) => setProp('ratio', value)} />
      </div>
      <NumberField label="播放器高度（rpx）" min={180} max={600} value={numberProp('height_rpx', 220)} onChange={(value) => setProp('height_rpx', value)} />
    </>}

    {section.type === 'tab_nav' && <>
      <ColorField label="激活项颜色" value={stringProp('active_color', '#0BBF63')} onChange={(value) => setProp('active_color', value)} />
      <ColorField label="未激活项底色" value={stringProp('background_color', '#F2F4F8')} onChange={(value) => setProp('background_color', value)} />
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 10 }}>
        <span>滚动时吸顶</span>
        <Switch checked={props.sticky === true} onChange={(checked) => setProp('sticky', checked)} />
      </div>
      {listProp('items').map((item, index) => {
        const update = (key: string, value: unknown) => setProp('items', listProp('items').map((entry, entryIndex) => entryIndex === index ? { ...entry, [key]: value } : entry))
        return <Card key={index} size="small" title={`选项卡 ${index + 1}`} extra={<Button danger size="small" onClick={() => setProp('items', listProp('items').filter((_, entryIndex) => entryIndex !== index))}>删除</Button>}>
          <TextField label="文字" value={typeof item.label === 'string' ? item.label : ''} maxLength={8} onChange={(value) => update('label', value)} />
          {itemLink('items', item, index)}
        </Card>
      })}
      <Button type="dashed" block disabled={listProp('items').length >= 6} onClick={() => setProp('items', [...listProp('items'), { label: '新选项', link_type: 'none' }])}>新增选项卡</Button>
    </>}

    {section.type === 'ad_banner' && <>
      <ImageField label="广告图片" value={stringProp('image_url')} onChange={(value) => setProp('image_url', value)} />
      {sectionLink('none')}
      <TextField label="自定义跳转地址" value={stringProp('link_value')} maxLength={255} placeholder="可留空" onChange={(value) => setProp('link_value', value)} />
      <NumberField label="图片高度（rpx）" min={80} max={600} value={numberProp('height_rpx', 160)} onChange={(value) => setProp('height_rpx', value)} />
      <Space><Switch checked={props.show_badge !== false} onChange={(checked) => setProp('show_badge', checked)} /><span>显示“广告”角标</span></Space>
    </>}

    {section.type === 'image_showcase' && <>
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>大图位置</FieldLabel>
        <Select style={{ width: '100%' }} value={stringProp('layout', 'left')} options={[{ value: 'left', label: '左侧大图' }, { value: 'right', label: '右侧大图' }]} onChange={(value) => setProp('layout', value)} />
      </div>
      {listProp('items').slice(0, 3).map((item, index) => {
        const update = (key: string, value: unknown) => setProp('items', listProp('items').map((entry, entryIndex) => entryIndex === index ? { ...entry, [key]: value } : entry))
        return <Card key={index} size="small" title={`${index === 0 ? '大图' : `小图 ${index}`}`}>
          <ImageField label="图片" value={typeof item.image_url === 'string' ? item.image_url : ''} onChange={(value) => update('image_url', value)} />
          <TextField label="角标文字" value={typeof item.title === 'string' ? item.title : ''} maxLength={16} onChange={(value) => update('title', value)} />
          {itemLink('items', item, index)}
        </Card>
      })}
      <Typography.Text type="secondary">固定 3 张：第 1 张为大图，第 2、3 张为小图。</Typography.Text>
    </>}

    {section.type === 'notice_bar' && <>
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>提示类型</FieldLabel>
        <Select style={{ width: '100%' }} value={stringProp('tone', 'warning')} options={[{ value: 'info', label: '信息' }, { value: 'warning', label: '警告' }, { value: 'success', label: '成功' }, { value: 'normal', label: '正常' }]} onChange={(value) => setProp('tone', value)} />
      </div>
      <TextField label="标题" value={stringProp('title')} maxLength={20} onChange={(value) => setProp('title', value)} />
      <TextField label="内容" value={stringProp('content')} maxLength={80} onChange={(value) => setProp('content', value)} />
      {sectionLink('none')}
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 10 }}>
        <span>显示左侧图标</span>
        <Switch checked={props.show_icon !== false} onChange={(checked) => setProp('show_icon', checked)} />
      </div>
      <NumberField label="标题字号（rpx）" min={22} max={36} value={numberProp('title_size_rpx', 26)} onChange={(value) => setProp('title_size_rpx', value)} />
      <NumberField label="内容字号（rpx）" min={20} max={32} value={numberProp('content_size_rpx', 22)} onChange={(value) => setProp('content_size_rpx', value)} />
    </>}

    {section.type === 'hot_tags' && <>
      <TextField label="区块标题" value={stringProp('title')} maxLength={20} onChange={(value) => setProp('title', value)} />
      {listProp('items').map((item, index) => {
        const update = (key: string, value: unknown) => setProp('items', listProp('items').map((entry, entryIndex) => entryIndex === index ? { ...entry, [key]: value } : entry))
        return <Card key={index} size="small" title={`标签 ${index + 1}`} extra={<Button danger size="small" onClick={() => setProp('items', listProp('items').filter((_, entryIndex) => entryIndex !== index))}>删除</Button>}>
          <TextField label="标签文字" value={typeof item.label === 'string' ? item.label : ''} maxLength={12} onChange={(value) => update('label', value)} />
          {itemLink('items', item, index)}
          <Space><Switch checked={item.hot === true} onChange={(checked) => update('hot', checked)} /><span>显示 HOT 标记</span></Space>
        </Card>
      })}
      <Button type="dashed" block disabled={listProp('items').length >= 10} onClick={() => setProp('items', [...listProp('items'), { label: '新标签', link_type: 'none', hot: false }])}>新增标签</Button>
    </>}

    {section.type === 'title_bar' && <>
      <TextField label="标题" value={stringProp('title')} maxLength={20} onChange={(value) => setProp('title', value)} />
      <TextField label="副标题" value={stringProp('subtitle')} maxLength={40} onChange={(value) => setProp('subtitle', value)} />
      <TextField label="右侧文字" value={stringProp('more_text')} maxLength={8} onChange={(value) => setProp('more_text', value)} />
      {sectionLink('none')}
      <NumberField label="标题字号（rpx）" min={26} max={40} value={numberProp('title_size_rpx', 32)} onChange={(value) => setProp('title_size_rpx', value)} />
      <ColorField label="标题颜色" value={stringProp('title_color', '#1F2937')} onChange={(value) => setProp('title_color', value)} />
      <ColorField label="右侧文字颜色" value={stringProp('more_color', '#0BBF63')} onChange={(value) => setProp('more_color', value)} />
    </>}

    {section.type === 'tile_ad' && <>
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>拼贴布局</FieldLabel>
        <Select style={{ width: '100%' }} value={stringProp('layout', 'big-left')} options={[{ value: 'big-left', label: '左大右二' }, { value: 'big-right', label: '右大左二' }, { value: 'three', label: '三列等宽' }]} onChange={(value) => setProp('layout', value)} />
      </div>
      <NumberField label="圆角（rpx）" min={0} max={32} value={numberProp('radius_rpx', 12)} onChange={(value) => setProp('radius_rpx', value)} />
      <NumberField label="瓷片间距（rpx）" min={0} max={24} value={numberProp('gap_rpx', 8)} onChange={(value) => setProp('gap_rpx', value)} />
      <NumberField label="主标题字号（rpx）" min={24} max={40} value={numberProp('title_size_rpx', 30)} onChange={(value) => setProp('title_size_rpx', value)} />
      <ColorField label="主标题颜色" value={stringProp('title_color', '#FFFFFF')} onChange={(value) => setProp('title_color', value)} />
      <NumberField label="副标题字号（rpx）" min={20} max={30} value={numberProp('subtitle_size_rpx', 22)} onChange={(value) => setProp('subtitle_size_rpx', value)} />
      <ColorField label="副标题颜色" value={stringProp('subtitle_color', '#F2F4F8')} onChange={(value) => setProp('subtitle_color', value)} />
      <ColorField label="标签底色" value={stringProp('tag_bg', '#0BBF63')} onChange={(value) => setProp('tag_bg', value)} />
      <ColorField label="标签文字颜色" value={stringProp('tag_color', '#FFFFFF')} onChange={(value) => setProp('tag_color', value)} />
      {listProp('items').slice(0, 3).map((item, index) => {
        const update = (key: string, value: unknown) => setProp('items', listProp('items').map((entry, entryIndex) => entryIndex === index ? { ...entry, [key]: value } : entry))
        const text = (key: string, fallback = '') => typeof item[key] === 'string' ? item[key] as string : fallback
        return <Card key={index} size="small" title={index === 0 ? '瓷片 1（大图）' : `瓷片 ${index + 1}`}>
          <ImageField label="瓷片图片" value={text('image_url')} onChange={(value) => update('image_url', value)} />
          <TextField label="主标题" value={text('title')} maxLength={16} onChange={(value) => update('title', value)} />
          <TextField label="副标题" value={text('subtitle')} maxLength={24} onChange={(value) => update('subtitle', value)} />
          <TextField label="标签（可留空）" value={text('tag')} maxLength={6} onChange={(value) => update('tag', value)} />
          {itemLink('items', item, index)}
        </Card>
      })}
      <Typography.Text type="secondary">固定 3 块瓷片：第 1 块为大图，第 2、3 块为小图；三列等宽时三块同尺寸。</Typography.Text>
    </>}

    {section.type === 'popup' && <>
      <ImageField label="弹窗图片" value={stringProp('image_url')} onChange={(value) => setProp('image_url', value)} />
      <TextField label="标题" value={stringProp('title')} maxLength={20} onChange={(value) => setProp('title', value)} />
      <TextField label="内容" value={stringProp('content')} maxLength={60} textarea onChange={(value) => setProp('content', value)} />
      <TextField label="按钮文字" value={stringProp('button_text')} maxLength={10} onChange={(value) => setProp('button_text', value)} />
      {sectionLink('none')}
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>展示频次</FieldLabel>
        <Select style={{ width: '100%' }} value={stringProp('frequency', 'daily')} options={[{ value: 'once', label: '仅展示一次' }, { value: 'daily', label: '每天一次' }, { value: 'every', label: '每次进入' }]} onChange={(value) => setProp('frequency', value)} />
      </div>
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 10 }}>
        <span>允许关闭</span>
        <Switch checked={props.closable !== false} onChange={(checked) => setProp('closable', checked)} />
      </div>
      <NumberField label="弹窗宽度（rpx）" min={480} max={660} value={numberProp('width_rpx', 560)} onChange={(value) => setProp('width_rpx', value)} />
      <NumberField label="弹窗圆角（rpx）" min={0} max={32} value={numberProp('radius_rpx', 20)} onChange={(value) => setProp('radius_rpx', value)} />
    </>}

    {section.type === 'brand_card' && <>
      <TextField label="Logo 文字（图片为空时显示）" value={stringProp('logo_text')} maxLength={4} onChange={(value) => setProp('logo_text', value)} />
      <ImageField label="Logo 图片" value={stringProp('logo_url')} onChange={(value) => setProp('logo_url', value)} />
      <TextField label="品牌名称" value={stringProp('name')} maxLength={20} onChange={(value) => setProp('name', value)} />
      <TextField label="品牌标语" value={stringProp('caption')} maxLength={40} onChange={(value) => setProp('caption', value)} />
      {sectionLink('none')}
    </>}

    {section.type === 'point_card' && <>
      <TextField label="积分标签" value={stringProp('points_label')} maxLength={12} onChange={(value) => setProp('points_label', value)} />
      <TextField label="签到按钮文字" value={stringProp('sign_button_text')} maxLength={10} onChange={(value) => setProp('sign_button_text', value)} />
      {sectionLink('assets')}
    </>}

    {section.type === 'recommendation_card' && <>
      <TextField label="区块标题" value={stringProp('section_title')} maxLength={20} onChange={(value) => setProp('section_title', value)} />
      <TextField label="区块副标题" value={stringProp('section_subtitle')} maxLength={40} onChange={(value) => setProp('section_subtitle', value)} />
      <TextField label="推荐卡标题" value={stringProp('title')} maxLength={30} onChange={(value) => setProp('title', value)} />
      <TextField label="推荐卡描述" value={stringProp('description')} maxLength={120} textarea onChange={(value) => setProp('description', value)} />
      <TextField label="标签文字" value={stringProp('tag')} maxLength={6} onChange={(value) => setProp('tag', value)} />
      <TextField label="奖励文案" value={stringProp('reward_text')} maxLength={20} onChange={(value) => setProp('reward_text', value)} />
      <TextField label="时长文案" value={stringProp('time_text')} maxLength={12} onChange={(value) => setProp('time_text', value)} />
      <TextField label="图标文字" value={stringProp('icon_text')} maxLength={2} onChange={(value) => setProp('icon_text', value)} />
      <ImageField label="图标图片" value={stringProp('icon_url')} onChange={(value) => setProp('icon_url', value)} />
      <ImageField label="背景图片" value={stringProp('background_url')} onChange={(value) => setProp('background_url', value)} />
      {sectionLink('tasks')}
    </>}

    {section.type === 'product_section' && <>
      <TextField label="区块标题" value={stringProp('section_title')} maxLength={20} onChange={(value) => setProp('section_title', value)} />
      <TextField label="区块副标题" value={stringProp('section_subtitle')} maxLength={40} onChange={(value) => setProp('section_subtitle', value)} />
      {listProp('cards').map((item, index) => {
        const update = (key: string, value: unknown) => setProp('cards', listProp('cards').map((entry, entryIndex) => entryIndex === index ? { ...entry, [key]: value } : entry))
        const text = (key: string, fallback = '') => typeof item[key] === 'string' ? item[key] as string : fallback
        return <Card key={index} size="small" title={`兑换卡 ${index + 1}`}>
          <TextField label="眉标" value={text('eyebrow')} maxLength={8} onChange={(value) => update('eyebrow', value)} />
          <TextField label="标题" value={text('title')} maxLength={12} onChange={(value) => update('title', value)} />
          <TextField label="价格文案" value={text('price_text')} maxLength={12} onChange={(value) => update('price_text', value)} />
          <div style={{ marginBottom: 12 }}>
            <FieldLabel>配色</FieldLabel>
            <Select style={{ width: '100%' }} value={text('tone', 'blue')} options={[{ value: 'blue', label: '蓝' }, { value: 'warm', label: '暖黄' }, { value: 'green', label: '绿' }, { value: 'orange', label: '橙' }]} onChange={(value) => update('tone', value)} />
          </div>
          <ImageField label="卡片图片" value={text('image_url')} onChange={(value) => update('image_url', value)} />
          <ImageField label="背景图片" value={text('background_url')} onChange={(value) => update('background_url', value)} />
          {itemLink('cards', item, index, 'products')}
        </Card>
      })}
    </>}

    {section.type === 'trust_card' && <>
      <TextField label="标题" value={stringProp('title')} maxLength={30} onChange={(value) => setProp('title', value)} />
      <TextField label="描述" value={stringProp('description')} maxLength={120} textarea onChange={(value) => setProp('description', value)} />
      <ImageField label="图标图片" value={stringProp('icon_url')} onChange={(value) => setProp('icon_url', value)} />
      <ImageField label="背景图片" value={stringProp('background_url')} onChange={(value) => setProp('background_url', value)} />
      {sectionLink('assets')}
    </>}

    {section.type === 'today_topic' && <>
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>内容来源</FieldLabel>
        <Select style={{ width: '100%' }} value={stringProp('data_source', 'topic')} options={[{ value: 'topic', label: '读取后台当前话题' }, { value: 'manual', label: '手动填写' }]} onChange={(value) => setProp('data_source', value)} />
      </div>
      {stringProp('data_source', 'topic') === 'topic'
        ? <Typography.Text type="secondary" style={{ display: 'block', marginBottom: 12 }}>自动读取「社区内容 → 今日话题」中当前生效的话题，标题、背景图与参与人数以话题后台为准；话题缺失时回退到下方手动内容。</Typography.Text>
        : null}
      <TextField label="左上角标签" value={stringProp('tag_text', '今日话题')} maxLength={16} onChange={(value) => setProp('tag_text', value)} />
      <TextField label="话题标题（支持换行）" value={stringProp('title')} maxLength={120} textarea onChange={(value) => setProp('title', value)} />
      <TextField label="右上角热度文案" value={stringProp('hot_text')} maxLength={24} placeholder="如 2.8万人在聊" onChange={(value) => setProp('hot_text', value)} />
      <TextField label="参与者说明" value={stringProp('subtitle')} maxLength={120} placeholder="如 校园日常 · 逛学校" onChange={(value) => setProp('subtitle', value)} />
      <ImageField label="背景图片" value={stringProp('cover_url')} onChange={(value) => setProp('cover_url', value)} />
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>参与者头像（最多 3 张）</FieldLabel>
        <MediaGalleryInput
          value={(Array.isArray(props.avatars) ? props.avatars : [])
            .filter((url): url is string => typeof url === 'string' && url !== '')
            .map((url, index) => ({ url, alt: `头像 ${index + 1}`, sort_order: index }))}
          onChange={(images) => setProp('avatars', images.map((image) => image.url))}
          max={3}
          primaryLabel="头像 1"
          itemLabel="头像"
          helperText="话题有真实参与者时优先显示参与者头像；未配置时可上传最多 3 张头像补齐视觉效果。"
        />
      </div>
      <NumberField label="遮罩浓度（0–90）" min={0} max={90} value={numberProp('overlay_opacity', 45)} onChange={(value) => setProp('overlay_opacity', value)} />
      <NumberField label="横幅高度（rpx）" min={220} max={600} value={numberProp('height_rpx', 360)} onChange={(value) => setProp('height_rpx', value)} />
      <NumberField label="圆角（rpx）" min={0} max={48} value={numberProp('radius_rpx', 24)} onChange={(value) => setProp('radius_rpx', value)} />
      <Space style={{ marginBottom: 10 }}><Switch size="small" checked={props.show_avatars !== false} onChange={(checked) => setProp('show_avatars', checked)} /><span>显示参与者头像</span></Space>
      {sectionLink('community')}
    </>}

    {section.type === 'category_grid' && <>
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>每行列数</FieldLabel>
        <Select style={{ width: '100%' }} value={numberProp('columns', 6)} options={[3, 4, 5, 6].map((value) => ({ value, label: `${value} 列` }))} onChange={(value) => setProp('columns', value)} />
      </div>
      <NumberField label="色块尺寸（rpx）" min={56} max={120} value={numberProp('tile_size_rpx', 96)} onChange={(value) => setProp('tile_size_rpx', value)} />
      <NumberField label="色块圆角（rpx）" min={0} max={40} value={numberProp('radius_rpx', 22)} onChange={(value) => setProp('radius_rpx', value)} />
      <ColorField label="分类文字颜色" value={stringProp('label_color', '#3C4961')} onChange={(value) => setProp('label_color', value)} />
      {listProp('items').map((item, index) => {
        const update = (key: string, value: unknown) => setProp('items', listProp('items').map((entry, entryIndex) => entryIndex === index ? { ...entry, [key]: value } : entry))
        const text = (key: string, fallback = '') => typeof item[key] === 'string' ? item[key] as string : fallback
        return <Card key={index} size="small" title={`分类 ${index + 1}`} extra={<Button danger size="small" onClick={() => setProp('items', listProp('items').filter((_, entryIndex) => entryIndex !== index))}>删除</Button>}>
          <TextField label="分类名称" value={text('label')} maxLength={20} onChange={(value) => update('label', value)} />
          <TextField label="色块文字" value={text('mark')} maxLength={2} onChange={(value) => update('mark', value)} />
          <TextField label="数量文案" value={text('count_text')} maxLength={8} placeholder="如 1.2k" onChange={(value) => update('count_text', value)} />
          <div style={{ marginBottom: 12 }}>
            <FieldLabel>色块配色</FieldLabel>
            <Select style={{ width: '100%' }} value={text('tone', 'green')} options={[
              { value: 'green', label: '绿色' }, { value: 'blue', label: '蓝色' }, { value: 'orange', label: '橙色' },
              { value: 'violet', label: '紫色' }, { value: 'pink', label: '粉色' }, { value: 'cyan', label: '青色' },
              { value: 'yellow', label: '黄色' }, { value: 'gray', label: '灰色' },
            ]} onChange={(value) => update('tone', value)} />
          </div>
          <ImageField label="图标图片（可选）" value={text('icon_url')} onChange={(value) => update('icon_url', value)} />
          {itemLink('items', item, index, 'community')}
        </Card>
      })}
      <Button type="dashed" block onClick={() => setProp('items', [...listProp('items'), { label: '新分类', mark: '新', count_text: '0', tone: 'green', icon_url: '', link_type: 'community', link_value: '' }])}>新增分类</Button>
    </>}

    {section.type === 'hot_list' && <>
      <TextField label="区块标题" value={stringProp('title', '校园热榜')} maxLength={20} onChange={(value) => setProp('title', value)} />
      <TextField label="右侧更多文案" value={stringProp('more_text', '完整榜单')} maxLength={10} onChange={(value) => setProp('more_text', value)} />
      {sectionLink('community')}
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>榜单来源</FieldLabel>
        <Select style={{ width: '100%' }} value={stringProp('data_source', 'manual')} options={[{ value: 'manual', label: '手动填写' }, { value: 'posts', label: '读取社区热门帖子' }]} onChange={(value) => setProp('data_source', value)} />
      </div>
      {stringProp('data_source', 'manual') === 'posts' && <NumberField label="读取数量（1–10）" min={1} max={10} value={numberProp('limit', 4)} onChange={(value) => setProp('limit', value)} />}
      <Space style={{ marginBottom: 10 }}><Switch size="small" checked={props.show_heat !== false} onChange={(checked) => setProp('show_heat', checked)} /><span>显示热度值</span></Space>
      {stringProp('data_source', 'manual') === 'manual' && <>
        {listProp('items').map((item, index) => {
          const update = (key: string, value: unknown) => setProp('items', listProp('items').map((entry, entryIndex) => entryIndex === index ? { ...entry, [key]: value } : entry))
          const text = (key: string, fallback = '') => typeof item[key] === 'string' ? item[key] as string : fallback
          return <Card key={index} size="small" title={`榜单 ${index + 1}`} extra={<Button danger size="small" onClick={() => setProp('items', listProp('items').filter((_, entryIndex) => entryIndex !== index))}>删除</Button>}>
            <TextField label="榜单标题" value={text('title')} maxLength={60} onChange={(value) => update('title', value)} />
            <TextField label="标签文字（最多 2 字）" value={text('tag_text')} maxLength={2} placeholder="如 热 / 新 / 荐" onChange={(value) => update('tag_text', value)} />
            <div style={{ marginBottom: 12 }}>
              <FieldLabel>标签颜色</FieldLabel>
              <Select style={{ width: '100%' }} value={text('tag_tone', 'none')} options={[{ value: 'none', label: '不显示' }, { value: 'red', label: '红色' }, { value: 'green', label: '绿色' }, { value: 'purple', label: '紫色' }, { value: 'gray', label: '灰色' }]} onChange={(value) => update('tag_tone', value)} />
            </div>
            <TextField label="热度值" value={text('heat_text')} maxLength={12} placeholder="如 3.1w" onChange={(value) => update('heat_text', value)} />
            {itemLink('items', item, index, 'community')}
          </Card>
        })}
        <Button type="dashed" block onClick={() => setProp('items', [...listProp('items'), { title: '新的榜单内容', tag_text: '热', tag_tone: 'red', heat_text: '1w', link_type: 'community', link_value: '' }])}>新增榜单</Button>
      </>}
    </>}

    {section.type === 'identity_card' && <>
      <Space style={{ marginBottom: 10 }}>
        <Switch size="small" checked={stringProp('data_source') === 'current_user'} onChange={(checked) => setProp('data_source', checked ? 'current_user' : 'manual')} />
        <span>读取当前登录用户的学校/校区</span>
      </Space>
      <TextField label="学校名称" value={stringProp('school_text')} maxLength={30} onChange={(value) => setProp('school_text', value)} />
      <TextField label="校区 / 学院" value={stringProp('campus_text')} maxLength={20} onChange={(value) => setProp('campus_text', value)} />
      <TextField label="角色文字" value={stringProp('role_text')} maxLength={10} placeholder="如 学生 / 跑腿员" onChange={(value) => setProp('role_text', value)} />
      <TextField label="切换提示" value={stringProp('caption')} maxLength={10} placeholder="如 切换校区" onChange={(value) => setProp('caption', value)} />
      <Space style={{ marginBottom: 10 }}><Switch size="small" checked={props.show_switch !== false} onChange={(checked) => setProp('show_switch', checked)} /><span>显示切换入口</span></Space>
      <ImageField label="背景图片（可选）" value={stringProp('background_url')} onChange={(value) => setProp('background_url', value)} />
      {sectionLink('none')}
    </>}

    {section.type === 'circle_group' && <>
      <TextField label="区块标题" value={stringProp('title', '热门圈子')} maxLength={20} onChange={(value) => setProp('title', value)} />
      <TextField label="右侧更多文案" value={stringProp('more_text')} maxLength={10} onChange={(value) => setProp('more_text', value)} />
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>排列方式</FieldLabel>
        <Select style={{ width: '100%' }} value={stringProp('layout', 'scroll')} options={[{ value: 'scroll', label: '横向滑动' }, { value: 'grid', label: '网格排列' }]} onChange={(value) => setProp('layout', value)} />
      </div>
      {stringProp('layout', 'scroll') === 'grid' && <NumberField label="每行列数" min={2} max={4} value={numberProp('columns', 3)} onChange={(value) => setProp('columns', value)} />}
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>数据来源</FieldLabel>
        <Select style={{ width: '100%' }} value={stringProp('data_source', 'manual')} options={[{ value: 'manual', label: '手动配置圈子' }, { value: 'activity_categories', label: '读取校园搭子分类（真实活动数）' }]} onChange={(value) => setProp('data_source', value)} />
      </div>
      <NumberField label="最多展示（1–12）" min={1} max={12} value={numberProp('limit', 6)} onChange={(value) => setProp('limit', value)} />
      <Space style={{ marginBottom: 10 }}><Switch size="small" checked={props.show_members !== false} onChange={(checked) => setProp('show_members', checked)} /><span>显示成员数</span></Space>
      <Space style={{ marginBottom: 10 }}><Switch size="small" checked={props.show_join !== false} onChange={(checked) => setProp('show_join', checked)} /><span>显示加入按钮</span></Space>
      {stringProp('data_source', 'manual') === 'activity_categories'
        ? <Typography.Text type="secondary">将按「自习 / 拼车 / 拼单」等校园搭子分类展示，成员数显示为真实在招活动数，点击进入对应活动列表。</Typography.Text>
        : <>
          {listProp('items').map((item, index) => {
            const update = (key: string, value: unknown) => setProp('items', listProp('items').map((entry, entryIndex) => entryIndex === index ? { ...entry, [key]: value } : entry))
            const text = (key: string, fallback = '') => typeof item[key] === 'string' ? item[key] as string : fallback
            return <Card key={index} size="small" title={`圈子 ${index + 1}`} extra={<Button danger size="small" onClick={() => setProp('items', listProp('items').filter((_, entryIndex) => entryIndex !== index))}>删除</Button>}>
              <TextField label="圈子名称" value={text('name')} maxLength={20} onChange={(value) => update('name', value)} />
              <ImageField label="封面图片" value={text('cover_url')} onChange={(value) => update('cover_url', value)} />
              <TextField label="成员数文案" value={text('members_text')} maxLength={12} placeholder="如 1.2 万人" onChange={(value) => update('members_text', value)} />
              <Space><Switch size="small" checked={item.joined === true} onChange={(checked) => update('joined', checked)} /><span>已加入</span></Space>
              {itemLink('items', item, index, 'community')}
            </Card>
          })}
          <Button type="dashed" block onClick={() => setProp('items', [...listProp('items'), { id: '', name: '新圈子', cover_url: '', members_text: '0 人', joined: false, link_type: 'community', link_value: '' }])}>新增圈子</Button>
        </>}
    </>}

    {section.type === 'teamup_group' && <>
      <TextField label="区块标题" value={stringProp('title', '找搭子')} maxLength={20} onChange={(value) => setProp('title', value)} />
      <TextField label="区块副标题" value={stringProp('subtitle')} maxLength={40} onChange={(value) => setProp('subtitle', value)} />
      <TextField label="右侧更多文案" value={stringProp('more_text')} maxLength={10} onChange={(value) => setProp('more_text', value)} />
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>数据来源</FieldLabel>
        <Select style={{ width: '100%' }} value={stringProp('data_source', 'manual')} options={[{ value: 'manual', label: '手动填写招募' }, { value: 'activities', label: '读取校园搭子活动（真实报名）' }]} onChange={(value) => setProp('data_source', value)} />
      </div>
      {stringProp('data_source', 'manual') === 'activities' ? <>
        <div style={{ marginBottom: 12 }}>
          <FieldLabel>活动分类</FieldLabel>
          <Select style={{ width: '100%' }} value={stringProp('category')} options={[{ value: '', label: '全部分类' }, ...COMMUNITY_ACTIVITY_CATEGORIES]} onChange={(value) => setProp('category', value)} />
        </div>
        <NumberField label="最多展示（1–10）" min={1} max={10} value={numberProp('limit', 4)} onChange={(value) => setProp('limit', value)} />
        <Typography.Text type="secondary">展示社区中已审核、未开始的活动，报名人数与名额来自真实数据，点击进入活动详情报名。</Typography.Text>
      </> : <>
        <NumberField label="最多展示（1–10）" min={1} max={10} value={numberProp('limit', 4)} onChange={(value) => setProp('limit', value)} />
        {listProp('items').map((item, index) => {
          const update = (key: string, value: unknown) => setProp('items', listProp('items').map((entry, entryIndex) => entryIndex === index ? { ...entry, [key]: value } : entry))
          const text = (key: string, fallback = '') => typeof item[key] === 'string' ? item[key] as string : fallback
          return <Card key={index} size="small" title={`招募 ${index + 1}`} extra={<Button danger size="small" onClick={() => setProp('items', listProp('items').filter((_, entryIndex) => entryIndex !== index))}>删除</Button>}>
            <TextField label="招募标题" value={text('title')} maxLength={30} onChange={(value) => update('title', value)} />
            <ImageField label="封面图片" value={text('cover_url')} onChange={(value) => update('cover_url', value)} />
            <TextField label="类型标签" value={text('tag_text')} maxLength={6} placeholder="如 自习 / 拼车" onChange={(value) => update('tag_text', value)} />
            <NumberField label="已加入人数" min={0} max={999} value={typeof item.joined === 'number' ? item.joined : 0} onChange={(value) => update('joined', value)} />
            <NumberField label="目标人数" min={1} max={999} value={typeof item.quota === 'number' ? item.quota : 10} onChange={(value) => update('quota', value)} />
            <TextField label="截止文案" value={text('deadline_text')} maxLength={20} placeholder="如 今晚 18:00 截止" onChange={(value) => update('deadline_text', value)} />
            {itemLink('items', item, index, 'tasks')}
          </Card>
        })}
        <Button type="dashed" block onClick={() => setProp('items', [...listProp('items'), { title: '新的招募', cover_url: '', tag_text: '搭子', joined: 1, quota: 6, deadline_text: '今晚截止', link_type: 'tasks', link_value: '' }])}>新增招募</Button>
      </>}
    </>}

    {section.type === 'provider_group' && <>
      <TextField label="区块标题" value={stringProp('title', '附近的服务者')} maxLength={20} onChange={(value) => setProp('title', value)} />
      <TextField label="区块副标题" value={stringProp('subtitle')} maxLength={40} onChange={(value) => setProp('subtitle', value)} />
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>数据来源</FieldLabel>
        <Select style={{ width: '100%' }} value={stringProp('data_source', 'manual')} options={[{ value: 'manual', label: '手动填写服务者' }, { value: 'providers', label: '读取本校在岗跑腿员（真实单量）' }]} onChange={(value) => setProp('data_source', value)} />
      </div>
      <NumberField label="最多展示（1–10）" min={1} max={10} value={numberProp('limit', 6)} onChange={(value) => setProp('limit', value)} />
      <Space style={{ marginBottom: 10 }}><Switch size="small" checked={props.show_credit !== false} onChange={(checked) => setProp('show_credit', checked)} /><span>显示信用标签</span></Space>
      <Space style={{ marginBottom: 10 }}><Switch size="small" checked={props.show_photos !== false} onChange={(checked) => setProp('show_photos', checked)} /><span>显示实拍图</span></Space>
      {stringProp('data_source', 'manual') === 'providers'
        ? <Typography.Text type="secondary">读取当前校区已审核通过、状态正常的跑腿员，完成单量为真实统计；点击进入该用户主页联系。</Typography.Text>
        : <>
          {listProp('items').map((item, index) => {
            const update = (key: string, value: unknown) => setProp('items', listProp('items').map((entry, entryIndex) => entryIndex === index ? { ...entry, [key]: value } : entry))
            const text = (key: string, fallback = '') => typeof item[key] === 'string' ? item[key] as string : fallback
            const badges = Array.isArray(item.badges) ? (item.badges as unknown[]).filter((badge): badge is string => typeof badge === 'string').join(' / ') : ''
            return <Card key={index} size="small" title={`服务者 ${index + 1}`} extra={<Button danger size="small" onClick={() => setProp('items', listProp('items').filter((_, entryIndex) => entryIndex !== index))}>删除</Button>}>
              <ImageField label="头像" value={text('avatar_url')} onChange={(value) => update('avatar_url', value)} />
              <TextField label="昵称" value={text('name')} maxLength={20} onChange={(value) => update('name', value)} />
              <TextField label="完成量与经验" value={text('meta_text')} maxLength={40} placeholder="如 已完成 86 单 · 2 年经验" onChange={(value) => update('meta_text', value)} />
              <TextField label="信用标签（用 / 分隔）" value={badges} maxLength={60} placeholder="实名 / 官方认证 / 好评 98%" onChange={(value) => update('badges', value.split(/[/,，]/).map((entry) => entry.trim()).filter(Boolean))} />
              <TextField label="起步价文案" value={text('price_text')} maxLength={12} placeholder="如 ¥15 起" onChange={(value) => update('price_text', value)} />
              {itemLink('items', item, index, 'tasks')}
            </Card>
          })}
          <Button type="dashed" block onClick={() => setProp('items', [...listProp('items'), { avatar_url: '', name: '新同学', meta_text: '已完成 0 单', badges: ['实名'], price_text: '¥10 起', link_type: 'tasks', link_value: '' }])}>新增服务者</Button>
        </>}
    </>}

    {section.type === 'service_grid' && <>
      <TextField label="区块标题" value={stringProp('title', '校园服务')} maxLength={20} onChange={(value) => setProp('title', value)} />
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>每行列数</FieldLabel>
        <Select style={{ width: '100%' }} value={numberProp('columns', 4)} options={[3, 4, 5].map((value) => ({ value, label: `${value} 列` }))} onChange={(value) => setProp('columns', value)} />
      </div>
      <NumberField label="图标尺寸（rpx）" min={56} max={120} value={numberProp('icon_size_rpx', 84)} onChange={(value) => setProp('icon_size_rpx', value)} />
      {listProp('items').map((item, index) => {
        const update = (key: string, value: unknown) => setProp('items', listProp('items').map((entry, entryIndex) => entryIndex === index ? { ...entry, [key]: value } : entry))
        const text = (key: string, fallback = '') => typeof item[key] === 'string' ? item[key] as string : fallback
        return <Card key={index} size="small" title={`服务 ${index + 1}`} extra={<Button danger size="small" onClick={() => setProp('items', listProp('items').filter((_, entryIndex) => entryIndex !== index))}>删除</Button>}>
          <TextField label="服务名称" value={text('label')} maxLength={8} onChange={(value) => update('label', value)} />
          <TextField label="说明文字" value={text('note')} maxLength={10} placeholder="如 15 分钟 / 就近采购" onChange={(value) => update('note', value)} />
          <TextField label="图标文字" value={text('mark')} maxLength={2} onChange={(value) => update('mark', value)} />
          <div style={{ marginBottom: 12 }}>
            <FieldLabel>图标配色</FieldLabel>
            <Select style={{ width: '100%' }} value={text('tone', 'green')} options={[
              { value: 'green', label: '绿色' }, { value: 'blue', label: '蓝色' }, { value: 'orange', label: '橙色' },
              { value: 'violet', label: '紫色' }, { value: 'pink', label: '粉色' }, { value: 'cyan', label: '青色' },
            ]} onChange={(value) => update('tone', value)} />
          </div>
          <ImageField label="图标图片（可选）" value={text('icon_url')} onChange={(value) => update('icon_url', value)} />
          {itemLink('items', item, index, 'tasks')}
        </Card>
      })}
      <Button type="dashed" block onClick={() => setProp('items', [...listProp('items'), { label: '新服务', note: '', mark: '服', icon_url: '', tone: 'green', link_type: 'tasks', link_value: '' }])}>新增服务</Button>
    </>}

    {section.type === 'channel_filter' && <>
      <TextField label="一级频道（用 / 分隔）" value={stringProp('primary_text', '圈子动态 / 二手集市 / 组局 / 评分')} maxLength={60} onChange={(value) => setProp('primary_text', value)} />
      <TextField label="二级筛选（用 / 分隔）" value={stringProp('secondary_text', '最新 / 当日热榜 / 求助 / 吐槽')} maxLength={80} onChange={(value) => setProp('secondary_text', value)} />
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>高亮的一级频道</FieldLabel>
        <Select style={{ width: '100%' }} value={numberProp('primary_active', 0)} options={stringProp('primary_text', '圈子动态 / 二手集市 / 组局 / 评分').split(/[/,，、]/).map((entry) => entry.trim()).filter(Boolean).map((label, index) => ({ value: index, label }))} onChange={(value) => setProp('primary_active', value)} />
      </div>
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>高亮的二级筛选</FieldLabel>
        <Select style={{ width: '100%' }} value={numberProp('secondary_active', 0)} options={stringProp('secondary_text', '最新 / 当日热榜 / 求助 / 吐槽').split(/[/,，、]/).map((entry) => entry.trim()).filter(Boolean).map((label, index) => ({ value: index, label }))} onChange={(value) => setProp('secondary_active', value)} />
      </div>
      {sectionLink('community')}
    </>}

    {section.type === 'creator_group' && <>
      <TextField label="区块标题" value={stringProp('title', '活跃创作者')} maxLength={20} onChange={(value) => setProp('title', value)} />
      <TextField label="区块副标题" value={stringProp('subtitle')} maxLength={40} onChange={(value) => setProp('subtitle', value)} />
      <TextField label="右侧更多文案" value={stringProp('more_text')} maxLength={10} onChange={(value) => setProp('more_text', value)} />
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>数据来源</FieldLabel>
        <Select style={{ width: '100%' }} value={stringProp('data_source', 'manual')} options={[{ value: 'manual', label: '手动填写创作者' }, { value: 'post_authors', label: '读取社区活跃作者（真实用户）' }]} onChange={(value) => setProp('data_source', value)} />
      </div>
      <NumberField label="最多展示（1–12）" min={1} max={12} value={numberProp('limit', 6)} onChange={(value) => setProp('limit', value)} />
      {stringProp('data_source', 'manual') === 'post_authors'
        ? <Typography.Text type="secondary">按最近发帖的作者去重展示，用户 ID 与关注状态来自真实数据，可直接关注/取关。</Typography.Text>
        : <>
          {listProp('items').map((item, index) => {
            const update = (key: string, value: unknown) => setProp('items', listProp('items').map((entry, entryIndex) => entryIndex === index ? { ...entry, [key]: value } : entry))
            const text = (key: string, fallback = '') => typeof item[key] === 'string' ? item[key] as string : fallback
            return <Card key={index} size="small" title={`创作者 ${index + 1}`} extra={<Button danger size="small" onClick={() => setProp('items', listProp('items').filter((_, entryIndex) => entryIndex !== index))}>删除</Button>}>
              <TextField label="用户 ID（可选，用于关注）" value={text('user_id')} maxLength={40} placeholder="填写后按钮可直接关注/取关" onChange={(value) => update('user_id', value)} />
              <ImageField label="头像" value={text('avatar_url')} onChange={(value) => update('avatar_url', value)} />
              <TextField label="昵称" value={text('name')} maxLength={20} onChange={(value) => update('name', value)} />
              <TextField label="简介" value={text('meta_text')} maxLength={30} placeholder="如 校园博主 · 美食" onChange={(value) => update('meta_text', value)} />
              <TextField label="粉丝文案" value={text('followers_text')} maxLength={12} placeholder="如 1.2 万粉丝" onChange={(value) => update('followers_text', value)} />
              <Space><Switch size="small" checked={item.followed === true} onChange={(checked) => update('followed', checked)} /><span>已关注</span></Space>
              {itemLink('items', item, index, 'community')}
            </Card>
          })}
          <Button type="dashed" block onClick={() => setProp('items', [...listProp('items'), { user_id: '', avatar_url: '', name: '新创作者', meta_text: '校园博主', followers_text: '0 粉丝', followed: false, link_type: 'community', link_value: '' }])}>新增创作者</Button>
        </>}
    </>}

    {section.type === 'certification_list' && <>
      <TextField label="区块标题" value={stringProp('title', '我的服务')} maxLength={20} onChange={(value) => setProp('title', value)} />
      {listProp('items').map((item, index) => {
        const update = (key: string, value: unknown) => setProp('items', listProp('items').map((entry, entryIndex) => entryIndex === index ? { ...entry, [key]: value } : entry))
        const text = (key: string, fallback = '') => typeof item[key] === 'string' ? item[key] as string : fallback
        return <Card key={index} size="small" title={`服务 ${index + 1}`} extra={<Button danger size="small" onClick={() => setProp('items', listProp('items').filter((_, entryIndex) => entryIndex !== index))}>删除</Button>}>
          <TextField label="名称" value={text('label')} maxLength={10} onChange={(value) => update('label', value)} />
          <TextField label="说明" value={text('desc')} maxLength={30} onChange={(value) => update('desc', value)} />
          <TextField label="右侧状态" value={text('status_text')} maxLength={10} placeholder="如 去认证 / 已认证" onChange={(value) => update('status_text', value)} />
          <TextField label="图标文字" value={text('icon_text')} maxLength={2} onChange={(value) => update('icon_text', value)} />
          <div style={{ marginBottom: 12 }}>
            <FieldLabel>图标配色</FieldLabel>
            <Select style={{ width: '100%' }} value={text('tone', 'blue')} options={[
              { value: 'blue', label: '蓝色' }, { value: 'green', label: '绿色' }, { value: 'orange', label: '橙色' },
              { value: 'violet', label: '紫色' }, { value: 'pink', label: '粉色' }, { value: 'cyan', label: '青色' },
            ]} onChange={(value) => update('tone', value)} />
          </div>
          {itemLink('items', item, index, 'identity')}
        </Card>
      })}
      <Button type="dashed" block onClick={() => setProp('items', [...listProp('items'), { label: '新服务', desc: '', status_text: '', icon_text: '新', tone: 'blue', link_type: 'identity', link_value: '' }])}>新增服务</Button>
    </>}

    {section.type === 'publish_entry_group' && <>
      <TextField label="区块标题" value={stringProp('title', '发布')} maxLength={20} onChange={(value) => setProp('title', value)} />
      <TextField label="区块副标题" value={stringProp('subtitle')} maxLength={40} onChange={(value) => setProp('subtitle', value)} />
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>每行列数</FieldLabel>
        <Select style={{ width: '100%' }} value={numberProp('columns', 2)} options={[{ value: 2, label: '2 列' }, { value: 3, label: '3 列' }]} onChange={(value) => setProp('columns', value)} />
      </div>
      {listProp('items').map((item, index) => {
        const update = (key: string, value: unknown) => setProp('items', listProp('items').map((entry, entryIndex) => entryIndex === index ? { ...entry, [key]: value } : entry))
        const text = (key: string, fallback = '') => typeof item[key] === 'string' ? item[key] as string : fallback
        return <Card key={index} size="small" title={`入口 ${index + 1}`} extra={<Button danger size="small" onClick={() => setProp('items', listProp('items').filter((_, entryIndex) => entryIndex !== index))}>删除</Button>}>
          <TextField label="名称" value={text('label')} maxLength={10} onChange={(value) => update('label', value)} />
          <TextField label="说明" value={text('desc')} maxLength={30} onChange={(value) => update('desc', value)} />
          <TextField label="图标文字" value={text('icon_text')} maxLength={2} onChange={(value) => update('icon_text', value)} />
          <TextField label="角标文案" value={text('badge')} maxLength={12} placeholder="如 首发 +100" onChange={(value) => update('badge', value)} />
          <div style={{ marginBottom: 12 }}>
            <FieldLabel>配色</FieldLabel>
            <Select style={{ width: '100%' }} value={text('tone', 'blue')} options={[
              { value: 'blue', label: '蓝色' }, { value: 'green', label: '绿色' }, { value: 'orange', label: '橙色' },
              { value: 'violet', label: '紫色' }, { value: 'pink', label: '粉色' }, { value: 'cyan', label: '青色' },
            ]} onChange={(value) => update('tone', value)} />
          </div>
          {itemLink('items', item, index, 'community')}
        </Card>
      })}
      <Button type="dashed" block onClick={() => setProp('items', [...listProp('items'), { label: '新入口', desc: '', icon_text: '新', tone: 'blue', badge: '', link_type: 'community', link_value: '' }])}>新增入口</Button>
    </>}

    {section.type === 'price_card_group' && <>
      <TextField label="区块标题" value={stringProp('title', '服务价格')} maxLength={20} onChange={(value) => setProp('title', value)} />
      <TextField label="区块副标题" value={stringProp('subtitle')} maxLength={40} onChange={(value) => setProp('subtitle', value)} />
      <TextField label="右侧更多文案" value={stringProp('more_text')} maxLength={10} onChange={(value) => setProp('more_text', value)} />
      {listProp('items').map((item, index) => {
        const update = (key: string, value: unknown) => setProp('items', listProp('items').map((entry, entryIndex) => entryIndex === index ? { ...entry, [key]: value } : entry))
        const text = (key: string, fallback = '') => typeof item[key] === 'string' ? item[key] as string : fallback
        return <Card key={index} size="small" title={`服务卡 ${index + 1}`} extra={<Button danger size="small" onClick={() => setProp('items', listProp('items').filter((_, entryIndex) => entryIndex !== index))}>删除</Button>}>
          <TextField label="名称" value={text('name')} maxLength={12} onChange={(value) => update('name', value)} />
          <ImageField label="封面图片（可选）" value={text('cover_url')} onChange={(value) => update('cover_url', value)} />
          <TextField label="价格" value={text('price_text')} maxLength={8} placeholder="如 ¥39" onChange={(value) => update('price_text', value)} />
          <TextField label="单位" value={text('unit_text')} maxLength={10} placeholder="如 / 3 次" onChange={(value) => update('unit_text', value)} />
          <TextField label="说明" value={text('desc')} maxLength={30} onChange={(value) => update('desc', value)} />
          <TextField label="角标" value={text('tag_text')} maxLength={8} placeholder="如 热卖" onChange={(value) => update('tag_text', value)} />
          {itemLink('items', item, index, 'mall')}
        </Card>
      })}
      <Button type="dashed" block onClick={() => setProp('items', [...listProp('items'), { name: '新服务卡', price_text: '¥9.9', unit_text: '/ 次', desc: '', tag_text: '', cover_url: '', link_type: 'mall', link_value: '' }])}>新增服务卡</Button>
    </>}

    {section.type === 'stat_grid' && <>
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>每行列数</FieldLabel>
        <Select style={{ width: '100%' }} value={numberProp('columns', 3)} options={[{ value: 3, label: '3 列' }, { value: 4, label: '4 列' }]} onChange={(value) => setProp('columns', value)} />
      </div>
      {listProp('items').map((item, index) => {
        const update = (key: string, value: unknown) => setProp('items', listProp('items').map((entry, entryIndex) => entryIndex === index ? { ...entry, [key]: value } : entry))
        const text = (key: string, fallback = '') => typeof item[key] === 'string' ? item[key] as string : fallback
        return <Card key={index} size="small" title={`数据 ${index + 1}`} extra={<Button danger size="small" onClick={() => setProp('items', listProp('items').filter((_, entryIndex) => entryIndex !== index))}>删除</Button>}>
          <TextField label="名称" value={text('label')} maxLength={8} onChange={(value) => update('label', value)} />
          <TextField label="数值" value={text('value')} maxLength={8} onChange={(value) => update('value', value)} />
          <TextField label="单位" value={text('unit')} maxLength={4} placeholder="如 条 / 单" onChange={(value) => update('unit', value)} />
          {itemLink('items', item, index, 'tasks')}
        </Card>
      })}
      <Button type="dashed" block onClick={() => setProp('items', [...listProp('items'), { label: '新指标', value: '0', unit: '', link_type: 'tasks', link_value: '' }])}>新增指标</Button>
    </>}

    {section.type === 'join_progress' && <>
      <TextField label="区块标题" value={stringProp('title', '报名进度')} maxLength={20} onChange={(value) => setProp('title', value)} />
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>数据来源</FieldLabel>
        <Select style={{ width: '100%' }} value={stringProp('data_source', 'manual')} options={[{ value: 'manual', label: '手动填写进度' }, { value: 'activities', label: '读取校园搭子活动（真实报名）' }]} onChange={(value) => setProp('data_source', value)} />
      </div>
      {stringProp('data_source', 'manual') === 'activities' ? <>
        <div style={{ marginBottom: 12 }}>
          <FieldLabel>活动分类</FieldLabel>
          <Select style={{ width: '100%' }} value={stringProp('category')} options={[{ value: '', label: '全部分类' }, ...COMMUNITY_ACTIVITY_CATEGORIES]} onChange={(value) => setProp('category', value)} />
        </div>
        <NumberField label="最多展示（1–10）" min={1} max={10} value={numberProp('limit', 4)} onChange={(value) => setProp('limit', value)} />
        <Typography.Text type="secondary">报名人数、名额与开始时间来自真实活动；用户可直接在组件内报名或取消报名。</Typography.Text>
      </> : <>
        {listProp('items').map((item, index) => {
          const update = (key: string, value: unknown) => setProp('items', listProp('items').map((entry, entryIndex) => entryIndex === index ? { ...entry, [key]: value } : entry))
          const text = (key: string, fallback = '') => typeof item[key] === 'string' ? item[key] as string : fallback
          return <Card key={index} size="small" title={`进度 ${index + 1}`} extra={<Button danger size="small" onClick={() => setProp('items', listProp('items').filter((_, entryIndex) => entryIndex !== index))}>删除</Button>}>
            <TextField label="项目名称" value={text('label')} maxLength={20} onChange={(value) => update('label', value)} />
            <NumberField label="已报名" min={0} max={999} value={typeof item.joined === 'number' ? item.joined : 0} onChange={(value) => update('joined', value)} />
            <NumberField label="目标人数" min={1} max={999} value={typeof item.quota === 'number' ? item.quota : 10} onChange={(value) => update('quota', value)} />
            <TextField label="截止文案" value={text('deadline_text')} maxLength={20} placeholder="如 今晚 18:00 截止" onChange={(value) => update('deadline_text', value)} />
            {itemLink('items', item, index, 'tasks')}
          </Card>
        })}
        <Button type="dashed" block onClick={() => setProp('items', [...listProp('items'), { label: '新报名项目', joined: 1, quota: 10, deadline_text: '今晚截止', link_type: 'tasks', link_value: '' }])}>新增进度</Button>
      </>}
    </>}

    {section.type === 'badge_group' && <>
      <TextField label="区块标题" value={stringProp('title')} maxLength={20} onChange={(value) => setProp('title', value)} />
      <div style={{ marginBottom: 12 }}>
        <FieldLabel>数据来源</FieldLabel>
        <Select style={{ width: '100%' }} value={stringProp('data_source', 'manual')} options={[{ value: 'manual', label: '手动配置徽章' }, { value: 'identity', label: '读取当前用户真实身份' }]} onChange={(value) => setProp('data_source', value)} />
      </div>
      {stringProp('data_source', 'manual') === 'identity'
        ? <Typography.Text type="secondary">根据当前登录用户的实名认证状态与分销身份自动生成徽章；未登录或未认证时不展示。</Typography.Text>
        : <>
          {listProp('items').map((item, index) => {
            const update = (key: string, value: unknown) => setProp('items', listProp('items').map((entry, entryIndex) => entryIndex === index ? { ...entry, [key]: value } : entry))
            const text = (key: string, fallback = '') => typeof item[key] === 'string' ? item[key] as string : fallback
            return <Card key={index} size="small" title={`徽章 ${index + 1}`} extra={<Button danger size="small" onClick={() => setProp('items', listProp('items').filter((_, entryIndex) => entryIndex !== index))}>删除</Button>}>
              <TextField label="徽章文字" value={text('text')} maxLength={12} onChange={(value) => update('text', value)} />
              <div style={{ marginBottom: 12 }}>
                <FieldLabel>配色</FieldLabel>
                <Select style={{ width: '100%' }} value={text('tone', 'green')} options={[
                  { value: 'green', label: '绿色' }, { value: 'blue', label: '蓝色' }, { value: 'orange', label: '橙色' },
                  { value: 'violet', label: '紫色' }, { value: 'pink', label: '粉色' }, { value: 'cyan', label: '青色' },
                ]} onChange={(value) => update('tone', value)} />
              </div>
            </Card>
          })}
          <Button type="dashed" block onClick={() => setProp('items', [...listProp('items'), { text: '新徽章', tone: 'green' }])}>新增徽章</Button>
        </>}
    </>}

    {section.type === 'invite_banner' && <>
      <Space style={{ marginBottom: 10 }}>
        <Switch size="small" checked={stringProp('data_source') === 'referral'} onChange={(checked) => setProp('data_source', checked ? 'referral' : 'manual')} />
        <span>读取我的真实邀请人数与佣金</span>
      </Space>
      <TextField label="主标题" value={stringProp('title', '邀请好友')} maxLength={20} onChange={(value) => setProp('title', value)} />
      <TextField label="副标题" value={stringProp('subtitle')} maxLength={40} onChange={(value) => setProp('subtitle', value)} />
      <TextField label="按钮文案" value={stringProp('button_text', '立即邀请')} maxLength={10} onChange={(value) => setProp('button_text', value)} />
      <TextField label="奖励进度文案" value={stringProp('reward_text')} maxLength={30} placeholder="如 已邀请 3 人 · 累计 30 元" onChange={(value) => setProp('reward_text', value)} />
      <ImageField label="背景图片（可选）" value={stringProp('background_url')} onChange={(value) => setProp('background_url', value)} />
      {sectionLink('referrals')}
    </>}

    <StyleEditor style={style} onChange={updateStyle} />
  </Space>
}
