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
	 * The developer tools' links: the theme's theme.json and the file of each picked variation, opening in a code
	 * editor, then the merged theme.json data.
	 *
	 * @return array[] Links, each with "label", "title" (a tooltip), "url", "protocols" (allowed URL schemes) and
	 *                 "new_tab".
	 */
	private static function get_developer_links() {
		$links = array();
		foreach ( array( get_stylesheet_directory(), get_template_directory() ) as $directory ) {
			if ( file_exists( $directory . '/theme.json' ) ) {
				$links[] = self::get_file_link( $directory . '/theme.json', 'theme' );
				break;
			}
		}
		$variations = Variations::get();
		foreach ( Selection::get() as $group => $slug ) {
			if ( $slug && ! empty( $variations[ $group ][ $slug ]['file'] ) ) {
				$links[] = self::get_file_link( $variations[ $group ][ $slug ]['file'], $group );
			}
		}

		$query = array( 'svs-theme-json' => wp_create_nonce( 'svs-theme-json' ) );
		// A choice in the address applies to that page view only, so keep it.
		$url     = Selection::has_query_var() ? Selection::get_url( Selection::get() ) : home_url( '/' );
		$links[] = array(
			'label'     => __( 'View merged JSON', 'style-variation-switcher' ),
			'title'     => '',
			'url'       => add_query_arg( $query, $url ),
			'protocols' => null,
			'new_tab'   => true,
		);
		return $links;
	}

	/**
	 * A link that opens a theme file in a code editor, or shows it in the browser when there's no editor link. The
	 * file's path in the theme is the link's tooltip.
	 *
	 * @param string $file The file's full path.
	 * @param string $kind "theme" for theme.json, or the variation's group.
	 * @return array A link, with "label", "title", "url", "protocols" and "new_tab".
	 */
	private static function get_file_link( $file, $kind ) {
		$file = wp_normalize_path( $file );
		// The path in the theme's folder, with the parent theme's folder name when it's the parent's file.
		$theme_root = wp_normalize_path( get_theme_root() ) . '/';
		$relative   = str_replace( array( wp_normalize_path( get_stylesheet_directory() ) . '/', $theme_root ), '', $file );

		// Encoded per segment, keeping the drive letter's colon on Windows.
		$encoded = str_replace( '%3A', ':', implode( '/', array_map( 'rawurlencode', explode( '/', ltrim( $file, '/' ) ) ) ) );

		/**
		 * Filters the link that opens a theme file in a code editor, from the developer tools in the ⋮ menu. The
		 * default opens it in Visual Studio Code. Return a link for another editor, like
		 * "cursor://file/{path}" or "phpstorm://open?file={path}", or change the path when the site runs in a
		 * container. Return an empty string to show the file in the browser instead.
		 *
		 * @param string $url  The link. Default "vscode://file/" followed by the path.
		 * @param string $file The file's full path on the server.
		 */
		$url = (string) apply_filters( 'style_variation_switcher_editor_url', 'vscode://file/' . $encoded, $file );

		$open = array(
			'theme'      => __( 'Open theme.json', 'style-variation-switcher' ),
			'style'      => __( 'Open style JSON', 'style-variation-switcher' ),
			'color'      => __( 'Open color JSON', 'style-variation-switcher' ),
			'typography' => __( 'Open typography JSON', 'style-variation-switcher' ),
		);
		$view = array(
			'theme'      => __( 'View theme.json', 'style-variation-switcher' ),
			'style'      => __( 'View style JSON', 'style-variation-switcher' ),
			'color'      => __( 'View color JSON', 'style-variation-switcher' ),
			'typography' => __( 'View typography JSON', 'style-variation-switcher' ),
		);

		if ( '' === $url ) {
			return array(
				'label'     => $view[ $kind ],
				'title'     => $relative,
				'url'       => str_replace( $theme_root, trailingslashit( get_theme_root_uri() ), $file ),
				'protocols' => null,
				'new_tab'   => true,
			);
		}
		$scheme = wp_parse_url( $url, PHP_URL_SCHEME );
		return array(
			'label'     => $open[ $kind ],
			'title'     => $relative,
			'url'       => $url,
			'protocols' => $scheme ? array( $scheme ) : null,
			'new_tab'   => false,
		);
	}

	/**
	 * The merged theme.json data for the current choice, as JSON, for the developer tools' "View merged JSON":
	 * WordPress's defaults, the theme's data with the picked variations, and the user's changes from the Site Editor.
	 */
	public static function print_theme_json() {
		if ( ! isset( $_GET['svs-theme-json'] ) || ! self::is_shown() || ! self::shows_developer_tools() ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_GET['svs-theme-json'] ) ), 'svs-theme-json' ) ) {
			wp_die( esc_html__( 'The link has expired. Reload the page and try again.', 'style-variation-switcher' ), 403 );
		}
		nocache_headers();
		header( 'Content-Type: application/json; charset=' . get_option( 'blog_charset' ) );
		header( 'X-Robots-Tag: noindex' );
		echo wp_json_encode( \WP_Theme_JSON_Resolver::get_merged_data()->get_raw_data(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		exit;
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

		// Core's design tokens (WordPress 7.2's --wpds-* variables), so the switcher follows the editor's colors and
		// type. Older versions don't have the stylesheet, and the switcher's own values are used instead.
		$deps = wp_style_is( 'wp-theme', 'registered' ) ? array( 'wp-theme' ) : array();
		wp_enqueue_style( self::HANDLE, plugins_url( 'assets/css/switcher.css', FILE ), $deps, self::asset_version( 'assets/css/switcher.css' ) );
		wp_enqueue_script( self::HANDLE, plugins_url( 'assets/js/switcher.js', FILE ), array(), self::asset_version( 'assets/js/switcher.js' ), array( 'in_footer' => true ) );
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
						'loading' => __( 'Loading the styles…', 'style-variation-switcher' ),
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
	 * @param string $name       Icon name in core's "core" collection: "more-vertical" or "styles".
	 * @param string $class_name Optional. A class for the SVG.
	 */
	private static function the_icon( $name, $class_name = '' ) {
		if ( function_exists( 'wp_get_icon' ) ) {
			$icon = wp_get_icon( 'core/' . $name, array( 'class' => $class_name ) );
			if ( $icon ) {
				echo $icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core's icon library sanitizes the SVG when it registers it.
				return;
			}
		}
		$paths = array(
			'more-vertical' => '<path d="M11.75 18.25L12.25 18.25L12.25 17.75L11.75 17.75L11.75 18.25ZM11.75 12.25L12.25 12.25L12.25 11.75L11.75 11.75L11.75 12.25ZM11.75 6.25L12.25 6.25L12.25 5.75L11.75 5.75L11.75 6.25Z" fill="currentColor" />',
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
	 * @param string $hook     The action.
	 * @param string $modifier A class modifier for the wrapper, like "end".
	 * @param mixed  ...$args  Arguments for the action.
	 */
	private static function the_extra( $hook, $modifier, ...$args ) {
		ob_start();
		do_action( $hook, ...$args );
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
	 * The panel's actions, in its header: Reset styles, and for users who can, Settings and the Site Editor. With
	 * more than one action, they're in a menu behind a ⋮ button, like the Site Editor's; with only Reset styles
	 * (visitors, and users who can't change settings), it's a button of its own, shown when something is picked.
	 *
	 * @param bool $has_selection Whether anything is picked.
	 */
	private static function the_actions( $has_selection ) {
		$links = array();
		if ( current_user_can( 'edit_theme_options' ) && wp_is_block_theme() ) {
			// The Site Editor's Styles screen: "?p=/styles" since WordPress 6.8, "?path=/wp_global_styles" before.
			$path    = version_compare( get_bloginfo( 'version' ), '6.8', '>=' ) ? 'site-editor.php?p=%2Fstyles' : 'site-editor.php?path=%2Fwp_global_styles';
			$links[] = array(
				'label' => __( 'Site Editor', 'style-variation-switcher' ),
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
		 * Filters the links in the switcher's ⋮ menu, like a "Get this theme" link on a demo site. Reset styles
		 * always comes last. With no links, Reset styles is a button of its own.
		 *
		 * @param array[] $links Links, each with "label" and "url". By default the Site Editor and the plugin's
		 *                       settings, for users who can use them.
		 */
		$links = array_values(
			array_filter(
				(array) apply_filters( 'style_variation_switcher_menu_items', $links ),
				function ( $link ) {
					return is_array( $link ) && ! empty( $link['label'] ) && ! empty( $link['url'] );
				}
			)
		);

		$developer_links = self::shows_developer_tools() ? self::get_developer_links() : array();

		if ( ! $links && ! $developer_links ) {
			?>
			<button type="button" class="svs__reset"<?php echo $has_selection ? '' : ' hidden'; ?>><span><?php esc_html_e( 'Reset styles', 'style-variation-switcher' ); ?></span></button>
			<?php
			return;
		}
		?>
		<div class="svs__more">
			<button type="button" class="svs__more-toggle" aria-haspopup="menu" aria-expanded="false" aria-controls="svs-menu" aria-label="<?php esc_attr_e( 'Options', 'style-variation-switcher' ); ?>">
				<span class="svs__icon" aria-hidden="true"><?php self::the_icon( 'more-vertical' ); ?></span>
			</button>
			<div id="svs-menu" class="svs__menu" role="menu" aria-label="<?php esc_attr_e( 'Options', 'style-variation-switcher' ); ?>" hidden>
				<?php foreach ( $links as $link ) : ?>
					<a class="svs__menu-item" role="menuitem" tabindex="-1" href="<?php echo esc_url( $link['url'] ); ?>"><?php echo esc_html( $link['label'] ); ?></a>
				<?php endforeach; ?>
				<?php if ( $developer_links ) : ?>
					<?php if ( $links ) : ?>
						<span class="svs__menu-separator" role="separator"></span>
					<?php endif; ?>
					<div class="svs__menu-group" role="group" aria-labelledby="svs-menu-developer">
						<span id="svs-menu-developer" class="svs__menu-label"><?php esc_html_e( 'Developer', 'style-variation-switcher' ); ?></span>
						<?php foreach ( $developer_links as $link ) : ?>
							<a class="svs__menu-item" role="menuitem" tabindex="-1" href="<?php echo esc_url( $link['url'], $link['protocols'] ); ?>"<?php echo $link['title'] ? ' title="' . esc_attr( $link['title'] ) . '"' : ''; ?><?php echo $link['new_tab'] ? ' target="_blank" rel="noopener"' : ''; ?>><?php echo esc_html( $link['label'] ); ?></a>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
				<span class="svs__menu-separator" role="separator"></span>
				<button type="button" class="svs__menu-item svs__reset" role="menuitem" tabindex="-1"<?php echo $has_selection ? '' : ' aria-disabled="true"'; ?>><span><?php esc_html_e( 'Reset styles', 'style-variation-switcher' ); ?></span></button>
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
					self::the_extra( 'style_variation_switcher_panel_start', 'start', Selection::get_switcher_type(), $stylesheet );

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
						self::the_extra( 'style_variation_switcher_before_group', 'before-group', $group, $variations[ $group ], $stylesheet );
						$options  = array(
							'' => array(
								'title' => __( 'Default', 'style-variation-switcher' ),
								'data'  => Variations::get_theme_defaults(),
							),
						) + $variations[ $group ];
						$current  = '' !== $selection[ $group ] && isset( $options[ $selection[ $group ] ] ) ? $options[ $selection[ $group ] ]['title'] : '';
						$label_id = 'svs-label-' . $group;
						?>
						<div class="svs__group" role="group" aria-labelledby="<?php echo esc_attr( $label_id ); ?>">
							<p class="svs__group-title" id="<?php echo esc_attr( $label_id ); ?>">
								<span class="svs__group-name"><?php echo esc_html( $labels[ $group ] ); ?></span>
								<?php if ( $current ) : ?>
									<span class="svs__group-current"><?php echo esc_html( $current ); ?></span>
								<?php endif; ?>
							</p>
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
							self::the_extra( 'style_variation_switcher_after_group', 'after-group', $group, $variations[ $group ], $stylesheet );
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
					self::the_extra( 'style_variation_switcher_panel_end', 'end', Selection::get_switcher_type(), $stylesheet );
					?>
				</div>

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
		?>
		<button type="button" class="svs__tile svs__tile--<?php echo esc_attr( $group ); ?>" data-group="<?php echo esc_attr( $group ); ?>" data-slug="<?php echo esc_attr( $slug ); ?>" data-name="<?php echo esc_attr( $name ); ?>" data-fonts="<?php echo esc_attr( $fonts ); ?>" aria-label="<?php echo esc_attr( $label ); ?>" aria-pressed="<?php echo $selected ? 'true' : 'false'; ?>">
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
			?>
		</button>
		<?php
	}
}
