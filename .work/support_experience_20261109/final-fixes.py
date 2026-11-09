from edit import *
s=read('system_support.php')
anchor="$preferencesOpen=$preferredStart!==''||$preferredEnd!==''||$preferredNote!=='';"
s=s.replace(anchor,anchor+"\n$requestDraft=$savedDraft&&$savedDraft['action']==='create_request'?$savedDraft['fields']:[];\nif($mode==='new'&&!empty($requestDraft['submission_token']))$newRequestToken=$requestDraft['submission_token'];",1)
start=s.index('<form method="post" enctype="multipart/form-data" data-support-submit data-support-request>')
end=s.index('</form>',start)
form=s[start:end]
form=form.replace("$value==='SYSTEM_PROBLEM'", "$value===($requestDraft['request_type']??'SYSTEM_PROBLEM')")
form=form.replace("$value==='NORMAL'", "$value===($requestDraft['impact']??'NORMAL')")
form=form.replace('name="subject" maxlength=', 'name="subject" value="<?php echo ss_h($requestDraft[\'subject\']??\'\'); ?>" maxlength=',1)
form=form.replace('ss_h($currentModule)', "ss_h($requestDraft['module_area']??$currentModule)")
form=form.replace('ss_h($currentPagePath)', "ss_h($requestDraft['page_path']??$currentPagePath)")
form=form.replace('Briefly describe the problem or improvement you need."></textarea>', 'Briefly describe the problem or improvement you need."><?php echo ss_h($requestDraft[\'description\']??\'\'); ?></textarea>',1)
form=form.replace('name="extra_when_happened" maxlength=', 'name="extra_when_happened" value="<?php echo ss_h($requestDraft[\'extra_when_happened\']??\'\'); ?>" maxlength=',1)
form=form.replace('Tell us which page or action you need access to."></textarea>', 'Tell us which page or action you need access to."><?php echo ss_h($requestDraft[\'extra_permission_needed\']??\'\'); ?></textarea>',1)
form=form.replace('Briefly describe the report or data you need."></textarea>', 'Briefly describe the report or data you need."><?php echo ss_h($requestDraft[\'extra_report_data_needed\']??\'\'); ?></textarea>',1)
form=form.replace('data-extra="ACCESS_PERMISSION" hidden', 'data-extra="ACCESS_PERMISSION" <?php echo ($requestDraft[\'request_type\']??\'SYSTEM_PROBLEM\')!==\'ACCESS_PERMISSION\'?\'hidden\':\'\'; ?>')
form=form.replace('data-extra="REPORT_DATA" hidden', 'data-extra="REPORT_DATA" <?php echo ($requestDraft[\'request_type\']??\'SYSTEM_PROBLEM\')!==\'REPORT_DATA\'?\'hidden\':\'\'; ?>')
s=s[:start]+form+s[end:];write('system_support.php',s)
s=read('support_calendar.php')
s=s.replace("}catch(Throwable $e){http_response_code(400);exit('Invalid calendar date or view.');}\n$display=ss_text($_GET['display']??'calendar',10);if(!in_array($display,['calendar','gantt'],true)){http_response_code(400);exit('Invalid calendar display.');}","    $display=ss_text($_GET['display']??'calendar',10);if(!in_array($display,['calendar','gantt'],true))throw new InvalidArgumentException('Invalid calendar display.');\n}catch(Throwable $e){http_response_code(400);exit('Invalid calendar date or view.');}")
write('support_calendar.php',s)
# Extend group 2 with real rendered input/textarea fragments to verify no-JS recovery.
name='tasks/support-calendar/check.php';s=read(name)
anchor="    $t=token('new_request');$input="
extra=r'''
    $page=file_get_contents($root.'/system_support.php');$requestDraft=['subject'=>'Preserved <subject>','description'=>'Private <script>alert(1)</script>'];
    preg_match('/<input[^>]+name="subject"[^\n]+?maxlength="180"[^>]*>/', $page, $match);
    check(!empty($match),'server-rendered subject fragment exists');
    ob_start();eval('?>'.$match[0]);$rendered=ob_get_clean();
    check(str_contains($rendered,'Preserved &lt;subject&gt;'),'subject survives failure without client draft script');
    preg_match('/<textarea[^>]+name="description".*?<\/textarea>/s',$page,$match);
    ob_start();eval('?>'.$match[0]);$rendered=ob_get_clean();
    check(str_contains($rendered,'&lt;script&gt;')&&!str_contains($rendered,'<script>'),'description recovers escaped on server');
'''
assert s.count(anchor)==1;s=s.replace(anchor,extra+anchor,1)
end=s.rindex('\n}',0,s.rindex('echo json_encode'))
s=s[:end]+'''\n    $output=[];$exit=1;exec('node '.escapeshellarg($root.'/.work/support_experience_20261109/client-check.cjs'),$output,$exit);check($exit===0,'client adapter and compiled CSS safety assertions: '.implode(' ',$output));\n'''+s[end:]
write(name,s)
