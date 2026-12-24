/* The Dashboard: choosing pages, doing the same thing for all of them, and following how it goes. */
( () => {
	const form = document.getElementById( 'openplug-bulk-form' );
	if ( form ) {
		const boxes = [ ...document.querySelectorAll( 'input[name="ids[]"][form="openplug-bulk-form"]' ) ];
		const here = form.querySelector( '.openplug-bulk-here' );
		const everything = form.elements.everything;
		const said = form.querySelector( '.openplug-bulk-count' );
		const what = form.elements.what;
		const button = form.querySelector( '.openplug-bulk-go button' );
		const count = () => {
			const all = Boolean( everything?.checked );
			const chosen = boxes.filter( ( box ) => box.checked ).length;
			boxes.forEach( ( box ) => {
				box.disabled = all;
				box.closest( 'tr' ).classList.toggle( 'is-chosen', all || box.checked );
			} );
			here.disabled = all;
			here.checked = chosen > 0 && chosen === boxes.length;
			here.indeterminate = chosen > 0 && chosen < boxes.length;
			form.classList.toggle( 'is-empty', ! all && ! chosen );
			said.textContent = chosen && ! all ? said.dataset.words.replace( '%s', () => chosen.toLocaleString() ) : '';
		};
		here.addEventListener( 'change', () => {
			boxes.forEach( ( box ) => ( box.checked = here.checked ) );
			count();
		} );
		everything?.addEventListener( 'change', count );
		boxes.forEach( ( box ) => box.addEventListener( 'change', count ) );

		// Only the choices that matter for what is to be done.
		const languages = form.querySelector( '.openplug-bulk-languages' );
		const fit = () => {
			const option = what.selectedOptions[ 0 ];
			form.querySelectorAll( '.openplug-bulk-more' ).forEach( ( part ) => ( part.hidden = ! part.dataset.for.split( ' ' ).includes( what.value ) ) );
			if ( languages ) {
				languages.hidden = option.dataset.languages === '0';
			}
			if ( option.dataset.ask ) {
				button.dataset.openplugConfirm = option.dataset.ask;
				button.dataset.openplugYes = option.textContent;
			} else {
				delete button.dataset.openplugConfirm;
				delete button.dataset.openplugYes;
			}
		};
		what.addEventListener( 'change', fit );
		count();
		fit();
	}


	// What was asked for many pages goes on while this page is open.
	const bulk = document.getElementById( 'openplug-bulk' );
	if ( bulk?.dataset.running === '1' ) {
		const go = async () => {
			let wait = 5000;
			try {
				const answer = await ( await fetch( window.openplugList.bulk, { method: 'POST', credentials: 'same-origin' } ) ).json();
				if ( answer.success ) {
					if ( ! answer.data.running ) {
						// The numbers of the page are old now. The report is printed again with them.
						window.location.reload();
						return;
					}
					if ( ! bulk.contains( document.activeElement ) ) {
						bulk.innerHTML = answer.data.html;
					}
					wait = 300;
				}
			} catch ( error ) {} // The site does not answer: we try again.
			setTimeout( go, wait );
		};
		go();
	}

	// A link to a closed part of the page opens it.
	const open = () => {
		const part = window.location.hash.length > 1 && document.getElementById( window.location.hash.slice( 1 ) );
		if ( part && part.tagName === 'DETAILS' ) {
			part.open = true;
			part.scrollIntoView();
		}
	};
	window.addEventListener( 'hashchange', open );
	document.addEventListener( 'click', ( event ) => {
		if ( event.target.closest( 'a[href^="#"]' ) ) {
			setTimeout( open ); // Also when the address already ends like that.
		}
	} );
	open();
} )();
