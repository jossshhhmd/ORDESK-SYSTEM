from pathlib import Path
import shutil

root=Path.cwd()
vault=Path.home()/'Desktop/ORDESK-Vault'
backup=root/'_codex_backups/General_Audit_Calendar_Summary_Scope_20261108'
section='''### Calendar summary removal — owner screenshot, 8 November
John proposed removing the circled Calendar summary because he trusts Branch Overview. Recommendation adopted into pending patch scope: Calendar emphasizes schedules/assignments; Branch Overview is the destination for branch summaries. This does not assert independently verified correctness of either live computation. Existing Calendar coverage counts branch-periods while Branch Overview has unique-branch views; unequal totals alone do not prove an error.

In `audit_calendar.php`, remove the Inventory coverage panel, four cadence KPI cards, their explanatory/exclusion paragraphs and associated expanded KPI details from `workspace=calendar` only. A stale `kpi=` URL must not resurrect the hidden details on Calendar. Preserve server variable initialization needed elsewhere and check existing payload/script consumers before tightening render guards. Do not delete shared KPI/coverage helpers, change formulas/target rosters, remove data or suppress the same components on Schedule Monitoring/Records/report/Branch Overview as part of this request. Keep existing header progress and right-side calendar rail outside the crossed-out summary scope.

Keep necessary Calendar filters available, compact and collapsible above the calendar, with current scope visible; do not remove date/staff/search filtering because the screenshot circle also encloses the filter bar. Put the month calendar immediately below the compact heading/filter controls, removing the large summary gap. Use an ordinary link to Branch Overview for branch summaries, without duplicating summary counts in Calendar. This is a Calendar-only presentation change; do not redesign Branch Overview or reclassify branch-period counts as unique branches.

Exact runtime scope remains `audit_calendar.php` plus already-planned scoped Calendar styling/static tests. Extend existing scenario group 3 with render assertions: summary/details absent on Calendar including stale kpi links, filters/date controls and events still available, other workspaces retain their existing blocks. No new test scenario group or live-accuracy claim. Tasks/GO PATCH remains pending.

'''
additions={
 'SPEC-general-audit-calendar.md':('\n## Frontend / backend scope\n','\n## Frontend / backend scope\n\nOwner screenshot clarification (8 November): remove the Calendar-only Inventory coverage block, four cadence KPI cards, explanations and expanded KPI details. Keep date/personnel/search filters compact and collapsible; expose Branch Overview as the branch-summary destination. Preserve existing month/week/agenda/year views, header progress, right-side rail, other workspaces, shared formulas and historical data. Calendar branch-period totals versus unique-branch totals are different measures; live accuracy has not been independently verified. Tasks/GO PATCH remains pending.\n'),
 'tasks/general-audit-calendar/plan.md':('## Exact intended files and responsibilities\n',section+'## Exact intended files and responsibilities\n'),
 'tasks/general-audit-calendar/todo.md':('UI acceptance: closing overlay exposes full-width calendar', 'Calendar-only presentation acceptance: remove Inventory coverage, four cadence KPI cards, explanatory/exclusion notes and expanded KPI details (including stale kpi URLs). Keep compact collapsible filters, date/view controls, header progress and right rail; link to Branch Overview. Do not change other workspace summaries or shared computations. Include scoped render assertions in existing group 3.\nUI acceptance: closing overlay exposes full-width calendar')
}
for rel,(old,new) in additions.items():
 path=root/rel
 dest=backup/rel
 dest.parent.mkdir(parents=True,exist_ok=True)
 shutil.copy2(path,dest)
 raw=path.read_bytes()
 eol='\r\n' if b'\r\n' in raw else '\n'
 text=raw.decode('utf-8').replace('\r\n','\n')
 assert text.count(old)==1,rel
 path.write_bytes(text.replace(old,new).replace('\n',eol).encode('utf-8'))
assert 'workspace=calendar' in (root/'tasks/general-audit-calendar/plan.md').read_text(encoding='utf-8')
summary=('John screenshot proposed Calendar summary removal, citing Branch Overview accuracy. Pending patch scope updated: remove Calendar-only Inventory coverage/four cadence cards/explanations/KPI details; keep compact collapsible filters, header progress, rail, month/week/agenda/year and assignment events; link to Branch Overview. '
 'Shared calculations/data and other workspaces unchanged. Source confirms common render guard currently includes Calendar, Schedule Monitoring and Records, so guard must be workspace-specific. '
 'Calendar is branch-period-based versus unique-branch summary; neither live formula independently verified in this task. Spec/Plan/Tasks documentation updated; no runtime edits/tests/browser/package/deploy. '
 'GO PATCH pending. Graphify exact note registration/extraction/refresh/export pending.')
for rel in ['NEXT.md','00_INDEX.md','plans/general-audit-calendar-spec.md']:
 path=vault/rel
 dest=backup/rel
 dest.parent.mkdir(parents=True,exist_ok=True)
 shutil.copy2(path,dest)
 data=path.read_bytes()
 if rel=='NEXT.md':
  marker=b'## 8 Nov 2026 - Codex: Calendar overlay and existing-framework UI clarification'
  assert data.count(marker)==1
  data=data[:data.index(marker)]
 addition='\n## 8 Nov 2026 - Codex: Calendar summary removal scoped for pending patch\n'+summary+' Details [[plans/general-audit-calendar-spec]]. Next: owner confirms Tasks/GO PATCH.\n'
 path.write_bytes(data+addition.replace('\n','\r\n').encode('utf-8'))
print('Updated documentation scope/checkpoint; Calendar-only removal, no runtime change.')
