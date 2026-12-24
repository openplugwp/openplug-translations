/*
 * The site, on which one presses a sentence or a word to translate it. The panel is in a shadow: the style of the theme
 * does not enter. The sentences of the page are found by on-page.js; the words around them are listed in the page itself.
 */
( () => {
	const here = window.openplugWordsHere;
	if ( ! here ) {
		return;
	}
	const { say, page } = here;
	const start = () => {
		const { places, find, write, pressed, html } = window.openplugPlaces;
		const { make, plain: bare, pairOf, fill, offer, breakLine, write: look } = window.openplugSentence;
		find();
		const source = document.getElementById( 'openplug-words' );
		const words = source ? JSON.parse( source.textContent ) : [];
		const plain = ( text ) => ( text || '' ).replace( /[\s\u00a0]+/g, ' ' ).trim().toLowerCase();
		const put = ( text, ...values ) => values.reduce( ( all, value, place ) => all.replace( `%${ place + 1 }$s`, () => value ).replace( '%s', () => value ), text );
		const sentences = page ? page.sentences : [];
		const toDo = ( one ) => one.state !== 'done';
		let index = new Map();
		const list = () => {
			index = new Map();
			words.filter( ( word ) => plain( word.shown ) && ! index.has( plain( word.shown ) ) ).forEach( ( word ) => index.set( plain( word.shown ), word ) );
		};
		list();

		const host = make( 'div', { id: 'openplug-words-panel' } );
		host.setAttribute( 'data-openplug-own', '' );
		const root = host.attachShadow( { mode: 'open' } );
		root.append( make( 'style', { textContent: `
			:host { all: initial; position: fixed; z-index: 2147483000; inset-block-end: 16px; inset-inline-end: 16px; inline-size: min(380px, calc(100vw - 32px)); }
			:host(.other-side) { inset-inline: 16px auto; }
			* { box-sizing: border-box; }
			section { display: flex; flex-direction: column; max-block-size: min(600px, calc(100vh - 32px)); border: 1px solid #dcdcde; border-radius: 8px; background: #fff; box-shadow: 0 8px 32px rgb(0 0 0 / 24%); font: 14px/1.5 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; color: #1e1e1e; }
			header { display: flex; align-items: center; gap: 8px; padding: 12px 16px; border-block-end: 1px solid #dcdcde; }
			.small header { border: 0; }
			h2 { flex: 1; margin: 0; font-size: 16px; line-height: 1.4; }
			h3 { display: flex; justify-content: space-between; gap: 8px; margin: 16px 0 4px; font-size: 14px; }
			h3 span { font-weight: 400; color: #50575e; }
			p { margin: 0 0 12px; }
			form > h3:first-child { margin-block-start: 0; }
			.body { overflow: auto; padding: 16px; }
			.body > div > :last-child { margin-block-end: 0; }
			.small .body, .small footer { display: none; }
			footer { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 16px; border-block-start: 1px solid #dcdcde; font-size: 13px; color: #50575e; }
			footer:empty { display: none; }
			button, select { min-block-size: 36px; padding: 0 16px; border: 1px solid #c3c4c7; border-radius: 4px; background: #fff; font: inherit; font-weight: 500; color: #1e1e1e; cursor: pointer; }
			select { max-inline-size: 140px; padding: 0 8px; font-weight: 400; }
			button:hover { border-color: #3858e9; color: #2145e6; }
			button.main { border-color: #3858e9; background: #3858e9; color: #fff; }
			button.main:hover { background: #2145e6; color: #fff; }
			button.quiet { min-inline-size: 36px; padding: 0 8px; border-color: transparent; font-size: 16px; }
			button[aria-disabled] { opacity: .6; }
			:focus-visible { outline: 2px solid #3858e9; outline-offset: 2px; }
			ul { max-block-size: 240px; overflow: auto; margin: 0 -8px; padding: 0; list-style: none; }
			li button { display: block; overflow: hidden; inline-size: 100%; padding: 8px; border: 0; font-weight: 400; text-align: start; text-overflow: ellipsis; white-space: nowrap; }
			li button:hover { background: #f6f7f7; }
			label { display: block; margin-block-end: 4px; font-weight: 600; }
			.original { max-block-size: 160px; overflow: auto; padding: 8px 12px; border-radius: 4px; background: #f6f7f7; white-space: pre-line; overflow-wrap: anywhere; }
			textarea, .openplug-rich { display: block; inline-size: 100%; min-block-size: 64px; padding: 8px 12px; border: 1px solid #8c8f94; border-radius: 4px; font: inherit; font-size: 16px; color: inherit; background: #fff; white-space: pre-wrap; overflow-wrap: anywhere; }
			[hidden] { display: none !important; }
			.openplug-to { margin-block-end: 12px; }
			.openplug-mark { border-radius: 2px; background: #eef1fd; }
			.openplug-mark.is-link { text-decoration: underline; text-underline-offset: 3px; color: #2145e6; }
			.openplug-mark.is-bold { font-weight: 700; }
			.openplug-mark.is-italic { font-style: italic; }
			.openplug-thing { display: inline-block; padding: 0 8px; border-radius: 999px; background: #f0f0f1; font-size: 12px; color: #50575e; }
			.openplug-offers { display: flex; flex-wrap: wrap; gap: 8px; margin-block-start: 8px; font-size: 13px; color: #7a5200; }
			.openplug-offers:empty { display: none; }
			.openplug-pill { min-block-size: 28px; padding: 0 12px; border-radius: 999px; font-size: 13px; }
			.note { font-size: 13px; color: #50575e; }
			.wrong { color: #b32d2e; }
			.wrong:empty, .said:empty { display: none; }
			.said { padding: 8px 12px; border-radius: 4px; background: #edfaef; color: #00450c; }
			.said.is-bad { background: #fcf0f1; color: #8a2424; }
			.buttons { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
			.links { display: flex; gap: 8px; align-items: center; margin: 16px 0; font-weight: 400; }
			.ways { display: flex; flex-wrap: wrap; gap: 4px 16px; }
			a { color: #2145e6; }
			@media (max-width: 480px) { :host, :host(.other-side) { inset-inline: 8px; inset-block-end: 8px; inline-size: auto; } section { max-block-size: 55vh; } }
		` } ) );
		const title = make( 'h2', { textContent: say.title, id: 'title', tabIndex: -1 } );
		const fold = make( 'button', { type: 'button', className: 'quiet' } );
		const said = make( 'p', { className: 'said' } );
		said.setAttribute( 'role', 'status' );
		const tell = ( text, bad = false ) => {
			said.textContent = text;
			said.classList.toggle( 'is-bad', bad );
		};
		const view = make( 'div' );
		const foot = make( 'footer' );
		const languages = make( 'select' );
		languages.setAttribute( 'aria-label', say.language );
		here.others.forEach( ( one ) => languages.append( make( 'option', { value: one.url, textContent: one.name, selected: one.here } ) ) );
		languages.addEventListener( 'change', () => ( window.location.href = languages.value ) );
		const box = make( 'section', { lang: here.mine, dir: here.side }, make( 'header', {}, title, ...( here.others.length > 1 ? [ languages ] : [] ), fold ), make( 'div', { className: 'body' }, said, view ), foot );
		box.setAttribute( 'aria-labelledby', 'title' );
		root.append( box );
		host.dir = here.side;
		document.body.append( host );
		const open = ( large ) => {
			box.classList.toggle( 'small', ! large );
			fold.textContent = large ? '–' : '+';
			fold.setAttribute( 'aria-label', large ? say.small : say.large );
			fold.setAttribute( 'aria-expanded', String( large ) );
		};
		fold.addEventListener( 'click', () => open( box.classList.contains( 'small' ) ) );
		open( true );

		// Yellow is what is not translated. The words around the page are only underlined, without touching them.
		const mark = () => {
			sentences.forEach( ( one ) => ( places[ one.number ] || [] ).forEach( ( place ) => place.own && place.element.classList.toggle( 'is-new', toDo( one ) ) ) );
			if ( ! window.Highlight || ! CSS.highlights ) {
				return;
			}
			const ranges = [];
			const walker = document.createTreeWalker( document.body, NodeFilter.SHOW_TEXT );
			while ( walker.nextNode() ) {
				const word = index.get( plain( walker.currentNode.data ) );
				if ( word?.isNew && ! walker.currentNode.parentElement.closest( 'openplug-sentence' ) ) {
					const range = new Range();
					range.selectNodeContents( walker.currentNode );
					ranges.push( range );
				}
			}
			CSS.highlights.set( 'openplug-words', new Highlight( ...ranges ) );
		};
		document.head.append( make( 'style', { textContent: '::highlight(openplug-words){text-decoration:underline 3px #dba617;text-underline-offset:3px}openplug-sentence{border-radius:2px;cursor:pointer}openplug-sentence:hover{outline:1px dashed #3858e9;outline-offset:3px}openplug-sentence.is-new{background:rgb(219 166 23/.22);box-shadow:0 0 0 2px rgb(219 166 23/.22)}.openplug-is-on{outline:2px solid #3858e9!important;outline-offset:3px}' } ) );
		mark();

		/** Brings a sentence in sight, and moves the panel away from it. */
		const lookAt = ( element ) => {
			document.querySelectorAll( '.openplug-is-on' ).forEach( ( one ) => one.classList.remove( 'openplug-is-on' ) );
			if ( ! element ) {
				return;
			}
			element.classList.add( 'openplug-is-on' );
			const phone = window.innerWidth <= 480;
			let at = element.getBoundingClientRect();
			const end = phone ? window.innerHeight * .42 : window.innerHeight - 40;
			if ( at.top < 40 || at.bottom > end ) {
				window.scrollBy( { top: at.top - ( phone ? 72 : window.innerHeight / 3 ), behavior: 'instant' } );
				at = element.getBoundingClientRect();
			}
			if ( ! phone ) {
				const over = () => {
					const own = host.getBoundingClientRect();
					return at.right > own.left && at.left < own.right && at.bottom > own.top && at.top < own.bottom;
				};
				if ( over() ) {
					host.classList.toggle( 'other-side' );
					over() && host.classList.toggle( 'other-side' );
				}
			}
		};

		const post = async ( data ) => {
			try {
				const response = await fetch( here.url, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams( { lang: here.main, to: here.code, ...data } ) } );
				return await response.json();
			} catch ( error ) {
				return null;
			}
		};
		/** Sends to the page being translated. Signed in again in the meantime: the site gives a new key, once. */
		const send = async ( sent, again = true ) => {
			const answer = await post( { action: 'openplug_translations_save', _wpnonce: page.nonce, id: page.id, sent: JSON.stringify( sent ) } );
			if ( answer?.data?.nonce && again ) {
				page.nonce = answer.data.nonce;
				return send( sent, false );
			}
			if ( answer?.data && 'online' in answer.data ) {
				page.online = answer.data.online;
				page.waiting = answer.data.waiting;
			}
			return answer;
		};

		const showFoot = () => {
			foot.replaceChildren();
			if ( ! page ) {
				return;
			}
			const button = make( 'button', { type: 'button', textContent: page.online ? say.update : say.publish } );
			button.className = sentences.some( toDo ) ? '' : 'main';
			button.addEventListener( 'click', async () => {
				if ( button.hasAttribute( 'aria-disabled' ) ) {
					return;
				}
				button.setAttribute( 'aria-disabled', 'true' );
				button.textContent = say.saving;
				const answer = await send( { publish: true } );
				tell( answer?.data?.message || say.fail, ! answer?.success );
				showFoot();
			} );
			const settled = page.online && ! page.waiting;
			foot.append( make( 'span', { textContent: settled ? say.online : ( page.waiting ? say.waiting : say.draft ) } ), ...( settled ? [] : [ button ] ) );
		};

		let links = false;
		const group = ( name, all, waiting, none, language, name_of, go ) => [
			make( 'h3', {}, make( 'b', { textContent: name } ), make( 'span', { textContent: put( say.count, ( all.length - waiting.length ).toLocaleString(), all.length.toLocaleString() ) } ) ),
			waiting.length ? make( 'ul', {}, ...waiting.map( ( one ) => {
				const button = make( 'button', { type: 'button', textContent: name_of( one ), lang: language } );
				button.addEventListener( 'click', () => go( one ) );
				return make( 'li', {}, button );
			} ) ) : make( 'p', { className: 'note', textContent: none } ),
		];
		const showList = ( focus = false ) => {
			lookAt( null );
			const toggle = make( 'input', { type: 'checkbox', checked: links } );
			toggle.addEventListener( 'change', () => ( links = toggle.checked ) );
			const seen = [ ...index.values() ];
			view.replaceChildren(
				make( 'p', { textContent: say.intro } ),
				...( sentences.length ? group( say.page, sentences, sentences.filter( toDo ), say.done, here.from, ( one ) => bare( one.original ), editSentence ) : [] ),
				...( seen.length ? group( say.around, seen, seen.filter( ( word ) => word.isNew ), say.none, here.from, ( word ) => word.shown, editWord ) : [] ),
				make( 'label', { className: 'links' }, toggle, say.links ),
				make( 'p', { className: 'ways' }, ...[ [ here.editor, say.editor ], [ here.texts, say.all ], [ here.leave, say.leave ] ].filter( ( [ url ] ) => url ).map( ( [ href, textContent ] ) => make( 'a', { href, textContent } ) ) )
			);
			showFoot();
			if ( focus ) {
				( view.querySelector( 'li button' ) || title ).focus();
			}
		};

		const back = () => {
			const button = make( 'button', { type: 'button', textContent: say.back } );
			button.addEventListener( 'click', () => leave() );
			return button;
		};
		/** What to do when somebody goes away from a field without saving: the page says again what it said. */
		let undo = null;
		const leave = () => {
			undo?.();
			undo = null;
			tell( '' );
			showList( true );
		};

		/** The form with the original and the field. */
		const showForm = ( { original, label, marks = {}, value, before = [], after = [], save, typed } ) => {
			undo?.();
			undo = null;
			const field = make( 'textarea', { id: 'field', rows: Math.min( 8, 2 + Math.floor( original.length / 45 ) ), value, lang: here.lang, dir: here.dir } );
			field.dataset.original = original;
			field.setAttribute( 'aria-describedby', 'original wrong' );
			const wrong = make( 'p', { className: 'wrong', id: 'wrong' } );
			wrong.setAttribute( 'role', 'alert' );
			const button = make( 'button', { type: 'submit', className: 'main', textContent: say.save } );
			const row = make( 'div', {}, make( 'label', { textContent: say.field, htmlFor: 'field', id: 'field-label' } ), make( 'div', { className: 'openplug-to' }, field ) );
			row.dataset.marks = JSON.stringify( marks );
			const shown = make( 'p', { className: 'original', id: 'original', lang: here.from } );
			look( shown, original, marks );
			const copy = make( 'button', { type: 'button', className: 'openplug-pill', textContent: say.copy } );
			const form = make( 'form', {},
				make( 'h3', {}, make( 'b', { textContent: label || say.original } ) ),
				shown,
				...before, row, ...( value ? [] : [ make( 'p', {}, copy ) ] ), wrong, ...after,
				make( 'div', { className: 'buttons' }, button, back(), make( 'span', { className: 'note', textContent: say.next } ) )
			);
			view.replaceChildren( form );
			foot.replaceChildren();
			open( true );
			const pair = pairOf( row );
			offer( pair );
			copy.addEventListener( 'click', () => {
				fill( pair, original );
				copy.parentElement.remove();
				pair.focus.focus();
			} );
			const go = async () => {
				if ( button.hasAttribute( 'aria-disabled' ) ) {
					return;
				}
				button.setAttribute( 'aria-disabled', 'true' );
				button.textContent = say.saving;
				wrong.textContent = '';
				const problem = await save( field.value.trim() );
				button.removeAttribute( 'aria-disabled' );
				button.textContent = say.save;
				if ( problem ) {
					wrong.textContent = problem;
					pair.focus.setAttribute( 'aria-invalid', 'true' );
					pair.focus.focus();
				}
			};
			form.addEventListener( 'submit', ( event ) => {
				event.preventDefault();
				go();
			} );
			row.addEventListener( 'keydown', ( event ) => {
				if ( event.key !== 'Enter' || event.isComposing ) {
					return;
				}
				event.preventDefault();
				if ( event.shiftKey ) {
					breakLine( pair );
				} else {
					go();
				}
			} );
			field.addEventListener( 'input', () => {
				offer( pair );
				typed?.( field.value.trim() );
			} );
			pair.focus.focus( { preventScroll: true } );
			return pair;
		};

		const editSentence = ( one ) => {
			const show = ( text ) => write( one.number, html( text || one.original, one.marks ), bare( text || one.original ) );
			const was = one.value;
			const place = ( places[ one.number ] || [] ).find( ( item ) => item.element.getClientRects().length );
			const notes = [];
			if ( one.state === 'changed' ) {
				notes.push( make( 'p', { className: 'note' }, say.was + ' ', make( 'span', { lang: here.from, textContent: bare( one.was ) } ) ) );
			}
			if ( one.auto ) {
				notes.push( make( 'p', { className: 'note', textContent: one.auto } ) );
			}
			const pair = showForm( {
				original: one.original,
				label: one.label,
				marks: one.marks,
				value: one.value || '',
				before: notes,
				typed: show,
				save: async ( value ) => {
					// The same text of a sentence that changed: it is still right.
					const sent = value === was && one.state === 'changed' ? { checked: [ one.key ] } : { texts: { [ one.key ]: value }, seen: { [ one.key ]: was || '' } };
					const answer = await send( sent );
					if ( ! answer?.data ) {
						return say.fail;
					}
					if ( answer.data.other?.[ one.key ] !== undefined ) {
						return say.other;
					}
					if ( ! answer.success && ! answer.data.kept ) {
						return answer.data.message || say.fail;
					}
					one.value = value;
					one.state = value ? 'done' : 'new';
					one.auto = '';
					undo = null;
					show( value );
					mark();
					tell( answer.data.message || '' );
					const at = sentences.indexOf( one );
					const next = [ ...sentences.slice( at + 1 ), ...sentences.slice( 0, at ) ].find( toDo );
					if ( next ) {
						editSentence( next );
					} else {
						showList();
						( foot.querySelector( 'button' ) || title ).focus();
					}
					return '';
				},
			} );
			if ( one.proposal ) {
				const use = make( 'button', { type: 'button', className: 'openplug-pill', textContent: put( say.proposal, bare( one.proposal ) ) } );
				use.addEventListener( 'click', () => fill( pair, one.proposal ) );
				pair.row.append( make( 'p', {}, use ) );
			}
			undo = () => show( was );
			lookAt( place && ! place.element.matches( 'body, main, article' ) ? place.element : null );
		};

		const editWord = ( word ) => {
			showForm( {
				original: word.original,
				value: word.value,
				after: /%(?:\d+\$)?[-+.\d]*[a-zA-Z]|<\d+\/?>/.test( word.original ) ? [ make( 'p', { className: 'note', textContent: say.signs } ) ] : [],
				save: async ( value ) => {
					const answer = await post( { action: 'openplug_translations_lines', _ajax_nonce: here.nonce, lines: JSON.stringify( { [ word.key ]: value } ) } );
					const problem = answer?.success ? answer.data.problems[ word.key ] : answer?.data?.message || say.fail;
					if ( problem ) {
						return problem;
					}
					if ( value && ! /%|<\d+\/?>/.test( word.original + value ) ) {
						// The page shows it at once, wherever these words are alone.
						const old = plain( word.shown );
						const walker = document.createTreeWalker( document.body, NodeFilter.SHOW_TEXT );
						while ( walker.nextNode() ) {
							const node = walker.currentNode;
							if ( plain( node.data ) === old && ! node.parentElement.closest( 'script, style, noscript, textarea, openplug-sentence' ) ) {
								node.data = node.data.replace( node.data.trim(), () => value );
							}
						}
						word.shown = value;
					}
					word.value = value;
					word.isNew = ! value;
					list();
					mark();
					tell( say.saved );
					const next = words.slice( words.indexOf( word ) + 1 ).find( ( one ) => one.isNew && index.get( plain( one.shown ) ) === one );
					if ( next ) {
						editWord( next );
					} else {
						showList( true );
					}
					return '';
				},
			} );
			const walker = document.createTreeWalker( document.body, NodeFilter.SHOW_TEXT );
			let place = null;
			while ( ! place && walker.nextNode() ) {
				const element = walker.currentNode.parentElement;
				place = plain( walker.currentNode.data ) === plain( word.shown ) && element.getClientRects().length && ! element.closest( 'script, style, noscript' ) ? element : null;
			}
			lookAt( place );
		};

		const notHere = () => {
			undo?.();
			undo = null;
			tell( '' );
			lookAt( null );
			const note = make( 'p', { textContent: say.elsewhere, tabIndex: -1 } );
			view.replaceChildren( note, make( 'div', { className: 'buttons' }, back(), ...( here.texts ? [ make( 'a', { href: here.texts, target: '_blank', rel: 'noopener', textContent: say.all } ) ] : [] ) ) );
			open( true );
			note.focus();
		};

		// The words behind what was pressed: of the thing itself, or of what is around it.
		const behind = ( target ) => {
			for ( const name of [ 'alt', 'title', 'placeholder', 'aria-label', 'value' ] ) {
				const word = target.hasAttribute( name ) && index.get( plain( target.getAttribute( name ) ) );
				if ( word ) {
					return word;
				}
			}
			for ( let element = target; element && element !== document.body; element = element.parentElement ) {
				const text = element.textContent;
				if ( text.length > 1500 ) {
					break;
				}
				const word = index.get( plain( text ) ) || [ ...element.childNodes ].filter( ( node ) => node.nodeType === 3 ).map( ( node ) => index.get( plain( node.data ) ) ).find( Boolean );
				if ( word ) {
					return word;
				}
			}
			const inner = target.querySelector?.( '[alt], [title], [aria-label]' );
			return inner && target.textContent.length < 300 ? index.get( plain( inner.getAttribute( 'alt' ) || inner.getAttribute( 'title' ) || inner.getAttribute( 'aria-label' ) ) ) : undefined;
		};

		document.addEventListener( 'click', ( event ) => {
			if ( event.composedPath().includes( host ) ) {
				return;
			}
			if ( links ) {
				// A page opened from here is translated in the same way.
				const link = event.target.closest?.( 'a[href]' );
				if ( link && link.href.startsWith( here.home ) && ! /\/wp-(?:admin|login)/.test( link.href ) ) {
					const url = new URL( link.href );
					Object.entries( here.args ).forEach( ( [ name, value ] ) => url.searchParams.set( name, value ) );
					link.href = url.href;
				}
				return;
			}
			event.preventDefault();
			event.stopImmediatePropagation();
			if ( ! ( event.target instanceof Element ) ) {
				return;
			}
			const number = pressed( event.target );
			const word = number === undefined && behind( event.target );
			tell( '' );
			if ( number !== undefined && sentences.some( ( one ) => String( one.number ) === String( number ) ) ) {
				editSentence( sentences.find( ( one ) => String( one.number ) === String( number ) ) );
			} else if ( word ) {
				editWord( word );
			} else {
				notHere();
			}
		}, true );
		document.addEventListener( 'submit', ( event ) => {
			if ( ! links && ! event.composedPath().includes( host ) ) {
				event.preventDefault();
				event.stopImmediatePropagation();
			}
		}, true );
		root.addEventListener( 'keydown', ( event ) => {
			event.stopPropagation(); // The shortcuts of the page don't hear what one writes.
			if ( event.key === 'Escape' ) {
				leave();
			}
		} );
		showList();
	};
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
} )();
