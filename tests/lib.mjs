// Small helpers to test the plugins on a throwaway WordPress, over HTTP and WP-CLI.
// Environment: SITE_URL, SITE_PATH, WP (the WP-CLI command). User and password: admin / admin.
import { execFile, execFileSync } from 'node:child_process';
import { existsSync, readFileSync } from 'node:fs';
import { promisify } from 'node:util';

export const url = process.env.SITE_URL;
export const path = process.env.SITE_PATH;
const cli = (process.env.WP ?? 'wp').split(' ');

let passed = 0;
const failed = [];
export const check = (name, ok, detail = '') => {
  if (ok) passed++;
  else failed.push(name) && console.log(`  FAIL ${name}${detail === '' ? '' : ` -- ${String(detail).slice(0, 400)}`}`);
};
export const finish = (slug) => {
  const log = `${path}/wp-content/debug.log`;
  // Two requests that write the plans of the site at the same moment: WordPress says it by itself, for any plugin.
  const race = /Cron (?:un|re)schedule event error .*could_not_set/;
  const problems = existsSync(log) ? readFileSync(log, 'utf8').split('\n').filter((l) => /openplug(?!-place|_test_)/i.test(l) && !race.test(l)) : [];
  check('no PHP notices', problems.length === 0, problems.slice(0, 5).join('\n'));
  console.log(`${slug}: ${passed} ok, ${failed.length} failed`);
  process.exit(failed.length ? 1 : 0);
};

const clean = (out) => out.split('\n').filter((l) => !l.includes('phar:///')).join('\n').trim();
export const wp = (...args) => clean(execFileSync(cli[0], [...cli.slice(1), `--path=${path}`, ...args], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'], maxBuffer: 1e8 }));
export const wpAsync = async (...args) => clean((await promisify(execFile)(cli[0], [...cli.slice(1), `--path=${path}`, ...args], { maxBuffer: 1e8 })).stdout);
/** Runs PHP inside WordPress as the admin and returns the value it returns. */
export const php = (code) => {
  const out = wp('eval', `wp_set_current_user(1); $r=(function(){${code}})(); echo "\\n@@".wp_json_encode($r);`);
  return JSON.parse(out.slice(out.lastIndexOf('\n@@') + 3));
};

const decode = (s) => s.replace(/&#0?39;|&#x27;/g, "'").replace(/&quot;/g, '"').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&#038;|&amp;/g, '&');
const attr = (tag, name) => {
  const m = tag.match(new RegExp(`\\s${name}\\s*=\\s*(?:"([^"]*)"|'([^']*)')`, 'i'));
  return m ? decode(m[1] ?? m[2]) : new RegExp(`\\s${name}(?=[\\s>/]|$)`, 'i').test(tag) ? '' : null;
};

/** Fields of a form, as a browser would send them. `find` is a piece of text inside the form. */
export function form(html, find) {
  const found = [...html.matchAll(/<form\b[^>]*>[\s\S]*?<\/form>/gi)].map((m) => m[0]).find((f) => f.includes(find));
  if (!found) throw new Error(`no form with "${find}"`);
  const fields = [];
  for (const [tag, name] of found.matchAll(/<(input|select|textarea)\b(?:[^>"']|"[^"]*"|'[^']*')*>/gi)) {
    const key = attr(tag, 'name');
    if (!key || attr(tag, 'disabled') !== null) continue;
    if (name === 'input') {
      const type = attr(tag, 'type') ?? 'text';
      if (['submit', 'button', 'file'].includes(type) || (['checkbox', 'radio'].includes(type) && attr(tag, 'checked') === null)) continue;
      fields.push([key, attr(tag, 'value') ?? 'on']);
    } else {
      const inner = found.slice(found.indexOf(tag) + tag.length).split(`</${name}>`)[0];
      if (name === 'textarea') fields.push([key, decode(inner.replace(/^\n/, ''))]);
      else {
        const options = [...inner.matchAll(/<option\b[^>]*>/gi)].map((m) => m[0]);
        const chosen = options.find((o) => attr(o, 'selected') !== null) ?? options[0];
        if (chosen) fields.push([key, attr(chosen, 'value') ?? '']);
      }
    }
  }
  return fields;
}

export class Browser {
  constructor(headers = {}) {
    this.cookies = {};
    this.headers = headers;
  }
  async open(target, options = {}) {
    const full = new URL(target.replace(/&#038;|&amp;/g, '&'), `${url}/`).href;
    const response = await fetch(full, {
      redirect: 'manual',
      ...options,
      headers: { cookie: Object.entries(this.cookies).map(([k, v]) => `${k}=${v}`).join('; '), ...this.headers, ...options.headers },
    });
    for (const line of response.headers.getSetCookie()) {
      const [pair] = line.split(';');
      const at = pair.indexOf('=');
      if (/expires=Thu, 01[ -]Jan[ -]1970|Max-Age=0/i.test(line)) delete this.cookies[pair.slice(0, at)];
      else this.cookies[pair.slice(0, at)] = pair.slice(at + 1);
    }
    const body = Buffer.from(await response.arrayBuffer());
    return { status: response.status, to: response.headers.get('location'), headers: response.headers, body, text: body.toString('utf8') };
  }
  post(target, fields, options = {}) {
    return this.open(target, { method: 'POST', body: fields instanceof FormData ? fields : new URLSearchParams(fields), ...options });
  }
  async login(user = 'admin', password = 'admin') {
    await this.open('/wp-login.php');
    return this.post('/wp-login.php', { log: user, pwd: password, 'wp-submit': 'Log In', redirect_to: `${url}/wp-admin/`, testcookie: '1' });
  }
  /** Follows redirects to the end. */
  async follow(response) {
    for (let i = 0; i < 6 && response.to; i++) response = await this.open(response.to);
    return response;
  }
  /** Changes some settings on a page, sending every other field as it is. */
  async save(page, option, changes = {}) {
    const { text } = await this.open(page);
    let fields = form(text, `name="${option}[_tab]"`);
    for (const [key, value] of Object.entries(changes)) {
      const name = `${option}[${key}]`;
      fields = fields.filter(([k]) => k !== name && k !== `${name}[]`);
      if (Array.isArray(value)) value.forEach((v) => fields.push([`${name}[]`, v]));
      else if (value !== null) fields.push([name, String(value)]);
    }
    const response = await this.post('/wp-admin/options.php', fields);
    return this.follow(response);
  }
}

/** Every tab must open, and saving it unchanged must not change the settings. */
export async function settingsPages(browser, page, option) {
  const first = await browser.open(page);
  check(`${page} opens`, first.status === 200, first.status);
  const tabs = [...new Set([...first.text.matchAll(/href="([^"]+)" class="nav-tab/g)].map((m) => decode(m[1])))];
  // On a new site the option is not there yet: the first save must create it, not only say so.
  for (const tab of tabs.length ? tabs : [page]) {
    if (!(await browser.open(tab)).text.includes(`name="${option}[_tab]"`)) continue;
    const before = php(`$o=get_option('${option}',null);delete_option('${option}');return base64_encode(serialize($o));`);
    await browser.save(tab, option);
    const kept = php(`$o=get_option('${option}');$b=unserialize(base64_decode('${before}'));null===$b?delete_option('${option}'):update_option('${option}',$b);return is_array($o)?count($o):0;`);
    check('the first save is kept', kept > 0, kept);
    break;
  }
  for (const tab of tabs.length ? tabs : [page]) {
    const { status, text } = await browser.open(tab);
    check(`${tab} complete`, status === 200 && text.includes('id="wpfooter"') && !/There has been a critical error|<b>(Warning|Fatal|Notice|Deprecated)/.test(text), status);
    // The color of a state must not be the name of a rule that hides.
    const css = readFileSync(`${path}/wp-content/plugins/${new URL(tab, url).searchParams.get('page')}/includes/settings.css`, 'utf8');
    const state = text.match(/openplug-status openplug-(\w+)/)?.[1];
    check(`${tab} shows how things are`, !state || !new RegExp(`\\.openplug-${state}\\s*\\{[^}]*display:\\s*none`).test(css), state);
    if (text.includes(`name="${option}[_tab]"`)) {
      const result = await browser.save(tab, option);
      check(`${tab} saves`, /Settings saved|<strong>Saved\./.test(result.text), result.text.match(/<div[^>]*(?:notice|error)[^>]*>[\s\S]{0,300}/)?.[0] ?? result.status);
    }
  }
}

/** The menu and the Home the plugins share. "secret" are texts that must not be in the file with the settings. */
export async function suite(admin, slug, { old = 'options-general.php', secret = [] } = {}) {
  const home = '/wp-admin/admin.php?page=openplug';
  const { status, text } = await admin.open(home);
  check('Home opens', status === 200 && text.includes('id="wpfooter"') && text.includes('Your plugins') && text.includes(`admin.php?page=${slug}`) && !/critical error|<b>(Warning|Fatal|Notice|Deprecated)/.test(text), status);
  check('one menu, with the plugin in it', (text.match(/id="toplevel_page_openplug"/g) ?? []).length === 1 && (new RegExp(`<li[^>]*><a href='admin\\.php\\?page=${slug}'`).test(text) || text.includes(`id="toplevel_page_${slug}"`))); // Some have a menu of their own.
  const from = await admin.open(`/wp-admin/${old}${old.includes('?') ? '&' : '?'}page=${slug}&tab=settings`);
  check('the old address still works', from.to?.includes(`admin.php?page=${slug}`) && from.to.includes('tab=settings') && (await admin.follow(from)).status === 200, from.to ?? from.status);
  const file = await admin.post('/wp-admin/admin-post.php', form(text, 'openplug_suite_export'));
  check('the settings leave in a file, without secrets', file.status === 200 && JSON.parse(file.text).plugins[slug] && !secret.some((s) => file.text.includes(s)), file.text.slice(0, 200));
  const send = async (content) => {
    const data = new FormData();
    for (const [k, v] of form((await admin.open(home)).text, 'openplug_suite_import')) data.append(k, v);
    data.append('file', new Blob([content]), 'settings.json');
    return (await admin.follow(await admin.post('/wp-admin/admin-post.php', data))).text;
  };
  check('and come back', (await send(file.text)).includes('Settings copied'));
  check('another file changes nothing', (await send('{"a":1}')).includes('Nothing has changed'));
  const guest = new Browser();
  for (const action of ['openplug_suite_export', 'openplug_suite_import', 'openplug_suite_save', `${slug}-setup`, `${slug}-switch`]) {
    const stranger = await guest.post('/wp-admin/admin-post.php', form(text, 'openplug_suite_export').map(([k, v]) => (k === 'action' ? [k, action] : [k, v])));
    check(`${action} is not for everybody`, stranger.status !== 200 || !stranger.text.trim(), stranger.status);
    check(`${action} without nonce`, [400, 403].includes((await admin.post('/wp-admin/admin-post.php', { action })).status) || !php(`return (bool)has_action('admin_post_${action}');`));
  }
}

/** Uninstalls through WordPress and looks for leftovers. */
export function uninstall(slug, allowed = []) {
  wp('plugin', 'deactivate', slug);
  php("delete_transient('doing_cron');return 1;");
  const cron = php("$h=[];foreach(_get_cron_array() as $t)foreach($t as $k=>$v)if(strpos($k,'openplug')===0)$h[]=$k;return $h;");
  check('no cron after deactivation', cron.length === 0, cron);
  wp('plugin', 'uninstall', slug);
  const prefix = slug.replaceAll('-', '_');
  const left = php(`global $wpdb;$l=$wpdb->esc_like('${prefix}');return array_merge(
    $wpdb->get_col("SELECT option_name FROM $wpdb->options WHERE option_name LIKE '%$l%'"),
    $wpdb->get_col("SELECT meta_key FROM $wpdb->postmeta WHERE meta_key LIKE '%$l%'"),
    $wpdb->get_col("SELECT meta_key FROM $wpdb->usermeta WHERE meta_key LIKE '%$l%'"),
    $wpdb->get_col("SELECT meta_key FROM $wpdb->termmeta WHERE meta_key LIKE '%$l%'"),
    $wpdb->get_col("SHOW TABLES LIKE '%$l%'"));`).filter((n) => !allowed.includes(n));
  if (!php("return (bool)glob(WP_PLUGIN_DIR.'/openplug-*/includes/suite.php');")) check('the last one takes the shared settings away', php("return false===get_option('openplug_suite');"));
  return left;
}
