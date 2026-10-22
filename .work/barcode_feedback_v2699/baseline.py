from pathlib import Path
import json,hashlib,zipfile
root=Path.cwd(); work=root/'.work/barcode_feedback_v2699'
z=zipfile.ZipFile(Path.home()/'Desktop/PATCH_V2_698_Pouch_Receive_Feedback_Recovery.zip')
check={n:hashlib.sha256(z.read(n)).hexdigest()==hashlib.sha256((root/n).read_bytes()).hexdigest() for n in z.namelist() if (root/n).is_file() and n not in ['PATCH_MANIFEST.json']}
(work/'BASELINE.json').write_text(json.dumps(check,indent=2))
print('V2.698 installed/package comparisons:',check)
