import { useCallback, useEffect, useState } from 'react'
import { Alert, Button, Card, Space, Table, message } from 'antd'
import { PlusOutlined, ReloadOutlined } from '@ant-design/icons'
import type { ColumnsType } from 'antd/es/table'
import { PageHead, Pill, StatCard } from '../../components/xq'
import { navigate } from '../../routes'
import {
  getTutorDashboard,
  listTutorCourses,
  tutorCourseStatusText,
  tutorStatusTone,
  type TutorCourse,
  type TutorDashboard,
  type TutorUser,
} from '../../api/tutor'

const fmtTime = (value?: string | null) => (value ? new Date(value).toLocaleString('zh-CN', { hour12: false }) : '—')

export function TutorWorkbenchPage({ user }: { user: TutorUser | null }) {
  const [messageApi, contextHolder] = message.useMessage()
  const [dashboard, setDashboard] = useState<TutorDashboard | null>(null)
  const [courses, setCourses] = useState<TutorCourse[]>([])
  const [loading, setLoading] = useState(false)

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const [summary, list] = await Promise.all([getTutorDashboard(), listTutorCourses()])
      setDashboard(summary)
      setCourses(list.items)
    } catch (cause) {
      messageApi.error(cause instanceof Error ? cause.message : '导师数据加载失败。')
    } finally {
      setLoading(false)
    }
  }, [messageApi])

  useEffect(() => { void load() }, [load])

  const columns: ColumnsType<TutorCourse> = [
    {
      title: '课程',
      dataIndex: 'title',
      render: (_, course) => (
        <div className="tutor-course-cell">
          {course.cover ? <img src={course.cover} alt="" /> : <span className="tutor-cover-fallback">课</span>}
          <span>
            <strong>{course.title}</strong>
            <small>{course.subtitle || course.category?.name || '未设置分类'}</small>
          </span>
        </div>
      ),
    },
    {
      title: '状态',
      dataIndex: 'status',
      width: 100,
      render: (status: TutorCourse['status']) => <Pill tone={tutorStatusTone[status]}>{tutorCourseStatusText[status]}</Pill>,
    },
    { title: '课时', dataIndex: 'lesson_count', width: 80 },
    { title: '学员', dataIndex: 'student_count', width: 80 },
    { title: '更新时间', dataIndex: 'updated_at', width: 170, render: (value) => fmtTime(value) },
    {
      title: '操作',
      width: 100,
      render: (_, course) => (
        <Button type="link" onClick={() => navigate(`/tutor/courses/${course.id}`)}>编辑</Button>
      ),
    },
  ]

  return (
    <div>
      {contextHolder}
      <PageHead
        title="导师工作台"
        extra={(
          <Space>
            <Button icon={<ReloadOutlined />} onClick={() => void load()} loading={loading}>刷新</Button>
            <Button type="primary" icon={<PlusOutlined />} onClick={() => navigate('/tutor/courses/new')}>新建课程</Button>
          </Space>
        )}
      />

      <p className="tutor-welcome">
        {user?.nickname ? `${user.nickname}，` : ''}欢迎回来。这里可以管理你的课程、章节与学员。
      </p>

      {dashboard && dashboard.rejected_count > 0 && (
        <Alert
          type="warning"
          showIcon
          style={{ marginBottom: 16 }}
          message={`有 ${dashboard.rejected_count} 门课程被驳回，请查看驳回原因后修改重新提交。`}
          action={<Button size="small" onClick={() => navigate('/tutor/courses')}>去处理</Button>}
        />
      )}

      <div className="tutor-stat-grid">
        <StatCard title="课程总数" value={dashboard?.course_count ?? '—'} />
        <StatCard title="已上架" value={dashboard?.published_count ?? '—'} valueColor="#16a34a" />
        <StatCard title="待审核" value={dashboard?.pending_count ?? '—'} valueColor="#d97706" />
        <StatCard title="累计学员" value={dashboard?.student_count ?? '—'} valueColor="#2563eb" />
      </div>

      <Card
        title="最近课程"
        extra={<Button type="link" onClick={() => navigate('/tutor/courses')}>查看全部</Button>}
        className="tutor-card"
      >
        <Table
          rowKey="id"
          columns={columns}
          dataSource={courses.slice(0, 5)}
          loading={loading}
          pagination={false}
          locale={{ emptyText: '还没有课程，点击右上角「新建课程」开始。' }}
        />
      </Card>
    </div>
  )
}