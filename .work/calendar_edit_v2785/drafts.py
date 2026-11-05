from pathlib import Path
p=Path('assets/audit_calendar.js');s=p.read_bytes().decode();nl='\r\n' if '\r\n' in s else '\n'
s=s.replace('let lastFocus = null, AD = null;', 'let lastFocus = null, AD = null;'+nl+'    const activityDrafts = new Map();',1)
s=s.replace("        AD = null;"+nl+"        if (lastFocus", "        AD = null;"+nl+"        activityDrafts.clear();"+nl+"        if (lastFocus",1)
s=s.replace('        AD = null;'+nl+'        show(\'<form method="post" action="audit_calendar.php" id="dailyCorrection"', '        if (AD && AD.activity) activityDrafts.set(AD.activity.id, AD);'+nl+'        AD = null;'+nl+'        show(\'<form method="post" action="audit_calendar.php" id="dailyCorrection"',1)
s=s.replace("        const currentMissing = r.employee_id", "        const savedFields = activityDrafts.get('fields:' + r.id);"+nl+"        if (savedFields) Object.assign(r, savedFields);"+nl+"        const currentMissing = r.employee_id",1)
s=s.replace('        renderForm();'+nl+'    }'+nl+'    function openHeadOffice', "        if (activity && activityDrafts.has(activity.id)) AD = activityDrafts.get(activity.id);"+nl+'        renderForm();'+nl+'    }'+nl+'    function openHeadOffice',1)
s=s.replace("if ((n = q('[data-daily-branch]'))) { editDaily(n.dataset.dailyBranch); return; }", "if ((n = q('[data-daily-branch]'))) { activityDrafts.set('fields:' + n.dataset.dailyBranch, {date: $('corDate').value, employee_id: $('corStaff').value, text: $('corText').value}); editDaily(n.dataset.dailyBranch); return; }",1)
s=s.replace("if (q('[data-ho]')) { openHeadOffice(); return; }", "if (q('[data-ho]')) { if (AD && AD.activity) editDaily(AD.activity.id, true); else openHeadOffice(); return; }",1)
p.write_bytes(s.encode())
