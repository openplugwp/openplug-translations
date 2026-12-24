// Every screen in a real browser, on a computer and on a phone: no errors in the page, nothing wider than the screen, a name
// for each field and button, one title, focus that can be seen, targets big enough for a finger.
// npm test translations -- --with woocommerce,polylang --script …/tests/screens.mjs (PICTURES=/a/folder keeps a picture of each)
const { Browser, check, finish, php, wp } = await import(process.env.LIB ?? './lib.mjs');
const { fresh } = await import('./fresh.mjs');
const { open } = await import('./browser.mjs');
const NS = '\\OpenPlug\\Translations\\';
const has = (p) => php(`return file_exists(WP_PLUGIN_DIR.'/${p}');`);
fresh();
if (has('woocommerce')) { wp('plugin', 'activate', 'woocommerce'); php(`WC_Install::create_pages();update_option('woocommerce_coming_soon','no');delete_transient('_wc_activation_redirect');update_option('woocommerce_onboarding_profile',array('skipped'=>true));return 1;`); }
const ids = php(`${NS}add_language('it_IT');${NS}add_language('ar');${NS}settings()->update(array('_setup'=>'done','shop'=>1));${NS}keep_key('test-0000-0000-0000-0000:fx');
 $a=wp_insert_post(wp_slash(array('post_type'=>'page','post_status'=>'publish','post_title'=>'A family that presses olives since a very long time ago in the hills','post_content'=>'<!-- wp:paragraph --><p>We <strong>press</strong> <a href="/x/">olives</a>.</p><!-- /wp:paragraph --><!-- wp:paragraph --><p>Averyveryveryveryveryverylongwordwithoutaspaceinthemiddleofthesentence-1234567890.</p><!-- /wp:paragraph -->')));
 foreach(array('it','ar') as $c){$p=${NS}open_translation($a,$c);$t=array();foreach($p['sentences'] as $s)$t[$s['key']]=strtoupper($c).' '.$s['original'];${NS}save_translation($a,$c,$t,array('publish'=>'it'===$c));}
 wp_update_post(wp_slash(array('ID'=>$a,'post_content'=>'<!-- wp:paragraph --><p>We <strong>press</strong> <a href="/x/">green olives</a>.</p><!-- /wp:paragraph -->')));
 $r=array('page'=>$a);if(class_exists('WC_Product_Simple')){$s=new WC_Product_Simple();$s->set_name('Olive oil');$s->set_regular_price('12');$s->set_status('publish');$r['oil']=$s->save();}
 $u=wp_insert_user(array('user_login'=>'words'.wp_rand(),'user_pass'=>wp_generate_password(),'user_email'=>wp_rand().'@example.org','role'=>'editor'));return $r;`);
const act = (name, input) => php(`$x=${NS}Actions::run('openplug-translations/${name}',json_decode('${JSON.stringify(input)}',true));return is_wp_error($x)?$x->get_error_message():1;`);
act('change-glossary', { words: [{ word: 'olives', language: 'it', translation: 'olive' }, { word: 'mill', translation: 'mill' }] });
const page = '/wp-admin/admin.php?page=openplug-translations';
const list = {
  dashboard: page, editor: `${page}&tab=pages&translate=${ids.page}&to=it`, 'editor-arabic': `${page}&tab=pages&translate=${ids.page}&to=ar`, tasks: `${page}&tab=tasks`, texts: `${page}&tab=texts&to=it`, media: `${page}&tab=texts&to=it&part=media`,
  glossary: `${page}&tab=words`, improve: `${page}&tab=improve`, settings: `${page}&tab=settings`, fields: `${page}&tab=settings&fields=1`, files: `${page}&tab=settings&files=1`, import: `${page}&tab=settings&import=1`,
  pages: '/wp-admin/edit.php?post_type=page', reading: '/wp-admin/options-reading.php', ...(ids.oil ? { products: '/wp-admin/edit.php?post_type=product', product: `${page}&tab=pages&translate=${ids.oil}&to=it` } : {}),
};
// Runs in the page. Only what is ours, where the rest is of WordPress.
const LOOK = `(()=>{const out=[];const see=e=>{const r=e.getBoundingClientRect();const s=getComputedStyle(e);return r.width>0&&r.height>0&&s.visibility!=='hidden'&&!e.closest('[hidden]')};
const root=document.querySelector('.openplug-page,.openplug-wrap,#wpbody-content .wrap')||document.body;const ours=location.search.includes('page=openplug-translations');
const say=(w,e)=>out.push(w+': '+e.outerHTML.replace(/\\s+/g,' ').slice(0,170));
if(document.documentElement.scrollWidth>innerWidth+1&&ours){const wide=[...root.querySelectorAll('*')].filter(e=>see(e)&&e.getBoundingClientRect().right>innerWidth+1&&!(()=>{for(let p=e.parentElement;p&&p!==document.body;p=p.parentElement)if(/auto|scroll|hidden/.test(getComputedStyle(p).overflowX))return true;})());if(wide.length)say('wider than the screen',wide[wide.length-1]);}
if(!ours)return out;
const name=e=>(e.getAttribute('aria-label')||(e.getAttribute('aria-labelledby')||'').split(' ').map(i=>i&&document.getElementById(i)?.textContent||'').join('')||[...(e.labels||[])].map(l=>l.textContent).join('')||e.textContent||(e.type==='submit'?e.value:'')||e.querySelector?.('img')?.alt||e.title||'').trim();
for(const e of root.querySelectorAll('a[href],button,input:not([type=hidden]),select,textarea,[role=button],[contenteditable=true]'))if(see(e)&&!name(e))say('no name',e);
const h=[...root.querySelectorAll('h1,h2,h3,h4')].filter(see).map(e=>+e.tagName[1]);if([...document.querySelectorAll('h1')].filter(see).length!==1)out.push('titles h1: '+[...document.querySelectorAll('h1')].filter(see).length);h.reduce((a,b)=>{if(b>a+1)out.push('a title jumps from '+a+' to '+b);return b},1);
const seen={};for(const e of root.querySelectorAll('[id]:not([type=hidden])')){if(seen[e.id])say('same id twice',e);seen[e.id]=1;}
for(const e of root.querySelectorAll('[aria-describedby],[aria-controls]'))for(const i of ((e.getAttribute('aria-describedby')||'')+' '+(e.getAttribute('aria-controls')||'')).split(' '))if(i&&!document.getElementById(i))say('points to nothing',e);
if(innerWidth<600)for(const e of root.querySelectorAll('button,input[type=checkbox],input[type=radio],select,a.button'))if(see(e)){const l=e.closest('label')?.getBoundingClientRect(),b=e.getBoundingClientRect();const r={width:Math.max(b.width,l?.width||0),height:Math.max(b.height,l?.height||0)};if(r.height<23.5||r.width<23.5)say('small for a finger '+Math.round(r.width)+'x'+Math.round(r.height),e);}
const lum=c=>{const v=c.map(x=>{x/=255;return x<=.03928?x/12.92:((x+.055)/1.055)**2.4});return .2126*v[0]+.7152*v[1]+.0722*v[2]};const rgb=s=>{const m=s.match(/[\\d.]+/g);return m?m.map(Number):[0,0,0,0]};
const back=e=>{for(let p=e;p;p=p.parentElement){const s=getComputedStyle(p);if(s.backgroundImage!=='none')return null;const c=rgb(s.backgroundColor);if(c.length<4||c[3]===1)return c.slice(0,3);if(c[3]>0)return null;}return[255,255,255]};
for(const e of root.querySelectorAll('p,li,a,button,label,span,td,th,strong,small,h1,h2,h3,summary')){if(!see(e)||e.disabled||e.closest('[aria-hidden=true],[disabled],[aria-disabled=true]')||![...e.childNodes].some(n=>n.nodeType===3&&n.textContent.trim()))continue;const s=getComputedStyle(e);const b=back(e);if(!b||+s.opacity<1)continue;const f=rgb(s.color);if(f.length>3&&f[3]<1)continue;const[x,y]=[lum(f),lum(b)];const k=(Math.max(x,y)+.05)/(Math.min(x,y)+.05);const big=parseFloat(s.fontSize)>=24||(parseFloat(s.fontSize)>=18.66&&+s.fontWeight>=700);if(k<(big?3:4.5)-.02)say('hard to read '+k.toFixed(2),e);}
return [...new Set(out)].slice(0,12);})()`;
const admin = new Browser();
await admin.login();
const look = async (all, note = '') => {
  for (const width of [1280, 390]) {
    const chrome = await open(admin.cookies);
    const wrong = {};
    for (const [name, address] of Object.entries(all)) {
      if (width !== 1280) await chrome.size(1280);
      await chrome.go(address);
      if (width !== 1280) { await chrome.size(width, 844); await new Promise((r) => setTimeout(r, 250)); }
      const found = await chrome.run(LOOK);
      if (!Array.isArray(found) || found.length) wrong[name] = found;
      await chrome.picture(`${note}${width}-${name}`);
    }
    check(`${note}screens at ${width}: nothing out of place`, Object.keys(wrong).length === 0, JSON.stringify(wrong, null, 1));
    check(`${note}screens at ${width}: no errors in the pages`, chrome.errors.filter((e) => !/crashed/.test(e)).length === 0, chrome.errors.join('\n').slice(0, 1200));
    await chrome.close();
  }
};
await look(list);

if (has('polylang')) {
  fresh();
  wp('plugin', 'activate', 'polylang');
  php(`foreach(array(array('English','en','en_US'),array('Italiano','it','it_IT')) as $n=>$l)PLL()->model->add_language(array('name'=>$l[0],'slug'=>$l[1],'locale'=>$l[2],'rtl'=>0,'term_group'=>$n));$o=PLL()->options;$o['default_lang']='en';$o->save_all();return 1;`);
  php(`$i=${ids.page};$t=wp_insert_post(array('post_type'=>'page','post_status'=>'publish','post_title'=>'Una famiglia','post_content'=>'Testo'));pll_set_post_language($i,'en');pll_set_post_language($t,'it');pll_save_post_translations(array('en'=>$i,'it'=>$t));return 1;`);
  await look({ first: page, import: `${page}&tab=settings&import=1` }, 'other-on-');
  wp('plugin', 'deactivate', 'polylang');
  php(`for($n=0;$n<40;$n++){$x=${NS}Actions::run('openplug-translations/'.($n?'go-on-with-import':'check-import'),array());if(is_wp_error($x)||$x['finished'])break;}return is_wp_error($x)?$x->get_error_message():$x['phase'];`);
  await look({ import: `${page}&tab=settings&import=1` }, 'looked-');
}
finish('every screen');
