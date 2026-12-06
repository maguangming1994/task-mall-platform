import { Tabs, Typography } from 'antd'
import { useState } from 'react'
import { BottomNavPage } from './BottomNavPage'
import { DecorationEditorTab } from './DecorationEditorTab'
import { ReceiptTemplatePage } from './ReceiptTemplatePage'
import { SchemeListPage } from './SchemeListPage'
import { TemplateLibraryPage } from './TemplateLibraryPage'

export function DecorationPage() {
  const [activeKey, setActiveKey] = useState('schemes')

  return <>
    <div className="page-heading">
      <div>
        <Typography.Text className="eyebrow">可视化页面配置</Typography.Text>
        <Typography.Title level={2}>装修中心</Typography.Title>
        <Typography.Paragraph type="secondary">
          页面方案支持同一页面保存多套装修并按学校生效；底部导航独立于页面装修，统一配置 H5 与小程序的底部 TabBar；小票模板可装修 58mm / 80mm 小票页面。
        </Typography.Paragraph>
      </div>
    </div>
    <Tabs
      activeKey={activeKey}
      onChange={setActiveKey}
      items={[
        { key: 'schemes', label: '页面方案', children: <SchemeListPage onOpenLiveEditor={() => setActiveKey('editor')} /> },
        { key: 'templates', label: '模板库', children: <TemplateLibraryPage /> },
        { key: 'editor', label: '页面装修', children: <DecorationEditorTab /> },
        { key: 'bottom-nav', label: '底部导航', children: <BottomNavPage /> },
        { key: 'receipt', label: '小票模板', children: <ReceiptTemplatePage /> },
      ]}
    />
  </>
}
