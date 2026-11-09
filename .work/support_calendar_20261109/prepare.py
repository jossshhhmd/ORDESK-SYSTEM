from pathlib import Path
import hashlib,json,re,shutil
root=Path(__file__).resolve().parents[2]
work=Path(__file__).parent
backup=root/'_codex_backups/V2_805_Support_Calendar_20261109'
files=['helpers/system_support.php','system_support.php','system_support_file.php','helpers/live_notifications.php','sidebar.php']
baseline={}
for rel in files:
    p=root/rel
    dest=backup/rel
    if dest.exists(): raise RuntimeError('Backup already exists: '+rel)
    dest.parent.mkdir(parents=True,exist_ok=True)
    shutil.copy2(p,dest)
    baseline[rel]=hashlib.sha256(p.read_bytes()).hexdigest()
(work/'baseline.json').write_text(json.dumps(baseline,indent=2)+'\n')
# Extract existing CREATE definitions before replacing runtime DDL with readiness.
s=(root/'helpers/system_support.php').read_text(encoding='utf-8-sig')
ddl=re.findall(r'\$queries\[\] = "(CREATE TABLE IF NOT EXISTS .*?)";',s,re.S)
if len(ddl)!=8: raise RuntimeError('Unexpected support schema')
sql='-- Piliin muna ang tamang database. Fresh install ONLY; walang application-side DDL.\n'
for d in ddl:
    if 'EXISTS system_support_requests (' in d:
        d=d.replace('PRIMARY KEY (id),','workflow_version BIGINT UNSIGNED NOT NULL DEFAULT 0,\n            preferred_start_date DATE NULL,\n            preferred_end_date DATE NULL,\n            preferred_date_note TEXT NULL,\n            PRIMARY KEY (id),',1)
    if 'EXISTS system_support_history (' in d:
        d=d.replace('PRIMARY KEY (id),','submission_token CHAR(64) NULL,\n            payload_hash CHAR(64) NULL,\n            UNIQUE KEY uq_ss_history_submission (submission_token),\n            PRIMARY KEY (id),',1)
    if 'EXISTS support_ratings (' in d:
        d=d.replace('PRIMARY KEY (id),',"rating_mode VARCHAR(16) NOT NULL DEFAULT 'LEGACY',\n            PRIMARY KEY (id),",1)
    sql+=d+';\n\n'
(root/'migrations/system_support_workflow_create.sql').write_bytes(sql.replace('\n','\r\n').encode())
print('V2.805 reserved; five runtime backups/baseline and fresh SQL prepared.')
