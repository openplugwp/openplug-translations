/* The import goes on while its page is open. Without this file it goes on by itself, more slowly. */
( () => {
	const box = document.getElementById( 'openplug-import' );
	if ( box && box.dataset.running === '1' ) {
		let said = '';
		const go = async () => {
			let wait = 300;
			try {
				const answer = await ( await fetch( box.dataset.url, { method: 'POST', credentials: 'same-origin' } ) ).json();
				if ( ! answer.success || ! answer.data.running ) {
					window.location.reload();
					return;
				}
				if ( answer.data.html === said ) {
					wait = 3000; // Somebody else is on it, or it is a slow page.
				} else {
					said = answer.data.html;
					const fresh = document.createElement( 'div' );
					fresh.innerHTML = said;
					// The same elements stay, or a screen reader would not say the new words.
					const words = box.querySelector( '[role="status"]' );
					if ( words.textContent !== fresh.querySelector( '[role="status"]' ).textContent ) {
						words.textContent = fresh.querySelector( '[role="status"]' ).textContent;
					}
					box.querySelector( 'progress' ).value = fresh.querySelector( 'progress' ).value;
				}
			} catch ( error ) {
				wait = 5000; // The site does not answer: we try again.
			}
			setTimeout( go, wait );
		};
		go();
	}

	const find = document.getElementById( 'openplug-find-page' );
	if ( find ) {
		const labels = [ ...document.querySelectorAll( '.openplug-file-list label' ) ];
		find.addEventListener( 'input', () => {
			const words = find.value.trim().toLowerCase();
			labels.forEach( ( label ) => {
				label.hidden = ! label.textContent.toLowerCase().includes( words );
			} );
		} );
		find.addEventListener( 'keydown', ( event ) => {
			if ( event.key === 'Enter' ) {
				event.preventDefault(); // It would send the form.
			}
		} );
		// Who chooses a page wants those pages.
		document.querySelector( '.openplug-file-list' ).addEventListener( 'change', () => {
			document.querySelector( 'input[name="which"][value="chosen"]' ).checked = true;
		} );
	}
} )();
