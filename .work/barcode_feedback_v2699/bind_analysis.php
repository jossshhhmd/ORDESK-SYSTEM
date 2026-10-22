<?php
// Static tokenizer inspection only. Does not include or run application PHP.
$files=array_filter(file('.work/barcode_feedback_v2699/FILES.txt',FILE_IGNORE_NEW_LINES),fn($f)=>str_ends_with($f,'.php'));
$out=['literal_contracts'=>[],'dynamic_contracts'=>[]]; $bad=[];
foreach($files as $file){
 $ts=token_get_all(file_get_contents($file)); $n=count($ts);
 for($i=0;$i<$n;$i++){
  $t=$ts[$i]; if(!is_array($t)||$t[0]!==T_STRING||!in_array($t[1],['bfi_rows','bfi_write','bfi_query','bfi_optional_rows'],true)) continue;
  $prev=$i-1;while($prev>=0&&is_array($ts[$prev])&&$ts[$prev][0]===T_WHITESPACE)$prev--;
  if($prev>=0&&is_array($ts[$prev])&&$ts[$prev][0]===T_FUNCTION)continue;
  $j=$i+1;while($j<$n&&is_array($ts[$j])&&$ts[$j][0]===T_WHITESPACE)$j++; if(($ts[$j]??null)!=='(')continue;
  $level=1;$args=[];$arg='';
  for($j++;$j<$n;$j++){ $v=is_array($ts[$j])?$ts[$j][1]:$ts[$j];
   if(!is_array($ts[$j])){ if(in_array($v,['(','[','{'],true))$level++; if(in_array($v,[')',']','}'],true))$level--; if($level===0){$args[]=trim($arg);break;} if($v===','&&$level===1){$args[]=trim($arg);$arg='';continue;} }
   $arg.=$v;
  }
  $types=$args[2]??"''"; $row=['file'=>$file,'line'=>$t[2],'call'=>$t[1]];
  if(!preg_match("/^'([idsb]*)'$/D",$types,$m)||str_contains(implode('',$args),'...')){$out['dynamic_contracts'][]=$row;continue;}
  $row['types']=$m[1];$row['values']=max(0,count($args)-3);$row['ok']=strlen($m[1])===$row['values'];
  if(isset($args[1])&&preg_match('/^([\x27\x22])(?:\\\\.|(?!\1).)*\1$/sD',$args[1])){ $row['placeholders']=substr_count($args[1],'?');$row['ok']=$row['ok']&&$row['placeholders']===strlen($m[1]); }
  $out['literal_contracts'][]=$row;if(!$row['ok'])$bad[]=$row;
 }
}
$out['failures']=$bad;echo json_encode($out,JSON_PRETTY_PRINT); exit($bad?1:0);
