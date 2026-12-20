"""项目交接检查点。只使用当前会话的用量事件，不保存聊天内容。"""
import json
import os
import re
import sys
import time
from datetime import datetime
from pathlib import Path
from tempfile import NamedTemporaryFile

BASE = Path(__file__).resolve().parent
LIMIT = 3


def read_quota(path):
    with path.open('rb') as f:
        f.seek(max(0, path.stat().st_size - 2097152))
        lines = f.read().splitlines()
    for line in reversed(lines):
        if b'"token_count"' not in line or b'"rate_limits"' not in line:
            continue
        try:
            event = json.loads(line)
        except ValueError:
            continue
        data = event.get('payload', {})
        if event.get('type') != 'event_msg' or data.get('type') != 'token_count':
            continue
        rates = data.get('rate_limits') or {}
        stamp = datetime.fromisoformat(event['timestamp'].replace('Z', '+00:00')).timestamp()
        if time.time() - stamp > 600:
            return {}
        return {k: max(0, 100 - v['used_percent']) for k in ('primary', 'secondary')
                if (v := rates.get(k)) and isinstance(v.get('used_percent'), (int, float))
                and (not v.get('resets_at') or v['resets_at'] > time.time())}
    return {}


def save(path, content):
    with NamedTemporaryFile(dir=path.parent, delete=False) as tmp:
        tmp.write(content.encode('utf8'))
    os.replace(tmp.name, path)


def checkpoint(quota, base=BASE):
    table = base / '改版整改进度表.md'
    raw = table.read_bytes()
    body = raw.decode('utf-8-sig')
    rows = body.splitlines()
    position = next(r for r in rows if r.startswith('> **接续位置**'))
    active = [r for r in rows if re.match(r'^\| [A-Z]\d+', r) and ' | 进行中 | ' in r]
    total = next(r for r in rows if r.startswith('| **合计**'))
    low = bool(quota) and min(quota.values()) <= LIMIT
    now = datetime.now().strftime('%Y-%m-%d %H:%M')
    if low and '【低额度交接】' not in position:
        ids = '、'.join(r.split('|')[1].strip() for r in active) or '按接续位置'
        updated = position + ' 【低额度交接】已保存进度，续做前核对工作区。'
        body = body.replace(position, updated, 1).rstrip() + f'\n| {now} | {ids} | 剩余额度触及 3% 阈值，保存交接快照 | 保留已有状态，未验收不勾选 | 核对未提交修改后续做 |\n'
        if table.read_bytes() != raw:
            raise RuntimeError('进度表正在更新，请重试')
        save(table, body)
        position = updated
    note = position.split('**接续位置**', 1)[1].strip()
    backend = next((r[2:] for r in rows if r.startswith('> 后台 C 方案')), '')
    if backend:
        note += '\n' + backend + '\n接续后台时先查原表“后台重设计”与 F/G/H 试点。旧版独立保留，不以兼容页或设计稿代替新版业务验收。'
    details = '\n'.join(' '.join(c.strip() for c in r.split('|')[1:3]) + '。' + r.split('|')[-3].strip() for r in active)
    save(base / '新账号交接指令.md', f"""# 新账号交接指令

在同一项目目录打开新会话，复制以下内容。快照时间 {now}。

```text
请接续校园任务商城改版，先读 AGENTS.md、handoff/改版整改进度表.md 和 handoff/新号交接与进度.md。以最新原表为准。
{note}
{details}
总进度 {total.split('|')[3].replace('*','').strip()}。先核对 git status --short 和 git log -1 --oneline，保留未提交和未跟踪文件。
按原表优先续做进行中任务，对照 reports/latest-design-comparison/index.html，验收通过才勾选。每次修改、验证后同步原表、接续位置、日志和本指令。
继承 AGENTS.md 低额度规则，开始时运行 python handoff/quota_checkpoint.py 并按规则启动本会话监测。任一有效窗口剩余 ≤3% 时暂停新改动，记录实际进度、未验证内容和下一步，生成新账号交接指令。读不到额度时逐步保存。
```
""")
    return low


def main():
    thread = os.environ.get('CODEX_THREAD_ID', '')
    home = Path(os.environ.get('CODEX_HOME') or Path.home() / '.codex')
    path = next((home / 'sessions').rglob('*' + thread + '.jsonl'), None) if re.fullmatch('[a-fA-F0-9-]+', thread) else None
    watch = '--watch' in sys.argv
    if not path:
        if not watch:
            checkpoint({})
            print('额度不可用，已保存交接指令')
        return
    last = 0
    idle = time.monotonic()
    while True:
        size = path.stat().st_size
        if last != size:
            last = size
            idle = time.monotonic()
            quota = read_quota(path)
            if not watch or (quota and min(quota.values()) <= LIMIT):
                low = checkpoint(quota)
                print('LOW' if low else 'CHECKPOINT', quota or 'unknown')
                return
        if time.monotonic() - idle > 1800:
            return
        time.sleep(15)


if __name__ == '__main__':
    main()
