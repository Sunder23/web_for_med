(function(){
function start(){
const services=[["Вініри",[3,2,3,1,0,0,0,1,1]],["Гігієна зубів",[2,3,0,1,3,0,0,1,0]],["Імплантація",[3,2,2,2,0,0,0,1,1]],["Гострий зубний біль",[3,3,0,0,0,1,0,0,0]],["Програма ЕКЗ",[0,1,0,1,0,0,0,2,0]],["Консультація репродуктолога",[0,2,0,3,0,1,0,0,0]],["Невідкладний виїзд",[0,3,0,2,0,1,0,0,0]],["Планове лікування залежності",[0,2,0,3,0,1,0,0,0]],["Приватний масаж",[1,3,0,0,2,1,3,0,0]],["Масажна студія",[1,3,2,0,2,0,0,1,1]],["Прийом сімейного лікаря",[1,3,0,0,0,3,1,0,0]],["Ортопедія",[3,2,0,3,0,1,0,0,1]],["Реабілітація",[2,2,2,2,0,1,0,0,1]],["Естетична процедура",[2,2,3,1,2,0,0,2,1]],["Діагностичне дослідження",[3,3,0,1,0,1,0,1,0]],["Приватна швидка",[3,3,0,0,0,1,0,0,0]],["Подологія",[1,3,2,1,1,0,1,0,0]],["Кілька напрямів",[2,3,0,3,0,1,0,0,1]],["Підбір нагадувань",[0,0,0,0,0,0,0,0,0]],["Інша послуга",[0,1,0,0,0,0,0,0,0]],["Перевірка зору",[2,3,0,1,1,0,0,0,0]],["Первинна консультація",[3,3,0,2,0,1,0,0,0]],["ОКТ сітківки",[3,2,0,1,0,1,0,0,0]],["Лазерна корекція зору",[3,1,2,3,0,0,0,0,1]],["Операція з приводу катаракти",[3,2,0,3,0,1,0,0,0]],["Глаукома · первинний прийом",[3,2,0,3,0,1,0,0,0]],["Невідкладна офтальмологічна допомога",[3,3,0,0,0,0,0,0,0]],["Дитяча офтальмологія · консультація",[2,3,0,2,0,1,0,0,0]]];
const groups=[["Офтальмологія",[20,21,22,23,24,25,26,27]],["Стоматологія",[0,1,2,3]],["Репродуктивна медицина",[4,5]],["Лікування залежностей",[6,7]],["Масаж",[8,9]],["Сімейна медицина",[10]],["Ортопедія та реабілітація",[11,12]],["Естетична медицина",[13]],["Діагностика",[14]],["Приватна швидка",[15]],["Подологія",[16]],["Кілька напрямів",[17]],["Інший напрям",[19]]];
const channels=['Google Ads · пошук','Google Карти','Реклама у соцмережах','SEO','Купонні сервіси','Медичні агрегатори','Дошки оголошень','Розсилка','Performance Max'];
const root=document.getElementById('wm'),panel=root.querySelector('#wm-panel');
const answers={};
const slot=root.querySelector('#wm-mail'),box=document.querySelector('.wm-fields')?.closest('.wpcf7'),form=box?.querySelector('form');
if(box)slot.append(box);
box?.addEventListener('wpcf7mailsent',()=>{box.hidden=true;slot.querySelector('h3').textContent='Рекомендації надіслано. Перевірте пошту.';slot.querySelector('p').hidden=true});
function service(a){return groups[a.direction][1][a.service]}
function shareURL(){const url=new URL(location.href);url.search='';url.hash='wm=1.'+steps().map(([key])=>answers[key]).join('.');return url.href}
function restore(){
 const hash=location.hash;
 if(!/^#wm=1(?:\.\d{1,2}){1,20}$/.test(hash))return 0;
 const values=hash.slice(6).split('.').map(Number);
 for(let i=0;i<values.length;i++){
  const step=steps()[i];
  if(!step||values[i]>=step[2].length){for(const k in answers)delete answers[k];return 0}
  answers[step[0]]=values[i]
 }
 if(values.length===steps().length)return values.length;
 for(const k in answers)delete answers[k];
 return 0
}
function clearLink(){if(location.hash.startsWith('#wm='))history.replaceState(null,'',location.pathname+location.search)}

function rank(a){
 if(a.goal===2)return [a.base===0?'Нагадування про повторний візит':'Збір згод на нагадування'];
 const scores=services[service(a)][1].slice();
 if(a.site!==0){scores[0]=0;scores[3]=0}
 if(a.speed===0||a.resource!==0||a.format===0)scores[3]=0;
 if(a.goal===1)scores[3]=Math.min(1,scores[3]);
 if(a.geo>=2)scores[1]=Math.min(1,scores[1]);
 if(a.ads!==0||a.direction===2||a.direction===3)scores[0]=0;
 if(a.list!==0)scores[7]=0;
 scores[5]=Math.min(scores[5],service(a)===10&&a.directory===0?3:1);
 if(a.social!==0)scores[2]=0;
 if(a.coupon!==0)scores[4]=0;
 if(a.pmax!==0||a.ads!==0||a.site!==0||a.direction===2||a.direction===3)scores[8]=0;
 return channels.map((name,i)=>({name,score:scores[i]})).filter(x=>x.score>0).sort((a,b)=>b.score-a.score).slice(0,3).map(x=>x.name)
}
const yes=['Так','Ні або ще не перевіряли'];
function steps(){
 const a=answers;
 const list=[['format','Як ви працюєте?',['Приватний кабінет','Клініка або студія','Мережа клінік']]];
 list.push(['direction','Який напрям просуваєте?',groups.map(g=>g[0])]);
 if(!groups[a.direction])return list;
 list.push(['service','Яку послугу просуваєте?',groups[a.direction][1].map(id=>services[id][0])]);
 if(service(a)===undefined)return list;
 list.push(['goal','Яка основна мета?', ['Залучити нових пацієнтів','Заповнити години для цієї послуги','Повернути пацієнтів на огляд']]);
 if(a.goal===undefined)return list;
 if(a.goal===2)return [...list,['base','Є база пацієнтів зі згодою на нагадування?',yes]];
 const id=service(a),scores=services[id][1],urgent=[3,6,15,26].includes(id);
 list.push(['geo','Звідки очікуєте більшість пацієнтів?',urgent?['Район','Місто й околиці']:['Район','Місто й область','Уся Україна','З-за кордону']],['speed','Коли потрібні нові записи?', ['Найближчими тижнями','Є час розвивати канал']],['site','Є сайт зі сторінкою послуги?',yes]);
 if(a.site===0){
 if(scores[0]&&a.direction!==2&&a.direction!==3)list.push(['ads','Є бюджет і підтверджено можливість запуску пошукової реклами?',yes]);
 if(a.ads===0&&scores[8])list.push(['pmax','Є бюджет, матеріали та налаштоване відстеження конверсій для Performance Max?',yes]);
 if(a.speed===1&&scores[3]&&a.format!==0)list.push(['resource','Є ресурси на регулярну роботу над SEO?',yes])
 }
 if(scores[2])list.push(['social','Можна запускати рекламу в соцмережах і є бюджет?',yes]);
 if(scores[4])list.push(['coupon','Перевірили, що акція окупається?',yes]);
 if(scores[7])list.push(['list','Є база зі згодою на розсилку?',yes]);
 if(id===10)list.push(['directory','Агрегатор уже приносить записи?',yes]);
 return list
}
let pos=restore();
function draw(){
 const list=steps(),current=list[pos];
 slot.hidden=!!current;
 root.querySelector('.wm-end').hidden=!!current;
 let html='<div class="wm-bar">Підбір каналів · Україна</div>';
 if(current){
 const [key,title,options]=current;
 html+='<h2 tabindex="-1">'+title+'</h2><div class="wm-list">'+options.map((v,i)=>'<button type="button" class="wm-opt" data-i="'+i+'" aria-pressed="'+(answers[key]===i)+'">'+v+'</button>').join('')+'</div>';
 }else{
 const result=rank(answers);
 html+='<h2 tabindex="-1">'+services[service(answers)][0]+'</h2>'+result.map((v,i)=>'<div class="wm-card"><b>'+(i+1)+'</b>'+v+'</div>').join('');
 const summary=list.map(([key,,opts])=>opts[answers[key]]);
 html+='<p>'+summary.slice(0,4).join(' · ')+'</p><label for="wm-share">Посилання на цей результат</label><div class="wm-nav"><input id="wm-share" type="url" readonly style="max-width:100%;flex:1;min-width:0"><button id="wm-copy" type="button" class="wm-link">Копіювати</button></div><p id="wm-copy-status" role="status"></p>';
 if(form){
 const values=[summary[0],summary[1]+' · '+summary[2],list.find(s=>s[0]==='geo')?.[2][answers.geo]||'',list.find(s=>s[0]==='speed')?.[2][answers.speed]||'',summary[3],result[0],result[1],result[2],'Телефон, запис і відгуки'];
 ['profile0','profile1','profile2','profile3','profile4','first-tool','second-tool','third-tool','support-tool'].forEach((key,i)=>{const field=form.elements.namedItem(key);if(field){field.value=values[i]||'';field.dispatchEvent(new Event('change',{bubbles:true}))}});
 box.hidden=false;
 slot.querySelector('h3').textContent='Отримайте детальний план на email';
 slot.querySelector('p').hidden=false
 }
 if(!result.length)html+='<p>За цих умов варто окремо перевірити доступні канали.</p>';
 if(answers.goal!==2)html+='<p>Перевірте актуальність годин прийому, телефон і запис '+(answers.format===2?'для кожної філії.':'на прийом.')+'</p>';
 }
 panel.innerHTML=html+'<div class="wm-nav"><button type="button" class="wm-link" '+(pos?'':'hidden')+'>← Назад</button><button type="button" id="wm-next" '+(current&&answers[current[0]]===undefined?'disabled':'')+'>'+(current?'Далі →':'Почати спочатку')+'</button></div>';
 if(!current){
 const input=panel.querySelector('#wm-share');
 input.value=shareURL();
 panel.querySelector('#wm-copy').onclick=async()=>{
  try{await navigator.clipboard.writeText(input.value);panel.querySelector('#wm-copy-status').textContent='Посилання скопійовано'}
  catch{input.focus();input.select();panel.querySelector('#wm-copy-status').textContent='Скопіюйте виділене посилання'}
 };
 }
 panel.querySelectorAll('[data-i]').forEach(b=>b.onclick=()=>{
 const key=current[0],value=Number(b.dataset.i);
 if(answers[key]!==value){clearLink();for(const [k] of list.slice(pos+1))delete answers[k];answers[key]=value}
 draw()
 });
 panel.querySelector('.wm-link').onclick=()=>{pos--;draw()};
 panel.querySelector('#wm-next').onclick=()=>{if(current)pos++;else{clearLink();form?.reset();pos=0;for(const k in answers)delete answers[k]}draw();panel.querySelector('h2').focus()}
}
draw()
}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',start);else start();
})();