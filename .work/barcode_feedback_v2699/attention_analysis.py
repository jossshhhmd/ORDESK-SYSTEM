from pathlib import Path
p=Path('.work/barcode_feedback_v2699/prepare_analysis.php'); s=p.read_text(encoding='utf-8'); s=s.replace("foreach(['bfi_sql_text'", "function bfi_optional_rows($c,$sql,$types='',...$values) { $GLOBALS['captured']=[$sql,strlen($types)]; return [['n'=>0]]; }\nforeach(['bfi_attention','bfi_sql_text'")
s=s.replace("0 AS verified_qty,CONVERT(", "0 AS verified_qty,0 AS version,NOW() AS updated_at,CONVERT(")
needle=" foreach($sqls as $name=>[$sql,$expected]) {"
s=s.replace(needle,""" foreach([false,true] as $review) foreach([false,true] as $countOnly) {
  $GLOBALS['captured']=null; bfi_attention($c,$review,'',$countOnly);
  if($GLOBALS['captured']) $sqls[($review?'review':'branch').($countOnly?'_attention_count':'_attention_rows')]=$GLOBALS['captured'];
 }
"""+needle)
s=s.replace("if($GLOBALS['tasks']) {\n   $sql=", "if($GLOBALS['tasks']) {\n   $sql=str_replace('LEFT JOIN barcode_feedback bf',trim($join),$sql);\n   $sql=")
# trim(join) includes ON; replace only full original join to avoid duplicated ON.
s=s.replace("str_replace('LEFT JOIN barcode_feedback bf',trim($join),$sql)", "str_replace('LEFT JOIN barcode_feedback bf ON bf.request_id=br.id',trim($join),$sql)")
p.write_text(s,encoding='utf-8')
