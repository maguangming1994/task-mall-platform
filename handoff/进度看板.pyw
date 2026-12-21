from pathlib import Path
import re, os, sys, subprocess, hashlib, math, unicodedata
from openpyxl import Workbook, load_workbook
from openpyxl.styles import Font, Alignment, PatternFill
from openpyxl.utils import get_column_letter as col

def build():
    src=Path(__file__).with_name('改版整改进度表.md')
    data=src.read_text(encoding='utf-8-sig')
    rows=[[v.strip().replace('**','').replace(chr(96),'') for v in line.strip('|').split('|')] for line in data.splitlines() if line.startswith('|') and not line.startswith('|---')]
    book=Workbook()
    book.remove(book.active)
    def sheet(name,title,widths,items,color,header=2):
        ws=book.create_sheet(name)
        ws.sheet_view.showGridLines=False
        ws.sheet_view.zoomScale=85
        ws.sheet_properties.tabColor=color
        for i,w in enumerate(widths,1):
            ws.column_dimensions[col(i)].width=w
        ws.merge_cells(start_row=1,start_column=1,end_row=1,end_column=len(widths))
        ws['A1']=title
        ws['A1'].fill=PatternFill('solid',fgColor=color)
        ws['A1'].font=Font(name='微软雅黑',size=16,bold=True,color='FFFFFF')
        ws['A1'].alignment=Alignment(vertical='center',indent=1)
        ws.row_dimensions[1].height=43
        for n,row in enumerate(items,2):
            assert len(row)==len(widths),row
            height=34
            for j,t in enumerate(row,1):
                match=re.search(r'\[([^]]+)\]\(([^)]+)\)',t)
                t=re.sub(r'\[([^]]+)\]\([^)]+\)',r'\1',t)
                c=ws.cell(n,j,t)
                if match:
                    path,_,fragment=match[2].partition('#')
                    c.hyperlink=(src.parent/path).resolve().as_uri()+('#'+fragment if fragment else '')
                done=row[-1]=='☑'
                bg=color if n==header else 'D9F5E7' if done else 'EEF4FA' if n%2 else 'F9FBFD'
                fg='FFFFFF' if n==header else '087851' if done else '1268BC' if match else 'B44522' if t in ['阻塞','进行中'] or t.startswith('P0') else '183450'
                c.fill=PatternFill('solid',fgColor=bg)
                c.font=Font(name='Segoe UI Symbol' if t in ('☐','☑') else '微软雅黑',size=15 if t in ('☐','☑') else 11,color=fg,bold=n==header or j==1)
                c.alignment=Alignment(vertical='center',horizontal='center' if widths[j-1]<18 else 'left',wrap_text=True)
                length=sum(2 if unicodedata.east_asian_width(x) in 'WFA' else 1 for x in t)
                height=max(height,22*math.ceil(length/(widths[j-1]*.8))+10)
            ws.row_dimensions[n].height=min(height,405)
        ws.freeze_panes='B3'
        if len(widths)==7: ws.auto_filter.ref='A2:G'+str(ws.max_row)
        return ws
    summary=[r for r in rows if r[0] in ['阶段','A','B','C','D','合计']]
    tip=next(l for l in data.splitlines() if l.startswith('> **接续位置')).strip('> ').replace('**','')
    home=sheet('进度总览','校园任务商城   /   第二轮整改     '+summary[-1][2],[15,47,21,36],summary+[['接续位置',tip,'查看说明','点击阶段编号进入明细。此文件仅供查看，进度请更新到项目原表。']],'153654')
    header=next(r for r in rows if r[0]=='编号')
    count=0
    for i,color in enumerate(['126A70','2856A5','69449D','92521D'],1):
        key,title,total,_=summary[i]
        # Historical rows sometimes split dates and evidence into extra cells.
        tasks=[r[:5]+[' · '.join(r[5:-1]),r[-1]] for r in rows if re.match(key+r'\d',r[0])]
        count+=len(tasks)
        sheet(key+'阶段',title+'     /     '+total,[10,26,58,27,13,26,10],[header]+tasks,color)
        home.cell(i+2,1).hyperlink="#'"+key+"阶段'!A1"
    design=[r for r in rows if re.fullmatch(r'R\d+',r[0])]
    pilot=[r for r in rows if re.fullmatch(r'[FGH]\d+',r[0])]
    if design:
        note=next(l[2:] for l in data.splitlines() if l.startswith('> 后台 C 方案'))
        progress=lambda items: f"{sum(r[-1]=='☑' for r in items)} / {len(items)}"
        # Keep the original A–D row positions stable for the workbook checks.
        def overview(r):
            parts=r[3].split('；',3)
            if len(parts)!=4:
                parts=['见证据','待核对','待核对',r[3]]
            return r[:3]+parts+[r[-1]]
        sheet('新版后台','整阶段已验收    '+progress(design)+'    /    独立试点已验收    '+progress(pilot),
              [10,23,12,29,30,34,34,9],[['编号','阶段','状态','开发与交付','测试与模拟','接口联调（隔离环境）','验收结论与剩余工作','验收']]+
              [overview(r) for r in design]+[overview([r[0],'独立试点',r[2],r[1],r[3]]) for r in pilot],'126A70')
        home.append(['新版后台',note,progress(design),'点击新版后台查看阶段与试点'])
        for cell in home[home.max_row]:
            cell.alignment=Alignment(wrap_text=True,vertical='center')
        home.row_dimensions[home.max_row].height=210
        home.cell(home.max_row,1).hyperlink="#'新版后台'!A1"
    sheet('交接日志','变更与交接日志',[18,13,40,37,50],rows[rows.index(next(r for r in rows if r[:2]==['日期','编号'])):],'32536D')
    cache=Path(os.environ['LOCALAPPDATA'])/'TaskMallProgress'
    cache.mkdir(exist_ok=True)
    out=cache/('改版整改进度表-'+hashlib.sha256(data.encode()+Path(__file__).read_bytes()).hexdigest()[:10]+'.xlsx')
    if not out.exists():
        tmp=out.with_suffix('.tmp.xlsx')
        book.save(tmp)
        tmp.replace(out)
    check=load_workbook(out,read_only=True)
    assert sum(s.max_row-2 for s in check.worksheets[1:5])==count==int(summary[-1][2].split('/')[-1])
    check.close()
    if '--check' in sys.argv: print(out,count)
    else:
        folder=cache.parent/'Kingsoft'/'WPS Office'
        et=max(folder.glob('*/office6/et.exe'),key=lambda p:p.stat().st_mtime)
        subprocess.Popen([str(et),str(out)])
try:
    build()
except Exception as exc:
    if '--check' in sys.argv: raise
    import ctypes
    ctypes.windll.user32.MessageBoxW(0,str(exc),'进度表打开失败',16)
