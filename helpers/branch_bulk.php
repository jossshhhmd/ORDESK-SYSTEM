<?php
/* V2.749: match branch code and filename year against saved Date Issued. */
const BR_BULK_NO_CURRENT = 'No existing recorded details found for this branch and category. Check Records before uploading.';
function br_bulk_category_names(){return ['BARANGAY CLEARANCE','MAYORS/BUSINESS PERMIT','SANITARY PERMIT','FIRE SAFETY INSPECTION CERTIFICATE','CERTIFICATE OF REGISTRATION','ENVIRONMENTAL PERMIT','CEDULA','CERTIFICATE OF EXEMPTION','INTEGRATED LGU PERMIT','INSURANCE','CERTIFICATE OF ZONING COMPLIANCE FOR BUSINESS PERMIT','CERTIFICATE OF ANNUAL INSPECTION','CERTIFICATE OF COMPLIANCE','ASK FOR RECEIPT/BIR','CERTIFICATION DELINQUENT','AUTHORITY TO PRINT'];}
function br_bulk_normalize($name){return preg_replace('/[^A-Z0-9]/','',strtoupper((string)$name));}
function br_bulk_select_targets(array $data,$branchKey){
    $branch=null;foreach($data['branches'] as $b)if($b['key']===$branchKey){$branch=$b;break;}
    if(!$branch)throw new InvalidArgumentException('Choose an existing branch.');
    if(!empty($branch['mappingIssue'])||(trim((string)$branch['companyName'])===''&&empty($branch['closed']))||$branch['area']==='__UNASSIGNED_AREA__')throw new BranchRecordConflict(($branch['mappingIssue']??'')?:'Verify this branch mapping before uploading.');
    $current=array_values(array_filter($data['records'],fn($r)=>$r['branchKey']===$branchKey&&($r['period']??'')==='current'&&preg_match('/^[a-f0-9]{64}$/D',$r['key'])&&!empty($r['year'])));
    $categories=[];
    foreach(br_bulk_category_names() as $name){
        $matches=array_values(array_filter($data['templates'],fn($t)=>br_bulk_normalize($t['name'])===br_bulk_normalize($name)));
        $type=count($matches)===1?$matches[0]:null;$target=null;$reason='';
        if(!$type)$reason='This category is missing or ambiguous in the existing reference catalog.';
        else{
            $rows=array_values(array_filter($current,fn($r)=>$r['typeKey']===$type['key']));
            usort($rows,fn($a,$b)=>((int)$b['year']<=>(int)$a['year'])?:strcmp((string)($b['createdAt']??''),(string)($a['createdAt']??'')));
            if(!$rows){$rows=array_values(array_filter($data['records'],fn($r)=>$r['branchKey']===$branchKey&&$r['typeKey']===$type['key']&&($r['period']??'')==='reference'));usort($rows,fn($a,$b)=>((int)$b['year']<=>(int)$a['year'])?:strcmp((string)($b['updatedAt']??''),(string)($a['updatedAt']??'')));}
            if(!$rows)$reason=BR_BULK_NO_CURRENT;
            elseif(count($rows)>1&&$rows[0]['year']===$rows[1]['year']&&($rows[0]['createdAt']??'')===($rows[1]['createdAt']??''))$reason='Multiple Current records match this category. Review Records before uploading.';
            else $target=$rows[0];
        }
        $categories[]=['key'=>$type['key']??null,'name'=>$name,'available'=>$target!==null,'reason'=>$reason,'recordKey'=>$target['key']??null,'year'=>$target['year']??null,'existingFiles'=>$target?count($target['attachments']):0,'period'=>$target['period']??null];
    }
    return ['ok'=>true,'branch'=>['key'=>$branch['key'],'code'=>$branch['code'],'name'=>$branch['name'],'companyName'=>$branch['companyName'],'area'=>$branch['area']],'hasCurrent'=>count($current)>0,'message'=>$current?'':BR_BULK_NO_CURRENT,'categories'=>$categories,'uploadRules'=>$data['uploadRules'],'canManage'=>$data['canManage'],'csrfToken'=>$data['csrfToken']];
}
function br_bulk_context($db,$branchKey,&$dataset=null){
    $data=br_data($db);$dataset=$data;if(!$data['schemaReady']||!$data['periodReady'])throw new RuntimeException('Current-record storage is not installed. Contact the administrator.');
    return br_bulk_select_targets($data,$branchKey);
}

function br_bulk_issued_year(array $record){
    $years=[];
    foreach($record['template']??[] as $field){
        if(!in_array(br_bulk_normalize($field['label']??''),['DATEISSUED','DATEOFISSUE','ISSUEDDATE','ISSUANCEDATE','DATEOFISSUANCE'],true))continue;
        $value=trim((string)($record['fields'][$field['key']]??''));$date=br_expiry_date($value);$year=$date?(int)substr($date,0,4):null;
        // Month/day ordering does not affect the known year; validate either ordering.
        if(!$year&&preg_match('~^([0-9]{1,2})[/-]([0-9]{1,2})[/-]((?:19|20|21)[0-9]{2})$~D',$value,$m)&&(checkdate((int)$m[1],(int)$m[2],(int)$m[3])||checkdate((int)$m[2],(int)$m[1],(int)$m[3])))$year=(int)$m[3];
        if(!$year&&preg_match('/^(?:19|20|21)[0-9]{2}$/D',$value))$year=(int)$value;
        if($year&&$year>=1900&&$year<=2199)$years[$year]=true;
    }
    return count($years)===1?(int)array_key_first($years):null;
}
function br_bulk_filename_year($filename,$code){
    $stem=br_bulk_branch_name(pathinfo(basename(str_replace('\\','/',$filename)),PATHINFO_FILENAME));
    $code=br_bulk_branch_name($code);$suffix=substr($stem,strlen($code));
    preg_match_all('/(?<![A-Z0-9])((?:19|20|21)[0-9]{2})(?![A-Z0-9])/u',$suffix,$matches);$years=array_values(array_unique($matches[1]));
    if(!$years)throw new BranchRecordConflict('Include the document year in the filename to match the saved Date Issued.');
    if(count($years)!==1)throw new BranchRecordConflict('Multiple years found in the filename. Keep only the Date Issued year.');
    return (int)$years[0];
}
function br_bulk_valid_until(array $record){
    foreach($record['template']??[] as $field){if(!in_array(br_bulk_normalize($field['label']??''),['VALIDUNTIL','VALIDTHRU','EXPIRYDATE','EXPIRATIONDATE','DATEOFEXPIRY'],true))continue;$date=br_expiry_date(trim((string)($record['fields'][$field['key']]??'')));if($date)return $date;}
    return null;
}
/* V2.750: branch + category pick the record. A filename year is only a hint; no Date Issued/expiry blocking. */
function br_bulk_filename_target(array $data,$branchKey,$typeKey,$filename){
    $context=br_bulk_select_targets($data,$branchKey);$type=null;foreach($context['categories'] as $category)if($category['key']===$typeKey)$type=$category;
    if(!$type)throw new BranchRecordConflict('Unsupported bulk-upload category.');
    try{$year=br_bulk_filename_year($filename,$context['branch']['code']);}catch(BranchRecordConflict $e){$year=null;}
    $rank=['current'=>0,'upcoming'=>1,'past'=>2,'reference'=>3];
    $rows=array_values(array_filter($data['records'],fn($r)=>$r['branchKey']===$branchKey&&$r['typeKey']===$typeKey&&isset($rank[$r['period']??''])&&(preg_match('/^[a-f0-9]{64}$/D',$r['key'])||(($r['period']??'')==='reference'))));
    if(!$rows)throw new BranchRecordConflict('No record exists yet for this branch and category. Create it in New Entry first, then upload the file.');
    if($year&&($hit=array_values(array_filter($rows,fn($r)=>br_bulk_issued_year($r)===$year))))$rows=$hit;
    usort($rows,fn($a,$b)=>($rank[$a['period']]<=>$rank[$b['period']])?:((int)$b['year']<=>(int)$a['year'])?:strcmp((string)($b['createdAt']??''),(string)($a['createdAt']??'')));
    $record=$rows[0];return array_replace($type,['available'=>true,'reason'=>'','recordKey'=>$record['key'],'year'=>$record['year'],'issuedYear'=>$year?:br_bulk_issued_year($record)?:(int)$record['year'],'existingFiles'=>count($record['attachments']),'period'=>$record['period'],'validUntil'=>br_bulk_valid_until($record),'record'=>$record]);
}

function br_bulk_upload_one($db,array $input,array $files,$actor){
    if(!br_ready($db)||!br_period_ready($db))throw new RuntimeException('Current-record storage is unavailable.');
    $branchKey=br_text($input,'branch_key',64,true);$typeKey=br_text($input,'type_key',80,true);$expected=br_text($input,'record_key',180,true);
    $matchSource=br_text($input,'match_source',16,true);if(!in_array($matchSource,['filename','manual'],true))throw new InvalidArgumentException('Review the filename branch match before uploading.');
    $company=br_text($input,'company_key',180,true);$area=br_text($input,'area',180,true);$request=br_text($input,'request_id',64,true);
    if(!preg_match('/^[a-f0-9-]{16,64}$/D',$request))throw new InvalidArgumentException('Invalid upload request ID.');
    $file=$files['document']??null;if(!is_array($file))throw new InvalidArgumentException('Choose a supporting document.');
    $rawDate=br_text($input,'expires_on',10);$expiry=br_expiry_date($rawDate);if($rawDate!==''&&(!$expiry||$expiry!==$rawDate))throw new InvalidArgumentException('Use a valid YYYY-MM-DD expiration date, or leave it blank.');
    $replaces=br_text($input,'replaces_attachment',80);if(!br_document_metadata_ready($db))br_ensure_document_metadata($db);
    $moved=null;mysqli_begin_transaction($db);
    try{
        // Same branch-first lock used by record creation/editing prevents stale target selection.
        br_query($db,'SELECT branch_key FROM branch_record_profiles WHERE branch_key=? FOR UPDATE',[$branchKey]);
        $dataset=[];$context=br_bulk_context($db,$branchKey,$dataset);$branch=$context['branch'];
        if($branch['companyName']!==$company||$branch['area']!==$area)throw new BranchRecordConflict('The branch mapping changed. Re-select the branch before uploading.');
        if($matchSource==='filename'){$matches=br_bulk_match_filename($file['name']??'',$dataset['branches']);if(count($matches)!==1||$matches[0]['key']!==$branchKey)throw new BranchRecordConflict('Filename branch matching changed. Review this file again.');}
        $context['categories']=[br_bulk_filename_target($dataset,$branchKey,$typeKey,$file['name']??'')];
        $native=(bool)preg_match('/^[a-f0-9]{64}$/D',$expected);$source=null;
        foreach($dataset['records'] as $candidate)if($candidate['key']===$expected)$source=$candidate;
        if(!$source||$source['branchKey']!==$branchKey||$source['typeKey']!==$typeKey)throw new InvalidArgumentException('The selected category does not belong to this branch record.');
        $record=$native?(br_query($db,'SELECT * FROM branch_record_records WHERE record_key=? FOR UPDATE',[$expected])[0]??null):null;
        if($native&&!$record)throw new BranchRecordConflict('The existing record is no longer available.');
        $year=$source['year']?:$context['categories'][0]['issuedYear'];
        $owner=$native?null:br_reference_attachment_owner($expected);
        if(!$native){
            if(!permit_files_schema_ready($db))throw new RuntimeException('Document attachment storage is unavailable.');
            if(($source['period']??'')!=='reference')throw new BranchRecordConflict(BR_BULK_NO_CURRENT);
            // Existing individual-upload architecture: this row owns files, not encoded details.
            $categoryName='';foreach($dataset['templates'] as $t)if($t['key']===$typeKey)$categoryName=$t['name'];
            br_query($db,'INSERT INTO permit_file_permits (id,permit_type,branch_code,period_label) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE id=VALUES(id)',[$owner,$categoryName,$branch['code'],(string)($source['year']??'')]);
            br_query($db,'SELECT id FROM permit_file_permits WHERE id=? FOR UPDATE',[$owner]);
        }
        $type=null;foreach($context['categories'] as $category)if($category['key']===$typeKey){$type=$category;break;}
        if(!$type)throw new InvalidArgumentException('Unsupported bulk-upload category.');
        $title=is_string($file['name']??null)?basename(str_replace('\\','/',$file['name'])):$type['name'];$title=trim(preg_replace('/[\x00-\x1f]/',' ',$title));if(preg_match('/^.{0,160}/us',$title,$titleMatch))$title=$titleMatch[0];else $title=$type['name'];if($title==='')$title=$type['name'];
        $prepared=br_prepare_upload(['document_name'=>$title,'description'=>'','attachment_year'=>(string)$year],$file,$year);
        $hash=hash('sha256',hash_file('sha256',$prepared['tmp'])."\0".($expiry??'')."\0".$replaces);$prefix='Bulk upload '.$request.' ';
        $receipts=br_query($db,"SELECT detail FROM branch_record_history WHERE action='Bulk file uploaded' AND actor_id=? AND detail LIKE ? FOR UPDATE",[$actor,$prefix.'%']);
        if($receipts){
            $parts=explode(' ',substr($receipts[0]['detail'],strlen($prefix)));
            if(count($parts)!==3||$parts[0]!==($native?$expected:hash('sha256',$expected))||!hash_equals($parts[2],$hash))throw new BranchRecordConflict('This upload request ID was already used for another file.');
            $attached=$native?br_query($db,'SELECT id,stored_name FROM branch_record_attachments WHERE id=? AND record_key=? FOR UPDATE',[(int)$parts[1],$expected])[0]??null:br_query($db,'SELECT id,stored_name FROM permit_file_documents WHERE id=? AND permit_id=? FOR UPDATE',[(int)substr($parts[1],4),$owner])[0]??null;
            if(!$attached||br_document_deleted($db,$attached['stored_name']))throw new BranchRecordConflict('This file was previously uploaded and removed. Select the file again for a new upload.');
            mysqli_commit($db);return ['ok'=>true,'key'=>$expected,'attachmentId'=>($native?'':'ref-').$attached['id'],'requestId'=>$request,'alreadyUploaded'=>true];
        }
        if(!$type['available'])throw new BranchRecordConflict($type['reason']?:BR_BULK_NO_CURRENT);
        if($type['recordKey']!==$expected)throw new BranchRecordConflict('The Date Issued record match changed. Select the file again before uploading.');
        if(br_query($db,"SELECT id FROM branch_record_history WHERE action='Record deleted' AND detail=? FOR UPDATE",['Deleted record: '.$expected]))throw new BranchRecordConflict('The Current record was deleted. Re-select the branch.');
        $oldDocument=null;if($replaces!==''){
            foreach($dataset['records'] as $oldRecord)if($oldRecord['branchKey']===$branchKey&&$oldRecord['typeKey']===$typeKey&&$oldRecord['period']!=='upcoming')foreach($oldRecord['attachments'] as $a)if($a['id']===$replaces)$oldDocument=$a;
            $today=(new DateTimeImmutable('today',new DateTimeZone('Asia/Manila')))->format('Y-m-d');
            if(!$oldDocument||$oldDocument['superseded'])throw new BranchRecordConflict('The selected renewal target is no longer active. Review this file again.');
            if(!$expiry||$expiry<=$today||($oldDocument['expiresOn']&&$expiry<=$oldDocument['expiresOn']))throw new InvalidArgumentException('A confirmed renewal must have a future expiration later than the previous document.');
        }
        if($native)br_store_upload($db,$expected,$year,$prepared,$actor,$moved);
        else{
            $folder=permit_files_storage_path('documents');if(!is_dir($folder)&&!mkdir($folder,0775,true)&&!is_dir($folder))throw new RuntimeException('Document folder unavailable.');
            $stored=bin2hex(random_bytes(16)).'.'.$prepared['info']['extension'];$path=$folder.'/'.$stored;
            if(!move_uploaded_file($prepared['tmp'],$path))throw new RuntimeException('Unable to store document.');$moved=$path;
            br_query($db,'INSERT INTO permit_file_documents (permit_id,title,document_type,description,original_filename,stored_name,mime_type,file_size,uploaded_by) VALUES (?,?,?,?,?,?,?,?,?)',[$owner,$prepared['name'],$type['name'],$prepared['description'],$prepared['original'],$stored,$prepared['info']['mime'],(int)$prepared['info']['size'],$actor]);
        }
        $attachment=($native?'':'ref-').mysqli_insert_id($db);$stored=basename($moved);
        br_query($db,'INSERT INTO permit_document_metadata (stored_name,expiry_override,expires_on,updated_by,version) VALUES (?,?,?,?,1)',[$stored,(!$native&&$rawDate==='')?0:1,$expiry,$actor]);
        if($oldDocument){
            br_query($db,'INSERT IGNORE INTO permit_document_metadata (stored_name,updated_by) VALUES (?,?)',[$oldDocument['storedName'],$actor]);$oldMeta=br_query($db,'SELECT * FROM permit_document_metadata WHERE stored_name=? FOR UPDATE',[$oldDocument['storedName']])[0];if((int)$oldMeta['version']!==(int)$oldDocument['documentVersion'])throw new BranchRecordConflict('The renewal target changed. Review before uploading.');
            br_query($db,'UPDATE permit_document_metadata SET expiry_override=1,expires_on=?,superseded_by=?,version=version+1,updated_by=? WHERE stored_name=?',[$oldDocument['expiresOn'],$stored,$actor,$oldDocument['storedName']]);
            br_log($db,$branchKey,$native?$expected:null,'Document renewal confirmed',json_encode(['previous'=>$oldDocument['storedName'],'renewal'=>$stored],JSON_THROW_ON_ERROR),$actor);
        }
        if($native)br_query($db,'UPDATE branch_record_records SET updated_at=CURRENT_TIMESTAMP,updated_by=?,version=version+1 WHERE record_key=?',[$actor,$expected]);
        br_log($db,$branchKey,$native?$expected:null,'Bulk file uploaded',$prefix.($native?$expected:hash('sha256',$expected)).' '.$attachment.' '.$hash,$actor);
        if(!mysqli_commit($db))throw new RuntimeException('Unable to commit document upload.');
        return ['ok'=>true,'key'=>$expected,'attachmentId'=>$attachment,'requestId'=>$request,'alreadyUploaded'=>false];
    }catch(Throwable $e){mysqli_rollback($db);if($moved&&is_file($moved))unlink($moved);throw $e;}
}

function br_bulk_branch_name($name){$name=function_exists('mb_strtoupper')?mb_strtoupper(trim((string)$name),'UTF-8'):strtoupper(trim((string)$name));return preg_replace('/[\s_\-\x{2010}-\x{2015}]+/u',' ',$name);}
function br_bulk_match_filename($filename,array $branches){
    $stem=pathinfo(basename(str_replace('\\','/',$filename)),PATHINFO_FILENAME);
    $name=br_bulk_branch_name($stem);
    // Only the leading exact branch code identifies the branch; ignore all suffix metadata.
    return array_values(array_filter($branches,function($branch)use($name){
        $code=br_bulk_branch_name($branch['code']??'');
        return $code!==''&&preg_match('/^'.preg_quote($code,'/').'(?=$|[^\p{L}\p{N}])/u',$name)===1;
    }));
}
/* V2.751 Phase 2A: read the text layer of a PDF with Ghostscript (already on the live server). Scanned PDFs return '' (no OCR). */
function br_bulk_pdf_text($path){
    $fh=@fopen($path,'rb');$head=$fh?fread($fh,5):'';if($fh)fclose($fh);if($head!=='%PDF-')return '';
    if(!function_exists('shell_exec')||in_array('shell_exec',array_map('trim',explode(',',(string)ini_get('disable_functions'))),true))return '';
    $win=PHP_OS_FAMILY==='Windows';
    $out=@shell_exec(($win?'gswin64c':'timeout 15 gs').' -q -dNOPAUSE -dBATCH -dSAFER -sDEVICE=txtwrite -dFirstPage=1 -dLastPage=2 -sOutputFile=- '.escapeshellarg($path).($win?' 2>NUL':' 2>/dev/null'));
    return substr((string)$out,0,200000);
}
/* shortcut: name-word overlap, rare words weigh more (1/branches sharing the word). Needs >=75% of the name AND a distinctive word, and a clear winner; otherwise null so the user picks. Upgrade to address/company matching if misses are common. */
function br_bulk_match_text($text,array $branches){
    $split=fn($s)=>array_values(array_unique(preg_split('/[^A-Z0-9]+/',strtoupper((string)$s),-1,PREG_SPLIT_NO_EMPTY)));
    $words=array_flip($split($text));$names=[];$df=[];
    foreach($branches as $b){$t=array_values(array_filter($split($b['name']??''),fn($w)=>strlen($w)>=2));if(count($t)<2)continue;$names[]=[$b['key'],$t];foreach($t as $w)$df[$w]=($df[$w]??0)+1;}
    $hits=[];
    foreach($names as [$key,$t]){$total=$hit=0;foreach($t as $w){$wt=1/$df[$w];$total+=$wt;if(isset($words[$w]))$hit+=$wt;}if($hit>=1&&$hit/$total>=0.75)$hits[]=[$hit,$key];}
    rsort($hits);
    return $hits&&(!isset($hits[1])||$hits[0][0]>=1.5*$hits[1][0])?$hits[0][1]:null;
}
function br_bulk_read($db,array $files){
    $f=$files['document']??null;
    if(!is_array($f)||($f['error']??1)!==UPLOAD_ERR_OK||!is_uploaded_file($f['tmp_name']??'')||(int)($f['size']??0)>15*1024*1024)return ['ok'=>true,'branch_key'=>null];
    $text=br_bulk_pdf_text($f['tmp_name']);if(trim($text)==='')return ['ok'=>true,'branch_key'=>null];
    return ['ok'=>true,'branch_key'=>br_bulk_match_text($text,br_data($db)['branches'])];
}
function br_bulk_preview($db,array $input){
    $typeKey=br_text($input,'type_key',80,true);$rows=br_json_object($input['rows']??'[]');if(count($rows)>500)throw new InvalidArgumentException('Review up to 500 files in one batch.');$data=br_data($db);$supported=[];foreach(br_bulk_category_names() as $name)$supported[br_bulk_normalize($name)]=true;$type=null;foreach($data['templates'] as $t)if($t['key']===$typeKey&&isset($supported[br_bulk_normalize($t['name'])])){$type=$t;break;}if(!$type)throw new InvalidArgumentException('Select a supported document category.');$result=[];
    foreach($rows as $row){if(!is_array($row))throw new InvalidArgumentException('Invalid preview row.');$id=br_text($row,'id',64,true);$filename=br_text($row,'filename',255,true);$size=(int)($row['size']??0);$manual=br_text($row,'branch_key',64);$matches=$manual?array_values(array_filter($data['branches'],fn($b)=>$b['key']===$manual)):br_bulk_match_filename($filename,$data['branches']);
        $item=['id'=>$id,'filename'=>$filename,'status'=>count($matches)>1?'Multiple Branch Matches':'Branch Not Found','branch'=>null,'recordKey'=>null,'year'=>null,'matchSource'=>$manual?'manual':'filename','renewalOptions'=>[]];
        if(count($matches)===1){$b=$matches[0];$item['branch']=['key'=>$b['key'],'code'=>$b['code'],'name'=>$b['name'],'companyName'=>$b['companyName'],'area'=>$b['area']];try{$category=br_bulk_filename_target($data,$b['key'],$typeKey,$filename);if($category&&$category['available']){$item['status']='Ready';$item['recordKey']=$category['recordKey'];$item['year']=$category['year'];$item['expired']=$category['validUntil']&&$category['validUntil']<(new DateTimeImmutable('today',new DateTimeZone('Asia/Manila')))->format('Y-m-d');foreach($category['record']['attachments'] as $a)if($size>0&&$a['originalFilename']===$filename&&(int)$a['size']===$size){$item['status']='Duplicate File';$item['reason']='This exact file is already attached to the matching record.';}foreach($data['records'] as $r)if($r['branchKey']===$b['key']&&$r['typeKey']===$typeKey&&$r['period']!=='upcoming')foreach($r['attachments'] as $a)if(!$a['superseded'])$item['renewalOptions'][]=['id'=>$a['id'],'name'=>$a['originalFilename'],'expiry'=>$a['expiresOn'],'year'=>$r['year']];}else{$item['status']='No Existing Details';$item['reason']=$category['reason']??BR_BULK_NO_CURRENT;}}catch(BranchRecordConflict $e){$item['status']='Record Match Required';$item['reason']=$e->getMessage();}}
        $result[]=$item;
    }
    return ['ok'=>true,'rows'=>$result];
}
