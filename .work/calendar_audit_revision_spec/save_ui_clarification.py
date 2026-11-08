from pathlib import Path
import shutil

root=Path.cwd()
spec=(root/'SPEC-general-audit-calendar.md').read_text(encoding='utf-8')
plan=(root/'tasks/general-audit-calendar/plan.md').read_text(encoding='utf-8')
todo=(root/'tasks/general-audit-calendar/todo.md').read_text(encoding='utf-8')
assert 'Overlay' in plan or 'overlay drawer' in plan
assert 'tools/calendar-kpi-ui/input.css' in plan and 'Alpine hash' in plan
assert 'Tasks/GO PATCH remains pending' in spec and 'owner-unverified' in todo
vault=Path.home()/'Desktop/ORDESK-Vault'
backup=root/'_codex_backups/General_Audit_Calendar_UI_Clarification_20261108'
summary=('John circled Add schedule drawer and asked if close restores large calendar; requested advanced UI/UX using installed frameworks. '
 'Existing fixed-position drawer/hide() confirmed: no reserved split column; closing exposes full available calendar. '
 'Spec/Plan/Tasks updated with overlay/full-width-close, responsive 640-760px desktop/full-screen mobile, sticky actions, focus/Escape/inert modal behavior and dirty-discard guard, employee-paired fields/review/error states. '
 'Use installed Tailwind4.3.4/daisyUI5.7.50 with explicit separate scheduling scope in tools/calendar-kpi-ui/input.css and rebuilt canonical CSS; current KPI-only daisyUI scope must be preserved. '
 'Existing Calendar JS owns state; Alpine3.17.5 stays in existing scope, compare artifact hash after build. No dependency upgrade/global theme. '
 'Keep current white mobile shell; no on-site Select all. Actual mobile/desktop sizing/keyboard behavior not browser-tested. '
 'No application/build/schema changes or package/deploy. Spec/Plan previously approved, this requested UI clarification recorded; Tasks/GO PATCH still pending. '
 'Document consistency assertions passed. Graphify exact registration/extraction/refresh/export pending.')
for rel in ['NEXT.md','00_INDEX.md','plans/general-audit-calendar-spec.md']:
 path=vault/rel
 dest=backup/rel
 dest.parent.mkdir(parents=True,exist_ok=True)
 shutil.copy2(path,dest)
 data=path.read_bytes()
 if rel=='NEXT.md':
  marker=b'## 8 Nov 2026 - Codex: General Audit Calendar visuals for review'
  assert data.count(marker)==1
  data=data[:data.index(marker)]
 addition='\n## 8 Nov 2026 - Codex: Calendar overlay and existing-framework UI clarification\n'+summary+' Details [[plans/general-audit-calendar-spec]]. Next: owner Tasks/GO PATCH or further visual feedback.\n'
 path.write_bytes(data+addition.replace('\n','\r\n').encode('utf-8'))
print('Saved owner UI clarification and pending GO PATCH; no runtime change.')
