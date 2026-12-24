/*
 * The sentences of a page between their signs: finds where each one is, takes the signs away, and writes the new words
 * there. Used by the preview in our editor and by the site on which one presses a sentence.
 */
( () => {
	const END = '\uE0F2';
	const signs = /[\uE0F0-\uE0F2]/;
	const whole = /\uE0F0(\d+)\uE0F1([^\uE0F0-\uE0F2]*)\uE0F2/g;
	const clean = ( text ) => text.replace( /\uE0F0\d+\uE0F1/g, '' ).replace( /[\uE0F0-\uE0F2]/g, '' );
	const places = {}; // Number of the sentence => where it is: elements that hold it, or attributes.
	const add = ( number, place ) => ( places[ number ] = places[ number ] || [] ).push( place );

	/** Finds them all, and takes the signs away. */
	const find = () => {
		document.title = clean( document.title );
		document.querySelectorAll( '*' ).forEach( ( element ) => {
			for ( const { name, value } of [ ...element.attributes ] ) {
				if ( signs.test( value ) ) {
					for ( const [ all, number ] of value.matchAll( whole ) ) {
						add( number, { element, name, before: clean( value.split( all )[ 0 ] ), after: clean( value.split( all )[ 1 ] ) } );
					}
					element.setAttribute( name, clean( value ) );
				}
			}
		} );

		const texts = ( from ) => {
			const walker = document.createTreeWalker( from, NodeFilter.SHOW_TEXT );
			const all = [];
			while ( walker.nextNode() ) {
				if ( signs.test( walker.currentNode.data ) ) {
					all.push( walker.currentNode );
				}
			}
			return all;
		};
		const wrap = () => {
			for ( const node of texts( document.body ) ) {
				const found = node.data.match( /\uE0F0(\d+)\uE0F1/ );
				if ( ! found || node.parentElement.closest( 'script, style, textarea, title' ) ) {
					continue;
				}
				const first = found.index ? node.splitText( found.index ) : node;
				first.data = first.data.slice( found[ 0 ].length );
				// To the end of the sentence, which is in the same element unless a theme moved things.
				let last = first;
				while ( last && ! ( last.nodeType === 3 && last.data.includes( END ) ) ) {
					last = last.nextSibling;
				}
				if ( ! last ) {
					add( found[ 1 ], { element: first.parentElement } );
					return true;
				}
				const end = last.data.indexOf( END );
				last.data = last.data.slice( 0, end ) + last.data.slice( end + 1 );
				if ( end < last.data.length ) {
					last.splitText( end );
				}
				const box = document.createElement( 'openplug-sentence' );
				first.before( box );
				let next = first;
				while ( next ) {
					const after = next === last ? null : next.nextSibling;
					box.append( next );
					next = after;
				}
				box.dataset.number = found[ 1 ];
				add( found[ 1 ], { element: box, own: true } );
				return true;
			}
			return false;
		};
		while ( wrap() ) {}
		texts( document.documentElement ).forEach( ( node ) => ( node.data = clean( node.data ) ) );
		return places;
	};
	/** Writes a sentence where it is: with its links and styles on the page, without them in an attribute. */
	const write = ( number, html, text ) => ( places[ number ] || [] ).forEach( ( place ) => {
		if ( place.name ) {
			place.element.setAttribute( place.name, place.before + text + place.after );
		} else if ( place.own ) {
			place.element.innerHTML = html;
		}
	} );
	/** Number of the sentence under what was pressed. */
	const pressed = ( target ) => {
		const box = target.closest( 'openplug-sentence' );
		return box ? box.dataset.number : Object.entries( places ).find( ( [ , list ] ) => list.some( ( place ) => ! place.own && ( place.element === target || ( place.element.contains( target ) && ! place.element.matches( 'body, main, article' ) ) ) ) )?.[ 0 ];
	};
	/** A sentence as HTML: its marks become the tags they stand for. */
	const escape = ( text ) => text.replace( /&/g, '&amp;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' );
	const html = ( text, marks ) => {
		const names = {};
		return escape( text ).replace( /&lt;(\/?)(\d+)(\/?)&gt;/g, ( all, close, number ) => {
			const about = marks[ number ];
			if ( ! about ) {
				return all;
			}
			names[ number ] = names[ number ] || ( about.raw.match( /^<([a-z][\w-]*)/i ) || [] )[ 1 ];
			return close ? ( names[ number ] ? `</${ names[ number ] }>` : '' ) : ( about.raw.startsWith( '<' ) ? about.raw : '' );
		} ).replace( /\n/g, '<br>' );
	};
	window.openplugPlaces = { places, find, write, pressed, html };
} )();
