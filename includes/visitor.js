/**
 * Shows how far the look at the pages of the site is, and carries it on while the page is open.
 *
 * To start it from another button: box.dispatchEvent( new Event( 'openplug-visit' ) ).
 *
 * Shared by the OpenPlugWP plugins: edit sdk/ui/visitor.js, not the copies.
 */
document.querySelectorAll( '[data-openplug-visitor]' ).forEach( ( box ) => {
	const data = JSON.parse( box.dataset.openplugVisitor );
	const progress = box.querySelector( '.openplug-visitor-progress' );
	const bar = box.querySelector( 'progress' );
	const text = box.querySelector( '[role="status"]' );
	const start = box.querySelector( '[value="start"]' );
	const stop = box.querySelector( '[value="stop"]' );
	let failures = 0;
	let stopped = false;

	const ask = async ( what ) => {
		const response = await fetch( data.url, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams( { action: data.action, _ajax_nonce: data.nonce, what } ) } );
		const answer = await response.json();
		if ( ! answer.success ) {
			throw new Error();
		}
		return answer.data;
	};

	const go = async ( what ) => {
		if ( stopped ) {
			return;
		}
		progress.hidden = false;
		if ( start ) {
			start.hidden = true;
		}
		try {
			const now = await ask( what );
			failures = 0;
			bar.max = Math.max( 1, now.total );
			bar.value = now.done;
			text.textContent = now.message;
			if ( now.state !== 'running' ) {
				if ( ! stopped ) {
					location.reload();
				}
				return;
			}
			setTimeout( () => go( 'step' ), now.pause );
		} catch ( error ) {
			// A slow server may drop one step: the next one goes on from the same page.
			if ( ++failures < 5 ) {
				setTimeout( () => go( failures > 0 && what === 'start' ? 'start' : 'step' ), 2000 * failures );
			} else {
				text.textContent = data.lost;
			}
		}
	};

	box.addEventListener( 'openplug-visit', () => go( 'start' ) );
	if ( start ) {
		start.addEventListener( 'click', ( event ) => {
			event.preventDefault();
			go( 'start' );
			stop.focus();
		} );
	}
	stop.addEventListener( 'click', async ( event ) => {
		event.preventDefault();
		stopped = true;
		stop.disabled = true;
		try {
			await ask( 'stop' );
		} catch ( error ) {
			// The page says how things are, once loaded again.
		}
		location.reload();
	} );
	if ( data.state === 'running' ) {
		go( 'step' );
	}
} );
