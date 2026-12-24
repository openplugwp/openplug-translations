// A shop in two languages: money and stock first. Needs WooCommerce: npm test translations -- --with woocommerce --script …/tests/shop.mjs
import { writeFileSync } from 'node:fs';
const { Browser, check, finish, path, php, uninstall, url, wp } = await import(process.env.LIB ?? './lib.mjs');
const { fresh } = await import('./fresh.mjs');
const NS = '\\OpenPlug\\Translations\\';
const j = (value) => `json_decode(base64_decode('${Buffer.from(JSON.stringify(value)).toString('base64')}'),true)`;
const main = (text) => text.replace(/<head[\s\S]*?<\/head>/, '').replace(/<script[\s\S]*?<\/script>/g, '');
const strip = (html) => main(html).replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ');
fresh();
wp('plugin', 'activate', 'woocommerce');
php(`WC_Install::create_pages();update_option('woocommerce_currency','EUR');update_option('woocommerce_coming_soon','no');update_option('woocommerce_enable_guest_checkout','yes');update_option('woocommerce_default_country','IT:TV');update_option('woocommerce_cod_settings',array('enabled'=>'yes','title'=>'Cash on delivery','description'=>'Pay at the door','instructions'=>'Have the money ready'));update_option('woocommerce_manage_stock','yes');global $wp_rewrite;$wp_rewrite->set_permalink_structure('/%postname%/');return 1;`);
// The emails are read, not sent.
writeFileSync(`${path}/wp-content/mu-plugins/openplug-test-shop.php`, `<?php add_filter('pre_wp_mail',function($no,$a){$l=(array)get_option('test_mails',array());$l[]=array($a['to'],$a['subject'],is_string($a['message'])?$a['message']:'');update_option('test_mails',$l,false);return true;},10,2);
add_filter('pre_http_request',function($no,$args,$url){return false===strpos($url,'openplug.local')?new WP_Error('off','No network'):$no;},10,3);`);
const ids = php(`$i=array();
  $i['cat']=wp_insert_term('Oils','product_cat')['term_id'];
  $s=new WC_Product_Simple();$s->set_name('Olive oil');$s->set_slug('olive-oil');$s->set_description('Pressed in our mill.');$s->set_short_description('Half a litre');$s->set_regular_price('12.50');$s->set_sku('OIL1');$s->set_manage_stock(true);$s->set_stock_quantity(3);$s->set_category_ids(array($i['cat']));$s->set_status('publish');$i['oil']=$s->save();
  $a=new WC_Product_Attribute();$a->set_name('Size');$a->set_options(array('Small','Large'));$a->set_visible(true);$a->set_variation(true);
  $v=new WC_Product_Variable();$v->set_name('Gift box');$v->set_slug('gift-box');$v->set_attributes(array($a));$v->set_category_ids(array($i['cat']));$v->set_status('publish');$i['box']=$v->save();
  foreach(array('Small'=>20,'Large'=>35) as $n=>$p){$x=new WC_Product_Variation();$x->set_parent_id($i['box']);$x->set_attributes(array('size'=>$n));$x->set_regular_price((string)$p);$x->set_manage_stock(true);$x->set_stock_quantity(5);$x->set_status('publish');$i[$n]=$x->save();}
  WC_Product_Variable::sync($i['box']);
  $c=new WC_Coupon();$c->set_code('oils10');$c->set_discount_type('percent');$c->set_amount(10);$c->set_product_categories(array($i['cat']));$c->save();
  foreach(array('shop','cart','checkout','myaccount') as $n)$i[$n]=wc_get_page_id($n);
  $i['classic_cart']=wp_insert_post(array('post_type'=>'page','post_status'=>'publish','post_title'=>'Old cart','post_content'=>'[woocommerce_cart]'));
  return $i;`);
wp('rewrite', 'flush');
const guest = new Browser();
const facts = () => php(`global $wpdb;$r=array();foreach(array(${ids.oil},${ids.box},${ids.Small},${ids.Large}) as $i){$p=wc_get_product($i);$r[]=array($p->get_name('edit'),$p->get_price('edit'),$p->get_regular_price('edit'),$p->get_sku('edit'),$p->get_stock_quantity('edit'),$p->get_status('edit'));}return $r;`);
const seen = async () => { const r = {}; for (const a of ['/shop/', '/product/olive-oil/', '/product/gift-box/', '/product-category/oils/']) { const x = await guest.open(a); r[a] = [x.status, strip(x.text).replace(/\b[0-9a-f]{10}\b|Italiano|English|Language[s]?/g, '').replace(/\s+/g, ' ').trim()]; } return r; };
// The first time in the dashboard WooCommerce puts its small cart in the header: before we look.
const first = new Browser();
await first.login();
await first.follow(await first.open('/wp-admin/'));
const before = [facts(), await seen()];
php(`${NS}add_language('it_IT');return 1;`);
check('a language, and the shop off: products are not translated', php(`return in_array('product',${NS}translatable_types(),true);`) === false);
php(`${NS}settings()->update(array('shop'=>1));return 1;`);
check('the shop is on', php(`return ${NS}is_shop_on()&&in_array('product',${NS}translatable_types(),true);`) === true);
const same = async (when) => { const now = [facts(), await seen()]; check(`${when}: names, prices, SKU and stock of the originals`, JSON.stringify(now[0]) === JSON.stringify(before[0]), JSON.stringify(now[0])); for (const a of Object.keys(before[1])) check(`${when}: ${a} in the main language`, now[1][a][0] === 200 && now[1][a][1] === before[1][a][1], (() => { const [x, y] = [now[1][a][1], before[1][a][1]]; let i = 0; while (x[i] === y[i] && i < x.length) i++; return `${x.slice(i - 60, i + 120)} <<< ${y.slice(i - 60, i + 120)}`; })()); };
await same('turned on');

// ---------------------------------------------------------------- Translating.
const words = { 'Olive oil': 'Olio d’oliva', 'Pressed in our mill.': 'Spremuto nel nostro frantoio.', 'Half a litre': 'Mezzo litro', 'Gift box': 'Scatola regalo', Size: 'Misura', Small: 'Piccola', Large: 'Grande', Shop: 'Negozio', Cart: 'Carrello', Checkout: 'Cassa', 'My account': 'Il mio conto' };
const translate = (id, slug = '') => php(`$p=${NS}open_translation(${id},'it');if(is_wp_error($p))return $p->get_error_message();$w=${j(words)};$t=array();foreach($p['sentences'] as $s)$t[$s['key']]=isset($w[$s['original']])?$w[$s['original']]:'IT '.$s['original'];$r=${NS}save_translation(${id},'it',$t,array('publish'=>true)+('${slug}'?array('slug'=>'${slug}'):array()));return is_wp_error($r)?$r->get_error_message():$r['post'];`);
const it = {};
for (const [k, slug] of [['shop', 'negozio'], ['cart', 'carrello'], ['checkout', 'cassa'], ['myaccount', 'conto'], ['oil', 'olio'], ['box', 'scatola'], ['classic_cart', 'vecchio-carrello']]) it[k] = translate(ids[k], slug);
check('pages and products translated', Object.values(it).every((i) => Number(i) > 0), JSON.stringify(it));
php(`return ${NS}save_term(${ids.cat},'it',array('name'=>'Oli'));`);
wp('rewrite', 'flush');
await same('translated');
check('the translation has no price, no SKU, no stock of its own', php(`global $wpdb;return $wpdb->get_results("SELECT meta_key,meta_value FROM $wpdb->postmeta WHERE post_id IN (${it.oil},${it.box}) AND meta_key IN ('_price','_regular_price','_sku','_stock','_manage_stock') AND meta_value NOT IN ('','no')");`).length === 0);
check('and no variation', php(`return count(get_posts(array('post_type'=>'product_variation','post_parent'=>${it.box},'post_status'=>'any')));`) === 0);

// ---------------------------------------------------------------- What visitors see.
let r = await guest.open('/it/negozio/');
let t = strip(r.text);
check('the shop in Italian', r.status === 200 && t.includes('Olio d’oliva') && t.includes('Scatola regalo') && !t.includes('Olive oil') && !t.includes('Gift box'), `${r.status} ${r.to} ${t.slice(0, 700)}`);
check('with its prices', /12[.,]50/.test(t) && /20[.,]00/.test(t) && /35[.,]00/.test(t), t.slice(0, 700));
const link = php(`return get_permalink(${it.oil});`);
r = await guest.open(link); t = strip(r.text);
check('a product in Italian', r.status === 200 && t.includes('Olio d’oliva') && t.includes('Spremuto nel nostro frantoio.') && t.includes('Mezzo litro') && /12[.,]50/.test(t) && !t.includes('Olive oil'), `${link} ${r.status} ${r.to} ${t.slice(0, 900)}`);
check('it can be bought', /name="add-to-cart"|add_to_cart_button/.test(r.text) && (r.text.includes(`value="${ids.oil}"`) || r.text.includes(`value="${it.oil}"`)));
const formTo = (text) => text.match(/<form[^>]*class="[^"]*cart[^"]*"[^>]*action="([^"]*)"/)?.[1] ?? '';
check('its form stays on the Italian page', formTo(r.text) === link, `${formTo(r.text)} ${link}`);
r = await guest.open(php(`return get_permalink(${it.box});`)); t = strip(r.text);
check('a product with choices, in Italian', r.status === 200 && t.includes('Misura') && t.includes('Piccola') && t.includes('Grande') && !t.includes('Small'), `${r.status} ${t.slice(0, 900)}`);
r = await guest.open(php(`return get_term_link(${NS}version_in(${ids.cat},'it','term'),'product_cat');`));
check('a category in Italian', r.status === 200 && strip(r.text).includes('Olio d’oliva') && strip(r.text).includes('Oli'), `${r.status} ${r.to} ${strip(r.text).slice(0, 400)}`);
r = await guest.open('/it/?s=olio&post_type=product');
check('found by its Italian name', strip(r.text).includes('Olio d’oliva') || r.to?.includes('/olio'), `${r.status} ${r.to} ${strip(r.text).slice(0, 400)}`);
r = await guest.open('/?s=olive&post_type=product');
check('and by the English one', !strip(r.text).includes('Olio') && (strip(r.text).includes('Olive oil') || r.to?.includes('olive-oil')), `${r.status} ${r.to}`);

// ---------------------------------------------------------------- Money and stock.
const store = async (b, address, body, language = '') => { const x = await b.open(`${language}/wp-json/wc/store/v1${address}`, { method: body ? 'POST' : 'GET', ...(body ? { body: JSON.stringify(body) } : {}), headers: { 'content-type': 'application/json', ...(b.nonce ? { Nonce: b.nonce } : {}), ...(b.token ? { 'Cart-Token': b.token } : {}) } }); b.nonce = x.headers.get('nonce') ?? b.nonce; b.token = x.headers.get('cart-token') ?? b.token; try { return JSON.parse(x.text); } catch { return { status: x.status, text: x.text.slice(0, 300) }; } };
const one = new Browser();
await store(one, '/cart');
let cart = await store(one, '/cart/add-item', { id: ids.oil, quantity: 1 });
check('in the cart from the English page', cart.items?.length === 1 && cart.totals.total_items === '1250', JSON.stringify(cart).slice(0, 300));
const told = await store(new Browser(), `/products/${it.oil}`);
check('asked by its number, a translation has the price of the original', told.id === ids.oil && told.prices?.price === '1250' && told.name === 'Olive oil', JSON.stringify(told).slice(0, 300));
cart = await store(one, '/cart/add-item', { id: Number(it.oil), quantity: 1 }, '/it');
check('and from the Italian one: one line, two pieces', cart.items?.length === 1 && cart.items[0].quantity === 2 && cart.items[0].id === ids.oil && cart.totals.total_items === '2500', JSON.stringify(cart.items ?? cart).slice(0, 500));
check('with the Italian name', cart.items?.[0].name === 'Olio d’oliva' || cart.items?.[0].name === 'Olio d&#8217;oliva', cart.items?.[0].name);
cart = await store(one, '/cart', null, '');
check('and the English one in English', cart.items?.[0].name === 'Olive oil', cart.items?.[0].name);
cart = await store(one, '/cart/add-item', { id: Number(it.oil), quantity: 2 }, '/it');
check('no more than the pieces there are', cart.code !== undefined && !cart.items, JSON.stringify(cart).slice(0, 300));
cart = await store(one, '/cart/apply-coupon', { code: 'oils10' }, '/it');
check('a coupon of a category takes off the same in Italian', cart.totals?.total_discount === '250', JSON.stringify(cart.totals ?? cart).slice(0, 300));
cart = await store(one, '/cart', null, '');
check('as in English', cart.totals?.total_discount === '250', JSON.stringify(cart.totals ?? cart).slice(0, 300));
r = await one.open('/it/vecchio-carrello/', { headers: {} });
// The classic way, with a form.
const two = new Browser();
r = await two.follow(await two.post(link, { 'add-to-cart': String(ids.oil), quantity: '1' }));
r = await two.open('/it/vecchio-carrello/'); t = strip(r.text);
check('the classic cart in Italian', t.includes('Olio d’oliva') && /12[.,]50/.test(t), t.slice(0, 600));
r = await two.follow(await two.open(`${link}?add-to-cart=${it.oil}`));
r = await two.open('/it/vecchio-carrello/');
check('added with the number of the translation: the same line', (r.text.match(/class="[^"]*cart_item/g) ?? []).length === 1 && /value="2"/.test(r.text), strip(r.text).slice(0, 500));
// An order from the Italian site.
const address = { first_name: 'Ada', last_name: 'Bianchi', address_1: 'Via Roma 1', city: 'Treviso', state: 'TV', postcode: '31100', country: 'IT', email: 'ada@example.test', phone: '0422123456' };
let order = await store(one, '/checkout', { billing_address: address, shipping_address: address, payment_method: 'cod' }, '/it');
check('an order from the Italian page', order.order_id > 0, JSON.stringify(order).slice(0, 500));
const kept = order.order_id ? php(`$o=wc_get_order(${order.order_id});$l=array_values($o->get_items())[0];return array($o->get_total(),$l->get_product_id(),$l->get_quantity(),$l->get_name('edit'),$o->get_meta('_openplug_translations_language'),$o->get_status(),wc_get_product(${ids.oil})->get_stock_quantity());`) : [];
check('total, product and pieces are right', kept[0] === '22.50' && kept[1] === ids.oil && kept[2] === 2, JSON.stringify(kept));
check('the stock went down once: 3 less 2', kept[6] === 1, kept[6]);
check('the order remembers the language', kept[4] === 'it', kept[4]);
cart = await store(two, '/cart', null, '');
const last = new Browser();
await store(last, '/cart');
cart = await store(last, '/cart/add-item', { id: Number(it.oil), quantity: 2 }, '/it');
check('the last piece is one, in both languages', cart.code !== undefined && !cart.items, JSON.stringify(cart).slice(0, 200));
cart = await store(last, '/cart/add-item', { id: ids.Large, quantity: 1 }, '/it');
check('a choice in the cart, in Italian', /Scatola regalo/.test(cart.items?.[0].name) && cart.totals.total_items === '3500', JSON.stringify(cart.items?.map((i) => [i.name, i.variation]) ?? cart).slice(0, 400));

// ---------------------------------------------------------------- Emails.
if (order.order_id) {
  const mails = php(`return get_option('test_mails',array());`);
  const customer = mails.filter((m) => [m[0]].flat().join().includes('ada@')).at(-1);
  check('the customer is written to in Italian', customer && customer[2].includes('Olio d’oliva') && !customer[2].includes('Olive oil'), JSON.stringify(mails.map((m) => [m[0], m[1]])));
  const owner = mails.find((m) => ![m[0]].flat().join().includes('ada@') && /order/i.test(m[1] + m[2]));
  check('the shop in its own language', owner && owner[2].includes('Olive oil') && !owner[2].includes('Olio d’oliva'), JSON.stringify(owner)?.slice(0, 300));
  php(`delete_option('test_mails');wc_get_order(${order.order_id})->update_status('completed');return 1;`);
  const done = php(`return get_option('test_mails',array());`);
  check('from the dashboard too: order completed, in Italian', done.some((m) => m[2].includes('Olio d’oliva')) && !done.some((m) => [m[0]].flat().join().includes('ada@') && m[2].includes('Olive oil')), JSON.stringify(done.map((m) => [m[0], m[1]])));
  php(`wc_create_refund(array('order_id'=>${order.order_id},'amount'=>'22.50','line_items'=>array(array_keys(wc_get_order(${order.order_id})->get_items())[0]=>array('qty'=>2,'refund_total'=>25)),'restock_items'=>true));return 1;`);
  check('a refund puts the pieces back', php(`return wc_get_product(${ids.oil})->get_stock_quantity();`) === 3);
}
await same('after an order and a refund');

// ---------------------------------------------------------------- What must not happen.
check('a translation can’t be bought, whoever asks', php(`$o=new ReflectionClass('WC_Product_Simple');$p=wc_get_product(${it.oil});return array($p?$p->get_id():0,$p?$p->get_price():null);`)[0] === ids.oil || php(`return wc_get_product(${it.oil})->is_purchasable();`) === false);
php(`$p=wc_get_product(${ids.oil});$p->set_regular_price('13.00');$p->save();return 1;`);
r = await guest.open(link);
check('a new price is in Italian at once', /13[.,]00/.test(strip(r.text)));
php(`do_action('wp');switch_to_locale('it_IT');$p=wc_get_product(${ids.oil});$p->set_regular_price('12.50');$p->save();return 1;`);
check('saved while speaking Italian, the original keeps its name', php(`return get_post(${ids.oil})->post_title;`) === 'Olive oil');
check('the shop counts each product once', php(`return count(wc_get_products(array('limit'=>-1,'status'=>'publish')));`) === 2, php(`return count(wc_get_products(array('limit'=>-1,'status'=>'publish')));`));
php(`wp_set_current_user(1);return 1;`);

// ---------------------------------------------------------------- Off, and on again.
php(`${NS}settings()->update(array('shop'=>0));return 1;`);
php(`return 1;`);
check('off: translated products are drafts', php(`return get_post_status(${it.oil});`) === 'draft', php(`return get_post_status(${it.oil});`));
await same('turned off');
php(`${NS}settings()->update(array('shop'=>1));return 1;`);
php(`return 1;`);
check('on again: they are back', php(`return get_post_status(${it.oil});`) === 'publish', php(`return get_post_status(${it.oil});`));
r = await guest.open(link);
check('and open', r.status === 200 && strip(r.text).includes('Olio d’oliva'), `${r.status} ${r.to}`);
await same('on again');
const left = uninstall('openplug-translations');
check('nothing of ours is left', left.length === 0, left);
finish('the shop');
