<?php
/**
 * Brings in the languages of a site made with another plugin: a look that changes nothing, the import in small steps,
 * a check of the addresses, and the way back.
 *
 * It writes only what is ours: the languages, which page is the translation of which, their sentences. The pages are not
 * touched, and the data of the other plugin is only read. Before each thing is written, a line of our own table says how
 * it was: "Undo the import" reads them from the last to the first.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/import-source.php';
require_once __DIR__ . '/import-pairs.php';

/**
 * Name of the import in the options and among the scheduled events.
 */
const IMPORT = 'openplug_translations_import';

/**
 * The steps of the import, in order.
 */
const IMPORT_STEPS = array( 'languages', 'terms', 'posts', 'menus', 'texts', 'options', 'pairs', 'finish' );

/**
 * The import, if there is one.
 *
 * @return array|null phase (look, looked, work, imported, check, checked, done, undo, undone), stopped, step, at, source, facts, count, notes, backup, loose, off (plugins we turned off), user, tries, error.
 */
function import_state() {
	$state = get_option( IMPORT );
	return is_array( $state ) && isset( $state['phase'], $state['source'] ) ? $state : null;
}

/**
 * Whether it is doing something by itself.
 *
 * @param array|null $state State.
 * @return bool
 */
function is_importing( $state ) {
	return $state && ! $state['stopped'] && in_array( $state['phase'], array( 'look', 'work', 'check', 'undo' ), true );
}

/**
 * Writes the state, and asks WordPress to go on with it if it is not finished.
 *
 * @param array $state State.
 */
function save_import( array $state ) {
	update_option( IMPORT, $state, false );
	if ( ! is_importing( $state ) ) {
		wp_clear_scheduled_hook( IMPORT );
	} elseif ( ! wp_next_scheduled( IMPORT ) ) {
		wp_schedule_single_event( time() + MINUTE_IN_SECONDS, IMPORT );
	}
}

/**
 * Begins one of the phases.
 *
 * @param string $phase look, work, check or undo.
 * @param array  $more  Other values of the state.
 */
function start_import( $phase, array $more = array() ) {
	$state = import_state();
	delete_option( IMPORT . '_stop' );
	save_import(
		array(
			'phase'   => $phase,
			'stopped' => 0,
			'step'    => 0,
			'at'      => 0,
			'tries'   => 0,
			'error'   => '',
			'user'    => get_current_user_id(),
		) + $more + ( $state ? $state : array(
			'source' => '',
			'facts'  => array(),
			'count'  => array(),
			'notes'  => array(),
			'backup' => 0,
			'loose'  => 0,
			'off'    => array(),
		) )
	);
}

/*
 * The notes: what was written and how it was before, the addresses, and the pages that stay on their own.
 */

/**
 * Makes the table of the notes. It lives only as long as the import can be undone.
 *
 * @return bool
 */
function install_import() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$table = table_of( 'import' );
	dbDelta(
		"CREATE TABLE $table (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			step varchar(10) NOT NULL,
			name varchar(190) NOT NULL DEFAULT '',
			object bigint(20) unsigned NOT NULL DEFAULT 0,
			value longtext NULL,
			PRIMARY KEY  (id),
			KEY step (step,id),
			KEY object (object)
		) {$wpdb->get_charset_collate()};"
	);
	return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table; // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- has_table() remembers the one there was before.
}

/**
 * Writes a note.
 *
 * @param string $step   undo, address or alone.
 * @param string $name   What it is about.
 * @param int    $object ID, or 0.
 * @param mixed  $value  What to remember.
 * @return bool
 */
function note( $step, $name, $object = 0, $value = null ) {
	global $wpdb;
	return (bool) $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table.
		table_of( 'import' ),
		array(
			'step'   => $step,
			'name'   => $name,
			'object' => (int) $object,
			'value'  => null === $value ? null : maybe_serialize( $value ),
		)
	);
}

/**
 * Some notes.
 *
 * @param string $step  undo, address or alone.
 * @param int    $after ID after which to begin. Below zero: from the last, going back.
 * @param int    $limit How many.
 * @return array[] id, name, object, value.
 */
function notes( $step, $after, $limit ) {
	global $wpdb;
	$table = table_of( 'import' );
	if ( ! has_table( $table ) ) {
		return array();
	}
	$side = $after < 0 ? 'ORDER BY id DESC' : 'AND id > ' . (int) $after . ' ORDER BY id';
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, name, object, value FROM $table WHERE step = %s $side LIMIT %d", $step, $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB -- Our table.
	foreach ( $rows as $number => $row ) {
		$rows[ $number ] = array(
			'id'     => (int) $row['id'],
			'name'   => $row['name'],
			'object' => (int) $row['object'],
			'value'  => is_serialized( (string) $row['value'] ) ? unserialize( $row['value'], array( 'allowed_classes' => false ) ) : $row['value'], // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- We wrote it, and no object comes out of it.
		);
	}
	return $rows;
}

/**
 * Remembers an option as it is, once, before it is changed.
 *
 * @param string $name Name.
 */
function note_option( $name ) {
	global $wpdb;
	$table = table_of( 'import' );
	// phpcs:disable WordPress.DB -- What is in the database, without the filters of anybody.
	if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $table WHERE step = 'undo' AND name = %s", 'option:' . $name ) ) ) {
		note( 'undo', 'option:' . $name, 0, array( 'was' => $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) ) ) );
	}
	// phpcs:enable
}

/*
 * The look.
 */

/**
 * Types of content that come over.
 *
 * @param array $source See foreign_source().
 * @return string[]
 */
function import_types( array $source ) {
	return array_values( array_intersect( array_unique( array_merge( array_map( 'strval', array_keys( possible_types() ) ), translatable_types() ) ), $source['types'] ) );
}

/**
 * Public taxonomies of the types that come over.
 *
 * @param array $source     See foreign_source().
 * @param bool  $translated Those translated there, or the others.
 * @return string[]
 */
function import_taxonomies( array $source, $translated = true ) {
	$all = array();
	foreach ( import_types( $source ) as $type ) {
		foreach ( get_object_taxonomies( $type, 'objects' ) as $taxonomy ) {
			if ( $taxonomy->public && $taxonomy->show_ui && ! in_array( $taxonomy->name, array( 'post_format', 'language', 'post_translations', 'translation_priority' ), true ) && in_array( $taxonomy->name, $source['taxonomies'], true ) === $translated ) {
				$all[ $taxonomy->name ] = true;
			}
		}
	}
	return array_map( 'strval', array_keys( $all ) );
}

/**
 * Whether a language can have a domain of its own here.
 *
 * @return bool
 */
function has_domains() {
	return '' === domains_problem();
}

/**
 * When the last backup we know of was made.
 *
 * @return int Time, or 0.
 */
function last_backup() {
	$time = 0;
	if ( function_exists( 'OpenPlug\\Backup\\backups' ) && function_exists( 'OpenPlug\\Backup\\newest_whole' ) ) {
		$newest = \OpenPlug\Backup\newest_whole( \OpenPlug\Backup\backups() );
		$time   = $newest && isset( $newest['created'] ) ? (int) $newest['created'] : 0;
	}
	$other = get_option( 'updraft_last_backup' );
	return max( $time, is_array( $other ) && ! empty( $other['success'] ) && isset( $other['backup_time'] ) ? (int) $other['backup_time'] : 0 );
}

/**
 * Name of a type or of a taxonomy, for people.
 *
 * @param string $kind post or term.
 * @param string $name Name.
 * @return string
 */
function kind_label( $kind, $name ) {
	$about = 'term' === $kind ? get_taxonomy( $name ) : get_post_type_object( $name );
	return $about && $about->labels->name ? $about->labels->name : $name;
}

/**
 * Everything there is to say before the import, except the addresses.
 *
 * @param array $source See foreign_source().
 * @return array pages (how many), languages (our code => name), main, in and out (tables), menus, texts, options, calls, warn (state, title, text, stops).
 */
function import_facts( array $source ) {
	global $wpdb;
	$counts = foreign_counts( $source );
	$types  = import_types( $source );
	$taxes  = import_taxonomies( $source );
	$called = FOREIGN[ $source['name'] ];
	$facts  = array(
		'pages'     => 0,
		'languages' => array(),
		'main'      => $source['languages'][ $source['main'] ]['name'],
		'in'        => array(),
		'out'       => array(),
		'menus'     => 0,
		'texts'     => count_foreign_texts( $source ),
		'options'   => count( foreign_options( $source ) ),
		'calls'     => foreign_calls( $source ),
		'warn'      => array(),
	);
	$warn = static function ( $state, $title, $text, $stops = false ) use ( &$facts ) {
		$facts['warn'][] = compact( 'state', 'title', 'text', 'stops' );
	};
	foreach ( $source['languages'] as $code => $language ) {
		if ( '' === $language['code'] ) {
			/* translators: 1: name of a language, 2: its short name. */
			$warn( 'bad', sprintf( __( '%1$s has the short name “%2$s”, which can’t be in an address here', 'openplug-translations' ), $language['name'], $code ), __( 'Give it a short name of two letters in the other plugin, then look again.', 'openplug-translations' ), true );
			continue;
		}
		$facts['languages'][ $language['code'] ] = $language['name'];
	}
	foreach ( array( 'post', 'term' ) as $kind ) {
		foreach ( $counts[ $kind ] as $name => $numbers ) {
			$name   = (string) $name;
			$comes  = in_array( $name, 'post' === $kind ? $types : $taxes, true );
			$others = array_sum( array_diff_key( $numbers, array( $source['main'] => 1 ) ) );
			if ( $comes ) {
				$row = array();
				foreach ( $numbers as $code => $number ) {
					$row[ $source['languages'][ $code ]['code'] ] = $number;
				}
				$facts['in'][]   = array(
					'kind'    => $kind,
					'label'   => kind_label( $kind, $name ),
					'numbers' => $row,
				);
				$facts['pages'] += 'post' === $kind ? array_sum( $numbers ) : 0;
				continue;
			}
			if ( ! $others || in_array( $name, array( 'nav_menu', 'translation_priority', 'polylang_mo' ), true ) ) {
				continue;
			}
			if ( 'attachment' === $name ) {
				$why = __( 'Pictures and files are one for all the languages here. The ones the other plugin made stay in the Media Library.', 'openplug-translations' );
			} elseif ( 'product' === $name || 0 === strpos( $name, 'product_' ) || 0 === strpos( $name, 'pa_' ) || 'shop_coupon' === $name ) {
				$why = __( 'Products are not translated here now. If you want them, turn on Shop in Settings before the import, then look again.', 'openplug-translations' );
			} elseif ( ! ( 'post' === $kind ? post_type_exists( $name ) : taxonomy_exists( $name ) ) ) {
				$why = __( 'What makes it, a theme or a plugin, is not on.', 'openplug-translations' );
			} else {
				$why = __( 'Visitors never open it by itself, or nobody chose to translate it.', 'openplug-translations' );
			}
			$facts['out'][] = array(
				'label'  => kind_label( $kind, $name ),
				'number' => $others,
				'why'    => $why,
			);
		}
	}
	foreach ( foreign_menus( $source ) as $menus ) {
		$facts['menus'] += count( $menus );
	}
	if ( $facts['menus'] > 1 ) {
		$facts['out'][] = array(
			'label'  => __( 'Menus of the other languages', 'openplug-translations' ),
			'number' => max( 0, $facts['menus'] - count( foreign_menus( $source ) ) ),
			'why'    => __( 'Here there is one menu, the one of the main language, and its labels are translated. The others stay where they are, unused.', 'openplug-translations' ),
		);
	}

	// What stops it, or needs attention.
	if ( has_own_links() ) {
		$warn( 'bad', __( 'This plugin already has translations of its own', 'openplug-translations' ), __( 'The import is for a site where it has none: two sets of translations would mix. Nothing can be brought in.', 'openplug-translations' ), true );
	}
	if ( '' !== rival() && foreign_running() !== $source['name'] ) {
		/* translators: %s: file of a plugin. */
		$warn( 'bad', sprintf( __( 'Another plugin for languages is on: %s', 'openplug-translations' ), rival() ), __( 'Its data can’t be read. Turn it off first, if the site does not need it.', 'openplug-translations' ), true );
	}
	foreach ( $source['languages'] as $code => $language ) {
		if ( (string) $code === $source['main'] || '' === $language['code'] ) {
			continue;
		}
		$types_at = posts_at_root() ? "('page', 'post')" : "('page')";
		$taken    = $wpdb->get_var( $wpdb->prepare( "SELECT post_title FROM {$wpdb->posts} WHERE post_name = %s AND post_parent = 0 AND post_status IN ('publish', 'private', 'future') AND post_type IN $types_at LIMIT 1", $language['code'] ) ); // phpcs:ignore WordPress.DB -- One of two texts of ours.
		if ( null !== $taken && 'domains' !== $source['address'] ) {
			/* translators: 1: title of a page, 2: address such as /en/. */
			$warn( 'bad', sprintf( __( 'The page “%1$s” has the address %2$s, which a language needs', 'openplug-translations' ), $taken, '/' . $language['code'] . '/' ), __( 'Give that page another address, then look again.', 'openplug-translations' ), true );
		}
	}
	$stops = count( array_unique( wp_list_pluck( wp_list_filter( $facts['calls'], array( 'stops' => true ) ), 'file' ) ) );
	if ( $stops ) {
		$warn(
			'warning',
			/* translators: 1: number of files, 2: name of a plugin. */
			sprintf( _n( '%1$s file of the theme would stop the site without %2$s', '%1$s files of the theme would stop the site without %2$s', $stops, 'openplug-translations' ), number_format_i18n( $stops ), $called ),
			__( 'They call it without asking whether it is there. Whoever made the theme must change them before you turn the other plugin off. They are in the list below.', 'openplug-translations' )
		);
	}
	$locale = $source['languages'][ $source['main'] ]['locale'];
	if ( ( (string) get_option( 'WPLANG' ) ? (string) get_option( 'WPLANG' ) : 'en_US' ) !== $locale ) {
		if ( 'en_US' === $locale || in_array( $locale, get_available_languages(), true ) ) {
			/* translators: %s: name of a language. */
			$warn( 'off', sprintf( __( 'In Settings, General, the language of the site becomes %s', 'openplug-translations' ), $facts['main'] ), __( 'It is the one your pages are written in, and the one visitors get. In your profile you can choose another for the dashboard.', 'openplug-translations' ) );
		} else {
			/* translators: %s: name of a language. */
			$warn( 'warning', sprintf( __( 'WordPress does not have the files for %s', 'openplug-translations' ), $facts['main'] ), __( 'Your pages are written in it, but the site has another language. Choose it in Settings, General, before the import.', 'openplug-translations' ) );
		}
	}
	if ( 'domains' === $source['address'] && ! has_domains() ) {
		$warn( 'warning', __( 'Each language has its own domain', 'openplug-translations' ), __( 'Here it would have its own folder, so every translated address changes. They are in the list below.', 'openplug-translations' ) );
	} elseif ( 'parameter' === $source['address'] && uses_folders() ) {
		$warn( 'warning', __( 'The language is written at the end of the addresses, as in ?lang=en', 'openplug-translations' ), __( 'Here it has its own folder, so every translated address changes. They are in the list below.', 'openplug-translations' ) );
	} elseif ( 'content' === $source['address'] ) {
		$warn( 'warning', __( 'The language is not written in the addresses', 'openplug-translations' ), __( 'Here each language has its own folder, so every translated address changes. They are in the list below.', 'openplug-translations' ) );
	}
	if ( $source['main_folder'] ) {
		$warn( 'warning', __( 'The main language has its own folder too', 'openplug-translations' ), __( 'Here its addresses have no folder, so all of them change. They are in the list below.', 'openplug-translations' ) );
	}
	$shared = array_map(
		static function ( $name ) {
			return kind_label( 'term', $name );
		},
		import_taxonomies( $source, false )
	);
	if ( $shared ) {
		/* translators: %s: names, such as Colors, Sizes. */
		$warn( 'off', sprintf( __( 'In one language, as they are now: %s', 'openplug-translations' ), implode( ', ', $shared ) ), __( 'They were not translated there, so every page goes on showing them as they are.', 'openplug-translations' ) );
	}
	$shown = array_intersect( $source['shown'], $types );
	if ( $shown ) {
		$warn( 'off', __( 'Some pages were shown in every language, also without a translation', 'openplug-translations' ), __( 'Here a list shows only what is written in its language. Translate them when you can: the pages are in the Dashboard, as missing.', 'openplug-translations' ) );
	}
	return $facts;
}

/**
 * Whether this plugin already connects pages.
 *
 * @return bool
 */
function has_own_links() {
	global $wpdb;
	return has_table( links_table() ) && $wpdb->get_var( 'SELECT id FROM ' . links_table() . ' LIMIT 1' ); // phpcs:ignore WordPress.DB -- Our table.
}

/**
 * Whether something stops the import.
 *
 * @param array $state State.
 * @return bool
 */
function import_blocked( array $state ) {
	return (bool) wp_list_filter( isset( $state['facts']['warn'] ) ? $state['facts']['warn'] : array(), array( 'stops' => true ) );
}

/**
 * Notes the address some pages have today, and the one they will have.
 *
 * @param array $state State. Its place moves on.
 * @return bool Whether everything was looked at.
 */
function look_at_addresses( array &$state ) {
	$source                 = foreign_source( $state['source'] );
	$kind                   = 1 === $state['step'] ? 'post' : 'term';
	$names                  = 'post' === $kind ? array_filter( import_types( $source ), 'is_post_type_viewable' ) : array_filter( import_taxonomies( $source ), 'is_taxonomy_viewable' );
	list( $groups, $next )  = foreign_groups( $source, $kind, array_values( $names ), $state['at'], 100 );
	$theirs                 = array();
	foreach ( $source['languages'] as $code => $language ) {
		$theirs[ $language['code'] ] = (string) $code;
	}
	$main = $source['languages'][ $source['main'] ]['code'];
	$ids  = $groups ? array_merge( ...array_map( 'array_values', array_column( $groups, 'items' ) ) ) : array();
	'post' === $kind ? _prime_post_caches( $ids, true, false ) : _prime_term_caches( $ids, false );
	$plain = without_rival(
		static function () use ( $groups, $kind, $main ) {
			$home  = untrailingslashit( (string) get_option( 'home' ) );
			$front = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
			$found = array();
			foreach ( $groups as $group ) {
				$first = 'post' === $kind && $front && in_array( $front, $group['items'], true );
				foreach ( $group['items'] as $code => $id ) {
					$object = 'post' === $kind ? get_post( $id ) : get_term( $id );
					if ( ! is_object( $object ) || is_wp_error( $object ) || ( 'post' === $kind && 'publish' !== $object->post_status ) ) {
						continue;
					}
					$url  = $first ? $home . '/' : ( 'post' === $kind ? get_permalink( $object ) : get_term_link( $object ) );
					$new  = $url;
					$name = 'post' === $kind ? $object->post_type : $object->taxonomy;
					if ( 'term' === $kind && $main !== $code && uses_folders() && is_string( $url ) ) {
						// news-en becomes news, as in short_term_address().
						$new = preg_replace_callback(
							'~/([^/?]+)-' . preg_quote( $code, '~' ) . '(?=/|\?|$)~',
							static function ( $match ) use ( $name ) {
								return get_term_by( 'slug', $match[1], $name ) ? '/' . $match[1] : $match[0];
							},
							$url
						);
					}
					$found[ $id ] = array( $object, $url, $new, $home, (string) $code, $name );
				}
			}
			return $found;
		}
	);
	$asked = foreign_running() === $state['source'];
	$hosts = has_domains() ? $source['hosts'] : array();
	foreach ( $plain as $id => $page ) {
		list( $object, $url, $new, $home, $code, $name ) = $page;
		if ( ! is_string( $url ) ) {
			continue;
		}
		if ( $asked ) {
			$old = 'post' === $kind ? get_permalink( $object ) : get_term_link( $object );
		} else {
			$about = 'post' === $kind ? get_post_type_object( $name ) : get_taxonomy( $name );
			$old   = foreign_address( $source, $url, $theirs[ $code ], $name, is_array( $about->rewrite ) && ! empty( $about->rewrite['slug'] ) ? (string) $about->rewrite['slug'] : '', $home );
		}
		if ( $main !== $code ) {
			$rest = (string) substr( $new, strlen( $home ) );
			if ( ! empty( $hosts[ $theirs[ $code ] ] ) ) {
				$new = preg_replace( '~^(https?://)[^/]+~', '$1' . $hosts[ $theirs[ $code ] ], $home ) . $rest;
			} else {
				$new = uses_folders() ? $home . '/' . $code . ( '' === $rest ? '/' : $rest ) : add_query_arg( 'lang', $code, $new );
			}
		}
		$old = is_string( $old ) ? $old : $url;
		note( 'address', $kind . ':' . $code, $id, array( $old, $new ) );
		$state['count']['addresses'] = 1 + ( isset( $state['count']['addresses'] ) ? $state['count']['addresses'] : 0 );
		$state['count']['moving']    = (int) ( untrailingslashit( $old ) !== untrailingslashit( $new ) ) + ( isset( $state['count']['moving'] ) ? $state['count']['moving'] : 0 );
	}
	foreach ( 'post' === $kind ? $groups : array() as $group ) {
		$state['count']['strays'] = (int) ( ! isset( $group['items'][ $main ] ) ) + ( isset( $state['count']['strays'] ) ? $state['count']['strays'] : 0 );
	}
	$state['at'] = $next;
	return ! $next;
}

/*
 * The import, step by step.
 */

/**
 * Step one: the languages, with the short names they had, so that the addresses stay the same. Nobody sees them yet.
 *
 * @param array $source See foreign_source().
 * @return true|\WP_Error
 */
function import_languages( array $source ) {
	maybe_install();
	foreach ( array( LANGUAGES, 'openplug_translations', 'WPLANG' ) as $option ) {
		note_option( $option );
	}
	$main  = $source['languages'][ $source['main'] ];
	$saved = array(
		'main'   => array_intersect_key( $main, array_flip( array( 'locale', 'code', 'english', 'name', 'rtl' ) ) ),
		'others' => array(),
	);
	foreach ( $source['languages'] as $code => $language ) {
		if ( (string) $code === $source['main'] ) {
			continue;
		}
		$ids = array();
		foreach ( array( TAXONOMY, TERM_TAXONOMY ) as $taxonomy ) {
			$there            = get_term_by( 'slug', $language['code'], $taxonomy );
			$ids[ $taxonomy ] = language_term( $language['code'], $language['name'], $taxonomy );
			$term             = $there ? null : get_term_by( 'slug', $language['code'], $taxonomy );
			if ( $term ) {
				note( 'undo', 'hidden', $term->term_id, $taxonomy );
			}
		}
		if ( ! $ids[ TAXONOMY ] || ! $ids[ TERM_TAXONOMY ] ) {
			/* translators: %s: name of a language. */
			return new \WP_Error( 'openplug_language', sprintf( __( 'The database did not accept %s. Ask your hosting provider about database errors, or undo the import.', 'openplug-translations' ), $language['name'] ) );
		}
		$saved['others'][ $language['code'] ] = array(
			'locale'  => $language['locale'],
			'name'    => $language['name'],
			'english' => $language['english'],
			'rtl'     => $language['rtl'],
			'term'    => $ids[ TAXONOMY ],
			'kind'    => $ids[ TERM_TAXONOMY ],
			'show'    => 0,
			'live'    => 0,
		);
	}
	update_option( LANGUAGES, $saved, true );
	$domains = array();
	foreach ( has_domains() ? $source['hosts'] : array() as $code => $host ) {
		if ( (string) $code !== $source['main'] && isset( $source['languages'][ $code ] ) ) {
			$domains[ $source['languages'][ $code ]['code'] ] = $host;
		}
	}
	settings()->update(
		array(
			// What was not translated there stays in one language.
			'single'       => array_values( array_merge( array_diff( array_map( 'strval', array_keys( possible_types() ) ), $source['types'] ), import_taxonomies( $source, false ) ) ),
			'domains'      => $domains,
			'domains_home' => $domains ? main_host() : '', // They count only while the site is at this address, not on a copy.
			'_setup'       => 'done',
		) + foreign_switcher( $source )
	);
	if ( 'en_US' === $main['locale'] || in_array( $main['locale'], get_available_languages(), true ) ) {
		update_option( 'WPLANG', 'en_US' === $main['locale'] ? '' : $main['locale'] );
	}
	return true;
}

/**
 * Connects the versions of a page or of a category.
 *
 * The original is the one in the main language. Where there is none, it is the one the others were translated from, or
 * the first in the order of the languages.
 *
 * @param array  $group items (code => ID) and from.
 * @param string $kind  post or term.
 * @return bool
 */
function connect_group( array $group, $kind ) {
	$main  = main_language()['code'];
	$items = $group['items'];
	$order = array_values( array_intersect( array_merge( array( $main, $group['from'] ), array_map( 'strval', array_keys( other_languages() ) ) ), array_map( 'strval', array_keys( $items ) ) ) );
	$done  = true;
	if ( ! $order ) {
		return true;
	}
	foreach ( $items as $code => $id ) {
		if ( $main !== (string) $code ) {
			note( 'undo', $kind, $id );
			$done = set_language( $id, (string) $code, $kind ) && $done;
		}
	}
	foreach ( array_diff_key( $items, array( $order[0] => 1 ) ) as $code => $id ) {
		note( 'undo', 'link', $id, $kind );
		$done = write_link( $items[ $order[0] ], (string) $code, array( 'object_id' => $id ) + ( 'post' === $kind ? array( 'mode' => 'own' ) : array() ), $kind ) && $done;
	}
	return $done;
}

/**
 * Writes the translation of a text that is not a page. One that is already there stays.
 *
 * @param string $original    Text, as the Reader writes it for those of a page.
 * @param string $translation Translation.
 * @param string $place       site, menu or page.
 * @param string $code        Language.
 * @return bool Whether it is new.
 */
function bring_text( $original, $translation, $place, $code ) {
	global $wpdb;
	$translation = trim( 'page' === $place ? $translation : wp_kses( $translation, 'data' ) );
	if ( '' === trim( $original ) || '' === $translation || $original === $translation || ! isset( other_languages()[ $code ] ) ) {
		return false;
	}
	$table = texts_table();
	// phpcs:ignore WordPress.DB -- Our table. The caches are emptied at the end.
	$done = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO $table (language, place, print, original, translation, seen) VALUES (%s, %s, %s, %s, %s, %s)", $code, $place, fingerprint( $original ), $original, $translation, gmdate( 'Y-m-d' ) ) );
	$id   = $done ? (int) $wpdb->insert_id : 0;
	$id && note( 'undo', 'text', $id );
	return (bool) $id;
}

/**
 * Remembers some sentences, and notes which ones.
 *
 * @param array  $sentences Sentences.
 * @param string $code      Language.
 */
function bring_sentences( array $sentences, $code ) {
	$new = remember_new( $sentences, $code );
	$new && note( 'undo', 'memory', 0, array( $code, $new ) );
}

/**
 * Brings in one text of the theme, of a plugin or of the site.
 *
 * @param array $text  As foreign_texts() gives it.
 * @param array $count What was done, to add to.
 */
function bring_foreign_text( array $text, array &$count ) {
	$add = static function ( $name ) use ( &$count ) {
		$count[ $name ] = 1 + ( isset( $count[ $name ] ) ? $count[ $name ] : 0 );
	};
	if ( $text['original'] === $text['translation'] ) {
		return;
	}
	if ( $text['page'] ) {
		bring_sentences( pair_old_texts( $text['original'], $text['translation'] ), $text['code'] );
		return; // The page has them. Here they only help who translates.
	}
	if ( in_array( $text['original'], array( get_option( 'date_format' ), get_option( 'time_format' ) ), true ) || preg_match( '~%(?:\d+\$)?[sd]~', $text['original'] ) ) {
		$add( 'texts_left' ); // It is a rule, or a sentence with a hole: visitors never read it like this.
		return;
	}
	$plain = wp_specialchars_decode( $text['original'], ENT_QUOTES );
	foreach ( array( 'blogname', 'blogdescription' ) as $option ) {
		if ( fingerprint( $plain ) === fingerprint( wp_specialchars_decode( (string) get_option( $option ), ENT_QUOTES ) ) ) {
			$add( bring_text( $plain, wp_specialchars_decode( $text['translation'], ENT_QUOTES ), 'site', $text['code'] ) ? 'texts' : 'texts_left' );
			return;
		}
	}
	$pairs = pair_old_texts( $text['original'], $text['translation'] );
	$new   = false;
	foreach ( $pairs as $sentence ) {
		$new = null !== $sentence['t'] && bring_text( $sentence['o'], $sentence['t'], 'page', $text['code'] ) || $new;
	}
	$add( $new ? 'texts' : 'texts_left' );
}

/**
 * One menu from many: the one of the main language. What the others say becomes the translation of its labels.
 *
 * @param array $source See foreign_source().
 * @param array $state  State, to add notes to.
 */
function import_menus( array $source, array &$state ) {
	global $wpdb;
	$main  = main_language()['code'];
	$theme = 'theme_mods_' . get_option( 'stylesheet' );
	$count = 0;
	foreach ( foreign_menus( $source ) as $menus ) {
		$menu = isset( $menus[ $main ] ) ? wp_get_nav_menu_object( $menus[ $main ] ) : null;
		if ( ! $menu ) {
			$state['notes'][] = __( 'A menu exists only in another language: it was left as it is.', 'openplug-translations' );
			continue;
		}
		$mods = (array) get_option( $theme, array() );
		foreach ( isset( $mods['nav_menu_locations'] ) ? (array) $mods['nav_menu_locations'] : array() as $place => $id ) {
			if ( (int) $id !== (int) $menu->term_id && in_array( (int) $id, $menus, true ) ) {
				note( 'undo', 'place:' . $place, (int) $id, $theme );
				$mods['nav_menu_locations'][ $place ] = (int) $menu->term_id;
				update_option( $theme, $mods );
			}
		}
		$items = wp_get_nav_menu_items( $menu );
		$items = $items ? $items : array();
		$known = foreign_items( $source, wp_list_pluck( $items, 'ID' ) );
		foreach ( array_diff_key( $menus, array( $main => 1 ) ) as $code => $id ) {
			$others = wp_get_nav_menu_items( $id );
			$others = $others ? $others : array();
			$pairs  = pair_items( $items, $others, $known );
			$alone  = array();
			foreach ( $others as $item ) {
				if ( isset( $pairs[ $item->ID ] ) ) {
					$count += bring_label( $pairs[ $item->ID ], $item, (string) $code );
				} elseif ( '#pll_switcher' !== $item->url ) {
					$alone[] = $item->title;
				}
			}
			if ( $alone ) {
				/* translators: 1: name of a menu, 2: labels. */
				$state['notes'][] = sprintf( __( 'Only in the menu “%1$s”, so not on the site any more: %2$s. Add them to the menu of the main language if you need them.', 'openplug-translations' ), wp_get_nav_menu_object( $id )->name, implode( ', ', array_slice( $alone, 0, 10 ) ) );
			}
		}
	}
	// The item with the languages that somebody put in a menu goes on being that.
	// phpcs:ignore WordPress.DB -- Once.
	foreach ( 'polylang' === $source['name'] ? $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_menu_item_url' AND meta_value = '#pll_switcher'" ) : array() as $id ) {
		note( 'undo', 'meta:_menu_item_url', (int) $id, '#pll_switcher' );
		update_post_meta( (int) $id, '_menu_item_url', '#openplug-languages' );
	}
	$state['count']['labels'] = $count;
}

/**
 * Which item of a menu is which in another menu.
 *
 * @param object[] $items  Items in the main language.
 * @param object[] $others Items in the other.
 * @param int[]    $known  What the other plugin says: ID there => ID in the main language.
 * @return object[] ID in the other menu => item of the main one.
 */
function pair_items( array $items, array $others, array $known ) {
	$where = static function ( $item ) {
		return in_array( $item->type, array( 'post_type', 'taxonomy' ), true ) ? $item->type . group_of( (int) $item->object_id, 'taxonomy' === $item->type ? 'term' : 'post' )['original'] : ( 'custom' === $item->type && ! in_array( $item->url, array( '', '#' ), true ) ? 'custom' . $item->url : '' );
	};
	$by    = array();
	$free  = array();
	foreach ( $items as $item ) {
		$by[ $item->ID ] = $item;
		$place           = $where( $item );
		if ( '' !== $place ) {
			$free[ $place ][] = $item->ID;
		}
	}
	$pairs = array();
	$taken = array();
	foreach ( $others as $item ) {
		$place = $where( $item );
		$id    = isset( $known[ $item->ID ], $by[ $known[ $item->ID ] ] ) ? $known[ $item->ID ] : ( '' !== $place && ! empty( $free[ $place ] ) ? array_shift( $free[ $place ] ) : 0 );
		if ( $id && ! isset( $taken[ $id ] ) ) {
			$pairs[ $item->ID ] = $by[ $id ];
			$taken[ $id ]       = true;
		}
	}
	// Two menus with as many items: the ones left are in the same place.
	if ( count( $items ) === count( $others ) ) {
		foreach ( array_values( $others ) as $number => $item ) {
			$same = array_values( $items )[ $number ];
			if ( ! isset( $pairs[ $item->ID ] ) && ! isset( $taken[ $same->ID ] ) && $same->type === $item->type && ! $same->menu_item_parent === ! $item->menu_item_parent ) {
				$pairs[ $item->ID ] = $same;
				$taken[ $same->ID ] = true;
			}
		}
	}
	return $pairs;
}

/**
 * Brings in what an item of a menu says, when it is not only the title of its page.
 *
 * @param object $item Item in the main language.
 * @param object $own  The same in another.
 * @param string $code Language.
 * @return int How many texts.
 */
function bring_label( $item, $own, $code ) {
	$title = static function ( $one ) {
		if ( 'post_type' === $one->type ) {
			return (string) get_post_field( 'post_title', (int) $one->object_id, 'raw' );
		}
		return 'taxonomy' === $one->type ? (string) get_term_field( 'name', (int) $one->object_id, '', 'raw' ) : '';
	};
	$here  = (string) get_post_field( 'post_title', $item->ID, 'raw' );
	$there = (string) get_post_field( 'post_title', $own->ID, 'raw' );
	$here  = '' === $here ? $title( $item ) : $here;
	$there = '' === $there ? $title( $own ) : $there;
	$would = '' !== $title( $item ) && fingerprint( $here ) === fingerprint( $title( $item ) ) ? $title( $own ) : $here;
	$count = $there !== $would ? (int) bring_text( $here, $there, 'menu', $code ) : 0;
	foreach ( array( 'attr_title', 'description' ) as $name ) {
		if ( '' !== trim( (string) $item->$name ) && '' !== trim( (string) $own->$name ) ) {
			$count += (int) bring_text( (string) $item->$name, (string) $own->$name, 'menu', $code );
		}
	}
	return $count;
}

/**
 * Values that the pages of options have for each language: options_en_phone, next to options_phone.
 *
 * @param array $source See foreign_source().
 * @return array[] option (the one of the main language), code (ours), value.
 */
function foreign_options( array $source ) {
	global $wpdb;
	$pages = array( 'options' );
	foreach ( function_exists( 'acf_get_options_pages' ) ? (array) acf_get_options_pages() : array() as $page ) {
		if ( is_array( $page ) && ! empty( $page['post_id'] ) && is_string( $page['post_id'] ) ) {
			$pages[] = $page['post_id'];
		}
	}
	$found = array();
	foreach ( array_unique( $pages ) as $page ) {
		foreach ( $source['languages'] as $code => $language ) {
			if ( (string) $code === $source['main'] || '' === $language['code'] ) {
				continue;
			}
			foreach ( array_unique( array( (string) $code, $language['locale'] ) ) as $word ) {
				$start = $page . '_' . $word . '_';
				// phpcs:disable WordPress.DB.DirectDatabaseQuery -- WordPress has no list of the options.
				$rows  = array_column( (array) $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( $start ) . '%', $wpdb->esc_like( '_' . $start ) . '%' ), ARRAY_A ), 'option_value', 'option_name' );
				// phpcs:enable
				foreach ( $rows as $name => $value ) {
					$rest = 0 === strpos( $name, $start ) ? substr( $name, strlen( $start ) ) : '';
					// The hidden line next to it says which field it is: a field whose name begins with "en_" is not a language.
					if ( '' !== $rest && isset( $rows[ '_' . $name ] ) && get_option( '_' . $page . '_' . $rest ) === $rows[ '_' . $name ] ) {
						$found[] = array(
							'option' => $page . '_' . $rest,
							'code'   => $language['code'],
							'value'  => is_serialized( $value ) ? foreign_list( $value ) : $value,
						);
					}
				}
			}
		}
	}
	return $found;
}

/**
 * Brings in the options of each language.
 *
 * It uses set_option_version( string $option, string $code, $value ) of acf.php: $option is the name of the option in the
 * main language, such as options_phone, and a null value takes the version away. Without that function, the texts are
 * translated wherever visitors read them.
 *
 * @param array $source See foreign_source().
 * @param array $count  What was done, to add to.
 */
function import_options( array $source, array &$count ) {
	$set = __NAMESPACE__ . '\\set_option_version';
	foreach ( foreign_options( $source ) as $one ) {
		if ( has_option_version( $one['option'], $one['code'] ) ) {
			// It is already where ACF keeps it, and it stays there also if the import is undone.
			$count['options'] = 1 + ( isset( $count['options'] ) ? $count['options'] : 0 );
			continue;
		}
		if ( function_exists( $set ) ) {
			note( 'undo', 'version:' . $one['option'], 0, $one['code'] );
			$done = call_user_func( $set, $one['option'], $one['code'], $one['value'] );
			$name = is_wp_error( $done ) ? 'options_left' : 'options';
			$count[ $name ] = 1 + ( isset( $count[ $name ] ) ? $count[ $name ] : 0 );
			continue;
		}
		$main = get_option( $one['option'] );
		if ( is_string( $main ) && is_string( $one['value'] ) && preg_match( '~\pL~u', $main ) && ! preg_match( '~^(?:https?:/)?/|^field_~', $main ) ) {
			bring_foreign_text(
				array(
					'code'        => $one['code'],
					'original'    => $main,
					'translation' => $one['value'],
					'page'        => false,
				),
				$count
			);
		} else {
			$count['options_left'] = 1 + ( isset( $count['options_left'] ) ? $count['options_left'] : 0 );
		}
	}
}

/**
 * Reads the next translation next to its original.
 *
 * @param array $source See foreign_source().
 * @param array $state  State. Its place moves on.
 * @return bool Whether all of them were read.
 */
function import_pair( array $source, array &$state ) {
	global $wpdb;
	$table = links_table();
	$row   = $wpdb->get_row( $wpdb->prepare( "SELECT id, original_id, object_id, language FROM $table WHERE kind = 'post' AND id > %d ORDER BY id LIMIT 1", $state['at'] ) ); // phpcs:ignore WordPress.DB -- Our table.
	if ( ! $row ) {
		return true;
	}
	$post = get_post( (int) $row->object_id );
	$add  = static function ( $name ) use ( &$state ) {
		$state['count'][ $name ] = 1 + ( isset( $state['count'][ $name ] ) ? $state['count'][ $name ] : 0 );
	};
	$wpdb->delete( table_of( 'import' ), array( 'step' => 'alone', 'object' => (int) $row->object_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table, when a page is read a second time.
	if ( $state['tries'] > 3 ) {
		note( 'alone', $row->language, (int) $row->object_id, array( 'broken' => true ) );
		$add( 'alone' );
	} elseif ( $post ) {
		$read = pair_translation( (int) $row->original_id, $post->ID, $row->language, (bool) $state['loose'], array_values( $source['hosts'] ) );
		if ( $read ) {
			$own = 'own' === $read['mode'];
			empty( $read['swaps'] ) || note( 'undo', 'swaps', $post->ID );
			write_link(
				(int) $row->original_id,
				$row->language,
				array(
					'mode'      => $read['mode'],
					'sentences' => $read['sentences'],
				) + ( $own ? array(
					'missing' => 0,
					'changed' => 0,
				) : array() )
			);
			bring_sentences( $read['sentences'], $row->language );
			$add( $own ? 'alone' : 'follow' );
			if ( $own ) {
				note( 'alone', $row->language, $post->ID, $read['why'] );
				// What the editor of the other plugin remembers says more than the page.
				foreach ( isset( $read['why']['layout'] ) || isset( $read['why']['content'] ) || isset( $read['why']['builder'] ) ? foreign_job_texts( $source, $post ) : array() as $pair ) {
					bring_sentences( pair_old_texts( $pair[0], $pair[1] ), $row->language );
				}
			}
		}
	}
	$state['at']    = (int) $row->id;
	$state['tries'] = 0;
	return false;
}

/**
 * Last step: what visitors see of a language is asked again, and the rules of the other plugin go away.
 */
function finish_import() {
	foreach ( array_map( 'strval', array_keys( other_languages() ) ) as $code ) {
		refresh_live( $code );
		wp_cache_delete( 'texts-' . $code, 'openplug_translations' );
		do_action( 'openplug_translations_visibility', $code );
	}
	flush_rewrite_rules( false );
}

/**
 * Some of the work of the import.
 *
 * @param array $state State. Its place moves on.
 * @return bool|\WP_Error Whether the step is finished.
 */
function import_some( array &$state ) {
	$source = foreign_source( $state['source'] );
	switch ( IMPORT_STEPS[ $state['step'] ] ) {
		case 'languages':
			return import_languages( $source );
		case 'terms':
		case 'posts':
			$kind                  = 'terms' === IMPORT_STEPS[ $state['step'] ] ? 'term' : 'post';
			list( $groups, $next ) = foreign_groups( $source, $kind, 'term' === $kind ? import_taxonomies( $source ) : import_types( $source ), $state['at'], 25 );
			foreach ( $groups as $group ) {
				if ( ! connect_group( $group, $kind ) ) {
					return new \WP_Error( 'openplug_database', __( 'The database did not write a connection. Go on, and it tries again.', 'openplug-translations' ) );
				}
				$state['count'][ $kind ] = count( $group['items'] ) + ( isset( $state['count'][ $kind ] ) ? $state['count'][ $kind ] : 0 );
			}
			$state['at'] = $next;
			return ! $next;
		case 'menus':
			import_menus( $source, $state );
			return true;
		case 'texts':
			list( $texts, $next ) = foreign_texts( $source, $state['at'], 200 );
			foreach ( $texts as $text ) {
				'' === $text['code'] || bring_foreign_text( $text, $state['count'] );
			}
			$state['at'] = $next;
			return ! $next;
		case 'options':
			import_options( $source, $state['count'] );
			return true;
		case 'pairs':
			$one = $state['tries'] > 1; // Something stopped PHP: one page at a time says which.
			$end = microtime( true ) + 1;
			do {
				$done = import_pair( $source, $state );
			} while ( ! $done && ! $one && microtime( true ) < $end );
			return $done;
		default:
			finish_import();
			return true;
	}
}

/**
 * Compares some addresses with those of before.
 *
 * @param array $state State. Its place moves on.
 * @return bool Whether everything was looked at.
 */
function check_addresses( array &$state ) {
	global $wpdb;
	$rows = notes( 'address', $state['at'], 100 );
	foreach ( $rows as $row ) {
		$term = 0 === strpos( $row['name'], 'term:' );
		$now  = $term ? get_term_link( $row['object'] ) : ( 'publish' === get_post_status( $row['object'] ) ? get_permalink( $row['object'] ) : '' );
		$now  = is_string( $now ) ? $now : '';
		$wpdb->update( table_of( 'import' ), array( 'value' => maybe_serialize( array( $row['value'][0], $row['value'][1], $now ) ) ), array( 'id' => $row['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table.
		$same  = '' !== $now && untrailingslashit( $now ) === untrailingslashit( $row['value'][0] );
		$name  = $same ? 'same' : ( '' === $now ? 'gone' : 'moved' );
		$state['count'][ $name ] = 1 + ( isset( $state['count'][ $name ] ) ? $state['count'][ $name ] : 0 );
		$state['at']             = $row['id'];
	}
	return count( $rows ) < 100;
}

/**
 * Takes back some of what the import wrote, from the last thing to the first.
 *
 * @param array $state State.
 * @return bool Whether the site is as it was.
 */
function undo_some( array &$state ) {
	global $wpdb;
	$table = table_of( 'import' );
	// phpcs:disable WordPress.DB -- Our tables, and what we wrote.
	if ( ! $state['step'] ) {
		// Pages made after the import have no language in the other plugin: they wait as drafts.
		$terms = array_map( 'intval', wp_list_pluck( other_languages(), 'term' ) );
		$later = $terms ? $wpdb->get_col( "SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->term_relationships} r ON r.object_id = p.ID LEFT JOIN $table n ON n.step = 'undo' AND n.name = 'post' AND n.object = p.ID WHERE r.term_taxonomy_id IN (" . implode( ',', $terms ) . ") AND n.id IS NULL AND p.post_status IN ('publish', 'future', 'private')" ) : array();
		$later && change_status( $later, 'draft' );
		$state['count']['later'] = count( $later );
		$state['step']           = 1;
		return false;
	}
	$rows = notes( 'undo', -1, 100 );
	foreach ( $rows as $row ) {
		list( $what, $name ) = array_pad( explode( ':', $row['name'], 2 ), 2, '' );
		switch ( $what ) {
			case 'post':
			case 'term':
				wp_delete_object_term_relationships( $row['object'], taxonomy_of( $what ) );
				'post' === $what && delete_post_meta( $row['object'], REFERENCE );
				wp_cache_delete( $row['object'], taxonomy_of( $what ) . '_relationships' );
				'post' === $what ? clean_post_cache( $row['object'] ) : clean_term_cache( $row['object'] );
				break;
			case 'link':
				delete_link( $row['object'], $row['value'] );
				break;
			case 'text':
				$wpdb->delete( texts_table(), array( 'id' => $row['object'] ) );
				break;
			case 'memory':
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . table_of( 'memory' ) . ' WHERE language = %s AND print IN (' . implode( ',', array_fill( 0, count( $row['value'][1] ), '%s' ) ) . ')', array_merge( array( $row['value'][0] ), $row['value'][1] ) ) );
				break;
			case 'swaps':
				delete_post_meta( $row['object'], SWAPS );
				break;
			case 'version':
				function_exists( __NAMESPACE__ . '\\set_option_version' ) && call_user_func( __NAMESPACE__ . '\\set_option_version', $name, $row['value'], null );
				break;
			case 'meta':
				update_post_meta( $row['object'], $name, wp_slash( $row['value'] ) );
				break;
			case 'place':
				$mods                                = (array) get_option( $row['value'], array() );
				$mods['nav_menu_locations'][ $name ] = $row['object'];
				update_option( $row['value'], $mods );
				break;
			case 'hidden':
				wp_delete_term( $row['object'], $row['value'] );
				break;
			case 'option':
				null === $row['value']['was'] ? delete_option( $name ) : update_option( $name, foreign_value( $row['value']['was'] ) );
				break;
		}
		$wpdb->delete( $table, array( 'id' => $row['id'] ) );
	}
	if ( count( $rows ) === 100 ) {
		return false;
	}
	// There was no connection when the import began: those left were made after it.
	$wpdb->query( 'DELETE FROM ' . links_table() );
	$wpdb->query( "DROP TABLE IF EXISTS $table" );
	// phpcs:enable
	wp_cache_flush();
	flush_rewrite_rules( false );
	return true;
}

/**
 * A value of an option as WordPress gives it.
 *
 * @param string $text As it is in the database.
 * @return mixed
 */
function foreign_value( $text ) {
	return is_serialized( $text ) ? foreign_list( $text ) : $text;
}

/**
 * Works for some seconds, then leaves the rest for later. One at a time.
 *
 * @param int $seconds For how long.
 */
function run_import( $seconds ) {
	global $wpdb;
	$name = substr( md5( $wpdb->prefix . DB_NAME ), 0, 12 ) . '_openplug_import';
	if ( '0' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $name ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return; // Somebody is on it.
	}
	try {
		$end = microtime( true ) + $seconds;
		do {
			wp_cache_delete( IMPORT, 'options' );
			$state = import_state();
			if ( ! is_importing( $state ) ) {
				return;
			}
			if ( $wpdb->get_var( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name = %s", IMPORT . '_stop' ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- This page has its own memory of the options.
				delete_option( IMPORT . '_stop' );
				save_import( array( 'stopped' => 1 ) + $state );
				return;
			}
		} while ( import_step( $state ) && microtime( true ) < $end );
	} finally {
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
}

/**
 * One small step.
 *
 * @param array $state State.
 * @return bool Whether to go on at once.
 */
function import_step( array $state ) {
	$source = foreign_source( $state['source'] );
	$why    = '';
	if ( 'undo' !== $state['phase'] && ! $source ) {
		$why = __( 'The data of the other plugin is not there any more.', 'openplug-translations' );
	} elseif ( in_array( $state['phase'], array( 'work', 'check', 'undo' ), true ) && rival() ) {
		$why = __( 'The other plugin is on again. Turn it off, then go on.', 'openplug-translations' );
	} elseif ( $state['tries'] > 5 ) {
		$why = __( 'Something stops it, always in the same place. Nothing of your site is lost: go on to try again, or undo it.', 'openplug-translations' );
	}
	if ( '' !== $why ) {
		save_import(
			array(
				'stopped' => 1,
				'error'   => $why,
				'tries'   => 0,
			) + $state
		);
		return false;
	}
	// Written before: what stops PHP must not stop it for ever.
	++$state['tries'];
	save_import( $state );
	$again = true;
	switch ( $state['phase'] ) {
		case 'look':
			if ( ! $state['step'] ) {
				$state['facts'] = import_facts( $source );
				$done           = true;
			} else {
				$done = look_at_addresses( $state );
			}
			$last = 2;
			$next = 'looked';
			break;
		case 'work':
			$done = import_some( $state );
			$last = count( IMPORT_STEPS ) - 1;
			$next = 'imported';
			// The addresses in the new languages work from the next visit on.
			$again = $state['step'] > 0;
			break;
		case 'check':
			$done = check_addresses( $state );
			$last = 0;
			$next = 'checked';
			break;
		default:
			$done = undo_some( $state );
			$last = 1;
			$next = 'undone';
	}
	if ( is_wp_error( $done ) ) {
		save_import(
			array(
				'stopped' => 1,
				'error'   => $done->get_error_message(),
				'tries'   => 0,
			) + $state
		);
		return false;
	}
	$state['tries'] = 0;
	if ( $done ) {
		$state['at'] = 0;
		if ( $state['step'] >= $last ) {
			$state['phase'] = $next;
			$again          = false;
		} else {
			++$state['step'];
		}
	}
	save_import( $state );
	return $again;
}

/**
 * Goes on in the background, as the person who began. See openplug-translations.php.
 */
function continue_import() {
	$state = import_state();
	if ( ! is_importing( $state ) ) {
		return;
	}
	if ( ! user_can( $state['user'], 'manage_options' ) ) {
		save_import(
			array(
				'stopped' => 1,
				'error'   => __( 'Whoever began is not an administrator any more. Go on, and it continues in your name.', 'openplug-translations' ),
			) + $state
		);
		return;
	}
	wp_set_current_user( $state['user'] );
	run_import( 20 );
}

/**
 * Shows the languages to visitors, except those that were hidden with the other plugin too.
 *
 * @return string[] Codes.
 */
function turn_on_import() {
	$state  = import_state();
	$source = foreign_source( $state['source'] );
	$shown  = array();
	foreach ( $source ? $source['languages'] : array() as $code => $language ) {
		if ( (string) $code !== $source['main'] && ! $language['hidden'] && isset( other_languages()[ $language['code'] ] ) ) {
			show_language( $language['code'], true );
			$shown[] = $language['code'];
		}
	}
	if ( ! $source ) { // The other plugin was deleted with its data.
		foreach ( array_map( 'strval', array_keys( other_languages() ) ) as $code ) {
			show_language( $code, true );
			$shown[] = $code;
		}
	}
	save_import( array( 'phase' => 'done' ) + $state );
	return $shown;
}

/**
 * Forgets the import: from here on it can't be undone.
 */
function forget_import() {
	global $wpdb;
	$wpdb->query( 'DROP TABLE IF EXISTS ' . table_of( 'import' ) ); // phpcs:ignore WordPress.DB -- Our table.
	delete_option( IMPORT );
	delete_option( IMPORT . '_stop' );
	wp_clear_scheduled_hook( IMPORT );
}

/**
 * Begins the look, from the start.
 *
 * @return true|\WP_Error
 */
function begin_look() {
	$state = import_state();
	$name  = foreign_name();
	if ( '' === $name ) {
		return new \WP_Error( 'openplug_import', __( 'There is no data of WPML or Polylang on this site.', 'openplug-translations' ) );
	}
	if ( $state && ! in_array( $state['phase'], array( 'look', 'looked', 'undone' ), true ) ) {
		return new \WP_Error( 'openplug_import', __( 'The import has already begun. Undo it first, if you want to start again.', 'openplug-translations' ) );
	}
	$keep = $state ? array_intersect_key( $state, array_flip( array( 'backup', 'off' ) ) ) : array();
	forget_import();
	if ( ! install_import() ) {
		return save_failed();
	}
	start_import( 'look', array( 'source' => $name ) + $keep );
	return true;
}

/**
 * Begins the import.
 *
 * @param bool $loose See pair_translation().
 * @return true|\WP_Error
 */
function begin_import( $loose ) {
	$state = import_state();
	if ( ! $state || ! in_array( $state['phase'], array( 'looked', 'work' ), true ) ) {
		return new \WP_Error( 'openplug_import', __( 'Look first: the import begins only after that.', 'openplug-translations' ) );
	}
	if ( rival() ) {
		return new \WP_Error( 'openplug_import', __( 'The other plugin is still on. Turn it off first: two together would break the addresses of your pages.', 'openplug-translations' ) );
	}
	if ( 'looked' === $state['phase'] && ( import_blocked( $state ) || has_own_links() ) ) {
		return new \WP_Error( 'openplug_import', __( 'Something stops the import: read what the look found, change it, then look again.', 'openplug-translations' ) );
	}
	if ( 'looked' === $state['phase'] ) {
		start_import( 'work', array( 'loose' => $loose ? 1 : 0 ) );
	} else {
		go_on_import();
	}
	return true;
}

/**
 * Goes on with what was stopped.
 */
function go_on_import() {
	$state = import_state();
	if ( $state && $state['stopped'] ) {
		delete_option( IMPORT . '_stop' );
		save_import(
			array(
				'stopped' => 0,
				'error'   => '',
				'tries'   => 0,
				'user'    => get_current_user_id(),
			) + $state
		);
	}
}

/**
 * Whether there is something to undo.
 *
 * @param array|null $state State.
 * @return bool
 */
function can_undo_import( $state ) {
	return $state && in_array( $state['phase'], array( 'work', 'imported', 'check', 'checked', 'done', 'undo' ), true );
}

/*
 * The page.
 */

/**
 * Address of the page of the import.
 *
 * @return string
 */
function import_url() {
	return settings()->url( 'settings', array( 'import' => 1 ) );
}

/**
 * A page that takes the place of the settings: the import, or the files for translators.
 *
 * @return string Function that prints it, or empty.
 */
function whole_page() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only chooses what to show.
	$here = is_admin() && isset( $_GET['page'] ) && 'openplug-translations' === $_GET['page'];
	return $here && isset( $_GET['import'] ) ? __NAMESPACE__ . '\\render_import' : ( $here && isset( $_GET['files'] ) ? __NAMESPACE__ . '\\render_exchange' : '' );
	// phpcs:enable
}

add_action(
	'admin_enqueue_scripts',
	static function () {
		if ( '' !== whole_page() ) {
			wp_enqueue_style( 'openplug-translations-import', plugins_url( 'assets/import.css', __DIR__ ), array( 'openplug-translations-admin' ), VERSION );
			wp_enqueue_script( 'openplug-translations-import', plugins_url( 'assets/import.js', __DIR__ ), array(), VERSION, true );
		}
	},
	30
);

/**
 * What to do about another plugin, among the things to do.
 *
 * @return array[] As Settings::todo().
 */
function import_todo() {
	$name  = foreign_name();
	$state = import_state();
	if ( '' === $name || ( $state && 'done' === $state['phase'] ) || ( ! can_undo_import( $state ) && other_languages() ) || ! current_user_can( 'manage_options' ) ) {
		return array();
	}
	return array(
		array(
			'state'  => 'warning',
			'title'  => can_undo_import( $state ) ? __( 'The import is not finished', 'openplug-translations' ) : __( 'This site already has translations made with another plugin', 'openplug-translations' ),
			'text'   => can_undo_import( $state ) ? __( 'Visitors don’t see the other languages until its last step.', 'openplug-translations' ) : __( 'Bring them in: first a look that changes nothing, then you decide.', 'openplug-translations' ),
			'url'    => import_url(),
			'button' => can_undo_import( $state ) ? __( 'Go on', 'openplug-translations' ) : __( 'Look at what comes over', 'openplug-translations' ),
		),
	);
}

/**
 * Prints the ways to the two pages, near the languages.
 */
function render_more_ways() {
	echo '<p class="openplug-ways">';
	if ( foreign_name() || import_state() ) {
		echo '<a href="' . esc_url( import_url() ) . '">' . esc_html__( 'Bring in the translations of another plugin', 'openplug-translations' ) . '</a>';
	}
	if ( is_active() ) {
		echo ' <a href="' . esc_url( settings()->url( 'settings', array( 'files' => 1 ) ) ) . '">' . esc_html__( 'Files for who translates outside the site', 'openplug-translations' ) . '</a>';
	}
	echo '</p>';
}

/**
 * How far the work is, in words.
 *
 * @param array $state State.
 * @return array{0:string,1:int} Words, and how much of a hundred.
 */
function import_progress( array $state ) {
	$count = $state['count'] + array_fill_keys( array( 'addresses', 'term', 'post', 'texts', 'follow', 'alone', 'same', 'moved', 'gone' ), 0 );
	if ( 'look' === $state['phase'] ) {
		/* translators: %s: number of addresses. */
		return array( $state['step'] ? sprintf( __( 'Reading the addresses: %s so far', 'openplug-translations' ), number_format_i18n( $count['addresses'] ) ) : __( 'Reading the languages, the pages and the theme', 'openplug-translations' ), 10 + 40 * $state['step'] );
	}
	if ( 'check' === $state['phase'] ) {
		$seen = $count['same'] + $count['moved'] + $count['gone'];
		/* translators: 1: number of addresses, 2: all of them. */
		return array( sprintf( __( 'Comparing the addresses: %1$s of %2$s', 'openplug-translations' ), number_format_i18n( $seen ), number_format_i18n( $count['addresses'] ) ), (int) ( 100 * $seen / max( 1, $count['addresses'] ) ) );
	}
	if ( 'undo' === $state['phase'] ) {
		return array( __( 'Putting everything back as it was', 'openplug-translations' ), 50 );
	}
	$words = array(
		'languages' => __( 'Adding the languages', 'openplug-translations' ),
		/* translators: %s: number. */
		'terms'     => sprintf( __( 'Connecting categories and tags: %s so far', 'openplug-translations' ), number_format_i18n( $count['term'] ) ),
		/* translators: %s: number of pages. */
		'posts'     => sprintf( __( 'Connecting the pages: %s so far', 'openplug-translations' ), number_format_i18n( $count['post'] ) ),
		'menus'     => __( 'Reading the menus', 'openplug-translations' ),
		/* translators: %s: number of texts. */
		'texts'     => sprintf( __( 'Bringing in the texts of the site: %s so far', 'openplug-translations' ), number_format_i18n( $count['texts'] ) ),
		'options'   => __( 'Reading the options', 'openplug-translations' ),
		/* translators: %s: number of pages. */
		'pairs'     => sprintf( __( 'Reading each page next to its original: %s so far', 'openplug-translations' ), number_format_i18n( $count['follow'] + $count['alone'] ) ),
		'finish'    => __( 'Almost done', 'openplug-translations' ),
	);
	$pages = max( 1, array_sum( isset( $state['facts']['in'] ) ? array_map( 'array_sum', array_column( $state['facts']['in'], 'numbers' ) ) : array() ) );
	return array( $words[ IMPORT_STEPS[ $state['step'] ] ], min( 98, (int) ( 5 + 90 * ( $count['term'] + $count['post'] + $count['follow'] + $count['alone'] ) / ( 2 * $pages ) ) ) );
}

/**
 * Prints how far the work is.
 *
 * @param array $state State.
 */
function render_import_progress( array $state ) {
	list( $words, $part ) = import_progress( $state );
	echo '<p role="status">' . esc_html( $words ) . '</p><progress max="100" value="' . esc_attr( (string) $part ) . '">' . esc_html( $part . '%' ) . '</progress>';
}

/**
 * Prints a number of facts in a table.
 *
 * @param string[] $head Titles of the columns.
 * @param array[]  $rows Cells, plain text. The first of each row says what it is.
 */
function render_import_table( array $head, array $rows ) {
	echo '<div class="openplug-scroll"><table class="widefat striped openplug-import-table"><thead><tr>';
	foreach ( $head as $title ) {
		echo '<th scope="col">' . esc_html( $title ) . '</th>';
	}
	echo '</tr></thead><tbody>';
	foreach ( $rows as $row ) {
		echo '<tr>';
		foreach ( array_values( $row ) as $number => $cell ) {
			echo $number ? '<td>' . esc_html( (string) $cell ) . '</td>' : '<th scope="row">' . esc_html( (string) $cell ) . '</th>';
		}
		echo '</tr>';
	}
	echo '</tbody></table></div>';
}

/**
 * The page of the import: where we are, the next thing to do, and what was found.
 */
function render_import() {
	$state = import_state();
	$name  = $state && $state['source'] ? $state['source'] : foreign_name();
	echo '<p class="openplug-back"><a href="' . esc_url( settings()->url( 'settings' ) ) . '">' . esc_html__( 'Back to the settings', 'openplug-translations' ) . '</a></p>';
	if ( '' === $name ) {
		settings()->nothing( __( 'There is nothing to bring in', 'openplug-translations' ), __( 'This site has no translations made with WPML or Polylang.', 'openplug-translations' ) );
		return;
	}
	$called = FOREIGN[ $name ];
	$phase  = $state ? $state['phase'] : '';
	$after  = in_array( $phase, array( 'imported', 'check', 'checked', 'done' ), true );
	if ( is_importing( $state ) || ( $state && $state['stopped'] ) ) {
		render_import_running( $state );
	} elseif ( 'undone' === $phase ) {
		settings()->status(
			'good',
			__( 'The import is undone: the site is as it was', 'openplug-translations' ),
			/* translators: %s: name of a plugin. */
			esc_html( sprintf( __( 'Now turn %s on again, and visitors find the translated pages as before.', 'openplug-translations' ), $called ) . ( empty( $state['count']['later'] ) ? '' : ' ' . sprintf( /* translators: %s: number of pages. */ _n( '%s translated page made after the import is now a draft.', '%s translated pages made after the import are now drafts.', $state['count']['later'], 'openplug-translations' ), number_format_i18n( $state['count']['later'] ) ) ) ),
			array(),
			static function () {
				echo '<a class="button button-primary" href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'See the plugins', 'openplug-translations' ) . '</a>';
			}
		);
	} elseif ( 'done' === $phase ) {
		settings()->status(
			'good',
			__( 'Your translations are here, and visitors see them', 'openplug-translations' ),
			/* translators: %s: name of a plugin. */
			esc_html( sprintf( __( 'The data of %s is still in the database, untouched. When you are sure, you can delete that plugin.', 'openplug-translations' ), $called ) ),
			import_numbers( $state ),
			static function () {
				echo '<a class="button button-primary" href="' . esc_url( settings()->url( 'pages' ) ) . '">' . esc_html__( 'Open the Dashboard', 'openplug-translations' ) . '</a>';
			}
		);
	} elseif ( $phase ) {
		$pages = isset( $state['facts']['pages'] ) ? $state['facts']['pages'] : 0;
		$stop  = ! $after && import_blocked( $state );
		settings()->status(
			$stop ? 'bad' : ( $after ? 'good' : 'warning' ),
			/* translators: 1: number of pages, 2: number of languages. */
			$after ? __( 'Everything is here. Visitors don’t see it yet', 'openplug-translations' ) : sprintf( __( '%1$s pages in %2$s languages found', 'openplug-translations' ), number_format_i18n( $pages ), number_format_i18n( count( isset( $state['facts']['languages'] ) ? $state['facts']['languages'] : array() ) ) ),
			esc_html( $stop ? __( 'Something stops the import. Read below what to change, then look again.', 'openplug-translations' ) : ( $after ? __( 'Follow the steps to the end: until then the other languages are only for who writes on the site.', 'openplug-translations' ) : __( 'Nothing has changed on your site. Read what follows, then go on with the steps.', 'openplug-translations' ) ) ),
			$after ? import_numbers( $state ) : array()
		);
	} else {
		settings()->status(
			'off',
			/* translators: %s: name of a plugin. */
			sprintf( __( 'This site has translations made with %s', 'openplug-translations' ), $called ),
			esc_html__( 'You can bring them in, with the same addresses. Your pages are not touched, and there is a way back at every step.', 'openplug-translations' )
		);
	}
	if ( 'undo' !== $phase ) {
		render_import_steps( $state, $called );
	}
	if ( $state && $state['facts'] && 'undone' !== $phase ) {
		render_import_found( $state );
	}
	if ( can_undo_import( $state ) && ! is_importing( $state ) && 'undo' !== $phase ) {
		settings()->open_panel( __( 'Undo the import', 'openplug-translations' ), esc_html__( 'Languages, connections, texts and settings go back to how they were before it.', 'openplug-translations' ), true );
		echo '<div class="openplug-body"><p>' . esc_html__( 'Your pages stay as they are now. Translated pages made after the import become drafts, and what you changed since then in the settings and languages of this plugin goes away.', 'openplug-translations' ) . '</p>';
		button_form( 'import_undo', __( 'Undo the import', 'openplug-translations' ), array(), __( 'Undo the import? The languages leave the site until you turn the other plugin on again.', 'openplug-translations' ) );
		if ( 'done' === $phase ) {
			echo '<p>' . esc_html__( 'If everything is right, you can throw away the notes that make this possible.', 'openplug-translations' ) . '</p>';
			button_form( 'import_keep', __( 'Keep it, and forget the way back', 'openplug-translations' ), array(), __( 'After this the import can’t be undone any more. Go on?', 'openplug-translations' ), 'button-link' );
		}
		echo '</div>';
		settings()->close_panel( true );
	}
}

/**
 * Prints the work while it goes on, or where it stopped.
 *
 * @param array $state State.
 */
function render_import_running( array $state ) {
	$titles = array(
		'look'  => __( 'We are looking. Nothing changes on your site', 'openplug-translations' ),
		'work'  => __( 'Your translations are coming in', 'openplug-translations' ),
		'check' => __( 'We are checking the addresses', 'openplug-translations' ),
		'undo'  => __( 'We are undoing the import', 'openplug-translations' ),
	);
	$url    = add_query_arg(
		array(
			'action'      => 'openplug_translations_import',
			'_ajax_nonce' => wp_create_nonce( 'openplug_translations_import' ),
		),
		admin_url( 'admin-ajax.php' )
	);
	settings()->status(
		$state['stopped'] ? 'warning' : 'off',
		$state['stopped'] ? __( 'It is stopped. What was done stays, and it goes on from there', 'openplug-translations' ) : $titles[ $state['phase'] ],
		esc_html( '' !== $state['error'] ? $state['error'] : __( 'You can close this page: it goes on by itself, more slowly.', 'openplug-translations' ) ),
		array(),
		static function () use ( $state ) {
			$state['stopped'] ? button_form( 'import_go', __( 'Go on', 'openplug-translations' ), array(), '', 'button button-primary' ) : button_form( 'import_stop', __( 'Stop', 'openplug-translations' ) );
		}
	);
	echo '<div id="openplug-import" class="card openplug-panel openplug-body" data-running="' . ( $state['stopped'] ? '0' : '1' ) . '" data-url="' . esc_url( $url ) . '">';
	render_import_progress( $state );
	echo '</div>';
	if ( ! $state['stopped'] ) {
		echo '<noscript>';
		button_form( 'import_go', __( 'Go on now', 'openplug-translations' ) );
		echo '</noscript>';
	}
}

/**
 * What came in, in numbers.
 *
 * @param array $state State.
 * @return string[] Name => number.
 */
function import_numbers( array $state ) {
	$names = array(
		'post'   => __( 'Pages connected', 'openplug-translations' ),
		'follow' => __( 'They follow the original', 'openplug-translations' ),
		'alone'  => __( 'On their own', 'openplug-translations' ),
		'term'   => __( 'Categories and tags', 'openplug-translations' ),
		'labels' => __( 'Labels of the menus', 'openplug-translations' ),
		'texts'  => __( 'Texts of the site', 'openplug-translations' ),
	);
	$all   = array();
	foreach ( $names as $key => $label ) {
		if ( ! empty( $state['count'][ $key ] ) ) {
			$all[ $label ] = number_format_i18n( $state['count'][ $key ] );
		}
	}
	return $all;
}

/**
 * Prints the steps of the change from one plugin to the other. Only the one to do now has a button.
 *
 * @param array|null $state  State.
 * @param string     $called Name of the other plugin.
 */
function render_import_steps( $state, $called ) {
	$phase = $state ? $state['phase'] : '';
	$phase = 'undone' === $phase ? '' : $phase;
	$busy  = $state && ( is_importing( $state ) || $state['stopped'] );
	$after = array( 'imported', 'check', 'checked', 'done' );
	$last  = last_backup();
	$steps = array(
		'look'   => array( __( 'Look, without changing anything', 'openplug-translations' ), __( 'What comes over, what does not, and which addresses would change.', 'openplug-translations' ), '' !== $phase && 'look' !== $phase ),
		'backup' => array(
			__( 'Make a backup', 'openplug-translations' ),
			/* translators: %s: time, such as "2 hours". */
			$last ? sprintf( __( 'The last one we know of was made %s ago. If the site has changed since, make another first.', 'openplug-translations' ), human_time_diff( $last ) ) : __( 'We can’t see any backup of this site: make one first, of the files and of the database.', 'openplug-translations' ),
			$state && $state['backup'],
		),
		/* translators: %s: name of a plugin. */
		'off'    => array( sprintf( __( 'Turn %s off', 'openplug-translations' ), $called ), __( 'From here to the last step visitors don’t find the translated pages, so choose a quiet moment. The main language is always there. Nothing of the other plugin is deleted.', 'openplug-translations' ), ! rival() && '' !== $phase && 'look' !== $phase ),
		'work'   => array( __( 'Bring the translations in', 'openplug-translations' ), __( 'In small steps. You can stop, go on, and undo everything.', 'openplug-translations' ), in_array( $phase, $after, true ) ),
		'check'  => array( __( 'Check the addresses', 'openplug-translations' ), __( 'Each address of today is compared with the one of before.', 'openplug-translations' ), in_array( $phase, array( 'checked', 'done' ), true ) ),
		'on'     => array( __( 'Show the languages to visitors', 'openplug-translations' ), __( 'Look at some pages first: you already see them, visitors don’t.', 'openplug-translations' ), 'done' === $phase ),
	);
	$now   = '';
	foreach ( $steps as $name => $step ) {
		$now = '' === $now && ! $step[2] ? $name : $now;
	}
	settings()->open_panel( __( 'From one plugin to the other', 'openplug-translations' ), esc_html__( 'In this order.', 'openplug-translations' ) );
	echo '<ol class="openplug-way">';
	foreach ( $steps as $name => $step ) {
		echo '<li class="' . ( $step[2] ? 'is-done' : ( $name === $now ? 'is-now' : '' ) ) . '"' . ( $name === $now ? ' aria-current="step"' : '' ) . '><div><strong>' . esc_html( $step[0] ) . '</strong>' . ( $step[2] ? ' <span class="openplug-mood openplug-good">' . esc_html__( 'Done', 'openplug-translations' ) . '</span>' : '' ) . '<p>' . esc_html( $step[1] ) . '</p>';
		if ( $name === $now && ! $busy ) {
			render_import_button( $name, $state, $called );
		} elseif ( 'look' === $name && 'looked' === $phase ) {
			button_form( 'import_look', __( 'Look again', 'openplug-translations' ), array(), '', 'button-link' );
		} elseif ( 'check' === $name && $step[2] && ! $busy ) {
			render_import_check( $state );
		}
		echo '</div></li>';
	}
	echo '</ol>';
	settings()->close_panel();
}

/**
 * Prints the button of the step to do now.
 *
 * @param string     $name   Step.
 * @param array|null $state  State.
 * @param string     $called Name of the other plugin.
 */
function render_import_button( $name, $state, $called ) {
	if ( $state && in_array( $name, array( 'off', 'work' ), true ) && import_blocked( $state ) ) {
		echo '<p class="openplug-mood openplug-bad">' . esc_html__( 'Something stops the import: it is in the list below.', 'openplug-translations' ) . '</p>';
		return;
	}
	switch ( $name ) {
		case 'look':
			button_form( 'import_look', __( 'Look now', 'openplug-translations' ), array(), '', 'button button-primary' );
			break;
		case 'backup':
			button_form( 'import_backup', __( 'I have a backup', 'openplug-translations' ), array(), '', 'button button-primary' );
			break;
		case 'off':
			$stops = wp_list_filter( isset( $state['facts']['calls'] ) ? $state['facts']['calls'] : array(), array( 'stops' => true ) );
			if ( ! current_user_can( 'deactivate_plugins' ) || ( is_multisite() && ! in_array( rival(), (array) get_option( 'active_plugins', array() ), true ) ) ) {
				echo '<p>' . esc_html__( 'Only who manages the plugins can do it: ask them, then come back here.', 'openplug-translations' ) . '</p>';
				break;
			}
			if ( $stops ) {
				echo '<p class="openplug-mood openplug-bad">' . esc_html__( 'Not yet: some files of the theme would stop the site. They are in the list below.', 'openplug-translations' ) . '</p>';
			}
			/* translators: %s: name of a plugin. */
			$ask = sprintf( __( 'Turn off %s and its add-ons? Visitors don’t find the translated pages until the last step.', 'openplug-translations' ), $called );
			/* translators: %s: name of a plugin. */
			button_form( 'import_off', sprintf( __( 'Turn off %s and its add-ons', 'openplug-translations' ), $called ), array(), $stops ? __( 'Some files of the theme call the other plugin without asking whether it is there: visitors may find an error in place of the site. Go on all the same?', 'openplug-translations' ) : $ask, $stops ? 'button' : 'button button-primary' );
			break;
		case 'work':
			settings()->open_form( 'openplug_translations_import_start' );
			echo '<fieldset class="openplug-import-choice"><legend>' . esc_html__( 'Translated pages whose links or pictures we can’t match with those of the original', 'openplug-translations' ) . '</legend><label><input type="radio" name="loose" value="0" checked> ' . esc_html__( 'Stay on their own, as they are', 'openplug-translations' ) . ' <span class="openplug-tag">' . esc_html__( 'Recommended', 'openplug-translations' ) . '</span></label><label><input type="radio" name="loose" value="1"> ' . esc_html__( 'Follow the original: at its next change they take its links and pictures', 'openplug-translations' ) . '</label></fieldset><p><button type="submit" class="button button-primary">' . esc_html__( 'Bring the translations in', 'openplug-translations' ) . '</button></p></form>';
			break;
		case 'check':
			button_form( 'import_check', __( 'Check the addresses', 'openplug-translations' ), array(), '', 'button button-primary' );
			break;
		default:
			echo '<ul>';
			foreach ( array_map( 'strval', array_keys( other_languages() ) ) as $code ) {
				echo '<li><a href="' . esc_url( home_of( $code ) ) . '">' . esc_html( language_name( $code ) ) . '</a></li>';
			}
			echo '</ul>';
			button_form( 'import_on', __( 'Show the languages to visitors', 'openplug-translations' ), array(), '', 'button button-primary' );
	}
}

/**
 * Prints what the check of the addresses found.
 *
 * @param array $state State.
 */
function render_import_check( array $state ) {
	$count = $state['count'] + array_fill_keys( array( 'same', 'moved', 'gone' ), 0 );
	/* translators: 1: number of addresses that are the same, 2: how many changed, 3: how many are gone. */
	echo '<p>' . esc_html( sprintf( __( 'The same: %1$s. Changed: %2$s. Not online any more: %3$s.', 'openplug-translations' ), number_format_i18n( $count['same'] ), number_format_i18n( $count['moved'] ), number_format_i18n( $count['gone'] ) ) ) . '</p>';
	if ( $count['moved'] ) {
		echo '<p>' . esc_html__( 'Send the old addresses to the new ones, or who comes from a search engine finds nothing. The list has both, ready for a plugin that does it.', 'openplug-translations' ) . '</p>';
	}
	button_form( 'import_list', __( 'Download the list of the addresses', 'openplug-translations' ), array( 'which' => 'addresses' ), '', 'button-link' );
	button_form( 'import_check', __( 'Check again', 'openplug-translations' ), array(), '', 'button-link' );
}

/**
 * Prints what the look found, and after the import what stayed out.
 *
 * @param array $state State.
 */
function render_import_found( array $state ) {
	$facts = $state['facts'];
	$count = $state['count'] + array_fill_keys( array( 'addresses', 'moving', 'strays', 'alone', 'texts_left', 'options_left' ), 0 );
	$after = can_undo_import( $state );
	if ( ! $after && $facts['warn'] ) {
		$words = array(
			'bad'     => __( 'Stops the import', 'openplug-translations' ),
			'warning' => __( 'Look at this', 'openplug-translations' ),
			'off'     => __( 'To know', 'openplug-translations' ),
		);
		echo '<ul class="card openplug-panel openplug-todo">';
		foreach ( $facts['warn'] as $one ) {
			echo '<li><span class="openplug-mood openplug-' . esc_attr( $one['state'] ) . '">' . esc_html( $words[ $one['state'] ] ) . '</span><div><strong>' . esc_html( $one['title'] ) . '</strong><p>' . esc_html( $one['text'] ) . '</p></div></li>';
		}
		echo '</ul>';
	}
	if ( $after ) {
		$lines   = $state['notes'];
		$lines[] = __( 'Where visitors change language is among the settings now. Look at it before the last step: if the theme had its own switcher, whoever made it can put ours in its place.', 'openplug-translations' );
		if ( $count['texts_left'] ) {
			/* translators: %s: number of texts. */
			$lines[] = sprintf( _n( '%s text of the site was left out: it has holes to fill in, such as %%s, or it was already here.', '%s texts of the site were left out: they have holes to fill in, such as %%s, or were already here.', $count['texts_left'], 'openplug-translations' ), number_format_i18n( $count['texts_left'] ) );
		}
		if ( $count['options_left'] ) {
			/* translators: %s: number of options. */
			$lines[] = sprintf( _n( '%s option of another language was left out: it is not a text.', '%s options of other languages were left out: they are not texts.', $count['options_left'], 'openplug-translations' ), number_format_i18n( $count['options_left'] ) );
		}
		settings()->open_panel( __( 'To know', 'openplug-translations' ) );
		echo '<div class="openplug-body"><ul class="openplug-import-lines"><li>' . implode( '</li><li>', array_map( 'esc_html', $lines ) ) . '</li></ul></div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Each line is escaped.
		settings()->close_panel();
		if ( $count['alone'] ) {
			render_import_alone( $count['alone'] );
		}
	}
	$rows = array();
	foreach ( $facts['in'] as $one ) {
		$row = array( $one['label'] );
		foreach ( array_keys( $facts['languages'] ) as $code ) {
			$row[] = number_format_i18n( isset( $one['numbers'][ $code ] ) ? $one['numbers'][ $code ] : 0 );
		}
		$rows[] = $row;
	}
	settings()->open_panel( __( 'What comes over', 'openplug-translations' ), esc_html__( 'With their addresses, their dates and who wrote them.', 'openplug-translations' ), $after );
	render_import_table( array_merge( array( __( 'Content', 'openplug-translations' ) ), array_values( $facts['languages'] ) ), $rows );
	echo '<div class="openplug-body"><ul class="openplug-import-lines">';
	/* translators: 1: number of menus, 2: number of texts, 3: number of options. */
	echo '<li>' . esc_html( sprintf( __( 'Menus: %1$s. Texts of the theme and of plugins: %2$s. Options for one language: %3$s.', 'openplug-translations' ), number_format_i18n( $facts['menus'] ), number_format_i18n( $facts['texts'] ), number_format_i18n( $facts['options'] ) ) ) . '</li>';
	if ( $count['strays'] ) {
		/* translators: 1: number of pages, 2: name of a language. */
		echo '<li>' . esc_html( sprintf( _n( '%1$s page is not in %2$s. It comes over with its translations: its original is the one the others were translated from. It is not in the list of the pages to translate.', '%1$s pages are not in %2$s. They come over with their translations: the original is the one the others were translated from. They are not in the list of the pages to translate.', $count['strays'], 'openplug-translations' ), number_format_i18n( $count['strays'] ), $facts['main'] ) ) . '</li>';
	}
	echo '</ul></div>';
	settings()->close_panel( $after );
	if ( $facts['out'] ) {
		settings()->open_panel( __( 'What does not come over', 'openplug-translations' ), esc_html__( 'It stays on the site as it is.', 'openplug-translations' ), $after );
		render_import_table(
			array( __( 'Content', 'openplug-translations' ), __( 'How many', 'openplug-translations' ), __( 'Why', 'openplug-translations' ) ),
			array_map(
				static function ( $one ) {
					return array( $one['label'], number_format_i18n( $one['number'] ), $one['why'] );
				},
				$facts['out']
			)
		);
		settings()->close_panel( $after );
	}
	settings()->open_panel(
		__( 'Addresses', 'openplug-translations' ),
		/* translators: 1: number of addresses, 2: all of them. */
		esc_html( $count['moving'] ? sprintf( __( '%1$s of %2$s would change.', 'openplug-translations' ), number_format_i18n( $count['moving'] ), number_format_i18n( $count['addresses'] ) ) : sprintf( /* translators: %s: number of addresses. */ __( 'All %s stay the same.', 'openplug-translations' ), number_format_i18n( $count['addresses'] ) ) ),
		$after
	);
	if ( $count['moving'] ) {
		render_import_table(
			array( __( 'Now', 'openplug-translations' ), __( 'After', 'openplug-translations' ) ),
			array_slice(
				array_filter(
					array_column( notes( 'address', 0, 1000 ), 'value' ),
					static function ( $pair ) {
						return untrailingslashit( $pair[0] ) !== untrailingslashit( $pair[1] );
					}
				),
				0,
				20
			)
		);
	}
	echo '<div class="openplug-body">';
	button_form( 'import_list', __( 'Download the whole list', 'openplug-translations' ), array( 'which' => 'addresses' ) );
	echo '</div>';
	settings()->close_panel( $after );
	if ( $facts['calls'] ) {
		settings()->open_panel( __( 'Where the theme calls the other plugin', 'openplug-translations' ), esc_html__( 'Whoever made the theme can look at these lines. Those that stop the site must change before the other plugin is off.', 'openplug-translations' ), ! wp_list_filter( $facts['calls'], array( 'stops' => true ) ) );
		render_import_table(
			array( __( 'File', 'openplug-translations' ), __( 'Line', 'openplug-translations' ), __( 'What it calls', 'openplug-translations' ), __( 'Without the other plugin', 'openplug-translations' ) ),
			array_map(
				static function ( $one ) {
					return array( $one['file'], $one['line'], $one['word'], $one['stops'] ? __( 'Stops the site', 'openplug-translations' ) : __( 'Does nothing', 'openplug-translations' ) );
				},
				array_slice( $facts['calls'], 0, 50 )
			)
		);
		settings()->close_panel( ! wp_list_filter( $facts['calls'], array( 'stops' => true ) ) );
	}
}

/**
 * Prints the pages that stay on their own, and why.
 *
 * @param int $count How many.
 */
function render_import_alone( $count ) {
	settings()->open_panel(
		__( 'Pages on their own', 'openplug-translations' ),
		/* translators: %s: number of pages. */
		esc_html( sprintf( _n( '%s translated page is not the same page as its original. It is online as it was, and you change it in the editor of WordPress.', '%s translated pages are not the same page as their original. They are online as they were, and you change them in the editor of WordPress.', $count, 'openplug-translations' ), number_format_i18n( $count ) ) ),
		true
	);
	echo '<div class="openplug-scroll"><table class="widefat striped openplug-import-table"><thead><tr><th scope="col">' . esc_html__( 'Page', 'openplug-translations' ) . '</th><th scope="col">' . esc_html__( 'Language', 'openplug-translations' ) . '</th><th scope="col">' . esc_html__( 'Why', 'openplug-translations' ) . '</th></tr></thead><tbody>';
	foreach ( notes( 'alone', 0, 50 ) as $row ) {
		$post = get_post( $row['object'] );
		if ( $post ) {
			echo '<tr><th scope="row"><a href="' . esc_url( (string) get_edit_post_link( $post->ID ) ) . '">' . esc_html( post_name( $post ) ) . '</a></th><td>' . esc_html( language_name( $row['name'] ) ) . '</td><td>' . esc_html( losses_words( (array) $row['value'] ) ) . '</td></tr>';
		}
	}
	echo '</tbody></table></div><div class="openplug-body">';
	button_form( 'import_list', __( 'Download the whole list', 'openplug-translations' ), array( 'which' => 'alone' ) );
	echo '</div>';
	settings()->close_panel( true );
}

/*
 * The forms.
 */

/**
 * Handles a form of this page, and comes back to it.
 *
 * @param string   $action Name, without the first part.
 * @param callable $do     Gives nothing, a message, or an error.
 */
function on_import_form( $action, $do ) {
	on_form(
		$action,
		static function () use ( $do ) {
			$said = $do();
			settings()->finish( 'settings', is_wp_error( $said ) ? $said->get_error_message() : (string) $said, is_wp_error( $said ) ? 'error' : 'success', array( 'import' => 1 ) );
		}
	);
}

on_import_form(
	'import_look',
	static function () {
		$done = begin_look();
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		run_import( 5 );
		return '';
	}
);
on_import_form(
	'import_backup',
	static function () {
		$state = import_state();
		$state && save_import( array( 'backup' => 1 ) + $state );
		return '';
	}
);
on_import_form(
	'import_off',
	static function () {
		$state = import_state();
		if ( ! $state || 'looked' !== $state['phase'] || ! current_user_can( 'deactivate_plugins' ) ) {
			return new \WP_Error( 'openplug_import', __( 'Look first: the import begins only after that.', 'openplug-translations' ) );
		}
		$files = foreign_plugins();
		save_import( array( 'off' => $files ) + $state );
		deactivate_plugins( $files );
		return __( 'The other plugin is off. Nothing of it was deleted.', 'openplug-translations' );
	}
);
on_import_form(
	'import_start',
	static function () {
		$done = begin_import( ! empty( $_POST['loose'] ) ); // phpcs:ignore WordPress.Security.NonceVerification -- Checked by on_form().
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		run_import( 5 );
		return '';
	}
);
on_import_form(
	'import_go',
	static function () {
		go_on_import();
		run_import( 10 );
		return '';
	}
);
on_import_form(
	'import_stop',
	static function () {
		stop_import();
		return '';
	}
);
on_import_form(
	'import_check',
	static function () {
		$done = begin_check();
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		run_import( 5 );
		return '';
	}
);
on_import_form(
	'import_on',
	static function () {
		$state = import_state();
		if ( ! $state || 'checked' !== $state['phase'] || rival() ) {
			return new \WP_Error( 'openplug_import', __( 'Check the addresses first.', 'openplug-translations' ) );
		}
		turn_on_import();
		return __( 'Visitors see the languages now.', 'openplug-translations' );
	}
);
on_import_form(
	'import_undo',
	static function () {
		if ( ! can_undo_import( import_state() ) ) {
			return new \WP_Error( 'openplug_import', __( 'There is no import to undo.', 'openplug-translations' ) );
		}
		start_import( 'undo' );
		run_import( 5 );
		return '';
	}
);
on_import_form(
	'import_keep',
	static function () {
		$state = import_state();
		if ( $state && 'done' === $state['phase'] ) {
			forget_import();
		}
		settings()->finish( 'pages', __( 'The import is closed. The translations stay.', 'openplug-translations' ) );
	}
);
on_form(
	'import_list',
	static function () {
		$which = isset( $_POST['which'] ) && 'alone' === $_POST['which'] ? 'alone' : 'address'; // phpcs:ignore WordPress.Security.NonceVerification -- Checked by on_form().
		$rows  = array();
		$after = 0;
		do {
			$some = notes( $which, $after, 500 );
			foreach ( $some as $row ) {
				$after = $row['id'];
				if ( 'alone' === $which ) {
					$rows[] = array( language_name( $row['name'] ), $row['object'], get_the_title( $row['object'] ), (string) get_edit_post_link( $row['object'], 'raw' ), losses_words( (array) $row['value'] ) );
					continue;
				}
				$new    = isset( $row['value'][2] ) ? $row['value'][2] : $row['value'][1];
				$rows[] = array( substr( $row['name'], 5 ), $row['value'][0], $new, untrailingslashit( $row['value'][0] ) === untrailingslashit( $new ) ? __( 'the same', 'openplug-translations' ) : ( '' === $new ? __( 'not online', 'openplug-translations' ) : __( 'changed', 'openplug-translations' ) ) );
			}
		} while ( count( $some ) === 500 );
		array_unshift( $rows, 'alone' === $which ? array( __( 'Language', 'openplug-translations' ), 'ID', __( 'Page', 'openplug-translations' ), __( 'Editor', 'openplug-translations' ), __( 'Why', 'openplug-translations' ) ) : array( __( 'Language', 'openplug-translations' ), __( 'Before', 'openplug-translations' ), __( 'After', 'openplug-translations' ), __( 'Result', 'openplug-translations' ) ) );
		send_file( ( 'alone' === $which ? 'pages-on-their-own' : 'addresses' ) . '.csv', write_csv( $rows, csv_separator() ), 'text/csv' );
	}
);

/**
 * Asks it to stop, wherever it is running.
 */
function stop_import() {
	if ( is_importing( import_state() ) ) {
		update_option( IMPORT . '_stop', 1, false );
		run_import( 1 );
	}
}

/**
 * Begins the check of the addresses.
 *
 * @return true|\WP_Error
 */
function begin_check() {
	$state = import_state();
	if ( ! $state || ! in_array( $state['phase'], array( 'imported', 'checked' ), true ) || rival() ) {
		return new \WP_Error( 'openplug_import', __( 'There is nothing to check yet: bring the translations in first.', 'openplug-translations' ) );
	}
	$state['count'] = array_diff_key( $state['count'], array_flip( array( 'same', 'moved', 'gone' ) ) );
	start_import( 'check', array( 'count' => $state['count'] ) );
	return true;
}

// The page that is open goes on with the work, faster than the background.
add_action(
	'wp_ajax_openplug_translations_import',
	static function () {
		check_ajax_referer( 'openplug_translations_import' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		run_import( 5 );
		wp_cache_delete( IMPORT, 'options' );
		$state = import_state();
		ob_start();
		$state && is_importing( $state ) && render_import_progress( $state );
		wp_send_json_success(
			array(
				'html'    => ob_get_clean(),
				'running' => is_importing( $state ),
			)
		);
	}
);

/*
 * The actions.
 */

/**
 * The import in few words, for an AI.
 *
 * @return array
 */
function import_answer() {
	wp_cache_delete( IMPORT, 'options' );
	$state = import_state();
	$name  = foreign_name();
	if ( ! $state ) {
		return array(
			'phase' => 'none',
			'found' => '' === $name ? '' : FOREIGN[ $name ],
			'next'  => '' === $name ? 'There is no data of WPML or Polylang on this site.' : 'Use check-import: it changes nothing.',
		);
	}
	$next = array(
		'looked'   => rival() ? 'Tell the person what was found. They need a backup, then they turn the other plugin off. After that: import.' : 'Tell the person what was found. With a backup made: import.',
		'imported' => 'Use check-import-addresses.',
		'checked'  => 'Tell the person which addresses changed. When they agree: show-imported-languages.',
		'done'     => 'Finished.',
		'undone'   => 'The site is as it was. The person can turn the other plugin on again.',
	);
	$facts = $state['facts'];
	return array(
		'phase'    => $state['phase'],
		'finished' => ! is_importing( $state ) && ! $state['stopped'],
		'progress' => is_importing( $state ) || $state['stopped'] ? import_progress( $state )[0] : '',
		'problem'  => $state['error'],
		'found'    => FOREIGN[ $state['source'] ],
		'other_on' => (bool) rival(),
		'backup'   => last_backup() ? gmdate( 'c', last_backup() ) : 'none that we can see',
		'facts'    => $facts ? array_diff_key( $facts, array( 'calls' => 1 ) ) + array( 'theme_calls' => array_slice( $facts['calls'], 0, 50 ) ) : null,
		'numbers'  => $state['count'],
		'notes'    => $state['notes'],
		'next'     => is_importing( $state ) ? 'It goes on by itself in the background. The same action again makes it faster.' : ( $state['stopped'] ? 'It is stopped: go-on-with-import, or undo-import.' : ( isset( $next[ $state['phase'] ] ) ? $next[ $state['phase'] ] : '' ) ),
	);
}

/**
 * The actions of the import.
 *
 * @return array[]
 */
function import_actions() {
	$returns = 'phase, finished (false: ask again, it goes on), progress, problem, found (the other plugin), other_on, backup, facts (pages, languages, in, out and why, warn: with stops true the import can’t begin, theme_calls: with stops true the site would stop without the other plugin), numbers (moving: addresses that would change; follow and alone: pages that follow the original or are on their own; same, moved, gone: the check), notes, next.';
	return array(
		'check-import'             => array(
			'label'       => __( 'Look at the translations of another plugin', 'openplug-translations' ),
			'description' => 'Reads the translations a site has in WPML or Polylang, also while that plugin is on, and says what would come over, what would not, and which addresses would change. It changes nothing on the site. Start here. While it is not finished, ask again.',
			'input'       => array(
				'again' => array(
					'type'        => 'boolean',
					'description' => 'true: looks again from the start, after something has changed.',
				),
			),
			'returns'     => $returns,
			'run'         => static function ( $input ) {
				$state = import_state();
				if ( ! $state || 'undone' === $state['phase'] || ( ! empty( $input['again'] ) && ! can_undo_import( $state ) ) ) {
					$done = begin_look();
					if ( is_wp_error( $done ) ) {
						return $done;
					}
				}
				$state = import_state();
				if ( 'look' === $state['phase'] ) {
					go_on_import();
					run_import( 15 );
				}
				return import_answer();
			},
		),
		'read-import-lists'        => array(
			'label'       => __( 'Lists of the import', 'openplug-translations' ),
			'description' => 'Gives the addresses before and after, or the translated pages that stay on their own and why, 200 at a time.',
			'input'       => array(
				'list'  => array(
					'type' => 'string',
					'enum' => array( 'addresses', 'alone' ),
				),
				'after' => array(
					'type'        => 'integer',
					'minimum'     => 0,
					'description' => 'The number "next" of the answer before.',
				),
			),
			'required'    => array( 'list' ),
			'returns'     => 'rows, next (0 at the end).',
			'run'         => static function ( $input ) {
				$found = notes( 'alone' === $input['list'] ? 'alone' : 'address', isset( $input['after'] ) ? $input['after'] : 0, 200 );
				$rows  = array();
				foreach ( $found as $row ) {
					$rows[] = 'alone' === $input['list'] ? array(
						'page'     => $row['object'],
						'title'    => get_the_title( $row['object'] ),
						'language' => $row['name'],
						'why'      => losses_words( (array) $row['value'] ),
					) : array(
						'id'     => $row['object'],
						'what'   => $row['name'],
						'before' => $row['value'][0],
						'after'  => isset( $row['value'][2] ) ? $row['value'][2] : $row['value'][1],
					);
				}
				return array(
					'rows' => $rows,
					'next' => count( $found ) < 200 ? 0 : end( $found )['id'],
				);
			},
		),
		'import'                   => array(
			'label'       => __( 'Bring in the translations of another plugin', 'openplug-translations' ),
			'told'        => __( 'Translations of another plugin copied', 'openplug-translations' ),
			'description' => 'Brings in what check-import found, in small steps. The other plugin must be off, and the person must have a backup. Pages are not touched and visitors see nothing until show-imported-languages.',
			'kind'        => 'delete',
			'input'       => array(
				'backup_made'      => array(
					'type'        => 'boolean',
					'description' => 'true: the person said that there is a backup of today. Ask them.',
				),
				'follow_with_other_pictures' => array(
					'type'        => 'boolean',
					'description' => 'true: translated pages with other links or pictures follow their original too, and take its links and pictures at its next change. Default: they stay on their own.',
				),
			),
			'required'    => array( 'backup_made' ),
			'warning'     => static function () {
				$state = import_state();
				if ( ! $state || 'looked' !== $state['phase'] ) {
					return new \WP_Error( 'openplug_import', 'Use check-import first, until it is finished. Nothing has changed.', array( 'status' => 409 ) );
				}
				return sprintf( '%1$d pages in %2$d languages are connected by this plugin from now on, and %3$d addresses change. The data of the other plugin stays, and undo-import brings everything back. Visitors don’t find the translated pages until the last step.', $state['facts']['pages'], count( $state['facts']['languages'] ), isset( $state['count']['moving'] ) ? $state['count']['moving'] : 0 );
			},
			'returns'     => $returns,
			'run'         => static function ( $input ) {
				if ( true !== $input['backup_made'] ) {
					return new \WP_Error( 'openplug_backup', 'Make a backup first, of the files and of the database. Nothing has changed.', array( 'status' => 409 ) );
				}
				$done = begin_import( ! empty( $input['follow_with_other_pictures'] ) );
				if ( is_wp_error( $done ) ) {
					return $done;
				}
				run_import( 15 );
				return import_answer() + array( 'undo' => array(
					'action' => 'openplug-translations/undo-import',
					'input'  => new \stdClass(),
				) );
			},
		),
		'go-on-with-import'        => array(
			'silent'      => true, // It changes nothing of the site: not in the history.
			'label'       => __( 'Go on with the import', 'openplug-translations' ),
			'description' => 'Goes on with what is running or was stopped: the look, the import, the check or the undoing.',
			'kind'        => 'change',
			'returns'     => $returns,
			'run'         => static function () {
				go_on_import();
				run_import( 15 );
				return import_answer();
			},
		),
		'stop-import'              => array(
			'silent'      => true, // It changes nothing of the site: not in the history.
			'label'       => __( 'Stop the import', 'openplug-translations' ),
			'description' => 'Stops it. What was done stays, and go-on-with-import continues from there.',
			'kind'        => 'change',
			'returns'     => $returns,
			'run'         => static function () {
				stop_import();
				return import_answer() + array( 'undo' => array(
					'action' => 'openplug-translations/go-on-with-import',
					'input'  => new \stdClass(),
				) );
			},
		),
		'check-import-addresses'   => array(
			'silent'      => true, // It changes nothing of the site: not in the history.
			'label'       => __( 'Compare the addresses after the import', 'openplug-translations' ),
			'description' => 'Compares each address of before with the one of now. While it is not finished, use go-on-with-import.',
			'kind'        => 'change',
			'returns'     => $returns,
			'run'         => static function () {
				$done = begin_check();
				if ( is_wp_error( $done ) ) {
					return $done;
				}
				run_import( 15 );
				return import_answer();
			},
		),
		'show-imported-languages'  => array(
			'label'       => __( 'Show the imported languages to visitors', 'openplug-translations' ),
			'told'        => __( 'Imported languages shown', 'openplug-translations' ),
			'description' => 'The last step of the import, after check-import-addresses and when the person agrees. Languages that were hidden stay hidden.',
			'kind'        => 'change',
			'returns'     => 'languages shown.',
			'run'         => static function () {
				$state = import_state();
				if ( ! $state || 'checked' !== $state['phase'] || rival() ) {
					return new \WP_Error( 'openplug_import', 'Use check-import-addresses first. Nothing has changed.', array( 'status' => 409 ) );
				}
				return array(
					'languages' => turn_on_import(),
					'undo'      => array(
						'action' => 'openplug-translations/undo-import',
						'input'  => new \stdClass(),
					),
				);
			},
		),
		'undo-import'              => array(
			'label'       => __( 'Undo the import', 'openplug-translations' ),
			'told'        => __( 'Import taken back', 'openplug-translations' ),
			'description' => 'Brings languages, connections, texts and settings back to how they were before the import. The pages stay.',
			'kind'        => 'delete',
			'warning'     => static function () {
				return can_undo_import( import_state() ) ? 'The languages leave the site until the other plugin is on again. Translated pages made after the import become drafts, and what was changed in the settings and translations of this plugin since then goes away.' : new \WP_Error( 'openplug_import', 'There is no import to undo.', array( 'status' => 409 ) );
			},
			'returns'     => $returns,
			'run'         => static function () {
				$state = import_state();
				if ( ! can_undo_import( $state ) ) {
					return new \WP_Error( 'openplug_import', 'There is no import to undo.', array( 'status' => 409 ) );
				}
				'undo' === $state['phase'] ? go_on_import() : start_import( 'undo' );
				run_import( 15 );
				return import_answer();
			},
		),
	);
}
