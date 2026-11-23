<?php
/* V2.716: Branch Records. All entrypoints must apply the PERMIT_FILES EFFECTIVE-role gate. */
require_once __DIR__.'/checklist_reference.php';require_once __DIR__.'/document_expiry.php';
class BranchRecordConflict extends RuntimeException {}

function br_query($db, $sql, array $values = []) {
    $stmt = mysqli_prepare($db, $sql);
    if (!$stmt) throw new RuntimeException('Branch Records query could not be prepared.');
    if ($values) {
        $types = ''; foreach ($values as $v) $types .= is_int($v) ? 'i' : 's';
        mysqli_stmt_bind_param($stmt, $types, ...$values);
    }
    if (!mysqli_stmt_execute($stmt)) { mysqli_stmt_close($stmt); throw new RuntimeException('Branch Records query failed.'); }
    $result = mysqli_stmt_get_result($stmt);
    $rows = $result ? mysqli_fetch_all($result, MYSQLI_ASSOC) : [];
    mysqli_stmt_close($stmt); return $rows;
}
function br_ready($db) {
    foreach (['branch_record_profiles','branch_record_templates','branch_record_records','branch_record_attachments','branch_record_legacy_links','branch_record_history'] as $table) {
        if (!@mysqli_query($db, 'SELECT 1 FROM '.$table.' LIMIT 0')) return false;
    }
    return true;
}
function br_period_ready($db) {
    if (!br_ready($db)) return false;
    $columns = @mysqli_query($db, "SHOW COLUMNS FROM branch_record_records LIKE 'record_period'");
    $snapshots = @mysqli_query($db, "SHOW COLUMNS FROM branch_record_records LIKE 'branch_snapshot_json'");
    $sources = @mysqli_query($db, "SHOW COLUMNS FROM branch_record_records LIKE 'source_record_key'");
    if (!$columns || !$snapshots || !$sources || mysqli_num_rows($columns) !== 1 || mysqli_num_rows($snapshots) !== 1 || mysqli_num_rows($sources) !== 1) return false;
    $index = @mysqli_query($db, "SHOW INDEX FROM branch_record_records WHERE Key_name='uq_branch_record_year'");
    return $index && mysqli_num_rows($index) === 0;
}
function br_text($input, $key, $max, $required = false) {
    $value = $input[$key] ?? '';
    if (!is_string($value)) throw new InvalidArgumentException('Invalid '.$key.'.');
    $value = trim($value);
    $length = function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    if (($required && $value === '') || $length > $max || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f]/', $value)) throw new InvalidArgumentException('Check '.$key.' (maximum '.$max.' characters).');
    return $value;
}
function br_json_object($value) {
    if (!is_string($value)) throw new InvalidArgumentException('Invalid form fields.');
    try { $result = json_decode($value, true, 32, JSON_THROW_ON_ERROR); } catch (Throwable $e) { throw new InvalidArgumentException('Invalid form fields.'); }
    if (!is_array($result)) throw new InvalidArgumentException('Invalid form fields.');
    return $result;
}
function br_year($value) {
    if ((!is_string($value) && !is_int($value)) || !preg_match('/^\d{4}$/D', (string)$value) || (int)$value < 1900 || (int)$value > 2199) throw new InvalidArgumentException('Enter a year from 1900 to 2199.');
    return (int)$value;
}
function br_type_key($name) { return 'type-'.substr(hash('sha256', $name), 0, 32); }
function br_branch_key($area, $code) { return hash('sha256', $area."\0".$code); }
/** Read the exact branch directory printed on pages 1-2 of the supplied PDF. */
function br_verified_branch_directory() {
    static $loaded=false, $rows=[];
    if ($loaded) return $rows;
    $loaded=true;
    $path=dirname(__DIR__).'/private_storage/permit_files/branch_directory_verified.json';
    if (!is_file($path)) return $rows; // Existing module remains usable if deployment is incomplete.
    $raw=json_decode((string)file_get_contents($path),true,32,JSON_THROW_ON_ERROR);
    if (($raw['schema']??null)!==1 || !is_array($raw['rows']??null)) throw new RuntimeException('Verified branch directory is invalid.');
    foreach ($raw['rows'] as $r) {
        if (!is_array($r) || !is_string($r['area']??null) || !is_string($r['code']??null) || !is_string($r['name']??null) || !is_string($r['companyName']??null)) throw new RuntimeException('Verified branch directory has an invalid row.');
    }
    $rows=$raw['rows'];return $rows;
}
function br_branch_token($value) { return strtoupper(trim(preg_replace('/\s+/u',' ',(string)$value))); }
/** Resolve the association identically for the dropdown and for a locked profile on save. */
function br_branch_association(array $branch, array $profile = []) {
    $storedArea = trim((string)($profile['area'] ?? ''));
    $storedCompany = trim((string)($profile['company_name'] ?? ''));
    $verifiedCompany = trim((string)($branch['verifiedCompanyName'] ?? ''));
    $company = $verifiedCompany ?: ($storedCompany ?: trim((string)$branch['companyName']));
    $issue = '';
    if ($branch['area'] === '__UNASSIGNED_AREA__' || trim($branch['area']) === '') {
        $issue = 'This branch has no verified area.';
    } elseif ($storedArea !== '' && br_branch_token($storedArea) !== br_branch_token($branch['area'])) {
        $issue = 'The saved area differs from the branch directory.';
    } elseif ($verifiedCompany !== '' && $storedCompany !== '' && br_branch_token($verifiedCompany) !== br_branch_token($storedCompany)) {
        $issue = 'The saved legal company differs from the verified PDF.';
    } elseif (($company === '' || $company === '__UNASSIGNED__') && empty($branch['closed'])) { // closed branches keep a blank company; they must still accept papers
        $issue = 'This branch has no verified legal company.';
    }
    return ['companyName'=>$company, 'mappingIssue'=>$issue];
}
/** Join against immutable legacy branch keys; never change stored record identities. */
function br_map_verified_branches(array $branches) {
    $byCode=[];
    foreach ($branches as $key=>$b) $byCode[br_branch_token($b['area'])."\0".br_branch_token($b['code'])][]=$key;
    $visited=[];
    foreach (br_verified_branch_directory() as $pdfOrder=>$row) {
        $lookup=br_branch_token($row['area'])."\0".br_branch_token($row['code']);
        $candidates=$byCode[$lookup]??[];
        if (!$candidates && $row['area']==='SOUTH (M)' && $row['code']==='PTX2') {
            // The imported catalog uses PITX2; the PDF says PTX2. Same full name,
            // company and area must match before linking to the legacy ID.
            $alias=$byCode[br_branch_token($row['area'])."\0".'PITX2']??[];
            if (count($alias)===1) {
                $legacy=$branches[$alias[0]];
                if (br_branch_token($legacy['name'])===br_branch_token($row['name']) && br_branch_token($legacy['companyName'])===br_branch_token($row['companyName'])) $candidates=$alias;
            }
        }
        if (count($candidates)>1) throw new RuntimeException('Ambiguous branch identity in the verified directory.');
        if ($candidates) $key=$candidates[0];
        else {
            // NOM2 is the only branch absent from the imported catalog. If any
            // other identity fails to match, stop instead of duplicating it.
            if ($row['area']!=='MM3' || $row['code']!=='NOM2') throw new RuntimeException('An existing branch could not be safely matched to the PDF directory.');
            $key=br_branch_key($row['area'],$row['code']);
            if (isset($branches[$key])) throw new RuntimeException('Branch key collision.');
            $branches[$key]=['key'=>$key,'area'=>$row['area'],'code'=>$row['code'],'name'=>$row['name']?:$row['code'],'companyName'=>$row['companyName'],'address'=>'','version'=>0,'sources'=>[]];
        }
        if (isset($visited[$key])) throw new RuntimeException('Verified PDF maps multiple rows to one branch record.');
        $visited[$key]=true;
        $b=&$branches[$key];
        $b['pdfOrder']=$pdfOrder;
        $b['verifiedCode']=$row['code'];$b['verifiedName']=$row['name'];$b['verifiedCompanyName']=$row['companyName'];
        $b['closed']=!empty($row['closed']);
        // Only labels and company context are canonicalized. Do not alter the key,
        // saved profile row, existing attachments, or permit record associations.
        $b['code']=$row['code'];$b['name']=$row['name']!==''?$row['name']:$row['code'];
        if ($row['companyName']!=='') $b['companyName']=$row['companyName'];
        unset($b);
    }
    return $branches;
}
function br_shared($label) {
    $label = strtoupper(trim(preg_replace('/\s+/', ' ', $label)));
    return ['COMPANY NAME'=>'companyName','ADDRESS'=>'address','BUSINESS ADDRESS'=>'address','BRANCH NAME'=>'name'][$label] ?? '';
}
function br_date_field($label) { return (bool)preg_match('/\bDATE\b|^(?:VALID|VALD)\s+(?:UNTIL|ISSUED)$/i',trim($label)); }
function br_merge_fields(array $saved, array $latest) {
    $map=[];foreach($saved as $field)$map[$field['key']]=$field;
    $result=[];
    foreach($latest as $field){
        $existing=$map[$field['key']]??null;
        if($existing){
            // Retain saved field settings, while distinguishing the current SQM column in the latest checklist.
            if($field['label']==='AREA (SQM) CURRENT'&&($existing['label']??'')==='AREA (SQM)')$existing['label']=$field['label'];
            $result[]=$existing;unset($map[$field['key']]);
        }else $result[]=$field;
    }
    return array_merge($result,array_values($map));
}
function br_catalog() {
    $branches = []; $templates = [];
    foreach (permit_files_dataset()['catalog'] as $type) {
        $key = br_type_key($type['name']); $fields = [];
        foreach ($type['fields'] as $field) $fields[] = ['key'=>$field['key'],'label'=>$field['label'],'group'=>'Document details','input'=>br_date_field($field['label'])?'date':'text','required'=>false,'shared'=>br_shared($field['label'])];
        $templates[$key] = ['key'=>$key,'name'=>$type['name'],'fields'=>$fields,'version'=>0];
    }
    foreach (permit_files_dataset()['records'] as $r) {
        $area = permit_files_area_key($r); $key = br_branch_key($area, (string)$r['branch']);
        if (!isset($branches[$key])) $branches[$key] = ['key'=>$key,'area'=>$area,'code'=>(string)$r['branch'],'name'=>(string)($r['name']??$r['branch']),'companyName'=>trim((string)($r['company']??'')),'address'=>(string)($r['address']??''),'version'=>0,'sources'=>[]];
        if ($branches[$key]['address'] === '' && !empty($r['address'])) $branches[$key]['address'] = (string)$r['address'];
        $branches[$key]['sources'][br_type_key($r['type'])] = ['id'=>$r['id'],'year'=>preg_match('/^\d{4}$/D',(string)$r['year'])?(int)$r['year']:null,'fields'=>$r['details']??[]];
    }
    $branches=br_map_verified_branches($branches);
    $reference=br_checklist_reference();
    if($reference){
        foreach($reference['catalog'] as $type){
            $key=br_type_key($type['name']);$fields=[];
            foreach($type['fields'] as $field)$fields[]=['key'=>$field['key'],'label'=>$field['label'],'group'=>!empty($field['previousOnly'])?'Previous record fields':'Document details','input'=>br_date_field($field['label'])?'date':'text','required'=>false,'shared'=>br_shared($field['label'])];
            $templates[$key]=['key'=>$key,'name'=>$type['name'],'fields'=>$fields,'version'=>0];
        }
        foreach($branches as $key=>&$b){
            $ref=$reference['branches'][$key]??null;$b['checklist']=br_reference_defaults($ref);$b['referenceArea']=(string)($ref['sourceArea']??'');
            // Keep the saved Permit Files branch name/company/address as the canonical shared profile.
            foreach(($ref['latest']??[]) as $name=>$record){$typeKey=br_type_key($name);if(!isset($b['sources'][$typeKey]))$b['sources'][$typeKey]=['id'=>'','year'=>$record['year'],'fields'=>$record['fields']];}
        }unset($b);
    }else foreach($branches as &$b){$b['checklist']=br_reference_defaults(null);$b['referenceArea']='';}unset($b);
    return ['branches'=>$branches,'templates'=>$templates];
}
/**
 * Source-verified fields from the uploaded #1 PERMIT CHECKLIST - PERMIT DETAILS.pdf.
 * The existing permit_files/details.json keys and labels were checked against its
 * 15 printed permit sections (102 column headings). No document-file types are
 * inferred here: those require the separate Excel reference workbook.
 *
 * These are independent permit-record inputs, not writes to the branch profile.
 */
function br_pdf_checklist_fields() {
    $templates = [];
    foreach (permit_files_dataset()['catalog'] as $type) {
        $fields = [];
        foreach ($type['fields'] as $field) {
            $fields[] = [
                'key'=>$field['key'],
                'label'=>$field['label'],
                'group'=>'Document details',
                'input'=>br_date_field($field['label'])?'date':'text',
                'required'=>false,
                'shared'=>''
            ];
        }
        $templates[br_type_key($type['name'])] = $fields;
    }
    return $templates;
}
function br_log($db, $branch, $record, $action, $detail, $actor) {
    $name = trim((string)($_SESSION['full_name']??'')); if ($name==='') $name = 'User #'.$actor;
    $name = function_exists('mb_substr') ? mb_substr($name,0,180,'UTF-8') : substr($name,0,180);
    br_query($db,'INSERT INTO branch_record_history (branch_key,record_key,action,detail,actor_id,actor_name) VALUES (?,?,?,?,?,?)',[$branch,$record,$action,$detail,$actor,$name]);
}
function br_attachment(array $row, $legacy = false, $legacyRecord = null) {
    $ext = strtoupper(pathinfo($row['stored_name'], PATHINFO_EXTENSION));
    if ($legacy) $url = permit_files_document_url($legacyRecord,'upload-'.$row['id']);
    else $url = 'permit_files.php?'.http_build_query(['attachment'=>$row['id'],'record'=>$row['record_key']]);
    $year = $legacy ? null : (int)$row['document_year']; $name = $legacy ? $row['title'] : $row['document_name'];
    return ['storedName'=>$row['stored_name'],'id'=>($legacy?'legacy-':'file-').$row['id'],'documentName'=>$name,'year'=>$year,'title'=>$name.($year?' '.$year:''),'description'=>$row['description']??'','originalFilename'=>$row['original_filename'],'format'=>$ext,'size'=>(int)$row['file_size'],'createdAt'=>$row['created_at'],'viewable'=>in_array($ext,['PDF','PNG','JPG','JPEG','WEBP'],true),'url'=>$url,'downloadUrl'=>$url.'&download=1','legacy'=>$legacy];
}
// Static checklist of permits every branch is expected to hold (Administrative Documents reference).
function br_permit_reference_list(): array {
    return [
        ['title'=>'Business Registration and Legal Documents','rows'=>[['DTI Business Name Registration','DTI'],['SEC Certificate of Registration','SEC'],['BIR Certificate of Registration (Form 2303)','BIR']]],
        ['title'=>'Local Government Unit (LGU) Permits','rows'=>[['Barangay Business Clearance','Barangay'],["Mayor's / Business Permit",'BPLO'],['Fire Safety Inspection Certificate','BFP'],['Sanitary Permit','City Health Office'],['Building / Occupancy Permit','OBO']]],
    ];
}
function br_data($db) {
    $catalog = br_catalog(); $branches = $catalog['branches']; $templates = $catalog['templates']; $records = []; $links = []; $history = [];
    $ready = br_ready($db);$periodReady=br_period_ready($db);$reference=br_checklist_reference();$extraReady=$reference!==null&&br_extra_ready($db);
    $deletedDocuments=[];if($ready)foreach(br_query($db,"SELECT detail FROM branch_record_history WHERE action='Document deleted'") as $event){if(str_starts_with($event['detail'],'Deleted document: '))$deletedDocuments[substr($event['detail'],strlen('Deleted document: '))]=true;}
    $profiles = [];
    if ($ready) {
        foreach (br_query($db,'SELECT * FROM branch_record_profiles') as $r) {
            if (!isset($branches[$r['branch_key']])) continue;
            $b = &$branches[$r['branch_key']];
            $profiles[$r['branch_key']] = $r;
            $b['name']=trim((string)($b['verifiedName']??''))!==''?$b['verifiedName']:(trim((string)$r['branch_name'])?:$b['code']);
            $b['address']=$r['address'];$b['version']=(int)$r['version']; unset($b);
        }
        if($extraReady&&$reference)foreach(br_query($db,'SELECT * FROM branch_record_extra_profiles') as $r){if(!isset($branches[$r['branch_key']]))continue;$branches[$r['branch_key']]['checklist']=['oldType'=>$r['old_type'],'currentType'=>$r['current_type'],'oldSqm'=>$r['old_sqm'],'currentSqm'=>$r['current_sqm'],'oldNotes'=>$r['old_notes'],'currentNotes'=>$r['current_notes'],'version'=>(int)$r['version']];}
        foreach (br_query($db,'SELECT * FROM branch_record_templates ORDER BY name') as $t){$saved=json_decode($t['fields_json'],true,32,JSON_THROW_ON_ERROR);$base=$templates[$t['type_key']]['fields']??[];$templates[$t['type_key']]=['key'=>$t['type_key'],'name'=>$t['name'],'fields'=>$base?br_merge_fields($saved,$base):$saved,'version'=>(int)$t['version']];}
        foreach (br_query($db,'SELECT * FROM branch_record_records ORDER BY updated_at DESC,record_key') as $r) {
            if (!isset($branches[$r['branch_key']],$templates[$r['type_key']])) continue;
            $snapshot=json_decode($r['template_json'],true,32,JSON_THROW_ON_ERROR);$records[$r['record_key']] = ['key'=>$r['record_key'],'branchKey'=>$r['branch_key'],'typeKey'=>$r['type_key'],'year'=>(int)$r['document_year'],'fields'=>json_decode($r['fields_json'],true,32,JSON_THROW_ON_ERROR),'template'=>br_merge_fields($snapshot,$templates[$r['type_key']]['fields']),'version'=>(int)$r['version'],'period'=>$periodReady?($r['record_period']??'current'):'current','sourceRecordKey'=>$periodReady?($r['source_record_key']??null):null,'branchSnapshot'=>$periodReady&&$r['branch_snapshot_json']?json_decode($r['branch_snapshot_json'],true,32,JSON_THROW_ON_ERROR):null,'createdAt'=>$r['created_at'],'updatedAt'=>$r['updated_at'],'attachments'=>[],'legacyPermitId'=>null];
        }
        foreach (br_query($db,'SELECT * FROM branch_record_attachments ORDER BY created_at DESC,id DESC') as $a) if (!isset($deletedDocuments[$a['stored_name']])&&isset($records[$a['record_key']])) $records[$a['record_key']]['attachments'][]=br_attachment($a);
        foreach (br_query($db,'SELECT * FROM branch_record_legacy_links') as $link) $links[$link['legacy_permit_id']]=$link['record_key'];
        $history=br_query($db,'SELECT * FROM branch_record_history ORDER BY created_at DESC,id DESC LIMIT 1000');
        // V2.945: user Close/Reopen overrides the directory default; the newest event per branch wins (no schema).
        foreach(br_query($db,"SELECT branch_key,action FROM branch_record_history WHERE action IN ('Branch closed','Branch reopened') ORDER BY id") as $e)if(isset($branches[$e['branch_key']]))$branches[$e['branch_key']]['closed']=$e['action']==='Branch closed';
    }
    foreach ($branches as $key=>&$branch) {
        $branch = array_replace($branch, br_branch_association($branch, $profiles[$key] ?? []));
    }
    unset($branch);
    // Include every imported permit, even without uploads. Saved branch/type/year data takes precedence.
    $importedTargets=[];
    foreach(permit_files_dataset()['records'] as $source){
        $branch=br_branch_key(permit_files_area_key($source),(string)$source['branch']);$type=br_type_key($source['type']);
        $year=preg_match('/^\d{4}$/D',(string)$source['year'])?(int)$source['year']:null;
        $canonical=$year?hash('sha256',$branch."\0".$type."\0".$year):null;
        $key=$links[$source['id']]??$canonical;
        $target=$key!==null?($records[$key]??null):null;
        if (!$target || $target['branchKey']!==$branch || $target['typeKey']!==$type) $key='legacy:'.$source['id'];
        $importedTargets[$source['id']]=$key;
        if(!isset($records[$key]))$records[$key]=['key'=>$key,'branchKey'=>$branch,'typeKey'=>$type,'year'=>$year,'fields'=>$source['details']??[],'template'=>$catalog['templates'][$type]['fields'],'version'=>0,'period'=>'reference','createdAt'=>'','updatedAt'=>'','attachments'=>[],'legacyPermitId'=>$source['id']];
    }
    // Read-only compatibility: old files/IDs stay in their original tables and protected directory.
    if (permit_files_schema_ready($db)) {
        foreach (br_query($db,'SELECT * FROM permit_file_documents ORDER BY created_at DESC,id DESC') as $a) {
            $source=permit_files_record($a['permit_id']); if (!$source||isset($deletedDocuments[$a['stored_name']])) continue;
            $branch=br_branch_key(permit_files_area_key($source),(string)$source['branch']); $type=br_type_key($source['type']);
            $key=$importedTargets[$source['id']];
            $records[$key]['attachments'][]=br_attachment($a,true,$source);
        }
    }
    // The latest source is a separate read-only snapshot. Old source values and saved edits are never overwritten.
    if($reference)foreach($reference['branches'] as $branchKey=>$ref){
        if(!isset($branches[$branchKey]))continue;
        foreach(($ref['latest']??[]) as $typeName=>$latest){
            $typeKey=br_type_key($typeName);if(!isset($templates[$typeKey]))continue;$year=$latest['year']??null;
            $savedKey=$year?hash('sha256',$branchKey."\0".$typeKey."\0".$year):null;
            $sourceId=$branches[$branchKey]['sources'][$typeKey]['id']??'';$oldKey=$sourceId!==''?($importedTargets[$sourceId]??null):null;
            if($savedKey&&isset($records[$savedKey]))$target=$savedKey;
            elseif($oldKey&&isset($records[$oldKey])&&$records[$oldKey]['year']===$year)$target=$oldKey;
            else{
                $target='reference:'.hash('sha256',$branchKey."\0".$typeKey."\0".($year??'unknown'));
                $records[$target]=['key'=>$target,'branchKey'=>$branchKey,'typeKey'=>$typeKey,'year'=>$year,'fields'=>$latest['fields'],'template'=>$catalog['templates'][$typeKey]['fields'],'version'=>0,'period'=>'reference','createdAt'=>'','updatedAt'=>'','attachments'=>[],'legacyPermitId'=>null,'referenceOnly'=>true];
            }
            if(empty($records[$target]['referenceOnly']))$records[$target]['latestReference']=['fields'=>$latest['fields'],'template'=>$catalog['templates'][$typeKey]['fields']];
        }
    }
    // Attach uploads to the original virtual record without materializing another permit.
    if(permit_files_schema_ready($db)){
        $owners=[];foreach($records as $key=>$record)if(!empty($record['legacyPermitId'])||!empty($record['referenceOnly']))$owners[br_reference_attachment_owner($key)]=$key;
        foreach(br_query($db,'SELECT * FROM permit_file_documents ORDER BY created_at DESC,id DESC') as $file){
            $key=$owners[$file['permit_id']]??null;if($key===null||isset($deletedDocuments[$file['stored_name']]))continue;
            $row=$file;$row['id']='ref-'.$file['id'];$row['record_key']=$key;$row['document_name']=$file['title'];$row['document_year']=$records[$key]['year']??0;
            $records[$key]['attachments'][]=br_attachment($row);
        }
    }
    if(br_detail_revisions_ready($db))foreach(br_query($db,'SELECT * FROM branch_record_detail_revisions ORDER BY id') as $revision){
        $key=$revision['record_key'];if(!isset($records[$key]))continue;
        if(!preg_match('/^[a-f0-9]{64}$/D',$key))$records[$key]['fields']=json_decode($revision['fields_json'],true,32,JSON_THROW_ON_ERROR);
        $records[$key]['editRevision']=(int)$revision['revision'];if(($records[$key]['updatedAt']??'')<$revision['created_at'])$records[$key]['updatedAt']=$revision['created_at'];unset($records[$key]['latestReference']);
    }
    // Read all deletion markers, independently of the paginated activity log.
    if($ready)foreach(br_query($db,"SELECT detail FROM branch_record_history WHERE action='Record deleted'") as $deleted){
        if(str_starts_with($deleted['detail'],'Deleted record: '))unset($records[substr($deleted['detail'],strlen('Deleted record: '))]);
    }
    br_apply_document_metadata($db,$records);
    // V2.750: reference attachments reuse the existing audited metadata store, no schema change.
    $attachmentYears=[];if($ready)foreach(br_query($db,"SELECT detail FROM branch_record_history WHERE action='Attachment year assigned' ORDER BY id") as $event){$meta=json_decode($event['detail'],true);if(is_array($meta)&&isset($meta['stored_name'],$meta['year'])&&is_int($meta['year'])&&$meta['year']>=1900&&$meta['year']<=2199)$attachmentYears[$meta['stored_name']]=$meta['year'];}
    foreach($records as &$record)foreach($record['attachments'] as &$attachment)if(isset($attachmentYears[$attachment['storedName']])){$attachment['year']=$attachmentYears[$attachment['storedName']];$attachment['title']=$attachment['documentName'].' '.$attachment['year'];}unset($record,$attachment);

    return ['ok'=>true,'schemaReady'=>$ready&&$extraReady,'periodReady'=>$periodReady,'referenceReady'=>$extraReady,'canManage'=>ordesk_can_manage_module('PERMIT_FILES'),'branches'=>array_values($branches),'templates'=>array_values($templates),'pdfChecklist'=>br_pdf_checklist_fields(),'branchDirectoryReady'=>count(br_verified_branch_directory())===80,'records'=>array_values($records),'history'=>$history,'historyLimit'=>1000,'csrfToken'=>csrf_token(),'uploadRules'=>array_replace(permit_files_upload_rules(),['extensions'=>['pdf','jpg','jpeg','png','webp']])];
}
function br_fields(array $schema, array $values, array $profile, array $previous = [], bool $independentRecord = false) {
    $result=[];
    foreach ($schema as $f) {
        // An independent record may have a permit-specific COMPANY NAME/ADDRESS
        // printed on the document; neither changes the branch's legal-company link.
        $canEditShared = $independentRecord && in_array(strtoupper(trim((string)$f['label'])), ['COMPANY NAME','ADDRESS'], true);
        if ($f['shared'] && !$canEditShared) $value = $profile[$f['shared']]??'';
        else $value = $values[$f['key']]??($canEditShared ? ($previous[$f['key']]??($profile[$f['shared']]??'')) : '');
        if (!is_string($value) && !is_numeric($value)) throw new InvalidArgumentException('Check '.$f['label'].'.');
        $value=trim((string)$value);
        if (strlen($value)>4000 || (!empty($f['required'])&&$value==='')) throw new InvalidArgumentException('Check '.$f['label'].'.');
        if ($value!=='' && ($f['input']==='date'||br_date_field($f['label']))) {
            $date=DateTimeImmutable::createFromFormat('!Y-m-d',$value);if ((!$date||$date->format('Y-m-d')!==$value)&&$value!==($previous[$f['key']]??null)) throw new InvalidArgumentException('Use a valid date for '.$f['label'].'.');
        }
        if ($value!=='' && $f['input']==='number' && !is_numeric($value)) throw new InvalidArgumentException('Enter a number for '.$f['label'].'.');
        $result[$f['key']]=$value;
    }
    return $result;
}
function br_prepare_upload(array $input, array $file, $year) {
    $name=br_text($input,'document_name',160,true);$description=br_text($input,'description',1000);
    if (br_year($input['attachment_year']??'')!==$year) throw new InvalidArgumentException('Attachment year must match the record year.');
    if (!isset($file['name'],$file['tmp_name'],$file['size'],$file['error']) || is_array($file['name'])) throw new InvalidArgumentException('Choose one file.');
    $rules=permit_files_upload_rules();
    try { $info=ordesk_validate_uploaded_file($file['tmp_name'],$file['name'],$file['size'],$file['error'],'Document',$rules['maxBytes']); } catch (Throwable $e) { throw new InvalidArgumentException($e->getMessage()); }
    if (!$info) throw new InvalidArgumentException('Choose a file.');
    if (!in_array(strtolower($info['extension']),['pdf','jpg','jpeg','png','webp'],true)) throw new InvalidArgumentException('Supporting documents must be PDF or scanned images.');
    if (in_array(hash_file('sha256',$file['tmp_name']),permit_files_retired_pdf_hashes(),true)) throw new InvalidArgumentException('Attach the actual document, not a reference checklist.');
    $original=basename(str_replace('\\','/',str_replace(["\r","\n","\0"],' ',(string)$file['name'])));if(strlen($original)>255)$original='document.'.$info['extension'];
    return ['name'=>$name,'description'=>$description,'info'=>$info,'original'=>$original,'tmp'=>$file['tmp_name']];
}
function br_store_upload($db, $record, $year, array $upload, $actor, &$moved) {
    $folder=permit_files_storage_path('documents');
    if (!is_dir($folder)&&!mkdir($folder,0775,true)&&!is_dir($folder)) throw new RuntimeException('Document folder unavailable.');
    $stored=bin2hex(random_bytes(16)).'.'.$upload['info']['extension']; $path=$folder.'/'.$stored;
    if (!move_uploaded_file($upload['tmp'],$path)) throw new RuntimeException('Unable to store document.');
    $moved=$path;
    br_query($db,'INSERT INTO branch_record_attachments (record_key,document_name,document_year,description,original_filename,stored_name,mime_type,file_size,uploaded_by) VALUES (?,?,?,?,?,?,?,?,?)',[$record,$upload['name'],$year,$upload['description'],$upload['original'],$stored,$upload['info']['mime'],(int)$upload['info']['size'],$actor]);
}
function br_save_extra_profile($db, $branchKey, array $input, $actor) {
    $reference=br_checklist_reference();
    if(!$reference||!br_extra_ready($db))throw new RuntimeException('Checklist reference storage is not installed.');
    if(!array_key_exists('extra_version',$input))throw new BranchRecordConflict('The form is out of date. Refresh before saving.');
    $defaults=br_reference_defaults($reference['branches'][$branchKey]??null);
    $values=['old_type'=>br_text($input,'old_type',180),'current_type'=>br_text($input,'current_type',180),'old_sqm'=>br_text($input,'old_sqm',180),'current_sqm'=>br_text($input,'current_sqm',180),'old_notes'=>br_text($input,'old_notes',3000),'current_notes'=>br_text($input,'current_notes',3000)];
    br_query($db,'INSERT IGNORE INTO branch_record_extra_profiles (branch_key,old_type,current_type,old_sqm,current_sqm,old_notes,current_notes,version,updated_by) VALUES (?,?,?,?,?,?,?,0,?)',[$branchKey,$defaults['oldType'],$defaults['currentType'],$defaults['oldSqm'],$defaults['currentSqm'],'','',$actor]);
    $row=br_query($db,'SELECT * FROM branch_record_extra_profiles WHERE branch_key=? FOR UPDATE',[$branchKey])[0];
    if((int)$input['extra_version']!==(int)$row['version'])throw new BranchRecordConflict('Branch details changed. Reload before saving.');
    $changed=false;foreach($values as $column=>$value)if($row[$column]!==$value)$changed=true;
    if($changed||(int)$row['version']===0)br_query($db,'UPDATE branch_record_extra_profiles SET old_type=?,current_type=?,old_sqm=?,current_sqm=?,old_notes=?,current_notes=?,version=version+1,updated_by=? WHERE branch_key=?',[$values['old_type'],$values['current_type'],$values['old_sqm'],$values['current_sqm'],$values['old_notes'],$values['current_notes'],$actor,$branchKey]);
    return $changed;
}
/** Create a new, independent period record. Never UPDATE original permit or shared branch profiles. */
function br_create_record($db, array $input, array $files, $actor) {
    if (!br_period_ready($db)) throw new RuntimeException('Install V2.719 period records migration first.');
    if (count(br_verified_branch_directory())!==80) throw new RuntimeException('Deploy the verified PDF branch directory before adding records.');
    $catalog=br_catalog();
    $branchKey=br_text($input,'branch_key',64,true);
    $typeKey=br_text($input,'type_key',80,true);
    $year=br_year($input['year']??'');
    $period=br_text($input,'record_period',16,true);
    if (!in_array($period,['past','current','upcoming'],true)) throw new InvalidArgumentException('Choose Past, Current or Upcoming.');
    $base=$catalog['branches'][$branchKey]??null;
    $type=$catalog['templates'][$typeKey]??null;
    if (!$base || !$type || strcasecmp($type['name'],'Permit Details PDF')===0) throw new InvalidArgumentException('Choose a valid branch and document type.');
    if (br_text($input,'area',180,true)!==$base['area']) throw new InvalidArgumentException('Branch does not belong to the selected area.');
    $sourceKey=br_text($input,'source_record_key',180);
    $origin=null;
    if ($sourceKey!=='') {
        foreach (br_data($db)['records'] as $record) if ($record['key']===$sourceKey) { $origin=$record; break; }
        if (!$origin || $origin['branchKey']!==$branchKey || $origin['typeKey']!==$typeKey) throw new InvalidArgumentException('Selected original permit does not match this branch and document type.');
    }
    $values=br_json_object($input['fields']??'{}');
    // Keep historical profile snapshots as read-only source data. The removed
    // Old/Current sections are not submitted or required by Add Branch Record.
    $existingSnapshot=$origin['branchSnapshot']??($base['checklist']??[]);
    $snapshot=[];
    foreach (['oldType','currentType','oldSqm','currentSqm','oldNotes','currentNotes'] as $field) $snapshot[$field]=(string)($existingSnapshot[$field]??'');
    $upload=null;
    if (isset($files['document']) && ($files['document']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE) $upload=br_prepare_upload($input,$files['document'],$year);
    if (!$upload) throw new InvalidArgumentException('A supporting scanned document or PDF is required.');
    $moved=null;
    mysqli_begin_transaction($db);
    try {
        br_query($db,'INSERT IGNORE INTO branch_record_profiles (branch_key,area,branch_code,branch_name,company_name,address,version,updated_by) VALUES (?,?,?,?,?,?,0,?)',[$branchKey,$base['area'],$base['code'],$base['name'],$base['companyName'],$base['address'],$actor]);
        $profile=br_query($db,'SELECT * FROM branch_record_profiles WHERE branch_key=? FOR UPDATE',[$branchKey])[0];
        $association = br_branch_association($base, $profile);
        if ($association['mappingIssue'] !== '') throw new BranchRecordConflict($association['mappingIssue'].' Verify the branch mapping before adding a record.');
        $company = $association['companyName'];
        if (br_text($input,'company_key',180,true)!==$company) throw new BranchRecordConflict('The legal company changed. Refresh and select the correct branch.');
        $stored=br_query($db,'SELECT * FROM branch_record_templates WHERE type_key=? FOR UPDATE',[$typeKey]);
        if ($stored) {
            $savedSchema=json_decode($stored[0]['fields_json'],true,32,JSON_THROW_ON_ERROR);
            $schema=br_merge_fields($savedSchema,$type['fields']);
        } else {
            $schema=$type['fields'];
            br_query($db,'INSERT INTO branch_record_templates (type_key,name,fields_json,updated_by) VALUES (?,?,?,?)',[$typeKey,$type['name'],json_encode($schema,JSON_THROW_ON_ERROR),$actor]);
        }
        $baseProfile=['name'=>$profile['branch_name'],'companyName'=>$profile['company_name'],'address'=>$profile['address']];
        $previous=$origin['fields']??[];
        foreach ($schema as $f) if (!array_key_exists($f['key'],$values) && isset($previous[$f['key']])) $values[$f['key']]=$previous[$f['key']];
        $fields=br_fields($schema,$values,$baseProfile,$previous,true);
        foreach(br_query($db,'SELECT fields_json FROM branch_record_records WHERE branch_key=? AND type_key=? AND document_year=? AND record_period=?',[$branchKey,$typeKey,$year,$period]) as $duplicate){
            $old=json_decode($duplicate['fields_json'],true,32,JSON_THROW_ON_ERROR);ksort($old);$compare=$fields;ksort($compare);
            if($old===$compare)throw new BranchRecordConflict('An identical branch, permit, year and period record already exists.');
        }
        $recordKey=bin2hex(random_bytes(32));
        br_query($db,'INSERT INTO branch_record_records (record_key,branch_key,type_key,document_year,record_period,source_record_key,branch_snapshot_json,fields_json,template_json,created_by,updated_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)',[
            $recordKey,$branchKey,$typeKey,$year,$period,$sourceKey?:null,json_encode($snapshot,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),json_encode($fields,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),json_encode($schema,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$actor,$actor
        ]);
        if ($upload) {br_store_upload($db,$recordKey,$year,$upload,$actor,$moved);br_log($db,$branchKey,$recordKey,'File uploaded',$upload['name'].' '.$year,$actor);}
        br_log($db,$branchKey,$recordKey,'Record added',ucfirst($period).' · '.$type['name'].' · '.$year.($sourceKey?' · copied from existing permit':''),$actor);
        if (!mysqli_commit($db)) throw new RuntimeException('Unable to save independent permit record.');
        return $recordKey;
    } catch (Throwable $e) {mysqli_rollback($db);if($moved&&is_file($moved))unlink($moved);throw $e;}
}
function br_save_record($db, array $input, array $files, $actor) {
    if (!br_ready($db)) throw new RuntimeException('Install the Branch Records migration first.');
    $catalog=br_catalog();$branchKey=br_text($input,'branch_key',64,true);$typeKey=br_text($input,'type_key',80,true);$year=br_year($input['year']??'');
    if (!isset($catalog['branches'][$branchKey])) throw new InvalidArgumentException('Choose a branch belonging to the selected area.');
    $source=$catalog['branches'][$branchKey];if(br_text($input,'area',180,true)!==$source['area'])throw new InvalidArgumentException('Branch does not belong to that area.');
    $recordKey=hash('sha256',$branchKey."\0".$typeKey."\0".$year);
    $profile=['name'=>br_text($input,'branch_name',180,true),'companyName'=>br_text($input,'company_name',180),'address'=>br_text($input,'address',3000)];
    $values=br_json_object($input['fields']??'{}');$legacy=br_text($input,'legacy_permit_id',80);
    if($legacy!==''){$l=permit_files_record($legacy);if(!$l||br_branch_key(permit_files_area_key($l),(string)$l['branch'])!==$branchKey||br_type_key($l['type'])!==$typeKey)throw new InvalidArgumentException('Legacy record association does not match.');}
    $upload=null;$hasUpload=isset($files['document'])&&($files['document']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE;
    $moved=null;mysqli_begin_transaction($db);
    try {
        // INSERT IGNORE followed by a lock also serializes first saves from concurrent sessions.
        br_query($db,'INSERT IGNORE INTO branch_record_profiles (branch_key,area,branch_code,branch_name,company_name,address,version,updated_by) VALUES (?,?,?,?,?,?,0,?)',[$branchKey,$source['area'],$source['code'],$source['name'],$source['companyName'],$source['address'],$actor]);
        $bp=br_query($db,'SELECT * FROM branch_record_profiles WHERE branch_key=? FOR UPDATE',[$branchKey])[0];
        if ((int)($input['branch_version']??-1)!==(int)$bp['version'])throw new BranchRecordConflict('Branch information changed. Reload before saving.');
        $extraChanged=array_key_exists('old_type',$input)?br_save_extra_profile($db,$branchKey,$input,$actor):false;
        $savedTemplate=br_query($db,'SELECT * FROM branch_record_templates WHERE type_key=? FOR UPDATE',[$typeKey]);
        if($savedTemplate){$savedFields=json_decode($savedTemplate[0]['fields_json'],true,32,JSON_THROW_ON_ERROR);$latestFields=$catalog['templates'][$typeKey]['fields']??[];$template=['fields'=>$latestFields?br_merge_fields($savedFields,$latestFields):$savedFields,'name'=>$savedTemplate[0]['name']];}
        elseif(isset($catalog['templates'][$typeKey])){$template=$catalog['templates'][$typeKey];br_query($db,'INSERT INTO branch_record_templates (type_key,name,fields_json,updated_by) VALUES (?,?,?,?)',[$typeKey,$template['name'],json_encode($template['fields'],JSON_THROW_ON_ERROR),$actor]);}
        else throw new InvalidArgumentException('Choose a configured document type.');
        if($hasUpload){$uploadInput=$input;$uploadInput['document_name']=$template['name'];$upload=br_prepare_upload($uploadInput,$files['document'],$year);}
        $existing=br_query($db,'SELECT * FROM branch_record_records WHERE record_key=? FOR UPDATE',[$recordKey]);
        $current=$existing[0]??null;
        if (!$current && !$hasUpload) throw new InvalidArgumentException('A supporting scanned document or PDF is required.');
        if((int)($input['version']??-1)!==(int)($current['version']??0))throw new BranchRecordConflict('This record changed. Reload before saving.');
        $schema=$current?br_merge_fields(json_decode($current['template_json'],true,32,JSON_THROW_ON_ERROR),$template['fields']):$template['fields'];
        $previous=$current?json_decode($current['fields_json'],true,32,JSON_THROW_ON_ERROR):($legacy!==''?($l['details']??[]):[]);
        if(!$current&&$legacy===''&&($input['reference_source']??'')==='1')$previous=br_checklist_reference()['branches'][$branchKey]['latest'][$template['name']]['fields']??[];
        $fields=br_fields($schema,$values,$profile,$previous);
        $changed=$bp['branch_name']!==$profile['name']||$bp['company_name']!==$profile['companyName']||$bp['address']!==$profile['address'];
        if($changed||(int)$bp['version']===0)br_query($db,'UPDATE branch_record_profiles SET branch_name=?,company_name=?,address=?,version=version+1,updated_by=? WHERE branch_key=?',[$profile['name'],$profile['companyName'],$profile['address'],$actor,$branchKey]);
        if($current)br_query($db,'UPDATE branch_record_records SET fields_json=?,template_json=?,version=version+1,updated_by=? WHERE record_key=?',[json_encode($fields,JSON_THROW_ON_ERROR),json_encode($schema,JSON_THROW_ON_ERROR),$actor,$recordKey]);
        else br_query($db,'INSERT INTO branch_record_records (record_key,branch_key,type_key,document_year,fields_json,template_json,created_by,updated_by) VALUES (?,?,?,?,?,?,?,?)',[$recordKey,$branchKey,$typeKey,$year,json_encode($fields,JSON_THROW_ON_ERROR),json_encode($schema,JSON_THROW_ON_ERROR),$actor,$actor]);
        if($legacy!==''){
            $link=br_query($db,'SELECT record_key FROM branch_record_legacy_links WHERE legacy_permit_id=? FOR UPDATE',[$legacy]);
            if($link&&$link[0]['record_key']!==$recordKey)throw new BranchRecordConflict('The old attachment record was already assigned to another year.');
            br_query($db,'INSERT IGNORE INTO branch_record_legacy_links (legacy_permit_id,record_key) VALUES (?,?)',[$legacy,$recordKey]);
        }
        if($changed)br_log($db,$branchKey,$recordKey,'Branch updated','Shared branch information updated.',$actor);
        if($extraChanged)br_log($db,$branchKey,$recordKey,'Branch updated','Old/current branch details updated.',$actor);
        br_log($db,$branchKey,$recordKey,$current?'Record updated':'Record added',$template['name'].' '.$year,$actor);
        if($upload){br_store_upload($db,$recordKey,$year,$upload,$actor,$moved);br_log($db,$branchKey,$recordKey,'File uploaded',$upload['name'].' '.$year,$actor);}
        if(!mysqli_commit($db))throw new RuntimeException('Unable to save record.');return $recordKey;
    }catch(Throwable $e){mysqli_rollback($db);if($moved&&is_file($moved))unlink($moved);throw $e;}
}
function br_upload($db, array $input, array $files, $actor) {
    if(!br_ready($db))throw new RuntimeException('Install the Branch Records migration first.');
    $key=br_text($input,'record_key',180,true);
    if(!preg_match('/^[a-f0-9]{64}$/D',$key)){
        foreach(br_data($db)['records'] as $reference)if($reference['key']===$key&&(!empty($reference['legacyPermitId'])||!empty($reference['referenceOnly'])))return br_upload_reference($db,$input,$files,$actor,$reference);
        throw new InvalidArgumentException('The selected record is no longer available.');
    }
    foreach(br_query($db,"SELECT detail FROM branch_record_history WHERE action='Record deleted' AND detail=?",['Deleted record: '.$key]) as $deleted)throw new BranchRecordConflict('The selected record was deleted.');
    $row=br_query($db,'SELECT r.*,t.name AS type_name FROM branch_record_records r JOIN branch_record_templates t ON t.type_key=r.type_key WHERE r.record_key=?',[$key])[0]??null;
    if(!$row)throw new InvalidArgumentException('Save the branch record with its year before attaching another file.');
    $year=br_year($input['attachment_year']??'');$input['document_name']=br_text($input,'document_name',160)?:$row['type_name'];$upload=br_prepare_upload($input,$files['document']??[],$year);$moved=null;mysqli_begin_transaction($db);
    try{br_query($db,'SELECT record_key FROM branch_record_records WHERE record_key=? FOR UPDATE',[$key]);if(br_query($db,"SELECT detail FROM branch_record_history WHERE action='Record deleted' AND detail=?",['Deleted record: '.$key]))throw new BranchRecordConflict('The selected record was deleted.');br_store_upload($db,$key,$year,$upload,$actor,$moved);br_query($db,'UPDATE branch_record_records SET updated_at=CURRENT_TIMESTAMP,updated_by=?,version=version+1 WHERE record_key=?',[$actor,$key]);br_log($db,$row['branch_key'],$key,'File uploaded',$upload['name'].' '.$year,$actor);if(!mysqli_commit($db))throw new RuntimeException('Unable to save file.');return $key;}catch(Throwable $e){mysqli_rollback($db);if($moved&&is_file($moved))unlink($moved);throw $e;}
}
function br_save_template($db, array $input, $actor) {
    if(!br_ready($db))throw new RuntimeException('Install the Branch Records migration first.');
    $key=br_text($input,'type_key',80);$name=br_text($input,'template_name',160,true);$fields=br_json_object($input['template_fields']??'[]');
    if(count($fields)>60)throw new InvalidArgumentException('Use at most 60 fields.');
    if(!$key)$key='custom-'.bin2hex(random_bytes(16));if(!preg_match('/^(type-|custom-)[a-f0-9]{32}$/D',$key))throw new InvalidArgumentException('Invalid template.');
    $schema=[];$keys=[];
    foreach($fields as $f){if(!is_array($f))throw new InvalidArgumentException('Invalid template field.');$fk=br_text($f,'key',64,true);if(!preg_match('/^[a-zA-Z0-9_-]+$/D',$fk)||isset($keys[$fk]))throw new InvalidArgumentException('Field keys must be unique.');$keys[$fk]=true;$label=br_text($f,'label',160,true);$group=br_text($f,'group',100);$type=br_text($f,'input',20,true);$shared=br_text($f,'shared',20);if(!in_array($type,['text','textarea','date','number'],true)||!in_array($shared,['','companyName','name','address'],true))throw new InvalidArgumentException('Invalid field settings.');$schema[]=['key'=>$fk,'label'=>$label,'group'=>$group?:'Document details','input'=>$type,'shared'=>$shared,'required'=>!empty($f['required'])];}
    mysqli_begin_transaction($db);
    try{
        $existing=br_query($db,'SELECT * FROM branch_record_templates WHERE type_key=? FOR UPDATE',[$key]);$catalog=br_catalog();
        if((int)($input['version']??-1)!==(int)($existing[0]['version']??0))throw new BranchRecordConflict('Template changed. Reload before editing.');
        if(!$existing&&!isset($catalog['templates'][$key])&&!str_starts_with($key,'custom-'))throw new InvalidArgumentException('Invalid template key.');
        foreach($catalog['templates'] as $t)if($t['key']!==$key&&strcasecmp($t['name'],$name)===0)throw new InvalidArgumentException('That document type already exists.');
        if(br_query($db,'SELECT type_key FROM branch_record_templates WHERE LOWER(name)=LOWER(?) AND type_key<>?',[$name,$key]))throw new InvalidArgumentException('That document type already exists.');
        if($existing)br_query($db,'UPDATE branch_record_templates SET name=?,fields_json=?,version=version+1,updated_by=? WHERE type_key=?',[$name,json_encode($schema,JSON_THROW_ON_ERROR),$actor,$key]);
        else br_query($db,'INSERT INTO branch_record_templates (type_key,name,fields_json,updated_by) VALUES (?,?,?,?)',[$key,$name,json_encode($schema,JSON_THROW_ON_ERROR),$actor]);
        br_log($db,null,null,'Template updated',$name,$actor);if(!mysqli_commit($db))throw new RuntimeException('Unable to save template.');return $key;
    }catch(Throwable $e){mysqli_rollback($db);throw $e;}
}
function br_resolve_attachment($db, $id, $key) {
    if(is_string($id)&&preg_match('/^ref-([1-9][0-9]*)$/D',$id,$match)&&is_string($key)&&strlen($key)<=180&&permit_files_schema_ready($db)){
        $found=false;foreach(br_data($db)['records'] as $record)if($record['key']===$key){$found=true;break;}if(!$found)return null;
        $file=br_query($db,'SELECT * FROM permit_file_documents WHERE id=? AND permit_id=?',[(int)$match[1],br_reference_attachment_owner($key)])[0]??null;
        if(!$file||br_document_deleted($db,$file['stored_name'])||!preg_match('/^[a-f0-9]{32}\.(pdf|jpg|jpeg|png|webp)$/D',$file['stored_name']))return null;
        return ['path'=>permit_files_storage_path('documents/'.$file['stored_name']),'name'=>$file['original_filename'],'mime'=>$file['mime_type'],'viewable'=>true];
    }
    if(!is_string($id)||!ctype_digit($id)||!is_string($key)||!preg_match('/^[a-f0-9]{64}$/D',$key)||!br_ready($db))return null;
    $r=br_query($db,'SELECT * FROM branch_record_attachments WHERE id=? AND record_key=?',[(int)$id,$key])[0]??null;
    if(!$r||br_document_deleted($db,$r['stored_name'])||!preg_match('/^[a-f0-9]{32}\.(pdf|jpg|jpeg|png|webp|doc|docx|xls|xlsx)$/D',$r['stored_name']))return null;
    return ['path'=>permit_files_storage_path('documents/'.$r['stored_name']),'name'=>$r['original_filename'],'mime'=>$r['mime_type'],'viewable'=>in_array(strtolower(pathinfo($r['stored_name'],PATHINFO_EXTENSION)),['pdf','jpg','jpeg','png','webp'],true)];
}

/* V2.739: attachments belong to existing reference identities, never a new permit record. */
function br_reference_attachment_owner($key) { return hash('sha256', "ordesk-reference-attachment\0".$key); }
function br_upload_reference($db, array $input, array $files, $actor, array $record) {
    if (!permit_files_schema_ready($db)) throw new RuntimeException('Document storage is not installed.');
    $year=br_year($input['attachment_year']??'');
    $upload=br_prepare_upload($input,$files['document']??[],$year);
    $catalog=br_catalog();$branch=$catalog['branches'][$record['branchKey']]??null;$type=$catalog['templates'][$record['typeKey']]??null;
    if(!$branch||!$type)throw new InvalidArgumentException('The selected record is no longer available.');
    $owner=br_reference_attachment_owner($record['key']);$folder=permit_files_storage_path('documents');
    if(!is_dir($folder)&&!mkdir($folder,0775,true)&&!is_dir($folder))throw new RuntimeException('Document folder unavailable.');
    $stored=bin2hex(random_bytes(16)).'.'.$upload['info']['extension'];$path=$folder.'/'.$stored;$moved=false;
    mysqli_begin_transaction($db);
    try {
        // This parent is only a file owner; branch_record_records remains unchanged.
        br_query($db,'INSERT INTO permit_file_permits (id,permit_type,branch_code,period_label) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE id=VALUES(id)',[$owner,$type['name'],$branch['code'],(string)($record['year']??'')]);
        if(!move_uploaded_file($upload['tmp'],$path))throw new RuntimeException('Unable to store document.');$moved=true;
        br_query($db,'INSERT INTO permit_file_documents (permit_id,title,document_type,description,original_filename,stored_name,mime_type,file_size,uploaded_by) VALUES (?,?,?,?,?,?,?,?,?)',[$owner,$upload['name'],$type['name'],$upload['description'],$upload['original'],$stored,$upload['info']['mime'],(int)$upload['info']['size'],$actor]);
        br_log($db,$record['branchKey'],null,'Attachment year assigned',json_encode(['stored_name'=>$stored,'year'=>$year],JSON_THROW_ON_ERROR),$actor);
        if(!mysqli_commit($db))throw new RuntimeException('Unable to save attachment.');return $record['key'];
    }catch(Throwable $e){mysqli_rollback($db);if($moved&&is_file($path))unlink($path);throw $e;}
}
function br_delete_record($db,array $input,$actor){
    if(!br_ready($db))throw new RuntimeException('Record storage is unavailable.');
    $key=br_text($input,'record_key',180,true);$record=null;
    foreach(br_data($db)['records'] as $candidate)if($candidate['key']===$key){$record=$candidate;break;}
    if(!$record)throw new BranchRecordConflict('This record is already deleted or no longer available.');
    if((int)($input['version']??-1)!==(int)$record['version'])throw new BranchRecordConflict('The record changed. Refresh before deleting.');
    mysqli_begin_transaction($db);
    try{
        if(preg_match('/^[a-f0-9]{64}$/D',$key)){
            $locked=br_query($db,'SELECT version FROM branch_record_records WHERE record_key=? FOR UPDATE',[$key])[0]??null;
            if(!$locked||(int)$locked['version']!==(int)$record['version'])throw new BranchRecordConflict('The record changed. Refresh before deleting.');
        }
        // Retain file bytes/history and hide the entire record using a durable audit tombstone.
        br_log($db,$record['branchKey'],null,'Record deleted','Deleted record: '.$key,$actor);
        if(!mysqli_commit($db))throw new RuntimeException('Unable to delete record.');return $key;
    }catch(Throwable $e){mysqli_rollback($db);throw $e;}
}

/* V2.741: identity-preserving edits and audited removal of uploaded documents. */
function br_detail_revisions_ready($db){try{return (bool)mysqli_query($db,'SELECT id FROM branch_record_detail_revisions LIMIT 0');}catch(Throwable $e){return false;}}
function br_ensure_detail_revisions($db){
    br_query($db,'CREATE TABLE IF NOT EXISTS branch_record_detail_revisions (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, record_key VARCHAR(180) NOT NULL, revision INT UNSIGNED NOT NULL, previous_fields_json LONGTEXT NOT NULL, fields_json LONGTEXT NOT NULL, edited_by INT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_br_detail_revision(record_key,revision)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
}
function br_detail_editable(array $field){
    return empty($field['shared'])&&!preg_match('/^(?:BRANCH NAME|BRANCH CODE|LEGAL COMPANY|COMPANY NAME|AREA|DOCUMENT NAME|DOCUMENT TYPE|PERMIT TYPE|YEAR)$/i',trim((string)$field['label']));
}
function br_edit_details($db,array $input,$actor){
    if(!br_ready($db))throw new RuntimeException('Record storage is unavailable.');
    $key=br_text($input,'record_key',180,true);$values=br_json_object($input['fields']??'{}');$record=null;
    foreach(br_data($db)['records'] as $candidate)if($candidate['key']===$key){$record=$candidate;break;}
    if(!$record)throw new InvalidArgumentException('The selected record is no longer available.');
    br_ensure_detail_revisions($db);$base=br_catalog()['branches'][$record['branchKey']]??null;
    if(!$base)throw new InvalidArgumentException('Invalid branch association.');
    mysqli_begin_transaction($db);
    try{
        // A stable branch lock also serializes edits of imported/reference records.
        br_query($db,'INSERT IGNORE INTO branch_record_profiles (branch_key,area,branch_code,branch_name,company_name,address,version,updated_by) VALUES (?,?,?,?,?,?,0,?)',[$base['key'],$base['area'],$base['code'],$base['name'],$base['companyName'],$base['address'],$actor]);
        br_query($db,'SELECT branch_key FROM branch_record_profiles WHERE branch_key=? FOR UPDATE',[$record['branchKey']]);
        $native=null;if(preg_match('/^[a-f0-9]{64}$/D',$key))$native=br_query($db,'SELECT version FROM branch_record_records WHERE record_key=? FOR UPDATE',[$key])[0]??null;
        $latest=null;foreach(br_data($db)['records'] as $candidate)if($candidate['key']===$key){$latest=$candidate;break;}
        if(!$latest||(int)($input['version']??-1)!==(int)$latest['version']||(int)($input['edit_revision']??-1)!==(int)($latest['editRevision']??0))throw new BranchRecordConflict('Record details changed. Refresh before saving.');
        $allowed=[];foreach($latest['template'] as $field)if(br_detail_editable($field))$allowed[$field['key']]=true;
        foreach($values as $field=>$value)if(!isset($allowed[$field]))throw new InvalidArgumentException('Branch, company, area and permit associations cannot be changed here.');
        $profile=['name'=>$base['name'],'companyName'=>$base['companyName'],'address'=>$base['address']];
        $merged=array_replace($latest['fields'],$values);$fields=br_fields($latest['template'],$merged,$profile,$latest['fields'],true);
        if($fields===$latest['fields']){mysqli_commit($db);return $key;}
        $revision=(int)($latest['editRevision']??0)+1;
        br_query($db,'INSERT INTO branch_record_detail_revisions (record_key,revision,previous_fields_json,fields_json,edited_by) VALUES (?,?,?,?,?)',[$key,$revision,json_encode($latest['fields'],JSON_THROW_ON_ERROR),json_encode($fields,JSON_THROW_ON_ERROR),$actor]);
        if($native)br_query($db,'UPDATE branch_record_records SET fields_json=?,version=version+1,updated_by=? WHERE record_key=?',[json_encode($fields,JSON_THROW_ON_ERROR),$actor,$key]);
        br_log($db,$latest['branchKey'],$native?$key:null,'Record details edited','Updated details for '.$key,$actor);
        if(!mysqli_commit($db))throw new RuntimeException('Unable to save edited details.');return $key;
    }catch(Throwable $e){mysqli_rollback($db);throw $e;}
}
function br_document_deleted($db,$stored){
    return br_ready($db)&&!empty(br_query($db,"SELECT id FROM branch_record_history WHERE action='Document deleted' AND detail=? LIMIT 1",['Deleted document: '.$stored]));
}
function br_set_closed($db,array $input,$actor){
    if(!br_ready($db))throw new RuntimeException('Branch Records storage is unavailable.');
    $key=br_text($input,'branch_key',64,true);$closed=($input['closed']??'')==='1';
    $branch=br_catalog()['branches'][$key]??null;
    if(!$branch)throw new InvalidArgumentException('The selected branch is no longer available.');
    br_log($db,$key,null,$closed?'Branch closed':'Branch reopened',($branch['code']?:$branch['name']).($closed?' marked Closed':' reopened'),$actor);
    return $key;
}
function br_delete_document($db,array $input,$actor){
    $key=br_text($input,'record_key',180,true);$id=br_text($input,'attachment_id',80,true);$record=null;$attachment=null;
    foreach(br_data($db)['records'] as $r)if($r['key']===$key){$record=$r;break;}
    if(!$record)throw new InvalidArgumentException('The selected record is no longer available.');
    foreach($record['attachments'] as $a)if($a['id']===$id){$attachment=$a;break;}
    if(!$attachment)throw new InvalidArgumentException('This document is not attached to the selected record.');
    if(!empty($attachment['legacy'])){
        $legacyQuery=[];parse_str((string)parse_url($attachment['url'],PHP_URL_QUERY),$legacyQuery);
        $source=permit_files_record($legacyQuery['permit']??$record['legacyPermitId']);
        $document=$source?permit_files_resolve_document($db,$source,'upload-'.substr($id,strlen('legacy-'))):null;
    }else $document=br_resolve_attachment($db,substr($id,strlen('file-')),$key);
    if(!$document)throw new InvalidArgumentException('The uploaded document is no longer available.');
    $stored=basename($document['path']);mysqli_begin_transaction($db);
    try{
        br_log($db,$record['branchKey'],preg_match('/^[a-f0-9]{64}$/D',$key)?$key:null,'Document deleted','Deleted document: '.$stored,$actor);
        if(!mysqli_commit($db))throw new RuntimeException('Unable to remove document.');return $key;
    }catch(Throwable $e){mysqli_rollback($db);throw $e;}
}
