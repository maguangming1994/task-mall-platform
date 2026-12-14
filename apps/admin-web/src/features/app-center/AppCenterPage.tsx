import { useMemo, useState, type CSSProperties, type ReactNode } from 'react'
import { Empty, Input } from 'antd'
import { ArrowRightOutlined, SearchOutlined, StarFilled, StarOutlined } from '@ant-design/icons'
import { pinyin } from 'pinyin-pro'
import { useAdminAuth } from '../auth/AdminAuthContext'
import { useFavorites } from '../favorites/FavoritesContext'
import { navigate, preloadPage, visibleGroups } from '../../routes'

/** 单个字段的检索索引：原文、全拼、拼音首字母 */
interface SearchEntry {
  plain: string
  full: string
  initials: string
}

function toSearchEntry(text: string): SearchEntry {
  return {
    plain: text.toLowerCase(),
    full: pinyin(text, { toneType: 'none', separator: '' }).toLowerCase(),
    initials: pinyin(text, { pattern: 'first', toneType: 'none', type: 'array' }).join('').toLowerCase(),
  }
}

/**
 * 匹配规则：中文、全拼按包含匹配；拼音首字母按有序包含匹配。
 * 既支持从首字开始（hd → 活动运营），也支持命中中间的连续片段（hd → 功能灰度发布）。
 */
function matchesQuery(entries: SearchEntry[], query: string) {
  return entries.some((entry) =>
    entry.plain.includes(query) || entry.full.includes(query) || entry.initials.includes(query))
}

function GroupBadge({ accent, icon }: { accent: string; icon: ReactNode }) {
  return (
    <span className="xq-apps-group-badge" style={{ background: accent }}>
      {icon}
    </span>
  )
}

export function AppCenterPage() {
  const { navigation } = useAdminAuth()
  const favorites = useFavorites()
  const [keyword, setKeyword] = useState('')

  const groups = useMemo(
    () => visibleGroups(navigation)
      .map((group) => ({ ...group, pages: group.pages.filter((page) => page.path !== '/apps' && page.path !== '/favorites') }))
      .filter((group) => group.pages.length > 0),
    [navigation],
  )

  const query = keyword.trim().toLowerCase()
  const indexed = useMemo(
    () => groups.map((group) => ({
      group,
      pages: group.pages.map((page) => ({
        page,
        entries: [page.title, page.description, group.label].map(toSearchEntry),
      })),
    })),
    [groups],
  )
  const filtered = useMemo(
    () => indexed
      .map(({ group, pages }) => ({
        ...group,
        pages: query === ''
          ? pages.map((item) => item.page)
          : pages.filter((item) => matchesQuery(item.entries, query)).map((item) => item.page),
      }))
      .filter((group) => group.pages.length > 0),
    [indexed, query],
  )

  const total = groups.reduce((sum, group) => sum + group.pages.length, 0)
  const matched = filtered.reduce((sum, group) => sum + group.pages.length, 0)

  return (
    <div className="xq-page xq-apps">
      <div className="xq-apps-head">
        <div className="xq-apps-title">
          <h2>应用中心</h2>
          <p>全部模块与功能入口集中在此，按业务分类快速进入，不必逐层展开左侧导航。</p>
          <div className="xq-apps-chips">
            <span>{groups.length} 个业务分组</span>
            <span>{total} 个功能入口</span>
            {query !== '' && <span className="match">匹配 {matched} 个</span>}
          </div>
        </div>
        <Input
          allowClear
          className="xq-apps-search"
          value={keyword}
          onChange={(event) => setKeyword(event.target.value)}
          prefix={<SearchOutlined />}
          placeholder="搜索模块或功能入口（支持拼音首字母）"
          aria-label="搜索模块或功能入口，支持中文、全拼与拼音首字母"
        />
      </div>

      {filtered.length === 0 && (
        <div className="xq-card">
          <Empty description={`没有找到与「${keyword.trim()}」相关的入口`} />
        </div>
      )}

      {filtered.map((group) => (
        <section
          className="xq-apps-group"
          key={group.key}
          style={{ '--apps-accent': group.accent } as CSSProperties}
        >
          <div className="xq-apps-group-head">
            <GroupBadge accent={group.accent} icon={group.icon} />
            <h3>{group.label}</h3>
            <span className="count">{group.pages.length}</span>
            <i className="rule" />
          </div>
          <div className="xq-apps-grid">
            {group.pages.map((page) => {
              const favorited = favorites?.favoritePaths.includes(page.path) ?? false
              return (
                <div className="xq-apps-card-wrap" key={page.path}>
                  <button
                    type="button"
                    className="xq-apps-card"
                    onMouseEnter={() => preloadPage(page.path)}
                    onFocus={() => preloadPage(page.path)}
                    onClick={() => navigate(page.path)}
                  >
                    <span
                      className="xq-apps-icon"
                      style={{ color: group.accent, background: `${group.accent}14` }}
                    >
                      {page.icon}
                    </span>
                    <span className="xq-apps-body">
                      <b>{page.title}</b>
                      <p>{page.description}</p>
                    </span>
                    <ArrowRightOutlined className="xq-apps-arrow" />
                  </button>
                  {favorites ? (
                    <button
                      type="button"
                      className={favorited ? 'xq-apps-fav is-active' : 'xq-apps-fav'}
                      aria-label={favorited ? `取消收藏${page.title}` : `收藏${page.title}`}
                      title={favorited ? '取消收藏' : '收藏'}
                      disabled={favorites.favoriteSyncing}
                      onClick={() => favorites.toggleFavorite(page.path, page.title)}
                    >
                      {favorited ? <StarFilled /> : <StarOutlined />}
                    </button>
                  ) : null}
                </div>
              )
            })}
          </div>
        </section>
      ))}
    </div>
  )
}
