<?php
/**
 * One menu for all the languages, and patterns in the language of the page.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * Whether something without a translation stays in the menus of the other languages.
 *
 * @return bool
 */
function keeps_untranslated() {
	return 'keep' === settings()->get( 'untranslated' );
}

/**
 * Label of an item in the language of the visit.
 *
 * @param string $label    Label.
 * @param string $original Title of the page it leads to, in the main language.
 * @param string $title    Title of the translated page.
 * @return string
 */
function item_label( $label, $original = '', $title = '' ) {
	$own = text_in( $label, 'menu' );
	if ( '' !== $own ) {
		return $own;
	}
	return '' !== $title && fingerprint( wp_specialchars_decode( $label ) ) === fingerprint( wp_specialchars_decode( $original ) ) ? $title : $label;
}

/**
 * Loads the languages of everything the menus lead to, before WordPress asks for the address of each item.
 *
 * @param mixed $item Null, or an item somebody else has already made.
 * @return mixed
 */
function prime_menus( $item ) {
	global $wpdb;
	static $done = false;
	if ( ! $done && '' !== visit_language() ) {
		$done = true;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Once for each visit with a menu. WordPress has it in the cache one by one.
		$rows = $wpdb->get_results( "SELECT o.meta_value AS id, t.meta_value AS type FROM {$wpdb->postmeta} o JOIN {$wpdb->postmeta} t ON t.post_id = o.post_id AND t.meta_key = '_menu_item_type' WHERE o.meta_key = '_menu_item_object_id' AND t.meta_value IN ('post_type', 'taxonomy')" );
		foreach ( array(
			'post_type' => 'post',
			'taxonomy'  => 'term',
		) as $type => $kind ) {
			prime( wp_list_pluck( wp_list_filter( (array) $rows, array( 'type' => $type ) ), 'id' ), $kind, is_translated_visit() );
		}
	}
	return $item;
}

/**
 * Items of a menu in the language of the visit.
 *
 * @param object[] $items Items.
 * @return object[]
 */
function translate_menu( $items ) {
	if ( ! is_translated_visit() || ! is_array( $items ) ) {
		return $items;
	}
	$code = visit_language();
	$own  = array();
	$urls = array();
	foreach ( $items as $item ) {
		if ( in_array( $item->type, array( 'post_type', 'taxonomy' ), true ) ) {
			$own[ $item->ID ] = version_in( (int) $item->object_id, $code, 'taxonomy' === $item->type ? 'term' : 'post' );
		} elseif ( 'custom' === $item->type ) {
			$urls[] = (string) $item->url;
		}
	}
	_prime_post_caches( array_filter( array_values( $own ) ), true, false );
	$urls  = $urls ? translated_addresses( $urls ) : array();
	$drop  = array();
	foreach ( $items as $item ) {
		$from  = '';
		$title = '';
		if ( 'custom' === $item->type ) {
			$item->url = isset( $urls[ $item->url ] ) ? $urls[ $item->url ] : $item->url;
		} elseif ( 'post_type_archive' === $item->type ) {
			if ( in_array( $item->object, translatable_types(), true ) && ! language_has( $item->object, $code ) ) {
				if ( keeps_untranslated() ) {
					$item->url = address_in( (string) $item->url, main_language()['code'] );
				} else {
					$drop[ $item->ID ] = true; // Nothing of it is translated yet.
				}
			}
		} elseif ( isset( $own[ $item->ID ] ) ) {
			$term = 'taxonomy' === $item->type;
			$has  = in_array( $item->object, $term ? translatable_taxonomies() : translatable_types(), true );
			$to   = $term ? get_term( $own[ $item->ID ] ) : get_post( $own[ $item->ID ] );
			if ( $has && $own[ $item->ID ] && $to instanceof \WP_Term ) {
				$from            = (string) get_term_field( 'name', (int) $item->object_id );
				$title           = $to->name;
				$item->url       = get_term_link( $to );
				$item->object_id = (string) $to->term_id;
			} elseif ( $has && $own[ $item->ID ] && $to instanceof \WP_Post && 'publish' === $to->post_status ) {
				$from            = get_post_field( 'post_title', (int) $item->object_id, 'raw' );
				$title           = $to->post_title;
				$item->url       = get_permalink( $to );
				$item->object_id = (string) $to->ID;
			} elseif ( $has && ! keeps_untranslated() ) {
				$drop[ $item->ID ] = true;
			}
		}
		$item->title = item_label( $item->title, $from, $title );
		foreach ( array( 'attr_title', 'description' ) as $name ) {
			$item->$name = isset( $item->$name ) ? item_label( $item->$name ) : '';
		}
	}
	if ( $drop ) {
		// Who leads to something stays, also when it has no translation of its own.
		foreach ( array_reverse( $items ) as $item ) {
			if ( ! isset( $drop[ $item->ID ] ) ) {
				unset( $drop[ (int) $item->menu_item_parent ] );
			}
		}
		$items = array_values(
			array_filter(
				$items,
				static function ( $item ) use ( $drop ) {
					return ! isset( $drop[ $item->ID ] );
				}
			)
		);
	}
	return $items;
}

/**
 * The same for the Navigation block.
 *
 * @param \WP_Block_List $blocks Items.
 * @return \WP_Block_List
 */
function translate_navigation( $blocks ) {
	if ( ! is_translated_visit() || ! $blocks instanceof \WP_Block_List ) {
		return $blocks;
	}
	$ids  = array(
		'post' => array(),
		'term' => array(),
	);
	$urls = array();
	$look = static function ( $list ) use ( &$look, &$ids, &$urls ) {
		foreach ( $list as $block ) {
			$attrs = $block->parsed_block['attrs'];
			if ( is_page_item( $attrs ) ) {
				$ids['post'][] = (int) $attrs['id'];
			} elseif ( isset( $attrs['id'], $attrs['kind'] ) && 'taxonomy' === $attrs['kind'] ) {
				$ids['term'][] = (int) $attrs['id'];
			} elseif ( isset( $attrs['url'] ) && is_string( $attrs['url'] ) ) {
				$urls[] = $attrs['url'];
			}
			$look( $block->inner_blocks );
		}
	};
	$look( $blocks );
	prime( $ids['post'] );
	prime( $ids['term'], 'term' );
	return translate_items( $blocks, $urls ? translated_addresses( $urls ) : array() );
}

/**
 * Translates a list of items of the Navigation block, and takes away those with nothing to show.
 *
 * @param \WP_Block_List $blocks Items.
 * @param string[]       $urls   Addresses already translated.
 * @return \WP_Block_List
 */
function translate_items( $blocks, array $urls ) {
	$code = visit_language();
	$kept = array();
	foreach ( $blocks as $block ) {
		$name  = $block->name;
		$attrs = $block->parsed_block['attrs'];
		$inner = count( $block->inner_blocks );
		if ( $inner ) {
			$block->inner_blocks = translate_items( $block->inner_blocks, $urls );
		}
		if ( in_array( $name, array( 'core/navigation-link', 'core/navigation-submenu', 'core/home-link' ), true ) ) {
			$from  = '';
			$title = '';
			$page  = is_page_item( $attrs );
			$term  = ! $page && isset( $attrs['id'], $attrs['kind'] ) && 'taxonomy' === $attrs['kind'];
			if ( $page || $term ) {
				$id  = (int) $attrs['id'];
				$own = version_in( $id, $code, $term ? 'term' : 'post' );
				$to  = $own ? ( $term ? get_term( $own ) : get_post( $own ) ) : null;
				$has = $term ? get_term( $id ) instanceof \WP_Term && in_array( get_term( $id )->taxonomy, translatable_taxonomies(), true ) : in_array( get_post_type( $id ), translatable_types(), true );
				if ( $to instanceof \WP_Term || ( $to instanceof \WP_Post && 'publish' === $to->post_status ) ) {
					$from         = $term ? get_term_field( 'name', $id ) : get_post_field( 'post_title', $id, 'raw' );
					$title        = $term ? $to->name : $to->post_title;
					$attrs['url'] = $term ? get_term_link( $to ) : get_permalink( $to );
					$attrs['id']  = $own;
				} elseif ( $has && ! keeps_untranslated() && ! count( $block->inner_blocks ) ) {
					continue;
				}
			} elseif ( isset( $attrs['url'], $urls[ $attrs['url'] ] ) ) {
				$attrs['url'] = $urls[ $attrs['url'] ];
			}
			if ( isset( $attrs['label'] ) ) {
				$attrs['label'] = item_label( $attrs['label'], $from, $title );
			}
			foreach ( array( 'title', 'description' ) as $more ) {
				if ( isset( $attrs[ $more ] ) ) {
					$attrs[ $more ] = item_label( $attrs[ $more ] );
				}
			}
			$block->parsed_block['attrs'] = $attrs;
			unset( $block->attributes ); // WordPress makes them again from the ones above.
		}
		$kept[] = $block;
	}
	return new \WP_Block_List( $kept );
}

/**
 * Synced patterns in the language of the visit.
 *
 * @param array $block Block.
 * @return array
 */
function translate_pattern( $block ) {
	if ( 'core/block' === $block['blockName'] && is_translated_visit() && ! empty( $block['attrs']['ref'] ) ) {
		$own = version_in( (int) $block['attrs']['ref'], visit_language() );
		if ( $own && 'publish' === get_post_status( $own ) ) {
			$block['attrs']['ref'] = $own;
		}
	}
	return $block;
}

/**
 * Synced patterns a content uses.
 *
 * @param string $content Content.
 * @return int[] IDs.
 */
function patterns_in( $content ) {
	return preg_match_all( '~<!-- wp:block \{[^>]*?"ref":(\d+)~', (string) $content, $all ) ? array_values( array_unique( array_map( 'intval', $all[1] ) ) ) : array();
}

if ( is_active() ) {
	add_filter( 'pre_wp_setup_nav_menu_item', __NAMESPACE__ . '\\prime_menus' );
	add_filter( 'wp_get_nav_menu_items', __NAMESPACE__ . '\\translate_menu', 20 );
	add_filter( 'block_core_navigation_render_inner_blocks', __NAMESPACE__ . '\\translate_navigation', 20 );
	add_filter( 'render_block_data', __NAMESPACE__ . '\\translate_pattern' );
	add_filter(
		'the_content',
		static function ( $content ) {
			$patterns = is_translated_visit() ? patterns_in( $content ) : array();
			if ( count( $patterns ) > 1 ) {
				prime( $patterns );
			}
			return $content;
		},
		1
	);
}
