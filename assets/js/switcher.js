( function () {
	const root = document.getElementById( 'svs' );
	const config = window.styleVariationSwitcher;
	if ( ! root || ! config ) {
		return;
	}
	const toggle = root.querySelector( '.svs__toggle' );
	const panel = root.querySelector( '.svs__panel' );

	/*
	 * A row of tiles scrolled sideways so its current preset is in the middle, where the row scrolls (on phones, and
	 * in the details view). Only the row moves, never the panel or the page.
	 */
	function centerPicked( row ) {
		const picked = row.querySelector( '.svs__tile[aria-pressed="true"]' );
		if ( ! picked || row.scrollWidth <= row.clientWidth ) {
			return;
		}
		const rowRect = row.getBoundingClientRect();
		const tileRect = picked.getBoundingClientRect();
		row.scrollLeft += tileRect.left + tileRect.width / 2 - ( rowRect.left + rowRect.width / 2 );
	}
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
			( 'https:' === window.location.protocol ? ';Secure' : '' ) +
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

	/*
	 * Tell other scripts what was picked, before the page reloads, like for analytics: a
	 * "style-variation-switcher:pick" event on the document, with the group and slug picked (null and "" for Reset
	 * styles) and the whole new selection. Use navigator.sendBeacon() to send it, since the page reloads right away.
	 */
	const announce = ( group, slug ) =>
		document.dispatchEvent(
			new CustomEvent( 'style-variation-switcher:pick', {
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
	 * Pick buttons, anywhere on the page: data-svs-pick="color:dark" picks the "dark" color preset, "color:" the
	 * theme's own colors, and "reset" resets all three. Buttons are marked with aria-pressed for the current
	 * selection. On a link to style_variation_switcher_get_url(), people without the switcher's script still get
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

	document.querySelectorAll( 'button[data-svs-pick]' ).forEach( ( button ) => {
		const target = parsePick( button.dataset.svsPick );
		if ( target ) {
			const pressed = target.group
				? selection[ target.group ] === target.slug
				: ! Object.values( selection ).some( Boolean );
			button.setAttribute( 'aria-pressed', pressed ? 'true' : 'false' );
		}
	} );

	document.addEventListener( 'click', ( event ) => {
		const element = event.target.closest( '[data-svs-pick]' );
		if ( ! element ) {
			return;
		}
		const target = parsePick( element.dataset.svsPick );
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
	 * Opening and closing the panel. Any element with data-svs-toggle opens and closes it: the floating button, the
	 * admin bar item, and toggles printed with style_variation_switcher_toggle() anywhere on the page.
	 */

	const toggles = () => document.querySelectorAll( '[data-svs-toggle]' );

	// The admin bar item is a link (that's what the admin bar prints); make it a toggle button.
	const adminBarItem = document.querySelector( '#wp-admin-bar-style-variation-switcher > .ab-item' );
	if ( adminBarItem ) {
		adminBarItem.setAttribute( 'data-svs-toggle', '' );
		adminBarItem.setAttribute( 'role', 'button' );
		adminBarItem.setAttribute( 'aria-controls', 'svs-panel' );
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
			root.querySelector( '.svs__tooltip' ).hidden = true;
			const openMenu = panel.querySelector( '.svs__menu:not([hidden])' );
			if ( openMenu ) {
				openMenu.hidden = true;
				panel.querySelector( '.svs__more-toggle' ).setAttribute( 'aria-expanded', 'false' );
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
			requestAnimationFrame( () => panel.querySelectorAll( '.svs__body .svs__grid' ).forEach( centerPicked ) );
		}
		try {
			localStorage.setItem( 'svsOpen', open ? '1' : '0' );
		} catch ( e ) {}
		// "style-variation-switcher:open" and ":close" on the document, for scripts that follow the panel, like a
		// demo bar's own toggle. Also when a page loads with the panel open.
		if ( open !== wasOpen ) {
			document.dispatchEvent( new CustomEvent( 'style-variation-switcher:' + ( open ? 'open' : 'close' ) ) );
		}
		if ( open && moveFocus ) {
			const target = panel.querySelector( '.svs__tile[aria-pressed="true"]' ) || panel.querySelector( '.svs__tile' );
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

	let startOpen = false;
	try {
		startOpen = '1' === localStorage.getItem( 'svsOpen' );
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
		const element = event.target.closest( '[data-svs-toggle]' );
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
	panel.querySelectorAll( '.svs__grid--row' ).forEach( ( row ) => {
		const grid = panel.querySelector( '.svs__grid--' + row.dataset.group );
		if ( grid ) {
			grid.querySelectorAll( '.svs__tile' ).forEach( ( tile ) => row.append( tile.cloneNode( true ) ) );
		}
	} );

	/* The tiles. */

	panel.querySelectorAll( '.svs__tile' ).forEach( ( tile ) =>
		tile.addEventListener( 'click', ( event ) => {
			// Picked with the keyboard (Enter or Space give a click with no pointer), the focus goes back to the
			// picked tile after the reload, in the same view, rather than starting over at the top of the page.
			if ( 0 === event.detail ) {
				try {
					sessionStorage.setItem( 'svsFocus', JSON.stringify( { group: tile.dataset.group, details: !! tile.closest( '.svs__details' ) } ) );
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
	panel.querySelectorAll( '.svs__grid' ).forEach( ( grid ) => {
		const tiles = Array.from( grid.querySelectorAll( '.svs__tile' ) );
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
	const copyLink = panel.querySelector( '.svs__copy-link' );
	if ( copyLink ) {
		const copyLabel = copyLink.querySelector( 'span' );
		const copyStatus = panel.querySelector( '.svs__menu-status' );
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

	const reset = panel.querySelector( '.svs__reset' );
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
	const moreToggle = panel.querySelector( '.svs__more-toggle' );
	const menu = panel.querySelector( '.svs__menu' );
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
			if ( item && 'true' !== item.getAttribute( 'aria-disabled' ) && ! item.classList.contains( 'svs__copy-link' ) ) {
				setMenu( false );
			}
		} );
		document.addEventListener( 'click', ( event ) => {
			if ( ! menu.hidden && ! event.target.closest( '.svs__more' ) ) {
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
	const body = panel.querySelector( '.svs__body' );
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
		label.className = 'svs__badge is-' + level;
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
		const pairs = view.querySelector( '.svs__pairs' );
		const background = toRgb( pairs && pairs.dataset.background ) || toRgb( getComputedStyle( document.body ).backgroundColor ) || [ 255, 255, 255 ];
		let measured = 0;
		let passing = 0;
		view.querySelectorAll( '.svs__pair' ).forEach( ( pair ) => {
			const fg = toRgb( pair.dataset.fg );
			const bg = toRgb( pair.dataset.bg ) || background;
			const sample = pair.querySelector( '.svs__pair-sample' );
			sample.style.color = toCss( pair.dataset.fg );
			sample.style.backgroundColor = 'rgb(' + bg.join( ',' ) + ')';
			if ( fg ) {
				const ratio = contrast( fg, bg );
				showRatio( pair.querySelector( '.svs__ratio' ), ratio );
				measured++;
				passing += ratio >= 4.5 ? 1 : 0;
				// What text needs, after the colors of pairs that fall short of it.
				if ( ratio < 4.5 ) {
					const need = document.createElement( 'span' );
					need.className = 'svs__pair-need';
					// The dot goes with it, so a wrap leaves no dot at the end of the line.
					need.textContent = '· ' + config.i18n.needs;
					pair.querySelector( '.svs__pair-colors' ).append( ' ', need );
				}
			}
		} );
		view.querySelectorAll( '.svs__color' ).forEach( ( row ) => {
			row.querySelector( '.svs__color-swatch' ).style.background = row.dataset.color;
		} );
		// "All 6 pass AA (4.5:1)." or "4 of 6 pass AA (4.5:1).", before the rows.
		const summary = view.querySelector( '.svs__details-intro' );
		if ( summary && measured ) {
			summary.textContent = passing === measured ? config.i18n.allPass.replace( '%d', measured ) : config.i18n.somePass.replace( '%1$d', passing ).replace( '%2$d', measured );
		}
	};

	// The open details view is remembered, so picking a preset in it reloads straight back into it.
	const rememberDetails = ( group ) => {
		try {
			if ( group ) {
				localStorage.setItem( 'svsDetails', group );
			} else {
				localStorage.removeItem( 'svsDetails' );
			}
		} catch ( e ) {}
	};

	const setDetails = ( group, moveFocus = true ) => {
		const opening = group ? panel.querySelector( '#svs-details-' + group ) : null;
		const current = detailsOpen;
		if ( current ) {
			current.hidden = true;
			current.style.minHeight = '';
		}
		panel.querySelectorAll( '[data-svs-details]' ).forEach( ( button ) => button.setAttribute( 'aria-expanded', String( button.dataset.svsDetails === group ) ) );
		if ( opening ) {
			// At least the groups' height, so the panel only grows; the stylesheet lets it grow to the screen's height.
			const height = body.offsetHeight;
			body.hidden = true;
			opening.hidden = false;
			opening.style.minHeight = height + 'px';
			if ( 'color' === group ) {
				fillColors( opening );
			}
			opening.querySelector( '.svs__details-body' ).scrollTop = 0;
			// The current preset in view in the row of tiles.
			centerPicked( opening.querySelector( '.svs__grid--row' ) );
			if ( moveFocus ) {
				opening.querySelector( '.svs__details-back' ).focus();
			}
		} else {
			body.hidden = false;
			// Hidden behind a details view when the panel opened, the rows weren't scrolled yet.
			body.querySelectorAll( '.svs__grid' ).forEach( centerPicked );
		}
		detailsOpen = opening;
		rememberDetails( opening ? group : null );
		return current;
	};

	panel.querySelectorAll( '[data-svs-details]' ).forEach( ( button ) =>
		button.addEventListener( 'click', () => {
			root.querySelector( '.svs__tooltip' ).hidden = true;
			setDetails( button.dataset.svsDetails );
		} )
	);

	panel.querySelectorAll( '.svs__details-back' ).forEach( ( back ) =>
		back.addEventListener( 'click', () => {
			const closed = setDetails( null );
			const button = closed && panel.querySelector( '[data-svs-details="' + closed.id.replace( 'svs-details-', '' ) + '"]' );
			if ( button ) {
				button.focus();
			}
		} )
	);

	// Back to the groups when the panel closes.
	document.addEventListener( 'style-variation-switcher:close', () => {
		if ( detailsOpen ) {
			setDetails( null );
		}
	} );

	// Back into the details view a preset was picked in, after the reload.
	try {
		const remembered = localStorage.getItem( 'svsDetails' );
		if ( remembered && isOpen() && panel.querySelector( '#svs-details-' + remembered ) ) {
			setDetails( remembered, false );
		} else if ( remembered ) {
			rememberDetails( null );
		}
	} catch ( e ) {}

	// After a pick with the keyboard, the focus on the picked tile, where it was picked: in the details or the panel.
	try {
		const focus = JSON.parse( sessionStorage.getItem( 'svsFocus' ) || 'null' );
		sessionStorage.removeItem( 'svsFocus' );
		if ( focus && isOpen() ) {
			const where = focus.details && detailsOpen ? detailsOpen.querySelector( '.svs__grid--row' ) : body.querySelector( '.svs__grid--' + focus.group );
			const picked = where && where.querySelector( '.svs__tile[aria-pressed="true"]' );
			if ( picked ) {
				picked.focus( { preventScroll: true } );
			}
		}
	} catch ( e ) {}

	/*
	 * Folded sections (the palette, the font sizes) open and close in place. They're open at first on larger screens
	 * and folded on phones; after that, each stays as it was last left (localStorage svsFold, by section), across
	 * picks and reloads.
	 */
	let folds = {};
	try {
		folds = JSON.parse( localStorage.getItem( 'svsFold' ) || '{}' ) || {};
	} catch ( e ) {}
	const openAtFirst = ! window.matchMedia( '(max-width: 600px)' ).matches;
	const setFold = ( fold, open ) => {
		fold.classList.toggle( 'is-open', open );
		fold.querySelector( '.svs__fold-toggle' ).setAttribute( 'aria-expanded', String( open ) );
	};
	panel.querySelectorAll( '.svs__fold' ).forEach( ( fold ) => {
		const key = fold.dataset.fold;
		setFold( fold, 'boolean' === typeof folds[ key ] ? folds[ key ] : openAtFirst );
		// The chevron turns only when the section is toggled, not as it's set up after the page loads.
		requestAnimationFrame( () => requestAnimationFrame( () => fold.classList.add( 'is-ready' ) ) );
		fold.querySelector( '.svs__fold-toggle' ).addEventListener( 'click', () => {
			const open = ! fold.classList.contains( 'is-open' );
			setFold( fold, open );
			folds[ key ] = open;
			try {
				localStorage.setItem( 'svsFold', JSON.stringify( folds ) );
			} catch ( e ) {}
		} );
	} );

	// Values copy on click, and read "Copied" for a moment.
	panel.querySelectorAll( '.svs__copy-value' ).forEach( ( button ) =>
		button.addEventListener( 'click', () => {
			if ( ! navigator.clipboard ) {
				return;
			}
			navigator.clipboard.writeText( button.dataset.value ).then( () => {
				const label = button.querySelector( '.svs__copy-text' );
				const text = button.dataset.label || label.textContent;
				button.dataset.label = text;
				label.textContent = config.i18n.copied;
				const status = button.closest( '.svs__details' ).querySelector( '.svs__details-status' );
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
	const tooltip = root.querySelector( '.svs__tooltip' );

	const showTooltip = ( tile ) => {
		// The name, with a typography preset's fonts on a line of their own.
		tooltip.textContent = tile.dataset.name;
		if ( tile.dataset.fonts ) {
			const fonts = document.createElement( 'span' );
			fonts.className = 'svs__tooltip-fonts';
			fonts.textContent = tile.dataset.fonts;
			tooltip.append( fonts );
		}
		if ( tile.dataset.issues ) {
			const issues = document.createElement( 'span' );
			issues.className = 'svs__tooltip-issues';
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
	panel.querySelectorAll( '.svs__tile, .svs__details-edit' ).forEach( ( tile ) => {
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

	/*
	 * The JSON viewer of the developer tools: a dialog that loads a JSON (theme.json, a picked preset's file, or the
	 * merged data) and highlights it, with buttons to copy it and to open the file in a code editor.
	 */
	const viewer = root.querySelector( '.svs__viewer' );
	if ( viewer && 'function' === typeof viewer.showModal ) {
		const code = viewer.querySelector( 'code' );
		const viewerStatus = viewer.querySelector( '.svs__viewer-status' );
		const editorButton = viewer.querySelector( '.svs__viewer-editor' );
		const copyLabel = viewer.querySelector( '.svs__viewer-copy-label' );
		let copied = null;

		// "Copied" on the button for a moment, and for screen readers in the status.
		const setCopied = ( done ) => {
			clearTimeout( copied );
			copyLabel.textContent = done ? config.i18n.copied : config.i18n.copy;
			viewerStatus.textContent = done ? config.i18n.copied : '';
			if ( done ) {
				copied = setTimeout( () => setCopied( false ), 2000 );
			}
		};
		let json = '';
		let request = 0;

		// Keys, strings, numbers and true, false and null, as spans; everything else stays text.
		const highlight = ( text ) => {
			const fragment = document.createDocumentFragment();
			const pattern = /("(?:\\.|[^"\\])*")(\s*:)?|\b(true|false|null)\b|-?\d+(?:\.\d+)?(?:[eE][+-]?\d+)?/g;
			let last = 0;
			let match;
			const add = ( value, type ) => {
				const span = document.createElement( 'span' );
				span.className = 'svs__json-' + type;
				span.textContent = value;
				fragment.append( span );
			};
			while ( ( match = pattern.exec( text ) ) ) {
				fragment.append( text.slice( last, match.index ) );
				if ( match[ 1 ] && match[ 2 ] ) {
					add( match[ 1 ], 'key' );
					fragment.append( match[ 2 ] );
				} else if ( match[ 1 ] ) {
					add( match[ 1 ], 'string' );
				} else {
					add( match[ 0 ], match[ 3 ] ? 'literal' : 'number' );
				}
				last = pattern.lastIndex;
			}
			fragment.append( text.slice( last ) );
			return fragment;
		};

		let marked = null;
		const codeFrame = viewer.querySelector( '.svs__viewer-code' );
		const pathLine = viewer.querySelector( '.svs__viewer-path' );
		const toggle = viewer.querySelector( '.svs__viewer-switch' );
		// What's on show: kind, href, title, path, editorLabel, editorUrl, editorLine, and a line to mark.
		let shown = null;
		// The checks' report, when a file was opened from it, for the back button.
		let previous = null;
		const backButton = viewer.querySelector( '.svs__viewer-back' );

		// "Hide WordPress defaults", for the merged JSON, remembered between openings.
		const hidesDefaults = () => {
			try {
				return '1' === localStorage.getItem( 'svsHideDefaults' );
			} catch ( e ) {
				return false;
			}
		};

		// The editor's link, at the marked line when there is one and the editor takes a line.
		const setEditorLink = () => {
			const base = shown ? shown.editorUrl : '';
			const line = marked && shown.editorLine ? shown.editorLine.replace( '%d', marked.dataset.line ) : '';
			editorButton.setAttribute( 'href', base ? base + line : '#' );
		};

		const mark = ( row ) => {
			if ( marked ) {
				marked.classList.remove( 'is-marked' );
			}
			marked = row && row !== marked ? row : null;
			if ( marked ) {
				marked.classList.add( 'is-marked' );
			}
			setEditorLink();
		};

		// One row per line: its number (left out of selections and copies) and the highlighted code.
		const show = ( text ) => {
			json = text;
			code.classList.remove( 'is-report' );
			marked = null;
			setEditorLink();
			const rows = document.createDocumentFragment();
			const all = text.replace( /\n$/, '' ).split( '\n' );
			all.forEach( ( line, index ) => {
				const row = document.createElement( 'span' );
				row.className = 'svs__row';
				row.dataset.line = index + 1;
				const number = document.createElement( 'span' );
				number.className = 'svs__line-number';
				number.textContent = index + 1;
				const content = document.createElement( 'span' );
				content.className = 'svs__line';
				content.append( highlight( line ) );
				row.append( number, content );
				rows.append( row );
			} );
			code.style.setProperty( '--svs-digits', String( all.length ).length );
			code.replaceChildren( rows );
		};

		/*
		 * The preset checks' report: findings by file, each a button that opens its file at its line. Copy gets it
		 * as plain text.
		 */
		const showReport = ( report ) => {
			marked = null;
			const container = document.createElement( 'span' );
			container.className = 'svs__report';
			const lines = [];
			if ( ! report.findings.length ) {
				const empty = document.createElement( 'span' );
				empty.className = 'svs__report-empty';
				empty.textContent = report.empty;
				container.append( empty );
				lines.push( report.empty );
			}
			let group = null;
			report.findings.forEach( ( finding ) => {
				if ( ! group || group.dataset.file !== finding.file ) {
					group = document.createElement( 'span' );
					group.className = 'svs__report-file';
					group.dataset.file = finding.file;
					const heading = document.createElement( 'span' );
					heading.className = 'svs__report-path';
					heading.textContent = finding.path;
					group.append( heading );
					container.append( group );
				}
				const button = document.createElement( 'button' );
				button.type = 'button';
				button.className = 'svs__finding is-' + finding.severity;
				const severity = document.createElement( 'span' );
				severity.className = 'svs__finding-severity';
				severity.textContent = report[ finding.severity ];
				const message = document.createElement( 'span' );
				message.className = 'svs__finding-message';
				message.textContent = finding.message;
				button.append( severity, message );
				if ( finding.line ) {
					const line = document.createElement( 'span' );
					line.className = 'svs__finding-line';
					line.textContent = report.line.replace( '%d', finding.line );
					line.title = report.lineName.replace( '%d', finding.line );
					button.append( line );
				}
				button.addEventListener( 'click', () => {
					previous = shown;
					openViewer( {
						kind: 'file',
						href: finding.url,
						title: finding.path.split( '/' ).pop(),
						path: finding.path,
						editorLabel: finding.editor_label,
						editorUrl: finding.editor_url,
						editorLine: finding.editor_line,
						line: finding.line,
					} );
				} );
				group.append( button );
				lines.push( finding.path + ( finding.line ? ':' + finding.line : '' ) + ' ' + report[ finding.severity ] + ': ' + finding.message );
			} );
			json = lines.join( '\n' ) + '\n';
			code.style.removeProperty( '--svs-digits' );
			code.classList.add( 'is-report' );
			code.replaceChildren( container );
		};

		// The report's labels share the widest one's width, so the messages line up. Measured once it's on screen.
		const alignReport = () => {
			const container = code.querySelector( '.svs__report' );
			const widths = container ? Array.from( container.querySelectorAll( '.svs__finding-severity' ), ( label ) => label.offsetWidth ) : [];
			if ( widths.length ) {
				container.style.setProperty( '--svs-severity-width', Math.max( ...widths ) + 'px' );
			}
		};

		const showMessage = ( message ) => {
			const span = document.createElement( 'span' );
			span.className = 'svs__viewer-message';
			span.textContent = message;
			code.replaceChildren( span );
		};

		/*
		 * The page doesn't scroll behind the open viewer. Where scrollbars take up room, the page keeps that room
		 * as padding, so it doesn't shift sideways.
		 */
		const lockScroll = ( lock ) => {
			const html = document.documentElement;
			if ( lock ) {
				const scrollbar = window.innerWidth - html.clientWidth;
				html.classList.add( 'svs-scroll-locked' );
				if ( scrollbar > 0 ) {
					document.body.style.paddingInlineEnd = scrollbar + 'px';
				}
			} else {
				html.classList.remove( 'svs-scroll-locked' );
				document.body.style.paddingInlineEnd = '';
			}
		};

		// Locked only once the viewer is open, so a failed opening never leaves the page locked.
		const showViewer = () => {
			try {
				viewer.showModal();
			} catch ( e ) {
				return;
			}
			lockScroll( true );
		};

		// Loaded JSON, by address, so opening one again shows it at once.
		const cache = new Map();
		let waiting = null;

		const done = () => {
			clearTimeout( waiting );
			codeFrame.classList.remove( 'is-loading' );
			codeFrame.removeAttribute( 'aria-busy' );
			// Opened only now, with its content, so it appears at its final size.
			if ( ! viewer.open ) {
				showViewer();
			}
		};

		const load = () => {
			const current = ++request;
			const merged = 'merged' === shown.kind;
			const hide = merged && hidesDefaults();
			const url = new URL( shown.href );
			if ( hide ) {
				url.searchParams.set( 'svs-json', 'merged-theme' );
			}
			toggle.hidden = ! merged;
			toggle.setAttribute( 'aria-checked', hide ? 'true' : 'false' );
			pathLine.textContent = hide ? config.i18n.themePath : shown.path;
			backButton.hidden = ! previous;
			setCopied( false );

			const showText = ( text ) => {
				if ( 'checks' === shown.kind ) {
					showReport( JSON.parse( text ) );
				} else {
					show( text );
				}
				codeFrame.scrollTop = 0;
				codeFrame.scrollLeft = 0;
				done();
				alignReport();
				// A file opened from the checks: its line, marked and in view.
				const row = shown.line ? code.querySelector( '.svs__row[data-line="' + shown.line + '"]' ) : null;
				if ( row ) {
					mark( row );
					row.scrollIntoView( { block: 'center' } );
				}
				// The finding that was clicked is gone, so keep the focus in the viewer.
				if ( viewer.open && ( ! viewer.contains( document.activeElement ) || document.activeElement === viewer ) ) {
					codeFrame.focus( { preventScroll: true } );
				}
			};
			if ( cache.has( url.href ) ) {
				showText( cache.get( url.href ) );
				return;
			}

			if ( viewer.open ) {
				// The JSON on show stays, dimmed, until the next one comes, so the viewer doesn't jump in size.
				codeFrame.classList.add( 'is-loading' );
				codeFrame.setAttribute( 'aria-busy', 'true' );
			} else {
				// Not open yet: it opens with the JSON, or with a loading message if that takes a while.
				clearTimeout( waiting );
				waiting = setTimeout( () => {
					if ( current === request ) {
						showMessage( config.i18n.jsonLoading );
						showViewer();
					}
				}, 400 );
			}
			fetch( url.href, { credentials: 'same-origin' } )
				.then( ( response ) => ( response.ok ? response.text() : Promise.reject() ) )
				.then( ( text ) => {
					cache.set( url.href, text );
					if ( current === request ) {
						showText( text );
					}
				} )
				.catch( () => {
					if ( current === request ) {
						json = '';
						showMessage( config.i18n.jsonError );
						done();
					}
				} );
		};

		const openViewer = ( item ) => {
			shown = item;
			json = '';
			marked = null;
			setEditorLink();
			viewer.querySelector( '.svs__viewer-title' ).textContent = item.title;
			editorButton.hidden = ! item.editorUrl;
			editorButton.textContent = item.editorLabel;
			load();
		};

		// A click on a line number marks its row, and the editor button opens the file at that line.
		code.addEventListener( 'click', ( event ) => {
			const number = event.target.closest( '.svs__line-number' );
			if ( number ) {
				mark( number.parentElement );
			}
		} );

		toggle.addEventListener( 'click', () => {
			try {
				localStorage.setItem( 'svsHideDefaults', hidesDefaults() ? '0' : '1' );
			} catch ( e ) {}
			load();
		} );

		menu.addEventListener( 'click', ( event ) => {
			const item = event.target.closest( '[data-svs-json]' );
			if ( item ) {
				event.preventDefault();
				previous = null;
				openViewer( {
					kind: item.dataset.svsJson,
					href: item.href,
					title: item.dataset.title,
					path: item.dataset.path,
					editorLabel: item.dataset.editorLabel,
					editorUrl: item.dataset.editorUrl,
					editorLine: item.dataset.editorLine,
				} );
			}
		} );

		viewer.addEventListener( 'click', ( event ) => {
			// The close buttons, and a click on the backdrop (the dialog itself, outside its content).
			if ( event.target.closest( '[data-svs-viewer-close]' ) || event.target === viewer ) {
				viewer.close();
			}
		} );

		// Back from a file to the checks' report, which is cached, so it shows at once.
		backButton.addEventListener( 'click', () => {
			const report = previous;
			previous = null;
			openViewer( report );
			backButton.hidden = true;
			viewer.querySelector( '.svs__viewer-x' ).focus();
		} );

		// Cmd+A or Ctrl+A in the code selects the JSON, not the whole page.
		codeFrame.addEventListener( 'keydown', ( event ) => {
			if ( ( event.metaKey || event.ctrlKey ) && 'a' === event.key.toLowerCase() && ! event.altKey && ! event.shiftKey ) {
				event.preventDefault();
				window.getSelection().selectAllChildren( code );
			}
		} );

		// Escape closes the viewer, not the panel behind it.
		viewer.addEventListener( 'keydown', ( event ) => {
			if ( 'Escape' === event.key ) {
				event.stopPropagation();
			}
		} );

		// Back to the menu's button, since the menu item that opened the viewer is hidden.
		viewer.addEventListener( 'close', () => {
			request++;
			previous = null;
			lockScroll( false );
			moreToggle.focus();
		} );

		viewer.querySelector( '.svs__viewer-copy' ).addEventListener( 'click', () => {
			if ( ! json ) {
				return;
			}
			if ( ! navigator.clipboard ) {
				window.getSelection().selectAllChildren( code );
				return;
			}
			navigator.clipboard.writeText( json ).then(
				() => setCopied( true ),
				// Without access to the clipboard, select the JSON to copy by hand.
				() => window.getSelection().selectAllChildren( code )
			);
		} );
	}
} )();
