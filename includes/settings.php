<?php
/**
 * The page of a plugin: how things are, what to do, the first steps and the settings. The same way in every plugin.
 *
 * What a page is made of, and how to describe it, is in sdk/INTERFACE.md.
 *
 * Shared by the OpenPlugWP plugins: edit sdk/ui/settings.php, not the copies.
 *
 * @package OpenPlug
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * One option (an array) and the page that edits it.
 */
final class Settings {

	/**
	 * Option name, also used as settings group.
	 *
	 * @var string
	 */
	private $option;

	/**
	 * Values used until the user saves something else.
	 *
	 * @var array
	 */
	private $defaults;

	/**
	 * Returns title, menu, parent, and tabs. Called late, so it can translate.
	 *
	 * @var callable
	 */
	private $schema;

	/**
	 * Schema, once built.
	 *
	 * @var array|null
	 */
	private $built;

	/**
	 * Whether the form was already cleaned in this request. The first time an option is saved,
	 * WordPress cleans it twice, and the second time there is no tab any more.
	 *
	 * @var bool
	 */
	private $cleaned = false;

	/**
	 * What was typed in a step that was refused, to show it again.
	 *
	 * @var array
	 */
	private $typed = array();

	/**
	 * Name WordPress gives to the page.
	 *
	 * @var string
	 */
	private $hook = '';

	/**
	 * Constructor.
	 *
	 * @param string   $option   Option name.
	 * @param array    $defaults Default values.
	 * @param callable $schema   Returns the page description.
	 */
	public function __construct( $option, array $defaults, $schema ) {
		$this->option   = $option;
		$this->defaults = $defaults;
		$this->schema   = $schema;

		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'update_option_' . $option, array( $this, 'remember' ), 10, 2 );
		add_action(
			'add_option_' . $option,
			function ( $name, $value ) {
				$this->remember( array(), $value );
			},
			10,
			2
		);
		add_action( 'admin_init', array( $this, 'register' ) );
		add_action( 'admin_post_openplug-translations-setup', array( $this, 'handle_setup' ) );
		add_action( 'admin_post_openplug-translations-switch', array( $this, 'handle_switch' ) );
		add_action( 'wp_ajax_openplug-translations-switch', array( $this, 'handle_switch' ) );
		if ( is_admin() ) {
			add_filter( 'openplug_suite', array( $this, 'present' ) );
			add_filter(
				'openplug_suite_count',
				static function ( $count ) {
					return $count + 1;
				}
			);
		}
	}

	/**
	 * One value, or all of them.
	 *
	 * @param string|null $key Setting name.
	 * @return mixed
	 */
	public function get( $key = null ) {
		$values = array_merge( $this->defaults, (array) get_option( $this->option, array() ) );
		if ( null === $key ) {
			return $values;
		}
		return isset( $values[ $key ] ) ? $values[ $key ] : null;
	}

	/**
	 * A text that visitors read, in one of the languages of the site.
	 *
	 * @param string $key      Setting name.
	 * @param string $language Code of the language, or empty for the one of the page being shown.
	 * @return string
	 */
	public function text( $key, $language = '' ) {
		if ( '' === $language && function_exists( __NAMESPACE__ . '\\current_language' ) ) {
			$language = current_language();
		}
		$others = (array) $this->get( '_lang' );
		$text   = '' !== $language && isset( $others[ $language ][ $key ] ) && '' !== $others[ $language ][ $key ] ? $others[ $language ][ $key ] : (string) $this->get( $key );

		/**
		 * Filters a text of the settings that visitors read.
		 *
		 * @param string $text     Text.
		 * @param string $name     Where it is: option and setting, such as openplug_consent[title].
		 * @param string $language Code of the language, or empty.
		 */
		return (string) apply_filters( 'openplug_text', $text, $this->option . '[' . $key . ']', $language );
	}

	/**
	 * Languages of the site other than the main one, when the texts can be written in each.
	 *
	 * @return array Code => name.
	 */
	private function other_languages() {
		return function_exists( __NAMESPACE__ . '\\languages' ) ? array_slice( languages(), 1, null, true ) : array();
	}

	/**
	 * Changes some values from code.
	 *
	 * @param array $values New values.
	 */
	public function update( array $values ) {
		update_option( $this->option, array_merge( (array) get_option( $this->option, array() ), $values ) );
	}

	/**
	 * Page description.
	 *
	 * @return array
	 */
	private function schema() {
		if ( null === $this->built ) {
			$this->built = array_merge(
				array(
					'parent'     => Suite::PAGE,
					'capability' => 'manage_options',
					'slug'       => 'openplug-translations',
				),
				call_user_func( $this->schema )
			);
		}
		return $this->built;
	}

	/**
	 * Address of the page.
	 *
	 * @param string $tab  Tab name.
	 * @param array  $args Extra query arguments.
	 * @return string
	 */
	public function url( $tab = '', array $args = array() ) {
		$schema = $this->schema();
		if ( '' !== $tab ) {
			$args = array_merge( array( 'tab' => $tab ), $args );
		}
		$base = false !== strpos( $schema['parent'], '.php' ) ? $schema['parent'] : 'admin.php';
		return add_query_arg( array_merge( array( 'page' => $schema['slug'] ), $args ), admin_url( $base ) );
	}

	/**
	 * Ends an admin-post.php action: back to a tab, with a message.
	 *
	 * @param string $tab     Tab name.
	 * @param string $message Plain text message, or empty for none.
	 * @param string $type    success, error, warning or info.
	 * @param array  $args    Extra query arguments.
	 */
	public function finish( $tab, $message = '', $type = 'success', array $args = array() ) {
		if ( '' !== $message ) {
			if ( ! in_array( $type, array( 'error', 'info' ), true ) ) {
				History::note_message( $message, $this->url( $tab ) );
			}
			add_settings_error( $this->option, 'openplug', $message . ( 'error' === $type ? '' : History::link() ), $type );
			set_transient( 'settings_errors', get_settings_errors(), 30 );
			$args['settings-updated'] = 'true';
		}
		wp_safe_redirect( $this->url( $tab, $args ) );
		exit;
	}

	/**
	 * Opens a form handled by admin-post.php. The handler calls verify().
	 *
	 * @param string $action Action name.
	 */
	public function open_form( $action ) {
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
		wp_nonce_field( $action );
	}

	/**
	 * Checks nonce and capability of an admin-post.php action.
	 *
	 * @param string $action Action name.
	 */
	public function verify( $action ) {
		check_admin_referer( $action );
		if ( ! current_user_can( $this->schema()['capability'] ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'openplug-translations' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Adds the plugin to those that Home shows.
	 *
	 * @param array $members Plugins, by slug.
	 * @return array
	 */
	public function present( $members ) {
		$schema                 = $this->schema();
		$members['openplug-translations'] = array(
			'name'       => $schema['menu'],
			'title'      => isset( $schema['name'] ) ? $schema['name'] : $schema['title'],
			'text'       => isset( $schema['intro'] ) ? wp_strip_all_tags( $schema['intro'] ) : '',
			'icon'       => $this->icon(),
			'url'        => $this->url(),
			'capability' => $schema['capability'],
			'overview'   => isset( $schema['overview'] ) ? $schema['overview'] : null,
			'setup'      => $this->needs_setup(),
			'export'     => array( $this, 'export' ),
			'import'     => array( $this, 'import' ),
			'places'     => array( $this, 'places' ),
		);
		return $members;
	}

	/**
	 * The groups of settings, for the command palette.
	 *
	 * @return array[] Each with label, words (names of the settings in it) and url.
	 */
	public function places() {
		$places = array();
		foreach ( $this->schema()['tabs'] as $tab => $page ) {
			foreach ( isset( $page['sections'] ) ? $page['sections'] : array() as $number => $section ) {
				$places[] = array(
					'label' => isset( $section['title'] ) ? $section['title'] : $page['title'],
					'words' => wp_strip_all_tags( implode( ' ', array_filter( array_column( $section['fields'], 'label' ), 'is_string' ) ) ),
					'url'   => $this->url( $tab ) . '#openplug-group-' . ( isset( $section['id'] ) ? $section['id'] : $number ),
				);
			}
		}
		return $places;
	}

	/**
	 * Drawing of the plugin.
	 *
	 * @return string SVG.
	 */
	private function icon() {
		$file = __DIR__ . '/icon.svg';
		return is_readable( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions -- A file of ours.
	}

	/**
	 * Every field of the page, whatever its tab.
	 *
	 * @return array
	 */
	private function all_fields() {
		$fields = array();
		foreach ( array_keys( $this->schema()['tabs'] ) as $tab ) {
			$fields += $this->fields( $tab );
		}
		return $fields;
	}

	/**
	 * Settings that can go to another site: not the secrets, nor what exists only here.
	 *
	 * @return array
	 */
	public function export() {
		$values = array();
		foreach ( $this->all_fields() as $key => $field ) {
			if ( empty( $field['local'] ) && ! in_array( $field['type'], array( 'password', 'page', 'image' ), true ) ) {
				$values[ $key ] = $this->get( $key );
				foreach ( empty( $field['translate'] ) ? array() : (array) $this->get( '_lang' ) as $language => $texts ) {
					if ( isset( $texts[ $key ] ) ) {
						$values['_lang'][ $language ][ $key ] = $texts[ $key ];
					}
				}
			}
		}
		return $values;
	}

	/**
	 * Takes the settings of another site, each one cleaned as if it was typed.
	 *
	 * @param array $values Values, by setting.
	 */
	public function import( array $values ) {
		$clean = array();
		foreach ( $this->all_fields() as $key => $field ) {
			if ( isset( $values[ $key ] ) && empty( $field['local'] ) && ! in_array( $field['type'], array( 'password', 'page', 'image' ), true ) ) {
				$value         = 'lines' === $field['type'] && is_array( $values[ $key ] ) ? implode( "\n", array_filter( $values[ $key ], 'is_scalar' ) ) : $values[ $key ];
				$clean[ $key ] = $this->clean( $field, $value, $this->get( $key ) );
				foreach ( ! empty( $field['translate'] ) && isset( $values['_lang'] ) && is_array( $values['_lang'] ) ? $values['_lang'] : array() as $language => $texts ) {
					if ( isset( $texts[ $key ] ) && preg_match( '/^[\w-]{2,20}$/', (string) $language ) ) {
						$clean['_lang'][ $language ][ $key ] = $this->clean( $field, $texts[ $key ], '' );
					}
				}
			}
		}
		$this->update( $clean );
	}

	/**
	 * Who the plugin is, for the list of what the plugins can do.
	 *
	 * @return array
	 */
	public function about() {
		$schema = $this->schema();
		return array(
			'name'       => isset( $schema['name'] ) ? $schema['name'] : $schema['title'],
			'version'    => VERSION,
			'text'       => isset( $schema['intro'] ) ? self::plain( $schema['intro'] ) : '',
			'url'        => $this->url(),
			'capability' => $schema['capability'],
		);
	}

	/**
	 * The actions every plugin has: how things are, reading the settings, changing them.
	 *
	 * @return array[]
	 */
	public function actions() {
		$schema  = $this->schema();
		$name    = $this->about()['name'];
		$actions = array();
		$who     = apply_filters( 'option_page_capability_' . $this->option, $schema['capability'] ); // phpcs:ignore WordPress.NamingConventions -- Of WordPress: who saves this page.
		if ( isset( $schema['overview'] ) ) {
			$actions['get-status'] = array(
				/* translators: %s: name of a plugin. */
				'label'       => sprintf( __( '%s: how things are', 'openplug-translations' ), $name ),
				'description' => 'Says whether all is well, in plain words, and lists what is left to do. Read it first, and again after your changes.',
				'returns'     => 'state (good, warning, bad, or off when the plugin is not doing its work), title, text, number with label, and todo: state, title, text, page and button of each thing left to do.',
				'run'         => array( $this, 'read_status' ),
			);
		}
		if ( $this->all_fields() ) {
			$actions['get-settings']    = array(
				/* translators: %s: name of a plugin. */
				'label'       => sprintf( __( '%s: read the settings', 'openplug-translations' ), $name ),
				'description' => 'Every setting, with what it is for, its value now, its first value and what it accepts. Passwords and keys are never shown: you only learn whether there is one.',
				'capability'  => $who,
				'input'       => array(
					'search' => array(
						'type'        => 'string',
						'description' => 'Only the settings with this word in the name, title, group or explanation.',
					),
				),
				'returns'     => 'settings: name, group, title, help, value, default, accepts (a JSON Schema), choices (value: meaning) and only_when, for one that counts only when another has a certain value; languages, when texts can be written in more than one.',
				'run'         => array( $this, 'read_settings' ),
			);
			$actions['change-settings'] = array(
				/* translators: %s: name of a plugin. */
				'label'       => sprintf( __( '%s: change the settings', 'openplug-translations' ), $name ),
				'description' => 'Changes one or more settings; the others stay as they are. Names and accepted values are in get-settings. If one value is wrong, none is changed.',
				'capability'  => $who,
				'kind'        => 'change',
				'input'       => array(
					'changes'  => array(
						'type'                 => 'object',
						'description'          => 'Name of the setting: new value.',
						'minProperties'        => 1,
						'additionalProperties' => true,
					),
					'language' => array(
						'type'        => 'string',
						'description' => 'Code of one of the other languages of the site, to write there the texts that visitors read. Without it, the main language.',
					),
					'preview'  => array(
						'type'        => 'boolean',
						'description' => 'true: says what would change, and changes nothing.',
					),
				),
				'required'    => array( 'changes' ),
				'returns'     => 'done, changed (name, before, after), notes, and undo: the action and the input that put the values of before back.',
				'run'         => array( $this, 'change_settings' ),
			);
		}
		return $actions;
	}

	/**
	 * A text of the interface without its HTML.
	 *
	 * @param mixed $text Text.
	 * @return string
	 */
	public static function plain( $text ) {
		return trim( html_entity_decode( wp_strip_all_tags( preg_replace( '~<(br|/p|/li)[^>]*>~i', ' ', (string) $text ) ), ENT_QUOTES, 'UTF-8' ) );
	}

	/**
	 * Action: how things are.
	 *
	 * @return array
	 */
	public function read_status() {
		$now  = (array) call_user_func( $this->schema()['overview'] );
		$todo = array();
		foreach ( isset( $now['todo'] ) ? $now['todo'] : array() as $item ) {
			$todo[] = array(
				'state'  => isset( $item['state'] ) ? $item['state'] : 'warning',
				'title'  => self::plain( isset( $item['title'] ) ? $item['title'] : '' ),
				'text'   => self::plain( isset( $item['text'] ) ? $item['text'] : '' ),
				'page'   => isset( $item['url'] ) ? html_entity_decode( $item['url'] ) : '',
				'button' => self::plain( isset( $item['button'] ) ? $item['button'] : '' ),
			);
		}
		return array(
			'state'  => isset( $now['state'] ) ? $now['state'] : 'off',
			'title'  => self::plain( isset( $now['title'] ) ? $now['title'] : '' ),
			'text'   => self::plain( isset( $now['text'] ) ? $now['text'] : '' ),
			'number' => isset( $now['number'] ) ? (string) $now['number'] : '',
			'label'  => self::plain( isset( $now['label'] ) ? $now['label'] : '' ),
			'todo'   => $todo,
			'page'   => $this->url(),
		);
	}

	/**
	 * What a setting accepts, as a JSON Schema.
	 *
	 * @param array $field Field description.
	 * @return array
	 */
	private function accepts( array $field ) {
		$options = isset( $field['options'] ) ? array_map( 'strval', array_keys( $field['options'] ) ) : array();
		switch ( $field['type'] ) {
			case 'checkbox':
				return array( 'type' => 'boolean' );
			case 'checks':
				return array(
					'type'  => 'array',
					'items' => array(
						'type' => 'string',
						'enum' => $options,
					),
				);
			case 'select':
			case 'radio':
			case 'cards':
				return array(
					'type' => 'string',
					'enum' => $options,
				);
			case 'number':
				return array( 'type' => 'integer' ) + array_filter(
					array(
						'minimum' => isset( $field['min'] ) ? (int) $field['min'] : null,
						'maximum' => isset( $field['max'] ) ? (int) $field['max'] : null,
					),
					'is_int'
				);
			case 'page':
				return array(
					'type'        => 'integer',
					'minimum'     => 0,
					'description' => 'ID of a page, or 0 for none.',
				);
			case 'image':
				return array(
					'type'        => 'integer',
					'minimum'     => 0,
					'description' => 'ID of a picture in the Media Library, or 0 for none.',
				);
			case 'lines':
				return array(
					'type'  => 'array',
					'items' => array( 'type' => 'string' ),
				);
			case 'color':
				return array(
					'type'        => 'string',
					'description' => 'Such as #1e1e1e, or empty for the one of the theme.',
				);
			case 'email':
				return array(
					'type'        => 'string',
					'description' => 'An email address, or empty.',
				);
			case 'url':
				return array(
					'type'        => 'string',
					'description' => 'A full address, with https://, or empty.',
				);
			case 'html':
				return array(
					'type'        => 'string',
					'description' => 'Text with simple HTML.',
				);
			default:
				return array( 'type' => 'string' );
		}
	}

	/**
	 * A value as it is shown to who reads the settings from outside.
	 *
	 * @param array $field Field description.
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private function outward( array $field, $value ) {
		switch ( $field['type'] ) {
			case 'password':
				return empty( $value ) ? '' : '(there is one, not shown)';
			case 'checkbox':
				return ! empty( $value );
			case 'checks':
			case 'lines':
				return array_values( is_array( $value ) ? $value : array_filter( explode( "\n", (string) $value ), 'strlen' ) );
			case 'number':
			case 'page':
			case 'image':
				return (int) $value;
			default:
				return is_scalar( $value ) ? (string) $value : ( null === $value ? '' : $value );
		}
	}

	/**
	 * Action: every setting, explained.
	 *
	 * @param array $input Input.
	 * @return array
	 */
	public function read_settings( array $input ) {
		$search = isset( $input['search'] ) ? trim( $input['search'] ) : '';
		$others = $this->other_languages();
		$texts  = (array) $this->get( '_lang' );
		$list   = array();
		foreach ( $this->schema()['tabs'] as $tab ) {
			foreach ( isset( $tab['sections'] ) ? $tab['sections'] : array() as $section ) {
				foreach ( $section['fields'] as $key => $field ) {
					$item = array(
						'name'    => $key,
						'group'   => self::plain( isset( $section['title'] ) ? $section['title'] : $tab['title'] ),
						'title'   => self::plain( $field['label'] ),
						'help'    => trim( self::plain( isset( $field['text'] ) ? $field['text'] : '' ) . ' ' . self::plain( isset( $field['help'] ) ? $field['help'] : '' ) ),
						'value'   => $this->outward( $field, $this->get( $key ) ),
						'default' => $this->outward( $field, isset( $this->defaults[ $key ] ) ? $this->defaults[ $key ] : null ),
						'accepts' => $this->accepts( $field ),
					);
					if ( '' !== $search && false === stripos( implode( ' ', array( $key, $item['group'], $item['title'], $item['help'] ) ), $search ) ) {
						continue;
					}
					foreach ( isset( $field['options'] ) ? $field['options'] : array() as $option => $means ) {
						$item['choices'][ (string) $option ] = self::plain( is_array( $means ) ? implode( ': ', array_filter( array( $means[0], isset( $means[1] ) ? $means[1] : '' ) ) ) : $means );
					}
					if ( isset( $field['recommended'] ) ) {
						$item['recommended'] = (string) $field['recommended'];
					}
					if ( isset( $field['when'] ) ) {
						$item['only_when'] = $field['when'];
						$item['counts']    = $this->applies( $field );
					}
					if ( ! empty( $field['translate'] ) && $others ) {
						foreach ( array_keys( $others ) as $language ) {
							$item['in_other_languages'][ $language ] = isset( $texts[ $language ][ $key ] ) ? $texts[ $language ][ $key ] : '';
						}
					}
					$list[] = $item;
				}
			}
		}
		return array( 'settings' => $list ) + ( $others ? array( 'languages' => languages() ) : array() );
	}

	/**
	 * Action: changes some settings, all or none.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public function change_settings( array $input ) {
		$fields   = $this->all_fields();
		$language = isset( $input['language'] ) ? $input['language'] : '';
		if ( '' !== $language ) {
			$all = function_exists( __NAMESPACE__ . '\\languages' ) ? languages() : array();
			if ( ! isset( $all[ $language ] ) ) {
				/* translators: %s: codes of languages. */
				return $this->refuse( sprintf( __( 'This language is not one of those of the site: %s.', 'openplug-translations' ), $all ? implode( ', ', array_keys( $all ) ) : get_locale() ) );
			}
			$language = array_key_first( $all ) === $language ? '' : $language;
		}
		$texts   = (array) $this->get( '_lang' );
		$values  = array();
		$changed = array();
		$before  = array();
		$secrets = false;
		$names   = array();
		$lines   = array();
		foreach ( $input['changes'] as $key => $value ) {
			if ( ! isset( $fields[ $key ] ) ) {
				/* translators: 1: name of a setting, 2: names of settings. */
				return $this->refuse( sprintf( __( 'There is no setting called %1$s. Those there are: %2$s.', 'openplug-translations' ), $key, implode( ', ', array_keys( $fields ) ) ) );
			}
			$field = $fields[ $key ];
			if ( '' !== $language && empty( $field['translate'] ) ) {
				/* translators: %s: name of a setting. */
				return $this->refuse( sprintf( __( '%s is the same in every language: change it without "language".', 'openplug-translations' ), $key ) );
			}
			$accepts = $this->accepts( $field );
			$value   = 'string' === $accepts['type'] && is_scalar( $value ) && ! is_bool( $value ) ? (string) $value : $value;
			$valid   = rest_validate_value_from_schema( $value, $accepts, $key );
			if ( is_wp_error( $valid ) ) {
				return $this->refuse( $valid->get_error_message() );
			}
			$value = rest_sanitize_value_from_schema( $value, $accepts, $key );
			$old   = '' === $language ? $this->get( $key ) : ( isset( $texts[ $language ][ $key ] ) ? $texts[ $language ][ $key ] : '' );
			$said  = count( get_settings_errors( $this->option ) );
			$new   = $this->clean( $field, 'lines' === $field['type'] ? implode( "\n", $value ) : $value, $old );
			$wrong = array_slice( get_settings_errors( $this->option ), $said );
			if ( $wrong && $new === $old ) { // The plugin has said why it did not take it.
				return $this->refuse( self::plain( $wrong[0]['message'] ) );
			}
			if ( is_string( $value ) && '' !== trim( $value ) && ( '' === $new || ( 'color' === $field['type'] && 0 !== strcasecmp( $value, (string) $new ) ) ) ) {
				/* translators: %s: name of a setting. */
				return $this->refuse( sprintf( __( 'The value for %s is not one it can take.', 'openplug-translations' ), $key ) );
			}
			if ( $new === $old || ( is_scalar( $new ) && is_scalar( $old ) && (string) $new === (string) $old ) ) {
				continue;
			}
			$changed[] = array(
				'name'   => $key,
				'before' => $this->outward( $field, $old ),
				'after'  => $this->outward( $field, $new ),
			);
			$names[]   = self::plain( isset( $field['label'] ) ? $field['label'] : $key );
			$lines[]   = array( end( $names ), $this->in_words( $field, $old ), 'password' === $field['type'] ? __( 'Another one', 'openplug-translations' ) : $this->in_words( $field, $new ) );
			if ( 'password' === $field['type'] ) {
				$secrets = true;
			} else {
				$before[ $key ] = $this->outward( $field, $old );
			}
			if ( '' === $language ) {
				$values[ $key ] = $new;
			} else {
				$texts[ $language ][ $key ] = $new;
				$values['_lang']            = $texts;
			}
		}
		if ( ! empty( $input['preview'] ) || ! $values ) {
			return array(
				'done'    => false,
				'changed' => $changed,
				'notes'   => array( $changed ? __( 'This is only what would change.', 'openplug-translations' ) : __( 'The settings are already like this.', 'openplug-translations' ) ),
			);
		}
		$saved = get_option( $this->option );
		if ( isset( $saved['_setup'] ) ) {
			$values['_setup'] = 'done';
		}
		$this->update( $values );
		$notes = array();
		foreach ( get_settings_errors( $this->option ) as $error ) {
			$notes[] = self::plain( $error['message'] );
		}
		if ( $secrets ) {
			$notes[] = __( 'The password or key of before cannot be put back: it is not kept.', 'openplug-translations' );
		}
		list( $text, , $more ) = $this->told( $names, $lines, null );
		return array(
			'done'    => true,
			'changed' => $changed,
			'notes'   => $notes,
			'history' => array( 'text' => $text ) + $more,
			'undo'    => $before ? array(
				'action' => 'openplug-translations/change-settings',
				'input'  => array( 'changes' => $before ) + ( '' === $language ? array() : array( 'language' => $language ) ),
			) : null,
		);
	}

	/**
	 * A value in words, for the history.
	 *
	 * @param array $field Field description.
	 * @param mixed $value Value.
	 * @return string
	 */
	private function in_words( array $field, $value ) {
		$options = isset( $field['options'] ) ? $field['options'] : array();
		$name    = static function ( $key ) use ( $options ) {
			$option = is_scalar( $key ) && isset( $options[ $key ] ) ? $options[ $key ] : $key;
			return self::plain( is_array( $option ) ? reset( $option ) : $option );
		};
		$value   = $this->outward( $field, $value );
		if ( is_bool( $value ) ) {
			return $value ? __( 'On', 'openplug-translations' ) : __( 'Off', 'openplug-translations' );
		}
		if ( 'password' === $field['type'] ) {
			return $value ? __( 'There is one', 'openplug-translations' ) : '';
		}
		if ( in_array( $field['type'], array( 'page', 'image' ), true ) ) {
			return $value && get_post( $value ) ? self::plain( get_the_title( $value ) ) : '';
		}
		return is_array( $value ) ? implode( ', ', array_map( $name, array_filter( $value, 'is_scalar' ) ) ) : $name( $value );
	}

	/**
	 * Writes in the history what a person changed in the settings: with the form, a switch or the first steps.
	 *
	 * @param mixed $old Values before.
	 * @param mixed $new Values now.
	 */
	public function remember( $old, $new ) {
		if ( History::quiet() || ! is_admin() || wp_doing_cron() || ! get_current_user_id() || ! did_action( 'admin_init' ) ) {
			return;
		}
		$old    = array_merge( $this->defaults, (array) $old );
		$new    = array_merge( $this->defaults, (array) $new );
		$lines  = array();
		$names  = array();
		$before = array(); // By language: the undo is one for each.
		$values = function ( $all, $language, $key ) {
			return '' === $language ? ( isset( $all[ $key ] ) ? $all[ $key ] : null ) : ( isset( $all['_lang'][ $language ][ $key ] ) ? $all['_lang'][ $language ][ $key ] : '' );
		};
		foreach ( $this->all_fields() as $key => $field ) {
			foreach ( array_merge( array( '' ), empty( $field['translate'] ) ? array() : array_map( 'strval', array_keys( $this->other_languages() ) ) ) as $language ) {
				$was = $values( $old, $language, $key );
				$now = $values( $new, $language, $key );
				if ( $was === $now || $this->outward( $field, $was ) === $this->outward( $field, $now ) && 'password' !== $field['type'] ) {
					continue;
				}
				$name    = self::plain( isset( $field['label'] ) ? $field['label'] : $key );
				$names[] = $name;
				$lines[] = array( $name . ( '' === $language ? '' : ' (' . $this->other_languages()[ $language ] . ')' ), $this->in_words( $field, $was ), 'password' === $field['type'] ? __( 'Another one', 'openplug-translations' ) : $this->in_words( $field, $now ) );
				if ( 'password' !== $field['type'] ) {
					$before[ $language ][ $key ] = $this->outward( $field, $was );
				}
			}
		}
		if ( ! $lines ) {
			return;
		}
		$undo = array();
		$now  = null;
		if ( array( '' ) === array_map( 'strval', array_keys( $before ) ) ) {
			foreach ( array_keys( $before[''] ) as $key ) {
				$now[ $key ] = $this->outward( $this->all_fields()[ $key ], $values( $new, '', $key ) );
			}
		}
		foreach ( $before as $language => $changes ) {
			$undo[] = array(
				'action' => 'openplug-translations/change-settings',
				'input'  => array( 'changes' => $changes ) + ( '' === $language ? array() : array( 'language' => (string) $language ) ),
			);
		}
		list( $text, , $more ) = $this->told( $names, $lines, $undo );
		$id                    = History::note( $text, $undo, array( 'own' => true ) + $more + ( null === $now ? array() : array( 'now' => $now ) ) );
		// WordPress says "Settings saved." only when nothing else was said: the same, with the way back.
		if ( $id && did_action( 'load-options.php' ) && ! get_settings_errors() ) {
			add_settings_error( 'general', 'settings_updated', esc_html__( 'Saved.', 'openplug-translations' ) . History::link(), 'success' );
		}
	}

	/**
	 * How the history tells a change of the settings.
	 *
	 * @param string[]   $names Names of the settings.
	 * @param array[]    $lines Name, before and after of each.
	 * @param array|null $undo  The way back.
	 * @return array Arguments of History::note().
	 */
	private function told( array $names, array $lines, $undo ) {
		return array(
			__( 'Settings changed', 'openplug-translations' ),
			$undo,
			array(
				'detail' => History::first_of( $names ),
				'lines'  => $lines,
				'url'    => $this->url( isset( $this->schema()['tabs']['settings'] ) ? 'settings' : '' ),
			),
		);
	}

	/**
	 * Says no to a change, and that nothing was touched.
	 *
	 * @param string $message Why.
	 * @return \WP_Error
	 */
	private function refuse( $message ) {
		return new \WP_Error( 'openplug_wrong_input', $message . ' ' . __( 'Nothing has changed.', 'openplug-translations' ), array( 'status' => 400 ) );
	}

	/**
	 * Adds the page to the menu, and a Settings link to the Plugins list.
	 */
	public function add_page() {
		global $pagenow;
		$schema = $this->schema();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only an address that moved.
		if ( Suite::PAGE === $schema['parent'] && 'admin.php' !== $pagenow && isset( $_GET['page'] ) && $schema['slug'] === $_GET['page'] && current_user_can( $schema['capability'] ) ) {
			wp_safe_redirect( add_query_arg( array_map( 'rawurlencode', array_filter( wp_unslash( $_GET ), 'is_string' ) ), admin_url( 'admin.php' ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Goes in an address, encoded.
			exit;
		}
		// phpcs:enable
		if ( empty( $schema['main'] ) ) {
			$screen = add_submenu_page( $schema['parent'], $schema['title'], $schema['menu'], $schema['capability'], $schema['slug'], array( $this, 'render' ) );
		} else {
			$screen = $this->add_main_menu( $schema );
		}
		$this->hook = (string) $screen;
		if ( isset( $schema['load'] ) ) {
			add_action( 'load-' . $screen, $schema['load'] ); // Before anything is printed.
		}
		add_action(
			'admin_enqueue_scripts',
			function ( $current ) use ( $screen ) {
				if ( $screen && $current === $screen ) {
					$this->assets();
				}
			}
		);
		add_filter(
			'plugin_action_links_openplug-translations/openplug-translations.php',
			function ( $links ) use ( $schema ) {
				if ( current_user_can( $schema['capability'] ) ) {
					array_unshift( $links, sprintf( '<a href="%s">%s</a>', esc_url( $this->url() ), esc_html__( 'Settings', 'openplug-translations' ) ) );
				}
				return $links;
			}
		);
	}

	/**
	 * Gives the plugin its own place in the menu, with a line for each tab: for what people open often.
	 *
	 * "main" is an array: where it goes, as WordPress counts, and the shape of its icon (an SVG path in a square of 20).
	 *
	 * @param array $schema Page description.
	 * @return string Name WordPress gives to the page.
	 */
	private function add_main_menu( array $schema ) {
		$slug   = $schema['slug'];
		$screen = add_menu_page( $schema['title'], $schema['menu'], $schema['capability'], $slug, array( $this, 'render' ), Suite::mark( $schema['main'][1] ), $schema['main'][0] );
		$first  = (string) array_key_first( $schema['tabs'] );
		if ( count( $schema['tabs'] ) > 1 ) {
			foreach ( $schema['tabs'] as $tab => $page ) {
				if ( $tab === $first ) {
					add_submenu_page( $slug, $schema['title'], $page['title'], $schema['capability'], $slug, array( $this, 'render' ) );
				} else {
					add_submenu_page( $slug, $page['title'], $page['title'], $schema['capability'], 'admin.php?page=' . $slug . '&amp;tab=' . $tab );
				}
			}
			add_filter(
				'submenu_file',
				function ( $file ) use ( $slug, $schema, $first ) {
					$tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses which line is lit.
					return $this->is_here() && $tab !== $first && isset( $schema['tabs'][ $tab ] ) ? 'admin.php?page=' . $slug . '&amp;tab=' . $tab : $file;
				}
			);
		}
		return (string) $screen;
	}

	/**
	 * Whether this is the page of the plugin. For the scripts and the notices of its own.
	 *
	 * @return bool
	 */
	public function is_here() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && '' !== $this->hook && $screen->id === $this->hook;
	}

	/**
	 * Loads the style and the script of the page.
	 */
	public function assets() {
		foreach ( $this->all_fields() as $field ) {
			if ( 'image' === $field['type'] ) {
				wp_enqueue_media();
				break;
			}
		}
		wp_enqueue_style( 'openplug-translations-settings', plugins_url( 'settings.css', __FILE__ ), array(), VERSION );
		wp_enqueue_script( 'openplug-translations-settings', plugins_url( 'settings.js', __FILE__ ), array(), VERSION, true );
		wp_localize_script(
			'openplug-translations-settings',
			'openplugWords',
			array(
				'saved'   => __( 'Saved.', 'openplug-translations' ),
				'undo'    => __( 'Undo', 'openplug-translations' ),
				'more'    => __( 'More', 'openplug-translations' ),
				'failed'  => __( 'It was not saved. Check the connection and try again.', 'openplug-translations' ),
				'yes'     => __( 'Yes, go on', 'openplug-translations' ),
				'no'      => __( 'Cancel', 'openplug-translations' ),
				'copied'  => __( 'Copied.', 'openplug-translations' ),
				'show'    => __( 'Show', 'openplug-translations' ),
				'hide'    => __( 'Hide', 'openplug-translations' ),
				'choose'  => __( 'Choose a picture', 'openplug-translations' ),
				/* translators: %s: a word to type. */
				'type'    => __( 'To go on, type %s', 'openplug-translations' ),
				'nothing' => __( 'No setting with these words.', 'openplug-translations' ),
			)
		);
	}

	/**
	 * Registers the option with the Settings API.
	 */
	public function register() {
		register_setting(
			$this->option,
			$this->option,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
			)
		);
		add_filter(
			'option_page_capability_' . $this->option,
			function () {
				return $this->schema()['capability'];
			}
		);
	}

	/**
	 * All fields of one tab.
	 *
	 * @param string $tab Tab name.
	 * @return array
	 */
	private function fields( $tab ) {
		$tabs   = $this->schema()['tabs'];
		$fields = array();
		if ( isset( $tabs[ $tab ]['sections'] ) ) {
			foreach ( $tabs[ $tab ]['sections'] as $section ) {
				$fields += $section['fields'];
			}
		}
		return $fields;
	}

	/**
	 * Cleans the values of the submitted tab and keeps those of the others.
	 *
	 * @param mixed $input Submitted value.
	 * @return array
	 */
	public function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		if ( ! isset( $input['_tab'] ) ) {
			// Saved from code. From a form, without a tab there is no way to check the values.
			return did_action( 'load-options.php' ) && ! $this->cleaned ? (array) get_option( $this->option, array() ) : $input;
		}
		$saved = (array) get_option( $this->option, array() );
		foreach ( $this->fields( $input['_tab'] ) as $key => $field ) {
			$old           = isset( $saved[ $key ] ) ? $saved[ $key ] : ( isset( $this->defaults[ $key ] ) ? $this->defaults[ $key ] : null );
			$saved[ $key ] = $this->clean( $field, isset( $input[ $key ] ) ? $input[ $key ] : null, $old );
			if ( ! empty( $field['translate'] ) ) {
				foreach ( array_keys( $this->other_languages() ) as $language ) {
					$text = isset( $input['_lang'][ $language ][ $key ] ) ? (string) $this->clean( $field, $input['_lang'][ $language ][ $key ], '' ) : '';
					if ( '' !== $text ) {
						$saved['_lang'][ $language ][ $key ] = $text;
					} else {
						unset( $saved['_lang'][ $language ][ $key ] );
					}
				}
			}
		}
		if ( isset( $saved['_setup'] ) ) {
			$saved['_setup'] = 'done'; // Who fills in the settings needs no steps.
		}
		$this->cleaned = true;
		return $saved;
	}

	/**
	 * Cleans one value according to its type.
	 *
	 * @param array $field Field description.
	 * @param mixed $value Submitted value.
	 * @param mixed $old   Previous value.
	 * @return mixed
	 */
	private function clean( array $field, $value, $old ) {
		if ( isset( $field['sanitize'] ) ) {
			return call_user_func( $field['sanitize'], $value, $old );
		}
		$options = isset( $field['options'] ) ? array_map( 'strval', array_keys( $field['options'] ) ) : array();
		$text    = is_scalar( $value ) ? (string) $value : '';

		switch ( $field['type'] ) {
			case 'checkbox':
				return empty( $value ) ? 0 : 1;
			case 'checks':
				return array_values( array_intersect( $options, array_map( 'strval', (array) $value ) ) );
			case 'select':
			case 'radio':
			case 'cards':
				return in_array( $text, $options, true ) ? $text : $old;
			case 'number':
				$number = (int) $text;
				$number = isset( $field['min'] ) ? max( $field['min'], $number ) : $number;
				return isset( $field['max'] ) ? min( $field['max'], $number ) : $number;
			case 'page':
			case 'image':
				return absint( $text );
			case 'color':
				return '' === $text ? '' : ( sanitize_hex_color( $text ) ? sanitize_hex_color( $text ) : $old );
			case 'email':
				return sanitize_email( $text );
			case 'url':
				return esc_url_raw( trim( $text ) );
			case 'html':
				return wp_kses_post( $text );
			case 'textarea':
				return sanitize_textarea_field( $text );
			case 'lines':
				return array_values( array_filter( array_map( 'trim', explode( "\n", wp_check_invalid_utf8( $text ) ) ), 'strlen' ) );
			default:
				return sanitize_text_field( $text );
		}
	}

	/**
	 * Prints the top of the page: drawing, name, one line, tabs.
	 *
	 * @param string $tab Tab being shown, or empty for none.
	 */
	private function render_top( $tab = '' ) {
		$schema = $this->schema();
		$tabs   = $schema['tabs'];
		$icon   = $this->icon();
		echo '<header class="openplug-top"><div class="openplug-name">';
		if ( $icon ) {
			echo '<span class="openplug-icon" aria-hidden="true">' . Suite::svg( $icon ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Cleaned by svg().
		}
		echo '<div><h1>' . esc_html( $schema['title'] ) . '</h1>';
		if ( ! empty( $schema['intro'] ) ) {
			echo '<p class="openplug-intro">' . wp_kses_post( $schema['intro'] ) . '</p>';
		}
		echo '</div>';
		Suite::switcher( $schema['slug'] );
		echo '</div>';
		if ( '' !== $tab && count( $tabs ) > 1 ) {
			echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Secondary menu', 'openplug-translations' ) . '">';
			foreach ( $tabs as $id => $item ) {
				printf(
					'<a href="%s" class="nav-tab%s"%s>%s%s</a>',
					esc_url( $this->url( $id ) ),
					$id === $tab ? ' nav-tab-active' : '',
					$id === $tab ? ' aria-current="page"' : '',
					esc_html( $item['title'] ),
					empty( $item['count'] ) ? '' : ' <span class="openplug-count">' . esc_html( $item['count'] ) . '</span>'
				);
			}
			echo '</nav>';
		}
		echo '</header><hr class="wp-header-end">'; // WordPress moves the notices here.
		if ( 'options-general.php' !== $schema['parent'] ) {
			settings_errors(); // WordPress prints them by itself only under Settings.
		}
	}

	/**
	 * Prints the page.
	 */
	public function render() {
		$schema = $this->schema();
		$tabs   = $schema['tabs'];
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only chooses what to show.
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : '';
		$step = isset( $_GET['setup'] ) ? sanitize_key( $_GET['setup'] ) : '';
		// phpcs:enable
		if ( ! empty( $schema['setup'] ) && ( '' !== $step || ( '' === $tab && $this->needs_setup() ) ) ) {
			$this->render_setup( $step );
			return;
		}
		$tab = isset( $tabs[ $tab ] ) ? $tab : (string) array_key_first( $tabs );

		echo '<div class="wrap openplug">';
		$this->render_top( $tab );
		if ( isset( $tabs[ $tab ]['before'] ) ) {
			call_user_func( $tabs[ $tab ]['before'] );
		}
		if ( isset( $tabs[ $tab ]['sections'] ) ) {
			$this->render_form( $tab );
		}
		if ( isset( $tabs[ $tab ]['render'] ) ) {
			call_user_func( $tabs[ $tab ]['render'] );
		}
		Actions::signpost();
		echo '</div>';
	}

	/**
	 * Prints the settings of a tab: an index when they are many, the groups, what they look like, and the button.
	 *
	 * @param string $tab Tab.
	 */
	private function render_form( $tab ) {
		$page     = $this->schema()['tabs'][ $tab ];
		$sections = $page['sections'];
		$index    = count( $sections ) > 3;
		$preview  = isset( $page['preview'] );
		$texts    = wp_list_filter( $this->fields( $tab ), array( 'translate' => true ) );
		$others   = $texts ? $this->other_languages() : array();

		echo '<div class="openplug-layout' . ( $index ? ' has-index' : '' ) . ( $preview ? ' has-preview' : '' ) . '">';
		if ( $index ) {
			echo '<nav class="openplug-index" aria-label="' . esc_attr__( 'Groups of settings', 'openplug-translations' ) . '"><p class="hide-if-no-js"><label class="screen-reader-text" for="openplug-find">' . esc_html__( 'Find a setting', 'openplug-translations' ) . '</label><input type="search" id="openplug-find" placeholder="' . esc_attr__( 'Find a setting', 'openplug-translations' ) . '"></p><ul>';
			foreach ( $sections as $number => $section ) {
				echo '<li><a href="#openplug-group-' . esc_attr( isset( $section['id'] ) ? $section['id'] : $number ) . '">' . esc_html( isset( $section['title'] ) ? $section['title'] : $page['title'] ) . '</a></li>';
			}
			echo '</ul></nav>';
		}
		echo '<form method="post" action="options.php" class="openplug-settings" data-unsaved="' . esc_attr__( 'You have changes that are not saved.', 'openplug-translations' ) . '">';
		settings_fields( $this->option );
		printf( '<input type="hidden" name="%s[_tab]" value="%s">', esc_attr( $this->option ), esc_attr( $tab ) );
		if ( $others ) {
			$all = languages();
			echo '<p class="openplug-languages hide-if-no-js" role="group" aria-label="' . esc_attr__( 'Language of the texts', 'openplug-translations' ) . '">';
			foreach ( $all as $language => $called ) {
				$main = array_key_first( $all ) === $language;
				printf( '<button type="button" class="openplug-pill" data-openplug-show="%s" aria-pressed="%s">%s</button> ', esc_attr( $main ? '' : $language ), $main ? 'true' : 'false', esc_html( $called ) );
			}
			echo '</p>';
		}
		foreach ( $sections as $number => $section ) {
			$this->open_panel( isset( $section['title'] ) ? $section['title'] : $page['title'], isset( $section['text'] ) ? $section['text'] : '', ! empty( $section['closed'] ), 'openplug-group-' . ( isset( $section['id'] ) ? $section['id'] : $number ) );
			echo '<table class="form-table" role="presentation">';
			foreach ( $section['fields'] as $key => $field ) {
				$this->render_field( $key, $field );
			}
			echo '</table>';
			$this->close_panel( ! empty( $section['closed'] ) );
		}
		echo '<div class="openplug-save">';
		submit_button( '', 'primary', 'submit', false );
		echo '<button type="reset" class="button hide-if-no-js">' . esc_html__( 'Discard', 'openplug-translations' ) . '</button><span class="openplug-unsaved" role="status"></span></div></form>';
		if ( $preview ) {
			echo '<aside class="openplug-preview" aria-label="' . esc_attr__( 'Preview', 'openplug-translations' ) . '">';
			call_user_func( $page['preview'] );
			echo '</aside>';
		}
		echo '</div>';
	}

	/**
	 * Whether the first steps are still to do. Who had the plugin before there were steps has done them.
	 *
	 * @return bool
	 */
	public function needs_setup() {
		if ( empty( $this->schema()['setup'] ) ) {
			return false;
		}
		$saved = get_option( $this->option );
		return is_array( $saved ) && isset( $saved['_setup'] ) && 'done' !== $saved['_setup'];
	}

	/**
	 * Starts the first steps. Called at activation, only when the plugin was never here: who updates
	 * goes on as before.
	 */
	public function begin() {
		if ( false === get_option( $this->option ) ) {
			add_option( $this->option, array( '_setup' => 'start' ) );
		}
	}

	/**
	 * A value as the first steps have it so far: they change nothing until a step proves that it works.
	 *
	 * @param string $key Setting name.
	 * @return mixed
	 */
	public function draft( $key ) {
		$draft = $this->get( '_draft' );
		return is_array( $draft ) && array_key_exists( $key, $draft ) ? $draft[ $key ] : $this->get( $key );
	}

	/**
	 * Prints one of the first steps.
	 *
	 * @param string $id Step asked for, or empty for the first one left to do.
	 */
	private function render_setup( $id ) {
		$steps = $this->schema()['setup'];
		if ( ! isset( $steps[ $id ] ) ) {
			$id = (string) $this->get( '_setup' );
			$id = isset( $steps[ $id ] ) ? $id : (string) array_key_first( $steps );
		}
		$step   = $steps[ $id ];
		$names  = array_keys( $steps );
		$number = array_search( $id, $names, true );
		$memory = $this->option . '_typed_' . get_current_user_id();
		$typed  = get_transient( $memory );
		$draft  = $this->get( '_draft' );
		$again  = is_array( $typed );
		if ( $again ) {
			delete_transient( $memory );
		}
		$this->typed = ( $again ? $typed : array() ) + ( is_array( $draft ) ? $draft : array() );

		echo '<div class="wrap openplug">';
		$this->render_top();
		echo '<section class="card openplug-panel openplug-setup">';
		echo count( $names ) > 1 ? '<ol class="openplug-steps">' : ''; // One step alone needs no list.
		foreach ( count( $names ) > 1 ? $names : array() as $place => $name ) {
			printf( '<li%s><span>%s</span>%s</li>', $place === $number ? ' aria-current="step"' : ( $place < $number ? ' class="is-done"' : '' ), $place < $number ? '&#10003;' : esc_html( number_format_i18n( $place + 1 ) ), esc_html( isset( $steps[ $name ]['short'] ) ? $steps[ $name ]['short'] : $steps[ $name ]['title'] ) );
		}
		echo count( $names ) > 1 ? '</ol>' : '';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="openplug-step"><input type="hidden" name="action" value="openplug-translations-setup"><input type="hidden" name="step" value="' . esc_attr( $id ) . '">';
		wp_nonce_field( 'openplug-translations-setup' );
		echo '<h2>' . esc_html( $step['title'] ) . '</h2>';
		if ( ! empty( $step['text'] ) ) {
			echo '<p class="openplug-lead">' . wp_kses_post( $step['text'] ) . '</p>';
		}
		if ( isset( $step['before'] ) ) {
			call_user_func( $step['before'] );
		}
		if ( ! empty( $step['fields'] ) ) {
			echo '<table class="form-table" role="presentation">';
			foreach ( $this->step_fields( $step ) as $key => $field ) {
				$this->render_field( $key, $field );
			}
			echo '</table>';
		}
		if ( isset( $step['render'] ) ) {
			call_user_func( $step['render'] );
		}
		if ( ! empty( $step['more'] ) ) {
			// What was filled in alone. Open when something is missing.
			echo '<details class="openplug-more"' . ( $again || ( ! empty( $step['open'] ) && call_user_func( $step['open'] ) ) ? ' open' : '' ) . '><summary>' . esc_html( isset( $step['more_title'] ) ? $step['more_title'] : __( 'More choices', 'openplug-translations' ) ) . '</summary><table class="form-table" role="presentation">';
			foreach ( $this->step_fields( array( 'fields' => $step['more'] ) ) as $key => $field ) {
				$this->render_field( $key, $field );
			}
			echo '</table></details>';
		}
		echo '<div class="openplug-step-buttons">';
		if ( $number ) {
			echo '<a class="button" href="' . esc_url( $this->url( '', array( 'setup' => $names[ $number - 1 ] ) ) ) . '">' . esc_html__( 'Back', 'openplug-translations' ) . '</a>';
		}
		$last = count( $names ) - 1 === $number;
		echo '<button type="submit" class="button button-primary button-hero">' . esc_html( isset( $step['button'] ) ? $step['button'] : ( $last ? __( 'Finish', 'openplug-translations' ) : __( 'Next', 'openplug-translations' ) ) ) . '</button>';
		echo '<button type="submit" class="button-link" name="skip" value="1" formnovalidate>' . esc_html( ! empty( $step['skip'] ) ? $step['skip'] : __( 'Skip, I do it myself', 'openplug-translations' ) ) . '</button>';
		echo '</div></form></section></div>';
	}

	/**
	 * Fields of a step: described there, or the name of one of the page.
	 *
	 * @param array $step Step.
	 * @return array
	 */
	private function step_fields( array $step ) {
		$all    = $this->all_fields();
		$fields = array();
		foreach ( isset( $step['fields'] ) ? $step['fields'] : array() as $key => $field ) {
			if ( is_array( $field ) ) {
				$field = array_merge( isset( $all[ $key ] ) ? $all[ $key ] : array(), $field );
				if ( isset( $field['type'] ) ) { // Otherwise the plugin took it out: wp-config.php decides it.
					$fields[ $key ] = $field;
				}
			} elseif ( isset( $all[ $field ] ) ) {
				$fields[ $field ] = $all[ $field ];
			}
		}
		return $fields;
	}

	/**
	 * Every field a step sends, those under "more" included.
	 *
	 * @param array $step Step.
	 * @return array
	 */
	private function sent_fields( array $step ) {
		return $this->step_fields( $step ) + $this->step_fields( array( 'fields' => isset( $step['more'] ) ? $step['more'] : array() ) );
	}

	/**
	 * Saves a step and goes to the next. A step with "save" can refuse, with a WP_Error, or change the values.
	 */
	public function handle_setup() {
		$this->verify( 'openplug-translations-setup' );
		$steps = isset( $this->schema()['setup'] ) ? $this->schema()['setup'] : array();
		$names = array_keys( $steps );
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- Checked by verify(); every value goes through clean().
		$id    = isset( $_POST['step'] ) ? sanitize_key( $_POST['step'] ) : '';
		$input = isset( $_POST[ $this->option ] ) && is_array( $_POST[ $this->option ] ) ? wp_unslash( $_POST[ $this->option ] ) : array();
		$skip  = ! empty( $_POST['skip'] );
		// phpcs:enable
		if ( ! isset( $steps[ $id ] ) ) {
			$this->finish( '' );
		}
		$place = array_search( $id, $names, true );
		if ( $skip && empty( $steps[ $id ]['skip'] ) ) {
			$this->update(
				array(
					'_setup' => 'done',
					'_draft' => array(),
				)
			);
			$this->finish( '' );
		}
		$values = array();
		if ( ! $skip ) {
			foreach ( $this->sent_fields( $steps[ $id ] ) as $key => $field ) {
				$values[ $key ] = $this->clean( $field, isset( $input[ $key ] ) ? $input[ $key ] : null, $this->draft( $key ) );
			}
			$answer = isset( $steps[ $id ]['save'] ) ? call_user_func( $steps[ $id ]['save'], $values ) : true;
			if ( is_wp_error( $answer ) ) {
				$secret = array_keys( wp_list_filter( $this->sent_fields( $steps[ $id ] ), array( 'type' => 'password' ) ) );
				set_transient( $this->option . '_typed_' . get_current_user_id(), array_diff_key( $values, array_flip( $secret ) ), 5 * MINUTE_IN_SECONDS );
				$this->finish( '', $answer->get_error_message(), 'error', array( 'setup' => $id ) );
			}
			$values = is_array( $answer ) ? $answer : $values;
			$before = $this->get( '_draft' );
			$before = is_array( $before ) ? $before : array();
			// A step with "draft" only remembers. The next one without makes it all real at once.
			$values = empty( $steps[ $id ]['draft'] ) ? array_merge( $before, $values, array( '_draft' => array() ) ) : array( '_draft' => array_merge( $before, $values ) );
		}
		$next = isset( $names[ $place + 1 ] ) ? $names[ $place + 1 ] : 'done';
		$this->update( array_merge( $values, array( '_setup' => $next ) ) );
		if ( 'done' === $next ) {
			$this->finish( '', $skip || empty( $steps[ $id ]['done'] ) ? '' : $steps[ $id ]['done'] );
		}
		$this->finish( '', '', 'success', array( 'setup' => $next ) );
	}

	/**
	 * Prints the main features, each with a switch that works at once.
	 *
	 * @param array $items Setting (a checkbox of the page) => title, text and, if there is more to choose, link (address, words).
	 */
	public function switches( array $items ) {
		echo '<ul class="openplug-switches">';
		foreach ( $items as $key => $item ) {
			$on = ! empty( $this->get( $key ) );
			echo '<li class="card openplug-switch"><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-openplug-switch="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '"><input type="hidden" name="action" value="openplug-translations-switch"><input type="hidden" name="key" value="' . esc_attr( $key ) . '">';
			wp_nonce_field( 'openplug-translations-switch', '_wpnonce', true, true );
			echo '<label><strong>' . esc_html( $item['title'] ) . '</strong><input type="checkbox" role="switch" name="on" value="1"' . checked( $on, true, false ) . '><span class="openplug-knob" aria-hidden="true"></span></label>';
			echo '<p>' . esc_html( $item['text'] ) . '</p>';
			if ( isset( $item['link'] ) ) {
				echo '<p><a href="' . esc_url( $item['link'][0] ) . '">' . esc_html( $item['link'][1] ) . '</a></p>';
			}
			echo '<button type="submit" class="button hide-if-js">' . esc_html__( 'Save', 'openplug-translations' ) . '</button></form></li>';
		}
		echo '</ul>';
	}

	/**
	 * Saves a switch.
	 */
	public function handle_switch() {
		$this->verify( 'openplug-translations-switch' );
		// phpcs:disable WordPress.Security.NonceVerification -- Checked by verify().
		$key    = isset( $_POST['key'] ) ? sanitize_key( $_POST['key'] ) : '';
		$wanted = empty( $_POST['on'] ) ? 0 : 1;
		// phpcs:enable
		$fields = $this->all_fields();
		if ( ! isset( $fields[ $key ] ) || 'checkbox' !== $fields[ $key ]['type'] ) {
			wp_die( esc_html__( 'This setting does not exist.', 'openplug-translations' ), '', array( 'response' => 400 ) );
		}
		$this->update( array( $key => $this->clean( $fields[ $key ], $wanted ? '1' : null, $this->get( $key ) ) ) );
		$errors = get_settings_errors( $this->option );
		if ( ! wp_doing_ajax() ) {
			$errors ? $this->finish( '', $errors[0]['message'], 'error' ) : $this->finish( '', __( 'Saved.', 'openplug-translations' ) );
		}
		wp_send_json_success(
			array(
				'on'      => ! empty( $this->get( $key ) ),
				'message' => $errors ? wp_strip_all_tags( $errors[0]['message'] ) : '',
			)
		);
	}

	/**
	 * Opens a group: a title, a line that says what it is for, and what belongs together.
	 *
	 * @param string $title  Title.
	 * @param string $text   What the group does, in one sentence. Can hold links.
	 * @param bool   $closed Whether it starts closed, for what few people need.
	 * @param string $id     Name of the group in the address of the page, if it has one.
	 */
	public function open_panel( $title, $text = '', $closed = false, $id = '' ) {
		$id = '' === $id ? '' : ' id="' . esc_attr( $id ) . '"';
		echo $closed ? '<details class="card openplug-panel"' . $id . '><summary class="openplug-head">' : '<section class="card openplug-panel"' . $id . '><div class="openplug-head">'; // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped above.
		echo '<h2>' . esc_html( $title ) . '</h2>';
		if ( '' !== $text ) {
			echo ( $closed ? '<span>' : '<p>' ) . wp_kses_post( $text ) . ( $closed ? '</span>' : '</p>' );
		}
		echo $closed ? '</summary>' : '</div>';
	}

	/**
	 * Closes a group.
	 *
	 * @param bool $closed The same given to open_panel().
	 */
	public function close_panel( $closed = false ) {
		echo $closed ? '</details>' : '</section>';
	}

	/**
	 * Says how things are, before anything else on the page.
	 *
	 * @param string        $state  good, warning, bad or off.
	 * @param string        $title  How things are, in a few words.
	 * @param string        $text   What it means or what to do. Can hold links.
	 * @param array         $facts  Name => value, plain text.
	 * @param callable|null $action Prints the main button of the page: the one that solves what the title says.
	 */
	public function status( $state, $title, $text = '', array $facts = array(), $action = null ) {
		$icons = array(
			'good'    => 'yes',
			'warning' => 'warning',
			'bad'     => 'no-alt',
			'off'     => 'minus',
		);
		echo '<section class="card openplug-panel openplug-status openplug-' . esc_attr( $state ) . '"><div class="openplug-head"><span class="openplug-face" aria-hidden="true"><span class="dashicons dashicons-' . esc_attr( $icons[ $state ] ) . '"></span></span><div><h2>' . esc_html( $title ) . '</h2>';
		if ( '' !== $text ) {
			echo '<p>' . wp_kses_post( $text ) . '</p>';
		}
		echo '</div>';
		if ( $action ) {
			echo '<div class="openplug-action">';
			call_user_func( $action );
			echo '</div>';
		}
		echo '</div>';
		if ( $facts ) {
			echo '<dl class="openplug-facts">';
			foreach ( $facts as $name => $value ) {
				echo '<div><dt>' . esc_html( $name ) . '</dt><dd>' . esc_html( $value ) . '</dd></div>';
			}
			echo '</dl>';
		}
		echo '</section>';
	}

	/**
	 * Prints what is left to do, the most important first. Nothing when there is nothing.
	 *
	 * @param array[] $items Each with state (bad, warning, off), title, text, url and button; from, if it is about a plugin; later, if it can be put off.
	 */
	public function todo( array $items ) {
		if ( ! $items ) {
			return;
		}
		$words = array(
			'bad'     => __( 'Now', 'openplug-translations' ),
			'warning' => __( 'Soon', 'openplug-translations' ),
			'off'     => __( 'If you like', 'openplug-translations' ),
			'good'    => __( 'Done', 'openplug-translations' ),
		);
		echo '<ul class="card openplug-panel openplug-todo">';
		foreach ( $items as $item ) {
			$state = isset( $words[ $item['state'] ] ) ? $item['state'] : 'off';
			echo '<li><span class="openplug-mood openplug-' . esc_attr( $state ) . '">' . esc_html( $words[ $state ] ) . '</span><div><strong>' . esc_html( $item['title'] ) . '</strong>';
			if ( ! empty( $item['text'] ) ) {
				echo '<p>' . esc_html( $item['text'] ) . '</p>';
			}
			if ( ! empty( $item['from'] ) ) {
				echo '<span class="openplug-from">' . esc_html( $item['from'] ) . '</span>';
			}
			echo '</div>';
			echo '<div class="openplug-todo-do">';
			if ( ! empty( $item['url'] ) ) {
				echo '<a class="button" href="' . esc_url( $item['url'] ) . '">' . esc_html( $item['button'] ) . '</a>';
			}
			if ( ! empty( $item['later'] ) && 'bad' !== $state ) {
				$this->open_form( 'openplug_suite_later' );
				/* translators: %s: what is put off. */
				echo '<button type="submit" class="button-link openplug-later" name="what" value="' . esc_attr( $item['later'] ) . '" aria-label="' . esc_attr( sprintf( __( 'Not now: %s', 'openplug-translations' ), $item['title'] ) ) . '">' . esc_html__( 'Not now', 'openplug-translations' ) . '</button></form>';
			}
			echo '</div></li>';
		}
		echo '</ul>';
	}

	/**
	 * Prints a small chart of columns, with the same numbers in a table for who can't see it.
	 *
	 * @param string $title Title.
	 * @param array  $names Names of the series, two at most. The second is what went wrong.
	 * @param array  $rows  Label => numbers, one for each series.
	 */
	public function chart( $title, array $names, array $rows ) {
		$top = 1;
		foreach ( $rows as $numbers ) {
			$top = max( $top, array_sum( $numbers ) );
		}
		echo '<figure class="card openplug-panel openplug-chart"><figcaption><strong>' . esc_html( $title ) . '</strong><span class="openplug-legend">';
		foreach ( array_values( $names ) as $place => $name ) {
			echo '<span class="is-' . (int) $place . '">' . esc_html( $name ) . '</span>';
		}
		echo '</span></figcaption><div class="openplug-columns-chart" aria-hidden="true">';
		foreach ( $rows as $label => $numbers ) {
			$numbers = array_values( $numbers );
			$tip     = $label;
			foreach ( array_values( $names ) as $place => $name ) {
				$tip .= ' · ' . $name . ': ' . number_format_i18n( $numbers[ $place ] );
			}
			echo '<span title="' . esc_attr( $tip ) . '">';
			foreach ( $numbers as $place => $number ) {
				if ( $number ) {
					echo '<i class="is-' . (int) $place . '" style="height:' . esc_attr( round( max( 2, $number / $top * 100 ), 1 ) ) . '%"></i>';
				}
			}
			echo '</span>';
		}
		echo '</div><div class="openplug-axis" aria-hidden="true"><span>' . esc_html( (string) array_key_first( $rows ) ) . '</span><span>' . esc_html( (string) array_key_last( $rows ) ) . '</span></div><table class="screen-reader-text"><caption>' . esc_html( $title ) . '</caption><thead><tr><td></td><th scope="col">' . implode( '</th><th scope="col">', array_map( 'esc_html', $names ) ) . '</th></tr></thead><tbody>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Each name is escaped.
		foreach ( $rows as $label => $numbers ) {
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . implode( '</td><td>', array_map( 'intval', $numbers ) ) . '</td></tr>';
		}
		echo '</tbody></table></figure>';
	}

	/**
	 * Prints what an empty list says: what will be there, and how to get it.
	 *
	 * @param string $title  Title.
	 * @param string $text   Text.
	 * @param string $url    Where the button leads, if there is one.
	 * @param string $button Text of the button.
	 */
	public function nothing( $title, $text, $url = '', $button = '' ) {
		echo '<div class="card openplug-panel openplug-empty"><strong>' . esc_html( $title ) . '</strong><p>' . esc_html( $text ) . '</p>';
		if ( '' !== $url ) {
			echo '<p><a class="button button-primary" href="' . esc_url( $url ) . '">' . esc_html( $button ) . '</a></p>';
		}
		echo '</div>';
	}

	/**
	 * Prints a text to copy, with its button.
	 *
	 * @param string $text  Text.
	 * @param string $label What it is, for screen readers.
	 */
	public function copy( $text, $label ) {
		echo '<span class="openplug-copy"><code>' . esc_html( $text ) . '</code><button type="button" class="button button-small hide-if-no-js" data-openplug-copy="' . esc_attr( $text ) . '" aria-label="' . esc_attr( $label ) . '">' . esc_html__( 'Copy', 'openplug-translations' ) . '</button></span>';
	}

	/**
	 * Whether a field has a reason to be shown, given the values of the others.
	 *
	 * @param array $field Field description.
	 * @return bool
	 */
	private function applies( array $field ) {
		foreach ( isset( $field['when'] ) ? $field['when'] : array() as $key => $values ) {
			if ( ! in_array( (string) $this->get( $key ), array_map( 'strval', $values ), true ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Prints one row of the form.
	 *
	 * @param string $key   Setting name.
	 * @param array  $field Field description.
	 */
	private function render_field( $key, array $field ) {
		$type  = $field['type'];
		$value = array_key_exists( $key, $this->typed ) ? $this->typed[ $key ] : $this->get( $key );
		$id    = 'openplug-' . str_replace( '_', '-', $key );
		$name  = $this->option . '[' . $key . ']';
		$help  = isset( $field['help'] ) ? '<p class="description" id="' . esc_attr( $id ) . '-help">' . wp_kses_post( $field['help'] ) . '</p>' : '';
		$aria  = $help ? ' aria-describedby="' . esc_attr( $id ) . '-help"' : '';
		$group = in_array( $type, array( 'checkbox', 'checks', 'radio', 'cards' ), true );

		// Without JavaScript every row is shown.
		if ( isset( $field['when'] ) ) {
			printf( '<tr data-openplug-when="%s"%s>', esc_attr( wp_json_encode( $field['when'] ) ), $this->applies( $field ) ? '' : ' class="openplug-hidden"' );
		} else {
			echo '<tr>';
		}
		echo '<th scope="row">';
		echo $group ? esc_html( $field['label'] ) : '<label for="' . esc_attr( $id ) . '">' . esc_html( $field['label'] ) . '</label>';
		echo '</th><td>';

		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- $aria and $help are built from escaped parts above.
		switch ( $type ) {
			case 'checkbox':
				printf(
					'<label for="%1$s"><input type="checkbox" id="%1$s" name="%2$s" value="1"%3$s%4$s> %5$s</label>',
					esc_attr( $id ),
					esc_attr( $name ),
					checked( ! empty( $value ), true, false ),
					$aria,
					esc_html( isset( $field['text'] ) ? $field['text'] : $field['label'] )
				);
				break;
			case 'cards':
				echo '<fieldset class="openplug-choices"><legend class="screen-reader-text"><span>' . esc_html( $field['label'] ) . '</span></legend>';
				foreach ( $field['options'] as $option => $card ) {
					// Name, what it means, and a small drawing written by the plugin.
					printf(
						'<label class="openplug-choice"><input type="radio" name="%s" value="%s"%s>%s<span class="openplug-choice-name">%s%s</span>%s</label>',
						esc_attr( $name ),
						esc_attr( $option ),
						checked( (string) $option, (string) $value, false ),
						isset( $card[2] ) ? '<span class="openplug-choice-look" aria-hidden="true">' . $card[2] . '</span>' : '',
						esc_html( $card[0] ),
						isset( $field['recommended'] ) && (string) $option === (string) $field['recommended'] ? ' <span class="openplug-tag">' . esc_html__( 'Recommended', 'openplug-translations' ) . '</span>' : '',
						empty( $card[1] ) ? '' : '<span class="description">' . esc_html( $card[1] ) . '</span>'
					);
				}
				echo '</fieldset>';
				break;
			case 'color':
				printf( '<span class="openplug-color"><input type="color" value="%1$s" aria-label="%2$s" data-openplug-color="%3$s"><input type="text" id="%3$s" name="%4$s" value="%5$s" class="small-text code" maxlength="7" placeholder="%6$s"%7$s></span>', esc_attr( $value ? $value : ( isset( $field['placeholder'] ) ? $field['placeholder'] : '#ffffff' ) ), esc_attr( $field['label'] ), esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ), esc_attr( isset( $field['placeholder'] ) ? $field['placeholder'] : '' ), $aria );
				break;
			case 'image':
				$picture = $value ? wp_get_attachment_image( absint( $value ), 'medium' ) : '';
				printf( '<span class="openplug-image" data-openplug-image><input type="hidden" id="%s" name="%s" value="%s"><span class="openplug-image-look">%s</span><button type="button" class="button hide-if-no-js" data-openplug-choose>%s</button> <button type="button" class="button-link hide-if-no-js" data-openplug-remove%s>%s</button></span>', esc_attr( $id ), esc_attr( $name ), esc_attr( $value ? absint( $value ) : '' ), $picture, esc_html__( 'Choose a picture', 'openplug-translations' ), $value ? '' : ' hidden', esc_html__( 'Remove', 'openplug-translations' ) );
				break;
			case 'checks':
			case 'radio':
				echo '<fieldset><legend class="screen-reader-text"><span>' . esc_html( $field['label'] ) . '</span></legend>';
				foreach ( $field['options'] as $option => $text ) {
					$more = is_array( $text ) ? $text[1] : ''; // A name, or a name and what it means.
					$text = is_array( $text ) ? $text[0] : $text;
					printf(
						'<label><input type="%s" name="%s" value="%s"%s> %s%s</label><br>',
						'checks' === $type ? 'checkbox' : 'radio',
						esc_attr( 'checks' === $type ? $name . '[]' : $name ),
						esc_attr( $option ),
						checked( 'checks' === $type ? in_array( (string) $option, array_map( 'strval', (array) $value ), true ) : (string) $option === (string) $value, true, false ),
						esc_html( $text ) . ( isset( $field['recommended'] ) && (string) $option === (string) $field['recommended'] ? ' <span class="openplug-tag">' . esc_html__( 'Recommended', 'openplug-translations' ) . '</span>' : '' ),
						'' === $more ? '' : '<span class="description">' . esc_html( $more ) . '</span>'
					);
				}
				echo '</fieldset>';
				break;
			case 'select':
				printf( '<select id="%s" name="%s"%s>', esc_attr( $id ), esc_attr( $name ), $aria );
				foreach ( $field['options'] as $option => $text ) {
					printf( '<option value="%s"%s>%s</option>', esc_attr( $option ), selected( (string) $option, (string) $value, false ), esc_html( $text ) );
				}
				echo '</select>';
				echo isset( $field['after'] ) ? ' ' . esc_html( $field['after'] ) : '';
				break;
			case 'page':
				wp_dropdown_pages(
					array(
						'id'                => esc_attr( $id ),
						'name'              => esc_attr( $name ),
						'selected'          => absint( $value ),
						'show_option_none'  => esc_html__( '&mdash; Select &mdash;', 'openplug-translations' ),
						'option_none_value' => 0,
					)
				);
				break;
			case 'textarea':
			case 'html':
			case 'lines':
				printf(
					'<textarea id="%s" name="%s" rows="%d" class="large-text%s"%s placeholder="%s">%s</textarea>',
					esc_attr( $id ),
					esc_attr( $name ),
					isset( $field['rows'] ) ? (int) $field['rows'] : 4,
					'lines' === $type ? ' code' : '',
					$aria,
					esc_attr( isset( $field['placeholder'] ) ? $field['placeholder'] : '' ),
					esc_textarea( is_array( $value ) ? implode( "\n", $value ) : (string) $value )
				);
				break;
			default:
				$secret = 'password' === $type;
				printf(
					'<input type="%s" id="%s" name="%s" value="%s" class="%s" placeholder="%s"%s%s%s%s>',
					esc_attr( $type ),
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( $secret ? '' : (string) $value ),
					'number' === $type ? 'small-text' : 'regular-text',
					esc_attr( $secret && $value ? '••••••••' : ( isset( $field['placeholder'] ) ? $field['placeholder'] : '' ) ),
					isset( $field['min'] ) ? ' min="' . (int) $field['min'] . '"' : '',
					isset( $field['max'] ) ? ' max="' . (int) $field['max'] . '"' : '',
					$secret ? ' autocomplete="new-password"' : '',
					$aria
				);
				echo isset( $field['after'] ) ? ' ' . esc_html( $field['after'] ) : '';
		}
		if ( ! empty( $field['translate'] ) ) {
			$texts = (array) $this->get( '_lang' );
			foreach ( $this->other_languages() as $language => $called ) {
				$text = isset( $texts[ $language ][ $key ] ) ? $texts[ $language ][ $key ] : '';
				$also = $this->option . '[_lang][' . $language . '][' . $key . ']';
				$hint = isset( $field['placeholders'][ $language ] ) ? $field['placeholders'][ $language ] : ''; // What visitors read when it is empty.
				echo '<p class="openplug-language" data-openplug-language="' . esc_attr( $language ) . '"><label for="' . esc_attr( $id . '-' . $language ) . '">' . esc_html( $called ) . '</label>';
				if ( in_array( $type, array( 'textarea', 'html' ), true ) ) {
					printf( '<textarea id="%s" name="%s" rows="%d" class="large-text" lang="%s" placeholder="%s">%s</textarea>', esc_attr( $id . '-' . $language ), esc_attr( $also ), isset( $field['rows'] ) ? (int) $field['rows'] : 4, esc_attr( $language ), esc_attr( $hint ), esc_textarea( $text ) );
				} else {
					printf( '<input type="text" id="%s" name="%s" value="%s" class="regular-text" lang="%s" placeholder="%s">', esc_attr( $id . '-' . $language ), esc_attr( $also ), esc_attr( $text ), esc_attr( $language ), esc_attr( $hint ) );
				}
				echo '</p>';
			}
		}
		echo $help;
		// phpcs:enable
		echo '</td></tr>';
	}
}
