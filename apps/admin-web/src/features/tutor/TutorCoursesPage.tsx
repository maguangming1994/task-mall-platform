import { useCallback, useEffect, useMemo, useState } from 'react'
import {
  Button,
  Card,
  Drawer,
  Input,
  Modal,
  Progress,
  Select,
  Space,
  Table,
  Tag,
  message,
} from 'antd'
import { PlusOutlined, ReloadOutlined } from '@ant-design/icons'
import type { ColumnsType } from 'antd/es/table'
import { PageHead, Pill } from '../../components/xq'
import { navigate } from '../../routes'
import {
  listTutorCourses,
  listTutorStudents,
  submitTutorCourse,
  tutorCourseStatusText,
  tutorStatusTone,
  type TutorCourse,
  type TutorCourseStatus,
  type TutorStudent,
} from '../../api/tutor'

const fmtTime = (value?: string | null) => (value ? new Date(value).toLocaleString('zh-CN', { hour12: false }) : '—')
const priceText = (course: TutorCourse) => {
  if (course.sale_type === 'free') return '免费'
  if (course.sale_type === 'points') return `${course.points_price} 积分`
  return `¥${(course.price_cents / 100).toFixed(2)}`
}

export function TutorCoursesPage() {
  const [messageApi, contextHolder] = message.useMessage()
  const [items, setItems] = useState<TutorCourse[]>([])
  const [loading, setLoading] = useState(false)
  const [keyword, setKeyword] = useState('')
  const [status, setStatus] = useState<TutorCourseStatus | 'all'>('all')
  const [studentTarget, setStudentTarget] = useState<TutorCourse | null>(null)
  const [students, setStudents] = useState<TutorStudent[]>([])
  const [studentsLoading, setStudentsLoading] = useState(false)

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const result = await listTutorCourses()
      setItems(result.items)
    } catch (cause) {
      messageApi.error(cause instanceof Error ? cause.message : '课程列表加载失败。')
    } finally {
      setLoading(false)
    }
  }, [messageApi])

  useEffect(() => { void load() }, [load])

  const filtered = useMemo(() => items.filter((course) => {
    if (status !== 'all' && course.status !== status) return false
    if (!keyword.trim()) return true
    const text = `${course.title} ${course.subtitle ?? ''} ${course.category?.name ?? ''}`.toLowerCase()
    return text.includes(keyword.trim().toLowerCase())
  }), [items, keyword, status])

  const submit = (course: TutorCourse) => {
    Modal.confirm({
      title: `提交「${course.title}」审核？`,
      content: '提交后平台将审核课程信息与章节内容，审核期间可在列表中查看进度。',
      okText: '提交审核',
      cancelText: '取消',
      onOk: async () => {
        try {
          await submitTutorCourse(course.id)
          messageApi.success('已提交审核。')
          await load()
        } catch (cause) {
          messageApi.error(cause instanceof Error ? cause.message : '提交失败。')
        }
      },
    })
  }

  const openStudents = async (course: TutorCourse) => {
    setStudentTarget(course)
    setStudents([])
    setStudentsLoading(true)
    try {
      const result = await listTutorStudents(course.id)
      setStudents(result.items)
    } catch (cause) {
      messageApi.error(cause instanceof Error ? cause.message : '学员列表加载失败。')
    } finally {
      setStudentsLoading(false)
    }
  }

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
      width: 110,
      render: (value: TutorCourseStatus, course) => (
        <Space direction="vertical" size={2}>
          <Pill tone={tutorStatusTone[value]}>{tutorCourseStatusText[value]}</Pill>
          {value === 'rejected' && course.reject_reason && (
            <span className="tutor-reject-reason" title={course.reject_reason}>{course.reject_reason}</span>
          )}
        </Space>
      ),
    },
    {
      title: '类型 / 价格',
      width: 130,
      render: (_, course) => (
        <span>
          {course.type === 'column' ? '图文专栏' : '录播课'}
          <br />
          <small className="tutor-muted">{priceText(course)}</small>
        </span>
      ),
    },
    { title: '课时', dataIndex: 'lesson_count', width: 70 },
    { title: '学员', dataIndex: 'student_count', width: 70 },
    { title: '更新时间', dataIndex: 'updated_at', width: 165, render: (value) => fmtTime(value) },
    {
      title: '操作',
      width: 210,
      render: (_, course) => (
        <Space size={4}>
          <Button type="link" size="small" onClick={() => navigate(`/tutor/courses/${course.id}`)}>编辑</Button>
          {(course.status === 'draft' || course.status === 'rejected') && (
            <Button type="link" size="small" onClick={() => submit(course)}>提交审核</Button>
          )}
          <Button type="link" size="small" onClick={() => void openStudents(course)}>学员</Button>
        </Space>
      ),
    },
  ]

  return (
    <div>
      {contextHolder}
      <PageHead
        title="我的课程"
        extra={(
          <Space>
            <Button icon={<ReloadOutlined />} onClick={() => void load()} loading={loading}>刷新</Button>
            <Button type="primary" icon={<PlusOutlined />} onClick={() => navigate('/tutor/courses/new')}>新建课程</Button>
          </Space>
        )}
      />

      <Card className="tutor-card">
        <div className="tutor-filter-row">
          <Input.Search
            allowClear
            placeholder="搜索课程名称、副标题或分类"
            style={{ maxWidth: 320 }}
            value={keyword}
            onChange={(event) => setKeyword(event.target.value)}
          />
          <Select
            style={{ width: 150 }}
            value={status}
            onChange={(value) => setStatus(value)}
            options={[
              { value: 'all', label: '全部状态' },
              ...Object.entries(tutorCourseStatusText).map(([value, label]) => ({ value, label })),
            ]}
          />
          <span className="tutor-muted">共 {filtered.length} 门课程</span>
        </div>

        <Table
          rowKey="id"
          columns={columns}
          dataSource={filtered}
          loading={loading}
          pagination={{ pageSize: 10, hideOnSinglePage: true }}
          locale={{ emptyText: '暂无课程，点击右上角「新建课程」开始。' }}
        />
      </Card>

      <Drawer
        title={studentTarget ? `「${studentTarget.title}」学员` : '课程学员'}
        width={720}
        open={Boolean(studentTarget)}
        onClose={() => setStudentTarget(null)}
      >
        <Table
          rowKey="id"
          loading={studentsLoading}
          dataSource={students}
          pagination={false}
          columns={[
            { title: '学员', dataIndex: 'nickname', render: (value) => value || '未设置昵称' },
            {
              title: '状态',
              dataIndex: 'status',
              width: 100,
              render: (value: string) => <Tag>{value === 'active' ? '学习中' : value}</Tag>,
            },
            {
              title: '进度',
              dataIndex: 'progress',
              width: 160,
              render: (value: number) => <Progress percent={Math.round((value ?? 0) * (value <= 1 ? 100 : 1))} size="small" />,
            },
            { title: '来源', dataIndex: 'source', width: 110 },
            { title: '报名时间', dataIndex: 'created_at', width: 170, render: (value) => fmtTime(value) },
          ]}
          locale={{ emptyText: '还没有学员报名该课程。' }}
        />
      </Drawer>
    </div>
  )
}