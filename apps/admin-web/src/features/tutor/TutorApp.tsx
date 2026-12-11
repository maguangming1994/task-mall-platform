import { useEffect, useState } from 'react'
import { Button, Result, Spin } from 'antd'
import { getStoredTutorUser, getTutorDashboard, hasTutorSession, logoutTutor, type TutorSession, type TutorUser } from '../../api/tutor'
import { navigate, useHashPath } from '../../routes'
import { TutorLoginPage } from './TutorLoginPage'
import { TutorLayout } from './TutorLayout'
import { TutorWorkbenchPage } from './TutorWorkbenchPage'
import { TutorCoursesPage } from './TutorCoursesPage'
import { TutorCourseEditorPage } from './TutorCourseEditorPage'
import './tutor.css'

export function TutorApp() {
  const path = useHashPath()
  const [user, setUser] = useState<TutorUser | null>(() => getStoredTutorUser())
  const [checking, setChecking] = useState(() => hasTutorSession())
  const [isTutor, setIsTutor] = useState(false)

  useEffect(() => {
    let cancelled = false
    if (!hasTutorSession()) {
      setChecking(false)
      return undefined
    }

    getTutorDashboard()
      .then((dashboard) => {
        if (!cancelled) {
          setIsTutor(dashboard.is_tutor)
          setUser(getStoredTutorUser())
        }
      })
      .catch(() => {
        if (!cancelled) {
          setIsTutor(false)
          setUser(null)
        }
      })
      .finally(() => {
        if (!cancelled) setChecking(false)
      })

    const onExpired = () => {
      setUser(null)
      setIsTutor(false)
      setChecking(false)
      navigate('/tutor/login')
    }
    window.addEventListener('tutor:session-expired', onExpired)
    return () => {
      cancelled = true
      window.removeEventListener('tutor:session-expired', onExpired)
    }
  }, [])

  useEffect(() => {
    document.title = '导师工作台 · 校圈'
    if (checking) return
    if (!hasTutorSession() && path !== '/tutor/login') navigate('/tutor/login')
    if (hasTutorSession() && path === '/tutor/login') navigate('/tutor/workbench')
  }, [checking, path, user])

  const handleLoggedIn = async (session: TutorSession) => {
    setUser(session.user)
    setChecking(true)
    try {
      const dashboard = await getTutorDashboard()
      setIsTutor(dashboard.is_tutor)
      if (dashboard.is_tutor) navigate('/tutor/workbench')
    } catch {
      setIsTutor(false)
    } finally {
      setChecking(false)
    }
  }

  const handleLogout = async () => {
    await logoutTutor()
    setUser(null)
    setIsTutor(false)
    navigate('/tutor/login')
  }

  if (checking) {
    return <div className="tutor-boot"><Spin size="large" /><span>正在验证导师身份...</span></div>
  }

  if (!hasTutorSession()) {
    return <TutorLoginPage onLoggedIn={(session) => void handleLoggedIn(session)} />
  }

  if (!isTutor) {
    return (
      <div className="tutor-boot">
        <Result
          status="warning"
          title="当前账号尚未通过导师认证"
          subTitle="导师工作台仅对已认证导师开放。请先在微信小程序「我的 → 导师认证」提交申请，审核通过后再回来登录。"
          extra={(
            <Button type="primary" onClick={() => void handleLogout()}>
              退出登录
            </Button>
          )}
        />
      </div>
    )
  }

  const editorMatch = path.match(/^\/tutor\/courses\/([^/?]+)/)
  const activePath = path.startsWith('/tutor/courses') ? '/tutor/courses' : '/tutor/workbench'

  let content
  if (path === '/tutor' || path === '/tutor/workbench' || path === '/tutor/login') {
    content = <TutorWorkbenchPage user={user} />
  } else if (path === '/tutor/courses') {
    content = <TutorCoursesPage />
  } else if (path === '/tutor/courses/new') {
    content = <TutorCourseEditorPage courseId={null} />
  } else if (editorMatch) {
    content = <TutorCourseEditorPage courseId={editorMatch[1]} />
  } else {
    content = (
      <Result
        status="404"
        title="页面不存在"
        subTitle="请从左侧导航进入导师工作台或我的课程。"
        extra={<Button onClick={() => navigate('/tutor/workbench')}>返回工作台</Button>}
      />
    )
  }

  return (
    <TutorLayout user={user} activePath={activePath} onLogout={() => void handleLogout()}>
      {content}
    </TutorLayout>
  )
}