exec((__import__('pathlib').Path(__file__).parent/'patch.py').read_text().split("write('.work/directory_v2689/.htaccess'")[0])
edit('helpers/personnel_access.php',[("    $join=pacc_table($conn,'audit_personnel_links');",'''    $join=pacc_table($conn,'audit_personnel_links');
    if($join) {
        // A partial upload/migration must not crash authentication or bypass Audit employment checks.
        static $joinReady=[];$key=spl_object_id($conn);
        if(!array_key_exists($key,$joinReady)) {
            $r=mysqli_query($conn,"SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND ((TABLE_NAME='audit_personnel_links' AND COLUMN_NAME IN ('employee_id','user_id','access_epoch')) OR (TABLE_NAME='audit_directory' AND COLUMN_NAME IN ('id','status')))");
            $joinReady[$key]=$r&&mysqli_num_rows($r)===5;
        }
        if(!$joinReady[$key]) {
            $s=mysqli_prepare($conn,'SELECT status,department,NULL employment,NULL linked_employee_id,0 access_epoch FROM users WHERE id=?');
            mysqli_stmt_bind_param($s,'i',$id);mysqli_stmt_execute($s);$state=mysqli_fetch_assoc(mysqli_stmt_get_result($s));mysqli_stmt_close($s);
            if($state&&strtoupper(trim($state['department']))==='AUDIT')$state['status']='INACTIVE';
            return $state;
        }
    }''')])
prior=json.loads((WORK/'changed.json').read_text());(WORK/'changed.json').write_text(json.dumps(sorted(set(prior+changed)),indent=2))
