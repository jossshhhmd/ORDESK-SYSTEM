from pathlib import Path
import re,subprocess,json,hashlib
r=Path.cwd();w=r/'.work/barcode_feedback_v2699';files=(w/'FILES.txt').read_text(encoding='utf-8-sig').splitlines();checks=[]
for f in files:
 if f.endswith('.php'):
  p=subprocess.run([r'C:\xampp\php\php.exe','-l',str(r/f)],capture_output=True,text=True);checks.append({'file':f,'kind':'php-lint','passed':p.returncode==0,'output':p.stdout.strip()+p.stderr.strip()})
  text=(r/f).read_text(encoding='utf-8')
  for i,m in enumerate(re.finditer(r'<script\b([^>]*)>(.*?)</script>',text,re.S|re.I)):
   if re.search(r'\bsrc\s*=',m[1],re.I) or 'application/json' in m[1]:continue
   script=re.sub(r'<\?php\s*(echo|print)\b.*?\?>','null',m[2],flags=re.S)
   script=re.sub(r'<\?.*?\?>','',script,flags=re.S)
   out=w/(f.replace('/','_')+f'.inline{i}.js');out.write_text(script,encoding='utf-8')
   p=subprocess.run(['node','--check',str(out)],capture_output=True,text=True);checks.append({'file':f,'kind':'inline-static-extract','index':i,'passed':p.returncode==0,'output':p.stdout.strip()+p.stderr.strip()})
 if f.endswith('.js'):
  p=subprocess.run(['node','--check',str(r/f)],capture_output=True,text=True);checks.append({'file':f,'kind':'js-check','passed':p.returncode==0,'output':p.stdout.strip()+p.stderr.strip()})
(w/'SYNTAX.json').write_text(json.dumps(checks,indent=2))
for c in checks:
 if not c['passed']:print(c)
assert all(c['passed'] for c in checks)
print('Syntax PASS:',len([c for c in checks if c['kind']=='php-lint']),'PHP,',len([c for c in checks if c['kind']=='js-check']),'JS asset,',len([c for c in checks if c['kind']=='inline-static-extract']),'inline extracts (static only)')
