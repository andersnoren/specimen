# Style Variation Switcher

A WordPress plugin that adds a front-end switcher for the active block theme's style variations. Pick a full style, a color preset and a typography preset separately and see them combined on your real pages, rendered by WordPress's own global styles engine.

For site owners, everything is in the plugin's [readme.txt](readme.txt) and on its settings page (Appearance › Style Switcher). This page is for developers and theme shops.

- [Requirements](#requirements)
- [How a choice is applied](#how-a-choice-is-applied)
- [Filters](#filters)
- [Actions: your own content in the panel](#actions-your-own-content-in-the-panel)
- [Your own toggle button](#your-own-toggle-button)
- [Links to a page in a given style](#links-to-a-page-in-a-given-style)
- [Buttons that pick a style](#buttons-that-pick-a-style)
- [Reacting to the current choice](#reacting-to-the-current-choice)
- [JavaScript events](#javascript-events)
- [Settings in code](#settings-in-code)
- [Developer tools for theme authors](#developer-tools-for-theme-authors)

## Requirements

WordPress 6.6 or later, PHP 7.4 or later, and a block theme with style variations (files in its `styles/` folder, or its parent's).

## How a choice is applied

The selection is three slugs, one per group: `style`, `color` and `typography`. An empty slug is the theme's own styles. Slugs come from the variations' titles, like `islands-in-the-stream`.

- Logged-in users in the roles chosen in the settings keep their choice in a cookie (`style_variation_switcher`), per theme.
- Visitors, when visitor mode is on, carry it in the page address, `?style-variation=style.color.typography` (empty parts allowed: `?style-variation=.dark.`), and in their browser's local storage.

The choice is merged into the theme's theme.json data through `wp_theme_json_data_theme`, so the page is built exactly as if the variations were the theme's own. Every pick reloads the page.

## Filters

| Filter | Arguments | What it does |
|---|---|---|
| `style_variation_switcher_can_switch` | `bool $can`, `int $user_id` | Whether a logged-in user can switch and save a choice. `$can` is whether they have one of the roles chosen in the settings. |
| `style_variation_switcher_is_active` | `bool $active`, `string $type` | Turns the switcher off for a request, like on a checkout page; the page then shows the site's own styles. `$type` is `saving` or `visitor`. Conditional tags like `is_page()` work. |
| `style_variation_switcher_variations` | `array $variations`, `string $stylesheet` | Which variations the switcher offers, and in what order: by group (`style`, `color`, `typography`), keyed by slug, each with `title`, `data` and `file`. A variation left out can't be picked, in the switcher or through an address. |
| `style_variation_switcher_button_label` | `string $label` | The label of the button that opens the switcher ("Styles"), like "Try other styles" on a demo site. Also the panel's title. |
| `style_variation_switcher_show_floating_button` | `bool $show` | Whether the floating button shows. Return `false` when the switcher opens from a button of your own. |
| `style_variation_switcher_menu_items` | `array $links` | The links in the switcher's ⋮ menu, each with `label` and `url`, like "Get this theme" on a demo site. Copy link and Reset styles always come last. |
| `style_variation_switcher_show_details` | `bool $show`, `string $type` | Whether the panel offers the details of the current colors and fonts. |
| `style_variation_switcher_color_pairs_limit` | `int $limit` | How many color pairs the color details show (8). |
| `style_variation_switcher_show_contrast_dots` | `bool $show` | Whether color and style tiles show a dot when their color pairs fall short of AA for text. On for users who can edit theme options. |
| `style_variation_switcher_query_var` | `string $name` | The name of the `style-variation` parameter. |
| `style_variation_switcher_blocks_cache_limit` | `int $limit` | How many combinations have their block styles cached at a time (20). Beyond that, a combination's block styles are built on each page view. |
| `style_variation_switcher_show_developer_tools` | `bool $show` | Whether the ⋮ menu has the developer tools. On for users who can edit theme options, on local and development sites. |
| `style_variation_switcher_editor` | `array $editor`, `string $file` | The code editor the developer tools open files in. See [below](#developer-tools-for-theme-authors). |

```php
// Offer only the dark color presets, and hide the switcher on the checkout page.
add_filter( 'style_variation_switcher_variations', function ( $variations ) {
	$variations['color'] = array_filter(
		$variations['color'],
		fn( $variation ) => str_contains( strtolower( $variation['title'] ), 'dark' )
	);
	return $variations;
} );

add_filter( 'style_variation_switcher_is_active', fn( $active ) => $active && ! is_page( 'checkout' ) );
```

## Actions: your own content in the panel

| Action | Arguments | Where |
|---|---|---|
| `style_variation_switcher_panel_start` | `string $type`, `string $stylesheet` | Above the groups. |
| `style_variation_switcher_panel_end` | `string $type`, `string $stylesheet` | Below the groups. |
| `style_variation_switcher_before_group` | `string $group`, `array $variations`, `string $stylesheet` | Above a group's heading. |
| `style_variation_switcher_after_group` | `string $group`, `array $variations`, `string $stylesheet` | Right below a group's tiles. |

Echo the HTML in your callback. It goes through `wp_kses_post()`, so it can hold what a post can (links, buttons, images, `data-` attributes) but not scripts, styles or forms, and it's wrapped in `.svs__extra`, which gives paragraphs spacing and links the accent color; a `svs-button` class makes a button. Content is shown to everyone who gets the switcher, visitors included, so check `current_user_can()` for content that's only for you.

```php
add_action( 'style_variation_switcher_after_group', function ( $group ) {
	if ( 'color' === $group ) {
		echo '<p><a href="https://example.com/pro">More color presets in the Pro version</a></p>';
	}
} );
```

## Your own toggle button

`style_variation_switcher_toggle( $args )` prints a button that opens and closes the switcher, like in a header or a demo bar, and nothing for people who can't switch. `style_variation_switcher_get_toggle( $args )` returns it.

| Argument | Default | |
|---|---|---|
| `label` | The button label ("Styles") | The text. |
| `icon` | `true` | Whether to show the Styles icon. |
| `show_label` | `true` | Whether the text is visible; without it, it's the button's accessible name. |
| `class` | `wp-element-button` | Classes for the button, so it looks like your theme's buttons. Your own classes replace it. |

```php
if ( function_exists( 'style_variation_switcher_toggle' ) ) {
	style_variation_switcher_toggle( array( 'class' => 'demo-bar__button' ) );
}
add_filter( 'style_variation_switcher_show_floating_button', '__return_false' );
```

Any element with a `data-svs-toggle` attribute works as a toggle too.

## Links to a page in a given style

`style_variation_switcher_get_url( $selection, $url = '' )` returns an address that opens a page in the given variations, for anyone who gets the switcher. It takes slugs by group, and optionally the address to add them to (the home page by default). Slugs the theme doesn't have are dropped. The result isn't escaped.

```php
printf(
	'<a href="%s">See it in dark</a>',
	esc_url( style_variation_switcher_get_url( array( 'color' => 'dark' ), get_permalink() ) )
);
```

For logged-in users whose choice is saved, the address applies to that page view only.

## Buttons that pick a style

Any element with a `data-svs-pick` attribute picks when clicked, like the switcher's own tiles:

```html
<button data-svs-pick="color:dark">Dark</button>
<button data-svs-pick="color:">The theme's own colors</button>
<button data-svs-pick="reset">Reset</button>
```

Buttons get `aria-pressed="true"` when they match the current choice. Pick buttons need the switcher's script, so they only work for people who get the switcher. On a link to `style_variation_switcher_get_url()`, the address works without it.

## Reacting to the current choice

In CSS, with the classes on the body: `svs-has-selection` when anything is picked, and `svs-style-{slug}`, `svs-color-{slug}` and `svs-typography-{slug}` for each pick.

```css
.svs-color-dark .site-logo { filter: invert(1); }
```

In PHP, with `style_variation_switcher_get_selection()`: the slugs picked for the page view, keyed by group. All three are empty for people who don't get the switcher.

## JavaScript events

All on `document`:

| Event | `detail` | When |
|---|---|---|
| `style-variation-switcher:pick` | `{ group, slug, selection }` (`null` and `''` for Reset styles) | Before the page reloads with a new choice. |
| `style-variation-switcher:open` | | When the panel opens, also when a page loads with it open. |
| `style-variation-switcher:close` | | When the panel closes. |

```js
document.addEventListener( 'style-variation-switcher:pick', ( event ) => {
	// The page reloads right away, so send it with sendBeacon().
	navigator.sendBeacon( '/stats', JSON.stringify( event.detail ) );
} );
```

## Settings in code

The settings are one option, `style_variation_switcher_settings`, with `roles` (role slugs), `visitors` (true or false) and `placement` (`admin-bar` or `floating`). To set them in code, like on demo sites set up from a script, use WordPress's own option filter, and give all three: a setting left out counts as empty, so without `roles`, no logged-in user can switch.

```php
add_filter( 'pre_option_style_variation_switcher_settings', fn() => array(
	'roles'     => array( 'administrator' ),
	'visitors'  => true,
	'placement' => 'floating',
) );
```

The settings page then shows those settings, and saving it doesn't change them.

## Developer tools for theme authors

On local and development sites (by `wp_get_environment_type()`), users who can edit theme options get a Developer section in the switcher's ⋮ menu:

- **View theme.json**, and the file of each picked preset, in a viewer with line numbers and syntax highlighting. Click a line number to mark it; "Open in Visual Studio Code" then opens the file at that line.
- **View merged JSON**: the theme.json data WordPress uses for the current choice, with a switch that hides WordPress's defaults.
- **Check for issues**: files that aren't valid JSON, colors, fonts, sizes and other presets that styles use but nothing defines (also theme.json's, when a preset replaces the theme's palette or fonts), missing font files, presets with the same title, and presets in a `colors` or `typography` folder that WordPress lists under Styles. Each issue opens its file at its line.

The editor is Visual Studio Code by default. To use another one, or to change the path when the site runs in a container:

```php
add_filter( 'style_variation_switcher_editor', function ( $editor, $file ) {
	return array(
		'name' => 'PhpStorm',
		'url'  => 'phpstorm://open?file=' . rawurlencode( $file ),
		'line' => '&line=%d', // Added to the url for a marked line; ':%d' for VS Code and Cursor.
	);
}, 10, 2 );
```

An empty `url` hides the editor button.

## License

GPLv2 or later.
