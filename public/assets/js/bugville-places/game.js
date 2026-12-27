{
const $=i=>document.getElementById(i), rnd=n=>Math.floor(Math.random()*n), pick=a=>a[rnd(a.length)];
const mix=a=>{a=[...a];for(let i=a.length-1;i>0;i--){const j=rnd(i+1);[a[i],a[j]]=[a[j],a[i]]}return a};
const KEY='bugville-places-1';
let S={lang:'uk',aud:true,mus:true,calm:false,quiet:false,xp:0,best:0,fix:{},gold:{},words:{},seen:{},exam:{}};
// гість — localStorage; акаунт — стан із сервера (бали рахує сервер, тут лише показ)
const C=CLOUD.C, ACC=CLOUD.acc;
let guest={};try{guest=JSON.parse(localStorage.getItem(KEY)||'{}')||{}}catch(e){}
// іспит: стан із двох місць разом — тренування обох, кращий результат, більше спроб, раніша дата складання (так само — bvx_merge на сервері)
const exJoin=(x,y)=>{if(!y)return x;x.train={...y.train,...x.train};for(const k of ['best','tries'])x[k]=Math.max(x[k]||0,y[k]||0);const p=[x.passed,y.passed].filter(Boolean);x.passed=p.length?Math.min(...p):0;return x};
const adopt=st=>{if(!st)return;exJoin(S.exam,st.exam);for(const k of ['xp','best','fix','gold','words','old','nick'])S[k]=st[k];S.seen={...st.seen,...S.seen}};
if(ACC){Object.assign(S,C.state.prefs);adopt(C.state)}else{S={...S,...guest};if(!S.gid)S.gid=Array.from(crypto.getRandomValues(new Uint8Array(16)),x=>x.toString(16).padStart(2,'0')).join('')}
if(C.lang&&(ACC||C.langFixed))S.lang=C.lang;
const save=()=>{if(ACC)return CLOUD.prefs(S);try{localStorage.setItem(KEY,JSON.stringify(S))}catch(e){}};
const esc=x=>String(x).replace(/[&<>"']/g,c=>'&#'+c.charCodeAt(0)+';');
const li=()=>S.lang==='uk'?0:1, T=x=>x[li()], U=k=>T(UI[k]);
let G=null,R=null,jobs=[],tick=0,shown=0;           // G — зміна, R — поточне завдання
const later=(f,ms)=>{const id=setTimeout(()=>document.hidden||modalOpen?later(f,400):f(),ms);jobs.push(id)};
const clear=()=>{jobs.forEach(clearTimeout);jobs=[];clearInterval(tick)};
// мова підписів: «гість» інколи говорить іншою
const W=(uk,en)=>[uk,en][R&&R.swap?1-li():li()];

const play=SND.play;

/* ---------- місто ---------- */
const stickers=p=>[(S.fix[p.id]||0)>=1,(S.fix[p.id]||0)>=5,!!S.gold[p.id]];
function town(){
 const cols=['#3a4be0','#5a3fe0','#2f62d8','#6a45e8','#3a4be0','#4a55dc','#5a3fe0'],hs=[190,150,235,215,140,190,168];
 let o='<defs><linearGradient id="ry" x1="0" y1="1" x2="0" y2="0"><stop stop-color="#ffe9a0" stop-opacity=".5"/><stop offset="1" stop-color="#ffe9a0" stop-opacity="0"/></linearGradient><linearGradient id="gd" x1="0" y1="0" x2="0" y2="1"><stop stop-color="#fff" stop-opacity=".25"/><stop offset=".5" stop-color="#fff" stop-opacity="0"/><stop offset="1" stop-color="#00032c" stop-opacity=".55"/></linearGradient></defs>';
 o+='<path class="ray" d="M170 380L110 40H230Z" fill="url(#ry)"/><path class="ray" style="animation-delay:-4s" d="M590 380L530 40H650Z" fill="url(#ry)"/>';
 o+='<g opacity=".75"><path d="M330 385L384 190L438 385" stroke="#8fa2ff" stroke-width="8" fill="none"/><g class="whl"><circle cx="384" cy="190" r="92" stroke="#ff8fd0" stroke-width="7" fill="none"/>'+Array.from({length:8},(_,i)=>{const a=i*Math.PI/4,x=384+92*Math.cos(a),y=190+92*Math.sin(a);return `<path d="M384 190L${x} ${y}" stroke="#ffffff80" stroke-width="2"/><circle cx="${x}" cy="${y}" r="13" fill="${['#ffd23f','#4fe3b6','#ff6b5e','#8fa2ff'][i%4]}"/>`}).join('')+'</g></g>';
 o+='<path d="M-400 330Q-120 270 60 310T400 290T760 310T1160 290V430H-400Z" fill="#1d2690"/>';
 GROUPS.forEach((G0,g)=>{const ps=PLACES.filter(p=>p.g===g),x=14+g*105,h=hs[g],y=384-h;
  o+=`<g class="bl" data-a="jump" data-v="${g}">`;
  o+=g%3===0?`<path d="M${x-7} ${y+2}L${x+47} ${y-42}L${x+101} ${y+2}Z" fill="#ff6b5e"/><path d="M${x+47} ${y-42}L${x+101} ${y+2}H${x+62}Z" fill="#d8443a"/>`:g%3===1?`<rect x="${x-5}" y="${y-12}" width="104" height="16" rx="7" fill="#ffd23f"/><path d="M${x+70} ${y-12}V${y-46}" stroke="#ffd23f" stroke-width="4"/><circle class="fk" cx="${x+70}" cy="${y-48}" r="6" style="animation-duration:1.6s"/>`:`<path d="M${x} ${y+1}a47 40 0 0 1 94 0Z" fill="#4fe3b6"/><path d="M${x+47} ${y-39}a47 40 0 0 1 47 40h-26Z" fill="#23b388"/>`;
  o+=`<rect x="${x}" y="${y}" width="94" height="${h}" fill="${cols[g]}"/><rect x="${x}" y="${y}" width="94" height="${h}" fill="url(#gd)"/><rect x="${x+72}" y="${y}" width="22" height="${h}" fill="#0003"/>`;
  ps.forEach((p,i)=>{const wx=x+8+(i%2)*41,wy=y+13+Math.floor(i/2)*42,l=S.fix[p.id];o+=l?`<g class="lt" style="animation-delay:${.3+i*.1}s"><rect x="${wx}" y="${wy}" width="36" height="35" rx="8" fill="#ffe27a"/><text x="${wx+18}" y="${wy+26}" font-size="23" text-anchor="middle">${p.e}</text></g>`:`<rect class="fk" style="animation-delay:-${(i*1.3+g*.7)%3.4}s" x="${wx}" y="${wy}" width="36" height="35" rx="8" fill="#0a0f52"/>`});
  o+=`<rect x="${x+31}" y="346" width="32" height="38" rx="9" fill="#0a0f52"/><text x="${x+47}" y="372" font-size="20" text-anchor="middle">${G0[0]}</text></g>`});
 o+='<rect x="-400" y="382" width="1560" height="60" fill="#070b3e"/><path d="M-400 410H1160" stroke="#ffd23f" stroke-width="4" stroke-dasharray="30 24"/>';
 const car=(c,d,y,k)=>`<g class="car ${k}"><g transform="translate(0 ${y})"><path d="M-6 14L-90 4V34Z" fill="#ffe9a0" opacity=".28" transform="${k?'':'translate(84 0) scale(-1 1) translate(-6 0)'}"/><path d="M2 20Q4 6 20 5Q28-10 46-10H60Q72-9 78 5Q92 7 92 20Z" fill="${c}"/><path d="M29 5Q34-5 45-5V5ZM51-5H59Q66-4 71 5H51Z" fill="#cfe4ff"/><path d="M2 20H92V15H2Z" fill="${d}"/><circle cx="24" cy="21" r="8.5" fill="#111"/><circle cx="72" cy="21" r="8.5" fill="#111"/><circle cx="24" cy="21" r="3.5" fill="#cfd6ff"/><circle cx="72" cy="21" r="3.5" fill="#cfd6ff"/></g></g>`;
 o+=car('#ff6b5e','#c93d32',392,'')+car('#4fe3b6','#1f9b77',404,'b');
 $('town').innerHTML=o+`<svg x="322" y="296" width="96" height="108">${BOT()}</svg>`;
}
function chrome(){
 document.documentElement.lang=S.lang;$('brand').textContent=T(['Багвіль','Bugville']);$('town').setAttribute('aria-label',T(['Нічне місто Багвіль','Bugville at night']));
 if(window.alhLangMark)alhLangMark(S.lang);document.querySelectorAll('.site-lang__toggle').forEach(e=>{e.title=T(['Мова інтерфейсу','Interface language']);e.setAttribute('aria-label',e.title+': '+T(['Українська','English']))});$('snd').textContent=S.aud?'🔊':'🔇';$('snd').setAttribute('aria-label',T(PU.snd));$('snd').setAttribute('aria-pressed',S.aud);$('hub').setAttribute('aria-label',T(CT.hub));$('hub').title=T(CT.hub);$('shr').setAttribute('aria-label',T(CT.share));$('help').setAttribute('aria-label',T(['Як грати','How to play']));$('set').setAttribute('aria-label',T(PU.set));
}
const rankOf=x=>RANKS.filter(r=>x>=r[0]).length-1;
const stick=()=>PLACES.reduce((n,p)=>n+stickers(p).filter(Boolean).length,0);
function home(){
 if(exOn)return;   // іспит відкрито поверх міста: місто оновиться після виходу
 if(G&&!G.fin&&G.sh&&G.sh.log.length){G.fin=1;CLOUD.finish(G.sh)}
 clear();G=R=null;FX.env('town');SND.music('town');$('home').hidden=false;$('play').hidden=$('over').hidden=$('sheet').hidden=true;
 $('h1').textContent=U('h1');$('lead').textContent=U('lead');$('mix').textContent=U('mix');shell();
 const k=rankOf(S.xp),a=RANKS[k],z=RANKS[k+1];
 $('stat').innerHTML=`<div><strong>${T(a[1])}</strong>${S.xp} XP<div class="xp"><i style="width:${z?(S.xp-a[0])/(z[0]-a[0])*100:100}%"></i></div></div><div><strong>${S.best}</strong>${U('best')}</div><button data-a="album"><strong>${stick()} / ${PLACES.length*3}</strong>${U('album')} ➜</button>`;
 $('exb').innerHTML=BOT(S.exam.passed?'wow':'')+`<span><b>🎓 ${T(CT.exc)}</b>${T(S.exam.passed?CT.exy:CT.exn)}</span>`;
 $('exc').hidden=!S.exam.passed;$('exc').innerHTML=!S.exam.passed?'':ACC?`<a href="bugville-junior.php">📜 ${T(CT.cert)}</a>`:C.askAge?`<button data-a="age">📜 ${T(CT.certa)}</button>`:C.logged?'':`📜 ${T(CT.certgx)} <a href="${esc(C.urls.register)}">${T(CT.reg)}</a>`;
 $('places').innerHTML=GROUPS.map(([e,n],g)=>`<h2 class="grp" id="g${g}">${e} ${T(n)}</h2><div class="pl">${PLACES.filter(p=>p.g===g).map((p,i)=>{const s=stickers(p),c=FX.E[p.id];return `<button data-a="go" data-v="${p.id}" class="${s[0]?'lit':''}" style="--i:${i+g};background:linear-gradient(155deg,${c[1]},${c[0]})"><span class="e">${p.e}</span><span class="n">${T(p.n)}</span><span class="d">${T(p.d)}</span><span class="s">${['🥉','🥈','🥇'].filter((_,i)=>s[i]).join('')}</span></button>`}).join('')}</div>`).join('');
 town();
}

/* ---------- сайт: рейтинг, акаунт, іспити, поділитися ---------- */
function shell(){
 const u=C.urls||{},a=(h,x)=>h?`<a href="${esc(h)}">${T(x)}</a>`:'';
 $('nav').innerHTML=`<button data-a="rating">🏆 ${T(CT.rating)}</button><button data-a="exams">🎓 ${T(CT.exams)}</button><button data-a="share">🔗 ${T(CT.share)}</button><a href="${esc(C.logged?u.account:u.login)}">👤 ${T(C.logged?CT.acc:CT.login)}</a>${C.askAge?`<button class="wide ok" data-a="age">${T(CT.age)}</button>`:''}`;
 $('oldr').hidden=!S.old;if(S.old)$('oldr').textContent=T(CT.oldr(S.old));
 $('foot').innerHTML=`${T(ACC?CT.footAcc:UI.foot)}<br>${[a(u.privacy,CT.priv),a(u.parents,CT.parents),a(u.classic,CT.classic),'<a href="/">AI LAB HUB</a>'].filter(Boolean).join(' · ')}`;
}
let RP='week',RD=null,NK={v:'',m:'',c:false};
// час гри — завжди за Києвом (літній час враховує браузер), а не за поясом пристрою; старі браузери знають лише назву Europe/Kiev
const KYIV=['Europe/Kyiv','Europe/Kiev'].find(z=>{try{new Intl.DateTimeFormat('uk-UA',{timeZone:z});return true}catch(e){return false}});
const kyivTime=(utc,l)=>new Date(utc.replace(' ','T')+'Z').toLocaleString(l==='uk'?'uk-UA':'en-GB',{timeZone:KYIV,day:'numeric',month:'long',hour:'2-digit',minute:'2-digit'});
const day=(d,o)=>new Date(d+'T12:00:00Z').toLocaleDateString(S.lang==='uk'?'uk-UA':'en-GB',{timeZone:'UTC',...o});
function span(){if(!RD.period_start||RP==='all')return '';if(RP==='month')return day(RD.period_start,{month:'long',year:'numeric'});const e=new Date(RD.period_start+'T12:00:00Z');e.setUTCDate(e.getUTCDate()+6);return day(RD.period_start,{day:'numeric',month:'long'})+' – '+day(e.toISOString().slice(0,10),{day:'numeric',month:'long'})}
function board(){
 const tr=(r,me)=>`<li class="${me?'me':''}"><span class="p">${['🥇','🥈','🥉'][r.pos-1]||r.pos}</span><span class="nk" translate="no">${esc(r.nickname)}${me?` · ${T(CT.you)}`:''}</span><b>${r.score}</b></li>`,m=RD&&RD.me;
 let o=`<div class="tabs">${['week','month','all'].map(p=>`<button data-a="period" data-v="${p}" class="${p===RP?'go':''}" aria-pressed="${p===RP}">${T(CT[p])}</button>`).join('')}</div>`;
 if(!RD)o+=`<p>${T(CT.load)}</p>`;else if(!RD.ok)o+=`<p>${T(CT.fail)}</p>`;else{
  o+=`<p class="sm">${[span(),RD.updated_at&&T(CT.upd)+' '+kyivTime(RD.updated_at,S.lang)].filter(Boolean).join(' · ')}</p>`;
  o+=RD.rows.length?`<ol class="rt">${RD.rows.map(r=>tr(r,m&&m.in_top&&m.pos===r.pos)).join('')}${m&&m.pos&&!m.in_top?tr(m,1):''}</ol>`:`<p>${T(CT.empty)}</p>`;
  if(!C.logged)o+=`<p class="sm">${T(CT.guest)} <a href="${esc(C.urls.register)}">${T(CT.reg)}</a></p>`;
  else if(ACC&&!S.nick)o+=`<form id="nf"><label for="ni">${T(CT.nick)}</label><div class="nf"><input id="ni" maxlength="20" autocomplete="off" spellcheck="false" value="${esc(NK.v)}"><button class="ok">${T(CT.nicks)}</button></div>${NK.c?`<label class="ck"><input type="checkbox" id="nc"> ${T(CT.nickn)}</label>`:''}<p class="sm" role="status">${esc(NK.m||T(CT.nickh))}</p></form>`;
  else if(ACC&&m&&!m.pos)o+=`<p class="sm">${T(m.state==='no_score'?CT.soon:CT.paused)}</p>`;
  if(ACC&&S.nick)o+=`<p class="sm"><a href="${esc(C.urls.ratingSettings)}">${T(CT.more)}</a></p>`}
 return o+`<p class="sm">${T(CT.rtx)}</p>`}
const draw=()=>{const e=$('rt');if(e)e.innerHTML=board()};
async function loadBoard(p){RP=p;RD=null;draw();const r=await CLOUD.api('rating',{period:p});if(RP===p){RD=r;draw()}}
document.addEventListener('submit',async e=>{if(e.target.id!=='nf')return;e.preventDefault();NK.v=$('ni').value;const r=await CLOUD.api('nick',{nickname:NK.v,confirm:!!($('nc')&&$('nc').checked)});
 if(r.ok){S.nick=r.nickname;NK={v:'',m:'',c:false};loadBoard(RP)}else{NK.m=r.message||T(CT.fail);NK.c=r.error==='confirm';draw();$('ni')&&$('ni').focus()}});

/* ---------- вікна ---------- */
let popCb=null,popDef=null,modalOpen=false,exOn=false;
const others=()=>[document.querySelector('header'),$('home'),$('play'),$('over'),$('sheet')];
// під вікном або іспитом решта сторінки недоступна для клавіатури й читачів екрана
const guard=()=>{others().forEach(e=>e.inert=modalOpen||exOn);const x=$('exam');if(x)x.inert=modalOpen};
// def: {m: настрій, c: клас, ic, t, x, demo, html, b: кнопка, b2: друга кнопка}
function pop(def,cb){
 popDef=def;popCb=cb;modalOpen=true;guard();const d=typeof def==='function'?def():def;
 $('pop').hidden=false;$('pop').innerHTML=`<div class="bx ${d.c||''}">${BOT(d.m||'')}${d.ic?`<div class="ic">${d.ic}</div>`:''}<h2>${T(d.t)}</h2>${d.demo?`<div class="demo" aria-hidden="true">${d.demo}</div>`:''}${d.x?`<p>${T(d.x)}</p>`:''}${d.html||''}<button class="go" data-a="popok">${T(d.b||PU.got)}</button>${d.b2?`<button data-a="popno">${T(d.b2)}</button>`:''}</div>`;
 $('pop').scrollTop=0;$('pop').querySelector('[data-a=popok]').focus({preventScroll:true});
 if(d.c==='win'){FX.rain();play('fan')}else play('open')
}
function shut(yes){play('shut');const cb=popCb;$('pop').hidden=true;modalOpen=false;popCb=popDef=null;guard();if(cb)cb(yes)}
function toast(x,m='',must=false){if(S.quiet&&!must)return;play('toast');const e=document.createElement('div');e.className='toast';e.innerHTML=BOT(m)+`<span>${T(x)}</span>`;const b=$('toasts');while(b.children.length>1)b.firstChild.remove();b.append(e);setTimeout(()=>e.remove(),3600)}
const once=k=>{if(S.seen[k])return false;S.seen[k]=1;save();return true};
const settings=()=>({t:PU.set,b:UI.close,html:[['snd',S.aud],['mus',S.mus],['calm',S.calm],['pops',!S.quiet]].map(([k,v])=>`<div class="row"><span>${T(PU[k])}</span><button class="${v?'ok':''}" data-a="tg" data-v="${k}" aria-pressed="${v}">${T(PU[v?'on':'off'])}</button></div>`).join('')});
const albumDef=()=>{const w=Object.keys(WORDS);return {t:UI.album,x:UI.leg,b:UI.close,html:`<div class="al">${PLACES.map(p=>{const s=stickers(p);return `<div class="${s[0]?'lit':''}"><span class="e">${p.e}</span>${T(p.n)}<br>${['🥉','🥈','🥇'].map((m,i)=>s[i]?m:'·').join(' ')}</div>`}).join('')}</div><h2>${U('words')}: ${w.filter(k=>S.words[k]).length} / ${w.length}</h2><ul class="wd">${w.map(k=>`<li>${S.words[k]?`<b lang="en">${WORDS[k][0]}</b>: ${T(WORDS[k][1])}`:'? ? ?'}</li>`).join('')}</ul>`}};
const howDef=h=>({t:HOW[h].t,x:HOW[h].x,demo:HOW[h].d,b:PU.start});
function goal(){const k=rankOf(S.xp),z=RANKS[k+1];return z?[`${PU.toR[0]} «${z[1][0]}» ${PU.left[0]} ${z[0]-S.xp} XP`,`${PU.toR[1]} “${z[1][1]}”: ${z[0]-S.xp} XP ${PU.left[1]}`]:UI.leg}
function wipe(x,y,f){play('whoosh');const w=$('wipe');if(calmMotion)return f();w.style.setProperty('--wx',x+'px');w.style.setProperty('--wy',y+'px');w.classList.remove('on');void w.offsetWidth;w.classList.add('on');setTimeout(f,330)}

/* ---------- п'ять способів гри: make створює завдання, draw малює ---------- */
// чим звір теж міг би поласувати: таке не вважаємо помилкою
const ALSO={'🐶':'🥩🐟🧀','🐻':'🐟🥩🌰','🐭':'🌰🥩','🐒':'🌰🥕','🐿️':'🥕🍌','🐰':'🎋🍌','🦁':'🐟🦴'};
const M={
odd:{make(p,d){
  const n=Math.min(9,4+d),fine=Math.random()<.17;let cells=[],word='wrong',why,key='fine';
  const spoil=(i,ch,w,k)=>{Object.assign(cells[i],ch,{bad:true});why=w;key=k};
  if(p.kind==='pair'){cells=mix(p.a).slice(0,n).map(a=>({e:a[0],b:a[1],t:[a[2],a[3]]}));
   if(!fine){const i=rnd(n),r=cells[i],b=pick(p.a.filter(a=>a[1]!==r.b&&!(ALSO[r.e]||'').includes(a[1])))[1];spoil(i,{b},[`${r.t[0]}: дали ${b}, а треба ${r.b}`,`${r.t[1]}: got ${b}, needs ${r.b}`],r.e+b)}}
  if(p.kind==='tag'){cells=mix(p.a).slice(0,n).map(a=>({e:a[0],t:[a[1],a[2]]}));
   if(!fine){const i=rnd(n),r=cells[i],o=pick(p.a.filter(a=>a[0]!==r.e));spoil(i,{t:[o[1],o[2]]},[`${r.e} це «${r.t[0]}», а на картці «${o[1]}»`,`${r.e} is “${r.t[1]}”, but the card says “${o[2]}”`],r.e+o[0])}}
  if(p.kind==='month'){cells=mix(p.a).slice(0,Math.min(n,8)).map(a=>({b:a[2],t:[a[0],a[1]]}));
   if(!fine){const i=rnd(cells.length),r=cells[i],b=pick(['⛄','🌷','🏖️','🍂'].filter(x=>x!==r.b));spoil(i,{b},[`${r.t[0]} — це ${r.b}, а не ${b}`,`${r.t[1]} is ${r.b}, not ${b}`],r.t[0]+b)}}
  if(p.kind==='fish'){word='visual';const f=pick(p.a);cells=Array.from({length:Math.max(6,n)},()=>({e:f}));
   if(!fine){const i=rnd(cells.length),k=rnd(3);spoil(i,k===0?{fl:'scaleX(-1)'}:k===1?{fl:'scaleY(-1)'}:{e:pick(['👟','🦆','🍌','🧦','☂️'])},[['Вона пливе задом наперед!','Вона пливе догори черевом!','Це взагалі не риба!'][k],['This one swims backwards!','This one swims upside down!','That is not a fish at all!'][k]],f+k)}}
  if(p.kind==='filter'){word='visual';const [a,b]=mix(p.f);cells=mix(p.a).slice(0,Math.max(6,n)).map(e=>({e,b:a}));
   if(!fine)spoil(rnd(cells.length),{b},[`Усім ${a}, а тут ${b}`,`Everyone has ${a}, this one has ${b}`],a+b)}
  if(p.kind==='seat'){word='dup';const s=mix([...Array(20).keys()]).map(x=>x+1);cells=mix(p.a).slice(0,Math.max(5,n)).map((e,i)=>({e,v:s[i]}));
   if(!fine){const [i,j]=mix([...cells.keys()]);cells[i].v=cells[j].v;cells[i].bad=cells[j].bad=true;why=[`Двоє на місці ${cells[j].v}: ${cells[i].e} і ${cells[j].e}`,`Two guests in seat ${cells[j].v}: ${cells[i].e} and ${cells[j].e}`];key='s'+cells[i].e}
   cells.forEach(c=>c.t=[`Місце ${c.v}`,`Seat ${c.v}`])}
  if(p.kind==='name'){word='typo';const ns=mix(p.a).slice(0,Math.min(n,8)),z=fine?-1:rnd(ns.length);
   cells=ns.map((a,i)=>({e:'🎂',q:i===z?[a[1],a[3]]:[a[0],a[2]],o:[a[0],a[2]],bad:i===z}));
   if(!fine){const a=ns[z];why=[`Замовили «${a[0]}», а на торті «${a[1]}»`,`The order says “${a[2]}”, the cake says “${a[3]}”`];key=a[0]}}
  return {cells,word,why,key,fine,time:14+cells.length*2.2}},
 draw(p){const two=p.kind==='name'||R.cells.length===4;return `<div class="g ${two?'two':''} ${{fish:'swim',seat:'seat',name:'name'}[p.kind]||''}">${R.cells.map((c,i)=>`<button class="c ${R.done&&c.bad?'hit':''}" data-a="cell" data-v="${i}" style="--i:${i}">${c.e?`<span class="e"><span style="${c.fl?`transform:${c.fl}`:''}">${c.e}</span></span>`:''}${c.b?`<span class="b">${c.b}</span>`:''}${c.t?`<span>${W(...c.t)}</span>`:''}${c.q?`<span>${T(['Замовили','Order'])}: ${W(...c.o)}<br>${T(['На торті','Cake'])}: <b>${W(...c.q)}</b></span>`:''}</button>`).join('')}</div><div class="act"><button class="ok" data-a="fine">${U('fine')}</button></div>`}},

stop:{make(p,d){
  const len=3+rnd(4)+Math.floor(d/2),fine=Math.random()<.15;let ok,bad,sub=null;
  if(p.gen==='song'){const [s,o]=mix(SONGS);sub=s[0];ok=()=>pick(s[1]);bad=()=>pick(o[1])}
  else if(p.gen==='depth'){ok=()=>{const v=1+rnd(200);return ['🌊',`Глибина: ${v} м`,`Depth: ${v} m`]};bad=()=>pick([['🫧','Глибина: мінус 5 м','Depth: minus 5 m'],['🌋','Глибина: 9999 м','Depth: 9999 m'],['🥟','Глибина: вареник','Depth: dumpling'],['🫥','Глибина: ','Depth: '],['🙃','Глибина: ліворуч','Depth: left'],['🎈','Глибина: мінус 300 м','Depth: minus 300 m']])}
  else if(p.gen==='metro'){const f=(a,b)=>['🚇',`Табло: ${a[0]}<br>Гучномовець: ${b[0]}`,`Board: ${a[1]}<br>Loudspeaker: ${b[1]}`];ok=()=>{const a=pick(STATIONS);return f(a,a)};bad=()=>f(...mix(STATIONS))}
  else{ok=()=>pick(p.ok);bad=()=>pick(p.bad)}
  const seq=[];for(let i=0;i<len;i++){let s,k=0;do s=ok();while(seq.length&&seq[i-1][1]===s[1]&&k++<9);seq.push(s)}
  let b=null;if(!fine){b=bad();seq.push(b)}
  return {seq,b,at:-1,sub,word:'state',fine,key:b?b[1]:'fine',why:b?[`«${b[1].replace('<br>','. ')}»: так бути не може`,`“${b[2].replace('<br>','. ')}”: that must never happen`]:null,ms:Math.max(1300,2500-d*170)}},
 start(){const step=()=>{if(R.done)return;R.at++;R.tAt=performance.now()/1000;if(R.at>=R.seq.length)return R.fine?end(true,UI.isfine,'pass'):end(false,[`${UI.missed[0]}. ${R.why[0]}`,`${UI.missed[1]}. ${R.why[1]}`]);stage();SND.voice(R.p.id);later(step,R.ms*R.k)};later(step,1100)},
 draw(){const s=R.seq[Math.min(R.at,R.seq.length-1)];return (R.sub?`<p class="rule">🎶 ${T(['Пісня','Song'])} ${T(R.sub)}</p>`:'')+`<div class="show">${s?`<canvas id="sc"></canvas><span>${s[1+li()]}</span>`:`<span>${U('watch')}</span>`}</div><button id="stop" class="no" data-a="stop" ${s&&!R.done?'':'disabled'}>${U('stop')}</button>`}},

who:{make(p,d){
  const n=Math.min(p.c.length,3+Math.floor(d/2)),c=mix(p.c).slice(0,n),fine=Math.random()<.17,z=fine?-1:rnd(n),inter=!fine&&d>=2&&Math.random()<.45;
  const w=fine?null:pick(p.c.filter(x=>x!==c[z]));
  return {c,z,w,inter,cnt:c.map(()=>0),last:null,fine,word:inter?'inter':'func',key:fine?'fine':c[z][0]+w[0]+inter,why:fine?null:[`«${c[z][1]}» ${c[z][0]} дає ${w[0]}`+(inter?', але не щоразу':''),`“${c[z][2]}” ${c[z][0]} gives ${w[0]}`+(inter?', but not every time':'')],time:22+n*5}},
 draw(p){const l=R.last;return `<div class="show">${l?`<span class="e" ${R.done?'style="animation:none"':''}>${l.out[0]}</span><span>${R.c[l.i][0]} ${W(R.c[l.i][1],R.c[l.i][2])} → ${T(p.r)}: ${l.out[0]}</span>`:`<span>${U('pressany')}</span>`}</div><div class="g">${R.c.map((c,i)=>`<button class="c ${l&&l.i===i?'sel':''}" data-a="press" data-v="${i}" style="--i:${i}"><span class="e">${c[0]}</span><span>${W(c[1],c[2])}</span></button>`).join('')}</div>${R.c.length&&G.d>=2?`<p class="lab">${T(['Дехто бешкетує лише з другого разу.','Some misbehave only the second time.'])}</p>`:''}<div class="act"><button class="no" data-a="blame" ${l?'':'disabled'}>${U('thisbug')}</button><button class="ok" data-a="fine" ${R.cnt.every(Boolean)?'':'disabled'}>${U('fine')}</button></div>`}},

brk:{make(p,d){
  const n=d<2?3:d<5?4:5,i=mix(p.i).slice(0,n),ways=mix(WAYS).slice(0,n),a=rnd(n),b=rnd(n),wi=WAYS.indexOf(ways[b]);
  return {i,ways,a,b,si:null,sw:null,log:[],tries:n===3?5:n===4?6:8,word:ways[b][3],key:i[a][0]+wi,boom:p.x[wi]}},
 draw(p){const nm=x=>W(x[1],x[2]);return MACH(p.id,R.done&&R.win?'boom':R.anim||'',R.i[R.si??0][0])+`<div class="cols"><div><p class="lab">${U('what')}</p><div class="m">${R.i.map((x,k)=>`<button class="${R.si===k?'sel':''}" data-a="bi" data-v="${k}">${x[0]} ${nm(x)}</button>`).join('')}</div></div><div><p class="lab">${U('how')}</p><div class="m">${R.ways.map((x,k)=>`<button class="${R.sw===k?'sel':''}" data-a="bw" data-v="${k}">${x[0]} ${nm(x)}</button>`).join('')}</div></div></div><div class="act"><button class="go" data-a="try" ${R.si===null||R.sw===null?'disabled':''}>${U('tryit')}</button></div><p class="lab">${U('left')}: ${R.tries-R.log.length}</p><div class="log">${R.log.map(l=>`<div class="${l.w?'hot':''}">${R.i[l.a][0]} + ${R.ways[l.b][0]} ${l.w?'🤭 '+U('warm'):'😐 '+U('calmlog')}</div>`).reverse().join('')}</div>`}},

rep:{make(p,d){
  const n=Math.min(8,3+Math.floor(d*.7)),q=[];for(let i=0;i<n;i++)q.push(pick([0,1,2,3,4].filter(x=>x!==q[i-1])));
  const x=rnd(p.x.length);return {q,back:d>=3&&Math.random()<.35,pos:0,on:-1,phase:'show',again:1,word:'steps',key:q.join(''),boom:p.x[x]}},
 start(){R.phase='show';R.pos=0;let i=0;const sp=Math.max(330,720-G.d*45)*R.k;const f=()=>{if(R.done)return;if(i>=R.q.length){R.on=-1;R.phase='go';return stage()}R.on=R.q[i];stage();play('pad',R.q[i]);i++;later(()=>{R.on=-1;stage();later(f,170)},sp)};stage();later(f,900)},
 draw(p){return `<p style="text-align:center;font-size:20px;color:var(--sun)">${R.phase==='show'?U('watch'):U(R.back?'back':'yours')}</p><div class="dots">${R.q.map((_,i)=>`<i class="${R.phase==='go'&&i<R.pos?'y':''}"></i>`).join('')}</div><div class="ring"><div class="mid">${p.e}</div>${p.p.map((e,i)=>`<button class="c ${R.on===i?'on':''}" data-a="pad" data-v="${i}" ${R.phase==='go'?'':'disabled'} style="--i:${i};--x:${Math.sin(i*1.2566).toFixed(3)};--y:${(-Math.cos(i*1.2566)).toFixed(3)}"><span class="e">${e}</span></button>`).join('')}</div><div class="act"><button data-a="again" ${R.again&&R.phase==='go'&&!R.pos?'':'disabled'}>${U('again')}</button></div>`}}
};

/* ---------- зміна ---------- */
function shift(id){clear();G={id,mist:0,score:0,found:0,row:0,n:0,d:0,last:{},prev:null,best0:S.best,sh:CLOUD.start(),fin:0};shown=0;$('home').hidden=$('over').hidden=$('sheet').hidden=true;$('play').hidden=false;scrollTo(0,0);round()}
function round(){
 clear();$('sheet').hidden=true;
 G.d=Math.min(8,Math.floor(G.n/2));
 const p=G.id?PLACES.find(p=>p.id===G.id):pick(PLACES.filter(x=>x!==G.prev&&(!G.prev||x.how!==G.prev.how)));G.prev=p;
 let r,k=0;do r=M[p.how].make(p,G.d);while(r.key===G.last[p.id]&&k++<20);G.last[p.id]=r.key;
 const v=pick(VISITORS.filter(x=>!R||x!==R.v)),ev=G.n?pick(['','',p.how==='odd'?'dark':'',p.how==='odd'||p.how==='who'?'frost':'','fest',p.how==='odd'||p.how==='who'?'swap':'']):'';
 R=Object.assign(r,{p,v,ev,gold:!r.fine&&Math.random()<.09,swap:ev==='swap'&&G.d>=2,k:v[2]*(S.calm?1.7:1),fresh:true});
 if(ev==='swap'&&!R.swap)R.ev='';
 G.n++;FX.env(p.id);SND.music(p.g);stage();play('drop',(R.cells||R.c||[1,1,1]).length);if(G.n===1||!G.id)SND.hello(p.id);$('bar').style.visibility='hidden';$('bar').classList.remove('hot');
 $('who').className='who in';scrollTo({top:0,behavior:'instant'});
 const e=R.gold?'gold':R.ev,mine=R;
 const start=()=>{if(R===mine&&!R.done)begin()};
 if(once('how-'+p.how))pop(()=>howDef(p.how),start);
 else if(!S.quiet&&e&&once('ev-'+e))pop({m:'wow',ic:{dark:'🔦',frost:'🥶',fest:'🎉',swap:'🧳',gold:'✨'}[e],t:EVI[e].slice(0,2),x:EVI[e].slice(2)},start);
 else begin();
}
function begin(){
 const p=R.p;if(M[p.how].start)M[p.how].start();
 if(R.time&&!S.calm){R.time*=R.k*Math.max(.55,1-G.d*.05);R.t0=R.time;$('bar').style.visibility='visible';const b=$('bar').firstChild;b.style.width='100%';
  tick=setInterval(()=>{if(document.hidden||modalOpen)return;R.time-=.1;b.style.width=Math.max(0,R.time/R.t0*100)+'%';if(R.time<4&&Math.floor(R.time*2)!==Math.floor(R.time*2+.2))play('hot');$('bar').classList.toggle('hot',R.time<4);if(R.time<=0)end(false,R.fine?[`${UI.timeup[0]} ${UI.isfine[0]}`,`${UI.timeup[1]} ${UI.isfine[1]}`]:[`${UI.timeup[0]} ${R.why[0]}`,`${UI.timeup[1]} ${R.why[1]}`])},100)}
}
function stage(){
 const f=document.activeElement,fa=f&&f.dataset&&f.closest('#stage')?[f.dataset.a,f.dataset.v]:null,p=R.p;
 $('quit').textContent=U('quit');$('hearts').textContent='❤️'.repeat(3-G.mist)+'🖤'.repeat(G.mist);$('score').textContent='⭐ '+shown;$('streak').textContent=G.row>1?'🔥'+G.row:'';
 const wk=p.id+R.v[0]+R.ev+R.gold+S.lang+(R.done?R.win?'w':'l':'')+G.n;if($('who').dataset.k!==wk){$('who').dataset.k=wk;$('who').className='who';$('who').innerHTML=`<span class="f">${R.v[0]}</span><p><b>${p.e} ${T(p.n)}</b><br>${T(R.v[1])}</p>${BOT(R.done?R.win?'wow':'sad':'')}`;
  $('tags').innerHTML=[R.ev,R.gold?'gold':''].filter(Boolean).map(t=>`<span class="tag">${U(t)}</span>`).join('')}
 $('stage').className=[R.done?'done':R.ev,R.done&&!R.win?'lose':'',R.gold?'gold':'',R.fresh?'enter':''].join(' ');R.fresh=false;
 $('stage').innerHTML=`<p class="rule">${T(p.rule)}</p>`+M[p.how].draw(p);
 if(fa){const e=[...$('stage').querySelectorAll('[data-a]')].find(e=>e.dataset.a===fa[0]&&e.dataset.v===fa[1]);if(e&&!e.disabled)e.focus({preventScroll:true})}
}
window.onScene=(c,t,dt)=>{if(!R||!R.seq||R.at<0)return;const d=Math.min(2,devicePixelRatio||1),w=c.clientWidth,h=c.clientHeight;if(c.width!==Math.round(w*d)){c.width=Math.round(w*d);c.height=Math.round(h*d)}const x=c.getContext('2d');x.setTransform(d,0,0,d,0,0);x.clearRect(0,0,w,h);x.textBaseline='middle';const s=R.seq[Math.min(R.at,R.seq.length-1)];LIVE[R.p.id](x,w,h,t,s,performance.now()/1000-R.tAt,dt)};
function end(win,text,word){
 if(R.done)return;clear();R.done=true;R.win=win;R.text=text;R.note=null;
 const w=word||(win?R.word:null),id=R.p.id,rk=rankOf(S.xp);R.w=w;let big=null,small=null;
 CLOUD.push(G.sh,`${id}:${win?'w':''}${R.fine?'n':''}${R.gold?'g':''}${R.ev==='fest'?'f':''}${win?':'+w:''}`);
 if(win){G.row++;R.pts=(10+G.d*2+Math.min(20,G.row*2))*(R.gold?3:1)*(R.ev==='fest'?2:1);G.score+=R.pts;S.xp+=R.pts;R.say=pick(PRAISE);
  if(BIGROW[G.row])big={c:'win',m:'wow',ic:'🔥',t:BIGROW[G.row].slice(0,2),x:BIGROW[G.row].slice(2),b:PU.more};
  if(ROWS[G.row])small=ROWS[G.row];
  if(!R.fine){G.found++;const n=S.fix[id]=(S.fix[id]||0)+1,g=R.gold&&!S.gold[id];if(R.gold)S.gold[id]=1;
   if(n===1){if(stick()<=3)big={c:'win',m:'wow',ic:R.p.e+'🥉',t:PU.s1,x:PU.s1x,b:PU.nice};else small=[`${R.p.e}🥉 ${PU.s1[0]}`,`${R.p.e}🥉 ${PU.s1[1]}`]}
   if(n===5)big={c:'win',m:'wow',ic:R.p.e+'🥈',t:PU.s2,x:PU.s2x,b:PU.nice};
   if(g)big={c:'win',m:'wow',ic:R.p.e+'🥇',t:PU.s3,x:PU.s3x,b:PU.wow};
   if(n===3||n===4)small=small||[PU.toS[0]+(5-n),PU.toS[1]+(5-n)]}
  if(rankOf(S.xp)>rk){const q=RANKS[rankOf(S.xp)][1];big={c:'win',m:'wow',ic:'🏅',t:PU.rk,x:[`${PU.rkx[0]} ${q[0]}`,`${PU.rkx[1]} ${q[1]}`],b:PU.wow}}
  if(G.best0&&G.score>G.best0&&!G.rec)small=PU.recT;else if(G.best0&&G.score<G.best0&&G.best0-G.score<40)small=small||[PU.near[0]+(G.best0-G.score),PU.near[1]+(G.best0-G.score)];
  S.words[w]=1;if(R.p.how==='brk')play('boom');if(R.p.how==='stop')play('stop');play(R.fine?'fine':'win');play('coin');if(R.gold)play('gold')}
 else{G.row=0;G.mist++;R.say=pick(CHEER);if(G.mist===2){small=PU.last;setTimeout(()=>play('heart'),900)}play('lose');if(navigator.vibrate)try{navigator.vibrate(120)}catch(e){}}
 if(G.score>S.best){S.best=G.score;G.rec=true}
 // між завданнями щонайбільше одне велике вікно
 if(!big&&G.mist<3&&G.n%6===0){const n=(S.fact||0)%FACTS.length;S.fact=n+1;big={ic:'💡',t:FACTS[n].slice(0,2),x:FACTS[n].slice(2),b:PU.more}}
 R.big=S.quiet?null:big;save();stage();
 const st=$('stage'),hit=st.querySelector('.hit')||st.querySelector('.mach')||st.querySelector('.show')||st.querySelector('.mid')||st,xy=FX.mid(hit);
 if(win){FX.burst(...xy,R.gold?110:60);if(R.p.how==='brk')FX.smoke(...xy,22);FX.emo(...xy,R.p.e,7);FX.coins(xy,FX.mid($('score')),7);count()}
 else{FX.smoke(...xy);FX.emo(...FX.mid($('hearts')),'💔',4)}
 sheet();setTimeout(()=>{const s=$('sheet'),q=hit.isConnected&&hit.getBoundingClientRect();if(q&&!s.hidden&&q.bottom>innerHeight-s.offsetHeight-14)scrollBy({top:q.bottom-(innerHeight-s.offsetHeight-14),behavior:'smooth'})},600);const b=$('nx');b.disabled=true;setTimeout(()=>{if(b.isConnected){b.disabled=false;b.focus({preventScroll:true})}},1100);
 if(small)setTimeout(()=>toast(small,win?'wow':''),1250);
}
function count(){const a=shown,z=G.score,t0=performance.now()+650,g=G;const f=()=>{if(G!==g)return;const k=Math.max(0,Math.min(1,(performance.now()-t0)/500));shown=Math.round(a+(z-a)*k);$('score').textContent='⭐ '+shown;if(k<1)requestAnimationFrame(f);else{$('score').classList.remove('bump');void $('score').offsetWidth;$('score').classList.add('bump')}};f()}
function sheet(again){
 const s=$('sheet');s.className=(R.win?'':'bad')+(again?' again':'');s.hidden=true;void s.offsetWidth;s.hidden=false;
 s.innerHTML=`<div class="w"><div class="top">${BOT(R.win?'wow':'sad')}<div><h2>${U(R.win?'good':'bad')}</h2>${R.win?`<span class="pts">+${R.pts} ⭐</span>`:''}<div class="pr">${T(R.say)}</div></div></div><p>${T(R.text)}</p>${R.w?`<p class="word">${U('word')}: <b lang="en">${WORDS[R.w][0]}</b>, ${T(WORDS[R.w][1])}</p>`:''}<button id="nx" data-a="next">${U(G.mist>=3?'finish':'next')}</button></div>`;
}
function over(again){
 clear();$('play').hidden=$('sheet').hidden=true;$('over').hidden=false;scrollTo(0,0);FX.env('town');
 const l=G.rec||G.found>=10?2:G.found>=4?1:0,g=goal();
 $('over').innerHTML=`<div class="bx">${BOT(l?'wow':'')}<h2>${T(G.rec&&G.score?UI.rec:PU['o'+l])}</h2><div class="num">${G.score}</div><p>${U('points')} · ${U('found')}: ${G.found}</p><p style="margin-top:12px">${T(PU['o'+l+'x'])}</p><p style="margin-top:6px;color:var(--soft)">${T(g)}</p><div id="sv" class="inv"></div><button class="go" data-a="retry">${U('retry')}</button><button data-a="home">${U('town')}</button></div>`;
 if(!again)store(G);tail();
 SND.music('town');if(!again){if(G.rec&&G.score){FX.rain(160);play('rec')}else play('over')}
}
// підсумок: гостю — пропозиція зареєструватися, акаунту — чи збережено
function tail(){const e=$('sv');if(!e||!G)return;
 e.innerHTML=!ACC?(G.score?(C.askAge?`<button data-a="age">${T(CT.age)}</button>`:C.logged?'':`${T(CT.inv)} <a href="${esc(C.urls.register)}">${T(CT.reg)}</a>`):''):T(CT[G.sv||'saving'])+(G.sv==='saved'&&!S.nick?`<br><button data-a="rating">🏆 ${T(CT.nickgo)}</button>`:'')}
async function store(g){if(!ACC||g.fin)return;g.fin=1;const r=await CLOUD.finish(g.sh);g.sv=r.ok?'saved':r.status===401||r.status===403?'relog':r.status===422||r.status===400?'lost':'later';if(G===g||!G)adopt(r.state);if(G===g)tail();else if(!G&&!modalOpen)home()}
// іспит Junior (exam.js): результат зберігає сервер, він же видає грамоту
async function examDone(x){
 let d=null;
 if(ACC){const r=await CLOUD.examResult(x);adopt(r.state);if(!x.passed)return;
  d=r.ok?{t:CT.certt,x:CT.certx,html:`<a class="certl" href="bugville-junior.php" target="_blank" rel="noopener">📜 ${T(CT.cert)}</a>`,b:UI.close}:{t:CT.certg,x:r.status===401||r.status===403?CT.certr:r.status===422||r.status===400?CT.certf:CT.certl,b:UI.close}}
 else if(x.passed)d=C.askAge?{t:CT.certg,x:CT.certa,b:UI.close,html:`<button data-a="age">${T(CT.age)}</button>`}:C.logged?null:{t:CT.certg,x:CT.certgx,html:`<a class="certl" href="${esc(C.urls.register)}">${T(CT.reg)}</a><a class="certl two" href="${esc(C.urls.login)}">${T(CT.login)}</a>`,b:CT.later2};
 if(d)setTimeout(()=>{if(exOn&&!modalOpen)pop({c:'win',m:'wow',ic:'🎓',...d})},1600)}
const mute=()=>{S.aud=!S.aud;SND.set(S.aud,S.mus);save();chrome();if(S.aud)setTimeout(()=>play('win'),60)};
const A={
 snd:mute,
 tg(v){if(v==='snd')mute();if(v==='mus'){S.mus=!S.mus;SND.set(S.aud,S.mus)}if(v==='calm'){S.calm=!S.calm;if(S.calm&&R&&!R.done){clearInterval(tick);$('bar').style.visibility='hidden'}}if(v==='pops')S.quiet=!S.quiet;save();pop(settings,popCb);[...$('pop').querySelectorAll('[data-v]')].find(e=>e.dataset.v===v).focus()},
 set(){pop(settings)},help(){pop(()=>howDef(R?R.p.how:'odd'),y=>{if(!R&&!G&&y)helpNext(1)})},album(){pop(albumDef)},
 rating(){pop(()=>({t:CT.rating,ic:'🏆',b:UI.close,html:`<div id="rt">${board()}</div>`}));loadBoard(RP)},period(v){loadBoard(v)},
 exams(){exOn=true;SND.music(6);EXAM.open({lang:()=>S.lang,toggleLang:()=>A.lng(),langHtml,stickers:stick,state:S.exam,zone:KYIV,share:()=>A.share(),save(x){S.exam=exJoin(x,S.exam);save();CLOUD.examTrain(x.train)},onExit(){exOn=false;guard();home();$('exb').focus({preventScroll:true})},onResult:examDone});guard()},
 age(){pop({t:CT.aget,x:CT.agex(C.minAge),b:CT.agey(C.minAge),b2:CT.agen},async y=>{if(y===true&&(await CLOUD.api('confirm_age',{confirm:true})).ok)location.reload()})},
 async share(){const u=new URL(C.urls.share);u.searchParams.set('lang',S.lang);// на комп'ютері системне вікно часто не відкривається — там копіюємо посилання
  if(navigator.share&&matchMedia('(pointer:coarse)').matches){try{await navigator.share({title:document.title,url:u.href});return}catch(e){if(e.name==='AbortError')return}}
  try{await navigator.clipboard.writeText(u.href)}catch(e){const i=document.createElement('input');i.value=u.href;document.body.append(i);i.select();document.execCommand('copy');i.remove()}toast(CT.copied,'',true)},
 popok(){shut(true)},popno(){shut(false)},
 lng(){S.lang=S.lang==='uk'?'en':'uk';save();chrome();CLOUD.lang(S.lang);if(!$('over').hidden)over(1);else if(R){stage();if(R.done){sheet(1)}}else home()},
 jump(v){$('g'+v).scrollIntoView({behavior:'smooth'})},
 mix(){wipe(...last,()=>shift(null))},go(v){wipe(...last,()=>shift(v))},home,quit(){G.score?over():home()},retry(){shift(G.id)},
 next(){if(!R||!R.done)return;const f=()=>G.mist>=3?over():round(),b=R.big;R.big=null;$('sheet').hidden=true;b?pop(b,f):f()},
 fine(){R.fine?end(true,UI.isfine,'pass'):end(false,[`${UI.here[0]}: ${R.why[0]}`,`${UI.here[1]}: ${R.why[1]}`])},
 cell(v){const c=R.cells[v];c.bad?end(true,R.why):end(false,R.fine?UI.wasfine:[`${UI.here[0]}: ${R.why[0]}`,`${UI.here[1]}: ${R.why[1]}`])},
 stop(){if(R.at<0)return;R.seq[R.at]===R.b?end(true,R.why):end(false,R.fine?UI.wasfine:UI.early)},
 press(v){v=+v;R.cnt[v]++;const bad=v===R.z&&(!R.inter||R.cnt[v]%2===0);R.last={i:v,bad,out:bad?R.w:R.c[v]};play('fly');play('land',bad);const a=[...$('stage').querySelectorAll('[data-a=press]')][v];FX.fly(FX.mid(a),FX.mid($('stage').querySelector('.show')),R.last.out[0],42,.26);stage()},
 blame(){R.last.bad?end(true,R.why):end(false,R.fine?UI.wasfine:[`${UI.here[0]}: ${R.why[0]}`,`${UI.here[1]}: ${R.why[1]}`])},
 bi(v){R.anim='';const q=[...$('stage').querySelectorAll('[data-a=bi]')][v];FX.fly(FX.mid(q),FX.mid($('stage').querySelector('.mach')),R.i[v][0],34,.3);R.si=+v;stage()},bw(v){R.anim='';R.sw=+v;stage()},
 try(){const a=R.si,b=R.sw;if(a===null||b===null)return;const mc=FX.mid($('stage').querySelector('.mach'));if(a===R.a&&b===R.b)return end(true,R.boom);
  if(R.log.some(l=>l.a===a&&l.b===b))return;R.log.push({a,b,w:a===R.a||b===R.b});R.anim=a===R.a||b===R.b?'hic':'nop';if(R.anim==='hic')FX.emo(...mc,'🫧',8);else FX.smoke(...mc,3);play(a===R.a||b===R.b?'hic':'nop');
  if(R.log.length>=R.tries){const i=R.i[R.a],w=R.ways[R.b];return end(false,[`${UI.pair[0]}: ${i[0]} ${i[1]} + ${w[0]} ${w[1]}`,`${UI.pair[1]}: ${i[0]} ${i[2]} + ${w[0]} ${w[2]}`])}stage()},
 pad(v){if(R.phase!=='go')return;const q=R.back?[...R.q].reverse():R.q;if(q[R.pos]!==+v){const s=q.map(i=>R.p.p[i]).join(' ');return end(false,[`${UI.seq[0]}: ${s}`,`${UI.seq[1]}: ${s}`])}
  play('pad',+v);R.pos++;R.pos===q.length?end(true,R.boom):stage()},
 again(){R.again=0;clear();M.rep.start()}
};
const HK=Object.keys(HOW);
function helpNext(i){if(i<HK.length)pop(()=>({...howDef(HK[i]),b:i<HK.length-1?PU.more:PU.got}),y=>helpNext(i+1))}
let last=[innerWidth/2,innerHeight/2];
document.addEventListener('pointerdown',e=>{last=[e.clientX,e.clientY];FX.tap(...last);if(e.target.closest('button,.bl'))play('tap')});
document.addEventListener('keydown',e=>{if(e.key==='Escape'&&modalOpen)shut(false)});
document.addEventListener('click',e=>{const b=e.target.closest('[data-a]');if(!b||b.disabled)return;if(R&&R.done&&b.closest('#stage'))return;A[b.dataset.a](b.dataset.v)});
SND.set(S.aud,S.mus);if(ACC)CLOUD.seed(S);chrome();home();
if(once('hi'))pop({m:'wow',t:PU.hi,x:PU.hix,b:PU.hib,b2:PU.look},y=>{if(y)shift('zoo')});
else if(S.xp&&!S.quiet)setTimeout(()=>{if(!G){const g=goal();toast([PU.back[0]+' '+g[0],PU.back[1]+' '+g[1]],'wow')}},900);
document.addEventListener('visibilitychange',()=>{if(document.hidden&&ACC){if(G&&!G.fin)CLOUD.checkpoint(G.sh);CLOUD.pushPrefs(true)}});
// після входу: незбережені зміни з черги і — один раз — прогрес гостя з цього браузера
if(ACC)(async()=>{let st=await CLOUD.flush(),got=0;const fx=await CLOUD.flushExam();if(fx.state)st=fx.state;
 const gx=guest.exam;if(gx&&!guest.exno&&(gx.tries||Object.keys(gx.train||{}).length)){const r=await CLOUD.api('exam_merge',{exam:gx});
  if(r.ok){st=r.state;delete guest.exam}else if(r.status===422)guest.exno=1;
  if(r.ok||r.status===422)try{localStorage.setItem(KEY,JSON.stringify(guest))}catch(e){}}
 if(guest.gid===undefined&&(guest.xp||guest.seen))guest.gid=Array.from(crypto.getRandomValues(new Uint8Array(16)),x=>x.toString(16).padStart(2,'0')).join('');
 if(guest.gid&&!guest.no&&(guest.xp>0||Object.keys(guest.seen||{}).length)){
  try{localStorage.setItem(KEY,JSON.stringify(guest))}catch(e){}
  const {gid,xp=0,best=0,fix={},gold={},words={},seen={},aud,mus,calm,quiet,fact}=guest,r=await CLOUD.api('import',{guest:{gid,xp,best,fix,gold,words,seen,aud,mus,calm,quiet,fact}});
  if(r.ok){got=r.xp;st=r.state;Object.assign(S,st.prefs);CLOUD.seed(S);SND.set(S.aud,S.mus);chrome();try{localStorage.setItem(KEY,JSON.stringify({lang:S.lang,aud,mus,calm,quiet,...(guest.exam?{exam:guest.exam,exno:guest.exno}:{})}))}catch(e){}}
  else if(r.status===422){guest.no=1;try{localStorage.setItem(KEY,JSON.stringify(guest))}catch(e){}}}
 if(!st)return;
 if(G){exJoin(S.exam,st.exam);S.xp=st.xp+(G.fin?0:G.score);S.best=Math.max(S.best,st.best);for(const k of ['gold','words'])S[k]={...st[k],...S[k]};for(const k in st.fix)S.fix[k]=Math.max(S.fix[k]||0,st.fix[k])}else{adopt(st);home()}
 if(got)toast(CT.moved(got),'wow',true)})();
// повернення кнопкою «Назад» зі збереженої копії сторінки: мову могли змінити на іншій сторінці
// спільний перемикач мови сайту (app/lang-switch.php): тексти гри міняємо на місці, без перезавантаження
const langHtml=()=>{const e=document.querySelector('header .site-lang').cloneNode(true),p=e.querySelector('.site-lang__panel');e.querySelector('details').removeAttribute('open');p.id+='-x';e.querySelector('summary').setAttribute('aria-controls',p.id);return e.outerHTML};
addEventListener('click',e=>{const a=e.target.closest&&e.target.closest('a[data-set-lang]');if(!a||e.button||e.ctrlKey||e.metaKey||e.shiftKey||e.altKey)return;
 e.preventDefault();e.stopPropagation();const l=a.dataset.setLang;a.closest('details').removeAttribute('open');
 if(l!==S.lang)exOn?EXAM.click('lang'):A.lng();
 const t=document.querySelector((exOn?'#exam':'header')+' .site-lang__toggle');if(t){t.setAttribute('aria-expanded','false');t.focus({preventScroll:true})}},true);
addEventListener('pageshow',e=>{const l=CLOUD.cookieLang();if(e.persisted&&l&&l!==S.lang)A.lng()});
window.__bv={S,shift,get R(){return R},get G(){return G},M,A};
}
