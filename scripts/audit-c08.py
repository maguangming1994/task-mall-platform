from pathlib import Path
from hashlib import sha256
from collections import defaultdict
from PIL import Image
import json
import argparse

parser = argparse.ArgumentParser()
parser.add_argument('--output', type=Path, default=Path('reports/c08'))
out = parser.parse_args().output
out.mkdir(parents=True,exist_ok=True)
def audit(root):
    groups=defaultdict(list)
    data={}
    text='\n'.join(p.read_text(encoding='utf8',errors='replace') for p in root.rglob('*') if p.suffix in {'.vue','.ts','.css','.wxss','.wxml','.js'} and 'static' not in p.parts)
    for p in root.rglob('*'):
        if p.suffix.lower() not in {'.png','.jpg','.jpeg','.svg','.webp'}:continue
        rel=p.relative_to(root).as_posix()
        groups[sha256(p.read_bytes()).hexdigest()].append(rel)
        row={'bytes':p.stat().st_size,'literal':rel in text or '/static/'+rel.split('/static/')[-1] in text}
        if p.suffix!='.svg':
            with Image.open(p) as img:row['size']=img.size
        data[rel]=row
    dup=sorted([dict(paths=v,extra=data[v[0]]['bytes']*(len(v)-1)) for v in groups.values() if len(v)>1],key=lambda d:-d['extra'])
    return dict(total=sum(d['bytes'] for d in data.values()),duplicateBytes=sum(d['extra'] for d in dup),duplicates=dup,assets=data)
def classify_duplicates(result, manifest):
    packages = manifest.get('subPackages', manifest.get('subpackages', []))
    roots = sorted((p['root'].strip('/') for p in packages), key=len, reverse=True)
    within = 0
    for group in result['duplicates']:
        paths = group['paths']
        owners = [next((root for root in roots if path.startswith(root + '/')), '<main>')
                  for path in paths]
        group['packages'] = owners
        group['withinPackageBytes'] = (len(paths) - len(set(owners))) * result['assets'][paths[0]]['bytes']
        within += group['withinPackageBytes']
    result['withinPackageBytes'] = within
    result['crossPackageBytes'] = result['duplicateBytes'] - within
    print('within package', within, 'cross package', result['crossPackageBytes'])

for k,folder in [('source','src'),('wechat','dist/build/mp-weixin')]:
    root = Path('apps/user-app') / folder
    result=audit(root)
    if k == 'wechat':
        classify_duplicates(result, json.loads((root/'app.json').read_text(encoding='utf-8-sig')))
    (out/(k+'.json')).write_text(json.dumps(result,ensure_ascii=False,indent=2),encoding='utf8')
    print(k,result['total'],result['duplicateBytes'],len(result['duplicates']),result['duplicates'][:2])
    for key in ('circle-ui','mall-v2'):
        rows=[v for f,v in result['assets'].items() if key in f]
        print(key,len(rows),sum(v['bytes'] for v in rows))
