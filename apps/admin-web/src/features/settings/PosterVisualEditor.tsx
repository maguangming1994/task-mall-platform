import React, { useRef, useState } from 'react';
import { Button, Input, InputNumber, Space } from 'antd';
import type { InputRef } from 'antd';
import PosterCanvasPreview from './PosterCanvasPreview';

type ConfigKey = 'banner_config' | 'body_config' | 'qrcode_config';
type ElementKey = 'banner' | 'body' | 'qrcode';

export interface PosterVisualDraft {
  canvas_width: number;
  canvas_height: number;
  background_type: 'gradient' | 'image' | 'solid';
  background_value: Record<string, any>;
  banner_config: Record<string, any>;
  body_config: Record<string, any>;
  qrcode_config: Record<string, any>;
  custom_params?: Record<string, string> | null;
}

// 与海报渲染端保持一致的系统占位符
const SYSTEM_VARIABLES = [
  { token: '{campus_name}', label: '学校名称' },
  { token: '{campus_short}', label: '学校简称' },
  { token: '{label}', label: '分类标签' },
  { token: '{title}', label: '标题' },
  { token: '{content}', label: '正文摘要' },
  { token: '{store}', label: '门店名称' },
  { token: '{year}', label: '年份' },
  { token: '{date}', label: '日期' },
]

interface Props {
  draft: PosterVisualDraft;
  onPatch: (key: ConfigKey, patch: Record<string, any>) => void;
}

const num = (v: any, d: number) => {
  const n = Number(v);
  return Number.isFinite(n) ? n : d;
};

// 与小程序 SharePosterSheet.paint 的硬编码基准布局一致（基准画布 330×520）；
// x/y/offset_x/offset_y/bg_w/bg_h/size/radius 为新增可选字段，缺省时小程序按原布局绘制
function useLayout(draft: PosterVisualDraft) {
  const W = num(draft.canvas_width, 330);
  const H = num(draft.canvas_height, 520);
  const bc = draft.banner_config || {};
  const oc = draft.body_config || {};
  const qc = draft.qrcode_config || {};
  const banner = {
    offsetX: num(bc.offset_x, 0),
    offsetY: num(bc.offset_y, 0),
    label: bc.label_text || 'TASK MALL · CAMPUS',
    labelBg: bc.label_bg || '#ffdb4d',
    labelColor: bc.label_color || '#10213a',
    title: bc.title_text || '校园动态',
    titleColor: bc.title_color || '#ffffff',
  };
  const body = {
    x: num(oc.x, 18),
    y: num(oc.y, 188),
    w: num(oc.bg_w, 294),
    h: num(oc.bg_h, 296),
    radius: num(oc.radius, 24),
    bg: oc.card_bg || 'rgba(255,255,255,.96)',
    categoryColor: oc.category_color || '#60798d',
    contentColor: oc.content_color || '#173c58',
  };
  const qrcode = {
    x: num(qc.x, 38),
    y: num(qc.y, 382),
    size: num(qc.size, 86),
    cta: qc.cta_text || '扫码查看详情',
    ctaBg: qc.cta_bg || '#edf8fc',
    ctaColor: qc.cta_color || '#173c58',
    qrBg: qc.qr_bg || '#ffffff',
    helper: qc.helper_text || '扫码查看详情，分享给朋友',
    helperColor: qc.helper_color || '#173c58',
    brand: qc.brand_watermark || '任务商城 · 校园生活',
    brandColor: qc.brand_color || '#748895',
    footer: qc.footer_text || '任务商城 · 校园成长与奖励平台',
    footerColor: qc.footer_color || '#ffffff',
  };
  return { W, H, banner, body, qrcode };
}

function Field({ label, children }: { label: string; children: React.ReactNode }) {
  return (
    <div style={{ marginBottom: 10 }}>
      <div style={{ fontSize: 12, color: '#64748b', marginBottom: 4 }}>{label}</div>
      {children}
    </div>
  );
}

function ColorField({ label, value, onChange }: { label: string; value: string; onChange: (v: string) => void }) {
  return (
    <Field label={label}>
      <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
        <input type="color" value={/^#[0-9a-fA-F]{6}$/.test(value) ? value : '#000000'} onChange={(e) => onChange(e.target.value)} style={{ width: 32, height: 28, padding: 0, border: '1px solid #d9d9d9', borderRadius: 4, cursor: 'pointer' }} />
        <Input size="small" value={value} onChange={(e) => onChange(e.target.value)} style={{ flex: 1 }} />
      </div>
    </Field>
  );
}

export default function PosterVisualEditor({ draft, onPatch }: Props) {
  const { W, H, banner, body, qrcode } = useLayout(draft);
  const [selected, setSelected] = useState<ElementKey>('body');
  // 预览内容（仅用于后台实时预览，不保存到模板）
  const [sampleTitle, setSampleTitle] = useState('这里是帖子标题示意，实际海报绘制真实标题');
  const [sampleContent, setSampleContent] = useState('这里是帖子正文内容示意，实际海报绘制真实摘要。支持多行分行展示。');
  const [sampleCategory, setSampleCategory] = useState('校园动态')
  const [sampleCampus, setSampleCampus] = useState('示例大学')
  const [sampleStore, setSampleStore] = useState('示例门店');
  // 小程序 paint 以 330 为基准宽等比缩放（scale=画布显示宽/330），模板宽高仅决定比例；
  // 因此编辑器固定在 330 基准坐标系内编辑，BH 为换算后的基准高
  const BW = 330;
  const BH = Math.round((H * 330) / W);
  const scale = 340 / BW;
  const dragRef = useRef<{ key: ElementKey; mode: 'move' | 'resize'; startX: number; startY: number; orig: Record<string, number> } | null>(null);
  // 参数插入：记录最近聚焦的文案输入框，点击参数后插入到光标位置
  const [activeField, setActiveField] = useState('label_text');
  const fieldRefs = useRef<Record<string, InputRef | null>>({});

  const fieldValues: Record<string, string> = {
    label_text: banner.label,
    title_text: banner.title,
    cta_text: qrcode.cta,
    helper_text: qrcode.helper,
    brand_watermark: qrcode.brand,
    footer_text: qrcode.footer,
  };
  const fieldConfigOf: Record<string, ConfigKey> = {
    label_text: 'banner_config',
    title_text: 'banner_config',
    cta_text: 'qrcode_config',
    helper_text: 'qrcode_config',
    brand_watermark: 'qrcode_config',
    footer_text: 'qrcode_config',
  };

  const bindField = (key: string) => ({
    ref: (node: InputRef | null) => { fieldRefs.current[key] = node; },
    onFocus: () => setActiveField(key),
  });

  const insertVariable = (token: string) => {
    const key = fieldConfigOf[activeField] ? activeField : 'label_text';
    const input = fieldRefs.current[key]?.input;
    const current = fieldValues[key] ?? '';
    const start = input?.selectionStart ?? current.length;
    const end = input?.selectionEnd ?? start;
    const next = `${current.slice(0, start)}${token}${current.slice(end)}`;
    onPatch(fieldConfigOf[key], { [key]: next });
    requestAnimationFrame(() => {
      input?.focus();
      const position = start + token.length;
      try { input?.setSelectionRange(position, position); } catch { /* 部分浏览器不支持时忽略 */ }
    });
  };

  const variables = [
    ...SYSTEM_VARIABLES,
    ...Object.keys(draft.custom_params ?? {}).map((key) => ({ token: `{${key}}`, label: key })),
  ];

  const configKeyOf = (key: ElementKey): ConfigKey => (key === 'banner' ? 'banner_config' : key === 'body' ? 'body_config' : 'qrcode_config');

  const rects: Record<ElementKey, { x: number; y: number; w: number; h: number }> = {
    banner: { x: 22 + banner.offsetX, y: 23 + banner.offsetY, w: 296, h: 150 },
    body: { x: body.x, y: body.y, w: body.w, h: body.h },
    qrcode: { x: qrcode.x, y: qrcode.y, w: qrcode.size, h: qrcode.size },
  };

  const beginDrag = (e: React.PointerEvent, key: ElementKey, mode: 'move' | 'resize') => {
    e.stopPropagation();
    e.preventDefault();
    setSelected(key);
    const r = rects[key];
    dragRef.current = { key, mode, startX: e.clientX, startY: e.clientY, orig: { x: r.x, y: r.y, w: r.w, h: r.h } };
    try {
      (e.currentTarget as HTMLElement).setPointerCapture(e.pointerId);
    } catch {
      // 合成事件或异常 pointerId 时忽略捕获失败，不影响同元素内的 move 拖拽
    }
  };

  const onDragMove = (e: React.PointerEvent) => {
    const drag = dragRef.current;
    if (!drag) return;
    const dx = (e.clientX - drag.startX) / scale;
    const dy = (e.clientY - drag.startY) / scale;
    const { key, mode, orig } = drag;
    if (mode === 'move') {
      const x = Math.round(Math.min(Math.max(orig.x + dx, 0), BW - orig.w));
      const y = Math.round(Math.min(Math.max(orig.y + dy, 0), BH - orig.h));
      if (key === 'banner') onPatch('banner_config', { offset_x: x - 22, offset_y: y - 23 });
      else onPatch(configKeyOf(key), { x, y });
    } else if (key === 'qrcode') {
      const size = Math.round(Math.min(Math.max(orig.w + dx, 40), 120));
      onPatch('qrcode_config', { size });
    } else if (key === 'body') {
      const w = Math.round(Math.min(Math.max(orig.w + dx, 180), BW - orig.x));
      const h = Math.round(Math.min(Math.max(orig.h + dy, 160), BH - orig.y));
      onPatch('body_config', { bg_w: w, bg_h: h });
    }
  };

  const endDrag = () => { dragRef.current = null; };

  const elementStyle = (key: ElementKey): React.CSSProperties => {
    const r = rects[key];
    return {
      position: 'absolute',
      left: r.x * scale,
      top: r.y * scale,
      width: r.w * scale,
      height: r.h * scale,
      cursor: 'move',
      outline: selected === key ? '2px solid #20d68b' : '1px dashed rgba(100,116,139,.45)',
      outlineOffset: 1,
      touchAction: 'none',
      boxSizing: 'border-box',
    };
  };

  const handle = (key: ElementKey) => (
    <div
      onPointerDown={(e) => beginDrag(e, key, 'resize')}
      onPointerMove={onDragMove}
      onPointerUp={endDrag}
      style={{
        position: 'absolute', right: -6, bottom: -6, width: 12, height: 12,
        background: '#20d68b', border: '2px solid #fff', borderRadius: 3,
        cursor: 'nwse-resize', display: selected === key ? 'block' : 'none', zIndex: 5, touchAction: 'none',
      }}
    />
  );

  const dragEvents = (key: ElementKey) => ({
    onPointerDown: (e: React.PointerEvent) => beginDrag(e, key, 'move'),
    onPointerMove: onDragMove,
    onPointerUp: endDrag,
  });

  const bannerPanel = (
    <>
      <AlertHint text="Banner 区为整体平移（标签胶囊 + 小标题 + 主标题），位置用偏移量表示，0 为默认位置。" />
      <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 8 }}>
        <Field label="水平偏移 X"><InputNumber size="small" style={{ width: '100%' }} value={banner.offsetX} min={-100} max={100} onChange={(v) => onPatch('banner_config', { offset_x: num(v, 0) })} /></Field>
        <Field label="垂直偏移 Y"><InputNumber size="small" style={{ width: '100%' }} value={banner.offsetY} min={-100} max={100} onChange={(v) => onPatch('banner_config', { offset_y: num(v, 0) })} /></Field>
      </div>
      <Field label="标签文字"><Input size="small" value={banner.label} maxLength={60} onChange={(e) => onPatch('banner_config', { label_text: e.target.value })} {...bindField('label_text')} /></Field>
      <ColorField label="标签底色" value={banner.labelBg} onChange={(v) => onPatch('banner_config', { label_bg: v })} />
      <ColorField label="标签文字色" value={banner.labelColor} onChange={(v) => onPatch('banner_config', { label_color: v })} />
      <Field label="小标题（留空用栏目标签）"><Input size="small" value={banner.title} maxLength={60} onChange={(e) => onPatch('banner_config', { title_text: e.target.value })} {...bindField('title_text')} /></Field>
      <ColorField label="标题颜色" value={banner.titleColor} onChange={(v) => onPatch('banner_config', { title_color: v })} />
    </>
  );

  const bodyPanel = (
    <>
      <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 8 }}>
        <Field label="X"><InputNumber size="small" style={{ width: '100%' }} value={body.x} min={0} max={BW - body.w} onChange={(v) => onPatch('body_config', { x: num(v, 0) })} /></Field>
        <Field label="Y"><InputNumber size="small" style={{ width: '100%' }} value={body.y} min={0} max={BH - body.h} onChange={(v) => onPatch('body_config', { y: num(v, 0) })} /></Field>
        <Field label="宽度"><InputNumber size="small" style={{ width: '100%' }} value={body.w} min={180} max={BW} onChange={(v) => onPatch('body_config', { bg_w: num(v, body.w) })} /></Field>
        <Field label="高度"><InputNumber size="small" style={{ width: '100%' }} value={body.h} min={160} max={BH} onChange={(v) => onPatch('body_config', { bg_h: num(v, body.h) })} /></Field>
        <Field label="圆角"><InputNumber size="small" style={{ width: '100%' }} value={body.radius} min={0} max={40} onChange={(v) => onPatch('body_config', { radius: num(v, 24) })} /></Field>
      </div>
      <Field label="卡片底色（支持 rgba）"><Input size="small" value={body.bg} onChange={(e) => onPatch('body_config', { card_bg: e.target.value })} /></Field>
      <Button size="small" style={{ marginBottom: 10 }} onClick={() => onPatch('body_config', { card_bg: 'transparent' })}>移除卡片白底（完整显示背景）</Button>
      <ColorField label="分类标签颜色" value={body.categoryColor} onChange={(v) => onPatch('body_config', { category_color: v })} />
      <ColorField label="正文颜色" value={body.contentColor} onChange={(v) => onPatch('body_config', { content_color: v })} />
      <AlertHint text="分类、正文、CTA 标签随卡片自动联动排版；帖子头像与正文由小程序绘制真实内容。" />
    </>
  );

  const qrcodePanel = (
    <>
      <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 8 }}>
        <Field label="X"><InputNumber size="small" style={{ width: '100%' }} value={qrcode.x} min={0} max={BW - qrcode.size} onChange={(v) => onPatch('qrcode_config', { x: num(v, 0) })} /></Field>
        <Field label="Y"><InputNumber size="small" style={{ width: '100%' }} value={qrcode.y} min={0} max={BH - qrcode.size} onChange={(v) => onPatch('qrcode_config', { y: num(v, 0) })} /></Field>
        <Field label="码尺寸"><InputNumber size="small" style={{ width: '100%' }} value={qrcode.size} min={40} max={120} onChange={(v) => onPatch('qrcode_config', { size: num(v, 86) })} /></Field>
      </div>
      <Field label="CTA 标签文字"><Input size="small" value={qrcode.cta} maxLength={60} onChange={(e) => onPatch('qrcode_config', { cta_text: e.target.value })} {...bindField('cta_text')} /></Field>
      <Field label="CTA 底色（可填 transparent）"><Input size="small" value={qrcode.ctaBg} onChange={(e) => onPatch('qrcode_config', { cta_bg: e.target.value })} /></Field>
      <ColorField label="CTA 文字色" value={qrcode.ctaColor} onChange={(v) => onPatch('qrcode_config', { cta_color: v })} />
      <Field label="二维码底色（可填 transparent，注意扫码识别）"><Input size="small" value={qrcode.qrBg} onChange={(e) => onPatch('qrcode_config', { qr_bg: e.target.value })} /></Field>
      <Field label="扫码提示"><Input size="small" value={qrcode.helper} maxLength={60} onChange={(e) => onPatch('qrcode_config', { helper_text: e.target.value })} {...bindField('helper_text')} /></Field>
      <ColorField label="提示颜色" value={qrcode.helperColor} onChange={(v) => onPatch('qrcode_config', { helper_color: v })} />
      <Field label="品牌水印"><Input size="small" value={qrcode.brand} maxLength={60} onChange={(e) => onPatch('qrcode_config', { brand_watermark: e.target.value })} {...bindField('brand_watermark')} /></Field>
      <ColorField label="水印颜色" value={qrcode.brandColor} onChange={(v) => onPatch('qrcode_config', { brand_color: v })} />
      <Field label="底部文字"><Input size="small" value={qrcode.footer} maxLength={60} onChange={(e) => onPatch('qrcode_config', { footer_text: e.target.value })} {...bindField('footer_text')} /></Field>
      <ColorField label="底部文字颜色" value={qrcode.footerColor} onChange={(v) => onPatch('qrcode_config', { footer_color: v })} />
    </>
  );

  return (
    <div style={{ display: 'flex', gap: 20, alignItems: 'flex-start' }}>
      <div style={{ position: 'relative', width: 340 }}>
        {/* 底层：真实 Canvas 渲染（与小程序 SharePosterSheet 1:1 对齐） */}
        <PosterCanvasPreview draft={draft} displayWidth={340} sampleTitle={sampleTitle} sampleContent={sampleContent} sampleCategory={sampleCategory} sampleCampus={sampleCampus} sampleStore={sampleStore} />
        {/* 上层：透明拖拽手柄 overlay（只有 outline + resize handle） */}
        <div
          style={{
            position: 'absolute', left: 0, top: 0, width: 340, height: BH * scale,
            pointerEvents: 'none',  // overlay 默认穿透，只让手柄接收事件
          }}
        >
          {/* Banner 区：整体平移 */}
          <div style={{ ...elementStyle('banner'), pointerEvents: 'auto', background: 'transparent' }} {...dragEvents('banner')} />
          {/* 主体卡片 */}
          <div style={{ ...elementStyle('body'), pointerEvents: 'auto', borderRadius: body.radius * scale, background: 'transparent' }} {...dragEvents('body')}>
            {handle('body')}
          </div>
          {/* 二维码 */}
          <div style={{ ...elementStyle('qrcode'), pointerEvents: 'auto', borderRadius: 6, background: 'transparent' }} {...dragEvents('qrcode')}>
            {handle('qrcode')}
          </div>
        </div>
        <div style={{ marginTop: 4, fontSize: 12, color: '#94a3b8', textAlign: 'center' }}>
          真实 Canvas 预览 · {W}×{H} · 拖拽移动，手柄调尺寸
        </div>
      </div>
      <div style={{ flex: 1, minWidth: 260, maxHeight: 560, overflowY: 'auto', paddingRight: 4 }}>
        <div style={{ marginBottom: 12 }}>
          <div style={{ fontSize: 12, color: '#64748b', marginBottom: 6 }}>插入参数（点击后插入到当前输入框光标处）</div>
          <Space wrap size={4}>
            {variables.map((item) => (
              <Button key={item.token} size="small" onClick={() => insertVariable(item.token)}>{item.label} {item.token}</Button>
            ))}
          </Space>
        </div>
        <AlertHint text="参数会在小程序绘制海报时替换为真实数据：学校/分类/标题/正文/门店取自当前分享内容，年份/日期按生成当天计算，自定义参数取模板里的固定值。" />
        <Field label="预览标题"><Input size="small" value={sampleTitle} maxLength={60} onChange={(e) => setSampleTitle(e.target.value)} /></Field>
        <Field label="预览正文"><Input.TextArea size="small" value={sampleContent} maxLength={200} rows={3} onChange={(e) => setSampleContent(e.target.value)} /></Field>
        <Field label="预览分类标签"><Input size="small" value={sampleCategory} maxLength={15} onChange={(e) => setSampleCategory(e.target.value)} /></Field>
        <Field label="预览学校名称"><Input size="small" value={sampleCampus} maxLength={30} onChange={(e) => setSampleCampus(e.target.value)} /></Field>
        <Field label="预览门店名称"><Input size="small" value={sampleStore} maxLength={30} onChange={(e) => setSampleStore(e.target.value)} /></Field>
        <div style={{ height: 1, background: '#e2e8f0', margin: '14px 0' }} />
        <div style={{ display: 'flex', gap: 6, marginBottom: 14 }}>
          {([['banner', 'Banner 区'], ['body', '主体卡片'], ['qrcode', '二维码']] as const).map(([key, text]) => (
            <button
              key={key}
              onClick={() => setSelected(key)}
              style={{
                padding: '4px 12px', fontSize: 12, borderRadius: 6, cursor: 'pointer',
                border: selected === key ? '1px solid #20d68b' : '1px solid #e2e8f0',
                background: selected === key ? 'rgba(32,214,139,.1)' : '#fff',
                color: selected === key ? '#0e799d' : '#64748b',
              }}
            >{text}</button>
          ))}
        </div>
        {selected === 'banner' ? bannerPanel : selected === 'body' ? bodyPanel : qrcodePanel}
        <div style={{ fontSize: 12, color: '#94a3b8', marginTop: 8 }}>
          所有新增字段均可留空，小程序会按默认布局绘制，不影响存量模板。
        </div>
      </div>
    </div>
  );
}

function AlertHint({ text }: { text: string }) {
  return <div style={{ fontSize: 12, color: '#64748b', background: '#f1f5f9', borderRadius: 6, padding: '8px 10px', marginBottom: 12, lineHeight: 1.6 }}>{text}</div>;
}
