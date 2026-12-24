<?php
/**
 * The fixed words of addresses in each language: /projects/villa/ in Italian, /en/works/villa/ in English.
 *
 * WordPress keeps one list of rules to read addresses. The words of a language are added to it only while an address of
 * that language is read: nothing is written in the list of the site, a word of English can't hide an Italian page, and
 * without this plugin everything is as before.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * Option, read at every visit: language => name of the word => word, from (the original at that time), before (words it
 * had: their addresses lead to the new one).
 */
const BASES = 'openplug_translations_bases';

/**
 * The words that can be translated.
 *
 * @return array[] Name (type:project, archive:project, tax:category, author, search) => label, word, front (what is before it).
 */
function address_bases() {
	global $wp_rewrite;
	static $kept = null;
	if ( null !== $kept ) {
		return $kept;
	}
	$all = array();
	if ( ! uses_folders() ) {
		return $all;
	}
	$root  = ltrim( $wp_rewrite->root, '/' );
	$front = ltrim( $wp_rewrite->front, '/' );
	$add   = static function ( $name, $label, $word, $with ) use ( &$all, $root, $front ) {
		// Such as projects/%place%: only what never changes.
		$word = trim( (string) preg_replace( '~(?:^|/)[^/]*%.*$~', '', trim( (string) $word, '/' ) ), '/' );
		if ( '' !== $word ) {
			$all[ $name ] = array(
				'label' => $label,
				'word'  => $word,
				'front' => $with ? $front : $root,
			);
		}
	};
	foreach ( translatable_types() as $type ) {
		$about = get_post_type_object( $type );
		if ( ! $about || ! is_array( $about->rewrite ) || empty( $about->rewrite['slug'] ) ) {
			continue; // Pages and posts have no word in front.
		}
		$with = ! empty( $about->rewrite['with_front'] );
		$add( 'type:' . $type, $about->labels->name, $about->rewrite['slug'], $with );
		if ( is_string( $about->has_archive ) && '' !== $about->has_archive && trim( $about->has_archive, '/' ) !== trim( $about->rewrite['slug'], '/' ) ) {
			/* translators: %s: type of content, such as Projects. */
			$add( 'archive:' . $type, sprintf( __( 'List of %s', 'openplug-translations' ), $about->labels->name ), $about->has_archive, $with );
		}
	}
	foreach ( translatable_taxonomies() as $taxonomy ) {
		$about = get_taxonomy( $taxonomy );
		if ( $about && is_array( $about->rewrite ) && ! empty( $about->rewrite['slug'] ) ) {
			$add( 'tax:' . $taxonomy, $about->labels->name, $about->rewrite['slug'], ! empty( $about->rewrite['with_front'] ) );
		}
	}
	$add( 'author', __( 'Pages of the authors', 'openplug-translations' ), $wp_rewrite->author_base, true );
	$add( 'search', __( 'Search results', 'openplug-translations' ), $wp_rewrite->search_base, false );
	if ( did_action( 'wp_loaded' ) ) {
		$kept = $all; // Before this moment some types may not be there yet.
	}
	return $all;
}

/**
 * Words of a language.
 *
 * @param string $code Code.
 * @return array[] Name => word, from, before.
 */
function translated_bases( $code ) {
	$all = get_option( BASES, array() );
	return is_array( $all ) && isset( $all[ $code ] ) && is_array( $all[ $code ] ) ? $all[ $code ] : array();
}

/**
 * Writes the word of a language in an address.
 *
 * @param string $url  Address, with the folder of the language.
 * @param string $name Name of the word.
 * @param string $code Language.
 * @return string
 */
function address_with_base( $url, $name, $code ) {
	$words = translated_bases( $code );
	if ( empty( $words[ $name ]['word'] ) || ! uses_folders() || ! is_string( $url ) ) {
		return $url;
	}
	$bases = address_bases();
	return isset( $bases[ $name ] ) ? change_base( $url, $code, $bases[ $name ]['front'], array( $bases[ $name ]['word'] ), $words[ $name ]['word'] ) : $url;
}

/**
 * Changes the first word of an address, when it is one of some.
 *
 * @param string   $url   Address, with the folder of the language.
 * @param string   $code  Language of the address.
 * @param string   $front What is before the word.
 * @param string[] $from  Words.
 * @param string   $into  New one.
 * @return string
 */
function change_base( $url, $code, $front, array $from, $into ) {
	$home = untrailingslashit( home_of( $code ) ) . '/' . $front;
	foreach ( $from as $word ) {
		$start = $home . $word;
		if ( 0 === strpos( $url, $start ) && preg_match( '~^(?:[/?#]|$)~', substr( $url, strlen( $start ) ) ) ) {
			return $home . $into . substr( $url, strlen( $start ) );
		}
	}
	return $url;
}

/**
 * The address of a list, whatever language its word is in, with the word of its own language. Not for pages: one of them
 * can be called as a word of these.
 *
 * @param string $url  Address, with the folder of the language.
 * @param string $code Language of the address.
 * @return string
 */
function words_in_address( $url, $code ) {
	$all = get_option( BASES, array() );
	if ( ! is_array( $all ) || ! $all || ! uses_folders() ) {
		return $url;
	}
	$own = translated_bases( $code );
	foreach ( address_bases() as $name => $base ) {
		$from = array( $base['word'] );
		foreach ( $all as $words ) {
			if ( ! empty( $words[ $name ]['word'] ) ) {
				$from[] = $words[ $name ]['word'];
			}
		}
		$new = change_base( $url, $code, $base['front'], $from, empty( $own[ $name ]['word'] ) ? $base['word'] : $own[ $name ]['word'] );
		if ( $new !== $url ) {
			return $new;
		}
	}
	return $url;
}

/**
 * The rules of WordPress, with the words of the language of the visit first.
 *
 * @param mixed $rules Rules: how an address looks => what it asks.
 * @return mixed
 */
function rules_in_language( $rules ) {
	if ( ! is_array( $rules ) || ! is_translated_visit() ) {
		return $rules;
	}
	$bases = address_bases();
	$more  = array();
	foreach ( translated_bases( visit_language() ) as $name => $own ) {
		if ( empty( $own['word'] ) || ! isset( $bases[ $name ] ) ) {
			continue;
		}
		$old = $bases[ $name ]['front'] . $bases[ $name ]['word'] . '/';
		$new = $bases[ $name ]['front'] . preg_quote( rawurldecode( $own['word'] ), '#' ) . '/';
		foreach ( $rules as $rule => $query ) {
			if ( 0 === strpos( (string) $rule, $old ) ) {
				$more[ $new . substr( $rule, strlen( $old ) ) ] = $query;
			}
		}
	}
	return $more + $rules;
}

/**
 * Adds them while WordPress reads the address, and only then.
 *
 * @param bool $parse Whether WordPress reads it.
 * @return bool
 */
function read_words_of_address( $parse ) {
	global $wp_rewrite;
	if ( $parse && is_translated_visit() && uses_folders() && translated_bases( visit_language() ) ) {
		$wp_rewrite->wp_rewrite_rules(); // If the list is empty WordPress makes it here, without our words.
		add_filter( 'option_rewrite_rules', __NAMESPACE__ . '\\rules_in_language' );
	}
	return $parse;
}

/**
 * Addresses with the word of before lead to the new one: the original word, and those it had.
 */
function send_to_new_word() {
	$code = visit_language();
	if ( ! is_translated_visit() || ! uses_folders() || previewed() || is_preview() || picking() || ! in_array( $code, visible_languages(), true ) || ! isset( $_SERVER['REQUEST_URI'] ) ) {
		return;
	}
	$words = translated_bases( $code );
	if ( ! $words ) {
		return;
	}
	$here  = preg_replace( '~^(https?://[^/]+).*$~', '$1', home_base() ) . esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) );
	$bases = address_bases();
	foreach ( array_intersect_key( $words, $bases ) as $name => $own ) {
		if ( empty( $own['word'] ) ) {
			continue;
		}
		list( $kind, $what ) = explode( ':', $name . ':' );
		$is                  = ( 'type' === $kind && ( is_singular( $what ) || is_post_type_archive( $what ) ) ) || ( 'archive' === $kind && is_post_type_archive( $what ) ) || ( 'tax' === $kind && ( is_tax( $what ) || ( 'category' === $what && is_category() ) || ( 'post_tag' === $what && is_tag() ) ) ) || ( 'author' === $kind && is_author() ) || ( 'search' === $kind && is_search() );
		$from                = array_merge( $is ? array( $bases[ $name ]['word'] ) : array(), is_404() && isset( $own['before'] ) ? (array) $own['before'] : array() );
		$to                  = $from ? change_base( $here, $code, $bases[ $name ]['front'], array_diff( $from, array( $own['word'] ) ), $own['word'] ) : $here;
		if ( $to !== $here ) {
			wp_safe_redirect( $to, 301, 'OpenPlugWP' );
			exit;
		}
	}
}

/**
 * Saves the word of a language, or takes it away.
 *
 * @param string $name Name of the word.
 * @param string $word Word, or empty for the original. It can have more than one part, such as our/works.
 * @param string $code Language.
 * @return true|\WP_Error
 */
function save_base( $name, $word, $code ) {
	$bases = address_bases();
	if ( ! isset( $bases[ $name ] ) || ! isset( other_languages()[ $code ] ) ) {
		return new \WP_Error( 'openplug_base', __( 'There is no word like this in the addresses. Nothing was saved.', 'openplug-translations' ) );
	}
	$word = implode( '/', array_filter( array_map( 'sanitize_title', explode( '/', rawurldecode( $word ) ) ), 'strlen' ) );
	$word = $bases[ $name ]['word'] === $word ? '' : $word;
	$all  = get_option( BASES, array() );
	$all  = is_array( $all ) ? $all : array();
	$was  = isset( $all[ $code ][ $name ] ) ? $all[ $code ][ $name ] : array();
	$old  = isset( $was['word'] ) ? $was['word'] : '';
	if ( '' !== $word && $word !== $old ) {
		$taken = base_taken( $name, $word, $code );
		if ( '' !== $taken ) {
			return new \WP_Error(
				'openplug_taken',
				/* translators: 1: address such as /en/works/, 2: title of a page, or name of a type of content. */
				sprintf( __( 'The address %1$s already belongs to “%2$s”. Choose another word. Nothing was changed.', 'openplug-translations' ), '/' . $code . '/' . $bases[ $name ]['front'] . $word . '/', $taken )
			);
		}
	}
	$before = isset( $was['before'] ) ? (array) $was['before'] : array();
	if ( '' !== $old && $old !== $word ) {
		$before[] = $old;
	}
	$all[ $code ][ $name ] = array(
		'word'   => $word,
		'from'   => $bases[ $name ]['word'],
		'before' => array_slice( array_values( array_unique( array_diff( $before, array( $word ) ) ) ), -5 ),
	);
	if ( '' === $word && ! $all[ $code ][ $name ]['before'] ) {
		unset( $all[ $code ][ $name ] );
	}
	update_option( BASES, array_filter( $all ), true );
	texts_changed( $code );
	return true;
}

/**
 * Who already has an address in a language.
 *
 * @param string $name Name of the word that would go there.
 * @param string $word Word.
 * @param string $code Language.
 * @return string Its title, or empty.
 */
function base_taken( $name, $word, $code ) {
	$bases = address_bases();
	$own   = translated_bases( $code );
	foreach ( $bases as $other => $base ) {
		$there = empty( $own[ $other ]['word'] ) ? $base['word'] : $own[ $other ]['word'];
		// The list of a type can have the same word as its pages.
		if ( $other !== $name && $base['front'] === $bases[ $name ]['front'] && in_array( $word, array( $there, $base['word'] ), true ) && substr( $other, strpos( $other . ':', ':' ) ) !== substr( $name, strpos( $name . ':', ':' ) ) ) {
			return $base['label'];
		}
	}
	if ( '' !== $bases[ $name ]['front'] ) {
		return '';
	}
	$found = get_posts(
		array(
			'name'        => basename( $word ),
			'post_type'   => posts_at_root() ? array( 'page', 'post' ) : 'page',
			'post_status' => array( 'publish', 'future', 'private', 'draft', 'pending' ),
			'numberposts' => 10,
			QUERY_VAR     => $code,
		)
	);
	foreach ( $found as $post ) {
		if ( ( 'post' === $post->post_type ? $post->post_name : get_page_uri( $post ) ) === $word ) {
			return '' === $post->post_title ? '/' . $word . '/' : $post->post_title;
		}
	}
	return '';
}

/**
 * Keeps a new page from taking an address that begins the ones of a type of content, in its own language only.
 *
 * @param string $slug   Word chosen for the page.
 * @param int    $id     Post ID.
 * @param string $status Status.
 * @param string $type   Type.
 * @param int    $parent Page above.
 * @return string
 */
function free_of_bases( $slug, $id, $status, $type, $parent ) {
	if ( ! $id || $parent || ! ( 'page' === $type || ( 'post' === $type && posts_at_root() ) ) || ! get_option( BASES ) ) {
		return $slug;
	}
	$code  = post_language( $id );
	$words = translated_bases( $code );
	$bases = $words ? address_bases() : array();
	foreach ( $words as $name => $own ) {
		if ( ! empty( $own['word'] ) && $own['word'] === $slug && isset( $bases[ $name ] ) && '' === $bases[ $name ]['front'] ) {
			for ( $number = 2; $number < 100; $number++ ) {
				if ( ! slug_taken( $slug . '-' . $number, $id, $type, $parent, $code ) ) {
					return $slug . '-' . $number;
				}
			}
		}
	}
	return $slug;
}

if ( is_active() ) {
	add_filter( 'do_parse_request', __NAMESPACE__ . '\\read_words_of_address' );
	add_action(
		'parse_request',
		static function () {
			remove_filter( 'option_rewrite_rules', __NAMESPACE__ . '\\rules_in_language' );
		},
		0
	);
	add_action( 'template_redirect', __NAMESPACE__ . '\\send_to_new_word', 4 );
	add_filter( 'wp_unique_post_slug', __NAMESPACE__ . '\\free_of_bases', 30, 5 );
	// After address.php has written the folder of the language.
	add_filter(
		'post_type_link',
		static function ( $url, $post ) {
			$type = get_post_type( $post );
			return in_array( $type, translatable_types(), true ) ? address_with_base( $url, 'type:' . $type, post_language( is_object( $post ) ? $post->ID : (int) $post ) ) : $url;
		},
		21,
		2
	);
	add_filter(
		'term_link',
		static function ( $url, $term, $taxonomy ) {
			return in_array( $taxonomy, translatable_taxonomies(), true ) ? address_with_base( $url, 'tax:' . $taxonomy, language_of_object( $term->term_id, 'term' ) ) : $url;
		},
		21,
		3
	);
	add_filter(
		'post_type_archive_link',
		static function ( $url, $type ) {
			$bases = is_translated_visit() ? address_bases() : array();
			return $bases ? address_with_base( $url, isset( $bases[ 'archive:' . $type ] ) ? 'archive:' . $type : 'type:' . $type, visit_language() ) : $url;
		},
		21,
		2
	);
	foreach ( array(
		'author_link'                 => 'author',
		'author_feed_link'            => 'author',
		'search_link'                 => 'search',
		'search_feed_link'            => 'search',
		'post_type_archive_feed_link' => '',
	) as $openplug_translations_hook => $openplug_translations_word ) {
		add_filter(
			$openplug_translations_hook,
			static function ( $url ) use ( $openplug_translations_word ) {
				if ( ! is_translated_visit() ) {
					return $url;
				}
				return '' === $openplug_translations_word ? words_in_address( $url, visit_language() ) : address_with_base( $url, $openplug_translations_word, visit_language() );
			},
			21
		);
	}
	unset( $openplug_translations_hook, $openplug_translations_word );
}
