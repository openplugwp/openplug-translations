/* Texts of the site: what is written stays while one goes from a page of the list to another, and is saved all together. */
( () => {
	const shared = window.openplugTexts;
	if ( ! shared ) {
		return;
	}
	const say = shared.say;
	let inside = false; // Whether one is going to another page of these texts, where what was written is still there.
	const ask = async ( action, fields ) => {
		const body = new URLSearchParams( { action, _ajax_nonce: shared.nonce, ...fields } );
		try {
			const answer = await ( await fetch( shared.url, { method: 'POST', credentials: 'same-origin', body } ) ).json();
			return answer.success ? answer.data : { wrong: answer.data?.message || say.fail };
		} catch ( error ) {
			return { wrong: say.fail };
		}
	};

	// The search in the code goes on while this page is open.
	const reading = document.querySelector( '.openplug-reading' );
	if ( reading ) {
		const go = async () => {
			const now = await ask( 'openplug_translations_read', {} );
			if ( now.done ) {
				inside = true;
				window.location.reload();
				return;
			}
			reading.querySelector( '.openplug-reading-said' ).textContent = now.wrong || now.said;
			if ( ! now.wrong ) {
				reading.querySelector( 'progress' ).max = now.total;
				reading.querySelector( 'progress' ).value = now.place;
			}
			setTimeout( go, now.wrong ? 8000 : 50 );
		};
		go();
	}

	const form = document.querySelector( '.openplug-texts' );
	if ( ! form ) {
		return;
	}
	const bar = form.querySelector( '.openplug-save' );
	const own = form.elements.own_translation;
	const fields = [ ...form.querySelectorAll( '[data-key]:is(input, textarea)' ) ];
	const byKey = new Map( fields.map( ( field ) => [ field.dataset.key, field ] ) );
	const rights = [ ...form.querySelectorAll( '[name="right[]"]' ) ];

	// Key => [ text, whether a service wrote it ], and lines said to be right.
	const place = `openplug-texts-${ shared.user }-${ shared.code }`;
	let drafts = { texts: {}, right: [] };
	try {
		drafts = { ...drafts, ...JSON.parse( sessionStorage.getItem( place ) || '{}' ) };
	} catch ( error ) {} // Without a storage they last as long as the page.
	const count = () => Object.keys( drafts.texts ).length + drafts.right.length;
	const elsewhere = () => Object.keys( drafts.texts ).filter( ( key ) => ! byKey.has( key ) ).length + drafts.right.filter( ( key ) => ! rights.some( ( box ) => box.value === key ) ).length;
	const show = () => {
		const all = count();
		const others = elsewhere();
		const number = ( text, value ) => text.replace( '%s', () => value.toLocaleString() );
		if ( bar ) {
			bar.classList.toggle( 'is-needed', all > 0 || Boolean( own?.value.trim() ) );
			bar.querySelector( '.openplug-unsaved' ).textContent = all ? number( all === 1 ? say.one : say.many, all ) + ( others ? ' ' + number( say.others, others ) : '' ) : '';
		}
	};
	const keep = () => {
		try {
			if ( count() ) {
				sessionStorage.setItem( place, JSON.stringify( drafts ) );
			} else {
				sessionStorage.removeItem( place );
			}
		} catch ( error ) {}
		show();
	};
	const wrongOf = ( field ) => field.closest( '.openplug-pair, .openplug-other-file' ).querySelector( '.openplug-wrong' );
	const complain = ( field, text ) => {
		const note = wrongOf( field );
		note.textContent = text;
		note.hidden = ! text;
		field.toggleAttribute( 'aria-invalid', Boolean( text ) );
	};
	const written = ( field, byService = false ) => {
		if ( field.value === field.defaultValue ) {
			delete drafts.texts[ field.dataset.key ];
		} else {
			drafts.texts[ field.dataset.key ] = [ field.value, byService ];
		}
		complain( field, '' );
		keep();
	};
	fields.forEach( ( field ) => {
		const draft = drafts.texts[ field.dataset.key ];
		if ( draft ) {
			field.value = draft[ 0 ];
			if ( field.value === field.defaultValue ) {
				delete drafts.texts[ field.dataset.key ];
			}
		}
		field.addEventListener( 'input', () => written( field ) );
		field.addEventListener( 'keydown', ( event ) => {
			if ( event.key === 'Enter' && field.tagName === 'INPUT' && ! event.isComposing ) {
				event.preventDefault(); // It goes to the next text, and does not send the form.
				const visible = fields.filter( ( one ) => one.offsetParent );
				( visible[ visible.indexOf( field ) + 1 ] || bar?.querySelector( '[type="submit"]' ) )?.focus();
			}
		} );
	} );
	rights.forEach( ( box ) => {
		box.checked = drafts.right.includes( box.value );
		box.addEventListener( 'change', () => {
			drafts.right = drafts.right.filter( ( key ) => key !== box.value ).concat( box.checked ? [ box.value ] : [] );
			keep();
		} );
	} );
	own?.addEventListener( 'input', show );
	keep();

	// Leaving is safe towards another page of these texts. Elsewhere, or closing the window, the browser asks.
	document.addEventListener( 'click', ( event ) => {
		const link = event.target.closest( 'a[href]' );
		inside = Boolean( link && /[?&]page=openplug-translations\b/.test( link.href ) && /[?&]tab=texts\b/.test( link.href ) );
	} );
	document.addEventListener( 'submit', ( event ) => ( inside = ! event.defaultPrevented ) );
	window.addEventListener( 'beforeunload', ( event ) => {
		if ( ! inside && ( count() || own?.value.trim() ) ) {
			event.preventDefault();
		}
	} );

	// Lines this filter does not show any more: the next page starts before.
	let gone = 0;
	const shown = { todo: [ 'missing', 'review' ], missing: [ 'missing' ], unread: [ 'review' ], changed: [], ready: [ 'ready' ] };
	const links = [ ...form.querySelectorAll( '.openplug-more a[href]' ) ];
	const move = () => links.forEach( ( link ) => {
		const url = new URL( link.href );
		if ( Number( url.searchParams.get( 'paged' ) || 1 ) > Number( form.elements.paged.value ) ) {
			url.searchParams.set( 'less', Number( form.elements.less.value ) + gone );
			link.href = url.href;
		}
	} );
	const settle = ( line, byService ) => {
		const missing = [ ...line.querySelectorAll( '[data-key][data-original]' ) ].some( ( field ) => ! field.dataset.quiet && field.dataset.original.trim() && ! field.value.trim() );
		const state = missing ? 'missing' : ( byService ? 'review' : 'ready' );
		line.querySelector( '.openplug-text-state' ).innerHTML = shared.state[ state ];
		line.querySelectorAll( '.openplug-changes' ).forEach( ( note ) => note.remove() );
		const right = line.querySelector( '.openplug-right' );
		if ( right ) {
			right.hidden = true;
			right.querySelector( 'input' ).checked = false;
		}
		if ( shown[ form.dataset.show ] && ! shown[ form.dataset.show ].includes( state ) && ! line.dataset.gone ) {
			line.dataset.gone = '1';
			gone += 1;
			move();
		}
	};

	const send = async ( texts, right ) => {
		const keys = Object.keys( texts );
		const all = { before: {}, problems: {}, sent: 0 };
		for ( let from = 0; from === 0 || from < keys.length; from += 100 ) {
			const some = keys.slice( from, from + 100 );
			const answer = await ask( 'openplug_translations_lines', {
				to: shared.code,
				lines: JSON.stringify( Object.fromEntries( some.map( ( key ) => [ key, texts[ key ][ 0 ] ] ) ) ),
				auto: JSON.stringify( some.filter( ( key ) => texts[ key ][ 1 ] ) ),
				right: JSON.stringify( from === 0 ? right : [] ),
			} );
			if ( answer.wrong ) {
				return { ...all, wrong: answer.wrong, done: keys.slice( 0, from ) };
			}
			Object.assign( all.before, answer.before );
			Object.assign( all.problems, answer.problems );
		}
		return { ...all, done: keys };
	};
	const undo = async ( before ) => {
		const answer = await send( Object.fromEntries( Object.entries( before ).map( ( [ key, text ] ) => [ key, [ text, false ] ] ) ), [] );
		answer.done.filter( ( key ) => ! answer.problems[ key ] && byKey.has( key ) ).forEach( ( key ) => {
			const field = byKey.get( key );
			field.value = before[ key ];
			field.defaultValue = before[ key ];
			settle( field.closest( '.openplug-text' ), false );
		} );
		window.openplug.toast( answer.wrong || Object.values( answer.problems )[ 0 ] || say.back );
	};
	let busy = false;
	form.addEventListener( 'submit', async ( event ) => {
		event.preventDefault();
		if ( busy ) {
			return;
		}
		busy = true;
		const button = bar.querySelector( '[type="submit"]' );
		const label = button.textContent;
		button.textContent = say.saving;
		button.setAttribute( 'aria-disabled', 'true' );
		const texts = { ...drafts.texts };
		const right = [ ...drafts.right ];
		const answer = count() ? await send( texts, right ) : { before: {}, problems: {}, done: [] };
		busy = false;
		button.textContent = label;
		button.removeAttribute( 'aria-disabled' );
		const lines = new Map();
		answer.done.forEach( ( key ) => {
			const field = byKey.get( key );
			if ( answer.problems[ key ] ) {
				if ( field ) {
					complain( field, answer.problems[ key ] );
				}
				return;
			}
			if ( drafts.texts[ key ]?.[ 0 ] === texts[ key ][ 0 ] ) {
				delete drafts.texts[ key ]; // Not if somebody went on writing in the meantime.
			}
			if ( field ) {
				field.defaultValue = texts[ key ][ 0 ];
				lines.set( field.closest( '.openplug-text' ), Boolean( texts[ key ][ 1 ] ) );
			}
		} );
		if ( ! answer.wrong || answer.done.length ) {
			drafts.right = drafts.right.filter( ( key ) => ! right.includes( key ) );
			rights.filter( ( box ) => right.includes( box.value ) ).forEach( ( box ) => lines.set( box.closest( '.openplug-text' ), false ) );
		}
		lines.forEach( ( byService, line ) => settle( line, byService ) );
		keep();
		const wrong = Object.keys( answer.problems ).length;
		const unsaved = bar.querySelector( '.openplug-unsaved' );
		if ( answer.wrong || wrong ) {
			const here = form.querySelector( '[aria-invalid]' );
			unsaved.textContent = answer.wrong || say.wrong.replace( '%s', () => wrong.toLocaleString() ) + ( here ? '' : ' ' + Object.values( answer.problems )[ 0 ] );
			here?.focus();
			return;
		}
		if ( own?.value.trim() ) {
			inside = true;
			HTMLFormElement.prototype.submit.call( form ); // The new text: the page comes back with it in the list.
			return;
		}
		window.openplug.toast( say.saved, Object.keys( answer.before ).length ? () => undo( answer.before ) : null );
	} );
	form.querySelector( '.openplug-discard' )?.addEventListener( 'click', async () => {
		if ( elsewhere() && ! await window.openplug.ask( say.discard, say.yes ) ) {
			return;
		}
		drafts = { texts: {}, right: [] };
		fields.forEach( ( field ) => {
			field.value = field.defaultValue;
			complain( field, '' );
			field.dispatchEvent( new Event( 'openplug-reset' ) );
		} );
		rights.forEach( ( box ) => ( box.checked = false ) );
		if ( own ) {
			own.value = '';
		}
		keep();
	} );

	form.querySelectorAll( '.openplug-offer' ).forEach( ( button ) => button.addEventListener( 'click', () => {
		const field = button.closest( '.openplug-pair' ).querySelector( '.openplug-to [data-key]' );
		field.value = button.dataset.text;
		written( field );
		field.focus();
		button.hidden = true;
	} ) );

	// Another picture, or another PDF, for this language.
	form.querySelectorAll( '.openplug-other-file' ).forEach( ( box ) => {
		const field = box.querySelector( '[data-key]' );
		const name = box.querySelector( '.openplug-file-name' );
		const none = box.querySelector( '.openplug-no-file' );
		const choose = box.querySelector( '.openplug-choose-file' );
		const first = name.textContent;
		let frame;
		const set = ( id, title ) => {
			field.value = id;
			name.textContent = title;
			none.hidden = ! id;
			written( field );
		};
		choose.addEventListener( 'click', () => {
			if ( ! frame ) {
				frame = window.wp.media( { title: say.choose, button: { text: say.use }, library: box.dataset.type ? { type: box.dataset.type } : {}, multiple: false } );
				frame.on( 'select', () => {
					const file = frame.state().get( 'selection' ).first();
					set( String( file.id ), file.get( 'filename' ) || file.get( 'title' ) );
				} );
			}
			frame.open();
		} );
		none.addEventListener( 'click', () => {
			set( '', '' );
			choose.focus();
		} );
		field.addEventListener( 'openplug-reset', () => {
			name.textContent = first;
			none.hidden = ! field.value;
		} );
	} );

	// Asks the service for the empty ones. Signs such as %s and tags go as things that are not to translate.
	const fill = form.querySelector( '.openplug-fill' );
	if ( fill && ! window.openplugSuggest ) {
		fill.hidden = true;
	} else if ( fill ) {
		const label = fill.textContent;
		const said = form.querySelector( '.openplug-fill-said' );
		fill.addEventListener( 'click', async () => {
			const empty = fields.filter( ( field ) => ! field.dataset.quiet && field.dataset.original?.trim() && ! field.value.trim() && ! field.placeholder );
			if ( ! empty.length ) {
				said.textContent = say.none;
				return;
			}
			const signs = [];
			const texts = empty.map( ( field, number ) => {
				signs[ number ] = [];
				return field.dataset.original.replace( /<\/?[a-z][^<>]*>|%%|%(?:\d+\$)?[-+]?[\d.]*[bcdeEfFgGosuxX]|\{\{?[^{}]*\}?\}/gi, ( sign ) => `<${ 9000 + signs[ number ].push( sign ) }/>` );
			} );
			said.textContent = '';
			fill.disabled = true;
			fill.textContent = window.openplugTranslations.suggest.busy;
			const answer = await window.openplugSuggest( 0, shared.code, texts );
			fill.disabled = false;
			fill.textContent = label;
			if ( ! answer ) {
				return;
			}
			empty.forEach( ( field, number ) => {
				const text = answer.texts[ number ];
				if ( text && ! field.value.trim() ) {
					field.value = text.replace( /<9(\d{3})\/>/g, ( all, sign ) => signs[ number ][ Number( sign ) - 1 ] ?? '' );
					written( field, true );
				}
			} );
			said.textContent = answer.wrong || say.filled;
		} );
	}
} )();
