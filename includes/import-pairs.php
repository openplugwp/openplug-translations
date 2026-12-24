<?php
/**
 * Finds which sentence of a page is which in a translation that was written elsewhere.
 *
 * The usual reading, read_sentences(), wants two identical pages. Those made with another plugin are the same page with
 * small differences: a link that leads to the English page, the same picture with another number. Here those are not a
 * reason to give up. What would be lost if the page followed its original is, and is said by name.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * Pairs some sentences with those of the translation, in order. Their marks are paired by what they are.
 *
 * @param \stdClass[] $a    Those of the original, by number.
 * @param \stdClass[] $b    Those of the translation.
 * @param array       $list Sentences as we keep them, by number.
 * @param array       $lost What the original does not have. Styles is added here.
 * @return array|null Null when they are not the same sentences.
 */
function pair_units( array $a, array $b, array $list, array &$lost ) {
	if ( count( $a ) !== count( $b ) ) {
		return null;
	}
	$b    = $a ? array_combine( array_keys( $a ), array_values( $b ) ) : array();
	$more = false;
	foreach ( $a as $number => $unit ) {
		$own = $b[ $number ];
		if ( $unit->part !== $own->part || $unit->kind !== $own->kind || $unit->tag !== $own->tag || ( 'attribute' === $unit->kind && $unit->name !== $own->name ) ) {
			return null;
		}
		$free = $unit->marks;
		$as   = array();
		foreach ( array( true, false ) as $exact ) {
			foreach ( $own->marks as $n => $mark ) {
				if ( isset( $as[ $n ] ) ) {
					continue;
				}
				foreach ( $free as $m => $other ) {
					if ( $other['pair'] === $mark['pair'] && $other['name'] === $mark['name'] && ( ! $exact || $other['raw'] === $mark['raw'] ) ) {
						$as[ $n ] = $m;
						unset( $free[ $m ] );
						break;
					}
				}
			}
		}
		$more = $more || count( $as ) < count( $own->marks ); // A bold or a link the original does not have.
		$text = preg_replace_callback(
			'~<(/?)(\d+)(/?)>~',
			static function ( $match ) use ( $as ) {
				return isset( $as[ (int) $match[2] ] ) ? '<' . $match[1] . $as[ (int) $match[2] ] . $match[3] . '>' : '';
			},
			$own->text
		);

		$list[ $number ]['t'] = $text;
		unset( $list[ $number ]['w'], $list[ $number ]['m'], $list[ $number ]['h'] );
	}
	if ( $more ) {
		$lost['styles'] = true;
	}
	return $list;
}

/**
 * Takes the translations out of a page that was written elsewhere, part by part.
 *
 * @param Page  $page Original.
 * @param Page  $own  Translation.
 * @param array $list Sentences of the original, as match_sentences() gives them.
 * @param array $lost What could not be paired, by name: layout, content, fields, styles.
 * @return array Sentences.
 */
function read_loosely( Page $page, Page $own, array $list, array &$lost ) {
	$parts = array( array(), array() );
	foreach ( array( $page, $own ) as $side => $one ) {
		foreach ( $one->units() as $number => $unit ) {
			$parts[ $side ][ $unit->part ][ $number ] = $unit;
		}
	}
	list( $a, $b ) = $parts;
	if ( $page->outline() !== $own->outline() ) {
		$lost['layout'] = true;
	}
	foreach ( $a as $part => $units ) {
		if ( ! isset( $b[ $part ] ) ) {
			if ( 'content' === $part ) {
				$lost['content'] = true;
			}
			continue; // A summary or a field that was never written there: its sentences are still to translate.
		}
		$new = pair_units( $units, $b[ $part ], $list, $lost );
		if ( null === $new ) {
			$lost[ 0 === strpos( (string) $part, 'field:' ) ? 'fields' : 'content' ] = true;
		} else {
			$list = $new;
		}
	}
	foreach ( array_diff_key( $b, $a ) as $part => $units ) {
		$lost[ 0 === strpos( (string) $part, 'field:' ) ? 'fields' : 'content' ] = true; // Only the translation has it.
	}
	return $list;
}

/**
 * A page without what changes from a language to another and is not a text: its links and pictures are given apart, and
 * the numbers of pictures, sizes and names of places are taken away.
 *
 * @param string $html Content.
 * @return array{html:string,links:string[],pictures:string[]}
 */
function bare_page( $html ) {
	$links    = array();
	$pictures = array();
	$source   = (string) $html;
	$html     = preg_replace_callback(
		'~<!--\s+(/?wp:[a-z][\w/-]*)\s+(\{.*?\})\s+(/?)-->~s',
		static function ( $match ) use ( &$links, &$pictures ) {
			$data = json_decode( $match[2], true );
			$walk = static function ( $value ) use ( &$walk, &$links, &$pictures ) {
				$kept = array();
				foreach ( $value as $key => $one ) {
					if ( in_array( (string) $key, array( 'id', 'ids', 'mediaId', 'ref', 'rel', 'linkTarget', 'width', 'height', 'sizeSlug', 'anchor', 'metadata' ), true ) ) {
						continue;
					}
					if ( is_string( $one ) && preg_match( '~^(?:https?:/)?/|^#~', $one ) ) {
						preg_match( '~\.(?:jpe?g|png|gif|webp|avif|svg|mp4|webm)(?:\?|$)~i', $one ) ? $pictures[] = $one : $links[] = $one;
						$one = '';
					}
					$kept[ $key ] = is_array( $one ) ? $walk( $one ) : $one;
				}
				return $kept;
			};
			return '<!-- ' . $match[1] . ' ' . ( is_array( $data ) ? wp_json_encode( $walk( $data ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) : $match[2] ) . ' ' . $match[3] . '-->';
		},
		$source
	);
	$html     = null === $html ? null : preg_replace_callback(
		'~<([a-z][\w-]*)((?:\s+[^\s=>"\'/]+(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'>]+))?)*)\s*/?>~i',
		static function ( $match ) use ( &$links, &$pictures ) {
			preg_match_all( '~([^\s=>"\'/]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+)))?~', $match[2], $all, PREG_SET_ORDER );
			$kept = array();
			foreach ( $all as $one ) {
				$name  = strtolower( $one[1] );
				$value = html_entity_decode( implode( '', array_slice( $one, 2 ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				if ( 'href' === $name ) {
					$links[] = $value;
				} elseif ( in_array( $name, array( 'src', 'poster' ), true ) ) {
					$pictures[] = $value;
				} elseif ( 'class' === $name ) {
					$value = array_diff( preg_split( '~\s+~', trim( preg_replace( '~\b(?:wp-image|wp-att|attachment)-\d+\b|\bsize-\w+\b~', '', $value ) ) ), array( '' ) );
					if ( $value ) {
						$kept[] = 'class=' . implode( ' ', $value );
					}
				} elseif ( ! in_array( $name, array( 'id', 'srcset', 'sizes', 'width', 'height', 'decoding', 'loading', 'fetchpriority', 'rel', 'target', 'lang', 'dir', 'hreflang', 'data-id', 'data-link', 'data-full-url', 'data-type' ), true ) ) {
					$kept[] = $name . '=' . $value;
				}
			}
			sort( $kept );
			return '<' . strtolower( $match[1] ) . ' ' . implode( ' ', $kept ) . '>';
		},
		$html
	);
	return array(
		'html'     => null === $html ? $source : $html, // Too long for PHP to compare piece by piece: as it is.
		'links'    => $links,
		'pictures' => $pictures,
	);
}

/**
 * Whether two links lead to the same page, each in its language.
 *
 * @param string   $a     Link of the original.
 * @param string   $b     Link of the translation.
 * @param string   $code  Language of the translation.
 * @param string[] $hosts Domains the languages had, that are this site too.
 * @return bool
 */
function same_link( $a, $b, $code, array $hosts = array() ) {
	if ( $a === $b || ( '#' === substr( $a, 0, 1 ) && '#' === substr( $b, 0, 1 ) ) ) {
		return true; // The names of the places on a page come from its headings, so they are translated too.
	}
	$ids  = array();
	$ways = array();
	foreach ( array( $a, $b ) as $url ) {
		$url  = (string) preg_replace( '~#.*$~s', '', $url );
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( in_array( $host, $hosts, true ) ) {
			$url = home_base() . preg_replace( '~^(?:https?:)?//[^/]+~i', '', $url );
		} elseif ( '' === $host && '/' === substr( $url, 0, 1 ) ) {
			$url = preg_replace( '~^(https?://[^/]+).*$~', '$1', home_base() ) . $url;
		}
		$main   = untrailingslashit( address_in( set_url_scheme( remove_query_arg( 'lang', $url ) ), main_language()['code'] ) );
		$ways[] = rawurldecode( $main );
		$found  = 0 === strpos( $main . '/', home_base() . '/' ) ? posts_at( array( $url ) ) : array();
		$ids[]  = $found ? group_of( (int) reset( $found ) )['original'] : 0;
	}
	return $ways[0] === $ways[1] || ( $ids[0] && $ids[0] === $ids[1] );
}

/**
 * Whether two addresses are the same picture: another size of it is.
 *
 * @param string $a One.
 * @param string $b The other.
 * @return bool
 */
function same_picture( $a, $b ) {
	$bare = static function ( $url ) {
		return preg_replace( array( '~^(?:https?:)?//[^/]+~i', '~[?#].*$~s', '~(?:-\d+x\d+|-scaled)+(?=\.\w+$)~' ), '', $url );
	};
	return $bare( $a ) === $bare( $b );
}

/**
 * What a translated page would lose if it was made again from its original.
 *
 * @param array    $built The page made again.
 * @param \WP_Post $post  The page as it is.
 * @param string   $code  Its language.
 * @param string[] $hosts See same_link().
 * @return array Some of: links, pictures (what is different, to show it) and other (true).
 */
function page_losses( array $built, $post, $code, array $hosts = array() ) {
	$a     = bare_page( $built['post_content'] );
	$b     = bare_page( $post->post_content );
	$lost  = array();
	$tests = array(
		'links'    => static function ( $x, $y ) use ( $code, $hosts ) {
			return same_link( $x, $y, $code, $hosts );
		},
		'pictures' => __NAMESPACE__ . '\\same_picture',
	);
	foreach ( $tests as $name => $same ) {
		if ( count( $a[ $name ] ) !== count( $b[ $name ] ) ) {
			$lost['other'] = true;
			continue;
		}
		foreach ( $a[ $name ] as $number => $one ) {
			if ( ! $same( $one, $b[ $name ][ $number ] ) ) {
				$lost[ $name ][] = $b[ $name ][ $number ];
			}
		}
	}
	$texts = array(
		'post_title'   => $post->post_title,
		'post_excerpt' => $post->post_excerpt,
		'post_content' => $b['html'],
	);
	if ( ! same_page( array( 'post_content' => $a['html'], 'fields' => isset( $built['fields'] ) ? $built['fields'] : array() ) + $built, (object) ( array( 'ID' => $post->ID ) + $texts ) ) ) {
		$lost['other'] = true;
	}
	return $lost;
}

/**
 * Whether two posts have the same featured picture. The other plugin can keep it twice, once for each language.
 *
 * @param int $a One.
 * @param int $b The other.
 * @return bool
 */
function same_thumbnail( $a, $b ) {
	$one   = (int) get_post_meta( $a, '_thumbnail_id', true );
	$other = (int) get_post_meta( $b, '_thumbnail_id', true );
	return $one === $other || ( $one && $other && get_post_meta( $one, '_wp_attached_file', true ) === get_post_meta( $other, '_wp_attached_file', true ) );
}

/**
 * Keeps the pictures, the files and the links that only the translation has, so that it can follow its original all the
 * same: see swaps.php. Links to the translated version of the same page are not among them: they change by themselves.
 *
 * @param \WP_Post $original Original.
 * @param \WP_Post $post     Translation.
 * @param string   $code     Language.
 * @param array    $built    The translation, as made from the original.
 * @param string[] $hosts    Domains of the languages before.
 * @return bool Whether the page is then the same as it was. If not, nothing is kept.
 */
function keep_own_files( $original, $post, $code, array $built, array $hosts ) {
	learn_swaps( $original, $post );
	$swaps = read_swaps( $post->ID );
	$place = static function ( $what ) {
		return is_int( $what ) ? (string) wp_get_attachment_url( $what ) : (string) $what;
	};
	foreach ( $swaps as $key => $swap ) {
		$same = 'link' === $swap['kind'] ? same_link( $place( $swap['from'] ), $place( $swap['to'] ), $code, $hosts ) : same_picture( $place( $swap['from'] ), $place( $swap['to'] ) );
		if ( $same ) {
			unset( $swaps[ $key ] );
		}
	}
	if ( ! same_thumbnail( $original->ID, $post->ID ) ) {
		$from = (int) get_post_meta( $original->ID, '_thumbnail_id', true );
		$to   = (int) get_post_meta( $post->ID, '_thumbnail_id', true );
		$key  = swap_key( $from );
		if ( ! $from || ! $to || ( isset( $swaps[ $key ] ) && $swaps[ $key ]['to'] !== $to ) ) {
			write_swaps( $post->ID, array() );
			return false;
		}
		$swaps[ $key ] = array(
			'kind' => 'picture',
			'from' => $from,
			'to'   => $to,
		);
	}
	write_swaps( $post->ID, $swaps );
	if ( $swaps && ! page_losses( with_swaps( $built, $post->ID ), $post, $code, $hosts ) ) {
		return true;
	}
	write_swaps( $post->ID, array() );
	return false;
}

/**
 * Reads a translation written elsewhere next to its original, and says whether it can follow it from now on.
 *
 * @param int      $id     Original.
 * @param int      $object Translation.
 * @param string   $code   Its language.
 * @param bool     $loose  Whether it follows also when its links or pictures are different: they become those of the original at its next change.
 * @param string[] $hosts  See same_link().
 * @return array|null mode, sentences, why (what is different, by name), or null when one of the two is gone.
 */
function pair_translation( $id, $object, $code, $loose = false, array $hosts = array() ) {
	$original = get_post( $id );
	$post     = get_post( $object );
	if ( ! $original || ! $post ) {
		return null;
	}
	$page = Page::of( $original );
	$list = match_sentences( array(), $page->units() )[0];
	$own  = array(
		'mode'      => 'own',
		'sentences' => $list,
		'why'       => array( 'builder' => true ),
	);
	if ( is_built( $id ) || is_built( $object ) ) {
		return $own;
	}
	$lost = array();
	$read = read_loosely( $page, Page::of( $post ), $list, $lost );
	if ( get_post_meta( $object, '_icl_lang_duplicate_of', true ) ) {
		// A copy the other plugin made, that nobody has translated yet.
		foreach ( $read as $number => $sentence ) {
			if ( null !== $sentence['t'] && fingerprint( $sentence['t'] ) === $sentence['f'] ) {
				$read[ $number ]['t'] = null;
			}
		}
	}
	$own['sentences'] = $read;
	$built            = $page->build( $read );
	if ( is_wp_error( $built ) ) {
		$lost['layout'] = true;
	} elseif ( ! $lost ) {
		$lost = page_losses( $built, $post, $code, $hosts );
	}
	if ( ! same_thumbnail( $id, $object ) ) {
		$lost['pictures'][] = (string) wp_get_attachment_url( (int) get_post_meta( $object, '_thumbnail_id', true ) );
	}
	if ( $lost && ! array_diff_key( $lost, array( 'links' => 1, 'pictures' => 1 ) ) && keep_own_files( $original, $post, $code, $built, $hosts ) ) {
		$lost         = array();
		$own['swaps'] = true;
	}
	$own['why'] = $lost;
	if ( ! $lost || ( $loose && ! array_diff_key( $lost, array( 'links' => 1, 'pictures' => 1 ) ) ) ) {
		$own['mode'] = 'follows';
	}
	return $own;
}

/**
 * Why a page stays on its own, in words.
 *
 * @param array $why As pair_translation() gives it.
 * @return string
 */
function losses_words( array $why ) {
	$words = array(
		'builder'  => __( 'It is made with a page builder.', 'openplug-translations' ),
		'layout'   => __( 'Its layout is not the one of the original.', 'openplug-translations' ),
		'content'  => __( 'Its sentences are not the same number, or not in the same order.', 'openplug-translations' ),
		'fields'   => __( 'Its custom fields hold other texts.', 'openplug-translations' ),
		'styles'   => __( 'It has links or bold words that the original does not have.', 'openplug-translations' ),
		/* translators: %s: addresses. */
		'links'    => __( 'Some links lead to another place: %s.', 'openplug-translations' ),
		/* translators: %s: names of files. */
		'pictures' => __( 'Some pictures are different: %s.', 'openplug-translations' ),
		'other'    => __( 'Some settings of its blocks, or something in its HTML, are different.', 'openplug-translations' ),
		'broken'   => __( 'It could not be read, after some attempts.', 'openplug-translations' ),
	);
	$said  = array();
	foreach ( array_intersect_key( $words, $why ) as $name => $text ) {
		$few    = is_array( $why[ $name ] ) ? array_slice( array_unique( array_filter( $why[ $name ] ) ), 0, 3 ) : array();
		$few    = array_map(
			static function ( $url ) use ( $name ) {
				return 'pictures' === $name ? basename( (string) preg_replace( '~\?.*$~', '', $url ) ) : $url;
			},
			$few
		);
		$said[] = false === strpos( $text, '%s' ) ? $text : str_replace( '%s', $few ? implode( ', ', $few ) : '–', $text );
	}
	return implode( ' ', $said );
}

/**
 * The sentences of two texts that say the same thing, when they have as many.
 *
 * @param string $original    Text or HTML.
 * @param string $translation Its translation.
 * @return array[] Sentences as we keep them.
 */
function pair_old_texts( $original, $translation ) {
	$page = new Page( '', '', $original );
	$lost = array();
	$list = $page->units() ? pair_units( $page->units(), ( new Page( '', '', $translation ) )->units(), match_sentences( array(), $page->units() )[0], $lost ) : null;
	return $list && ! $lost ? $list : array();
}

/**
 * Remembers the sentences of the import. What the memory already knows stays as it is.
 *
 * @param array  $sentences Sentences.
 * @param string $code      Language.
 * @return string[] Fingerprints of the new ones.
 */
function remember_new( array $sentences, $code ) {
	$new = array();
	foreach ( $sentences as $sentence ) {
		// A long sentence that is the same in both languages was never translated.
		if ( null !== $sentence['t'] && ( fingerprint( $sentence['t'] ) !== $sentence['f'] || str_word_count( $sentence['o'] ) < 4 ) ) {
			$new[ $sentence['f'] ] = $sentence;
		}
	}
	$new = array_diff_key( $new, recall( array_map( 'strval', array_keys( $new ) ), $code ) );
	if ( $new ) {
		remember( $new, $code );
	}
	return array_map( 'strval', array_keys( $new ) );
}
