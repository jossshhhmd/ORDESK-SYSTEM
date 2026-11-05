from pathlib import Path
vault=Path('C:/Users/John Joshua/Desktop/ORDESK-Vault')
nextfile=vault/'NEXT.md'; index=vault/'00_INDEX.md'; note=vault/'plans/V2.778-calendar-privacy.md'
entry='- **V2.778 (5 Nov 2026, Codex): LOCAL / PACKAGED, NOT LIVE.** [[plans/V2.778-calendar-privacy]]. Approved Calendar display privacy (destinations hidden until date opened), staff chip row removal and separate daily/inventory Schedule Monitoring counts. Desktop PATCH_V2_778_Calendar_Privacy folder + ZIP; requires V2.777-compatible baseline. Synthetic privacy and count tests, PHP/JS lint and ZIP CRC/hash pass; no browser/live DB/hosting acceptance. V2.777 activity rendering is evidenced by John’s live screenshot; exact hosting baseline/import completeness unverified. 318 unlinked inventory rows remain unresolved. Next: verify baseline/backups, manual upload, owner acceptance.\n\n'
content='''# V2.778 Calendar privacy and counts
Author: Codex, 5 November 2026. Local and packaged; not deployed.
John approved hiding branch destinations until the date is opened, removing the staff chips, and showing daily and inventory counts separately. Live screenshot shows V2.777 daily entries on Calendar; complete deployment/DB status unknown.
Files: audit_calendar.php, assets/audit_calendar.js, assets/audit_calendar.css. No SQL/data/permission change. Baseline backup: _codex_backups/V2_778_Calendar_Privacy_20261105. Package Desktop PATCH_V2_778_Calendar_Privacy and ZIP, prerequisite V2.777 compatible; manifest contains before hashes. ZIP SHA256 fdc9934e7edc18144151698269b1d699f6df0ce00d1f9fde1e365a1c5678b55d.
PASS synthetic Node privacy/daily/inventory/date detail and PHP count scope/unavailable fixture, JS syntax, PHP lint, diff check, ZIP CRC/hash. No browser, live permissions, real DB or owner acceptance. Existing unlinked 318 rows require identity review; no automatic mapping. Counts daily year/period/search, not the visible month alone. Display privacy is not server authorization. Next: owner verify baseline and backups, manual upload and acceptance.
Plan/checks: tasks/calendar-privacy/plan.md, todo.md, privacy.test.cjs, count.test.php. Approved spec SPEC-calendar-daily-visibility.md.
'''
if note.exists(): raise SystemExit('Refusing to overwrite existing task note')
n=nextfile.read_text(encoding='utf-8'); marker='## Latest actual state (updated 3 Nov 2026, Claude)\n';
if n.count(marker)!=1: raise SystemExit('Unexpected checkpoint layout')
i=index.read_text(encoding='utf-8'); imarker='# ORDESK Vault - INDEX (basahin ito LANG muna)\n'
if i.count(imarker)!=1: raise SystemExit('Unexpected index layout')
note.write_text(content,encoding='utf-8')
nextfile.write_text(n.replace(marker,marker+entry,1),encoding='utf-8')
index.write_text(i.replace(imarker,imarker+'\n- 2026-11-05 (Codex): [[plans/V2.778-calendar-privacy]] local/package; live unverified.\n',1),encoding='utf-8')
print('Saved V2.778 note, NEXT and index')
