from pathlib import Path
import shutil

root=Path.cwd()
art=root/'.work/calendar_audit_revision_spec/visuals'
art.mkdir(parents=True,exist_ok=True)
source=Path.home()/'.codex/generated_images/01a1b974-9c72-76b2-ac2c-bbfc4624b83b'
names={
 'head-office.png':'exec-1c29d93f-dcd2-4cce-9d53-652d09fa5463.png',
 'on-site.png':'exec-fd356f0c-b2a4-40bd-b9d1-748edaf930f9.png',
 'personal-calendar.png':'exec-c26d6617-ee0a-437d-8b8c-0a1a2b0c301c.png'
}
for dest,src in names.items():
 shutil.copy2(source/src,art/dest)
summary=('John requested visuals before any patch. Generated three independent ImageGen screen-state previews: H.O. assignment, on-site deployment and mobile personal instructions; displayed inline. '
 'Grounded in inspected Calendar CSS tokens/sidebar code and official ORDESK logo; not screenshots of implemented UI. Local copies: .work/calendar_audit_revision_spec/visuals/. '
 'Desktop employee-keyed remarks/duties shown; personal view shows only employee instruction. Generated details are illustrative: mobile blue header differs from current white mobile shell; on-site Select all must not exceed 3 and can be omitted in implementation. '
 'No product/runtime edits or browser tests. Spec/Plan remain approved; Tasks/GO PATCH and visual acceptance pending. Graphify registration/extraction/refresh/export pending.')
(art/'README.md').write_text('# General Audit Calendar visual review\n\n'+summary+'\n',encoding='utf-8')
vault=Path.home()/'Desktop/ORDESK-Vault'
backup=root/'_codex_backups/General_Audit_Calendar_Visuals_20261108'
for rel in ['NEXT.md','00_INDEX.md','plans/general-audit-calendar-spec.md']:
 path=vault/rel
 dest=backup/rel
 dest.parent.mkdir(parents=True,exist_ok=True)
 shutil.copy2(path,dest)
 data=path.read_bytes()
 if rel=='NEXT.md':
  marker=b'## 8 Nov 2026 - Codex: General Audit Calendar PLAN approved; Tasks ready'
  assert data.count(marker)==1
  data=data[:data.index(marker)]
 addition='\n## 8 Nov 2026 - Codex: General Audit Calendar visuals for review\n'+summary+' Details [[plans/general-audit-calendar-spec]]. Next: owner visual feedback before Tasks/GO PATCH.\n'
 path.write_bytes(data+addition.replace('\n','\r\n').encode('utf-8'))
print('Saved three preview copies and honest visual-review checkpoint; no product code changes.')
