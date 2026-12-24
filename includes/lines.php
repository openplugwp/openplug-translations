<?php
/**
 * The texts that are not pages, all told in one way: each is a line, with a state and one or more fields. The screen, the
 * panel on the site and an AI read them with text_lines() and write them with save_lines().
 *
 * Each field has a key, which says where the text is:
 * texts:site: and texts:menu: (name of the site, menus), texts:page: (words found on the pages), texts:code: (words of the
 * code; #0, #1 are the forms of a plural), texts:own: (told by name), terms: (categories), base: (words of addresses),
 * media:, suite: (of other plugins) and options:.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * How many lines are on a page.
 */
const LINES = 50;

/**
 * Parts in which the texts are divided.
 *
 * @return array[] Name => title and what it is.
 */
function text_parts() {
	$parts = array(
		'site'    => array( __( 'Site and menus', 'openplug-translations' ), __( 'What is on every page: name of the site, menus, words in the addresses, texts of other plugins. Empty: visitors read the original.', 'openplug-translations' ) ),
		'terms'   => array( __( 'Categories and tags', 'openplug-translations' ), __( 'Without a translation they don’t appear on the translated pages.', 'openplug-translations' ) ),
		'strings' => array( __( 'Theme and plugins', 'openplug-translations' ), __( 'Words such as “Read more”. Many are already translated by the theme and the plugins, or are never seen: translate only those you don’t like to see.', 'openplug-translations' ) ),
		'media'   => array( __( 'Pictures and files', 'openplug-translations' ), __( 'The Media Library stays one. Its texts are shown in the language of the visit, and a picture with words in it can have another in its place.', 'openplug-translations' ) ),
	);
	if ( function_exists( __NAMESPACE__ . '\\option_texts' ) && function_exists( __NAMESPACE__ . '\\save_option_texts' ) ) {
		$parts['options'] = array( __( 'Options', 'openplug-translations' ), __( 'Texts of the pages of options, such as the footer of the theme. Empty: visitors read the original.', 'openplug-translations' ) );
	}
	return $parts;
}

/**
 * States that a filter shows.
 *
 * @param string $show all, todo, missing, unread, changed or ready.
 * @return string[] Empty: all of them.
 */
function states_shown( $show ) {
	$sets = array(
		'todo'    => array( 'missing', 'changed', 'unread' ),
		'missing' => array( 'missing' ),
		'unread'  => array( 'unread' ),
		'changed' => array( 'changed' ),
		'ready'   => array( 'ready', 'filed' ),
	);
	return isset( $sets[ $show ] ) ? $sets[ $show ] : array();
}

/**
 * Lines of a part.
 *
 * @param string $part One of text_parts().
 * @param string $code Language.
 * @param array  $args show (as states_shown(); for pictures also noalt), search, group, offset, limit.
 * @return array lines: key, where, group, label, hint, state, said (words for the state, when they are not the usual ones), link, fields (key, label, original, value, was, main, quiet, holder, offer); counts, by state; total; found; groups, for the filter: name => title.
 */
function text_lines( $part, $code, array $args = array() ) {
	$args += array(
		'show'   => 'all',
		'search' => '',
		'group'  => '',
		'offset' => 0,
		'limit'  => LINES,
	);
	$lists = array(
		'site'    => 'site_lines',
		'terms'   => 'term_lines',
		'strings' => 'string_lines',
		'media'   => 'media_lines',
		'options' => 'option_lines',
	);
	$empty = array(
		'lines'  => array(),
		'counts' => array(),
		'total'  => 0,
		'found'  => 0,
		'groups' => array(),
	);
	if ( ! isset( text_parts()[ $part ] ) || ! has_strings() ) {
		return $empty;
	}
	$list          = call_user_func( __NAMESPACE__ . '\\' . $lists[ $part ], $code, $args ) + $empty;
	$list['lines'] = add_offers( $list['lines'], $code );
	if ( 'media' === $part ) {
		$list['groups'] = array(
			'image' => __( 'Pictures', 'openplug-translations' ),
			'other' => __( 'Files', 'openplug-translations' ),
		);
	}
	return $list;
}

/**
 * Puts next to the empty fields the translation that the same text has in a page.
 *
 * @param array[] $lines Lines.
 * @param string  $code  Language.
 * @return array[]
 */
function add_offers( array $lines, $code ) {
	$prints = array();
	foreach ( $lines as $line ) {
		foreach ( $line['fields'] as $field ) {
			if ( '' === $field['value'] && '' !== $field['original'] ) {
				$prints[ $field['key'] ] = fingerprint( Reader::escape( $field['original'] ) );
			}
		}
	}
	$known = recall( $prints, $code );
	foreach ( $known ? $lines : array() as $number => $line ) {
		foreach ( $line['fields'] as $place => $field ) {
			$offer = isset( $prints[ $field['key'] ], $known[ $prints[ $field['key'] ] ] ) ? $known[ $prints[ $field['key'] ] ] : '';
			if ( '' !== $offer && ! preg_match( '~</?\d+/?>~', $offer ) ) {
				$lines[ $number ]['fields'][ $place ]['offer'] = to_field( $offer );
			}
		}
	}
	return $lines;
}

/**
 * State of a line, from its fields.
 *
 * @param array[] $fields Fields.
 * @param bool    $unread Whether nobody has read it again.
 * @return string missing, unread, changed, ready, or none when there is nothing to do.
 */
function fields_state( array $fields, $unread = false ) {
	$state = 'none';
	foreach ( $fields as $field ) {
		if ( '' !== $field['value'] ) {
			$state = isset( $field['was'] ) && '' !== $field['was'] ? 'changed' : ( 'changed' === $state ? $state : 'ready' );
		} elseif ( '' !== trim( $field['original'] ) && empty( $field['quiet'] ) ) {
			return 'missing';
		}
	}
	return 'none' !== $state && $unread ? 'unread' : $state;
}

/**
 * Takes from a list what a filter asks, one page of it.
 *
 * @param array[] $lines Lines, all of them.
 * @param array   $args  As text_lines().
 * @return array As text_lines().
 */
function pick_lines( array $lines, array $args ) {
	$groups = array();
	$counts = array();
	$only   = states_shown( $args['show'] );
	$found  = array();
	foreach ( $lines as $line ) {
		$groups += array( $line['group'] => $line['where'] );
		if ( ( '' !== $args['group'] && $args['group'] !== $line['group'] ) || ! line_has( $line, $args['search'] ) ) {
			continue;
		}
		$counts[ $line['state'] ] = ( isset( $counts[ $line['state'] ] ) ? $counts[ $line['state'] ] : 0 ) + 1;
		if ( ! $only || in_array( $line['state'], $only, true ) ) {
			$found[] = $line;
		}
	}
	return array(
		'lines'  => $args['limit'] ? array_slice( $found, $args['offset'], $args['limit'] ) : array(),
		'counts' => $counts,
		'total'  => array_sum( $counts ),
		'found'  => count( $found ),
		'groups' => $groups,
	);
}

/**
 * Whether a line has some words, in the original, in the translation or in its name.
 *
 * @param array  $line   Line.
 * @param string $search Words.
 * @return bool
 */
function line_has( array $line, $search ) {
	if ( '' === $search ) {
		return true;
	}
	$text = $line['label'];
	foreach ( $line['fields'] as $field ) {
		$text .= "\n" . $field['original'] . "\n" . $field['value'];
	}
	return false !== mb_stripos( remove_accents( $text ), remove_accents( $search ) );
}

/**
 * Lines of the site: its name, menus, words of addresses, texts of other plugins.
 *
 * @param string $code Language.
 * @param array  $args As text_lines().
 * @return array As text_lines().
 */
function site_lines( $code, array $args ) {
	global $wpdb;
	$table = texts_table();
	$lines = array();
	$kept  = array();
	// phpcs:ignore WordPress.DB -- Our table, in the dashboard.
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT place, print, original, translation, made_by FROM $table WHERE language = %s AND place IN ('site', 'menu')", $code ) ) as $row ) {
		$kept[ $row->place . ':' . $row->print ] = $row;
	}
	foreach ( site_texts() as $text ) {
		$name   = $text['place'] . ':' . fingerprint( $text['original'] );
		$row    = isset( $kept[ $name ] ) ? $kept[ $name ] : null;
		$menu   = 'menu' === $text['place'];
		$fields = array(
			array(
				'key'      => 'texts:' . $name,
				'label'    => $text['label'],
				'original' => $text['original'],
				'value'    => $row ? wp_specialchars_decode( $row->translation, ENT_QUOTES ) : '',
				'was'      => $row && fingerprint( $row->original ) !== $row->print ? $row->original : '',
			),
		);
		$lines[] = array(
			'key'    => 'texts:' . $name,
			'group'  => $text['place'],
			'where'  => $menu ? __( 'Menus', 'openplug-translations' ) : __( 'On every page', 'openplug-translations' ),
			'label'  => $text['label'],
			'state'  => fields_state( $fields, $row && '' !== $row->made_by ),
			'link'   => $menu ? ( wp_is_block_theme() ? '' : admin_url( 'nav-menus.php' ) ) : admin_url( 'options-general.php' ),
			'fields' => $fields,
		);
	}
	$words = translated_bases( $code );
	foreach ( address_bases() as $name => $base ) {
		$own     = isset( $words[ $name ]['word'] ) ? $words[ $name ]['word'] : '';
		$fields  = array(
			array(
				'key'      => 'base:' . $name,
				'label'    => $base['label'],
				'original' => $base['word'],
				'value'    => $own,
				'was'      => '' !== $own && $words[ $name ]['from'] !== $base['word'] ? $words[ $name ]['from'] : '',
				'quiet'    => true,
			),
		);
		$lines[] = array(
			'key'    => 'base:' . $name,
			'group'  => 'address',
			'where'  => __( 'Words in the addresses', 'openplug-translations' ),
			'label'  => $base['label'],
			'hint'   => '/' . $code . '/' . $base['front'] . rawurldecode( '' === $own ? $base['word'] : $own ) . '/…',
			'state'  => fields_state( $fields ),
			'said'   => '' === $own ? __( 'As the original', 'openplug-translations' ) : '',
			'link'   => '',
			'fields' => $fields,
		);
	}
	foreach ( texts_of_others( $code ) as $slug => $plugin ) {
		foreach ( $plugin['texts'] as $id => $text ) {
			$text += array(
				'label'       => '',
				'text'        => '',
				'translation' => '',
				'standard'    => false,
			);
			if ( '' === trim( $text['text'] . $text['translation'] ) || ! preg_match( '~\pL~u', $text['text'] . $text['translation'] ) ) {
				continue;
			}
			$fields  = array(
				array(
					'key'      => 'suite:' . $slug . '|' . $id,
					'label'    => $text['label'],
					'original' => (string) $text['text'],
					'value'    => (string) $text['translation'],
					'quiet'    => ! empty( $text['standard'] ),
				),
			);
			$lines[] = array(
				'key'    => 'suite:' . $slug . '|' . $id,
				'group'  => 'suite-' . $slug,
				'where'  => isset( $plugin['name'] ) ? $plugin['name'] : $slug,
				'label'  => $text['label'],
				'state'  => fields_state( $fields ),
				'said'   => ! empty( $text['standard'] ) && '' === $text['translation'] ? __( 'Standard text', 'openplug-translations' ) : '',
				'link'   => isset( $plugin['url'] ) ? $plugin['url'] : '',
				'fields' => $fields,
			);
		}
	}
	return pick_lines( $lines, $args );
}

/**
 * Lines of the options, which another file knows.
 *
 * @param string $code Language.
 * @param array  $args As text_lines().
 * @return array As text_lines().
 */
function option_lines( $code, array $args ) {
	$lines = array();
	foreach ( (array) option_texts( $code ) as $name => $group ) {
		foreach ( isset( $group['lines'] ) ? $group['lines'] : array() as $line ) {
			$fields  = array( field_of( $line ) );
			$lines[] = array(
				'key'    => $fields[0]['key'],
				'group'  => (string) $name,
				'where'  => isset( $group['title'] ) ? $group['title'] : '',
				'label'  => $fields[0]['label'],
				'state'  => fields_state( $fields ),
				'link'   => isset( $group['link'] ) ? $group['link'] : '',
				'fields' => $fields,
			);
		}
	}
	return pick_lines( $lines, $args );
}

/**
 * A field from what another file gives: name such as options[phone], label, original, translation and, if it knows it, the
 * original at the time of the translation.
 *
 * @param array $line Line.
 * @return array
 */
function field_of( array $line ) {
	return array(
		'key'      => preg_match( '~^([^\[]+)\[(.*)\]$~s', $line[0], $match ) ? $match[1] . ':' . $match[2] : (string) $line[0],
		'label'    => (string) $line[1],
		'original' => (string) $line[2],
		'value'    => (string) $line[3],
		'was'      => isset( $line[4] ) ? (string) $line[4] : '',
	);
}

/**
 * Lines of categories, tags and the other terms, in the order of their tree.
 *
 * @param string $code Language.
 * @param array  $args As text_lines().
 * @return array As text_lines().
 */
function term_lines( $code, array $args ) {
	global $wpdb;
	$groups = array();
	foreach ( translatable_taxonomies() as $taxonomy ) {
		$about = get_taxonomy( $taxonomy );
		if ( $about && current_user_can( $about->cap->edit_terms ) ) {
			$groups[ $taxonomy ] = $about->labels->name;
		}
	}
	if ( ! $groups ) {
		return array();
	}
	$links = links_table();
	$in    = "'" . implode( "','", array_map( 'esc_sql', array_keys( $groups ) ) ) . "'";
	// phpcs:ignore WordPress.DB -- In the dashboard: one question for all of them, however many. The names are escaped above.
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT t.term_id AS id, t.name, tt.taxonomy, tt.parent, tt.description <> '' AS about, o.term_id AS own, o.name AS own_name, COALESCE( ot.description, '' ) <> '' AS own_about, COALESCE( l.unread, 0 ) AS unread, ( l.print <> '' AND l.print <> MD5( CONCAT( t.name, '|', tt.description ) ) ) AS changed FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id LEFT JOIN $links l ON l.kind = 'term' AND l.original_id = t.term_id AND l.language = %s LEFT JOIN {$wpdb->terms} o ON o.term_id = l.object_id LEFT JOIN {$wpdb->term_taxonomy} ot ON ot.term_id = o.term_id AND ot.taxonomy = tt.taxonomy WHERE tt.taxonomy IN ($in)" . language_sql( 't.term_id', main_language()['code'], 'kind' ) . ' ORDER BY t.name, t.term_id', $code ), OBJECT_K );
	$below = array();
	foreach ( (array) $rows as $id => $row ) {
		$below[ $row->taxonomy ][ isset( $rows[ $row->parent ] ) ? (int) $row->parent : 0 ][] = (int) $id;
	}
	$lines = array();
	$walk  = static function ( $taxonomy, $parent, $path ) use ( &$walk, &$below, &$lines, $rows, $groups ) {
		$some = isset( $below[ $taxonomy ][ $parent ] ) ? $below[ $taxonomy ][ $parent ] : array();
		unset( $below[ $taxonomy ][ $parent ] ); // Never twice, also if two are under each other.
		foreach ( $some as $id ) {
			$row     = $rows[ $id ];
			$name    = wp_specialchars_decode( $row->name, ENT_QUOTES );
			$lines[] = array(
				'key'    => 'terms:' . $id,
				'group'  => $taxonomy,
				'where'  => $groups[ $taxonomy ],
				'label'  => $name,
				'hint'   => implode( ' › ', $path ),
				'state'  => ! $row->own || ( $row->about && ! $row->own_about ) ? 'missing' : ( $row->unread ? 'unread' : ( $row->changed ? 'changed' : 'ready' ) ),
				'link'   => '',
				'fields' => array(
					array(
						'original' => $name,
						'value'    => wp_specialchars_decode( (string) $row->own_name, ENT_QUOTES ),
					),
				),
			);
			$walk( $taxonomy, $id, array_merge( $path, array( $name ) ) );
		}
	};
	foreach ( array_keys( $groups ) as $taxonomy ) {
		$walk( $taxonomy, 0, array() );
	}
	$list = pick_lines( $lines, $args );
	prime(
		array_map(
			static function ( $line ) {
				return (int) substr( $line['key'], 6 );
			},
			$list['lines']
		),
		'term'
	);
	foreach ( $list['lines'] as $number => $line ) {
		$term = get_term( (int) substr( $line['key'], 6 ) );
		if ( $term instanceof \WP_Term ) {
			$list['lines'][ $number ]['fields'] = term_fields( $term, $code );
			$list['lines'][ $number ]['link']   = (string) get_edit_term_link( $term, $term->taxonomy );
		}
	}
	return $list;
}

/**
 * Fields of a term.
 *
 * @param \WP_Term $term Original.
 * @param string   $code Language.
 * @return array[]
 */
function term_fields( $term, $code ) {
	$own    = get_term( version_in( $term->term_id, $code, 'term' ) );
	$own    = $own instanceof \WP_Term ? $own : null;
	$key    = 'terms:' . $term->term_id;
	$fields = array(
		array(
			'key'      => $key,
			'label'    => __( 'Name', 'openplug-translations' ),
			'original' => wp_specialchars_decode( $term->name, ENT_QUOTES ),
			'value'    => $own ? wp_specialchars_decode( $own->name, ENT_QUOTES ) : '',
		),
		array(
			'key'      => $key . ':slug',
			'label'    => __( 'Word in the address', 'openplug-translations' ),
			'original' => rawurldecode( $term->slug ),
			'value'    => $own ? rawurldecode( term_word( $own, $code ) ) : '',
			'quiet'    => true,
			'holder'   => __( 'Made from the name', 'openplug-translations' ),
		),
	);
	if ( '' !== $term->description || ( $own && '' !== $own->description ) ) {
		$fields[] = array(
			'key'      => $key . ':description',
			'label'    => __( 'Description', 'openplug-translations' ),
			'original' => $term->description,
			'value'    => $own ? $own->description : '',
		);
	}
	if ( function_exists( __NAMESPACE__ . '\\term_texts' ) ) {
		foreach ( (array) term_texts( $term->term_id, $code ) as $line ) {
			if ( 0 === strpos( $line['key'], 'description:' ) ) {
				continue; // Whole, just above.
			}
			$fields[] = array(
				'key'      => $key . ':' . $line['key'],
				'label'    => $line['label'],
				'original' => $line['original'],
				'value'    => $line['translation'],
			);
		}
	}
	return $fields;
}

/**
 * Word of a translated term, as its address shows it: "news-en" is /en/category/news/.
 *
 * @param \WP_Term $own  Translation.
 * @param string   $code Its language.
 * @return string
 */
function term_word( $own, $code ) {
	if ( ! uses_folders() || substr( $own->slug, -strlen( $code ) - 1 ) !== '-' . $code ) {
		return $own->slug;
	}
	$short = substr( $own->slug, 0, -strlen( $code ) - 1 );
	$same  = '' === $short ? null : get_term_by( 'slug', $short, $own->taxonomy );
	return $same && language_of_object( $same->term_id, 'term' ) !== $code ? $short : $own->slug;
}

/**
 * Lines of the theme and of plugins.
 *
 * @param string $code Language.
 * @param array  $args As text_lines(). The group is "page" (words found on the pages, which nobody else knows), "dashboard" (words that only who works on the site reads) or a domain, after "code " or "own ".
 * @return array As text_lines().
 */
function string_lines( $code, array $args ) {
	global $wpdb;
	$table  = texts_table();
	$shown  = 'c.seen IS NOT NULL AND ' . ( 'dashboard' === $args['group'] ? '' : 'NOT ' ) . dashboard_sql( 'c.traits' );
	$inside = '';
	$also   = '';
	$mark   = '%,' . $wpdb->esc_like( $code ) . ',%';
	// phpcs:disable WordPress.DB -- Our table, in the dashboard. Each value is prepared, each name is made here.
	if ( preg_match( '~^(code|own) (.*)$~s', $args['group'], $match ) ) {
		$inside = $wpdb->prepare( ' AND c.place = %s AND c.domain = %s', $match[1], $match[2] );
	}
	if ( '' !== $args['search'] ) {
		$like    = '%' . $wpdb->esc_like( $args['search'] ) . '%';
		$safe    = '%' . $wpdb->esc_like( Reader::escape( $args['search'] ) ) . '%';
		$inside .= $wpdb->prepare( ' AND ( c.original LIKE %s OR c.plural LIKE %s OR t.translation LIKE %s )', $like, $like, $like );
		$also    = $wpdb->prepare( ' AND ( p.original LIKE %s OR p.translation LIKE %s )', $safe, $like );
	}
	$of_code = $wpdb->prepare( "SELECT c.id, c.place, c.print, c.domain, c.context, c.plural, c.source, c.original, c.traits & " . ON_SITE . " > 0 AS met, t.translation, t.original AS was, CASE WHEN COALESCE( t.translation, '' ) = '' THEN IF( c.filed LIKE %s, 'filed', 'missing' ) WHEN t.made_by <> '' THEN 'unread' WHEN BINARY t.original <> BINARY c.original THEN 'changed' ELSE 'ready' END AS state FROM $table c LEFT JOIN $table t ON t.language = %s AND t.place = c.place AND t.print = c.print WHERE c.language = '' AND c.place IN ('code', 'own') AND ", $mark, $code ) . $shown . $inside;
	$of_page = $wpdb->prepare( "SELECT p.id, p.place, p.print, '' AS domain, '' AS context, '' AS plural, '' AS source, p.original, 1 AS met, p.translation, p.original AS was, CASE WHEN p.translation = '' THEN 'missing' WHEN p.made_by <> '' THEN 'unread' ELSE 'ready' END AS state FROM $table p WHERE p.language = %s AND p.place = 'page'", $code ) . $also;
	$all     = 'page' === $args['group'] ? "$of_code AND c.traits & " . ON_SITE . " UNION ALL $of_page" : ( '' === $args['group'] ? "$of_code UNION ALL $of_page" : $of_code );
	$counts  = array_map( 'intval', wp_list_pluck( (array) $wpdb->get_results( "SELECT x.state, COUNT(*) AS many FROM ( $all ) x GROUP BY x.state", OBJECT_K ), 'many' ) );
	$only    = states_shown( $args['show'] );
	$total   = array_sum( $counts );
	$list    = array(
		'counts' => $counts,
		'total'  => $total,
		'found'  => $only ? array_sum( array_intersect_key( $counts, array_flip( $only ) ) ) : $total,
	);
	if ( ! $args['limit'] ) {
		return $list;
	}
	$rows    = (array) $wpdb->get_results( "SELECT x.* FROM ( $all ) x" . ( $only ? " WHERE x.state IN ('" . implode( "','", $only ) . "')" : '' ) . " ORDER BY x.place = 'page' OR x.met DESC, x.place, x.domain, x.id LIMIT " . (int) $args['offset'] . ', ' . (int) $args['limit'] );
	$domains = (array) $wpdb->get_results( "SELECT place, domain, SUM( NOT " . dashboard_sql() . ' ) AS seen, SUM( ' . dashboard_sql() . " ) AS inside FROM $table WHERE language = '' AND place IN ('code', 'own') AND seen IS NOT NULL GROUP BY place, domain ORDER BY domain" );
	// phpcs:enable
	$names   = domain_names();
	$folders = array();
	foreach ( code_sources() as $source ) {
		$folders += array( $source['domain'] => $source['languages'] );
	}
	$list['groups'] = array( 'page' => __( 'Found on the pages', 'openplug-translations' ) );
	$hidden         = 0;
	foreach ( $domains as $one ) {
		$hidden += (int) $one->inside;
		if ( (int) $one->seen ) {
			$list['groups'][ $one->place . ' ' . $one->domain ] = isset( $names[ $one->domain ] ) ? $names[ $one->domain ] : $one->domain;
		}
	}
	if ( $hidden ) {
		$list['groups']['dashboard'] = __( 'Only in the dashboard', 'openplug-translations' );
	}
	$list['lines'] = array();
	foreach ( $rows as $row ) {
		$name = isset( $names[ $row->domain ] ) ? $names[ $row->domain ] : $row->domain;
		$key  = 'texts:' . $row->place . ':' . $row->print;
		$hint = array();
		$line = array(
			'key'    => $key,
			'group'  => 'page' === $row->place ? 'page' : $row->place . ' ' . $row->domain,
			'where'  => 'page' === $row->place ? $list['groups']['page'] : $name,
			'label'  => 'own' === $row->place ? (string) $row->context : __( 'Text', 'openplug-translations' ),
			'state'  => $row->state,
			'said'   => 'filed' === $row->state ? __( 'Translated by its language file', 'openplug-translations' ) : '',
			'link'   => '',
			'fields' => array(),
		);
		if ( 'code' === $row->place ) {
			if ( '' !== (string) $row->context ) {
				/* translators: %s: note of who wrote the theme or the plugin, such as "button". */
				$hint[] = sprintf( __( 'Used as: %s.', 'openplug-translations' ), $row->context );
			}
			if ( preg_match( '~%(?:\d+\$)?[-+.\d]*[a-zA-Z]~', $row->original . $row->plural ) ) {
				/* translators: %s is shown as it is: an example of a sign. */
				$hint[] = __( 'Keep signs such as %s: a name or a number takes their place.', 'openplug-translations' );
			}
			$line['file'] = $row->source;
		} elseif ( 'page' === $row->place && preg_match( '~<\d+/?>~', $row->original ) ) {
			$hint[] = __( 'Text with a link or a style: keep the numbers around the right words.', 'openplug-translations' );
		}
		$line['hint'] = implode( ' ', $hint );
		$value        = (string) $row->translation;
		$holder       = '';
		if ( 'filed' === $row->state ) {
			$texts  = language_file_texts( $row->domain, language( $code )['locale'], isset( $folders[ $row->domain ] ) ? $folders[ $row->domain ] : '' );
			$inside = '' === (string) $row->context ? $row->original : $row->context . "\4" . $row->original;
			$holder = isset( $texts[ $inside ] ) ? $texts[ $inside ] : '';
		}
		if ( 'code' === $row->place && '' !== (string) $row->plural ) {
			$forms = explode( BETWEEN_FORMS, $value );
			foreach ( plural_examples( language( $code )['locale'] ) as $number => $examples ) {
				$line['fields'][] = array(
					'key'      => $key . '#' . $number,
					/* translators: %s: numbers, such as 1 or 2, 3, 4… */
					'label'    => sprintf( __( 'When the number is %s', 'openplug-translations' ), $examples ),
					'original' => '1' === $examples ? $row->original : $row->plural,
					'value'    => isset( $forms[ $number ] ) ? $forms[ $number ] : '',
					'was'      => 'changed' === $row->state && ! $number ? $row->was : '',
					'holder'   => $number ? '' : $holder,
				);
			}
		} else {
			$line['fields'][] = array(
				'key'      => $key,
				'label'    => $line['label'],
				'original' => 'page' === $row->place ? to_field( $row->original ) : $row->original,
				'value'    => $value,
				'was'      => 'changed' === $row->state ? $row->was : '',
				'holder'   => $holder,
			);
		}
		$list['lines'][] = $line;
	}
	return $list;
}

/**
 * Names of the themes and plugins, by the domain of their texts.
 *
 * @return string[]
 */
function domain_names() {
	$names = array( 'default' => 'WordPress' );
	foreach ( code_sources() as $name => $source ) {
		$names += array( '' === $source['domain'] ? basename( $name ) : $source['domain'] => $source['title'] );
	}
	return $names;
}

/**
 * How much there is to do in each part. Kept for an hour, and counted again after each change.
 *
 * @param string $code Language.
 * @return array[] Part => total, ready (translated), todo (what asks for somebody). The words of a theme that nobody translated don't ask: many are never seen.
 */
function texts_done( $code ) {
	$name = 'openplug_translations_done_' . $code;
	$done = get_transient( $name );
	if ( ! is_array( $done ) || array_diff_key( text_parts(), $done ) ) {
		$done = array();
		foreach ( array_keys( text_parts() ) as $part ) {
			$done[ $part ] = part_done( $part, text_lines( $part, $code, array( 'limit' => 0 ) )['counts'] );
		}
		set_transient( $name, $done, HOUR_IN_SECONDS );
	}
	return $done;
}

/**
 * What the counts of a part mean.
 *
 * @param string $part   Part.
 * @param int[]  $counts How many lines, by state.
 * @return int[] total, ready and todo.
 */
function part_done( $part, array $counts ) {
	$counts += array_fill_keys( array( 'missing', 'changed', 'unread', 'ready', 'filed' ), 0 );
	return array(
		'total' => array_sum( array_diff_key( $counts, array( 'none' => 0 ) ) ),
		'ready' => $counts['ready'] + $counts['filed'],
		'todo'  => $counts['changed'] + $counts['unread'] + ( 'strings' === $part ? 0 : $counts['missing'] ),
	);
}

/**
 * Takes note of what happens while some texts are saved.
 */
final class Saving {

	/**
	 * Language.
	 *
	 * @var string
	 */
	public $code;

	/**
	 * Who wrote them: empty for a person, service or ai.
	 *
	 * @var string
	 */
	public $by;

	/**
	 * Key => text of before, for those that changed.
	 *
	 * @var string[]
	 */
	public $before = array();

	/**
	 * Key => what went wrong.
	 *
	 * @var string[]
	 */
	public $problems = array();

	/**
	 * How many were said to be right as they are.
	 *
	 * @var int
	 */
	public $right = 0;

	/**
	 * Starts.
	 *
	 * @param string $code Language.
	 * @param string $by   Who.
	 */
	public function __construct( $code, $by ) {
		$this->code = $code;
		$this->by   = $by;
	}

	/**
	 * One text was saved, or was not.
	 *
	 * @param string $key    Key.
	 * @param string $before Text of before.
	 * @param mixed  $done   What the saving answered.
	 */
	public function note( $key, $before, $done = true ) {
		if ( is_wp_error( $done ) || false === $done ) {
			$this->problems[ $key ] = is_wp_error( $done ) ? $done->get_error_message() : save_failed()->get_error_message();
		} else {
			$this->before[ $key ] = $before;
		}
	}
}

/**
 * Saves some texts. Those that did not change are left alone. The copies of the pages are made again once, at the end.
 *
 * The caller has checked can_translate_texts().
 *
 * @param string[] $sent  Key => translation.
 * @param string   $code  Language.
 * @param string   $by    Who wrote them: empty for a person, service or ai.
 * @param string[] $right Keys of lines whose translation is right as it is, though the original changed or a machine wrote it.
 * @return Saving
 */
function save_lines( array $sent, $code, $by = '', array $right = array() ) {
	$saving = new Saving( $code, $by );
	$kinds  = array();
	foreach ( $sent as $key => $text ) {
		$key  = (string) $key;
		$kind = substr( $key, 0, (int) strpos( $key, ':' ) );

		$kinds[ $kind ][ substr( $key, strlen( $kind ) + 1 ) ] = trim( str_replace( "\r\n", "\n", (string) $text ) );
	}
	foreach ( $kinds as $kind => $list ) {
		if ( in_array( $kind, array( 'texts', 'terms', 'base', 'media', 'suite', 'options' ), true ) && isset( other_languages()[ $code ] ) && has_strings() ) {
			call_user_func( __NAMESPACE__ . '\\save_' . $kind . '_sent', $list, $saving );
			continue;
		}
		foreach ( array_keys( $list ) as $name ) {
			$saving->problems[ $kind . ':' . $name ] = text_gone();
		}
	}
	$right && confirm_lines( $right, $saving );
	if ( $saving->before || $saving->right ) {
		texts_changed( $code );
	}
	return $saving;
}

/**
 * What to say of a text that is not there.
 *
 * @return string
 */
function text_gone() {
	return __( 'This text is not on the site any more. Load the page again.', 'openplug-translations' );
}

/**
 * Saves words of the site, of menus, of the theme and of plugins.
 *
 * @param string[] $list   Place, fingerprint and form => translation.
 * @param Saving   $saving Notes.
 */
function save_texts_sent( array $list, Saving $saving ) {
	global $wpdb;
	$table = texts_table();
	$code  = $saving->code;
	$known = array();
	$page  = array();
	$words = array();
	foreach ( $list as $name => $text ) {
		if ( preg_match( '~^page:([0-9a-f]{16})$~', $name, $match ) ) {
			$page[ $match[1] ] = $text;
		} elseif ( preg_match( '~^(code|own):([0-9a-f]{16})(?:#(\d))?$~', $name, $match ) ) {
			$words[ $match[1] . ':' . $match[2] ][ isset( $match[3] ) ? (int) $match[3] : 0 ] = array( 'texts:' . $name, $text );
		} elseif ( ! $known ) {
			foreach ( site_texts() as $one ) {
				$known[ $one['place'] . ':' . fingerprint( $one['original'] ) ] = $one;
			}
		}
	}
	foreach ( $list as $name => $text ) {
		if ( preg_match( '~^(?:page:[0-9a-f]{16}|(?:code|own):[0-9a-f]{16}(?:#\d)?)$~', $name ) ) {
			continue;
		}
		if ( ! isset( $known[ $name ] ) ) {
			$saving->problems[ 'texts:' . $name ] = text_gone();
			continue;
		}
		$old = typed_text( $known[ $name ], $code );
		if ( $old !== $text ) {
			$saving->note( 'texts:' . $name, $old, save_text( $known[ $name ]['original'], $text, $known[ $name ]['place'], $code, $saving->by ) );
		}
	}
	foreach ( array_chunk( $page, 500, true ) as $some ) {
		// phpcs:ignore WordPress.DB -- Our table, when texts are saved.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT print, original, translation FROM $table WHERE language = %s AND place = 'page' AND print IN (" . implode( ',', array_fill( 0, count( $some ), '%s' ) ) . ')', array_merge( array( $code ), array_map( 'strval', array_keys( $some ) ) ) ), OBJECT_K );
		foreach ( $some as $print => $text ) {
			if ( ! isset( $rows[ $print ] ) ) {
				$saving->problems[ 'texts:page:' . $print ] = text_gone();
			} elseif ( $rows[ $print ]->translation !== $text ) {
				$saving->note( 'texts:page:' . $print, $rows[ $print ]->translation, save_text( $rows[ $print ]->original, $text, 'page', $code, $saving->by ) );
			}
		}
	}
	$changed = false;
	foreach ( array_chunk( $words, 500, true ) as $some ) {
		$prints = array_map(
			static function ( $name ) {
				return substr( $name, strpos( $name, ':' ) + 1 );
			},
			array_keys( $some )
		);
		$rows   = array();
		// phpcs:ignore WordPress.DB -- The same.
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT c.place, c.print, c.original, c.plural, t.translation FROM $table c LEFT JOIN $table t ON t.language = %s AND t.place = c.place AND t.print = c.print WHERE c.language = '' AND c.place IN ('code', 'own') AND c.print IN (" . implode( ',', array_fill( 0, count( $prints ), '%s' ) ) . ')', array_merge( array( $code ), $prints ) ) ) as $row ) {
			$rows[ $row->place . ':' . $row->print ] = $row;
		}
		foreach ( $some as $name => $fields ) {
			if ( ! isset( $rows[ $name ] ) ) {
				foreach ( $fields as $field ) {
					$saving->problems[ $field[0] ] = text_gone();
				}
				continue;
			}
			$row   = $rows[ $name ];
			$count = '' === (string) $row->plural ? 1 : plural_rule( language( $code )['locale'] )[0];
			$old   = array_slice( array_pad( explode( BETWEEN_FORMS, (string) $row->translation ), $count, '' ), 0, $count );
			$new   = $old;
			foreach ( $fields as $form => $field ) {
				if ( isset( $new[ $form ] ) ) {
					$new[ $form ] = $field[1];
				}
			}
			if ( $new === $old ) {
				continue;
			}
			$done    = save_string( $row, $new, $code, $saving->by );
			$changed = $changed || true === $done;
			foreach ( $fields as $form => $field ) {
				if ( isset( $old[ $form ] ) && $old[ $form ] !== $field[1] ) {
					$saving->note( $field[0], $old[ $form ], $done );
				}
			}
		}
	}
	$changed && refresh_string_domains( $code );
}

/**
 * Saves the names, words in the address and descriptions of categories and tags.
 *
 * @param string[] $list   ID, and the field after ":" if it is not the name => text.
 * @param Saving   $saving Notes.
 */
function save_terms_sent( array $list, Saving $saving ) {
	$terms = array();
	foreach ( $list as $name => $text ) {
		$parts = explode( ':', (string) $name, 2 );

		$terms[ (int) $parts[0] ][ isset( $parts[1] ) ? $parts[1] : 'name' ] = $text;
	}
	prime( array_keys( $terms ), 'term' );
	foreach ( $terms as $id => $sent ) {
		$term = get_term( $id );
		$key  = static function ( $field ) use ( $id ) {
			return 'terms:' . $id . ( 'name' === $field ? '' : ':' . $field );
		};
		$now  = array();
		foreach ( $term instanceof \WP_Term ? term_fields( $term, $saving->code ) : array() as $field ) {
			$name         = 'terms:' . $id === $field['key'] ? 'name' : substr( $field['key'], strlen( 'terms:' . $id . ':' ) );
			$now[ $name ] = str_replace( "\r\n", "\n", $field['value'] );
		}
		$new = array();
		foreach ( $sent as $field => $text ) {
			if ( ! isset( $now[ $field ] ) && 'description' !== $field ) {
				$saving->problems[ $key( $field ) ] = text_gone();
			} elseif ( ( isset( $now[ $field ] ) ? trim( $now[ $field ] ) : '' ) !== $text ) {
				$new[ $field ] = $text;
			}
		}
		if ( ! $new ) {
			continue;
		}
		$plain = array_intersect_key( $new, array_flip( array( 'name', 'slug', 'description' ) ) );
		$more  = array_diff_key( $new, $plain );
		$done  = $plain || '' === $now['name'] ? save_term_fields( $term, $plain, $now, $saving ) : true;
		foreach ( $plain as $field => $text ) {
			$saving->note( $key( $field ), isset( $now[ $field ] ) ? $now[ $field ] : '', $done );
		}
		if ( $more ) {
			$done = is_wp_error( $done ) ? $done : save_term( $id, $saving->code, array( 'texts' => $more ) );
			foreach ( $more as $field => $text ) {
				$saving->note( $key( $field ), $now[ $field ], $done );
			}
		}
	}
}

/**
 * Saves a term, with a word of the address that nobody else has.
 *
 * @param \WP_Term $term   Original.
 * @param string[] $new    Those of name, slug and description that change.
 * @param string[] $now    What there is.
 * @param Saving   $saving Notes.
 * @return true|\WP_Error
 */
function save_term_fields( $term, array $new, array $now, Saving $saving ) {
	$code = $saving->code;
	$data = array( 'name' => isset( $new['name'] ) ? $new['name'] : $now['name'] ) + $new;
	if ( '' === $data['name'] ) {
		return new \WP_Error( 'openplug_term', '' === $now['name'] ? __( 'Write its name first. This was not saved.', 'openplug-translations' ) : __( 'It keeps its name: a category can’t be without one. Delete it from the list of the categories if you don’t want it.', 'openplug-translations' ) );
	}
	$own = version_in( $term->term_id, $code, 'term' );
	if ( isset( $data['slug'] ) && '' !== $data['slug'] ) {
		$word = sanitize_title( $data['slug'] );
		foreach ( array( $word, $word . '-' . $code ) as $slug ) {
			$same = get_term_by( 'slug', $slug, $term->taxonomy );
			if ( ! $same || (int) $same->term_id === $own ) {
				$same = null;
				break;
			}
			if ( language_of_object( $same->term_id, 'term' ) === $code ) {
				break; // In the same language two can't have the same word.
			}
		}
		if ( $same ) {
			/* translators: 1: word, 2: name of a category. */
			return new \WP_Error( 'openplug_taken', sprintf( __( 'The word “%1$s” is already in the address of “%2$s”. Choose another one. This was not saved.', 'openplug-translations' ), $word, wp_specialchars_decode( $same->name, ENT_QUOTES ) ) );
		}
		$data['slug'] = $slug;
	}
	$done = save_term( $term->term_id, $code, $data );
	if ( is_wp_error( $done ) ) {
		return $done;
	}
	if ( isset( $data['description'] ) && '' === $data['description'] ) {
		wp_update_term( $done, $term->taxonomy, array( 'description' => '' ) );
	}
	write_link( $term->term_id, $code, array( 'unread' => '' === $saving->by ? 0 : 1 ), 'term' );
	return true;
}

/**
 * Saves words of the addresses.
 *
 * @param string[] $list   Name => word.
 * @param Saving   $saving Notes.
 */
function save_base_sent( array $list, Saving $saving ) {
	foreach ( $list as $name => $word ) {
		$now = translated_bases( $saving->code );
		$old = isset( $now[ $name ]['word'] ) ? $now[ $name ]['word'] : '';
		if ( $old !== $word ) {
			$saving->note( 'base:' . $name, $old, save_base( (string) $name, $word, $saving->code ) );
		}
	}
}

/**
 * Saves texts of pictures and files.
 *
 * @param string[] $list   ID and field => text.
 * @param Saving   $saving Notes.
 */
function save_media_sent( array $list, Saving $saving ) {
	global $wpdb;
	$table = texts_table();
	$files = array();
	foreach ( $list as $name => $text ) {
		$parts = explode( ':', (string) $name, 2 );
		if ( isset( $parts[1] ) && ( 'main' === $parts[1] || isset( MEDIA_FIELDS[ $parts[1] ] ) ) ) {
			$files[ (int) $parts[0] ][ $parts[1] ] = 'file' === $parts[1] && ! (int) $text ? '' : $text;
		} else {
			$saving->problems[ 'media:' . $name ] = text_gone();
		}
	}
	foreach ( $files as $id => $sent ) {
		$now = array();
		foreach ( array_keys( $sent ) as $field ) {
			// phpcs:ignore WordPress.DB -- Our table, when texts are saved.
			$now[ $field ] = 'main' === $field ? (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) : (string) $wpdb->get_var( $wpdb->prepare( "SELECT translation FROM $table WHERE language = %s AND place = 'media' AND print = %s", $saving->code, media_print( $id, $field ) ) );
		}
		$new = array_diff_assoc( $sent, $now );
		if ( ! $new ) {
			continue;
		}
		$done = save_media( $id, $new, $saving->code, $saving->by );
		foreach ( array_keys( $new ) as $field ) {
			$saving->note( 'media:' . $id . ':' . $field, $now[ $field ], $done );
		}
	}
	$files && refresh_media( $saving->code, array_keys( $files ) );
}

/**
 * Saves texts that other plugins keep.
 *
 * @param string[] $list   Plugin, "|" and ID => text.
 * @param Saving   $saving Notes.
 */
function save_suite_sent( array $list, Saving $saving ) {
	$all  = texts_of_others( $saving->code );
	$sent = array();
	foreach ( $list as $name => $text ) {
		$parts = explode( '|', (string) $name, 2 );
		if ( ! isset( $parts[1], $all[ $parts[0] ]['texts'][ $parts[1] ] ) ) {
			$saving->problems[ 'suite:' . $name ] = text_gone();
		} elseif ( trim( (string) $all[ $parts[0] ]['texts'][ $parts[1] ]['translation'] ) !== $text ) {
			$sent[ $parts[0] ][ $parts[1] ] = $text;
		}
	}
	foreach ( $sent as $slug => $texts ) {
		$done = call_user_func( $all[ $slug ]['save'], $texts, $saving->code );
		foreach ( array_keys( $texts ) as $id ) {
			$saving->note( 'suite:' . $slug . '|' . $id, (string) $all[ $slug ]['texts'][ $id ]['translation'], $done );
		}
	}
}

/**
 * Saves texts of the options.
 *
 * @param string[] $list   Name => text.
 * @param Saving   $saving Notes.
 */
function save_options_sent( array $list, Saving $saving ) {
	$now = array();
	foreach ( isset( text_parts()['options'] ) ? (array) option_texts( $saving->code ) : array() as $group ) {
		foreach ( isset( $group['lines'] ) ? $group['lines'] : array() as $line ) {
			$field = field_of( $line );

			$now[ substr( $field['key'], strlen( 'options:' ) ) ] = $field['value'];
		}
	}
	$new = array();
	foreach ( $list as $name => $text ) {
		if ( ! isset( $now[ $name ] ) ) {
			$saving->problems[ 'options:' . $name ] = text_gone();
		} elseif ( trim( str_replace( "\r\n", "\n", $now[ $name ] ) ) !== $text ) {
			$new[ $name ] = $text;
		}
	}
	$done = $new ? save_option_texts( $new, $saving->code ) : true;
	foreach ( array_keys( $new ) as $name ) {
		$saving->note( 'options:' . $name, $now[ $name ], $done );
	}
}

/**
 * Takes note that some translations are right as they are.
 *
 * @param string[] $keys   Keys of lines.
 * @param Saving   $saving Notes.
 */
function confirm_lines( array $keys, Saving $saving ) {
	global $wpdb;
	$table = texts_table();
	$code  = $saving->code;
	$known = array();
	$words = false;
	foreach ( array_unique( $keys ) as $key ) {
		$parts = explode( ':', (string) $key, 3 );
		$done  = 0;
		// phpcs:disable WordPress.DB -- Our table, when texts are saved.
		if ( 'texts' === $parts[0] && isset( $parts[2] ) ) {
			$print = strtok( $parts[2], '#' );
			if ( in_array( $parts[1], array( 'code', 'own' ), true ) ) {
				$done  = $wpdb->query( $wpdb->prepare( "UPDATE $table t JOIN $table c ON c.language = '' AND c.place = t.place AND c.print = t.print SET t.original = c.original, t.made_by = '' WHERE t.language = %s AND t.place = %s AND t.print = %s", $code, $parts[1], $print ) );
				$words = true;
			} elseif ( 'page' === $parts[1] ) {
				$done = $wpdb->update( $table, array( 'made_by' => '' ), array( 'language' => $code, 'place' => 'page', 'print' => $print ) );
			} else {
				if ( ! $known ) {
					foreach ( site_texts() as $one ) {
						$known[ $one['place'] . ':' . fingerprint( $one['original'] ) ] = $one['original'];
					}
				}
				$name = $parts[1] . ':' . $print;
				$done = isset( $known[ $name ] ) ? $wpdb->update( $table, array( 'original' => $known[ $name ], 'made_by' => '' ), array( 'language' => $code, 'place' => $parts[1], 'print' => $print ) ) : 0;
			}
		} elseif ( 'terms' === $parts[0] && isset( $parts[1] ) ) {
			$term = get_term( (int) $parts[1] );
			if ( $term instanceof \WP_Term && version_in( $term->term_id, $code, 'term' ) && current_user_can( get_taxonomy( $term->taxonomy )->cap->edit_terms ) ) {
				$done = write_link( $term->term_id, $code, array( 'unread' => 0, 'print' => term_print( $term ) ), 'term' );
			}
		} elseif ( 'base' === $parts[0] ) {
			$name = substr( $key, 5 );
			$own  = translated_bases( $code );
			$done = ! empty( $own[ $name ]['word'] ) && true === save_base( $name, $own[ $name ]['word'], $code );
		} elseif ( 'media' === $parts[0] && isset( $parts[1] ) ) {
			$post = get_post( (int) $parts[1] );
			foreach ( $post && 'attachment' === $post->post_type && current_user_can( 'edit_post', $post->ID ) ? media_originals( $post ) : array() as $field => $text ) {
				$done += (int) $wpdb->update( $table, array( 'original' => $text, 'made_by' => '' ), array( 'language' => $code, 'place' => 'media', 'print' => media_print( $post->ID, $field ) ) );
			}
		}
		// phpcs:enable
		$saving->right += $done ? 1 : 0;
	}
	$words && wp_cache_delete( 'strings-' . $code, 'openplug_translations' );
}

/**
 * Adds a text that is not in the list: words written in a file of the theme, which no function translates.
 *
 * @param string $original    Text, whole, as it is read on the site.
 * @param string $translation Translation.
 * @param string $code        Language.
 * @param string $by          Who wrote it: empty for a person, service or ai.
 * @return string|\WP_Error Its key.
 */
function add_text( $original, $translation, $code, $by = '' ) {
	$original    = trim( (string) preg_replace( '~\s+~u', ' ', wp_check_invalid_utf8( (string) $original ) ) );
	$translation = trim( (string) wp_check_invalid_utf8( (string) $translation ) );
	if ( '' === $original || '' === $translation ) {
		return new \WP_Error( 'openplug_text', __( 'The new text was not added: it needs both the words on the site and their translation.', 'openplug-translations' ) );
	}
	if ( mb_strlen( $original ) > 500 || ! save_text( Reader::escape( $original ), $translation, 'page', $code, $by ) ) {
		return new \WP_Error( 'openplug_text', __( 'The new text was not saved: it can have 500 characters at most.', 'openplug-translations' ) );
	}
	return 'texts:page:' . fingerprint( Reader::escape( $original ) );
}
