<?php
/**
 * The languages where one writes: a panel in the editor of WordPress, and a column in the lists.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * How a post stands with its languages, for the panel.
 *
 * @param int $id Post ID.
 * @return array
 */
function panel_data( $id ) {
	$group    = group_of( $id );
	$original = get_post( $group['original'] );
	$code     = post_language( $id );
	$may      = current_user_can( capability() );
	$data     = array(
		'id'       => $id,
		'code'     => $code,
		'language' => language_name( $code ),
		'mode'     => 'original',
		'text'     => '',
		'notice'   => '',
		'button'   => null,
		'links'    => array(),
		'choose'   => array(),
		'separate' => '',
	);
	if ( $group['original'] !== (int) $id ) {
		$link         = isset( $group['links'][ $code ] ) ? $group['links'][ $code ] : null;
		$data['mode'] = $link ? $link['mode'] : 'own';
		if ( $link && can_pair( $id ) && ( ! $original || can_pair( $original->ID ) ) ) {
			$data['separate'] = __( 'Separate the two pages? Both stay as they are, but visitors don’t go from one to the other any more.', 'openplug-translations' );
		}
		if ( ! $original ) {
			$data['text'] = __( 'Its original is not there any more: this page lives by itself.', 'openplug-translations' );
			return $data;
		}
		if ( 'follows' === $data['mode'] ) {
			/* translators: %s: title of a page. */
			$data['text'] = sprintf( __( 'Translation of “%s”. Layout and pictures come from there. If you change more than words here, this page goes on its own.', 'openplug-translations' ), post_name( $original ) );
		} else {
			/* translators: %s: title of a page. */
			$data['text'] = sprintf( __( 'Translation of “%s”. This page is on its own: you change it here, and the original does not touch it.', 'openplug-translations' ), post_name( $original ) );
		}
		if ( $may ) {
			$data['button'] = array(
				'text' => 'follows' === $data['mode'] ? __( 'Change its words', 'openplug-translations' ) : __( 'Look at its options', 'openplug-translations' ),
				'url'  => translate_url( $original->ID, $code ),
			);
		}
		if ( get_transient( 'openplug_translations_alone_' . $id ) ) {
			delete_transient( 'openplug_translations_alone_' . $id );
			$data['notice'] = __( 'You changed more than words, so this page is on its own now: later changes of the original don’t arrive here. In the panel “Languages” you can go back.', 'openplug-translations' );
		}
		return $data;
	}
	$post = get_post( $id );
	if ( true === may_change_language( $id ) ) {
		foreach ( array( main_language()['code'] => main_language() ) + other_languages() as $other => $language ) {
			$data['choose'][] = array(
				'value' => (string) $other,
				'label' => $language['name'],
			);
		}
	}
	if ( main_language()['code'] !== $code && ! $group['links'] ) {
		$data['text'] = __( 'This page exists only in this language. To say that it is the translation of another, open that one in Translations.', 'openplug-translations' );
	}
	$data['ready']  = $post && 'publish' === $post->post_status;
	$data['online'] = array();
	foreach ( other_languages() as $other => $language ) {
		$other = (string) $other;
		if ( $other === $code ) {
			continue;
		}
		$state           = state_in( $id, $other );
		$data['links'][] = array(
			'name'  => $language['name'],
			'state' => $state,
			'word'  => state_words( $state )[1],
			'icon'  => state_words( $state )[2],
			'url'   => $may && $post && can_translate( $post, $other ) ? translate_url( $id, $other ) : '',
		);
		if ( isset( $group['links'][ $other ] ) && 'publish' === get_post_status( $group['links'][ $other ]['object_id'] ) ) {
			$data['online'][] = $language['name'];
		}
	}
	if ( $post && 'auto-draft' === $post->post_status ) {
		$data['text'] = __( 'Save the page first, then you can translate it.', 'openplug-translations' );
	} elseif ( $data['online'] && ! in_array( $post->post_status, array( 'publish', 'private', 'future' ), true ) ) {
		/* translators: %s: names of languages. */
		$data['text'] = sprintf( __( 'This page is not online, but its translation still is: %s.', 'openplug-translations' ), implode( ', ', $data['online'] ) );
	}
	return $data;
}

/**
 * Loads the panel in the block editor.
 */
function load_panel() {
	$screen = get_current_screen();
	$post   = get_post();
	if ( ! $screen || 'post' !== $screen->base || ! $post || ! in_array( $post->post_type, translatable_types(), true ) ) {
		return;
	}
	$bases = array();
	foreach ( array_intersect( get_object_taxonomies( $post->post_type ), translatable_taxonomies() ) as $taxonomy ) {
		$bases[] = get_taxonomy( $taxonomy )->rest_base ? get_taxonomy( $taxonomy )->rest_base : $taxonomy;
	}
	wp_enqueue_script( 'openplug-translations-panel', plugins_url( 'assets/panel.js', __DIR__ ), array( 'wp-plugins', 'wp-element', 'wp-components', 'wp-data', 'wp-i18n', 'wp-api-fetch', 'wp-edit-post', 'wp-editor', 'wp-notices' ), VERSION, true );
	wp_enqueue_style( 'openplug-translations-state', plugins_url( 'assets/state.css', __DIR__ ), array( 'dashicons' ), VERSION );
	wp_localize_script(
		'openplug-translations-panel',
		'openplugPanel',
		array(
			'change' => add_query_arg(
				array(
					'action'   => 'openplug_translations_pair',
					'id'       => $post->ID,
					'_wpnonce' => wp_create_nonce( 'openplug_translations_pair' ),
				),
				admin_url( 'admin-ajax.php' )
			),
			'url'    => add_query_arg(
				array(
					'action'   => 'openplug_translations_states',
					'id'       => $post->ID,
					'_wpnonce' => wp_create_nonce( 'openplug_translations_states' ),
				),
				admin_url( 'admin-ajax.php' )
			),
			'lists'  => $bases,
			'data'   => panel_data( $post->ID ),
		)
	);
}

/**
 * The same in the classic editor.
 *
 * @param \WP_Post $post Post.
 */
function render_box( $post ) {
	$data = panel_data( $post->ID );
	if ( $data['choose'] ) {
		wp_nonce_field( 'openplug_translations_box', 'openplug_translations_box' );
		echo '<p><label for="openplug-is-in">' . esc_html__( 'This page is in', 'openplug-translations' ) . '</label> <select id="openplug-is-in" name="openplug_is_in">';
		foreach ( $data['choose'] as $one ) {
			echo '<option value="' . esc_attr( $one['value'] ) . '"' . selected( $data['code'], $one['value'], false ) . '>' . esc_html( $one['label'] ) . '</option>';
		}
		echo '</select></p>';
	} else {
		/* translators: %s: name of a language. */
		echo '<p>' . esc_html( sprintf( __( 'This is in %s.', 'openplug-translations' ), $data['language'] ) ) . '</p>';
	}
	if ( $data['links'] ) {
		echo '<ul class="openplug-box">';
		foreach ( $data['links'] as $link ) {
			echo '<li>' . ( $link['url'] && 'auto-draft' !== $post->post_status ? '<a href="' . esc_url( $link['url'] ) . '">' . esc_html( $link['name'] ) . '</a>' : esc_html( $link['name'] ) ) . ' ' . state_html( $link['state'] ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped by state_html().
		}
		echo '</ul>';
	}
	echo '' === $data['text'] ? '' : '<p>' . esc_html( $data['text'] ) . '</p>';
	echo $data['button'] ? '<p><a class="button" href="' . esc_url( $data['button']['url'] ) . '">' . esc_html( $data['button']['text'] ) . '</a></p>' : '';
	if ( '' !== $data['separate'] ) {
		wp_nonce_field( 'openplug_translations_box', 'openplug_translations_box' );
		echo '<p><label><input type="checkbox" name="openplug_separate" value="1"> ' . esc_html__( 'They are not the same page: separate them when I save', 'openplug-translations' ) . '</label></p>';
	}
	echo '' === $data['notice'] ? '' : '<p><strong>' . esc_html( $data['notice'] ) . '</strong></p>';
}

/**
 * The language a list of the dashboard is showing.
 *
 * @return string Code, or all.
 */
function listed_language() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only chooses what to show.
	$asked = isset( $_GET[ QUERY_VAR ] ) && is_string( $_GET[ QUERY_VAR ] ) ? sanitize_key( $_GET[ QUERY_VAR ] ) : '';
	$trash = isset( $_GET['post_status'] ) && 'trash' === $_GET['post_status'];
	// phpcs:enable
	if ( 'all' === $asked || isset( other_languages()[ $asked ] ) ) {
		return $asked;
	}
	return '' === $asked && $trash ? 'all' : main_language()['code'];
}

/**
 * Languages to choose from above a list.
 *
 * @return string[] Code => name.
 */
function listed_names() {
	$names = array( main_language()['code'] => main_language()['name'] );
	foreach ( other_languages() as $code => $language ) {
		$names[ (string) $code ] = $language['name'];
	}
	return $names + array( 'all' => __( 'All languages', 'openplug-translations' ) );
}

/**
 * Prints what the column of a list says of a post or of a term.
 *
 * @param int    $id   ID.
 * @param string $kind post or term.
 * @return string HTML.
 */
function column_html( $id, $kind = 'post' ) {
	$group = group_of( $id, $kind );
	if ( $group['original'] !== (int) $id ) {
		$from = 'term' === $kind ? get_term( $group['original'] ) : get_post( $group['original'] );
		$name = $from instanceof \WP_Term ? $from->name : ( $from ? post_name( $from ) : '' );
		$text = strtoupper( language_of_object( $id, $kind ) );
		/* translators: 1: short name of a language, 2: title of a page. */
		return esc_html( '' === $name ? $text : sprintf( __( '%1$s, from “%2$s”', 'openplug-translations' ), $text, $name ) );
	}
	$html = '';
	$own  = language_of_object( $id, $kind );
	foreach ( other_languages() as $code => $language ) {
		$code = (string) $code;
		if ( $code === $own ) {
			continue;
		}
		if ( 'term' === $kind ) {
			$state = isset( $group['links'][ $code ] ) ? 'ready' : 'missing';
			$url   = current_user_can( 'manage_options' ) ? settings()->url( 'texts', array( 'to' => $code ) ) : '';
		} else {
			$state = state_in( $id, $code );
			$post  = get_post( $id );
			$url   = current_user_can( capability() ) && $post && 'trash' !== $post->post_status && can_translate( $post, $code ) ? translate_url( $id, $code ) : '';
		}
		list( , $word, $icon ) = state_words( $state );
		/* translators: 1: name of a language, 2: state, such as Draft. */
		$title = sprintf( __( '%1$s: %2$s', 'openplug-translations' ), $language['name'], $word );
		$inner = '<span class="dashicons dashicons-' . esc_attr( $icon ) . '" aria-hidden="true"></span><span aria-hidden="true">' . esc_html( strtoupper( $code ) ) . '</span><span class="screen-reader-text">' . esc_html( $title ) . '</span>';
		$class = 'openplug-state is-' . $state;
		$html .= '' === $url ? '<span class="' . esc_attr( $class ) . '" title="' . esc_attr( $title ) . '">' . $inner . '</span> ' : '<a class="' . esc_attr( $class ) . '" title="' . esc_attr( $title ) . '" href="' . esc_url( $url ) . '">' . $inner . '</a> ';
	}
	return $html;
}

/**
 * Adds our column before the date.
 *
 * @param string[] $columns Columns.
 * @return string[]
 */
function add_column( $columns ) {
	$new = array();
	foreach ( $columns as $name => $label ) {
		if ( in_array( $name, array( 'comments', 'date', 'posts' ), true ) && ! isset( $new['openplug_languages'] ) ) {
			$new['openplug_languages'] = __( 'Languages', 'openplug-translations' );
		}
		$new[ $name ] = $label;
	}
	return $new + array( 'openplug_languages' => __( 'Languages', 'openplug-translations' ) );
}

/**
 * Columns and filters of the lists.
 */
function register_lists() {
	foreach ( translatable_types() as $type ) {
		add_filter( "manage_{$type}_posts_columns", __NAMESPACE__ . '\\add_column', 20 );
		add_action(
			"manage_{$type}_posts_custom_column",
			static function ( $column, $id ) {
				if ( 'openplug_languages' === $column ) {
					static $primed = false;
					if ( ! $primed ) {
						$primed = true;
						prime( wp_list_pluck( array_filter( (array) $GLOBALS['wp_query']->posts, 'is_object' ), 'ID' ) );
					}
					echo column_html( (int) $id ); // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped there.
				}
			},
			10,
			2
		);
	}
	foreach ( translatable_taxonomies() as $taxonomy ) {
		add_filter( "manage_edit-{$taxonomy}_columns", __NAMESPACE__ . '\\add_column', 20 );
		add_filter(
			"manage_{$taxonomy}_custom_column",
			static function ( $html, $column, $id ) {
				return 'openplug_languages' === $column ? column_html( (int) $id, 'term' ) : $html;
			},
			10,
			3
		);
		add_filter(
			"views_edit-{$taxonomy}",
			static function ( $views ) use ( $taxonomy ) {
				$here = listed_language();
				foreach ( listed_names() as $code => $name ) {
					$url                          = add_query_arg(
						array_filter(
							array(
								'taxonomy'  => $taxonomy,
								'post_type' => isset( $GLOBALS['typenow'] ) && 'post' !== $GLOBALS['typenow'] ? $GLOBALS['typenow'] : '',
								QUERY_VAR   => $code,
							)
						),
						admin_url( 'edit-tags.php' )
					);
					$views[ 'openplug-' . $code ] = '<a href="' . esc_url( $url ) . '"' . ( (string) $code === $here ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( $name ) . '</a>';
				}
				return $views;
			}
		);
	}
}

if ( is_active() ) {
	add_action( 'admin_init', __NAMESPACE__ . '\\register_lists' );
	add_action( 'enqueue_block_editor_assets', __NAMESPACE__ . '\\load_panel' );
	add_action(
		'add_meta_boxes',
		static function ( $type ) {
			if ( in_array( $type, translatable_types(), true ) ) {
				add_meta_box( 'openplug-translations', __( 'Languages', 'openplug-translations' ), __NAMESPACE__ . '\\render_box', $type, 'side', 'high', array( '__back_compat_meta_box' => true ) );
			}
		}
	);
	add_action(
		'admin_enqueue_scripts',
		static function () {
			$screen = get_current_screen();
			if ( $screen && in_array( $screen->base, array( 'edit', 'edit-tags', 'post' ), true ) ) {
				wp_enqueue_style( 'openplug-translations-state', plugins_url( 'assets/state.css', __DIR__ ), array( 'dashicons' ), VERSION );
			}
		}
	);
	add_action(
		'wp_ajax_openplug_translations_states',
		static function () {
			check_ajax_referer( 'openplug_translations_states' );
			$id = isset( $_GET['id'] ) && is_scalar( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
			if ( ! $id || ! has_language( $id ) || ! current_user_can( 'edit_post', $id ) ) {
				wp_send_json_error( null, 403 );
			}
			wp_send_json_success( panel_data( $id ) );
		}
	);
	// "This page is in…" and "Separate", in the block editor.
	add_action(
		'wp_ajax_openplug_translations_pair',
		static function () {
			check_ajax_referer( 'openplug_translations_pair' );
			$id   = isset( $_GET['id'] ) && is_scalar( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
			$code = isset( $_POST['language'] ) && is_string( $_POST['language'] ) ? sanitize_key( $_POST['language'] ) : '';
			if ( ! $id || ! has_language( $id ) || ! current_user_can( 'edit_post', $id ) ) {
				wp_send_json_error( array( 'message' => __( 'You are not allowed to change this page. Nothing has changed.', 'openplug-translations' ) ), 403 );
			}
			$done = '' === $code ? separate_page( $id ) : change_language( $id, $code );
			if ( is_wp_error( $done ) ) {
				wp_send_json_error( array( 'message' => $done->get_error_message() ) );
			}
			$about = array( 'page-' . $id => get_the_title( $id ) );
			if ( '' === $code ) {
				way_back(
					'connect-pages',
					array(
						'page'        => $done['original'],
						'translation' => $id,
						'language'    => $done['language'],
						'follow'      => 'follows' === $done['mode'],
					),
					array(),
					$about
				);
			} elseif ( $done !== $code ) {
				way_back(
					'set-page-language',
					array(
						'page'     => $id,
						'language' => $done,
					),
					array(),
					$about
				);
			}
			History::note_message( '' === $code ? __( 'Page separated from its original', 'openplug-translations' ) : __( 'Language of a page changed', 'openplug-translations' ), (string) get_edit_post_link( $id, 'raw' ) );
			wp_send_json_success( panel_data( $id ) );
		}
	);
	// The same two in the classic editor: they are saved with the page.
	add_action(
		'save_post',
		static function ( $id ) {
			if ( is_saving() || ! isset( $_POST['openplug_translations_box'], $_POST['post_ID'] ) || absint( $_POST['post_ID'] ) !== $id || ! is_string( $_POST['openplug_translations_box'] ) || ! wp_verify_nonce( sanitize_key( $_POST['openplug_translations_box'] ), 'openplug_translations_box' ) ) {
				return;
			}
			static $done = false;
			if ( $done || wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) ) {
				return;
			}
			$done = true; // Changing the page saves it again.
			if ( ! empty( $_POST['openplug_separate'] ) ) {
				separate_page( $id );
			} elseif ( isset( $_POST['openplug_is_in'] ) && is_string( $_POST['openplug_is_in'] ) ) {
				change_language( $id, sanitize_key( $_POST['openplug_is_in'] ) );
			}
		},
		99
	);
	// The lists begin with the main language: a page and its translations are not three pages.
	add_action(
		'pre_get_posts',
		static function ( $query ) {
			if ( is_admin() && $query->is_main_query() && 'edit.php' === $GLOBALS['pagenow'] && ! $query->get( QUERY_VAR ) ) {
				$type = $query->get( 'post_type' );
				if ( in_array( '' === $type ? 'post' : $type, translatable_types(), true ) ) {
					$query->set( QUERY_VAR, listed_language() );
				}
			}
		}
	);
	add_action(
		'restrict_manage_posts',
		static function ( $type, $which = 'top' ) {
			if ( 'top' !== $which || ! in_array( $type, translatable_types(), true ) ) {
				return;
			}
			echo '<label class="screen-reader-text" for="openplug-lang">' . esc_html__( 'Language', 'openplug-translations' ) . '</label><select name="' . esc_attr( QUERY_VAR ) . '" id="openplug-lang">';
			foreach ( listed_names() as $code => $name ) {
				echo '<option value="' . esc_attr( $code ) . '"' . selected( listed_language(), (string) $code, false ) . '>' . esc_html( $name ) . '</option>';
			}
			echo '</select>';
		},
		10,
		2
	);
	// The numbers above the list count what is in it. Each link keeps the language.
	add_action(
		'load-edit.php',
		static function () {
			add_filter(
				'wp_count_posts',
				static function ( $counts, $type ) {
					global $wpdb;
					$screen = get_current_screen();
					if ( ! $screen || $screen->post_type !== $type || ! in_array( $type, translatable_types(), true ) || 'all' === listed_language() ) {
						return $counts;
					}
					// phpcs:ignore WordPress.DB -- Once, on the list of the dashboard.
					$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_status, COUNT(*) AS number FROM {$wpdb->posts} WHERE post_type = %s" . language_sql( $wpdb->posts . '.ID', listed_language() ) . ' GROUP BY post_status', $type ) );
					$now  = array_column( (array) $rows, 'number', 'post_status' );
					foreach ( array_keys( get_object_vars( $counts ) ) as $status ) {
						if ( 'trash' !== $status ) { // The Trash shows every language.
							$counts->$status = isset( $now[ $status ] ) ? (int) $now[ $status ] : 0;
						}
					}
					return $counts;
				},
				20,
				2
			);
			$screen = get_current_screen();
			add_filter(
				'views_' . $screen->id,
				static function ( $views ) use ( $screen ) {
					global $wpdb;
					$asked = listed_language();
					if ( isset( $views['mine'] ) && 'all' !== $asked && in_array( $screen->post_type, translatable_types(), true ) ) {
						// WordPress counts those in every language.
						// phpcs:ignore WordPress.DB -- Once, on the list of the dashboard.
						$mine          = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_author = %d AND post_status NOT IN ('trash','auto-draft','inherit')" . language_sql( $wpdb->posts . '.ID', $asked ), $screen->post_type, get_current_user_id() ) );
						$views['mine'] = preg_replace( '~\([^)]*\)</span>~', '(' . number_format_i18n( $mine ) . ')</span>', $views['mine'] );
					}
					if ( main_language()['code'] === $asked ) {
						return $views;
					}
					return array_map(
						static function ( $view ) use ( $asked ) {
							return preg_replace_callback(
								'~href="([^"]+)"~',
								static function ( $match ) use ( $asked ) {
									return false === strpos( $match[1], 'post_status=trash' ) ? 'href="' . esc_url( add_query_arg( QUERY_VAR, $asked, html_entity_decode( $match[1] ) ) ) . '"' : $match[0];
								},
								$view
							);
						},
						(array) $views
					);
				}
			);
		}
	);
	// Categories to choose from are those of the language of the page.
	add_filter(
		'get_terms_args',
		static function ( $args, $taxonomies ) {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			if ( ! $screen || ! empty( $args[ QUERY_VAR ] ) || ! $taxonomies || array_diff( (array) $taxonomies, translatable_taxonomies() ) ) {
				return $args;
			}
			foreach ( array( 'include', 'slug', 'name', 'term_taxonomy_id', 'object_ids' ) as $name ) {
				if ( ! empty( $args[ $name ] ) ) {
					return $args; // Asked one by one.
				}
			}
			if ( 'edit-tags' === $screen->base ) {
				$args[ QUERY_VAR ] = listed_language();
			} elseif ( 'post' === $screen->base && get_post() ) {
				$args[ QUERY_VAR ] = post_language( get_post()->ID );
			}
			return $args;
		},
		10,
		2
	);
}
