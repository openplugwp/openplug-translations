<?php
/**
 * A line that offers visitors the language of their browser. It never moves them by itself.
 *
 * The page has the same content for everybody, so that it can be kept in a cache: assets/suggest.js looks at the
 * browser, and nothing about the visitor leaves it. Here are also the few words we say to visitors, each in the
 * language it is about.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * What we say to visitors, in the language they would go to.
 *
 * @param string $code Language.
 * @return string[] also (this page is also in…), open, close, not (this page is not in…), home (it leads to the home), near (it leads to %s), others (other languages), and lang: the language these words are in.
 */
function visitor_words( $code ) {
	static $all = null;
	if ( null === $all ) {
		$all  = array();
		$list = 'en|This page is also in English.|Open it|Close|This page is not in English.|This leads to the home page.|This leads to: %s|Other languages:
it|Questa pagina è anche in italiano.|Apri|Chiudi|Questa pagina non è in italiano.|Porta alla pagina iniziale.|Porta a: %s|Altre lingue:
es|Esta página también está en español.|Abrir|Cerrar|Esta página no está en español.|Lleva a la página de inicio.|Lleva a: %s|Otros idiomas:
fr|Cette page existe aussi en français.|Ouvrir|Fermer|Cette page n’existe pas en français.|Ce lien mène à la page d’accueil.|Ce lien mène à : %s|Autres langues :
de|Diese Seite gibt es auch auf Deutsch.|Öffnen|Schließen|Diese Seite gibt es nicht auf Deutsch.|Der Link führt zur Startseite.|Der Link führt zu: %s|Andere Sprachen:
pt|Esta página também está em português.|Abrir|Fechar|Esta página não está em português.|Leva à página inicial.|Leva a: %s|Outros idiomas:
nl|Deze pagina is er ook in het Nederlands.|Openen|Sluiten|Deze pagina is er niet in het Nederlands.|Deze link gaat naar de homepage.|Deze link gaat naar: %s|Andere talen:
pl|Ta strona jest też po polsku.|Otwórz|Zamknij|Ta strona nie jest dostępna po polsku.|Link prowadzi do strony głównej.|Link prowadzi do: %s|Inne języki:
cs|Tato stránka je také v češtině.|Otevřít|Zavřít|Tato stránka není v češtině.|Odkaz vede na úvodní stránku.|Odkaz vede na: %s|Další jazyky:
sk|Táto stránka je aj v slovenčine.|Otvoriť|Zavrieť|Táto stránka nie je v slovenčine.|Odkaz vedie na úvodnú stránku.|Odkaz vedie na: %s|Ďalšie jazyky:
sl|Ta stran je na voljo tudi v slovenščini.|Odpri|Zapri|Ta stran ni na voljo v slovenščini.|Povezava vodi na domačo stran.|Povezava vodi na: %s|Drugi jeziki:
hr|Ova je stranica dostupna i na hrvatskom.|Otvori|Zatvori|Ova stranica nije dostupna na hrvatskom.|Poveznica vodi na početnu stranicu.|Poveznica vodi na: %s|Drugi jezici:
hu|Ez az oldal magyarul is elérhető.|Megnyitás|Bezárás|Ez az oldal nem érhető el magyarul.|A hivatkozás a kezdőlapra vezet.|A hivatkozás ide vezet: %s|További nyelvek:
ro|Această pagină este și în română.|Deschide|Închide|Această pagină nu este în română.|Linkul duce la pagina principală.|Linkul duce la: %s|Alte limbi:
bg|Тази страница я има и на български.|Отваряне|Затваряне|Тази страница я няма на български.|Връзката води към началната страница.|Връзката води към: %s|Други езици:
el|Αυτή η σελίδα υπάρχει και στα ελληνικά.|Άνοιγμα|Κλείσιμο|Αυτή η σελίδα δεν υπάρχει στα ελληνικά.|Ο σύνδεσμος οδηγεί στην αρχική σελίδα.|Ο σύνδεσμος οδηγεί εδώ: %s|Άλλες γλώσσες:
ru|Эта страница есть и на русском языке.|Открыть|Закрыть|Этой страницы нет на русском языке.|Ссылка ведёт на главную страницу.|Ссылка ведёт сюда: %s|Другие языки:
uk|Ця сторінка є також українською.|Відкрити|Закрити|Цієї сторінки немає українською.|Посилання веде на головну сторінку.|Посилання веде сюди: %s|Інші мови:
sv|Den här sidan finns också på svenska.|Öppna|Stäng|Den här sidan finns inte på svenska.|Länken leder till startsidan.|Länken leder till: %s|Andra språk:
da|Denne side findes også på dansk.|Åbn|Luk|Denne side findes ikke på dansk.|Linket fører til forsiden.|Linket fører til: %s|Andre sprog:
nb|Denne siden finnes også på norsk.|Åpne|Lukk|Denne siden finnes ikke på norsk.|Lenken fører til forsiden.|Lenken fører til: %s|Andre språk:
fi|Tämä sivu on myös suomeksi.|Avaa|Sulje|Tätä sivua ei ole suomeksi.|Linkki vie etusivulle.|Linkki vie tänne: %s|Muut kielet:
et|See leht on olemas ka eesti keeles.|Ava|Sulge|Seda lehte ei ole eesti keeles.|Link viib avalehele.|Link viib siia: %s|Teised keeled:
tr|Bu sayfanın Türkçesi de var.|Aç|Kapat|Bu sayfanın Türkçesi yok.|Bağlantı ana sayfaya gider.|Bağlantı şuraya gider: %s|Diğer diller:
ca|Aquesta pàgina també és en català.|Obre|Tanca|Aquesta pàgina no és en català.|Porta a la pàgina d’inici.|Porta a: %s|Altres idiomes:
ar|هذه الصفحة متوفرة أيضًا بالعربية.|فتح|إغلاق|هذه الصفحة غير متوفرة بالعربية.|يؤدي الرابط إلى الصفحة الرئيسية.|يؤدي الرابط إلى: %s|لغات أخرى:
he|העמוד הזה קיים גם בעברית.|פתיחה|סגירה|העמוד הזה לא קיים בעברית.|הקישור מוביל לדף הבית.|הקישור מוביל אל: %s|שפות אחרות:
zh|本页面也有中文版。|打开|关闭|本页面没有中文版。|该链接通往首页。|该链接通往：%s|其他语言：
zh_TW|本頁面也有中文版。|開啟|關閉|本頁面沒有中文版。|此連結通往首頁。|此連結通往：%s|其他語言：
ja|このページは日本語でもご覧いただけます。|開く|閉じる|このページの日本語版はありません。|リンク先はホームページです。|リンク先：%s|他の言語：
ko|이 페이지는 한국어로도 볼 수 있습니다.|열기|닫기|이 페이지는 한국어로 제공되지 않습니다.|링크는 홈페이지로 연결됩니다.|링크 대상: %s|다른 언어:
vi|Trang này cũng có bằng tiếng Việt.|Mở|Đóng|Trang này không có bằng tiếng Việt.|Liên kết dẫn đến trang chủ.|Liên kết dẫn đến: %s|Ngôn ngữ khác:
id|Halaman ini juga tersedia dalam bahasa Indonesia.|Buka|Tutup|Halaman ini tidak tersedia dalam bahasa Indonesia.|Tautan ini menuju ke beranda.|Tautan ini menuju ke: %s|Bahasa lain:';
		foreach ( explode( "\n", $list ) as $line ) {
			$line            = explode( '|', $line );
			$all[ $line[0] ] = array_combine( array( 'also', 'open', 'close', 'not', 'home', 'near', 'others' ), array_slice( $line, 1 ) );
		}
	}
	$language = language( $code );
	$locale   = $language ? $language['locale'] : 'en_US';
	$short    = in_array( $locale, array( 'zh_TW', 'zh_HK' ), true ) ? 'zh_TW' : (string) strtok( $locale, '_' );
	$short    = 'nn' === $short ? 'nb' : $short;
	$words    = isset( $all[ $short ] ) ? $all[ $short ] + array( 'lang' => hreflang( $code ) ) : array(
		// We don't speak it: its name says enough.
		'also'  => $language['name'],
		'open'  => '→',
		'close' => '×',
		'not'   => 'This page is not in ' . $language['english'] . '.',
		'lang'  => 'en',
	) + $all['en'];

	/**
	 * Filters the few words we say to visitors.
	 *
	 * @param string[] $words Words, by name: also, open, close, not, home, near (keep the %s), others.
	 * @param string   $code  Language they are in.
	 */
	return array_merge( $words, (array) apply_filters( 'openplug_translations_words', $words, $code ) );
}

/**
 * What the script needs: the other languages this page is in, for any visitor.
 *
 * @return array[] Each with: lang, url, rtl, and the words.
 */
function suggestions() {
	$list = array();
	foreach ( switcher_links() as $link ) {
		if ( $link['current'] || ! $link['exact'] || ! is_public( $link['code'] ) ) {
			continue;
		}
		$words  = visitor_words( $link['code'] );
		$list[] = array(
			'lang'  => $link['lang'],
			'url'   => $link['url'],
			'rtl'   => $link['rtl'],
			'name'  => $link['name'],
			'also'  => $words['also'],
			'open'  => $words['open'],
			'close' => $words['close'],
			'label' => '×' === $words['close'] ? 'Close' : $words['close'],
		);
	}
	return $list;
}

/**
 * Puts the script on the pages that have something to offer.
 */
function prepare_suggestion() {
	if ( ! settings()->get( 'suggest' ) || previewed() || is_404() || is_preview() || '' === visit_language() ) {
		return;
	}
	$list = suggestions();
	if ( ! $list ) {
		return;
	}
	wp_enqueue_style( 'openplug-translations-switcher' );
	wp_enqueue_script(
		'openplug-translations-suggest',
		plugins_url( 'assets/suggest.js', __DIR__ ),
		array(),
		VERSION,
		array(
			'in_footer' => true,
			'strategy'  => 'defer',
		)
	);
	wp_add_inline_script(
		'openplug-translations-suggest',
		'window.openplugSuggest=' . wp_json_encode(
			array(
				'here'  => hreflang( visit_language() ),
				'pages' => $list,
			),
			JSON_HEX_TAG | JSON_UNESCAPED_UNICODE
		) . ';',
		'before'
	);
}

if ( is_active() ) {
	add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\\prepare_suggestion' );
}
