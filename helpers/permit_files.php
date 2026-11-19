<?php
/* V2.712: uploaded scans only, company-scoped permit/document associations. */
function permit_files_storage_path($name){return dirname(__DIR__).'/private_storage/permit_files/'.$name;}
function permit_files_h($value){return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}
function permit_files_dataset(){static $data;if($data===null){$data=json_decode((string)file_get_contents(permit_files_storage_path('details.json')),true,512,JSON_THROW_ON_ERROR);if(!isset($data['records'],$data['catalog']))throw new RuntimeException('Permit data unavailable.');}return $data;}
function permit_files_area_key(array $record){$area=trim((string)($record['area']??''));return $area!==''?$area:'__UNASSIGNED_AREA__';}
function permit_files_areas(){$areas=[];foreach(permit_files_dataset()['records'] as $record){$key=permit_files_area_key($record);$areas[$key]=['key'=>$key,'name'=>$key==='__UNASSIGNED_AREA__'?'Unassigned area':$key];}uasort($areas,static fn($a,$b)=>strcmp($a['name'],$b['name']));return array_values($areas);}
function permit_files_valid_area($area){if(!is_string($area))return false;foreach(permit_files_areas() as $item)if($item['key']===$area)return true;return false;}
function permit_files_company_key(array $record){$company=trim((string)($record['company']??''));return $company!==''?$company:'__UNASSIGNED__';}
function permit_files_companies(){ $companies=[];foreach(permit_files_dataset()['records'] as $record){$key=permit_files_company_key($record);$companies[$key]=['key'=>$key,'name'=>$key==='__UNASSIGNED__'?'Unassigned company':$key];}uasort($companies,static fn($a,$b)=>strcmp($a['name'],$b['name']));return array_values($companies); }
function permit_files_valid_company($company){if(!is_string($company))return false;foreach(permit_files_companies() as $item)if($item['key']===$company)return true;return false;}
function permit_files_record($id){if(!is_string($id))return null;foreach(permit_files_dataset()['records'] as $record)if($record['id']===$id)return $record;return null;}
function permit_files_scoped_record($id,$company,$area){$record=permit_files_record($id);return $record&&is_string($company)&&is_string($area)&&permit_files_company_key($record)===$company&&permit_files_area_key($record)===$area?$record:null;}
function permit_files_schema_ready($db){return @mysqli_query($db,'SELECT id,permit_type,branch_code,period_label FROM permit_file_permits LIMIT 0')!==false&&@mysqli_query($db,'SELECT id,permit_id,title,document_type,description,original_filename,stored_name,mime_type,file_size,uploaded_by,created_at FROM permit_file_documents LIMIT 0')!==false;}
function permit_files_ini_bytes($value){$value=trim((string)$value);$n=(float)$value;switch(strtolower(substr($value,-1))){case 'g':$n*=1024;case 'm':$n*=1024;case 'k':$n*=1024;}return(int)$n;}
function permit_files_upload_rules(){ $max=ORDESK_UPLOAD_MAX_BYTES;foreach(['upload_max_filesize','post_max_size'] as $setting){$limit=permit_files_ini_bytes(ini_get($setting));if($limit>0)$max=min($max,$limit);}return ['extensions'=>array_keys(ordesk_upload_mime_map()),'maxBytes'=>$max,'maxLabel'=>rtrim(rtrim(number_format($max/1048576,2,'.',''),'0'),'.').' MB','types'=>array_column(permit_files_dataset()['catalog'],'name')]; }
function permit_files_retired_pdf_hashes(){return ['6115b3dff51693cf8fac0de226949c119123232968b96fc434c6fce6404eae9d','541db7a004040d0abfe8890001ec2a7a6f140696cde93b98f1aa01d985013cf5'];}
function permit_files_document_url(array $record,$id,$download=false){return 'permit_files.php?'.http_build_query(['area'=>permit_files_area_key($record),'company'=>permit_files_company_key($record),'permit'=>$record['id'],'document'=>$id]+($download?['download'=>'1']:[]));}
function permit_files_present_document(array $row,array $record){$id='upload-'.$row['id'];$extension=strtolower(pathinfo($row['stored_name'],PATHINFO_EXTENSION));return ['id'=>$id,'title'=>$row['title'],'type'=>$row['document_type'],'description'=>$row['description']??'','format'=>strtoupper($extension),'size'=>(int)$row['file_size'],'createdAt'=>$row['created_at'],'viewable'=>in_array($extension,['pdf','jpg','jpeg','png','webp'],true),'url'=>permit_files_document_url($record,$id),'downloadUrl'=>permit_files_document_url($record,$id,true)];}
function permit_files_scope_documents($db,$area,$company=''){
    $records=[];foreach(permit_files_dataset()['records'] as $record)if(permit_files_area_key($record)===$area&&($company===''||permit_files_company_key($record)===$company))$records[$record['id']]=$record;
    if(!$records||!permit_files_schema_ready($db))return [];
    $ids=array_keys($records);$sql='SELECT id,permit_id,title,document_type,description,mime_type,file_size,created_at,stored_name FROM permit_file_documents WHERE permit_id IN ('.implode(',',array_fill(0,count($ids),'?')).') ORDER BY created_at DESC,id DESC';
    $stmt=mysqli_prepare($db,$sql);if(!$stmt)throw new RuntimeException('Documents unavailable.');$types=str_repeat('s',count($ids));mysqli_stmt_bind_param($stmt,$types,...$ids);mysqli_stmt_execute($stmt);$result=mysqli_stmt_get_result($stmt);$groups=[];
    while($row=mysqli_fetch_assoc($result)){$id=$row['permit_id'];if(!isset($records[$id]))continue;$groups[$id]??=['permitId'=>$id,'documents'=>[]];$groups[$id]['documents'][]=permit_files_present_document($row,$records[$id]);}mysqli_stmt_close($stmt);return array_values($groups);
}
function permit_files_resolve_document($db,array $record,$id){
    if(!is_string($id)||!preg_match('/^upload-([1-9][0-9]*)$/D',$id,$match)||!permit_files_schema_ready($db))return null;
    $documentId=(int)$match[1];$stmt=mysqli_prepare($db,'SELECT stored_name,mime_type,original_filename FROM permit_file_documents WHERE id=? AND permit_id=? LIMIT 1');mysqli_stmt_bind_param($stmt,'is',$documentId,$record['id']);mysqli_stmt_execute($stmt);$row=mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));mysqli_stmt_close($stmt);
    if(!$row||!preg_match('/^[a-f0-9]{32}\.(jpg|jpeg|png|webp|pdf|doc|docx|xls|xlsx)$/D',$row['stored_name']))return null;$extension=strtolower(pathinfo($row['stored_name'],PATHINFO_EXTENSION));return ['path'=>permit_files_storage_path('documents/'.$row['stored_name']),'mime'=>$row['mime_type'],'name'=>$row['original_filename'],'viewable'=>in_array($extension,['pdf','jpg','jpeg','png','webp'],true)];
}
function permit_files_upload($db,array $record,array $input,array $file,$userId) {
    foreach(['title','document_type','description'] as $key)if(isset($input[$key])&&!is_string($input[$key]))throw new InvalidArgumentException('Invalid document details.');
    $title=trim((string)($input['title']??''));$type=(string)($input['document_type']??'');$description=trim((string)($input['description']??''));
    $length=static fn($s)=>function_exists('mb_strlen')?mb_strlen($s,'UTF-8'):strlen($s);
    if($title===''||$length($title)>160||preg_match('/[\x00-\x1f]/',$title))throw new InvalidArgumentException('Enter a document title, up to 160 characters.');
    $rules=permit_files_upload_rules();if(!in_array($type,$rules['types'],true)||$type!==$record['type'])throw new InvalidArgumentException('Document type must match the selected permit title.');
    if($length($description)>1000)throw new InvalidArgumentException('Description must be 1,000 characters or fewer.');
    if(!permit_files_schema_ready($db))throw new RuntimeException('Document storage is not installed yet.');
    if(!isset($file['name'],$file['tmp_name'],$file['size'],$file['error'])||is_array($file['name']))throw new InvalidArgumentException('Choose one file to upload.');
    try{$info=ordesk_validate_uploaded_file($file['tmp_name'],$file['name'],$file['size'],$file['error'],'Document',$rules['maxBytes']);}catch(Exception $e){throw new InvalidArgumentException($e->getMessage());}
    if(!$info)throw new InvalidArgumentException('Choose a file to upload.');
    if(in_array(hash_file('sha256',$file['tmp_name']),permit_files_retired_pdf_hashes(),true))throw new InvalidArgumentException('Upload a scanned permit document, not the reference checklist.');
    $folder=permit_files_storage_path('documents');if(!is_dir($folder)&&!mkdir($folder,0775,true)&&!is_dir($folder))throw new RuntimeException('Document folder unavailable.');
    $stored=bin2hex(random_bytes(16)).'.'.$info['extension'];$path=$folder.'/'.$stored;
    $original=basename(str_replace('\\','/',str_replace(["\r","\n","\0"],' ',(string)$file['name'])));
    if(strlen($original)>255)$original='document.'.$info['extension'];
    $moved=false;mysqli_begin_transaction($db);
    try{
        $stmt=mysqli_prepare($db,'INSERT INTO permit_file_permits (id,permit_type,branch_code,period_label) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE id=VALUES(id)');
        mysqli_stmt_bind_param($stmt,'ssss',$record['id'],$record['type'],$record['branch'],$record['year']);if(!mysqli_stmt_execute($stmt))throw new RuntimeException('Permit association failed.');mysqli_stmt_close($stmt);
        if(!move_uploaded_file($file['tmp_name'],$path))throw new RuntimeException('Unable to store the uploaded document.');$moved=true;
        $stmt=mysqli_prepare($db,'INSERT INTO permit_file_documents (permit_id,title,document_type,description,original_filename,stored_name,mime_type,file_size,uploaded_by) VALUES (?,?,?,?,?,?,?,?,?)');
        mysqli_stmt_bind_param($stmt,'sssssssii',$record['id'],$title,$type,$description,$original,$stored,$info['mime'],$info['size'],$userId);
        if(!mysqli_stmt_execute($stmt))throw new RuntimeException('Unable to save document details.');$id=mysqli_insert_id($db);mysqli_stmt_close($stmt);
        if(!mysqli_commit($db))throw new RuntimeException('Unable to save the document.');return $id;
    }catch(Throwable $e){mysqli_rollback($db);if($moved&&is_file($path))unlink($path);throw $e;}
}