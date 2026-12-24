<?php
// Reads difficult pages and writes them again. Run by tests/test.mjs with wp eval-file, inside WordPress.
// Prints one JSON line: how many readings, how many sentences, and what went wrong.
use OpenPlug\Translations\Reader;
use OpenPlug\Translations\Page;
use function OpenPlug\Translations\{ to_field, from_field, match_sentences, fingerprint };

$wrong = array();
$count = array( 'readings' => 0, 'sentences' => 0 );
$pages = array(
	'empty' => '',
	'nested columns' => "<!-- wp:columns {\"align\":\"wide\",\"style\":{\"spacing\":{\"padding\":{\"top\":\"var:preset|spacing|50\"}}}} -->\n<div class=\"wp-block-columns alignwide\" style=\"padding-top:var(--wp--preset--spacing--50)\"><!-- wp:column {\"width\":\"33.33%\"} -->\n<div class=\"wp-block-column\" style=\"flex-basis:33.33%\"><!-- wp:heading {\"level\":3} -->\n<h3 class=\"wp-block-heading\">Our <em>story</em></h3>\n<!-- /wp:heading -->\n\n<!-- wp:paragraph {\"dropCap\":true} -->\n<p class=\"has-drop-cap\">We started in <strong>1984</strong>, in a <a href=\"https://example.com/?a=1&amp;b=2\" target=\"_blank\" rel=\"noreferrer noopener\">small workshop</a>.<br>Then we grew.</p>\n<!-- /wp:paragraph --></div>\n<!-- /wp:column --></div>\n<!-- /wp:columns -->",
	'list in list' => "<!-- wp:list -->\n<ul class=\"wp-block-list\"><!-- wp:list-item -->\n<li>One<!-- wp:list -->\n<ul class=\"wp-block-list\"><!-- wp:list-item -->\n<li>Two</li>\n<!-- /wp:list-item --></ul>\n<!-- /wp:list --></li>\n<!-- /wp:list-item --></ul>\n<!-- /wp:list -->",
	'cover with the same text twice' => "<!-- wp:cover {\"url\":\"https://example.com/a.jpg\",\"id\":7,\"alt\":\"The \\u0022big\\u0022 hall \\u0026 garden\",\"dimRatio\":50} -->\n<div class=\"wp-block-cover\"><img class=\"wp-block-cover__image-background wp-image-7\" alt=\"The &quot;big&quot; hall &amp; garden\" src=\"https://example.com/a.jpg\" data-object-fit=\"cover\"/><span aria-hidden=\"true\" class=\"wp-block-cover__background has-background-dim\"></span><div class=\"wp-block-cover__inner-container\"><!-- wp:paragraph {\"placeholder\":\"Write title…\"} -->\n<p>Welcome</p>\n<!-- /wp:paragraph --></div></div>\n<!-- /wp:cover -->",
	'table' => "<!-- wp:table {\"hasFixedLayout\":false} -->\n<figure class=\"wp-block-table\"><table><thead><tr><th>Size</th><th>Price</th></tr></thead><tbody><tr><td>Small</td><td>12,50&nbsp;€</td></tr><tr><td>Large &lt; 2 m</td><td></td></tr></tbody></table><figcaption class=\"wp-element-caption\">Prices in <s>lire</s> euro</figcaption></figure>\n<!-- /wp:table -->",
	'search and dynamic blocks' => '<!-- wp:search {"label":"Search \u0026 find","showLabel":false,"placeholder":"What are you looking for?","buttonText":"Go \u003cstrong\u003enow\u003c/strong\u003e"} /--><!-- wp:latest-posts {"postsToShow":3} /--><!-- wp:read-more {"content":"Read more\u002d\u002dit is worth it"} /-->',
	'pattern with changed texts' => '<!-- wp:block {"ref":123,"content":{"Title":{"content":"A special offer"},"Button":{"text":"Book now","url":"https://example.com/book"}}} /-->',
	'buttons' => "<!-- wp:buttons -->\n<div class=\"wp-block-buttons\"><!-- wp:button -->\n<div class=\"wp-block-button\"><a class=\"wp-block-button__link wp-element-button\" href=\"/contact/\">Write to us</a></div>\n<!-- /wp:button --></div>\n<!-- /wp:buttons -->",
	'code is left alone' => "<!-- wp:code -->\n<pre class=\"wp-block-code\"><code>if ( a &lt; b ) { echo \"Hello world\"; }</code></pre>\n<!-- /wp:code -->\n\n<!-- wp:shortcode -->\n[contact-form-7 id=\"12\" title=\"Contact form 1\"]\n<!-- /wp:shortcode -->",
	'verse' => "<!-- wp:verse -->\n<pre class=\"wp-block-verse\">Roses   are red\n\n   violets are <em>blue</em></pre>\n<!-- /wp:verse -->",
	'classic' => "Welcome to <strong>our</strong> site.\r\nSecond line &amp; more.\r\n\r\n<h2>What we do</h2>\r\n[gallery ids=\"1,2,3\"]\r\n\r\n<img class=\"alignleft wp-image-9\" src=\"/a.jpg\" alt=\"The shop\" width=\"300\" height=\"200\" /> We are <em>open</em> every day.<!--more-->\r\n\r\n[button url=\"/x\"]Click me[/button]\r\n\r\nCall [phone] now, or write to a@example.com\r\n<ul>\r\n \t<li>First</li>\r\n \t<li>Second</li>\r\n</ul>\r\n<!--nextpage-->\r\nPage two",
	'broken html' => "<p>Not closed <b>bold <i>both</b> italic</i> <p>Next < 5 and a <broken\n<div>Text</p></div></span> & end",
	'other blocks' => '<!-- wp:acme/hero {"heroTitle":"The \"best\" oil","align":"center","tag":"h2","layout":{"type":"flex"},"items":[{"label":"One more","icon":"star"},{"label":"Two more"}],"css":"a { color: red }","secretWords":"these words are hidden here"} --><div class="hero"><h2>The "best" oil</h2></div><!-- /wp:acme/hero -->',
	'odd json' => '<!-- wp:acme/x {"a":"}} /--\u003e","title":"Ends with a backslash \u005c","emptyText":"","n":-1.5e3,"list":[true,null,["Deep text","b"]],"o":{"text":"With } brace"}} /--><!-- wp:acme/y {broken} /-->',
	'signs' => "<!-- wp:paragraph -->\n<p>Emoji 👩‍👩‍👧 and accents àèìòù, \"quotes\", ‘curly’, ½, &#8217; &hellip; &copy; tab\there $1 \\1 \\\\ %s &amp;amp;</p>\n<!-- /wp:paragraph -->",
	'right to left' => "<!-- wp:paragraph -->\n<p dir=\"rtl\">مرحبا <a href=\"/a\">بكم</a> في موقعنا</p>\n<!-- /wp:paragraph -->",
	'links around blocks' => '<a href="/x" title="See it"><h3>Title</h3><p>Text <img src="i.png" alt="An icon"> more</p></a>',
	'left alone' => '<p translate="no">OPMail Ltd</p><p>Buy <span class="notranslate">OP<b>Mail</b></span> today</p><script>if (a<b) document.write("<p>No</p>")</script><style>p>a{}</style><svg viewBox="0 0 1 1"><title>No</title><path d="M0 0"/></svg><textarea>No</textarea>',
	'unusual attributes' => "<img alt='It''s' src=x><img alt=Unquoted src=y><img alt=\"\" src=z><input type=\"submit\" value='Send \"now\"'><a href=# title=\"a > b\">Go > on</a><img alt=\"IMG_1234\"><img alt=\"photo-of-us.jpg\">",
	'comments and doctype' => "<!-- a comment with <p>text</p> --><p>Yes</p><!-- wp:broken <p>x</p><![CDATA[ x ]]><?xml y ?>",
	'windows lines in blocks' => "<!-- wp:paragraph -->\r\n<p>One\r\ntwo</p>\r\n<!-- /wp:paragraph -->",
	'details and media' => "<!-- wp:details -->\n<details class=\"wp-block-details\"><summary>How long does it take?</summary><!-- wp:paragraph -->\n<p>Two days.</p>\n<!-- /wp:paragraph --></details>\n<!-- /wp:details --><!-- wp:video {\"id\":1,\"tracks\":[{\"src\":\"a.vtt\",\"label\":\"English subtitles\",\"kind\":\"subtitles\"}]} -->\n<figure class=\"wp-block-video\"><video controls src=\"a.mp4\"><track src=\"a.vtt\" label=\"English subtitles\" kind=\"subtitles\"/></video><figcaption class=\"wp-element-caption\">Our film</figcaption></figure>\n<!-- /wp:video -->",
	'very long' => str_repeat( "<!-- wp:paragraph -->\n<p>Sentence with <a href=\"/a\">a link</a> and <strong>bold</strong>, many times.</p>\n<!-- /wp:paragraph -->\n\n", 1500 ),
	'many brackets' => str_repeat( '<', 3000 ) . str_repeat( '[', 3000 ) . str_repeat( '<!-- wp:a {', 300 ) . str_repeat( '<b>', 2000 ),
);
// Every pattern of WordPress and of the theme too.
foreach ( WP_Block_Patterns_Registry::get_instance()->get_all_registered() as $pattern ) {
	$pages[ 'pattern ' . $pattern['name'] ] = $pattern['content'];
}
// And pieces of all of them, cut and mixed without any respect.
mt_srand( 7 );
$pool = implode( '', array_slice( $pages, 0, -1 ) );
$pool = preg_replace( '~(?:<!-- wp:paragraph -->\n<p>Sentence.*?/wp:paragraph -->\s*){5,}~s', '', $pool );
for ( $i = 0; $i < 1500; $i++ ) {
	$mix = '';
	for ( $n = mt_rand( 1, 6 ); $n; $n-- ) {
		$mix .= mb_strcut( $pool, mt_rand( 0, strlen( $pool ) - 400 ), mt_rand( 1, 400 ), 'UTF-8' );
	}
	$pages[ 'mix ' . $i ] = $mix;
}

foreach ( $pages as $name => $source ) {
	foreach ( array( 'page', 'html' ) as $kind ) {
		$reader = new Reader( $source, $kind );
		++$count['readings'];
		$count['sentences'] += count( $reader->units() );
		if ( $reader->build( array() ) !== $source ) {
			$wrong[] = "$name ($kind): not identical";
		}
		$same = array();
		$new  = array();
		$back = array();
		foreach ( $reader->units() as $unit ) {
			$same[] = $unit->text;
			$back[] = $unit->tag === 'pre' ? $unit->text : from_field( to_field( $unit->text ), $unit );
			$new[]  = preg_replace( '~(</?\d+/?>|&\w+;)|\pL+~u', '$1Zz', $unit->text );
		}
		if ( $reader->build( $same ) !== $source ) {
			$wrong[] = "$name ($kind): not identical with the same words";
		}
		if ( $reader->build( $back ) !== $source ) {
			$wrong[] = "$name ($kind): not identical after the form";
		}
		$built = $reader->build( $new );
		$again = new Reader( $built, $kind );
		if ( $again->outline() !== $reader->outline() ) {
			$wrong[] = "$name ($kind): another layout when translated";
		}
		if ( 'page' === $kind ) {
			$list = static function ( $blocks ) use ( &$list ) {
				$names = array();
				foreach ( $blocks as $block ) {
					$names[] = array( $block['blockName'], array_keys( (array) $block['attrs'] ), $list( $block['innerBlocks'] ) );
				}
				return $names;
			};
			if ( $list( parse_blocks( $built ) ) !== $list( parse_blocks( $source ) ) ) {
				$wrong[] = "$name: other blocks when translated";
			}
		}
	}
	if ( count( $wrong ) > 20 ) {
		break;
	}
}

$read  = static function ( $name ) use ( $pages ) {
	return array_map( static function ( $unit ) {
		return $unit->text;
	}, ( new Reader( $pages[ $name ] ) )->units() );
};
$built = static function ( $name, $texts ) use ( $pages ) {
	return ( new Reader( $pages[ $name ] ) )->build( $texts );
};
echo "\n@@" . wp_json_encode(
	$count + array(
		'wrong'    => $wrong,
		'columns'  => $read( 'nested columns' ),
		'cover'    => $read( 'cover with the same text twice' ),
		'covered'  => $built( 'cover with the same text twice', array( 'La "grande" sala &amp; giardino', 'Benvenuti' ) ),
		'search'   => $read( 'search and dynamic blocks' ),
		'pattern'  => $read( 'pattern with changed texts' ),
		'code'     => $read( 'code is left alone' ),
		'classic'  => $read( 'classic' ),
		'classic2' => $built( 'classic', array( "Benvenuti nel <1>nostro</1> sito.\nSeconda riga." ) ),
		'hero'     => $read( 'other blocks' ),
		'hidden'   => ( new Reader( $pages['other blocks'] ) )->unread(),
		'alone'    => $read( 'left alone' ),
		'odd'      => $read( 'odd json' ),
		'unusual'  => $read( 'unusual attributes' ),
		'invalid'  => count( ( new Reader( "<p>\xC3\x28</p>" ) )->unread() ),
		'moved'    => $built( 'nested columns', array( null, 'In una <2>piccola bottega</2>, nel <1>1984</1>.' ) ),
	)
);
