<?php
/**
 * What search engines read: which other versions a page has. Where the switcher leads, and which template a
 * translation has.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * The page being shown, in every language who is looking can see.
 *
 * @return array[] Code => url (empty when nothing there is worth a visit), name (title of the page it leads to, when it
 *                 is another one), exact (whether it is this same page, translated), and kind: page, list (the same list,
 *                 with other things in it), shared (the same content, in one language only), near (the nearest page
 *                 there is), home (the home of that language) or none.
 */
function page_versions() {
	static $kept = array();
	global $wp_query;
	$codes = visible_languages();
	$key   = visit_language() . '|' . implode( ',', $codes ) . '|' . ( $wp_query ? $wp_query->query_vars_hash : '' );
	if ( isset( $kept[ $key ] ) ) {
		return $kept[ $key ];
	}
	$urls = array();
	$kind = 'page';
	$here = visit_origin() . preg_replace( '~/page/\d+~', '', isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/' );
	$same = static function ( $url ) use ( $codes ) {
		$all = array();
		foreach ( $codes as $code ) {
			$all[ $code ] = address_in( $url, $code );
		}
		return $all;
	};
	if ( shows_shared() ) {
		$kind = 'shared';
		$urls = $same( is_singular() ? (string) get_permalink( get_queried_object_id() ) : $here );
	} elseif ( is_singular() && in_array( get_post_type( get_queried_object_id() ), translatable_types(), true ) ) {
		$urls = array_map( 'get_permalink', open_versions( get_queried_object_id() ) );
	} elseif ( is_home() && 'page' === get_option( 'show_on_front' ) && raw_page( 'page_for_posts' ) ) {
		$urls = array_map( 'get_permalink', open_versions( raw_page( 'page_for_posts' ) ) );
	} elseif ( is_home() || is_front_page() ) {
		foreach ( array_filter( $codes, __NAMESPACE__ . '\\home_is_online' ) as $code ) {
			$urls[ $code ] = home_of( $code );
		}
	} elseif ( ( is_category() || is_tag() || is_tax() ) && get_queried_object() instanceof \WP_Term && in_array( get_queried_object()->taxonomy, translatable_taxonomies(), true ) ) {
		$all = versions_of( get_queried_object_id(), 'term' );
		foreach ( array_intersect( $codes, array_map( 'strval', array_keys( $all ) ) ) as $code ) {
			$term = get_term( $all[ $code ] );
			if ( $term instanceof \WP_Term && ( $term->count || visit_language() === $code ) ) {
				$urls[ $code ] = get_term_link( $term );
			}
		}
	} elseif ( shown_shop_page() ) {
		$urls = array_map( 'get_permalink', open_versions( shown_shop_page() ) );
	} elseif ( is_post_type_archive() && is_string( archived_type() ) ) {
		$link = (string) get_post_type_archive_link( archived_type() );
		foreach ( $codes as $code ) {
			if ( language_has( archived_type(), $code ) ) {
				$urls[ $code ] = words_in_address( address_in( $link, $code ), $code );
			}
		}
	} elseif ( is_archive() || is_search() ) {
		$kind = 'list';
		foreach ( $same( $here ) as $code => $url ) {
			$urls[ $code ] = words_in_address( $url, (string) $code );
		}
	}
	$all = array();
	foreach ( $codes as $code ) {
		if ( isset( $urls[ $code ] ) && is_string( $urls[ $code ] ) ) {
			$all[ $code ] = array(
				'url'   => $urls[ $code ],
				'name'  => '',
				'exact' => 'page' === $kind,
				'kind'  => $kind,
			);
			continue;
		}
		if ( visit_language() === $code && ! is_404() ) {
			$all[ $code ] = array(
				'url'   => address_in( $here, $code ),
				'name'  => '',
				'exact' => false,
				'kind'  => 'list',
			);
			continue;
		}
		$near         = is_404() ? array() : near_page( $code );
		$home         = home_is_online( $code );
		$all[ $code ] = array(
			'url'   => $near ? $near[0] : ( $home ? home_of( $code ) : '' ),
			'name'  => $near ? $near[1] : '',
			'exact' => false,
			'kind'  => $near ? 'near' : ( $home ? ( is_404() ? 'list' : 'home' ) : 'none' ),
		);
	}
	$kept[ $key ] = $all;
	return $all;
}

/**
 * Type whose archive is being shown, when it has a language.
 *
 * @return string|null
 */
function archived_type() {
	$types = array_values( (array) get_query_var( 'post_type' ) );
	return 1 === count( $types ) && in_array( $types[0], translatable_types(), true ) ? $types[0] : null;
}

/**
 * The nearest thing a language has, when it does not have the page being shown: the page above it, its category, or
 * the list it is in.
 *
 * @param string $code Language.
 * @return string[] Address and title. Empty when there is only the home.
 */
function near_page( $code ) {
	$id   = get_queried_object_id();
	$term = static function ( array $ids ) use ( $code ) {
		prime( $ids, 'term' );
		foreach ( $ids as $one ) {
			$own = get_term( version_in( (int) $one, $code, 'term' ) );
			if ( $own instanceof \WP_Term && $own->count ) {
				return array( (string) get_term_link( $own ), $own->name );
			}
		}
		return array();
	};
	if ( ! is_singular() ) {
		$object = get_queried_object();
		if ( ! $object instanceof \WP_Term || ! in_array( $object->taxonomy, translatable_taxonomies(), true ) ) {
			return array();
		}
		$above = $term( get_ancestors( $id, $object->taxonomy, 'taxonomy' ) );
		$types = array_values( array_intersect( get_taxonomy( $object->taxonomy )->object_type, translatable_types() ) );
		return $above || ! $types ? $above : near_list( $types[0], $code );
	}
	$type  = (string) get_post_type( $id );
	$above = get_post_ancestors( $id );
	prime( $above );
	foreach ( $above as $one ) {
		$own = version_in( $one, $code );
		if ( $own && 'publish' === get_post_status( $own ) ) {
			return array( (string) get_permalink( $own ), get_the_title( $own ) );
		}
	}
	foreach ( array_intersect( get_object_taxonomies( $type ), translatable_taxonomies() ) as $taxonomy ) {
		$terms = is_taxonomy_hierarchical( $taxonomy ) ? get_the_terms( $id, $taxonomy ) : array();
		$near  = is_array( $terms ) ? $term( wp_list_pluck( $terms, 'term_id' ) ) : array();
		if ( $near ) {
			return $near;
		}
	}
	return near_list( $type, $code );
}

/**
 * The list of a type of content in a language.
 *
 * @param string $type Type.
 * @param string $code Language.
 * @return string[] Address and title. Empty when it has none.
 */
function near_list( $type, $code ) {
	if ( 'post' === $type ) {
		$page = 'page' === get_option( 'show_on_front' ) ? raw_page( 'page_for_posts' ) : 0;
		prime( array( $page, raw_page( 'page_on_front' ) ) ); // The switcher needs the home right after: together.
		$own  = $page ? version_in( $page, $code ) : 0;
		return $own && 'publish' === get_post_status( $own ) ? array( (string) get_permalink( $own ), get_the_title( $own ) ) : array();
	}
	$link = 'page' === $type ? false : get_post_type_archive_link( $type );
	return $link && language_has( $type, $code ) ? array( words_in_address( address_in( $link, $code ), $code ), (string) get_post_type_object( $type )->labels->name ) : array();
}

/**
 * A language as HTML and search engines write it: en, or en-GB when the site has more than one English.
 *
 * @param string $code Code.
 * @return string
 */
function hreflang( $code ) {
	$language = language( $code );
	if ( ! $language ) {
		return $code;
	}
	$short = static function ( $locale ) {
		$known = known_languages();
		$first = strtok( $locale, '_' );
		return isset( $known[ $locale ] ) ? strtok( $known[ $locale ]['code'], '-' ) : $first;
	};
	$mine  = $short( $language['locale'] );
	$same  = 0;
	foreach ( array_merge( array( main_language() ), array_values( other_languages() ) ) as $other ) {
		$same += $short( $other['locale'] ) === $mine ? 1 : 0;
	}
	return $same > 1 && preg_match( '/^[a-z]{2,3}_([A-Z]{2})/', $language['locale'], $match ) ? $mine . '-' . $match[1] : $mine;
}

/**
 * Prints the other versions of the page. Each names all of them, itself included, or search engines don't trust it.
 */
function print_versions() {
	if ( is_paged() || is_404() || is_search() || '' === visit_language() ) {
		return;
	}
	$urls = array();
	foreach ( page_versions() as $code => $version ) {
		if ( $version['exact'] && is_public( (string) $code ) ) {
			$urls[ $code ] = $version['url'];
		}
	}
	$main  = main_language()['code'];
	$tags  = array();
	$plain = array();
	foreach ( isset( $urls[ visit_language() ] ) ? $urls : array() as $code => $url ) {
		$tag  = hreflang( (string) $code );
		$base = (string) strtok( $tag, '-' );
		if ( 2 === strlen( $base ) ) { // Search engines read no others, such as ckb.
			$tags[ $tag ] = $url;
			$plain       += array( $base => $url ); // English for who is neither in America nor in England: the first of the two.
		}
	}
	if ( count( $tags ) < 2 ) {
		return;
	}
	foreach ( $tags + $plain as $tag => $url ) {
		printf( '<link rel="alternate" hreflang="%s" href="%s">' . "\n", esc_attr( $tag ), esc_url( $url ) );
	}
	$chosen = (string) settings()->get( 'x_default' );
	$chosen = isset( $urls[ $chosen ] ) ? $chosen : $main;
	printf( '<link rel="alternate" hreflang="x-default" href="%s">' . "\n", esc_url( isset( $urls[ $chosen ] ) ? $urls[ $chosen ] : reset( $urls ) ) );
}

/**
 * Lets the theme use, for a translation, the template it made for the original by name or by number, such as
 * page-contatti.php or category-12.php. One made for the translation comes first.
 *
 * @param string[] $templates Files, in the order WordPress looks for them.
 * @return string[]
 */
function original_templates( $templates ) {
	$object = is_translated_visit() ? get_queried_object() : null;
	$more   = array();
	$before = '';
	if ( $object instanceof \WP_Post ) {
		$first = get_post( group_of( $object->ID )['original'] );
		if ( $first && $first->ID !== $object->ID ) {
			$page   = 'page' === $object->post_type;
			$name   = $page ? 'page-' : 'single-' . $object->post_type . '-';
			$before = $page ? 'page.php' : 'single-' . $object->post_type . '.php';
			$more   = array( $name . urldecode( $first->post_name ), $name . $first->post_name );
			$more   = $page ? array_merge( $more, array( $name . $first->ID ) ) : $more;
		}
	} elseif ( $object instanceof \WP_Term ) {
		$first = get_term( group_of( $object->term_id, 'term' )['original'] );
		if ( $first instanceof \WP_Term && $first->term_id !== $object->term_id ) {
			$short  = array(
				'category' => 'category',
				'post_tag' => 'tag',
			);
			$name   = isset( $short[ $object->taxonomy ] ) ? $short[ $object->taxonomy ] : 'taxonomy-' . $object->taxonomy;
			$before = $name . '.php';
			$more   = array( $name . '-' . urldecode( $first->slug ), $name . '-' . $first->slug, $name . '-' . $first->term_id );
		}
	}
	$place = array_search( $before, $templates, true );
	if ( ! $more || false === $place ) {
		return $templates;
	}
	foreach ( $more as $key => $file ) {
		$more[ $key ] = $file . '.php';
	}
	array_splice( $templates, $place, 0, array_values( array_diff( array_unique( $more ), $templates ) ) );
	return $templates;
}

if ( is_active() ) {
	foreach ( array( 'page', 'single', 'category', 'tag', 'taxonomy' ) as $openplug_translations_hook ) {
		add_filter( $openplug_translations_hook . '_template_hierarchy', __NAMESPACE__ . '\\original_templates' );
	}
	unset( $openplug_translations_hook );
	add_action( 'wp_head', __NAMESPACE__ . '\\print_versions', 5 );
}
