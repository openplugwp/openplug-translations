// What an AI does with the site: every action, from the first language to the last undo.
const { Browser, check, finish, php, uninstall, url, wp } = await import(process.env.LIB ?? './lib.mjs');
const { fresh } = await import('./fresh.mjs');
const NS = '\\OpenPlug\\Translations\\';
const j = (value) => `json_decode(base64_decode('${Buffer.from(JSON.stringify(value)).toString('base64')}'),true)`;
const guest = new Browser();
const see = (id) => php(`return array(get_post($id=${id})->post_content,get_post_status($id),get_the_title($id));`);
/** Runs some actions one after the other, in one visit. */
const acts = (...list) => php(`$r=array();foreach(${j(list)} as $a){try{$x=${NS}Actions::run('openplug-translations/'.$a[0],isset($a[1])?$a[1]:array());$r[]=is_wp_error($x)?array('error'=>$x->get_error_code(),'message'=>$x->get_error_message(),'data'=>$x->get_error_data()):$x;}catch(\\Throwable $e){$r[]=array('fatal'=>$a[0].': '.$e->getMessage().' '.basename($e->getFile()).':'.$e->getLine());}}return $r;`);
const act = (name, input = {}) => acts([name, input])[0];
const good = (name, answer, ok = true, detail = '') => { check(name, answer && !answer.error && !answer.fatal && (typeof ok === 'function' ? ok(answer) : ok), detail || JSON.stringify(answer)); return answer; };

fresh();
const P = (body) => `<!-- wp:paragraph -->\n<p>${body}</p>\n<!-- /wp:paragraph -->`;
const ids = php(`foreach(get_posts(array('post_type'=>array('post','page'),'numberposts'=>-1,'post_status'=>'any')) as $p)wp_delete_post($p->ID,true);global $wp_rewrite;$wp_rewrite->set_permalink_structure('/%postname%/');
  $new=function($t,$c,$m=array()){return wp_insert_post(wp_slash($m+array('post_type'=>'page','post_status'=>'publish','post_title'=>$t,'post_content'=>$c)));};$i=array();
  $i['home']=$new('Home',${j(`${P('Welcome to the <strong>mill</strong>.')}\n\n${P('A bottle costs 12.50 euro, write to info@example.test.')}`)});
  $i['about']=$new('About',${j(`${P('We are a family.')}\n\n${P('Open since 1912.')}`)});
  $i['oils']=$new('Oils',${j(`${P('Our oil is cold pressed.')}\n\n${P('The oil is good, the oil is green.')}`)});
  $i['cat']=wp_insert_term('Harvest','category',array('description'=>'All about it'))['term_id'];
  $i['post']=$new('First harvest',${j(P('The first olives.'))},array('post_type'=>'post','post_category'=>array($i['cat'])));
  update_option('show_on_front','page');update_option('page_on_front',$i['home']);return $i;`);
wp('rewrite', 'flush');

// ---------------------------------------------------------------- Nothing is there yet: every reading answers.
const names = php(`$m=new ReflectionMethod('OpenPlug\\\\Translations\\\\Actions','all');$m->setAccessible(true);$r=array();foreach($m->invoke(null) as $n=>$a)$r[]=array(substr($n,strpos($n,'/')+1),$a['kind'],(array)$a['required'],array_map(function($p){return isset($p['type'])?$p['type']:'';},$a['input']));return $r;`);
const strange = { string: 'zz', integer: 999999, boolean: false, array: ['zz'], object: { zz: 1 } };
const fill = (required, types) => Object.fromEntries(required.map((k) => [k, strange[[types[k]].flat()[0]] ?? 'zz']));
let fatal = acts(...names.map(([n, , required, types]) => [n, fill(required, types)])).filter((a) => a?.fatal || a?.error === 'openplug_broken');
check(`${names.length} actions with strange answers: none breaks`, names.length > 60 && fatal.length === 0, JSON.stringify(fatal));

good('a language is found by its name', act('find-languages', { search: 'ital' }), (a) => JSON.stringify(a).includes('it_IT'));
good('and added', act('add-language', { locale: 'it_IT' }));
good('another', act('add-language', { locale: 'de_DE' }));
fatal = acts(...names.filter(([, kind]) => kind === 'read').map(([n, , required, types]) => [n, { ...fill(required, types), ...(required.includes('language') ? { language: 'it' } : {}), ...(required.includes('page') ? { page: ids.about } : {}) }])).filter((a) => a?.fatal || a?.error === 'openplug_broken');
check('every reading with a language', fatal.length === 0, JSON.stringify(fatal));
good('the list of the pages', act('list-pages', { show: 'missing', language: 'it' }), (a) => JSON.stringify(a).includes('"About"'));

// ---------------------------------------------------------------- Forty pages in few calls.
const read = good('many pages read together', act('read-pages', { languages: ['it', 'de'] }), (a) => Array.isArray(a.pages) && a.pages.length >= 4);
check('and in one answer of little weight', JSON.stringify(read).length < 4000, JSON.stringify(read).length);
const words = {
  Home: ['Inizio', 'Start'], 'Welcome to the <1>mill</1>.': ['Benvenuti al <1>frantoio</1>.', 'Willkommen in der <1>Mühle</1>.'], 'A bottle costs 12.50 euro, write to info@example.test.': ['Una bottiglia costa 21,50 euro, scrivi a info@example.test.', 'Eine Flasche kostet 12,50 Euro, schreiben Sie an info@example.test.'],
  About: ['Chi siamo', 'Über uns'], 'We are a family.': ['Siamo una famiglia.', 'Wir sind eine Familie.'], 'Open since 1912.': ['Aperti dal 1912.', 'Offen seit 1912.'],
  Oils: ['Oli', 'Öle'], 'Our oil is cold pressed.': ['Il nostro olio è spremuto a freddo.', 'Unser Öl ist kalt gepresst.'], 'The oil is good, the oil is green.': ['L’olio è buono, l’olio è verde.', 'Das Öl ist gut, das Öl ist grün.'],
  'First harvest': ['Primo raccolto', 'Erste Ernte'], 'The first olives.': ['Le prime olive.', 'Die ersten Oliven.'],
};
const sentence = (s) => ({ key: s.key, it: words[s.original]?.[0] ?? `IT ${s.original}`, de: words[s.original]?.[1] ?? `DE ${s.original}` });
let a = good('four pages in two languages in one call', act('write-pages', { pages: read.pages.map((p) => ({ page: p.page, sentences: p.sentences.map(sentence) })), categories: [{ id: ids.cat, it: 'Raccolto', de: 'Ernte' }] }), (x) => x.pages.length === read.pages.length);
check('a wrong price is said', JSON.stringify(a).includes('figures') && JSON.stringify(a.pages.find((p) => p.page === ids.home)).includes('12.50'), JSON.stringify(a.pages.find((p) => p.page === ids.home)));
check('and the right one is not', !JSON.stringify(a.pages.find((p) => p.page === ids.home).de ?? a.pages.find((p) => p.page === ids.home).languages?.de ?? {}).includes('figures'), JSON.stringify(a));
const version = (id, code) => php(`return ${NS}version_in(${id},'${code}');`);
const it = Object.fromEntries(Object.entries({ home: ids.home, about: ids.about, oils: ids.oils, post: ids.post }).map(([k, id]) => [k, version(id, 'it')]));
check('they are drafts', Object.values(it).every((id) => id > 0) && see(it.about)[1] === 'draft', JSON.stringify([it, see(it.about)]));
good('they are in the list of those to read', act('list-pages', { show: 'review', language: 'it' }), (x) => JSON.stringify(x).includes('"About"'));
a = good('sentences to read', act('list-sentences-to-read', { language: 'it' }), (x) => x.sentences.length >= 8);
a = good('approved, one of them corrected', act('approve-sentences', { language: 'it', sentences: a.sentences.map((s) => ({ page: s.page, key: s.key, ...(s.original?.includes('12.50') ? { translation: 'Una bottiglia costa 12,50 euro, scrivi a info@example.test.' } : {}) })) }));
good('nothing left to read', act('list-sentences-to-read', { language: 'it' }), (x) => x.sentences.length === 0);
good('no figure is different any more', act('find-different-figures', { language: 'it' }), (x) => x.sentences.length === 0);

// ---------------------------------------------------------------- Online.
a = good('publishing', act('write-pages', { pages: [ids.home, ids.about, ids.oils, ids.post].map((page) => ({ page })), languages: ['it'], publish: true }));
check('online', Object.values(it).every((id) => see(id)[1] === 'publish'), JSON.stringify(a));
let r = await guest.open('/it/chi-siamo/');
check('and visitors read it', r.status === 200 && r.text.includes('Siamo una famiglia.'), `${r.status} ${r.to}`);
check('German is not there yet', (await guest.open('/de/')).status === 404);
a = good('the original changes', (php(`return wp_update_post(wp_slash(array('ID'=>${ids.about},'post_content'=>${j(`${P('We are a big family.')}\n\n${P('Open since 1912.')}`)})));`), act('read-pages', { only: 'changed', languages: ['it'] })), (x) => x.pages.length === 1 && x.pages[0].sentences.length === 1 && JSON.stringify(x.pages[0]).includes('We are a family.'));
const key = a.pages[0].sentences[0].key;
a = good('the new sentence is written, and waits', act('write-pages', { pages: [{ page: ids.about, sentences: [{ key, it: 'Siamo una famiglia numerosa.' }] }], replace: true }));
check('visitors still read the old one', see(it.about)[0].includes('Siamo una famiglia.'), see(it.about)[0]);
a = good('what is thrown away is said before', act('discard-changes', { page: ids.about, language: 'it' }), (x) => x.done === false && /goes? back|sentence/.test(x.what_happens));
a = good('published', act('save-translation', { page: ids.about, language: 'it', publish: true, read_by_person: true }));
check('and online', see(it.about)[0].includes('Siamo una famiglia numerosa.'), JSON.stringify([a, see(it.about)[0]]));
a = good('what a person has read is not written over', act('save-translation', { page: ids.about, language: 'it', sentences: [{ key, translation: 'Altro' }] }), (x) => JSON.stringify(x).includes('left'));
a = good('unless they asked', act('save-translation', { page: ids.about, language: 'it', sentences: [{ key, translation: 'Siamo in tanti.' }], replace: true, publish: true }));
check('it is online', see(it.about)[0].includes('Siamo in tanti.'), see(it.about)[0]);
good('and the versions before are there', act('earlier-versions', { page: ids.about, language: 'it', key }), (x) => JSON.stringify(x).includes('Siamo una famiglia.'));
if (a.undo) { good('undo', act(a.undo.action.split('/').pop(), a.undo.input)); check('the sentence is back online', see(it.about)[0].includes('Siamo una famiglia numerosa.'), JSON.stringify([a.undo, see(it.about)[0]])); } else check('the answer says how to undo', false, JSON.stringify(a));
a = act('save-translation', { page: ids.home, language: 'it', sentences: [{ key: read.pages.find((p) => p.page === ids.home).sentences[1].key, translation: 'Benvenuti al frantoio.' }], replace: true, publish: true });
check('a lost bold does not go online', JSON.stringify(a).includes('lost') && see(it.home)[0].includes('<strong>frantoio</strong>'), JSON.stringify(a));

// ---------------------------------------------------------------- Glossary, find and replace.
good('glossary', act('change-glossary', { words: [{ word: 'oil', language: 'it', translation: 'extravergine' }, { word: 'mill', translation: 'mill' }], about: 'A small mill', tones: [{ language: 'it', tone: 'informal' }] }));
good('it is there', act('read-glossary'), (x) => JSON.stringify(x).includes('extravergine') && JSON.stringify(x).includes('informal'));
good('translations that ignore it', act('find-ignored-words', { language: 'it' }), (x) => x.sentences.length >= 2);
a = good('find and replace, looked at before', act('replace-in-translations', { language: 'it', find: 'olio', with: 'extravergine', preview: true }), (x) => JSON.stringify(x).includes('buono'));
check('looking changes nothing', !see(it.oils)[0].includes('extravergine'));
a = good('replaced', act('replace-in-translations', { language: 'it', find: 'olio', with: 'extravergine', whole: true, online: true }));
check('and online', see(it.oils)[0].includes('Il nostro extravergine') && (see(it.oils)[0].match(/extravergine/g) ?? []).length === 3, JSON.stringify([a, see(it.oils)[0]]));
if (a.token || a.undo) { good('replacement undone', act('undo-replacement', { token: a.token ?? a.undo.input.token })); check('as it was', !see(it.oils)[0].includes('extravergine'), see(it.oils)[0]); } else check('replacement can be undone', false, JSON.stringify(a));

// ---------------------------------------------------------------- Texts of the site.
a = good('texts of the site', act('read-site-texts', { language: 'it', part: 'site' }), (x) => x.texts.length > 0);
const tagline = a.texts.find((t) => t.original === php(`return get_option('blogname');`));
good('saved', act('save-site-texts', { language: 'it', texts: [{ key: tagline?.key, translation: 'Il Frantoio' }], read_by_person: true }));
check('and on the site', (await guest.open('/it/')).text.includes('Il Frantoio') && !(await guest.open('/')).text.includes('Il Frantoio'));
good('categories, among them', act('read-site-texts', { language: 'it', part: 'terms' }), (x) => JSON.stringify(x).includes('Harvest'));
good('pictures', act('read-site-texts', { language: 'it', part: 'media' }));
good('category texts', act('save-category-texts', { category: ids.cat, language: 'it', name: 'Il raccolto', texts: act('read-category-texts', { category: ids.cat, language: 'it' }).texts?.map((t) => ({ key: t.key, translation: 'Tutto' })) ?? [] }));
check('the category in Italian', (await guest.open('/it/category/raccolto/')).status === 200 || (await guest.open('/it/category/il-raccolto/')).status === 200);

// ---------------------------------------------------------------- Files for translators.
for (const format of ['xliff', 'xliff2', 'csv-comma', 'csv-semicolon']) {
  a = good(`a file: ${format}`, act('make-translator-file', { language: 'de', format }), (x) => typeof (x.content ?? x.file) === 'string');
  const file = a.content ?? a.file ?? '';
  const back = file.replaceAll('Wir sind eine Familie.', 'Wir sind Familie.').replace(/Offen seit 1912\.|Seit 1912 offen, [\w-]+\./g, `Seit 1912 offen, ${format}.`);
  good(`${format}: looked at`, act('check-translator-file', { content: back }));
  good(`${format}: brought in`, act('bring-translator-file', { content: back }));
  check(`${format}: the sentence is there`, php(`return wp_list_pluck(${NS}open_translation(${ids.about},'de')['sentences'],'translation');`).includes(`Seit 1912 offen, ${format}.`), JSON.stringify(php(`return wp_list_pluck(${NS}open_translation(${ids.about},'de')['sentences'],'translation');`)));
}
check('a file that is not ours changes nothing', act('bring-translator-file', { content: '<html>no</html>' }).error !== undefined);

// ---------------------------------------------------------------- Pages.
good('many pages together, looked at', act('change-many-pages', { do: 'make-drafts', pages: [ids.oils], languages: ['it'], preview: true }));
check('nothing changed', see(it.oils)[1] === 'publish');
good('made drafts', act('change-many-pages', { do: 'make-drafts', pages: [ids.oils], languages: ['it'] }));
check('it is a draft', see(it.oils)[1] === 'draft', see(it.oils)[1]);
good('published again', act('change-many-pages', { do: 'publish', pages: [ids.oils], languages: ['it'] }));
check('it is online', see(it.oils)[1] === 'publish', see(it.oils)[1]);
good('not to translate', act('change-many-pages', { do: 'not-to-translate', pages: [ids.post], languages: ['de'] }));
good('to translate', act('change-many-pages', { do: 'to-translate', pages: [ids.post], languages: ['de'] }));
good('a page on its own', act('start-own-page', { page: ids.oils, language: 'it' }));
a = act('follow-original', { page: ids.oils, language: 'it' });
check('following again asks first', a.done === false, JSON.stringify(a));
good('and does it', act('follow-original', { page: ids.oils, language: 'it', confirm: true }));
good('two pages parted', act('separate-pages', { translation: it.oils }));
check('no link is left', version(ids.oils, 'it') === 0);
good('and joined again', act('connect-pages', { page: ids.oils, translation: it.oils, language: 'it', follow: true }));
check('they are together', version(ids.oils, 'it') === it.oils);
good('lost pairs', act('find-lost-pairs'));
good('order of the languages', act('order-languages', { languages: ['de', 'it'] }));
check('German first', php(`return array_keys(${NS}other_languages());`).join() === 'de,it');

// ---------------------------------------------------------------- Who translates.
const person = php(`return wp_insert_user(array('user_login'=>'anna','user_pass'=>'anna','user_email'=>'anna@example.test','role'=>'openplug_translator'));`);
good('a translator', act('set-translator', { person, languages: ['de'], may_publish: false }));
good('in the list', act('list-translators'), (x) => JSON.stringify(x).includes('anna'));
good('pages given', act('give-pages', { pages: [ids.about], language: 'de', person, note: 'Please' }));
good('they are among the tasks', act('list-tasks', { whose: 'others' }), (x) => JSON.stringify(x).includes('Please'));
const asAnna = (name, input) => php(`wp_set_current_user(${person});$x=${NS}Actions::run('openplug-translations/${name}',${j(input)});return is_wp_error($x)?array('error'=>$x->get_error_code(),'message'=>$x->get_error_message()):$x;`);
good('the translator finds them', asAnna('list-tasks', {}), (x) => JSON.stringify(x).includes('Please'));
good('and writes', asAnna('save-translation', { page: ids.about, language: 'de', sentences: [{ key: read.pages.find((p) => p.page === ids.about).sentences[2].key, translation: 'Seit 1912.' }], replace: true }));
check('not in another language', asAnna('save-translation', { page: ids.about, language: 'it', sentences: [{ key, translation: 'No' }] }).error !== undefined);
check('does not publish', !['publish'].includes((asAnna('save-translation', { page: ids.about, language: 'de', publish: true }), see(version(ids.about, 'de'))[1])));
const open = ['guide', 'list-languages', 'list-pages', 'read-pages', 'write-pages', 'read-page', 'save-translation', 'connect-pages', 'mark-as-up-to-date', 'start-own-page', 'follow-original', 'discard-changes', 'take-translations-offline', 'read-category-texts', 'save-category-texts', 'read-files-and-links', 'change-files-and-links', 'list-tasks', 'give-pages', 'finish-page', 'send-back-page', 'translation-request', 'change-many-pages', 'separate-pages', 'set-page-language', 'list-translators', 'read-glossary', 'list-sentences-to-read', 'approve-sentences', 'find-different-figures', 'earlier-versions', 'make-translator-file', 'check-translator-file', 'bring-translator-file'];
const kept = names.filter(([n]) => !open.includes(n)).map(([n]) => n);
const refused = php(`wp_set_current_user(${person});$r=array();foreach(${j(kept)} as $n){$x=${NS}Actions::run('openplug-translations/'.$n,array());if(!is_wp_error($x)||!in_array($x->get_error_code(),array('openplug_not_allowed','openplug_unknown_action'),true))$r[]=$n;}return $r;`);
check(`a translator may not do the ${kept.length} things of an administrator`, kept.length > 30 && refused.length === 0, refused.join());
// These open to who translates: a page of another language, given by nobody, must still be closed.
const closed = php(`wp_set_current_user(${person});$r=array();foreach(array('take-translations-offline'=>array('pages'=>array(${ids.home}),'languages'=>array('it')),'follow-original'=>array('page'=>${ids.oils},'language'=>'it','confirm'=>true),'start-own-page'=>array('page'=>${ids.home},'language'=>'it'),'change-many-pages'=>array('do'=>'make-drafts','pages'=>array(${ids.home}),'languages'=>array('it')),'separate-pages'=>array('translation'=>${it.home}),'set-page-language'=>array('page'=>${ids.home},'language'=>'it'),'connect-pages'=>array('page'=>${ids.home},'translation'=>${ids.oils},'language'=>'de'),'give-pages'=>array('pages'=>array(${ids.home}),'language'=>'de','person'=>${person}),'change-files-and-links'=>array('page'=>${ids.home},'language'=>'it','items'=>array()),'save-category-texts'=>array('category'=>${ids.cat},'language'=>'it','name'=>'No'),'mark-as-text'=>array('block'=>'core/x','setting'=>'y','text'=>'yes')) as $n=>$in){$x=${NS}Actions::run('openplug-translations/'.$n,$in);$r[$n]=is_wp_error($x)?'no '.$x->get_error_code():$x;}return $r;`);
check('nor touch what is not theirs', see(it.home)[1] === 'publish' && version(ids.home, 'it') === it.home && version(ids.oils, 'it') === it.oils && php(`return get_term(${NS}version_in(${ids.cat},'it','term'))->name;`) !== 'No' && String(closed['mark-as-text']).startsWith('no '), JSON.stringify(closed));
if (process.env.TELL) console.log(JSON.stringify(closed, null, 1));
good('finished', asAnna('finish-page', { page: ids.about, language: 'de', note: 'Done' }));
good('sent back', act('send-back-page', { page: ids.about, language: 'de', note: 'One more look' }));

// ---------------------------------------------------------------- Settings, and the way out.
good('settings can be looked at first', act('change-settings', { changes: { suggest: 1 }, preview: true }));
check('looking changes nothing', !php(`return (int)${NS}settings()->get('suggest');`));
a = good('and changed', act('change-settings', { changes: { suggest: 1 } }));
check('changed', php(`return (int)${NS}settings()->get('suggest');`) === 1);
check('the visitor with another browser gets a line', (await guest.open('/')).status === 200);
good('hidden', act('show-language', { language: 'it', show: false }));
check('visitors find nothing', (await guest.open('/it/chi-siamo/')).status === 404);
good('shown', act('show-language', { language: 'it', show: true }));
good('offline', act('take-translations-offline', { pages: [ids.about], languages: ['it'] }));
check('that page only', see(it.about)[1] === 'draft' && see(it.home)[1] === 'publish');
a = act('remove-language', { language: 'it' });
check('taking a language away asks first', a.done === false && /page/.test(JSON.stringify(a)), JSON.stringify(a));
good('and does it', act('remove-language', { language: 'it', confirm: true }));
check('drafts, not deleted', see(it.home)[1] === 'draft');
fatal = acts(...names.filter(([n]) => !['import', 'prepare-to-turn-off'].includes(n)).map(([n, , required, types]) => [n, fill(required, types)])).filter((x) => x?.fatal || x?.error === 'openplug_broken');
check('strange answers at the end: none breaks', fatal.length === 0, JSON.stringify(fatal));

// Through the web, as an AI does it.
const admin = new Browser();
await admin.login();
const nonce = (await admin.open('/wp-admin/admin-ajax.php?action=rest-nonce')).text;
r = await admin.open('/wp-json/openplug/v1/actions?plugin=openplug-translations', { headers: { 'X-WP-Nonce': nonce } });
check('the list of the actions in the REST API', r.status === 200 && r.text.includes('write-pages'), `${r.status} ${r.text.slice(0, 200)}`);
check('strangers get nothing', (await guest.open('/wp-json/openplug/v1/actions')).status === 401);
const left = uninstall('openplug-translations');
check('nothing of ours is left', left.length === 0, left);
finish('actions');
