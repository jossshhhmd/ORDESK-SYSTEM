from pathlib import Path

def replace(path, old, new):
    p = Path(path)
    b = p.read_bytes()
    text = b.decode('utf-8')
    nl = '\r\n' if '\r\n' in text else '\n'
    text = text.replace('\r\n', '\n')
    if text.count(old) != 1:
        raise RuntimeError(path)
    p.write_bytes(text.replace(old, new, 1).replace('\n', nl).encode('utf-8'))

replace('audit_calendar.php', "    $calPayload['hoRetry'] = $_SESSION['acal_ho_retry'] ?? null;", "    $calPayload['hoError'] = !empty($_GET['ho']) ? $error : '';\n    $calPayload['hoRetry'] = $_SESSION['acal_ho_retry'] ?? null;")
replace('assets/audit_calendar.js', "+ '<div class=\"fsec\"><div class=\"fld\"><label for=\"hoDate\">Date</label>", "+ (data.hoError && retry ? '<p class=\"note\" role=\"alert\">' + esc(data.hoError) + '</p>' : '')\n+ '<div class=\"fsec\"><div class=\"fld\"><label for=\"hoDate\">Date</label>")
