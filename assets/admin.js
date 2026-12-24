/* Small comforts of our pages: finding a language or a text, and the site with the switcher as it is being chosen. */
( () => {
	// Finds in a list, by the words of each line.
	const find = ( field, lines, none ) => field && field.addEventListener( 'input', () => {
		const plain = ( text ) => text.toLowerCase().normalize( 'NFD' ).replace( /\p{M}/gu, '' );
		const wanted = plain( field.value ).split( /\s+/ ).filter( Boolean );
		let some = false;
		lines.forEach( ( line ) => {
			const words = plain( line.textContent );
			line.hidden = ! wanted.every( ( word ) => words.includes( word ) );
			some = some || ! line.hidden;
		} );
		none.hidden = some;
	} );
	document.querySelectorAll( '.openplug-picker' ).forEach( ( box ) => {
		const field = box.querySelector( '[type="search"]' );
		find( field, box.querySelectorAll( 'fieldset label' ), box.querySelector( '.openplug-none-found' ) );
		// Enter chooses the only one left, and does not send the form.
		field.addEventListener( 'keydown', ( event ) => {
			if ( event.key === 'Enter' ) {
				event.preventDefault();
				const left = [ ...box.querySelectorAll( 'fieldset label:not([hidden]) input' ) ];
				if ( left.length && field.value ) {
					left[ 0 ].checked = true;
					left[ 0 ].dispatchEvent( new Event( 'change', { bubbles: true } ) );
				}
			}
		} );
		// Those chosen stay in sight, also while looking for another.
		const chosen = document.createElement( 'p' );
		chosen.className = 'openplug-chosen';
		chosen.setAttribute( 'role', 'status' );
		box.prepend( chosen );
		const show = () => {
			chosen.replaceChildren( ...[ ...box.querySelectorAll( 'fieldset input:checked' ) ].map( ( input ) => {
				const button = document.createElement( 'button' );
				button.type = 'button';
				button.className = 'openplug-pill';
				button.setAttribute( 'aria-pressed', 'true' );
				button.textContent = `${ input.parentElement.querySelector( 'strong' ).textContent } ×`;
				button.onclick = () => {
					input.checked = false;
					show();
					field.focus();
				};
				return button;
			} ) );
		};
		box.addEventListener( 'change', show );
		show();
	} );
	// Asks the service to translate some texts. Says what goes there, and answers with the translations.
	const shared = window.openplugTranslations || {};
	const suggest = async ( id, to, texts, sure = false ) => {
		const words = shared.suggest;
		const size = texts.join( '' ).replace( /<\/?\d+\/?>/g, '' ).length;
		const question = words.ask.replace( '%1$s', () => texts.length.toLocaleString() ).replace( '%2$s', () => size.toLocaleString() );
		if ( ! sure && ! await window.openplug.ask( question, words.yes ) ) {
			return null;
		}
		const all = [];
		for ( let from = 0; from < texts.length; ) {
			// In pieces, so that long pages don't make one very long request.
			let until = from;
			let long = 0;
			while ( until < texts.length && until - from < 25 && ( until === from || long + texts[ until ].length < 10000 ) ) {
				long += texts[ until ].length;
				until += 1;
			}
			const body = new URLSearchParams( { action: 'openplug_translations_suggest', _wpnonce: words.nonce, id, to } );
			texts.slice( from, until ).forEach( ( text ) => body.append( 'texts[]', text ) );
			let answer;
			try {
				answer = await ( await fetch( words.url, { method: 'POST', credentials: 'same-origin', body } ) ).json();
			} catch ( error ) {
				answer = null;
			}
			if ( ! answer?.success ) {
				return { texts: all, wrong: answer?.data?.message || words.fail };
			}
			for ( let place = from; place < until; place++ ) {
				all[ place ] = answer.data.texts[ place - from ];
			}
			from = until;
		}
		return { texts: all };
	};
	if ( shared.suggest ) {
		window.openplugSuggest = suggest;
	}

	// The first version of many pages: this page goes on with it while it is open.
	const job = document.getElementById( 'openplug-job' );
	if ( job && job.dataset.running === '1' ) {
		const go = async () => {
			let wait = 5000;
			try {
				const answer = await ( await fetch( shared.job, { method: 'POST', credentials: 'same-origin' } ) ).json();
				if ( answer.success ) {
					if ( ! job.contains( document.activeElement ) || ! answer.data.running ) {
						job.innerHTML = answer.data.html;
					}
					if ( ! answer.data.running ) {
						return;
					}
					wait = answer.data.wait;
				}
			} catch ( error ) {} // The site does not answer: we try again.
			setTimeout( go, wait );
		};
		go();
	}

	// The site is as wide as a computer, made smaller to stay in the page.
	document.querySelectorAll( '.openplug-screen iframe' ).forEach( ( frame ) => {
		const fit = () => {
			const width = frame.parentElement.clientWidth;
			const real = Math.max( width, window.innerWidth < 782 ? 390 : 1100 );
			frame.style.width = `${ real }px`;
			frame.style.height = `${ frame.parentElement.clientHeight * real / width }px`;
			frame.style.transform = `scale(${ width / real })`;
		};
		new ResizeObserver( fit ).observe( frame.parentElement );
		const box = frame.parentElement;
		let loading = true;
		frame.addEventListener( 'load', () => ( loading = false ) );
		window.addEventListener( 'beforeunload', () => {
			// Chrome can crash when the window goes to another page while a page inside it is still loading.
			// It is taken away before, and put back if one stays.
			if ( loading ) {
				frame.remove();
				setTimeout( () => box.append( frame ), 5000 );
			}
		} );
		document.addEventListener( 'openplug-change', ( { detail } ) => {
			const url = new URL( frame.src );
			const before = url.href;
			[ 'place', 'look', 'location' ].forEach( ( key ) => {
				const value = detail.values( key )[ 0 ];
				url.searchParams.set( `openplug_${ key }`, key === 'location' && value === '0' ? '' : value );
			} );
			if ( url.href !== before ) {
				loading = true;
				frame.src = url.href;
				frame.closest( '.openplug-site-preview' ).querySelector( 'a' ).href = url.href;
			}
		} );
	} );
} )();
