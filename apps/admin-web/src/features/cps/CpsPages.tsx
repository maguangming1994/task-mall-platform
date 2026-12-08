import { Alert, Descriptions, Table, Tabs, Tag } from 'antd'
import type { ColumnsType } from 'antd/es/table'
import { PageHead, Pill, StatCard } from '../../components/xq'

/* CPS/代购 板块入口页。当前阶段先展示板块结构与接入规划，数据接口随后按文档顺序接入。 */

interface OverviewRow {
  key: string
  feature: string
  capability: string
  status: 'done' | 'next' | 'plan'
}

const overviewRows: OverviewRow[] = [
  { key: 'entry', feature: '板块入口与菜单', capability: '管理后台一级菜单、应用中心入口', status: 'done' },
  { key: 'config', feature: '对接配置与签名', capability: 'app_key / app_secret / 推广位，服务端 MD5 签名', status: 'next' },
  { key: 'promotion', feature: '推广位与转链', capability: '/api/api-list/promotion-link', status: 'next' },
  { key: 'order', feature: 'CPS 订单同步', capability: '/api/api-list/order_list，增量轮询 + 回调优先', status: 'next' },
  { key: 'settlement', feature: '结算单与佣金入账', capability: '/api/api-list/order-settle-list，幂等入账与退款冲回', status: 'next' },
  { key: 'callback', feature: '业务回调', capability: '/subscribe/callback，IP 白名单 + 事件去重 + 回调日志', status: 'next' },
  { key: 'proxy', feature: '代购商品与代购订单', capability: '电商/本地生活商品库与代购履约闭环', status: 'plan' },
]

const statusMeta: Record<OverviewRow['status'], { tone: 'green' | 'blue' | 'gray'; text: string }> = {
  done: { tone: 'green', text: '已展示' },
  next: { tone: 'blue', text: '待接入' },
  plan: { tone: 'gray', text: '规划中' },
}

const overviewColumns: ColumnsType<OverviewRow> = [
  { title: '功能', width: 180, render: (_, row) => <b>{row.feature}</b> },
  { title: '对应云瞻能力 / 接口', render: (_, row) => row.capability },
  {
    title: '状态',
    width: 100,
    render: (_, row) => <Pill tone={statusMeta[row.status].tone}>{statusMeta[row.status].text}</Pill>,
  },
]

export function CpsOverviewPage() {
  return (
    <div className="xq-page">
      <PageHead title="CPS/代购" extra={<Tag color="blue">新板块</Tag>} />
      <Alert
        type="info"
        showIcon
        style={{ marginBottom: 16 }}
        message="板块入口已就绪"
        description="本板块集中管理云瞻开放平台的 CPS 推广与代购业务：对接配置、推广位、转链、订单、结算、回调与代购订单。当前先展示功能结构，数据接入按「配置 → 推广 → 订单 → 结算」推进。"
      />
      <div className="xq-stats">
        <StatCard title="今日预估佣金" value="—" delta="待接入订单数据" />
        <StatCard title="今日 CPS 订单" value="—" delta="待接入订单数据" />
        <StatCard title="今日代购订单" value="—" delta="待接入代购数据" />
        <StatCard title="待结算佣金" value="—" delta="待接入结算单" />
      </div>
      <div className="xq-card xq-table">
        <p className="xq-card-title">功能规划与接入状态</p>
        <Table<OverviewRow> rowKey="key" columns={overviewColumns} dataSource={overviewRows} pagination={false} />
      </div>
    </div>
  )
}

export function CpsSettingsPage() {
  return (
    <div className="xq-page">
      <PageHead title="CPS 对接配置" />
      <Alert
        type="warning"
        showIcon
        style={{ marginBottom: 16 }}
        message="密钥仅保存在服务端"
        description="app_secret 不会下发到管理后台前端或用户端。当前页面先展示配置项与接入须知，保存与连通性测试能力随后接入。"
      />
      <Descriptions
        bordered
        column={2}
        style={{ marginBottom: 16 }}
        items={[
          { key: 'app_key', label: '应用标识 app_key', children: '未配置' },
          { key: 'app_secret', label: '签名密钥 app_secret', children: '未配置' },
          { key: 'promotion_id', label: '默认推广位 promotionId', children: '未配置' },
          { key: 'mode', label: '当前运行模式', children: '模拟数据' },
          { key: 'openapi', label: '主接口域名', children: 'https://openapi.yunzhanxinxi.com' },
          { key: 'alliance', label: '卡券接口域名', children: 'https://alliance.yunzhanxinxi.com' },
          { key: 'callback', label: 'CPS 回调地址', children: '/api/v1/cps/callback（待配置）' },
          { key: 'sync', label: '订单同步策略', children: '增量轮询 + 队列限速 + 回调优先' },
        ]}
      />
      <div className="xq-card">
        <p className="xq-card-title">接入须知</p>
        <ol style={{ marginBottom: 0, paddingLeft: 20, lineHeight: 2 }}>
          <li>在云瞻后台申请 app_key / app_secret，并在「推广位管理」创建推广位。</li>
          <li>所有请求参数按 key 的 ASCII 升序拼接，首尾各拼一次 app_secret 后做 MD5（32 位小写）。</li>
          <li>订单同步接口有独立频率限制，必须做增量轮询、队列限速，并优先消费回调。</li>
          <li>回调需做来源 IP 白名单、事件体哈希去重，并落本地回调日志表。</li>
        </ol>
      </div>
    </div>
  )
}

interface PromotionRow {
  key: string
  promotion_id: string
  name: string
  default_biz: string
  status: string
}

const promotionColumns: ColumnsType<PromotionRow> = [
  { title: '推广位 ID', width: 160, dataIndex: 'promotion_id' },
  { title: '名称', dataIndex: 'name' },
  { title: '默认业务', dataIndex: 'default_biz' },
  { title: '状态', width: 100, dataIndex: 'status' },
]

interface BusinessRow {
  key: string
  name: string
  type: string
  group: string
  status: string
}

const businessColumns: ColumnsType<BusinessRow> = [
  { title: '业务名称', dataIndex: 'name' },
  { title: '业务类型', width: 140, dataIndex: 'type' },
  { title: '接口分组', width: 180, dataIndex: 'group' },
  { title: '状态', width: 100, dataIndex: 'status' },
]

export function CpsPromotionsPage() {
  return (
    <div className="xq-page">
      <PageHead title="推广位与业务" />
      <Alert
        type="info"
        showIcon
        style={{ marginBottom: 16 }}
        message="推广位统一在云瞻后台创建"
        description="本页用于同步并查看推广位与可用业务列表；转链时按业务选择推广位，生成带推广参数的链接。"
      />
      <Tabs
        items={[
          {
            key: 'promotions',
            label: '推广位',
            children: (
              <div className="xq-card xq-table">
                <Table<PromotionRow>
                  rowKey="key"
                  columns={promotionColumns}
                  dataSource={[]}
                  pagination={false}
                  locale={{ emptyText: '暂无推广位，配置凭据后可从云瞻同步。' }}
                />
              </div>
            ),
          },
          {
            key: 'business',
            label: '业务平台',
            children: (
              <div className="xq-card xq-table">
                <Table<BusinessRow>
                  rowKey="key"
                  columns={businessColumns}
                  dataSource={[]}
                  pagination={false}
                  locale={{ emptyText: '暂无业务数据，接入 /api/business/api-list 后展示。' }}
                />
              </div>
            ),
          },
        ]}
      />
    </div>
  )
}

interface CpsOrderRow {
  key: string
  platform_order_no: string
  platform: string
  subject: string
  paid_amount: string
  commission: string
  status: string
  ordered_at: string
}

const cpsOrderColumns: ColumnsType<CpsOrderRow> = [
  { title: '平台订单号', width: 200, dataIndex: 'platform_order_no' },
  { title: '业务 / 平台', width: 140, dataIndex: 'platform' },
  { title: '商品标题', dataIndex: 'subject' },
  { title: '付款金额', width: 110, dataIndex: 'paid_amount' },
  { title: '预估佣金', width: 110, dataIndex: 'commission' },
  { title: '结算状态', width: 110, dataIndex: 'status' },
  { title: '下单时间', width: 170, dataIndex: 'ordered_at' },
]

export function CpsOrdersPage() {
  return (
    <div className="xq-page">
      <PageHead title="CPS 订单" />
      <Alert
        type="warning"
        showIcon
        style={{ marginBottom: 16 }}
        message="订单同步需限速"
        description="云瞻同步订单接口有独立频率限制，接入后按增量时间窗口轮询，并优先消费业务回调；订单以平台订单号做唯一约束。"
      />
      <div className="xq-card xq-table">
        <Table<CpsOrderRow>
          rowKey="key"
          columns={cpsOrderColumns}
          dataSource={[]}
          pagination={false}
          locale={{ emptyText: '暂无 CPS 订单，接入订单同步后展示。' }}
        />
      </div>
    </div>
  )
}

interface SettlementRow {
  key: string
  settlement_no: string
  platform: string
  order_count: string
  settlement_amount: string
  status: string
  settled_at: string
}

const settlementColumns: ColumnsType<SettlementRow> = [
  { title: '结算单号', width: 200, dataIndex: 'settlement_no' },
  { title: '平台', width: 140, dataIndex: 'platform' },
  { title: '订单数', width: 100, dataIndex: 'order_count' },
  { title: '结算金额', width: 120, dataIndex: 'settlement_amount' },
  { title: '状态', width: 110, dataIndex: 'status' },
  { title: '结算时间', width: 170, dataIndex: 'settled_at' },
]

export function CpsSettlementsPage() {
  return (
    <div className="xq-page">
      <PageHead title="佣金结算" />
      <Alert
        type="info"
        showIcon
        style={{ marginBottom: 16 }}
        message="结算与退款冲回"
        description="结算单同步后按结算单号幂等入账到钱包佣金；发生退款时按原订单佣金冲回，保留完整流水，不复用商城订单结算。"
      />
      <div className="xq-card xq-table">
        <Table<SettlementRow>
          rowKey="key"
          columns={settlementColumns}
          dataSource={[]}
          pagination={false}
          locale={{ emptyText: '暂无结算单，接入 /api/api-list/order-settle-list 后展示。' }}
        />
      </div>
    </div>
  )
}

interface ProxyGoodsRow {
  key: string
  name: string
  source_platform: string
  proxy_price: string
  service_fee: string
  status: string
}

const proxyGoodsColumns: ColumnsType<ProxyGoodsRow> = [
  { title: '商品名称', dataIndex: 'name' },
  { title: '来源平台', width: 140, dataIndex: 'source_platform' },
  { title: '代购价', width: 110, dataIndex: 'proxy_price' },
  { title: '服务费', width: 100, dataIndex: 'service_fee' },
  { title: '上架状态', width: 100, dataIndex: 'status' },
]

interface ProxyOrderRow {
  key: string
  proxy_order_no: string
  user: string
  goods: string
  proxy_price: string
  service_fee: string
  status: string
  created_at: string
}

const proxyOrderColumns: ColumnsType<ProxyOrderRow> = [
  { title: '代购单号', width: 190, dataIndex: 'proxy_order_no' },
  { title: '用户', width: 140, dataIndex: 'user' },
  { title: '代购商品', dataIndex: 'goods' },
  { title: '代购价', width: 110, dataIndex: 'proxy_price' },
  { title: '服务费', width: 100, dataIndex: 'service_fee' },
  { title: '订单状态', width: 110, dataIndex: 'status' },
  { title: '创建时间', width: 170, dataIndex: 'created_at' },
]

export function CpsProxyPage() {
  return (
    <div className="xq-page">
      <PageHead title="代购中心" />
      <Alert
        type="info"
        showIcon
        style={{ marginBottom: 16 }}
        message="代购与商城订单隔离"
        description="代购商品来自 CPS 商品库，用户支付代购价与服务费后由平台代下单；代购订单独立编号，不与商城订单、门店订单共用状态机。"
      />
      <Tabs
        items={[
          {
            key: 'goods',
            label: '代购商品',
            children: (
              <div className="xq-card xq-table">
                <Table<ProxyGoodsRow>
                  rowKey="key"
                  columns={proxyGoodsColumns}
                  dataSource={[]}
                  pagination={false}
                  locale={{ emptyText: '暂无代购商品，接入商品库后展示。' }}
                />
              </div>
            ),
          },
          {
            key: 'orders',
            label: '代购订单',
            children: (
              <div className="xq-card xq-table">
                <Table<ProxyOrderRow>
                  rowKey="key"
                  columns={proxyOrderColumns}
                  dataSource={[]}
                  pagination={false}
                  locale={{ emptyText: '暂无代购订单。' }}
                />
              </div>
            ),
          },
        ]}
      />
    </div>
  )
}

interface CallbackRow {
  key: string
  event_id: string
  business: string
  event_type: string
  result: string
  retry_count: string
  received_at: string
}

const callbackColumns: ColumnsType<CallbackRow> = [
  { title: '事件 ID', width: 200, dataIndex: 'event_id' },
  { title: '业务', width: 130, dataIndex: 'business' },
  { title: '事件类型', width: 160, dataIndex: 'event_type' },
  { title: '处理结果', width: 110, dataIndex: 'result' },
  { title: '重试次数', width: 100, dataIndex: 'retry_count' },
  { title: '接收时间', width: 170, dataIndex: 'received_at' },
]

export function CpsCallbacksPage() {
  return (
    <div className="xq-page">
      <PageHead title="回调日志" />
      <Alert
        type="warning"
        showIcon
        style={{ marginBottom: 16 }}
        message="回调安全与幂等"
        description="回调按来源 IP 白名单校验，事件体哈希去重后落日志表；处理失败按云瞻重试节奏记录，非 0 返回会触发对方重试。"
      />
      <div className="xq-card xq-table">
        <Table<CallbackRow>
          rowKey="key"
          columns={callbackColumns}
          dataSource={[]}
          pagination={false}
          locale={{ emptyText: '暂无回调日志，接入 /api/v1/cps/callback 后展示。' }}
        />
      </div>
    </div>
  )
}