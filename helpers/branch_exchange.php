<?php
/* V2.728: read-only import preview; confirmation uses the guarded atomic create_record action. */
function br_exchange_preview($db,array $files){
    $f=$files['workbook']??null;
    if(!$f||is_array($f['name']??null)||($f['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK)throw new InvalidArgumentException('Choose an Excel workbook or PDF.');
    if($f['size']>10485760)throw new InvalidArgumentException('Maximum workbook size: 10 MB.');
    if(!is_uploaded_file($f['tmp_name']))throw new InvalidArgumentException('Invalid upload.');
    $ext=strtolower(pathinfo($f['name'],PATHINFO_EXTENSION));
    if($ext==='pdf')return ['ok'=>true,'manual'=>true,'message'=>'PDF extraction requires manual verification. Open New Entry, verify the document details and attach this PDF before saving. No information has been inferred or saved.'];
    $rows=[];
    if($ext==='xlsx'){
        if(!class_exists('ZipArchive'))throw new InvalidArgumentException('XLSX import requires the PHP zip extension. No records were saved.');
        $zip=new ZipArchive();if($zip->open($f['tmp_name'])!==true)throw new InvalidArgumentException('Invalid XLSX workbook.');
        try{
            if($zip->numFiles>1000)throw new InvalidArgumentException('Workbook is too complex.');
            $bytes=0;for($i=0;$i<$zip->numFiles;$i++){$stat=$zip->statIndex($i);$bytes+=$stat['size'];}if($bytes>30000000)throw new InvalidArgumentException('Expanded workbook exceeds 30 MB.');
            $read=function($name)use($zip){$text=$zip->getFromName($name);if($text===false)return null;if(stripos($text,'<!DOCTYPE')!==false||stripos($text,'<!ENTITY')!==false)throw new InvalidArgumentException('Unsafe workbook XML.');$xml=simplexml_load_string($text,'SimpleXMLElement',LIBXML_NONET);if(!$xml)throw new InvalidArgumentException('Invalid workbook XML.');return $xml;};
            $strings=[];$shared=$read('xl/sharedStrings.xml');if($shared)foreach($shared->xpath('//*[local-name()="si"]') as $si){$str='';foreach($si->xpath('.//*[local-name()="t"]') as $t)$str.=(string)$t;$strings[]=$str;}
            $sheet=$read('xl/worksheets/sheet1.xml');if(!$sheet)throw new InvalidArgumentException('The first worksheet is missing.');
            foreach($sheet->xpath('//*[local-name()="sheetData"]/*[local-name()="row"]') as $row){$cells=[];foreach($row->xpath('./*[local-name()="c"]') as $c){preg_match('/^([A-Z]+)/',(string)$c['r'],$m);$col=0;foreach(str_split($m[1]??'A') as $letter)$col=$col*26+ord($letter)-64;$v=$c->xpath('./*[local-name()="v"]');$value=(string)($v[0]??'');if((string)$c['t']==='s')$value=$strings[(int)$value]??'';if((string)$c['t']==='inlineStr'){$value='';foreach($c->xpath('.//*[local-name()="t"]') as $t)$value.=(string)$t;}if($c->xpath('./*[local-name()="f"]'))throw new InvalidArgumentException('Replace formulas with verified values before importing.');$cells[$col-1]=$value;}if($cells){$max=max(array_keys($cells));$rows[]=array_replace(array_fill(0,$max+1,''),$cells);}if(count($rows)>501)throw new InvalidArgumentException('Import up to 500 records at a time.');}
        }finally{$zip->close();}
    }elseif($ext==='xls'){
        $text=file_get_contents($f['tmp_name']);if(stripos($text,'<!DOCTYPE')!==false||stripos($text,'<!ENTITY')!==false)throw new InvalidArgumentException('Unsafe workbook.');
        if(!str_contains($text,'urn:schemas-microsoft-com:office:spreadsheet'))throw new InvalidArgumentException('Binary XLS needs manual conversion to XLSX in Excel. No records were saved.');
        $xml=simplexml_load_string($text,'SimpleXMLElement',LIBXML_NONET);if(!$xml)throw new InvalidArgumentException('Invalid Excel XML.');
        foreach($xml->xpath('//*[local-name()="Worksheet"][1]/*[local-name()="Table"]/*[local-name()="Row"]') as $r){$row=[];foreach($r->xpath('./*[local-name()="Cell"]') as $c){$v=$c->xpath('./*[local-name()="Data"]');$row[]=(string)($v[0]??'');}$rows[]=$row;if(count($rows)>501)throw new InvalidArgumentException('Import up to 500 records at a time.');}
    }else throw new InvalidArgumentException('Use XLSX, Excel XML XLS or PDF.');
    if(count($rows)<2)throw new InvalidArgumentException('Workbook needs column headings and at least one record.');
    $headers=array_map(fn($v)=>strtolower(trim($v)),array_shift($rows));if(count($headers)!==count(array_unique($headers)))throw new InvalidArgumentException('Column headings must be unique.');
    $catalog=br_data($db);$preview=[];
    foreach($rows as $index=>$row){$get=function($key)use($headers,$row){$i=array_search($key,$headers,true);return $i===false?'':trim((string)($row[$i]??''));};$errors=[];
        $matches=array_values(array_filter($catalog['branches'],fn($b)=>in_array(strtoupper($get('branch name')),[strtoupper(trim($b['name'])),strtoupper(trim($b['code']))],true)));
        $branch=count($matches)===1?$matches[0]:null;if(!$branch)$errors[]='Branch name must match one existing branch.';
        $types=array_values(array_filter($catalog['templates'],fn($t)=>strcasecmp($t['name'],$get('permit type'))===0&&strcasecmp($t['name'],'Permit Details PDF')!==0));$type=$types[0]??null;if(!$type)$errors[]='Permit type must match an existing type.';
        $year=$get('year');if(!preg_match('/^(19|20|21)\d{2}$/D',$year))$errors[]='Year is required (1900–2199).';
        $period=strtolower($get('period'));if(!in_array($period,['past','current','upcoming'],true))$errors[]='Period must be past, current or upcoming.';
        if($branch){if($branch['mappingIssue'])$errors[]=$branch['mappingIssue'];foreach(['legal company'=>'companyName','area'=>'area'] as $heading=>$key)if($get($heading)!==''&&strcasecmp($get($heading),$branch[$key])!==0)$errors[]='Incorrect '.$heading.' for this branch.';}
        $fields=[];if($type)foreach($type['fields'] as $field){$value=$get(strtolower($field['label']));if($value===''&&$field['required'])$errors[]=$field['label'].' is required.';if($value!==''&&br_date_field($field['label'])&&!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$value))$errors[]=$field['label'].' must use YYYY-MM-DD text.';$fields[$field['key']]=$value;}
        $preview[]=['row'=>$index+2,'branch'=>$branch,'type'=>$type,'year'=>$year,'period'=>$period,'fields'=>$fields,'errors'=>$errors,'attachment'=>$get('supporting file')];
    }
    return ['ok'=>true,'rows'=>$preview];
}
