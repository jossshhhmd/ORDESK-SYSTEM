from pathlib import Path
import shutil

root=Path.cwd()
vault=Path.home()/'Desktop/ORDESK-Vault'
backup=root/'_codex_backups/General_Audit_Calendar_Tasks_20261108'
summary=('John approved the technical Plan including proposed additive-table scope (approve na din bro). Spec and Plan are APPROVED. '
 'Separate Tasks checklist prepared: tasks/general-audit-calendar/todo.md; seven items: baseline/backups/isolated fixtures, additive storage/helper, H.O. path, branch path, personal views/corrections/UI, maximum-three-group verification, scoped package/continuity. '
 'Tasks approval/GO PATCH pending. Application/live migration execution remains manual/separately authorized. Main only. '
 'No runtime edits, SQL/DB fixture execution, lint/runtime/browser tests, package/deploy/commit. Documentation assertions passed; scoped git diff checks returned no errors (new docs untracked). '
 'Latest runtime/live checkpoint remains V2.803; current whole-workspace/DB baseline unverified. Graphify exact registration/extraction/refresh/export remains pending.')
for rel in ['NEXT.md','00_INDEX.md','plans/general-audit-calendar-spec.md']:
 path=vault/rel
 dest=backup/rel
 dest.parent.mkdir(parents=True,exist_ok=True)
 shutil.copy2(path,dest)
 data=path.read_bytes()
 if rel=='NEXT.md':
  marker=b'## 8 Nov 2026 - Codex: General Audit Calendar SPEC approved; PLAN for review'
  assert data.count(marker)==1
  data=data[:data.index(marker)]
 addition='\n## 8 Nov 2026 - Codex: General Audit Calendar PLAN approved; Tasks ready\n'+summary+' Details [[plans/general-audit-calendar-spec]]. Next: John reviews checklist and gives GO PATCH.\n'
 path.write_bytes(data+addition.replace('\n','\r\n').encode('utf-8'))
print('Saved approved Plan and Tasks gate in vault checkpoint/task note/INDEX.')
