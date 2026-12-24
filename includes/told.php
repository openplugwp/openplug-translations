<?php
/**
 * What we were told about texts: by the language file many themes and plugins carry, and by the people of this site.
 *
 * The file is wpml-config.xml. It says which settings of a block, which custom fields and which options are texts. It is
 * read once, and again only when it changes. What a person answers in the editor counts more than any file.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * Option with what the files say.
 */
const FILES = 'openplug_translations_files';

/**
 * Option with what people said about the blocks: block => path => 1 when it is a text, 0 when it is not.
 */
const TAUGHT = 'openplug_translations_blocks';

/**
 * Option with the translated texts of the options named by the files: code => option => path => fingerprint, translation.
 */
const OPTIONS = 'openplug_translations_options';

/**
 * Language files of the theme, of its parent and of the active plugins. The theme comes last: it has the last word.
 *
 * @return string[] Paths.
 */
function language_files() {
	$plugins = (array) get_option( 'active_plugins', array() );
	if ( is_multisite() ) {
		$plugins = array_merge( $plugins, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
	}
	$folders = array();
	foreach ( $plugins as $file ) {
		if ( is_string( $file ) && false !== strpos( $file, '/' ) && 0 === validate_file( $file ) ) {
			$folders[] = WP_PLUGIN_DIR . '/' . dirname( $file );
		}
	}
	$folders[] = get_template_directory();
	$folders[] = get_stylesheet_directory();
	$files     = array();
	foreach ( array_unique( $folders ) as $folder ) {
		if ( is_file( $folder . '/wpml-config.xml' ) ) {
			$files[] = $folder . '/wpml-config.xml';
		}
	}

	/**
	 * Filters the language files to read.
	 *
	 * @param string[] $files Paths.
	 */
	return array_filter( array_map( 'strval', (array) apply_filters( 'openplug_translations_language_files', $files ) ), 'is_file' );
}

/**
 * What the language files say.
 *
 * @return array blocks (name => paths of its texts), fields and terms (name => translate, same or alone), inside (name => paths of the texts in a field with many values), types and taxonomies (name => whether they are translated), options (name => paths), shortcodes (tag => attributes).
 */
function told_by_files() {
	static $told = null;
	if ( null !== $told ) {
		return $told;
	}
	$files = language_files();
	$mark  = VERSION;
	foreach ( $files as $file ) {
		$mark .= '|' . $file . filemtime( $file ) . filesize( $file );
	}
	$mark = md5( $mark );
	$kept = get_option( FILES );
	if ( is_array( $kept ) && isset( $kept['mark'], $kept['told'] ) && $kept['mark'] === $mark ) {
		$told = $kept['told'];
		return $told;
	}
	$told = array_fill_keys( array( 'blocks', 'fields', 'terms', 'inside', 'types', 'taxonomies', 'options', 'shortcodes' ), array() );
	foreach ( $files as $file ) {
		foreach ( read_language_file( $file ) as $what => $names ) {
			foreach ( $names as $name => $value ) {
				$told[ $what ][ $name ] = is_array( $value ) && isset( $told[ $what ][ $name ] ) ? array_values( array_unique( array_merge( $told[ $what ][ $name ], $value ) ) ) : $value;
			}
		}
	}
	update_option(
		FILES,
		array(
			'mark' => $mark,
			'told' => $told,
		),
		false
	);
	return $told;
}

/**
 * Reads one language file.
 *
 * @param string $file Path.
 * @return array[] As told_by_files(). Empty when it can't be read.
 */
function read_language_file( $file ) {
	$text = filesize( $file ) < 2 * MB_IN_BYTES ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions -- A file of this site.
	if ( '' === $text || ! function_exists( 'simplexml_load_string' ) || preg_match( '~<!(?:DOCTYPE|ENTITY)~i', $text ) ) {
		return array();
	}
	$before = libxml_use_internal_errors( true );
	$xml    = simplexml_load_string( $text, 'SimpleXMLElement', LIBXML_NONET );
	libxml_clear_errors();
	libxml_use_internal_errors( $before );
	if ( ! $xml ) {
		return array();
	}
	$told  = array();
	$rules = array(
		'translate' => 'translate',
		'copy'      => 'same',
		'copy_once' => 'alone',
		'copy-once' => 'alone',
		'ignore'    => 'alone',
	);
	foreach ( array(
		'fields' => $xml->xpath( 'custom-fields/custom-field' ),
		'terms'  => $xml->xpath( 'custom-term-fields/custom-term-field' ),
	) as $what => $list ) {
		foreach ( (array) $list as $one ) {
			$name   = trim( (string) $one );
			$action = (string) $one['action'];
			if ( '' !== $name && isset( $rules[ $action ] ) ) {
				$told[ $what ][ $name ] = $rules[ $action ];
			}
		}
	}
	foreach ( array(
		'types'      => $xml->xpath( 'custom-types/custom-type' ),
		'taxonomies' => $xml->xpath( 'taxonomies/taxonomy' ),
	) as $what => $list ) {
		foreach ( (array) $list as $one ) {
			if ( '' !== trim( (string) $one ) ) {
				$told[ $what ][ trim( (string) $one ) ] = '0' !== (string) $one['translate'];
			}
		}
	}
	foreach ( (array) $xml->xpath( 'gutenberg-blocks/gutenberg-block' ) as $one ) {
		$name = trim( (string) $one['type'] );
		if ( '' !== $name ) {
			$told['blocks'][ $name ] = '0' === (string) $one['translate'] ? array( '' ) : paths_in_keys( $one ); // An empty path: this block has no texts.
		}
	}
	foreach ( (array) $xml->xpath( 'custom-fields-texts/key' ) as $one ) {
		$paths = paths_in_keys( $one );
		if ( '' !== (string) $one['name'] && $paths ) {
			$told['inside'][ (string) $one['name'] ] = $paths;
		}
	}
	foreach ( (array) $xml->xpath( 'admin-texts/key' ) as $one ) {
		$name = (string) $one['name'];
		if ( '' !== $name && false === strpos( $name, '*' ) && ! in_array( $name, array( 'blogname', 'blogdescription' ), true ) ) {
			$told['options'][ $name ] = paths_in_keys( $one );
		}
	}
	foreach ( (array) $xml->xpath( 'shortcodes/shortcode' ) as $one ) {
		$tag = trim( (string) $one->tag );
		if ( '' !== $tag ) {
			$names = array();
			foreach ( (array) $one->xpath( 'attributes/attribute' ) as $attribute ) {
				if ( ! preg_match( '~ids|url|link~', (string) $attribute['type'] ) && '' !== trim( (string) $attribute ) ) {
					$names[] = strtolower( trim( (string) $attribute ) );
				}
			}
			$told['shortcodes'][ $tag ] = $names;
		}
	}
	return $told;
}

/**
 * Paths of the keys inside an element of a language file: "items", then "*", then "text" is items.*.text.
 *
 * @param \SimpleXMLElement $element Element.
 * @param string            $before  Path of the element.
 * @return string[]
 */
function paths_in_keys( $element, $before = '' ) {
	$paths = array();
	foreach ( $element->key as $key ) {
		$name = (string) $key['name'];
		if ( '' === $name || preg_match( '~ids|url|link~', (string) $key['type'] ) ) {
			continue; // The number of a post or an address: not a text.
		}
		$path  = $before . str_replace( '.', '\\', $name ); // A point separates the names.
		$below = paths_in_keys( $key, $path . '.' );
		$paths = array_merge( $paths, $below ? $below : ( count( $key->key ) ? array() : array( $path ) ) );
	}
	return $paths;
}

/**
 * Path of a setting as we keep it: the number of an item in a list is a star, because the answer is the same for all.
 *
 * @param array|string $path Names, or names with points between them.
 * @return string
 */
function told_path( $path ) {
	$names = is_array( $path ) ? $path : explode( '.', (string) $path );
	foreach ( $names as $n => $name ) {
		$names[ $n ] = is_int( $name ) || ctype_digit( (string) $name ) ? '*' : str_replace( '.', '\\', (string) $name );
	}
	return implode( '.', $names );
}

/**
 * Whether a path is among some others, where a star stands for any name or for a part of it.
 *
 * @param string   $path  Path, as told_path() gives it.
 * @param string[] $paths Paths.
 * @return bool
 */
function is_path_among( $path, array $paths ) {
	if ( in_array( $path, $paths, true ) ) {
		return true;
	}
	foreach ( $paths as $one ) {
		if ( false !== strpos( $one, '*' ) && preg_match( '~^' . str_replace( '\\*', '[^.]*', preg_quote( $one, '~' ) ) . '$~', $path ) ) {
			return true;
		}
	}
	return false;
}

/**
 * What we were told about a setting of a block: first by people, then by the block itself, then by the files.
 *
 * @param string $block Name of the block. Of a shortcode: its name between brackets.
 * @param array  $path  Names of the setting, from the outside.
 * @return array{0:bool|null,1:string} Whether it is a text, or null when nobody said it. Who said it: you, block, file.
 */
function told_about( $block, array $path ) {
	$taught = get_option( TAUGHT );
	$where  = told_path( $path );
	if ( isset( $taught[ $block ][ $where ] ) ) {
		return array( (bool) $taught[ $block ][ $where ], 'you' );
	}
	$files = told_by_files();
	if ( ']' === substr( $block, -1 ) ) {
		$tag = trim( $block, '[]' );
		return isset( $files['shortcodes'][ $tag ] ) && in_array( strtolower( $where ), $files['shortcodes'][ $tag ], true ) ? array( true, 'file' ) : array( null, '' );
	}
	$type = \WP_Block_Type_Registry::get_instance()->get_registered( $block );
	$own  = $type && 1 === count( $path ) && isset( $type->attributes[ $path[0] ] ) ? $type->attributes[ $path[0] ] : array();
	$role = isset( $own['role'] ) ? $own['role'] : ( isset( $own['__experimentalRole'] ) ? $own['__experimentalRole'] : '' );
	if ( 'content' === $role && empty( $own['enum'] ) && isset( $own['type'] ) && in_array( $own['type'], array( 'string', 'rich-text' ), true ) && ! preg_match( '~(?:url|href|link|id|src)$~i', $path[0] ) ) {
		return array( true, 'block' );
	}
	if ( isset( $files['blocks'][ $block ] ) ) {
		if ( array( '' ) === $files['blocks'][ $block ] ) {
			return array( false, 'file' );
		}
		if ( is_path_among( $where, $files['blocks'][ $block ] ) ) {
			return array( true, 'file' );
		}
	}
	return array( null, '' );
}

/**
 * Takes note that a setting of a block is a text for visitors, or is not. It counts for every page of the site.
 *
 * @param string    $block   Name of the block, as the editor says it, such as acme/hero, or [name] for a shortcode.
 * @param string    $path    The setting, such as title or items.0.label: with a number it counts for every item.
 * @param bool|null $is_text Whether it is a text. Null forgets the answer.
 * @return array|\WP_Error before: the answer there was, or null.
 */
function teach_block_text( $block, $path, $is_text ) {
	$block = trim( (string) $block );
	$path  = told_path( trim( (string) $path ) );
	if ( ! preg_match( '~^(?:[a-z][a-z0-9_-]*/[a-z][a-z0-9_-]*|\[[\w-]+\])$~', $block ) || '' === $path || strlen( $path ) > 300 || preg_match( '~[\x00-\x1F<>]~', $path ) ) {
		return new \WP_Error( 'openplug_block', __( 'We don’t know this block or this setting. Nothing was saved.', 'openplug-translations' ) );
	}
	$taught = get_option( TAUGHT );
	$taught = is_array( $taught ) ? $taught : array();
	$before = isset( $taught[ $block ][ $path ] ) ? (bool) $taught[ $block ][ $path ] : null;
	if ( null === $is_text ) {
		unset( $taught[ $block ][ $path ] );
		$taught = array_filter( $taught );
	} else {
		$taught[ $block ][ $path ] = $is_text ? 1 : 0;
	}
	update_option( TAUGHT, $taught, false );
	return array( 'before' => $before );
}

/**
 * Texts of the options that the language files name, to translate with the other texts of the site.
 *
 * @return array[] Each with: option, path (names from the outside), value.
 */
function named_options() {
	$found = array();
	foreach ( told_by_files()['options'] as $option => $paths ) {
		$value = get_option( $option );
		if ( 0 === strpos( $option, 'options_' ) && acf_field_of( get_option( '_' . $option ) ) ) {
			continue; // A page of options of ACF: see acf.php.
		}
		$look = static function ( $value, array $path ) use ( &$look, &$found, $option, $paths ) {
			if ( is_array( $value ) && count( $path ) < 8 ) {
				foreach ( $value as $name => $one ) {
					$look( $one, array_merge( $path, array( $name ) ) );
				}
				return;
			}
			if ( ! is_string( $value ) || ! Reader::wordy( wp_strip_all_tags( $value ) ) || count( $found ) > 500 ) {
				return;
			}
			$named = $path ? is_path_among( told_path( $path ), $paths ) : ! $paths;
			if ( ! $named && $path ) {
				// A name without others inside is everything below it. There only what looks like a text.
				foreach ( $paths ? array_keys( $path ) : array( 0 ) as $n ) {
					$named = $named || ( Reader::sentence_like( wp_strip_all_tags( $value ) ) && ( ! $paths || is_path_among( told_path( array_slice( $path, 0, $n + 1 ) ), $paths ) ) );
				}
			}
			if ( $named ) {
				$found[] = array(
					'option' => $option,
					'path'   => $path,
					'value'  => $value,
				);
			}
		};
		$look( $value, array() );
	}
	return $found;
}

/**
 * Translated value of a text of an option.
 *
 * @param array  $text One of named_options().
 * @param string $code Language.
 * @return string Empty when there is none, or the original has changed since.
 */
function named_option_in( array $text, $code ) {
	$kept = get_option( OPTIONS );
	$path = told_exact_path( $text['path'] );
	$own  = isset( $kept[ $code ][ $text['option'] ][ $path ] ) ? $kept[ $code ][ $text['option'] ][ $path ] : null;
	return $own && md5( $text['value'] ) === $own[0] ? $own[1] : '';
}

/**
 * Saves the translation of a text of an option.
 *
 * @param array  $text  One of named_options().
 * @param string $value Translated value. Empty: visitors read the original.
 * @param string $code  Language.
 */
function save_named_option( array $text, $value, $code ) {
	$kept = get_option( OPTIONS );
	$kept = is_array( $kept ) ? $kept : array();
	$path = told_exact_path( $text['path'] );
	if ( '' === $value || $value === $text['value'] ) {
		unset( $kept[ $code ][ $text['option'] ][ $path ] );
	} else {
		$kept[ $code ][ $text['option'] ][ $path ] = array( md5( $text['value'] ), $value );
	}
	update_option( OPTIONS, $kept, true ); // Read at every visit in another language, and small.
}

/**
 * Path inside an option, as one text.
 *
 * @param array $path Names.
 * @return string
 */
function told_exact_path( array $path ) {
	return $path ? (string) wp_json_encode( array_map( 'strval', $path ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) : '';
}

/**
 * Puts the translated texts in the options that a visit in another language reads.
 */
function visit_named_options() {
	$kept = is_translated_visit() && ! is_admin() ? get_option( OPTIONS ) : array();
	$code = visit_language();
	foreach ( ! empty( $kept[ $code ] ) && is_array( $kept[ $code ] ) ? $kept[ $code ] : array() as $option => $texts ) {
		add_filter(
			'option_' . $option,
			static function ( $value ) use ( $texts ) {
				if ( is_rest() ) {
					return $value; // The editor of WordPress must see what it saves.
				}
				foreach ( $texts as $path => $text ) {
					$names = '' === $path ? array() : (array) json_decode( $path, true );
					$place = &$value;
					foreach ( $names as $name ) {
						if ( ! is_array( $place ) || ! isset( $place[ $name ] ) ) {
							unset( $place );
							continue 2;
						}
						$place = &$place[ $name ];
					}
					if ( is_string( $place ) && md5( $place ) === $text[0] ) {
						$place = $text[1];
					}
					unset( $place );
				}
				return $value;
			}
		);
	}
}

if ( is_active() ) {
	add_action( 'setup_theme', __NAMESPACE__ . '\\visit_named_options', 1 );
}
