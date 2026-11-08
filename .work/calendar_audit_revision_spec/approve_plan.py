from pathlib import Path
import shutil

root=Path.cwd()
backup=root/'_codex_backups/General_Audit_Calendar_Tasks_20261108'
backup.mkdir(parents=True,exist_ok=True)
changes={
 'tasks/general-audit-calendar/plan.md':{
  'Plan status: FOR REVIEW. No Tasks checklist or implementation authorization yet.':'Plan status: APPROVED by John, 8 November 2026 ("approve na din bro"), including proposed additive-table scope. Tasks checklist: tasks/general-audit-calendar/todo.md, for review; GO PATCH pending.',
  '## Proposed storage — requires plan/schema-scope approval':'## Approved proposed storage — execution remains gated',
  'Before implementation: approve this Plan including proposed additive-schema scope, then review a separate Tasks checklist and authorize GO PATCH.':'Plan including proposed additive-schema scope is approved. Before implementation: review tasks/general-audit-calendar/todo.md and authorize GO PATCH.'
 },
 'SPEC-general-audit-calendar.md':{
  'Gate: Specify approved; technical Plan prepared for review at tasks/general-audit-calendar/plan.md. Plan, Tasks and implementation require separate approval.':'Gate: Spec and technical Plan approved by John. Tasks checklist ready for review at tasks/general-audit-calendar/todo.md; implementation/GO PATCH pending.',
  'additive storage design requires Plan/schema-scope approval.':'proposed additive storage scope is now approved with the technical Plan; no application/live migration execution is authorized.',
  'Next gate: John reviews tasks/general-audit-calendar/plan.md. Do not prepare the separate Tasks checklist or implement until the appropriate approval.':'Next gate: John reviews tasks/general-audit-calendar/todo.md and authorizes GO PATCH. Do not implement before that gate.'
 }
}
for rel,replacements in changes.items():
 path=root/rel
 dest=backup/rel
 dest.parent.mkdir(parents=True,exist_ok=True)
 shutil.copy2(path,dest)
 raw=path.read_bytes()
 eol='\r\n' if b'\r\n' in raw else '\n'
 text=raw.decode('utf-8').replace('\r\n','\n')
 for old,new in replacements.items():
  assert text.count(old)==1,old
  text=text.replace(old,new)
 path.write_bytes(text.replace('\n',eol).encode('utf-8'))
todo=(root/'tasks/general-audit-calendar/todo.md').read_text(encoding='utf-8')
assert todo.count('\n## ')==8 and todo.count('- [ ]')==21
assert not list((root/'tasks/general-audit-calendar').glob('*.test.*'))
print('Recorded Plan approval and prepared seven-item Tasks checklist; document assertions passed.')
