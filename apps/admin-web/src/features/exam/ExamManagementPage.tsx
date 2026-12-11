import { useCallback, useEffect, useMemo, useState } from 'react'
import {
  Alert,
  Button,
  Card,
  Descriptions,
  Drawer,
  Form,
  Input,
  InputNumber,
  Modal,
  Popconfirm,
  Radio,
  Select,
  Space,
  Switch,
  Table,
  Tabs,
  Tag,
  Typography,
  message,
} from 'antd'
import type { ColumnsType } from 'antd/es/table'
import {
  createExamPaper,
  createExamQuestion,
  createExamRequirement,
  deleteExamPaper,
  deleteExamQuestion,
  deleteExamRequirement,
  downloadExamTemplate,
  exportExamAttempts,
  getExamAttemptDetail,
  getExamMeta,
  getExamPaper,
  getExamRequirement,
  importExamQuestions,
  listExamAttempts,
  listExamCourseLessons,
  listExamCourses,
  listExamImportBatches,
  listExamPapers,
  rollbackExamImportBatch,
  listExamQualifications,
  listExamQuestions,
  listExamRequirements,
  updateExamPaper,
  updateExamQuestion,
  updateExamRequirement,
  type ExamAttemptDetail,
  type ExamAttemptDetailItem,
  type ExamAttemptRow,
  type ExamCourseLesson,
  type ExamCourseOption,
  type ExamImportBatchError,
  type ExamImportBatchRow,
  type ExamImportResult,
  type ExamMaterialMode,
  type ExamMaterialRow,
  type ExamMeta,
  type ExamPaperRow,
  type ExamQualificationRow,
  type ExamQuestionRow,
  type ExamQuestionType,
  type ExamRequirementRow,
} from '../../api/exam'
import { useAdminAuth } from '../auth/AdminAuthContext'

const typeLabels: Record<string, string> = { single: '单选题', judge: '判断题', fill: '填空题' }
const statusLabels: Record<string, string> = {
  active: '启用',
  disabled: '停用',
  draft: '草稿',
  published: '已发布',
  archived: '已归档',
}
const materialModeLabels: Record<string, string> = {
  course: '课程课时',
  custom: '后台图文',
  mixed: '课程 + 图文',
}
const fmtTime = (value?: string | null) => (value ? new Date(value).toLocaleString('zh-CN', { hour12: false }) : '—')
// 判断题答案在接口里存 T/F，展示时转成中文。
const judgeText = (value: string) => (value === 'T' ? '正确' : value === 'F' ? '错误' : value)

interface QuestionFormValues {
  type: ExamQuestionType
  stem: string
  category?: string
  status: 'active' | 'disabled'
  analysis?: string
  answer: string
  options?: Array<{ key: string; text: string }>
}

interface ArticleDraft {
  id?: string
  title: string
  content: string
  media_url: string
  duration_seconds: number
}

export function ExamManagementPage() {
  const { admin } = useAdminAuth()
  const [messageApi, contextHolder] = message.useMessage()
  // 后台按钮需与接口侧 admin.permission 保持一致，避免无权限角色看到必然失败的写操作。
  const permissions = admin?.permissions ?? []
  const canManageQuestions = permissions.includes('exam.question_manage')
  const canManagePapers = permissions.includes('exam.paper_manage')
  const canManageRequirements = permissions.includes('exam.requirement_manage')
  const canViewAttempts = permissions.includes('exam.attempt_view')
  const [meta, setMeta] = useState<ExamMeta | null>(null)
  const [tab, setTab] = useState('questions')

  const [questions, setQuestions] = useState<ExamQuestionRow[]>([])
  const [questionTotal, setQuestionTotal] = useState(0)
  const [questionPage, setQuestionPage] = useState(1)
  const [questionType, setQuestionType] = useState('')
  const [questionStatus, setQuestionStatus] = useState('')
  const [questionKeyword, setQuestionKeyword] = useState('')
  const [questionLoading, setQuestionLoading] = useState(false)
  const [questionOpen, setQuestionOpen] = useState(false)
  const [editingQuestion, setEditingQuestion] = useState<ExamQuestionRow | null>(null)
  const [questionForm] = Form.useForm<QuestionFormValues>()
  const watchedType = Form.useWatch('type', questionForm)

  const [importOpen, setImportOpen] = useState(false)
  const [importFile, setImportFile] = useState<File | null>(null)
  const [importPreview, setImportPreview] = useState<ExamImportResult | null>(null)
  const [importing, setImporting] = useState(false)

  const [papers, setPapers] = useState<ExamPaperRow[]>([])
  const [paperLoading, setPaperLoading] = useState(false)
  const [paperOpen, setPaperOpen] = useState(false)
  const [editingPaper, setEditingPaper] = useState<ExamPaperRow | null>(null)
  const [paperForm] = Form.useForm()
  const [allQuestions, setAllQuestions] = useState<ExamQuestionRow[]>([])
  const [paperQuestionIds, setPaperQuestionIds] = useState<string[]>([])
  const [paperScores, setPaperScores] = useState<Record<string, number>>({})

  const [requirements, setRequirements] = useState<ExamRequirementRow[]>([])
  const [requirementLoading, setRequirementLoading] = useState(false)
  const [requirementOpen, setRequirementOpen] = useState(false)
  const [editingRequirement, setEditingRequirement] = useState<ExamRequirementRow | null>(null)
  const [requirementForm] = Form.useForm()
  const [materialMode, setMaterialMode] = useState<ExamMaterialMode>('course')
  const [lessonOptions, setLessonOptions] = useState<ExamCourseLesson[]>([])
  const [lessonIds, setLessonIds] = useState<number[]>([])
  const [articles, setArticles] = useState<ArticleDraft[]>([])
  const [originMaterials, setOriginMaterials] = useState<ExamMaterialRow[]>([])
  const [courseOptions, setCourseOptions] = useState<ExamCourseOption[]>([])
  // 规则已绑定课程包时，学习资料固定为全部课时，考试端不允许删减，与任务端门槛保持一致。
  const [boundCourse, setBoundCourse] = useState<{ id: string; title: string; lesson_count: number } | null>(null)

  const [attempts, setAttempts] = useState<ExamAttemptRow[]>([])
  const [attemptTotal, setAttemptTotal] = useState(0)
  const [attemptPage, setAttemptPage] = useState(1)
  const [attemptStatus, setAttemptStatus] = useState('')
  const [attemptKeyword, setAttemptKeyword] = useState('')
  const [attemptLoading, setAttemptLoading] = useState(false)
  const [attemptDetailOpen, setAttemptDetailOpen] = useState(false)
  const [attemptDetailLoading, setAttemptDetailLoading] = useState(false)
  const [attemptDetail, setAttemptDetail] = useState<ExamAttemptDetail | null>(null)
  const [qualifications, setQualifications] = useState<ExamQualificationRow[]>([])
  const [qualificationLoading, setQualificationLoading] = useState(false)
  const [importBatches, setImportBatches] = useState<ExamImportBatchRow[]>([])
  const [importBatchLoading, setImportBatchLoading] = useState(false)
  const [importBatchDetail, setImportBatchDetail] = useState<ExamImportBatchRow | null>(null)
  const [importBatchDetailOpen, setImportBatchDetailOpen] = useState(false)
  const [rollingBackId, setRollingBackId] = useState<string | null>(null)

  const loadMeta = useCallback(async () => {
    try {
      setMeta(await getExamMeta())
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '考核配置加载失败')
    }
  }, [messageApi])

  const loadQuestions = useCallback(async () => {
    setQuestionLoading(true)
    try {
      const result = await listExamQuestions({
        type: questionType || undefined,
        status: questionStatus || undefined,
        keyword: questionKeyword.trim() || undefined,
        page: questionPage,
        page_size: 10,
      })
      setQuestions(result.items)
      setQuestionTotal(result.pagination.total)
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '试题加载失败')
    } finally {
      setQuestionLoading(false)
    }
  }, [messageApi, questionKeyword, questionPage, questionStatus, questionType])

  const loadPapers = useCallback(async () => {
    setPaperLoading(true)
    try {
      const result = await listExamPapers()
      setPapers(result.items)
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '试卷加载失败')
    } finally {
      setPaperLoading(false)
    }
  }, [messageApi])

  const loadRequirements = useCallback(async () => {
    setRequirementLoading(true)
    try {
      const result = await listExamRequirements()
      setRequirements(result.items)
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '考核规则加载失败')
    } finally {
      setRequirementLoading(false)
    }
  }, [messageApi])

  const loadAttempts = useCallback(async () => {
    setAttemptLoading(true)
    try {
      const result = await listExamAttempts({
        status: attemptStatus || undefined,
        keyword: attemptKeyword.trim() || undefined,
        page: attemptPage,
        page_size: 10,
      })
      setAttempts(result.items)
      setAttemptTotal(result.pagination.total)
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '成绩加载失败')
    } finally {
      setAttemptLoading(false)
    }
  }, [attemptKeyword, attemptPage, attemptStatus, messageApi])

  const openAttemptDetail = useCallback(
    async (id: string) => {
      setAttemptDetailOpen(true)
      setAttemptDetailLoading(true)
      setAttemptDetail(null)
      try {
        setAttemptDetail(await getExamAttemptDetail(id))
      } catch (error) {
        messageApi.error(error instanceof Error ? error.message : '成绩明细加载失败')
      } finally {
        setAttemptDetailLoading(false)
      }
    },
    [messageApi],
  )

  const loadQualifications = useCallback(async () => {    setQualificationLoading(true)
    try {
      const result = await listExamQualifications()
      setQualifications(result.items)
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '资格加载失败')
    } finally {
      setQualificationLoading(false)
    }
  }, [messageApi])

  const loadImportBatches = useCallback(async () => {
    setImportBatchLoading(true)
    try {
      const result = await listExamImportBatches()
      setImportBatches(result.items)
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '导入批次加载失败')
    } finally {
      setImportBatchLoading(false)
    }
  }, [messageApi])

  const rollbackBatch = useCallback(async (record: ExamImportBatchRow) => {
    setRollingBackId(record.id)
    try {
      const result = await rollbackExamImportBatch(record.id)
      const msg = `已回滚 ${result.deleted} 道试题`
      if (result.blocked > 0) {
        messageApi.warning(`${msg}，另有 ${result.blocked} 道因被试卷引用而保留。`)
      } else {
        messageApi.success(msg)
      }
      await Promise.all([loadImportBatches(), loadMeta(), loadQuestions()])
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '回滚失败')
    } finally {
      setRollingBackId(null)
    }
  }, [loadImportBatches, loadMeta, loadQuestions, messageApi])

  useEffect(() => {
    void loadMeta()
  }, [loadMeta])

  useEffect(() => {
    if (tab === 'questions') void loadQuestions()
    if (tab === 'papers') void loadPapers()
    if (tab === 'requirements') {
      void loadRequirements()
      void loadPapers()
    }
    if (tab === 'records') {
      void loadAttempts()
      void loadQualifications()
    }
    if (tab === 'imports') void loadImportBatches()
  }, [tab, loadAttempts, loadImportBatches, loadPapers, loadQualifications, loadQuestions, loadRequirements])

  const openQuestion = useCallback(
    (question: ExamQuestionRow | null) => {
      setEditingQuestion(question)
      setQuestionOpen(true)
      questionForm.setFieldsValue({
        type: question?.type ?? 'single',
        stem: question?.stem ?? '',
        category: question?.category ?? '',
        status: question?.status ?? 'active',
        analysis: question?.analysis ?? '',
        answer: question ? (question.type === 'fill' ? question.answer.join('|') : question.answer[0] ?? '') : '',
        options: question?.options?.length
          ? question.options
          : [
              { key: 'A', text: '' },
              { key: 'B', text: '' },
              { key: 'C', text: '' },
              { key: 'D', text: '' },
            ],
      })
    },
    [questionForm],
  )

  const submitQuestion = async () => {
    const values = await questionForm.validateFields()
    const payload = {
      type: values.type,
      stem: values.stem,
      status: values.status,
      analysis: values.analysis || null,
      category: values.category || null,
      options: values.type === 'single' ? (values.options ?? []).filter((item) => item?.key && item?.text) : undefined,
      answer:
        values.type === 'fill'
          ? String(values.answer ?? '')
              .split('|')
              .map((item) => item.trim())
              .filter(Boolean)
          : [values.answer],
    }
    try {
      if (editingQuestion) {
        await updateExamQuestion(editingQuestion.id, payload)
        messageApi.success('试题已更新')
      } else {
        await createExamQuestion(payload)
        messageApi.success('试题已创建')
      }
      setQuestionOpen(false)
      await loadQuestions()
      await loadMeta()
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '保存失败')
    }
  }

  const removeQuestion = async (question: ExamQuestionRow) => {
    try {
      await deleteExamQuestion(question.id)
      messageApi.success('试题已删除')
      await loadQuestions()
      await loadMeta()
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '删除失败')
    }
  }

  const openImport = () => {
    setImportFile(null)
    setImportPreview(null)
    setImportOpen(true)
  }

  const previewImport = async () => {
    if (!importFile) {
      messageApi.warning('请先选择表格文件')
      return
    }
    setImporting(true)
    try {
      const result = await importExamQuestions(importFile, true)
      setImportPreview(result)
      messageApi.success(`预检完成：可导入 ${result.summary.valid_count} 道`)
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '预检失败')
    } finally {
      setImporting(false)
    }
  }

  const confirmImport = async () => {
    if (!importFile) return
    setImporting(true)
    try {
      const result = await importExamQuestions(importFile, false)
      messageApi.success(`导入完成：成功 ${result.summary.valid_count} 道，跳过 ${result.summary.invalid_count} 道`)
      setImportOpen(false)
      await loadQuestions()
      await loadMeta()
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '导入失败')
    } finally {
      setImporting(false)
    }
  }

  const openPaper = async (paper: ExamPaperRow | null) => {
    setEditingPaper(paper)
    setPaperOpen(true)
    setPaperQuestionIds([])
    setPaperScores({})
    paperForm.resetFields()
    paperForm.setFieldsValue({
      title: paper?.title ?? '',
      description: paper?.description ?? '',
      pass_score: paper?.pass_score ?? 60,
      max_attempts: paper?.max_attempts ?? 3,
      duration_minutes: paper?.duration_minutes ?? 30,
      status: paper?.status ?? 'draft',
    })
    try {
      const all = await listExamQuestions({ page: 1, page_size: 100 })
      setAllQuestions(all.items)
      if (paper) {
        const detail = await getExamPaper(paper.id)
        const ids = (detail.questions ?? []).map((item) => item.id)
        const scores: Record<string, number> = {}
        ;(detail.questions ?? []).forEach((item) => {
          scores[item.id] = item.score
        })
        setPaperQuestionIds(ids)
        setPaperScores(scores)
      }
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '试卷详情加载失败')
    }
  }

  const submitPaper = async () => {
    const values = await paperForm.validateFields()
    const payload = {
      ...values,
      questions: paperQuestionIds.map((id) => ({ id, score: paperScores[id] ?? 5 })),
    }
    try {
      if (editingPaper) {
        await updateExamPaper(editingPaper.id, payload)
        messageApi.success('试卷已更新')
      } else {
        await createExamPaper(payload)
        messageApi.success('试卷已创建')
      }
      setPaperOpen(false)
      await loadPapers()
      await loadMeta()
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '保存失败')
    }
  }

  const removePaper = async (paper: ExamPaperRow) => {
    try {
      await deleteExamPaper(paper.id)
      messageApi.success('试卷已删除')
      await loadPapers()
      await loadMeta()
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '删除失败')
    }
  }

  const openRequirement = async (requirement: ExamRequirementRow | null) => {
    setEditingRequirement(requirement)
    setRequirementOpen(true)
    setLessonIds([])
    setArticles([])
    setOriginMaterials([])
    setBoundCourse(requirement?.course ?? null)
    requirementForm.resetFields()
    requirementForm.setFieldsValue({
      category: requirement?.category ?? undefined,
      title: requirement?.title ?? '',
      description: requirement?.description ?? '',
      paper_id: requirement?.paper?.id ?? undefined,
      course_id: requirement?.course?.id ?? undefined,
      material_mode: requirement?.material_mode ?? 'course',
      require_materials: requirement?.require_materials ?? true,
      validity_days: requirement?.validity_days ?? undefined,
      status: requirement?.status ?? 'draft',
      sort_order: requirement?.sort_order ?? 0,
    })
    setMaterialMode(requirement?.material_mode ?? 'course')
    try {
      const [lessons, courses] = await Promise.all([listExamCourseLessons(''), listExamCourses()])
      setLessonOptions(lessons.items)
      // 已下线的老课程包也要保留在选项里，否则编辑时会被静默清空绑定。
      setCourseOptions(
        requirement?.course && !courses.items.some((item) => item.id === requirement.course?.id)
          ? [{ ...requirement.course, cover: null }, ...courses.items]
          : courses.items,
      )
      if (requirement) {
        const detail = await getExamRequirement(requirement.id)
        const materials = detail.materials ?? []
        setOriginMaterials(materials)
        setLessonIds(materials.filter((item) => item.type === 'course_lesson' && item.course_lesson_id).map((item) => item.course_lesson_id as number))
        setArticles(
          materials
            .filter((item) => item.type === 'article')
            .map((item) => ({
              id: item.id,
              title: item.title,
              content: item.content ?? '',
              media_url: item.media_url ?? '',
              duration_seconds: item.duration_seconds,
            })),
        )
      }
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '考核规则详情加载失败')
    }
  }

  const watchedCourseId = Form.useWatch('course_id', requirementForm) as string | undefined
  const activeCourse = useMemo(() => {
    if (!watchedCourseId) return null
    if (boundCourse?.id === watchedCourseId) return boundCourse
    const option = courseOptions.find((item) => item.id === watchedCourseId)
    return option ? { id: option.id, title: option.title, lesson_count: option.lesson_count } : null
  }, [boundCourse, courseOptions, watchedCourseId])

  const submitRequirement = async () => {
    const values = await requirementForm.validateFields()
    const lessonMaterials = lessonIds.map((lessonId) => {
      const origin = originMaterials.find((item) => item.type === 'course_lesson' && item.course_lesson_id === lessonId)
      return {
        ...(origin ? { id: origin.id } : {}),
        type: 'course_lesson' as const,
        course_lesson_id: lessonId,
      }
    })
    const articleMaterials = articles.map((article) => ({
      ...(article.id ? { id: article.id } : {}),
      type: 'article' as const,
      title: article.title,
      content: article.content,
      media_url: article.media_url || null,
      duration_seconds: article.duration_seconds || 0,
    }))
    const materials =
      materialMode === 'course' ? lessonMaterials : materialMode === 'custom' ? articleMaterials : [...lessonMaterials, ...articleMaterials]
    const payload = {
      ...values,
      course_id: values.course_id || null,
      validity_days: values.validity_days || null,
      materials,
    }
    try {
      if (editingRequirement) {
        await updateExamRequirement(editingRequirement.id, payload)
        messageApi.success('考核规则已更新')
      } else {
        await createExamRequirement(payload)
        messageApi.success('考核规则已创建')
      }
      setRequirementOpen(false)
      await loadRequirements()
      await loadMeta()
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '保存失败')
    }
  }

  const removeRequirement = async (requirement: ExamRequirementRow) => {
    try {
      await deleteExamRequirement(requirement.id)
      messageApi.success('考核规则已删除')
      await loadRequirements()
      await loadMeta()
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '删除失败')
    }
  }

  const questionColumns: ColumnsType<ExamQuestionRow> = [
    { title: '题型', dataIndex: 'type', width: 90, render: (value: string) => <Tag>{typeLabels[value] ?? value}</Tag> },
    { title: '题干', dataIndex: 'stem', ellipsis: true },
    { title: '分类', dataIndex: 'category', width: 120, render: (value: string | null) => value || '—' },
    { title: '状态', dataIndex: 'status', width: 90, render: (value: string) => <Tag color={value === 'active' ? 'green' : 'default'}>{statusLabels[value] ?? value}</Tag> },
    { title: '创建时间', dataIndex: 'created_at', width: 170, render: fmtTime },
    {
      title: '操作',
      width: 130,
      render: (_, record) => (
        canManageQuestions ? (
          <Space>
            <Button size="small" onClick={() => openQuestion(record)}>
              编辑
            </Button>
            <Popconfirm title="确认删除这道试题？" onConfirm={() => removeQuestion(record)}>
              <Button size="small" danger>
                删除
              </Button>
            </Popconfirm>
          </Space>
        ) : (
          <Typography.Text type="secondary">无权限</Typography.Text>
        )
      ),
    },
  ]

  const paperColumns: ColumnsType<ExamPaperRow> = [
    { title: '试卷', dataIndex: 'title' },
    { title: '题目数', dataIndex: 'question_count', width: 90 },
    { title: '总分', dataIndex: 'total_score', width: 80 },
    { title: '及格分', dataIndex: 'pass_score', width: 90 },
    { title: '时长(分钟)', dataIndex: 'duration_minutes', width: 100 },
    { title: '最大次数', dataIndex: 'max_attempts', width: 100 },
    {
      title: '状态',
      dataIndex: 'status',
      width: 100,
      render: (value: string) => <Tag color={value === 'published' ? 'green' : value === 'archived' ? 'default' : 'orange'}>{statusLabels[value] ?? value}</Tag>,
    },
    {
      title: '操作',
      width: 130,
      render: (_, record) => (
        canManagePapers ? (
          <Space>
            <Button size="small" onClick={() => void openPaper(record)}>
              编辑
            </Button>
            <Popconfirm title="确认删除这张试卷？" onConfirm={() => removePaper(record)}>
              <Button size="small" danger>
                删除
              </Button>
            </Popconfirm>
          </Space>
        ) : (
          <Typography.Text type="secondary">无权限</Typography.Text>
        )
      ),
    },
  ]

  const requirementColumns: ColumnsType<ExamRequirementRow> = [
    { title: '任务分类', dataIndex: 'category_label', width: 110 },
    { title: '考核名称', dataIndex: 'title' },
    { title: '试卷', dataIndex: ['paper', 'title'], width: 160, render: (value: string | null) => value || '—' },
    { title: '课程包', width: 180, render: (_, record) => record.course ? `${record.course.title}（${record.course.lesson_count} 课时）` : <Typography.Text type="secondary">未绑定</Typography.Text> },
    { title: '资料模式', dataIndex: 'material_mode', width: 110, render: (value: string) => materialModeLabels[value] ?? value },
    { title: '资料数', dataIndex: 'material_count', width: 80 },
    { title: '已通过', dataIndex: 'qualified_count', width: 80 },
    {
      title: '状态',
      dataIndex: 'status',
      width: 100,
      render: (value: string) => <Tag color={value === 'published' ? 'green' : value === 'disabled' ? 'default' : 'orange'}>{statusLabels[value] ?? value}</Tag>,
    },
    {
      title: '操作',
      width: 130,
      render: (_, record) => (
        canManageRequirements ? (
          <Space>
            <Button size="small" onClick={() => void openRequirement(record)}>
              编辑
            </Button>
            <Popconfirm title="确认删除该考核规则？" onConfirm={() => removeRequirement(record)}>
              <Button size="small" danger>
                删除
              </Button>
            </Popconfirm>
          </Space>
        ) : (
          <Typography.Text type="secondary">无权限</Typography.Text>
        )
      ),
    },
  ]

  const attemptColumns: ColumnsType<ExamAttemptRow> = [
    { title: '用户', width: 160, render: (_, record) => record.user.nickname || record.user.phone || '—' },
    { title: '试卷', dataIndex: 'paper', ellipsis: true },
    { title: '考核规则', dataIndex: 'requirement', ellipsis: true },
    { title: '得分', dataIndex: 'score', width: 80 },
    {
      title: '状态',
      dataIndex: 'status',
      width: 100,
      render: (value: string) => (
        <Tag color={value === 'passed' ? 'green' : value === 'failed' ? 'red' : value === 'expired' ? 'orange' : 'default'}>
          {{ passed: '通过', failed: '未通过', expired: '已超时', in_progress: '进行中' }[value] ?? value}
        </Tag>
      ),
    },
    { title: '交卷时间', dataIndex: 'submitted_at', width: 170, render: fmtTime },
    {
      title: '操作',
      width: 100,
      render: (_, record) => (
        <Button size="small" type="link" onClick={() => void openAttemptDetail(record.id)}>
          查看答案
        </Button>
      ),
    },
  ]

  const qualificationColumns: ColumnsType<ExamQualificationRow> = [
    { title: '用户', width: 160, render: (_, record) => record.user.nickname || record.user.phone || '—' },
    { title: '考核', dataIndex: 'requirement', ellipsis: true },
    { title: '分类', dataIndex: 'category', width: 110 },
    { title: '得分', dataIndex: 'score', width: 80 },
    {
      title: '状态',
      dataIndex: 'status',
      width: 100,
      render: (value: string) => <Tag color={value === 'valid' ? 'green' : value === 'expired' ? 'orange' : 'red'}>{value === 'valid' ? '有效' : value === 'expired' ? '已过期' : '已撤销'}</Tag>,
    },
    { title: '通过时间', dataIndex: 'passed_at', width: 170, render: fmtTime },
    { title: '有效期至', dataIndex: 'expires_at', width: 170, render: (value: string | null) => value ? fmtTime(value) : '长期有效' },
  ]

  const importBatchColumns: ColumnsType<ExamImportBatchRow> = [
    {
      title: '文件名',
      dataIndex: 'filename',
      ellipsis: true,
      render: (value: string, record) => (
        <Space size={4}>
          <span>{value}</span>
          {record.rolled_back_at ? <Tag color="default">已回滚</Tag> : null}
        </Space>
      ),
    },
    { title: '格式', dataIndex: 'format', width: 80, render: (value: string) => value.toUpperCase() },
    { title: '数据行', dataIndex: 'row_count', width: 80 },
    { title: '成功导入', dataIndex: 'valid_count', width: 90, render: (value: number) => <Tag color="green">{value}</Tag> },
    { title: '剩余试题', dataIndex: 'remaining', width: 90, render: (value: number) => <Tag color={value > 0 ? 'blue' : 'default'}>{value}</Tag> },
    { title: '格式错误', dataIndex: 'invalid_count', width: 90, render: (value: number) => <Tag color={value > 0 ? 'red' : 'default'}>{value}</Tag> },
    { title: '重复跳过', dataIndex: 'duplicate_count', width: 90, render: (value: number) => <Tag color={value > 0 ? 'orange' : 'default'}>{value}</Tag> },
    { title: '导入时间', dataIndex: 'created_at', width: 160, render: fmtTime },
    {
      title: '操作',
      width: 170,
      render: (_, record) => (
        <Space size={0}>
          <Button
            size="small"
            type="link"
            onClick={() => {
              setImportBatchDetail(record)
              setImportBatchDetailOpen(true)
            }}
          >
            查看错误
          </Button>
          <Popconfirm
            title="确认回滚此批次？"
            description="将删除该批次导入且未被试卷引用的试题；被试卷引用的试题会保留。此操作不可撤销。"
            okText="回滚"
            okButtonProps={{ danger: true, loading: rollingBackId === record.id }}
            cancelText="取消"
            disabled={record.remaining === 0}
            onConfirm={() => void rollbackBatch(record)}
          >
            <Button size="small" type="link" danger disabled={!canManageQuestions || record.remaining === 0}>
              回滚
            </Button>
          </Popconfirm>
        </Space>
      ),
    },
  ]

  const questionOptions = useMemo(
    () =>
      allQuestions.map((question) => ({
        value: question.id,
        label: `[${typeLabels[question.type] ?? question.type}] ${question.stem}`,
      })),
    [allQuestions],
  )

  const tabItems = [
    {
      key: 'questions',
      label: '试题库',
      children: (
        <Space direction="vertical" size="middle" style={{ width: '100%' }}>
          <Space wrap>
            <Select
              allowClear
              placeholder="题型"
              style={{ width: 120 }}
              value={questionType || undefined}
              onChange={(value) => {
                setQuestionPage(1)
                setQuestionType(value ?? '')
              }}
              options={meta?.question_types.map((item) => ({ value: item.value, label: item.label }))}
            />
            <Select
              allowClear
              placeholder="状态"
              style={{ width: 120 }}
              value={questionStatus || undefined}
              onChange={(value) => {
                setQuestionPage(1)
                setQuestionStatus(value ?? '')
              }}
              options={[
                { value: 'active', label: '启用' },
                { value: 'disabled', label: '停用' },
              ]}
            />
            <Input.Search
              allowClear
              placeholder="搜索题干"
              style={{ width: 240 }}
              onSearch={(value) => {
                setQuestionPage(1)
                setQuestionKeyword(value)
              }}
            />
            {canManageQuestions && (
              <>
                <Button type="primary" onClick={() => openQuestion(null)}>
                  新建试题
                </Button>
                <Button onClick={openImport}>表格导入</Button>
              </>
            )}
            <Button onClick={() => void downloadExamTemplate()}>下载模板</Button>
          </Space>
          <Table
            rowKey="id"
            size="middle"
            loading={questionLoading}
            columns={questionColumns}
            dataSource={questions}
            pagination={{
              current: questionPage,
              pageSize: 10,
              total: questionTotal,
              onChange: setQuestionPage,
              showTotal: (total) => `共 ${total} 道题`,
            }}
          />
        </Space>
      ),
    },
    {
      key: 'imports',
      label: '导入批次历史',
      children: (
        <Space direction="vertical" size="middle" style={{ width: '100%' }}>
          <Alert type="info" showIcon message="展示最近 50 次试题导入记录；点击「查看错误」可逐行核对被跳过的原因。" />
          <Table
            rowKey="id"
            size="middle"
            loading={importBatchLoading}
            columns={importBatchColumns}
            dataSource={importBatches}
            pagination={{ pageSize: 10, showTotal: (total) => `共 ${total} 个批次` }}
            locale={{ emptyText: '暂无导入记录' }}
          />
        </Space>
      ),
    },
    {
      key: 'papers',
      label: '试卷管理',
      children: (
        <Space direction="vertical" size="middle" style={{ width: '100%' }}>
          <Space>
            {canManagePapers && (
              <Button type="primary" onClick={() => void openPaper(null)}>
                新建试卷
              </Button>
            )}
            <Alert type="info" showIcon message="试卷发布后才能在考核规则中选用；及格分按百分制计算。" />
          </Space>
          <Table rowKey="id" size="middle" loading={paperLoading} columns={paperColumns} dataSource={papers} pagination={false} />
        </Space>
      ),
    },
    {
      key: 'requirements',
      label: '考核规则',
      children: (
        <Space direction="vertical" size="middle" style={{ width: '100%' }}>
          <Space>
            {canManageRequirements && (
              <Button type="primary" onClick={() => void openRequirement(null)}>
                新建考核规则
              </Button>
            )}
            <Alert
              type="info"
              showIcon
              message="按任务分类绑定；规则发布后，该分类下所有任务在接单前都会校验学习与考试资格。"
            />
          </Space>
          <Table rowKey="id" size="middle" loading={requirementLoading} columns={requirementColumns} dataSource={requirements} pagination={false} />
        </Space>
      ),
    },
    {
      key: 'records',
      label: '成绩与资格',
      children: (
        <Space direction="vertical" size="large" style={{ width: '100%' }}>
          <Card
            size="small"
            title="考试记录"
            extra={
              <Space>
                <Button
                  onClick={() =>
                    void exportExamAttempts({
                      status: attemptStatus || undefined,
                      keyword: attemptKeyword.trim() || undefined,
                    })
                  }
                >
                  导出 CSV
                </Button>
                <Select
                  allowClear
                  placeholder="状态"
                  style={{ width: 120 }}
                  value={attemptStatus || undefined}
                  onChange={(value) => {
                    setAttemptPage(1)
                    setAttemptStatus(value ?? '')
                  }}
                  options={[
                    { value: 'passed', label: '通过' },
                    { value: 'failed', label: '未通过' },
                    { value: 'expired', label: '已超时' },
                    { value: 'in_progress', label: '进行中' },
                  ]}
                />
                <Input.Search
                  allowClear
                  placeholder="用户昵称/手机号"
                  style={{ width: 200 }}
                  onSearch={(value) => {
                    setAttemptPage(1)
                    setAttemptKeyword(value)
                  }}
                />
              </Space>
            }
          >
            <Table
              rowKey="id"
              size="small"
              loading={attemptLoading}
              columns={attemptColumns}
              dataSource={attempts}
              pagination={{
                current: attemptPage,
                pageSize: 10,
                total: attemptTotal,
                onChange: setAttemptPage,
                showTotal: (total) => `共 ${total} 条`,
              }}
            />
          </Card>
          <Card size="small" title="已通过资格">
            <Table rowKey="id" size="small" loading={qualificationLoading} columns={qualificationColumns} dataSource={qualifications} pagination={false} />
          </Card>
        </Space>
      ),
    },
  ]

  return (
    <div className="page-shell">
      {contextHolder}
      <Card
        title="培训考核"
        extra={
          <Space>
            <Tag>题库 {meta?.counts.questions ?? 0}</Tag>
            <Tag>试卷 {meta?.counts.papers ?? 0}</Tag>
            <Tag>规则 {meta?.counts.requirements ?? 0}</Tag>
          </Space>
        }
      >
        <Tabs activeKey={tab} onChange={setTab} items={canViewAttempts ? tabItems : tabItems.filter((item) => item.key !== 'records')} />
      </Card>

      <Modal
        open={questionOpen}
        title={editingQuestion ? '编辑试题' : '新建试题'}
        width={760}
        onCancel={() => setQuestionOpen(false)}
        onOk={() => void submitQuestion()}
        destroyOnHidden
      >
        <Form form={questionForm} layout="vertical">
          <Space size="large" style={{ display: 'flex' }}>
            <Form.Item name="type" label="题型" rules={[{ required: true }]}>
              <Select
                style={{ width: 160 }}
                options={meta?.question_types.map((item) => ({ value: item.value, label: item.label }))}
                onChange={() => questionForm.setFieldValue('options', [
                  { key: 'A', text: '' },
                  { key: 'B', text: '' },
                  { key: 'C', text: '' },
                  { key: 'D', text: '' },
                ])}
              />
            </Form.Item>
            <Form.Item name="category" label="分类">
              <Input placeholder="如：新手任务" style={{ width: 220 }} />
            </Form.Item>
            <Form.Item name="status" label="状态">
              <Select
                style={{ width: 120 }}
                options={[
                  { value: 'active', label: '启用' },
                  { value: 'disabled', label: '停用' },
                ]}
              />
            </Form.Item>
          </Space>
          <Form.Item name="stem" label="题干" rules={[{ required: true, message: '请填写题干' }]}>
            <Input.TextArea rows={2} placeholder="请输入题目内容" />
          </Form.Item>

          {watchedType === 'single' && (
            <Form.List name="options">
              {(fields, { add, remove }) => (
                <Form.Item label="选项" required>
                  <Space direction="vertical" style={{ width: '100%' }}>
                    {fields.map((field) => (
                      <Space key={field.key} align="baseline">
                        <Form.Item name={[field.name, 'key']} rules={[{ required: true, message: '选项字母' }]} noStyle>
                          <Select
                            style={{ width: 80 }}
                            options={['A', 'B', 'C', 'D', 'E', 'F'].map((key) => ({ value: key, label: key }))}
                          />
                        </Form.Item>
                        <Form.Item name={[field.name, 'text']} rules={[{ required: true, message: '选项内容' }]} noStyle>
                          <Input placeholder="选项内容" style={{ width: 480 }} />
                        </Form.Item>
                        <Button type="link" danger onClick={() => remove(field.name)}>
                          删除
                        </Button>
                      </Space>
                    ))}
                    <Button type="dashed" onClick={() => add({ key: ['A', 'B', 'C', 'D', 'E', 'F'][fields.length] ?? 'A', text: '' })}>
                      添加选项
                    </Button>
                  </Space>
                </Form.Item>
              )}
            </Form.List>
          )}

          <Form.Item name="answer" label="正确答案" rules={[{ required: true, message: '请填写正确答案' }]}>
            {watchedType === 'single' ? (
              <Select style={{ width: 160 }} options={['A', 'B', 'C', 'D', 'E', 'F'].map((key) => ({ value: key, label: key }))} />
            ) : watchedType === 'judge' ? (
              <Radio.Group
                options={[
                  { value: 'T', label: '正确' },
                  { value: 'F', label: '错误' },
                ]}
              />
            ) : (
              <Input placeholder="多个可接受答案用 | 分隔，如：60|60分" />
            )}
          </Form.Item>
          <Form.Item name="analysis" label="答案解析">
            <Input.TextArea rows={2} placeholder="交卷后展示给用户" />
          </Form.Item>
        </Form>
      </Modal>

      <Modal
        open={importOpen}
        title="表格导入试题"
        width={820}
        onCancel={() => setImportOpen(false)}
        footer={[
          <Button key="cancel" onClick={() => setImportOpen(false)}>
            取消
          </Button>,
          <Button key="preview" loading={importing} onClick={() => void previewImport()}>
            预检
          </Button>,
          <Button key="commit" type="primary" loading={importing} disabled={!importPreview || importPreview.summary.valid_count < 1} onClick={() => void confirmImport()}>
            确认导入
          </Button>,
        ]}
      >
        <Space direction="vertical" size="middle" style={{ width: '100%' }}>
          <Alert
            type="info"
            showIcon
            message="支持 .xlsx / .xls / .csv，表头：题型、题干、选项A~D、正确答案、解析、分类。单选题答案填字母，判断题填正确/错误，填空题多个答案用 | 分隔。"
          />
          <input
            type="file"
            accept=".xlsx,.xls,.csv"
            onChange={(event) => {
              setImportFile(event.target.files?.[0] ?? null)
              setImportPreview(null)
            }}
          />
          {importPreview && (
            <>
              <Descriptions
                size="small"
                bordered
                column={4}
                items={[
                  { key: 'total', label: '数据行', children: importPreview.summary.row_count },
                  { key: 'valid', label: '可导入', children: importPreview.summary.valid_count },
                  { key: 'invalid', label: '格式错误', children: importPreview.summary.invalid_count },
                  { key: 'duplicate', label: '重复题', children: importPreview.summary.duplicate_count },
                ]}
              />
              <Table
                rowKey="row_no"
                size="small"
                pagination={{ pageSize: 8 }}
                dataSource={importPreview.rows}
                columns={[
                  { title: '行号', dataIndex: 'row_no', width: 70 },
                  { title: '题型', dataIndex: 'type', width: 90, render: (value: string | null) => typeLabels[value ?? ''] ?? value ?? '—' },
                  { title: '题干', dataIndex: 'stem', ellipsis: true },
                  {
                    title: '校验结果',
                    dataIndex: 'errors',
                    width: 280,
                    render: (errors: string[], record) =>
                      errors.length ? <span style={{ color: '#cf1322' }}>{errors.join('；')}</span> : record.duplicate ? '重复' : '可导入',
                  },
                ]}
              />
            </>
          )}
        </Space>
      </Modal>

      <Modal
        open={paperOpen}
        title={editingPaper ? '编辑试卷' : '新建试卷'}
        width={900}
        onCancel={() => setPaperOpen(false)}
        onOk={() => void submitPaper()}
        destroyOnHidden
      >
        <Form form={paperForm} layout="vertical">
          <Form.Item name="title" label="试卷名称" rules={[{ required: true }]}>
            <Input placeholder="如：新手接单考核" />
          </Form.Item>
          <Form.Item name="description" label="说明">
            <Input.TextArea rows={2} />
          </Form.Item>
          <Space size="large" wrap>
            <Form.Item name="pass_score" label="及格分（百分制）" rules={[{ required: true }]}>
              <InputNumber min={1} max={100} style={{ width: 140 }} />
            </Form.Item>
            <Form.Item name="max_attempts" label="最大考试次数" rules={[{ required: true }]}>
              <InputNumber min={1} max={20} style={{ width: 140 }} />
            </Form.Item>
            <Form.Item name="duration_minutes" label="考试时长（分钟）" rules={[{ required: true }]}>
              <InputNumber min={1} max={240} style={{ width: 140 }} />
            </Form.Item>
            <Form.Item name="status" label="状态">
              <Select
                style={{ width: 140 }}
                options={[
                  { value: 'draft', label: '草稿' },
                  { value: 'published', label: '发布' },
                  { value: 'archived', label: '归档' },
                ]}
              />
            </Form.Item>
          </Space>
          <Form.Item label="选择试题">
            <Select
              mode="multiple"
              showSearch
              optionFilterProp="label"
              placeholder="从题库中选择试题"
              value={paperQuestionIds}
              options={questionOptions}
              onChange={(ids: string[]) => {
                setPaperQuestionIds(ids)
                setPaperScores((previous) => {
                  const next = { ...previous }
                  ids.forEach((id) => {
                    next[id] = next[id] ?? 5
                  })
                  return next
                })
              }}
              style={{ width: '100%' }}
            />
          </Form.Item>
          <Table
            rowKey="id"
            size="small"
            pagination={false}
            dataSource={paperQuestionIds.map((id) => allQuestions.find((question) => question.id === id)).filter(Boolean) as ExamQuestionRow[]}
            columns={[
              { title: '题型', dataIndex: 'type', width: 90, render: (value: string) => typeLabels[value] ?? value },
              { title: '题干', dataIndex: 'stem', ellipsis: true },
              {
                title: '分值',
                width: 130,
                render: (_, record) => (
                  <InputNumber
                    min={1}
                    max={100}
                    value={paperScores[record.id] ?? 5}
                    onChange={(value) => setPaperScores((previous) => ({ ...previous, [record.id]: Number(value ?? 1) }))}
                  />
                ),
              },
              {
                title: '操作',
                width: 80,
                render: (_, record) => (
                  <Button type="link" danger onClick={() => setPaperQuestionIds((ids) => ids.filter((id) => id !== record.id))}>
                    移除
                  </Button>
                ),
              },
            ]}
          />
        </Form>
      </Modal>

      <Modal
        open={requirementOpen}
        title={editingRequirement ? '编辑考核规则' : '新建考核规则'}
        width={900}
        onCancel={() => setRequirementOpen(false)}
        onOk={() => void submitRequirement()}
        destroyOnHidden
      >
        <Form form={requirementForm} layout="vertical">
          <Space size="large" wrap>
            <Form.Item name="category" label="任务分类" rules={[{ required: true }]}>
              <Select
                style={{ width: 180 }}
                options={meta?.categories.map((item) => ({ value: item.value, label: item.label }))}
                placeholder="选择任务分类"
              />
            </Form.Item>
            <Form.Item name="paper_id" label="试卷" rules={[{ required: true }]}>
              <Select
                style={{ width: 260 }}
                placeholder="选择已发布试卷"
                options={papers.filter((paper) => paper.status === 'published').map((paper) => ({ value: paper.id, label: paper.title }))}
              />
            </Form.Item>
            <Form.Item name="status" label="状态">
              <Select
                style={{ width: 130 }}
                options={[
                  { value: 'draft', label: '草稿' },
                  { value: 'published', label: '发布' },
                  { value: 'disabled', label: '停用' },
                ]}
              />
            </Form.Item>
          </Space>
          <Form.Item name="title" label="考核名称" rules={[{ required: true }]}>
            <Input placeholder="如：新手接单培训考核" />
          </Form.Item>
          <Form.Item name="description" label="说明">
            <Input.TextArea rows={2} />
          </Form.Item>
          <Form.Item
            name="course_id"
            label="课程包（可选）"
            extra="绑定课程包后，学习资料固定为该课程包全部课时，与任务端「接单门槛」的行为一致；留空则只能逐课时挑选。"
          >
            <Select
              allowClear
              showSearch
              optionFilterProp="label"
              style={{ width: '100%' }}
              placeholder="选择已发布课程包"
              options={courseOptions.map((course) => ({
                value: course.id,
                label: `${course.title}（${course.lesson_count} 课时）`,
              }))}
            />
          </Form.Item>
          <Space size="large" wrap>
            <Form.Item name="material_mode" label="学习资料模式" extra={activeCourse ? '该规则已绑定课程包，资料模式锁定为课程课时。' : undefined}>
              <Select
                style={{ width: 240 }}
                disabled={activeCourse !== null}
                options={meta?.material_modes.map((item) => ({ value: item.value, label: item.label }))}
                onChange={(value: ExamMaterialMode) => setMaterialMode(value)}
              />
            </Form.Item>
            <Form.Item name="require_materials" label="必须完成学习" valuePropName="checked">
              <Switch />
            </Form.Item>
            <Form.Item name="validity_days" label="资格有效期（天）">
              <InputNumber min={1} max={3650} style={{ width: 160 }} placeholder="留空为长期" />
            </Form.Item>
            <Form.Item name="sort_order" label="排序">
              <InputNumber min={0} style={{ width: 100 }} />
            </Form.Item>
          </Space>

          {materialMode !== 'custom' && (
            activeCourse ? (
              <Alert
                showIcon
                type="info"
                style={{ marginBottom: 18 }}
                message={`已绑定课程包《${activeCourse.title}》，学习资料固定为该课程包全部 ${activeCourse.lesson_count} 个课时，不可增减；需要更换课程包直接修改上方「课程包」即可。`}
              />
            ) : (
              <Form.Item label="课程课时（视频按播放 90%，图文按滚动到底 + 停留 15 秒判定完成）">
                <Select
                  mode="multiple"
                  showSearch
                  optionFilterProp="label"
                  style={{ width: '100%' }}
                  placeholder="选择已发布课程的课时"
                  value={lessonIds}
                  onChange={setLessonIds}
                  options={lessonOptions.map((lesson) => ({
                    value: lesson.id,
                    label: `${lesson.course_title ?? '课程'} / ${lesson.title}`,
                  }))}
                />
              </Form.Item>
            )
          )}

          {materialMode !== 'course' && (
            <Form.Item label="后台图文资料">
              <Space direction="vertical" style={{ width: '100%' }}>
                {articles.map((article, index) => (
                  <Card
                    key={article.id ?? index}
                    size="small"
                    title={`资料 ${index + 1}`}
                    extra={
                      <Button type="link" danger onClick={() => setArticles((items) => items.filter((_, itemIndex) => itemIndex !== index))}>
                        删除
                      </Button>
                    }
                  >
                    <Space direction="vertical" style={{ width: '100%' }}>
                      <Input
                        placeholder="资料标题"
                        value={article.title}
                        onChange={(event) =>
                          setArticles((items) => items.map((item, itemIndex) => (itemIndex === index ? { ...item, title: event.target.value } : item)))
                        }
                      />
                      <Input.TextArea
                        rows={3}
                        placeholder="资料正文（支持纯文本）"
                        value={article.content}
                        onChange={(event) =>
                          setArticles((items) => items.map((item, itemIndex) => (itemIndex === index ? { ...item, content: event.target.value } : item)))
                        }
                      />
                      <Space>
                        <Input
                          placeholder="视频/音频地址（可选）"
                          style={{ width: 420 }}
                          value={article.media_url}
                          onChange={(event) =>
                            setArticles((items) => items.map((item, itemIndex) => (itemIndex === index ? { ...item, media_url: event.target.value } : item)))
                          }
                        />
                        <InputNumber
                          min={0}
                          placeholder="时长(秒)"
                          value={article.duration_seconds}
                          onChange={(value) =>
                            setArticles((items) => items.map((item, itemIndex) => (itemIndex === index ? { ...item, duration_seconds: Number(value ?? 0) } : item)))
                          }
                        />
                      </Space>
                    </Space>
                  </Card>
                ))}
                <Button
                  type="dashed"
                  onClick={() =>
                    setArticles((items) => [...items, { title: '', content: '', media_url: '', duration_seconds: 0 }])
                  }
                >
                  添加图文资料
                </Button>
              </Space>
            </Form.Item>
          )}
        </Form>
      </Modal>

      <Drawer title="考试成绩明细" width={760} open={attemptDetailOpen} onClose={() => setAttemptDetailOpen(false)}>
        {attemptDetail ? (
          <Space direction="vertical" size="middle" style={{ width: '100%' }}>
            <Descriptions
              size="small"
              column={2}
              bordered
              items={[
                { key: 'user', label: '用户', children: attemptDetail.user.nickname || attemptDetail.user.phone || '—' },
                { key: 'status', label: '状态', children: { passed: '通过', failed: '未通过', expired: '已超时', in_progress: '进行中' }[attemptDetail.status] ?? attemptDetail.status },
                { key: 'paper', label: '试卷', children: attemptDetail.paper ?? '—' },
                { key: 'requirement', label: '考核规则', children: attemptDetail.requirement ?? '—' },
                { key: 'score', label: '得分', children: `${attemptDetail.score} 分（及格 ${attemptDetail.pass_score ?? '—'}）` },
                { key: 'points', label: '得分点', children: `${attemptDetail.earned_points}/${attemptDetail.total_points}` },
                { key: 'submitted', label: '交卷时间', children: fmtTime(attemptDetail.submitted_at) },
                { key: 'started', label: '开始时间', children: fmtTime(attemptDetail.started_at) },
              ]}
            />
            <Table<ExamAttemptDetailItem>
              rowKey="question_id"
              size="small"
              pagination={false}
              dataSource={attemptDetail.detail}
              locale={{ emptyText: '暂无逐题结果' }}
              columns={[
                { title: '题目', dataIndex: 'stem', ellipsis: true },
                { title: '作答', dataIndex: 'picked', width: 120, render: (value: string) => (value ? judgeText(value) : '未作答') },
                { title: '正确答案', dataIndex: 'answer', width: 120, render: (value: string[]) => value.map(judgeText).join('、') || '—' },
                { title: '结果', dataIndex: 'correct', width: 80, render: (value: boolean) => <Tag color={value ? 'green' : 'red'}>{value ? '正确' : '错误'}</Tag> },
                { title: '得分', width: 80, render: (_: unknown, record: ExamAttemptDetailItem) => `${record.earned}/${record.score}` },
                { title: '解析', dataIndex: 'analysis', width: 200, ellipsis: true, render: (value: string | null) => value || '—' },
              ]}
            />
          </Space>
        ) : (
          <Typography.Text type="secondary">{attemptDetailLoading ? '加载中…' : '暂无数据'}</Typography.Text>
        )}
      </Drawer>

      <Drawer
        title={`导入批次错误明细${importBatchDetail ? ` · ${importBatchDetail.filename}` : ''}`}
        width={640}
        open={importBatchDetailOpen}
        onClose={() => setImportBatchDetailOpen(false)}
      >
        {importBatchDetail ? (
          <Space direction="vertical" size="middle" style={{ width: '100%' }}>
            <Descriptions
              size="small"
              column={2}
              bordered
              items={[
                { key: 'file', label: '文件', children: importBatchDetail.filename, span: 2 },
                { key: 'format', label: '格式', children: importBatchDetail.format.toUpperCase() },
                { key: 'rows', label: '数据行', children: importBatchDetail.row_count },
                { key: 'valid', label: '成功导入', children: importBatchDetail.valid_count },
                { key: 'invalid', label: '格式错误', children: importBatchDetail.invalid_count },
                { key: 'duplicate', label: '重复跳过', children: importBatchDetail.duplicate_count },
                { key: 'time', label: '导入时间', children: fmtTime(importBatchDetail.created_at), span: 2 },
              ]}
            />
            {importBatchDetail.errors.length > 0 ? (
              <Table<ExamImportBatchError>
                rowKey="row_no"
                size="small"
                pagination={{ pageSize: 10 }}
                dataSource={importBatchDetail.errors}
                columns={[
                  { title: '行号', dataIndex: 'row_no', width: 90 },
                  {
                    title: '错误原因',
                    dataIndex: 'errors',
                    render: (errors: string[]) => <span style={{ color: '#cf1322' }}>{errors.join('；')}</span>,
                  },
                ]}
              />
            ) : (
              <Typography.Text type="secondary">本批次无错误行，全部导入成功。</Typography.Text>
            )}
          </Space>
        ) : (
          <Typography.Text type="secondary">暂无数据</Typography.Text>
        )}
      </Drawer>
    </div>
  )
}
