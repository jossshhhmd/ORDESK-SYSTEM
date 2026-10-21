from pathlib import Path
import json,hashlib,zipfile,subprocess,re,difflib
R=Path.cwd();W=R/'.work/directory_v2695';D=Path('C:/Users/John Joshua/Desktop');V=D/'ORDESK-Vault';B=R/'_codex_backups/V2.695_20261021'
name='PATCH_V2_695_Audit_Directory_UI';P=D/name
app=['audit_directory.php','helpers/audit_directory_context.php','helpers/audit_directory_dashboard.php','assets/audit_directory.css','assets/audit_directory_dashboard.js','assets/dashboard_report_export.js']
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
assert not P.exists()and not(D/(name+'.zip')).exists(),'Do not overwrite older delivery'
baseline=json.loads((W/'baseline.json').read_text());baseline['comparisons']=len(baseline['checks']);baseline['unique_paths']=len(set(x['path']for x in baseline['checks']))
for item in baseline['checks']:
 if item['path']not in app:assert sha(R/item['path'])==item['sha256'],'Unrelated runtime changed: '+item['path']
syntax=[]
for f in app:
 if f.endswith(('.php','.js')):
  cmd=['php','-l',f]if f.endswith('.php')else['node','--check',f]
  p=subprocess.run(cmd,capture_output=True,text=True);assert p.returncode==0,p.stdout+p.stderr;syntax.append({'file':f,'command':' '.join(cmd),'result':'PASS'})
 assert not(R/f).read_bytes().startswith(b'\xef\xbb\xbf'),f+' has BOM'
groups=json.loads((W/'verification.json').read_text());assert len(groups)==3and all(x['result']=='PASS'for x in groups)
groups[2]['checks']+=' Final report planner now probes the unchanged shared stage before splitting; capacity-callback control flow passed. Real pixel-fit measurement remains unavailable.'
verification={'patch':'V2.695','status':'Implemented locally; functional checks passed; visual acceptance and production remain unverified','groups':groups,'syntax':syntax,'shared_dom':json.loads((W/'dom_verification.json').read_text()),'preservation':json.loads((W/'preservation.json').read_text()),'layout_review':{'source_and_actual_server_html':'Reviewed normal desktop/tablet/mobile breakpoints, long names/addresses/emails, seven-column list/details, labels, zero states, KPI cascade specificity and report table semantics. No clipping/overflow workaround added.','browser_inventory':'No apps or browsers; explicit iab open returned Browser is not available: iab.','desktop_tablet_mobile_screenshots':'NOT VERIFIED','pixel_overflow_overlap_font_floor_fill_and_every_report_continuation':'NOT VERIFIED'},'repairs_rechecked':['Detached table completion now uses the known single snapshot series, yielding only Position + Total + grand total.','Saved chart choices and zero scope retained in actual installed chart DOM runtime.','Five-column KPI cascade overrides existing six-column Charges selector; readable responsive rows retained.','Final summary/all-details markup refreshed over isolated HTTP; shared chart/collector/workbook/planner checks rerun.','UTF-8/BOM review; existing import block preserved.'],'limitations':['No real authenticated browser workflow or measured desktop/tablet/mobile layout.','No downloaded PDF/PNG/XLSX files; signed authorization, collector and workbook structure passed only.','Actual report font floors, ink fill, clipping/overlap and fit-driven page counts require a browser; planner control flow uses synthetic capacity checks.','Original personnel workbook import was not repeated; parser/Confirm/status/link/JD/Calendar application files unchanged and baseline checked.','Hosting baseline, production upload, original Glaiza identity/link and confirmed-live acceptance not checked.'],'sql':'No new SQL, no schema changes and no migration rerun; existing V2.694 Transfer Date and preference table are prerequisites','test_cleanup':'Scratch database removed; loopback server stopped; seven original table fingerprints unchanged'}
assert verification['preservation']['existing_data_unchanged']and verification['preservation']['scratch_database_removed']
changes='''Compact English header/actions/tabs; actual independent dashboard Position/hire scope; five responsive cross-status KPI links; ACTIVE Position chart default Horizontal with saved chart preferences retained, Not Assigned/zero positions and two-column totals; five duration metrics with exact included/excluded details and sorts; readable seven-column Directory plus full View Details; numeric-aware allowlisted ordering before pagination, saved context/CSV/page clamp. Shared exporter keeps whole Audit Directory cards first and uses unchanged stage measurement for balanced row continuations; strict Audit Directory overflow/font checks remain active. Existing unrelated-module export partitioning stays unchanged.'''
vault_note=f'''\n## V2.695 — Audit Directory UI implementation (21 October 2026)\n\n- Implemented locally, visual acceptance/live pending: {changes}\n- Three isolated functional verification groups PASS, 3 PHP lint + 2 JS syntax PASS; actual installed chart/table/collector/workbook and signed PDF/PNG/XLSX authorization PASS. Shared measured-planner orchestration tested with a synthetic capacity callback; real stage geometry is NOT verified. Detached-table duplicate-column defect repaired and rechecked; final summary/details HTML refreshed.\n- No browser surfaces; iab explicitly unavailable. Desktop/tablet/mobile appearance, keyboard interactions in a real browser, every report continuation and actual downloaded files remain UNVERIFIED. No bug-free/live-complete claim.\n- No SQL/schema change/migration rerun. Requires installed V2.694 personnel runtime, existing Transfer Date, schema 2688 and prior prerequisites. 38 baseline comparisons matched; no proven missing dependency or unchanged resend. Six task files only: audit_directory.php; helpers/audit_directory_context.php; helpers/audit_directory_dashboard.php; assets/audit_directory.css; assets/audit_directory_dashboard.js (new); assets/dashboard_report_export.js (scoped report planning).\n- Desktop {name} folder + forward-slash ZIP, Filipino README, SHA-256 manifest, BASELINE.json and VERIFICATION.json. Original personnel/users/links/Calendar/log/preferences fingerprints unchanged; isolated scratch DB removed and server stopped. No production action. Last owner-confirmed live stays V2.683.\n- Owner verifies V2.694 prerequisites, backs up/replaces the six exact paths, checks sentinel patch-v2.695 and asset ?v=2.695, then reviews actual desktop/mobile and report pages. Approved design, JD/checklist exclusions and unrelated history retained. See [[plans/V2.695-audit-directory-ui]].\n'''
vault_paths=['rules/audit-directory-ui-standard.md','plans/audit-directory-filters-tenure.md','modules/system-admin-users.md','reference/patch-history.md','NEXT.md','patterns/download-report-pattern.md']
vault_status=[]
try:
 for relative in vault_paths:
  p=V/relative;original=p.read_bytes();assert(B/'vault'/relative).exists(),'Missing vault backup: '+relative
  assert b'## V2.695 'not in original,'Version note already present: '+relative
  with p.open('ab')as f:f.write(vault_note.encode('utf-8'))
  assert p.read_bytes().startswith(original)and vault_note.encode('utf-8')in p.read_bytes();vault_status.append(relative)
 plan=V/'plans/V2.695-audit-directory-ui.md';assert not plan.exists();plan.write_text('# V2.695 — Approved Audit Directory UI implementation\n\nApproved requirements: [[rules/audit-directory-ui-standard]] and master sections H–L.\n'+vault_note,encoding='utf-8');vault_status.append('plans/V2.695-audit-directory-ui.md')
except OSError as e:
 verification['vault_update_error']=str(e);(W/'VAULT_NOTE.md').write_text(vault_note,encoding='utf-8')
verification['actual_obsidian']={'updated_files':vault_status,'index_changed':False,'routing':'Existing INDEX routing remains sufficient; no approved decisions removed','fallback_note':str(W/'VAULT_NOTE.md')if(W/'VAULT_NOTE.md').exists()else None}
P.mkdir()
for f in app:
 dest=P/f;dest.parent.mkdir(parents=True,exist_ok=True);dest.write_bytes((R/f).read_bytes())
(P/'BASELINE.json').write_text(json.dumps(baseline,indent=2),encoding='utf-8');(P/'VERIFICATION.json').write_text(json.dumps(verification,indent=2),encoding='utf-8')
readme='''# V2.695 — Audit Directory UI, dashboard at sorting

Kailangan muna: V2.694 personnel runtime (kasama ang V2.693 at dati nitong prerequisites), personnel schema 2688, existing Transfer Date at dashboard_user_prefs.
Task-only patch ito: anim na buong application file lang ang binago. Walang cumulative resend o napatunayang nawawalang unchanged dependency. 38 lokal na baseline comparisons ang tumugma; detalye sa BASELINE.json.
Huling owner-confirmed live sa vault: V2.683. Hindi namin na-inspect ang hosting installation; hiwalay na prerequisite ang V2.694. Walang automatic production upload/deploy.

## Eksaktong laman at destinasyon

Ang project root ay ang ORDESK web folder kung saan nakalagay ang audit_directory.php. Huwag ilipat lahat sa helpers/ o sa root; panatilihin ang folders.

| File sa ZIP | Destinasyon sa ORDESK | Gagawin |
|---|---|---|
| audit_directory.php | root/audit_directory.php | Palitan |
| helpers/audit_directory_context.php | helpers/audit_directory_context.php | Palitan |
| helpers/audit_directory_dashboard.php | helpers/audit_directory_dashboard.php | Palitan |
| assets/audit_directory.css | assets/audit_directory.css | Palitan |
| assets/audit_directory_dashboard.js | assets/audit_directory_dashboard.js | Idagdag; bagong file |
| assets/dashboard_report_export.js | assets/dashboard_report_export.js | Palitan; shared engine, Audit Directory fit-driven row planning lamang ang bagong behavior |

Dokumento lamang, HUWAG ilagay sa public web folder: PATCH_V2_695_README.md, PATCH_MANIFEST.json, BASELINE.json, VERIFICATION.json.
Eksaktong ZIP: 6 application file + 4 dokumento = 10 entries. Walang SQL, config credentials, vendor, workbook, sample personnel, backup o test fixture.

## Ano ang naayos

- Compact Audit Directory header, team icon, Add Employee/Import Excel actions at hiwalay na Dashboard/Directory/My Audit Team navigation. English ang application text.
- Dashboard Filters: Position at inclusive Date Hired From/To, Apply/Reset at applied summary. Hiwalay sa Directory search/status. Kasama ang walang hire date kapag walang date boundary.
- Limang KPI: Total Employees, Active, Resigned, AWOL, Transferred. Directory records kasama ang walang account; total = apat na status. Buong card ang link, dala ang dashboard scope at explicit status.
- Active Manpower by Position: existing Horizontal Bar default para sa walang valid saved choice; existing Graph Options/colors/sort retained. May Not Assigned at zero-count positions. Table = Position/Total at grand total. Position drill-down = ACTIVE + Position + hire scope.
- Employment Duration: limang approved metrics/status populations; average elapsed days, included at excluded counts; exact employee details, unavailable reasons at apat na sorts. Manila calendar dates, same-day zero, missing/invalid excluded. Walang editable employment dates sa viewing controls.
- Readable seven-column Directory; buong address/contact/birth/event dates at duration details nasa View Details. Mobile stacked layout; wala nang 1,500px table minimum. Visible actions at consequential status confirmation retained.
- Numeric-aware Employee Code ascending/descending at full Name A–Z/Z–A: server allowlist bago pagination, stable ID tie. Hindi binabago ang stored code/leading zero. Numeric codes muna; nonnumeric codes deterministic byte order. Kasama sa server preferences, CSV at Edit/Save context; out-of-filter success at valid-page redirect retained.
- Shared report engine pa rin: pareho ang selected scope, metric, sort, chart options at detail view sa collector/structured workbook. Buong Audit Directory card muna; existing stage fit ang nagpapasya sa balanced continuations. Hindi itinago ang overflow o binaba ang font gate. Ibang modules' behavior hindi binago.

Reset Directory defaults: ACTIVE, blank search/hire range, All Positions, Employee Code Lowest to Highest.
Reset dashboard defaults: All Positions, blank hire range, Current Tenure, Longest First, Summary. Existing Graph Options may sarili nitong Reset graph.

## SQL

Walang bagong SQL at walang schema change sa V2.695. HUWAG mag-rerun ng naunang migrations dahil lang sa patch na ito.
Kailangan nang existing ang Transfer Date mula V2.694. Kung wala pa ang prerequisite, sundin muna ang dating V2.694 package/guide; wala itong DB replacement, reset o import ng employees.

## Pag-install — backup muna, isa-isang file

1. I-extract ang ZIP sa isang lokal na folder. I-check ang paths/SHA-256 gamit PATCH_MANIFEST.json. Piliin ang actual ORDESK root sa hosting file manager.
2. I-download muna ang kasalukuyang limang papalitang file sa hiwalay na dated backup, kasama ang relative folders. Itala kung wala pa ang bagong assets/audit_directory_dashboard.js. Huwag burahin ang dati mong patch folders.
3. Backup root/audit_directory.php, saka Copy/Paste ang bagong root/audit_directory.php.
4. Backup helpers/audit_directory_context.php, saka palitan sa helpers/.
5. Backup helpers/audit_directory_dashboard.php, saka palitan sa helpers/.
6. Backup assets/audit_directory.css, saka palitan sa assets/.
7. Ilagay ang bagong assets/audit_directory_dashboard.js sa assets/.
8. Backup assets/dashboard_report_export.js, saka palitan sa assets/.
9. Kumpletuhin ang anim na upload bago buksan muli ang page. Huwag i-upload ang apat na dokumento sa public web root. Walang phpMyAdmin import o production personnel import sa patch na ito.

Rollback: ibalik ang limang lumang file mula sa sarili mong backup, eksaktong parehong paths; alisin lamang ang bagong JS kung wala talaga ito bago ang patch. Walang DB rollback o schema deletion na kailangan. Huwag i-reset ang personnel/preferences.
Local source backups: C:/xampp/htdocs/monitoring_system/_codex_backups/V2.695_20261021/.

## Paano i-verify sa live

1. Gamit ang authorized TC/Audit Manager workspace, buksan audit_directory.php. View Page Source: hanapin <!-- patch-v2.695 --> at audit_directory V2.695.
2. Source URLs: assets/audit_directory.css?v=2.695, assets/audit_directory_dashboard.js?v=2.695 at assets/dashboard_report_export.js?v=2.695. Installed Charges/shared preference asset URLs retained.
3. I-check ang Last Modified at SHA-256 ng anim na uploaded file laban sa manifest, tapos hard refresh (Ctrl+F5). Ito ay upload/version verification; hindi patunay ng visual/runtime acceptance.
4. Dashboard: apply Position/hire dates; tingnan ang limang counts, ACTIVE Position total at KPI/Position links. Test Reset at sariling saved controls sa effective user. Walang dashboard Status filter.
5. Directory: code/name sorts at pagination, View Details, desktop/mobile readable actions, Edit/Save pabalik sa dating filters/page. Kung umalis sa filter ang employee, manatili ang filter at success message. CSV dapat parehong ordering/filter.
6. Duration: metric/population, exact included/excluded employees, same-day zero/missing dates, sorting. Download Report sa kasalukuyang supported PDF/PNG/XLSX: tingnan ang bawat preview/continuation at final file; metric/scope/count/chart/sort dapat tugma, readable fonts at walang overlap/clipping. Hindi awtomatikong confirmed-live ang upload.

## Na-verify at limitasyon

Tatlong focused functional groups PASS: (1) dashboard scopes/counts/drill-down/effective-user isolation; (2) four server sorts, CSV/pagination, saved filters/Edit Save/details, account revocation/explicit reactivation; (3) five duration populations, dates/averages/details, installed chart/table/shared collector/workbook at signed PDF/PNG/XLSX access. Repaired defects at affected final markup rechecked. 3 PHP lint + 2 JS syntax PASS. ZIP paths/CRC/hashes/dependency coverage reviewed.

Scratch DB at synthetic sessions lamang; walang original personnel/account/import change. Pitong original table fingerprints unchanged; scratch DB removed at loopback server stopped. Original XLSX import/Confirm/JD/Admin link/Calendar source files hindi binago; hindi inulit ang real workbook workflow.

HINDI VERIFIED: actual authenticated browser, measured desktop/tablet/mobile layout/focus/dropdowns/overflow, bawat actual report slide/font/fill/overlap at downloaded PDF/PNG/XLSX files, production installation/deployment. Walang available browser surface at hindi available ang iab. DOM at synthetic capacity checks ay hindi visual proof; walang bug-free claim. VERIFICATION.json ang kumpletong evidence/limitations.

Actual Obsidian updated: approved UI rule, filters/tenure plan, system-admin-users module, patch history, NEXT, Download Report pattern at bagong V2.695 plan. INDEX routing unchanged; approved decisions/unrelated history preserved. Local implementation lamang; confirmed-live stays V2.683.
'''
(P/'PATCH_V2_695_README.md').write_text(readme,encoding='utf-8')
if(W/'VAULT_NOTE.md').exists():(P/'VAULT_NOTE.md').write_bytes((W/'VAULT_NOTE.md').read_bytes())
manifest={'patch':'V2.695','prerequisite':'Installed V2.694 personnel runtime; existing Transfer Date and schema 2688','sql_required':False,'files':[]}
for p in sorted(P.rglob('*')):
 if p.is_file():
  rel=p.relative_to(P).as_posix();manifest['files'].append({'path':rel,'action':'add'if rel=='assets/audit_directory_dashboard.js'else'replace'if rel in app else'documentation','bytes':p.stat().st_size,'sha256':sha(p)})
(P/'PATCH_MANIFEST.json').write_text(json.dumps(manifest,indent=2),encoding='utf-8')
zpath=D/(name+'.zip')
with zipfile.ZipFile(zpath,'w',zipfile.ZIP_DEFLATED,compresslevel=9)as z:
 for p in sorted(P.rglob('*')):
  if p.is_file():z.write(p,p.relative_to(P).as_posix())
with zipfile.ZipFile(zpath)as z:
 assert z.testzip()is None
 assert len(z.namelist())==10
 assert all('\\'not in n and not n.startswith(('/', '../'))and'..'not in Path(n).parts for n in z.namelist())
 assert set(z.namelist())==set(app+['PATCH_V2_695_README.md','PATCH_MANIFEST.json','BASELINE.json','VERIFICATION.json'])
 for item in manifest['files']:
  assert hashlib.sha256(z.read(item['path'])).hexdigest()==item['sha256'];assert len(z.read(item['path']))==item['bytes']
 for f in app:assert z.read(f)==(R/f).read_bytes()
 assert 'patch-v2.695'in z.read('audit_directory.php').decode()
 report=z.read('audit_directory.php').decode();assert all(x in report for x in ['audit_directory.css?v=2.695','audit_directory_dashboard.js?v=2.695','dashboard_report_export.js?v=2.695'])
 for href in re.findall(r'(?:src|href)="(assets/[^"?]+)',report):assert(R/href).is_file(),href
result={'folder':str(P),'zip':str(zpath),'bytes':zpath.stat().st_size,'zip_sha256':sha(zpath),'entries':10,'application_files':app,'actual_vault_updated':vault_status,'package_integrity':'PASS','baseline_comparisons':len(baseline['checks']),'no_sql':True}
(W/'delivery.json').write_text(json.dumps(result,indent=2),encoding='utf-8');print(json.dumps(result,indent=2))
