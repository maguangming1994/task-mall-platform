import type { CSSProperties, ReactNode } from 'react'

import { useEffect, useState } from 'react'

/* 校圈 Admin 设计稿共用小组件（样式类见 src/styles/xq.css） */

/**
 * 后台统一用户头像：有图显示图，加载失败或没有图时回退到昵称首字。
 * 头像地址来自后端统一解析，替换头像后各页面会拿到同一个最新地址。
 */
export function UserAvatar({ src, name, size = 34, className = 'ava' }: { src?: string | null; name?: string | null; size?: number; className?: string }) {
  const [failed, setFailed] = useState(false)
  useEffect(() => { setFailed(false) }, [src])
  const label = (name || '·').slice(0, 1)
  const base = { width: size, height: size, borderRadius: '50%', flex: 'none' as const }

  if (src && !failed) {
    return (
      <img
        className={className}
        src={src}
        alt=""
        width={size}
        height={size}
        referrerPolicy="no-referrer"
        loading="lazy"
        onError={() => setFailed(true)}
        style={{ ...base, objectFit: 'cover', display: 'block' }}
      />
    )
  }

  return (
    <span className={className} style={{ ...base, background: '#d9f2e3', color: '#15803d', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontWeight: 700, fontSize: Math.max(12, Math.round(size * 0.42)) }}>
      {label}
    </span>
  )
}

export function PageHead({ title, extra }: { title: string; extra?: ReactNode }) {
  return (
    <div className="xq-page-head">
      <h2>{title}</h2>
      <div>{extra}</div>
    </div>
  )
}

export type PillTone = 'green' | 'orange' | 'red' | 'gray' | 'blue'

export function Pill({ tone, children }: { tone: PillTone; children: ReactNode }) {
  return <span className={`xq-pill ${tone}`}>{children}</span>
}

export function StatCard({ title, value, delta, valueColor }: { title: string; value: ReactNode; delta?: ReactNode; valueColor?: string }) {
  return (
    <div className="xq-stat">
      <div className="t">{title}</div>
      <div className="v" style={valueColor ? { color: valueColor } : undefined}>{value}</div>
      <div className="d">{delta ?? ' '}</div>
    </div>
  )
}

export function DeltaUp({ value, suffix = '较昨日' }: { value?: number | null; suffix?: string }) {
  if (value === undefined || value === null) return <> </>
  const up = value >= 0
  return <span className={up ? 'up' : 'down'} style={{ color: up ? '#16a34a' : '#dc2626' }}>{up ? '↑' : '↓'} {Math.abs(value)}% {suffix}</span>
}

export function UCell({ name, sub, avatar }: { name: string; sub?: ReactNode; avatar?: string | null }) {
  return (
    <span className="xq-ucell">
      <UserAvatar src={avatar} name={name} />
      <span>
        <span className="nm" style={{ display: 'block' }}>{name}</span>
        {sub ? <span className="id">{sub}</span> : null}
      </span>
    </span>
  )
}

export function PCell({ name, sub, img }: { name: string; sub?: ReactNode; img?: string | null }) {
  return (
    <span className="xq-pcell">
      {img ? <img src={img} alt="" /> : <span className="ph">图</span>}
      <span>
        <span className="nm" style={{ display: 'block' }}>{name}</span>
        {sub ? <span className="sku">{sub}</span> : null}
      </span>
    </span>
  )
}

export function Card({ title, children, style, bodyStyle }: { title?: ReactNode; children: ReactNode; style?: CSSProperties; bodyStyle?: CSSProperties }) {
  return (
    <div className="xq-card" style={style}>
      {title ? <p className="xq-card-title">{title}</p> : null}
      <div style={bodyStyle}>{children}</div>
    </div>
  )
}

export function Links({ items }: { items: Array<{ label: string; danger?: boolean; muted?: boolean; onClick?: () => void } | null | false> }) {
  return (
    <span style={{ whiteSpace: 'nowrap' }}>
      {items.filter(Boolean).map((it) => {
        const item = it as { label: string; danger?: boolean; muted?: boolean; onClick?: () => void }
        return <a key={item.label} className={`xq-link${item.danger ? ' danger' : ''}${item.muted ? ' muted' : ''}`} onClick={item.onClick}>{item.label}</a>
      })}
    </span>
  )
}
