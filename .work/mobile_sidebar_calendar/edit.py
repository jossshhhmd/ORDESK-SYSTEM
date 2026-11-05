from pathlib import Path
import shutil

root = Path('.')
files = ['sidebar.php', 'audit_calendar.php', 'assets/audit_field_operations.js', 'assets/audit_field_operations.css']
backup = root / '_codex_backups/V2_780_Mobile_Navigation_20261105'
for name in files:
    target = backup / name
    target.parent.mkdir(parents=True, exist_ok=True)
    shutil.copy2(root / name, target)

def edit(name, old, new):
    p = root / name
    data = p.read_bytes()
    nl = b'\r\n' if b'\r\n' in data else b'\n'
    a, b = (s.replace('\n', '\r\n').encode() if nl == b'\r\n' else s.encode() for s in (old, new))
    assert data.count(a) == 1, (name, old[:100], data.count(a))
    p.write_bytes(data.replace(a, b, 1))

edit('sidebar.php', '<div class="sidebar ordesk-admin-sidebar">', '''<!-- patch-v2.780 -->
<div class="ordesk-mobile-header"><button type="button" id="ordeskMobileMenu" aria-controls="ordeskMobileSidebar" aria-expanded="false">☰ <span>Menu</span></button><span>ORDESK</span></div>
<button type="button" class="ordesk-mobile-backdrop" aria-label="Close navigation" tabindex="-1" hidden></button>
<div class="sidebar ordesk-admin-sidebar" id="ordeskMobileSidebar">
    <button type="button" class="ordesk-mobile-close" aria-label="Close navigation">Close ✕</button>''')
edit('sidebar.php', '</style>\n\n<?php if (ordesk_admin_mode_active()):', '''    .ordesk-mobile-header,.ordesk-mobile-close,.ordesk-mobile-backdrop{display:none}
    @media(max-width:760px){
        .ordesk-mobile-header{display:flex;align-items:center;gap:14px;padding:10px 16px;background:#fff;border-bottom:1px solid #e4eaf2;color:#173f86;font-weight:800}
        .ordesk-mobile-header button,.ordesk-mobile-close{min-height:44px;padding:8px 14px;border:1px solid #c7d2e4;border-radius:8px;background:#fff;color:#173f86;font:inherit;cursor:pointer}
        .ordesk-mobile-header button:focus-visible,.ordesk-mobile-close:focus-visible{outline:3px solid #2563eb;outline-offset:2px}
        .sidebar.ordesk-admin-sidebar{display:none!important;position:fixed!important;top:0!important;left:0!important;width:min(320px,88vw)!important;height:100dvh!important;overflow-y:auto!important;z-index:10060;box-sizing:border-box}
        html.ordesk-mobile-open .sidebar.ordesk-admin-sidebar{display:block!important}
        .ordesk-mobile-close{display:block;margin:0 0 14px auto}
        html.ordesk-mobile-open .ordesk-mobile-backdrop{display:block;position:fixed;inset:0;z-index:10055;border:0;background:rgba(15,30,52,.5)}
        html.ordesk-admin-mode-active .ordesk-mobile-header{margin-top:46px}
    }
</style>

<?php if (ordesk_admin_mode_active()):''')
edit('sidebar.php', '        const storageKey = "ordeskSidebarCollapsed";', '''        const storageKey = "ordeskSidebarCollapsed";
        const mobileMenu = document.getElementById("ordeskMobileMenu");
        const mobileSidebar = document.getElementById("ordeskMobileSidebar");
        const mobileClose = mobileSidebar.querySelector(".ordesk-mobile-close");
        const backdrop = document.querySelector(".ordesk-mobile-backdrop");
        const mobileWidth = window.matchMedia("(max-width: 760px)");
        function setMobileMenu(open, restoreFocus) {
            root.classList.toggle("ordesk-mobile-open", open);
            mobileMenu.setAttribute("aria-expanded", String(open));
            backdrop.hidden = !open;
            if (open) mobileClose.focus();
            else if (restoreFocus) mobileMenu.focus();
        }
        mobileMenu.addEventListener("click", function () { setMobileMenu(true, false); });
        mobileClose.addEventListener("click", function () { setMobileMenu(false, true); });
        backdrop.addEventListener("click", function () { setMobileMenu(false, true); });
        document.addEventListener("keydown", function (event) {
            if (event.key === "Escape" && root.classList.contains("ordesk-mobile-open")) setMobileMenu(false, true);
        });
        mobileWidth.addEventListener("change", function () { if (!mobileWidth.matches) setMobileMenu(false, false); });''')
edit('audit_calendar.php', '''<?php if ($view === 'mine'): ?><div class="af-mobile-top"><button type="button" data-af-menu aria-expanded="false" aria-controls="afMobileSidebar">Menu</button><span>Audit Field Operations</span></div><?php endif; ?>\n''', '')
edit('audit_calendar.php', 'assets/audit_field_operations.css?v=2.746', 'assets/audit_field_operations.css?v=2.780')
edit('audit_calendar.php', 'assets/audit_field_operations.js?v=2.777', 'assets/audit_field_operations.js?v=2.780')
edit('assets/audit_field_operations.css', '''.af-mobile-top{display:none}
@media(max-width:760px){html.ordesk-admin-mode-active .af-mobile-top{top:46px;margin-top:46px}}
@media(max-width:760px){body.af-field-page .sidebar{display:none!important}body.af-field-page.af-menu-open .sidebar{display:flex!important}.af-mobile-top{display:flex;position:sticky;top:0;z-index:1100;align-items:center;gap:14px;padding:10px 16px;background:#fff;border-bottom:1px solid #dbe3ef;font-weight:700;color:#214d92}.af-mobile-top button{min-height:44px;padding:8px 16px;border:1px solid #c7d2e4;background:#fff;border-radius:8px;font:inherit;color:inherit}}
''', '')
edit('assets/audit_field_operations.css', '.af-report-panel{margin:', '''.af-day-mobile,.af-day-panel{display:none}
@media(max-width:600px){.af-day{min-height:56px;text-align:center}.af-day>.af-day-event{display:none}.af-day-mobile{display:block;width:100%;min-height:44px;border:0;background:transparent;color:#174793;font:inherit;cursor:pointer}.af-day-mobile span{display:block;font-size:10px;line-height:1.2}.af-day-panel:not([hidden]){display:block;margin-top:16px;padding:16px;background:#fff;border:1px solid #dbe3ef;border-radius:10px}.af-day-panel .af-day-event{margin-top:8px}.af-day-mobile:focus-visible{outline:3px solid #2563eb;outline-offset:1px}}
.af-report-panel{margin:''')
edit('assets/audit_field_operations.js', '''        const menu=event.target.closest('[data-af-menu]');
        if(menu){const expanded=document.body.classList.toggle('af-menu-open');menu.setAttribute('aria-expanded',String(expanded));return;}
''', '''        const dayButton=event.target.closest('[data-af-day]');
        if(dayButton && app){const panel=app.querySelector('[data-af-day-panel]');panel.innerHTML='<h3>'+esc(dayButton.dataset.afDay)+'</h3>'+dayButton.parentElement.querySelector('template').innerHTML;panel.hidden=false;panel.focus();return;}
''')
edit('assets/audit_field_operations.js', "        const sidebar=document.querySelector('.sidebar');if(sidebar)sidebar.id='afMobileSidebar';\n", '')
edit('assets/audit_field_operations.js', '''            days+='<div class="af-day"><span class="af-day-number">'+day+'</span>'+events.map''', '''            const daily=activities.filter(row=>row.date===date), total=events.length+daily.length;
            const dayContent=events.map(row=>'<a href="audit_calendar.php?view=mine&amp;assignment='+Number(row.id)+'" data-af-open="'+Number(row.id)+'" class="af-day-event"><strong>'+esc(row.branch_code)+'</strong><span>'+esc(labels[row.activity] || row.activity)+'</span></a>').join('')+daily.map(dailyActivity).join('');
            days+='<div class="af-day">'+(total?'<button type="button" class="af-day-mobile" data-af-day="'+date+'" aria-label="'+date+', '+total+' '+(total===1?'activity':'activities')+'">'+day+'<span>'+total+' '+(total===1?'activity':'activities')+'</span></button><template>'+dayContent+'</template>':'<span class="af-day-number">'+day+'</span>')+'<span class="af-day-number af-day-desktop">'+(total?day:'')+'</span>'+events.map''')
edit('assets/audit_field_operations.js', "activities.filter(row=>row.date===date).map(dailyActivity).join('')+'</div>';", "daily.map(dailyActivity).join('')+'</div>';")
edit('assets/audit_field_operations.js', '''+days+'</div>'+(!data.rows.length''', '''+days+'</div><section class="af-day-panel" data-af-day-panel tabindex="-1" hidden aria-live="polite"></section>'+(!data.rows.length''')
edit('assets/audit_field_operations.css', '.af-day-mobile,.af-day-panel{display:none}', '.af-day-mobile,.af-day-panel{display:none}\n@media(max-width:600px){.af-day-desktop{display:none}}')
