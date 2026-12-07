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
			const value = Object.values( selection ).some( Boolean ) ? encodeURIComponent( JSON.stringify( selection ) ) : '';
			document.cookie = config.cookie + '=' + value + ';path=/;SameSite=Lax' + ( value ? ';max-age=31536000' : ';max-age=0' );
			location.reload();
		} )
	);
} )();
