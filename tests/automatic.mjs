// A first version by a translation service. The services are played here: no key is real and nothing leaves the computer.
import { rmSync, writeFileSync } from 'node:fs';
const { Browser, check, finish, form, path, php, wp } = await import(process.env.LIB ?? './lib.mjs');
const { fresh } = await import('./fresh.mjs');
const NS = '\\OpenPlug\\Translations\\';
const j = (value) => `json_decode(base64_decode('${Buffer.from(JSON.stringify(value)).toString('base64')}'),true)`;
const act = (name, input = {}) => php(`try{$x=${NS}Actions::run('openplug-translations/${name}',${j(input)});return is_wp_error($x)?array('error'=>$x->get_error_code(),'message'=>$x->get_error_message()):$x;}catch(\\Throwable $e){return array('error'=>'fatal','message'=>$e->getMessage().' '.$e->getFile().':'.$e->getLine());}`);
const P = (body) => `<!-- wp:paragraph -->\n<p>${body}</p>\n<!-- /wp:paragraph -->`;
const mu = `${path}/wp-content/mu-plugins/openplug-test-service.php`;
writeFileSync(mu, `<?php
add_filter('pre_http_request',function($no,$a,$url){
 if(false!==strpos($url,'openplug.local'))return $no;
 if(!preg_match('~deepl\\.com|googleapis\\.com|microsoft~',$url))return new WP_Error('off','No network');
 global $wpdb;$mood=(string)$wpdb->get_var("SELECT option_value FROM $wpdb->options WHERE option_name='test_mood'");
 $b=json_decode((string)$a['body'],true);$log=(array)get_option('test_sent',array());$log[]=array($url,$a['method'],$a['headers'],$b,$a['user-agent']);update_option('test_sent',$log,false);
 $r=function($c,$d){return array('headers'=>array(),'cookies'=>array(),'filename'=>null,'response'=>array('code'=>$c,'message'=>''),'body'=>is_string($d)?$d:wp_json_encode($d));};
 $t=function($x)use($mood){$x='IT '.$x;return 'marks'===$mood?strip_tags($x):$x;};
 if('key'===$mood)return $r(403,array('message'=>'Forbidden'));if('slow'===$mood)return $r(429,array());if('gone'===$mood)return new WP_Error('http_request_failed','timed out');if('quota'===$mood)return $r(456,array('message'=>'Quota exceeded'));if('odd'===$mood&&false!==strpos($url,'translate'))return $r(200,array('translations'=>array()));if('html'===$mood)return $r(200,'<html>Hello');
 if(false!==strpos($url,'/usage'))return $r(200,array('character_count'=>1000,'character_limit'=>500000));
 if(false!==strpos($url,'glossaries'))return 'DELETE'===$a['method']?$r(204,''):$r(201,array('glossary_id'=>'g-1'));
 if(false!==strpos($url,'issueToken'))return $r(200,'token');if(false!==strpos($url,'/languages'))return $r(200,array('data'=>array('languages'=>array())));
 if(false!==strpos($url,'deepl'))return $r(200,array('translations'=>array_map(function($x)use($t){return array('text'=>$t($x));},$b['text'])));
 if(false!==strpos($url,'googleapis'))return $r(200,array('data'=>array('translations'=>array_map(function($x)use($t){return array('translatedText'=>$t($x));},$b['q']))));
 return $r(200,array_map(function($x)use($t){return array('translations'=>array(array('text'=>$t($x['Text']))));},$b));
},10,3);`);
const mood = (m) => php(`update_option('test_mood','${m}');delete_option('test_sent');return 1;`);
const sent = () => php(`wp_cache_delete('test_sent','options');return array_values((array)get_option('test_sent',array()));`);
const key = (k) => php(`${NS}keep_key('${k}');return array(${NS}service_name(),${NS}settings()->get('key'));`);
const wait = (name, input) => { let a = act(name, input); for (let i = 0; i < 40 && ['counting', 'working'].includes(a.state); i++) a = act('automatic-translation'); return a; };

fresh();
const ids = php(`foreach(get_posts(array('post_type'=>array('post','page'),'numberposts'=>-1,'post_status'=>'any')) as $p)wp_delete_post($p->ID,true);
 $new=function($t,$c,$s='publish'){return wp_insert_post(wp_slash(array('post_type'=>'page','post_status'=>$s,'post_title'=>$t,'post_content'=>$c)));};
 $i=array('one'=>$new('Our mill',${j(`${P('We press <strong>olives</strong> &amp; <a href="/x/">sell</a> oil.')}\n\n${P('Call us at {site}.')}`)}),'two'=>$new('Visit',${j(P('Come in autumn.'))}),'secret'=>$new('Secret draft',${j(P('Nobody must read this.'))},'draft'),'locked'=>$new('Locked',${j(P('Behind a password.'))}));
 wp_update_post(array('ID'=>$i['locked'],'post_password'=>'pw'));${NS}add_language('it_IT');${NS}settings()->update(array('_setup'=>'done'));return $i;`);

// ---------------------------------------------------------------- Without a key nothing goes out.
mood('');
let a = wait('automatic-translation', { do: 'count' });
check('it counts without a service', a.state === 'ready to begin' && a.service === '', JSON.stringify(a));
a = act('start-automatic-translation', { confirm: true });
check('and does not begin', Boolean(a.error), JSON.stringify(a));
check('nothing went out', sent().length === 0, JSON.stringify(sent()));

// ---------------------------------------------------------------- The key, by a person, in the page.
const admin = new Browser();
await admin.login();
const page = '/wp-admin/admin.php?page=openplug-translations';
const type = async (k) => { let r = await admin.follow(await admin.open(page)); const fields = form(r.text, 'openplug_translations_key').filter(([n]) => !['key', 'region'].includes(n)); if (!fields.length) return { text: '', none: true }; r = await admin.follow(await admin.post('/wp-admin/admin-post.php', [...fields, ['key', k], ['region', '']])); return r; };
mood('key');
let r = await type('short');
check('what is not a key is not even tried', sent().length === 0 && php(`return ${NS}service_key();`) === '');
r = await type('wrong-0000-0000-0000-0000:fx');
check('a key that is not accepted is not kept', !r.none && php(`return ${NS}service_key();`) === '', r.none ? 'no form' : r.text.match(/notice-error[\s\S]{0,300}/)?.[0]);
mood('');
r = await type('test-0000-0000-0000-0000:fx');
check('a key that works is kept', php(`return ${NS}service_key();`) === 'test-0000-0000-0000-0000:fx', `${r.status} ${r.none ?? ''} ${(r.text.match(/<div[^>]*(?:notice|openplug-said|message)[^>]*>[\s\S]{0,300}/g) ?? []).join(' ## ').slice(0, 900)} ${JSON.stringify(sent())}`);
check('it is encrypted, and never in the page', !JSON.stringify(php(`return get_option('openplug_translations');`)).includes('test-0000') && !(await admin.open(page)).text.includes('test-0000'));
check('to look at a key no text is sent', sent().every((s) => !s[3]), JSON.stringify(sent()));

// ---------------------------------------------------------------- DeepL.
a = act('change-glossary', { words: [{ word: 'oil', language: 'it', translation: 'olio' }], about: 'A small mill', tones: [{ language: 'it', tone: 'informal' }] });
check('a glossary', !a.error, JSON.stringify(a));
mood('');
a = wait('automatic-translation', { do: 'count' });
check('counting sends no text', a.state === 'ready to begin' && a.languages.it.pages === 2 && sent().every((s) => !s[3]?.text), JSON.stringify([a, sent()]));
a = act('start-automatic-translation');
check('it asks before, with the size and the name', a.done === false && /DeepL/.test(JSON.stringify(a)) && sent().every((s) => !s[3]?.text), JSON.stringify(a));
a = wait('start-automatic-translation', { confirm: true });
check('it is done', a.state === 'done' && !(a.problems ?? []).length, JSON.stringify(a));
let log = sent();
const all = JSON.stringify(log);
check('drafts and pages with a password never leave', !all.includes('Nobody must') && !all.includes('Secret draft') && !all.includes('Behind a password'), all.slice(0, 600));
check('nor the address of the site or who asks', !all.includes('openplug.local') && !all.includes('admin') && log.every((s) => s[4].startsWith('OPTranslations/')), log.map((s) => s[4]).join());
check('the glossary goes with it', log.some((s) => s[0].includes('glossaries') && JSON.stringify(s[3]).includes('oil\\tolio')) && log.some((s) => s[3]?.glossary_id === 'g-1'), all.slice(0, 900));
const it = php(`$r=array();foreach(array(${ids.one},${ids.two}) as $i){$v=${NS}version_in($i,'it');$p=get_post($v);$r[]=array($v,$p?$p->post_status:'',$p?$p->post_title:'',$p?$p->post_content:'',${NS}state_in($i,'it'));}return $r;`);
check('the pages are drafts to read', it.every((x) => x[1] === 'draft'), JSON.stringify(it));
check('and the tone, with what the site is about', log.some((s) => s[3]?.formality === 'prefer_less' && s[3].context.includes('A small mill')));
check('bold, links and signs are in their place', it[0][3].includes('IT We press <strong>olives</strong> &amp; <a href="/x/">sell</a> oil.') && it[0][3].includes('{site}'), it[0][3]);
check('nothing twice: a second count has nothing to do', (act('automatic-translation', { do: 'close' }), a = wait('automatic-translation', { do: 'count' }), !a.languages?.it || a.languages.it.characters === 0), JSON.stringify(a));

// ---------------------------------------------------------------- When it goes wrong.
const fail = {};
for (const m of ['quota', 'slow', 'gone', 'key', 'odd', 'html', 'marks']) { // The site is told; the page keeps what it had.
  php(`wp_update_post(wp_slash(array('ID'=>${ids.two},'post_content'=>${j(P(`Come in <em>${m}</em> time.`))})));return 1;`);
  act('automatic-translation', { do: 'close' });
  mood(m);
  wait('automatic-translation', { do: 'count' });
  a = act('start-automatic-translation', { confirm: true });
  for (let i = 0; i < 4 && a.state === 'working'; i++) a = act('automatic-translation');
  fail[m] = [a.state, JSON.stringify(a.problems ?? a.error ?? ''), a.message ?? ''];
  check(`${m}: it is said, and does not break`, a.error !== 'fatal' && a.error !== 'openplug_broken' && a.state !== undefined, JSON.stringify(a));
  if (['quota', 'key', 'slow', 'gone'].includes(m)) check(`${m}: with the reason, and ${m === 'quota' || m === 'key' ? 'it stops' : 'it tries again'}`, a.error.includes('DeepL') && a.state === (m === 'quota' || m === 'key' ? 'stopped' : 'working'), JSON.stringify(a));
  check(`${m}: what was translated is still there`, php(`return get_post(${it[1][0]})->post_title;`) === 'IT Visit');
  if (a.state === 'working') act('automatic-translation', { do: 'stop' });
}
if (process.env.TELL) console.log(JSON.stringify(fail, null, 1));
check('lost marks do not make a broken page', !/<em>[^<]*$/.test(php(`return get_post(${it[1][0]})->post_content;`)), php(`return get_post(${it[1][0]})->post_content;`));

// ---------------------------------------------------------------- What a person wrote stays.
php(`$p=${NS}open_translation(${ids.two},'it');$t=array();foreach($p['sentences'] as $s)$t[$s['key']]='Mano '.$s['original'];${NS}save_translation(${ids.two},'it',$t,array('publish'=>true));wp_update_post(wp_slash(array('ID'=>${ids.two},'post_content'=>${j(`${P('A new first line.')}\n\n${P('Come in winter.')}`)})));return 1;`);
act('automatic-translation', { do: 'close' });
mood('');
wait('automatic-translation', { do: 'count' });
a = wait('start-automatic-translation', { confirm: true });
const kept = php(`$p=get_post(${NS}version_in(${ids.two},'it'));return array($p->post_status,$p->post_title,$p->post_content);`);
check('a page written by a person and online is not changed under its feet', kept[0] === 'publish' && kept[1] === 'Mano Visit' && !kept[2].includes('IT A new first line.'), JSON.stringify([kept, a]));

// ---------------------------------------------------------------- The other two services.
for (const [name, k, host] of [['Google', 'AIza-test-key', 'translation.googleapis.com'], ['Microsoft', `microsoft:westeurope:${'a'.repeat(32)}`, 'api.cognitive.microsofttranslator.com']]) {
  mood('');
  const who = key(k);
  check(`${name}: known by its key`, who[0].includes(name), JSON.stringify(who[0]));
  const done = php(`return ${NS}translate_fields(array('x'=>'Hello <1>you</1> &amp; "me"','y'=>'100%'),'it');`);
  log = sent();
  check(`${name}: translates, with the marks`, done?.x === 'IT Hello <1>you</1> &amp; "me"' || /^IT Hello <1>you<\/1> (&amp;|&) "me"$/.test(done?.x), JSON.stringify([done, log]));
  check(`${name}: only to ${host}`, log.length > 0 && log.every((s) => new URL(s[0]).host === host), log.map((s) => s[0]).join());
  mood('quota');
  check(`${name}: an error is said`, php(`$x=${NS}translate_fields(array('x'=>'Another'),'it');return is_wp_error($x)?$x->get_error_message():'';`).length > 10);
}
mood('');
key('');
check('the key goes away', php(`return ${NS}has_service();`) === false);
rmSync(mu, { force: true });
finish('automatic translation, with played services');
