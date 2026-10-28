from pathlib import Path
p=Path(r'C:\Users\John Joshua\.codex\AGENTS.md')
s=p.read_text(encoding='utf-8')
a=s.index('## Kapag hindi mo kaya:');b=s.index('## Ulat sa dulo',a)
s=s[:a]+s[b:]
s='\n'.join(line for line in s.split('\n') if 'sa ganitong kaso mag-report ng `SWITCH-TO-CLAUDE`' not in line)
p.write_text(s,encoding='utf-8')
