<?php
/**
 * The settings, and their page under Appearance.
 *
 * @package Specimen
 */

namespace Anders_Noren\Specimen;

defined( 'ABSPATH' ) || exit;

/**
 * Stores the settings in one option and renders the settings page.
 */
final class Settings {

	const OPTION = 'specimen_settings';
	const PAGE   = 'specimen';

	const PLACEMENTS = array( 'floating', 'admin-bar' );

	/**
	 * Settings for this request.
	 *
	 * @var array|null
	 */
	private static $settings = null;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'option_page_capability_' . self::PAGE, array( __CLASS__, 'capability' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( FILE ), array( __CLASS__, 'add_action_link' ) );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'add_row_meta' ), 10, 2 );
		add_action( 'update_option_' . self::OPTION, array( __CLASS__, 'flush' ) );
		add_action( 'add_option_' . self::OPTION, array( __CLASS__, 'flush' ) );
	}

	/**
	 * The defaults, worked out in code so installing the plugin writes nothing to the database.
	 *
	 * @return array
	 */
	public static function defaults() {
		$roles = array();
		foreach ( wp_roles()->role_objects as $slug => $role ) {
			if ( $role->has_cap( 'edit_theme_options' ) ) {
				$roles[] = $slug;
			}
		}
		return array(
			'roles'           => $roles,
			'visitors'        => false,
			'visitor_details' => false,
			'placement'       => 'admin-bar',
		);
	}

	/**
	 * The settings, or one of them.
	 *
	 * @param string $key Optional. A setting's key.
	 * @return mixed
	 */
	public static function get( $key = '' ) {
		if ( null === self::$settings ) {
			$saved    = get_option( self::OPTION );
			$settings = is_array( $saved ) ? self::sanitize( $saved ) : self::defaults();
			// Roles can be removed after the settings are saved.
			$settings['roles'] = array_values( array_intersect( $settings['roles'], array_keys( wp_roles()->roles ) ) );
			self::$settings    = $settings;
		}
		return $key ? self::$settings[ $key ] : self::$settings;
	}

	/**
	 * Forget the settings read in this request, after they are saved.
	 */
	public static function flush() {
		self::$settings = null;
	}

	/**
	 * Whether a user can switch styles and save the selection in a cookie (a saving switcher).
	 *
	 * @param int $user_id Optional. Defaults to the current user.
	 * @return bool
	 */
	public static function user_can_switch( $user_id = 0 ) {
		$user    = $user_id ? get_userdata( $user_id ) : wp_get_current_user();
		$can     = $user && $user->exists() && array_intersect( (array) $user->roles, self::get( 'roles' ) );
		$user_id = $user ? $user->ID : 0;

		/**
		 * Filters whether a logged-in user can switch styles and save the selection.
		 *
		 * @param bool $can     Whether the user has one of the roles in the settings.
		 * @param int  $user_id The user's ID.
		 */
		return (bool) apply_filters( 'specimen_can_switch', (bool) $can, $user_id );
	}

	/**
	 * Clean up submitted settings.
	 *
	 * @param mixed $input Submitted settings.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input     = is_array( $input ) ? $input : array();
		$roles     = isset( $input['roles'] ) ? array_map( 'sanitize_key', (array) $input['roles'] ) : array();
		$placement = isset( $input['placement'] ) ? sanitize_key( $input['placement'] ) : '';
		return array(
			'roles'           => array_values( array_intersect( $roles, array_keys( wp_roles()->roles ) ) ),
			'visitors'        => ! empty( $input['visitors'] ),
			'visitor_details' => ! empty( $input['visitor_details'] ),
			'placement'       => in_array( $placement, self::PLACEMENTS, true ) ? $placement : 'admin-bar',
		);
	}

	/**
	 * The page under Appearance.
	 */
	public static function add_page() {
		add_theme_page(
			/* translators: The plugin's name, as the title of its settings page and its menu item under Appearance. A name: keep it as it is unless your language writes it differently. */
			__( 'Specimen', 'specimen-style-switcher' ),
			/* translators: The plugin's name, as the title of its settings page and its menu item under Appearance. A name: keep it as it is unless your language writes it differently. */
			__( 'Specimen', 'specimen-style-switcher' ),
			'edit_theme_options',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Saving the settings takes the same capability as the page, not manage_options.
	 *
	 * @return string
	 */
	public static function capability() {
		return 'edit_theme_options';
	}

	/**
	 * A Settings link on the Plugins screen.
	 *
	 * @param string[] $links Action links.
	 * @return string[]
	 */
	public static function add_action_link( $links ) {
		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'themes.php?page=' . self::PAGE ) ),
				esc_html__( 'Settings', 'specimen-style-switcher' )
			)
		);
		return $links;
	}

	/**
	 * A "Documentation" link in the plugin's row on the Plugins screen, to the developer documentation in the readme
	 * on GitHub, where the help sends developers.
	 *
	 * @param string[] $meta The row's links, like the version and author.
	 * @param string   $file The plugin's file, relative to the plugins folder.
	 * @return string[]
	 */
	public static function add_row_meta( $meta, $file ) {
		if ( plugin_basename( FILE ) === $file ) {
			$meta[] = sprintf(
				'<a href="%s">%s</a>',
				esc_url( 'https://github.com/andersnoren/specimen#readme' ),
				esc_html__( 'Documentation', 'specimen-style-switcher' )
			);
		}
		return $meta;
	}

	/**
	 * Register the setting.
	 */
	public static function register() {
		register_setting(
			self::PAGE,
			self::OPTION,
			array(
				'type'              => 'object',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
			)
		);
	}

	/**
	 * The settings page's styles, on that page only.
	 *
	 * @param string $hook_suffix The current admin page.
	 */
	public static function enqueue( $hook_suffix ) {
		if ( 'appearance_page_' . self::PAGE !== $hook_suffix ) {
			return;
		}
		wp_enqueue_style( self::PAGE . '-settings', plugins_url( 'assets/css/settings.css', FILE ), array(), VERSION );

		// The details setting only applies with visitor mode on, so it's hidden while that's off, like core's
		// avatar settings under Settings › Discussion.
		wp_register_script( self::PAGE . '-settings', false, array(), VERSION, true );
		wp_enqueue_script( self::PAGE . '-settings' );
		wp_add_inline_script(
			self::PAGE . '-settings',
			"( () => { const visitors = document.getElementById( 'specimen-visitors' ), sub = document.getElementById( 'specimen-visitor-details' ); if ( ! visitors || ! sub ) { return; } visitors.addEventListener( 'change', () => sub.classList.toggle( 'hide-if-js', ! visitors.checked ) ); } )();"
		);
	}

	/**
	 * The settings page.
	 */
	public static function render() {
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return;
		}
		?>
		<div class="wrap specimen-settings">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<p class="specimen-settings__intro"><?php esc_html_e( 'Try the style variations of your block theme on your site. Pick a style, a color preset and a typography preset, and see them combined, as in the Site Editor. Switching never changes your site’s styles for anyone else.', 'specimen-style-switcher' ); ?></p>

			<?php
			// Pages outside Settings don't show the "Settings saved" notice by themselves.
			settings_errors();

			self::the_theme_notice();
			?>

			<div class="specimen-settings__column">

				<section class="specimen-card" aria-labelledby="specimen-settings-title">
					<h2 id="specimen-settings-title"><?php esc_html_e( 'Settings', 'specimen-style-switcher' ); ?></h2>

					<form action="options.php" method="post">
						<?php
						settings_fields( self::PAGE );
						self::the_roles_field();
						self::the_visitors_field();
						self::the_placement_field();
						submit_button();
						?>
					</form>
				</section>

				<section class="specimen-card" aria-labelledby="specimen-help-title">
					<h2 id="specimen-help-title"><?php esc_html_e( 'Help', 'specimen-style-switcher' ); ?></h2>

					<?php foreach ( self::get_faq() as $group ) : ?>
						<h3><?php echo esc_html( $group['title'] ); ?></h3>
						<?php
						foreach ( $group['questions'] as $question => $paragraphs ) {
							self::the_faq_item( $question, $paragraphs );
						}
						?>
					<?php endforeach; ?>
				</section>

				<section class="specimen-card" aria-labelledby="specimen-about-title">
					<h2 id="specimen-about-title"><?php esc_html_e( 'About Specimen', 'specimen-style-switcher' ); ?></h2>

					<p>
						<?php
						printf(
							/* translators: %s: The name of the plugin's author, linked to his website. */
							esc_html__( 'Specimen is a free, open source plugin created by %s.', 'specimen-style-switcher' ),
							'<a href="https://andersnoren.se">Anders Norén</a>'
						);
						?>
					</p>
				</section>

			</div>
		</div>
		<?php
	}

	/**
	 * The notice that says what the switcher offers for the active theme, or why it offers nothing.
	 */
	private static function the_theme_notice() {
		$theme = wp_get_theme()->get( 'Name' );

		if ( ! wp_is_block_theme() ) {
			/* translators: %s: Theme name. */
			$message = sprintf( __( '%s isn’t a block theme, so there are no style variations to switch between.', 'specimen-style-switcher' ), $theme );
			printf( '<div class="notice notice-warning inline"><p>%s</p></div>', esc_html( $message ) );
			return;
		}

		$counts = array_filter( array_map( 'count', Variations::get() ) );
		if ( ! $counts ) {
			/* translators: %s: Theme name. */
			$message = sprintf( __( '%s has no style variations to switch between.', 'specimen-style-switcher' ), $theme );
			printf( '<div class="notice notice-warning inline"><p>%s</p></div>', esc_html( $message ) );
			return;
		}

		$parts = array();
		if ( ! empty( $counts['style'] ) ) {
			/* translators: %s: Number of styles. */
			$parts[] = sprintf( _n( '%s style', '%s styles', $counts['style'], 'specimen-style-switcher' ), number_format_i18n( $counts['style'] ) );
		}
		if ( ! empty( $counts['color'] ) ) {
			/* translators: %s: Number of color presets. */
			$parts[] = sprintf( _n( '%s color preset', '%s color presets', $counts['color'], 'specimen-style-switcher' ), number_format_i18n( $counts['color'] ) );
		}
		if ( ! empty( $counts['typography'] ) ) {
			/* translators: %s: Number of typography presets. */
			$parts[] = sprintf( _n( '%s typography preset', '%s typography presets', $counts['typography'], 'specimen-style-switcher' ), number_format_i18n( $counts['typography'] ) );
		}

		/* translators: A notice at the top of the settings page. 1: Theme name. 2: A list like "5 color presets and 5 typography presets". */
		$message = sprintf( __( 'Style variations in %1$s: %2$s.', 'specimen-style-switcher' ), $theme, wp_sprintf( '%l', $parts ) );
		printf(
			'<div class="notice notice-info inline"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
			esc_html( $message ),
			esc_url( home_url( '/' ) ),
			/* translators: A link after the notice at the top of the settings page, like "Hemingway Blocks has 5 color presets.": opens the site, where the switcher is. */
			esc_html__( 'View site', 'specimen-style-switcher' )
		);
	}

	/**
	 * The roles field.
	 */
	private static function the_roles_field() {
		$selected = self::get( 'roles' );
		?>
		<fieldset class="specimen-field">
			<legend class="specimen-field__label"><?php esc_html_e( 'Logged-in users who can switch', 'specimen-style-switcher' ); ?></legend>
			<?php foreach ( wp_roles()->get_names() as $slug => $name ) : ?>
				<label class="specimen-field__option">
					<input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[roles][]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $selected, true ) ); ?> />
					<?php echo esc_html( translate_user_role( $name ) ); ?>
				</label>
			<?php endforeach; ?>
			<p class="description"><?php esc_html_e( 'Their choice is saved in a cookie in their browser, separately for each theme.', 'specimen-style-switcher' ); ?></p>
		</fieldset>
		<?php
	}

	/**
	 * The visitors field.
	 */
	private static function the_visitors_field() {
		?>
		<fieldset class="specimen-field">
			<legend class="specimen-field__label"><?php esc_html_e( 'Visitors', 'specimen-style-switcher' ); ?></legend>
			<label class="specimen-field__option">
				<input type="checkbox" id="specimen-visitors" name="<?php echo esc_attr( self::OPTION ); ?>[visitors]" value="1" <?php checked( self::get( 'visitors' ) ); ?> />
				<?php esc_html_e( 'Let visitors switch styles', 'specimen-style-switcher' ); ?>
			</label>
			<p class="description">
				<?php
				printf(
					/* translators: %s: The query parameter, like ?specimen=…. */
					esc_html__( 'For theme demo sites. A visitor’s choice is added to the page address (%s) and kept in their browser while they browse, so it works behind page caches. Pages with a choice in the address ask search engines not to index them.', 'specimen-style-switcher' ),
					'<code>?specimen=…</code>'
				);
				?>
			</p>
			<p class="description"><?php esc_html_e( 'Logged-in users in roles that can’t switch count as visitors.', 'specimen-style-switcher' ); ?></p>
			<div class="specimen-field__sub<?php echo self::get( 'visitors' ) ? '' : ' hide-if-js'; ?>" id="specimen-visitor-details">
				<label class="specimen-field__option">
					<input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[visitor_details]" value="1" <?php checked( self::get( 'visitor_details' ) ); ?> />
					<?php esc_html_e( 'Show color and font details to visitors', 'specimen-style-switcher' ); ?>
				</label>
				<p class="description"><?php /* translators: "Details" is the label of a button in the switcher. Translate it the same way. */ esc_html_e( 'The contrast of the current colors and the fonts and sizes in use, under “Details” in the switcher. Users who can switch and save always see them.', 'specimen-style-switcher' ); ?></p>
			</div>
		</fieldset>
		<?php
	}

	/**
	 * The placement field.
	 */
	private static function the_placement_field() {
		$labels = array(
			/* translators: An option of the Placement setting: the switcher opens from an item in the admin bar. */
			'admin-bar' => __( 'Admin bar', 'specimen-style-switcher' ),
			/* translators: An option of the Placement setting: the switcher opens from a button in the bottom corner of the page. */
			'floating'  => __( 'Floating button', 'specimen-style-switcher' ),
		);
		?>
		<fieldset class="specimen-field">
			<legend class="specimen-field__label"><?php /* translators: A setting: where the button that opens the switcher shows. Its options are "Admin bar" and "Floating button". */ esc_html_e( 'Placement', 'specimen-style-switcher' ); ?></legend>
			<?php foreach ( $labels as $value => $label ) : ?>
				<label class="specimen-field__option">
					<input type="radio" name="<?php echo esc_attr( self::OPTION ); ?>[placement]" value="<?php echo esc_attr( $value ); ?>" <?php checked( self::get( 'placement' ), $value ); ?> />
					<?php echo esc_html( $label ); ?>
				</label>
			<?php endforeach; ?>
			<p class="description"><?php esc_html_e( 'With the admin bar, anyone who sees the admin bar gets the switcher there. Everyone else, like visitors, gets the floating button in the bottom corner.', 'specimen-style-switcher' ); ?></p>
		</fieldset>
		<?php
	}

	/**
	 * The questions and answers on the settings page, in groups. Keep the readme's FAQ in step with them.
	 *
	 * @return array[] Groups, each with a title and questions keyed to their answers, one paragraph at a time.
	 *                 Text between backticks is shown as code.
	 */
	public static function get_faq() {
		return array(
			array(
				/* translators: The heading of a section of questions and answers on the settings page. */
				'title'     => __( 'Using the switcher', 'specimen-style-switcher' ),
				'questions' => array(
					__( 'Where is the switcher?', 'specimen-style-switcher' ) => array(
						/* translators: "Styles" is the label of the button that opens the switcher. Translate it the same way. */
						__( 'On your site, as “Styles” in the admin bar, for the users chosen in the settings above. Visitors, and anyone with the admin bar turned off, get a “Styles” button in the bottom corner instead. With the placement set to the floating button, everyone gets the button.', 'specimen-style-switcher' ),
						__( 'It shows on block themes that have style variations, and never in the admin.', 'specimen-style-switcher' ),
					),
					__( 'What’s the difference between styles, color presets and typography presets?', 'specimen-style-switcher' ) => array(
						__( 'A style changes the whole look: colors, fonts, spacing and more. A color preset changes only the colors, and a typography preset only the fonts, so they can be combined with each other and with a style, the same way as in the Site Editor.', 'specimen-style-switcher' ),
						__( 'Picking a style starts over from it, so the colors and fonts go back to that style’s own.', 'specimen-style-switcher' ),
					),
					__( 'Does switching change my site for everyone?', 'specimen-style-switcher' ) => array(
						__( 'No. A choice only applies to the person who made it, in their own browser. Your site’s styles stay as they are.', 'specimen-style-switcher' ),
						/* translators: Styles is the Styles screen of the Site Editor: use WordPress's own translation. "Edit styles" is the name of a link in the switcher's menu. Translate it the same way. */
						__( 'To keep a combination for everyone, pick it in the Site Editor, under Styles. “Edit styles” in the switcher’s menu (⋮) takes you there.', 'specimen-style-switcher' ),
					),
					__( 'What’s in the switcher’s menu?', 'specimen-style-switcher' ) => array(
						/* translators: "Edit styles", "Plugin settings", "Copy link" and "Reset styles" are the names of the items in the switcher's menu (⋮). Translate them the same way. */
						__( 'The ⋮ menu at the top of the switcher has “Edit styles”, which opens the Site Editor’s styles (for users who can edit the theme), “Plugin settings”, which opens the plugin’s settings (for users who can change them), “Copy link”, which copies the page’s address with your choice in it, for sharing, and “Reset styles”, which goes back to your site’s own styles. Visitors get “Copy link” and “Reset styles”.', 'specimen-style-switcher' ),
					),
					__( 'What do the details show?', 'specimen-style-switcher' ) => array(
						/* translators: "Details" is the label of a button in the switcher. Colors and Typography are the names of the switcher's groups, as in the Site Editor. Translate all three the same way. */
						__( '“Details” next to Colors and Typography shows what the current choice uses, with the group’s choices at the top, so you can compare them without going back.', 'specimen-style-switcher' ),
						/* translators: The text between backticks is a CSS variable, shown as code. Keep it as it is. */
						__( 'For colors: how many of the color pairs the theme sets pass AA under the accessibility guidelines (WCAG), and each pair’s contrast. The pairs are text, links, headings, buttons and captions, their hover colors, and blocks with a background of their own. Then the palette: click a color’s value to copy it, or its slug to copy its CSS variable, like `var(--wp--preset--color--base)`.', 'specimen-style-switcher' ),
						__( 'For typography: each font with a sample, the weights and styles it loads, how many files that takes and their size, and whether the styles use it at all, since WordPress loads it either way. Then the font sizes, with the range of fluid ones.', 'specimen-style-switcher' ),
						/* translators: "Show color and font details to visitors" is the name of a setting on this page. Translate it the same way. */
						__( 'The palette and the font sizes are folded at first; open them to see the colors and sizes. Users who can edit the theme also get a pencil that opens the section in the Site Editor, and a red dot on color presets with pairs below AA. Visitors see the details only when “Show color and font details to visitors” is on.', 'specimen-style-switcher' ),
					),
					__( 'What are the developer tools?', 'specimen-style-switcher' ) => array(
						/* translators: Developer is the heading of a section in the switcher's menu (⋮). The text between backticks is a file name, shown as code. Keep it as it is. */
						__( 'On local and development sites, users who can edit the theme get a Developer section in the switcher’s ⋮ menu. It shows the theme’s `theme.json`, the file of each picked preset, and the merged JSON WordPress uses for the current choice, in a viewer with line numbers. The files open in your code editor, Visual Studio Code by default.', 'specimen-style-switcher' ),
						/* translators: "Check for issues" is the name of an item in the switcher's menu. Styles, Colors and Typography are the names of the switcher's groups, as in the Site Editor's Styles screen. Translate them the same way. */
						__( '“Check for issues” looks for problems WordPress doesn’t report: files that aren’t valid JSON, presets that styles use but nothing defines, missing font files, presets with the same title, and presets WordPress lists under Styles instead of Colors or Typography. Each issue opens its file at its line.', 'specimen-style-switcher' ),
					),
					__( 'Can I use the switcher with a keyboard?', 'specimen-style-switcher' ) => array(
						/* translators: Tab, Enter, Space and Escape are keys on the keyboard. Use the names they have on keyboards in your language. */
						__( 'Yes. Tab moves between the groups, the arrow keys move between the choices in a group, and Enter or Space picks one. Escape closes the menu or the switcher. The name of each choice shows as you move.', 'specimen-style-switcher' ),
					),
					__( 'Why does the page reload when I pick something?', 'specimen-style-switcher' ) => array(
						__( 'So that WordPress builds the page with the new styles, exactly as it would if they were your site’s own. That way everything follows along: fonts, block styles, and anything your theme or other plugins do with the styles.', 'specimen-style-switcher' ),
					),
				),
			),
			array(
				/* translators: The heading of a section of questions and answers on the settings page. */
				'title'     => __( 'Visitors and demo sites', 'specimen-style-switcher' ),
				'questions' => array(
					__( 'How do visitors’ choices work with page caches?', 'specimen-style-switcher' ) => array(
						/* translators: The text between backticks is part of a web address, shown as code. Keep it as it is. */
						__( 'A visitor’s choice is added to the page address, like `?specimen=…`, and kept in their browser, so the links they follow on your site carry it along.', 'specimen-style-switcher' ),
						/* translators: The text between backticks is the name of a query parameter, shown as code. Keep it as it is. */
						__( 'Page caches treat an address with a choice as a page of its own, or skip the cache for it. A cache or CDN that ignores query strings would show every visitor the default styles. If that happens, set it to take the `specimen` parameter into account.', 'specimen-style-switcher' ),
					),
					__( 'Will pages with a style choice show up in search results?', 'specimen-style-switcher' ) => array(
						__( 'No. Pages with a choice in the address ask search engines not to index them, and posts and pages point them to the address without the choice.', 'specimen-style-switcher' ),
					),
					__( 'What if a visitor has JavaScript turned off?', 'specimen-style-switcher' ) => array(
						__( 'The switcher needs JavaScript. Without it, visitors see your site’s own styles.', 'specimen-style-switcher' ),
					),
				),
			),
			array(
				/* translators: The heading of a section of questions and answers on the settings page. */
				'title'     => __( 'Themes', 'specimen-style-switcher' ),
				'questions' => array(
					__( 'Why don’t I see the switcher?', 'specimen-style-switcher' ) => array(
						__( 'It only shows when all of these are true: the active theme is a block theme, the theme has style variations, and you are logged in with one of the roles chosen above, or visitors are allowed to switch. The notice at the top of this page says what the switcher offers for your theme.', 'specimen-style-switcher' ),
					),
					__( 'Does it work with child themes?', 'specimen-style-switcher' ) => array(
						__( 'Yes. Like the Site Editor, the switcher offers the parent theme’s style variations as well as the child theme’s own. If both have a variation file with the same name, the child theme’s is used.', 'specimen-style-switcher' ),
					),
					__( 'Why don’t block style variations show up?', 'specimen-style-switcher' ) => array(
						__( 'Block style variations, like a theme’s alternative look for buttons or groups, belong to single blocks rather than the whole site, so you choose them in the editor. They still change along with a style or preset that changes them.', 'specimen-style-switcher' ),
					),
				),
			),
			array(
				/* translators: The heading of a section of questions and answers on the settings page. */
				'title'     => __( 'Privacy', 'specimen-style-switcher' ),
				'questions' => array(
					__( 'Does the plugin use cookies or track visitors?', 'specimen-style-switcher' ) => array(
						__( 'Logged-in users who can switch get one cookie, holding only the variations they picked for each theme. Visitors’ choices are kept in their browser’s local storage.', 'specimen-style-switcher' ),
						__( 'Nothing is sent anywhere, and nothing about visitors is stored on your site.', 'specimen-style-switcher' ),
					),
					__( 'What does the plugin store on my site?', 'specimen-style-switcher' ) => array(
						__( 'Its settings, and a copy of the block styles for each combination of variations that has been viewed, for up to 20 combinations at a time, kept for a day, so pages with a choice load as fast as other pages. On sites with a persistent object cache, WordPress keeps the copies there instead.', 'specimen-style-switcher' ),
						__( 'Your theme’s styles and anything you’ve saved in the Site Editor are never changed.', 'specimen-style-switcher' ),
					),
				),
			),
			array(
				/* translators: The heading of a section of questions and answers on the settings page. */
				'title'     => __( 'About the plugin', 'specimen-style-switcher' ),
				'questions' => array(
					__( 'Will it slow my site down?', 'specimen-style-switcher' ) => array(
						__( 'For people who haven’t picked anything, the plugin only checks whether they can switch. A page with a choice is built like any other page. The first time a combination is shown, its block styles are built and saved, and after that the saved copy is used.', 'specimen-style-switcher' ),
					),
					__( 'What happens when I delete the plugin?', 'specimen-style-switcher' ) => array(
						__( 'Its settings and saved block styles are removed. Cookies and browser storage are left in people’s browsers, where they do nothing without the plugin.', 'specimen-style-switcher' ),
					),
					__( 'Is there documentation for developers?', 'specimen-style-switcher' ) => array(
						/* translators: A Markdown link: translate only the text in square brackets, and keep the address in parentheses as it is. */
						__( 'Yes, in the plugin’s [readme on GitHub](https://github.com/andersnoren/specimen#readme): its filters and actions, template functions for your own buttons and links, buttons that pick a style, body classes, JavaScript events, and the developer tools for theme authors.', 'specimen-style-switcher' ),
					),
				),
			),
		);
	}

	/**
	 * A question with an answer that opens when it is clicked.
	 *
	 * @param string   $question   The question.
	 * @param string[] $paragraphs The answer, one paragraph at a time. Text between backticks is shown as code, and
	 *                             [text](https://…) as a link.
	 */
	private static function the_faq_item( $question, $paragraphs ) {
		echo '<details class="specimen-disclosure"><summary>' . esc_html( $question ) . '</summary>';
		foreach ( $paragraphs as $paragraph ) {
			$html = preg_replace( '/`([^`]+)`/', '<code>$1</code>', esc_html( $paragraph ) );
			$html = preg_replace_callback(
				'/\[([^\]]+)\]\((https:\/\/[^)\s]+)\)/',
				function ( $link ) {
					return '<a href="' . esc_url( $link[2] ) . '">' . $link[1] . '</a>';
				},
				$html
			);
			echo '<p>' . $html . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped first; only code tags and links (escaped) are added.
		}
		echo '</details>';
	}
}
