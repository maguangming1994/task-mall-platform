import { AppstoreOutlined, ArrowRightOutlined, StarFilled } from '@ant-design/icons'
import { Button, Empty } from 'antd'
import { useAdminAuth } from '../auth/AdminAuthContext'
import { findRoute, navigate, preloadPage, visibleGroups } from '../../routes'
import { useFavorites } from './FavoritesContext'

/** 收藏页：集中展示已收藏的功能页，支持一键打开与取消收藏 */
export function FavoritesPage() {
  const { navigation } = useAdminAuth()
  const favorites = useFavorites()
  const groups = visibleGroups(navigation)
  const items = (favorites?.favoritePaths ?? [])
    .map((path) => findRoute(path, groups))
    .filter((info): info is NonNullable<typeof info> => Boolean(info))

  return (
    <div className="xq-page xq-apps">
      <div className="xq-apps-head">
        <div className="xq-apps-title">
          <h2>我的收藏</h2>
          <p>把常用功能页收藏到这里，随时一键打开；在应用中心卡片或页面顶部点星标即可添加。</p>
          <div className="xq-apps-chips">
            <span>{items.length} 个收藏</span>
          </div>
        </div>
        <Button icon={<AppstoreOutlined />} onClick={() => navigate('/apps')}>
          去应用中心添加
        </Button>
      </div>

      {items.length === 0 ? (
        <div className="xq-card">
          <Empty description="还没有收藏，去应用中心点击卡片右上角的星标即可添加" />
        </div>
      ) : (
        <div className="xq-apps-grid">
          {items.map(({ group, page }) => (
            <div className="xq-apps-card-wrap" key={page.path}>
              <button type="button" className="xq-apps-card" onMouseEnter={() => preloadPage(page.path)} onClick={() => navigate(page.path)}>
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
              <button
                type="button"
                className="xq-apps-fav is-active"
                aria-label={`取消收藏${page.title}`}
                title="取消收藏"
                disabled={favorites?.favoriteSyncing}
                onClick={() => favorites?.toggleFavorite(page.path, page.title)}
              >
                <StarFilled />
              </button>
            </div>
          ))}
        </div>
      )}
    </div>
  )
}