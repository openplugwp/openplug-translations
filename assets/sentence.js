/*
 * A field with a sentence. The marks of links and bold, such as <1>, become words with that look. The editor of a page
 * and "Improve translations" both write in these fields.
 */
( () => {
	const names = window.openplugMarks || {};
	const mark = /<(\/?)(\d+)(\/?)>/g;
	const say = ( text, ...values ) => values.reduce( ( all, value, place ) => all.replace( `%${ place + 1 }$s`, () => value ).replace( '%s', () => value ), text );
	const make = ( tag, options = {}, ...children ) => {
		const element = Object.assign( document.createElement( tag ), options );
		element.append( ...children );
		return element;
	};
	const plain = ( text ) => text.replace( mark, '' );
	/** What is selected in a field, also when it is in a shadow, as the panel on the site. */
	const selectionIn = ( box ) => ( box.getRootNode().getSelection?.() || window.getSelection() );
	const grow = ( field ) => {
		if ( field.tagName === 'TEXTAREA' && field.offsetParent ) {
			field.rows = 1;
			field.style.height = 'auto';
			field.style.height = `${ field.scrollHeight + 2 }px`;
		}
	};

	const wordsOf = ( number, about ) => {
		const span = make( 'span', { className: `openplug-mark is-${ about.kind }`, title: names[ about.kind ] } );
		span.dataset.mark = number;
		return span;
	};
	const thing = ( number, about ) => {
		const span = make( 'span', { className: 'openplug-thing', textContent: names[ about.kind ], contentEditable: 'false' } );
		span.dataset.mark = number;
		return span;
	};
	/** Writes a sentence in an element: each pair of marks becomes words with that look. */
	const write = ( box, text, marks ) => {
		box.replaceChildren();
		let here = box;
		const open = [];
		let last = 0;
		const put = ( piece ) => piece && here.append( document.createTextNode( piece ) );
		for ( const found of text.matchAll( mark ) ) {
			put( text.slice( last, found.index ) );
			last = found.index + found[ 0 ].length;
			const about = marks[ found[ 2 ] ];
			if ( ! about ) {
				put( found[ 0 ] );
			} else if ( ! about.pair ) {
				here.append( thing( found[ 2 ], about ) );
			} else if ( ! found[ 1 ] ) {
				const span = wordsOf( found[ 2 ], about );
				here.append( span );
				open.push( here );
				here = span;
			} else {
				here = open.pop() || box;
			}
		}
		put( text.slice( last ) );
	};
	/** Reads the field back: words with a look between their marks. */
	const read = ( node ) => [ ...node.childNodes ].map( ( child ) => {
		if ( child.nodeType === 3 ) {
			return child.data.replace( /\u200B/g, '' );
		}
		if ( child.nodeType !== 1 ) {
			return '';
		}
		if ( child.tagName === 'BR' ) {
			return child.nextSibling || child.parentElement.closest( '[data-mark]' ) ? '\n' : ''; // The last one is only there for the browser.
		}
		const number = child.dataset.mark;
		if ( child.classList.contains( 'openplug-thing' ) ) {
			return `<${ number }/>`;
		}
		const inside = read( child );
		if ( number && inside.trim() ) {
			return `<${ number }>${ inside }</${ number }>`;
		}
		return child.tagName === 'DIV' && child.previousSibling ? `\n${ inside }` : inside;
	} ).join( '' );

	/** Words a mark is on in the original. */
	const on = ( pair, number ) => plain( ( pair.original.match( new RegExp( `<${ number }>([\\s\\S]*?)</${ number }>` ) ) || [ '', '' ] )[ 1 ] ).trim();

	/** Under a sentence, the links and the styles that are not in it yet. */
	const offer = ( pair ) => {
		if ( ! pair.offers ) {
			return;
		}
		const text = pair.field.value;
		const missing = text.trim() ? Object.entries( pair.marks ).filter( ( [ number ] ) => ! text.includes( `<${ number }>` ) && ! text.includes( `<${ number }/>` ) ) : [];
		const numbers = missing.map( ( [ number ] ) => number ).join();
		if ( pair.offered === numbers ) {
			return;
		}
		pair.offered = numbers;
		pair.offers.replaceChildren();
		if ( ! missing.length ) {
			return;
		}
		if ( missing.some( ( [ , about ] ) => about.pair ) ) {
			pair.offers.append( make( 'span', { textContent: names.how } ) );
		}
		missing.forEach( ( [ number, about ] ) => {
			const one = make( 'button', { type: 'button', className: 'openplug-pill', textContent: about.pair ? say( names.put, names[ about.kind ], on( pair, number ) ) : say( names.putthing, names[ about.kind ] ) } );
			one.addEventListener( 'mousedown', ( event ) => event.preventDefault() ); // The words selected stay selected.
			one.addEventListener( 'click', () => place( pair, number, about ) );
			pair.offers.append( one );
		} );
	};
	const place = ( pair, number, about ) => {
		const box = pair.focus;
		const selection = selectionIn( box );
		let range = selection.rangeCount ? selection.getRangeAt( 0 ) : null;
		if ( ! range || ! box.contains( range.commonAncestorContainer ) ) {
			range = pair.range && box.contains( pair.range.commonAncestorContainer ) ? pair.range : null;
		}
		if ( ! range ) {
			range = document.createRange();
			range.selectNodeContents( box );
			range.collapse( false );
		}
		let node;
		if ( about.pair ) {
			node = wordsOf( number, about );
			if ( range.collapsed ) {
				node.textContent = on( pair, number ) || '…';
				if ( /\S$/.test( read( box ) ) && range.endContainer === box ) {
					range.insertNode( document.createTextNode( ' ' ) );
					range.collapse( false );
				}
			} else {
				node.append( range.extractContents() );
			}
		} else {
			node = thing( number, about );
		}
		range.insertNode( node );
		box.querySelectorAll( '.openplug-mark:empty' ).forEach( ( empty ) => empty.remove() );
		box.focus();
		if ( about.pair ) {
			selection.selectAllChildren( node );
		}
		box.dispatchEvent( new Event( 'input', { bubbles: true } ) );
	};

	/**
	 * What a script needs of a row: its field, where one writes, its marks and its original. A sentence with marks gets a
	 * box where they are words with a look, and the field behind it follows.
	 */
	const pairOf = ( row ) => {
		const field = row.querySelector( '.openplug-to textarea, .openplug-to input[type="text"]' );
		const pair = { row, field, focus: field, name: field.name, key: row.dataset.key || '', marks: JSON.parse( row.dataset.marks || '{}' ), original: field.dataset.original || '' };
		if ( ! Object.keys( pair.marks ).length ) {
			return pair;
		}
		const box = make( 'div', { className: 'openplug-rich', lang: field.lang, dir: field.dir, id: `${ field.id }-rich` } );
		box.setAttribute( 'role', 'textbox' );
		box.setAttribute( 'aria-multiline', 'true' );
		box.setAttribute( 'aria-labelledby', `${ field.id }-label` );
		box.setAttribute( 'enterkeyhint', 'next' );
		box.contentEditable = 'true';
		box.spellcheck = true;
		write( box, field.value, pair.marks );
		field.hidden = true;
		field.after( box );
		pair.focus = box;
		pair.offers = make( 'div', { className: 'openplug-offers' } );
		box.after( pair.offers );
		row.querySelector( 'label' ).addEventListener( 'click', ( event ) => {
			event.preventDefault();
			box.focus();
		} );
		box.addEventListener( 'input', () => {
			if ( ! box.textContent.trim() && ! box.querySelector( '.openplug-thing' ) ) {
				box.replaceChildren(); // So that what is written next has no look left behind.
			}
			field.value = read( box );
			field.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		} );
		box.addEventListener( 'beforeinput', ( event ) => event.inputType.startsWith( 'format' ) && event.preventDefault() );
		box.addEventListener( 'paste', ( event ) => {
			event.preventDefault();
			document.execCommand( 'insertText', false, event.clipboardData.getData( 'text/plain' ).replace( /\s*\n\s*/g, ' ' ) );
		} );
		box.addEventListener( 'drop', ( event ) => event.preventDefault() );
		box.addEventListener( 'blur', () => {
			const selection = selectionIn( box );
			pair.range = selection.rangeCount && box.contains( selection.anchorNode ) ? selection.getRangeAt( 0 ).cloneRange() : null;
		} );
		return pair;
	};

	/** Puts a text in a field, as if somebody had typed it. */
	const fill = ( pair, text ) => {
		pair.field.value = text;
		if ( pair.focus !== pair.field ) {
			write( pair.focus, text, pair.marks );
		}
		pair.field.dispatchEvent( new Event( 'input', { bubbles: true } ) );
	};

	/** Goes to a field, with the cursor at the end, and brings it in sight under what stays at the top. */
	const go = ( pair, top = 130 ) => {
		const fold = pair.row.closest( 'details' );
		if ( fold ) {
			fold.open = true;
		}
		pair.focus.focus( { preventScroll: true } );
		if ( pair.focus === pair.field ) {
			pair.field.setSelectionRange( pair.field.value.length, pair.field.value.length );
		} else {
			selectionIn( pair.focus ).selectAllChildren( pair.focus );
			selectionIn( pair.focus ).collapseToEnd();
		}
		const box = pair.row.getBoundingClientRect();
		if ( box.top < top || box.bottom > window.innerHeight - 40 ) {
			window.scrollBy( { top: box.top - Math.max( top, window.innerHeight / 3 ), behavior: 'instant' } );
		}
	};

	/** A new line, in either kind of field. */
	const breakLine = ( pair ) => document.execCommand( pair.focus === pair.field ? 'insertText' : 'insertLineBreak', false, '\n' );

	window.openplugSentence = { mark, say, make, plain, write, grow, offer, pairOf, fill, go, breakLine };
} )();
