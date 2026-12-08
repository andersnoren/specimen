<?php
/**
 * The settings, and their page under Appearance.
 *
 * @package Style_Variation_Switcher
 */

namespace Anders_Noren\Style_Variation_Switcher;

defined( 'ABSPATH' ) || exit;

/**
 * Stores the settings in one option and renders the settings page.
 */
final class Settings {

	const OPTION = 'style_variation_switcher_settings';
	const PAGE   = 'style-variation-switcher';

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
			'roles'     => $roles,
			'visitors'  => false,
			'placement' => 'admin-bar',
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
		return (bool) apply_filters( 'style_variation_switcher_can_switch', (bool) $can, $user_id );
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
			'roles'     => array_values( array_intersect( $roles, array_keys( wp_roles()->roles ) ) ),
			'visitors'  => ! empty( $input['visitors'] ),
			'placement' => in_array( $placement, self::PLACEMENTS, true ) ? $placement : 'admin-bar',
		);
	}

	/**
	 * The page under Appearance.
	 */
	public static function add_page() {
		add_theme_page(
			__( 'Style Variation Switcher', 'style-variation-switcher' ),
			__( 'Style Switcher', 'style-variation-switcher' ),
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
				esc_html__( 'Settings', 'style-variation-switcher' )
			)
		);
		return $links;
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
	}

	/**
	 * The settings page.
	 */
	public static function render() {
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return;
		}
		?>
		<div class="wrap svs-settings">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<p class="svs-settings__intro"><?php esc_html_e( 'Try the style variations of your block theme on your site. Pick a style, a color preset and a typography preset, and see them combined, as in the Site Editor. Switching never changes your site’s styles for anyone else.', 'style-variation-switcher' ); ?></p>

			<?php
			// Pages outside Settings don't show the "Settings saved" notice by themselves.
			settings_errors();

			self::the_theme_notice();
			?>

			<div class="svs-settings__column">

				<section class="svs-card" aria-labelledby="svs-settings-title">
					<h2 id="svs-settings-title"><?php esc_html_e( 'Settings', 'style-variation-switcher' ); ?></h2>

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

				<section class="svs-card" aria-labelledby="svs-help-title">
					<h2 id="svs-help-title"><?php esc_html_e( 'Help', 'style-variation-switcher' ); ?></h2>

					<?php foreach ( self::get_faq() as $group ) : ?>
						<h3><?php echo esc_html( $group['title'] ); ?></h3>
						<?php
						foreach ( $group['questions'] as $question => $paragraphs ) {
							self::the_faq_item( $question, $paragraphs );
						}
						?>
					<?php endforeach; ?>
				</section>

				<section class="svs-card" aria-labelledby="svs-about-title">
					<h2 id="svs-about-title"><?php esc_html_e( 'About Style Variation Switcher', 'style-variation-switcher' ); ?></h2>

					<p>
						<?php
						printf(
							/* translators: %s: The name of the plugin's author, linked to his website. */
							esc_html__( 'Style Variation Switcher is a free, open source plugin created by %s.', 'style-variation-switcher' ),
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
			$message = sprintf( __( '%s isn’t a block theme, so there are no style variations to switch between.', 'style-variation-switcher' ), $theme );
			printf( '<div class="notice notice-warning inline"><p>%s</p></div>', esc_html( $message ) );
			return;
		}

		$counts = array_filter( array_map( 'count', Variations::get() ) );
		if ( ! $counts ) {
			/* translators: %s: Theme name. */
			$message = sprintf( __( '%s has no style variations to switch between.', 'style-variation-switcher' ), $theme );
			printf( '<div class="notice notice-warning inline"><p>%s</p></div>', esc_html( $message ) );
			return;
		}

		$parts = array();
		if ( ! empty( $counts['style'] ) ) {
			/* translators: %s: Number of styles. */
			$parts[] = sprintf( _n( '%s style', '%s styles', $counts['style'], 'style-variation-switcher' ), number_format_i18n( $counts['style'] ) );
		}
		if ( ! empty( $counts['color'] ) ) {
			/* translators: %s: Number of color presets. */
			$parts[] = sprintf( _n( '%s color preset', '%s color presets', $counts['color'], 'style-variation-switcher' ), number_format_i18n( $counts['color'] ) );
		}
		if ( ! empty( $counts['typography'] ) ) {
			/* translators: %s: Number of typography presets. */
			$parts[] = sprintf( _n( '%s typography preset', '%s typography presets', $counts['typography'], 'style-variation-switcher' ), number_format_i18n( $counts['typography'] ) );
		}

		/* translators: 1: Theme name. 2: A list like "5 color presets and 5 typography presets". */
		$message = sprintf( __( '%1$s has %2$s.', 'style-variation-switcher' ), $theme, wp_sprintf( '%l', $parts ) );
		printf(
			'<div class="notice notice-info inline"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
			esc_html( $message ),
			esc_url( home_url( '/' ) ),
			esc_html__( 'View site', 'style-variation-switcher' )
		);
	}

	/**
	 * The roles field.
	 */
	private static function the_roles_field() {
		$selected = self::get( 'roles' );
		?>
		<fieldset class="svs-field">
			<legend class="svs-field__label"><?php esc_html_e( 'Logged-in users who can switch', 'style-variation-switcher' ); ?></legend>
			<?php foreach ( wp_roles()->get_names() as $slug => $name ) : ?>
				<label class="svs-field__option">
					<input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[roles][]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $selected, true ) ); ?> />
					<?php echo esc_html( translate_user_role( $name ) ); ?>
				</label>
			<?php endforeach; ?>
			<p class="description"><?php esc_html_e( 'Their choice is saved in a cookie in their browser, separately for each theme.', 'style-variation-switcher' ); ?></p>
		</fieldset>
		<?php
	}

	/**
	 * The visitors field.
	 */
	private static function the_visitors_field() {
		?>
		<fieldset class="svs-field">
			<legend class="svs-field__label"><?php esc_html_e( 'Visitors', 'style-variation-switcher' ); ?></legend>
			<label class="svs-field__option">
				<input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[visitors]" value="1" <?php checked( self::get( 'visitors' ) ); ?> />
				<?php esc_html_e( 'Let visitors switch styles', 'style-variation-switcher' ); ?>
			</label>
			<p class="description">
				<?php
				printf(
					/* translators: %s: The query parameter, like ?style-variation=…. */
					esc_html__( 'For theme demo sites. A visitor’s choice is added to the page address (%s) and kept in their browser while they browse, so it works behind page caches. Pages with a choice in the address ask search engines not to index them.', 'style-variation-switcher' ),
					'<code>?style-variation=…</code>'
				);
				?>
			</p>
			<p class="description"><?php esc_html_e( 'Logged-in users in roles that can’t switch count as visitors.', 'style-variation-switcher' ); ?></p>
		</fieldset>
		<?php
	}

	/**
	 * The placement field.
	 */
	private static function the_placement_field() {
		$labels = array(
			'admin-bar' => __( 'Admin bar', 'style-variation-switcher' ),
			'floating'  => __( 'Floating button', 'style-variation-switcher' ),
		);
		?>
		<fieldset class="svs-field">
			<legend class="svs-field__label"><?php esc_html_e( 'Placement', 'style-variation-switcher' ); ?></legend>
			<?php foreach ( $labels as $value => $label ) : ?>
				<label class="svs-field__option">
					<input type="radio" name="<?php echo esc_attr( self::OPTION ); ?>[placement]" value="<?php echo esc_attr( $value ); ?>" <?php checked( self::get( 'placement' ), $value ); ?> />
					<?php echo esc_html( $label ); ?>
				</label>
			<?php endforeach; ?>
			<p class="description"><?php esc_html_e( 'With the admin bar, anyone who sees the admin bar gets the switcher there. Everyone else, like visitors, gets the floating button in the bottom corner.', 'style-variation-switcher' ); ?></p>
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
				'title'     => __( 'Using the switcher', 'style-variation-switcher' ),
				'questions' => array(
					__( 'Where is the switcher?', 'style-variation-switcher' ) => array(
						__( 'On your site, as “Styles” in the admin bar, for the users chosen in the settings above. Visitors, and anyone with the admin bar turned off, get a “Styles” button in the bottom corner instead. With the placement set to the floating button, everyone gets the button.', 'style-variation-switcher' ),
						__( 'It shows on block themes that have style variations, and never in the admin.', 'style-variation-switcher' ),
					),
					__( 'What’s the difference between styles, color presets and typography presets?', 'style-variation-switcher' ) => array(
						__( 'A style changes the whole look: colors, fonts, spacing and more. A color preset changes only the colors, and a typography preset only the fonts, so they can be combined with each other and with a style, the same way as in the Site Editor.', 'style-variation-switcher' ),
						__( 'Picking a style starts over from it, so the colors and fonts go back to that style’s own.', 'style-variation-switcher' ),
					),
					__( 'Does switching change my site for everyone?', 'style-variation-switcher' ) => array(
						__( 'No. A choice only applies to the person who made it, in their own browser. Your site’s styles stay as they are.', 'style-variation-switcher' ),
						__( 'To keep a combination for everyone, pick it in the Site Editor, under Styles. “Edit styles” in the switcher’s menu (⋮) takes you there.', 'style-variation-switcher' ),
					),
					__( 'What’s in the switcher’s menu?', 'style-variation-switcher' ) => array(
						__( 'The ⋮ menu at the top of the switcher has “Edit styles”, which opens the Site Editor’s styles (for users who can edit the theme), “Plugin settings”, which opens these settings (for users who can change them), “Copy link”, which copies the page’s address with your choice in it, for sharing, and “Reset styles”, which goes back to your site’s own styles. Visitors get “Copy link” and “Reset styles”.', 'style-variation-switcher' ),
					),
					__( 'What’s behind “Details”?', 'style-variation-switcher' ) => array(
						__( '“Details” next to Colors and Typography shows what the current choice uses. For colors: the contrast of text, links and buttons against their backgrounds, and every palette color with its value and its contrast against the background, marked AAA, AA, AA large or low by the accessibility guidelines (WCAG). For typography: each font, with a sample, the weights and styles it loads and what it’s used for, and the font sizes, with the range of fluid ones. Click a color’s value to copy it.', 'style-variation-switcher' ),
						__( 'It’s shown to everyone who gets the switcher. `style_variation_switcher_show_details` turns it off, for everyone or, with its second argument, for visitors only.', 'style-variation-switcher' ),
					),
					__( 'Can I use the switcher with a keyboard?', 'style-variation-switcher' ) => array(
						__( 'Yes. Tab moves between the groups, the arrow keys move between the choices in a group, and Enter or Space picks one. Escape closes the menu or the switcher. The name of each choice shows as you move.', 'style-variation-switcher' ),
					),
					__( 'Why does the page reload when I pick something?', 'style-variation-switcher' ) => array(
						__( 'So that WordPress builds the page with the new styles, exactly as it would if they were your site’s own. That way everything follows along: fonts, block styles, and anything your theme or other plugins do with the styles.', 'style-variation-switcher' ),
					),
				),
			),
			array(
				'title'     => __( 'Visitors and demo sites', 'style-variation-switcher' ),
				'questions' => array(
					__( 'How do visitors’ choices work with page caches?', 'style-variation-switcher' ) => array(
						__( 'A visitor’s choice is added to the page address, like `?style-variation=…`, and kept in their browser, so the links they follow on your site carry it along.', 'style-variation-switcher' ),
						__( 'Page caches treat an address with a choice as a page of its own, or skip the cache for it. A cache or CDN that ignores query strings would show every visitor the default styles. If that happens, set it to take the `style-variation` parameter into account.', 'style-variation-switcher' ),
					),
					__( 'Will pages with a style choice show up in search results?', 'style-variation-switcher' ) => array(
						__( 'No. Pages with a choice in the address ask search engines not to index them, and posts and pages point them to the address without the choice.', 'style-variation-switcher' ),
					),
					__( 'What if a visitor has JavaScript turned off?', 'style-variation-switcher' ) => array(
						__( 'The switcher needs JavaScript. Without it, visitors see your site’s own styles.', 'style-variation-switcher' ),
					),
				),
			),
			array(
				'title'     => __( 'Themes', 'style-variation-switcher' ),
				'questions' => array(
					__( 'Why don’t I see the switcher?', 'style-variation-switcher' ) => array(
						__( 'It only shows when all of these are true: the active theme is a block theme, the theme has style variations, and you are logged in with one of the roles chosen above, or visitors are allowed to switch. The notice at the top of this page says what the switcher offers for your theme.', 'style-variation-switcher' ),
					),
					__( 'Does it work with child themes?', 'style-variation-switcher' ) => array(
						__( 'Yes. Like the Site Editor, the switcher offers the parent theme’s style variations as well as the child theme’s own. If both have a variation file with the same name, the child theme’s is used.', 'style-variation-switcher' ),
					),
					__( 'Why don’t block style variations show up?', 'style-variation-switcher' ) => array(
						__( 'Block style variations, like a theme’s alternative look for buttons or groups, belong to single blocks rather than the whole site, so you choose them in the editor. They still change along with a style or preset that changes them.', 'style-variation-switcher' ),
					),
				),
			),
			array(
				'title'     => __( 'Privacy', 'style-variation-switcher' ),
				'questions' => array(
					__( 'Does the plugin use cookies or track visitors?', 'style-variation-switcher' ) => array(
						__( 'Logged-in users who can switch get one cookie, holding only the variations they picked for each theme. Visitors’ choices are kept in their browser’s local storage.', 'style-variation-switcher' ),
						__( 'Nothing is sent anywhere, and nothing about visitors is stored on your site.', 'style-variation-switcher' ),
					),
					__( 'What does the plugin store on my site?', 'style-variation-switcher' ) => array(
						__( 'Its settings, and a copy of the block styles for each combination that has been viewed, kept for a day so pages with a choice load as fast as other pages. On sites with a persistent object cache, WordPress keeps the block styles there instead.', 'style-variation-switcher' ),
					),
				),
			),
			array(
				'title'     => __( 'About the plugin', 'style-variation-switcher' ),
				'questions' => array(
					__( 'Will it slow my site down?', 'style-variation-switcher' ) => array(
						__( 'For people who haven’t picked anything, the plugin only checks whether they can switch. A page with a choice is built like any other page. The first time a combination is shown, its block styles are built and saved, and after that the saved copy is used.', 'style-variation-switcher' ),
					),
					__( 'What happens when I delete the plugin?', 'style-variation-switcher' ) => array(
						__( 'Its settings and saved block styles are removed. Cookies and browser storage are left in people’s browsers, where they do nothing without the plugin.', 'style-variation-switcher' ),
					),
				),
			),
			array(
				'title'     => __( 'Developers', 'style-variation-switcher' ),
				'questions' => array(
					__( 'Which filters are there?', 'style-variation-switcher' ) => array(
						__( '`style_variation_switcher_can_switch` decides whether a logged-in user can switch and save a choice. It gets whether the user has one of the roles chosen above, and the user’s ID.', 'style-variation-switcher' ),
						__( '`style_variation_switcher_button_label` changes the label of the button that opens the switcher (“Styles” by default), like “Try other styles” on a demo site.', 'style-variation-switcher' ),
						__( '`style_variation_switcher_query_var` changes the name of the `style-variation` parameter in visitors’ page addresses.', 'style-variation-switcher' ),
						__( '`style_variation_switcher_show_floating_button` decides whether the floating button shows. Return false when the switcher opens from a button of your own.', 'style-variation-switcher' ),
						__( '`style_variation_switcher_variations` changes which of the theme’s style variations the switcher offers, and in what order. It gets the variations by group (`style`, `color` and `typography`), keyed by slug. A variation left out can’t be picked, in the switcher or through a page address.', 'style-variation-switcher' ),
						__( '`style_variation_switcher_is_active` turns the switcher off for a request, like on a checkout page. The page then shows your site’s own styles. Conditional tags like `is_page()` work in it.', 'style-variation-switcher' ),
						__( '`style_variation_switcher_menu_items` changes the links in the switcher’s ⋮ menu, like adding “Get this theme” on a demo site. Each link has a `label` and a `url`. Copy link and Reset styles always come last.', 'style-variation-switcher' ),
					),
					__( 'What’s in the Developer section of the switcher’s menu?', 'style-variation-switcher' ) => array(
						__( 'On local and development sites (by `wp_get_environment_type()`), users who can edit theme options can view the theme’s `theme.json`, the file of each picked preset, and the merged JSON: the theme.json data WordPress uses for the current choice (its defaults, the theme with the picked presets, and changes from the Site Editor). They open in a viewer with line numbers and a button to copy the JSON; files also get one that opens them in Visual Studio Code (at a line, when you click its number first), and the merged JSON a switch that hides WordPress’s defaults.', 'style-variation-switcher' ),
						__( '“Check for issues” looks for problems WordPress doesn’t report: files that aren’t valid JSON, colors, fonts, sizes and other presets that styles use but nothing defines (also theme.json’s, when a preset replaces the theme’s palette or fonts), missing font files, presets with the same title, and presets in a colors or typography folder that WordPress lists under Styles. Click an issue to see it in its file.', 'style-variation-switcher' ),
						sprintf(
							/* translators: 1: A line format for PhpStorm, like "&line=%d". 2: The line format for Visual Studio Code and Cursor. */
							__( '`style_variation_switcher_editor` changes the editor: return its `name` and `url`, like `array( \'name\' => \'Cursor\', \'url\' => \'cursor://file/\' . $path )`, or change the path when the site runs in a container. Add a `line` format for opening a file at a line, like %1$s for PhpStorm (%2$s for Visual Studio Code and Cursor). It gets the editor and the file’s full path. An empty `url` hides the button. `style_variation_switcher_show_developer_tools` turns the section on or off.', 'style-variation-switcher' ),
							'`&line=%d`',
							'`:%d`'
						),
					),
					__( 'How do I add my own content to the switcher?', 'style-variation-switcher' ) => array(
						__( 'Use the actions `style_variation_switcher_panel_start` and `style_variation_switcher_panel_end` (above and below the groups), or `style_variation_switcher_before_group` and `style_variation_switcher_after_group` (around one group, which they get as their first argument, followed by its variations), like for a documentation link or “More color presets in the Pro version”. Echo the HTML in your callback.', 'style-variation-switcher' ),
						__( 'What you print gets the switcher’s text styles: spaced paragraphs, links in the accent color, and a `svs-button` class for a button. It’s shown to everyone who gets the switcher, visitors included, so check `current_user_can()` for content that’s only for you.', 'style-variation-switcher' ),
					),
					__( 'Can I track which styles visitors try?', 'style-variation-switcher' ) => array(
						__( 'Yes, with your own script. Before the page reloads with a new choice, the switcher fires a `style-variation-switcher:pick` event on the document. Its `detail` has the `group` and `slug` that were picked (`null` and an empty slug for Reset styles) and the whole new `selection`. Send it with `navigator.sendBeacon()`, since the page reloads right away.', 'style-variation-switcher' ),
					),
					__( 'How do I open the switcher from a button of my own?', 'style-variation-switcher' ) => array(
						__( 'Call `style_variation_switcher_toggle()` where the button should be, like in a header or a demo bar. It prints a button that opens and closes the switcher, and nothing for people who can’t switch. `style_variation_switcher_get_toggle()` returns the button instead.', 'style-variation-switcher' ),
						__( 'Both take an array of options: `label` for the text, `icon` to show the Styles icon, `show_label` to show the text, and `class` for the button’s classes. By default, the button has the `wp-element-button` class, so it looks like your theme’s buttons; your own classes replace it.', 'style-variation-switcher' ),
						__( 'To hide the floating button at the same time: `add_filter( \'style_variation_switcher_show_floating_button\', \'__return_false\' );`', 'style-variation-switcher' ),
						__( 'The switcher fires `style-variation-switcher:open` and `style-variation-switcher:close` events on the document when the panel opens and closes, also when a page loads with it open, for scripts that follow it.', 'style-variation-switcher' ),
					),
					__( 'How do I link to a page in a given style?', 'style-variation-switcher' ) => array(
						__( '`style_variation_switcher_get_url()` returns an address that opens a page in the style variations you give it, like `style_variation_switcher_get_url( array( \'color\' => \'dark\' ), get_permalink() )` for a “See it in dark” link on a demo site. It takes the slugs by group (`style`, `color` and `typography`) and, optionally, the address to add them to (the home page by default).', 'style-variation-switcher' ),
						__( 'It works for anyone who gets the switcher. For logged-in users whose choice is saved, the address applies to that page view only.', 'style-variation-switcher' ),
					),
					__( 'Can I add buttons that pick a style?', 'style-variation-switcher' ) => array(
						__( 'Yes. Any element with a `data-svs-pick` attribute picks when clicked, just like the switcher’s own tiles: `data-svs-pick="color:dark"` picks the “dark” color preset, `data-svs-pick="color:"` goes back to the theme’s own colors, and `data-svs-pick="reset"` resets all three groups. Buttons get `aria-pressed="true"` when they match the current choice, which you can style.', 'style-variation-switcher' ),
						__( 'They need the switcher’s script, so they only work for people who get the switcher. On a link to `style_variation_switcher_get_url()`, the address works even without it.', 'style-variation-switcher' ),
					),
					__( 'How can my theme react to the current choice?', 'style-variation-switcher' ) => array(
						__( 'In CSS, with the classes on the body: `svs-has-selection` when anything is picked, and `svs-style-{slug}`, `svs-color-{slug}` and `svs-typography-{slug}` for each pick, like `svs-color-dark`. Use them for what theme.json can’t reach.', 'style-variation-switcher' ),
						__( 'In PHP, with `style_variation_switcher_get_selection()`. It returns the slugs picked for the page view, keyed by group (`style`, `color` and `typography`). An empty slug means the theme’s own styles, and all three are empty for people who don’t get the switcher.', 'style-variation-switcher' ),
					),
					__( 'Can I set the switcher’s settings in code?', 'style-variation-switcher' ) => array(
						__( 'Yes, with WordPress’s own option filters, like on a demo site set up from a script. The settings are saved in the `style_variation_switcher_settings` option, with `roles` (role slugs), `visitors` (true or false) and `placement` (`floating` or `admin-bar`).', 'style-variation-switcher' ),
						__( 'To set all three, whatever is saved: `add_filter( \'pre_option_style_variation_switcher_settings\', fn() => array( \'roles\' => array( \'administrator\' ), \'visitors\' => true, \'placement\' => \'floating\' ) );`. Give all three: a setting left out counts as empty, so without `roles`, no logged-in user can switch. This page then shows those settings, and saving it doesn’t change them.', 'style-variation-switcher' ),
					),
				),
			),
		);
	}

	/**
	 * A question with an answer that opens when it is clicked.
	 *
	 * @param string   $question   The question.
	 * @param string[] $paragraphs The answer, one paragraph at a time. Text between backticks is shown as code.
	 */
	private static function the_faq_item( $question, $paragraphs ) {
		echo '<details class="svs-disclosure"><summary>' . esc_html( $question ) . '</summary>';
		foreach ( $paragraphs as $paragraph ) {
			echo '<p>' . preg_replace( '/`([^`]+)`/', '<code>$1</code>', esc_html( $paragraph ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped first; only code tags are added.
		}
		echo '</details>';
	}
}
