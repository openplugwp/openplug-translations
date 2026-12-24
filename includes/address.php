<?php
/**
 * Addresses: /en/ in front of everything that is in English. The main language keeps the ones it has.
 *
 * WordPress sees a visit to /en/ as a visit to a site whose home is there, so that all its rules, and those of the
 * plugins, work as they are. A language can also have a domain in place of the folder: see domains.php.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * Name, in the address, of the language in which our editor shows a page. See preview.php.
 */
const PREVIEW = 'openplug_preview';

/**
 * The same, for the site on which one presses a sentence or a word to translate it. See on-site.php.
 */
const WORDS = 'openplug_words';

/**
 * Language of this visit.
 *
 * @param string|null $set Used at the start of the visit, and for a moment by in_language().
 * @return string Code. Empty in the dashboard and wherever no language applies.
 */
function visit_language( $set = null ) {
	static $code = '';
	if ( null !== $set ) {
		$code = $set;
	}
	return $code;
}

/**
 * Whether this visit is in a language other than the main one.
 *
 * @return bool
 */
function is_translated_visit() {
	$code = visit_language();
	return '' !== $code && main_language()['code'] !== $code;
}

/**
 * Whether the address of a language is a folder. Without permalinks it is ?lang=en.
 *
 * @return bool
 */
function uses_folders() {
	return '' !== (string) get_option( 'permalink_structure' );
}

/**
 * Finds the language of the visit from its address, before WordPress loads its texts and the theme.
 *
 * @return string
 */
function detect_language() {
	// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- Only compared with the languages there are.
	$others = other_languages();
	$main   = main_language()['code'];
	$uri    = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '';
	$page   = isset( $GLOBALS['pagenow'] ) ? $GLOBALS['pagenow'] : '';
	if ( wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) || in_array( $page, array( 'wp-login.php', 'wp-register.php', 'wp-activate.php', 'wp-signup.php' ), true ) ) {
		return '';
	}
	$sent = isset( $_REQUEST['lang'] ) && is_string( $_REQUEST['lang'] ) && ( isset( $others[ $_REQUEST['lang'] ] ) || $main === $_REQUEST['lang'] ) ? $_REQUEST['lang'] : '';
	$host = domain_language( visit_host() );
	if ( 'wp-comments-post.php' === $page ) {
		// The form says its language. One made by hand does not: then it is the one of the page.
		$own = '' === $sent && isset( $_POST['comment_post_ID'] ) && is_scalar( $_POST['comment_post_ID'] ) ? early_language( (int) $_POST['comment_post_ID'] ) : $sent;
		return '' !== $own ? $own : ( '' !== $host ? $host : $main );
	}
	$rest = isset( $_GET['rest_route'] ) || 0 === strpos( home_path_of( $uri ), rest_get_url_prefix() . '/' ); // Not /en/wp-json/: that one has its language in the address, as a page.
	if ( $rest || wp_doing_ajax() ) {
		if ( '' !== $sent || '' !== $host ) {
			return '' !== $sent ? $sent : $host;
		}
		// Asked by a page of the site that did not say its language: "Load more" on an English page wants English posts.
		$from = isset( $_SERVER['HTTP_REFERER'] ) && is_string( $_SERVER['HTTP_REFERER'] ) ? $_SERVER['HTTP_REFERER'] : '';
		if ( '' === $from || '' === address_start( $from ) || preg_match( '~/wp-(?:admin|login)~', $from ) ) {
			return '';
		}
		return language_in_address( $from );
	}
	if ( is_admin() ) {
		return '';
	}
	if ( isset( $_GET[ PREVIEW ] ) && is_string( $_GET[ PREVIEW ] ) && isset( $others[ $_GET[ PREVIEW ] ] ) ) {
		return $_GET[ PREVIEW ]; // Asked by our editor: start_preview() checks who is looking.
	}
	if ( isset( $_GET[ WORDS ] ) && is_string( $_GET[ WORDS ] ) && isset( $others[ $_GET[ WORDS ] ] ) ) {
		return $_GET[ WORDS ]; // The same for start_picking().
	}
	// phpcs:enable
	return '' !== $host ? $host : language_in_address( $uri );
}

/**
 * Address of the home, as it is saved: nobody changes it on the way.
 *
 * @return string Without the last slash.
 */
function home_base() {
	return untrailingslashit( set_url_scheme( (string) get_option( 'home' ) ) );
}

/**
 * The part of an address after the home.
 *
 * @param string $url Address or path.
 * @return string Without the first slash, and without what comes after "?".
 */
function home_path_of( $url ) {
	$path = ltrim( (string) wp_parse_url( preg_replace( '~^/{2,}~', '/', $url ), PHP_URL_PATH ), '/' );
	$home = trim( (string) wp_parse_url( home_base(), PHP_URL_PATH ), '/' );
	if ( '' !== $home && 0 === stripos( $path . '/', $home . '/' ) ) {
		$path = ltrim( (string) substr( $path, strlen( $home ) ), '/' );
	}
	return $path;
}

/**
 * Language that an address says: with its domain, its folder, or ?lang=en.
 *
 * @param string $url Address or path of this site.
 * @return string Code. Empty when it says none.
 */
function written_language( $url ) {
	$others = other_languages();
	$host   = language_domains() ? domain_language( host_of( $url ) ) : '';
	if ( '' !== $host ) {
		return $host;
	}
	if ( uses_folders() ) {
		$first = strtolower( strtok( home_path_of( $url ) . '/', '/' ) );
		return isset( $others[ $first ] ) ? $first : '';
	}
	$query = array();
	parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
	return isset( $query['lang'] ) && is_string( $query['lang'] ) && isset( $others[ $query['lang'] ] ) ? $query['lang'] : '';
}

/**
 * Language of an address. A draft being looked at has no address yet, only its number.
 *
 * @param string $url Address or path of this site.
 * @return string Code. The main language when there is none.
 */
function language_in_address( $url ) {
	$code = written_language( $url );
	if ( '' === $code ) {
		$id   = linked_id( $url );
		$code = $id ? early_language( $id ) : '';
	}
	return '' === $code ? main_language()['code'] : $code;
}

/**
 * Number of the post that an address asks for, such as ?p=12.
 *
 * @param string $url Address.
 * @return int 0 when there is none.
 */
function linked_id( $url ) {
	return preg_match( '~[?&](?:p|page_id|preview_id)=(\d+)~', $url, $match ) ? (int) $match[1] : 0;
}

/**
 * Language of a post before the taxonomies are there.
 *
 * @param int $id Post ID.
 * @return string Code, or empty for the main language.
 */
function early_language( $id ) {
	global $wpdb;
	$codes = array();
	foreach ( other_languages() as $code => $language ) {
		$codes[ $language['term'] ] = (string) $code;
	}
	if ( ! $codes ) {
		return '';
	}
	// phpcs:ignore WordPress.DB -- Only when a draft is opened by number. The list is made of integers.
	$term = (int) $wpdb->get_var( $wpdb->prepare( "SELECT term_taxonomy_id FROM {$wpdb->term_relationships} WHERE object_id = %d AND term_taxonomy_id IN (" . implode( ',', array_map( 'intval', array_keys( $codes ) ) ) . ') LIMIT 1', $id ) );
	return isset( $codes[ $term ] ) ? $codes[ $term ] : '';
}

/**
 * Home of a language.
 *
 * @param string $code Code.
 * @return string
 */
function home_of( $code ) {
	return address_in( home_base() . '/', $code );
}

/**
 * The first part of an address of this site, up to its home: https://example.com, or the domain of a language.
 *
 * @param string $url Address.
 * @return string Empty when it is of another site.
 */
function address_start( $url ) {
	static $patterns = array();
	$home    = (string) get_option( 'home' );
	$domains = language_domains();
	$key     = $home . '|' . implode( '|', $domains );
	if ( ! isset( $patterns[ $key ] ) ) {
		$hosts = array();
		foreach ( array_merge( array( main_host() ), array_values( $domains ) ) as $host ) {
			$hosts[] = preg_quote( $host, '~' );
		}
		$path             = trim( (string) wp_parse_url( $home, PHP_URL_PATH ), '/' );
		$patterns[ $key ] = '~^(?:https?:)?//(?:' . implode( '|', $hosts ) . ')' . ( '' === $path ? '' : '/' . preg_quote( $path, '~' ) ) . '(?=[/?#]|$)~i';
	}
	return preg_match( $patterns[ $key ], $url, $match ) ? $match[0] : '';
}

/**
 * An address of this site, in a language. It changes only the folder of the language, or its domain.
 *
 * @param string $url  Address.
 * @param string $code Code.
 * @return string
 */
function address_in( $url, $code ) {
	$start = address_start( $url );
	if ( '' === $start ) {
		return $url; // Another site.
	}
	$rest   = (string) substr( $url, strlen( $start ) );
	$others = other_languages();
	if ( ! uses_folders() ) {
		$url = remove_query_arg( 'lang', $url );
		return isset( $others[ $code ] ) ? add_query_arg( 'lang', $code, $url ) : $url;
	}
	if ( preg_match( '~^/([^/?#]+)(?=[/?#]|$)~', $rest, $first ) && isset( $others[ strtolower( $first[1] ) ] ) ) {
		$rest = (string) substr( $rest, strlen( $first[0] ) );
	}
	$domain = domain_of( $code );
	if ( language_domains() ) {
		$start = with_host( $start, '' === $domain ? main_host() : $domain );
	}
	return $start . ( isset( $others[ $code ] ) && '' === $domain ? '/' . $code : '' ) . ( '' === $rest ? '/' : $rest );
}

/**
 * Starts the visit: from here on WordPress knows the language.
 */
function start_visit() {
	$code = detect_language();
	visit_language( $code );
	if ( '' === $code || ! is_translated_visit() ) {
		return;
	}
	add_filter( 'locale', __NAMESPACE__ . '\\visit_locale' );
	add_action( 'after_setup_theme', __NAMESPACE__ . '\\visit_direction', 0 );
	on_domain() && start_domain();
	if ( ! wp_doing_ajax() && ! isset( $_GET['rest_route'] ) && 0 !== strpos( home_path_of( isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '' ), rest_get_url_prefix() . '/' ) ) { // phpcs:ignore WordPress.Security -- Only compared.
		add_filter( 'do_parse_request', __NAMESPACE__ . '\\move_home', PHP_INT_MAX );
	}
}

/**
 * Locale of the visit.
 *
 * @param string $locale Locale of the site.
 * @return string
 */
function visit_locale( $locale ) {
	$language = language( visit_language() );
	return $language ? $language['locale'] : $locale;
}

/**
 * Direction of the text, also when the files of the language are not there.
 */
function visit_direction() {
	$language = language( visit_language() );
	if ( $language && isset( $GLOBALS['wp_locale'] ) ) {
		$GLOBALS['wp_locale']->text_direction = $language['rtl'] ? 'rtl' : 'ltr';
	}
}

/**
 * From when WordPress reads the address, the home of the site is the one of the language.
 *
 * @param bool $parse Whether WordPress reads it.
 * @return bool
 */
function move_home( $parse ) {
	add_filter( 'home_url', __NAMESPACE__ . '\\visit_home', 10, 4 );
	return $parse;
}

/**
 * Home of the visit. Only the home: other addresses are written by who knows their language.
 *
 * @param string      $url    Address.
 * @param string      $path   Path asked.
 * @param string|null $scheme Scheme.
 * @param int|null    $blog   Site of the network.
 * @return string
 */
function visit_home( $url, $path, $scheme = null, $blog = null ) {
	if ( ! is_translated_visit() || 'rest' === $scheme || ( $blog && get_current_blog_id() !== (int) $blog ) ) {
		return $url;
	}
	if ( ! in_array( $path, array( '', '/', null ), true ) ) {
		if ( is_this_page( $path ) ) {
			return address_in( $url, visit_language() );
		}
		// A domain has a sitemap of its own.
		return on_domain() && is_string( $path ) && 0 === strpos( ltrim( $path, '/' ), 'wp-sitemap' ) ? address_in( $url, visit_language() ) : $url;
	}
	if ( ! uses_folders() ) {
		return $path ? address_in( $url, visit_language() ) : $url;
	}
	$url = address_in( $url, visit_language() );
	return $path ? $url : untrailingslashit( $url );
}

/**
 * Whether a path is the one of the page being shown. WordPress knows it without the folder of the language, and many
 * themes write home_url( $wp->request ) for "this page": in the filters of a shop, in forms, in links to share.
 *
 * @param mixed $path Path.
 * @return bool
 */
function is_this_page( $path ) {
	$here = isset( $GLOBALS['wp']->request ) ? trim( (string) $GLOBALS['wp']->request, '/' ) : '';
	return '' !== $here && is_string( $path ) && trim( strtok( $path, '?#' ), '/' ) === $here;
}

/**
 * Whether the requests that a page makes after it has loaded say their language.
 *
 * @return bool
 */
function names_requests() {
	/**
	 * Filters whether addresses of REST are /en/wp-json/ on the English pages, and requests to admin-ajax.php have
	 * lang=en. Without them, the language is guessed from the page that asks.
	 *
	 * @param bool $names Whether they do.
	 */
	return is_translated_visit() && (bool) apply_filters( 'openplug_translations_requests', true );
}

/**
 * Address of REST on a translated page: with the language in it, each language has its own answers, also in a cache.
 *
 * @param string      $url    Address.
 * @param string      $path   Path asked.
 * @param int|null    $blog   Site of the network.
 * @param string|null $scheme Scheme.
 * @return string
 */
function visit_rest( $url, $path = '', $blog = null, $scheme = 'rest' ) {
	if ( is_rest() || ( $blog && get_current_blog_id() !== (int) $blog ) || $GLOBALS['wp_rewrite']->using_index_permalinks() || ! names_requests() ) {
		return $url;
	}
	if ( uses_folders() ) {
		// The page can be seen from another domain, by who writes on the site: a request to the other one would be refused.
		return '' === domain_of( visit_language() ) || on_domain() ? address_in( $url, visit_language() ) : $url;
	}
	return str_replace( '?rest_route=', '?lang=' . rawurlencode( visit_language() ) . '&rest_route=', $url ); // Before it: themes add their part at the end.
}

/**
 * Prints what adds the language to the requests for admin-ajax.php, whoever makes them. Not in the address of the file,
 * because themes write "?action=" after it.
 */
function print_requests() {
	if ( ! names_requests() || on_domain() ) {
		return;
	}
	wp_print_inline_script_tag( '(l=>{const a=u=>{const s=String(u);return/\/admin-ajax\.php(?:[?#]|$)/.test(s)&&!/[?&]lang=/.test(s)?s.replace(/^[^#]*/,b=>b+(b.includes("?")?"&":"?")+"lang="+l):u},x=XMLHttpRequest.prototype,o=x.open,f=window.fetch;x.open=function(m,u,...r){return o.call(this,m,a(u),...r)};if(f)window.fetch=function(u,...r){return f.call(this,typeof u==="string"||u instanceof URL?a(u):u,...r)}})(' . wp_json_encode( visit_language() ) . ');' );
}

/**
 * Adds the language to the form for comments: its errors are written in the language of the page.
 *
 * @param string $html Hidden fields of the form.
 * @return string
 */
function comment_language( $html ) {
	return is_translated_visit() ? $html . '<input type="hidden" name="lang" value="' . esc_attr( visit_language() ) . '">' : $html;
}

/**
 * Runs something as if the visit was in another language.
 *
 * @param string   $code Code.
 * @param callable $do   What to run.
 * @return mixed What it returns.
 */
function in_language( $code, $do ) {
	$before = visit_language();
	visit_language( $code );
	try {
		return $do();
	} finally {
		visit_language( $before );
	}
}

/**
 * Address of a post, in its language. The front page of each language is its home.
 *
 * @param string       $url  Address.
 * @param \WP_Post|int $post Post.
 * @return string
 */
function post_address( $url, $post ) {
	$id   = is_object( $post ) ? (int) $post->ID : (int) $post;
	$type = is_object( $post ) ? $post->post_type : get_post_type( $id );
	if ( is_piece( (string) $type ) ) {
		return $url; // It has no address of its own.
	}
	if ( ! in_array( $type, get_taxonomy( TAXONOMY ) ? get_taxonomy( TAXONOMY )->object_type : array(), true ) ) {
		// In one language only, and there in all of them: it opens among the menus of the visit.
		return is_translated_visit() && in_array( $type, shared_types(), true ) ? address_in( $url, visit_language() ) : $url;
	}
	$code  = post_language( $id );
	$front = 'page' === $type ? front_page() : 0;
	if ( $front && ( $front === $id || ( main_language()['code'] !== $code && version_in( $front, $code ) === $id ) ) && 'publish' === get_post_status( $id ) ) {
		return home_of( $code );
	}
	return address_in( $url, $code );
}

/**
 * Page chosen as home, in the main language.
 *
 * @return int 0 when the home shows the last posts.
 */
function front_page() {
	return 'page' === get_option( 'show_on_front' ) ? raw_page( 'page_on_front' ) : 0;
}

/**
 * One of the pages chosen in the settings of WordPress, as it is saved.
 *
 * @param string $option Option.
 * @return int
 */
function raw_page( $option ) {
	raw_options( true );
	$id = (int) get_option( $option );
	raw_options( false );
	return $id;
}

/**
 * Whether visit_page() has to leave the options alone for a moment.
 *
 * @param bool|null $set New value.
 * @return bool
 */
function raw_options( $set = null ) {
	static $raw = false;
	if ( null !== $set ) {
		$raw = $set;
	}
	return $raw;
}

/**
 * Home, posts page and privacy page in the language of the visit.
 *
 * @param mixed $id Page of the main language.
 * @return mixed
 */
function visit_page( $id ) {
	if ( raw_options() || ! (int) $id || ! is_translated_visit() || ! did_action( 'init' ) || previewed() === (int) $id ) {
		return $id;
	}
	static $primed = false;
	if ( ! $primed ) {
		$primed = true; // Home and posts page are asked at every visit: both together.
		prime( array( (int) $id, raw_page( 'page_on_front' ), raw_page( 'page_for_posts' ) ) );
	}
	$own = version_in( (int) $id, visit_language() );
	if ( $own ) {
		$status = get_post_status( $own );
		if ( 'publish' === $status || ( 'trash' !== $status && current_user_can( 'edit_post', $own ) && is_preview_of( $own ) ) ) {
			return $own;
		}
	}
	return doing_filter( 'option_wp_page_for_privacy_policy' ) ? $id : 0;
}

/**
 * Whether the visit is the preview of a post.
 *
 * @param int $id Post ID.
 * @return bool
 */
function is_preview_of( $id ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only compared.
	return isset( $_GET['preview'] ) && in_array( (string) $id, array( isset( $_GET['page_id'] ) ? $_GET['page_id'] : '', isset( $_GET['p'] ) ? $_GET['p'] : '', isset( $_GET['preview_id'] ) ? $_GET['preview_id'] : '' ), true ); // phpcs:ignore WordPress.Security
}

/**
 * Address of a term, in its language.
 *
 * @param string   $url      Address.
 * @param \WP_Term $term     Term.
 * @param string   $taxonomy Taxonomy.
 * @return string
 */
function term_address( $url, $term, $taxonomy ) {
	if ( ! in_array( $taxonomy, translatable_taxonomies(), true ) ) {
		return is_translated_visit() && in_array( $taxonomy, shared_taxonomies(), true ) ? address_in( $url, visit_language() ) : $url;
	}
	$code = language_of_object( $term->term_id, 'term' );
	$url  = address_in( $url, $code );
	return main_language()['code'] === $code ? $url : short_term_address( $url, $term, $taxonomy, $code );
}

/**
 * Address of a list that every language has: dates, authors, search, feeds.
 *
 * @param string $url Address.
 * @return string
 */
function list_address( $url ) {
	return is_translated_visit() ? address_in( $url, visit_language() ) : $url;
}

/**
 * Answers that the page is not there: a visitor asked for a language that is not online.
 */
function not_found() {
	$GLOBALS['wp_query']->set_404();
	status_header( 404 );
	nocache_headers();
	// WordPress would look for a page with a similar address, and tell that something is there.
	remove_action( 'template_redirect', 'redirect_canonical' );
	remove_action( 'template_redirect', 'wp_old_slug_redirect' );
}

/**
 * Where a visit goes when the page it found is in another language.
 *
 * @param int    $id   Post or term that was found.
 * @param string $code Language of the visit.
 * @param string $kind post or term.
 * @return array{0:string,1:int}|array{} Address and status. Empty: the page is not there.
 */
function right_place( $id, $code, $kind = 'post' ) {
	$main = main_language()['code'];
	$own  = $main === $code ? 0 : version_in( $id, $code, $kind );
	$link = 'term' === $kind ? 'get_term_link' : 'get_permalink';
	if ( $own && ( 'term' === $kind ? get_term( $own ) instanceof \WP_Term : 'publish' === get_post_status( $own ) ) ) {
		return array( $link( $own ), 301 ); // Only the word was the one of another language.
	}
	if ( ! in_array( language_of_object( $id, $kind ), visible_languages(), true ) || ( $main !== $code && 'none' === settings()->get( 'missing' ) ) ) {
		return array();
	}
	// Maybe tomorrow the translation is there, with this same address: browsers must not remember.
	return array( $link( $id ), $main === $code ? 301 : 302 );
}

/**
 * Sends each page to its own address, and hides the languages that visitors can't see yet.
 */
function send_to_address() {
	$code = visit_language();
	if ( '' === $code || previewed() || is_preview() || is_robots() || is_favicon() || is_404() && ! is_translated_visit() ) {
		return;
	}
	if ( is_translated_visit() && ! in_array( $code, visible_languages(), true ) ) {
		not_found();
		return;
	}
	$own = domain_address();
	if ( '' !== $own ) {
		wp_safe_redirect( $own, 301, 'OpenPlugWP' );
		exit;
	}
	$front = front_page();
	if ( is_translated_visit() && $front && ! visit_page( $front ) && '' === trim( (string) $GLOBALS['wp']->request, '/' ) && is_home() && ! is_search() && ! is_feed() ) {
		// Some pages are translated, and the home is not yet.
		wp_safe_redirect( home_of( main_language()['code'] ), 302, 'OpenPlugWP' );
		exit;
	}
	$to = null;
	if ( is_singular() ) {
		$id = get_queried_object_id();
		if ( $id && in_array( get_post_type( $id ), translatable_types(), true ) && post_language( $id ) !== $code ) {
			$to = right_place( $id, $code );
		}
	} elseif ( is_category() || is_tag() || is_tax() ) {
		$term = get_queried_object();
		if ( $term instanceof \WP_Term && in_array( $term->taxonomy, translatable_taxonomies(), true ) && language_of_object( $term->term_id, 'term' ) !== $code ) {
			$to = right_place( $term->term_id, $code, 'term' );
		}
	}
	if ( array() === $to ) {
		not_found();
	} elseif ( $to && is_string( $to[0] ) && '' !== $to[0] ) {
		wp_safe_redirect( is_feed() ? trailingslashit( $to[0] ) . 'feed/' : $to[0], $to[1], 'OpenPlugWP' );
		exit;
	}
}

/**
 * Lets WordPress find the page behind an address, in any language.
 *
 * @param string $url Address.
 * @return string
 */
function plain_address( $url ) {
	if ( ! uses_folders() || '' === address_start( $url ) ) {
		return $url;
	}
	// WordPress takes away the home it knows, which during a visit in English is /en/.
	$code = is_translated_visit() && has_filter( 'home_url', __NAMESPACE__ . '\\visit_home' ) ? visit_language() : main_language()['code'];
	// Two languages can have the same word: WordPress would find only one of the two pages.
	$found = '' === trim( home_path_of( $url ), '/' ) ? array() : posts_at( array( $url ) );
	if ( isset( $found[ $url ] ) ) {
		return add_query_arg( 'p', $found[ $url ], address_in( home_base() . '/', $code ) );
	}
	return address_in( $url, $code );
}

/**
 * An address of this site in full, without what comes after "?".
 *
 * @param string $url Address, or path from the root.
 * @return string Empty for other sites, the dashboard and files.
 */
function full_address( $url ) {
	$url = (string) preg_replace( '~[?#].*$~s', '', trim( $url ) );
	if ( '' === $url ) {
		return ''; // A place on the same page.
	}
	if ( '/' === $url[0] ) {
		$url = 0 === strpos( $url, '//' ) ? set_url_scheme( 'http:' . $url ) : visit_origin() . $url;
	}
	return '' === address_start( $url ) || preg_match( '~/(?:wp-(?:admin|content|includes|json)(?:/|$)|(?!index\.php)[^/]+\.(?!html?$)\w{2,5}$)~i', (string) wp_parse_url( $url, PHP_URL_PATH ) ) ? '' : $url;
}

/**
 * An address as something to compare: without scheme, capital letters in the domain and last slash.
 *
 * @param string $url Address.
 * @return string
 */
function address_key( $url ) {
	return host_of( $url ) . '/' . trim( rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) ), '/' );
}

/**
 * Last word of an address, as the database has it.
 *
 * @param string $url Address in full.
 * @return string Empty for the home.
 */
function last_word( $url ) {
	$path = preg_replace( '~/(?:page/\d+|feed(?:/\w+)?)$|\.html?$~', '', trim( home_path_of( $url ), '/' ) );
	$path = explode( '/', (string) $path );
	return sanitize_title( rawurldecode( end( $path ) ) );
}

/**
 * Pages behind some addresses, whatever their language, found with one query whatever their number.
 *
 * @param string[]      $urls  Addresses.
 * @param string[]|null $types Types of content. Null: those that have a language.
 * @return int[] Address => post ID.
 */
function posts_at( array $urls, $types = null ) {
	global $wpdb;
	$all   = array();
	$types = null === $types ? translatable_types() : $types;
	$main  = main_language()['code'];
	foreach ( array_unique( $urls ) as $url ) {
		$full = full_address( $url );
		$word = '' === $full ? '' : last_word( $full );
		if ( '' !== $word ) {
			$all[ $url ] = array( $word, address_key( address_in( $full, language_in_address( $full ) ) ), address_key( address_in( $full, $main ) ) );
		}
	}
	if ( ! $all || ! $types ) {
		return array();
	}
	$names = array_values( array_unique( array_column( $all, 0 ) ) );
	// phpcs:ignore WordPress.DB -- One question for all the links of a page.
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_name, post_type FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_name IN (" . implode( ',', array_fill( 0, count( $names ), '%s' ) ) . ') AND post_type IN (' . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ')', array_merge( $names, array_values( $types ) ) ) );
	$ids  = array_map( 'intval', wp_list_pluck( (array) $rows, 'ID' ) );
	_prime_post_caches( $ids, false, false );
	prime( $ids );
	$found = array();
	foreach ( (array) $rows as $row ) {
		$link = (string) get_permalink( (int) $row->ID );
		$own  = in_array( $row->post_type, translatable_types(), true );
		$link = address_key( $own ? $link : address_in( $link, $main ) ); // What has no language is the same in all.
		foreach ( $all as $url => $one ) {
			if ( $one[0] === $row->post_name && $one[ $own ? 1 : 2 ] === $link ) {
				$found[ $url ] = (int) $row->ID;
			}
		}
	}
	return $found;
}

/**
 * Categories, tags and other terms behind some addresses, found with one query.
 *
 * @param string[] $urls Addresses in full.
 * @return \WP_Term[] Address => term.
 */
function terms_at( array $urls ) {
	global $wpdb;
	$main  = main_language()['code'];
	$all   = array();
	$names = array();
	foreach ( $urls as $url ) {
		$word = last_word( $url );
		if ( '' !== $word ) {
			$code        = language_in_address( $url );
			$bare        = (string) preg_replace( '~/page/\d+/?$~', '/', $url );
			$all[ $url ] = array( address_key( $bare ), address_key( address_in( $bare, $main ) ) );
			$names[]     = $word;
			if ( $main !== $code ) {
				$names[] = $word . '-' . $code; // As slugs.php keeps them.
			}
		}
	}
	$taxonomies = array_merge( translatable_taxonomies(), shared_taxonomies() );
	if ( ! $all || ! $taxonomies ) {
		return array();
	}
	$names = array_values( array_unique( $names ) );
	// phpcs:ignore WordPress.DB -- One question for all the links of a page that are not posts.
	$ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT t.term_id FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} x ON x.term_id = t.term_id WHERE t.slug IN (" . implode( ',', array_fill( 0, count( $names ), '%s' ) ) . ') AND x.taxonomy IN (' . implode( ',', array_fill( 0, count( $taxonomies ), '%s' ) ) . ')', array_merge( $names, $taxonomies ) ) ) );
	_prime_term_caches( $ids, false );
	prime( $ids, 'term' );
	$found = array();
	foreach ( $ids as $id ) {
		$term = get_term( $id );
		$link = $term instanceof \WP_Term ? get_term_link( $term ) : '';
		if ( ! is_string( $link ) || '' === $link ) {
			continue;
		}
		$own  = in_array( $term->taxonomy, translatable_taxonomies(), true );
		$link = address_key( $own ? $link : address_in( $link, $main ) );
		foreach ( $all as $url => $one ) {
			if ( $one[ $own ? 0 : 1 ] === $link ) {
				$found[ $url ] = $term;
			}
		}
	}
	return $found;
}

/**
 * A list that has the same address in every language: the archive of a type, of a day or of an author.
 *
 * @param string $url  Address in full.
 * @param string $code Language wanted.
 * @return string Its address there. Empty when it is not a list, or has nothing in that language.
 */
function list_in( $url, $code ) {
	global $wp_rewrite;
	static $archives = null;
	static $lists    = null;
	$main = main_language()['code'];
	if ( null === $archives || null === $lists ) {
		$archives = array();
		$lists    = array();
		foreach ( array_merge( translatable_types(), shared_types() ) as $type ) {
			$link = 'post' === $type ? false : get_post_type_archive_link( $type );
			if ( $link ) {
				$archives[ address_key( words_in_address( address_in( $link, $main ), $main ) ) ] = $type;
			}
		}
		foreach ( array( $wp_rewrite->get_year_permastruct(), $wp_rewrite->get_month_permastruct(), $wp_rewrite->get_day_permastruct(), $wp_rewrite->get_author_permastruct(), $wp_rewrite->get_search_permastruct() ) as $rule ) {
			if ( $rule ) {
				$lists[] = strtr(
					preg_quote( trim( $rule, '/' ), '~' ),
					array(
						'%year%'     => '\d{4}',
						'%monthnum%' => '\d{1,2}',
						'%day%'      => '\d{1,2}',
						'%author%'   => '[^/]+',
						'%search%'   => '[^/]+',
					)
				);
			}
		}
	}
	$bare = preg_replace( '~/(?:page/\d+|feed(?:/\w+)?)/?$~', '/', words_in_address( address_in( $url, $main ), $main ) );
	$key  = address_key( $bare );
	if ( isset( $archives[ $key ] ) ) {
		return in_array( $archives[ $key ], translatable_types(), true ) && ! language_has( $archives[ $key ], $code ) ? '' : words_in_address( address_in( $url, $code ), $code );
	}
	return $lists && preg_match( '~^(?:' . implode( '|', $lists ) . ')$~', trim( rawurldecode( home_path_of( $bare ) ), '/' ) ) ? words_in_address( address_in( $url, $code ), $code ) : '';
}

/**
 * Whether a language has something of a type online: a list with nothing in it leads nowhere.
 *
 * @param string $type Type of content.
 * @param string $code Language.
 * @return bool
 */
function language_has( $type, $code ) {
	global $wpdb;
	$key = 'has-' . $type . '-' . $code . wp_cache_get_last_changed( 'posts' ) . wp_cache_get_last_changed( 'terms' );
	$has = wp_cache_get( $key, 'openplug_translations' );
	if ( false === $has ) {
		// phpcs:ignore WordPress.DB -- Kept in the cache.
		$has = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish'", $type ) . language_sql( $wpdb->posts . '.ID', $code ) . ' LIMIT 1' );
		wp_cache_set( $key, $has, 'openplug_translations', DAY_IN_SECONDS );
	}
	return (bool) $has;
}

/**
 * Whether the home of a language opens. Until its page is translated, it leads to the main one.
 *
 * @param string $code Language.
 * @return bool
 */
function home_is_online( $code ) {
	$front = main_language()['code'] === $code ? 0 : front_page();
	return ! $front || 'publish' === get_post_status( version_in( $front, $code ) );
}

/**
 * Runs something on each link of a text, and leaves alone what is not text: scripts, styles, comments and fields.
 *
 * A link that says its language, such as those of the switcher, goes where it says. So does one with the attribute
 * data-openplug-keep.
 *
 * @param string   $html Page or part of it.
 * @param callable $run  Gets the address, and returns another one or null to keep it.
 * @return string
 */
function each_link( $html, $run ) {
	$skip = '<!--.*?-->|<(script|style|textarea|title|iframe|xmp)\b.*?</\1\s*>';
	$new  = preg_replace_callback(
		'~' . $skip . '|<a(?:rea)?\s(?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+>|<a\s[^>]*+>~is',
		static function ( $tag ) use ( $run ) {
			if ( ! preg_match( '~^<a~i', $tag[0] ) || preg_match( '~\s(?:hreflang|data-openplug-keep)\b~i', $tag[0] ) ) {
				return $tag[0];
			}
			return preg_replace_callback(
				'~(\shref\s*=\s*)(["\'])(.*?)\2~is',
				static function ( $match ) use ( $run ) {
					$to = $run( trim( html_entity_decode( $match[3], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
					return null === $to ? $match[0] : $match[1] . $match[2] . esc_url( $to ) . $match[2];
				},
				$tag[0],
				1
			);
		},
		$html
	);
	return is_string( $new ) ? $new : $html;
}

/**
 * Links written by hand in a page lead to the translated page, when there is one.
 *
 * @param string $html Content.
 * @return string
 */
function translate_links( $html ) {
	if ( ! is_translated_visit() || ! is_string( $html ) || false === stripos( $html, 'href' ) ) {
		return $html;
	}
	$urls = array();
	each_link(
		$html,
		static function ( $url ) use ( &$urls ) {
			$urls[ $url ] = true;
			return null;
		}
	);
	$new = $urls ? translated_addresses( array_map( 'strval', array_keys( $urls ) ) ) : array();
	if ( ! $new ) {
		return $html;
	}
	return each_link(
		$html,
		static function ( $url ) use ( $new ) {
			return isset( $new[ $url ] ) ? $new[ $url ] : null;
		}
	);
}

/**
 * Looks at the links of the whole page once it is finished, those of the templates of the theme too.
 */
function start_page_links() {
	if ( ! is_translated_visit() || is_feed() || is_robots() || is_trackback() || is_embed() || get_query_var( 'sitemap' ) ) {
		return;
	}
	$cut = false;
	ob_start(
		static function ( $html, $phase ) use ( &$cut ) {
			if ( $phase & PHP_OUTPUT_HANDLER_FINAL ) {
				return $cut ? $html : finish_page( $html );
			}
			$cut = $cut || ( ! ( $phase & PHP_OUTPUT_HANDLER_CLEAN ) && '' !== $html );
			return $html; // A page sent in pieces is not whole: the links of its content are right already.
		}
	);
}

/**
 * The finished page, with its links in the language of the visit.
 *
 * @param string $html Page.
 * @return string
 */
function finish_page( $html ) {
	if ( ! preg_match( '~^\s*(?:<!--.*?-->\s*)*<(?:!doctype|html)~is', substr( $html, 0, 2000 ) ) ) {
		return $html; // Not a page: a file, or an answer for a script.
	}
	if ( shows_shared() ) {
		// Only the frame is translated: whoever writes the main address of the page, for search engines it is one.
		$new  = preg_replace_callback(
			'~<link\s(?=[^>]*\srel=["\']canonical["\']|rel=["\']canonical["\'])[^>]*>~i',
			static function ( $tag ) {
				return preg_replace_callback(
					'~(\shref=)(["\'])(.*?)\2~i',
					static function ( $match ) {
						return $match[1] . $match[2] . esc_url( address_in( html_entity_decode( $match[3] ), main_language()['code'] ) ) . $match[2];
					},
					$tag[0]
				);
			},
			$html,
			2
		);
		$html = is_string( $new ) ? $new : $html;
	}
	return translate_links( $html );
}

/**
 * Whether the page shows something that is in one language only, and appears in all of them.
 *
 * @return bool
 */
function shows_shared() {
	if ( is_singular() ) {
		return in_array( get_post_type( get_queried_object_id() ), shared_types(), true );
	}
	if ( is_tax() || is_category() || is_tag() ) {
		return get_queried_object() instanceof \WP_Term && in_array( get_queried_object()->taxonomy, shared_taxonomies(), true );
	}
	return is_post_type_archive() && ! array_intersect( (array) get_query_var( 'post_type' ), translatable_types() );
}

/**
 * Where some addresses lead in the language of the visit.
 *
 * @param string[] $urls Addresses.
 * @return string[] Address => translated address, only for those that have one.
 */
function translated_addresses( array $urls ) {
	static $kept = array(); // The same links are in the menu, in the content and in the whole page.
	$code = visit_language();
	$urls = array_unique( array_map( 'strval', $urls ) );
	$here = isset( $kept[ $code ] ) ? $kept[ $code ] : array();
	$ask  = array_filter(
		$urls,
		static function ( $url ) use ( $here ) {
			return ! isset( $here[ $url ] );
		}
	);
	if ( $ask ) {
		$here = find_addresses( $ask, $code ) + array_fill_keys( $ask, '' ) + $here;
		if ( did_action( 'wp_loaded' ) ) {
			$kept[ $code ] = $here;
		}
	}
	return array_filter( array_intersect_key( $here, array_flip( $urls ) ), 'strlen' );
}

/**
 * Looks for the pages, categories and lists behind some addresses, and for the same ones in a language.
 *
 * @param string[] $urls Addresses.
 * @param string   $code Language.
 * @return string[] Address => address in that language, only for those that change.
 */
function find_addresses( array $urls, $code ) {
	$new  = array();
	$left = array();
	$ids  = array();
	$tail = array();
	foreach ( $urls as $url ) {
		$full = full_address( $url );
		if ( '' === $full ) {
			continue;
		}
		$tail[ $url ] = (string) substr( $url, strcspn( $url, '?#' ) );
		if ( linked_id( $tail[ $url ] ) ) {
			$ids[ $url ] = linked_id( $tail[ $url ] );
			continue;
		}
		if ( ! uses_folders() ) {
			// Only the home has an address without a number.
			if ( address_key( $full ) === address_key( home_base() . '/' ) && '' === written_language( $full . $tail[ $url ] ) && home_is_online( $code ) && ! preg_match( '~[?&]\w+=~', $tail[ $url ] ) ) {
				$new[ $url ] = address_in( $full . $tail[ $url ], $code );
			}
			continue;
		}
		$from  = language_in_address( $full );
		$right = address_in( $full, $from ); // Its language may have a domain now.
		$home  = address_key( $right ) === address_key( home_of( $from ) );
		if ( $home && ! home_is_online( $code ) ) {
			if ( $from === $code ) {
				$new[ $url ] = home_of( main_language()['code'] ) . $tail[ $url ];
			}
		} elseif ( $from === $code ) {
			if ( language_domains() && address_key( $right ) !== address_key( $full ) ) {
				$new[ $url ] = $right . $tail[ $url ];
			}
		} elseif ( $home ) {
			$new[ $url ] = home_of( $code ) . $tail[ $url ];
		} else {
			$left[ $url ] = $right;
		}
	}
	prime( $ids );
	foreach ( $ids as $url => $id ) {
		$own = version_in( $id, $code );
		if ( $own && $own !== $id && 'publish' === get_post_status( $own ) ) {
			$new[ $url ] = get_permalink( $own ) . strstr( $url, '#' );
		}
	}
	$posts = $left ? posts_at( array_values( $left ), array_merge( translatable_types(), shared_types() ) ) : array();
	$more  = array_diff( $left, array_map( 'strval', array_keys( $posts ) ) );
	$terms = $more ? terms_at( array_values( array_unique( $more ) ) ) : array();
	foreach ( $left as $url => $right ) {
		$to = '';
		if ( isset( $posts[ $right ] ) ) {
			$id = $posts[ $right ];
			if ( ! in_array( get_post_type( $id ), translatable_types(), true ) ) {
				$to = address_in( $right, $code );
			} else {
				$own = version_in( $id, $code );
				$to  = $own && 'publish' === get_post_status( $own ) ? get_permalink( $own ) : '';
			}
		} elseif ( isset( $terms[ $right ] ) ) {
			if ( ! in_array( $terms[ $right ]->taxonomy, translatable_taxonomies(), true ) ) {
				$to = address_in( $right, $code );
			} else {
				$own = version_in( $terms[ $right ]->term_id, $code, 'term' );
				$own = $own ? get_term( $own ) : null;
				$to  = $own instanceof \WP_Term && $own->count ? get_term_link( $own ) : '';
			}
		} else {
			$to = list_in( $right, $code );
		}
		if ( is_string( $to ) && '' !== $to ) {
			$new[ $url ] = $to . $tail[ $url ];
		}
	}
	return $new;
}

if ( is_active() ) {
	start_visit();
	add_filter( 'post_link', __NAMESPACE__ . '\\post_address', 20, 2 );
	add_filter( 'page_link', __NAMESPACE__ . '\\post_address', 20, 2 );
	add_filter( 'post_type_link', __NAMESPACE__ . '\\post_address', 20, 2 );
	add_filter( 'term_link', __NAMESPACE__ . '\\term_address', 20, 3 );
	foreach ( array( 'post_type_archive_link', 'author_link', 'year_link', 'month_link', 'day_link', 'search_link', 'feed_link', 'author_feed_link', 'post_type_archive_feed_link', 'search_feed_link' ) as $openplug_translations_hook ) {
		add_filter( $openplug_translations_hook, __NAMESPACE__ . '\\list_address', 20 );
	}
	unset( $openplug_translations_hook );
	foreach ( array( 'page_on_front', 'page_for_posts', 'wp_page_for_privacy_policy' ) as $openplug_translations_hook ) {
		add_filter( 'option_' . $openplug_translations_hook, __NAMESPACE__ . '\\visit_page' );
	}
	unset( $openplug_translations_hook );
	add_filter( 'url_to_postid', __NAMESPACE__ . '\\plain_address' );
	add_action( 'template_redirect', __NAMESPACE__ . '\\send_to_address', 5 );
	add_action( 'template_redirect', __NAMESPACE__ . '\\start_page_links', -2 ); // Around the one of page-texts.php.
	add_filter( 'rest_url', __NAMESPACE__ . '\\visit_rest', 10, 4 );
	add_action( 'wp_head', __NAMESPACE__ . '\\print_requests', 0 );
	add_filter( 'comment_id_fields', __NAMESPACE__ . '\\comment_language' );
	add_filter(
		'get_canonical_url',
		static function ( $url, $post ) {
			return is_translated_visit() && in_array( $post->post_type, shared_types(), true ) ? address_in( $url, main_language()['code'] ) : $url;
		},
		20,
		2
	);
	foreach ( array( 'the_content', 'widget_block_content', 'widget_text_content', 'render_block_core/template-part' ) as $openplug_translations_hook ) {
		add_filter( $openplug_translations_hook, __NAMESPACE__ . '\\translate_links', 50 );
	}
	unset( $openplug_translations_hook );
}
