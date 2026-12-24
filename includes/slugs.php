<?php
/**
 * The same word in the address of two languages: /contact/ and /en/contact/.
 *
 * WordPress wants every address to be different without looking at the language, and would write /en/contact-2/. For
 * pages we let two languages have the same word, and say which page a visit wants. Categories must keep different names
 * in the database: news-en stays there, and is news in the address.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * Gives a page the word it wants, when only pages of other languages have it.
 *
 * @param string $slug   Word chosen by WordPress.
 * @param int    $id     Post ID.
 * @param string $status Status.
 * @param string $type   Type.
 * @param int    $parent Page above.
 * @param string $wanted Word that was asked.
 * @return string
 */
function own_slug( $slug, $id, $status, $type, $parent, $wanted ) {
	if ( $slug === $wanted || ! $id || is_piece( (string) $type ) || ! in_array( $type, translatable_types(), true ) || ( 'post' === $type && ctype_digit( (string) $wanted ) ) ) {
		return $slug;
	}
	$code = post_language( $id );
	for ( $number = 1; $number < 100; $number++ ) {
		$try = 1 === $number ? $wanted : _truncate_post_slug( $wanted, 200 - strlen( (string) $number ) - 1 ) . '-' . $number;
		if ( $try === $slug ) {
			break; // WordPress would have found nothing better.
		}
		if ( ! slug_taken( $try, $id, $type, $parent, $code ) ) {
			return $try;
		}
	}
	return $slug;
}

/**
 * Whether a word can't be the address of a page: another of the same language has it, or WordPress needs it.
 *
 * @param string $slug   Word.
 * @param int    $id     Post ID.
 * @param string $type   Type.
 * @param int    $parent Page above.
 * @param string $code   Language.
 * @return bool
 */
function slug_taken( $slug, $id, $type, $parent, $code ) {
	global $wpdb, $wp_rewrite;
	$tree  = is_post_type_hierarchical( $type );
	$feeds = is_array( $wp_rewrite->feeds ) ? $wp_rewrite->feeds : array();
	if ( in_array( $slug, $feeds, true ) || 'embed' === $slug || ( $tree && preg_match( '@^(?:page)?\d+$@', $slug ) ) ) {
		return true;
	}
	// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Filters of WordPress, asked as it asks them.
	if ( $tree ? apply_filters( 'wp_unique_post_slug_is_bad_hierarchical_slug', false, $slug, $type, $parent ) : apply_filters( 'wp_unique_post_slug_is_bad_flat_slug', false, $slug, $type ) ) {
		return true;
	}
	// phpcs:enable
	$where = $wpdb->prepare( "post_name = %s AND ID <> %d AND ( post_type = 'attachment' OR ( post_type = %s", $slug, $id, $type );
	$where .= language_sql( $wpdb->posts . '.ID', $code ) . ' ) )' . ( $tree ? $wpdb->prepare( ' AND post_parent = %d', $parent ) : '' );
	return (bool) $wpdb->get_var( "SELECT ID FROM {$wpdb->posts} WHERE $where LIMIT 1" ); // phpcs:ignore WordPress.DB -- Prepared above. When a page is saved.
}

/**
 * Whether posts have their name right after the home, as pages do.
 *
 * @return bool
 */
function posts_at_root() {
	return '%postname%' === trim( (string) get_option( 'permalink_structure' ), '/' );
}

/**
 * The page behind a path in one language, when more than one page has that name.
 *
 * @param string   $path  Path, without the language.
 * @param string[] $types Types it can be.
 * @param string   $code  Language.
 * @return int Post ID. 0 when there is no doubt, and WordPress finds it alone.
 */
function object_at( $path, array $types, $code ) {
	global $wpdb;
	$parts = array_map( 'sanitize_title_for_query', explode( '/', trim( rawurldecode( $path ), '/' ) ) );
	$key   = 'at-' . md5( implode( '/', $parts ) . '|' . implode( ',', $types ) . '|' . $code ) . wp_cache_get_last_changed( 'posts' ) . wp_cache_get_last_changed( 'terms' ); // The language of a page is a hidden term.
	$found = wp_cache_get( $key, 'openplug_translations' );
	if ( false !== $found ) {
		return (int) $found;
	}
	$in = implode( ',', array_fill( 0, count( $types ), '%s' ) );
	// phpcs:ignore WordPress.DB -- One question on a key of the table, kept in the cache.
	$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_type FROM {$wpdb->posts} WHERE post_name = %s AND post_status IN ('publish', 'private', 'future') AND post_type IN ($in) ORDER BY post_status = 'publish' DESC, ID", array_merge( array( end( $parts ) ), $types ) ) );
	$found = 0;
	if ( count( (array) $rows ) > 1 ) {
		prime( wp_list_pluck( $rows, 'ID' ), 'post', false );
		foreach ( array_unique( array( $code, main_language()['code'] ) ) as $one ) { // Not in this language: the visit is sent to the main one.
			foreach ( $rows as $row ) {
				if ( ! $found && post_language( (int) $row->ID ) === $one && ( ! is_post_type_hierarchical( $row->post_type ) || get_page_uri( (int) $row->ID ) === implode( '/', $parts ) ) ) {
					$found = (int) $row->ID;
				}
			}
		}
	}
	wp_cache_set( $key, $found, 'openplug_translations', DAY_IN_SECONDS );
	return $found;
}

/**
 * Tells WordPress which page or category an address wants, when the name is not enough.
 *
 * @param array $vars What WordPress read in the address.
 * @return array
 */
function request_in_language( $vars ) {
	$code = visit_language();
	if ( '' === $code || ! is_array( $vars ) ) {
		return $vars;
	}
	$path = '';
	if ( isset( $vars['pagename'] ) && is_string( $vars['pagename'] ) ) {
		$path  = $vars['pagename'];
		$types = posts_at_root() && false === strpos( trim( $path, '/' ), '/' ) ? array( 'page', 'post' ) : array( 'page' );
	} elseif ( isset( $vars['name'] ) && is_string( $vars['name'] ) ) {
		$path  = $vars['name'];
		$types = array( isset( $vars['post_type'] ) && is_string( $vars['post_type'] ) ? $vars['post_type'] : 'post' );
	}
	if ( '' !== $path ) {
		$id = array_intersect( $types, translatable_types() ) ? object_at( $path, $types, $code ) : 0;
		if ( $id ) {
			$type = get_post_type( $id );
			$var  = get_post_type_object( $type )->query_var;
			unset( $vars['pagename'], $vars['name'] );
			if ( $var ) {
				unset( $vars[ $var ] );
			}
			if ( 'page' === $type ) {
				$vars['page_id'] = $id;
			} else {
				$vars['p']         = $id;
				$vars['post_type'] = $type;
			}
		}
		return $vars;
	}
	foreach ( is_translated_visit() ? translatable_taxonomies() : array() as $taxonomy ) {
		$var = get_taxonomy( $taxonomy )->query_var;
		if ( ! $var || ! isset( $vars[ $var ] ) || ! is_string( $vars[ $var ] ) || preg_match( '~[,+\s]~', $vars[ $var ] ) ) {
			continue;
		}
		$name = basename( trim( $vars[ $var ], '/' ) );
		$own  = get_term_by( 'slug', $name . '-' . $code, $taxonomy );
		$same = $own ? get_term_by( 'slug', $name, $taxonomy ) : null;
		if ( $own && language_of_object( $own->term_id, 'term' ) === $code && ! ( $same && language_of_object( $same->term_id, 'term' ) === $code ) ) {
			$vars[ $var ] = $own->slug;
		}
	}
	return $vars;
}

/**
 * Takes the name of the language away from the address of a category: news, not news-en.
 *
 * @param string   $url      Address.
 * @param \WP_Term $term     Term.
 * @param string   $taxonomy Taxonomy.
 * @param string   $code     Its language.
 * @return string
 */
function short_term_address( $url, $term, $taxonomy, $code ) {
	static $kept = array();
	if ( ! uses_folders() ) {
		return $url;
	}
	$above = is_taxonomy_hierarchical( $taxonomy ) ? array_filter( array_map( 'get_term', get_ancestors( $term->term_id, $taxonomy, 'taxonomy' ) ), 'is_object' ) : array();
	foreach ( array_merge( array( $term ), $above ) as $one ) {
		$slug = isset( $one->slug ) ? (string) $one->slug : '';
		if ( substr( $slug, -strlen( $code ) - 1 ) !== '-' . $code ) {
			continue;
		}
		if ( ! isset( $kept[ $taxonomy ][ $slug ] ) ) {
			$short = substr( $slug, 0, -strlen( $code ) - 1 );
			$same  = '' === $short ? null : get_term_by( 'slug', $short, $taxonomy );
			// Only when the short word belongs to another language: otherwise it would lead somewhere else, or it was chosen like this.
			$kept[ $taxonomy ][ $slug ] = $same && language_of_object( $same->term_id, 'term' ) !== $code ? $short : $slug;
		}
		$url = (string) preg_replace( '~/' . preg_quote( $slug, '~' ) . '(?=/|\?|$)~', '/' . $kept[ $taxonomy ][ $slug ], $url );
	}
	return $url;
}

/**
 * After a page changed language, its word may be the one of another page there.
 *
 * @param int $id Post ID.
 */
function settle_slug( $id ) {
	load_work();
	$post = get_post( $id );
	if ( ! $post || '' === $post->post_name || ! slug_taken( $post->post_name, $id, $post->post_type, $post->post_parent, post_language( $id ) ) ) {
		return;
	}
	store_post(
		array(
			'ID'        => $id,
			'post_name' => wp_unique_post_slug( $post->post_name, $id, $post->post_status, $post->post_type, $post->post_parent ),
		)
	);
}

if ( is_active() ) {
	add_filter( 'wp_unique_post_slug', __NAMESPACE__ . '\\own_slug', 20, 6 );
	add_filter( 'request', __NAMESPACE__ . '\\request_in_language', 5 );
}
