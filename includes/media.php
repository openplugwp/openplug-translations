<?php
/**
 * Pictures and files: their texts in each language, and another file for one language.
 *
 * The Media Library stays one. Who sees a picture on a translated visit reads its texts in that language, wherever the
 * theme shows it; and a picture with words in it, or a PDF, can have another file that takes its place there.
 *
 * In the table of the texts each one has a name made of a letter and the ID, so that those of many pictures are found
 * with one question.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * Option, read at every visit: language => texts (how many there are) and files (file => the one that takes its place).
 */
const MEDIA = 'openplug_translations_media';

/**
 * What a file has to translate, and the letter of each in the table.
 */
const MEDIA_FIELDS = array(
	'alt'         => 'a',
	'caption'     => 'c',
	'description' => 'd',
	'title'       => 't',
	'file'        => 'f',
);

/**
 * Name of a text of a file in the table.
 *
 * @param int    $id    Attachment.
 * @param string $field One of MEDIA_FIELDS.
 * @return string
 */
function media_print( $id, $field ) {
	return sprintf( '%s%015d', MEDIA_FIELDS[ $field ], $id );
}

/**
 * What there is in a language.
 *
 * @param string $code Code.
 * @return array{texts:int,files:int[]}
 */
function media_known( $code ) {
	$all = get_option( MEDIA, array() );
	return ( is_array( $all ) && isset( $all[ $code ] ) ? (array) $all[ $code ] : array() ) + array(
		'texts' => 0,
		'files' => array(),
	);
}

/**
 * Takes note of it, after something was saved.
 *
 * @param string $code Code.
 * @param int[]  $ids  Files that changed.
 */
function refresh_media( $code, array $ids = array() ) {
	global $wpdb;
	$table = texts_table();
	$all   = get_option( MEDIA, array() );
	$all   = is_array( $all ) ? $all : array();
	// phpcs:disable WordPress.DB -- Our table, when texts are saved.
	$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE language = %s AND place = 'media' AND print < 'f' AND translation <> ''", $code ) ) + (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE language = %s AND place = 'media' AND print >= 't' AND translation <> ''", $code ) );
	$files = array();
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT print, translation FROM $table WHERE language = %s AND place = 'media' AND print LIKE %s", $code, 'f%' ) ) as $row ) {
		$files[ (int) substr( $row->print, 1 ) ] = (int) $row->translation;
	}
	// phpcs:enable
	$files = array_filter( $files );
	if ( $count || $files ) {
		$all[ $code ] = array(
			'texts' => $count,
			'files' => $files,
		);
	} else {
		unset( $all[ $code ] );
	}
	update_option( MEDIA, $all, true );
	wp_cache_delete( 'media-' . $code . '-all', 'openplug_translations' );
	wp_cache_delete( 'media-addresses-' . $code, 'openplug_translations' );
	foreach ( array_unique( array_map( __NAMESPACE__ . '\\media_block', $ids ) ) as $block ) {
		wp_cache_delete( 'media-' . $code . '-' . $block, 'openplug_translations' );
	}
	texts_changed( $code );
}

/**
 * Files are loaded together with those near them, when there are too many to load them all.
 *
 * @param int $id Attachment.
 * @return int
 */
function media_block( $id ) {
	return (int) floor( $id / 500 );
}

/**
 * Texts of a file in a language. The first file of a visit loads those of the others.
 *
 * @param int    $id   Attachment.
 * @param string $code Language.
 * @return string[] Field => text, only those there are.
 */
function media_texts( $id, $code ) {
	global $wpdb;
	static $kept = array();
	$count = media_known( $code )['texts'];
	if ( ! $count || $id < 1 ) {
		return array();
	}
	$block = $count > 3000 ? media_block( $id ) : 'all';
	$name  = 'media-' . $code . '-' . $block;
	if ( ! isset( $kept[ $name ] ) ) {
		$texts = wp_cache_get( $name, 'openplug_translations' );
		if ( ! is_array( $texts ) ) {
			$texts  = array();
			$table  = texts_table();
			$fields = array_flip( MEDIA_FIELDS );
			$where  = '';
			if ( 'all' !== $block ) {
				$parts = array();
				foreach ( array( 'alt', 'caption', 'description', 'title' ) as $field ) {
					$parts[] = $wpdb->prepare( 'print BETWEEN %s AND %s', media_print( $block * 500, $field ), media_print( $block * 500 + 499, $field ) );
				}
				$where = ' AND ( ' . implode( ' OR ', $parts ) . ' )';
			}
			// phpcs:ignore WordPress.DB -- Our table, on its key. Prepared above, and kept in the cache.
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT print, translation FROM $table WHERE language = %s AND place = 'media' AND translation <> ''", $code ) . $where ) as $row ) {
				if ( isset( $fields[ $row->print[0] ] ) ) {
					$texts[ (int) substr( $row->print, 1 ) ][ $fields[ $row->print[0] ] ] = $row->translation;
				}
			}
			wp_cache_set( $name, $texts, 'openplug_translations' );
		}
		$kept[ $name ] = $texts;
	}
	return isset( $kept[ $name ][ $id ] ) ? $kept[ $name ][ $id ] : array();
}

/**
 * The file that takes the place of another on this visit.
 *
 * @param int       $id    Attachment.
 * @param bool|null $quiet Whether to answer nothing for a moment, while we ask WordPress for the files as they are.
 * @return int 0 when there is none.
 */
function media_in_place( $id, $quiet = null ) {
	static $off = false;
	if ( null !== $quiet ) {
		$off = $quiet;
		return 0;
	}
	$files = $off || ! is_translated_visit() ? array() : media_known( visit_language() )['files'];
	return isset( $files[ $id ] ) ? (int) $files[ $id ] : 0;
}

/**
 * Asks WordPress something about the file that takes the place of another.
 *
 * @param mixed    $value What there is for the original.
 * @param int      $id    Original.
 * @param callable $ask   Gets the other ID.
 * @return mixed
 */
function from_other_file( $value, $id, $ask ) {
	$other = media_in_place( (int) $id );
	if ( ! $other || 'attachment' !== get_post_type( $other ) ) {
		return $value;
	}
	media_in_place( 0, true );
	try {
		$new = $ask( $other );
	} finally {
		media_in_place( 0, false );
	}
	return $new ? $new : $value;
}

/**
 * Alternative text in the language of the visit, for whoever reads it: WordPress, its blocks, or a theme that asks for the
 * field.
 *
 * @param mixed  $value  What somebody else has already answered.
 * @param int    $id     Post ID.
 * @param string $key    Name of the field.
 * @return mixed
 */
function visit_alt( $value, $id, $key ) {
	if ( '_wp_attachment_image_alt' !== $key || null !== $value ) {
		return $value;
	}
	$texts = media_texts( (int) $id, visit_language() );
	if ( isset( $texts['alt'] ) ) {
		return array( $texts['alt'] );
	}
	$alt = from_other_file(
		'',
		(int) $id,
		static function ( $other ) {
			return get_post_meta( $other, '_wp_attachment_image_alt', true );
		}
	);
	return is_string( $alt ) && '' !== $alt ? array( $alt ) : $value;
}

/**
 * Files of a list, such as a gallery, with their texts in the language of the visit.
 *
 * @param \WP_Post[] $posts Posts.
 * @return \WP_Post[]
 */
function visit_media_posts( $posts ) {
	$fields = array(
		'title'       => 'post_title',
		'caption'     => 'post_excerpt',
		'description' => 'post_content',
	);
	foreach ( is_array( $posts ) ? $posts : array() as $number => $post ) {
		if ( ! $post instanceof \WP_Post || 'attachment' !== $post->post_type ) {
			continue;
		}
		$texts = array_intersect_key( media_texts( $post->ID, visit_language() ), $fields );
		if ( ! $texts ) {
			continue;
		}
		wp_cache_add( $post->ID, $post, 'posts' ); // The one in the cache stays as it is, also for the other languages.
		$posts[ $number ] = clone $post;
		foreach ( $texts as $field => $text ) {
			$posts[ $number ]->{$fields[ $field ]} = $text;
		}
	}
	return $posts;
}

/**
 * Addresses of the files that have another in their place, with the new ones: for what is written in the pages.
 *
 * @param string $code Language.
 * @return string[] Address => address, both without https:.
 */
function media_addresses( $code ) {
	static $kept = array();
	if ( isset( $kept[ $code ] ) ) {
		return $kept[ $code ];
	}
	$all = wp_cache_get( 'media-addresses-' . $code, 'openplug_translations' );
	if ( ! is_array( $all ) ) {
		$all   = array();
		$files = media_known( $code )['files'];
		_prime_post_caches( array_merge( array_keys( $files ), array_values( $files ) ), false, true );
		media_in_place( 0, true );
		$sizes = static function ( $id ) {
			$url = preg_replace( '~^https?:~', '', (string) wp_get_attachment_url( $id ) );
			if ( '' === $url ) {
				return array();
			}
			$found = array( 'full' => $url );
			$about = wp_get_attachment_metadata( $id );
			foreach ( is_array( $about ) && ! empty( $about['sizes'] ) && is_array( $about['sizes'] ) ? $about['sizes'] : array() as $size => $one ) {
				if ( ! empty( $one['file'] ) ) {
					$found[ $size ] = dirname( $url ) . '/' . $one['file'];
				}
			}
			if ( is_array( $about ) && ! empty( $about['original_image'] ) ) {
				$found['original'] = dirname( $url ) . '/' . $about['original_image'];
			}
			return $found;
		};
		foreach ( $files as $id => $other ) {
			$into = $sizes( $other );
			foreach ( $into ? $sizes( $id ) : array() as $size => $url ) {
				$all[ $url ] = isset( $into[ $size ] ) ? $into[ $size ] : $into['full'];
			}
		}
		media_in_place( 0, false );
		wp_cache_set( 'media-addresses-' . $code, $all, 'openplug_translations' );
	}
	$kept[ $code ] = $all;
	return $all;
}

/**
 * Pictures and links to files written in a page lead to the file of the language.
 *
 * @param string $html Content.
 * @return string
 */
function visit_media_links( $html ) {
	return is_string( $html ) && preg_match( '~<(?:img|a|source|video|audio|object|iframe|div)\s~i', $html ) ? strtr( $html, media_addresses( visit_language() ) ) : $html;
}

/**
 * Saves the texts of a file in a language, or the file that takes its place there. An empty text takes it away.
 *
 * @param int      $id     Attachment.
 * @param string[] $fields Field => text. "file" is an ID. "main" is the alternative text in the main language.
 * @param string   $code   Language.
 * @param string   $by     Who wrote it: empty for a person, service or ai.
 * @return true|\WP_Error
 */
function save_media( $id, array $fields, $code, $by = '' ) {
	load_work();
	global $wpdb;
	$post = get_post( $id );
	if ( ! $post || 'attachment' !== $post->post_type || ! isset( other_languages()[ $code ] ) ) {
		return new \WP_Error( 'openplug_media', __( 'This file is not in the Media Library any more. Nothing was saved.', 'openplug-translations' ) );
	}
	if ( ! current_user_can( 'edit_post', $id ) || ! can_translate_texts() ) {
		return new \WP_Error( 'openplug_forbidden', __( 'You are not allowed to change this file. Nothing was saved.', 'openplug-translations' ) );
	}
	if ( isset( $fields['main'] ) ) {
		update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( sanitize_text_field( $fields['main'] ) ) );
	}
	$now = media_originals( $post );
	foreach ( array_intersect_key( $fields, MEDIA_FIELDS ) as $field => $text ) {
		$text = trim( (string) wp_check_invalid_utf8( (string) $text ) );
		if ( 'file' === $field ) {
			$other = (int) $text;
			$text  = $other ? (string) $other : '';
			if ( $other && ( $other === (int) $id || 'attachment' !== get_post_type( $other ) ) ) {
				return new \WP_Error( 'openplug_media', __( 'Choose another file of the Media Library. This one was not changed.', 'openplug-translations' ) );
			}
			if ( $other && strtok( (string) get_post_mime_type( $other ), '/' ) !== strtok( (string) $post->post_mime_type, '/' ) ) {
				return new \WP_Error( 'openplug_media', __( 'The other file must be of the same kind: a picture for a picture, a document for a document. This one was not changed.', 'openplug-translations' ) );
			}
		} else {
			$text = in_array( $field, array( 'alt', 'title' ), true ) ? sanitize_text_field( $text ) : wp_kses_post( $text );
		}
		$key = array(
			'language' => $code,
			'place'    => 'media',
			'print'    => media_print( $id, $field ),
		);
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Our table. The cache is emptied by refresh_media().
		$done = '' === $text ? $wpdb->delete( texts_table(), $key ) : $wpdb->replace(
			texts_table(),
			$key + array(
				'original'    => 'file' === $field ? '' : $now[ $field ],
				'translation' => $text,
				'made_by'     => 'file' === $field ? '' : $by,
			)
		);
		// phpcs:enable
		if ( false === $done ) {
			return save_failed();
		}
	}
	return true;
}

/**
 * Texts of a file in the main language.
 *
 * @param \WP_Post $post Attachment.
 * @return string[] Field => text.
 */
function media_originals( $post ) {
	return array(
		'alt'         => (string) get_post_meta( $post->ID, '_wp_attachment_image_alt', true ),
		'caption'     => $post->post_excerpt,
		'description' => $post->post_content,
		'title'       => $post->post_title,
	);
}

/**
 * Names of the texts of a file.
 *
 * @return string[]
 */
function media_labels() {
	return array(
		'alt'         => __( 'Alternative text', 'openplug-translations' ),
		'caption'     => __( 'Caption', 'openplug-translations' ),
		'description' => __( 'Description', 'openplug-translations' ),
		'title'       => __( 'Title', 'openplug-translations' ),
	);
}

/**
 * Files that a page shows, looked for in the pages, in the featured pictures and in the custom fields. Kept for an hour.
 *
 * @return int[]
 */
function used_media() {
	global $wpdb;
	$found = get_transient( 'openplug_translations_used' );
	if ( is_array( $found ) ) {
		return $found;
	}
	$found = array();
	// phpcs:disable WordPress.DB -- Only when somebody asks for this list, and kept for an hour.
	foreach ( $wpdb->get_col( "SELECT DISTINCT m.meta_value FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_status = 'publish' WHERE m.meta_key IN ('_thumbnail_id', '_product_image_gallery')" ) as $value ) {
		foreach ( wp_parse_id_list( $value ) as $id ) {
			$found[ $id ] = true;
		}
	}
	// Custom fields that hold a picture are known by its number, and have a companion with the same name after "_".
	foreach ( $wpdb->get_col( "SELECT DISTINCT m.meta_value FROM {$wpdb->postmeta} m JOIN {$wpdb->postmeta} f ON f.post_id = m.post_id AND f.meta_key = CONCAT( '_', m.meta_key ) AND f.meta_value LIKE 'field\_%' WHERE m.meta_value REGEXP '^[0-9]{1,10}$'" ) as $value ) {
		$found[ (int) $value ] = true;
	}
	$last = 0;
	do {
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_content FROM {$wpdb->posts} WHERE ID > %d AND post_status = 'publish' AND post_type NOT IN ('revision', 'attachment', 'nav_menu_item') AND ( post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s ) ORDER BY ID LIMIT 200", $last, '%wp-image-%', '%<!-- wp:%', '%[gallery%' ) );
		foreach ( (array) $rows as $row ) {
			$last = (int) $row->ID;
			preg_match_all( '~wp-image-(\d+)|"(?:id|mediaId|ref|image|picture|[\w-]*_?(?:image|img|picture|photo|immagine|foto|logo|icon)[\w-]*)":"?(\d+)\b~i', $row->post_content, $all );
			foreach ( array_merge( $all[1], $all[2] ) as $id ) {
				$found[ (int) $id ] = true;
			}
			if ( preg_match_all( '~"ids":\[([\d,\s"]+)\]|\[gallery[^\]]*\bids=["\']?([\d,\s]+)~', $row->post_content, $all ) ) {
				foreach ( array_merge( $all[1], $all[2] ) as $list ) {
					foreach ( wp_parse_id_list( str_replace( '"', '', $list ) ) as $id ) {
						$found[ $id ] = true;
					}
				}
			}
		}
	} while ( $rows && 200 === count( $rows ) );
	// phpcs:enable
	unset( $found[0] );
	$found = array_keys( $found );
	set_transient( 'openplug_translations_used', $found, HOUR_IN_SECONDS );
	return $found;
}

/**
 * Files to translate, with the state of each.
 *
 * @param string $code Language.
 * @param array  $args As text_lines(). show can also be noalt: used on a page, without an alternative text in the main language.
 * @return array As text_lines().
 */
function media_lines( $code, array $args ) {
	global $wpdb;
	$table = texts_table();
	$join  = '';
	$names = '';
	$tests = array(
		'missing' => array(),
		'changed' => array(),
		'unread'  => array(),
	);
	$from  = array(
		'alt'         => 'm.alt',
		'caption'     => 'm.post_excerpt',
		'description' => 'm.post_content',
		'title'       => 'm.post_title',
	);
	$find  = array();
	$like  = '%' . $wpdb->esc_like( $args['search'] ) . '%';
	foreach ( $from as $field => $column ) {
		$as     = 't' . MEDIA_FIELDS[ $field ];
		$join  .= $wpdb->prepare( " LEFT JOIN $table $as ON $as.language = %s AND $as.place = 'media' AND $as.print = CONCAT( %s, LPAD( m.ID, 15, '0' ) )", $code, MEDIA_FIELDS[ $field ] ); // phpcs:ignore WordPress.DB -- Names made here.
		$names .= ", $as.translation AS {$field}_t, $as.original AS {$field}_o, $as.made_by AS {$field}_b";
		if ( 'title' !== $field ) {
			$tests['missing'][] = "( $column <> '' AND COALESCE( $as.translation, '' ) = '' )";
		}
		$tests['changed'][] = "( $as.translation <> '' AND BINARY $as.original <> BINARY $column )";
		$tests['unread'][]  = "( $as.made_by <> '' )";
		$find[]             = $wpdb->prepare( "$column LIKE %s OR $as.translation LIKE %s", $like, $like ); // phpcs:ignore WordPress.DB -- The same.
	}
	$state = "CASE WHEN m.alt = '' AND m.post_excerpt = '' AND m.post_content = '' AND ta.id IS NULL THEN 'none'";
	foreach ( $tests as $name => $test ) {
		$state .= " WHEN COALESCE( " . implode( ' OR ', $test ) . ", 0 ) THEN '$name'";
	}
	$state .= " ELSE 'ready' END";
	$where  = "a.post_type = 'attachment' AND a.post_status IN ('inherit', 'private')";
	if ( in_array( $args['group'], array( 'image', 'other' ), true ) ) {
		$where .= 'image' === $args['group'] ? " AND a.post_mime_type LIKE 'image/%'" : " AND a.post_mime_type NOT LIKE 'image/%'";
	}
	if ( ! empty( $args['ids'] ) ) {
		$where .= ' AND a.ID IN (' . implode( ',', array_map( 'intval', $args['ids'] ) ) . ')';
	}
	$inner = "SELECT m.*, $state AS state$names FROM ( SELECT a.ID, a.post_title, a.post_excerpt, a.post_content, a.post_mime_type, COALESCE( ( SELECT p.meta_value FROM {$wpdb->postmeta} p WHERE p.post_id = a.ID AND p.meta_key = '_wp_attachment_image_alt' LIMIT 1 ), '' ) AS alt FROM {$wpdb->posts} a WHERE $where ) m$join" . ( '' === $args['search'] ? '' : ' WHERE ( ' . implode( ' OR ', $find ) . ' )' );
	// phpcs:disable WordPress.DB -- In the dashboard. Each value is prepared above.
	$counts = array_map( 'intval', wp_list_pluck( (array) $wpdb->get_results( "SELECT x.state, COUNT(*) AS many FROM ( $inner ) x GROUP BY x.state", OBJECT_K ), 'many' ) );
	$only   = states_shown( $args['show'] );
	$used   = '';
	if ( 'noalt' === $args['show'] ) {
		$ids  = used_media();
		$used = " WHERE x.alt = '' AND x.post_mime_type LIKE 'image/%' AND x.ID IN (" . ( $ids ? implode( ',', array_map( 'intval', $ids ) ) : '0' ) . ')';
		$counts['noalt'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM ( $inner ) x$used" );
	} elseif ( $only ) {
		$used = " WHERE x.state IN ('" . implode( "','", $only ) . "')";
	}
	$rows = $args['limit'] ? $wpdb->get_results( "SELECT x.* FROM ( $inner ) x$used ORDER BY x.ID DESC LIMIT " . (int) $args['offset'] . ', ' . (int) $args['limit'] ) : array();
	// phpcs:enable
	$files  = media_known( $code )['files'];
	$labels = media_labels();
	$lines  = array();
	_prime_post_caches( array_merge( array_map( 'intval', wp_list_pluck( (array) $rows, 'ID' ) ), array_values( $files ) ), false, true );
	foreach ( (array) $rows as $row ) {
		$id     = (int) $row->ID;
		$image  = 0 === strpos( $row->post_mime_type, 'image/' );
		$fields = array();
		foreach ( array(
			'alt'         => $row->alt,
			'caption'     => $row->post_excerpt,
			'description' => $row->post_content,
			'title'       => $row->post_title,
		) as $field => $original ) {
			$value = (string) $row->{$field . '_t'};
			if ( ( '' === $original && '' === $value && ! ( 'alt' === $field && $image ) ) || ( 'alt' === $field && ! $image ) ) {
				continue;
			}
			$fields[] = array(
				'key'      => 'media:' . $id . ':' . $field,
				'label'    => $labels[ $field ],
				'original' => $original,
				'value'    => $value,
				'was'      => '' !== $value && $row->{$field . '_o'} !== $original ? (string) $row->{$field . '_o'} : '',
				'main'     => 'alt' === $field && '' === $original ? 'media:' . $id . ':main' : '',
				'quiet'    => 'title' === $field,
			);
		}
		$lines[] = array(
			'key'    => 'media:' . $id,
			'where'  => __( 'Pictures and files', 'openplug-translations' ),
			'label'  => wp_basename( (string) get_attached_file( $id ) ),
			'state'  => $row->state,
			'fields' => $fields,
			'media'  => $id,
			'other'  => isset( $files[ $id ] ) ? $files[ $id ] : 0,
			'link'   => (string) get_edit_post_link( $id, 'raw' ),
		);
	}
	$total = array_sum( array_diff_key( $counts, array( 'noalt' => 0 ) ) );
	return array(
		'lines'  => $lines,
		'counts' => $counts,
		'total'  => $total,
		'found'  => 'noalt' === $args['show'] ? $counts['noalt'] : ( $only ? array_sum( array_intersect_key( $counts, array_flip( $only ) ) ) : $total ),
	);
}

/**
 * The actions about pictures and files, together with those about the texts of the site, where their texts are.
 *
 * @param array $language See abilities.php.
 * @return array[]
 */
function media_actions( array $language ) {
	$file = array(
		'type'        => 'integer',
		'minimum'     => 1,
		'description' => 'ID of the picture or file in the Media Library, from read-site-texts with part: media.',
	);
	return text_actions( $language ) + array(
		'use-other-file' => array(
			'label'       => __( 'Use another file in one language', 'openplug-translations' ),
			'told'        => __( 'File of a language changed', 'openplug-translations' ),
			'description' => 'For a picture with words in it, or a PDF: on the pages of that language another file of the Media Library takes its place, wherever it is shown. The pages are not changed. Upload the other file first.',
			'kind'        => 'change',
			'capability'  => texts_capability(),
			'input'       => array(
				'file'     => $file,
				'language' => $language,
				'other'    => array(
					'type'        => 'integer',
					'minimum'     => 0,
					'description' => 'ID of the file that takes its place. 0: none, the original comes back.',
				),
			),
			'required'    => array( 'file', 'language', 'other' ),
			'returns'     => 'done, and undo.',
			'run'         => static function ( $input ) {
				$known = known_code( $input['language'] );
				if ( is_wp_error( $known ) ) {
					return $known;
				}
				$files = media_known( $input['language'] )['files'];
				$done  = save_media( $input['file'], array( 'file' => $input['other'] ? (string) $input['other'] : '' ), $input['language'] );
				if ( is_wp_error( $done ) ) {
					return $done;
				}
				refresh_media( $input['language'], array( $input['file'] ) );
				return array(
					'done' => true,
					'undo' => array(
						'action' => 'openplug-translations/use-other-file',
						'input'  => array( 'other' => isset( $files[ $input['file'] ] ) ? $files[ $input['file'] ] : 0 ) + $input,
					),
				);
			},
		),
	);
}

/**
 * A file is deleted: its texts go with it, and it takes no place any more.
 *
 * @param int $id Attachment.
 */
function forget_media( $id ) {
	global $wpdb;
	$all = get_option( MEDIA, array() );
	if ( ! is_array( $all ) || ! $all || ! has_strings() ) {
		return;
	}
	$table  = texts_table();
	$prints = array();
	foreach ( array_keys( MEDIA_FIELDS ) as $field ) {
		$prints[] = media_print( $id, $field );
	}
	foreach ( array_map( 'strval', array_keys( $all ) ) as $code ) {
		// phpcs:ignore WordPress.DB -- Our table, when a file is deleted.
		$gone = $wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE language = %s AND place = 'media' AND ( print IN (%s, %s, %s, %s, %s) OR ( print LIKE %s AND translation = %s ) )", array_merge( array( $code ), $prints, array( 'f%', (string) $id ) ) ) );
		$gone && refresh_media( $code, array( $id ) );
	}
}

/**
 * On a translated visit.
 */
function start_media() {
	$known = media_known( visit_language() );
	if ( $known['texts'] || $known['files'] ) {
		add_filter( 'get_post_metadata', __NAMESPACE__ . '\\visit_alt', 10, 3 );
	}
	if ( $known['texts'] ) {
		add_filter( 'the_posts', __NAMESPACE__ . '\\visit_media_posts', 20 );
		add_action(
			'pre_get_posts',
			static function ( $query ) {
				if ( array( 'attachment' ) === array_values( (array) $query->get( 'post_type' ) ) ) {
					$query->set( 'suppress_filters', false ); // A gallery asks for its pictures without letting anybody know.
				}
			},
			100
		);
		add_filter(
			'wp_get_attachment_caption',
			static function ( $text, $id ) {
				$own = media_texts( (int) $id, visit_language() );
				return isset( $own['caption'] ) ? $own['caption'] : $text;
			},
			10,
			2
		);
		add_filter(
			'the_title',
			static function ( $text, $id = 0 ) {
				$own = is_numeric( $id ) && $id ? media_texts( (int) $id, visit_language() ) : array();
				return isset( $own['title'] ) ? $own['title'] : $text;
			},
			1,
			2
		);
		add_filter(
			'acf/load_attachment',
			static function ( $about ) {
				$own = is_array( $about ) && isset( $about['ID'] ) ? media_texts( (int) $about['ID'], visit_language() ) : array();
				return $own ? array_merge( $about, array_intersect_key( $own, array_flip( array( 'alt', 'title', 'caption', 'description' ) ) ) ) : $about;
			},
			20
		);
	}
	if ( ! $known['files'] ) {
		return;
	}
	add_filter(
		'image_downsize',
		static function ( $value, $id, $size ) {
			return $value ? $value : from_other_file(
				$value,
				$id,
				static function ( $other ) use ( $size ) {
					return image_downsize( $other, $size );
				}
			);
		},
		5,
		3
	);
	foreach ( array( 'wp_get_attachment_url', 'wp_get_attachment_metadata', 'get_attached_file' ) as $name ) {
		add_filter(
			$name,
			static function ( $value, $id ) use ( $name ) {
				return from_other_file( $value, $id, $name );
			},
			5,
			2
		);
	}
	// At 11: after the blocks are made, and before WordPress adds the other sizes of the pictures.
	foreach ( array( 'the_content', 'widget_text_content', 'widget_block_content' ) as $hook ) {
		add_filter( $hook, __NAMESPACE__ . '\\visit_media_links', 11 );
	}
	foreach ( array( 'image', 'gallery', 'cover', 'media-text', 'file', 'video', 'audio', 'button' ) as $block ) {
		add_filter( 'render_block_core/' . $block, __NAMESPACE__ . '\\visit_media_links', 11 );
	}
}

if ( is_active() ) {
	is_translated_visit() && start_media();
	add_action( 'delete_attachment', __NAMESPACE__ . '\\forget_media' );
}
