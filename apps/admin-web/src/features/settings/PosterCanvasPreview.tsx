import { useEffect, useRef, useState } from 'react';
import type { PosterVisualDraft } from './PosterVisualEditor';

/**
 * 与小程序 user-app/src/components/SharePosterSheet.vue 的 paint() 绘制逻辑 1:1 对齐。
 * admin-web 浏览器端用原生 HTMLCanvasElement + Canvas 2D API 实时预览，
 * 确保管理员在后台看到的效果和小程序用户实际看到的完全一致。
 */

// 与 SharePosterSheet.roundedRect 完全相同：手动 arcTo 拼圆角矩形路径
function roundedRect(ctx: CanvasRenderingContext2D, x: number, y: number, w: number, h: number, r: number) {
  const radius = Math.min(r, w / 2, h / 2);
  ctx.beginPath();
  ctx.moveTo(x + radius, y);
  ctx.arcTo(x + w, y, x + w, y + h, radius);
  ctx.arcTo(x + w, y + h, x, y + h, radius);
  ctx.arcTo(x, y + h, x, y, radius);
  ctx.arcTo(x, y, x + w, y, radius);
  ctx.closePath();
}

// 与 SharePosterSheet.posterLines 完全一致：按字符数切两行，超出截断
function posterLines(text: string, limit = 14): string[] {
  const chars = Array.from(text || '');
  return [chars.slice(0, limit).join(''), chars.slice(limit, limit * 2).join('')].filter(Boolean);
}

function num(v: unknown, d: number) {
  const n = Number(v);
  return Number.isFinite(n) ? n : d;
}

// 与后端 PosterTemplateService::resolveVars 的简称规则保持一致
const CAMPUS_SUFFIXES = ['职业技术学院', '高等专科学校', '职业学院', '工业大学', '科技大学', '理工大学', '师范大学', '财经大学', '政法大学', '医科大学', '中医药大学', '农业大学', '海洋大学', '民族大学', '外国语大学', '语言大学', '传媒大学', '体育大学', '艺术学院', '美术学院', '音乐学院', '电影学院', '大学', '学院', '学校', '职业', '专科', '高等', '院校', '校区'];

function shortCampusName(name: string): string {
  let short = name.trim();
  for (const suffix of CAMPUS_SUFFIXES) {
    if (short.endsWith(suffix) && short.length > suffix.length + 1) {
      short = short.slice(0, -suffix.length);
      break;
    }
  }
  const chars = Array.from(short);
  if (chars.length > 6) return chars.slice(0, 4).join('');
  return short;
}

// 仅替换白名单占位符；未知占位符原样保留，便于发现配置错误
function applyPosterVars(text: string, vars: Record<string, string>): string {
  return text.replace(/\{([a-z][a-z0-9_]*)\}/g, (match, key: string) => (key in vars ? vars[key] : match));
}

// 异步加载图片（支持相对路径 /content/... 同源）
function loadImage(src: string): Promise<HTMLImageElement | null> {
  return new Promise((resolve) => {
    if (!src) { resolve(null); return; }
    const img = new Image();
    img.onload = () => resolve(img);
    img.onerror = () => resolve(null);
    // 同源图片无需 crossOrigin；若 src 是绝对 URL（http://），加 anonymous 避免 taint
    if (/^https?:\/\//i.test(src)) {
      img.crossOrigin = 'anonymous';
    }
    img.src = src;
    // 超时兜底
    setTimeout(() => resolve(null), 2000);
  });
}

export interface PosterCanvasPreviewProps {
  draft: PosterVisualDraft;
  /** 画布显示宽度（基准 330 按等比缩放） */
  displayWidth?: number;
  /** 预览内容：帖子标题 */
  sampleTitle?: string;
  /** 预览内容：帖子正文 */
  sampleContent?: string;
  /** 预览内容：分类标签 */
  sampleCategory?: string;
  /** 预览内容：学校名称 */
  sampleCampus?: string;
  /** 预览内容：门店名称 */
  sampleStore?: string;
}

export default function PosterCanvasPreview({
  draft,
  displayWidth = 340,
  sampleTitle = '这里是帖子标题示意，实际海报绘制真实标题',
  sampleContent = '这里是帖子正文内容示意，实际海报绘制真实摘要。支持多行分行展示。',
  sampleCategory = '校园动态',
  sampleCampus = '示例大学',
  sampleStore = '示例门店',
}: PosterCanvasPreviewProps) {
  const canvasRef = useRef<HTMLCanvasElement>(null);
  const [loading, setLoading] = useState(false);
  const [err, setErr] = useState<string>('');

  useEffect(() => {
    const canvas = canvasRef.current;
    if (!canvas) return;

    // 画布基准：模板原始宽高；显示按 displayWidth 等比缩放
    const W = num(draft.canvas_width, 330);
    const H = num(draft.canvas_height, 520);
    const scale = displayWidth / W;
    const dpr = Math.min(window.devicePixelRatio || 1, 3);

    // 设置 CSS 尺寸 + 物理像素尺寸（高清屏）
    canvas.style.width = `${displayWidth}px`;
    canvas.style.height = `${Math.round(H * scale)}px`;
    canvas.width = Math.round(W * scale * dpr);
    canvas.height = Math.round(H * scale * dpr);

    const ctx = canvas.getContext('2d');
    if (!ctx) { setErr('Canvas 2D 不可用'); return; }
    ctx.setTransform(scale * dpr, 0, 0, scale * dpr, 0, 0);

    // 基准坐标系：setTransform 已按 scale 缩放，绘制时直接使用模板基准坐标与字号
    const banner = draft.banner_config || {};
    const body = draft.body_config || {};
    const qr = draft.qrcode_config || {};
    const opt = (v: unknown, d: number) => num(v, d);

    // 占位符替换：与小程序端保持一致，所有文案绘制前先做一次替换
    const now = new Date();
    const vars: Record<string, string> = {
      campus_name: sampleCampus,
      campus_short: shortCampusName(sampleCampus),
      label: sampleCategory,
      title: sampleTitle,
      content: sampleContent,
      store: sampleStore,
      year: String(now.getFullYear()),
      date: `${now.getFullYear()}年${now.getMonth() + 1}月${now.getDate()}日`,
      ...(draft.custom_params ?? {}),
    };
    const txt = (value: unknown, fallback: string) => applyPosterVars(String(value ?? '') || fallback, vars);

    // ========== 绘制函数 ==========
    const drawAll = (bgImage: HTMLImageElement | null) => {
      ctx.clearRect(0, 0, W, H);

      // 1. 背景（图片 cover 铺满 / 渐变 / 纯色）
      const bg = draft.background_value || {};
      if (draft.background_type === 'image' && bgImage) {
        // cover 模式：和 SharePosterSheet 完全对齐
        const imgRatio = bgImage.width / bgImage.height;
        const canvasRatio = W / H;
        let drawW = W;
        let drawH = H;
        let drawX = 0;
        let drawY = 0;
        if (imgRatio > canvasRatio) {
          drawW = H * imgRatio;
          drawX = (W - drawW) / 2;
        } else {
          drawH = W / imgRatio;
          drawY = (H - drawH) / 2;
        }
        ctx.drawImage(bgImage, drawX, drawY, drawW, drawH);
      } else if (draft.background_type === 'gradient') {
        // 与 paint/applyBackground 一致：从左下到右上的线性渐变（忽略 angle）+ 右上角装饰圆
        const stops = Array.isArray(bg.stops) && bg.stops.length >= 2 ? bg.stops as string[] : ['#0e799d', '#19c6d1', '#76df63'];
        const g = ctx.createLinearGradient(0, 0, W, H);
        stops.forEach((color, i) => g.addColorStop(i / Math.max(1, stops.length - 1), color));
        ctx.fillStyle = g;
        ctx.fillRect(0, 0, W, H);
        ctx.fillStyle = 'rgba(255,255,255,.14)';
        ctx.beginPath();
        ctx.arc(288, 56, 82, 0, Math.PI * 2);
        ctx.fill();
      } else if (draft.background_type === 'solid') {
        ctx.fillStyle = (bg.color as string) || '#ffffff';
        ctx.fillRect(0, 0, W, H);
      } else {
        // 默认兜底：与前端 createDefaultTemplate 相同的三段渐变 + 装饰圆
        const g = ctx.createLinearGradient(0, 0, W, H);
        g.addColorStop(0, '#0e799d'); g.addColorStop(0.5, '#19c6d1'); g.addColorStop(1, '#76df63');
        ctx.fillStyle = g; ctx.fillRect(0, 0, W, H);
        ctx.fillStyle = 'rgba(255,255,255,.14)';
        ctx.beginPath(); ctx.arc(288, 56, 82, 0, Math.PI * 2); ctx.fill();
      }

      // 2. Banner 区：标签胶囊 + 小标题 + 主标题
      const bannerOx = opt(banner.offset_x, 0);
      const bannerOy = opt(banner.offset_y, 0);
      const labelBg = (banner.label_bg as string) || '#ffdb4d';
      const labelColor = (banner.label_color as string) || '#10213a';
      const titleColor = (banner.title_color as string) || '#ffffff';
      const labelText = txt(banner.label_text, 'TASK MALL · CAMPUS');

      roundedRect(ctx, 22 + bannerOx, 23 + bannerOy, 140, 24, 12);
      ctx.fillStyle = labelBg; ctx.fill();

      ctx.fillStyle = labelColor;
      ctx.font = `600 11px -apple-system, "PingFang SC", sans-serif`;
      ctx.textAlign = 'center';
      ctx.textBaseline = 'middle';
      ctx.fillText(labelText, 22 + bannerOx + 70, 23 + bannerOy + 12);
      ctx.textAlign = 'left'; ctx.textBaseline = 'alphabetic';

      ctx.fillStyle = titleColor;
      ctx.font = `500 15px -apple-system, "PingFang SC", sans-serif`;
      ctx.fillText(txt(banner.title_text, sampleCategory), 22 + bannerOx, 23 + bannerOy + 52);

      ctx.font = `700 25px -apple-system, "PingFang SC", sans-serif`;
      // 与 paint 一致：标题按 11 字/行切两行，基线 116，行高 34
      posterLines(sampleTitle || sampleCategory, 11).forEach((line, i) => {
        ctx.fillText(line, 22 + bannerOx, 116 + bannerOy + i * 34);
      });

      // 3. 主体卡片（transparent 跳过填充）
      const cardBg = (body.card_bg as string) || 'rgba(255,255,255,.96)';
      const categoryColor = (body.category_color as string) || '#60798d';
      const contentColor = (body.content_color as string) || '#173c58';
      const cardX = opt(body.x, 18);
      const cardY = opt(body.y, 188);
      const cardW = opt(body.bg_w, 294);
      const cardH = opt(body.bg_h, 296);
      const cardRadius = opt(body.radius, 24);

      if (cardBg.trim().toLowerCase() !== 'transparent') {
        roundedRect(ctx, cardX, cardY, cardW, cardH, cardRadius);
        ctx.fillStyle = cardBg; ctx.fill();
      }

      // 分类标签（与 paint 一致：cardX+20 / cardY+32 / 12px）
      if (sampleCategory) {
        ctx.fillStyle = categoryColor;
        ctx.font = `600 12px -apple-system, "PingFang SC", sans-serif`;
        ctx.fillText(`# ${sampleCategory}`, cardX + 20, cardY + 32);
      }

      // 正文（与 paint 一致：16px，每行 15 字，最多 2 行，行距 25）
      if (sampleContent) {
        ctx.fillStyle = contentColor;
        ctx.font = `16px -apple-system, "PingFang SC", sans-serif`;
        posterLines(sampleContent, 15).slice(0, 2).forEach((line, i) => {
          ctx.fillText(line, cardX + 20, cardY + 64 + i * 25);
        });
      }

      // 4. CTA 小标签（与 paint 一致：cardY+127 / 高 48 / 圆角 14 / 左对齐文字）
      const ctaBg = (qr.cta_bg as string) || '#edf8fc';
      const ctaX = cardX + 18;
      const ctaY = cardY + 127;
      const ctaW = cardW - 36;
      const ctaH = 48;
      if (ctaBg.trim().toLowerCase() !== 'transparent') {
        roundedRect(ctx, ctaX, ctaY, ctaW, ctaH, 14);
        ctx.fillStyle = ctaBg; ctx.fill();
      }
      ctx.fillStyle = (qr.cta_color as string) || '#173c58';
      ctx.font = `12px -apple-system, "PingFang SC", sans-serif`;
      ctx.fillText(txt(qr.cta_text, '扫码查看详情'), cardX + 33, cardY + 157);

      // 5. 二维码 + 提示文案
      const qrBaseX = opt(qr.x, 38);
      const qrBaseY = opt(qr.y, 382);
      const qrSize = opt(qr.size, 86);
      const qrBg = (qr.qr_bg as string) || '#ffffff';
      if (qrBg.trim().toLowerCase() !== 'transparent') {
        ctx.fillStyle = qrBg;
        ctx.fillRect(qrBaseX - 7, qrBaseY - 7, qrSize + 14, qrSize + 14);
      }
      // 简易 QR 占位（admin-web 不需要真实 QR 渲染）
      ctx.fillStyle = '#11344f';
      const cellSize = qrSize / 21;
      for (let r = 0; r < 21; r++) {
        for (let c = 0; c < 21; c++) {
          if ((r + c) % 2 === 0 || (r < 3 && c < 3) || (r < 3 && c >= 18) || (r >= 18 && c < 3)) {
            ctx.fillRect(qrBaseX + c * cellSize, qrBaseY + r * cellSize, cellSize + 0.5, cellSize + 0.5);
          }
        }
      }

      // 6. 辅助文案 + 品牌水印 + 底部文字（与 paint 的偏移量完全一致）
      ctx.fillStyle = (qr.helper_color as string) || '#173c58';
      ctx.font = `13px -apple-system, "PingFang SC", sans-serif`;
      ctx.fillText(txt(qr.helper_text, '扫码查看详情，分享给朋友'), qrBaseX + 112, qrBaseY + 32);

      ctx.fillStyle = (qr.brand_color as string) || '#748895';
      ctx.font = `10px -apple-system, "PingFang SC", sans-serif`;
      ctx.fillText(txt(qr.brand_watermark, '任务商城 · 校园生活'), qrBaseX + 112, qrBaseY + 56);

      ctx.fillStyle = (qr.footer_color as string) || '#ffffff';
      ctx.font = `10px -apple-system, "PingFang SC", sans-serif`;
      ctx.fillText(txt(qr.footer_text, '任务商城 · 校园成长与奖励平台'), 22, H - 17);
    };

    // 异步加载背景图（如果是 image 类型）
    let cancelled = false;
    setLoading(true);
    setErr('');

    const bg = draft.background_value || {};
    let bgUrl: string = '';
    if (draft.background_type === 'image') {
      bgUrl = (bg.image_url as string) || (bg.url as string) || '';
    }

    if (bgUrl) {
      loadImage(bgUrl).then((img) => {
        if (cancelled) return;
        drawAll(img);
        if (!img) setErr('背景图加载失败');
        setLoading(false);
      });
    } else {
      drawAll(null);
      setLoading(false);
    }

    return () => { cancelled = true; };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [draft.canvas_width, draft.canvas_height, draft.background_type,
      draft.background_value, draft.banner_config, draft.body_config, draft.qrcode_config, draft.custom_params,
      displayWidth, sampleTitle, sampleContent, sampleCategory, sampleCampus, sampleStore]);

  const downloadImage = () => {
    const canvas = canvasRef.current;
    if (!canvas) return;
    try {
      // 用原始画布物理尺寸导出（DPR 已放大，画质 ≈ 小程序 destWidth×3）
      const dataUrl = canvas.toDataURL('image/png');
      const a = document.createElement('a');
      a.href = dataUrl;
      a.download = `poster_${Date.now()}.png`;
      document.body.appendChild(a);
      a.click();
      document.body.removeChild(a);
    } catch (e) {
      // 跨域图片可能 taint canvas；此时导出会抛 SecurityError
      setErr('导出失败：背景图跨域导致 canvas 被污染，无法导出。');
    }
  };

  return (
    <div style={{ position: 'relative' }}>
      <canvas
        ref={canvasRef}
        style={{
          borderRadius: 8,
          boxShadow: '0 4px 20px rgba(15,23,42,.15)',
          display: 'block',
        }}
      />
      {loading && (
        <div style={{
          position: 'absolute', inset: 0, display: 'flex', alignItems: 'center', justifyContent: 'center',
          background: 'rgba(255,255,255,.6)', borderRadius: 8, fontSize: 12, color: '#64748b',
        }}>
          背景图加载中…
        </div>
      )}
      {err && (
        <div style={{ marginTop: 6, fontSize: 11, color: '#f87171' }}>
          {err}
        </div>
      )}
      <div style={{ marginTop: 8, display: 'flex', alignItems: 'center', justifyContent: 'space-between' }}>
        <div style={{ fontSize: 12, color: '#94a3b8' }}>
          真实 Canvas · 与小程序 SharePosterSheet 1:1 对齐
        </div>
        <button
          onClick={downloadImage}
          disabled={loading}
          style={{
            fontSize: 12, padding: '4px 12px', borderRadius: 6, border: '1px solid #20d68b',
            background: loading ? '#f1f5f9' : 'rgba(32,214,139,.12)', color: loading ? '#94a3b8' : '#0e799d',
            cursor: loading ? 'not-allowed' : 'pointer', fontWeight: 500,
          }}
        >下载预览 PNG</button>
      </div>
    </div>
  );
}
