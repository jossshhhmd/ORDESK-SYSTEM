from pathlib import Path
import re
root=Path(__file__).resolve().parents[2]
work=Path(__file__).parent
path=root/'helpers/system_support.php'
s=path.read_bytes().decode('utf-8-sig').replace('\r\n','\n')
parts=re.split(r'^// REPLACE (\w+)\n',(work/'workflow.php').read_text(encoding='utf-8'),flags=re.M)
for i in range(1,len(parts),2):
    name,body=parts[i],parts[i+1]
    extra=''
    if '// APPEND\n' in body: body,extra=body.split('// APPEND\n',1)
    start=s.index("if (!function_exists('"+name+"')) {")
    next_block=s.find("\nif (!function_exists('",start+1)
    if next_block<0: raise RuntimeError('Missing boundary: '+name)
    old=s[start:next_block]
    if not old.rstrip().endswith('}'): raise RuntimeError(name)
    s=s[:start]+"if (!function_exists('"+name+"')) {\n"+body.rstrip()+'\n}\n'+s[next_block:]
    if extra:s+='\n'+extra
path.write_bytes(s.replace('\n','\r\n').encode('utf-8'))
print('Applied targeted shared workflow function replacements.')
