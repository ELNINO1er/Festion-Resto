/* Données partagées entre le studio (studio.html), l’espace restaurant (admin.html) et l’app client (index.html).
   Les données sont enregistrées dans la base MySQL du serveur, via l’API PHP du dossier api/. */
/* Plusieurs restaurants : chacun a ses données, choisies par ?r=slug dans l'adresse. */
const QS=new URLSearchParams(location.search);
const DEMO_SLUG='maison-braise';
const SLUG=((QS.get('r')||DEMO_SLUG).toLowerCase().replace(/[^a-z0-9-]/g,''))||DEMO_SLUG;
const keyOf=s=>'rorodevResto:'+s;
const DB_KEY=keyOf(SLUG);
const STUDIO_KEY='rorodevStudio1';
const withR=(page,slug=SLUG,extra='')=>page+'?r='+slug+(extra?'&'+extra:'');
const slugify=s=>String(s||'').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().replace(/[^a-z0-9]+/g,'-').replace(/^-|-$/g,'').slice(0,40)||'resto';

const SEED_CATS=[{id:'grill',n:'Grillades',img:'poulet-oignons'},{id:'ivoir',n:'Ivoirien',img:'garba'},{id:'burger',n:'Burgers',img:'cheeseburger'},{id:'pizza',n:'Pizzas',img:'margherita'},{id:'dessert',n:'Desserts',img:'fondant'},{id:'boisson',n:'Boissons',img:'bissap'}];
const SEED_PRODS=[
{id:'g1',c:'grill',n:'Poulet braisé entier',img:'poulet-frites',gal:['poulet-oignons','poulet-attieke'],px:9000,r:4.9,nr:412,t:25,d:'Poulet fermier mariné 12 h aux épices maison, braisé au charbon de bois. Servi avec oignons, tomates et piment frais. Idéal à partager à deux.',tags:['Halal','Épicé'],chef:1,pop:1,stock:18},
{id:'g4',c:'grill',n:'Poisson braisé',img:'tilapia',gal:['attieke-poisson'],px:8000,r:4.8,nr:301,t:30,d:'Tilapia entier braisé, farci à l’ail et au persil, sauce tomate-oignon. Le classique des maquis, version chef.',tags:['Halal'],chef:1,pop:1,stock:12},
{id:'g6',c:'grill',n:'Plateau mixte grill',img:'mixte',gal:['grill','wings'],px:18000,r:4.9,nr:97,t:35,d:'Pour 2 personnes : poulet, brochettes kefta, ailes grillées, frites et 3 sauces maison.',tags:['À partager'],chef:1,stock:4},
{id:'g2',c:'grill',n:'Brochettes kefta',img:'kefta',px:5500,r:4.7,nr:188,t:20,d:'Bœuf haché aux herbes fraîches et oignons, grillé à la flamme. 4 brochettes.',tags:['Halal'],pop:1,stock:null},
{id:'g3',c:'grill',n:'Soya & alloco',img:'soya',gal:['dodo-grill'],px:4500,r:4.8,nr:236,t:20,d:'Brochettes de bœuf soya au kankankan, alloco doré et oignons crus.',tags:['Épicé'],chef:1,stock:null},
{id:'g5',c:'grill',n:'Ailes de poulet grillées',img:'wings',px:5000,r:4.6,nr:129,t:20,d:'10 ailes marinées au citron et au paprika, grillées et caramélisées.',tags:['Épicé'],stock:null},
{id:'i1',c:'ivoir',n:'Garba',img:'garba',px:2000,r:4.8,nr:520,t:15,d:'Attiéké, thon frit, piment, oignon et tomate. L’incontournable d’Abidjan.',tags:['Épicé'],pop:1,stock:40},
{id:'i5',c:'ivoir',n:'Poulet braisé attiéké',img:'poulet-attieke',px:6000,r:4.8,nr:356,t:25,d:'Demi-poulet braisé, attiéké frais, oignons et piment.',tags:['Halal'],pop:1,stock:null},
{id:'i2',c:'ivoir',n:'Attiéké poisson grillé',img:'attieke-poisson',gal:['attieke'],px:6500,r:4.7,nr:210,t:25,d:'Poisson grillé, attiéké frais, sauce tomate-oignon pimentée.',tags:[],stock:null},
{id:'i3',c:'ivoir',n:'Kedjenou de poulet',img:'kedjenou',px:7500,r:4.8,nr:143,t:35,d:'Poulet mijoté à l’étouffée dans son jus avec légumes et épices. Servi avec riz ou attiéké.',tags:['Halal'],stock:3},
{id:'i4',c:'ivoir',n:'Alloco sauce piment',img:'alloco',px:2500,r:4.6,nr:302,t:10,d:'Bananes plantains mûres frites, sauce piment-oignon maison.',tags:['Végé'],stock:null},
{id:'b1',c:'burger',n:'Cheeseburger maison',img:'cheeseburger',gal:['burger-frites'],px:5500,r:4.7,nr:268,t:15,d:'Steak de bœuf 150 g, cheddar fondu, salade, tomate et pain brioché toasté.',tags:['Halal'],pop:1,stock:null},
{id:'b2',c:'burger',n:'Menu burger frites',img:'burger-frites',px:7500,r:4.8,nr:190,t:15,d:'Cheeseburger, frites croustillantes et boisson au choix.',tags:['Menu'],stock:null},
{id:'b3',c:'burger',n:'Chicken burger',img:'chicken-burger',px:5000,r:4.6,nr:151,t:15,d:'Filet de poulet pané croustillant, sauce maison, salade et pickles.',tags:['Halal'],stock:null},
{id:'z3',c:'pizza',n:'Pizza pepperoni',img:'pepperoni',px:8000,r:4.8,nr:143,t:20,d:'Sauce tomate, mozzarella fondante et pepperoni de bœuf.',tags:['Halal'],pop:1,stock:null},
{id:'z1',c:'pizza',n:'Pizza margherita',img:'margherita',px:6500,r:4.6,nr:122,t:20,d:'Sauce tomate, mozzarella, basilic frais et huile d’olive.',tags:['Végé'],stock:null},
{id:'z2',c:'pizza',n:'Pizza napolitaine',img:'napoletana',px:7500,r:4.7,nr:88,t:20,d:'Tomate, mozzarella, anchois, câpres, olives et origan.',tags:[],stock:null},
{id:'d1',c:'dessert',n:'Fondant au chocolat',img:'fondant',px:3500,r:4.9,nr:176,t:10,d:'Cœur coulant, servi tiède avec une boule de glace vanille.',tags:[],pop:1,stock:6},
{id:'d2',c:'dessert',n:'Sorbet bissap',img:'sorbet-bissap',px:2500,r:4.7,nr:64,t:5,d:'Sorbet maison à la fleur d’hibiscus et menthe fraîche.',tags:['Végé'],stock:null},
{id:'d3',c:'dessert',n:'Salade de fruits',img:'salade-fruits',px:3000,r:4.6,nr:58,t:5,d:'Fruits de saison : mangue, ananas, papaye et pastèque.',tags:['Végé'],stock:0},
{id:'x1',c:'boisson',n:'Bissap maison',img:'bissap',px:1500,r:4.8,nr:240,t:5,d:'Jus d’hibiscus frais, menthe et vanille. Fait maison chaque matin.',tags:['Maison'],pop:1,stock:null},
{id:'x2',c:'boisson',n:'Gnamakoudji',img:'gingembre',px:1500,r:4.7,nr:187,t:5,d:'Jus de gingembre frais, citron et ananas. Bien relevé.',tags:['Maison'],stock:null},
{id:'x3',c:'boisson',n:'Jus d’orange pressé',img:'orange',px:2000,r:4.6,nr:91,t:5,d:'Oranges pressées minute, sans sucre ajouté.',tags:[],stock:null}];
const SEED_PROMOS=[{c:'BIENVENUE',n:'Bienvenue',d:'10 % sur votre première commande',type:'pct',val:10,min:0,actif:true,img:'poulet-oignons'},{c:'GRILL20',n:'Soirée grillades',d:'20 % dès 15 000 F de commande',type:'pct',val:20,min:15000,actif:true,img:'mixte'},{c:'LIVRAISON0',n:'Livraison offerte',d:'La livraison est gratuite, sans minimum',type:'livraison',val:0,min:0,actif:true,img:'garba'}];
const SEED_REV=[{id:'r1',n:'Mariam T.',s:5,at:Date.now()-2*864e5,t:'Le poulet braisé est parfait : bien mariné, tendre, et la livraison est arrivée chaude en 25 minutes. Je recommande !',rep:'Merci Mariam, à très bientôt !'},{id:'r2',n:'Jean-Marc K.',s:5,at:Date.now()-4*864e5,t:'Commander depuis l’app est très simple. Le paiement Wave marche bien et on voit où en est la commande.'},{id:'r3',n:'Fatou D.',s:4,at:Date.now()-7*864e5,t:'Garba généreux et bien pimenté. Le bissap maison est top. Un peu d’attente le vendredi soir.'},{id:'r4',n:'Serge B.',s:5,at:Date.now()-14*864e5,t:'Le plateau mixte pour 2 vaut vraiment le coup. On a réservé la terrasse via l’app, tout était prêt.'},{id:'r5',n:'Awa C.',s:5,at:Date.now()-21*864e5,t:'Fondant au chocolat incroyable. Accueil chaleureux et service rapide.'}];
/* Options proposées selon la catégorie */
const OPT={
grill:[{id:'taille',n:'Portion',req:1,t:'seg',ch:[['Normale',0],['XL',2500]]},{id:'acc',n:'Accompagnement',req:1,t:'grid',ch:[['Attiéké',0],['Alloco',500],['Frites',500],['Riz',0]]},{id:'pim',n:'Piment',t:'spice'},{id:'ext',n:'Suppléments',t:'many',ch:[['🧅','Oignons grillés',300],['🥚','Œuf',500],['🥑','Avocat',800],['🌶️','Sauce piment',0]]}],
ivoir:[{id:'pim',n:'Piment',t:'spice'},{id:'ext',n:'Suppléments',t:'many',ch:[['🐟','Thon en plus',1000],['🍌','Alloco',1000],['🥚','Œuf',500],['🥑','Avocat',800]]}],
burger:[{id:'style',n:'Style',req:1,t:'seg',ch:[['Classique',0],['Double',2000],['Bacon bœuf',1500]]},{id:'pim',n:'Piment',t:'spice'},{id:'ext',n:'Suppléments',t:'many',ch:[['🧀','Cheddar',500],['🧅','Oignons caramélisés',500],['🍟','Frites',1000],['🥚','Œuf',500]]}],
pizza:[{id:'taille',n:'Taille',req:1,t:'seg',ch:[['Moyenne',0],['Grande',2500],['Familiale',5000]]},{id:'ext',n:'Suppléments',t:'many',ch:[['🧀','Mozzarella',1000],['🍄','Champignons',700],['🫒','Olives',500],['🌶️','Piment',0]]}],
dessert:[{id:'ext',n:'Suppléments',t:'many',ch:[['🍨','Boule vanille',1000],['🍦','Chantilly',500],['🍓','Coulis de fruits',500]]}],
boisson:[{id:'taille',n:'Format',req:1,t:'seg',ch:[['33 cl',0],['50 cl',500],['1 L',1500]]},{id:'glace',n:'Service',req:1,t:'seg',ch:[['Avec glaçons',0],['Sans glaçons',0]]}]};
const SPICE=['Doux','Moyen','Épicé'];
const MODES=[['livraison','Livraison','moto'],['emporter','À emporter','bag'],['place','Sur place','table']];
const PAYS=[['wave','Wave','Paiement instantané','#1dc3f0','W'],['om','Orange Money','Code de confirmation par SMS','#ff7900','OM'],['mtn','MTN MoMo','Validation sur votre téléphone','#ffcb05','M'],['moov','Moov Money','Validation sur votre téléphone','#0067b1','Mv'],['cash','Espèces','À la livraison ou au comptoir','#2a2a2a','F']];
const STEPS={livraison:[['receipt','Commande reçue','Le restaurant a reçu votre commande'],['check','Acceptée','Le restaurant confirme'],['chef','En préparation','Le chef prépare vos plats'],['moto','En route','Votre livreur arrive'],['home','Livrée','Bon appétit !']],emporter:[['receipt','Commande reçue','Le restaurant a reçu votre commande'],['check','Acceptée','Le restaurant confirme'],['chef','En préparation','Le chef prépare vos plats'],['bag','Prête','À récupérer au comptoir'],['check','Récupérée','Bon appétit !']],place:[['receipt','Commande reçue','Envoyée en cuisine'],['check','Acceptée','Pour votre table'],['chef','En préparation','Le chef prépare vos plats'],['table','Servie','Bon appétit !'],['check','Terminée','Merci de votre visite']]};
const AUTO_DELAYS=[0,3500,9000,17000,27000];

function seedOrders(){
  const pick=['g1','i1','b1','z3','x1','g4','i5','d1','g2','x2','i4'];let r=7;const rnd=()=>(r=(r*9301+49297)%233280)/233280;
  const out=[];let seq=1000;
  for(let d=6;d>=0;d--){const n=2+Math.floor(rnd()*4)+(d===0?1:0);for(let k=0;k<n;k++){
    const items=[];const ni=1+Math.floor(rnd()*3);for(let j=0;j<ni;j++){const pid=pick[Math.floor(rnd()*pick.length)];const p=SEED_PRODS.find(x=>x.id===pid);items.push({id:p.id,n:p.n,img:p.img,qty:1+Math.floor(rnd()*2),unit:p.px,ol:'',note:''})}
    const sub=items.reduce((s,c)=>s+c.unit*c.qty,0);const mode=['livraison','emporter','place'][Math.floor(rnd()*3)];const ship=mode==='livraison'&&sub<25000?1000:0;
    const at=Date.now()-d*864e5-(1+rnd()*9)*36e5;seq++;
    out.unshift({id:'MB-'+seq,at,items,T:{sub,disc:0,ship,serv:500,tot:sub+ship+500},mode,addr:['Cocody Riviera 2','Plateau','Marcory Zone 4','Deux Plateaux'][Math.floor(rnd()*4)],det:{tb:mode==='place'?String(1+Math.floor(rnd()*14)):''},pay:['Wave','Orange Money','MTN MoMo','Espèces'][Math.floor(rnd()*4)],client:['Koffi A.','Mariam T.','Yao K.','Fatou D.','Ibrahim S.','Aya N.'][Math.floor(rnd()*6)],tel:'07 00 00 00 00',st:d===0&&k===n-1?2:4,demo:1});
  }}
  return {orders:out.sort((a,b)=>b.at-a.at),seq};
}
const PLANS={Essentiel:{tarif:15000,modules:{promos:false,avis:true,galerie:false,resa:false}},Pro:{tarif:25000,modules:{promos:true,avis:true,galerie:true,resa:false}},Premium:{tarif:40000,modules:{promos:true,avis:true,galerie:true,resa:true}}};
const ZONES0=['Cocody Riviera 2','Cocody Angré','Plateau','Marcory Zone 4','Deux Plateaux','Yopougon','Treichville','Bingerville'];
const isoIn=d=>{const t=new Date(Date.now()+d*864e5);return new Date(t.getTime()-t.getTimezoneOffset()*6e4).toISOString().slice(0,10)};
function baseCfg(){return {nom:'Mon restaurant',slo:'',col:'#8c1d24',wa:'',logo:'',cover:'grill',open:'10:00',close:'23:00',accepte:true,fraisLiv:1000,livOfferte:25000,fraisServ:500,
  zones:ZONES0.slice(),pays:{wave:true,om:true,mtn:true,moov:true,cash:true},modes:{livraison:true,emporter:true,place:true},auto:false,pin:'1234',
  actif:true,plan:'Pro',tarif:25000,echeance:isoIn(30),baseAvis:0,modules:{promos:true,avis:true,galerie:true,resa:true},gerant:'',telGerant:'',created:Date.now()}}
/* o : options du studio (nom, couleur, logo, menu 'demo' ou 'vide', plan…) */
function defaultDB(o={}){const demo=o.menu!=='vide';const so=demo?seedOrders():{orders:[],seq:1000};const dt=new Date(Date.now()+864e5);
  const cfg=Object.assign(baseCfg(),demo?{nom:'Maison Braise',slo:'Grillades & saveurs d’Abidjan',auto:true,baseAvis:1243,plan:'Premium',tarif:40000,modules:{...PLANS.Premium.modules}}:{},o.cfg||{});
  return {v:1,cfg,
  cats:demo?JSON.parse(JSON.stringify(SEED_CATS)):[{id:'plats',n:'Plats',img:cfg.cover||'grill'},{id:'boissons',n:'Boissons',img:'bissap'}],
  prods:demo?JSON.parse(JSON.stringify(SEED_PRODS)).map(p=>({...p,dispo:true})):[],
  promos:demo?JSON.parse(JSON.stringify(SEED_PROMOS)):[{c:'BIENVENUE',n:'Bienvenue',d:'10 % sur votre première commande',type:'pct',val:10,min:0,actif:false,img:cfg.cover||'grill'}],
  gallery:demo?['grill','poulet-oignons','mixte','garba','attieke','dodo-grill','kedjenou','tilapia','fondant','bissap']:(cfg.cover?[cfg.cover]:[]),
  reviews:demo?JSON.parse(JSON.stringify(SEED_REV)):[],
  orders:so.orders,seq:so.seq+40,
  resas:demo?[{id:'R1',date:dt.toISOString().slice(0,10),h:'20:00',n:4,z:'Terrasse',nom:'Koffi A.',tel:'07 00 00 00 00',ms:'Anniversaire',st:'attente',at:Date.now()-36e5},{id:'R2',date:dt.toISOString().slice(0,10),h:'13:00',n:2,z:'Salle',nom:'Aya N.',tel:'05 00 00 00 00',ms:'',st:'confirmée',at:Date.now()-72e5}]:[]}}
function fixDB(d){const b=baseCfg();d.cfg=Object.assign(b,d.cfg);d.cfg.modules=Object.assign({promos:true,avis:true,galerie:true,resa:true},d.cfg.modules);d.cats=d.cats||[];d.prods=d.prods||[];d.promos=d.promos||[];d.gallery=d.gallery||[];d.reviews=d.reviews||[];d.orders=d.orders||[];d.resas=d.resas||[];return d}

const fmt=n=>Math.round(n||0).toString().replace(/\B(?=(\d{3})+(?!\d))/g,' ')+' F';
const esc=s=>String(s==null?'':s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const initials=s=>String(s||'').split(/\s+/).filter(Boolean).slice(0,2).map(w=>w[0]).join('').toUpperCase();
const img=k=>!k?'':(k.startsWith('data:')||k.includes('/'))?k:'img/'+k+'.jpg';
const uid=()=>Date.now().toString(36)+Math.random().toString(36).slice(2,6);
const promoLabel=p=>p.type==='pct'?'-'+p.val+'%':p.type==='fixe'?'-'+fmt(p.val):'0 F';
const promoDisc=(p,sub)=>p.type==='pct'?Math.round(sub*p.val/100):p.type==='fixe'?Math.min(sub,p.val):0;
const inStock=p=>p&&p.dispo!==false&&(p.stock==null||p.stock>0);
const toMin=t=>{const[h,m]=String(t||'0:0').split(':');return(+h)*60+(+m||0)};
function isOpen(cfg){const n=new Date(),m=n.getHours()*60+n.getMinutes(),a=toMin(cfg.open),b=toMin(cfg.close);return b>a?(m>=a&&m<b):(m>=a||m<b)}
const hLabel=t=>{const[h,m]=String(t).split(':');return(+h)+' h'+(m&&m!=='00'?' '+m:'')};
/* Réduit une photo envoyée (fichier) en JPEG léger */
function readImage(file,max=900){return new Promise((res,rej)=>{if(!file||!/^image\//.test(file.type))return rej(new Error('Ce fichier n’est pas une image'));const fr=new FileReader();fr.onload=()=>{const im=new Image();im.onload=()=>{const s=Math.min(1,max/Math.max(im.width,im.height));const c=document.createElement('canvas');c.width=Math.round(im.width*s);c.height=Math.round(im.height*s);c.getContext('2d').drawImage(im,0,0,c.width,c.height);res(c.toDataURL('image/jpeg',.78))};im.onerror=()=>rej(new Error('Image illisible'));im.src=fr.result};fr.onerror=rej;fr.readAsDataURL(file)})}
const ICONS={
home:'M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z',
menu:'M4 19.5A2.5 2.5 0 0 1 6.5 17H20V3H6.5A2.5 2.5 0 0 0 4 5.5zM4 19.5A2.5 2.5 0 0 0 6.5 22H20v-5M8 7h8M8 11h6',
heart:'M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z',
bag:'M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4zM3 6h18M16 10a4 4 0 0 1-8 0',
user:'M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8z',
search:'M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16zM21 21l-4.3-4.3',
filter:'M4 21v-7M4 10V3M12 21v-9M12 8V3M20 21v-5M20 12V3M1 14h6M9 8h6M17 16h6',
back:'M15 18l-6-6 6-6',chev:'M9 18l6-6-6-6',down:'M6 9l6 6 6-6',arrow:'M5 12h14M12 5l7 7-7 7',
plus:'M12 5v14M5 12h14',minus:'M5 12h14',x:'M18 6 6 18M6 6l12 12',
bell:'M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10.3 21a1.94 1.94 0 0 0 3.4 0',
pin:'M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0zM12 13a3 3 0 1 0 0-6 3 3 0 0 0 0 6z',
clock:'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20zM12 6v6l4 2',
star:'M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z',
share:'M4 12v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8M16 6l-4-4-4 4M12 2v13',
flame:'M8.5 14.5A2.5 2.5 0 0 0 11 12c0-1.38-.5-2-1-3-1.07-2.14-.22-4.05 2-6 .5 2.5 2 4.9 4 6.5 2 1.6 3 3.5 3 5.5a7 7 0 1 1-14 0c0-1.15.43-2.29 1-3a2.5 2.5 0 0 0 2.5 2.5z',
check:'M20 6 9 17l-5-5',
moto:'M5 18a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM19 18a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM8 15h7l3-6h-3M15 9 13 5h-3M5 12l2-4h4',
table:'M3 9h18M5 9v11M19 9v11M7 9l1-4h8l1 4M9 14h6',
tag:'M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L2 12V2h10l8.6 8.6a2 2 0 0 1 0 2.8zM7 7h.01',
cal:'M8 2v4M16 2v4M3 10h18M5 4h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z',
receipt:'M4 2v20l3-2 3 2 3-2 3 2 3-2 2 2V2l-2 2-3-2-3 2-3-2-3 2-3-2zM8 8h8M8 12h8M8 16h5',
phone:'M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z',
msg:'M21 11.5a8.4 8.4 0 0 1-12.4 7.4L3 21l2-5.4A8.4 8.4 0 1 1 21 11.5z',
edit:'M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z',
crown:'M2 19h20M3 7l5 5 4-7 4 7 5-5-2 10H5z',
users:'M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM23 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8',
refresh:'M3 12a9 9 0 0 1 15-6.7L21 8M21 3v5h-5M21 12a9 9 0 0 1-15 6.7L3 16M3 21v-5h5',
gift:'M20 12v10H4V12M2 7h20v5H2zM12 22V7M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7zM12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z',
chef:'M6 13.9A4 4 0 0 1 7 6a5 5 0 0 1 10 0 4 4 0 0 1 1 7.9V21H6zM6 17h12',
trash:'M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6',
verified:'M12 2l2.4 2.1 3.2-.3.7 3.1 2.8 1.6-1.3 2.9 1.3 2.9-2.8 1.6-.7 3.1-3.2-.3L12 22l-2.4-2.1-3.2.3-.7-3.1-2.8-1.6 1.3-2.9-1.3-2.9 2.8-1.6.7-3.1 3.2.3z',
grid:'M3 3h7v7H3zM14 3h7v7h-7zM14 14h7v7h-7zM3 14h7v7H3z',
box:'M21 8 12 3 3 8v8l9 5 9-5zM3 8l9 5 9-5M12 13v8',
chart:'M3 3v18h18M7 15v3M12 10v8M17 6v12',
settings:'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.6 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.6a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z',
image:'M3 3h18v18H3zM8.5 10a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3zM21 15l-5-5L5 21',
upload:'M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M17 8l-5-5-5 5M12 3v12',
print:'M6 9V2h12v7M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 14h12v8H6z',
eye:'M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8zM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6z',
logout:'M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9',
alert:'M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0zM12 9v4M12 17h.01',
link:'M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7',
copy:'M9 9h11v11H9zM5 15H4V4h11v1',
};
const ic=(n,c='')=>`<svg class="i ${c}" viewBox="0 0 24 24"><path d="${ICONS[n]||''}"/></svg>`;
const icf=(n,c='')=>ic(n,'fill '+c);


/* ===================== Connexion au serveur (API PHP + base MySQL) =====================
   Les pages lisent les données en mémoire (loadDB) et les modifient (saveDB / mutate) comme avant.
   Chaque modification est comparée à la version précédente et seules les différences partent
   au serveur. Toutes les 4 secondes, on vérifie si un autre appareil a changé quelque chose. */
const API='api/';
const PAGE=(document.currentScript&&document.currentScript.dataset.page)||'client';
const TOK_KEY='rorodevTok:'+SLUG;
let CACHE={},QUEUE=[],BUSY=false;const UPLOADED=new Map();
const SERVER={me:{studio:false,restos:[]},studio:{agence:'RORO DEV',support:''},rev:null};
const clone=o=>JSON.parse(JSON.stringify(o));
const slugOfKey=k=>k.slice(keyOf('').length);
const canon=v=>Array.isArray(v)?'['+v.map(canon).join(',')+']':v&&typeof v==='object'?'{'+Object.keys(v).filter(k=>v[k]!==undefined).sort().map(k=>JSON.stringify(k)+':'+canon(v[k])).join(',')+'}':JSON.stringify(v===undefined?null:v);
const same=(a,b)=>canon(a)===canon(b);
function api(a,body){return fetch(API+'?a='+a,{method:'POST',credentials:'same-origin',cache:'no-store',headers:{'Content-Type':'application/json','X-Roro':'1'},body:JSON.stringify(body||{})})
  .then(async r=>{let j=null;try{j=await r.json()}catch(e){}if(!j){const e=new Error(r.ok?'Réponse illisible du serveur':'Serveur injoignable ('+r.status+')');e.status=r.status||0;e.setup=r.status===404;throw e}
    if(!j.ok){const e=new Error(j.error||'Erreur');e.status=r.status;e.setup=!!j.setup;throw e}return j})}
/* Jetons : permettent à un client de revoir SES commandes et réservations, et rien d'autre */
function toks(){try{const t=JSON.parse(localStorage.getItem(TOK_KEY));if(t&&t.o)return t}catch(e){}return{o:{},r:{}}}
function addTok(t,id,k){const x=toks();x[t]=x[t]||{};x[t][id]=k;try{localStorage.setItem(TOK_KEY,JSON.stringify(x))}catch(e){}}

const dbExists=(slug=SLUG)=>!!CACHE[keyOf(slug)];
function loadDB(key=DB_KEY){return CACHE[key]?clone(CACHE[key]):defaultDB({menu:'vide'})}
function saveDB(d,key=DB_KEY){d=swapUploaded(clone(d));const old=CACHE[key];CACHE[key]=fixDB(clone(d));
  if(!old)enqueue({t:'create',key,doc:d});else{const ops=diffDoc(old,d);if(ops.length)enqueue({t:'sync',key,ops})}return true}
function mutate(fn,key=DB_KEY){const d=loadDB(key);const r=fn(d);saveDB(d,key);return r}
function resetDB(key=DB_KEY){const d=defaultDB();CACHE[key]=clone(d);enqueue({t:'reset',key,doc:d});return loadDB(key)}
function deleteResto(slug){delete CACHE[keyOf(slug)];enqueue({t:'delete',key:keyOf(slug)})}
/* Studio RORO DEV */
function loadStudio(){return{v:1,pin:'',agence:SERVER.studio.agence||'RORO DEV',support:SERVER.studio.support||'',jekoSubStore:SERVER.studio.jekoSubStore||'',abo:!!SERVER.studio.abo,subs:SERVER.subs||[],slugs:Object.keys(CACHE).map(slugOfKey)}}
function saveStudio(s){const b={};if(s.agence!==SERVER.studio.agence)b.agence=s.agence;if(s.support!==SERVER.studio.support)b.support=s.support;if(s.jekoSubStore!=null&&s.jekoSubStore!==(SERVER.studio.jekoSubStore||''))b.jekoSubStore=s.jekoSubStore;if(s.password)b.password=s.password;
  if(!Object.keys(b).length)return;Object.assign(SERVER.studio,{agence:s.agence,support:s.support},s.jekoSubStore!=null?{jekoSubStore:s.jekoSubStore}:{});enqueue({t:'studio',body:b})}
function studioSupport(){return{agence:SERVER.studio.agence||'RORO DEV',wa:SERVER.studio.support||''}}
/* Les commandes de démo avancent maintenant côté serveur */
function autoTick(){return false}

/* Différences entre deux versions d'un restaurant → opérations envoyées au serveur */
function diffDoc(a,b){const ops=[],ca=a.cfg||{},cb=b.cfg||{},set={};
  new Set([...Object.keys(ca),...Object.keys(cb)]).forEach(k=>{if(!same(ca[k],cb[k]))set[k]=cb[k]===undefined?null:cb[k]});
  if(Object.keys(set).length)ops.push({k:'cfg',set});
  ['cats','promos','gallery'].forEach(k=>{if(!same(a[k],b[k]))ops.push({k,v:b[k]||[]})});
  [['prods','prod'],['orders','order'],['resas','resa'],['reviews','review']].forEach(([col,k])=>{
    const A=new Map((a[col]||[]).map(x=>[String(x.id),x])),B=new Map((b[col]||[]).map(x=>[String(x.id),x]));
    B.forEach((x,id)=>{const o=A.get(id);if(!o)return ops.push({k,id,add:x});const s={};
      new Set([...Object.keys(o),...Object.keys(x)]).forEach(f=>{if(!same(o[f],x[f]))s[f]=x[f]===undefined?null:x[f]});
      if(k==='prod'&&'stock' in s&&typeof o.stock==='number'&&typeof x.stock==='number')s._dstock=x.stock-o.stock;
      if(Object.keys(s).length)ops.push({k,id,set:s})});
    A.forEach((x,id)=>{if(!B.has(id))ops.push({k,id,del:1})});
    if(k==='prod'){const nb=[...B.keys()],kept=nb.filter(id=>A.has(id)),was=[...A.keys()].filter(id=>B.has(id));if(kept.join('\n')!==was.join('\n')||kept.length!==nb.length)ops.push({k:'prodOrder',ids:nb})}});
  return ops}

/* File d'envoi : une modification à la fois, dans l'ordre, avec nouvel essai si la connexion coupe */
function enqueue(job){QUEUE.push(job);flush()}
async function flush(){if(BUSY)return;BUSY=true;
  while(QUEUE.length){const job=QUEUE[0];
    try{await runJob(job);QUEUE.shift();netBanner('')}
    catch(e){if(!e.status){BUSY=false;netBanner('Connexion perdue : vos modifications seront envoyées dès son retour…');setTimeout(flush,4000);return}
      QUEUE.shift();netBanner('Modification non enregistrée : '+e.message,true);await refresh(true).catch(()=>{})}}
  BUSY=false}
function swapUploaded(v){if(typeof v==='string')return UPLOADED.get(v)||v;if(Array.isArray(v))return v.map(swapUploaded);if(v&&typeof v==='object'){for(const k in v)v[k]=swapUploaded(v[k]);return v}return v}
/* Les photos choisies sur l'appareil sont envoyées une par une avant la modification qui les utilise */
async function uploadInline(job){const found=new Set();const walk=v=>{if(typeof v==='string'){if(v.startsWith('data:image/')&&!UPLOADED.has(v))found.add(v)}else if(v&&typeof v==='object')Object.values(v).forEach(walk)};
  walk(job.ops||job.doc);for(const d of found){const j=await api('upload',{data:d});UPLOADED.set(d,j.url)}
  if(job.ops)job.ops=swapUploaded(job.ops);if(job.doc)job.doc=swapUploaded(job.doc);if(CACHE[job.key])swapUploaded(CACHE[job.key])}
async function runJob(job){const slug=job.key?slugOfKey(job.key):'';
  if(job.t==='studio'){const j=await api('studio_save',job.body);SERVER.studio=j.studio;return}
  if(job.t==='delete'){await api('resto_delete',{r:slug});return}
  await uploadInline(job);
  if(job.t==='create'){await api('resto_create',{slug,doc:job.doc});return}
  if(job.t==='reset'){await api('resto_reset',{slug,doc:job.doc});return refresh(true)}
  const T=toks();job.ops.forEach(o=>{if(o.k==='resa'&&o.set)o.tok=T.r[o.id]||''});
  const j=await api('sync',{r:slug,ops:job.ops,tok:T});
  Object.entries((j.tokens&&j.tokens.r)||{}).forEach(([id,k])=>addTok('r',id,k));
  if(Object.keys((j.tokens&&j.tokens.r)||{}).length&&job.key===DB_KEY)return refresh(true);
  takeDoc(job.key,j.doc,j.rev)}
/* Remplace la copie locale par celle du serveur et prévient la page si quelque chose a changé */
function takeDoc(key,doc,rev){if(QUEUE.some((j,i)=>i>0&&j.key===key))return;
  const before=CACHE[key]?canon(CACHE[key]):'';CACHE[key]=swapUploaded(fixDB(doc));if(key===DB_KEY&&rev!=null)SERVER.rev=rev;
  if(canon(CACHE[key])!==before)fire(key)}
function fire(key){try{window.dispatchEvent(new StorageEvent('storage',{key}))}catch(e){}}
async function loadDoc(notify){const j=await api('doc',{r:SLUG,tok:toks()});SERVER.me=j.me;SERVER.studio=j.studio;
  if(!j.exists){if(CACHE[DB_KEY]){delete CACHE[DB_KEY];if(notify)fire(DB_KEY)}return}
  if(notify)takeDoc(DB_KEY,j.doc,j.rev);else{CACHE[DB_KEY]=fixDB(j.doc);SERVER.rev=j.rev}}
async function loadAll(notify){const j=await api('studio',{});SERVER.me=j.me;SERVER.studio=j.studio;if(!j.restos)return;SERVER.rev=j.rev;SERVER.subs=j.subs||[];
  const keys=new Set(Object.keys(j.restos).map(s=>keyOf(s)));let ch=false;
  Object.keys(CACHE).forEach(k=>{if(!keys.has(k)){delete CACHE[k];ch=true}});
  Object.entries(j.restos).forEach(([s,d])=>{const k=keyOf(s),b=CACHE[k]?canon(CACHE[k]):'';CACHE[k]=fixDB(d);if(canon(CACHE[k])!==b)ch=true});
  if(notify&&ch)fire(STUDIO_KEY)}
const refresh=notify=>PAGE==='studio'?loadAll(notify):loadDoc(notify);
/* Temps réel : petit signal toutes les 4 s, rechargement complet seulement si quelque chose a changé */
async function poll(){if(BUSY||QUEUE.length)return;if(document.hidden&&PAGE==='client')return;
  try{if(PAGE==='studio'){if(!SERVER.me.studio)return;const j=await api('rev',{all:1});if(j.rev!==SERVER.rev)await loadAll(true)}
    else{const j=await api('rev',{r:SLUG});if(j.rev!==SERVER.rev&&!BUSY&&!QUEUE.length)await loadDoc(true)}netBanner('')}
  catch(e){if(!e.status)netBanner('Connexion perdue : nouvel essai…')}}
function netBanner(t,err){let b=document.getElementById('netb');if(!t){if(b)b.remove();return}
  if(!b){b=document.createElement('div');b.id='netb';b.style.cssText='position:fixed;left:50%;bottom:18px;transform:translateX(-50%);z-index:99999;max-width:92vw;padding:10px 16px;border-radius:12px;font:600 13px/1.35 system-ui,sans-serif;box-shadow:0 8px 30px rgba(0,0,0,.25);cursor:pointer';b.onclick=()=>b.remove();document.body.appendChild(b)}
  b.style.background=err?'#b42318':'#1d1615';b.style.color='#fff';b.textContent=t;if(err){clearTimeout(b._t);b._t=setTimeout(()=>b.remove(),7000)}}

/* Fonctions utilisées par les pages */
const DATA={
  me:()=>SERVER.me,
  authed:()=>PAGE==='studio'?!!SERVER.me.studio:(!!SERVER.me.studio||SERVER.me.restos.includes(SLUG)),
  async login(kind,cred){const j=await api('login',Object.assign({kind,r:SLUG},cred));SERVER.me=j.me;await refresh(false);return true},
  async logout(kind){try{const j=await api('logout',{kind,r:SLUG});SERVER.me=j.me}catch(e){}await refresh(false).catch(()=>{})},
  async changePin(current,pin){const j=await api('admin_pin',{r:SLUG,current,pin});SERVER.me=j.me;await refresh(false).catch(()=>{});return true},
  /* Paiement en ligne Jèko : le client part sur la page de paiement, puis revient */
  async startPayment(o){const j=await api('pay_start',{r:SLUG,order:o});
    try{localStorage.setItem('rorodevPay:'+SLUG,JSON.stringify({ref:j.reference,token:j.token,via:o.pay,at:Date.now()}))}catch(e){}return j},
  pendingPay(){try{const p=JSON.parse(localStorage.getItem('rorodevPay:'+SLUG));if(p&&p.ref&&Date.now()-p.at<36e5)return p}catch(e){}return null},
  clearPay(){try{localStorage.removeItem('rorodevPay:'+SLUG)}catch(e){}},
  async payStatus(){const p=DATA.pendingPay();if(!p)return{status:'error'};const j=await api('pay_status',{ref:p.ref,token:p.token});
    if(j.status==='success'){addTok('o',j.order,p.token);DATA.clearPay();await loadDoc(false).catch(()=>{})}return j},
  /* Abonnement RORO DEV payé par le restaurant (Jèko) */
  studioInfo:()=>SERVER.studio,
  async startSub(method){const j=await api('sub_start',{r:SLUG,method});
    try{localStorage.setItem('rorodevSub:'+SLUG,JSON.stringify({ref:j.reference,token:j.token,at:Date.now()}))}catch(e){}return j},
  pendingSub(){try{const p=JSON.parse(localStorage.getItem('rorodevSub:'+SLUG));if(p&&p.ref&&Date.now()-p.at<36e5)return p}catch(e){}return null},
  clearSub(){try{localStorage.removeItem('rorodevSub:'+SLUG)}catch(e){}},
  async subStatus(){const p=DATA.pendingSub();if(!p)return{status:'error'};const j=await api('pay_status',{ref:p.ref,token:p.token});
    if(j.status!=='pending')DATA.clearSub();if(j.status==='success')await loadDoc(false).catch(()=>{});return j},
  /* Commande client : le serveur vérifie le stock, recalcule le total et attribue le numéro */
  async placeOrder(o){while(BUSY||QUEUE.length)await new Promise(r=>setTimeout(r,150));
    const j=await api('order',{r:SLUG,order:o,tok:toks()});addTok('o',j.order.id,j.token);await loadDoc(false).catch(()=>{CACHE[DB_KEY]=fixDB(j.doc)});
    const c=CACHE[DB_KEY];if(c&&!c.orders.some(x=>x.id===j.order.id))c.orders.unshift(j.order);SERVER.rev=null;return j.order},
  refresh,
};

/* Démarrage : on charge les données, puis on lance le code de la page (script type="text/x-app") */
const BOOT=window.RORO_NOBOOT?Promise.resolve():refresh(false);
function startApp(){document.querySelectorAll('script[type="text/x-app"]').forEach(s=>{const n=document.createElement('script');n.text=s.textContent;s.replaceWith(n)});setInterval(poll,4000)}
function bootError(e){const box=document.createElement('div');box.style.cssText='position:fixed;inset:0;display:grid;place-items:center;background:#f6f1ea;font:15px/1.5 system-ui,sans-serif;color:#1d1615;padding:24px;text-align:center;z-index:99999';
  box.innerHTML=e&&e.setup?`<div><h2 style="margin-bottom:8px">Site pas encore installé</h2><p>La base de données n’est pas encore configurée.</p><p style="margin-top:14px"><a href="install.html" style="color:#8c1d24;font-weight:700">Ouvrir l’installation</a></p></div>`
  :`<div><h2 style="margin-bottom:8px">Connexion impossible</h2><p>${esc(e&&e.message||'Vérifiez votre connexion internet.')}</p><button style="margin-top:16px;padding:12px 22px;border:0;border-radius:12px;background:#1d1615;color:#fff;font-weight:700;cursor:pointer" onclick="location.reload()">Réessayer</button></div>`;
  document.body.appendChild(box)}
if(!window.RORO_NOBOOT){const domReady=new Promise(r=>document.readyState==='loading'?document.addEventListener('DOMContentLoaded',r):r());
  Promise.all([BOOT,domReady]).then(startApp).catch(e=>domReady.then(()=>bootError(e)))}
