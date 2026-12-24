<?php
/**
 * The page as it will be, next to who translates it: our editor shows it, and knows which sentence is which.
 *
 * It is the original, asked by number, with the texts of the translation. Each sentence is between three signs that no
 * keyboard writes: assets/on-page.js finds them and takes them away. The same page is the one on which people press a
 * sentence of the site to translate it: see on-site.php.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * Signs before the number of a sentence, before its text, and after it.
 */
const SIGNS = array( "\u{E0F0}", "\u{E0F1}", "\u{E0F2}" );

/**
 * Address of the preview.
 *
 * @param \WP_Post $post Original.
 * @param string   $code Language.
 * @return string
 */
function preview_url( $post, $code ) {
	return add_query_arg(
		( 'page' === $post->post_type ? array( 'page_id' => $post->ID ) : array(
			'p'         => $post->ID,
			'post_type' => $post->post_type,
		) ) + array(
			PREVIEW     => $code,
			'_openplug' => wp_create_nonce( PREVIEW . $post->ID ),
		),
		home_base() . '/'
	);
}

/**
 * Checks who is looking, and prepares the page.
 */
function start_preview() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Checked below.
	if ( ! isset( $_GET[ PREVIEW ] ) || is_admin() ) {
		return;
	}
	$code = visit_language();
	$id   = isset( $_GET['page_id'] ) ? absint( $_GET['page_id'] ) : ( isset( $_GET['p'] ) ? absint( $_GET['p'] ) : 0 );
	$post = check_original( $id, $code );
	if ( is_wp_error( $post ) || $post->ID !== $id || ! isset( $_GET['_openplug'] ) || ! wp_verify_nonce( sanitize_key( $_GET['_openplug'] ), PREVIEW . $id ) || ! can_translate( $post, $code ) ) {
		nocache_headers();
		wp_die( esc_html__( 'This preview is not valid any more. Load the editor again.', 'openplug-translations' ), '', array( 'response' => 403 ) );
	}
	// phpcs:enable
	prepare_page( $post, $code );
	add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\\preview_script' );
	/** Tells the others that this is only a look at a page, inside the editor: no banners over it, no visits counted. */
	add_filter( 'openplug_is_preview', '__return_true' );
}

/**
 * Shows an original with the texts of its translation, each sentence between its signs.
 *
 * @param \WP_Post $post Original.
 * @param string   $code Language.
 */
function prepare_page( $post, $code ) {
	$id = $post->ID;
	defined( 'DONOTCACHEPAGE' ) || define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- The name every cache knows.
	nocache_headers();
	previewed( $id );
	$link  = read_link( $id, $code );
	$page  = Page::of( $post );
	$list  = match_sentences( $link ? $link['sentences'] : array(), $page->units(), $link ? $link['spare'] : array() )[0];
	$list  = complete_from_memory( $list, $page->units(), $code ); // As the editor shows them.
	$plain = $page->build( $list );
	foreach ( $page->units() as $number => $unit ) {
		$list[ $number ]['t'] = SIGNS[0] . $number . SIGNS[1] . ( null === $list[ $number ]['t'] ? $unit->text : $list[ $number ]['t'] ) . SIGNS[2];
	}
	$built = $page->build( $list );
	$built = is_wp_error( $built ) ? $plain : $built;
	if ( is_wp_error( $built ) ) {
		$built = $page->build( array() );
	}
	$built = with_swaps( $built, $link ? $link['object_id'] : 0 );
	add_filter( 'show_admin_bar', '__return_false' );
	add_filter( 'wp_robots', 'wp_robots_no_robots' );
	add_filter( 'comments_open', '__return_false' );
	remove_action( 'template_redirect', 'redirect_canonical' );
	add_filter(
		'the_posts',
		static function ( $posts, $query ) use ( $id, $built ) {
			foreach ( $query->is_main_query() ? $posts : array() as $number => $one ) {
				if ( $one instanceof \WP_Post && $one->ID === $id ) {
					$posts[ $number ]               = clone $one; // The one in the cache stays as it is.
					$posts[ $number ]->post_title   = $built['post_title'];
					$posts[ $number ]->post_excerpt = $built['post_excerpt'];
					$posts[ $number ]->post_content = $built['post_content'];
				}
			}
			return $posts;
		},
		99,
		2
	);
	// WordPress asks for these by number.
	add_filter(
		'the_title',
		static function ( $title, $of = 0 ) use ( $id, $built ) {
			return (int) $of === $id ? $built['post_title'] : $title;
		},
		1,
		2
	);
	if ( '' !== $built['post_excerpt'] ) {
		add_filter(
			'get_the_excerpt',
			static function ( $text, $of = null ) use ( $id, $built ) {
				return $of instanceof \WP_Post && $of->ID === $id ? $built['post_excerpt'] : $text;
			},
			1,
			2
		);
	}
	add_filter(
		'get_post_metadata',
		static function ( $value, $of, $key, $single ) use ( $id, $built ) {
			if ( (int) $of !== $id ) {
				return $value;
			}
			if ( '' !== $key && isset( $built['fields'][ $key ] ) ) {
				return array( $built['fields'][ $key ] ); // WordPress takes the first one by itself.
			}
			return 'footnotes' === $key && '' !== $built['footnotes'] ? ( $single ? $built['footnotes'] : array( $built['footnotes'] ) ) : $value;
		},
		10,
		4
	);
	if ( ! is_post_type_viewable( $post->post_type ) ) {
		add_action(
			'template_redirect',
			static function () use ( $built ) {
				show_piece( $built );
			},
			0
		);
	}
}

/**
 * Loads what makes the sentences answer.
 */
function preview_script() {
	wp_enqueue_script( 'openplug-translations-on-page', plugins_url( 'assets/on-page.js', __DIR__ ), array(), VERSION, true );
	wp_enqueue_script( 'openplug-translations-preview', plugins_url( 'assets/preview.js', __DIR__ ), array( 'openplug-translations-on-page' ), VERSION, true );
	wp_localize_script( 'openplug-translations-preview', 'openplugPreview', array( 'from' => preg_replace( '~^(https?://[^/]+).*$~', '$1', admin_url() ) ) );
}

/**
 * Shows something that has no page of its own, such as a pattern, with the style of the site.
 *
 * @param string[] $built Texts of the page.
 */
function show_piece( array $built ) {
	status_header( 200 );
	$content = do_shortcode( do_blocks( $built['post_content'] ) ); // Before the head: blocks say there which styles they need.
	?><!doctype html>
<html <?php language_attributes(); ?>>
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><?php wp_head(); ?></head>
<body <?php body_class(); ?>><div class="wp-site-blocks"><main class="is-layout-constrained has-global-padding" style="padding-block:32px">
	<?php
	echo $content; // phpcs:ignore WordPress.Security.EscapeOutput -- The page itself, as WordPress would show it.
	?>
</main></div><?php wp_footer(); ?></body></html>
	<?php
	exit;
}

/**
 * The words for links, bold and small pictures in a sentence: see assets/sentence.js.
 *
 * @return string[]
 */
function mark_words() {
	return array(
		'link'     => __( 'link', 'openplug-translations' ),
		'bold'     => __( 'bold', 'openplug-translations' ),
		'italic'   => __( 'italic', 'openplug-translations' ),
		'picture'  => __( 'picture', 'openplug-translations' ),
		'style'    => __( 'style', 'openplug-translations' ),
		'piece'    => __( 'piece', 'openplug-translations' ),
		/* translators: 1: link, bold or another style, 2: words it is on. */
		'put'      => __( 'Put the %1$s of “%2$s”', 'openplug-translations' ),
		/* translators: %s: picture or another thing. */
		'putthing' => __( 'Put the %s', 'openplug-translations' ),
		'how'      => __( 'Select the words it goes on, then press:', 'openplug-translations' ),
	);
}

/**
 * Who wrote a sentence that nobody has read yet.
 *
 * @param string $by service, ai or memory.
 * @return string
 */
function auto_words( $by ) {
	$words = array(
		'service' => __( 'Translated automatically: read it again.', 'openplug-translations' ),
		'ai'      => __( 'Written by an AI: read it again.', 'openplug-translations' ),
		'memory'  => __( 'Already translated on another page: read it again.', 'openplug-translations' ),
		'file'    => __( 'From the file of a translator: read it again.', 'openplug-translations' ),
	);
	return isset( $words[ $by ] ) ? $words[ $by ] : $words['service'];
}

/**
 * What a mark is.
 *
 * @param array $mark Mark.
 * @return string link, bold, italic, picture, style or piece.
 */
function mark_kind( array $mark ) {
	$kinds = array(
		'a'      => 'link',
		'strong' => 'bold',
		'b'      => 'bold',
		'em'     => 'italic',
		'i'      => 'italic',
		'img'    => 'picture',
		'svg'    => 'picture',
	);
	return isset( $kinds[ $mark['name'] ] ) ? $kinds[ $mark['name'] ] : ( $mark['pair'] ? 'style' : 'piece' );
}

if ( is_active() ) {
	add_action( 'init', __NAMESPACE__ . '\\start_preview', 9999 );
}
