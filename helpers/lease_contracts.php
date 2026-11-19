<?php
/* V2.717: Lease of Contract, sharing the PERMIT_FILES EFFECTIVE-role boundary. */
function lc_ready($db) {
    return br_ready($db)&&br_extra_ready($db)&&br_checklist_reference()!==null
        &&(bool)@mysqli_query($db,'SELECT id,branch_key,lease_year,fields_json,version FROM lease_contract_records LIMIT 0')
        &&(bool)@mysqli_query($db,'SELECT id,lease_id,document_name,document_year,stored_name FROM lease_contract_attachments LIMIT 0');
}
function lc_fields() {
    return [
        ['key'=>'branchHead','label'=>'Name of branch head','group'=>'Branch contact','input'=>'text','max'=>180],
        ['key'=>'branchHeadPosition','label'=>'Position','group'=>'Branch contact','input'=>'text','max'=>180],
        ['key'=>'branchLandline','label'=>'Landline number','group'=>'Branch contact','input'=>'text','max'=>120],
        ['key'=>'branchMobile','label'=>'Mobile number','group'=>'Branch contact','input'=>'text','max'=>120],
        ['key'=>'branchEmail','label'=>'Email','group'=>'Branch contact','input'=>'text','max'=>255],
        ['key'=>'leaseAddress','label'=>'Lease of contract address','group'=>'Lease of contract','input'=>'textarea','max'=>3000],
        ['key'=>'contactName','label'=>'Contact name','group'=>'Lease of contract','input'=>'text','max'=>180],
        ['key'=>'contactEmail','label'=>'Contact email','group'=>'Lease of contract','input'=>'text','max'=>255],
        ['key'=>'contactNumber','label'=>'Contact number','group'=>'Lease of contract','input'=>'text','max'=>120],
        ['key'=>'designation','label'=>'Designation','group'=>'Lease of contract','input'=>'text','max'=>180],
        ['key'=>'from','label'=>'From','group'=>'Lease of contract','input'=>'date','max'=>180],
        ['key'=>'to','label'=>'To','group'=>'Lease of contract','input'=>'date','max'=>180],
        ['key'=>'status','label'=>'Status','group'=>'Lease of contract','input'=>'text','max'=>180],
    ];
}
function lc_storage_path($name){return dirname(__DIR__).'/private_storage/lease_of_contract/'.$name;}
function lc_attachment(array $row) {
    $ext=strtoupper(pathinfo($row['stored_name'],PATHINFO_EXTENSION));
    $url='lease_of_contract.php?'.http_build_query(['attachment'=>$row['id'],'record'=>$row['lease_id']]);
    return ['id'=>(int)$row['id'],'title'=>$row['document_name'].' '.$row['document_year'],'documentName'=>$row['document_name'],'year'=>(int)$row['document_year'],'description'=>$row['description'],'originalFilename'=>$row['original_filename'],'format'=>$ext,'size'=>(int)$row['file_size'],'createdAt'=>$row['created_at'],'viewable'=>in_array($ext,['PDF','PNG','JPG','JPEG','WEBP'],true),'url'=>$url,'downloadUrl'=>$url.'&download=1'];
}
function lc_data($db) {
    $br=br_data($db);$reference=br_checklist_reference();$ready=lc_ready($db);$records=[];$directory=[];
    foreach($reference['branches']??[] as $key=>$branch)$directory[$key]=$branch['directory']??[];
    if($ready){
        foreach(br_query($db,'SELECT * FROM lease_contract_records ORDER BY lease_year DESC,updated_at DESC,id DESC') as $r)$records[(int)$r['id']]=['id'=>(int)$r['id'],'branchKey'=>$r['branch_key'],'year'=>(int)$r['lease_year'],'fields'=>json_decode($r['fields_json'],true,32,JSON_THROW_ON_ERROR),'version'=>(int)$r['version'],'createdAt'=>$r['created_at'],'updatedAt'=>$r['updated_at'],'attachments'=>[]];
        foreach(br_query($db,'SELECT * FROM lease_contract_attachments ORDER BY created_at DESC,id DESC') as $file)if(isset($records[(int)$file['lease_id']]))$records[(int)$file['lease_id']]['attachments'][]=lc_attachment($file);
    }
    return ['ok'=>true,'schemaReady'=>$ready,'canManage'=>ordesk_can_manage_module('PERMIT_FILES'),'branches'=>$br['branches'],'directory'=>$directory,'records'=>array_values($records),'fields'=>lc_fields(),'uploadRules'=>permit_files_upload_rules(),'csrfToken'=>csrf_token()];
}
function lc_checked_fields(array $input, array $previous) {
    $result=[];
    foreach(lc_fields() as $field){
        $key=$field['key'];$value=br_text($input,$key,$field['max']);
        if($value!==''&&$field['input']==='date'){
            $date=DateTimeImmutable::createFromFormat('!Y-m-d',$value);
            if((!$date||$date->format('Y-m-d')!==$value)&&$value!==(string)($previous[$key]??''))throw new InvalidArgumentException('Use a valid date for '.$field['label'].'.');
        }
        $result[$key]=$value;
    }
    return $result;
}
function lc_prepare_upload(array $input,array $file,$year) {
    // Shared validator, filename handling, maximum size and reference-checklist guard.
    return br_prepare_upload($input,$file,$year);
}
function lc_store_upload($db,$leaseId,$year,array $upload,$actor,&$moved) {
    $folder=lc_storage_path('documents');if(!is_dir($folder)&&!mkdir($folder,0775,true)&&!is_dir($folder))throw new RuntimeException('Lease document folder unavailable.');
    $stored=bin2hex(random_bytes(16)).'.'.$upload['info']['extension'];$path=$folder.'/'.$stored;
    if(!move_uploaded_file($upload['tmp'],$path))throw new RuntimeException('Unable to store document.');$moved=$path;
    br_query($db,'INSERT INTO lease_contract_attachments (lease_id,document_name,document_year,description,original_filename,stored_name,mime_type,file_size,uploaded_by) VALUES (?,?,?,?,?,?,?,?,?)',[$leaseId,$upload['name'],$year,$upload['description'],$upload['original'],$stored,$upload['info']['mime'],(int)$upload['info']['size'],$actor]);
}
function lc_save($db,array $input,array $files,$actor) {
    if(!lc_ready($db))throw new RuntimeException('Lease storage is not installed.');
    $catalog=br_catalog();$branchKey=br_text($input,'branch_key',64,true);$area=br_text($input,'area',180,true);
    if(!isset($catalog['branches'][$branchKey])||$catalog['branches'][$branchKey]['area']!==$area)throw new InvalidArgumentException('Select a branch belonging to the chosen area.');
    $year=br_year($input['year']??'');$id=br_text($input,'record_id',20);if($id!==''&&!ctype_digit($id))throw new InvalidArgumentException('Invalid lease record.');
    $values=br_json_object($input['fields']??'{}');$hasFile=isset($files['document'])&&($files['document']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE;
    $upload=$hasFile?lc_prepare_upload($input,$files['document'],$year):null;$moved=null;mysqli_begin_transaction($db);
    try{
        $old=$id!==''?(br_query($db,'SELECT * FROM lease_contract_records WHERE id=? FOR UPDATE',[(int)$id])[0]??null):null;
        if($id!==''&&(!$old||$old['branch_key']!==$branchKey))throw new InvalidArgumentException('Lease record does not belong to this branch.');
        if($old&&(int)$old['lease_year']!==$year)throw new InvalidArgumentException('Create a new lease record for a different year.');
        if((int)($input['version']??-1)!==(int)($old['version']??0))throw new BranchRecordConflict('Lease record changed. Reload before saving.');
        $previous=$old?json_decode($old['fields_json'],true,32,JSON_THROW_ON_ERROR):(br_checklist_reference()['branches'][$branchKey]['directory']??[]);
        $fields=lc_checked_fields($values,$previous);
        if($old)br_query($db,'UPDATE lease_contract_records SET fields_json=?,version=version+1,updated_by=? WHERE id=?',[json_encode($fields,JSON_THROW_ON_ERROR),$actor,(int)$id]);
        else{br_query($db,'INSERT INTO lease_contract_records (branch_key,lease_year,fields_json,created_by,updated_by) VALUES (?,?,?,?,?)',[$branchKey,$year,json_encode($fields,JSON_THROW_ON_ERROR),$actor,$actor]);$id=(string)mysqli_insert_id($db);}
        br_log($db,$branchKey,null,$old?'Lease updated':'Lease added','Lease of Contract '.$year,$actor);
        if($upload){lc_store_upload($db,(int)$id,$year,$upload,$actor,$moved);br_log($db,$branchKey,null,'Lease file uploaded',$upload['name'].' '.$year,$actor);}
        if(!mysqli_commit($db))throw new RuntimeException('Unable to save lease record.');return (int)$id;
    }catch(Throwable $e){mysqli_rollback($db);if($moved&&is_file($moved))unlink($moved);throw $e;}
}
function lc_upload($db,array $input,array $files,$actor) {
    if(!lc_ready($db))throw new RuntimeException('Lease storage is not installed.');
    $id=br_text($input,'record_id',20,true);if(!ctype_digit($id))throw new InvalidArgumentException('Invalid lease record.');
    $row=br_query($db,'SELECT * FROM lease_contract_records WHERE id=?',[(int)$id])[0]??null;if(!$row)throw new InvalidArgumentException('Lease record not found.');
    $upload=lc_prepare_upload($input,$files['document']??[],(int)$row['lease_year']);$moved=null;mysqli_begin_transaction($db);
    try{br_query($db,'SELECT id FROM lease_contract_records WHERE id=? FOR UPDATE',[(int)$id]);lc_store_upload($db,(int)$id,(int)$row['lease_year'],$upload,$actor,$moved);br_query($db,'UPDATE lease_contract_records SET version=version+1,updated_by=?,updated_at=CURRENT_TIMESTAMP WHERE id=?',[$actor,(int)$id]);br_log($db,$row['branch_key'],null,'Lease file uploaded',$upload['name'].' '.$row['lease_year'],$actor);if(!mysqli_commit($db))throw new RuntimeException('Unable to save file.');return (int)$id;}catch(Throwable $e){mysqli_rollback($db);if($moved&&is_file($moved))unlink($moved);throw $e;}
}
function lc_resolve_attachment($db,$id,$leaseId) {
    if(!is_string($id)||!ctype_digit($id)||!is_string($leaseId)||!ctype_digit($leaseId)||!lc_ready($db))return null;
    $row=br_query($db,'SELECT * FROM lease_contract_attachments WHERE id=? AND lease_id=?',[(int)$id,(int)$leaseId])[0]??null;
    if(!$row||!preg_match('/^[a-f0-9]{32}\.(pdf|jpg|jpeg|png|webp|doc|docx|xls|xlsx)$/D',$row['stored_name']))return null;
    return ['path'=>lc_storage_path('documents/'.$row['stored_name']),'name'=>$row['original_filename'],'mime'=>$row['mime_type'],'viewable'=>in_array(strtolower(pathinfo($row['stored_name'],PATHINFO_EXTENSION)),['pdf','jpg','jpeg','png','webp'],true)];
}
