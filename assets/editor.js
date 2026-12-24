/*
 * The editor of a translation. The form works without it; here it saves by itself, shows the page while one writes, and
 * brings what helps next to the sentence in use. The fields themselves are in sentence.js.
 */
( () => {
	const words = window.openplugEditor;
	const form = document.getElementById( 'openplug-work' );
	if ( ! form ) {
		return;
	}
	const { mark, say, make, plain, grow, offer, pairOf, fill, go, breakLine } = window.openplugSentence;
	const editor = document.querySelector( '.openplug-editor' );
	const button = editor.querySelector( '[name="publish"]' );
	const status = editor.querySelector( '.openplug-saved' );
	const said = editor.querySelector( '.openplug-said' );
	const page = editor.querySelector( '.openplug-page' );
	const frame = page.querySelector( 'iframe' );
	const look = editor.querySelector( '.openplug-look' );
	const back = editor.querySelector( '.openplug-not-online' );
	let online = form.querySelector( '.openplug-data' ).dataset.online === '1';
	const small = ( label, press, more = {} ) => make( 'button', { type: 'button', className: 'button-link openplug-tool', textContent: label, onclick: press, ...more } );

	const pairs = [ ...form.querySelectorAll( '.openplug-pair' ) ].map( ( row ) => {
		const pair = pairOf( row );
		return Object.assign( pair, {
			number: row.dataset.number === undefined ? null : Number( row.dataset.number ),
			checkbox: row.querySelector( '[type="checkbox"]' ),
			auto: row.classList.contains( 'is-auto' ), // Written by a machine, and nobody has read it yet.
			seen: pair.field.value, // What the site has, as far as this page knows.
			first: pair.field.value,
			wanted: JSON.parse( row.dataset.words || '[]' ),
			figures: JSON.parse( row.dataset.figures || '[]' ), // Numbers and emails of the original.
			limit: Number( row.dataset.limit || 0 ),
			print: pair.key.split( '-' )[ 0 ],
		} );
	} );
	const sentences = pairs.filter( ( pair ) => pair.number !== null );
	const pairOfField = ( field ) => pairs.find( ( pair ) => pair.field === field );

	// ------------------------------------------------------------ The page, next to the texts.
	const html = ( pair, text ) => window.openplugPlaces.html( text, pair.marks );
	let ready = false;
	let scrolled = 0;
	const origin = new URL( frame.dataset.src ).origin;
	const tell = ( message ) => ready && frame.contentWindow.postMessage( { openplug: true, ...message }, origin );
	const show = ( pair ) => {
		const text = pair.field.value.trim() ? pair.field.value : pair.original;
		tell( { number: pair.number, html: html( pair, text ), text: plain( text ), fresh: ! pair.field.value.trim() } );
	};
	const lookAt = ( pair ) => pair.number !== null && tell( { number: pair.number, look: true } );
	let waited;
	const load = () => {
		ready = false;
		clearTimeout( waited );
		waited = setTimeout( () => ready || page.classList.contains( 'is-broken' ) || broken(), 12000 );
		frame.src = frame.dataset.src;
	};
	const broken = () => {
		page.classList.add( 'is-broken' );
		page.append( make( 'p', { className: 'openplug-no-page', textContent: words.noPreview } ) );
	};
	window.addEventListener( 'message', ( { data, origin: from, source } ) => {
		if ( ! source || source !== frame.contentWindow || from !== origin || ! data?.openplug ) {
			return;
		}
		if ( data.ready ) {
			ready = true;
			page.classList.remove( 'is-broken' );
			page.querySelector( '.openplug-no-page' )?.remove();
			sentences.forEach( ( pair ) => ( ! pair.field.value.trim() || pair.typed ) && show( pair ) );
			tell( { scroll: scrolled } );
			const now = sentences.find( ( pair ) => pair.row.contains( document.activeElement ) );
			now && lookAt( now );
		}
		if ( data.scrolled !== undefined ) {
			scrolled = data.scrolled;
		}
		if ( data.pressed !== undefined ) {
			const pair = sentences.find( ( one ) => one.number === data.pressed );
			if ( pair ) {
				seePage( false );
				reach( pair );
			}
		}
		if ( data.other && words.otherUrl ) {
			tellPage( 'warning', say( words.other, data.other ), [ make( 'a', { className: 'button', href: words.otherUrl + encodeURIComponent( data.other ), target: '_blank', textContent: words.find } ) ] );
		}
	} );
	const seePage = ( open ) => {
		editor.classList.toggle( 'is-page', open );
		look.setAttribute( 'aria-pressed', String( open ) );
		look.textContent = open ? words.texts : words.preview;
	};
	look.addEventListener( 'click', () => seePage( ! editor.classList.contains( 'is-page' ) ) );

	/** Says something at the top of the texts, with the buttons to go on. */
	const tellPage = ( kind, text, buttons ) => {
		seePage( false );
		said.className = `openplug-said is-${ kind }`;
		said.hidden = false;
		said.replaceChildren( make( 'p', { textContent: text } ), make( 'div', { className: 'openplug-said-buttons' }, ...buttons ) );
		window.scrollTo( { top: 0, behavior: 'instant' } );
		said.focus( { preventScroll: true } );
	};

	// ------------------------------------------------------------ How far one is.
	const line = editor.querySelector( '.openplug-count-line' );
	const hint = editor.querySelector( '.openplug-hint' );
	const filler = editor.querySelector( '.openplug-fill' );
	const isEmpty = ( pair ) => ! pair.field.value.trim();
	const refresh = ( pair ) => {
		const text = pair.field.value.trim();
		const changed = text && pair.row.classList.contains( 'was-changed' ) && ! pair.typed && ! pair.checkbox?.checked;
		pair.row.classList.toggle( 'is-new', ! text );
		pair.row.classList.toggle( 'is-auto', Boolean( text && pair.auto ) );
		pair.row.classList.toggle( 'is-changed', Boolean( changed ) );
		pair.row.classList.toggle( 'is-done', Boolean( text && ! changed && ! pair.auto ) );
		offer( pair );
		warn( pair );
		measure( pair );
	};
	const isToDo = ( pair ) => pair.number === null ? isEmpty( pair ) && pair.name.startsWith( 'terms[' ) : pair.clash !== undefined || ! pair.row.classList.contains( 'is-done' );
	const count = () => {
		if ( ! line ) {
			return;
		}
		const done = sentences.filter( ( pair ) => pair.row.classList.contains( 'is-done' ) ).length;
		const unread = sentences.filter( ( pair ) => pair.row.classList.contains( 'is-auto' ) ).length;
		const empty = sentences.filter( isEmpty ).length;
		line.querySelector( 'progress' ).value = done;
		line.querySelector( '.openplug-done-count' ).textContent = unread ? say( words.countRead, done, sentences.length, unread ) : say( words.count, done, sentences.length );
		hint.textContent = done === sentences.length && ! online ? words.whole : words.hint;
		if ( filler && ! filler.disabled ) {
			filler.hidden = ! empty;
			filler.textContent = say( words.fill, empty );
		}
	};
	/** Numbers and emails of the original that are not in the translation: as lost_figures() in memory.php. */
	const zeros = [ 0xFF10, 0x0E50, 0x09E6, 0x0966, 0x06F0, 0x0660 ];
	const compare = ( pair ) => {
		const note = pair.row.querySelector( '.openplug-figures' );
		if ( ! note ) {
			return;
		}
		const text = plain( pair.field.value ).replace( /\p{Nd}/gu, ( digit ) => {
			const code = digit.codePointAt( 0 );
			const zero = zeros.find( ( one ) => code >= one && code <= one + 9 );
			return zero ? String( code - zero ) : digit;
		} );
		let lost = [];
		if ( text.trim() && ! ( pair.row.dataset.same && pair.field.value === pair.first ) ) {
			const all = text.match( /\d{1,3}(?:[ \u00A0\u202F\u2009]\d{3})+(?!\d)(?:[.,]\d+)?|\d+(?:[.,:/'’\u2013-]\d+)*/g ) || [];
			const digits = new Set( all.map( ( one ) => one.replace( /\D+/g, '' ) ) );
			const groups = new Set( all.flatMap( ( one ) => one.split( /\D+/ ).map( ( group ) => group.replace( /^0+(?=\d)/, '' ) ) ) );
			const small = text.toLowerCase();
			lost = pair.figures.filter( ( one ) => one.mail ? ! small.includes( one.mail ) : ! digits.has( one.digits ) && ! one.groups.every( ( group ) => groups.has( group ) ) );
		}
		note.textContent = lost.length ? say( words.figures, lost.map( ( one ) => `“${ one.shown }”` ).join( ', ' ) ) : '';
	};
	/** Words of the glossary that are not in the translation. */
	const warn = ( pair ) => {
		compare( pair );
		const note = pair.row.querySelector( '.openplug-forgotten:not(.openplug-figures)' );
		if ( ! note ) {
			return;
		}
		const text = plain( pair.field.value ).toLowerCase();
		const fine = ! text.trim() || ( pair.row.dataset.fine && pair.field.value === pair.first );
		const forgotten = fine ? [] : pair.wanted.filter( ( word ) => ! text.includes( word.toLowerCase() ) );
		note.textContent = forgotten.length ? say( words.forgotten, forgotten.map( ( word ) => `“${ word }”` ).join( ', ' ) ) : '';
	};
	/** How long a text for search engines is. */
	const measure = ( pair ) => {
		const note = pair.row.querySelector( '.openplug-long' );
		if ( note ) {
			const size = [ ...plain( pair.field.value ).trim() ].length;
			note.textContent = say( size > pair.limit ? words.tooLong : words.long, size, pair.limit );
			note.classList.toggle( 'is-wrong', size > pair.limit );
		}
	};

	// ------------------------------------------------------------ Going from one to the next.
	/** Goes to a sentence, also when the search was hiding it. */
	const reach = ( pair ) => {
		if ( pair.row.hidden ) {
			sift( true );
		}
		go( pair );
	};
	const place = ( pair ) => pairs.indexOf( pair );
	const current = () => pairs.find( ( pair ) => pair.row.contains( document.activeElement ) );
	const step = ( pair, way ) => {
		let at = place( pair ) + way;
		while ( pairs[ at ]?.row.hidden ) {
			at += way;
		}
		return pairs[ at ];
	};
	const nextToDo = () => {
		const at = place( current() );
		const next = [ ...pairs.slice( at + 1 ), ...pairs.slice( 0, Math.max( 0, at ) ) ].find( isToDo );
		if ( next ) {
			reach( next );
		} else {
			tellStatus( words.nothing );
			button.focus();
		}
	};
	/** A machine wrote it, a person read it, and it is right. */
	const approve = ( pair ) => {
		if ( pair.auto ) {
			pair.auto = false;
			refresh( pair );
			count();
			touch( pair.field );
		}
	};
	// The tools move from a sentence to another. Not while the mouse is down: what one is pressing would move away.
	let pressing = false;
	let later = null;
	const here = ( pair ) => {
		const move = () => pairs.forEach( ( other ) => other.row.classList.toggle( 'is-here', other === pair ) );
		if ( pressing ) {
			later = move;
		} else {
			move();
		}
	};
	window.addEventListener( 'pointerdown', () => ( pressing = true ), true );
	[ 'pointerup', 'pointercancel', 'dragend' ].forEach( ( name ) => window.addEventListener( name, () => {
		pressing = false;
		setTimeout( () => {
			later?.();
			later = null;
		} );
	}, true ) );
	pairs.forEach( ( pair ) => {
		pair.row.addEventListener( 'focusin', () => {
			equip( pair );
			here( pair );
		} );
		pair.focus.addEventListener( 'focus', () => {
			lookAt( pair );
			if ( isEmpty( pair ) && pair.number !== null ) {
				clearTimeout( pair.asking );
				pair.asking = setTimeout( () => pair.row.classList.contains( 'is-here' ) && isEmpty( pair ) && findSimilar( pair, true ), 700 );
			}
		} );
		pair.focus.addEventListener( 'keydown', ( event ) => {
			if ( event.key !== 'Enter' || event.isComposing || event.ctrlKey || event.metaKey || event.altKey ) {
				return;
			}
			event.preventDefault();
			if ( event.shiftKey && pair.focus.tagName !== 'INPUT' ) {
				breakLine( pair );
				return;
			}
			approve( pair );
			const next = step( pair, 1 );
			next ? go( next ) : button.focus();
		} );
	} );
	form.addEventListener( 'keydown', ( event ) => {
		if ( event.isComposing ) {
			return;
		}
		const pair = current();
		const alt = event.altKey && ! event.ctrlKey && ! event.metaKey;
		const press = ( name ) => pair?.row.querySelector( name )?.click();
		let known = true;
		if ( event.key === 'Enter' && ( event.ctrlKey || event.metaKey ) ) {
			button.click();
		} else if ( alt && event.key === 'ArrowDown' ) {
			nextToDo();
		} else if ( alt && event.key === 'ArrowUp' && pair ) {
			const before = step( pair, -1 );
			before && go( before );
		} else if ( alt && event.shiftKey && event.code === 'KeyC' ) {
			press( '.openplug-copy-original:not(.openplug-suggest)' );
		} else if ( alt && event.shiftKey && event.code === 'KeyT' ) {
			press( '.openplug-suggest' );
		} else {
			known = false;
		}
		known && event.preventDefault();
	} );
	editor.querySelector( '.openplug-next-to-do' )?.addEventListener( 'click', nextToDo );

	// Looking for words in the page, and leaving out what is done.
	const search = editor.querySelector( '.openplug-find' );
	const only = editor.querySelector( '.openplug-only' );
	const none = editor.querySelector( '.openplug-none-found' );
	const sift = ( all = false ) => {
		if ( ! search ) {
			return;
		}
		if ( all ) {
			search.value = '';
			only.setAttribute( 'aria-pressed', 'false' );
		}
		const simple = ( text ) => plain( text ).toLowerCase().normalize( 'NFD' ).replace( /\p{M}/gu, '' );
		const wanted = simple( search.value ).split( /\s+/ ).filter( Boolean );
		const todo = only.getAttribute( 'aria-pressed' ) === 'true';
		pairs.forEach( ( pair ) => {
			const text = simple( `${ pair.original || pair.row.querySelector( '.openplug-original-text' ).textContent } ${ pair.field.value }` );
			pair.row.hidden = ( todo && ! isToDo( pair ) ) || ! wanted.every( ( word ) => text.includes( word ) );
		} );
		form.querySelectorAll( '.openplug-group' ).forEach( ( group ) => {
			const rows = [ ...group.querySelectorAll( '.openplug-pair' ) ];
			const some = rows.some( ( row ) => ! row.hidden );
			group.hidden = ( wanted.length > 0 || todo ) && ! some;
			if ( wanted.length && some && group.matches( 'details' ) ) {
				group.open = true;
			}
		} );
		none.hidden = pairs.some( ( pair ) => ! pair.row.hidden );
		growAll();
	};
	search?.addEventListener( 'input', () => sift() );
	search?.addEventListener( 'keydown', ( event ) => {
		if ( event.key === 'Enter' ) {
			event.preventDefault(); // It does not send the form.
			const found = pairs.find( ( pair ) => ! pair.row.hidden );
			found && go( found );
		}
	} );
	only?.addEventListener( 'click', () => {
		only.setAttribute( 'aria-pressed', String( only.getAttribute( 'aria-pressed' ) !== 'true' ) );
		sift();
	} );

	// ------------------------------------------------------------ Saving by itself.
	const slug = form.elements.slug;
	const dirty = new Set();
	const left = new Set(); // Texts of every page whose field one has left: only then they are finished.
	let busy = null;
	let timer = null;
	let failed = false;
	const tellStatus = ( text, ...more ) => {
		status.classList.toggle( 'is-wrong', failed );
		status.replaceChildren( text, ...more );
	};
	const plan = ( wait = 1200 ) => {
		clearTimeout( timer );
		timer = setTimeout( () => save(), wait );
	};
	const isLine = ( field ) => /^(?:terms|site)\[/.test( field.name );
	const nameOf = ( field ) => field.type === 'checkbox' ? `checked[${ field.value }]` : field.name;
	const valueOf = ( field ) => field.type === 'checkbox' ? field.checked : field.value;
	const touch = ( field ) => {
		dirty.add( field );
		if ( field === slug && online ) {
			tellStatus( words.address ); // The address of a page that is online changes only on purpose.
			return;
		}
		if ( isLine( field ) ) {
			left.delete( field );
			tellStatus( words.leave );
			return;
		}
		plan();
	};
	const isDue = ( field, publish ) => {
		if ( pairOfField( field )?.clash !== undefined ) {
			return false; // It waits for a choice.
		}
		return publish || ( field === slug ? ! online : ! isLine( field ) || left.has( field ) );
	};
	const pack = ( fields ) => {
		const work = { texts: {}, terms: {}, site: {}, notes: {}, seen: {}, auto: [], checked: [] };
		fields.forEach( ( field ) => {
			const pair = pairOfField( field );
			const parts = field.name.match( /^(\w+)\[(.*)\]$/ );
			if ( field === slug ) {
				work.slug = field.value;
			} else if ( field.type === 'checkbox' ) {
				field.checked && work.checked.push( field.value );
			} else if ( parts ) {
				work[ parts[ 1 ] ][ parts[ 2 ] ] = field.value;
			}
			if ( pair && pair.number !== null ) {
				work.seen[ pair.key ] = pair.seen;
				pair.auto && work.auto.push( pair.key );
			}
		} );
		return work;
	};
	/** Long pages go in pieces: a server can refuse a request that is too big. What every page shows goes alone. */
	const pieces = ( fields ) => {
		const all = [];
		const lines = fields.filter( isLine );
		lines.length && all.push( lines );
		let one = [];
		let size = 0;
		fields.filter( ( field ) => ! isLine( field ) ).forEach( ( field ) => {
			const long = field.value.length * 2;
			if ( one.length && ( one.length >= 100 || size + long > 200000 ) ) {
				all.push( one );
				one = [];
				size = 0;
			}
			one.push( field );
			size += long;
		} );
		one.length && all.push( one );
		return all;
	};
	/** Sends some fields. Answers null when the site can't be reached, and the line at the top says why. */
	const send = async ( fields, publish, again = true ) => {
		const sent = new Map( fields.map( ( field ) => [ field, valueOf( field ) ] ) );
		const body = new URLSearchParams( { action: 'openplug_translations_save', id: form.elements.id.value, to: form.elements.to.value, _wpnonce: form.elements._wpnonce.value, sent: JSON.stringify( { ...pack( fields ), publish } ) } );
		let answer;
		try {
			const response = await fetch( words.url, { method: 'POST', credentials: 'same-origin', body } );
			answer = await response.json();
			if ( response.status === 403 && answer.data && 'nonce' in answer.data ) {
				if ( answer.data.nonce && again ) {
					form.elements._wpnonce.value = answer.data.nonce;
					return send( fields, publish, false );
				}
				failed = true;
				tellStatus( words.out + ' ', make( 'a', { href: words.loginurl, target: '_blank', textContent: words.login } ) );
				plan( 15000 );
				return null;
			}
			if ( answer === 0 || ! answer.data ) {
				throw new Error();
			}
		} catch ( error ) {
			failed = true;
			tellStatus( words.offline + ' ', make( 'button', { type: 'button', className: 'button-link', textContent: words.again, onclick: () => publish ? button.click() : save() } ) );
			plan( 15000 );
			return null;
		}
		const saved = new Set( answer.data.saved || [] );
		const other = answer.data.other || {};
		sent.forEach( ( value, field ) => {
			const pair = pairOfField( field );
			if ( pair?.key && other[ pair.key ] !== undefined ) {
				clash( pair, other[ pair.key ] );
				return;
			}
			if ( ! saved.has( nameOf( field ) ) ) {
				answer.missed = true;
				return;
			}
			if ( valueOf( field ) === value ) {
				dirty.delete( field );
				left.delete( field );
			}
			if ( pair ) {
				pair.seen = value;
				pair.number !== null && value.trim() && twins( pair, value );
			}
		} );
		online = answer.data.online || false;
		button.textContent = online && ! button.dataset.handOver ? words.update : button.textContent; // Who can't publish hands the page over.
		if ( back && answer.data.waiting !== undefined ) {
			back.hidden = ! answer.data.waiting;
		}
		answer.data.here && presence( answer.data.here );
		return answer;
	};
	/** The same sentence twice on the page: once is enough, and the site has already written the other. */
	const twins = ( pair, text ) => sentences.forEach( ( other ) => {
		if ( other !== pair && other.print === pair.print && isEmpty( other ) && ! dirty.has( other.field ) ) {
			other.quiet = true;
			other.auto = pair.auto;
			fill( other, text );
			other.quiet = false;
			other.seen = text;
		}
	} );
	const save = async ( publish = false ) => {
		clearTimeout( timer );
		while ( busy ) {
			await busy; // One at a time, also when the automatic one and Publish were both waiting.
		}
		const fields = [ ...dirty ].filter( ( field ) => isDue( field, publish ) );
		if ( ! fields.length && ! publish ) {
			return null;
		}
		let free;
		busy = new Promise( ( done ) => ( free = done ) );
		failed = false;
		tellStatus( words.saving );
		let answer = null;
		let wrong = null;
		let everywhere = '';
		let missed = false;
		const work = pieces( fields.filter( ( field ) => ! publish || field !== slug ) );
		for ( const piece of work ) {
			answer = await send( piece, false );
			if ( ! answer ) {
				break;
			}
			if ( ! answer.success && ! answer.data.kept ) {
				wrong = answer;
			} else if ( isLine( piece[ 0 ] ) ) {
				everywhere = answer.data.everywhere || '';
				setTimeout( load, publish ? 800 : 0 ); // The menu is on the page too. After Publish one often goes on at once.
			}
			missed = missed || Boolean( answer.missed );
		}
		const choose = pairs.filter( ( pair ) => pair.clash !== undefined );
		if ( publish && ! failed && ! wrong && ! missed && ! choose.length ) {
			answer = await send( slug ? [ slug ] : [], true ); // Only now that every piece has arrived.
			wrong = answer && ! answer.success && ! answer.data.kept ? answer : null;
		}
		if ( wrong ) {
			failed = true;
			tellStatus( wrong.data.message || words.offline );
		} else if ( ! failed && answer ) {
			if ( choose.length ) {
				tellStatus( words.choose );
			} else if ( missed ) {
				failed = true;
				tellStatus( words.partly );
				plan( 15000 );
			} else {
				tellStatus( publish && answer.success ? '' : everywhere || ( online ? words.waiting : words.draft ) );
			}
			if ( slug && document.activeElement !== slug && ! dirty.has( slug ) ) {
				slug.value = answer.data.slug || slug.value;
			}
			if ( answer.data.stale ) {
				tellPage( 'warning', answer.data.message, [ make( 'a', { className: 'button', href: window.location.href, textContent: words.again } ) ] );
			}
		}
		count();
		busy = null;
		free();
		if ( ! failed && [ ...dirty ].some( ( field ) => isDue( field, false ) ) ) {
			plan();
		}
		return choose.length ? { choose } : wrong || ( failed ? null : answer );
	};
	form.addEventListener( 'input', ( event ) => {
		const pair = pairOfField( event.target );
		if ( pair ) {
			if ( ! pair.quiet ) {
				pair.typed = true;
				pair.auto = Boolean( pair.filling );
			}
			if ( ! pair.putting ) {
				pair.row.querySelector( '.openplug-replaced' )?.remove();
			}
			grow( pair.field );
			refresh( pair );
			count();
			if ( pair.number !== null ) {
				show( pair );
			}
			pair.quiet || touch( pair.field );
		} else if ( event.target === slug || event.target.name?.startsWith( 'notes[' ) ) {
			touch( event.target );
		}
	} );
	form.addEventListener( 'change', ( event ) => {
		const pair = pairs.find( ( one ) => one.checkbox === event.target );
		if ( pair ) {
			refresh( pair );
			count();
			event.target.checked ? touch( event.target ) : dirty.delete( event.target );
		}
	} );
	// What every page shows is saved when one leaves its field: never in the middle of a word. Another window is not leaving.
	form.addEventListener( 'focusout', ( event ) => {
		if ( dirty.has( event.target ) && isLine( event.target ) && document.hasFocus() ) {
			left.add( event.target );
			plan( 50 );
		}
	} );

	// ------------------------------------------------------------ The tools of the sentence in use.
	/** Puts another text in place of the one there is, with a way back. */
	const put = ( pair, text, machine = false ) => {
		const before = pair.field.value;
		const { auto, by } = pair;
		const write = ( what, unread ) => {
			pair.putting = true;
			pair.filling = unread;
			fill( pair, what );
			pair.filling = false;
			pair.putting = false;
		};
		if ( machine ) {
			pair.row.querySelector( '.openplug-auto-note' ).textContent = words.byService;
		}
		pair.row.querySelector( '.openplug-replaced' )?.remove();
		write( text, machine );
		if ( before.trim() && before !== text ) {
			const note = make( 'p', { className: 'openplug-replaced' }, words.replaced + ' ' );
			note.setAttribute( 'role', 'status' );
			note.append( make( 'button', { type: 'button', className: 'button-link', textContent: words.undo, onclick: () => {
				note.remove();
				pair.by = by;
				write( before, auto );
				go( pair );
			} } ) );
			pair.focus.after( note );
		}
	};
	const copy = ( pair ) => put( pair, pair.original );
	/** A sentence of another place: the links it had are not those of this one. */
	const fitting = ( pair, text ) => text.replace( mark, ( all, close, number ) => pair.marks[ number ] ? all : '' );
	/** Asks the site something about the page or a sentence. */
	const ask = async ( what, more = {}, again = true ) => {
		try {
			const response = await fetch( words.url, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams( { action: 'openplug_translations_ask', what, id: form.elements.id.value, to: form.elements.to.value, _wpnonce: form.elements._wpnonce.value, ...more } ) } );
			const answer = await response.json();
			if ( response.status === 403 && answer.data?.nonce && again ) {
				form.elements._wpnonce.value = answer.data.nonce;
				return ask( what, more, false );
			}
			return answer.success ? answer.data : null;
		} catch ( error ) {
			return null;
		}
	};
	const main = { lang: form.dataset.lang, dir: form.dataset.dir };
	const into = ( pair ) => ( { lang: pair.field.lang, dir: pair.field.dir } );
	/** Shows a list under a sentence, or closes it. */
	const drawer = ( pair, name, title, content ) => {
		pair.drawer?.remove();
		const same = pair.drawer?.dataset.name === name;
		pair.drawer = null;
		if ( same && ! content ) {
			return null;
		}
		const box = make( 'div', { className: 'openplug-drawer' }, make( 'strong', { textContent: title } ), ...( content || [] ) );
		box.dataset.name = name;
		pair.drawer = box;
		pair.tools.after( box );
		return box;
	};
	const lines = ( pair, list ) => make( 'ul', {}, ...list.map( ( { text, about, from } ) => make( 'li', {},
		make( 'div', {}, ...( from ? [ make( 'span', { ...main, className: 'openplug-soft', textContent: plain( from ) } ) ] : [] ), make( 'span', { ...into( pair ), textContent: text === '' ? words.nothingThere : plain( text ) } ), ...( about ? [ make( 'small', { textContent: about } ) ] : [] ) ),
		...( text === '' ? [] : [ make( 'button', { type: 'button', className: 'button button-small', textContent: words.use, onclick: () => {
			put( pair, fitting( pair, text ) );
			go( pair );
		} } ) ] ) ) ) );
	const findVersions = async ( pair ) => {
		const box = drawer( pair, 'versions', words.versions );
		if ( ! box ) {
			return;
		}
		const answer = await ask( 'versions', { key: pair.key } );
		const list = [];
		if ( answer?.online !== undefined && answer.online !== null && answer.online !== pair.field.value ) {
			list.push( { text: answer.online, about: words.visitors } );
		}
		( answer?.versions || [] ).forEach( ( { text, about } ) => text !== pair.field.value && list.push( { text, about } ) );
		box.append( list.length ? lines( pair, list ) : make( 'p', { textContent: answer ? words.noVersions : words.noAnswer } ) );
	};
	const findSimilar = async ( pair, quiet = false ) => {
		if ( quiet && ( pair.drawer || pair.similar ) ) {
			return;
		}
		const box = quiet ? null : drawer( pair, 'similar', words.similar );
		if ( ! quiet && ! box ) {
			return;
		}
		pair.similar = pair.similar || await ask( 'similar', { text: pair.original } );
		const found = ( pair.similar?.similar || [] ).map( ( one ) => ( { text: one.translation, from: one.original, about: say( words.alike, `${ one.likeness }%` ) } ) );
		if ( quiet ) {
			found.length && isEmpty( pair ) && ! pair.drawer && drawer( pair, 'similar', words.similar, [ lines( pair, found ) ] );
			return;
		}
		box.append( found.length ? lines( pair, found ) : make( 'p', { textContent: pair.similar ? words.noSimilar : words.noAnswer } ) );
	};
	const writeNote = ( pair ) => {
		const shown = pair.row.querySelector( '.openplug-note' );
		pair.note = pair.note || make( 'textarea', { name: `notes[${ pair.key }]`, rows: 2, maxLength: 500, value: shown?.dataset.note || '', className: 'openplug-note-field' } );
		pair.note.setAttribute( 'aria-label', words.noteFor );
		pair.note.oninput = () => {
			shown.dataset.note = pair.note.value;
			shown.textContent = pair.note.value.trim() ? say( words.noteIs, pair.note.value ) : '';
		};
		const box = drawer( pair, 'note', words.noteFor );
		if ( box ) {
			box.append( pair.note );
			pair.note.focus();
		}
	};
	const busyWord = window.openplugTranslations?.suggest?.busy;
	/** The first time a sentence is used, its tools arrive. */
	const equip = ( pair ) => {
		if ( pair.number === null || pair.tools ) {
			return;
		}
		pair.tools = make( 'div', { className: 'openplug-tools' } );
		pair.tools.append(
			small( words.right, () => {
				approve( pair );
				go( pair );
			}, { className: 'button-link openplug-tool openplug-approve' } ),
			small( words.copy, () => {
				copy( pair );
				go( pair );
			}, { className: 'button-link openplug-tool openplug-copy-original' } ),
			...( window.openplugSuggest && busyWord ? [ small( words.translate, ( event ) => suggestOne( pair, event.target ), { className: 'button-link openplug-tool openplug-copy-original openplug-suggest' } ) ] : [] ),
			small( words.similar, () => findSimilar( pair ) ),
			small( words.versions, () => findVersions( pair ) ),
			small( words.note, () => writeNote( pair ) )
		);
		pair.row.querySelector( '.openplug-aids' ).before( pair.tools );
	};
	form.addEventListener( 'click', ( event ) => {
		const pressed = event.target.closest( '.openplug-use-hint' );
		const pair = pressed && pairs.find( ( one ) => one.row.contains( pressed ) );
		if ( pair ) {
			put( pair, fitting( pair, pressed.dataset.text ) );
			go( pair );
		}
	} );
	/** Asks the service for some sentences, and writes what arrives as it would be typed. */
	const translate = async ( list, sure, stillFits ) => {
		const answer = await window.openplugSuggest( form.elements.id.value, form.elements.to.value, list.map( ( pair ) => pair.original ), sure );
		( answer?.texts || [] ).forEach( ( text, at ) => {
			if ( text && stillFits( list[ at ] ) ) {
				put( list[ at ], text, true );
			}
		} );
		if ( answer?.wrong ) {
			tellPage( 'bad', answer.wrong, [] );
		}
		return answer;
	};
	const suggestOne = async ( pair, pressed ) => {
		const label = pressed.textContent;
		const before = pair.field.value;
		pressed.disabled = true;
		pressed.textContent = busyWord;
		const answer = await translate( [ pair ], true, () => pair.field.value === before );
		pressed.disabled = false;
		pressed.textContent = label;
		if ( answer && ! answer.wrong ) {
			go( pair );
		}
	};
	filler?.addEventListener( 'click', async () => {
		const empty = sentences.filter( isEmpty );
		filler.disabled = true;
		filler.textContent = busyWord;
		const answer = await translate( empty, false, isEmpty );
		filler.disabled = false;
		count();
		if ( answer && ! answer.wrong && empty.length ) {
			reach( empty[ 0 ] );
		}
	} );

	// ------------------------------------------------------------ Two people on the same page.
	const others = editor.querySelector( '.openplug-here' );
	let people = [];
	const presence = ( names ) => {
		const text = names.length ? say( words.here, names.join( ', ' ) ) : '';
		people = names;
		if ( others.textContent !== text ) {
			others.textContent = text;
		}
	};
	/** Somebody else changed the same sentence: neither of the two is lost, and the person chooses. */
	const clash = ( pair, theirs ) => {
		if ( theirs === pair.field.value || sentences.some( ( other ) => other !== pair && other.print === pair.print && other.seen === theirs ) ) {
			pair.seen = theirs; // It was the same text, or ours, written by the site for the same sentence.
			return;
		}
		pair.clash = theirs;
		pair.row.querySelector( '.openplug-clash' )?.remove();
		const decide = ( mine ) => {
			box.remove();
			delete pair.clash;
			pair.seen = theirs;
			if ( mine ) {
				touch( pair.field );
			} else {
				dirty.delete( pair.field );
				put( pair, theirs );
			}
			go( pair );
		};
		const box = make( 'div', { className: 'openplug-clash' },
			make( 'p', { textContent: people.length === 1 ? say( words.clashOf, people[ 0 ] ) : words.clash } ),
			make( 'p', { ...into( pair ), className: 'openplug-theirs', textContent: plain( theirs ) } ),
			make( 'button', { type: 'button', className: 'button', textContent: words.theirs, onclick: () => decide( false ) } ), ' ',
			make( 'button', { type: 'button', className: 'button', textContent: words.mine, onclick: () => decide( true ) } )
		);
		box.setAttribute( 'role', 'group' );
		box.setAttribute( 'aria-label', words.choose );
		( pair.offers || pair.focus ).after( box );
	};
	const knock = async () => {
		if ( ! document.hidden ) {
			const answer = await ask( 'here' );
			answer?.here && presence( answer.here );
		}
	};
	setInterval( knock, 40000 );
	knock();
	window.addEventListener( 'pagehide', () => navigator.sendBeacon?.( words.url, new URLSearchParams( { action: 'openplug_translations_ask', what: 'gone', id: form.elements.id.value, to: form.elements.to.value, _wpnonce: form.elements._wpnonce.value } ) ) );

	window.addEventListener( 'online', () => failed && save() );
	window.addEventListener( 'beforeunload', ( event ) => {
		if ( dirty.size ) {
			save();
			event.preventDefault();
		} else if ( ! ready ) {
			frame.remove(); // Chrome can crash when the window goes to another page while this one is still loading.
		}
	} );
	document.addEventListener( 'visibilitychange', () => document.hidden && dirty.size && ! busy && save() );
	// What waits is given up: nothing of it is saved again on the way.
	back?.querySelector( 'form' ).addEventListener( 'submit', () => {
		clearTimeout( timer );
		dirty.clear();
	} );
	// The other forms of this page leave it: first what was typed.
	const unsaved = () => busy || [ ...dirty ].some( ( field ) => field !== slug || ! online );
	editor.querySelectorAll( '[data-openplug-after-saving]' ).forEach( ( box ) => box.addEventListener( 'submit', async ( event ) => {
		if ( ! unsaved() ) {
			return;
		}
		const { target, submitter } = event;
		event.preventDefault();
		pairs.forEach( ( pair ) => left.add( pair.field ) );
		await save();
		if ( ! unsaved() ) {
			target.requestSubmit( submitter );
		} else if ( ! failed ) {
			tellPage( 'warning', words.choose, [] );
		}
	} ) );

	// Another file or picture for this language, from the Media Library.
	editor.querySelectorAll( '.openplug-choose-file' ).forEach( ( choose ) => {
		choose.hidden = ! window.wp?.media;
		choose.addEventListener( 'click', () => {
			const library = window.wp.media( { title: words.file, multiple: false, ...( choose.dataset.kind === 'picture' ? { library: { type: 'image' } } : {} ) } );
			library.on( 'select', () => {
				const file = library.state().get( 'selection' ).first().toJSON();
				choose.previousElementSibling.value = file.id;
				choose.nextElementSibling.textContent = file.filename;
				choose.focus();
			} );
			library.open();
		} );
	} );

	// ------------------------------------------------------------ Publishing.
	let asked = false;
	const toFirst = ( list, label ) => make( 'button', { type: 'button', className: 'button button-primary', textContent: label, onclick: () => {
		said.hidden = true;
		reach( list[ 0 ] );
	} } );
	form.addEventListener( 'submit', async ( event ) => {
		event.preventDefault();
		const unread = sentences.filter( ( pair ) => pair.auto && ! isEmpty( pair ) );
		if ( unread.length && ! asked && ! sentences.some( isEmpty ) ) {
			asked = true; // Once for each visit, not for each sentence.
			tellPage( 'warning', unread.length === 1 ? words.unreadOne : say( words.unreadMany, unread.length ), [
				toFirst( unread, words.first ),
				make( 'button', { type: 'button', className: 'button', textContent: online ? words.updateAnyway : words.publishAnyway, onclick: () => {
					said.hidden = true;
					button.click();
				} } ),
			] );
			return;
		}
		button.disabled = true;
		const answer = await save( true );
		button.disabled = false;
		if ( ! answer ) {
			return; // The line at the top says why.
		}
		if ( answer.choose ) {
			tellPage( 'warning', words.choose, [ toFirst( answer.choose, words.first ) ] );
			return;
		}
		const missing = sentences.filter( isEmpty );
		if ( answer.success || ( answer.data.kept && answer.data.code !== 'openplug_missing' ) ) {
			sentences.filter( ( pair ) => pair.auto ).forEach( ( pair ) => {
				pair.auto = false; // Who publishes has read them.
				refresh( pair );
			} );
			count();
			editor.querySelector( '.openplug-to-read' )?.remove();
			const buttons = [];
			if ( answer.data.next ) {
				buttons.push( make( 'a', { className: 'button button-primary', href: answer.data.next.url, textContent: say( words.next, answer.data.next.title ) } ) );
			}
			if ( answer.data.view ) {
				buttons.push( make( 'a', { className: 'button', href: answer.data.view, target: '_blank', textContent: words.see } ) );
			}
			buttons.push( make( 'a', { className: 'button', href: editor.querySelector( '.openplug-back' ).href, textContent: words.list } ) );
			tellPage( answer.success ? 'good' : 'warning', answer.data.message, buttons );
			return;
		}
		const buttons = [];
		if ( answer.data.code === 'openplug_missing' && missing.length ) {
			buttons.push( toFirst( missing, words.first ) );
			buttons.push( make( 'button', { type: 'button', className: 'button', textContent: words.copyall, onclick: () => {
				said.hidden = true;
				missing.forEach( copy );
				reach( missing[ 0 ] );
			} } ) );
		}
		tellPage( answer.data.kept ? 'warning' : 'bad', answer.data.message, buttons );
	} );

	// ------------------------------------------------------------ Ready.
	pairs.forEach( ( pair ) => {
		pair.row.classList.toggle( 'was-changed', pair.row.classList.contains( 'is-changed' ) );
		refresh( pair );
	} );
	count();
	const growAll = () => pairs.forEach( ( pair ) => grow( pair.field ) );
	growAll();
	form.querySelectorAll( 'details' ).forEach( ( fold ) => fold.addEventListener( 'toggle', growAll ) );
	let wide = window.innerWidth;
	window.addEventListener( 'resize', () => {
		if ( wide !== window.innerWidth ) {
			wide = window.innerWidth;
			growAll();
		}
	} );
	// The keys, as they are called on this computer.
	const apple = /Mac|iP(?:hone|ad)/.test( navigator.platform );
	editor.querySelectorAll( '.openplug-keys kbd' ).forEach( ( key ) => ( key.textContent = apple ? key.textContent.replace( 'Ctrl', '⌘' ).replace( 'Alt', '⌥' ) : key.textContent ) );
	load();
	// Ready to write: the first sentence to look at, or the first one that is empty, or the first one to read.
	const isChanged = ( pair ) => pair.row.classList.contains( 'is-changed' );
	const first = sentences.find( isChanged ) || sentences.find( isEmpty ) || sentences.find( ( pair ) => pair.auto );
	if ( first && window.innerWidth > 1100 ) {
		first.focus.focus( { preventScroll: true } );
	}
} )();
