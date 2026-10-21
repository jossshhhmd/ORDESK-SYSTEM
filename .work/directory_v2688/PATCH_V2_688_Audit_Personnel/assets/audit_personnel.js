/* V2.688: saved Graph Options, one employee per count; shared report engine copies the visible card. */
(() => {
    'use strict';
    const jobsNode = document.getElementById('personnelJobs');
    if (jobsNode) {
        const jobs = JSON.parse(jobsNode.textContent), position = document.querySelector('[name="position"]'), assignment = document.querySelector('[name="job_assignment"]');
        const sync = () => { [...assignment.options].forEach(o => { o.hidden = !!o.value && jobs[o.value]?.position !== position.value; o.disabled = o.hidden; }); if (assignment.selectedOptions[0]?.disabled) assignment.value = ''; };
        position.addEventListener('change', sync); sync();
    }
    const node = document.getElementById('personnelDashboardData'); if (!node) return;
    const data = JSON.parse(node.textContent), prefs = window.ORDESKPrefs;
    const esc = s => String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    document.querySelectorAll('[data-personnel-panel]').forEach(panel => {
        const account = JSON.parse(document.querySelector('[data-ordesk-report-root]')?.dataset.reportContext || '{}').accountId || 0;
        const key = 'ordesk.personnel.v2688:' + account + ':' + panel.dataset.personnelPanel;
        let options = {type:'bar', order:'desc', color:'#4c80df'};
        try { Object.assign(options, JSON.parse(prefs?.getItem(key) || '{}')); } catch (_) { /* defaults */ }
        const controls = [...panel.querySelectorAll('[data-personnel-option]')];
        const draw = () => {
            if (!/^#[0-9a-f]{6}$/i.test(options.color)) options.color = '#4c80df';
            controls.forEach(c => { c.value = options[c.dataset.personnelOption]; });
            const rows = [...data[panel.dataset.personnelPanel]].sort((a,b) => options.order === 'name' ? a.label.localeCompare(b.label) : (options.order === 'asc' ? a.total-b.total : b.total-a.total));
            panel.querySelector('tbody').innerHTML = rows.map(r => '<tr><td>'+esc(r.label)+'</td><td>'+Number(r.total)+'</td></tr>').join('');
            const plot = panel.querySelector('[data-personnel-plot]');
            panel.querySelector('[data-personnel-table]').hidden = options.type !== 'table';
            plot.hidden = options.type === 'table'; if (plot.hidden) return;
            const total = rows.reduce((s,r)=>s+Number(r.total),0), max = Math.max(1,...rows.map(r=>Number(r.total)));
            if (!total) { plot.replaceChildren(); return; }
            const w=1000, h=420, color=options.color;
            let body='';
            if (options.type === 'horizontal') {
                const step = 330 / Math.max(rows.length,1);
                body = rows.map((r,i) => '<text x="8" y="'+(42+i*step)+'" font-size="22">'+esc(r.label)+'</text><rect x="340" y="'+(22+i*step)+'" width="'+(Number(r.total)/max*560)+'" height="30" rx="5" fill="'+color+'"/><text x="925" y="'+(44+i*step)+'" font-size="24">'+Number(r.total)+'</text>').join('');
            } else if (options.type === 'bar') {
                const step=1000/Math.max(rows.length,1);
                body=rows.map((r,i)=>{const x=step*(i+.5),bh=Number(r.total)/max*230;return '<rect x="'+(x-step*.3)+'" y="'+(270-bh)+'" width="'+step*.6+'" height="'+bh+'" rx="6" fill="'+color+'"/><text x="'+x+'" y="'+(255-bh)+'" text-anchor="middle" font-size="24">'+Number(r.total)+'</text><text x="'+x+'" y="315" text-anchor="middle" font-size="18">'+esc(r.label)+'</text>';}).join('');
            } else if (options.type === 'line') {
                const points=rows.map((r,i)=>[(i+.5)*1000/Math.max(rows.length,1),280-Number(r.total)/max*210]);
                body='<polyline fill="none" stroke="'+color+'" stroke-width="5" points="'+points.map(p=>p.join(',')).join(' ')+'"/>';
                body+=rows.map((r,i)=>'<circle cx="'+points[i][0]+'" cy="'+points[i][1]+'" r="7" fill="'+color+'"/><text x="'+points[i][0]+'" y="'+(points[i][1]-15)+'" text-anchor="middle" font-size="24">'+Number(r.total)+'</text><text x="'+points[i][0]+'" y="330" text-anchor="middle" font-size="18">'+esc(r.label)+'</text>').join('');
            } else {
                const step=w/rows.length;
                body=rows.map((r,i)=>{const x=step*i+step/2, radius=Math.min(90,step/2-16), dash=Number(r.total)/total*Math.PI*radius;return '<path d="M '+(x-radius)+' 180 A '+radius+' '+radius+' 0 0 1 '+(x+radius)+' 180" fill="none" stroke="#e5edf7" stroke-width="28"/><path d="M '+(x-radius)+' 180 A '+radius+' '+radius+' 0 0 1 '+(x+radius)+' 180" fill="none" stroke="'+color+'" stroke-width="28" stroke-dasharray="'+dash+' 1000"/><text x="'+x+'" y="180" text-anchor="middle" font-size="30">'+Number(r.total)+'</text><text x="'+x+'" y="235" text-anchor="middle" font-size="18">'+esc(r.label)+'</text>';}).join('');
            }
            plot.innerHTML='<svg role="img" aria-label="Manpower count" viewBox="0 0 '+w+' '+h+'" style="display:block;width:100%;height:auto">'+body+'<text x="8" y="405" font-size="20">Total: '+total+'</text></svg>';
        };
        controls.forEach(c => c.addEventListener('change', () => { options[c.dataset.personnelOption]=c.value; prefs?.setItem(key,JSON.stringify(options)); draw(); }));
        panel.querySelector('[data-personnel-reset]').addEventListener('click',()=>{options={type:'bar',order:'desc',color:'#4c80df'};prefs?.removeItem(key);draw();});
        draw();
    });
})();
