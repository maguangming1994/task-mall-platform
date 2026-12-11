import type { ReactNode } from 'react'
import { Avatar, Button, Layout, Menu, Tag } from 'antd'
import {
  BookOutlined,
  DashboardOutlined,
  LogoutOutlined,
  PlusOutlined,
} from '@ant-design/icons'
import { navigate } from '../../routes'
import type { TutorUser } from '../../api/tutor'

const { Sider, Header, Content } = Layout

const menuItems = [
  { key: '/tutor/workbench', icon: <DashboardOutlined />, label: '导师工作台' },
  { key: '/tutor/courses', icon: <BookOutlined />, label: '我的课程' },
]

export function TutorLayout({
  user,
  activePath,
  onLogout,
  children,
}: {
  user: TutorUser | null
  activePath: string
  onLogout: () => void
  children: ReactNode
}) {
  const selected = activePath.startsWith('/tutor/courses') ? '/tutor/courses' : '/tutor/workbench'

  return (
    <Layout className="tutor-shell">
      <Sider width={220} className="tutor-sider" breakpoint="lg" collapsedWidth={0} trigger={null}>
        <div className="tutor-brand">
          <span className="tutor-brand-logo">校</span>
          <span>
            <strong>导师工作台</strong>
            <small>PC 建课中心</small>
          </span>
        </div>
        <Menu
          mode="inline"
          theme="dark"
          selectedKeys={[selected]}
          items={menuItems}
          onClick={({ key }) => navigate(String(key))}
        />
        <div className="tutor-sider-foot">课程内容云端存储 · 小程序同步可见</div>
      </Sider>

      <Layout>
        <Header className="tutor-header">
          <div className="tutor-header-nav">
            {menuItems.map((item) => (
              <Button
                key={item.key}
                type={selected === item.key ? 'primary' : 'text'}
                icon={item.icon}
                onClick={() => navigate(item.key)}
              >
                {item.label}
              </Button>
            ))}
            <Button icon={<PlusOutlined />} onClick={() => navigate('/tutor/courses/new')}>
              新建课程
            </Button>
          </div>
          <div className="tutor-header-user">
            <Tag color="green">导师</Tag>
            <Avatar size={32}>{user?.nickname?.slice(0, 1) || '导'}</Avatar>
            <span className="tutor-header-name">{user?.nickname || '导师账号'}</span>
            <Button type="text" icon={<LogoutOutlined />} onClick={onLogout}>退出</Button>
          </div>
        </Header>
        <Content className="tutor-content">{children}</Content>
      </Layout>
    </Layout>
  )
}