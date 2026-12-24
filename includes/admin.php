<?php
/**
 * The page of the plugin: its tabs, who can do what, and the forms.
 *
 * Everything works also without JavaScript, except the preview and saving by itself.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * Describes the page. Who only translates sees the pages; languages and settings are for administrators.
 *
 * @return array
 */
function settings_page() {
	$admin = did_action( 'init' ) && current_user_can( 'manage_options' );
	$page  = array(
		'name'       => 'OPTranslations',
		'title'      => __( 'Translations', 'openplug-translations' ),
		'menu'       => __( 'Translations', 'openplug-translations' ),
		'main'       => array( 27, 'M2 3h10v8H7l-3 2.500V11H2zM14 7h4v8h-2v2.500L13 15H8v-2.500h1.500V13H16V9h-2zM6.300 5L4.500 9.500h1.200l.3-.9h2l.3.9h1.200L7.700 5zM7 6.500l.6 1.200H6.400z' ),
		'intro'      => esc_html__( 'Your site in other languages: the original on one side, your translation on the other.', 'openplug-translations' ),
		'capability' => $admin || ! did_action( 'init' ) ? 'manage_options' : capability(),
		'overview'   => __NAMESPACE__ . '\\overview',
		'load'       => __NAMESPACE__ . '\\load_page',
		'tabs'       => array(
			'pages' => array(
				'title'  => __( 'Dashboard', 'openplug-translations' ),
				'render' => __NAMESPACE__ . '\\render_pages',
			),
			'tasks' => array(
				'title'  => __( 'Tasks', 'openplug-translations' ),
				'count'  => count_my_tasks(),
				'render' => __NAMESPACE__ . '\\render_tasks',
			),
		),
	);
	if ( ! $admin ) {
		return $page;
	}
	$page['tabs'] += array(
		'texts'    => array(
			'title'  => __( 'Texts of the site', 'openplug-translations' ),
			'render' => __NAMESPACE__ . '\\render_texts',
		),
		'words'    => array(
			'title'  => __( 'Glossary', 'openplug-translations' ),
			'render' => __NAMESPACE__ . '\\render_words',
		),
		'improve'  => array(
			'title'  => __( 'Improve translations', 'openplug-translations' ),
			'render' => __NAMESPACE__ . '\\render_improve',
		),
		'settings' => array(
			'title'    => __( 'Settings', 'openplug-translations' ),
			'before'   => static function () {
				render_languages();
				render_people();
				render_shop();
			},
			'sections' => setting_sections(),
			'render'   => __NAMESPACE__ . '\\render_domains',
		),
	);
	if ( '' !== whole_page() ) {
		// The import, and the files for translators, take the place of the settings.
		$page['tabs']['settings'] = array(
			'title'  => __( 'Settings', 'openplug-translations' ),
			'render' => whole_page(),
		);
	} elseif ( is_active() ) {
		$page['tabs']['settings']['preview'] = static function () {
			render_site_preview();
		};
	}
	if ( ! empty( $_GET['fields'] ) && isset( $_GET['tab'] ) && 'settings' === $_GET['tab'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses what to show.
		$page['tabs']['settings'] = array(
			'title'  => __( 'Settings', 'openplug-translations' ),
			'render' => __NAMESPACE__ . '\\render_field_rules',
		);
	}
	if ( ! rival() ) {
		$page['setup'] = setup_steps();
	}
	return $page;
}

/**
 * Settings, in groups.
 *
 * @return array[]
 */
function setting_sections() {
	$types = array();
	foreach ( possible_types() as $type => $name ) {
		$types[ $type ] = $name;
	}
	// Categories that an import found in one language only: they can be taken off the list.
	foreach ( array_map( 'strval', (array) settings()->get( 'single' ) ) as $name ) {
		if ( ! isset( $types[ $name ] ) && taxonomy_exists( $name ) ) {
			$types[ $name ] = get_taxonomy( $name )->labels->name;
		}
	}
	$fields   = is_active() ? possible_fields() : array();
	$last = array(
		'title'  => __( 'Advanced', 'openplug-translations' ),
		'text'   => __( 'What has no translation, and what happens if you delete the plugin.', 'openplug-translations' ),
		'id'     => 'advanced',
		'closed' => true,
		'fields' => array(
			'single'    => array(
				'type'    => 'checks',
				'label'   => __( 'Content in one language only', 'openplug-translations' ),
				'options' => $types,
				'help'    => __( 'What you choose here has no translations, and appears in every language as it is. Pictures always do.', 'openplug-translations' ),
				'local'   => true,
			),
			'fields'    => array(
				'type'    => 'checks',
				'label'   => __( 'Custom fields to translate', 'openplug-translations' ),
				'options' => $fields,
				'help'    => __( 'Choose those that visitors read. They appear in the editor with the other sentences, also on the pages you have already translated. The texts of ACF are always there, and are not in this list.', 'openplug-translations' ),
				'local'   => true,
			),
			'on_delete' => array(
				'type'    => 'radio',
				'label'   => __( 'If the plugin is deleted', 'openplug-translations' ),
				'options' => array(
					'draft' => array( __( 'Keep translated pages as drafts', 'openplug-translations' ), __( 'Visitors don’t see them, and you can still use them.', 'openplug-translations' ) ),
					'trash' => array( __( 'Move translated pages to the Trash', 'openplug-translations' ), __( 'With their categories and tags. WordPress empties the Trash by itself after some days.', 'openplug-translations' ) ),
				),
			),
		),
	);
	if ( ! $fields ) {
		unset( $last['fields']['fields'] );
	}
	// Open: what almost every site looks at. The others say in one line what they are for, and are right as they are.
	return array_merge(
		array(
			array(
				'title'  => __( 'Where visitors change language', 'openplug-translations' ),
				'text'   => __( 'Visitors see it when the first translated page is online. It leads to the same page in the other language.', 'openplug-translations' ),
				'id'     => 'switcher',
				'fields' => switcher_fields(),
			),
		),
		// Each file describes its own settings.
		content_sections(),
		switcher_sections(),
		address_sections(),
		sync_sections(),
		service_sections(),
		people_sections(),
		shop_sections(),
		array( $last )
	);
}

/**
 * Where the switcher goes and what it looks like: the same choices in the first steps and in Settings.
 *
 * @return array[]
 */
function switcher_fields() {
	$frame  = static function ( $inside ) {
		return '<svg viewBox="0 0 150 76" xmlns="http://www.w3.org/2000/svg"><rect x=".5" y=".5" width="149" height="75" rx="5" fill="#fff" stroke="#c3c4c7"/><path d="M12 13h22" stroke="#50575e" stroke-width="4" stroke-linecap="round"/><path d="M12 34h80M12 44h104M12 54h64" stroke="#dcdcde" stroke-width="4" stroke-linecap="round"/>' . $inside . '</svg>';
	};
	$menu   = '<path d="M72 13h12M92 13h12" stroke="#c3c4c7" stroke-width="4" stroke-linecap="round"/>';
	$fields = array(
		'place' => array(
			'type'        => 'cards',
			'label'       => __( 'Place', 'openplug-translations' ),
			'recommended' => 'menu',
			'options'     => array(
				'menu'   => array( __( 'In the menu', 'openplug-translations' ), __( 'After the last item.', 'openplug-translations' ), $frame( $menu . '<path d="M116 13h22" stroke="#3858e9" stroke-width="6" stroke-linecap="round"/>' ) ),
				'corner' => array( __( 'In a corner', 'openplug-translations' ), __( 'Always in sight, at the bottom.', 'openplug-translations' ), $frame( $menu . '<rect x="8" y="59" width="40" height="11" rx="5.5" fill="#3858e9"/>' ) ),
				'none'   => array( __( 'I place it myself', 'openplug-translations' ), __( 'With the block “Languages”, or a menu item with the address #openplug-languages.', 'openplug-translations' ), $frame( $menu . '<rect x="98" y="48" width="40" height="18" rx="3" fill="none" stroke="#3858e9" stroke-dasharray="3 2"/><path d="M118 53v8M114 57h8" stroke="#3858e9"/>' ) ),
			),
		),
		'look'  => array(
			'type'    => 'cards',
			'label'   => __( 'Look', 'openplug-translations' ),
			'when'    => array( 'place' => array( 'menu', 'corner' ) ),
			'options' => array(
				'names' => array( __( 'Names', 'openplug-translations' ), 'English  Italiano' ),
				'short' => array( __( 'Short codes', 'openplug-translations' ), 'EN  IT' ),
				'drop'  => array( __( 'A list that opens', 'openplug-translations' ), __( 'Best with three languages or more.', 'openplug-translations' ) ),
			),
		),
	);
	$places = (array) get_registered_nav_menus();
	if ( ! wp_is_block_theme() && count( $places ) > 1 ) {
		$options = array( '' => __( 'The main one', 'openplug-translations' ) );
		foreach ( $places as $name => $label ) {
			$options[ sanitize_key( $name ) ] = $label;
		}
		$fields['location'] = array(
			'type'    => 'select',
			'label'   => __( 'Which menu', 'openplug-translations' ),
			'when'    => array( 'place' => array( 'menu' ) ),
			'options' => $options,
		);
	}
	return $fields;
}

/**
 * Before the page is shown: loads its style and scripts.
 */
function load_page() {
	add_action(
		'admin_enqueue_scripts',
		static function () {
			wp_enqueue_style( 'openplug-translations-state', plugins_url( 'assets/state.css', __DIR__ ), array( 'dashicons' ), VERSION );
			wp_enqueue_style( 'openplug-translations-admin', plugins_url( 'assets/admin.css', __DIR__ ), array( 'openplug-translations-settings' ), VERSION );
			wp_enqueue_style( 'openplug-translations-list', plugins_url( 'assets/list.css', __DIR__ ), array( 'openplug-translations-admin' ), VERSION );
			wp_enqueue_script( 'openplug-translations-list', plugins_url( 'assets/list.js', __DIR__ ), array( 'openplug-translations-settings' ), VERSION, true );
			wp_localize_script(
				'openplug-translations-list',
				'openplugList',
				array(
					'bulk' => add_query_arg(
						array(
							'action'      => 'openplug_translations_bulk',
							'_ajax_nonce' => wp_create_nonce( 'openplug_translations_bulk_step' ),
						),
						admin_url( 'admin-ajax.php' )
					),
				)
			);
			wp_enqueue_script( 'openplug-translations-admin', plugins_url( 'assets/admin.js', __DIR__ ), array( 'openplug-translations-settings' ), VERSION, true );
			wp_localize_script(
				'openplug-translations-admin',
				'openplugTranslations',
				array(
					'suggest' => suggest_words(),
					'job'     => add_query_arg(
						array(
							'action'      => 'openplug_translations_job',
							'_ajax_nonce' => wp_create_nonce( 'openplug_translations_job' ),
						),
						admin_url( 'admin-ajax.php' )
					),
				)
			);
			load_texts();
			editor_assets();
		},
		20
	);
	if ( is_editing() ) {
		add_filter(
			'admin_body_class',
			static function ( $classes ) {
				return $classes . ' folded openplug-translating'; // The menu of WordPress steps aside.
			}
		);
	}
}

/**
 * Whether a page is being translated.
 *
 * @return bool
 */
function is_editing() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses what to show.
	return ! empty( $_GET['translate'] ) && ! empty( $_GET['to'] ) && is_active();
}

add_filter(
	'option_page_capability_openplug_translations',
	static function () {
		return 'manage_options'; // The page is open to who translates, its settings are not.
	},
	99
);

/**
 * Words, color and icon of a state.
 *
 * @param string $state State.
 * @return string[] Class, word and dashicon.
 */
function state_words( $state ) {
	$words = array(
		'ready'    => array( 'good', __( 'Ready', 'openplug-translations' ), 'yes-alt' ),
		'changed'  => array( 'warning', __( 'Original changed', 'openplug-translations' ), 'update' ),
		'waiting'  => array( 'warning', __( 'To update', 'openplug-translations' ), 'upload' ),
		'review'   => array( 'off', __( 'To read', 'openplug-translations' ), 'visibility' ),
		'draft'    => array( 'off', __( 'Draft', 'openplug-translations' ), 'edit' ),
		'missing'  => array( 'off', __( 'Missing', 'openplug-translations' ), 'plus-alt2' ),
		'skip'     => array( 'off', __( 'Not to translate', 'openplug-translations' ), 'hidden' ),
		'original' => array( 'good', __( 'Original', 'openplug-translations' ), 'yes-alt' ),
	);
	return $words[ $state ];
}

/**
 * A state as HTML.
 *
 * @param string $state State.
 * @return string
 */
function state_html( $state ) {
	list( $class, $word, $icon ) = state_words( $state );
	return '<span class="openplug-state is-' . esc_attr( $state ) . ' openplug-' . esc_attr( $class ) . '-state"><span class="dashicons dashicons-' . esc_attr( $icon ) . '" aria-hidden="true"></span>' . esc_html( $word ) . '</span>';
}

/**
 * Address of the editor of a translation.
 *
 * @param int    $id   Original.
 * @param string $code Language.
 * @return string
 */
function translate_url( $id, $code ) {
	return settings()->url(
		'pages',
		array(
			'translate' => $id,
			'to'        => $code,
		)
	);
}

/**
 * Prints a small form with one button.
 *
 * @param string $action  Action, without the first part.
 * @param string $button  Text of the button.
 * @param array  $fields  Name => value of what it sends.
 * @param string $ask     Question before going on, or empty.
 * @param string $classes Classes of the button.
 */
function button_form( $action, $button, array $fields = array(), $ask = '', $classes = 'button' ) {
	settings()->open_form( 'openplug_translations_' . $action );
	foreach ( $fields as $key => $value ) {
		echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '">';
	}
	echo '<button type="submit" class="' . esc_attr( $classes ) . '"' . ( '' === $ask ? '' : ' data-openplug-confirm="' . esc_attr( $ask ) . '" data-openplug-yes="' . esc_attr( $button ) . '"' ) . '>' . esc_html( $button ) . '</button></form>';
}

/**
 * Handles a form: checks who sent it, then runs it.
 *
 * @param string   $action     Name, without the first part.
 * @param callable $do         Gets the language and the ID that were sent.
 * @param string   $capability Who may send it. Empty: who translates, and each page is checked too.
 */
function on_form( $action, $do, $capability = 'manage_options' ) {
	add_action(
		'admin_post_openplug_translations_' . $action,
		static function () use ( $action, $do, $capability ) {
			check_admin_referer( 'openplug_translations_' . $action );
			if ( ! current_user_can( '' === $capability ? capability() : $capability ) ) {
				wp_die( esc_html__( 'You are not allowed to do this.', 'openplug-translations' ), '', array( 'response' => 403 ) );
			}
			// These change something, and it is worth a line, also when there is no button to go back.
			if ( in_array( $action, array( 'update', 'unpark', 'offline', 'give_up', 'add', 'remove', 'pairs', 'approve', 'attach', 'detach', 'file_yes', 'swaps', 'style', 'improve_save' ), true ) ) {
				History::way();
			}
			// phpcs:disable WordPress.Security.NonceVerification -- Checked above.
			$code = isset( $_POST['to'] ) && is_string( $_POST['to'] ) ? sanitize_key( $_POST['to'] ) : '';
			$do( $code, isset( $_POST['id'] ) && is_scalar( $_POST['id'] ) ? absint( $_POST['id'] ) : 0 );
			// phpcs:enable
			settings()->finish( 'pages' );
		}
	);
}

/**
 * What was sent in a field with many values.
 *
 * @param string $name Field.
 * @return string[]
 */
function sent_list( $name ) {
	// phpcs:ignore WordPress.Security -- The caller checked the nonce. Each text is cleaned by who saves it: they are plain text with marks such as <1>.
	return isset( $_POST[ $name ] ) && is_array( $_POST[ $name ] ) ? array_filter( wp_unslash( $_POST[ $name ] ), 'is_string' ) : array();
}
