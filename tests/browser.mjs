// The whole work of a person who is not an expert, in a real browser and with the keyboard: a small brochure
// site goes from English to Italian, and its home to Arabic, from the first step to what visitors see.
// It needs Chrome: its path is in CHROME, or the usual one of macOS. Without it, this part is skipped.
// PICTURES=/a/folder keeps a picture of each moment, to look at.
import { spawn } from 'node:child_process';
import { existsSync, mkdirSync, mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
const { Browser, check, php, url } = await import(process.env.LIB ?? './lib.mjs');
const { fresh } = await import('./fresh.mjs');

const CHROME = process.env.CHROME ?? '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
const NS = '\\OpenPlug\\Translations\\';
const page = '/wp-admin/admin.php?page=openplug-translations';
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const j = (value) => `json_decode(base64_decode('${Buffer.from(JSON.stringify(value)).toString('base64')}'),true)`;

export async function open(cookies = {}) {
  const folder = mkdtempSync(join(tmpdir(), 'openplug-'));
  const chrome = spawn(CHROME, ['--headless=new', '--disable-gpu', ...(process.env.TRACE ? ['--enable-logging=stderr', '--v=0'] : []), '--remote-debugging-port=0', `--user-data-dir=${folder}`, '--no-first-run', '--window-size=1280,900', 'about:blank'], { stdio: ['ignore', 'ignore', 'pipe'] });
  const port = await new Promise((done, stop) => {
    let said = '';
    chrome.stderr.on('data', (data) => { said += data; const m = said.match(/DevTools listening on ws:\/\/[^:]+:(\d+)/); if (m) done(m[1]); });
    setTimeout(() => stop(new Error('Chrome does not start')), 20000).unref();
  });
  const target = (await (await fetch(`http://127.0.0.1:${port}/json`, {})).json()).find((t) => t.type === 'page');
  const ws = new WebSocket(target.webSocketDebuggerUrl);
  await new Promise((r) => { ws.onopen = r; });
  let n = 0;
  const wait = {};
  let noise = '';
  chrome.stderr.on('data', (data) => { noise = (noise + data).slice(-6000); });
  const errors = [];
  const trace = [];
  const send = (method, params = {}) => new Promise((r, stop) => {
    const id = ++n;
    const late = setTimeout(() => console.log(trace.slice(-60).join('\n')) ?? stop(new Error(`Chrome does not answer to ${method} ${JSON.stringify(params).slice(0, 200)}`)), 30000);
    wait[id] = (answer) => { clearTimeout(late); r(answer); };
    ws.send(JSON.stringify({ id, method, params }));
  });
  ws.onmessage = ({ data }) => {
    const m = JSON.parse(data);
    if (process.env.TRACE && !m.id && /Dialog|rash|frame(Start|Stop|Nav)|requestWill|responseRec|loadingF/.test(m.method)) { trace.push(`${Date.now() % 1e6} ${m.method} ${m.params.type ?? ''} ${m.params.requestId ?? m.params.frameId ?? ''} ${m.params.request?.url ?? m.params.response?.status ?? m.params.message ?? m.params.frame?.url ?? m.params.errorText ?? ''}`); }
    if (m.id) wait[m.id]?.(m.result ?? m);
    else if (m.method === 'Runtime.exceptionThrown') errors.push(m.params.exceptionDetails.exception?.description ?? m.params.exceptionDetails.text);
    else if (m.method === 'Inspector.targetCrashed') { errors.push('Chrome crashed'); console.log('  Chrome crashed', trace.slice(-25).join('\n'), noise); if (process.env.DUMPS) setTimeout(() => spawn('cp', ['-R', `${folder}/Crashpad`, `${process.env.DUMPS}/${Date.now()}`]), 1500); }
    else if (m.method === 'Page.javascriptDialogOpening') send('Page.handleJavaScriptDialog', { accept: true });
  };
  const run = async (expression) => { const r = await send('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true, userGesture: true }); return r.exceptionDetails ? `ERROR ${r.exceptionDetails.exception?.description}` : r.result?.value; };
  const until = async (expression, turns = 80) => { for (let i = 0; i < turns; i++) { if (await run(expression) === true) return true; await sleep(100); } return false; };
  const loaded = async () => { await sleep(250); return until(`location.href!=='about:blank'&&document.readyState==='complete'`, 200); };
  const go = async (path) => { await send('Page.navigate', { url: new URL(path, url).href }); return loaded(); };
  const type = (text) => send('Input.insertText', { text });
  const key = async (name, code, modifiers = 0) => { await send('Input.dispatchKeyEvent', { type: 'keyDown', key: name, windowsVirtualKeyCode: code, modifiers, text: name === 'Enter' ? '\r' : name === ' ' ? ' ' : undefined }); await send('Input.dispatchKeyEvent', { type: 'keyUp', key: name, windowsVirtualKeyCode: code, modifiers }); };
  // Back to the window: Chrome crashes now and then when the page changes under a pretended screen.
  const size = (width, height = 900) => (width === 1280 ? send('Emulation.clearDeviceMetricsOverride') : send('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile: width < 600 }));
  const cookie = async (all) => { await send('Network.clearBrowserCookies'); for (const [name, value] of Object.entries(all)) await send('Network.setCookie', { name, value, url }); };
  for (const domain of ['Page', 'Runtime', 'Network', 'Inspector']) await send(`${domain}.enable`);
  await cookie(cookies);
  await size(1280);
  let count = 0;
  const picture = async (name) => {
    if (!process.env.PICTURES) return;
    mkdirSync(process.env.PICTURES, { recursive: true });
    await sleep(300);
    writeFileSync(join(process.env.PICTURES, `${String(++count).padStart(2, '0')}-${name}.png`), Buffer.from((await send('Page.captureScreenshot', { format: 'png' })).data, 'base64'));
  };
  const close = async () => { ws.close(); chrome.kill(); await sleep(500); rmSync(folder, { recursive: true, force: true, maxRetries: 5 }); };
  return { send, run, until, go, loaded, type, key, size, cookie, picture, errors, folder, close };
}

// ------------------------------------------------------------------ The site.
const P = (text) => `<!-- wp:paragraph -->\n<p>${text}</p>\n<!-- /wp:paragraph -->`;
const H = (text) => `<!-- wp:heading -->\n<h2 class="wp-block-heading">${text}</h2>\n<!-- /wp:heading -->`;
const LIST = (...items) => `<!-- wp:list -->\n<ul class="wp-block-list">${items.map((i) => `<!-- wp:list-item -->\n<li>${i}</li>\n<!-- /wp:list-item -->`).join('\n\n')}</ul>\n<!-- /wp:list -->`;
const BUTTON = (text, to) => `<!-- wp:buttons -->\n<div class="wp-block-buttons"><!-- wp:button -->\n<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="URL${to}">${text}</a></div>\n<!-- /wp:button --></div>\n<!-- /wp:buttons -->`;
const COLUMNS = (...all) => `<!-- wp:columns -->\n<div class="wp-block-columns">${all.map((c) => `<!-- wp:column -->\n<div class="wp-block-column">${c}</div>\n<!-- /wp:column -->`).join('\n\n')}</div>\n<!-- /wp:columns -->`;
const IMAGE = (alt, caption) => `<!-- wp:image {"sizeSlug":"large"} -->\n<figure class="wp-block-image size-large"><img src="URL/wp-includes/images/media/default.png" alt="${alt}"/><figcaption class="wp-element-caption">${caption}</figcaption></figure>\n<!-- /wp:image -->`;
const QUOTE = (text, who) => `<!-- wp:quote -->\n<blockquote class="wp-block-quote">${P(text)}<cite>${who}</cite></blockquote>\n<!-- /wp:quote -->`;
const PAGES = {
  Home: [H('Olive oil from a small mill'), P('We press our <strong>olives</strong> within six hours. <a href="URL/the-mill/">See how</a>.'), COLUMNS(`${H('Taste')}\n\n${P('Fruity and gentle.')}`, `${H('Care')}\n\n${P('Picked by hand.')}`), IMAGE('Olive trees at sunset', 'Our <em>oldest</em> trees'), 'PATTERN', BUTTON('Order now', '/contact/')],
  'The mill': [P('The mill was built in <a href="URL/oils/">1912</a> by our great-grandfather.'), QUOTE('Good oil needs patience.', 'Grandfather Pietro')],
  Oils: [P('Our classic. <strong>Cold pressed</strong>, never filtered.'), LIST('Extra virgin', 'With lemon'), BUTTON('Ask the price', '/contact/')],
  Contact: [P('Write to <a href="mailto:hello@example.test">hello@example.test</a> or call.<br>Free parking.')],
  News: '',
};
const POSTS = { 'Open day': [P('Come and <em>taste</em> the new oil.')] };
const HOURS = 'Open every day from nine to six.';
const TAGLINE = 'Oil since 1912';

/** Words of another language: each word turned around, so nothing of the original stays by chance. Marks and numbers stay. */
const turn = (text) => text.split(/(<\/?\d+\/?>|&\w+;)/).map((piece, i) => (i % 2 ? piece : piece.replace(/\p{L}[\p{L}’']*/gu, (word) => [...word].reverse().join('')))).join('');
const arabic = (text) => turn(text).replace(/\p{L}+/gu, (word) => [...word.toLowerCase()].map((l) => 'ابتثجحخدذرزسشصضطظعغفقكلمنه'[Math.max(0, l.charCodeAt(0) - 97) % 26]).join(''));
const plain = (html) => html.replace(/<br>/g, '\n').replace(/<[^>]+>/g, '');

export async function browser() {
  if (!existsSync(CHROME)) return console.log('  Chrome is not here: the work of a person in the browser is skipped');
  fresh();
  const site = php(`
    foreach(get_posts(array('post_type'=>array('post','page','wp_navigation','wp_block'),'numberposts'=>-1,'post_status'=>'any')) as $p)wp_delete_post($p->ID,true);
    foreach(get_terms(array('taxonomy'=>array('category','post_tag'),'hide_empty'=>false)) as $t)if($t->term_id!=(int)get_option('default_category'))wp_delete_term($t->term_id,$t->taxonomy);
    global $wp_rewrite;$wp_rewrite->set_permalink_structure('/%postname%/');flush_rewrite_rules();
    update_option('blogname','The Old Mill');update_option('blogdescription','${TAGLINE}');wp_cache_flush();
    $n=0;$new=function($title,$content,$more=array())use(&$n){$content=is_array($content)?implode("\\n\\n",$content):$content;return wp_insert_post(wp_slash($more+array('post_type'=>'page','post_status'=>'publish','post_title'=>$title,'post_content'=>$content,'menu_order'=>++$n,'post_date'=>sprintf('2026-01-%02d 10:00:00',$n))));};
    $hours=$new('Opening hours',${j(P(HOURS))},array('post_type'=>'wp_block'));$ids=array();
    $fix=function($c)use($hours){return str_replace(array('URL','PATTERN'),array(home_url(),'<!-- wp:block {"ref":'.$hours.'} /-->'),is_array($c)?implode("\\n\\n",$c):$c);};
    foreach(${j(PAGES)} as $title=>$content)$ids[$title]=$new($title,$fix($content));
    $cat=wp_insert_term('Around the mill','category')['term_id'];
    foreach(${j(POSTS)} as $title=>$content)$ids[$title]=$new($title,$fix($content),array('post_type'=>'post','post_category'=>array($cat),'tags_input'=>array('Olives')));
    update_option('show_on_front','page');update_option('page_on_front',$ids['Home']);update_option('page_for_posts',$ids['News']);
    $link=function($t,$label=null)use($ids){return '<!-- wp:navigation-link '.wp_json_encode(array('label'=>$label?$label:$t,'type'=>'page','id'=>$ids[$t],'url'=>get_permalink($ids[$t]),'kind'=>'post-type')).' /-->';};
    $new('Main menu',$link('The mill').$link('Oils','Come here').$link('News').$link('Contact'),array('post_type'=>'wp_navigation'));
    $ids['Opening hours']=$hours;$ids['cat']=$cat;return $ids;`);
  const user = new Browser();
  await user.login();
  const guest = new Browser();
  const before = {};
  for (const [title, id] of Object.entries(site)) if (title in PAGES || title in POSTS) { const link = php(`return get_permalink(${id});`); before[title] = { link, text: (await guest.open(link)).text }; }
  const b = await open(user.cookies);
  const text = (selector) => b.run(`document.querySelector(${JSON.stringify(selector)})?.textContent.trim()`);
  const click = (selector) => b.run(`(()=>{const e=document.querySelector(${JSON.stringify(selector)});if(!e)return false;e.click();return true;})()`);
  const press = async (selector) => { const ok = await click(selector); check(`browser: there is ${selector}`, ok === true, await b.run('location.href')); await b.loaded(); };
  const fits = async (name) => {
    await b.size(390, 844);
    await sleep(250);
    const wide = await b.run(`(()=>{const d=document.documentElement;return d.scrollWidth<=d.clientWidth+1?'':[...document.querySelectorAll('#wpbody *')].filter((e)=>e.getBoundingClientRect().right>d.clientWidth+1).slice(0,4).map((e)=>e.tagName+'.'+e.className).join(' | ')||'yes'})()`);
    check(`browser: ${name} fits a telephone`, wide === '', wide);
    await b.picture(`${name.replace(/\W+/g, '-')}-390`);
    await b.size(1280);
    await sleep(150);
  };
  // In a window of its own, where the page is not used any more: Chrome crashes when it goes on from a pretended telephone to a page with a frame.
  const apart = async (name) => {
    const small = await open(user.cookies);
    await small.size(390, 844);
    await small.go(await b.run('location.href'));
    check(`browser: ${name} fits a telephone`, await small.run('document.documentElement.scrollWidth<=document.documentElement.clientWidth+1'));
    await small.picture(`${name.replace(/\W+/g, '-')}-390`);
    await small.close();
  };
  const named = (name) => b.run(`[...document.querySelectorAll('.openplug :is(input:not([type=hidden]),select,textarea,button,a,summary,iframe,[contenteditable=true])')].filter((e)=>e.getClientRects().length&&!((e.labels&&[...e.labels].some((l)=>l.textContent.trim()))||e.getAttribute('aria-label')||e.title||e.textContent.trim()&&!e.matches('textarea,select,[contenteditable]')||e.getAttribute('aria-labelledby')&&document.getElementById(e.getAttribute('aria-labelledby'))?.textContent.trim()||e.value&&e.matches('[type=submit]'))).map((e)=>e.outerHTML.slice(0,120)).join(' | ')`).then((left) => check(`browser: in ${name} everything has a name for a screen reader`, left === '', left));

  // ---------------------------------------------------------------- One page, from the first sentence to Publish.
  const here = () => b.run(`(()=>{const r=document.activeElement.closest('.openplug-pair');if(!r)return null;const f=r.querySelector('textarea,input[type=text]');return {name:f.name,original:f.dataset.original??r.querySelector('.openplug-original-text').textContent,value:f.value,number:r.dataset.number,rich:document.activeElement.isContentEditable};})()`);
  const work = async (words, skip = []) => {
    check('browser: the editor opens ready to write', await b.until(`!!document.activeElement.closest('.openplug-pair')`), await b.run('location.href'));
    await b.until(`!!document.querySelector('.openplug-page iframe')?.contentDocument?.querySelector('openplug-sentence')`, 60);
    let last = '';
    const written = [];
    for (let i = 0; i < 60; i++) {
      const now = await here();
      if (!now || now.name === last) break;
      last = now.name;
      if (!now.value && !skip.includes(now.original)) {
        const clean = now.original.replace(/<\/?\d+\/?>/g, '');
        const lines = words(clean).split('\n');
        for (let l = 0; l < lines.length; l++) { if (l) await b.key('Enter', 13, 8); if (lines[l]) await b.type(lines[l]); }
        // Then each link and each style, on its words.
        for (let turnOf = 0; turnOf < 8; turnOf++) {
          const placed = await b.run(`(()=>{const r=document.activeElement.closest('.openplug-pair');const chip=r.querySelector('.openplug-offers button');if(!chip)return false;const box=r.querySelector('.openplug-rich');const f=r.querySelector('textarea');const marks=JSON.parse(r.dataset.marks);const open=Object.keys(marks).filter((n)=>!f.value.includes('<'+n+'>')&&!f.value.includes('<'+n+'/>'));const n=open[0];const inside=(f.dataset.original.match(new RegExp('<'+n+'>([\\\\s\\\\S]*?)</'+n+'>'))||['',''])[1].replace(/<[^>]+>/g,'');window.openplugWanted=inside;return {inside};})()`);
          if (!placed) break;
          const target = words(placed.inside);
          await b.run(`(()=>{const box=document.activeElement;const w=document.createTreeWalker(box,NodeFilter.SHOW_TEXT);while(w.nextNode()){const at=w.currentNode.data.indexOf(${JSON.stringify(target)});if(at>=0){const g=document.createRange();g.setStart(w.currentNode,at);g.setEnd(w.currentNode,at+${target.length});const s=getSelection();s.removeAllRanges();s.addRange(g);break;}}box.closest('.openplug-pair').querySelector('.openplug-offers button').click();})()`);
        }
        const value = (await here()).value;
        if (value !== words(now.original)) written.push([now.original, value]);
      }
      await b.key('Enter', 13);
    }
    check('browser: what is written has the same links and bold as the original', written.length === 0, JSON.stringify(written));
    return last;
  };
  const publish = async () => { await b.run(`document.querySelector('.openplug-editor [name=publish]').focus()`); await b.key('Enter', 13); return b.until(`!document.querySelector('.openplug-said').hidden`, 100); };

  try {
    // -------------------------------------------------------------- The first steps.
    await b.go(page);
    check('browser: step one asks for the languages', /Which languages/.test(await text('.openplug h2') ?? '') || (await b.run(`document.body.textContent.includes('Which languages do you want to add?')`)));
    await b.picture('step-1');
    await b.run(`document.getElementById('openplug-find-language').focus()`);
    await b.type('ital');
    await b.key('Enter', 13);
    await b.run(`document.getElementById('openplug-find-language').select()`);
    await b.type('arab');
    check('browser: a language is found by its name in English too', await b.run(`[...document.querySelectorAll('.openplug-picker fieldset label:not([hidden])')].map((l)=>l.textContent).join().includes('العربية')`));
    await b.run(`document.querySelector('.openplug-picker [value="ar"]').click()`);
    check('browser: those chosen stay in sight', await b.run(`document.querySelectorAll('.openplug-chosen button').length`) === 2);
    await apart('step one');
    await named('step one');
    await press('form.openplug-step button[type=submit].button-primary, .openplug-setup .button-primary');
    check('browser: step two says what leaves the site', await b.run(`document.body.textContent.includes('WordPress.org receives the language')`), await b.run('location.href'));
    await b.picture('step-2');
    await b.run(`document.querySelector('[name=files][value=no]').click()`);
    await press('.openplug-setup .button-primary');
    check('browser: step three shows the real site', await b.until(`document.querySelector('.openplug-screen iframe')?.contentDocument?.querySelectorAll('.openplug-languages-list a').length>=3`, 150), await b.run('location.href'));
    await b.picture('step-3');
    await b.run(`document.querySelector('[name$="[place]"][value=corner]').click()`);
    check('browser: another choice is seen at once', await b.until(`!!document.querySelector('.openplug-screen iframe')?.contentDocument?.querySelector('.openplug-languages-corner')`, 150));
    await b.run(`document.querySelector('[name$="[place]"][value=menu]').click()`);
    await apart('step three');
    await press('.openplug-setup .button-primary');
    check('browser: step four asks who writes', await b.run(`document.querySelectorAll('.openplug-setup [name=way]').length`) === 3, await b.run('location.href'));
    await b.picture('step-4');
    await b.run(`document.querySelector('[name=way][value=me]').click()`);
    await press('.openplug-setup .button-primary');
    check('browser: it opens the home page in Italian', (await b.run('location.search')).includes(`translate=${site.Home}&to=it`), await b.run('location.href'));
    for (const [title, { link, text: was }] of Object.entries(before)) if (title === 'Home' || title === 'Oils') { const now = await guest.open(link); check(`browser: visitors see no change yet in ${title}`, now.status === 200 && now.text.replace(/\s+/g, ' ').length === was.replace(/\s+/g, ' ').length, `${now.text.length} ${was.length}`); }

    // -------------------------------------------------------------- Every page in Italian, then the home in Arabic.
    await b.until(`!!document.querySelector('.openplug-page iframe')?.contentDocument?.querySelector('openplug-sentence')`, 100);
    await b.picture('editor-new');
    await named('the editor');
    const stops = [];
    for (const [code, words] of [['it', turn], ['ar', arabic]]) {
      if (code === 'ar') {
        await b.go(`${page}&tab=pages`);
        check('browser: Italian is all there', await b.run(`document.body.textContent.includes('Italiano: 6 of 6 pages ready.')`), await text('.openplug-status'));
        await b.picture('list-half');
        await press('.openplug-next a');
        check('browser: the list goes on with the other language', (await b.run('location.search')).includes('to=ar'), await b.run('location.href'));
      }
      const seen = new Set();
      for (let i = 0; i < 40; i++) {
        const now = Number(await b.run(`new URLSearchParams(location.search).get('translate')`));
        if (seen.has(now)) { stops.push(`${now} twice in ${code}`); break; }
        seen.add(now);
        const last = await work(words, ['The Old Mill']);
        if (i === 0) {
          check('browser: the page shows the words while they are written', await b.until(`document.querySelector('.openplug-page iframe').contentDocument.body.textContent.includes(${JSON.stringify(words('Olive oil from a small mill'))})`), last);
          await b.until(`document.querySelector('.openplug-saved').textContent.startsWith('Saved')`);
          check('browser: it says that it is saved', /^Saved[.,]/.test(await text('.openplug-saved')), await text('.openplug-saved'));
          await b.picture(`editor-${code}`);
          await fits(`the editor in ${code}`);
        }
        if (!(await publish())) { stops.push(`Publish does not answer: ${now} ${await text('.openplug-saved')}`); break; }
        const said = await text('.openplug-said p');
        if (!(await b.run(`document.querySelector('.openplug-said').classList.contains('is-good')`))) { stops.push(`${now} ${code}: ${said}`); break; }
        if (i < 2) await b.picture(`published-${code}-${i}`);
        const next = await b.run(`document.querySelector('.openplug-said .button-primary')?.textContent??''`);
        if (!next || code === 'ar') break;
        await press('.openplug-said .button-primary');
      }
      check(`browser: the pages in ${code}, one after the other`, stops.length === 0 && seen.size === (code === 'it' ? 7 : 1), `${seen.size} ${stops.join(' | ')}`);
    }
    await b.go(`${page}&tab=pages`);
    await fits('the list');
    await named('the list');

    // -------------------------------------------------------------- What visitors find, starting from the switcher.
    const home = await guest.open('/');
    const found = Object.fromEntries([...home.text.matchAll(/<a href="([^"]+)" hreflang="([^"]+)"/g)].map((m) => [m[2], m[1]]));
    check('browser: the switcher of the home leads to the others', found['it-IT'] === `${url}/it/` || found.it === `${url}/it/`, JSON.stringify(found));
    const sentences = [...Object.entries({ ...PAGES, ...POSTS }).flatMap(([title, list]) => [title, ...(Array.isArray(list) ? list : [list]).flatMap((c) => plain(c).split('\n'))]), HOURS, TAGLINE, 'Around the mill', 'Come here'].map((s) => s.trim()).filter((s) => s.length > 5 && /\p{L}/u.test(s) && !s.includes('@') && !['PATTERN'].includes(s));
    const left = [];
    for (const code of ['it', 'ar']) {
      for (const title of code === 'ar' ? ['Home'] : [...Object.keys(PAGES), ...Object.keys(POSTS)]) {
        const link = php(`return get_permalink(${NS}version_in(${site[title]},'${code}'));`);
        const now = await guest.open(link);
        const body = now.text.replace(/<head[\s\S]*?<\/head>|<script[\s\S]*?<\/script>|<style[\s\S]*?<\/style>/g, '');
        const words = plain(body).replace(/&#8217;/g, '’');
        const still = sentences.filter((s) => words.includes(s));
        const heads = (now.text.match(/<link rel="alternate" hreflang=/g) ?? []).length;
        if (now.status !== 200 || !link.startsWith(`${url}/${code}/`) || (code === 'it' && still.length) || heads !== (code === 'ar' || title === 'Home' ? 4 : 3) || !now.text.includes(`<html ${code === 'ar' ? 'dir="rtl" ' : ''}lang="${code}`)) left.push(`${title} ${code}: ${now.status} ${link} ${heads} ${still.join('/')} ${now.text.match(/<html[^>]*>/)}`);
        // Links in the page stay in the language.
        if (code === 'it') for (const [, to] of body.matchAll(/href="([^"#?]+)"/g)) if (to.startsWith(url) && !to.startsWith(`${url}/${code}/`) && !/\/(wp-\w+|feed|comments|xmlrpc)|hreflang/.test(to) && ![before[title].link, `${url}/`, `${url}/it`, `${url}/ar`, `${url}/it/`, `${url}/ar/`].includes(to) && !to.startsWith(`${url}/${code === 'it' ? 'ar' : 'it'}/`)) left.push(`${title} ${code} leads to ${to}`);
      }
    }
    check('browser: visitors find all of it, with nothing left in English', left.length === 0, left.slice(0, 8).join('\n'));
    const same = [];
    for (const [title, { link, text: was }] of Object.entries(before)) {
      const now = plain((await guest.open(link)).text.replace(/<head[\s\S]*?<\/head>|<script[\s\S]*?<\/script>|<nav class="openplug[\s\S]*?<\/nav>|<style[\s\S]*?<\/style>/g, '').replace(/<li[^>]*openplug[\s\S]*?<\/li>/g, '')).replace(/\s+/g, ' ');
      for (const s of sentences) if (plain(was).includes(s) !== now.includes(s)) same.push(`${title}: ${s}`);
    }
    check('browser: the English pages say what they said', same.length === 0, same.slice(0, 5).join('\n'));
    await b.cookie({});
    for (const [name, link] of Object.entries({ 'site-it': '/it/', 'site-ar': '/ar/', 'site-en': '/' })) { await b.go(link); await b.picture(name); await b.size(390, 844); await b.picture(`${name}-390`); check(`browser: ${name} fits a telephone`, await b.run('document.documentElement.scrollWidth<=document.documentElement.clientWidth+1')); await b.size(1280); }
    await b.cookie(user.cookies);

    // -------------------------------------------------------------- Later: a sentence changes.
    php(`$p=get_post(${site['The mill']});wp_update_post(wp_slash(array('ID'=>$p->ID,'post_content'=>str_replace('needs patience','needs patience and sun',$p->post_content))));return 1;`);
    await b.go(`${page}&tab=pages`);
    check('browser: the list says it', await b.run(`document.body.textContent.includes('Some translations need another look')`));
    await press('.openplug-next a');
    await b.until(`!!document.activeElement.closest('.openplug-group.is-changed')`);
    check('browser: the changed sentence is the first, with what is different', await b.run(`document.querySelector('.openplug-group').matches('.is-changed')&&document.querySelectorAll('.openplug-group.is-changed .openplug-pair').length===1&&document.querySelector('.openplug-changes ins').textContent.includes('and sun')`));
    await b.picture('changed');
    await b.type(' leˇ');
    await b.until(`document.querySelector('.openplug-saved').textContent.includes('Update')`);
    const waits = php(`return array(get_post(${NS}version_in(${site['The mill']},'it'))->post_content,${NS}open_translation(${site['The mill']},'it')['waiting']);`);
    check('browser: on a page online, what is written waits for Update', !waits[0].includes('leˇ') && waits[1] === true, JSON.stringify(waits));
    await publish();
    check('browser: Update puts it online', php(`return get_post(${NS}version_in(${site['The mill']},'it'))->post_content;`).includes('leˇ'));

    // -------------------------------------------------------------- Things that go wrong.
    const edit = async (title, code) => { await b.go(`${page}&tab=pages&translate=${site[title]}&to=${code}`); await b.until(`!!document.querySelector('.openplug-page iframe')?.contentDocument?.querySelector('openplug-sentence')`, 100); };
    await edit('Oils', 'it');
    await b.run(`document.querySelector('.openplug-page iframe').contentDocument.querySelectorAll('openplug-sentence')[1].click()`);
    check('browser: pressing a sentence on the page goes to its field', await b.until(`document.activeElement.closest('.openplug-pair')?.dataset.number==='1'`), await b.run(`document.activeElement.outerHTML.slice(0,200)`));
    await b.send('Network.emulateNetworkConditions', { offline: true, latency: 0, downloadThroughput: 0, uploadThroughput: 0 });
    await b.type('offline');
    check('browser: without connection it says so and keeps the words', await b.until(`document.querySelector('.openplug-saved').textContent.includes('Not saved')`));
    await b.picture('offline');
    await b.send('Network.emulateNetworkConditions', { offline: false, latency: 0, downloadThroughput: -1, uploadThroughput: -1 });
    await b.run(`document.querySelector('.openplug-saved button').click()`);
    check('browser: and saves when it is back', await b.until(`document.querySelector('.openplug-saved').textContent.startsWith('Saved')`) && php(`return serialize(${NS}open_translation(${site.Oils},'it')['sentences']);`).includes('offline'));
    await b.cookie({});
    await b.type(' loggedout');
    check('browser: logged out in the meantime, it says what to do', await b.until(`document.querySelector('.openplug-saved a')?.textContent==='Log in'`), await text('.openplug-saved'));
    const again = new Browser();
    await again.login();
    await b.cookie(again.cookies);
    await b.type('!');
    check('browser: logged in again, nothing is lost', await b.until(`document.querySelector('.openplug-saved').textContent.startsWith('Saved')`, 150) && php(`return serialize(${NS}open_translation(${site.Oils},'it')['sentences']);`).includes(' loggedout!'), await text('.openplug-saved'));
    // A sentence left empty.
    php(`$p=get_post(${site.Contact});wp_update_post(wp_slash(array('ID'=>$p->ID,'post_content'=>$p->post_content."\\n\\n".${j(P('Free above one hundred euros.'))})));return 1;`);
    await edit('Contact', 'it');
    await publish();
    check('browser: what is missing is said, with the button to go there', (await b.run(`[...document.querySelectorAll('.openplug-said button')].map((x)=>x.textContent).join('|')`)).startsWith('Go to the first one|'), await text('.openplug-said'));
    await b.picture('missing');
    await b.run(`document.querySelector('.openplug-said button').click()`);
    check('browser: and it goes there', await b.run(`document.activeElement.value===''&&document.activeElement.dataset.original.startsWith('Free above')`));
    await b.type('eerf');
    await publish();
    check('browser: then it is online', await b.run(`document.querySelector('.openplug-said').classList.contains('is-good')`), await text('.openplug-said'));

    // -------------------------------------------------------------- Texts, settings, and the editor of WordPress.
    await b.go(`${page}&tab=texts&to=it`);
    check('browser: the texts of the site are those written with the home', await b.run(`[...document.querySelectorAll('.openplug-texts input[type=text]')].some((f)=>f.value===${JSON.stringify(turn(TAGLINE))})&&[...document.querySelectorAll('.openplug-texts input[type=text]')].some((f)=>f.value===${JSON.stringify(turn('Come here'))})`));
    await b.picture('texts');
    await named('the texts');
    await fits('the texts');
    await b.run(`(()=>{const f=[...document.querySelectorAll('.openplug-texts input[type=text]')].find((x)=>x.value===${JSON.stringify(turn(TAGLINE))});f.focus();f.select();})()`);
    await b.type('Olio dal 1912');
    await press('.openplug-texts .button-primary');
    check('browser: a text changed there is on the site', (await guest.open('/it/')).text.includes('Olio dal 1912'));
    await b.go(`${page}&tab=settings`);
    await b.picture('settings');
    await named('the settings');
    await fits('the settings');
    check('browser: the order can be changed', await click('.openplug-tongues li:last-child .openplug-move:not(:disabled)') && await b.loaded() && php(`return array_keys(${NS}other_languages());`).join() === 'ar,it', php(`return array_keys(${NS}other_languages());`).join());
    await b.run(`[...document.querySelectorAll('.openplug-tongues button')].find((x)=>x.textContent==='Hide it from visitors').click()`);
    await b.loaded();
    check('browser: a hidden language is not there for visitors', (await guest.open('/ar/')).status === 404 && !(await guest.open('/')).text.includes(`${url}/ar/`) && (await guest.open('/it/')).status === 200, (await guest.open('/ar/')).status);
    await b.run(`[...document.querySelectorAll('.openplug-tongues button')].find((x)=>x.textContent==='Show it to visitors').click()`);
    await b.loaded();
    check('browser: and comes back', (await guest.open('/ar/')).status === 200);
    for (const [title, words] of [['Oils', ['This is in English.', 'Italiano']], ['it', ['This is in Italiano.', 'Translation of “Oils”']]]) {
      await b.go(`/wp-admin/post.php?post=${title === 'it' ? php(`return ${NS}version_in(${site.Oils},'it');`) : site[title]}&action=edit`);
      await b.until(`!!window.wp?.data?.select('core/editor')?.getCurrentPostId?.()`, 150);
      await b.run(`wp.data.dispatch('core/preferences').set('core/edit-post','welcomeGuide',false);wp.data.dispatch('core/edit-post')?.openGeneralSidebar?.('edit-post/document');const e=wp.data.select('core/editor');if(!e.isEditorPanelOpened?.('openplug-languages/openplug-languages'))wp.data.dispatch('core/editor').toggleEditorPanelOpened('openplug-languages/openplug-languages')`);
      check(`browser: the panel in the editor of WordPress, ${title}`, await b.until(words.map((w) => `document.body.textContent.includes(${JSON.stringify(w)})`).join('&&'), 100), words);
      await b.picture(`panel-${title}`);
    }
    // More than words changed there: it says that the page is on its own.
    await b.run(`wp.data.dispatch('core/block-editor').insertBlocks(wp.blocks.createBlock('core/paragraph',{content:'In più'}));wp.data.dispatch('core/editor').savePost()`);
    check('browser: a page that goes on its own says so there', await b.until(`document.body.textContent.includes('so this page is on its own now')`, 150));
    await b.picture('alone');
    for (const [address, words] of [['/wp-admin/edit.php?post_type=page', 'Languages'], ['/wp-admin/edit.php?post_type=page&openplug_lang=it', 'from “']]) {
      await b.go(address);
      check(`browser: ${address}`, (await b.run('document.body.textContent')).includes(words));
      await b.picture('pages');
    }
    check('browser: no error of JavaScript', b.errors.filter((e) => !/Transition was aborted/.test(e)).length === 0, b.errors.slice(0, 3).join('\n'));

    // -------------------------------------------------------------- Somebody who writes, and is not the owner.
    php(`wp_insert_user(array('user_login'=>'writer','user_pass'=>'writer','user_email'=>'writer@example.test','role'=>'editor'));return 1;`);
    const writer = new Browser();
    await writer.login('writer', 'writer');
    const list = await writer.open(`${page}`);
    check('an editor of the site finds the list and no settings', list.status === 200 && list.text.includes('The pages') && !list.text.includes('tab=settings') && !list.text.includes('tab=texts'), list.status);
    const form = await writer.open(`${page}&tab=pages&translate=${site.News}&to=it`);
    const nonce = form.text.split('value="openplug_translations_save"')[1]?.match(/name="_wpnonce" value="(\w+)"/)?.[1];
    const key = form.text.match(/name="(texts\[[^\]]+\])"/)?.[1];
    check('and translates', JSON.parse((await writer.post('/wp-admin/admin-ajax.php', { action: 'openplug_translations_save', _wpnonce: nonce, id: site.News, to: 'it', [key]: 'Stampa' })).text).success === true);
    const settings = await writer.open(`${page}&tab=settings`);
    check('but the settings don’t open', !settings.text.includes('openplug_translations_remove'));
    for (const action of ['add', 'show', 'order', 'remove', 'leave', 'texts', 'files']) check(`and ${action} is refused`, (await writer.post('/wp-admin/admin-post.php', { action: `openplug_translations_${action}`, _wpnonce: nonce, to: 'it' })).status === 403);
    check('a preview is only for who translates', [403, 404].includes((await guest.open(form.text.match(/data-src="([^"]+)"/)[1].replace(/&#038;|&amp;/g, '&'))).status));
  } finally {
    await b.close();
  }
}
if (import.meta.filename === process.argv[1]) {
  await browser();
  (await import(process.env.LIB)).finish('translations in the browser');
}
