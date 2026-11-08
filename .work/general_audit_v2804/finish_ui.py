from pathlib import Path
exec(Path('.work/general_audit_v2804/backend.py').read_text().split("edit('helpers/audit_calendar_requests.php'")[0])
edit('assets/audit_calendar.js',"        updForm(true);\n        if (AD.focusDate", "        if (AD.teamEdit) syncTeam();\n        updForm(true);\n        if (AD.focusDate")
# Do not replace HO drafts with a new random operation key after a tab switch.
edit('assets/audit_calendar.js',"            + (canManage ? '<div class=\"row\"><button type=\"button\" class=\"btn primary\" data-addday=\"' + date + '\">+ Add schedule on ' + esc(short(date)) + '</button></div>' : '')", "            + (canManage ? '<div class=\"acal-type-choice\"><button type=\"button\" class=\"btn primary\" data-day-office=\"' + date + '\">Head Office assignment</button><button type=\"button\" class=\"btn\" data-day-branch=\"' + date + '\">On-site assignment</button></div>' : '')")
edit('assets/audit_calendar.js',"            if ((n = q('[data-choice]'))) {", "            if ((n = q('[data-day-office]'))) { openHeadOffice({activity_date:n.dataset.dayOffice}); return; }\n            if ((n = q('[data-day-branch]'))) { openForm({date:n.dataset.dayBranch}); return; }\n            if ((n = q('[data-choice]'))) {")
# New branch activity defaults use typeRaw for distinct turnover/special details.
edit('assets/audit_calendar.js',"TYPE_LABEL[r.ty] + (r.ty === 'O' && r.tyRaw ? ' (' + r.tyRaw + ')' : '')", "r.tyRaw || TYPE_LABEL[r.ty]")
# Own UI displays only projected instruction, never a complete instruction map.
edit('assets/audit_field_operations.js',"    function memberHtml(member, row) {", """    function instructionHtml(item) {
        return item ? '<section class="af-instruction"><h3>Work instructions</h3>' + (item.section ? '<p>' + esc(item.section) + '</p>' : '') + '<p style="white-space:pre-wrap;overflow-wrap:anywhere">' + esc(item.remarks) + '</p></section>' : '';
    }
    function memberHtml(member, row) {""")
edit('assets/audit_field_operations.js',"+ pill(member.activity)","+ instructionHtml(member.instruction) + pill(member.activity)")
edit('assets/audit_field_operations.js',"+ '<span class=\"af-muted\">Open assignment and teammates", "+ instructionHtml(row.instruction) + '<span class=\"af-muted\">Open assignment and teammates")
edit('assets/audit_field_operations.js',"+ '<p>' + esc(row.date +", "+ instructionHtml(row.instruction) + '<p>' + esc(row.date +")
edit('assets/audit_field_operations.js',"<dt>Remarks</dt><dd>' + esc(row.remarks", "<dt>Legacy shared remarks</dt><dd>' + esc(row.remarks")
# Native form fallback: enable only chosen personnel, enforcing 3 and avoiding unselected IDs in POST.
extra='''
/* V2.804: alternate server form shares the same personnel contract. */
(() => {
    const team = document.querySelector('[data-entry-team]');
    if (!team) return;
    const replacement = team.querySelector('[data-entry-replace]');
    const people = [...team.querySelectorAll('[data-entry-person]')];
    function sync(changed) {
        const enabled = !replacement || replacement.checked;
        if (changed && changed.matches('[data-entry-person]') && changed.checked && people.filter(p => p.checked).length > 3) {
            changed.checked = false; team.querySelector('[data-entry-count]').textContent = 'On-site assignments allow 1-3 personnel.'; return;
        }
        people.forEach(person => {
            person.disabled = !enabled;
            const fields = person.closest('.acal-entry-person').querySelector('[data-entry-fields]');
            fields.hidden = !enabled || !person.checked;
            fields.querySelectorAll('select,textarea').forEach(field => {field.disabled = !enabled || !person.checked; if (field.tagName === 'TEXTAREA') field.required = enabled && person.checked;});
        });
        team.querySelector('[data-entry-count]').textContent = enabled ? 'Selected: ' + people.filter(p => p.checked).length + ' / 3' : 'Team unchanged';
    }
    team.addEventListener('change', e => sync(e.target)); sync();
})();
'''
p=Path('assets/audit_calendar.js');b=p.read_bytes();p.write_bytes(b+extra.replace('\n','\r\n').encode())
# Explicit scheduling-only daisyUI root/prefix, no global theme/reset, narrow source discovery.
edit('tools/calendar-kpi-ui/input.css','@source "../../audit_calendar.php";','''@source "../../audit_calendar.php";
@source "../../assets/audit_calendar.js";
@plugin "daisyui" {
  themes: false;
  root: "#drawer.acal-scheduling";
  include: button, badge, checkbox, input, select, textarea;
  prefix: "sched-";
  logs: false;
}''')
css='''
/* V2.804: scheduling component tokens are independent of the existing KPI root. */
.mk #drawer.acal-scheduling {
  --color-base-100: #fff; --color-base-200: #f3f6fb; --color-base-300: #dce5f1;
  --color-base-content: #233b60; --color-primary: #185cc3; --color-primary-content: #fff;
  --radius-selector: .5rem; --radius-field: .5rem; --radius-box: .75rem;
  --size-field: .25rem; --size-selector: .25rem; --border: 1px; --depth: 0; --noise: 0;
}
'''
p=Path('tools/calendar-kpi-ui/input.css');b=p.read_bytes();p.write_bytes(b+css.replace('\n','\r\n').encode())
css='''
/* V2.804: true overlay, independent scrolling and employee-paired fields. */
.mk .acal-calendar-filters { margin-block: 16px 8px; padding: 0; }
.mk .acal-calendar-filters > summary { padding: 14px 18px; cursor: pointer; color: var(--title); font-weight: 700; overflow-wrap: anywhere; }
.mk .acal-calendar-filters .filters { margin: 0; border: 0; box-shadow: none; }
.mk .acal-summary-link { margin: 8px 0 16px; text-align: right; }
.mk #scrim { z-index: 100120; }
.mk #drawer { z-index: 100121; }
.mk #drawer.acal-scheduling { width: min(720px, 100vw); padding: 0; gap: 0; overflow: hidden; box-sizing: border-box; }
.mk #drawer .acal-form-drawer { display: flex; flex-direction: column; flex: 1; min-height: 0; margin: 0; }
.mk #drawer .dhead { padding: 20px 24px; flex-shrink: 0; border-bottom: 1px solid #dce5f1; background: #fff; }
.mk #drawer .dhead p { margin: 6px 0 0; color: #536681; font-size: 13px; }
.mk #drawer .dbody { flex: 1; min-height: 0; overflow-y: auto; overscroll-behavior: contain; padding: 20px 24px; }
.mk #drawer .dfoot { padding: 14px 24px max(14px, env(safe-area-inset-bottom)); flex-shrink: 0; border-top: 1px solid #dce5f1; background: #fff; flex-wrap: wrap; }
.mk #drawer .btn, .mk #drawer .sched-btn { min-height: 44px; }
.mk #drawer input:not([type=checkbox]):not([type=hidden]), .mk #drawer select, .mk #drawer textarea { width: 100%; min-height: 44px; box-sizing: border-box; font: inherit; }
.mk #drawer textarea { resize: vertical; min-height: 100px; }
.mk #drawer .fld { display: flex; flex-direction: column; gap: 7px; margin-bottom: 14px; }
.mk #drawer :is(input,select,textarea,button,a):focus-visible, .mk .acal-calendar-filters > summary:focus-visible { outline: 3px solid #185cc3; outline-offset: 3px; }
.mk #drawer .acal-person { border: 1px solid #dce5f1; border-radius: 10px; background: #fff; margin: 10px 0; overflow: hidden; }
.mk #drawer .acal-person-choice { min-height: 48px; display: flex; align-items: center; gap: 12px; padding: 10px 14px; font-weight: 650; cursor: pointer; }
.mk #drawer .acal-person-choice input { flex: 0 0 auto; width: 20px; height: 20px; accent-color: #185cc3; }
.mk #drawer .acal-person-fields { padding: 14px; border-top: 1px solid #dce5f1; background: #f7f9fc; }
.mk #drawer .acal-type-choice { display: grid; gap: 16px; margin-block: 16px; }
.mk #drawer .acal-type-choice button { white-space: normal; height: auto; padding: 18px; text-align: left; display: block; }
.mk #drawer .acal-type-choice span { display: block; font-weight: 400; font-size: 13px; margin-top: 6px; }
.mk #drawer .acal-instructions article, .mk #drawer [data-assignment-review] article { border-top: 1px solid #dce5f1; padding-block: 12px; }
.mk #drawer .daily-text, .mk #drawer [data-assignment-review] p { white-space: pre-wrap; overflow-wrap: anywhere; }
.mk #drawer [data-team-error] { color: #a82121; }
.mk #drawer .acal-team legend { font-weight: 700; padding-inline: 4px; }
.mk #drawer [hidden] { display: none !important; }
.mk .acal-entry-person { padding: 14px; margin: 10px 0; border: 1px solid #dce5f1; border-radius: 10px; }
.mk .acal-entry-person label { display: block; margin-block: 8px; }
@media (max-width: 600px) {
  .mk #drawer.acal-scheduling { width: 100vw; height: 100dvh; }
  .mk #drawer :is(.dhead,.dbody,.dfoot) { padding-inline: max(16px,env(safe-area-inset-left)); }
  .mk #drawer .two { grid-template-columns: minmax(0,1fr); }
  .mk #drawer .dfoot .btn { flex: 1 1 auto; }
}
@media (prefers-reduced-motion: reduce) { .mk #drawer { animation: none; scroll-behavior: auto; } }
'''
p=Path('assets/audit_calendar.css');b=p.read_bytes();p.write_bytes(b+css.replace('\n','\r\n').encode())
print('Personal UI, fallback form and scoped styles applied')
