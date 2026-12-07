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
			'placement' => 'floating',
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
			'placement' => in_array( $placement, self::PLACEMENTS, true ) ? $placement : 'floating',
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
	 * Register the setting and its fields.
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
		add_settings_section( 'main', '', '__return_empty_string', self::PAGE );
		add_settings_field( 'roles', __( 'Logged-in users who can switch', 'style-variation-switcher' ), array( __CLASS__, 'render_roles' ), self::PAGE, 'main' );
		add_settings_field( 'visitors', __( 'Visitors', 'style-variation-switcher' ), array( __CLASS__, 'render_visitors' ), self::PAGE, 'main' );
		add_settings_field( 'placement', __( 'Placement', 'style-variation-switcher' ), array( __CLASS__, 'render_placement' ), self::PAGE, 'main' );
	}

	/**
	 * The settings page.
	 */
	public static function render() {
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<?php
			// Pages outside Settings don't show the "Settings saved" notice by themselves.
			settings_errors();
			?>
			<p>
				<?php echo esc_html( self::get_theme_status() ); ?>
				<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'View site', 'style-variation-switcher' ); ?></a>
			</p>
			<form action="options.php" method="post">
				<?php
				settings_fields( self::PAGE );
				do_settings_sections( self::PAGE );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * What the switcher offers for the active theme, in a sentence.
	 *
	 * @return string
	 */
	private static function get_theme_status() {
		$theme = wp_get_theme()->get( 'Name' );
		if ( ! wp_is_block_theme() ) {
			/* translators: %s: Theme name. */
			return sprintf( __( '%s isn’t a block theme, so it has no style variations to switch between.', 'style-variation-switcher' ), $theme );
		}
		$variations = Variations::get();
		$counts     = array_filter( array_map( 'count', $variations ) );
		if ( ! $counts ) {
			/* translators: %s: Theme name. */
			return sprintf( __( '%s has no style variations to switch between.', 'style-variation-switcher' ), $theme );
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
		return sprintf( __( '%1$s has %2$s.', 'style-variation-switcher' ), $theme, wp_sprintf( '%l', $parts ) );
	}

	/**
	 * The roles field.
	 */
	public static function render_roles() {
		$selected = self::get( 'roles' );
		?>
		<fieldset>
			<legend class="screen-reader-text"><?php esc_html_e( 'Logged-in users who can switch', 'style-variation-switcher' ); ?></legend>
			<?php foreach ( wp_roles()->get_names() as $slug => $name ) : ?>
				<label>
					<input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[roles][]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $selected, true ) ); ?> />
					<?php echo esc_html( translate_user_role( $name ) ); ?>
				</label><br />
			<?php endforeach; ?>
			<p class="description"><?php esc_html_e( 'Their choice is saved in a cookie in their browser, separately for each theme.', 'style-variation-switcher' ); ?></p>
		</fieldset>
		<?php
	}

	/**
	 * The visitors field.
	 */
	public static function render_visitors() {
		?>
		<fieldset>
			<legend class="screen-reader-text"><?php esc_html_e( 'Visitors', 'style-variation-switcher' ); ?></legend>
			<label>
				<input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[visitors]" value="1" <?php checked( self::get( 'visitors' ) ); ?> />
				<?php esc_html_e( 'Let visitors switch styles', 'style-variation-switcher' ); ?>
			</label>
			<p class="description">
				<?php
				printf(
					/* translators: %s: The query parameter, like ?style-variation=…. */
					esc_html__( 'For theme demo sites. A visitor’s choice is added to the page address (%s) and kept in their browser while they browse, so it works behind page caches. Pages with a choice in the address aren’t indexed by search engines. Logged-in users in roles that can’t switch count as visitors.', 'style-variation-switcher' ),
					'<code>?style-variation=…</code>'
				);
				?>
			</p>
		</fieldset>
		<?php
	}

	/**
	 * The placement field.
	 */
	public static function render_placement() {
		$labels = array(
			'floating'  => __( 'Floating button', 'style-variation-switcher' ),
			'admin-bar' => __( 'Admin bar', 'style-variation-switcher' ),
		);
		?>
		<fieldset>
			<legend class="screen-reader-text"><?php esc_html_e( 'Placement', 'style-variation-switcher' ); ?></legend>
			<?php foreach ( $labels as $value => $label ) : ?>
				<label>
					<input type="radio" name="<?php echo esc_attr( self::OPTION ); ?>[placement]" value="<?php echo esc_attr( $value ); ?>" <?php checked( self::get( 'placement' ), $value ); ?> />
					<?php echo esc_html( $label ); ?>
				</label><br />
			<?php endforeach; ?>
			<p class="description"><?php esc_html_e( 'With the admin bar, anyone who sees the admin bar gets the switcher there. Everyone else gets the floating button.', 'style-variation-switcher' ); ?></p>
		</fieldset>
		<?php
	}
}
