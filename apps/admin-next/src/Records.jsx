import React from 'react'
import {Drawer, Table} from 'antd'

export function RecordsTable({label, minWidth, ...props}) {
  return <section aria-label={label} style={{minWidth:0, maxWidth:'100%'}}>
    <Table rowKey="id" scroll={{x:minWidth, scrollToFirstRowOnChange:true}}
      locale={{emptyText:'暂无匹配记录'}} {...props}/>
  </section>
}

export function RecordDetails({size=540, children, ...props}) {
  const width = size === 'large' ? 736 : size
  return <Drawer keyboard destroyOnHidden size={`min(100vw, ${width}px)`} {...props}>
    <div style={{minWidth:0, overflowWrap:'anywhere'}}>{children}</div>
  </Drawer>
}
