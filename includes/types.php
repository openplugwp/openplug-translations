<?php
/**
 * Which content has a language: pages, and the pieces used inside them, such as forms and popups.
 *
 * A piece has no page of its own, so it has no address, no links between languages and no switcher. A page that uses one
 * finds its translation by itself, and shows the original until there is one.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * Types of content of a shop. Only a shop decides what they do in other languages: see shop.php. A site can have its own
 * type called "product" without any shop: that one is content like the others.
 *
 * @return string[] Names.
 */
function shop_types() {
	$shop = class_exists( 'WooCommerce', false ) || function_exists( 'WC' );

	/**
	 * Filters the types of content that belong to a shop, and are not translated as pages.
	 *
	 * @param string[] $types Names of post types.
	 */
	return array_map( 'strval', (array) apply_filters( 'openplug_translations_shop_types', $shop ? array( 'product', 'product_variation' ) : array() ) );
}

/**
 * Types and taxonomies without a page of their own that can have a language: forms, popups, tables, choices of a filter.
 *
 * @return array[] Name => label, kind (type or taxonomy).
 */
function possible_pieces() {
	static $kept = null;
	if ( null !== $kept ) {
		return $kept;
	}
	$found = array();
	$skip  = '~^(?:acf-|wp_|jp_|elementor_|e-|shop_|scheduled-|openplug_)|(?:^|[_-])(?:log|logs|order|orders|entry|entries|submission|submissions|request|requests|revision|cache|import|export|redirect|template|templates|field_group|css)$~';
	foreach ( get_post_types( array( 'show_ui' => true, 'public' => false, '_builtin' => false ), 'objects' ) as $type ) {
		if ( ! preg_match( $skip, $type->name ) && ! in_array( $type->name, shop_types(), true ) ) {
			$found[ $type->name ] = array(
				'label' => $type->labels->name,
				'kind'  => 'type',
			);
		}
	}
	foreach ( get_taxonomies( array( 'show_ui' => true, 'public' => false, '_builtin' => false ), 'objects' ) as $taxonomy ) {
		if ( ! isset( $found[ $taxonomy->name ] ) && ! preg_match( $skip, $taxonomy->name ) && array_diff( (array) $taxonomy->object_type, shop_types() ) ) {
			$found[ $taxonomy->name ] = array(
				'label' => $taxonomy->labels->name,
				'kind'  => 'taxonomy',
			);
		}
	}

	/**
	 * Filters the types and taxonomies without a page of their own that can have a language.
	 *
	 * @param array[] $found Name => label, and kind: type or taxonomy.
	 */
	$found = (array) apply_filters( 'openplug_translations_possible_pieces', $found );
	if ( did_action( 'wp_loaded' ) ) {
		$kept = $found;
	}
	return $found;
}

/**
 * Pieces chosen in Settings.
 *
 * @return string[] Names of types and taxonomies.
 */
function chosen_pieces() {
	return array_values( array_filter( array_map( 'strval', (array) settings()->get( 'pieces' ) ) ) );
}

/**
 * Whether a type of content is a piece used inside pages, with no address of its own.
 *
 * @param string $type Name of a post type.
 * @return bool
 */
function is_piece( $type ) {
	return in_array( $type, chosen_pieces(), true ) && ! is_post_type_viewable( $type );
}

/**
 * How many of each piece the site has, to say in Settings which ones are worth it.
 *
 * @return int[] Name => number.
 */
function count_pieces() {
	$count = get_transient( 'openplug_translations_pieces' );
	$names = array_keys( possible_pieces() );
	if ( is_array( $count ) && ! array_diff( $names, array_keys( $count ) ) ) {
		return $count;
	}
	$count = array();
	foreach ( possible_pieces() as $name => $piece ) {
		if ( 'type' === $piece['kind'] ) {
			$all            = wp_count_posts( $name );
			$count[ $name ] = isset( $all->publish ) ? (int) $all->publish : 0;
		} else {
			$all            = wp_count_terms( array( 'taxonomy' => $name, 'hide_empty' => false ) );
			$count[ $name ] = is_wp_error( $all ) ? 0 : (int) $all;
		}
	}
	set_transient( 'openplug_translations_pieces', $count, HOUR_IN_SECONDS );
	return $count;
}

/**
 * Settings about content and fields.
 *
 * @return array[]
 */
function content_sections() {
	if ( ! is_active() ) {
		return array();
	}
	$fields = array();
	$pieces = possible_pieces();
	if ( $pieces ) {
		$count   = count_pieces();
		$options = array();
		$worth   = array();
		$files   = told_by_files();
		foreach ( $pieces as $name => $piece ) {
			$number           = isset( $count[ $name ] ) ? $count[ $name ] : 0;
			$options[ $name ] = sprintf(
				/* translators: 1: kind of content, such as Forms, 2: how many there are. */
				__( '%1$s (%2$s)', 'openplug-translations' ),
				$piece['label'],
				number_format_i18n( $number )
			);
			$asked = ! empty( $files[ 'type' === $piece['kind'] ? 'types' : 'taxonomies' ][ $name ] );
			if ( ! in_array( (string) $name, chosen_pieces(), true ) && $number && ( $asked || preg_match( '~form|popup|pop-up|modal|table|banner|slider|faq~i', $name ) ) ) {
				$worth[] = $piece['label'];
			}
		}
		$help = __( 'Forms, popups, tables and the choices of a filter have no page of their own. Those you choose are translated in the same editor. A page shows the translated one by itself, and the original until there is a translation.', 'openplug-translations' );
		if ( $worth ) {
			$help = sprintf(
				/* translators: %s: kinds of content, such as Forms, Popups. */
				__( 'We found some that visitors probably read: %s.', 'openplug-translations' ),
				'<strong>' . esc_html( implode( ', ', $worth ) ) . '</strong>'
			) . ' ' . $help;
		}
		$fields['pieces'] = array(
			'type'    => 'checks',
			'label'   => __( 'Pieces used inside pages', 'openplug-translations' ),
			'options' => $options,
			'help'    => $help,
			'local'   => true,
		);
	}
	return array(
		array(
			'title'  => __( 'Content and fields', 'openplug-translations' ),
			'id'     => 'content',
			// Not settings()->url(): it needs this list, which is being made.
			'text'   => esc_html__( 'Texts are found by themselves, also in the fields of ACF and in the blocks of your theme.', 'openplug-translations' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=openplug-translations&tab=settings&fields=1' ) ) . '">' . esc_html__( 'Choose field by field', 'openplug-translations' ) . '</a>',
			'fields' => $fields,
		),
	);
}

/**
 * The version of a piece in the language of the visit.
 *
 * @param int $id Post ID of a form, a popup and so on.
 * @return int The same one when it is not a piece, or has no translation online.
 */
function visit_piece( $id ) {
	$id = (int) $id;
	if ( $id < 1 || ! is_piece( (string) get_post_type( $id ) ) ) {
		return $id;
	}
	$own = version_in( $id, visit_language() );
	return $own && 'publish' === get_post_status( $own ) ? $own : $id;
}

/**
 * A list of pieces, each in the language of the visit when it has that translation.
 *
 * @param \WP_Post[] $posts Posts.
 * @param \WP_Query  $query Query.
 * @return \WP_Post[]
 */
function visit_pieces( $posts, $query ) {
	if ( ! $query->get( 'openplug_pieces' ) || ! is_array( $posts ) ) {
		return $posts;
	}
	prime( wp_list_pluck( $posts, 'ID' ) );
	foreach ( $posts as $number => $post ) {
		$own = $post instanceof \WP_Post ? visit_piece( $post->ID ) : 0;
		if ( $own && $own !== $post->ID ) {
			$posts[ $number ] = get_post( $own );
		}
	}
	return $posts;
}

/**
 * Settings of a block or of a shortcode that say which piece to show, in the language of the visit.
 *
 * @param array $attributes Name => value.
 * @return array
 */
function visit_piece_settings( array $attributes ) {
	foreach ( $attributes as $name => $value ) {
		if ( ( is_int( $value ) || ( is_string( $value ) && ctype_digit( $value ) ) ) && preg_match( '~(?:^|[a-z_-])(?:id|form|popup|table|modal|banner|slider|ref)$~i', (string) $name ) ) {
			$own = visit_piece( (int) $value );
			if ( (int) $value !== $own ) {
				$attributes[ $name ] = is_int( $value ) ? $own : (string) $own;
			}
		}
	}
	return $attributes;
}

/**
 * Whether this visit has to look for the translation of the pieces.
 *
 * @return bool
 */
function visit_has_pieces() {
	return is_translated_visit() && ! is_admin() && ! is_rest() && chosen_pieces();
}

if ( is_active() ) {
	add_filter(
		'render_block_data',
		static function ( $block ) {
			// The fields of a block of ACF are translated where they are read: see visit_field().
			if ( ! empty( $block['attrs'] ) && ! isset( $block['attrs']['data'] ) && ! empty( $block['blockName'] ) && 0 !== strpos( $block['blockName'], 'core/' ) && visit_has_pieces() ) {
				$block['attrs'] = visit_piece_settings( $block['attrs'] );
			}
			return $block;
		}
	);
	add_filter( 'the_posts', __NAMESPACE__ . '\\visit_pieces', 5, 2 );
	add_filter(
		'pre_do_shortcode_tag',
		static function ( $output, $tag, $attributes, $match ) {
			global $shortcode_tags;
			if ( false !== $output || ! is_array( $attributes ) || ! visit_has_pieces() || ! isset( $shortcode_tags[ $tag ] ) ) {
				return $output;
			}
			$own = visit_piece_settings( $attributes );
			if ( $own === $attributes ) {
				return $output;
			}
			return $match[1] . call_user_func( $shortcode_tags[ $tag ], $own, isset( $match[5] ) ? $match[5] : null, $tag ) . $match[6];
		},
		10,
		4
	);
	add_action(
		'update_option_openplug_translations',
		static function ( $old, $new ) {
			$had  = isset( $old['pieces'] ) ? (array) $old['pieces'] : array();
			$have = isset( $new['pieces'] ) ? (array) $new['pieces'] : array();
			if ( $had !== $have ) {
				delete_transient( 'openplug_translations_pieces' );
			}
		},
		10,
		2
	);
}
