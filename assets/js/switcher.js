( function () {
	const root = document.getElementById( 'svs' );
	const config = window.styleVariationSwitcher;
	if ( ! root || ! config ) {
		return;
	}
	const toggle = root.querySelector( '#svs-toggle' );
	const selection = Object.assign( {}, config.selection );

	const setOpen = ( value ) => {
		root.classList.toggle( 'is-open', value );
		toggle.setAttribute( 'aria-expanded', value ? 'true' : 'false' );
		try {
			localStorage.setItem( 'svsOpen', value ? '1' : '0' );
		} catch ( e ) {}
	};

	// The cookie holds a selection per theme, keyed by stylesheet. Update this theme's, and keep the others.
	const saveSelection = () => {
		let themes = {};
		const match = document.cookie.match( new RegExp( '(?:^|; )' + config.cookie + '=([^;]*)' ) );
		if ( match ) {
			try {
				themes = JSON.parse( decodeURIComponent( match[ 1 ] ) ) || {};
			} catch ( e ) {}
		}
		if ( Object.values( selection ).some( Boolean ) ) {
			themes[ config.theme ] = selection;
		} else {
			delete themes[ config.theme ];
		}
		const value = Object.keys( themes ).length ? encodeURIComponent( JSON.stringify( themes ) ) : '';
		document.cookie =
			config.cookie + '=' + value +
			';path=' + config.path +
			( config.domain ? ';domain=' + config.domain : '' ) +
			';SameSite=Lax' +
			( value ? ';max-age=31536000' : ';max-age=0' );
	};

	// Visitors keep their selection in their browser and in the address, so page caches serve the right page.
	const applyVisitorSelection = () => {
		const url = new URL( window.location.href );
		const value = Object.values( selection ).some( Boolean )
			? [ selection.style, selection.color, selection.typography ].join( '.' )
			: '';
		try {
			if ( value ) {
				localStorage.setItem( config.storageKey, value );
			} else {
				localStorage.removeItem( config.storageKey );
			}
		} catch ( e ) {}
		if ( value ) {
			url.searchParams.set( config.queryVar, value );
		} else {
			url.searchParams.delete( config.queryVar );
		}
		window.location.assign( url.href );
	};

	const applySelection = () => {
		if ( 'visitor' === config.type ) {
			applyVisitorSelection();
			return;
		}
		saveSelection();
		// A selection in the address applies to that page only, so leave it for the saved one.
		const url = new URL( window.location.href );
		if ( url.searchParams.has( config.queryVar ) ) {
			url.searchParams.delete( config.queryVar );
			window.location.assign( url.href );
		} else {
			window.location.reload();
		}
	};

	let open = false;
	try {
		open = '1' === localStorage.getItem( 'svsOpen' );
	} catch ( e ) {}
	setOpen( open );
	root.hidden = false;

	toggle.addEventListener( 'click', () => setOpen( ! root.classList.contains( 'is-open' ) ) );

	root.querySelectorAll( '.svs-option' ).forEach( ( button ) =>
		button.addEventListener( 'click', () => {
			selection[ button.dataset.group ] = button.dataset.slug;
			// Picking a full style starts over from it, like in the Site Editor.
			if ( 'style' === button.dataset.group ) {
				selection.color = '';
				selection.typography = '';
			}
			applySelection();
		} )
	);
} )();
