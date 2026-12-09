( function () {
	const root = document.getElementById( 'specimen' );
	const config = window.specimen;
	if ( ! root || ! config ) {
		return;
	}
	const toggle = root.querySelector( '.specimen__toggle' );
	const panel = root.querySelector( '.specimen__panel' );

	/*
	 * A row of tiles scrolled sideways so its current preset is in the middle, where the row scrolls (on phones, and
	 * in the details view). Only the row moves, never the panel or the page.
	 */
	function centerPicked( row ) {
		const picked = row.querySelector( '.specimen__tile[aria-pressed="true"]' );
		if ( ! picked || row.scrollWidth <= row.clientWidth ) {
			return;
		}
		const rowRect = row.getBoundingClientRect();
		const tileRect = picked.getBoundingClientRect();
		row.scrollLeft += tileRect.left + tileRect.width / 2 - ( rowRect.left + rowRect.width / 2 );
	}
	/*
	 * The groups scrolled so a current preset is in view, where they scroll (many variations, like Oaknut's styles):
	 * the one just picked, after the reload, else the first group with something other than the default picked.
	 * Only the groups move, and only when the preset isn't already in view.
	 */
	function showPicked() {
		const groups = panel.querySelector( '.specimen__body' );
		if ( ! groups || groups.hidden || groups.scrollHeight <= groups.clientHeight ) {
			return;
		}
		let group = null;
		try {
			group = sessionStorage.getItem( 'specimenPicked' );
			sessionStorage.removeItem( 'specimenPicked' );
		} catch ( e ) {}
		const current = [ ...groups.querySelectorAll( '.specimen__tile[aria-pressed="true"]' ) ];
		const picked = current.find( ( tile ) => tile.dataset.group === group ) || current.find( ( tile ) => '' !== tile.dataset.slug );
		if ( ! picked ) {
			return;
		}
		const groupsRect = groups.getBoundingClientRect();
		const tileRect = picked.getBoundingClientRect();
		if ( tileRect.top >= groupsRect.top && tileRect.bottom <= groupsRect.bottom ) {
			return;
		}
		groups.scrollTop += tileRect.top + tileRect.height / 2 - ( groupsRect.top + groupsRect.height / 2 );
	}

	const status = root.querySelector( '.specimen__status' );
	const selection = Object.assign( {}, config.selection );

	/* Saving and applying a selection. */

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

	/*
	 * The page's scroll position is kept across the reload of a pick, so someone comparing a heading or a quote in
	 * several presets stays where they were. Kept in sessionStorage (specimenScroll) for the same path, for 30 seconds.
	 */
	const rememberScroll = () => {
		try {
			sessionStorage.setItem( 'specimenScroll', JSON.stringify( { path: window.location.pathname, y: window.scrollY, time: Date.now() } ) );
		} catch ( e ) {}
	};

	const applySelection = () => {
		rememberScroll();
		root.classList.add( 'is-busy' );
		panel.setAttribute( 'aria-busy', 'true' );
		status.textContent = config.i18n.loading;

		if ( 'visitor' === config.type ) {
			applyVisitorSelection();
			return;
		}
		// The server saves the pick in a cookie and redirects back to the address without it (and without a
		// selection in the address, which applies to that page only).
		const url = new URL( window.location.href );
		url.searchParams.set( config.saveVar, [ selection.style, selection.color, selection.typography ].join( '.' ) );
		url.searchParams.set( config.saveNonce, config.nonce );
		// In place of this page in the history, like the reload it used to be, so Back goes to the page before.
		window.location.replace( url.href );
	};

	/*
	 * Tell other scripts what was picked, before the page reloads, like for analytics: a
	 * "specimen:pick" event on the document, with the group and slug picked (null and "" for Reset
	 * styles) and the whole new selection. Use navigator.sendBeacon() to send it, since the page reloads right away.
	 */
	const announce = ( group, slug ) =>
		document.dispatchEvent(
			new CustomEvent( 'specimen:pick', {
				detail: { group, slug, selection: Object.assign( {}, selection ) },
			} )
		);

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
		announce( group, slug );
		applySelection();
	};

	const resetSelection = () => {
		selection.style = '';
		selection.color = '';
		selection.typography = '';
		announce( null, '' );
		applySelection();
	};

	/*
	 * Pick buttons, anywhere on the page: data-specimen-pick="color:dark" picks the "dark" color preset, "color:" the
	 * theme's own colors, and "reset" resets all three. Buttons are marked with aria-pressed for the current
	 * selection. On a link to specimen_get_url(), people without the switcher's script still get
	 * the styles, through the address.
	 */
	const parsePick = ( value ) => {
		if ( 'reset' === value ) {
			return { group: null, slug: '' };
		}
		const [ group, slug = '' ] = String( value ).split( ':' );
		if ( ! config.variations[ group ] || ( slug && ! config.variations[ group ].includes( slug ) ) ) {
			return null;
		}
		return { group, slug };
	};

	document.querySelectorAll( 'button[data-specimen-pick]' ).forEach( ( button ) => {
		const target = parsePick( button.dataset.specimenPick );
		if ( target ) {
			const pressed = target.group
				? selection[ target.group ] === target.slug
				: ! Object.values( selection ).some( Boolean );
			button.setAttribute( 'aria-pressed', pressed ? 'true' : 'false' );
		}
	} );

	document.addEventListener( 'click', ( event ) => {
		const element = event.target.closest( '[data-specimen-pick]' );
		if ( ! element ) {
			return;
		}
		const target = parsePick( element.dataset.specimenPick );
		if ( ! target ) {
			return;
		}
		event.preventDefault();
		if ( target.group ) {
			pick( target.group, target.slug );
		} else if ( ! root.classList.contains( 'is-busy' ) ) {
			resetSelection();
		}
	} );

	/*
	 * Opening and closing the panel. Any element with data-specimen-toggle opens and closes it: the floating button, the
	 * admin bar item, and toggles printed with specimen_toggle() anywhere on the page.
	 */

	const toggles = () => document.querySelectorAll( '[data-specimen-toggle]' );

	// The admin bar item is a link (that's what the admin bar prints); make it a toggle button.
	const adminBarItem = document.querySelector( '#wp-admin-bar-specimen > .ab-item' );
	if ( adminBarItem ) {
		adminBarItem.setAttribute( 'data-specimen-toggle', '' );
		adminBarItem.setAttribute( 'role', 'button' );
		adminBarItem.setAttribute( 'aria-controls', 'specimen-panel' );
		adminBarItem.removeAttribute( 'href' );
		adminBarItem.setAttribute( 'tabindex', '0' );
		adminBarItem.addEventListener( 'keydown', ( event ) => {
			if ( ' ' === event.key || 'Enter' === event.key ) {
				event.preventDefault();
				adminBarItem.click();
			}
		} );
	}

	// The toggle that opened the panel, to return the focus to when it closes.
	let opener = null;

	// Whether an element is on screen, so the focus isn't sent to a hidden one.
	const isVisible = ( element ) => element && element.getClientRects().length > 0;

	// By the switcher's class, set right away, since the panel stays visible for a moment while it closes.
	const isOpen = () => root.classList.contains( 'is-open' );

	const reduceMotion = window.matchMedia( '(prefers-reduced-motion: reduce)' );
	let closing = null;

	const setOpen = ( open, moveFocus ) => {
		const wasOpen = isOpen();
		// Animate only when the button is pressed (moveFocus), not when a page loads with the panel open.
		const animate = moveFocus && ! reduceMotion.matches;
		clearTimeout( closing );
		panel.classList.remove( 'is-opening', 'is-closing' );
		root.classList.remove( 'is-closing' );
		if ( open ) {
			panel.hidden = false;
			if ( animate ) {
				panel.classList.add( 'is-opening' );
				panel.addEventListener( 'animationend', () => panel.classList.remove( 'is-opening' ), { once: true } );
			}
		} else {
			root.querySelector( '.specimen__tooltip' ).hidden = true;
			const openMenu = panel.querySelector( '.specimen__menu:not([hidden])' );
			if ( openMenu ) {
				openMenu.hidden = true;
				panel.querySelector( '.specimen__more-toggle' ).setAttribute( 'aria-expanded', 'false' );
			}
			if ( animate && ! panel.hidden ) {
				panel.classList.add( 'is-closing' );
				root.classList.add( 'is-closing' );
				closing = setTimeout( () => {
					panel.hidden = true;
					panel.classList.remove( 'is-closing' );
					root.classList.remove( 'is-closing' );
				}, 150 );
			} else {
				panel.hidden = true;
			}
		}
		toggles().forEach( ( element ) => element.setAttribute( 'aria-expanded', open ? 'true' : 'false' ) );
		// The admin bar item keeps its highlighted look while the panel is open, like an open admin bar menu.
		if ( adminBarItem ) {
			adminBarItem.parentElement.classList.toggle( 'hover', open );
		}
		root.classList.toggle( 'is-open', open );
		// The current presets in view in rows that scroll, once the panel is laid out.
		if ( open ) {
			requestAnimationFrame( () => {
				panel.querySelectorAll( '.specimen__body .specimen__grid' ).forEach( centerPicked );
				showPicked();
			} );
		}
		try {
			localStorage.setItem( 'specimenOpen', open ? '1' : '0' );
		} catch ( e ) {}
		// "specimen:open" and ":close" on the document, for scripts that follow the panel, like a
		// demo bar's own toggle. Also when a page loads with the panel open.
		if ( open !== wasOpen ) {
			document.dispatchEvent( new CustomEvent( 'specimen:' + ( open ? 'open' : 'close' ) ) );
		}
		if ( open && moveFocus ) {
			const target = panel.querySelector( '.specimen__tile[aria-pressed="true"]' ) || panel.querySelector( '.specimen__tile' );
			if ( target ) {
				target.focus();
			}
		}
	};

	/*
	 * A dark or a light button, whichever stands out more against the page's background color. Background images
	 * and gradients can't be measured, and colors the browser doesn't give as rgb() keep the dark button.
	 */
	const getBackground = () => {
		for ( const element of [ document.body, document.documentElement ] ) {
			const match = getComputedStyle( element ).backgroundColor.match( /^rgba?\(([^)]+)\)$/ );
			if ( match ) {
				const [ r, g, b, a = 1 ] = match[ 1 ].split( /[\s,/]+/ ).filter( Boolean ).map( Number );
				if ( a >= 0.5 ) {
					return [ r, g, b ];
				}
			}
		}
		return null;
	};

	// Relative luminance, as in WCAG.
	const luminance = ( rgb ) => {
		const [ r, g, b ] = rgb.map( ( value ) => {
			const channel = value / 255;
			return channel <= 0.03928 ? channel / 12.92 : Math.pow( ( channel + 0.055 ) / 1.055, 2.4 );
		} );
		return 0.2126 * r + 0.7152 * g + 0.0722 * b;
	};

	const background = getBackground();
	if ( background ) {
		const page = luminance( background );
		const againstDark = ( page + 0.05 ) / ( luminance( [ 30, 30, 30 ] ) + 0.05 );
		const againstLight = 1.05 / ( page + 0.05 );
		root.dataset.tone = againstLight > againstDark ? 'light' : 'dark';
	}

	// The inline script after the markup may have shown the panel already, as it was left. Back to the markup as it
	// was, in this same frame, so the panel opens the usual way below and "specimen:open" fires.
	if ( root.classList.contains( 'is-restoring' ) ) {
		root.classList.remove( 'is-open', 'is-restoring' );
		panel.hidden = true;
		panel.querySelectorAll( '.specimen__details:not([hidden])' ).forEach( ( view ) => {
			view.hidden = true;
			view.style.minHeight = '';
		} );
		panel.querySelector( '.specimen__body' ).hidden = false;
	}

	let startOpen = false;
	try {
		startOpen = '1' === localStorage.getItem( 'specimenOpen' );
	} catch ( e ) {}
	setOpen( startOpen, false );
	root.hidden = false;

	// Return the focus to the toggle that opened the panel, or the floating button, whichever is on screen.
	const returnFocus = () => {
		const target = [ opener, toggle ].find( isVisible );
		if ( target ) {
			target.focus();
		}
	};

	// One listener for every toggle, wherever it is and whenever it was added.
	document.addEventListener( 'click', ( event ) => {
		const element = event.target.closest( '[data-specimen-toggle]' );
		if ( ! element ) {
			return;
		}
		event.preventDefault();
		if ( isOpen() ) {
			setOpen( false, true );
			returnFocus();
		} else {
			opener = element;
			setOpen( true, true );
		}
	} );

	root.addEventListener( 'keydown', ( event ) => {
		if ( 'Escape' === event.key && isOpen() ) {
			setOpen( false );
			returnFocus();
		}
	} );

	/*
	 * The details views get their group's tiles as a row at the top, to pick another preset without leaving them.
	 * They're copies, made before the tiles get their listeners, so they work like the originals.
	 */
	panel.querySelectorAll( '.specimen__grid--row' ).forEach( ( row ) => {
		const grid = panel.querySelector( '.specimen__grid--' + row.dataset.group );
		if ( grid ) {
			grid.querySelectorAll( '.specimen__tile' ).forEach( ( tile ) => row.append( tile.cloneNode( true ) ) );
		}
	} );

	/* The tiles. */

	panel.querySelectorAll( '.specimen__tile' ).forEach( ( tile ) =>
		tile.addEventListener( 'click', ( event ) => {
			// Picked with the keyboard (Enter or Space give a click with no pointer), the focus goes back to the
			// picked tile after the reload, in the same view, rather than starting over at the top of the page.
			if ( 0 === event.detail ) {
				try {
					sessionStorage.setItem( 'specimenFocus', JSON.stringify( { group: tile.dataset.group, details: !! tile.closest( '.specimen__details' ) } ) );
				} catch ( e ) {}
			}
			// Picked among the groups, that group's current preset is scrolled into view after the reload.
			if ( ! tile.closest( '.specimen__details' ) ) {
				try {
					sessionStorage.setItem( 'specimenPicked', tile.dataset.group );
				} catch ( e ) {}
			}
			pick( tile.dataset.group, tile.dataset.slug );
		} )
	);

	/*
	 * One tab stop per group: Tab lands on the picked tile (or the first), and the arrow keys move through the
	 * grid by its columns, Home and End to the ends. Moving doesn't pick, since every pick reloads the page; Enter
	 * and Space do.
	 */
	panel.querySelectorAll( '.specimen__grid' ).forEach( ( grid ) => {
		const tiles = Array.from( grid.querySelectorAll( '.specimen__tile' ) );
		const current = tiles.find( ( tile ) => 'true' === tile.getAttribute( 'aria-pressed' ) ) || tiles[ 0 ];
		tiles.forEach( ( tile ) => ( tile.tabIndex = tile === current ? 0 : -1 ) );

		grid.addEventListener( 'keydown', ( event ) => {
			const index = tiles.indexOf( document.activeElement );
			if ( index < 0 ) {
				return;
			}
			const columns = getComputedStyle( grid ).gridTemplateColumns.split( ' ' ).length;
			const step = 'rtl' === getComputedStyle( grid ).direction ? -1 : 1;
			const moves = {
				ArrowRight: index + step,
				ArrowLeft: index - step,
				ArrowDown: index + columns,
				ArrowUp: index - columns,
				Home: 0,
				End: tiles.length - 1,
			};
			if ( ! ( event.key in moves ) ) {
				return;
			}
			event.preventDefault();
			const next = tiles[ moves[ event.key ] ];
			if ( next ) {
				tiles[ index ].tabIndex = -1;
				next.tabIndex = 0;
				next.focus();
			}
		} );
	} );

	/*
	 * Copy link: this page's address with the current choice in it, built here so it works on cached pages. It
	 * reads "Link copied" for a moment (also for screen readers), then the menu closes.
	 */
	const copyLink = panel.querySelector( '.specimen__copy-link' );
	if ( copyLink ) {
		const copyLabel = copyLink.querySelector( 'span' );
		const copyStatus = panel.querySelector( '.specimen__menu-status' );
		const label = copyLabel.textContent;
		let closing = null;

		const copyText = ( text ) => {
			if ( navigator.clipboard && window.isSecureContext ) {
				return navigator.clipboard.writeText( text );
			}
			// Without the Clipboard API (like on http:// sites other than localhost), the older way.
			const field = document.createElement( 'textarea' );
			field.value = text;
			field.setAttribute( 'readonly', '' );
			field.style.position = 'fixed';
			field.style.opacity = '0';
			document.body.append( field );
			field.select();
			const copied = document.execCommand( 'copy' );
			field.remove();
			return copied ? Promise.resolve() : Promise.reject();
		};

		copyLink.addEventListener( 'click', () => {
			if ( 'true' === copyLink.getAttribute( 'aria-disabled' ) ) {
				return;
			}
			const url = new URL( window.location.href );
			url.searchParams.set( config.queryVar, [ selection.style, selection.color, selection.typography ].join( '.' ) );
			url.hash = '';
			copyText( url.href ).then(
				() => {
					clearTimeout( closing );
					copyLabel.textContent = config.i18n.linkCopied;
					copyStatus.textContent = config.i18n.linkCopied;
					closing = setTimeout( () => {
						setMenu( false );
						moreToggle.focus();
						copyLabel.textContent = label;
						copyStatus.textContent = '';
					}, 1000 );
				},
				() => {}
			);
		} );
	}

	const reset = panel.querySelector( '.specimen__reset' );
	if ( reset ) {
		reset.addEventListener( 'click', () => {
			// Reset styles is there but disabled while nothing is picked, like in the Site Editor.
			if ( 'true' === reset.getAttribute( 'aria-disabled' ) ) {
				return;
			}
			resetSelection();
		} );
	}

	/*
	 * The ⋮ menu in the header, with Edit styles, Plugin settings and the developer tools for users who can, then
	 * Copy link and Reset styles. Like the Site Editor's menus: arrow keys, Home and End move between items, Escape and Tab close it,
	 * and so does a click outside.
	 */
	const moreToggle = panel.querySelector( '.specimen__more-toggle' );
	const menu = panel.querySelector( '.specimen__menu' );
	const menuItems = () =>
		Array.from( menu.querySelectorAll( '[role="menuitem"]' ) ).filter( ( item ) => 'true' !== item.getAttribute( 'aria-disabled' ) );

	/*
	 * Keep the menu above the bottom strip, where the Close button is, on short screens: it gets the room between
	 * its top and the strip, and scrolls when it needs more.
	 */
	const fitMenu = () => {
		const panelRect = panel.getBoundingClientRect();
		const strip = parseFloat( getComputedStyle( panel ).paddingBlockEnd ) || 0;
		const room = Math.min( panelRect.bottom - strip, window.innerHeight ) - menu.getBoundingClientRect().top - 8;
		menu.style.maxHeight = Math.max( room, 120 ) + 'px';
	};

	const setMenu = ( open, focusItem ) => {
		if ( ! menu ) {
			return;
		}
		menu.hidden = ! open;
		moreToggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		if ( open ) {
			fitMenu();
		}
		if ( open && focusItem ) {
			menuItems()[ 0 ]?.focus();
		}
	};

	if ( menu ) {
		moreToggle.addEventListener( 'click', () => setMenu( menu.hidden, true ) );
		moreToggle.addEventListener( 'keydown', ( event ) => {
			if ( 'ArrowDown' === event.key || 'ArrowUp' === event.key ) {
				event.preventDefault();
				setMenu( true, false );
				const items = menuItems();
				items[ 'ArrowUp' === event.key ? items.length - 1 : 0 ]?.focus();
			}
		} );
		menu.addEventListener( 'keydown', ( event ) => {
			const items = menuItems();
			const index = items.indexOf( document.activeElement );
			const moves = { ArrowDown: index + 1, ArrowUp: index - 1, Home: 0, End: items.length - 1 };
			if ( event.key in moves ) {
				event.preventDefault();
				items[ ( moves[ event.key ] + items.length ) % items.length ]?.focus();
			} else if ( 'Escape' === event.key ) {
				// Close the menu, not the panel.
				event.stopPropagation();
				setMenu( false );
				moreToggle.focus();
			} else if ( 'Tab' === event.key ) {
				setMenu( false );
			}
		} );
		menu.addEventListener( 'click', ( event ) => {
			const item = event.target.closest( '[role="menuitem"]' );
			// Copy link closes the menu itself, after saying the link was copied.
			if ( item && 'true' !== item.getAttribute( 'aria-disabled' ) && ! item.classList.contains( 'specimen__copy-link' ) ) {
				setMenu( false );
			}
		} );
		document.addEventListener( 'click', ( event ) => {
			if ( ! menu.hidden && ! event.target.closest( '.specimen__more' ) ) {
				setMenu( false );
			}
		} );
		window.addEventListener( 'resize', () => {
			if ( ! menu.hidden ) {
				fitMenu();
			}
		} );
	}

	/*
	 * The details views of Colors and Typography, in place of the groups: the panel keeps its height and the view
	 * scrolls. Colors are resolved here, so every CSS color format and custom property works, and contrast is
	 * worked out from the colors as the page shows them.
	 */
	const body = panel.querySelector( '.specimen__body' );
	let detailsOpen = null;

	// A style value as CSS: "var:preset|color|base" becomes var(--wp--preset--color--base).
	const toCss = ( value ) =>
		String( value ).replace( /^var:(preset|custom)\|(.+)$/, ( match, kind, rest ) => 'var(--wp--' + kind + '--' + rest.split( '|' ).map( ( part ) => part.replace( /([a-z])([A-Z0-9])/g, '$1-$2' ).toLowerCase() ).join( '--' ) + ')' );

	// A color as the page shows it, in sRGB: through a hidden element (for custom properties) and a canvas (for any
	// color format the browser knows).
	let canvasContext = null;
	const toRgb = ( value ) => {
		if ( ! value ) {
			return null;
		}
		const probe = document.createElement( 'span' );
		probe.style.display = 'none';
		probe.style.color = toCss( value );
		document.body.append( probe );
		const computed = getComputedStyle( probe ).color;
		probe.remove();
		if ( ! canvasContext ) {
			const canvas = document.createElement( 'canvas' );
			canvas.width = 1;
			canvas.height = 1;
			canvasContext = canvas.getContext( '2d', { willReadFrequently: true } );
		}
		canvasContext.clearRect( 0, 0, 1, 1 );
		canvasContext.fillStyle = '#000';
		canvasContext.fillStyle = computed;
		canvasContext.fillRect( 0, 0, 1, 1 );
		const [ r, g, b, a ] = canvasContext.getImageData( 0, 0, 1, 1 ).data;
		return a ? [ r, g, b ] : null;
	};

	const contrast = ( one, two ) => {
		const [ light, dark ] = [ luminance( one ), luminance( two ) ].sort( ( x, y ) => y - x );
		return ( light + 0.05 ) / ( dark + 0.05 );
	};

	// "12.6:1" and a WCAG label: AAA from 7:1, AA from 4.5:1, AA for large text from 3:1.
	const showRatio = ( element, ratio ) => {
		const text = ( Math.floor( ratio * 10 ) / 10 ).toFixed( 1 ) + ':1';
		const level = ratio >= 7 ? 'aaa' : ratio >= 4.5 ? 'aa' : ratio >= 3 ? 'large' : 'fail';
		const label = document.createElement( 'span' );
		label.className = 'specimen__badge is-' + level;
		label.textContent = config.i18n.levels[ level ];
		// The large-text rule, where it makes the difference.
		if ( 'large' === level ) {
			label.title = config.i18n.largeOnly;
		}
		element.replaceChildren( text, label );
	};

	const fillColors = ( view ) => {
		if ( view.dataset.filled ) {
			return;
		}
		view.dataset.filled = '1';
		const pairs = view.querySelector( '.specimen__pairs' );
		const background = toRgb( pairs && pairs.dataset.background ) || toRgb( getComputedStyle( document.body ).backgroundColor ) || [ 255, 255, 255 ];
		let measured = 0;
		let passing = 0;
		view.querySelectorAll( '.specimen__pair' ).forEach( ( pair ) => {
			const fg = toRgb( pair.dataset.fg );
			const bg = toRgb( pair.dataset.bg ) || background;
			const sample = pair.querySelector( '.specimen__pair-sample' );
			sample.style.color = toCss( pair.dataset.fg );
			sample.style.backgroundColor = 'rgb(' + bg.join( ',' ) + ')';
			if ( fg ) {
				const ratio = contrast( fg, bg );
				showRatio( pair.querySelector( '.specimen__ratio' ), ratio );
				measured++;
				passing += ratio >= 4.5 ? 1 : 0;
				// What text needs, after the colors of pairs that fall short of it.
				if ( ratio < 4.5 ) {
					const need = document.createElement( 'span' );
					need.className = 'specimen__pair-need';
					// The dot goes with it, so a wrap leaves no dot at the end of the line.
					need.textContent = '· ' + config.i18n.needs;
					pair.querySelector( '.specimen__pair-colors' ).append( ' ', need );
				}
			}
		} );
		view.querySelectorAll( '.specimen__color' ).forEach( ( row ) => {
			row.querySelector( '.specimen__color-swatch' ).style.background = row.dataset.color;
		} );
		// "All 6 pass AA (4.5:1)." or "4 of 6 pass AA (4.5:1).", before the rows.
		const summary = view.querySelector( '.specimen__details-intro' );
		if ( summary && measured ) {
			summary.textContent = passing === measured ? config.i18n.allPass.replace( '%d', measured ) : config.i18n.somePass.replace( '%1$d', passing ).replace( '%2$d', measured );
		}
	};

	// The open details view is remembered, so picking a preset in it reloads straight back into it.
	const rememberDetails = ( group ) => {
		try {
			if ( group ) {
				localStorage.setItem( 'specimenDetails', group );
			} else {
				localStorage.removeItem( 'specimenDetails' );
			}
		} catch ( e ) {}
	};

	const setDetails = ( group, moveFocus = true ) => {
		const opening = group ? panel.querySelector( '#specimen-details-' + group ) : null;
		const current = detailsOpen;
		if ( current ) {
			current.hidden = true;
			current.style.minHeight = '';
		}
		panel.querySelectorAll( '[data-specimen-details]' ).forEach( ( button ) => button.setAttribute( 'aria-expanded', String( button.dataset.specimenDetails === group ) ) );
		if ( opening ) {
			// At least the groups' height, so the panel only grows; the stylesheet lets it grow to the screen's height.
			const height = body.offsetHeight;
			body.hidden = true;
			opening.hidden = false;
			opening.style.minHeight = height + 'px';
			if ( 'color' === group ) {
				fillColors( opening );
			}
			opening.querySelector( '.specimen__details-body' ).scrollTop = 0;
			// The current preset in view in the row of tiles.
			centerPicked( opening.querySelector( '.specimen__grid--row' ) );
			if ( moveFocus ) {
				opening.querySelector( '.specimen__details-back' ).focus();
			}
		} else {
			body.hidden = false;
			// Hidden behind a details view when the panel opened, the rows weren't scrolled yet.
			body.querySelectorAll( '.specimen__grid' ).forEach( centerPicked );
			showPicked();
		}
		detailsOpen = opening;
		rememberDetails( opening ? group : null );
		return current;
	};

	panel.querySelectorAll( '[data-specimen-details]' ).forEach( ( button ) =>
		button.addEventListener( 'click', () => {
			root.querySelector( '.specimen__tooltip' ).hidden = true;
			setDetails( button.dataset.specimenDetails );
		} )
	);

	panel.querySelectorAll( '.specimen__details-back' ).forEach( ( back ) =>
		back.addEventListener( 'click', () => {
			const closed = setDetails( null );
			const button = closed && panel.querySelector( '[data-specimen-details="' + closed.id.replace( 'specimen-details-', '' ) + '"]' );
			if ( button ) {
				button.focus();
			}
		} )
	);

	// Back to the groups when the panel closes.
	document.addEventListener( 'specimen:close', () => {
		if ( detailsOpen ) {
			setDetails( null );
		}
	} );

	// Back into the details view a preset was picked in, after the reload.
	try {
		const remembered = localStorage.getItem( 'specimenDetails' );
		if ( remembered && isOpen() && panel.querySelector( '#specimen-details-' + remembered ) ) {
			setDetails( remembered, false );
		} else if ( remembered ) {
			rememberDetails( null );
		}
	} catch ( e ) {}

	// Back where the page was before the pick: once now, and again when images and fonts have loaded and moved
	// things, unless the page has been scrolled since. Not when the address points to an anchor.
	try {
		const saved = JSON.parse( sessionStorage.getItem( 'specimenScroll' ) || 'null' );
		sessionStorage.removeItem( 'specimenScroll' );
		if ( saved && saved.y > 0 && saved.path === window.location.pathname && Date.now() - saved.time < 30000 && ! window.location.hash ) {
			const restore = () => window.scrollTo( { top: saved.y, behavior: 'instant' } );
			restore();
			const restored = window.scrollY;
			window.addEventListener( 'load', () => {
				if ( Math.abs( window.scrollY - restored ) < 2 ) {
					restore();
				}
			}, { once: true } );
		}
	} catch ( e ) {}

	// After a pick with the keyboard, the focus on the picked tile, where it was picked: in the details or the panel.
	try {
		const focus = JSON.parse( sessionStorage.getItem( 'specimenFocus' ) || 'null' );
		sessionStorage.removeItem( 'specimenFocus' );
		if ( focus && isOpen() ) {
			const where = focus.details && detailsOpen ? detailsOpen.querySelector( '.specimen__grid--row' ) : body.querySelector( '.specimen__grid--' + focus.group );
			const picked = where && where.querySelector( '.specimen__tile[aria-pressed="true"]' );
			if ( picked ) {
				picked.focus( { preventScroll: true } );
			}
		}
	} catch ( e ) {}

	/*
	 * Folded sections (the palette, the font sizes) open and close in place. They start folded, on every screen;
	 * after that, each stays as it was last left (localStorage specimenFold, by section), across picks and reloads.
	 */
	let folds = {};
	try {
		folds = JSON.parse( localStorage.getItem( 'specimenFold' ) || '{}' ) || {};
	} catch ( e ) {}
	const setFold = ( fold, open ) => {
		fold.classList.toggle( 'is-open', open );
		fold.querySelector( '.specimen__fold-toggle' ).setAttribute( 'aria-expanded', String( open ) );
	};
	panel.querySelectorAll( '.specimen__fold' ).forEach( ( fold ) => {
		const key = fold.dataset.fold;
		setFold( fold, true === folds[ key ] );
		// The chevron turns only when the section is toggled, not as it's set up after the page loads.
		requestAnimationFrame( () => requestAnimationFrame( () => fold.classList.add( 'is-ready' ) ) );
		fold.querySelector( '.specimen__fold-toggle' ).addEventListener( 'click', () => {
			const open = ! fold.classList.contains( 'is-open' );
			setFold( fold, open );
			folds[ key ] = open;
			try {
				localStorage.setItem( 'specimenFold', JSON.stringify( folds ) );
			} catch ( e ) {}
		} );
	} );

	// Values copy on click, and read "Copied" for a moment.
	panel.querySelectorAll( '.specimen__copy-value' ).forEach( ( button ) =>
		button.addEventListener( 'click', () => {
			if ( ! navigator.clipboard ) {
				return;
			}
			navigator.clipboard.writeText( button.dataset.value ).then( () => {
				const label = button.querySelector( '.specimen__copy-text' );
				const text = button.dataset.label || label.textContent;
				button.dataset.label = text;
				label.textContent = config.i18n.copied;
				const status = button.closest( '.specimen__details' ).querySelector( '.specimen__details-status' );
				status.textContent = config.i18n.copied;
				setTimeout( () => {
					label.textContent = text;
					status.textContent = '';
				}, 1200 );
			}, () => {} );
		} )
	);

	/*
	 * A tile's name shows in a tooltip on hover and keyboard focus, like in the Site Editor. It's positioned on the
	 * page rather than in the panel, so the panel's scrolling doesn't clip it.
	 */
	const tooltip = root.querySelector( '.specimen__tooltip' );

	const showTooltip = ( tile ) => {
		// The name, with a typography preset's fonts on a line of their own.
		tooltip.textContent = tile.dataset.name;
		if ( tile.dataset.fonts ) {
			const fonts = document.createElement( 'span' );
			fonts.className = 'specimen__tooltip-fonts';
			fonts.textContent = tile.dataset.fonts;
			tooltip.append( fonts );
		}
		if ( tile.dataset.issues ) {
			const issues = document.createElement( 'span' );
			issues.className = 'specimen__tooltip-issues';
			issues.textContent = tile.dataset.issues;
			tooltip.append( issues );
		}
		tooltip.hidden = false;
		// Measure at the top left corner, at its natural width: where the last tooltip was, near the edge, the text
		// can wrap and give a wrong size. Then keep that width, so it doesn't wrap again where it's placed.
		tooltip.style.left = '0px';
		tooltip.style.top = '0px';
		tooltip.style.width = '';
		const rect = tile.getBoundingClientRect();
		const width = Math.ceil( tooltip.getBoundingClientRect().width );
		tooltip.style.width = width + 'px';
		// The page's width without a scrollbar, which window.innerWidth includes.
		const pageWidth = document.documentElement.clientWidth;
		const left = Math.min( Math.max( 8, rect.left + rect.width / 2 - width / 2 ), pageWidth - width - 8 );
		const above = rect.top - tooltip.offsetHeight - 6;
		tooltip.style.left = left + 'px';
		tooltip.style.top = ( above > 8 ? above : rect.bottom + 6 ) + 'px';
	};

	const hideTooltip = () => {
		tooltip.hidden = true;
	};

	// The tiles, and the pencils that edit a group in the Site Editor.
	panel.querySelectorAll( '.specimen__tile, .specimen__details-edit' ).forEach( ( tile ) => {
		tile.addEventListener( 'mouseenter', () => showTooltip( tile ) );
		tile.addEventListener( 'mouseleave', hideTooltip );
		tile.addEventListener( 'focus', () => {
			if ( tile.matches( ':focus-visible' ) ) {
				showTooltip( tile );
			}
		} );
		tile.addEventListener( 'blur', hideTooltip );
	} );
	panel.querySelector( '.specimen__body' ).addEventListener( 'scroll', hideTooltip, { passive: true } );
} )();
