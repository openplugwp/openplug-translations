<?php
/**
 * Another picture, file or link for one language, in a translation that goes on following its original.
 *
 * A swap says "where the original has this, here there is that". It is kept on the translation, next to its sentences, by
 * what the original has and not by its place: so it is still right when the original is moved or written again. It counts
 * for the whole page: a picture used twice changes in both places. If the original does not have that picture any more, the
 * swap waits, and works again if it comes back.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * On a translation: key => kind (picture, file or link), from, to. Both are the number of a file of the library, or an address.
 */
const SWAPS = '_openplug_translations_swaps';

/**
 * Swaps of a translation.
 *
 * @param int $object Translation.
 * @return array[]
 */
function read_swaps( $object ) {
	$swaps = $object ? get_post_meta( (int) $object, SWAPS, true ) : array();
	return is_array( $swaps ) ? $swaps : array();
}

/**
 * Key of what can be swapped. The same picture, file or address always has the same one.
 *
 * @param int|string $what Number of a file of the library, or address.
 * @return string
 */
function swap_key( $what ) {
	return substr( md5( is_numeric( $what ) ? 'file ' . (int) $what : (string) $what ), 0, 16 );
}

/**
 * Addresses of a file of the library, one for each size.
 *
 * @param int $id Number.
 * @return string[] Size => address, without http: or https:.
 */
function file_addresses( $id ) {
	static $known = array();
	if ( ! isset( $known[ $id ] ) ) {
		$url  = (string) wp_get_attachment_url( $id );
		$all  = array();
		$data = '' === $url ? array() : wp_get_attachment_metadata( $id );
		if ( '' !== $url ) {
			$all['full'] = preg_replace( '~^https?:~', '', $url );
			$folder      = substr( $all['full'], 0, strrpos( $all['full'], '/' ) + 1 );
			if ( ! empty( $data['original_image'] ) ) {
				$all['original'] = $folder . $data['original_image'];
			}
			foreach ( isset( $data['sizes'] ) ? (array) $data['sizes'] : array() as $size => $one ) {
				if ( ! empty( $one['file'] ) ) {
					$all[ $size ] = $folder . $one['file'];
				}
			}
		}
		$known[ $id ] = $all;
	}
	return $known[ $id ];
}

/**
 * What swaps mean, ready to be looked up.
 *
 * @param array[] $swaps Swaps.
 * @return array{ids:int[],urls:string[]} Numbers and addresses: what there is => what comes instead. Addresses have no http:.
 */
function swap_map( array $swaps ) {
	$map = array(
		'ids'  => array(),
		'urls' => array(),
	);
	foreach ( $swaps as $swap ) {
		if ( ! isset( $swap['from'], $swap['to'] ) ) {
			continue;
		}
		$to = is_numeric( $swap['to'] ) ? file_addresses( (int) $swap['to'] ) : array( 'full' => preg_replace( '~^https?:~', '', (string) $swap['to'] ) );
		if ( ! $to ) {
			continue; // The other file was deleted: better the one of the original than none.
		}
		if ( ! is_numeric( $swap['from'] ) ) {
			$map['urls'][ preg_replace( '~^https?:~', '', (string) $swap['from'] ) ] = array( $to['full'], is_numeric( $swap['to'] ) ? '' : (string) $swap['to'] );
			continue;
		}
		if ( is_numeric( $swap['to'] ) ) {
			$map['ids'][ (int) $swap['from'] ] = (int) $swap['to'];
		}
		foreach ( file_addresses( (int) $swap['from'] ) as $size => $url ) {
			$map['urls'][ $url ] = array( isset( $to[ $size ] ) ? $to[ $size ] : $to['full'], is_numeric( $swap['to'] ) ? '' : (string) $swap['to'] );
		}
	}
	return $map;
}

/**
 * An address after the swaps.
 *
 * @param string $url Address, as plain text.
 * @param array  $map As swap_map() gives it.
 * @return string
 */
function swap_url( $url, array $map ) {
	$bare = preg_replace( '~^https?:~', '', $url );
	if ( ! isset( $map['urls'][ $bare ] ) ) {
		return $url;
	}
	list( $new, $whole ) = $map['urls'][ $bare ];
	return '' !== $whole ? $whole : ( preg_match( '~^https?:~', $url, $match ) ? $match[0] : '' ) . $new;
}

/**
 * Blocks whose "id" is a file of the library.
 */
const FILE_BLOCKS = array( 'core/image', 'core/cover', 'core/media-text', 'core/file', 'core/video', 'core/audio', 'core/gallery' );

/**
 * Whether a number inside the settings of a block is a file of the library.
 *
 * @param string $block Block.
 * @param string $name  Name of the setting.
 * @param array  $all   Settings of the block.
 * @return bool
 */
function is_file_setting( $block, $name, array $all ) {
	if ( isset( $all['data'][ '_' . $name ] ) ) {
		$field = acf_field_of( $all['data'][ '_' . $name ] );
		return $field && in_array( $field['type'], array( 'image', 'file', 'gallery' ), true );
	}
	if ( in_array( $block, FILE_BLOCKS, true ) ) {
		return in_array( $name, array( 'id', 'mediaId', 'ids' ), true );
	}
	return 0 !== strpos( $block, 'core/' ) && (bool) preg_match( '~(?:media|image|img|photo|picture|poster|video|audio|logo|icon|background|gallery|file|attachment)(?:_?ids?)?$~i', $name );
}

/**
 * A page, or a part of it, after the swaps.
 *
 * @param string  $html  HTML, with blocks or without.
 * @param array[] $swaps Swaps.
 * @return string
 */
function swap_html( $html, array $swaps ) {
	return $swaps ? swap_markup( (string) $html, swap_map( $swaps ) ) : (string) $html;
}

/**
 * What makes the tags and the settings of the blocks of a page.
 */
const TAGS = '~<!--\s+wp:(?P<block>[a-z][a-z0-9_/-]*)\s+(?P<json>\{.*?\})\s+/?-->|<(?P<tag>[a-z][a-z0-9-]*)(?=[\s/])(?:"[^"]*"|\'[^\']*\'|[^>"\'])*+>~is';

/**
 * Attributes with an address.
 */
const ADDRESSES = '~(\s(?:href|src|poster|data-src|data-href|data-url|data-video|data-full-url|data-link)\s*=\s*)("[^"]*"|\'[^\']*\')~i';

/**
 * The address of a video, alone on its line.
 */
const ALONE = '~(?<=^|[>\n\r])([ \t]*)(https?://[^\s<>"]+)(?=[ \t]*(?:[<\n\r]|$))~';

/**
 * The work of swap_html().
 *
 * @param string $html HTML.
 * @param array  $map  As swap_map() gives it.
 * @return string
 */
function swap_markup( $html, array $map ) {
	if ( ! $map['urls'] || '' === $html ) {
		return $html;
	}
	$new = preg_replace_callback(
		TAGS,
		static function ( $match ) use ( $map ) {
			if ( ! empty( $match['json'] ) ) {
				$block = false === strpos( $match['block'], '/' ) ? 'core/' . $match['block'] : $match['block'];
				return str_replace( $match['json'], swap_json( $match['json'], $block, $map ), $match[0] );
			}
			$tag = preg_replace_callback(
				ADDRESSES,
				static function ( $one ) use ( $map ) {
					$old = trim( html_entity_decode( substr( $one[2], 1, -1 ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
					$new = swap_url( $old, $map );
					return $old === $new ? $one[0] : $one[1] . $one[2][0] . esc_attr( $new ) . $one[2][0];
				},
				$match[0]
			);
			return $map['ids'] ? preg_replace_callback(
				'~(\bwp-image-|\bdata-id=["\'])(\d+)\b~',
				static function ( $one ) use ( $map ) {
					return $one[1] . ( isset( $map['ids'][ (int) $one[2] ] ) ? $map['ids'][ (int) $one[2] ] : $one[2] );
				},
				$tag
			) : $tag;
		},
		$html
	);
	$new = null === $new ? null : preg_replace_callback(
		ALONE,
		static function ( $match ) use ( $map ) {
			$old = html_entity_decode( $match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$new = swap_url( $old, $map );
			return $old === $new ? $match[0] : $match[1] . esc_html( $new );
		},
		$new
	);
	return null === $new ? $html : $new; // Too much for this server: as the original.
}

/**
 * The settings of a block after the swaps. Only the swapped values change, the others stay written as they are.
 *
 * @param string $json  Settings, as WordPress writes them.
 * @param string $block Block.
 * @param array  $map   As swap_map() gives it.
 * @return string
 */
function swap_json( $json, $block, array $map ) {
	$all = json_decode( $json, true );
	if ( ! is_array( $all ) ) {
		return $json;
	}
	$new = preg_replace_callback(
		'~"(?:[^"\\\\]|\\\\.)*+"~s',
		static function ( $match ) use ( $map ) {
			$old = json_decode( $match[0] );
			if ( ! is_string( $old ) || ! preg_match( '~[/:]~', $old ) ) {
				return $match[0];
			}
			$new = false === strpos( $old, '<' ) ? swap_url( $old, $map ) : swap_markup( $old, $map );
			return $old === $new ? $match[0] : Reader::json( $new );
		},
		$json
	);
	$new = null === $new || ! $map['ids'] ? $new : preg_replace_callback(
		'~"([^"\\\\]*)"(\s*:\s*)("?\d+"?|\[\s*"?\d+"?(?:\s*,\s*"?\d+"?)*\s*\])(?=\s*[,}])~',
		static function ( $match ) use ( $map, $block, $all ) {
			if ( ! is_file_setting( $block, $match[1], $all ) ) {
				return $match[0];
			}
			return '"' . $match[1] . '"' . $match[2] . preg_replace_callback(
				'~\d+~',
				static function ( $one ) use ( $map ) {
					return isset( $map['ids'][ (int) $one[0] ] ) ? (string) $map['ids'][ (int) $one[0] ] : $one[0];
				},
				$match[3]
			);
		},
		$new
	);
	return null === $new ? $json : $new;
}

/**
 * The value of a custom field after the swaps.
 *
 * @param mixed   $value Value, as it is kept.
 * @param array[] $swaps Swaps.
 * @param array   $field Field of ACF, or empty.
 * @return mixed
 */
function swap_value( $value, array $swaps, array $field = array() ) {
	if ( ! $swaps || empty( $value ) ) {
		return $value;
	}
	$map  = swap_map( $swaps );
	$type = isset( $field['type'] ) ? $field['type'] : '';
	if ( in_array( $type, array( 'image', 'file', 'gallery' ), true ) ) {
		$one = static function ( $id ) use ( $map ) {
			if ( ! is_numeric( $id ) || ! isset( $map['ids'][ (int) $id ] ) ) {
				return $id;
			}
			return is_int( $id ) ? $map['ids'][ $id ] : (string) $map['ids'][ (int) $id ];
		};
		return is_array( $value ) ? array_map( $one, $value ) : $one( $value );
	}
	if ( is_array( $value ) ) {
		array_walk_recursive(
			$value,
			static function ( &$text ) use ( $map ) {
				$text = is_string( $text ) ? ( false === strpos( $text, '<' ) ? swap_url( $text, $map ) : swap_markup( $text, $map ) ) : $text;
			}
		);
		return $value;
	}
	if ( ! is_string( $value ) ) {
		return $value;
	}
	return preg_match( '~^\s*[\[{]~', $value ) && is_array( json_decode( $value, true ) ) ? swap_json( $value, '', $map ) : ( false === strpos( $value, '<' ) && ! preg_match( '~\s~', trim( $value ) ) ? swap_url( $value, $map ) : swap_markup( $value, $map ) );
}

/**
 * A page we made, with the swaps of its translation.
 *
 * @param array|\WP_Error $built  As Page::build() gives it.
 * @param int             $object Translation, or 0.
 * @return array|\WP_Error
 */
function with_swaps( $built, $object ) {
	$swaps = is_wp_error( $built ) ? array() : read_swaps( $object );
	if ( ! $swaps ) {
		return $built;
	}
	foreach ( array( 'post_content', 'post_excerpt' ) as $name ) {
		if ( isset( $built[ $name ] ) ) {
			$built[ $name ] = swap_html( $built[ $name ], $swaps );
		}
	}
	foreach ( isset( $built['fields'] ) ? $built['fields'] : array() as $key => $value ) {
		$built['fields'][ $key ] = swap_value( $value, $swaps );
	}
	return $built;
}

/**
 * The featured picture of a translation.
 *
 * @param mixed $picture Number of the one of the original.
 * @param int   $object  Translation.
 * @return mixed
 */
function swap_picture( $picture, $object ) {
	return swap_value( $picture, read_swaps( $object ), array( 'type' => 'image' ) );
}

/**
 * File of the library behind an address, whatever its size.
 *
 * @param string $url Address.
 * @return int 0 when it is not one.
 */
function file_at( $url ) {
	static $known = array();
	if ( ! isset( $known[ $url ] ) ) {
		$known[ $url ] = 0;
		$folder        = preg_replace( '~^https?:~', '', wp_get_upload_dir()['baseurl'] );
		$whole         = 0 === strpos( $url, '/' ) && 0 !== strpos( $url, '//' ) ? preg_replace( '~^(https?://[^/]+).*$~', '$1', home_base() ) . $url : $url;
		if ( 0 === strpos( preg_replace( '~^https?:~', '', $whole ), $folder . '/' ) ) {
			$small         = preg_replace( '~-\d+x\d+(?=\.[a-zA-Z0-9]+$)~', '', $whole );
			$known[ $url ] = attachment_url_to_postid( $whole );
			$known[ $url ] = $known[ $url ] || $small === $whole ? $known[ $url ] : attachment_url_to_postid( $small );
		}
	}
	return $known[ $url ];
}

/**
 * Pictures, files and links of a piece of HTML, in the order they are written.
 *
 * @param string $html HTML, with blocks or without.
 * @return array[] Each with what (number of a file, or address) and text (of a link).
 */
function find_swappable( $html ) {
	$found = array();
	$add   = static function ( $what, $text = '' ) use ( &$found ) {
		$what = is_numeric( $what ) ? (int) $what : trim( (string) $what );
		if ( $what && ( is_int( $what ) || preg_match( '~^(?:(?:https?:)?//|/[^/\s]|mailto:|tel:)\S*$~i', $what ) ) ) {
			$found[] = array(
				'what' => $what,
				'text' => $text,
			);
		}
	};
	if ( ! preg_match_all( TAGS, (string) $html, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
		$all = array();
	}
	foreach ( $all as $match ) {
		if ( ! empty( $match['json'][0] ) ) {
			$settings = json_decode( $match['json'][0], true );
			$block    = false === strpos( $match['block'][0], '/' ) ? 'core/' . $match['block'][0] : $match['block'][0];
			$look     = static function ( $value, $name ) use ( &$look, $add, $block, $settings, &$found ) {
				$list = is_array( $value ) && $value && ! array_filter( $value, 'is_array' ) && ! array_diff_key( $value, array_values( $value ) ) && count( array_filter( $value, 'is_numeric' ) ) === count( $value );
				if ( ( is_numeric( $value ) || $list ) && is_file_setting( $block, (string) $name, $settings ) ) {
					array_map( $add, (array) $value );
				} elseif ( is_array( $value ) ) {
					foreach ( $value as $key => $one ) {
						$look( $one, $key );
					}
				} elseif ( is_string( $value ) && false !== strpos( $value, '<' ) ) {
					$found = array_merge( $found, find_swappable( $value ) );
				} elseif ( is_string( $value ) ) {
					$add( $value );
				}
			};
			foreach ( is_array( $settings ) ? $settings : array() as $name => $value ) {
				$look( $value, $name );
			}
			continue;
		}
		$tag = strtolower( $match['tag'][0] );
		if ( in_array( $tag, array( 'link', 'script', 'base', 'form', 'svg', 'use' ), true ) ) {
			continue;
		}
		if ( preg_match( '~\bwp-image-(\d+)\b~', $match[0][0], $own ) || ( 'img' === $tag && preg_match( '~\bdata-id=["\'](\d+)~', $match[0][0], $own ) ) ) {
			$add( $own[1] );
			continue;
		}
		preg_match_all( ADDRESSES, $match[0][0], $links );
		foreach ( $links[2] as $link ) {
			$end  = $match[0][1] + strlen( $match[0][0] );
			$last = 'a' === $tag ? strpos( $html, '</a>', $end ) : false;
			$add( html_entity_decode( substr( $link, 1, -1 ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ), $last ? trim( wp_html_excerpt( substr( $html, $end, $last - $end ), 80 ) ) : '' );
		}
	}
	if ( preg_match_all( ALONE, (string) $html, $all ) ) {
		foreach ( $all[2] as $url ) {
			$add( html_entity_decode( $url, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		}
	}
	return $found;
}

/**
 * Everything in a page that can be another one in a language: pictures, files and links, of its content and of its fields.
 *
 * @param \WP_Post $post Original.
 * @return array[] Key => kind (picture, file or link), what (number or address), text, where (name of the field, or empty).
 */
function swappable( $post ) {
	$items = array();
	$add   = static function ( $what, $text = '', $where = '' ) use ( &$items ) {
		$file = is_int( $what ) ? $what : file_at( $what );
		if ( is_int( $what ) && 'attachment' !== get_post_type( $what ) ) {
			return;
		}
		$what = $file ? $file : $what;
		$key  = swap_key( $what );
		if ( isset( $items[ $key ] ) ) {
			$items[ $key ]['text'] = '' === $items[ $key ]['text'] ? $text : $items[ $key ]['text'];
			return;
		}
		$items[ $key ] = array(
			'kind'  => $file ? ( wp_attachment_is_image( $file ) ? 'picture' : 'file' ) : ( preg_match( '~\.(?:pdf|zip|docx?|xlsx?|pptx?|csv|dwg|dxf|stp|step|mp3|mp4|webm)(?:[?\#]|$)~i', $what ) ? 'file' : 'link' ),
			'what'  => $what,
			'text'  => $text,
			'where' => $where,
		);
	};
	$picture = (int) get_post_meta( $post->ID, '_thumbnail_id', true );
	if ( $picture ) {
		$add( $picture, '', __( 'Featured picture', 'openplug-translations' ) );
	}
	foreach ( array_merge( find_swappable( $post->post_content ), find_swappable( $post->post_excerpt ) ) as $one ) {
		$add( $one['what'], $one['text'] );
	}
	$all = (array) get_post_meta( $post->ID );
	foreach ( $all as $key => $rows ) {
		$field = isset( $all[ '_' . $key ][0] ) ? acf_field_of( $all[ '_' . $key ][0] ) : array();
		if ( ! $field || in_array( field_rule( (string) $key, $field )[0], array( 'same', 'alone' ), true ) ) {
			continue;
		}
		$value = maybe_unserialize( $rows[0] );
		$label = isset( $field['label'] ) ? wp_strip_all_tags( $field['label'] ) : (string) $key;
		if ( in_array( $field['type'], array( 'image', 'file', 'gallery' ), true ) ) {
			foreach ( array_filter( (array) $value, 'is_numeric' ) as $id ) {
				$add( (int) $id, '', $label );
			}
		} elseif ( 'link' === $field['type'] && is_array( $value ) && ! empty( $value['url'] ) ) {
			foreach ( find_swappable( '<a href="' . esc_attr( $value['url'] ) . '">' . esc_html( isset( $value['title'] ) ? $value['title'] : '' ) . '</a>' ) as $one ) {
				$add( $one['what'], $one['text'], $label );
			}
		} elseif ( in_array( $field['type'], array( 'url', 'oembed', 'wysiwyg', 'textarea', 'text' ), true ) && is_string( $value ) ) {
			foreach ( find_swappable( $value ) as $one ) {
				$add( $one['what'], $one['text'], $label );
			}
		}
	}
	return $items;
}

/**
 * One end of a swap, for who shows it.
 *
 * @param int|string $what Number of a file of the library, or address.
 * @return array file (number, or 0), url, name, picture (address of a small one, or empty).
 */
function describe_swap( $what ) {
	$file = is_numeric( $what ) ? (int) $what : 0;
	$url  = $file ? (string) wp_get_attachment_url( $file ) : (string) $what;
	return array(
		'file'    => $file,
		'url'     => $url,
		'name'    => $file && '' !== $url ? wp_basename( $url ) : $url,
		'picture' => $file ? (string) wp_get_attachment_image_url( $file, 'thumbnail' ) : '',
	);
}

/**
 * Pictures, files and links of a page, and which other one a language has in their place.
 *
 * @param int    $id   Post ID, of the original or of any translation.
 * @param string $code Language.
 * @return array[]|\WP_Error Each with: key, kind (picture, file or link), label, original (file, url, name, picture), current (the same, or null: the one of the original), by_itself (a link to a page of the site that has its own translation: visitors already get the right one).
 */
function swaps_of( $id, $code ) {
	$original = check_original( $id, $code );
	if ( is_wp_error( $original ) ) {
		return $original;
	}
	$swaps = read_swaps( version_in( $original->ID, $code ) );
	$items = swappable( $original );
	$links = array_column( wp_list_filter( $items, array( 'kind' => 'link' ) ), 'what' );
	$bare  = array_map(
		static function ( $url ) {
			return (string) preg_replace( '~[?#].*$~s', '', $url );
		},
		$links
	);
	$posts = $links ? posts_at( array_values( array_filter( $bare ) ) ) : array();
	$names = array(
		'picture' => __( 'Picture', 'openplug-translations' ),
		'file'    => __( 'File', 'openplug-translations' ),
		'link'    => __( 'Link', 'openplug-translations' ),
	);
	$rows  = array();
	foreach ( $items as $key => $item ) {
		$from   = 'link' === $item['kind'] ? (string) preg_replace( '~[?#].*$~s', '', $item['what'] ) : '';
		$label  = '' !== $item['where'] ? $item['where'] : $names[ $item['kind'] ];
		$rows[] = array(
			'key'       => (string) $key,
			'kind'      => $item['kind'],
			/* translators: 1: what it is, such as Link, 2: its words. */
			'label'     => '' === $item['text'] ? $label : sprintf( __( '%1$s “%2$s”', 'openplug-translations' ), $label, $item['text'] ),
			'original'  => describe_swap( $item['what'] ),
			'current'   => isset( $swaps[ $key ] ) ? describe_swap( $swaps[ $key ]['to'] ) : null,
			'by_itself' => '' !== $from && isset( $posts[ $from ] ) && in_array( get_post_type( $posts[ $from ] ), translatable_types(), true ),
		);
	}
	return $rows;
}

/**
 * Chooses other pictures, files or links for one language. The translation goes on following the original.
 *
 * If the translation has nothing waiting, visitors see them at once; otherwise together with the rest.
 *
 * @param int    $id   Post ID, of the original or of any translation.
 * @param string $code Language.
 * @param array  $sent Key, as swaps_of() gives it => number of a file of the library, or address. Empty: the one of the original again.
 * @return array|\WP_Error changed (how many), online (whether visitors see them now), before (key => what there was, to go back).
 */
function save_swaps( $id, $code, array $sent ) {
	$original = check_original( $id, $code );
	if ( is_wp_error( $original ) ) {
		return $original;
	}
	if ( ! can_translate( $original, $code ) ) {
		return new \WP_Error( 'openplug_forbidden', __( 'You are not allowed to translate this page. Nothing was saved.', 'openplug-translations' ) );
	}
	$items = swappable( $original );
	$clean = array();
	foreach ( $sent as $key => $to ) {
		$to = is_scalar( $to ) ? trim( (string) $to ) : '';
		if ( ! isset( $items[ $key ] ) ) {
			if ( '' === $to ) {
				$clean[ $key ] = ''; // Not on the page any more: it can still be forgotten.
				continue;
			}
			return new \WP_Error( 'openplug_swap', __( 'One of these pictures, files or links is not on the page any more. Load the page again. Nothing was saved.', 'openplug-translations' ) );
		}
		if ( '' !== $to && ctype_digit( $to ) ) {
			$right = 'attachment' === get_post_type( (int) $to ) && ( 'picture' !== $items[ $key ]['kind'] || wp_attachment_is_image( (int) $to ) );
			if ( ! $right ) {
				return new \WP_Error( 'openplug_swap', __( 'Choose a file of the media library, and a picture where the original has a picture. Nothing was saved.', 'openplug-translations' ) );
			}
			$to = (int) $to;
		} elseif ( '' !== $to ) {
			$to = esc_url_raw( $to );
			if ( '' === $to || 'picture' === $items[ $key ]['kind'] ) {
				return new \WP_Error( 'openplug_swap', __( 'This address is not valid here. Write it whole, such as https://example.com/page, or choose a file of the media library. Nothing was saved.', 'openplug-translations' ) );
			}
		}
		$clean[ $key ] = $to === $items[ $key ]['what'] ? '' : $to;
	}
	if ( ! version_in( $original->ID, $code ) ) {
		$first = save_translation( $original->ID, $code, array() ); // They are kept on the translation: it begins here.
		if ( is_wp_error( $first ) ) {
			return $first;
		}
	}
	return one_at_a_time(
		$original->ID,
		$code,
		static function () use ( $original, $code, $clean, $items ) {
			$link = read_link( $original->ID, $code );
			$post = $link ? get_post( $link['object_id'] ) : null;
			if ( ! $post || 'trash' === $post->post_status ) {
				return new \WP_Error( 'openplug_swap', __( 'This translation is in the Trash. Restore it, then choose again.', 'openplug-translations' ) );
			}
			if ( 'own' === $link['mode'] ) {
				return new \WP_Error( 'openplug_own', __( 'This page is on its own: you change it in the editor of WordPress. Nothing was saved here.', 'openplug-translations' ) );
			}
			$swaps  = read_swaps( $post->ID );
			$before = array();
			foreach ( $clean as $key => $to ) {
				$was = isset( $swaps[ $key ] ) ? $swaps[ $key ]['to'] : '';
				if ( $was === $to ) {
					continue;
				}
				$before[ $key ] = $was;
				if ( '' === $to ) {
					unset( $swaps[ $key ] );
				} else {
					$swaps[ $key ] = array(
						'kind' => $items[ $key ]['kind'],
						'from' => $items[ $key ]['what'],
						'to'   => $to,
					);
				}
			}
			$online = in_array( $post->post_status, ONLINE, true );
			if ( ! $before ) {
				return array(
					'changed' => 0,
					'online'  => $online && ! $link['waiting'],
					'before'  => array(),
				);
			}
			write_swaps( $post->ID, $swaps );
			if ( ! $online || ( ! $link['waiting'] && ! $link['missing'] ) ) {
				$page  = Page::of( $original );
				$built = $page->build( match_sentences( $link['sentences'], $page->units(), $link['spare'] )[0] );
				$done  = is_wp_error( $built ) ? $built : update_post_from( $original, $post->ID, $code, $built );
				if ( is_wp_error( $done ) ) {
					return $done;
				}
			}
			return array(
				'changed' => count( $before ),
				'online'  => $online && ! $link['waiting'] && ! $link['missing'],
				'before'  => $before,
			);
		}
	);
}

/**
 * Keeps the swaps of a translation.
 *
 * @param int     $object Translation.
 * @param array[] $swaps  Swaps.
 */
function write_swaps( $object, array $swaps ) {
	$swaps ? update_post_meta( $object, SWAPS, wp_slash( $swaps ) ) : delete_post_meta( $object, SWAPS );
}

/**
 * Somebody chose another picture, file or link in the editor of WordPress, in a translation that follows. If that is all
 * that is different, it becomes a swap, and the page goes on following.
 *
 * @param \WP_Post $original Original.
 * @param \WP_Post $post     Translation, as it is now.
 * @return bool Whether there are new swaps.
 */
function learn_swaps( $original, $post ) {
	$a = array_column( find_swappable( $original->post_content ), 'what' );
	$b = array_column( find_swappable( $post->post_content ), 'what' );
	if ( ! $a || count( $a ) !== count( $b ) ) {
		return false;
	}
	$swaps = read_swaps( $post->ID );
	$new   = $swaps;
	$seen  = array();
	foreach ( $a as $n => $what ) {
		$file = is_int( $what ) ? $what : file_at( $what );
		$from = $file ? $file : $what;
		$file = is_int( $b[ $n ] ) ? $b[ $n ] : file_at( $b[ $n ] );
		$to   = $file ? $file : $b[ $n ];
		$key  = swap_key( $from );
		if ( isset( $seen[ $key ] ) && $seen[ $key ] !== $to ) {
			return false; // The same picture became two different ones.
		}
		$seen[ $key ] = $to;
		unset( $new[ $key ] );
		if ( $from !== $to ) {
			$new[ $key ] = array(
				'kind' => is_int( $from ) ? ( wp_attachment_is_image( $from ) ? 'picture' : 'file' ) : 'link',
				'from' => $from,
				'to'   => $to,
			);
		}
	}
	if ( $new == $swaps ) { // phpcs:ignore Universal.Operators.StrictComparisons -- The order does not matter.
		return false;
	}
	write_swaps( $post->ID, $new );
	return true;
}
