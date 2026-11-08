from pathlib import Path
import shutil

root=Path.cwd()
vault=Path.home()/'Desktop/ORDESK-Vault'
backup=root/'_codex_backups/General_Audit_Calendar_Plan_20261108'
summary=('John approved SPEC-general-audit-calendar.md after confirming required per-person remarks. Technical Plan for review: tasks/general-audit-calendar/plan.md. '
         'Proposes one additive audit_cal_assignment_instructions table, shared helper, atomic H.O./branch instruction saves, employee-scoped own-calendar reads, correction/edit preservation, checkbox UI and turnover-group compatibility. '
         'Plan/schema-scope approval pending, then separate Tasks and GO PATCH. No migration/application code changes, DB execution, runtime tests/browser, package/deploy/commit. '
         'Scoped source inspection and document consistency assertions passed. Latest runtime/live checkpoint remains V2.803; actual current whole-workspace/DB baseline unverified. '
         'Graphify registration/extraction/refresh/export remains pending; prior mapped query did not complete.')
for rel in ['NEXT.md','00_INDEX.md','plans/general-audit-calendar-spec.md']:
    path=vault/rel
    dest=backup/rel
    dest.parent.mkdir(parents=True,exist_ok=True)
    shutil.copy2(path,dest)
    data=path.read_bytes()
    if rel=='NEXT.md':
        marker=b'## 8 Nov 2026 - Codex: General Audit Calendar SPEC revised with Audit answers'
        assert data.count(marker)==1
        data=data[:data.index(marker)]
    addition='\n## 8 Nov 2026 - Codex: General Audit Calendar SPEC approved; PLAN for review\n'+summary+' See [[plans/general-audit-calendar-spec]]. Next: John reviews technical Plan including proposed additive-schema scope.\n'
    path.write_bytes(data+addition.replace('\n','\r\n').encode('utf-8'))
print('Recorded approved specification and pending technical Plan in vault/checkpoint/INDEX.')
