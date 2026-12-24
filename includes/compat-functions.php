<?php
/**
 * The functions themes and plugins look for when they ask which language it is, only where nobody else has them.
 *
 * Loaded by compat.php, after every plugin. The answers are there: here are only the names.
 *
 * @package OpenPlug\Translations
 */

use OpenPlug\Translations as Openplug_Languages;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, Universal.Files.SeparateFunctionsFromOO, Squiz.Commenting.FunctionComment -- The names are those others look for. Each says by itself what it answers.

if ( ! function_exists( 'icl_get_languages' ) ) {
	function icl_get_languages( $args = '' ) {
		return Openplug_Languages\languages_for_themes( $args );
	}
}
if ( ! function_exists( 'wpml_get_active_languages' ) ) {
	function wpml_get_active_languages() {
		return Openplug_Languages\languages_for_themes();
	}
}
if ( ! function_exists( 'icl_get_current_language' ) ) {
	function icl_get_current_language() {
		return Openplug_Languages\asked_language();
	}
}
if ( ! function_exists( 'wpml_get_current_language' ) ) {
	function wpml_get_current_language() {
		return Openplug_Languages\asked_language();
	}
}
if ( ! function_exists( 'icl_get_default_language' ) ) {
	function icl_get_default_language() {
		return Openplug_Languages\main_language()['code'];
	}
}
if ( ! function_exists( 'wpml_get_default_language' ) ) {
	function wpml_get_default_language() {
		return Openplug_Languages\main_language()['code'];
	}
}
if ( ! function_exists( 'icl_object_id' ) ) {
	function icl_object_id( $id, $type = 'post', $original = false, $code = null ) {
		$own = Openplug_Languages\asked_version( $id, Openplug_Languages\asked_kind( $type ), $code, (bool) $original );
		return $own ? $own : null;
	}
}
if ( ! function_exists( 'wpml_object_id_filter' ) ) {
	function wpml_object_id_filter( $id, $type = 'post', $original = false, $code = null ) {
		return icl_object_id( $id, $type, $original, $code );
	}
}
if ( ! function_exists( 'icl_get_home_url' ) ) {
	function icl_get_home_url() {
		return Openplug_Languages\home_of( Openplug_Languages\asked_language() );
	}
}
if ( ! function_exists( 'wpml_get_home_url' ) ) {
	function wpml_get_home_url() {
		return Openplug_Languages\home_of( Openplug_Languages\asked_language() );
	}
}
if ( ! function_exists( 'wpml_get_language_information' ) ) {
	function wpml_get_language_information( $none = null, $id = null ) {
		return Openplug_Languages\asked_information( $id ? $id : $none ); // Old themes give the number first.
	}
}
if ( ! function_exists( 'icl_register_string' ) ) {
	function icl_register_string( $domain, $name, $text = '' ) {
		Openplug_Languages\note_text( $text );
		return 0;
	}
}
if ( ! function_exists( 'icl_t' ) ) {
	function icl_t( $domain, $name, $text = false, &$has = null, $only = false, $code = null ) {
		$new = Openplug_Languages\asked_text( $text, (string) $code );
		$has = $new !== $text;
		return $new;
	}
}
if ( ! function_exists( 'icl_translate' ) ) {
	function icl_translate( $domain, $name, $text = false, $only = false, &$has = null, $code = null ) {
		$new = Openplug_Languages\asked_text( $text, (string) $code );
		$has = $new !== $text;
		return $new;
	}
}
if ( ! function_exists( 'icl_link_to_element' ) ) {
	function icl_link_to_element( $id, $type = 'post', $text = '', $arguments = array(), $anchor = '', $echo = true, $original = true ) {
		$kind = Openplug_Languages\asked_kind( $type );
		$own  = Openplug_Languages\asked_version( $id, $kind, null, (bool) $original );
		$url  = $own ? ( 'term' === $kind ? get_term_link( $own ) : get_permalink( $own ) ) : '';
		$html = '';
		if ( is_string( $url ) && '' !== $url ) {
			$url  = $arguments ? add_query_arg( $arguments, $url ) : $url;
			$name = '' !== (string) $text ? $text : ( 'term' === $kind ? get_term( $own )->name : get_the_title( $own ) );
			$html = '<a href="' . esc_url( $url . ( $anchor ? '#' . $anchor : '' ) ) . '">' . esc_html( $name ) . '</a>';
		}
		if ( $echo ) {
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped above.
		}
		return $html;
	}
}
if ( ! function_exists( 'icl_disp_language' ) ) {
	function icl_disp_language( $native, $translated = false, $only_native = false, $only_translated = false ) {
		$both = $translated && $translated !== $native && ! $only_native;
		return $only_translated && $translated ? esc_html( $translated ) : esc_html( $native ) . ( $both ? ' (' . esc_html( $translated ) . ')' : '' );
	}
}
if ( ! function_exists( 'icl_language_selector' ) ) {
	function icl_language_selector() {
		echo Openplug_Languages\switcher(); // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped there.
	}
}
if ( ! function_exists( 'wpml_switch_language' ) ) {
	function wpml_switch_language( $code = null ) {
		Openplug_Languages\switch_visit( $code );
	}
}
if ( ! function_exists( 'wpml_is_rtl' ) ) {
	function wpml_is_rtl() {
		return (bool) Openplug_Languages\language( Openplug_Languages\asked_language() )['rtl'];
	}
}

if ( ! function_exists( 'pll_current_language' ) && ! function_exists( 'pll_the_languages' ) ) {
	/**
	 * One detail of a language, with the names of this family.
	 *
	 * @param string $code  Language.
	 * @param string $field slug, name, locale, w3c, home_url, is_rtl or empty.
	 * @return mixed
	 */
	function openplug_translations_detail( $code, $field = 'slug' ) {
		$language = Openplug_Languages\language( $code );
		$all      = array(
			'slug'       => $code,
			'name'       => $language['name'],
			'locale'     => $language['locale'],
			'w3c'        => str_replace( '_', '-', $language['locale'] ),
			'home_url'   => Openplug_Languages\home_of( $code ),
			'is_rtl'     => $language['rtl'] ? 1 : 0,
			'is_default' => Openplug_Languages\main_language()['code'] === $code,
			'flag_url'   => Openplug_Languages\asked_flag( $code ),
		);
		return defined( 'OBJECT' ) && OBJECT === $field ? (object) $all : ( isset( $all[ $field ] ) ? $all[ $field ] : $code );
	}
	function pll_current_language( $field = 'slug' ) {
		$code = Openplug_Languages\visit_language();
		return '' === $code ? false : openplug_translations_detail( $code, $field );
	}
	function pll_default_language( $field = 'slug' ) {
		return openplug_translations_detail( Openplug_Languages\main_language()['code'], $field );
	}
	function pll_languages_list( $args = array() ) {
		$args  = wp_parse_args( $args, array( 'fields' => 'slug' ) );
		$codes = array_merge( array( Openplug_Languages\main_language()['code'] ), array_map( 'strval', array_keys( Openplug_Languages\other_languages() ) ) );
		$list  = array();
		foreach ( $codes as $code ) {
			$list[] = openplug_translations_detail( $code, '' === $args['fields'] ? 'OBJECT' : $args['fields'] );
		}
		return $list;
	}
	function pll_get_post( $id, $code = '' ) {
		return Openplug_Languages\asked_version( $id, 'post', (string) $code );
	}
	function pll_get_term( $id, $code = '' ) {
		return Openplug_Languages\asked_version( $id, 'term', (string) $code );
	}
	function pll_get_post_language( $id, $field = 'slug' ) {
		return Openplug_Languages\has_language( (int) $id ) ? openplug_translations_detail( Openplug_Languages\post_language( (int) $id ), $field ) : false;
	}
	function pll_get_term_language( $id, $field = 'slug' ) {
		return Openplug_Languages\has_language( (int) $id, 'term' ) ? openplug_translations_detail( Openplug_Languages\language_of_object( (int) $id, 'term' ), $field ) : false;
	}
	function pll_get_post_translations( $id ) {
		return Openplug_Languages\asked_versions( $id );
	}
	function pll_get_term_translations( $id ) {
		return Openplug_Languages\asked_versions( $id, 'term' );
	}
	function pll_is_translated_post_type( $type ) {
		return in_array( $type, Openplug_Languages\translatable_types(), true );
	}
	function pll_is_translated_taxonomy( $taxonomy ) {
		return in_array( $taxonomy, Openplug_Languages\translatable_taxonomies(), true );
	}
	function pll_home_url( $code = '' ) {
		return Openplug_Languages\home_of( '' === (string) $code ? Openplug_Languages\asked_language() : (string) $code );
	}
	function pll_register_string( $name, $text, $group = '', $lines = false ) {
		Openplug_Languages\note_text( $text );
	}
	function pll__( $text ) {
		return Openplug_Languages\asked_text( $text );
	}
	function pll_e( $text ) {
		echo pll__( $text ); // phpcs:ignore WordPress.Security.EscapeOutput -- As the original this function has the name of: who wants it escaped uses the next ones.
	}
	function pll_esc_html__( $text ) {
		return esc_html( pll__( $text ) );
	}
	function pll_esc_attr__( $text ) {
		return esc_attr( pll__( $text ) );
	}
	function pll_esc_html_e( $text ) {
		echo esc_html( pll__( $text ) );
	}
	function pll_esc_attr_e( $text ) {
		echo esc_attr( pll__( $text ) );
	}
	function pll_translate_string( $text, $code ) {
		return Openplug_Languages\asked_text( $text, (string) $code );
	}
	function pll_the_languages( $args = '' ) {
		$args = wp_parse_args(
			$args,
			array(
				'raw'                    => 0,
				'echo'                   => 1,
				'dropdown'               => 0,
				'display_names_as'       => 'name',
				'hide_current'           => 0,
				'hide_if_no_translation' => 0,
			)
		);
		$list = array();
		$html = '';
		foreach ( Openplug_Languages\languages_for_themes( array( 'skip_missing' => (int) $args['hide_if_no_translation'] ) ) as $code => $one ) {
			if ( $args['hide_current'] && $one['active'] ) {
				continue;
			}
			$list[ $code ] = array(
				'id'             => (int) $one['id'],
				'order'          => (int) $one['id'],
				'slug'           => $code,
				'locale'         => str_replace( '_', '-', $one['locale'] ),
				'is_rtl'         => $one['rtl'],
				'url'            => $one['url'],
				'name'           => 'slug' === $args['display_names_as'] ? $code : $one['native_name'],
				'flag'           => $one['country_flag_url'],
				'current_lang'   => (bool) $one['active'],
				'no_translation' => (bool) $one['missing'],
				'classes'        => array_filter( array( 'lang-item', 'lang-item-' . $code, $one['active'] ? 'current-lang' : '', $one['missing'] ? 'no-translation' : '' ) ),
				'link_classes'   => array(),
			);
			$html         .= '<li class="' . esc_attr( implode( ' ', $list[ $code ]['classes'] ) ) . '"><a lang="' . esc_attr( $one['tag'] ) . '" hreflang="' . esc_attr( $one['tag'] ) . '" href="' . esc_url( $one['url'] ) . '"' . ( $one['active'] ? ' aria-current="true"' : '' ) . '>' . esc_html( $list[ $code ]['name'] ) . '</a></li>';
		}
		if ( $args['raw'] ) {
			return $list;
		}
		$html = $args['dropdown'] ? Openplug_Languages\switcher( array( 'show' => 'drop' ) ) : $html;
		if ( $args['echo'] ) {
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped above.
		}
		return $html;
	}
}
// phpcs:enable
