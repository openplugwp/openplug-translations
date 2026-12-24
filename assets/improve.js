/*
 * "Improve translations". Reading and correcting go one sentence at a time, each saved on its own. Find and replace
 * looks at the whole site first, then changes what was chosen a few texts at a time. The page works without it too.
 */
( () => {
	const words = window.openplugImprove;
	const box = document.querySelector( '.openplug-improve' );
	if ( ! box ) {
		return;
	}
	const { say, make, grow, offer, pairOf, fill, go, breakLine } = window.openplugSentence;
	const { job, to } = box.dataset;
	const list = box.querySelector( '.openplug-found' );
	const more = box.querySelector( '.openplug-more' );
	const next = more.querySelector( 'a' );
	const looking = box.querySelector( '.openplug-looking' );
	const form = box.querySelector( 'form' );
	const about = { find: box.dataset.find || '', with: box.dataset.with || '', whole: box.dataset.whole || '', word: box.dataset.word || '' };
	const number = ( value ) => Number( value ).toLocaleString( document.documentElement.lang || undefined );

	/** Asks the site. Gives the answer, or throws an error whose text can be shown. */
	const ask = async ( what, data = {} ) => {
		const body = new FormData();
		Object.entries( { action: 'openplug_translations_improve', _wpnonce: words.nonce, to, what, ...data } ).forEach( ( [ name, value ] ) => body.append( name, value ) );
		let answer;
		try {
			answer = await ( await fetch( words.url, { method: 'POST', body, credentials: 'same-origin' } ) ).json();
		} catch ( error ) {
			throw new Error( words.failed );
		}
		if ( ! answer || ! answer.success ) {
			throw new Error( answer?.data?.message || words.failed );
		}
		return answer.data || {};
	};

	/** The next group, or what is found in the next few seconds. */
	const find = async () => {
		const found = await ask( 'find', { job, after: next.dataset.after, ...about } );
		const holder = make( 'div', { innerHTML: found.html } ); // Printed and escaped by the server.
		const first = holder.firstElementChild;
		const last = list.lastElementChild;
		if ( first && last && first.dataset.page === last.dataset.page ) {
			first.querySelector( 'h2' ).remove(); // The same page goes on.
			last.append( ...first.childNodes );
			first.remove();
		}
		list.append( ...holder.childNodes );
		next.dataset.after = found.after;
		next.dataset.done = found.done;
		next.dataset.total = found.total;
		more.hidden = ! found.after;
		return found;
	};
	const progress = () => ( looking.textContent = say( words.looking, number( next.dataset.done ), number( next.dataset.total ) ) );

	if ( job === 'replace' ) {
		const all = box.querySelector( '.openplug-all' );
		const chosen = box.querySelector( '.openplug-chosen' );
		const button = form.querySelector( '[type="submit"]' );
		const boxes = () => [ ...list.querySelectorAll( '[name^="items["]' ) ];
		let token = '';
		let ready = false;
		const refresh = () => {
			const every = boxes();
			const on = every.filter( ( one ) => one.checked ).length;
			chosen.textContent = say( words.chosen, number( on ), number( every.length ) );
			all.checked = on === every.length;
			all.indeterminate = on > 0 && on < every.length;
		};
		all.addEventListener( 'change', () => {
			boxes().forEach( ( one ) => ( one.checked = all.checked ) );
			refresh();
		} );
		list.addEventListener( 'change', refresh );

		const look = async () => {
			button.disabled = true;
			more.hidden = true;
			try {
				while ( next.dataset.after ) {
					progress();
					await find();
					more.hidden = true;
					refresh();
				}
				looking.textContent = '';
				ready = true;
				button.disabled = false;
				button.textContent = button.dataset.whole;
			} catch ( error ) {
				looking.textContent = error.message;
				more.hidden = false; // Pressed, it tries again.
			}
		};
		next.addEventListener( 'click', ( event ) => {
			event.preventDefault();
			look();
		} );

		const leaving = ( event ) => event.preventDefault();
		form.addEventListener( 'submit', async ( event ) => {
			event.preventDefault();
			const every = boxes().filter( ( one ) => ! one.disabled );
			const items = every.filter( ( one ) => one.checked );
			if ( ! ready || ( ! items.length && ! token ) ) {
				looking.textContent = ready ? words.nothing : looking.textContent;
				return;
			}
			const id = ( one ) => one.name.slice( 6, -1 );
			const leave = every.filter( ( one ) => ! one.checked ).map( id );
			const online = form.querySelector( '[name="online"]:checked' ).value;
			const total = boxes().filter( ( one ) => one.checked ).length;
			button.disabled = true;
			window.addEventListener( 'beforeunload', leaving );
			try {
				let wait = items;
				let first = true;
				while ( wait.length || first ) {
					looking.textContent = say( words.doing, number( total - wait.length ), number( total ) );
					const some = wait.slice( 0, 40 );
					const done = await ask( 'replace', { ...about, token, online, items: JSON.stringify( Object.fromEntries( some.map( ( one ) => [ id( one ), one.value ] ) ) ), leave: JSON.stringify( first ? leave : [] ) } );
					token = done.token;
					first = false;
					const left = new Set( done.left );
					some.forEach( ( one ) => ( one.disabled = ! left.has( id( one ) ) ) );
					wait = wait.filter( ( one ) => ! one.disabled );
				}
				looking.textContent = words.memory;
				let end;
				do {
					end = await ask( 'memory', { token } );
				} while ( end.more );
				window.removeEventListener( 'beforeunload', leaving );
				window.location.assign( end.url );
			} catch ( error ) {
				window.removeEventListener( 'beforeunload', leaving );
				looking.textContent = `${ error.message } ${ words.stopped }`;
				button.disabled = false;
			}
		} );
		refresh();
		look();
		return;
	}

	// ------------------------------------------------------------ Reading, and words not followed.
	let pairs = [];
	const isOpen = ( pair ) => ! pair.row.classList.contains( 'is-over' );
	const tell = ( pair, text, wrong = false ) => {
		pair.said.textContent = text;
		pair.said.classList.toggle( 'is-wrong', wrong );
	};
	const move = ( pair, step ) => {
		let place = pairs.indexOf( pair );
		do {
			place += step;
		} while ( pairs[ place ] && step > 0 && ! isOpen( pairs[ place ] ) );
		if ( pairs[ place ] ) {
			go( pairs[ place ], 60 );
		} else if ( step > 0 ) {
			looking.textContent = pairs.some( isOpen ) ? '' : words.finished;
			( more.hidden ? pair.focus : next ).focus();
		}
	};
	const label = ( pair ) => {
		const changed = pair.field.value.trim() !== pair.seen.trim();
		if ( job === 'words' || job === 'figures' ) {
			pair.save.disabled = ! changed;
		} else {
			pair.save.textContent = changed ? words.correct : words.approve;
		}
		return changed;
	};

	/** Every sentence of the page is read: it can go online. */
	const offerPage = ( pair, online ) => {
		const section = pair.row.closest( '.openplug-of-page' );
		section.querySelector( '.openplug-page-read' )?.remove();
		const said = make( 'span', { textContent: words.whole } );
		said.setAttribute( 'role', 'status' );
		const press = make( 'button', { type: 'button', className: 'button', textContent: online ? words.update : words.publish } );
		press.addEventListener( 'click', async () => {
			press.disabled = true;
			said.textContent = words.saving;
			try {
				const done = await ask( 'publish', { id: section.dataset.page } );
				said.textContent = done.message;
				press.remove();
			} catch ( error ) {
				said.textContent = error.message;
				press.disabled = false;
			}
		} );
		section.append( make( 'p', { className: 'openplug-page-read' }, said, ' ', press ) );
	};

	const save = async ( pair ) => {
		if ( pair.busy ) {
			return;
		}
		const text = pair.field.value;
		const was = pair.seen;
		pair.busy = true;
		tell( pair, words.saving );
		pair.row.classList.add( 'is-over' );
		move( pair, 1 ); // Who reads doesn't wait for the site.
		try {
			const done = await ask( 'save', { id: pair.row.dataset.id, text, seen: was } );
			if ( done.other !== undefined ) {
				pair.seen = done.other;
				fill( pair, done.other );
				pair.row.classList.remove( 'is-over' );
				tell( pair, words.other, true );
				return;
			}
			pair.seen = text;
			tell( pair, text.trim() === was.trim() ? words.read : words.saved );
			if ( done.whole ) {
				offerPage( pair, done.online );
			}
			if ( pair.field.value !== text ) {
				pair.row.classList.remove( 'is-over' ); // Written again in the meantime.
			}
		} catch ( error ) {
			pair.row.classList.remove( 'is-over' );
			tell( pair, error.message, true );
		} finally {
			pair.busy = false;
			label( pair );
		}
	};
	const fine = async ( pair ) => {
		tell( pair, words.saving );
		try {
			await ask( 'fine', { id: pair.row.dataset.id } );
			pair.row.classList.add( 'is-over' );
			tell( pair, words.fine );
			move( pair, 1 );
		} catch ( error ) {
			tell( pair, error.message, true );
		}
	};

	const begin = ( row ) => {
		const pair = pairOf( row );
		pair.seen = pair.field.value;
		pair.said = row.querySelector( '.openplug-row-said' );
		pair.save = row.querySelector( '.openplug-approve' );
		row.openplugReady = true;
		grow( pair.field );
		offer( pair );
		pair.field.addEventListener( 'input', () => {
			grow( pair.field );
			offer( pair );
			row.classList.remove( 'is-over' );
			tell( pair, '' );
			label( pair );
		} );
		pair.save.addEventListener( 'click', () => save( pair ) );
		row.querySelector( '.openplug-skip' )?.addEventListener( 'click', () => move( pair, 1 ) );
		row.querySelector( '.openplug-is-fine' )?.addEventListener( 'click', () => fine( pair ) );
		row.querySelector( '.openplug-better' )?.addEventListener( 'click', ( event ) => {
			fill( pair, event.target.dataset.text );
			go( pair, 60 );
		} );
		pair.focus.addEventListener( 'keydown', ( event ) => {
			if ( event.isComposing || event.ctrlKey || event.metaKey ) {
				return;
			}
			if ( event.key === 'Enter' && event.shiftKey ) {
				event.preventDefault();
				breakLine( pair );
			} else if ( event.key === 'Enter' ) {
				event.preventDefault();
				if ( label( pair ) || job === 'read' ) {
					save( pair );
				} else {
					move( pair, 1 );
				}
			} else if ( event.altKey && ( event.key === 'ArrowDown' || event.key === 'ArrowUp' ) ) {
				event.preventDefault();
				move( pair, event.key === 'ArrowDown' ? 1 : -1 );
			}
		} );
		return pair;
	};
	const start = () => {
		const fresh = [ ...list.querySelectorAll( '.openplug-pair' ) ].filter( ( row ) => ! row.openplugReady ).map( begin );
		pairs = pairs.concat( fresh );
		return fresh;
	};
	const look = async () => {
		next.setAttribute( 'aria-disabled', 'true' );
		try {
			let fresh = [];
			do {
				progress();
				await find();
				fresh = start();
			} while ( ! fresh.length && next.dataset.after );
			looking.textContent = '';
			if ( fresh.length ) {
				go( fresh[ 0 ], 60 );
			} else {
				looking.textContent = words.finished;
			}
		} catch ( error ) {
			looking.textContent = error.message;
		}
		next.removeAttribute( 'aria-disabled' );
	};
	next.addEventListener( 'click', ( event ) => {
		event.preventDefault();
		if ( ! next.hasAttribute( 'aria-disabled' ) ) {
			look();
		}
	} );
	form.addEventListener( 'submit', ( event ) => event.preventDefault() );
	window.addEventListener( 'beforeunload', ( event ) => {
		if ( pairs.some( ( pair ) => pair.busy || pair.field.value.trim() !== pair.seen.trim() ) ) {
			event.preventDefault();
		}
	} );
	if ( ! start().length && next.dataset.after ) {
		look();
	}
} )();
