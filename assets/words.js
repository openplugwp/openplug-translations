/*
 * The glossary: finds a word in the list while one types, and shows the fields of the languages only when they are needed.
 */
( () => {
	const search = document.getElementById( 'openplug-find-word' );
	if ( search ) {
		const plain = ( text ) => text.normalize( 'NFD' ).replace( /[\u0300-\u036f]/g, '' ).toLowerCase();
		const rows = [ ...document.querySelectorAll( '.openplug-words tbody tr' ) ].map( ( row ) => [ row, plain( [ ...row.querySelectorAll( 'strong, td:not(.column-primary)' ) ].map( ( cell ) => cell.textContent ).join( ' ' ) ) ] );
		const none = document.querySelector( '.openplug-none-found' );
		search.addEventListener( 'input', () => {
			const wanted = plain( search.value.trim() );
			let found = 0;
			rows.forEach( ( [ row, text ] ) => {
				row.hidden = ! text.includes( wanted );
				found += row.hidden ? 0 : 1;
			} );
			none.hidden = found > 0;
		} );
	}
	const fields = document.querySelector( '.openplug-word-in' );
	if ( fields ) {
		const choices = [ ...document.querySelectorAll( '.openplug-word-how [name="how"]' ) ];
		const refresh = () => ( fields.hidden = ! choices.find( ( one ) => one.value === 'always' ).checked );
		choices.forEach( ( one ) => one.addEventListener( 'change', () => {
			refresh();
			if ( ! fields.hidden ) {
				fields.querySelector( 'input' ).focus();
			}
		} ) );
		refresh();
	}
	if ( new URLSearchParams( window.location.search ).has( 'edit' ) ) {
		document.getElementById( 'openplug-word-text' )?.focus();
	}
} )();
