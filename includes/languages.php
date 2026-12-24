<?php
/**
 * The languages of the site: the main one, the others, and who can see them.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * Option with the languages, read at every visit.
 */
const LANGUAGES = 'openplug_translations_languages';

/**
 * Hidden taxonomy with the language of posts. A post with none is in the main language.
 */
const TAXONOMY = 'openplug_language';

/**
 * The same for categories, tags and other terms.
 */
const TERM_TAXONOMY = 'openplug_term_language';

/**
 * Languages people can choose. It is here, and not asked to WordPress.org, so that looking at the list sends nothing out.
 *
 * @return array[] Locale => code for the address, name in English, name in the language, whether it goes right to left.
 */
function known_languages() {
	static $all = null;
	if ( null === $all ) {
		$all  = array();
		$list = 'af|af|Afrikaans|Afrikaans
sq|sq|Albanian|Shqip
am|am|Amharic|አማርኛ
ar|ar|Arabic|العربية|1
ary|ary|Moroccan Arabic|العربية المغربية|1
hy|hy|Armenian|Հայերեն
as|as|Assamese|অসমীয়া
az|az|Azerbaijani|Azərbaycan dili
eu|eu|Basque|Euskara
bel|be|Belarusian|Беларуская мова
bn_BD|bn|Bengali|বাংলা
bs_BA|bs|Bosnian|Bosanski
bg_BG|bg|Bulgarian|Български
my_MM|my|Burmese|ဗမာစာ
ca|ca|Catalan|Català
ceb|ceb|Cebuano|Cebuano
zh_CN|zh|Chinese (China)|简体中文
zh_HK|zh-hk|Chinese (Hong Kong)|香港中文
zh_TW|zh-tw|Chinese (Taiwan)|繁體中文
hr|hr|Croatian|Hrvatski
cs_CZ|cs|Czech|Čeština
da_DK|da|Danish|Dansk
nl_NL|nl|Dutch|Nederlands
nl_BE|nl-be|Dutch (Belgium)|Nederlands (België)
en_US|en|English|English
en_AU|en-au|English (Australia)|English (Australia)
en_CA|en-ca|English (Canada)|English (Canada)
en_NZ|en-nz|English (New Zealand)|English (New Zealand)
en_ZA|en-za|English (South Africa)|English (South Africa)
en_GB|en-gb|English (UK)|English (UK)
eo|eo|Esperanto|Esperanto
et|et|Estonian|Eesti
fi|fi|Finnish|Suomi
fr_FR|fr|French|Français
fr_BE|fr-be|French (Belgium)|Français de Belgique
fr_CA|fr-ca|French (Canada)|Français du Canada
fur|fur|Friulian|Friulian
gl_ES|gl|Galician|Galego
ka_GE|ka|Georgian|ქართული
de_DE|de|German|Deutsch
de_AT|de-at|German (Austria)|Deutsch (Österreich)
de_CH|de-ch|German (Switzerland)|Deutsch (Schweiz)
el|el|Greek|Ελληνικά
gu|gu|Gujarati|ગુજરાતી
he_IL|he|Hebrew|עברית|1
hi_IN|hi|Hindi|हिन्दी
hu_HU|hu|Hungarian|Magyar
is_IS|is|Icelandic|Íslenska
id_ID|id|Indonesian|Bahasa Indonesia
ga|ga|Irish|Gaeilge
it_IT|it|Italian|Italiano
ja|ja|Japanese|日本語
kn|kn|Kannada|ಕನ್ನಡ
kk|kk|Kazakh|Қазақ тілі
km|km|Khmer|ភាសាខ្មែរ
ko_KR|ko|Korean|한국어
ckb|ckb|Kurdish (Sorani)|كوردی|1
lo|lo|Lao|ພາສາລາວ
lv|lv|Latvian|Latviešu valoda
lt_LT|lt|Lithuanian|Lietuvių kalba
mk_MK|mk|Macedonian|Македонски јазик
ms_MY|ms|Malay|Bahasa Melayu
ml_IN|ml|Malayalam|മലയാളം
mr|mr|Marathi|मराठी
mn|mn|Mongolian|Монгол
ne_NP|ne|Nepali|नेपाली
nb_NO|nb|Norwegian (Bokmål)|Norsk bokmål
nn_NO|nn|Norwegian (Nynorsk)|Norsk nynorsk
oci|oc|Occitan|Occitan
ps|ps|Pashto|پښتو|1
fa_IR|fa|Persian|فارسی|1
pl_PL|pl|Polish|Polski
pt_PT|pt|Portuguese|Português
pt_BR|pt-br|Portuguese (Brazil)|Português do Brasil
pa_IN|pa|Punjabi|ਪੰਜਾਬੀ
ro_RO|ro|Romanian|Română
ru_RU|ru|Russian|Русский
gd|gd|Scottish Gaelic|Gàidhlig
sr_RS|sr|Serbian|Српски језик
si_LK|si|Sinhala|සිංහල
sk_SK|sk|Slovak|Slovenčina
sl_SI|sl|Slovenian|Slovenščina
es_ES|es|Spanish|Español
es_AR|es-ar|Spanish (Argentina)|Español de Argentina
es_CL|es-cl|Spanish (Chile)|Español de Chile
es_CO|es-co|Spanish (Colombia)|Español de Colombia
es_MX|es-mx|Spanish (Mexico)|Español de México
es_PE|es-pe|Spanish (Peru)|Español de Perú
sw|sw|Swahili|Kiswahili
sv_SE|sv|Swedish|Svenska
tl|tl|Tagalog|Tagalog
ta_IN|ta|Tamil|தமிழ்
te|te|Telugu|తెలుగు
th|th|Thai|ไทย
tr_TR|tr|Turkish|Türkçe
uk|uk|Ukrainian|Українська
ur|ur|Urdu|اردو|1
uz_UZ|uz|Uzbek|O‘zbekcha
vi|vi|Vietnamese|Tiếng Việt
cy|cy|Welsh|Cymraeg';
		foreach ( explode( "\n", $list ) as $line ) {
			$line            = explode( '|', $line );
			$all[ $line[0] ] = array(
				'code'    => $line[1],
				'english' => $line[2],
				'name'    => $line[3],
				'rtl'     => isset( $line[4] ),
			);
		}
	}
	return $all;
}

/**
 * The languages of this site, as they are kept.
 *
 * @return array{main:array,others:array[]}
 */
function saved_languages() {
	$saved = get_option( LANGUAGES );
	if ( is_array( $saved ) && isset( $saved['main'], $saved['others'] ) && ( $saved['others'] || ! empty( $saved['gone'] ) ) ) {
		return $saved;
	}
	// Until there is another one, the main language is the one chosen in Settings, General.
	return array(
		'main'   => describe_locale( (string) get_option( 'WPLANG' ) ),
		'others' => array(),
	);
}

/**
 * What we know of a locale, also when it is not in our list.
 *
 * @param string $locale Locale, or empty for the English WordPress starts with.
 * @return array code, locale, name, english, rtl.
 */
function describe_locale( $locale ) {
	$locale = '' === $locale ? 'en_US' : $locale;
	$known  = known_languages();
	$near   = isset( $known[ $locale ] ) ? $locale : preg_replace( '/_(?:formal|informal|ao90)$/', '', $locale ); // Such as de_DE_formal.
	$about  = isset( $known[ $near ] ) ? $known[ $near ] : array(
		'code'    => strtolower( str_replace( '_', '-', $locale ) ),
		'english' => $locale,
		'name'    => $locale,
		'rtl'     => false,
	);
	return array( 'locale' => $locale ) + $about;
}

/**
 * The main language: the one the site had before.
 *
 * @return array code, locale, name, english, rtl.
 */
function main_language() {
	return saved_languages()['main'];
}

/**
 * The other languages.
 *
 * @return array[] Code => locale, name, english, rtl, term and taxonomy IDs, show (whether visitors may see it), live (whether it has a published page).
 */
function other_languages() {
	return saved_languages()['others'];
}

/**
 * One language of the site.
 *
 * @param string $code Code.
 * @return array|null
 */
function language( $code ) {
	$saved = saved_languages();
	if ( $saved['main']['code'] === $code ) {
		return $saved['main'];
	}
	return isset( $saved['others'][ $code ] ) ? array( 'code' => $code ) + $saved['others'][ $code ] : null;
}

/**
 * Name of a language, in that language.
 *
 * @param string $code Code.
 * @return string
 */
function language_name( $code ) {
	$language = language( $code );
	return $language ? $language['name'] : $code;
}

/**
 * Whether visitors can see a language: it has a published page, and nobody hid it.
 *
 * @param string $code Code.
 * @return bool
 */
function is_public( $code ) {
	$saved = saved_languages();
	return $saved['main']['code'] === $code || ( isset( $saved['others'][ $code ] ) && $saved['others'][ $code ]['show'] && $saved['others'][ $code ]['live'] );
}

/**
 * Languages who is looking at the site can see, the main one first. Who writes on the site sees them all.
 *
 * @return string[] Codes.
 */
function visible_languages() {
	$saved = saved_languages();
	$all   = array_map( 'strval', array_keys( $saved['others'] ) );
	if ( ! ( did_action( 'init' ) && ( current_user_can( 'edit_posts' ) || is_translator() ) ) ) {
		$all = array_values( array_filter( $all, __NAMESPACE__ . '\\is_public' ) );
	}
	return array_merge( array( $saved['main']['code'] ), $all );
}

/**
 * Folders of the plugins that give the site languages with addresses of their own.
 *
 * @return string[]
 */
function rivals() {
	/**
	 * Filters the plugins next to which ours does nothing, because two together would break the addresses. It is asked
	 * while plugins load: add yours from the folder mu-plugins.
	 *
	 * @param string[] $folders Folders in wp-content/plugins.
	 */
	return array_map(
		'strval',
		(array) apply_filters(
			'openplug_translations_rivals',
			array( 'polylang', 'polylang-pro', 'polylang-wc', 'sitepress-multilingual-cms', 'translatepress-multilingual', 'weglot', 'multilingualpress', 'multilanguage', 'wp-multilang', 'sublanguage', 'falang', 'translate-rocket', 'latw-multilingual', 'wpglobus', 'linguise', 'conveythis-translate', 'gptranslate', 'bogo', 'xili-language', 'autoglot', 'transposh-translation-filter-for-wordpress' )
		)
	);
}

/**
 * Name of another active plugin that already manages the languages. With one of those, ours does nothing.
 *
 * @return string File of the plugin, or empty.
 */
function rival() {
	static $found = null;
	if ( null === $found ) {
		$active = array_merge( (array) get_option( 'active_plugins', array() ), is_multisite() ? array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) : array() );
		$rivals = rivals();
		$found  = '';
		foreach ( $active as $file ) {
			if ( in_array( strtok( (string) $file, '/' ), $rivals, true ) || preg_match( '~^qtranslate[\w-]*/~', (string) $file ) ) {
				$found = (string) $file;
			}
		}
	}
	return $found;
}

/**
 * Whether the site has more than one language, and it is us who manage them.
 *
 * @return bool
 */
function is_active() {
	return other_languages() && ! rival();
}

/**
 * Registers the hidden taxonomies.
 */
function register_taxonomies() {
	$hidden = array(
		'public'                => false,
		'rewrite'               => false,
		'query_var'             => false,
		'hierarchical'          => false,
		'show_in_rest'          => false,
		'update_count_callback' => '__return_false', // Nobody reads how many there are.
		'labels'                => array( 'name' => __( 'Language', 'openplug-translations' ) ),
	);
	register_taxonomy( TAXONOMY, array(), $hidden );
	register_taxonomy( TERM_TAXONOMY, 'term', $hidden );
}
add_action( 'init', __NAMESPACE__ . '\\register_taxonomies', 0 );

/**
 * Gives the taxonomy to the types that can be translated, once all of them are there.
 */
function register_types() {
	foreach ( translatable_types() as $type ) {
		register_taxonomy_for_object_type( TAXONOMY, $type );
	}
}
add_action( 'init', __NAMESPACE__ . '\\register_types', 999 );

/**
 * Types of content with a page of their own that can be translated, whether they are or not. Those without one, such as
 * forms, are in possible_pieces(); those of a shop in shop_types().
 *
 * @return string[] Type => name.
 */
function possible_types() {
	$types = array();
	foreach ( get_post_types( array( 'show_ui' => true ), 'objects' ) as $type ) {
		if ( ( $type->public || 'wp_block' === $type->name ) && 'attachment' !== $type->name && ! in_array( $type->name, shop_types(), true ) ) {
			$types[ $type->name ] = $type->labels->name;
		}
	}
	return $types;
}

/**
 * Types of content that are translated.
 *
 * @return string[]
 */
function translatable_types() {
	static $kept = array();
	$off = array_map( 'strval', (array) settings()->get( 'single' ) );
	$key = implode( ',', $off ) . '|' . implode( ',', chosen_pieces() );
	if ( isset( $kept[ $key ] ) ) {
		return $kept[ $key ];
	}
	$possible = array_values( array_unique( array_merge( array_map( 'strval', array_keys( possible_types() ) ), array_filter( chosen_pieces(), 'post_type_exists' ) ) ) );

	/**
	 * Filters the types of content that have a language.
	 *
	 * @param string[] $types Names of post types.
	 */
	$types = array_values( (array) apply_filters( 'openplug_translations_types', array_diff( $possible, $off ) ) );
	if ( did_action( 'wp_loaded' ) ) {
		$kept[ $key ] = $types; // Asked many times. Before this moment some types may not be there yet.
	}
	return $types;
}

/**
 * Taxonomies whose terms are translated: the public ones of those types, and those chosen in Settings.
 *
 * @return string[]
 */
function translatable_taxonomies() {
	static $kept = array();
	$types = translatable_types();
	$off   = array_map( 'strval', (array) settings()->get( 'single' ) );
	$more  = chosen_pieces();
	$key   = implode( ',', $types ) . '|' . implode( ',', $off ) . '|' . implode( ',', $more );
	if ( isset( $kept[ $key ] ) ) {
		return $kept[ $key ];
	}
	$all = array();
	foreach ( $types as $type ) {
		foreach ( get_object_taxonomies( $type, 'objects' ) as $taxonomy ) {
			if ( ( $taxonomy->public && $taxonomy->show_ui && 'post_format' !== $taxonomy->name && ! in_array( $taxonomy->name, $off, true ) ) || in_array( $taxonomy->name, $more, true ) ) {
				$all[ $taxonomy->name ] = true;
			}
		}
	}

	/**
	 * Filters the taxonomies whose terms have a language.
	 *
	 * @param string[] $taxonomies Names.
	 */
	$all = array_values( (array) apply_filters( 'openplug_translations_taxonomies', array_map( 'strval', array_keys( $all ) ) ) );
	if ( did_action( 'wp_loaded' ) ) {
		$kept[ $key ] = $all;
	}
	return $all;
}

/**
 * Adds a language. Visitors see nothing until its first page is published.
 *
 * @param string $locale Locale, such as en_US.
 * @param string $code   Code for the address, or empty to choose it.
 * @return string|\WP_Error Code.
 */
function add_language( $locale, $code = '' ) {
	$saved = saved_languages();
	$known = known_languages();
	if ( ! isset( $known[ $locale ] ) ) {
		return new \WP_Error( 'openplug_language', __( 'Choose a language from the list. Nothing was added.', 'openplug-translations' ) );
	}
	$about = $known[ $locale ];
	$code  = '' === $code ? $about['code'] : sanitize_title( $code );
	if ( $saved['main']['locale'] === $locale ) {
		/* translators: %s: name of a language. */
		return new \WP_Error( 'openplug_language', sprintf( __( '%s is already the main language of your site.', 'openplug-translations' ), $about['name'] ) );
	}
	if ( in_array( $locale, wp_list_pluck( $saved['others'], 'locale' ), true ) ) {
		/* translators: %s: name of a language. */
		return new \WP_Error( 'openplug_language', sprintf( __( '%s is already there.', 'openplug-translations' ), $about['name'] ) );
	}
	if ( $saved['main']['code'] === $code || isset( $saved['others'][ $code ] ) ) {
		$code = strtolower( str_replace( '_', '-', $locale ) ); // English and British English: en and en-gb.
	}
	if ( ! preg_match( '/^[a-z]{2,3}(?:-[a-z0-9]{2,8})*$/', $code ) || $saved['main']['code'] === $code || isset( $saved['others'][ $code ] ) ) {
		return new \WP_Error( 'openplug_language', __( 'This short name can’t be used in the address. Use two letters, such as en or de.', 'openplug-translations' ) );
	}
	$taken = address_taken( $code );
	if ( $taken ) {
		return new \WP_Error(
			'openplug_taken',
			/* translators: 1: title of a page, 2: address such as /en/. */
			sprintf( __( 'The page “%1$s” already has the address %2$s, which this language needs. Give that page another address, then add the language. Nothing was added.', 'openplug-translations' ), $taken, '/' . $code . '/' ),
			$code
		);
	}
	$term = language_term( $code, $about['name'], TAXONOMY );
	$kind = language_term( $code, $about['name'], TERM_TAXONOMY );
	if ( ! $term || ! $kind ) {
		return new \WP_Error( 'openplug_language', __( 'The database did not accept the new language. Nothing was added. Try again, and if it happens again ask your hosting provider about database errors.', 'openplug-translations' ) );
	}
	$saved['others'][ $code ] = array(
		'locale'  => $locale,
		'name'    => $about['name'],
		'english' => $about['english'],
		'rtl'     => $about['rtl'],
		'term'    => $term,
		'kind'    => $kind,
		'show'    => 1,
		'live'    => 0,
	);
	update_option( LANGUAGES, $saved, true );
	refresh_live( $code ); // It may have been here before.

	/**
	 * Fires when a language is added.
	 *
	 * @param string $code   Code.
	 * @param string $locale Locale.
	 */
	do_action( 'openplug_translations_language_added', $code, $locale );
	return $code;
}

/**
 * Makes the hidden term of a language, or finds it.
 *
 * @param string $code     Code.
 * @param string $name     Name.
 * @param string $taxonomy One of the two taxonomies.
 * @return int Its term_taxonomy_id, or 0.
 */
function language_term( $code, $name, $taxonomy ) {
	$term = get_term_by( 'slug', $code, $taxonomy );
	if ( $term ) {
		return (int) $term->term_taxonomy_id;
	}
	$term = wp_insert_term( $name, $taxonomy, array( 'slug' => $code ) );
	if ( is_wp_error( $term ) ) {
		return 0;
	}
	// WordPress may have changed the slug, if it did we could not find it again.
	return get_term( $term['term_id'] )->slug === $code ? (int) $term['term_taxonomy_id'] : 0;
}

/**
 * Title of the page that has the address a language needs, if there is one.
 *
 * @param string $code Code.
 * @return string
 */
function address_taken( $code ) {
	$page = get_page_by_path( $code, OBJECT, array( 'page', 'post' ) );
	if ( ! $page ) {
		$found = get_posts(
			array(
				'name'        => $code,
				'post_type'   => 'any',
				'post_status' => array( 'publish', 'future', 'private' ),
				'numberposts' => 1,
				QUERY_VAR     => 'all',
			)
		);
		$page  = $found ? $found[0] : null;
		if ( $page && get_post_type_object( $page->post_type )->rewrite ) {
			$page = null; // Its address starts with the name of its type.
		}
	}
	if ( ! $page || in_array( $page->post_status, array( 'draft', 'trash', 'auto-draft', 'inherit' ), true ) ) {
		return '';
	}
	return '' === $page->post_title ? '/' . $code . '/' : $page->post_title;
}

/**
 * Keeps new pages from taking the address of a language.
 *
 * @param bool   $bad  Whether WordPress would refuse it.
 * @param string $slug Slug.
 * @return bool
 */
function reserve_slug( $bad, $slug ) {
	return $bad || ( isset( other_languages()[ $slug ] ) );
}
add_filter( 'wp_unique_post_slug_is_bad_flat_slug', __NAMESPACE__ . '\\reserve_slug', 10, 2 );
add_filter(
	'wp_unique_post_slug_is_bad_hierarchical_slug',
	static function ( $bad, $slug, $type, $parent ) {
		return reserve_slug( $bad, $slug ) && ( $bad || ! $parent );
	},
	10,
	4
);

/**
 * Shows a language to visitors, or hides it. Its pages stay published: they answer only to who writes on the site.
 *
 * @param string $code Code.
 * @param bool   $show Whether to show it.
 */
function show_language( $code, $show ) {
	$saved = saved_languages();
	if ( isset( $saved['others'][ $code ] ) ) {
		$saved['others'][ $code ]['show'] = $show ? 1 : 0;
		update_option( LANGUAGES, $saved, true );
		do_action( 'openplug_translations_visibility', $code );
	}
}

/**
 * Puts the languages in order, as visitors see them. The main one is always first.
 *
 * @param string[] $codes Codes.
 */
function order_languages( array $codes ) {
	$saved           = saved_languages();
	$first           = array_intersect_key( array_flip( array_map( 'strval', $codes ) ), $saved['others'] );
	$saved['others'] = array_replace( $first, $saved['others'] );
	update_option( LANGUAGES, $saved, true );
}

/**
 * Takes a language away from the site. Its published pages become drafts, and nothing is deleted: adding the
 * language again brings everything back.
 *
 * @param string $code Code.
 * @return int How many pages became drafts.
 */
function remove_language( $code ) {
	load_work();
	$saved = saved_languages();
	if ( ! isset( $saved['others'][ $code ] ) ) {
		return 0;
	}
	$count = park_pages( $code );
	$gone  = isset( $saved['gone'] ) ? $saved['gone'] : array();
	$gone[ $code ] = array_intersect_key( $saved['others'][ $code ], array_flip( array( 'term', 'kind', 'name' ) ) );
	unset( $saved['others'][ $code ] );
	$saved['gone'] = $gone; // Its content must stay out of the lists of the main language.
	update_option( LANGUAGES, $saved, true );
	do_action( 'openplug_translations_visibility', $code );
	return $count;
}

/**
 * Whether a language has published pages, kept with the language so that no visit has to ask.
 *
 * @param string $code Code.
 */
function refresh_live( $code ) {
	global $wpdb;
	$saved = saved_languages();
	if ( ! isset( $saved['others'][ $code ] ) ) {
		return;
	}
	unset( $saved['gone'][ $code ] );
	$parts = array_merge( array( 'wp_block' ), array_filter( chosen_pieces(), __NAMESPACE__ . '\\is_piece' ) ); // They have no page: a language with only these is still empty.
	$in    = implode( ',', array_fill( 0, count( $parts ), '%s' ) );
	$live  = (int) (bool) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->prepare(
			"SELECT p.ID FROM {$wpdb->term_relationships} r JOIN {$wpdb->posts} p ON p.ID = r.object_id WHERE r.term_taxonomy_id = %d AND p.post_status = 'publish' AND p.post_type NOT IN ($in) LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL -- Only placeholders.
			array_merge( array( $saved['others'][ $code ]['term'] ), $parts )
		)
	);
	if ( $live !== $saved['others'][ $code ]['live'] || get_option( LANGUAGES ) !== $saved ) {
		$changed                          = $live !== $saved['others'][ $code ]['live'];
		$saved['others'][ $code ]['live'] = $live;
		update_option( LANGUAGES, $saved, true );
		if ( $changed ) {
			/**
			 * Fires when a language appears to visitors, or disappears: menus and switchers of every page change.
			 *
			 * @param string $code Code.
			 */
			do_action( 'openplug_translations_visibility', $code );
		}
	}
}

add_action(
	'transition_post_status',
	static function ( $new, $old, $post ) {
		if ( $new !== $old && ( 'publish' === $new || 'publish' === $old ) && other_languages() ) {
			$code = post_language( $post->ID );
			main_language()['code'] === $code || refresh_live( $code );
		}
	},
	20,
	3
);
add_action(
	'deleted_post',
	static function () {
		foreach ( array_keys( array_filter( wp_list_pluck( other_languages(), 'live' ) ) ) as $code ) {
			refresh_live( (string) $code );
		}
	}
);
