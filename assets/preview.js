/*
 * Runs in the preview, inside our editor: says which sentence was pressed, and writes the new words while somebody
 * types them. Where the sentences are is found by on-page.js.
 */
( () => {
	const { find, write, pressed } = window.openplugPlaces;
	const places = find();

	const style = document.createElement( 'style' );
	style.textContent = 'openplug-sentence,[data-openplug-on]{cursor:pointer;border-radius:2px}openplug-sentence:hover{outline:1px dashed #3858e9;outline-offset:3px}openplug-sentence.is-new{background:rgb(219 166 23/.22);box-shadow:0 0 0 2px rgb(219 166 23/.22)}.openplug-is-on{outline:2px solid #3858e9!important;outline-offset:3px}html{scroll-behavior:auto!important}';
	document.head.append( style );

	const tell = ( message ) => window.parent.postMessage( { openplug: true, ...message }, window.openplugPreview.from );
	document.addEventListener( 'click', ( event ) => {
		const number = pressed( event.target );
		if ( event.target.closest( 'a, button[type="submit"], input[type="submit"]' ) ) {
			event.preventDefault(); // Links don't leave the preview.
			event.stopPropagation();
		}
		if ( number !== undefined ) {
			tell( { pressed: Number( number ) } );
			return;
		}
		// Not of the page: the menu, the theme, a plugin.
		const { target } = event;
		const own = [ ...target.childNodes ].some( ( node ) => node.nodeType === 3 && node.data.trim() );
		const text = ( own ? target.textContent : target.placeholder || ( target.type === 'submit' && target.value ) || '' ).replace( /\s+/g, ' ' ).trim();
		if ( text && text.length <= 200 ) {
			tell( { other: text } );
		}
	}, true );
	document.addEventListener( 'submit', ( event ) => event.preventDefault(), true );

	window.addEventListener( 'message', ( { data, origin, source } ) => {
		if ( origin !== window.openplugPreview.from || source !== window.parent || ! data?.openplug ) {
			return;
		}
		const list = places[ data.number ] || [];
		if ( data.html !== undefined ) {
			write( data.number, data.html, data.text );
		}
		if ( data.fresh !== undefined ) {
			list.forEach( ( place ) => place.own && place.element.classList.toggle( 'is-new', data.fresh ) );
		}
		if ( data.look ) {
			document.querySelectorAll( '.openplug-is-on' ).forEach( ( element ) => element.classList.remove( 'openplug-is-on' ) );
			const place = list.find( ( one ) => one.element.getClientRects().length ) || list[ 0 ];
			if ( place && ! place.element.matches( 'body, main, article' ) ) {
				place.element.classList.add( 'openplug-is-on' );
				const box = place.element.getBoundingClientRect();
				if ( box.top < 40 || box.bottom > window.innerHeight - 40 ) {
					window.scrollTo( { top: window.scrollY + box.top - window.innerHeight / 3 } );
				}
			}
		}
		if ( data.scroll !== undefined ) {
			window.scrollTo( 0, data.scroll );
		}
	} );
	let timer;
	window.addEventListener( 'scroll', () => {
		clearTimeout( timer );
		timer = setTimeout( () => tell( { scrolled: window.scrollY } ), 100 );
	}, { passive: true } );
	tell( { ready: true, found: Object.keys( places ).map( Number ) } );
} )();
