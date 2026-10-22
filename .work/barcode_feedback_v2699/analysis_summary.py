import json
from pathlib import Path
w=Path('.work/barcode_feedback_v2699')
a=json.loads((w/'PREPARE_ANALYSIS.json').read_text(encoding='utf-8-sig'))
checks=[v for k,group in a.items() if isinstance(group,dict) for v in group.values()]
assert all(c['prepared'] and c['parameters']==c['expected_parameters'] for c in checks),checks
b=json.loads((w/'BIND_ANALYSIS.json').read_text(encoding='utf-8-sig'));assert not b['failures'],b['failures']
print('SQL PREPARE/parameter metadata:',len(checks),'PASS; no business execution')
print('Literal binding contracts:',len(b['literal_contracts']),'PASS; dynamic:',len(b['dynamic_contracts']))
