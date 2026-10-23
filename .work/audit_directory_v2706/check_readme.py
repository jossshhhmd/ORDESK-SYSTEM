from pathlib import Path
import re
work=Path(__file__).parent;root=work.resolve().parents[1]
readme=Path(r'C:\Users\John Joshua\Desktop\Codex\PATCH_V2_706_Audit_Directory_UIUX_COMPLETE\README_FILIPINO.md').read_text(encoding='utf-8')
script=re.search(r'```powershell\n(.*?)\n```',readme,re.S).group(1)
script=script.replace("$actualLiveBackup = 'C:/ORDESK-Live-Backup/V2.706'", "$actualLiveBackup = '"+str(root/'_codex_backups/V2.706_20261023')+"'")
script+="\nSet-Content -LiteralPath '"+str(work.resolve()/'readme-stage.txt')+"' -Value $stage\n"
(work/'verify-readme.ps1').write_text(script,encoding='utf-8-sig')
