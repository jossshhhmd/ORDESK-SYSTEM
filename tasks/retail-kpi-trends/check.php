<?php
// Retail KPI trends V2.915 (PLAN T5). Runs the real functions from assets/branch_records.js in node with a tiny fixture. CLI only, no DB.
if (PHP_SAPI !== 'cli') exit(1);
$root = dirname(__DIR__, 2);
$fail = 0;
$ok = function (bool $cond, string $msg) use (&$fail) { echo ($cond ? 'PASS ' : 'FAIL ') . $msg . PHP_EOL; if (!$cond) $fail++; };
$js = file_get_contents("$root/assets/branch_records.js");
$a = strpos($js, 'let renewalDayCache'); $b = strpos($js, 'function statusFromLabel'); $c = strpos($js, 'function summaryTotalsChart'); $d = strpos($js, '/* V2.909');
if ($a === false || $b === false || $c === false || $d === false) { echo "FAIL source markers not found" . PHP_EOL; exit(1); }
$body = substr($js, $a, $b - $a) . "\n" . substr($js, $c, $d - $c);

$node = trim((string)shell_exec(PHP_OS_FAMILY === 'Windows' ? 'where node 2>NUL' : 'command -v node 2>/dev/null'));
if ($node === '') {
    echo "MODE string asserts (node not installed, behaviour NOT executed)" . PHP_EOL;
    $ok(strpos($js, 'd?\'<i aria-hidden="true">\'') !== false || strpos($js, 'br-trend-') !== false, 'S3 trend badge classes in source');
    $ok(strpos($js, '<svg class="br-spark" viewBox="0 0 66 20" aria-hidden="true"') !== false, 'S3 spark svg aria-hidden');
    $ok(strpos($js, "'Up '+d") !== false && strpos($js, "'Down '+-d") !== false && strpos($js, "'No change'") !== false, 'S3 aria sentence');
    exit($fail ? 1 : 0);
}
echo "MODE node fixture" . PHP_EOL;

$script = <<<'JS'
const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
let data={branches:[],records:[],templates:[]};
const filterState=()=>({}),filtered=()=>data.records.slice(),companyKey=b=>b.company||'',visibleTemplates=()=>data.templates,template=k=>data.templates.find(t=>t.key===k),calendarValue=v=>v,hasDocumentDetails=()=>false,ringHTML=()=>'',documentExpiryInfo=()=>({}),viewURL=()=>'',selectedStatus='';
__BODY__
const iso=(d,n)=>new Date(Date.parse(d)+n*86400000).toISOString().slice(0,10);
const out={};
// S1
const today=manilaToday(),[y,m]=today.split('-').map(Number),prevEnd=new Date(Date.UTC(y,m-1,0)).toISOString().slice(0,10);
const tpl={key:'t1',name:'Permit',fields:[{key:'exp',label:'Expiry Date'}]};
data={templates:[tpl],branches:[{key:'b1',area:'A',code:'1',name:'B'}],records:[
 {key:'old',branchKey:'b1',typeKey:'t1',year:'2025',period:'current',updatedAt:'1',template:tpl.fields,fields:{exp:iso(prevEnd,-10)},attachments:[{createdAt:iso(prevEnd,-30)+' 08:00:00'}]},
 {key:'new',branchKey:'b1',typeKey:'t1',year:'2026',period:'current',updatedAt:'2',template:tpl.fields,fields:{exp:iso(today,400)},attachments:[{createdAt:today+' 08:00:00'}]}]};
const a1=analytics(),prev=analytics(prevEnd),t1=trendSeries(a1);
out.s1={prevExpired:prev.sum('expired'),todayExpired:a1.sum('expired'),p4:t1[4].expired,p5:t1[5].expired,len:t1.length,
 same:['missing','expired','soon','valid'].every(k=>analytics(today).sum(k)===a1.sum(k))};
// S2
data={templates:[],branches:[],records:[]};
let err='';try{const a=analytics(),t=trendSeries(a);out.s2={equal:t.every(p=>p.missing===t[0].missing&&p.expired===t[0].expired&&p.soon===t[0].soon&&t[0].missing===0),len:t.length,
 html:summaryTotalsChart([['Branches',0],['Missing',0],['Expired',0],['Soon',0]],[],a,t)};}catch(e){err=String(e);}
out.s2err=err;
// S3
const pts=(mi,ex,so)=>[0,1,2,3,4,5].map(j=>({d:'2026-0'+(j+1)+'-28',missing:mi[j],expired:ex[j],soon:so[j]}));
const head=[['Branches',3],['Missing',3],['Expired',1],['Soon',1]],more=[];
const ra={results:[]};
out.s3a=summaryTotalsChart(head,more,ra,pts([0,0,0,0,1,3],[0,0,0,0,2,1],[0,0,0,0,0,1]));
out.s3b=summaryTotalsChart(head,more,ra,pts([0,0,0,0,2,2],[0,0,0,0,0,1],[0,0,0,0,3,1]));
console.log(JSON.stringify(out));
JS;
$js_code = str_replace('__BODY__', $body, $script);
$tmp = tempnam(sys_get_temp_dir(), 'kpi') . '.js';
file_put_contents($tmp, $js_code);
$raw = shell_exec('node ' . escapeshellarg($tmp) . ' 2>&1');
@unlink($tmp);
$r = json_decode((string)$raw, true);
if (!is_array($r)) { echo "FAIL node run: " . trim((string)$raw) . PHP_EOL; exit(1); }

$s1 = $r['s1'];
$ok($s1['prevExpired'] === 1 && $s1['todayExpired'] === 0 && $s1['p4'] === 1 && $s1['p5'] === 0 && $s1['len'] === 6, 'S1 AC5 renewed doc: Expired 1 at last month end, 0 today (badge down 1)');
$ok($s1['same'] === true, 'S1 analytics(today) totals equal analytics()');

$ok($r['s2err'] === '' && !empty($r['s2']['equal']) && $r['s2']['len'] === 6, 'S2 AC6 0 documents: 6 equal zero points, no error' . ($r['s2err'] ? ': ' . $r['s2err'] : ''));
$h2 = $r['s2']['html'] ?? '';
$ok(substr_count($h2, 'No change') >= 6 && strpos($h2, 'br-trend-flat') !== false && strpos($h2, 'br-trend-bad') === false, 'S2 AC6 flat badges say No change');

// S3: split headline buttons per KPI
$btn = function (string $h, string $kpi) { preg_match('/<button[^>]*data-br-kpi="' . $kpi . '".*?<\/button>/s', $h, $m); return $m[0] ?? ''; };
$a = $r['s3a']; $b = $r['s3b'];
$ok(strpos($btn($a, 'missing'), 'br-trend-bad') !== false && strpos($btn($a, 'missing'), 'Up 2 since') !== false, 'S3 Missing up 2 = bad + "Up 2 since"');
$ok(strpos($btn($a, 'expired'), 'br-trend-good') !== false && strpos($btn($a, 'expired'), 'Down 1 since') !== false, 'S3 Expired down 1 = good + "Down 1 since"');
$ok(strpos($btn($a, 'soon'), 'br-trend-warn') !== false, 'S3 Soon up = warn');
$ok(strpos($btn($b, 'soon'), 'br-trend-good') !== false && strpos($btn($b, 'expired'), 'br-trend-bad') !== false && strpos($btn($b, 'missing'), 'br-trend-flat') !== false && strpos($btn($b, 'missing'), 'No change since') !== false, 'S3 Soon down = good, Expired up = bad, Missing zero = flat + "No change since"');
$ok(substr_count($a, '<svg class="br-spark" viewBox="0 0 66 20" aria-hidden="true"') === 3 && strpos($btn($a, 'all'), 'br-spark') === false && strpos($a, 'br-trend-note') !== false, 'S3 3 aria-hidden sparklines (not on Branches tile) + caption');
exit($fail ? 1 : 0);
