// Усі звуки синтезуються в браузері: жодних файлів і чужих записів
const SND=(()=>{
 let ac,out,fxG,muG,on=true,mus=true,want='town',timer=0,next=0,step=0,noiseB;
 const mk=()=>{if(ac)return;const A=window.AudioContext||window.webkitAudioContext;if(!A)return;ac=new A();out=ac.createDynamicsCompressor();out.connect(ac.destination);
  fxG=ac.createGain();fxG.gain.value=.75;fxG.connect(out);muG=ac.createGain();muG.gain.value=.2;muG.connect(out);
  const d=ac.createDelay(1),g=ac.createGain(),s=ac.createGain();d.delayTime.value=.21;g.gain.value=.28;s.gain.value=.24;fxG.connect(s);muG.connect(s);s.connect(d);d.connect(g).connect(d);d.connect(out);
  noiseB=ac.createBuffer(1,ac.sampleRate,ac.sampleRate);const b=noiseB.getChannelData(0);for(let i=0;i<b.length;i++)b[i]=Math.random()*2-1};
 // нота: частота, початок, тривалість, форма, гучність, куди ковзає
 const n=(f,t=0,L=.18,ty='triangle',v=.3,to=0,bus=fxG,abs=0)=>{const s=abs||ac.currentTime+t,o=ac.createOscillator(),g=ac.createGain();o.type=ty;o.frequency.setValueAtTime(f,s);if(to)o.frequency.exponentialRampToValueAtTime(to,s+L);g.gain.setValueAtTime(.0001,s);g.gain.exponentialRampToValueAtTime(v,s+.012);g.gain.exponentialRampToValueAtTime(.0001,s+L);o.connect(g).connect(bus);o.start(s);o.stop(s+L+.03)};
 const z=(t=0,L=.2,f=1200,v=.3,to=0,q=1,ty='bandpass',bus=fxG,abs=0)=>{const s=abs||ac.currentTime+t,o=ac.createBufferSource(),b=ac.createBiquadFilter(),g=ac.createGain();o.buffer=noiseB;o.loop=true;b.type=ty;b.Q.value=q;b.frequency.setValueAtTime(f,s);if(to)b.frequency.exponentialRampToValueAtTime(to,s+L);g.gain.setValueAtTime(v,s);g.gain.exponentialRampToValueAtTime(.0001,s+L);o.connect(b).connect(g).connect(bus);o.start(s,Math.random()*.5);o.stop(s+L+.03)};
 const seq=(a,d,L,ty,v)=>a.forEach((f,i)=>n(f,i*d,L,ty,v)),pk=a=>a[Math.floor(Math.random()*a.length)],PENT=[392,440,523,587,659];
 const F={
 tap(){n(620,0,.07,'sine',.25,900)},drop(k=4){for(let i=0;i<k;i++)n(300+i*45,.12+i*.06,.1,'sine',.16,520+i*60)},
 whoosh(){z(0,.45,300,.35,3200,.8)},open(){n(330,0,.16,'sine',.3,700);n(880,.1,.2,'triangle',.14)},shut(){n(600,0,.12,'sine',.22,300)},toast(){n(740,0,.09,'sine',.2);n(990,.09,.16,'sine',.2)},
 win(){const m=pk([[523,659,784,1047],[587,740,880,1175],[494,659,831,988],[523,784,659,1047]]);seq(m,.085,.26,'triangle',.3);seq(m.map(x=>x*2),.085,.2,'sine',.1);z(.3,.5,7000,.08,9000)},
 fine(){seq([659,784,988],.12,.3,'sine',.28)},
 lose(){[311,294,277,247].forEach((f,i)=>n(f,i*.2,i===3?.7:.2,'sawtooth',.13,i===3?205:f*.97));z(0,.12,240,.4)},
 coin(i=0){for(let k=0;k<7;k++){n(1319,.5+k*.07,.06,'square',.045);n(1760,.53+k*.07,.12,'square',.045)}},
 fan(){seq([523,523,523,698,880,1047],.12,.3,'sawtooth',.1);seq([262,262,262,349,440,523],.12,.4,'triangle',.24);z(.6,1,6000,.12,9000)},
 rec(){this.fan();seq([1047,1319,1568,2093],.1,.5,'sine',.13)},
 stop(){z(0,.16,180,.7,90,1,'lowpass');n(190,0,.3,'square',.16,80)},
 fly(){n(400,0,.24,'sine',.2,1100)},land(b){n(b?180:660,.24,.2,b?'square':'triangle',b?.09:.2,b?130:660)},
 hic(){n(260,0,.1,'sine',.4,900);n(700,.13,.09,'sine',.3,300)},nop(){n(210,0,.13,'triangle',.3,160);z(0,.06,500,.2)},
 boom(){z(0,.9,900,.9,60,.7,'lowpass');n(130,0,.6,'sawtooth',.25,35);n(300,.35,.5,'square',.08,1500);n(1300,.85,.25,'sine',.14,400)},
 pad(i){n(PENT[i]||440,0,.42,'triangle',.36);n((PENT[i]||440)*2,0,.3,'sine',.12)},hot(){n(980,0,.05,'square',.06)},
 gold(){seq([1568,1976,2349,3136],.07,.4,'sine',.12)},heart(){n(70,0,.16,'sine',.6);n(62,.24,.2,'sine',.5)},over(){seq([523,440,349,392,523],.17,.4,'triangle',.24)}};
 // голос місця, коли щось відбувається у «СТОП»
 const V={light(){n(880,0,.07,'square',.06);n(880,.18,.07,'square',.06)},wheel(){for(let i=0;i<5;i++)z(i*.1,.03,2400,.18)},metro(){z(0,.7,300,.3,1400);seq([659,523,784],.16,.4,'sine',.2)},sub(){n(1050,0,1,'sine',.18,1010)},feed(){for(let i=0;i<10;i++)z(i*.05,.04,2000+Math.random()*2600,.2,0,3)},vac(){n(120,0,.6,'sawtooth',.07,165);z(0,.6,900,.09)},kara(){seq([0,1,2].map(()=>pk(PENT)),.14,.25,'triangle',.24)}};
 // коротка фраза, коли заходиш у місце
 const HI={zoo(){n(150,0,.6,'sawtooth',.18,85);z(0,.6,380,.25,160)},vet(){n(900,0,.1,'square',.07,480);n(820,.18,.12,'square',.07,440)},aqua(){for(let i=0;i<5;i++)n(300+Math.random()*300,i*.09,.09,'sine',.25,900)},cine(){for(let i=0;i<9;i++)z(i*.05+Math.random()*.03,.03,3000,.3)},cake(){seq([784,988,1175],.1,.3,'sine',.2)},wthr(){z(0,1.1,500,.2,1500,3)},foto(){z(0,.05,4000,.4);z(.1,.06,2500,.4)},home(){n(659,0,.35,'sine',.28);n(523,.22,.5,'sine',.28)},space(){n(200,0,.9,'sine',.2,1400)},pizza(){seq([392,523,494,523],.12,.2,'triangle',.24)},air(){seq([523,659,784],.2,.6,'sine',.22)},chat(){n(880,0,.08,'sine',.3);n(1175,.1,.16,'sine',.3)},wash(){z(0,.8,400,.2,900,2)},fridge(){n(98,0,.8,'sawtooth',.09)},tir(){n(1568,0,.7,'triangle',.24)},chef(){z(0,.7,5000,.16)},shop(){n(1319,0,.1,'square',.07);n(1760,.1,.3,'square',.07)},alarm(){for(let i=0;i<8;i++)n(i%2?1400:1100,i*.06,.05,'square',.07)},circ(){seq([392,415,440,466,494,523],.08,.12,'square',.07)},pir(){z(0,1.1,300,.3,900)},time(){n(1200,0,.9,'sine',.2,90)},cast(){n(420,0,1.1,'sine',.2,640);n(424,.1,1.1,'sine',.2,330)},navi(){n(523,0,.14,'sine',.26);n(784,.16,.24,'sine',.26)}};
 // тло: темп, основа, лад, послідовність акордів
 const MU={town:[92,220,[0,3,5,7,10],[0,-4,3,-2]],0:[100,262,[0,2,4,7,9],[0,-3,5,-5]],1:[104,247,[0,2,4,7,9],[0,5,-3,2]],2:[126,262,[0,4,7,9,12],[0,5,7,0]],3:[84,196,[0,3,5,7,10],[0,-2,-4,-5]],4:[112,294,[0,2,4,7,9],[0,-5,-3,2]],5:[106,220,[0,3,5,7,10],[0,3,-2,-4]],6:[118,262,[0,2,5,7,9],[0,5,-3,-5]]};
 function sched(){if(!on||!mus||document.hidden||!ac)return;const [bpm,root,sc,ch]=MU[want]||MU.town,d=30/bpm;if(next<ac.currentTime)next=ac.currentTime+.05;
  while(next<ac.currentTime+.35){const bar=Math.floor(step/8)%4,k=step%8,r=root*2**(ch[bar]/12),q=x=>r*2**(x/12);
   if(k===0){n(q(-12),0,d*7,'triangle',.5,0,muG,next);[0,sc[2]===5?7:sc[2],7].forEach(x=>n(q(x),0,d*7.5,'sine',.16,0,muG,next))}
   if(k===4)n(q(-5),0,d*3,'triangle',.4,0,muG,next);if(k%2===0)z(0,.04,7000,.13,0,1,'highpass',muG,next);if(k===2||k===6)z(0,.09,1700,.16,0,1,'bandpass',muG,next);
   if(Math.random()<(k%2?.35:.65))n(q(12+pk(sc)),0,d*1.8,'triangle',.22,0,muG,next);next+=d;step++}}
 const play=(k,...a)=>{if(!on||!ac||document.hidden)return;try{(F[k]||V[k]).apply(F,a)}catch(e){}};
 // браузер дозволяє звук лише після першого дотику
 const wake=()=>{if(!on)return;try{mk();if(ac&&ac.state!=='running')ac.resume();if(!timer)timer=setInterval(sched,110)}catch(e){}};
 addEventListener('pointerdown',wake,true);addEventListener('touchend',wake,true);addEventListener('click',wake,true);addEventListener('keydown',wake,true);
 document.addEventListener('visibilitychange',()=>{if(ac)document.hidden?ac.suspend():on&&ac.resume()});
 return {play,F,V,HI,music(g){want=g},hello(id){if(on&&ac&&HI[id])try{HI[id]()}catch(e){}},voice(id){if(on&&ac&&V[id])try{V[id]()}catch(e){}},
  set(a,m){on=a;mus=m;if(ac){fxG.gain.value=a?.75:0;muG.gain.setTargetAtTime(a&&m?.2:0,ac.currentTime,.15)}if(a)wake()},get state(){return ac?ac.state:'none'},get step(){return step}};
})();
