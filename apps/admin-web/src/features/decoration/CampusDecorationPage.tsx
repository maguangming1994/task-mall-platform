import { Typography } from 'antd'
import { SchemeListPage } from './SchemeListPage'

export function CampusDecorationPage() {
  return <>
    <div className="page-heading">
      <div>
        <Typography.Text className="eyebrow">CAMPUS DECORATION</Typography.Text>
        <Typography.Title level={2}>本校装修</Typography.Title>
        <Typography.Paragraph type="secondary">
          装修本校的首页、社区、商城与个人中心页面，保存并启用后只对本校师生生效，其他学校继续使用全站装修。
        </Typography.Paragraph>
      </div>
    </div>
    <SchemeListPage campusScoped />
  </>
}
