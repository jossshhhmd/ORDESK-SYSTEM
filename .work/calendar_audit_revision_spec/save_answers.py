from pathlib import Path
import shutil

vault = Path.home() / 'Desktop/ORDESK-Vault'
backup = Path.cwd() / '_codex_backups/General_Audit_Calendar_Spec_Answers_20261108'
summary = ('Audit answers relayed by John: H.O. sections SM OFJI, SM SW, SW PROD, All sections; '
           'personnel checkboxes with branch limit 1-3 and office one through all eligible staff (10 is an example, not a confirmed hard cap); '
           'required remarks reflected in personal calendars. SPEC-general-audit-calendar.md revised. '
           'Remaining: shared team remarks versus separate required remarks per person. Per-person on-site duties remain proposed; '
           'no new minimum-inventory-duty restriction approved. Spec approval still pending; no Plan/Tasks/runtime changes/tests/package/deploy/commit. '
           'Latest runtime/live evidence remains V2.803. Graphify registration/extraction/refresh/export pending.')
for rel in ['NEXT.md', '00_INDEX.md', 'plans/general-audit-calendar-spec.md']:
    path = vault / rel
    dest = backup / rel
    dest.parent.mkdir(parents=True, exist_ok=True)
    shutil.copy2(path, dest)
    data = path.read_bytes()
    if rel == 'NEXT.md':
        marker = b'## 8 Nov 2026 - Codex: General Audit Calendar SPEC DRAFT'
        assert data.count(marker) == 1
        data = data[:data.index(marker)]
        addition = '## 8 Nov 2026 - Codex: General Audit Calendar SPEC revised with Audit answers\n' + summary + ' Details [[plans/general-audit-calendar-spec]]. Next: resolve remarks scope and approve/revise spec.\n'
    else:
        addition = '\n## 8 Nov 2026 - Audit answers incorporated (supersedes initial assumptions above)\n' + summary + '\nCanonical spec: C:/xampp/htdocs/monitoring_system/SPEC-general-audit-calendar.md. Task note: [[plans/general-audit-calendar-spec]].\n'
    path.write_bytes(data + addition.replace('\n', '\r\n').encode('utf-8'))
print('Updated task note, current checkpoint and INDEX; Graphify remains explicitly pending.')
