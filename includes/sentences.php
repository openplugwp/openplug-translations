<?php
/**
 * The sentences of a page: their fingerprints, what changed since they were translated, and how they are typed.
 *
 * What we keep of each sentence is a small array:
 *   f  fingerprint of the original
 *   o  original
 *   t  translation, or null when there is none yet
 *   w  the original it was translated from, when it has changed since: the sentence is to look at again
 *   a  where it comes from: title, excerpt, content, footnotes, or field: and the name of a custom field
 *   m  1 when a service translated it, and nobody has read it yet
 *   q  proposal of a service for a sentence whose original changed, next to the translation there is
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * Title, summary, content, footnotes and custom fields of one post, read together.
 */
final class Page {

	/**
	 * A reader for each.
	 *
	 * @var Reader[]
	 */
	private $parts;

	/**
	 * Custom fields, as field_texts() gives them.
	 *
	 * @var array[]
	 */
	private $fields;

	/**
	 * Every sentence, with "part" and "key" added.
	 *
	 * @var \stdClass[]
	 */
	private $units = array();

	/**
	 * Reads.
	 *
	 * @param string $title     Title.
	 * @param string $excerpt   Summary.
	 * @param string $content   Content.
	 * @param string $footnotes Footnotes, as WordPress keeps them.
	 * @param array  $fields    Custom fields, as field_texts() gives them.
	 */
	public function __construct( $title, $excerpt, $content, $footnotes = '', array $fields = array() ) {
		$this->fields = $fields;
		$this->parts  = array(
			'title'     => new Reader( $title, 'html' ),
			'excerpt'   => new Reader( $excerpt ),
			'content'   => new Reader( $content ),
			'footnotes' => new Reader( $footnotes, 'json' ),
		);
		foreach ( $fields as $key => $field ) {
			$this->parts[ 'field:' . $key ] = new Reader( $field['text'], $field['kind'], isset( $field['names'] ) ? $field['names'] : array( '*.content' ) );
		}
		$count = array();
		foreach ( $this->parts as $name => $part ) {
			$field = 0 === strpos( $name, 'field:' ) ? $fields[ substr( $name, 6 ) ] : null;
			foreach ( $part->units() as $unit ) {
				$print         = fingerprint( $unit->text );
				$count[ $print ] = isset( $count[ $print ] ) ? $count[ $print ] + 1 : 1;
				$unit->part    = $name;
				$unit->label   = $field ? $field['label'] : '';
				$unit->quiet   = $field ? $field['quiet'] : ( 'attribute' === $unit->kind && ! in_array( $unit->name, array( 'placeholder', 'value' ), true ) ); // Not in sight on the page.
				$unit->print   = $print;
				$unit->key     = $print . '-' . $count[ $print ];
				$this->units[] = $unit;
			}
		}
	}

	/**
	 * Reads a post.
	 *
	 * @param \WP_Post $post Post.
	 * @return Page
	 */
	public static function of( $post ) {
		$footnotes = false !== strpos( $post->post_content, '<!-- wp:footnotes' ) ? get_post_meta( $post->ID, 'footnotes', true ) : '';
		$page      = new self( $post->post_title, $post->post_excerpt, $post->post_content, is_string( $footnotes ) ? $footnotes : '', field_texts( $post->ID ) );
		$swaps     = read_swaps( $post->ID );
		foreach ( $swaps ? $page->units : array() as $unit ) {
			$unit->swaps = $swaps; // Its links and pictures can be others than those of the original.
		}
		return $page;
	}

	/**
	 * Sentences. The key of each says which one it is, also when others are added around it.
	 *
	 * @return \stdClass[]
	 */
	public function units() {
		return $this->units;
	}

	/**
	 * Texts found and not translatable. See Reader::unread().
	 *
	 * @return array[]
	 */
	public function unread() {
		return $this->parts['content']->unread();
	}

	/**
	 * Layout of the content, without its texts.
	 *
	 * @return string
	 */
	public function outline() {
		return $this->parts['content']->outline();
	}

	/**
	 * Fingerprint of everything, texts and layout.
	 *
	 * @return string
	 */
	public function mark() {
		return md5( implode( "\n", array_map( static function ( $part ) {
			return $part->build( array() );
		}, $this->parts ) ) );
	}

	/**
	 * The page with its sentences translated.
	 *
	 * @param array $sentences Sentences as we keep them, in the same order as units().
	 * @return array|\WP_Error post_title, post_excerpt, post_content, footnotes and fields (name => value). An error if the layout would not be the same.
	 */
	public function build( array $sentences ) {
		$texts = array_fill_keys( array_keys( $this->parts ), array() );
		foreach ( $this->units as $number => $unit ) {
			$texts[ $unit->part ][] = isset( $sentences[ $number ]['t'] ) ? $sentences[ $number ]['t'] : null;
		}
		$content = $this->parts['content']->build( $texts['content'] );
		$again   = new Reader( $content );
		if ( $again->outline() !== $this->outline() ) {
			return new \WP_Error( 'openplug_layout', __( 'The translated page would not have the same layout as the original, so nothing was changed. Look for unusual signs in the last translations, such as empty lines or brackets.', 'openplug-translations' ) );
		}
		$fields = array();
		foreach ( $this->fields as $key => $field ) {
			$name  = 'field:' . $key;
			$text  = $this->parts[ $name ]->build( $texts[ $name ] );
			$value = $text === $field['text'] ? $field['value'] : field_value( $field['value'], $text );
			// Nobody would see that a text for search engines is still in the other language: better none.
			$fields[ $key ] = $field['quiet'] && in_array( null, $texts[ $name ], true ) ? '' : $value;
		}
		return array(
			'post_title'   => $this->parts['title']->build( $texts['title'] ),
			'post_excerpt' => $this->parts['excerpt']->build( $texts['excerpt'] ),
			'post_content' => $content,
			'footnotes'    => $this->parts['footnotes']->build( $texts['footnotes'] ),
			'fields'       => $fields,
		);
	}
}

/**
 * Puts the translations we have next to the sentences the page has now.
 *
 * First the ones that did not change, wherever they moved. Then, between two of those, the ones that look alike:
 * they changed, and keep their old translation until somebody looks at them. The rest is new.
 *
 * @param array       $old   Sentences as we kept them.
 * @param \stdClass[] $units Sentences of the page now.
 * @param array       $left  Translations with no place on the page any more, by fingerprint.
 * @return array{0:array,1:array} Sentences now, and translations left without a place.
 */
function match_sentences( array $old, array $units, array $left = array() ) {
	$now  = array();
	$from = array(); // New position => old one.
	$wait = array();
	foreach ( $old as $number => $sentence ) {
		$wait[ $sentence['f'] ][] = $number;
	}
	$ask = array();
	foreach ( $units as $number => $unit ) {
		$now[ $number ] = array(
			'f' => $unit->print,
			'o' => $unit->text,
			't' => null,
			'a' => $unit->part,
		);
		if ( isset( $wait[ $unit->print ] ) ) {
			$ask[ $unit->print ][] = $number;
		}
	}
	foreach ( $ask as $print => $numbers ) {
		foreach ( same_words( $old, $wait[ $print ], $units, $numbers ) as $number => $same ) {
			$from[ $number ] = $same[0];
			$now[ $number ]  = array( 'o' => $units[ $number ]->text, 'a' => $units[ $number ]->part ) + $old[ $same[0] ];
			if ( ! $same[1] && null !== $now[ $number ]['t'] ) {
				$now[ $number ] += array( 'w' => $units[ $number ]->text ); // Which of the two it was is a guess: somebody looks at it.
			}
		}
	}
	ksort( $from );
	$free = array_diff_key( $old, array_flip( $from ) );
	$new  = array_diff_key( $now, $from );

	// The title stays the title, whatever is written in it. So does a field with one sentence.
	$single = array_filter(
		array_unique( array_column( $new, 'a' ) ),
		static function ( $part ) {
			return in_array( $part, array( 'title', 'excerpt' ), true ) || 0 === strpos( $part, 'field:' );
		}
	);
	foreach ( $free ? $single : array() as $part ) {
		$a = array_keys( wp_list_filter( $free, array( 'a' => $part ) ) );
		$b = array_keys( wp_list_filter( $new, array( 'a' => $part ) ) );
		if ( 1 === count( $a ) && 1 === count( $b ) ) {
			$now[ $b[0] ] = changed_sentence( $free[ $a[0] ], $now[ $b[0] ] );
			unset( $free[ $a[0] ], $new[ $b[0] ] );
			$from[ $b[0] ] = $a[0];
		}
	}

	if ( $free && $new ) {
		$pairs = array(); // Score, new, old.
		$hints = array();
		$huge  = count( $free ) * count( $new ) > 20000; // A page written again from the start: only the neighbors.
		$range = array(); // For each new sentence, the ones before and after it on the old page, and how far it is.
		$last  = -1;
		$far   = 0;
		foreach ( array_keys( $now ) as $number ) {
			if ( isset( $from[ $number ] ) ) {
				$last = $from[ $number ];
				$far  = 0;
			} else {
				$range[ $number ] = array( $last, PHP_INT_MAX, ++$far );
			}
		}
		$next = PHP_INT_MAX;
		foreach ( array_reverse( array_keys( $now ) ) as $number ) {
			if ( isset( $from[ $number ] ) ) {
				$next = $from[ $number ];
			} elseif ( $next > $range[ $number ][0] ) {
				$range[ $number ][1] = $next;
			}
		}
		$letters = array();
		foreach ( $free as $a => $sentence ) {
			$letters[ $a ] = traits_of( $sentence['o'] );
		}
		foreach ( $new as $b => $sentence ) {
			$mine = traits_of( $sentence['o'] );
			foreach ( $free as $a => $other ) {
				$close = $a > $range[ $b ][0] && $a < $range[ $b ][1];
				if ( $other['a'] !== $sentence['a'] || ( $huge && ! $close ) ) {
					continue;
				}
				$score = likeness( $letters[ $a ], $mine );
				$place = $a - $range[ $b ][0] === $range[ $b ][2];
				if ( $score >= ( $close ? 0.5 : 0.7 ) ) {
					$pairs[] = array( $score + ( $close ? 0.2 : 0 ) + ( $place ? 0.1 : 0 ), $b, $a );
				} elseif ( $close && $place && null !== $other['t'] ) {
					$hints[ $b ] = $a; // Another text in the same place: its translation is only a suggestion.
				}
			}
		}
		usort(
			$pairs,
			static function ( $x, $y ) {
				return array( $y[0], $x[1], $x[2] ) <=> array( $x[0], $y[1], $y[2] );
			}
		);
		foreach ( $pairs as $pair ) {
			list( , $b, $a ) = $pair;
			if ( isset( $free[ $a ], $new[ $b ] ) ) {
				$now[ $b ] = changed_sentence( $free[ $a ], $now[ $b ] );
				unset( $free[ $a ], $new[ $b ] );
			}
		}
		foreach ( $hints as $b => $a ) {
			if ( isset( $free[ $a ], $new[ $b ] ) ) {
				$now[ $b ]['h'] = array(
					'o' => $free[ $a ]['o'],
					't' => $free[ $a ]['t'],
				);
			}
		}
	}

	// A sentence that comes back, or that is already on the page, has its translation ready.
	$known = array();
	foreach ( $now as $sentence ) {
		if ( null !== $sentence['t'] && ! isset( $sentence['w'] ) ) {
			$known[ $sentence['f'] ] = $sentence['t'];
		}
	}
	foreach ( array_keys( $new ) as $number ) {
		$print = $now[ $number ]['f'];
		if ( isset( $known[ $print ] ) ) {
			$now[ $number ]['t'] = $known[ $print ];
		} elseif ( isset( $left[ $print ] ) ) {
			$now[ $number ]['t'] = $left[ $print ]['t'];
			unset( $left[ $print ] );
		}
		if ( null !== $now[ $number ]['t'] ) {
			unset( $now[ $number ]['h'] );
		}
	}
	foreach ( $free as $sentence ) {
		if ( null !== $sentence['t'] ) {
			$print = isset( $sentence['w'] ) ? fingerprint( $sentence['w'] ) : $sentence['f'];
			unset( $left[ $print ] );
			$left[ $print ] = array(
				'o' => isset( $sentence['w'] ) ? $sentence['w'] : $sentence['o'],
				't' => $sentence['t'],
			);
		}
	}
	return array( array_values( $now ), array_slice( $left, -500, null, true ) );
}

/**
 * A sentence whose original changed: the translation stays, with the original it was made from.
 *
 * @param array $old As we kept it.
 * @param array $now As it is on the page.
 * @return array
 */
function changed_sentence( array $old, array $now ) {
	if ( null === $old['t'] ) {
		return $now;
	}
	$was = isset( $old['w'] ) ? $old['w'] : $old['o'];
	if ( fingerprint( $was ) !== $now['f'] ) { // Otherwise it went back to what it was.
		$now['w'] = $was;
	}
	$now['t'] = $old['t'];
	return $now + array_intersect_key( $old, array( 'm' => 1, 'p' => 1, 'n' => 1 ) );
}

/**
 * Which of the sentences we have is which on the page, when the same words are there more than once: first the one in the
 * same part, then the one with the same neighbors, then the order.
 *
 * @param array       $old     Sentences as we kept them.
 * @param int[]       $had     Numbers of those with these words.
 * @param \stdClass[] $units   Sentences of the page now.
 * @param int[]       $numbers Numbers of those with these words.
 * @return array[] Number now => number before, and whether it is certain.
 */
function same_words( array $old, array $had, array $units, array $numbers ) {
	if ( 1 === count( $had ) && 1 === count( $numbers ) ) {
		return array( $numbers[0] => array( $had[0], true ) );
	}
	$pairs = array();
	foreach ( $numbers as $i => $number ) {
		foreach ( $had as $j => $before ) {
			$score = 0;
			foreach ( array( -1, 1 ) as $side ) {
				$a      = isset( $units[ $number + $side ] ) ? $units[ $number + $side ]->print : '';
				$b      = isset( $old[ $before + $side ] ) ? $old[ $before + $side ]['f'] : '';
				$score += $a === $b ? 2 : 0;
			}
			$part    = isset( $old[ $before ]['a'] ) && $old[ $before ]['a'] === $units[ $number ]->part;
			$pairs[] = array( ( $part ? 5 : 0 ) + $score, -abs( $i - $j ), $number, $before, $score > 0 );
		}
	}
	usort(
		$pairs,
		static function ( $x, $y ) {
			return array( $y[0], $y[1], $x[2] ) <=> array( $x[0], $x[1], $y[2] );
		}
	);
	$texts = array();
	foreach ( $had as $before ) {
		$texts[ (string) $old[ $before ]['t'] ] = true;
	}
	$found = array();
	$taken = array();
	foreach ( $pairs as $pair ) {
		list( , , $number, $before, $near ) = $pair;
		if ( ! isset( $found[ $number ] ) && ! isset( $taken[ $before ] ) ) {
			$found[ $number ] = array( $before, 1 === count( $texts ) || $near || count( $had ) === count( $numbers ) );
			$taken[ $before ] = true;
		}
	}
	return $found;
}

/**
 * What tells a text from another: its words, and which one follows which. Two texts about different things share many
 * letters and few of these. For a few words we look at the letters.
 *
 * @param string $text Text.
 * @return array Trait => how many.
 */
function traits_of( $text ) {
	$text = trim( mb_strtolower( preg_replace( array( '~<[^>]*>~', '~\s+~u' ), array( '', ' ' ), $text ) ) );
	preg_match_all( '~[\pL\pN]+~u', mb_substr( $text, 0, 3000 ), $all );
	$words = $all[0];
	// Chinese, Japanese and Thai put no spaces between the words.
	if ( count( $words ) < 4 || mb_strlen( $text ) > 25 * count( $words ) ) {
		preg_match_all( '~(?=(..))~us', mb_substr( $text, 0, 600 ), $all );
		return $all[1] ? array_count_values( $all[1] ) : array( $text => 1 );
	}
	$traits = array();
	foreach ( $words as $i => $word ) {
		if ( mb_strlen( $word ) > 3 ) {
			$traits[] = $word;
		}
		if ( $i ) {
			$traits[] = $words[ $i - 1 ] . ' ' . $word;
		}
	}
	return array_count_values( $traits );
}

/**
 * How much two texts look alike, from 0 to 1.
 *
 * @param array $a Traits of one.
 * @param array $b Traits of the other.
 * @return float
 */
function likeness( array $a, array $b ) {
	$common = 0;
	foreach ( $a as $pair => $times ) {
		$common += isset( $b[ $pair ] ) ? min( $times, $b[ $pair ] ) : 0;
	}
	return 2 * $common / ( array_sum( $a ) + array_sum( $b ) );
}

/**
 * How many sentences are still to do.
 *
 * @param array $sentences Sentences.
 * @return array{total:int,new:int,changed:int,unread:int} Unread: written by a machine, and nobody has read them yet.
 */
function count_sentences( array $sentences ) {
	$count = array(
		'total'   => count( $sentences ),
		'new'     => 0,
		'changed' => 0,
		'unread'  => 0,
	);
	foreach ( $sentences as $sentence ) {
		if ( null === $sentence['t'] ) {
			++$count['new'];
		} elseif ( isset( $sentence['w'] ) ) {
			++$count['changed'];
		} elseif ( isset( $sentence['m'] ) ) {
			++$count['unread'];
		}
	}
	return $count;
}

/**
 * The marks of a sentence that its translation has lost: a link or a picture the page would not have any more.
 *
 * @param \stdClass $unit Sentence.
 * @param string    $text Translation.
 * @return array[] As in $unit->marks.
 */
function lost_marks( $unit, $text ) {
	return array_filter(
		$unit->marks,
		static function ( $n ) use ( $text ) {
			return ! preg_match( '~<' . $n . '/?>~', $text );
		},
		ARRAY_FILTER_USE_KEY
	);
}
