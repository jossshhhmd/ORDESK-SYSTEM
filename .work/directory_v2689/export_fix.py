exec((__import__('pathlib').Path(__file__).parent/'patch.py').read_text().split("write('.work/directory_v2689/.htaccess'")[0])
edit('helpers/dashboard_report_export.php',[("~<div\\b([^>]*(?:class=\"adjustment-dashboard\"|class=\"dashboard-content\")[^>]*)>~", "~<div\\b([^>]*\\bclass=\"[^\"]*\\b(?:adjustment-dashboard|dashboard-content)\\b[^\"]*\"[^>]*)>~")])
prior=json.loads((WORK/'changed.json').read_text());(WORK/'changed.json').write_text(json.dumps(sorted(set(prior+changed)),indent=2))
