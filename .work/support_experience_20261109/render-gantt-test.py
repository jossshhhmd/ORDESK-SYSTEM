from edit import *
name='tasks/support-calendar/check.php';s=read(name)
s=s.replace("$renderDate='2035-02-01') {", "$renderDate='2035-02-01',$renderDisplay='calendar',$renderGantt=null) {",1)
s=s.replace("$display='calendar';$gantt=['rows'=>[],'total'=>0,'page'=>1,'pages'=>1];", "$display=$renderDisplay;$gantt=$renderGantt??['rows'=>[],'total'=>0,'page'=>1,'pages'=>1];",1)
anchor="    $output=[];$exit=1;exec("
tests=r'''
    $rendered=calendar_view(['public_owner_label'=>'Fixture owner'],[],true,true,false,'','2040-02-01','gantt',$first);
    $dom=html_document($rendered);
    check($dom->query('//ul[@class="sc-work-list"]/li')->length===25,'actual Gantt server template renders bounded accessible work list');
    $json=$dom->evaluate('string(//script[@id="support-gantt-data"])');$payload=json_decode($json,true,512,JSON_THROW_ON_ERROR);
    check(count($payload)===25&&!str_contains($json,'PRIVATE'),'actual chart payload matches public page and excludes drafts');
    check(str_contains($rendered,'Showing 1–25 of 31')&&str_contains($rendered,'Groups can continue'),'actual template reports total and partial grouping');
    check($dom->query('//div[@id="support-gantt"]')->length===1&&str_contains($rendered,'All work is available in the list below'),'actual timeline has useful no-JS fallback');
'''
assert s.count(anchor)==1;s=s.replace(anchor,tests+anchor,1);write(name,s)
