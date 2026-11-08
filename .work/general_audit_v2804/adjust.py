from pathlib import Path
exec(Path('.work/general_audit_v2804/backend.py').read_text().split("edit('helpers/audit_calendar_requests.php'")[0])
# daisyUI components share the installed Tailwind namespace.
p=Path('assets/audit_calendar.js');s=p.read_bytes().decode()
import re
s=re.sub(r'(?<![\w:-])sched-(btn(?:-primary)?|checkbox|select|input|textarea)',r'tw:sched-\1',s)
p.write_bytes(s.encode())
# Persist entered correction drafts, including instruction edits on failed validation.
edit('audit_calendar.php',"        if ($action === 'correct_activity') {\n            acal_redirect", "        if ($action === 'correct_activity') {\n            $_SESSION['acal_correction_retry'] = $_POST;\n            acal_redirect")
edit('audit_calendar.php',"    $calPayload['branchRetry'] =", "    $calPayload['correctionRetry'] = $_SESSION['acal_correction_retry'] ?? null;\n    unset($_SESSION['acal_correction_retry']);\n    $calPayload['branchRetry'] =")
edit('assets/audit_calendar.js',"        const currentMissing = r.employee_id", "        const retry = data.correctionRetry;\n        if (retry && retry.source_id === match[2] && retry.source_kind === (match[1] ? 'NATIVE' : 'IMPORTED')) {\n            r = Object.assign({}, r, {date:retry.activity_date || r.date, employee_id:retry.employee_id || r.employee_id, text:retry.activity_text || r.text});\n            if (r.instruction && typeof retry.instruction_remarks === 'string') r.instruction = Object.assign({}, r.instruction, {remarks:retry.instruction_remarks});\n            data.correctionRetry = null;\n        }\n        const currentMissing = r.employee_id")
edit('assets/audit_calendar.js',"    else if (canManage && open.add) openForm({date: open.date || ''});", "    else if (data.correctionRetry && canReportManage) editDaily('daily:' + (data.correctionRetry.source_kind === 'NATIVE' ? 'native:' : '') + data.correctionRetry.source_id, true);\n    else if (canManage && open.add) {if (data.branchRetry) openForm({date:open.date || ''}); else assignmentChoice(open.date || st.sel);}")
# Raw original date-only types remain unchanged; explicit type selection updates the review.
# Review gets invalidated by programmatic changes as well as ordinary input.
edit('assets/audit_calendar.js',"    function formClick(e) {\n        const t", "    function formClick(e) {\n        const currentForm = drawer.querySelector('form'); if (currentForm) delete currentForm.dataset.reviewed;\n        dirty = true;\n        const t")
edit('assets/audit_calendar.js',"if (q('[data-team-all]') && HO) { HO.selected", "if (q('[data-team-all]') && HO) { delete $('hoForm').dataset.reviewed; HO.selected")
edit('assets/audit_calendar.js',"if (q('[data-team-clear]') && HO) { HO.selected", "if (q('[data-team-clear]') && HO) { delete $('hoForm').dataset.reviewed; HO.selected")
# Prevent renamed unknown branch creation; existing rows retain historical branch identity.
edit('audit_calendar.php',"                $row=acal_entry_from_post($post,$entryYear);", "                $row=acal_entry_from_post($post,$entryYear);\n                if(!$existing&&!isset(acal_branch_suggestions($conn)['branches'][$row['branch_code']]))throw new RuntimeException('Choose an existing branch code from the branch list.',422);")
print('Namespaced framework classes and retry/review boundaries corrected')
