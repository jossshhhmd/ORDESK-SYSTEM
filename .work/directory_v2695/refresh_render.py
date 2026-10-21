from pathlib import Path
source=(Path(__file__).parent/'verify.py').read_text(encoding='utf-8');exec(source[:source.index('results=[];')])
c,csrf=session(9001)
r=request(c,dashurl(duration_metric='tenure',detail_view='all',duration_sort='name'));savehtml('dashboard.html',r[2]);assert '<div class="directory-duration-stats approved-kpi-grid">'in r[2]
r=request(c,dashurl(detail_view='summary'));assert 'directory-duration-summary approved-kpi-panel'in r[2];savehtml('summary.html',r[2])
r=request(c,dashurl(hired_from='2099-01-01'));savehtml('zero.html',r[2])
print('Affected final all-details/summary markup and zero scope rechecked through isolated HTTP.')
