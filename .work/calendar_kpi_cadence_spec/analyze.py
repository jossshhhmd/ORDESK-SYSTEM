from pathlib import Path
from collections import Counter, defaultdict
from datetime import datetime, timedelta
import csv, hashlib, json

work = Path(__file__).parent
d = json.loads((work / 'reconciliation-input.json').read_text(encoding='utf-8'))
w, db = d['workbook']['rows'], d['system']['rows']
today = d['cutoff']
months = {m: i for i, m in enumerate(['JANUARY','FEBRUARY','MARCH','APRIL','MAY','JUNE','JULY','AUGUST','SEPTEMBER','OCTOBER','NOVEMBER','DECEMBER'], 1)}
raw = d['workbook']['raw_branch_rows']
assert hashlib.sha256(Path(d['workbook']['path']).read_bytes()).hexdigest() == d['workbook']['sha256']
assert len(w) == d['workbook']['parse']['per_sheet']['BRANCH']

def group(branch):
    static = d['catalog'].get(branch, {}).get('group')
    meta = d['system_branch_catalog'].get(branch, {}).get('groups', [])
    if static and meta and meta != [static]:
        return None
    return static or (meta[0] if len(meta) == 1 and meta[0] in ['SW','OCAMPOS'] else None)

def period(r, source):
    m = int(r['month_no'])
    if source == 'excel_label':
        m = months.get(str(raw[str(r['excel_row'])].get('B', '')).strip().upper(), 0)
    q = (m + 2) // 3 if m else int(r['quarter_no'])
    g = group(r['branch_code'])
    p = m if g == 'OCAMPOS' else q
    if not g or not p:
        return None
    return (g, r['branch_code'].strip().upper(), int(r.get('schedule_year', 2026)), p)

def aggregate(rows, source):
    units = defaultdict(list)
    unresolved = []
    for r in rows:
        if r.get('inactive') or r.get('branch_status') in ['CLOSED','CL','NOT OPEN']:
            continue
        key = period(r, source)
        if key is None:
            unresolved.append(r)
        else:
            units[key].append(r)
    out = Counter(eligible_obligations=len(units), visited=0, remaining=0, planned=0, not_scheduled=0, final=0)
    by_group = defaultdict(Counter)
    for key, values in units.items():
        dates = [r.get('inventory_end_date') or r.get('inventory_date') for r in values]
        visited = any(x and x < today for x in dates)
        planned = not visited and any(x and x >= today for x in dates)
        closed = any(r.get('closed_report_date') for r in values)
        for target in [out, by_group[key[0]]]:
            target['visited'] += int(visited)
            target['remaining'] += int(not visited)
            target['planned'] += int(planned)
            target['not_scheduled'] += int(not visited and not planned)
            target['final'] += int(closed)
        by_group[key[0]]['eligible_obligations'] += 1
    assert out['visited'] + out['remaining'] == out['eligible_obligations']
    assert out['planned'] + out['not_scheduled'] == out['remaining']
    excluded = len(rows) - sum(len(v) for v in units.values()) - len(unresolved)
    assert len(rows) == excluded + len(unresolved) + sum(len(v) for v in units.values())
    return {'counts': dict(out), 'by_group': dict(by_group), 'excluded_inactive_rows': excluded, 'unresolved_rows': len(unresolved), 'unresolved_branches': dict(Counter(r['branch_code'] for r in unresolved)), 'submitted': 'not derivable from workbook: no initial submission column' if source.startswith('excel') else sum(any(r.get('report_submitted_at') for r in vals) for vals in units.values()), 'duplicate_rows_collapsed': sum(len(v)-1 for v in units.values())}

# Compare common inventory fields exactly. Company spelling differences remain visible.
fields = ['branch_code','month_no','quarter_no','company','area','outlet_type','inventory_date','inventory_end_date','inventory_text','closed_report_date','closed_text','branch_status','inventory_type']
def signature(r):
    return tuple(str(r.get(k) or '') if k not in ['month_no','quarter_no'] else str(int(r.get(k) or 0)) for k in fields)
wc, dc = Counter(map(signature, w)), Counter(map(signature, db))
exact = sum((wc & dc).values())
csv_path = work / 'inventory-differences.csv'
with csv_path.open('w', encoding='utf-8-sig', newline='') as f:
    writer = csv.writer(f)
    writer.writerow(['side','multiplicity'] + fields)
    for side, unmatched in [('excel_only_exact_signature', wc-dc), ('local_only_exact_signature', dc-wc)]:
        for sig, count in sorted(unmatched.items()):
            writer.writerow([side, count] + list(sig))

shifted = []
numeric_checks = 0
for r in w:
    rr = raw[str(r['excel_row'])]
    label_month = months.get(str(rr.get('B','')).strip().upper())
    if label_month != r['month_no']:
        shifted.append({'excel_row':r['excel_row'], 'branch':r['branch_code'], 'label_month':label_month, 'parser_month':r['month_no'], 'inventory_date':r['inventory_date']})
    if isinstance(rr.get('G'), (int,float)):
        expected = (datetime(1899,12,30) + timedelta(days=rr['G'])).date().isoformat()
        assert r['inventory_date'] == expected, (r['excel_row'], expected, r['inventory_date'])
        numeric_checks += 1
missing_month = [{'excel_row': int(n), 'branch': r.get('D'), 'company':r.get('E')} for n,r in raw.items() if n != '1' and not r.get('B')]
company_mismatches = sorted({(r['branch_code'], r['company'], d['catalog'][r['branch_code']]['company']) for r in w if r['branch_code'] in d['catalog'] and r['company'] != d['catalog'][r['branch_code']]['company']})
workbook_companies = sorted({r['company'] for r in w})
summary = {
    'cutoff': today, 'scope': '2026 all inventory rows, no area/company/staff/type/status narrowing; local DB only',
    'workbook_sha256': d['workbook']['sha256'], 'workbook_rows':len(w), 'local_rows':len(db),
    'workbook_unique_company_labels':len(workbook_companies), 'workbook_company_labels':workbook_companies,
    'raw_sheet_company_labels_including_monthless':sorted({r['E'] for n,r in raw.items() if n != '1' and r.get('D') and r.get('E')}),
    'workbook_branch_statuses':dict(Counter(r['branch_status'] for r in w)),
    'exact_common_field_matches':exact, 'excel_unmatched_exact_signatures':len(w)-exact, 'local_unmatched_exact_signatures':len(db)-exact,
    'raw_no_month_rows_ignored_by_parser':missing_month, 'parser_changed_month_from_source_label':shifted,
    'independent_excel_numeric_date_checks':numeric_checks,
    'company_label_mismatches_vs_static_catalog':company_mismatches,
    'workbook_raw_counts': {'dated':sum(bool(r['inventory_date']) for r in w), 'passed':sum(bool(r['inventory_date']) and (r['inventory_end_date'] or r['inventory_date']) < today for r in w), 'final':sum(bool(r['closed_report_date']) for r in w), 'initial_submission':'UNAVAILABLE; workbook has no initial submission timestamp/column'},
    'provisional_cadence_excel_parsed_period': aggregate(w, 'excel_parsed'),
    'provisional_cadence_excel_source_month_label': aggregate(w, 'excel_label'),
    'provisional_cadence_local': aggregate(db, 'local'),
    'current_local_cards':{k:v for k,v in d['system']['current_kpis_all_active'].items() if k.startswith('tc_')},
    'screenshot_observed': {'slots':699,'visited':67,'remaining':1,'submitted':2,'final':54,'closed_slots':111,'late_slots':211,'not_scheduled_slots':377},
    'limits':['SNUV group unresolved but row is NOT OPEN and excluded under existing inactive policy; all active workbook rows resolve via static catalog or exact local Charges history, not a hosting-verified master','Company label/ownership conflicts still need review; provisional branch-period figures are not final hosting targets','Scheduled-label vs actual-date period policy remains for review','Workbook absent SM-SW rows are not invented','Initial submissions require system event evidence, cannot equate to closed dates','John confirms screenshot is hosting; hosting data not queried, local DB is a different dataset','No runtime patch/import/migration/browser/deployment or workbook changes'],
}
(work / 'reconciliation-summary.json').write_text(json.dumps(summary, indent=2, ensure_ascii=False)+'\n', encoding='utf-8')
print(json.dumps(summary, indent=2, ensure_ascii=False))
