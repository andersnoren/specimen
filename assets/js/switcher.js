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
		toggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		try {
			localStorage.setItem( 'svsOpen', open ? '1' : '0' );
		} catch ( e ) {}
		if ( open && moveFocus ) {
			const target = panel.querySelector( '.svs__option[aria-pressed="true"], .svs__input, .svs__option' );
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
		if ( 'Escape' === event.key && isOpen() && ! event.defaultPrevented ) {
			setOpen( false );
			toggle.focus();
		}
	} );

	/* Options shown as buttons. */

	panel.querySelectorAll( 'button.svs__option' ).forEach( ( button ) =>
		button.addEventListener( 'click', () => pick( button.dataset.group, button.dataset.slug ) )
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

	/* Options shown as a searchable dropdown: an editable combobox with a listbox. */

	panel.querySelectorAll( '.svs__combobox' ).forEach( ( combobox ) => {
		const input = combobox.querySelector( '.svs__input' );
		const listbox = combobox.querySelector( '.svs__listbox' );
		const options = Array.from( listbox.querySelectorAll( '.svs__option' ) );
		const selected = options.find( ( option ) => 'true' === option.getAttribute( 'aria-selected' ) ) || options[ 0 ];
		let active = null;

		const visibleOptions = () => options.filter( ( option ) => ! option.hidden );

		const setActive = ( option ) => {
			if ( active ) {
				active.classList.remove( 'is-active' );
			}
			active = option || null;
			if ( active ) {
				active.classList.add( 'is-active' );
				input.setAttribute( 'aria-activedescendant', active.id );
				active.scrollIntoView( { block: 'nearest' } );
			} else {
				input.removeAttribute( 'aria-activedescendant' );
			}
		};

		// The list opens over the panel: below the field, or above it when there isn't room below.
		const open = () => {
			if ( listbox.hidden ) {
				listbox.classList.remove( 'is-above' );
				listbox.hidden = false;
				const field = input.getBoundingClientRect();
				const height = listbox.getBoundingClientRect().height;
				if ( field.bottom + height + 8 > window.innerHeight && field.top - height - 8 > 0 ) {
					listbox.classList.add( 'is-above' );
				}
			}
			input.setAttribute( 'aria-expanded', 'true' );
		};

		const close = ( restore ) => {
			listbox.hidden = true;
			input.setAttribute( 'aria-expanded', 'false' );
			setActive( null );
			if ( restore ) {
				input.value = input.dataset.current;
				options.forEach( ( option ) => ( option.hidden = false ) );
			}
		};

		const filter = () => {
			const query = input.value.trim().toLowerCase();
			options.forEach( ( option ) => ( option.hidden = !! query && ! option.dataset.search.includes( query ) ) );
			open();
			setActive( visibleOptions()[ 0 ] );
		};

		const move = ( step ) => {
			const visible = visibleOptions();
			if ( ! visible.length ) {
				return;
			}
			if ( listbox.hidden ) {
				open();
				setActive( ! selected.hidden ? selected : visible[ 0 ] );
				return;
			}
			const index = visible.indexOf( active );
			setActive( visible[ ( index + step + visible.length ) % visible.length ] );
		};

		// Typing filters. Until something is typed, the field shows the current option and the list shows all of them.
		input.addEventListener( 'focus', () => input.select() );
		input.addEventListener( 'click', () => {
			if ( listbox.hidden ) {
				open();
				setActive( selected );
			}
		} );
		input.addEventListener( 'input', filter );

		input.addEventListener( 'keydown', ( event ) => {
			switch ( event.key ) {
				case 'ArrowDown':
					event.preventDefault();
					move( 1 );
					break;
				case 'ArrowUp':
					event.preventDefault();
					move( -1 );
					break;
				case 'Enter':
					event.preventDefault();
					if ( ! listbox.hidden && active ) {
						pick( active.dataset.group, active.dataset.slug );
					} else {
						move( 0 );
					}
					break;
				case 'Escape':
					// The first Escape closes the list, the next one the panel.
					if ( ! listbox.hidden || input.value !== input.dataset.current ) {
						event.preventDefault();
						close( true );
						input.select();
					}
					break;
				case 'Tab':
					close( true );
					break;
			}
		} );

		options.forEach( ( option ) => {
			// Keep the focus in the field while an option is clicked.
			option.addEventListener( 'mousedown', ( event ) => event.preventDefault() );
			option.addEventListener( 'click', () => pick( option.dataset.group, option.dataset.slug ) );
		} );

		input.addEventListener( 'blur', () => close( true ) );
	} );
} )();
