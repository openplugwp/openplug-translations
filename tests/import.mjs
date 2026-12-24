// A site made with another plugin comes over, and goes back. The data of the first one is written by hand, as its tables are;
// for the second one the real plugin is there: npm test translations -- --with polylang --script …/tests/import.mjs
const { Browser, check, finish, php, url, wp } = await import(process.env.LIB ?? './lib.mjs');
const { fresh } = await import('./fresh.mjs');
const NS = '\\OpenPlug\\Translations\\';
const j = (value) => `json_decode(base64_decode('${Buffer.from(JSON.stringify(value)).toString('base64')}'),true)`;
const guest = new Browser();
const main = (text) => text.replace(/<head[\s\S]*?<\/head>/, '').replace(/<script[\s\S]*?<\/script>/g, '');
const act = (name, input = {}) => php(`try{$x=${NS}Actions::run('openplug-translations/${name}',${j(input)});return is_wp_error($x)?array('error'=>$x->get_error_code(),'message'=>$x->get_error_message()):$x;}catch(\\Throwable $e){return array('error'=>'fatal','message'=>$e->getMessage().' '.$e->getFile().':'.$e->getLine());}`);
const P = (body) => `<!-- wp:paragraph -->\n<p>${body}</p>\n<!-- /wp:paragraph -->`;
const everything = () => php(`global $wpdb;$r=array();foreach($wpdb->get_col('SHOW TABLES') as $t)if(false===strpos($t,'openplug'))$r[$t]=$wpdb->get_results("SELECT * FROM $t",ARRAY_A);
  $r[$wpdb->options]=array_values(array_filter($r[$wpdb->options],function($o){return !preg_match('~openplug|transient|^cron$|rewrite_rules|recently_|^can_compress|_children$~',$o['option_name']);}));
  foreach(array($wpdb->posts=>'ID',$wpdb->postmeta=>'meta_id',$wpdb->terms=>'term_id',$wpdb->termmeta=>'meta_id',$wpdb->term_taxonomy=>'term_taxonomy_id',$wpdb->options=>'option_id') as $t=>$k)$r[$t]=array_column($r[$t],null,$k);
  $own=array();foreach($r[$wpdb->term_taxonomy] as $k=>$x)if(0===strpos($x['taxonomy'],'openplug')){$own[]=$x['term_taxonomy_id'];unset($r[$wpdb->terms][$x['term_id']],$r[$wpdb->term_taxonomy][$k]);}
  $r[$wpdb->term_relationships]=array_values(array_filter($r[$wpdb->term_relationships],function($x)use($own){return !in_array($x['term_taxonomy_id'],$own,true);}));sort($r[$wpdb->term_relationships]);
  foreach(array($wpdb->users,$wpdb->usermeta) as $t)unset($r[$t]);foreach($r as $t=>$rows)$r[$t]=array_map(function($x){unset($x['post_modified'],$x['post_modified_gmt']);return wp_json_encode($x);},$rows);return $r;`);
const differences = (a, b) => Object.keys({ ...a, ...b }).flatMap((t) => { const [x, y] = [a[t] ?? {}, b[t] ?? {}]; return Object.keys({ ...x, ...y }).filter((k) => x[k] !== y[k]).map((k) => `${t} ${k}: ${String(x[k]).slice(0, 300)} >>> ${String(y[k]).slice(0, 300)}`); });
const step = (name, answer, ok = true, detail = '') => { check(name, answer && !answer.error && (typeof ok === 'function' ? ok(answer) : ok), detail || JSON.stringify(answer)); return answer; };
/** Calls an action until the work is over. */
const until = (name, input = {}) => { let a = act(name, input); for (let i = 0; i < 60 && !a.error && a.finished === false; i++) a = act('go-on-with-import'); return a; };

/** The same small site: Italian first, then English and German. */
const site = () => php(`foreach(get_posts(array('post_type'=>array('post','page','nav_menu_item','wp_navigation'),'numberposts'=>-1,'post_status'=>'any')) as $p)wp_delete_post($p->ID,true);foreach(get_terms(array('taxonomy'=>'category','hide_empty'=>false)) as $t)if($t->term_id!=(int)get_option('default_category'))wp_delete_term($t->term_id,'category');
  global $wp_rewrite;$wp_rewrite->set_permalink_structure('/%postname%/');update_option('WPLANG','');update_option('blogname','Il Frantoio');update_option('blogdescription','Olio dal 1912');
  $new=function($t,$slug,$c,$m=array()){return wp_insert_post(wp_slash($m+array('post_type'=>'page','post_status'=>'publish','post_title'=>$t,'post_name'=>$slug,'post_content'=>$c)));};$i=array();
  $i['home']=array('it'=>$new('Inizio','inizio',${j(`${P('Benvenuti al <strong>frantoio</strong>.')}\n\n${P('Venite a trovarci.')}`)}),'en'=>$new('Home','home',${j(`${P('Welcome to the <strong>mill</strong>.')}\n\n${P('Come and see us.')}`)}),'de'=>$new('Start','start',${j(`${P('Willkommen in der <strong>Mühle</strong>.')}\n\n${P('Besuchen Sie uns.')}`)}));
  $i['about']=array('it'=>$new('Chi siamo','chi-siamo',${j(P('Siamo una famiglia.'))}),'en'=>$new('About','about',${j(`${P('We are a family.')}\n\n${P('Only in English.')}`)}));
  $i['contact']=array('it'=>$new('Contatti','contatti',${j(P('Scrivete.'))}),'en'=>$new('Contact','contact',${j(P('Write.'))}));
  $i['alone']=array('en'=>$new('Careers','careers',${j(P('Work with us.'))}));
  $i['cat']=array('it'=>wp_insert_term('Raccolto','category',array('slug'=>'raccolto'))['term_id'],'en'=>wp_insert_term('Harvest','category',array('slug'=>'harvest'))['term_id']);
  $i['post']=array('it'=>$new('Primo raccolto','primo-raccolto',${j(P('Le prime olive.'))},array('post_type'=>'post','post_category'=>array($i['cat']['it']))),'en'=>$new('First harvest','first-harvest',${j(P('The first olives.'))},array('post_type'=>'post','post_category'=>array($i['cat']['en']))));
  update_post_meta($i['about']['it'],'motto','Con calma');update_post_meta($i['about']['en'],'motto','Take it easy');
  update_option('show_on_front','page');update_option('page_on_front',$i['home']['it']);return $i;`);

const over = async (name, ids, addresses) => {
  let a = step(`${name}: looked at`, until('check-import', { again: true }), (x) => JSON.stringify(x).length > 100);
  if (process.env.TELL) console.log(JSON.stringify(a, null, 1).slice(0, 4000));
  const lists = act('read-import-lists', { list: 'addresses' });
  check(`${name}: the list of the addresses that change`, !lists.error, JSON.stringify(lists));
  return a;
};
const bring = async (name, ids) => {
  const first = act('import', { backup_made: true });
  check(`${name}: it asks before`, first.done === false, JSON.stringify(first));
  step(`${name}: brought in`, until('import', { backup_made: true, confirm: true }));
  const state = php(`$r=array(${NS}main_language()['code'],array_keys(${NS}other_languages()));foreach(${j(ids)} as $k=>$g)foreach($g as $c=>$id)$r[2][$k.'-'.$c]=array('cat'===$k?${NS}version_in($g['it']??$id,$c,'term'):(isset($g['it'])?${NS}version_in($g['it'],$c):${NS}post_language($id)),$id);return $r;`);
  check(`${name}: the languages`, state[0] === 'it' && state[1].sort().join() === 'de,en', JSON.stringify(state));
  const wrong = Object.entries(state[2]).filter(([k, [a, b]]) => (k.startsWith('alone') ? a !== 'en' : a !== b));
  check(`${name}: each page has its version`, wrong.length === 0, JSON.stringify(wrong));
  const open = php(`$r=array();foreach(array('home','about','contact') as $k){$p=${NS}open_translation(${j(ids)}[$k]['it'],'en');$r[$k]=is_wp_error($p)?$p->get_error_message():array($p['mode'],$p['state'],array_map(function($s){return array($s['original'],$s['translation']);},$p['sentences']));}return $r;`);
  check(`${name}: sentences are paired`, JSON.stringify(open.contact?.[2]) === '[["Contatti","Contact"],["Scrivete.","Write."]]' && JSON.stringify(open.home).includes('["Benvenuti al <1>frantoio</1>.","Welcome to the <1>mill</1>."]'), JSON.stringify(open));
  check(`${name}: a page that says something else is not touched`, php(`return get_post(${ids.about.en})->post_content;`).includes('Only in English.'));
  check(`${name}: and it is said`, JSON.stringify(act('read-import-lists', { list: 'alone' })).includes('About'), JSON.stringify(act('read-import-lists', { list: 'alone' })));
  check(`${name}: visitors don’t find them before the last step`, (await guest.open('/en/contact/')).status !== 200);
  const looked = step(`${name}: addresses looked at`, until('check-import-addresses'));
  step(`${name}: shown`, act('show-imported-languages'), true, '');
  return looked;
};
const visit = async (name) => {
  for (const [a, words] of Object.entries({ '/': 'Benvenuti al', '/en/': 'Welcome to the', '/de/': 'Willkommen in der', '/chi-siamo/': 'Siamo una famiglia.', '/en/about/': 'Only in English.', '/en/contact/': 'Write.', '/en/first-harvest/': 'The first olives.', '/en/careers/': 'Work with us.', '/en/category/harvest/': 'First harvest', '/category/raccolto/': 'Primo raccolto' })) {
    const r = await guest.open(a);
    check(`${name}: ${a} is where it was`, r.status === 200 && main(r.text).includes(words), `${r.status} ${r.to}`);
  }
  const r = await guest.open('/en/contact/');
  check(`${name}: hreflang`, r.text.includes(`hreflang="it" href="${url}/contatti/"`) && r.text.includes(`hreflang="en" href="${url}/en/contact/"`) && r.text.includes('<html lang="en-US"'), (r.text.match(/<link rel="alternate" hreflang[^>]*>/g) ?? []).join());
};

// ================================================================ The first one, off: only its data is here.
fresh();
let ids = site();
php(`global $wpdb;$x=$wpdb->prefix.'icl_';$c=$wpdb->get_charset_collate();foreach(array('languages','languages_translations','locale_map','translations','strings','string_translations') as $t)$wpdb->query("DROP TABLE IF EXISTS $x$t");
  $wpdb->query("CREATE TABLE {$x}languages (id int AUTO_INCREMENT PRIMARY KEY, code varchar(7), english_name varchar(128), major tinyint DEFAULT 0, active tinyint, default_locale varchar(35), tag varchar(35), encode_url tinyint DEFAULT 0, country varchar(10)) $c");
  $wpdb->query("CREATE TABLE {$x}languages_translations (id int AUTO_INCREMENT PRIMARY KEY, language_code varchar(7), display_language_code varchar(7), name varchar(255)) $c");
  $wpdb->query("CREATE TABLE {$x}locale_map (code varchar(7), locale varchar(35)) $c");
  $wpdb->query("CREATE TABLE {$x}translations (translation_id bigint AUTO_INCREMENT PRIMARY KEY, element_type varchar(60), element_id bigint, trid bigint, language_code varchar(7), source_language_code varchar(7)) $c");
  $wpdb->query("CREATE TABLE {$x}strings (id bigint AUTO_INCREMENT PRIMARY KEY, language varchar(7), context varchar(160), name varchar(160), value longtext, string_package_id bigint, status tinyint, gettext_context text, domain_name_context_md5 varchar(32)) $c");
  $wpdb->query("CREATE TABLE {$x}string_translations (id bigint AUTO_INCREMENT PRIMARY KEY, string_id bigint, language varchar(10), status tinyint, value longtext) $c");
  foreach(array(array('it','Italian',1,'it_IT','Italiano'),array('en','English',1,'en_US','English'),array('de','German',1,'de_DE','Deutsch'),array('fr','French',0,'fr_FR','Français')) as $l){$wpdb->insert($x.'languages',array('code'=>$l[0],'english_name'=>$l[1],'active'=>$l[2],'default_locale'=>$l[3]));$wpdb->insert($x.'languages_translations',array('language_code'=>$l[0],'display_language_code'=>$l[0],'name'=>$l[4]));$wpdb->insert($x.'locale_map',array('code'=>$l[0],'locale'=>$l[3]));}
  $n=0;foreach(${j(ids)} as $k=>$g){$n++;$type='cat'===$k?'tax_category':('post'===$k?'post_post':'post_page');foreach($g as $code=>$id)$wpdb->insert($x.'translations',array('element_type'=>$type,'element_id'=>'cat'===$k?get_term($id)->term_taxonomy_id:$id,'trid'=>$n,'language_code'=>$code,'source_language_code'=>'it'===$code||'alone'===$k?null:'it'));}
  foreach(array(array('WP','Blog Title','Il Frantoio','The Mill'),array('WP','Tagline','Olio dal 1912','Oil since 1912'),array('my-theme','x','Leggi tutto','Read it all')) as $s){$wpdb->insert($x.'strings',array('language'=>'it','context'=>$s[0],'name'=>$s[1],'value'=>$s[2],'status'=>10));$wpdb->insert($x.'string_translations',array('string_id'=>$wpdb->insert_id,'language'=>'en','status'=>10,'value'=>$s[3]));}
  update_option('icl_sitepress_settings',array('default_language'=>'it','language_negotiation_type'=>1,'urls'=>array('directory_for_default_language'=>0),'custom_posts_sync_option'=>array('post'=>1,'page'=>1),'taxonomies_sync_option'=>array('category'=>1,'post_tag'=>1),'languages_order'=>array('it','en','de'),'translation-management'=>array('custom_fields_translation'=>array('motto'=>2))));update_option('WPLANG','it_IT');wp_cache_flush();return 1;`);
wp('rewrite', 'flush');
await guest.open('/');
const before = everything();
await over('from tables', ids);
check('from tables: looking writes nothing', differences(before, everything()).length === 0, differences(before, everything()).slice(0, 6).join('\n'));
await bring('from tables', ids);
wp('rewrite', 'flush');
await visit('from tables');
const home = await guest.open('/en/');
check('from tables: the name of the site in English', home.text.includes('The Mill'), home.text.match(/<title>[^<]*/)?.[0]);
check('from tables: words of the theme too', php(`global $wpdb;return $wpdb->get_col("SELECT translation FROM {$wpdb->prefix}openplug_translations_texts WHERE language='en'");`).includes('Read it all'), JSON.stringify(php(`global $wpdb;return $wpdb->get_col("SELECT translation FROM {$wpdb->prefix}openplug_translations_texts");`)));
check('from tables: the custom field each its own', php(`return get_post_meta(${ids.about.en},'motto',true);`) === 'Take it easy');
check('from tables: nothing of the pages changed', php(`return get_post(${ids.contact.en})->post_content;`) === P('Write.') && php(`return get_post(${ids.home.de})->post_title;`) === 'Start');
step('from tables: back', until('undo-import', { confirm: true }));
const after = everything();
check('from tables: the site is as it was, line by line', differences(before, after).length === 0, differences(before, after).slice(0, 8).join('\n'));
php(`global $wpdb;foreach(array('languages','languages_translations','locale_map','translations','strings','string_translations') as $t)$wpdb->query("DROP TABLE {$wpdb->prefix}icl_$t");delete_option('icl_sitepress_settings');return 1;`);

// ================================================================ The second one, with the real plugin.
if (php(`return file_exists(WP_PLUGIN_DIR.'/polylang/polylang.php');`)) {
  fresh();
  ids = site();
  wp('plugin', 'activate', 'polylang');
  php(`foreach(array(array('Italiano','it','it_IT'),array('English','en','en_US'),array('Deutsch','de','de_DE')) as $n=>$l){$r=PLL()->model->add_language(array('name'=>$l[0],'slug'=>$l[1],'locale'=>$l[2],'rtl'=>0,'term_group'=>$n));if(is_wp_error($r))return $r->get_error_message();}return 1;`);
  php(`$o=PLL()->options;$o['default_lang']='it';$o['force_lang']=1;$o['hide_default']=1;$o['rewrite']=1;$o->save_all();return 1;`);
  php(`foreach(${j(ids)} as $k=>$g){foreach($g as $c=>$id)'cat'===$k?pll_set_term_language($id,$c):pll_set_post_language($id,$c);if(count($g)>1)'cat'===$k?pll_save_term_translations($g):pll_save_post_translations($g);}return pll_get_post_language(${ids.about.en});`);
  wp('rewrite', 'flush');
  const was = {};
  for (const a of ['/en/contact/', '/en/about/', '/chi-siamo/']) was[a] = (await guest.open(a)).status;
  check('real plugin: the site was in three languages', Object.values(was).every((s) => s === 200), JSON.stringify(was));
  await over('real plugin', ids);
  const both = everything();
  wp('plugin', 'deactivate', 'polylang');
  await bring('real plugin', ids);
  wp('rewrite', 'flush');
  await visit('real plugin');
  step('real plugin: back', until('undo-import', { confirm: true }));
  wp('plugin', 'activate', 'polylang');
  wp('rewrite', 'flush');
  const back = differences(both, everything()).filter((d) => !/_options \d+: .*(polylang|widget_|active_plugins|recently|WPLANG)/.test(d));
  check('real plugin: the site is as it was', back.length === 0, back.slice(0, 8).join('\n'));
  for (const [a, status] of Object.entries(was)) check(`real plugin: ${a} answers again`, (await guest.open(a)).status === status);
} else console.log('  the second plugin is not here: skipped');
finish('coming from another plugin');
