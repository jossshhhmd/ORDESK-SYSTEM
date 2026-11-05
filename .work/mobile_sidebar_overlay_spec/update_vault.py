from pathlib import Path
vault=Path(r"C:\Users\John Joshua\Desktop\ORDESK-Vault")
note=vault/"plans/V2.781-mobile-sidebar-overlay.md"
assert not note.exists()
nextfile=vault/"NEXT.md"
index=vault/"00_INDEX.md"
ns=nextfile.read_bytes()
is_=index.read_bytes()
a=b"## Latest actual state (updated 3 Nov 2026, Claude)"
b=b"# ORDESK Vault - INDEX (basahin ito LANG muna)"
assert ns.count(a)==1 and is_.count(b)==1
note.write_text("# V2.781 mobile sidebar overlay\nCodex, 5 November 2026. John approved spec, plan and tasks for dimmed/unclickable mobile sidebar. sidebar.php stacking corrected above backdrop and notification layers; sentinel patch-v2.781. Backup _codex_backups/V2_781_Mobile_Sidebar_20261105/sidebar.php. Desktop PATCH_V2_781_Mobile_Sidebar_Overlay folder and ZIP contain sidebar.php, README.txt and MANIFEST.txt; exact V2.780-compatible before hash required, no SQL. PHP lint and backup/hash/ZIP checks pass. No phone, browser, live or deployment verification. Last owner-reported live V2.751 with limited evidence; hosting baseline unknown. Next: compare hash, back up hosting, manual upload and owner acceptance. Graph semantic refresh pending.\n",encoding="utf-8")
nextfile.write_bytes(ns.replace(a,a+b"\r\n\r\n- **V2.781 (5 Nov 2026, Codex): LOCAL / PACKAGED; live unverified.** [[plans/V2.781-mobile-sidebar-overlay]]. Mobile sidebar stacking fix; exact before hash required. PHP lint and ZIP checks pass; phone/browser/live unverified. Graph refresh pending.",1))
index.write_bytes(is_.replace(b,b+b"\r\n\r\n- 2026-11-05 (Codex): [[plans/V2.781-mobile-sidebar-overlay]] local/package; phone and hosting unverified.",1))
