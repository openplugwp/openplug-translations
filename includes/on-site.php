<?php
/**
 * Translating on the site: one opens a page, presses a sentence, and writes it in the other language.
 *
 * A page is the one of preview.php: the original with the texts of its translation, each sentence between its signs. What
 * is around it (the theme, plugins, menus) comes from page-texts.php. The panel is assets/press-words.js.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * Address of the site on which one translates.
 *
 * @param string $code Language.
 * @param string $url  Page to start from, or empty for the home.
 * @return string
 */
function picking_url( $code, $url = '' ) {
	return add_query_arg( WORDS, $code, '' === $url ? home_of( $code ) : $url );
}

/**
 * Address on which one translates a page, also when it has no translation yet. Who opens it signs in, if they are not.
 *
 * @param \WP_Post $post Original.
 * @param string   $code Language.
 * @return string
 */
function page_on_site( $post, $code ) {
	return add_query_arg(
		( 'page' === $post->post_type ? array( 'page_id' => $post->ID ) : array(
			'p'         => $post->ID,
			'post_type' => $post->post_type,
		) ) + array( WORDS => $code ),
		home_base() . '/'
	);
}

/**
 * The original of a page, when who is looking can translate its sentences here. A translation that is on its own is
 * changed in the editor of WordPress.
 *
 * @param int    $id   Post ID, of the original or of any translation.
 * @param string $code Language.
 * @return \WP_Post|null
 */
function original_on_site( $id, $code ) {
	$post = $id ? check_original( $id, $code ) : null;
	if ( ! $post instanceof \WP_Post || ! is_post_type_viewable( $post->post_type ) || ! can_translate( $post, $code ) ) {
		return null;
	}
	$link = read_link( $post->ID, $code );
	return ( $link ? 'follows' === $link['mode'] : ! is_built( $post->ID ) ) ? $post : null;
}

/**
 * Checks who is looking, and prepares the site.
 */
function start_picking() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- It only shows a page: the panel saves with a nonce.
	if ( ! isset( $_GET[ WORDS ] ) || is_admin() ) {
		return;
	}
	is_user_logged_in() || auth_redirect();
	$code = visit_language();
	if ( $_GET[ WORDS ] !== $code || ! isset( other_languages()[ $code ] ) || ! current_user_can( capability() ) ) {
		nocache_headers();
		wp_die( esc_html__( 'You are not allowed to translate this site in this language.', 'openplug-translations' ), '', array( 'response' => 403 ) );
	}
	$id   = isset( $_GET['page_id'] ) ? absint( $_GET['page_id'] ) : ( isset( $_GET['p'] ) ? absint( $_GET['p'] ) : 0 );
	$post = original_on_site( $id, $code );
	// phpcs:enable
	picking( true );
	if ( $post && $post->ID === $id ) {
		prepare_page( $post, $code );
	} else {
		defined( 'DONOTCACHEPAGE' ) || define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- The name every cache knows.
		nocache_headers();
		add_filter( 'show_admin_bar', '__return_false' );
		add_filter( 'wp_robots', 'wp_robots_no_robots' );
		remove_action( 'template_redirect', 'redirect_canonical' );
		foreach ( array( 'page_on_front', 'page_for_posts' ) as $option ) {
			$own = version_in( raw_page( $option ), $code );
			if ( ! $own || 'publish' !== get_post_status( $own ) ) {
				remove_filter( 'option_' . $option, __NAMESPACE__ . '\\visit_page' );
			}
		}
		add_action( 'template_redirect', __NAMESPACE__ . '\\go_to_page_on_site', -5 );
	}
	/** Tells the others that nobody visits: no banners over the page, no visits counted. */
	add_filter( 'openplug_is_preview', '__return_true' );
	remove_action( 'template_redirect', __NAMESPACE__ . '\\send_to_address', 5 );
	add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\\picking_script' );
}

/**
 * From the address visitors use to the one on which the sentences can be pressed.
 */
function go_to_page_on_site() {
	$post = is_singular() ? original_on_site( get_queried_object_id(), visit_language() ) : null;
	if ( $post ) {
		wp_safe_redirect( page_on_site( $post, visit_language() ) );
		exit;
	}
}

/**
 * A name of the site or a label of a menu, as a word to press.
 *
 * @param string $text Text on the page, as the Reader writes it.
 * @return array|null As the words of write_page_texts().
 */
function menu_word( $text ) {
	static $all = null;
	if ( null === $all ) {
		$all = array();
		// The names as they were written: during this visit WordPress gives those of the language.
		foreach ( array( 'blogname', 'blogdescription' ) as $option ) {
			remove_filter( 'option_' . $option, __NAMESPACE__ . '\\visit_site_text' );
		}
		$texts = site_texts();
		foreach ( array( 'blogname', 'blogdescription' ) as $option ) {
			add_filter( 'option_' . $option, __NAMESPACE__ . '\\visit_site_text' );
		}
		foreach ( $texts as $one ) {
			$own  = typed_text( $one, visit_language() );
			$word = array(
				'key'      => 'texts:' . $one['place'] . ':' . fingerprint( $one['original'] ),
				'original' => $one['original'],
				'value'    => $own,
				'isNew'    => '' === $own,
			);
			foreach ( array_filter( array( $one['original'], $own ) ) as $shown ) {
				$all += array( small_print( plain_words( Reader::escape( $shown ) ) ) => $word );
			}
		}
	}
	$plain = plain_words( $text );
	$print = small_print( $plain );
	return isset( $all[ $print ] ) ? array( 'shown' => $plain ) + $all[ $print ] : null;
}

/**
 * What the panel needs to know of the page.
 *
 * @param string $code Language.
 * @return array|null
 */
function sentences_on_site( $code ) {
	$open = previewed() ? open_translation( previewed(), $code ) : null;
	if ( ! is_array( $open ) ) {
		return null;
	}
	$sentences = array();
	foreach ( $open['sentences'] as $row ) {
		$marks = array();
		foreach ( $row['marks'] as $n => $mark ) {
			$marks[ $n ] = array(
				'kind' => mark_kind( $mark ),
				'pair' => $mark['pair'],
				'raw'  => $mark['raw'],
			);
		}
		$sentences[] = array(
			'key'      => $row['key'],
			'number'   => $row['number'],
			'label'    => $row['label'],
			'original' => $row['original'],
			'value'    => $row['translation'],
			'state'    => $row['state'],
			'auto'     => $row['auto'] ? auto_words( $row['by'] ) : '',
			'was'      => $row['was'],
			'proposal' => $row['proposal'],
			'marks'    => (object) $marks,
		);
	}
	return array(
		'id'        => $open['original']->ID,
		'name'      => post_name( $open['original'] ),
		'nonce'     => wp_create_nonce( 'openplug_translations_save' ),
		'online'    => $open['post'] && in_array( $open['post']->post_status, ONLINE, true ),
		'waiting'   => $open['waiting'],
		'sentences' => $sentences,
	);
}

/**
 * Loads the panel where one writes.
 */
function picking_script() {
	$code = visit_language();
	$id   = is_singular() ? group_of( get_queried_object_id() )['original'] : 0;
	$post = $id ? get_post( $id ) : null;
	$page = admin_url( 'admin.php?page=openplug-translations' ); // The page itself is not described outside the dashboard.
	$own  = switch_to_user_locale( get_current_user_id() ); // The panel speaks to who translates, the page to who visits.
	wp_enqueue_script( 'openplug-translations-on-page', plugins_url( 'assets/on-page.js', __DIR__ ), array(), VERSION, true );
	wp_enqueue_script( 'openplug-translations-sentence', plugins_url( 'assets/sentence.js', __DIR__ ), array(), VERSION, true );
	wp_localize_script( 'openplug-translations-sentence', 'openplugMarks', mark_words() );
	wp_enqueue_script( 'openplug-translations-words', plugins_url( 'assets/press-words.js', __DIR__ ), array( 'openplug-translations-on-page', 'openplug-translations-sentence' ), VERSION, true );
	$others = array();
	foreach ( array_map( 'strval', array_keys( other_languages() ) ) as $other ) {
		if ( $post ? original_on_site( $id, $other ) : can_translate_texts() ) {
			$others[] = array(
				'name' => language_name( $other ),
				'url'  => $post ? page_on_site( $post, $other ) : picking_url( $other ),
				'here' => $other === $code,
			);
		}
	}
	wp_add_inline_script(
		'openplug-translations-words',
		'window.openplugWordsHere = ' . wp_json_encode(
			array(
				'url'    => admin_url( 'admin-ajax.php' ),
				'nonce'  => wp_create_nonce( 'openplug_translations_lines' ),
				'code'   => $code,
				'lang'   => hreflang( $code ),
				'dir'    => language( $code )['rtl'] ? 'rtl' : 'ltr',
				'from'   => hreflang( main_language()['code'] ),
				'args'   => array( WORDS => $code ),
				'home'   => home_base(),
				'main'   => main_language()['code'],
				'mine'   => get_bloginfo( 'language' ),
				'side'   => is_rtl() ? 'rtl' : 'ltr',
				'others' => $others,
				'page'   => sentences_on_site( $code ),
				'texts'  => can_translate_texts() ? add_query_arg(
					array(
						'tab' => 'texts',
						'to'  => $code,
					),
					$page
				) : '',
				'editor' => $post && in_array( $post->post_type, translatable_types(), true ) && can_translate( $post, $code ) ? add_query_arg(
					array(
						'tab'       => 'pages',
						'translate' => $id,
						'to'        => $code,
					),
					$page
				) : '',
				'leave'  => $post && previewed() ? get_permalink( $post ) : home_of( $code ),
				'say'    => picking_words( $code ),
			),
			JSON_HEX_TAG | JSON_HEX_AMP
		) . ';',
		'before'
	);
	if ( $own ) {
		restore_previous_locale();
		visit_direction();
	}
}

/**
 * The words of the panel.
 *
 * @param string $code Language.
 * @return string[]
 */
function picking_words( $code ) {
	return array(
		/* translators: %s: name of a language. */
		'title'     => sprintf( __( 'Translate in %s', 'openplug-translations' ), language_name( $code ) ),
		'intro'     => __( 'Press a sentence on the page, and write it here. Those in yellow are not translated yet.', 'openplug-translations' ),
		'page'      => __( 'This page', 'openplug-translations' ),
		'around'    => __( 'Menus, theme and plugins', 'openplug-translations' ),
		/* translators: 1: sentences translated, 2: all sentences. */
		'count'     => __( '%1$s of %2$s', 'openplug-translations' ),
		'done'      => __( 'Every sentence is translated.', 'openplug-translations' ),
		'none'      => __( 'Every word around the page is translated.', 'openplug-translations' ),
		'original'  => __( 'Original', 'openplug-translations' ),
		'was'       => __( 'The original has changed. Before it was:', 'openplug-translations' ),
		/* translators: %s: a translation. */
		'proposal'  => __( 'Proposed for the new text: “%s”.', 'openplug-translations' ),
		'field'     => __( 'Translation', 'openplug-translations' ),
		/* translators: %s and <1> are shown as they are: examples of signs. */
		'signs'     => __( 'Keep signs such as %s and <1>: a name, a number or a link takes their place.', 'openplug-translations' ),
		'save'      => __( 'Save', 'openplug-translations' ),
		'saving'    => __( 'Saving…', 'openplug-translations' ),
		'saved'     => __( 'Saved. Visitors who read this language see it now.', 'openplug-translations' ),
		'fail'      => __( 'The site does not answer. Nothing was saved: try again.', 'openplug-translations' ),
		'other'     => __( 'Somebody else changed this sentence in the meantime. Load the page again to see it.', 'openplug-translations' ),
		'next'      => __( 'Enter saves, and goes to the next one.', 'openplug-translations' ),
		'copy'      => __( 'Copy the original', 'openplug-translations' ),
		'back'      => __( 'Back', 'openplug-translations' ),
		'publish'   => __( 'Publish this page', 'openplug-translations' ),
		'update'    => __( 'Update this page', 'openplug-translations' ),
		'draft'     => __( 'Visitors don’t see it yet.', 'openplug-translations' ),
		'waiting'   => __( 'Visitors still read it as it was before.', 'openplug-translations' ),
		'online'    => __( 'Online.', 'openplug-translations' ),
		'elsewhere' => __( 'This is not a text of this page: it can be the title of another page, a category, or something made by a plugin.', 'openplug-translations' ),
		'editor'    => __( 'All the sentences in a list', 'openplug-translations' ),
		'all'       => __( 'Texts of the site', 'openplug-translations' ),
		'links'     => __( 'Links and buttons work', 'openplug-translations' ),
		'language'  => __( 'Language', 'openplug-translations' ),
		'leave'     => __( 'Leave', 'openplug-translations' ),
		'small'     => __( 'Make this panel small', 'openplug-translations' ),
		'large'     => __( 'Open this panel', 'openplug-translations' ),
	);
}

/**
 * Adds "Translate" to the bar at the top of the site: on the page one is reading, in a language.
 *
 * @param \WP_Admin_Bar $bar Bar.
 */
function add_to_bar( $bar ) {
	if ( is_admin() || ! current_user_can( capability() ) || ! other_languages() ) {
		return;
	}
	$object = is_singular() ? get_queried_object_id() : 0;
	$texts  = can_translate_texts();
	$links  = array();
	foreach ( array_map( 'strval', array_keys( other_languages() ) ) as $code ) {
		$post = $object ? original_on_site( $object, $code ) : null;
		if ( $post || $texts ) {
			$links[ $code ] = $post ? page_on_site( $post, $code ) : picking_url( $code );
		}
	}
	if ( ! $links ) {
		return;
	}
	$bar->add_node(
		array(
			'id'    => 'openplug-translate',
			'title' => '<span class="ab-icon dashicons dashicons-translation" aria-hidden="true"></span><span class="ab-label">' . esc_html__( 'Translate', 'openplug-translations' ) . '</span>',
			'href'  => reset( $links ),
			'meta'  => array( 'title' => __( 'Press the sentences of this page to translate them', 'openplug-translations' ) ),
		)
	);
	foreach ( count( $links ) > 1 ? $links : array() as $code => $url ) {
		$bar->add_node(
			array(
				'parent' => 'openplug-translate',
				'id'     => 'openplug-translate-' . $code,
				'title'  => esc_html( language_name( (string) $code ) ),
				'href'   => $url,
			)
		);
	}
}

if ( is_active() ) {
	if ( isset( $_GET[ WORDS ] ) && ! is_admin() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only listens.
		add_action( 'after_setup_theme', __NAMESPACE__ . '\\listen_to_strings', 9999 ); // Some plugins write their pieces of page long before the page.
	}
	add_action( 'init', __NAMESPACE__ . '\\start_picking', 9999 );
	add_action( 'admin_bar_menu', __NAMESPACE__ . '\\add_to_bar', 82 );
}
