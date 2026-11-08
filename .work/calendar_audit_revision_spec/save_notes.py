from pathlib import Path
import shutil

root = Path.cwd()
vault = Path.home() / 'Desktop/ORDESK-Vault'
backup = root / '_codex_backups/General_Audit_Calendar_Spec_20261108'
backup.mkdir(parents=True, exist_ok=True)
note = vault / 'plans/general-audit-calendar-spec.md'
entry = '''
## 8 Nov 2026 - Codex: General Audit Calendar SPEC DRAFT
Audit suggestions read from Downloads/Calendar For revision.docx, including its embedded month-calendar image. Canonical draft: SPEC-general-audit-calendar.md. One scheduling capability: date-first H.O./On-site choice; H.O. section Stock Management (H.O - SM), remarks/personnel; distinct Turnover/Special/Regular, on-site 1-3 distinct personnel with per-person Inventory and Reporting/Inventory/Reporting duties, own-calendar reflection via existing identities. Open: additional H.O. sections, per-person duty/count interpretation and inventory-required rule, required/shared remarks. Existing drawer/server save, H.O. transaction and personnel helpers inspected; no runtime edits/schema/data changes. Spec approval pending; Plan/Tasks/implementation not started. Latest app/live evidence remains V2.803 owner acceptance. No browser/lint/runtime tests/package/deploy/commit. Graphify query attempted; continuity registration/extraction/refresh/export pending, do not claim fresh. Details [[plans/general-audit-calendar-spec]]. Next: John reviews questions/spec.
'''
for rel in ['NEXT.md', '00_INDEX.md']:
    src = vault / rel
    dest = backup / rel
    if not dest.exists():
        shutil.copy2(src, dest)
    data = src.read_bytes()
    if b'8 Nov 2026 - Codex: General Audit Calendar SPEC DRAFT' not in data:
        text = entry if rel == 'NEXT.md' else '\n## 8 Nov 2026 - Codex: General Audit Calendar SPEC DRAFT\nSee [[plans/general-audit-calendar-spec]] / SPEC-general-audit-calendar.md. Audit DOCX reviewed; spec approval and three decisions pending. No application patch; V2.803 live evidence unchanged. Graphify continuity pending.\n'
        src.write_bytes(data + text.replace('\n', '\r\n').encode('utf-8'))
content = '''---
tags: [audit, calendar, spec, pending]
---
# General Audit Calendar - Audit revision spec
Author: Codex, 8 November 2026. Status: DRAFT, awaiting John.
Source: C:/Users/John Joshua/Downloads/Calendar For revision.docx.
Canonical artifact: C:/xampp/htdocs/monitoring_system/SPEC-general-audit-calendar.md.

## Scope and gates
One assignment creation capability with H.O. and On-site paths and own-calendar reflection. Rename visible Coordinator Calendar; preserve routes/permissions. Date-first selector, H.O. Stock Management section/remarks/active personnel; branch with distinct Turnover/Special/Regular, 1-3 unique personnel and per-person physical/reporting duties. Existing identity, privacy, conflicts and atomic/retry protections retained. H.O. stays outside inventory KPIs. No automatic report closure or legacy data normalization.
Specify only. Approval pending; do not start Plan, Tasks or implementation. Questions: H.O. sections beyond Stock Management; confirm 1-3/per-person duties and whether inventory duty is mandatory; required/shared remarks.

## Evidence and limits
Read all DOCX text and embedded calendar PNG; inspected audit_calendar.php, assets/audit_calendar.js, helpers/audit_calendar_requests.php, helpers/audit_personnel.php and relevant helpers/audit_calendar.php references. Existing H.O. has date/time/staff but no section/remarks; branch UI combines T.O/Special. Personal projection consumers identified for Plan, not fully audited. No runtime edits, schema/data writes, tests/browser, package, deploy or commit. Latest app/live remains V2.803 owner acceptance; this spec does not supersede it.
Graphify wrapper query hit execution policy; equivalent mapped Python query attempted. Exact note registration, semantic extraction, refresh/export pending until checked. Do not claim freshness.

## Next
John reviews SPEC-general-audit-calendar.md and answers its three questions; then separate technical Plan gate.
'''
assert not note.exists(), 'Do not overwrite an existing task note'
note.write_bytes(content.replace('\n', '\r\n').encode('utf-8'))
print('Saved one task note, checkpoint and INDEX link; no application change.')
