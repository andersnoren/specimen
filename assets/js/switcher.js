( function () {
	const root = document.getElementById( 'svs' );
	const config = window.styleVariationSwitcher;
	if ( ! root || ! config ) {
		return;
	}
	const toggle = root.querySelector( '.svs__toggle' );
	const panel = root.querySelector( '.svs__panel' );
	const status = root.querySelector( '.svs__status' );
	const selection = Object.assign( {}, config.selection );

	/* Saving and applying a selection. */

	// The cookie holds a selection per theme, keyed by stylesheet. Update this theme's, and keep the others.
	const saveCookie = () => {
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
		root.classList.add( 'is-busy' );
		panel.setAttribute( 'aria-busy', 'true' );
		status.textContent = config.i18n.loading;

		if ( 'visitor' === config.type ) {
			applyVisitorSelection();
			return;
		}
		saveCookie();
		// A selection in the address applies to that page only, so leave it for the saved one.
		const url = new URL( window.location.href );
		if ( url.searchParams.has( config.queryVar ) ) {
			url.searchParams.delete( config.queryVar );
			window.location.assign( url.href );
		} else {
			window.location.reload();
		}
	};

	const pick = ( group, slug ) => {
		if ( root.classList.contains( 'is-busy' ) ) {
			return;
		}
		selection[ group ] = slug;
		// Picking a full style starts over from it, like in the Site Editor.
		if ( 'style' === group ) {
			selection.color = '';
			selection.typography = '';
		}
		applySelection();
	};

	/* Opening and closing the panel. */

	const isOpen = () => ! panel.hidden;

	const setOpen = ( open, moveFocus ) => {
		panel.hidden = ! open;
		if ( ! open ) {
			root.querySelector( '.svs__tooltip' ).hidden = true;
		}
		toggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		try {
			localStorage.setItem( 'svsOpen', open ? '1' : '0' );
		} catch ( e ) {}
		if ( open && moveFocus ) {
			const target = panel.querySelector( '.svs__tile[aria-pressed="true"]' ) || panel.querySelector( '.svs__tile' );
			if ( target ) {
				target.focus();
			}
		}
	};

	let startOpen = false;
	try {
		startOpen = '1' === localStorage.getItem( 'svsOpen' );
	} catch ( e ) {}
	setOpen( startOpen, false );
	root.hidden = false;

	toggle.addEventListener( 'click', () => setOpen( ! isOpen(), true ) );

	root.addEventListener( 'keydown', ( event ) => {
		if ( 'Escape' === event.key && isOpen() ) {
			setOpen( false );
			toggle.focus();
		}
	} );

	/* The tiles. */

	panel.querySelectorAll( '.svs__tile' ).forEach( ( tile ) =>
		tile.addEventListener( 'click', () => pick( tile.dataset.group, tile.dataset.slug ) )
	);

	const reset = panel.querySelector( '.svs__reset' );
	if ( reset ) {
		reset.addEventListener( 'click', () => {
			selection.style = '';
			selection.color = '';
			selection.typography = '';
			applySelection();
		} );
	}

	/*
	 * A tile's name shows in a tooltip on hover and keyboard focus, like in the Site Editor. It's positioned on the
	 * page rather than in the panel, so the panel's scrolling doesn't clip it.
	 */
	const tooltip = root.querySelector( '.svs__tooltip' );

	const showTooltip = ( tile ) => {
		tooltip.textContent = tile.getAttribute( 'aria-label' );
		tooltip.hidden = false;
		const rect = tile.getBoundingClientRect();
		const width = tooltip.offsetWidth;
		const left = Math.min( Math.max( 8, rect.left + rect.width / 2 - width / 2 ), window.innerWidth - width - 8 );
		const above = rect.top - tooltip.offsetHeight - 6;
		tooltip.style.left = left + 'px';
		tooltip.style.top = ( above > 8 ? above : rect.bottom + 6 ) + 'px';
	};

	const hideTooltip = () => {
		tooltip.hidden = true;
	};

	panel.querySelectorAll( '.svs__tile' ).forEach( ( tile ) => {
		tile.addEventListener( 'mouseenter', () => showTooltip( tile ) );
		tile.addEventListener( 'mouseleave', hideTooltip );
		tile.addEventListener( 'focus', () => {
			if ( tile.matches( ':focus-visible' ) ) {
				showTooltip( tile );
			}
		} );
		tile.addEventListener( 'blur', hideTooltip );
	} );
	panel.querySelector( '.svs__body' ).addEventListener( 'scroll', hideTooltip, { passive: true } );
} )();
