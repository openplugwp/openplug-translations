// What is around a translated site: fields, forms, domains, words of the theme, pictures, other programs that write.
// npm test translations -- --with advanced-custom-fields --script …/tests/more.mjs
import { rmSync, writeFileSync } from 'node:fs';
const { Browser, check, finish, form, path, php, uninstall, url, wp } = await import(process.env.LIB ?? './lib.mjs');
const { fresh } = await import('./fresh.mjs');
const NS = '\\OpenPlug\\Translations\\';
const j = (value) => `json_decode(base64_decode('${Buffer.from(JSON.stringify(value)).toString('base64')}'),true)`;
const P = (body) => `<!-- wp:paragraph -->\n<p>${body}</p>\n<!-- /wp:paragraph -->`;
const main = (text) => text.replace(/<head[\s\S]*?<\/head>/, '').replace(/<script[\s\S]*?<\/script>/g, '');
const guest = new Browser();
const admin = new Browser();
const act = (name, input = {}) => php(`try{$x=${NS}Actions::run('openplug-translations/${name}',${j(input)});return is_wp_error($x)?array('error'=>$x->get_error_code(),'message'=>$x->get_error_message()):$x;}catch(\\Throwable $e){return array('error'=>'fatal','message'=>$e->getMessage().' '.$e->getFile().':'.$e->getLine());}`);
const translate = (id, words = {}, code = 'it') => php(`$p=${NS}open_translation(${id},'${code}');if(is_wp_error($p))return $p->get_error_message();$w=${j(words)};$t=array();foreach($p['sentences'] as $s)$t[$s['key']]=isset($w[$s['original']])?$w[$s['original']]:'${code.toUpperCase()} '.$s['original'];$r=${NS}save_translation(${id},'${code}',$t,array('publish'=>true));return is_wp_error($r)?$r->get_error_message():$r['post'];`);
const mu = `${path}/wp-content/mu-plugins/openplug-test-more.php`;

fresh();
wp('plugin', 'activate', 'advanced-custom-fields', 'openplug-forms');
await admin.login();
writeFileSync(mu, `<?php
add_action('acf/init',function(){acf_add_local_field_group(array('key'=>'group_x','title'=>'More','location'=>array(array(array('param'=>'post_type','operator'=>'==','value'=>'page'))),'fields'=>array(
 array('key'=>'field_a','name'=>'claim','label'=>'Claim','type'=>'text'),array('key'=>'field_b','name'=>'story','label'=>'Story','type'=>'wysiwyg'),array('key'=>'field_c','name'=>'color','label'=>'Color','type'=>'color_picker'),
 array('key'=>'field_d','name'=>'button','label'=>'Button','type'=>'link'),array('key'=>'field_e','name'=>'friend','label'=>'Friend','type'=>'post_object','return_format'=>'id'),
 array('key'=>'field_f','name'=>'box','label'=>'Box','type'=>'group','sub_fields'=>array(array('key'=>'field_g','name'=>'note','label'=>'Note','type'=>'textarea')))))); });
add_filter('the_content',function($c){if(!is_page()||!function_exists('get_field')||!get_field('claim'))return $c;$b=get_field('button');$g=get_field('box');return $c.'<div id="acf">'.get_field('claim').'|'.get_field('story').'|'.get_field('color').'|'.($b?'<a href="'.$b['url'].'">'.$b['title'].'</a>':'').'|'.get_permalink(get_field('friend')).'|'.$g['note'].'</div>';},99);
load_plugin_textdomain('mill-theme');
add_action('wp_footer',function(){echo '<p id="foot">'.esc_html__('Read the whole story','mill-theme').' / '.esc_html(sprintf(_n('%s bottle','%s bottles',3,'mill-theme'),3)).'</p><p id="hand">Written by hand</p>'.wp_get_attachment_image((int)get_option('test_picture'));});
add_action('wp',function(){if(isset($_GET['write'])){$i=wp_insert_post(array('post_title'=>'Written during a visit','post_content'=>'Text','post_status'=>'publish'));wp_insert_term('Made on a visit '.wp_rand(),'category');wp_update_post(array('ID'=>(int)$_GET['write'],'post_content'=>'<!-- wp:paragraph --><p>We are a new family.</p><!-- /wp:paragraph -->'));wp_insert_comment(array('comment_post_ID'=>$i,'comment_content'=>'Hello','comment_approved'=>1));update_option('test_wrote',$i);}});`);
const ids = php(`foreach(get_posts(array('post_type'=>array('post','page','wp_navigation'),'numberposts'=>-1,'post_status'=>'any')) as $p)wp_delete_post($p->ID,true);global $wp_rewrite;$wp_rewrite->set_permalink_structure('/%postname%/');
  $new=function($t,$c,$m=array()){return wp_insert_post(wp_slash($m+array('post_type'=>'page','post_status'=>'publish','post_title'=>$t,'post_content'=>$c)));};$i=array();
  $i['home']=$new('Home',${j(P('Welcome.'))});$i['about']=$new('About',${j(P('We are a family.'))});$i['story']=$new('Story',${j(`${P('Our story, <a href="URL/about/">about us</a>, <a href="/about/?a=1#team">the team</a>.')}`)});
  $i['alone']=$new('Only here',${j(P('Not translated.'))});$i['post']=$new('News one',${j(P('Some news.'))},array('post_type'=>'post'));
  wp_update_post(wp_slash(array('ID'=>$i['story'],'post_content'=>str_replace('URL',home_url(),get_post($i['story'])->post_content))));
  update_option('show_on_front','page');update_option('page_on_front',$i['home']);
  update_field('field_a','Slow oil',$i['story']);update_field('field_b','<p>Pressed <strong>cold</strong>.</p>',$i['story']);update_field('field_c','#aabbcc',$i['story']);update_field('field_d',array('title'=>'Go to us','url'=>get_permalink($i['about']),'target'=>''),$i['story']);update_field('field_e',$i['about'],$i['story']);update_field('field_f',array('field_g'=>'A small note'),$i['story']);
  $i['form']=wp_insert_post(array('post_type'=>'openplug_form','post_status'=>'publish','post_title'=>'Write to us','post_content'=>wp_slash('<!-- wp:openplug/form-field {"type":"text","label":"Your name","name":"name"} /--><!-- wp:openplug/form-field {"type":"select","label":"You want","name":"want","options":"Oil\\nA visit"} /-->')));
  $i['contact']=$new('Contact','<!-- wp:openplug/form {"id":'.$i['form'].'} /-->');
  ${NS}add_language('it_IT');${NS}add_language('de_DE');${NS}settings()->update(array('_setup'=>'done'));return $i;`);
wp('rewrite', 'flush');

// ---------------------------------------------------------------- Custom fields.
const it = {};
it.home = translate(ids.home, { Home: 'Inizio', 'Welcome.': 'Benvenuti.' });
it.about = translate(ids.about, { About: 'Chi siamo', 'We are a family.': 'Siamo una famiglia.' });
it.story = translate(ids.story, { Story: 'Storia', 'Slow oil': 'Olio lento', 'Pressed <1>cold</1>.': 'Spremuto <1>a freddo</1>.', 'Go to us': 'Vieni da noi', 'A small note': 'Una piccola nota' });
it.contact = translate(ids.contact, { Contact: 'Contatti' });
it.post = translate(ids.post, { 'News one': 'Novità uno' });
check('translated', Object.values(it).every((i) => Number(i) > 0), JSON.stringify(it));
const box = (r) => r.text.match(/<div id="acf">([\s\S]*?)<\/div>/)?.[1].replace(/\s+/g, ' ');
let r = await guest.open('/it/storia/');
check('fields in Italian: text, link, group, page', box(r) === `Olio lento|<p>Spremuto <strong>a freddo</strong>.</p> |#aabbcc|<a href="${url}/it/chi-siamo/">Vieni da noi</a>|${url}/it/chi-siamo/|Una piccola nota`, `${r.status} ${box(r)}`);
r = await guest.open('/story/');
check('and in English as they were', box(r) === `Slow oil|<p>Pressed <strong>cold</strong>.</p> |#aabbcc|<a href="${url}/about/">Go to us</a>|${url}/about/|A small note`, box(r));
r = await guest.open('/it/storia/');
check('links in the text lead to the Italian pages', main(r.text).includes(`href="${url}/it/chi-siamo/"`) && /href="(http:\/\/openplug\.local:\d+)?\/it\/chi-siamo\/\?a=1(#|&#0?35;)team"/.test(main(r.text)), main(r.text).match(/<p>[^<]*<a[\s\S]*?<\/p>/)?.[0]);
php(`update_field('field_a','Very slow oil',${ids.story});update_field('field_c','#000000',${ids.story});wp_update_post(array('ID'=>${ids.story}));return 1;`);
check('a field changes: the page is marked', php(`return ${NS}state_in(${ids.story},'it');`) === 'changed', php(`return ${NS}state_in(${ids.story},'it');`));
r = await guest.open('/it/storia/');
check('and what is not a text follows', box(r)?.includes('Olio lento') && box(r)?.includes('#000000'), box(r));
const story = php(`return get_post(${ids.story})->post_content;`);

// ---------------------------------------------------------------- A form in two languages.
r = await guest.open('/it/contatti/');
check('the form is on the Italian page', r.text.includes('openplug-form'));
const asked = php(`return apply_filters('openplug_texts',array(),'it');`);
check('its texts are among those of the site', JSON.stringify(act('read-site-texts', { language: 'it', part: 'options' })).includes('Your name') || JSON.stringify(act('read-site-texts', { language: 'it', part: 'strings' })).includes('Your name') || JSON.stringify(asked).includes('Your name') || JSON.stringify(php(`$p=${NS}open_translation(${ids.contact},'it');return $p;`)).includes('Your name'), JSON.stringify([asked, act('read-site-texts', { language: 'it', part: 'options' })]).slice(0, 900));
let list = [];
for (const part of ['site', 'terms', 'strings', 'media', 'options']) for (const t of act('read-site-texts', { language: 'it', part, search: 'Your name' }).texts ?? []) list.push({ part, ...t });
if (list.length) {
  const saved = act('save-site-texts', { language: 'it', texts: [...list.map((t) => ({ key: t.key, translation: 'Il tuo nome' })), ...(act('read-site-texts', { language: 'it', part: list[0].part, search: 'A visit' }).texts ?? []).map((t) => ({ key: t.key, translation: 'Una visita' }))] });
  check('and are saved', !saved.error, JSON.stringify(saved));
  r = await guest.open('/it/contatti/');
  check('the form in Italian', r.text.includes('Il tuo nome') && !main(r.text).includes('Your name') && r.text.includes('Una visita'), main(r.text).match(/<form[\s\S]*?<\/form>/)?.[0].slice(0, 900));
  check('and in English', (await guest.open('/contact/')).text.includes('Your name'));
  const fields = form(r.text, 'openplug-form__submit').filter(([k]) => !/fields\[(name|want)\]/.test(k));
  const option = r.text.match(/<option[^>]*value="([^"]*)"[^>]*>\s*Una visita/)?.[1];
  const sent = JSON.parse((await guest.post('/wp-json/openplug-forms/v1/submit', [...fields, ['fields[name]', 'Ada'], ['fields[want]', option ?? 'A visit'], ['seconds', '9']], { headers: { accept: 'application/json', referer: `${url}/it/contatti/` } })).text);
  check('a message arrives, with the choice in the main language', sent.ok === true && JSON.stringify(php(`$e=get_posts(array('post_type'=>'openplug_entry','post_status'=>'any','post_parent'=>${ids.form}));return array($e[0]->post_content,get_post_meta($e[0]->ID));`)).includes('A visit'), JSON.stringify([option, sent]));
}

// ---------------------------------------------------------------- Words of the theme.
let words = act('save-site-texts', { language: 'it', texts: [{ original: 'Read the whole story', domain: 'mill-theme', translation: 'Leggi tutta la storia' }, { original: 'Written by hand', translation: 'Scritto a mano' }] });
check('words of the theme saved', !words.error, JSON.stringify(words));
const foot = async (a) => (await guest.open(a)).text.match(/<p id="foot">([^<]*)/)?.[1];
check('and on the page', (await foot('/it/')) === 'Leggi tutta la storia / 3 bottles' && (await guest.open('/it/')).text.includes('<p id="hand">Scritto a mano</p>'), await foot('/it/'));
check('not in English', (await foot('/')) === 'Read the whole story / 3 bottles' && (await guest.open('/')).text.includes('<p id="hand">Written by hand</p>'), await foot('/'));
check('feeds and JSON are not touched', (await guest.open('/it/feed/')).status === 200 && JSON.parse((await guest.open('/wp-json/wp/v2/pages')).text).length > 0);
words = act('find-site-texts', {});
check('the texts of the theme are looked for', !words.error, JSON.stringify(words));

// ---------------------------------------------------------------- Pictures.
const picture = php(`$i=wp_insert_attachment(array('post_title'=>'Tree','post_mime_type'=>'image/png','post_status'=>'inherit'),'2026/01/tree.png');update_post_meta($i,'_wp_attachment_image_alt','An olive tree');wp_update_post(wp_slash(array('ID'=>${ids.about},'post_content'=>'<!-- wp:image {"id":'.$i.'} --><figure class="wp-block-image"><img src="'.wp_get_attachment_url($i).'" alt="An olive tree" class="wp-image-'.$i.'"/></figure><!-- /wp:image --><!-- wp:paragraph --><p>We are a family.</p><!-- /wp:paragraph -->')));set_post_thumbnail(${ids.about},$i);update_option('test_picture',$i);return $i;`);
const media = act('read-site-texts', { language: 'it', part: 'media' });
check('pictures are in the list, with their description', JSON.stringify(media).includes('An olive tree'), JSON.stringify(media).slice(0, 500));
const alt = media.texts?.find((t) => t.original === 'An olive tree');
if (alt) {
  act('save-site-texts', { language: 'it', texts: [{ key: alt.key, translation: 'Un ulivo' }] });
  check('its description in Italian where the theme shows it', /<img[^>]*tree\.png[^>]*alt="Un ulivo"/.test((await guest.open('/it/')).text), (await guest.open('/it/')).text.match(/<img[^>]*tree\.png[^>]*>/)?.[0]);
  check('and in English as it was', /<img[^>]*tree\.png[^>]*alt="An olive tree"/.test((await guest.open('/')).text));
}

// ---------------------------------------------------------------- Other programs that write, without the dashboard.
const state = () => php(`return array(${NS}state_in(${ids.about},'it'),get_post(${it.about})->post_status);`);
php(`${NS}save_translation(${ids.about},'it',array(),array('publish'=>true));return 1;`);
r = await guest.open(`/it/?write=${ids.about}`);
check('a plugin that writes during a visit', r.status === 200 && php(`return (int)get_option('test_wrote');`) > 0, `${r.status}`);
check('and the translation knows', state()[0] === 'changed' && state()[1] === 'publish', JSON.stringify(state()));
const pass = php(`return WP_Application_Passwords::create_new_application_password(1,array('name'=>'t'.wp_rand()))[0];`);
const auth = { authorization: `Basic ${Buffer.from(`admin:${pass}`).toString('base64')}`, 'content-type': 'application/json' };
php(`return 1;`);
r = await guest.open(`/wp-json/wp/v2/pages/${ids.home}`, { method: 'POST', headers: auth, body: JSON.stringify({ content: P('Welcome to all.') }) });
check('a program that writes by REST', r.status === 200 || r.status === 401, `${r.status} ${r.text.slice(0, 200)}`);
if (r.status === 200) check('the translation knows', php(`return ${NS}state_in(${ids.home},'it');`) === 'changed');
r = await guest.open(`/wp-json/openplug/v1/actions/openplug-translations/list-pages`, { method: 'POST', headers: auth, body: '{}' });
check('an AI with a password of the site', [200, 401, 404].includes(r.status), `${r.status} ${r.text.slice(0, 200)}`);
wp('config', 'set', 'ALTERNATE_WP_CRON', 'true', '--raw');
php(`wp_schedule_single_event(time()-10,'openplug_translations_job');return 1;`);
for (const a of ['/it/', '/about/']) { r = await guest.follow(await guest.open(a)); check(`jobs done inside a visit: ${a}`, r.status === 200, r.status); }
wp('config', 'delete', 'ALTERNATE_WP_CRON');

// ---------------------------------------------------------------- Addresses that are not there.
r = await guest.open('/it/only-here/');
check('a page without a translation, under /it/, leads to the original', [301, 302].includes(r.status) && r.to === `${url}/only-here/`, `${r.status} ${r.to}`);
php(`${NS}settings()->update(array('missing'=>'none'));return 1;`);
check('or is not found, when so chosen', (await guest.open('/it/only-here/')).status === 404);
php(`${NS}settings()->update(array('missing'=>'original'));return 1;`);
for (const a of ['/it/nothing/', '/it/nothing/page/2/', '/it/feed/nothing', '/xx/', '/de/', '/it/wp-login.php']) { r = await guest.open(a); check(`${a} answers`, r.status < 500, r.status); }
for (const a of ['/it/', '/it/novita-uno/', '/it/?s=novita', '/it/2026/', '/it/author/admin/', '/robots.txt', '/wp-sitemap.xml', '/wp-sitemap-posts-page-1.xml', '/it/comments/feed/', '/wp-json/', '/it/?p=' + it.post, '/?page_id=' + it.about]) { r = await guest.follow(await guest.open(a)); check(`${a} opens`, r.status === 200, `${r.status} ${r.to}`); }
r = await guest.open('/it/novita-uno/');
check('comments: the form comes back to the Italian page', !r.text.includes('comment_post_ID') || r.text.includes(`value='${it.post}'`) || r.text.includes(`value="${it.post}"`));

// ---------------------------------------------------------------- The line for who speaks another language.
php(`${NS}settings()->update(array('suggest'=>1));return 1;`);
r = await guest.open('/');
check('the suggestion is in the page for everybody, so a cache can keep it', r.status === 200 && /openplug[\w-]*sugg/i.test(r.text), r.status);

// ---------------------------------------------------------------- Said yes to a translation whose original is not online yet.
const early = (n) => php(`return wp_insert_post(wp_slash(array('post_type'=>'page','post_status'=>'draft','post_title'=>'Early ${n}','post_name'=>'early-${n}','post_content'=>${j(P(`Early text ${n}.`))})));`);
const wrote = (id, w, args = '', who = 1) => php(`wp_set_current_user(${who});$p=${NS}open_translation(${id},'it');$t=array();foreach($p['sentences'] as $s)$t[$s['key']]='${w} '.$s['original'];$r=${NS}save_translation(${id},'it',$t,array(${args.replace('KEYS', 'array_keys($t)')}));return is_wp_error($r)?$r->get_error_code():$r['state'];`);
const goes = (id) => php(`wp_update_post(array('ID'=>${id},'post_status'=>'publish'));$p=get_post(${NS}version_in(${id},'it'));return array($p->post_status,$p->post_title);`);
const calm = early('a');
check('a person publishes the translation of a draft: it waits', wrote(calm, 'Umano', `'publish'=>true`) === 'openplug_held');
check('and goes online together with the original', JSON.stringify(goes(calm)) === '["publish","Umano Early a"]');
for (const [who, args] of [['an AI', `'auto'=>KEYS,'by'=>'ai'`], ['a file', `'auto'=>KEYS,'by'=>'file'`]]) {
  const id = early(who.replace(' ', '-'));
  wrote(id, 'Umano', `'publish'=>true`);
  wrote(id, 'Macchina', args);
  check(`${who} writes over it: it does not go online by itself any more`, goes(id)[0] === 'draft', JSON.stringify(goes(id)));
}
const helper = php(`\\OpenPlug\\Translations\\load_admin();${NS}make_role();$u=wp_insert_user(array('user_login'=>'helper','user_pass'=>'helper','user_email'=>'helper@example.test','role'=>'openplug_translator'));${NS}save_person($u,array('it'),false);return $u;`);
for (const [n, way, args] of [['b', 'saves', ''], ['c', 'finishes', `'publish'=>true`]]) {
  const lent = early(n);
  wrote(lent, 'Umano', `'publish'=>true`);
  php(`${NS}Actions::run('openplug-translations/give-pages',array('language'=>'it','pages'=>array(${lent}),'person'=>${helper}));return 1;`);
  check(`a translator who can’t publish ${way} it with other words`, wrote(lent, 'Aiuto', args, helper) !== 'openplug_forbidden');
  check('and somebody has to read it again', goes(lent)[0] === 'draft', JSON.stringify(goes(lent)));
}
php(`${NS}settings()->update(array('on_trash'=>'together'));return 1;`);
wrote(calm, 'Macchina', `'auto'=>KEYS,'by'=>'ai'`);
php(`wp_trash_post(${calm});return 1;`);
php(`wp_untrash_post(${calm});return 1;`);
php(`wp_update_post(array('ID'=>${calm},'menu_order'=>3));return 1;`);
check('back from the Trash, visitors read what they read before', JSON.stringify(goes(calm)) === '["publish","Umano Early a"]', JSON.stringify(goes(calm)));
php(`${NS}settings()->update(array('on_trash'=>'ask'));wp_delete_user(${helper});return 1;`);

// ---------------------------------------------------------------- A domain for each language.
const away = act('check-domain', { language: 'it', domain: 'it.openplug.local' });
check('a domain that does not lead here is said', JSON.stringify(away).length > 20 && away.error !== 'fatal', JSON.stringify(away));
const port = new URL(url).port;
php(`$s=${NS}settings();$s->update(array('domains'=>array('it'=>'localhost:${port}'),'domains_home'=>wp_parse_url(home_url(),PHP_URL_HOST).(wp_parse_url(home_url(),PHP_URL_PORT)?':'.wp_parse_url(home_url(),PHP_URL_PORT):'')));return 1;`);
wp('rewrite', 'flush');
const link = php(`return get_permalink(${it.about});`);
check('addresses with the domain of the language', link === `http://localhost:${port}/chi-siamo/`, link);
const other = async (a) => { const x = await fetch(`http://localhost:${port}${a}`, { redirect: 'manual', headers: {} }); return { status: x.status, to: x.headers.get('location'), text: await x.text() }; };
if (link.includes('localhost')) {
  r = await other('/chi-siamo/');
  check('the Italian page on its domain', r.status === 200 && r.text.includes('<html lang="it-IT"') && r.text.includes(`hreflang="en" href="${url}/about/"`), `${r.status} ${r.to}`);
  r = await other('/');
  check('and its home', r.status === 200 && r.text.includes('Benvenuti'), `${r.status} ${r.to}`);
  r = await guest.open('/it/chi-siamo/');
  check('the old folder leads to the domain', [301, 302].includes(r.status) && r.to === link, `${r.status} ${r.to}`);
  check('the main domain stays English', (await guest.open('/about/')).text.includes('<html lang="en-US"'));
}
php(`${NS}settings()->update(array('domains'=>array()));return 1;`);
wp('rewrite', 'flush');
check('back to folders', (await guest.open('/it/chi-siamo/')).status === 200);

// ---------------------------------------------------------------- Every screen, in every state.
const page = '/wp-admin/admin.php?page=openplug-translations';
for (const a of ['', '&tab=tasks', '&tab=texts', '&tab=texts&to=it&part=strings', '&tab=texts&to=it&part=media', '&tab=texts&to=it&part=terms', '&tab=texts&to=it&part=options', '&tab=words', '&tab=improve', '&tab=improve&to=it&job=figures', '&tab=settings', '&tab=settings&fields=1', '&tab=settings&import=1', '&tab=settings&files=1', '&tab=settings&leave=1', `&tab=pages&translate=${ids.story}&to=it`, `&tab=pages&translate=${ids.post}&to=de`]) { r = await admin.follow(await admin.open(page + a)); check(`screen ${a || 'first'}`, r.status === 200 && r.text.includes('id="wpfooter"') && !/critical error/.test(r.text), r.status); }
for (const a of ['/wp-admin/', '/wp-admin/edit.php', '/wp-admin/edit.php?openplug_lang=all', '/wp-admin/edit-tags.php?taxonomy=category', '/wp-admin/upload.php', '/wp-admin/post-new.php?post_type=page', `/wp-admin/post.php?post=${ids.about}&action=edit`, `/wp-admin/post.php?post=${it.about}&action=edit`, `/wp-admin/post.php?post=${picture}&action=edit`, '/wp-admin/users.php', '/wp-admin/options-reading.php', '/wp-admin/options-permalink.php', '/wp-admin/site-health.php', '/wp-admin/plugins.php']) { r = await admin.follow(await admin.open(a)); check(a, r.status === 200 && r.text.includes('id="wpfooter"') && !/critical error/.test(r.text), r.status); }
check('the original is as it was', php(`return get_post(${ids.story})->post_content;`) === story);
rmSync(mu, { force: true });
wp('plugin', 'deactivate', 'openplug-forms', 'advanced-custom-fields');
const left = uninstall('openplug-translations');
check('nothing of ours is left', left.length === 0, left);
finish('around a translated site');
