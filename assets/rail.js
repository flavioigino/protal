(function(){const s=[...document.querySelectorAll('[data-beat]')];if(!s.length)return;const L=['Reconhecer','Entender','Imaginar','Escolher','Decidir'];
const r=document.createElement('nav');r.className='rail';r.setAttribute('aria-label','Trilha de leitura');
r.innerHTML='<svg class="rail-mk" viewBox="0 0 100 100" aria-hidden="true"><path class="rs" d="M18 90V50"/><path class="rs" d="M18 50L50 21"/><path class="rs" d="M50 21L82 50"/><path class="rs" d="M82 50V62"/><circle class="rd" cx="82" cy="89" r="9.5"/></svg>';
L.forEach((t,i)=>{const a=document.createElement('a');a.href='#'+(document.querySelector('[data-beat="'+(i+1)+'"]')?.id||'');a.innerHTML='<span>0'+(i+1)+' · '+t+'</span>';a.dataset.b=i+1;r.appendChild(a)});document.body.appendChild(r);
function upd(){const m=innerHeight*.45;let c=0;s.forEach(x=>{if(x.getBoundingClientRect().top<m)c=+x.dataset.beat});r.querySelectorAll('a').forEach(a=>a.classList.toggle('on',+a.dataset.b===c));r.querySelectorAll('.rs').forEach((e,i)=>e.classList.toggle('on',c>i));r.querySelector('.rd').classList.toggle('on',c>=5);r.classList.toggle('show',c>=1)}
addEventListener('scroll',upd,{passive:true});upd()})();
