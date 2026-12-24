/* The panel "Languages" in the editor of WordPress: where the translations of this page are, and how they stand. */
( function ( wp ) {
	const { createElement: el, useEffect, useRef, useState } = wp.element;
	const { __, sprintf } = wp.i18n;
	const Panel = ( wp.editor && wp.editor.PluginDocumentSettingPanel ) || wp.editPost.PluginDocumentSettingPanel;
	const start = window.openplugPanel;
	const { Button, SelectControl } = wp.components;

	// Categories and tags to choose from are those in the language of this page.
	wp.apiFetch.use( ( options, next ) => {
		const path = options.path || '';
		const list = path.match( /^\/?wp\/v2\/([\w-]+)(?:\?|$)/ );
		if ( list && start.lists.includes( list[ 1 ] ) && ! /[?&](?:lang|include|slug)=/.test( path ) ) {
			options = { ...options, path: `${ path }${ path.includes( '?' ) ? '&' : '?' }lang=${ start.data.code }` };
		}
		return next( options );
	} );

	const Languages = () => {
		const [ data, setData ] = useState( start.data );
		const busy = wp.data.useSelect( ( select ) => {
			const editor = select( 'core/editor' );
			return editor.isSavingPost() && ! editor.isAutosavingPost();
		}, [] );
		const before = useRef( false );
		useEffect( () => {
			if ( data.notice ) {
				wp.data.dispatch( 'core/notices' ).createWarningNotice( data.notice, { id: 'openplug-languages' } );
			}
		}, [ data.notice ] );
		useEffect( () => {
			if ( before.current && ! busy ) {
				fetch( start.url, { credentials: 'same-origin' } ).then( ( answer ) => answer.json() ).then( ( answer ) => answer.success && setData( answer.data ) ).catch( () => {} );
			}
			before.current = busy;
		}, [ busy ] );
		const [ asking, setAsking ] = useState( false );
		// "This page is in…" and "Separate" change things at once: they are not part of what the editor saves.
		const change = async ( language ) => {
			const { createSuccessNotice, createErrorNotice } = wp.data.dispatch( 'core/notices' );
			const editor = wp.data.select( 'core/editor' );
			setAsking( false );
			let answer;
			try {
				answer = await ( await fetch( start.change, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams( { language } ) } ) ).json();
			} catch ( error ) {
				answer = null;
			}
			if ( ! answer?.success ) {
				createErrorNotice( answer?.data?.message || __( 'The site does not answer. Nothing has changed: try again.', 'openplug-translations' ), { id: 'openplug-pair' } );
				return;
			}
			setData( answer.data );
			start.data.code = answer.data.code;
			if ( editor.isEditedPostNew() || editor.isEditedPostDirty() ) {
				createSuccessNotice( __( 'Done. Save the page and open it again to see its new address and categories.', 'openplug-translations' ), { id: 'openplug-pair' } );
			} else {
				window.location.reload(); // Address and categories may be others now.
			}
		};
		return el(
			Panel,
			{ name: 'openplug-languages', title: __( 'Languages', 'openplug-translations' ), icon: 'translation' },
			data.choose.length > 0 ? el( SelectControl, { label: __( 'This page is in', 'openplug-translations' ), value: data.code, options: data.choose, disabled: busy, onChange: change, __nextHasNoMarginBottom: true } )
				/* translators: %s: name of a language. */
				: el( 'p', null, sprintf( __( 'This is in %s.', 'openplug-translations' ), data.language ) ),
			data.links.length > 0 && el(
				'ul',
				{ className: 'openplug-panel-links' },
				data.links.map( ( link ) => el(
					'li',
					{ key: link.name },
					link.url && data.id && ! ( data.text && ! data.ready && link.state === 'missing' ) ? el( 'a', { href: link.url }, link.name ) : el( 'span', null, link.name ),
					el( 'span', { className: `openplug-state is-${ link.state }` }, el( 'span', { className: `dashicons dashicons-${ link.icon }`, 'aria-hidden': true } ), link.word )
				) )
			),
			data.text && el( 'p', null, data.text ),
			data.button && el( Button, { variant: 'secondary', href: data.button.url }, data.button.text ),
			data.separate && ! asking && el( 'p', null, el( Button, { variant: 'link', onClick: () => setAsking( true ) }, __( 'They are not the same page', 'openplug-translations' ) ) ),
			data.separate && asking && el(
				'div',
				{ role: 'group', 'aria-label': __( 'They are not the same page', 'openplug-translations' ) },
				el( 'p', null, data.separate ),
				el( Button, { variant: 'secondary', onClick: () => change( '' ) }, __( 'Separate the two pages', 'openplug-translations' ) ),
				' ',
				el( Button, { variant: 'tertiary', onClick: () => setAsking( false ) }, __( 'Cancel', 'openplug-translations' ) )
			)
		);
	};
	wp.plugins.registerPlugin( 'openplug-languages', { render: Languages } );
} )( window.wp );
