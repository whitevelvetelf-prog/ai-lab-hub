// Проходить іспит Junior (exam.js) N разів без браузера й друкує результати onResult рядками JSON. node bugville-junior-sim.js N
const fs=require('fs'),path=require('path'),N=+process.argv[2]||200;
const el=()=>({style:{},dataset:{},value:'',scrollTop:0,addEventListener(){},querySelector(){return el()},querySelectorAll(){return []},append(){},focus(){},scrollIntoView(){},isConnected:false});
global.document={createElement:el,body:{append(){},style:{}}};
global.SND={play(){}};global.FX={rain(){},burst(){},mid(){return [0,0]}};global.BOT=()=>'';global.setTimeout=()=>0;
const EXAM=new Function(fs.readFileSync(path.join(__dirname,'../public/assets/js/bugville-places/exam.js'),'utf8')+';return EXAM')();
if(process.argv[3]==='ids'){console.log(JSON.stringify(EXAM.IDS));process.exit()}
const out=[];let state={};
for(let n=0;n<N;n++){
 EXAM.open({lang:()=>n%2?'uk':'en',toggleLang(){},stickers:()=>99,state,save(x){state=x},onResult:x=>out.push(x),zone:'Europe/Kyiv'});
 EXAM.click('start');const skill=Math.random();
 for(let i=0;i<10;i++){const r=EXAM.r,x=EXAM.X[r.id],good=()=>Math.random()<skill,any=k=>Math.floor(Math.random()*k);
  const toggles=(right,total,need)=>{let g=0;while(!x.ready()&&g++<200){const v=good()&&right.length?right[any(right.length)]:any(total);if(!r.sel[v])x.act('t',String(v))}};
  if(r.id==='form'){for(const b of r.bugs)if(good())r.seen[b]=1;let g=0;while(!x.ready()&&g++<200){const v=good()?r.bugs[any(3)]:any(7);if(!r.sel[v])x.act('rule',String(v))}}
  else if(r.id==='edge')toggles(r.v.map((v,i)=>r.right.includes(v)?i:-1).filter(i=>i>=0),8);
  else if(r.id==='group')toggles([0,1,2,3].map(k=>r.k.indexOf(k)),8);
  else if(r.id==='reqs')toggles([r.q.v,r.q.c[0]],5);
  else if(r.id==='table'){for(let i=0;i<6;i++)if(good()?r.bad.includes(i):any(2))x.act('t',String(i));if(!x.ready())x.act('t','0')}
  else if(r.id==='sql'){for(let i=0;i<6;i++)if(good()?r.right.includes(i):any(2))x.act('t',String(i));if(!x.ready())x.act('t','0');x.act('g',String(good()?r.o.indexOf(r.ok):any(r.o.length)))}
  else if(r.id==='report'){x.act('tt',good()?'0':'1');x.act('e',good()?'0':'2');x.act('f',good()?'1':'0');for(const i of good()?[0,1,2,3]:[1,0,2,3])x.act('step',String(i))}
  else if(r.id==='sev')for(let i=0;i<4;i++)for(const j of [0,1])x.act('s',''+i+j+(good()?r.q[i].k[j]:any(2)));
  else for(let i=0;i<4;i++)x.act('s',''+i+(good()?(r.q[i].k??r.q[i].w):any(3)));
  EXAM.click('done');EXAM.click('next')}}
console.log(JSON.stringify({results:out,state}));
