/* Offers the language of the browser, when this page is in it. Nobody is moved, and nothing leaves the browser. */
( () => {
	const KEY = 'openplug-language';
	const { here, pages } = window.openplugSuggest || {};
	const remembered = () => {
		try {
			return window.localStorage.getItem( KEY );
		} catch ( error ) {
			return null; // Without memory, it can only be closed for this page.
		}
	};
	const remember = () => {
		try {
			window.localStorage.setItem( KEY, 'closed' );
		} catch ( error ) {} // eslint-disable-line no-empty
	};
	// Who chooses a language by hand has answered already.
	document.addEventListener( 'click', ( event ) => event.target.closest?.( 'a[hreflang][href]' ) && remember() );
	if ( ! pages || remembered() ) {
		return;
	}

	// Old names of some languages, and Norwegian, which browsers call in two ways.
	const same = { iw: 'he', in: 'id', no: 'nb', nn: 'nb' };
	const short = ( lang ) => {
		const first = lang.toLowerCase().split( '-' )[ 0 ];
		return same[ first ] || first;
	};
	const wanted = () => {
		for ( const lang of navigator.languages?.length ? navigator.languages : [ navigator.language || '' ] ) {
			const whole = pages.find( ( page ) => page.lang.toLowerCase() === lang.toLowerCase() );
			if ( whole && here.toLowerCase() !== lang.toLowerCase() ) {
				return whole;
			}
			if ( short( lang ) === short( here ) ) {
				return null; // They read this page.
			}
			const near = pages.find( ( page ) => short( page.lang ) === short( lang ) );
			if ( near ) {
				return near;
			}
		}
		return null;
	};
	const page = wanted();
	if ( ! page ) {
		return;
	}

	const box = document.createElement( 'div' );
	box.className = 'openplug-languages-suggest';
	box.lang = page.lang;
	box.dir = page.rtl ? 'rtl' : 'ltr';
	box.setAttribute( 'role', 'region' );
	box.setAttribute( 'aria-label', page.name );
	const text = document.createElement( 'span' );
	text.textContent = page.also;
	const link = document.createElement( 'a' );
	link.href = page.url;
	link.hreflang = page.lang;
	link.textContent = page.open;
	if ( page.open === '→' ) {
		link.setAttribute( 'aria-label', page.name );
	}
	const close = document.createElement( 'button' );
	close.type = 'button';
	close.textContent = page.close;
	close.setAttribute( 'aria-label', page.label );
	const leave = () => {
		remember();
		box.remove();
	};
	close.addEventListener( 'click', leave );
	box.addEventListener( 'keydown', ( event ) => event.key === 'Escape' && leave() );
	box.append( text, link, close );
	document.body.prepend( box ); // The first thing one meets with the keyboard, without taking it away from anybody.
} )();
