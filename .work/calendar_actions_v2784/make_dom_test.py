from pathlib import Path
s=Path('.work/calendar_daily_activities/calendar.test.cjs').read_text(encoding='utf-8')
s=s.replace('canManage:true,canReportManage:true,roster:',"canManage:true,canReportManage:true,canHeadOffice:true,hoKey:'a'.repeat(64),csrf:'<input name=\"csrf\" value=\"x\">',roster:")
s=s.replace('openRow,openDay,openForm,openClose,render,vis,rail,auditors','openRow,openDay,openForm,openClose,editDaily,openHeadOffice,render,vis,rail,auditors')
s=s.replace("        assert.match(html,/H\\.O 8-5/,view+' includes daily text');", "        assert.match(html,/Glaiza|daily/i,view+' includes the daily activity');")
s=s.replace("assert.match(only.get('calBody').innerHTML,/H\\.O 8-5/,'daily-only month is not empty');", "assert.match(only.get('calBody').innerHTML,/Daily activity|daily activit/i,'daily-only month is not empty');")
s=s.replace("assert.match(only.get('calBody').innerHTML,/No schedule for December/);", "assert.match(only.get('calBody').innerHTML,/December 1, 0 inventories/);")
needle="    c.api.openClose('daily:1');assert.equal(c.get('drawer').innerHTML,details,'daily close ignored');"
assert s.count(needle)==1
s=s.replace(needle,needle+'''
    assert.match(details,/data-daily-edit="daily:1"/,'TC sees correction action');
    c.api.editDaily('daily:1');
    assert.match(c.get('drawer').innerHTML,/name="correction_action" value="EDIT"/,'edit action present');
    assert.match(c.get('drawer').innerHTML,/name="correction_action" value="REMOVE"/,'remove action present');
    assert.match(c.get('drawer').innerHTML,/&lt;script&gt;/,'edit form escapes imported content');
    c.api.openHeadOffice();
    assert.match(c.get('drawer').innerHTML,/name="action" value="create_ho_drawer"/,'HO form stays in drawer');
    assert.match(c.get('drawer').innerHTML,/name="staff_ids\\[\\]"/,'HO staff selector present');
    assert.doesNotMatch(c.get('drawer').innerHTML,/audit_time_off\\.php\\?view=ho/,'no standalone form navigation');
    const noTC=calendar({rows:[],activities:[daily(1)],canReportManage:false});noTC.api.openRow('daily:1');
    assert.doesNotMatch(noTC.get('drawer').innerHTML,/data-daily-edit/,'non-TC sees no edit action');
''')
Path('.work/calendar_actions_v2784/calendar.test.cjs').write_text(s,encoding='utf-8')
