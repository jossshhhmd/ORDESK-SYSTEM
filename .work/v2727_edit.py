from pathlib import Path

path = Path('assets/audit_directory_insights.js')
data = path.read_bytes()
start = data.index(b'    function comparisonTable(')
end = data.index(b'    function comparisonRows(', start)
replacement = '''    function comparisonTable(spec,display='total',highlight='on') {
        const columns=[{key:'label',label:spec.title||'Group'},...spec.keys.map((key,i)=>({key:'p'+i,label:key.label,numeric:true,...(!['total','count'].includes(display)?{percentKey:'share'+i}:{})})),{key:'total',label:spec.reportSlice?'Total in full checked scope':'Total across periods',numeric:true}];
        const values=spec.rows.map(row=>{
            const item={label:row.full,total:row.scopeN??row.n};
            spec.keys.forEach((key,i)=>{item['p'+i]=row.v[key.key].n;item['share'+i]=row.v[key.key].share;});
            return item;
        });
        const subtotal=spec.rows.reduce((sum,row)=>sum+row.n,0);
        const total={label:spec.reportSlice?'Slice subtotal / full checked scope':'Total · snapshot sum across periods',total:spec.scopeTotal??subtotal};
        spec.keys.forEach((key,i)=>{total['p'+i]=spec.rows.reduce((sum,row)=>sum+row.v[key.key].n,0);});
        const snapshot={columns,rows:[...values,total],display:display==='count'?'total':display};
        const line=(row,foot)=>{
            const max=Math.max(0,...spec.keys.map((key,i)=>row['p'+i]||0));
            const cells=spec.keys.map((key,i)=>{const n=row['p'+i],share=row['share'+i];const text=foot||share==null||['total','count'].includes(display)?String(n):display==='percent'?share.toFixed(1)+'%':n+' · '+share.toFixed(1)+'%';return `<td${!foot&&highlight==='on'&&max>0&&n===max?' class="cov-hi"':''}>${escape(text)}</td>`;}).join('');
            return `<tr><th scope="row">${escape(row.label)}</th>${cells}<td class="ordesk-table-total">${row.total}</td></tr>`;
        };
        return {snapshot,html:`${comparisonLegend(spec)}<div class="cov-values-scroll" tabindex="0" role="region" aria-label="${escape(spec.title)} values"><table class="cov-values-table cov-year-table" data-ordesk-table-snapshot="${escape(JSON.stringify(snapshot))}"><thead><tr>${columns.map(col=>`<th scope="col">${escape(col.label)}</th>`).join('')}</tr></thead><tbody>${values.map(row=>line(row,false)).join('')}</tbody><tfoot>${line(total,true)}</tfoot></table></div>`};
    }
'''.replace('\n','\r\n').encode('utf-8')
path.write_bytes(data[:start]+replacement+data[end:])

path=Path('assets/audit_directory.css')
data=path.read_bytes()
data += '''\r\n/* V2.727: Adjustment-style tables without nested vertical scrolling. */\r\n.audit-directory-page .adir-tenure-table{max-height:none;overflow-x:auto;overflow-y:visible}\r\n:is(.directory-tenure-card,.directory-position-card) .cov-values-scroll{max-height:none;overflow-x:auto;overflow-y:visible}\r\n.audit-directory-page .adir-tenure-table thead th{position:static;box-shadow:none}\r\n:is(.directory-tenure-card,.directory-position-card) .cov-values-table tbody th,.directory-tenure-card .adir-tenure-table tbody td{padding:9px 10px}\r\n'''.encode('utf-8')
path.write_bytes(data)

path=Path('audit_directory.php')
data=path.read_bytes().replace(b'<!-- patch-v2.726 -->',b'<!-- patch-v2.726 -->\n<!-- patch-v2.727 -->').replace(b'audit_directory V2.726',b'audit_directory V2.727').replace(b'audit_directory.css?v=2.726',b'audit_directory.css?v=2.727').replace(b'audit_directory_insights.js?v=2.726',b'audit_directory_insights.js?v=2.727')
path.write_bytes(data)
