const assert = require('node:assert/strict');
const fs = require('node:fs');

const chartSource = fs.readFileSync(__dirname + '/assets/charges_overview.js', 'utf8');
const chartHelpers = chartSource.slice(chartSource.indexOf('const monthNames'),
    chartSource.indexOf('const money ='));
const graphs = new Function('window', chartHelpers + '\nreturn window.ORDESKChargesGraphChoices;')({});

const annual = [
    {label:'Area A',amount:90,records:9,years:{'2026':{amount:60,records:6},'2025':{amount:30,records:3}}},
    {label:'H.O',amount:30,records:3,years:{'2026':{amount:20,records:2},'2025':{amount:10,records:1}}}
];
const quarters = {
    '1': [
        {label:'Area A',years:{'2026':{amount:10,records:1},'2025':{amount:5,records:1}}},
        {label:'H.O',years:{'2026':{amount:3,records:1},'2025':{amount:2,records:0}}}
    ],
    '3': [
        {label:'Area A',years:{'2026':{amount:30,records:3},'2025':{amount:15,records:1}}},
        {label:'H.O',years:{'2026':{amount:7,records:1},'2025':{amount:4,records:1}}}
    ]
};
const choices = {kind:'group',years:['2026','2025'],periodOptions:{quarterly:{'1':'Q1','3':'Q3'}},
    choices:{total_all:annual,total_quarterly_1:quarters['1'],total_quarterly_3:quarters['3']}};
const selected = {period:'quarterly',trendData:'total',selectedPeriods:{quarterly:['1','3']}};
const multiple = graphs.resolve(choices,selected);
assert.deepEqual(multiple.series.map(item=>item.id),['2026__1','2025__1','2026__3','2025__3']);
assert.match(multiple.caption,/Q1 \+ Q3/);
assert.equal(multiple.rows[0].years['2026__3'].amount,30);
assert.equal(multiple.rows[1].years['2025__1'].amount,2);

const single = graphs.resolve(choices,{...selected,selectedPeriods:{quarterly:['3']}});
assert.deepEqual(single.series.map(item=>item.id),['2026__3','2025__3']);
assert.equal(single.rows[0].years['2026__3'].amount,30);
assert.equal(graphs.resolve(choices,{...selected,selectedPeriods:{quarterly:[]}}).empty,true);

const linesA = graphs.lines(multiple.rows,multiple.series,multiple.rows);
const linesB = graphs.lines([...multiple.rows].reverse(),multiple.series,multiple.rows);
const lineKey = series => series.find(item=>item.company==='Area A'&&item.yearId==='2026').id;
assert.equal(lineKey(linesA.series),lineKey(linesB.series));
assert.equal(linesA.rows.find(row=>row.label==='Q3').years[lineKey(linesA.series)].amount,30);

const reportSource = fs.readFileSync(__dirname + '/assets/dashboard_report_export.js','utf8');
const reportHelpers = reportSource.slice(reportSource.indexOf('function sortedRows('),
    reportSource.indexOf('// Compact labels get a free lane;',reportSource.indexOf('function sortedRows(')));
const reports = new Function('colors','escape','money','count','value',reportHelpers+
    '\nreturn {sortedRows,shareOf,seriesColor,reportLegend};')(
    ['#999999'],String,value=>String(value),value=>String(value),
    (row,year)=>row.years?.[year.id]||{amount:0,records:0});
const part = {key:'area',rows:[multiple.rows[0]],baseRows:multiple.rows,series:multiple.series};
const setting = {sort:'default',type:'bar',metric:'amount',colors:{positive:'#112233',negative:'#aa0000',records:'#445566'},
    yearColors:{'2026':'#123456','2025':'#abcdef'},categoryColors:{'Area A':'#fedcba'}};
assert.equal(reports.seriesColor(part,part.rows[0],multiple.series[0],0,'amount',setting,multiple.series),'#123456');
assert.equal(reports.seriesColor(part,part.rows[0],multiple.series[1],1,'amount',setting,multiple.series),'#abcdef');
assert.equal(reports.seriesColor(part,part.rows[0],multiple.series[2],2,'amount',setting,multiple.series),'#123456');
assert.equal(reports.shareOf(part,part.rows[0],multiple.series[0],'amount'),10/13*100);
assert.match(reports.reportLegend(multiple.series,setting),/#123456/);
assert.match(reports.reportLegend(multiple.series,setting),/Q3/);
const oneYear=multiple.series.filter(year=>year.yearId==='2026');
assert.equal(reports.seriesColor(part,part.rows[0],oneYear[1],1,'amount',setting,oneYear),'#112233');
assert.equal(reports.seriesColor(part,part.rows[0],linesA.series[0],0,'amount',setting,linesA.series),'#fedcba');
assert.match(reports.reportLegend(linesA.series,{...setting,type:'line'}),/#fedcba/);
assert.deepEqual(reports.sortedRows({...part,rows:multiple.rows},{...setting,sort:'descending'}).map(row=>row.label),['Area A','H.O']);
const snapshotBody=reportSource.slice(reportSource.indexOf('function snapshot(root, context, settings) {'),
    reportSource.indexOf('function legend(series) {'));
const keys=['kpi','trend','category','company_kpi','business','summary','branch','area'];
const panels=keys.map(key=>({dataset:{auditPart:key,reportSectionId:key,
    auditModel:JSON.stringify({key,title:key,rows:key==='branch'||key==='area'?annual:[],
        series:[{id:'2026',label:'2026'},{id:'2025',label:'2025'}],
        ...(key==='branch'||key==='area'?{graphChoices:choices}:{})})}}));
const root={};
const snapshot=new Function('root','context','settings','sources','readKpiPeso','copy','overviewSettings',
    'window','metricsFor','metricName','value','shareOf','liveCards',
    'let kpiPesoLive;'+snapshotBody+'\nreturn snapshot(root,context,settings);')(
        root,{sections:keys.map(id=>({id}))},{branch:{...setting,period:'quarterly',trendData:'total',selectedPeriods:{quarterly:['1']},selectedGroups:['Area A'],display:'total'},
            area:{...setting,period:'quarterly',trendData:'total',selectedPeriods:{quarterly:['1','3']},selectedGroups:['Area A'],display:'total'}},
        ()=>panels,()=> 'on',input=>JSON.parse(JSON.stringify(input)),()=>({}),
        {ORDESKChargesGraphChoices:graphs,ORDESKChargesAuditReports:{}},item=>item.metric==='both'?['amount','records']:[item.metric],
        item=>item==='amount'?'Amount':'Records',(row,year)=>row.years?.[year.id]||{amount:0,records:0},reports.shareOf,()=>({}));
const areaBlock=snapshot.blocks.find(block=>block.title.startsWith('area'));
const branchBlock=snapshot.blocks.find(block=>block.title.startsWith('branch'));
assert.equal(areaBlock.rows.length,1);
assert.equal(areaBlock.rows[0]['amount_2026__3'],30);
assert.equal(areaBlock.columns.find(column=>column.key==='amount_2026__3').label,'2026 · Q3 Amount (PHP)');
assert.equal(branchBlock.rows[0]['amount_2026__1'],10);
assert.equal(branchBlock.columns.some(column=>column.key==='amount_2026__3'),false);
console.log('Quarter selection, stable series, values, colors, share bases, and export sorting: passed');
