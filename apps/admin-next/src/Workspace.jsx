import React,{useEffect,useRef,useState} from 'react'
import {Alert, Button, Input, Spin} from 'antd'
import {CloseOutlined, StarOutlined, StarFilled, SearchOutlined, ArrowRightOutlined} from '@ant-design/icons'
import {pinyin} from 'pinyin-pro'
import {listAdminPageFavorites,createAdminPageFavorite,deleteAdminPageFavorite} from '../../admin-web/src/api/admin'
import {FavoritesContext} from '../../admin-web/src/features/favorites/FavoritesContext'

export function menuSpaces(spaces){
 return spaces.map(space=>({...space,pages:space.pages.filter(p=>!p.hidden&&p.path!=='/workbench')})).filter(s=>s.pages.length)
}

export function PageTabs({path,pages,home}){
 const [opened,update]=useState([])
 const current=pages.find(p=>p.path===path.split('?')[0])
 const bar=useRef(null)
 useEffect(()=>{
   if(home||!current)return
   update(prev=>prev.includes(path)?prev:[...prev.slice(-11),path])
 },[path,home,current?.path])
 useEffect(()=>{
   bar.current?.querySelector('[aria-current]')?.scrollIntoView({block:'nearest',inline:'nearest'})
 },[path,opened])
 const tabs=opened.flatMap(url=>{
   const page=pages.find(p=>p.path===url.split('?')[0])
   return page?[{url,title:page.title}]:[]
 })
 function close(url,i){
   if(url===path)window.location.hash=tabs[i-1]?.url||tabs[i+1]?.url||'/desk'
   update(prev=>prev.filter(p=>p!==url))
 }
 return <div className="nx-tabs" ref={bar} aria-label="打开的页面">
   <a href="#/desk" aria-current={home?'page':undefined}>工作台</a>
   {tabs.map(({url,title},i)=><span key={url}>
    <a href={'#'+url} aria-current={path===url?'page':undefined}>{title}</a>
    <button aria-label={'关闭'+title} onClick={()=>close(url,i)}><CloseOutlined/></button>
   </span>)}
 </div>
}

function Star({page,favorites}){
 const saved=favorites.favoritePaths.includes(page.path)
 const action=(saved?'取消收藏':'收藏')+page.title
 return <Button type="text" aria-label={action} title={action} disabled={favorites.favoriteSyncing}
   icon={saved?<StarFilled style={{color:'#c27b05'}}/>:<StarOutlined/>}
   onClick={()=>favorites.toggleFavorite(page.path)}/>
}

function textIndex(text){
 const value=text||''
 return {
   plain:value.toLowerCase(),
   full:pinyin(value,{toneType:'none',separator:''}).toLowerCase(),
   initials:pinyin(value,{pattern:'first',toneType:'none',type:'array'}).join('').toLowerCase()
 }
}
function textHit(index,q){
 return index.plain.includes(q)||index.full.includes(q)||index.initials.includes(q)
}
function pageHit(p,label,q){
 if(!q)return true
 if([p.title,p.description,label].some(text=>textHit(textIndex(text),q)))return true
 const path=p.path.toLowerCase()
 return q.startsWith('/')?path.includes(q):path.split('/').some(segment=>segment.startsWith(q))
}

function Library({spaces,favorites,onlySaved,filters,change}){
 const {query='',domain=''}=filters
 const search=query=>change({...filters,query})
 const choose=domain=>change({...filters,domain})
 const keyword=query.trim().toLowerCase()
 const domains=spaces.filter(s=>s.pages.some(p=>p.path!=='/apps'&&(!onlySaved||favorites.favoritePaths.includes(p.path))))
 const selected=domains.some(s=>s.label===domain)?domain:''
 const list=domains.filter(s=>!selected||s.label===selected).map(s=>({...s,pages:s.pages.filter(p=>
    p.path!=='/apps'&&(!onlySaved||favorites.favoritePaths.includes(p.path))&&pageHit(p,s.label,keyword)
 )})).filter(s=>s.pages.length)
 return <div className="nx-library">
   <div className="nx-heading"><div><h1>{onlySaved?'我的收藏':'应用中心'}</h1>
    <span>当前权限下共 {list.reduce((v,s)=>v+s.pages.length,0)} 个匹配入口</span></div>
    <Input allowClear prefix={<SearchOutlined/>} placeholder="搜索功能、说明或路径" value={query} onChange={e=>search(e.target.value)}/>
   </div>
   <div className="nx-categories">{['',...domains.map(s=>s.label)].map(label=><Button key={label} type={selected===label?'primary':'default'} onClick={()=>choose(label)}>{label||'全部'}</Button>)}</div>
   {!list.length&&<div className="nx-blank">{onlySaved&&!query&&!domain?'还没有收藏的功能。':'暂无匹配的功能。'} {onlySaved&&<a href="#/apps">查看应用中心 →</a>}</div>}
   {list.map(s=><section key={s.label}><h2>{s.label}</h2>
     <div className="nx-cards">{s.pages.map(p=><div className="nx-entry" key={p.path}>
       <a href={'#'+p.path}><strong>{p.icon||<ArrowRightOutlined/>}{p.title}</strong>
       <small>{p.description||'处理卖家已拒绝和买家申请介入的退款。'}</small></a>
       <Star page={p} favorites={favorites}/>
     </div>)}</div>
   </section>)}
 </div>
}

export function Workspace({pages,spaces,route,home,path,children}){
 const canSave=pages.some(p=>p.path==='/favorites')
 const [saved,set]=useState([])
 const [filters,remember]=useState({})
 const [state,mark]=useState('loading')
 const [version,retry]=useState(0)
 const lock=useRef(false)
 const menu=menuSpaces(spaces)
 const available=menu.flatMap(s=>s.pages).filter(p=>p.path!=='/apps')
 useEffect(()=>{
   if(!canSave)return
   let live=true
   mark('loading')
   listAdminPageFavorites().then(records=>{
     if(!live)return
     set(records.map(r=>r.page_path))
     mark('ready')
   }).catch(()=>{if(live)mark('error')})
   return ()=>{live=false}
 },[version,canSave])
 const paths=available.filter(p=>saved.includes(p.path)).map(p=>p.path)
 async function toggleFavorite(target){
   const page=available.find(p=>p.path===target)
   if(!canSave||!page||lock.current||state!=='ready')return
   lock.current=true
   mark('saving')
   try{
     if(paths.includes(target)){
       await deleteAdminPageFavorite(target)
       set(prev=>prev.filter(p=>p!==target))
     }else{
       await createAdminPageFavorite({page_path:target,page_title:page.title})
       set(prev=>[...prev,target])
     }
     mark('ready')
   }catch{mark('error')}finally{lock.current=false}
 }
 const favorites={favoritePaths:paths,favoriteSyncing:!canSave||state!=='ready',toggleFavorite}
 const current=available.find(p=>p.path===route?.path)
 const library=route?.path==='/apps'||route?.path==='/favorites'
 return <FavoritesContext.Provider value={favorites}>
  <div className="nx-strip">
   <PageTabs pages={pages} path={path} home={home}/>
   {canSave&&<div className="nx-actions">
     {current&&<Star favorites={favorites} page={current}/>}
     <a href="#/favorites">我的收藏</a>
   </div>}
  </div>
  {canSave&&state==='error'&&<Alert title="收藏同步失败，其他功能可继续使用" type="warning" action={<Button onClick={()=>retry(v=>v+1)}>重新同步</Button>}/>}
  {library?<main key={path}>
   {route.path==='/favorites'&&state==='loading'?<Spin/>:<Library spaces={menu} favorites={favorites} onlySaved={route.path==='/favorites'}
     filters={filters[route.path]||{}} change={value=>remember(prev=>({...prev,[route.path]:value}))}/>}
  </main>:children}
 </FavoritesContext.Provider>
}
