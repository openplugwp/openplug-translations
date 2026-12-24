<?php
/**
 * Where visitors change language: plain links, that work with the keyboard and in cached pages.
 *
 * It goes in the menu by itself, or in a corner of the page, or wherever somebody puts the block. Nothing is written
 * in the menus of the site: without us, no trace of it stays.
 *
 * In a theme written by hand:
 *
 *     do_action( 'openplug_language_switcher', array( 'show' => 'short' ) );      // Prints it: names, short or drop.
 *     $links = apply_filters( 'openplug_language_links', array() );               // The data, to draw it yourself.
 *
 * Both do nothing, and break nothing, when the plugin is off. In a text or in a widget: [openplug_languages show="drop"].
 * What each link has is written at language_links().
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * Address of the item of a menu that becomes the switcher.
 */
const SWITCHER = '#openplug-languages';

/**
 * A setting of the switcher. Who chooses it sees the site as it would be, before saving.
 *
 * @param string $key place, look or location.
 * @return string
 */
function switcher_setting( $key ) {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Changes only what this person sees, for this visit.
	$asked = isset( $_GET[ 'openplug_' . $key ] ) && is_string( $_GET[ 'openplug_' . $key ] ) ? sanitize_key( $_GET[ 'openplug_' . $key ] ) : null;
	// phpcs:enable
	return null !== $asked && did_action( 'init' ) && current_user_can( 'manage_options' ) ? $asked : (string) settings()->get( $key );
}

/**
 * Links to the other versions of this page.
 *
 * @return array[] Each as language_links() says.
 */
function switcher_links() {
	$links = array();
	foreach ( page_versions() as $code => $version ) {
		$language = language( (string) $code );
		$links[]  = array(
			'code'    => (string) $code,
			'name'    => $language['name'],
			'short'   => strtoupper( (string) $code ),
			'lang'    => hreflang( (string) $code ),
			'rtl'     => $language['rtl'],
			'url'     => $version['url'],
			'current' => visit_language() === (string) $code,
			'exact'   => in_array( $version['kind'], array( 'page', 'list', 'shared' ), true ),
			'note'    => version_note( (string) $code, $version ),
		);
	}
	return count( $links ) > 1 ? $links : array();
}

/**
 * What to tell who would leave this page for another one: written in the language they are going to.
 *
 * @param string $code    Language.
 * @param array  $version One of page_versions().
 * @return string Empty when the link leads to this same page.
 */
function version_note( $code, array $version ) {
	if ( ! in_array( $version['kind'], array( 'near', 'home', 'none' ), true ) || previewed() ) {
		return '';
	}
	$words = visitor_words( $code );
	$to    = array(
		'near' => sprintf( $words['near'], wp_strip_all_tags( $version['name'] ) ),
		'home' => $words['home'],
		'none' => '',
	);
	return trim( $words['not'] . ' ' . $to[ $version['kind'] ] );
}

/**
 * The languages of the page being shown, for a theme that draws its own switcher. Ask for them while the page is made,
 * from the action "wp" on. The filter openplug_language_links gives the same.
 *
 *     foreach ( apply_filters( 'openplug_language_links', array() ) as $link ) { … }
 *
 * @return array[] In the order of the settings, the main language first. Empty when there is only one to see. Each has:
 *     code    (string) Code of the language, such as en. It is the folder of its addresses.
 *     name    (string) Its name, in that language: Deutsch.
 *     short   (string) The code in capital letters: DE.
 *     lang    (string) For the attributes lang and hreflang: de, or en-GB.
 *     rtl     (bool)   Whether it is written from right to left.
 *     url     (string) Where to go. Empty when nothing there is worth a visit: show the name without a link.
 *     current (bool)   Whether it is the language of this page.
 *     exact   (bool)   Whether the link opens this same page. If not, it opens the nearest one there is.
 *     note    (string) When it is not the same page, what to tell the visitor, in the language they are going to.
 */
function language_links() {
	return is_active() ? switcher_links() : array();
}

/**
 * Flag of a language: the picture chosen in Settings, or a simple drawing for the most common ones. It only goes with a
 * name: a flag is of a country, and says no language to who listens to the page.
 *
 * @param string $code Language.
 * @return string HTML. Empty when there is none.
 */
function language_flag( $code ) {
	$picture = absint( settings()->get( 'flag_' . $code ) );
	if ( $picture ) {
		$image = wp_get_attachment_image( $picture, 'thumbnail', false, array( 'alt' => '', 'class' => 'openplug-languages-flag', 'sizes' => '24px' ) );
		if ( $image ) {
			return $image;
		}
	}
	$language = language( $code );
	$drawing  = $language ? draw_flag( $language['locale'] ) : '';
	return '' === $drawing ? '' : '<svg class="openplug-languages-flag" aria-hidden="true" viewBox="0 0 30 20" width="21" height="14">' . $drawing . '</svg>';
}

/**
 * A simple flag, drawn with a few shapes.
 *
 * @param string $locale Locale, such as de_AT.
 * @return string Inside of an SVG 30 wide and 20 high. Empty for those we don't draw.
 */
function draw_flag( $locale ) {
	$alone = array(
		'ja' => 'JP',
		'el' => 'GR',
		'uk' => 'UA',
		'fi' => 'FI',
		'et' => 'EE',
		'vi' => 'VN',
		'th' => 'TH',
		'hy' => 'AM',
		'lv' => 'LV',
	);
	$place = preg_match( '/^[a-z]{2,3}_([A-Z]{2})/', $locale, $match ) ? $match[1] : ( isset( $alone[ $locale ] ) ? $alone[ $locale ] : '' );
	// Bands from top to bottom or from left to right: color, and how wide it is. Crosses: background, cross and its inside.
	$bands = array(
		'DE' => 'h 000 1 d00 1 ffce00 1',
		'AT' => 'h c8102e 1 fff 1 c8102e 1',
		'NL' => 'h ae1c28 1 fff 1 21468b 1',
		'RU' => 'h fff 1 0039a6 1 d52b1e 1',
		'HU' => 'h cd2a3e 1 fff 1 436f4d 1',
		'BG' => 'h fff 1 00966e 1 d62612 1',
		'LT' => 'h fdb913 1 006a44 1 c1272d 1',
		'EE' => 'h 0072ce 1 000 1 fff 1',
		'AM' => 'h d90012 1 0033a0 1 f2a800 1',
		'LV' => 'h 9e3039 2 fff 1 9e3039 2',
		'ES' => 'h aa151b 1 f1bf00 2 aa151b 1',
		'TH' => 'h a51931 1 fff 1 2d2a4a 2 fff 1 a51931 1',
		'UA' => 'h 0057b7 1 ffd700 1',
		'PL' => 'h fff 1 dc143c 1',
		'ID' => 'h ce1126 1 fff 1',
		'IT' => 'v 009246 1 fff 1 ce2b37 1',
		'FR' => 'v 002395 1 fff 1 ed2939 1',
		'BE' => 'v 000 1 fae042 1 ed2939 1',
		'RO' => 'v 002b7f 1 fcd116 1 ce1126 1',
		'DK' => 'x c8102e fff',
		'SE' => 'x 006aa7 fecc00',
		'FI' => 'x fff 003580',
		'NO' => 'x ba0c2f fff 00205b',
		'IS' => 'x 02529c fff dc1e35',
	);
	$star  = static function ( $x, $y, $size ) {
		$points = array();
		for ( $turn = 0; $turn < 10; $turn++ ) {
			$far      = $turn % 2 ? $size * 0.382 : $size;
			$points[] = round( $x + $far * sin( $turn * M_PI / 5 ), 2 ) . ' ' . round( $y - $far * cos( $turn * M_PI / 5 ), 2 );
		}
		return 'M' . implode( 'L', $points ) . 'z';
	};
	$drawn = array(
		'JP' => '<path fill="#fff" d="M0 0h30v20H0z"/><circle cx="15" cy="10" r="6" fill="#bc002d"/>',
		'CH' => '<path fill="#d52b1e" d="M0 0h30v20H0z"/><path fill="#fff" d="M13 4h4v4h4v4h-4v4h-4v-4H9V8h4z"/>',
		'CZ' => '<path fill="#fff" d="M0 0h30v10H0z"/><path fill="#d7141a" d="M0 10h30v10H0z"/><path fill="#11457e" d="M0 0l15 10L0 20z"/>',
		'GR' => '<path fill="#0d5eaf" d="M0 0h30v20H0z"/><path stroke="#fff" stroke-width="2.200" d="M11 3.300h19M11 7.800h19M0 12.200h30M0 16.700h30M0 5.500h11M5.500 0v11"/>',
		'PT' => '<path fill="#060" d="M0 0h12v20H0z"/><path fill="#d00" d="M12 0h18v20H12z"/><circle cx="12" cy="10" r="4" fill="#ffcc4d"/><path fill="#d00" d="M10 8h4v3a2 2 0 0 1-4 0z"/>',
		'BR' => '<path fill="#009739" d="M0 0h30v20H0z"/><path fill="#fedd00" d="M15 2.500L27 10l-12 7.500L3 10z"/><circle cx="15" cy="10" r="4.200" fill="#012169"/>',
		'TR' => '<path fill="#e30a17" d="M0 0h30v20H0z"/><circle cx="11" cy="10" r="5" fill="#fff"/><circle cx="12.300" cy="10" r="4" fill="#e30a17"/><path fill="#fff" d="' . $star( 17.5, 10, 2.5 ) . '"/>',
		'VN' => '<path fill="#da251d" d="M0 0h30v20H0z"/><path fill="#ff0" d="' . $star( 15, 10.5, 6 ) . '"/>',
		'CN' => '<path fill="#de2910" d="M0 0h30v20H0z"/><path fill="#ffde00" d="' . $star( 5, 5, 3 ) . $star( 10, 2, 1 ) . $star( 12, 4, 1 ) . $star( 12, 7, 1 ) . $star( 10, 9, 1 ) . '"/>',
		'GB' => '<path fill="#012169" d="M0 0h30v20H0z"/><path stroke="#fff" stroke-width="4" d="M0 0l30 20M30 0L0 20"/><path stroke="#c8102e" stroke-width="1.500" d="M0 0l30 20M30 0L0 20"/><path stroke="#fff" stroke-width="6.600" d="M15 0v20M0 10h30"/><path stroke="#c8102e" stroke-width="4" d="M15 0v20M0 10h30"/>',
		'US' => '<path fill="#fff" d="M0 0h30v20H0z"/><path stroke="#b22234" stroke-width="1.540" d="M0 .77h30M0 3.850h30M0 6.920h30M0 10h30M0 13.080h30M0 16.150h30M0 19.230h30"/><path fill="#3c3b6e" d="M0 0h12v10.770H0z"/><path stroke="#fff" stroke-dasharray="1 1.500" d="M1 2h10M2 4.200h9M1 6.400h10M2 8.600h9"/>',
	);
	if ( isset( $drawn[ $place ] ) ) {
		return $drawn[ $place ];
	}
	if ( ! isset( $bands[ $place ] ) ) {
		return '';
	}
	$parts = explode( ' ', $bands[ $place ] );
	$way   = array_shift( $parts );
	if ( 'x' === $way ) {
		$cross = 'M10.500 0v20M0 10h30';
		return '<path fill="#' . $parts[0] . '" d="M0 0h30v20H0z"/><path stroke="#' . $parts[1] . '" stroke-width="' . ( isset( $parts[2] ) ? 5 : 4 ) . '" d="' . $cross . '"/>' . ( isset( $parts[2] ) ? '<path stroke="#' . $parts[2] . '" stroke-width="2.500" d="' . $cross . '"/>' : '' );
	}
	$html = '';
	$at   = 0;
	$all  = 0;
	$pair = array_chunk( $parts, 2 );
	foreach ( $pair as $one ) {
		$all += (int) $one[1];
	}
	foreach ( $pair as $one ) {
		$size  = ( 'h' === $way ? 20 : 30 ) * (int) $one[1] / $all;
		$html .= sprintf( '<path fill="#%s" d="%s"/>', $one[0], 'h' === $way ? 'M0 ' . round( $at, 2 ) . 'h30v' . round( $size, 2 ) . 'H0z' : 'M' . round( $at, 2 ) . ' 0h' . round( $size, 2 ) . 'v20h-' . round( $size, 2 ) . 'z' );
		$at   += $size;
	}
	return $html;
}

/**
 * The switcher as HTML. Empty when there is only one language to see.
 *
 * @param array $args show: names, short or drop. wrap: whether to put it in a nav.
 * @return string
 */
function switcher( array $args = array() ) {
	$args  = array_merge(
		array(
			'show' => switcher_setting( 'look' ),
			'wrap' => true,
		),
		$args
	);
	$links = switcher_links();
	if ( ! $links ) {
		return '';
	}
	$short = 'short' === $args['show'];
	$flags = (bool) switcher_setting( 'flags' );
	$items = '';
	$now   = '';
	foreach ( $links as $link ) {
		$flag  = $flags ? language_flag( $link['code'] ) : '';
		$words = esc_html( $short ? $link['short'] : $link['name'] );
		$about = ' lang="' . esc_attr( $link['lang'] ) . '" dir="' . ( $link['rtl'] ? 'rtl' : 'ltr' ) . '"' . ( '' === $link['note'] ? '' : ' title="' . esc_attr( $link['note'] ) . '"' );
		if ( $link['current'] || '' === $now ) {
			$now = $flag . esc_html( $link['name'] );
		}
		if ( $short ) {
			$words = '<span aria-hidden="true">' . $words . '</span><span class="openplug-languages-hidden">' . esc_html( $link['name'] ) . '</span>';
		}
		$words .= '' === $link['note'] ? '' : '<span class="openplug-languages-hidden">. ' . esc_html( $link['note'] ) . '</span>';
		$items .= '<li' . ( $link['current'] ? ' class="is-current"' : ( '' === $link['note'] ? '' : ' class="is-elsewhere"' ) ) . '>';
		$items .= '' === $link['url'] ? '<span class="openplug-languages-off"' . $about . '>' : '<a href="' . esc_url( $link['url'] ) . '" hreflang="' . esc_attr( $link['lang'] ) . '"' . $about . ( $link['current'] ? ' aria-current="true"' : '' ) . '>';
		$items .= $flag . $words . ( '' === $link['url'] ? '</span>' : '</a>' ) . '</li>';
	}
	wp_enqueue_style( 'openplug-translations-switcher' );
	$list = '<ul class="openplug-languages-list' . ( $short ? ' is-short' : '' ) . '">' . $items . '</ul>';
	if ( 'drop' === $args['show'] ) {
		wp_enqueue_script( 'openplug-translations-switcher' );
		$list = '<details class="openplug-languages-drop"><summary><svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c5 5.5 5 12.5 0 18M12 3c-5 5.5-5 12.5 0 18"/></svg><span class="openplug-languages-hidden">' . esc_html__( 'Language', 'openplug-translations' ) . ': </span>' . $now . '</summary>' . $list . '</details>';
	}
	return $args['wrap'] ? '<nav class="openplug-languages" aria-label="' . esc_attr__( 'Language', 'openplug-translations' ) . '">' . $list . '</nav>' : $list;
}

/**
 * Links to the other languages around the text of a post, for who arrives there from a search and does not look at the
 * menu.
 *
 * @param string $content Content.
 * @return string
 */
function add_to_post( $content ) {
	$where = (string) settings()->get( 'post_links' );
	if ( ! in_array( $where, array( 'before', 'after' ), true ) || ! is_singular() || ! in_the_loop() || ! is_main_query() || get_the_ID() !== get_queried_object_id() || is_feed() || doing_filter( 'get_the_excerpt' ) || previewed() ) {
		return $content;
	}

	/**
	 * Filters the types of content with links to the other languages around their text.
	 *
	 * @param string[] $types Names of post types. By default all those that are translated, except pages.
	 */
	$types = (array) apply_filters( 'openplug_translations_post_links_types', array_diff( translatable_types(), array( 'page' ) ) );
	$names = array();
	foreach ( in_array( get_post_type(), $types, true ) ? switcher_links() : array() as $link ) {
		if ( ! $link['current'] && $link['exact'] ) {
			$names[] = '<a href="' . esc_url( $link['url'] ) . '" hreflang="' . esc_attr( $link['lang'] ) . '" lang="' . esc_attr( $link['lang'] ) . '" dir="' . ( $link['rtl'] ? 'rtl' : 'ltr' ) . '">' . esc_html( $link['name'] ) . '</a>';
		}
	}
	if ( ! $names ) {
		return $content;
	}
	$line = '<p class="openplug-languages-post">' . esc_html( visitor_words( visit_language() )['others'] ) . ' ' . implode( ', ', $names ) . '</p>';
	return 'before' === $where ? $line . $content : $content . $line;
}

/**
 * Registers the block and the style.
 */
function register_switcher() {
	wp_register_style( 'openplug-translations-switcher', plugins_url( 'assets/switcher.css', __DIR__ ), array(), VERSION );
	wp_register_script(
		'openplug-translations-switcher',
		plugins_url( 'assets/switcher.js', __DIR__ ),
		array(),
		VERSION,
		array(
			'in_footer' => true,
			'strategy'  => 'defer',
		)
	);
	wp_register_script( 'openplug-translations-block', plugins_url( 'assets/block.js', __DIR__ ), array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ), VERSION, true );
	register_block_type(
		'openplug/languages',
		array(
			'api_version'           => 3,
			'title'                 => __( 'Languages', 'openplug-translations' ),
			'description'           => __( 'Links to this page in the other languages.', 'openplug-translations' ),
			'category'              => 'widgets',
			'icon'                  => 'translation',
			'keywords'              => array( 'language', 'translation', 'switcher' ),
			'attributes'            => array(
				'show' => array(
					'type'    => 'string',
					'enum'    => array( 'names', 'short', 'drop' ),
					'default' => 'names',
				),
			),
			'supports'              => array(
				'html'       => false,
				'color'      => array( 'link' => true ),
				'typography' => array(
					'fontSize'   => true,
					'lineHeight' => true,
				),
				'spacing'    => array(
					'margin'  => true,
					'padding' => true,
				),
			),
			'editor_script_handles' => array( 'openplug-translations-block' ),
			'style_handles'         => array( 'openplug-translations-switcher' ),
			'render_callback'       => static function ( $attributes ) {
				$html = switcher(
					array(
						'show' => $attributes['show'],
						'wrap' => false,
					)
				);
				if ( '' === $html ) {
					return '';
				}
				if ( ! empty( $attributes['inMenu'] ) ) {
					return '<div class="openplug-languages">' . $html . '</div>'; // The menu is a nav already.
				}
				return '<nav ' . get_block_wrapper_attributes(
					array(
						'class'      => 'openplug-languages',
						'aria-label' => __( 'Language', 'openplug-translations' ),
					)
				) . '>' . $html . '</nav>';
			},
		)
	);
}

/**
 * Follows which menu of the page is being made: the switcher goes in the first one, unless it is in the footer.
 *
 * @param string|null $change enter or leave, for a menu; footer or end, for the footer. Null to ask.
 * @return bool Whether what is being made now is the main menu, or the one that opens on phones.
 */
function in_main_menu( $change = null ) {
	static $chosen = false;
	static $open   = 0;
	static $footer = 0;
	if ( 'footer' === $change || 'end' === $change ) {
		$footer += 'footer' === $change ? 1 : -1;
	} elseif ( 'enter' === $change ) {
		if ( $open || ( ! $chosen && ! $footer ) ) {
			++$open;
			$chosen = true;
		}
	} elseif ( 'leave' === $change && $open ) {
		--$open;
	}
	return $open > 0;
}

/**
 * Whether a part of the theme is its footer.
 *
 * @param array $block Block.
 * @return bool
 */
function is_footer( array $block ) {
	return 'core/template-part' === $block['blockName'] && preg_match( '/footer/i', ( isset( $block['attrs']['slug'] ) ? $block['attrs']['slug'] : '' ) . ' ' . ( isset( $block['attrs']['tagName'] ) ? $block['attrs']['tagName'] : '' ) . ' ' . ( isset( $block['attrs']['area'] ) ? $block['attrs']['area'] : '' ) );
}

/**
 * Whether a list of items of a menu already has the switcher, put there by somebody.
 *
 * @param \WP_Block_List $blocks Items.
 * @return bool
 */
function has_switcher( $blocks ) {
	foreach ( $blocks as $block ) {
		$attrs = $block->parsed_block['attrs'];
		if ( 'openplug/languages' === $block->name || ( isset( $attrs['url'] ) && SWITCHER === $attrs['url'] ) || has_switcher( $block->inner_blocks ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Puts the switcher in the Navigation block.
 *
 * @param \WP_Block_List $blocks Items.
 * @return \WP_Block_List
 */
function add_to_navigation( $blocks ) {
	if ( ! $blocks instanceof \WP_Block_List ) {
		return $blocks;
	}
	$all = array();
	foreach ( $blocks as $block ) {
		if ( 'openplug/languages' === $block->name ) {
			$block->parsed_block['attrs']['inMenu'] = true;
			unset( $block->attributes ); // WordPress makes them again from the ones above.
		}
		$all[] = $block;
	}
	if ( ! in_main_menu() || 'menu' !== switcher_setting( 'place' ) || has_switcher( $blocks ) || ! switcher_links() ) {
		return $all ? new \WP_Block_List( $all ) : $blocks;
	}
	$all[] = new \WP_Block(
		array(
			'blockName'    => 'openplug/languages',
			'attrs'        => array(
				'show'   => switcher_setting( 'look' ),
				'inMenu' => true,
			),
			'innerBlocks'  => array(),
			'innerHTML'    => '',
			'innerContent' => array(),
		)
	);
	return new \WP_Block_List( $all );
}

/**
 * Place of the theme where the main menu is, for themes that are not made of blocks.
 *
 * @return string Empty when there is none.
 */
function main_location() {
	$asked = switcher_setting( 'location' );
	$all   = array_keys( (array) get_registered_nav_menus() );
	if ( '' !== $asked && in_array( $asked, array_map( 'sanitize_key', $all ), true ) ) {
		return $asked;
	}
	$used = array_keys( array_filter( (array) get_nav_menu_locations() ) );
	$used = array_values( array_intersect( $all, $used ) );
	foreach ( array( $used, $all ) as $list ) {
		foreach ( $list as $name ) {
			if ( preg_match( '/primary|main|header|principal|^menu-1$/i', (string) $name ) ) {
				return sanitize_key( $name );
			}
		}
		if ( $list ) {
			return sanitize_key( $list[0] );
		}
	}
	return '';
}

/**
 * Puts the switcher at the end of a menu of the theme.
 *
 * @param string          $html Items.
 * @param \stdClass|array $args Arguments of the menu.
 * @return string
 */
function add_to_menu( $html, $args ) {
	$args  = (object) $args;
	$place = isset( $args->theme_location ) ? sanitize_key( (string) $args->theme_location ) : '';
	if ( '' === $place || 'menu' !== switcher_setting( 'place' ) || false !== strpos( $html, 'openplug-languages' ) || main_location() !== $place ) {
		return $html;
	}
	$list = switcher( array( 'wrap' => false ) );
	if ( '' === $list ) {
		return $html;
	}
	$item = '<li class="menu-item openplug-languages">' . $list . '</li>';
	$end  = doing_filter( 'wp_page_menu' ) ? strrpos( $html, '</ul>' ) : false; // Without a menu, themes show the pages.
	return false === $end ? $html . $item : substr_replace( $html, $item, $end, 0 );
}

/**
 * The switcher where somebody writes [openplug_languages], or [openplug_languages show="drop"].
 *
 * @param array|string $attributes Attributes.
 * @return string
 */
function switcher_shortcode( $attributes ) {
	$show = isset( $attributes['show'] ) && in_array( $attributes['show'], array( 'names', 'short', 'drop' ), true ) ? $attributes['show'] : switcher_setting( 'look' );
	return is_active() ? switcher( array( 'show' => $show ) ) : '';
}
add_shortcode( 'openplug_languages', __NAMESPACE__ . '\\switcher_shortcode' ); // Also when we do nothing: visitors must not read it.

if ( is_active() ) {
	add_action( 'init', __NAMESPACE__ . '\\register_switcher' );
	add_filter( 'the_content', __NAMESPACE__ . '\\add_to_post', 60 ); // After translate_links().
	add_filter( 'openplug_language_links', __NAMESPACE__ . '\\language_links', 10, 0 );
	add_action(
		'openplug_language_switcher',
		static function ( $args = array() ) {
			echo switcher_shortcode( is_array( $args ) ? $args : array() ); // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped by switcher().
		}
	);
	add_filter(
		'show_admin_bar',
		static function ( $show ) {
			return $show && ! isset( $_GET['openplug_bare'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The preview in Settings.
		}
	);
	add_filter(
		'walker_nav_menu_start_el',
		static function ( $html, $item ) {
			return SWITCHER === $item->url ? switcher( array( 'wrap' => false ) ) : $html;
		},
		10,
		2
	);
	add_filter( 'wp_nav_menu_items', __NAMESPACE__ . '\\add_to_menu', 20, 2 );
	add_filter( 'wp_page_menu', __NAMESPACE__ . '\\add_to_menu', 20, 2 );
	add_filter(
		'render_block_core/navigation-link',
		static function ( $html, $block ) {
			if ( ! isset( $block['attrs']['url'] ) || SWITCHER !== $block['attrs']['url'] ) {
				return $html;
			}
			$list = switcher( array( 'wrap' => false ) );
			return '' === $list ? '' : '<li class="wp-block-navigation-item openplug-languages">' . $list . '</li>';
		},
		10,
		2
	);
	add_filter(
		'block_core_navigation_listable_blocks',
		static function ( $names ) {
			return array_merge( (array) $names, array( 'openplug/languages' ) );
		}
	);
	add_filter( 'block_core_navigation_render_inner_blocks', __NAMESPACE__ . '\\add_to_navigation', 30 );
	add_filter(
		'pre_render_block',
		static function ( $html, $block ) {
			if ( null === $html && is_footer( $block ) ) {
				in_main_menu( 'footer' );
			} elseif ( null === $html && 'core/navigation' === $block['blockName'] ) {
				in_main_menu( 'enter' );
			}
			return $html;
		},
		PHP_INT_MAX,
		2
	);
	add_filter(
		'render_block_core/template-part',
		static function ( $html, $block ) {
			is_footer( $block ) && in_main_menu( 'end' );
			return $html;
		},
		10,
		2
	);
	add_filter(
		'render_block_core/navigation',
		static function ( $html ) {
			in_main_menu( 'leave' );
			return $html;
		}
	);
	add_action(
		'wp_footer',
		static function () {
			if ( 'corner' === switcher_setting( 'place' ) ) {
				$html = switcher();
				echo '' === $html ? '' : '<div class="openplug-languages-corner">' . $html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped by switcher().
			}
		},
		5
	);
}

/**
 * Settings about the look of the switcher, besides switcher_fields().
 *
 * @return array[]
 */
function switcher_sections() {
	$sections = array(
		array(
			'title'  => __( 'More ways to other languages', 'openplug-translations' ),
			'text'   => __( 'For visitors who arrive from a search, in the middle of the site. And flags, if you want them.', 'openplug-translations' ),
			'id'     => 'more-ways',
			'closed' => true,
			'fields' => array(
				'suggest'    => array(
					'type'  => 'checkbox',
					'label' => __( 'Language of the browser', 'openplug-translations' ),
					'text'  => __( 'Shows a small line to who reads another language of the site', 'openplug-translations' ),
					'help'  => __( 'Such as “Diese Seite gibt es auch auf Deutsch”, only when this page is translated. Nobody is moved without pressing it, and who closes it does not see it again.', 'openplug-translations' ),
				),
				'post_links' => array(
					'type'    => 'radio',
					'label'   => __( 'Links around the text of posts', 'openplug-translations' ),
					'options' => array(
						'none'   => __( 'None', 'openplug-translations' ),
						'before' => __( 'Before the text', 'openplug-translations' ),
						'after'  => __( 'After the text', 'openplug-translations' ),
					),
					'help'    => __( 'Such as “Other languages: Deutsch, Italiano”, on the posts that are translated. Not on pages.', 'openplug-translations' ),
				),
			),
		),
	);
	$fields   = array(
		'flags' => array(
			'type'  => 'checkbox',
			'label' => __( 'Flags', 'openplug-translations' ),
			'text'  => __( 'Puts a small flag beside each language', 'openplug-translations' ),
			'help'  => __( 'Off, because names are clearer. A flag is of a country, not of a language: English belongs to many. So the name, or its short code, is always there too.', 'openplug-translations' ),
		),
	);
	foreach ( other_languages() ? array_merge( array( main_language()['code'] => main_language() ), other_languages() ) : array() as $code => $language ) {
		$fields[ 'flag_' . $code ] = array(
			'type'  => 'image',
			/* translators: %s: name of a language. */
			'label' => sprintf( __( 'Picture for %s', 'openplug-translations' ), $language['name'] ),
			'when'  => array( 'flags' => array( '1' ) ),
			'help'  => '' === draw_flag( $language['locale'] ) ? __( 'We have no drawing for this language: without a picture, only its name appears.', 'openplug-translations' ) : __( 'Only if you want another one than ours.', 'openplug-translations' ),
		);
	}
	$sections[0]['fields'] += $fields;
	return $sections;
}
