from pathlib import Path
exec(Path('.work/general_audit_v2804/backend.py').read_text().split("edit('helpers/audit_calendar_requests.php'")[0])
p=Path('assets/audit_calendar.js')
def replace_block(a,b,new):
    s=p.read_text(encoding='utf-8');start=s.index(a);end=s.index(b,start);edit(str(p),s[start:end],new)
edit(str(p),'let lastFocus = null, AD = null;','let lastFocus = null, AD = null, HO = null, branchDraft = null, dirty = false;\n    const inertNodes = new Map();\n    let bodyOverflow = null;')
edit(str(p),"        lastFocus = document.activeElement;", """        if (drawer.hidden) {
            lastFocus = document.activeElement; dirty = false;
            bodyOverflow = document.body.style.overflow; document.body.style.overflow = 'hidden';
            for (let node = drawer; node.parentElement; node = node.parentElement) {
                for (const sibling of node.parentElement.children) {
                    if (sibling === node || sibling === scrim || /^(SCRIPT|STYLE|LINK)$/.test(sibling.tagName)) continue;
                    inertNodes.set(sibling, sibling.inert); sibling.inert = true;
                }
                if (node.parentElement === document.body) break;
            }
        }""")
edit(str(p),"        drawer.className = 'drawer' + (wide ? ' wide' : '');", "        drawer.className = 'drawer' + (wide ? ' wide acal-scheduling' : '');")
edit(str(p),"    function hide() {\n        drawer.hidden = true;", """    function hide() {
        if (dirty && !window.confirm('Discard your unsaved assignment changes?')) return;
        for (const [node, wasInert] of inertNodes) node.inert = wasInert;
        inertNodes.clear(); document.body.style.overflow = bodyOverflow || '';
        dirty = false; HO = null; branchDraft = null;
        drawer.hidden = true;""")
# Common stable employee-keyed form model; no hidden fields from the other schedule type.
insert='''    const SECTIONS = {SM_OFJI: 'SM OFJI', SM_SW: 'SM SW', SW_PROD: 'SW PROD', ALL: 'All sections'};
    function teamHtml(state, office) {
        const selected = state.selected;
        return '<fieldset class="fsec acal-team"><legend>Personnel and work instructions</legend><label class="fld">Search personnel<input type="search" data-team-search placeholder="Name or employee code"></label>'
            + (office ? '<div class="row"><button type="button" class="btn" data-team-all>Select all</button><button type="button" class="btn" data-team-clear>Clear</button></div>' : '')
            + '<p role="status" aria-live="polite" data-team-count>Selected: ' + selected.size + (office ? '' : ' / 3') + '</p><p data-team-error role="alert"></p>'
            + (data.roster || []).map(person => {
                const id = String(person.id), on = selected.has(id);
                return '<div class="acal-person" data-team-person="' + esc(id) + '" data-search="' + esc(personnelLabel(id).toLowerCase()) + '"><label class="acal-person-choice"><input class="sched-checkbox" type="checkbox" name="staff_ids[]" value="' + esc(id) + '" data-team-check' + (on ? ' checked' : '') + '> ' + esc(personnelLabel(id)) + '</label><div class="acal-person-fields"' + (on ? '' : ' hidden') + '>'
                    + (office ? '' : '<label class="fld">Duty for ' + esc(person.full_name) + '<select class="sched-select" name="duties[' + esc(id) + ']" data-team-duty="' + esc(id) + '"' + (on ? '' : ' disabled') + '>' + [['both','Inventory and Reporting'],['physical','Inventory'],['reporting','Reporting']].map(([key,label]) => '<option value="' + key + '"' + ((state.duties[id] || 'both') === key ? ' selected' : '') + '>' + label + '</option>').join('') + '</select></label>')
                    + '<label class="fld">Work instructions for ' + esc(person.full_name) + ' <span aria-hidden="true">*</span><textarea class="sched-textarea" name="instructions[' + esc(id) + ']" data-team-remarks="' + esc(id) + '" maxlength="4000" rows="3"' + (on ? ' required' : ' disabled') + '>' + esc(state.instructions[id] || '') + '</textarea></label></div></div>';
            }).join('') + (!(data.roster || []).length ? '<p class="note">No active Audit personnel available.</p>' : '') + '</fieldset>';
    }
    function syncTeam() {
        const state = HO || AD;
        if (!state) return;
        if (!HO) {
            AD.p = new Set([...state.selected].filter(id => (state.duties[id] || 'both') !== 'reporting'));
            AD.rp = new Set([...state.selected].filter(id => (state.duties[id] || 'both') !== 'physical'));
            AD.replacePhysical = AD.replaceReporting = true;
            updForm();
        }
        drawer.querySelectorAll('[data-team-person]').forEach(card => {
            const id = card.dataset.teamPerson, on = state.selected.has(id);
            card.querySelector('[data-team-check]').checked = on;
            card.querySelector('.acal-person-fields').hidden = !on;
            card.querySelectorAll('select, textarea').forEach(field => {field.disabled = !on; if (field.tagName === 'TEXTAREA') field.required = on;});
        });
        const count = drawer.querySelector('[data-team-count]');
        if (count) count.textContent = 'Selected: ' + state.selected.size + (HO ? '' : ' / 3');
    }
    function assignmentChoice(date) {
        if (!canManage) return;
        show('<div class="dhead"><div><h2>Add assignment</h2><p>Choose a date and assignment type.</p></div><button class="btn" type="button" data-close>Close</button></div><div class="dbody"><label class="fld">Assignment date<input type="date" id="assignmentDate" value="' + esc(date || st.sel || TODAY) + '" min="' + Y + '-01-01" max="' + Y + '-12-31" required></label><div class="acal-type-choice"><button class="sched-btn" type="button" data-choice="office">Head Office assignment<span>Section, personnel and individual work instructions</span></button><button class="sched-btn" type="button" data-choice="branch">On-site assignment<span>Branch, activity and 1-3 personnel</span></button></div></div>', true);
    }
'''
edit(str(p),'    function editDaily(id, fieldsOnly) {',insert+'    function editDaily(id, fieldsOnly) {')
edit(str(p),"+ (r.native && /request/i.test(r.source_label || '')", "+ (r.instruction ? '<div class=\"fsec\"><p>Section: ' + esc(r.instruction.section) + '</p><label class=\"fld\">Work instructions for selected staff<textarea name=\"instruction_remarks\" maxlength=\"4000\" rows=\"4\" required>' + esc(r.instruction.remarks) + '</textarea></label><p>Changing staff requires instructions for the new person.</p></div>' : '')\n            + (r.native && /request/i.test(r.source_label || '')")
edit(str(p),"'<dt>Original staff label</dt>","'<dt>Original staff label</dt>") if False else None
edit(str(p),"esc(r.text) + '</dd><dt>Original staff label", "esc(r.text) + '</dd>' + (r.instruction ? '<dt>H.O. section</dt><dd>' + esc(r.instruction.section) + '</dd><dt>Work instructions</dt><dd class=\"daily-text\">' + esc(r.instruction.remarks) + '</dd>' : '') + '<dt>Original staff label")
edit(str(p),"+ '<section data-af-monitor=", "+ instructionList(r.instructions)\n            + '<section data-af-monitor=")
edit(str(p),'    function openClose(id) {', '''    function instructionList(instructions) {
        const entries = Object.entries(instructions || {});
        return entries.length ? '<section class="acal-instructions"><h3>Personnel work instructions</h3>' + entries.map(([id, item]) => '<article><strong>' + esc(personnelLabel(id)) + '</strong><p class="daily-text">' + esc(item.remarks) + '</p></article>').join('') + '</section>' : '';
    }
    function openClose(id) {''')
edit(str(p),"const TYPES = [['R', 'Regular', 'REGULAR'], ['S', 'T.O / Special', 'T.O/SPECIAL'], ['C', 'Closed branch', 'CLOSED BRANCH INVENTORY']];", "const TYPES = [['R', 'Regular Inventory', 'REGULAR INVENTORY'], ['T', 'Turnover Inventory', 'TURNOVER INVENTORY'], ['S', 'Special Inventory', 'SPECIAL INVENTORY']];")
edit(str(p),'        o = o || {};','        o = o || {};\n        HO = null;')
edit(str(p),"ty: r ? r.ty : 'R', tyRaw:","ty: r ? (/TURNOVER/i.test(r.tyRaw) ? 'T' : TYPES.some(t => t[2] === r.tyRaw) ? r.ty : 'O') : 'R', tyRaw:")
edit(str(p),"        if (AD.b && data.branches[AD.b])", """        AD.selected = new Set([...AD.p, ...AD.rp]); AD.instructions = {}; AD.duties = {};
        for (const id of AD.selected) { AD.instructions[id] = (r && r.instructions && r.instructions[id] || {}).remarks || ''; AD.duties[id] = AD.p.has(id) ? (AD.rp.has(id) ? 'both' : 'physical') : 'reporting'; }
        AD.teamEdit = !r;
        const retry = data.branchRetry;
        if (retry && Number(retry.entry_id || 0) === AD.id) {
            Object.assign(AD, {b: retry.branch_code || '', d1: retry.inventory_date || '', d2: retry.inventory_end_date || '', multi: !!retry.inventory_end_date && retry.inventory_end_date !== retry.inventory_date, remarks: retry.remarks || '', tyRaw: retry.inventory_type || ''});
            AD.ty = (TYPES.find(t => t[2] === AD.tyRaw) || ['O'])[0]; AD.teamEdit = retry.assignment_flow === '1';
            AD.selected = new Set(retry.staff_ids || []); AD.instructions = retry.instructions || {}; AD.duties = retry.duties || {};
            AD.p = new Set([...AD.selected].filter(id => AD.duties[id] !== 'reporting')); AD.rp = new Set([...AD.selected].filter(id => AD.duties[id] !== 'physical'));
            data.branchRetry = null;
        } else if (!r && branchDraft) AD = branchDraft;
        if (AD.b && data.branches[AD.b])""")
replace_block('    function openHeadOffice(retry) {','    function pickRow(key) {','''    function openHeadOffice(retry) {
        if (!data.canHeadOffice) return;
        if (AD) branchDraft = AD;
        const date = (retry && retry.activity_date) || (AD && AD.d1) || st.sel || TODAY;
        if (!HO || retry) HO = {date, time: (retry && retry.time_text) || '', section: (retry && retry.section_code) || '', selected: new Set((retry && retry.staff_ids) || staffFilter), instructions: (retry && retry.instructions) || {}, duties: {}, key: retry && /^[a-f0-9]{64}$/.test(retry.request_key || '') ? retry.request_key : data.hoKey};
        AD = null;
        show('<form method="post" action="audit_calendar.php" id="hoForm" class="acal-form-drawer">' + data.csrf
            + '<input type="hidden" name="action" value="create_ho_drawer"><input type="hidden" name="year" value="' + Y + '"><input type="hidden" name="request_key" value="' + esc(HO.key) + '">'
            + '<div class="dhead"><div><h2>Head Office assignment</h2><p>Section and personal work instructions</p></div><button type="button" class="btn" data-close>Close</button></div><div class="dbody"><nav class="tabs"><span class="tab active">Head Office</span><button class="tab" type="button" data-branch>On-site</button></nav>'
            + (data.hoError && retry ? '<p role="alert" class="note">' + esc(data.hoError) + '</p>' : '')
            + '<section class="fsec"><div class="two"><label class="fld">Date<input class="sched-input" data-ho-field="date" name="activity_date" type="date" min="2000-01-01" max="2100-12-31" value="' + esc(HO.date) + '" required></label><label class="fld">Time (optional)<input class="sched-input" data-ho-field="time" name="time_text" maxlength="40" value="' + esc(HO.time) + '"></label></div><label class="fld">H.O. section<select class="sched-select" data-ho-field="section" name="section_code" required><option value="">Choose section</option>' + Object.entries(SECTIONS).map(([key,label]) => '<option value="' + key + '"' + (key === HO.section ? ' selected' : '') + '>' + label + '</option>').join('') + '</select></label></section>'
            + teamHtml(HO, true) + '<p class="note">All sections sets the work scope. Select personnel separately. Existing schedule conflicts must be resolved before saving.</p><div data-assignment-review hidden></div></div>'
            + '<div class="dfoot"><button class="btn" type="button" data-close>Cancel</button><span class="grow"></span><button class="sched-btn sched-btn-primary" type="submit">Review assignment</button></div><input type="hidden" name="assignment_complete" value="1"></form>', true);
    }
''')
# Branch personnel UI replaces old two independent pickers; historical edit opt-in.
edit(str(p),"+ '<div class=\"fsec\"><h4><i>4</i>Team</h4><div class=\"fld\"><label>Physical inventory by</label>' + pickRow('p') + '</div><div class=\"fld\"><label>Reporting by</label>' + pickRow('rp') + '</div></div>'", "+ (AD.teamEdit ? teamHtml(AD, false) : '<section class=\"fsec\"><h3>Current team</h3><p>Physical: ' + esc(AD.historyP || 'None') + '</p><p>Reporting: ' + esc(AD.historyR || 'None') + '</p>' + instructionList((byId.get(String(AD.id)) || {}).instructions) + '<button type=\"button\" class=\"btn\" data-team-replace>Replace team and instructions</button><p>Historical teams are preserved until explicitly replaced.</p></section>')")
edit(str(p),"+ '<input type=\"hidden\" name=\"action\" value=\"save_entry\"><input", "+ '<input type=\"hidden\" name=\"assignment_flow\" value=\"' + (AD.teamEdit ? '1' : '0') + '\"><input type=\"hidden\" name=\"action\" value=\"save_entry\"><input")
edit(str(p),"+ body + '</form>'", "+ body + '<input type=\"hidden\" name=\"assignment_complete\" value=\"1\"></form>'")
edit(str(p),"+ '<div class=\"fsec\"><h4>Preview</h4><div class=\"prev\" id=\"adPrev\"></div></div></div>'", "+ '<div class=\"fsec\"><h4>Preview</h4><div class=\"prev\" id=\"adPrev\"></div></div><div data-assignment-review hidden></div></div>'")
# Keep raw historical type even when editing date only.
edit(str(p),"        const bad = !AD.b ||", "        const bad = (AD.teamEdit && (!AD.selected.size || AD.selected.size > 3)) || !AD.b ||")
edit(str(p),"        if (AD && AD.activity) activityDrafts", "        HO = null;\n        if (AD && AD.activity) activityDrafts")
edit(str(p),"        if (q('[data-acal-add]') && canManage) { e.preventDefault(); openForm({}); return; }", "        if (q('[data-acal-add]') && canManage) { e.preventDefault(); assignmentChoice(st.sel); return; }")
edit(str(p),"if (q('[data-addany]')) { openForm({}); return; }", "if (q('[data-addany]')) { assignmentChoice(st.sel); return; }")
edit(str(p),"if (q('[data-branch]')) { openForm({}); return; }", "if (q('[data-branch]')) { const date = HO && HO.date; const officeDraft = HO; openForm({date}); HO = null; savedOffice = officeDraft; return; }")
# Persist office state across branch switching; AD state retained by openHeadOffice.
edit(str(p),'const activityDrafts = new Map();','const activityDrafts = new Map();\n    let savedOffice = null;')
edit(str(p),'        if (!HO || retry) HO =', '        if (!HO && !retry && savedOffice) HO = savedOffice;\n        if (!HO || retry) HO =')
edit(str(p),'dirty = false; HO = null; branchDraft = null;', 'dirty = false; HO = null; branchDraft = null; savedOffice = null;')
edit(str(p),"            if (q('[data-close]'))", """            if ((n = q('[data-choice]'))) {
                const input = $('assignmentDate'); if (!input.reportValidity()) return;
                const date = input.value;
                if (n.dataset.choice === 'office') openHeadOffice({activity_date: date}); else openForm({date});
                return;
            }
            if (q('[data-team-replace]') && AD) { AD.teamEdit = true; AD.replacePhysical = AD.replaceReporting = true; renderForm(); syncTeam(); dirty = true; return; }
            if (q('[data-team-all]') && HO) { HO.selected = new Set((data.roster || []).map(p => String(p.id))); syncTeam(); dirty = true; return; }
            if (q('[data-team-clear]') && HO) { HO.selected.clear(); syncTeam(); dirty = true; return; }
            if (q('[data-close]'))""")
edit(str(p),"if ((n = q('[data-addday]'))) { openForm({date: n.dataset.addday}); return; }", "if ((n = q('[data-addday]'))) { assignmentChoice(n.dataset.addday); return; }")
# New form events do not rebuild inputs while typing, preserving caret and employee drafts.
events='''    document.addEventListener('input', e => {
        if (drawer.hidden || !drawer.contains(e.target)) return;
        const t = e.target, state = HO || AD;
        dirty = true;
        const form = t.closest('form'); if (form) {delete form.dataset.reviewed; const review = form.querySelector('[data-assignment-review]'); if (review) review.hidden = true;}
        if (t.hasAttribute('data-team-search')) drawer.querySelectorAll('[data-team-person]').forEach(card => {card.hidden = !card.dataset.search.includes(t.value.toLowerCase());});
        if (state && t.dataset.teamRemarks) state.instructions[t.dataset.teamRemarks] = t.value;
        if (state && t.dataset.teamDuty) {state.duties[t.dataset.teamDuty] = t.value; syncTeam();}
        if (HO && t.dataset.hoField) HO[t.dataset.hoField] = t.value;
    });
    document.addEventListener('change', e => {
        if (drawer.hidden || !drawer.contains(e.target)) return;
        dirty = true;
        const t = e.target, state = HO || AD, form = t.closest('form');
        if (form) delete form.dataset.reviewed;
        if (state && t.hasAttribute('data-team-check')) {
            const id = t.value;
            if (t.checked && !HO && state.selected.size >= 3) {t.checked = false; drawer.querySelector('[data-team-error]').textContent = 'On-site assignments allow a maximum of three people.'; return;}
            if (t.checked) state.selected.add(id); else state.selected.delete(id);
            syncTeam();
        }
    });
'''
edit(str(p),"    document.addEventListener('focusin', e =>",events+"    document.addEventListener('focusin', e =>")
edit(str(p),"        if (e.key === 'Escape' && !drawer.hidden) { hide(); return; }", """        if (!drawer.hidden && e.key === 'Tab') {
            const focusable = [...drawer.querySelectorAll('button, input, select, textarea, a[href], [tabindex="0"]')].filter(el => !el.disabled && el.getClientRects().length);
            const first = focusable[0], last = focusable.at(-1);
            if (e.shiftKey && document.activeElement === first) {e.preventDefault(); last.focus();}
            else if (!e.shiftKey && document.activeElement === last) {e.preventDefault(); first.focus();}
        }
        if (e.key === 'Escape' && !drawer.hidden) { e.preventDefault(); hide(); return; }""")
edit(str(p),"        if (e.target.id === 'acalForm' && AD) {", """        if (['acalForm','hoForm'].includes(e.target.id)) {
            const state = HO || AD, form = e.target;
            if ((HO || AD.teamEdit) && !state.selected.size) {e.preventDefault(); toast('Select at least one person.'); return;}
            if (!form.dataset.reviewed) {
                e.preventDefault();
                const review = form.querySelector('[data-assignment-review]');
                review.innerHTML = '<section class="fsec"><h3>Review assignment</h3><p>' + esc(HO ? HO.date + ' / ' + SECTIONS[HO.section] : AD.b + ' / ' + (AD.d1 || MONTHS[AD.month - 1]) + ' / ' + (AD.ty === 'O' ? AD.tyRaw : typeValue(AD.ty))) + '</p>' + [...state.selected].map(id => '<article><strong>' + esc(personnelLabel(id)) + '</strong><p>' + esc(HO ? 'Head Office' : ({both:'Inventory and Reporting',physical:'Inventory',reporting:'Reporting'})[state.duties[id] || 'both']) + '</p><p class="daily-text">' + esc(state.instructions[id] || 'Historical instruction preserved') + '</p></article>').join('') + '<p>Review the details, then press Save to confirm.</p></section>';
                review.hidden = false; review.tabIndex = -1; review.focus(); review.scrollIntoView({block:'nearest'}); form.dataset.reviewed = '1';
                if (e.submitter) e.submitter.textContent = 'Save assignment';
                return;
            }
        }
        if (e.target.id === 'acalForm' && AD) {""")
edit(str(p),"    else if (canManage && open.add) openForm", "    else if (canManage && open.add) openForm") if False else None
# Keep full page fallback and personal rendering independent of the coordinator Calendar mount.
print('Drawer UI integration applied')
