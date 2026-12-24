<?php
/**
 * Reads the languages of a site made with another plugin: WPML or Polylang. It never writes in their data.
 *
 * The questions go to the database directly. With the other plugin on, WordPress would answer only for the language of
 * who is asking. With it off, WordPress does not know its taxonomies.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * The plugins we can read.
 */
const FOREIGN = array(
	'wpml'     => 'WPML',
	'polylang' => 'Polylang',
);

/**
 * Whether a table is in the database.
 *
 * @param string $table Whole name.
 * @return bool
 */
function has_table( $table ) {
	global $wpdb;
	static $known = array();
	if ( empty( $known[ $table ] ) ) {
		$known[ $table ] = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
	return $known[ $table ];
}

/**
 * Plugins whose data is on this site, whether they are on or not.
 *
 * @return string[] wpml, polylang.
 */
function foreign_names() {
	global $wpdb;
	static $found = null;
	if ( null !== $found ) {
		return $found;
	}
	$found  = array();
	$option = get_option( 'icl_sitepress_settings' );
	if ( is_array( $option ) && ! empty( $option['default_language'] ) && has_table( $wpdb->prefix . 'icl_translations' ) ) {
		$found[] = 'wpml';
	}
	$option = get_option( 'polylang' );
	if ( is_array( $option ) && ! empty( $option['default_lang'] ) && $wpdb->get_var( "SELECT term_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = 'language' LIMIT 1" ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$found[] = 'polylang';
	}
	return $found;
}

/**
 * Which of them is on right now.
 *
 * @return string wpml, polylang or empty.
 */
function foreign_running() {
	return 0 === strpos( rival(), 'sitepress-multilingual-cms/' ) ? 'wpml' : ( 0 === strpos( rival(), 'polylang' ) ? 'polylang' : '' );
}

/**
 * The plugin to read: the one that is on, or the only one with data.
 *
 * @return string wpml, polylang or empty.
 */
function foreign_name() {
	$names   = foreign_names();
	$running = foreign_running();
	return in_array( $running, $names, true ) ? $running : ( $names ? $names[0] : '' );
}

/**
 * Files of the other plugin and of its add-ons that are on.
 *
 * @return string[]
 */
function foreign_plugins() {
	return array_values(
		array_filter(
			array_map( 'strval', (array) get_option( 'active_plugins', array() ) ),
			static function ( $file ) {
				return (bool) preg_match( '~^(?:polylang[\w-]*|sitepress-multilingual-cms|wpml-[\w-]+|acfml|woocommerce-multilingual|acf-options-for-polylang)/~', $file );
			}
		)
	);
}

/**
 * A list that WordPress kept as text. No object can come out of it.
 *
 * @param mixed $text Text.
 * @return array
 */
function foreign_list( $text ) {
	$list = is_string( $text ) && is_serialized( $text ) ? @unserialize( trim( $text ), array( 'allowed_classes' => false ) ) : $text; // phpcs:ignore WordPress.PHP -- Without objects, and a broken text is an empty list.
	return is_array( $list ) ? $list : array();
}

/**
 * Code we can use for a language of the other plugin: the same, whenever it can be in an address.
 *
 * @param string   $code   Theirs, as in the address.
 * @param string   $locale Locale.
 * @param string[] $taken  Codes already used.
 * @return string Empty when there is none.
 */
function our_code( $code, $locale, array $taken ) {
	foreach ( array( $code, preg_replace( '~_.*$~', '', $locale ), $locale ) as $one ) {
		$one = strtolower( str_replace( '_', '-', (string) $one ) );
		if ( preg_match( '/^[a-z]{2,3}(?:-[a-z0-9]{2,8})*$/', $one ) && ! in_array( $one, $taken, true ) ) {
			return $one;
		}
	}
	return '';
}

/**
 * How a site was set up with the other plugin.
 *
 * @param string $name wpml or polylang.
 * @return array|null name, main (their code), languages (their code => code, folder, locale, name, english, rtl, hidden), address (folders, domains, parameter or content), main_folder, word (whether /language/ is in the address), hosts (their code => host), types and taxonomies (translated), shown (types shown also without a translation), bases (type => their code => word in the address), order.
 */
function foreign_source( $name ) {
	static $kept = array();
	if ( ! array_key_exists( $name, $kept ) ) {
		$source = null;
		if ( in_array( $name, foreign_names(), true ) ) {
			$source = 'wpml' === $name ? read_wpml() : read_polylang();
		}
		if ( $source ) {
			$taken = array();
			$codes = array_merge( array( $source['main'] ), array_diff( array_map( 'strval', array_keys( $source['languages'] ) ), array( $source['main'] ) ) );
			$all   = array();
			foreach ( $codes as $code ) {
				if ( isset( $source['languages'][ $code ] ) ) {
					$all[ $code ]         = $source['languages'][ $code ];
					$all[ $code ]['code'] = our_code( $all[ $code ]['folder'], $all[ $code ]['locale'], $taken );
					$taken[]              = $all[ $code ]['code'];
				}
			}
			$source['languages'] = $all;
			$source['name']      = $name;
		}
		$kept[ $name ] = $source;
	}
	return $kept[ $name ];
}

/**
 * Name, English name and direction of a language, with what the other plugin says of it.
 *
 * @param string $locale Locale.
 * @param array  $says   name, english and rtl, when they are known.
 * @return array locale, name, english, rtl.
 */
function describe_foreign( $locale, array $says ) {
	$known = array_diff_key( describe_locale( $locale ), array( 'code' => 1 ) );
	return array(
		'locale'  => $known['locale'],
		'name'    => $known['name'] === $known['locale'] && ! empty( $says['name'] ) ? $says['name'] : $known['name'],
		'english' => $known['english'] === $known['locale'] && ! empty( $says['english'] ) ? $says['english'] : $known['english'],
		'rtl'     => $known['rtl'] || ! empty( $says['rtl'] ),
	);
}

/**
 * How a site was set up with WPML.
 *
 * @return array|null As foreign_source().
 */
function read_wpml() {
	global $wpdb;
	$saved = get_option( 'icl_sitepress_settings' );
	$icl   = $wpdb->prefix . 'icl_';
	if ( ! has_table( $icl . 'languages' ) ) {
		return null;
	}
	// phpcs:disable WordPress.DB -- Tables of the other plugin, read once while somebody looks at the import. An older version can have less columns, so we ask for all of them.
	$rows    = (array) $wpdb->get_results( "SELECT * FROM {$icl}languages WHERE active = 1", ARRAY_A );
	$names   = has_table( $icl . 'languages_translations' ) ? array_column( (array) $wpdb->get_results( "SELECT language_code, name FROM {$icl}languages_translations WHERE language_code = display_language_code", ARRAY_A ), 'name', 'language_code' ) : array();
	$locales = has_table( $icl . 'locale_map' ) ? array_column( (array) $wpdb->get_results( "SELECT code, locale FROM {$icl}locale_map", ARRAY_A ), 'locale', 'code' ) : array();
	$bases   = array();
	if ( has_table( $icl . 'strings' ) && has_table( $icl . 'string_translations' ) ) {
		foreach ( (array) $wpdb->get_results( "SELECT s.name, t.language, t.value FROM {$icl}strings s JOIN {$icl}string_translations t ON t.string_id = s.id WHERE s.context = 'WordPress' AND ( s.name LIKE 'URL slug: %' OR s.name LIKE 'URL % tax slug' ) AND t.value <> ''", ARRAY_A ) as $row ) {
			$bases[ preg_replace( '~^URL (?:slug: )?| tax slug$~i', '', $row['name'] ) ][ $row['language'] ] = trim( $row['value'], '/' );
		}
	}
	// phpcs:enable
	$hidden    = isset( $saved['hidden_languages'] ) ? array_map( 'strval', (array) $saved['hidden_languages'] ) : array();
	$languages = array();
	foreach ( $rows as $row ) {
		$code   = (string) $row['code'];
		$locale = ! empty( $locales[ $code ] ) ? $locales[ $code ] : ( empty( $row['default_locale'] ) ? $code : $row['default_locale'] );
		$folder = isset( $row['display_code'] ) ? trim( (string) $row['display_code'] ) : '';

		$languages[ $code ] = array(
			'folder' => '' === $folder || '0' === $folder ? $code : $folder,
			'hidden' => in_array( $code, $hidden, true ),
		) + describe_foreign(
			(string) $locale,
			array(
				'name'    => isset( $names[ $code ] ) ? $names[ $code ] : '',
				'english' => isset( $row['english_name'] ) ? $row['english_name'] : '',
				'rtl'     => ! empty( $row['is_rtl'] ),
			)
		);
	}
	$order     = isset( $saved['languages_order'] ) ? array_map( 'strval', (array) $saved['languages_order'] ) : array();
	$languages = array_replace( array_intersect_key( array_flip( $order ), $languages ), $languages );
	if ( ! isset( $languages[ $saved['default_language'] ] ) ) {
		return null;
	}
	$urls  = isset( $saved['urls'] ) ? (array) $saved['urls'] : array();
	$kinds = array(
		1 => 'folders',
		2 => 'domains',
		3 => 'parameter',
	);
	$kind  = isset( $saved['language_negotiation_type'] ) ? (int) $saved['language_negotiation_type'] : 1;
	$hosts = array();
	foreach ( isset( $saved['language_domains'] ) ? (array) $saved['language_domains'] : array() as $code => $host ) {
		if ( is_string( $host ) && '' !== $host ) {
			$hosts[ $code ] = strtolower( trim( preg_replace( '~^https?://~i', '', $host ), '/' ) );
		}
	}
	$types = array_replace(
		array(
			'post'     => 1,
			'page'     => 1,
			'wp_block' => 1,
		),
		isset( $saved['custom_posts_sync_option'] ) ? array_map( 'intval', (array) $saved['custom_posts_sync_option'] ) : array()
	);
	$taxes = array_replace(
		array(
			'category' => 1,
			'post_tag' => 1,
		),
		isset( $saved['taxonomies_sync_option'] ) ? array_map( 'intval', (array) $saved['taxonomies_sync_option'] ) : array()
	);
	return array(
		'main'        => (string) $saved['default_language'],
		'languages'   => $languages,
		'address'     => isset( $kinds[ $kind ] ) ? $kinds[ $kind ] : 'folders',
		'main_folder' => 1 === $kind && ! empty( $urls['directory_for_default_language'] ),
		'word'        => false,
		'hosts'       => 2 === $kind ? $hosts : array(),
		'types'       => array_map( 'strval', array_keys( array_filter( $types ) ) ),
		'taxonomies'  => array_map( 'strval', array_keys( array_filter( $taxes ) ) ),
		'shown'       => array_map( 'strval', array_keys( $types, 2, true ) ),
		'bases'       => empty( $saved['posts_slug_translation']['on'] ) ? array() : $bases,
	);
}

/**
 * How a site was set up with Polylang.
 *
 * @return array|null As foreign_source(), and each language has also term, posts and terms: the numbers its data uses.
 */
function read_polylang() {
	global $wpdb;
	$saved = get_option( 'polylang' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WordPress does not know these taxonomies when the other plugin is off.
	$rows  = (array) $wpdb->get_results( "SELECT t.term_id, t.name, t.slug, t.term_group, x.taxonomy, x.term_taxonomy_id, x.description FROM {$wpdb->term_taxonomy} x JOIN {$wpdb->terms} t ON t.term_id = x.term_id WHERE x.taxonomy IN ('language', 'term_language') ORDER BY t.term_group, t.term_id", ARRAY_A );
	$terms = array();
	foreach ( $rows as $row ) {
		if ( 'term_language' === $row['taxonomy'] ) {
			$terms[ preg_replace( '~^pll_~', '', $row['slug'] ) ] = (int) $row['term_taxonomy_id'];
		}
	}
	$languages = array();
	foreach ( $rows as $row ) {
		if ( 'language' !== $row['taxonomy'] ) {
			continue;
		}
		$about = foreign_list( $row['description'] );

		$languages[ (string) $row['slug'] ] = array(
			'folder' => (string) $row['slug'],
			'hidden' => isset( $about['active'] ) && ! $about['active'],
			'term'   => (int) $row['term_id'],
			'posts'  => (int) $row['term_taxonomy_id'],
			'terms'  => isset( $terms[ $row['slug'] ] ) ? $terms[ $row['slug'] ] : 0,
		) + describe_foreign(
			empty( $about['locale'] ) ? (string) $row['slug'] : (string) $about['locale'],
			array(
				'name' => $row['name'],
				'rtl'  => ! empty( $about['rtl'] ),
			)
		);
	}
	if ( ! isset( $languages[ $saved['default_lang'] ] ) ) {
		return null;
	}
	$kinds = array( 'content', 'folders', 'domains', 'domains' );
	$kind  = isset( $saved['force_lang'] ) ? (int) $saved['force_lang'] : 1;
	$hosts = array();
	$home  = (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_HOST );
	foreach ( array_keys( $languages ) as $code ) {
		if ( 2 === $kind && $code !== $saved['default_lang'] ) {
			$hosts[ $code ] = $code . '.' . preg_replace( '~^www\.~', '', $home );
		} elseif ( 3 === $kind && ! empty( $saved['domains'][ $code ] ) ) {
			$hosts[ $code ] = strtolower( trim( preg_replace( '~^https?://~i', '', (string) $saved['domains'][ $code ] ), '/' ) );
		}
	}
	return array(
		'main'        => (string) $saved['default_lang'],
		'languages'   => $languages,
		'address'     => '' === (string) get_option( 'permalink_structure' ) ? 'parameter' : ( isset( $kinds[ $kind ] ) ? $kinds[ $kind ] : 'folders' ),
		'main_folder' => 1 === $kind && empty( $saved['hide_default'] ),
		'word'        => empty( $saved['rewrite'] ),
		'hosts'       => $hosts,
		'types'       => array_values( array_unique( array_merge( array( 'post', 'page' ), array_map( 'strval', isset( $saved['post_types'] ) ? (array) $saved['post_types'] : array() ) ) ) ),
		'taxonomies'  => array_values( array_unique( array_merge( array( 'category', 'post_tag' ), array_map( 'strval', isset( $saved['taxonomies'] ) ? (array) $saved['taxonomies'] : array() ) ) ) ),
		'shown'       => array(),
		'bases'       => array(),
	);
}

/**
 * How many things there are in each language.
 *
 * @param array $source See foreign_source().
 * @return array{post:array,term:array} Type or taxonomy => their code => how many. Posts in the Trash do not count.
 */
function foreign_counts( array $source ) {
	global $wpdb;
	$count = array(
		'post' => array(),
		'term' => array(),
	);
	// phpcs:disable WordPress.DB -- Read once, for the trial. The lists are made of integers.
	if ( 'wpml' === $source['name'] ) {
		$table = $wpdb->prefix . 'icl_translations';
		$rows  = array_merge(
			(array) $wpdb->get_results( "SELECT 'post' AS kind, p.post_type AS name, t.language_code AS code, COUNT(*) AS number FROM $table t JOIN {$wpdb->posts} p ON p.ID = t.element_id WHERE t.element_type LIKE 'post\\_%' AND p.post_status NOT IN ('auto-draft', 'inherit', 'trash') GROUP BY p.post_type, t.language_code", ARRAY_A ),
			(array) $wpdb->get_results( "SELECT 'term' AS kind, x.taxonomy AS name, t.language_code AS code, COUNT(*) AS number FROM $table t JOIN {$wpdb->term_taxonomy} x ON x.term_taxonomy_id = t.element_id WHERE t.element_type LIKE 'tax\\_%' GROUP BY x.taxonomy, t.language_code", ARRAY_A )
		);
	} else {
		$posts = implode( ',', array_merge( array( 0 ), array_column( $source['languages'], 'posts' ) ) );
		$terms = implode( ',', array_merge( array( 0 ), array_column( $source['languages'], 'terms' ) ) );
		$codes = array();
		foreach ( $source['languages'] as $code => $language ) {
			$codes[ 'post' . $language['posts'] ] = $code;
			$codes[ 'term' . $language['terms'] ] = $code;
		}
		$rows = array_merge(
			(array) $wpdb->get_results( "SELECT 'post' AS kind, p.post_type AS name, r.term_taxonomy_id AS code, COUNT(*) AS number FROM {$wpdb->term_relationships} r JOIN {$wpdb->posts} p ON p.ID = r.object_id WHERE r.term_taxonomy_id IN ($posts) AND p.post_status NOT IN ('auto-draft', 'inherit', 'trash') GROUP BY p.post_type, r.term_taxonomy_id", ARRAY_A ),
			(array) $wpdb->get_results( "SELECT 'term' AS kind, x.taxonomy AS name, r.term_taxonomy_id AS code, COUNT(*) AS number FROM {$wpdb->term_relationships} r JOIN {$wpdb->term_taxonomy} x ON x.term_id = r.object_id WHERE r.term_taxonomy_id IN ($terms) AND x.taxonomy NOT IN ('language', 'term_language', 'post_translations', 'term_translations') GROUP BY x.taxonomy, r.term_taxonomy_id", ARRAY_A )
		);
		foreach ( $rows as $number => $row ) {
			$rows[ $number ]['code'] = $codes[ $row['kind'] . $row['code'] ];
		}
	}
	// phpcs:enable
	foreach ( $rows as $row ) {
		if ( isset( $source['languages'][ $row['code'] ] ) && 'nav_menu_item' !== $row['name'] ) {
			$count[ $row['kind'] ][ $row['name'] ][ $row['code'] ] = (int) $row['number'];
		}
	}
	return $count;
}

/**
 * Some groups of posts or terms that are the same thing in different languages. Those in one language only are groups too.
 *
 * @param array    $source See foreign_source().
 * @param string   $kind   post or term.
 * @param string[] $names  Types or taxonomies to look at.
 * @param int      $after  Where the last time ended.
 * @param int      $limit  How many to look at.
 * @return array{0:array[],1:int} Groups, each with items (our code => ID) and from (our code of the one the others were translated from, or empty), and where to go on, 0 at the end.
 */
function foreign_groups( array $source, $kind, array $names, $after, $limit ) {
	if ( ! $names ) {
		return array( array(), 0 );
	}
	return 'wpml' === $source['name'] ? groups_of_wpml( $source, $kind, $names, $after, $limit ) : groups_of_polylang( $source, $kind, $names, $after, $limit );
}

/**
 * The same, for WPML.
 *
 * @param array    $source See foreign_source().
 * @param string   $kind   post or term.
 * @param string[] $names  Types or taxonomies.
 * @param int      $after  Where the last time ended.
 * @param int      $limit  How many.
 * @return array See foreign_groups().
 */
function groups_of_wpml( array $source, $kind, array $names, $after, $limit ) {
	global $wpdb;
	$table  = $wpdb->prefix . 'icl_translations';
	$prefix = 'term' === $kind ? 'tax_' : 'post_';
	$types  = array();
	foreach ( $names as $name ) {
		$types[] = $prefix . $name;
	}
	$in = implode( ',', array_fill( 0, count( $types ), '%s' ) );
	// phpcs:disable WordPress.DB -- Table of the other plugin, read in small pieces.
	$trids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT trid FROM $table WHERE trid > %d AND element_id IS NOT NULL AND element_type IN ($in) ORDER BY trid LIMIT %d", array_merge( array( $after ), $types, array( $limit ) ) ) ) );
	if ( ! $trids ) {
		return array( array(), 0 );
	}
	$list = implode( ',', $trids );
	$rows = (array) $wpdb->get_results(
		'term' === $kind
			? "SELECT t.trid, x.term_id AS id, CONCAT('tax_', x.taxonomy) AS type, t.element_type, t.language_code, t.source_language_code FROM $table t JOIN {$wpdb->term_taxonomy} x ON x.term_taxonomy_id = t.element_id WHERE t.trid IN ($list) ORDER BY t.translation_id"
			: "SELECT t.trid, p.ID AS id, CONCAT('post_', p.post_type) AS type, t.element_type, t.language_code, t.source_language_code FROM $table t JOIN {$wpdb->posts} p ON p.ID = t.element_id WHERE t.trid IN ($list) AND p.post_status NOT IN ('auto-draft', 'inherit') ORDER BY t.translation_id"
	);
	// phpcs:enable
	$groups = array();
	foreach ( $rows as $row ) {
		$code = isset( $source['languages'][ $row->language_code ] ) ? $source['languages'][ $row->language_code ]['code'] : '';
		// Posts and terms can have the same number: the type says which of the two it is.
		if ( '' === $code || $row->type !== $row->element_type || isset( $groups[ $row->trid ]['items'][ $code ] ) ) {
			continue;
		}
		$groups[ $row->trid ]                  = isset( $groups[ $row->trid ] ) ? $groups[ $row->trid ] : array(
			'items' => array(),
			'from'  => '',
		);
		$groups[ $row->trid ]['items'][ $code ] = (int) $row->id;
		if ( ! $row->source_language_code ) {
			$groups[ $row->trid ]['from'] = $code;
		}
	}
	return array( array_values( $groups ), count( $trids ) < $limit ? 0 : end( $trids ) );
}

/**
 * The same, for Polylang.
 *
 * @param array    $source See foreign_source().
 * @param string   $kind   post or term.
 * @param string[] $names  Types or taxonomies.
 * @param int      $after  Where the last time ended.
 * @param int      $limit  How many.
 * @return array See foreign_groups().
 */
function groups_of_polylang( array $source, $kind, array $names, $after, $limit ) {
	global $wpdb;
	$field = 'term' === $kind ? 'terms' : 'posts';
	$codes = array();
	foreach ( $source['languages'] as $language ) {
		if ( $language[ $field ] && '' !== $language['code'] ) {
			$codes[ $language[ $field ] ] = $language['code'];
		}
	}
	if ( ! $codes ) {
		return array( array(), 0 );
	}
	$join = 'term' === $kind ? "JOIN {$wpdb->term_taxonomy} o ON o.term_id = r.object_id AND o.taxonomy" : "JOIN {$wpdb->posts} o ON o.ID = r.object_id AND o.post_status NOT IN ('auto-draft', 'inherit') AND o.post_type";
	$in   = implode( ',', array_fill( 0, count( $names ), '%s' ) );
	$list = implode( ',', array_keys( $codes ) );
	// phpcs:disable WordPress.DB -- Read in small pieces. The lists are made of integers.
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT DISTINCT r.object_id, r.term_taxonomy_id FROM {$wpdb->term_relationships} r $join IN ($in) WHERE r.term_taxonomy_id IN ($list) AND r.object_id > %d ORDER BY r.object_id LIMIT %d", array_merge( $names, array( $after, $limit ) ) ) );
	if ( ! $rows ) {
		return array( array(), 0 );
	}
	$ids    = array_map( 'intval', wp_list_pluck( $rows, 'object_id' ) );
	$linked = array();
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT r.object_id, x.description FROM {$wpdb->term_relationships} r JOIN {$wpdb->term_taxonomy} x ON x.term_taxonomy_id = r.term_taxonomy_id WHERE x.taxonomy = %s AND r.object_id IN (" . implode( ',', $ids ) . ')', 'term' === $kind ? 'term_translations' : 'post_translations' ) ) as $row ) {
		$linked[ (int) $row->object_id ] = array_filter( array_map( 'absint', foreign_list( $row->description ) ) );
	}
	$all  = array_unique( array_merge( $ids, $linked ? array_merge( ...array_map( 'array_values', array_values( $linked ) ) ) : array() ) );
	$real = array();
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT DISTINCT r.object_id, r.term_taxonomy_id FROM {$wpdb->term_relationships} r $join IN ($in) WHERE r.term_taxonomy_id IN ($list) AND r.object_id IN (" . implode( ',', $all ) . ')', $names ) ) as $row ) {
		$real[ (int) $row->object_id ] = $codes[ (int) $row->term_taxonomy_id ];
	}
	// phpcs:enable
	$groups = array();
	foreach ( $ids as $id ) {
		$items = array( $real[ $id ] => $id );
		foreach ( isset( $linked[ $id ] ) ? $linked[ $id ] : array() as $other ) {
			if ( isset( $real[ $other ] ) && ! isset( $items[ $real[ $other ] ] ) ) {
				$items[ $real[ $other ] ] = $other;
			}
		}
		if ( min( $items ) === $id ) { // The others of the group come again later in the list.
			$groups[] = array(
				'items' => $items,
				'from'  => '',
			);
		}
	}
	return array( $groups, count( $rows ) < $limit ? 0 : end( $ids ) );
}

/**
 * Some translations of texts that are not pages: words of the theme and of plugins, name of the site, widgets.
 *
 * Where the main language has a translation of its own of a text, that is what visitors read there: it is the original.
 *
 * @param array $source See foreign_source().
 * @param int   $after  Where the last time ended.
 * @param int   $limit  How many.
 * @return array{0:array[],1:int} Texts, each with code (ours), original, translation, context, name and page (whether it is a sentence of a page made with a builder), and where to go on, 0 at the end.
 */
function foreign_texts( array $source, $after, $limit ) {
	global $wpdb;
	$texts = array();
	if ( 'polylang' === $source['name'] ) {
		$codes = array_map( 'strval', array_keys( $source['languages'] ) );
		if ( ! isset( $codes[ $after ] ) ) {
			return array( array(), 0 );
		}
		$code = $codes[ $after ];
		$main = texts_of_polylang( $source, $source['main'] );
		foreach ( $code === $source['main'] ? array() : texts_of_polylang( $source, $code ) as $original => $translation ) {
			$texts[] = array(
				'code'        => $source['languages'][ $code ]['code'],
				'original'    => isset( $main[ $original ] ) ? $main[ $original ] : (string) $original,
				'translation' => $translation,
				'context'     => '',
				'name'        => '',
				'page'        => false,
			);
		}
		return array( $texts, isset( $codes[ $after + 1 ] ) ? $after + 1 : 0 );
	}
	$icl = $wpdb->prefix . 'icl_';
	if ( ! has_table( $icl . 'strings' ) || ! has_table( $icl . 'string_translations' ) ) {
		return array( array(), 0 );
	}
	// phpcs:disable WordPress.DB -- Tables of the other plugin, read in small pieces. An older version can have less columns, so we ask for all of them.
	$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT s.*, t.id AS row_id, t.language AS row_language, t.value AS row_value, m.value AS main_value FROM {$icl}string_translations t JOIN {$icl}strings s ON s.id = t.string_id LEFT JOIN {$icl}string_translations m ON m.string_id = s.id AND m.language = %s AND m.status = 10 WHERE t.id > %d AND t.status = 10 AND t.value <> '' ORDER BY t.id LIMIT %d", $source['main'], $after, $limit ), ARRAY_A );
	$pages = has_table( $icl . 'string_packages' ) && $rows ? array_column( (array) $wpdb->get_results( "SELECT * FROM {$icl}string_packages", ARRAY_A ), 'post_id', 'ID' ) : array();
	// phpcs:enable
	foreach ( $rows as $row ) {
		if ( $row['row_language'] === $source['main'] || ! isset( $source['languages'][ $row['row_language'] ] ) || preg_match( '~^URL (?:slug: |.* tax slug$)~i', $row['name'] ) || preg_match( '~^acf-(?:field-group|post-type-labels|taxonomy-labels|options-page-labels)~', $row['context'] ) ) {
			continue;
		}
		$package = isset( $row['string_package_id'] ) ? (int) $row['string_package_id'] : 0;
		$texts[] = array(
			'code'        => $source['languages'][ $row['row_language'] ]['code'],
			'original'    => '' === (string) $row['main_value'] ? (string) $row['value'] : (string) $row['main_value'],
			'translation' => (string) $row['row_value'],
			'context'     => (string) $row['context'],
			'name'        => (string) $row['name'],
			'page'        => ! empty( $pages[ $package ] ),
		);
	}
	return array( $texts, count( $rows ) < $limit ? 0 : (int) end( $rows )['row_id'] );
}

/**
 * Texts Polylang keeps with a language.
 *
 * @param array  $source See foreign_source().
 * @param string $code   Their code.
 * @return string[] Original => translation, only the translated ones.
 */
function texts_of_polylang( array $source, $code ) {
	global $wpdb;
	$term = $source['languages'][ $code ]['term'];
	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Read once for each language.
	$kept = $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->termmeta} WHERE term_id = %d AND meta_key = '_pll_strings_translations' LIMIT 1", $term ) );
	if ( null === $kept ) { // Before its version 3.4 they were in a hidden post.
		$kept = $wpdb->get_var( $wpdb->prepare( "SELECT m.meta_value FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.post_type = 'polylang_mo' AND p.post_title = %s AND m.meta_key = '_pll_strings_translations' LIMIT 1", 'polylang_mo_' . $term ) );
	}
	// phpcs:enable
	$texts = array();
	foreach ( foreign_list( $kept ) as $pair ) {
		if ( is_array( $pair ) && isset( $pair[0], $pair[1] ) && is_string( $pair[0] ) && is_string( $pair[1] ) && '' !== $pair[1] && $pair[0] !== $pair[1] ) {
			$texts[ $pair[0] ] = $pair[1];
		}
	}
	return $texts;
}

/**
 * How many translated texts there are, to say it before.
 *
 * @param array $source See foreign_source().
 * @return int
 */
function count_foreign_texts( array $source ) {
	global $wpdb;
	if ( 'polylang' === $source['name'] ) {
		$count = 0;
		foreach ( array_keys( $source['languages'] ) as $code ) {
			$count += (string) $code === $source['main'] ? 0 : count( texts_of_polylang( $source, (string) $code ) );
		}
		return $count;
	}
	$table = $wpdb->prefix . 'icl_string_translations';
	return has_table( $table ) ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE status = 10 AND value <> '' AND language <> %s", $source['main'] ) ) : 0; // phpcs:ignore WordPress.DB -- Table of the other plugin.
}

/**
 * The menus that are the same menu in different languages.
 *
 * @param array $source See foreign_source().
 * @return array[] Our code => ID of the menu.
 */
function foreign_menus( array $source ) {
	global $wpdb;
	$groups = array();
	if ( 'polylang' === $source['name'] ) {
		$saved = get_option( 'polylang' );
		$theme = (string) get_option( 'stylesheet' );
		foreach ( isset( $saved['nav_menus'][ $theme ] ) ? (array) $saved['nav_menus'][ $theme ] : array() as $location => $menus ) {
			foreach ( (array) $menus as $code => $menu ) {
				if ( isset( $source['languages'][ $code ] ) && $menu ) {
					$groups[ $location ][ $source['languages'][ $code ]['code'] ] = (int) $menu;
				}
			}
		}
		return array_values( array_unique( $groups, SORT_REGULAR ) );
	}
	$table = $wpdb->prefix . 'icl_translations';
	// phpcs:ignore WordPress.DB -- Table of the other plugin.
	foreach ( (array) $wpdb->get_results( "SELECT t.trid, t.language_code, x.term_id FROM $table t JOIN {$wpdb->term_taxonomy} x ON x.term_taxonomy_id = t.element_id WHERE t.element_type = 'tax_nav_menu' AND x.taxonomy = 'nav_menu'" ) as $row ) {
		if ( isset( $source['languages'][ $row->language_code ] ) ) {
			$groups[ $row->trid ][ $source['languages'][ $row->language_code ]['code'] ] = (int) $row->term_id;
		}
	}
	return array_values( $groups );
}

/**
 * Which item of a menu is which in the menu of another language, when the other plugin says it.
 *
 * @param array $source See foreign_source().
 * @param int[] $ids    IDs of the items in the main language.
 * @return int[] ID of an item in any language => ID in the main language.
 */
function foreign_items( array $source, array $ids ) {
	global $wpdb;
	if ( 'wpml' !== $source['name'] || ! $ids ) {
		return array();
	}
	$table = $wpdb->prefix . 'icl_translations';
	$in    = implode( ',', array_map( 'intval', $ids ) );
	// phpcs:ignore WordPress.DB -- Table of the other plugin. The list is made of integers.
	return array_map( 'intval', array_column( (array) $wpdb->get_results( "SELECT a.element_id AS main, b.element_id AS own FROM $table a JOIN $table b ON b.trid = a.trid AND b.element_id <> a.element_id WHERE a.element_type = 'post_nav_menu_item' AND b.element_type = 'post_nav_menu_item' AND a.element_id IN ($in)", ARRAY_A ), 'main', 'own' ) );
}

/**
 * The texts of a page as they were in the editor of WPML: both languages, piece by piece. They tell which sentence is
 * which also when the two pages do not have the same layout.
 *
 * @param array    $source See foreign_source().
 * @param \WP_Post $post   Translation.
 * @return array[] Pairs of texts.
 */
function foreign_job_texts( array $source, $post ) {
	global $wpdb;
	$icl = $wpdb->prefix . 'icl_';
	if ( 'wpml' !== $source['name'] || ! has_table( $icl . 'translate_job' ) || ! has_table( $icl . 'translate' ) || ! has_table( $icl . 'translation_status' ) ) {
		return array();
	}
	// phpcs:disable WordPress.DB -- Tables of the other plugin.
	$job  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT j.job_id FROM {$icl}translate_job j JOIN {$icl}translation_status s ON s.rid = j.rid JOIN {$icl}translations t ON t.translation_id = s.translation_id WHERE t.element_id = %d AND t.element_type = %s AND j.translated = 1 ORDER BY j.job_id DESC LIMIT 1", $post->ID, 'post_' . $post->post_type ) );
	$rows = $job ? (array) $wpdb->get_results( $wpdb->prepare( "SELECT field_format, field_data, field_data_translated FROM {$icl}translate WHERE job_id = %d AND field_translate = 1 AND field_format = 'base64' LIMIT 2000", $job ) ) : array();
	// phpcs:enable
	$read  = static function ( $text ) {
		$text = base64_decode( (string) $text, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- The other plugin keeps them like this.
		$open = false !== $text && '' !== $text && function_exists( 'gzuncompress' ) ? @gzuncompress( $text, 5000000 ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors -- Only some of them are compressed.
		return wp_check_invalid_utf8( (string) ( false === $open ? $text : $open ) );
	};
	$pairs = array();
	foreach ( $rows as $row ) {
		$pair = array( $read( $row->field_data ), $read( $row->field_data_translated ) );
		if ( '' !== trim( $pair[0] ) && '' !== trim( $pair[1] ) ) {
			$pairs[] = $pair;
		}
	}
	return $pairs;
}

/**
 * How visitors changed language with the other plugin, in our words.
 *
 * @param array $source See foreign_source().
 * @return array place, look and flags, as in our settings.
 */
function foreign_switcher( array $source ) {
	global $wpdb;
	$found = array(
		'place' => 'menu', // A switcher written in the theme goes away with the other plugin: better one than none.
		'look'  => 'names',
		'flags' => 0,
	);
	if ( 'polylang' === $source['name'] ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Asked once.
		$kept  = $wpdb->get_var( "SELECT m.meta_value FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_status = 'publish' WHERE m.meta_key = '_pll_menu_item' LIMIT 1" );
		$about = foreign_list( $kept );
		// The item somebody put in the menu stays in its place: see import_menus().
		return $about ? array(
			'place' => 'none',
			'look'  => ! empty( $about['dropdown'] ) ? 'drop' : 'names',
			'flags' => empty( $about['show_flags'] ) ? 0 : 1,
		) : $found;
	}
	// The other plugin keeps objects here. As lists they are enough, and they work also when it is off.
	$saved = $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'wpml_language_switcher'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$saved = foreign_list( $saved );
	foreach ( array(
		'menus'    => 'menu',
		'sidebars' => 'corner',
		'statics'  => 'corner',
	) as $group => $place ) {
		foreach ( isset( $saved[ $group ] ) ? (array) $saved[ $group ] : array() as $name => $slot ) {
			$about = array();
			foreach ( (array) $slot as $key => $value ) {
				$about = is_array( $value ) && preg_match( '~\bproperties$~', (string) $key ) ? $value : $about;
			}
			if ( ! $about || ( 'statics' === $group && ( 'footer' !== $name || empty( $about['show'] ) ) ) ) {
				continue;
			}
			return array(
				'place' => $place,
				'look'  => false !== strpos( isset( $about['template'] ) ? (string) $about['template'] : '', 'dropdown' ) || ! empty( $about['is_hierarchical'] ) ? 'drop' : 'names',
				'flags' => empty( $about['display_flags'] ) ? 0 : 1,
			);
		}
	}
	return $found;
}

/**
 * The address a page had with the other plugin, worked out from its settings. For when it is off and can't be asked.
 *
 * @param array  $source See foreign_source().
 * @param string $plain  Address with no language in it.
 * @param string $code   Their code.
 * @param string $name   Type or taxonomy.
 * @param string $word   Word of that type in the address, or empty.
 * @param string $home   Home of the site, without the last slash.
 * @return string
 */
function foreign_address( array $source, $plain, $code, $name, $word, $home ) {
	$rest = 0 === strpos( $plain, $home ) ? (string) substr( $plain, strlen( $home ) ) : '';
	if ( '' === $rest && $plain !== $home ) {
		return $plain;
	}
	if ( '' !== $word && ! empty( $source['bases'][ $name ][ $code ] ) ) {
		$rest = preg_replace( '~^/' . preg_quote( trim( $word, '/' ), '~' ) . '(?=/|$)~', '/' . addcslashes( $source['bases'][ $name ][ $code ], '\\$' ), $rest );
	}
	$main = $code === $source['main'];
	if ( 'domains' === $source['address'] && ! empty( $source['hosts'][ $code ] ) && ! $main ) {
		return preg_replace( '~^(https?://)[^/]+~', '$1' . $source['hosts'][ $code ], $home ) . $rest;
	}
	if ( 'folders' === $source['address'] && ( ! $main || $source['main_folder'] ) ) {
		return $home . ( $source['word'] ? '/language' : '' ) . '/' . $source['languages'][ $code ]['folder'] . ( '' === $rest ? '/' : $rest );
	}
	return 'parameter' === $source['address'] && ! $main ? add_query_arg( 'lang', $code, $plain ) : $plain;
}

/**
 * Does something as if the other plugin was off: its filters on addresses and terms step aside for a moment.
 *
 * @param callable $do What to do.
 * @return mixed
 */
function without_rival( $do ) {
	global $wp_filter;
	static $clean = null;
	if ( '' === rival() ) {
		return $do();
	}
	$hooks = array( 'post_link', 'pre_post_link', 'page_link', '_get_page_link', 'post_type_link', 'term_link', 'pre_term_link', 'category_link', 'tag_link', 'post_type_archive_link', 'home_url', 'site_url', 'option_home', 'pre_option_home', 'option_siteurl', 'pre_option_siteurl', 'option_page_on_front', 'pre_option_page_on_front', 'option_page_for_posts', 'pre_option_page_for_posts', 'option_permalink_structure', 'get_term', 'get_the_terms', 'get_object_terms', 'wp_get_object_terms', 'wp_get_object_terms_args', 'get_terms', 'get_terms_args', 'terms_clauses', 'get_page_uri', 'option_category_base', 'option_tag_base' );
	if ( null === $clean ) {
		$clean = array();
		foreach ( array_intersect_key( $wp_filter, array_flip( $hooks ) ) as $name => $hook ) {
			$copy = clone $hook;
			foreach ( $copy->callbacks as $priority => $list ) {
				$copy->callbacks[ $priority ] = array_filter(
					$list,
					static function ( $one ) {
						return ! is_foreign_callback( $one['function'] );
					}
				);
			}
			$clean[ $name ] = $copy;
		}
	}
	$kept = array_intersect_key( $wp_filter, $clean );
	foreach ( $clean as $name => $hook ) {
		$wp_filter[ $name ] = $hook; // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- Put back below, whatever happens.
	}
	try {
		return $do();
	} finally {
		foreach ( $kept as $name => $hook ) {
			$wp_filter[ $name ] = $hook; // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- As it was.
		}
	}
}

/**
 * Whether a function comes from a file of the other plugin.
 *
 * @param mixed $callback Function of a filter.
 * @return bool
 */
function is_foreign_callback( $callback ) {
	try {
		if ( is_array( $callback ) && isset( $callback[0], $callback[1] ) ) {
			$about = new \ReflectionClass( $callback[0] );
		} elseif ( is_object( $callback ) && ! $callback instanceof \Closure ) {
			$about = new \ReflectionClass( $callback );
		} else {
			$about = is_string( $callback ) && strpos( $callback, '::' ) ? new \ReflectionClass( strtok( $callback, ':' ) ) : new \ReflectionFunction( $callback );
		}
		return (bool) preg_match( '~/(?:polylang[\w-]*|sitepress-multilingual-cms|wpml-[\w-]+|acfml|woocommerce-multilingual)/~', str_replace( '\\', '/', (string) $about->getFileName() ) );
	} catch ( \ReflectionException $error ) {
		return false;
	}
}

/**
 * Where the theme, and the code of the site, call the other plugin.
 *
 * @param array $source See foreign_source().
 * @return array[] file, line, word, and stops: whether the site would stop there once the other plugin is off.
 */
function foreign_calls( array $source ) {
	$words = 'wpml' === $source['name'] ? '\$sitepress\b|\b(?:icl_\w+|wpml_\w+|ICL_[A-Z_]+|SitePress)\b' : '\b(?:pll_\w+|PLL|Polylang)\b';
	$found = array();
	$seen  = 0;
	// What answers in place of the other plugin does not stop anything: see compat.php.
	$known = function_exists( __NAMESPACE__ . '\\compat_names' ) ? array_map( 'strval', (array) compat_names() ) : array();
	foreach ( array_unique( array_filter( array( get_stylesheet_directory(), get_template_directory(), WPMU_PLUGIN_DIR ), 'is_dir' ) ) as $folder ) {
		$files = new \RecursiveIteratorIterator(
			new \RecursiveCallbackFilterIterator(
				new \RecursiveDirectoryIterator( $folder, \FilesystemIterator::SKIP_DOTS ),
				static function ( $file ) {
					return $file->isDir() ? ! in_array( $file->getFilename(), array( 'node_modules', 'vendor', '.git' ), true ) : ( preg_match( '~\.(?:php|twig)$~i', $file->getFilename() ) && $file->getSize() < 500000 );
				}
			),
			\RecursiveIteratorIterator::LEAVES_ONLY,
			\RecursiveIteratorIterator::CATCH_GET_CHILD
		);
		foreach ( $files as $file ) {
			if ( ++$seen > 5000 || count( $found ) >= 200 ) {
				return $found;
			}
			$code = is_readable( $file->getPathname() ) ? (string) file_get_contents( $file->getPathname() ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions -- A file of this site.
			if ( ! preg_match( '~' . $words . '~', $code ) ) {
				continue;
			}
			foreach ( explode( "\n", $code ) as $number => $line ) {
				if ( preg_match( '~^\s*(?://|\*|/\*|#)~', $line ) || ! preg_match_all( '~([\'"]?)(' . $words . ')~', $line, $matches, PREG_SET_ORDER ) ) {
					continue;
				}
				foreach ( $matches as $match ) {
					$word    = $match[2];
					$quoted  = '' !== $match[1]; // The name of a filter or of a check: it does nothing when nobody answers.
					$checked = preg_match( '~(?:function_exists|defined|class_exists|isset|empty)\s*\(\s*[\'"\\\\]*' . preg_quote( $word, '~' ) . '~', $code );
					$found[] = array(
						'file'  => ltrim( str_replace( wp_normalize_path( WP_CONTENT_DIR ), '', wp_normalize_path( $file->getPathname() ) ), '/' ),
						'line'  => $number + 1,
						'word'  => $word,
						'stops' => ! $quoted && ! $checked && ! in_array( $word, $known, true ) && 0 === substr_compare( $file->getFilename(), '.php', -4, 4, true ),
					);
				}
			}
		}
	}
	return $found;
}
