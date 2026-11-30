import { Button, Card, InputNumber, Switch, Table, Tag, message } from 'antd'
import { useEffect, useState } from 'react'
import {
  getSaobeiSplitRatios,
  saveSaobeiSplitRatios,
  type SaobeiSplitRatio,
} from '../../../api/admin'

const ratioLabels: Record<string, string> = {
  runner: '跑腿员（默认分成）',
  tutor: '课程导师（默认分成）',
  agent: '校区代理 / 推广员（默认分成）',
}

export function SplitRatioTable() {
  const [ratios, setRatios] = useState<SaobeiSplitRatio[]>([])
  const [loading, setLoading] = useState(false)
  const [saving, setSaving] = useState(false)
  const [messageApi, contextHolder] = message.useMessage()

  const load = async () => {
    setLoading(true)
    try {
      const result = await getSaobeiSplitRatios()
      setRatios(result.items)
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '默认分账比例加载失败。')
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => {
    void load()
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [])

  const save = async () => {
    setSaving(true)
    try {
      const result = await saveSaobeiSplitRatios(ratios)
      setRatios(result.items)
      messageApi.success('分账比例已保存。')
    } catch (error) {
      messageApi.error(error instanceof Error ? error.message : '比例保存失败。')
    } finally {
      setSaving(false)
    }
  }

  return <Card title="默认分账比例" extra={<Button loading={saving} onClick={() => void save()}>保存比例</Button>}>
    {contextHolder}
    <Table<SaobeiSplitRatio>
      rowKey="role_code"
      loading={loading}
      pagination={false}
      dataSource={ratios}
      columns={[
        { title: '角色', dataIndex: 'role_code', render: (code: string) => ratioLabels[code] ?? code },
        {
          title: '默认比例（bps，10000 = 100%）',
          dataIndex: 'bps',
          render: (bps: number, row) => <InputNumber
            min={0}
            max={10000}
            value={bps}
            onChange={(value) => setRatios((current) => current.map((item) => item.role_code === row.role_code ? { ...item, bps: Number(value ?? 0) } : item))}
          />,
        },
        {
          title: '启用',
          dataIndex: 'enabled',
          render: (enabled: boolean, row) => <Switch
            checked={enabled}
            onChange={(checked) => setRatios((current) => current.map((item) => item.role_code === row.role_code ? { ...item, enabled: checked } : item))}
          />,
        },
        { title: '状态', render: () => <Tag color="blue">门店与分销仍按现有比例</Tag> },
      ]}
    />
  </Card>
}
