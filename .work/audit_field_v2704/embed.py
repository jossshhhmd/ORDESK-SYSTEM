from pathlib import Path
p=Path('.work/audit_field_v2704/coordinator-browser.cjs');p.write_text(p.read_text().replace('FIXTURE_BASE64',Path('.work/audit_field_v2704/fixture.b64').read_text()),encoding='utf-8')
