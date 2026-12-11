import { useCallback, useEffect, useRef, useState } from 'react'
import {
  Alert,
  Button,
  Card,
  Col,
  Divider,
  Empty,
  Form,
  Input,
  InputNumber,
  Popconfirm,
  Row,
  Select,
  Space,
  Spin,
  Switch,
  Tag,
  message,
} from 'antd'
import {
  ArrowLeftOutlined,
  CloudUploadOutlined,
  DeleteOutlined,
  PlusOutlined,
  SaveOutlined,
  SendOutlined,
} from '@ant-design/icons'
import { Pill } from '../../components/xq'
import { navigate } from '../../routes'
import {
  createTutorCourse,
  getTutorCourse,
  getTutorMeta,
  saveTutorOutline,
  submitTutorCourse,
  tutorCourseStatusText,
  tutorStatusTone,
  updateTutorCourse,
  uploadTutorMedia,
  type TutorAccessType,
  type TutorChapter,
  type TutorCourseDetail,
  type TutorCourseStatus,
  type TutorLesson,
  type TutorLessonType,
  type TutorMeta,
  type TutorSaleType,
  type TutorCourseType,
} from '../../api/tutor'

interface EditorLesson {
  key: string
  type: TutorLessonType
  title: string
  media_url: string
  duration_seconds: number
  content: string
  is_trial: boolean
  quizText: string
  uploading: boolean
}

interface EditorChapter {
  key: string
  title: string
  lessons: EditorLesson[]
}

interface CourseFormValues {
  title: string
  subtitle?: string
  cover?: string
  intro?: string
  category_id?: string
  type: TutorCourseType
  sale_type: TutorSaleType
  access_type: TutorAccessType
  access_rules?: string[]
  price_yuan?: number
  original_price_yuan?: number
  points_price?: number
  visible_scope: 'campus' | 'all'
}

const uid = () => (
  typeof crypto !== 'undefined' && 'randomUUID' in crypto
    ? crypto.randomUUID()
    : `${Date.now()}-${Math.random().toString(36).slice(2, 10)}`
)

const maxUploadBytes = 100 * 1024 * 1024

function toEditorLesson(lesson: TutorLesson): EditorLesson {
  return {
    key: uid(),
    type: lesson.type,
    title: lesson.title,
    media_url: lesson.media_url ?? '',
    duration_seconds: lesson.duration_seconds ?? 0,
    content: lesson.content ?? '',
    is_trial: Boolean(lesson.is_trial),
    quizText: JSON.stringify(lesson.quiz?.questions ?? [], null, 2),
    uploading: false,
  }
}

function toEditorChapter(chapter: TutorChapter): EditorChapter {
  return {
    key: uid(),
    title: chapter.title,
    lessons: chapter.lessons.map(toEditorLesson),
  }
}

function readVideoDuration(file: File): Promise<number> {
  return new Promise((resolve) => {
    const url = URL.createObjectURL(file)
    const video = document.createElement('video')
    video.preload = 'metadata'
    video.onloadedmetadata = () => {
      const duration = Math.round(video.duration || 0)
      URL.revokeObjectURL(url)
      resolve(duration)
    }
    video.onerror = () => {
      URL.revokeObjectURL(url)
      resolve(0)
    }
    video.src = url
  })
}

export function TutorCourseEditorPage({ courseId }: { courseId: string | null }) {
  const [form] = Form.useForm<CourseFormValues>()
  const [messageApi, contextHolder] = message.useMessage()
  const [meta, setMeta] = useState<TutorMeta | null>(null)
  const [course, setCourse] = useState<TutorCourseDetail | null>(null)
  const [chapters, setChapters] = useState<EditorChapter[]>([])
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [submitting, setSubmitting] = useState(false)
  const [coverUploading, setCoverUploading] = useState(false)
  const coverInputRef = useRef<HTMLInputElement>(null)
  const videoInputRef = useRef<HTMLInputElement>(null)
  const videoTargetRef = useRef<string | null>(null)
  const cover = Form.useWatch('cover', form)
  const accessType = Form.useWatch('access_type', form)
  const saleType = Form.useWatch('sale_type', form)

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const metaResult = await getTutorMeta()
      setMeta(metaResult)
      if (courseId) {
        const result = await getTutorCourse(courseId)
        const detail = result.course
        setCourse(detail)
        form.setFieldsValue({
          title: detail.title,
          subtitle: detail.subtitle ?? '',
          cover: detail.cover ?? '',
          intro: detail.intro ?? '',
          category_id: detail.category?.id,
          type: detail.type,
          sale_type: detail.sale_type,
          access_type: detail.access_type,
          access_rules: detail.access_rules,
          price_yuan: detail.price_cents / 100,
          original_price_yuan: detail.original_price_cents / 100,
          points_price: detail.points_price,
          visible_scope: detail.visible_scope,
        })
        setChapters(detail.chapters.map(toEditorChapter))
      } else {
        setCourse(null)
        form.setFieldsValue({
          title: '',
          subtitle: '',
          cover: '',
          intro: '',
          type: 'video',
          sale_type: 'free',
          access_type: 'free',
          access_rules: [],
          price_yuan: 0,
          original_price_yuan: 0,
          points_price: 0,
          visible_scope: 'campus',
        })
        setChapters([
          { key: uid(), title: '第一章', lessons: [newLesson()] },
        ])
      }
    } catch (cause) {
      messageApi.error(cause instanceof Error ? cause.message : '课程加载失败。')
    } finally {
      setLoading(false)
    }
  }, [courseId, form, messageApi])

  useEffect(() => { void load() }, [load])

  function newLesson(): EditorLesson {
    return {
      key: uid(),
      type: 'video',
      title: '新课时',
      media_url: '',
      duration_seconds: 0,
      content: '',
      is_trial: false,
      quizText: '[]',
      uploading: false,
    }
  }

  const addChapter = () => {
    setChapters((previous) => [...previous, { key: uid(), title: `第 ${previous.length + 1} 章`, lessons: [] }])
  }

  const removeChapter = (chapterKey: string) => {
    setChapters((previous) => previous.filter((chapter) => chapter.key !== chapterKey))
  }

  const patchChapter = (chapterKey: string, patch: Partial<EditorChapter>) => {
    setChapters((previous) => previous.map((chapter) => (
      chapter.key === chapterKey ? { ...chapter, ...patch } : chapter
    )))
  }

  const patchLesson = (chapterKey: string, lessonKey: string, patch: Partial<EditorLesson>) => {
    setChapters((previous) => previous.map((chapter) => (
      chapter.key === chapterKey
        ? {
            ...chapter,
            lessons: chapter.lessons.map((lesson) => (lesson.key === lessonKey ? { ...lesson, ...patch } : lesson)),
          }
        : chapter
    )))
  }

  const addLesson = (chapterKey: string) => {
    setChapters((previous) => previous.map((chapter) => (
      chapter.key === chapterKey ? { ...chapter, lessons: [...chapter.lessons, newLesson()] } : chapter
    )))
  }

  const removeLesson = (chapterKey: string, lessonKey: string) => {
    setChapters((previous) => previous.map((chapter) => (
      chapter.key === chapterKey
        ? { ...chapter, lessons: chapter.lessons.filter((lesson) => lesson.key !== lessonKey) }
        : chapter
    )))
  }

  const uploadCover = async (file: File) => {
    if (!file.type.startsWith('image/')) {
      messageApi.error('课程封面必须是图片文件。')
      return
    }
    if (file.size > maxUploadBytes) {
      messageApi.error('封面不能超过 100MB。')
      return
    }
    setCoverUploading(true)
    try {
      const asset = await uploadTutorMedia(file)
      form.setFieldValue('cover', asset.url)
      messageApi.success('封面上传成功，已自动回填地址。')
    } catch (cause) {
      messageApi.error(cause instanceof Error ? cause.message : '封面上传失败。')
    } finally {
      setCoverUploading(false)
    }
  }

  const uploadLessonVideo = async (file: File) => {
    const target = videoTargetRef.current
    videoTargetRef.current = null
    if (!target) return
    if (!file.type.startsWith('video/')) {
      messageApi.error('请选择视频文件。')
      return
    }
    if (file.size > maxUploadBytes) {
      messageApi.error('视频不能超过 100MB，建议压缩后再上传。')
      return
    }
    const [chapterKey, lessonKey] = target.split(':')
    patchLesson(chapterKey, lessonKey, { uploading: true })
    try {
      const [asset, duration] = await Promise.all([uploadTutorMedia(file), readVideoDuration(file)])
      setChapters((previous) => previous.map((chapter) => (
        chapter.key === chapterKey
          ? {
              ...chapter,
              lessons: chapter.lessons.map((lesson) => (
                lesson.key === lessonKey
                  ? {
                      ...lesson,
                      media_url: asset.url,
                      duration_seconds: lesson.duration_seconds || duration,
                      uploading: false,
                    }
                  : lesson
              )),
            }
          : chapter
      )))
      messageApi.success('视频上传成功，地址和时长已自动回填。')
    } catch (cause) {
      patchLesson(chapterKey, lessonKey, { uploading: false })
      messageApi.error(cause instanceof Error ? cause.message : '视频上传失败。')
    }
  }

  const basicPayload = (values: CourseFormValues) => ({
    title: values.title.trim(),
    subtitle: values.subtitle?.trim() || null,
    cover: values.cover?.trim() || null,
    intro: values.intro?.trim() || null,
    category_id: values.category_id || null,
    type: values.type,
    access_type: values.access_type,
    access_rules: values.access_type === 'permission' ? values.access_rules ?? [] : [],
    sale_type: values.sale_type,
    price_cents: values.access_type === 'paid' ? Math.round(Number(values.price_yuan || 0) * 100) : 0,
    original_price_cents: values.access_type === 'paid' ? Math.round(Number(values.original_price_yuan || 0) * 100) : 0,
    points_price: values.access_type === 'paid' ? Math.max(0, Math.floor(Number(values.points_price || 0))) : 0,
    visible_scope: values.visible_scope,
  })

  const outlinePayload = () => chapters.map((chapter) => ({
    title: chapter.title.trim() || '未命名章节',
    lessons: chapter.lessons.map((lesson) => {
      let quiz: Record<string, unknown> | null = null
      if (lesson.type === 'quiz') {
        let questions: unknown
        try {
          questions = JSON.parse(lesson.quizText || '[]')
        } catch {
          throw new Error(`「${lesson.title || '未命名课时'}」的测验题目不是合法 JSON。`)
        }
        if (!Array.isArray(questions)) throw new Error('测验题目必须是 JSON 数组。')
        quiz = { pass_score: 60, max_attempts: 3, questions }
      }
      return {
        type: lesson.type,
        title: lesson.title.trim() || '未命名课时',
        media_url: lesson.media_url.trim() || null,
        duration_seconds: Math.max(0, Math.floor(Number(lesson.duration_seconds || 0))),
        content: lesson.content || null,
        is_trial: lesson.is_trial,
        quiz,
      }
    }),
  }))

  const persist = async (notify = true): Promise<string | null> => {
    const values = await form.validateFields()
    const payload = basicPayload(values)
    let id = courseId
    if (!id) {
      const created = await createTutorCourse(payload)
      id = created.course.id
      setCourse({ ...created.course, intro: payload.intro, chapters: [] })
      navigate(`/tutor/courses/${id}`)
    } else {
      await updateTutorCourse(id, payload)
    }
    if (chapters.length > 0) {
      await saveTutorOutline(id, outlinePayload())
    }
    if (notify) messageApi.success('课程已保存。')
    return id
  }

  const save = async () => {
    setSaving(true)
    try {
      await persist()
    } catch (cause) {
      messageApi.error(cause instanceof Error ? cause.message : '保存失败。')
    } finally {
      setSaving(false)
    }
  }

  const saveAndSubmit = async () => {
    setSubmitting(true)
    try {
      const id = await persist(false)
      if (!id) return
      await submitTutorCourse(id)
      messageApi.success('已提交审核，请等待平台审核结果。')
      navigate('/tutor/courses')
    } catch (cause) {
      messageApi.error(cause instanceof Error ? cause.message : '提交失败。')
    } finally {
      setSubmitting(false)
    }
  }

  if (loading) {
    return <div className="tutor-editor-loading"><Spin size="large" tip="正在加载课程..." /></div>
  }

  const status: TutorCourseStatus | null = course?.status ?? null
  const editable = status === null || status === 'draft' || status === 'rejected'

  return (
    <div>
      {contextHolder}
      <input
        ref={coverInputRef}
        type="file"
        accept="image/jpeg,image/png,image/webp"
        hidden
        onChange={(event) => {
          const file = event.target.files?.[0]
          event.target.value = ''
          if (file) void uploadCover(file)
        }}
      />
      <input
        ref={videoInputRef}
        type="file"
        accept="video/mp4,video/quicktime,video/webm"
        hidden
        onChange={(event) => {
          const file = event.target.files?.[0]
          event.target.value = ''
          if (file) void uploadLessonVideo(file)
        }}
      />

      <div className="tutor-editor-head">
        <Space>
          <Button icon={<ArrowLeftOutlined />} onClick={() => navigate('/tutor/courses')}>返回</Button>
          <h2>{courseId ? '编辑课程' : '新建课程'}</h2>
          {status && <Pill tone={tutorStatusTone[status]}>{tutorCourseStatusText[status]}</Pill>}
        </Space>
        <Space>
          <Button icon={<SaveOutlined />} onClick={() => void save()} loading={saving} disabled={!editable || submitting}>
            保存
          </Button>
          <Button
            type="primary"
            icon={<SendOutlined />}
            onClick={() => void saveAndSubmit()}
            loading={submitting}
            disabled={!editable || saving}
          >
            保存并提交审核
          </Button>
        </Space>
      </div>

      {status === 'rejected' && course?.reject_reason && (
        <Alert type="error" showIcon style={{ marginBottom: 16 }} message="课程被驳回" description={course.reject_reason} />
      )}
      {status && !editable && (
        <Alert
          type="info"
          showIcon
          style={{ marginBottom: 16 }}
          message="当前状态不可编辑"
          description="审核中、已上架或已下架的课程暂不支持修改，请等待审核结果或联系平台运营。"
        />
      )}

      <Form form={form} layout="vertical" disabled={!editable} className="tutor-editor-form">
        <Card title="基本信息" className="tutor-card">
          <Row gutter={20}>
            <Col xs={24} lg={15}>
              <Form.Item name="title" label="课程标题" rules={[{ required: true, message: '请输入课程标题' }, { max: 120 }]}>
                <Input placeholder="例如：大学生求职面试实战课" size="large" />
              </Form.Item>
              <Form.Item name="subtitle" label="副标题" rules={[{ max: 200 }]}>
                <Input placeholder="一句话说明课程亮点（选填）" />
              </Form.Item>
              <Form.Item name="cover" label="课程封面">
                <Input
                  placeholder="上传后自动回填，也可粘贴图片 URL"
                  addonAfter={(
                    <Button
                      type="text"
                      size="small"
                      icon={<CloudUploadOutlined />}
                      loading={coverUploading}
                      onClick={() => coverInputRef.current?.click()}
                    >
                      上传封面
                    </Button>
                  )}
                />
              </Form.Item>
              {cover && <img className="tutor-cover-preview" src={cover} alt="课程封面预览" />}
              <Form.Item name="intro" label="课程介绍">
                <Input.TextArea rows={5} placeholder="介绍课程适合人群、学习收获与授课方式" />
              </Form.Item>
            </Col>
            <Col xs={24} lg={9}>
              <Form.Item name="type" label="课程类型">
                <Select options={meta?.types ?? [{ value: 'video', label: '录播课' }, { value: 'column', label: '图文专栏' }]} />
              </Form.Item>
              <Form.Item name="category_id" label="课程分类">
                <Select
                  allowClear
                  placeholder="请选择分类"
                  options={(meta?.categories ?? []).map((category) => ({ value: category.id, label: category.name }))}
                />
              </Form.Item>
              <Form.Item name="visible_scope" label="可见范围">
                <Select
                  options={[
                    { value: 'campus', label: '仅本校可见' },
                    { value: 'all', label: '允许跨校区售卖', disabled: meta ? !meta.cross_campus_enabled : false },
                  ]}
                />
              </Form.Item>
              <Divider plain>售卖与权限</Divider>
              <Form.Item name="sale_type" label="售卖方式">
                <Select
                  options={meta?.sale_types ?? [
                    { value: 'free', label: '免费' },
                    { value: 'points', label: '积分' },
                    { value: 'cash', label: '付费' },
                  ]}
                />
              </Form.Item>
              <Form.Item name="access_type" label="访问权限">
                <Select
                  options={meta?.access_types ?? [
                    { value: 'free', label: '免费课程' },
                    { value: 'paid', label: '收费课程' },
                    { value: 'permission', label: '权限课程' },
                  ]}
                />
              </Form.Item>
              {accessType === 'permission' && (
                <Form.Item name="access_rules" label="访问条件">
                  <Select
                    mode="multiple"
                    placeholder="选择需要满足的条件"
                    options={(meta?.access_rules ?? []).map((rule) => ({ value: rule.value, label: rule.label }))}
                  />
                </Form.Item>
              )}
              {accessType === 'paid' && (
                <Row gutter={12}>
                  <Col span={12}>
                    <Form.Item name="price_yuan" label="售价（元）">
                      <InputNumber min={0} precision={2} style={{ width: '100%' }} />
                    </Form.Item>
                  </Col>
                  <Col span={12}>
                    <Form.Item name="original_price_yuan" label="原价（元）">
                      <InputNumber min={0} precision={2} style={{ width: '100%' }} />
                    </Form.Item>
                  </Col>
                  <Col span={12}>
                    <Form.Item name="points_price" label="积分价">
                      <InputNumber min={0} precision={0} style={{ width: '100%' }} disabled={saleType !== 'points'} />
                    </Form.Item>
                  </Col>
                </Row>
              )}
            </Col>
          </Row>
        </Card>

        <Card
          title="课程大纲"
          className="tutor-card"
          extra={<Button type="dashed" icon={<PlusOutlined />} onClick={addChapter}>添加章节</Button>}
        >
          {chapters.length === 0 && <Empty description="还没有章节，请先添加章节" />}
          <div className="tutor-chapter-list">
            {chapters.map((chapter, chapterIndex) => (
              <div className="tutor-chapter" key={chapter.key}>
                <div className="tutor-chapter-head">
                  <span className="tutor-chapter-index">第 {chapterIndex + 1} 章</span>
                  <Input
                    value={chapter.title}
                    onChange={(event) => patchChapter(chapter.key, { title: event.target.value })}
                    placeholder="章节标题"
                  />
                  <Popconfirm title="删除本章及全部课时？" onConfirm={() => removeChapter(chapter.key)} okText="删除" cancelText="取消">
                    <Button danger type="text" icon={<DeleteOutlined />}>删除章节</Button>
                  </Popconfirm>
                </div>

                <div className="tutor-lesson-list">
                  {chapter.lessons.map((lesson, lessonIndex) => (
                    <div className="tutor-lesson" key={lesson.key}>
                      <div className="tutor-lesson-head">
                        <Tag color="green">课时 {lessonIndex + 1}</Tag>
                        <Select
                          value={lesson.type}
                          style={{ width: 110 }}
                          onChange={(value: TutorLessonType) => patchLesson(chapter.key, lesson.key, { type: value })}
                          options={[
                            { value: 'video', label: '视频' },
                            { value: 'article', label: '图文' },
                            { value: 'quiz', label: '测验' },
                          ]}
                        />
                        <Input
                          value={lesson.title}
                          onChange={(event) => patchLesson(chapter.key, lesson.key, { title: event.target.value })}
                          placeholder="课时标题"
                          style={{ flex: 1 }}
                        />
                        <Space size={8}>
                          <span className="tutor-muted">试看</span>
                          <Switch
                            size="small"
                            checked={lesson.is_trial}
                            onChange={(checked) => patchLesson(chapter.key, lesson.key, { is_trial: checked })}
                          />
                        </Space>
                        <Button
                          danger
                          type="text"
                          icon={<DeleteOutlined />}
                          onClick={() => removeLesson(chapter.key, lesson.key)}
                        />
                      </div>

                      {lesson.type === 'video' && (
                        <>
                          <div className="tutor-lesson-row">
                            <Input
                              value={lesson.media_url}
                              onChange={(event) => patchLesson(chapter.key, lesson.key, { media_url: event.target.value })}
                              placeholder="视频地址，上传后自动回填"
                            />
                            <Button
                              icon={<CloudUploadOutlined />}
                              loading={lesson.uploading}
                              onClick={() => {
                                videoTargetRef.current = `${chapter.key}:${lesson.key}`
                                videoInputRef.current?.click()
                              }}
                            >
                              上传视频
                            </Button>
                            <InputNumber
                              min={0}
                              addonAfter="秒"
                              style={{ width: 140 }}
                              value={lesson.duration_seconds}
                              onChange={(value) => patchLesson(chapter.key, lesson.key, { duration_seconds: Number(value ?? 0) })}
                            />
                          </div>
                          {lesson.media_url && (
                            <video className="tutor-video-preview" src={lesson.media_url} controls preload="metadata" />
                          )}
                        </>
                      )}

                      {lesson.type === 'article' && (
                        <Input.TextArea
                          rows={4}
                          value={lesson.content}
                          onChange={(event) => patchLesson(chapter.key, lesson.key, { content: event.target.value })}
                          placeholder="图文课时内容，支持 HTML"
                        />
                      )}

                      {lesson.type === 'quiz' && (
                        <Input.TextArea
                          rows={5}
                          className="tutor-quiz-input"
                          value={lesson.quizText}
                          onChange={(event) => patchLesson(chapter.key, lesson.key, { quizText: event.target.value })}
                          placeholder={'测验题目 JSON 数组，例如：[{"question":"1+1=?","options":["1","2"],"answer":1}]'}
                        />
                      )}
                    </div>
                  ))}
                </div>

                <Button type="dashed" block icon={<PlusOutlined />} onClick={() => addLesson(chapter.key)}>
                  添加课时
                </Button>
              </div>
            ))}
          </div>
        </Card>
      </Form>
    </div>
  )
}