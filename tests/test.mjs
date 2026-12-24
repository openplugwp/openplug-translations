// A brochure site in English gets Italian and Arabic, by hand. English must stay as it was, address by address.
import { rmSync, writeFileSync } from 'node:fs';
const { Browser, check, finish, form, path, php, settingsPages, suite, uninstall, url, wp } = await import(process.env.LIB ?? './lib.mjs');
const { fresh } = await import('./fresh.mjs');
const here = import.meta.dirname;
const NS = '\\OpenPlug\\Translations\\';
const admin = new Browser();
const guest = new Browser();
const j = (value) => `json_decode(base64_decode('${Buffer.from(JSON.stringify(value)).toString('base64')}'),true)`;
const page = '/wp-admin/admin.php?page=openplug-translations';
const see = async (address, who = guest) => {
  const answer = await who.open(address);
  check(`${address} without errors`, !/There has been a critical error|<b>(Warning|Fatal error|Notice|Deprecated)<\/b>/.test(answer.text));
  return answer;
};
const has = (name, text, yes = [], no = []) => {
  for (const word of [yes].flat()) check(`${name}: has "${word}"`, text.includes(word));
  for (const word of [no].flat()) check(`${name}: does not have "${word}"`, !text.includes(word), text.slice(Math.max(0, text.indexOf(word) - 120), text.indexOf(word) + 120));
};
const main = (text) => text.replace(/<head[\s\S]*?<\/head>/, '').replace(/<script[\s\S]*?<\/script>/g, '');
/** Translates a page with a small dictionary: what is not there gets the code of the language in front. */
const translate = (id, code, words = {}, args = { publish: true }) => php(`$p=${NS}open_translation(${id},'${code}');if(is_wp_error($p))return $p->get_error_code();$w=${j(words)};$t=array();foreach($p['sentences'] as $s)$t[$s['key']]=array_key_exists($s['original'],$w)?(string)$w[$s['original']]:strtoupper('${code}').' '.$s['original'];$r=${NS}save_translation(${id},'${code}',$t,${j(args)});return is_wp_error($r)?$r->get_error_code():$r;`);
const words = (id, code) => php(`$p=${NS}open_translation(${id},'${code}');return array('state'=>$p['state'],'mode'=>$p['mode'],'waiting'=>$p['waiting'],'post'=>$p['post']?$p['post']->ID:0,'list'=>$p['sentences']);`);
const content = (id) => php(`return get_post(${id})->post_content;`);
const mock = `${path}/wp-content/mu-plugins/openplug-test.php`;

try {
  fresh();
  // ---------------------------------------------------------------- Reading and writing a page.
  const out = wp('eval-file', `${here}/reader.php`);
  const read = JSON.parse(out.slice(out.lastIndexOf('\n@@') + 3));
  check('a page read and written again is the same, byte for byte', read.wrong.length === 0 && read.readings > 3000 && read.sentences > 8000, JSON.stringify([read.readings, read.sentences, read.wrong]));
  check('a paragraph is one sentence, its links are marks', read.columns[0] === 'Our <1>story</1>' && read.columns[1] === 'We started in <1>1984</1>, in a <2>small workshop</2>.\nThen we grew.', read.columns);
  check('the marks can change place', read.moved.includes('In una <a href="https://example.com/?a=1&amp;b=2" target="_blank" rel="noreferrer noopener">piccola bottega</a>, nel <strong>1984</strong>.'), read.moved);
  check('a text that is both in the settings and in the page is asked once', read.cover.length === 2 && read.covered.includes('"alt":"La \\u0022grande\\u0022 sala \\u0026 giardino"') && read.covered.includes('alt="La &quot;grande&quot; sala &amp; giardino"'), read.covered);
  check('texts in the settings of a block', read.search.join('|') === 'Search &amp; find|What are you looking for?|Go <1>now</1>|Read more--it is worth it', read.search);
  check('texts changed inside a pattern', read.pattern.join('|') === 'A special offer|Book now', read.pattern);
  check('code is not a text', read.code.length === 0, read.code);
  check('classic editor: lines, galleries and buttons', read.classic.length === 9 && read.classic[0].includes('\n') && read.classic2.startsWith('Benvenuti nel <strong>nostro</strong> sito.\r\nSeconda riga.\r\n\r\n<h2>'), read.classic);
  check('blocks of other plugins', read.hero.length === 3 && read.hidden[0]?.name === 'secretWords', JSON.stringify([read.hero, read.hidden]));
  check('what must not be translated is left alone', read.alone.join('|') === 'Buy <1/> today', read.alone);
  check('signs that are not valid are said, not broken', read.invalid === 1);

  // ---------------------------------------------------------------- A site in one language.
  const P = (body) => `<!-- wp:paragraph -->\n<p>${body}</p>\n<!-- /wp:paragraph -->`;
  const home = `<!-- wp:heading -->\n<h2 class="wp-block-heading">Welcome to the mill</h2>\n<!-- /wp:heading -->\n\n${P('We make <strong>olive oil</strong>. <a href="URL/about/">About us</a>.')}\n\n<!-- wp:block {"ref":PATTERN} /-->\n\n${P('Come and see us.')}`;
  const ids = php(`
    foreach(get_posts(array('post_type'=>array('post','page','wp_navigation'),'numberposts'=>-1,'post_status'=>'any')) as $p)wp_delete_post($p->ID,true);
    global $wp_rewrite;$wp_rewrite->set_permalink_structure('/%postname%/');flush_rewrite_rules();
    update_option('blogname','The Mill');update_option('blogdescription','Oil since 1912');
    $day=0;$new=function($title,$content,$more=array())use(&$day){$more+=array('post_date'=>sprintf('2025-12-%02d 10:00:00',++$day));return wp_insert_post(wp_slash($more+array('post_type'=>'page','post_status'=>'publish','post_title'=>$title,'post_content'=>$content)));};
    $h=${j(home)};$i=array();
    $i['pattern']=$new('Opening hours',${j(P('Open every day'))},array('post_type'=>'wp_block'));
    $i['home']=$new('Home',str_replace(array('URL','PATTERN'),array(home_url(),$i['pattern']),$h));
    $i['about']=$new('About',${j(P('We are a family.'))});
    $i['team']=$new('Team',${j(P('Anna and Luca'))},array('post_parent'=>$i['about']));
    $i['news']=$new('News','');
    $i['contact']=$new('Contact',"Call us today.\\r\\n\\r\\n<strong>Write</strong> to us.");
    $i['cat']=wp_insert_term('Harvest','category',array('description'=>'All about the harvest'))['term_id'];
    $i['child']=wp_insert_term('Autumn','category',array('parent'=>$i['cat']))['term_id'];
    $i['tag']=wp_insert_term('Olives','post_tag')['term_id'];
    $i['first']=$new('First harvest',${j(P('The first olives are here.'))},array('post_type'=>'post','post_category'=>array($i['cat']),'tags_input'=>array('Olives'),'post_date'=>'2026-01-10 10:00:00','post_excerpt'=>'A short summary'));
    $i['second']=$new('Second harvest',${j(P('More olives today.'))},array('post_type'=>'post','post_category'=>array($i['cat']),'post_date'=>'2026-01-11 10:00:00'));
    $i['third']=$new('Third harvest',${j(P('The last olives.'))},array('post_type'=>'post','post_category'=>array($i['child']),'post_date'=>'2026-01-12 10:00:00'));
    update_option('show_on_front','page');update_option('page_on_front',$i['home']);update_option('page_for_posts',$i['news']);
    $i['nav']=$new('Main menu','<!-- wp:navigation-link {"label":"About","type":"page","id":'.$i['about'].',"url":"'.get_permalink($i['about']).'","kind":"post-type"} /--><!-- wp:navigation-link {"label":"Contact us","type":"page","id":'.$i['contact'].',"url":"'.get_permalink($i['contact']).'","kind":"post-type"} /--><!-- wp:navigation-link {"label":"Our shop","url":"https://example.com/shop","kind":"custom"} /--><!-- wp:openplug/languages /-->',array('post_type'=>'wp_navigation'));
    return $i;`);
  const addresses = ['/', '/about/', '/about/team/', '/contact/', '/news/', '/first-harvest/', '/category/harvest/', '/category/harvest/autumn/', '/tag/olives/', '/2026/01/', '/author/admin/', '/?s=olives', '/feed/', '/category/harvest/feed/', '/wp-sitemap.xml', '/wp-sitemap-posts-page-1.xml', '/wp-json/wp/v2/posts', '/wp-json/wp/v2/pages', '/wp-json/wp/v2/categories', '/nothing-here/'];
  const quiet = (text) => text.replace(/"openplug_language":"en",/g, '').replace(/<lastBuildDate>.*?<\/lastBuildDate>|"nonce":"[^"]+"|nonce=\w+|"(?:date|modified)[^"]*":"[^"]+"|#?wp-[\w-]*?-?[0-9a-f]{8,}|\b(?:wp-elements|wp-container|wp-block|modal|navigation|search)[\w-]*?-?(?:\d+|[0-9a-f]{8,})\b/g, '');
  const before = {};
  wp('plugin', 'deactivate', 'openplug-translations');
  for (const a of addresses) { const r = await guest.open(a); before[a] = [r.status, r.to, quiet(r.text)]; }
  wp('plugin', 'activate', 'openplug-translations');
  const compare = async (when) => {
    for (const a of addresses) {
      const r = await guest.open(a);
      // What we add to the head and to the menu is ours. The rest must be the same.
      const now = quiet(r.text);
      check(`${when}: ${a} is as before`, r.status === before[a][0] && r.to === before[a][1] && now === before[a][2], (() => { let i = 0; while (now[i] === before[a][2][i] && i < now.length) i++; return `${r.status} ${r.to} at ${i}: ${before[a][2].slice(i - 40, i + 120)} >>> ${now.slice(i - 40, i + 120)}`; })());
    }
  };
  await compare('activated');
  check('activation writes no language on any page', php(`global $wpdb;return (int)$wpdb->get_var("SELECT COUNT(*) FROM $wpdb->term_taxonomy WHERE taxonomy LIKE 'openplug%'");`) === 0);

  // ---------------------------------------------------------------- Languages.
  await admin.login();
  await admin.open('/wp-admin/admin.php?page=openplug-translations&tab=settings');
  check('a new site begins with the first steps', (await admin.open(page)).text.includes('Which languages do you want to add?'));
  php(`${NS}settings()->update(array('_setup'=>'done'));return 1;`);
  await settingsPages(admin, page, 'openplug_translations');
  await suite(admin, 'openplug-translations');
  const settings = `${page}&tab=settings`;
  const send = async (from, action, change = {}, find = action) => {
    const { text } = await admin.open(from);
    const fields = form(text, `value="openplug_translations_${find}"`).filter(([k]) => !(k in change)).concat(Object.entries(change));
    return admin.follow(await admin.post('/wp-admin/admin-post.php', fields));
  };
  writeFileSync(mock, `<?php add_filter('pre_http_request',function($no,$args,$url){if(strpos($url,'cron')!==false)return $no;$list=(array)get_option('openplug_test_http',array());$list[]=array($url,isset($args['body'])?$args['body']:'');update_option('openplug_test_http',$list);return new WP_Error('off','No network in the tests');},10,3);`);
  let answer = await send(settings, 'add', { 'locales[]': 'it_IT' });
  has('adding a language', answer.text, 'is added. Visitors see nothing');
  check('nothing leaves the site when the files are not asked for', php(`return count(array_filter((array)get_option('openplug_test_http',array()),function($l){return strpos($l[0],'translations')||strpos($l[0],'language');}));`) === 0);
  check('Arabic too', php(`return ${NS}add_language('ar');`) === 'ar');
  check('the same language twice is refused', php(`$r=${NS}add_language('it_IT');return is_wp_error($r)?$r->get_error_message():$r;`).length > 10);
  check('an invented language is refused', php(`return is_wp_error(${NS}add_language('xx_YY'));`));
  const parts = php(`$l=${NS}other_languages();return array(array_keys($l),$l['ar']['rtl'],$l['it']['live'],${NS}main_language()['code']);`);
  check('two languages, one from right to left, none online', JSON.stringify(parts) === '[["it","ar"],true,0,"en"]', JSON.stringify(parts));
  await compare('two languages added');
  check('/it/ is not there for visitors', (await see('/it/')).status === 404);
  check('/it/about/ is not there for visitors', (await see('/it/about/')).status === 404);
  check('nobody can take the address /it/', php(`$p=get_post(wp_insert_post(array('post_type'=>'page','post_title'=>'It','post_status'=>'publish','post_name'=>'it')));$n=$p->post_name;wp_delete_post($p->ID,true);return $n;`) !== 'it');

  // ---------------------------------------------------------------- Translating.
  let saved = translate(ids.about, 'it', { About: 'Chi siamo', 'We are a family.': 'Siamo una famiglia.' }, {});
  check('saved for later', saved.state === 'review' && php(`return get_post_status(${saved.post});`) === 'draft', JSON.stringify(saved));
  check('a draft is not online', (await see('/it/chi-siamo/')).status === 404);
  const preview = php(`return get_preview_post_link(${saved.post});`);
  let r = await admin.follow(await see(preview, admin));
  check('who writes can see it before', r.status === 200 && r.text.includes('Siamo una famiglia.') && r.text.includes('<html lang="it-IT"'), `${preview} ${r.status} ${r.text.match(/<html[^>]*>/)}`);
  check('visitors can’t, not even with that address', !(await guest.follow(await see(preview))).text.includes('Siamo una famiglia.'));
  await compare('a draft');
  saved = translate(ids.about, 'it', { About: 'Chi siamo', 'We are a family.': 'Siamo una famiglia.' });
  const about = saved.post;
  check('published', saved.state === 'ready' && php(`return get_permalink(${about});`) === `${url}/it/chi-siamo/`, JSON.stringify(saved) + php(`return get_permalink(${about});`));
  r = await see('/it/chi-siamo/');
  check('the translated page is online', r.status === 200, `${r.status} ${r.to}`);
  has('Italian page', r.text, ['Siamo una famiglia.', '<html lang="it-IT"', `<link rel="alternate" hreflang="en" href="${url}/about/"`, `<link rel="alternate" hreflang="it" href="${url}/it/chi-siamo/"`, `hreflang="x-default" href="${url}/about/"`, `<link rel="canonical" href="${url}/it/chi-siamo/"`], ['We are a family.', 'hreflang="ar"']);
  r = await see('/about/');
  has('English page', r.text, ['We are a family.', '<html lang="en-US"', `hreflang="it" href="${url}/it/chi-siamo/"`], 'Siamo una famiglia');
  check('its old address does not answer without the language', (r = await see('/chi-siamo/')) && (r.status === 404 || r.to === `${url}/it/chi-siamo/`), `${r.status} ${r.to}`);
  check('the English page under /it/ leads home', (r = await see('/it/about/')) && [301, 302, 404].includes(r.status) && r.to !== `${url}/it/about/`, `${r.status} ${r.to}`);
  check('with no slash at the end', (await see('/it/chi-siamo')).to === `${url}/it/chi-siamo/`, (await see('/it/chi-siamo')).to);
  const it = {
    pattern: translate(ids.pattern, 'it', { 'Opening hours': 'Orari', 'Open every day': 'Aperto tutti i giorni' }).post,
    home: translate(ids.home, 'it', { Home: 'Inizio', 'Welcome to the mill': 'Benvenuti al frantoio', 'We make <1>olive oil</1>. <2>About us</2>.': 'Facciamo <1>olio</1>. <2>Chi siamo</2>.', 'Come and see us.': 'Venite a trovarci.' }).post,
    about,
    team: translate(ids.team, 'it', { Team: 'Squadra', 'Anna and Luca': 'Anna e Luca' }).post,
    news: translate(ids.news, 'it', { News: 'Notizie' }).post,
  };
  check('every page has its translation', Object.values(it).every((id) => id > 0), JSON.stringify(it));
  check('a child stays under its parent', php(`return get_permalink(${it.team});`) === `${url}/it/chi-siamo/squadra/`, php(`return get_permalink(${it.team});`));
  check('and opens', (await see('/it/chi-siamo/squadra/')).status === 200);
  r = await see('/it/');
  check('/it/ is the translated home page', r.status === 200, r.status);
  has('Italian home', main(r.text), ['Benvenuti al frantoio', 'Aperto tutti i giorni', `<a href="${url}/it/chi-siamo/">Chi siamo</a>`, '<strong>olio</strong>'], ['Welcome to the mill', 'Open every day']);
  check('/it/ leads nowhere else', !r.to);
  check('it is a home page also for WordPress', /<body class="[^"]*\bhome\b/.test(r.text));
  check('/it leads to /it/', (await see('/it')).to === `${url}/it/`, (await see('/it')).to);
  check('its own address leads to /it/', (await see('/it/inizio/')).to === `${url}/it/`, (await see('/it/inizio/')).to);
  r = await see('/it/notizie/');
  check('the page of the posts opens, still empty', r.status === 200, r.status);
  has('posts page', main(r.text), [], ['First harvest', 'Second harvest']);

  // Categories, tags and posts.
  const terms = php(`$r=array(${NS}save_term(${ids.child},'it',array('name'=>'Autunno')),${NS}save_term(${ids.cat},'it',array('name'=>'Raccolto','description'=>'Tutto sul raccolto')),${NS}save_term(${ids.tag},'it',array('name'=>'Olive')));return array_map(function($t){return is_wp_error($t)?$t->get_error_message():$t;},$r);`);
  check('categories translated, the parent after the child', php(`return get_term_link(${terms[0]},'category');`) === `${url}/it/category/raccolto/autunno/`, JSON.stringify([terms, php(`return get_term_link(${terms[0]},'category');`)]));
  it.first = translate(ids.first, 'it', { 'First harvest': 'Primo raccolto', 'The first olives are here.': 'Le prime olive sono qui.', 'A short summary': 'Un riassunto' }).post;
  it.second = translate(ids.second, 'it', { 'Second harvest': 'Secondo raccolto', 'More olives today.': 'Altre olive oggi.' }).post;
  check('the posts are in the translated categories', php(`return array(wp_get_post_categories(${it.first}),wp_get_post_tags(${it.first},array('fields'=>'ids')));`).flat().join() === `${terms[1]},${terms[2]}`, JSON.stringify(php(`return array(wp_get_post_categories(${it.first}),wp_get_post_tags(${it.first},array('fields'=>'ids')));`)));
  const lists = { '/it/notizie/': 1, '/it/category/raccolto/': 1, '/it/tag/olive/': 0, '/it/2026/01/': 1, '/it/author/admin/': 1, '/it/?s=olive': 1, '/it/feed/': 1, '/it/category/raccolto/feed/': 1 };
  for (const [a, both] of Object.entries(lists)) {
    r = await see(a);
    check(`${a} opens`, r.status === 200, `${r.status} ${r.to}`);
    has(a, main(r.text), ['Primo raccolto', ...(both ? ['Secondo raccolto'] : [])], ['First harvest', 'Second harvest', 'Third harvest']);
  }
  for (const a of ['/news/', '/category/harvest/', '/2026/01/', '/?s=harvest', '/feed/', '/category/harvest/feed/']) has(a, main((await see(a)).text), ['First harvest', 'Second harvest'], ['Primo raccolto', 'Secondo raccolto']);
  r = await see('/category/harvest/');
  has('hreflang of a category', r.text, `hreflang="it" href="${url}/it/category/raccolto/"`);
  has('hreflang of the posts page', (await see('/news/')).text, `hreflang="it" href="${url}/it/notizie/"`);
  has('hreflang of the home', (await see('/')).text, [`hreflang="it" href="${url}/it/"`, `hreflang="x-default" href="${url}/"`]);
  has('no hreflang for a post in one language', (await see('/third-harvest/')).text.split('</head>')[0], [], 'hreflang="it"');
  r = await see('/it/primo-raccolto/');
  has('Italian post', main(r.text), ['Le prime olive sono qui.', `${url}/it/category/raccolto/`], [`${url}/category/harvest/`, 'First harvest']);
  has('the post next to it is Italian too', main(r.text), [], ['Second harvest', 'Third harvest']);
  has('feed', (await see('/it/feed/')).text, ['<language>it-IT</language>', `<link>${url}/it</link>`, 'Primo raccolto']);

  // REST and the sitemap.
  const rest = async (a, who) => JSON.parse((await see(a, who)).text);
  check('REST: the main language', (await rest('/wp-json/wp/v2/posts')).map((p) => p.id).sort().join() === [ids.first, ids.second, ids.third].sort().join());
  check('REST: ?lang=it', (await rest('/wp-json/wp/v2/posts?lang=it')).map((p) => p.id).sort().join() === [it.first, it.second].sort().join());
  check('REST: categories', (await rest('/wp-json/wp/v2/categories?lang=it')).map((t) => t.name).sort().join() === 'Autunno,Raccolto' && !(await rest('/wp-json/wp/v2/categories')).some((t) => t.name === 'Raccolto'), JSON.stringify((await rest('/wp-json/wp/v2/categories?lang=it')).map((t) => t.name)));
  has('sitemap', (await see('/wp-sitemap-posts-page-1.xml')).text, [`<loc>${url}/about/</loc>`, `<loc>${url}/it/chi-siamo/</loc>`, `<loc>${url}/it/</loc>`]);
  has('sitemap of the posts', (await see('/wp-sitemap-posts-post-1.xml')).text, [`<loc>${url}/first-harvest/</loc>`, `<loc>${url}/it/primo-raccolto/</loc>`]);

  // Menus.
  const nav = `<!-- wp:navigation {"ref":${ids.nav}} /-->`;
  const menuPage = php(`return wp_insert_post(array('post_type'=>'page','post_status'=>'publish','post_title'=>'Menu','post_content'=>wp_slash(${j(nav)})));`);
  const menuIt = translate(menuPage, 'it', { Menu: 'Menù' });
  php(`${NS}save_text('About','Chi siamo','menu','it');${NS}save_text('Our shop','Il negozio','menu','it');${NS}save_text('The Mill','Il Frantoio','site','it');${NS}save_text('Oil since 1912','Olio dal 1912','site','it');return 1;`);
  r = await see(php(`return get_permalink(${menuIt.post});`));
  const nav1 = main(r.text).match(/<nav[\s\S]*?<\/nav>/g)?.find((n) => n.includes('Il negozio')) ?? main(r.text);
  has('menu in Italian', nav1, [`href="${url}/it/chi-siamo/"`, 'Chi siamo', 'Il negozio', 'https://example.com/shop'], ['Contact us']);
  has('the name of the site in Italian', r.text, ['Il Frantoio'], ['Oil since 1912']);
  has('the switcher in the menu', nav1, [`href="${url}/menu/"`, 'English', 'aria-current']);
  r = await see('/menu/');
  has('menu in English', main(r.text), ['Contact us', 'Our shop', `href="${url}/about/"`], ['Il negozio']);
  php(`${NS}settings()->update(array('untranslated'=>'keep'));return 1;`);
  has('a page without translation can stay in the menu', main((await see(php(`return get_permalink(${menuIt.post});`))).text), ['Contact us', `${url}/contact/`]);
  php(`${NS}settings()->update(array('untranslated'=>'hide'));return 1;`);
  const classic = php(`$m=wp_create_nav_menu('Test');foreach(array(${ids.about},${ids.contact}) as $p)wp_update_nav_menu_item($m,0,array('menu-item-object-id'=>$p,'menu-item-object'=>'page','menu-item-type'=>'post_type','menu-item-status'=>'publish'));wp_update_nav_menu_item($m,0,array('menu-item-title'=>'Our shop','menu-item-url'=>'https://example.com/shop','menu-item-type'=>'custom','menu-item-status'=>'publish'));wp_update_nav_menu_item($m,0,array('menu-item-title'=>'Languages','menu-item-url'=>'#openplug-languages','menu-item-type'=>'custom','menu-item-status'=>'publish'));return $m;`);
  writeFileSync(`${path}/wp-content/mu-plugins/openplug-test-menu.php`, `<?php add_shortcode('test_menu',function(){return wp_nav_menu(array('menu'=>${classic},'echo'=>false,'container'=>false));});`);
  const classicPage = php(`return wp_insert_post(array('post_type'=>'page','post_status'=>'publish','post_title'=>'Classic menu','post_content'=>'[test_menu]'));`);
  const classicIt = translate(classicPage, 'it', { 'Classic menu': 'Menù classico' }).post;
  r = main((await see(php(`return get_permalink(${classicIt});`))).text);
  has('classic menu in Italian', r, [`<a href="${url}/it/chi-siamo/">Chi siamo</a>`, 'Il negozio', '>English</a>', `${url}/classic-menu/`], ['Contact', '#openplug-languages']);
  has('classic menu in English', main((await see('/classic-menu/')).text), [`<a href="${url}/about/">About</a>`, 'Contact', 'Italiano'], ['#openplug-languages']);

  // Right to left, and a language that is hidden.
  const ar = translate(ids.about, 'ar', { About: 'من نحن', 'We are a family.': 'نحن عائلة.' }).post;
  r = await see(php(`return get_permalink(${ar});`));
  check('Arabic opens, from right to left', r.status === 200 && /<html dir="rtl" lang="ar"/.test(r.text) && r.text.includes('نحن عائلة'), `${r.status} ${r.to} ${r.text.match(/<html[^>]*>/)}`);
  php(`${NS}show_language('ar',false);return 1;`);
  check('hidden: visitors find nothing', (await see(new URL(php(`return get_permalink(${ar});`)).pathname)).status === 404);
  check('hidden: who writes sees it', (await see(new URL(php(`return get_permalink(${ar});`)).pathname, admin)).status === 200);
  has('hidden: no hreflang', (await see('/about/')).text, 'hreflang="it"', 'hreflang="ar"');
  has('hidden: not in the sitemap', (await see('/wp-sitemap-posts-page-1.xml')).text, '/it/chi-siamo/', '/ar/');
  check('hidden: not in REST', !(await rest('/wp-json/wp/v2/pages?per_page=100')).some((p) => p.id === ar) && ![200].includes((await see(`/wp-json/wp/v2/pages/${ar}`)).status));
  check('hidden: not in the search', !main((await see('/?s=' + encodeURIComponent('عائلة'))).text).includes('نحن عائلة'));
  php(`${NS}show_language('ar',true);return 1;`);
  check('shown again', (await see(new URL(php(`return get_permalink(${ar});`)).pathname)).status === 200);

  // The first pages look as before, but for what we add.
  has('English home after all this', main((await see('/')).text), ['Welcome to the mill', 'Open every day', `${url}/about/`], ['Benvenuti', '/it/chi-siamo']);
  for (const a of ['/about/team/', '/contact/', '/tag/olives/', '/category/harvest/autumn/', '/nothing-here/']) { r = await guest.open(a); check(`${a} answers as before`, r.status === before[a][0] && r.to === before[a][1], `${r.status} ${r.to}`); }

  // ---------------------------------------------------------------- The original changes.
  const edit = (id, data) => php(`$r=wp_update_post(wp_slash(array('ID'=>${id})+${j(data)}),true);return is_wp_error($r)?$r->get_error_message():$r;`);
  const A = (...bodies) => ({ post_content: bodies.map(P).join('\n\n') });
  edit(ids.about, A('We are a family.', 'We work together.'));
  let w = words(ids.about, 'it');
  check('a new sentence: the page is marked, and stays online as it was', w.state === 'changed' && w.list.map((s) => s.state).join() === 'done,done,new' && content(about) === P('Siamo una famiglia.'), JSON.stringify(w));
  has('visitors still see the old Italian page', (await see('/it/chi-siamo/')).text, 'Siamo una famiglia.', 'We work together');
  let refused = translate(ids.about, 'it', { About: 'Chi siamo', 'We are a family.': 'Siamo una famiglia.', 'We work together.': '' });
  check('publishing with a sentence missing says so', refused === 'openplug_missing', JSON.stringify(refused));
  check('and nothing is half translated online', content(about) === P('Siamo una famiglia.'), content(about));
  translate(ids.about, 'it', { About: 'Chi siamo', 'We are a family.': 'Siamo una famiglia.', 'We work together.': 'Lavoriamo insieme.' });
  check('the new sentence is online', content(about) === `${P('Siamo una famiglia.')}\n\n${P('Lavoriamo insieme.')}`, content(about));
  edit(ids.about, A('We work together!', 'We are a big family.'));
  w = words(ids.about, 'it');
  check('changed and moved sentences are recognised one by one', w.state === 'changed' && w.list.map((s) => `${s.translation}/${s.state}/${s.was}`).join('|') === 'Chi siamo/done/|Lavoriamo insieme./changed/We work together.|Siamo una famiglia./changed/We are a family.', JSON.stringify(w.list));
  check('the page follows the new order, with the translations there are', content(about) === `${P('Lavoriamo insieme.')}\n\n${P('Siamo una famiglia.')}`, content(about));
  const key = w.list[2].key;
  php(`return ${NS}save_translation(${ids.about},'it',array('${w.list[1].key}'=>'Lavoriamo insieme!'),array('publish'=>true,'checked'=>array('${key}')));`);
  check('one rewritten, one said to be still right', words(ids.about, 'it').state === 'ready', JSON.stringify(words(ids.about, 'it')));
  edit(ids.about, { post_content: `<!-- wp:group {"backgroundColor":"accent"} -->\n<div class="wp-block-group has-accent-background-color has-background">${P('We work together!')}\n\n${P('We are a big family.')}</div>\n<!-- /wp:group -->` });
  check('a change of layout only: the translation follows by itself', words(ids.about, 'it').state === 'ready' && content(about).includes('has-accent-background-color') && content(about).includes('Lavoriamo insieme!'), content(about));
  edit(ids.about, A('We work together!'));
  check('a sentence taken away goes away', content(about) === P('Lavoriamo insieme!'), content(about));
  edit(ids.about, A('We work together!', 'We are a big family.'));
  check('and comes back with its translation', content(about) === `${P('Lavoriamo insieme!')}\n\n${P('Siamo una famiglia.')}` && words(ids.about, 'it').state === 'ready', content(about));
  php(`return ${NS}save_translation(${ids.about},'it',array('${key}'=>'Siamo una famiglia numerosa.'));`);
  w = words(ids.about, 'it');
  check('saved for later on a page online: it waits', w.waiting && w.state === 'waiting' && !content(about).includes('numerosa'), JSON.stringify(w));
  edit(ids.about, { post_title: 'About us' });
  check('a change of the original does not publish what waits', !content(about).includes('numerosa') && php(`return get_the_title(${about});`) === 'Chi siamo');
  translate(ids.about, 'it', { 'About us': 'Chi siamo', 'We work together!': 'Lavoriamo insieme!', 'We are a big family.': 'Siamo una famiglia numerosa.' });
  check('the same words for a changed title are not a yes', words(ids.about, 'it').state === 'changed');
  php(`return ${NS}save_translation(${ids.about},'it',array(),array('publish'=>true,'checked'=>array('${words(ids.about, 'it').list[0].key}')));`);
  check('Publish puts it online', content(about).includes('numerosa') && words(ids.about, 'it').state === 'ready');
  check('the original is never touched', content(ids.about) === A('We work together!', 'We are a big family.').post_content);
  check('the other language waits its turn', words(ids.about, 'ar').list.length === 3 && words(ids.about, 'ar').state === 'changed');
  check('a sentence that is not there any more is kept aside', php(`$r=${NS}save_translation(${ids.about},'it',array('0123456789abcdef-1'=>'Testo scritto a lungo'));$l=${NS}read_link(${ids.about},'it');return array($r['unplaced'],strpos(serialize($l['spare']),'Testo scritto a lungo')!==false);`).join() === '1,true');
  // Marks left out, signs that are not ours, code.
  edit(ids.contact, A('Read <a href="https://example.com">our guide</a> and <em>call</em>.'));
  let hard = php(`$p=${NS}open_translation(${ids.contact},'it');return ${NS}save_translation(${ids.contact},'it',array($p['sentences'][0]['key']=>'Contatti',$p['sentences'][1]['key']=>'<2>Chiama</2> <script>alert(1)</script> <b>x</b> & <9>y</9>'),array('publish'=>true));`);
  check('a link left out is said', Object.values(hard.lost ?? {}).length === 1, JSON.stringify(hard));
  check('nobody can write code in a sentence', !/<script|<b>/.test(content(hard.post)) && content(hard.post).includes('<em>Chiama</em>') && content(hard.post).includes('&lt;script&gt;'), content(hard.post));
  const contact = hard.post;

  // ---------------------------------------------------------------- Changed in the editor of WordPress.
  edit(it.team, { post_content: P('Anna e Luca, dal 1984') });
  w = words(ids.team, 'it');
  check('words changed in the editor are taken as translation', w.mode === 'follows' && w.list[1].translation === 'Anna e Luca, dal 1984', JSON.stringify(w));
  edit(it.team, { post_content: `${P('Anna e Luca, dal 1984')}\n\n${P('E il cane.')}` });
  w = words(ids.team, 'it');
  check('a paragraph more: the page goes on its own', w.mode === 'own', JSON.stringify(w));
  edit(ids.team, A('Anna, Luca and Maria'));
  check('and the original does not touch it any more', content(it.team).includes('E il cane.') && words(ids.team, 'it').state === 'changed', content(it.team));
  check('it can be marked as up to date', php(`${NS}mark_as_seen(${it.team});return ${NS}state_in(${ids.team},'it');`) === 'ready');
  let look = php(`$l=${NS}look_before_attach(${it.team});return array($l['same'],$l['texts']);`);
  check('before following again it says what goes away', look[0] === false && look[1].includes('E il cane.'), JSON.stringify(look));
  const revision = php(`$r=${NS}attach_translation(${it.team});return is_wp_error($r)?$r->get_error_message():$r;`);
  check('following again: the old page is a revision', revision > 0 && content(revision).includes('E il cane.') && words(ids.team, 'it').mode === 'follows', JSON.stringify([revision, words(ids.team, 'it')]));
  check('without revisions it refuses, and changes nothing', php(`$c=${NS}start_on_its_own(${ids.second},'ar');wp_update_post(array('ID'=>$c,'post_content'=>'Altro testo'));add_filter('wp_revisions_to_keep','__return_zero');foreach(wp_get_post_revisions($c) as $r)wp_delete_post_revision($r->ID);$r=${NS}attach_translation($c);return is_wp_error($r)&&get_post($c)->post_content==='Altro testo';`));
  php(`${NS}detach_translation(${it.team});return 1;`);
  check('back without losing anything', content(it.team).includes('E il cane.'), content(it.team));

  // Who may do it.
  const users = php(`$r=array();foreach(array('contributor','author','subscriber') as $role)$r[$role]=wp_insert_user(array('user_login'=>'t_'.$role,'user_pass'=>'x','user_email'=>$role.'@example.test','role'=>$role));return $r;`);
  for (const [role, id] of Object.entries(users)) check(`${role} can't translate a page of another`, php(`wp_set_current_user(${id});$r=${NS}save_translation(${ids.about},'it',array(),array('publish'=>true));return is_wp_error($r)?$r->get_error_code():'';`) === 'openplug_forbidden');
  const contributed = php(`$i=wp_insert_post(array('post_title'=>'Mine','post_content'=>'My text','post_status'=>'draft','post_author'=>${users.contributor}));wp_set_current_user(${users.contributor});$p=${NS}open_translation($i,'it');$r=${NS}save_translation($i,'it',array($p['sentences'][0]['key']=>'Mio',$p['sentences'][1]['key']=>'Il mio testo'),array('publish'=>true));$own=${NS}version_in($i,'it');return array(is_wp_error($r)?$r->get_error_code():'',get_post_status($own));`);
  check('who can’t publish leaves it for review', contributed.join() === 'openplug_pending,pending', contributed);
  const dangerous = `<!-- wp:html -->\n<iframe src="https://example.com/map"></iframe><script>var a = 1 < 2 && "x";</script>\n<!-- /wp:html -->\n\n${P('Where we are')}`;
  const map = php(`return wp_insert_post(wp_slash(array('post_type'=>'post','post_status'=>'publish','post_title'=>'Map','post_author'=>${users.author},'post_content'=>${j(dangerous)})));`);
  const mapIt = php(`wp_set_current_user(${users.author});kses_init();$p=${NS}open_translation(${map},'it');$t=array();foreach($p['sentences'] as $s)$t[$s['key']]='IT '.$s['original'];$r=${NS}save_translation(${map},'it',$t,array('publish'=>true));return is_wp_error($r)?$r->get_error_message():$r['post'];`);
  check('an author translating does not lose the map of the page', content(mapIt) === dangerous.replace('Where we are', 'IT Where we are'), content(mapIt) ?? mapIt);

  // ---------------------------------------------------------------- Forms of the dashboard.
  answer = await admin.open(`${page}&translate=${ids.news}&to=it`);
  has('the form of a page', answer.text, ['News', 'value="notizie"', 'Notizie']);
  let fields = form(answer.text, 'openplug_translations_save');
  const field = fields.find(([k]) => k.startsWith('texts['))[0];
  answer = await admin.follow(await admin.post('/wp-admin/admin-post.php', fields.map(([k, v]) => [k, k === field ? 'Le nostre notizie "nuove" \\ <ok>' : v]).concat([['publish', '1']])));
  has('saving from the form', answer.text, ['Published: “']);
  check('signs and slashes arrive as written', php(`return get_post(${it.news})->post_title;`) === 'Le nostre notizie "nuove" \\ &lt;ok&gt;', php(`return get_post(${it.news})->post_title;`));
  answer = await admin.open(`${page}&translate=${ids.news}&to=it`);
  check('opened and saved again nothing changes', (await admin.post('/wp-admin/admin-post.php', form(answer.text, 'openplug_translations_save').concat([['publish', '1']]))).status === 302 && php(`return get_post(${it.news})->post_title;`) === 'Le nostre notizie "nuove" \\ &lt;ok&gt;', php(`return get_post(${it.news})->post_title;`));
  answer = await admin.open(`${page}&translate=${ids.first}&to=it`);
  has('categories are on the form of the post', answer.text, ['Harvest', 'value="Raccolto"']);
  for (const a of [`${page}&translate=${ids.team}&to=it`, `${page}&translate=999999&to=it`, `${page}&translate=${ids.about}&to=xx`, `${page}&tab=texts`, `${page}&tab=settings&leave=1`, '/wp-admin/edit.php?post_type=page', '/wp-admin/plugins.php']) check(`${a} opens`, (r = await see(a, admin)).status === 200 && r.text.includes('id="wpfooter"'), r.status);
  has('Deactivate asks first', (await admin.open('/wp-admin/plugins.php')).text, 'tab=settings&#038;leave=1');
  for (const action of ['add', 'files', 'show', 'order', 'remove', 'save', 'own', 'detach', 'attach', 'seen', 'texts', 'unpark', 'leave', 'trash']) {
    check(`${action} without nonce`, [400, 403].includes((r = await admin.post('/wp-admin/admin-post.php', { action: `openplug_translations_${action}`, to: 'it', id: ids.about })).status), r.status);
  }

  // Language files: only after a yes, only the language and the version.
  php(`delete_option('openplug_test_http');return 1;`);
  answer = await send(settings, 'files');
  const asked = php(`return get_option('openplug_test_http',array());`);
  check('files: it asks WordPress.org and nobody else', asked.length > 0 && asked.every(([a]) => /^https?:\/\/(api|downloads)\.wordpress\.org\//.test(a)), JSON.stringify(asked));
  has('files that don’t arrive are said, and nothing breaks', answer.text, 'did not arrive');

  // ---------------------------------------------------------------- What the other plugins ask.
  const told = php(`return array(apply_filters('openplug_languages',array()),apply_filters('openplug_language_of','',${about},'post'),apply_filters('openplug_translations_of',array(),${ids.about},'post'),apply_filters('openplug_language_of','',${terms[1]},'term'));`);
  check('the shared questions about languages', Object.keys(told[0]).join() === 'en,it,ar' && told[1] === 'it' && told[2].en === ids.about && told[2].it === about && told[3] === 'it', JSON.stringify(told));

  // A post copied, trashed, deleted.
  check('the last online page of a language goes: visitors don’t see the language', php(`wp_trash_post(${ar});return ${NS}other_languages()['ar']['live'];`) === 0);
  check('it comes back from the Trash with its link', php(`wp_untrash_post(${ar});wp_publish_post(${ar});return array(${NS}version_in(${ids.about},'ar'),${NS}other_languages()['ar']['live']);`).join() === `${ar},1`);
  php(`wp_trash_post(${ids.third});return 1;`);
  php(`$p=${NS}open_translation(${ids.second},'it');wp_delete_post(${it.second},true);return 1;`);
  check('a translation deleted for good leaves no link', php(`return ${NS}version_in(${ids.second},'it');`) === 0);
  it.second = translate(ids.second, 'it', { 'Second harvest': 'Secondo raccolto' }).post;
  php(`wp_delete_post(${ids.second},true);return 1;`);
  check('the original deleted: its translation stays online, on its own', php(`return array(get_post_status(${it.second}),${NS}post_language(${it.second}));`).join() === 'publish,it' && (await see('/it/secondo-raccolto/')).status === 200);
  has('trashing an original says that the translation is online', (php(`wp_trash_post(${ids.first});return 1;`), (await admin.open(`/wp-admin/edit.php?trashed=1&ids=${ids.first}`)).text), ['still online in: Italiano', 'Move the translations to the Trash too']);
  php(`wp_untrash_post(${ids.first});wp_publish_post(${ids.first});return 1;`);

  // Without pretty addresses.
  php(`global $wp_rewrite;$wp_rewrite->set_permalink_structure('');flush_rewrite_rules();return 1;`);
  const plain = php(`return get_permalink(${about});`);
  check('plain addresses', plain === `${url}/?page_id=${about}&lang=it` || plain.includes('lang=it'), plain);
  has('they open', (await see(plain)).text, ['Lavoriamo insieme!', '<html lang="it-IT"'], 'We work together');
  has('the home too', (await see('/?lang=it')).text, 'Benvenuti al frantoio');
  has('and the main one', (await see('/')).text, 'Welcome to the mill');
  php(`global $wp_rewrite;$wp_rewrite->set_permalink_structure('/%postname%/');return 1;`);
  wp('rewrite', 'flush'); // Another process: this one has no rules for the categories.

  check('and back', (await see('/it/category/raccolto/')).status === 200 && (await see('/category/harvest/')).status === 200);

  // Home with the latest posts, instead of a page.
  php(`update_option('show_on_front','posts');return 1;`);
  r = await see('/it/');
  has('a home with the latest posts', main(r.text), ['Primo raccolto'], ['First harvest']);
  has('and the main one', main((await see('/')).text), ['First harvest'], ['Primo raccolto']);
  php(`update_option('sticky_posts',array(${ids.first}));return 1;`);
  has('a post kept at the top, in its language', main((await see('/it/')).text), ['Primo raccolto'], ['First harvest']);
  php(`update_option('sticky_posts',array(${it.first}));return 1;`);
  has('and not among the others', main((await see('/')).text), ['First harvest'], ['Primo raccolto']);
  php(`update_option('sticky_posts',array());update_option('show_on_front','page');return 1;`);

  // ---------------------------------------------------------------- A language goes, and comes back.
  const online = php(`return array_keys(${NS}online_pages('it'));`).map(Number).sort();
  const texts = php(`global $wpdb;return $wpdb->get_results("SELECT * FROM {$wpdb->prefix}openplug_translations_links ORDER BY id",ARRAY_A);`);
  check('taking a language away says how many pages', php(`return ${NS}remove_language('it');`) === online.length);
  check('its pages are drafts', online.every((id) => php(`return get_post_status(${id});`) === 'draft'));
  check('and visitors find nothing', (await see('/it/chi-siamo/')).status === 404);
  has('they don’t mix with the main language', main((await see('/?s=olive')).text), [], ['Primo raccolto']);
  check('the language comes back, with its pages still drafts', php(`${NS}add_language('it_IT');return array(${NS}post_language(${about}),get_post_status(${about}),${NS}version_in(${ids.about},'it'));`).join() === `it,draft,${about}`);
  check('one button puts them online again, only those', php(`return ${NS}unpark_pages();`) === online.length && JSON.stringify(php(`return array_keys(${NS}online_pages('it'));`).map(Number).sort()) === JSON.stringify(online));
  check('links and sentences are the same', JSON.stringify(php(`global $wpdb;return $wpdb->get_results("SELECT * FROM {$wpdb->prefix}openplug_translations_links ORDER BY id",ARRAY_A);`)) === JSON.stringify(texts));
  check('the page opens as before', (await see('/it/chi-siamo/')).status === 200);

  // ---------------------------------------------------------------- A big site: queries and time.
  const speed = php(`
    global $wpdb;set_time_limit(0);$many=5000;$now='2025-06-01 10:00:00';$it=${NS}other_languages()['it']['term'];$ar=${NS}other_languages()['ar']['term'];
    $first=(int)$wpdb->get_var("SELECT MAX(ID) FROM $wpdb->posts")+1;$n=0;$cat=get_term(${ids.cat})->term_taxonomy_id;
    foreach(array(0,$it,$ar) as $k=>$term){$rows=array();$rel=array();$links=array();
      for($i=0;$i<$many;$i++){$id=$first+$n++;$d=date('Y-m-d H:i:s',strtotime($now)-$i*3600);$rows[]="($id,1,'$d','$d','Text of the post number $i','Post $i','','publish','p-$k-$i','$d','$d','post','','','')";if($term)$rel[]="($id,$term)";$rel[]="($id,$cat)";
        if($term)$links[]="('post',".($first+$i).",$id,'".($k===1?'it':'ar')."','follows',2,0,0,0,'','[]','[]','$now')";}
      foreach(array_chunk($rows,1000) as $c)$wpdb->query("INSERT INTO $wpdb->posts (ID,post_author,post_date,post_date_gmt,post_content,post_title,post_excerpt,post_status,post_name,post_modified,post_modified_gmt,post_type,to_ping,pinged,post_content_filtered) VALUES ".implode(',',$c));
      foreach(array_chunk($rel,1000) as $c)$wpdb->query("INSERT INTO $wpdb->term_relationships (object_id,term_taxonomy_id) VALUES ".implode(',',$c));
      foreach(array_chunk($links,1000) as $c)$wpdb->query("INSERT INTO {$wpdb->prefix}openplug_translations_links (kind,original_id,object_id,language,mode,total,missing,changed,waiting,print,sentences,spare,updated) VALUES ".implode(',',$c));
    }
    $wpdb->query("ANALYZE TABLE $wpdb->posts,$wpdb->term_relationships");wp_cache_flush();
    $time=function($code,$args){$best=9;for($i=0;$i<3;$i++){wp_cache_flush();get_option('x');$q=new WP_Query();$t=microtime(true);$q->query($args+array('${'openplug_lang'}'=>$code,'suppress_filters'=>false));$best=min($best,microtime(true)-$t);}return array(round($best*1000,1),count($q->posts),(int)$q->found_posts);};
    $r=array('error'=>$wpdb->last_error);
    foreach(array('list'=>array('posts_per_page'=>10),'category'=>array('cat'=>${ids.cat},'posts_per_page'=>10),'search'=>array('s'=>'number 49','posts_per_page'=>10),'page 400'=>array('paged'=>400,'posts_per_page'=>10)) as $name=>$args)$r[$name]=array('all'=>$time('all',$args),'en'=>$time('en',$args),'it'=>$time('it',$name==='category'?array('cat'=>${terms[1]})+$args:$args));
    return $r;`);
  console.log(`  15,000 posts in three languages, milliseconds: ${JSON.stringify(speed)}`);
  check('a big site stays fast', speed.error === '' && ['list', 'category', 'search', 'page 400'].every((n) => speed[n].en[0] < Math.max(60, speed[n].all[0] * 2.5) && speed[n].it[0] < Math.max(60, speed[n].all[0] * 2.5)) && speed.list.en[2] >= 5000 && speed.list.en[2] < 5010, JSON.stringify(speed));
  // The same visits, with and without us. The number of queries is printed by a small plugin of the test.
  writeFileSync(`${path}/wp-content/mu-plugins/openplug-test-count.php`, "<?php add_action('shutdown',function(){global $wpdb;if(!defined('WP_CLI'))echo '<!--queries:'.$wpdb->num_queries.'-->';},0);");
  const queries = async (a) => { await guest.open(a); return Number((await guest.open(a)).text.match(/<!--queries:(\d+)-->/)?.[1]); };
  const count = {};
  for (const a of ['/', '/about/', '/category/harvest/', '/menu/', '/it/', '/it/chi-siamo/', '/it/category/raccolto/']) count[a] = await queries(a);
  wp('plugin', 'deactivate', 'openplug-translations');
  for (const a of ['/', '/about/', '/category/harvest/', '/menu/']) count[`without ${a}`] = await queries(a);
  wp('plugin', 'activate', 'openplug-translations');
  console.log(`  queries: ${JSON.stringify(count)}`);
  check('few queries more for a visit', ['/', '/about/', '/category/harvest/', '/menu/'].every((a) => count[a] - count[`without ${a}`] <= (a === '/category/harvest/' ? 9 : 8)), JSON.stringify(count));

  // ---------------------------------------------------------------- Leaving.
  php(`global $wpdb;$wpdb->query("DELETE FROM $wpdb->posts WHERE post_name LIKE 'p-_-%'");$wpdb->query("DELETE r FROM $wpdb->term_relationships r LEFT JOIN $wpdb->posts p ON p.ID=r.object_id WHERE p.ID IS NULL AND r.term_taxonomy_id IN (SELECT term_taxonomy_id FROM $wpdb->term_taxonomy WHERE taxonomy IN ('category','openplug_language'))");$wpdb->query("DELETE FROM {$wpdb->prefix}openplug_translations_links WHERE sentences='[]' AND kind='post'");wp_cache_flush();return 1;`);
  const all = () => php(`global $wpdb;return array($wpdb->get_results("SELECT ID,post_status,post_content,post_title,post_name FROM $wpdb->posts WHERE post_type NOT IN ('revision') ORDER BY ID",ARRAY_A));`);
  const kept = all();
  wp('plugin', 'deactivate', 'openplug-translations');
  check('turned off for a moment: nothing changes', JSON.stringify(all()) === JSON.stringify(kept));
  wp('plugin', 'activate', 'openplug-translations');
  check('turned on again: everything is there', (await see('/it/chi-siamo/')).status === 200);
  const online2 = php(`return count(${NS}online_pages());`);
  r = await send(`${settings}&leave=1`, 'leave');
  check('leaving: translated pages are drafts, and the plugin is off', php(`return array(is_plugin_active('openplug-translations/openplug-translations.php'),get_post_status(${about}),get_post_status(${ids.about}));`).join() === ',draft,publish'.replace(/^/, 'false') || JSON.stringify(php(`return array(is_plugin_active('openplug-translations/openplug-translations.php'),get_post_status(${about}),get_post_status(${ids.about}));`)) === '[false,"draft","publish"]', r.status);
  has('the site is only in the main language', main((await see('/?s=olive')).text), ['First harvest'], ['Primo raccolto']);
  check('no visitor sees a translated page', (await see('/chi-siamo/')).status === 404);
  wp('plugin', 'activate', 'openplug-translations');
  answer = await admin.open(page);
  has('coming back, one button', answer.text, `Put ${online2} pages back online`);
  has('and they are online', (await send(page, 'unpark')).text, 'online again');
  check('the page is there', (await see('/it/chi-siamo/')).status === 200);

  // Uninstalled: tables, options and hidden taxonomies go, the pages stay as drafts.
  const work = php(`global $wpdb;return $wpdb->get_col("SELECT object_id FROM {$wpdb->prefix}openplug_translations_links WHERE kind='post'");`).map(Number);
  const mine = php(`return array_map(function($i){return get_post($i)->post_content;},${j(work)});`);
  const left = uninstall('openplug-translations');
  check('nothing of ours is left', left.length === 0, left);
  const after = php(`global $wpdb;return array(array_map(function($i){return get_post($i)->post_status;},${j(work)}),array_map(function($i){return get_post($i)->post_content;},${j(work)}),(int)$wpdb->get_var("SELECT COUNT(*) FROM $wpdb->term_taxonomy WHERE taxonomy LIKE 'openplug%'"),(int)$wpdb->get_var("SELECT COUNT(*) FROM $wpdb->term_relationships r LEFT JOIN $wpdb->term_taxonomy t ON t.term_taxonomy_id=r.term_taxonomy_id WHERE t.term_taxonomy_id IS NULL"));`);
  check('translated pages stay, as drafts, with every word', work.length > 5 && after[0].every((s) => ['draft', 'pending', 'trash'].includes(s)) && JSON.stringify(after[1]) === JSON.stringify(mine), JSON.stringify(after[0]));
  check('no hidden taxonomy, no loose ends', after[2] === 0 && after[3] === 0, JSON.stringify(after.slice(2)));
  for (const a of ['/', '/about/', '/news/', '/category/harvest/']) {
    r = await see(a);
    has(`${a} after we are gone`, main(r.text), [], ['Primo raccolto', 'Chi siamo', 'Benvenuti']);
    check(`${a} opens`, r.status === 200, `${r.status} ${r.to}`);
  }
} finally {
  rmSync(mock, { force: true });
  for (const name of ['menu', 'count']) rmSync(`${path}/wp-content/mu-plugins/openplug-test-${name}.php`, { force: true });
}
finish('translations');
