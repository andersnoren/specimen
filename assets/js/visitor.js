/*
 * For visitors: keeps their style selection in the page address as they browse, so it works behind page caches.
 * Runs in the head, before the page is drawn.
 */
( function () {
	const config = window.styleVariationSwitcherVisitor;
	let storage = null;
	try {
		storage = window.localStorage;
	} catch ( e ) {}
	if ( ! config || ! storage ) {
		return;
	}

	const url = new URL( window.location.href );
	const toValue = ( selection ) =>
		selection && ( selection.style || selection.color || selection.typography )
			? [ selection.style, selection.color, selection.typography ].join( '.' )
			: '';

	let value = '';
	try {
		if ( url.searchParams.has( config.queryVar ) ) {
			// Keep what the server accepted, not the address as it was typed.
			value = toValue( config.selection );
			if ( value ) {
				storage.setItem( config.storageKey, value );
			} else {
				storage.removeItem( config.storageKey );
			}
		} else {
			value = storage.getItem( config.storageKey ) || '';
			if ( value ) {
				// Back without the selection in the address: go to the address with it, before the default styles show.
				url.searchParams.set( config.queryVar, value );
				window.location.replace( url.href );
				return;
			}
		}
	} catch ( e ) {
		return;
	}

	if ( ! value ) {
		return;
	}

	// Addresses on this site that are front-end pages: not the admin, login, feeds, the REST API or files.
	const toFrontEndUrl = ( href ) => {
		let target;
		try {
			target = new URL( href, window.location.href );
		} catch ( e ) {
			return null;
		}
		const path = target.pathname;
		if (
			target.origin !== window.location.origin ||
			! path.startsWith( config.homePath ) ||
			/\/(wp-admin|wp-login\.php|wp-json|feed)(\/|$)/.test( path ) ||
			/\/wp-(content|includes)\//.test( path ) ||
			( /\.[a-z0-9]{2,5}$/i.test( path ) && ! /\.(html?|php)$/i.test( path ) )
		) {
			return null;
		}
		return target;
	};

	const withSelection = ( href ) => {
		const target = toFrontEndUrl( href );
		if ( ! target || target.searchParams.has( config.queryVar ) ) {
			return '';
		}
		// A link to a spot on this page would reload it if the address changed.
		if ( target.hash && target.pathname === window.location.pathname && target.search === window.location.search ) {
			return '';
		}
		target.searchParams.set( config.queryVar, value );
		return target.href;
	};

	const updateLink = ( link ) => {
		if ( link.hasAttribute( 'download' ) ) {
			return;
		}
		const href = withSelection( link.getAttribute( 'href' ) );
		if ( href ) {
			link.setAttribute( 'href', href );
		}
	};

	const updateForm = ( form ) => {
		if ( 'get' !== ( form.getAttribute( 'method' ) || 'get' ).toLowerCase() || form.elements[ config.queryVar ] ) {
			return;
		}
		// A form sent with GET replaces the address's query string with its fields, so the selection goes in a field.
		if ( ! toFrontEndUrl( form.getAttribute( 'action' ) || window.location.href ) ) {
			return;
		}
		const input = document.createElement( 'input' );
		input.type = 'hidden';
		input.name = config.queryVar;
		input.value = value;
		form.appendChild( input );
	};

	document.addEventListener( 'DOMContentLoaded', () => {
		document.querySelectorAll( 'a[href]' ).forEach( updateLink );
		document.querySelectorAll( 'form' ).forEach( updateForm );
	} );

	// Links and forms added later, like the next page of a query loop, are updated as they are used.
	[ 'click', 'auxclick', 'contextmenu' ].forEach( ( type ) =>
		document.addEventListener(
			type,
			( event ) => {
				const link = event.target.closest && event.target.closest( 'a[href]' );
				if ( link ) {
					updateLink( link );
				}
			},
			true
		)
	);
	document.addEventListener( 'submit', ( event ) => updateForm( event.target ), true );
} )();
