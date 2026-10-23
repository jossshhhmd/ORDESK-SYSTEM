from pathlib import Path
root=Path(__file__).resolve().parents[2]
def edit(path, callback):
    p=root/path
    s=p.read_text(encoding='utf-8-sig')
    p.write_text(callback(s),encoding='utf-8',newline='\n')
def helper(s):
    s=s.replace("require_once __DIR__ . '/audit_directory_context.php';", "require_once __DIR__ . '/audit_directory_context.php';\nrequire_once __DIR__ . '/audit_directory_analytics.php';")
    s=s.replace("'transfer_date' => 'Transfer Date',", "'transfer_date' => 'Transfer Date',\n            'awol_date' => 'AWOL Date',\n            'termination_date' => 'Termination Date',")
    s=s.replace("'TRANSFER DATE' => 'transfer_date',", "'TRANSFER DATE' => 'transfer_date',\n            'AWOL DATE' => 'awol_date',\n            'TERMINATION DATE' => 'termination_date',")
    s=s.replace("'transfer_date' => 'Transfer Date']", "'transfer_date' => 'Transfer Date', 'awol_date' => 'AWOL Date', 'termination_date' => 'Termination Date']")
    s=s.replace("'resignation_date', 'transfer_date', 'position'", "'resignation_date', 'transfer_date', 'awol_date', 'termination_date', 'position'")
    s=s.replace("['resignation_date','transfer_date']", "['resignation_date','transfer_date','awol_date','termination_date']")
    s=s.replace("['ACTIVE', 'RESIGN', 'AWOL', 'TRANSFER']", "['ACTIVE', 'RESIGN', 'AWOL', 'TRANSFER', 'TERMINATED']")
    s=s.replace('Choose ACTIVE, RESIGN, AWOL or TRANSFER', 'Choose ACTIVE, RESIGN, AWOL, TERMINATED or TRANSFER')
    s=s.replace("aper_query($conn,'UPDATE audit_directory SET position=? WHERE id=?',[$d['position'],$id]);", "aper_query($conn,'UPDATE audit_directory SET position=?,awol_date=?,termination_date=? WHERE id=?',[$d['position'],$d['awol_date']??null,$d['termination_date']??null,$id]);")
    # adir_status parses import aliases; terminated is exactly ten characters in the existing VARCHAR(10).
    s=s.replace("if ($text === 'AWOL')", "if (in_array($text, ['TERMINATED', 'TERMINATE', 'TERMINATION'], true)) return ['TERMINATED', '', null];\n        if ($text === 'AWOL')") if "if ($text === 'AWOL')" in s else s
    return s
edit(Path('helpers/audit_directory.php'),helper)
def context(s):
    s=s.replace("['resignation_date'=>'Resignation Date','transfer_date'=>'Transfer Date']", "['resignation_date'=>'Resignation Date','transfer_date'=>'Transfer Date','awol_date'=>'AWOL Date','termination_date'=>'Termination Date']")
    s=s.replace("['ACTIVE','RESIGN','AWOL','TRANSFER','ALL']", "['ACTIVE','RESIGN','AWOL','TERMINATED','TRANSFER','ALL']")
    # View is part of server list context so Edit/Save, pagination and CSV preserve the user's choice.
    s=s.replace("'sort'=>'code_asc'];", "'sort'=>'code_asc','layout'=>'grid'];",1)
    s=s.replace("$f['q']=mb_substr", "if(!in_array($f['layout'],['grid','table'],true))$f['layout']='grid';\n    $f['q']=mb_substr",1)
    s=s.replace("return []; // No approved AWOL event date.", "if(in_array($r['status'],['AWOL','TERMINATED'],true))return ['Service Duration'=>adir_elapsed($h,$r[adir_end_field($r['status'])]??null,$today)];\n    return [];")
    return s
edit(Path('helpers/audit_directory_context.php'),context)
