<?php
/**
 * Which language a post or a term is in, and which are its translations.
 *
 * A group is an original with its translations, one for each language. It has the number of the original, also after
 * the original is gone.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * Version of the tables.
 */
const DB_VERSION = 4;

/**
 * Name of the table with the links.
 *
 * @return string
 */
function links_table() {
	global $wpdb;
	return $wpdb->prefix . 'openplug_translations_links';
}

/**
 * Name of the table with the texts that are not pages.
 *
 * @return string
 */
function texts_table() {
	global $wpdb;
	return $wpdb->prefix . 'openplug_translations_texts';
}

/**
 * Name of one of the other tables: memory (sentences translated once, for every page), words (the glossary), history
 * (earlier versions of a sentence) or tasks (who does what).
 *
 * @param string $name Name.
 * @return string
 */
function table_of( $name ) {
	global $wpdb;
	return $wpdb->prefix . 'openplug_translations_' . $name;
}

/**
 * Creates the tables, or brings them up to date.
 */
function maybe_install() {
	global $wpdb;
	if ( (int) get_option( 'openplug_translations_db' ) === DB_VERSION ) {
		return;
	}
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$charset = $wpdb->get_charset_collate();
	$links   = links_table();
	$texts   = texts_table();
	dbDelta(
		"CREATE TABLE $links (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			kind varchar(4) NOT NULL DEFAULT 'post',
			original_id bigint(20) unsigned NOT NULL,
			object_id bigint(20) unsigned NOT NULL,
			language varchar(20) NOT NULL,
			mode varchar(10) NOT NULL DEFAULT 'follows',
			total int(10) unsigned NOT NULL DEFAULT 0,
			missing int(10) unsigned NOT NULL DEFAULT 0,
			changed int(10) unsigned NOT NULL DEFAULT 0,
			waiting tinyint(1) unsigned NOT NULL DEFAULT 0,
			unread int(10) unsigned NOT NULL DEFAULT 0,
			print char(32) NOT NULL DEFAULT '',
			sentences longtext NULL,
			spare longtext NULL,
			updated datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY object (kind,object_id),
			UNIQUE KEY original (kind,original_id,language)
		) $charset;"
	);
	$memory  = table_of( 'memory' );
	$words   = table_of( 'words' );
	$history = table_of( 'history' );
	$tasks   = table_of( 'tasks' );
	dbDelta(
		"CREATE TABLE $memory (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			language varchar(20) NOT NULL,
			print char(16) NOT NULL,
			original text NOT NULL,
			translation text NOT NULL,
			updated datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY text (language,print)
		) $charset;"
	);
	dbDelta(
		"CREATE TABLE $words (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			word varchar(190) NOT NULL,
			language varchar(20) NOT NULL DEFAULT '',
			translation varchar(190) NOT NULL DEFAULT '',
			note varchar(250) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY language (language)
		) $charset;"
	);
	dbDelta(
		"CREATE TABLE $history (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			original_id bigint(20) unsigned NOT NULL,
			language varchar(20) NOT NULL,
			print char(16) NOT NULL,
			translation text NOT NULL,
			source varchar(10) NOT NULL DEFAULT '',
			person bigint(20) unsigned NOT NULL DEFAULT 0,
			created datetime NULL,
			PRIMARY KEY  (id),
			KEY sentence (original_id,language,print)
		) $charset;"
	);
	dbDelta(
		"CREATE TABLE $tasks (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			original_id bigint(20) unsigned NOT NULL,
			language varchar(20) NOT NULL,
			person bigint(20) unsigned NOT NULL DEFAULT 0,
			stage varchar(10) NOT NULL DEFAULT 'todo',
			note text NULL,
			due date NULL,
			made_by bigint(20) unsigned NOT NULL DEFAULT 0,
			updated datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY page (original_id,language),
			KEY person (person,stage)
		) $charset;"
	);
	dbDelta(
		"CREATE TABLE $texts (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			language varchar(20) NOT NULL,
			place varchar(20) NOT NULL,
			print char(16) NOT NULL,
			original text NOT NULL,
			translation text NOT NULL,
			seen date NULL,
			domain varchar(100) NOT NULL DEFAULT '',
			context text NULL,
			plural text NULL,
			source varchar(190) NOT NULL DEFAULT '',
			filed varchar(250) NOT NULL DEFAULT '',
			traits tinyint(3) unsigned NOT NULL DEFAULT 0,
			made_by varchar(10) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			UNIQUE KEY text (language,place,print),
			KEY place (place,domain)
		) $charset;"
	);
	foreach ( array( $links, $texts, $memory, $words, $history, $tasks ) as $table ) {
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return; // It will try again.
		}
	}
	add_option( 'openplug_translations_bases', array() ); // Read at every visit: when it is not there, WordPress looks for it each time.
	update_option( 'openplug_translations_db', DB_VERSION, true );
}
add_action( 'admin_init', __NAMESPACE__ . '\\maybe_install' );

/**
 * Taxonomy with the language of posts or of terms.
 *
 * @param string $kind post or term.
 * @return string
 */
function taxonomy_of( $kind ) {
	return 'term' === $kind ? TERM_TAXONOMY : TAXONOMY;
}

/**
 * Language of a post or a term. Without one of its own, it is in the main language.
 *
 * @param int    $id   ID.
 * @param string $kind post or term.
 * @return string Code.
 */
function language_of_object( $id, $kind = 'post' ) {
	$taxonomy = taxonomy_of( $kind );
	$terms    = taxonomy_exists( $taxonomy ) ? get_object_term_cache( (int) $id, $taxonomy ) : false;
	if ( false === $terms ) {
		$terms = taxonomy_exists( $taxonomy ) ? wp_get_object_terms( (int) $id, $taxonomy ) : array();
		if ( is_wp_error( $terms ) ) {
			$terms = array();
		} elseif ( taxonomy_exists( $taxonomy ) ) {
			wp_cache_add( (int) $id, wp_list_pluck( $terms, 'term_id' ), $taxonomy . '_relationships' );
		}
	}
	return $terms && ! is_wp_error( $terms ) ? (string) reset( $terms )->slug : main_language()['code'];
}

/**
 * Language of a post.
 *
 * @param int $id Post ID.
 * @return string Code.
 */
function post_language( $id ) {
	return language_of_object( $id );
}

/**
 * Says in which language a post or a term is.
 *
 * @param int    $id   ID.
 * @param string $code Code.
 * @param string $kind post or term.
 * @return bool
 */
function set_language( $id, $code, $kind = 'post' ) {
	$saved = saved_languages();
	if ( $saved['main']['code'] === $code ) {
		$done = wp_set_object_terms( $id, array(), taxonomy_of( $kind ) );
	} elseif ( isset( $saved['others'][ $code ] ) ) {
		$term = get_term_by( 'slug', $code, taxonomy_of( $kind ) );
		$done = $term ? wp_set_object_terms( $id, array( (int) $term->term_id ), taxonomy_of( $kind ) ) : false;
	} else {
		return false;
	}
	if ( 'post' === $kind ) {
		clean_post_cache( $id );
		refresh_live( $code );
	} else {
		clean_term_cache( $id );
	}
	return is_array( $done );
}

/**
 * Loads language and links of many posts or terms at once, before asking one by one. With the links, it loads the
 * other versions too: whoever asks for the links needs them right after.
 *
 * @param int[]  $ids   IDs.
 * @param string $kind  post or term.
 * @param bool   $links Whether to load the links too.
 */
function prime( array $ids, $kind = 'post', $links = true ) {
	$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
	if ( ! $ids ) {
		return;
	}
	if ( $links ) {
		$all = array_merge( $ids, prime_links( $ids, $kind ) );
		if ( 'post' === $kind ) {
			_prime_post_caches( $all, false, false );
		} else {
			_prime_term_caches( $all, false );
		}
		$ids = array_values( array_unique( $all ) );
	}
	$taxonomy = taxonomy_of( $kind );
	$missing  = array_filter(
		$ids,
		static function ( $id ) use ( $taxonomy ) {
			return false === wp_cache_get( $id, $taxonomy . '_relationships' );
		}
	);
	if ( ! $missing ) {
		return;
	}
	$found = array_fill_keys( $missing, array() );
	$terms = wp_get_object_terms(
		$missing,
		$taxonomy,
		array(
			'fields'                 => 'all_with_object_id',
			'update_term_meta_cache' => false,
		)
	);
	foreach ( is_wp_error( $terms ) ? array() : $terms as $term ) {
		$found[ $term->object_id ][] = $term->term_id;
	}
	foreach ( $found as $id => $list ) {
		wp_cache_add( $id, $list, $taxonomy . '_relationships' );
	}
}

/**
 * Loads the links of many posts or terms.
 *
 * @param int[]  $ids  IDs.
 * @param string $kind post or term.
 * @return int[] The other versions of those that were not loaded yet.
 */
function prime_links( array $ids, $kind ) {
	global $wpdb;
	$ids = array_filter(
		$ids,
		static function ( $id ) use ( $kind ) {
			return false === wp_cache_get( $kind . $id, 'openplug_translations' );
		}
	);
	if ( ! $ids ) {
		return array();
	}
	$table = links_table();
	$in    = implode( ',', $ids );
	$names = 'original_id, object_id, language, mode, total, missing, changed, waiting, unread';
	$found = array_fill_keys( $ids, null );
	// phpcs:disable WordPress.DB -- Our table, and IDs made integers above. Kept in the cache below.
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT $names FROM $table WHERE kind = %s AND original_id IN ($in) UNION SELECT " . preg_replace( '/\b(\w+)\b/', 'b.$1', $names ) . " FROM $table a JOIN $table b ON b.kind = a.kind AND b.original_id = a.original_id WHERE a.kind = %s AND a.object_id IN ($in)", $kind, $kind ), ARRAY_A );
	// phpcs:enable
	$groups = array();
	foreach ( (array) $rows as $row ) {
		$row = array_merge( $row, array_map( 'intval', array_diff_key( $row, array( 'language' => 1, 'mode' => 1 ) ) ) );
		$groups[ $row['original_id'] ][ $row['language'] ] = $row;
	}
	foreach ( $groups as $original => $links ) {
		foreach ( array_merge( array( $original ), array_column( $links, 'object_id' ) ) as $id ) {
			$found[ $id ] = array(
				'original' => $original,
				'links'    => $links,
			);
		}
	}
	foreach ( $found as $id => $group ) {
		wp_cache_set(
			$kind . $id,
			$group ? $group : array(
				'original' => $id,
				'links'    => array(),
			),
			'openplug_translations'
		);
	}
	return array_keys( $found );
}

/**
 * Original and translations of a post or a term, whichever of them it is.
 *
 * @param int    $id   ID.
 * @param string $kind post or term.
 * @return array{original:int,links:array[]} Links by language: original_id, object_id, mode, total, missing, changed, waiting, unread.
 */
function group_of( $id, $kind = 'post' ) {
	$id    = (int) $id;
	$group = wp_cache_get( $kind . $id, 'openplug_translations' );
	if ( false === $group ) {
		prime( array( $id ), $kind );
		$group = wp_cache_get( $kind . $id, 'openplug_translations' );
	}
	return is_array( $group ) ? $group : array(
		'original' => $id,
		'links'    => array(),
	);
}

/**
 * Forgets what the cache knows of a group.
 *
 * @param array  $group Group.
 * @param string $kind  post or term.
 */
function forget_group( array $group, $kind = 'post' ) {
	foreach ( array_merge( array( $group['original'] ), array_column( $group['links'], 'object_id' ) ) as $id ) {
		wp_cache_delete( $kind . $id, 'openplug_translations' );
	}
}

/**
 * The same post or term in every language, itself included.
 *
 * @param int    $id   ID.
 * @param string $kind post or term.
 * @return int[] Code => ID.
 */
function versions_of( $id, $kind = 'post' ) {
	$group = group_of( $id, $kind );
	$all   = array();
	if ( 'term' === $kind ? get_term( $group['original'] ) instanceof \WP_Term : get_post( $group['original'] ) ) {
		$all[ language_of_object( $group['original'], $kind ) ] = $group['original'];
	}
	foreach ( $group['links'] as $code => $link ) {
		$all[ $code ] = $link['object_id'];
	}
	return $all;
}

/**
 * A post or a term in one language.
 *
 * @param int    $id   ID.
 * @param string $code Language.
 * @param string $kind post or term.
 * @return int ID, or 0 when there is none.
 */
function version_in( $id, $code, $kind = 'post' ) {
	$all = versions_of( $id, $kind );
	return isset( $all[ $code ] ) ? $all[ $code ] : 0;
}

/**
 * Versions of a post that who is looking can open.
 *
 * @param int $id Post ID.
 * @return int[] Code => post ID, in the order of the languages.
 */
function open_versions( $id ) {
	$all  = versions_of( $id );
	$open = array();
	foreach ( visible_languages() as $code ) {
		if ( isset( $all[ $code ] ) && 'publish' === get_post_status( $all[ $code ] ) ) {
			$open[ $code ] = $all[ $code ];
		}
	}
	return $open;
}

/**
 * One link, with its sentences.
 *
 * @param int    $original ID of the original.
 * @param string $code     Language.
 * @param string $kind     post or term.
 * @return array|null
 */
function read_link( $original, $code, $kind = 'post' ) {
	global $wpdb;
	$table = links_table();
	// phpcs:ignore WordPress.DB -- Our table. Read only to write in it.
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE kind = %s AND original_id = %d AND language = %s", $kind, $original, $code ), ARRAY_A );
	if ( ! $row ) {
		return null;
	}
	foreach ( array( 'original_id', 'object_id', 'total', 'missing', 'changed', 'waiting', 'unread' ) as $name ) {
		$row[ $name ] = (int) $row[ $name ];
	}
	foreach ( array( 'sentences', 'spare' ) as $name ) {
		$list         = json_decode( (string) $row[ $name ], true );
		$row[ $name ] = is_array( $list ) ? $list : array();
	}
	return $row;
}

/**
 * Writes a link, new or not.
 *
 * @param int    $original ID of the original.
 * @param string $code     Language.
 * @param array  $values   Some of: object_id, mode, sentences, spare, waiting, print.
 * @param string $kind     post or term.
 * @return bool Whether it is written.
 */
function write_link( $original, $code, array $values, $kind = 'post' ) {
	load_work();
	global $wpdb;
	if ( isset( $values['sentences'] ) ) {
		$count   = count_sentences( $values['sentences'] );
		$values += array(
			'total'   => $count['total'],
			'missing' => $count['new'],
			'changed' => $count['changed'],
			'unread'  => $count['unread'],
		);
	}
	foreach ( array( 'sentences', 'spare' ) as $name ) {
		if ( isset( $values[ $name ] ) ) {
			$values[ $name ] = wp_json_encode( $values[ $name ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			if ( false === $values[ $name ] ) {
				return false;
			}
		}
	}
	$values['updated'] = gmdate( 'Y-m-d H:i:s' );
	$where             = array(
		'kind'        => $kind,
		'original_id' => (int) $original,
		'language'    => $code,
	);
	forget_group( group_of( $original, $kind ), $kind );
	$table = links_table();
	// phpcs:disable WordPress.DB -- Our table. The cache is emptied around it.
	if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $table WHERE kind = %s AND original_id = %d AND language = %s", $kind, $original, $code ) ) ) {
		$done = $wpdb->update( $table, $values, $where );
	} else {
		$done = $wpdb->insert( $table, $where + $values );
	}
	// phpcs:enable
	forget_group( group_of( $original, $kind ), $kind );
	if ( 'post' === $kind && $done && ! empty( $values['object_id'] ) ) {
		write_reference( $original, $code, (int) $values['object_id'] );
	}
	return false !== $done;
}

/**
 * Forgets a link. The post or the term stays, in its language.
 *
 * @param int    $object ID of the translation.
 * @param string $kind   post or term.
 */
function delete_link( $object, $kind = 'post' ) {
	global $wpdb;
	$group = group_of( $object, $kind );
	$wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The cache is emptied below.
		links_table(),
		array(
			'kind'      => $kind,
			'object_id' => (int) $object,
		)
	);
	forget_group( $group, $kind );
}

/**
 * Something is deleted for good. A translation leaves its group. An original leaves its translations together, each
 * on its own from now on: they lose nothing.
 *
 * @param int    $id   ID.
 * @param string $kind post or term.
 */
function on_deleted( $id, $kind ) {
	global $wpdb;
	if ( ! get_option( 'openplug_translations_db' ) ) {
		return;
	}
	$group = group_of( $id, $kind );
	if ( ! $group['links'] ) {
		return;
	}
	if ( $group['original'] === (int) $id ) {
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The cache is emptied below.
			links_table(),
			array( 'mode' => 'own' ),
			array(
				'kind'        => $kind,
				'original_id' => (int) $id,
			)
		);
		forget_group( $group, $kind );
	} else {
		delete_link( $id, $kind );
	}
}
add_action(
	'deleted_post',
	static function ( $id ) {
		on_deleted( $id, 'post' );
	},
	5
);
add_action(
	'delete_term',
	static function ( $id, $tt_id, $taxonomy ) {
		if ( TERM_TAXONOMY !== $taxonomy && TAXONOMY !== $taxonomy ) {
			on_deleted( $id, 'term' );
			wp_delete_object_term_relationships( $id, TERM_TAXONOMY );
			wp_cache_delete( $id, TERM_TAXONOMY . '_relationships' );
		}
	},
	10,
	3
);
