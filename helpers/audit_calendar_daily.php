<?php
require_once __DIR__ . '/field_calendar_profile.php';
/* V2.777: daily workbook activities are independent of inventory records and history. */
require_once __DIR__.'/audit_calendar.php';
require_once __DIR__.'/audit_calendar_corrections.php';

function acd_notice() {
    return 'Daily activities are unavailable. Ask the administrator to back up the selected database, apply migrations/audit_calendar_daily_activities.sql, and verify both InnoDB tables and indexes. Existing inventories are still available.';
}
function acd_require_manage() {
    if (!(ordesk_is_admin() || adir_can_manage()) || !ordesk_can_manage_module(fcal_profile()['module'])) throw new RuntimeException(''.fcal_profile()['label'].' coordinator and Calendar manage access required.',403);
}
function acd_ready($conn) {
    try {
        $tables=aper_query($conn,"SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('".fcal_t('daily_batches')."','".fcal_t('daily_activities')."')");
        if(count($tables)!==2 || array_filter($tables,fn($t)=>$t['ENGINE']!=='InnoDB'))return false;
        $required=[
            fcal_t('daily_batches')=>[
                'id'=>['int','NO',0],'original_name'=>['varchar','NO',255],'stored_path'=>['varchar','NO',255],
                'workbook_sha256'=>['char','NO',64],'status'=>['varchar','NO',12],
                'payload_json'=>['longtext','NO',0],'summary_json'=>['longtext','NO',0],'receipt_json'=>['longtext','YES',0],'audit_json'=>['longtext','NO',0],
                'created_at'=>['timestamp','NO',0],'committed_at'=>['datetime','YES',0],'undone_at'=>['datetime','YES',0]
            ],
            fcal_t('daily_activities')=>[
                'id'=>['int','NO',0],'activity_date'=>['date','NO',0],'source_staff_key'=>['char','NO',64],
                'source_staff_name'=>['varchar','NO',160],'employee_id'=>['int','YES',0],'employee_name'=>['varchar','NO',160],
                'activity_text'=>['text','NO',65535],'source_sheet'=>['varchar','NO',80],'source_cell'=>['varchar','NO',20],
                'workbook_sha256'=>['char','NO',64],'batch_id'=>['int','NO',0],'created_at'=>['timestamp','NO',0]
            ]
        ];
        $indexes=[
            fcal_t('daily_batches')=>['PRIMARY'=>['id',0],'idx_acd_batch_status'=>['status,id',1]],
            fcal_t('daily_activities')=>['PRIMARY'=>['id',0],'uq_acd_source_date'=>['activity_date,source_staff_key',0],'uq_acd_employee_date'=>['activity_date,employee_id',0],'idx_acd_employee_range'=>['employee_id,activity_date',1],'idx_acd_batch'=>['batch_id,id',1]]
        ];
        foreach($required as $table=>$columns) {
            $found=aper_query($conn,'SELECT COLUMN_NAME,DATA_TYPE,IS_NULLABLE,CHARACTER_MAXIMUM_LENGTH,EXTRA,COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$table]);
            if(array_diff(array_keys($columns),array_column($found,'COLUMN_NAME')))return false;
            $byName=array_column($found,null,'COLUMN_NAME');
            foreach($columns as $column=>[$type,$nullable,$length])if($byName[$column]['DATA_TYPE']!==$type||$byName[$column]['IS_NULLABLE']!==$nullable||(int)$byName[$column]['CHARACTER_MAXIMUM_LENGTH']<$length)return false;
            if(strpos($byName['id']['EXTRA'],'auto_increment')===false||stripos((string)$byName['created_at']['COLUMN_DEFAULT'],'current_timestamp')===false)return false;
            if($table===fcal_t('daily_batches')&&trim((string)$byName['status']['COLUMN_DEFAULT'],"'")!=='PREVIEW')return false;
            $found=aper_query($conn,'SELECT INDEX_NAME,NON_UNIQUE,GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) cols,SUM(SUB_PART IS NOT NULL) partials FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? GROUP BY INDEX_NAME,NON_UNIQUE',[$table]);
            $found=array_column($found,null,'INDEX_NAME');
            foreach($indexes[$table] as $name=>[$cols,$nonUnique])if(($found[$name]['cols']??'')!==$cols||(int)($found[$name]['NON_UNIQUE']??-1)!==$nonUnique||(int)($found[$name]['partials']??1)!==0)return false;
        }
        return true;
    } catch(Throwable $e) { return false; }
}
function acd_has_rows($conn): bool {
    try {
        if(!acd_ready($conn))return false;
        if(aper_query($conn,'SELECT 1 FROM '.fcal_t('daily_activities').' LIMIT 1'))return true;
        $t=aper_query($conn,"SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".fcal_t('native_daily')."'");
        return $t&&aper_query($conn,'SELECT 1 FROM '.fcal_t('native_daily').' LIMIT 1')?true:false;
    } catch(Throwable $e) { return false; }
}
function acd_require_ready($conn) { if(!acd_ready($conn))throw new RuntimeException(acd_notice(),503); }
function acd_staff_key($name) { return hash('sha256',mb_strtoupper(trim(preg_replace('/[\s\x{00A0}]+/u',' ',(string)$name)),'UTF-8')); }
function acd_valid_date($date) {
    return is_string($date)&&preg_match('/^(20\d\d|2100)-(\d{2})-(\d{2})$/D',$date,$m)&&checkdate((int)$m[2],(int)$m[3],(int)$m[1]);
}
function acd_parse_workbook($path) {
    $out=['rows'=>[],'errors'=>[],'warnings'=>[],'months'=>[],'sha256'=>''];
    $zip=new ZipArchive();$opened=false;
    try {
        if(!is_file($path)||$zip->open($path)!==true)throw new RuntimeException('The daily workbook could not be opened.');
        $opened=true;
        foreach(['xl/workbook.xml','xl/_rels/workbook.xml.rels','xl/sharedStrings.xml'] as $part) {
            $stat=$zip->statName($part);if($stat&&$stat['size']>16*1024*1024)throw new RuntimeException('Workbook XML or shared text exceeds the 16 MiB safety limit. Split the workbook before previewing.');
        }
        $out['sha256']=hash_file('sha256',$path);
        $workbook=simplexml_load_string((string)$zip->getFromName('xl/workbook.xml'),'SimpleXMLElement',LIBXML_NONET);
        if((string)($workbook->workbookPr['date1904']??'')==='1'||(string)($workbook->workbookPr['date1904']??'')==='true')throw new RuntimeException('The 1904 workbook date system is unsupported; save this workbook with the 1900 date system before previewing.');
        $map=acal_xlsx_sheet_map($zip);$sheet=$map['DAILY SCHEDULE']??'';
        if($sheet==='')throw new RuntimeException('No DAILY SCHEDULE sheet was found.');
        $stat=$zip->statName($sheet);if(!$stat||$stat['size']>16*1024*1024)throw new RuntimeException('Daily sheet XML is missing or exceeds the 16 MiB safety limit. Split the workbook before previewing.');
        $shared=acal_xlsx_shared_strings($zip);$rows=acal_xlsx_read_sheet($zip,$sheet,$shared);
        $xml=simplexml_load_string((string)$zip->getFromName($sheet),'SimpleXMLElement',LIBXML_NONET|LIBXML_COMPACT);
        // The native inventory reader trims text and skips uncached formulas; daily provenance must retain and validate them.
        foreach($xml->sheetData->row as $r)foreach($r->c as $cell) {
            $ref=(string)$cell['r'];$type=(string)$cell['t'];
            if($type==='e'||(isset($cell->f)&&(!isset($cell->v)||(string)$cell->v===''))) $out['errors'][]=$ref.': formula/error cell has no valid cached value.';
            if($type==='inlineStr') {
                $text=isset($cell->is->t)?(string)$cell->is->t:'';foreach($cell->is->r as $run)$text.=(string)$run->t;
            } elseif($type==='s') {
                if(!isset($shared[(int)$cell->v]))$out['errors'][]=$ref.': invalid shared text reference.';
                $text=$shared[(int)$cell->v]??'';
            } elseif($type==='str')$text=(string)$cell->v;
            else continue;
            if(trim($text)!=='')$rows[(int)$r['r']][acal_xlsx_col_letters($ref)]=$text;
        }
        if(count($rows)>10000||array_sum(array_map('count',$rows))>100000)throw new RuntimeException('The daily sheet exceeds 10,000 rows or 100,000 nonblank cells. Split the workbook before previewing.');
        ksort($rows);$month=null;$days=[];$header=0;$seen=[];
        foreach($rows as $number=>$cells) {
            $label=(string)($cells['A']??'');
            if(is_numeric($label)) {
                $month=acal_serial_to_date($label);$days=[];$header=$number+1;
                if(!$month||!acd_valid_date($month)||substr($month,8)!=='01'||(float)$label!==(float)(int)$label) { $out['errors'][]='A'.$number.': expected a valid month-start Excel date.';$month=null;continue; }
                $out['months'][]=substr($month,0,7);
                foreach(($rows[$header]??[]) as $col=>$day) {
                    if($col==='A')continue;
                    if(!is_numeric($day)||(int)$day!=(float)$day||!checkdate((int)substr($month,5,2),(int)$day,(int)substr($month,0,4))) { $out['errors'][]=$col.$header.': invalid day for '.$month.'.';continue; }
                    $date=substr($month,0,8).sprintf('%02d',$day);
                    if(in_array($date,$days,true))$out['errors'][]=$col.$header.': duplicate day column.';
                    $days[$col]=$date;
                }
                if(!$days)$out['errors'][]='Row '.$header.': no valid day headers.';
                continue;
            }
            if($number===$header)continue;
            foreach($cells as $col=>$value) {
                if($col==='A'||trim((string)$value)==='')continue;
                $ref=$col.$number;
                if(!$month||!isset($days[$col])||trim($label)==='') { $out['errors'][]=$ref.': activity has no valid month, day or staff label.';continue; }
                if(mb_strlen($label)>160||strlen((string)$value)>65535||strlen($ref)>20) { $out['errors'][]=$ref.': staff label or activity exceeds storage limits.';continue; }
                $key=acd_staff_key($label);$identity=$days[$col].':'.$key;
                if(isset($seen[$identity])) { $out['errors'][]=$ref.': duplicate staff/date in workbook.';continue; }
                $seen[$identity]=true;
                $out['rows'][]=['activity_date'=>$days[$col],'staff_key'=>$key,'staff_name'=>$label,'activity_text'=>(string)$value,'source_sheet'=>'DAILY SCHEDULE','source_cell'=>$ref,'employee_id'=>null];
                if(count($out['rows'])>50000)throw new RuntimeException('The daily sheet exceeds 50,000 activities. Split the workbook before previewing.');
            }
        }
        $out['months']=array_values(array_unique($out['months']));sort($out['months']);
        if(!$out['rows'])$out['errors'][]='No nonblank daily activities were found.';
    } catch(Throwable $e) { $out['errors'][]=$e->getMessage(); }
    finally { if($opened)$zip->close(); }
    return $out;
}
function acd_audit(array $actor,$action) {
    if((int)($actor['id']??0)<1||(int)($actor['effective_id']??0)<1)throw new RuntimeException('A valid actor and effective user are required.');
    return ['action'=>$action,'at'=>gmdate('c'),'actor_id'=>(int)$actor['id'],'actor_name'=>mb_substr((string)($actor['name']??''),0,160),'effective_id'=>(int)$actor['effective_id'],'effective_name'=>mb_substr((string)($actor['effective_name']??''),0,160)];
}
/* MySQL rejects a statement larger than max_allowed_packet with a raw error; stop early with a fix the TC can act on. $packet is for the check script. */
function acd_require_packet_room($conn,$payload,$packet=null) {
    $packet=$packet??(int)(aper_query($conn,'SELECT @@max_allowed_packet p')[0]['p']??0);
    if(strlen($payload)>$packet-65536)throw new RuntimeException('This workbook is too large for this server. Split it into two halves and import each.',422);
}
function acd_create_batch($conn,$original,$stored,$local,array $actor) {
    acd_require_manage();acd_require_ready($conn);$audit=acd_audit($actor,'PREVIEW');$parsed=acd_parse_workbook($local);
    $summary=$parsed;unset($summary['rows']);$summary['count']=count($parsed['rows']);
    $payload=json_encode($parsed['rows'],JSON_THROW_ON_ERROR);
    acd_require_packet_room($conn,$payload);
    aper_query($conn,'INSERT INTO '.fcal_t('daily_batches').'(original_name,stored_path,workbook_sha256,payload_json,summary_json,audit_json) VALUES(?,?,?,?,?,?)',[mb_substr(basename((string)$original),0,255),mb_substr((string)$stored,0,255),$parsed['sha256'],$payload,json_encode($summary,JSON_THROW_ON_ERROR),json_encode([$audit],JSON_THROW_ON_ERROR)]);
    return (int)mysqli_insert_id($conn);
}
function acd_get_batch($conn,$id,$payload=false) {
    $batch=aper_query($conn,'SELECT * FROM '.fcal_t('daily_batches').' WHERE id=?',[(int)$id])[0]??null;
    if(!$batch)return null;
    $batch['summary']=json_decode($batch['summary_json'],true,512,JSON_THROW_ON_ERROR);
    if($payload)$batch['rows']=json_decode($batch['payload_json'],true,512,JSON_THROW_ON_ERROR);
    unset($batch['payload_json']);return $batch;
}
function acd_mapped_rows($conn,array $rows,array $mappings,$ackUnresolved) {
    if(!$rows)throw new RuntimeException('No daily activities are available to commit.');
    $staff=[];foreach($rows as $row)$staff[$row['staff_key']]=$row['staff_name'];
    if(array_diff(array_keys($mappings),array_keys($staff)))throw new RuntimeException('Unknown staff mapping in this preview.');
    $directory=[];
    foreach($staff as $key=>$name) {
        $id=$mappings[$key]??'';
        if($id===''||$id===null) { if(!$ackUnresolved)throw new RuntimeException('Confirm every staff mapping or explicitly acknowledge unresolved historical staff.');$directory[$key]=null;continue; }
        if(!is_scalar($id)||!ctype_digit((string)$id)||(int)$id<1)throw new RuntimeException('Invalid Directory mapping.');
        $person=aper_query($conn,'SELECT id,full_name FROM '.adir_t('directory').' WHERE id=? FOR UPDATE',[(int)$id])[0]??null;
        if(!$person)throw new RuntimeException('A selected Directory employee no longer exists. Read a fresh preview.');
        $directory[$key]=$person;
    }
    $seen=[];
    foreach($rows as &$row) {
        if(!acd_valid_date($row['activity_date']??null)||($row['staff_key']??'')!==acd_staff_key($row['staff_name']??'')||trim((string)($row['activity_text']??''))===''||mb_strlen($row['staff_name'])>160||strlen($row['activity_text'])>65535||($row['source_sheet']??'')!=='DAILY SCHEDULE'||!preg_match('/^[A-Z]{1,3}[1-9][0-9]{0,6}$/D',$row['source_cell']??''))throw new RuntimeException('Stored preview is invalid. Read a fresh workbook.');
        $key=$row['activity_date'].':'.$row['staff_key'];if(isset($seen[$key]))throw new RuntimeException('Duplicate source staff/date in preview.');$seen[$key]=true;
        $person=$directory[$row['staff_key']];$row['employee_id']=$person?(int)$person['id']:null;$row['employee_name']=$person['full_name']??'';
        if($person) { $identity=$row['activity_date'].':employee:'.$person['id'];if(isset($seen[$identity]))throw new RuntimeException('Two source labels map to the same employee/date. Resolve this identity conflict.');$seen[$identity]=true; }
    }unset($row);return $rows;
}
function acd_same_activity(array $stored,array $row) {
    return $stored['activity_date']===$row['activity_date']&&$stored['source_staff_key']===$row['staff_key']&&$stored['source_staff_name']===$row['staff_name']&&$stored['activity_text']===$row['activity_text']&&($stored['employee_id']===null?null:(int)$stored['employee_id'])===$row['employee_id'];
}
function acd_classify($conn,array $rows,$lock=false) {
    $out=['insert'=>[],'skipped'=>0,'conflicts'=>[],'update'=>[],'protected'=>0,'missing'=>[]];$matched=[];
    if(!$rows)return $out;
    $dates=array_column($rows,'activity_date');$keys=array_values(array_unique(array_column($rows,'staff_key')));$employees=array_values(array_unique(array_filter(array_column($rows,'employee_id'))));
    $where='source_staff_key IN ('.implode(',',array_fill(0,count($keys),'?')).')';$values=[min($dates),max($dates),...$keys];
    if($employees) { $where.=' OR employee_id IN ('.implode(',',array_fill(0,count($employees),'?')).')';array_push($values,...$employees); }
    $existing=aper_query($conn,'SELECT * FROM '.fcal_t('daily_activities').' WHERE activity_date>=? AND activity_date<=? AND ('.$where.')'.($lock?' FOR UPDATE':''),$values);
    $bySource=[];$byEmployee=[];$corrected=[];
    if($existing) { try { foreach(aper_query($conn,"SELECT DISTINCT source_id FROM ".fcal_t('activity_corrections')." WHERE source_kind='IMPORTED' AND source_id IN (".implode(',',array_map('intval',array_column($existing,'id'))).')') as $c)$corrected[(int)$c['source_id']]=true; } catch(Throwable $e) { /* no corrections table yet = nothing corrected */ } }
    foreach($existing as $stored) { $bySource[$stored['activity_date'].':'.$stored['source_staff_key']]=$stored;if($stored['employee_id']!==null)$byEmployee[$stored['activity_date'].':'.$stored['employee_id']]=$stored; }
    foreach($rows as $row) {
        $source=$bySource[$row['activity_date'].':'.$row['staff_key']]??null;$employee=$row['employee_id']===null?null:($byEmployee[$row['activity_date'].':'.$row['employee_id']]??null);
        if(!$source&&!$employee)$out['insert'][]=$row;
        elseif($source&&(!$employee||$employee['id']===$source['id'])&&($matched[$source['id']]=true)&&acd_same_activity($source,$row))$out['skipped']++;
        elseif($source&&(!$employee||$employee['id']===$source['id'])) {
            /* Merge: same date + staff, different text/identity -> overwrite the stored row, unless a correction already points at it. */
            if(isset($corrected[(int)$source['id']]))$out['protected']++;else $out['update'][]=[$row,$source];
        }
        else $out['conflicts'][]=$row['source_cell'].' '.$row['activity_date'].' '.$row['staff_name'].': two different people share this date/identity.';
    }
    foreach($existing as $stored)if(empty($matched[$stored['id']])&&count($out['missing'])<60)$out['missing'][]=$stored['activity_date'].' · '.$stored['source_staff_name'];
    return $out;
}
function acd_commit_batch($conn,$id,array $mappings,bool $ackUnresolved,array $actor) {
    acd_require_manage();acd_require_ready($conn);$audit=acd_audit($actor,'COMMITTED');
    try { return aper_tx($conn,function()use($conn,$id,$mappings,$ackUnresolved,$audit) {
        acn_lock($conn);
        $batch=aper_query($conn,'SELECT * FROM '.fcal_t('daily_batches').' WHERE id=? FOR UPDATE',[(int)$id])[0]??null;
        if(!$batch||$batch['status']!=='PREVIEW')throw new RuntimeException('This daily preview is no longer available.');
        $summary=json_decode($batch['summary_json'],true,512,JSON_THROW_ON_ERROR);
        if(!empty($summary['errors']))throw new RuntimeException('Daily workbook errors block commit. Correct the workbook and read a new preview.');
        $rows=acd_mapped_rows($conn,json_decode($batch['payload_json'],true,512,JSON_THROW_ON_ERROR),$mappings,$ackUnresolved);
        acn_import_guard($conn,$rows);
        $classified=acd_classify($conn,$rows,true);
        if($classified['conflicts'])throw new RuntimeException('Daily import conflict: '.implode(' ',array_slice($classified['conflicts'],0,5)).' Nothing was imported.');
        $overwritten=[];
        foreach($classified['update'] as [$row,$stored]) {
            aper_query($conn,'UPDATE '.fcal_t('daily_activities').' SET source_staff_name=?,employee_id=?,employee_name=?,activity_text=?,source_cell=? WHERE id=?',[$row['staff_name'],$row['employee_id'],$row['employee_name'],$row['activity_text'],$row['source_cell'],(int)$stored['id']]);
            $overwritten[]=['id'=>(int)$stored['id'],'new'=>[$row['staff_name'],$row['employee_id'],$row['employee_name'],$row['activity_text'],$row['source_cell']],'old'=>[$stored['source_staff_name'],$stored['employee_id'],$stored['employee_name'],$stored['activity_text'],$stored['source_cell']]];
        }
        foreach($classified['insert'] as $row) {
            aper_query($conn,'INSERT INTO '.fcal_t('daily_activities').'(activity_date,source_staff_key,source_staff_name,employee_id,employee_name,activity_text,source_sheet,source_cell,workbook_sha256,batch_id) VALUES(?,?,?,?,?,?,?,?,?,?)',[$row['activity_date'],$row['staff_key'],$row['staff_name'],$row['employee_id'],$row['employee_name'],$row['activity_text'],$row['source_sheet'],$row['source_cell'],$batch['workbook_sha256'],(int)$id]);
        }
        $receipt=aper_query($conn,'SELECT * FROM '.fcal_t('daily_activities').' WHERE batch_id=? ORDER BY id',[(int)$id]);
        $summary['mappings']=$mappings;$summary['ack_unresolved']=$ackUnresolved;$summary['inserted']=count($receipt);$summary['skipped']=$classified['skipped'];$summary['overwritten']=$overwritten;$summary['protected']=$classified['protected'];$summary['not_in_file']=count($classified['missing']);
        $history=json_decode($batch['audit_json'],true,512,JSON_THROW_ON_ERROR);$history[]=$audit;
        aper_query($conn,"UPDATE ".fcal_t('daily_batches')." SET status='COMMITTED',summary_json=?,receipt_json=?,audit_json=?,committed_at=NOW() WHERE id=?",[json_encode($summary,JSON_THROW_ON_ERROR),json_encode($receipt,JSON_THROW_ON_ERROR),json_encode($history,JSON_THROW_ON_ERROR),(int)$id]);
        return ['inserted'=>count($receipt),'skipped'=>$classified['skipped'],'overwritten'=>count($overwritten)];
    }); } catch(mysqli_sql_exception $e) {
        if(in_array((int)$e->getCode(),[1062,1205,1213],true))throw new RuntimeException('A concurrent daily import changed this date or identity. Nothing was imported; read a fresh preview.');
        throw new RuntimeException('The daily import could not be saved. Nothing was imported; ask the administrator to verify the daily schema.');
    } catch(RuntimeException $e) {
        if($e->getMessage()==='Duplicate Employee Code, email or account link.')throw new RuntimeException('A concurrent daily import changed this date or identity. Nothing was imported; read a fresh preview.');
        if(in_array($e->getMessage(),['Personnel database query could not be prepared.','Personnel database operation failed.'],true))throw new RuntimeException('The daily import could not be saved. Nothing was imported; retry a fresh preview or ask the administrator to verify the daily schema.');
        throw $e;
    }
}
function acd_undo_batch($conn,$id,array $actor,string $confirmation='') {
    acd_require_manage();acd_require_ready($conn);if($confirmation!=='UNDO DAILY IMPORT')throw new RuntimeException('Type UNDO DAILY IMPORT exactly to confirm.');$audit=acd_audit($actor,'UNDONE');
    return aper_tx($conn,function()use($conn,$id,$audit) {
        acn_lock($conn);
        $batch=aper_query($conn,'SELECT * FROM '.fcal_t('daily_batches').' WHERE id=? FOR UPDATE',[(int)$id])[0]??null;
        if(!$batch||$batch['status']!=='COMMITTED')throw new RuntimeException('Only a committed daily import can be undone.');
        $receipt=json_decode($batch['receipt_json'],true,512,JSON_THROW_ON_ERROR);$current=aper_query($conn,'SELECT * FROM '.fcal_t('daily_activities').' WHERE batch_id=? ORDER BY id FOR UPDATE',[(int)$id]);
        if($current!==$receipt)throw new RuntimeException('Daily import rows changed. Undo was blocked; no rows were removed.');
        acx_require_ready($conn);
        if(aper_query($conn,"SELECT c.id FROM ".fcal_t('activity_corrections')." c JOIN ".fcal_t('daily_activities')." a ON a.id=c.source_id WHERE c.source_kind='IMPORTED' AND a.batch_id=? LIMIT 1",[(int)$id]))throw new RuntimeException('This import has corrected activities. Undo was blocked to preserve their history.');
        $dependencies=aper_query($conn,"SELECT TABLE_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME='".fcal_t('daily_activities')."'");
        if($dependencies)throw new RuntimeException('Daily activities have schema dependencies. Undo requires administrator review.');
        foreach($receipt as $row)aper_query($conn,'DELETE FROM '.fcal_t('daily_activities').' WHERE id=? AND batch_id=?',[$row['id'],(int)$id]);
        /* rows this import overwrote: put the old text back only if nobody changed them since */
        foreach((json_decode($batch['summary_json'],true)['overwritten']??[]) as $o)aper_query($conn,'UPDATE '.fcal_t('daily_activities').' SET source_staff_name=?,employee_id=?,employee_name=?,activity_text=?,source_cell=? WHERE id=? AND source_staff_name<=>? AND employee_id<=>? AND employee_name<=>? AND activity_text<=>? AND source_cell<=>?',array_merge($o['old'],[$o['id']],$o['new']));
        $history=json_decode($batch['audit_json'],true,512,JSON_THROW_ON_ERROR);$history[]=$audit;
        aper_query($conn,"UPDATE ".fcal_t('daily_batches')." SET status='UNDONE',audit_json=?,undone_at=NOW() WHERE id=?",[json_encode($history,JSON_THROW_ON_ERROR),(int)$id]);
        return count($receipt);
    });
}
function acd_discard_batch($conn,$id,array $actor=[]) {
    acd_require_manage();acd_require_ready($conn);$audit=acd_audit($actor,'DISCARDED');
    return aper_tx($conn,function()use($conn,$id,$audit) {
        acn_lock($conn);
        $batch=aper_query($conn,'SELECT * FROM '.fcal_t('daily_batches').' WHERE id=? FOR UPDATE',[(int)$id])[0]??null;
        if(!$batch||$batch['status']!=='PREVIEW')throw new RuntimeException('Only a daily preview can be discarded.');
        $history=json_decode($batch['audit_json'],true,512,JSON_THROW_ON_ERROR);$history[]=$audit;
        aper_query($conn,"UPDATE ".fcal_t('daily_batches')." SET status='DISCARDED',audit_json=? WHERE id=?",[json_encode($history,JSON_THROW_ON_ERROR),(int)$id]);
    });
}
function acd_payload(array $rows) {
    return array_map(fn($row)=>['id'=>'daily:'.$row['id'],'kind'=>'daily','date'=>$row['activity_date'],'text'=>$row['activity_text'],'staff_name'=>$row['directory_name']?:($row['employee_name']?:$row['source_staff_name']),'source_staff_name'=>$row['source_staff_name'],'source_sheet'=>$row['source_sheet'],'source_cell'=>$row['source_cell'],'employee_id'=>$row['employee_id']===null?null:(string)$row['employee_id']],$rows);
}
function acd_calendar_rows($conn,$year,array $months=[],array $employeeIds=[],string $q='') {
    if(!(ordesk_is_admin()||adir_can_manage()))throw new RuntimeException(''.fcal_profile()['label'].' coordinator access required.',403);
    if($year<2000||$year>2100)throw new RuntimeException('Invalid daily Calendar year.');acd_require_ready($conn);
    $out=[];
    foreach(acx_rows($conn,sprintf('%04d-01-01',$year),sprintf('%04d-01-01',$year+1)) as $row) {
        if($months&&!in_array((int)substr($row['date'],5,2),array_map('intval',$months),true))continue;
        if($employeeIds&&!in_array((string)$row['employee_id'],array_map('strval',$employeeIds),true))continue;
        $item=acx_payload($row);
        if($q!==''&&mb_stripos($item['text'].' '.$item['staff_name'].' '.$item['source_staff_name'],$q)===false)continue;
        $out[]=$item;
    }
    usort($out,fn($a,$b)=>[$a['date'],$a['staff_name'],$a['id']]<=>[$b['date'],$b['staff_name'],$b['id']]);return $out;
}
function acd_own_rows($conn,int $employee,string $from,string $to) {
    if(!(ordesk_is_admin()||adir_can_manage())&&(int)(af_identity($conn)['id']??0)!==$employee)throw new RuntimeException('Daily activities are limited to your verified identity.',403);
    if($employee<1||!acd_valid_date($from)||!acd_valid_date($to)||$to<=$from||strtotime($to)-strtotime($from)>366*86400)throw new RuntimeException('Invalid own daily activity range.');acd_require_ready($conn);
    $out=[];foreach(acx_rows($conn,$from,$to) as $row)if((int)$row['employee_id']===$employee)$out[]=acx_payload($row);
    usort($out,fn($a,$b)=>[$a['date'],$a['id']]<=>[$b['date'],$b['id']]);return $out;
}
function acd_years($conn) {
    if(!(ordesk_is_admin()||adir_can_manage()))throw new RuntimeException(''.fcal_profile()['label'].' coordinator access required.',403);
    if(!acd_ready($conn))return [];
    $years=array_map('intval',array_column(aper_query($conn,'SELECT DISTINCT YEAR(activity_date) y FROM '.fcal_t('daily_activities').' ORDER BY y DESC'),'y'));
    if(acn_ready($conn))$years=array_merge($years,array_map('intval',array_column(aper_query($conn,'SELECT DISTINCT YEAR(activity_date) y FROM '.fcal_t('native_daily').''),'y')));
    acx_require_ready($conn);
    $years=array_merge($years,array_map('intval',array_column(aper_query($conn,"SELECT DISTINCT YEAR(activity_date) y FROM ".fcal_t('activity_corrections')." WHERE action='EDIT'"),'y')));
    $years=array_values(array_unique($years));rsort($years);return $years;
}
