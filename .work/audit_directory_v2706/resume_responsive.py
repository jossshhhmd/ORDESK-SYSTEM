from pathlib import Path
p=Path(__file__).parent
s=(p/'directory-browser.js').read_text(encoding='utf-8')
start=s.index(' for(const width of')
header=s[:s.index(' await page.goto(')]
(p/'responsive-continuation.js').write_text(header+" await page.goto('http://127.0.0.1:8706/audit_directory.php?view=list&status=ALL&layout=grid&q=');\n"+s[start:],encoding='utf-8')
