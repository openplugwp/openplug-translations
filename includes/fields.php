<?php
/**
 * Texts of a page that are not in its content: custom fields, and what OPSeo keeps for search engines.
 *
 * They are translated in the editor with the other sentences. The fields of ACF say by themselves which ones are
 * texts; the others are chosen in Settings, or named by the language file of the theme. For each field somebody can say
 * what happens in the other languages: it is translated, it is the same everywhere, or each language has its own.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * On a translation: what we wrote in each field, to know if somebody changed it by hand.
 */
const WRITTEN = '_openplug_translations_fields';

/**
 * Fields of OPSeo that are texts.
 *
 * @return string[] Name => label.
 */
function search_fields() {
	return defined( 'OpenPlug\Seo\VERSION' ) ? array(
		'_openplug_seo_title'              => __( 'Title in search results', 'openplug-translations' ),
		'_openplug_seo_description'        => __( 'Description in search results', 'openplug-translations' ),
		'_openplug_seo_words'              => __( 'Words to be found with', 'openplug-translations' ),
		'_openplug_seo_social_title'       => __( 'Title on social networks', 'openplug-translations' ),
		'_openplug_seo_social_description' => __( 'Description on social networks', 'openplug-translations' ),
	) : array();
}

/**
 * What OPSeo knows of a page that is true in every language: its main category, which has its own version in each, and
 * when and where its event or job is. The words of a recipe are left out: OPSeo asks for them in the translation.
 *
 * @param int    $original Original.
 * @param string $code     Language of the translation.
 * @return string[] Name => value. Only those that are there.
 */
function search_facts( $original, $code ) {
	$facts = array();
	$main  = (int) get_post_meta( $original, '_openplug_seo_main_category', true );
	$terms = $main && get_term( $main ) instanceof \WP_Term ? versions_of( $main, 'term' ) : array();
	if ( ! empty( $terms[ $code ] ) ) {
		$facts['_openplug_seo_main_category'] = (string) $terms[ $code ];
	}
	$about = json_decode( (string) get_post_meta( $original, '_openplug_seo_about', true ), true );
	if ( is_array( $about ) && isset( $about['type'] ) ) {
		$words = 'Recipe' === $about['type'] ? array_flip( array( 'ingredients', 'steps', 'course', 'cuisine' ) ) : array();
		// Written as OPSeo writes it, to know later if somebody has changed it.
		$facts['_openplug_seo_about'] = (string) wp_json_encode( array_diff_key( $about, $words ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	}
	return $facts;
}

/**
 * What happens to a field in the other languages.
 *
 * @param string $name  Name of the custom field.
 * @param array  $field The field of ACF, or empty.
 * @param string $kind  post or term.
 * @return array{0:string,1:string} The rule: translate, same (always as the original), alone (each language its own, copied once) or follow (as the original until somebody changes it there). Who said it: you, field (its settings in ACF), file, or guess.
 */
function field_rule( $name, array $field = array(), $kind = 'post' ) {
	$name = (string) $name;
	$told = explicit_rule( $name, $field, $kind );
	if ( ! $told && $field ) {
		// What was said of a repeater counts for what is in it, unless it is to translate: that is of its texts.
		$above = $field;
		for ( $deep = 0; $deep < 8 && ! $told && ! empty( $above['parent'] ) && 0 !== strpos( (string) $above['parent'], 'group_' ); $deep++ ) {
			$above = acf_get_field( $above['parent'] );
			if ( ! is_array( $above ) ) {
				break; // The group of fields.
			}
			$rule = explicit_rule( '', $above, $kind );
			$told  = $rule && 'translate' !== $rule[0] ? $rule : array();
		}
	}
	if ( $told ) {
		return $told;
	}
	$type = $field ? $field['type'] : '';
	$text = in_array( $type, array( 'wysiwyg', 'link' ), true ) || ( in_array( $type, array( 'text', 'textarea' ), true ) && ! is_code_name( isset( $field['name'] ) ? $field['name'] : $name ) );
	return array( $text || ( ! $field && 'post' === $kind && in_array( $name, (array) settings()->get( 'fields' ), true ) ) ? 'translate' : 'follow', 'guess' );
}

/**
 * Whether the name of a field says that what is in it is for the machine: a class, a color, a number, an address.
 *
 * @param string $name Name, such as button_class.
 * @return bool
 */
function is_code_name( $name ) {
	$words = preg_split( '~[^a-z]+~', strtolower( preg_replace( '~([a-z])([A-Z])~', '$1_$2', $name ) ), -1, PREG_SPLIT_NO_EMPTY );
	$codes = array( 'class', 'classes', 'classname', 'classe', 'classi', 'css', 'id', 'ids', 'uid', 'slug', 'key', 'handle', 'color', 'colour', 'colore', 'hex', 'url', 'uri', 'href', 'src', 'anchor', 'ancora', 'selector', 'shortcode', 'embed', 'iframe', 'script', 'js', 'json', 'lat', 'lng', 'latitude', 'longitude', 'api', 'token', 'attr', 'attribute', 'attributes', 'sku', 'ean', 'regex' );
	return $words && ( in_array( end( $words ), $codes, true ) || in_array( $words[0], array( 'class', 'classes', 'classe', 'css' ), true ) );
}

/**
 * Whether a text is only names of classes for the style, such as "mb-4 text-center".
 *
 * @param string $text Text.
 * @return bool
 */
function is_class_list( $text ) {
	$words = preg_split( '~\s+~', trim( $text ), -1, PREG_SPLIT_NO_EMPTY );
	$style = 0;
	foreach ( $words as $word ) {
		if ( ! preg_match( '~^[a-z0-9_:/.%!\[\]\#-]+$~', $word ) ) {
			return false;
		}
		$style += preg_match( '~^(?:[a-z0-9]+:)*!?-?(?:text|bg|m|mb|mt|ml|mr|mx|my|ms|me|p|pb|pt|pl|pr|px|py|ps|pe|col|row|d|btn|is|has|wp|flex|grid|w|h|min|max|gap|fs|fw|font|justify|align|items|self|order|border|rounded|shadow|container|section|block|theme|color|u|js|z|top|bottom|left|right|opacity|object|space|leading|tracking)-[\w./\[\]%-]+$~', $word ) ? 1 : 0;
	}
	return $words && 2 * $style >= count( $words );
}

/**
 * Whether what is written in a field of ACF is a sentence to translate.
 *
 * @param string $text  Plain text.
 * @param string $name  Name of the custom field.
 * @param array  $field Field.
 * @param string $kind  post or term.
 * @return bool
 */
function is_field_text( $text, $name, array $field, $kind = 'post' ) {
	$text              = trim( $text );
	list( $rule, $by ) = field_rule( $name, $field, $kind );
	if ( ! in_array( $rule, array( 'translate', 'alone' ), true ) || ! Reader::wordy( $text ) ) {
		return false; // Inside a block, a text on its own is written here like the others.
	}
	if ( 'guess' !== $by ) {
		return true;
	}
	if ( is_class_list( $text ) || preg_match( '~^_\w+$~', $text ) ) {
		return false;
	}
	if ( Reader::sentence_like( $text ) ) {
		return true;
	}
	// One small word is a text in a field for texts, such as "discover" on a button, but not in one for a size.
	$word = ! preg_match( '~(?:size|width|height|style|tag|icon|icona|type|tipo|align|position|layout|variant|status)$~i', isset( $field['name'] ) ? $field['name'] : $name );
	return $word && preg_match( '~^\p{Ll}{2,}$~u', $text ) && ! preg_match( '~^(?:auto|none|center|centre|left|right|top|bottom|middle|start|end|small|medium|large|full|wide|normal|bold|light|dark|white|black|primary|secondary|default|inherit|initial|true|false|yes|no|on|off|cover|contain|solid|div|span|section|button|submit|blank|self|asc|desc|null|px|rem|em)$~', $text );
}

/**
 * Texts of a page kept in its fields.
 *
 * @param int $id Post ID.
 * @return array[] Name => value (as it is kept), text, kind (for the Reader), names (for the Reader, of a field with many values), label, quiet (not in sight on the page).
 */
function field_texts( $id ) {
	$all   = get_post_meta( $id );
	$all   = is_array( $all ) ? $all : array();
	$texts = texts_in_fields( $all );
	$add   = static function ( $key, $label, $quiet = false, $sure = false ) use ( &$texts, $all ) {
		$text = isset( $texts[ $key ] ) ? null : text_of_field( $all, $key, $label, 'lines', $quiet, $sure );
		if ( $text ) {
			$texts[ $key ] = $text;
		}
	};
	$files = told_by_files();
	$told  = array_keys( $files['fields'], 'translate', true );
	foreach ( (array) settings()->get( 'field_rules' ) as $key => $rule ) {
		if ( 'translate' === $rule && isset( $all[ $key ] ) ) {
			$told[] = $key;
		}
	}

	/**
	 * Filters the custom fields that are texts to translate, besides those of ACF.
	 *
	 * @param string[] $names Names. Those chosen in Settings are already here.
	 * @param int      $id    Post ID.
	 */
	foreach ( (array) apply_filters( 'openplug_translations_fields', array_merge( (array) settings()->get( 'fields' ), $told, array_keys( $files['inside'] ) ), $id ) as $key ) {
		if ( is_string( $key ) && ! is_protected_field( $key ) && ! in_array( field_rule( $key )[0], array( 'same', 'alone' ), true ) ) {
			$add( $key, field_label( $key ), '_' === substr( $key, 0, 1 ) && ! isset( $files['inside'][ $key ] ), in_array( $key, $told, true ) );
		}
	}
	foreach ( search_fields() as $key => $label ) {
		$add( $key, $label, true );
	}

	/**
	 * Filters the texts of a page that are not in its content: for those kept inside a bigger thing, such as the attributes
	 * of a product. A translation keeps each in a custom field with the same name.
	 *
	 * @param array[] $texts As this function gives them.
	 * @param int     $id    Post ID, of an original or of a translation.
	 */
	return (array) apply_filters( 'openplug_translations_texts_of', $texts, $id );
}

/**
 * Name of a custom field as a person would write it: _hero_title is Hero title.
 *
 * @param string $key Name.
 * @return string
 */
function field_label( $key ) {
	return ucfirst( trim( preg_replace( '~[\s_-]+~', ' ', $key ) ) );
}

/**
 * Texts kept in the fields of ACF of a page, or of a category.
 *
 * @param array  $all  Custom fields, as WordPress gives them all together.
 * @param string $kind post or term.
 * @return array[] As field_texts().
 */
function texts_in_fields( array $all, $kind = 'post' ) {
	$texts = array();
	$kinds = array(
		'text'     => 'plain',
		'textarea' => 'lines',
		'wysiwyg'  => 'page',
		'link'     => 'link',
	);
	foreach ( array_keys( $all ) as $key ) {
		$key   = (string) $key;
		$field = isset( $all[ '_' . $key ][0] ) ? acf_field_of( $all[ '_' . $key ][0] ) : array();
		if ( ! $field ) {
			continue;
		}
		list( $rule, $by ) = field_rule( $key, $field, $kind );
		if ( 'translate' !== $rule ) {
			continue;
		}
		$type = isset( $kinds[ $field['type'] ] ) ? $kinds[ $field['type'] ] : ( 'guess' === $by || in_array( $field['type'], array( 'repeater', 'flexible_content', 'group', 'clone', 'image', 'file', 'gallery', 'post_object', 'relationship', 'page_link', 'taxonomy', 'user', 'true_false' ), true ) ? '' : 'lines' );
		if ( '' === $type ) {
			continue; // Of a repeater, the rule is about what is inside it.
		}
		$text = text_of_field( $all, $key, isset( $field['label'] ) && '' !== $field['label'] ? wp_strip_all_tags( $field['label'] ) : field_label( $key ), $type, false, 'guess' !== $by, $field, $kind );
		if ( $text ) {
			$texts[ $key ] = $text;
		}
	}
	return $texts;
}

/**
 * One custom field, ready for the Reader.
 *
 * @param array  $all   Custom fields, as WordPress gives them all together.
 * @param string $key   Name.
 * @param string $label What it is.
 * @param string $kind  plain, lines, page or link.
 * @param bool   $quiet Whether it is not in sight on the page.
 * @param bool   $sure  Whether somebody said that it is a text.
 * @param array  $field Field of ACF, or empty.
 * @param string $of    post or term.
 * @return array|null Null when there is nothing to translate.
 */
function text_of_field( array $all, $key, $label, $kind, $quiet = false, $sure = false, array $field = array(), $of = 'post' ) {
	if ( ! isset( $all[ $key ] ) || 1 !== count( $all[ $key ] ) ) {
		return null; // Many values with one name: nobody could say which is which.
	}
	$value = maybe_unserialize( $all[ $key ][0] );
	if ( 'link' !== $kind && ( is_array( $value ) || ( is_string( $value ) && preg_match( '~^\s*[\[{]["\[{\d]~', $value ) && is_array( json_decode( $value, true ) ) ) ) ) {
		$inside = told_by_files()['inside'];
		$text   = is_array( $value ) ? only_values( $value ) : $value;
		return null === $text || ( ! $sure && ! isset( $inside[ $key ] ) ) ? null : array(
			'value' => $value,
			'text'  => $text,
			'kind'  => 'json',
			'names' => isset( $inside[ $key ] ) ? $inside[ $key ] : array(),
			'label' => $label,
			'quiet' => $quiet,
		);
	}
	$text  = is_array( $value ) ? ( isset( $value['title'] ) ? $value['title'] : '' ) : $value;
	$words = is_string( $text ) ? preg_replace( '~\{[a-z_]+\}|%%[a-z_]+%%~', '', $text ) : ''; // Such as {title} {sep} {site}.
	if ( ! preg_match( '~\pL~u', $words ) || ( ! $sure && preg_match( '~^[/\#.]\S*$~', trim( $words ) ) ) ) {
		return null;
	}
	if ( $field && ! is_field_text( 'page' === $kind ? wp_strip_all_tags( $words ) : $words, $key, $field, $of ) ) {
		return null;
	}
	return array(
		'value' => $value,
		'text'  => $text,
		'kind'  => 'page' === $kind || ( 'lines' === $kind && preg_match( '~\R\s*\R|<[a-zA-Z/!]~', $text ) ) ? 'page' : 'plain',
		'names' => array( '*.content' ),
		'label' => $label,
		'quiet' => $quiet,
	);
}

/**
 * Many values together as JSON, or null when they could not come back as they were.
 *
 * @param array $value Values.
 * @return string|null
 */
function only_values( array $value ) {
	$json = json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- It must be exact, or nothing.
	return is_string( $json ) && json_decode( $json, true ) === $value ? $json : null;
}

/**
 * A value that was translated as JSON, in the form it is kept.
 *
 * @param mixed  $value Original value.
 * @param string $text  Translated text.
 * @return mixed
 */
function field_value( $value, $text ) {
	if ( ! is_array( $value ) ) {
		return $text;
	}
	if ( isset( $value['title'], $value['url'] ) ) { // A link of ACF.
		$value['title'] = $text;
		return $value;
	}
	$new = json_decode( $text, true );
	return is_array( $new ) ? $new : $value;
}

/**
 * The words of a value, to compare two of them.
 *
 * @param mixed $value Value.
 * @return string
 */
function words_of_value( $value ) {
	return is_array( $value ) ? ( isset( $value['title'], $value['url'] ) ? (string) $value['title'] : (string) wp_json_encode( $value ) ) : ( is_scalar( $value ) ? (string) $value : '' );
}

/**
 * Fields that WordPress and we need as they are.
 *
 * @param string $key Name.
 * @return bool
 */
function is_protected_field( $key ) {
	return (bool) preg_match( '~^(?:_wp_|_edit_|_thumbnail_id$|_menu_item_|_openplug_translations_|footnotes$)~', $key );
}

/**
 * Writes the fields of a translation: the translated texts, and for ACF also pictures, choices and number of rows of
 * the original. What somebody changed by hand in the translation stays.
 *
 * @param int   $original Original.
 * @param int   $object   Translation.
 * @param array $built    Texts by field, as Page::build() gives them.
 */
function write_fields( $original, $object, array $built ) {
	$from    = (array) get_post_meta( $original );
	$now     = (array) get_post_meta( $object );
	$written = get_post_meta( $object, WRITTEN, true );
	$written = is_array( $written ) ? $written : array();
	$before  = $written;
	$swaps   = read_swaps( $object );
	$sure    = array_fill_keys( array_keys( $built ), true ); // Those that are not a matter of who changed them last.
	$values  = $built;
	foreach ( $from as $key => $rows ) {
		$key       = (string) $key;
		$reference = isset( $from[ '_' . $key ][0] ) ? $from[ '_' . $key ][0] : '';
		$field     = '' === $reference ? array() : acf_field_of( $reference );
		if ( ! $field && ( 1 !== count( $rows ) || is_protected_field( $key ) || ! explicit_rule( $key, array(), 'post' ) ) ) {
			continue;
		}
		$rule = field_rule( $key, $field )[0];
		if ( 'alone' === $rule ) {
			// Copied once, when there is nothing. From then on it is not ours.
			if ( ! isset( $now[ $key ] ) ) {
				update_post_meta( $object, wp_slash( $key ), wp_slash( maybe_unserialize( $rows[0] ) ) );
				$field && update_post_meta( $object, wp_slash( '_' . $key ), wp_slash( $reference ) );
			}
			unset( $written[ $key ], $written[ '_' . $key ], $values[ $key ] );
			continue;
		}
		if ( ! array_key_exists( $key, $values ) ) {
			if ( ! $field && 'same' !== $rule ) {
				continue;
			}
			$value          = maybe_unserialize( $rows[0] );
			$values[ $key ] = $swaps ? swap_value( $value, $swaps, $field ) : $value;
			if ( 'same' === $rule || $values[ $key ] !== $value ) {
				$sure[ $key ] = true;
			}
		}
		if ( $field ) {
			$values[ '_' . $key ] = $reference;
		}
	}

	/**
	 * Filters the custom fields that a translation keeps equal to its original, until somebody changes them there: such as
	 * "Ask search engines not to show this page".
	 *
	 * @param string[] $names    Names.
	 * @param int      $original Original.
	 */
	foreach ( (array) apply_filters( 'openplug_translations_same_fields', array( '_openplug_seo_noindex' ), $original ) as $key ) {
		if ( isset( $from[ $key ][0] ) && ! isset( $values[ $key ] ) ) {
			$values[ $key ] = maybe_unserialize( $from[ $key ][0] );
		}
	}
	$values += search_facts( $original, language_of_object( $object ) );
	foreach ( $values as $key => $value ) {
		$key  = (string) $key;
		$have = isset( $now[ $key ][0] ) ? $now[ $key ][0] : null;
		$want = (string) maybe_serialize( $value );
		if ( $have === $want ) {
			$written[ $key ] = md5( $want );
			continue;
		}
		if ( ! isset( $sure[ $key ] ) && null !== $have && isset( $written[ $key ] ) && md5( $have ) !== $written[ $key ] ) {
			continue; // Another picture, chosen for this language.
		}
		if ( '' === $value && array_key_exists( $key, $built ) ) {
			delete_post_meta( $object, wp_slash( $key ) ); // Better nothing than a text in the wrong language.
			unset( $written[ $key ] );
			continue;
		}
		update_post_meta( $object, wp_slash( $key ), wp_slash( $value ) );
		$written[ $key ] = md5( $want );
	}
	foreach ( array_diff_key( $written, $values ) as $key => $print ) { // Rows and texts the original does not have any more.
		if ( isset( $now[ $key ][0] ) && md5( $now[ $key ][0] ) === $print ) {
			delete_post_meta( $object, wp_slash( (string) $key ) );
		}
		unset( $written[ $key ] );
	}
	if ( $written !== $before ) {
		update_post_meta( $object, WRITTEN, wp_slash( $written ) );
	}
}

/**
 * Writes again the fields that are the same in every language: whoever changed them in a translation, the original wins.
 * It counts also for a translation on its own, and for one that waits for somebody.
 *
 * @param int $original Original.
 * @param int $object   Translation.
 */
function write_same_fields( $original, $object ) {
	$from = (array) get_post_meta( $original );
	$now  = null;
	foreach ( $from as $key => $rows ) {
		$key   = (string) $key;
		$field = isset( $from[ '_' . $key ][0] ) ? acf_field_of( $from[ '_' . $key ][0] ) : array();
		if ( 1 !== count( $rows ) || is_protected_field( $key ) || 'same' !== field_rule( $key, $field )[0] ) {
			continue;
		}
		$now = null === $now ? (array) get_post_meta( $object ) : $now;
		$raw = maybe_serialize( swap_value( maybe_unserialize( $rows[0] ), read_swaps( $object ), $field ) );
		if ( ! isset( $now[ $key ][0] ) || $now[ $key ][0] !== (string) $raw ) {
			update_post_meta( $object, wp_slash( $key ), wp_slash( maybe_unserialize( $raw ) ) );
			$field && update_post_meta( $object, wp_slash( '_' . $key ), wp_slash( $from[ '_' . $key ][0] ) );
		}
	}
}

/**
 * After a page is saved: the fields that are the same in every language are, in the page or in its translations.
 *
 * @param int      $id   Post ID.
 * @param \WP_Post $post Post.
 */
function keep_same_fields( $id, $post ) {
	if ( is_saving() || wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) || 'auto-draft' === $post->post_status || ! in_array( $post->post_type, translatable_types(), true ) ) {
		return;
	}
	$group = group_of( $id );
	foreach ( $group['links'] as $link ) {
		if ( (int) $id === $group['original'] || (int) $id === $link['object_id'] ) {
			get_post( $link['object_id'] ) && write_same_fields( $group['original'], $link['object_id'] );
		}
	}
}
add_action( 'wp_after_insert_post', __NAMESPACE__ . '\\keep_same_fields', 30, 2 );

/**
 * Pairs the texts of a value with those of its translation: for options and categories, where the translation is kept as a
 * whole and not sentence by sentence.
 *
 * @param string $original Original.
 * @param string $own      Translation, or empty.
 * @param string $kind     Kind for the Reader: page, plain or json.
 * @param array  $names    See Reader.
 * @return array{0:Reader,1:array[]} The one to write again, and for each sentence: unit, original and translation as they are typed.
 */
function pair_texts( $original, $own, $kind, array $names = array( '*.content' ) ) {
	$a    = new Reader( $original, $kind, $names );
	$b    = '' === $own ? null : new Reader( $own, $kind, $names );
	$two  = $b ? $b->units() : array();
	$same = $b && count( $two ) === count( $a->units() ) && $a->outline() === $b->outline();
	$list = array();
	foreach ( $a->units() as $number => $unit ) {
		$has    = isset( $two[ $number ] ) && $two[ $number ]->text !== $unit->text;
		$list[] = array(
			'unit'        => $same ? $two[ $number ] : $unit,
			'source'      => $unit,
			'original'    => to_field( $unit->text ),
			'translation' => $has ? to_field( $two[ $number ]->text ) : '',
		);
	}
	return array( $same ? $b : $a, $list );
}

/**
 * Writes a value with some of its texts translated.
 *
 * @param string   $original Original.
 * @param string   $own      Translation there is, or empty.
 * @param string   $kind     See pair_texts().
 * @param string[] $typed    Number of the sentence => text. Those not named stay as they are; an empty one goes back to the original.
 * @param array    $names    See Reader.
 * @return string|null The new value, or null when nothing changes.
 */
function translate_value( $original, $own, $kind, array $typed, array $names = array( '*.content' ) ) {
	list( $reader, $list ) = pair_texts( $original, $own, $kind, $names );
	$texts                 = array();
	$changed               = false;
	foreach ( $list as $number => $pair ) {
		$text = isset( $typed[ $number ] ) ? from_field( $typed[ $number ], $pair['unit'] ) : null;
		if ( isset( $typed[ $number ] ) && to_field( $text ) !== $pair['translation'] ) {
			$changed          = true;
			$texts[ $number ] = null === $text ? $pair['source']->text : $text;
		} elseif ( '' !== $pair['translation'] && $pair['unit'] === $pair['source'] ) {
			$texts[ $number ] = from_field( $pair['translation'], $pair['unit'] ); // Written again from the original: what there was stays.
		}
	}
	return $changed ? $reader->build( $texts ) : null;
}

/**
 * Texts of a category, or of another term, to translate besides its name: its description and its fields.
 *
 * @param int    $term_id Term ID of the original.
 * @param string $code    Language.
 * @return array[] Each with: key (for save_term()), label, original, translation (empty when there is none), long (bool).
 */
function term_texts( $term_id, $code ) {
	$rows = array();
	foreach ( term_values( $term_id, $code ) as $key => $value ) {
		foreach ( pair_texts( $value['text'], $value['own'], $value['kind'], $value['names'] )[1] as $number => $pair ) {
			$rows[] = array(
				'key'         => $key . ':' . $number,
				'label'       => $value['label'],
				'original'    => $pair['original'],
				'translation' => $pair['translation'],
				'long'        => mb_strlen( $pair['original'] ) > 80,
			);
		}
	}
	return $rows;
}

/**
 * Values with texts of a term, and what its translation has in their place.
 *
 * @param int    $term_id Term ID of the original.
 * @param string $code    Language.
 * @return array[] description or field:NAME => value, text, kind, names, label, own (text of the translation, or empty), have (its value, when it is many values together).
 */
function term_values( $term_id, $code ) {
	$term = get_term( $term_id );
	if ( ! $term instanceof \WP_Term ) {
		return array();
	}
	$own    = get_term( version_in( $term->term_id, $code, 'term' ) );
	$own    = $own instanceof \WP_Term && $own->term_id !== $term->term_id ? $own : null;
	$values = array();
	if ( Reader::wordy( $term->description ) ) {
		$values['description'] = array(
			'value' => $term->description,
			'text'  => $term->description,
			'kind'  => preg_match( '~\R\s*\R|<[a-zA-Z/!]~', $term->description ) ? 'page' : 'plain',
			'names' => array( '*.content' ),
			'label' => __( 'Description', 'openplug-translations' ),
			'own'   => $own ? $own->description : '',
		);
	}
	$all    = (array) get_term_meta( $term->term_id );
	$fields = texts_in_fields( $all, 'term' );
	foreach ( $all as $key => $rows ) {
		$rule = isset( $fields[ $key ] ) || is_protected_field( (string) $key ) ? array( '' ) : explicit_rule( (string) $key, array(), 'term' );
		if ( $rule && 'translate' === $rule[0] ) {
			$text = text_of_field( $all, (string) $key, field_label( (string) $key ), 'lines', false, true );
			if ( $text ) {
				$fields[ $key ] = $text;
			}
		}
	}
	foreach ( $fields as $key => $field ) {
		$have                      = $own ? get_term_meta( $own->term_id, $key, true ) : '';
		$text                      = 'json' === $field['kind'] ? ( is_array( $have ) ? (string) only_values( $have ) : $have ) : words_of_value( $have );
		$values[ 'field:' . $key ] = $field + array(
			'own'  => is_string( $text ) ? $text : '',
			'have' => is_array( $have ) && $have ? $have : null,
		);
	}
	return $values;
}

/**
 * Saves the texts and the fields of a translated term. The pictures, the colors and the choices follow the original until
 * somebody changes them by hand.
 *
 * @param int      $original Term ID of the original.
 * @param int      $object   Term ID of the translation.
 * @param string   $code     Language.
 * @param string[] $typed    Key, as term_texts() gives it => text.
 */
function save_term_texts( $original, $object, $code, array $typed = array() ) {
	$sent = array();
	foreach ( $typed as $key => $text ) {
		if ( is_string( $text ) && preg_match( '~^(description|field:.+):(\d+)$~', (string) $key, $match ) ) {
			$sent[ $match[1] ][ (int) $match[2] ] = $text;
		}
	}
	$texts  = array();
	$values = $sent ? term_values( $original, $code ) : array();
	foreach ( array_intersect_key( $sent, $values ) as $name => $numbers ) {
		$value = $values[ $name ];
		$new   = translate_value( $value['text'], $value['own'], $value['kind'], $numbers, $value['names'] );
		if ( null === $new ) {
			continue;
		}
		if ( 'description' === $name ) {
			$term = get_term( $object );
			wp_update_term( $object, $term->taxonomy, array( 'description' => wp_slash( $new === $value['text'] ? '' : $new ) ) );
		} else {
			$texts[ substr( $name, 6 ) ] = $new === $value['text'] ? null : field_value( $value['have'] ? $value['have'] : $value['value'], $new );
		}
	}
	write_term_fields( $original, $object, $texts );
}

/**
 * Writes the fields of a translated term.
 *
 * @param int   $original Original.
 * @param int   $object   Translation.
 * @param array $texts    Name => translated value, or null to have again the one of the original.
 */
function write_term_fields( $original, $object, array $texts = array() ) {
	$from    = (array) get_term_meta( $original );
	$now     = (array) get_term_meta( $object );
	$written = get_term_meta( $object, WRITTEN, true );
	$written = is_array( $written ) ? $written : array();
	$before  = $written;
	foreach ( $from as $key => $rows ) {
		$key = (string) $key;
		if ( 1 !== count( $rows ) || is_protected_field( $key ) || is_search_text( $key ) ) {
			continue;
		}
		$have = isset( $now[ $key ][0] ) ? $now[ $key ][0] : null;
		if ( isset( $texts[ $key ] ) ) {
			update_term_meta( $object, wp_slash( $key ), wp_slash( $texts[ $key ] ) );
			unset( $written[ $key ] ); // The work of a person: it stays.
			continue;
		}
		$rule = field_rule( $key, isset( $from[ '_' . $key ][0] ) ? acf_field_of( $from[ '_' . $key ][0] ) : array(), 'term' )[0];
		if ( 'alone' === $rule ) {
			null === $have && update_term_meta( $object, wp_slash( $key ), wp_slash( maybe_unserialize( $rows[0] ) ) );
			unset( $written[ $key ] );
			continue;
		}
		if ( 'same' !== $rule && null !== $have && $have !== $rows[0] && ! array_key_exists( $key, $texts ) && ( ! isset( $written[ $key ] ) || md5( $have ) !== $written[ $key ] ) ) {
			continue; // Changed by hand for this language.
		}
		if ( $have !== $rows[0] ) {
			update_term_meta( $object, wp_slash( $key ), wp_slash( maybe_unserialize( $rows[0] ) ) );
		}
		$written[ $key ] = md5( $rows[0] );
	}
	foreach ( array_diff_key( $written, $from ) as $key => $print ) {
		if ( isset( $now[ $key ][0] ) && md5( $now[ $key ][0] ) === $print ) {
			delete_term_meta( $object, wp_slash( (string) $key ) );
		}
		unset( $written[ $key ] );
	}
	if ( $written !== $before ) {
		update_term_meta( $object, WRITTEN, wp_slash( $written ) );
	}
}

/**
 * After a category is saved, its translations take what is new in its fields.
 *
 * @param int    $term_id  Term ID.
 * @param int    $tt_id    Its number in the taxonomy.
 * @param string $taxonomy Taxonomy.
 */
function keep_term_fields( $term_id, $tt_id, $taxonomy ) {
	if ( ! is_active() || ! in_array( $taxonomy, translatable_taxonomies(), true ) ) {
		return;
	}
	$group = group_of( $term_id, 'term' );
	foreach ( $group['links'] as $link ) {
		if ( (int) $term_id === $group['original'] || (int) $term_id === $link['object_id'] ) {
			write_term_fields( $group['original'], $link['object_id'] );
		}
	}
}
add_action( 'edited_term', __NAMESPACE__ . '\\keep_term_fields', 30, 3 );

/**
 * Fields of a translation that somebody changed by hand since we wrote them.
 *
 * @param int $object Translation.
 * @return string[] Names.
 */
function changed_fields( $object ) {
	$written = get_post_meta( $object, WRITTEN, true );
	$now     = (array) get_post_meta( $object );
	$changed = array();
	foreach ( is_array( $written ) ? $written : array() as $key => $print ) {
		if ( isset( $now[ $key ][0] ) && md5( $now[ $key ][0] ) !== $print ) {
			$changed[] = (string) $key;
		}
	}
	return $changed;
}

/**
 * Custom fields that look like texts, to choose from in Settings.
 *
 * @return string[] Name => name, with an example.
 */
function possible_fields() {
	global $wpdb;
	$found = get_transient( 'openplug_translations_possible' );
	if ( ! is_array( $found ) ) {
		$found = array();
		$types = translatable_types();
		if ( $types ) {
			$in = implode( ',', array_fill( 0, count( $types ), '%s' ) );
			// phpcs:ignore WordPress.DB -- In Settings only, and kept for an hour.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT m.meta_key AS name, MAX( LEFT( m.meta_value, 200 ) ) AS example, MAX( m.post_id ) AS post FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.post_type IN ($in) AND m.meta_value LIKE %s AND m.meta_value NOT LIKE %s AND m.meta_value NOT LIKE %s GROUP BY m.meta_key ORDER BY m.meta_key LIMIT 200", array_merge( array_values( $types ), array( '% %', 'a:%', '{%' ) ) ) );
			foreach ( (array) $rows as $row ) {
				$words = trim( wp_strip_all_tags( $row->example ) );
				if ( is_protected_field( $row->name ) || 0 === strpos( $row->name, '_openplug_' ) || ! preg_match( '~\pL{2,}\s+\pL{2,}~u', $words ) || preg_match( '~^(?:O:\d|\[|<\?|@media)|[{};]~', $words ) ) {
					continue;
				}
				if ( ! acf_field_of( get_post_meta( (int) $row->post, '_' . $row->name, true ) ) ) { // Those of ACF are already translated.
					$found[ $row->name ] = $row->name . ': “' . wp_html_excerpt( $words, 50, '…' ) . '”';
				}
			}
		}
		set_transient( 'openplug_translations_possible', $found, HOUR_IN_SECONDS );
	}
	foreach ( (array) settings()->get( 'fields' ) as $key ) {
		$found += array( $key => $key ); // Chosen before, and maybe empty today.
	}
	return $found;
}
