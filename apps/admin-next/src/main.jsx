import React, { Component, Suspense, useEffect, useState } from 'react'
import MealDraws from './MealDraws'
import { createRoot } from 'react-dom/client'
import { App, ConfigProvider, Alert, Button, Input, Select, Spin } from 'antd'
import zh from '../../admin-web/src/locale/antdZhCN'
import { AdminAuthProvider } from '../../admin-web/src/features/auth/AdminAuthProvider'
import { useAdminAuth } from '../../admin-web/src/features/auth/AdminAuthContext'
import { visibleGroups, useHashPath } from '../../admin-web/src/routes'
import { ApiError, changeAdminPassword, getAdminCampusScope, setAdminCampusScope, getReviewWorkbenchSummary } from '../../admin-web/src/api/admin'
import { workspaces, campusOptions, initialScope, pending } from './model.mjs'
import { reviewAccess, arbitration } from './reviews.mjs'
const OperationsCheck = React.lazy(()=>import('./OperationsCheck.jsx'))
const CampusSchemes = React.lazy(()=>import('./CampusSchemes.jsx'))
const Deliveries = React.lazy(()=>import('./Deliveries.jsx'))
const Suppliers = React.lazy(()=>import('./Suppliers.jsx'))
const CampusChannels = React.lazy(()=>import('./CampusChannels.jsx'))
const Partners = React.lazy(()=>import('./Partners.jsx'))
const Learning = React.lazy(()=>import('./Learning.jsx'))
const Governance = React.lazy(()=>import('./Governance.jsx'))
const Identity = React.lazy(()=>import('./Identity.jsx'))
const Positions = React.lazy(()=>import('./Positions.jsx'))
const FinanceCheck = React.lazy(()=>import('./FinanceCheck.jsx'))
const OrderCheck = React.lazy(()=>import('./OrderCheck.jsx'))
const CampusLife = React.lazy(()=>import('./CampusLife.jsx'))
const Pickup = React.lazy(()=>import('./Pickup.jsx'))
const Arbitration = React.lazy(()=>import('./Arbitration.jsx'))
const Manager = React.lazy(()=>import('./Manager.jsx'))
const Audit = React.lazy(()=>import('./Audit.jsx'))
const Rewards = React.lazy(()=>import('./Rewards.jsx'))
const Users = React.lazy(()=>import('./Users.jsx'))
import '../../admin-web/src/index.css'
import '../../admin-web/src/App.css'
import '../../admin-web/src/styles/xq.css'
import {Workspace,menuSpaces} from './Workspace.jsx'
import {RecentVerificationGate} from '../../admin-web/src/features/auth/RecentVerificationGate'
import Summary from './Summary.jsx'
import {MenuOutlined,SearchOutlined} from '@ant-design/icons'
import './next.css'
import './workspace.css'
import './campus-theme.css'
import { MaterialUploadContext } from '../../admin-web/src/features/tasks/MaterialUploadContext'
import { MaterialUpload } from './DetailPage.jsx'

const legacy = import.meta.env.VITE_LEGACY_URL || (import.meta.env.DEV ? 'http://127.0.0.1:5174/' : '/admin/')
function Old({path = '/workbench'}) {
  return <a href={legacy + '#' + path} target="_blank" rel="noopener noreferrer">打开旧版 ↗</a>
}

function Access() {
  const {login, verifyMfa, admin, logout, refresh} = useAdminAuth()
  const [challenge, setChallenge] = useState(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const fields = admin ? [['current_password','原密码'],['new_password','新密码'],['new_password_confirmation','确认新密码'],
    ...(admin.requires_mfa ? [['mfa_code','动态验证码']] : [])] :
    challenge ? [['code','动态验证码']] : [['account','管理账号'],['password','密码']]
  async function submit(e) {
    e.preventDefault()
    if (busy) return
    const values = Object.fromEntries(new FormData(e.currentTarget))
    setBusy(true)
    setError('')
    try {
      if (admin) {
        await changeAdminPassword(values)
        await refresh()
      } else if (challenge) await verifyMfa(challenge, values.code, false)
      else setChallenge(await login(values.account, values.password, false))
    } catch (err) {
      setError(err instanceof ApiError ? err.message : '请求失败，请检查服务连接后重试')
    } finally { setBusy(false) }
  }
  return <main className="nx-access">
    <aside><strong>校圈　/　校园运营</strong><h1>一个工作台，<br/>连接每个校区。</h1>
      <p>任务履约　 ·　 校园生活　 ·　 交易结算</p></aside>
    <form onSubmit={submit}>
      <small>校圈　 /　 新版管理端</small>
      <h2>{admin ? '首次登录请修改密码' : challenge ? '验证身份' : '登录运营工作台'}</h2>
      {fields.map(([name,label]) => <label key={name}>{label}
        <Input required name={name} size="large" type={name.includes('password')?'password':'text'}
          autoComplete={name==='account'?'username':name.includes('code')?'one-time-code':name.startsWith('new')?'new-password':'current-password'}/>
      </label>)}
      {error && <Alert type="error" title={error}/>}
      <Button size="large" block type="primary" loading={busy} htmlType="submit">{admin?'更新密码':challenge?'验证':'登录'}</Button>
      {challenge && <Button disabled={busy} onClick={()=>{setChallenge(null); setError('')}}>返回登录</Button>}
      {admin && <Button onClick={logout}>退出</Button>}
      <Old/>
    </form>
  </main>
}

function Desk({pages, spaces, access, reviewMode}) {
  const {admin}=useAdminAuth()
  const globalMetrics=!reviewMode && admin.roles.includes('super_admin') && admin.permissions.includes('operations.manage')
  const [filter, setFilter] = useState('')
  const [version, retry] = useState(0)
  const [data, setData] = useState(null)
  const allowed = access.summary && pages.some(p=>p.path==='/workbench')
  useEffect(()=>{
    if (!allowed) return
    let active = true
    setData(null)
    getReviewWorkbenchSummary().then(result=>{if(active) setData(result)})
      .catch(()=>{if(active) setData(false)})
    return ()=>{active=false}
  },[allowed, version])
  const items = pending(data || {}, access.reviews)
  const results = access.reviews.filter(r=>r.title.includes(filter.trim()))
  return <div className="nx-desk">
    <div className="nx-heading"><div>
      <h1>{reviewMode?'审核中心':globalMetrics?'运营总览':'我的工作台'}</h1>
      <span>{reviewMode ? '可处理 '+access.reviews.length+' 类业务，待办仅统计已接入计数的队列' :
        <>已授权 {spaces.length} 个工作区 · {spaces.reduce((count,s)=>count+s.pages.length,0)} 个常规入口</>}</span></div>
      {(allowed||globalMetrics)&&<Button disabled={allowed&&data===null} onClick={()=>retry(v=>v+1)}>刷新</Button>}
      {!reviewMode&&access.reviews.length>0&&pages.some(p=>p.path==='/reviews')&&<Button type="primary" href="#/reviews">处理审核 →</Button>}
    </div>
    {globalMetrics&&<Summary version={version} pages={pages}/>}
    {allowed && <section><header><h2>审核待办</h2></header>
      {data===null ? <Spin/> : data===false ? <Alert type="warning" title="待办加载失败，请刷新重试"/> :
        !items.length ? <p>当前账号暂无可查看的队列</p> :
        <div className="nx-grid">{items.map(i=><a key={i.key} href={'#'+i.path}>{i.label}<b>{i.count}</b></a>)}</div>}
    </section>}
    {reviewMode ? <section><header><h2>审核入口</h2>
      <Input.Search style={{maxWidth:260}} placeholder="搜索审核业务" allowClear value={filter} onChange={e=>setFilter(e.target.value)}/>
      </header><div className="nx-grid">{results.map(r=>
        <a key={r.path} href={'#'+r.path}>{r.title}<small>进入 →</small></a>)}</div>
      {!results.length && <p>{filter?'没有匹配的审核业务':'当前账号暂无审核权限'}</p>}
    </section> : <section><h2>业务工作区</h2><div className="nx-grid">{spaces.map(s=>
      <a key={s.label} href={'#'+s.pages[0].path}>{s.label}<small>{s.pages.length} 项　→</small></a>)}</div>
      {!pages.length && <p>暂无业务授权，请联系管理员。</p>}
    </section>}
  </div>
}

class Boundary extends Component {
  state = {failed:false}
  static getDerivedStateFromError() { return {failed:true} }
  render() {
    return this.state.failed ? <Alert type="error" title="页面加载异常" description={<Old path={this.props.path}/>}/> : this.props.children
  }
}

function Shell() {
  const {admin, navigation, logout} = useAdminAuth()
  const options = campusOptions(admin)
  const [scope, setScope] = useState(undefined)
  const [query, search] = useState('')
  const [mobileMenu,showMenu] = useState(false)
  const path = useHashPath()
  const access = reviewAccess(visibleGroups(navigation, admin.permissions), admin.permissions)
  const spaces = workspaces(access.visible)
  if(admin.roles.includes('super_admin')) spaces.push({label:'多校小程序',pages:[
    {path:'/campus-channels',title:'学校渠道管理',description:'平台总开关、学校品牌与 AppID',element:CampusChannels}
  ]})
  if(admin.permissions.includes('supplier.manage')) spaces.push({label:'供应商中心',pages:[
    {path:'/suppliers',title:'供应商管理',description:'入驻、招商及商品审核',element:Suppliers}
  ]})
  const pages = spaces.flatMap(s=>s.pages)
  const menu = menuSpaces(spaces)
  const managerOnly = pages.length===1&&pages[0].path==='/manager'
  const startManager = managerOnly&&(!window.location.hash||path==='/desk'||path==='/workbench')
  const route = pages.find(p=>p.path===(startManager?'/manager':path.split('?')[0]))
  useEffect(()=>{showMenu(false)},[path])
  const home = !managerOnly && (path==='/desk' || !window.location.hash || route?.path==='/workbench')
  const Page = route?.path==='/manager' ? Manager : route?.element
  useEffect(()=>{
    const next = initialScope(options, getAdminCampusScope())
    setAdminCampusScope(next)
    setScope(next)
    function sync(e) {
      if (e.storageArea === localStorage && getAdminCampusScope() !== next) window.location.reload()
    }
    window.addEventListener('storage',sync)
    return ()=>window.removeEventListener('storage',sync)
  }, [admin])
  if (scope===undefined) return <Spin/>
  if (options && !scope) return <Alert title="当前账号没有可用校区" action={<Button onClick={logout}>退出</Button>}/>
  return <div className={mobileMenu?"nx-shell nx-expanded":"nx-shell"}>
    <nav id="nx-navigation"><a className="nx-brand" href="#/desk"><i>校</i> 校圈 Admin</a>
      <Input prefix={<SearchOutlined/>} allowClear placeholder="查找已授权功能" value={query} onChange={e=>search(e.target.value)}/>
      {!managerOnly&&<a className={home?'chosen':''} href="#/desk">我的工作台</a>}
      {menu.map(s=>{
        const list = s.pages.filter(p=>(p.title+' '+p.path).toLowerCase().includes(query.trim().toLowerCase()))
        if (!list.length) return null
        return <details key={s.label} open={Boolean(query)||list.includes(route)}>
          <summary>{s.label}</summary>
          {list.map(p=><a key={p.path} className={p===route?'chosen':''} href={'#'+p.path}>{p.title}</a>)}
        </details>
      })}
    </nav>
    <div className="nx-body"><header>
      <button className="nx-mobile" aria-label="功能菜单" aria-controls="nx-navigation" aria-expanded={mobileMenu} onClick={()=>showMenu(!mobileMenu)}><MenuOutlined/></button>
      <strong>{home?'我的工作台':route?.title || '未授权'}</strong>
      {options && <Select aria-label="当前校区" value={scope} options={options.map(c=>({value:c.id,label:c.name}))}
        onChange={v=>{setAdminCampusScope(v); window.location.reload()}}/>}
      {!['/suppliers','/campus-channels'].includes(route?.path)&&<Old path={route?.path===arbitration?'/reviews':route?.path==='/tasks/rewards'?'/tasks/list':route?.path}/>}<span>{admin.display_name}</span><Button onClick={logout}>退出</Button>
    </header>
    <div id="nx-detail"></div>
    <MaterialUploadContext.Provider value={MaterialUpload}>
    <Workspace key={scope||'default'} pages={pages} spaces={spaces} route={route} home={home} path={startManager?'/manager':path}>
    <main><Boundary key={path} path={route?.path}><Suspense fallback={<Spin/>}>
      {home || route?.path==='/reviews' ? <Desk spaces={menu} pages={pages} access={access} reviewMode={!home}/> :
       route?.path==='/operations/lottery' ? <MealDraws key={scope} Original={Page}/> :
       ['/operations/campaigns','/operations/data-board','/operations/release-control','/ai-lab/tasks','/cps/settings'].includes(route?.path) ? <OperationsCheck Original={Page} route={route} permissions={admin.permissions} path={path}/> :
       route?.path==='/campus-decoration' ? <CampusSchemes Original={Page} scope={scope}/> :
       route?.path==='/suppliers' ? <Suppliers finance={admin.permissions.includes('finance.manage')} canLink={admin.permissions.includes('task.manage')}/> :
       route?.path==='/operations/notify' && admin.permissions.includes('operations.manage') ? <Deliveries Original={Page} scope={scope}/> :
       ['/security/campus-agent-bindings','/dealer/printers','/stores/orders'].includes(route?.path) ? <Partners Original={Page} path={path} permissions={admin.permissions} scope={scope}/> :
       route?.path==='/course/list' && admin.permissions.includes('course.view') ? <Learning Original={Page} path={path}/> :
       route?.path==='/exam' && admin.permissions.includes('exam.attempt_view') ? <Learning Original={Page} path={path} exam/> :
       ['/community','/community/circles'].includes(route?.path) && admin.permissions.includes('community.review') ? <Governance Original={Page} path={path}/> :
       route?.path==='/push/reviews' ? <Positions Original={Page} path={path}/> :
       route?.path==='/finance/withdrawals' && admin.permissions.includes('finance.manage') ? <FinanceCheck Original={Page} path={path} exactOnly={!admin.permissions.some(p=>['fulfillment.manage','after_sale.review'].includes(p))}/> :
       route?.path==='/mall/distribution' && admin.permissions.includes('distribution.view') ? <FinanceCheck Original={Page} path={path} commission/> :
       ['/orders','/after-sales'].includes(route?.path) ? <OrderCheck Original={Page} sales={route.path==='/after-sales'} review={admin.permissions.includes('after_sale.review')} path={path}/> :
       route?.path==='/operations/carpool' ? <CampusLife scope={scope} allowed={admin.permissions.includes('operations.manage')}/> :
       route?.path==='/tasks/list' ? <CampusLife scope={scope} meals={admin.permissions.includes('operations.manage')} allowed={admin.permissions.includes('task.manage')} Tasks={Page}/> :
       route?.path==='/express-pickup' ? <Pickup scope={scope} manage={admin.permissions.includes('express_pickup.manage')} settle={admin.permissions.includes('express_pickup.settle')} Operations={Page}/> :
       route?.path===arbitration ? <Arbitration scope={scope}/> :
       ['/tasks/audit','/talent/task-audit'].includes(route?.path) ? <Audit admin={admin} talent={route.path==='/talent/task-audit'}/> :
       route?.path==='/tasks/rewards' ? <Rewards/> :
       route?.path==='/users/identity-review' ? <Identity scope={scope}/> :
       route?.path==='/users' ? <Users legacy={legacy}/> : Page ? <Page/> :
        <Alert title="页面不存在或当前账号未获授权" action={<a href="#/desk">返回工作台</a>}/>}
    </Suspense></Boundary></main></Workspace></MaterialUploadContext.Provider></div>
  </div>
}

function Root() {
  const {admin, loading} = useAdminAuth()
  if (loading) return <Spin fullscreen/>
  return !admin || admin.must_change_password ? <Access/> : <><RecentVerificationGate/><Shell key={admin.id}/></>
}

createRoot(document.getElementById('root')).render(
  <ConfigProvider locale={zh} theme={{token:{colorPrimary:'#00ad60',colorLink:'#087847',colorText:'#192d23',borderRadius:8,controlHeight:38}}}>
    <App><AdminAuthProvider><Root/></AdminAuthProvider></App>
  </ConfigProvider>
)
