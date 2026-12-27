// Зв'язок гри з сайтом: акаунт, збереження, рейтинг. Дані сторінки — window.BV_PLACES (public/bugville.php).
// Гість: усе лишається в localStorage (KEY у game.js). Акаунт: журнал зміни йде на сервер, бали рахує сервер.
const CT={
rating:["Рейтинг","Leaderboard"],share:["Поділитися","Share"],login:["Увійти","Sign in"],acc:["Кабінет","My account"],exams:["Іспити","Exams"],
priv:["Конфіденційність","Privacy"],hub:["На головну AI LAB HUB","AI LAB HUB home page"],classic:["Стара версія гри","Classic version"],parents:["Для батьків і вчителів","For parents and teachers"],
copied:["Посилання скопійовано","Link copied"],footAcc:["Прогрес зберігається у твоєму акаунті.","Your progress is saved in your account."],
inv:["Хочеш зберегти бали й потрапити в рейтинг?","Want to keep your points and join the leaderboard?"],reg:["Зареєструватися","Sign up"],
age:["Зберігати прогрес в акаунті","Save progress to my account"],aget:["Зберігати прогрес?","Save your progress?"],
agex:n=>[`Прогрес зберігається в акаунті, якщо тобі вже виповнилося ${n} років.`,`Progress is saved to your account if you are ${n} or older.`],
agey:n=>[`Так, мені вже є ${n}`,`Yes, I am ${n} or older`],agen:["Ні, грати так","No, just play"],
saving:["Зберігаю…","Saving…"],saved:["Збережено у твоєму акаунті ✓","Saved to your account ✓"],later:["Немає зв'язку. Збережу бали, коли він з'явиться.","No connection. I'll save the points when it is back."],
lost:["Цю зміну не вдалося зберегти.","This shift could not be saved."],relog:["Увійди знову, щоб зберегти бали.","Sign in again to save your points."],
moved:n=>[`Прогрес додано до акаунта: +${n} XP`,`Progress added to your account: +${n} XP`],
oldr:o=>[`🏅 Зі старої гри: ${o.xp} XP, звання «${o.rank[0]}»`,`🏅 From the classic game: ${o.xp} XP, rank “${o.rank[1]}”`],
week:["Тиждень","Week"],month:["Місяць","Month"],all:["Увесь час","All time"],
rtx:["Рахується кожна завершена зміна. Таблиця оновлюється щодня після півночі.","Every finished shift counts. The table is updated daily after midnight, Kyiv time."],
load:["Завантажую…","Loading…"],fail:["Не вдалося завантажити рейтинг. Спробуй трохи пізніше.","The leaderboard did not load. Please try again a little later."],empty:["Поки що порожньо. Будь серед перших!","Nobody here yet. Be among the first!"],
you:["Ти","You"],upd:["Оновлено","Updated"],guest:["Зареєструйся, щоб потрапити в рейтинг.","Sign up to join the leaderboard."],
soon:["Ти з'явишся тут після завершеної зміни й наступного оновлення.","You'll appear here after a finished shift and the next update."],paused:["Твій рядок зараз не показується.","Your row is not shown right now."],
nick:["Твій псевдонім для рейтингу","Your leaderboard nickname"],nickh:["Не вказуй справжнє ім'я, пошту чи телефон. 3–20 символів.","Don't use your real name, email or phone. 3–20 characters."],nicks:["Зберегти","Save"],nickn:["Це не моє справжнє ім'я","This is not my real name"],
nickgo:["Обери псевдонім, щоб потрапити в рейтинг","Choose a nickname to join the leaderboard"],more:["Налаштування рейтингу","Leaderboard settings"],
exc:["Іспит Junior","Junior exam"],exn:["Десять завдань із реальної роботи тестувальника","Ten tasks from the real work of a tester"],exy:["Складено! Можна покращити результат","Passed! You can improve your score"],
cert:["Моя грамота","My certificate"],certt:["Твоя грамота готова!","Your certificate is ready!"],certx:["Її можна відкрити й надрукувати. Це відзнака навчальної гри, а не офіційна сертифікація.","You can open and print it. It is an award of a learning game, not an official certification."],
certg:["Іспит складено!","You passed the exam!"],certgx:["Зареєструйся або увійди, і результат збережеться, а грамота буде з твоїм псевдонімом.","Sign up or sign in to save the result and get a certificate with your nickname."],
certa:["Щоб отримати грамоту, увімкни збереження прогресу в акаунті.","Turn on saving to your account to get the certificate."],certl:["Немає зв'язку. Результат збережеться, коли він з'явиться, і грамота чекатиме на головному екрані гри.","No connection. The result will be saved when it is back, and the certificate will be on the main screen of the game."],
certr:["Увійди знову, щоб зберегти результат і отримати грамоту.","Sign in again to save the result and get the certificate."],certf:["Результат не вдалося зберегти, тому грамоти поки немає. Спробуй скласти іспит ще раз.","The result could not be saved, so there is no certificate yet. Please try the exam again."],later2:["Пізніше","Later"]};
const CLOUD=(()=>{
 const C=window.BV_PLACES||{},acc=!!C.saving,Q='bugville-places-q-'+(C.key||'');
 const read=()=>{try{return JSON.parse(localStorage.getItem(Q)||'{}')||{}}catch(e){return {}}};
 const write=q=>{try{Object.keys(q).length?localStorage.setItem(Q,JSON.stringify(q)):localStorage.removeItem(Q)}catch(e){}};
 const queue=(t,v)=>{const q=read();v?q[t]=v:delete q[t];write(q)};
 async function api(action,data={},keepalive=false){
  try{const r=await fetch(C.api,{method:'POST',credentials:'same-origin',keepalive,headers:{'Content-Type':'application/json','X-CSRF-Token':C.csrf},body:JSON.stringify({action,lang:document.documentElement.lang,...data})});
   const j=await r.json();j.status=r.status;return j}catch(e){return {ok:false,error:'network',status:0}}}
 // зміна: сервер видає токен на початку й сам засікає час
 const token=sh=>{if(!sh.token&&!sh.wait)sh.wait=api('shift_start').then(r=>{sh.wait=null;if(r.ok)sh.token=r.token});return sh.wait||Promise.resolve()};
 const start=()=>{if(!acc)return null;const sh={token:null,log:[],wait:null};token(sh);return sh};
 const keep=(sh,done)=>{if(sh.token)queue(sh.token,{log:sh.log,done})};
 // відповідь остаточна (збережено чи відхилено) — прибираємо з черги; збій зв'язку чи входу — лишаємо до наступного разу
 async function send(t,log,done,ka){let r=await api('shift_save',{token:t,log,done},ka);
  while(done&&r.wait>0&&r.wait<=600){await new Promise(f=>setTimeout(f,r.wait*1000+300));r=await api('shift_save',{token:t,log,done})}   // сервер почав лік пізніше за гру
  if(r.ok||r.status===422||r.status===400){const q=read()[t];if(q&&q.log.length<=log.length&&(done||!q.done))queue(t)}return r}
 function push(sh,entry){if(!sh)return;sh.log.push(entry);if(!sh.token)token(sh);keep(sh,false);if(sh.token&&sh.log.length%10===0)send(sh.token,[...sh.log],false)}
 async function finish(sh){if(!sh.token)await token(sh);if(!sh.token)return {ok:false,error:'no_token',status:422};   // зміну не розпочато на сервері — зарахувати її він не зможе
  keep(sh,true);return send(sh.token,sh.log,true)}
 const checkpoint=sh=>{if(sh&&sh.token&&sh.log.length)send(sh.token,[...sh.log],false,true)};
 async function flush(){let st=null;for(const [t,v] of Object.entries(read())){const r=await send(t,v.log,v.done);if(r.state)st=r.state;if(!r.ok&&r.status!==422&&r.status!==400)break}return st}
 // іспит: тренування й результати чекають у браузері, доки сервер їх не прийме; ключ результату не дає зарахувати спробу двічі
 const XQ='bugville-places-x-'+(C.key||''),known={...(C.state&&C.state.exam&&C.state.exam.train)};
 const readX=()=>{let q={};try{q=JSON.parse(localStorage.getItem(XQ)||'{}')||{}}catch(e){}return {train:q.train||{},res:q.res||[]}};
 const writeX=q=>{try{q.res.length||Object.keys(q.train).length?localStorage.setItem(XQ,JSON.stringify(q)):localStorage.removeItem(XQ)}catch(e){}};
 const final=r=>r.ok||r.status===422||r.status===400;
 let chain=Promise.resolve();
 async function sendX(mem){let out={ok:true};const q=readX();if(mem&&!q.res.some(x=>x.key===mem.key))q.res.push(mem);   // сховище браузера вимкнено
  if(Object.keys(q.train).length){const r=await api('exam_train',{train:q.train});if(!final(r))return r;Object.assign(known,q.train);const n=readX();for(const k in q.train)delete n.train[k];writeX(n);if(r.state)out.state=r.state}
  for(const x of q.res){const r=await api('exam_result',x);if(!final(r))return {...r,state:out.state};const n=readX();n.res=n.res.filter(y=>y.key!==x.key);writeX(n);out={ok:r.ok,status:r.status,state:r.state||out.state}}
  return out}
 const flushExam=mem=>{const p=chain.then(()=>sendX(mem));chain=p.catch(()=>{});return p};
 function examTrain(train){if(!acc)return;const q=readX();let n=0;for(const k in train)if(!known[k]&&!q.train[k]){q.train[k]=1;n++}if(n){writeX(q);flushExam()}}
 function examResult(x){const e={...x,key:Array.from(crypto.getRandomValues(new Uint8Array(16)),b=>b.toString(16).padStart(2,'0')).join('')},q=readX();q.res.push(e);writeX(q);return flushExam(e)}
 if(acc)addEventListener('online',()=>{flush();flushExam()});
 let sent='',timer=0,last=null;
 const pick=S=>({prefs:{aud:S.aud,mus:S.mus,calm:S.calm,quiet:S.quiet,fact:S.fact||0},seen:S.seen});
 const pushPrefs=ka=>{clearTimeout(timer);timer=0;if(!last)return;const d=pick(last),j=JSON.stringify(d);if(j===sent)return;sent=j;api('prefs',d,ka).then(r=>{if(!r.ok)sent=''})};
 const prefs=S=>{last=S;if(!timer)timer=setTimeout(()=>pushPrefs(false),1200)};
 // мова — та сама, що на всьому сайті: кукі alh_lang ставимо одразу (сервер — у lang_cookie_write), профіль оновлює запит.
 // В адресі ?lang= не лишаємо: інакше «Назад» чи оновлення сторінки знову вмикали б стару мову на всьому сайті.
 const cookieLang=()=>(document.cookie.match(/(?:^|;\s*)alh_lang=(uk|en)(?:;|$)/)||[])[1]||'';
 const cleanUrl=()=>{const u=new URL(location.href);if(u.searchParams.has('lang')){u.searchParams.delete('lang');history.replaceState(history.state,'',u.pathname+u.search+u.hash)}};
 cleanUrl();
 let want='',busyL=false;
 async function saveLang(){if(busyL)return;busyL=true;let l;   // запити по черзі: останній вибір завжди останній
  do{l=want;try{await fetch(location.pathname+'?lang='+l,{credentials:'same-origin',cache:'no-store',keepalive:true,headers:{'X-Alh-Lang-Only':'1'}})}catch(e){}}while(l!==want);
  busyL=false;setLang(l)}
 const setLang=l=>{document.cookie='alh_lang='+l+';path=/;max-age=31536000;samesite=lax'+(location.protocol==='https:'?';secure':'')};
 function lang(l){want=l;setLang(l);cleanUrl();if(C.titles)document.title=C.titles[l];saveLang()}
 return {C,acc,api,start,push,finish,checkpoint,flush,flushExam,examTrain,examResult,prefs,pushPrefs,lang,cookieLang,seed(S){sent=JSON.stringify(pick(S))}};
})();
