/* The list of languages that opens: it stays inside the window, and closes with Esc or a click elsewhere. */
( () => {
	const all = () => [ ...document.querySelectorAll( '.openplug-languages-drop' ) ];
	document.addEventListener( 'click', ( event ) => all().forEach( ( box ) => box.contains( event.target ) || box.removeAttribute( 'open' ) ) );
	document.addEventListener( 'keydown', ( event ) => {
		if ( event.key === 'Escape' ) {
			all().filter( ( box ) => box.open ).forEach( ( box ) => {
				box.removeAttribute( 'open' );
				if ( box.contains( document.activeElement ) ) {
					box.querySelector( 'summary' ).focus();
				}
			} );
		}
	} );
	all().forEach( ( box ) => box.addEventListener( 'toggle', () => {
		box.classList.remove( 'is-up', 'is-start' );
		if ( box.open ) {
			const list = box.querySelector( 'ul' ).getBoundingClientRect();
			box.classList.toggle( 'is-up', list.bottom > window.innerHeight && list.height < box.getBoundingClientRect().top );
			box.classList.toggle( 'is-start', document.dir === 'rtl' ? list.right > document.documentElement.clientWidth : list.left < 0 );
		}
	} ) );
} )();
