/*
 * The switcher's developer tools: the JSON viewer and the checks' report, opened from the Developer group in the
 * switcher's ⋮ menu. Loaded only where the tools are shown (users who can edit the theme, on local and development
 * sites), after switcher.js.
 */
( function () {
	const root = document.getElementById( 'specimen' );
	const config = window.specimen;
	const menu = root && root.querySelector( '.specimen__menu' );
	const moreToggle = root && root.querySelector( '.specimen__more-toggle' );
	if ( ! root || ! config || ! menu || ! moreToggle ) {
		return;
	}

	/*
	 * The JSON viewer of the developer tools: a dialog that loads a JSON (theme.json, a picked preset's file, or the
	 * merged data) and highlights it, with buttons to copy it and to open the file in a code editor.
	 */
	const viewer = root.querySelector( '.specimen__viewer' );
	if ( viewer && 'function' === typeof viewer.showModal ) {
		const code = viewer.querySelector( 'code' );
		const viewerStatus = viewer.querySelector( '.specimen__viewer-status' );
		const editorButton = viewer.querySelector( '.specimen__viewer-editor' );
		const copyLabel = viewer.querySelector( '.specimen__viewer-copy-label' );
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
				span.className = 'specimen__json-' + type;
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
		const codeFrame = viewer.querySelector( '.specimen__viewer-code' );
		const pathLine = viewer.querySelector( '.specimen__viewer-path' );
		const toggle = viewer.querySelector( '.specimen__viewer-switch' );
		// What's on show: kind, href, title, path, editorLabel, editorUrl, editorLine, and a line to mark.
		let shown = null;
		// The checks' report, when a file was opened from it, for the back button.
		let previous = null;
		const backButton = viewer.querySelector( '.specimen__viewer-back' );

		// "Hide WordPress defaults", for the merged JSON, remembered between openings.
		const hidesDefaults = () => {
			try {
				return '1' === localStorage.getItem( 'specimenHideDefaults' );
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
				row.className = 'specimen__row';
				row.dataset.line = index + 1;
				const number = document.createElement( 'span' );
				number.className = 'specimen__line-number';
				number.textContent = index + 1;
				const content = document.createElement( 'span' );
				content.className = 'specimen__line';
				content.append( highlight( line ) );
				row.append( number, content );
				rows.append( row );
			} );
			code.style.setProperty( '--specimen-digits', String( all.length ).length );
			code.replaceChildren( rows );
		};

		/*
		 * The preset checks' report: findings by file, each a button that opens its file at its line. Copy gets it
		 * as plain text.
		 */
		const showReport = ( report ) => {
			marked = null;
			const container = document.createElement( 'span' );
			container.className = 'specimen__report';
			const lines = [];
			if ( ! report.findings.length ) {
				const empty = document.createElement( 'span' );
				empty.className = 'specimen__report-empty';
				empty.textContent = report.empty;
				container.append( empty );
				lines.push( report.empty );
			}
			let group = null;
			report.findings.forEach( ( finding ) => {
				if ( ! group || group.dataset.file !== finding.file ) {
					group = document.createElement( 'span' );
					group.className = 'specimen__report-file';
					group.dataset.file = finding.file;
					const heading = document.createElement( 'span' );
					heading.className = 'specimen__report-path';
					heading.textContent = finding.path;
					group.append( heading );
					container.append( group );
				}
				const button = document.createElement( 'button' );
				button.type = 'button';
				button.className = 'specimen__finding is-' + finding.severity;
				const severity = document.createElement( 'span' );
				severity.className = 'specimen__finding-severity';
				severity.textContent = report[ finding.severity ];
				const message = document.createElement( 'span' );
				message.className = 'specimen__finding-message';
				message.textContent = finding.message;
				button.append( severity, message );
				if ( finding.line ) {
					const line = document.createElement( 'span' );
					line.className = 'specimen__finding-line';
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
			code.style.removeProperty( '--specimen-digits' );
			code.classList.add( 'is-report' );
			code.replaceChildren( container );
		};

		// The report's labels share the widest one's width, so the messages line up. Measured once it's on screen.
		const alignReport = () => {
			const container = code.querySelector( '.specimen__report' );
			const widths = container ? Array.from( container.querySelectorAll( '.specimen__finding-severity' ), ( label ) => label.offsetWidth ) : [];
			if ( widths.length ) {
				container.style.setProperty( '--specimen-severity-width', Math.max( ...widths ) + 'px' );
			}
		};

		const showMessage = ( message ) => {
			const span = document.createElement( 'span' );
			span.className = 'specimen__viewer-message';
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
				html.classList.add( 'specimen-scroll-locked' );
				if ( scrollbar > 0 ) {
					document.body.style.paddingInlineEnd = scrollbar + 'px';
				}
			} else {
				html.classList.remove( 'specimen-scroll-locked' );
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
				url.searchParams.set( 'specimen-json', 'merged-theme' );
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
				const row = shown.line ? code.querySelector( '.specimen__row[data-line="' + shown.line + '"]' ) : null;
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
			viewer.querySelector( '.specimen__viewer-title' ).textContent = item.title;
			editorButton.hidden = ! item.editorUrl;
			editorButton.textContent = item.editorLabel;
			load();
		};

		// A click on a line number marks its row, and the editor button opens the file at that line.
		code.addEventListener( 'click', ( event ) => {
			const number = event.target.closest( '.specimen__line-number' );
			if ( number ) {
				mark( number.parentElement );
			}
		} );

		toggle.addEventListener( 'click', () => {
			try {
				localStorage.setItem( 'specimenHideDefaults', hidesDefaults() ? '0' : '1' );
			} catch ( e ) {}
			load();
		} );

		menu.addEventListener( 'click', ( event ) => {
			const item = event.target.closest( '[data-specimen-json]' );
			if ( item ) {
				event.preventDefault();
				previous = null;
				openViewer( {
					kind: item.dataset.specimenJson,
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
			if ( event.target.closest( '[data-specimen-viewer-close]' ) || event.target === viewer ) {
				viewer.close();
			}
		} );

		// Back from a file to the checks' report, which is cached, so it shows at once.
		backButton.addEventListener( 'click', () => {
			const report = previous;
			previous = null;
			openViewer( report );
			backButton.hidden = true;
			viewer.querySelector( '.specimen__viewer-x' ).focus();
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

		viewer.querySelector( '.specimen__viewer-copy' ).addEventListener( 'click', () => {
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
