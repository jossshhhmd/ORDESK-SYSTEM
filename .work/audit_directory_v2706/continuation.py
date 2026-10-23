from pathlib import Path
p=Path(__file__).parent
s=(p/'directory-browser.js').read_text(encoding='utf-8')
(p/'directory-continuation.js').write_text(s[:s.index(' await page.goto(')]+s[s.index(" await page.locator('.directory-row-actions"):],encoding='utf-8')
