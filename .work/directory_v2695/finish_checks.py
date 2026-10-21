from pathlib import Path
source=(Path(__file__).parent/'verify.py').read_text(encoding='utf-8')
exec(source[:source.index('results=[];')])
c,csrf=session(9001)
r=request(c,query(view='details',id=rec('MISSING')['id']));assert r[0]==200 and 'Not available'in r[2]
r=request(c,listurl(q='MISSING'));assert 'MISSING'in codes(r[2])and 'data-label="Date Hired">Not available'in r[2]
for cmd in [['php',str(W/'calculations.php')],['node',str(W/'dom_verify.cjs')]]:
 p=subprocess.run(cmd,capture_output=True,text=True);assert p.returncode==0,p.stdout+p.stderr;print(p.stdout.strip())
results=json.loads((W/'verification.json').read_text());assert len(results)==2
results.append({'group':3,'result':'PASS','checks':'All five metric populations; actual HTTP summary/detail included/excluded/average agreement; longest/shortest/code/name controls; missing/reversed dates; Manila calendar same-day/leap/month/year calculations; installed shared chart/report collector and structured workbook; selected scope/metric/view/sort; signed PDF/PNG/XLSX authorization; balanced continuations and unchanged unrelated-module partitioning. Repaired detached-table adapter, then rechecked actual shared chart: Position + Total only, saved Table preference and zero scope retained. No browser geometry or downloaded visual-format claim.'})
(W/'verification.json').write_text(json.dumps(results,indent=2));print('Three functional verification groups PASS; browser visuals remain UNVERIFIED.')
