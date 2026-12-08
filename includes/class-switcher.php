<?php
/**
 * The front-end switcher.
 *
 * @package Style_Variation_Switcher
 */

namespace Anders_Noren\Style_Variation_Switcher;

defined( 'ABSPATH' ) || exit;

/**
 * Enqueues the switcher's assets and renders its panel.
 */
final class Switcher {

	const HANDLE = 'style-variation-switcher';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_footer', array( __CLASS__, 'render' ) );
		add_action( 'admin_bar_menu', array( __CLASS__, 'add_admin_bar_item' ), 81 );
		add_action( 'template_redirect', array( __CLASS__, 'print_theme_json' ) );
	}

	/**
	 * Whether the ⋮ menu has the developer tools: for users who can edit the theme's styles, on local and development
	 * sites, since the links contain the theme's full path on the server.
	 *
	 * @return bool
	 */
	public static function shows_developer_tools() {
		$show = current_user_can( 'edit_theme_options' ) && in_array( wp_get_environment_type(), array( 'local', 'development' ), true );

		/**
		 * Filters whether the switcher's ⋮ menu has the developer tools: links that open the theme's JSON files
		 * in a code editor, and the merged theme.json data for the current choice. On by default for users who
		 * can edit theme options, on local and development sites (wp_get_environment_type()).
		 *
		 * @param bool $show Whether to show them.
		 */
		return (bool) apply_filters( 'style_variation_switcher_show_developer_tools', $show );
	}

	/**
	 * The developer tools' items: theme.json, the file of each picked variation, and the merged theme.json data.
	 * Each opens in the JSON viewer, with its data from print_theme_json(); its address also works on its own.
	 *
	 * @return array[] Items, each with "kind", "label", "url", "title" (the viewer's title), "path" (the file's
	 *                 path in the theme, or a description), "editor_label" and "editor_url".
	 */
	private static function get_developer_items() {
		$items      = array();
		$files      = self::get_developer_files();
		$names      = array(
			'theme'      => __( 'View theme.json', 'style-variation-switcher' ),
			'style'      => __( 'View style JSON', 'style-variation-switcher' ),
			'color'      => __( 'View color JSON', 'style-variation-switcher' ),
			'typography' => __( 'View typography JSON', 'style-variation-switcher' ),
		);
		$variations = Variations::get();
		$selection  = Selection::get();
		foreach ( $files as $kind => $file ) {
			$editor  = self::get_editor( $file );
			$items[] = array(
				'kind'         => $kind,
				'label'        => $names[ $kind ],
				'url'          => self::get_json_url( $kind ),
				'title'        => 'theme' === $kind ? wp_get_theme()->display( 'Name', false ) : $variations[ $kind ][ $selection[ $kind ] ]['title'],
				'path'         => self::get_theme_path( $file ),
				/* translators: %s: A code editor's name, like "Visual Studio Code". */
				'editor_label' => $editor['url'] ? sprintf( __( 'Open in %s', 'style-variation-switcher' ), $editor['name'] ) : '',
				'editor_url'   => $editor['url'],
				'editor_line'  => $editor['line'],
			);
		}
		$items[] = array(
			'kind'         => 'merged',
			'label'        => __( 'View merged JSON', 'style-variation-switcher' ),
			'url'          => self::get_json_url( 'merged' ),
			'title'        => __( 'Merged JSON', 'style-variation-switcher' ),
			'path'         => __( 'WordPress’s defaults, the theme with the current choice, and changes from the Site Editor', 'style-variation-switcher' ),
			'editor_label' => '',
			'editor_url'   => '',
			'editor_line'  => '',
		);
		$checks  = Checks::get();
		$count   = count( $checks['findings'] );
		$items[] = array(
			'kind'         => 'checks',
			/* translators: Checks for problems in the theme's style variation files. */
			'label'        => __( 'Check for issues', 'style-variation-switcher' ),
			'url'          => self::get_json_url( 'checks' ),
			'title'        => __( 'Issues', 'style-variation-switcher' ),
			'path'         => self::get_checks_summary( $checks ),
			'editor_label' => '',
			'editor_url'   => '',
			'editor_line'  => '',
			'count'        => $count,
		);
		return $items;
	}

	/**
	 * A summary of the preset checks, like "18 files · 404 checks performed · 2 issues", without the issues when
	 * there are none.
	 *
	 * @param array $checks The checks' result.
	 * @return string
	 */
	private static function get_checks_summary( $checks ) {
		$count  = count( $checks['findings'] );
		$parts  = array(
			/* translators: %s: Number of files. */
			sprintf( _n( '%s file', '%s files', $checks['checked'], 'style-variation-switcher' ), number_format_i18n( $checks['checked'] ) ),
		);
		$checks = isset( $checks['checks'] ) ? (int) $checks['checks'] : 0;
		if ( $checks ) {
			/* translators: %s: Number of checks. */
			$parts[] = sprintf( _n( '%s check performed', '%s checks performed', $checks, 'style-variation-switcher' ), number_format_i18n( $checks ) );
		}
		// Without issues, the report says so below, larger.
		if ( $count ) {
			/* translators: %s: Number of issues. */
			$parts[] = sprintf( _n( '%s issue', '%s issues', $count, 'style-variation-switcher' ), number_format_i18n( $count ) );
		}
		/* translators: Separates the parts of a summary like "18 files · 404 checks performed · 2 issues". */
		return implode( _x( ' · ', 'summary separator', 'style-variation-switcher' ), $parts );
	}

	/**
	 * The files the developer tools show: the theme's theme.json (the child theme's, else the parent's) and the file
	 * of each picked variation.
	 *
	 * @return string[] Full paths, keyed by "theme" or the variation's group.
	 */
	private static function get_developer_files() {
		$files = array();
		foreach ( array( get_stylesheet_directory(), get_template_directory() ) as $directory ) {
			if ( file_exists( $directory . '/theme.json' ) ) {
				$files['theme'] = $directory . '/theme.json';
				break;
			}
		}
		$variations = Variations::get();
		foreach ( Selection::get() as $group => $slug ) {
			if ( $slug && ! empty( $variations[ $group ][ $slug ]['file'] ) ) {
				$files[ $group ] = $variations[ $group ][ $slug ]['file'];
			}
		}
		return $files;
	}

	/**
	 * The address of a developer tools' JSON, for this page's choice.
	 *
	 * @param string $kind "theme", a variation's group, or "merged".
	 * @return string
	 */
	private static function get_json_url( $kind ) {
		// A choice in the address applies to that page view only, so keep it.
		$url = Selection::has_query_var() ? Selection::get_url( Selection::get() ) : home_url( '/' );
		return add_query_arg(
			array(
				'svs-json'       => $kind,
				'svs-json-nonce' => wp_create_nonce( 'svs-json' ),
			),
			$url
		);
	}

	/**
	 * A file's path in the theme's folder, with the parent theme's folder name when it's the parent's file.
	 *
	 * @param string $file The file's full path.
	 * @return string
	 */
	private static function get_theme_path( $file ) {
		$file = wp_normalize_path( $file );
		return str_replace( array( wp_normalize_path( get_stylesheet_directory() ) . '/', wp_normalize_path( get_theme_root() ) . '/' ), '', $file );
	}

	/**
	 * The code editor the JSON viewer opens files in.
	 *
	 * @param string $file The file's full path.
	 * @return array The editor's "name", "url" and "line" (the format of a line number added to the url), empty when
	 *               there's none.
	 */
	private static function get_editor( $file ) {
		$file = wp_normalize_path( $file );
		// Encoded per segment, keeping the drive letter's colon on Windows.
		$encoded = str_replace( '%3A', ':', implode( '/', array_map( 'rawurlencode', explode( '/', ltrim( $file, '/' ) ) ) ) );

		/**
		 * Filters the code editor that the switcher's JSON viewer opens theme files in (on local and development
		 * sites). Return another editor's name and link, like array( 'name' => 'Cursor', 'url' =>
		 * 'cursor://file/' . $path ) or 'phpstorm://open?file=' for PhpStorm (with "line" '&line=%d'), or change the
		 * path when the site runs in a container. An empty "url" hides the button.
		 *
		 * @param array  $editor {
		 *     The editor.
		 *
		 *     @type string $name The editor's name, for the button. Default "Visual Studio Code".
		 *     @type string $url  The link that opens the file. Default "vscode://file/" followed by the path.
		 *     @type string $line What's added to the link to open the file at a line, with %d for the line number,
		 *                        when a line is marked in the viewer. Default ":%d". Empty for editors without it.
		 * }
		 * @param string $file   The file's full path on the server.
		 */
		$editor = apply_filters(
			'style_variation_switcher_editor',
			array(
				'name' => 'Visual Studio Code',
				'url'  => 'vscode://file/' . $encoded,
				'line' => ':%d',
			),
			$file
		);
		$name   = is_array( $editor ) && isset( $editor['name'] ) ? (string) $editor['name'] : '';
		$url    = is_array( $editor ) && isset( $editor['url'] ) ? (string) $editor['url'] : '';
		$line   = is_array( $editor ) && isset( $editor['line'] ) ? (string) $editor['line'] : '';
		if ( '' === $name || '' === $url ) {
			return array(
				'name' => '',
				'url'  => '',
				'line' => '',
			);
		}
		// The editor's own scheme is allowed, like vscode:.
		$scheme = wp_parse_url( $url, PHP_URL_SCHEME );
		return array(
			'name' => $name,
			'url'  => esc_url_raw( $url, $scheme ? array( $scheme ) : null ),
			'line' => false !== strpos( $line, '%d' ) ? $line : '',
		);
	}

	/**
	 * The JSON viewer for the developer tools: a dialog with the JSON, highlighted by the panel's script.
	 */
	private static function the_viewer() {
		?>
		<dialog class="svs__viewer" aria-labelledby="svs-viewer-title" aria-describedby="svs-viewer-path">
			<span class="svs__viewer-header">
				<button type="button" class="svs__viewer-back" aria-label="<?php esc_attr_e( 'Back to the checks', 'style-variation-switcher' ); ?>" hidden>
					<svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true" focusable="false"><path d="M14 17l-5-5 5-5" fill="none" stroke="currentColor" stroke-width="1.5" /></svg>
				</button>
				<span class="svs__viewer-heading">
					<span id="svs-viewer-title" class="svs__viewer-title"></span>
					<span id="svs-viewer-path" class="svs__viewer-path"></span>
				</span>
				<button type="button" class="svs__viewer-x" data-svs-viewer-close aria-label="<?php esc_attr_e( 'Close', 'style-variation-switcher' ); ?>">
					<svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true" focusable="false"><path d="M7 7l10 10M17 7L7 17" fill="none" stroke="currentColor" stroke-width="1.5" /></svg>
				</button>
			</span>
			<pre class="svs__viewer-code" tabindex="0"><code></code></pre>
			<span class="svs__viewer-footer">
				<a class="svs__viewer-button svs__viewer-editor" href="#" hidden></a>
				<button type="button" class="svs__viewer-switch" role="switch" aria-checked="false" hidden>
					<span class="svs__viewer-switch-track"><span class="svs__viewer-switch-thumb"></span></span>
					<span><?php esc_html_e( 'Hide WordPress defaults', 'style-variation-switcher' ); ?></span>
				</button>
				<button type="button" class="svs__viewer-button svs__viewer-copy is-primary">
					<?php self::the_icon( 'copy', 'svs__viewer-icon' ); ?>
					<span class="svs__viewer-copy-label"><?php esc_html_e( 'Copy', 'style-variation-switcher' ); ?></span>
				</button>
				<span class="svs__viewer-status" role="status"></span>
			</span>
		</dialog>
		<?php
	}

	/**
	 * A developer tools' JSON, for the JSON viewer: a theme file as it's written, or the merged theme.json data for the
	 * current choice (WordPress's defaults, the theme's data with the picked variations, and the user's changes from
	 * the Site Editor), pretty-printed. Only the theme's theme.json and the picked variations' files can be read.
	 */
	public static function print_theme_json() {
		if ( ! isset( $_GET['svs-json'], $_GET['svs-json-nonce'] ) || ! self::is_shown() || ! self::shows_developer_tools() ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_GET['svs-json-nonce'] ) ), 'svs-json' ) ) {
			wp_die( esc_html__( 'The link has expired. Reload the page and try again.', 'style-variation-switcher' ), '', 403 );
		}
		$kind  = sanitize_key( wp_unslash( $_GET['svs-json'] ) );
		$files = self::get_developer_files();
		if ( 'merged' === $kind ) {
			$json = wp_json_encode( \WP_Theme_JSON_Resolver::get_merged_data()->get_raw_data(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		} elseif ( 'merged-theme' === $kind ) {
			// Without WordPress's defaults: the theme's data with the picked variations, and the user's changes. A copy,
			// since the resolver keeps the theme's data for the rest of the request.
			$data = clone \WP_Theme_JSON_Resolver::get_theme_data();
			$data->merge( \WP_Theme_JSON_Resolver::get_user_data() );
			$json = wp_json_encode( $data->get_raw_data(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		} elseif ( 'checks' === $kind ) {
			$json = wp_json_encode( self::get_checks_report(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		} elseif ( 'file' === $kind ) {
			// Any of the files the checks read, by their path in the themes folder.
			$key   = isset( $_GET['svs-json-file'] ) ? sanitize_text_field( wp_unslash( $_GET['svs-json-file'] ) ) : '';
			$paths = array_combine( array_map( array( Checks::class, 'get_key' ), Checks::get_paths() ), Checks::get_paths() );
			if ( ! isset( $paths[ $key ] ) ) {
				wp_die( esc_html__( 'There’s no such file for the current choice.', 'style-variation-switcher' ), '', 404 );
			}
			$json = file_get_contents( $paths[ $key ] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local theme file.
		} elseif ( isset( $files[ $kind ] ) && is_readable( $files[ $kind ] ) ) {
			$json = file_get_contents( $files[ $kind ] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local theme file.
		} else {
			wp_die( esc_html__( 'There’s no such file for the current choice.', 'style-variation-switcher' ), '', 404 );
		}
		nocache_headers();
		header( 'Content-Type: application/json; charset=' . get_option( 'blog_charset' ) );
		header( 'X-Robots-Tag: noindex' );
		echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON, sent as application/json.
		exit;
	}

	/**
	 * The preset checks, for the JSON viewer's report: the summary, and each finding with what the viewer needs to
	 * open its file at its line.
	 *
	 * @return array
	 */
	private static function get_checks_report() {
		$checks   = Checks::get();
		$findings = array();
		foreach ( $checks['findings'] as $finding ) {
			$file       = wp_normalize_path( get_theme_root() ) . '/' . $finding['file'];
			$editor     = self::get_editor( $file );
			$findings[] = array_merge(
				$finding,
				array(
					'url'          => add_query_arg( 'svs-json-file', rawurlencode( $finding['file'] ), self::get_json_url( 'file' ) ),
					/* translators: %s: A code editor's name, like "Visual Studio Code". */
					'editor_label' => $editor['url'] ? sprintf( __( 'Open in %s', 'style-variation-switcher' ), $editor['name'] ) : '',
					'editor_url'   => $editor['url'],
					'editor_line'  => $editor['line'],
				)
			);
		}
		return array(
			'summary'  => self::get_checks_summary( $checks ),
			'empty'    => __( 'No issues found.', 'style-variation-switcher' ),
			'error'    => __( 'Error', 'style-variation-switcher' ),
			'warning'  => __( 'Warning', 'style-variation-switcher' ),
			/* translators: %d: A line number, shortened like in code editors' "Ln 12". */
			'line'     => __( 'Ln %d', 'style-variation-switcher' ),
			/* translators: %d: A line number. */
			'lineName' => __( 'Line %d', 'style-variation-switcher' ),
			'findings' => $findings,
		);
	}

	/**
	 * Whether to show the switcher on this request.
	 *
	 * @return bool
	 */
	private static function is_shown() {
		return Selection::is_active_request() && array_filter( Variations::get() );
	}

	/**
	 * Whether the floating button shows in the corner. Without it, another toggle opens the panel, and the button
	 * shows only while the panel is open, as its Close button.
	 *
	 * @return bool
	 */
	public static function shows_floating_button() {
		/**
		 * Filters whether the floating button shows, for sites that open the switcher with a toggle of their own,
		 * printed with style_variation_switcher_toggle().
		 *
		 * @param bool $show Whether the floating button shows.
		 */
		return (bool) apply_filters( 'style_variation_switcher_show_floating_button', ! self::uses_admin_bar() );
	}

	/**
	 * Whether the switcher opens from the admin bar: with the placement set to the admin bar, for anyone who sees
	 * the admin bar. Everyone else gets the floating button.
	 *
	 * @return bool
	 */
	private static function uses_admin_bar() {
		return 'admin-bar' === Settings::get( 'placement' ) && is_admin_bar_showing();
	}

	/**
	 * A "Styles" item in the admin bar, with the admin bar placement. The panel's script makes it a toggle.
	 *
	 * @param \WP_Admin_Bar $admin_bar The admin bar.
	 */
	public static function add_admin_bar_item( $admin_bar ) {
		if ( ! self::uses_admin_bar() || ! self::is_shown() ) {
			return;
		}
		$label = '<span class="ab-label">' . esc_html( self::get_button_label() ) . '</span>';

		// WordPress 7.2 draws core icons in the admin bar; before that, the Appearance Dashicon.
		$icon = function_exists( 'wp_is_valid_icon_name' );
		$admin_bar->add_node(
			array(
				'id'    => 'style-variation-switcher',
				'title' => $icon ? $label : '<span class="ab-icon svs-ab-icon" aria-hidden="true"></span>' . $label,
				'href'  => '#',
				'icon'  => $icon ? 'core/styles' : false,
			)
		);
	}

	/**
	 * Enqueue the switcher's styles and scripts.
	 */
	public static function enqueue() {
		if ( ! self::is_shown() ) {
			return;
		}
		$type = Selection::get_switcher_type();

		// Visitors' selection lives in their browser, so pages on different sites of the same domain need keys of their own.
		$storage_key = 'style-variation-switcher|' . home_url( '/' ) . '|' . get_stylesheet();

		// Core's design tokens stylesheet (wp-theme) isn't loaded for the switcher: it would be one more stylesheet in
		// every page's way, and the switcher's CSS has the same values as fallbacks. Where something else loads it,
		// the switcher uses its values.
		wp_enqueue_style( self::HANDLE, plugins_url( 'assets/css/switcher.css', FILE ), array(), self::asset_version( 'assets/css/switcher.css' ) );
		wp_enqueue_script( self::HANDLE, plugins_url( 'assets/js/switcher.js', FILE ), array(), self::asset_version( 'assets/js/switcher.js' ), array( 'in_footer' => true ) );
		// The developer tools' viewer and report, in files of their own, so everyone else doesn't download them.
		if ( self::shows_developer_tools() ) {
			wp_enqueue_style( self::HANDLE . '-developer', plugins_url( 'assets/css/developer.css', FILE ), array( self::HANDLE ), self::asset_version( 'assets/css/developer.css' ) );
			wp_enqueue_script( self::HANDLE . '-developer', plugins_url( 'assets/js/developer.js', FILE ), array( self::HANDLE ), self::asset_version( 'assets/js/developer.js' ), array( 'in_footer' => true ) );
		}
		wp_add_inline_script(
			self::HANDLE,
			'var styleVariationSwitcher = ' . wp_json_encode(
				array(
					'type'       => $type,
					'cookie'     => Selection::COOKIE,
					'path'       => COOKIEPATH,
					'domain'     => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
					'theme'      => get_stylesheet(),
					'queryVar'   => Selection::get_query_var(),
					'storageKey' => $storage_key,
					'selection'  => Selection::get(),
					'variations' => array_map( 'array_keys', Variations::get() ),
					'i18n'       => array(
						'loading'     => __( 'Loading the styles…', 'style-variation-switcher' ),
						'jsonLoading' => __( 'Loading…', 'style-variation-switcher' ),
						'jsonError'   => __( 'The JSON couldn’t be loaded. Reload the page and try again.', 'style-variation-switcher' ),
						'copy'        => __( 'Copy', 'style-variation-switcher' ),
						'copied'      => __( 'Copied', 'style-variation-switcher' ),
						'levels'      => array(
							'aaa'   => 'AAA',
							'aa'    => 'AA',
							/* translators: The contrast level for large text only (WCAG AA, 3:1). */
							'large' => __( 'AA large', 'style-variation-switcher' ),
							/* translators: Too little contrast for WCAG AA. */
							'fail'  => __( 'Low', 'style-variation-switcher' ),
						),
						/* translators: Under a color pair with less contrast than WCAG AA asks of text. */
						'needs'       => __( 'Needs 4.5:1', 'style-variation-switcher' ),
						/* translators: %d: The number of color pairs, like 6. AA asks 4.5:1 of text. */
						'allPass'     => __( 'All %d pass AA (4.5:1).', 'style-variation-switcher' ),
						/* translators: 1: Pairs that pass, like 4. 2: All pairs, like 6. AA asks 4.5:1 of text. */
						'somePass'    => __( '%1$d of %2$d pass AA (4.5:1).', 'style-variation-switcher' ),
						'largeOnly'   => __( 'Passes for large text only (3:1)', 'style-variation-switcher' ),
						'linkCopied'  => __( 'Link copied', 'style-variation-switcher' ),
						'themePath'   => __( 'The theme with the current choice, and changes from the Site Editor', 'style-variation-switcher' ),
					),
				)
			) . ';',
			'before'
		);

		if ( 'visitor' !== $type ) {
			return;
		}

		// The visitor script runs in the head, before the page is drawn, so a visitor coming back to the site is sent to
		// the address with their selection before they see the default styles. It is small, so it's printed inline.
		$visitor_handle = self::HANDLE . '-visitor';
		$visitor_script = file_get_contents( dirname( FILE ) . '/assets/js/visitor.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
		$home_path      = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		wp_register_script( $visitor_handle, false, array(), VERSION, array( 'in_footer' => false ) );
		wp_enqueue_script( $visitor_handle );
		wp_add_inline_script(
			$visitor_handle,
			'var styleVariationSwitcherVisitor = ' . wp_json_encode(
				array(
					'queryVar'   => Selection::get_query_var(),
					'storageKey' => $storage_key,
					'homePath'   => $home_path ? $home_path : '/',
					// What the server accepted from the address, so a bad link isn't stored and carried along.
					'selection'  => Selection::has_query_var() ? Selection::get() : null,
				)
			) . ";\n" . $visitor_script
		);
	}


	/**
	 * Print one of core's icons, the ones the Site Editor and (since 7.2) the admin menu use, from WordPress's icon
	 * library (7.1+). On older versions, a copy of the same icon.
	 *
	 * @param string $name       Icon name in core's "core" collection: "copy", "more-vertical", "pencil" or "styles".
	 * @param string $class_name Optional. A class for the SVG.
	 */
	public static function the_icon( $name, $class_name = '' ) {
		if ( function_exists( 'wp_get_icon' ) ) {
			$icon = wp_get_icon( 'core/' . $name, array( 'class' => $class_name ) );
			if ( $icon ) {
				echo $icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core's icon library sanitizes the SVG when it registers it.
				return;
			}
		}
		// The copy icon isn't in core's library (7.2); it's the editor's, from @wordpress/icons.
		$paths = array(
			'copy'          => '<path fill-rule="evenodd" clip-rule="evenodd" d="M5 4.5h11a.5.5 0 0 1 .5.5v11a.5.5 0 0 1-.5.5H5a.5.5 0 0 1-.5-.5V5a.5.5 0 0 1 .5-.5ZM3 5a2 2 0 0 1 2-2h11a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5Zm17 3v10.75c0 .69-.56 1.25-1.25 1.25H6v1.5h12.75a2.75 2.75 0 0 0 2.75-2.75V8H20Z" fill="currentColor" stroke="none" />',
			'more-vertical' => '<path d="M11.75 18.25L12.25 18.25L12.25 17.75L11.75 17.75L11.75 18.25ZM11.75 12.25L12.25 12.25L12.25 11.75L11.75 11.75L11.75 12.25ZM11.75 6.25L12.25 6.25L12.25 5.75L11.75 5.75L11.75 6.25Z" fill="currentColor" />',
			'pencil'        => '<path d="m19 7-3-3-8.5 8.5-1 4 4-1L19 7Zm-7 11.5H5V20h7v-1.5Z" fill="currentColor" stroke="none" />',
			'styles'        => '<path d="M12 4.75C7.99594 4.75 4.75 7.99593 4.75 12C4.75 16.0041 7.99594 19.25 12 19.25L12 4.75Z" fill="currentColor" stroke="none" /><path d="M12 19.25C16.0041 19.25 19.25 16.0041 19.25 12C19.25 7.99594 16.0041 4.75 12 4.75C7.99594 4.75 4.75 7.99594 4.75 12C4.75 16.0041 7.99594 19.25 12 19.25Z" stroke-linejoin="round" />',
		);
		if ( isset( $paths[ $name ] ) ) {
			printf(
				'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true" focusable="false"%1$s>%2$s</svg>',
				$class_name ? ' class="' . esc_attr( $class_name ) . '"' : '',
				$paths[ $name ] // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup above.
			);
		}
	}

	/**
	 * A toggle for the panel, for style_variation_switcher_get_toggle(): a button the panel's script opens and
	 * closes the panel with, like the floating button. Empty when the switcher isn't shown.
	 *
	 * @param array $args See style_variation_switcher_get_toggle().
	 * @return string
	 */
	public static function get_toggle( $args = array() ) {
		if ( ! self::is_shown() ) {
			return '';
		}
		$args  = wp_parse_args(
			$args,
			array(
				'label'      => self::get_button_label(),
				'icon'       => true,
				'show_label' => true,
				'class'      => 'wp-element-button',
			)
		);
		$label = (string) $args['label'];

		$icon = '';
		if ( $args['icon'] ) {
			ob_start();
			self::the_icon( 'styles' );
			$icon = '<span class="svs-toggle__icon" aria-hidden="true">' . ob_get_clean() . '</span>';
		}

		return sprintf(
			'<button type="button" class="%1$s" data-svs-toggle aria-controls="svs-panel" aria-expanded="false"%2$s>%3$s%4$s</button>',
			esc_attr( trim( 'svs-toggle ' . $args['class'] ) ),
			$args['show_label'] ? '' : ' aria-label="' . esc_attr( $label ) . '"',
			$icon,
			$args['show_label'] ? '<span class="svs-toggle__label">' . esc_html( $label ) . '</span>' : ''
		);
	}

	/**
	 * Run one of the panel's actions and print what it outputs, in a wrapper with the panel's text styles. Nothing
	 * is printed when no callback outputs anything.
	 *
	 * @param string $hook     The action, without the plugin's prefix, like "panel_end".
	 * @param string $modifier A class modifier for the wrapper, like "end".
	 * @param mixed  ...$args  Arguments for the action.
	 */
	private static function the_extra( $hook, $modifier, ...$args ) {
		ob_start();
		do_action( 'style_variation_switcher_' . $hook, ...$args );
		$output = ob_get_clean();
		if ( '' !== trim( $output ) ) {
			printf(
				'<div class="svs__extra svs__extra--%1$s">%2$s</div>',
				esc_attr( $modifier ),
				$output // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Output of callbacks, who escape it.
			);
		}
	}

	/**
	 * The panel's actions, in a menu behind a ⋮ button in its header, like the Site Editor's: for users who can,
	 * Edit styles, Plugin settings and the developer tools; links added with the menu items filter; and for
	 * everyone, Copy link and Reset styles, grayed out while nothing is picked.
	 *
	 * @param bool $has_selection Whether anything is picked.
	 */
	private static function the_actions( $has_selection ) {
		$links = array();
		if ( current_user_can( 'edit_theme_options' ) && wp_is_block_theme() ) {
			// The Site Editor's Styles screen: "?p=/styles" since WordPress 6.8, "?path=/wp_global_styles" before.
			$path    = version_compare( get_bloginfo( 'version' ), '6.8', '>=' ) ? 'site-editor.php?p=%2Fstyles' : 'site-editor.php?path=%2Fwp_global_styles';
			$links[] = array(
				'label' => __( 'Edit styles', 'style-variation-switcher' ),
				'url'   => admin_url( $path ),
			);
		}
		if ( current_user_can( Settings::capability() ) ) {
			$links[] = array(
				'label' => __( 'Plugin settings', 'style-variation-switcher' ),
				'url'   => admin_url( 'themes.php?page=' . Settings::PAGE ),
			);
		}

		/**
		 * Filters the links in the switcher's ⋮ menu, like a "Get this theme" link on a demo site. Copy link and
		 * Reset styles always come last.
		 *
		 * @param array[] $links Links, each with "label" and "url". By default "Edit styles" (the Site Editor's
		 *                       Styles screen) and the plugin's settings, for users who can use them.
		 */
		$links = array_values(
			array_filter(
				(array) apply_filters( 'style_variation_switcher_menu_items', $links ),
				function ( $link ) {
					return is_array( $link ) && ! empty( $link['label'] ) && ! empty( $link['url'] );
				}
			)
		);

		$developer_items = self::shows_developer_tools() ? self::get_developer_items() : array();

		$disabled = $has_selection ? '' : ' aria-disabled="true"';
		?>
		<div class="svs__more">
			<button type="button" class="svs__more-toggle" aria-haspopup="menu" aria-expanded="false" aria-controls="svs-menu" aria-label="<?php esc_attr_e( 'Options', 'style-variation-switcher' ); ?>">
				<span class="svs__icon" aria-hidden="true"><?php self::the_icon( 'more-vertical' ); ?></span>
			</button>
			<div id="svs-menu" class="svs__menu" role="menu" aria-label="<?php esc_attr_e( 'Options', 'style-variation-switcher' ); ?>" hidden>
				<?php foreach ( $links as $link ) : ?>
					<a class="svs__menu-item" role="menuitem" tabindex="-1" href="<?php echo esc_url( $link['url'] ); ?>"><?php echo esc_html( $link['label'] ); ?></a>
				<?php endforeach; ?>
				<?php if ( $developer_items ) : ?>
					<?php if ( $links ) : ?>
						<span class="svs__menu-separator" role="separator"></span>
					<?php endif; ?>
					<div class="svs__menu-group" role="group" aria-labelledby="svs-menu-developer">
						<span id="svs-menu-developer" class="svs__menu-label"><?php esc_html_e( 'Developer', 'style-variation-switcher' ); ?></span>
						<?php foreach ( $developer_items as $item ) : ?>
							<a class="svs__menu-item" role="menuitem" tabindex="-1" href="<?php echo esc_url( $item['url'] ); ?>" target="_blank" rel="noopener" aria-haspopup="dialog" data-svs-json="<?php echo esc_attr( $item['kind'] ); ?>" data-title="<?php echo esc_attr( $item['title'] ); ?>" data-path="<?php echo esc_attr( $item['path'] ); ?>" data-editor-label="<?php echo esc_attr( $item['editor_label'] ); ?>" data-editor-url="<?php echo esc_attr( $item['editor_url'] ); ?>" data-editor-line="<?php echo esc_attr( $item['editor_line'] ); ?>"<?php echo empty( $item['count'] ) ? '' : ' aria-label="' . esc_attr( $item['label'] . ' (' . $item['path'] . ')' ) . '"'; ?>><?php echo esc_html( $item['label'] ); ?><?php echo empty( $item['count'] ) ? '' : '<span class="svs__menu-count" aria-hidden="true">' . esc_html( number_format_i18n( $item['count'] ) ) . '</span>'; ?></a>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
				<?php if ( $links || $developer_items ) : ?>
					<span class="svs__menu-separator" role="separator"></span>
				<?php endif; ?>
				<span class="svs__menu-status" role="status"></span>
				<?php // A link to this page with the current choice, for sharing. ?>
				<button type="button" class="svs__menu-item svs__copy-link" role="menuitem" tabindex="-1"<?php echo $disabled; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup. ?>><span><?php esc_html_e( 'Copy link', 'style-variation-switcher' ); ?></span></button>
				<button type="button" class="svs__menu-item svs__reset" role="menuitem" tabindex="-1"<?php echo $disabled; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup. ?>><span><?php esc_html_e( 'Reset styles', 'style-variation-switcher' ); ?></span></button>
			</div>
		</div>
		<?php
	}

	/**
	 * The active theme's screenshot and name, in the panel's bottom strip. The screenshot loads only when the panel
	 * opens (lazy loading in the hidden panel).
	 */
	private static function the_theme() {
		$theme      = wp_get_theme();
		$screenshot = $theme->get_screenshot();
		?>
		<span class="svs__theme">
			<?php if ( $screenshot ) : ?>
				<img class="svs__theme-screenshot" src="<?php echo esc_url( $screenshot ); ?>" alt="" width="48" height="36" loading="lazy" decoding="async" />
			<?php endif; ?>
			<span class="svs__theme-name"><?php echo esc_html( $theme->display( 'Name', false ) ); ?></span>
		</span>
		<?php
	}

	/**
	 * An asset's version: the plugin's, plus the file's modification time, so browsers load a changed file after an
	 * update or while developing.
	 *
	 * @param string $path The file's path in the plugin.
	 * @return string
	 */
	private static function asset_version( $path ) {
		$time = filemtime( dirname( FILE ) . '/' . $path );
		return $time ? VERSION . '.' . $time : VERSION;
	}

	/**
	 * The label of the button that opens the switcher.
	 *
	 * @return string
	 */
	public static function get_button_label() {
		/**
		 * Filters the label of the button that opens the switcher, like "Try other styles" on a demo site.
		 *
		 * @param string $label The label.
		 */
		return (string) apply_filters( 'style_variation_switcher_button_label', __( 'Styles', 'style-variation-switcher' ) );
	}

	/**
	 * Print the switcher's markup: the panel, then the button that opens it.
	 *
	 * The panel follows the Site Editor's Styles tab: a grid of tiles per group, with the names shown on hover
	 * and focus, and given to screen readers as the tiles' labels.
	 */
	public static function render() {
		if ( ! self::is_shown() ) {
			return;
		}

		// Font faces for every variation, for the typography previews. The browser only downloads a font when
		// something on screen uses it, so nothing loads until the panel is opened.
		if ( function_exists( 'wp_print_font_faces_from_style_variations' ) ) {
			wp_print_font_faces_from_style_variations();
		}

		$variations = Variations::get();
		$selection  = Selection::get();
		$currents   = array();
		$labels     = array(
			'style'      => __( 'Styles', 'style-variation-switcher' ),
			'color'      => __( 'Colors', 'style-variation-switcher' ),
			'typography' => __( 'Typography', 'style-variation-switcher' ),
		);
		?>
		<div id="svs" class="svs<?php echo array_filter( $selection ) ? ' has-selection' : ''; ?><?php echo self::shows_floating_button() ? '' : ' is-floating-off'; ?>" hidden>
			<div id="svs-panel" class="svs__panel" role="region" aria-labelledby="svs-title" hidden>
				<div class="svs__header">
					<p class="svs__title" id="svs-title"><?php echo esc_html( self::get_button_label() ); ?></p>
					<?php self::the_actions( (bool) array_filter( $selection ) ); ?>
				</div>

				<div class="svs__body">
					<?php
					$stylesheet = get_stylesheet();

					/**
					 * Fires at the start of the switcher's panel, above the groups, to add content of your own, like a
					 * notice. It's wrapped in .svs__extra, which has the panel's text styles. Shown to everyone who
					 * gets the switcher, visitors included.
					 *
					 * @param string $type       "saving" for users whose choice is saved, "visitor" for visitors.
					 * @param string $stylesheet The active theme's stylesheet.
					 */
					self::the_extra( 'panel_start', 'start', Selection::get_switcher_type(), $stylesheet );

					foreach ( Variations::GROUPS as $group ) :
						if ( empty( $variations[ $group ] ) ) {
							continue;
						}

						/**
						 * Fires before a group of variations in the switcher's panel, above its heading.
						 *
						 * @param string $group      The group: "style", "color" or "typography".
						 * @param array  $variations The group's variations, keyed by slug.
						 * @param string $stylesheet The active theme's stylesheet.
						 */
						self::the_extra( 'before_group', 'before-group', $group, $variations[ $group ], $stylesheet );
						$options            = array(
							'' => array(
								'title' => __( 'Default', 'style-variation-switcher' ),
								'data'  => Variations::get_theme_defaults(),
							),
						) + $variations[ $group ];
						$current            = '' !== $selection[ $group ] && isset( $options[ $selection[ $group ] ] ) ? $options[ $selection[ $group ] ]['title'] : '';
						$currents[ $group ] = $current ? $current : $options['']['title'];
						$label_id           = 'svs-label-' . $group;
						?>
						<div class="svs__group" role="group" aria-labelledby="<?php echo esc_attr( $label_id ); ?>">
							<div class="svs__group-head">
								<p class="svs__group-title" id="<?php echo esc_attr( $label_id ); ?>">
									<span class="svs__group-name"><?php echo esc_html( $labels[ $group ] ); ?></span>
									<?php // The current pick, "Default" for the theme's own, so it's named without hovering, also on touch. ?>
									<span class="svs__group-current"><?php echo esc_html( $currents[ $group ] ); ?></span>
								</p>
								<?php Details::the_button( $group ); ?>
							</div>
							<div class="svs__grid svs__grid--<?php echo esc_attr( $group ); ?>">
								<?php
								foreach ( $options as $slug => $variation ) {
									self::the_tile( $group, (string) $slug, $variation, $selection[ $group ] === (string) $slug );
								}
								?>
							</div>
							<?php
							/**
							 * Fires after a group of variations in the switcher's panel, right below its tiles, like for
							 * "More color presets in the Pro version".
							 *
							 * @param string $group      The group: "style", "color" or "typography".
							 * @param array  $variations The group's variations, keyed by slug.
							 * @param string $stylesheet The active theme's stylesheet.
							 */
							self::the_extra( 'after_group', 'after-group', $group, $variations[ $group ], $stylesheet );
							?>
						</div>
					<?php endforeach; ?>
					<?php
					/**
					 * Fires at the end of the switcher's panel, below the groups, to add content of your own, like a
					 * documentation link or a "Get the theme" card.
					 *
					 * @param string $type       "saving" for users whose choice is saved, "visitor" for visitors.
					 * @param string $stylesheet The active theme's stylesheet.
					 */
					self::the_extra( 'panel_end', 'end', Selection::get_switcher_type(), $stylesheet );
					?>
				</div>

				<?php
				// The details of the current colors and fonts, each in place of the groups when opened.
				foreach ( $currents as $group => $current ) {
					Details::the_view( $group, $labels[ $group ], $current );
				}
				?>

				<?php self::the_theme(); ?>
				<span class="svs__status" role="status"></span>
			</div>

			<button type="button" id="svs-toggle" class="svs__toggle" aria-expanded="false" aria-controls="svs-panel" data-svs-toggle>
				<span class="svs__icon" aria-hidden="true">
					<?php // The Styles icon: a half-filled circle, as in the Site Editor. An × while the panel is open. ?>
					<?php self::the_icon( 'styles', 'svs__icon-styles' ); ?>
					<svg class="svs__icon-close" viewBox="0 0 24 24" width="24" height="24" focusable="false"><path d="M7 7l10 10M17 7L7 17" fill="none" stroke="currentColor" stroke-width="1.5" /></svg>
					<span class="svs__dot"></span>
				</span>
				<span class="svs__label">
					<span class="svs__label-open"><?php echo esc_html( self::get_button_label() ); ?></span>
					<span class="svs__label-close"><?php esc_html_e( 'Close', 'style-variation-switcher' ); ?></span>
				</span>
			</button>
			<span class="svs__tooltip" aria-hidden="true" hidden></span>
			<?php if ( self::shows_developer_tools() ) : ?>
				<?php self::the_viewer(); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * A tile: a button with the variation's preview. Its name is the button's label, and shows as a tooltip.
	 *
	 * @param string $group     The tile's group.
	 * @param string $slug      The variation's slug, empty for the theme's own.
	 * @param array  $variation The variation, with its title and data.
	 * @param bool   $selected  Whether it's the current choice.
	 */
	private static function the_tile( $group, $slug, $variation, $selected ) {
		$name  = $variation['title'];
		$label = $name;
		$fonts = '';
		if ( 'typography' === $group ) {
			$fonts = implode( ' / ', Variations::get_font_preview( $variation['data'] )['names'] );
			if ( $fonts ) {
				/* translators: 1: Typography preset name. 2: Font names, like "Lato / Literata". */
				$label = sprintf( __( '%1$s (%2$s)', 'style-variation-switcher' ), $name, $fonts );
			}
		}
		// A dot on presets whose color pairs fall short of AA, for users who can edit the theme.
		$issues = '';
		if ( 'typography' !== $group && Details::shows_contrast_dots() ) {
			$low = Details::get_low_contrast_pairs( $variation['data'] );
			if ( $low ) {
				/* translators: %s: A list of color pairs, like "Links and Button hover". */
				$issues = sprintf( __( 'Low contrast: %s', 'style-variation-switcher' ), wp_sprintf( '%l', $low ) );
				/* translators: 1: Preset name, or the name with its fonts. 2: The low-contrast note, like "Low contrast: Links". */
				$label = sprintf( __( '%1$s. %2$s', 'style-variation-switcher' ), $label, $issues );
			}
		}
		?>
		<button type="button" class="svs__tile svs__tile--<?php echo esc_attr( $group ); ?><?php echo $issues ? ' has-issues' : ''; ?>" data-group="<?php echo esc_attr( $group ); ?>" data-slug="<?php echo esc_attr( $slug ); ?>" data-name="<?php echo esc_attr( $name ); ?>" data-fonts="<?php echo esc_attr( $fonts ); ?>" data-issues="<?php echo esc_attr( $issues ); ?>" aria-label="<?php echo esc_attr( $label ); ?>" aria-pressed="<?php echo $selected ? 'true' : 'false'; ?>">
			<?php
			if ( 'color' === $group ) {
				echo '<span class="svs__stripes">';
				foreach ( Variations::get_swatches( $variation['data'] ) as $color ) {
					printf( '<span style="background:%s"></span>', esc_attr( $color ) );
				}
				echo '</span>';
			} elseif ( 'typography' === $group ) {
				$fonts = Variations::get_font_preview( $variation['data'] );
				printf(
					'<span class="svs__aa"><span style="font-family:%1$s">A</span><span style="font-family:%2$s">a</span></span>',
					esc_attr( $fonts['heading'] ? $fonts['heading'] : 'inherit' ),
					esc_attr( $fonts['body'] ? $fonts['body'] : 'inherit' )
				);
			} else {
				$preview = Variations::get_style_preview( $variation['data'] );
				printf(
					'<span class="svs__card" style="%1$s"><span class="svs__aa" style="%2$s">Aa</span><span class="svs__dots">',
					esc_attr( $preview['background'] ? 'background:' . $preview['background'] : '' ),
					esc_attr( ( $preview['heading'] ? 'font-family:' . $preview['heading'] . ';' : '' ) . ( $preview['text'] ? 'color:' . $preview['text'] : '' ) )
				);
				foreach ( $preview['dots'] as $color ) {
					printf( '<span style="background:%s"></span>', esc_attr( $color ) );
				}
				echo '</span></span>';
			}
			if ( $issues ) {
				echo '<span class="svs__tile-dot" aria-hidden="true"></span>';
			}
			?>
		</button>
		<?php
	}
}
