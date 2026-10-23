from pathlib import Path
import json,re
work=Path(__file__).parent;vault=Path(r'C:\Users\John Joshua\Desktop\ORDESK-Vault')
p=vault/'plans/V2.695-audit-directory-ui.md';s=p.read_text(encoding='utf-8')
marker='\n## V2.706 - Audit Directory complete UI/UX - 23 October 2026'
prefix=s[:s.index(marker)]
receipt=re.search(r'(?m)^V2\.706 final delivery receipt:[^\n]*',s).group()
files=json.loads((Path(r'C:\Users\John Joshua\Desktop\Codex\PATCH_V2_706_Audit_Directory_UIUX_COMPLETE')/'PATCH_MANIFEST.json').read_text())['files']
checkpoint=marker+'''
LOCAL IMPLEMENTED / TARGETED VALIDATION PASS; production NOT DEPLOYED and actual hosting baseline UNVERIFIED. Final owner-approved 23 October design replaces the earlier five-card/position-first UI for this module. Authoritative permanent standards and detailed calculation/coverage rules: [[system design]]. Previous V2.695 evidence above is retained as dated history.

Implemented: six unified Charges-style KPI columns and per-effective-user colors; status report with four Graph Options accordions, six renderer choices, multi-month/quarter/year selection, correct snapshot/documented-event/% semantics and colors; tenure analytics/current-status/as-of/position/hire-year/search/sorts/CSV; server-filtered Grid/Table/cards and guarded profile drawer; preserved Edit/Save/import/account links/My Audit Team and optional ACTIVE Position reporting. Phone/tablet Menu, bounded popover, stale-request cancellation and drawer scroll/padding verified. No invented photo/team/area/reporting-person data.

Exact changed paths:
'''+''.join('- `'+f['path']+'`\n' for f in files)+'''
Key functions/components: adir_status_model/adir_unique_people/adir_end_field/adir_tenure_records/adir_initials, existing record normalizer/save/import/date checks, list layout/return-context state, insights initStatus/initKpis/initTenure/initDirectory/fitReport and scoped shared extractPanel/fitKpi/painted/fit row handling. Preferences reuse ORDESKPrefs/dashboard_user_prefs per effective user. No duplicate library/settings/history table.

Data: current distinct Directory employee IDs drive headcounts. Historical population snapshots remain unavailable without a complete ledger; current period is dated as-of today, never summed across periods. Movements are documented hires plus current dated exits, not a complete reactivation/history journal. Percent denominators are per-period population or documented events; snapshot footer is latest population, event totals may aggregate. Tenure stops at documented end/caps at as-of; missing/invalid dates visible, future hires excluded; status filter is current status. Additive SQL adds nullable awol_date/termination_date only, with no backfill/status rewrite/reset. Applied/rerun locally after affected-table backup. Existing identities/links/calendar data remain intact.

Validation: three focused groups plus corrective rechecks; 8 PHP and 2 JS syntax pass. Backend 21 assertions plus two as-of/future-end corrections; all eight original source-table fingerprints unchanged. Original local Directory has 0 rows; separate schema-only synthetic DB used ten employees plus one explicitly confirmed test import. Browser dashboard/types/colors/persistence/periods/tenure/search/sorts/downloads; grid/table/Profile/Edit-Save/context/server CSV/position/native XLSX Preview-Confirm/team; genuine helper checks under synthetic TC/Manager/STAFF/other-department/acting STAFF sessions and invalid CSRF. Six requested widths and targeted mobile docking/menu/modal/contrast checks pass. Report Area coordinates, horizontal label spacing, balanced continuation/empty plot/name wrapping defects and harness expectations corrected separately. Fixture EventSource MIME console messages came from the test notification stub; real notifications were not changed or verified.

Artifacts: actual 9-page 16:9 monthly PDF + 9 PNGs (2880x1620), all 12 months and totals retained across balanced continuations; active font/overflow/fill checks pass (min 20px, width 93%, content height >=88%). Other five chart renderers checked at report scale. Excel Summary + three scoped sheets, percentages/no currency, and three CSVs checked. PDF's existing JPEG vs lossless PNG layout mean error <0.90/255; not byte-identical. Screenshots of all nine pages reviewed. Not tested: actual hosting before-files/schema/cache/downloads/acceptance, real credentials/employees, high-volume/concurrency, exhaustive option combinations, full unrelated Charges/Adjustment/Calendar runtime UAT. No bug-free/live compatibility claim.

Delivery: Desktop/Codex/ORDESK_AUDIT_DIRECTORY_UIUX_COMPLETE_20261023.patch plus PATCH_V2_706_Audit_Directory_UIUX_COMPLETE folder/ZIP. Exactly four artifacts: diff, README_FILIPINO.md, PATCH_MANIFEST.json, VERIFICATION.json. Latest hunks/new files only; no prior account-linking implementation resend/full system/credentials/data/tests. Requires installed V2.695 Directory/V2.694 schema and V2.705 team dependencies. Actual hosting compatibility remains unverified until downloaded before-files/prerequisites and staging git apply --check pass; never force conflicts or overwrite unrelated production content.

Apply/rollback: included Filipino guide's literal PowerShell staging commands passed against the known pre-edit fixture, forward/reverse normalized content and repeat rejection/ZIP CRC/path/content checks pass. Actual-live files and DB backup first; additive SQL then helpers/assets/shared exporter, root callers last; verify source sentinel patch-v2.706, ?v=2.706, Last Modified, real role/data/reports. Rollback restores actual-live seven existing-file backup, retains new date columns/data and unused new helpers until reviewed cleanup; no old DB overwrite. New TERMINATED records require compatible management UI after rollback. Source/vault/affected-table backups: _codex_backups/V2.706_20261023.

Next: obtain actual hosting baseline and genuine acceptance, stage/apply/upload manually if compatible, then confirm deployment separately. If full historical snapshots are later needed, obtain verified dated history before planning a ledger. **Audit Schedule/Calendar Bell Notifications stay ON HOLD - BACKLOG, WAITING FOR USER REQUEST.**

'''+receipt+'\n'
p.write_text(prefix+checkpoint,encoding='utf-8',newline='\n')
note='\nV2.706 final guide/cleanup checkpoint: literal included PowerShell staging commands passed on the known before-file fixture (8 PHP/2 JS lint, normalized after hashes, reverse-check). Actual hosting remains unverified. Fixture notification EventSource MIME messages were test-stub diagnostics, not a verified application error. Previous management UI may not support newly entered TERMINATED records after code rollback; retain data and use a compatible management version. Notifications remain ON HOLD.\n'
for rel in ['system design.md','NEXT.md']:
    p=vault/rel;s=p.read_text(encoding='utf-8')
    if 'V2.706 final guide/cleanup checkpoint:' not in s:p.write_text(s+note,encoding='utf-8',newline='\n')
print('Checkpoint condensed without changing older history; literal guide result recorded.')
