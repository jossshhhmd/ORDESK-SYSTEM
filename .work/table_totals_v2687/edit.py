from pathlib import Path
root=Path(__file__).resolve().parents[2]
def edit(name, old, new):
    p=root/name
    s=p.read_text(encoding='utf-8-sig')
    if old not in s: raise RuntimeError(f'Missing anchor: {name}: {old[:80]}')
    p.write_text(s.replace(old,new,1),encoding='utf-8')

edit('assets/adjustment_overview.js', 'if (ids.length < 2 || ids.length > 6) return false;', "if (ids.length < 2 || (ids.length > 6 && state.type !== 'table')) return false;")
edit('assets/adjustment_overview.js', "            table.append(head, body);\n            target.append(table);", """            table.append(head, body);
            // V2.687: each metric sums only its visible period/year columns; change columns are never added.
            const totals = window.ORDESKTableTotals;
            totals.complete(table, {rows, display: state.display, format,
                columns: keys.map(key => ({key, label: defs[key].label, metric: metricOf(key), get: row => valueOf(row, key)})).concat(
                    extras.map(extra => ({key: extra.head, label: extra.head, metric: extra.metric, kind: extra.kind, get: extra.get,
                        ...(extra.kind === 'pct' ? {aggregate: list => {
                            const aggregate = {};
                            keys.forEach(key => { aggregate[key] = totals.sum(list.map(row => valueOf(row, key))); });
                            return extra.get(aggregate);
                        }} : {})})))
            });
            target.append(table);""")

# Charges annual tables lack totals; existing monthly/quarterly pivot remains untouched.
edit('assets/charges_overview.js', "            if (compact) {\n                header.append", "            if (compact && state.type !== 'table') {\n                header.append")
edit('assets/charges_overview.js', '                if (compact) series.forEach(year => {', "                if (compact && state.type !== 'table') series.forEach(year => {")
edit('assets/charges_overview.js', "            table.classList.toggle('cov-many-years', compact);\n            table.append(body); return table;", """            table.classList.toggle('cov-many-years', compact && state.type !== 'table');
            table.append(body);
            if (state.type === 'table') window.ORDESKTableTotals.complete(table, {rows, display: state.display,
                format: (amount, key) => exact(amount, key),
                columns: series.map(year => ({key: year.id, label: year.label + ' ' + metricName(metric), metric, get: row => valueOf(row, metric, year)}))});
            return table;""")

# The workbook consumes exactly the table columns and grand-total row, including separate-year tables.
edit('assets/dashboard_report_export.js', "        const adjustmentChart = panel.querySelector('[data-adj-shown]');", """        const totalTables = [...panel.querySelectorAll('table[data-ordesk-table-snapshot]')];
        if (totalTables.length) {
            const tables = totalTables.map(table => JSON.parse(table.dataset.ordeskTableSnapshot));
            const sameColumns = tables.every(table => JSON.stringify(table.columns) === JSON.stringify(tables[0].columns));
            if (sameColumns) {
                block.columns = tables[0].columns;
                block.rows = tables.flatMap((table, index) => table.rows.map(row => ({...row, label: row.label + (tables.length > 1 ? ' · ' + (totalTables[index].closest('[data-year]')?.dataset.year || (index + 1)) : '')})));
                block.display = tables[0].display;
                block.chart = {...choice, display: block.display};
                return block;
            }
        }
        const adjustmentChart = panel.querySelector('[data-adj-shown]');""")
# Native calculation footer also belongs in Excel.
edit('assets/dashboard_report_export.js', "            table.querySelectorAll('tbody tr').forEach(row => {\n                const cells = [...row.querySelectorAll('td')];", "            table.querySelectorAll('tbody tr, tfoot tr').forEach(row => {\n                const cells = [...row.children];")

# Footer sums periods vertically; positive, negative and net remain distinct measures.
edit('helpers/adjustment_dashboard_view.php', '            </tbody>\n        </table>\n    </div>\n</section>', """            </tbody>
            <tfoot><tr><th scope="row">Total</th>
                <td><?php echo $recordCountDisplay(array_sum(array_column($trendSeries, 'records'))); ?></td>
                <?php foreach (['positive', 'negative', 'net'] as $totalKey): ?>
                <td><?php echo arm_h(arm_dashboard_movement_value(array_sum(array_column($trendSeries, $totalKey)), $dashboardUsesQuantityMovement)); ?></td>
                <?php endforeach; ?>
            </tr></tfoot>
        </table>
    </div>
</section>""")

css='''
/* V2.687: Charges Total column/footer palette, shared across dashboard and report copies. */
.ordesk-table-total { color:#244a95; font-weight:700 !important; text-align:right !important; background:#f2f6fc !important; white-space:nowrap; }
tbody tr:nth-child(even) .ordesk-table-total { background:#eaf1fb !important; }
table:has(.ordesk-table-total) tfoot th, table:has(.ordesk-table-total) tfoot td,
.month-calc-table tfoot th, .month-calc-table tfoot td { background:#edf4fd; color:#244a95; font-weight:700; border-top:2px solid #cfdcf0; white-space:nowrap; text-align:right; }
table:has(.ordesk-table-total) tfoot th:first-child, .month-calc-table tfoot th:first-child { text-align:left; }
'''
for f in ['assets/adjustment_overview.css','assets/charges_overview.css']:
    p=root/f;p.write_text(p.read_text(encoding='utf-8-sig')+css,encoding='utf-8')

# Every caller of a changed shared asset gets the same version and sentinel.
import re
for f in ['adjustment_report.php','audit_dashboard.php','audit_calendar.php','dorm.php']:
    p=root/f;s=p.read_text(encoding='utf-8-sig')
    s=re.sub(r'(assets/(?:adjustment_overview\.(?:js|css)|charges_overview\.(?:js|css)|dashboard_report_export\.js)\?v=)[^"\s>]+',r'\g<1>2.687',s)
    if 'assets/adjustment_overview.js' in s or 'assets/charges_overview.js' in s:
        asset='adjustment_overview.js' if 'assets/adjustment_overview.js' in s else 'charges_overview.js'
        anchor='<script src="assets/'+asset
        s=s.replace(anchor,'<script src="assets/dashboard_table_totals.js?v=2.687" defer></script>'+anchor,1)
    s=s.replace('<!doctype html>','<!doctype html><!-- patch-v2.687 -->',1) if '<!doctype html>' in s else s.replace('<html', '<!-- patch-v2.687 -->\n<html',1)
    p.write_text(s,encoding='utf-8')
rule='- Bawat table chart type ay may Total (sum ng lahat ng period) tulad ng Charges Report; sa Download Report ay pareho.\n'
for f in ['AGENTS.md','CLAUDE.md']:
    edit(f,'## Disenyo at Download Report (pinal, 19 Okt 2026)\n','## Disenyo at Download Report (pinal, 19 Okt 2026)\n'+rule)
print('Applied V2.687 table totals changes.')
