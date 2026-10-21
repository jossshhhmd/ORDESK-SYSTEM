<?php
$root=dirname(__DIR__,2);
function tokens($file){return array_values(array_map(fn($t)=>is_array($t)?[$t[0],$t[1]]:$t,array_filter(token_get_all(file_get_contents($file)),fn($t)=>!is_array($t)||!in_array($t[0],[T_INLINE_HTML,T_WHITESPACE,T_COMMENT,T_DOC_COMMENT,T_CONSTANT_ENCAPSED_STRING]))));}
foreach(['audit_directory.php','audit_team.php','helpers/audit_personnel.php','helpers/audit_directory.php'] as $rel){if(tokens($root.'/'.$rel)!==tokens($root.'/_codex_backups/V2.691_20261021/'.$rel))throw new Exception('Non-copy PHP tokens changed: '.$rel);echo $rel.': non-copy PHP tokens unchanged'.PHP_EOL;}
