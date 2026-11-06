// Isolated event/Canvas contract checks; no browser or application database.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const crypto = require('node:crypto');
const events = {}, images = [], blobs = [], draws = [];
let badTransfer = false, posted = 0, urlCount = 0;
function canvas() {
  return { width:512, height:512, hidden:false, attrs:{}, classList:{toggle(){}},
    setAttribute(k,v){this.attrs[k]=v;}, getBoundingClientRect(){return {width:128};},
    focus(){}, setPointerCapture(){}, releasePointerCapture(){}, hasPointerCapture(){return true;},
    getContext(){return {fillRect(){},set fillStyle(v){},drawImage(...a){draws.push(a);}};},
    toBlob(cb){blobs.push(cb);}, closest(selector){return selector==='[data-aph-crop]'?this:this.owner;}
  };
}
const document = {addEventListener(k,fn){events[k]=fn;},createElement:canvas};
const revoked = [];
const sandbox = {document,WeakMap,Math,URL:{createObjectURL(){return 'blob:'+ ++urlCount;},revokeObjectURL(u){revoked.push(u);}},
  Image: class {constructor(){images.push(this);}}, File:class {constructor(parts,name,opts){this.name=name;this.type=opts.type;this.size=parts[0].size;}},
  DataTransfer:class {constructor(){if(badTransfer)throw Error('unsupported');this.files=[];this.items={add:f=>this.files.push(f)};}}
};
vm.runInNewContext(fs.readFileSync('assets/audit_profile_photos.js','utf8'),sandbox);
function makeForm() {
  const f={isConnected:true,items:{},closest(){return this;},reset(){this.items['input[type=file]'].files=[];},
    checkValidity(){return this.items['input[type=file]'].files.length>0;},
    requestSubmit(){const e=event(this);events.submit(e);if(!e.prevented)posted++;}};
  for(const key of ['.aph-preview','.aph-status','[type=submit]','[data-aph-cancel]','[data-aph-reset]','[data-aph-position]'])f.items[key]={hidden:false,disabled:false,textContent:''};
  const c=canvas();c.owner=f; f.items['[data-aph-crop]']=c;
  f.items['.aph-preview'].querySelector=()=>c;
  f.items['input[type=file]']={type:'file',files:[],closest(){return f;}};
  f.querySelector=k=>f.items[k]||null;
  return f;
}
function event(target,extra={}){return {target,preventDefault(){this.prevented=true;},...extra};}
function pick(f,w,h){const input=f.items['input[type=file]'];input.files=[{name:'test.png',type:'image/png',size:123}];events.change(event(input));const img=images.at(-1);if(w){img.naturalWidth=w;img.naturalHeight=h;img.onload();}return img;}
function key(f,k,shiftKey=false){events.keydown(event(f.items['[data-aph-crop]'],{key:k,shiftKey}));}
function click(f,selector){events.click(event({closest:s=>s===selector?{closest:()=>f}:null}));}
function rect(){return draws.at(-1).slice(1,5);}
function submit(f){events.submit(event(f));}

// Group 1: rendered crop geometry and movement, including pointer boundaries.
const f=makeForm();pick(f,1000,500);assert.deepEqual(rect(),[250,0,500,500]);
key(f,'ArrowRight');assert(rect()[0]<250);key(f,'ArrowLeft');assert.equal(rect()[0],250);
const c=f.items['[data-aph-crop]'];
events.pointerdown(event(c,{pointerId:1,button:0,clientX:0,clientY:0}));
events.pointermove(event(c,{pointerId:1,clientX:1000,clientY:1000}));assert.deepEqual(rect(),[0,0,500,500]);
events.pointerup(event(c,{pointerId:1}));
click(f,'[data-aph-reset]');assert.deepEqual(rect(),[250,0,500,500]);
pick(f,500,1000);key(f,'ArrowDown',true);assert(rect()[1]<250);assert.equal(rect()[0],0);
pick(f,300,300);key(f,'ArrowRight');assert.deepEqual(rect(),[0,0,300,300]);
pick(f,4000,2000);assert.deepEqual(rect(),[256,0,512,512]);
console.log('PASS group 1: crop geometry / pointer / keyboard / reset');

// Group 2: stale callbacks, cancellation, failures and exact single submit.
const a=pick(f), b=pick(f);b.naturalWidth=600;b.naturalHeight=300;b.onload();const before=draws.length;
a.naturalWidth=300;a.naturalHeight=600;a.onload();assert.equal(draws.length,before);
submit(f);const cancelled=blobs.at(-1);click(f,'[data-aph-cancel]');cancelled({size:500});assert.equal(posted,0);
const pending=pick(f);click(f,'[data-aph-cancel]');pending.naturalWidth=600;pending.naturalHeight=300;pending.onload();assert(f.items['.aph-preview'].hidden);
pick(f,600,300);submit(f);blobs.at(-1)(null);assert.equal(posted,0);assert(!f.items['[type=submit]'].disabled);
badTransfer=true;submit(f);blobs.at(-1)({size:500});assert.equal(posted,0);badTransfer=false;
const savedRect=rect();submit(f);submit(f);assert.deepEqual(rect(),savedRect);blobs.at(-1)({size:500});assert.equal(posted,1);assert.equal(f.items['input[type=file]'].files[0].name,'photo.jpg');
const detached=makeForm();pick(detached,600,300);submit(detached);detached.isConnected=false;blobs.at(-1)({size:500});assert.equal(posted,1);
const removed=makeForm(), loading=pick(removed);removed.isConnected=false;loading.naturalWidth=600;loading.naturalHeight=300;loading.onload();assert.equal(posted,1);
assert(revoked.length>0);
console.log('PASS group 2: async selection / cancel / detach / failure / guarded submit');

// Group 3: shared form/consumers and unchanged security/global-preview boundaries.
const helper=fs.readFileSync('helpers/audit_profile_photos.php','utf8');
assert.equal((helper.match(/data-ordesk-file-preview="off"/g)||[]).length,1);
assert(helper.includes('data-aph-crop'));assert(helper.includes('data-aph-reset'));
assert(helper.includes('patch-v2.789-photo-centering'));assert(helper.includes('?v=2.789'));
for(const p of ['audit_directory.php','profile.php'])assert(fs.readFileSync(p,'utf8').includes('aph_form_html('));
const baseline=JSON.parse(fs.readFileSync('.work/photo_centering_v2789/baseline.json','utf8'));
for(const p of ['assets/ordesk-file-preview.js','audit_profile_photo.php','audit_directory.php','profile.php','helpers/audit_directory_cards.php'])assert.equal(crypto.createHash('sha256').update(fs.readFileSync(p)).digest('hex'),baseline[p].sha256,p+' unchanged');
const original=fs.readFileSync('_codex_backups/V2_789_Audit_Photo_Centering_20261106/helpers/audit_profile_photos.php','utf8');
assert.equal(helper.slice(0,helper.indexOf('function aph_assets()')),original.slice(0,original.indexOf('function aph_assets()')),'server functions unchanged');
assert(fs.readFileSync('assets/audit_profile_photos.css','utf8').includes('touch-action:none'));
console.log('PASS group 3: scoped markup / callers / original security and upload previews');
