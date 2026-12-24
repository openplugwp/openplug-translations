/**
 * What makes the page of a plugin comfortable. Everything works without it too, except what can't.
 *
 * Shared by the OpenPlugWP plugins: edit sdk/ui/settings.js, not the copies.
 */
( () => {
	const words = window.openplugWords || {};
	const make = ( tag, options = {}, ...children ) => {
		const element = Object.assign( document.createElement( tag ), options );
		element.append( ...children );
		return element;
	};

	// Short messages for good news. What went wrong stays on the page, where it happened.
	let corner;
	const toast = ( text, undo ) => {
		if ( ! corner ) {
			corner = make( 'div', { className: 'openplug-toasts' } );
			corner.setAttribute( 'role', 'status' );
			document.body.append( corner );
		}
		const note = make( 'div', { className: 'openplug-toast' }, make( 'span', { textContent: text } ) );
		const remove = () => note.remove();
		if ( undo ) {
			note.append( make( 'button', { type: 'button', textContent: words.undo, onclick: () => {
				remove();
				undo();
			} } ) );
		}
		corner.replaceChildren( note );
		let timer = setTimeout( remove, 6000 );
		[ 'mouseenter', 'focusin' ].forEach( ( name ) => note.addEventListener( name, () => clearTimeout( timer ) ) );
		[ 'mouseleave', 'focusout' ].forEach( ( name ) => note.addEventListener( name, () => {
			clearTimeout( timer );
			timer = setTimeout( remove, 3000 );
		} ) );
	};

	// Asks before what can't be undone. A word to type, for what is very serious.
	const ask = ( text, yes, word ) => new Promise( ( answer ) => {
		const go = make( 'button', { type: 'submit', value: 'yes', className: 'button button-primary', textContent: yes || words.yes } );
		const form = make( 'form', { method: 'dialog' }, make( 'p', { textContent: text, id: 'openplug-question' } ) );
		if ( word ) {
			const field = make( 'input', { type: 'text', className: 'regular-text', autocomplete: 'off' } );
			go.disabled = true;
			field.addEventListener( 'input', () => ( go.disabled = field.value.trim().toLowerCase() !== word.toLowerCase() ) );
			form.append( make( 'label', {}, words.type.replace( '%s', () => word ), field ) );
		}
		// "Cancel" first: it is where the focus goes.
		form.append( make( 'div', { className: 'openplug-dialog-buttons' }, make( 'button', { type: 'submit', value: 'no', className: 'button', textContent: words.no, formNoValidate: true } ), go ) );
		const box = make( 'dialog', { className: 'openplug-dialog' }, form );
		box.setAttribute( 'aria-labelledby', 'openplug-question' );
		box.addEventListener( 'close', () => {
			answer( box.returnValue === 'yes' );
			box.remove();
		} );
		document.body.append( box );
		box.showModal();
	} );
	document.addEventListener( 'click', async ( event ) => {
		const asked = event.target.closest( '[data-openplug-confirm]' );
		if ( ! asked ) {
			return;
		}
		if ( asked.openplugSure ) {
			delete asked.openplugSure;
			return;
		}
		if ( asked.form && ! asked.formNoValidate && ! asked.form.checkValidity() ) {
			return; // The browser says what is missing.
		}
		event.preventDefault();
		event.stopImmediatePropagation();
		if ( await ask( asked.dataset.openplugConfirm, asked.dataset.openplugYes, asked.dataset.openplugWord ) ) {
			asked.openplugSure = true;
			asked.click();
		} else {
			asked.focus();
		}
	}, true );
	window.openplug = { toast, ask };

	// The menu above a list asks too, for the actions that say so.
	document.querySelectorAll( '[data-openplug-bulk]' ).forEach( ( box ) => {
		const questions = JSON.parse( box.dataset.openplugBulk );
		box.querySelectorAll( '.bulkactions' ).forEach( ( menu ) => {
			const button = menu.querySelector( '[type="submit"]' );
			const list = menu.querySelector( 'select' );
			const refresh = () => {
				const question = questions[ list.value ];
				if ( question ) {
					button.dataset.openplugConfirm = question[ 0 ];
					button.dataset.openplugYes = question[ 1 ];
				} else {
					delete button.dataset.openplugConfirm;
				}
			};
			list.addEventListener( 'change', refresh );
			refresh();
		} );
	} );

	document.querySelectorAll( 'form.openplug-settings, form.openplug-step' ).forEach( ( form ) => {
		const settings = form.classList.contains( 'openplug-settings' );
		const note = form.querySelector( '.openplug-unsaved' );
		const bar = form.querySelector( '.openplug-save' );
		const before = () => new URLSearchParams( new FormData( form ) ).toString();
		const saved = before();
		let leaving = false;

		// Values of a setting: its field, or its chosen ones. A checkbox that is off counts as 0.
		const values = ( key ) => {
			const fields = [ ...form.elements ].filter( ( field ) => field.name && ( field.name.endsWith( `[${ key }]` ) || field.name.endsWith( `[${ key }][]` ) ) && ! field.name.includes( '[_lang]' ) );
			const chosen = fields.filter( ( field ) => ! [ 'checkbox', 'radio' ].includes( field.type ) || field.checked ).map( ( field ) => field.value );
			return chosen.length ? chosen : [ '0' ];
		};

		const refresh = () => {
			form.querySelectorAll( '[data-openplug-when]' ).forEach( ( row ) => {
				const rules = Object.entries( JSON.parse( row.dataset.openplugWhen ) );
				row.classList.toggle( 'openplug-hidden', ! rules.every( ( [ key, wanted ] ) => values( key ).some( ( value ) => wanted.map( String ).includes( value ) ) ) );
			} );
			if ( settings ) {
				const changed = before() !== saved;
				bar.classList.toggle( 'is-needed', changed );
				const text = changed ? form.dataset.unsaved : '';
				if ( note.textContent !== text ) {
					note.textContent = text;
				}
			}
			// For the previews: the values as they are now.
			form.dispatchEvent( new CustomEvent( 'openplug-change', { bubbles: true, detail: { values } } ) );
		};
		form.addEventListener( 'input', refresh );
		form.addEventListener( 'change', refresh );
		form.addEventListener( 'reset', () => setTimeout( () => {
			form.querySelectorAll( '[data-openplug-color]' ).forEach( ( color ) => {
				const field = document.getElementById( color.dataset.openplugColor );
				color.value = field.value || field.placeholder || '#ffffff';
			} );
			refresh();
		} ) );
		setTimeout( refresh ); // After the scripts of the plugin, which listen too.

		// A wrong value in a closed group must be seen.
		form.addEventListener( 'invalid', ( event ) => {
			event.target.closest( 'details' )?.setAttribute( 'open', '' );
			event.target.closest( '.openplug-hidden' )?.classList.remove( 'openplug-hidden' );
		}, true );

		if ( settings ) {
			form.addEventListener( 'submit', () => {
				leaving = true;
			} );
			window.addEventListener( 'beforeunload', ( event ) => {
				if ( ! leaving && before() !== saved ) {
					event.preventDefault();
				}
			} );
		} else {
			form.addEventListener( 'submit', () => form.classList.add( 'is-busy' ) );
		}

		// One language at a time.
		const languages = form.querySelector( '.openplug-languages' );
		if ( languages ) {
			const show = ( language ) => {
				form.dataset.openplugLanguage = language;
				languages.querySelectorAll( 'button' ).forEach( ( button ) => button.setAttribute( 'aria-pressed', String( button.dataset.openplugShow === language ) ) );
				form.querySelectorAll( '[data-openplug-language]' ).forEach( ( text ) => {
					const row = text.parentElement;
					text.hidden = text.dataset.openplugLanguage !== language;
					row.classList.toggle( 'is-translated', language !== '' );
				} );
			};
			languages.addEventListener( 'click', ( event ) => event.target.dataset.openplugShow !== undefined && show( event.target.dataset.openplugShow ) );
			show( '' );
		}
	} );

	// Other forms where one writes, with the words to say in data-openplug-watch: Save appears when there is something
	// to save, and nobody loses what they wrote by leaving.
	document.querySelectorAll( 'form[data-openplug-watch]' ).forEach( ( form ) => {
		const bar = form.querySelector( '.openplug-save' );
		if ( ! bar ) {
			return;
		}
		const note = document.createElement( 'span' );
		note.className = 'openplug-unsaved';
		note.setAttribute( 'role', 'status' );
		bar.append( note );
		const before = () => new URLSearchParams( new FormData( form ) ).toString();
		const saved = before();
		let leaving = false;
		const refresh = () => {
			const changed = before() !== saved;
			bar.classList.toggle( 'is-needed', changed );
			note.textContent = changed ? form.dataset.openplugWatch : '';
		};
		form.addEventListener( 'input', refresh );
		form.addEventListener( 'change', refresh );
		form.addEventListener( 'submit', () => ( leaving = true ) );
		window.addEventListener( 'pageshow', refresh ); // The browser may have put back what was written.
		window.addEventListener( 'beforeunload', ( event ) => {
			if ( ! leaving && before() !== saved ) {
				event.preventDefault();
			}
		} );
	} );

	// Switches: they work at once, and can be taken back.
	document.querySelectorAll( '[data-openplug-switch]' ).forEach( ( form ) => {
		const box = form.querySelector( '[role="switch"]' );
		const send = async ( quiet ) => {
			const wanted = box.checked;
			form.classList.add( 'is-busy' );
			try {
				const response = await fetch( form.dataset.openplugSwitch, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams( new FormData( form ) ) } );
				const answer = await response.json();
				if ( ! answer.success ) {
					throw new Error();
				}
				box.checked = answer.data.on;
				if ( answer.data.message ) {
					alertNear( form, answer.data.message );
				} else {
					alertNear( form, '' );
					toast( words.saved, quiet ? null : () => {
						box.checked = ! wanted;
						send( true );
					} );
				}
				document.dispatchEvent( new CustomEvent( 'openplug-switched', { detail: { key: form.elements.key.value, on: box.checked } } ) );
			} catch ( error ) {
				box.checked = ! wanted;
				alertNear( form, words.failed );
			}
			form.classList.remove( 'is-busy' );
		};
		box.addEventListener( 'change', () => send() );
	} );
	const alertNear = ( form, text ) => {
		form.querySelector( '.openplug-wrong' )?.remove();
		if ( text ) {
			const note = make( 'p', { className: 'openplug-wrong', textContent: text } );
			note.setAttribute( 'role', 'alert' );
			form.append( note );
		}
	};

	// Copy.
	document.addEventListener( 'click', async ( event ) => {
		const button = event.target.closest( '[data-openplug-copy]' );
		if ( ! button ) {
			return;
		}
		const text = button.dataset.openplugCopy;
		try {
			await navigator.clipboard.writeText( text );
		} catch ( error ) { // Without HTTPS browsers give no clipboard.
			const field = make( 'textarea', { value: text } );
			document.body.append( field );
			field.select();
			document.execCommand( 'copy' );
			field.remove();
			button.focus();
		}
		toast( words.copied );
	} );

	// Passwords can be looked at.
	document.querySelectorAll( '.openplug input[type="password"]' ).forEach( ( field ) => {
		const button = make( 'button', { type: 'button', className: 'button openplug-eye', textContent: words.show, onclick: () => {
			const hidden = field.type === 'password';
			field.type = hidden ? 'text' : 'password';
			button.textContent = hidden ? words.hide : words.show;
		} } );
		const label = document.querySelector( `label[for="${ field.id }"]` );
		button.setAttribute( 'aria-controls', field.id );
		if ( label ) {
			label.id = label.id || `${ field.id }-label`;
			button.id = `${ field.id }-show`;
			button.setAttribute( 'aria-labelledby', `${ button.id } ${ label.id }` );
		}
		field.after( ' ', button );
	} );

	// Colors: the square and the code are the same thing.
	document.querySelectorAll( '[data-openplug-color]' ).forEach( ( color ) => {
		const field = document.getElementById( color.dataset.openplugColor );
		const tell = () => field.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		color.addEventListener( 'input', () => {
			field.value = color.value;
			tell();
		} );
		field.addEventListener( 'change', () => {
			if ( /^#[0-9a-f]{6}$/i.test( field.value ) ) {
				color.value = field.value;
			}
		} );
	} );

	// On a phone the open tab may be out of sight.
	const tab = document.querySelector( '.openplug .nav-tab-active' );
	if ( tab && tab.parentElement.scrollWidth > tab.parentElement.clientWidth ) {
		tab.parentElement.scrollLeft += tab.getBoundingClientRect().left - tab.parentElement.getBoundingClientRect().left - 16;
	}

	// The line slides to the tab one clicks, while the page arrives.
	const open = ( next ) => {
		const now = document.querySelector( '.openplug .nav-tab-active' );
		if ( ! now || now === next ) {
			return;
		}
		const from = now.getBoundingClientRect();
		const to = next.getBoundingClientRect();
		now.classList.remove( 'nav-tab-active' );
		next.classList.add( 'nav-tab-active' );
		if ( ! window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) {
			next.animate(
				[ { transform: `translateX(${ from.left - to.left }px) scaleX(${ ( from.width - 16 ) / ( to.width - 16 ) })` }, { transform: 'none' } ],
				{ duration: 220, easing: 'cubic-bezier(0.22, 1, 0.36, 1)', pseudoElement: '::after' }
			);
		}
	};
	if ( tab ) {
		tab.parentElement.addEventListener( 'click', ( event ) => {
			const next = event.target.closest( '.nav-tab' );
			const elsewhere = event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey;
			// With something to save the browser asks first, and one may stay.
			if ( next && ! elsewhere && ! event.defaultPrevented && ! document.querySelector( '.openplug-save.is-needed:not(.openplug-chosen-rows)' ) ) {
				open( next );
			}
		} );
		// Back, with the button of the browser: the page is as it was left.
		window.addEventListener( 'pageshow', ( event ) => event.persisted && open( tab ) );
	}

	// Pictures, from the Media Library.
	document.querySelectorAll( '[data-openplug-image]' ).forEach( ( box ) => {
		const field = box.querySelector( 'input' );
		const look = box.querySelector( '.openplug-image-look' );
		const remove = box.querySelector( '[data-openplug-remove]' );
		const set = ( id, address ) => {
			field.value = id;
			look.replaceChildren( ...( address ? [ make( 'img', { src: address, alt: '' } ) ] : [] ) );
			remove.hidden = ! id;
			field.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		};
		box.querySelector( '[data-openplug-choose]' ).addEventListener( 'click', () => {
			const frame = window.wp.media( { title: words.choose, multiple: false, library: { type: 'image' } } );
			frame.on( 'select', () => {
				const picture = frame.state().get( 'selection' ).first().toJSON();
				set( picture.id, ( picture.sizes?.medium || picture ).url );
			} );
			frame.open();
		} );
		remove.addEventListener( 'click', () => set( '', '' ) );
		// "Discard": the browser does not take a hidden field back by itself.
		const first = [ field.value, look.querySelector( 'img' )?.src ];
		field.form?.addEventListener( 'reset', () => set( ...first ) );
	} );

	// Many settings: an index that follows the page, and a search.
	const index = document.querySelector( '.openplug-index' );
	if ( index ) {
		const links = [ ...index.querySelectorAll( 'a' ) ];
		const groups = links.map( ( link ) => document.querySelector( link.hash ) );
		const watcher = new IntersectionObserver( () => {
			const seen = groups.findIndex( ( group ) => group.getBoundingClientRect().bottom > 120 );
			links.forEach( ( link, place ) => place === seen ? link.setAttribute( 'aria-current', 'true' ) : link.removeAttribute( 'aria-current' ) );
		}, { threshold: [ 0, 0.25, 0.5, 0.75, 1 ] } );
		groups.forEach( ( group ) => watcher.observe( group ) );
		links.forEach( ( link, place ) => link.addEventListener( 'click', () => groups[ place ].matches( 'details' ) && ( groups[ place ].open = true ) ) );

		const none = make( 'p', { className: 'openplug-none', textContent: words.nothing, hidden: true } );
		index.querySelector( 'ul' ).before( none );
		index.querySelector( 'input' ).addEventListener( 'input', ( event ) => {
			const wanted = event.target.value.trim().toLowerCase().split( /\s+/ ).filter( Boolean );
			const has = ( element ) => wanted.every( ( word ) => element.textContent.toLowerCase().includes( word ) );
			let found = 0;
			groups.forEach( ( group, place ) => {
				const rows = [ ...group.querySelectorAll( '.form-table > tbody > tr' ) ];
				const whole = has( group.querySelector( '.openplug-head' ) );
				rows.forEach( ( row ) => row.classList.toggle( 'openplug-out', wanted.length > 0 && ! whole && ! has( row ) ) );
				const some = ! wanted.length || whole || rows.some( has );
				group.classList.toggle( 'openplug-out', ! some );
				links[ place ].parentElement.classList.toggle( 'openplug-out', ! some );
				if ( group.matches( 'details' ) && wanted.length && some ) {
					group.open = true;
				}
				found += some ? 1 : 0;
			} );
			none.hidden = found > 0;
		} );
	}
	// Pills stay on one line: those that do not fit wait under More. The one chosen is always in sight.
	const wide = window.matchMedia( '(min-width: 783px)' );
	document.querySelectorAll( 'ul.openplug-pills' ).forEach( ( list ) => {
		const pills = [ ...list.children ];
		const menu = make( 'ul', { className: 'openplug-menu-list' } );
		const more = make( 'li', {}, make( 'details', { className: 'openplug-menu' }, make( 'summary', { className: 'openplug-pill', textContent: words.more } ), menu ) );
		const fold = () => {
			more.remove();
			list.append( ...pills );
			const lines = () => list.lastElementChild.offsetTop > list.firstElementChild.offsetTop + 4;
			if ( ! wide.matches || ! list.offsetWidth || ! lines() ) {
				return;
			}
			list.append( more );
			menu.replaceChildren();
			const rest = pills.filter( ( pill ) => ! pill.querySelector( '[aria-current]' ) );
			while ( rest.length > 1 && lines() ) {
				menu.prepend( rest.pop() );
			}
		};
		if ( pills.length > 3 ) {
			fold();
			let width = list.offsetWidth;
			new ResizeObserver( () => {
				if ( width !== list.offsetWidth ) {
					width = list.offsetWidth;
					fold();
				}
			} ).observe( list );
		}
	} );
	// The choices above a list are followed at once, without a button to press.
	document.addEventListener( 'change', ( event ) => event.target.matches( 'form.openplug-search select' ) && event.target.form.requestSubmit() );
	// A menu opens towards the side where there is room.
	document.addEventListener( 'toggle', ( event ) => {
		const list = event.target.matches?.( '.openplug-menu[open]' ) && event.target.querySelector( '.openplug-menu-list' );
		if ( list ) {
			list.classList.remove( 'is-from-left' );
			list.classList.toggle( 'is-from-left', list.getBoundingClientRect().left < event.target.closest( '.openplug' ).getBoundingClientRect().left );
		}
	}, true );
	// A menu closes when one goes elsewhere.
	document.addEventListener( 'click', ( event ) => document.querySelectorAll( '.openplug-menu[open]' ).forEach( ( menu ) => {
		menu.open = menu.contains( event.target );
	} ) );
	document.addEventListener( 'keydown', ( event ) => {
		const menu = event.target.closest?.( '.openplug-menu[open]' );
		if ( menu && event.key === 'Escape' ) {
			menu.open = false;
			menu.querySelector( 'summary' ).focus();
		} else if ( menu && [ 'ArrowDown', 'ArrowUp' ].includes( event.key ) ) {
			event.preventDefault();
			const items = [ ...menu.querySelectorAll( '.openplug-menu-list :is(a, button)' ) ];
			const at = items.indexOf( document.activeElement ) + ( event.key === 'ArrowDown' ? 1 : -1 );
			items[ ( at + items.length ) % items.length ]?.focus();
		}
	} );
	// An address that names a group opens it.
	const arrive = () => {
		const group = /^#openplug-/.test( location.hash ) && document.getElementById( location.hash.slice( 1 ) );
		if ( group ) {
			( group.closest( 'details' ) || group ).open = true;
			group.scrollIntoView();
		}
	};
	window.addEventListener( 'hashchange', arrive );
	arrive();

	// Copies from other plugins, some seconds at a time, until nothing is left.
	document.querySelectorAll( '[data-openplug-move]' ).forEach( ( form ) => {
		const data = JSON.parse( form.dataset.openplugMove );
		const says = form.querySelector( '[role="status"]' );
		form.addEventListener( 'submit', async ( event ) => {
			event.preventDefault();
			document.querySelectorAll( '[data-openplug-move] button' ).forEach( ( button ) => {
				button.disabled = true;
			} );
			says.textContent = data.busy;
			for ( let failures = 0; failures < 4; ) {
				try {
					const answer = await ( await fetch( data.url, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams( { action: 'openplug_move_step', _wpnonce: data.nonce, on: data.id } ) } ) ).json();
					if ( ! answer.success ) {
						throw new Error();
					}
					if ( answer.data.done ) {
						location.reload();
						return;
					}
					failures = 0;
				} catch ( error ) {
					failures++;
					await new Promise( ( resolve ) => setTimeout( resolve, 2000 * failures ) );
				}
			}
			says.textContent = data.lost;
		} );
	} );
} )();
