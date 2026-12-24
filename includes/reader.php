<?php
/**
 * Reads a page into the sentences people translate, and puts the translations back in their place.
 *
 * The page is never taken apart and made again: only the bytes of a translated sentence change, all the
 * others stay the ones of the original. A page read and written with no translation is identical.
 *
 * A sentence is the text of one paragraph, heading, button, cell and so on. Links, bold and pictures inside
 * it become numbered marks, such as "Read <1>our story</1>": who translates can move them, not break them.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * One text: the content of a page, a title, or a value inside the settings of a block.
 */
final class Reader {

	/**
	 * Elements that can be inside a sentence. Every other one ends it.
	 */
	const INLINE = array( 'a', 'abbr', 'acronym', 'b', 'bdi', 'bdo', 'big', 'cite', 'code', 'data', 'del', 'dfn', 'em', 'font', 'i', 'ins', 'kbd', 'mark', 'q', 'ruby', 'rb', 'rp', 'rt', 's', 'samp', 'small', 'span', 'strike', 'strong', 'sub', 'sup', 'time', 'tt', 'u', 'var' );

	/**
	 * Elements without an end.
	 */
	const VOID = array( 'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr' );

	/**
	 * Elements whose content is not text for people. The first four can be inside a sentence.
	 */
	const CLOSED = array( 'svg', 'math', 'style', 'script', 'iframe', 'object', 'template', 'canvas', 'noscript', 'textarea', 'xmp' );

	/**
	 * Attributes of HTML that people read or hear.
	 */
	const ATTRIBUTES = array( 'alt', 'title', 'placeholder', 'aria-label', 'aria-description', 'aria-placeholder', 'aria-roledescription' );

	/**
	 * Blocks whose content is code.
	 */
	const CODE = array( 'core/code', 'core/shortcode', 'core/math', 'core/missing' );

	/**
	 * Settings of the WordPress blocks that are texts: the others of theirs are not. A star is any name.
	 */
	const SETTINGS = array(
		'core/block'                    => array( 'content.*.content', 'content.*.text', 'content.*.alt', 'content.*.title', 'content.*.caption', 'content.*.linkText', 'content.*.label' ),
		'core/categories'               => array( 'label' ),
		'core/comments-pagination-next' => array( 'label' ),
		'core/comments-pagination-previous' => array( 'label' ),
		'core/cover'                    => array( 'alt' ),
		'core/footnotes'                => array( '*.content' ),
		'core/home-link'                => array( 'label', 'description' ),
		'core/navigation-link'          => array( 'label', 'description', 'title' ),
		'core/navigation-overlay-close' => array( 'text' ),
		'core/navigation-submenu'       => array( 'label', 'description', 'title' ),
		'core/playlist'                 => array( 'caption' ),
		'core/playlist-track'           => array( 'imageAlt' ),
		'core/post-author'              => array( 'byline' ),
		'core/post-excerpt'             => array( 'moreText' ),
		'core/post-navigation-link'     => array( 'label' ),
		'core/post-terms'               => array( 'prefix', 'suffix' ),
		'core/query-pagination-next'    => array( 'label' ),
		'core/query-pagination-previous' => array( 'label' ),
		'core/read-more'                => array( 'content' ),
		'core/search'                   => array( 'label', 'placeholder', 'buttonText' ),
		'core/tab-panel'                => array( 'label' ),
		'core/video'                    => array( 'tracks.*.label' ),
		'core/widget-group'             => array( 'title' ),
	);

	/**
	 * Last word of the names other blocks give to their texts, such as cardTitle or button_text.
	 */
	const TEXTS = '/(?:^|[a-z_.-])(?:title|heading|headline|subheading|subtitle|text|content|label|description|caption|placeholder|alt|message|question|answer|quote|body|tagline|byline|prefix|suffix|copy|note)$/i';

	/**
	 * What makes a text HTML: a tag, or a sign written as its name.
	 */
	const MARKUP = '~<[a-zA-Z/!]|&(?:[a-zA-Z]+|\#\d+|\#x[0-9a-fA-F]+);~';

	/**
	 * What is read.
	 *
	 * @var string
	 */
	private $source;

	/**
	 * Whether line breaks are part of the text, as in the classic editor.
	 *
	 * @var bool
	 */
	private $classic;

	/**
	 * Pieces found: walls, texts, tags.
	 *
	 * @var array[]
	 */
	private $pieces = array();

	/**
	 * Places where a sentence is, in order.
	 *
	 * @var array[]
	 */
	private $places = array();

	/**
	 * Sentences, in order.
	 *
	 * @var \stdClass[]
	 */
	private $units = array();

	/**
	 * Texts that are there and that we don't know how to translate.
	 *
	 * @var array[]
	 */
	private $unread = array();

	/**
	 * Whether the text can be read at all.
	 *
	 * @var bool
	 */
	private $readable;

	/**
	 * Reads.
	 *
	 * @param string $source Text.
	 * @param string $kind   page: decides by itself. html: a piece of HTML, where line breaks mean nothing. plain: one text, unless there is HTML in it. json: many values together, such as the footnotes of WordPress.
	 * @param array  $names  Of JSON, paths of the texts, such as "*.content". Empty: they are recognized by name.
	 */
	public function __construct( $source, $kind = 'page', array $names = array( '*.content' ) ) {
		$this->source   = (string) $source;
		$this->classic  = 'page' === $kind && false === strpos( $this->source, '<!-- wp:' );
		$this->readable = (bool) preg_match( '//u', $this->source );
		if ( '' === $this->source ) {
			return;
		}
		if ( ! $this->readable ) {
			$this->unread[] = array(
				'block' => '',
				'name'  => '',
				'text'  => '',
			);
			return;
		}
		if ( 'json' === $kind ) {
			$this->settings( 0, strlen( $this->source ), '', 0, $names ? $names : null );
		} elseif ( 'plain' === $kind && ! preg_match( self::MARKUP, $this->source ) ) {
			$this->line();
		} else {
			$this->cut();
			$this->pair();
			$this->gather();
		}
		$this->settle();
	}

	/**
	 * The sentences, in the order of the page. Each has: text, kind (text, attribute, setting, plain), tag, block, name and marks.
	 *
	 * @return \stdClass[]
	 */
	public function units() {
		return $this->units;
	}

	/**
	 * Texts of blocks we found and can't translate: block, name and text of each.
	 *
	 * @return array[]
	 */
	public function unread() {
		return $this->unread;
	}

	/**
	 * What the page is made of, without its texts. Two pages with the same outline have the same layout.
	 *
	 * @return string
	 */
	public function outline() {
		$outline = '';
		foreach ( $this->pieces as $piece ) {
			if ( 'wall' === $piece['type'] ) {
				$outline .= $piece['name'] . ' ';
			}
		}
		return $outline;
	}

	/**
	 * Writes the page again, with some sentences translated.
	 *
	 * @param array $texts Translations by position. A sentence without one stays as it is.
	 * @return string
	 */
	public function build( array $texts ) {
		foreach ( $this->units as $number => $unit ) {
			$unit->to = isset( $texts[ $number ] ) && is_string( $texts[ $number ] ) && $texts[ $number ] !== $unit->text ? $texts[ $number ] : null;
		}
		return $this->render( 0, strlen( $this->source ) );
	}

	/**
	 * Takes the whole source as one sentence, without the spaces around it.
	 */
	private function line() {
		$text = trim( $this->source );
		if ( ! self::wordy( $text ) ) {
			return;
		}
		$from = strlen( $this->source ) - strlen( ltrim( $this->source ) );
		$this->place(
			array(
				'kind'  => 'plain',
				'from'  => $from,
				'to'    => $from + strlen( $text ),
				'own'   => 0,
				'break' => false !== strpos( $text, "\r\n" ) ? "\r\n" : "\n",
			),
			self::tidy( self::escape( str_replace( array( "\r\n", "\r" ), "\n", $text ) ) ),
			array(
				'tag'   => '',
				'block' => '',
				'name'  => '',
			)
		);
	}

	/**
	 * Cuts the source at tags, comments and shortcodes.
	 */
	private function cut() {
		$s      = $this->source;
		$length = strlen( $s );
		$at     = 0;
		$text   = 0;
		while ( $at < $length ) {
			$at = strpos( $s, '<', $at );
			if ( false === $at ) {
				break;
			}
			$found = null;
			if ( '<!--' === substr( $s, $at, 4 ) ) {
				// The same way WordPress recognizes a block.
				if ( preg_match( '~<!--\s+(?P<end>/)?wp:(?P<space>[a-z][a-z0-9_-]*/)?(?P<name>[a-z][a-z0-9_-]*)\s+(?P<json>\{(?:(?:[^}]+|\}+(?=\})|(?!\}\s+/?-->).)*+)?\}\s+)?(?P<void>/)?-->~sA', $s, $match, PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL, $at ) ) {
					$name = ( null !== $match['space'][0] ? $match['space'][0] : 'core/' ) . $match['name'][0];
					$end  = $at + strlen( $match[0][0] );
					$open = null === $match['end'][0];
					if ( $open && null === $match['void'][0] && in_array( $name, self::CODE, true ) ) {
						$short = 0 === strpos( $name, 'core/' ) ? substr( $name, 5 ) : $name;
						$close = preg_match( '~<!--\s+/wp:(?:core/)?' . preg_quote( $short, '~' ) . '\s+-->~', $s, $last, PREG_OFFSET_CAPTURE, $end ) ? $last[0][1] + strlen( $last[0][0] ) : $length;
						$found = array( 'wall', 'wp:' . $name . md5( substr( $s, $at, $close - $at ) ), $close );
					} else {
						$found          = array( 'wall', ( $open ? '' : '/' ) . 'wp:' . $name, $end );
						$found['block'] = array( $name, $open, null !== $match['void'][0] );
						if ( null !== $match['json'][0] ) {
							$found['json'] = array( $match['json'][1], strlen( rtrim( $match['json'][0] ) ) );
						}
					}
				} else {
					$end   = strpos( $s, '-->', $at + 4 );
					$end   = false === $end ? $length : $end + 3;
					$found = array( 'wall', '!' . md5( substr( $s, $at, $end - $at ) ), $end );
				}
			} elseif ( preg_match( '~<[!?][^>]*>~A', $s, $match, 0, $at ) ) {
				$found = array( 'wall', '!', $at + strlen( $match[0] ) );
			} elseif ( preg_match( '~<(/?)([a-zA-Z][^\s/>]*)((?:[\s/]+|=?[^\s/>=]+(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>"\'][^\s>]*)?)?|=)*+)>~A', $s, $match, 0, $at ) ) {
				$name  = strtolower( $match[2] );
				$end   = $at + strlen( $match[0] );
				$found = '' !== $match[1] ? $this->closing( $name, $end ) : $this->opening( $name, $match[3], $end );
			}
			if ( ! $found ) {
				++$at; // Not a tag: a "<" somebody typed.
				continue;
			}
			$this->text( $text, $at );
			$piece = array(
				'type' => $found[0],
				'name' => $found[1],
				'from' => $at,
				'to'   => $found[2],
			);
			if ( isset( $found['block'] ) ) {
				$piece['block'] = $found['block'];
			}
			if ( isset( $found['json'] ) ) {
				$piece['json'] = $found['json'];
			}
			if ( ! empty( $found['attributes'] ) ) {
				$piece['attributes'] = array( $at + 1 + strlen( $match[2] ), $match[3] );
			}
			$this->pieces[] = $piece;
			$at             = $found[2];
			$text           = $at;
		}
		$this->text( $text, $length );
	}

	/**
	 * What a closing tag is.
	 *
	 * @param string $name Name.
	 * @param int    $end  Where it ends.
	 * @return array
	 */
	private function closing( $name, $end ) {
		return array( in_array( $name, self::INLINE, true ) ? 'close' : 'wall', '/' . $name, $end );
	}

	/**
	 * What an opening tag is, with all its content when that is not text.
	 *
	 * @param string $name       Name.
	 * @param string $attributes Attributes, as written.
	 * @param int    $end        Where it ends.
	 * @return array
	 */
	private function opening( $name, $attributes, $end ) {
		$still  = preg_match( '~\bdata-openplug-own\b|\btranslate\s*=\s*["\']?no\b|\bclass\s*=\s*(?:"[^"]*\bnotranslate\b|\'[^\']*\bnotranslate\b)~i', $attributes );
		$void   = in_array( $name, self::VOID, true );
		$inline = in_array( $name, self::INLINE, true ) || in_array( $name, array( 'br', 'img', 'wbr', 'svg', 'math', 'style', 'script' ), true );
		if ( ! $void && ( $still || in_array( $name, self::CLOSED, true ) ) ) {
			return array( $inline ? 'void' : 'wall', $name, $this->after( $name, $end, (bool) $still ) );
		}
		return array( $void && $inline ? 'void' : ( $inline ? 'open' : 'wall' ), $name, $end, 'attributes' => ! $still );
	}

	/**
	 * Where an element whose content is left alone ends.
	 *
	 * @param string $name   Name.
	 * @param int    $at     Where its opening tag ends.
	 * @param bool   $nested Whether the same element can be inside it.
	 * @return int
	 */
	private function after( $name, $at, $nested ) {
		$deep = 1;
		while ( preg_match( '~<(/?)' . preg_quote( $name, '~' ) . '(?=[\s/>])[^>]*>~i', $this->source, $match, PREG_OFFSET_CAPTURE, $at ) ) {
			$at    = $match[0][1] + strlen( $match[0][0] );
			$deep += '' === $match[1][0] ? ( $nested || 'svg' === $name ? 1 : 0 ) : -1;
			if ( $deep < 1 ) {
				return $at;
			}
		}
		return strlen( $this->source );
	}

	/**
	 * Adds a text, cut at its shortcodes and, in the classic editor, at the empty lines.
	 *
	 * @param int $from Start.
	 * @param int $to   End.
	 */
	private function text( $from, $to ) {
		if ( $to <= $from ) {
			return;
		}
		$add = function ( $start, $end ) {
			if ( $end > $start ) {
				$this->pieces[] = array(
					'type' => 'text',
					'name' => '',
					'from' => $start,
					'to'   => $end,
				);
			}
		};
		$text  = substr( $this->source, $from, $to - $from );
		$cuts  = array();
		$value = '(?:"[^"]*"|\'[^\']*\'|[^\s\]"\']+)';
		if ( false !== strpos( $text, '[' ) && preg_match_all( '~\[(/?)([a-zA-Z][\w-]*)((?:\s+[\w-]+\s*=\s*' . $value . '|\s+' . $value . ')*+)\s*(/?)\]~', $text, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			foreach ( $all as $match ) {
				$name  = $match[2][0];
				$pairs = '' === $match[1][0] && false !== strpos( $this->source, '[/' . $name . ']', $from + $match[0][1] );
				if ( '' === $match[1][0] && '' === $match[4][0] && ! $pairs && false === strpos( $match[3][0], '=' ) ) {
					continue; // Words between brackets.
				}
				$cuts[] = array( $match[0][1], strlen( $match[0][0] ), '' !== $match[1][0] ? 'close' : ( $pairs ? 'open' : 'void' ), ( '' !== $match[1][0] ? '/[' : '[' ) . $name, $match[3] );
			}
		}
		if ( $this->classic && preg_match_all( '~\R[ \t]*+\R\s*~', $text, $all, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $all[0] as $match ) {
				$cuts[] = array( $match[1], strlen( $match[0] ), 'wall', '|' );
			}
			usort(
				$cuts,
				static function ( $a, $b ) {
					return $a[0] <=> $b[0];
				}
			);
		}
		$done = 0;
		foreach ( $cuts as $cut ) {
			if ( $cut[0] < $done ) {
				continue; // An empty line inside a shortcode.
			}
			$add( $from + $done, $from + $cut[0] );
			$done           = $cut[0] + $cut[1];
			$piece          = array(
				'type' => $cut[2],
				'name' => $cut[3],
				'from' => $from + $cut[0],
				'to'   => $from + $done,
			);
			if ( isset( $cut[4] ) ) {
				$piece['shortcode'] = array( $from + $cut[4][1], $cut[4][0] );
			}
			$this->pieces[] = $piece;
		}
		$add( $from + $done, $to );
	}

	/**
	 * Finds the end of each tag. One that starts in a sentence and ends in another is a wall between the two.
	 */
	private function pair() {
		do {
			$again = false;
			$open  = array();
			foreach ( $this->pieces as $number => $piece ) {
				if ( 'open' === $piece['type'] ) {
					$open[] = $number;
				} elseif ( 'close' === $piece['type'] ) {
					$last = array_pop( $open );
					if ( null !== $last && '/' . $this->pieces[ $last ]['name'] === $piece['name'] ) {
						$this->pieces[ $last ]['pair']   = $number;
						$this->pieces[ $number ]['pair'] = $last;
						continue;
					}
					$this->pieces[ $number ]['type'] = 'wall';
					$open[]                          = $last;
				}
				if ( 'wall' === $this->pieces[ $number ]['type'] && $open ) {
					foreach ( array_filter( $open, 'is_int' ) as $unfinished ) {
						$this->pieces[ $unfinished ]['type'] = 'wall';
						$again                               = true;
					}
					$open = array();
				}
			}
			foreach ( array_filter( $open, 'is_int' ) as $unfinished ) {
				$this->pieces[ $unfinished ]['type'] = 'wall';
				$again                               = true;
			}
		} while ( $again );
	}

	/**
	 * Goes through the pieces and collects the sentences, the attributes and the settings.
	 */
	private function gather() {
		$run   = null;
		$tag   = '';
		$block = array( '' );
		$own   = array( 0 ); // Which block a place belongs to.
		$last  = 0;
		$pre   = 0;
		$count = count( $this->pieces );
		for ( $number = 0; $number <= $count; $number++ ) {
			$piece = $number < $count ? $this->pieces[ $number ] : array(
				'type' => 'wall',
				'name' => '',
			);
			if ( 'wall' !== $piece['type'] ) {
				$run = null === $run ? $number : $run;
				$this->attributes( $piece, end( $block ), end( $own ) );
				continue;
			}
			if ( null !== $run ) {
				$this->sentence( $run, $number - 1, $tag, end( $block ), end( $own ), $pre > 0 );
				$run = null;
			}
			if ( isset( $piece['block'] ) ) {
				list( $name, $opens, $void ) = $piece['block'];
				if ( ! $opens ) {
					if ( count( $block ) > 1 ) {
						array_pop( $block );
						array_pop( $own );
					}
					continue;
				}
				$block[] = $name;
				$own[]   = ++$last;
				if ( isset( $piece['json'] ) ) {
					$this->settings( $piece['json'][0], $piece['json'][1], $name, $last );
				}
				if ( $void ) {
					array_pop( $block );
					array_pop( $own );
				}
				continue;
			}
			$this->attributes( $piece, end( $block ), end( $own ) );
			if ( preg_match( '/^[a-z]/', $piece['name'] ) ) {
				$tag  = $piece['name'];
				$pre += 'pre' === $tag ? 1 : 0;
			} elseif ( '/pre' === $piece['name'] ) {
				$pre = max( 0, $pre - 1 );
			}
		}
	}

	/**
	 * Adds one sentence, without what surrounds the text.
	 *
	 * @param int    $i     First piece.
	 * @param int    $j     Last piece.
	 * @param string $tag   Element that holds it.
	 * @param string $block Block that holds it.
	 * @param int    $own   Number of the block.
	 * @param bool   $pre   Whether spaces count.
	 */
	private function sentence( $i, $j, $tag, $block, $own, $pre ) {
		$space = '(?:\s|&nbsp;|&\#160;|\x{00A0})+';
		$from  = 0;
		$to    = 0;
		// From both sides: spaces, pictures, line breaks, tags around everything.
		while ( $i <= $j ) {
			$first = $this->pieces[ $i ];
			$final = $this->pieces[ $j ];
			if ( 'text' === $first['type'] ) {
				$text = $this->slice( $first );
				$skip = preg_match( '~^' . $space . '~u', $text, $match ) ? strlen( $match[0] ) : 0;
				if ( strlen( $text ) === $skip ) {
					++$i;
					continue;
				}
				$from = $first['from'] + $skip;
			} elseif ( 'void' === $first['type'] && $this->loose( $i, $i + 1, $j ) ) {
				++$i;
				continue;
			} elseif ( 'open' === $first['type'] ) {
				if ( $first['pair'] === $j ) {
					++$i;
					--$j;
					continue;
				}
				if ( $this->hollow( $i, $first['pair'] ) ) {
					$i = $first['pair'] + 1;
					continue;
				}
				$from = $first['from'];
			} else {
				$from = $first['from'];
			}
			if ( 'text' === $final['type'] ) {
				$text = $this->slice( $final );
				$skip = preg_match( '~' . $space . '$~u', $text, $match ) ? strlen( $match[0] ) : 0;
				if ( strlen( $text ) === $skip ) {
					--$j;
					continue;
				}
				$to = $final['to'] - $skip;
			} elseif ( 'void' === $final['type'] && $this->loose( $j, $j - 1, $i ) ) {
				--$j;
				continue;
			} elseif ( 'close' === $final['type'] ) {
				if ( $this->hollow( $final['pair'], $j ) ) {
					$j = $final['pair'] - 1;
					continue;
				}
				$to = $final['to'];
			} else {
				$to = $final['to'];
			}
			break;
		}
		if ( $i > $j || $to <= $from ) {
			return;
		}

		$text  = '';
		$words = '';
		$marks = array();
		$names = array();
		$break = '';
		for ( $number = $i; $number <= $j; $number++ ) {
			$piece = $this->pieces[ $number ];
			if ( 'text' === $piece['type'] ) {
				$start  = max( $from, $piece['from'] );
				$part   = self::plain( substr( $this->source, $start, min( $to, $piece['to'] ) - $start ) );
				$part   = $pre || $this->classic ? str_replace( array( "\r\n", "\r" ), "\n", $part ) : preg_replace( '~[ \t\r\n]+~', ' ', $part );
				$words .= $part;
				$text  .= self::escape( $part );
			} elseif ( 'close' === $piece['type'] ) {
				$text .= '</' . $names[ $piece['pair'] ] . '>';
			} elseif ( 'br' === $piece['name'] && ! $this->classic && ! $pre ) {
				$break = $break ? $break : $this->slice( $piece );
				$text .= "\n";
				$words .= ' ';
			} else {
				$n                = count( $marks ) + 1;
				$names[ $number ] = $n;
				$marks[ $n ]      = array(
					'name' => ltrim( $piece['name'], '[' ),
					'pair' => 'open' === $piece['type'],
					'raw'  => $this->slice( $piece ),
					'at'   => $number,
				);
				$text            .= 'open' === $piece['type'] ? '<' . $n . '>' : '<' . $n . '/>';
			}
		}
		$words = trim( $words );
		if ( ! self::wordy( $words ) || preg_match( '~^\[[a-z][a-z0-9_-]*\]$~', $words ) ) {
			return;
		}
		$this->place(
			array(
				'kind'  => 'text',
				'from'  => $from,
				'to'    => $to,
				'marks' => $marks,
				'break' => $pre ? "\n" : ( $this->classic ? ( false !== strpos( $this->source, "\r\n" ) ? "\r\n" : "\n" ) : ( $break ? $break : '<br>' ) ),
				'own'   => $own,
			),
			self::tidy( $text, $pre ),
			array(
				'tag'   => $tag,
				'block' => $block,
				'name'  => '',
			)
		);
	}

	/**
	 * Whether a picture or a shortcode at the border of a sentence is not part of it.
	 *
	 * @param int $number Its number.
	 * @param int $next   Piece on the side of the text.
	 * @param int $limit  Last piece on that side.
	 * @return bool
	 */
	private function loose( $number, $next, $limit ) {
		if ( '[' !== $this->pieces[ $number ]['name'][0] ) {
			return true;
		}
		if ( ( $next > $number ) === ( $next > $limit ) ) {
			return true; // Alone.
		}
		$text = $this->slice( $this->pieces[ $next ] );
		return 'text' !== $this->pieces[ $next ]['type'] || preg_match( $next > $number ? '~^[ \t]*[\r\n]~' : '~[\r\n][ \t]*$~', $text );
	}

	/**
	 * Whether between two tags there is no text.
	 *
	 * @param int $i First.
	 * @param int $j Last.
	 * @return bool
	 */
	private function hollow( $i, $j ) {
		for ( ++$i; $i < $j; $i++ ) {
			if ( 'text' === $this->pieces[ $i ]['type'] && '' !== trim( self::plain( $this->slice( $this->pieces[ $i ] ) ), " \t\r\n\xC2\xA0" ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Adds the attributes of a tag or of a shortcode that people read.
	 *
	 * @param array  $piece Piece.
	 * @param string $block Block that holds it.
	 * @param int    $own   Number of the block.
	 */
	private function attributes( array $piece, $block, $own ) {
		$code = isset( $piece['shortcode'] );
		if ( ! $code && ! isset( $piece['attributes'] ) ) {
			return;
		}
		list( $start, $written ) = $code ? $piece['shortcode'] : $piece['attributes'];
		if ( false === strpos( $written, '=' ) || false !== strpos( $written, '<!--' ) ) {
			return; // With the sign of a block inside, a quote was never closed: better to change nothing.
		}
		preg_match_all( '~([^\s/>=][^\s/>=]*)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>"\'][^\s>]*)~', $written, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
		foreach ( $all as $match ) {
			$name  = strtolower( $match[1][0] );
			$value = $match[2][0];
			$quote = '"' === $value[0] || "'" === $value[0] ? $value[0] : '';
			$plain = self::plain( $quote ? substr( $value, 1, -1 ) : $value );
			$known = $code ? preg_match( self::TEXTS, $name ) && self::sentence_like( $plain ) : in_array( $name, self::ATTRIBUTES, true );
			if ( $code ) {
				$told  = told_about( $piece['name'] . ']', array( $name ) );
				$known = null === $told[0] ? $known : $told[0];
			}
			$known = $known || ( 'value' === $name && 'input' === $piece['name'] && preg_match( '~\btype\s*=\s*["\']?(?:submit|button|reset)\b~i', $written ) );
			$known = $known || ( 'label' === $name && in_array( $piece['name'], array( 'track', 'option', 'optgroup' ), true ) );
			if ( ! $known ) {
				if ( $code && false !== $told[0] && self::sentence_like( $plain ) && strpos( trim( $plain ), ' ' ) ) {
					$this->unread[] = array(
						'block' => $piece['name'] . ']',
						'name'  => $match[1][0],
						'text'  => $plain,
					);
				}
				continue;
			}
			$plain = trim( preg_replace( '~\s+~', ' ', $plain ) );
			if ( ! self::wordy( $plain ) || preg_match( '~^(?:[\w-]+\.(?:jpe?g|png|gif|webp|avif|svg)|(?:img|dsc[a-z]*)[_-]?\d+)$~i', $plain ) ) {
				continue;
			}
			$this->place(
				array(
					'kind'  => 'attribute',
					'from'  => $start + $match[2][1],
					'to'    => $start + $match[2][1] + strlen( $value ),
					'quote' => $quote ? $quote : '"',
					'code'  => $code,
					'own'   => $own,
				),
				self::escape( $plain ),
				array(
					'tag'   => $piece['name'],
					'block' => $block,
					'name'  => $name,
				)
			);
		}
	}

	/**
	 * Adds the settings of a block that are texts.
	 *
	 * @param int        $from   Where they start.
	 * @param int        $length How long they are.
	 * @param string     $block  Block. Empty: these are not the settings of a block.
	 * @param int        $own    Number of the block.
	 * @param array|null $names  Without a block, paths of the texts, or null to recognize them by name.
	 */
	private function settings( $from, $length, $block, $own, $names = null ) {
		$json = substr( $this->source, $from, $length );
		$all  = json_decode( $json, true );
		if ( ! is_array( $all ) ) {
			return; // WordPress does not read them either.
		}
		$core = 0 === strpos( $block, 'core/' );

		/**
		 * Filters the settings of a block that are texts.
		 *
		 * @param string[]|null $names Paths such as "title" or "items.*.label". Null lets us recognize them by name.
		 * @param string        $block Name of the block, such as core/search.
		 */
		$names = '' === $block ? $names : apply_filters( 'openplug_translations_block_texts', $core ? ( isset( self::SETTINGS[ $block ] ) ? self::SETTINGS[ $block ] : array() ) : null, $block );
		foreach ( self::strings( $json ) as $string ) {
			list( $path, $start, $end, $value ) = $string;
			$whole                              = implode( '.', $path );
			if ( '' !== $block && in_array( $path[0], array( 'metadata', 'style', 'className', 'anchor', 'lock', 'layout' ), true ) ) {
				continue;
			}
			$text = trim( self::plain( preg_replace( '~<[^>]*>~', ' ', $value ) ) );
			// A block made with ACF: next to each value there is the field it belongs to.
			$name  = 'data' === $path[0] && isset( $path[1] ) ? '_' . $path[1] : '';
			$field = '' !== $name && isset( $all['data'][ $name ] ) ? acf_field_of( $all['data'][ $name ] ) : array();
			$told  = '' === $block || $core ? array( null, '' ) : told_about( $block, $path );
			if ( false === $told[0] ) {
				continue; // Somebody said that it is not a text.
			}
			if ( $field && 'you' !== $told[1] ) {
				$known = ( 2 === count( $path ) ? in_array( $field['type'], array( 'text', 'textarea', 'wysiwyg' ), true ) : 'link' === $field['type'] && 'title' === end( $path ) ) && is_field_text( $text, $path[1], $field );
				if ( ! $known ) {
					continue; // A choice, a picture, a date, or a text that is the same in every language.
				}
			} elseif ( true === $told[0] ) {
				$known = self::wordy( $text );
			} elseif ( 'ariaLabel' === $whole ) {
				$known = self::wordy( $text );
			} elseif ( is_array( $names ) ) {
				$known = self::wordy( $text ) && self::among( $path, $names );
			} else {
				$known = preg_match( self::TEXTS, (string) end( $path ) ) && self::sentence_like( $text );
			}
			if ( ! $known ) {
				if ( ! $core && '' !== $block && self::sentence_like( $text ) && preg_match( '~\pL{2,}\s+\pL{2,}~u', $text ) && ! preg_match( '~[{};]|:\s*[\w\#]|,\s*(?:sans-)?serif|^(?:https?:|/|\#)~', $text ) ) {
					$this->unread[] = array(
						'block' => $block,
						'name'  => $whole,
						'text'  => $text,
					);
				}
				continue;
			}
			$about = array(
				'tag'   => '',
				'block' => $block,
				'name'  => $whole,
			);
			$place = array(
				'kind' => 'setting',
				'from' => $from + $start,
				'to'   => $from + $end,
				'own'  => $own,
			);
			// ACF keeps rich texts without <p>: an empty line is a new paragraph.
			$rich = $field && in_array( $field['type'], array( 'wysiwyg', 'textarea' ), true ) && ( 'wysiwyg' === $field['type'] || preg_match( '~\R\s*\R~', $value ) );
			if ( preg_match( self::MARKUP, $value ) || ( $rich && preg_match( '~\R\s*\R~', $value ) ) ) {
				$inside = new self( $value, $rich ? 'page' : 'html' );
				if ( $inside->units ) {
					foreach ( $inside->units as $unit ) {
						$unit->kind    = 'setting';
						$unit->block   = $block;
						$unit->name    = $whole;
						$this->units[] = $unit;
					}
					$place['inside']  = $inside;
					$this->places[]   = $place;
				}
				continue;
			}
			$this->place( $place, self::escape( trim( preg_replace( '~[ \t]+~', ' ', str_replace( array( "\r\n", "\r" ), "\n", $value ) ) ) ), $about );
		}
	}

	/**
	 * Adds a sentence and where it is.
	 *
	 * @param array  $place Where, and how it is written there.
	 * @param string $text  Sentence.
	 * @param array  $about tag, block and name.
	 */
	private function place( array $place, $text, array $about ) {
		$place['unit']  = (object) array(
			'text'  => $text,
			'to'    => null,
			'kind'  => $place['kind'],
			'tag'   => $about['tag'],
			'block' => $about['block'],
			'name'  => $about['name'],
			'marks' => isset( $place['marks'] ) ? array_map(
				static function ( $mark ) {
					return array(
						'name' => $mark['name'],
						'pair' => $mark['pair'],
						'raw'  => $mark['raw'],
					);
				},
				$place['marks']
			) : array(),
		);
		$this->places[] = $place;
		$this->units[]  = $place['unit'];
	}

	/**
	 * Puts the places in order. A block that writes the same text in its settings and in its HTML must have the
	 * same translation in both, or the editor of WordPress says that it is broken.
	 */
	private function settle() {
		$seen = array();
		foreach ( $this->places as $place ) {
			if ( 'setting' !== $place['kind'] && $place['own'] ) {
				$seen[ $place['own'] ][ $place['unit']->text ] = $place['unit'];
			}
		}
		$gone = array();
		foreach ( $this->places as $number => $place ) {
			if ( 'setting' !== $place['kind'] ) {
				continue;
			}
			if ( isset( $place['inside'] ) ) {
				foreach ( $place['inside']->places as $deep => $inner ) {
					if ( isset( $inner['unit'], $seen[ $place['own'] ][ $inner['unit']->text ] ) ) {
						$gone[]                                    = $inner['unit'];
						$place['inside']->places[ $deep ]['unit'] = $seen[ $place['own'] ][ $inner['unit']->text ];
					}
				}
			} elseif ( isset( $seen[ $place['own'] ][ $place['unit']->text ] ) ) {
				$gone[]                          = $place['unit'];
				$this->places[ $number ]['unit'] = $seen[ $place['own'] ][ $place['unit']->text ];
			}
		}
		if ( $gone ) {
			$this->units = array_values(
				array_filter(
					$this->units,
					static function ( $unit ) use ( $gone ) {
						return ! in_array( $unit, $gone, true );
					}
				)
			);
		}
		$order = array();
		foreach ( $this->places as $place ) {
			foreach ( isset( $place['inside'] ) ? $place['inside']->places : array( $place ) as $n => $one ) {
				$id = spl_object_id( $one['unit'] );
				if ( 'setting' !== $place['kind'] || ! isset( $order[ $id ] ) ) {
					$order[ $id ] = array( $place['from'], $n );
				}
			}
		}
		usort(
			$this->units,
			static function ( $a, $b ) use ( $order ) {
				return $order[ spl_object_id( $a ) ] <=> $order[ spl_object_id( $b ) ];
			}
		);
		usort(
			$this->places,
			static function ( $a, $b ) {
				return array( $a['from'], -$a['to'] ) <=> array( $b['from'], -$b['to'] );
			}
		);
	}

	/**
	 * Writes a part of the source, with what is translated in it.
	 *
	 * @param int $from  Start.
	 * @param int $to    End.
	 * @param int $place First place to look at.
	 * @return string
	 */
	private function render( $from, $to, $place = 0 ) {
		$out   = '';
		$count = count( $this->places );
		for ( ; $place < $count; $place++ ) {
			$here = $this->places[ $place ];
			if ( $here['from'] < $from ) {
				continue; // Already written, inside another.
			}
			if ( $here['from'] >= $to ) {
				break;
			}
			$new = null;
			if ( isset( $here['inside'] ) ) {
				$old = $here['inside']->source;
				$new = $here['inside']->render( 0, strlen( $old ) );
				$new = $new === $old ? null : self::json( $new );
			} elseif ( null !== $here['unit']->to ) {
				$new = $this->write( $here, $here['unit']->to, $place );
			}
			if ( null === $new ) {
				continue; // As it is. What is inside it may change.
			}
			$out .= substr( $this->source, $from, $here['from'] - $from ) . $new;
			$from = $here['to'];
		}
		return $out . substr( $this->source, $from, $to - $from );
	}

	/**
	 * Writes a translation the way its place wants it.
	 *
	 * @param array  $here  Place.
	 * @param string $text  Translation.
	 * @param int    $place Its number.
	 * @return string
	 */
	private function write( array $here, $text, $place ) {
		if ( 'setting' === $here['kind'] ) {
			// Many blocks print these as they are: no tag can come from here.
			return self::json( str_replace( '&amp;', '&', $text ) );
		}
		if ( 'plain' === $here['kind'] ) {
			// Printed by a theme as it is: no tag can come from here either.
			return str_replace( array( "\n", '&amp;' ), array( $here['break'], '&' ), $text );
		}
		if ( 'attribute' === $here['kind'] ) {
			$text = str_replace( array( "\n", $here['quote'] ), array( ' ', '"' === $here['quote'] ? '&quot;' : '&#039;' ), $text );
			$text = $here['code'] ? str_replace( array( '[', ']' ), array( '&#091;', '&#093;' ), $text ) : $text;
			return $here['quote'] . $text . $here['quote'];
		}
		$out = '';
		foreach ( preg_split( '~(</?\d+/?>)~', $text, -1, PREG_SPLIT_DELIM_CAPTURE ) as $part ) {
			if ( preg_match( '~^<(/?)(\d+)/?>$~', $part, $match ) ) {
				if ( isset( $here['marks'][ (int) $match[2] ] ) ) {
					$mark = $here['marks'][ (int) $match[2] ];
					$tag  = $this->pieces[ '' === $match[1] ? $mark['at'] : $this->pieces[ $mark['at'] ]['pair'] ];
					$out .= $this->render( $tag['from'], $tag['to'], $place + 1 );
				}
				continue;
			}
			$out .= str_replace( array( "\n", "\xC2\xA0" ), array( $here['break'], '&nbsp;' ), $part );
		}
		return $out;
	}

	/**
	 * The source of a piece.
	 *
	 * @param array $piece Piece.
	 * @return string
	 */
	private function slice( array $piece ) {
		return (string) substr( $this->source, $piece['from'], $piece['to'] - $piece['from'] );
	}

	/**
	 * HTML as plain text.
	 *
	 * @param string $html HTML without tags.
	 * @return string
	 */
	private static function plain( $html ) {
		return false === strpos( $html, '&' ) ? $html : html_entity_decode( $html, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * Plain text as HTML, in the one way we write it.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function escape( $text ) {
		return str_replace( array( '&', '<', '>' ), array( '&amp;', '&lt;', '&gt;' ), $text );
	}

	/**
	 * Takes away the spaces that mean nothing.
	 *
	 * @param string $text Sentence.
	 * @param bool   $pre  Whether spaces count.
	 * @return string
	 */
	public static function tidy( $text, $pre = false ) {
		return $pre ? $text : trim( preg_replace( array( '~[ \t]*\n[ \t]*~', '~[ \t]{2,}~' ), array( "\n", ' ' ), $text ) );
	}

	/**
	 * Whether there is something to translate: numbers, addresses and signs are the same in every language.
	 *
	 * @param string $text Plain text.
	 * @return bool
	 */
	public static function wordy( $text ) {
		return (bool) preg_match( '~\pL~u', $text ) && ! preg_match( '~^(?:[^\s@]+@[^\s@]+\.[^\s@]+|(?:https?://|www\.)\S+)$~i', $text );
	}

	/**
	 * Whether a value looks like a text for people, and not like a choice such as "center" or "h2".
	 *
	 * @param string $text Plain text.
	 * @return bool
	 */
	public static function sentence_like( $text ) {
		$text = trim( $text );
		return self::wordy( $text ) && ! preg_match( '~^(?:[a-z][a-z0-9]*(?:[-_:./][\w%.-]*)*|[a-z]+(?:[A-Z][a-z0-9]*)+|\#[0-9a-fA-F]{3,8}|[\d.]+[a-z%]+|(?:var|rgba?|hsla?|calc|linear-gradient)\(.*)$~', $text ) && null === json_decode( $text );
	}

	/**
	 * Whether a path is one of some names, where a star is any name.
	 *
	 * @param array    $path  Path.
	 * @param string[] $names Names.
	 * @return bool
	 */
	private static function among( array $path, array $names ) {
		foreach ( $names as $name ) {
			$parts = explode( '.', $name );
			if ( count( $parts ) !== count( $path ) ) {
				continue;
			}
			$same = true;
			foreach ( $parts as $n => $part ) {
				$same = $same && ( '*' === $part || (string) $path[ $n ] === $part );
			}
			if ( $same ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * A text inside JSON, as the editor of WordPress writes it.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function json( $text ) {
		$json = json_encode( $text, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Always valid UTF-8, and exactly this form.
		return '"' . strtr(
			substr( $json, 1, -1 ),
			array(
				'\\\\' => '\\u005c',
				'--'   => '\\u002d\\u002d',
				'<'    => '\\u003c',
				'>'    => '\\u003e',
				'&'    => '\\u0026',
				'\\"'  => '\\u0022',
			)
		) . '"';
	}

	/**
	 * Every text in some JSON, with where it is written.
	 *
	 * @param string $json Valid JSON.
	 * @return array[] Path, start, end, value.
	 */
	private static function strings( $json ) {
		$found = array();
		$stack = array(); // For each open list or object: its last key, and whether it is a list.
		$key   = true;    // Whether the next text is a name.
		preg_match_all( '~"(?:[^"\\\\]|\\\\.)*+"|[{}\[\],:]~s', $json, $all, PREG_OFFSET_CAPTURE );
		foreach ( $all[0] as $match ) {
			list( $part, $at ) = $match;
			$top               = count( $stack ) - 1;
			switch ( $part ) {
				case '{':
				case '[':
					$stack[] = array( '[' === $part ? 0 : '', '[' === $part );
					$key     = '{' === $part;
					break;
				case '}':
				case ']':
					array_pop( $stack );
					break;
				case ',':
					$key = ! $stack[ $top ][1];
					if ( $stack[ $top ][1] ) {
						++$stack[ $top ][0];
					}
					break;
				case ':':
					$key = false;
					break;
				default:
					if ( $key ) {
						$stack[ $top ][0] = json_decode( $part );
					} else {
						$found[] = array( array_column( $stack, 0 ), $at, $at + strlen( $part ), (string) json_decode( $part ) );
					}
			}
		}
		return $found;
	}
}
