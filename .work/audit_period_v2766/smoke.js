// Smoke run of the Dashboard IIFE with a fake DOM: every mode x panel option renders without throwing.
const fs=require('fs');const src=fs.readFileSync(__dirname+'/../../assets/audit_calendar.js','utf8').split(String.fromCharCode(13,10)).join(String.fromCharCode(10));
const i=src.indexOf("'use strict';\n    const root = document.getElementById('acalReportContent')");
const start=src.lastIndexOf('(() => {',i);const code=src.slice(start);
const rows=[];const A=['North','South'],P=['Ann','Bob','Cy'];
for(let y of[2025,2026])for(let m=-1;m<12;m++)for(let k=0;k<3;k++)rows.push({y,m,a:A[k%2],c:'X',s:'CRPN'[(m+k+3)%4],d:k,aids:[],p:[P[k%3]],r:[P[(k+1)%3]]});
const html={},made=[];const handlers={root:{}};let out=0;
const mkEl=(id)=>{const o={dataset:{},style:{},classList:{toggle(){},add(){}},children:[],set innerHTML(v){html[id]=v;},get innerHTML(){return html[id]||'';},textContent:'',hidden:false,
 append(){},after(){},insertBefore(){},insertAdjacentHTML(_,h){html[id]=(html[id]||'')+h;},setAttribute(){},querySelector(){return mkEl('q');},querySelectorAll(){return[];},closest(){return null;},addEventListener(t,f){(handlers[id]=handlers[id]||{})[t]=f;},focus(){},value:'',options:[],get firstChild(){return null;}};return o;};
const els={};const get=id=>els[id]=els[id]||mkEl(id);
const document={getElementById:id=>id==='acalRepData'?{textContent:JSON.stringify({rows,due:2,year:2026,years:[2025,2026],roster:{1:'Ann'}})}:get(id),querySelector:()=>mkEl('q'),querySelectorAll:()=>[],createElementNS:()=>{const e=mkEl('n');made.push(e);return e;},createElement:()=>mkEl('e'),addEventListener(){}};
els.acalReportContent=mkEl('acalReportContent');els.acalReportContent.querySelector=()=>mkEl('p');els.acalReportContent.querySelectorAll=()=>[];
const win={};const ls={getItem(){return null;},setItem(){}};
new Function('document','window','localStorage','location','URL',code)(document,win,ls,{href:'http://x'},URL);
const click=(attr,val,pw)=>{handlers.acalReportContent.click({target:{closest:s=>s===`[${attr}]`?{dataset:{pw,[attr.replace('data-','').replace(/-./g,m=>m[1].toUpperCase())]:val}}:null}});};
for(const pw of['kpi','trend','area','aud','tim','qtr'])for(const m of['q','y','m']){click('data-pmode',m,pw);click('data-pnone','',pw);click('data-pall','',pw);}
console.log('smoke OK');
const gv=(w,k,v)=>handlers.acalReportContent.click({target:{closest:s=>s==='[data-gv]'?{dataset:{gw:w,gk:k,gv:v}}:null}});
for(const m of['m','q','y']){for(const pw of['area','aud','tim','qtr','trend'])click('data-pmode',m,pw);for(const w of['area','aud']){gv(w,'gby','per');gv(w,'gby','ent');gv(w,'gby','per');gv(w,'sm',w==='aud'?'rep':'planned');for(const t of['bar','horizontal','line','table'])gv(w,'type',t);}
 gv('tim','group','per');gv('qtr','by','m');gv('qtr','by','y');gv('trend','data','cov');}
console.log('smoke split OK');

// Charges layout: periods are the x-axis labels
const has=t=>made.some(e=>e.textContent===t);
for(const [mode,want] of [['q','Q1'],['m','JAN']]){made.length=0;for(const pw of['aud','area'])click('data-pmode',mode,pw);gv('aud','type','bar');gv('area','type','bar');
 if(!has(want)||!has(mode==='q'?'Q4':'DEC'))throw new Error('axis labels missing for '+mode);}
made.length=0;gv('aud','gby','ent');if(!has('Ann'))throw new Error('entity view must label auditors');
console.log('axis labels OK');
