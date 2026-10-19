const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '../..');
const chartSource = fs.readFileSync(path.join(root, 'assets/charges_overview.js'), 'utf8');
const graphCode = chartSource.slice(chartSource.indexOf('const monthNames'), chartSource.indexOf('const money ='));
const graph = new Function('window', graphCode + '\nreturn window.ORDESKChargesGraphChoices;')({});

const groups = ['OFAR', 'OGAL'];
const years = ['2026', '2025'];
const annual = groups.map(label => ({label, amount: 9999, records: 99, years: {}}));
const choices = {kind: 'group', years, periodOptions: {quarterly: {'1':'Q1','2':'Q2','3':'Q3','4':'Q4'}},
    choices: {total_all: annual, employee_all: annual}};
for (let quarter = 1; quarter <= 4; quarter++) {
    choices.choices['total_quarterly_' + quarter] = groups.map((label, entity) => ({label, years: {
        '2025': {amount: quarter * 10 + entity, records: quarter},
        '2026': {amount: quarter === 3 && entity === 1 ? 0 : quarter * 100 + entity,
            records: quarter === 3 && entity === 1 ? 0 : quarter}
    }}));
}
const setting = selected => ({period:'quarterly', trendData:'total', selectedPeriods:{quarterly:selected}});
for (const selected of [['1'], ['1','2'], ['1','2','3','4']]) {
    const resolved = graph.resolve(choices, setting(selected));
    const expected = years.slice().reverse().flatMap(year => selected.map(quarter => year + '__' + quarter));
    assert.deepEqual(resolved.series.map(series => series.id), expected);
    assert.deepEqual(resolved.series.map(series => series.label),
        years.slice().reverse().flatMap(year => selected.map(quarter => 'Q' + quarter + ' ' + year)));
    assert.equal(resolved.rows[0].years['2026__1'].amount, 100);
    assert.equal(resolved.rows[1].years['2026__1'].amount, 101);
    if (selected.includes('2')) assert.equal(resolved.rows[1].years['2026__2'].amount, 201);
    if (selected.includes('3')) assert.equal(resolved.rows[1].years['2026__3'].records, 0);
}
assert.equal(graph.resolve(choices, setting([])).empty, true);

const reportSource = fs.readFileSync(path.join(root, 'assets/dashboard_report_export.js'), 'utf8');
const reportCode = reportSource.slice(reportSource.indexOf('function sortedRows('),
    reportSource.indexOf('// Compact labels get a free lane;', reportSource.indexOf('function sortedRows(')));
const report = new Function('colors','escape','money','count','value',reportCode
    + '\nreturn {sortedRows,seriesColor,reportLegend,quarterDefault};')(
        [], String, value => String(value), value => String(value),
        (row, year) => row.years?.[year.id] || {amount:0, records:0});
const resolved = graph.resolve(choices, setting(['1','2']));
for (const key of ['branch', 'area']) {
    const part = {key, rows:resolved.rows, series:resolved.series};
    const custom = {type:'bar', period:'quarterly', metric:'amount', sort:'descending',
        colors:{positive:'#112233',negative:'#aa0000',records:'#445566'},
        yearColors:{'2026':'#123456'}, categoryColors:{},
        quarterColors:{'2026__1':'#00aaff','2026__2':'#ff5500'}};
    assert.equal(report.seriesColor(part,part.rows[0],resolved.series[2],2,'amount',custom,resolved.series),'#00aaff');
    assert.equal(report.seriesColor(part,part.rows[1],resolved.series[3],3,'amount',custom,resolved.series),'#ff5500');
    assert.match(report.reportLegend(part,resolved.series,custom),/Q1 2026/);
    assert.match(report.reportLegend(part,resolved.series,custom),/#00aaff/);
    assert.deepEqual(report.sortedRows(part,custom).map(row => row.label), ['OGAL','OFAR']);
    const filtered = {...part, rows:part.rows.slice(0,1)};
    assert.equal(report.seriesColor(filtered,filtered.rows[0],resolved.series[2],2,'amount',custom,resolved.series),'#00aaff');
    const otherType = {...custom,type:'horizontal'};
    assert.equal(report.seriesColor(part,part.rows[0],resolved.series[2],2,'amount',otherType,resolved.series),'#123456');
    assert.equal(report.seriesColor(part,part.rows[0],resolved.series[2],2,'amount',custom,resolved.series),'#00aaff');
    assert.notEqual(report.quarterDefault(resolved.series[0]), report.quarterDefault(resolved.series[2]));
}
const snapshotBody = reportSource.slice(reportSource.indexOf('function snapshot(root, context, settings) {'),
    reportSource.indexOf('function legend(series) {'));
const keys = ['kpi','trend','category','company_kpi','business','summary','branch','area'];
const panels = keys.map(key => ({dataset:{auditPart:key,reportSectionId:key,
    auditModel:JSON.stringify({key,title:key,rows:['branch','area'].includes(key)?annual:[],
        series:years.map(year=>({id:year,label:year})),
        ...(['branch','area'].includes(key)?{graphChoices:choices}:{})})}}));
const chartSetting = {type:'bar',period:'quarterly',trendData:'total',metric:'amount',display:'total',
    selectedPeriods:{quarterly:['1','2']},selectedGroups:['OFAR'],sort:'default',
    colors:{positive:'#112233',negative:'#aa0000',records:'#445566'},
    yearColors:{},categoryColors:{},quarterColors:{'2026__1':'#00aaff','2026__2':'#ff5500'}};
const snapshot = new Function('root','context','settings','sources','readKpiPeso','copy','overviewSettings',
    'window','metricsFor','metricName','value','shareOf','liveCards',
    'let kpiPesoLive;'+snapshotBody+'\nreturn snapshot(root,context,settings);')(
        {},{sections:keys.map(id=>({id}))},{branch:chartSetting,area:chartSetting},
        ()=>panels,()=> 'on',input=>JSON.parse(JSON.stringify(input)),()=>({}),
        {ORDESKChargesGraphChoices:graph,ORDESKChargesAuditReports:{}},
        item=>item.metric==='both'?['amount','records']:[item.metric],
        metric=>metric==='amount'?'Amount':'Records',
        (row,year)=>row.years?.[year.id]||{amount:0,records:0},()=>0,()=>({}));
for (const key of ['branch','area']) {
    const block=snapshot.blocks.find(item=>item.title.startsWith(key));
    assert.equal(block.rows.length,1);
    assert.equal(block.rows[0]['amount_2026__1'],100);
    assert.equal(block.rows[0]['amount_2026__2'],200);
    assert.equal(block.columns.find(item=>item.key==='amount_2026__2').label,'Q2 2026 Amount (PHP)');
    assert.match(block.subtitle,/#ff5500/);
}
assert.match(chartSource,/state\.period !== 'quarterly' && \(periodPositions\.size > 6 \|\| display\.length > 12\)/);
assert.match(chartSource,/state\.quarterColors\[event\.target\.dataset\.covQuarterColor\] = event\.target\.value/);
console.log('PASS: quarter values, order, labels, colors, sorting, filtering, chart switching, export blocks, and empty selection');
